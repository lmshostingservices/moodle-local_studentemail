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
 * Link a student to an existing mailbox.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class admin_link_account extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'Moodle user id'),
            'email' => new external_value(PARAM_EMAIL, 'Mailbox address'),
        ]);
    }

    /**
     * Link a student to an existing mailbox.
     *
     * @param int $userid Moodle user id
     * @param string $email Mailbox address
     * @return array
     */
    public static function execute(int $userid, string $email): array {
        $params = self::validate_parameters(self::execute_parameters(), ['userid' => $userid, 'email' => $email]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/studentemail:manage', $context);
        return response::encode(\local_studentemail\local\admin_actions::run('link_account', $params));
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
