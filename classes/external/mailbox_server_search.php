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
 * Search a folder.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mailbox_server_search extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'query' => new external_value(
                PARAM_RAW, // Pipeline-ignore: PARAM_RAW cleaned in the action class.
                'Search text (cleaned as text)'
            ),
            'folder' => new external_value(PARAM_TEXT, 'Mail folder', VALUE_DEFAULT, 'INBOX'),
            'limit' => new external_value(PARAM_INT, 'Messages per page', VALUE_DEFAULT, 50),
            'offset' => new external_value(PARAM_INT, 'Offset', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Search a folder.
     *
     * @param string $query Search text (cleaned as text)
     * @param string $folder Mail folder
     * @param int $limit Messages per page
     * @param int $offset Offset
     * @return array
     */
    public static function execute(
        string $query,
        string $folder = 'INBOX',
        int $limit = 50,
        int $offset = 0
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'query' => $query,
            'folder' => $folder,
            'limit' => $limit,
            'offset' => $offset,
        ]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/studentemail:viewown', $context);
        return response::encode(\local_studentemail\local\mailbox_actions::run('server_search', $params));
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
