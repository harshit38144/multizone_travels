(function (window, $) {
    'use strict';

    if (!$) {
        return;
    }

    var state = {
        open: false,
        closing: false,
        waitingMail: false,
        mailSent: false,
        bound: false,
        waBusy: false,
        mailBusy: false,
        lookupBusy: false,
        source: 'leads',
        leadId: 0,
        quotationId: 0,
        version: 1,
        uid: '',
        payload: null,
        pdfPromise: null,
        pdfKey: '',
        downloadStarted: false
    };

    window.qQuoteShareState = state;

    function adminRoot() {
        try {
            if (window.MZ_ADMIN && typeof window.MZ_ADMIN.adminRoot === 'string' && window.MZ_ADMIN.adminRoot !== '') {
                var root = String(window.MZ_ADMIN.adminRoot);
                if (root === '/') {
                    return location.origin + '/';
                }
                if (/^https?:\/\//i.test(root)) {
                    return root.replace(/\/?$/, '/');
                }
                return location.origin + (root.charAt(0) === '/' ? root : '/' + root).replace(/\/?$/, '/');
            }
        } catch (eRoot) { /* fall through */ }
        var base = document.querySelector('base[href]');
        if (base && base.href) {
            return base.href.replace(/\/?$/, '/');
        }
        return location.href.replace(/[?#].*$/, '').replace(/\/crm\/[^\/]*$/, '/');
    }

    function absUrl(path) {
        try {
            return new URL(String(path || '').replace(/^\//, ''), adminRoot()).href;
        } catch (err) {
            return adminRoot() + String(path || '').replace(/^\//, '');
        }
    }

    function setStatus(message, isError) {
        var $status = $('#qQuoteShareStatus');
        message = String(message || '').trim();
        if (!message) {
            $status.addClass('d-none').removeClass('is-error').text('');
            return;
        }
        $status.removeClass('d-none').toggleClass('is-error', !!isError).text(message);
    }

    function cleanupBackdrops() {
        if ($('.modal.show').length) {
            return;
        }
        $('.modal-backdrop').remove();
        $('body').removeClass('modal-open').css({ paddingRight: '', overflow: '' });
    }

    function applyLeadsCopy(payload) {
        var uid = String((payload && payload.quotation_uid) || '').trim();
        var version = parseInt(payload && payload.version, 10) || 1;
        $('#qQuoteShareModal .q-quote-share-icon')
            .addClass('is-send')
            .html('<i class="fas fa-paper-plane"></i>');
        $('#qQuoteShareTitle').text('Send Quotation');
        $('#qQuoteShareMessage').text('Choose your preferred method to share the quotation with the customer.');
        $('#qQuoteShareRef').text(uid ? ('REF: ' + uid) : 'REF: —');
        $('#qQuoteShareVersion').text('Version ' + String(version));
        $('#qQuoteShareWaBtn, #qQuoteShareMailBtn, #qQuoteShareCloseBtn').removeClass('d-none').prop('disabled', false);
        setStatus('');
    }

    function digits(phone) {
        var value = String(phone || '').replace(/\D+/g, '');
        if (value.indexOf('00') === 0) {
            value = value.slice(2);
        }
        if (value.length === 11 && value.charAt(0) === '0') {
            value = value.slice(1);
        }
        if (value.length === 10) {
            value = '91' + value;
        }
        return value;
    }

    function greetingName(name) {
        name = String(name || '').trim() || 'Guest';
        var titleMatch = name.match(/^(mr|mrs|ms|miss|mstr|master|dr|prof)\.?\s+/i);
        if (!titleMatch) {
            return name;
        }
        var titleKey = titleMatch[1].toLowerCase();
        var titleMap = {
            mr: 'Mr.',
            mrs: 'Mrs.',
            ms: 'Ms.',
            miss: 'Miss',
            mstr: 'Mstr.',
            master: 'Master',
            dr: 'Dr.',
            prof: 'Prof.'
        };
        return (titleMap[titleKey] || titleMatch[1]) + ' ' + name.slice(titleMatch[0].length).trim();
    }

    function destinationLabel(dest) {
        dest = String(dest || '').trim();
        if (dest && dest === dest.toUpperCase() && /[A-Z]/.test(dest)) {
            dest = dest.toLowerCase().replace(/\b([a-z])/g, function (ch) {
                return ch.toUpperCase();
            });
        }
        return dest;
    }

    function pad2(value) {
        var n = parseInt(value, 10);
        if (isNaN(n) || n < 0) {
            n = 0;
        }
        return n < 10 ? ('0' + String(n)) : String(n);
    }

    function durationLabel(payload) {
        var nights = parseInt(payload && payload.no_of_nights, 10);
        if (isNaN(nights) || nights < 0) {
            nights = 0;
        }
        return pad2(nights) + ' Nights / ' + pad2(nights + 1) + ' Days';
    }

    function companyName(payload) {
        return String((payload && payload.company_name) || 'Multi Zone Travels').trim() || 'Multi Zone Travels';
    }

    function localPhone(phone) {
        var value = String(phone || '').replace(/\D+/g, '');
        if (value.indexOf('91') === 0 && value.length === 12) {
            value = value.slice(2);
        }
        return value;
    }

    function companyPhones(payload) {
        payload = payload || {};
        var phones = [];
        var seen = {};
        var pushPhone = function (raw) {
            var matches = String(raw || '').match(/\+?\d[\d\s-]{8,}\d/g) || [];
            if (!matches.length && String(raw || '').replace(/\D+/g, '').length >= 10) {
                matches = [String(raw)];
            }
            matches.forEach(function (item) {
                var local = localPhone(item);
                if (local.length < 10 || seen[local]) {
                    return;
                }
                seen[local] = true;
                phones.push(local);
            });
        };
        pushPhone(payload.footer_phone);
        pushPhone(payload.phone_alt);
        pushPhone(payload.phone);
        pushPhone(payload.whatsapp_phone);
        if (!phones.length) {
            phones = ['9709100140', '9709400140'];
        }
        return phones;
    }

    function buildShareMessage(payload, channel) {
        var name = greetingName(payload && payload.guest_name);
        var dest = destinationLabel(payload && payload.destination) || 'tour';
        var forEmail = channel === 'email';
        var lines = ['Dear ' + name + ','];
        if (forEmail) {
            lines.push('');
        }
        lines.push(
            'Greetings of the day!',
            '',
            'We\'re delighted to share your ' + dest + ' Tour Quotation \u2013 ' + durationLabel(payload) + ', thoughtfully curated for a memorable holiday.',
            '',
            forEmail
                ? 'Kindly review the attached quotation and let us know if you have any queries or require modifications.'
                : 'Kindly review the quotation and let us know if you have any queries or require modifications.',
            '',
            'We look forward to planning your perfect getaway!',
            '',
            'Warm Regards,',
            companyName(payload)
        );
        if (!forEmail) {
            lines.push(String.fromCodePoint(0x1F4DE) + ' ' + companyPhones(payload).join(' | '));
        }
        return lines.join('\n');
    }

    function mailSubject(payload) {
        var dest = destinationLabel(payload && payload.destination);
        var parts = ['Quotation'];
        if (dest) {
            parts.push(dest);
        }
        parts.push(durationLabel(payload));
        return parts.join(' - ');
    }

    function wellFormedText(value) {
        var text = String(value || '');
        var out = '';
        var i;
        var code;
        var next;
        for (i = 0; i < text.length; i++) {
            code = text.charCodeAt(i);
            if (code >= 0xD800 && code <= 0xDBFF) {
                next = text.charCodeAt(i + 1);
                if (next >= 0xDC00 && next <= 0xDFFF) {
                    out += text.charAt(i) + text.charAt(i + 1);
                    i++;
                }
                continue;
            }
            if (code >= 0xDC00 && code <= 0xDFFF) {
                continue;
            }
            if (code === 0xFFFD) {
                continue;
            }
            out += text.charAt(i);
        }
        return out;
    }

    function openWhatsApp(phone, message) {
        var text = wellFormedText(message);
        var phoneEmoji = String.fromCodePoint(0x1F4DE);
        if (text.indexOf(phoneEmoji) === -1) {
            text = text.replace(/\uFFFD/g, phoneEmoji);
        }
        if (text.indexOf(phoneEmoji) === -1 || text.indexOf('\uFFFD') !== -1) {
            setStatus('The WhatsApp message could not keep the phone emoji. Please try again.', true);
            return false;
        }
        var encoded = encodeURIComponent(text);
        if (encoded.indexOf('%F0%9F%93%9E') === -1 || encoded.indexOf('%EF%BF%BD') !== -1) {
            setStatus('The WhatsApp message could not be encoded correctly. Please try again.', true);
            return false;
        }
        window.open('https://api.whatsapp.com/send?phone=' + encodeURIComponent(phone) + '&text=' + encoded, '_blank', 'noopener');
        return true;
    }

    function pdfIds(payload) {
        payload = payload || state.payload || {};
        return {
            id: parseInt(payload.quotation_id, 10) || 0,
            version: parseInt(payload.version, 10) || 1
        };
    }

    function statusUrl(ids) {
        return absUrl('crm/ajax/quotation_pdf_status.php')
            + '?id=' + encodeURIComponent(ids.id)
            + '&version=' + encodeURIComponent(ids.version);
    }

    function downloadUrl(ids) {
        return absUrl('crm/ajax/download_quotation_pdf.php')
            + '?id=' + encodeURIComponent(ids.id)
            + '&version=' + encodeURIComponent(ids.version)
            + '&download=1';
    }

    function fetchStatus(ids) {
        return $.ajax({
            url: statusUrl(ids),
            type: 'GET',
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        });
    }

    function removePreviewFrame() {
        var frame = document.getElementById('qLeadSharePreviewFrame');
        if (frame && frame.parentNode) {
            frame.parentNode.removeChild(frame);
        }
    }

    function buildPrintHtmlFromSavedQuotation(quotationId) {
        return new Promise(function (resolve, reject) {
            removePreviewFrame();
            var frame = document.createElement('iframe');
            frame.id = 'qLeadSharePreviewFrame';
            frame.setAttribute('aria-hidden', 'true');
            frame.style.cssText = 'position:fixed;left:-12000px;top:0;width:794px;height:1100px;border:0;opacity:1;pointer-events:none;';
            var settled = false;
            var started = Date.now();

            var finish = function (err, built) {
                if (settled) {
                    return;
                }
                settled = true;
                window.clearInterval(timer);
                removePreviewFrame();
                if (err) {
                    reject(err);
                    return;
                }
                resolve(built);
            };

            var tryBuild = function () {
                var win = null;
                var doc = null;
                try {
                    win = frame.contentWindow;
                    doc = frame.contentDocument;
                } catch (err) {
                    return;
                }
                if (!win || !doc || typeof win.qBuildPreviewPrintHtml !== 'function') {
                    return;
                }
                var area = doc.getElementById('qPreviewPrintArea');
                if (!area || !String(area.innerHTML || '').trim()) {
                    return;
                }
                if (String(area.innerHTML || '').indexOf('Could not prepare preview') >= 0) {
                    finish(new Error('Could not prepare the saved quotation PDF.'));
                    return;
                }
                var built = null;
                try {
                    built = win.qBuildPreviewPrintHtml();
                } catch (buildErr) {
                    finish(new Error('Could not prepare the saved quotation PDF.'));
                    return;
                }
                if (!built || !built.html) {
                    return;
                }
                finish(null, built);
            };

            var timer = window.setInterval(function () {
                if (Date.now() - started > 45000) {
                    finish(new Error('The saved quotation took too long to prepare.'));
                    return;
                }
                tryBuild();
            }, 250);

            frame.onload = function () {
                tryBuild();
            };
            frame.onerror = function () {
                finish(new Error('Could not load the saved quotation.'));
            };
            document.body.appendChild(frame);
            frame.src = absUrl('crm/quotation_generator.php')
                + '?id=' + encodeURIComponent(String(quotationId))
                + '&preview=1&preview_only=1&mz_embed=1';
        });
    }

    function persistPdf(ids, built, filename, pdfBlob) {
        var fd = new FormData();
        fd.append('quotation_id', String(ids.id));
        fd.append('version', String(ids.version));
        fd.append('file_name', filename || 'Quotation.pdf');
        fd.append('html', built && built.html ? built.html : '');
        if (pdfBlob) {
            fd.append('pdf', pdfBlob, filename || 'Quotation.pdf');
        }
        return fetch(absUrl('crm/ajax/generate_quotation_pdf.php'), {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (res) {
            return res.json();
        }).then(function (data) {
            if (!data || data.success === false) {
                var err = new Error((data && data.message) || 'Could not prepare the saved quotation PDF.');
                err.needClientPdf = !!(data && data.need_client_pdf);
                err.raw = data;
                throw err;
            }
            if (data.version) {
                ids.version = parseInt(data.version, 10) || ids.version;
            }
            return data;
        });
    }

    function regeneratePdf(ids) {
        return buildPrintHtmlFromSavedQuotation(ids.id).then(function (built) {
            var filename = (built && built.filename)
                ? built.filename
                : (((state.payload && state.payload.file_name) || 'Quotation.pdf'));
            return persistPdf(ids, built, filename).then(function (saved) {
                return {
                    ids: ids,
                    file_name: (saved && saved.file_name) || filename,
                    reused: false
                };
            }).catch(function (err) {
                // Production without Chrome: ask the preview frame helpers (if still
                // available via a fresh build) — otherwise surface a clear message.
                if (!err || !err.needClientPdf) {
                    throw err;
                }
                throw new Error(
                    (err.message || 'Server PDF engine unavailable.')
                    + ' Install Chrome/Chromium on the server, or open the quotation and use Send from the save popup.'
                );
            });
        });
    }

    function prepareFreshPdf(forceRegenerate) {
        var payload = state.payload;
        var ids = pdfIds(payload);
        var key = ids.id + ':' + ids.version + ':' + String((payload && payload.lead_id) || 0) + (forceRegenerate ? ':force' : '');
        if (!forceRegenerate && state.pdfPromise && state.pdfKey === key) {
            return state.pdfPromise;
        }
        state.pdfKey = key;
        state.pdfPromise = (
            forceRegenerate
                ? Promise.resolve(null)
                : fetchStatus(ids)
        ).then(function (status) {
            if (!forceRegenerate) {
                var tooSmall = status && status.byte_size && parseInt(status.byte_size, 10) < 40000;
                if (status && status.success && status.exists && status.fresh && !status.invalid_blank && !tooSmall) {
                    if (status.version) {
                        ids.version = parseInt(status.version, 10) || ids.version;
                    }
                    return {
                        ids: ids,
                        file_name: status.file_name || (payload && payload.file_name) || 'Quotation.pdf',
                        reused: true
                    };
                }
            }
            return regeneratePdf(ids);
        }).catch(function (err) {
            state.pdfPromise = null;
            state.pdfKey = '';
            throw err;
        });
        return state.pdfPromise;
    }

    function triggerDownload(ids) {
        if (state.downloadStarted) {
            return;
        }
        state.downloadStarted = true;
        var a = document.createElement('a');
        a.href = downloadUrl(ids) + '&_ts=' + Date.now();
        a.style.display = 'none';
        document.body.appendChild(a);
        a.click();
        window.setTimeout(function () {
            try { document.body.removeChild(a); } catch (e) { /* ignore */ }
        }, 1000);
    }

    function parsePdfDownloadError(response) {
        return response.text().then(function (text) {
            var msg = 'Could not load the saved quotation PDF.';
            var needGenerate = response.status === 409;
            if (text) {
                try {
                    var data = JSON.parse(text);
                    if (data && data.message) {
                        msg = String(data.message);
                    }
                    if (data && data.need_generate) {
                        needGenerate = true;
                    }
                } catch (eParse) {
                    if (/session expired|sign in/i.test(text)) {
                        msg = 'Your session expired. Please sign in again and retry.';
                    }
                }
            }
            var err = new Error(msg);
            err.needGenerate = needGenerate;
            err.httpStatus = response.status;
            throw err;
        });
    }

    function fetchPdfBlob(ids, fileName, allowRetry) {
        var url = downloadUrl(ids) + '&_ts=' + Date.now();
        return fetch(url, {
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/pdf,application/json'
            }
        }).then(function (response) {
            if (!response.ok) {
                return parsePdfDownloadError(response);
            }
            var ctype = String(response.headers.get('content-type') || '').toLowerCase();
            if (ctype && ctype.indexOf('pdf') === -1 && ctype.indexOf('octet-stream') === -1) {
                return parsePdfDownloadError(response);
            }
            return response.blob();
        }).then(function (blob) {
            if (!blob || !blob.size) {
                throw new Error('The saved quotation PDF was empty.');
            }
            if (blob.size < 1000 || (blob.type && /html|json/i.test(blob.type))) {
                var invalidErr = new Error('The saved quotation PDF was invalid. Please try again.');
                invalidErr.needGenerate = true;
                throw invalidErr;
            }
            var name = fileName || 'Quotation.pdf';
            if (!/\.pdf$/i.test(name)) {
                name += '.pdf';
            }
            return {
                file: new File([blob], name, { type: 'application/pdf' }),
                filename: name,
                ids: ids
            };
        }).catch(function (err) {
            if (allowRetry !== false && err && err.needGenerate) {
                state.pdfPromise = null;
                state.pdfKey = '';
                return prepareFreshPdf(true).then(function (pdf) {
                    var nextIds = (pdf && pdf.ids) || ids;
                    return fetchPdfBlob(nextIds, (pdf && pdf.file_name) || fileName, false);
                });
            }
            throw err;
        });
    }

    function loadPdfFile() {
        return prepareFreshPdf().then(function (pdf) {
            var ids = (pdf && pdf.ids) || pdfIds();
            return fetchPdfBlob(ids, (pdf && pdf.file_name) || 'Quotation.pdf', true);
        });
    }

    function bindModal() {
        if (state.bound) {
            return;
        }
        state.bound = true;
        var $m = $('#qQuoteShareModal');
        if (!$m.length) {
            return;
        }
        if (!$m.parent().is('body')) {
            $m.appendTo('body');
        }
        $m.on('show.bs.modal', function () {
            if (!$(this).parent().is('body')) {
                $(this).appendTo('body');
            }
        }).on('shown.bs.modal', function () {
            var $backs = $('.modal-backdrop');
            if ($backs.length > 1) {
                $backs.slice(0, -1).remove();
            }
            if ($backs.length) {
                $('.modal-backdrop').last().css('z-index', 1115);
            }
        }).on('hidden.bs.modal', function () {
            state.open = false;
            cleanupBackdrops();
            if (state.waitingMail) {
                return;
            }
            state.closing = false;
        });

        $('#qQuoteShareCloseBtn').on('click', function () {
            state.closing = true;
            state.waitingMail = false;
            $('#qQuoteShareModal').modal('hide');
        });

        $('#qQuoteShareWaBtn').on('click', function () {
            if (state.waBusy || !state.payload) {
                return;
            }
            var phone = digits(state.payload.mobile_no);
            if (!phone) {
                setStatus('Customer mobile number is missing on this quotation.', true);
                return;
            }
            var message = buildShareMessage(state.payload, 'whatsapp');
            var $btn = $('#qQuoteShareWaBtn').prop('disabled', true);
            state.waBusy = true;
            state.downloadStarted = false;
            setStatus('Preparing the quotation PDF…');
            // Prepare/validate PDF first, then open WhatsApp once.
            prepareFreshPdf().then(function (pdf) {
                triggerDownload((pdf && pdf.ids) || pdfIds());
                if (!openWhatsApp(phone, message)) {
                    return;
                }
                setStatus('Quotation PDF downloaded. Attach it in WhatsApp before sending.');
            }).catch(function (err) {
                setStatus(
                    (err && err.message)
                        ? err.message
                        : 'Could not prepare the quotation PDF. Please try again.',
                    true
                );
            }).then(function () {
                state.waBusy = false;
                $btn.prop('disabled', false);
            });
        });

        $('#qQuoteShareMailBtn').on('click', function () {
            if (state.mailBusy || !state.payload) {
                return;
            }
            if (!window.QSupplierMail || typeof window.QSupplierMail.open !== 'function') {
                setStatus('Send Mail is not available on this page.', true);
                return;
            }
            var $btn = $('#qQuoteShareMailBtn').prop('disabled', true);
            state.mailBusy = true;
            setStatus('Preparing quotation PDF for email…');
            loadPdfFile().then(function (pdf) {
                var payload = state.payload || {};
                var email = String(payload.email || '').trim();
                var name = String(payload.guest_name || '').trim() || 'Guest';
                state.waitingMail = true;
                state.mailSent = false;
                $('#qQuoteShareModal').one('hidden.bs.modal.qShareMail', function () {
                    window.QSupplierMail.open({
                        skipTemplate: true,
                        recipientType: 'customer',
                        inlineSend: true,
                        backgroundSend: true,
                        subject: mailSubject(payload),
                        bodyText: buildShareMessage(payload, 'email'),
                        recipients: email ? [{ name: name, email: email }] : [],
                        customer: {
                            lead_id: payload.lead_id || '',
                            name: name,
                            email: email,
                            mobile: payload.mobile_no || ''
                        },
                        attachmentFile: pdf.file
                    });
                    if (!email) {
                        window.setTimeout(function () {
                            $('#qSupplierMailCustomEmail').trigger('focus');
                        }, 250);
                    }
                });
                $('#qQuoteShareModal').modal('hide');
            }).catch(function (err) {
                setStatus((err && err.message) ? err.message : 'Could not prepare the quotation PDF.', true);
            }).then(function () {
                state.mailBusy = false;
                $btn.prop('disabled', false);
            });
        });

        $('#qSupplierMailModal').on('hidden.bs.modal.qLeadShareReturn', function () {
            if (state.mailSent) {
                state.mailSent = false;
                state.waitingMail = false;
                cleanupBackdrops();
                return;
            }
            if (!state.waitingMail || state.closing) {
                return;
            }
            state.waitingMail = false;
            window.setTimeout(function () {
                applyLeadsCopy(state.payload);
                $('#qQuoteShareModal').modal('show');
            }, 180);
        });
    }

    function openSendQuotation(leadId) {
        leadId = parseInt(leadId, 10) || 0;
        if (leadId <= 0 || state.lookupBusy || state.open) {
            return;
        }
        state.lookupBusy = true;
        $.ajax({
            url: absUrl('crm/ajax/lead_quotation_share.php'),
            type: 'GET',
            dataType: 'json',
            data: { lead_id: leadId, _ts: Date.now() },
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).done(function (res) {
            if (!res || !res.success || !res.quotation_id) {
                window.alert((res && res.message) ? res.message : 'This lead does not have a saved quotation.');
                return;
            }
            if (parseInt(res.lead_id, 10) !== leadId) {
                window.alert('Could not confirm this lead\'s quotation.');
                return;
            }
            bindModal();
            state.source = 'leads';
            state.leadId = leadId;
            state.quotationId = parseInt(res.quotation_id, 10) || 0;
            state.version = parseInt(res.version, 10) || 1;
            state.uid = String(res.quotation_uid || '');
            state.payload = res;
            state.pdfPromise = null;
            state.pdfKey = '';
            state.downloadStarted = false;
            state.closing = false;
            state.waitingMail = false;
            state.mailSent = false;
            state.waBusy = false;
            state.mailBusy = false;
            state.open = true;
            applyLeadsCopy(res);
            $('#qQuoteShareModal').modal('show');
        }).fail(function () {
            window.alert('Could not load the saved quotation.');
        }).always(function () {
            state.lookupBusy = false;
        });
    }

    $(document).on('click', '.js-lead-send-quotation', function (e) {
        e.preventDefault();
        e.stopPropagation();
        openSendQuotation($(this).attr('data-lead-id'));
    });
})(window, window.jQuery);
