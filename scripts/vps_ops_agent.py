#!/usr/bin/env python3
"""Server job service behind the Site Administration dashboard's backup, restore, and
error panels. Runs ON THE SERVER as root, started by systemd (installed by
./server-ops.sh setup):

    vps_ops_agent.py process   Run queued dashboard requests (hoakit-ops.path/.service)
    vps_ops_agent.py status    Refresh the dashboard's status and error files (hourly timer)

The web app runs in a container without access to the server, the backup keys, or the
backup password. It may only drop a request file into <ops>/requests/. This service
accepts only the actions in ACTIONS, validates every value, and writes results to
<ops>/status/, which the web app reads. Restored files are written as the web user,
never as root, so links planted in member folders can't redirect writes elsewhere.
"""

import fcntl
import json
import os
import re
import secrets
import shutil
import stat
import subprocess
import sys
import time
from datetime import datetime, timezone
from pathlib import Path

OPS = Path(os.environ.get("HOAKIT_OPS_DIR", "/var/lib/hoakit-ops"))
CODE = Path(os.environ.get("HOAKIT_CODE_PATH", "/var/www/html"))
DATA = Path(os.environ.get("HOAKIT_DATA_ROOT", "/srv/hoakit-data"))
BACKUPS = Path(os.environ.get("HOAKIT_BACKUP_ROOT", "/srv/hoakit-backups"))
BACKUP_KEEP = os.environ.get("HOAKIT_BACKUP_KEEP", "10")
OFFSITE_STATE = Path(os.environ.get("OFFSITE_STATE", "/var/lib/hoakit-offsite"))
WEB_UID, WEB_GID = (int(part) for part in os.environ.get("HOAKIT_WEB_OWNER", "33:33").split(":"))
SCRIPTS = Path(__file__).resolve().parent
COMPOSE = ["docker", "compose", "-f", "docker-compose.prod.yml"]

REQUESTS = OPS / "requests"
STATUS = OPS / "status"
JOBS = STATUS / "jobs"
ERRORS_CLEARED = OPS / "errors_cleared.json"  # When an administrator last cleared Recent Errors
WORK = OPS / "work"
USERFILES = DATA / "userfiles"

ACTIONS = {"refresh_status", "backup_now", "verify", "test_alert", "list_files", "restore", "housekeeping",
           "clear_errors"}
# Actions the server queues for itself on a timer (see the "schedule" command)
SCHEDULED_ACTIONS = {"housekeeping"}
JOB_ID = re.compile(r"^\d{8}-\d{6}-[0-9a-f]{6}$")
ASSN_ID = re.compile(r"^\d{9}[A-Z0-9]{3,30}$")
SNAPSHOT_ID = re.compile(r"^[0-9a-f]{8,64}$")
MAX_REQUEST_BYTES = 16384
MAX_LISTED_FILES = 5000
JOB_HISTORY = 50
# "HOAKIT ERROR:" marks failures the app logs for administrators (for example, a document
# that could not be converted); PHP's error_log() records those at notice level.
ERROR_PATTERN = re.compile(r"PHP (Fatal error|Parse error|Warning|Notice|Deprecated)|Uncaught|\[error\]|:error\]|HOAKIT ERROR:", re.I)
# Requests the server already refused: bots probing for files such as phpinfo.php or .env.
NOISE_PATTERN = re.compile(r"not found or unable to stat|AH01630: client denied by server configuration")


class JobError(Exception):
    """A failure to report to the administrator in plain words."""


def now_iso():
    return datetime.now(timezone.utc).astimezone().isoformat(timespec="seconds")


def write_json(path, data):
    """Write atomically, readable by the web app."""
    path.parent.mkdir(parents=True, exist_ok=True)
    temporary = path.with_name(path.name + ".tmp")
    with open(temporary, "w", encoding="utf-8") as handle:
        json.dump(data, handle, indent=1)
    os.chmod(temporary, 0o644)
    os.replace(temporary, path)


def run(args, timeout, as_web_user=False, cwd=None):
    """Run a command (never through a shell); return (exit code, combined output)."""
    def drop_privileges():
        os.setgroups([])
        os.setgid(WEB_GID)
        os.setuid(WEB_UID)

    try:
        result = subprocess.run(
            [str(arg) for arg in args], cwd=cwd, timeout=timeout, text=True,
            stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
            preexec_fn=drop_privileges if as_web_user and os.geteuid() == 0 else None,
        )
        return result.returncode, result.stdout or ""
    except subprocess.TimeoutExpired as expired:
        return 124, (expired.output or "") + f"\nTimed out after {timeout} seconds."


def tail(text, lines=60):
    return "\n".join(text.strip().splitlines()[-lines:])


def restic(*args, timeout=600):
    return run([SCRIPTS / "vps_offsite_admin.sh", "restic", *args], timeout)


