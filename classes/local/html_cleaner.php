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

namespace local_studentemail\local;

/**
 * Cleans the HTML of received and stored email before it reaches the browser.
 *
 * Every message body goes through Moodle's HTML Purifier (purify_html()), which
 * removes scripts, event handler attributes, javascript: URLs, forms, frames,
 * style blocks and anything else that could run in the student's session. The
 * same cleaned HTML is used for the read view and for Reply, Reply all, Forward
 * and draft editing, so no path shows the raw message.
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class html_cleaner {
    /**
     * Clean an email body.
     *
     * @param string $html Raw HTML from the mail server or the demo mail store.
     * @return string Purified HTML, with links opening in a new tab.
     */
    public static function clean(string $html): string {
        if (trim($html) === '') {
            return '';
        }
        $clean = purify_html($html, ['allowid' => false]);
        // Links open outside Moodle and never get a reference to this window.
        $clean = preg_replace('/<a\s(?![^>]*\btarget=)/i', '<a target="_blank" rel="noopener noreferrer" ', $clean);
        return $clean;
    }
}
