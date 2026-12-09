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
 * lib.php for local_studentemail.
 *
 * Adds the "My Email" navigation item for students who have a provisioned
 * email account.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Extend the Moodle navigation tree.
 *
 * Adds "My Email" to the user's navigation so it appears in the
 * dashboard sidebar and hamburger menu. Only shown when:
 *   - The student has a provisioned email account with status = active
 *   - The webmail URL is configured
 *
 * @param \global_navigation $nav
 */
function local_studentemail_extend_navigation(\global_navigation $nav): void {
    global $USER, $DB, $PAGE;

    if (!isloggedin() || isguestuser()) {
        return;
    }

    // Only show to users who have an active provisioned email.
    $account = $DB->get_record('local_studentemail_accounts', ['userid' => $USER->id]);
    if (!$account || $account->status !== 'active') {
        return;
    }

    // Point to native mailbox if enabled, otherwise fall back to credential page.
    $mailboxenabled = get_config('local_studentemail', 'mailbox_enabled');
    if (!empty($mailboxenabled) || \local_studentemail\local\demo_server::is_enabled()) {
        $myemailurl = new moodle_url('/local/studentemail/mailbox.php');
    } else {
        $webmailurl = get_config('local_studentemail', 'webmail_url');
        if (empty($webmailurl)) {
            return;
        }
        $myemailurl = new moodle_url('/local/studentemail/webmail.php');
    }

    // Add "My Email" node to main navigation.
    $node = $nav->add(
        get_string('myemail', 'local_studentemail'),
        $myemailurl,
        navigation_node::TYPE_CUSTOM,
        null,
        'local_studentemail_myemail',
        new pix_icon('icon', get_string('myemail', 'local_studentemail'), 'local_studentemail')
    );

    if ($node) {
        $node->showinflatnavigation = true;
    }
}

/**
 * Extend the frontpage navigation.
 *
 * @param \navigation_node $nav
 */
function local_studentemail_extend_navigation_frontpage(\navigation_node $nav): void {
    // Intentionally empty — handled by extend_navigation above.
}

/**
 * Called when the demo mode setting is saved: fills in a demo mail domain
 * when the site has none, so accounts can be created straight away.
 */
function local_studentemail_demo_mode_updated(): void {
    \local_studentemail\local\demo_server::prepare_site();
}
