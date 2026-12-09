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
require_once($CFG->dirroot . '/local/studentemail/classes/email_manager.php');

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

echo $OUTPUT->header();
echo '<style>' . "\n";
echo '.sem-portal {' . "\n";
echo '    max-width: 520px;' . "\n";
echo '    margin: 3rem auto;' . "\n";
echo '    padding: 0 1rem;' . "\n";
echo '    text-align: center;' . "\n";
echo '}' . "\n";
echo '.sem-portal-icon {' . "\n";
echo '    width: 72px;' . "\n";
echo '    height: 72px;' . "\n";
echo '    background: #e8f0fe;' . "\n";
echo '    border-radius: 50%;' . "\n";
echo '    display: flex;' . "\n";
echo '    align-items: center;' . "\n";
echo '    justify-content: center;' . "\n";
echo '    margin: 0 auto 1.5rem;' . "\n";
echo '    font-size: 2rem;' . "\n";
echo '}' . "\n";
echo '.sem-portal h2 {' . "\n";
echo '    font-size: 1.5rem;' . "\n";
echo '    font-weight: 700;' . "\n";
echo '    margin: 0 0 .4rem;' . "\n";
echo '    color: #1e293b;' . "\n";
echo '}' . "\n";
echo '.sem-portal-sub {' . "\n";
echo '    color: #64748b;' . "\n";
echo '    font-size: .9rem;' . "\n";
echo '    margin: 0 0 2rem;' . "\n";
echo '}' . "\n";
echo '.sem-cred-card {' . "\n";
echo '    background: #fff;' . "\n";
echo '    border: 1px solid #e2e8f0;' . "\n";
echo '    border-radius: 12px;' . "\n";
echo '    padding: 1.5rem;' . "\n";
echo '    text-align: left;' . "\n";
echo '    margin-bottom: 1.5rem;' . "\n";
echo '}' . "\n";
echo '.sem-cred-row {' . "\n";
echo '    margin-bottom: 1.2rem;' . "\n";
echo '}' . "\n";
echo '.sem-cred-row:last-child {' . "\n";
echo '    margin-bottom: 0;' . "\n";
echo '}' . "\n";
echo '.sem-cred-label {' . "\n";
echo '    font-size: .75rem;' . "\n";
echo '    font-weight: 600;' . "\n";
echo '    text-transform: uppercase;' . "\n";
echo '    letter-spacing: .07em;' . "\n";
echo '    color: #94a3b8;' . "\n";
echo '    margin-bottom: .35rem;' . "\n";
echo '}' . "\n";
echo '.sem-cred-value {' . "\n";
echo '    display: flex;' . "\n";
echo '    align-items: center;' . "\n";
echo '    gap: .5rem;' . "\n";
echo '    background: #f8fafc;' . "\n";
echo '    border: 1px solid #e2e8f0;' . "\n";
echo '    border-radius: 7px;' . "\n";
echo '    padding: .6rem .9rem;' . "\n";
echo '    font-family: \'Courier New\', Courier, monospace;' . "\n";
echo '    font-size: .95rem;' . "\n";
echo '    color: #1e293b;' . "\n";
echo '    word-break: break-all;' . "\n";
echo '}' . "\n";
echo '.sem-cred-text {' . "\n";
echo '    flex: 1;' . "\n";
echo '    min-width: 0;' . "\n";
echo '    overflow: hidden;' . "\n";
echo '    text-overflow: ellipsis;' . "\n";
echo '    white-space: nowrap;' . "\n";
echo '}' . "\n";
echo '.sem-copy-btn {' . "\n";
echo '    flex-shrink: 0;' . "\n";
echo '    background: none;' . "\n";
echo '    border: 1px solid #cbd5e1;' . "\n";
echo '    border-radius: 5px;' . "\n";
echo '    padding: .25rem .5rem;' . "\n";
echo '    cursor: pointer;' . "\n";
echo '    font-size: .75rem;' . "\n";
echo '    color: #64748b;' . "\n";
echo '    transition: background .15s, color .15s;' . "\n";
echo '}' . "\n";
echo '.sem-copy-btn:hover {' . "\n";
echo '    background: #e2e8f0;' . "\n";
echo '    color: #334155;' . "\n";
echo '}' . "\n";
echo '.sem-copy-btn.copied {' . "\n";
echo '    background: #dcfce7;' . "\n";
echo '    border-color: #86efac;' . "\n";
echo '    color: #15803d;' . "\n";
echo '}' . "\n";
echo '.sem-reveal-btn {' . "\n";
echo '    flex-shrink: 0;' . "\n";
echo '    background: none;' . "\n";
echo '    border: 1px solid #cbd5e1;' . "\n";
echo '    border-radius: 5px;' . "\n";
echo '    padding: .25rem .5rem;' . "\n";
echo '    cursor: pointer;' . "\n";
echo '    font-size: .75rem;' . "\n";
echo '    color: #64748b;' . "\n";
echo '    transition: background .15s;' . "\n";
echo '}' . "\n";
echo '.sem-reveal-btn:hover {' . "\n";
echo '    background: #e2e8f0;' . "\n";
echo '}' . "\n";
echo '.sem-open-btn {' . "\n";
echo '    display: inline-flex;' . "\n";
echo '    align-items: center;' . "\n";
echo '    gap: .5rem;' . "\n";
echo '    background: #0066cc;' . "\n";
echo '    color: #fff;' . "\n";
echo '    border: none;' . "\n";
echo '    border-radius: 8px;' . "\n";
echo '    padding: .75rem 1.75rem;' . "\n";
echo '    font-size: 1rem;' . "\n";
echo '    font-weight: 600;' . "\n";
echo '    cursor: pointer;' . "\n";
echo '    text-decoration: none;' . "\n";
echo '    transition: background .15s;' . "\n";
echo '    width: 100%;' . "\n";
echo '    justify-content: center;' . "\n";
echo '    box-sizing: border-box;' . "\n";
echo '}' . "\n";
echo '.sem-open-btn:hover {' . "\n";
echo '    background: #0052a3;' . "\n";
echo '    color: #fff;' . "\n";
echo '    text-decoration: none;' . "\n";
echo '}' . "\n";
echo '.sem-hint {' . "\n";
echo '    margin-top: 1rem;' . "\n";
echo '    font-size: .8rem;' . "\n";
echo '    color: #94a3b8;' . "\n";
echo '    line-height: 1.5;' . "\n";
echo '}' . "\n";
echo '.sem-alert-box {' . "\n";
echo '    padding: 1.2rem;' . "\n";
echo '    border-radius: 8px;' . "\n";
echo '    margin-top: 1rem;' . "\n";
echo '    font-size: .9rem;' . "\n";
echo '}' . "\n";
echo '.sem-alert-suspended {' . "\n";
echo '    background: #ede9fe;' . "\n";
echo '    border: 1px solid #c4b5fd;' . "\n";
echo '    color: #6d28d9;' . "\n";
echo '}' . "\n";
echo '.sem-alert-archived {' . "\n";
echo '    background: #f1f5f9;' . "\n";
echo '    border: 1px solid #cbd5e1;' . "\n";
echo '    color: #475569;' . "\n";
echo '}' . "\n";
echo '.sem-alert-none {' . "\n";
echo '    background: #fef3c7;' . "\n";
echo '    border: 1px solid #fde68a;' . "\n";
echo '    color: #92400e;' . "\n";
echo '}' . "\n";
echo '</style>' . "\n";
echo '<div class="sem-portal">' . "\n";
echo '  <div class="sem-portal-icon">&#9993;</div>' . "\n";

