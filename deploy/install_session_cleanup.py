#!/usr/bin/python3
"""Reviewed first installation on MARIGOLD; never alters unrelated cron jobs."""
import argparse
import ast
import datetime
import hashlib
import io
import json
import os
from pathlib import Path
import shutil
import socket
import stat
import subprocess
import tempfile
import time
import zipfile

HELPER = Path("/usr/local/sbin/web-amr-session-cleanup")
CRON = Path("/etc/cron.d/web-amr-session-cleanup")
PROBE = Path("/etc/cron.d/web-amr-session-cleanup-verify")
MEMBERS = {"deploy/session_cleanup.py", "deploy/session_cleanup.cron",
           "deploy/install_session_cleanup.py", "tests/test_session_cleanup.py"}
COMMAND = ("/usr/bin/nice -n 10 /usr/bin/ionice -c 2 -n 7 "
           "/usr/bin/python3 -I -B /usr/local/sbin/web-amr-session-cleanup --scheduled")
ENV = {"PATH": "/usr/sbin:/usr/bin:/sbin:/bin", "HOME": "/root", "LANG": "C.UTF-8"}


def run(*args, capture=False, **kwargs):
    result = subprocess.run(
        list(map(str, args)), env=ENV, check=True,
        stdout=subprocess.PIPE if capture else None, **kwargs)
    return result.stdout if capture else b""


def atomic_create(path, data, mode):
    descriptor, temporary = tempfile.mkstemp(prefix=".web-amr-install-", dir=path.parent)
    try:
        with os.fdopen(descriptor, "wb") as stream:
            stream.write(data)
            stream.flush()
            os.fchown(stream.fileno(), 0, 0)
            os.fchmod(stream.fileno(), mode)
            os.fsync(stream.fileno())
        # link fails if an administrator created the destination in the meantime.
        os.link(temporary, path, follow_symlinks=False)
    finally:
        os.unlink(temporary)


