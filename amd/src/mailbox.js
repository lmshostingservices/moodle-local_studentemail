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
 * Student mailbox (My Email): folders, reading, compose, drafts and sending.
 *
 * Every server call goes through the plugin's external services
 * (local_studentemail_mailbox_*). Only a send with file attachments posts
 * multipart form data to the upload endpoint, mailbox_ajax.php.
 *
 * @module     local_studentemail/mailbox
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';

/**
 * A language string of this plugin (loaded with strings_for_js).
 *
 * @param {string} key
 * @param {*} a
 * @returns {string}
 */
const str = (key, a) => M.util.get_string(key, 'local_studentemail', a);

/**
 * Calls one of the mailbox external services.
 *
 * @param {string} action Service name without the local_studentemail_mailbox_ prefix.
 * @param {Object} args
 * @param {Function} onResult Called with the decoded response object.
 */
const callService = (action, args, onResult) => {
    Ajax.call([{methodname: 'local_studentemail_mailbox_' + action, args: args}])[0]
        .then((result) => {
            onResult(JSON.parse(result.response));
            return null;
        })
        .catch((error) => {
            onResult({success: false, message: (error && error.message) || str('error_server')});
        });
};

/**
 * Shows an error message in a Moodle dialogue.
 *
 * @param {string} message
 */
const showError = (message) => {
    Notification.alert(str('error'), message || str('error_server'));
};

/**
 * Asks for confirmation, then runs the callback.
 *
 * @param {string} message
 * @param {string} yesLabel
 * @param {Function} onConfirm
 */
const confirmThen = (message, yesLabel, onConfirm) => {
    Notification.saveCancelPromise(str('confirm'), message, yesLabel)
        .then(() => {
            onConfirm();
            return null;
        })
        .catch(() => null);
};

/**
 * Defence in depth for HTML put into the compose editor: message bodies are
 * already cleaned by HTML Purifier on the server, and this removes anything
 * that could still run (script-like elements, event handlers, script URLs).
 *
 * @param {string} html
 * @returns {string}
 */
const cleanHtml = (html) => {
    const doc = new DOMParser().parseFromString('<body>' + (html || '') + '</body>', 'text/html');
    doc.body.querySelectorAll('script, style, iframe, frame, object, embed, link, meta, base, form, svg, math')
        .forEach((node) => node.remove());
    doc.body.querySelectorAll('*').forEach((node) => {
        Array.from(node.attributes).forEach((attr) => {
            const name = attr.name.toLowerCase();
            const value = attr.value.trim().replace(/\s+/g, '').toLowerCase();
            if (name.startsWith('on') || name === 'srcdoc' || name === 'formaction'
                    || (['href', 'src', 'xlink:href', 'action'].includes(name) && /^(javascript|vbscript|data):/.test(value))) {
                node.removeAttribute(attr.name);
            }
        });
    });
    return doc.body.innerHTML;
};

/**
 * Does nothing (callback for calls whose answer is not needed).
 *
 * @returns {null}
 */
const noop = () => null;

/**
 * Starts the mailbox on the page.
 */
