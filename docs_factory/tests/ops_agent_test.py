#!/usr/bin/env python3
"""End-to-end test of the dashboard job service (scripts/vps_ops_agent.py) with a real
restic 0.16.4 repository in a sandbox. Fake mysqldump, docker, curl, and flock stand in
for the server's tools; nothing touches the network apart from a one-time restic download
into a temporary cache folder (shared with offsite_backup_test.sh).

    python3 docs_factory/tests/ops_agent_test.py
"""

import bz2
import json
import os
import platform
import shutil
import stat
import subprocess
import sys
import tempfile
import urllib.request
from pathlib import Path

REPO = Path(__file__).resolve().parents[2]
RESTIC_VERSION = "0.16.4"
passed = 0


def check(condition, label):
    global passed
    if not condition:
        raise AssertionError("FAIL " + label)
    passed += 1
    print("PASS " + label)


def restic_binary():
    found = shutil.which("restic")
    if found and subprocess.run([found, "version"], capture_output=True, text=True).stdout.startswith(f"restic {RESTIC_VERSION} "):
        return found
    platforms = {("Darwin", "arm64"): "darwin_arm64", ("Darwin", "x86_64"): "darwin_amd64",
                 ("Linux", "x86_64"): "linux_amd64", ("Linux", "aarch64"): "linux_arm64"}
    name = platforms[(platform.system(), platform.machine())]
    cache = Path(os.environ.get("TMPDIR", "/tmp")) / "hoakit-test-tools"
    binary = cache / f"restic_{RESTIC_VERSION}_{name}"
    if not binary.exists():
        cache.mkdir(parents=True, exist_ok=True)
        url = f"https://github.com/restic/restic/releases/download/v{RESTIC_VERSION}/restic_{RESTIC_VERSION}_{name}.bz2"
        with urllib.request.urlopen(url) as response:
            binary.write_bytes(bz2.decompress(response.read()))
        binary.chmod(0o755)
    return str(binary)


