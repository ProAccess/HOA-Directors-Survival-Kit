# Maintaining the Codebase with GitHub

Git records changes to the codebase on your computer. GitHub stores an online
copy and provides pull requests for reviewing changes before they enter the
main branch. A commit is a saved checkpoint; a push sends commits to GitHub.
A pull request proposes merging one branch into another. None of those steps is
the same as deploying an update to the live site.

This chapter is for someone maintaining the application repository. The
examples use the development branch `HOA-Kit-Development`, the protected
branch `main`, and the usual name `origin` for the GitHub remote. Verify these
names in your checkout; another installation may use different names.

You can use [GitHub Desktop](https://desktop.github.com/) or Git in a terminal.
Both operate on the same local repository. Menu labels may vary with the
version of GitHub Desktop.

## Before making changes

1. Open the correct repository and check the current branch. Make routine
   changes on the development branch, not directly on `main`.
2. Fetch from origin to update your computer's knowledge of the online
   branches. Fetching does **not** update your current branch or remove local
   files. A pull or merge updates a branch separately.
3. Review the working changes before switching branches or pulling. Preserve
   work you need and resolve unexpected changes first. Untracked or ignored
   files can also conflict with an update, so don't assume a clean-looking
   tracked-file list means every local file is safe to overwrite.
4. Work with a current development branch. If online `main` contains changes
   the development branch needs, use the team's agreed merge procedure. Stop
   and resolve conflicts rather than discarding work. Ask for help if you are
   unsure which version to keep.

In GitHub Desktop, use **Current Branch** to check the branch and **Fetch
origin** to fetch. In a terminal opened at the repository root, these commands
show the branch and working changes, then fetch:

```sh
git status --short --branch
git fetch origin
git status --short --branch
```

In the status output, `??` marks an untracked file, `M` a modification, and
`D` a deletion. Files staged for the next commit are shown separately from
unstaged changes. Ignored files normally do not appear in this list.

## Review and commit

Review the changed file list and each relevant diff. Select only changes that
belong together and are intended for the repository. A deletion can be
intentional; verify it just as carefully as an addition. A green plus beside a
file means that file is new relative to the version being compared, not
necessarily that it is absent from every online branch. Green lines within a
diff show added text.

In GitHub Desktop, use the **Changes** tab and the checkboxes beside files.
Enter a descriptive commit message and commit to the development branch.
Assisted commit-message tools are optional; if they reject a large selection,
that does not make the selected files safe to commit. Review the selection and
enter your own message instead.

In a terminal, inspect the changes, stage only the intended paths, review the
staged diff, and commit. This example stages the root README; substitute the
actual intended file paths:

```sh
git status --short --branch
git diff -- README.md
git add -- README.md
git diff --cached
git commit -m "Update README"
```

Do not use a blanket staging command just to clear a long list of unexpected
files. A commit records the selected changes locally; it does not yet publish
them to GitHub.

## Push, review, and merge

1. Push the development branch to GitHub. In Desktop, use **Push origin** or
   **Repository > Push**. For a branch that has not been published, Desktop
   may instead offer **Publish branch**.
2. Create a pull request from the development branch into `main`. If a pull
   request for the same branch is already open, a push updates it; another
   pull request is not normally needed.
3. Check the base and source branches, the commit list, and **Files changed**.
   Review the actual changes and any checks or review comments before merging.
   If the count is surprising, fetch and inspect the branch histories. A preview
   based on an outdated local `main` can make already-published work look new.
4. Merge the pull request on GitHub when the applicable requirements are met.
   The changes are then in online `main`. Fetch and update local branches
   separately when it is safe to do so; a merge on GitHub does not update the
   files on your computer by itself.

The equivalent push from a terminal is:

```sh
git push origin HOA-Kit-Development
```

Open the repository on GitHub to create or review the pull request. After a
fetch, these read-only commands help inspect the development branch against
online `main`. Run them while on the development branch:

```sh
git log --oneline origin/main..HEAD
git diff --stat origin/main...HEAD
```

The log lists commits reachable from the current branch but not from the
fetched `main`. The three-dot diff summarizes changes since the branches'
common ancestor. Those comparisons answer different questions; neither is a
substitute for reviewing the pull request on GitHub.

## Protected branches and blocked merges

Protection rules can require a pull request, reviews, checks, or specific
permissions. A **blocked** message means a requirement or restriction must be
addressed; it does not mean your commit was lost. Open the pull request's merge
status and inspect the repository's rules before changing settings.

For example, a ruleset with **Restrict updates** permits only actors with
bypass permission to update matching branches. A maintainer can instead use a
pull-request requirement when that fits the team's policy. Review all rules
and their effects before changing them. Do not bypass protections merely to
make the button work.

## Unexpected files and credentials

If GitHub Desktop suddenly lists many files, leave them unchecked and
investigate before committing. A numbered filename may be a copy, but its name
alone does not prove its contents are identical. Compare it with the original
and preserve uncertain or different files in a secure recovery location
outside the repository before cleanup. Do not use a reset, clean command, or
discard operation as a shortcut: those actions can lose local work, and
returning tracked files to an earlier commit does not normally remove
untracked files.

Never commit passwords, API keys, private certificates, database credentials,
or private association data. Check the selected file list and diff before
committing or pushing. A `.dockerignore` entry controls the Docker build
context; it does not itself prevent Git from tracking a file. Git ignore rules
do not protect files already tracked, and not every possible environment-file
name is necessarily ignored.

If a credential is exposed in a commit, screenshot, message, or other
unexpected place, treat it as compromised: revoke or rotate it, update the
dependent configuration securely, and investigate the exposure. Removing it
from the latest commit alone does not remove it from Git history.

## Updating the live site

Merging code on GitHub and deploying it are separate operations. Follow the
[Server Deployment Guide](Server_Deployment_Guide.md) for deployment,
backups, and verification. Do not assume a successful push or merge proves
that the live site has been updated.
