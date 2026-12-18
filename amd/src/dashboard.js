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
 * Student Email Manager admin dashboard.
 *
 * Every server call goes through the plugin's external services
 * (local_studentemail_admin_*), which check the manage capability.
 *
 * @module     local_studentemail/dashboard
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
 * Escapes text for HTML.
 *
 * @param {*} value
 * @returns {string}
 */
const esc = (value) => String(value === undefined || value === null ? '' : value)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

/**
 * Calls one of the admin external services.
 *
 * @param {string} action Service name without the local_studentemail_admin_ prefix.
 * @param {Object} args
 * @param {Function} onResult Called with the decoded response.
 */
const call = (action, args, onResult) => {
    Ajax.call([{methodname: 'local_studentemail_admin_' + action, args: args}])[0]
        .then((result) => {
            onResult(JSON.parse(result.response));
            return null;
        })
        .catch((error) => {
            onResult({success: false, message: (error && error.message) || str('error_server')});
        });
};

/**
 * Asks for confirmation, then runs the callback.
 *
 * @param {string} message
 * @param {string} yesLabel
 * @param {Function} onConfirm
 * @param {Function} [onCancel]
 */
const confirmThen = (message, yesLabel, onConfirm, onCancel) => {
    Notification.saveCancelPromise(str('confirm'), message, yesLabel)
        .then(() => {
            onConfirm();
            return null;
        })
        .catch(() => {
            if (onCancel) {
                onCancel();
            }
        });
};

const state = {
    filter: 'all',
    search: '',
    page: 0,
    perPage: 50,
    total: 0,
    searchTimer: null,
    webmail: '',
};

/**
 * Shows a message in the alert area above the table.
 *
 * @param {string} message Text (escaped here) or trusted HTML when isHtml is true.
 * @param {string} type success or error
 * @param {boolean} [isHtml]
 */
const showAlert = (message, type, isHtml) => {
    const el = document.getElementById('sem-alert');
    el.className = 'sem-alert-area sem-alert sem-alert-' + (type === 'error' ? 'error' : 'success');
    el.innerHTML = isHtml ? message : esc(message);
    el.hidden = false;
    clearTimeout(el.semTimer);
    if (type === 'success') {
        el.semTimer = setTimeout(() => {
            el.hidden = true;
        }, 8000);
    }
};

/**
 * Shows the outcome of a call.
 *
 * @param {Object} resp
 */
const showResult = (resp) => showAlert(resp.message || '', resp.success ? 'success' : 'error');

/**
 * Builds a row action button.
 *
 * @param {string} label
 * @param {string} cls
 * @param {string} action
 * @param {*} arg
 * @param {string} title
 * @returns {string}
 */
const btn = (label, cls, action, arg, title) => '<button type="button" class="sem-btn ' + cls + '"'
    + ' data-sem-action="' + action + '" data-sem-arg="' + esc(arg) + '"'
    + (title ? ' title="' + esc(title) + '"' : '') + '>' + esc(label) + '</button>';

/**
 * The student's Moodle profile address, flagged when Moodle mails one mailbox
 * while the plugin has linked a different one.
 *
 * @param {Object} r Account row.
 * @param {string} linkedEmail
 * @returns {string}
 */
const profileLine = (r, linkedEmail) => {
    const profile = (r.moodle_email || '').toLowerCase();
    if (!profile) {
        return '';
    }
    const linked = (linkedEmail || '').toLowerCase();
    if (!linked || profile === linked) {
        return '<br><small class="sem-muted-light">' + esc(str('dash_moodleemail', r.moodle_email)) + '</small>';
    }
    return '<br><small class="sem-dq-warn" title="' + esc(str('dash_splitmail_tip')) + '">&#9888; '
        + esc(str('dash_moodlemails', r.moodle_email)) + '</small>';
};

/**
 * Action buttons of one account row.
 *
 * @param {Object} r
 * @param {string} status
 * @param {boolean} isLinked
 * @returns {string}
 */
