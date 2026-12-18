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
 * Student Email — native IMAP mailbox page (Phase 2).
 *
 * Full email client rendered inside a standard Moodle page.
 * Phase 2 adds: attachment downloads, reply-all, server-side IMAP search,
 * rich text compose with formatting toolbar, email signature, mark-unread,
 * move-to-folder, star/flag messages, proper pagination with page counter.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_studentemail\email_manager;

require_login();

$systemcontext = context_system::instance();
// Students need the "view own student email" capability, which the plugin
// grants to the authenticated user and student archetypes by default.
require_capability('local/studentemail:viewown', $systemcontext);

$PAGE->set_context($systemcontext);
$PAGE->set_url(new moodle_url('/local/studentemail/mailbox.php'));
$PAGE->set_title(get_string('mailbox_title', 'local_studentemail'));
$PAGE->set_heading(get_string('mailbox_title', 'local_studentemail'));
$PAGE->set_pagelayout('standard');

// Check the student has an active account.
$manager = new email_manager();
$creds = $manager->get_account_for_user($USER->id);
$hasaccount = !empty($creds) && $creds['status'] === 'active';
$isdemo = \local_studentemail\local\demo_server::is_enabled();

echo $OUTPUT->header();

if ($isdemo) {
    echo $OUTPUT->notification(get_string('demo_banner_student', 'local_studentemail'), 'info', false);
}

if (!$hasaccount) {
    echo $OUTPUT->render_from_template('local_studentemail/mailbox_noaccount', []);
    echo $OUTPUT->footer();
    die();
}

$studentname = fullname($USER);
$smtphost = trim((string)get_config('local_studentemail', 'smtp_host'));

$PAGE->requires->strings_for_js([
    'close',
    'compose_draft',
    'compose_forward',
    'compose_new',
    'compose_reply',
    'compose_replyall',
    'confirm',
    'delete',
    'delete_confirm',
    'discard',
    'download',
    'draft_discardconfirm',
    'draft_editing',
    'draft_restored',
    'draft_restoredlocal',
    'draft_savedto',
    'draft_savefailed',
    'draft_saving',
    'draft_unsaved',
    'draft_unsaveddetail',
    'edit',
    'error',
    'error_download',
    'error_loadmessages',
    'error_norecipient',
    'error_nosubject',
    'error_search',
    'error_send',
    'error_server',
    'folder_drafts',
    'folder_empty',
    'folder_empty_help',
    'folder_inbox',
    'folder_sent',
    'folder_spam',
    'folder_trash',
    'folders_none',
    'folders_noother',
    'insertlink_prompt',
    'label_cc',
    'label_date',
    'label_from',
    'label_to',
    'message_empty',
    'pageinfo',
    'quote_header',
    'savedraft',
    'savingdraft',
    'search_noresults',
    'search_noresults_help',
    'searchresults',
    'send',
    'sending',
    'sent',
    'sent_filed',
    'sent_filedto',
    'sent_notfiled',
    'signature_none',
    'star',
], 'local_studentemail');
$PAGE->requires->js_call_amd('local_studentemail/mailbox', 'init');

echo $OUTPUT->render_from_template('local_studentemail/mailbox', [
    'uploadurl' => (new moodle_url('/local/studentemail/mailbox_ajax.php'))->out(false),
    'sesskey' => sesskey(),
    'email' => $creds['email'],
    'name' => $studentname,
    'initial' => core_text::substr($studentname, 0, 1),
    'cansend' => $smtphost !== '' || $isdemo,
    // Plain text signature, stored in a user preference (max 2 KB).
    'signature' => (string)get_user_preferences('local_studentemail_signature', ''),
]);

echo $OUTPUT->footer();