if (!$account) {
    echo '  <h2>';

    echo get_string('webmail_title', 'local_studentemail');
    echo '</h2>' . "\n";
    echo '  <div class="sem-alert-box sem-alert-none">';

    echo get_string('webmail_noaccount', 'local_studentemail');
    echo '</div>' . "\n";
} else if ($account['status'] === 'suspended') {
    echo '  <h2>';

    echo get_string('webmail_title', 'local_studentemail');
    echo '</h2>' . "\n";
    echo '  <div class="sem-alert-box sem-alert-suspended">';

    echo get_string('webmail_suspended', 'local_studentemail');
    echo '</div>' . "\n";
} else if ($account['status'] === 'archived') {
    echo '  <h2>';

    echo get_string('webmail_title', 'local_studentemail');
    echo '</h2>' . "\n";
    echo '  <div class="sem-alert-box sem-alert-archived">';

    echo get_string('webmail_archived', 'local_studentemail');
    echo '</div>' . "\n";
} else {
    $email    = $account['email'];
    $password = $account['password'];
    $webmail  = rtrim($webmailurl, '/') . '/';
    echo '  <h2>';

    echo get_string('webmail_title', 'local_studentemail');
    echo '</h2>' . "\n";
    echo '  <p class="sem-portal-sub">Use these credentials to log in to your college email inbox.</p>' . "\n";
    echo '  <div class="sem-cred-card">' . "\n";
    echo '    <div class="sem-cred-row">' . "\n";
    echo '      <div class="sem-cred-label">Email address</div>' . "\n";
    echo '      <div class="sem-cred-value">' . "\n";
    echo '        <span class="sem-cred-text" id="email-text">';

    echo s($email);
    echo '</span>' . "\n";
    echo '        <button class="sem-copy-btn" onclick="copyText(\'email-text\', this)" title="Copy email">Copy</button>' . "\n";
    echo '      </div>' . "\n";
    echo '    </div>' . "\n";
    echo '    <div class="sem-cred-row">' . "\n";
    echo '      <div class="sem-cred-label">Password</div>' . "\n";
    echo '      <div class="sem-cred-value">' . "\n";
    echo '        <span class="sem-cred-text" id="pass-text" data-real="';

    echo s($password);
    echo '" style="letter-spacing:.15em;">&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</span>' . "\n";
    echo '        <button class="sem-reveal-btn" id="reveal-btn" onclick="toggleReveal()" title="Show/hide' .
        ' password">Show</button>' . "\n";
    echo '        <button class="sem-copy-btn" onclick="copyReal(\'pass-text\', this)" title="Copy password">Copy</button>' . "\n";
    echo '      </div>' . "\n";
    echo '    </div>' . "\n";
    echo '  </div>' . "\n";
    echo '  <a href="';

    echo s($webmail);
    echo '" target="_blank" class="sem-open-btn">' . "\n";
    echo '    &#128274;&nbsp; Open Webmail &rarr;' . "\n";
    echo '  </a>' . "\n";
    echo '  <p class="sem-hint">' . "\n";
    echo '    A new tab will open with the Roundcube webmail login page.<br>' . "\n";
    echo '    Enter the email address and password shown above to sign in.' . "\n";
    echo '  </p>' . "\n";
    echo '  <script>' . "\n";
    echo '  (function () {' . "\n";
    echo '    var revealed = false;' . "\n";
    echo '    window.toggleReveal = function () {' . "\n";
    echo '      var el  = document.getElementById(\'pass-text\');' . "\n";
    echo '      var btn = document.getElementById(\'reveal-btn\');' . "\n";
    echo '      revealed = !revealed;' . "\n";
    echo '      if (revealed) {' . "\n";
    echo '        el.textContent = el.dataset.real;' . "\n";
    echo '        el.style.letterSpacing = \'normal\';' . "\n";
    echo '        btn.textContent = \'Hide\';' . "\n";
    echo '      } else {' . "\n";
    echo '        el.textContent = \'\\u2022\'.repeat(12);' . "\n";
    echo '        el.style.letterSpacing = \'.15em\';' . "\n";
    echo '        btn.textContent = \'Show\';' . "\n";
    echo '      }' . "\n";
    echo '    };' . "\n";
    echo '    window.copyText = function (id, btn) {' . "\n";
    echo '      var text = document.getElementById(id).textContent;' . "\n";
    echo '      navigator.clipboard.writeText(text).then(function () {' . "\n";
    echo '        btn.textContent = \'Copied!\';' . "\n";
    echo '        btn.classList.add(\'copied\');' . "\n";
    echo '        setTimeout(function () { btn.textContent = \'Copy\'; btn.classList.remove(\'copied\'); }, 2000);' . "\n";
    echo '      }).catch(function () {' . "\n";
    echo '        fallbackCopy(text);' . "\n";
    echo '      });' . "\n";
    echo '    };' . "\n";
    echo '    window.copyReal = function (id, btn) {' . "\n";
    echo '      var text = document.getElementById(id).dataset.real;' . "\n";
    echo '      navigator.clipboard.writeText(text).then(function () {' . "\n";
    echo '        btn.textContent = \'Copied!\';' . "\n";
    echo '        btn.classList.add(\'copied\');' . "\n";
    echo '        setTimeout(function () { btn.textContent = \'Copy\'; btn.classList.remove(\'copied\'); }, 2000);' . "\n";
    echo '      }).catch(function () {' . "\n";
    echo '        fallbackCopy(text);' . "\n";
    echo '      });' . "\n";
    echo '    };' . "\n";
    echo '    function fallbackCopy(text) {' . "\n";
    echo '      var ta = document.createElement(\'textarea\');' . "\n";
    echo '      ta.value = text;' . "\n";
    echo '      ta.style.position = \'fixed\';' . "\n";
    echo '      ta.style.opacity = \'0\';' . "\n";
    echo '      document.body.appendChild(ta);' . "\n";
    echo '      ta.select();' . "\n";
    echo '      document.execCommand(\'copy\');' . "\n";
    echo '      document.body.removeChild(ta);' . "\n";
    echo '    }' . "\n";
    echo '  })();' . "\n";
    echo '  </script>' . "\n";
}
echo '</div>' . "\n";

echo $OUTPUT->footer();
