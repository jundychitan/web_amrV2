#!/usr/bin/python3
"""One reviewed MARIGOLD ingestion rollout; no schema changes or LP operations.

Run on MARIGOLD as root, from a protected operator bundle. Without --apply,
only review/testing is performed. The installed deployer's protected policy
is never modified; its normal backup/apply/state/rollback API is reused.
"""
import argparse
import collections
import datetime
import hashlib
import importlib.machinery
import importlib.util
import json
import os
from pathlib import Path
import socket
import stat
import subprocess
import sys
import time
import uuid

BASELINE = "561c4e96b8ebf877040bb0ed7440f8fd7153279a"
TARGET = "8f2ea8f34455748873e236eb6832fe32cb964b09"
RELEASE = "/srv/web-amr/releases/test-reference-20261109"
RUNTIME = (
    "application/libraries/Meter_reading_payload.php",
    "application/models/Meter_ingest_model.php",
)
EXPECTED_DELTA = {
    RUNTIME[0]: "M", RUNTIME[1]: "M",
    "database/live_meter_data_unique_meter_id.sql": "A",
    "http_post_server.php": "M",
    "http_post_server - Copy.php": "A",
    "tests/meter_ingest_payload_test.php": "M",
}
SOURCE_HASHES = {
    RUNTIME[0]: "cd3538929e4401622604f3a44a82a9c6583893f237ceec79bf647190d7b656cc",
    RUNTIME[1]: "e8b3a8d242bb73647f68bf9140c3864776ff397387effec9ac203a261b40fc85",
    "database/live_meter_data_unique_meter_id.sql": "cfe82a37e13d65ece0859b94a80d2f5103918566277ba6e4d3773cecf242fbb7",
    "http_post_server.php": "a9d6fc2c4fb7941714f29e7a3034c61a2632feb49a5d1d61794c38d4847eae12",
    "http_post_server - Copy.php": "f7f65a5727016bdb0e09f13fd4c2c1e2e6c34411ed9ab06e6bf76a2bdb9436c8",
    "tests/meter_ingest_payload_test.php": "f1f7010018899b597b11efebc2ea97c695896b004b3057ee53fa1f300202a8e7",
}
BEFORE_HASHES = {
    RUNTIME[0]: "1dd281b3b00520e159a9aa1c856090276f27fdad71c578c47021dd08f591b00b",
    RUNTIME[1]: "5c8e896eb6b1e6156fd9e119d71e55926c763e43ccb5e4df430b47685a321246",
}
EXCLUSIONS = {
    "database/live_meter_data_unique_meter_id.sql": "No-op: required production unique index already exists; no DELETE/ALTER.",
    "http_post_server.php": "Unused legacy receiver; preserve Apache/CodeIgniter ingestion and absent live file.",
    "http_post_server - Copy.php": "Unused legacy copy; keep absent from live release.",
}


def require(condition, message):
    if not condition:
        raise RuntimeError(message)


def digest(data):
    return hashlib.sha256(data).hexdigest()


def validate_delta(data):
    fields = data.split(b"\0")
    require(fields[-1:] == [b""] and len(fields) % 2 == 1, "Invalid Git delta format.")
    changes = {}
    for index in range(0, len(fields) - 1, 2):
        action, name = fields[index].decode(), fields[index + 1].decode()
        require(name not in changes, "Duplicate delta path.")
        changes[name] = action
    require(changes == EXPECTED_DELTA, "Source delta differs from the exact approved six paths.")
    return list(RUNTIME)


def validate_source(blobs):
    require(set(blobs) == set(SOURCE_HASHES), "Incomplete approved source.")
    for name, expected in SOURCE_HASHES.items():
        require(digest(blobs[name]) == expected, "Approved source hash mismatch: " + name)


def run(args, capture=True, timeout=600):
    result = subprocess.run(list(map(str, args)), capture_output=capture, timeout=timeout, check=False)
    require(result.returncode == 0, "Operator command failed: " + str(args[0]))
    return result.stdout if capture else b""


def sql(query):
    return run(["/usr/bin/mariadb", "--batch", "--skip-column-names",
                "--execute", "SET SESSION max_statement_time=10; " + query]).decode().strip()


