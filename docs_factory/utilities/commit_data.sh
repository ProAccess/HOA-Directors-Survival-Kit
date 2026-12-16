#!/usr/bin/env bash
#
# Commits the legal-package data this site has written (sources, acts, topics, site reading rules, reader problems,
# audit records) so that nothing the admin approves lives only on the server, and a deploy can never silently
# replace it with an older copy. Never touches code, and never commits anything outside the data folder.
#
#   docs_factory/utilities/commit_data.sh                    report only: what would be committed
#   docs_factory/utilities/commit_data.sh --apply            commit it
#   docs_factory/utilities/commit_data.sh --apply --push     commit, bring in others' commits, push
#
# Run it on the machine that owns the git checkout (not inside the web container). A nightly cron entry is enough:
#   15 2 * * *  cd /path/to/HOA-Directors-Survival-Kit && docs_factory/utilities/commit_data.sh --apply --push >> /var/log/hoa-data-commit.log 2>&1
#
# What it will not do: resolve a conflict. If bringing in others' commits conflicts (the same data file changed in two
# places), it abandons that step, leaves your commit in place, and says so; a person then merges. Two places writing
# the same data files is the one thing to avoid: let one of them be where the data is worked on.

set -u
cd "$(dirname "$0")/../.." || exit 1

DATA="docs_factory/gendocs/legal_packages"
# admin_prefs holds one person's screen state (last selection, last search result), not work product.
SKIP=":(exclude)$DATA/admin_prefs"

apply=0
push=0
for arg in "$@"; do
    case "$arg" in
        --apply) apply=1 ;;
        --push) push=1 ;;
        -h | --help) sed -n '2,19p' "$0"; exit 0 ;;
        *) echo "Unknown option: $arg (see --help)" >&2; exit 2 ;;
    esac
done
if [ "$push" -eq 1 ] && [ "$apply" -eq 0 ]; then
    echo "--push needs --apply." >&2
    exit 2
fi

git rev-parse --git-dir > /dev/null 2>&1 || { echo "This is not a git checkout." >&2; exit 1; }
for state in MERGE_HEAD rebase-merge rebase-apply CHERRY_PICK_HEAD; do
    if [ -e "$(git rev-parse --git-path "$state")" ]; then
        echo "A merge, rebase or cherry-pick is in progress. Finish or abort it first." >&2
        exit 1
    fi
done

changes=$(git status --porcelain -- "$DATA" "$SKIP")
if [ -z "$changes" ]; then
    echo "No data changes to commit."
    exit 0
fi

files=$(printf '%s\n' "$changes" | wc -l | tr -d ' ')
# One line per state whose rules changed, then the other kinds of file by folder.
states=$(printf '%s\n' "$changes" | sed -n -E 's#.*jurisdictions/([a-z]+/[a-z0-9_-]+)/.*#\1#p' | sort -u | tr '\n' ' ' | sed 's/ $//')
other=$(printf '%s\n' "$changes" | sed -E "s#^.{3}##; s#^$DATA/##" | grep -v '^jurisdictions/' | sed -E 's#/[^/]*$##; s#^[^/]*\.json$#(top level)#' | sort | uniq -c | sed -E 's/^ +//' | tr '\n' ';' | sed 's/;$//; s/;/; /g')

echo "$files data file(s) changed."
[ -n "$states" ] && echo "  States: $states"
[ -n "$other" ] && echo "  Elsewhere: $other"

# Code changes are never committed here; saying so keeps a half-finished edit from being mistaken for data.
codechanges=$(git status --porcelain -- . ":(exclude)$DATA" | wc -l | tr -d ' ')
[ "$codechanges" -gt 0 ] && echo "  Note: $codechanges file(s) outside the data folder have changes. They are left alone."

if [ "$apply" -eq 0 ]; then
    echo "Report only. Run with --apply to commit."
    exit 0
fi

# Only what is added below may be committed, so something already staged (a code edit) stops the run.
if ! git diff --cached --quiet; then
    echo "Something is already staged. Commit or unstage it first; this script commits only data." >&2
    exit 1
fi
git add -A -- "$DATA" "$SKIP" || exit 1
subject="Server data $(date +%Y-%m-%d): $files file(s)"
body="States: ${states:-none}"
[ -n "$other" ] && body="$body
Elsewhere: $other"
if ! git commit -q -m "$subject" -m "$body"; then
    echo "The commit failed (is git user.name / user.email set?)." >&2
    exit 1
fi
echo "Committed: $subject"

if [ "$push" -eq 1 ]; then
    # --autostash sets aside files this script does not commit (screen state under admin_prefs/ changes all the time),
    # so they never block bringing in others' commits.
    if ! pulled=$(git pull --rebase --autostash -q 2>&1); then
        if [ -e "$(git rev-parse --git-path rebase-merge)" ] || [ -e "$(git rev-parse --git-path rebase-apply)" ]; then
            git rebase --abort > /dev/null 2>&1
            git stash list | grep -q 'autostash' && git stash pop -q > /dev/null 2>&1
            echo "Bringing in others' commits conflicted (the same data file changed in two places), so nothing was pushed. Your commit is in place; merge by hand." >&2
        else
            echo "Bringing in others' commits failed, so nothing was pushed: $pulled" >&2
        fi
        exit 1
    fi
    git push -q && echo "Pushed." || { echo "The push failed." >&2; exit 1; }
fi
