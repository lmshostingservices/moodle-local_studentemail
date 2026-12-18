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

use local_studentemail\imap_client;

/**
 * Mailbox client used in demo mode.
 *
 * Has the same public methods as imap_client, but reads and writes the demo
 * mail tables (see demo_server) instead of talking to IMAP and SMTP servers,
 * so it needs neither the PHP imap extension nor a mail server. Message
 * numbers are the ids of rows in local_studentemail_demomsg.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class demo_imap_client extends imap_client {
    /** @var string Mailbox address */
    private string $mailbox;
    /** @var string Mailbox password */
    private string $secret;
    /** @var string Folder selected by connect() */
    private string $current = 'INBOX';
    /** @var bool Signed in */
    private bool $signedin = false;
    /** @var string Notes on the last Sent/Drafts filing */
    private string $demolog = '';
    /** @var string Folder the last Sent/Drafts filing went to */
    private string $demofolder = '';
    /** @var bool Whether the last send already filed its Sent copy */
    private bool $sentfiled = false;

    /**
     * Construct. Does not call the parent: no IMAP settings are needed.
     *
     * @param string $email
     * @param string $password
     */
    public function __construct(string $email, string $password) {
        $this->mailbox = strtolower(trim($email));
        $this->secret = $password;
    }

    /**
     * Sign in to the demo mailbox and select a folder.
     *
     * @param  string $folder
     * @throws \moodle_exception when the address or password is wrong
     */
    public function connect(string $folder = 'INBOX'): void {
        if (!$this->signedin) {
            if (!demo_server::check_password($this->mailbox, $this->secret)) {
                throw new \moodle_exception(
                    'error_imap_connect',
                    'local_studentemail',
                    '',
                    get_string('demo_loginfailed', 'local_studentemail')
                );
            }
            $this->signedin = true;
            demo_server::seed_mailbox($this->mailbox);
        }
        $this->current = $this->folder_name($folder);
    }

    /**
     * Close. Nothing to release in demo mode.
     */
    public function close(): void {
    }

    /**
     * Folders in the demo mailbox.
     *
     * @return array
     */
    public function list_folders(): array {
        $this->connect('INBOX');
        return demo_server::FOLDERS;
    }

    /**
     * Message summaries for a folder, newest first.
     *
     * @param  string $folder
     * @param  int    $limit
     * @param  int    $offset
     * @return array
     */
    public function get_messages(string $folder = 'INBOX', int $limit = 50, int $offset = 0): array {
        global $DB;
        $this->connect($folder);
        $params = ['mailbox' => $this->mailbox, 'folder' => $this->current];
        $total = $DB->count_records(demo_server::TABLE_MSG, $params);
        $rows = $DB->get_records(demo_server::TABLE_MSG, $params, 'timecreated DESC, id DESC', '*', $offset, $limit);
        return ['messages' => array_values(array_map([$this, 'summary'], $rows)), 'total' => $total];
    }

    /**
     * Search subject, sender and body in a folder.
     *
     * @param  string $folder
     * @param  string $query
     * @param  int    $limit
     * @param  int    $offset
     * @return array
     */
    public function search_messages(string $folder, string $query, int $limit = 50, int $offset = 0): array {
        global $DB;
        $this->connect($folder);
        $like = '%' . $DB->sql_like_escape(trim($query)) . '%';
        $select = 'mailbox = :mailbox AND folder = :folder AND (' .
            $DB->sql_like('subject', ':q1', false) . ' OR ' .
            $DB->sql_like('sender', ':q2', false) . ' OR ' .
            $DB->sql_like('sendername', ':q3', false) . ' OR ' .
            $DB->sql_like('body', ':q4', false) . ')';
        $params = ['mailbox' => $this->mailbox, 'folder' => $this->current,
            'q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
        $total = $DB->count_records_select(demo_server::TABLE_MSG, $select, $params);
        $rows = $DB->get_records_select(
            demo_server::TABLE_MSG,
            $select,
            $params,
            'timecreated DESC, id DESC',
            '*',
            $offset,
            $limit
        );
        return ['messages' => array_values(array_map([$this, 'summary'], $rows)), 'total' => $total];
    }

    /**
     * Full message, marked as read.
     *
     * @param  int    $msgno
     * @param  string $folder
     * @return array
     */
    public function get_message(int $msgno, string $folder = 'INBOX'): array {
        global $DB;
        $this->connect($folder);
        $row = $this->load($msgno);
        if (!$row->seen) {
            $DB->set_field(demo_server::TABLE_MSG, 'seen', 1, ['id' => $row->id]);
        }

        $attachments = [];
        foreach ($this->attachments_of($row) as $i => $att) {
            $attachments[] = [
                'filename' => $att['filename'],
                'partnum'  => (string)($i + 2),
                'size'     => strlen(base64_decode($att['data'])),
                'type'     => strtoupper(substr($att['mime'], strpos($att['mime'] . '/', '/') + 1)) ?: 'OCTET-STREAM',
            ];
        }

        $body = html_cleaner::clean((string)$row->body);
        return [
            'msgno'       => (int)$row->id,
            'uid'         => (int)$row->id,
            'subject'     => $row->subject !== '' ? $row->subject : '(no subject)',
            'from_name'   => $row->sendername !== '' ? $row->sendername : $row->sender,
            'from_email'  => $row->sender,
            'to'          => $this->address_list($row->recipients),
            'cc'          => $this->address_list((string)$row->cc),
            'date'        => $this->display_date((int)$row->timecreated),
            'date_raw'    => date('r', (int)$row->timecreated),
            'body_html'   => $body,
            'body_plain'  => html_to_text($body, 0, false),
            'attachments' => $attachments,
        ];
    }

    /**
     * Unread messages in a folder.
     *
     * @param  string $folder
     * @return int
     */
    public function get_unread_count(string $folder = 'INBOX'): int {
        global $DB;
        $this->connect($folder);
        return $DB->count_records(demo_server::TABLE_MSG, ['mailbox' => $this->mailbox, 'folder' => $this->current, 'seen' => 0]);
    }

    /**
     * Mark a message read or unread.
     *
     * @param int  $msgno
     * @param bool $read
     */
    public function mark_read(int $msgno, bool $read = true): void {
        global $DB;
        $row = $this->load($msgno);
        $DB->set_field(demo_server::TABLE_MSG, 'seen', $read ? 1 : 0, ['id' => $row->id]);
    }

    /**
     * Delete a message.
     *
     * @param int    $msgno
     * @param string $folder
     */
    public function delete_message(int $msgno, string $folder = 'INBOX'): void {
        global $DB;
        $this->connect($folder);
        $row = $this->load($msgno);
        $DB->delete_records(demo_server::TABLE_MSG, ['id' => $row->id]);
    }

    /**
     * Star or unstar a message.
     *
     * @param int    $msgno
     * @param string $folder
     * @param bool   $flagged
     */
    public function toggle_flag(int $msgno, string $folder, bool $flagged): void {
        global $DB;
        $this->connect($folder);
        $row = $this->load($msgno);
        $DB->set_field(demo_server::TABLE_MSG, 'flagged', $flagged ? 1 : 0, ['id' => $row->id]);
    }

    /**
     * Download an attachment.
     *
     * @param  int    $msgno
     * @param  string $partnum
     * @param  string $folder
     * @return array
     */
    public function get_attachment(int $msgno, string $partnum, string $folder = 'INBOX'): array {
        $this->connect($folder);
        $row = $this->load($msgno);
        $list = $this->attachments_of($row);
        $index = (int)$partnum - 2;
        if (!isset($list[$index])) {
            throw new \moodle_exception('error_message_notfound', 'local_studentemail');
        }
        $att = $list[$index];
        return [
            'filename' => $att['filename'],
            'mime'     => $att['mime'],
            'size'     => strlen(base64_decode($att['data'])),
            'data'     => $att['data'],
        ];
    }

    /**
     * Move a message to another folder.
     *
     * @param int    $msgno
     * @param string $fromfolder
     * @param string $tofolder
     */
    public function move_message(int $msgno, string $fromfolder, string $tofolder): void {
        global $DB;
        $this->connect($fromfolder);
        $row = $this->load($msgno);
        $DB->set_field(demo_server::TABLE_MSG, 'folder', $this->folder_name($tofolder), ['id' => $row->id]);
    }

    /**
     * "Send" a message: file it in Sent and in the INBOX of every demo mailbox it is addressed to.
     *
     * @param string $fromemail
     * @param string $fromname
     * @param string $to
     * @param string $subject
     * @param string $bodyhtml
     * @param string $cc
     * @param array  $attachments Uploaded files: ['name', 'tmp', 'mime']
     */
    public function send_message(
        string $fromemail,
        string $fromname,
        string $to,
        string $subject,
        string $bodyhtml,
        string $cc = '',
        array $attachments = []
    ): void {
        $this->connect('INBOX');
        $files = [];
        foreach ($attachments as $file) {
            if (empty($file['tmp']) || !is_readable($file['tmp']) || filesize($file['tmp']) > demo_server::MAX_ATTACHMENT) {
                continue;
            }
            $files[] = [
                'filename' => (string)$file['name'],
                'mime'     => (string)($file['mime'] ?? 'application/octet-stream'),
                'data'     => base64_encode(file_get_contents($file['tmp'])),
            ];
        }
        $result = demo_server::deliver($this->mailbox, $fromname, $to, $cc, $subject, $bodyhtml, $files);
        $this->sentfiled = true;
        $this->demofolder = 'Sent';
        $this->demolog = 'Demo mode: delivered to ' . (count($result['delivered']) ?: 'no') . ' demo mailbox(es)';
        if ($result['outside']) {
            $this->demolog .= '; not sent outside the demo server: ' . implode(', ', $result['outside']);
        }
        $this->demolog .= "\n";
    }

    /**
     * SMTP log of the last send.
     *
     * @return string
     */
    public function get_smtp_debug_log(): string {
        return $this->demolog;
    }

    /**
     * Notes on the last Sent/Drafts filing.
     *
     * @return string
     */
    public function get_append_log(): string {
        return $this->demolog;
    }

    /**
     * Folder of the last Sent/Drafts filing.
     *
     * @return string
     */
    public function get_last_append_folder(): string {
        return $this->demofolder;
    }

    /**
     * Whether the last send can be filed in Sent.
     *
     * @return bool
     */
    public function has_sent_copy(): bool {
        return $this->sentfiled;
    }

    /**
     * The Sent copy is filed by send_message() in demo mode.
     *
     * @return bool
     */
    public function append_sent_copy(): bool {
        return $this->sentfiled;
    }

    /**
     * Save a draft, replacing earlier revisions with the same draft id.
     *
     * @param string $fromemail
     * @param string $fromname
     * @param string $to
     * @param string $subject
     * @param string $bodyhtml
     * @param string $cc
     * @param string $draftid
     * @return array
     */
    public function save_draft(
        string $fromemail,
        string $fromname,
        string $to,
        string $subject,
        string $bodyhtml,
        string $cc = '',
        string $draftid = ''
    ): array {
        $this->connect('Drafts');
        $replaced = $this->delete_drafts_by_id($draftid, 'Drafts');
        demo_server::file_message($this->mailbox, 'Drafts', [
            'sender'     => $this->mailbox,
            'sendername' => $fromname,
            'recipients' => $to,
            'cc'         => $cc,
            'subject'    => $subject,
            'body'       => $bodyhtml,
            'draftid'    => $draftid,
        ], true);
        $this->demofolder = 'Drafts';
        return ['folder' => 'Drafts', 'replaced' => $replaced];
    }

    /**
     * Delete every draft with this draft id.
     *
     * @param  string $draftid
     * @param  string $folder
     * @return int
     */
    public function delete_drafts_by_id(string $draftid, string $folder = ''): int {
        global $DB;
        if ($draftid === '') {
            return 0;
        }
        $this->connect('Drafts');
        $params = ['mailbox' => $this->mailbox, 'folder' => 'Drafts', 'draftid' => $draftid];
        $count = $DB->count_records(demo_server::TABLE_MSG, $params);
        $DB->delete_records(demo_server::TABLE_MSG, $params);
        return $count;
    }

    /**
     * Name of the Sent or Drafts folder.
     *
     * @param  string $type
     * @param  bool   $create
     * @return string
     */
    public function find_special_folder(string $type, bool $create = true): string {
        return $type === 'drafts' ? 'Drafts' : 'Sent';
    }

    /**
     * Load one of this mailbox's messages.
     *
     * @param  int $msgno
     * @return \stdClass
     */
    private function load(int $msgno): \stdClass {
        global $DB;
        $row = $DB->get_record(demo_server::TABLE_MSG, ['id' => $msgno, 'mailbox' => $this->mailbox]);
        if (!$row) {
            throw new \moodle_exception('error_message_notfound', 'local_studentemail');
        }
        return $row;
    }

    /**
     * Summary row for a message list.
     *
     * @param  \stdClass $row
     * @return array
     */
    private function summary(\stdClass $row): array {
        $from = $row->sendername !== '' ? $row->sendername . ' <' . $row->sender . '>' : $row->sender;
        if ($this->current === 'Sent' || $this->current === 'Drafts') {
            $from = $row->recipients;
        }
        return [
            'msgno'    => (int)$row->id,
            'uid'      => (int)$row->id,
            'subject'  => $row->subject !== '' ? $row->subject : '(no subject)',
            'from'     => $from,
            'date'     => $this->display_date((int)$row->timecreated),
            'date_raw' => date('r', (int)$row->timecreated),
            'seen'     => !empty($row->seen),
            'flagged'  => !empty($row->flagged),
            'answered' => false,
            'size'     => strlen($row->body) + strlen((string)$row->attachments),
        ];
    }

    /**
     * Attachments stored with a message.
     *
     * @param  \stdClass $row
     * @return array
     */
    private function attachments_of(\stdClass $row): array {
        if (empty($row->attachments)) {
            return [];
        }
        $list = json_decode($row->attachments, true);
        return is_array($list) ? array_values($list) : [];
    }

    /**
     * Normalise a comma-separated address list to "<a@b>, <c@d>".
     *
     * @param  string $list
     * @return string
     */
    private function address_list(string $list): string {
        $out = [];
        foreach (explode(',', $list) as $address) {
            $address = trim($address);
            if ($address !== '') {
                $out[] = strpos($address, '<') === false ? '<' . $address . '>' : $address;
            }
        }
        return implode(', ', $out);
    }

    /**
     * Map a folder name to one of the demo folders.
     *
     * @param  string $folder
     * @return string
     */
    private function folder_name(string $folder): string {
        $folder = trim(preg_replace('/^\{[^}]*\}/', '', $folder));
        $folder = preg_replace('/^INBOX\./i', '', $folder);
        foreach (demo_server::FOLDERS as $known) {
            if (strcasecmp($known, $folder) === 0) {
                return $known;
            }
        }
        return 'INBOX';
    }

    /**
     * Date for message lists, the same way imap_client shows it.
     *
     * @param  int $ts
     * @return string
     */
    private function display_date(int $ts): string {
        $now = time();
        if ($now - $ts < DAYSECS && date('d', $ts) === date('d', $now)) {
            return date('g:i A', $ts);
        }
        if ($now - $ts < 7 * DAYSECS) {
            return date('D g:i A', $ts);
        }
        return date('d M Y', $ts);
    }
}
