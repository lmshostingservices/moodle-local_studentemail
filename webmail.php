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
 * Student "My Email" portal page.
 *
 * When a student clicks "My Email" in the Moodle navigation they land here.
 *
 * What this page does:
 *   1. Shows the student their provisioned college email address.
 *   2. Shows their mailbox password (masked, with reveal + copy buttons).
 *   3. Provides a button to open Roundcube webmail in a new tab.
 *
 * WHY WE DO NOT AUTO-POST TO ROUNDCUBE (important architecture note):
 *   Roundcube 1.4+ enforces CSRF token validation on the login endpoint
 *   (/?_task=login). A hidden auto-POST form submitted without a valid
 *   _token value is rejected by Roundcube with a "Request time expired"
 *   error. This is correct security behaviour and cannot be bypassed without
 *   modifying Roundcube's server-side code.
 *
 *   Additionally, cPanel/Roundcube is NOT an OAuth2/OpenID/SAML identity
 *   provider. There is no standard federated login protocol available.
 *
 *   The reliable solution used here: show the student their credentials
 *   on the Moodle page (since the session is already authenticated by Moodle)
 *   and let them paste into Roundcube's own login form.
 *
 *   For IMAP-based Moodle login (so students log INTO Moodle using their
 *   college email credentials): install the separate auth_imap plugin and
 *   point it at the cPanel server. This is a separate concern.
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
$PAGE->set_url(new moodle_url('/local/studentemail/webmail.php'));
$PAGE->set_title(get_string('webmail_title', 'local_studentemail'));
$PAGE->set_heading(get_string('webmail_title', 'local_studentemail'));
$PAGE->set_pagelayout('standard');

if (\local_studentemail\local\demo_server::is_enabled()) {
    // Demo mode has no webmail server: the built-in mailbox shows the demo mail.
    redirect(new moodle_url('/local/studentemail/mailbox.php'));
}

$webmailurl = get_config('local_studentemail', 'webmail_url');
if (empty($webmailurl)) {
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('webmail_notconfigured', 'local_studentemail'), 'error');
    echo $OUTPUT->footer();
    exit;
}

$manager = new email_manager();
$account = $manager->get_account_for_user($USER->id);

$context = ['hasaccount' => false, 'alertclass' => 'none', 'alert' => get_string('webmail_noaccount', 'local_studentemail')];
if ($account && $account['status'] === 'suspended') {
    $context['alertclass'] = 'suspended';
    $context['alert'] = get_string('webmail_suspended', 'local_studentemail');
} else if ($account && $account['status'] === 'archived') {
    $context['alertclass'] = 'archived';
    $context['alert'] = get_string('webmail_archived', 'local_studentemail');
} else if ($account) {
    $context = [
        'hasaccount' => true,
        'email' => $account['email'],
        'password' => $account['password'],
        'webmailurl' => (new moodle_url(rtrim($webmailurl, '/') . '/'))->out(false),
    ];
    $PAGE->requires->js_call_amd('local_studentemail/webmail', 'init');
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_studentemail/webmail', $context);
echo $OUTPUT->footer();
