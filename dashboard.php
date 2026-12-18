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
 * Student Email Manager — admin dashboard.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_studentemail\email_manager;

require_login();
$systemcontext = context_system::instance();
require_capability('local/studentemail:manage', $systemcontext);

// Handle CSV download before any output.
$download = optional_param('download', '', PARAM_ALPHA);
if ($download === 'csv') {
    require_sesskey();
    $manager = new email_manager();
    $csv = $manager->generate_csv_report();
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="student_email_report_' . date('Y-m-d') . '.csv"');
    echo $csv;
    exit;
}

admin_externalpage_setup('local_studentemail_dashboard');
$PAGE->set_url(new moodle_url('/local/studentemail/dashboard.php'));
$PAGE->set_title(get_string('dashboard', 'local_studentemail'));
$PAGE->set_heading(get_string('dashboard', 'local_studentemail'));

$manager = new email_manager();
$api     = new \local_studentemail\cpanel_api();
$stats   = $manager->get_stats();

$downloadurl = (new moodle_url('/local/studentemail/dashboard.php', ['download' => 'csv', 'sesskey' => sesskey()]))->out(false);
$settingsurl = (new moodle_url('/admin/settings.php', ['section' => 'local_studentemail']))->out(false);

$statcards = [];
foreach (
    ['total' => 'all', 'active' => 'active', 'missing' => 'missing', 'suspended' => 'suspended',
        'archived' => 'archived', 'error' => 'error'] as $key => $filter
) {
    $statcards[] = [
        'key' => $key,
        'filter' => $filter,
        'value' => (int)$stats[$key],
        'label' => get_string('stat_' . $key, 'local_studentemail'),
        'tip' => get_string('stat_' . $key . '_tip', 'local_studentemail'),
    ];
}

$PAGE->requires->strings_for_js([
    'cancel',
    'col_status',
    'confirm',
    'dash_archive',
    'dash_archive_tip',
    'dash_archiving',
    'dash_choosemailbox',
    'dash_create',
    'dash_create_tip',
    'dash_createmissing',
    'dash_createmissing_confirm',
    'dash_creating',
    'dash_dq_accounta',
    'dash_dq_accountb',
    'dash_dq_duplicates',
    'dash_dq_duplicates_help',
    'dash_dq_email',
    'dash_dq_emails',
    'dash_dq_lastaccess',
    'dash_dq_mailbox',
    'dash_dq_mailboxcol',
    'dash_dq_mismatch',
    'dash_dq_mismatch_help',
    'dash_dq_moodlemails',
    'dash_dq_moodleuserid',
    'dash_dq_multi',
    'dash_dq_name',
    'dash_dq_none',
    'dash_dq_notlinked',
    'dash_dq_orphans',
    'dash_dq_orphans_help',
    'dash_dq_pluginopens',
    'dash_dq_recordid',
    'dash_dq_records',
    'dash_dq_running',
    'dash_dq_splits',
    'dash_dq_splits_help',
    'dash_dq_userid',
    'dash_dq_username',
    'dash_dq_usernamecol',
    'dash_enteremail',
    'dash_fixpasswords',
    'dash_fixpasswords_confirm',
    'dash_imap_detail',
    'dash_import',
    'dash_import_confirm',
    'dash_importing',
    'dash_link',
    'dash_link_confirm',
    'dash_link_tip',
    'dash_link_typed',
    'dash_linkednow',
    'dash_loadingaccounts',
    'dash_matchesprofile',
    'dash_moodleemail',
    'dash_moodlemails',
    'dash_noaccounts',
    'dash_nostudents',
    'dash_pageinfo',
    'dash_pickaccount',
    'dash_recommendation',
    'dash_relink',
    'dash_relink_tip',
    'dash_resend',
    'dash_resend_confirm',
    'dash_resend_tip',
    'dash_resetall',
    'dash_resetall_confirm',
    'dash_resetpw',
    'dash_resetpw_confirm',
    'dash_resetpw_done',
    'dash_resetpw_tip',
    'dash_restore',
    'dash_restore_tip',
    'dash_restoring',
    'dash_retry',
    'dash_retry_tip',
    'dash_splitmail_tip',
    'dash_suspend',
    'dash_suspend_tip',
    'dash_suspending',
    'dash_suspendleavers',
    'dash_suspendleavers_confirm',
    'dash_testing',
    'dash_testingmailbox',
    'dash_testmailbox',
    'dash_testmailbox_tip',
    'dash_typeemail',
    'dash_unlink',
    'dash_unlink_confirm',
    'dash_unlink_tip',
    'dash_webmail',
    'dash_webmail_tip',
    'dash_working',
    'error_server',
    'loading_messages_short',
    'search_noresults',
    'status_active',
    'status_archived',
    'status_error',
    'status_none',
    'status_pending',
    'status_suspended',
], 'local_studentemail');
$PAGE->requires->js_call_amd('local_studentemail/dashboard', 'init');

echo $OUTPUT->header();

// Activation notice: only on this plugin's pages, and it never spends credits.
\local_studentemail\unlock_verifier::check_and_notify();

if (\local_studentemail\local\demo_server::is_enabled()) {
    echo $OUTPUT->notification(get_string('demo_banner_admin', 'local_studentemail', (object)[
        'domain' => \local_studentemail\local\demo_server::domain(),
        'settings' => $settingsurl,
    ]), 'info', false);
}

echo $OUTPUT->render_from_template('local_studentemail/dashboard', [
    'configured' => $api->is_configured(),
    // Many unlinked students and no active accounts: suggest importing first.
    'showimportnotice' => $stats['missing'] > 0 && $stats['active'] === 0,
    'settingsurl' => $settingsurl,
    'downloadurl' => $downloadurl,
    'webmailurl' => (string)get_config('local_studentemail', 'webmail_url'),
    'stats' => $statcards,
]);

echo $OUTPUT->footer();
