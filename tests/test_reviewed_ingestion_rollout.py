"""Offline policy tests; never invokes SSH, MariaDB or privileged deployment."""
import importlib.util
import json
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest import mock

ROOT = Path(__file__).resolve().parents[1]
SPEC = importlib.util.spec_from_file_location("reviewed_ingestion", ROOT / "deploy/reviewed_ingestion_rollout.py")
rollout = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(rollout)


def encoded_delta(changes):
    return b"".join(action.encode() + b"\0" + name.encode() + b"\0" for name, action in changes.items())


class ReviewedIngestionTests(unittest.TestCase):
    def test_only_two_ingestion_classes_are_runtime(self):
        self.assertEqual(len(rollout.RUNTIME), 2)
        self.assertTrue(all(name.startswith("application/") for name in rollout.RUNTIME))
        self.assertFalse(set(rollout.RUNTIME) & set(rollout.EXCLUSIONS))
        self.assertEqual(set(rollout.EXCLUSIONS),
                         {"database/live_meter_data_unique_meter_id.sql",
                          "http_post_server.php", "http_post_server - Copy.php"})

    def test_exact_reviewed_delta(self):
        self.assertEqual(rollout.validate_delta(encoded_delta(rollout.EXPECTED_DELTA)), list(rollout.RUNTIME))

    def test_extra_or_missing_path_is_rejected(self):
        for changes in (
            dict(rollout.EXPECTED_DELTA, **{"application/config/database.php": "M"}),
            {name: action for name, action in rollout.EXPECTED_DELTA.items() if name != rollout.RUNTIME[0]},
        ):
            with self.assertRaises(RuntimeError):
                rollout.validate_delta(encoded_delta(changes))

    def test_changed_action_and_duplicate_path_are_rejected(self):
        changes = dict(rollout.EXPECTED_DELTA)
        changes[rollout.RUNTIME[0]] = "A"
        with self.assertRaises(RuntimeError):
            rollout.validate_delta(encoded_delta(changes))
        with self.assertRaises(RuntimeError):
            rollout.validate_delta(encoded_delta(rollout.EXPECTED_DELTA)
                                   + b"M\0" + rollout.RUNTIME[0].encode() + b"\0")

    def test_malformed_delta_is_rejected(self):
        for data in (b"", b"M\0path", b"M\0path\0extra\0"):
            with self.assertRaises(RuntimeError):
                rollout.validate_delta(data)

    def test_source_hashes_match_approved_local_commit(self):
        blobs = {name: subprocess.check_output(
            ["git", "-C", str(ROOT), "show", rollout.TARGET + ":" + name])
            for name in rollout.SOURCE_HASHES}
        rollout.validate_source(blobs)
        altered = dict(blobs)
        altered[rollout.RUNTIME[0]] += b"\n"
        with self.assertRaises(RuntimeError):
            rollout.validate_source(altered)
        with self.assertRaises(RuntimeError):
            rollout.validate_source({})

    @mock.patch.object(rollout, "run", return_value=b'["localhost","meter_reading","3306"]')
    def test_database_preflight_requires_exact_index(self, _run):
        with mock.patch.object(rollout, "sql", side_effect=[
            "11.8.6-MariaDB", "0\t1\tmeter_id", "0"
        ]):
            self.assertFalse(rollout.verify_database()["schema_changes"])
        for bad in ("", "1\t1\tmeter_id", "0\t1\tlocation\n0\t2\tmeter_id"):
            with mock.patch.object(rollout, "sql", side_effect=["11.8.6-MariaDB", bad]):
                with self.assertRaises(RuntimeError):
                    rollout.verify_database()

    def test_runtime_database_target_cannot_change(self):
        for values in (["remote", "meter_reading", "3306"],
                       ["localhost", "another_database", "3306"],
                       ["localhost", "meter_reading", "3307"]):
            with mock.patch.object(rollout, "run", return_value=json.dumps(values).encode()):
                with self.assertRaises(RuntimeError):
                    rollout.verify_database()

    def test_backup_is_private_checksummed_and_never_overwritten(self):
        with tempfile.TemporaryDirectory() as temporary:
            root = Path(temporary)
            def dump(args, **kwargs):
                filename = next(str(arg).split("=", 1)[1] for arg in args
                                if str(arg).startswith("--result-file="))
                Path(filename).write_bytes(b"-- Synthetic backup fixture\n" + b"x" * 2048
                                          + b"\n-- Dump completed on synthetic-test\n")
                return b""
            with mock.patch.object(rollout, "run", side_effect=dump):
                result = rollout.backup_database(root)
                self.assertGreater(result["bytes"], 1000)
                self.assertEqual(result["sha256"], rollout.digest((root / "meter_reading.sql").read_bytes()))
                with self.assertRaises(RuntimeError):
                    rollout.backup_database(root)

    def test_incomplete_dump_prevents_rollout(self):
        with tempfile.TemporaryDirectory() as temporary:
            root = Path(temporary)
            def incomplete(args, **kwargs):
                (root / "meter_reading.sql").write_bytes(b"x" * 2048)
                return b""
            with mock.patch.object(rollout, "run", side_effect=incomplete):
                with self.assertRaises(RuntimeError):
                    rollout.backup_database(root)


if __name__ == "__main__":
    unittest.main()
