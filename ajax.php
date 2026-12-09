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
 * AJAX handler for the Student Email Manager admin dashboard.
 *
 * All requests require the local/studentemail:manage capability and a
 * valid Moodle session key (sesskey).
 *
 * Actions:
 *   create_email         — provision one student's email
 *   suspend_email        — suspend one student's email
 *   restore_email        — restore one student's email
 *   archive_email        — archive one student's email
 *   reset_password       — generate new password for one student
 *   create_missing       — bulk create all missing accounts
 *   suspend_leavers      — bulk suspend accounts for suspended users
 *   get_accounts         — paginated/filtered student list (JSON)
 *   get_stats            — dashboard stats
 *   test_connection      — verify cPanel connectivity
 *   download_report      — not handled here; see dashboard.php download link
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/local/studentemail/classes/cpanel_api.php');
require_once($CFG->dirroot . '/local/studentemail/classes/email_manager.php');

use local_studentemail\email_manager;

require_login();
require_sesskey();

$systemcontext = context_system::instance();
require_capability('local/studentemail:manage', $systemcontext);

// Close session early so admin actions don't block the browser.
\core\session\manager::write_close();

header('Content-Type: application/json');

$action = required_param('action', PARAM_ALPHANUMEXT);

$manager = new email_manager();

// Demo mode: the built-in demo mail server answers the SMTP and IMAP tests.
if (\local_studentemail\local\demo_server::is_enabled() && in_array($action, ['test_smtp', 'test_imap', 'test_imap_student'])) {
    if ($action === 'test_smtp') {
        echo json_encode(['success' => true, 'message' => get_string('demo_testsmtp', 'local_studentemail')]);
        exit;
    }
    if ($action === 'test_imap_student') {
        $demoaccount = $DB->get_record('local_studentemail_accounts', ['userid' => required_param('userid', PARAM_INT)]);
    } else {
        $demoaccount = $DB->get_record_select('local_studentemail_accounts', "status = 'active'", [], '*', IGNORE_MULTIPLE);
    }
    if (!$demoaccount) {
        echo json_encode(['success' => false, 'message' => get_string('demo_noaccounts', 'local_studentemail')]);
        exit;
    }
    $demopass = $manager->decrypt_password((string)$demoaccount->emailpassword);
    $democonnected = \local_studentemail\local\demo_server::check_password($demoaccount->email, $demopass);
    $demofolders = [];
    foreach (\local_studentemail\local\demo_server::folder_counts($demoaccount->email) as $folder => $count) {
        $demofolders[] = ['folder' => $folder, 'count' => $count];
    }
    $demoprobe = [
        'connected'   => $democonnected,
        'error'       => $democonnected ? '' : get_string('demo_loginfailed', 'local_studentemail'),
        'username'    => $demoaccount->email,
        'spec'        => 'demo',
        'inbox_count' => $demofolders[0]['count'],
        'folders'     => $democonnected ? $demofolders : [],
    ];
    $demomessage = get_string($democonnected ? 'demo_testimap' : 'demo_loginfailed', 'local_studentemail');
    echo json_encode([
        'success'    => $democonnected,
        'email'      => $demoaccount->email,
        'imap_host'  => get_string('demo_servername', 'local_studentemail'),
        'imap_port'  => '-',
        'imap_flags' => '',
        'strip_now'  => false,
        'label_a'    => get_string('demo_servername', 'local_studentemail'),
        'label_b'    => get_string('demo_servername', 'local_studentemail'),
        'result_a'   => $demoprobe,
        'result_b'   => $demoprobe,
        'fix'        => $demomessage,
        'message'    => $demomessage,
    ]);
    exit;
}

