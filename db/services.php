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
 * External functions used by the dashboard and the mailbox.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_studentemail_admin_create_email' => [
        'classname' => '\\local_studentemail\\external\\admin_create_email',
        'description' => 'Create a mailbox for a student.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_suspend_email' => [
        'classname' => '\\local_studentemail\\external\\admin_suspend_email',
        'description' => 'Suspend a student mailbox.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_restore_email' => [
        'classname' => '\\local_studentemail\\external\\admin_restore_email',
        'description' => 'Restore a suspended mailbox.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_archive_email' => [
        'classname' => '\\local_studentemail\\external\\admin_archive_email',
        'description' => 'Archive a student mailbox.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_reset_password' => [
        'classname' => '\\local_studentemail\\external\\admin_reset_password',
        'description' => 'Reset a student mailbox password.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_resend_welcome' => [
        'classname' => '\\local_studentemail\\external\\admin_resend_welcome',
        'description' => 'Send the welcome message again.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_unlink_account' => [
        'classname' => '\\local_studentemail\\external\\admin_unlink_account',
        'description' => 'Remove the link between a student and a mailbox.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_link_account' => [
        'classname' => '\\local_studentemail\\external\\admin_link_account',
        'description' => 'Link a student to an existing mailbox.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_list_cpanel_accounts' => [
        'classname' => '\\local_studentemail\\external\\admin_list_cpanel_accounts',
        'description' => 'List mailboxes on the cPanel server that no student uses.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_get_accounts' => [
        'classname' => '\\local_studentemail\\external\\admin_get_accounts',
        'description' => 'List students and their mailboxes.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_get_stats' => [
        'classname' => '\\local_studentemail\\external\\admin_get_stats',
        'description' => 'Dashboard counts.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_get_data_quality' => [
        'classname' => '\\local_studentemail\\external\\admin_get_data_quality',
        'description' => 'Data quality report.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_import_existing' => [
        'classname' => '\\local_studentemail\\external\\admin_import_existing',
        'description' => 'Link students to mailboxes that already exist.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_create_missing' => [
        'classname' => '\\local_studentemail\\external\\admin_create_missing',
        'description' => 'Create mailboxes for students who have none.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_suspend_leavers' => [
        'classname' => '\\local_studentemail\\external\\admin_suspend_leavers',
        'description' => 'Suspend mailboxes of students who left.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_fix_missing_passwords' => [
        'classname' => '\\local_studentemail\\external\\admin_fix_missing_passwords',
        'description' => 'Set passwords for mailboxes with no stored password.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_bulk_reset_all_passwords' => [
        'classname' => '\\local_studentemail\\external\\admin_bulk_reset_all_passwords',
        'description' => 'Reset the password of every active mailbox.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_test_connection' => [
        'classname' => '\\local_studentemail\\external\\admin_test_connection',
        'description' => 'Test the cPanel connection.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_test_imap' => [
        'classname' => '\\local_studentemail\\external\\admin_test_imap',
        'description' => 'Test the IMAP connection.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_test_imap_student' => [
        'classname' => '\\local_studentemail\\external\\admin_test_imap_student',
        'description' => 'Test the IMAP connection for one student.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_admin_test_smtp' => [
        'classname' => '\\local_studentemail\\external\\admin_test_smtp',
        'description' => 'Test the SMTP connection.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/studentemail:manage',
    ],
    'local_studentemail_mailbox_get_folder' => [
        'classname' => '\\local_studentemail\\external\\mailbox_get_folder',
        'description' => 'List messages in a folder.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/studentemail:viewown',
    ],
    'local_studentemail_mailbox_get_message' => [
        'classname' => '\\local_studentemail\\external\\mailbox_get_message',
        'description' => 'Read one message.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/studentemail:viewown',
    ],
    'local_studentemail_mailbox_save_draft' => [
        'classname' => '\\local_studentemail\\external\\mailbox_save_draft',
        'description' => 'Save a draft.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:viewown',
    ],
    'local_studentemail_mailbox_delete_draft' => [
        'classname' => '\\local_studentemail\\external\\mailbox_delete_draft',
        'description' => 'Delete a draft.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:viewown',
    ],
    'local_studentemail_mailbox_send_message' => [
        'classname' => '\\local_studentemail\\external\\mailbox_send_message',
        'description' => 'Send a message without attachments.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:viewown',
    ],
    'local_studentemail_mailbox_mark_read' => [
        'classname' => '\\local_studentemail\\external\\mailbox_mark_read',
        'description' => 'Mark a message read or unread.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:viewown',
    ],
    'local_studentemail_mailbox_delete_message' => [
        'classname' => '\\local_studentemail\\external\\mailbox_delete_message',
        'description' => 'Delete a message.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:viewown',
    ],
    'local_studentemail_mailbox_get_unread' => [
        'classname' => '\\local_studentemail\\external\\mailbox_get_unread',
        'description' => 'Count unread messages.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/studentemail:viewown',
    ],
    'local_studentemail_mailbox_get_folders' => [
        'classname' => '\\local_studentemail\\external\\mailbox_get_folders',
        'description' => 'List folders.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/studentemail:viewown',
    ],
    'local_studentemail_mailbox_get_attachment' => [
        'classname' => '\\local_studentemail\\external\\mailbox_get_attachment',
        'description' => 'Download an attachment.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/studentemail:viewown',
    ],
    'local_studentemail_mailbox_server_search' => [
        'classname' => '\\local_studentemail\\external\\mailbox_server_search',
        'description' => 'Search a folder.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/studentemail:viewown',
    ],
    'local_studentemail_mailbox_move_message' => [
        'classname' => '\\local_studentemail\\external\\mailbox_move_message',
        'description' => 'Move a message to another folder.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:viewown',
    ],
    'local_studentemail_mailbox_toggle_flag' => [
        'classname' => '\\local_studentemail\\external\\mailbox_toggle_flag',
        'description' => 'Star or unstar a message.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:viewown',
    ],
    'local_studentemail_mailbox_save_signature' => [
        'classname' => '\\local_studentemail\\external\\mailbox_save_signature',
        'description' => 'Save the email signature.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/studentemail:viewown',
    ],
    'local_studentemail_mailbox_get_signature' => [
        'classname' => '\\local_studentemail\\external\\mailbox_get_signature',
        'description' => 'Read the email signature.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/studentemail:viewown',
    ],
];
