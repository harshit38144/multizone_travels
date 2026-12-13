(function () {
    'use strict';

    var STORAGE_KEY = 'qMailQueueBatch';
    var DB_NAME = 'qMailQueueDrafts';
    var STORE = 'drafts';
    var pollTimer = null;
    var processStartedFor = '';
    var toastHost = null;
    var uploadInFlight = false;

    function adminRoot() {
        var base = document.querySelector('base[href]');
        if (base && base.href) {
            return base.href.replace(/\/?$/, '/');
        }
        var path = location.pathname || '';
        var idx = path.indexOf('/admin/');
        if (idx >= 0) {
            return location.origin + path.slice(0, idx + 7);
        }
        return location.href.replace(/[?#].*$/, '').replace(/\/[^\/]*$/, '/');
    }

    function ajaxUrl(file) {
        return adminRoot() + 'mail/ajax/' + file;
    }

    function readBatch() {
        try {
            var raw = localStorage.getItem(STORAGE_KEY);
            return raw ? JSON.parse(raw) : null;
        } catch (e) {
            return null;
        }
    }

    function writeBatch(batch) {
        try {
            if (!batch) {
                localStorage.removeItem(STORAGE_KEY);
            } else {
                localStorage.setItem(STORAGE_KEY, JSON.stringify(batch));
            }
        } catch (e) { /* ignore */ }
    }

    function openDraftDb() {
        return new Promise(function (resolve, reject) {
            if (!window.indexedDB) {
                reject(new Error('Draft storage unavailable.'));
                return;
            }
            var req = indexedDB.open(DB_NAME, 1);
            req.onupgradeneeded = function () {
                var db = req.result;
                if (!db.objectStoreNames.contains(STORE)) {
                    db.createObjectStore(STORE);
                }
            };
            req.onsuccess = function () { resolve(req.result); };
            req.onerror = function () { reject(req.error || new Error('Draft storage failed.')); };
        });
    }

    function saveDraft(draft) {
        return openDraftDb().then(function (db) {
            return new Promise(function (resolve, reject) {
                var tx = db.transaction(STORE, 'readwrite');
                tx.objectStore(STORE).put(draft, 'current');
                tx.oncomplete = function () { resolve(); };
                tx.onerror = function () { reject(tx.error); };
            });
        }).catch(function () { return null; });
    }

    function readDraft() {
        return openDraftDb().then(function (db) {
            return new Promise(function (resolve, reject) {
                var tx = db.transaction(STORE, 'readonly');
                var req = tx.objectStore(STORE).get('current');
                req.onsuccess = function () { resolve(req.result || null); };
                req.onerror = function () { reject(req.error); };
            });
        }).catch(function () { return null; });
    }

    function clearDraft() {
        return openDraftDb().then(function (db) {
            return new Promise(function (resolve) {
                var tx = db.transaction(STORE, 'readwrite');
                tx.objectStore(STORE).delete('current');
                tx.oncomplete = function () { resolve(); };
                tx.onerror = function () { resolve(); };
            });
        }).catch(function () { return null; });
    }

    function ensureToastStyles() {
        if (document.getElementById('qMailQueueToastStyle')) {
            return;
        }
        var style = document.createElement('style');
        style.id = 'qMailQueueToastStyle';
        style.textContent = [
            '#qMailQueueToastWrap{position:fixed;top:1rem;right:1rem;z-index:20000;display:flex;flex-direction:column;gap:.5rem;max-width:min(380px,calc(100vw - 2rem));pointer-events:none;}',
            '.q-mail-queue-toast{pointer-events:auto;padding:.7rem .9rem;border-radius:10px;color:#fff;font-size:.92rem;font-weight:600;box-shadow:0 10px 28px rgba(15,23,42,.2);display:flex;align-items:flex-start;gap:.55rem;}',
            '.q-mail-queue-toast.is-info{background:#2563eb;}',
            '.q-mail-queue-toast.is-success{background:#16a34a;}',
            '.q-mail-queue-toast.is-error{background:#dc2626;}',
            '.q-mail-queue-toast button{margin-left:auto;border:0;background:rgba(255,255,255,.18);color:#fff;border-radius:999px;padding:.15rem .65rem;font-weight:700;cursor:pointer;}',
            '.q-mail-queue-toast .q-mail-queue-close{background:transparent;padding:.1rem .3rem;font-size:1rem;line-height:1;}'
        ].join('');
        document.head.appendChild(style);
    }

    function toastRoot() {
        try {
            if (window.top && window.top.document && window.top.document.body) {
                return window.top.document;
            }
        } catch (e) { /* stay in this document */ }
        return document;
    }

    function showToast(kind, message, options) {
        options = options || {};
        var doc = toastRoot();
        ensureToastStyles();
        if (doc !== document && !doc.getElementById('qMailQueueToastStyle')) {
            var copied = doc.createElement('style');
            copied.id = 'qMailQueueToastStyle';
            copied.textContent = document.getElementById('qMailQueueToastStyle').textContent;
            doc.head.appendChild(copied);
        }
        var wrap = doc.getElementById('qMailQueueToastWrap');
        if (!wrap) {
            wrap = doc.createElement('div');
            wrap.id = 'qMailQueueToastWrap';
            wrap.setAttribute('aria-live', 'polite');
            doc.body.appendChild(wrap);
        }
        wrap.innerHTML = '';
        var toast = doc.createElement('div');
        toast.className = 'q-mail-queue-toast is-' + kind;
        var icon = doc.createElement('i');
        icon.className = kind === 'success' ? 'fas fa-check-circle' : (kind === 'error' ? 'fas fa-exclamation-circle' : 'fas fa-info-circle');
        var text = doc.createElement('span');
        text.textContent = message;
        toast.appendChild(icon);
        toast.appendChild(text);
        if (options.retry) {
            var retry = doc.createElement('button');
            retry.type = 'button';
            retry.textContent = 'Retry';
            retry.addEventListener('click', function () {
                retryCurrent();
            });
            toast.appendChild(retry);
        }
        if (kind !== 'info') {
            var close = doc.createElement('button');
            close.type = 'button';
            close.className = 'q-mail-queue-close';
            close.setAttribute('aria-label', 'Dismiss');
            close.textContent = '×';
            close.addEventListener('click', function () {
                wrap.innerHTML = '';
            });
            toast.appendChild(close);
        }
        wrap.appendChild(toast);
        toastHost = wrap;
        if (options.duration) {
            window.setTimeout(function () {
                if (toast.parentNode) {
                    toast.parentNode.removeChild(toast);
                }
            }, options.duration);
        }
    }

    function postForm(url, data) {
        return fetch(url, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (res) {
            return res.json().catch(function () {
                return { success: false, message: 'Could not queue the email.' };
            });
        });
    }

    function kickProcess(batchId) {
        if (!batchId || processStartedFor === batchId) {
            return;
        }
        processStartedFor = batchId;
        var data = new FormData();
        data.set('batch_id', batchId);
        postForm(ajaxUrl('process_queue.php'), data).catch(function () {
            processStartedFor = '';
        });
    }

    function pollStatus() {
        var batch = readBatch();
        if (!batch || (!batch.batch_id && !batch.request_key)) {
            return;
        }
        var statusUrl = ajaxUrl('message_queue_status.php') + '?batch_id=' + encodeURIComponent(batch.batch_id || '')
            + '&request_key=' + encodeURIComponent(batch.request_key || '');
        fetch(statusUrl, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (res) {
            return res.json();
        }).then(function (data) {
            if (!data || !data.success) {
                return;
            }
            if (data.batch_id && batch.batch_id !== data.batch_id) {
                batch.batch_id = data.batch_id;
                writeBatch(batch);
            }
            if (data.status === 'sending') {
                showToast('info', 'Sending quotation via email...');
                var jobs = Array.isArray(data.jobs) ? data.jobs : [];
                var waiting = jobs.some(function (job) {
                    return job.status === 'queued';
                });
                if (waiting) {
                    kickProcess(batch.batch_id);
                }
                return;
            }
            stopPolling();
            if (data.status === 'sent') {
                writeBatch(null);
                clearDraft();
                showToast('success', 'Quotation sent successfully via email!', { duration: 3000 });
                return;
            }
            batch.status = 'failed';
            writeBatch(batch);
            showToast('error', 'Failed to send quotation via email. Please try again.', { retry: true });
        }).catch(function () { /* keep polling */ });
    }

    function startPolling() {
        if (pollTimer) {
            return;
        }
        pollStatus();
        pollTimer = window.setInterval(pollStatus, 1500);
    }

    function stopPolling() {
        if (pollTimer) {
            window.clearInterval(pollTimer);
            pollTimer = null;
        }
    }

    function uploadDraft(draft) {
        var data = new FormData();
        data.set('request_key', draft.request_key);
        data.set('sender_id', draft.sender_id || '');
        data.set('subject', draft.subject || '');
        data.set('body', draft.body || '');
        (draft.recipients || []).forEach(function (email) {
            data.append('to[]', email);
        });
        if (draft.attachment) {
            data.set('attachment', draft.attachment, draft.attachmentName || 'Quotation.pdf');
        }
        return postForm(ajaxUrl('queue_message.php'), data);
    }

    function beginWatch(batchId) {
        writeBatch({ batch_id: batchId, status: 'sending' });
        processStartedFor = '';
        showToast('info', 'Sending quotation via email...');
        startPolling();
    }

    function enqueue(payload) {
        if (uploadInFlight) {
            return;
        }
        uploadInFlight = true;
        payload = payload || {};
        var recipients = (payload.recipients || []).map(function (item) {
            return String((item && item.email) || item || '').trim();
        }).filter(Boolean);
        var draft = {
            request_key: 'qmail_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10),
            sender_id: String(payload.sender_id || ''),
            subject: String(payload.subject || ''),
            body: String(payload.body || ''),
            recipients: recipients,
            attachment: payload.attachment || null,
            attachmentName: payload.attachment && payload.attachment.name ? payload.attachment.name : ''
        };
        showToast('info', 'Sending quotation via email...');
        writeBatch({ request_key: draft.request_key, status: 'sending' });
        startPolling();
        return saveDraft(draft).then(function () {
            return uploadDraft(draft);
        }).then(function (res) {
            if (!(res && res.success && res.batch_id)) {
                uploadInFlight = false;
                showToast('error', 'Failed to send quotation via email. Please try again.', { retry: true });
                return;
            }
            uploadInFlight = false;
            beginWatch(res.batch_id);
            if (res.status === 'sent') {
                pollStatus();
            }
        }).catch(function () {
            uploadInFlight = false;
            showToast('error', 'Failed to send quotation via email. Please try again.', { retry: true });
        });
    }

    function retryCurrent() {
        var batch = readBatch();
        showToast('info', 'Sending quotation via email...');
        if (batch && batch.batch_id && batch.status === 'failed') {
            var data = new FormData();
            data.set('batch_id', batch.batch_id);
            postForm(ajaxUrl('retry_queued_message.php'), data).then(function (res) {
                if (!(res && res.success)) {
                    showToast('error', 'Failed to send quotation via email. Please try again.', { retry: true });
                    return;
                }
                beginWatch(batch.batch_id);
            }).catch(function () {
                showToast('error', 'Failed to send quotation via email. Please try again.', { retry: true });
            });
            return;
        }
        readDraft().then(function (draft) {
            if (!draft) {
                showToast('error', 'Failed to send quotation via email. Please try again.', { retry: true });
                return;
            }
            draft.request_key = 'qmail_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
            return saveDraft(draft).then(function () {
                return uploadDraft(draft);
            }).then(function (res) {
                if (!(res && res.success && res.batch_id)) {
                    showToast('error', 'Failed to send quotation via email. Please try again.', { retry: true });
                    return;
                }
                beginWatch(res.batch_id);
            });
        }).catch(function () {
            showToast('error', 'Failed to send quotation via email. Please try again.', { retry: true });
        });
    }

    function resume() {
        var batch = readBatch();
        if (!batch || (!batch.batch_id && !batch.request_key)) {
            return;
        }
        if (batch.status === 'failed') {
            showToast('error', 'Failed to send quotation via email. Please try again.', { retry: true });
            return;
        }
        showToast('info', 'Sending quotation via email...');
        startPolling();
    }

    window.QMailQueue = {
        enqueue: enqueue,
        retry: retryCurrent,
        resume: resume
    };

    window.addEventListener('storage', function (event) {
        if (event.key === STORAGE_KEY) {
            resume();
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', resume);
    } else {
        resume();
    }
})();
