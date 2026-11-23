#!/usr/bin/python3
"""Prune only expired MARIGOLD CodeIgniter sessions; never read their contents."""
import argparse
import collections
import datetime
import hashlib
import json
import os
from pathlib import Path
import re
import socket
import stat
import sys
import time

DIRECTORY = "/var/lib/web-amr/sessions"
PATTERN = re.compile(r"amr_primark[0-9a-zA-Z,-]{32}")
RETENTION = 48 * 60 * 60
DRIVER_SHA = "b0b8f8a958f7f433849f7f1575bd30d84897908caa50eb1d4b64ba30516fe1fe"
LOG_TAG = "web-amr-session-cleanup"


def report(event, scheduled=False, level="info", **values):
    message = json.dumps(dict(values, event=event), sort_keys=True)
    if scheduled:
        import syslog
        syslog.openlog(LOG_TAG, syslog.LOG_PID, syslog.LOG_DAEMON)
        priority = {"info": syslog.LOG_INFO, "warning": syslog.LOG_WARNING, "error": syslog.LOG_ERR}
        syslog.syslog(priority[level], message)
    else:
        print(message, flush=True)


def eligible(name, info, cutoff, uid, gid, device):
    if PATTERN.fullmatch(name) is None:
        return "skip_name"
    if not stat.S_ISREG(info.st_mode):
        return "skip_type"
    if info.st_uid != uid or info.st_gid != gid:
        return "skip_owner"
    if stat.S_IMODE(info.st_mode) != 0o600:
        return "skip_mode"
    if info.st_nlink != 1:
        return "skip_link"
    if info.st_dev != device:
        return "skip_device"
    if max(info.st_mtime, info.st_ctime) >= cutoff:
        return "skip_recent"
    return None


def identity(info):
    return info.st_dev, info.st_ino


