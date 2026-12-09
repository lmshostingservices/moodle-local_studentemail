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
require_once($CFG->dirroot . '/local/studentemail/classes/cpanel_api.php');
require_once($CFG->dirroot . '/local/studentemail/classes/email_manager.php');
require_once($CFG->dirroot . '/local/studentemail/classes/unlock_verifier.php');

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

$PAGE->set_context($systemcontext);
$PAGE->set_url(new moodle_url('/local/studentemail/dashboard.php'));
$PAGE->set_title(get_string('dashboard', 'local_studentemail'));
$PAGE->set_heading(get_string('dashboard', 'local_studentemail'));
$PAGE->set_pagelayout('admin');

admin_externalpage_setup('local_studentemail_dashboard');

$manager = new email_manager();
$api     = new \local_studentemail\cpanel_api();
$stats   = $manager->get_stats();

$ajaxurl      = (new moodle_url('/local/studentemail/ajax.php'))->out(false);
$downloadurl  = (new moodle_url('/local/studentemail/dashboard.php', ['download' => 'csv', 'sesskey' => sesskey()]))->out(false);
$settingsurl  = (new moodle_url('/admin/settings.php', ['section' => 'local_studentemail']))->out(false);
$sesskey       = sesskey();

// Detect "migration" scenario: many unlinked students, no active accounts.
// Show a prominent import notice in this case.
$showimportnotice = ($stats['missing'] > 0 && $stats['active'] === 0);

echo $OUTPUT->header();

// Credit-unlock banner — shown above the dashboard UI when plugin is locked.
\local_studentemail\unlock_verifier::check_and_notify();
echo '<style>' . "\n";
echo '.sem-dashboard { max-width: 1200px; margin: 0 auto; padding: 0 1rem 2rem; }' . "\n";
echo '/* Header */' . "\n";
echo '.sem-header' .
    ' { display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: ' .
        '1rem; margin-bottom: 1.5rem; }' . "\n";
echo '.sem-header h2 { margin: 0; font-size: 1.4rem; font-weight: 700; }' . "\n";
echo '.sem-header-actions { display: flex; gap: .5rem; flex-wrap: wrap; }' . "\n";
echo '/* Stats */' . "\n";
echo '.sem-stats' .
    ' { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }' . "\n";
echo '.sem-stat' .
    ' { position: relative; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: ' .
        '1.2rem 1rem; text-align: center; cursor: pointer; transition: box-shadow .15s; }' . "\n";
echo '.sem-stat:hover { box-shadow: 0 2px 8px rgba(0,0,0,.1); }' . "\n";
echo '.sem-stat.active-filter { border-color: #0066cc; box-shadow: 0 0 0 2px #cce0ff; }' . "\n";
echo '.sem-stat-value { font-size: 2rem; font-weight: 800; margin-bottom: .2rem; }' . "\n";
echo '.sem-stat-label { font-size: .78rem; color: #64748b; text-transform: uppercase; letter-spacing: .05em; }' . "\n";
echo '.stat-total     .sem-stat-value { color: #1e293b; }' . "\n";
echo '.stat-active    .sem-stat-value { color: #16a34a; }' . "\n";
echo '.stat-missing   .sem-stat-value { color: #d97706; }' . "\n";
echo '.stat-suspended .sem-stat-value { color: #7c3aed; }' . "\n";
echo '.stat-archived  .sem-stat-value { color: #64748b; }' . "\n";
echo '.stat-error     .sem-stat-value { color: #dc2626; }' . "\n";
echo '/* Card tooltips */' . "\n";
echo '.sem-stat[data-tip]:after' .
    ' { content: attr(data-tip); position: absolute; bottom: calc(100% + 8px); left: 50%; transform: ' .
        'translateX(-50%); background: #1e293b; color: #fff; font-size: .75rem; font-weight: 400; ' .
        'line-height: 1.45; white-space: normal; width: 200px; padding: .5rem .65rem; border-radius: 6px; ' .
        'box-shadow: 0 4px 12px rgba(0,0,0,.18); opacity: 0; pointer-events: none; transition: opacity .15s; ' .
        'z-index: 9999; text-transform: none; letter-spacing: 0; text-align: left; }' . "\n";
echo '.sem-stat[data-tip]:before' .
    ' { content: \'\'; position: absolute; bottom: calc(100% + 3px); left: 50%; transform: ' .
        'translateX(-50%); border: 5px solid transparent; border-top-color: #1e293b; opacity: 0; ' .
        'pointer-events: none; transition: opacity .15s; z-index: 9999; }' . "\n";
echo '.sem-stat[data-tip]:hover:after, .sem-stat[data-tip]:hover:before { opacity: 1; }' . "\n";
echo '/* Notices */' . "\n";
echo '.sem-notice' .
    ' { border-radius: 8px; padding: 1.1rem 1.2rem; margin-bottom: 1.2rem; font-size: .875rem; line-height: 1.5; }' . "\n";
echo '.sem-notice-import { background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; }' . "\n";
echo '.sem-notice-import strong { display: block; margin-bottom: .3rem; font-size: .95rem; }' . "\n";
echo '.sem-notice-import .sem-notice-steps { margin: .6rem 0 0; padding-left: 1.2rem; }' . "\n";
echo '.sem-notice-import .sem-notice-steps li { margin-bottom: .25rem; }' . "\n";
echo '.sem-nocfg' .
    ' { background: #fef3c7; border: 1px solid #fde68a; border-radius: 8px; padding: 1.2rem; ' .
        'margin-bottom: 1.5rem; font-size: .875rem; }' . "\n";
echo '.sem-nocfg a { color: #92400e; font-weight: 600; }' . "\n";
echo '/* Toolbar */' . "\n";
echo '.sem-toolbar { display: flex; align-items: center; gap: .75rem; flex-wrap: wrap; margin-bottom: 1rem; }' . "\n";
echo '.sem-search' .
    ' { flex: 1; min-width: 200px; padding: .5rem .75rem; border: 1px solid #d1d5db; border-radius: 6px; ' .
        'font-size: .9rem; }' . "\n";
echo '.sem-filter-select' .
    ' { padding: .5rem .75rem; border: 1px solid #d1d5db; border-radius: 6px; font-size: .9rem; ' .
        'background: #fff; cursor: pointer; min-width: 150px; }' . "\n";
echo '.sem-filter-select:focus { outline: none; border-color: #0066cc; box-shadow: 0 0 0 2px #cce0ff; }' . "\n";
echo '.sem-bulk-actions { display: flex; gap: .5rem; flex-wrap: wrap; }' . "\n";
echo '/* Table */' . "\n";
echo '.sem-table-wrap { overflow-x: auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; }' . "\n";
echo '.sem-table { width: 100%; border-collapse: collapse; font-size: .875rem; }' . "\n";
echo '.sem-table th' .
    ' { background: #f8fafc; padding: .75rem 1rem; text-align: left; font-weight: 600; color: #475569; ' .
        'border-bottom: 1px solid #e2e8f0; white-space: nowrap; }' . "\n";
echo '.sem-table th small { display: block; font-weight: 400; font-size: .72rem; color: #94a3b8; margin-top: .1rem; }' . "\n";
echo '.sem-table td { padding: .65rem 1rem; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }' . "\n";
echo '.sem-table tr:last-child td { border-bottom: none; }' . "\n";
echo '.sem-table tr:hover td { background: #f8fafc; }' . "\n";
echo '/* Badges */' . "\n";
echo '.sem-badge' .
    ' { display: inline-block; padding: .2rem .55rem; border-radius: 9999px; font-size: .72rem; ' .
        'font-weight: 600; text-transform: uppercase; letter-spacing: .04em; }' . "\n";
echo '.badge-active    { background: #dcfce7; color: #15803d; }' . "\n";
echo '.badge-suspended { background: #ede9fe; color: #7c3aed; }' . "\n";
echo '.badge-archived  { background: #f1f5f9; color: #64748b; }' . "\n";
echo '.badge-error     { background: #fee2e2; color: #b91c1c; }' . "\n";
echo '.badge-none      { background: #fef3c7; color: #92400e; }' . "\n";
echo '/* Action buttons */' . "\n";
echo '.sem-actions { display: flex; gap: .35rem; flex-wrap: wrap; align-items: center; }' . "\n";
echo '.sem-btn { padding: .3rem .65rem; border: none; border-radius: 5px; cursor: pointer; font-size: ' .
    '.78rem; font-weight: 500; transition: opacity .15s; white-space: nowrap; }' . "\n";
echo '.sem-btn:hover { opacity: .82; color: inherit; }' . "\n";
echo '.sem-btn:disabled { opacity: .4; cursor: not-allowed; }' . "\n";
echo '.btn-create   { background: #0066cc; color: #fff; }' . "\n";
echo '.btn-create:hover   { color: #fff; }' . "\n";
echo '.btn-link     { background: #0891b2; color: #fff; }' . "\n";
echo '.btn-link:hover     { color: #fff; }' . "\n";
echo '.btn-suspend  { background: #7c3aed; color: #fff; }' . "\n";
echo '.btn-suspend:hover  { color: #fff; }' . "\n";
echo '.btn-restore  { background: #16a34a; color: #fff; }' . "\n";
echo '.btn-restore:hover  { color: #fff; }' . "\n";
echo '.btn-archive  { background: #64748b; color: #fff; }' . "\n";
echo '.btn-archive:hover  { color: #fff; }' . "\n";
echo '.btn-reset    { background: #d97706; color: #fff; }' . "\n";
echo '.btn-reset:hover    { color: #fff; }' . "\n";
echo '.btn-webmail  { background: #0f172a; color: #fff; }' . "\n";
echo '.btn-webmail:hover  { color: #fff; }' . "\n";
echo '.btn-bulk    ' .
    ' { background: #1e293b; color: #fff; padding: .45rem .9rem; font-size: .82rem; border-radius: 6px; ' .
        'border: none; cursor: pointer; }' . "\n";
echo '.btn-bulk:hover { opacity: .85; color: #fff; text-decoration: none; }' . "\n";
echo '.btn-bulk-import' .
    ' { background: #1d4ed8; color: #fff; padding: .45rem .9rem; font-size: .82rem; border-radius: 6px; ' .
        'border: none; cursor: pointer; font-weight: 600; }' . "\n";
echo '.btn-bulk-import:hover { opacity: .88; color: #fff; text-decoration: none; }' . "\n";
echo '.btn-bulk-outline' .
    ' { background: #fff; color: #1e293b; border: 1px solid #cbd5e1; padding: .45rem .9rem; font-size: ' .
        '.82rem; border-radius: 6px; cursor: pointer; }' . "\n";
echo '.btn-bulk-outline:hover { background: #f8fafc; color: #1e293b; border-color: #94a3b8; text-decoration: none; }' . "\n";
echo '/* Inline link form */' . "\n";
echo '.sem-link-form { display: none; align-items: center; gap: .35rem; margin-top: .4rem; flex-wrap: wrap; }' . "\n";
echo '.sem-link-form select' .
    ' { padding: .28rem .5rem; border: 1px solid #d1d5db; border-radius: 4px; font-size: .78rem; ' .
        'min-width: 220px; max-width: 300px; background: #fff; cursor: pointer; }' . "\n";
echo '.sem-link-form input' .
    ' { padding: .28rem .5rem; border: 1px solid #d1d5db; border-radius: 4px; font-size: .78rem; width: 200px; }' . "\n";
echo '.sem-link-form.open { display: flex; }' . "\n";
echo '.sem-link-loading { font-size: .78rem; color: #64748b; font-style: italic; }' . "\n";
echo '/* Pagination */' . "\n";
echo '.sem-pagination' .
    ' { display: flex; align-items: center; gap: .5rem; padding: .75rem 1rem; justify-content: flex-end; ' .
        'border-top: 1px solid #e2e8f0; }' . "\n";
