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

use local_studentemail\email_manager;
use local_studentemail\imap_client;

/**
 * Student mailbox actions, called by the local_studentemail_mailbox_* external functions.
 *
 * Every action works on the mailbox of the signed-in user only.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mailbox_actions {
    /** @var int Largest page of messages a request may ask for. */
    const MAX_LIMIT = 200;

    /** @var int Largest signature kept, in bytes. */
    const MAX_SIGNATURE = 2048;

    /**
     * Run one mailbox action for the signed-in user.
     *
     * @param string $action Action name.
     * @param array $params Validated parameters.
     * @return array Result sent back to the mailbox as JSON.
     */
    public static function run(string $action, array $params): array {
        global $USER;

        if ($action === 'save_signature') {
            $sig = \core_text::substr(clean_param($params['signature'] ?? '', PARAM_TEXT), 0, self::MAX_SIGNATURE);
            set_user_preference('local_studentemail_signature', $sig);
            return ['success' => true];
        }
        if ($action === 'get_signature') {
            return ['success' => true, 'signature' => get_user_preferences('local_studentemail_signature', '')];
        }

        try {
            $creds = self::credentials();
            if (isset($creds['success'])) {
                return $creds;
            }
            if ($action === 'send_message') {
                return self::send($creds, $params, []);
            }
            $client = imap_client::create($creds['email'], $creds['password']);
            $folder = clean_param($params['folder'] ?? 'INBOX', PARAM_TEXT) ?: 'INBOX';
            $limit = min(max(1, (int)($params['limit'] ?? 50)), self::MAX_LIMIT);
            $offset = max(0, (int)($params['offset'] ?? 0));

            switch ($action) {
                case 'get_folder':
                    $result = $client->get_messages($folder, $limit, $offset);
                    $client->close();
                    return ['success' => true] + $result;

                case 'get_message':
                    $msg = $client->get_message((int)$params['msgno'], $folder);
                    $client->close();
                    return ['success' => true, 'message' => $msg];

                case 'save_draft':
                    $draftid = clean_param($params['draftid'] ?? '', PARAM_ALPHANUMEXT);
                    $result = $client->save_draft(
                        $creds['email'],
                        fullname($USER),
                        clean_param($params['to'] ?? '', PARAM_TEXT),
                        clean_param($params['subject'] ?? '', PARAM_TEXT),
                        clean_param($params['body'] ?? '', PARAM_CLEANHTML),
                        clean_param($params['cc'] ?? '', PARAM_TEXT),
                        $draftid
                    );
                    $client->close();
                    return [
                        'success'  => true,
                        'message'  => get_string('draft_saved', 'local_studentemail'),
                        'folder'   => $result['folder'],
                        'replaced' => $result['replaced'],
                        'draftid'  => $draftid,
                        'saved_at' => userdate(time(), get_string('strftimetime', 'langconfig')),
                    ];

                case 'delete_draft':
                    $removed = $client->delete_drafts_by_id(clean_param($params['draftid'] ?? '', PARAM_ALPHANUMEXT));
                    $client->close();
                    return ['success' => true, 'removed' => $removed];

                case 'mark_read':
                    $client->connect($folder);
                    $client->mark_read((int)$params['msgno'], !empty($params['read']));
                    $client->close();
                    return ['success' => true];

                case 'delete_message':
                    $client->delete_message((int)$params['msgno'], $folder);
                    $client->close();
                    return ['success' => true, 'message' => get_string('message_deleted', 'local_studentemail')];

                case 'get_unread':
                    $count = $client->get_unread_count($folder);
                    $client->close();
                    return ['success' => true, 'unread' => $count];

                case 'get_folders':
                    $folders = $client->list_folders();
                    $client->close();
                    return ['success' => true, 'folders' => $folders];

                case 'get_attachment':
                    $partnum = (string)$params['partnum'];
                    // Only digits and dots make an IMAP part number.
                    if (!preg_match('/^[\d.]+$/', $partnum)) {
                        return ['success' => false, 'message' => get_string('error_partnumber', 'local_studentemail')];
                    }
                    $att = $client->get_attachment((int)$params['msgno'], $partnum, $folder);
                    $client->close();
                    return ['success' => true] + $att;

                case 'server_search':
                    $query = clean_param($params['query'] ?? '', PARAM_TEXT);
                    $result = $client->search_messages($folder, $query, $limit, $offset);
                    $client->close();
                    return ['success' => true] + $result;

                case 'move_message':
                    $from = clean_param($params['fromfolder'], PARAM_TEXT);
                    $to = clean_param($params['tofolder'], PARAM_TEXT);
                    $client->move_message((int)$params['msgno'], $from, $to);
                    $client->close();
                    return ['success' => true, 'message' => get_string('message_moved', 'local_studentemail', s($to))];

                case 'toggle_flag':
                    $flagged = !empty($params['flagged']);
                    $client->toggle_flag((int)$params['msgno'], $folder, $flagged);
                    $client->close();
                    return ['success' => true, 'flagged' => $flagged];
            }
            throw new \invalid_parameter_exception('Unknown action ' . $action);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Load the signed-in user's mailbox address and password.
     *
     * An active mailbox with no stored password gets a new one, so the
     * student does not see an error for accounts linked before the plugin
     * knew the password.
     *
     * @return array ['email' => ..., 'password' => ...], or an error result with 'success' => false.
     */
    public static function credentials(): array {
        global $USER;

        $manager = new email_manager();
        $creds = $manager->get_account_for_user($USER->id);
        if (!$creds || $creds['status'] !== 'active' || empty($creds['email'])) {
            return ['success' => false, 'message' => get_string('error_noactiveaccount', 'local_studentemail')];
        }
        $password = $creds['password'];
        if (empty($password)) {
            $reset = $manager->reset_password($USER->id);
            if (empty($reset['success'])) {
                return [
                    'success' => false,
                    'message' => get_string('error_autoresetfailed', 'local_studentemail', $reset['message'] ?? ''),
                ];
            }
            $password = $reset['new_password'];
        }
        return ['email' => $creds['email'], 'password' => $password];
    }

    /**
     * Send a message from the signed-in user's mailbox.
     *
     * @param array $creds Result of {@see credentials()}.
     * @param array $params to, cc, subject, body, draftid.
     * @param array $attachments Uploaded files, each ['name', 'tmp', 'mime'].
     * @return array
     */
    public static function send(array $creds, array $params, array $attachments): array {
        global $USER;

        $to = clean_param($params['to'] ?? '', PARAM_TEXT);
        $cc = clean_param($params['cc'] ?? '', PARAM_TEXT);
        $subject = clean_param($params['subject'] ?? '', PARAM_TEXT);
        // The body is HTML from the rich-text editor: PARAM_CLEANHTML keeps the
        // formatting and strips scripts and unsafe markup.
        $body = clean_param($params['body'] ?? '', PARAM_CLEANHTML);
        $draftid = clean_param($params['draftid'] ?? '', PARAM_ALPHANUMEXT);

        $recipients = array_filter(array_map('trim', explode(',', $to)));
        if (empty($recipients)) {
            return ['success' => false, 'message' => get_string('error_norecipient', 'local_studentemail')];
        }
        foreach ($recipients as $r) {
            if (!validate_email($r)) {
                return ['success' => false, 'message' => get_string('error_invalidrecipient', 'local_studentemail', s($r))];
            }
        }
        foreach (array_filter(array_map('trim', explode(',', $cc))) as $r) {
            if (!validate_email($r)) {
                return ['success' => false, 'message' => get_string('error_invalidcc', 'local_studentemail', s($r))];
            }
        }

        \core_php_time_limit::raise(90);
        $client = imap_client::create($creds['email'], $creds['password']);
        try {
            $client->send_message($creds['email'], fullname($USER), $to, $subject, $body, $cc, $attachments);
        } catch (\Throwable $e) {
            // Moodle exceptions keep the detail in ->a.
            $detail = (isset($e->a) && is_string($e->a) && $e->a !== '') ? $e->a : $e->getMessage();
            return ['success' => false, 'message' => get_string('error_sendfailed', 'local_studentemail', $detail)];
        }

        // The message is delivered: nothing below may turn this into a failure.
        $sentfiled = false;
        $sentfolder = '';
        try {
            $sentfiled = $client->append_sent_copy();
            $sentfolder = $client->get_last_append_folder();
        } catch (\Throwable $ae) {
            $sentfiled = false;
        }
        if (!$sentfiled) {
            debugging('local_studentemail: sent copy not filed: ' . $client->get_append_log(), DEBUG_DEVELOPER);
        }
        if ($draftid !== '') {
            try {
                $client->delete_drafts_by_id($draftid);
            } catch (\Throwable $de) {
                $draftid = '';
            }
        }
        $client->close();

        return [
            'success'     => true,
            'message'     => get_string('messagesent', 'local_studentemail'),
            'sent_filed'  => $sentfiled,
            'sent_folder' => $sentfolder,
        ];
    }
}
