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

/**
 * Send a message with attachments from the student's own mailbox.
 *
 * Messages without attachments, and every other mailbox action, go through
 * the local_studentemail_mailbox_* external functions. Files need a
 * multipart upload, which external functions cannot take, so this endpoint
 * handles that one case.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../config.php');

use local_studentemail\local\mailbox_actions;

require_login();
require_sesskey();
require_capability('local/studentemail:viewown', context_system::instance());

// Close the session so a slow mail server does not block other requests.
\core\session\manager::write_close();

$params = [
    'to' => required_param('to', PARAM_TEXT),
    'cc' => optional_param('cc', '', PARAM_TEXT),
    'subject' => optional_param('subject', '', PARAM_TEXT),
    // The body is HTML from the rich-text editor: PARAM_CLEANHTML keeps the
    // formatting and strips scripts and unsafe markup.
    'body' => optional_param('body', '', PARAM_CLEANHTML),
    'draftid' => optional_param('draftid', '', PARAM_ALPHANUMEXT),
];

// Collect the uploaded files.
$attachments = [];
if (!empty($_FILES['attachments'])) {
    $files = $_FILES['attachments'];
    $count = is_array($files['name']) ? count($files['name']) : 1;
    for ($fi = 0; $fi < $count; $fi++) {
        $fname = is_array($files['name']) ? $files['name'][$fi] : $files['name'];
        $ftmp = is_array($files['tmp_name']) ? $files['tmp_name'][$fi] : $files['tmp_name'];
        $ferr = is_array($files['error']) ? $files['error'][$fi] : $files['error'];
        $fmime = is_array($files['type']) ? $files['type'][$fi] : $files['type'];
        if ($ferr === UPLOAD_ERR_OK && is_uploaded_file($ftmp)) {
            $attachments[] = [
                'name' => clean_param($fname, PARAM_FILE) ?: 'attachment',
                'tmp' => $ftmp,
                'mime' => clean_param($fmime, PARAM_TEXT) ?: 'application/octet-stream',
            ];
        }
    }
}

$creds = mailbox_actions::credentials();
if (isset($creds['success'])) {
    $result = $creds;
} else {
    try {
        $result = mailbox_actions::send($creds, $params, $attachments);
    } catch (\Throwable $e) {
        $result = ['success' => false, 'message' => $e->getMessage()];
    }
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