echo '.sem-page-info { font-size: .82rem; color: #64748b; flex: 1; }' . "\n";
echo '.sem-empty { text-align: center; padding: 3rem 1rem; color: #94a3b8; }' . "\n";
echo '.sem-loading { text-align: center; padding: 2rem; color: #94a3b8; }' . "\n";
echo '/* Alerts */' . "\n";
echo '.sem-alert { padding: .75rem 1rem; border-radius: 6px; margin-bottom: 1rem; font-size: .875rem; }' . "\n";
echo '.sem-alert-success { background: #f0fdf4; border: 1px solid #bbf7d0; color: #15803d; }' . "\n";
echo '.sem-alert-error   { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; }' . "\n";
echo '/* Note pill */' . "\n";
echo '.sem-ext-note' .
    ' { font-size: .7rem; color: #94a3b8; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: ' .
        '4px; padding: .1rem .4rem; display: inline-block; margin-top: .25rem; }' . "\n";
echo '/* Instructions panel */' . "\n";
echo '/* ── How to use panel ' .
    '───────────────────────────────────────── ' .
    '*/' . "\n";
echo '.sem-instructions' .
    ' { border: 1px solid #e2e8f0; border-radius: 10px; margin-bottom: 1.5rem; background: #fff; overflow: hidden; }' . "\n";
echo '.sem-instructions-header' .
    ' { display: flex; align-items: center; gap: .6rem; padding: .85rem 1.1rem; cursor: pointer; ' .
        'user-select: none; transition: background .15s; }' . "\n";
echo '.sem-instructions-header:hover { background: #f8fafc; }' . "\n";
echo '.sem-instructions-icon { font-size: 1rem; color: #3b82f6; flex-shrink: 0; }' . "\n";
echo '.sem-instructions-title { font-size: .875rem; font-weight: 600; color: #0f172a; flex: 1; letter-spacing: -.01em; }' . "\n";
echo '.sem-instructions-chevron { width: 16px; height: 16px; flex-shrink: 0; color: #94a3b8; transition: transform .2s; }' . "\n";
echo '.sem-instructions-chevron:before' .
    ' { content: \'\\276F\'; font-size: .7rem; display: block; transform: rotate(90deg); transition: transform .2s; }' . "\n";
echo '.sem-instructions.sem-instructions-open .sem-instructions-chevron:before { transform: rotate(-90deg); }' . "\n";
echo '.sem-instructions-body { display: none; border-top: 1px solid #f1f5f9; background: #fff; }' . "\n";
echo '.sem-instructions.sem-instructions-open .sem-instructions-body { display: block; }' . "\n";
echo '/* Two-column layout for the six steps */' . "\n";
echo '.sem-instr-cols { display: grid; grid-template-columns: 1fr 1fr; gap: 0; }' . "\n";
echo '.sem-instr-col { padding: 1.25rem 1.4rem; }' . "\n";
echo '.sem-instr-col:first-child { border-right: 1px solid #f1f5f9; }' . "\n";
echo '/* Individual step */' . "\n";
echo '.sem-instr-step { display: flex; gap: .9rem; padding: .9rem 0; }' . "\n";
echo '.sem-instr-step + .sem-instr-step { border-top: 1px solid #f1f5f9; }' . "\n";
echo '.sem-instr-step-badge' .
    ' { width: 24px; height: 24px; border-radius: 50%; background: #1d4ed8; color: #fff; font-size: ' .
        '.72rem; font-weight: 700; display: flex; align-items: center; justify-content: center; flex-shrink: ' .
        '0; margin-top: .15rem; }' . "\n";
echo '.sem-instr-step-body { flex: 1; min-width: 0; }' . "\n";
echo '.sem-instr-step-title { font-size: .82rem; font-weight: 700; color: #0f172a; margin: 0 0 .3rem; line-height: 1.35; }' . "\n";
echo '.sem-instr-step-text { font-size: .8rem; color: #475569; line-height: 1.6; margin: 0; }' . "\n";
echo '/* Action list */' . "\n";
echo '.sem-instr-actions { margin: .5rem 0 0; padding: 0; list-style: none; }' . "\n";
echo '.sem-instr-actions li' .
    ' { display: flex; gap: .5rem; font-size: .79rem; color: #475569; line-height: 1.5; padding: .18rem 0; }' . "\n";
echo '.sem-instr-actions li:before' .
    ' { content: \'\'; width: 5px; height: 5px; border-radius: 50%; background: #cbd5e1; flex-shrink: 0; ' .
        'margin-top: .48rem; }' . "\n";
echo '.sem-instr-actions li strong { color: #1e293b; font-weight: 600; white-space: nowrap; }' . "\n";
echo '/* Warning callout */' . "\n";
echo '.sem-instr-warn' .
    ' { display: flex; gap: .5rem; align-items: flex-start; margin-top: .65rem; background: #fff7ed; ' .
        'border: 1px solid #fed7aa; border-radius: 6px; padding: .55rem .7rem; font-size: .78rem; color: ' .
        '#92400e; line-height: 1.5; }' . "\n";
echo '.sem-instr-warn-icon { flex-shrink: 0; margin-top: .05rem; }' . "\n";
echo '@media (max-width: 760px)' .
    ' { .sem-instr-cols { grid-template-columns: 1fr; } .sem-instr-col:first-child { border-right: none; ' .
        'border-bottom: 1px solid #f1f5f9; } }' . "\n";
echo '/* Data Quality modal */' . "\n";
echo '.sem-modal-overlay' .
    ' { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.45); z-index: 10000; ' .
        'align-items: flex-start; justify-content: center; padding: 2rem 1rem; overflow-y: auto; }' . "\n";
echo '.sem-modal-overlay.open { display: flex; }' . "\n";
echo '.sem-modal' .
    ' { background: #fff; border-radius: 10px; width: 100%; max-width: 860px; box-shadow: 0 8px 32px ' .
        'rgba(0,0,0,.22); overflow: hidden; }' . "\n";
echo '.sem-modal-head' .
    ' { display: flex; align-items: center; justify-content: space-between; padding: 1rem 1.25rem; ' .
        'border-bottom: 1px solid #e2e8f0; background: #f8fafc; }' . "\n";
echo '.sem-modal-head h3 { margin: 0; font-size: 1rem; font-weight: 700; color: #1e293b; }' . "\n";
echo '.sem-modal-close' .
    ' { background: none; border: none; font-size: 1.4rem; line-height: 1; cursor: pointer; color: ' .
        '#64748b; padding: 0 .25rem; }' . "\n";
echo '.sem-modal-close:hover { color: #1e293b; }' . "\n";
echo '.sem-modal-body { padding: 1.25rem; }' . "\n";
echo '.sem-dq-section { margin-bottom: 1.5rem; }' . "\n";
echo '.sem-dq-section:last-child { margin-bottom: 0; }' . "\n";
echo '.sem-dq-title' .
    ' { font-size: .85rem; font-weight: 700; color: #1e293b; margin: 0 0 .5rem; display: flex; ' .
        'align-items: center; gap: .4rem; }' . "\n";
echo '.sem-dq-badge' .
    ' { display: inline-flex; align-items: center; justify-content: center; background: #dc2626; color: ' .
        '#fff; font-size: .68rem; font-weight: 800; border-radius: 9999px; min-width: 1.25rem; height: ' .
        '1.25rem; padding: 0 .35rem; }' . "\n";
echo '.sem-dq-badge.ok { background: #16a34a; }' . "\n";
echo '.sem-dq-none' .
    ' { font-size: .82rem; color: #16a34a; background: #f0fdf4; border: 1px solid #bbf7d0; ' .
        'border-radius: 6px; padding: .45rem .7rem; }' . "\n";
echo '.sem-dq-table { width: 100%; border-collapse: collapse; font-size: .8rem; }' . "\n";
echo '.sem-dq-table th' .
    ' { background: #f8fafc; padding: .5rem .75rem; text-align: left; font-weight: 600; color: #475569; ' .
        'border-bottom: 1px solid #e2e8f0; }' . "\n";
echo '.sem-dq-table td { padding: .5rem .75rem; border-bottom: 1px solid #f1f5f9; vertical-align: top; }' . "\n";
echo '.sem-dq-table tr:last-child td { border-bottom: none; }' . "\n";
echo '.sem-dq-table tr:hover td { background: #f8fafc; }' . "\n";
echo '.sem-dq-account { background: #f1f5f9; border-radius: 6px; padding: .3rem .5rem; margin-bottom: .25rem; }' . "\n";
echo '.sem-dq-account:last-child { margin-bottom: 0; }' . "\n";
echo '.sem-dq-account .lbl { font-weight: 600; color: #475569; font-size: .75rem; }' . "\n";
echo '.sem-dq-account .val { color: #1e293b; }' . "\n";
echo '.sem-dq-account .dim { color: #94a3b8; font-size: .75rem; }' . "\n";
echo '.sem-dq-warn { color: #d97706; font-weight: 600; }' . "\n";
echo '.sem-dq-loading { text-align: center; color: #64748b; padding: 2rem; font-size: .9rem; }' . "\n";
echo '.sem-dq-divider { border: none; border-top: 2px solid #e2e8f0; margin: 1.25rem 0; }' . "\n";
echo '</style>' . "\n";
echo '<div class="sem-dashboard">' . "\n";

if (\local_studentemail\local\demo_server::is_enabled()) {
    echo $OUTPUT->notification(get_string('demo_banner_admin', 'local_studentemail', (object)[
        'domain'   => \local_studentemail\local\demo_server::domain(),
        'settings' => $settingsurl,
    ]), 'info', false);
}

if (!$api->is_configured()) {
    echo '  <div class="sem-nocfg">' . "\n";
    echo '    cPanel connection not yet configured. <a href="';

    echo $settingsurl;
    echo '">Open Settings</a> to enter your cPanel hostname, username, API token, and email domain before using' .
        ' any features below.' . "\n";
    echo '  </div>' . "\n";
}

if ($showimportnotice) {
    echo '  <div class="sem-notice sem-notice-import">' . "\n";
    echo '    <strong>Existing cPanel accounts detected — link them before creating new ones</strong>' . "\n";
    echo '    Your students are showing as "Not Linked" because this plugin was installed after their' . "\n";
    echo '    cPanel email accounts were already created. The plugin has no record of those accounts yet.' . "\n";
    echo '    <ol class="sem-notice-steps">' . "\n";
    echo '      <li><strong>Click "Import Existing Accounts"</strong> — the plugin will fetch all cPanel' .
        ' accounts for your domain and automatically match them to Moodle users by username. Most' .
        ' accounts will link in seconds.</li>' . "\n";
    echo '      <li><strong>Review the results</strong> — any students who couldn\'t be matched automatically' .
        ' will still show "Not Linked". Use the per-row <em>Link</em> button to enter their email' .
        ' address manually.</li>' . "\n";
    echo '      <li><strong>From now on</strong>, new student enrolments will be provisioned automatically (if' .
        ' auto-provisioning is enabled in Settings).</li>' . "\n";
    echo '    </ol>' . "\n";
    echo '    <p style="margin:.6rem 0 0;"><strong>Do not click "Create Missing"</strong> — that would try to' .
        ' create duplicate accounts in cPanel for students who already have one.</p>' . "\n";
    echo '  </div>' . "\n";
}
echo '  <div class="sem-header">' . "\n";
echo '    <div>' . "\n";
echo '      <h2>';

echo get_string('dashboard', 'local_studentemail');
echo '</h2>' . "\n";
echo '      <p style="margin:.25rem 0 0;color:#64748b;font-size:.85rem;">';

echo get_string('dashboard_subtitle', 'local_studentemail');
echo '</p>' . "\n";
echo '    </div>' . "\n";
echo '    <div class="sem-header-actions">' . "\n";
echo '      <button class="btn-bulk-outline" onclick="runDiagnose()" title="Diagnose why Import Existing is not' .
    ' matching — shows raw cPanel API response and candidate matching for the first 5 unlinked' .
    ' students." style="border-color:#d97706;color:#d97706;">Diagnose Import</button>' . "\n";
echo '      <button class="btn-bulk-outline" onclick="openDataQuality()" title="Run data quality checks:' .
    ' duplicate Moodle accounts, multiple email records per student, orphaned records, suspended' .
    ' mismatches, students split across two mailboxes.">Data Quality Report</button>' . "\n";
echo '      <a href="';

echo $settingsurl;
echo '" class="btn-bulk-outline" style="text-decoration:none;display:inline-block;">Settings</a>' . "\n";
echo '      <a href="';

echo $downloadurl;
echo '"' . "\n";
echo '         class="btn-bulk" style="text-decoration:none;display:inline-block;">' . "\n";