const rowActions = (r, status, isLinked) => {
    let actions = '';
    if (!isLinked) {
        actions += btn(str('dash_create'), 'btn-create', 'doCreate', r.id, str('dash_create_tip'));
        actions += btn(str('dash_link'), 'btn-link', 'toggleLinkForm', r.id, str('dash_link_tip'));
        if (status === 'error') {
            actions = btn(str('dash_retry'), 'btn-create', 'doCreate', r.id, str('dash_retry_tip'))
                + btn(str('dash_link'), 'btn-link', 'toggleLinkForm', r.id, str('dash_link_tip'));
        }
        return actions;
    }
    if (status === 'active') {
        actions += btn(str('dash_suspend'), 'btn-suspend', 'doSuspend', r.id, str('dash_suspend_tip'));
        actions += btn(str('dash_archive'), 'btn-archive', 'doArchive', r.id, str('dash_archive_tip'));
        actions += btn(str('dash_resetpw'), 'btn-reset', 'doResetPW', r.id, str('dash_resetpw_tip'));
        actions += btn(str('dash_resend'), 'btn-reset', 'doResendWelcome', r.id, str('dash_resend_tip'));
        actions += btn(str('dash_testmailbox'), 'btn-bulk-outline', 'testImapStudent', r.id, str('dash_testmailbox_tip'));
        actions += btn(str('dash_relink'), 'btn-link', 'toggleLinkForm', r.id, str('dash_relink_tip'));
        actions += btn(str('dash_unlink'), 'btn-bulk-outline', 'doUnlink', r.id, str('dash_unlink_tip'));
        if (state.webmail) {
            actions += btn(str('dash_webmail'), 'btn-webmail', 'openWebmail', '', str('dash_webmail_tip'));
        }
    } else if (status === 'suspended') {
        actions += btn(str('dash_restore'), 'btn-restore', 'doRestore', r.id, str('dash_restore_tip'));
        actions += btn(str('dash_archive'), 'btn-archive', 'doArchive', r.id, str('dash_archive_tip'));
        actions += btn(str('dash_resetpw'), 'btn-reset', 'doResetPW', r.id, str('dash_resetpw_tip'));
    } else if (status === 'archived') {
        actions += btn(str('dash_restore'), 'btn-restore', 'doRestore', r.id, str('dash_restore_tip'));
        actions += btn(str('dash_resetpw'), 'btn-reset', 'doResetPW', r.id, str('dash_resetpw_tip'));
    }
    return actions;
};

/**
 * Renders the account table.
 *
 * @param {Array} records
 */
const renderTable = (records) => {
    const tbody = document.getElementById('sem-tbody');
    if (!records || records.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" class="sem-empty">' + esc(str('dash_nostudents')) + '</td></tr>';
        return;
    }
    const labels = {
        active: str('status_active'),
        suspended: str('status_suspended'),
        archived: str('status_archived'),
        error: str('status_error'),
        pending: str('status_pending'),
        none: str('status_none'),
    };
    let html = '';
    records.forEach((r) => {
        const email = r.provisioned_email || '';
        const status = r.status || 'none';
        const isLinked = !!email && status !== 'none' && status !== 'error';
        const linkForm = '<div class="sem-link-form" id="lf-' + r.id + '">'
            + '<span class="sem-link-loading" id="lf-loading-' + r.id + '">' + esc(str('dash_loadingaccounts')) + '</span>'
            + '<select id="lf-select-' + r.id + '" class="sem-link-select" data-userid="' + r.id + '" hidden></select>'
            + '<input type="email" placeholder="' + esc(str('dash_typeemail')) + '" id="lf-input-' + r.id + '" hidden>'
            + btn(str('dash_link'), 'btn-link sem-link-go', 'doLink', r.id, str('dash_link_typed'))
            + btn(str('cancel'), 'btn-bulk-outline', 'closeLinkForm', r.id, '')
            + '</div>';
        const emailCell = email ? esc(email) : '<span class="sem-muted">—</span>';
        html += '<tr>'
            + '<td><strong>' + esc(r.fullname) + '</strong><br><small class="sem-muted">' + esc(r.username)
            + (r.idnumber ? ' · ' + esc(r.idnumber) : '') + '</small>' + profileLine(r, email) + '</td>'
            + '<td>' + emailCell + '</td>'
            + '<td><span class="sem-badge badge-' + esc(status) + '">' + esc(labels[status] || status) + '</span></td>'
            + '<td class="sem-date-cell">' + (r.email_date ? esc(r.email_date) : '<span class="sem-muted-light">—</span>') + '</td>'
            + '<td><div class="sem-actions">' + rowActions(r, status, isLinked) + '</div>' + linkForm + '</td>'
            + '</tr>';
    });
    tbody.innerHTML = html;
};