# --- Status --------------------------------------------------------------------------------

def offsite_snapshots():
    code, output = restic("snapshots", "--json", "--host", "hoakit-vps", "--tag", "nightly")
    if code != 0:
        raise JobError("The off-site repository could not be read: " + tail(output, 5))
    snapshots = [{"id": item["id"], "short_id": item["short_id"], "time": item["time"]}
                 for item in json.loads(output.strip().splitlines()[-1] or "[]")]
    return sorted(snapshots, key=lambda item: item["time"], reverse=True)


def refresh_status():
    status = {"generated_at": now_iso()}
    code, _ = run(["curl", "-fsS", "-o", "/dev/null", "--max-time", "15", "http://127.0.0.1/index.php"], 30)
    status["site_ok"] = code == 0

    offsite = {"configured": (OFFSITE_STATE / "last-result").exists() or Path(
        os.environ.get("OFFSITE_ENV_FILE", "/root/.hoakit-offsite.env")).exists()}
    try:
        offsite["last_result"] = (OFFSITE_STATE / "last-result").read_text().strip()
    except OSError:
        offsite["last_result"] = ""
    if offsite["configured"]:
        try:
            offsite["snapshots"] = offsite_snapshots()
            code, output = restic("stats", "--mode", "raw-data", "--json")
            if code == 0:
                offsite["stored_bytes"] = json.loads(output.strip().splitlines()[-1]).get("total_size")
        except (JobError, ValueError, KeyError) as error:
            offsite["error"] = str(error)
    status["offsite"] = offsite

    local = []
    if BACKUPS.is_dir():
        for entry in sorted(BACKUPS.iterdir(), reverse=True):
            match = re.match(r"^(\d{8})-(\d{6})-\d{2}-(.+)$", entry.name)
            if entry.is_dir() and (entry / "COMPLETE").exists() and match:
                when = datetime.strptime(match[1] + match[2], "%Y%m%d%H%M%S").astimezone()
                local.append({"name": entry.name, "time": when.isoformat(timespec="seconds"), "reason": match[3]})
    status["local_backups"] = local

    usage = shutil.disk_usage(DATA if DATA.exists() else "/")
    status["disk"] = {"total_bytes": usage.total, "free_bytes": usage.free}
    code, output = run(["du", "-sk", DATA], 600)
    status["data_bytes"] = int(output.split()[0]) * 1024 if code == 0 and output.split() else None
    write_json(STATUS / "status.json", status)

    # Recent Errors covers 72 hours, or less when an administrator cleared it since then
    since, cleared = "72h", {}
    try:
        cleared = json.loads(ERRORS_CLEARED.read_text())
        if datetime.fromisoformat(cleared["cleared_at"]).timestamp() > time.time() - 72 * 3600:
            since = cleared["cleared_at"]
        else:
            cleared = {}
    except (OSError, ValueError, KeyError, TypeError):
        cleared = {}
    code, output = run([*COMPOSE, "logs", "--since", since, "--no-color", "web"], 120, cwd=CODE)
    lines = [re.sub(r"^\S+\s+\|\s?", "", line) for line in output.splitlines()
             if ERROR_PATTERN.search(line) and not NOISE_PATTERN.search(line)]
    write_json(STATUS / "errors.json", {"generated_at": now_iso(), "lines": lines[-200:],
                                        "available": code == 0, "cleared_at": cleared.get("cleared_at", ""),
                                        "cleared_by": cleared.get("cleared_by", "")})
    return "Status refreshed."


# --- Restore ---------------------------------------------------------------------------------

def association_dir(assn_id):
    if not ASSN_ID.match(str(assn_id)):
        raise JobError("That isn't a valid association ID.")
    folder = USERFILES / assn_id
    if folder.is_symlink() or not folder.is_dir():
        raise JobError(f"Association {assn_id} has no folder on this server.")
    return folder


def relative_path(value):
    value = str(value or "").strip().strip("/")
    if len(value) > 500 or "\x00" in value or any(part in ("", ".", "..") for part in value.split("/") if value):
        raise JobError("That file path isn't valid.")
    return value


def find_snapshot(snapshot_id):
    if not SNAPSHOT_ID.match(str(snapshot_id)):
        raise JobError("That isn't a valid backup ID.")
    for snapshot in offsite_snapshots():
        if snapshot["id"] == snapshot_id or snapshot["short_id"] == snapshot_id:
            return snapshot
    raise JobError("That backup isn't in the off-site repository.")


