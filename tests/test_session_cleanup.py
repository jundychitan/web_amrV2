"""Session pruning tests use synthetic metadata only, never real session files."""
import importlib.util
import json
import os
from pathlib import Path
import stat
import sys
import types
import unittest
from unittest import mock

ROOT = Path(__file__).resolve().parents[1]
SPEC = importlib.util.spec_from_file_location("session_cleanup", ROOT / "deploy/session_cleanup.py")
cleanup = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(cleanup)
INSTALLER_SPEC = importlib.util.spec_from_file_location(
    "install_session_cleanup", ROOT / "deploy/install_session_cleanup.py")
installer = importlib.util.module_from_spec(INSTALLER_SPEC)
INSTALLER_SPEC.loader.exec_module(installer)


class CleanupTests(unittest.TestCase):
    def setUp(self):
        self.name = "amr_primark" + "a" * 32
        self.info = types.SimpleNamespace(
            st_mode=stat.S_IFREG | 0o600, st_uid=33, st_gid=33, st_nlink=1,
            st_dev=10, st_ino=5, st_mtime=900, st_ctime=900, st_size=50)
        self.args = (1000, 33, 33, 10)

    def test_old_regular_session_is_eligible(self):
        self.assertIsNone(cleanup.eligible(self.name, self.info, *self.args))
        self.assertEqual(cleanup.RETENTION, 48 * 3600)

    def test_unknown_filename_is_preserved(self):
        for name in ("sess_" + "a" * 32, "amr_primark" + "a" * 31,
                     "amr_primark" + "a" * 32 + ".bak", "../session", "report.xlsx"):
            self.assertEqual(cleanup.eligible(name, self.info, *self.args), "skip_name")

    def test_recent_mtime_or_ctime_is_preserved(self):
        for key in ("st_mtime", "st_ctime"):
            for value in (1000, 1001):
                info = types.SimpleNamespace(**dict(vars(self.info), **{key: value}))
                self.assertEqual(cleanup.eligible(self.name, info, *self.args), "skip_recent")

    def test_type_owner_mode_link_and_device_guards(self):
        for field, value, reason in (
            ("st_mode", stat.S_IFLNK | 0o600, "skip_type"),
            ("st_mode", stat.S_IFDIR | 0o700, "skip_type"),
            ("st_mode", stat.S_IFREG | 0o644, "skip_mode"),
            ("st_uid", 0, "skip_owner"), ("st_gid", 0, "skip_owner"),
            ("st_nlink", 2, "skip_link"), ("st_dev", 20, "skip_device"),
        ):
            info = types.SimpleNamespace(**dict(vars(self.info), **{field: value}))
            self.assertEqual(cleanup.eligible(self.name, info, *self.args), reason)

    def run_delete(self, opened=None, current=None, lock_error=None, dry_run=False):
        fake_fcntl = types.SimpleNamespace(
            LOCK_EX=2, LOCK_NB=4, flock=mock.Mock(side_effect=lock_error))
        with mock.patch.dict(sys.modules, {"fcntl": fake_fcntl}), \
                mock.patch.object(os, "O_NOFOLLOW", 0x20000, create=True), \
                mock.patch.object(os, "O_NONBLOCK", 0x800, create=True), \
                mock.patch.object(os, "O_CLOEXEC", 0x80000, create=True), \
                mock.patch.object(os, "open", return_value=50) as opening, \
                mock.patch.object(os, "fstat", return_value=opened or self.info), \
                mock.patch.object(os, "stat", return_value=current or self.info) as stating, \
                mock.patch.object(os, "unlink") as unlinking, \
                mock.patch.object(os, "close") as closing:
            result = cleanup.delete_one(10, self.name, self.info, *self.args, dry_run=dry_run)
            return result, opening, unlinking, closing, stating

    def test_deletion_requires_lock_and_fresh_inode_match(self):
        result, opening, unlinking, closing, stating = self.run_delete()
        self.assertEqual(result, ("removed", 50))
        self.assertEqual(opening.call_args.kwargs, {"dir_fd": 10})
        unlinking.assert_called_once_with(self.name, dir_fd=10)
        closing.assert_called_once_with(50)
        stating.assert_called_once_with(self.name, dir_fd=10, follow_symlinks=False)

    def test_dry_run_never_unlinks(self):
        result, opening, unlinking, closing, stating = self.run_delete(dry_run=True)
        self.assertEqual(result, ("would_remove", 50))
        unlinking.assert_not_called()
        closing.assert_called_once()

    def test_locked_session_is_preserved(self):
        result, opening, unlinking, closing, stating = self.run_delete(lock_error=BlockingIOError())
        self.assertEqual(result, ("skip_locked", 0))
        unlinking.assert_not_called()
        closing.assert_called_once()

    def test_inode_replacement_is_preserved(self):
        replaced = types.SimpleNamespace(**dict(vars(self.info), st_ino=6))
        for key in ("opened", "current"):
            result, opening, unlinking, closing, stating = self.run_delete(**{key: replaced})
            self.assertEqual(result, ("skip_race", 0))
            unlinking.assert_not_called()

    def test_fresh_activity_after_scanning_is_preserved(self):
        recent = types.SimpleNamespace(**dict(vars(self.info), st_mtime=1001))
        for key in ("opened", "current"):
            result, opening, unlinking, closing, stating = self.run_delete(**{key: recent})
            self.assertEqual(result, ("skip_recent", 0))
            unlinking.assert_not_called()

    def run_scan(self, overlap=False):
        fake_fcntl = types.SimpleNamespace(
            LOCK_EX=2, LOCK_NB=4,
            flock=mock.Mock(side_effect=BlockingIOError() if overlap else None))
        entry = types.SimpleNamespace(name=self.name, stat=mock.Mock(return_value=self.info))
        iterator = mock.MagicMock()
        iterator.__enter__.return_value = iter([entry] * 5)
        filesystem = types.SimpleNamespace(f_files=100, f_ffree=30)
        with mock.patch.dict(sys.modules, {"fcntl": fake_fcntl}), \
                mock.patch.object(cleanup, "verify_environment", return_value=(self.info, 33, 33)), \
                mock.patch.object(os, "O_DIRECTORY", 0x10000, create=True), \
                mock.patch.object(os, "O_NOFOLLOW", 0x20000, create=True), \
                mock.patch.object(os, "open", return_value=10), \
                mock.patch.object(os, "fstat", return_value=self.info), \
                mock.patch.object(os, "fstatvfs", return_value=filesystem, create=True), \
                mock.patch.object(os, "scandir", return_value=iterator) as scanning, \
                mock.patch.object(os, "close") as closing, \
                mock.patch.object(cleanup, "delete_one", return_value=("would_remove", 50)) as deleting, \
                mock.patch.object(cleanup, "report") as reporting:
            result = cleanup.run_cleanup(dry_run=True, max_scan=2)
            return result, scanning, closing, deleting, reporting

    def test_diagnostic_scan_limit_and_dry_run_are_respected(self):
        result, scanning, closing, deleting, reporting = self.run_scan()
        self.assertEqual(result["counts"], {"scanned": 2, "would_remove": 2})
        self.assertTrue(result["dry_run"])
        self.assertEqual(result["max_scan"], 2)
        self.assertEqual(deleting.call_count, 2)
        self.assertTrue(deleting.call_args.kwargs["dry_run"])
        closing.assert_called_once_with(10)

    def test_overlapping_cleanup_does_not_scan_or_delete(self):
        result, scanning, closing, deleting, reporting = self.run_scan(overlap=True)
        self.assertEqual(result["status"], "overlap")
        scanning.assert_not_called()
        deleting.assert_not_called()
        closing.assert_called_once_with(10)
        reporting.assert_called_once_with("SKIP_OVERLAP", scheduled=False)

    def test_scheduled_summary_uses_aggregate_syslog_only(self):
        fake_syslog = types.SimpleNamespace(
            LOG_PID=1, LOG_DAEMON=3, LOG_INFO=6, LOG_WARNING=4, LOG_ERR=3,
            openlog=mock.Mock(), syslog=mock.Mock())
        with mock.patch.dict(sys.modules, {"syslog": fake_syslog}), mock.patch("builtins.print") as output:
            cleanup.report("PRUNE_COMPLETE", scheduled=True, counts={"removed": 2})
            output.assert_not_called()
        self.assertEqual(json.loads(fake_syslog.syslog.call_args.args[1]),
                         {"event": "PRUNE_COMPLETE", "counts": {"removed": 2}})

    def test_errors_never_log_private_exception_text(self):
        error = OSError(2, "private_session_identifier")
        with mock.patch.object(sys, "argv", ["cleanup", "--scheduled"]), \
                mock.patch.object(cleanup, "run_cleanup", side_effect=error), \
                mock.patch.object(cleanup, "report") as reporting:
            self.assertEqual(cleanup.main(), 1)
        self.assertNotIn("private_session_identifier", str(reporting.call_args))
        self.assertEqual(reporting.call_args.kwargs["errno"], 2)

    def test_cron_has_half_hour_schedule_and_isolated_absolute_command(self):
        text = (ROOT / "deploy/session_cleanup.cron").read_text()
        entries = [line for line in text.splitlines() if line.startswith("*/")]
        self.assertEqual(len(entries), 1)
        fields = entries[0].split()
        self.assertEqual(fields[:6], ["*/30", "*", "*", "*", "*", "root"])
        self.assertIn("/usr/local/sbin/web-amr-session-cleanup", fields)
        self.assertIn("--scheduled", fields)
        self.assertIn("-I", fields)
        self.assertIn("-B", fields)
        self.assertNotIn("--dry-run", fields)
        self.assertNotIn("--max-scan", fields)