def verify_database():
    runtime = run([
        "/usr/bin/systemd-run", "--quiet", "--wait", "--pipe",
        "--property=EnvironmentFile=/etc/web-amr/web-amr.env",
        "/usr/bin/php8.4", "-r",
        'echo json_encode(array(getenv("AMR_DB_HOST"),getenv("AMR_DB_NAME"),getenv("AMR_DB_PORT")));',
    ])
    host, database, port = json.loads(runtime)
    require(host in ("localhost", "127.0.0.1") and database == "meter_reading"
            and str(port) in ("3306", ""), "Unexpected application database target.")
    version = sql("SELECT VERSION();")
    require(version.startswith("11.8.") and "MariaDB" in version, "Wrong MariaDB series.")
    index = sql("SELECT NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME FROM information_schema.STATISTICS "
                "WHERE TABLE_SCHEMA='meter_reading' AND TABLE_NAME='live_meter_data' "
                "AND INDEX_NAME='uq_live_meter_data_meter_id' ORDER BY SEQ_IN_INDEX;")
    require(index == "0\t1\tmeter_id", "Required unique meter_id index is absent or different.")
    engines = sql("SELECT COUNT(*) FROM information_schema.TABLES "
                  "WHERE TABLE_SCHEMA='meter_reading' AND TABLE_TYPE='BASE TABLE' AND ENGINE <> 'InnoDB';")
    require(engines == "0", "Nontransactional tables require a different backup procedure.")
    return {"version": version, "database": database, "unique_index": index, "schema_changes": False}


def protected_file(path):
    metadata = path.lstat()
    require(stat.S_ISREG(metadata.st_mode) and not path.is_symlink()
            and metadata.st_uid == 0 and not metadata.st_mode & 0o022,
            "Operator/deployer input must be a root-owned protected regular file.")


def load_deployer():
    path = Path("/usr/local/sbin/web-amr-deploy")
    protected_file(path)
    loader = importlib.machinery.SourceFileLoader("installed_amr_deployer", str(path))
    spec = importlib.util.spec_from_loader(loader.name, loader)
    module = importlib.util.module_from_spec(spec)
    loader.exec_module(module)
    return module


def backup_database(directory):
    destination = directory / "meter_reading.sql"
    require(not destination.exists(), "Refusing to overwrite database backup.")
    run(["/usr/bin/mariadb-dump", "--single-transaction", "--routines", "--events",
         "--triggers", "--hex-blob", "--result-file=" + str(destination), "meter_reading"])
    os.chmod(destination, 0o600)
    require(destination.stat().st_size > 1000, "Database dump is unexpectedly empty.")
    checksum = hashlib.sha256()
    with destination.open("rb") as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            checksum.update(chunk)
        stream.seek(max(0, destination.stat().st_size - 8192))
        require(b"Dump completed" in stream.read(), "Database dump completion marker missing.")
    (directory / "meter_reading.sql.sha256").write_text(checksum.hexdigest() + "  meter_reading.sql\n")
    return {"path": str(destination), "bytes": destination.stat().st_size, "sha256": checksum.hexdigest()}