def validate_cron(data):
    text = data.decode("ascii")
    active = [line for line in text.splitlines() if line and not line.startswith("#")]
    expected = ["SHELL=/bin/sh", "PATH=/usr/sbin:/usr/bin:/sbin:/bin",
                'MAILTO=""', "*/30 * * * * root " + COMMAND]
    if active != expected or not data.endswith(b"\n") or b"\r" in data:
        raise RuntimeError("Unexpected cron schedule, command or line endings")
    return text


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("bundle", type=Path)
    parser.add_argument("sha256")
    args = parser.parse_args()
    if os.geteuid() != 0 or socket.gethostname().split(".")[0] != "mamasitas":
        raise RuntimeError("Run only as root on MARIGOLD")
    os.umask(0o077)
    for path in (HELPER, CRON, PROBE):
        if path.exists() or path.is_symlink():
            raise RuntimeError("Installation destination already exists; review rather than overwrite")
    for executable in ("/usr/bin/python3", "/usr/bin/nice", "/usr/bin/ionice",
                       "/usr/sbin/runuser", "/usr/bin/systemctl", "/usr/bin/journalctl"):
        if not os.access(executable, os.X_OK):
            raise RuntimeError("Missing maintenance prerequisite")
    filesystem = run("/usr/bin/findmnt", "-n", "-o", "FSTYPE", "/dev/shm", capture=True).strip()
    if filesystem != b"tmpfs":
        raise RuntimeError("Expected the independent memory filesystem")
    run("/usr/bin/systemctl", "is-active", "cron")
    descriptor = os.open(args.bundle, os.O_RDONLY | os.O_NOFOLLOW)
    try:
        metadata = os.fstat(descriptor)
        if not stat.S_ISREG(metadata.st_mode) or metadata.st_size > 1024 * 1024:
            raise RuntimeError("Unexpected bundle")
        chunks = []
        while True:
            chunk = os.read(descriptor, 65536)
            if not chunk:
                break
            chunks.append(chunk)
        payload = b"".join(chunks)
    finally:
        os.close(descriptor)
    if hashlib.sha256(payload).hexdigest() != args.sha256:
        raise RuntimeError("Bundle checksum mismatch")
    with zipfile.ZipFile(io.BytesIO(payload)) as archive:
        if set(archive.namelist()) != MEMBERS:
            raise RuntimeError("Unexpected bundle members")
        contents = {name: archive.read(name) for name in MEMBERS}
    helper = contents["deploy/session_cleanup.py"]
    if not helper.startswith(b"#!/usr/bin/python3\n") or b"\r" in helper:
        raise RuntimeError("Helper must be Linux LF source")
    for name, data in contents.items():
        if name.endswith(".py"):
            ast.parse(data)
    cron_text = validate_cron(contents["deploy/session_cleanup.cron"])
    # The test workspace consumes tmpfs inodes, not root-filesystem inodes.
    workspace = Path(tempfile.mkdtemp(prefix="web-amr-session-tests-", dir="/dev/shm"))
    try:
        os.chmod(workspace, 0o755)
        for directory in ("deploy", "tests"):
            (workspace / directory).mkdir(mode=0o755)
            os.chmod(workspace / directory, 0o755)
        for name, data in contents.items():
            (workspace / name).write_bytes(data)
            os.chmod(workspace / name, 0o644)
        run("/usr/sbin/runuser", "-u", "web-amr-deploy", "--",
            "/usr/bin/python3", "-I", "-B", "-m", "unittest", "discover",
            "-s", workspace / "tests", "-p", "test_session_cleanup.py", "-v")
    finally:
        shutil.rmtree(workspace)
    namespace = {"__name__": "reviewed_session_cleanup"}
    exec(compile(helper, "<reviewed-session-cleanup>", "exec"), namespace)
    namespace["run_cleanup"](dry_run=True, max_scan=1000)
    result = namespace["run_cleanup"]()
    if result["status"] != "complete" or result["errors"] or result["free_inodes_after"] < 1000:
        raise RuntimeError("Initial cleanup incomplete; installation stopped")
    atomic_create(HELPER, helper, 0o755)
    # Verify scheduled logging before enabling the permanent job.
    run("/usr/bin/python3", "-I", "-B", HELPER,
        "--scheduled", "--dry-run", "--max-scan", "1000")
    atomic_create(CRON, contents["deploy/session_cleanup.cron"], 0o644)
    probe_text = cron_text.replace("*/30 * * * * root " + COMMAND,
                                  "* * * * * root " + COMMAND + " --dry-run --max-scan 1000")
    started = time.time()
    atomic_create(PROBE, probe_text.encode("ascii"), 0o644)
    print("WAITING_FOR_CRON_DRY_RUN_PROBE", flush=True)
    confirmed = None
    try:
        since = datetime.datetime.fromtimestamp(started, datetime.timezone.utc).strftime(
            "%Y-%m-%d %H:%M:%S UTC")
        deadline = time.monotonic() + 150
        while time.monotonic() < deadline and confirmed is None:
            output = run("/usr/bin/journalctl", "--no-pager", "-t", "web-amr-session-cleanup",
                         "--since", since, "-o", "json", capture=True)
            for line in output.splitlines():
                try:
                    entry = json.loads(line)
                    message = json.loads(entry["MESSAGE"])
                    timestamp = int(entry["__REALTIME_TIMESTAMP"]) / 1000000
                    if timestamp < started:
                        continue
                    if (message.get("event") == "PRUNE_COMPLETE"
                            and message.get("dry_run") is True and message.get("max_scan") == 1000
                            and message.get("errors") == 0):
                        confirmed = message
                    elif message.get("event") == "SKIP_OVERLAP":
                        # At :00/:30 the real scheduled scan can hold the lock.
                        confirmed = message
                    elif message.get("event") == "PRUNE_ERROR":
                        raise RuntimeError("Scheduled helper logged an error")
                except (ValueError, KeyError, TypeError):
                    continue
            if confirmed is None:
                time.sleep(5)
        if confirmed is None:
            raise RuntimeError("Cron execution was not observed; inspect installed job")
        print("CRON_EXECUTION_CONFIRMED", json.dumps(confirmed, sort_keys=True), flush=True)
    finally:
        if PROBE.is_file() and not PROBE.is_symlink():
            if PROBE.read_bytes() == probe_text.encode("ascii"):
                PROBE.unlink()
    run("/usr/bin/systemctl", "is-active", "cron", "apache2", "php8.4-fpm", "mariadb")
    run("/usr/bin/df", "-i", "/")
    print("INSTALLED_HELPER_SHA256", hashlib.sha256(HELPER.read_bytes()).hexdigest())
    print("INSTALLED_CRON_SHA256", hashlib.sha256(CRON.read_bytes()).hexdigest())
    print("SESSION_MAINTENANCE_OK retention_hours=48 schedule=every_30_minutes", flush=True)


if __name__ == "__main__":
    main()