echo get_string('action_download_report', 'local_studentemail');
echo '      </a>' . "\n";
echo '    </div>' . "\n";
echo '  </div>' . "\n";
echo '  <!-- Data Quality Modal -->' . "\n";
echo '  <div class="sem-modal-overlay" id="sem-dq-overlay" onclick="if(event.target===this)closeDataQuality()">' . "\n";
echo '    <div class="sem-modal">' . "\n";
echo '      <div class="sem-modal-head">' . "\n";
echo '        <h3>Data Quality Report</h3>' . "\n";
echo '        <button class="sem-modal-close" onclick="closeDataQuality()" title="Close">&times;</button>' . "\n";
echo '      </div>' . "\n";
echo '      <div class="sem-modal-body" id="sem-dq-body">' . "\n";
echo '        <div class="sem-dq-loading">Running checks…</div>' . "\n";
echo '      </div>' . "\n";
echo '    </div>' . "\n";
echo '  </div>' . "\n";
echo '  <!-- Stats cards -->' . "\n";
echo '  <div class="sem-stats" id="sem-stats">' . "\n";
echo '    <div class="sem-stat stat-total"     data-filter="all"       onclick="setFilter(\'all\')"      ' .
    ' data-tip="All active Moodle users. Click to clear any filter and show everyone.">' . "\n";
echo '      <div class="sem-stat-value" id="stat-total">';

echo $stats['total'];
echo '</div>' . "\n";
echo '      <div class="sem-stat-label">Total Students</div>' . "\n";
echo '    </div>' . "\n";
echo '    <div class="sem-stat stat-active"    data-filter="active"    onclick="setFilter(\'active\')"   ' .
    ' data-tip="Students with a working linked mailbox. They can log in to cPanel email right now.">' . "\n";
echo '      <div class="sem-stat-value" id="stat-active">';

echo $stats['active'];
echo '</div>' . "\n";
echo '      <div class="sem-stat-label">Linked &amp; Active</div>' . "\n";
echo '    </div>' . "\n";
echo '    <div class="sem-stat stat-missing"   data-filter="missing"   onclick="setFilter(\'missing\')"  ' .
    ' data-tip="No mailbox linked yet. They may already have a cPanel account — run Import Existing' .
    ' first. Otherwise use Create New.">' . "\n";
echo '      <div class="sem-stat-value" id="stat-missing">';

echo $stats['missing'];
echo '</div>' . "\n";
echo '      <div class="sem-stat-label">Not Linked</div>' . "\n";
echo '    </div>' . "\n";
echo '    <div class="sem-stat stat-suspended" data-filter="suspended" onclick="setFilter(\'suspended\')"' .
    ' data-tip="cPanel login disabled — mailbox and emails are kept. Use Restore in the Actions' .
    ' column to reinstate access.">' . "\n";
echo '      <div class="sem-stat-value" id="stat-suspended">';

echo $stats['suspended'];
echo '</div>' . "\n";
echo '      <div class="sem-stat-label">Suspended</div>' . "\n";
echo '    </div>' . "\n";
echo '    <div class="sem-stat stat-archived"  data-filter="archived"  onclick="setFilter(\'archived\')" ' .
    ' data-tip="The Moodle account was deleted but the cPanel mailbox is kept for records. No action' .
    ' usually needed.">' . "\n";
echo '      <div class="sem-stat-value" id="stat-archived">';

echo $stats['archived'];
echo '</div>' . "\n";
echo '      <div class="sem-stat-label">Archived</div>' . "\n";
echo '    </div>' . "\n";
echo '    <div class="sem-stat stat-error"     data-filter="error"     onclick="setFilter(\'error\')"    ' .
    ' data-tip="Last cPanel API call failed for these students. Click to filter, then retry the' .
    ' action — usually a temporary cPanel outage or a credentials issue.">' . "\n";
echo '      <div class="sem-stat-value" id="stat-error">';

echo $stats['error'];
echo '</div>' . "\n";
echo '      <div class="sem-stat-label">Errors</div>' . "\n";
echo '    </div>' . "\n";
echo '  </div>' . "\n";
echo '  <!-- Alert area -->' . "\n";
echo '  <div id="sem-alert" style="display:none;"></div>' . "\n";
echo '  <!-- How to use instructions -->' . "\n";
echo '  <div class="sem-instructions">' . "\n";
echo '    <div class="sem-instructions-header" onclick="this.parentElement.classList.toggle(\'sem-instructions-open\')">' . "\n";
echo '      <span class="sem-instructions-icon">&#9432;</span>' . "\n";
echo '      <span class="sem-instructions-title">How to use this page</span>' . "\n";
echo '      <span class="sem-instructions-chevron"></span>' . "\n";
echo '    </div>' . "\n";
echo '    <div class="sem-instructions-body">' . "\n";
echo '      <div class="sem-instr-cols">' . "\n";
echo '        <div class="sem-instr-col">' . "\n";
echo '          <div class="sem-instr-step">' . "\n";
echo '            <div class="sem-instr-step-badge">1</div>' . "\n";
echo '            <div class="sem-instr-step-body">' . "\n";
echo '              <p class="sem-instr-step-title">Connect to cPanel &mdash; do this once before anything else</p>' . "\n";
echo '              <p class="sem-instr-step-text">Click <strong>Settings</strong> (top-right cog) and enter' .
    ' your cPanel hostname, username, API token, and email domain. Every action on this page &mdash;' .
    ' creating accounts, linking mailboxes, resetting passwords &mdash; talks directly to your' .
    ' cPanel server. Nothing will work until these credentials are saved and the <em>Test' .
    ' cPanel</em> button confirms a live connection.</p>' . "\n";
echo '            </div>' . "\n";
echo '          </div>' . "\n";
echo '          <div class="sem-instr-step">' . "\n";
echo '            <div class="sem-instr-step-badge">2</div>' . "\n";
echo '            <div class="sem-instr-step-body">' . "\n";
echo '              <p class="sem-instr-step-title">Import before you create &mdash; avoid duplicates</p>' . "\n";
echo '              <p class="sem-instr-step-text">If students already have cPanel mailboxes (set up before' .
    ' this plugin), click <strong>Import Existing Accounts</strong> first. The plugin fetches every' .
    ' cPanel mailbox and auto-matches them to Moodle students by username &mdash; most link in' .
    ' seconds. Do this before running &ldquo;Create New&rdquo;, otherwise the plugin will try to' .
    ' create a second mailbox for a student who already has one, causing a cPanel duplicate' .
    ' error.</p>' . "\n";
echo '              <div class="sem-instr-warn">' . "\n";
echo '                <span class="sem-instr-warn-icon">&#9888;</span>' . "\n";
echo '                <span>Skip to Step 3 only if students have <strong>no</strong> existing cPanel mailboxes' .
    ' at all.</span>' . "\n";
echo '              </div>' . "\n";
echo '            </div>' . "\n";
echo '          </div>' . "\n";
echo '        </div>' . "\n";
echo '        <div class="sem-instr-col">' . "\n";
echo '          <div class="sem-instr-step">' . "\n";
echo '            <div class="sem-instr-step-badge">3</div>' . "\n";
echo '            <div class="sem-instr-step-body">' . "\n";
echo '              <p class="sem-instr-step-title">Provision everyone still showing Not Linked</p>' . "\n";
echo '              <p class="sem-instr-step-text">After importing, any student without a matched mailbox still' .
    ' shows <em>Not Linked</em>. Either click <strong>Create New Accounts</strong> to bulk-provision' .
    ' a fresh mailbox for all of them at once, or use the per-row <strong>Link Existing</strong>' .
    ' button to pick their cPanel account from a dropdown if one exists under a different username.' .
    ' Enable <em>Auto-provisioning</em> in Settings so every new enrolment is handled automatically' .
    ' from this point on.</p>' . "\n";
echo '            </div>' . "\n";
echo '          </div>' . "\n";
echo '          <div class="sem-instr-step">' . "\n";
echo '            <div class="sem-instr-step-badge">4</div>' . "\n";
echo '            <div class="sem-instr-step-body">' . "\n";
echo '              <p class="sem-instr-step-title">Day-to-day: use the Actions column and status cards</p>' . "\n";
echo '              <p class="sem-instr-step-text">The <strong>Actions</strong> column on each row handles' .
    ' individual students: <strong>Suspend</strong> disables cPanel login without deleting the' .
    ' mailbox (use when a student leaves or pauses); <strong>Restore</strong> re-enables it;' .
    ' <strong>Reset Password</strong> generates a new credential and pushes it to cPanel instantly.' .
    ' <strong>Hover over any status card</strong> above for a plain-English explanation, or click a' .
    ' card to filter the list to just that group.</p>' . "\n";
echo '            </div>' . "\n";
echo '          </div>' . "\n";
echo '        </div>' . "\n";
echo '      </div>' . "\n";
echo '    </div>' . "\n";
echo '  </div>' . "\n";
echo '  <!-- Toolbar -->' . "\n";
echo '  <div class="sem-toolbar">' . "\n";
echo '    <input type="text" id="sem-search" class="sem-search" placeholder="';

echo get_string('search_placeholder', 'local_studentemail');
echo '" oninput="debounceSearch(this.value)">' . "\n";
echo '    <select id="sem-filter-select" class="sem-filter-select" onchange="setFilterFromDropdown(this.value)"' .
    ' title="Filter list by account status">' . "\n";
echo '      <option value="all">All Students</option>' . "\n";
echo '      <option value="missing">Not Linked</option>' . "\n";
echo '      <option value="active">Active</option>' . "\n";
echo '      <option value="suspended">Suspended</option>' . "\n";
echo '      <option value="archived">Archived</option>' . "\n";
echo '      <option value="error">Error</option>' . "\n";
echo '    </select>' . "\n";
echo '    <div class="sem-bulk-actions">' . "\n";
echo '      <button class="btn-bulk-import" onclick="bulkImport()" title="Fetch all cPanel accounts for your' .
    ' domain and automatically link them to matching Moodle users. Safe to run multiple times.">' . "\n";
echo '        Import Existing Accounts' . "\n";
echo '      </button>' . "\n";
echo '      <button class="btn-bulk" onclick="bulkAction(\'create_missing\')" title="Create brand-new cPanel' .
    ' email accounts for students who have no account at all. Do NOT use this if students already' .
    ' have cPanel accounts — use Import instead.">' . "\n";
echo '        Create New Accounts' . "\n";
echo '      </button>' . "\n";
echo '      <button class="btn-bulk-outline" onclick="bulkAction(\'suspend_leavers\')" title="Suspend cPanel' .
    ' access for all Moodle users who are currently suspended.">' . "\n";
echo '        Suspend Leavers' . "\n";
echo '      </button>' . "\n";
echo '      <button class="btn-bulk" onclick="fixMissingPasswords()" title="Auto-reset cPanel passwords for all' .
    ' imported accounts that have no stored password. Students can then open their mailbox' .
    ' immediately.">' . "\n";
echo '        Fix Missing Passwords' . "\n";
echo '      </button>' . "\n";
echo '      <button class="btn-bulk" onclick="resetAllPasswords()" title="Generate fresh cPanel passwords for' .
    ' ALL active linked accounts. Use this after bulk-linking via \'Link Existing\' to ensure every' .
    ' student can log in to their mailbox.">' . "\n";
echo '        Reset All Passwords' . "\n";
echo '      </button>' . "\n";
echo '      <button class="btn-bulk-outline" onclick="testConnection()">Test cPanel</button>' . "\n";
echo '      <button class="btn-bulk-outline" onclick="testImap()">Test IMAP</button>' . "\n";
echo '      <button class="btn-bulk-outline" onclick="testSmtp()">Test SMTP</button>' . "\n";
echo '    </div>' . "\n";
echo '  </div>' . "\n";
echo '  <!-- Table -->' . "\n";
echo '  <div class="sem-table-wrap">' . "\n";
echo '    <table class="sem-table">' . "\n";
echo '      <thead>' . "\n";
echo '        <tr>' . "\n";
echo '          <th>';

echo get_string('col_student', 'local_studentemail');
echo '</th>' . "\n";
echo '          <th>';

echo get_string('col_email', 'local_studentemail');
echo '            <small>Address linked to this plugin</small></th>' . "\n";
echo '          <th>';

echo get_string('col_status', 'local_studentemail');
echo '            <small>Not Linked = no record yet</small></th>' . "\n";
echo '          <th>';

