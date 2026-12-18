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
 * Copy and reveal buttons on the student "My Email" page.
 *
 * @module     local_studentemail/webmail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {add as addToast} from 'core/toast';

const MASK = '\u2022'.repeat(12);

/**
 * Read the real value of a credential field.
 *
 * @param {HTMLElement} el The value element.
 * @returns {string}
 */
const realValue = (el) => (el.dataset.real !== undefined ? el.dataset.real : el.textContent);

/**
 * Copy text to the clipboard, with a fallback for older browsers.
 *
 * @param {string} text Text to copy.
 * @returns {Promise}
 */
const copyText = (text) => {
    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(text);
    }
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.className = 'sem-offscreen';
    document.body.appendChild(ta);
    ta.select();
    document.execCommand('copy');
    document.body.removeChild(ta);
    return Promise.resolve();
};

/**
 * Set up the page.
 */
export const init = () => {
    const root = document.getElementById('sem-webmail');
    if (!root) {
        return;
    }
    root.addEventListener('click', (e) => {
        const copy = e.target.closest('[data-sem-copy]');
        if (copy) {
            const el = root.querySelector('[data-sem-value="' + copy.dataset.semCopy + '"]');
            copyText(realValue(el))
                .then(() => getString('webmail_copied', 'local_studentemail'))
                .then((s) => addToast(s))
                .catch(() => null);
            return;
        }
        const reveal = e.target.closest('[data-sem-reveal]');
        if (reveal) {
            const el = root.querySelector('[data-sem-value="' + reveal.dataset.semReveal + '"]');
            const show = el.classList.contains('sem-masked');
            el.textContent = show ? el.dataset.real : MASK;
            el.classList.toggle('sem-masked', !show);
            getString(show ? 'webmail_hide' : 'webmail_show', 'local_studentemail')
                .then((s) => {
                    reveal.textContent = s;
                    return s;
                })
                .catch(() => null);
        }
    });
};
