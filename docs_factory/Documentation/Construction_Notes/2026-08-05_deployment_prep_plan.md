# Deployment Prep Plan — Moving to a Real ISP Site

Date: 2026-08-05

> For the current, non-chronological reference (architecture, day-to-day deploy steps,
> backups, troubleshooting), see the published Administrators Guide chapter
> `docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/admin/Server_Deployment_Technical_Reference.md`.
> This file is the historical log of how that setup was reached — update that chapter for
> current state, keep appending here only for further historical record.

## Purpose

Working plan for moving the HOA Directors' Survival Kit from local MAMP development
to a production host. Captures the audit findings and the cleanup/deploy sequence
so we can pick it back up across sessions.

## Audit findings

| Finding                                 | Detail                                                                                                                                                                                                      | Impact                             |
| --------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------- |
| Repo is 2.8 GB                          | `.git` alone is 2.1 GB; working tree 766 MB in `docs_factory/`                                                                                                                                          | Slow clones, painful deploys       |
| Heavy external binaries                 | `R` , `pandoc` , LaTeX, `rsvg-convert` , `gs` , `qpdf` , `pdftotext` called via `shell_exec` / `exec`                                                                                       | Rules out shared hosting           |
| Hardcoded macOS paths                   | `/usr/local/bin/R` , `/usr/local/bin/pandoc` in `docs_factory/utilities/convert_md.php` (lines ~213-214), `/usr/local/bin/rsvg-convert` in `docs_factory/utilities/compose_cover.php` (line ~314) | Breaks on Linux                    |
| Hardcoded dev hostname                  | `hoadirectorssurvivalkit:8890` in `docs_factory/config.php` (~line 576) and `pages/nav_header.php` (~line 93)                                                                                         | Wrong URLs in production           |
| DB creds`root` / `root` in git      | `hoa_kit_db.php` (canonical DB bootstrap)                                                                                                                                                                 | Must move to env vars              |
| Private key committed                   | `certs/proaccess.key` is tracked in git                                                                                                                                                                   | Rotate and remove from history     |
| No`.htaccess` anywhere                | `.env` , `vendor/` , `docs_factory/src/` , `userfiles/` all web-reachable if repo root = docroot                                                                                                    | Critical exposure                  |
| `vendor/` + `node_modules/` tracked | 214 files, not in`.gitignore`                                                                                                                                                                             | Bloat, but see Composer note below |
| ~166 dev/junk files                     | `*copy*` , `*damaged*` , `*exper*` , `*.bak*`                                                                                                                                                       | Never deploy these                 |
| Missing Dockerfiles                     | `docker-compose.yml` references `Dockerfile.convert` and `Dockerfile.scheduler` ; neither exists                                                                                                      | Compose stack won't fully build    |
| Good news                               | `.env` was never committed — verified against full git history                                                                                                                                           | No leaked API keys                 |

## Why Composer and Docker are present

**Composer** — PHP dependency manager. `composer.json` declares `symfony/expression-language`