export const init = () => {
    const mb = document.getElementById('sem-mailbox');
    if (!mb) {
        return;
    }
    // Elements start hidden by class; from here on JS controls their display.
    document.querySelectorAll('#page-local-studentemail-mailbox .sem-hidden').forEach((el) => {
        el.style.display = 'none';
        el.classList.remove('sem-hidden');
    });
    var UPLOAD_URL = mb.dataset.upload;
    var SESSKEY = mb.dataset.sesskey;
    var MY_EMAIL = mb.dataset.email;
    var CAN_SEND = mb.dataset.cansend === '1';
    var PAGE_SIZE = 50;
    // ── State ──────────────────────────────────────────────────────────────
    var state = {
        folder:      'INBOX',
        page:        1,
        total:       0,
        allMessages: [], // Current page messages
        openMsgno:   null,
        openMsg:     null,
        folders:     [],
        signature:   mb.dataset.signature || '',
        isSearch:    false,
        searchQuery: '',
        // ── Draft state ──────────────────────────────────────────────────────
        draftId:        null, // Id of the draft currently in the compose pane
        draftBaseline:  '', // Snapshot of compose content at open / last save
        draftTimer:     null, // Autosave interval handle
        draftBackupT:   null, // Debounce handle for the browser-local backup
        draftSaving:    false,
        composeOpen:    false,
        composeHasContent: false, // Compose retains unsent content while hidden
        editingDraft:   null // {msgno, folder} when editing an existing IMAP draft
    };
    var DRAFT_BACKUP_KEY = 'sem_draft_backup_' + (MY_EMAIL || 'user');
    var DRAFT_AUTOSAVE_MS = 25000;
    // ── Server calls: external services through core/ajax ─────────────────
    /**
     * Calls a mailbox external service.
     *
     * @param {Object} params Service arguments, with the service name in params.action.
     * @param {Function} onResult Called with the decoded response.
     */
    function ajax(params, onResult) {
        var action = params.action;
        var args = {};
        Object.keys(params).forEach(function(k) {
            if (k !== 'action') {
                args[k] = params[k];
            }
        });
        callService(action, args, onResult);
    }
    // ── Send with attachments: the multipart upload endpoint ────────────────
    /**
     * Sends a message with attachments to the multipart upload endpoint.
     *
     * @param {FormData} formData
     * @param {Function} onResult Called with the decoded response.
     */
    function ajaxForm(formData, onResult) {
        formData.append('sesskey', SESSKEY);
        fetch(UPLOAD_URL, {method: 'POST', body: formData, credentials: 'same-origin'})
            .then(function(response) {
                return response.json();
            })
            .then(function(data) {
                onResult(data);
                return null;
            })
            .catch(function() {
                onResult({success: false, message: str('error_server')});
            });
    }
    // ── Folder loading ─────────────────────────────────────────────────────
    /**
     *
     * @param {*} folder
     * @param {*} el
     * @param {*} resetPage
     */
    function loadFolder(folder, el, resetPage) {
        if (resetPage !== false) {
            state.page = 1;
        }
        state.folder = folder;
        state.isSearch = false;
        state.searchQuery = '';
        document.getElementById('sem-search-input').value = '';
        document.getElementById('sem-search-clear').style.display = 'none';
        var items = document.querySelectorAll('.sem-folder-item');
        for (var i = 0; i < items.length; i++) {
            items[i].classList.remove('sem-folder-active');
        }
        if (el) {
            el.classList.add('sem-folder-active');
        } else {
            var match = document.querySelector('.sem-folder-item[data-folder="' + folder + '"]');
            if (match) {
                match.classList.add('sem-folder-active');
            }
        }
        document.getElementById('sem-folder-title').textContent = folderLabel(folder);
        document.getElementById('sem-detail-pane').style.display = 'none';
        // Switching folders must not lose a half-written message — closeCompose()
        // files it in Drafts and keeps it in the pane.
        if (state.composeOpen) {
            closeCompose();
        }
        var offset = (state.page - 1) * PAGE_SIZE;
        showListLoading(true);
        ajax({action: 'get_folder', folder: folder, limit: PAGE_SIZE, offset: offset}, function(data) {
            showListLoading(false);
            if (!data.success) {
                renderError(data.message || data.error || str('error_loadmessages')); return;
            }
            state.total = data.total || 0;
            state.allMessages = data.messages || [];
            renderMessageList(state.allMessages);
            updatePagination(state.total, offset);
        });
    }
    /**
     *
     * @param {*} f
     */
    function folderLabel(f) {
        // Friendly display name: strip an "INBOX." prefix, translate the standard folders.
        var name = String(f || '').replace(/^INBOX\./i, '');
        var map = {inbox: 'folder_inbox', sent: 'folder_sent', drafts: 'folder_drafts', trash: 'folder_trash',
            spam: 'folder_spam', junk: 'folder_spam'};
        var key = map[name.toLowerCase()];
        return key ? str(key) : name;
    }
    /**
     *
     */
    function refreshFolder() {
        loadFolder(state.folder, null, false);
    }
    // ── Pagination ─────────────────────────────────────────────────────────
    /**
     *
     * @param {*} total
     * @param {*} offset
     */
    function updatePagination(total, offset) {
        var pag = document.getElementById('sem-pagination');
        if (!total) {
            pag.style.display = 'none'; return;
        }
        var from = offset + 1;
        var to = Math.min(offset + PAGE_SIZE, total);
        document.getElementById('sem-page-info').textContent = str('pageinfo', {from: from, to: to, total: total});
        document.getElementById('sem-page-prev').disabled = (state.page <= 1);
        document.getElementById('sem-page-next').disabled = (to >= total);
        pag.style.display = total > 0 ? 'flex' : 'none';
        // Do NOT show total message count in the unread badge — it is misleading.
        // Unread count is already managed by refreshBadge() in the sidebar.
        document.getElementById('sem-folder-unread').style.display = 'none';
    }
    /**
     *
     */
    function prevPage() {
        if (state.page <= 1) {
            return;
        }
        state.page--;
        if (state.isSearch) {
            runSearch();
        } else {
            loadFolder(state.folder, null, false);
        }
    }
    /**
     *
     */
    function nextPage() {
        var offset = state.page * PAGE_SIZE;
        if (offset >= state.total) {
            return;
        }
        state.page++;
        if (state.isSearch) {
            runSearch();
        } else {
            loadFolder(state.folder, null, false);
        }
    }
    // ── Server search ──────────────────────────────────────────────────────
    /**
     *
     */
    function triggerSearch() {
        var q = document.getElementById('sem-search-input').value.trim();
        if (!q) {
            clearSearch(); return;
        }
        state.searchQuery = q;
        state.isSearch = true;
        state.page = 1;
        document.getElementById('sem-search-clear').style.display = 'flex';
        runSearch();
    }
    /**
     *
     */
    function runSearch() {
        var offset = (state.page - 1) * PAGE_SIZE;
        showListLoading(true);
        var params = {action: 'server_search', folder: state.folder, query: state.searchQuery, limit: PAGE_SIZE, offset: offset};
        ajax(params, function(data) {
            showListLoading(false);
            if (!data.success) {
                renderError(data.message || data.error || str('error_search')); return;
            }
            state.total = data.total || 0;
            state.allMessages = data.messages || [];
            renderMessageList(state.allMessages, true);
            updatePagination(state.total, offset);
            document.getElementById('sem-folder-title').textContent = str('searchresults', state.searchQuery);
            document.getElementById('sem-folder-unread').style.display = 'none';
        });
    }
    /**
     *
     */
    function clearSearch() {
        state.isSearch = false;
        state.searchQuery = '';
        state.page = 1;
        document.getElementById('sem-search-input').value = '';
        document.getElementById('sem-search-clear').style.display = 'none';
        loadFolder(state.folder, null, true);
    }
    // ── Message list rendering ─────────────────────────────────────────────
    /**
     *
     * @param {*} messages
     * @param {*} isSearch
     */
    function renderMessageList(messages, isSearch) {
        var el = document.getElementById('sem-message-list');
        if (!messages.length) {
            var emptyTitle = isSearch ? str('search_noresults') : str('folder_empty', folderLabel(state.folder));
            var emptySub = isSearch ? str('search_noresults_help') : str('folder_empty_help');
            el.innerHTML = '<div class="sem-empty-state">' +
          '<div class="sem-empty-icon">&#9993;</div>' +
          '<div class="sem-empty-title">' + esc(emptyTitle) + '</div>' +
          '<div class="sem-empty-sub">' + esc(emptySub) + '</div>' +
          '</div>';
            return;
        }
        var html = '';
        for (var i = 0; i < messages.length; i++) {
            var m = messages[i];
            var cls = 'sem-message-row' + (m.seen ? '' : ' sem-unread');
            var starCls = 'sem-msg-star' + (m.flagged ? ' sem-msg-star-active' : '');
            html += '<div class="' + cls + '" data-msgno="' + m.msgno + '" data-flagged="' + (m.flagged ? '1' : '0') + '">' +
          '<div class="' + starCls + '" title="' + esc(str('star')) + '" data-sem-action="toggleFlag"' +
            ' data-sem-arg="' + m.msgno + '">&#9733;</div>' +
          '<div class="sem-msg-body" data-sem-action="openMessage" data-sem-arg="' + m.msgno + '">' +
            '<div class="sem-msg-top">' +
              '<span class="sem-msg-from">' + esc(m.from) + '</span>' +
              '<span class="sem-msg-subject">' + esc(m.subject) + '</span>' +
              '<span class="sem-msg-date">' + esc(m.date) + '</span>' +
            '</div>' +
          '</div>' +
          (!m.seen ? '<div class="sem-msg-dot"></div>' : '') +
        '</div>';
        }
        el.innerHTML = html;
    }
    // ── Open / close message ───────────────────────────────────────────────
    /**
     *
     * @param {*} msgno
     */
    function openMessage(msgno) {
        state.openMsgno = msgno;
        state.openMsg = null;
        var detail = document.getElementById('sem-detail-pane');
        detail.style.display = 'flex';
        document.getElementById('sem-detail-header').innerHTML = '';
        document.getElementById('sem-detail-content').innerHTML = '';
        document.getElementById('sem-attachments-panel').style.display = 'none';
        document.getElementById('sem-detail-loading').style.display = 'flex';
        document.getElementById('sem-move-menu').style.display = 'none';
        buildMoveMenu();
        ajax({action: 'get_message', msgno: msgno, folder: state.folder}, function(data) {
            document.getElementById('sem-detail-loading').style.display = 'none';
            if (!data.success) {
                document.getElementById('sem-detail-content').innerHTML = '<p class="text-danger">' + esc(data.message) + '</p>';
                return;
            }
            var msg = data.message;
            state.openMsg = msg;
            // A message in the Drafts folder is not something to read — it is an
            // unfinished message, so reopen it in the compose editor.
            if (isDraftsFolder(state.folder) && CAN_SEND) {
                editDraft(msg);
                return;
            }
            document.getElementById('sem-detail-header').innerHTML =
          '<div class="sem-detail-subject">' + esc(msg.subject) + '</div>' +
          '<div class="sem-detail-meta">' +
            '<div class="sem-detail-meta-row"><span class="sem-detail-meta-label">' + esc(str('label_from')) + '</span>' +
            '<span class="sem-detail-meta-value">' + esc(msg.from_name) + ' &lt;' + esc(msg.from_email) + '&gt;' + '</span></div>' +
            '<div class="sem-detail-meta-row"><span class="sem-detail-meta-label">' + esc(str('label_to')) + '</span>' +
            '<span class="sem-detail-meta-value">' + esc(msg.to) + '</span></div>' +
            (msg.cc ? '<div class="sem-detail-meta-row"><span class="sem-detail-meta-label">' + esc(str('label_cc')) + '</span>' +
            '<span class="sem-detail-meta-value">' + esc(msg.cc) + '</span></div>' : '') +
            '<div class="sem-detail-meta-row"><span class="sem-detail-meta-label">' + esc(str('label_date')) + '</span>' +
            '<span class="sem-detail-meta-value">' + esc(msg.date) + '</span></div>' +
          '</div>';
            if (msg.body_html) {
                var iframe = document.createElement('iframe');
                iframe.className = 'sem-detail-iframe';
                iframe.sandbox = 'allow-popups allow-popups-to-escape-sandbox';
                iframe.srcdoc = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>' +
            'body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;font-size:14px;color:#111827;' +
            'padding:4px;margin:0;word-break:break-word;}' +
            'img{max-width:100%;height:auto;}a{color:#2563eb;}' +
            '</style></head><body>' + msg.body_html + '</body></html>';
                var content = document.getElementById('sem-detail-content');
                content.innerHTML = '';
                content.appendChild(iframe);
                // Auto-resize iframe.
                iframe.onload = function() {
                    try {
                        var h = iframe.contentDocument.body.scrollHeight;
                        iframe.style.height = Math.max(h + 20, 200) + 'px';
                    } catch (e) {
                        iframe.style.height = '400px';
                    }
                };
            } else {
                document.getElementById('sem-detail-content').innerHTML =
            '<div class="sem-detail-plain">' + esc(msg.body_plain || str('message_empty')) + '</div>';
            }
            if (msg.attachments && msg.attachments.length) {
                var ap = document.getElementById('sem-attachments-panel');
                var list = document.getElementById('sem-attachments-list');
                var ahtml = '';
                for (var i = 0; i < msg.attachments.length; i++) {
                    var a = msg.attachments[i];
                    ahtml += '<div class="sem-attachment-chip">' +
              '<span class="sem-attachment-name" title="' + esc(a.filename) + '">' + esc(a.filename) + '</span>' +
              '<span class="sem-attach-size" style="font-size:11px;color:#9ca3af;flex-shrink:0">' + formatSize(a.size) + '</span>' +
              '<button class="sem-attachment-dl" data-sem-action="downloadAttachment" data-sem-arg="' + esc(a.partnum) + '"' +
                ' data-filename="' + esc(a.filename) + '">' + esc(str('download')) + '</button>' +
            '</div>';
                }
                list.innerHTML = ahtml;
                ap.style.display = 'block';
            }
            // Mark row as read.
            var rows = document.querySelectorAll('.sem-message-row');
            for (var r = 0; r < rows.length; r++) {
                if (parseInt(rows[r].dataset.msgno, 10) === msgno) {
                    rows[r].classList.remove('sem-unread');
                    var dot = rows[r].querySelector('.sem-msg-dot');
                    if (dot) {
                        dot.style.display = 'none';
                    }
                }
            }
        });
    }
    /**
     *
     */
    function closeMessage() {
        document.getElementById('sem-detail-pane').style.display = 'none';
        state.openMsgno = null;
        state.openMsg = null;
    }
    // ── Star / flag ────────────────────────────────────────────────────────
    /**
     *
     * @param {*} msgno
     * @param {*} starEl
     * @param {*} ev
     */
    function toggleFlag(msgno, starEl, ev) {
        if (ev) {
            ev.stopPropagation();
        }
        var row = starEl.parentNode;
        var flagged = row.dataset.flagged !== '1';
        row.dataset.flagged = flagged ? '1' : '0';
        starEl.classList.toggle('sem-msg-star-active', flagged);
        ajax({action: 'toggle_flag', msgno: msgno, folder: state.folder, flagged: flagged ? 1 : 0}, noop);
    }
    // ── Mark unread ────────────────────────────────────────────────────────
    /**
     *
     */
    function markUnread() {
        if (!state.openMsgno) {
            return;
        }
        ajax({action: 'mark_read', msgno: state.openMsgno, folder: state.folder, read: 0}, function(data) {
            if (!data.success) {
                return;
            }
            var rows = document.querySelectorAll('.sem-message-row');
            for (var r = 0; r < rows.length; r++) {
                if (parseInt(rows[r].dataset.msgno, 10) === state.openMsgno) {
                    rows[r].classList.add('sem-unread');
                }
            }
            closeMessage();
        });
    }
    // ── Move to folder ─────────────────────────────────────────────────────
    /**
     *
     */
    function buildMoveMenu() {
        var menu = document.getElementById('sem-move-menu');
        var html = '';
        var known = ['INBOX', 'Sent', 'Drafts', 'Trash', 'Spam'];
        var all = known.concat(state.folders.filter(function(f) {
            return known.indexOf(f) < 0;
        }));
        for (var i = 0; i < all.length; i++) {
            if (all[i] === state.folder) {
                continue;
            }
            html += '<button class="sem-move-option" data-sem-action="moveToFolder" data-sem-arg="' + esc(all[i]) + '">' +
          esc(folderLabel(all[i])) + '</button>';
        }
        menu.innerHTML = html || '<div class="sem-move-none">' + esc(str('folders_noother')) + '</div>';
    }
    /**
     *
     */
    function toggleMoveMenu() {
        var menu = document.getElementById('sem-move-menu');
        menu.style.display = menu.style.display === 'none' ? 'block' : 'none';
    }
    /**
     * Remove a message row from the list DOM, decrement state.total, and
     * refresh the current page if the page is now empty.
     * Called by both moveToFolder and deleteCurrentMessage.
     * @param {*} msgno
     */
    function removeRowAndUpdateCount(msgno) {
        var rows = document.querySelectorAll('.sem-message-row');
        for (var r = 0; r < rows.length; r++) {
            if (parseInt(rows[r].dataset.msgno, 10) === msgno) {
                rows[r].parentNode.removeChild(rows[r]);
            }
        }
        state.total = Math.max(0, state.total - 1);
        var remaining = document.querySelectorAll('.sem-message-row').length;
        if (remaining === 0 && state.total > 0) {
        // Last item on a mid-set page; back up one page then reload.
            state.page = Math.max(1, state.page - 1);
            if (state.isSearch) {
                runSearch();
            } else {
                loadFolder(state.folder, null, false);
            }
        } else if (remaining === 0) {
        // Folder is now empty — reload to show the empty-state message.
            if (state.isSearch) {
                runSearch();
            } else {
                loadFolder(state.folder, null, true);
            }
        } else {
        // Update the x–y of N info text without a full reload.
            var offset = (state.page - 1) * PAGE_SIZE;
            document.getElementById('sem-page-info').textContent =
          (offset + 1) + '–' + Math.min(offset + remaining, state.total) + ' of ' + state.total;
        }
    }
    /**
     *
     * @param {*} toFolder
     */
    function moveToFolder(toFolder) {
        if (!state.openMsgno) {
            return;
        }
        document.getElementById('sem-move-menu').style.display = 'none';
        var msgno = state.openMsgno;
        ajax({action: 'move_message', msgno: msgno, fromfolder: state.folder, tofolder: toFolder}, function(data) {
            if (!data.success) {
                showError(data.message);
                return;
            }
            closeMessage();
            removeRowAndUpdateCount(msgno);
        });
    }
    // ── Delete ─────────────────────────────────────────────────────────────
    /**
     *
     */
    function deleteCurrentMessage() {
        if (!state.openMsgno) {
            return;
        }
        var msgno = state.openMsgno;
        confirmThen(str('delete_confirm'), str('delete'), function() {
            doDeleteMessage(msgno);
        });
    }
    /**
     *
     * @param {*} msgno
     */
    function doDeleteMessage(msgno) {
        ajax({action: 'delete_message', msgno: msgno, folder: state.folder}, function(data) {
            if (!data.success) {
                showError(data.message);
                return;
            }
            closeMessage();
            removeRowAndUpdateCount(msgno);
        });
    }
    // ── Attachment download ────────────────────────────────────────────────
    /**
     *
     * @param {*} msgno
     * @param {*} partnum
     * @param {*} filename
     */
    function downloadAttachment(msgno, partnum, filename) {
        ajax({action: 'get_attachment', msgno: msgno, partnum: partnum, folder: state.folder}, function(data) {
            if (!data.success) {
                showError(data.message);
                return;
            }
            try {
                var binary = atob(data.data);
                var bytes = new Uint8Array(binary.length);
                for (var i = 0; i < binary.length; i++) {
                    bytes[i] = binary.charCodeAt(i);
                }
                var blob = new Blob([bytes], {type: data.mime || 'application/octet-stream'});
                var url = URL.createObjectURL(blob);
                var a = document.createElement('a');
                a.href = url;
                a.download = data.filename || filename;
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                setTimeout(function() {
                    URL.revokeObjectURL(url);
                }, 5000);
            } catch (e) {
                showError(str('error_download', e.message));
            }
        });
    }
    // ── Compose / Reply ────────────────────────────────────────────────────
    /**
     * Build editor HTML: one blank line for typing, then optional signature,
     * then the optional quoted block. This is the single source of truth for
     * compose content so signature is consistent across new/reply/forward.
     * @param {*} quote
     */
    function composeBody(quote) {
        var sigHtml = '';
        if (state.signature) {
            sigHtml = '<br><div contenteditable="false" style="border-top:1px solid #e5e7eb;padding-top:6px;margin-top:6px;' +
          'color:#6b7280;font-size:12px;white-space:pre-wrap;">' + esc(state.signature) + '</div>';
        }
        return '<p><br></p>' + sigHtml + (quote || '');
    }
    /**
     *
     */
    function openCompose() {
        // Never throw away unsent content: if the pane was closed with a draft still
        // in it, reopen that draft instead of starting a blank message.
        if (state.composeHasContent && composeHasSubstance()) {
            showCompose();
            setDraftStatus(str('draft_restored'));
            document.getElementById('sem-compose-to').focus();
            return;
        }
        resetCompose();
        newDraftId();
        document.getElementById('sem-compose-title').textContent = str('compose_new');
        setEditorContent(composeBody(''));
        showCompose();
        document.getElementById('sem-compose-to').focus();
    }
    // ── Draft engine ───────────────────────────────────────────────────────
    /**
     * Show the compose pane and start autosave + baseline tracking.
     */
    function showCompose() {
        document.getElementById('sem-compose-backdrop').style.display = 'block';
        document.getElementById('sem-compose-pane').style.display = 'flex';
        state.composeOpen = true;
        startAutosave();
    }
    /**
     *
     */
    function newDraftId() {
        state.draftId = 'd' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8);
        state.editingDraft = null;
        state.draftBaseline = composeSnapshot();
        state.composeHasContent = false;
        setDraftStatus('');
        return state.draftId;
    }
    /** Serialised compose content — used to detect real changes. */
    function composeSnapshot() {
        return JSON.stringify({
            to:      document.getElementById('sem-compose-to').value.trim(),
            cc:      document.getElementById('sem-compose-cc').value.trim(),
            subject: document.getElementById('sem-compose-subject').value.trim(),
            body:    getEditorContent()
        });
    }
    /** True when the pane holds content that differs from the last saved state. */
    function composeIsDirty() {
        return composeSnapshot() !== state.draftBaseline;
    }
    /** True when there is something worth keeping (not just an empty shell). */
    function composeHasSubstance() {
        var snap = JSON.parse(composeSnapshot());
        if (snap.to || snap.cc || snap.subject) {
            return true;
        }
        // Strip the auto-inserted signature/quote wrapper before judging the body.
        var tmp = document.createElement('div');
        tmp.innerHTML = snap.body || '';
        var sigs = tmp.querySelectorAll('[contenteditable="false"]');
        for (var i = 0; i < sigs.length; i++) {
            sigs[i].parentNode.removeChild(sigs[i]);
        }
        return tmp.textContent.replace(/[\s\u00a0]/g, '') !== '';
    }
    /**
     *
     * @param {*} text
     * @param {*} isError
     */
    function setDraftStatus(text, isError) {
        var el = document.getElementById('sem-draft-status');
        if (!el) {
            return;
        }
        el.textContent = text || '';
        el.style.color = isError ? '#dc2626' : '#6b7280';
    }
    /**
     *
     */
    function startAutosave() {
        stopAutosave();
        state.draftTimer = setInterval(function() {
            if (state.composeOpen && composeIsDirty() && composeHasSubstance()) {
                saveDraft(true);
            }
        }, DRAFT_AUTOSAVE_MS);
    }
    /**
     *
     */
    function stopAutosave() {
        if (state.draftTimer) {
            clearInterval(state.draftTimer); state.draftTimer = null;
        }
    }
    /**
     * Save the compose contents to the mailbox's IMAP Drafts folder on the mail
     * server, so the draft shows up in Drafts here, in cPanel/Roundcube webmail
     * and in any other mail client.
     *
     * @param {boolean} silent  true for autosave / close (no button state change)
     * @param {function} done   optional callback(success)
     */
    function saveDraft(silent, done) {
        if (state.draftSaving) {
            if (done) {
                done(false);
            } return;
        }
        if (!composeHasSubstance()) {
            setDraftStatus('');
            if (done) {
                done(false);
            }
            return;
        }
        if (!state.draftId) {
            newDraftId();
        }
        var snap = JSON.parse(composeSnapshot());
        var btn = document.querySelector('.sem-savedraft-btn');
        state.draftSaving = true;
        if (!silent && btn) {
            btn.disabled = true;
            document.getElementById('sem-savedraft-label').textContent = str('savingdraft');
        }
        setDraftStatus(str('draft_saving'));
        var wasEditing = state.editingDraft;
        ajax({
            action:  'save_draft',
            draftid: state.draftId,
            to:      snap.to,
            cc:      snap.cc,
            subject: snap.subject,
            body:    snap.body
        }, function(data) {
            state.draftSaving = false;
            if (!silent && btn) {
                btn.disabled = false;
                document.getElementById('sem-savedraft-label').textContent = str('savedraft');
            }
            if (!data.success) {
                setDraftStatus(data.message || str('draft_savefailed'), true);
                // A silent save (autosave, or closing the pane) hides the compose pane,
                // so the status line above would never be seen. Keep the browser backup
                // and surface the recovery bar instead, so the draft is never lost
                // without the student being told.
                saveLocalBackup();
                if (silent) {
                    var bar = document.getElementById('sem-draft-recover');
                    if (bar) {
                        document.getElementById('sem-draft-recover-text').textContent =
                data.message || str('draft_savefailed');
                        bar.style.display = 'flex';
                    }
                }
                if (done) {
                    done(false);
                }
                return;
            }
            // Saved copy is now authoritative — clear the browser-local backup.
            state.draftBaseline = composeSnapshot();
            state.composeHasContent = true;
            clearLocalBackup();
            setDraftStatus(str('draft_savedto', {folder: data.folder || '', time: data.saved_at || ''}));
            // If this draft came from an existing message in the Drafts folder, remove
            // that older copy now that the new revision is filed.
            if (wasEditing && wasEditing.msgno) {
                state.editingDraft = null;
                ajax({action: 'delete_message', msgno: wasEditing.msgno, folder: wasEditing.folder}, noop);
            }
            // Only refresh the list when compose is closed — refreshing mid-edit
            // would hide the pane the student is typing in.
            if (isDraftsFolder(state.folder) && !state.composeOpen) {
                refreshFolder();
            }
            if (done) {
                done(true);
            }
        });
    }
    /**
     *
     */
    function saveDraftNow() {
        saveDraft(false);
    }
    /**
     * Is this folder name the server's Drafts folder?
     * @param {*} name
     */
    function isDraftsFolder(name) {
        return String(name || '').replace(/^INBOX[./]/i, '').toLowerCase().indexOf('draft') >= 0;
    }
    /**
     *
     * @param {*} name
     */
    function isSentFolder(name) {
        return String(name || '').replace(/^INBOX[./]/i, '').toLowerCase().indexOf('sent') >= 0;
    }
    // ── Browser-local backup (survives an accidental tab close / crash) ─────
    /**
     *
     */
    function saveLocalBackup() {
        try {
            if (!composeHasSubstance()) {
                clearLocalBackup(); return;
            }
            var snap = JSON.parse(composeSnapshot());
            snap.draftId = state.draftId;
            snap.at = new Date().toISOString();
            window.localStorage.setItem(DRAFT_BACKUP_KEY, JSON.stringify(snap));
        } catch (e) { /* Storage unavailable — server draft is the real safety net */ }
    }
    /**
     *
     */
    function clearLocalBackup() {
        try {
            window.localStorage.removeItem(DRAFT_BACKUP_KEY);
        } catch (e) {
        // Browser storage is not available: nothing to keep.
        }
    }
    /**
     *
     */
    function readLocalBackup() {
        try {
            var raw = window.localStorage.getItem(DRAFT_BACKUP_KEY);
            return raw ? JSON.parse(raw) : null;
        } catch (e) {
            return null;
        }
    }
    /**
     *
     */
    function offerLocalDraft() {
        var b = readLocalBackup();
        if (!b) {
            return;
        }
        var bar = document.getElementById('sem-draft-recover');
        if (!bar) {
            return;
        }
        var when = '';
        try {
            when = new Date(b.at).toLocaleString();
        } catch (e) {
        // Browser storage is not available: nothing to keep.
        }
        document.getElementById('sem-draft-recover-text').textContent = (b.subject || when)
            ? str('draft_unsaveddetail', {subject: b.subject || '', time: when})
            : str('draft_unsaved');
        bar.style.display = 'flex';
    }
    /**
     *
     */
    function restoreLocalDraft() {
        var b = readLocalBackup();
        document.getElementById('sem-draft-recover').style.display = 'none';
        if (!b) {
            return;
        }
        resetCompose();
        state.draftId = b.draftId || null;
        if (!state.draftId) {
            newDraftId();
        }
        state.editingDraft = null;
        document.getElementById('sem-compose-title').textContent = str('compose_draft');
        document.getElementById('sem-compose-to').value = b.to || '';
        document.getElementById('sem-compose-cc').value = b.cc || '';
        document.getElementById('sem-compose-subject').value = b.subject || '';
        setEditorContent(b.body || composeBody(''));
        state.draftBaseline = ''; // Force it to count as unsaved
        state.composeHasContent = true;
        showCompose();
        setDraftStatus(str('draft_restoredlocal'));
    }
    /**
     *
     */
    function dismissLocalDraft() {
        clearLocalBackup();
        document.getElementById('sem-draft-recover').style.display = 'none';
    }
    /**
     * Load an existing message from the Drafts folder back into compose.
     * @param {*} msg
     */
    function editDraft(msg) {
        resetCompose();
        newDraftId();
        state.editingDraft = {msgno: msg.msgno, folder: state.folder};
        document.getElementById('sem-compose-title').textContent = str('compose_draft');
        document.getElementById('sem-compose-to').value = stripAddrNames(msg.to || '');
        document.getElementById('sem-compose-cc').value = stripAddrNames(msg.cc || '');
        document.getElementById('sem-compose-subject').value = msg.subject === '(no subject)' ? '' : (msg.subject || '');
        setEditorContent(msg.body_html || ('<p>' + esc(msg.body_plain || '') + '</p>'));
        state.draftBaseline = composeSnapshot();
        state.composeHasContent = true;
        document.getElementById('sem-detail-pane').style.display = 'none';
        showCompose();
        setDraftStatus(str('draft_editing'));
    }
    /**
     * "Name <a@b.c>, Other <d@e.f>" → "a@b.c, d@e.f"
     * @param {*} list
     */
    function stripAddrNames(list) {
        return String(list || '').split(',').map(function(a) {
            var m = a.match(/<([^>]+)>/);
            return (m ? m[1] : a).trim();
        }).filter(function(a) {
            return a !== '';
        }).join(', ');
    }
    /**
     *
     */
    function openReply() {
        if (!state.openMsg) {
            return;
        }
        stashUnsentDraft();
        resetCompose();
        newDraftId();
        document.getElementById('sem-compose-title').textContent = str('compose_reply');
        document.getElementById('sem-compose-to').value = state.openMsg.from_email;
        document.getElementById('sem-compose-subject').value = prefixSubject('Re', state.openMsg.subject);
        setEditorContent(composeBody(quoteHtml(state.openMsg)));
        showCompose();
    }
    /**
     *
     */
    function openReplyAll() {
        if (!state.openMsg) {
            return;
        }
        stashUnsentDraft();
        resetCompose();
        newDraftId();
        document.getElementById('sem-compose-title').textContent = str('compose_replyall');
        var addrs = [];
        var src = (state.openMsg.from_email || '') + ',' + (state.openMsg.to || '') + ',' + (state.openMsg.cc || '');
        var parts = src.split(',');
        for (var i = 0; i < parts.length; i++) {
            var a = parts[i].trim().replace(/^.*<|>$/g, '').trim();
            if (a && a.toLowerCase() !== MY_EMAIL.toLowerCase() && addrs.indexOf(a) < 0) {
                addrs.push(a);
            }
        }
        document.getElementById('sem-compose-to').value = addrs.join(', ');
        document.getElementById('sem-compose-subject').value = prefixSubject('Re', state.openMsg.subject);
        setEditorContent(composeBody(quoteHtml(state.openMsg)));
        showCompose();
    }
    /**
     *
     */
    function openForward() {
        if (!state.openMsg) {
            return;
        }
        stashUnsentDraft();
        resetCompose();
        newDraftId();
        document.getElementById('sem-compose-title').textContent = str('compose_forward');
        document.getElementById('sem-compose-subject').value = prefixSubject('Fwd', state.openMsg.subject);
        setEditorContent(composeBody(quoteHtml(state.openMsg)));
        showCompose();
        document.getElementById('sem-compose-to').focus();
    }
    /**
     * Close the compose pane WITHOUT losing anything.
     *
     * Clicking the backdrop, the X, or switching folders no longer discards the
     * message: the content is saved to the server Drafts folder and also kept in
     * the pane, so reopening Compose brings it straight back.
     */
    function closeCompose() {
        hideCompose();
        if (composeHasSubstance()) {
            state.composeHasContent = true;
            saveLocalBackup();
            if (composeIsDirty()) {
                saveDraft(true);
            }
        } else {
            state.composeHasContent = false;
        }
    }
    /** Hide the pane only — no state changes. */
    function hideCompose() {
        document.getElementById('sem-compose-pane').style.display = 'none';
        document.getElementById('sem-compose-backdrop').style.display = 'none';
        state.composeOpen = false;
        stopAutosave();
    }
    /**
     * Save any unsent content before compose is reused for a reply/forward, so a
     * half-written message is never overwritten.
     */
    function stashUnsentDraft() {
        if (state.composeHasContent && composeIsDirty() && composeHasSubstance()) {
            saveLocalBackup();
            saveDraft(true);
        }
    }
    /** Explicit "Discard" — throws the draft away everywhere, with confirmation. */
    function discardCompose() {
        if (composeHasSubstance()) {
            confirmThen(str('draft_discardconfirm'), str('discard'), doDiscardCompose);
            return;
        }
        doDiscardCompose();
    }
    /**
     *
     */
    function doDiscardCompose() {
        var id = state.draftId;
        var old = state.editingDraft;
        hideCompose();
        resetCompose();
        setEditorContent('');
        state.composeHasContent = false;
        state.editingDraft = null;
        state.draftBaseline = composeSnapshot();
        clearLocalBackup();
        setDraftStatus('');
        if (id) {
            ajax({action: 'delete_draft', draftid: id}, noop);
        }
        if (old && old.msgno) {
            ajax({action: 'delete_message', msgno: old.msgno, folder: old.folder}, function() {
                if (isDraftsFolder(state.folder)) {
                    refreshFolder();
                }
            });
        }
    }
    /**
     *
     */
    function resetCompose() {
        document.getElementById('sem-compose-to').value = '';
        document.getElementById('sem-compose-cc').value = '';
        document.getElementById('sem-compose-subject').value = '';
        document.getElementById('sem-send-status').textContent = '';
        // Clear file attachments.
        var fileInput = document.getElementById('sem-attach-input');
        if (fileInput) {
            fileInput.value = ''; state.attachedFiles = [];
        }
        var chips = document.getElementById('sem-attach-chips');
        if (chips) {
            chips.innerHTML = ''; chips.style.display = 'none';
        }
        closeSigEdit();
        updateSigPreview();
    }
    /**
     *
     * @param {*} prefix
     * @param {*} subject
     */
    function prefixSubject(prefix, subject) {
        var s = subject || '';
        if (s.toLowerCase().indexOf(prefix.toLowerCase() + ':') === 0) {
            return s;
        }
        return prefix + ': ' + s;
    }
    /**
     *
     * @param {*} msg
     */
    function quoteHtml(msg) {
        var quoteHead = '<br><br><div style="border-left:3px solid #d1d5db;padding-left:12px;margin-top:12px;' +
        'color:#6b7280;font-size:13px;">' +
        '<p style="margin:0 0 8px">' + str('quote_header', {name: esc(msg.from_name), date: esc(msg.date)}) + '</p>';
        var body = msg.body_html
            ? msg.body_html
            : '<pre style="white-space:pre-wrap;font-size:13px">' + esc(msg.body_plain || '') + '</pre>';
        return quoteHead + body + '</div>';
    }
    // ── Rich text editor ───────────────────────────────────────────────────
    /**
     *
     * @param {*} cmd
     */
    function execCmd(cmd) {
        document.getElementById('sem-compose-editor').focus();
        document.execCommand(cmd, false, null);
    }
    /**
     *
     */
    function insertOrderedList() {
        document.getElementById('sem-compose-editor').focus();
        document.execCommand('insertOrderedList', false, null);
    }
    /**
     *
     */
    function insertUnorderedList() {
        document.getElementById('sem-compose-editor').focus();
        document.execCommand('insertUnorderedList', false, null);
    }
    /**
     *
     */
    function insertLink() {
        // eslint-disable-next-line no-alert
        var url = window.prompt(str('insertlink_prompt'));
        if (url) {
            if (!/^https?:\/\//i.test(url)) {
                url = 'https://' + url;
            }
            document.getElementById('sem-compose-editor').focus();
            document.execCommand('createLink', false, url);
        }
    }
    /**
     *
     */
    function getEditorContent() {
        return document.getElementById('sem-compose-editor').innerHTML || '';
    }
    /**
     *
     * @param {*} html
     */
    function setEditorContent(html) {
        var editor = document.getElementById('sem-compose-editor');
        editor.innerHTML = cleanHtml(html);
        syncEditorEmpty(editor);
    }
    /**
     *
     * @param {*} editor
     */
    function syncEditorEmpty(editor) {
        editor = editor || document.getElementById('sem-compose-editor');
        editor.classList.toggle('is-empty', !editor.textContent.trim());
    }
    // ── Signature management ───────────────────────────────────────────────
    /**
     *
     */
    function openSigEdit() {
        document.getElementById('sem-sig-editor-wrap').style.display = 'block';
        document.getElementById('sem-sig-textarea').value = state.signature;
        document.getElementById('sem-sig-edit-btn').textContent = str('close');
    }
    /**
     *
     */
    function closeSigEdit() {
        document.getElementById('sem-sig-editor-wrap').style.display = 'none';
        document.getElementById('sem-sig-saved-msg').style.display = 'none';
        document.getElementById('sem-sig-edit-btn').textContent = str('edit');
    }
    /**
     *
     */
    function saveSignature() {
        var sig = document.getElementById('sem-sig-textarea').value;
        ajax({action: 'save_signature', signature: sig}, function(data) {
            if (!data.success) {
                showError(data.message);
                return;
            }
            state.signature = sig;
            updateSigPreview();
            var saved = document.getElementById('sem-sig-saved-msg');
            saved.style.display = 'inline';
            setTimeout(function() {
                saved.style.display = 'none'; closeSigEdit();
            }, 1800);
        });
    }
    /**
     *
     */
    function updateSigPreview() {
        var el = document.getElementById('sem-sig-preview');
        el.textContent = state.signature || str('signature_none');
    }
    // ── Send message ───────────────────────────────────────────────────────
    /**
     *
     */
    function sendMessage() {
        var to = document.getElementById('sem-compose-to').value.trim();
        var cc = document.getElementById('sem-compose-cc').value.trim();
        var subject = document.getElementById('sem-compose-subject').value.trim();
        var body = getEditorContent();
        if (!to) {
            showError(str('error_norecipient'));
            return;
        }
        if (!subject) {
            showError(str('error_nosubject'));
            return;
        }
        var btn = document.querySelector('.sem-send-btn');
        var status = document.getElementById('sem-send-status');
        btn.disabled = true;
        document.getElementById('sem-send-label').textContent = str('sending');
        status.textContent = '';
        status.style.color = '';
        var fileInput = document.getElementById('sem-attach-input');
        var hasFiles = fileInput && fileInput.files && fileInput.files.length > 0;
        /**
         *
         * @param {*} data
         */
        function handleResponse(data) {
            btn.disabled = false;
            document.getElementById('sem-send-label').textContent = str('send');
            if (data.success) {
                status.textContent = str('sent');
                status.style.color = '#16a34a';
                // The message is out and the server files a copy in the mailbox's Sent
                // folder, so the draft it came from is no longer needed.
                var oldDraft = state.editingDraft;
                state.editingDraft = null;
                state.draftId = null;
                state.composeHasContent = false;
                clearLocalBackup();
                // Report whether the server managed to file the copy in Sent, rather
                // than assuming it did.
                if (data.sent_filed) {
                    setDraftStatus(data.sent_folder
                        ? str('sent_filedto', data.sent_folder)
                        : str('sent_filed'));
                } else {
                    setDraftStatus(str('sent_notfiled'), true);
                }
                if (oldDraft && oldDraft.msgno) {
                    ajax({action: 'delete_message', msgno: oldDraft.msgno, folder: oldDraft.folder}, noop);
                }
                setTimeout(function() {
                    hideCompose();
                    resetCompose();
                    setEditorContent('');
                    state.draftBaseline = composeSnapshot();
                    setDraftStatus('');
                    // Give the server a moment to file the IMAP copy, then refresh if the
                    // student is looking at Sent or Drafts.
                    if (isSentFolder(state.folder) || isDraftsFolder(state.folder)) {
                        setTimeout(refreshFolder, 1200);
                    }
                }, 1400);
            } else {
                status.textContent = data.message || str('error_send');
                status.style.color = '#dc2626';
            }
        }
        if (hasFiles) {
        // Files present — must use FormData (multipart). Note: some WAFs block
        // multipart POSTs; without files we use URL-encoded to avoid this.
            var fd = new FormData();
            fd.append('action', 'send_message');
            fd.append('to', to);
            fd.append('cc', cc);
            fd.append('subject', subject);
            fd.append('body', body);
            if (state.draftId) {
                fd.append('draftid', state.draftId);
            }
            for (var i = 0; i < fileInput.files.length; i++) {
                fd.append('attachments[]', fileInput.files[i]);
            }
            ajaxForm(fd, handleResponse);
        } else {
        // No attachments — use standard URL-encoded POST (same as all other
        // actions). This avoids WAF rules that block multipart/form-data.
            ajax({action: 'send_message', to: to, cc: cc, subject: subject, body: body,
                draftid: state.draftId || ''}, handleResponse);
        }
    }
    // ── File attachment helpers ─────────────────────────────────────────────
    /**
     *
     */
    function triggerAttach() {
        var fi = document.getElementById('sem-attach-input');
        if (fi) {
            fi.click();
        }
    }
    /**
     *
     * @param {*} input
     */
    function handleFileAttach(input) {
        if (!input.files || !input.files.length) {
            return;
        }
        var chips = document.getElementById('sem-attach-chips');
        chips.style.display = 'flex';
        // Rebuild chips from all currently selected files.
        var html = '';
        for (var i = 0; i < input.files.length; i++) {
            var name = input.files[i].name;
            var size = formatSize(input.files[i].size);
            html += '<div class="sem-attach-chip">' +
          '<span class="sem-attach-chip-name" title="' + esc(name) + '">' + esc(name) + '</span>' +
          '<span style="font-size:10px;color:#93c5fd;flex-shrink:0">' + size + '</span>' +
        '</div>';
        }
        chips.innerHTML = html;
    }
    // ── Loading helpers ────────────────────────────────────────────────────
    /**
     *
     * @param {*} show
     */
    function showListLoading(show) {
        var el = document.getElementById('sem-list-loading');
        if (!el) {
            return;
        }
        if (show) {
            el.style.display = 'flex';
            document.getElementById('sem-message-list').innerHTML = '';
            document.getElementById('sem-message-list').appendChild(el);
        } else {
            el.style.display = 'none';
        }
    }
    /**
     *
     * @param {*} msg
     */
    function renderError(msg) {
        document.getElementById('sem-message-list').innerHTML =
        '<div class="sem-empty-state"><div style="color:#dc2626">' + esc(msg) + '</div></div>';
    }
    // ── Unread badge auto-refresh ──────────────────────────────────────────
    /**
     *
     */
    function refreshBadge() {
        ajax({action: 'get_unread', folder: 'INBOX'}, function(data) {
            if (!data.success) {
                return;
            }
            var badge = document.getElementById('badge-INBOX');
            if (!badge) {
                return;
            }
            if (data.unread > 0) {
                badge.textContent = data.unread;
                badge.style.display = 'inline-block';
            } else {
                badge.style.display = 'none';
            }
        });
    }
    // ── Folder list fetch (for Move To menu) ──────────────────────────────
    /**
     *
     */
    function fetchFolders() {
        ajax({action: 'get_folders'}, function(data) {
            if (data.success && data.folders) {
                state.folders = data.folders;
                renderExtraFolders(data.folders);
            }
        });
    }
    /**
     *
     * @param {*} name
     */
    function folderIcon(name) {
        var n = name.toLowerCase();
        if (n === 'inbox') {
            return '&#128229;';
        } // Inbox tray
        if (n.indexOf('sent') >= 0) {
            return '&#128228;';
        } // Outbox
        if (n.indexOf('draft') >= 0) {
            return '&#128196;';
        } // Page
        if (n.indexOf('trash') >= 0 || n.indexOf('deleted') >= 0 || n.indexOf('bin') >= 0) {
            return '&#128465;';
        } // Wastebasket
        if (n.indexOf('spam') >= 0 || n.indexOf('junk') >= 0) {
            return '&#128683;';
        } // No entry
        if (n.indexOf('archive') >= 0) {
            return '&#128450;';
        } // File cabinet
        return '&#128193;'; // Generic folder
    }
    /**
     *
     * @param {*} folders
     */
    function renderExtraFolders(folders) {
        var wrap = document.getElementById('sem-all-folders');
        if (!wrap) {
            return;
        }
        var html = '';
        // Standard folders in preferred order (case-insensitive match against what server returns).
        var standard = ['inbox', 'sent', 'drafts', 'trash', 'spam', 'junk', 'deleted'];
        var ordered = [],
            extras = [];
        // Separate standard from non-standard preserving server names.
        folders.forEach(function(f) {
            var lo = f.toLowerCase().replace(/^inbox\./i, '');
            var isStandard = standard.some(function(s) {
                return lo.indexOf(s) >= 0;
            });
            if (isStandard) {
                ordered.push(f);
            } else {
                extras.push(f);
            }
        });
        var all = ordered.concat(extras);
        var firstExtra = ordered.length; // Divider position
        all.forEach(function(f, idx) {
            if (idx === firstExtra && extras.length > 0) {
                html += '<div class="sem-folder-divider"></div>';
            }
            var isInbox = f.toUpperCase() === 'INBOX';
            var active = isInbox ? ' sem-folder-active' : '';
            var badgeHtml = isInbox ? '<span class="sem-folder-badge" id="badge-INBOX" style="display:none"></span>' : '';
            html += '<div class="sem-folder-item' + active + '" data-folder="' + esc(f) + '" data-sem-action="loadFolder"' +
          ' data-sem-arg="' + esc(f) + '">' +
          '<span class="sem-folder-icon">' + folderIcon(f) + '</span>' +
          '<span class="sem-folder-label">' + esc(folderLabel(f)) + '</span>' +
          badgeHtml +
        '</div>';
        });
        wrap.innerHTML = html || '<div class="sem-folder-loading">' + esc(str('folders_none')) + '</div>';
    }
    // ── Close move menu on outside click ──────────────────────────────────
    document.addEventListener('click', function(e) {
        var wrap = document.getElementById('sem-move-wrap');
        var menu = document.getElementById('sem-move-menu');
        if (menu && menu.style.display !== 'none') {
            if (!wrap || !wrap.contains(e.target)) {
                menu.style.display = 'none';
            }
        }
    });
    // ── Size formatter ─────────────────────────────────────────────────────
    /**
     *
     * @param {*} bytes
     */
    function formatSize(bytes) {
        if (!bytes) {
            return '';
        }
        if (bytes < 1024) {
            return bytes + ' B';
        }
        if (bytes < 1048576) {
            return Math.round(bytes / 1024) + ' KB';
        }
        return (bytes / 1048576).toFixed(1) + ' MB';
    }
    // ── Escape helpers ─────────────────────────────────────────────────────
    /**
     *
     * @param {*} s
     */
    function esc(s) {
        return String(s || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }
    // ── Mobile sidebar toggle ──────────────────────────────────────────────
    /**
     *
     */
    function toggleSidebar() {
        var sb = document.getElementById('sem-sidebar');
        var ov = document.getElementById('sem-mob-overlay');
        if (!sb) {
            return;
        }
        var open = sb.classList.contains('sem-sidebar-open');
        if (open) {
            sb.classList.remove('sem-sidebar-open');
            if (ov) {
                ov.classList.remove('sem-mob-overlay-open');
            }
        } else {
            sb.classList.add('sem-sidebar-open');
            if (ov) {
                ov.classList.add('sem-mob-overlay-open');
            }
        }
    }
    /**
     *
     */
    function closeSidebar() {
        var sb = document.getElementById('sem-sidebar');
        var ov = document.getElementById('sem-mob-overlay');
        if (sb) {
            sb.classList.remove('sem-sidebar-open');
        }
        if (ov) {
            ov.classList.remove('sem-mob-overlay-open');
        }
    }
    // ── Init ───────────────────────────────────────────────────────────────
    updateSigPreview();
    fetchFolders();
    loadFolder('INBOX', document.querySelector('.sem-folder-item[data-folder="INBOX"]'));
    refreshBadge();
    // Badge refresh every 10 minutes — minimal IMAP polling to keep server load low.
    // The message list itself only reloads on explicit user action (folder click / refresh button).
    setInterval(refreshBadge, 600000);
    // Keep compose editor placeholder in sync as the user types, and keep a
    // browser-local backup of the draft between server autosaves.
    document.getElementById('sem-compose-editor').addEventListener('input', function() {
        syncEditorEmpty(this);
        scheduleLocalBackup();
    });
    ['sem-compose-to', 'sem-compose-cc', 'sem-compose-subject'].forEach(function(id) {
        var el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', scheduleLocalBackup);
        }
    });
    /**
     *
     */
    function scheduleLocalBackup() {
        if (state.draftBackupT) {
            clearTimeout(state.draftBackupT);
        }
        state.draftBackupT = setTimeout(saveLocalBackup, 700);
    }
    // Last line of defence: warn before leaving the page with an unfiled draft,
    // and take one more local backup on the way out.
    window.addEventListener('beforeunload', function(e) {
        if (composeHasSubstance() && composeIsDirty()) {
            saveLocalBackup();
            e.preventDefault();
            e.returnValue = '';
            return '';
        }
        return undefined;
    });
    // Offer to recover anything left over from a previous visit.
    offerLocalDraft();

    // Actions of buttons and links in the mailbox (data-sem-action).
    var SEM = {
        loadFolder: function(arg, el) {
            closeSidebar();
            loadFolder(arg, el);
        },
        refreshFolder: refreshFolder,
        prevPage: prevPage,
        nextPage: nextPage,
        triggerSearch: triggerSearch,
        clearSearch: clearSearch,
        openMessage: function(arg) {
            openMessage(parseInt(arg, 10));
        },
        closeMessage: closeMessage,
        toggleFlag: function(arg, el, ev) {
            toggleFlag(parseInt(arg, 10), el, ev);
        },
        markUnread: markUnread,
        toggleMoveMenu: toggleMoveMenu,
        moveToFolder: function(arg) {
            moveToFolder(arg);
        },
        deleteCurrentMessage: deleteCurrentMessage,
        downloadAttachment: function(arg, el) {
            downloadAttachment(state.openMsgno, arg, el.dataset.filename);
        },
        openCompose: openCompose,
        saveDraftNow: saveDraftNow,
        restoreLocalDraft: restoreLocalDraft,
        dismissLocalDraft: dismissLocalDraft,
        openReply: openReply,
        openReplyAll: openReplyAll,
        openForward: openForward,
        closeCompose: function() {
            closeCompose();
        },
        discardCompose: discardCompose,
        execCmd: function(arg) {
            execCmd(arg);
        },
        insertOrderedList: insertOrderedList,
        insertUnorderedList: insertUnorderedList,
        insertLink: insertLink,
        openSigEdit: function() {
            if (document.getElementById('sem-sig-editor-wrap').style.display === 'block') {
                closeSigEdit();
            } else {
                openSigEdit();
            }
        },
        closeSigEdit: closeSigEdit,
        saveSignature: saveSignature,
        sendMessage: sendMessage,
        triggerAttach: triggerAttach,
        toggleSidebar: toggleSidebar,
        closeSidebar: closeSidebar,
    };
    mb.addEventListener('click', function(e) {
        var el = e.target.closest('[data-sem-action]');
        if (!el || !mb.contains(el) || !SEM[el.dataset.semAction]) {
            return;
        }
        if (el.dataset.semAction !== 'toggleFlag') {
            e.preventDefault();
        }
        SEM[el.dataset.semAction](el.dataset.semArg, el, e);
    });
    document.getElementById('sem-search-input').addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            triggerSearch();
        }
    });
    document.getElementById('sem-attach-input').addEventListener('change', function() {
        handleFileAttach(this);
    });
};