/**
 * Updates the pagination bar.
 */
const renderPagination = () => {
    const start = state.page * state.perPage + 1;
    const end = Math.min(start + state.perPage - 1, state.total);
    document.getElementById('sem-page-info').textContent = state.total > 0
        ? str('dash_pageinfo', {from: start, to: end, total: state.total}) : str('search_noresults');
    document.getElementById('btn-prev').disabled = state.page === 0;
    document.getElementById('btn-next').disabled = end >= state.total;
};

/**
 * Reloads the counters of the status cards.
 */
const loadStats = () => {
    call('get_stats', {}, (resp) => {
        if (!resp.success) {
            return;
        }
        ['total', 'active', 'missing', 'suspended', 'archived', 'error'].forEach((key) => {
            const el = document.getElementById('stat-' + key);
            if (el) {
                el.textContent = resp.stats[key];
            }
        });
    });
};

/**
 * Reloads the account table.
 */
const loadAccounts = () => {
    document.getElementById('sem-tbody').innerHTML = '<tr><td colspan="5" class="sem-loading">'
        + esc(str('loading_messages_short')) + '</td></tr>';
    call('get_accounts', {search: state.search, filter: state.filter, page: state.page, perpage: state.perPage}, (resp) => {
        if (!resp.success) {
            showResult(resp);
            return;
        }
        state.total = resp.data.total;
        renderTable(resp.data.records);
        renderPagination();
        loadStats();
    });
};

/**
 * Sets the status filter.
 *
 * @param {string} filter
 */
const setFilter = (filter) => {
    state.filter = filter;
    state.page = 0;
    document.querySelectorAll('#sem-dashboard .sem-stat').forEach((el) => {
        el.classList.toggle('active-filter', el.dataset.filter === filter);
    });
    const sel = document.getElementById('sem-filter-select');
    if (sel) {
        sel.value = filter;
    }
    loadAccounts();
};

/**
 * Runs a per-row action and reloads the table on success.
 *
 * @param {string} action
 * @param {number} userid
 * @param {string} progress
 */
const rowAction = (action, userid, progress) => {
    showAlert(progress, 'success');
    call(action, {userid: userid}, (resp) => {
        showResult(resp);
        if (resp.success) {
            loadAccounts();
        }
    });
};

/**
 * Links a user to a mailbox after the administrator confirmed it.
 *
 * @param {number} userid
 * @param {string} email
 * @param {Function} [onDone]
 */
const linkAccount = (userid, email, onDone) => {
    confirmThen(str('dash_link_confirm', email), str('dash_link'), () => {
        call('link_account', {userid: userid, email: email}, (resp) => {
            showResult(resp);
            if (resp.success) {
                loadAccounts();
            }
            if (onDone) {
                onDone();
            }
        });
    }, onDone);
};

/**
 * Creates a mailbox; when one that may be the user's already exists, offers to link it.
 *
 * @param {number} userid
 */
const doCreate = (userid) => {
    showAlert(str('dash_creating'), 'success');
    call('create_email', {userid: userid}, (resp) => {
        showResult(resp);
        if (resp.success) {
            loadAccounts();
        } else if (resp.needs_confirmation && resp.existing_mailbox) {
            linkAccount(userid, resp.existing_mailbox);
        }
    });
};

/**
 * Closes the inline link form of a row.
 *
 * @param {number} userid
 */
const closeLinkForm = (userid) => {
    const form = document.getElementById('lf-' + userid);
    if (form) {
        form.classList.remove('open');
    }
};

/**
 * Opens the inline link form of a row and lists mailboxes not linked to anyone.
 *
 * @param {number} userid
 */
