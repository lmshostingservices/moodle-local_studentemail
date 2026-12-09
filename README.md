# Student Email Manager (local_studentemail)

## Summary

Gives every student a college email address on your cPanel mail server and a
built-in mailbox inside Moodle, so they can read and send college mail without
leaving the site.

## Description

Student Email Manager creates a mailbox on your cPanel server for each student
(automatically when they are created or enrolled, or in bulk from the
dashboard), stores the mailbox password encrypted, and emails the student
their new address. Administrators get a dashboard to create, link, import,
suspend, restore, archive and reset mailboxes, check data quality, export a CSV
report and test the cPanel, SMTP and IMAP connections.

Students get **My Email**, a full mailbox inside Moodle at
`/local/studentemail/mailbox.php`: folders, reading, writing with a rich-text
editor, attachments, drafts, sent copies, search, stars and moving messages.
Mail is read over IMAP and sent over SMTP on your own server.

Pair it with **auth_studentemail** so students can sign in to Moodle with
their college email address and mailbox password.

Requirements: Moodle 4.0 to 5.3, a cPanel account with an API token, and the
PHP `imap` extension for the mailbox (not needed in demo mode).

## Demo mode (try it without a cPanel server)

Tick **Site administration > Plugins > Local plugins > Student Email Manager >
Settings > Demo mode**. The plugin then uses a built-in demo mail server kept in
the Moodle database instead of cPanel, IMAP and SMTP:

1. Open the **Student Email Manager dashboard** and click **Create** for a
   student (or **Create missing** for everyone). The mailbox is created on the
   demo server, on your email domain or `students.example.edu` if none is set.
2. Log in as that student and open **My Email**. The mailbox has three sample
   messages. Reading, writing, drafts, sent, search, stars, moving and
   attachments all work.
3. Send a message to another student's demo address: it arrives in their
   inbox. Mail to any other address is only filed in Sent; nothing leaves the
   site.
4. With **auth_studentemail** enabled, students can also sign in to Moodle with
   their demo mailbox password.

Demo mode needs no PHP imap extension and no unlock. Untick it before
connecting a real cPanel server: demo mailboxes are not copied to cPanel.

## Drafts and Sent (v1.5.35)

Both live in the student's **real cPanel mailbox** over IMAP, so the same
messages appear in Moodle, in cPanel/Roundcube webmail, and in any mail client.

**Sent** — after SMTP delivery succeeds, the exact MIME source that went out is
appended to the mailbox's Sent folder. The folder name is auto-detected
(`Sent`, `INBOX.Sent`, `Sent Items`, …) and created if the account has none.
The append runs *after* the JSON response has been flushed, so a slow or
unavailable Sent folder can never make a successful send look like a failure.

**Drafts** — compose content is never discarded by closing the pane. It is:

* kept in the compose pane (reopening Compose brings it back),
* backed up in browser `localStorage` between saves,
* autosaved to the IMAP Drafts folder every 25 seconds,
* saved when the pane is closed or the folder is switched,
* saved on demand with the **Save draft** button.

Each draft carries an `X-SEM-Draft-Id` header, so re-saving replaces the
previous revision instead of piling up copies. Clicking a message in Drafts
reopens it in the editor; sending deletes the draft it came from. **Discard**
removes it everywhere, with confirmation.

Note: file attachments are not stored in drafts — attach files before sending.

### Requirements

* PHP `imap` extension enabled.
* IMAP settings configured (in `auth_studentemail`, or `local_studentemail` as
  fallback) and SMTP settings under `local_studentemail`.
* The mailbox user needs permission to create folders if Sent/Drafts are absent.

### Troubleshooting

Append results are written to `$CFG->dataroot/sem_send_debug.txt`
(`sent-copy filed=yes|no` plus the IMAP error, when any).

## Licence

GNU GPL v3 or later.