class InstallerTests(unittest.TestCase):
    def cron(self):
        return (ROOT / "deploy/session_cleanup.cron").read_bytes().replace(b"\r\n", b"\n")

    def test_exact_reviewed_cron_is_accepted(self):
        self.assertEqual(installer.validate_cron(self.cron()), self.cron().decode("ascii"))

    def test_changed_schedule_or_command_is_rejected(self):
        for data in (self.cron().replace(b"*/30", b"*"),
                     self.cron().replace(b" --scheduled", b" --scheduled --max-scan 1000"),
                     self.cron().replace(b"* * * * root ", b"* * * * nobody ")):
            with self.assertRaises(RuntimeError):
                installer.validate_cron(data)

    def test_crlf_or_missing_newline_is_rejected(self):
        for data in (self.cron().replace(b"\n", b"\r\n"), self.cron().rstrip(b"\n")):
            with self.assertRaises(RuntimeError):
                installer.validate_cron(data)

    def test_extra_cron_commands_or_environment_are_rejected(self):
        for data in (self.cron() + b"* * * * * root /bin/true\n",
                     self.cron() + b"PYTHONPATH=/tmp\n"):
            with self.assertRaises(RuntimeError):
                installer.validate_cron(data)


if __name__ == "__main__":
    unittest.main()