def list_files(params):
    folder = association_dir(params.get("assn_id"))
    snapshot = find_snapshot(params.get("snapshot"))
    code, output = restic("ls", "--json", "--recursive", snapshot["id"], folder, timeout=900)
    if code != 0:
        raise JobError("The backup's file list could not be read: " + tail(output, 5))
    prefix = str(folder) + "/"
    entries = []
    for line in output.splitlines():
        try:
            node = json.loads(line)
        except ValueError:
            continue
        path = node.get("path", "")
        if node.get("struct_type") == "node" and path.startswith(prefix):
            entries.append({"path": path[len(prefix):], "type": node.get("type"),
                            "size": node.get("size", 0), "mtime": node.get("mtime", "")})
    entries.sort(key=lambda entry: entry["path"].lower())
    result = {"entries": entries[:MAX_LISTED_FILES], "truncated": len(entries) > MAX_LISTED_FILES,
              "snapshot_time": snapshot["time"]}
    return f"{len(entries)} files and folders in the backup from {snapshot['time'][:16].replace('T', ' ')}.", result


def give_to_web_user(path):
    if os.geteuid() != 0:
        return
    for root, dirs, files in os.walk(path):
        for name in [root, *[os.path.join(root, item) for item in dirs + files]]:
            os.chown(name, WEB_UID, WEB_GID, follow_symlinks=False)


def restore(job_id, params):
    folder = association_dir(params.get("assn_id"))
    path = relative_path(params.get("path"))
    mode = params.get("mode")
    if mode not in ("alongside", "replace"):
        raise JobError("Choose whether to restore beside the current files or replace them.")
    snapshot = find_snapshot(params.get("snapshot"))
    target = folder / path if path else folder
    label = datetime.fromisoformat(snapshot["time"].replace("Z", "+00:00")[:19]).strftime("%Y-%m-%d %H%M")

    staging = WORK / f"restore-{job_id}"
    shutil.rmtree(staging, ignore_errors=True)
    staging.mkdir(parents=True)
    try:
        code, output = restic("restore", snapshot["id"], "--target", staging, "--include", target, timeout=7200)
        if code != 0:
            raise JobError("The backup could not be downloaded: " + tail(output, 5))
        staged = Path(str(staging) + str(target))
        if not staged.exists() and not staged.is_symlink():
            raise JobError("That file or folder isn't in the selected backup.")
        give_to_web_user(staging)
        os.chmod(staging, 0o755)

        if mode == "alongside":
            inside = path[len("documents/"):] if path.startswith("documents/") else ("" if path == "documents" else path)
            restored_root = folder / "documents" / f"Restored {label}"
            destination = restored_root / inside if inside else restored_root
            location = destination.relative_to(folder)
        else:
            code, output = run([SCRIPTS / "vps_backup.sh", CODE, DATA, BACKUPS, BACKUP_KEEP, "pre-restore"], 3600)
            if code != 0:
                raise JobError("The safety backup of the current files failed, so nothing was replaced: " + tail(output, 5))
            saved = re.search(r"Backup saved: (\S+)", output)
            destination = target

        # Copied as the web user: the destination is in member-writable folders.
        if staged.is_dir() and not staged.is_symlink():
            code, output = run(["mkdir", "-p", destination], 60, as_web_user=True)
            args = ["rsync", "-rlt", *(["--delete"] if mode == "replace" else []), f"{staged}/", f"{destination}/"]
        else:
            code, output = run(["mkdir", "-p", destination.parent], 60, as_web_user=True)
            args = ["rsync", "-lt", staged, destination]
        if code == 0:
            code, output = run(args, 7200, as_web_user=True)
        if code != 0:
            raise JobError("Copying the restored files failed: " + tail(output, 5))
    finally:
        shutil.rmtree(staging, ignore_errors=True)

    what = path or "all of this association's files"
    if mode == "alongside":
        return f"Restored {what} from the backup of {label} into {location}. The current files were not changed.", \
            {"location": str(location)}
    return f"Replaced {what} with the backup of {label}. The files it replaced were saved first in " \
           f"{Path(saved[1]).name if saved else 'a pre-restore backup'}.", {"saved_as": saved[1] if saved else ""}


# --- Jobs ------------------------------------------------------------------------------------

def read_request(path):
    """Read a request file without following links planted by the web app."""
    descriptor = os.open(path, os.O_RDONLY | getattr(os, "O_NOFOLLOW", 0))
    try:
        if not stat.S_ISREG(os.fstat(descriptor).st_mode) or os.fstat(descriptor).st_size > MAX_REQUEST_BYTES:
            raise JobError("The request was not a valid file.")
        with os.fdopen(descriptor, "r", encoding="utf-8") as handle:
            descriptor = None
            request = json.load(handle)
    finally:
        if descriptor is not None:
            os.close(descriptor)
    if not isinstance(request, dict) or request.get("action") not in ACTIONS \
            or not isinstance(request.get("params", {}), dict):
        raise JobError("The request asked for an action this service doesn't perform.")
    return request