const toggleLinkForm = (userid) => {
    const form = document.getElementById('lf-' + userid);
    if (!form) {
        return;
    }
    if (form.classList.contains('open')) {
        closeLinkForm(userid);
        return;
    }
    form.classList.add('open');
    const loading = document.getElementById('lf-loading-' + userid);
    const sel = document.getElementById('lf-select-' + userid);
    const inp = document.getElementById('lf-input-' + userid);
    const linkBtn = form.querySelector('.sem-link-go');
    loading.hidden = false;
    sel.hidden = true;
    inp.hidden = true;
    linkBtn.hidden = true;
    const manual = () => {
        inp.hidden = false;
        linkBtn.hidden = false;
        inp.focus();
    };
    call('list_cpanel_accounts', {userid: userid}, (resp) => {
        loading.hidden = true;
        if (!resp.success) {
            manual();
            return;
        }
        if (!resp.accounts || resp.accounts.length === 0) {
            manual();
            showAlert(str('dash_noaccounts'), 'error');
            return;
        }
        let html;
        if (resp.options && resp.options.length) {
            html = '<option value="">' + esc(str('dash_choosemailbox')) + '</option>' + resp.options.map((o) => {
                let label = o.email;
                if (o.recommended) {
                    label += '  ' + str('dash_matchesprofile');
                }
                if (o.current) {
                    label += '  ' + str('dash_linkednow');
                }
                return '<option value="' + esc(o.email) + '">' + esc(label) + '</option>';
            }).join('');
        } else {
            html = '<option value="">' + esc(str('dash_pickaccount')) + '</option>'
                + resp.accounts.map((e) => '<option value="' + esc(e) + '">' + esc(e) + '</option>').join('');
        }
        sel.innerHTML = html;
        sel.hidden = false;
        sel.focus();
    });
};

/**
 * Renders the IMAP test result.
 *
 * @param {Object} resp
 */
const showImapResult = (resp) => {
    const probe = resp.result_a || {};
    let message = esc(resp.message || '');
    if (probe.username) {
        message += '<br>' + esc(str('dash_imap_detail', {
            username: probe.username,
            count: probe.inbox_count || 0,
        }));
    }
    if (resp.fix && resp.fix !== resp.message) {
        message += '<br><strong>' + esc(str('dash_recommendation')) + '</strong> ' + esc(resp.fix);
    }
    showAlert(message, resp.success ? 'success' : 'error', true);
};

/**
 * One section of the data quality report.
 *
 * @param {string} title
 * @param {Array} rows
 * @param {Array} headers
 * @param {Function} cells Returns the cells of one row (already escaped HTML).
 * @param {string} help
 * @returns {string}
 */
const dqSection = (title, rows, headers, cells, help) => {
    let html = '<div class="sem-dq-section"><p class="sem-dq-title"><span class="sem-dq-badge' + (rows.length === 0 ? ' ok' : '')
        + '">' + rows.length + '</span> ' + esc(title) + '</p>';
    if (rows.length === 0) {
        return html + '<div class="sem-dq-none">' + esc(str('dash_dq_none')) + '</div></div>';
    }
    html += '<table class="sem-dq-table"><thead><tr>' + headers.map((h) => '<th>' + esc(h) + '</th>').join('')
        + '</tr></thead><tbody>';
    rows.forEach((row) => {
        html += '<tr>' + cells(row).map((c) => '<td>' + c + '</td>').join('') + '</tr>';
    });
    html += '</tbody></table>';
    if (help) {
        html += '<p class="sem-dq-help">' + esc(help) + '</p>';
    }
    return html + '</div>';
};

/**
 * Describes one Moodle account of a duplicate pair.
 *
 * @param {Object} d
 * @param {number} n 1 or 2
 * @returns {string}
 */
const dqAccount = (d, n) => '<div class="sem-dq-account">'
    + '<div>' + esc(str('dash_dq_userid', d['userid' + n])) + '</div>'
    + '<div>' + esc(str('dash_dq_username', d['username' + n])) + '</div>'
    + '<div>' + esc(str('dash_dq_email', d['email' + n])) + '</div>'
    + '<div>' + esc(str('dash_dq_lastaccess', d['lastaccess' + n])) + '</div>'
    + (d['sem_email' + n]
        ? '<div>' + esc(str('dash_dq_mailbox', {email: d['sem_email' + n], status: d['sem_status' + n]})) + '</div>'
        : '<div class="dim">' + esc(str('dash_dq_notlinked')) + '</div>')
    + '</div>';

/**
 * Renders the data quality report.
 *
 * @param {Object} data
 */