echo get_string('col_created', 'local_studentemail');
echo '            <small>When plugin linked/created</small></th>' . "\n";
echo '          <th>';

echo get_string('col_actions', 'local_studentemail');
echo '</th>' . "\n";
echo '        </tr>' . "\n";
echo '      </thead>' . "\n";
echo '      <tbody id="sem-tbody">' . "\n";
echo '        <tr><td colspan="5" class="sem-loading">Loading...</td></tr>' . "\n";
echo '      </tbody>' . "\n";
echo '    </table>' . "\n";
echo '    <div class="sem-pagination">' . "\n";
echo '      <span class="sem-page-info" id="sem-page-info"></span>' . "\n";
echo '      <button class="btn-bulk-outline" id="btn-prev" onclick="changePage(-1)">&#8592; Prev</button>' . "\n";
echo '      <button class="btn-bulk-outline" id="btn-next" onclick="changePage(1)">Next &#8594;</button>' . "\n";
echo '    </div>' . "\n";
echo '  </div>' . "\n";
echo '</div>' . "\n";
echo '<script>' . "\n";
echo 'var AJAX_URL  = ';

echo json_encode($ajaxurl);
echo ';' . "\n";
echo 'var SESSKEY   = ';

echo json_encode($sesskey);
echo ';' . "\n";
echo 'var WEBMAIL   = ';

echo json_encode(get_config('local_studentemail', 'webmail_url'));
echo ';' . "\n";
echo 'var currentFilter = \'all\';' . "\n";
echo 'var currentSearch = \'\';' . "\n";
echo 'var currentPage   = 0;' . "\n";
echo 'var perPage       = 50;' . "\n";
echo 'var totalRecords  = 0;' . "\n";
echo 'var searchTimer   = null;' . "\n";
echo 'function setFilter(filter) {' . "\n";
echo '  currentFilter = filter;' . "\n";
echo '  currentPage   = 0;' . "\n";
echo '  document.querySelectorAll(\'.sem-stat\').forEach(function (el) {' . "\n";
echo '    el.classList.toggle(\'active-filter\', el.dataset.filter === filter);' . "\n";
echo '  });' . "\n";
echo '  var sel = document.getElementById(\'sem-filter-select\');' . "\n";
echo '  if (sel) sel.value = filter;' . "\n";
echo '  loadAccounts();' . "\n";
echo '}' . "\n";
echo 'function setFilterFromDropdown(filter) {' . "\n";
echo '  currentFilter = filter;' . "\n";
echo '  currentPage   = 0;' . "\n";
echo '  document.querySelectorAll(\'.sem-stat\').forEach(function (el) {' . "\n";
echo '    el.classList.toggle(\'active-filter\', el.dataset.filter === filter);' . "\n";
echo '  });' . "\n";
echo '  loadAccounts();' . "\n";
echo '}' . "\n";
echo 'function debounceSearch(val) {' . "\n";
echo '  clearTimeout(searchTimer);' . "\n";
echo '  searchTimer = setTimeout(function () {' . "\n";
echo '    currentSearch = val;' . "\n";
echo '    currentPage   = 0;' . "\n";
echo '    loadAccounts();' . "\n";
echo '  }, 350);' . "\n";
echo '}' . "\n";
echo 'function changePage(dir) {' . "\n";
echo '  var maxPage = Math.ceil(totalRecords / perPage) - 1;' . "\n";
echo '  currentPage = Math.max(0, Math.min(maxPage, currentPage + dir));' . "\n";
echo '  loadAccounts();' . "\n";
echo '}' . "\n";
echo 'function loadAccounts() {' . "\n";
echo '  var tbody = document.getElementById(\'sem-tbody\');' . "\n";
echo '  tbody.innerHTML = \'<tr><td colspan="5" class="sem-loading">Loading...</td></tr>\';' . "\n";
echo '  ajax(\'get_accounts\', {' . "\n";
echo '    search: currentSearch,' . "\n";
echo '    filter: currentFilter,' . "\n";
echo '    page:   currentPage,' . "\n";
echo '    perpage: perPage' . "\n";
echo '  }, function (resp) {' . "\n";
echo '    if (!resp.success) { showAlert(resp.message, \'error\'); return; }' . "\n";
echo '    totalRecords = resp.data.total;' . "\n";
echo '    renderTable(resp.data.records);' . "\n";
echo '    renderPagination();' . "\n";
echo '    loadStats();' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo 'function renderTable(records) {' . "\n";
echo '  var tbody = document.getElementById(\'sem-tbody\');' . "\n";
echo '  if (!records || records.length === 0) {' . "\n";
echo '    tbody.innerHTML = \'<tr><td colspan="5" class="sem-empty">No students found matching this filter.</td></tr>\';' . "\n";
echo '    return;' . "\n";
echo '  }' . "\n";
echo '  var html = \'\';' . "\n";
echo '  records.forEach(function (r) {' . "\n";
echo '    var email     = r.provisioned_email || \'\';' . "\n";
echo '    var status    = r.status || \'none\';' . "\n";
echo '    var isLinked  = !!email && status !== \'none\' && status !== \'error\';' . "\n";
echo '    var isExtPwd  = r.notes && r.notes.indexOf(\'managed externally\') >= 0;' . "\n";
echo '    var badgeClass = {' . "\n";
echo '      active:    \'badge-active\',' . "\n";
echo '      suspended: \'badge-suspended\',' . "\n";
echo '      archived:  \'badge-archived\',' . "\n";
echo '      error:     \'badge-error\',' . "\n";
echo '      none:      \'badge-none\'' . "\n";
echo '    }[status] || \'badge-none\';' . "\n";
echo '    var badgeLabel = {' . "\n";
echo '      active:    \'Active\',' . "\n";
echo '      suspended: \'Suspended\',' . "\n";
echo '      archived:  \'Archived\',' . "\n";
echo '      error:     \'Error\',' . "\n";
echo '      pending:   \'Pending\',' . "\n";
echo '      none:      \'Not Linked\'' . "\n";
echo '    }[status] || status;' . "\n";
echo '    // Build action buttons.' . "\n";
echo '    var actions = \'\';' . "\n";
echo '    if (!isLinked) {' . "\n";
echo '      // Not yet linked — offer both automatic-create and manual link.' . "\n";
echo '      actions += btn(\'Create New\', \'btn-create\',' . "\n";
echo '        \'doCreate(\' + r.id + \')\',' . "\n";
echo '        \'Create a brand-new cPanel mailbox for this student\');' . "\n";
echo '      actions += btn(\'Link Existing\', \'btn-link\',' . "\n";
echo '        \'toggleLinkForm(this,\' + r.id + \')\',' . "\n";
echo '        \'Link this student to a cPanel account that already exists\');' . "\n";
echo '    } else {' . "\n";
echo '      if (status === \'active\') {' . "\n";
echo '        actions += btn(\'Suspend\',      \'btn-suspend\', \'doSuspend(\' + r.id + \')\',  \'Block this' .
    ' student\\\'s email access\');' . "\n";
echo '        actions += btn(\'Archive\',      \'btn-archive\', \'doArchive(\' + r.id + \')\',  \'Archive' .
    ' mailbox (student deleted from Moodle)\');' . "\n";
echo '        actions += btn(\'Reset PW\',     \'btn-reset\',   \'doResetPW(\' + r.id + \')\',  \'Set a new' .
    ' password and display it here\');' . "\n";
echo '        actions += btn(\'Resend Creds\', \'btn-reset\',   \'doResendWelcome(\' + r.id + \')\', \'Re-send' .
    ' college email address and password to student\\\'s personal email\');' . "\n";
echo '        actions += btn(\'Test Mailbox\', \'btn-bulk-outline\', \'testImapStudent(\' + r.id + \',\' +' .
    ' JSON.stringify(r.email || \'\') + \')\', \'Deep IMAP diagnostic — shows exact folders, message' .
    ' counts, and which username format works\');' . "\n";
echo '        actions += btn(\'Relink\', \'btn-link\', \'toggleLinkForm(this,\' + r.id + \')\', \'Point this' .
    ' student at a different mailbox — choose which address to keep\');' . "\n";
echo '        actions += btn(\'Unlink\', \'btn-bulk-outline\', \'doUnlink(\' + r.id + \')\', \'Remove the link' .
    ' to this mailbox. The mailbox and all its mail stay on the server.\');' . "\n";
echo '        if (WEBMAIL) {' . "\n";
echo '          actions += btn(\'Webmail\', \'btn-webmail\', "window.open(\'" + WEBMAIL + "\',\'_blank\')",' .
    ' \'Open webmail in new tab\');' . "\n";
echo '        }' . "\n";
echo '      } else if (status === \'suspended\') {' . "\n";
echo '        actions += btn(\'Restore\', \'btn-restore\', \'doRestore(\' + r.id + \')\', \'Re-enable this' .
    ' student\\\'s email access\');' . "\n";
echo '        actions += btn(\'Archive\', \'btn-archive\', \'doArchive(\' + r.id + \')\', \'Archive and lock' .
    ' the mailbox\');' . "\n";
echo '        actions += btn(\'Reset PW\', \'btn-reset\', \'doResetPW(\' + r.id + \')\', \'Set a new password\');' . "\n";
echo '      } else if (status === \'archived\') {' . "\n";
echo '        actions += btn(\'Restore\', \'btn-restore\', \'doRestore(\' + r.id + \')\', \'Restore archived' .
    ' mailbox access\');' . "\n";
echo '        actions += btn(\'Reset PW\', \'btn-reset\', \'doResetPW(\' + r.id + \')\', \'Set a new password\');' . "\n";
echo '      } else if (status === \'error\') {' . "\n";
echo '        actions += btn(\'Retry Create\', \'btn-create\', \'doCreate(\' + r.id + \')\', \'Try provisioning again\');' . "\n";
echo '      }' . "\n";
echo '    }' . "\n";
echo '    // Inline link form (hidden by default, shown via toggleLinkForm).' . "\n";
echo '    var linkForm = \'<div class="sem-link-form" id="lf-\' + r.id + \'">\'' . "\n";
echo '      + \'<span class="sem-link-loading" id="lf-loading-\' + r.id + \'">Loading accounts…</span>\'' . "\n";
echo '      + \'<select id="lf-select-\' + r.id + \'" style="display:none" onchange="doLinkSelect(\' + r.id + \')">\'' . "\n";
echo '      + \'</select>\'' . "\n";
echo '      + \'<input type="email" placeholder="Type email manually…" id="lf-input-\' + r.id + \'"' .
    ' style="display:none" />\'' . "\n";
echo '      + btn(\'Link\', \'btn-link\', \'doLink(\' + r.id + \')\', \'Link to typed address\')' . "\n";
echo '      + btn(\'Cancel\', \'btn-bulk-outline\', \'closeLinkForm(\' + r.id + \')\', \'Cancel\')' . "\n";
echo '      + \'</div>\';' . "\n";
echo '    var emailCell = email' . "\n";
echo '      ? esc(email) + (isExtPwd ? \'<br><span class="sem-ext-note" title="\' + esc(r.notes) + \'">Pwd' .
    ' externally managed</span>\' : \'\')' . "\n";
echo '      : \'<span style="color:#94a3b8;">—</span>\';' . "\n";
echo '    html += \'<tr>\'' . "\n";
echo '      + \'<td><strong>\' + esc(r.fullname) + \'</strong><br><small style="color:#94a3b8;">\' +' .
    ' esc(r.username) + (r.idnumber ? \' · \' + esc(r.idnumber) : \'\') + \'</small>\'' . "\n";
echo '        + profileLine(r, email) + \'</td>\'' . "\n";
echo '      + \'<td>\' + emailCell + \'</td>\'' . "\n";
echo '      + \'<td><span class="sem-badge \' + badgeClass + \'">\' + badgeLabel + \'</span></td>\'' . "\n";
echo '      + \'<td style="color:#94a3b8;font-size:.8rem;">\' + (r.email_date || \'<span' .
    ' style="color:#cbd5e1;">—</span>\') + \'</td>\'' . "\n";