sandbox = Path(tempfile.mkdtemp())
try:
    code, data, ops = sandbox / "www", sandbox / "data", sandbox / "ops"
    fake = sandbox / "bin"
    for folder in (code / "scripts", fake):
        folder.mkdir(parents=True)
    for script in ["vps_ops_agent.py", "vps_ops_setup.sh", "vps_offsite_lib.sh", "vps_offsite_backup.sh",
                   "vps_offsite_admin.sh", "vps_offsite_setup.sh", "vps_offsite_schedule.sh",
                   "vps_db_dump_lib.sh", "vps_backup.sh"]:
        shutil.copy2(REPO / "scripts" / script, code / "scripts" / script)
    (code / "docker-compose.prod.yml").write_text("# mounts /var/hoakit-ops\n")
    (code / ".env").write_text("DB_NAME=hoa_kit\nDB_USER=u\nDB_PASSWORD=p\n")

    assn = "940437614505CPLAKE"
    member = data / "userfiles" / assn
    (member / "documents" / "Directors_Handbook").mkdir(parents=True)
    (member / "governing_docs").mkdir()
    (data / "userfiles" / "(Not yet determined)").mkdir()
    (data / "publications").mkdir()
    (data / "authorfiles").mkdir()
    handbook = member / "documents" / "Directors_Handbook" / "Directors Handbook.md"
    handbook.write_text("# Handbook version 1\n")
    (member / "governing_docs" / "Bylaws.pdf").write_bytes(b"%PDF bylaws")
    (member / f"Profile_{assn}.json").write_text('{"assn_name": {"value": "Cypress Point Lakes"}}')

    os.symlink(restic_binary(), fake / "restic")
    scripts = {
        "mysqldump": "#!/bin/bash\nprintf -- '-- MySQL dump\\nCREATE TABLE `users` (id int);\\n-- Dump completed\\n'\n",
        "docker": "#!/bin/bash\necho \"docker: $*\" >> \"$FAKE_LOG\"\n"
                  "if [[ \"$*\" == *\" logs \"* ]]; then\n"
                  "  echo 'hoa_web  | [php:error] PHP Fatal error:  Uncaught Error in /var/www/html/pages/x.php'\n"
                  "  echo 'hoa_web  | 127.0.0.1 - - \"GET / HTTP/1.1\" 200'\n"
                  "  echo 'hoa_web  | PHP Warning:  Undefined variable $y'\n"
                  "  echo \"hoa_web  | [php:error] [client 1.2.3.4:5] script '/var/www/html/phpinfo.php' not found or unable to stat\"\n"
                  "  echo 'hoa_web  | [authz_core:error] [client 1.2.3.4:5] AH01630: client denied by server configuration: /var/www/html/.env.bak'\n"
                  "  echo 'hoa_web  | [php:notice] HOAKIT ERROR: Directors Handbook.md could not be converted to html'\n"
                  "elif [[ \"$*\" == *housekeeping.php* ]]; then\n"
                  "  echo 'Test-publish output older than 60 days: removed 3 item(s), 24.1 MB.'\n"
                  "  echo 'Cleanup complete: 3 item(s) removed, 24.1 MB freed.'\n"
                  "else cat > /dev/null; fi\n",
        "curl": "#!/bin/bash\nexit 0\n",
        "flock": "#!/bin/bash\nexit 0\n",
    }
    for name, body in scripts.items():
        (fake / name).write_text(body)
        (fake / name).chmod(0o755)

    env_file, password_file = sandbox / "offsite.env", sandbox / "restic-password"
    env_file.write_text(f"RESTIC_REPOSITORY={sandbox / 'repo'}\n")
    env = dict(os.environ, PATH=f"{fake}:{os.environ['PATH']}", FAKE_LOG=str(sandbox / "calls.log"),
               HOAKIT_OPS_DIR=str(ops), HOAKIT_CODE_PATH=str(code), HOAKIT_DATA_ROOT=str(data),
               HOAKIT_BACKUP_ROOT=str(sandbox / "backups"), OFFSITE_STATE=str(sandbox / "state"),
               OFFSITE_ENV_FILE=str(env_file), OFFSITE_PASSWORD_FILE=str(password_file),
               OFFSITE_LOG=str(sandbox / "offsite.log"), HOAKIT_WEB_OWNER=f"{os.getuid()}:{os.getgid()}")
    agent = [sys.executable, str(code / "scripts" / "vps_ops_agent.py")]

    def sh(*args, extra=None):
        return subprocess.run([str(arg) for arg in args], env={**env, **(extra or {})}, capture_output=True, text=True)

    job_number = 0

    def submit(action, params=None, raw=None):
        global job_number
        job_number += 1
        job_id = f"20261026-1900{job_number:02d}-abc{job_number:03x}"
        body = raw if raw is not None else json.dumps({"action": action, "params": params or {},
                                                       "requested_by": "admin@example.test"})
        (ops / "requests" / f"{job_id}.json").write_text(body)
        result = subprocess.run(agent + ["process"], env=env, capture_output=True, text=True)
        assert result.returncode == 0, result.stderr
        return json.loads((ops / "status" / "jobs" / f"{job_id}.json").read_text())

    print("A: setup")
    result = sh("bash", code / "scripts" / "vps_ops_setup.sh", extra={"OPS_SKIP_SYSTEM": "1"})
    check(result.returncode == 0 and (ops / "requests").is_dir() and (ops / "status" / "jobs").is_dir(), "job folders created")
    check(stat.S_IMODE((ops / "requests").stat().st_mode) == 0o700 and stat.S_IMODE((ops / "work").stat().st_mode) == 0o711,
          "request and scratch folders are private")
    check(sh("bash", code / "scripts" / "vps_ops_setup.sh", extra={"OPS_SKIP_SYSTEM": "1"}).returncode == 0, "setup is safe to re-run")
    check(sh("bash", code / "scripts" / "vps_offsite_setup.sh", extra={"OFFSITE_SKIP_SYSTEM": "1"}).returncode == 0, "off-site repository created")

    print("\nB: dashboard buttons")
    job = submit("backup_now")
    check(job["state"] == "succeeded" and job["summary"] == "Off-site backup complete." and job["requested_by"] == "admin@example.test",
          "Back up now succeeds and records who asked")
    status = json.loads((ops / "status" / "status.json").read_text())
    snapshots = status["offsite"]["snapshots"]
    check(len(snapshots) == 1 and " OK " in status["offsite"]["last_result"] and status["site_ok"], "status shows the new snapshot and last result")
    check(status["data_bytes"] > 0 and status["disk"]["free_bytes"] > 0 and status["offsite"]["stored_bytes"] > 0, "status shows data, disk, and storage sizes")
    errors = json.loads((ops / "status" / "errors.json").read_text())
    check(errors["lines"] == ["[php:error] PHP Fatal error:  Uncaught Error in /var/www/html/pages/x.php", "PHP Warning:  Undefined variable $y",
                              "[php:notice] HOAKIT ERROR: Directors Handbook.md could not be converted to html"],
          "recent errors keep error lines and app-reported failures, without the container prefix or refused bot probes")
    job = submit("verify")
    check(job["state"] == "succeeded" and "Restore test passed" in job["output"], "Test a restore passes")
    job = submit("test_alert")
    check(job["state"] == "succeeded" and "send_alert_cli.php" in (sandbox / "calls.log").read_text(), "Send test alert runs")
    first_snapshot = snapshots[0]

    print("\nC: browse a backup")
    job = submit("list_files", {"assn_id": assn, "snapshot": first_snapshot["short_id"]})
    paths = [entry["path"] for entry in job["result"]["entries"]]
    check(job["state"] == "succeeded" and "documents/Directors_Handbook/Directors Handbook.md" in paths
          and "governing_docs/Bylaws.pdf" in paths and f"Profile_{assn}.json" in paths, "file list shows the association's files")
    check(all(not path.startswith("/") for path in paths), "paths are relative to the association folder")

    print("\nD: restore beside the current files")
    handbook.write_text("# Handbook version 2\n")
    job = submit("restore", {"assn_id": assn, "snapshot": first_snapshot["id"],
                             "path": "documents/Directors_Handbook/Directors Handbook.md", "mode": "alongside"})
    location = member / job["result"]["location"]
    check(job["state"] == "succeeded" and location.read_text() == "# Handbook version 1\n", "single document restored beside the original")
    check(location.parts[-3].startswith("Restored ") and location.relative_to(member).parts[0] == "documents",
          "restored copy is inside the association's documents, in a dated folder")
    check(handbook.read_text() == "# Handbook version 2\n", "current document unchanged")
    job = submit("restore", {"assn_id": assn, "snapshot": first_snapshot["id"], "path": "", "mode": "alongside"})
    whole = member / job["result"]["location"]
    check(job["state"] == "succeeded" and (whole / "governing_docs" / "Bylaws.pdf").read_bytes() == b"%PDF bylaws",
          "whole association restored beside the originals")
    shutil.rmtree(member / "documents" / whole.name)

    print("\nE: replace current files")
    (member / "governing_docs" / "Bylaws.pdf").write_bytes(b"%PDF damaged")
    (member / "governing_docs" / "added later.pdf").write_bytes(b"%PDF new")
    job = submit("restore", {"assn_id": assn, "snapshot": first_snapshot["id"], "path": "governing_docs", "mode": "replace"})
    check(job["state"] == "succeeded" and (member / "governing_docs" / "Bylaws.pdf").read_bytes() == b"%PDF bylaws"
          and not (member / "governing_docs" / "added later.pdf").exists(), "folder replaced with the backup version")
    saved = Path(job["result"]["saved_as"])
    check((saved / "data" / "userfiles" / assn / "governing_docs" / "added later.pdf").read_bytes() == b"%PDF new"
          and "pre-restore" in saved.name, "replaced files were saved first in a pre-restore backup")
    check(handbook.read_text() == "# Handbook version 2\n", "files outside the restored folder untouched")
    job = submit("restore", {"assn_id": assn, "snapshot": first_snapshot["id"],
                             "path": "documents/Directors_Handbook/Directors Handbook.md", "mode": "replace"})
    check(job["state"] == "succeeded" and handbook.read_text() == "# Handbook version 1\n", "single document replaced")
    check(not any((ops / "work").iterdir()), "restore scratch space cleaned up")

    print("\nF: refused requests")
    for params, expected, label in [
        ({"assn_id": "../etc", "snapshot": first_snapshot["id"], "path": "", "mode": "alongside"}, "valid association", "invalid association ID"),
        ({"assn_id": "(Not yet determined)", "snapshot": first_snapshot["id"], "path": "", "mode": "alongside"}, "valid association", "malformed member folder"),
        ({"assn_id": "995517947123REDWOO", "snapshot": first_snapshot["id"], "path": "", "mode": "alongside"}, "no folder", "association without a folder"),
        ({"assn_id": assn, "snapshot": first_snapshot["id"], "path": "../../etc/passwd", "mode": "replace"}, "path isn't valid", "path escaping the folder"),
        ({"assn_id": assn, "snapshot": first_snapshot["id"], "path": "documents/./x", "mode": "replace"}, "path isn't valid", "dot path segment"),
        ({"assn_id": assn, "snapshot": "deadbeef", "path": "", "mode": "alongside"}, "isn't in the off-site", "unknown backup"),
        ({"assn_id": assn, "snapshot": "x; rm -rf /", "path": "", "mode": "alongside"}, "valid backup ID", "malformed backup ID"),
        ({"assn_id": assn, "snapshot": first_snapshot["id"], "path": "missing.pdf", "mode": "alongside"}, "isn't in the selected backup", "file not in the backup"),
        ({"assn_id": assn, "snapshot": first_snapshot["id"], "path": "", "mode": "overwrite"}, "Choose whether", "unknown restore mode"),
    ]:
        job = submit("restore", params)
        check(job["state"] == "failed" and expected in job["summary"], f"refused: {label}")
    job = submit("shell", {"command": "id"})
    check(job["state"] == "failed" and "doesn't perform" in job["summary"], "refused: action not on the allowed list")
    job = submit("backup_now", raw="{not json")
    check(job["state"] == "failed" and "could not be read" in job["summary"], "refused: malformed request")
    secret = sandbox / "secret.txt"
    secret.write_text("TOP SECRET")
    os.symlink(secret, ops / "requests" / "20261026-200000-aaaaaa.json")
    subprocess.run(agent + ["process"], env=env, check=True)
    job = json.loads((ops / "status" / "jobs" / "20261026-200000-aaaaaa.json").read_text())
    check(job["state"] == "failed" and "TOP SECRET" not in json.dumps(job) and secret.exists(), "refused: linked request file is never read")
    (ops / "requests" / "not-a-job.json").write_text("{}")
    subprocess.run(agent + ["process"], env=env, check=True)
    check(not (ops / "requests" / "not-a-job.json").exists() and not (ops / "status" / "jobs" / "not-a-job.json").exists(),
          "files that aren't requests are discarded unread")

    print("\nG: queue housekeeping")
    stale = ops / "status" / "jobs" / "20261026-210000-bbbbbb.json"
    stale.write_text(json.dumps({"id": stale.stem, "action": "backup_now", "state": "running"}))
    subprocess.run(agent + ["process"], env=env, check=True)
    check(json.loads(stale.read_text())["state"] == "failed", "job interrupted by a restart is marked failed")
    for number in range(60):
        (ops / "status" / "jobs" / f"20261026-22{number:04d}-cccccc.json").write_text("{}")
    submit("refresh_status")
    check(len(list((ops / "status" / "jobs").glob("*.json"))) == 50, "job history keeps the newest 50")

    print("\nH: daily cleanup")
    result = sh(*agent, "schedule", "housekeeping")
    queued = [item for item in (ops / "requests").iterdir() if not item.name.startswith(".")]
    check(result.returncode == 0 and len(queued) == 1, "schedule queues one cleanup request")
    subprocess.run(agent + ["process"], env=env, check=True)
    job = json.loads((ops / "status" / "jobs" / f"{queued[0].stem}.json").read_text())
    check(job["state"] == "succeeded" and job["summary"] == "Cleanup complete: 3 item(s) removed, 24.1 MB freed."
          and job["requested_by"] == "Daily schedule", "cleanup runs, reports what it removed, and shows who queued it")
    check("exec -T -u www-data web php docs_factory/utilities/housekeeping.php" in (sandbox / "calls.log").read_text(),
          "cleanup runs as the web user inside the app container")
    check(sh(*agent, "schedule", "restore").returncode != 0, "only scheduled actions can be queued by the timer command")

    print("\nI: clear Recent Errors")
    job = submit("clear_errors")
    errors = json.loads((ops / "status" / "errors.json").read_text())
    check(job["state"] == "succeeded" and errors["cleared_by"] == "admin@example.test" and errors["cleared_at"],
          "clearing records who cleared the list and when")
    logs_calls = [line for line in (sandbox / "calls.log").read_text().splitlines() if " logs " in line]
    check(f"--since {errors['cleared_at']} " in logs_calls[-1], "errors are read only from the moment of clearing")
    (ops / "errors_cleared.json").write_text(json.dumps({"cleared_at": "2026-01-01T00:00:00-08:00", "cleared_by": "someone"}))
    sh(*agent, "status")
    errors = json.loads((ops / "status" / "errors.json").read_text())
    logs_calls = [line for line in (sandbox / "calls.log").read_text().splitlines() if " logs " in line]
    check("--since 72h " in logs_calls[-1] and errors["cleared_at"] == "", "a clear older than three days no longer limits the list")

    print(f"\n{passed} passed")
finally:
    shutil.rmtree(sandbox, ignore_errors=True)
