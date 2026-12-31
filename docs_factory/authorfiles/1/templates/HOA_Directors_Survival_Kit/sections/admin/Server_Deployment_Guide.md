# Server Deployment Guide (Cookbook)

This chapter is written for an administrator who does **not** have a technical or
software background. You do not need to understand *why* each step works — just follow
them in order. Any command shown in a gray box is meant to be copied and pasted exactly
as written, except where a word is described as something you should replace (like a
website address or a password).

> Looking for the engineering rationale instead — architecture decisions, TLS internals,
> the migration tool, deep troubleshooting? See the companion
> [Server Deployment Technical Reference](Server_Deployment_Technical_Reference.md).

If a term here is unfamiliar, check the glossary at the end of this chapter before
skipping ahead.

## What This App Needs to Run

This app is not just a folder of web pages — it also needs a few specialized programs
installed on the server to create PDF and Word documents. Installing those programs by
hand, one at a time, is easy to get wrong. Instead, this app comes with a **recipe** that
installs everything it needs automatically, in one step. That recipe is called a "Docker
image," and following this chapter is mostly a matter of running that recipe and telling
it to start.

## One-Time Setup (a brand-new server)

Do this section once, the first time the app is set up on a server. If the server is
already running the app, skip to "Everyday Tasks" below.

These steps are not tied to a particular VPS company. Your provider supplies the
server address, SSH login, and access instructions; the application setup is the same
in principle. The commands in this guide assume the server has been prepared for the
paths and services described in the technical reference.

### Step 1: Choose the server and confirm access