echo '      + \'<td><div class="sem-actions">\' + actions + \'</div>\' + linkForm + \'</td>\'' . "\n";
echo '      + \'</tr>\';' . "\n";
echo '  });' . "\n";
echo '  tbody.innerHTML = html;' . "\n";
echo '}' . "\n";
echo '/**' . "\n";
echo ' * The student\'s Moodle profile address, flagged when Moodle mails one mailbox' . "\n";
echo ' * while the plugin has linked a different one.' . "\n";
echo ' */' . "\n";
echo 'function profileLine(r, linkedEmail) {' . "\n";
echo '  var profile = (r.moodle_email || \'\').toLowerCase();' . "\n";
echo '  if (!profile) { return \'\'; }' . "\n";
echo '  var linked = (linkedEmail || \'\').toLowerCase();' . "\n";
echo '  var split  = linked && profile !== linked;' . "\n";
echo '  if (!split) {' . "\n";
echo '    return \'<br><small style="color:#cbd5e1;">Moodle: \' + esc(r.moodle_email) + \'</small>\';' . "\n";
echo '  }' . "\n";
echo '  return \'<br><small class="sem-dq-warn" title="Moodle sends this student\\\'s mail here, but the plugin' .
    ' has linked a different mailbox — they never see it.">\'' . "\n";
echo '    + \'&#9888; Moodle mails: \' + esc(r.moodle_email) + \'</small>\';' . "\n";
echo '}' . "\n";
echo 'function btn(label, cls, onclick, title) {' . "\n";
echo '  var t = title ? \' title="\' + esc(title) + \'"\' : \'\';' . "\n";
echo '  return \'<button class="sem-btn \' + cls + \'" onclick="\' + onclick + \'"\' + t + \'>\' + label + \'</button>\';' . "\n";
echo '}' . "\n";
echo 'function esc(s) {' . "\n";
echo '  return String(s ||' .
    ' \'\').replace(/&/g,\'&amp;\').replace(/</g,\'&lt;\').replace(/>/g,\'&gt;\').replace(/"/g,\'&quot;\');' . "\n";
echo '}' . "\n";
echo 'function toggleLinkForm(btnEl, userid) {' . "\n";
echo '  var form = document.getElementById(\'lf-\' + userid);' . "\n";
echo '  if (!form) return;' . "\n";
echo '  var isOpen = form.classList.contains(\'open\');' . "\n";
echo '  if (isOpen) { closeLinkForm(userid); return; }' . "\n";
echo '  // Open form and fetch cPanel accounts.' . "\n";
echo '  form.classList.add(\'open\');' . "\n";
echo '  var loading = document.getElementById(\'lf-loading-\' + userid);' . "\n";
echo '  var sel     = document.getElementById(\'lf-select-\' + userid);' . "\n";
echo '  var inp     = document.getElementById(\'lf-input-\' + userid);' . "\n";
echo '  var linkBtn = form.querySelector(\'.btn-link\');' . "\n";
echo '  if (loading) loading.style.display = \'\';' . "\n";
echo '  if (sel)     sel.style.display = \'none\';' . "\n";
echo '  if (inp)     inp.style.display = \'none\';' . "\n";
echo '  if (linkBtn) linkBtn.style.display = \'none\';' . "\n";
echo '  ajax(\'list_cpanel_accounts\', { userid: userid }, function (resp) {' . "\n";
echo '    if (loading) loading.style.display = \'none\';' . "\n";
echo '    if (!resp.success) {' . "\n";
echo '      // cPanel unavailable — fall back to manual text input.' . "\n";
echo '      if (inp)     { inp.style.display = \'\'; inp.focus(); }' . "\n";
echo '      if (linkBtn)   linkBtn.style.display = \'\';' . "\n";
echo '      return;' . "\n";
echo '    }' . "\n";
echo '    if (!resp.accounts || resp.accounts.length === 0) {' . "\n";
echo '      // No unlinked accounts found — fall back to manual entry.' . "\n";
echo '      if (inp)     { inp.style.display = \'\'; inp.focus(); }' . "\n";
echo '      if (linkBtn)   linkBtn.style.display = \'\';' . "\n";
echo '      showAlert(\'No unlinked cPanel accounts found. Type the email address manually.\', \'error\');' . "\n";
echo '      return;' . "\n";
echo '    }' . "\n";
echo '    // Populate dropdown — selecting auto-links (no extra click needed).' . "\n";
echo '    if (sel) {' . "\n";
echo '      var opts = (resp.options && resp.options.length) ? resp.options : null;' . "\n";
echo '      if (opts) {' . "\n";
echo '        // Per-student list: label which address Moodle uses and which is' . "\n";
echo '        // linked now, so the choice between them is explicit.' . "\n";
echo '        sel.innerHTML = \'<option value="">— choose which mailbox to keep —</option>\'' . "\n";
echo '          + opts.map(function (o) {' . "\n";
echo '              var label = o.email;' . "\n";
echo '              if (o.recommended) { label += \'  ✔ matches Moodle profile\'; }' . "\n";
echo '              if (o.current)     { label += \'  (linked now)\'; }' . "\n";
echo '              return \'<option value="\' + esc(o.email) + \'">\' + esc(label) + \'</option>\';' . "\n";
echo '            }).join(\'\');' . "\n";
echo '      } else {' . "\n";
echo '        sel.innerHTML = \'<option value="">— pick a cPanel account —</option>\'' . "\n";
echo '          + resp.accounts.map(function (e) {' . "\n";
echo '              return \'<option value="\' + esc(e) + \'">\' + esc(e) + \'</option>\';' . "\n";
echo '            }).join(\'\');' . "\n";
echo '      }' . "\n";
echo '      sel.style.display = \'\';' . "\n";
echo '      sel.focus();' . "\n";
echo '    }' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo 'function closeLinkForm(userid) {' . "\n";
echo '  var form = document.getElementById(\'lf-\' + userid);' . "\n";
echo '  if (form) form.classList.remove(\'open\');' . "\n";
echo '}' . "\n";
echo '// Called when user picks from the dropdown — one click, no button needed.' . "\n";
echo 'function doLinkSelect(userid) {' . "\n";
echo '  var sel = document.getElementById(\'lf-select-\' + userid);' . "\n";
echo '  if (!sel || !sel.value) return;' . "\n";
echo '  var email = sel.value;' . "\n";
echo '  if (!confirm(\'Link this student to \' + email + \'?\\n\\n\' +' . "\n";
echo '      \'A new cPanel password is set on that mailbox and the credentials are \' +' . "\n";
echo '      \'emailed to the student, so anyone signed in to it (webmail or a mail \' +' . "\n";
echo '      \'client) must sign in again. No mail is deleted, and any mailbox this \' +' . "\n";
echo '      \'student was linked to before is left untouched on the server.\')) {' . "\n";
echo '    // Clear the choice so picking the same option again re-opens this prompt.' . "\n";
echo '    sel.value = \'\';' . "\n";
echo '    return;' . "\n";
echo '  }' . "\n";
echo '  sel.disabled = true;' . "\n";
echo '  ajax(\'link_account\', {userid: userid, email: email}, function (resp) {' . "\n";
echo '    sel.disabled = false;' . "\n";
echo '    if (resp.success) {' . "\n";
echo '      showAlert(resp.message, \'success\');' . "\n";
echo '      loadAccounts();' . "\n";
echo '    } else {' . "\n";
echo '      showAlert(resp.message, \'error\');' . "\n";
echo '    }' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo '// Fallback: manual text entry → Link button.' . "\n";
echo '/**' . "\n";
echo ' * Remove the plugin\'s link to a mailbox. The mailbox itself is untouched, so' . "\n";
echo ' * the student can be linked to a different address afterwards.' . "\n";
echo ' */' . "\n";
echo 'function doUnlink(userid) {' . "\n";
echo '  if (!confirm(\'Unlink this student from their mailbox?\\n\\n\' +' . "\n";
echo '      \'This removes the link inside Moodle only. The mailbox and every message \' +' . "\n";
echo '      \'in it stay on the server, and you can link the student to any mailbox \' +' . "\n";
echo '      \'afterwards — including this one.\\n\\n\' +' . "\n";
echo '      \'Until they are linked again, this student\\\'s mailbox page in Moodle will \' +' . "\n";
echo '      \'show no account.\')) {' . "\n";
echo '    return;' . "\n";
echo '  }' . "\n";
echo '  ajax(\'unlink_account\', { userid: userid }, function (resp) {' . "\n";
echo '    if (resp.success) {' . "\n";
echo '      showAlert(resp.message, \'success\');' . "\n";
echo '      loadAccounts();' . "\n";
echo '    } else {' . "\n";
echo '      showAlert(resp.message, \'error\');' . "\n";
echo '    }' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo 'function doLink(userid) {' . "\n";
echo '  var inp = document.getElementById(\'lf-input-\' + userid);' . "\n";
echo '  if (!inp || !inp.value.trim()) { showAlert(\'Please enter an email address.\', \'error\'); return; }' . "\n";
echo '  ajax(\'link_account\', {userid: userid, email: inp.value.trim()}, function (resp) {' . "\n";
echo '    if (resp.success) {' . "\n";
echo '      showAlert(resp.message, \'success\');' . "\n";
echo '      loadAccounts();' . "\n";
echo '    } else {' . "\n";
echo '      showAlert(resp.message, \'error\');' . "\n";
echo '    }' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo 'function renderPagination() {' . "\n";
echo '  var total = totalRecords;' . "\n";
echo '  var start = currentPage * perPage + 1;' . "\n";
echo '  var end   = Math.min(start + perPage - 1, total);' . "\n";
echo '  document.getElementById(\'sem-page-info\').textContent =' . "\n";
echo '    total > 0 ? \'Showing \' + start + \'–\' + end + \' of \' + total : \'No results\';' . "\n";
echo '  document.getElementById(\'btn-prev\').disabled = currentPage === 0;' . "\n";
echo '  document.getElementById(\'btn-next\').disabled = end >= total;' . "\n";
echo '}' . "\n";
echo 'function loadStats() {' . "\n";
echo '  ajax(\'get_stats\', {}, function (resp) {' . "\n";
echo '    if (!resp.success) return;' . "\n";
echo '    var s = resp.stats;' . "\n";
echo '    document.getElementById(\'stat-total\').textContent     = s.total;' . "\n";
echo '    document.getElementById(\'stat-active\').textContent    = s.active;' . "\n";
echo '    document.getElementById(\'stat-missing\').textContent   = s.missing;' . "\n";
echo '    document.getElementById(\'stat-suspended\').textContent = s.suspended;' . "\n";
echo '    document.getElementById(\'stat-archived\').textContent  = s.archived;' . "\n";
echo '    document.getElementById(\'stat-error\').textContent     = s.error;' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo '// Per-row actions.' . "\n";
echo 'function doCreate(userid)  { rowAction(\'create_email\',  userid, \'Provisioning new cPanel account...\'); }' . "\n";
echo 'function doSuspend(userid) { rowAction(\'suspend_email\', userid, \'Suspending...\'); }' . "\n";
echo 'function doRestore(userid) { rowAction(\'restore_email\', userid, \'Restoring...\'); }' . "\n";
echo 'function doArchive(userid) { rowAction(\'archive_email\', userid, \'Archiving...\'); }' . "\n";
echo 'function doResetPW(userid) {' . "\n";
echo '  if (!confirm(\'Reset password for this student? The new password will be shown here once.\')) return;' . "\n";
echo '  ajax(\'reset_password\', {userid: userid}, function (resp) {' . "\n";
echo '    if (resp.success) {' . "\n";
echo '      showAlert(\'Password reset. New password: <strong>\' + esc(resp.new_password) + \'</strong> for \'' .
    ' + esc(resp.email), \'success\');' . "\n";
echo '      loadAccounts();' . "\n";
echo '    } else {' . "\n";
echo '      showAlert(resp.message, \'error\');' . "\n";
echo '    }' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo 'function doResendWelcome(userid) {' . "\n";
echo '  if (!confirm(\'Re-send the welcome email with college email address and password to this student\\\'s' .
    ' personal email address?\')) return;' . "\n";
