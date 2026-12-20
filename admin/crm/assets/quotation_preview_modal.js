/**
 * Shared Quotation Preview modal controller (leads + bookings).
 *
 * Document content is NOT rendered here. Both pages load the same source of truth:
 *   crm/quotation_generator.php?id={id}&preview=1&preview_only=1
 * which runs buildPreviewHtml() in quotation_generator.js.
 */
(function ($, window) {
    'use strict';

    var previewEditHref = '';
    var previewDirty = false;
    var previewSaveBtnHtml = '<i class="fas fa-save mr-1"></i>Save Changes';
    var bound = false;

    function setPreviewDirty(isDirty) {
        previewDirty = !!isDirty;
        var $btn = $('#leadQPreviewSaveBtn');
        var $hint = $('#leadQPreviewUnsavedHint');
        if (!$btn.length) {
            return;
        }
        if (previewDirty) {
            $btn.removeClass('d-none').prop('disabled', false).html(previewSaveBtnHtml);
            $hint.removeClass('d-none');
        } else {
            $btn.addClass('d-none').prop('disabled', true).html(previewSaveBtnHtml);
            $hint.addClass('d-none');
        }
    }

    /**
     * Build the iframe URL for the canonical quotation preview renderer.
     * Pulls version from editHref when present and always cache-busts.
     */
    function buildPreviewFrameSrc(quotationId, editHref, opts) {
        opts = opts || {};
        quotationId = parseInt(quotationId, 10) || 0;
        editHref = String(editHref || '').trim();
        var version = parseInt(opts.version, 10) || 0;
        if (version <= 0 && editHref) {
            try {
                var abs = new URL(editHref, window.location.href);
                version = parseInt(abs.searchParams.get('version') || abs.searchParams.get('view_version') || '0', 10) || 0;
            } catch (eVer) {
                var m = editHref.match(/[?&](?:version|view_version)=(\d+)/i);
                if (m) {
                    version = parseInt(m[1], 10) || 0;
                }
            }
        }
        var src = 'crm/quotation_generator.php?id=' + encodeURIComponent(String(quotationId))
            + '&preview=1&preview_only=1&mz_embed=1';
        if (version > 0) {
            src += '&version=' + encodeURIComponent(String(version));
        }
        src += '&_ts=' + encodeURIComponent(String(opts.ts || Date.now()));
        return src;
    }

    function openQuotationInWorkspaceTab(href, title) {
        href = String(href || '').trim();
        if (!href || href === '#') {
            return false;
        }
        title = title || 'Edit Quotation';
        try {
            if (window.parent && window.parent !== window && window.parent.MZTabWorkspace
                && typeof window.parent.MZTabWorkspace.open === 'function') {
                window.parent.MZTabWorkspace.open(href, title, { pushHistory: true });
                return true;
            }
        } catch (err) { /* ignore */ }
        window.location.href = href;
        return true;
    }

    function callFrameAction(fnName, messageType, failMsg) {
        var frame = document.getElementById('leadQPreviewFrame');
        try {
            if (frame && frame.contentWindow && typeof frame.contentWindow[fnName] === 'function') {
                frame.contentWindow[fnName]();
                return;
            }
            if (frame && frame.contentWindow) {
                frame.contentWindow.postMessage({ type: messageType }, '*');
                return;
            }
        } catch (err) { /* ignore */ }
        if (fnName === 'qDownloadPreviewPdf' && typeof window.showLeadsAlert === 'function') {
            window.showLeadsAlert('error', 'Download failed', failMsg);
            return;
        }
        window.alert(failMsg);
    }

    function openLeadQuotationPreview(quotationId, editHref, opts) {
        quotationId = Number(quotationId || 0);
        editHref = String(editHref || '').trim();
        opts = opts || {};
        if (quotationId <= 0) {
            window.alert('Quotation not found.');
            return;
        }
        if (!editHref) {
            editHref = 'crm/quotation_generator.php?id=' + quotationId;
        }
        previewEditHref = editHref;
        setPreviewDirty(false);
        $('#leadQPreviewEditBtn').attr('href', editHref);
        $('#leadQPreviewLoading').removeClass('d-none');
        $('#leadQPreviewFrame').addClass('d-none').attr('src', 'about:blank');
        if (!$('#leadQuotationPreviewModal').parent().is('body')) {
            $('#leadQuotationPreviewModal').appendTo('body');
        }
        $('#leadQuotationPreviewModal').modal('show');

        var frameSrc = buildPreviewFrameSrc(quotationId, editHref, opts);
        window.setTimeout(function () {
            $('#leadQPreviewFrame').attr('src', frameSrc);
        }, 40);
    }

    function bindPreviewModal() {
        if (bound || !$('#leadQuotationPreviewModal').length) {
            return;
        }
        bound = true;

        if (!$('#leadQuotationPreviewModal').parent().is('body')) {
            $('#leadQuotationPreviewModal').appendTo('body');
        }

        $(document).on('click.crmQPreview', '.js-lead-q-preview', function (e) {
            e.preventDefault();
            e.stopPropagation();
            openLeadQuotationPreview(
                $(this).attr('data-quotation-id'),
                $(this).attr('data-edit-href'),
                { version: $(this).attr('data-version') }
            );
        });

        $('#leadQPreviewFrame').on('load.crmQPreview', function () {
            var src = String($(this).attr('src') || '');
            if (!src || src === 'about:blank') {
                return;
            }
            $('#leadQPreviewLoading').addClass('d-none');
            $(this).removeClass('d-none');
        });

        window.addEventListener('message', function (ev) {
            var data = ev && ev.data;
            if (!data || typeof data !== 'object') {
                return;
            }
            if (data.type === 'mz-quotation-preview-ready') {
                $('#leadQPreviewLoading').addClass('d-none');
                $('#leadQPreviewFrame').removeClass('d-none');
                return;
            }
            if (data.type === 'mz-quotation-cover-state') {
                var $coverBtn = $('#leadQPreviewCoverBtn');
                $coverBtn.toggleClass('is-on', !!data.enabled).attr('aria-pressed', data.enabled ? 'true' : 'false');
                $coverBtn.prop('disabled', !!data.locked);
                return;
            }
            if (data.type !== 'mz-quotation-preview-state') {
                return;
            }
            if (data.saving) {
                $('#leadQPreviewSaveBtn')
                    .removeClass('d-none')
                    .prop('disabled', true)
                    .html('<i class="fas fa-spinner fa-spin mr-1"></i>Saving...');
                return;
            }
            if (data.saveError) {
                setPreviewDirty(true);
                return;
            }
            if (data.saved) {
                setPreviewDirty(false);
                var okMsg = data.message || 'Quotation saved.';
                if (data.version) {
                    okMsg += ' (v' + data.version + ')';
                }
                if (window.toastr && typeof window.toastr.success === 'function') {
                    window.toastr.success(okMsg);
                }
                var refreshLeadId = parseInt(data.lead_id, 10) || 0;
                if (!refreshLeadId) {
                    var $activeRow = $('table.crm-leads-table tbody tr.is-lead-highlight[data-lead-id]').first();
                    if (!$activeRow.length) {
                        $activeRow = $('table.crm-leads-table tbody tr[data-lead-id]').has('.js-lead-q-preview').first();
                    }
                    refreshLeadId = parseInt($activeRow.attr('data-lead-id'), 10) || 0;
                }
                if (refreshLeadId > 0 && typeof window.refreshLeadListRow === 'function') {
                    window.refreshLeadListRow(refreshLeadId);
                }
                return;
            }
            if (typeof data.dirty === 'boolean') {
                setPreviewDirty(data.dirty);
            }
        });

        $('#leadQPreviewSaveBtn').on('click.crmQPreview', function (e) {
            e.preventDefault();
            callFrameAction('qSavePreviewOnly', 'mz-quotation-preview-save', 'Could not save preview changes. Please try again.');
        });

        $('#leadQPreviewPrintBtn').on('click.crmQPreview', function (e) {
            e.preventDefault();
            callFrameAction('qPrintPreviewOnly', 'mz-quotation-preview-print', 'Could not print preview. Please try again.');
        });

        $('#leadQPreviewCoverBtn').on('click.crmQPreview', function (e) {
            e.preventDefault();
            callFrameAction('qToggleQuotationCover', 'mz-quotation-cover-toggle', 'Could not update the cover page. Please try again.');
        });

        $('#leadQPreviewDownloadBtn').on('click.crmQPreview', function (e) {
            e.preventDefault();
            callFrameAction('qDownloadPreviewPdf', 'mz-quotation-preview-download', 'Could not download preview. Please try again.');
        });

        $('#leadQuotationPreviewModal').on('hide.bs.modal.crmQPreview', function (e) {
            if (!previewDirty) {
                return;
            }
            if (!window.confirm('You have unsaved preview edits. Close without saving?')) {
                e.preventDefault();
            }
        });

        $('#leadQuotationPreviewModal').on('hidden.bs.modal.crmQPreview', function () {
            $('#leadQPreviewFrame').addClass('d-none').attr('src', 'about:blank');
            $('#leadQPreviewLoading').removeClass('d-none');
            previewEditHref = '';
            setPreviewDirty(false);
        });

        $(document).on('click.crmQPreview', '#leadQPreviewEditBtn', function (e) {
            e.preventDefault();
            if (previewDirty) {
                if (!window.confirm('You have unsaved preview edits. Open the editor without saving?')) {
                    return;
                }
                previewDirty = false;
            }
            var href = String($(this).attr('href') || previewEditHref || '').trim();
            if (!href || href === '#') {
                return;
            }
            $('#leadQuotationPreviewModal').modal('hide');
            openQuotationInWorkspaceTab(href, 'Edit Quotation');
        });
    }

    window.CrmQuotationPreview = {
        open: openLeadQuotationPreview,
        buildFrameSrc: buildPreviewFrameSrc,
        bind: bindPreviewModal
    };
    // Back-compat for callers that still use the old global name.
    window.openLeadQuotationPreview = openLeadQuotationPreview;

    $(function () {
        bindPreviewModal();
    });
})(jQuery, window);