The deployment commands run on the **development computer**, not in a server SSH
session. The live website is [https://hoakit.org](https://hoakit.org); deployment
connects to the server over SSH, not through that website URL. By default, the
shared settings in `scripts/deploy_common.sh` use the `ubuntu` account and the
server's configured IP address with non-interactive sudo. This default also applies
to the template, backup, and server-operations scripts. Do not assume that a
successful SSH login changes that target.

To select the live server by its domain name instead, set `DEPLOY_HOST` to
`ubuntu@hoakit.org` as described below. This is an SSH address, not an HTTPS URL.
An explicitly selected host does not enable sudo automatically; follow the
`DEPLOY_SUDO` instructions below and verify the destination before deploying.

Ask your technical contact for the new server's SSH login and address. On the
development computer, in the project folder, set the target for this Terminal window:

```bash
export DEPLOY_HOST=login@new-server-address
```

Replace `login` and `new-server-address` with the values supplied by the hosting provider.
The setting lasts only in this Terminal window; set it again in a new window. It also
selects the target for the template, backup, and server-operations scripts. Check the
address each time before running one of them.

If the SSH login is a non-root administrator that uses passwordless `sudo`, the
technical contact may enable remote elevation in that same window:

```bash
export DEPLOY_SUDO=1
```

This setting gives the scripts root privileges on the selected server; use it only
with a trusted administrator account. When you explicitly set `DEPLOY_HOST`, sudo
defaults to off unless `DEPLOY_SUDO=1` is also set. For a server whose SSH login
already has the required privileges, use `export DEPLOY_SUDO=0` instead. Neither
setting changes the server's SSH configuration.

Connect to that server using the provider's SSH instructions. Once connected, check
Docker:

```bash
docker --version && docker compose version
```

You should see two lines of version information, no error messages. If you see
"command not found," stop here and contact technical support — the server needs Docker
installed before continuing.

### Step 2: Prepare the server before deploying

The technical contact must prepare MySQL, its application database and user, the
`mysqldump` tool, the code folder, and the secret settings file on the new server.
The deployment script backs up the database **before** it copies code, so these must be
ready first, even on a brand-new server.

The script also needs permission to manage server files and Docker. An SSH login may
need administrator privileges; `DEPLOY_SUDO=1` explicitly requests them without an
interactive password prompt. For example, a provider may supply an `ubuntu` login
instead of a root login. Ask the technical contact to establish and verify a suitable
access method before a live deployment. A dry run succeeding does not prove that the
live deployment has enough permission.

### Step 3: Preview the code transfer

Back on the development computer, in the same Terminal window where you set
`DEPLOY_HOST`, run:

```bash
./deploy.sh --dry-run
```

Read the destination shown at the start and the proposed changes, including any
deletions. Stop if the address or destination folder is wrong or if anything is
unexpected. The preview makes no deployment changes, but it needs SSH access, `rsync`,
and an accessible destination directory.

### Step 4: Complete setup with your technical contact

Follow "Day-One Setup" in the
[Server Deployment Technical Reference](Server_Deployment_Technical_Reference.md).
The live deployment backs up the database, copies code, and performs further setup; it
does not install all server prerequisites. On a new server it can stop after copying
code because the app has not started yet. Continue only after confirming the reported
reason; another error, such as a failed backup or permission error, needs attention.

The code transfer does **not** copy existing member documents, profiles, or catalog
data from the old server. The technical contact must separately restore and verify the
database and runtime data from a suitable backup. Before switching domains, plan a
final synchronized copy so changes made on the old site during testing aren't lost.

### Step 5: Confirm it worked

```bash
docker compose -f docker-compose.prod.yml ps
```

Run this on the server from `/var/www/html`. Look for a line that says the app's
container `Status` is `Up` (or `healthy`). Then visit the test website's address and
confirm you can log in and publish a document. Confirm the restored data and off-site
backups with your technical contact before directing members to the new site.

## Everyday Tasks

### Publishing a code update

When a developer has new changes ready, run these from the development computer, not
the server. In each new Terminal window, first set `DEPLOY_HOST` to the intended
server as described above; otherwise the scripts use their configured default. Then:

```bash
./deploy.sh --dry-run
```

This shows you what *would* change, without changing anything. Confirm the destination
and review the list, especially deletions. If it looks right, run the real update in
the same Terminal window:

```bash
./deploy.sh --live
```

It lists any files on the server that will be deleted and asks you to type `yes` before
it changes anything. It then:

1. saves a backup of members' files and the database on the server;
2. copies the new code;
3. applies any database changes the new code needs;
4. checks that the website responds.

If the backup fails, nothing else happens and nothing on the server changes. Send the
message to your technical contact.

**Before you type `yes`, scan the dry-run list for these names.** Most updates need
nothing more than `./deploy.sh --live`. A few files, though, mean the server needs an
extra step after the update finishes:

| If the list includes...                                                                             | After the update, follow...       |
| --------------------------------------------------------------------------------------------------- | --------------------------------- |
| `Dockerfile.web`, `docker-compose.prod.yml`, anything in `docker/`, or `latex-packages.txt` | "Rebuilding the app," Steps 1–5  |
| `composer.lock` or `composer.json` (and none of the files above)                                | "Rebuilding the app," Step 4 only |

If you're not sure, follow the full rebuild recipe. Running it when it wasn't needed does
no harm; the app is just unavailable for a minute or two while it restarts.

### Publishing an updated template

Use the app's publishing controls for routine template updates. Your technical
contact must first enable the secure connection between the development computer
and the live website. This is a one-time setup; you do not need to enter server
passwords or run commands each time you publish.

1. On the development computer, sign in with an administrator account and enable
   **Author Mode**.
2. Open **Publish**, select the updated publication, and run **Test Publish**.
   Customized publications must pass testing before packaging. Publications with
   fixed downloads use the app's download-readiness check instead.
3. In the publication's row, click **Publish…**. This switches to the packaging
   screen, identified by the heading **Template Ready for Packaging**; that heading
   is not a button or menu item. Confirm the template name and path shown below it.
4. Click **Finalize Publication Info**. Review the publication properties in the
   dialog and click **Save Publication Properties** to save any changes.
   In text fields, use **Command-Z** to undo and **Shift-Command-Z** to redo on
   a Mac; on Windows or Linux, use **Ctrl-Z** and **Ctrl-Y**.
   Undo and redo apply to the active text field. Each field retains up to
   50 edit groups while the form remains open.
5. Back on the packaging screen, click **Package Template** and wait for the green
   check mark beneath that button. This creates the package on the development
   computer; it does not submit it to either catalog. If you change publication
   properties or template files afterward, create the package again.
   If shared content is missing, outdated, or differs from `common_content`, packaging
   stops. Open **Manage shared content…** for that template, review the indicated
   files, and resolve the differences before trying again. A **retest recommended**
   warning means shared content changed after the publication was tested. You
   may still package, but review and test the change before publishing. Rebuild
   any package created before the shared-content change.
   The publishing button stays disabled until packaging succeeds for the selected
   template. Selecting another template, starting a repackage, or saving its
   publication properties disables publishing again; an older ZIP on disk does
   not bypass this step.
6. Under **Publication destination**, choose where the package should go:
   - **Local development catalog** is selected by default. The rightmost button
     reads **Publish to Local Catalog**. Click it to submit to this computer's catalog.
     A spinner appears beneath the button while the request is processing;
     wait for the submission result before continuing.
   - **Live website — https://hoakit.org** selects the live destination. The
     same rightmost button changes to **Publish to Live Website…**, and
     **Don't show in catalog yet** appears beside it. Click the publishing button
     to upload and validate the package privately on the live site; it does not
     activate the release yet. A spinner identifies the current activity. During
     upload, a progress bar shows the measured percentage, MB sent and total,
     average upload speed, elapsed time, and estimated time remaining for the
     upload. At 100%, the message changes to waiting for live website validation;
     **100% uploaded does not mean published**. Read the ready-for-confirmation
     message or error beneath the controls.
7. After live preparation succeeds, a review panel appears on the same screen.
   Check the website address, receiving author account, publications, and whether
   an existing package will be replaced. Review **Don't show in catalog yet**:
   unless you have already changed it, it reflects existing visibility after
   preparation; new publications default to visible. A mixed checkbox means
   the package contains both shown and hidden
   publications. Leave the checkbox unchanged to preserve those individual
   settings, check it to hide every publication in the package, or clear it to
   show every publication, including previously hidden entries.
   Nothing has been published yet.
   Click **Confirm Live Publication** to activate the reviewed release, or
   **Cancel preparation** to dismiss the review without publishing.
   The action row reads **Cancel preparation**, **Check live publication
   status**, then **Confirm Live Publication**. The top three preparation buttons stay
   disabled while this release awaits confirmation. Cancel preparation before
   editing publication information or rebuilding the package. Successful
   publication also unlocks those buttons; an uncertain result keeps them locked
   so you can check status first. After success, the status button remains available.
   Confirmation and status checks also show a spinner while running. Wait for
   the final result; a ready-for-confirmation message is not publication success.

The check marks beneath **Finalize Publication Info** and **Package Template**
are not evidence of a live publication. Read the submission result after the final
action. Use **Return to Publish** above the template summary to return to the
publication list.

Hover over the destination labels, action buttons, or **Don't show in catalog yet**
for a tooltip explaining what each control does. The publishing button's tooltip
changes with the selected destination.

If **Live website** is unavailable, ask your technical contact to complete
"Live Catalog Publishing" in the
[Server Deployment Technical Reference](Server_Deployment_Technical_Reference.md).
Local publishing remains available.

**A hidden publication stays hidden unless you explicitly change live visibility.**
Local updates preserve administrator and author visibility settings. Live updates
also preserve them by default; changing the live checkbox applies your choice
to every publication in that package. Clearing it can restore both administrator
approval and author visibility, so review that choice carefully. Read the completion
message: installing a package and making it visible to members are separate things.
Hiding a catalog listing does not make the installed files private.

**If the connection drops after you confirm, do not immediately publish again.**
Click **Check live publication status** first. If the result says the operation
was interrupted or needs administrator attention, ask your technical contact to
check the catalog before preparing another release.

Live publishing sends the finished package, not the editable author folder. Your
originals stay on the development computer, and member documents are not changed.
The Users, Authors, and Administrators Guides are internal and do not belong in
the member-facing catalog. Users download them from **Documentation** in the
top navigation. The Users Guide is available to everyone; the Authors Guide is
available to approved authors, and the Administrators Guide to administrators.

The Documentation menu opens the guide PDF in `Documentation/Downloads`.
After publishing and reviewing a guide, copy the approved PDF there using its
guide name. Deploy the application to update the server's copy, then open the
guide from the server's menu and check it. Publishing the template alone does not
update this copy.

#### Command-line alternative for technical support

The existing deployment command remains available when source files must also be
transferred. From the project's root folder on the developer's computer:

```bash
./deploy-template.sh Directors_Handbook
```

For another template, replace `Directors_Handbook` with its template folder name.
This command also updates the server's `common_content` files used by that template.
Other templates' unedited copies are updated automatically; any protected copies
are reported for review. Updated templates still need testing, packaging, and
publication to deliver the change. Technical details and preview instructions are in the
[Server Deployment Technical Reference](Server_Deployment_Technical_Reference.md).

This saves a backup, copies only that template's files, and adds the new version to the
template menu members see. Other templates, other authors' work, and members' documents
are not touched. To transfer editable source without adding it to the member-facing
catalog, your technical contact adds `--source-only` to the command. Use that option
for internal guide templates.

### Rebuilding the app (occasional)

Now and then, an update adds something to the recipe itself rather than to the app's
pages: a new font for cover text, a new document-creation program, or a new add-on that
the app's code depends on. These don't take effect until the server rebuilds. The table
in "Publishing a code update" above tells you when that applies, and your technical
contact may also tell you directly.

**Do this after `./deploy.sh --live` has finished**, so the server already has the new
files.

**Step 1: Connect to the server.** From your own computer:

```bash
ssh root@your-server-address
```

Replace `your-server-address` with the address your technical contact gave you. Every
command in the remaining steps is typed on the server.

**Step 2: Go to the app's folder.**

```bash
cd /var/www/html
```

**Step 3: Rebuild and restart.** Paste these two lines one at a time, waiting for each to
finish:

```bash
docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml up -d
```

The first (`build`) assembles the updated recipe. It can take several minutes and prints
a lot of text; that's normal. The second (`up -d`) swaps the running app for the new one.
The site is briefly unavailable while it restarts.

**Step 4: Update the app's add-ons.** This step is easy to miss, and skipping it can
leave features broken even though the site loads. Paste:

```bash
docker compose -f docker-compose.prod.yml exec web composer install --no-dev --optimize-autoloader
```

It ends with a line such as `Generating optimized autoload files`. A note that there is
"Nothing to install, update or remove" is also fine; it means the add-ons were already
current.

*Why this is a separate step:* the app keeps its add-ons (in a folder named `vendor`) on
the server itself rather than inside the recipe, and code updates deliberately don't copy
that folder. This command brings it up to date with the list the developer sent
(`composer.lock`).

**Step 5: Check that it worked.**

```bash
docker compose -f docker-compose.prod.yml ps
```

The `STATUS` column should say `Up`. Then confirm the site answers:

```bash
curl -fsS http://127.0.0.1/index.php >/dev/null && echo OK
```

You should see `OK`. If the update added cover fonts, confirm the server can find one of
them, for example:

```bash
docker compose -f docker-compose.prod.yml exec web fc-match "Oswald"
```

The answer should name Oswald (for example, `Oswald-VariableFont_wght.ttf: "Oswald" "Regular"`).
If it names a different font, such as DejaVu, the font didn't install: send the output
of Step 3 to your technical contact.

Finally, open the website in your browser, log in, and publish a small document as a
PDF. If that works, you're done. Type `exit` to disconnect from the server.

**If any step prints an error,** stop there, copy the last 30–40 lines on the screen, and
send them to your technical contact. Members' documents and profiles aren't affected by
a rebuild; they live in a separate folder that these commands don't touch.

### Adding a new cover font (occasional)

The Cover Builder can use only fonts that are installed on the server. If a font is
missing, the server quietly substitutes another, so the published cover won't match the
design. Adding a font has three parts: download it, add it to the app on a developer's
computer, and rebuild the server so it picks the font up.

*Why not just copy the font file onto the server?* The server's fonts are part of the
recipe described in "What This App Needs to Run." A font copied there by hand would vanish
at the next rebuild, and the Cover Builder wouldn't list it. Fonts travel to the server
with a code update, like everything else.

#### Part 1: Choose and download the font

1. **Pick a font from Google Fonts** (fonts.google.com). These fonts are free to install
   on a server, and the Cover Builder uses Google's copy to show the font in your browser
   while you design. A font from anywhere else needs your technical contact's review
   first: its license must allow installing it on a server and embedding it in PDFs.
2. On the font's page, select **Get font**, then **Download all**, and unzip the file.
3. Look inside the unzipped folder. You'll need:
   - `OFL.txt`: the license, which must travel with the font.
   - The font files, ending in `.ttf`. If there's a folder named `static`, use the files
     in it (one per weight, such as `Lora-Bold.ttf`). If not, use the file or files with
     `VariableFont` in the name. Don't mix the two kinds.

#### Part 2: Add the font to the app (on a developer's computer)

4. **Put the files in the app's font folder.** In the app's code, create a folder under
   `docker/fonts/` named after the font with the spaces removed (for example,
   `docker/fonts/Lora` or `docker/fonts/PlayfairDisplay`). Copy the `.ttf` files and
   `OFL.txt` into it.
5. **Add the font to the Cover Builder's list.** This is a few short code changes,
   listed under "Cover editor foundation" in the developer README
   (`Documentation/README.md`). Ask your developer, or the AI assistant, to
   "add the cover font in `docker/fonts/Lora` following the README checklist." The
   automated cover tests confirm that nothing was missed:

   ```bash
   node docs_factory/tests/cover_editor_test.js
   ```
6. **Install the font on the developer's Mac too**, so covers published there match the
   server. Install it for all users:

   ```bash
   sudo cp docker/fonts/Lora/*.ttf /Library/Fonts/
   ```

   Replace `Lora` with the folder name from Step 4. The Mac asks for your login
   password. Then, in the local app, set some cover text in the new font, publish the
   cover as a PDF, and check its appearance. Authors who design artwork in Illustrator
   should install the font on their own computers as well.

#### Part 3: Put the font on the server

7. **Preview the update** from the developer's computer:

   ```bash
   ./deploy.sh --dry-run
   ```

   The list should include the new files under `docker/fonts/`. As the table in
   "Publishing a code update" says, that means a rebuild.
8. **Send the update:**

   ```bash
   ./deploy.sh --live
   ```
9. **Rebuild the server** by following "Rebuilding the app," Steps 1–5, above. In
   Step 5's font check, use the new font's name:

   ```bash
   docker compose -f docker-compose.prod.yml exec web fc-match "Lora"
   ```

   The answer must name the new font. If it names a different one (such as DejaVu
   Sans), the font isn't installed. Check that the files are in their own folder under
   `docker/fonts/` and end in `.ttf` or `.otf`, then send the output to your technical
   contact.
10. **Try it in the live app.** Open the Cover Builder, choose the new font for a text
    area, save, and publish the cover as a PDF. The text should appear in the new font,
    in the weight you chose.

**Removing a font** works the same way in reverse. Before you remove one, check that no
saved cover or cover template still uses it, because those covers would switch to a
substitute font the next time they're published.

### Restarting the app

If the app seems stuck or unresponsive and a developer asks you to restart it:

```bash
cd /var/www/html
docker compose -f docker-compose.prod.yml restart
```

## Backups

**Automatic, before every update.** Each code or template update first saves a backup on
the server, in the `/srv/hoakit-backups/` folder. The 10 most recent are kept. Restoring
one is a job for your technical contact.

**Automatic, every night, kept off the server.** Around 2:30 a.m. in the configured
backup timezone, the server also sends an
encrypted copy of the database and all member files to a separate storage service
(Backblaze), so they survive even if the server itself fails. Two weeks of daily copies,
two months of weekly copies, and a year of monthly copies are kept. If a nightly backup
fails, the administrator receives an email if backup alerts have been configured and tested.

To check on it, open **Site Administration** and look at **Backups & Server Health**: the
**Last off-site backup** card should say `OK` with last night's date. The same panel can
start a backup, test that the backups can be restored, and send a test alert email, and
the **Restore Files** panel brings back an association's lost or damaged files. See
"Backups and Server Health" in this guide for a walkthrough.

A developer can get the same information from the command line:

```bash
./offsite-backup.sh status
```

The first line should say `OK` with last night's date. If it says `FAILED`, send the output
to your technical contact.

**Keep the backup password safe.** The off-site copies are locked with a password stored
on the server. A copy must also be kept in your organization's password manager: if the
server is lost, the backups can't be opened without it.

## If Something Goes Wrong

**The website shows an error or won't load at all.**
If **Site Administration** still opens, the **Recent Errors** panel lists the site's error
messages from the last three days. Select **Refresh status** in Backups & Server Health
for the latest, then **Copy to clipboard** and send it to your technical contact.

If the site won't load at all, connect to the server and run:

```bash
cd /var/www/html
docker compose -f docker-compose.prod.yml logs web
```

This prints the app's recent activity log. Copy the last 30-40 lines and send them to
your technical contact — this is almost always enough for them to diagnose the problem
without needing to connect to the server themselves.

**A member reports their document (PDF or Word) won't generate.**
This usually means one of the specialized document-creation programs isn't responding.
Restart the app (see "Restarting the app" above) and have the member try again. If it
still fails, send the log output above to your technical contact.

**A member deleted or damaged a document.**
Use **Restore Files** in Site Administration to bring back the file from a nightly backup,
beside the current files. See "Backups and Server Health" in this guide.

**Login works, but saving a profile or uploading a file fails.**
This is usually a permissions problem with the member-file folders mentioned in
"Backups" above. Send this to your technical contact rather than trying to fix it
yourself:

```bash
ls -la /srv/hoakit-data /var/www/html/docs_factory/gendocs
```

**The app won't start after a restart, mentioning "bind source path does not exist."**
One of the member-file folders in `/srv/hoakit-data/` is missing. Don't create it by
hand — an empty folder would hide the real data. Send the message to your technical
contact; the latest backup can restore it.

### When an older profile needs verified ownership

Some profiles were saved before the Kit tracked who owned them. Treat a request
to recover one like a request to hand over the board's files. Confirm the
requester's authority with a board contact you already trust. The Association ID
and details anyone can look up are not proof.

After verification, ask your technical contact to link the confirmed director's
active account as the first owner. Record who approved access and how you
verified it, but don't include private board documents in the support ticket.
Ask the director to sign in and confirm they can load the profile. If the
association already has an owner, have that owner invite the director instead.

For the technical handoff: back up the database, pause workspace requests and
guest cleanup, then confirm the exact on-disk Association ID has neither a
membership row nor a guest access record. Use your database administration
tools to add one row to `association_members` for the verified active user:
use the exact `assn_id`, the user's `uid`, `role` set to `owner`, the approving
administrator's `uid` as `added_by`, and the current Unix time as `added_at`.
Do not overwrite membership or guest credentials. Verify the row before
resuming service.

### Before deleting an account

Site Administration blocks deletion if the account is the only owner of any
association. The message gives you the Association ID. Arrange for a verified
director to become an owner through the association's **Directors** dialog, and
confirm they can load the profile before trying the deletion again. Deleting an
account removes its memberships, not the association's profile or documents.

## Not Yet Set Up (Know Before You Need It)

- **The app currently runs on one server only.** If usage grows to the point that one
  server isn't enough, moving member files to shared storage has to happen first — this
  is a real project for a developer, not a quick setting change. See "Known Limitations"
  in the [Server Deployment Technical Reference](Server_Deployment_Technical_Reference.md)
  for the full picture.

## Glossary

- **Server** — the remote computer that runs the website around the clock, so it's
  available even when your own computer is off.
- **Docker / container** — a way of packaging a program together with everything it
  needs to run, so it behaves the same way on any server. Starting/stopping/restarting
  "the container" means starting/stopping/restarting the app itself.
- **Database** — where the app stores association records and accounts (separate from
  the uploaded files and generated documents).
- **`.env` file** — a small file holding passwords and keys the app needs, kept separate
  from the rest of the code so those secrets are never accidentally shared or published.
- **Deploy / deployment** — the act of copying updated app code onto the server.
- **`ssh`** — the command used to connect to and control the server remotely from your
  own computer.
