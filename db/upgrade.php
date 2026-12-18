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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Upgrade steps for local_studentemail.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the local_studentemail plugin.
 *
 * @param  int $oldversion The version currently installed.
 * @return bool
 */
function xmldb_local_studentemail_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026072900) {
        upgrade_plugin_savepoint(true, 2026072900, 'local', 'studentemail');
    }

    if ($oldversion < 2026120900) {
        // Demo mode: mailboxes on the built-in demo mail server.
        $table = new xmldb_table('local_studentemail_demobox');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('email', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('passwordhash', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('quota_mb', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('seeded', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('email_idx', XMLDB_INDEX_UNIQUE, ['email']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Demo mode: messages on the built-in demo mail server.
        $table = new xmldb_table('local_studentemail_demomsg');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('mailbox', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('folder', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, 'INBOX');
        $table->add_field('sender', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('sendername', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('recipients', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('cc', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('subject', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('body', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('attachments', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('draftid', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('seen', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('flagged', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('mailbox_folder_idx', XMLDB_INDEX_NOTUNIQUE, ['mailbox', 'folder']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026120900, 'local', 'studentemail');
    }

    if ($oldversion < 2026121800) {
        // Stored mailbox passwords move to Moodle's encryption API.
        (new \local_studentemail\email_manager())->reencrypt_legacy_passwords();
        upgrade_plugin_savepoint(true, 2026121800, 'local', 'studentemail');
    }

    return true;
}