def delete_one(dir_fd, name, initial, cutoff, uid, gid, device, dry_run=False):
    import fcntl
    reason = eligible(name, initial, cutoff, uid, gid, device)
    if reason:
        return reason, 0
    descriptor = None
    try:
        descriptor = os.open(
            name, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK | os.O_CLOEXEC,
            dir_fd=dir_fd)
        try:
            fcntl.flock(descriptor, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            return "skip_locked", 0
        opened = os.fstat(descriptor)
        if identity(opened) != identity(initial):
            return "skip_race", 0
        reason = eligible(name, opened, cutoff, uid, gid, device)
        if reason:
            return reason, 0
        current = os.stat(name, dir_fd=dir_fd, follow_symlinks=False)
        if identity(current) != identity(opened):
            return "skip_race", 0
        reason = eligible(name, current, cutoff, uid, gid, device)
        if reason:
            return reason, 0
        if dry_run:
            return "would_remove", current.st_size
        os.unlink(name, dir_fd=dir_fd)
        return "removed", current.st_size
    except FileNotFoundError:
        return "skip_disappeared", 0
    except OSError as error:
        return "error_errno_" + str(error.errno), 0
    finally:
        if descriptor is not None:
            os.close(descriptor)


def verify_environment():
    import pwd
    if os.geteuid() != 0 or socket.gethostname().split(".")[0] != "mamasitas":
        raise RuntimeError("Run only as root on MARIGOLD")
    current = Path("/srv/web-amr/current")
    if not current.is_symlink() or current.lstat().st_uid != 0:
        raise RuntimeError("Unexpected active-release symlink")
    release = current.resolve(strict=True)
    if not release.is_relative_to(Path("/srv/web-amr/releases")):
        raise RuntimeError("Unexpected active release location")
    metadata = release.stat()
    if metadata.st_uid != 0 or metadata.st_mode & 0o022:
        raise RuntimeError("Unexpected release ownership or permissions")
    keys = {"sess_driver": None, "sess_cookie_name": None,
            "sess_expiration": None, "sess_match_ip": None}
    expression = re.compile(
        r"^\s*\$config\['(sess_driver|sess_cookie_name|sess_expiration|sess_match_ip)'\]"
        r"\s*=\s*([^;]+);")
    for relative in ("application/config/config.php", "application/config/production/config.php"):
        with (release / relative).open() as source:
            for line in source:
                match = expression.match(line)
                if match:
                    keys[match[1]] = match[2].strip()
    expiration = keys.pop("sess_expiration")
    if (keys != {"sess_driver": "'files'", "sess_cookie_name": "'amr_primark'",
                 "sess_match_ip": "FALSE"}
            or expiration is None or not expiration.isdigit()
            or not 0 < int(expiration) <= RETENTION // 2):
        raise RuntimeError("Session configuration requires review")
    driver = release / "system/libraries/Session/drivers/Session_files_driver.php"
    if hashlib.sha256(driver.read_bytes()).hexdigest() != DRIVER_SHA:
        raise RuntimeError("Session driver changed; review before pruning")
    account = pwd.getpwnam("www-data")
    parent = Path("/var/lib/web-amr").lstat()
    directory = Path(DIRECTORY).lstat()
    if (not stat.S_ISDIR(parent.st_mode) or parent.st_uid != 0
            or parent.st_mode & 0o022):
        raise RuntimeError("Unexpected session parent")
    if (not stat.S_ISDIR(directory.st_mode) or directory.st_uid != account.pw_uid
            or directory.st_gid != account.pw_gid or stat.S_IMODE(directory.st_mode) != 0o700):
        raise RuntimeError("Unexpected session directory ownership or mode")
    return directory, account.pw_uid, account.pw_gid


def run_cleanup(dry_run=False, max_scan=None, scheduled=False):
    import fcntl
    directory, uid, gid = verify_environment()
    descriptor = os.open(DIRECTORY, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        actual = os.fstat(descriptor)
        if identity(actual) != identity(directory):
            raise RuntimeError("Session directory changed while opening")
        try:
            # Directory flock creates no lock file and is separate from FPM's
            # per-session locks. Manual and scheduled runs cannot overlap.
            fcntl.flock(descriptor, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            report("SKIP_OVERLAP", scheduled=scheduled)
            return {"status": "overlap", "errors": 0}
        cutoff = time.time() - RETENTION
        initial = os.fstatvfs(descriptor)
        counts = collections.Counter()
        total_bytes = 0
        started = last_report = time.monotonic()
        report("PRUNE_START", scheduled=scheduled, dry_run=dry_run, max_scan=max_scan,
               retention_hours=48,
               cutoff_utc=datetime.datetime.fromtimestamp(cutoff, datetime.timezone.utc).isoformat(),
               free_inodes=initial.f_ffree)
        with os.scandir(descriptor) as entries:
            for entry in entries:
                if max_scan is not None and counts["scanned"] >= max_scan:
                    break
                counts["scanned"] += 1
                try:
                    info = entry.stat(follow_symlinks=False)
                    reason, size = delete_one(
                        descriptor, entry.name, info, cutoff, uid, gid,
                        actual.st_dev, dry_run=dry_run)
                    counts[reason] += 1
                    total_bytes += size
                except FileNotFoundError:
                    counts["skip_disappeared"] += 1
                except OSError as error:
                    counts["error_errno_" + str(error.errno)] += 1
                if counts["scanned"] % 10000 == 0:
                    if sum(value for key, value in counts.items() if key.startswith("error_errno_")) > 100:
                        raise RuntimeError("Too many filesystem errors; cleanup stopped")
                    now = time.monotonic()
                    if not scheduled and now - last_report >= 10:
                        report("PRUNE_PROGRESS", counts=dict(counts),
                               free_inodes=os.fstatvfs(descriptor).f_ffree)
                        last_report = now
                    time.sleep(0.02)
        final = os.fstatvfs(descriptor)
        errors = sum(value for key, value in counts.items() if key.startswith("error_errno_"))
        result = {
            "status": "complete", "dry_run": dry_run, "max_scan": max_scan,
            "counts": dict(counts), "matched_file_bytes": total_bytes,
            "free_inodes_before": initial.f_ffree, "free_inodes_after": final.f_ffree,
            "inode_use_percent": round(100 * (final.f_files - final.f_ffree) / final.f_files, 1),
            "elapsed_seconds": round(time.monotonic() - started, 1), "errors": errors,
        }
        report("PRUNE_COMPLETE", scheduled=scheduled, level="error" if errors else "info", **result)
        if result["inode_use_percent"] >= 85 or counts["skip_name"] > 100:
            report("PRUNE_REVIEW_REQUIRED", scheduled=scheduled, level="warning",
                   inode_use_percent=result["inode_use_percent"], unexpected_names=counts["skip_name"])
        return result
    finally:
        os.close(descriptor)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--dry-run", action="store_true")
    parser.add_argument("--scheduled", action="store_true", help="Log aggregate results to syslog")
    parser.add_argument("--max-scan", type=int, help="Bound an explicitly requested diagnostic run")
    args = parser.parse_args()
    if args.max_scan is not None and args.max_scan < 1:
        parser.error("--max-scan must be positive")
    try:
        result = run_cleanup(args.dry_run, args.max_scan, args.scheduled)
        return 1 if result["errors"] else 0
    except Exception as error:
        # Do not print exception text: OSError may include a private session name.
        report("PRUNE_ERROR", scheduled=args.scheduled, level="error",
               exception_type=type(error).__name__, errno=getattr(error, "errno", None))
        return 1


if __name__ == "__main__":
    sys.exit(main())
