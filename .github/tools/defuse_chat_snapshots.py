#!/usr/bin/env python3
"""Defuse stale Copilot chat edit snapshots so reopening an old chat can't revert files.

VS Code bug microsoft/vscode#313703: agent edits never resolved with 'Keep'/'Undo' stay
saved as "Modified" and are written back over the file whenever that chat is reopened,
even if the file changed since. This marks those entries as accepted ('Keep').

Usage (from Terminal.app, with VS Code fully quit for --apply):
    python3 .github/tools/defuse_chat_snapshots.py            # report only
    python3 .github/tools/defuse_chat_snapshots.py --apply    # back up, then defuse
Backups go to ~/chat-snapshot-backups/<timestamp>/<session>/state.json.
Restore a backup by copying it back over the session's state.json (VS Code quit).
"""
import argparse, glob, hashlib, json, os, shutil, subprocess, sys, time
from urllib.parse import unquote, urlparse

REPO = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
STORAGE = os.path.expanduser('~/Library/Application Support/Code/User/workspaceStorage')
MODIFIED, ACCEPTED = 0, 1


def workspace_dirs():
    for wj in glob.glob(os.path.join(STORAGE, '*', 'workspace.json')):
        try:
            folder = json.load(open(wj)).get('folder', '')
        except (OSError, ValueError):
            continue
        if unquote(urlparse(folder).path).rstrip('/') == REPO:
            yield os.path.dirname(wj)


def classify(entry):
    path = unquote(urlparse(entry['resource']).path)
    if not os.path.exists(path):
        return path, 'file gone'
    digest = hashlib.sha1(open(path, 'rb').read()).hexdigest()[:7]
    if digest == entry.get('currentHash'):
        return path, 'harmless'
    if digest == entry.get('originalHash'):
        return path, 'would re-apply old edit'
    return path, 'WOULD OVERWRITE newer content'


def vscode_running():
    out = subprocess.run(['ps', '-axo', 'comm='], capture_output=True, text=True).stdout
    return any('Visual Studio Code' in line and '.app/Contents/' in line for line in out.splitlines())


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument('--apply', action='store_true', help='back up and defuse (VS Code must be quit)')
    args = ap.parse_args()

    if args.apply and vscode_running():
        sys.exit('VS Code is running. Quit it completely (Cmd+Q), then run this again from Terminal.app.')

    backup_root = os.path.expanduser('~/chat-snapshot-backups/' + time.strftime('%Y%m%d-%H%M%S'))
    totals, changed_sessions = {}, 0
    for ws in workspace_dirs():
        for state_path in sorted(glob.glob(os.path.join(ws, 'chatEditingSessions', '*', 'state.json'))):
            try:
                state = json.load(open(state_path))
            except (OSError, ValueError):
                continue
            entries = [e for e in (state.get('recentSnapshot') or {}).get('entries', []) if e.get('state') == MODIFIED]
            if not entries:
                continue
            session = os.path.basename(os.path.dirname(state_path))
            print(f'{session}')
            for e in entries:
                path, verdict = classify(e)
                totals[verdict] = totals.get(verdict, 0) + 1
                print(f'    {verdict:32} {os.path.relpath(path, REPO) if path.startswith(REPO) else path}')
                e['state'] = ACCEPTED
            if args.apply:
                dest = os.path.join(backup_root, session)
                os.makedirs(dest, exist_ok=True)
                shutil.copy2(state_path, dest)
                with open(state_path, 'w') as fh:
                    json.dump(state, fh)
            changed_sessions += 1

    print('\nPending entries:', totals or 'none')
    if args.apply:
        print(f'Defused {changed_sessions} chat(s). Backups: {backup_root}')
    elif changed_sessions:
        print(f'{changed_sessions} chat(s) would be defused. Quit VS Code, then rerun with --apply from Terminal.app.')


if __name__ == '__main__':
    main()