const renderDataQuality = (data) => {
    let html = dqSection(str('dash_dq_duplicates'), data.duplicates || [],
        [str('dash_dq_name'), str('dash_dq_accounta'), str('dash_dq_accountb')],
        (d) => ['<strong>' + esc(d.name) + '</strong>', dqAccount(d, 1), dqAccount(d, 2)], str('dash_dq_duplicates_help'));
    html += dqSection(str('dash_dq_multi'), data.multi || [],
        [str('dash_dq_name'), str('dash_dq_usernamecol'), str('dash_dq_records'), str('dash_dq_emails')],
        (m) => [esc(m.name), esc(m.username), '<span class="sem-dq-warn">' + esc(m.count) + '</span>', esc(m.sem_emails)], '');
    html += dqSection(str('dash_dq_orphans'), data.orphans || [],
        [str('dash_dq_recordid'), str('dash_dq_moodleuserid'), str('dash_dq_mailboxcol'), str('col_status')],
        (o) => [esc(o.record_id), esc(o.userid), esc(o.sem_email), esc(o.status)], str('dash_dq_orphans_help'));
    html += dqSection(str('dash_dq_mismatch'), data.mismatches || [],
        [str('dash_dq_name'), str('dash_dq_usernamecol'), str('dash_dq_mailboxcol')],
        (m) => [esc(m.name), esc(m.username), esc(m.sem_email)], str('dash_dq_mismatch_help'));
    html += dqSection(str('dash_dq_splits'), data.splits || [],
        [str('dash_dq_name'), str('dash_dq_usernamecol'), str('dash_dq_moodlemails'), str('dash_dq_pluginopens')],
        (sp) => [esc(sp.name), esc(sp.username), esc(sp.moodle_email),
            '<span class="sem-dq-warn">' + esc(sp.sem_email) + '</span>'],
        str('dash_dq_splits_help'));
    document.getElementById('sem-dq-body').innerHTML = html;
};

/**
 * Asks, then runs a bulk action.
 *
 * @param {string} action
 * @param {string} question
 * @param {string} yesLabel
 * @param {string} progress
 */
const bulk = (action, question, yesLabel, progress) => {
    confirmThen(question, yesLabel, () => {
        showAlert(progress, 'success');
        call(action, {}, (resp) => {
            showResult(resp);
            loadAccounts();
        });
    });
};