def observe_access(offset):
    path = Path("/var/log/apache2/web-amr-access.log")
    counts = collections.Counter()
    if path.is_file():
        with path.open("rb") as stream:
            stream.seek(min(offset, path.stat().st_size))
            for line in stream.read(4 * 1024 * 1024).decode("utf-8", "replace").splitlines():
                fields = line.split('"')
                if len(fields) > 2 and "http_post_server.php" in fields[1]:
                    status = fields[2].strip().split()
                    if status and status[0].isdigit():
                        counts[status[0]] += 1
    return dict(counts)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--apply", action="store_true")
    args = parser.parse_args()
    require(hasattr(os, "geteuid") and os.geteuid() == 0, "Run as the root operator on MARIGOLD.")
    require(socket.gethostname().split(".")[0] == "mamasitas", "Wrong deployment host.")
    os.umask(0o077)
    protected_file(Path(__file__).resolve())
    fixture = Path(__file__).with_name("meter_ingest_temporary_db_test.php")
    protected_file(fixture)
    config_path = Path("/var/lib/web-amr-deploy/config.json")
    protected_file(config_path)
    config = json.loads(config_path.read_text())
    require(config["remote"] == "git@github.com:jundychitan/web_amrV2.git", "Unexpected source remote.")
    require(config["storage"] == "/var/lib/web-amr-deploy"
            and config["repo"] == "/opt/web-amr-deploy/work/repo"
            and config["user"] == "web-amr-deploy", "Unexpected deployment account/paths.")
    import fcntl
    module = load_deployer()
    workflow = module.Workflow(config)
    with (workflow.storage / "deployment.lock").open("a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        state = workflow.state()
        workflow.status()
        require(str(workflow.release()) == RELEASE, "Active release differs from reviewed installation.")
        for name in ("http_post_server.php", "http_post_server - Copy.php", "connection.php", "connection_robinsons.php"):
            require(not (Path(RELEASE) / name).exists() and not (Path(RELEASE) / name).is_symlink(),
                    "Unexpected legacy receiver/connection file in active release.")
        if state["commit"] == TARGET:
            for name in RUNTIME:
                module.require_hash(module.safe_path(RELEASE, name), SOURCE_HASHES[name], name)
            workflow.health()
            print("ALREADY_DEPLOYED", TARGET)
            return
        require(state["commit"] == BASELINE, "Baseline changed; obtain a new review.")
        for name in RUNTIME:
            require(state["managed"].get(name) == BEFORE_HASHES[name], "Baseline ingestion hash differs.")
        require(workflow.fetch() == TARGET, "Remote main changed; obtain a new review.")
        validate_delta(workflow.git("diff", "--no-renames", "--name-status", "-z", BASELINE, TARGET))
        tree = workflow.tree(TARGET)
        blobs = {name: workflow.blob(tree[name]) for name in SOURCE_HASHES}
        validate_source(blobs)
        changes = [{"path": name, "action": "M", "data": blobs[name],
                    "target": SOURCE_HASHES[name]} for name in RUNTIME]
        module.validate_delta(changes, state["managed"], RELEASE)
        database = verify_database()
        workflow.health()
        directory = workflow.storage / ("reviewed-ingestion-" + datetime.datetime.now(
            datetime.timezone.utc).strftime("%Y%m%dT%H%M%SZ") + "-" + uuid.uuid4().hex[:8])
        directory.mkdir(mode=0o700)
        receipt = {"baseline": BASELINE, "target": TARGET, "runtime": list(RUNTIME),
                   "source_sha256": SOURCE_HASHES, "protected_exclusions": EXCLUSIONS,
                   "database": database, "status": "testing", "permanent_schema_modified": False}
        module.write_json(directory / "receipt.json", receipt)
        print("REVIEW_RECEIPT", directory / "receipt.json", flush=True)
        workflow.tests(TARGET, changes)
        workspace = Path(config["work"]) / ("ingestion-test-" + uuid.uuid4().hex)
        workflow.git("worktree", "add", "--detach", str(workspace), TARGET)
        try:
            run(["/usr/bin/php8.4", workspace / "tests/meter_ingest_payload_test.php"], capture=False)
            run(["/usr/bin/php8.4", fixture, workspace], capture=False)
        finally:
            workflow.git("worktree", "remove", "--force", str(workspace))
        receipt["status"] = "tests-passed"
        module.write_json(directory / "receipt.json", receipt)
        if not args.apply:
            print("REVIEW_TESTS_OK", TARGET, "no application files changed")
            return
        receipt["database_backup"] = backup_database(directory)
        module.write_json(directory / "receipt.json", receipt)
        # Recheck all assumptions immediately before the official apply method.
        require(workflow.state()["commit"] == BASELINE, "Deployment baseline changed during verification.")
        verify_database()
        module.validate_delta(changes, state["managed"], RELEASE)
        access = Path("/var/log/apache2/web-amr-access.log")
        offset = access.stat().st_size if access.exists() else 0
        receipt["status"] = "applying"
        module.write_json(directory / "receipt.json", receipt)
        try:
            workflow.apply(state, TARGET, changes)
        except BaseException:
            receipt["status"] = "apply-failed-see-installed-deployer-recovery"
            module.write_json(directory / "receipt.json", receipt)
            raise
        receipt["status"] = "deployed"
        receipt["file_backup"] = workflow.state().get("last_backup")
        module.write_json(directory / "receipt.json", receipt)
        workflow.status()
        for name in RUNTIME:
            module.require_hash(module.safe_path(RELEASE, name), SOURCE_HASHES[name], name)
        print("OBSERVE_NATURAL_GATEWAY_TRAFFIC_60_SECONDS", flush=True)
        time.sleep(60)
        receipt["natural_gateway_status_counts"] = observe_access(offset)
        module.write_json(directory / "receipt.json", receipt)
        print("NATURAL_GATEWAY_STATUS_COUNTS", json.dumps(receipt["natural_gateway_status_counts"]), flush=True)
        # Use update(check only) under the already held deployment lock. It must
        # now see an empty source delta; no protected policy was weakened.
        workflow.update(apply=False)
        receipt["status"] = "verified"
        module.write_json(directory / "receipt.json", receipt)
        print("REVIEWED_INGESTION_DEPLOYMENT_OK", TARGET, "receipt", directory / "receipt.json", flush=True)


if __name__ == "__main__":
    try:
        main()
    except (RuntimeError, OSError, ValueError, subprocess.SubprocessError) as error:
        # No database rows, request values or native subprocess stderr.
        print("STOP:", error, file=sys.stderr)
        sys.exit(1)