(powers template expression evaluation in `TemplateExpressionHandler.php` ) and a PSR-4
autoload map `HOAKit\` → `docs_factory/src/` . The app will not boot without `vendor/autoload.php` .

* If host has SSH + Composer: don't track `vendor/`, run `composer install --no-dev --optimize-autoloader` on server.
* If FTP-only: must upload `vendor/` as part of the payload (why it's tracked today).
* Either way, drop `composer.phar` from the repo — it's just an installer.

**Docker** — packages the app plus its OS-level dependencies (R, RMarkdown, Pandoc, TinyTeX,
Ghostscript, librsvg, qpdf, ImageMagick) into a reproducible image. This matters because
shared hosting (cPanel-style) will not provide these binaries and often disables `exec()`

entirely — the publishing pipeline would fail silently. Current `Dockerfile.web` only
installs PHP + extensions, not the document-processing stack — it's an incomplete skeleton.

## Hosting recommendation

1. VPS with Docker (DigitalOcean/Hetzner/Linode, ~$12-24/mo) — best fit, matches dev environment exactly.
2. VPS without Docker — install R/pandoc/LaTeX manually via apt; works but not reproducible.
3. Shared hosting — will not work, don't spend money here.

Plan for storage/backups: `docs_factory/userfiles/` and `docs_factory/authorfiles/` are
user-generated data, not code — need their own backup strategy, separate from git.

## Cleanup plan

### Phase 1 — Security (do first)

1. **Done (2026-08-06)** — `hoa_kit_db.php` is the canonical DB bootstrap and now reads
   `DB_HOST` / `DB_NAME` / `DB_USER` / `DB_PASSWORD` via `getenv()` , with a self-contained `.env`

   loader (guarded no-op if `config.php` already loaded env vars) so behavior is stable
   regardless of include order/depth. Fallbacks match prior hardcoded values. `.env` 's
   `DB_PASSWORD` was blank (didn't match the working `root` password) — fixed. MySQL
   password rotation still outstanding (do before going live).
2. **Done (2026-08-06)** — `git rm -r --cached certs/` (files remain on disk),     `certs/`
   added to `.gitignore` . Cert is a MAMP PRO self-signed local dev cert (CN=proaccess,
   issued by `MAMP_PRO_Root_CA` ) — not reused in production, so rotation isn't critical;
   production will get its own cert (e.g. Let's Encrypt) from the real ISP host.
3. **Partially done (2026-08-06)** — Added `.htaccess` deny rules instead of restructuring
   to a `public/` docroot (bigger change, deferred). Confirmed via grep that no JS
   `fetch()` call ever targets `.env` , `vendor/` , `node_modules/` , `certs/` , `database/` ,
   or `Connections/` directly, so these are safe to blanket-deny:

   - Root `.htaccess` : denies `.env*` , `composer.{json,lock,phar}` , and blocks

`.git/ .github/ .vscode/ vendor/ node_modules/ certs/ database/ Connections/` via
`mod_rewrite` .

* `docs_factory/src/.htaccess` : blanket deny — PSR-4 classes only, never URL-called.
* `docs_factory/utilities/.htaccess` : **cannot** blanket-deny — many scripts in this

  folder ( `file_functions.php` , `package_zip.php` , `check_author_privileges.php` ,

`publish_to_catalog.php` , `submit_package_to_admin.php` ,
`submit_self_publish_to_admin.php` , `submit_template.php` , `sync_author_mode.php` ,
`legal_maint.php` ) are hit directly by the app's `fetch()` calls. Instead, added a
`FilesMatch` deny-list for the 9 confirmed CLI-only scripts (identified by their own

     "run with MAMP's PHP" usage comments): `build_ca_rewrite_evidence_bundle.php` ,

`composition_selftest.php` , `import_priority1_queue_to_rules.php` ,
`report_source_research_progress.php` , `sync_guide_status.php` ,
`test_governing_extraction.php` , `validate_ai_research_output_csv.php` ,
`verify_ca_source_access.php` , `verify_jurisdiction_source_access.php` .

* Caveat: `.htaccess` only works if the host has `AllowOverride All` (or at least

`AuthConfig` / `FileInfo` / `Limit` ) and `mod_rewrite` / `mod_authz_core` enabled — verify

     on the real ISP host; a `public/` docroot restructure remains the more robust
     long-term fix and is still worth doing before going live.

4. Confirm `.env` never reaches server via git — copy manually with `600` permissions.

### Phase 2 — Delete dev artifacts

* All ~166 `*copy*` / `*damaged*` / `*exper*` / `*.bak*` files, e.g.
  `pages/profiler_form damaged.php` , `pages/publish copy dec 9.php` ,
  `pages/generate 25-11-19.php` , the 10 `formfields copy N.json` files,
  `docs_factory/index current bad.php` .
* Root clutter: `composer.phar`,     `due-diligence.jpg`,     `facelift.log`,     `pandoc-stack.log`,
  `error` , `convert_conditionals.py` , `convert_ternaries.py` , `BUG_REPORT_2024-12-09.md` ,
  `CLEANUP_PLAN.md` .
* `docs_factory/Source from original kit nocopy/` (14 MB).
* CLI-only debug/test utilities under `docs_factory/utilities/` — addressed via `.htaccess`
  deny-list in Phase 1 instead of deletion (still needed as CLI tools).

**Done (2026-08-06) — Tier A (confirmed safe, no code/YAML references, outside
authorfiles/userfiles/publications):** deleted all of the above (root clutter, dev-copy
PHP/JSON/lua/yaml/dotx/latex/drawio/svg files, `formfields copy N.json` + `.bak-*` files,
`GovdocModifiedService copy*.php` , the `nocopy/` source folder). Verified with `grep` before
each deletion that only canonical (non-"copy") filenames are referenced by
`convert_md.php` /YAML/Rmd files, and confirmed with `php -l` that `profiler_form.php` ,
`publish.php` , `generate.php` still lint clean afterward.

**Correction to this plan (2026-08-06):** `cover-template master 2.pdf` (81 MB) and
`cover-example-2.svg` (55 MB) are **not** duplicate/junk assets — `cover-example-2.svg` is
actively referenced as a `cover_template:` value in multiple templates' YAML and consumed by
`compose_cover.php` . The "master N.pdf" files in `docs_factory/publications/cover_templates/`

are legitimate design-source assets paired with `cover-example-N.svg` / `.dotx` variants, not
generated duplicates. **Do not delete these.**

**Still open — Tier B (ambiguous, needs user decision before deleting):**

* **Done (2026-08-06)** — Deleted the 10 author draft-copy files in
  `docs_factory/authorfiles/1/templates/Directors_Handbook/` ( `*copy*.md` / `.yaml` ).
* **Done (2026-08-06)** — Deleted `SEC-DIRECTORS-CORE copy.docx` from the REDWOO
  association's `userfiles/` document folder.
* **Done (2026-08-06)** — Deleted `1_Directors_Handbook.zip` (81 MB stale package export);
  the unzipped `1_Directors_Handbook/` folder next to it remains.
* **Kept** — the duplicated ~20 MB `Directors Handbook.pdf`/`.docx` files across `userfiles/`,
  `authorfiles/` , and `docs_factory/publications/authors/1/templates/Directors_Handbook/examples/` .
  Not confirmed as safe to remove; treat as live "example download" assets unless proven
  otherwise.

### Phase 3 — Ignore/exclude rules

**Done (2026-08-06)** — Decisions confirmed with user, then implemented:

* Composer available via SSH on the production host → `vendor/` untracked (`git rm --cached`,
  files kept on disk) and added to `.gitignore` . Server deploy must run
  `composer install --no-dev --optimize-autoloader` .
* `docs_factory/userfiles/` (339 tracked files — real/test association documents, e.g.
  CPLAKE, REDWOO) is per-deployment runtime data, not app source → untracked and gitignored.
  Files remain on local disk; production starts with its own empty tree.
* `docs_factory/authorfiles/` — `1` is the canonical template library (`OUR_AUTHOR_ID`) and
  stays tracked (178 files). `17` (Community_Association_Handbook, a test author account)
  was untracked. `940437614505CPLAKE` under authorfiles was already an empty directory,
  nothing to untrack. `.gitignore` now excludes everything under `authorfiles/*` except `1/` .
* `node_modules/` only contained `xmldom`, confirmed via grep to be unreferenced anywhere in
  the app's JS → removed via `npm uninstall xmldom` , `node_modules/` gitignored.
* Fixed a stale/broken `.gitignore` pattern (`website/docs_factory/userfiles/...` — wrong
  path prefix left over from an old folder layout) by replacing it with the correct
  `docs_factory/userfiles/` rule above.
* Verified after each step: `php -l` on `profiler_form.php`, and a live check that
  `vendor/autoload.php` + `Symfony\Component\ExpressionLanguage\ExpressionLanguage` still
  load correctly (untracking ≠ deleting from disk).

Current `.gitignore` additions:

```
docs_factory/userfiles/
docs_factory/authorfiles/*
!docs_factory/authorfiles/1/
/vendor/
composer.phar
/node_modules/
```

Separate deploy exclude list (rsync/FTP filter) — broader than git ignore:

```
.git/  .github/  .vscode/  .env
docs_factory/Documentation/
docs_factory/userfiles/       # server-owned, never overwrite
*copy*  *exper*  *damaged*  *.bak*
*.md  *.py  Dockerfile*  docker-compose.yml
certs/  database/
```

Note: `node_modules/` and `vendor/` no longer need special deploy-exclude handling since
they're gitignored and vendor is rebuilt server-side via Composer.

### Phase 4 — Shrink git history (optional, deliberate)

2.1 GB of `.git` is mostly committed PDFs/zips. `git filter-repo` can strip them but
rewrites all commit hashes. Only worth it if cloning frequently — decide after migration
is complete, not before.

**Decision (2026-08-06):** Deferred. Confirmed with user not to rewrite history now —
`origin` (GitHub) has tracked branches ( `main` , `HOA-Kit-local-site` ) that would need a
force-push, `git-filter-repo` isn't installed yet, and the plan already recommends waiting
until migration is complete. Revisit later if repeated clone/deploy time becomes painful.

## Code changes required before deploy

1. **Done (2026-08-06)** — Added `resolveExternalBinary()` in `docs_factory/config.php`
   defining `R_BIN` , `PANDOC_BIN` , `PANDOC_DIR` , `RSVG_BIN` , `GS_BIN` (env var override ->
   `command -v` -> known install path fallback). `convert_md.php` 's hardcoded
   `/usr/local/bin/{R,pandoc,rsvg-convert}` call sites now use these constants.
   `compose_cover.php` 's own `find_rsvg_convert()` / `find_ghostscript()` already did
   `command -v` + fallback-path resolution (with Linux paths included), so no change was
   needed there.
2. **Done (2026-08-06)** — Added `resolveAppProtocol()` in `docs_factory/config.php`,
   driven by an `APP_URL` env var (forces protocol when set) with `APP_LOCAL_HTTPS_HOSTS`

   (default `hoadirectorssurvivalkit` ) preserving local MAMP dev behavior. Replaced all 3
   duplicated hardcoded `hoadirectorssurvivalkit` hostname checks ( `config.php` x2,
   `pages/nav_header.php` x1) with calls to this function.
3. **Done (2026-08-06)** — Verified in the built `hoa-web-test` image with
   `APP_ENV=production` : `display_errors=0` , `log_errors=1` . Logic already existed
   in `config.php` (~line 919) from an earlier session; just confirmed at runtime.
4. **Done (2026-08-06)** — Confirmed `userfiles/`,     `authorfiles/`,  `gendocs/` are
   writable by `www-data` and nothing else is ( `docs_factory/src/` , `vendor/`

   correctly denied). **Found and fixed a real bug in the process**: the local
   dev checkout has many files/dirs at host mode `700` / `600` (e.g. `index.php`

   was `600` , `pages/` was `700` ), which `COPY` preserves verbatim into the
   image — `www-data` could not read `index.php` or anything under `pages/` at
   all, so the site would have been completely broken in production. Fixed by
   adding `RUN chmod -R a+rX /var/www/html` in `Dockerfile.web` right after the
   `COPY . /var/www/html` + composer install steps, before the existing
   mkdir/chown block for the three writable dirs. Verified after rebuild: all
   app files readable by `www-data` , only the three data dirs writable.
5. **Done (2026-08-06)** — `docker-compose.yml` no longer references
   `Dockerfile.convert` / `Dockerfile.scheduler` — those services were removed in
   an earlier session (see comment block at the bottom of `docker-compose.yml` );
   `convert_md.php` / `compose_cover.php` always shell out to R/pandoc in-process,
   there's no separate async worker, so the full toolchain living in
   `Dockerfile.web` alone is correct as-is.

## Suggested sequence

1. Pick the host (VPS + Docker recommended).
2. Phase 1 security fixes.
3. Phase 2/3 cleanup + ignore lists.
4. Externalize binary paths and hostname.
5. Build a complete production Docker image with the full R/pandoc/LaTeX stack.
6. Test locally against that image — publish a PDF, a DOCX, and a cover.
7. Provision server, restore DB schema from `database/`, copy `.env` manually.
8. Deploy, smoke-test all four tabs, then point DNS + TLS (Let's Encrypt).

## Status

Phases 1-3 done. Phase 4 deferred. All 5 "Code changes required before deploy" items
done and verified against a built `hoa-web-test` Docker image (added `libuv1-dev` to
fix the R package chain, added the `chmod -R a+rX` fix for host-permission bleed-through,
verified writable dirs and production error handling). `Dockerfile.web` now builds and
runs cleanly end-to-end (PHP, R, pandoc, rmarkdown/knitr/ggplot2, TinyTeX all verified
working inside the container).

**Step 6 done (2026-08-06)** - toolchain smoke test inside `hoa-web-test` , mirroring the
exact command patterns `convert_md.php` / `compose_cover.php` use (not a full logged-in
HTTP walkthrough - that would need a seeded DB/user account, out of scope for this pass):

* Rendered a representative RMarkdown doc (headings/TOC, table, list, footnote,
  blockquote) via `rmarkdown::render(..., pdf_document(toc=TRUE))` /
  `word_document()` / `html_document()` with `RSTUDIO_PANDOC=/usr/bin` set -
  all three produced valid, correctly-sized PDF/DOCX/HTML output.
* Ran the real `cover-example-2.svg` cover template through `rsvg-convert` (PNG
  @600dpi and PDF), `gs` (PDF->JPEG rasterization), `Imagick` (read the PDF back -
  confirms the ImageMagick policy.xml PDF-read fix works), and `qpdf` (cover+body
  merge) - all succeeded; visually confirmed the PNG rendered the template's
  Title/Subtitle/Byline/Date placeholders correctly styled.

Remaining work per "Suggested sequence" above: steps 7-8 (provision server, restore
DB schema, copy `.env` manually, deploy, smoke-test all four tabs, DNS/TLS). This is
the plan of record - update this file as steps are completed rather than creating new
planning docs.

## Addendum — 2026-08-18 Deployment Execution Notes

### Why this update

* The deployment prep plan remains applicable.
* We now have a committed root-level deploy exclude file: `deploy-exclude.txt`.
* Session recovery endpoints were finalized in `docs_factory/utilities/` and legacy
  root wrappers were removed in pre-release cleanup.

### Applicability updates

1. Keep this plan as the primary deployment record.
2. Use `deploy-exclude.txt` for code syncs to VPS.
3. Exclude `docs_factory/publications/` from routine deploy syncs; this directory is
   server-managed because authorized authors may publish directly to it.
4. Continue excluding `docs_factory/userfiles/` (server-owned runtime data).
5. Continue excluding `docs_factory/authorfiles/` in the main sync; optionally run a
   second targeted sync for canonical author seed content ( `authorfiles/1` ) if needed.

### Exclusion rule semantics (important)

Use different mental models for Docker/Git ignores vs rsync excludes:

1. `.dockerignore` supports negation with `!` (same idea as gitignore).
   Example in this repo:

* `docs_factory/authorfiles/*` excludes immediate children of `authorfiles/`
* `!docs_factory/authorfiles/1/` re-includes that one subdirectory as an exception
* If you need to be explicit about recursive contents, also add
  `!docs_factory/authorfiles/1/**`

2. `.gitignore` supports negation with `!`.
   Same caveat as standard gitignore rules: if a parent directory was excluded by a broader
   rule, you may need to un-ignore parent path components as well so git can descend and
   discover the re-included target.
3. `rsync --exclude-from=deploy-exclude.txt` does **not** treat `!` as a negation operator.
   In rsync exclude files, `!` is not the git-style "unexclude" syntax.
4. For rsync exceptions, use ordered include/exclude rules (or a filter file), e.g.:

```bash
rsync -avz --delete \
  --include='docs_factory/authorfiles/1/***' \
  --exclude='docs_factory/authorfiles/***' \
  --exclude-from="$(pwd)/deploy-exclude.txt" \
  ./ root@104.250.109.41:/var/www/html/
```

Practical rule of thumb:

* `!` exceptions are valid in `.gitignore` and `.dockerignore`.
* For rsync, express exceptions using `--include`/`--exclude` order (or `--filter` rules),
  not `!` in an exclude file.

### VPS deploy command set (host: `root@104.250.109.41` )

Assumption: web root on VPS is `/var/www/html/` .
If your actual docroot differs, replace that path in all commands.

Preferred method (wrapper script in repo root):

```bash
cd /Users/gbmarkle/Documents/GitHub/HOA-Directors-Survival-Kit
./deploy.sh --dry-run
./deploy.sh --live
```

Wrapper notes:

* `deploy.sh` resolves `deploy-exclude.txt` by absolute path to avoid cwd-related
  "exclude file not found" errors.
* Override defaults when needed:

```bash
DEPLOY_HOST=root@104.250.109.41 DEPLOY_PATH=/var/www/html/ ./deploy.sh --dry-run
```

1. Dry run (required first):

```bash
cd /Users/gbmarkle/Documents/GitHub/HOA-Directors-Survival-Kit
rsync -avzn --delete \
  --exclude-from="$(pwd)/deploy-exclude.txt" \
  ./ \
  root@104.250.109.41:/var/www/html/
```

2. Deploy (real sync):
3. Optional canonical author seed sync (`authorfiles/1` only):

```bash
rsync -avz \
  /Users/gbmarkle/Documents/GitHub/HOA-Directors-Survival-Kit/docs_factory/authorfiles/1/ \
  root@104.250.109.41:/var/www/html/docs_factory/authorfiles/1/
```

4. Server-side dependency install (because `vendor/` is excluded):

```bash
ssh root@104.250.109.41 "cd /var/www/html && composer install --no-dev --optimize-autoloader"
```

5. Runtime permissions sanity step (adjust user/group if needed):

```bash
ssh root@104.250.109.41 "chown -R www-data:www-data /var/www/html/docs_factory/userfiles /var/www/html/docs_factory/authorfiles /var/www/html/docs_factory/gendocs"
```

### Safety notes

* Use `--delete` to remove stale code, but do not use `--delete-excluded` while
  preserving runtime directories.
* `docs_factory/publications/` is intentionally excluded in standard deploys to prevent
  overwriting server-side author-published templates.
* Keep `.env` off git; provision it manually on VPS with restrictive permissions.
* Validate app smoke tests after deploy: profile load/save, author mode profile switch,
  create/edit/publish, and one PDF + one DOCX render.

### Post-deploy verification checklist (quick)

1. Login works and session timer continues to ping (no console 404/403 on session endpoints).
2. Normal mode loads last-used profile as expected.
3. Author mode switch succeeds and selected test profile data populates fields.
4. Publish flow renders at least one DOCX and one PDF.
5. Author-published templates under `docs_factory/publications/` remain unchanged after deploy.