echo '  ajax(\'resend_welcome\', {userid: userid}, function (resp) {' . "\n";
echo '    showAlert(resp.message, resp.success ? \'success\' : \'error\');' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo 'function rowAction(action, userid, msg) {' . "\n";
echo '  showAlert(msg, \'success\');' . "\n";
echo '  ajax(action, {userid: userid}, function (resp) {' . "\n";
echo '    showAlert(resp.message, resp.success ? \'success\' : \'error\');' . "\n";
echo '    if (resp.success) loadAccounts();' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo '// Bulk: Import Existing.' . "\n";
echo 'function bulkImport() {' . "\n";
echo '  if (!confirm(' . "\n";
echo '    \'Import Existing Accounts\\n\\n\' +' . "\n";
echo '    \'This will fetch all cPanel email accounts on your configured domain and \' +' . "\n";
echo '    \'automatically link them to matching Moodle users by username.\\n\\n\' +' . "\n";
echo '    \'No accounts will be created or modified in cPanel — this only creates records \' +' . "\n";
echo '    \'inside the plugin so it can manage these accounts going forward.\\n\\n\' +' . "\n";
echo '    \'Safe to run multiple times. Continue?\'' . "\n";
echo '  )) return;' . "\n";
echo '  showAlert(\'Fetching cPanel accounts and matching to Moodle users… this may take a moment.\', \'success\');' . "\n";
echo '  ajax(\'import_existing\', {}, function (resp) {' . "\n";
echo '    var type = resp.success ? \'success\' : \'error\';' . "\n";
echo '    showAlert(resp.message, type);' . "\n";
echo '    if (resp.success) loadAccounts();' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo '// Bulk: Create / Suspend.' . "\n";
echo 'function bulkAction(action) {' . "\n";
echo '  var labels = {' . "\n";
echo '    create_missing:  \'Create brand-new cPanel email accounts for ALL students who have no account' .
    ' linked?\\n\\nOnly use this if students do NOT already have cPanel accounts. For existing' .
    ' accounts use "Import Existing Accounts" instead.\',' . "\n";
echo '    suspend_leavers: \'Suspend email accounts for ALL currently suspended Moodle users?\'' . "\n";
echo '  };' . "\n";
echo '  if (!confirm(labels[action] || \'Continue?\')) return;' . "\n";
echo '  showAlert(\'Working… this may take a moment for large groups.\', \'success\');' . "\n";
echo '  ajax(action, {}, function (resp) {' . "\n";
echo '    showAlert(resp.message, resp.success ? \'success\' : \'error\');' . "\n";
echo '    loadAccounts();' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo 'function testConnection() {' . "\n";
echo '  showAlert(\'Testing cPanel connection…\', \'success\');' . "\n";
echo '  ajax(\'test_connection\', {}, function (resp) {' . "\n";
echo '    showAlert(' . "\n";
echo '      resp.success ? \'cPanel connection successful! The API can reach your server.\' : \'Connection' .
    ' failed: \' + resp.message,' . "\n";
echo '      resp.success ? \'success\' : \'error\'' . "\n";
echo '    );' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo 'function fixMissingPasswords() {' . "\n";
echo '  if (!confirm(\'This will auto-generate new cPanel passwords for all active accounts that have no stored' .
    ' password (imported accounts). Students can then open their mailbox immediately. Continue?\'))' .
    ' return;' . "\n";
echo '  showAlert(\'Fixing missing passwords…\', \'success\');' . "\n";
echo '  ajax(\'fix_missing_passwords\', {}, function (resp) {' . "\n";
echo '    showAlert(resp.message, resp.success ? \'success\' : \'error\');' . "\n";
echo '    if (resp.fixed > 0) { loadAccounts(); }' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo 'function resetAllPasswords() {' . "\n";
echo '  if (!confirm(\'This will generate a NEW cPanel password for every active linked account (all 468+).' .
    ' This fixes students who were linked via "Link Existing" and cannot log in to their' .
    ' mailbox.\\n\\nThis may take a minute. Continue?\')) return;' . "\n";
echo '  showAlert(\'Resetting all passwords — please wait…\', \'success\');' . "\n";
echo '  ajax(\'bulk_reset_all_passwords\', {}, function (resp) {' . "\n";
echo '    showAlert(resp.message, resp.success ? \'success\' : \'error\');' . "\n";
echo '    if (resp.fixed > 0) { loadAccounts(); }' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo 'function testImap() {' . "\n";
echo '  showAlert(\'Running deep IMAP diagnostic — checking both username formats and all folders…\', \'success\');' . "\n";
echo '  ajax(\'test_imap\', {}, function (resp) {' . "\n";
echo '    showImapDiagModal(resp);' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo 'function testImapStudent(userid, email) {' . "\n";
echo '  showAlert(\'Testing IMAP mailbox for \' + email + \'…\', \'success\');' . "\n";
echo '  ajax(\'test_imap_student\', {userid: userid}, function (resp) {' . "\n";
echo '    showImapDiagModal(resp);' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo 'function showImapDiagModal(resp) {' . "\n";
echo '  // Remove any existing modal.' . "\n";
echo '  var old = document.getElementById(\'sem-imap-diag-modal\');' . "\n";
echo '  if (old) old.remove();' . "\n";
echo '  function fmtFolders(result) {' . "\n";
echo '    if (!result.connected) {' . "\n";
echo '      return \'<span style="color:#dc2626">✗ Could not connect: \' + esc(result.error) + \'</span>\';' . "\n";
echo '    }' . "\n";
echo '    if (!result.folders || result.folders.length === 0) {' . "\n";
echo '      return \'Connected — INBOX: <strong>\' + result.inbox_count + \'</strong> messages (no ' .
    'folder list returned)\';' . "\n";
echo '    }' . "\n";
echo '    var rows = result.folders.map(function (f) {' . "\n";
echo '      var highlight = (f.count > 0) ? \' style="color:#16a34a;font-weight:600"\' : \'\';' . "\n";
echo '      return \'<tr\' + highlight + \'><td style="padding:2px 12px 2px 0">\' + esc(f.folder) + \'</td>\'' . "\n";
echo '           + \'<td style="text-align:right">\' + (f.count >= 0 ? f.count : \'?\') + \'</td></tr>\';' . "\n";
echo '    });' . "\n";
echo '    return \'<table style="font-size:.82rem;border-collapse:collapse">\'' . "\n";
echo '         + \'<tr><th style="text-align:left;padding:2px 12px 2px 0;color:#64748b">Folder</th>\'' . "\n";
echo '         + \'<th style="text-align:right;color:#64748b">Messages</th></tr>\'' . "\n";
echo '         + rows.join(\'\') + \'</table>\';' . "\n";
echo '  }' . "\n";
echo '  function tick(b) { return b ? \'✓\' : \'✗\'; }' . "\n";
echo '  function colr(b) { return b ? \'color:#16a34a\' : \'color:#dc2626\'; }' . "\n";
echo '  var ra = resp.result_a || {};' . "\n";
echo '  var rb = resp.result_b || {};' . "\n";
echo '  var body = \'<div' .
    ' style="font-family:monospace;font-size:.8rem;background:#0f172a;color:#e2e8f0;padding:12px' .
    ' 16px;border-radius:6px;margin-bottom:14px;white-space:pre-wrap">\'' . "\n";
echo '    + \'Account : \' + (resp.email || \'—\') + \'\\n\'' . "\n";
echo '    + \'IMAP    : \' + (resp.imap_host || \'—\') + \':\' + (resp.imap_port || \'—\') + (resp.imap_flags' .
    ' || \'\') + \'\\n\'' . "\n";
echo '    + \'Current setting: \' + (resp.strip_now ? \'strip_domain = ON  (sends localpart only)\' :' .
    ' \'strip_domain = OFF (sends full email)\')' . "\n";
echo '    + \'</div>\';' . "\n";
echo '  // Probe A' . "\n";
echo '  body += \'<h4 style="margin:0 0 6px;font-size:.9rem">Probe A — \' + esc(resp.label_a || \'\') + \'</h4>\';' . "\n";
echo '  body += \'<p style="margin:0 0 2px;font-size:.82rem"><span style="\' + colr(ra.connected) + \'">\'' . "\n";
echo '        + tick(ra.connected) + \' \' + (ra.connected ? \'Connected\' : \'Failed\') + \'</span>\'' . "\n";
echo '        + \' &nbsp;·&nbsp; Username sent: <code>\' + esc(ra.username || \'\') + \'</code>\'' . "\n";
echo '        + \' &nbsp;·&nbsp; INBOX: <strong>\' + (ra.inbox_count || 0) + \'</strong> messages</p>\';' . "\n";
echo '  body += \'<div style="margin:6px 0 14px 0">\' + fmtFolders(ra) + \'</div>\';' . "\n";
echo '  // Probe B' . "\n";
echo '  body += \'<h4 style="margin:0 0 6px;font-size:.9rem">Probe B — \' + esc(resp.label_b || \'\') + \'</h4>\';' . "\n";
echo '  body += \'<p style="margin:0 0 2px;font-size:.82rem"><span style="\' + colr(rb.connected) + \'">\'' . "\n";
echo '        + tick(rb.connected) + \' \' + (rb.connected ? \'Connected\' : \'Failed\') + \'</span>\'' . "\n";
echo '        + \' &nbsp;·&nbsp; Username sent: <code>\' + esc(rb.username || \'\') + \'</code>\'' . "\n";
echo '        + \' &nbsp;·&nbsp; INBOX: <strong>\' + (rb.inbox_count || 0) + \'</strong> messages</p>\';' . "\n";
echo '  body += \'<div style="margin:6px 0 14px 0">\' + fmtFolders(rb) + \'</div>\';' . "\n";
echo '  // Recommendation box' . "\n";
echo '  var fixColor = resp.success ? \'#14532d\' : \'#7f1d1d\';' . "\n";
echo '  var fixBg    = resp.success ? \'#f0fdf4\' : \'#fef2f2\';' . "\n";
echo '  body += \'<div style="background:\' + fixBg + \';border-left:4px solid \' + fixColor + \';padding:10px' .
    ' 14px;border-radius:4px;font-size:.84rem;color:\' + fixColor + \'">\'' . "\n";
echo '        + \'<strong>Recommendation:</strong> \' + esc(resp.fix || resp.message || \'\') + \'</div>\';' . "\n";
echo '  var modal = document.createElement(\'div\');' . "\n";
echo '  modal.id = \'sem-imap-diag-modal\';' . "\n";
echo '  modal.style.cssText =' .
    ' ' .
        '\'position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:9999;' .
            'display:flex;align-items:center;justify-content:center;padding:20px\';' . "\n";
echo '  modal.innerHTML = \'<div style="background:#fff;border-radius:10px;padding:24px' .
    ' 28px;max-width:680px;width:100%;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px' .
    ' rgba(0,0,0,.4)">\'' . "\n";
echo '    + \'<div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:16px">\'' . "\n";
echo '    + \'<h3 style="margin:0;font-size:1.05rem">IMAP Deep Diagnostic</h3>\'' . "\n";
echo '    + \'<button onclick="document.getElementById(\\\'sem-imap-diag-modal\\\').remove()"' .
    ' style="border:none;background:none;font-size:1.4rem;cursor:pointer;line-height:1;color:#64748b">&times;</button>\'' . "\n";
echo '    + \'</div>\'' . "\n";
echo '    + body' . "\n";
echo '    + \'</div>\';' . "\n";
echo '  document.body.appendChild(modal);' . "\n";
echo '  modal.addEventListener(\'click\', function (e) {' . "\n";
echo '    if (e.target === modal) modal.remove();' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo 'function testSmtp() {' . "\n";
echo '  showAlert(\'Testing outgoing SMTP connection…\', \'success\');' . "\n";
echo '  ajax(\'test_smtp\', {}, function (resp) {' . "\n";
echo '    showAlert(resp.message, resp.success ? \'success\' : \'error\');' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo 'function ajax(action, params, callback) {' . "\n";
echo '  var data = Object.assign({action: action, sesskey: SESSKEY}, params);' . "\n";
echo '  var qs   = Object.keys(data).map(function (k) {' . "\n";
echo '    return encodeURIComponent(k) + \'=\' + encodeURIComponent(data[k] !== undefined && data[k] !== null ?' .
    ' data[k] : \'\');' . "\n";