def handle(path):
    job_id = path.stem
    try:
        request = read_request(path)
    except (OSError, ValueError, JobError) as error:
        request = {"action": "unknown", "params": {}}
        failure = str(error) if isinstance(error, JobError) else "The request could not be read."
    else:
        failure = None
    finally:
        path.unlink(missing_ok=True)

    params = request.get("params") or {}
    job = {"id": job_id, "action": request.get("action"), "params": params,
           "requested_by": str(request.get("requested_by", ""))[:200],
           "requested_at": str(request.get("requested_at", ""))[:40],
           "state": "running", "started_at": now_iso()}
    if failure:
        job.update(state="failed", finished_at=now_iso(), summary=failure)
        write_json(JOBS / f"{job_id}.json", job)
        return
    write_json(JOBS / f"{job_id}.json", job)

    output, result = "", {}
    try:
        action = request["action"]
        if action == "refresh_status":
            summary = refresh_status()
        elif action in ("backup_now", "verify", "test_alert"):
            args = {"backup_now": [SCRIPTS / "vps_offsite_backup.sh"],
                    "verify": [SCRIPTS / "vps_offsite_admin.sh", "verify"],
                    "test_alert": [SCRIPTS / "vps_offsite_admin.sh", "test-alert"]}[action]
            code, output = run(args, 4 * 3600)
            summary = {"backup_now": ("Off-site backup complete.", "The off-site backup failed."),
                       "verify": ("Restore test passed.", "The restore test failed."),
                       "test_alert": ("Test alert sent.", "The test alert could not be sent.")}[action][code != 0]
            if code != 0:
                raise JobError(summary)
        elif action == "clear_errors":
            write_json(ERRORS_CLEARED, {"cleared_at": now_iso(), "cleared_by": job["requested_by"]})
            summary = "Recent Errors cleared. Only errors from now on will be listed."
        elif action == "housekeeping":
            # Runs as the web user inside the app container, which reads config.php for the limits
            code, output = run([*COMPOSE, "exec", "-T", "-u", "www-data", "web",
                                "php", "docs_factory/utilities/housekeeping.php"], 3600, cwd=CODE)
            if code != 0:
                raise JobError("The daily cleanup failed.")
            done = [line for line in output.splitlines() if line.startswith("Cleanup complete")]
            summary = done[-1] if done else "Cleanup finished."
        elif action == "list_files":
            summary, result = list_files(params)
        else:
            summary, result = restore(job_id, params)
        job.update(state="succeeded", summary=summary)
    except JobError as error:
        job.update(state="failed", summary=str(error))
    except Exception as error:  # Report, never crash the queue
        job.update(state="failed", summary=f"Unexpected error: {error}")
    job.update(finished_at=now_iso(), output=tail(output), result=result)
    write_json(JOBS / f"{job_id}.json", job)


def prune_jobs():
    jobs = sorted(JOBS.glob("*.json"), key=lambda item: item.stat().st_mtime, reverse=True)
    for old in jobs[JOB_HISTORY:]:
        old.unlink(missing_ok=True)


def process():
    with open(OPS / "agent.lock", "w") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        # Holding the lock, any job still marked running was interrupted (e.g. a restart).
        for job_file in JOBS.glob("*.json"):
            try:
                job = json.loads(job_file.read_text())
            except (OSError, ValueError):
                continue
            if job.get("state") == "running":
                job.update(state="failed", finished_at=now_iso(),
                           summary="Interrupted before it finished (the server or service restarted).")
                write_json(job_file, job)
        handled = 0
        while True:
            pending = sorted((item for item in REQUESTS.iterdir() if not item.name.startswith(".")),
                             key=lambda item: item.lstat().st_mtime)
            if not pending:
                break
            for path in pending:
                if JOB_ID.match(path.stem) and path.suffix == ".json":
                    handle(path)
                    handled += 1
                else:
                    path.unlink(missing_ok=True)  # Not a request; never read it
        if handled:
            prune_jobs()
            try:
                refresh_status()
            except Exception as error:
                print(f"Status refresh failed: {error}", file=sys.stderr)


if __name__ == "__main__":
    command = sys.argv[1] if len(sys.argv) > 1 else ""
    if command == "process":
        process()
    elif command == "status":
        refresh_status()
    elif command == "schedule" and len(sys.argv) > 2 and sys.argv[2] in SCHEDULED_ACTIONS:
        # Queue it like a dashboard request so it runs in turn and appears in Recent activity
        job_id = datetime.now().strftime("%Y%m%d-%H%M%S-") + secrets.token_hex(3)
        temp = REQUESTS / f".{job_id}.tmp"
        temp.write_text(json.dumps({"action": sys.argv[2], "params": {}, "requested_by": "Daily schedule",
                                    "requested_at": now_iso()}))
        temp.rename(REQUESTS / f"{job_id}.json")
    else:
        print("Usage: vps_ops_agent.py process | status | schedule housekeeping", file=sys.stderr)
        sys.exit(1)
