# Publication retirement

## Administrator workflow

In **Site Administration → Template Catalog → Retire package**, review every
listed entry. A package is identified by its author ID and template folder;
retiring one entry retires **all** entries sharing that package.

- **Unpublish** immediately unlists the entries, removes the distributed folder
  under `publications/authors/ID/templates/Folder`, and removes all matching catalog
  rows. The author's development folder remains available for editing and
  resubmission. Resubmission creates new catalog IDs.
- **Schedule permanent deletion** immediately unlists and freezes the development
  folder. The application creates a ZIP of the **entire** folder, including hidden
  files and empty directories, reopens it, and compares every file's SHA-256 hash.
  Symlinks and special source files cause a visible failure rather than an
  incomplete archive or a read outside the folder.
- The application submits a warning to the author's current account
  `users.login_email`. It includes a private capability download link and the exact
  UTC download-expiry and cleanup-due timestamps: 60 and 62 days respectively.
  The timestamp is captured immediately before submitting the warning; the
  countdown becomes active only after mail acceptance is successfully persisted.
  Mail acceptance is not a guarantee of delivery. Bounces require administrative
  follow-up.
- Both development and distributed folders remain on the server until cleanup,
  unlisted. The download expires at the exact recorded second. Cleanup occurs
  at or after its due time in the next existing daily housekeeping run, not
  necessarily at midnight or exactly on the deadline.
- **Cancel retirement** is available until cleanup starts. It revokes the link,
  releases the freeze, and restores each surviving catalog row's previous Shown
  and Featured settings. Current author publishing permissions and file
  availability still determine whether it is listed. Housekeeping purges the
  canceled archive.

Previously generated user documents are never deleted. Rows in `published`
retain their original details; only their catalog `pub_id` links are cleared
when the corresponding catalog rows are removed.

## Deployment prerequisites (not performed automatically)

1. Apply `migrations/0006_publication_retirements.sql` with the existing migration
   runner (`php migrate.php apply`) **before enabling this code**. Do not manually
   edit live retirement rows to retry work.
2. Provision a dedicated private directory owned by the web/PHP user, mode 0700,
   outside the application and HTTP document roots. Configure
   `CATALOG_RETIREMENT_PRIVATE_DIR`. ZIP files are mode 0600. No fallback to a
   public folder or system temporary directory is allowed.
3. Production Compose binds `HOAKIT_DATA_ROOT/retirements` to
   `/var/hoakit-retirements`. Create and assign ownership to that host directory
   before restarting Compose; `create_host_path: false` deliberately prevents an
   accidental empty/misowned mount. Non-Docker installations must configure their
   own private directory.
4. Set `APP_URL` to the canonical HTTPS application root in production Compose;
   it supplies `CATALOG_RETIREMENT_BASE_URL`. Other installations must set
   `CATALOG_RETIREMENT_BASE_URL` explicitly. Never derive warning links from an
   untrusted request Host header.
5. Verify production mail configuration and the existing server-ops housekeeping
   timer. No new cron or timer is needed: `vps_ops_agent.py` already runs
   `docs_factory/utilities/housekeeping.php` daily. Do not run that command against
   production merely as a smoke test: it performs real cleanup.
6. Do not enable request-body logging for the private download endpoint. Links
   carry a bearer secret in the URL **fragment**, which is never sent to access
   logs. A minimal, no-external-resources landing page removes the fragment from
   browser history and submits the secret by POST; JavaScript is required for
   this handoff. Recipients should not forward the link. Application code stores
   only its SHA-256 digest and never writes the token to lifecycle logs. The
   endpoint sends no-store, no-referrer and nosniff headers, streams only the
   verified private ZIP, and rejects unknown, canceled, corrupted or expired
   downloads.

Development email simulation is intentionally **not** accepted for retirement:
it would neither notify the author nor justify starting a destructive countdown.
Tests inject an in-memory mailer; no test sends mail.

## Failure handling and audit

The durable `publication_retirements` row records the requesting administrator,
visibility snapshot, operation, status, mail recipient/acceptance time, deadlines,
cleanup boundary, canceled administrator, completion time, failed attempt count
and latest error. The dashboard shows the latest 200 jobs, active jobs first.
All rows remain in the database for audit even after completion.