const actions = {
    setFilter: (arg) => setFilter(arg),
    toggleInstructions: (arg, el) => el.parentElement.classList.toggle('sem-instructions-open'),
    changePage: (arg) => {
        const maxPage = Math.max(0, Math.ceil(state.total / state.perPage) - 1);
        state.page = Math.max(0, Math.min(maxPage, state.page + parseInt(arg, 10)));
        loadAccounts();
    },
    doCreate: (arg) => doCreate(parseInt(arg, 10)),
    doSuspend: (arg) => rowAction('suspend_email', parseInt(arg, 10), str('dash_suspending')),
    doRestore: (arg) => rowAction('restore_email', parseInt(arg, 10), str('dash_restoring')),
    doArchive: (arg) => rowAction('archive_email', parseInt(arg, 10), str('dash_archiving')),
    doResetPW: (arg) => {
        confirmThen(str('dash_resetpw_confirm'), str('dash_resetpw'), () => {
            call('reset_password', {userid: parseInt(arg, 10)}, (resp) => {
                if (!resp.success) {
                    showResult(resp);
                    return;
                }
                showAlert(esc(str('dash_resetpw_done', resp.email)) + ' <strong>' + esc(resp.new_password) + '</strong>',
                    'success', true);
                loadAccounts();
            });
        });
    },
    doResendWelcome: (arg) => {
        confirmThen(str('dash_resend_confirm'), str('dash_resend'), () => {
            call('resend_welcome', {userid: parseInt(arg, 10)}, showResult);
        });
    },
    doUnlink: (arg) => {
        confirmThen(str('dash_unlink_confirm'), str('dash_unlink'), () => {
            call('unlink_account', {userid: parseInt(arg, 10)}, (resp) => {
                showResult(resp);
                if (resp.success) {
                    loadAccounts();
                }
            });
        });
    },
    toggleLinkForm: (arg) => toggleLinkForm(parseInt(arg, 10)),
    closeLinkForm: (arg) => closeLinkForm(parseInt(arg, 10)),
    doLink: (arg) => {
        const userid = parseInt(arg, 10);
        const inp = document.getElementById('lf-input-' + userid);
        if (!inp || !inp.value.trim()) {
            showAlert(str('dash_enteremail'), 'error');
            return;
        }
        linkAccount(userid, inp.value.trim());
    },
    testImapStudent: (arg) => {
        showAlert(str('dash_testingmailbox'), 'success');
        call('test_imap_student', {userid: parseInt(arg, 10)}, showImapResult);
    },
    openWebmail: () => window.open(state.webmail, '_blank', 'noopener'),
    openDataQuality: () => {
        const body = document.getElementById('sem-dq-body');
        body.innerHTML = '<div class="sem-dq-loading">' + esc(str('dash_dq_running')) + '</div>';
        document.getElementById('sem-dq-overlay').classList.add('open');
        call('get_data_quality', {}, (resp) => {
            if (!resp.success) {
                document.getElementById('sem-dq-body').innerHTML = '<p class="text-danger">' + esc(resp.message) + '</p>';
                return;
            }
            renderDataQuality(resp);
        });
    },
    closeDataQuality: () => document.getElementById('sem-dq-overlay').classList.remove('open'),
    closeDataQualityBackdrop: (arg, el, e) => {
        if (e.target === el) {
            el.classList.remove('open');
        }
    },
    bulkImport: () => {
        confirmThen(str('dash_import_confirm'), str('dash_import'), () => {
            showAlert(str('dash_importing'), 'success');
            call('import_existing', {}, (resp) => {
                showResult(resp);
                if (resp.success) {
                    loadAccounts();
                }
            });
        });
    },
    bulkAction: (arg) => {
        if (arg === 'create_missing') {
            bulk('create_missing', str('dash_createmissing_confirm'), str('dash_createmissing'), str('dash_working'));
        } else {
            bulk('suspend_leavers', str('dash_suspendleavers_confirm'), str('dash_suspendleavers'), str('dash_working'));
        }
    },
    fixMissingPasswords: () => bulk('fix_missing_passwords', str('dash_fixpasswords_confirm'), str('dash_fixpasswords'),
        str('dash_working')),
    resetAllPasswords: () => bulk('bulk_reset_all_passwords', str('dash_resetall_confirm'), str('dash_resetall'),
        str('dash_working')),
    testConnection: () => {
        showAlert(str('dash_testing'), 'success');
        call('test_connection', {}, showResult);
    },
    testImap: () => {
        showAlert(str('dash_testing'), 'success');
        call('test_imap', {}, showImapResult);
    },
    testSmtp: () => {
        showAlert(str('dash_testing'), 'success');
        call('test_smtp', {}, showResult);
    },
};

/**
 * Starts the dashboard.
 */
export const init = () => {
    const root = document.getElementById('sem-dashboard');
    if (!root) {
        return;
    }
    state.webmail = root.dataset.webmail || '';
    root.addEventListener('click', (e) => {
        const el = e.target.closest('[data-sem-action]');
        if (!el || !root.contains(el) || !actions[el.dataset.semAction]) {
            return;
        }
        actions[el.dataset.semAction](el.dataset.semArg, el, e);
    });
    root.addEventListener('keydown', (e) => {
        const el = e.target.closest('[role="button"][data-sem-action]');
        if (el && (e.key === 'Enter' || e.key === ' ')) {
            e.preventDefault();
            actions[el.dataset.semAction](el.dataset.semArg, el, e);
        }
    });
    root.addEventListener('change', (e) => {
        if (e.target.id === 'sem-filter-select') {
            setFilter(e.target.value);
        } else if (e.target.classList.contains('sem-link-select') && e.target.value) {
            const sel = e.target;
            sel.disabled = true;
            linkAccount(parseInt(sel.dataset.userid, 10), sel.value, () => {
                sel.disabled = false;
                sel.value = '';
            });
        }
    });
    document.getElementById('sem-search').addEventListener('input', (e) => {
        clearTimeout(state.searchTimer);
        state.searchTimer = setTimeout(() => {
            state.search = e.target.value;
            state.page = 0;
            loadAccounts();
        }, 350);
    });
    setFilter('all');
};
