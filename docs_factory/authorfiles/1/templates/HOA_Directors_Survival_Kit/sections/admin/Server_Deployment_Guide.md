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

### Step 1: Confirm the server has what it needs

Connect to the server (your technical contact will give you the command for this, usually
something like `ssh root@your-server-address`). Once connected, paste this and press
Enter:

```bash
docker --version && docker compose version
```

You should see two lines of version information, no error messages. If you see
"command not found," stop here and contact technical support — the server needs Docker
installed before continuing.

### Step 2: Get the app's files onto the server

This is normally done from a developer's computer, not the server itself, using a
one-word command:

```bash
./deploy.sh --live
```

This copies the app's code onto the server. It does **not** touch anything member
associations have already saved (documents, profiles) — those are kept in a separate
folder on the server that code updates can't reach.

On a brand-new server, the first run ends with a message that the app isn't running yet.
That's expected; continue with the next steps. Your technical contact follows the
"Day-One Setup" steps in the
[Server Deployment Technical Reference](Server_Deployment_Technical_Reference.md), which
also create that separate data folder.

### Step 3: Provide the secret settings file

The app needs a small file named `.env` on the server, containing passwords and keys
that must never be stored in the app's regular files. Your technical contact will provide
this file's contents; save it at `/var/www/html/.env` on the server, then lock it down so
only the server itself can read it:

```bash
chmod 600 /var/www/html/.env
```

### Step 4: Build and start the app

From the app's folder on the server (`/var/www/html`), run:

```bash
cd /var/www/html
docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml up -d
```

The first command (`build`) assembles the recipe — expect this to take several minutes
the first time. The second command (`up -d`) starts the app running in the background.

### Step 5: Set up the database (first time only)

The app stores every association's records in a database that lives separately from the
site's files. On a brand-new server, this needs to be created once, then loaded with a
starting copy of the data. Your technical contact normally does this step — connecting
to the database and running a short list of commands they'll provide, then transferring
a data file from a development computer onto the server and loading it in. Once they
confirm this is done, move to the next step to verify everything is working.

### Step 6: Confirm it worked

```bash
docker compose -f docker-compose.prod.yml ps
```

Look for a line that says the app's container `Status` is `Up` (or `healthy`). Then visit
the website's address in a browser and confirm the login page appears, and that you can
actually log in.

## Everyday Tasks

### Publishing a code update

When a developer has new changes ready, most updates only need this (run from a
developer's computer, not the server):

```bash
./deploy.sh --dry-run
```

This shows you what *would* change, without changing anything — always look this over
first. If it looks right, run the real update:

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

### Publishing an updated template

When a template (for example, the Directors Handbook) has been updated on a developer's
computer, publish it to members with:

```bash
./deploy-template.sh Directors_Handbook
```

This saves a backup, copies only that template's files, and adds the new version to the
template menu members see. Other templates, other authors' work, and members' documents
are not touched. The Authors and Administrators Guides are internal and never go in that
menu; your technical contact updates them with `--source-only` added to the end of the
command.

### When you're told to "rebuild" (rare)

Occasionally a change adds something the recipe itself needs (not just a page or feature,
but a new underlying tool). Your technical contact will tell you when this is required.
When they do, run this on the server:

```bash
cd /var/www/html
docker compose -f docker-compose.prod.yml up -d --build
```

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

**Automatic, every night, kept off the server.** At 2:30 a.m. the server also sends an
encrypted copy of the database and all member files to a separate storage service
(Backblaze), so they survive even if the server itself fails. Two weeks of daily copies,
two months of weekly copies, and a year of monthly copies are kept. If a nightly backup
fails, the administrator receives an email.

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
