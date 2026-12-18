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
 * List students and their mailboxes.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class admin_get_accounts extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'search' => new external_value(PARAM_TEXT, 'Search text', VALUE_DEFAULT, ''),
            'filter' => new external_value(PARAM_ALPHANUMEXT, 'Status filter', VALUE_DEFAULT, 'all'),
            'page' => new external_value(PARAM_INT, 'Page number', VALUE_DEFAULT, 0),
            'perpage' => new external_value(PARAM_INT, 'Rows per page', VALUE_DEFAULT, 50),
        ]);
    }

    /**
     * List students and their mailboxes.
     *
     * @param string $search Search text
     * @param string $filter Status filter
     * @param int $page Page number
     * @param int $perpage Rows per page
     * @return array
     */
    public static function execute(
        string $search = '',
        string $filter = 'all',
        int $page = 0,
        int $perpage = 50
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'search' => $search,
            'filter' => $filter,
            'page' => $page,
            'perpage' => $perpage,
        ]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/studentemail:manage', $context);
        return response::encode(\local_studentemail\local\admin_actions::run('get_accounts', $params));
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
