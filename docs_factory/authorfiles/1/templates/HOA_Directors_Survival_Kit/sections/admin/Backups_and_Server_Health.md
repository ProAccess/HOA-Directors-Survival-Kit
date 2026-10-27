# Backups and Server Health

Every association trusts this site with documents it can't easily recreate: governing
documents, adopted policies, years of meeting records. Your job as administrator isn't to
run the backups. They run themselves. Your job is to notice when something stops working
and to know how to bring a lost file back. You can do all of that from **Site
Administration**, with no command line and no technical background.

This chapter covers the three panels that help: **Backups & Server Health**, **Restore
Files**, and **Recent Errors**. They exist only on the production server. On a developer's
computer they say so and do nothing.

## How the site protects its data

Two kinds of backups run without anyone touching them:

- **Every night at 2:30 a.m.**, an encrypted copy of the database and every association's
  files is sent to a separate storage service, Backblaze. Because it lives somewhere else,
  it survives even if the server itself is lost. Two weeks of daily copies, two months of
  weekly copies, and a year of monthly copies are kept.
- **Before every update**, and before any restore that replaces files, a copy is saved on
  the server itself. The ten most recent are kept. These are quick to use but share the
  server's fate, which is why the nightly off-site copy matters.

If a nightly backup fails, the administrator receives an email. Treat that email as a
to-do item for the same day, not a curiosity. One missed night is harmless, but a week of
them isn't.

## Checking on things: Backups & Server Health

The top of the panel shows five cards:

| Card | What "good" looks like |
|---|---|
| **Website** | Responding. |
| **Last off-site backup** | OK, dated last night (or this morning). |
| **Off-site storage** | The number of backups kept and the space they use. |
| **Free disk space** | Shown in green while more than 10% of the disk is free. Red means tell your technical contact. |
| **Member data** | The total size of all associations' documents, plus the templates and their files. It should grow slowly; a sudden drop deserves a question. |

The line beneath the cards says when the information was gathered. It refreshes on its
own every hour.

### The buttons

- **Back up now** sends a fresh copy off-site immediately. Use it before anything that
  makes you nervous, such as a large cleanup or a request to delete an association's files.
  It usually takes a few minutes.
- **Test a restore** proves the backups can actually be used. It downloads the newest
  off-site copy into a scratch area, compares it with the live files, checks that the
  database copy is complete, and then deletes the scratch copy. Nothing live is changed.
  Run it once a month. A backup you have never tested is just a hopeful guess.
- **Send test alert** sends the same email a failed backup would. Use it after changing the
  administrator's email address, or if you suspect alerts are going to spam.
- **Refresh status** updates the cards and the Recent Errors panel right now instead of
  waiting for the hourly update.

Only one copy of each operation can run at a time. While one is underway, a panel shows
its progress, and you can leave the page and come back. **Recent activity** lists every
operation, who asked for it, and how it ended. If something fails, open **Details** and
send the text to your technical contact.

### Backups available

Expand **Backups available** to see both kinds of backups. The off-site ones can be
restored from the next panel. The ones on the server are mostly for your technical
contact, but this list lets you confirm they're being made.

## Bringing files back: Restore Files

Use this panel when an association reports a deleted or damaged document, or when files
have to be rolled back to an earlier date. It restores **files only**. Association
profiles, accounts, and other database records are never changed here.

1. **Association.** Choose the association. Each one is listed by name, followed by its
   association ID.
2. **Backup date.** Choose a date when the file was still right. If you're not sure, pick
   the most recent date before the problem was noticed.
3. **Show files in this backup.** This asks the server for the list, which takes a
   moment. Type part of a name into **Filter by name** to narrow it down, then choose a
   single file, a folder, or **Everything for this association**. Nothing is chosen for
   you; this is deliberate.
4. **How to restore.** Choose one:
   - **Beside the current files (recommended).** The restored copy goes into a new folder
     in the association's documents, named "Restored" plus the backup's date and time.
     Nothing else changes. The association can compare the two versions and keep what
     it needs, and nothing can be lost by mistake.
   - **Replace the current files.** The chosen file or folder is put back exactly as it
     was in the backup. For a folder, this means anything added to it since that date is
     removed. Before replacing anything, the server saves a copy of all current files, so
     even this can be undone. You'll be asked to confirm.
5. Select **Restore**. The result appears in the progress panel and in Recent activity,
   including where the files were put.

> **When in doubt, restore beside.** A side-by-side copy is easy to delete later. A
> replacement, though recoverable, takes your technical contact's help to undo.

Tell the association what you did and where to find the restored copy. If you restored
beside the current files, they can delete the "Restored" folder once they've finished.

## Spotting trouble early: Recent Errors

This panel shows the website's error messages from the last three days, newest last. The
list starts over whenever the app is restarted, so an empty panel right after a restart
is normal. A few errors are normal too: a member's browser dropped a connection, or a
search engine requested a page that doesn't exist. What deserves attention is a sudden
burst of errors, or the same error repeating after a member reports a problem.

You don't need to understand the messages. When something is wrong, select **Copy to
clipboard** and paste the text into an email to your technical contact, along with what
the member was doing and when. That one step usually saves a day of back-and-forth.

## What still needs a technical contact

These are rare, high-stakes jobs that are deliberately left off the dashboard:

- **Restoring the database** (association records and accounts). This is all or nothing.
  It would undo everyone's changes since the backup, not just one association's.
- **Rebuilding a lost server** from the off-site backups.
- **Restoring from a backup on the server itself**, such as undoing a replacement made in
  Restore Files.
- **Setting up the backups, or changing where they are stored.**

The [Server Deployment Guide](Server_Deployment_Guide.md) explains these steps in plain
terms, and the [Server Deployment Technical Reference](Server_Deployment_Technical_Reference.md)
has the exact commands.

## A simple routine

- **Weekly:** glance at the cards. Is the last off-site backup from last night?
- **Monthly:** run **Test a restore**, and read through Recent Errors.
- **Whenever you change the administrator's email address:** run **Send test alert**.
- **Once a year:** confirm the backup password and the server's settings file are still in
  your organization's password manager. Without that password, nobody can open the
  off-site backups, including Backblaze.
