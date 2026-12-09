<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_studentemail\local;

/**
 * Built-in demo mail server.
 *
 * When "Demo mode" is ticked in the plugin settings, every call that would go
 * to the cPanel API, the IMAP server or the SMTP server is answered from two
 * Moodle tables instead:
 *
 *  - local_studentemail_demobox holds the demo mailboxes (address, password
 *    hash, quota);
 *  - local_studentemail_demomsg holds the messages in each mailbox folder.
 *
 * This lets a site try the whole plugin (provisioning, the student mailbox,
 * sending between students, drafts, the dashboard tools and the IMAP sign-in
 * plugin auth_studentemail) without owning a cPanel server. Nothing ever
 * leaves the Moodle site: mail to an address outside the demo domain is only
 * filed in the sender's Sent folder.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class demo_server {
    /** @var string Mail domain used when the site has not set one. Reserved by RFC 2606. */
    const DEFAULT_DOMAIN = 'students.example.edu';

    /** @var string Mailbox table. */
    const TABLE_BOX = 'local_studentemail_demobox';

    /** @var string Message table. */
    const TABLE_MSG = 'local_studentemail_demomsg';

    /** @var string[] Folders every demo mailbox has, in display order. */
    const FOLDERS = ['INBOX', 'Drafts', 'Sent', 'Spam', 'Trash'];

    /** @var int Largest attachment kept in demo mode, in bytes. */
    const MAX_ATTACHMENT = 2097152;

    /**
     * Is demo mode switched on?
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return !empty(get_config('local_studentemail', 'demo_mode'));
    }

    /**
     * The mail domain demo mailboxes are created on.
     *
     * @return string
     */
    public static function domain(): string {
        $domain = strtolower(trim((string)get_config('local_studentemail', 'email_domain')));
        return $domain !== '' ? $domain : self::DEFAULT_DOMAIN;
    }

    /**
     * The mail domain the plugin should use: the demo domain in demo mode,
     * otherwise the configured email domain exactly as saved.
     *
     * @return string
     */
    public static function site_domain(): string {
        if (self::is_enabled()) {
            return self::domain();
        }
        return (string)get_config('local_studentemail', 'email_domain');
    }

    /**
     * Prepare the site for demo mode: fill in an email domain when none is set.
     *
     * Called when the demo mode setting is saved.
     */
    public static function prepare_site(): void {
        if (!self::is_enabled()) {
            return;
        }
        if (trim((string)get_config('local_studentemail', 'email_domain')) === '') {
            set_config('email_domain', self::DEFAULT_DOMAIN, 'local_studentemail');
        }
    }

    // -------------------------------------------------------------------------
    // Replacement for the cPanel API
    // -------------------------------------------------------------------------.

    /**
     * Answer a cPanel UAPI or JSON API v2 Email call.
     *
     * Returns the same shape as cpanel_api's private callers:
     * ['success' => bool, 'message' => string, 'data' => mixed].
     *
     * @param  string $function cPanel function name (UAPI or API 2 spelling)
     * @param  array  $params   Call parameters
     * @return array
     */
    public static function cpanel_call(string $function, array $params): array {
        global $DB;

        $domain = strtolower(trim((string)($params['domain'] ?? ''))) ?: self::domain();
        $localpart = strtolower(trim((string)($params['email'] ?? '')));
        if (strpos($localpart, '@') !== false) {
            $localpart = substr($localpart, 0, strpos($localpart, '@'));
        }
        $address = $localpart . '@' . $domain;

        switch ($function) {
            case 'add_pop':
            case 'addpop':
                if ($localpart === '' || !preg_match('/^[a-z0-9._-]+$/', $localpart)) {
                    return self::fail('Invalid mailbox name.');
                }
                if ($DB->record_exists(self::TABLE_BOX, ['email' => $address])) {
                    return self::fail('The account ' . $address . ' already exists!');
                }
                $now = time();
                $DB->insert_record(self::TABLE_BOX, (object)[
                    'email'        => $address,
                    'passwordhash' => password_hash((string)($params['password'] ?? ''), PASSWORD_DEFAULT),
                    'quota_mb'     => (int)($params['quota'] ?? 1024),
                    'seeded'       => 0,
                    'timecreated'  => $now,
                    'timemodified' => $now,
                ]);
                return self::ok($address);

            case 'delete_pop':
            case 'delpop':
                if (!$DB->record_exists(self::TABLE_BOX, ['email' => $address])) {
                    return self::fail('The account ' . $address . ' does not exist.');
                }
                $DB->delete_records(self::TABLE_MSG, ['mailbox' => $address]);
                $DB->delete_records(self::TABLE_BOX, ['email' => $address]);
                return self::ok('');

            case 'passwd_pop':
                $box = $DB->get_record(self::TABLE_BOX, ['email' => $address]);
                if (!$box) {
                    return self::fail('The account ' . $address . ' does not exist.');
                }
                $box->passwordhash = password_hash((string)($params['password'] ?? ''), PASSWORD_DEFAULT);
                $box->timemodified = time();
                $DB->update_record(self::TABLE_BOX, $box);
                return self::ok('');

            case 'edit_pop_quota':
            case 'editquota':
                $box = $DB->get_record(self::TABLE_BOX, ['email' => $address]);
                if (!$box) {
                    return self::fail('The account ' . $address . ' does not exist.');
                }
                $box->quota_mb = (int)($params['quota'] ?? 0);
                $box->timemodified = time();
                $DB->update_record(self::TABLE_BOX, $box);
                return self::ok('');

            case 'list_pops':
            case 'list_pops_with_disk':
            case 'listpopswithdisk':
                $list = [];
                $boxes = $DB->get_records_select(
                    self::TABLE_BOX,
                    $DB->sql_like('email', ':suffix', false),
                    ['suffix' => '%@' . $DB->sql_like_escape($domain)],
                    'email ASC'
                );
                foreach ($boxes as $box) {
                    $user = substr($box->email, 0, strpos($box->email, '@'));
                    $list[] = [
                        'email'     => $box->email,
                        'login'     => $box->email,
                        'user'      => $user,
                        'domain'    => $domain,
                        'diskquota' => (int)$box->quota_mb,
                        'diskused'  => 0,
                    ];
                }
                return self::ok($list);

            default:
                return self::fail('Demo mode does not support the cPanel function ' . $function . '.');
        }
    }

    /**
     * Success result in cpanel_api's format.
     *
     * @param  mixed $data
     * @return array
     */
    private static function ok($data): array {
        return ['success' => true, 'message' => '', 'data' => $data];
    }

    /**
     * Failure result in cpanel_api's format.
     *
     * @param  string $message
     * @return array
     */
    private static function fail(string $message): array {
        return ['success' => false, 'message' => 'Demo mail server: ' . $message, 'data' => null];
    }

    // -------------------------------------------------------------------------
    // Mailboxes
    // -------------------------------------------------------------------------.

    /**
     * Does a demo mailbox exist for this address?
     *
     * @param  string $email
     * @return bool
     */
    public static function mailbox_exists(string $email): bool {
        global $DB;
        return $DB->record_exists(self::TABLE_BOX, ['email' => strtolower(trim($email))]);
    }

    /**
     * Check a mailbox password, the way an IMAP login would.
     *
     * @param  string $email
     * @param  string $password
     * @return bool
     */
    public static function check_password(string $email, string $password): bool {
        global $DB;
        if ($password === '') {
            return false;
        }
        $box = $DB->get_record(self::TABLE_BOX, ['email' => strtolower(trim($email))]);
        return $box && password_verify($password, $box->passwordhash);
    }

    /**
     * Resolve an IMAP login name (full address or local part) to a demo mailbox address.
     *
     * @param  string $login
     * @return string Address, or '' when there is no such mailbox
     */
    public static function resolve_login(string $login): string {
        $login = strtolower(trim($login));
        if ($login === '') {
            return '';
        }
        if (strpos($login, '@') === false) {
            $login .= '@' . self::domain();
        }
        return self::mailbox_exists($login) ? $login : '';
    }

    // -------------------------------------------------------------------------
    // Messages
    // -------------------------------------------------------------------------.

    /**
     * File a message in a mailbox folder.
     *
     * @param  string $mailbox     Mailbox address
     * @param  string $folder      Folder name
     * @param  array  $message     Keys: sender, sendername, recipients, cc, subject, body, attachments, draftid
     * @param  bool   $seen        Mark as read
     * @param  int    $time        Time received (0 = now)
     * @return int    New message id
     */
    public static function file_message(string $mailbox, string $folder, array $message, bool $seen = false, int $time = 0): int {
        global $DB;
        return (int)$DB->insert_record(self::TABLE_MSG, (object)[
            'mailbox'     => strtolower($mailbox),
            'folder'      => $folder,
            'sender'      => (string)($message['sender'] ?? ''),
            'sendername'  => (string)($message['sendername'] ?? ''),
            'recipients'  => (string)($message['recipients'] ?? ''),
            'cc'          => (string)($message['cc'] ?? ''),
            'subject'     => \core_text::substr((string)($message['subject'] ?? ''), 0, 255),
            'body'        => (string)($message['body'] ?? ''),
            'attachments' => !empty($message['attachments']) ? json_encode($message['attachments']) : null,
            'draftid'     => (string)($message['draftid'] ?? ''),
            'seen'        => $seen ? 1 : 0,
            'flagged'     => 0,
            'timecreated' => $time ?: time(),
        ]);
    }

    /**
     * Put a few welcome messages in a demo mailbox the first time it is opened.
     *
     * @param string $mailbox Mailbox address
     */
    public static function seed_mailbox(string $mailbox): void {
        global $DB;

        $mailbox = strtolower($mailbox);
        $box = $DB->get_record(self::TABLE_BOX, ['email' => $mailbox]);
        if (!$box || !empty($box->seeded)) {
            return;
        }

        // The mailbox page asks for folders and messages at the same time:
        // take a lock so only one request adds the welcome messages.
        $lockfactory = \core\lock\lock_config::get_lock_factory('local_studentemail_demo');
        $lock = $lockfactory->get_lock('seed_' . $box->id, 10);
        if (!$lock) {
            return;
        }
        try {
            if (!$DB->get_field(self::TABLE_BOX, 'seeded', ['id' => $box->id])) {
                $transaction = $DB->start_delegated_transaction();
                self::add_welcome_messages($mailbox);
                $DB->set_field(self::TABLE_BOX, 'seeded', 1, ['id' => $box->id]);
                $transaction->allow_commit();
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Add the three sample messages to a mailbox's INBOX.
     *
     * @param string $mailbox Mailbox address
     */
    private static function add_welcome_messages(string $mailbox): void {
        global $SITE;

        $domain = self::domain();
        $sitename = format_string($SITE->fullname, true, ['context' => \context_system::instance()]);
        $now = time();
        $a = (object)['email' => $mailbox, 'site' => $sitename];

        self::file_message($mailbox, 'INBOX', [
            'sender'     => 'studentservices@' . $domain,
            'sendername' => get_string('demo_seed_from_services', 'local_studentemail'),
            'recipients' => $mailbox,
            'subject'    => get_string('demo_seed_welcome_subject', 'local_studentemail', $a),
            'body'       => get_string('demo_seed_welcome_body', 'local_studentemail', $a),
        ], false, $now - 3 * HOURSECS);

        self::file_message($mailbox, 'INBOX', [
            'sender'      => 'library@' . $domain,
            'sendername'  => get_string('demo_seed_from_library', 'local_studentemail'),
            'recipients'  => $mailbox,
            'subject'     => get_string('demo_seed_library_subject', 'local_studentemail'),
            'body'        => get_string('demo_seed_library_body', 'local_studentemail'),
            'attachments' => [[
                'filename' => 'library-hours.txt',
                'mime'     => 'text/plain',
                'data'     => base64_encode(get_string('demo_seed_library_file', 'local_studentemail')),
            ]],
        ], false, $now - 2 * HOURSECS);

        self::file_message($mailbox, 'INBOX', [
            'sender'     => 'trainer@' . $domain,
            'sendername' => get_string('demo_seed_from_trainer', 'local_studentemail'),
            'recipients' => $mailbox,
            'subject'    => get_string('demo_seed_trainer_subject', 'local_studentemail'),
            'body'       => get_string('demo_seed_trainer_body', 'local_studentemail'),
        ], true, $now - DAYSECS);
    }

    /**
     * Deliver a sent message: file it in the sender's Sent folder and in the
     * INBOX of every demo mailbox it is addressed to.
     *
     * @param  string $from        Sender address
     * @param  string $fromname    Sender display name
     * @param  string $to          Comma-separated recipients
     * @param  string $cc          Comma-separated CC recipients
     * @param  string $subject
     * @param  string $body        HTML body
     * @param  array  $attachments List of ['filename', 'mime', 'data' (base64)]
     * @return array  ['sentid' => int, 'delivered' => string[], 'outside' => string[]]
     */
    public static function deliver(
        string $from,
        string $fromname,
        string $to,
        string $cc,
        string $subject,
        string $body,
        array $attachments = []
    ): array {
        $message = [
            'sender'      => strtolower($from),
            'sendername'  => $fromname,
            'recipients'  => $to,
            'cc'          => $cc,
            'subject'     => $subject,
            'body'        => $body,
            'attachments' => $attachments,
        ];
        $sentid = self::file_message($from, 'Sent', $message, true);

        $delivered = [];
        $outside = [];
        $all = array_unique(array_filter(array_map(
            static fn($a) => strtolower(trim($a)),
            explode(',', $to . ',' . $cc)
        )));
        foreach ($all as $address) {
            if (self::mailbox_exists($address)) {
                self::seed_mailbox($address);
                self::file_message($address, 'INBOX', $message);
                $delivered[] = $address;
            } else {
                $outside[] = $address;
            }
        }
        return ['sentid' => $sentid, 'delivered' => $delivered, 'outside' => $outside];
    }

    /**
     * Number of messages in each folder of a mailbox.
     *
     * @param  string $mailbox
     * @return array [folder => count]
     */
    public static function folder_counts(string $mailbox): array {
        global $DB;
        $counts = array_fill_keys(self::FOLDERS, 0);
        $rows = $DB->get_records_sql(
            'SELECT folder, COUNT(1) AS n FROM {' . self::TABLE_MSG . '} WHERE mailbox = ? GROUP BY folder',
            [strtolower($mailbox)]
        );
        foreach ($rows as $row) {
            $counts[$row->folder] = (int)$row->n;
        }
        return $counts;
    }

    /**
     * Remove every demo mailbox and message. Used by the dashboard reset action.
     */
    public static function reset(): void {
        global $DB;
        $DB->delete_records(self::TABLE_MSG);
        $DB->delete_records(self::TABLE_BOX);
    }
}