echo '  }).join(\'&\');' . "\n";
echo '  var xhr = new XMLHttpRequest();' . "\n";
echo '  xhr.open(\'POST\', AJAX_URL, true);' . "\n";
echo '  xhr.setRequestHeader(\'Content-Type\', \'application/x-www-form-urlencoded\');' . "\n";
echo '  xhr.onreadystatechange = function () {' . "\n";
echo '    if (xhr.readyState !== 4) return;' . "\n";
echo '    try {' . "\n";
echo '      callback(JSON.parse(xhr.responseText));' . "\n";
echo '    } catch(e) {' . "\n";
echo '      callback({success: false, message: \'Invalid server response: \' + xhr.responseText.substring(0, 200)});' . "\n";
echo '    }' . "\n";
echo '  };' . "\n";
echo '  xhr.send(qs);' . "\n";
echo '}' . "\n";
echo 'function showAlert(msg, type) {' . "\n";
echo '  var el = document.getElementById(\'sem-alert\');' . "\n";
echo '  el.className = \'sem-alert sem-alert-\' + (type === \'error\' ? \'error\' : \'success\');' . "\n";
echo '  el.innerHTML = msg;' . "\n";
echo '  el.style.display = \'block\';' . "\n";
echo '  clearTimeout(el._timer);' . "\n";
echo '  if (type === \'success\') {' . "\n";
echo '    el._timer = setTimeout(function () { el.style.display = \'none\'; }, 8000);' . "\n";
echo '  }' . "\n";
echo '}' . "\n";
echo '// Boot.' . "\n";
echo 'setFilter(\'all\');' . "\n";
echo 'loadAccounts();' . "\n";
echo '// =========================================================' . "\n";
echo '// Diagnose Import' . "\n";
echo '// =========================================================' . "\n";
echo 'function runDiagnose() {' . "\n";
echo '  showAlert(\'Running import diagnostic — fetching raw cPanel data…\', \'success\');' . "\n";
echo '  ajax(\'diagnose_import\', {}, function (resp) {' . "\n";
echo '    var w = window.open(\'\', \'_blank\', \'width=900,height=700,scrollbars=yes\');' . "\n";
echo '    if (!w) { showAlert(\'Pop-up blocked — allow pop-ups and try again.\', \'error\'); return; }' . "\n";
echo '    var lines = [];' . "\n";
echo '    lines.push(\'<html><head><title>Import Diagnostic</title>\');' . "\n";
echo '    // Standalone diagnostic window: every selector is scoped under the plugin' . "\n";
echo '    // wrapper id so no rule can leak into a Moodle page if this markup is ever' . "\n";
echo '    // reused inside one.' . "\n";
echo '    lines.push(\'<style>#sem-diagnostic{font-family:monospace;font-size:13px;padding:1rem;}' .
    ' #sem-diagnostic h2{font-size:1rem;margin:1rem 0 .3rem;border-bottom:2px solid #333;}' .
    ' #sem-diagnostic .ok{color:#16a34a;font-weight:700;} #sem-diagnostic' .
    ' .bad{color:#dc2626;font-weight:700;} #sem-diagnostic' .
    ' table{border-collapse:collapse;width:100%;margin-bottom:1rem;} #sem-diagnostic' .
    ' th,#sem-diagnostic' .
    ' td{border:1px solid #ddd;padding:.3rem .5rem;text-align:left;font-size:.8rem;} #sem-diagnostic' .
    ' th{background:#f1f5f9;} #sem-diagnostic' .
    ' pre{background:#f8fafc;border:1px solid ' .
        '#e2e8f0;padding:.5rem;overflow-x:auto;white-space:pre-wrap;word-break:break-all;}</style>\');' . "\n";
echo '    lines.push(\'</head><body><div id="sem-diagnostic">\');' . "\n";
echo '    lines.push(\'<h2>1. Plugin Configuration</h2>\');' . "\n";
echo '    lines.push(\'<p>Configured email domain: <strong>\' + esc(resp.domain_config || \'(empty — check' .
    ' Settings!)\') + \'</strong></p>\');' . "\n";
echo '    lines.push(\'<h2>2. cPanel API Results</h2>\');' . "\n";
echo '    lines.push(\'<p>UAPI (list_pops_with_disk): <span class="\' + (resp.uapi_success ? \'ok\' : \'bad\')' .
    ' + \'">\' + (resp.uapi_success ? \'SUCCESS\' : \'FAILED\') + \'</span> — accounts: \' +' .
    ' resp.uapi_count + \' — msg: \' + esc(resp.uapi_message || \'—\') + \'</p>\');' . "\n";
echo '    lines.push(\'<p>JSON API v2 (listpopswithdisk): <span class="\' + (resp.jsonapi_success ? \'ok\' :' .
    ' \'bad\') + \'">\' + (resp.jsonapi_success ? \'SUCCESS\' : \'FAILED\') + \'</span> — accounts:' .
    ' \' + resp.jsonapi_count + \' — msg: \' + esc(resp.jsonapi_message || \'—\') + \'</p>\');' . "\n";
echo '    lines.push(\'<p>Source used: <strong>\' + esc(resp.source_used) + \'</strong> | Total accounts' .
    ' fetched: <strong>\' + resp.total_accounts + \'</strong></p>\');' . "\n";
echo '    lines.push(\'<h2>3. Raw cPanel Account Objects (first 5) — field names & values</h2>\');' . "\n";
echo '    if (resp.sample_raw_5 && resp.sample_raw_5.length) {' . "\n";
echo '      lines.push(\'<pre>\' + esc(JSON.stringify(resp.sample_raw_5, null, 2)) + \'</pre>\');' . "\n";
echo '    } else {' . "\n";
echo '      lines.push(\'<p class="bad">No accounts returned from cPanel — check domain config and API ' .
    'credentials.</p>\');' . "\n";
echo '    }' . "\n";
echo '    lines.push(\'<h2>4. Parsed Localparts (first 20 accounts) — old vs fixed logic</h2>\');' . "\n";
echo '    if (resp.parsed_20 && resp.parsed_20.length) {' . "\n";
echo '      lines.push(\'<table><thead><tr><th>login field (raw)</th><th>email field (raw)</th><th>user field' .
    ' (raw)</th><th>OLD localpart (was buggy)</th><th>NEW localpart' .
    ' (fixed)</th><th>Match?</th></tr></thead><tbody>\');' . "\n";
echo '      resp.parsed_20.forEach(function (p) {' . "\n";
echo '        var same = p.old_localpart === p.new_localpart;' . "\n";
echo '        var hasat = p.old_localpart.indexOf(\'@\') !== -1;' . "\n";
echo '        lines.push(\'<tr>\'' . "\n";
echo '          + \'<td>\' + esc(p.login_raw) + \'</td>\'' . "\n";
echo '          + \'<td>\' + esc(p.email_raw) + \'</td>\'' . "\n";
echo '          + \'<td>\' + esc(p.user_raw) + \'</td>\'' . "\n";
echo '          + \'<td class="\' + (hasat ? \'bad\' : \'ok\') + \'">\' + esc(p.old_localpart) + (hasat ? \' ←' .
    ' CONTAINED @\' : \'\') + \'</td>\'' . "\n";
echo '          + \'<td class="ok">\' + esc(p.new_localpart) + \'</td>\'' . "\n";
echo '          + \'<td>\' + (same ? \'Same\' : \'<span class="bad">DIFFERENT — fix applied</span>\') + \'</td>\'' . "\n";
echo '          + \'</tr>\');' . "\n";
echo '      });' . "\n";
echo '      lines.push(\'</tbody></table>\');' . "\n";
echo '    } else {' . "\n";
echo '      lines.push(\'<p class="bad">No parsed accounts to show.</p>\');' . "\n";
echo '    }' . "\n";
echo '    lines.push(\'<h2>5. SQL: Current DB State — \' + resp.sql_total_linked + \' linked accounts</h2>\');' . "\n";
echo '    lines.push(\'<p><strong>Status breakdown:</strong> \');' . "\n";
echo '    if (resp.sql_status_breakdown && resp.sql_status_breakdown.length) {' . "\n";
echo '      lines.push(resp.sql_status_breakdown.map(function (r) { return r.status + \': \' + r.cnt; }).join(\' | \'));' . "\n";
echo '    }' . "\n";
echo '    lines.push(\'</p>\');' . "\n";
echo '    lines.push(\'<h2>6. SQL: Email Unique-Constraint Violations (emails linked to 2+ users)</h2>\');' . "\n";
echo '    if (resp.sql_email_duplicates && resp.sql_email_duplicates.length) {' . "\n";
echo '      lines.push(\'<p class="bad">These emails are already linked to multiple users — this is what caused' .
    ' "Error writing to database":</p>\');' . "\n";
echo '      lines.push(\'<table><thead><tr><th>Email</th><th>Count</th><th>User IDs</th></tr></thead><tbody>\');' . "\n";
echo '      resp.sql_email_duplicates.forEach(function (r) {' . "\n";
echo '        lines.push(\'<tr><td class="bad">\' + esc(r.email) + \'</td><td>\' + r.cnt + \'</td><td>\' +' .
    ' esc(r.userids) + \'</td></tr>\');' . "\n";
echo '      });' . "\n";
echo '      lines.push(\'</tbody></table>\');' . "\n";
echo '    } else {' . "\n";
echo '      lines.push(\'<p class="ok">No duplicate emails in the DB — unique constraint is clean.</p>\');' . "\n";
echo '    }' . "\n";
echo '    lines.push(\'<h2>7. SQL: Unlinked Moodle Users with Identical Names (firstname.lastname collision risk)</h2>\');' . "\n";
echo '    if (resp.sql_name_duplicates && resp.sql_name_duplicates.length) {' . "\n";
echo '      lines.push(\'<p>These users share the same name — only the first one matched by username will be' .
    ' linked; the rest need manual Link Existing:</p>\');' . "\n";
echo '      lines.push(\'<table><thead><tr><th>First Name</th><th>Last Name</th><th>Count</th><th>User' .
    ' IDs</th><th>Usernames</th></tr></thead><tbody>\');' . "\n";
echo '      resp.sql_name_duplicates.forEach(function (r) {' . "\n";
echo '        lines.push(\'<tr>\'' . "\n";
echo '          + \'<td>\' + esc(r.firstname) + \'</td>\'' . "\n";
echo '          + \'<td>\' + esc(r.lastname) + \'</td>\'' . "\n";
echo '          + \'<td class="bad">\' + r.cnt + \'</td>\'' . "\n";
echo '          + \'<td>\' + esc(r.userids) + \'</td>\'' . "\n";
echo '          + \'<td>\' + esc(r.usernames) + \'</td>\'' . "\n";
echo '          + \'</tr>\');' . "\n";
echo '      });' . "\n";
echo '      lines.push(\'</tbody></table>\');' . "\n";
echo '      lines.push(\'<p><em>Each of these students has a unique cPanel account (different username =' .
    ' different email). The collision only happens via the firstname.lastname fallback candidate —' .
    ' not via username match. The import will link each by username and skip the name-based' .
    ' collision automatically from v1.5.28+.</em></p>\');' . "\n";
echo '    } else {' . "\n";
echo '      lines.push(\'<p class="ok">No duplicate-name collisions among unlinked users.</p>\');' . "\n";
echo '    }' . "\n";
echo '    lines.push(\'<h2>8. Unlinked Moodle Users (\' + resp.unlinked_total + \' remaining) — first 5 + their' .
    ' match candidates</h2>\');' . "\n";
echo '    if (resp.unlinked_samples && resp.unlinked_samples.length) {' . "\n";
echo '      lines.push(\'<table><thead><tr><th>User ID</th><th>Moodle username</th><th>Moodle' .
    ' email</th><th>Candidates sent to cPanel map</th></tr></thead><tbody>\');' . "\n";
