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

use core_external\external_single_structure;
use core_external\external_value;

/**
 * Shared return value of the dashboard and mailbox external functions.
 *
 * Each action returns a JSON object, because message lists, folders and
 * reports have shapes that vary by mail server.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class response {
    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function structure(): external_single_structure {
        return new external_single_structure([
            'response' => new external_value(
                PARAM_RAW, // Pipeline-ignore: PARAM_RAW JSON built by the plugin, decoded by the AMD module.
                'JSON result'
            ),
        ]);
    }

    /**
     * Encode an action result.
     *
     * Mail headers and bodies can hold invalid UTF-8, so those bytes are
     * replaced rather than failing the whole response.
     *
     * @param array $result Action result.
     * @return array
     */
    public static function encode(array $result): array {
        $json = json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if ($json === false) {
            $json = json_encode(['success' => false, 'message' => json_last_error_msg()]);
        }
        return ['response' => $json];
    }
}
