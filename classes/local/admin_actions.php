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

/**
 * Administrator dashboard actions, called by the local_studentemail_admin_* external functions.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class admin_actions {
    /**
     * Run one dashboard action.
     *
     * The caller has already validated the parameters, the context and the
     * local/studentemail:manage capability.
     *
     * @param string $action Action name.
     * @param array $params Validated parameters.
     * @return array Result sent back to the dashboard as JSON.
     */
    public static function run(string $action, array $params): array {
        global $CFG, $DB;

        $manager = new email_manager();

        if (demo_server::is_enabled() && in_array($action, ['test_smtp', 'test_imap', 'test_imap_student'])) {
            return self::demo_test($action, $params, $manager);
        }

        try {
            switch ($action) {
                // -----------------------------------------------------------
                case 'create_email':
                    $userid = $params['userid'];
                    $user   = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
                    $result = $manager->create_email($user);
                    return $result;

                // -----------------------------------------------------------
                case 'suspend_email':
                    $userid = $params['userid'];
                    return $manager->suspend_email($userid);

                // -----------------------------------------------------------
                case 'restore_email':
                    $userid = $params['userid'];
                    return $manager->restore_email($userid);

                // -----------------------------------------------------------
                case 'archive_email':
                    $userid = $params['userid'];
                    return $manager->archive_email($userid);

                // -----------------------------------------------------------
                case 'reset_password':
                    $userid = $params['userid'];
                    return $manager->reset_password($userid);

                // -----------------------------------------------------------
                case 'resend_welcome':
                    $userid = $params['userid'];
                    return $manager->resend_welcome($userid);

                // -----------------------------------------------------------
                case 'import_existing':
                    return $manager->import_existing();

                // -----------------------------------------------------------
                case 'link_account':
                    $userid = $params['userid'];
                    $email  = $params['email'];
                    return $manager->link_account($userid, $email);

                // -----------------------------------------------------------
                // Remove the plugin's link to a mailbox without touching the mailbox
                // itself, so a student linked to the wrong address can be repointed.
                case 'unlink_account':
                    $userid = $params['userid'];
                    return $manager->unlink_account($userid);

                // -----------------------------------------------------------
                case 'create_missing':
                    return $manager->create_missing();

                // -----------------------------------------------------------
                case 'suspend_leavers':
                    return $manager->suspend_leavers();

                // -----------------------------------------------------------
                case 'get_accounts':
                    $search  = ($params['search'] ?? '');
                    $filter  = ($params['filter'] ?? 'all');
                    $page    = ($params['page'] ?? 0);
                    $perpage = ($params['perpage'] ?? 50);

                    $data = $manager->get_accounts($search, $filter, $page, $perpage);

                    // Add full name + formatted date for JS rendering.
                    foreach ($data['records'] as &$row) {
                        $row->fullname     = trim($row->firstname . ' ' . $row->lastname);
                        $row->email_date   = !empty($row->email_created) ? date('d M Y', $row->email_created) : '';
                        $row->status_label = $row->status ?: 'none';
                    }
                    unset($row);

                    return ['success' => true, 'data' => $data];

                // -----------------------------------------------------------
                case 'get_stats':
                    return ['success' => true, 'stats' => $manager->get_stats()];

                // -----------------------------------------------------------
                case 'get_data_quality':
                    return $manager->get_data_quality();

                // -----------------------------------------------------------
                case 'list_cpanel_accounts':
                    $api = new \local_studentemail\cpanel_api();
                    $result = $api->list_accounts();
                    if (!$result['success']) {
                        return $result;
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
                    $foruserid = ($params['userid'] ?? 0);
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

                    return [
                        'success'  => true,
                        'accounts' => $cpanelemails,
                        'options'  => $options,
                    ];

                // -----------------------------------------------------------
                case 'test_connection':
                    $api    = new \local_studentemail\cpanel_api();
                    $result = $api->test_connection();
                    return $result;

                // -----------------------------------------------------------
                case 'test_smtp':
                    require_once($CFG->dirroot . '/lib/phpmailer/moodle_phpmailer.php');

                    $smtphost = trim(get_config('local_studentemail', 'smtp_host') ?? '');
                    $smtpport = (int)(get_config('local_studentemail', 'smtp_port') ?? 587);
                    $smtpenc  = get_config('local_studentemail', 'smtp_encryption') ?: 'tls';

                    if (empty($smtphost)) {
                        return ['success' => false, 'message' => get_string('test_smtp_nohost', 'local_studentemail')];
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
                        return ['success' => false, 'message' => get_string('test_smtp_noaccount', 'local_studentemail')];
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

                    $mail->SMTPOptions = \local_studentemail\cpanel_api::tls_stream_options();

                    $ok = @$mail->smtpConnect();
                    if ($ok) {
                        $mail->smtpClose();
                        return [
                            'success' => true,
                            'message' => get_string('test_smtp_ok', 'local_studentemail', (object)[
                                'host' => $smtphost,
                                'port' => $smtpport,
                                'encryption' => strtoupper($smtpenc ?: 'plain'),
                                'user' => $smtpuser,
                            ]),
                        ];
                    } else {
                        $err = $mail->ErrorInfo ?: get_string('test_connrefused', 'local_studentemail');
                        return [
                            'success' => false,
                            'message' => get_string('test_smtp_failed', 'local_studentemail', $err),
                        ];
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
                        return ['success' => true, 'message' => get_string('fixpw_nothing', 'local_studentemail'),
                            'fixed' => 0, 'errors' => 0];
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

                    $msg = get_string('fixpw_done', 'local_studentemail', $fixed);
                    if ($errors > 0) {
                        $msg .= ' ' . get_string('bulk_failed', 'local_studentemail', (object)[
                            'count' => $errors,
                            'details' => implode('; ', array_slice($errordetails, 0, 5)),
                        ]);
                    }
                    return ['success' => true, 'message' => $msg, 'fixed' => $fixed, 'errors' => $errors];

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
                        return ['success' => true, 'message' => get_string('bulkreset_noaccounts', 'local_studentemail'),
                            'fixed' => 0, 'errors' => 0];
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

                    $msg = get_string('bulkreset_done', 'local_studentemail', $fixed);
                    if ($errors > 0) {
                        $msg .= ' ' . get_string('bulk_failed', 'local_studentemail', (object)[
                            'count' => $errors,
                            'details' => implode('; ', array_slice($errordetails, 0, 5)),
                        ]);
                    }
                    return ['success' => true, 'message' => $msg, 'fixed' => $fixed, 'errors' => $errors];

                // -----------------------------------------------------------
                case 'test_imap':
                case 'test_imap_student':
                    // Resolve IMAP settings (auth_studentemail preferred, fallback to local_studentemail).
                    $imaphost = trim(get_config('auth_studentemail', 'imap_host') ?? '');
                    if (empty($imaphost)) {
                        $imaphost = trim(get_config('local_studentemail', 'imap_host') ?? '');
                    }
                    if (strpos($imaphost, ',') !== false) {
                        $imaphost = trim(explode(',', $imaphost)[0]);
                    }

                    if (empty($imaphost)) {
                        return ['success' => false, 'message' => get_string('test_imap_nohost', 'local_studentemail')];
                    }

                    $imapport  = (int)(get_config('auth_studentemail', 'imap_port') ?: get_config(
                        'local_studentemail',
                        'imap_port'
                    ) ?: 993);
                    $imaptype  = get_config('auth_studentemail', 'imap_type')
                        ?: (get_config('local_studentemail', 'imap_type') ?: 'imap');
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
                        $testuserid  = $params['userid'];
                        $imapaccount = $DB->get_record(
                            'local_studentemail_accounts',
                            ['userid' => $testuserid],
                            'id, userid, email, emailpassword, status'
                        );
                        if (!$imapaccount) {
                            return ['success' => false, 'message' => get_string('test_imap_norecord', 'local_studentemail')];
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
                            return ['success' => false, 'message' =>
                                get_string('test_imap_nopassword', 'local_studentemail')];
                        }
                    }

                    $imapemail = $imapaccount->email;
                    $imappass  = $mgrimap->decrypt_password($imapaccount->emailpassword);

                    if (empty($imappass)) {
                        return ['success' => false,
                            'message' => get_string('test_imap_nodecrypt', 'local_studentemail', s($imapemail))];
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
                                $err = imap_last_error() ?: get_string('test_connrefused', 'local_studentemail');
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
                    $labela    = get_string('test_imap_label', 'local_studentemail', $stripnow ? 'localpart' : 'fullemail');
                    $labelb    = get_string('test_imap_label', 'local_studentemail', $stripnow ? 'fullemail' : 'localpart');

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
                        $fix = get_string(
                            'test_imap_bothfail',
                            'local_studentemail',
                            (object)['port' => $imapport, 'encryption' => strtoupper($imapenc)]
                        );
                    } else if ($inboxa > 0) {
                        $fix = get_string('test_imap_ok', 'local_studentemail', $inboxa);
                        $overallsuccess = true;
                    } else if ($inboxb > 0) {
                        $fix = get_string($stripnow ? 'test_imap_toggleoff' : 'test_imap_toggleon', 'local_studentemail', $inboxb);
                    } else if ($resulta['connected'] && $inboxa === 0 && $totala > 0) {
                        $fix = get_string('test_imap_otherfolders', 'local_studentemail', $totala);
                    } else if ($resulta['connected'] && $totala === 0 && $resultb['connected'] && $totalb === 0) {
                        $fix = get_string('test_imap_wrongstore', 'local_studentemail', s($imaphost));
                    } else {
                        $fix = get_string('test_imap_nomessages', 'local_studentemail');
                    }

                    return [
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
                    ];

                // -----------------------------------------------------------
                default:
                    throw new \invalid_parameter_exception('Unknown action ' . $action);
            }
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Answer the SMTP and IMAP tests from the built-in demo mail server.
     *
     * @param string $action Action name.
     * @param array $params Validated parameters.
     * @param email_manager $manager Email manager.
     * @return array
     */
    private static function demo_test(string $action, array $params, email_manager $manager): array {
        global $DB;
        if ($action === 'test_smtp') {
            return ['success' => true, 'message' => get_string('demo_testsmtp', 'local_studentemail')];
        }
        if ($action === 'test_imap_student') {
            $demoaccount = $DB->get_record('local_studentemail_accounts', ['userid' => $params['userid']]);
        } else {
            $demoaccount = $DB->get_record_select('local_studentemail_accounts', "status = 'active'", [], '*', IGNORE_MULTIPLE);
        }
        if (!$demoaccount) {
            return ['success' => false, 'message' => get_string('demo_noaccounts', 'local_studentemail')];
        }
        $demopass = $manager->decrypt_password((string)$demoaccount->emailpassword);
        $democonnected = demo_server::check_password($demoaccount->email, $demopass);
        $demofolders = [];
        foreach (demo_server::folder_counts($demoaccount->email) as $folder => $count) {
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
        return [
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
        ];
    }
}