echo '      resp.unlinked_samples.forEach(function (u) {' . "\n";
echo '        lines.push(\'<tr>\'' . "\n";
echo '          + \'<td>\' + u.userid + \'</td>\'' . "\n";
echo '          + \'<td>\' + esc(u.username) + \'</td>\'' . "\n";
echo '          + \'<td>\' + esc(u.moodle_email) + \'</td>\'' . "\n";
echo '          + \'<td>\' + esc(u.candidates.join(\', \')) + \'</td>\'' . "\n";
echo '          + \'</tr>\');' . "\n";
echo '      });' . "\n";
echo '      lines.push(\'</tbody></table>\');' . "\n";
echo '    } else {' . "\n";
echo '      lines.push(\'<p class="ok">No unlinked users found — everyone is already linked!</p>\');' . "\n";
echo '    }' . "\n";
echo '    lines.push(\'</div></body></html>\');' . "\n";
echo '    w.document.write(lines.join(\'\'));' . "\n";
echo '    w.document.close();' . "\n";
echo '    showAlert(\'Diagnostic report opened in new tab.\', \'success\');' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo '// =========================================================' . "\n";
echo '// Data Quality Report' . "\n";
echo '// =========================================================' . "\n";
echo 'function openDataQuality() {' . "\n";
echo '  document.getElementById(\'sem-dq-body\').innerHTML = \'<div class="sem-dq-loading">Running checks…</div>\';' . "\n";
echo '  document.getElementById(\'sem-dq-overlay\').classList.add(\'open\');' . "\n";
echo '  ajax(\'get_data_quality\', {}, function (resp) {' . "\n";
echo '    if (!resp.success) {' . "\n";
echo '      document.getElementById(\'sem-dq-body\').innerHTML = \'<p style="color:#dc2626">Error: \' +' .
    ' (resp.message || \'Unknown error\') + \'</p>\';' . "\n";
echo '      return;' . "\n";
echo '    }' . "\n";
echo '    renderDataQuality(resp);' . "\n";
echo '  });' . "\n";
echo '}' . "\n";
echo 'function closeDataQuality() {' . "\n";
echo '  document.getElementById(\'sem-dq-overlay\').classList.remove(\'open\');' . "\n";
echo '}' . "\n";
echo 'function esc(str) {' . "\n";
echo '  var d = document.createElement(\'div\'); d.textContent = str || \'\'; return d.innerHTML;' . "\n";
echo '}' . "\n";
echo 'function dqBadge(n) {' . "\n";
echo '  return \'<span class="sem-dq-badge\' + (n === 0 ? \' ok\' : \'\') + \'">\' + n + \'</span>\';' . "\n";
echo '}' . "\n";
echo 'function renderDataQuality(data) {' . "\n";
echo '  var html = \'\';' . "\n";
echo '  // ---- 1. Duplicate Moodle accounts ----------------------------' . "\n";
echo '  html += \'<div class="sem-dq-section">\';' . "\n";
echo '  html += \'<p class="sem-dq-title">\' + dqBadge(data.duplicates.length) + \' Duplicate Moodle Accounts' .
    ' <small style="font-weight:400;color:#64748b;font-size:.78rem;">(same first + last' .
    ' name)</small></p>\';' . "\n";
echo '  if (data.duplicates.length === 0) {' . "\n";
echo '    html += \'<div class="sem-dq-none">No duplicate names found.</div>\';' . "\n";
echo '  } else {' . "\n";
echo '    html += \'<table class="sem-dq-table"><thead><tr><th>Name</th><th>Account A</th><th>Account' .
    ' B</th></tr></thead><tbody>\';' . "\n";
echo '    data.duplicates.forEach(function (d) {' . "\n";
echo '      var a1 = \'<div class="sem-dq-account">\'' . "\n";
echo '             + \'<div><span class="lbl">User&nbsp;ID:</span> <span class="val">\' + d.userid1 + \'</span></div>\'' . "\n";
echo '             + \'<div><span class="lbl">Username:</span> <span class="val">\' + esc(d.username1) + \'</span></div>\'' . "\n";
echo '             + \'<div><span class="lbl">Email:</span> <span class="val">\' + esc(d.email1) + \'</span></div>\'' . "\n";
echo '             + \'<div><span class="lbl">Last&nbsp;access:</span> <span class="val">\' +' .
    ' esc(d.lastaccess1) + \'</span></div>\'' . "\n";
echo '             + (d.sem_email1 ? \'<div><span class="lbl">SEM:</span> <span class="val">\' +' .
    ' esc(d.sem_email1) + \'</span> <span class="dim">(\' + esc(d.sem_status1) + \')</span></div>\'' .
    ' : \'<div class="dim">Not linked in SEM</div>\')' . "\n";
echo '             + \'</div>\';' . "\n";
echo '      var a2 = \'<div class="sem-dq-account">\'' . "\n";
echo '             + \'<div><span class="lbl">User&nbsp;ID:</span> <span class="val">\' + d.userid2 + \'</span></div>\'' . "\n";
echo '             + \'<div><span class="lbl">Username:</span> <span class="val">\' + esc(d.username2) + \'</span></div>\'' . "\n";
echo '             + \'<div><span class="lbl">Email:</span> <span class="val">\' + esc(d.email2) + \'</span></div>\'' . "\n";
echo '             + \'<div><span class="lbl">Last&nbsp;access:</span> <span class="val">\' +' .
    ' esc(d.lastaccess2) + \'</span></div>\'' . "\n";
echo '             + (d.sem_email2 ? \'<div><span class="lbl">SEM:</span> <span class="val">\' +' .
    ' esc(d.sem_email2) + \'</span> <span class="dim">(\' + esc(d.sem_status2) + \')</span></div>\'' .
    ' : \'<div class="dim">Not linked in SEM</div>\')' . "\n";
echo '             + \'</div>\';' . "\n";
echo '      html += \'<tr><td><strong>\' + esc(d.name) + \'</strong></td><td>\' + a1 + \'</td><td>\' + a2 + \'</td></tr>\';' . "\n";
echo '    });' . "\n";
echo '    html += \'</tbody></table>\';' . "\n";
echo '    html += \'<p style="margin:.6rem 0 0;font-size:.78rem;color:#64748b;">Resolve by deleting the unused' .
    ' account in Moodle Site Admin → Users → Browse list of users. Keep the one with recent' .
    ' last-access or the active SEM email.</p>\';' . "\n";
echo '  }' . "\n";
echo '  html += \'</div>\';' . "\n";
echo '  html += \'<hr class="sem-dq-divider">\';' . "\n";
echo '  // ---- 2. Multiple SEM records per user -------------------------' . "\n";
echo '  html += \'<div class="sem-dq-section">\';' . "\n";
echo '  html += \'<p class="sem-dq-title">\' + dqBadge(data.multi.length) + \' Students with Multiple Email Records</p>\';' . "\n";
echo '  if (data.multi.length === 0) {' . "\n";
echo '    html += \'<div class="sem-dq-none">No users have multiple SEM records.</div>\';' . "\n";
echo '  } else {' . "\n";
echo '    html += \'<table' .
    ' class="sem-dq-table"><thead><tr><th>Name</th><th>Username</th><th>Records</th><th>Emails</th></tr></thead><tbody>\';' . "\n";
echo '    data.multi.forEach(function (m) {' . "\n";
echo '      html += \'<tr><td>\' + esc(m.name) + \'</td><td>\' + esc(m.username) + \'</td>\'' . "\n";
echo '            + \'<td><span class="sem-dq-warn">\' + m.count + \'</span></td>\'' . "\n";
echo '            + \'<td style="font-size:.76rem">\' + esc(m.sem_emails) + \'</td></tr>\';' . "\n";
echo '    });' . "\n";
echo '    html += \'</tbody></table>\';' . "\n";
echo '  }' . "\n";
echo '  html += \'</div>\';' . "\n";
echo '  html += \'<hr class="sem-dq-divider">\';' . "\n";
echo '  // ---- 3. Orphaned SEM records ----------------------------------' . "\n";
echo '  html += \'<div class="sem-dq-section">\';' . "\n";
echo '  html += \'<p class="sem-dq-title">\' + dqBadge(data.orphans.length) + \' Orphaned Email Records <small' .
    ' style="font-weight:400;color:#64748b;font-size:.78rem;">(Moodle user deleted)</small></p>\';' . "\n";
echo '  if (data.orphans.length === 0) {' . "\n";
echo '    html += \'<div class="sem-dq-none">No orphaned records.</div>\';' . "\n";
echo '  } else {' . "\n";
echo '    html += \'<table class="sem-dq-table"><thead><tr><th>Record ID</th><th>Moodle User ID</th><th>cPanel' .
    ' Email</th><th>Status</th></tr></thead><tbody>\';' . "\n";
echo '    data.orphans.forEach(function (o) {' . "\n";
echo '      html += \'<tr><td>\' + o.record_id + \'</td><td>\' + o.userid + \'</td><td>\' + esc(o.sem_email) +' .
    ' \'</td><td>\' + esc(o.status) + \'</td></tr>\';' . "\n";
echo '    });' . "\n";
echo '    html += \'</tbody></table>\';' . "\n";
echo '    html += \'<p style="margin:.6rem 0 0;font-size:.78rem;color:#64748b;">These cPanel accounts no longer' .
    ' have a Moodle user. Archive or delete the cPanel mailbox if no longer needed, then these' .
    ' records will clean up on next import.</p>\';' . "\n";
echo '  }' . "\n";
echo '  html += \'</div>\';' . "\n";
echo '  html += \'<hr class="sem-dq-divider">\';' . "\n";
echo '  // ---- 4. Suspended Moodle / Active cPanel ----------------------' . "\n";
echo '  html += \'<div class="sem-dq-section">\';' . "\n";
echo '  html += \'<p class="sem-dq-title">\' + dqBadge(data.mismatches.length) + \' Suspended in Moodle but' .
    ' cPanel Still Active</p>\';' . "\n";
echo '  if (data.mismatches.length === 0) {' . "\n";
echo '    html += \'<div class="sem-dq-none">No mismatches found.</div>\';' . "\n";
echo '  } else {' . "\n";
echo '    html += \'<table class="sem-dq-table"><thead><tr><th>Name</th><th>Username</th><th>cPanel' .
    ' Email</th></tr></thead><tbody>\';' . "\n";
echo '    data.mismatches.forEach(function (m) {' . "\n";
echo '      html += \'<tr><td>\' + esc(m.name) + \'</td><td>\' + esc(m.username) + \'</td><td>\' +' .
    ' esc(m.sem_email) + \'</td></tr>\';' . "\n";
echo '    });' . "\n";
echo '    html += \'</tbody></table>\';' . "\n";
echo '    html += \'<p style="margin:.6rem 0 0;font-size:.78rem;color:#64748b;">Click "Suspend Leavers" on the' .
    ' dashboard toolbar to fix all these in one go.</p>\';' . "\n";
echo '  }' . "\n";
echo '  html += \'</div>\';' . "\n";
echo '  // ---- 5. Student reading a different mailbox ---------------------' . "\n";
echo '  var splits = data.splits || [];' . "\n";
echo '  html += \'<div class="sem-dq-section">\';' . "\n";
echo '  html += \'<p class="sem-dq-title">\' + dqBadge(splits.length) + \' Student Reading a Different Mailbox</p>\';' . "\n";
echo '  if (splits.length === 0) {' . "\n";
echo '    html += \'<div class="sem-dq-none">No split mailboxes found.</div>\';' . "\n";
echo '  } else {' . "\n";
echo '    html += \'<table class="sem-dq-table"><thead><tr><th>Name</th><th>Username</th>\'' . "\n";
echo '      + \'<th>Moodle mails this address</th><th>Plugin opens this mailbox</th></tr></thead><tbody>\';' . "\n";
echo '    splits.forEach(function (sp) {' . "\n";
echo '      html += \'<tr><td>\' + esc(sp.name) + \'</td><td>\' + esc(sp.username) + \'</td>\'' . "\n";
echo '        + \'<td>\' + esc(sp.moodle_email) + \'</td>\'' . "\n";
echo '        + \'<td class="sem-dq-warn">\' + esc(sp.sem_email) + \'</td></tr>\';' . "\n";
echo '    });' . "\n";
echo '    html += \'</tbody></table>\';' . "\n";
echo '    html += \'<p style="margin:.6rem 0 0;font-size:.78rem;color:#64748b;">\'' . "\n";
echo '      + \'These students have two mailboxes. Moodle sends their mail to the first address, \'' . "\n";
echo '      + \'but the mailbox in Moodle signs in to the second, so they never see it. \'' . "\n";
echo '      + \'Use <strong>Relink</strong> on the student row to choose which mailbox to keep.</p>\';' . "\n";
echo '  }' . "\n";
echo '  html += \'</div>\';' . "\n";
echo '  document.getElementById(\'sem-dq-body\').innerHTML = html;' . "\n";
echo '}' . "\n";
echo '</script>' . "\n";

echo $OUTPUT->footer();