Archive or mail failures leave the folder **hidden and frozen**, without a
download token or cleanup deadline. Fix the cause and choose **Retry**, or cancel.
Retry notification creates a freshly verified archive and a new random token.
An interrupted preparation remains `preparing`, visibly retryable; it never
qualifies for automatic deletion. If mail was accepted but database persistence
failed, its link may be unusable; no countdown is authorized until a successful
retry. Never infer successful delivery from the presence of a ZIP.

Cleanup records its irreversible boundary **before** removing anything. Once that
boundary is recorded, cancellation is forbidden even if a later step fails.
`cleaning` jobs interrupted by a process/server failure and `cleanup_failed` jobs
are retried idempotently by housekeeping. Missing already-removed folders are
safe; symlinked ancestors/package roots are rejected. Only the exact recorded
package and development folder are eligible; nested links are unlinked, not
traversed. Database failure after partial file removal keeps the job active,
hidden and frozen until cleanup can finish. Unpublish cleanup failures likewise
remain visible and retryable; resubmission is released only after completion.

Housekeeping reports failures with a nonzero exit status, so the existing
server-ops Recent activity identifies a failed run as well as the per-job error
on the catalog dashboard. Ordinary output/debug-file retention skips active
retirement folders.

In Site Administration's **Backups & Server Health → Recent activity**, use
**View details** beside an operation to see its status, request/start/finish times,
summary, and recorded diagnostic output. **Copy details** copies the displayed
report for troubleshooting; known credential values and credential patterns are
redacted before delivery to the browser. Original server job records remain
unchanged. Both controls are administrator-only and read-only: they do not rerun
cleanup, start a backup, or delete files. Jobs without captured output say so
explicitly. The 3:15 a.m. daily cleanup is separate from the 2:30 a.m. off-site backup.

## Write protection and operational boundaries

One shared PHP lifecycle service uses the existing `Db::transaction()` helper.
Author-scoped MySQL advisory locks serialize an entire write request, retirement
preparation, cancellation, cleanup, package building and catalog submission.
Path guards cover descendants, ancestor moves/deletes, normalized paths and
existing symlink aliases. They are enforced in the file dispatcher and validated
path helper, file-writing helpers, manifest/property saves, cover compose/save/
delete/upload/export endpoints, document conversion/debug output, packaging,
all submission mailers, and the shared web/CLI catalog submission service.
Normal member documents and unrelated author folders remain independent.

`deploy-template.sh`, including `--source-only`, now runs the rsync receiver
inside the container through `catalog_rsync_cli.php`. The receiver's author lock
is held until its child rsync process exits; the host-supplied destination is
replaced with the validated container author/template path. A refused lock
prevents source sync. The web image now includes rsync: rebuild the image and
deploy the new helper before using template deployment. The dry run remains
read-only and does not invoke the locked receiver.

Direct filesystem/database changes by a privileged operator, manual rsync,
backup restoration, or software that bypasses these helpers cannot be policed
by application-level locks. Do not use those paths to modify a pending folder.
After a database/backup restore, review pending deadlines and retirements before
restarting housekeeping. Restore database and matching filesystem state together.

## Backup retention

Retirement is not a purge of historical backups. The private directory is under
`HOAKIT_DATA_ROOT`, so normal offsite restic backups include it; local deployment
snapshots now include the `retirements` directory alongside source/distributed
data. Local snapshots expire according to `HOAKIT_BACKUP_KEEP` (default: newest
10 complete snapshots). Offsite policy keeps 14 daily, 8 weekly and 12 monthly
snapshots, with pruning during normal backup runs. Source folders, packages and
archives present in those snapshots disappear as their last retained snapshots
expire; there is no promise that all backup copies disappear at day 62.
Nothing in this lifecycle broadly deletes or rewrites backups.

## Local verification

Run with the project's PHP 8.2+ runtime:

```sh
php docs_factory/tests/catalog_deletion_test.php
php docs_factory/tests/catalog_freeze_endpoints_test.php
php docs_factory/tests/publication_catalog_test.php
php docs_factory/tests/package_manifest_test.php
php docs_factory/tests/housekeeping_test.php
php docs_factory/tests/catalog_rsync_test.php
node docs_factory/tests/catalog_deletion_ui_test.js
node docs_factory/tests/catalog_download_ui_test.js
```

Database tests create connection-local temporary tables from the migration or
existing schema; fixtures and session files live in random project-local
sandboxes and are cleaned up. They do not apply migrations, modify live catalog
rows, send email, execute real scheduling, or clean up real templates.
