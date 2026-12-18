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

namespace local_studentemail\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Save a draft.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mailbox_save_draft extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'to' => new external_value(
                PARAM_RAW, // Pipeline-ignore: PARAM_RAW cleaned in the action class.
                'Recipients (cleaned as text)',
                VALUE_DEFAULT,
                ''
            ),
            'cc' => new external_value(
                PARAM_RAW, // Pipeline-ignore: PARAM_RAW cleaned in the action class.
                'CC recipients (cleaned as text)',
                VALUE_DEFAULT,
                ''
            ),
            'subject' => new external_value(
                PARAM_RAW, // Pipeline-ignore: PARAM_RAW cleaned in the action class.
                'Subject (cleaned as text)',
                VALUE_DEFAULT,
                ''
            ),
            'body' => new external_value(
                PARAM_RAW, // Pipeline-ignore: PARAM_RAW cleaned in the action class.
                'HTML body (cleaned as HTML)',
                VALUE_DEFAULT,
                ''
            ),
            'draftid' => new external_value(PARAM_ALPHANUMEXT, 'Draft id', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Save a draft.
     *
     * @param string $to Recipients (cleaned as text)
     * @param string $cc CC recipients (cleaned as text)
     * @param string $subject Subject (cleaned as text)
     * @param string $body HTML body (cleaned as HTML)
     * @param string $draftid Draft id
     * @return array
     */
    public static function execute(
        string $to = '',
        string $cc = '',
        string $subject = '',
        string $body = '',
        string $draftid = ''
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'to' => $to,
            'cc' => $cc,
            'subject' => $subject,
            'body' => $body,
            'draftid' => $draftid,
        ]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/studentemail:viewown', $context);
        return response::encode(\local_studentemail\local\mailbox_actions::run('save_draft', $params));
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return response::structure();
    }
}