try {
    switch ($action) {
        // -----------------------------------------------------------
        case 'create_email':
            $userid = required_param('userid', PARAM_INT);
            $user   = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
            $result = $manager->create_email($user);
            echo json_encode($result);
            break;

        // -----------------------------------------------------------
        case 'suspend_email':
            $userid = required_param('userid', PARAM_INT);
            echo json_encode($manager->suspend_email($userid));
            break;

        // -----------------------------------------------------------
        case 'restore_email':
            $userid = required_param('userid', PARAM_INT);
            echo json_encode($manager->restore_email($userid));
            break;

        // -----------------------------------------------------------
        case 'archive_email':
            $userid = required_param('userid', PARAM_INT);
            echo json_encode($manager->archive_email($userid));
            break;

        // -----------------------------------------------------------
        case 'reset_password':
            $userid = required_param('userid', PARAM_INT);
            echo json_encode($manager->reset_password($userid));
            break;

        // -----------------------------------------------------------
        case 'resend_welcome':
            $userid = required_param('userid', PARAM_INT);
            echo json_encode($manager->resend_welcome($userid));
            break;

        // -----------------------------------------------------------
        case 'import_existing':
            echo json_encode($manager->import_existing());
            break;

        // -----------------------------------------------------------
        case 'link_account':
            $userid = required_param('userid', PARAM_INT);
            $email  = required_param('email', PARAM_EMAIL);
            echo json_encode($manager->link_account($userid, $email));
            break;

        // -----------------------------------------------------------
        // Remove the plugin's link to a mailbox without touching the mailbox
        // itself, so a student linked to the wrong address can be repointed.
        case 'unlink_account':
            $userid = required_param('userid', PARAM_INT);
            echo json_encode($manager->unlink_account($userid));
            break;

        // -----------------------------------------------------------
        case 'create_missing':
            echo json_encode($manager->create_missing());
            break;

        // -----------------------------------------------------------
        case 'suspend_leavers':
            echo json_encode($manager->suspend_leavers());
            break;

        // -----------------------------------------------------------
        case 'get_accounts':
            $search  = optional_param('search', '', PARAM_TEXT);
            $filter  = optional_param('filter', 'all', PARAM_ALPHANUMEXT);
            $page    = optional_param('page', 0, PARAM_INT);
            $perpage = optional_param('perpage', 50, PARAM_INT);

            $data = $manager->get_accounts($search, $filter, $page, $perpage);

            // Add full name + formatted date for JS rendering.
            foreach ($data['records'] as &$row) {
                $row->fullname     = trim($row->firstname . ' ' . $row->lastname);
                $row->email_date   = !empty($row->email_created) ? date('d M Y', $row->email_created) : '';
                $row->status_label = $row->status ?: 'none';
            }
            unset($row);

            echo json_encode(['success' => true, 'data' => $data]);
            break;

        // -----------------------------------------------------------
        case 'get_stats':
            echo json_encode(['success' => true, 'stats' => $manager->get_stats()]);
            break;

        // -----------------------------------------------------------
        case 'get_data_quality':
            echo json_encode($manager->get_data_quality());
            break;

        // -----------------------------------------------------------
        // Diagnostic: shows raw cPanel API response + candidate matching
        // for the first 5 unlinked Moodle users. Admin-only debug tool.
        case 'diagnose_import':
            $apidiag = new \local_studentemail\cpanel_api();
            $diag     = $apidiag->diagnose_list_accounts();

            // Also grab first 5 unlinked Moodle users + their candidates.
            $unlinked = $DB->get_records_sql(
                "SELECT u.id, u.username, u.firstname, u.lastname, u.email AS moodle_email
                 FROM   {user} u
                 LEFT JOIN {local_studentemail_accounts} sea ON sea.userid = u.id
                 WHERE  u.deleted = 0 AND u.id > 1 AND sea.id IS NULL
                 ORDER BY u.id
                 LIMIT 5"
            );

            $usersamples = [];
            foreach ($unlinked as $u) {
                $candidates = [];
                if (!empty($u->username)) {
                    if (strpos($u->username, '@') !== false) {
                        $candidates[] = strtolower(substr($u->username, 0, strpos($u->username, '@')));
                    }
                    $san = strtolower(preg_replace('/[^a-z0-9._-]/i', '', $u->username));
                    if ($san !== '' && !in_array($san, $candidates)) {
                        $candidates[] = $san;
                    }
                }
                if (!empty($u->idnumber ?? '')) {
                    $candidates[] = strtolower(preg_replace('/[^a-z0-9._-]/i', '', $u->idnumber));
                }
                $first = strtolower(preg_replace('/[^a-z]/i', '', $u->firstname));
                $last  = strtolower(preg_replace('/[^a-z]/i', '', $u->lastname));
                if (strlen($first . $last) > 1) {
                    $candidates[] = $first . '.' . $last;
                }
                $usersamples[] = [
                    'userid'       => $u->id,
                    'username'     => $u->username,
                    'moodle_email' => $u->moodle_email,
                    'candidates'   => array_values(array_unique(array_filter($candidates))),
                ];
            }

            $diag['unlinked_samples'] = $usersamples;
            $diag['unlinked_total']   = (int)$DB->count_records_sql(
                "SELECT COUNT(*) FROM {user} u
                 LEFT JOIN {local_studentemail_accounts} sea ON sea.userid = u.id
                 WHERE u.deleted = 0 AND u.id > 1 AND sea.id IS NULL"
            );

            // SQL: emails already claimed by multiple userids (violates email_idx UNIQUE).
            $emaildups = $DB->get_records_sql(
                "SELECT email, COUNT(*) AS cnt, " . $DB->sql_group_concat('userid', ', ', 'userid') . " AS userids
                 FROM   {local_studentemail_accounts}
                 WHERE  email IS NOT NULL AND email != ''
                 GROUP BY email
                 HAVING COUNT(*) > 1"
            );
            $diag['sql_email_duplicates'] = array_values($emaildups);

            // SQL: Moodle users with identical firstname+lastname (same firstname.lastname candidate → collision risk).
            // A recordset: first names alone are not unique keys.
            $namedupset = $DB->get_recordset_sql(
                "SELECT u.firstname, u.lastname, COUNT(*) AS cnt,
                        " . $DB->sql_group_concat('u.id', ', ', 'u.id') . " AS userids,
                        " . $DB->sql_group_concat('u.username', ', ', 'u.id') . " AS usernames
                 FROM   {user} u
                 LEFT JOIN {local_studentemail_accounts} sea ON sea.userid = u.id
                 WHERE  u.deleted = 0 AND u.id > 1 AND sea.id IS NULL
                 GROUP BY u.firstname, u.lastname
                 HAVING COUNT(*) > 1
                 ORDER BY COUNT(*) DESC",
                [],
                0,
                20
            );
            $namedups = [];
            foreach ($namedupset as $namedup) {
                $namedups[] = $namedup;
            }
            $namedupset->close();
            $diag['sql_name_duplicates'] = $namedups;

            // SQL: emails in local_studentemail_accounts that DO NOT exist in cPanel
            // (orphaned records — cPanel mailbox was deleted but plugin record remains).
            $diag['sql_total_linked'] = (int)$DB->count_records('local_studentemail_accounts');

            // SQL: status breakdown of currently linked accounts.
            $statusrows = $DB->get_records_sql(
                "SELECT status, COUNT(*) AS cnt FROM {local_studentemail_accounts} GROUP BY status"
            );
            $diag['sql_status_breakdown'] = array_values($statusrows);

            echo json_encode($diag);
            break;

        // -----------------------------------------------------------
        // Dry-run import: shows ALL remaining unlinked users, their candidates,
        // whether they matched a cPanel account, and why they didn't if not.
        // No DB writes — admin-only diagnostic tool.
        case 'dry_run_import':
            $dryapi      = new \local_studentemail\cpanel_api();
            $dryresult   = $dryapi->list_accounts();
            if (!$dryresult['success']) {
                echo json_encode(['success' => false, 'message' => $dryresult['message']]);
                break;
            }
            $drydomain = strtolower(trim(\local_studentemail\local\demo_server::site_domain()));
            $drymap    = [];
            foreach (($dryresult['accounts'] ?? []) as $acct) {
                $acct = (array)$acct;
                $raw  = strtolower(trim($acct['login'] ?? ''));
                $lp   = strpos($raw, '@') !== false ? substr($raw, 0, strpos($raw, '@')) : $raw;
                if (empty($lp)) {
                    $raw = strtolower(trim($acct['user'] ?? ''));
                    $lp  = strpos($raw, '@') !== false ? substr($raw, 0, strpos($raw, '@')) : $raw;
                }
                if (empty($lp) && !empty($acct['email'])) {
                    $raw = strtolower(trim($acct['email']));
                    $lp  = strpos($raw, '@') !== false ? substr($raw, 0, strpos($raw, '@')) : $raw;
                }
                if (!empty($lp)) {
                    $drymap[$lp] = $lp . '@' . $drydomain;
                }
            }

            $fmt = get_config('local_studentemail', 'email_format') ?: 'autonumber';

            $dryunlinked = $DB->get_records_sql(
                "SELECT u.id, u.username, u.firstname, u.lastname, u.email AS moodle_email, u.idnumber
                 FROM   {user} u
                 LEFT JOIN {local_studentemail_accounts} sea ON sea.userid = u.id
                 WHERE  u.deleted = 0 AND u.id > 1 AND sea.id IS NULL
                 ORDER BY u.lastname, u.firstname, u.id"
            );

            $dryrows    = [];
            $matchedct  = 0;
            $nomatchct = 0;
            foreach ($dryunlinked as $u) {
                $candidates = [];
                if (!empty($u->username)) {
                    if (strpos($u->username, '@') !== false) {
                        $candidates[] = strtolower(substr($u->username, 0, strpos($u->username, '@')));
                    }
                    $san = strtolower(preg_replace('/[^a-z0-9._-]/i', '', $u->username));
                    if ($san !== '' && !in_array($san, $candidates)) {
                        $candidates[] = $san;
                    }
                }
                if (!empty($u->idnumber)) {
                    $candidates[] = strtolower(preg_replace('/[^a-z0-9._-]/i', '', $u->idnumber));
                }
                if ($fmt !== 'autonumber') {
                    if ($fmt === 'username' && !empty($u->username)) {
                        $candidates[] = strtolower(preg_replace('/[^a-z0-9._-]/i', '', $u->username));
                    } else if ($fmt === 'idnumber' && !empty($u->idnumber)) {
                        $candidates[] = strtolower(preg_replace('/[^a-z0-9._-]/i', '', $u->idnumber));
                    } else if ($fmt === 'firstlast') {
                        $first = strtolower(preg_replace('/[^a-z]/i', '', $u->firstname));
                        $last  = strtolower(preg_replace('/[^a-z]/i', '', $u->lastname));
                        $candidates[] = $first . '.' . $last;
                    }
                }
                $first = strtolower(preg_replace('/[^a-z]/i', '', $u->firstname));
                $last  = strtolower(preg_replace('/[^a-z]/i', '', $u->lastname));
                if (strlen($first . $last) > 1) {
                    $candidates[] = $first . '.' . $last;
                }
                $candidates = array_values(array_unique(array_filter($candidates)));

                $matchedemail = null;
                $matchedby    = null;
                foreach ($candidates as $c) {
                    if (isset($drymap[$c])) {
                        $matchedemail = $drymap[$c];
                        $matchedby    = $c;
                        break;
                    }
                }

                if ($matchedemail) {
                    $matchedct++;
                } else {
                    $nomatchct++;
                }

                $dryrows[] = [
                    'userid'        => (int)$u->id,
                    'username'      => $u->username,
                    'fullname'      => trim($u->firstname . ' ' . $u->lastname),
                    'moodle_email'  => $u->moodle_email,
                    'candidates'    => $candidates,
                    'matched_email' => $matchedemail,
                    'matched_by'    => $matchedby,
                ];
            }

            echo json_encode([
                'success'       => true,
                'cpanel_count'  => count($drymap),
                'unlinked_total' => count($dryrows),
                'would_match'   => $matchedct,
                'no_match'      => $nomatchct,
                'rows'          => $dryrows,
            ]);
            break;

        // -----------------------------------------------------------
        case 'list_cpanel_accounts':
            $api = new \local_studentemail\cpanel_api();
            $result = $api->list_accounts();
            if (!$result['success']) {
                echo json_encode($result);
                break;
            }
            // Build a flat list of emails from cPanel.
            $cpanelemails = [];
            foreach (($result['accounts'] ?? []) as $acct) {
                $email = '';
                if (!empty($acct['email'])) {
                    $email = $acct['email'];
                } else if (!empty($acct['login']) && !empty($acct['domain'])) {
                    $email = $acct['login'] . '@' . $acct['domain'];
                } else if (!empty($acct['user']) && !empty($acct['domain'])) {
                    $email = $acct['user'] . '@' . $acct['domain'];
                }
                if (!empty($email) && strpos($email, '@') !== false) {
                    $cpanelemails[] = strtolower(trim($email));
                }
            }
            $cpanelemails = array_unique($cpanelemails);
            sort($cpanelemails);
            // Remove already-linked emails so only unlinked ones appear.
            if (!empty($cpanelemails)) {
                [$insql, $inparams] = $DB->get_in_or_equal($cpanelemails, SQL_PARAMS_NAMED);
                $linked = $DB->get_fieldset_select(
                    'local_studentemail_accounts',
                    'email',
                    "LOWER(email) $insql",
                    $inparams
                );
                $linked = array_map('strtolower', $linked);
                $cpanelemails = array_values(array_filter($cpanelemails, function ($e) use ($linked) {
                    return !in_array($e, $linked, true);
                }));
            }
            // When a student is named, return a richer option list so the
            // administrator can choose between the mailbox already linked to
            // them and the one matching their Moodle identity. Mailboxes
            // belonging to other students are still excluded.
            $foruserid = optional_param('userid', 0, PARAM_INT);
            $options   = [];
            if ($foruserid > 0) {
                $current = '';
                $currentrow = $DB->get_record(
                    'local_studentemail_accounts',
                    ['userid' => $foruserid],
                    'email'
                );
                if ($currentrow && !empty($currentrow->email)) {
                    $current = strtolower(trim($currentrow->email));
                }

                $moodleuser = $DB->get_record('user', ['id' => $foruserid]);
                $profile    = $moodleuser ? strtolower(trim($moodleuser->email)) : '';

                // Every mailbox claimed by a different student.
                $claimed = [];
                $claimrows = $DB->get_records('local_studentemail_accounts', null, '', 'userid, email');
                foreach ($claimrows as $claimrow) {
                    if (!empty($claimrow->email) && (int)$claimrow->userid !== $foruserid) {
                        $claimed[strtolower($claimrow->email)] = true;
                    }
                }

                $choices = $cpanelemails;
                if ($current !== '' && !in_array($current, $choices, true)) {
                    $choices[] = $current;
                }
                sort($choices);

                foreach ($choices as $choice) {
                    if (isset($claimed[$choice])) {
                        continue;
                    }
                    $options[] = [
                        'email'       => $choice,
                        'current'     => ($choice === $current),
                        'recommended' => ($profile !== '' && $choice === $profile),
                    ];
                }

                // Recommended first, then the one currently linked.
                usort($options, function ($x, $y) {
                    if ($x['recommended'] !== $y['recommended']) {
                        return $x['recommended'] ? -1 : 1;
                    }
                    if ($x['current'] !== $y['current']) {
                        return $x['current'] ? -1 : 1;
                    }
                    return strcmp($x['email'], $y['email']);
                });
            }

            echo json_encode([
                'success'  => true,
                'accounts' => $cpanelemails,
                'options'  => $options,
            ]);
            break;

        // -----------------------------------------------------------
        case 'test_connection':
            $api    = new \local_studentemail\cpanel_api();
            $result = $api->test_connection();
            echo json_encode($result);
            break;

        // -----------------------------------------------------------
        case 'test_smtp':
            require_once($CFG->dirroot . '/lib/phpmailer/moodle_phpmailer.php');
            require_once($CFG->dirroot . '/local/studentemail/classes/email_manager.php');

            $smtphost = trim(get_config('local_studentemail', 'smtp_host') ?? '');
            $smtpport = (int)(get_config('local_studentemail', 'smtp_port') ?? 587);
            $smtpenc  = get_config('local_studentemail', 'smtp_encryption') ?: 'tls';

            if (empty($smtphost)) {
                echo json_encode(['success' => false, 'message' => 'SMTP host is not configured. Go to Settings' .
                    ' and enter your SMTP server hostname.']);
                break;
            }

            // Grab one active account to use as auth credentials.
            $accountrow = $DB->get_record_select(
                'local_studentemail_accounts',
                "status = 'active'",
                [],
                'id, email, emailpassword',
                IGNORE_MULTIPLE
            );

            if (!$accountrow) {
                echo json_encode(['success' => false, 'message' => 'No active student email accounts found.' .
                    ' Create or link at least one account before testing SMTP.']);
                break;
            }

            $mgrtest = new email_manager();
            $smtpuser = $accountrow->email;
            $smtppass = $mgrtest->decrypt_password($accountrow->emailpassword);

            $mail = new \moodle_phpmailer();
            $mail->isSMTP();
            $mail->Host      = $smtphost;
            $mail->Port      = $smtpport;
            $mail->SMTPAuth  = true;
            $mail->Username  = $smtpuser;
            $mail->Password  = $smtppass;
            $mail->Timeout   = 10;

            switch ($smtpenc) {
                case 'ssl':
                    $mail->SMTPSecure  = 'ssl';
                    break;
                case 'tls':
                    $mail->SMTPSecure  = 'tls';
                    break;
                default:
                    $mail->SMTPSecure  = '';
                    $mail->SMTPAutoTLS = false;
            }

            if (!empty(get_config('auth_studentemail', 'imap_novalidate'))) {
                $mail->SMTPOptions = [
                    'ssl' => [
                        'verify_peer'       => false,
                        'verify_peer_name'  => false,
                        'allow_self_signed' => true,
                    ],
                ];
            }

            $ok = @$mail->smtpConnect();
            if ($ok) {
                $mail->smtpClose();
                echo json_encode([
                    'success' => true,
                    'message' => "SMTP connection successful! Connected to {$smtphost}:{$smtpport} using "
                        . strtoupper($smtpenc ?: 'plain') .
                        " encryption and authenticated as {$smtpuser}.",
                ]);
            } else {
                $err = $mail->ErrorInfo ?: 'Connection refused or authentication failed.';
                echo json_encode([
                    'success' => false,
                    'message' => "SMTP connection failed: {$err}",
                ]);
            }
            break;

        // -----------------------------------------------------------
        case 'fix_missing_passwords':
            // Reset cPanel passwords for all active accounts that have no stored password.
            // Safe to run multiple times — only touches accounts where emailpassword is empty/null.
            $missing = $DB->get_records_select(
                'local_studentemail_accounts',
                "status = 'active' AND (emailpassword IS NULL OR emailpassword = '')",
                [],
                '',
                'id, userid, email, emailpassword'
            );

            if (empty($missing)) {
                echo json_encode(['success' => true, 'message' => 'All active accounts already have a stored' .
                    ' password. Nothing to fix.', 'fixed' => 0, 'errors' => 0]);
                break;
            }

            $fixed  = 0;
            $errors = 0;
            $errordetails = [];

            foreach ($missing as $row) {
                $result = $manager->reset_password((int)$row->userid);
                if ($result['success']) {
                    $fixed++;
                } else {
                    $errors++;
                    $errordetails[] = $row->email . ': ' . ($result['message'] ?? 'unknown error');
                }
            }

            $msg = "Fixed {$fixed} account(s).";
            if ($errors > 0) {
                $msg .= " {$errors} failed: " . implode('; ', array_slice($errordetails, 0, 5));
            }
            echo json_encode(['success' => true, 'message' => $msg, 'fixed' => $fixed, 'errors' => $errors]);
            break;

        // -----------------------------------------------------------
        case 'bulk_reset_all_passwords':
            // Reset cPanel passwords for ALL active accounts — not just missing ones.
            // Useful after bulk-linking via "Link Existing" where passwords are "managed externally".
            $allactive = $DB->get_records_select(
                'local_studentemail_accounts',
                "status = 'active'",
                [],
                '',
                'id, userid, email'
            );

            if (empty($allactive)) {
                echo json_encode(['success' => true, 'message' => 'No active accounts found.', 'fixed' => 0, 'errors' => 0]);
                break;
            }

            $fixed  = 0;
            $errors = 0;
            $errordetails = [];

            foreach ($allactive as $row) {
                $result = $manager->reset_password((int)$row->userid);
                if ($result['success']) {
                    $fixed++;
                } else {
                    $errors++;
                    $errordetails[] = $row->email . ': ' . ($result['message'] ?? 'unknown error');
                }
            }

            $msg = "Reset passwords for {$fixed} account(s).";
            if ($errors > 0) {
                $msg .= " {$errors} failed: " . implode('; ', array_slice($errordetails, 0, 5));
            }
            echo json_encode(['success' => true, 'message' => $msg, 'fixed' => $fixed, 'errors' => $errors]);
            break;

        // -----------------------------------------------------------
        case 'test_imap':
        case 'test_imap_student':
            require_once($CFG->dirroot . '/local/studentemail/classes/email_manager.php');
            require_once($CFG->dirroot . '/local/studentemail/classes/imap_client.php');

            // Resolve IMAP settings (auth_studentemail preferred, fallback to local_studentemail).
            $imaphost = trim(get_config('auth_studentemail', 'imap_host') ?? '');
            if (empty($imaphost)) {
                $imaphost = trim(get_config('local_studentemail', 'imap_host') ?? '');
            }
            if (strpos($imaphost, ',') !== false) {
                $imaphost = trim(explode(',', $imaphost)[0]);
            }

            if (empty($imaphost)) {
                echo json_encode(['success' => false, 'message' => 'IMAP host is not configured. Go to Settings.']);
                break;
            }

            $imapport  = (int)(get_config('auth_studentemail', 'imap_port') ?: get_config(
                'local_studentemail',
                'imap_port'
            ) ?: 993);
            $imaptype  = get_config('auth_studentemail', 'imap_type') ?: (get_config('local_studentemail', 'imap_type') ?: 'imap');
            $imapenc   = get_config(
                'auth_studentemail',
                'imap_encryption'
            ) ?: (get_config('local_studentemail', 'imap_encryption') ?: 'ssl');
            $novalidate = !empty(get_config('auth_studentemail', 'imap_novalidate'))
                || !empty(get_config('local_studentemail', 'imap_novalidate'));
            $stripnow  = !empty(get_config('auth_studentemail', 'strip_domain'))
                || !empty(get_config('local_studentemail', 'imap_strip_domain'));

            $imapflags    = '/' . $imaptype;
            if ($imapenc === 'ssl') {
                $imapflags .= '/ssl';
            } else if ($imapenc === 'tls') {
                $imapflags .= '/tls';
            }
            if ($novalidate) {
                $imapflags .= '/novalidate-cert';
            }

            $serverprefix = '{' . $imaphost . ':' . $imapport . $imapflags . '}';

            // Resolve which account to test.
            $mgrimap = new email_manager();

            if ($action === 'test_imap_student') {
                $testuserid  = required_param('userid', PARAM_INT);
                $imapaccount = $DB->get_record(
                    'local_studentemail_accounts',
                    ['userid' => $testuserid],
                    'id, userid, email, emailpassword, status'
                );
                if (!$imapaccount) {
                    echo json_encode(['success' => false, 'message' => 'No email account record found for this student.']);
                    break;
                }
            } else {
                $imapaccount = $DB->get_record_select(
                    'local_studentemail_accounts',
                    "status = 'active' AND emailpassword IS NOT NULL AND emailpassword != ''",
                    [],
                    'id, userid, email, emailpassword, status',
                    IGNORE_MULTIPLE
                );
                if (!$imapaccount) {
                    echo json_encode(['success' => false, 'message' =>
                        'No active accounts with stored passwords. Reset PW on at least one student first.']);
                    break;
                }
            }

            $imapemail = $imapaccount->email;
            $imappass  = $mgrimap->decrypt_password($imapaccount->emailpassword);

            if (empty($imappass)) {
                echo json_encode(['success' => false, 'message' => 'Cannot decrypt stored password for ' . s($imapemail) .
                    '. Click Reset PW on this student first.']);
                break;
            }

            // Helper: open IMAP with a given username, list all folders + counts.
            $probe = function (string $username) use ($serverprefix, $imappass): array {
                $spec   = $serverprefix . 'INBOX';
                imap_errors(); // Clear prior error stack.
                $stream = @imap_open($spec, $username, $imappass, 0, 2, ['DISABLE_AUTHENTICATOR' => 'GSSAPI']);

                if (!$stream) {
                    $err = '';
                    $errs = imap_errors();
                    if (is_array($errs)) {
                        $err = implode(' | ', $errs);
                    }
                    if (empty($err)) {
                        $err = imap_last_error() ?: 'Connection refused or authentication failed';
                    }
                    return ['connected' => false, 'error' => $err, 'username' => $username,
                            'spec' => $spec, 'inbox_count' => 0, 'folders' => []];
                }

                $inboxcount = imap_num_msg($stream);
                $rawfolders = @imap_list($stream, $serverprefix, '*') ?: [];
                $folders = [];
                foreach ($rawfolders as $fraw) {
                    $fname = str_replace($serverprefix, '', $fraw);
                    if (function_exists('mb_convert_encoding')) {
                        $fname = @mb_convert_encoding($fname, 'UTF-8', 'UTF7-IMAP') ?: $fname;
                    }
                    $reopened = @imap_reopen($stream, $fraw);
                    $fcount   = $reopened ? imap_num_msg($stream) : -1;
                    $folders[] = ['folder' => $fname, 'count' => $fcount];
                }
                @imap_reopen($stream, $serverprefix . 'INBOX');
                @imap_close($stream);

                return ['connected' => true, 'error' => '', 'username' => $username,
                        'spec' => $spec, 'inbox_count' => $inboxcount, 'folders' => $folders];
            };

            // Probe with current setting, then with the opposite.
            $userfull  = $imapemail;
            $userlocal = preg_replace('/@.+$/', '', $imapemail);

            $usernamea = $stripnow ? $userlocal : $userfull;
            $usernameb = $stripnow ? $userfull : $userlocal;
            $labela    = $stripnow ? 'strip_domain=ON (localpart only — CURRENT)' : 'strip_domain=OFF (full email — CURRENT)';
            $labelb    = $stripnow ? 'strip_domain=OFF (full email — OPPOSITE)' : 'strip_domain=ON (localpart only — OPPOSITE)';

            $resulta = $probe($usernamea);
            $resultb = $probe($usernameb);

            // Build recommendation.
            $fix = '';
            $overallsuccess = false;

            $inboxa  = $resulta['connected'] ? $resulta['inbox_count'] : -1;
            $inboxb  = $resultb['connected'] ? $resultb['inbox_count'] : -1;
            $totala  = $resulta['connected'] ? array_sum(array_column($resulta['folders'], 'count')) : -1;
            $totalb  = $resultb['connected'] ? array_sum(array_column($resultb['folders'], 'count')) : -1;

            if (!$resulta['connected'] && !$resultb['connected']) {
                $fix = 'BOTH username formats fail to authenticate. The problem is not the username format —' .
                    ' check: (1) IMAP host is exactly right, (2) port ' . $imapport . ' + ' . strtoupper($imapenc) .
                        ' is correct, (3) click Reset PW on this student then test again.';
            } else if ($inboxa > 0) {
                $fix = 'Current setting is correct — INBOX has ' . $inboxa .
                    ' message(s) with the current username format. If Moodle still shows empty, click Reset PW on' .
                    ' this student to refresh the stored password.';
                $overallsuccess = true;
            } else if ($inboxa === 0 && $inboxb > 0) {
                $fix = 'FIX: Toggle "Strip domain from IMAP username" ' . ($stripnow ? 'OFF' : 'ON') .
                    ' in Settings. Current format connects but INBOX = 0. Opposite format connects AND has ' . $inboxb
                        . ' message(s) in INBOX.';
            } else if (!$resulta['connected'] && $inboxb > 0) {
                $fix = 'FIX: Toggle "Strip domain from IMAP username" ' . ($stripnow ? 'OFF' : 'ON') .
                    ' in Settings. Current format cannot connect at all. Opposite format connects and has ' . $inboxb
                        . ' message(s).';
            } else if ($resulta['connected'] && $inboxa === 0 && $totala > 0) {
                $fix = 'Connected OK but INBOX is empty — messages exist in OTHER folders (total: ' . $totala .
                    '). cPanel webmail may display a different folder as the inbox. See folder list below.';
            } else if ($resulta['connected'] && $totala === 0 && $resultb['connected'] && $totalb === 0) {
                $fix = 'Both formats connect but both show 0 messages in ALL folders. The IMAP connection is' .
                    ' reaching the wrong mail store entirely (e.g. a different server or virtual host). Confirm your' .
                    ' IMAP host (' . $imaphost . ') is the same server as cPanel webmail.';
            } else {
                $fix = 'Connection succeeded but no messages found. See folder list for details.';
            }

            echo json_encode([
                'success'    => $overallsuccess,
                'email'      => $imapemail,
                'imap_host'  => $imaphost,
                'imap_port'  => $imapport,
                'imap_flags' => $imapflags,
                'strip_now'  => $stripnow,
                'label_a'    => $labela,
                'label_b'    => $labelb,
                'result_a'   => $resulta,
                'result_b'   => $resultb,
                'fix'        => $fix,
                'message'    => $fix,
            ]);
            break;

        // -----------------------------------------------------------
        default:
            throw new moodle_exception('Invalid action: ' . $action);
    }
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
