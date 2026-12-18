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
 * Move a message to another folder.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mailbox_move_message extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'msgno' => new external_value(PARAM_INT, 'Message number in the folder'),
            'fromfolder' => new external_value(PARAM_TEXT, 'Folder now'),
            'tofolder' => new external_value(PARAM_TEXT, 'Target folder'),
        ]);
    }

    /**
     * Move a message to another folder.
     *
     * @param int $msgno Message number in the folder
     * @param string $fromfolder Folder now
     * @param string $tofolder Target folder
     * @return array
     */
    public static function execute(int $msgno, string $fromfolder, string $tofolder): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'msgno' => $msgno,
            'fromfolder' => $fromfolder,
            'tofolder' => $tofolder,
        ]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/studentemail:viewown', $context);
        return response::encode(\local_studentemail\local\mailbox_actions::run('move_message', $params));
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
