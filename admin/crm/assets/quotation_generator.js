/* Quotation Generator - form behaviour */
(function ($) {
    'use strict';

    var DAY_NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    var richEditors = ['inclusion', 'exclusion', 'payment_policy', 'cancellation_policy', 'terms_conditions', 'other_details'];

    function money(n) {
        n = parseFloat(n);
        if (isNaN(n)) n = 0;
        n = Math.round(n);
        return n.toLocaleString('en-IN', { maximumFractionDigits: 0 });
    }

    function esc(str) {
        return $('<div>').text(str == null ? '' : str).html();
    }

    /* ------------------------------------------------------------------ */
    /* Reusable CRM confirm modal + toast                                  */
    /* ------------------------------------------------------------------ */
    var qCrmConfirmState = {
        resolve: null,
        bound: false
    };

    function ensureQCrmConfirmModal() {
        var $m = $('#qCrmConfirmModal');
        if (!$m.length) {
            return $();
        }
        if (!$m.parent().is('body')) {
            $m.appendTo('body');
        }
        if (!qCrmConfirmState.bound) {
            qCrmConfirmState.bound = true;
            $(document).on('click', '#qCrmConfirmOk', function (e) {
                e.preventDefault();
                var resolve = qCrmConfirmState.resolve;
                qCrmConfirmState.resolve = null;
                $('#qCrmConfirmModal').modal('hide');
                if (typeof resolve === 'function') {
                    resolve(true);
                }
            });
            $(document).on('click', '#qCrmConfirmCancel', function (e) {
                e.preventDefault();
                $('#qCrmConfirmModal').modal('hide');
            });
            $m.on('show.bs.modal', function () {
                if (!$(this).parent().is('body')) {
                    $(this).appendTo('body');
                }
            }).on('shown.bs.modal', function () {
                var $backs = $('.modal-backdrop');
                if ($backs.length) {
                    $backs.last().css('z-index', 1095);
                }
                $('#qCrmConfirmOk').trigger('focus');
            }).on('hidden.bs.modal', function () {
                if ($('.modal.show').length) {
                    $('body').addClass('modal-open');
                }
                if (typeof qCrmConfirmState.resolve === 'function') {
                    var resolve = qCrmConfirmState.resolve;
                    qCrmConfirmState.resolve = null;
                    resolve(false);
                }
            });
        }
        return $m;
    }

    /**
     * Open a centered professional confirmation dialog.
     * @param {Object} options
     * @param {string} [options.title]
     * @param {string} [options.message]
     * @param {string} [options.confirmText]
     * @param {string} [options.cancelText]
     * @param {string} [options.variant] 'danger' | 'warning'
     * @param {string} [options.icon] font-awesome class, e.g. 'fas fa-trash-alt'
     * @returns {Promise<boolean>}
     */
    function qCrmConfirm(options) {
        options = options || {};
        var $m = ensureQCrmConfirmModal();
        if (!$m.length) {
            return Promise.resolve(window.confirm(String(options.message || options.title || 'Are you sure?')));
        }
        if (typeof qCrmConfirmState.resolve === 'function') {
            var prev = qCrmConfirmState.resolve;
            qCrmConfirmState.resolve = null;
            prev(false);
        }
        var variant = String(options.variant || 'danger').toLowerCase();
        var icon = String(options.icon || (variant === 'danger' ? 'fas fa-exclamation-triangle' : 'fas fa-exclamation-triangle'));
        $m.removeClass('is-danger is-warning is-success');
        if (variant === 'danger') {
            $m.addClass('is-danger');
        } else if (variant === 'success') {
            $m.addClass('is-success');
        } else {
            $m.addClass('is-warning');
        }
        $m.find('.q-crm-confirm-icon').html('<i class="' + esc(icon) + '"></i>');
        $('#qCrmConfirmTitle').text(options.title || 'Are you sure?');
        $('#qCrmConfirmMessage').text(options.message || 'Please confirm this action.');
        var $cancel = $('#qCrmConfirmCancel');
        if (options.hideCancel) {
            $cancel.hide();
        } else {
            $cancel.show().text(options.cancelText || 'Cancel');
        }
        $('#qCrmConfirmOk').text(options.confirmText || 'Confirm');
        return new Promise(function (resolve) {
            qCrmConfirmState.resolve = resolve;
            $m.modal('show');
        });
    }

    function qCrmToast(message, type) {
        message = String(message || '').trim();
        if (!message) {
            return;
        }
        type = String(type || 'info').toLowerCase();
        if (type !== 'success' && type !== 'error' && type !== 'info') {
            type = 'info';
        }
        var $wrap = $('#qCrmToastWrap');
        if (!$wrap.length) {
            $wrap = $('<div id="qCrmToastWrap" aria-live="polite" aria-atomic="true"></div>').appendTo('body');
        } else if (!$wrap.parent().is('body')) {
            $wrap.appendTo('body');
        }
        var icon = type === 'success' ? 'fas fa-check-circle'
            : (type === 'error' ? 'fas fa-exclamation-circle' : 'fas fa-info-circle');
        var $t = $('<div class="q-crm-toast is-' + type + '"></div>')
            .append($('<i></i>').addClass(icon))
            .append($('<span></span>').text(message))
            .appendTo($wrap);
        window.setTimeout(function () {
            $t.addClass('show');
        }, 20);
        window.setTimeout(function () {
            $t.removeClass('show');
            window.setTimeout(function () {
                $t.remove();
            }, 220);
        }, 3200);
    }

    /**
     * Single-button professional alert (success / error / info). No browser alert().
     * @returns {Promise<boolean>}
     */
    function qCrmAlert(options) {
        options = options || {};
        var variant = String(options.variant || options.type || 'info').toLowerCase();
        if (variant === 'error') {
            variant = 'danger';
        }
        var icon = String(options.icon || (
            variant === 'success' ? 'fas fa-check-circle'
                : (variant === 'danger' ? 'fas fa-times-circle' : 'fas fa-info-circle')
        ));
        return qCrmConfirm({
            title: options.title || (variant === 'success' ? 'Saved' : (variant === 'danger' ? 'Could not save' : 'Notice')),
            message: options.message || '',
            confirmText: options.confirmText || options.okText || 'OK',
            hideCancel: true,
            variant: variant === 'success' ? 'success' : (variant === 'danger' ? 'danger' : 'warning'),
            icon: icon
        });
    }

    window.qCrmConfirm = qCrmConfirm;
    window.qCrmToast = qCrmToast;
    window.qCrmAlert = qCrmAlert;

    // admin root URL (page lives at .../admin/crm/quotation_generator.php)
    var ADMIN_BASE = location.href.replace(/[?#].*$/, '').replace(/\/crm\/[^\/]*$/, '/');

    function absUrl(u) {
        if (!u) return '';
        if (/^(https?:)?\/\//i.test(u) || /^data:/i.test(u)) return u;
        // Resolve relative to ADMIN_BASE so ../images/... and img/... both work.
        try {
            return new URL(String(u).replace(/^\//, ''), ADMIN_BASE).href;
        } catch (err) {
            return ADMIN_BASE + String(u).replace(/^\//, '');
        }
    }

    function fmtDayDate(baseStr, offset) {
        if (!baseStr) return '';
        var iso = normalizeLegacyDateInput(baseStr);
        if (!iso) return '';
        var d = new Date(iso + 'T00:00:00');
        if (isNaN(d.getTime())) return '';
        d.setDate(d.getDate() + offset);
        var dd = String(d.getDate()).padStart(2, '0');
        var mm = String(d.getMonth() + 1).padStart(2, '0');
        var yyyy = d.getFullYear();
        return dd + '/' + mm + '/' + yyyy + ' ' + DAY_NAMES[d.getDay()];
    }

    function normalizeLegacyDateInput(val) {
        val = String(val || '').trim();
        if (!val || val === '0000-00-00') return '';
        if (/^\d{4}-\d{2}-\d{2}$/.test(val)) return val;
        var m = val.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/);
        if (m) {
            return m[3] + '-' + String(m[2]).padStart(2, '0') + '-' + String(m[1]).padStart(2, '0');
        }
        if (typeof moment !== 'undefined') {
            var parsed = moment(val, ['DD/MM/YYYY', 'DD-MM-YYYY', 'D MMM YYYY', 'DD MMM YYYY'], true);
            if (parsed.isValid()) return parsed.format('YYYY-MM-DD');
        }
        return val;
    }

    /** Display format used across Quotation Generator inputs. */
    function formatDisplayDate(val) {
        var iso = normalizeLegacyDateInput(val);
        if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) {
            return String(val || '').trim();
        }
        var parts = iso.split('-');
        return parts[2] + '/' + parts[1] + '/' + parts[0];
    }

    function setDateInputValue($input, val) {
        if (!$input || !$input.length) {
            return;
        }
        var display = val ? formatDisplayDate(val) : '';
        $input.val(display);
        if ($input.hasClass('hasDatepicker') && $.fn.datepicker) {
            try {
                $input.datepicker('setDate', display || null);
            } catch (e) { /* ignore */ }
        }
    }

    function initQuotationDatePickers($root) {
        if (!$.fn.datepicker) {
            return;
        }
        var $scope = $root && $root.length ? $root : $('.crm-quotation-gen');
        if (!$scope.length) {
            $scope = $(document);
        }
        $scope.find('input.js-q-date-input').each(function () {
            var $input = $(this);
            var current = formatDisplayDate($input.val());
            if (current !== String($input.val() || '').trim()) {
                $input.val(current);
            }
            if ($input.hasClass('hasDatepicker')) {
                try {
                    $input.datepicker('destroy');
                } catch (e) { /* ignore */ }
            }
            $input.attr({
                placeholder: 'dd/mm/yyyy',
                autocomplete: 'off',
                inputmode: 'numeric'
            });
            $input.datepicker({
                dateFormat: 'dd/mm/yy',
                changeMonth: true,
                changeYear: true,
                yearRange: 'c-5:c+15',
                showButtonPanel: true,
                closeText: 'Done',
                currentText: 'Today',
                prevText: '',
                nextText: '',
                beforeShow: function (input, inst) {
                    inst.dpDiv.addClass('crm-q-datepicker');
                    inst.dpDiv.css({ zIndex: 2200 });
                },
                onSelect: function () {
                    $(this).trigger('change');
                },
                onClose: function () {
                    $(this).blur();
                }
            });
            if (current) {
                try {
                    $input.datepicker('setDate', current);
                } catch (e2) { /* ignore */ }
            }
        });
    }

    /* ------------------------------------------------------------------ */
    /* Accordions                                                          */
    /* ------------------------------------------------------------------ */
    function onAccordionBodyShown($body) {
        if (!$body || !$body.length || !$body.is(':visible')) {
            return;
        }
        if ($body.attr('id') === 'qSectionBody4' || $body.find('#qItineraryDays').length) {
            initItineraryEditors();
        }
        if ($body.hasClass('q-day-body')) {
            var editorId = $body.closest('.q-day-card').attr('data-editor-id');
            if (editorId) {
                initQuotationSummernote($('#' + editorId), 160, itineraryDaySummernoteToolbar());
                updateDayCharCount($body.closest('.q-day-card'));
            }
            return;
        }
        $body.find('textarea.q-editor').each(function () {
            initQuotationSummernote($(this), quotationEditorHeight($(this)));
        });
    }

    function toggleAccordionHead($head, forceOpen) {
        if (!$head || !$head.length) {
            return;
        }
        var target = $head.attr('data-target') || $head.data('target');
        var $body = $(target);
        if (!$body.length) {
            return;
        }
        var shouldOpen = forceOpen === true ? true : (forceOpen === false ? false : $body.is(':hidden'));
        var onDone = typeof arguments[2] === 'function' ? arguments[2] : null;
        if (shouldOpen) {
            $head.removeClass('collapsed').attr('aria-expanded', 'true');
            $body.stop(true, true).slideDown(150, function () {
                onAccordionBodyShown($body);
                if (typeof syncUnlockedWizardSections === 'function') {
                    syncUnlockedWizardSections();
                }
                if (onDone) {
                    onDone();
                }
            });
        } else {
            $head.addClass('collapsed').attr('aria-expanded', 'false');
            $body.stop(true, true).slideUp(150, function () {
                if (typeof syncUnlockedWizardSections === 'function') {
                    syncUnlockedWizardSections();
                }
                if (onDone) {
                    onDone();
                }
            });
        }
    }

    function expandWizardSection(step, onDone) {
        step = parseInt(step, 10);
        if (isNaN(step) || step < 1) {
            if (typeof onDone === 'function') {
                onDone();
            }
            return;
        }
        var $body = $('#qSectionBody' + step);
        var $head = $body.prev('.q-section-accordion-head');
        if (!$head.length) {
            $head = $('#qWizardSection' + step).find('.q-section-accordion-head').first();
            $body = $('#qSectionBody' + step);
        }
        if ($head.length && $body.length && $head.hasClass('collapsed')) {
            toggleAccordionHead($head, true, onDone);
        } else if (typeof onDone === 'function') {
            onDone();
        }
    }

    function expandDayCard($card) {
        if (!$card || !$card.length) {
            return;
        }
        var idx = parseInt($card.attr('data-day-index'), 10);
        if (isNaN(idx)) {
            idx = $('#qItineraryDays .q-day-card').index($card);
        }
        showItineraryDay(idx, { scroll: true });
    }

    $(document).on('click', '.q-section-accordion-head', function (e) {
        if ($(e.target).closest('[data-accordion-ignore]').length) {
            return;
        }
        toggleAccordionHead($(this));
    });

    $(document).on('keydown', '.q-section-accordion-head', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            if ($(e.target).closest('[data-accordion-ignore]').length) {
                return;
            }
            toggleAccordionHead($(this));
        }
    });

    $(document).on('keydown', '.q-terms-item-head', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            toggleAccordionHead($(this));
        }
    });

    $(document).on('click', '.q-accordion-head:not(.q-section-accordion-head):not(.q-day-head)', function () {
        toggleAccordionHead($(this));
    });


    /* ------------------------------------------------------------------ */
    /* Flight / Train rows                                                 */
    /* ------------------------------------------------------------------ */
    var FLIGHT_SUPPLIER_LEGACY = ['MakeMyTrip', 'ClearTrip', 'Goibibo', 'Yatra', 'EaseMyTrip', 'Direct'];
    var qFlightSupplierCreateTarget = null;

    function getFlightSupplierList() {
        return (typeof Q_FLIGHT_SUPPLIERS !== 'undefined' && Array.isArray(Q_FLIGHT_SUPPLIERS))
            ? Q_FLIGHT_SUPPLIERS
            : [];
    }

    function upsertFlightSupplierInList(id, name) {
        id = parseInt(id, 10) || 0;
        name = String(name || '').trim();
        if (id < 1 || !name) {
            return;
        }
        if (typeof Q_FLIGHT_SUPPLIERS === 'undefined' || !Array.isArray(Q_FLIGHT_SUPPLIERS)) {
            window.Q_FLIGHT_SUPPLIERS = [];
        }
        var found = false;
        Q_FLIGHT_SUPPLIERS.forEach(function (s) {
            if (s && parseInt(s.id, 10) === id) {
                s.name = name;
                found = true;
            }
        });
        if (!found) {
            Q_FLIGHT_SUPPLIERS.push({ id: id, name: name });
            Q_FLIGHT_SUPPLIERS.sort(function (a, b) {
                return String(a.name || '').localeCompare(String(b.name || ''), undefined, { sensitivity: 'base' });
            });
        }
    }

    function normalizeFlightData(data) {
        data = data || {};
        return {
            from: data.from || '',
            to: data.to || '',
            name: data.name || '',
            fl_tr_no: data.fl_tr_no || data.pnr || data.fno || '',
            dep_date: normalizeLegacyDateInput(data.dep_date || data.date || ''),
            dep_time: data.dep_time || data.time || '',
            arr_date: normalizeLegacyDateInput(data.arr_date || data.arv_date || data.dep_date || data.date || ''),
            arr_time: data.arr_time || data.arv_time || '',
            fare: data.fare !== undefined && data.fare !== '' ? data.fare : (data.amount || ''),
            supplier_id: data.supplier_id || '',
            supplier: data.supplier || '',
            hand_baggage: data.hand_baggage || data.handBaggage || data.cabin_baggage || data.cabinBaggage || '',
            checkin_baggage: data.checkin_baggage || data.checkinBaggage || data.check_in_baggage || data.checkInBaggage || '',
            layover_time: data.layover_time || '',
            layover_at: data.layover_at || '',
            journey_start: data.journey_start ? true : false,
            journey_label: normalizeFlightJourneyType(data.journey_label || data.direction || data.trip_type || '') || (data.journey_label || ''),
            journey_uid: String(data.journey_uid || data.group_id || '').trim(),
            _legacy_type: data._legacy_type || ''
        };
    }

    var qFlightJourneyUidSeq = 1;
    function nextFlightJourneyUid() {
        qFlightJourneyUidSeq += 1;
        return 'fj_' + Date.now().toString(36) + '_' + qFlightJourneyUidSeq;
    }

    function normalizeFlightJourneyType(label) {
        var s = String(label || '').trim().toLowerCase();
        if (!s) {
            return '';
        }
        if (s === 'return' || s === 'inbound' || s === 'ret' || s.indexOf('return') === 0) {
            return 'Return';
        }
        if (
            s === 'onward' ||
            s === 'outbound' ||
            s === 'out' ||
            s === 'departure' ||
            s === 'flight' ||
            s.indexOf('onward') === 0 ||
            s.indexOf('outbound') === 0
        ) {
            return 'Onward';
        }
        return '';
    }

    function flightJourneyTypeMarkup(type, isFirst) {
        var resolved = normalizeFlightJourneyType(type) || (isFirst ? 'Onward' : 'Return');
        if (isFirst) {
            return '' +
                '<span class="q-flight-journey-type is-fixed" title="First flight is Onward by default">' +
                '<i class="fas fa-plane-departure" aria-hidden="true"></i>' +
                '<span>Onward</span>' +
                '<input type="hidden" class="f-journey-type" value="Onward">' +
                '</span>';
        }
        return '' +
            '<label class="q-flight-journey-type is-select">' +
            '<span class="sr-only">Flight direction</span>' +
            '<select class="form-control form-control-sm f-journey-type" aria-label="Flight direction">' +
            '<option value="Onward"' + (resolved === 'Onward' ? ' selected' : '') + '>Onward</option>' +
            '<option value="Return"' + (resolved === 'Return' ? ' selected' : '') + '>Return</option>' +
            '</select>' +
            '</label>';
    }

    function syncFlightJourneyCardType($card, type) {
        if (!$card || !$card.length) {
            return;
        }
        var resolved = normalizeFlightJourneyType(type) || 'Onward';
        var $rows = $card.find('.q-flight-row');
        $rows.each(function (idx) {
            var $row = $(this);
            $row.find('.f-journey-start').val(idx === 0 ? '1' : '0');
            $row.find('.f-journey-label').val(idx === 0 ? resolved : '');
        });
        var $type = $card.find('.f-journey-type').first();
        if ($type.length) {
            $type.val(resolved);
        }
    }

    function flightJourneyKindLabel(segmentCount) {
        return segmentCount > 1 ? 'Connecting Flight' : 'Direct Flight';
    }

    function ensureFlightJourneyToolbar($card) {
        if (!$card || !$card.length) {
            return $();
        }
        var $toolbar = $card.children('.q-flight-journey-toolbar').first();
        if ($toolbar.length) {
            return $toolbar;
        }
        $toolbar = $(
            '<div class="q-flight-journey-toolbar">' +
            '<button type="button" class="q-flight-drag-handle" title="Drag to reorder flight" aria-label="Drag to reorder flight">' +
            '<i class="fas fa-grip-vertical" aria-hidden="true"></i>' +
            '</button>' +
            '<div class="q-flight-journey-kind" role="status"></div>' +
            '</div>'
        );
        var $typeWrap = $card.children('.q-flight-journey-type-wrap').first();
        if ($typeWrap.length) {
            $typeWrap.after($toolbar);
        } else {
            $card.prepend($toolbar);
        }
        // Adopt any legacy badge that sat directly on the card.
        var $legacyBadge = $card.children('.q-flight-journey-kind').first();
        if ($legacyBadge.length) {
            $toolbar.find('.q-flight-journey-kind').replaceWith($legacyBadge);
        }
        return $toolbar;
    }

    function updateFlightJourneyKindLabels() {
        $('#qFlightRows > .q-flight-journey-card').each(function () {
            var $card = $(this);
            var count = $card.find('.q-flight-row').length;
            var isConnecting = count > 1;
            var kind = flightJourneyKindLabel(count);
            var $toolbar = ensureFlightJourneyToolbar($card);
            var $badge = $toolbar.find('.q-flight-journey-kind').first();
            if (!$badge.length) {
                $badge = $('<div class="q-flight-journey-kind" role="status"></div>');
                $toolbar.append($badge);
            }
            $badge
                .toggleClass('is-connecting', isConnecting)
                .toggleClass('is-direct', !isConnecting)
                .html(
                    '<i class="fas ' + (isConnecting ? 'fa-project-diagram' : 'fa-plane') + '" aria-hidden="true"></i>' +
                    '<span>' + kind + '</span>'
                );
        });
        syncFlightJourneySortableState();
    }

    function syncFlightJourneySortableState() {
        var $list = $('#qFlightRows');
        if (!$list.length) {
            return;
        }
        var count = $list.children('.q-flight-journey-card').length;
        var canSort = count >= 2;
        $list.toggleClass('is-sortable', canSort);
        $list.find('.q-flight-drag-handle')
            .prop('disabled', !canSort)
            .attr('aria-disabled', canSort ? 'false' : 'true')
            .toggleClass('is-disabled', !canSort);
        if ($list.data('ui-sortable')) {
            try {
                $list.sortable(canSort ? 'enable' : 'disable');
            } catch (eSortState) { /* ignore */ }
        }
    }

    function initFlightJourneySortable() {
        var $list = $('#qFlightRows');
        if (!$list.length || typeof $.fn.sortable !== 'function') {
            return;
        }
        if ($list.data('ui-sortable')) {
            syncFlightJourneySortableState();
            return;
        }

        $list.sortable({
            items: '> .q-flight-journey-card',
            handle: '.q-flight-drag-handle',
            axis: 'y',
            tolerance: 'pointer',
            distance: 4,
            opacity: 0.98,
            cursor: 'grabbing',
            placeholder: 'q-flight-journey-placeholder',
            forcePlaceholderSize: true,
            forceHelperSize: true,
            scroll: true,
            scrollSensitivity: 60,
            scrollSpeed: 12,
            cancel: 'input, textarea, select, button:not(.q-flight-drag-handle), .select2-container, a',
            start: function (e, ui) {
                var $helper = ui.helper && ui.helper.length ? ui.helper : ui.item;
                var $ph = ui.placeholder;
                // Width must match the in-flow card / list content box (not getBoundingClientRect
                // after absolute positioning, which can already be wrong).
                var $peer = $list.children('.q-flight-journey-card')
                    .not(ui.item)
                    .not('.ui-sortable-placeholder')
                    .first();
                var lockWidth = $peer.length
                    ? Math.round($peer.outerWidth())
                    : Math.round($list.width());
                var lockHeight = Math.max(72, Math.round(ui.item.outerHeight()));
                // CRITICAL: ui.originalPosition.left is in the helper's offset-parent space.
                // Never use $(...).offset().left (document coords) as CSS left — that caused
                // the left/right horizontal drift relative to the sidebar/content layout.
                var lockLeft = (ui.originalPosition && typeof ui.originalPosition.left === 'number')
                    ? ui.originalPosition.left
                    : 0;

                ui.item.addClass('is-dragging');
                $list.addClass('is-sorting');
                ui.item.data('qFlightDragLock', {
                    width: lockWidth,
                    height: lockHeight,
                    left: lockLeft
                });

                // Constrain sortable's own position model (root fix for vertical-only drag).
                if (ui.position) {
                    ui.position.left = lockLeft;
                }

                $helper.css({
                    width: lockWidth,
                    maxWidth: lockWidth,
                    minWidth: lockWidth,
                    left: lockLeft,
                    marginLeft: 0,
                    marginRight: 0,
                    boxSizing: 'border-box'
                });

                if ($ph && $ph.length) {
                    $ph.css({
                        width: '100%',
                        maxWidth: '100%',
                        height: lockHeight,
                        minHeight: lockHeight,
                        margin: 0,
                        boxSizing: 'border-box'
                    });
                }

                try {
                    if ($.fn.select2) {
                        ui.item.find('select.f-supplier').each(function () {
                            var $sel = $(this);
                            if ($sel.data('select2')) {
                                $sel.select2('close');
                            }
                        });
                    }
                } catch (eClose) { /* ignore */ }
            },
            sort: function (e, ui) {
                var lock = ui.item.data('qFlightDragLock');
                var $helper = ui.helper && ui.helper.length ? ui.helper : ui.item;
                if (!lock || !$helper.length) {
                    return;
                }
                // Keep horizontal position frozen in offset-parent coordinates.
                // Mutating ui.position is what jQuery UI uses for the helper placement.
                if (ui.position) {
                    ui.position.left = lock.left;
                }
                $helper.css({
                    left: lock.left,
                    width: lock.width,
                    maxWidth: lock.width,
                    minWidth: lock.width
                });
            },
            stop: function (e, ui) {
                var $item = ui.item;
                $item.removeClass('is-dragging').removeData('qFlightDragLock');
                $list.removeClass('is-sorting');
                $item.css({
                    width: '',
                    maxWidth: '',
                    minWidth: '',
                    height: '',
                    left: '',
                    top: '',
                    position: '',
                    margin: '',
                    marginLeft: '',
                    marginRight: '',
                    boxSizing: ''
                });
            },
            update: function () {
                // DOM order drives collectFlights → preview, pricing, PDF, and DB save.
                refreshFlightJourneyTypes();
                refreshFlightLayovers();
                try {
                    if (typeof recalcCosts === 'function') {
                        recalcCosts();
                    }
                } catch (eCost) { /* ignore */ }
                try {
                    if (typeof scheduleSyncReturnAirfareInclusion === 'function') {
                        scheduleSyncReturnAirfareInclusion();
                    }
                } catch (eInc) { /* ignore */ }
                try {
                    if (typeof refreshOpenQuotationPreview === 'function') {
                        refreshOpenQuotationPreview();
                    }
                } catch (ePrev) { /* ignore */ }
                try {
                    if (typeof saveFormDraftToStorage === 'function') {
                        saveFormDraftToStorage();
                    }
                } catch (eDraft) { /* ignore */ }
            }
        });
        syncFlightJourneySortableState();
    }

    function refreshFlightJourneyTypes() {
        var $cards = $('#qFlightRows > .q-flight-journey-card');
        $cards.each(function (index) {
            var $card = $(this);
            var isFirst = index === 0;
            var current = normalizeFlightJourneyType(
                $card.find('.f-journey-type').val() ||
                $card.find('.q-flight-row').first().find('.f-journey-label').val() ||
                ''
            );
            if (isFirst) {
                current = 'Onward';
            } else if (!current) {
                current = 'Return';
            }
            // Keep Onward/Return in the DOM (hidden) for pricing / collectFlights.
            var $wrap = $card.children('.q-flight-journey-type-wrap').first();
            if (!$wrap.length) {
                $wrap = $('<span class="q-flight-journey-type-wrap" aria-hidden="true"></span>');
                $card.prepend($wrap);
            }
            $wrap.html(flightJourneyTypeMarkup(current, isFirst));
            syncFlightJourneyCardType($card, current);
        });
        updateFlightJourneyKindLabels();
    }

    function parseFlightDateTimeMoment(dateVal, timeVal) {
        if (typeof moment === 'undefined') {
            var dt = parseFlightDateTime(dateVal, timeVal);
            return dt ? moment(dt) : null;
        }
        var dateStr = normalizeLegacyDateInput(dateVal);
        var timeStr = String(timeVal || '').trim();
        if (!dateStr) {
            return null;
        }
        if (!timeStr) {
            timeStr = '00:00';
        }
        var m = moment(dateStr + ' ' + timeStr, ['YYYY-MM-DD HH:mm', 'YYYY-MM-DD HH:mm:ss', 'DD/MM/YYYY HH:mm'], true);
        return m.isValid() ? m : null;
    }

    function formatLayoverMinutes(totalMinutes) {
        if (!totalMinutes || totalMinutes <= 0) {
            return '';
        }
        var hours = Math.floor(totalMinutes / 60);
        var minutes = totalMinutes % 60;
        if (hours > 0 && minutes > 0) {
            return hours + ' hrs ' + minutes + ' min';
        }
        if (hours > 0) {
            return hours + ' hr' + (hours > 1 ? 's' : '');
        }
        return minutes + ' min';
    }

    /** Connections longer than this are treated as a new journey, not a layover. */
    var Q_FLIGHT_MAX_LAYOVER_MINUTES = 24 * 60;

    function calcLayoverMinutesBetweenData(prev, cur) {
        prev = normalizeFlightData(prev);
        cur = normalizeFlightData(cur);
        if (!flightPlacesConnect(prev.to, cur.from)) {
            return -1;
        }
        var prevArr = parseFlightDateTimeMoment(prev.arr_date, prev.arr_time);
        var curDep = parseFlightDateTimeMoment(cur.dep_date, cur.dep_time);
        if (!prevArr || !curDep) {
            return -1;
        }
        return curDep.diff(prevArr, 'minutes');
    }

    function flightSegmentFareAmount(data) {
        var n = parseFloat(data && data.fare);
        return (!isNaN(n) && n > 0) ? n : 0;
    }

    /**
     * Decide whether `nextData` starts a new independently selected journey.
     * Never merge separate selections just because airports happen to match.
     * Explicit journey_uid / journey_start always force a new card.
     */
    function shouldStartNewFlightGroup(currentGroup, nextData) {
        if (!currentGroup || !currentGroup.rows || !currentGroup.rows.length) {
            return true;
        }
        var d = normalizeFlightData(nextData);
        var curUid = String((currentGroup.rows[0] && currentGroup.rows[0].journey_uid) || '').trim();
        var nextUid = String(d.journey_uid || '').trim();
        if (nextUid && curUid && nextUid !== curUid) {
            return true;
        }
        if (nextUid && !curUid) {
            return true;
        }
        if (d.journey_start) {
            return true;
        }
        // Same journey_uid without journey_start → keep inside this connecting card.
        if (nextUid && curUid && nextUid === curUid) {
            return false;
        }
        var prev = currentGroup.rows[currentGroup.rows.length - 1];
        var layMins = calcLayoverMinutesBetweenData(prev, d);
        // Not connected, or gap too long for a connection layover → new journey.
        if (layMins < 0 || layMins > Q_FLIGHT_MAX_LAYOVER_MINUTES) {
            return true;
        }
        // A priced leg after a group that already has a fare is a separate selection
        // (connecting follow-on legs are normally stored with fare 0).
        if (flightSegmentFareAmount(d) > 0) {
            var groupHasFare = currentGroup.rows.some(function (r) {
                return flightSegmentFareAmount(r) > 0;
            });
            if (groupHasFare) {
                return true;
            }
        }
        return false;
    }

    function groupFlightsForDisplay(flights) {
        var groups = [];
        var current = null;
        (flights || []).forEach(function (f) {
            var d = normalizeFlightData(f);
            if (shouldStartNewFlightGroup(current, d)) {
                if (current) {
                    groups.push(current);
                }
                current = {
                    label: d.journey_label || '',
                    rows: [d]
                };
            } else {
                current.rows.push(d);
            }
        });
        if (current) {
            groups.push(current);
        }
        groups.forEach(function (group, index) {
            if (index === 0) {
                group.label = 'Onward';
            } else {
                group.label = normalizeFlightJourneyType(group.label) || 'Return';
            }
        });
        return groups;
    }

    function buildFlightJourneySummary(rows, opts) {
        opts = opts || {};
        var first = normalizeFlightData(rows[0] || {});
        var last = normalizeFlightData(rows[rows.length - 1] || {});
        var segs = rows.length;
        var stops = Math.max(0, segs - 1);
        var stopsLabel = stops === 0 ? 'Non-stop' : (stops + ' stop' + (stops > 1 ? 's' : ''));
        var fare = opts.totalFare || first.fare || '';
        var label = normalizeFlightJourneyType(opts.label || first.journey_label || '') || 'Onward';
        return {
            label: label,
            from: first.from || '',
            to: last.to || '',
            segments: segs,
            stopsLabel: stopsLabel,
            fare: fare
        };
    }

    function appendFlightJourneyCard(rows, opts) {
        opts = opts || {};
        rows = (rows || []).map(normalizeFlightData);
        if (!rows.length) {
            return;
        }
        var summary = buildFlightJourneySummary(rows, opts);
        var journeyUid = String(opts.journey_uid || rows[0].journey_uid || '').trim() || nextFlightJourneyUid();
        var $card = $('<div class="q-flight-journey-card"></div>');
        $card.attr('data-journey-uid', journeyUid);
        var isFirstCard = $('#qFlightRows > .q-flight-journey-card').length === 0;
        var typeLabel = isFirstCard ? 'Onward' : (normalizeFlightJourneyType(summary.label) || 'Return');
        // Onward/Return stays hidden for pricing; Direct/Connecting badge is shown via refreshFlightJourneyTypes.
        $card.append(
            '<span class="q-flight-journey-type-wrap" aria-hidden="true">' +
            flightJourneyTypeMarkup(typeLabel, isFirstCard) +
            '</span>'
        );
        var $body = $('<div class="q-flight-journey-body"></div>');
        rows.forEach(function (row, idx) {
            row.journey_uid = journeyUid;
            if (idx === 0) {
                row.journey_start = true;
                row.journey_label = typeLabel;
            } else {
                row.journey_start = false;
                row.journey_label = '';
            }
            $body.append(flightRowHtml(row, { hideRemove: true }));
        });
        $card.append($body);
        $('#qFlightRows').append($card);
        refreshFlightJourneyTypes();
    }

    function renderFlightList(flights) {
        $('#qFlightRows').empty();
        var groups = groupFlightsForDisplay(flights);
        groups.forEach(function (group) {
                appendFlightJourneyCard(group.rows, { label: group.label });
        });
        renumberFlightRows();
        qInitSupplierSelect2In($('#qFlightRows'));
        initQuotationDatePickers($('#qFlightRows'));
        refreshFlightLayovers();
        refreshFlightJourneyTypes();
        scheduleSyncReturnAirfareInclusion();
    }

    function flightSupplierOptionsHtml(selectedId, selectedName) {
        var selectedVal = String(selectedId || '').trim();
        var selectedLabel = String(selectedName || '').trim();
        // Legacy rows stored supplier name in `supplier` with no id.
        if (!selectedVal && selectedLabel) {
            selectedVal = selectedLabel;
        }
        var list = getFlightSupplierList();
        var html = '<option value="">Select</option>';
        var found = false;
        var seenNames = {};

        list.forEach(function (s) {
            if (!s) {
                return;
            }
            var id = String(s.id || '').trim();
            var name = String(s.name || '').trim();
            if (!id || !name) {
                return;
            }
            seenNames[name.toLowerCase()] = true;
            var isSelected = (selectedVal !== '' && selectedVal === id)
                || (selectedLabel !== '' && selectedLabel.toLowerCase() === name.toLowerCase())
                || (selectedVal !== '' && selectedVal.toLowerCase() === name.toLowerCase());
            if (isSelected) {
                found = true;
                selectedVal = id;
            }
            html += '<option value="' + esc(id) + '" data-name="' + esc(name) + '"' + (isSelected ? ' selected' : '') + '>' + esc(name) + '</option>';
        });

        FLIGHT_SUPPLIER_LEGACY.forEach(function (name) {
            if (seenNames[String(name).toLowerCase()]) {
                return;
            }
            var isSelected = selectedVal !== '' && selectedVal.toLowerCase() === String(name).toLowerCase();
            if (isSelected) {
                found = true;
            }
            html += '<option value="' + esc(name) + '" data-name="' + esc(name) + '"' + (isSelected ? ' selected' : '') + '>' + esc(name) + '</option>';
        });

        if (selectedVal && !found) {
            html += '<option value="' + esc(selectedVal) + '" data-name="' + esc(selectedLabel || selectedVal) + '" selected>' +
                esc(selectedLabel || selectedVal) + '</option>';
        }

        html += '<option value="__create__">+ Create new supplier…</option>';
        return html;
    }

    function qRestoreSupplierSearchField($sel) {
        var data = $sel && $sel.data('select2');
        if (!data) {
            return;
        }
        var $selection = data.$selection;
        var $dropdown = data.$dropdown;
        if (!$selection) {
            return;
        }
        var $search = $selection.find('.select2-search__field, .q-supplier-inline-search-field');
        if ($search.length) {
            var clearDebounce = $search.data('qSupplierDebounceClear');
            if (typeof clearDebounce === 'function') {
                try {
                    clearDebounce();
                } catch (eClear) { /* ignore */ }
            }
            if ($dropdown && $dropdown.length) {
                var $host = $dropdown.find('.select2-search--dropdown');
                if ($host.length) {
                    $host.append($search);
                } else {
                    $search.remove();
                }
            } else {
                $search.remove();
            }
        }
        if ($dropdown && $dropdown.length) {
            $dropdown.find('.q-supplier-inline-search-field').removeClass('q-supplier-inline-search-field');
            $dropdown.removeClass('q-supplier-inline-search');
        }
        $search.removeClass('q-supplier-inline-search-field');
        $selection.removeClass('q-supplier-searching');
        $selection.find('.select2-selection__rendered').removeClass('q-supplier-search-host');
    }

    function isQuotationSupplierSearchField(el) {
        if (!el) {
            return false;
        }
        var node = el.nodeType === 1 ? el : (el.jquery ? el[0] : null);
        if (!node || !node.classList) {
            return false;
        }
        return node.classList.contains('select2-search__field')
            || node.classList.contains('q-supplier-inline-search-field');
    }

    /** Current typed text in the open supplier Select2 search box. */
    function qReadSupplierSearchTerm($sel) {
        var term = '';
        if (!$sel || !$sel.length) {
            return '';
        }
        try {
            var data = $sel.data('select2');
            if (data) {
                var $search = $();
                if (data.$selection && data.$selection.length) {
                    $search = data.$selection.find('.select2-search__field, .q-supplier-inline-search-field');
                }
                if ((!$search || !$search.length) && data.$dropdown && data.$dropdown.length) {
                    $search = data.$dropdown.find('.select2-search__field, .q-supplier-inline-search-field');
                }
                if ($search && $search.length) {
                    term = String($search.val() || '').trim();
                }
            }
        } catch (eRead) { /* ignore */ }
        if (!term) {
            term = String($sel.data('qSupplierSearchTerm') || '').trim();
        }
        return term;
    }

    function qRememberSupplierSearchTerm($sel, term) {
        if (!$sel || !$sel.length) {
            return;
        }
        $sel.data('qSupplierSearchTerm', String(term == null ? '' : term));
    }

    function qBindSupplierInlineSearchKeys($search) {
        if (!$search || !$search.length) {
            return;
        }
        // Select2 treats Space as "select highlighted option" on the selection/results
        // container. Keep Space inside the search field without blocking insertion.
        $search
            .off('keydown.qSupplierType keypress.qSupplierType')
            .on('keydown.qSupplierType keypress.qSupplierType', function (e) {
                var key = e.key || '';
                var which = e.which || e.keyCode || 0;
                if (key === ' ' || key === 'Spacebar' || which === 32) {
                    e.stopPropagation();
                    e.stopImmediatePropagation();
                }
            });
    }

    /** Debounce Select2's local filter so each keystroke does not rebuild the results list. */
    function qInstallDebouncedSupplierSearch($search, $sel) {
        if (!$search || !$search.length) {
            return;
        }
        var el = $search[0];
        if (!el || el._qSupplierDebounceBound) {
            return;
        }
        el._qSupplierDebounceBound = true;
        var timer = null;
        var lastTerm = null;
        el.addEventListener('input', function (e) {
            // Keep live typed text for Create New Supplier prefill (before dropdown closes).
            qRememberSupplierSearchTerm($sel, $search.val());
            // Allow the synthetic pass-through after debounce.
            if (el._qSupplierSearchPass) {
                return;
            }
            // Stop Select2's immediate filter; we'll trigger one after the pause.
            e.stopImmediatePropagation();
            clearTimeout(timer);
            timer = setTimeout(function () {
                var term = String($search.val() || '');
                qRememberSupplierSearchTerm($sel, term);
                if (term === lastTerm) {
                    return;
                }
                lastTerm = term;
                el._qSupplierSearchPass = true;
                try {
                    // triggerHandler avoids bubbling into form-wide draft/autosave listeners.
                    $search.triggerHandler('input');
                } finally {
                    el._qSupplierSearchPass = false;
                }
            }, 140);
        }, true);
        $search.data('qSupplierDebounceClear', function () {
            clearTimeout(timer);
            timer = null;
        });
    }

    function qMountSupplierInlineSearch($sel) {
        var data = $sel && $sel.data('select2');
        if (!data) {
            return;
        }
        var $selection = data.$selection;
        var $dropdown = data.$dropdown;
        if (!$selection || !$dropdown) {
            return;
        }
        var $search = $dropdown.find('.select2-search__field');
        if (!$search.length) {
            $search = $selection.find('.select2-search__field');
        }
        if (!$search.length) {
            return;
        }
        var placeholder = String($sel.data('qSupplierPlaceholder') || 'Search…');
        $dropdown.addClass('q-supplier-inline-search');
        $selection.addClass('q-supplier-searching');
        $selection.find('.select2-selection__rendered').addClass('q-supplier-search-host');
        // Keep absolute search overlay clipped to the supplier box.
        if ($selection.css('position') === 'static') {
            $selection.css('position', 'relative');
        }
        $search
            .addClass('q-supplier-inline-search-field')
            .attr('placeholder', placeholder)
            .attr('autocomplete', 'off')
            .attr('autocapitalize', 'off')
            .attr('spellcheck', 'false')
            .val('');
        qRememberSupplierSearchTerm($sel, '');
        qBindSupplierInlineSearchKeys($search);
        qInstallDebouncedSupplierSearch($search, $sel);
        // Type in the actual supplier field (selection), not a nested dropdown search.
        $selection.prepend($search);
        window.setTimeout(function () {
            try {
                $search.trigger('focus');
            } catch (e) { /* ignore */ }
        }, 0);
    }

    function qDestroySupplierSelect2($sel) {
        if (!$sel || !$sel.length || !$.fn.select2) {
            return;
        }
        qRestoreSupplierSearchField($sel);
        if ($sel.hasClass('select2-hidden-accessible')) {
            try {
                $sel.select2('destroy');
            } catch (e) { /* ignore */ }
        }
        $sel.off('select2:opening.qSupplierPrev select2:open.qCreateFooter select2:open.qInlineSearch select2:closing.qInlineSearch select2:close.qInlineSearch select2:select.qCloseOnPick');
    }

    function qTriggerSupplierCreateFromSelect($sel, typedName) {
        if (!$sel || !$sel.length) {
            return;
        }
        var prev = $sel.data('prevSupplierVal');
        if (typeof prev === 'undefined') {
            prev = '';
        }
        if (typedName == null || String(typedName).trim() === '') {
            typedName = qReadSupplierSearchTerm($sel);
        }
        $sel.val(prev || '').trigger('change.select2');
        if ($sel.hasClass('f-supplier')) {
            openFlightSupplierCreateModal($sel, typedName);
            return;
        }
        if ($sel.hasClass('h-supplier')) {
            openHotelSupplierCreateModal($sel, typedName);
            return;
        }
        if ($sel.hasClass('q-itin-supplier') || $sel.is('#q_itinerary_supplier')) {
            openItinerarySupplierCreateModal($sel, typedName);
        }
    }

    function qMountSupplierCreateFooter($sel, $dropdown) {
        if (!$dropdown || !$dropdown.length) {
            return;
        }
        $dropdown.find('.q-supplier-create-footer').remove();
        if (!$sel.find('option[value="__create__"]').length) {
            return;
        }
        var $footer = $(
            '<button type="button" class="q-supplier-create-footer">' +
            '<i class="fas fa-plus-circle" aria-hidden="true"></i>' +
            '<span>Create new supplier…</span>' +
            '</button>'
        );
        $footer.on('mousedown touchstart', function (e) {
            e.preventDefault();
            e.stopPropagation();
            // Capture typed search BEFORE close restores/clears the search field.
            var typedName = qReadSupplierSearchTerm($sel);
            qRememberSupplierSearchTerm($sel, typedName);
            try {
                $sel.select2('close');
            } catch (err) { /* ignore */ }
            window.setTimeout(function () {
                qTriggerSupplierCreateFromSelect($sel, typedName);
            }, 0);
        });
        $dropdown.append($footer);
    }

    var qPendingSupplierCreateName = '';

    function qPrefillSupplierCreateName(prefillName) {
        var name = String(prefillName == null ? '' : prefillName).trim();
        qPendingSupplierCreateName = name;
        if (!name) {
            return;
        }
        $('#qScName').val(name);
    }

    function qApplyPendingSupplierCreateName() {
        var name = String(qPendingSupplierCreateName || '').trim();
        if (!name) {
            return;
        }
        var $name = $('#qScName');
        if (!$name.length) {
            return;
        }
        $name.val(name);
        try {
            $name.trigger('focus');
            var node = $name[0];
            if (node && typeof node.setSelectionRange === 'function') {
                var len = String($name.val() || '').length;
                node.setSelectionRange(len, len);
            }
        } catch (eFocus) { /* ignore */ }
        qPendingSupplierCreateName = '';
    }

    function qInitSupplierSelect2($sel, opts) {
        opts = opts || {};
        if (!$sel || !$sel.length || !$.fn.select2) {
            return;
        }
        qDestroySupplierSelect2($sel);
        var hasCreate = $sel.find('option[value="__create__"]').length > 0;
        var placeholder = opts.placeholder || 'Select';
        $sel.data('qSupplierPlaceholder', placeholder);
        $sel.select2({
            width: '100%',
            placeholder: placeholder,
            allowClear: false,
            minimumResultsForSearch: 0,
            dropdownParent: $(document.body),
            dropdownCssClass: 'q-supplier-s2-dropdown' + (hasCreate ? ' has-create-action' : ''),
            selectionCssClass: 'q-supplier-s2-selection',
            templateResult: function (data) {
                if (!data || data.loading) {
                    return data && data.text ? data.text : null;
                }
                // Keep create action in a pinned footer instead of the scroll list.
                if (String(data.id) === '__create__') {
                    return null;
                }
                return data.text;
            },
            matcher: function (params, data) {
                if (!data || String(data.id) === '__create__') {
                    return null;
                }
                var term = $.trim(params && params.term != null ? params.term : '');
                if (term === '') {
                    return data;
                }
                // Fast path: plain contains (avoid Select2 diacritics strip on every option).
                var text = String(data.text != null ? data.text : '');
                if (text.toLowerCase().indexOf(term.toLowerCase()) > -1) {
                    return data;
                }
                return null;
            },
            language: {
                noResults: function () {
                    return 'No supplier found';
                },
                searching: function () {
                    return 'Searching…';
                }
            }
        });
        $sel.off('select2:opening.qSupplierPrev').on('select2:opening.qSupplierPrev', function () {
            $(this).data('prevSupplierVal', $(this).val() || '');
        });
        $sel.off('select2:open.qInlineSearch').on('select2:open.qInlineSearch', function () {
            var $open = $(this);
            window.setTimeout(function () {
                qMountSupplierInlineSearch($open);
            }, 0);
        });
        $sel.off('select2:closing.qInlineSearch select2:close.qInlineSearch')
            .on('select2:closing.qInlineSearch select2:close.qInlineSearch', function () {
                qRestoreSupplierSearchField($(this));
            });
        $sel.off('select2:select.qCloseOnPick').on('select2:select.qCloseOnPick', function (e) {
            var $this = $(this);
            var pickedId = '';
            if (e && e.params && e.params.data) {
                pickedId = String(e.params.data.id || '');
            } else {
                pickedId = String($this.val() || '');
            }
            qRestoreSupplierSearchField($this);
            // Always close after a real pick (Create is handled by change handler).
            window.setTimeout(function () {
                qRestoreSupplierSearchField($this);
                try {
                    if ($this.data('select2')) {
                        $this.select2('close');
                    }
                } catch (err) { /* ignore */ }
                // Ensure selection label is visible (inline search can leave placeholder overlay).
                var $selection = $this.data('select2') && $this.data('select2').$selection;
                if ($selection) {
                    $selection.removeClass('q-supplier-searching');
                    $selection.find('.select2-selection__rendered').removeClass('q-supplier-search-host');
                    $selection.find('.select2-search__field, .q-supplier-inline-search-field').remove();
                }
                if (pickedId && pickedId !== '__create__') {
                    $this.trigger('change');
                }
            }, 0);
        });
        $sel.off('select2:open.qCreateFooter').on('select2:open.qCreateFooter', function () {
            var $open = $(this);
            window.setTimeout(function () {
                var $dropdown = $('.select2-container--open .select2-dropdown.q-supplier-s2-dropdown').last();
                qMountSupplierCreateFooter($open, $dropdown);
            }, 0);
        });
    }

    function qInitSupplierSelect2In($root) {
        var $scope = $root && $root.length ? $root : $(document);
        $scope.find('.f-supplier').each(function () {
            qInitSupplierSelect2($(this), { placeholder: 'Select' });
        });
        $scope.find('.h-supplier').each(function () {
            qInitSupplierSelect2($(this), { placeholder: 'Select' });
        });
        $scope.find('.q-itin-supplier').each(function () {
            qInitSupplierSelect2($(this), { placeholder: 'Select supplier' });
        });
        if ($scope.is('#q_itinerary_supplier') || $scope.find('#q_itinerary_supplier').length) {
            qInitSupplierSelect2($('#q_itinerary_supplier'), { placeholder: 'Select supplier' });
        }
    }

    function refreshAllFlightSupplierSelects(preferSelect) {
        preferSelect = preferSelect || null;
        $('#qFlightRows .f-supplier').each(function () {
            var $sel = $(this);
            var curVal = String($sel.val() || '');
            var curName = String($sel.find('option:selected').attr('data-name') || $sel.find('option:selected').text() || '').trim();
            if (preferSelect && preferSelect.$el && preferSelect.$el[0] === $sel[0]) {
                curVal = String(preferSelect.id || '');
                curName = String(preferSelect.name || '');
            }
            if (curVal === '__create__') {
                curVal = '';
                curName = '';
            }
            qDestroySupplierSelect2($sel);
            $sel.html(flightSupplierOptionsHtml(curVal, curName));
            if (preferSelect && preferSelect.$el && preferSelect.$el[0] === $sel[0] && preferSelect.id) {
                $sel.val(String(preferSelect.id));
            }
            qInitSupplierSelect2($sel, { placeholder: 'Select' });
            $sel.data('prevSupplierVal', $sel.val() || '');
        });
    }

    function openFlightSupplierCreateModal($select, prefillName) {
        qFlightSupplierCreateTarget = $select && $select.length ? $select : null;
        window.qSupplierCreateContext = 'flight';
        var destination = String($('[name=destination]').val() || $('#qDestinationInput').val() || '').trim();
        if ($('#qSupplierCreateForm').length && $('#qSupplierCreateForm')[0]) {
            $('#qSupplierCreateForm')[0].reset();
        }
        $('#qScDestination').val(destination);
        $('#qScDestination').closest('.form-group').find('.form-text').text(
            destination
                ? 'Saved to Supplier Master as Flight / Train and linked to this destination when available.'
                : 'Saved to Supplier Master as Flight / Train.'
        );
        if (prefillName == null || String(prefillName).trim() === '') {
            prefillName = qReadSupplierSearchTerm($select);
        }
        qPrefillSupplierCreateName(prefillName);
        if ($('#qSupplierCreateModal').length) {
            $('#qSupplierCreateModal').modal('show');
        } else {
            alert('Supplier create form is not available on this page.');
        }
    }

    function setFlightRowFareSupplierEnabled($row, enabled) {
        if (!$row || !$row.length) {
            return;
        }
        var $fare = $row.find('.f-fare');
        var $sup = $row.find('.f-supplier');
        $fare.prop('disabled', !enabled);
        $sup.prop('disabled', !enabled);
        $row.find('.q-ft-col-fare, .q-ft-col-supplier').toggleClass('is-connecting-locked', !enabled);
        $row.toggleClass('is-connecting-follow-on', !enabled);
        if (!enabled) {
            var fareNum = parseFloat($fare.val());
            if ($fare.val() === '' || isNaN(fareNum) || fareNum === 0) {
                $fare.val('0.00');
            }
        }
        if ($sup.data('select2')) {
            try {
                $sup.trigger('change.select2');
            } catch (e) { /* ignore */ }
        }
    }

    function isConnectingSecondSegment($prev, $row) {
        if (!$prev || !$prev.length || !$row || !$row.length) {
            return false;
        }
        if (isFlightJourneyBoundary($prev, $row)) {
            return false;
        }
        var prevTo = String($prev.find('.f-to').val() || '').trim();
        var curFrom = String($row.find('.f-from').val() || '').trim();
        if (!prevTo || !curFrom) {
            return false;
        }
        return flightPlacesConnect(prevTo, curFrom);
    }

    function syncConnectingSegmentFareSupplier() {
        // Lock Rate/Supplier only on the true connecting 2nd segment (follow-on after first leg).
        // First segment and any other / later / standalone flights stay editable.
        $('#qFlightRows .q-flight-journey-card').each(function () {
            var $rows = $(this).find('.q-flight-row');
            $rows.each(function (idx) {
                var $row = $(this);
                var lock = false;
                if (idx === 1) {
                    lock = isConnectingSecondSegment($rows.eq(0), $row);
                }
                setFlightRowFareSupplierEnabled($row, !lock);
            });
        });
        $('#qFlightRows > .q-flight-row').each(function () {
            setFlightRowFareSupplierEnabled($(this), true);
        });
    }

    function renumberFlightRows() {
        refreshFlightLayovers();
    }

    function parseFlightDateTime(dateVal, timeVal) {
        var dateStr = normalizeLegacyDateInput(dateVal);
        var timeStr = String(timeVal || '').trim();
        if (!dateStr) {
            return null;
        }
        if (!timeStr) {
            timeStr = '00:00';
        }
        if (timeStr.length === 5) {
            timeStr += ':00';
        }
        var dt = new Date(dateStr + 'T' + timeStr);
        if (isNaN(dt.getTime())) {
            return null;
        }
        return dt;
    }

    function extractFlightAirportCode(place) {
        var s = String(place || '').trim();
        if (!s) {
            return '';
        }
        var m = s.match(/\(([A-Za-z0-9]{3})\)\s*$/);
        if (m) {
            return m[1].toUpperCase();
        }
        m = s.match(/\b([A-Za-z]{3})\b\s*$/);
        return m ? m[1].toUpperCase() : '';
    }

    function extractFlightCityName(place) {
        var s = String(place || '').trim();
        if (!s) {
            return '';
        }
        s = s.replace(/\s*\(([A-Za-z0-9]{3})\)\s*$/, '').trim();
        if (!s) {
            return '';
        }
        if (/^[A-Za-z]{3}$/.test(s)) {
            return s.toUpperCase();
        }
        return s;
    }

    function flightPlacesConnect(prevTo, curFrom) {
        var prevCode = extractFlightAirportCode(prevTo);
        var curCode = extractFlightAirportCode(curFrom);
        if (prevCode && curCode) {
            return prevCode === curCode;
        }
        var a = String(prevTo || '').trim().toLowerCase();
        var b = String(curFrom || '').trim().toLowerCase();
        return !!(a && b && a === b);
    }

    /** Ordered unique places along all flight segments (from → to → …). */
    function collectFlightRoutePlaces() {
        var places = [];
        $('#qFlightRows .q-flight-row').each(function () {
            var from = String($(this).find('.f-from').val() || '').trim();
            var to = String($(this).find('.f-to').val() || '').trim();
            if (from) {
                if (!places.length || !flightPlacesConnect(places[places.length - 1], from)) {
                    places.push(from);
                }
            }
            if (to) {
                if (!places.length || !flightPlacesConnect(places[places.length - 1], to)) {
                    places.push(to);
                }
            }
        });
        return places;
    }

    /** Auto inclusion line: return Ex-city, or full routing when endpoints differ. */
    function getAutoAirfareInclusionText() {
        var places = collectFlightRoutePlaces();
        if (places.length < 2) {
            return '';
        }
        var first = places[0];
        var last = places[places.length - 1];
        if (flightPlacesConnect(first, last)) {
            var city = extractFlightCityName(first) || extractFlightCityName(last);
            return city ? ('Return airfare Ex-' + city) : '';
        }
        var names = [];
        places.forEach(function (place) {
            var name = extractFlightCityName(place);
            if (name) {
                names.push(name);
            }
        });
        if (names.length < 2) {
            return '';
        }
        return 'Airfare : ' + names.join(' -> ');
    }

    function isAutoTouristVisaLabel(text) {
        var t = String(text || '').replace(/<\/?[^>]+>/g, '').replace(/\s+/g, ' ').trim();
        if (!t || t.length > 80) {
            return false;
        }
        if (/\b(assist|help|process|fee|applic|support|document|insurance|charges?)\b/i.test(t)) {
            return false;
        }
        // "Thailand Tourist Visa" / "MAURITIUS VISA"
        return /^.+\s+tourist\s+visa\.?$/i.test(t) || /^.+\s+visa\.?$/i.test(t);
    }

    function stripAutoTouristVisaHtml(html) {
        html = String(html || '');
        // Auto-managed visa blocks / list items.
        html = html.replace(/<div[^>]*\bdata-q-auto-tourist-visa\b[^>]*>[\s\S]*?<\/div>/gi, '');
        html = html.replace(/<div[^>]*\bdata-sec=["']visa["'][^>]*>[\s\S]*?<\/div>/gi, '');
        html = html.replace(/<(p|div|li)([^>]*)\sdata-q-auto-tourist-visa(?:=["'][^"']*["'])?([^>]*)>[\s\S]*?<\/\1>/gi, '');
        // Plain/AI duplicates: short "[Destination] (Tourist) Visa" lines only.
        html = html.replace(
            /<(p|li|h[1-6])(?:\s[^>]*)?>\s*(?:<i[^>]*>\s*<\/i>\s*)?(?:<(?:strong|b|em|span)(?:\s[^>]*)?>\s*)*([^<]{1,80}?)(?:\s*<\/(?:strong|b|em|span)>)?\s*<\/\1>/gi,
            function (full, _tag, label) {
                return isAutoTouristVisaLabel(label) ? '' : full;
            }
        );
        // Drop empty Other / Visa sections left after visa removal.
        html = html.replace(
            /<div[^>]*\bdata-sec=["'](?:other|visa)["'][^>]*>\s*<p[^>]*class=["'][^"']*q-ai-incl-sec-title[^"']*["'][^>]*>[\s\S]*?<\/p>\s*<ul[^>]*>\s*<\/ul>\s*<\/div>/gi,
            ''
        );
        return html;
    }

    function stripAutoReturnAirfareHtml(html) {
        html = String(html || '');
        html = html.replace(/<(p|div|li)([^>]*)\sdata-q-auto-return-airfare(?:=["'][^"']*["'])?([^>]*)>[\s\S]*?<\/\1>/gi, '');
        html = html.replace(/<(p|div|li)([^>]*)\sdata-q-auto-accommodation(?:=["'][^"']*["'])?([^>]*)>[\s\S]*?<\/\1>/gi, '');
        html = html.replace(/<(p|div|li|h[1-6]|ul)([^>]*)\sdata-q-auto-sightseeing(?:=["'][^"']*["'])?([^>]*)>[\s\S]*?<\/\1>/gi, '');
        html = html.replace(/<(p|div|li|h[1-6]|ul)([^>]*)\sdata-q-auto-meals(?:=["'][^"']*["'])?([^>]*)>[\s\S]*?<\/\1>/gi, '');
        html = stripAutoTouristVisaHtml(html);
        html = html.replace(/^\s*<(p|li)(?:\s[^>]*)?>\s*(?:<(?:strong|b|em|span)(?:\s[^>]*)?>\s*)*Return\s+airfare\s+Ex-[^<]*(?:<\/(?:strong|b|em|span)>\s*)*<\/\1>/i, '');
        html = html.replace(/^\s*<(p|li)(?:\s[^>]*)?>\s*(?:<(?:strong|b|em|span)(?:\s[^>]*)?>\s*)*Airfare\s*(?::|Ex-)[^<]*(?:<\/(?:strong|b|em|span)>\s*)*<\/\1>/i, '');
        html = html.replace(/^\s*<(p|li)(?:\s[^>]*)?>\s*\d+\s+nights?\s+accommodation\s+in[\s\S]*?<\/\1>/i, '');
        while (/\d+\s+nights?\s+accommodation\s+in/i.test(html)) {
            var before = html;
            html = html.replace(/^\s*<(p|li)(?:\s[^>]*)?>[\s\S]*?\d+\s+nights?\s+accommodation\s+in[\s\S]*?<\/\1>/i, '');
            if (html === before) {
                break;
            }
        }
        html = html.replace(/^(?:\s*<p>(?:\s|&nbsp;|<br\s*\/?>)*<\/p>)+/i, '');
        return html;
    }

    function buildAutoReturnAirfareHtml(text) {
        text = String(text || '').trim();
        if (!text) {
            return '';
        }
        return '<p data-q-auto-return-airfare="1">' + esc(text) + '</p>';
    }

    function getTouristVisaDestinationName() {
        var raw = String($('[name=destination]').val() || $('#qDestinationInput').val() || '').trim();
        if (!raw) {
            return '';
        }
        var map = window.Q_DESTINATION_TOUR_TYPE || {};
        if (map[raw.toLowerCase()] === 'international') {
            return raw;
        }
        var parts = raw.split(/[,;|]+/);
        var i;
        for (i = 0; i < parts.length; i++) {
            var part = String(parts[i] || '').trim();
            if (part && map[part.toLowerCase()] === 'international') {
                return part;
            }
        }
        return String(parts[0] || '').trim() || raw;
    }

    function getAutoTouristVisaInclusionText() {
        if (typeof isInternationalQuotationTour !== 'function' || !isInternationalQuotationTour()) {
            return '';
        }
        var dest = getTouristVisaDestinationName();
        if (!dest) {
            return '';
        }
        // "[Destination] Tourist Visa" — destination from quotation details.
        return String(dest).replace(/\s+/g, ' ').trim() + ' Tourist Visa';
    }

    function buildAutoTouristVisaListItemHtml(text) {
        text = String(text || '').trim();
        if (!text) {
            return '';
        }
        return '<li data-q-auto-tourist-visa="1">' + esc(text) + '</li>';
    }

    function buildAutoTouristVisaHtml(text) {
        text = String(text || '').trim();
        if (!text) {
            return '';
        }
        // Same section layout as Accommodation / Meals — Visa heading at the end.
        return '<div class="q-ai-incl-sec" data-sec="visa">' +
            '<p class="q-ai-incl-sec-title">' +
            '<i class="fas fa-passport" aria-hidden="true"></i> ' +
            '<strong>Visa</strong>' +
            '</p>' +
            '<ul>' + buildAutoTouristVisaListItemHtml(text) + '</ul>' +
            '</div>';
    }

    /** Append visa under a dedicated Visa section at the end (merge if that section already exists). */
    function appendAutoTouristVisaHtml(html, visaText) {
        html = String(html || '');
        visaText = String(visaText || '').trim();
        if (!visaText) {
            return html;
        }
        var li = buildAutoTouristVisaListItemHtml(visaText);
        var injected = false;
        html = html.replace(
            /(<div\b[^>]*\bdata-sec=["']visa["'][^>]*>[\s\S]*?<ul\b[^>]*>)([\s\S]*?)(<\/ul>)/i,
            function (_full, open, mid, close) {
                injected = true;
                return open + mid + li + close;
            }
        );
        if (injected) {
            return html;
        }
        var block = buildAutoTouristVisaHtml(visaText);
        var wrapped = html.match(/^(<div\b[^>]*\bdata-q-ai-inclusions\b[^>]*>)([\s\S]*)(<\/div>\s*)$/i);
        if (wrapped) {
            return wrapped[1] + wrapped[2] + block + wrapped[3];
        }
        return html + block;
    }

    function padTourNightsLabel(nights) {
        nights = parseInt(nights, 10) || 0;
        if (nights < 0) {
            nights = 0;
        }
        return nights < 10 ? ('0' + nights) : String(nights);
    }

    /** Active hotel option rows → inclusion lines. */
    function getAutoAccommodationInclusionHtml() {
        var hotels = [];
        try {
            hotels = typeof collectHotels === 'function' ? (collectHotels() || []) : [];
        } catch (e) {
            hotels = [];
        }
        var html = '';
        hotels.forEach(function (h) {
            var nights = parseInt(h && h.nights, 10);
            if (isNaN(nights) || nights <= 0) {
                return;
            }
            var city = String((h && h.city) || '').trim();
            var hotelName = String((h && h.name) || '').trim();
            if (!city || !hotelName) {
                return;
            }
            html += '<p data-q-auto-accommodation="1">' +
                esc(padTourNightsLabel(nights)) + ' nights accommodation in <strong>' + esc(city) + '</strong> at <strong>' + esc(hotelName) + '</strong>.</p>';
        });
        return html;
    }

    function isGenericItineraryDayTitle(title) {
        title = String(title || '').trim();
        if (!title) {
            return true;
        }
        if (/^day\s*\d+\b/i.test(title)) {
            return true;
        }
        if (/^(arrival|departure|check[\s-]?in|check[\s-]?out|free day|leisure day|travel day|transfer)$/i.test(title)) {
            return true;
        }
        return false;
    }

    function extractActivitiesFromDayDescription(html) {
        var text = String(html || '');
        var items = [];
        var m = text.match(/Activities[:\s]*<\/?(?:strong|b|span)[^>]*>\s*([^<]+)/i)
            || text.match(/Activities[:\s]+([^<\n]+)/i);
        if (m && m[1]) {
            String(m[1]).split(/\s*[;•|\n]+\s*/).forEach(function (part) {
                var t = String(part || '').replace(/<\/?[^>]+>/g, '').trim();
                if (t) {
                    items.push(t);
                }
            });
        }
        return items;
    }

    function formatSightseeingInclusionLine(text) {
        text = String(text || '').trim().replace(/\.+$/, '');
        if (!text) {
            return '';
        }
        var withMeal = text.match(/^(.*?)(\s+(?:with|&)\s+(?:Lunch|Dinner|Breakfast|Meal)(?:\s.*)?)$/i);
        if (withMeal) {
            return '<strong>' + esc(withMeal[1].trim()) + '</strong>' + esc(withMeal[2]) + '.';
        }
        var covering = text.match(/^(.*?covering\s+)(.+)$/i);
        if (covering) {
            return esc(covering[1]) + '<strong>' + esc(covering[2].replace(/\.+$/, '')) + '</strong>.';
        }
        return '<strong>' + esc(text) + '</strong>.';
    }

    function readItineraryDaysForInclusions() {
        var data = [];
        $('#qItineraryDays .q-day-card').each(function () {
            var $c = $(this);
            data.push({
                title: String($c.find('.q-day-title').val() || '').trim(),
                description: readSummernoteHtml($c.find('.q-day-textarea'))
            });
        });
        return data;
    }

    /** Itinerary day titles / Activities fields → inclusion lines. */
    function getAutoSightseeingInclusionHtml() {
        var days = readItineraryDaysForInclusions();
        var items = [];
        var seen = {};
        days.forEach(function (day) {
            var fromDesc = extractActivitiesFromDayDescription(day.description);
            var candidates = fromDesc.length ? fromDesc : (isGenericItineraryDayTitle(day.title) ? [] : [day.title]);
            candidates.forEach(function (raw) {
                var t = String(raw || '').replace(/\s+/g, ' ').trim();
                if (!t || isGenericItineraryDayTitle(t)) {
                    return;
                }
                var key = t.toLowerCase();
                if (seen[key]) {
                    return;
                }
                seen[key] = true;
                items.push(t);
            });
        });
        if (!items.length) {
            return '';
        }
        var html = '<p data-q-auto-sightseeing="1"><strong>Sightseeing &amp; Activities</strong></p>';
        items.forEach(function (item) {
            html += '<p data-q-auto-sightseeing="1">' + formatSightseeingInclusionLine(item) + '</p>';
        });
        return html;
    }

    function cleanTourNameForMealLine(name) {
        return String(name || '')
            .replace(/\s*[–-]\s*Regular Seat\s*$/i, '')
            .replace(/\s+by\s+Speed Boat\b.*$/i, '')
            .replace(/\s+by\s+Big Boat\b.*$/i, '')
            .replace(/\s+by\s+Boat\b.*$/i, '')
            .replace(/\s+with\s+Sea Canoe\b.*$/i, '')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function mealLinesFromActivityTitle(title) {
        title = String(title || '').replace(/\s+/g, ' ').trim();
        if (!title) {
            return [];
        }
        var lines = [];
        var lunch = title.match(/^(.+?)\s+(?:with|&)\s+Lunch\b/i);
        if (lunch) {
            var lunchName = cleanTourNameForMealLine(lunch[1]);
            if (lunchName) {
                lines.push('Lunch during ' + lunchName + '.');
            }
        }
        var dinner = title.match(/^(.+?)\s+(?:with|&)\s+Dinner\b/i);
        if (dinner) {
            var dinnerName = cleanTourNameForMealLine(dinner[1]);
            if (dinnerName) {
                if (/show|magic|carnival|theatre|theater|cruise|cabaret/i.test(dinnerName)) {
                    lines.push('Dinner with ' + dinnerName + '.');
                } else {
                    lines.push('Dinner during ' + dinnerName + '.');
                }
            }
        }
        var breakfast = title.match(/^(.+?)\s+(?:with|&)\s+Breakfast\b/i);
        if (breakfast) {
            var bfName = cleanTourNameForMealLine(breakfast[1]);
            if (bfName) {
                lines.push('Breakfast during ' + bfName + '.');
            }
        }
        return lines;
    }

    function extractMealsFieldFromDescription(html) {
        var text = String(html || '');
        var m = text.match(/Meals?[:\s]*<\/?(?:strong|b|span)[^>]*>\s*([^<]+)/i)
            || text.match(/Meals?[:\s]+([^<\n]+)/i);
        if (!m || !m[1]) {
            return [];
        }
        var raw = String(m[1]).replace(/<\/?[^>]+>/g, '').replace(/\s+/g, ' ').trim();
        if (!raw || /^(none|-|n\/a|nil)$/i.test(raw)) {
            return [];
        }
        // Skip plain hotel breakfast labels already covered by hotel meal plan.
        if (/^(breakfast|bf|cp)(\s*[+&].*)?$/i.test(raw)) {
            return [];
        }
        return [raw.replace(/\.+$/, '') + '.'];
    }

    function getHotelMealInclusionLines() {
        var hotels = [];
        try {
            hotels = typeof collectHotels === 'function' ? (collectHotels() || []) : [];
        } catch (e) {
            hotels = [];
        }
        var hasBreakfast = false;
        var hasLunch = false;
        var hasDinner = false;
        hotels.forEach(function (h) {
            var nights = parseInt(h && h.nights, 10);
            if (isNaN(nights) || nights <= 0) {
                return;
            }
            var code = '';
            try {
                code = String(typeof qpHotelMealCode === 'function' ? qpHotelMealCode(h.meal_plan) : '').toUpperCase();
            } catch (err) {
                code = String(h.meal_plan || '').trim().toUpperCase();
            }
            if (!code || code === 'EP') {
                return;
            }
            if (code === 'CP' || code === 'MAP' || code === 'AP' || code === 'AI') {
                hasBreakfast = true;
            }
            if (code === 'AP' || code === 'AI') {
                hasLunch = true;
            }
            if (code === 'MAP' || code === 'AP' || code === 'AI') {
                hasDinner = true;
            }
        });
        var lines = [];
        if (hasBreakfast) {
            lines.push('Daily breakfast at the hotel.');
        }
        if (hasLunch) {
            lines.push('Daily lunch at the hotel.');
        }
        if (hasDinner) {
            lines.push('Daily dinner at the hotel.');
        }
        return lines;
    }

    function getItineraryMealInclusionLines() {
        var days = readItineraryDaysForInclusions();
        var lines = [];
        var seen = {};
        var add = function (line) {
            line = String(line || '').replace(/\s+/g, ' ').trim();
            if (!line) {
                return;
            }
            if (!/\.$/.test(line)) {
                line += '.';
            }
            var key = line.toLowerCase();
            if (seen[key]) {
                return;
            }
            seen[key] = true;
            lines.push(line);
        };
        days.forEach(function (day) {
            var fromDesc = extractActivitiesFromDayDescription(day.description);
            var candidates = fromDesc.length ? fromDesc : (day.title ? [day.title] : []);
            candidates.forEach(function (title) {
                mealLinesFromActivityTitle(title).forEach(add);
            });
            extractMealsFieldFromDescription(day.description).forEach(add);
        });
        return lines;
    }

    /** Hotel meal plans + itinerary tour meals → inclusion block. */
    function getAutoMealsInclusionHtml() {
        var lines = getHotelMealInclusionLines().concat(getItineraryMealInclusionLines());
        if (!lines.length) {
            return '';
        }
        var html = '<p data-q-auto-meals="1"><strong>Meals</strong></p>';
        lines.forEach(function (line) {
            html += '<p data-q-auto-meals="1">' + esc(line) + '</p>';
        });
        return html;
    }

    function buildAutoInclusionPrefixHtml() {
        var parts = '';
        var air = getAutoAirfareInclusionText();
        if (air) {
            parts += buildAutoReturnAirfareHtml(air);
        }
        // Tourist visa is appended at the end via syncReturnAirfareInclusion — not here.
        parts += getAutoAccommodationInclusionHtml();
        parts += getAutoSightseeingInclusionHtml();
        parts += getAutoMealsInclusionHtml();
        return parts;
    }

    var qReturnAirfareSyncTimer = null;
    var qAutoInclusionSyncing = false;

    function isInclusionEditorFocused() {
        var $ta = $('#qed_inclusion');
        if (!$ta.length) {
            return false;
        }
        var active = document.activeElement;
        if (!active) {
            return false;
        }
        if ($ta[0] === active) {
            return true;
        }
        // Only treat the rich-text editable as focused (not the whole inclusions panel).
        var $editable = $ta.next('.note-editor').find('.note-editable');
        if ($editable.length && $editable[0] === active) {
            return true;
        }
        if ($editable.length && $editable[0].contains(active)) {
            return true;
        }
        return false;
    }

    function writeInclusionEditorHtml($ta, next) {
        qAutoInclusionSyncing = true;
        try {
            if ($.fn.summernote && $ta.data('summernote')) {
                $ta.summernote('code', next || '<p><br></p>');
            } else {
                $ta.val(next);
            }
        } finally {
            window.setTimeout(function () {
                qAutoInclusionSyncing = false;
            }, 0);
        }
    }

    function syncReturnAirfareInclusion(force) {
        var $ta = $('#qed_inclusion');
        if (!$ta.length) {
            return;
        }
        if (!force && isInclusionEditorFocused()) {
            return;
        }
        var current = readSummernoteHtml($ta);
        var norm = function (h) {
            return String(h || '').replace(/\s+/g, ' ').trim();
        };
        var visaText = getAutoTouristVisaInclusionText();
        var wantInsurance = isTravelInsuranceInclusionEnabled();
        // AI docs: keep "[Destination] Tourist Visa" under Visa at the end.
        if (/data-q-ai-inclusions/i.test(String(current || ''))) {
            var cleanedAi = stripAutoTouristVisaHtml(current);
            var nextAi = appendAutoTouristVisaHtml(cleanedAi, visaText);
            nextAi = appendAutoTravelInsuranceHtml(nextAi, wantInsurance);
            if (norm(nextAi) === norm(current)) {
                return;
            }
            writeInclusionEditorHtml($ta, nextAi);
            return;
        }
        var prefix = buildAutoInclusionPrefixHtml();
        var cleaned = stripAutoReturnAirfareHtml(current);
        var next = appendAutoTouristVisaHtml(prefix + cleaned, visaText);
        next = appendAutoTravelInsuranceHtml(next, wantInsurance);
        if (norm(next) === norm(current)) {
            return;
        }
        writeInclusionEditorHtml($ta, next);
    }

    function isTravelInsuranceInclusionEnabled() {
        return $('#qAddTravelInsurance').is(':checked');
    }

    function getTravelInsuranceDestinationLabel() {
        return String($('[name=destination]').val() || $('#qDestinationInput').val() || '').trim();
    }

    /** Destination-specific bullet, e.g. "Switzerland Travel Insurance." */
    function getAutoTravelInsuranceInclusionText() {
        var dest = getTravelInsuranceDestinationLabel();
        if (dest) {
            return dest + ' Travel Insurance.';
        }
        return 'Travel Insurance.';
    }

    function inclusionHasTravelInsurance(html) {
        html = String(html || '');
        if (/data-sec=["']insurance["']/i.test(html) || /data-q-auto-travel-insurance/i.test(html)) {
            return true;
        }
        return /<(p|li)(?:\s[^>]*)?>\s*(?:<(?:strong|b|em|span)(?:\s[^>]*)?>\s*)*(?:[^<]{0,80}?\s+)?Travel\s+Insurance\.?(?:\s*<\/(?:strong|b|em|span)>)?\s*<\/\1>/i.test(html);
    }

    function stripAutoTravelInsuranceHtml(html) {
        html = String(html || '');
        // Full Insurance section (checkbox-managed).
        html = html.replace(/<div[^>]*\bdata-sec=["']insurance["'][^>]*>[\s\S]*?<\/div>/gi, '');
        html = html.replace(/<div[^>]*\bdata-q-auto-travel-insurance\b[^>]*>[\s\S]*?<\/div>/gi, '');
        html = html.replace(
            /<(p|div|li)([^>]*)\sdata-q-auto-travel-insurance(?:=["'][^"']*["'])?([^>]*)>[\s\S]*?<\/\1>/gi,
            ''
        );
        // Legacy plain "Travel Insurance" / "{Destination} Travel Insurance." lines only.
        html = html.replace(
            /<(p|li)(?:\s[^>]*)?>\s*(?:<(?:strong|b|em|span)(?:\s[^>]*)?>\s*)*(?:[^<]{0,80}?\s+)?Travel\s+Insurance\.?(?:\s*<\/(?:strong|b|em|span)>)?\s*<\/\1>/gi,
            ''
        );
        // Orphan Insurance headings left after list removal.
        html = html.replace(
            /<p[^>]*class=["'][^"']*q-ai-incl-sec-title[^"']*["'][^>]*>\s*(?:<i[^>]*>\s*<\/i>\s*)?(?:<(?:strong|b)[^>]*>\s*)?Insurance(?:\s*<\/(?:strong|b)>)?\s*<\/p>/gi,
            ''
        );
        html = html.replace(/(?:\s*<p>(?:\s|&nbsp;|<br\s*\/?>)*<\/p>)+\s*$/i, '');
        return html;
    }

    function buildAutoTravelInsuranceHtml() {
        var text = getAutoTravelInsuranceInclusionText();
        // Same section layout as Airfare / Visa — Insurance heading + bullet at the end.
        return '<div class="q-ai-incl-sec" data-sec="insurance" data-q-auto-travel-insurance="1">' +
            '<p class="q-ai-incl-sec-title">' +
            '<i class="fas fa-shield-alt" aria-hidden="true"></i> ' +
            '<strong>Insurance</strong>' +
            '</p>' +
            '<ul><li data-q-auto-travel-insurance="1">' + esc(text) + '</li></ul>' +
            '</div>';
    }

    /** Append Insurance section at the end (strip first so toggles never duplicate). */
    function appendAutoTravelInsuranceHtml(html, enabled) {
        html = stripAutoTravelInsuranceHtml(html);
        if (!enabled) {
            return html;
        }
        var block = buildAutoTravelInsuranceHtml();
        var wrapped = String(html || '').match(/^(<div\b[^>]*\bdata-q-ai-inclusions\b[^>]*>)([\s\S]*)(<\/div>\s*)$/i);
        if (wrapped) {
            return wrapped[1] + wrapped[2] + block + wrapped[3];
        }
        return String(html || '').replace(/(?:\s*<p>(?:\s|&nbsp;|<br\s*\/?>)*<\/p>)+\s*$/i, '') + block;
    }

    function syncTravelInsuranceInclusion(force) {
        var $ta = $('#qed_inclusion');
        if (!$ta.length) {
            return;
        }
        if (!force && isInclusionEditorFocused()) {
            return;
        }
        var current = readSummernoteHtml($ta);
        var next = appendAutoTravelInsuranceHtml(current, isTravelInsuranceInclusionEnabled());
        var norm = function (h) {
            return String(h || '').replace(/\s+/g, ' ').trim();
        };
        if (norm(next) === norm(current)) {
            return;
        }
        writeInclusionEditorHtml($ta, next);
    }

    function setTravelInsuranceInclusionChecked(checked, opts) {
        opts = opts || {};
        $('#qAddTravelInsurance').prop('checked', !!checked);
        if (opts.sync !== false) {
            syncTravelInsuranceInclusion(true);
        }
    }

    function restoreTravelInsuranceInclusionState(p, cs) {
        p = p || {};
        cs = cs || p.cost_sheet || {};
        var flag = cs.include_travel_insurance;
        if (flag == null && p.include_travel_insurance != null) {
            flag = p.include_travel_insurance;
        }
        var checked;
        if (flag == null || flag === '') {
            checked = inclusionHasTravelInsurance(p.inclusion || readSummernoteHtml($('#qed_inclusion')));
        } else {
            checked = parseInt(flag, 10) === 1 || flag === true || flag === 'true' || flag === 'on';
        }
        setTravelInsuranceInclusionChecked(checked, { sync: true });
    }

    function scheduleSyncReturnAirfareInclusion(force) {
        clearTimeout(qReturnAirfareSyncTimer);
        qReturnAirfareSyncTimer = setTimeout(function () {
            if (qAutoInclusionSyncing) {
                scheduleSyncReturnAirfareInclusion(force);
                return;
            }
            if (!force && isInclusionEditorFocused()) {
                return;
            }
            syncReturnAirfareInclusion(!!force);
        }, 120);
    }

    function formatLayoverDurationLabel(ms) {
        if (!ms || ms <= 0) {
            return '';
        }
        return formatLayoverMinutes(Math.round(ms / 60000));
    }

    function buildFlightLayoverHtml(layoverAt, layoverTime) {
        if (!layoverTime) {
            return '';
        }
        return '' +
            '<div class="q-flight-layover">' +
            '<div class="q-flight-layover-text">' +
            '<i class="fas fa-clock"></i>' +
            '<span>Layover at ' + esc(layoverAt || 'connection') + ': <strong>' + esc(layoverTime) + '</strong></span>' +
            '</div>' +
            '</div>';
    }

    function flightRowDataFromDom($row) {
        if (!$row || !$row.length) {
            return normalizeFlightData({});
        }
        return normalizeFlightData({
            from: $row.find('.f-from').val(),
            to: $row.find('.f-to').val(),
            dep_date: $row.find('.f-dep-date').val(),
            dep_time: $row.find('.f-dep-time').val(),
            arr_date: $row.find('.f-arr-date').val(),
            arr_time: $row.find('.f-arr-time').val(),
            fare: $row.find('.f-fare').val(),
            journey_start: $row.find('.f-journey-start').val() === '1',
            journey_label: $row.find('.f-journey-label').val(),
            journey_uid: String($row.find('.f-journey-uid').val() || $row.closest('.q-flight-journey-card').attr('data-journey-uid') || '').trim()
        });
    }

    function isFlightJourneyBoundary($prev, $row) {
        if (!$prev || !$prev.length || !$row || !$row.length) {
            return true;
        }
        var $prevJourney = $prev.closest('.q-flight-journey-card');
        var $curJourney = $row.closest('.q-flight-journey-card');
        if ($prevJourney.length && $curJourney.length && $prevJourney[0] !== $curJourney[0]) {
            return true;
        }
        var prevUid = String($prev.find('.f-journey-uid').val() || ($prevJourney.attr('data-journey-uid') || '')).trim();
        var curUid = String($row.find('.f-journey-uid').val() || ($curJourney.attr('data-journey-uid') || '')).trim();
        if (prevUid && curUid && prevUid !== curUid) {
            return true;
        }
        // Logical boundary even inside one card (legacy / edited routes / new priced selection).
        var priorRows = [];
        if ($prevJourney.length && $curJourney.length && $prevJourney[0] === $curJourney[0]) {
            $row.prevAll('.q-flight-row').get().reverse().forEach(function (el) {
                priorRows.push(flightRowDataFromDom($(el)));
            });
        }
        if (!priorRows.length) {
            priorRows = [flightRowDataFromDom($prev)];
        }
        return shouldStartNewFlightGroup({ rows: priorRows }, flightRowDataFromDom($row));
    }

    function calcLayoverBetweenRows($prev, $row) {
        var prevTo = String($prev.find('.f-to').val() || '').trim();
        var curFrom = String($row.find('.f-from').val() || '').trim();
        if (!flightPlacesConnect(prevTo, curFrom)) {
            return { at: '', time: '' };
        }
        var prevArr = parseFlightDateTimeMoment($prev.find('.f-arr-date').val(), $prev.find('.f-arr-time').val());
        var curDep = parseFlightDateTimeMoment($row.find('.f-dep-date').val(), $row.find('.f-dep-time').val());
        if (!prevArr || !curDep) {
            return { at: '', time: '' };
        }
        var mins = curDep.diff(prevArr, 'minutes');
        if (mins < 0 || mins > Q_FLIGHT_MAX_LAYOVER_MINUTES) {
            return { at: '', time: '' };
        }
        return {
            at: prevTo,
            time: formatLayoverMinutes(mins)
        };
    }

    /**
     * Ensure connecting segments stay in one card and independent journeys are split
     * into separate cards (Direct / Connecting containers).
     */
    function reconcileFlightJourneyCards() {
        var guard = 0;
        while (guard < 40) {
            guard += 1;
            var didSplit = false;
            $('#qFlightRows > .q-flight-journey-card').each(function () {
                if (didSplit) {
                    return;
                }
                var $card = $(this);
                var $body = $card.children('.q-flight-journey-body').first();
                if (!$body.length) {
                    return;
                }
                var $rows = $body.children('.q-flight-row');
                if ($rows.length < 2) {
                    return;
                }
                var i;
                for (i = 1; i < $rows.length; i++) {
                    var $row = $rows.eq(i);
                    var $prev = $rows.eq(i - 1);
                    if (!isFlightJourneyBoundary($prev, $row)) {
                        continue;
                    }
                    var $toMove = $rows.slice(i);
                    $toMove.eq(0).find('.f-journey-start').val('1');
                    $toMove.eq(0).find('.f-journey-label').val(
                        normalizeFlightJourneyType($toMove.eq(0).find('.f-journey-label').val()) || 'Return'
                    );
                    var splitUid = nextFlightJourneyUid();
                    var $newCard = $('<div class="q-flight-journey-card"></div>');
                    $newCard.attr('data-journey-uid', splitUid);
                    $newCard.append('<span class="q-flight-journey-type-wrap" aria-hidden="true"></span>');
                    var $newBody = $('<div class="q-flight-journey-body"></div>');
                    $newBody.append($toMove);
                    $newCard.append($newBody);
                    $toMove.each(function () {
                        $(this).find('.f-journey-uid').val(splitUid);
                    });
                    $card.after($newCard);
                    didSplit = true;
                    return false;
                }
            });
            if (!didSplit) {
                break;
            }
        }

        $('#qFlightRows > .q-flight-journey-card').each(function () {
            var $card = $(this);
            var uid = String($card.attr('data-journey-uid') || '').trim() || nextFlightJourneyUid();
            $card.attr('data-journey-uid', uid);
            var $rows = $card.find('.q-flight-row');
            $rows.each(function (idx) {
                var $row = $(this);
                $row.find('.f-journey-uid').val(uid);
                $row.find('.f-journey-start').val(idx === 0 ? '1' : '0');
                if (idx > 0) {
                    $row.find('.f-journey-label').val('');
                }
            });
        });
        refreshFlightJourneyTypes();
    }

    function refreshFlightLayovers() {
        reconcileFlightJourneyCards();

        var $rows = $('#qFlightRows .q-flight-row');
        $rows.each(function (index) {
            var $row = $(this);
            var $layover = $row.find('.q-flight-layover');

            if (index === 0) {
                $row.find('.f-layover-time').val('');
                $row.find('.f-layover-at').val('');
                $layover.remove();
                return;
            }

            var $prev = $rows.eq(index - 1);
            var layoverAt = '';
            var layoverTime = '';

            // Layovers only between connecting segments inside the same journey group.
            if (!isFlightJourneyBoundary($prev, $row)) {
                var lay = calcLayoverBetweenRows($prev, $row);
                layoverAt = lay.at;
                layoverTime = lay.time;
            }

            $row.find('.f-layover-time').val(layoverTime);
            $row.find('.f-layover-at').val(layoverAt);

            var html = buildFlightLayoverHtml(layoverAt, layoverTime);
            if (!html) {
                $layover.remove();
                return;
            }
            if ($layover.length) {
                $layover.replaceWith(html);
            } else {
                $row.find('.q-flight-segment-card').before(html);
            }
        });
        syncConnectingSegmentFareSupplier();
        updateFlightJourneyKindLabels();
    }

    function flightRowHtml(data, opts) {
        var d = normalizeFlightData(data);
        opts = opts || {};
        var actionCol = '' +
            '<div class="q-ft-col q-ft-col-action">' +
            '<button type="button" class="btn q-flight-row-more" title="More options" aria-label="More options"><i class="fas fa-ellipsis-v" aria-hidden="true"></i></button>' +
            '<button type="button" class="btn q-flight-remove q-remove" data-remove=".q-flight-row" title="Remove segment" aria-label="Remove segment"><i class="fas fa-trash-alt"></i></button>' +
            '</div>';

        return '' +
            '<div class="q-flight-row">' +
            '<input type="hidden" class="f-layover-time" value="' + esc(d.layover_time) + '">' +
            '<input type="hidden" class="f-layover-at" value="' + esc(d.layover_at) + '">' +
            '<input type="hidden" class="f-journey-start" value="' + (d.journey_start ? '1' : '0') + '">' +
            '<input type="hidden" class="f-journey-label" value="' + esc(d.journey_label) + '">' +
            '<input type="hidden" class="f-journey-uid" value="' + esc(d.journey_uid) + '">' +
            '<div class="q-flight-segment-card">' +
            '<div class="q-flight-segment-row">' +
            '<div class="q-flight-travel">' +
            '<div class="q-ft-col q-ft-col-from">' +
            '<div class="q-flight-place">' +
            '<input type="text" class="form-control form-control-sm f-from" value="' + esc(d.from) + '" placeholder="City (CODE)">' +
            '</div></div>' +
            '<div class="q-ft-col q-ft-col-swap">' +
            '<button type="button" class="btn q-flight-swap" title="Swap From / To"><i class="fas fa-exchange-alt"></i></button>' +
            '</div>' +
            '<div class="q-ft-col q-ft-col-to">' +
            '<div class="q-flight-place">' +
            '<input type="text" class="form-control form-control-sm f-to" value="' + esc(d.to) + '" placeholder="City (CODE)">' +
            '</div></div>' +
            '<div class="q-ft-col q-ft-col-airline">' +
            '<div class="q-flight-place">' +
            '<input type="text" class="form-control form-control-sm f-name" value="' + esc(d.name) + '" placeholder="Airline / Train">' +
            '</div></div>' +
            '<div class="q-ft-col q-ft-col-flightno">' +
            '<div class="q-flight-place">' +
            '<input type="text" class="form-control form-control-sm f-fl-no" value="' + esc(d.fl_tr_no) + '" placeholder="No.">' +
            '</div></div>' +
            '<div class="q-ft-col q-ft-col-depart">' +
            '<div class="q-flight-datetime">' +
            '<input type="text" class="form-control form-control-sm f-dep-date js-q-date-input" value="' + esc(formatDisplayDate(d.dep_date)) + '" placeholder="dd/mm/yyyy" autocomplete="off" title="Departure date">' +
            '<input type="time" class="form-control form-control-sm f-dep-time" value="' + esc(d.dep_time) + '" title="Departure time">' +
            '</div></div>' +
            '<div class="q-ft-col q-ft-col-arrive">' +
            '<div class="q-flight-datetime">' +
            '<input type="text" class="form-control form-control-sm f-arr-date js-q-date-input" value="' + esc(formatDisplayDate(d.arr_date)) + '" placeholder="dd/mm/yyyy" autocomplete="off" title="Arrival date">' +
            '<input type="time" class="form-control form-control-sm f-arr-time" value="' + esc(d.arr_time) + '" title="Arrival time">' +
            '</div></div>' +
            '</div>' +
            '<div class="q-flight-commercial">' +
            '<div class="q-ft-col q-ft-col-fare">' +
            '<div class="q-flight-rate-box">' +
            '<span class="q-flight-rate-prefix" aria-hidden="true">₹</span>' +
            '<input type="number" step="0.01" class="form-control form-control-sm f-fare" value="' + esc(d.fare) + '" placeholder="0.00">' +
            '</div></div>' +
            '<div class="q-ft-col q-ft-col-supplier">' +
            '<select class="form-control form-control-sm f-supplier">' +
            flightSupplierOptionsHtml(d.supplier_id, d.supplier) +
            '</select>' +
            '</div>' +
            actionCol +
            '</div>' +
            '</div>' +
            // Baggage is stored for Tour Quote / customer preview, not edited in this form.
            '<input type="hidden" class="f-hand-bag" value="' + esc(d.hand_baggage) + '">' +
            '<input type="hidden" class="f-checkin-bag" value="' + esc(d.checkin_baggage) + '">' +
            '</div>' +
            '</div>';
    }

    function collectFlights() {
        var out = [];
        $('#qFlightRows .q-flight-row').each(function () {
            var $r = $(this);
            var depDate = normalizeLegacyDateInput($r.find('.f-dep-date').val());
            var depTime = $r.find('.f-dep-time').val();
            var arrDate = normalizeLegacyDateInput($r.find('.f-arr-date').val());
            var arrTime = $r.find('.f-arr-time').val();
            var flNo = $r.find('.f-fl-no').val();
            var fare = $r.find('.f-fare').val();
            var $sup = $r.find('.f-supplier');
            var supplierVal = String($sup.val() || '').trim();
            if (supplierVal === '__create__') {
                supplierVal = '';
            }
            var supplierName = String($sup.find('option:selected').attr('data-name') || $sup.find('option:selected').text() || '').trim();
            if (!supplierVal || supplierName === 'Select' || supplierName.indexOf('Create new') === 0) {
                supplierName = '';
            }
            // Numeric values are master IDs; legacy string values are names.
            var supplierId = /^\d+$/.test(supplierVal) ? supplierVal : '';
            if (!supplierName && supplierVal && !supplierId) {
                supplierName = supplierVal;
            }
            out.push({
                from: $r.find('.f-from').val(),
                to: $r.find('.f-to').val(),
                name: $r.find('.f-name').val(),
                fl_tr_no: flNo,
                dep_date: depDate,
                dep_time: depTime,
                arr_date: arrDate,
                arr_time: arrTime,
                fare: fare,
                supplier_id: supplierId,
                supplier: supplierName || supplierVal,
                hand_baggage: $r.find('.f-hand-bag').val(),
                checkin_baggage: $r.find('.f-checkin-bag').val(),
                layover_time: $r.find('.f-layover-time').val(),
                layover_at: $r.find('.f-layover-at').val(),
                journey_start: $r.find('.f-journey-start').val() === '1',
                journey_label: $r.find('.f-journey-label').val(),
                journey_uid: String($r.find('.f-journey-uid').val() || $r.closest('.q-flight-journey-card').attr('data-journey-uid') || '').trim(),
                date: depDate,
                time: depTime,
                pnr: flNo,
                amount: fare
            });
        });
        return out;
    }

    /* ------------------------------------------------------------------ */
    /* Hotel rows + category options                                       */
    /* ------------------------------------------------------------------ */
    var qHotelSearchUrl = 'crm/ajax/search_quotation_hotels.php';
    var qHotelCategorySeq = 1;
    var qActiveHotelCategoryId = '';
    // Support one option per preferred star category (3/4/5 Star, and up to 1–5).
    var Q_MAX_HOTEL_OPTIONS = 5;

    function nextHotelCategoryId() {
        return 'opt_' + (qHotelCategorySeq++);
    }

    function defaultHotelCategoryLabel(index) {
        var n = index + 1;
        return 'Option ' + (n < 10 ? '0' : '') + n;
    }

    function bumpHotelIdSeqFromCategory(cat) {
        cat = cat || {};
        if (cat.id && /^opt_(\d+)$/.test(String(cat.id))) {
            var idNum = parseInt(RegExp.$1, 10);
            if (idNum >= qHotelCategorySeq) {
                qHotelCategorySeq = idNum + 1;
            }
        }
    }

    function syncHotelIdSeqFromPanels() {
        getHotelCategoryPanels().each(function () {
            bumpHotelIdSeqFromCategory({ id: $(this).attr('data-cat-id') });
        });
    }

    /** Always Option 1..N in DOM order — never tied to internal opt_* ids. */
    function renumberHotelCategoryLabels() {
        var $panels = getHotelCategoryPanels();
        $panels.each(function (idx) {
            $(this).find('.q-hotel-cat-label').val(defaultHotelCategoryLabel(idx));
        });
        return $panels.length;
    }

    function nextHotelCategoryLabel() {
        return defaultHotelCategoryLabel(getHotelCategoryPanels().length);
    }

    var qItinerarySupplierCreateTarget = null;
    var qHotelSupplierCreateTarget = null;

    function upsertHotelSupplierInList(id, name) {
        id = parseInt(id, 10) || 0;
        name = String(name || '').trim();
        if (id < 1 || !name) {
            return;
        }
        if (typeof Q_HOTEL_SUPPLIERS === 'undefined' || !Array.isArray(Q_HOTEL_SUPPLIERS)) {
            window.Q_HOTEL_SUPPLIERS = [];
        }
        var found = false;
        Q_HOTEL_SUPPLIERS.forEach(function (s) {
            if (s && parseInt(s.id, 10) === id) {
                s.name = name;
                found = true;
            }
        });
        if (!found) {
            Q_HOTEL_SUPPLIERS.push({ id: id, name: name });
            Q_HOTEL_SUPPLIERS.sort(function (a, b) {
                return String(a.name || '').localeCompare(String(b.name || ''), undefined, { sensitivity: 'base' });
            });
        }
    }

    function hotelSupplierOptionsHtml(selectedId, selectedName, options) {
        options = options || {};
        var selectedVal = String(selectedId || '').trim();
        var selectedLabel = String(selectedName || '').trim();
        if (selectedVal === '__create__') {
            selectedVal = '';
            selectedLabel = '';
        }
        var list = (typeof Q_HOTEL_SUPPLIERS !== 'undefined' && Array.isArray(Q_HOTEL_SUPPLIERS))
            ? Q_HOTEL_SUPPLIERS
            : [];
        var emptyLabel = options.emptyLabel || 'Select supplier';
        var html = '<option value="">' + emptyLabel + '</option>';
        var found = false;
        list.forEach(function (s) {
            if (!s) {
                return;
            }
            var id = String(s.id || '').trim();
            var name = String(s.name || '').trim();
            if (!id || !name) {
                return;
            }
            var isSelected = selectedVal !== '' && selectedVal === id;
            if (isSelected) {
                found = true;
            }
            html += '<option value="' + esc(id) + '" data-name="' + esc(name) + '"' + (isSelected ? ' selected' : '') + '>' + esc(name) + '</option>';
        });
        if (selectedVal && !found) {
            html += '<option value="' + esc(selectedVal) + '" data-name="' + esc(selectedLabel || ('Supplier #' + selectedVal)) + '" selected>' +
                esc(selectedLabel || ('Supplier #' + selectedVal)) + '</option>';
        }
        if (options.allowCreate) {
            html += '<option value="__create__">+ Create new supplier…</option>';
        }
        return html;
    }

    function refreshItinerarySupplierSelect(preferSelect) {
        preferSelect = preferSelect || null;
        var $sels = $('#qItinerarySupplierRows .q-itin-supplier');
        if (!$sels.length && $('#q_itinerary_supplier').length) {
            $sels = $('#q_itinerary_supplier');
        }
        if (!$sels.length) {
            return;
        }
        $sels.each(function () {
            var $sel = $(this);
            var curVal = String($sel.val() || '');
            var curName = String($sel.find('option:selected').attr('data-name') || $sel.find('option:selected').text() || '').trim();
            if (preferSelect && preferSelect.$el && preferSelect.$el[0] === $sel[0]) {
                curVal = String(preferSelect.id || '');
                curName = String(preferSelect.name || '');
            } else if (preferSelect && preferSelect.id && !preferSelect.$el) {
                // No specific target — keep current values, only refresh options.
            }
            if (curVal === '__create__' || curName.indexOf('Create new') === 0) {
                curVal = '';
                curName = '';
            }
            qDestroySupplierSelect2($sel);
            $sel.html(hotelSupplierOptionsHtml(curVal, curName, { allowCreate: true }));
            if (preferSelect && preferSelect.$el && preferSelect.$el[0] === $sel[0] && preferSelect.id) {
                $sel.val(String(preferSelect.id));
            }
            qInitSupplierSelect2($sel, { placeholder: 'Select' });
            $sel.data('prevSupplierVal', $sel.val() || '');
        });
    }

    function itinerarySupplierRowHtml(data) {
        data = data || {};
        var rate = data.rate !== undefined && data.rate !== '' ? data.rate : '';
        if (rate !== '' && rate != null) {
            var n = parseFloat(rate);
            rate = isNaN(n) ? '' : String(Math.round(n));
        } else {
            rate = '';
        }
        return '' +
            '<div class="q-itin-supplier-row">' +
            '<div class="q-itin-comm-field q-itin-comm-field-rate">' +
            '<div class="q-itin-rate-box">' +
            '<span class="q-itin-rate-prefix" aria-hidden="true">₹</span>' +
            '<input type="number" min="0" step="1" inputmode="numeric" class="form-control q-itin-rate" value="' + esc(rate) + '" placeholder="0">' +
            '</div></div>' +
            '<div class="q-itin-comm-field q-itin-comm-field-supplier">' +
            '<select class="form-control form-control-sm q-itin-supplier">' +
            hotelSupplierOptionsHtml(data.supplier_id, data.supplier || data.supplier_name, { allowCreate: true, emptyLabel: 'Select' }) +
            '</select></div>' +
            '<div class="q-itin-comm-field q-itin-comm-field-action">' +
            '<button type="button" class="btn q-itin-supplier-more" title="More options" aria-label="More options">' +
            '<i class="fas fa-ellipsis-v" aria-hidden="true"></i></button>' +
            '<button type="button" class="btn q-itin-supplier-remove" title="Remove supplier rate" aria-label="Remove supplier rate">' +
            '<i class="fas fa-trash-alt"></i></button>' +
            '</div>' +
            '</div>';
    }

    function ensureItinerarySupplierRows() {
        var $wrap = $('#qItinerarySupplierRows');
        if (!$wrap.length) {
            return $();
        }
        if (!$wrap.find('.q-itin-supplier-row').length) {
            addItinerarySupplierRow({});
        }
        refreshItinerarySupplierRemoveState();
        return $wrap.find('.q-itin-supplier-row');
    }

    function refreshItinerarySupplierRemoveState() {
        var $rows = $('#qItinerarySupplierRows .q-itin-supplier-row');
        var canRemove = $rows.length > 1;
        $rows.each(function () {
            $(this).find('.q-itin-supplier-remove').prop('disabled', !canRemove);
        });
    }

    function addItinerarySupplierRow(data) {
        var $wrap = $('#qItinerarySupplierRows');
        if (!$wrap.length) {
            return $();
        }
        var $row = $(itinerarySupplierRowHtml(data || {}));
        $wrap.append($row);
        qInitSupplierSelect2($row.find('.q-itin-supplier'), { placeholder: 'Select' });
        $row.find('.q-itin-supplier').data('prevSupplierVal', $row.find('.q-itin-supplier').val() || '');
        refreshItinerarySupplierRemoveState();
        return $row;
    }

    function openItinerarySupplierCreateModal($select, prefillName) {
        qItinerarySupplierCreateTarget = $select && $select.length ? $select : $('#qItinerarySupplierRows .q-itin-supplier').last();
        window.qSupplierCreateContext = 'itinerary';
        var destination = String($('[name=destination]').val() || $('#qDestinationInput').val() || '').trim();
        if ($('#qSupplierCreateForm').length && $('#qSupplierCreateForm')[0]) {
            $('#qSupplierCreateForm')[0].reset();
        }
        $('#qScDestination').val(destination);
        $('#qScDestination').closest('.form-group').find('.form-text').text(
            destination
                ? 'Saved to Supplier Master as Land Package / Hotels and linked to this destination when available.'
                : 'Saved to Supplier Master as Land Package / Hotels.'
        );
        if (prefillName == null || String(prefillName).trim() === '') {
            prefillName = qReadSupplierSearchTerm($select);
        }
        qPrefillSupplierCreateName(prefillName);
        if ($('#qSupplierCreateModal').length) {
            $('#qSupplierCreateModal').modal('show');
        } else {
            alert('Supplier create form is not available on this page.');
        }
    }

    function refreshAllHotelSupplierSelects(preferSelect) {
        preferSelect = preferSelect || null;
        $('.q-hotel-rows .h-supplier').each(function () {
            var $sel = $(this);
            var curVal = String($sel.val() || '');
            var curName = String($sel.find('option:selected').attr('data-name') || $sel.find('option:selected').text() || '').trim();
            if (preferSelect && preferSelect.$el && preferSelect.$el[0] === $sel[0]) {
                curVal = String(preferSelect.id || '');
                curName = String(preferSelect.name || '');
            }
            if (curVal === '__create__' || curName.indexOf('Create new') === 0) {
                curVal = '';
                curName = '';
            }
            qDestroySupplierSelect2($sel);
            $sel.html(hotelSupplierOptionsHtml(curVal, curName, { allowCreate: true, emptyLabel: 'Select' }));
            if (preferSelect && preferSelect.$el && preferSelect.$el[0] === $sel[0] && preferSelect.id) {
                $sel.val(String(preferSelect.id));
            }
            qInitSupplierSelect2($sel, { placeholder: 'Select' });
            $sel.data('prevSupplierVal', $sel.val() || '');
        });
    }

    function openHotelSupplierCreateModal($select, prefillName) {
        qHotelSupplierCreateTarget = $select && $select.length ? $select : null;
        window.qSupplierCreateContext = 'hotel';
        var destination = String($('[name=destination]').val() || $('#qDestinationInput').val() || '').trim();
        if ($('#qSupplierCreateForm').length && $('#qSupplierCreateForm')[0]) {
            $('#qSupplierCreateForm')[0].reset();
        }
        $('#qScDestination').val(destination);
        $('#qScDestination').closest('.form-group').find('.form-text').text(
            destination
                ? 'Saved to Supplier Master as Hotels / Land Package and linked to this destination when available.'
                : 'Saved to Supplier Master as Hotels / Land Package.'
        );
        if (prefillName == null || String(prefillName).trim() === '') {
            prefillName = qReadSupplierSearchTerm($select);
        }
        qPrefillSupplierCreateName(prefillName);
        if ($('#qSupplierCreateModal').length) {
            $('#qSupplierCreateModal').modal('show');
        } else {
            alert('Supplier create form is not available on this page.');
        }
    }

    function normalizeHotelData(data) {
        data = data || {};
        return {
            city: data.city || '',
            city_id: data.city_id || '',
            hotel_id: data.hotel_id || '',
            name: data.name || data.hotel_name || '',
            room_type: data.room_type || '',
            rooms: data.rooms !== undefined && data.rooms !== '' ? data.rooms : '',
            meal_plan: data.meal_plan || data.meal || 'CP',
            nights: data.nights !== undefined && data.nights !== '' ? data.nights : '',
            checkin: normalizeLegacyDateInput(data.checkin || data.check_in || ''),
            checkout: normalizeLegacyDateInput(data.checkout || data.check_out || ''),
            star_category: data.star_category || data.stars || '',
            country: data.country || data.country_name || '',
            rate: (function () {
                var raw = data.rate !== undefined && data.rate !== '' ? data.rate : (data.amount || '');
                if (raw === '' || raw == null) return '';
                var n = parseFloat(raw);
                return isNaN(n) ? '' : String(Math.round(n));
            })(),
            supplier_id: data.supplier_id || '',
            supplier: data.supplier || data.supplier_name || ''
        };
    }

    function parseHotelIsoDate(str) {
        var iso = normalizeLegacyDateInput(str);
        if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) {
            return null;
        }
        var d = new Date(iso + 'T00:00:00');
        return isNaN(d.getTime()) ? null : d;
    }

    function formatHotelIsoDate(d) {
        if (!d || isNaN(d.getTime())) {
            return '';
        }
        var dd = String(d.getDate()).padStart(2, '0');
        var mm = String(d.getMonth() + 1).padStart(2, '0');
        return d.getFullYear() + '-' + mm + '-' + dd;
    }

    function addHotelDays(iso, days) {
        var d = parseHotelIsoDate(iso);
        if (!d) {
            return '';
        }
        var n = parseInt(days, 10);
        if (isNaN(n)) {
            n = 0;
        }
        d.setDate(d.getDate() + n);
        return formatHotelIsoDate(d);
    }

    function hotelNightsBetween(checkin, checkout) {
        var a = parseHotelIsoDate(checkin);
        var b = parseHotelIsoDate(checkout);
        if (!a || !b) {
            return null;
        }
        return Math.round((b.getTime() - a.getTime()) / 86400000);
    }

    /** Check-Out = Check-In + Nights */
    function syncHotelCheckoutFromNights($row) {
        if (!$row || !$row.length) {
            return;
        }
        var checkin = $row.find('.h-checkin').val();
        var nights = parseInt($row.find('.h-nights').val(), 10);
        if (!checkin || isNaN(nights) || nights < 0) {
            return;
        }
        if (nights === 0) {
            return;
        }
        var checkout = addHotelDays(checkin, nights);
        if (checkout) {
            setDateInputValue($row.find('.h-checkout'), checkout);
        }
    }

    /** Nights = Check-Out − Check-In */
    function syncHotelNightsFromDates($row) {
        if (!$row || !$row.length) {
            return;
        }
        var nights = hotelNightsBetween($row.find('.h-checkin').val(), $row.find('.h-checkout').val());
        if (nights == null || nights < 0) {
            return;
        }
        $row.find('.h-nights').val(String(nights));
    }

    /** Guard against recursive cross-option hotel field sync. */
    var qHotelSharedFieldSyncing = false;
    var qHotelSharedPersistTimer = null;

    function getHotelRowIndexInOption($row) {
        if (!$row || !$row.length) {
            return -1;
        }
        var $rows = $row.closest('.q-hotel-rows').children('.q-hotel-row');
        return $rows.index($row);
    }

    function readHotelSharedStayFields($row) {
        if (!$row || !$row.length) {
            return null;
        }
        return {
            city: String($row.find('.h-city').val() || ''),
            city_id: String($row.find('.h-city-id').val() || ''),
            country: String($row.find('.h-country').val() || ''),
            nights: String($row.find('.h-nights').val() || ''),
            checkin: normalizeLegacyDateInput($row.find('.h-checkin').val() || ''),
            checkout: normalizeLegacyDateInput($row.find('.h-checkout').val() || '')
        };
    }

    function hotelSharedStayShouldApply(only, key) {
        if (!only || !only.length) {
            return true;
        }
        return only.indexOf(key) >= 0;
    }

    /**
     * Apply shared stay fields to a row without firing change handlers
     * (avoids recursive sync + duplicate autosaves).
     * @param {JQuery} $row
     * @param {Object} fields
     * @param {string[]} [only] optional subset: city, city_id, country, nights, checkin, checkout
     */
    function applyHotelSharedStayFieldsSilent($row, fields, only) {
        if (!$row || !$row.length || !fields) {
            return false;
        }
        var changed = false;
        var city = String(fields.city || '');
        var cityId = String(fields.city_id || '');
        var country = String(fields.country || '');
        var nights = String(fields.nights || '');
        var checkin = normalizeLegacyDateInput(fields.checkin || '');
        var checkout = normalizeLegacyDateInput(fields.checkout || '');

        if (hotelSharedStayShouldApply(only, 'city') && String($row.find('.h-city').val() || '') !== city) {
            // Direct value write — do not trigger input/change (keeps focus on source).
            $row.find('.h-city')[0].value = city;
            changed = true;
        }
        if (hotelSharedStayShouldApply(only, 'city_id') && String($row.find('.h-city-id').val() || '') !== cityId) {
            $row.find('.h-city-id').val(cityId);
            changed = true;
        }
        if (hotelSharedStayShouldApply(only, 'country') && $row.find('.h-country').length
            && String($row.find('.h-country').val() || '') !== country) {
            $row.find('.h-country').val(country);
            changed = true;
        }
        if (hotelSharedStayShouldApply(only, 'nights') && String($row.find('.h-nights').val() || '') !== nights) {
            var $nights = $row.find('.h-nights');
            if ($nights.length) {
                $nights[0].value = nights;
            }
            changed = true;
        }
        if (hotelSharedStayShouldApply(only, 'checkin')) {
            var curIn = normalizeLegacyDateInput($row.find('.h-checkin').val() || '');
            if (curIn !== checkin) {
                setDateInputValue($row.find('.h-checkin'), checkin);
                changed = true;
            }
        }
        if (hotelSharedStayShouldApply(only, 'checkout')) {
            var curOut = normalizeLegacyDateInput($row.find('.h-checkout').val() || '');
            if (curOut !== checkout) {
                setDateInputValue($row.find('.h-checkout'), checkout);
                changed = true;
            }
        }
        return changed;
    }

    /**
     * Debounced draft/itinerary persist — never blocks visible field sync.
     */
    function scheduleHotelSharedStayPersist(opts) {
        opts = opts || {};
        var delay = opts.delay != null ? opts.delay : 450;
        if (qHotelSharedPersistTimer) {
            clearTimeout(qHotelSharedPersistTimer);
        }
        qHotelSharedPersistTimer = setTimeout(function () {
            qHotelSharedPersistTimer = null;
            try {
                if (typeof saveFormDraftToStorage === 'function') {
                    saveFormDraftToStorage();
                }
            } catch (eSave) { /* ignore */ }
            if (opts.itinerary !== false) {
                try {
                    if (typeof scheduleItineraryMetaFromHotels === 'function') {
                        scheduleItineraryMetaFromHotels();
                    }
                } catch (eMeta) { /* ignore */ }
            }
        }, Math.max(0, delay));
    }

    /**
     * Bidirectional sync of City / Nights / Check-in / Check-out across options
     * for the same hotel row index. Lightweight DOM updates only.
     * @param {JQuery} $sourceRow
     * @param {Object} [opts]
     * @param {string[]} [opts.only]
     */
    function syncHotelSharedStayFieldsAcrossOptions($sourceRow, opts) {
        if (qHotelSharedFieldSyncing || !$sourceRow || !$sourceRow.length) {
            return false;
        }
        opts = opts || {};
        var only = Array.isArray(opts.only) ? opts.only : null;
        var rowIndex = getHotelRowIndexInOption($sourceRow);
        if (rowIndex < 0) {
            return false;
        }
        var $sourcePanel = $sourceRow.closest('.q-hotel-category');
        if (!$sourcePanel.length) {
            return false;
        }
        var fields = readHotelSharedStayFields($sourceRow);
        if (!fields) {
            return false;
        }

        var anyChanged = false;
        qHotelSharedFieldSyncing = true;
        try {
            getHotelCategoryPanels().each(function () {
                var $panel = $(this);
                if ($panel[0] === $sourcePanel[0]) {
                    return;
                }
                var $target = $panel.find('.q-hotel-rows > .q-hotel-row').eq(rowIndex);
                if (!$target.length) {
                    return;
                }
                if (applyHotelSharedStayFieldsSilent($target, fields, only)) {
                    anyChanged = true;
                }
            });
        } finally {
            qHotelSharedFieldSyncing = false;
        }
        return anyChanged;
    }

    function getQuotationTravelDate() {
        return normalizeLegacyDateInput($('#q_tentative_date').val() || '');
    }

    function getPreviousHotelCheckout($panel) {
        if (!$panel || !$panel.length) {
            return '';
        }
        var $prev = $panel.find('.q-hotel-row').last();
        if (!$prev.length) {
            return '';
        }
        syncHotelCheckoutFromNights($prev);
        var checkout = normalizeLegacyDateInput($prev.find('.h-checkout').val() || '');
        if (checkout) {
            return checkout;
        }
        return normalizeLegacyDateInput($prev.find('.h-checkin').val() || '');
    }

    /** Defaults for a newly added hotel row in the active option. */
    function buildNewHotelRowDefaults($panel) {
        var isFirst = !$panel || !$panel.find('.q-hotel-row').length;
        var checkin = '';
        if (isFirst) {
            // First hotel Check-In = Travel Date (Tentative Date from Tour Information).
            checkin = getQuotationTravelDate();
        } else {
            checkin = getPreviousHotelCheckout($panel);
            if (!checkin) {
                checkin = getQuotationTravelDate();
            }
        }
        var nights = 1;
        var checkout = checkin ? addHotelDays(checkin, nights) : '';
        return {
            checkin: checkin,
            nights: nights,
            checkout: checkout
        };
    }

    /** Keep each option's first hotel Check-In aligned with Travel Date. */
    function syncFirstHotelCheckinFromTravelDate(force) {
        var travelDate = getQuotationTravelDate();
        if (!travelDate) {
            return;
        }
        getHotelCategoryPanels().each(function () {
            var $first = $(this).find('.q-hotel-row').first();
            if (!$first.length) {
                return;
            }
            var cur = normalizeLegacyDateInput($first.find('.h-checkin').val() || '');
            if (!force && cur) {
                return;
            }
            setDateInputValue($first.find('.h-checkin'), travelDate);
            var nights = parseInt($first.find('.h-nights').val(), 10);
            if (isNaN(nights) || nights < 1) {
                nights = 1;
                $first.find('.h-nights').val(String(nights));
            }
            syncHotelCheckoutFromNights($first);
        });
    }

    function hotelFieldWrap(opts) {
        opts = opts || {};
        var extraClass = opts.extraClass || '';
        var caret = opts.caret !== false;
        var control = opts.control || '';
        var stepper = !!opts.stepper;
        if (stepper) {
            return '' +
                '<div class="q-hotel-field q-hotel-combo ' + extraClass + ' q-hotel-field-no-ico q-hotel-field-stepper">' +
                '<div class="q-hotel-stepper-control">' +
                '<button type="button" class="q-hotel-step-btn" data-hotel-step="-1" title="Decrease" aria-label="Decrease">−</button>' +
                control +
                '<button type="button" class="q-hotel-step-btn" data-hotel-step="1" title="Increase" aria-label="Increase">+</button>' +
                '</div>' +
                '</div>';
        }
        return '' +
            '<div class="q-hotel-field q-hotel-combo ' + extraClass + ' q-hotel-field-no-ico">' +
            '<div class="q-hotel-input-wrap">' +
            control +
            (caret ? '<i class="q-hotel-caret fas fa-chevron-down" aria-hidden="true"></i>' : '') +
            '</div>' +
            (opts.menuClass ? ('<div class="q-hotel-menu ' + opts.menuClass + '" style="display:none;"></div>') : '') +
            '</div>';
    }

    function hotelRowHtml(data) {
        var d = normalizeHotelData(data);
        return '' +
            '<div class="q-hotel-row">' +
            '<input type="hidden" class="h-city-id" value="' + esc(d.city_id) + '">' +
            '<input type="hidden" class="h-hotel-id" value="' + esc(d.hotel_id) + '">' +
            '<input type="hidden" class="h-star-category" value="' + esc(d.star_category) + '">' +
            '<input type="hidden" class="h-country" value="' + esc(d.country) + '">' +
            '<div class="q-hotel-fields">' +
            '<div class="q-hotel-accom">' +
            hotelFieldWrap({
                extraClass: 'q-hotel-field-city',
                menuClass: 'q-hotel-city-menu',
                control: '<input type="text" class="form-control h-city" value="' + esc(d.city) + '" autocomplete="off" placeholder="City">'
            }) +
            hotelFieldWrap({
                extraClass: 'q-hotel-field-hotel',
                menuClass: 'q-hotel-name-menu',
                control: '<input type="text" class="form-control h-name" value="' + esc(d.name) + '" autocomplete="off" placeholder="Hotel">'
            }) +
            hotelFieldWrap({
                extraClass: 'q-hotel-field-room',
                menuClass: 'q-hotel-room-menu',
                control: '<input type="text" class="form-control h-room" value="' + esc(d.room_type) + '" autocomplete="off" placeholder="Room Type">'
            }) +
            hotelFieldWrap({
                extraClass: 'q-hotel-field-rooms',
                caret: false,
                stepper: true,
                control: '<input type="number" min="0" class="form-control h-rooms" value="' + esc(d.rooms !== '' && d.rooms != null ? d.rooms : '0') + '" placeholder="0">'
            }) +
            hotelFieldWrap({
                extraClass: 'q-hotel-field-meal',
                menuClass: 'q-hotel-meal-menu',
                control: '<input type="text" class="form-control h-meal" value="' + esc(d.meal_plan) + '" autocomplete="off" placeholder="EP / CP / MAP / AP">'
            }) +
            hotelFieldWrap({
                extraClass: 'q-hotel-field-nts',
                caret: false,
                stepper: true,
                control: '<input type="number" min="0" class="form-control h-nights" value="' + esc(d.nights !== '' && d.nights != null ? d.nights : '0') + '" placeholder="0">'
            }) +
            hotelFieldWrap({
                extraClass: 'q-hotel-field-date q-hotel-field-checkin',
                caret: false,
                control: '<input type="text" class="form-control h-checkin js-q-date-input" value="' + esc(formatDisplayDate(d.checkin)) + '" placeholder="dd/mm/yyyy" autocomplete="off">'
            }) +
            hotelFieldWrap({
                extraClass: 'q-hotel-field-date q-hotel-field-checkout',
                caret: false,
                control: '<input type="text" class="form-control h-checkout js-q-date-input" value="' + esc(formatDisplayDate(d.checkout)) + '" placeholder="dd/mm/yyyy" autocomplete="off">'
            }) +
            '</div>' +
            '<div class="q-hotel-commercial">' +
            '<div class="q-hotel-field q-hotel-field-rate">' +
            '<div class="q-hotel-rate-box">' +
            '<input type="number" min="0" step="1" inputmode="numeric" class="form-control h-rate" value="' + esc(d.rate) + '" placeholder="0">' +
            '</div></div>' +
            '<div class="q-hotel-field q-hotel-field-supplier">' +
            '<select class="form-control form-control-sm h-supplier">' +
            hotelSupplierOptionsHtml(d.supplier_id, d.supplier, { allowCreate: true, emptyLabel: 'Select' }) +
            '</select></div>' +
            '<div class="q-hotel-field q-hotel-field-action">' +
            '<button type="button" class="btn q-hotel-row-more" title="More options" aria-label="More options"><i class="fas fa-ellipsis-v" aria-hidden="true"></i></button>' +
            '<button type="button" class="btn q-hotel-row-remove q-remove" data-remove=".q-hotel-row" title="Remove hotel" aria-label="Remove hotel"><i class="fas fa-trash-alt"></i></button>' +
            '</div>' +
            '</div>' +
            '</div></div>';
    }

    function normalizeOptionStar(value) {
        var n = parseInt(value, 10);
        if (isNaN(n) || n < 1 || n > 5) {
            return '';
        }
        return n;
    }

    function optionStarCategoryLabel(stars) {
        var n = normalizeOptionStar(stars);
        if (!n) {
            return '';
        }
        return n + '-Star Hotels';
    }

    function getActiveHotelCategoryPanel() {
        var $panel = getHotelCategoryPanels().filter(function () {
            return String($(this).attr('data-cat-id') || '') === String(qActiveHotelCategoryId || '');
        }).first();
        if (!$panel.length) {
            $panel = getHotelCategoryPanels().first();
        }
        return $panel;
    }

    function getHotelOptionStar($panel) {
        if (!$panel || !$panel.length) {
            return '';
        }
        return normalizeOptionStar($panel.find('.q-hotel-option-star-val').val());
    }

    function setHotelOptionStar($panel, stars) {
        if (!$panel || !$panel.length) {
            return;
        }
        var n = normalizeOptionStar(stars);
        $panel.find('.q-hotel-option-star-val').val(n === '' ? '' : String(n));
    }

    function syncHotelOptionStarUi($panel) {
        var $panels = $panel && $panel.length ? $panel : getHotelCategoryPanels();
        $panels.each(function () {
            var $p = $(this);
            var stars = getHotelOptionStar($p);
            var $wrap = $p.find('.q-hotel-option-stars').first();
            if (!$wrap.length) {
                return;
            }
            $wrap.find('.q-hotel-option-star').each(function () {
                var n = parseInt($(this).attr('data-star'), 10) || 0;
                var on = stars !== '' && n <= stars;
                $(this)
                    .toggleClass('is-on', on)
                    .attr('aria-checked', on && n === stars ? 'true' : 'false');
            });
            $wrap.removeClass('is-hovering').find('.q-hotel-option-star').removeClass('is-hover');
        });
    }

    function hotelOptionStarsHtml() {
        var html = '<div class="q-hotel-option-stars" role="radiogroup" aria-label="Hotel star category">';
        var i;
        for (i = 1; i <= 5; i++) {
            html += '<button type="button" class="q-hotel-option-star" data-star="' + i + '" title="' + i + '-Star Hotels" aria-label="' + i + '-Star Hotels" aria-checked="false">' +
                '<i class="fas fa-star" aria-hidden="true"></i></button>';
        }
        html += '</div>';
        return html;
    }

    function hotelOptionTableHeadHtml() {
        return '' +
            '<div class="q-hotel-table-head">' +
            '<div class="q-hotel-head-accom">' +
            '<div class="q-hotel-group-title">' +
            '<i class="fas fa-bed" aria-hidden="true"></i>' +
            '<span>Accommodation Details</span>' +
            '</div>' +
            '<div class="q-hotel-col-labels q-hotel-col-labels-accom">' +
            '<span><i class="fas fa-map-marker-alt" aria-hidden="true"></i>City</span>' +
            '<span><i class="fas fa-hotel" aria-hidden="true"></i>Hotel</span>' +
            '<span><i class="fas fa-bed" aria-hidden="true"></i>Room Type</span>' +
            '<span><i class="fas fa-user-friends" aria-hidden="true"></i>Rooms</span>' +
            '<span><i class="fas fa-utensils" aria-hidden="true"></i>Meal</span>' +
            '<span><i class="fas fa-moon" aria-hidden="true"></i>Nights</span>' +
            '<span><i class="far fa-calendar-alt" aria-hidden="true"></i>Check-in</span>' +
            '<span><i class="far fa-calendar-alt" aria-hidden="true"></i>Check-out</span>' +
            '</div></div>' +
            '<div class="q-hotel-head-commercial q-commercial-block">' +
            '<div class="q-hotel-group-title">' +
            '<span class="q-commercial-head-label">' +
            '<i class="fas fa-coins" aria-hidden="true"></i>' +
            '<span>Commercial Details</span>' +
            '</span>' +
            '<span class="q-commercial-head-total q-hotel-commercial-total" aria-label="Hotel commercial total">₹ 0</span>' +
            '</div>' +
            '<div class="q-hotel-col-labels q-hotel-col-labels-commercial">' +
            '<span><i class="fas fa-rupee-sign" aria-hidden="true"></i>Rate (₹)</span>' +
            '<span><i class="fas fa-building" aria-hidden="true"></i>Supplier</span>' +
            '<span class="q-hotel-col-head-action">Actions</span>' +
            '</div></div></div>';
    }

    function hotelOptionOcrHtml() {
        return '' +
            '<div class="q-hotel-ocr-wrap">' +
            '<div class="q-hotel-ocr-bar">' +
            '<span class="q-hotel-ocr-thumb">' +
            '<img class="q-hotel-ocr-preview-img" alt="Hotel quotation preview">' +
            '<span class="q-hotel-ocr-thumb-empty" aria-hidden="true"><i class="fas fa-image"></i></span>' +
            '<button type="button" class="q-hotel-ocr-clear" title="Remove image" aria-label="Remove hotel quotation image">' +
            '<i class="fas fa-times"></i></button>' +
            '</span>' +
            '<button type="button" class="q-hotel-ocr-drop" title="Paste hotel quotation or upload">' +
            '<span class="q-hotel-ocr-placeholder">Paste hotel quotation or upload</span>' +
            '</button>' +
            '<button type="button" class="btn q-hotel-ocr-upload">' +
            '<i class="fas fa-upload mr-1"></i>Upload image' +
            '</button>' +
            '<input type="file" class="q-hotel-ocr-file" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" hidden>' +
            '</div>' +
            '<span class="q-hotel-ocr-spin" role="status" aria-live="polite" aria-hidden="true" aria-label="Reading hotel quotation">' +
            '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i>' +
            '</span>' +
            '<p class="q-hotel-ocr-status" role="status"></p>' +
            '</div>';
    }

    function hotelCategoryPanelHtml(cat) {
        cat = cat || {};
        var id = cat.id || nextHotelCategoryId();
        var label = cat.label || defaultHotelCategoryLabel(0);
        var optionStar = normalizeOptionStar(cat.option_star);
        return '' +
            '<div class="q-hotel-category" data-cat-id="' + esc(id) + '">' +
            '<input type="hidden" class="q-hotel-cat-label" value="' + esc(label) + '">' +
            '<input type="hidden" class="q-hotel-option-star-val" value="' + esc(optionStar === '' ? '' : String(optionStar)) + '">' +
            '<div class="q-hotel-category-toolbar q-hotel-cat-toolbar">' +
            '<span class="q-hotel-option-label">' + esc(label) + '</span>' +
            '<button type="button" class="btn q-hotel-remove-option-btn" title="Remove this option" style="display:none;">' +
            '<i class="fas fa-trash-alt"></i></button>' +
            hotelOptionStarsHtml() +
            hotelOptionOcrHtml() +
            '<button type="button" class="btn q-hotel-add-btn">' +
            '<i class="fas fa-plus mr-1"></i>Add Hotel</button>' +
            '</div>' +
            hotelOptionTableHeadHtml() +
            '<div class="q-hotel-rows"></div>' +
            '</div>';
    }

    function getHotelCategoryPanels() {
        return $('#qHotelCategories .q-hotel-category');
    }

    function refreshHotelCategoryTabs() {
        renumberHotelCategoryLabels();
        var $panels = getHotelCategoryPanels();
        var canAddOption = $panels.length < Q_MAX_HOTEL_OPTIONS;
        $('#qAddHotelCategory')
            .prop('disabled', !canAddOption)
            .toggle(canAddOption)
            .attr('title', canAddOption ? 'Add pricing option' : 'Maximum ' + Q_MAX_HOTEL_OPTIONS + ' options allowed');
        if (!$panels.length) {
            syncHotelOptionStarUi();
            updateCommercialHeaderTotals();
            return;
        }
        var activeExists = false;
        $panels.each(function () {
            if (String($(this).attr('data-cat-id') || '') === String(qActiveHotelCategoryId || '')) {
                activeExists = true;
                return false;
            }
        });
        if (!qActiveHotelCategoryId || !activeExists) {
            qActiveHotelCategoryId = String($panels.first().attr('data-cat-id') || '');
        }
        var canRemove = $panels.length > 1;
        $panels.each(function (idx) {
            var $panel = $(this);
            var id = String($panel.attr('data-cat-id') || '');
            var label = defaultHotelCategoryLabel(idx);
            $panel.find('.q-hotel-cat-label').val(label);
            $panel.find('.q-hotel-option-label').text(label);
            $panel.toggleClass('is-active', id === String(qActiveHotelCategoryId || ''));
            $panel.find('.q-hotel-remove-option-btn').prop('disabled', !canRemove).toggle(canRemove);
        });
        syncHotelOptionStarUi();
        updateCommercialHeaderTotals();
    }

    function getPrimaryHotelCategoryPanel() {
        return getHotelCategoryPanels().first();
    }

    function hotelOptionPanelHasRows($panel) {
        return !!($panel && $panel.length && $panel.find('.q-hotel-row').length);
    }

    /**
     * Shared stay fields copied into a new option (City / Nights / Check-in / Check-out).
     * Hotel name, stars, room type, rooms, meal, rate, and supplier stay independent.
     */
    function cloneSharedHotelFieldsFromPrimary(sourceHotels) {
        return (Array.isArray(sourceHotels) ? sourceHotels : []).map(function (h) {
            h = h || {};
            var checkin = h.checkin || h.check_in || '';
            var checkout = h.checkout || h.check_out || '';
            return {
                city: h.city || '',
                city_id: h.city_id || '',
                country: h.country || '',
                nights: (h.nights != null && h.nights !== '') ? h.nights : '0',
                checkin: checkin,
                checkout: checkout,
                check_in: checkin,
                check_out: checkout,
                rooms: '1',
                meal_plan: '',
                name: '',
                hotel_id: '',
                room_type: '',
                star_category: '',
                rate: '',
                amount: '',
                supplier_id: '',
                supplier: '',
                is_manual: 1
            };
        });
    }

    /**
     * First-time populate an empty option from Option 01.
     * Never overwrites an option that already has hotel rows.
     */
    function seedHotelOptionFromPrimaryIfEmpty($panel) {
        if (!$panel || !$panel.length) {
            return false;
        }
        var $primary = getPrimaryHotelCategoryPanel();
        if (!$primary.length) {
            return false;
        }
        if (String($panel.attr('data-cat-id') || '') === String($primary.attr('data-cat-id') || '')) {
            return false;
        }
        if (hotelOptionPanelHasRows($panel)) {
            return false;
        }
        var primaryHotels = collectHotelsFromPanel($primary);
        if (!primaryHotels.length) {
            return false;
        }
        var seeded = cloneSharedHotelFieldsFromPrimary(primaryHotels);
        var $rows = $panel.find('.q-hotel-rows');
        seeded.forEach(function (h) {
            var $row = $(hotelRowHtml(h));
            $rows.append($row);
            if (typeof initHotelRow === 'function') {
                initHotelRow($row);
            }
            qInitSupplierSelect2($row.find('.h-supplier'), { placeholder: 'Select' });
        });
        return true;
    }

    function setActiveHotelCategory(catId) {
        qActiveHotelCategoryId = String(catId || '');
        var $panel = getHotelCategoryPanels().filter(function () {
            return String($(this).attr('data-cat-id') || '') === qActiveHotelCategoryId;
        }).first();
        seedHotelOptionFromPrimaryIfEmpty($panel);
        refreshHotelCategoryTabs();
        renderPricingSheets();
        scheduleItineraryMetaFromHotels();
        scheduleSyncReturnAirfareInclusion();
        updateCommercialHeaderTotals();
    }

    function collectHotelsFromPanel($panel) {
        var out = [];
        $panel.find('.q-hotel-rows .q-hotel-row').each(function () {
            var $r = $(this);
            var hotelId = parseInt($r.find('.h-hotel-id').val(), 10) || 0;
            var checkin = normalizeLegacyDateInput($r.find('.h-checkin').val());
            var checkout = normalizeLegacyDateInput($r.find('.h-checkout').val());
            var rate = $r.find('.h-rate').val();
            var supplierId = parseInt($r.find('.h-supplier').val(), 10) || 0;
            var $hSup = $r.find('.h-supplier');
            var supplierName = $.trim($hSup.find('option:selected').attr('data-name') || $hSup.find('option:selected').text() || '');
            if (!supplierId || supplierName.indexOf('Create new') === 0 || supplierName === 'Select supplier' || supplierName === 'Select') {
                supplierName = '';
                supplierId = 0;
            }
            out.push({
                city: $r.find('.h-city').val(),
                city_id: $r.find('.h-city-id').val(),
                hotel_id: hotelId > 0 ? hotelId : '',
                name: $r.find('.h-name').val(),
                room_type: $r.find('.h-room').val(),
                rooms: $r.find('.h-rooms').val(),
                meal_plan: $r.find('.h-meal').val(),
                nights: $r.find('.h-nights').val(),
                checkin: checkin,
                checkout: checkout,
                check_in: checkin,
                check_out: checkout,
                star_category: $r.find('.h-star-category').val() || '',
                country: $r.find('.h-country').val() || '',
                rate: rate,
                amount: rate,
                supplier_id: supplierId > 0 ? supplierId : '',
                supplier: supplierName,
                is_manual: hotelId > 0 ? 0 : 1
            });
        });
        return out;
    }

    function collectHotelCategories() {
        renumberHotelCategoryLabels();
        var categories = [];
        getHotelCategoryPanels().each(function (idx) {
            var $panel = $(this);
            var id = String($panel.attr('data-cat-id') || nextHotelCategoryId());
            var label = defaultHotelCategoryLabel(idx);
            $panel.find('.q-hotel-cat-label').val(label);
            categories.push({
                id: id,
                label: label,
                option_star: getHotelOptionStar($panel),
                hotels: collectHotelsFromPanel($panel)
            });
        });
        if (!categories.length) {
            categories.push({
                id: nextHotelCategoryId(),
                label: defaultHotelCategoryLabel(0),
                option_star: '',
                hotels: []
            });
        }
        var activeId = qActiveHotelCategoryId;
        if (!activeId || !categories.some(function (c) { return c.id === activeId; })) {
            activeId = categories[0].id;
        }
        return {
            categories: categories,
            active_category_id: activeId
        };
    }

    function collectHotels() {
        var data = collectHotelCategories();
        var active = data.categories.find(function (c) { return c.id === data.active_category_id; });
        return active ? (active.hotels || []) : [];
    }

    function normalizeHotelsPrefill(raw) {
        if (Array.isArray(raw)) {
            return {
                categories: [{
                    id: 'opt_1',
                    label: defaultHotelCategoryLabel(0),
                    option_star: '',
                    hotels: raw
                }],
                active_category_id: 'opt_1'
            };
        }
        if (raw && typeof raw === 'object' && Array.isArray(raw.categories)) {
            var cats = raw.categories.slice(0, Q_MAX_HOTEL_OPTIONS).map(function (cat, idx) {
                return {
                    id: cat.id || ('opt_' + (idx + 1)),
                    label: defaultHotelCategoryLabel(idx),
                    option_star: normalizeOptionStar(cat.option_star),
                    hotels: Array.isArray(cat.hotels) ? cat.hotels : []
                };
            });
            if (!cats.length) {
                cats.push({ id: 'opt_1', label: defaultHotelCategoryLabel(0), option_star: '', hotels: [] });
            }
            var activeId = raw.active_category_id || cats[0].id;
            if (!cats.some(function (c) { return c.id === activeId; })) {
                activeId = cats[0].id;
            }
            return { categories: cats, active_category_id: activeId };
        }
        return {
            categories: [{ id: 'opt_1', label: defaultHotelCategoryLabel(0), option_star: '', hotels: [] }],
            active_category_id: 'opt_1'
        };
    }

    /** Parse "4 Star" / "4★" / 4 → numeric option_star. */
    function parsePreferredHotelStarValue(value) {
        var m = String(value || '').match(/(\d+)/);
        if (!m) {
            return '';
        }
        return normalizeOptionStar(m[1]);
    }

    /**
     * Build Hotel Details options from lead preferred hotel categories.
     * Each selected star becomes one Option with shared stay defaults; hotel/rate stay blank.
     */
    function buildHotelsPrefillFromLeadPreferredCategories(p) {
        p = p || {};
        var rawCats = Array.isArray(p.preferred_hotel_categories) ? p.preferred_hotel_categories : [];
        var stars = [];
        rawCats.forEach(function (label) {
            var n = parsePreferredHotelStarValue(label);
            if (n && stars.indexOf(n) < 0) {
                stars.push(n);
            }
        });
        stars.sort(function (a, b) { return a - b; });
        if (!stars.length) {
            return null;
        }
        stars = stars.slice(0, Q_MAX_HOTEL_OPTIONS);

        var rooms = parseInt(p.no_of_rooms, 10) || 0;
        if (rooms < 1) {
            rooms = 1;
        }
        var nights = parseInt(p.no_of_nights, 10) || 0;
        if (nights < 1) {
            nights = 1;
        }
        var checkin = normalizeLegacyDateInput(p.tentative_date || '');
        var checkout = checkin ? addHotelDays(checkin, nights) : '';
        var stayHotel = {
            rooms: rooms,
            nights: nights,
            checkin: checkin,
            checkout: checkout,
            check_in: checkin,
            check_out: checkout,
            meal_plan: 'CP'
        };

        var categories = stars.map(function (star, idx) {
            return {
                id: 'opt_' + (idx + 1),
                label: defaultHotelCategoryLabel(idx),
                option_star: star,
                hotels: [$.extend({}, stayHotel)]
            };
        });
        return {
            categories: categories,
            active_category_id: categories[0].id
        };
    }

    /** True when hotels are still empty enough to seed from lead preferred categories. */
    function hotelsNeedLeadCategorySeed(raw) {
        var data = normalizeHotelsPrefill(raw || []);
        var cats = data.categories || [];
        if (cats.length > 1) {
            return false;
        }
        if (cats.length === 1 && normalizeOptionStar(cats[0].option_star)) {
            return false;
        }
        var hotels = (cats[0] && cats[0].hotels) || [];
        if (!hotels.length) {
            return true;
        }
        return !hotels.some(function (h) {
            if (!h || typeof h !== 'object') {
                return false;
            }
            if (String(h.name || h.hotel_name || '').trim()) {
                return true;
            }
            if ((parseInt(h.hotel_id, 10) || 0) > 0) {
                return true;
            }
            if ((parseFloat(h.rate || h.amount) || 0) > 0) {
                return true;
            }
            return false;
        });
    }

    function renderHotelCategories(rawHotels) {
        var data = normalizeHotelsPrefill(rawHotels);
        var $wrap = $('#qHotelCategories').empty();
        qHotelCategorySeq = 1;
        data.categories.forEach(function (cat) {
            bumpHotelIdSeqFromCategory(cat);
        });
        data.categories.forEach(function (cat, idx) {
            var $panel = $(hotelCategoryPanelHtml({
                id: cat.id || nextHotelCategoryId(),
                label: defaultHotelCategoryLabel(idx),
                option_star: cat.option_star
            }));
            bumpHotelIdSeqFromCategory({
                id: $panel.attr('data-cat-id')
            });
            (cat.hotels || []).forEach(function (h) {
                var $row = $(hotelRowHtml(h));
                $panel.find('.q-hotel-rows').append($row);
                if (typeof initHotelRow === 'function') {
                    initHotelRow($row);
                }
                qInitSupplierSelect2($row.find('.h-supplier'), { placeholder: 'Select' });
            });
            $wrap.append($panel);
        });
        qActiveHotelCategoryId = data.active_category_id || String($wrap.find('.q-hotel-category').first().attr('data-cat-id') || '');
        refreshHotelCategoryTabs();
        renderPricingSheets();
        scheduleSyncReturnAirfareInclusion();
    }

    function ensureHotelCategoriesReady() {
        if (!getHotelCategoryPanels().length) {
            renderHotelCategories([]);
        }
    }

    /** Option 01 starts with one blank hotel row when Hotel Details is opened. */
    function ensureDefaultHotelRow() {
        ensureHotelCategoriesReady();
        var $panel = getHotelCategoryPanels().filter('.is-active').first();
        if (!$panel.length) {
            $panel = getHotelCategoryPanels().first();
        }
        if (!$panel.length) {
            $panel = addHotelCategory();
        }
        if (!$panel || !$panel.length || $panel.find('.q-hotel-row').length) {
            return;
        }
        var $row = $(hotelRowHtml(buildNewHotelRowDefaults($panel)));
        $panel.find('.q-hotel-rows').append($row);
        initHotelRow($row);
        qInitSupplierSelect2($row.find('.h-supplier'), { placeholder: 'Select' });
        syncHotelCheckoutFromNights($row);
        renderPricingSheets();
    }

    function addHotelCategory(label) {
        ensureHotelCategoriesReady();
        renumberHotelCategoryLabels();
        if (getHotelCategoryPanels().length >= Q_MAX_HOTEL_OPTIONS) {
            refreshHotelCategoryTabs();
            return null;
        }
        syncHotelIdSeqFromPanels();
        var id = nextHotelCategoryId();
        var nextLabel = label || nextHotelCategoryLabel();
        var $panel = $(hotelCategoryPanelHtml({
            id: id,
            label: nextLabel
        }));
        $('#qHotelCategories').append($panel);
        qActiveHotelCategoryId = id;
        // New options inherit shared stay fields from Option 01 on first creation.
        seedHotelOptionFromPrimaryIfEmpty($panel);
        refreshHotelCategoryTabs();
        renderPricingSheets();
        scheduleItineraryMetaFromHotels();
        return $panel;
    }

    function getHotelRowCache($row) {
        try {
            return JSON.parse($row.attr('data-hotel-cache') || '{}') || {};
        } catch (e) {
            return {};
        }
    }

    function setHotelRowCache($row, cache) {
        $row.attr('data-hotel-cache', JSON.stringify(cache || {}));
    }

    function getQuotationDestinationFilter() {
        var name = ($('[name=destination]').val() || '').trim();
        var map = (typeof window.Q_DESTINATION_NAME_TO_ID === 'object' && window.Q_DESTINATION_NAME_TO_ID)
            ? window.Q_DESTINATION_NAME_TO_ID
            : {};
        var id = 0;
        if (name) {
            if (map[name] != null) {
                id = parseInt(map[name], 10) || 0;
            }
            if (!id && map[name.toLowerCase()] != null) {
                id = parseInt(map[name.toLowerCase()], 10) || 0;
            }
            if (!id) {
                var lower = name.toLowerCase();
                Object.keys(map).some(function (key) {
                    if (String(key).toLowerCase() === lower) {
                        id = parseInt(map[key], 10) || 0;
                        return true;
                    }
                    return false;
                });
            }
        }
        return { name: name, id: id };
    }

    function withDestinationParams(params) {
        params = params || {};
        var dest = getQuotationDestinationFilter();
        if (dest.id > 0) {
            params.destination_id = dest.id;
        }
        if (dest.name) {
            params.destination = dest.name;
        }
        return params;
    }

    function hideHotelMenus($row) {
        if ($row && $row.length) {
            $row.find('.q-hotel-menu').hide().empty();
        } else {
            $('.q-hotel-menu').hide().empty();
        }
    }

    function fetchQuotationHotelCities(q, callback) {
        $.getJSON(qHotelSearchUrl, withDestinationParams({ mode: 'cities', q: q || '' })).done(function (res) {
            callback((res && res.success && res.cities) ? res.cities : []);
        }).fail(function () { callback([]); });
    }

    function fetchCityMasterCities(q, callback) {
        var dest = getQuotationDestinationFilter();
        var params = { q: q || '', limit: 25 };
        if (dest.id > 0) {
            params.destination_id = dest.id;
        }
        $.getJSON('crm/ajax/search_cities.php', params).done(function (res) {
            var list = [];
            if (res && res.success) {
                list = res.cities || res.data || [];
            }
            callback(list);
        }).fail(function () { callback([]); });
    }

    function resolveDestinationCountryId() {
        var dest = getQuotationDestinationFilter();
        var map = (typeof window.Q_DESTINATION_COUNTRY_ID_BY_NAME === 'object' && window.Q_DESTINATION_COUNTRY_ID_BY_NAME)
            ? window.Q_DESTINATION_COUNTRY_ID_BY_NAME
            : {};
        if (!dest.name) {
            return 0;
        }
        var key = String(dest.name).toLowerCase();
        if (map[key] != null) {
            return parseInt(map[key], 10) || 0;
        }
        var found = 0;
        Object.keys(map).some(function (k) {
            if (String(k).toLowerCase() === key) {
                found = parseInt(map[k], 10) || 0;
                return true;
            }
            return false;
        });
        return found;
    }

    var qCityCreateTargetRow = null;

    function resetQCityCreateForm() {
        var $form = $('#qCityCreateForm');
        if (!$form.length) {
            return;
        }
        $form.find('#qCityCreateError').addClass('d-none').text('');
        $form.find('#qCityCreateName').val('');
        $form.find('#qCityCreateCountry').val('');
        $form.find('#qCityCreateState').empty().append('<option value="">Select State (optional)</option>');
        $form.find('#qCityCreateSubmit').prop('disabled', false);
    }

    function loadQCityCreateStates(countryId, selectedStateId) {
        var $state = $('#qCityCreateState');
        $state.empty().append('<option value="">Select State (optional)</option>');
        if (!countryId) {
            return $.Deferred().resolve().promise();
        }
        return $.getJSON('../ajax/get_states_by_country.php', { country_id: countryId }).done(function (res) {
            var rows = (res && res.data) ? res.data : [];
            rows.forEach(function (item) {
                var $opt = $('<option></option>').val(item.id).text(item.state_name);
                if (selectedStateId && String(item.id) === String(selectedStateId)) {
                    $opt.prop('selected', true);
                }
                $state.append($opt);
            });
        });
    }

    function openQCityCreateModal(prefillName, $row) {
        var $modal = $('#qCityCreateModal');
        if (!$modal.length) {
            return;
        }
        qCityCreateTargetRow = $row && $row.length ? $row : null;
        resetQCityCreateForm();
        $('#qCityCreateName').val(String(prefillName || '').trim());
        var countryId = resolveDestinationCountryId();
        if (countryId > 0) {
            $('#qCityCreateCountry').val(String(countryId));
            loadQCityCreateStates(countryId);
        }
        if (!$modal.parent().is('body')) {
            $modal.appendTo('body');
        }
        $modal.modal('show');
    }

    function applyCreatedCityToRow($row, cityId, cityName) {
        if (!$row || !$row.length) {
            return;
        }
        $row.find('.h-city-id').val(cityId || '');
        $row.find('.h-city').val(cityName || '');
        $row.find('.h-hotel-id').val('');
        hideHotelMenus($row);
        if ($.trim($row.find('.h-name').val())) {
            showHotelNameSuggestions($row);
        }
        if (typeof syncHotelSharedStayFieldsAcrossOptions === 'function') {
            syncHotelSharedStayFieldsAcrossOptions($row, {
                only: ['city', 'city_id', 'country']
            });
        }
        if (typeof scheduleHotelSharedStayPersist === 'function') {
            scheduleHotelSharedStayPersist({ delay: 0 });
        } else if (typeof saveFormDraftToStorage === 'function') {
            saveFormDraftToStorage();
        }
    }

    function saveQCityCreateForm() {
        var $form = $('#qCityCreateForm');
        var $error = $('#qCityCreateError');
        var $submit = $('#qCityCreateSubmit');
        var countryId = parseInt($('#qCityCreateCountry').val(), 10) || 0;
        var cityName = $.trim($('#qCityCreateName').val());
        $error.addClass('d-none').text('');

        if (countryId <= 0) {
            $error.removeClass('d-none').text('Please select a country.');
            return;
        }
        if (!cityName) {
            $error.removeClass('d-none').text('City name is required.');
            return;
        }

        var fd = new FormData();
        fd.append('country_id', String(countryId));
        fd.append('city_name', cityName);
        fd.append('is_active', '1');
        var stateId = $('#qCityCreateState').val();
        if (stateId) {
            fd.append('state_id', String(stateId));
        }

        $submit.prop('disabled', true);
        $.ajax({
            url: 'crm/ajax/save_city.php',
            method: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            dataType: 'json'
        }).done(function (res) {
            if (!res || !res.success || !res.id) {
                $error.removeClass('d-none').text((res && res.message) ? res.message : 'Could not create city.');
                return;
            }
            applyCreatedCityToRow(qCityCreateTargetRow, res.id, cityName);
            $('#qCityCreateModal').modal('hide');
        }).fail(function (xhr) {
            var message = 'Could not create city.';
            if (xhr.responseJSON && xhr.responseJSON.message) {
                message = xhr.responseJSON.message;
            }
            $error.removeClass('d-none').text(message);
        }).always(function () {
            $submit.prop('disabled', false);
        });
    }

    function appendCityCreateAction($menu, typed) {
        $menu.find('.q-hotel-menu-create-footer').remove();
        $menu.append(
            $('<button type="button" class="q-hotel-menu-create-footer q-hotel-city-create"></button>')
                .attr('data-name', typed || '')
                .html('<i class="fas fa-plus-circle" aria-hidden="true"></i><span>Create' +
                    (typed ? ' "' + esc(typed) + '"' : '') + '</span>')
        );
    }

    function showHotelCitySuggestions($row) {
        var $input = $row.find('.h-city');
        var $menu = $row.find('.q-hotel-city-menu');
        var typed = $.trim($input.val());
        var dest = getQuotationDestinationFilter();

        if (!dest.name) {
            var $emptyList = $('<div class="q-hotel-menu-list"></div>').append(
                '<div class="q-hotel-menu-empty">Set Destination in Tour Information (Step 1) to see cities from City Master</div>'
            );
            $menu.empty().append($emptyList);
            appendCityCreateAction($menu, typed);
            $menu.show();
            return;
        }

        fetchQuotationHotelCities(typed, function (cities) {
            var $list = $('<div class="q-hotel-menu-list"></div>');
            if (!cities.length) {
                if (typed) {
                    $list.append(
                        '<div class="q-hotel-menu-empty">No cities found for "' + esc(typed) + '"</div>'
                    );
                } else {
                    $list.append(
                        '<div class="q-hotel-menu-empty">No cities for ' + esc(dest.name) + '</div>'
                    );
                }
            } else {
                cities.forEach(function (c) {
                    var label = c.name;
                    var sub = [c.state_name, c.country_name].filter(Boolean).join(', ');
                    var $btn = $('<button type="button" class="q-hotel-menu-item q-hotel-city-pick"></button>')
                        .attr('data-id', c.id)
                        .attr('data-name', c.name)
                        .attr('data-country', c.country_name || '');
                    $btn.append($('<span></span>').text(label));
                    if (sub) {
                        $btn.append($('<span class="q-hotel-menu-sub"></span>').text(sub));
                    }
                    $list.append($btn);
                });
            }
            $menu.empty().append($list);
            appendCityCreateAction($menu, typed);
            $menu.show();
        });
    }

    function fetchQuotationHotelsSearch(q, cityId, callback) {
        var params = withDestinationParams({ mode: 'search', q: q || '' });
        if (cityId > 0) {
            params.city_id = cityId;
        }
        $.getJSON(qHotelSearchUrl, params).done(function (res) {
            callback((res && res.success && res.hotels) ? res.hotels : []);
        }).fail(function () { callback([]); });
    }

    function firstHotelRoomType(hotel) {
        var rooms = (hotel && hotel.room_types) ? hotel.room_types : [];
        for (var i = 0; i < rooms.length; i++) {
            if (rooms[i] && rooms[i].type) {
                return rooms[i];
            }
        }
        return null;
    }

    function firstHotelMealPlan(hotel) {
        var meals = (hotel && hotel.meal_plans) ? hotel.meal_plans : [];
        for (var i = 0; i < meals.length; i++) {
            if (meals[i] && meals[i].name) {
                return meals[i];
            }
        }
        return null;
    }

    function filterHotelListByQuery(items, query, getLabel) {
        var q = String(query || '').trim().toLowerCase();
        var list = Array.isArray(items) ? items.slice() : [];
        if (!q) {
            return list;
        }
        return list.filter(function (item) {
            var label = String(getLabel(item) || '').toLowerCase();
            return label.indexOf(q) >= 0;
        });
    }

    function ensureHotelMasterDetails($row, callback) {
        var cache = getHotelRowCache($row);
        var hotel = cache.selectedHotel || null;
        var hotelId = parseInt($row.find('.h-hotel-id').val(), 10) || 0;
        if (!hotelId && hotel && hotel.id) {
            hotelId = parseInt(hotel.id, 10) || 0;
        }

        var hasDetails = !!(hotel && ((hotel.room_types && hotel.room_types.length) || (hotel.meal_plans && hotel.meal_plans.length)));
        if (hasDetails) {
            callback(hotel);
            return;
        }
        if (hotelId <= 0) {
            callback(null);
            return;
        }

        $.getJSON('crm/ajax/get_hotel.php', { id: hotelId })
            .done(function (res) {
                if (res && res.success && res.hotel) {
                    var mapped = {
                        id: res.hotel.id,
                        city_id: res.hotel.city_id,
                        city_name: res.hotel.city_name,
                        hotel_name: res.hotel.hotel_name,
                        star_category: res.hotel.star_category,
                        room_types: res.hotel.room_types || [],
                        meal_plans: res.hotel.meal_plans || []
                    };
                    cache = getHotelRowCache($row);
                    cache.selectedHotel = mapped;
                    setHotelRowCache($row, cache);
                    callback(mapped);
                    return;
                }
                callback(hotel);
            })
            .fail(function () {
                callback(hotel);
            });
    }

    function applyHotelMasterToRow($row, hotel, opts) {
        if (!hotel) {
            return;
        }
        opts = opts || {};
        var preserve = !!opts.preserveFields;
        var forceFill = !!opts.forceFill;

        $row.find('.h-hotel-id').val(hotel.id || '');
        $row.find('.h-name').val(hotel.hotel_name || '');
        if (hotel.city_name) {
            $row.find('.h-city').val(hotel.city_name);
        }
        if (hotel.city_id) {
            $row.find('.h-city-id').val(hotel.city_id);
        }
        if (hotel.star_category != null) {
            $row.find('.h-star-category').val(hotel.star_category || '');
        }
        if (hotel.country_name || hotel.country) {
            $row.find('.h-country').val(hotel.country_name || hotel.country || '');
        }

        var room = firstHotelRoomType(hotel);
        if (room && (forceFill || !preserve || !$.trim($row.find('.h-room').val()))) {
            if (forceFill || !$.trim($row.find('.h-room').val())) {
                $row.find('.h-room').val(room.type || '');
            }
            var price = parseFloat(room.price);
            if (!isNaN(price) && price > 0 && (forceFill || !$.trim($row.find('.h-rate').val()))) {
                $row.find('.h-rate').val(Math.round(price));
            }
        }

        var meal = firstHotelMealPlan(hotel);
        if (meal && (forceFill || !$.trim($row.find('.h-meal').val()))) {
            $row.find('.h-meal').val(meal.name || 'CP');
        } else if (!$.trim($row.find('.h-meal').val())) {
            $row.find('.h-meal').val('CP');
        }

        var cache = getHotelRowCache($row);
        cache.selectedHotel = hotel;
        setHotelRowCache($row, cache);
        scheduleItineraryMetaFromHotels();
        scheduleSyncReturnAirfareInclusion();
    }

    function showHotelRoomSuggestions($row) {
        var $menu = $row.find('.q-hotel-room-menu');
        var typed = $.trim($row.find('.h-room').val());
        var hotelId = parseInt($row.find('.h-hotel-id').val(), 10) || 0;

        ensureHotelMasterDetails($row, function (hotel) {
            $menu.empty();
            if (!hotelId && !(hotel && hotel.id)) {
                $menu.append('<div class="q-hotel-menu-empty">Select a hotel from Hotel Master first</div>').show();
                return;
            }
            var rooms = filterHotelListByQuery(hotel && hotel.room_types ? hotel.room_types : [], typed, function (r) {
                return r.type || '';
            });
            if (!rooms.length) {
                if (typed) {
                    $menu.append('<div class="q-hotel-menu-empty">No matching room type — keep "' + esc(typed) + '"</div>');
                } else {
                    $menu.append('<div class="q-hotel-menu-empty">No room types in Hotel Master for this hotel</div>');
                }
            } else {
                rooms.forEach(function (r, idx) {
                    var label = r.type || ('Room ' + (idx + 1));
                    var sub = '';
                    if (r.description) {
                        sub = r.description;
                    }
                    if (r.price !== undefined && r.price !== null && r.price !== '') {
                        sub += (sub ? ' · ' : '') + 'Rate ' + Math.round(parseFloat(r.price) || 0);
                    }
                    var $btn = $('<button type="button" class="q-hotel-menu-item q-hotel-room-pick"></button>')
                        .attr('data-index', idx)
                        .data('room', r);
                    $btn.append($('<span></span>').text(label));
                    if (sub) {
                        $btn.append($('<span class="q-hotel-menu-sub"></span>').text(sub));
                    }
                    $menu.append($btn);
                });
            }
            $menu.show();
        });
    }

    var HOTEL_MEAL_PLAN_OPTIONS = [
        { name: 'EP' },
        { name: 'CP' },
        { name: 'MAP' },
        { name: 'AP' }
    ];

    function getHotelMealPlanOptions(typed) {
        // Always show standard plans in fixed order: EP, CP, MAP, AP.
        return HOTEL_MEAL_PLAN_OPTIONS.slice();
    }

    function showHotelMealSuggestions($row) {
        var $menu = $row.find('.q-hotel-meal-menu');
        var typed = $.trim($row.find('.h-meal').val());
        var meals = getHotelMealPlanOptions(typed);
        var typedUpper = typed.toUpperCase();
        var exactMatch = HOTEL_MEAL_PLAN_OPTIONS.some(function (m) {
            return String(m.name || '').toUpperCase() === typedUpper;
        });

        $menu.empty();
        meals.forEach(function (m, idx) {
            var $btn = $('<button type="button" class="q-hotel-menu-item q-hotel-meal-pick"></button>')
                .attr('data-index', idx)
                .data('meal', m);
            $btn.append($('<span></span>').text(m.name || ('Meal ' + (idx + 1))));
            $menu.append($btn);
        });
        if (typed && !exactMatch) {
            $menu.append(
                $('<button type="button" class="q-hotel-menu-item q-hotel-meal-pick"></button>')
                    .data('meal', { name: typed })
                    .append($('<span></span>').text(typed))
            );
        }
        $menu.show();
    }

    function appendHotelCreateAction($menu, typed) {
        $menu.find('.q-hotel-menu-create-footer').remove();
        $menu.append(
            $('<button type="button" class="q-hotel-menu-create-footer q-hotel-name-create"></button>')
                .attr('data-name', typed || '')
                .html('<i class="fas fa-plus-circle" aria-hidden="true"></i><span>Create' +
                    (typed ? ' "' + esc(typed) + '"' : '') + '</span>')
        );
    }

    function showHotelNameSuggestions($row) {
        var $menu = $row.find('.q-hotel-name-menu');
        var typed = $.trim($row.find('.h-name').val());
        var cityId = parseInt($row.find('.h-city-id').val(), 10) || 0;
        var dest = getQuotationDestinationFilter();

        if (!dest.name) {
            var $emptyList = $('<div class="q-hotel-menu-list"></div>').append(
                '<div class="q-hotel-menu-empty">Set Destination in Tour Information (Step 1) to see hotels from Hotel Master</div>'
            );
            $menu.empty().append($emptyList);
            appendHotelCreateAction($menu, typed);
            $menu.show();
            return;
        }

        fetchQuotationHotelsSearch(typed, cityId, function (hotels) {
            var $list = $('<div class="q-hotel-menu-list"></div>');
            var cache = getHotelRowCache($row);
            cache.hotels = hotels;
            setHotelRowCache($row, cache);

            if (!hotels.length) {
                if (typed) {
                    $list.append(
                        '<div class="q-hotel-menu-empty">No hotels found for "' + esc(typed) + '"</div>'
                    );
                } else {
                    $list.append(
                        '<div class="q-hotel-menu-empty">Hotels for ' + esc(dest.name) + ' from Hotel Master — type to filter</div>'
                    );
                }
            } else {
                hotels.forEach(function (h) {
                    var label = h.hotel_name + (parseInt(h.is_default, 10) === 1 ? ' (Default)' : '');
                    var sub = (h.city_name || '') + (h.star_category ? ' · ' + h.star_category : '');
                    var $btn = $('<button type="button" class="q-hotel-menu-item q-hotel-name-pick"></button>')
                        .attr('data-id', h.id);
                    $btn.append($('<span></span>').text(label));
                    if (sub) {
                        $btn.append($('<span class="q-hotel-menu-sub"></span>').text(sub));
                    }
                    $list.append($btn);
                });
            }
            $menu.empty().append($list);
            appendHotelCreateAction($menu, typed);
            $menu.show();
        });
    }

    var qHotelCreateTargetRow = null;

    function resetQHotelCreateForm() {
        var $form = $('#qHotelCreateForm');
        if (!$form.length) {
            return;
        }
        $('#qHotelCreateError').addClass('d-none').text('');
        $('#qHotelCreateDestName').val('');
        $('#qHotelCreateDestId').val('');
        $('#qHotelCreateCityName').val('');
        $('#qHotelCreateCityId').val('');
        $('#qHotelCreateName').val('');
        $('#qHotelCreateStar').val('3 Star');
        $('#qHotelCreateRoom').val('');
        $('#qHotelCreateMeal').val('CP');
        $('#qHotelCreateRate').val('');
        $('#qHotelCreateSubmit').prop('disabled', false);
    }

    function openQHotelCreateModal(prefillName, $row) {
        var $modal = $('#qHotelCreateModal');
        if (!$modal.length) {
            return;
        }
        qHotelCreateTargetRow = $row && $row.length ? $row : null;
        resetQHotelCreateForm();

        var dest = getQuotationDestinationFilter();
        $('#qHotelCreateDestName').val(dest.name || '');
        $('#qHotelCreateDestId').val(dest.id > 0 ? String(dest.id) : '');

        var cityId = 0;
        var cityName = '';
        if ($row && $row.length) {
            cityId = parseInt($row.find('.h-city-id').val(), 10) || 0;
            cityName = $.trim($row.find('.h-city').val());
            $('#qHotelCreateName').val(String(prefillName || $.trim($row.find('.h-name').val()) || '').trim());
            $('#qHotelCreateRoom').val($.trim($row.find('.h-room').val()));
            $('#qHotelCreateMeal').val($.trim($row.find('.h-meal').val()) || 'CP');
            $('#qHotelCreateRate').val($.trim($row.find('.h-rate').val()));
        } else {
            $('#qHotelCreateName').val(String(prefillName || '').trim());
        }
        $('#qHotelCreateCityId').val(cityId > 0 ? String(cityId) : '');
        $('#qHotelCreateCityName').val(cityName);

        if (!$modal.parent().is('body')) {
            $modal.appendTo('body');
        }
        $modal.modal('show');
    }

    function saveQHotelCreateForm() {
        var $error = $('#qHotelCreateError');
        var $submit = $('#qHotelCreateSubmit');
        var destId = parseInt($('#qHotelCreateDestId').val(), 10) || 0;
        var cityId = parseInt($('#qHotelCreateCityId').val(), 10) || 0;
        var hotelName = $.trim($('#qHotelCreateName').val());
        var starCategory = $.trim($('#qHotelCreateStar').val()) || '3 Star';
        var roomType = $.trim($('#qHotelCreateRoom').val());
        var mealPlan = $.trim($('#qHotelCreateMeal').val()) || 'CP';
        var rate = parseFloat($('#qHotelCreateRate').val());
        if (isNaN(rate) || rate < 0) {
            rate = 0;
        }

        $error.addClass('d-none').text('');

        if (destId <= 0) {
            $error.removeClass('d-none').text('Set Destination in Tour Information (Step 1) first.');
            return;
        }
        if (cityId <= 0) {
            $error.removeClass('d-none').text('Select or create a city on the hotel row first, then create the hotel.');
            return;
        }
        if (!hotelName) {
            $error.removeClass('d-none').text('Hotel name is required.');
            return;
        }

        var fd = new FormData();
        fd.append('destination', String(destId));
        fd.append('city_id', String(cityId));
        fd.append('hotel_name', hotelName);
        fd.append('star_category', starCategory);
        fd.append('star_rating', '0');
        fd.append('default_hotel', '0');
        fd.append('room_types[0][type]', roomType || 'Standard');
        fd.append('room_types[0][description]', '');
        fd.append('room_types[0][price]', String(rate));
        fd.append('meal_plans[0][name]', mealPlan);
        fd.append('meal_plans[0][description]', '');
        fd.append('meal_plans[0][price]', '0');

        $submit.prop('disabled', true);
        $.ajax({
            url: 'crm/ajax/save_hotel.php',
            method: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            dataType: 'json'
        }).done(function (res) {
            if (!res || !res.success || !res.id) {
                $error.removeClass('d-none').text((res && res.message) ? res.message : 'Could not create hotel.');
                return;
            }
            var hotelId = parseInt(res.id, 10) || 0;
            var finishApply = function (hotel) {
                if (qHotelCreateTargetRow && qHotelCreateTargetRow.length && hotel) {
                    applyHotelMasterToRow(qHotelCreateTargetRow, hotel, { forceFill: true });
                    if (typeof saveFormDraftToStorage === 'function') {
                        saveFormDraftToStorage();
                    }
                }
                $('#qHotelCreateModal').modal('hide');
            };
            if (hotelId > 0) {
                $.getJSON('crm/ajax/get_hotel.php', { id: hotelId }).done(function (detail) {
                    if (detail && detail.success && detail.hotel) {
                        finishApply(detail.hotel);
                    } else {
                        finishApply({
                            id: hotelId,
                            hotel_name: hotelName,
                            city_id: cityId,
                            city_name: $('#qHotelCreateCityName').val(),
                            destination_id: destId,
                            star_category: starCategory,
                            room_types: [{ type: roomType || 'Standard', description: '', price: rate }],
                            meal_plans: [{ name: mealPlan, description: '', price: 0 }]
                        });
                    }
                }).fail(function () {
                    finishApply({
                        id: hotelId,
                        hotel_name: hotelName,
                        city_id: cityId,
                        city_name: $('#qHotelCreateCityName').val(),
                        destination_id: destId,
                        star_category: starCategory,
                        room_types: [{ type: roomType || 'Standard', description: '', price: rate }],
                        meal_plans: [{ name: mealPlan, description: '', price: 0 }]
                    });
                });
            } else {
                $error.removeClass('d-none').text('Could not create hotel.');
            }
        }).fail(function (xhr) {
            var message = 'Could not create hotel.';
            if (xhr.responseJSON && xhr.responseJSON.message) {
                message = xhr.responseJSON.message;
            }
            $error.removeClass('d-none').text(message);
        }).always(function () {
            $submit.prop('disabled', false);
        });
    }

    function initHotelRow($row, callback) {
        if ($row && $row.length) {
            initQuotationDatePickers($row);
        }
        var hotelId = parseInt($row.find('.h-hotel-id').val(), 10) || 0;
        if (hotelId > 0) {
            if (callback) callback();
            return;
        }

        var hotelName = $.trim($row.find('.h-name').val());
        var cityId = parseInt($row.find('.h-city-id').val(), 10) || 0;
        var cityName = $.trim($row.find('.h-city').val());

        var finishMatch = function () {
            if (!hotelName) {
                if (callback) callback();
                return;
            }
            fetchQuotationHotelsSearch(hotelName, cityId, function (hotels) {
                var found = hotels.find(function (h) {
                    return String(h.hotel_name || '').toLowerCase() === hotelName.toLowerCase();
                });
                if (found) {
                    applyHotelMasterToRow($row, found, { preserveFields: true });
                }
                if (callback) callback();
            });
        };

        if (cityId > 0) {
            finishMatch();
            return;
        }
        if (cityName) {
            fetchQuotationHotelCities(cityName, function (cities) {
                var exact = cities.find(function (c) {
                    return String(c.name).toLowerCase() === cityName.toLowerCase();
                });
                if (exact) {
                    $row.find('.h-city-id').val(exact.id);
                    cityId = exact.id;
                }
                finishMatch();
            });
            return;
        }
        if (callback) callback();
    }

    function matchHotelOcrSupplier(name) {
        var q = String(name || '').trim().toLowerCase().replace(/\s+/g, ' ');
        if (!q) {
            return { id: '', name: '' };
        }
        var list = (typeof Q_HOTEL_SUPPLIERS !== 'undefined' && Array.isArray(Q_HOTEL_SUPPLIERS))
            ? Q_HOTEL_SUPPLIERS
            : [];
        function norm(s) {
            return String(s || '').trim().toLowerCase().replace(/\s+/g, ' ');
        }
        var exact = list.filter(function (s) {
            return s && norm(s.name) === q;
        });
        if (exact.length === 1) {
            return { id: String(exact[0].id), name: String(exact[0].name || '') };
        }
        if (q.length >= 4) {
            var partial = list.filter(function (s) {
                var n = norm(s && s.name);
                return n.length >= 4 && (n.indexOf(q) >= 0 || q.indexOf(n) >= 0);
            });
            if (partial.length === 1) {
                return { id: String(partial[0].id), name: String(partial[0].name || '') };
            }
        }
        return { id: '', name: String(name || '').trim() };
    }

    var qHotelOcrContextRoot = null;
    var qHotelOcrTargetCatId = '';

    function hotelOcrSectionVisible() {
        return $('#qSectionBody3').is(':visible');
    }

    function hotelOcrUi($from) {
        var $wrap = $();
        if ($from && $from.length) {
            $wrap = $from.closest('.q-hotel-ocr-wrap');
            if (!$wrap.length) {
                $wrap = $from.find('.q-hotel-ocr-wrap').first();
            }
        }
        if (!$wrap.length && qHotelOcrContextRoot && qHotelOcrContextRoot.length) {
            $wrap = qHotelOcrContextRoot;
        }
        if (!$wrap.length) {
            $wrap = getActiveHotelCategoryPanel().find('.q-hotel-ocr-wrap').first();
        }
        if (!$wrap.length) {
            $wrap = $('.q-hotel-ocr-wrap').first();
        }
        return {
            wrap: $wrap,
            bar: $wrap.find('.q-hotel-ocr-bar').first(),
            img: $wrap.find('.q-hotel-ocr-preview-img').first(),
            placeholder: $wrap.find('.q-hotel-ocr-placeholder').first(),
            spin: $wrap.find('.q-hotel-ocr-spin').first(),
            status: $wrap.find('.q-hotel-ocr-status').first(),
            upload: $wrap.find('.q-hotel-ocr-upload').first(),
            drop: $wrap.find('.q-hotel-ocr-drop').first(),
            file: $wrap.find('.q-hotel-ocr-file').first(),
            clear: $wrap.find('.q-hotel-ocr-clear').first(),
            panel: $wrap.closest('.q-hotel-category')
        };
    }

    function hotelOcrBindContext($from) {
        var ui = hotelOcrUi($from);
        qHotelOcrContextRoot = ui.wrap;
        if (ui.panel.length) {
            qHotelOcrTargetCatId = String(ui.panel.attr('data-cat-id') || '');
            qActiveHotelCategoryId = qHotelOcrTargetCatId;
            refreshHotelCategoryTabs();
        }
        return ui;
    }

    function hotelOcrSetStatus(msg, isError) {
        var $s = hotelOcrUi().status;
        if (!$s.length) {
            return;
        }
        if (!msg) {
            $s.hide().text('').removeClass('is-error');
            return;
        }
        $s.text(msg).toggleClass('is-error', !!isError).show();
    }

    function hotelOcrSetBusy(on) {
        var busy = !!on;
        var ui = hotelOcrUi();
        ui.spin.toggleClass('is-on', busy).attr('aria-hidden', busy ? 'false' : 'true');
        ui.bar.toggleClass('is-busy', busy);
        if (busy) {
            hotelOcrSetStatus('', false);
        }
    }

    function hotelOcrClearPreview($from) {
        var ui = hotelOcrUi($from);
        var $img = ui.img;
        var url = $img.data('objectUrl');
        if (url) {
            try {
                URL.revokeObjectURL(url);
            } catch (err) {}
            $img.removeData('objectUrl');
        }
        $img.attr('src', '').attr('alt', 'Hotel quotation preview');
        ui.bar.removeClass('has-preview');
        ui.placeholder.text('Paste hotel quotation or upload');
        ui.file.val('');
    }

    function hotelOcrSetPreview(file, $from) {
        if (!file) {
            hotelOcrClearPreview($from);
            return;
        }
        var ui = hotelOcrUi($from);
        var $img = ui.img;
        var prev = $img.data('objectUrl');
        if (prev) {
            try {
                URL.revokeObjectURL(prev);
            } catch (err) {}
        }
        var url = URL.createObjectURL(file);
        $img.data('objectUrl', url).attr('src', url).attr('alt', file.name || 'Hotel quotation preview');
        ui.bar.addClass('has-preview');
        var label = file.name && file.name !== 'image.png' ? file.name : 'Hotel quotation';
        ui.placeholder.text(label);
    }

    function hotelOcrFileFromClipboard(e) {
        var data = (e.originalEvent || e).clipboardData;
        var items = data && data.items;
        if (!items) {
            return null;
        }
        for (var i = 0; i < items.length; i++) {
            if (items[i].type && items[i].type.indexOf('image/') === 0) {
                return items[i].getAsFile();
            }
        }
        return null;
    }

    function hotelOcrReviewRow(hotel) {
        hotel = hotel || {};
        var supplier = matchHotelOcrSupplier(hotel.supplier || '');
        var $tr = $('<tr></tr>');
        function cell(control) {
            return $('<td></td>').append(control);
        }
        function textInput(cls, value, placeholder) {
            return $('<input type="text" class="form-control form-control-sm">')
                .addClass(cls)
                .val(value || '')
                .attr('placeholder', placeholder || '');
        }
        var $meal = $('<select class="form-control form-control-sm ocr-meal"></select>');
        $meal.append('<option value=""></option>');
        ['EP', 'CP', 'MAP', 'AP'].forEach(function (code) {
            $meal.append($('<option></option>').val(code).text(code));
        });
        var meal = String(hotel.meal_plan || '').toUpperCase();
        if (['EP', 'CP', 'MAP', 'AP'].indexOf(meal) >= 0) {
            $meal.val(meal);
        }
        var $supplier = $('<select class="form-control form-control-sm ocr-supplier"></select>');
        $supplier.html(hotelSupplierOptionsHtml(supplier.id, supplier.name, { emptyLabel: 'Select' }));
        $tr.append(cell(textInput('ocr-city', hotel.city, 'City')).append('<span class="ocr-note ocr-city-note"></span>'));
        $tr.append(cell(textInput('ocr-hotel', hotel.hotel_name, 'Hotel')).append('<span class="ocr-note ocr-hotel-note"></span>'));
        $tr.append(cell(textInput('ocr-room', hotel.room_type, 'Room type')));
        $tr.append(cell($('<input type="number" min="0" class="form-control form-control-sm ocr-rooms">').val(hotel.rooms || '')));
        $tr.append(cell($meal));
        $tr.append(cell($('<input type="number" min="0" class="form-control form-control-sm ocr-nights">').val(hotel.nights || '')));
        $tr.append(cell(textInput('ocr-checkin', formatDisplayDate(hotel.check_in || ''), 'dd/mm/yyyy')));
        $tr.append(cell(textInput('ocr-checkout', formatDisplayDate(hotel.check_out || ''), 'dd/mm/yyyy')));
        $tr.append(cell($('<input type="number" min="0" step="1" class="form-control form-control-sm ocr-rate">').val(hotel.rate || '')));
        var $supplierCell = cell($supplier);
        if (hotel.supplier && !supplier.id) {
            $supplierCell.append($('<span class="ocr-note is-plain"></span>').text('Read as: ' + hotel.supplier));
        } else if (supplier.id) {
            $supplierCell.append($('<span class="ocr-note"></span>').text('Matched'));
        }
        $tr.append($supplierCell);
        $tr.append(cell($('<button type="button" class="btn btn-sm btn-light ocr-remove" title="Remove row">&times;</button>')));
        syncHotelOcrReviewNights($tr);
        return $tr;
    }

    function syncHotelOcrReviewNights($tr) {
        var checkin = normalizeLegacyDateInput($tr.find('.ocr-checkin').val());
        var checkout = normalizeLegacyDateInput($tr.find('.ocr-checkout').val());
        if (!/^\d{4}-\d{2}-\d{2}$/.test(checkin) || !/^\d{4}-\d{2}-\d{2}$/.test(checkout)) {
            return;
        }
        var start = parseHotelIsoDate(checkin);
        var end = parseHotelIsoDate(checkout);
        if (!start || !end) {
            return;
        }
        var span = Math.round((end.getTime() - start.getTime()) / 86400000);
        if (span > 0 && span <= 60) {
            $tr.find('.ocr-nights').val(String(span));
        }
    }

    function matchHotelOcrReviewRow($tr) {
        var cityName = $.trim($tr.find('.ocr-city').val());
        var hotelName = $.trim($tr.find('.ocr-hotel').val());
        $tr.removeAttr('data-city-id').removeAttr('data-hotel-id').removeAttr('data-star');
        $tr.find('.ocr-city-note, .ocr-hotel-note').text('');
        function matchHotel() {
            if (!hotelName) {
                return;
            }
            var cityId = parseInt($tr.attr('data-city-id'), 10) || 0;
            fetchQuotationHotelsSearch(hotelName, cityId, function (hotels) {
                if ($.trim($tr.find('.ocr-hotel').val()).toLowerCase() !== hotelName.toLowerCase()) {
                    return;
                }
                var exact = (hotels || []).filter(function (h) {
                    return String(h.hotel_name || '').toLowerCase() === hotelName.toLowerCase();
                });
                if (exact.length !== 1) {
                    return;
                }
                $tr.attr('data-hotel-id', exact[0].id || '');
                if (exact[0].star_category) {
                    $tr.attr('data-star', exact[0].star_category);
                }
                $tr.find('.ocr-hotel-note').text('Matched');
            });
        }
        if (!cityName) {
            matchHotel();
            return;
        }
        fetchQuotationHotelCities(cityName, function (cities) {
            if ($.trim($tr.find('.ocr-city').val()).toLowerCase() !== cityName.toLowerCase()) {
                return;
            }
            var exact = (cities || []).filter(function (c) {
                return String(c.name || '').toLowerCase() === cityName.toLowerCase();
            });
            if (exact.length === 1) {
                $tr.attr('data-city-id', exact[0].id || '');
                $tr.find('.ocr-city-note').text('Matched');
            }
            matchHotel();
        });
    }

    function openHotelOcrReview(hotels) {
        var $body = $('#qHotelOcrTable tbody').empty();
        (hotels || []).forEach(function (hotel) {
            $body.append(hotelOcrReviewRow(hotel));
        });
        $('#qHotelOcrModal').modal('show');
        $body.find('tr').each(function () {
            matchHotelOcrReviewRow($(this));
        });
    }

    function hotelOcrReadFile(file) {
        if (!file || $('#qHotelOcrModal').hasClass('show')) {
            return;
        }
        var type = String(file.type || '').toLowerCase();
        if (type === 'image/jpg') {
            type = 'image/jpeg';
        }
        if (!type) {
            var ext = String(file.name || '').split('.').pop().toLowerCase();
            if (ext === 'jpg' || ext === 'jpeg') {
                type = 'image/jpeg';
            } else if (ext === 'png') {
                type = 'image/png';
            } else if (ext === 'webp') {
                type = 'image/webp';
            }
        }
        if (['image/jpeg', 'image/png', 'image/webp'].indexOf(type) < 0) {
            hotelOcrSetStatus('Use a JPG, PNG, or WEBP screenshot.', true);
            return;
        }
        if (file.size > 8 * 1024 * 1024) {
            hotelOcrSetStatus('That image is larger than 8 MB. Use a smaller screenshot.', true);
            return;
        }
        hotelOcrSetPreview(file);
        var fd = new FormData();
        var name = file.name && file.name !== 'image.png' ? file.name : 'hotel-quote.png';
        if (!/\.(jpe?g|png|webp)$/i.test(name)) {
            name += type === 'image/jpeg' ? '.jpg' : (type === 'image/webp' ? '.webp' : '.png');
        }
        fd.append('image', file, name);
        hotelOcrSetBusy(true);
        var uiBusy = hotelOcrUi();
        uiBusy.upload.add(uiBusy.drop).prop('disabled', true);
        $.ajax({
            url: 'crm/ajax/scan_hotel_quote.php',
            method: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            dataType: 'json'
        }).done(function (res) {
            if (!res || !res.success) {
                hotelOcrSetStatus((res && res.message) || 'The image could not be read.', true);
                return;
            }
            if (!res.hotels || !res.hotels.length) {
                hotelOcrSetStatus(res.message || 'No hotel lines could be read. Fill the rows manually.', true);
                return;
            }
            hotelOcrSetStatus('', false);
            openHotelOcrReview(res.hotels);
        }).fail(function (xhr) {
            var msg = 'The image could not be read.';
            if (xhr && xhr.responseJSON && xhr.responseJSON.message) {
                msg = xhr.responseJSON.message;
            }
            hotelOcrSetStatus(msg, true);
        }).always(function () {
            hotelOcrSetBusy(false);
            var uiDone = hotelOcrUi();
            uiDone.upload.add(uiDone.drop).prop('disabled', false);
            uiDone.file.val('');
        });
    }

    function applyHotelOcrRows() {
        var $panel = $();
        if (qHotelOcrTargetCatId) {
            $panel = getHotelCategoryPanels().filter(function () {
                return String($(this).attr('data-cat-id') || '') === String(qHotelOcrTargetCatId);
            }).first();
        }
        if (!$panel.length) {
            $panel = getHotelCategoryPanels().filter('.is-active').first();
        }
        if (!$panel.length) {
            $panel = getHotelCategoryPanels().first();
        }
        if (!$panel.length) {
            addHotelCategory();
            $panel = getHotelCategoryPanels().first();
        }
        if ($panel.length) {
            qActiveHotelCategoryId = String($panel.attr('data-cat-id') || '');
        }
        var rows = [];
        $('#qHotelOcrTable tbody tr').each(function () {
            var $tr = $(this);
            var checkin = normalizeLegacyDateInput($tr.find('.ocr-checkin').val());
            var checkout = normalizeLegacyDateInput($tr.find('.ocr-checkout').val());
            if (checkin && !/^\d{4}-\d{2}-\d{2}$/.test(checkin)) {
                checkin = '';
            }
            if (checkout && !/^\d{4}-\d{2}-\d{2}$/.test(checkout)) {
                checkout = '';
            }
            var rooms = $.trim($tr.find('.ocr-rooms').val());
            var nights = $.trim($tr.find('.ocr-nights').val());
            var rate = $.trim($tr.find('.ocr-rate').val());
            rows.push({
                city: $.trim($tr.find('.ocr-city').val()),
                city_id: $tr.attr('data-city-id') || '',
                hotel_id: $tr.attr('data-hotel-id') || '',
                hotel_name: $.trim($tr.find('.ocr-hotel').val()),
                room_type: $.trim($tr.find('.ocr-room').val()),
                rooms: /^\d+$/.test(rooms) && parseInt(rooms, 10) > 0 ? rooms : '',
                meal_plan: String($tr.find('.ocr-meal').val() || ''),
                nights: /^\d+$/.test(nights) && parseInt(nights, 10) > 0 ? nights : '',
                check_in: checkin,
                check_out: checkout,
                rate: /^\d+(\.\d+)?$/.test(rate) && parseFloat(rate) > 0 ? String(Math.round(parseFloat(rate))) : '',
                supplier_id: String($tr.find('.ocr-supplier').val() || ''),
                supplier: $.trim($tr.find('.ocr-supplier option:selected').attr('data-name') || ''),
                star_category: $tr.attr('data-star') || ''
            });
        });
        if (!rows.length) {
            $('#qHotelOcrModal').modal('hide');
            return;
        }
        qActiveHotelCategoryId = String($panel.attr('data-cat-id') || '');
        refreshHotelCategoryTabs();
        var $existing = $panel.find('.q-hotel-row');
        var allBlank = !$existing.length || $existing.toArray().every(function (el) {
            var $row = $(el);
            var meal = $.trim($row.find('.h-meal').val()).toUpperCase();
            var rate = parseFloat($row.find('.h-rate').val());
            return !$.trim($row.find('.h-city').val())
                && !$.trim($row.find('.h-name').val())
                && !$.trim($row.find('.h-room').val())
                && (meal === '' || meal === 'CP')
                && !(rate > 0)
                && !$.trim($row.find('.h-supplier').val());
        });
        if (allBlank) {
            $existing.remove();
        }
        rows.forEach(function (row) {
            var $row = $(hotelRowHtml({
                city: row.city,
                city_id: row.city_id,
                hotel_id: row.hotel_id,
                name: row.hotel_name,
                room_type: row.room_type,
                rooms: row.rooms,
                meal_plan: row.meal_plan || 'CP',
                nights: row.nights,
                checkin: row.check_in,
                checkout: row.check_out,
                rate: row.rate,
                supplier_id: row.supplier_id,
                supplier: row.supplier,
                star_category: row.star_category
            }));
            if (!row.meal_plan) {
                $row.find('.h-meal').val('');
            }
            if (!row.rooms) {
                $row.find('.h-rooms').val('');
            }
            if (!row.nights) {
                $row.find('.h-nights').val('');
            }
            $panel.find('.q-hotel-rows').append($row);
            initQuotationDatePickers($row);
            qInitSupplierSelect2($row.find('.h-supplier'), { placeholder: 'Select' });
            if (row.check_in && row.check_out) {
                syncHotelNightsFromDates($row);
            }
        });
        renderPricingSheets();
        saveFormDraftToStorage();
        scheduleItineraryMetaFromHotels();
        $('#qHotelOcrModal').modal('hide');
        hotelOcrSetBusy(false);
        hotelOcrSetStatus('', false);
    }

    /* ------------------------------------------------------------------ */
    /* Upload Document — itinerary / hotels / inclusions / exclusions      */
    /* ------------------------------------------------------------------ */
    var qDocLastFile = null;

    function qDocShowError(msg, opts) {
        opts = opts || {};
        var $err = $('#qDocUploadError');
        var $retry = $('#qDocUploadRetryWrap');
        if (!msg) {
            $err.addClass('d-none').text('');
            $retry.addClass('d-none');
            return;
        }
        $err.removeClass('d-none').text(msg);
        if (opts.retry && qDocLastFile) {
            $retry.removeClass('d-none');
        } else {
            $retry.addClass('d-none');
        }
    }

    function qDocShowApplyError(msg) {
        var $err = $('#qDocApplyError');
        if (!msg) {
            $err.addClass('d-none').text('');
            return;
        }
        $err.removeClass('d-none').text(msg);
    }

    function qDocSetProgress(on, label, pct) {
        var $wrap = $('#qDocUploadProgress');
        var $bar = $('#qDocUploadProgressBar');
        var $pct = $('#qDocUploadProgressPct');
        var $label = $('#qDocUploadProgressLabel');
        if (!on) {
            $wrap.removeClass('is-on');
            $bar.css('width', '0%').attr('aria-valuenow', 0);
            $pct.text('0%');
            return;
        }
        $wrap.addClass('is-on');
        var n = Math.max(0, Math.min(100, parseInt(pct, 10) || 0));
        $bar.css('width', n + '%').attr('aria-valuenow', n);
        $pct.text(n + '%');
        if (label) {
            $label.text(label);
        }
    }

    var qDocReviewDirty = false;
    var qDocReviewApplied = false;

    function qDocDestroyDayEditors() {
        $('#qDocItineraryList .q-doc-day-desc').each(function () {
            var $ta = $(this);
            if ($.fn.summernote && $ta.data('summernote')) {
                try {
                    $ta.summernote('destroy');
                } catch (e) { /* ignore */ }
            }
        });
    }

    function qDocMarkDirty() {
        qDocReviewDirty = true;
    }

    function qDocResetModalToPick() {
        qDocDestroyDayEditors();
        $('#qDocUploadStepPick').removeClass('d-none');
        $('#qDocUploadStepReview').addClass('d-none');
        $('#qDocUploadApply, #qDocUploadAgain').addClass('d-none');
        $('#qDocUploadFileName').addClass('d-none').text('');
        $('#qDocUploadReviewHint').text('Upload a travel document. AI will extract and rephrase details for review.');
        $('#qDocUploadFile').val('');
        qDocShowError('');
        qDocShowApplyError('');
        qDocSetProgress(false);
        qDocLastFile = null;
        $('#qDocUploadDrop').removeClass('is-drag');
        $('#qDocItineraryList, #qDocInclusionsList, #qDocExclusionsList, #qDocTermsList').empty();
        $('#qDocHotelTable tbody').empty();
        $('#qDocHotelsEmpty').addClass('d-none');
        $('#qDocHotelTable').closest('.table-responsive').removeClass('d-none');
        $('#qDocCountItinerary, #qDocCountHotels, #qDocCountInclusions, #qDocCountExclusions, #qDocCountTerms').text('0');
        $('#qDocApplyItinerary, #qDocApplyHotels, #qDocApplyInclusions, #qDocApplyExclusions, #qDocApplyTerms').prop('checked', true);
        $('#qDocUploadModal .q-doc-sec').removeClass('is-collapsed');
        qDocReviewDirty = false;
        qDocReviewApplied = false;
    }

    function qDocOpenPicker() {
        qDocResetModalToPick();
        $('#qDocUploadModal').modal('show');
    }

    function qDocAsList(val) {
        if (Array.isArray(val)) {
            return val;
        }
        if (val && typeof val === 'object') {
            return Object.keys(val).map(function (k) { return val[k]; });
        }
        return [];
    }

    function qDocHasContent(data) {
        data = data || {};
        return qDocAsList(data.itinerary).length > 0
            || qDocAsList(data.hotels).length > 0
            || qDocAsList(data.inclusions).length > 0
            || qDocAsList(data.exclusions).length > 0
            || qDocAsList(data.terms_policies || data.terms).length > 0;
    }

    function qDocNormalizePayload(data) {
        data = data && typeof data === 'object' ? data : {};
        return {
            itinerary: qDocAsList(data.itinerary),
            hotels: qDocAsList(data.hotels),
            inclusions: qDocAsList(data.inclusions),
            exclusions: qDocAsList(data.exclusions),
            terms_policies: qDocAsList(data.terms_policies || data.terms)
        };
    }

    function qDocShowReviewStep() {
        $('#qDocUploadStepPick').addClass('d-none');
        $('#qDocUploadStepReview').removeClass('d-none');
        $('#qDocUploadApply, #qDocUploadAgain').removeClass('d-none');
        qDocShowError('');
        qDocSetProgress(false);
    }

    function qDocListItemHtml(text) {
        return '' +
            '<div class="q-doc-line-row">' +
            '<input type="text" class="form-control q-doc-line-text" value="' + esc(text || '') + '" placeholder="Enter text…">' +
            '<button type="button" class="btn btn-sm btn-link q-doc-line-remove" title="Remove"><i class="fas fa-trash-alt"></i></button>' +
            '</div>';
    }

    function qDocDescToEditorHtml(desc) {
        var raw = String(desc || '').trim();
        if (!raw) {
            return '<p><br></p>';
        }
        raw = raw.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
        if (raw.indexOf('<') >= 0) {
            return raw;
        }
        return plainTextToHtml(raw);
    }

    function qDocItineraryCardHtml(day) {
        day = day || {};
        var dayNo = String(day.day || '');
        return '' +
            '<div class="q-doc-day-row" data-day="' + esc(dayNo) + '">' +
            '<div class="q-doc-day-num">DAY ' + esc(dayNo) + '</div>' +
            '<div class="q-doc-day-main">' +
            '<input type="text" class="form-control q-doc-day-title" value="' + esc(day.title || '') + '" placeholder="Day title">' +
            '<textarea class="q-doc-day-desc" rows="3"></textarea>' +
            '<div class="q-doc-day-meta">' +
            '<div class="q-doc-inline-field"><span>Overnight</span><input type="text" class="form-control q-doc-day-overnight" value="' + esc(day.overnight || '') + '" placeholder="—"></div>' +
            '<div class="q-doc-inline-field"><span>Meal</span><input type="text" class="form-control q-doc-day-meal" value="' + esc(day.meal || '') + '" placeholder="—"></div>' +
            '</div>' +
            '</div>' +
            '<button type="button" class="btn btn-sm btn-link q-doc-day-remove" title="Remove day"><i class="fas fa-trash-alt"></i></button>' +
            '</div>';
    }

    function qDocHotelRowHtml(hotel) {
        hotel = hotel || {};
        var meal = String(hotel.meal_plan || '').toUpperCase();
        function mealOpt(code) {
            return '<option value="' + code + '"' + (meal === code ? ' selected' : '') + '>' + code + '</option>';
        }
        return '' +
            '<tr>' +
            '<td><input type="text" class="form-control q-doc-h-city" value="' + esc(hotel.city || '') + '"></td>' +
            '<td><input type="text" class="form-control q-doc-h-hotel" value="' + esc(hotel.hotel_name || '') + '"></td>' +
            '<td><input type="text" class="form-control q-doc-h-star" value="' + esc(hotel.star_category || hotel.star || '') + '" style="width:3.2rem"></td>' +
            '<td><input type="text" class="form-control q-doc-h-nights" value="' + esc(hotel.nights || '') + '" style="width:3.2rem"></td>' +
            '<td><input type="text" class="form-control q-doc-h-room" value="' + esc(hotel.room_type || '') + '"></td>' +
            '<td><input type="text" class="form-control q-doc-h-checkin" value="' + esc(formatDisplayDate(hotel.check_in || '')) + '" placeholder="dd/mm/yyyy" style="min-width:6rem"></td>' +
            '<td><input type="text" class="form-control q-doc-h-checkout" value="' + esc(formatDisplayDate(hotel.check_out || '')) + '" placeholder="dd/mm/yyyy" style="min-width:6rem"></td>' +
            '<td><select class="form-control q-doc-h-meal">' +
            '<option value=""></option>' + mealOpt('EP') + mealOpt('CP') + mealOpt('MAP') + mealOpt('AP') +
            '</select></td>' +
            '<td><button type="button" class="btn btn-sm btn-link q-doc-h-remove" title="Remove"><i class="fas fa-trash-alt"></i></button>' +
            '<input type="hidden" class="q-doc-h-rooms" value="' + esc(hotel.rooms || '') + '">' +
            '<input type="hidden" class="q-doc-h-rate" value="' + esc(hotel.rate || '') + '">' +
            '</td>' +
            '</tr>';
    }

    function qDocInitDayEditors() {
        var toolbar = [
            ['font', ['bold', 'italic', 'underline']],
            ['para', ['ul', 'ol']],
            ['view', ['codeview']]
        ];
        $('#qDocItineraryList .q-doc-day-desc').each(function () {
            var $ta = $(this);
            if (!$.fn.summernote) {
                return;
            }
            if ($ta.data('summernote')) {
                return;
            }
            var initial = String($ta.attr('data-initial-html') || $ta.val() || '');
            $ta.summernote({
                height: 90,
                toolbar: toolbar,
                dialogsInBody: true,
                disableResizeEditor: true,
                callbacks: {
                    onChange: function () {
                        qDocMarkDirty();
                    }
                }
            });
            $ta.summernote('code', initial || '<p><br></p>');
            $ta.removeAttr('data-initial-html');
        });
    }

    function qDocFillReview(data, fileName, meta) {
        data = qDocNormalizePayload(data);
        meta = meta || {};
        qDocDestroyDayEditors();

        // Switch to review first so a render error never leaves the user on the upload screen
        // with a misleading success message.
        qDocShowReviewStep();
        qDocShowApplyError('');
        $('#qDocUploadModal .q-doc-sec').removeClass('is-collapsed');

        var itinerary = data.itinerary;
        var hotels = data.hotels;
        var inclusions = data.inclusions;
        var exclusions = data.exclusions;
        var terms = data.terms_policies;

        var $itin = $('#qDocItineraryList').empty();
        if (!itinerary.length) {
            $itin.append('<div class="q-doc-empty">No itinerary days were found in this document.</div>');
        } else {
            itinerary.forEach(function (day, idx) {
                day = day || {};
                if (!day.day) {
                    day.day = idx + 1;
                }
                var $row = $(qDocItineraryCardHtml(day));
                // Set via jQuery so quotes/HTML cannot break attribute parsing.
                $row.find('.q-doc-day-desc').attr('data-initial-html', qDocDescToEditorHtml(day.description || ''));
                $itin.append($row);
            });
        }

        var $tbody = $('#qDocHotelTable tbody').empty();
        if (!hotels.length) {
            $('#qDocHotelTable').closest('.table-responsive').addClass('d-none');
            $('#qDocHotelsEmpty').removeClass('d-none');
        } else {
            $('#qDocHotelTable').closest('.table-responsive').removeClass('d-none');
            $('#qDocHotelsEmpty').addClass('d-none');
            hotels.forEach(function (h) {
                $tbody.append(qDocHotelRowHtml(h));
            });
        }

        var $incl = $('#qDocInclusionsList').empty();
        if (!inclusions.length) {
            $incl.append('<div class="q-doc-empty q-doc-incl-empty">No inclusions were found.</div>');
        } else {
            inclusions.forEach(function (line) {
                if (line && typeof line === 'object') {
                    line = line.text || line.item || line.name || '';
                }
                $incl.append(qDocListItemHtml(line));
            });
        }

        var $excl = $('#qDocExclusionsList').empty();
        if (!exclusions.length) {
            $excl.append('<div class="q-doc-empty q-doc-excl-empty">No exclusions were found.</div>');
        } else {
            exclusions.forEach(function (line) {
                if (line && typeof line === 'object') {
                    line = line.text || line.item || line.name || '';
                }
                $excl.append(qDocListItemHtml(line));
            });
        }

        var $terms = $('#qDocTermsList').empty();
        if (!terms.length) {
            $terms.append('<div class="q-doc-empty q-doc-terms-empty">No terms / policies were found.</div>');
        } else {
            terms.forEach(function (line) {
                if (line && typeof line === 'object') {
                    line = line.text || line.item || line.name || '';
                }
                $terms.append(qDocListItemHtml(line));
            });
        }

        $('#qDocCountItinerary').text(String(itinerary.length));
        $('#qDocCountHotels').text(String(hotels.length));
        $('#qDocCountInclusions').text(String(inclusions.length));
        $('#qDocCountExclusions').text(String(exclusions.length));
        $('#qDocCountTerms').text(String(terms.length));
        $('#qDocApplyItinerary').prop('checked', itinerary.length > 0);
        $('#qDocApplyHotels').prop('checked', hotels.length > 0);
        $('#qDocApplyInclusions').prop('checked', inclusions.length > 0);
        $('#qDocApplyExclusions').prop('checked', exclusions.length > 0);
        $('#qDocApplyTerms').prop('checked', terms.length > 0);

        if (fileName) {
            $('#qDocUploadFileName').removeClass('d-none').text(fileName);
        } else {
            $('#qDocUploadFileName').addClass('d-none').text('');
        }
        $('#qDocUploadReviewHint').text(
            meta.rephrased
                ? 'Extracted information was rephrased with AI. Edit anything before applying. Existing quotation values are kept; empty fields are filled.'
                : 'Review extracted details before applying. Existing quotation values are kept; empty fields are filled.'
        );

        qDocReviewDirty = false;
        qDocReviewApplied = false;
        window.setTimeout(function () {
            try {
                qDocInitDayEditors();
            } catch (err) {
                if (window.console && console.warn) {
                    console.warn('qDoc day editor init failed', err);
                }
            }
            var $scroll = $('#qDocReviewScroll');
            if ($scroll.length) {
                $scroll.scrollTop(0);
            }
        }, 40);
    }

    function qDocReadDayDescription($row) {
        var $ta = $row.find('.q-doc-day-desc');
        if ($.fn.summernote && $ta.data('summernote')) {
            return String($ta.summernote('code') || '').trim();
        }
        return String($ta.val() || '').trim();
    }

    function qDocCollectReviewData() {
        var itinerary = [];
        $('#qDocItineraryList .q-doc-day-row').each(function (idx) {
            var $c = $(this);
            itinerary.push({
                day: idx + 1,
                title: $.trim($c.find('.q-doc-day-title').val() || ''),
                description: qDocReadDayDescription($c),
                overnight: $.trim($c.find('.q-doc-day-overnight').val() || ''),
                meal: $.trim($c.find('.q-doc-day-meal').val() || '')
            });
        });
        var hotels = [];
        $('#qDocHotelTable tbody tr').each(function () {
            var $tr = $(this);
            var checkin = normalizeLegacyDateInput($tr.find('.q-doc-h-checkin').val());
            var checkout = normalizeLegacyDateInput($tr.find('.q-doc-h-checkout').val());
            hotels.push({
                city: $.trim($tr.find('.q-doc-h-city').val() || ''),
                hotel_name: $.trim($tr.find('.q-doc-h-hotel').val() || ''),
                star_category: $.trim($tr.find('.q-doc-h-star').val() || ''),
                room_type: $.trim($tr.find('.q-doc-h-room').val() || ''),
                rooms: $.trim($tr.find('.q-doc-h-rooms').val() || ''),
                meal_plan: String($tr.find('.q-doc-h-meal').val() || ''),
                nights: $.trim($tr.find('.q-doc-h-nights').val() || ''),
                check_in: checkin,
                check_out: checkout,
                rate: $.trim($tr.find('.q-doc-h-rate').val() || ''),
                supplier: ''
            });
        });
        var inclusions = [];
        $('#qDocInclusionsList .q-doc-line-text').each(function () {
            var t = $.trim($(this).val() || '');
            if (t) {
                inclusions.push(t);
            }
        });
        var exclusions = [];
        $('#qDocExclusionsList .q-doc-line-text').each(function () {
            var t = $.trim($(this).val() || '');
            if (t) {
                exclusions.push(t);
            }
        });
        var terms = [];
        $('#qDocTermsList .q-doc-line-text').each(function () {
            var t = $.trim($(this).val() || '');
            if (t) {
                terms.push(t);
            }
        });
        return {
            itinerary: itinerary,
            hotels: hotels,
            inclusions: inclusions,
            exclusions: exclusions,
            terms_policies: terms
        };
    }

    function qDocLinesToHtml(lines) {
        var items = (lines || []).map(function (line) {
            return '<li>' + esc(line) + '</li>';
        }).join('');
        return items ? ('<ul>' + items + '</ul>') : '';
    }

    function qDocMergeRichList(editorId, lines) {
        lines = (lines || []).filter(function (l) { return String(l || '').trim(); });
        if (!lines.length) {
            return false;
        }
        var existingHtml = '';
        try {
            existingHtml = readSummernoteHtml($('#' + editorId)) || '';
        } catch (e) {
            existingHtml = String($('#' + editorId).val() || '');
        }
        var existingText = stripHtmlText(existingHtml).toLowerCase();
        var fresh = [];
        lines.forEach(function (line) {
            var key = String(line || '').trim().toLowerCase();
            if (!key) {
                return;
            }
            if (existingText && existingText.indexOf(key) >= 0) {
                return;
            }
            fresh.push(String(line).trim());
        });
        if (!fresh.length) {
            return false;
        }
        var addHtml = qDocLinesToHtml(fresh);
        if (!existingText) {
            setRichEditorValue(editorId, addHtml);
        } else {
            setRichEditorValue(editorId, String(existingHtml || '').replace(/(<\/?(?:div|p)>\s*)+$/i, '') + addHtml);
        }
        return true;
    }

    function qDocApplyItinerary(days) {
        days = Array.isArray(days) ? days : [];
        if (!days.length) {
            return false;
        }
        var existing = snapshotItinerary();
        var merged = existing.slice();
        var maxDay = 0;
        days.forEach(function (day, idx) {
            var i = Math.max(0, (parseInt(day.day, 10) || (idx + 1)) - 1);
            maxDay = Math.max(maxDay, i + 1);
            var prev = normalizeItineraryDay(merged[i] || {});
            var nextTitle = String(day.title || '').trim();
            var nextDesc = String(day.description || '').trim();
            var nextOvernight = String(day.overnight || '').trim();
            var nextMeal = String(day.meal || '').trim();
            // Allow limited HTML (<strong>) from AI rephrase; convert **bold** leftovers.
            var preparedDesc = nextDesc
                .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
            var descHtml = preparedDesc ? plainTextToHtml(preparedDesc) : '';
            var keepTitle = String(prev.title || '').trim();
            var keepDesc = stripDayMetaFromDescription(prev.description || '').replace(/<[^>]*>/g, '').trim();
            merged[i] = normalizeItineraryDay({
                title: keepTitle ? prev.title : nextTitle,
                description: keepDesc ? prev.description : descHtml,
                overnight: String(prev.overnight || '').trim() ? prev.overnight : nextOvernight,
                meal: String(prev.meal || '').trim() ? prev.meal : nextMeal,
                image: prev.image || '',
                image_source: prev.image_source || '',
                tours: prev.tours || '',
                transfers: prev.transfers || ''
            });
        });
        while (merged.length < maxDay) {
            merged.push(normalizeItineraryDay({}));
        }
        var nightsNeeded = Math.max(0, maxDay - 1);
        var currentNights = parseInt($('#q_nights').val(), 10) || 0;
        if (nightsNeeded > currentNights) {
            $('#q_nights').val(nightsNeeded);
        }
        $('#q_without_itinerary').prop('checked', false);
        rebuildItinerary(merged);
        window.setTimeout(initItineraryEditors, 120);
        return true;
    }

    function qDocApplyHotels(rows) {
        rows = Array.isArray(rows) ? rows : [];
        if (!rows.length) {
            return false;
        }
        var $panel = getHotelCategoryPanels().filter('.is-active').first();
        if (!$panel.length) {
            $panel = getHotelCategoryPanels().first();
        }
        if (!$panel.length) {
            addHotelCategory();
            $panel = getHotelCategoryPanels().first();
        }
        qActiveHotelCategoryId = String($panel.attr('data-cat-id') || '');
        refreshHotelCategoryTabs();
        var $existing = $panel.find('.q-hotel-row');
        var allBlank = !$existing.length || $existing.toArray().every(function (el) {
            var $row = $(el);
            var meal = $.trim($row.find('.h-meal').val()).toUpperCase();
            var rate = parseFloat($row.find('.h-rate').val());
            return !$.trim($row.find('.h-city').val())
                && !$.trim($row.find('.h-name').val())
                && !$.trim($row.find('.h-room').val())
                && (meal === '' || meal === 'CP')
                && !(rate > 0)
                && !$.trim($row.find('.h-supplier').val());
        });
        if (allBlank) {
            $existing.remove();
        }
        rows.forEach(function (row) {
            var $row = $(hotelRowHtml({
                city: row.city,
                name: row.hotel_name,
                room_type: row.room_type,
                rooms: row.rooms,
                meal_plan: row.meal_plan || 'CP',
                nights: row.nights,
                checkin: row.check_in,
                checkout: row.check_out,
                rate: row.rate,
                supplier: row.supplier || '',
                supplier_id: ''
            }));
            if (!row.meal_plan) {
                $row.find('.h-meal').val('');
            }
            if (!row.rooms) {
                $row.find('.h-rooms').val('');
            }
            if (!row.nights) {
                $row.find('.h-nights').val('');
            }
            $panel.find('.q-hotel-rows').append($row);
            initQuotationDatePickers($row);
            qInitSupplierSelect2($row.find('.h-supplier'), { placeholder: 'Select' });
            if (row.check_in && row.check_out) {
                syncHotelNightsFromDates($row);
            }
        });
        renderPricingSheets();
        scheduleItineraryMetaFromHotels();
        return true;
    }

    function qDocApplyToQuotation() {
        qDocShowApplyError('');
        var data = qDocCollectReviewData();
        var doItin = $('#qDocApplyItinerary').is(':checked');
        var doHotels = $('#qDocApplyHotels').is(':checked');
        var doIncl = $('#qDocApplyInclusions').is(':checked');
        var doExcl = $('#qDocApplyExclusions').is(':checked');
        var doTerms = $('#qDocApplyTerms').is(':checked');
        if (!doItin && !doHotels && !doIncl && !doExcl && !doTerms) {
            qDocShowApplyError('Select at least one section to apply.');
            return;
        }
        var applied = [];
        if (doItin && data.itinerary.length) {
            if (qDocApplyItinerary(data.itinerary)) {
                applied.push('Itinerary');
                expandWizardSection(4);
            }
        }
        if (doHotels && data.hotels.length) {
            if (qDocApplyHotels(data.hotels)) {
                applied.push('Hotels');
                expandWizardSection(3);
            }
        }
        if (doIncl && data.inclusions.length) {
            if (qDocMergeRichList('qed_inclusion', data.inclusions)) {
                applied.push('Inclusions');
                var $body = $('#qbody_inclusion');
                if ($body.length && !$body.is(':visible')) {
                    $body.closest('.q-terms-item').find('.q-terms-item-head').trigger('click');
                }
                scheduleSyncReturnAirfareInclusion(true);
            }
        }
        if (doExcl && data.exclusions.length) {
            if (qDocMergeRichList('qed_exclusion', data.exclusions)) {
                applied.push('Exclusions');
                var $exBody = $('#qbody_exclusion');
                if ($exBody.length && !$exBody.is(':visible')) {
                    $exBody.closest('.q-terms-item').find('.q-terms-item-head').trigger('click');
                }
            }
        }
        if (doTerms && data.terms_policies && data.terms_policies.length) {
            if (qDocMergeRichList('qed_terms_conditions', data.terms_policies)) {
                applied.push('Terms & Policies');
                var $termsBody = $('#qbody_terms_conditions');
                if ($termsBody.length && !$termsBody.is(':visible')) {
                    $termsBody.closest('.q-terms-item').find('.q-terms-item-head').trigger('click');
                }
            }
        }
        if (!applied.length) {
            qDocShowApplyError('Nothing new to apply. Existing content already covers the extracted lines, or selected sections are empty.');
            return;
        }
        try {
            saveFormDraftToStorage();
        } catch (e) { /* ignore */ }
        recalcCosts();
        qDocReviewApplied = true;
        qDocReviewDirty = false;
        $('#qDocUploadModal').modal('hide');
        $('#qAlert').html(
            '<div class="alert alert-success"><i class="fas fa-check-circle mr-1"></i> Applied from document: ' +
            esc(applied.join(', ')) + '.</div>'
        );
    }

    function qDocUploadFile(file) {
        if (!file) {
            return;
        }
        var name = String(file.name || 'document');
        var ext = name.split('.').pop().toLowerCase();
        var type = String(file.type || '').toLowerCase();
        var okExt = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'doc', 'docx'];
        var okType = [
            'image/jpeg', 'image/png', 'image/webp', 'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        ];
        if (okExt.indexOf(ext) < 0 && okType.indexOf(type) < 0) {
            qDocShowError('Supported files: JPG, PNG, PDF, DOC, DOCX.');
            return;
        }
        if (file.size > 50 * 1024 * 1024) {
            qDocShowError('File size exceeds 50 MB. Please use a smaller file or split the document.');
            return;
        }

        qDocLastFile = file;
        var fd = new FormData();
        fd.append('document', file, name);
        qDocShowError('');
        $('#qUploadDocBtn, #qDocUploadDrop, #qDocUploadRetryBtn').prop('disabled', true);

        qDocSetProgress(true, 'Uploading document…', 8);
        var stageTimer = null;
        var processStartedAt = 0;
        var uploadDone = false;
        var stopStagePulse = function () {
            if (stageTimer) {
                window.clearInterval(stageTimer);
                stageTimer = null;
            }
        };
        var processingLabelForElapsed = function (elapsedMs) {
            if (elapsedMs < 4000) {
                return 'Processing document…';
            }
            if (elapsedMs < 12000) {
                return 'Extracting document data…';
            }
            if (elapsedMs < 28000) {
                return 'Rephrasing content using AI…';
            }
            return 'Validating extracted information…';
        };
        // Keep progress moving while the single AI request runs — never freeze at 90%.
        var processingPctForElapsed = function (elapsedMs) {
            var t = Math.max(0, elapsedMs) / 1000;
            // Asymptotic climb from ~42% toward ~94% as wait continues.
            var pct = 42 + (52 * (1 - Math.exp(-t / 18)));
            return Math.max(42, Math.min(94, Math.round(pct)));
        };
        var startStagePulse = function () {
            if (stageTimer) {
                return;
            }
            uploadDone = true;
            processStartedAt = Date.now();
            qDocSetProgress(true, processingLabelForElapsed(0), processingPctForElapsed(0));
            stageTimer = window.setInterval(function () {
                var elapsed = Date.now() - processStartedAt;
                qDocSetProgress(true, processingLabelForElapsed(elapsed), processingPctForElapsed(elapsed));
            }, 700);
        };

        $.ajax({
            url: absUrl('crm/ajax/scan_quotation_document.php'),
            method: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            dataType: 'json',
            timeout: 180000,
            xhr: function () {
                var xhr = $.ajaxSettings.xhr();
                if (xhr && xhr.upload) {
                    xhr.upload.addEventListener('progress', function (e) {
                        if (!e.lengthComputable) {
                            return;
                        }
                        var pct = Math.round((e.loaded / e.total) * 40);
                        qDocSetProgress(true, 'Uploading document…', Math.max(8, pct));
                        if (pct >= 40 && !uploadDone) {
                            startStagePulse();
                        }
                    });
                    xhr.upload.addEventListener('load', function () {
                        startStagePulse();
                    });
                }
                return xhr;
            }
        }).done(function (res) {
            stopStagePulse();
            qDocSetProgress(true, 'Preparing review…', 97);
            if (!res || !res.success) {
                qDocShowError((res && res.message) || 'The document could not be read.', { retry: true });
                qDocSetProgress(false);
                return;
            }
            qDocSetProgress(true, 'Done', 100);
            var data = qDocNormalizePayload(res.data || {});
            if (!qDocHasContent(data)) {
                qDocShowError('No usable itinerary, hotel, inclusion, exclusion, or terms details were found in this document.', { retry: true });
                qDocSetProgress(false);
                return;
            }
            try {
                qDocFillReview(data, res.file_name || name, {
                    rephrased: !!res.rephrased
                });
            } catch (err) {
                if (window.console && console.error) {
                    console.error('qDocFillReview failed', err);
                }
                qDocResetModalToPick();
                qDocLastFile = file;
                qDocShowError('Extracted details could not be displayed. Please try again.', { retry: true });
            }
        }).fail(function (xhr, textStatus) {
            stopStagePulse();
            var msg = 'The document could not be read.';
            var recovered = null;
            // Recover JSON if PHP warnings were printed before the payload.
            if (xhr && xhr.responseText) {
                var raw = String(xhr.responseText);
                var brace = raw.indexOf('{');
                if (brace >= 0) {
                    try {
                        recovered = JSON.parse(raw.slice(brace));
                    } catch (err) { /* ignore */ }
                }
            }
            if (recovered && typeof recovered === 'object') {
                if (recovered.success && recovered.data) {
                    qDocSetProgress(true, 'Done', 100);
                    var data = qDocNormalizePayload(recovered.data || {});
                    if (qDocHasContent(data)) {
                        try {
                            qDocFillReview(data, recovered.file_name || name, {
                                rephrased: !!recovered.rephrased
                            });
                            return;
                        } catch (err2) {
                            if (window.console && console.error) {
                                console.error('qDocFillReview failed', err2);
                            }
                            msg = 'Extracted details could not be displayed. Please try again.';
                        }
                    } else {
                        msg = 'No usable itinerary, hotel, inclusion, exclusion, or terms details were found in this document.';
                    }
                } else {
                    msg = recovered.message || msg;
                }
            } else if (textStatus === 'timeout') {
                msg = 'Timed out while reading the document. Try a smaller PDF/image, fewer pages, or tap Retry.';
            } else if (textStatus === 'parsererror') {
                msg = 'The server returned an invalid response. Please try again.';
            } else if (xhr && xhr.responseJSON && xhr.responseJSON.message) {
                msg = xhr.responseJSON.message;
            } else if (xhr && xhr.status === 413) {
                msg = 'The file is too large for the server.';
            } else if (xhr && xhr.status === 401) {
                msg = 'Session expired. Please sign in again.';
            }
            qDocShowError(msg, { retry: true });
            qDocSetProgress(false);
        }).always(function () {
            stopStagePulse();
            $('#qUploadDocBtn, #qDocUploadDrop, #qDocUploadRetryBtn').prop('disabled', false);
            $('#qUploadDocFile').val('');
        });
    }

    /* ------------------------------------------------------------------ */
    /* Flight / Train Details — paste / upload OCR (mirrors hotel OCR)     */
    /* ------------------------------------------------------------------ */
    function matchFlightOcrSupplier(name) {
        var q = String(name || '').trim().toLowerCase().replace(/\s+/g, ' ');
        if (!q) {
            return { id: '', name: '' };
        }
        var list = (typeof Q_FLIGHT_SUPPLIERS !== 'undefined' && Array.isArray(Q_FLIGHT_SUPPLIERS))
            ? Q_FLIGHT_SUPPLIERS
            : [];
        function norm(s) {
            return String(s || '').trim().toLowerCase().replace(/\s+/g, ' ');
        }
        var exact = list.filter(function (s) {
            return s && norm(s.name) === q;
        });
        if (exact.length === 1) {
            return { id: String(exact[0].id), name: String(exact[0].name || '') };
        }
        if (q.length >= 4) {
            var partial = list.filter(function (s) {
                var n = norm(s && s.name);
                return n.length >= 4 && (n.indexOf(q) >= 0 || q.indexOf(n) >= 0);
            });
            if (partial.length === 1) {
                return { id: String(partial[0].id), name: String(partial[0].name || '') };
            }
        }
        return { id: '', name: String(name || '').trim() };
    }

    function flightOcrSectionVisible() {
        return $('#qSectionBody2').is(':visible');
    }

    function flightOcrSetStatus(msg, isError) {
        var $s = $('#qFlightOcrStatus');
        if (!msg) {
            $s.hide().text('').removeClass('is-error');
            return;
        }
        $s.text(msg).toggleClass('is-error', !!isError).show();
    }

    function flightOcrSetBusy(on) {
        var busy = !!on;
        $('#qFlightOcrSpin').toggleClass('is-on', busy).attr('aria-hidden', busy ? 'false' : 'true');
        $('#qFlightOcrBar').toggleClass('is-busy', busy);
        if (busy) {
            flightOcrSetStatus('', false);
        }
    }

    function flightOcrClearPreview() {
        var $img = $('#qFlightOcrPreviewImg');
        var url = $img.data('objectUrl');
        if (url) {
            try {
                URL.revokeObjectURL(url);
            } catch (err) {}
            $img.removeData('objectUrl');
        }
        $img.attr('src', '').attr('alt', 'Ticket preview');
        $('#qFlightOcrBar').removeClass('has-preview');
        $('#qFlightOcrPlaceholder').text('Paste ticket image or upload');
        $('#qFlightOcrFile').val('');
    }

    function flightOcrSetPreview(file) {
        if (!file) {
            flightOcrClearPreview();
            return;
        }
        var $img = $('#qFlightOcrPreviewImg');
        var prev = $img.data('objectUrl');
        if (prev) {
            try {
                URL.revokeObjectURL(prev);
            } catch (err) {}
        }
        var url = URL.createObjectURL(file);
        $img.data('objectUrl', url).attr('src', url).attr('alt', file.name || 'Ticket preview');
        $('#qFlightOcrBar').addClass('has-preview');
        var label = file.name && file.name !== 'image.png' ? file.name : 'Ticket image';
        $('#qFlightOcrPlaceholder').text(label);
    }

    function flightOcrFileFromClipboard(e) {
        var data = (e.originalEvent || e).clipboardData;
        var items = data && data.items;
        if (!items) {
            return null;
        }
        for (var i = 0; i < items.length; i++) {
            if (items[i].type && items[i].type.indexOf('image/') === 0) {
                return items[i].getAsFile();
            }
        }
        return null;
    }

    function flightOcrReviewRow(seg) {
        seg = seg || {};
        var supplier = matchFlightOcrSupplier(seg.supplier || '');
        var $tr = $('<tr></tr>');
        function cell(control) {
            return $('<td></td>').append(control);
        }
        function textInput(cls, value, placeholder) {
            return $('<input type="text" class="form-control form-control-sm">')
                .addClass(cls)
                .val(value || '')
                .attr('placeholder', placeholder || '');
        }
        function dateTimeCell(dateCls, timeCls, dateVal, timeVal) {
            var $wrap = $('<div class="ocr-dt-wrap"></div>');
            $wrap.append(textInput(dateCls, formatDisplayDate(dateVal || ''), 'dd/mm/yyyy'));
            $wrap.append($('<input type="time" class="form-control form-control-sm">').addClass(timeCls).val(timeVal || ''));
            return $wrap;
        }
        var $supplier = $('<select class="form-control form-control-sm ocr-f-supplier"></select>');
        $supplier.html(flightSupplierOptionsHtml(supplier.id, supplier.name));
        $tr.append(cell(textInput('ocr-f-from', seg.from, 'City (CODE)')));
        $tr.append(cell(textInput('ocr-f-to', seg.to, 'City (CODE)')));
        $tr.append(cell(textInput('ocr-f-name', seg.name, 'Airline / Train')));
        $tr.append(cell(textInput('ocr-f-no', seg.fl_tr_no, 'No.')));
        $tr.append(cell(dateTimeCell('ocr-f-dep-date', 'ocr-f-dep-time', seg.dep_date, seg.dep_time)));
        $tr.append(cell(dateTimeCell('ocr-f-arr-date', 'ocr-f-arr-time', seg.arr_date, seg.arr_time)));
        $tr.append(cell($('<input type="number" min="0" step="1" class="form-control form-control-sm ocr-f-fare">').val(seg.fare || '')));
        var $supplierCell = cell($supplier);
        if (seg.supplier && !supplier.id) {
            $supplierCell.append($('<span class="ocr-note is-plain"></span>').text('Read as: ' + seg.supplier));
        } else if (supplier.id) {
            $supplierCell.append($('<span class="ocr-note"></span>').text('Matched'));
        }
        $tr.append($supplierCell);
        $tr.attr('data-hand-baggage', seg.hand_baggage || '');
        $tr.attr('data-checkin-baggage', seg.checkin_baggage || '');
        $tr.append(cell($('<button type="button" class="btn btn-sm btn-light ocr-f-remove" title="Remove segment">&times;</button>')));
        return $tr;
    }

    function openFlightOcrReview(segments) {
        var $body = $('#qFlightOcrTable tbody').empty();
        (segments || []).forEach(function (seg) {
            $body.append(flightOcrReviewRow(seg));
        });
        $('#qFlightOcrModal').modal('show');
        $body.find('.ocr-f-supplier').each(function () {
            qInitSupplierSelect2($(this), { placeholder: 'Select' });
        });
    }

    function flightOcrReadFile(file) {
        if (!file || $('#qFlightOcrModal').hasClass('show')) {
            return;
        }
        var type = String(file.type || '').toLowerCase();
        if (type === 'image/jpg') {
            type = 'image/jpeg';
        }
        if (!type) {
            var ext = String(file.name || '').split('.').pop().toLowerCase();
            if (ext === 'jpg' || ext === 'jpeg') {
                type = 'image/jpeg';
            } else if (ext === 'png') {
                type = 'image/png';
            } else if (ext === 'webp') {
                type = 'image/webp';
            }
        }
        if (['image/jpeg', 'image/png', 'image/webp'].indexOf(type) < 0) {
            flightOcrSetStatus('Use a JPG, PNG, or WEBP screenshot.', true);
            return;
        }
        if (file.size > 8 * 1024 * 1024) {
            flightOcrSetStatus('That image is larger than 8 MB. Use a smaller screenshot.', true);
            return;
        }
        flightOcrSetPreview(file);
        var fd = new FormData();
        var name = file.name && file.name !== 'image.png' ? file.name : 'flight-ticket.png';
        if (!/\.(jpe?g|png|webp)$/i.test(name)) {
            name += type === 'image/jpeg' ? '.jpg' : (type === 'image/webp' ? '.webp' : '.png');
        }
        fd.append('image', file, name);
        flightOcrSetBusy(true);
        $('#qFlightOcrUploadBtn, #qFlightOcrDrop').prop('disabled', true);
        $.ajax({
            url: 'crm/ajax/scan_flight_quote.php',
            method: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            dataType: 'json'
        }).done(function (res) {
            if (!res || !res.success) {
                flightOcrSetStatus((res && res.message) || 'The image could not be read.', true);
                return;
            }
            if (!res.segments || !res.segments.length) {
                flightOcrSetStatus(res.message || 'No flight / train segments could be read. Fill the rows manually.', true);
                return;
            }
            flightOcrSetStatus('', false);
            openFlightOcrReview(res.segments);
        }).fail(function (xhr) {
            var msg = 'The image could not be read.';
            if (xhr && xhr.responseJSON && xhr.responseJSON.message) {
                msg = xhr.responseJSON.message;
            }
            flightOcrSetStatus(msg, true);
        }).always(function () {
            flightOcrSetBusy(false);
            $('#qFlightOcrUploadBtn, #qFlightOcrDrop').prop('disabled', false);
            $('#qFlightOcrFile').val('');
        });
    }

    function flightOcrExistingAllBlank() {
        var $rows = $('#qFlightRows .q-flight-row');
        if (!$rows.length) {
            return true;
        }
        return $rows.toArray().every(function (el) {
            var $row = $(el);
            var fare = parseFloat($row.find('.f-fare').val());
            return !$.trim($row.find('.f-from').val())
                && !$.trim($row.find('.f-to').val())
                && !$.trim($row.find('.f-name').val())
                && !$.trim($row.find('.f-fl-no').val())
                && !$.trim($row.find('.f-dep-date').val())
                && !(fare > 0)
                && !$.trim($row.find('.f-supplier').val());
        });
    }

    function applyFlightOcrRows() {
        var rows = [];
        $('#qFlightOcrTable tbody tr').each(function () {
            var $tr = $(this);
            var depDate = normalizeLegacyDateInput($tr.find('.ocr-f-dep-date').val());
            var arrDate = normalizeLegacyDateInput($tr.find('.ocr-f-arr-date').val());
            if (depDate && !/^\d{4}-\d{2}-\d{2}$/.test(depDate)) {
                depDate = '';
            }
            if (arrDate && !/^\d{4}-\d{2}-\d{2}$/.test(arrDate)) {
                arrDate = '';
            }
            var fare = $.trim($tr.find('.ocr-f-fare').val());
            var $sup = $tr.find('.ocr-f-supplier');
            var supplierVal = String($sup.val() || '').trim();
            if (supplierVal === '__create__') {
                supplierVal = '';
            }
            var supplierName = String($sup.find('option:selected').attr('data-name') || $sup.find('option:selected').text() || '').trim();
            if (!supplierVal || supplierName === 'Select' || supplierName.indexOf('Create new') === 0) {
                supplierName = '';
            }
            var supplierId = /^\d+$/.test(supplierVal) ? supplierVal : '';
            if (!supplierName && supplierVal && !supplierId) {
                supplierName = supplierVal;
            }
            rows.push({
                from: $.trim($tr.find('.ocr-f-from').val()),
                to: $.trim($tr.find('.ocr-f-to').val()),
                name: $.trim($tr.find('.ocr-f-name').val()),
                fl_tr_no: $.trim($tr.find('.ocr-f-no').val()),
                dep_date: depDate,
                dep_time: $.trim($tr.find('.ocr-f-dep-time').val()),
                arr_date: arrDate,
                arr_time: $.trim($tr.find('.ocr-f-arr-time').val()),
                fare: /^\d+(\.\d+)?$/.test(fare) && parseFloat(fare) > 0 ? String(Math.round(parseFloat(fare))) : '',
                supplier_id: supplierId,
                supplier: supplierName || supplierVal,
                hand_baggage: $.trim(String($tr.attr('data-hand-baggage') || '')),
                checkin_baggage: $.trim(String($tr.attr('data-checkin-baggage') || ''))
            });
        });
        if (!rows.length) {
            $('#qFlightOcrModal').modal('hide');
            return;
        }

        if (flightOcrExistingAllBlank()) {
            $('#qFlightRows').empty();
        }

        appendFlightJourneyCard(rows);
        qInitSupplierSelect2In($('#qFlightRows'));
        initQuotationDatePickers($('#qFlightRows'));
        renumberFlightRows();
        refreshFlightLayovers();
        refreshFlightJourneyTypes();
        recalcCosts();
        scheduleSyncReturnAirfareInclusion();
        saveFormDraftToStorage();
        $('#qFlightOcrModal').modal('hide');
        flightOcrSetBusy(false);
        flightOcrSetStatus('', false);
    }

    /* ------------------------------------------------------------------ */
    /* Summernote rich editor (local — works offline)                      */
    /* ------------------------------------------------------------------ */
    function quotationSummernoteToolbar() {
        return [
            ['style', ['style']],
            ['font', ['bold', 'italic', 'underline', 'strikethrough', 'clear']],
            ['fontname', ['fontname']],
            ['color', ['color']],
            ['para', ['ul', 'ol', 'paragraph']],
            ['insert', ['link', 'picture', 'table', 'hr']],
            ['view', ['fullscreen', 'codeview']]
        ];
    }

    function itineraryDaySummernoteToolbar() {
        return [
            ['style', ['style']],
            ['font', ['bold', 'italic', 'underline', 'clear']],
            ['para', ['ul', 'ol']],
            ['insert', ['link', 'picture']]
        ];
    }

    function quotationEditorHeight($ta) {
        return ($ta && $ta.attr('id') === 'qed_inclusion') ? 320 : 160;
    }

    function initQuotationSummernote($ta, height, toolbar) {
        if (!$ta || !$ta.length || !$.fn.summernote) {
            return;
        }
        if ($ta.data('summernote')) {
            return;
        }
        var opts = {
            height: height || 200,
            toolbar: toolbar || quotationSummernoteToolbar(),
            dialogsInBody: true
        };
        if ($ta.hasClass('q-day-textarea')) {
            opts.callbacks = {
                onInit: function () {
                    updateDayCharCount($ta.closest('.q-day-card'));
                },
                onKeyup: function () {
                    updateDayCharCount($ta.closest('.q-day-card'));
                },
                onChange: function () {
                    var $card = $ta.closest('.q-day-card');
                    updateDayCharCount($card);
                    // Meal / Overnight Stay live in dedicated fields (from Hotel Details).
                    // Strip any leftover lines from the rich-text body so they stay separate.
                    var html = readSummernoteHtml($ta);
                    var cleaned = stripDayMetaFromDescription(html);
                    if (String(cleaned || '').replace(/\s+/g, ' ') !== String(html || '').replace(/\s+/g, ' ')) {
                        $ta.summernote('code', cleaned || '<p><br></p>');
                        updateDayCharCount($card);
                    }
                    scheduleSyncReturnAirfareInclusion(true);
                }
            };
        }
        $ta.summernote(opts);
    }

    function destroyQuotationSummernote($root) {
        if (!$root || !$root.length || !$.fn.summernote) {
            return;
        }
        $root.find('textarea').each(function () {
            var $ta = $(this);
            if ($.fn.summernote && $ta.data('summernote')) {
                try {
                    $ta.summernote('destroy');
                } catch (e) { /* ignore */ }
            }
        });
        $root.find('.note-editor').remove();
    }

    function readSummernoteHtml($ta) {
        if (!$ta || !$ta.length) {
            return '';
        }
        if ($.fn.summernote && $ta.data('summernote')) {
            return $ta.summernote('code') || '';
        }
        return $ta.val() || '';
    }

    /* ------------------------------------------------------------------ */
    /* Itinerary (auto day cards with Summernote)                          */
    /* ------------------------------------------------------------------ */
    var itineraryEditorIds = [];
    var rebuildItinerarySeq = 0;
    var nightsRebuildTimer = null;
    var itineraryRebuildSuspended = 0;
    var itineraryPreserveSeed = [];

    function suspendItineraryRebuild() {
        itineraryRebuildSuspended += 1;
    }

    function resumeItineraryRebuild() {
        itineraryRebuildSuspended = Math.max(0, itineraryRebuildSuspended - 1);
    }

    function stripHtmlText(html) {
        return String(html || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
    }

    function inferDayOvernightValue(day, fallbackDest) {
        day = day || {};
        var explicit = String(day.overnight || day.overnight_stay || day.stay || '').trim();
        if (explicit) {
            return explicit;
        }
        var desc = String(day.description || day.todo || '');
        var m = desc.match(/Accommodation[:\s]*<\/?(?:strong|b|span)[^>]*>\s*([^<\n]+)/i)
            || desc.match(/Accommodation[:\s]+([^<\n]+)/i)
            || desc.match(/Overnight(?:\s+Stay)?[:\s]+([^<\n]+)/i);
        if (m && m[1]) {
            return String(m[1]).replace(/<\/?[^>]+>/g, '').trim();
        }
        var dest = String(fallbackDest || '').trim();
        if (dest) {
            return dest.split(',')[0].trim();
        }
        return '';
    }

    function inferDayMealValue(day) {
        day = day || {};
        var explicit = String(day.meal || day.meals || day.meal_plan || '').trim();
        if (explicit) {
            return explicit;
        }
        var desc = String(day.description || day.todo || '');
        var m = desc.match(/Meals?[:\s]*<\/?(?:strong|b|span)[^>]*>\s*([^<\n]+)/i)
            || desc.match(/Meals?[:\s]+([^<\n]+)/i);
        if (m && m[1]) {
            return String(m[1]).replace(/<\/?[^>]+>/g, '').trim();
        }
        var text = stripHtmlText(desc).toLowerCase();
        var meals = [];
        if (/breakfast|\bbb\b|\bcp\b/.test(text)) meals.push('Breakfast');
        if (/lunch/.test(text)) meals.push('Lunch');
        if (/dinner/.test(text)) meals.push('Dinner');
        return meals.join(' · ');
    }

    function normalizeDayServiceMode(val) {
        var v = String(val || '').trim().toLowerCase();
        if (v === 'private' || v === 'sic') {
            return v;
        }
        return '';
    }

    function dayServiceModeLabel(val) {
        if (val === 'private') {
            return 'Private';
        }
        if (val === 'sic') {
            return 'SIC';
        }
        return '';
    }

    function getItineraryStaticImagePaths() {
        var cfg = (typeof QUOTATION_ITINERARY_STATIC_IMAGES === 'object' && QUOTATION_ITINERARY_STATIC_IMAGES)
            ? QUOTATION_ITINERARY_STATIC_IMAGES
            : {};
        return {
            arrival: String(cfg.arrival || 'crm/assets/itinerary/arrival.jpg').trim(),
            departure: String(cfg.departure || 'crm/assets/itinerary/departure.jpg').trim()
        };
    }

    function normalizeItineraryImagePath(url) {
        url = String(url || '').trim();
        if (!url) {
            return '';
        }
        if (/^(https?:)?\/\//i.test(url) || /^data:/i.test(url)) {
            return url;
        }
        return url.replace(/^\.?\//, '').replace(/^admin\//i, '');
    }

    function itineraryImagePathKey(url) {
        url = normalizeItineraryImagePath(url).split('?')[0].split('#')[0].toLowerCase();
        if (!url) {
            return '';
        }
        // Compare by filename/path suffix so localhost vs production still match.
        var marker = 'crm/assets/itinerary/';
        var idx = url.indexOf(marker);
        if (idx >= 0) {
            return url.slice(idx);
        }
        return url.replace(/^.*\//, '');
    }

    function classifyItineraryImageSource(url, explicitSource) {
        var source = String(explicitSource || '').trim().toLowerCase();
        if (source === 'manual' || source === 'static_arrival' || source === 'static_departure') {
            return source;
        }
        url = normalizeItineraryImagePath(url);
        if (!url) {
            return '';
        }
        var paths = getItineraryStaticImagePaths();
        var key = itineraryImagePathKey(url);
        if (key && key === itineraryImagePathKey(paths.arrival)) {
            return 'static_arrival';
        }
        if (key && key === itineraryImagePathKey(paths.departure)) {
            return 'static_departure';
        }
        return 'manual';
    }

    function isProtectedItineraryImage(url, source) {
        source = classifyItineraryImageSource(url, source);
        if (source === 'manual') {
            return true;
        }
        url = normalizeItineraryImagePath(url);
        if (!url) {
            return false;
        }
        // Non-static existing image (upload / search / saved quotation) is protected.
        return source !== 'static_arrival' && source !== 'static_departure';
    }

    function setItineraryDayImage($card, url, source, opts) {
        if (!$card || !$card.length) {
            return;
        }
        opts = opts || {};
        url = normalizeItineraryImagePath(url);
        source = classifyItineraryImageSource(url, source);
        if (!url) {
            source = opts.forceManualEmpty ? 'manual' : '';
        }
        $card.find('.q-day-image').val(url);
        $card.attr('data-image-source', source || '');
        updateDayImagePreview($card, url);
    }

    /**
     * Day 1 → static arrival, last day → static departure (single-day uses arrival).
     * Never overwrites manually uploaded/selected images. Intermediate days that still
     * hold a moved endpoint static image are cleared so existing search/upload flow applies.
     */
    function applyStaticItineraryEndpointImages() {
        var $cards = $('#qItineraryDays .q-day-card');
        var total = $cards.length;
        if (!total) {
            return;
        }
        var paths = getItineraryStaticImagePaths();
        if (!paths.arrival && !paths.departure) {
            return;
        }

        $cards.each(function (index) {
            var $card = $(this);
            var url = normalizeItineraryImagePath($card.find('.q-day-image').val() || '');
            var source = classifyItineraryImageSource(url, $card.attr('data-image-source') || '');
            if (source) {
                $card.attr('data-image-source', source);
            }

            var isFirst = index === 0;
            var isLast = index === total - 1;
            var isSingle = total === 1;
            var protectedImg = isProtectedItineraryImage(url, source);

            if (isSingle || isFirst) {
                if (!protectedImg) {
                    setItineraryDayImage($card, paths.arrival, 'static_arrival');
                }
                return;
            }

            if (isLast) {
                if (!protectedImg) {
                    setItineraryDayImage($card, paths.departure, 'static_departure');
                }
                return;
            }

            // Intermediate day: drop endpoint static defaults only (keep manual/search images).
            if (source === 'static_arrival' || source === 'static_departure') {
                setItineraryDayImage($card, '', '');
            }
        });
    }

    function normalizeItineraryDay(day) {
        day = day || {};
        var title = day.title || day.caption || '';
        if (!title && day.day) {
            title = 'Day ' + day.day;
        }
        if (!title && day.date) {
            title = String(day.date);
        }
        var image = day.image || day.img || day.image_url || '';
        var imageSource = classifyItineraryImageSource(image, day.image_source || day.imageSource || '');
        return {
            title: title,
            description: day.description || day.todo || '',
            image: image,
            image_source: imageSource,
            overnight: String(day.overnight || day.overnight_stay || day.stay || '').trim(),
            meal: String(day.meal || day.meals || day.meal_plan || '').trim(),
            tours: normalizeDayServiceMode(day.tours || day.tour_type || day.tour_mode),
            transfers: normalizeDayServiceMode(day.transfers || day.transfer_type || day.transfer_mode)
        };
    }

    function normalizeItineraryList(list) {
        if (!Array.isArray(list)) {
            return [];
        }
        return list.map(normalizeItineraryDay);
    }

    function mergeItineraryPreserve(existing, seed) {
        var out = [];
        var maxLen = Math.max(existing.length, seed.length);
        for (var i = 0; i < maxLen; i++) {
            var cur = normalizeItineraryDay(existing[i] || {});
            var saved = normalizeItineraryDay(seed[i] || {});
            var image = cur.image || saved.image;
            var imageSource = cur.image_source || saved.image_source || '';
            if (!imageSource && image) {
                imageSource = classifyItineraryImageSource(image, '');
            }
            out.push({
                title: cur.title || saved.title,
                description: cur.description || saved.description,
                image: image,
                image_source: imageSource,
                overnight: cur.overnight || saved.overnight,
                meal: cur.meal || saved.meal,
                tours: cur.tours || saved.tours,
                transfers: cur.transfers || saved.transfers
            });
        }
        return out;
    }

    function refreshAllItineraryImagePreviews() {
        $('#qItineraryDays .q-day-card').each(function () {
            var $card = $(this);
            updateDayImagePreview($card, $card.find('.q-day-image').val() || '');
        });
    }

    function destroyItineraryEditors() {
        destroyQuotationSummernote($('#qItineraryDays'));
        itineraryEditorIds = [];
    }

    function updateDayCharCount($card) {
        if (!$card || !$card.length) {
            return;
        }
        var html = readSummernoteHtml($card.find('.q-day-textarea'));
        var len = stripHtmlText(html).length;
        var max = 2000;
        $card.find('.q-day-char-count').text(len + ' / ' + max);
    }

    function stripDayMetaFromDescription(html) {
        html = String(html || '');
        html = html.replace(/<(p|div)([^>]*)\sdata-q-day-overnight(?:=["'][^"']*["'])?([^>]*)>[\s\S]*?<\/\1>/gi, '');
        html = html.replace(/<(p|div)([^>]*)\sdata-q-day-meal(?:=["'][^"']*["'])?([^>]*)>[\s\S]*?<\/\1>/gi, '');
        html = html.replace(/<(p|div)(?:\s[^>]*)?>\s*(?:<(?:strong|b|span)(?:\s[^>]*)?>\s*)?Overnight(?:\s+Stay)?\s*:[\s\S]*?<\/\1>/gi, '');
        html = html.replace(/<(p|div)(?:\s[^>]*)?>\s*(?:<(?:strong|b|span)(?:\s[^>]*)?>\s*)?Meals?\s*:[\s\S]*?<\/\1>/gi, '');
        html = html.replace(/(?:\s*<p>(?:\s|&nbsp;|<br\s*\/?>)*<\/p>)+$/i, '');
        return html;
    }

    function buildDayMetaBlocksHtml(overnight, meal) {
        var html = '';
        overnight = String(overnight || '').trim();
        meal = String(meal || '').trim();
        if (overnight) {
            html += '<p data-q-day-overnight="1"><strong>Overnight Stay:</strong> ' + esc(overnight) + '</p>';
        }
        if (meal) {
            html += '<p data-q-day-meal="1"><strong>Meal:</strong> ' + esc(meal) + '</p>';
        }
        return html;
    }

    function parseDayMetaFromDescription(html) {
        html = String(html || '');
        var overnight = '';
        var meal = '';
        var om = html.match(/<(?:p|div)[^>]*data-q-day-overnight[^>]*>[\s\S]*?(?:<(?:strong|b|span)[^>]*>\s*Overnight(?:\s+Stay)?\s*:?\s*<\/(?:strong|b|span)>\s*)?([^<]+)/i)
            || html.match(/<(?:p|div)(?:\s[^>]*)?>\s*(?:<(?:strong|b|span)[^>]*>\s*)?Overnight(?:\s+Stay)?\s*:?\s*(?:<\/(?:strong|b|span)>\s*)?([^<]+)/i);
        if (om && om[1]) {
            overnight = String(om[1]).replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim();
        }
        var mm = html.match(/<(?:p|div)[^>]*data-q-day-meal[^>]*>[\s\S]*?(?:<(?:strong|b|span)[^>]*>\s*Meals?\s*:?\s*<\/(?:strong|b|span)>\s*)?([^<]+)/i)
            || html.match(/<(?:p|div)(?:\s[^>]*)?>\s*(?:<(?:strong|b|span)[^>]*>\s*)?Meals?\s*:?\s*(?:<\/(?:strong|b|span)>\s*)?([^<]+)/i);
        if (mm && mm[1]) {
            meal = String(mm[1]).replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim();
        }
        return { overnight: overnight, meal: meal };
    }

    function isDayEditorFocused($card) {
        if (!$card || !$card.length) {
            return false;
        }
        var active = document.activeElement;
        if (!active) {
            return false;
        }
        var $ta = $card.find('.q-day-textarea');
        if ($ta.length && $ta[0] === active) {
            return true;
        }
        var $editable = $ta.next('.note-editor').find('.note-editable');
        if ($editable.length && ($editable[0] === active || $editable[0].contains(active))) {
            return true;
        }
        return false;
    }

    function stripMetaFromDayEditor($card) {
        if (!$card || !$card.length) {
            return;
        }
        var $ta = $card.find('.q-day-textarea');
        if (!$ta.length) {
            return;
        }
        var current = readSummernoteHtml($ta);
        var cleaned = stripDayMetaFromDescription(current);
        var norm = function (h) {
            return String(h || '').replace(/\s+/g, ' ').trim();
        };
        if (norm(cleaned) === norm(current)) {
            return;
        }
        if ($.fn.summernote && $ta.data('summernote')) {
            $ta.summernote('code', cleaned || '<p><br></p>');
        } else {
            $ta.val(cleaned);
        }
        updateDayCharCount($card);
    }

    /** Keep Meal / Overnight Stay out of the rich-text body; show in dedicated fields. */
    function syncDayMetaIntoEditor($card, force) {
        if (!$card || !$card.length) {
            return;
        }
        if (!force && isDayEditorFocused($card)) {
            return;
        }
        stripMetaFromDayEditor($card);
        syncDayMetaDisplay($card);
    }

    function syncDayMetaDisplay($card) {
        if (!$card || !$card.length) {
            return;
        }
        var overnight = ($card.find('.q-day-overnight').val() || '').trim();
        var meal = ($card.find('.q-day-meal').val() || '').trim();
        var $mealVal = $card.find('.q-day-meta-card[data-meta="meal"] .q-day-meta-value');
        var $overnightVal = $card.find('.q-day-meta-card[data-meta="overnight"] .q-day-meta-value');
        if ($mealVal.length) {
            $mealVal.text(meal || '—').toggleClass('is-empty', !meal);
        }
        if ($overnightVal.length) {
            $overnightVal.text(overnight || '—').toggleClass('is-empty', !overnight);
        }
        stripMetaFromDayEditor($card);
    }

    function dayMetaFieldsHtml() {
        return '' +
            '<div class="q-day-meta-items" title="Auto-filled from Hotel Details (city + meal plan). Click to edit.">' +
            '<div class="q-day-meta-card" data-meta="meal">' +
            '<span class="q-day-meta-icon" aria-hidden="true"><i class="fas fa-utensils"></i></span>' +
            '<div class="q-day-meta-text">' +
            '<span class="q-day-meta-label">Meal</span>' +
            '<span class="q-day-meta-value is-empty" role="textbox" tabindex="0" aria-label="Meal plan">—</span>' +
            '</div>' +
            '</div>' +
            '<div class="q-day-meta-card" data-meta="overnight">' +
            '<span class="q-day-meta-icon" aria-hidden="true"><i class="fas fa-bed"></i></span>' +
            '<div class="q-day-meta-text">' +
            '<span class="q-day-meta-label">Overnight Stay</span>' +
            '<span class="q-day-meta-value is-empty" role="textbox" tabindex="0" aria-label="Overnight stay city">—</span>' +
            '</div>' +
            '</div>' +
            '</div>';
    }

    var itineraryHotelMetaTimer = null;

    function formatItineraryMealFromHotel(mealPlan, roomType) {
        var info = qpHotelMealLabels(mealPlan, roomType || '');
        var meals = String((info && info.meals) || '').trim();
        if (!meals || /^none$/i.test(meals)) {
            return '';
        }
        return meals.replace(/\s*&\s*/g, ' + ');
    }

    function hotelOvernightLabel(hotel) {
        hotel = hotel || {};
        // Overnight Stay shows the hotel city (e.g. Colombo), not the hotel name.
        var city = String(hotel.city || '').trim();
        if (city) {
            return city.split(',')[0].trim();
        }
        return String(hotel.name || hotel.hotel_name || '').trim();
    }

    function mealLabelForHotelStayDay(mealPlan, roomType, dayOffset, nights) {
        var raw = String(mealPlan || '').trim();
        var code = String(qpHotelMealCode(mealPlan) || '').toUpperCase();
        nights = parseInt(nights, 10) || 0;
        dayOffset = parseInt(dayOffset, 10) || 0;

        // Display the Hotel Details meal plan code (CP / MAP / AP / …) for overnight nights.
        var display = code || raw;

        // Checkout morning: breakfast only when the plan includes it (no overnight that night).
        if (nights > 0 && dayOffset === nights) {
            if (code === 'EP' || !code) {
                return '';
            }
            if (code === 'CP' || code === 'MAP' || code === 'AP' || code === 'AI') {
                return 'Breakfast';
            }
            return display;
        }

        return display;
    }

    function buildItineraryHotelMetaByDay(totalDays) {
        totalDays = parseInt(totalDays, 10) || 0;
        var byDay = [];
        var i;
        for (i = 0; i < totalDays; i++) {
            byDay.push({ overnight: '', meal: '' });
        }
        if (totalDays <= 0) {
            return byDay;
        }

        var hotels = collectHotels() || [];
        var baseDate = normalizeLegacyDateInput($('#q_tentative_date').val() || '');
        var stays = [];

        hotels.forEach(function (raw) {
            var d = normalizeHotelData(raw);
            var city = String(d.city || '').trim();
            var name = String(d.name || d.hotel_name || '').trim();
            var mealPlan = String(d.meal_plan || '').trim();
            var nights = parseInt(d.nights, 10);
            if (isNaN(nights) || nights < 0) {
                nights = 0;
            }
            if (d.checkin && d.checkout) {
                var fromDates = hotelNightsBetween(d.checkin, d.checkout);
                if (fromDates != null && fromDates > 0) {
                    nights = fromDates;
                }
            }
            if (!city && !name && !mealPlan && !nights && !d.checkin) {
                return;
            }
            stays.push({
                city: city,
                name: name,
                meal_plan: mealPlan,
                room_type: d.room_type || '',
                nights: nights,
                checkin: d.checkin || '',
                checkout: d.checkout || ''
            });
        });

        if (!stays.length) {
            return byDay;
        }

        // One hotel with city/meal but no nights/dates → cover the trip's overnight nights.
        if (stays.length === 1 && stays[0].nights <= 0 && totalDays > 1) {
            stays[0].nights = Math.max(1, totalDays - 1);
            if (baseDate && !stays[0].checkin) {
                stays[0].checkin = baseDate;
                stays[0].checkout = addHotelDays(baseDate, stays[0].nights);
            }
        }

        stays.sort(function (a, b) {
            if (a.checkin && b.checkin) {
                if (a.checkin < b.checkin) {
                    return -1;
                }
                if (a.checkin > b.checkin) {
                    return 1;
                }
                return 0;
            }
            if (a.checkin) {
                return -1;
            }
            if (b.checkin) {
                return 1;
            }
            return 0;
        });

        var dateMap = {};
        var hasDatedCoverage = false;
        var sequential = [];
        var lastStayWithMeal = null;

        stays.forEach(function (s) {
            if (s.nights <= 0) {
                return;
            }
            var overnight = hotelOvernightLabel(s);
            var n;
            for (n = 0; n < s.nights; n++) {
                sequential.push({
                    overnight: overnight,
                    meal: mealLabelForHotelStayDay(s.meal_plan, s.room_type, n, s.nights)
                });
            }
            if (s.meal_plan) {
                lastStayWithMeal = s;
            }
            if (!s.checkin) {
                return;
            }
            hasDatedCoverage = true;
            for (n = 0; n < s.nights; n++) {
                var overnightIso = addHotelDays(s.checkin, n);
                if (overnightIso) {
                    dateMap[overnightIso] = {
                        overnight: overnight,
                        meal: mealLabelForHotelStayDay(s.meal_plan, s.room_type, n, s.nights)
                    };
                }
            }
            var checkoutIso = s.checkout || addHotelDays(s.checkin, s.nights);
            if (checkoutIso) {
                var checkoutMeal = mealLabelForHotelStayDay(s.meal_plan, s.room_type, s.nights, s.nights);
                if (checkoutMeal) {
                    if (!dateMap[checkoutIso]) {
                        dateMap[checkoutIso] = { overnight: '', meal: checkoutMeal };
                    } else if (!dateMap[checkoutIso].meal) {
                        dateMap[checkoutIso].meal = checkoutMeal;
                    }
                }
            }
        });

        function applySequentialFallback() {
            for (i = 0; i < totalDays && i < sequential.length; i++) {
                byDay[i] = {
                    overnight: sequential[i].overnight || '',
                    meal: sequential[i].meal || ''
                };
            }
            if (sequential.length && sequential.length < totalDays && lastStayWithMeal) {
                var checkoutMealOnly = mealLabelForHotelStayDay(
                    lastStayWithMeal.meal_plan,
                    lastStayWithMeal.room_type,
                    sequential.length,
                    sequential.length
                );
                if (checkoutMealOnly && !byDay[sequential.length].meal) {
                    byDay[sequential.length] = {
                        overnight: '',
                        meal: checkoutMealOnly
                    };
                }
            }
        }

        if (hasDatedCoverage && baseDate) {
            var datedHits = 0;
            for (i = 0; i < totalDays; i++) {
                var dayIso = addHotelDays(baseDate, i);
                if (dayIso && dateMap[dayIso]) {
                    byDay[i] = {
                        overnight: dateMap[dayIso].overnight || '',
                        meal: dateMap[dayIso].meal || ''
                    };
                    datedHits += 1;
                }
            }
            // If hotel dates do not overlap the tour start date, fall back to night order.
            if (datedHits === 0) {
                applySequentialFallback();
            } else {
                // Fill any still-empty early days from sequential only when those slots are blank.
                for (i = 0; i < totalDays && i < sequential.length; i++) {
                    if (!byDay[i].overnight && !byDay[i].meal) {
                        byDay[i] = {
                            overnight: sequential[i].overnight || '',
                            meal: sequential[i].meal || ''
                        };
                    }
                }
            }
            return byDay;
        }

        applySequentialFallback();
        return byDay;
    }

    function syncItineraryMetaFromHotels(options) {
        options = options || {};
        var forceHotelValues = options.force !== false;
        var $cards = $('#qItineraryDays .q-day-card');
        if (!$cards.length) {
            return;
        }
        var byDay = buildItineraryHotelMetaByDay($cards.length);
        var hotelHadAny = byDay.some(function (d) {
            return !!(d && (d.overnight || d.meal));
        });
        $cards.each(function () {
            var $card = $(this);
            var idx = parseInt($card.attr('data-day-index'), 10);
            if (isNaN(idx) || idx < 0) {
                idx = 0;
            }
            var meta = byDay[idx] || { overnight: '', meal: '' };
            var nextOvernight = String(meta.overnight || '').trim();
            var nextMeal = String(meta.meal || '').trim();
            var prevAutoOvernight = String($card.attr('data-q-auto-overnight') || '');
            var prevAutoMeal = String($card.attr('data-q-auto-meal') || '');
            var curOvernight = String($card.find('.q-day-overnight').val() || '').trim();
            var curMeal = String($card.find('.q-day-meal').val() || '').trim();

            // If Hotel Details have no mappable stays, keep existing itinerary values.
            if (hotelHadAny) {
                var allowOvernight = forceHotelValues
                    || !$card.attr('data-q-overnight-manual')
                    || !curOvernight
                    || curOvernight === prevAutoOvernight;
                var allowMeal = forceHotelValues
                    || !$card.attr('data-q-meal-manual')
                    || !curMeal
                    || curMeal === prevAutoMeal;
                if (allowOvernight) {
                    $card.find('.q-day-overnight').val(nextOvernight);
                    $card.attr('data-q-auto-overnight', nextOvernight);
                    if (forceHotelValues) {
                        $card.removeAttr('data-q-overnight-manual');
                    }
                }
                if (allowMeal) {
                    $card.find('.q-day-meal').val(nextMeal);
                    $card.attr('data-q-auto-meal', nextMeal);
                    if (forceHotelValues) {
                        $card.removeAttr('data-q-meal-manual');
                    }
                }
            } else if (!curOvernight && !curMeal) {
                $card.attr('data-q-auto-overnight', '');
                $card.attr('data-q-auto-meal', '');
            }
            syncDayMetaDisplay($card);
            if (!isDayEditorFocused($card)) {
                stripMetaFromDayEditor($card);
            }
        });
        itineraryPreserveSeed = snapshotItinerary();
        scheduleSyncReturnAirfareInclusion();
    }

    function scheduleItineraryMetaFromHotels() {
        clearTimeout(itineraryHotelMetaTimer);
        itineraryHotelMetaTimer = setTimeout(function () {
            syncItineraryMetaFromHotels();
        }, 120);
    }

    function readDayMetaValue($el) {
        var text = ($el.text() || '').replace(/\u00a0/g, ' ').trim();
        if (text === '—' || text === '-' || text === '–') {
            return '';
        }
        return text;
    }

    function commitDayMetaValue($el) {
        if (!$el || !$el.length) {
            return;
        }
        var $card = $el.closest('.q-day-card');
        var $meta = $el.closest('.q-day-meta-card');
        var kind = $meta.attr('data-meta');
        var value = readDayMetaValue($el);
        if (kind === 'meal') {
            $card.find('.q-day-meal').val(value);
            // Keep auto marker different from value so hotel sync can detect a manual override
            // when called with force:false; hotel field edits still force-refresh.
            if (value !== String($card.attr('data-q-auto-meal') || '')) {
                $card.attr('data-q-meal-manual', '1');
            } else {
                $card.removeAttr('data-q-meal-manual');
            }
        } else {
            $card.find('.q-day-overnight').val(value);
            if (value !== String($card.attr('data-q-auto-overnight') || '')) {
                $card.attr('data-q-overnight-manual', '1');
            } else {
                $card.removeAttr('data-q-overnight-manual');
            }
        }
        $el.removeAttr('contenteditable');
        $el.removeClass('is-editing');
        $el.text(value || '—').toggleClass('is-empty', !value);
        itineraryPreserveSeed = snapshotItinerary();
        scheduleSyncReturnAirfareInclusion();
        try {
            saveFormDraftToStorage();
        } catch (e) { /* ignore */ }
    }

    function beginDayMetaEdit($meta) {
        if (!$meta || !$meta.length) {
            return;
        }
        var $el = $meta.find('.q-day-meta-value').first();
        if (!$el.length) {
            return;
        }
        var current = readDayMetaValue($el);
        $el.attr('contenteditable', 'true');
        $el.addClass('is-editing').removeClass('is-empty').text(current);
        $el.trigger('focus');
        try {
            var range = document.createRange();
            range.selectNodeContents($el[0]);
            var sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(range);
        } catch (e) { /* ignore */ }
    }

    function fmtItineraryDayHeading(baseDate, offset, dayNum) {
        var dayLabel = 'Day ' + dayNum;
        if (!baseDate) {
            return dayLabel;
        }
        var iso = normalizeLegacyDateInput(baseDate);
        if (!iso) {
            return dayLabel;
        }
        var d = new Date(iso + 'T00:00:00');
        if (isNaN(d.getTime())) {
            return dayLabel;
        }
        d.setDate(d.getDate() + offset);
        var dd = String(d.getDate()).padStart(2, '0');
        var mm = String(d.getMonth() + 1).padStart(2, '0');
        var yyyy = d.getFullYear();
        return dayLabel + ' | ' + DAY_NAMES[d.getDay()] + ' | ' + dd + '/' + mm + '/' + yyyy;
    }

    function fmtItineraryDayHeadingHtml(baseDate, offset, dayNum) {
        var heading = fmtItineraryDayHeading(baseDate, offset, dayNum);
        return String(heading || '').replace(/^(Day\s+\d+)/i, '<strong class="q-day-head-day">$1</strong>');
    }

    function getItineraryDestinationLabel() {
        return ($('[name=destination]').val() || '').trim();
    }

    var activeItineraryDayIndex = 0;

    function blankItineraryDay() {
        return {
            title: '',
            description: '',
            image: '',
            image_source: '',
            overnight: '',
            meal: '',
            tours: '',
            transfers: ''
        };
    }

    function setNightsFromItineraryDayCount(dayCount) {
        var nights = Math.max(0, (parseInt(dayCount, 10) || 1) - 1);
        suspendItineraryRebuild();
        $('#q_nights').val(String(nights));
        resumeItineraryRebuild();
        if (typeof refreshAiItineraryMeta === 'function') {
            refreshAiItineraryMeta();
        }
    }

    function refreshItineraryDayActions() {
        var $cards = $('#qItineraryDays .q-day-card');
        var canRemove = $cards.length > 1;
        $cards.find('.q-day-remove').toggle(canRemove);
    }

    function showItineraryDay(index, opts) {
        var $cards = $('#qItineraryDays .q-day-card');
        if (!$cards.length) {
            return;
        }
        opts = opts || {};
        index = parseInt(index, 10);
        if (isNaN(index) || index < 0) {
            index = 0;
        }
        if (index >= $cards.length) {
            index = $cards.length - 1;
        }
        activeItineraryDayIndex = index;
        $cards.each(function (i) {
            var $c = $(this);
            $c.toggleClass('is-active', i === index);
            $c.attr('aria-hidden', 'false');
        });
        refreshItineraryDayActions();
        if ($('#qSectionBody4').is(':visible')) {
            initItineraryEditors();
        }
        if (opts.scroll) {
            var $target = $cards.eq(index);
            if ($target.length && $target[0].scrollIntoView) {
                $target[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }
    }

    function initItineraryEditors() {
        $('#qItineraryDays .q-day-card').each(function () {
            var $card = $(this);
            $card.attr('aria-hidden', 'false');
            var editorId = $card.attr('data-editor-id');
            if (editorId) {
                initQuotationSummernote($('#' + editorId), 160, itineraryDaySummernoteToolbar());
                updateDayCharCount($card);
            }
        });
        refreshItineraryDayActions();
    }

    function insertItineraryDayAfter(index) {
        var days = snapshotItinerary();
        if (!days.length) {
            days = [blankItineraryDay()];
            index = -1;
        }
        index = parseInt(index, 10);
        if (isNaN(index) || index < 0) {
            index = days.length - 1;
        }
        days.splice(index + 1, 0, blankItineraryDay());
        activeItineraryDayIndex = index + 1;
        setNightsFromItineraryDayCount(days.length);
        rebuildItinerary(days);
        window.setTimeout(function () {
            showItineraryDay(index + 1, { scroll: true });
        }, 80);
    }

    function removeItineraryDay(index) {
        var days = snapshotItinerary();
        if (days.length <= 1) {
            return;
        }
        index = parseInt(index, 10);
        if (isNaN(index) || index < 0 || index >= days.length) {
            return;
        }
        days.splice(index, 1);
        activeItineraryDayIndex = Math.min(index, days.length - 1);
        setNightsFromItineraryDayCount(days.length);
        rebuildItinerary(days);
    }

    function collectItineraryMeta() {
        ensureItinerarySupplierRows();
        var suppliers = [];
        $('#qItinerarySupplierRows .q-itin-supplier-row').each(function () {
            var $row = $(this);
            var $sel = $row.find('.q-itin-supplier');
            var supplierVal = String($sel.val() || '').trim();
            if (supplierVal === '__create__') {
                supplierVal = '';
            }
            var supplierId = parseInt(supplierVal, 10) || 0;
            var supplierName = $.trim($sel.find('option:selected').attr('data-name') || $sel.find('option:selected').text() || '');
            if (!supplierId || supplierName.indexOf('Create new') === 0 || supplierName === 'Select supplier' || supplierName === 'Select') {
                supplierName = '';
                supplierId = 0;
            }
            var rateRaw = $.trim($row.find('.q-itin-rate').val() || '');
            var rate = rateRaw;
            if (rateRaw !== '') {
                var n = parseFloat(rateRaw);
                rate = isNaN(n) ? '' : String(Math.round(n));
            }
            if (!supplierId && rate === '') {
                return;
            }
            suppliers.push({
                supplier_id: supplierId > 0 ? supplierId : '',
                supplier: supplierName,
                rate: rate
            });
        });

        // Legacy single fields = first entry (keeps older readers working).
        var first = suppliers.length ? suppliers[0] : { supplier_id: '', supplier: '', rate: '' };
        return {
            rate: first.rate || '',
            supplier_id: first.supplier_id || '',
            supplier: first.supplier || '',
            suppliers: suppliers
        };
    }

    function normalizeItinerarySupplierEntries(meta) {
        meta = meta || {};
        var list = [];
        if (Array.isArray(meta.suppliers) && meta.suppliers.length) {
            meta.suppliers.forEach(function (item) {
                if (!item) {
                    return;
                }
                var supplierId = String(item.supplier_id || '').trim();
                var supplierName = String(item.supplier || item.supplier_name || '').trim();
                var rate = item.rate !== undefined && item.rate !== '' ? item.rate : '';
                if (rate !== '' && rate != null) {
                    var n = parseFloat(rate);
                    rate = isNaN(n) ? '' : String(Math.round(n));
                } else {
                    rate = '';
                }
                if (!supplierId && !supplierName && rate === '') {
                    return;
                }
                list.push({
                    supplier_id: supplierId,
                    supplier: supplierName,
                    rate: rate
                });
            });
        }
        if (!list.length) {
            var legacyId = String(meta.supplier_id || '').trim();
            var legacyName = String(meta.supplier || meta.supplier_name || '').trim();
            var legacyRate = meta.rate !== undefined && meta.rate !== '' ? meta.rate : (meta.amount || '');
            if (legacyRate !== '' && legacyRate != null) {
                var ln = parseFloat(legacyRate);
                legacyRate = isNaN(ln) ? '' : String(Math.round(ln));
            } else {
                legacyRate = '';
            }
            if (legacyId || legacyName || legacyRate !== '') {
                list.push({
                    supplier_id: legacyId,
                    supplier: legacyName,
                    rate: legacyRate
                });
            }
        }
        if (!list.length) {
            list.push({ supplier_id: '', supplier: '', rate: '' });
        }
        return list;
    }

    function applyItineraryMeta(meta) {
        meta = meta || {};
        var entries = normalizeItinerarySupplierEntries(meta);
        var $wrap = $('#qItinerarySupplierRows');
        if (!$wrap.length) {
            return;
        }
        $wrap.find('.q-itin-supplier').each(function () {
            qDestroySupplierSelect2($(this));
        });
        $wrap.empty();
        entries.forEach(function (entry) {
            if (entry.supplier_id) {
                upsertHotelSupplierInList(parseInt(entry.supplier_id, 10) || 0, entry.supplier || ('Supplier #' + entry.supplier_id));
            }
            addItinerarySupplierRow(entry);
        });
        refreshItinerarySupplierRemoveState();
    }

    function snapshotItinerary() {
        $('#qItineraryDays .q-day-textarea').each(function () {
            var $ta = $(this);
            if ($.fn.summernote && $ta.data('summernote')) {
                try {
                    $ta.val($ta.summernote('code'));
                } catch (e) { /* ignore */ }
            }
        });

        var data = [];
        $('#qItineraryDays .q-day-card').each(function () {
            var $c = $(this);
            var html = readSummernoteHtml($c.find('.q-day-textarea'));
            var imageVal = $c.find('.q-day-image').val() || '';
            if (!imageVal) {
                var previewSrc = $c.find('.q-img-preview').attr('src') || '';
                if (previewSrc && previewSrc.indexOf('data:') !== 0) {
                    var adminBase = ADMIN_BASE.replace(/\/+$/, '');
                    if (previewSrc.indexOf(adminBase) === 0) {
                        imageVal = previewSrc.substring(adminBase.length).replace(/^\/+/, '');
                    } else if (previewSrc.indexOf('uploads/quotations/') >= 0) {
                        imageVal = previewSrc.substring(previewSrc.indexOf('uploads/quotations/'));
                    }
                }
            }
            var overnightVal = ($c.find('.q-day-overnight').val() || '').trim();
            var mealVal = ($c.find('.q-day-meal').val() || '').trim();
            // Legacy: pull Meal / Overnight out of description if still embedded
            if (!overnightVal || !mealVal) {
                var parsedMeta = parseDayMetaFromDescription(html);
                overnightVal = overnightVal || parsedMeta.overnight;
                mealVal = mealVal || parsedMeta.meal;
                $c.find('.q-day-overnight').val(overnightVal);
                $c.find('.q-day-meal').val(mealVal);
            }
            html = stripDayMetaFromDescription(html);
            var imageSource = classifyItineraryImageSource(imageVal, $c.attr('data-image-source') || '');
            data.push({
                title: $c.find('.q-day-title').val() || '',
                description: html,
                image: imageVal,
                image_source: imageSource,
                overnight: overnightVal,
                meal: mealVal,
                tours: normalizeDayServiceMode($c.find('.q-day-tours').val()),
                transfers: normalizeDayServiceMode($c.find('.q-day-transfers').val())
            });
        });
        itineraryPreserveSeed = normalizeItineraryList(data);
        return data;
    }

    function dayServiceDropdownHtml(kind, label, selected) {
        selected = normalizeDayServiceMode(selected);
        var selLabel = dayServiceModeLabel(selected);
        var btnText = selLabel ? (label + ' · ' + selLabel) : label;
        var isSet = selected ? ' is-set' : '';
        return '' +
            '<div class="dropdown q-day-svc-dd" data-svc="' + esc(kind) + '">' +
            '<button type="button" class="btn q-day-svc-btn' + isSet + '" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" title="' + esc(label) + '">' +
            '<span class="q-day-svc-btn-label">' + esc(btnText) + '</span>' +
            '<i class="fas fa-chevron-down q-day-svc-caret" aria-hidden="true"></i>' +
            '</button>' +
            '<div class="dropdown-menu dropdown-menu-right q-day-svc-menu">' +
            '<a class="dropdown-item q-day-svc-option' + (selected === 'private' ? ' active' : '') + '" href="#" data-svc-value="private">' +
            '<i class="fas fa-check q-day-svc-check" aria-hidden="true"></i>Private</a>' +
            '<a class="dropdown-item q-day-svc-option' + (selected === 'sic' ? ' active' : '') + '" href="#" data-svc-value="sic">' +
            '<i class="fas fa-check q-day-svc-check" aria-hidden="true"></i>SIC <span class="q-day-svc-option-sub">(Seat in Coach)</span></a>' +
            '</div></div>';
    }

    function syncDayServiceControl($card, kind) {
        if (!$card || !$card.length) {
            return;
        }
        var $input = $card.find('.q-day-' + kind);
        var val = normalizeDayServiceMode($input.val());
        $input.val(val);
        var label = kind === 'transfers' ? 'Transfers' : 'Tours';
        var selLabel = dayServiceModeLabel(val);
        var $dd = $card.find('.q-day-svc-dd[data-svc="' + kind + '"]');
        var $btn = $dd.find('.q-day-svc-btn');
        $btn.toggleClass('is-set', !!val);
        $btn.find('.q-day-svc-btn-label').text(selLabel ? (label + ' · ' + selLabel) : label);
        $dd.find('.q-day-svc-option').each(function () {
            var optVal = String($(this).attr('data-svc-value') || '');
            $(this).toggleClass('active', optVal === val);
        });
    }

    function syncDayServiceControls($card) {
        syncDayServiceControl($card, 'tours');
        syncDayServiceControl($card, 'transfers');
    }

    function rebuildItinerary(preserve) {
        var baseDate = $('#q_tentative_date').val();
        var nights = parseInt($('#q_nights').val(), 10);
        if (isNaN(nights) || nights < 0) nights = 0;
        var totalDays = nights + 1;
        if (Array.isArray(preserve) && preserve.length > totalDays) {
            totalDays = preserve.length;
        }

        var existing;
        if (Array.isArray(preserve)) {
            existing = normalizeItineraryList(preserve);
            itineraryPreserveSeed = existing.slice();
        } else {
            existing = snapshotItinerary();
            if (itineraryPreserveSeed.length) {
                existing = mergeItineraryPreserve(existing, itineraryPreserveSeed);
            }
        }
        destroyItineraryEditors();
        $('#qItineraryDays').empty();
        itineraryEditorIds = [];

        var $wrap = $('#qItineraryDays');
        var rebuildToken = Date.now();
        var destLabel = getItineraryDestinationLabel();
        var preferredActive = activeItineraryDayIndex;
        for (var i = 0; i < totalDays; i++) {
            var editorId = 'q_itin_day_' + rebuildToken + '_' + i;
            itineraryEditorIds.push(editorId);
            var prev = normalizeItineraryDay(existing[i] || {});
            var descClean = stripDayMetaFromDescription(prev.description || '');
            var parsedFromDesc = parseDayMetaFromDescription(prev.description || '');
            // Placeholder until hotel sync overwrites — never invent destination/city defaults.
            var overnightVal = prev.overnight || parsedFromDesc.overnight || '';
            var mealVal = prev.meal || parsedFromDesc.meal || '';
            var headingHtml = fmtItineraryDayHeadingHtml(baseDate, i, i + 1);
            var imgVal = prev.image || '';
            var imgSource = classifyItineraryImageSource(imgVal, prev.image_source || '');
            var imgCountLabel = imgVal ? '1 Image' : '0 Image';
            var dayMenuItems = '<a class="dropdown-item q-view-full-itinerary" href="#"><i class="fas fa-list-ul mr-2"></i>View full itinerary</a>' +
                '<a class="dropdown-item q-day-add-after" href="#"><i class="fas fa-plus mr-2"></i>Add day after this</a>' +
                '<a class="dropdown-item text-danger q-day-remove" href="#"><i class="fas fa-trash-alt mr-2"></i>Remove this day</a>' +
                '<div class="dropdown-divider"></div>';
            for (var m = 0; m < totalDays; m++) {
                dayMenuItems += '<a class="dropdown-item q-day-jump" href="#" data-day-index="' + m + '">Day ' + (m + 1) + '</a>';
            }
            var toursVal = prev.tours || '';
            var transfersVal = prev.transfers || '';
            var $card = $(
                '<div class="q-day-card" data-day-index="' + i + '" data-editor-id="' + editorId + '" data-image-source="' + esc(imgSource) + '" aria-hidden="false">' +
                '<div class="q-day-toolbar">' +
                '<div class="q-day-toolbar-left">' +
                '<span class="q-day-calendar-icon" aria-hidden="true"><i class="fas fa-calendar-alt"></i></span>' +
                '<div class="q-day-toolbar-text">' +
                '<div class="q-day-head-label"></div>' +
                '<div class="q-day-head-sub"></div>' +
                '</div>' +
                '</div>' +
                '<div class="q-day-toolbar-right">' +
                '<button type="button" class="btn q-day-add-btn" title="Add a day after this one"><i class="fas fa-plus"></i><span>Add Day</span></button>' +
                '<button type="button" class="btn q-day-nav-btn q-view-full-itinerary" title="View full itinerary" aria-label="View full itinerary"><i class="fas fa-eye"></i></button>' +
                '<div class="dropdown q-day-more-wrap">' +
                '<button type="button" class="btn q-day-more-btn" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" title="More">' +
                '<i class="fas fa-ellipsis-v"></i></button>' +
                '<div class="dropdown-menu dropdown-menu-right">' + dayMenuItems + '</div>' +
                '</div>' +
                '</div>' +
                '</div>' +
                '<div class="q-day-body">' +
                '<div class="q-day-main-grid">' +
                '<div class="q-day-content-col">' +
                '<div class="q-day-title-row">' +
                '<div class="q-floating-field">' +
                '<label class="q-floating-label">Title <span class="text-danger">*</span></label>' +
                '<input type="text" class="form-control q-day-title" placeholder="Day title" required>' +
                '</div>' +
                dayServiceDropdownHtml('tours', 'Tours', toursVal) +
                dayServiceDropdownHtml('transfers', 'Transfers', transfersVal) +
                '</div>' +
                '<div class="q-day-editor-wrap">' +
                '<textarea class="form-control q-day-textarea"></textarea>' +
                '<div class="q-day-editor-footer">' +
                dayMetaFieldsHtml() +
                '<div class="q-day-char-count">0 / 2000</div>' +
                '</div>' +
                '</div>' +
                '</div>' +
                '<div class="q-day-image-panel">' +
                '<div class="q-day-image-hd">' +
                '<div class="q-day-image-hd-left"><i class="fas fa-image"></i><span>Destination Image</span></div>' +
                '<span class="q-day-image-count">' + esc(imgCountLabel) + '</span>' +
                '</div>' +
                '<div class="q-img-preview-wrap">' +
                '<img class="q-img-preview" alt="Day image preview">' +
                '<div class="q-day-image-overlay">' +
                '<div class="q-img-preview-empty text-muted small">No image selected</div>' +
                '<div class="q-day-image-actions">' +
                '<button type="button" class="btn q-day-img-btn q-choose-image"><i class="fas fa-upload mr-1"></i>Upload</button>' +
                '<button type="button" class="btn q-day-img-btn q-search-day-image"><i class="fas fa-search mr-1"></i>Search Online</button>' +
                '<button type="button" class="btn q-day-img-btn q-day-img-remove q-clear-day-image"><i class="fas fa-trash-alt mr-1"></i>Remove</button>' +
                '</div>' +
                '</div>' +
                '</div>' +
                '</div>' +
                '</div>' +
                '<input type="hidden" class="q-day-overnight">' +
                '<input type="hidden" class="q-day-meal">' +
                '<input type="hidden" class="q-day-image">' +
                '<input type="hidden" class="q-day-tours" value="' + esc(toursVal) + '">' +
                '<input type="hidden" class="q-day-transfers" value="' + esc(transfersVal) + '">' +
                '</div></div>'
            );
            $card.find('.q-day-head-label').html(headingHtml);
            $card.find('.q-day-head-sub').text(destLabel || 'Destination');
            $card.find('.q-day-title').val(prev.title || '');
            $card.find('.q-day-textarea').attr('id', editorId).val(descClean || '');
            $card.find('.q-day-overnight').val(overnightVal);
            $card.find('.q-day-meal').val(mealVal);
            $card.find('.q-day-image').val(imgVal);
            $card.attr('data-image-source', imgSource || '');
            $card.find('.q-day-tours').val(toursVal);
            $card.find('.q-day-transfers').val(transfersVal);
            syncDayMetaDisplay($card);
            syncDayServiceControls($card);
            updateDayImagePreview($card, imgVal);
            $wrap.append($card);
        }

        // First/last day static arrival/departure defaults (skips manual images).
        applyStaticItineraryEndpointImages();

        rebuildItinerarySeq += 1;
        var seq = rebuildItinerarySeq;
        if (preferredActive >= totalDays) {
            preferredActive = Math.max(0, totalDays - 1);
        }
        showItineraryDay(preferredActive, { scroll: false });
        syncItineraryMetaFromHotels();
        window.setTimeout(function () {
            if (seq !== rebuildItinerarySeq) {
                return;
            }
            if ($('#qSectionBody4').is(':visible')) {
                initItineraryEditors();
            }
            scheduleSyncReturnAirfareInclusion();
        }, 50);
    }

    function scheduleItineraryRebuild() {
        if (itineraryRebuildSuspended > 0) {
            return;
        }
        clearTimeout(nightsRebuildTimer);
        nightsRebuildTimer = setTimeout(function () {
            rebuildItinerary();
        }, 200);
    }

    function setRichEditorValue(id, html) {
        var $ta = $('#' + id);
        if (!$ta.length || html === undefined || html === null || html === '') {
            return;
        }
        if ($.fn.summernote && $ta.data('summernote')) {
            $ta.summernote('code', html);
        } else {
            $ta.val(html);
        }
    }

    function loadTermsFromMaster(fields) {
        var master = (typeof QUOTATION_TERMS_MASTER === 'object' && QUOTATION_TERMS_MASTER) ? QUOTATION_TERMS_MASTER : {};
        var list = Array.isArray(fields) && fields.length ? fields : richEditors;
        list.forEach(function (field) {
            var html = master[field] || '';
            var $ta = $('#qed_' + field);
            if (!$ta.length) {
                return;
            }
            if ($.fn.summernote && $ta.data('summernote')) {
                $ta.summernote('code', html);
            } else {
                $ta.val(html);
            }
        });
    }

    function plainTextToHtml(text) {
        text = (text || '').toString();
        if (text.indexOf('<') >= 0) {
            return text;
        }
        return text.replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n').map(function (line) {
            return esc(line);
        }).join('<br>');
    }

    function applyPackageItinerary(pkg) {
        if (!pkg) {
            return;
        }

        var nights = parseInt(pkg.duration_nights, 10);
        if (isNaN(nights) || nights < 0) {
            nights = 0;
        }
        if (Array.isArray(pkg.itinerary) && pkg.itinerary.length > 1) {
            nights = Math.max(nights, pkg.itinerary.length - 1);
        }
        if (nights > 0) {
            $('#q_nights').val(nights);
        }

        if (pkg.destination && !($('[name=destination]').val() || '').trim()) {
            $('[name=destination]').val(pkg.destination);
        }

        if (parseFloat(pkg.sale_price) > 0 && getItineraryLandTotal() <= 0 && rawNumber('.q-cost[data-key="land"]') <= 0) {
            $('.q-cost[data-key="land"]').val(String(Math.round(parseFloat(pkg.sale_price))));
        }

        if (pkg.inclusion && !readSummernoteHtml($('#qed_inclusion')).trim()) {
            setRichEditorValue('qed_inclusion', plainTextToHtml(pkg.inclusion));
        }
        if (pkg.exclusion && !readSummernoteHtml($('#qed_exclusion')).trim()) {
            setRichEditorValue('qed_exclusion', plainTextToHtml(pkg.exclusion));
        }

        $('#q_without_itinerary').prop('checked', false);
        syncTourCostOptUiFromMasters();
        rebuildItinerary(pkg.itinerary || []);
        recalcCosts();

        expandWizardSection(4);
        window.setTimeout(initItineraryEditors, 120);

        showItineraryLoadedPopup(pkg.title || pkg.label || 'Package');
    }

    function showItineraryLoadedPopup(packageTitle) {
        var title = String(packageTitle || 'Package').trim() || 'Package';
        $('#qItineraryLoadedMsg').html(
            'Itinerary loaded from package <strong>' + esc(title) + '</strong>.'
        );
        var $modal = $('#qItineraryLoadedModal');
        if (!$modal.length) {
            $('#qAlert').html(
                '<div class="alert alert-success">Itinerary loaded from package <strong>' + esc(title) + '</strong>.</div>'
            );
            return;
        }
        $modal.modal('show');
        window.clearTimeout(showItineraryLoadedPopup._timer);
        showItineraryLoadedPopup._timer = window.setTimeout(function () {
            if ($modal.hasClass('show')) {
                $modal.modal('hide');
            }
        }, 3500);
    }

    /* ------------------------------------------------------------------ */
    /* Package itinerary suggest                                           */
    /* ------------------------------------------------------------------ */
    var packageLookupTimer = null;
    var packageLookupSeq = 0;
    var packageLookupCache = {};
    var selectedPackageForItinerary = null;

    function hideAllPackageMenus() {
        $('.js-q-package-menu').hide().empty();
    }

    function formatPackageUpdated(raw) {
        if (!raw) {
            return '';
        }
        if (typeof moment === 'function') {
            var m = moment(raw);
            if (m.isValid()) {
                return m.format('DD MMM YYYY');
            }
        }
        var d = new Date(raw);
        if (isNaN(d.getTime())) {
            return '';
        }
        var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        return String(d.getDate()).padStart(2, '0') + ' ' + months[d.getMonth()] + ' ' + d.getFullYear();
    }

    function packageDurationLabel(pkg) {
        var nights = Math.max(0, parseInt(pkg.duration_nights, 10) || 0);
        var days = Math.max(0, parseInt(pkg.duration_days, 10) || 0);
        if (days <= 0 && nights > 0) {
            days = nights + 1;
        }
        if (nights <= 0 && days <= 0) {
            return '';
        }
        return nights + 'N / ' + Math.max(1, days) + 'D';
    }

    function packageTierLabel(pkg) {
        return (pkg.category || pkg.tier || pkg.status || '').toString().trim();
    }

    function updateSelectedPackageCard(pkg) {
        selectedPackageForItinerary = pkg || null;
        var $empty = $('#qSelectedPackageEmpty');
        var $filled = $('#qSelectedPackageFilled');
        var $btn = $('#qApplyPackageItinerary');
        if (!pkg || !pkg.id) {
            $empty.css('display', 'flex');
            $filled.hide();
            $btn.prop('disabled', true);
            return;
        }
        $empty.hide();
        $filled.css('display', 'flex');
        $('#qSelectedPackageTitle').text(pkg.title || pkg.label || 'Package');
        var metaHtml = '';
        if (pkg.destination) {
            metaHtml += '<span><i class="fas fa-map-marker-alt"></i> ' + esc(pkg.destination) + '</span>';
        }
        var dur = packageDurationLabel(pkg);
        if (dur) {
            var nights = Math.max(0, parseInt(pkg.duration_nights, 10) || 0);
            var days = Math.max(0, parseInt(pkg.duration_days, 10) || 0);
            if (days <= 0 && nights > 0) {
                days = nights + 1;
            }
            metaHtml += '<span><i class="fas fa-moon"></i> ' + esc(nights + ' Nights / ' + Math.max(1, days) + ' Days') + '</span>';
        }
        var tier = packageTierLabel(pkg);
        if (tier) {
            metaHtml += '<span><i class="fas fa-tag"></i> ' + esc(tier) + '</span>';
        }
        $('#qSelectedPackageMeta').html(metaHtml);
        var updated = formatPackageUpdated(pkg.updated_at);
        $('#qSelectedPackageUpdated').html(
            updated
                ? '<i class="far fa-clock" aria-hidden="true"></i> Last Updated: ' + esc(updated)
                : ''
        );
        var img = String(pkg.featured_image || pkg.image || '').trim();
        var $img = $('#qSelectedPackageImage');
        var $fallback = $('#qSelectedPackageImageFallback');
        if (img) {
            $img.attr('src', absUrl(img)).show();
            $fallback.hide();
        } else {
            $img.attr('src', '').hide();
            $fallback.show();
        }
        $btn.prop('disabled', false);
    }

    function renderPackageMenu($menu, items, query) {
        $menu.empty();
        if (!items || !items.length) {
            $menu.append('<div class="q-itin-pkg-empty">No packages found' + (query ? ' for "' + esc(query) + '"' : '') + '</div>');
        } else {
            items.forEach(function (item) {
                var $btn = $('<button type="button" class="q-itin-pkg-item"></button>');
                $btn.append('<i class="fas fa-map-marker-alt q-itin-pkg-item-pin" aria-hidden="true"></i>');
                var $text = $('<span class="q-itin-pkg-item-text"></span>');
                $text.append($('<span class="q-itin-pkg-item-title"></span>').text(item.label || item.title || 'Package'));
                var dayTitles = Array.isArray(item.day_titles) ? item.day_titles : [];
                if (dayTitles.length) {
                    var dayLine = dayTitles.map(function (t, i) {
                        return 'Day ' + (i + 1) + ': ' + String(t || '').trim();
                    }).filter(Boolean).join(' · ');
                    if (dayLine) {
                        $text.append($('<span class="q-itin-pkg-item-days"></span>').text(dayLine));
                    }
                }
                $btn.append($text);
                $btn.data('package', item);
                if (selectedPackageForItinerary && selectedPackageForItinerary.id === item.id) {
                    $btn.addClass('is-active');
                }
                $menu.append($btn);
            });
        }
        $menu.show();
    }

    function syncPackageSearchClearBtn() {
        var val = ($('.js-q-package-search').first().val() || '').trim();
        $('#qItinPkgSearchClear').toggle(!!val);
    }

    function searchPackagesForQuotation(query, callback) {
        var q = (query || '').trim();
        var cacheKey = q || '__all__';
        if (packageLookupCache[cacheKey]) {
            callback(packageLookupCache[cacheKey]);
            return;
        }
        var seq = ++packageLookupSeq;
        $.getJSON(absUrl('crm/ajax/search_packages_for_quotation.php'), { q: q, limit: 12 })
            .done(function (res) {
                if (seq !== packageLookupSeq) {
                    return;
                }
                var items = (res && res.success && Array.isArray(res.data)) ? res.data : [];
                packageLookupCache[cacheKey] = items;
                callback(items);
            })
            .fail(function () {
                if (seq !== packageLookupSeq) {
                    return;
                }
                callback([]);
            });
    }

    function filterAndRenderPackageMenu($menu, query) {
        searchPackagesForQuotation(query, function (items) {
            renderPackageMenu($menu, items, query);
        });
    }

    function initPackageSuggest() {
        $(document).on('input focus', '.js-q-package-search', function () {
            var $input = $(this);
            var $menu = $input.closest('.q-itin-search-primary, .q-itin-pkg-search-wrap, .q-lead-combobox').find('.js-q-package-menu');
            if (!$menu.length) {
                $menu = $input.closest('.q-itin-pkg-search-card').find('.js-q-package-menu');
            }
            var query = ($input.val() || '').trim();
            syncPackageSearchClearBtn();

            hideAllPackageMenus();
            clearTimeout(packageLookupTimer);
            packageLookupTimer = setTimeout(function () {
                filterAndRenderPackageMenu($menu, query);
            }, 220);
        });

        $(document).on('click', '#qItinPkgSearchClear', function (e) {
            e.preventDefault();
            var $input = $('.js-q-package-search').first();
            $input.val('').trigger('focus');
            syncPackageSearchClearBtn();
            hideAllPackageMenus();
        });

        $(document).on('click', '.js-q-package-menu .q-itin-pkg-item, .js-q-package-menu .q-lead-item', function () {
            var pkg = $(this).data('package');
            if (!pkg) {
                return;
            }
            var label = pkg.label || pkg.title || '';
            $('.js-q-package-search').val(label);
            syncPackageSearchClearBtn();
            hideAllPackageMenus();
            updateSelectedPackageCard(pkg);
            $(this).closest('.js-q-package-menu').find('.q-itin-pkg-item').removeClass('is-active');
            $(this).addClass('is-active');
        });

        $(document).on('click', '#qClearSelectedPackage', function (e) {
            e.preventDefault();
            updateSelectedPackageCard(null);
            $('.q-itin-pkg-menu .q-itin-pkg-item').removeClass('is-active');
        });

        $(document).on('click', function (e) {
            if ($(e.target).closest('.q-itin-search-primary, .q-itin-pkg-search-wrap, .q-lead-combobox').length) {
                return;
            }
            hideAllPackageMenus();
        });

        $('#qApplyPackageItinerary').on('click', function () {
            if (!selectedPackageForItinerary || !selectedPackageForItinerary.id) {
                alert('Please select a package first.');
                return;
            }

            var existing = snapshotItinerary();
            var hasContent = existing.some(function (day) {
                return ((day.title || '').trim() !== '') || ((day.description || '').replace(/<[^>]*>/g, '').trim() !== '');
            });
            if (hasContent && !window.confirm('Replace the current itinerary with the selected package itinerary?')) {
                return;
            }

            var $btn = $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i>Loading...');
            $.getJSON(absUrl('crm/ajax/get_package_for_quotation.php'), { id: selectedPackageForItinerary.id })
                .done(function (res) {
                    if (res && res.success && res.package) {
                        applyPackageItinerary(res.package);
                    } else {
                        alert((res && res.message) || 'Could not load package itinerary.');
                    }
                })
                .fail(function () {
                    alert('Could not load package itinerary.');
                })
                .always(function () {
                    $btn.prop('disabled', !selectedPackageForItinerary).html('<i class="fas fa-sign-in-alt mr-1"></i> Load Itinerary');
                });
        });
    }

    /* ------------------------------------------------------------------ */
    /* AI itinerary suggest                                                */
    /* ------------------------------------------------------------------ */
    function getAiItineraryTotalDays() {
        var nights = parseInt($('#q_nights').val(), 10);
        if (isNaN(nights) || nights < 0) {
            nights = 0;
        }
        return nights > 0 ? (nights + 1) : 0;
    }

    function refreshAiItineraryMeta() {
        var $meta = $('#qAiItineraryMeta');
        if (!$meta.length) {
            return;
        }
        var dest = ($('[name=destination]').val() || '').trim();
        var nights = parseInt($('#q_nights').val(), 10);
        if (isNaN(nights) || nights < 0) {
            nights = 0;
        }
        var adults = parseInt($('#q_adults').val(), 10) || 1;
        var children = parseInt($('#q_children').val(), 10) || 0;
        var days = nights + 1;
        var chips = [];

        if (dest) {
            chips.push('<span class="q-ai-chip"><i class="fas fa-map-marker-alt"></i>' + esc(dest) + '</span>');
        } else {
            chips.push('<span class="q-ai-chip is-warn"><i class="fas fa-exclamation-circle"></i>Set destination</span>');
        }
        if (nights >= 1) {
            chips.push('<span class="q-ai-chip"><i class="far fa-calendar-alt"></i>' + days + ' day' + (days !== 1 ? 's' : '') + ' / ' + nights + ' night' + (nights !== 1 ? 's' : '') + '</span>');
        } else {
            chips.push('<span class="q-ai-chip is-warn"><i class="fas fa-exclamation-circle"></i>Set nights</span>');
        }
        chips.push('<span class="q-ai-chip"><i class="fas fa-users"></i>' + adults + ' adult' + (adults !== 1 ? 's' : '') +
            (children > 0 ? ', ' + children + ' child' + (children !== 1 ? 'ren' : '') : '') + '</span>');

        $meta.html(chips.join(''));
    }

    function renderAiItineraryDayHeadingFields() {
        var $wrap = $('#qAiItineraryDayFields');
        if (!$wrap.length) {
            return;
        }
        var totalDays = getAiItineraryTotalDays();
        var existing = [];
        try {
            existing = snapshotItinerary() || [];
        } catch (eSnap) {
            existing = [];
        }
        var prevValues = {};
        $wrap.find('.js-ai-itin-day-heading').each(function () {
            var idx = parseInt($(this).attr('data-day-index'), 10);
            if (!isNaN(idx)) {
                prevValues[idx] = String($(this).val() || '');
            }
        });

        if (totalDays < 1) {
            $wrap.html('<p class="q-ai-itin-day-empty">Set No of Nights on Guest &amp; Tour to load day heading fields.</p>');
            return;
        }

        var html = '';
        var i;
        for (i = 0; i < totalDays; i++) {
            var dayNo = i + 1;
            var value = '';
            if (Object.prototype.hasOwnProperty.call(prevValues, i) && String(prevValues[i] || '').trim() !== '') {
                value = String(prevValues[i] || '');
            } else if (existing[i] && existing[i].title) {
                value = String(existing[i].title || '');
            }
            html += '<div class="q-ai-itin-day-row">'
                + '<label for="qAiItinDayHeading' + dayNo + '">Day ' + dayNo + ' Heading</label>'
                + '<input type="text" class="form-control js-ai-itin-day-heading" id="qAiItinDayHeading' + dayNo + '"'
                + ' data-day-index="' + i + '" maxlength="120"'
                + ' placeholder="e.g. Arrival in destination / Local sightseeing"'
                + ' value="' + esc(value) + '">'
                + '</div>';
        }
        $wrap.html(html);
    }

    function collectAiItineraryDayHeadings() {
        var totalDays = getAiItineraryTotalDays();
        var headings = [];
        var i;
        for (i = 0; i < totalDays; i++) {
            var $input = $('#qAiItineraryDayFields .js-ai-itin-day-heading[data-day-index="' + i + '"]');
            headings.push($input.length ? String($input.val() || '').trim() : '');
        }
        return headings;
    }

    function resetAiItineraryModalUi() {
        $('#qAiItinError, #qAiItinSuccess').addClass('d-none').text('');
        if (!aiItineraryGenerateInFlight) {
            $('#qAiItinGenerate').prop('disabled', false).html('<i class="fas fa-bolt mr-1"></i> Generate Itinerary');
        }
    }

    function openAiItineraryModal() {
        refreshAiItineraryMeta();
        renderAiItineraryDayHeadingFields();
        $('#qAiItineraryNotes').val('');
        resetAiItineraryModalUi();
        $('#qAiItineraryModal').modal('show');
        window.setTimeout(function () {
            var $first = $('#qAiItineraryDayFields .js-ai-itin-day-heading').first();
            if ($first.length) {
                $first.trigger('focus');
            } else {
                $('#qAiItineraryNotes').trigger('focus');
            }
        }, 350);
    }

    function mergeAIItineraryPreserveManual(aiDays, existingDays, dayHeadings) {
        aiDays = Array.isArray(aiDays) ? aiDays : [];
        existingDays = Array.isArray(existingDays) ? existingDays : [];
        dayHeadings = Array.isArray(dayHeadings) ? dayHeadings : [];
        // Prefer existing day count so AI does not invent extra days.
        var targetLen = existingDays.length > 0 ? existingDays.length : aiDays.length;
        if (targetLen < 1) {
            targetLen = aiDays.length;
        }
        if (dayHeadings.length > targetLen) {
            targetLen = dayHeadings.length;
        }
        var out = [];
        var i;
        for (i = 0; i < targetLen; i++) {
            var ai = normalizeItineraryDay(aiDays[i] || {});
            var prev = normalizeItineraryDay(existingDays[i] || {});
            var heading = String(dayHeadings[i] || '').trim();
            out.push({
                // Prefer modal headings; never invent a new title when the user provided one.
                title: heading || prev.title || String(ai.title || '').trim() || '',
                description: stripDayMetaFromDescription(ai.description || '') || prev.description || '',
                // Keep manually configured media / stay / service choices.
                // Do not take AI images for first/last — static defaults are applied after rebuild.
                image: prev.image || '',
                image_source: prev.image_source || '',
                overnight: prev.overnight || '',
                meal: prev.meal || '',
                tours: prev.tours || '',
                transfers: prev.transfers || ''
            });
        }
        return out;
    }

    function applyAIItinerary(itinerary, info) {
        if (!Array.isArray(itinerary) || !itinerary.length) {
            $('#qAiItinError').removeClass('d-none').text('No itinerary days were returned.');
            return;
        }

        var existing = snapshotItinerary();
        var headings = (info && Array.isArray(info.day_headings))
            ? info.day_headings
            : collectAiItineraryDayHeadings();
        var merged = mergeAIItineraryPreserveManual(itinerary, existing, headings);

        $('#q_without_itinerary').prop('checked', false);
        syncTourCostOptUiFromMasters();
        rebuildItinerary(merged);
        scheduleItineraryMetaFromHotels();
        recalcCosts();

        window.setTimeout(function () {
            initItineraryEditors();
        }, 80);

        var source = (info && info.source) ? info.source : 'instant';
        var fromPrevious = !!(info && info.from_previous);
        var alertClass = fromPrevious ? 'alert-success' : 'alert-success';
        var msg = '<div class="alert ' + alertClass + '">';
        if (fromPrevious) {
            msg += '<i class="fas fa-check-circle mr-1"></i> ';
            msg += 'Applied previous itinerary for <strong>' + esc(($('[name=destination]').val() || '').trim() || 'your destination') + '</strong>.';
            if (info && info.match_label) {
                msg += ' <span class="badge badge-success ml-1">' + esc(
                    (info.match_type === 'package' ? 'Package: ' : 'Quotation: ') + info.match_label
                ) + '</span>';
            }
        } else {
            msg += '<i class="fas fa-check-circle mr-1"></i> ';
            if (source === 'ai') {
                msg += 'Applied AI day descriptions for <strong>' + esc(($('[name=destination]').val() || '').trim() || 'your destination') + '</strong>.';
            } else {
                msg += 'Applied generated day descriptions for <strong>' + esc(($('[name=destination]').val() || '').trim() || 'your destination') + '</strong>.';
            }
            msg += ' Your day headings were preserved. Images, meals and overnight stays were kept.';
        }
        if (info && info.message && fromPrevious) {
            msg += ' <small class="d-block mt-1 text-muted">' + esc(info.message) + '</small>';
        }
        msg += '</div>';
        $('#qAlert').html(msg);
        try {
            saveFormDraftToStorage();
        } catch (eDraft) { /* ignore */ }
        try {
            var $workspace = $('.q-itin-workspace').first();
            if ($workspace.length) {
                $workspace[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        } catch (eScroll) {
            window.scrollTo(0, 0);
        }
    }

    function itineraryHasEditableContent() {
        var existing = snapshotItinerary();
        return existing.some(function (day) {
            return ((day.title || '').trim() !== '') || ((day.description || '').replace(/<[^>]*>/g, '').trim() !== '');
        });
    }

    var aiItineraryGenerateInFlight = false;
    var aiItineraryProgressTimer = null;

    function buildAiItineraryContextBrief() {
        var parts = [];
        try {
            var ctx = typeof collectAiInclusionsContext === 'function' ? collectAiInclusionsContext() : null;
            if (!ctx) {
                return '';
            }
            var hotels = (ctx.hotels || []).slice(0, 4).map(function (h) {
                return [h.name, h.city, h.nights ? (h.nights + 'N') : '', h.meal_plan].filter(Boolean).join(' ');
            }).filter(Boolean);
            if (hotels.length) {
                parts.push('Hotels: ' + hotels.join('; '));
            }
            var flights = (ctx.flights || []).slice(0, 4).map(function (f) {
                return [(f.from || '?') + '→' + (f.to || '?'), f.dep_date || ''].filter(Boolean).join(' ');
            }).filter(Boolean);
            if (flights.length) {
                parts.push('Flights: ' + flights.join('; '));
            }
            var days = (ctx.itinerary || []).slice(0, 12).map(function (d) {
                var t = String(d.title || '').trim();
                return t ? ('D' + d.day + ':' + t) : '';
            }).filter(Boolean);
            if (days.length) {
                parts.push('Current titles: ' + days.join(', '));
            }
        } catch (eCtx) { /* ignore */ }
        return parts.join(' | ').slice(0, 700);
    }

    function stopAiItineraryProgress() {
        if (aiItineraryProgressTimer) {
            window.clearInterval(aiItineraryProgressTimer);
            aiItineraryProgressTimer = null;
        }
    }

    function startAiItineraryProgress($btn, totalDays) {
        stopAiItineraryProgress();
        var day = 1;
        var tick = function () {
            $btn.html('<i class="fas fa-spinner fa-spin mr-1"></i> Generating Day ' + day + ' of ' + totalDays + '...');
            day = day < totalDays ? (day + 1) : 1;
        };
        tick();
        aiItineraryProgressTimer = window.setInterval(tick, Math.max(700, Math.min(1600, 4500 / Math.max(1, totalDays))));
    }

    function runAiItineraryGenerate() {
        if (aiItineraryGenerateInFlight) {
            return;
        }

        var dest = ($('[name=destination]').val() || '').trim();
        var nights = parseInt($('#q_nights').val(), 10);
        if (isNaN(nights) || nights < 0) {
            nights = 0;
        }
        var totalDays = nights + 1;

        $('#qAiItinError, #qAiItinSuccess').addClass('d-none').text('');

        if (!dest) {
            $('#qAiItinError').removeClass('d-none').text('Please enter a destination on the Guest & Tour step first.');
            return;
        }
        if (nights < 1) {
            $('#qAiItinError').removeClass('d-none').text('Please set No of Nights (at least 1) on the Guest & Tour step.');
            return;
        }

        // Ensure day fields match current tour duration before collect.
        if ($('#qAiItineraryDayFields .js-ai-itin-day-heading').length !== totalDays) {
            renderAiItineraryDayHeadingFields();
        }

        var dayHeadings = collectAiItineraryDayHeadings();
        var blankHeading = dayHeadings.some(function (h) { return !String(h || '').trim(); });
        if (blankHeading) {
            $('#qAiItinError').removeClass('d-none').text('Please enter a heading for every day before generating.');
            var $blank = $('#qAiItineraryDayFields .js-ai-itin-day-heading').filter(function () {
                return !String($(this).val() || '').trim();
            }).first();
            if ($blank.length) {
                $blank.trigger('focus');
            }
            return;
        }

        var userNotes = ($('#qAiItineraryNotes').val() || '').trim();
        var contextBrief = buildAiItineraryContextBrief();
        var $btn = $('#qAiItinGenerate');
        aiItineraryGenerateInFlight = true;
        $btn.prop('disabled', true);
        $('#qSuggestAIItinerary').prop('disabled', true);
        startAiItineraryProgress($btn, totalDays);

        $.ajax({
            url: absUrl('crm/ajax/ai_suggest_itinerary.php'),
            type: 'POST',
            dataType: 'json',
            timeout: 45000,
            data: {
                destination: dest,
                nights: nights,
                adults: parseInt($('#q_adults').val(), 10) || 2,
                children: parseInt($('#q_children').val(), 10) || 0,
                start_date: normalizeLegacyDateInput($('#q_tentative_date').val() || ''),
                notes: userNotes,
                context_brief: contextBrief,
                day_headings: JSON.stringify(dayHeadings),
                prefer_ai: 1,
                exclude_quotation_id: parseInt($('#q_id').val(), 10) || 0
            }
        }).done(function (res) {
            if (res && res.success && Array.isArray(res.itinerary)) {
                applyAIItinerary(res.itinerary, {
                    source: res.source,
                    message: res.message || '',
                    from_previous: !!res.from_previous,
                    is_new_suggestion: !!res.is_new_suggestion || !res.from_previous,
                    match_type: res.match_type || '',
                    match_label: res.match_label || '',
                    match_id: res.match_id || 0,
                    day_headings: dayHeadings
                });
                var okMsg = res.message || 'Day descriptions generated and applied. Your headings were preserved.';
                if (res.elapsed_ms) {
                    okMsg += ' (' + Math.round(res.elapsed_ms / 100) / 10 + 's)';
                }
                $('#qAiItinSuccess').removeClass('d-none').text(okMsg);
                $('#qAiItineraryModal').modal('hide');
                if (typeof qCrmToast === 'function') {
                    qCrmToast('Itinerary descriptions applied to all day editors.', 'success');
                }
            } else {
                $('#qAiItinError').removeClass('d-none').text((res && res.message) ? res.message : 'Could not generate itinerary.');
            }
        }).fail(function (xhr, status) {
            var msg = 'Could not generate itinerary.';
            if (status === 'timeout') {
                msg = 'AI request timed out. Please try again in a moment.';
            } else {
                try {
                    var j = JSON.parse(xhr.responseText);
                    if (j.message) {
                        msg = j.message;
                    }
                } catch (err) { /* ignore */ }
            }
            $('#qAiItinError').removeClass('d-none').text(msg);
        }).always(function () {
            stopAiItineraryProgress();
            aiItineraryGenerateInFlight = false;
            $btn.prop('disabled', false).html('<i class="fas fa-bolt mr-1"></i> Generate Itinerary');
            $('#qSuggestAIItinerary').prop('disabled', false);
        });
    }

    function openAiItineraryReplaceConfirm() {
        var $m = $('#qAiItineraryConfirmModal');
        if (!$m.length) {
            runAiItineraryGenerate();
            return;
        }
        // Keep confirmation outside transformed parents so fixed centering is viewport-relative.
        if (!$m.parent().is('body')) {
            $m.appendTo('body');
        }
        $m.modal('show');
    }

    function requestAiItineraryGenerate() {
        if (aiItineraryGenerateInFlight) {
            return;
        }

        var dest = ($('[name=destination]').val() || '').trim();
        var nights = parseInt($('#q_nights').val(), 10);
        if (isNaN(nights) || nights < 0) {
            nights = 0;
        }
        var totalDays = nights + 1;

        $('#qAiItinError, #qAiItinSuccess').addClass('d-none').text('');

        if (!dest) {
            $('#qAiItinError').removeClass('d-none').text('Please enter a destination on the Guest & Tour step first.');
            return;
        }
        if (nights < 1) {
            $('#qAiItinError').removeClass('d-none').text('Please set No of Nights (at least 1) on the Guest & Tour step.');
            return;
        }

        if ($('#qAiItineraryDayFields .js-ai-itin-day-heading').length !== totalDays) {
            renderAiItineraryDayHeadingFields();
        }
        var dayHeadings = collectAiItineraryDayHeadings();
        if (dayHeadings.some(function (h) { return !String(h || '').trim(); })) {
            $('#qAiItinError').removeClass('d-none').text('Please enter a heading for every day before generating.');
            var $blank = $('#qAiItineraryDayFields .js-ai-itin-day-heading').filter(function () {
                return !String($(this).val() || '').trim();
            }).first();
            if ($blank.length) {
                $blank.trigger('focus');
            }
            return;
        }

        if (itineraryHasEditableContent()) {
            openAiItineraryReplaceConfirm();
            return;
        }

        runAiItineraryGenerate();
    }

    function initAISuggestItinerary() {
        refreshAiItineraryMeta();
        renderAiItineraryDayHeadingFields();

        $(document).on('input change', '[name=destination], #q_nights, #q_adults, #q_children', function () {
            refreshAiItineraryMeta();
            if ($('#qAiItineraryModal').hasClass('show') || $(this).is('#q_nights')) {
                renderAiItineraryDayHeadingFields();
            }
        });

        $('#qSuggestAIItinerary').on('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            expandWizardSection(4);
            openAiItineraryModal();
        });

        $('#qAiItinGenerate').on('click', function (e) {
            e.preventDefault();
            if (aiItineraryGenerateInFlight) {
                return;
            }
            requestAiItineraryGenerate();
        });

        $('#qAiItinConfirmOk').on('click', function (e) {
            e.preventDefault();
            $('#qAiItineraryConfirmModal').modal('hide');
            runAiItineraryGenerate();
        });

        var $confirmModal = $('#qAiItineraryConfirmModal');
        if ($confirmModal.length && !$confirmModal.parent().is('body')) {
            $confirmModal.appendTo('body');
        }

        $confirmModal
            .on('show.bs.modal', function () {
                if (!$(this).parent().is('body')) {
                    $(this).appendTo('body');
                }
            })
            .on('shown.bs.modal', function () {
                var $backs = $('.modal-backdrop');
                if ($backs.length) {
                    $backs.last().css('z-index', 1095);
                }
                $('#qAiItinConfirmOk').trigger('focus');
            })
            .on('hidden.bs.modal', function () {
                if ($('.modal.show').length) {
                    $('body').addClass('modal-open');
                }
            });

        $('#qAiItineraryModal').on('hidden.bs.modal', function () {
            if ($('#qAiItineraryConfirmModal').hasClass('show')) {
                $('#qAiItineraryConfirmModal').modal('hide');
            }
            resetAiItineraryModalUi();
        });
    }

    function applyAIDaySuggestion($card, day) {
        if (!$card || !$card.length || !day) {
            return;
        }
        var title = ((day.title || '') + '').trim();
        var description = day.description || '';
        if (title) {
            $card.find('.q-day-title').val(title);
        }
        var $ta = $card.find('.q-day-textarea');
        // Strip any Meal / Overnight lines AI may have put in the body;
        // those fields are always synced from Hotel Details.
        var cleanedDesc = stripDayMetaFromDescription(description || '');
        if ($.fn.summernote && $ta.data('summernote')) {
            $ta.summernote('code', cleanedDesc || '<p><br></p>');
        } else {
            $ta.val(cleanedDesc || '');
        }
        syncDayMetaDisplay($card);
        updateDayCharCount($card);
        scheduleItineraryMetaFromHotels();
        itineraryPreserveSeed = snapshotItinerary();
        scheduleSyncReturnAirfareInclusion();
    }

    var dayAiTargetCard = null;

    function openDayAiModal($card) {
        if (!$card || !$card.length) {
            return;
        }
        expandWizardSection(4);
        expandDayCard($card);

        var dest = ($('[name=destination]').val() || '').trim();
        var nights = parseInt($('#q_nights').val(), 10);
        if (isNaN(nights) || nights < 0) {
            nights = 0;
        }
        if (!dest) {
            alert('Please enter a destination on the Guest & Tour step first.');
            return;
        }
        if (nights < 1) {
            alert('Please set No of Nights (at least 1) on the Guest & Tour step.');
            return;
        }

        var dayIndex = parseInt($card.attr('data-day-index'), 10);
        if (isNaN(dayIndex) || dayIndex < 0) {
            dayIndex = $('#qItineraryDays .q-day-card').index($card);
        }

        dayAiTargetCard = $card;
        var dayLabel = $card.find('.q-day-head-label').text() || ('Day ' + (dayIndex + 1));
        $('#qDayAiModalSub').text(dayLabel + ' — describe what you want for this day');
        $('#qDayAiPrompt').val('');
        $('#qDayAiGenerate').prop('disabled', false).html('<i class="fas fa-bolt mr-1"></i> Generate');
        $('#qDayAiModal').modal('show');
        window.setTimeout(function () {
            $('#qDayAiPrompt').trigger('focus');
        }, 350);
    }

    function requestAIDaySuggestion($card, userPrompt) {
        if (!$card || !$card.length) {
            return;
        }

        var dest = ($('[name=destination]').val() || '').trim();
        var nights = parseInt($('#q_nights').val(), 10);
        if (isNaN(nights) || nights < 0) {
            nights = 0;
        }
        var dayIndex = parseInt($card.attr('data-day-index'), 10);
        if (isNaN(dayIndex) || dayIndex < 0) {
            dayIndex = $('#qItineraryDays .q-day-card').index($card);
        }

        if (!dest) {
            alert('Please enter a destination on the Guest & Tour step first.');
            return;
        }
        if (nights < 1) {
            alert('Please set No of Nights (at least 1) on the Guest & Tour step.');
            return;
        }

        userPrompt = (userPrompt || '').trim();
        if (!userPrompt) {
            alert('Please write what you need for this day.');
            $('#qDayAiPrompt').trigger('focus');
            return;
        }

        var existingTitle = ($card.find('.q-day-title').val() || '').trim();
        var existingDesc = (readSummernoteHtml($card.find('.q-day-textarea')) || '').replace(/<[^>]*>/g, '').trim();
        if ((existingTitle || existingDesc) && !window.confirm('Replace Day ' + (dayIndex + 1) + ' with this suggestion?')) {
            return;
        }

        var $modalBtn = $('#qDayAiGenerate').prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Generating...');
        var $btns = $card.find('.q-day-ai-btn').prop('disabled', true);

        $.ajax({
            url: absUrl('crm/ajax/ai_suggest_itinerary_day.php'),
            type: 'POST',
            dataType: 'json',
            data: {
                destination: dest,
                nights: nights,
                adults: parseInt($('#q_adults').val(), 10) || 2,
                children: parseInt($('#q_children').val(), 10) || 0,
                notes: userPrompt,
                existing_title: existingTitle,
                day_index: dayIndex
            }
        }).done(function (res) {
            if (res && res.success && res.day) {
                applyAIDaySuggestion($card, res.day);
                $('#qDayAiModal').modal('hide');
            } else {
                alert((res && res.message) ? res.message : 'Could not generate this day.');
            }
        }).fail(function (xhr) {
            var msg = 'Could not generate this day.';
            try {
                var j = JSON.parse(xhr.responseText);
                if (j.message) {
                    msg = j.message;
                }
            } catch (e) { /* ignore */ }
            alert(msg);
        }).always(function () {
            $modalBtn.prop('disabled', false).html('<i class="fas fa-bolt mr-1"></i> Generate');
            $btns.prop('disabled', false);
        });
    }

    /* ------------------------------------------------------------------ */
    /* AI inclusions generator                                             */
    /* ------------------------------------------------------------------ */
    var pendingAiInclusionsHtml = '';

    function collectAiInclusionsContext() {
        var flights = [];
        try {
            flights = (typeof collectFlights === 'function' ? collectFlights() : []) || [];
        } catch (e1) {
            flights = [];
        }
        var hotels = [];
        try {
            hotels = (typeof collectHotels === 'function' ? collectHotels() : []) || [];
        } catch (e2) {
            hotels = [];
        }
        var itinerary = [];
        try {
            itinerary = (typeof snapshotItinerary === 'function' ? snapshotItinerary() : []) || [];
        } catch (e3) {
            itinerary = [];
        }

        return {
            guest: {
                guest_name: String($('[name=guest_name]').val() || '').trim(),
                adults: parseInt($('#q_adults').val(), 10) || 0,
                children: parseInt($('#q_children').val(), 10) || 0,
                mobile_no: String($('[name=mobile_no]').val() || '').trim(),
                email: String($('[name=email]').val() || '').trim()
            },
            tour: {
                destination: String($('[name=destination]').val() || '').trim(),
                tour_type: (typeof isInternationalQuotationTour === 'function' && isInternationalQuotationTour())
                    ? 'international'
                    : 'domestic',
                tourist_visa: getAutoTouristVisaInclusionText(),
                nights: parseInt($('#q_nights').val(), 10) || 0,
                tentative_date: String($('#q_tentative_date').val() || '').trim(),
                package_name: String($('#q_header_text').val() || '').trim()
            },
            flights: flights.map(function (f) {
                return {
                    from: f.from || '',
                    to: f.to || '',
                    name: f.name || '',
                    fl_tr_no: f.fl_tr_no || '',
                    dep_date: f.dep_date || '',
                    dep_time: f.dep_time || '',
                    arr_date: f.arr_date || '',
                    arr_time: f.arr_time || '',
                    hand_baggage: f.hand_baggage || '',
                    checkin_baggage: f.checkin_baggage || ''
                };
            }),
            hotels: hotels.map(function (h) {
                return {
                    name: h.name || '',
                    city: h.city || '',
                    nights: h.nights || 0,
                    room_type: h.room_type || '',
                    meal_plan: h.meal_plan || '',
                    star_category: h.star_category || ''
                };
            }),
            itinerary: (itinerary || []).map(function (d, i) {
                return {
                    day: i + 1,
                    title: d.title || '',
                    description: d.description || '',
                    overnight: d.overnight || '',
                    meal: d.meal || ''
                };
            })
        };
    }

    function formatAiInclusionsContextText(ctx) {
        ctx = ctx || {};
        var lines = [];
        var g = ctx.guest || {};
        var t = ctx.tour || {};

        lines.push('=== GUESTS / PAX ===');
        lines.push('Guest: ' + (g.guest_name || '(not set)'));
        lines.push('Adults: ' + (g.adults || 0) + ' | Children: ' + (g.children || 0));
        if (g.mobile_no) {
            lines.push('Mobile: ' + g.mobile_no);
        }
        if (g.email) {
            lines.push('Email: ' + g.email);
        }

        lines.push('');
        lines.push('=== TOUR / PACKAGE ===');
        lines.push('Destination: ' + (t.destination || '(not set)'));
        lines.push('Tour type: ' + (t.tour_type || 'domestic'));
        if (t.tourist_visa) {
            lines.push('Required inclusion: ' + t.tourist_visa);
        }
        lines.push('Nights: ' + (t.nights || 0) + ' (Days: ' + ((parseInt(t.nights, 10) || 0) + 1) + ')');
        if (t.tentative_date) {
            lines.push('Travel date: ' + t.tentative_date);
        }
        if (t.package_name) {
            lines.push('Package / header: ' + t.package_name);
        }

        lines.push('');
        lines.push('=== FLIGHTS / TRAIN ===');
        if (!(ctx.flights || []).length) {
            lines.push('(none entered)');
        } else {
            (ctx.flights || []).forEach(function (f, i) {
                lines.push(
                    (i + 1) + '. ' + (f.from || '?') + ' → ' + (f.to || '?') +
                    (f.name || f.fl_tr_no ? (' | ' + [f.name, f.fl_tr_no].filter(Boolean).join(' ')) : '') +
                    (f.dep_date ? (' | Dep ' + f.dep_date + (f.dep_time ? (' ' + f.dep_time) : '')) : '') +
                    (f.hand_baggage || f.checkin_baggage
                        ? (' | Bags: ' + [f.hand_baggage ? ('cabin ' + f.hand_baggage) : '', f.checkin_baggage ? ('check-in ' + f.checkin_baggage) : ''].filter(Boolean).join(', '))
                        : '')
                );
            });
        }

        lines.push('');
        lines.push('=== HOTELS ===');
        if (!(ctx.hotels || []).length) {
            lines.push('(none entered)');
        } else {
            (ctx.hotels || []).forEach(function (h, i) {
                lines.push(
                    (i + 1) + '. ' + (h.name || '(hotel)') +
                    (h.city ? (' — ' + h.city) : '') +
                    (h.nights ? (' | ' + h.nights + ' night(s)') : '') +
                    (h.room_type ? (' | ' + h.room_type) : '') +
                    (h.meal_plan ? (' | Meal: ' + h.meal_plan) : '') +
                    (h.star_category ? (' | ' + h.star_category) : '')
                );
            });
        }

        lines.push('');
        lines.push('=== ITINERARY ===');
        if (!(ctx.itinerary || []).length) {
            lines.push('(none entered)');
        } else {
            (ctx.itinerary || []).forEach(function (d) {
                var desc = String(d.description || '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
                if (desc.length > 220) {
                    desc = desc.slice(0, 220).replace(/\s+\S*$/, '') + '…';
                }
                lines.push('Day ' + (d.day || '') + ': ' + (d.title || '(untitled)'));
                if (desc) {
                    lines.push('  ' + desc);
                }
                if (d.overnight) {
                    lines.push('  Overnight: ' + d.overnight);
                }
                if (d.meal) {
                    lines.push('  Meals: ' + d.meal);
                }
            });
        }

        return lines.join('\n');
    }

    function refreshAiInclusionsChips(ctx) {
        ctx = ctx || collectAiInclusionsContext();
        var chips = [];
        var dest = (ctx.tour && ctx.tour.destination) || '';
        var nights = (ctx.tour && ctx.tour.nights) || 0;
        var adults = (ctx.guest && ctx.guest.adults) || 0;
        var children = (ctx.guest && ctx.guest.children) || 0;
        var flights = (ctx.flights || []).length;
        var hotels = (ctx.hotels || []).length;
        var days = (ctx.itinerary || []).length;

        if (dest) {
            chips.push('<span class="q-ai-chip"><i class="fas fa-map-marker-alt"></i>' + esc(dest) + '</span>');
        } else {
            chips.push('<span class="q-ai-chip is-warn"><i class="fas fa-exclamation-circle"></i>No destination</span>');
        }
        chips.push('<span class="q-ai-chip"><i class="far fa-calendar-alt"></i>' + nights + 'N / ' + (nights + 1) + 'D</span>');
        chips.push('<span class="q-ai-chip"><i class="fas fa-users"></i>' + adults + 'A' + (children ? (', ' + children + 'C') : '') + '</span>');
        chips.push('<span class="q-ai-chip' + (flights ? '' : ' is-warn') + '"><i class="fas fa-plane"></i>' + flights + ' flight' + (flights === 1 ? '' : 's') + '</span>');
        chips.push('<span class="q-ai-chip' + (hotels ? '' : ' is-warn') + '"><i class="fas fa-hotel"></i>' + hotels + ' hotel' + (hotels === 1 ? '' : 's') + '</span>');
        chips.push('<span class="q-ai-chip' + (days ? '' : ' is-warn') + '"><i class="fas fa-route"></i>' + days + ' day' + (days === 1 ? '' : 's') + '</span>');
        $('#qAiInclChips').html(chips.join(''));
    }

    function aiInclusionsHtmlToEditableText(html) {
        var $tmp = $('<div>').html(html || '');
        var lines = [];
        var $secs = $tmp.find('.q-ai-incl-sec, .q-ai-excl-sec');
        if ($secs.length) {
            $secs.each(function () {
                var title = String($(this).find('.q-ai-incl-sec-title, .q-ai-excl-sec-title').text() || '').replace(/\s+/g, ' ').trim();
                if (title) {
                    lines.push(title.toUpperCase());
                }
                $(this).find('ul li').each(function () {
                    var t = String($(this).text() || '').replace(/\s+/g, ' ').trim();
                    if (t) {
                        lines.push('• ' + t);
                    }
                });
                lines.push('');
            });
            while (lines.length && lines[lines.length - 1] === '') {
                lines.pop();
            }
            return lines.join('\n');
        }
        $tmp.find('li').each(function () {
            var t = String($(this).text() || '').replace(/\s+/g, ' ').trim();
            if (t) {
                lines.push('• ' + t);
            }
        });
        if (!lines.length) {
            $tmp.find('p').each(function () {
                var t = String($(this).text() || '').replace(/\s+/g, ' ').trim();
                if (t) {
                    lines.push('• ' + t);
                }
            });
        }
        if (!lines.length) {
            var plain = String($tmp.text() || '').replace(/\s+/g, ' ').trim();
            if (plain) {
                lines.push('• ' + plain);
            }
        }
        return lines.join('\n');
    }

    function aiInclusionsSectionKeyFromTitle(title) {
        title = String(title || '').toLowerCase();
        if (/air\s*fare|flight/.test(title)) return 'airfare';
        if (/accommodation|hotel|stay/.test(title)) return 'accommodation';
        if (/meal|food|breakfast|lunch|dinner/.test(title)) return 'meals';
        if (/sight|activit|tour|excursion/.test(title)) return 'sightseeing';
        if (/transfer|transport/.test(title)) return 'transfers';
        if (/^visa\b|\bvisa\b/.test(title) && !/other/.test(title)) return 'visa';
        return 'other';
    }

    function aiInclusionsEditableTextToHtml(text) {
        var meta = {
            airfare: { label: 'Airfare', icon: 'fas fa-plane' },
            accommodation: { label: 'Accommodation', icon: 'fas fa-hotel' },
            meals: { label: 'Meals', icon: 'fas fa-utensils' },
            sightseeing: { label: 'Sightseeing & Activities', icon: 'fas fa-ticket-alt' },
            transfers: { label: 'Transfers & Transportation', icon: 'fas fa-shuttle-van' },
            other: { label: 'Other Inclusions', icon: 'fas fa-clipboard-list' },
            visa: { label: 'Visa', icon: 'fas fa-passport' }
        };
        // Visa stays last so it appears at the end of the Inclusions list.
        var order = ['airfare', 'accommodation', 'meals', 'sightseeing', 'transfers', 'other', 'visa'];
        var sections = {};
        order.forEach(function (k) { sections[k] = []; });
        var current = 'other';
        var lines = String(text || '').split(/\r?\n/);
        var hasHeadings = false;

        lines.forEach(function (raw) {
            var line = String(raw || '').trim();
            if (!line) {
                return;
            }
            var heading = line.replace(/^[\s#]+/, '');
            var isHeading = !/^[\s•\-\*]/.test(line)
                && (
                    /^(airfare|accommodation|meals|sightseeing|transfers|other|visa)/i.test(heading)
                    || (/^[A-Z0-9 &]+$/.test(heading) && heading.length < 48)
                );
            if (isHeading && !/^•/.test(line)) {
                hasHeadings = true;
                current = aiInclusionsSectionKeyFromTitle(heading);
                return;
            }
            line = line.replace(/^[\s•\-\*\d\.\)\(]+/, '').trim();
            if (line) {
                if (isAutoTouristVisaLabel(line)) {
                    return;
                }
                sections[current].push(line);
            }
        });

        if (!hasHeadings) {
            // Flat list → Other (visa line re-added under Visa below).
            sections = {
                airfare: [],
                accommodation: [],
                meals: [],
                sightseeing: [],
                transfers: [],
                other: [],
                visa: []
            };
            lines.forEach(function (raw) {
                var line = String(raw || '').replace(/^[\s•\-\*\d\.\)\(]+/, '').trim();
                if (line) {
                    if (isAutoTouristVisaLabel(line)) {
                        return;
                    }
                    sections.other.push(line);
                }
            });
        }

        // Strip auto visa labels from body sections; re-add once under Visa at the end.
        order.forEach(function (key) {
            sections[key] = (sections[key] || []).filter(function (item) {
                return !isAutoTouristVisaLabel(item);
            });
        });
        var visaLine = getAutoTouristVisaInclusionText();
        if (visaLine) {
            sections.visa.push(visaLine);
        }

        var html = '';
        order.forEach(function (key) {
            var items = sections[key] || [];
            if (!items.length) {
                return;
            }
            var info = meta[key];
            html += '<div class="q-ai-incl-sec" data-sec="' + key + '">';
            html += '<p class="q-ai-incl-sec-title"><i class="' + info.icon + '" aria-hidden="true"></i> <strong>' + esc(info.label) + '</strong></p>';
            html += '<ul>';
            items.forEach(function (item) {
                var liAttrs = isAutoTouristVisaLabel(item) ? ' data-q-auto-tourist-visa="1"' : '';
                html += '<li' + liAttrs + '>' + esc(item) + '</li>';
            });
            html += '</ul></div>';
        });
        if (!html) {
            return '';
        }
        return '<div data-q-ai-inclusions="1" class="q-ai-incl-doc">' + html + '</div>';
    }

    function resetAiInclusionsResultUi() {
        pendingAiInclusionsHtml = '';
        $('#qAiInclResult').val('');
        $('#qAiInclResultWrap').addClass('d-none');
        $('#qAiInclRegenerate, #qAiInclUse').addClass('d-none');
        $('#qAiInclSourceBadge').text('');
        $('#qAiInclError, #qAiInclSuccess').addClass('d-none').text('');
    }

    function openAiInclusionsModal() {
        var ctx = collectAiInclusionsContext();
        refreshAiInclusionsChips(ctx);
        $('#qAiInclNotes').val('');
        resetAiInclusionsResultUi();
        $('#qAiInclGenerate').prop('disabled', false).html('<i class="fas fa-bolt mr-1"></i> Generate Inclusions');
        $('#qAiInclusionsModal').modal('show');
        window.setTimeout(function () {
            $('#qAiInclNotes').trigger('focus');
        }, 350);
    }

    function requestAiInclusionsGenerate() {
        var ctx = collectAiInclusionsContext();
        // Booking details stay internal — never shown in the modal UI.
        var contextText = String(formatAiInclusionsContextText(ctx) || '').trim();
        var notes = String($('#qAiInclNotes').val() || '').trim();

        if (!contextText) {
            $('#qAiInclError').removeClass('d-none').text('Not enough booking details yet. Add guest/tour/hotel/flight/itinerary details first.');
            return;
        }

        $('#qAiInclError, #qAiInclSuccess').addClass('d-none').text('');
        var $btn = $('#qAiInclGenerate').prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Generating...');
        $('#qAiInclRegenerate').prop('disabled', true);

        $.ajax({
            url: absUrl('crm/ajax/ai_suggest_inclusions.php'),
            type: 'POST',
            contentType: 'application/json; charset=utf-8',
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            data: JSON.stringify({
                context: ctx,
                context_text: contextText,
                notes: notes
            })
        }).done(function (res) {
            if (!(res && res.success && res.inclusions_html)) {
                $('#qAiInclError').removeClass('d-none').text((res && res.message) ? res.message : 'Could not generate inclusions.');
                return;
            }
            pendingAiInclusionsHtml = res.inclusions_html;
            $('#qAiInclResult').val(aiInclusionsHtmlToEditableText(res.inclusions_html));
            $('#qAiInclResultWrap').removeClass('d-none');
            $('#qAiInclRegenerate, #qAiInclUse').removeClass('d-none');
            var src = res.source === 'ai' ? 'Gemini AI' : 'Booking facts';
            if (res.instant_mode) {
                src += ' (AI off)';
            }
            $('#qAiInclSourceBadge').text(src);
            var okMsg = res.message || 'Inclusions generated. Review or edit, then click Use / Insert.';
            $('#qAiInclSuccess').removeClass('d-none').text(okMsg);
        }).fail(function (xhr) {
            var msg = 'Could not generate inclusions.';
            try {
                var j = JSON.parse(xhr.responseText);
                if (j && j.message) {
                    msg = j.message;
                }
            } catch (e) { /* ignore */ }
            $('#qAiInclError').removeClass('d-none').text(msg);
        }).always(function () {
            $btn.prop('disabled', false).html('<i class="fas fa-bolt mr-1"></i> Generate Inclusions');
            $('#qAiInclRegenerate').prop('disabled', false);
        });
    }

    function resolveAiInclusionsInsertHtml() {
        var edited = String($('#qAiInclResult').val() || '').trim();
        var pending = String(pendingAiInclusionsHtml || '').trim();
        if (!edited && !pending) {
            return '';
        }
        // Unedited generated list → keep original HTML (icons, headings, bullets).
        if (edited && pending) {
            var baseline = String(aiInclusionsHtmlToEditableText(pending) || '').replace(/\s+/g, ' ').trim();
            var editedNorm = edited.replace(/\s+/g, ' ').trim();
            if (baseline && editedNorm === baseline) {
                return pending;
            }
        }
        if (edited) {
            var fromEdited = aiInclusionsEditableTextToHtml(edited);
            if (fromEdited) {
                return fromEdited;
            }
        }
        return pending;
    }

    function commitAiInclusionsToEditor(html) {
        html = String(html || '').trim();
        if (!html) {
            $('#qAiInclError').removeClass('d-none').text('Nothing to insert. Generate inclusions first.');
            return false;
        }

        var $ta = $('#qed_inclusion');
        if (!$ta.length) {
            $('#qAiInclError').removeClass('d-none').text('Inclusions editor was not found.');
            return false;
        }

        // Write through the same path as auto-sync so Summernote + textarea stay aligned.
        writeInclusionEditorHtml($ta, html);
        $ta.val(html);
        try {
            $ta.trigger('change');
        } catch (e1) { /* ignore */ }

        // Re-apply destination tourist visa + Travel Insurance (if checked) after insert.
        scheduleSyncReturnAirfareInclusion(true);
        window.setTimeout(function () {
            syncTravelInsuranceInclusion(true);
        }, 160);

        // After sync settles, force textarea sync for save / preview / PDF payloads.
        window.setTimeout(function () {
            var synced = readSummernoteHtml($ta) || html;
            $ta.val(synced);
            try {
                saveFormDraftToStorage();
            } catch (e2) { /* ignore */ }
        }, 220);

        // Expand inclusion accordion so the user sees the result.
        var $body = $('#qbody_inclusion');
        if ($body.length && !$body.is(':visible')) {
            $body.closest('.q-terms-item').find('.q-terms-item-head').trigger('click');
        }

        $('#qAiInclError').addClass('d-none').text('');
        $('#qAiInclusionsModal').modal('hide');
        if (typeof qCrmToast === 'function') {
            qCrmToast('AI inclusions inserted into the Inclusions field.', 'success');
        }
        $('#qAlert').html('<div class="alert alert-success"><i class="fas fa-check-circle mr-1"></i> AI inclusions inserted into the Inclusions field.</div>');
        try {
            markAutoAiInclExclDone();
            saveFormDraftToStorage();
        } catch (e3) { /* ignore */ }
        return true;
    }

    function applyAiInclusionsToEditor() {
        var html = resolveAiInclusionsInsertHtml();
        if (!html) {
            $('#qAiInclError').removeClass('d-none').text('Nothing to insert. Generate inclusions first.');
            return;
        }

        var existing = (readSummernoteHtml($('#qed_inclusion')) || '').replace(/<[^>]*>/g, '').trim();
        if (!existing) {
            commitAiInclusionsToEditor(html);
            return;
        }

        qCrmConfirm({
            title: 'Replace inclusions?',
            message: 'Are you sure you want to replace the existing inclusions with the AI-generated content?',
            confirmText: 'Replace Inclusions',
            cancelText: 'Cancel',
            variant: 'warning',
            icon: 'fas fa-magic'
        }).then(function (ok) {
            if (!ok) {
                return;
            }
            // Let the confirm modal finish hiding before closing the AI modal (nested Bootstrap modals).
            window.setTimeout(function () {
                commitAiInclusionsToEditor(html);
            }, 120);
        });
    }

    /* ------------------------------------------------------------------ */
    /* AI exclusions generator                                             */
    /* ------------------------------------------------------------------ */
    var pendingAiExclusionsHtml = '';

    function collectAiExclusionsContext() {
        var ctx = collectAiInclusionsContext();
        var inclHtml = '';
        try {
            inclHtml = readSummernoteHtml($('#qed_inclusion')) || '';
        } catch (e) {
            inclHtml = String($('#qed_inclusion').val() || '');
        }
        ctx.inclusions_html = inclHtml;
        ctx.inclusions_text = stripHtmlText(inclHtml);
        return ctx;
    }

    function refreshAiExclusionsChips(ctx) {
        ctx = ctx || collectAiExclusionsContext();
        var chips = [];
        var dest = (ctx.tour && ctx.tour.destination) || '';
        var nights = (ctx.tour && ctx.tour.nights) || 0;
        var adults = (ctx.guest && ctx.guest.adults) || 0;
        var children = (ctx.guest && ctx.guest.children) || 0;
        var flights = (ctx.flights || []).length;
        var hotels = (ctx.hotels || []).length;
        var days = (ctx.itinerary || []).length;
        var hasIncl = !!(ctx.inclusions_text || '').trim();

        if (dest) {
            chips.push('<span class="q-ai-chip"><i class="fas fa-map-marker-alt"></i>' + esc(dest) + '</span>');
        } else {
            chips.push('<span class="q-ai-chip is-warn"><i class="fas fa-exclamation-circle"></i>No destination</span>');
        }
        chips.push('<span class="q-ai-chip"><i class="far fa-calendar-alt"></i>' + nights + 'N / ' + (nights + 1) + 'D</span>');
        chips.push('<span class="q-ai-chip"><i class="fas fa-users"></i>' + adults + 'A' + (children ? (', ' + children + 'C') : '') + '</span>');
        chips.push('<span class="q-ai-chip' + (flights ? '' : ' is-warn') + '"><i class="fas fa-plane"></i>' + flights + ' flight' + (flights === 1 ? '' : 's') + '</span>');
        chips.push('<span class="q-ai-chip' + (hotels ? '' : ' is-warn') + '"><i class="fas fa-hotel"></i>' + hotels + ' hotel' + (hotels === 1 ? '' : 's') + '</span>');
        chips.push('<span class="q-ai-chip' + (days ? '' : ' is-warn') + '"><i class="fas fa-route"></i>' + days + ' day' + (days === 1 ? '' : 's') + '</span>');
        chips.push('<span class="q-ai-chip' + (hasIncl ? '' : ' is-warn') + '"><i class="fas fa-check-circle"></i>' + (hasIncl ? 'Inclusions ready' : 'No inclusions yet') + '</span>');
        $('#qAiExclChips').html(chips.join(''));
    }

    function aiExclusionsEditableTextToHtml(text) {
        var meta = {
            airfare: { label: 'Airfare', icon: 'fas fa-plane' },
            accommodation: { label: 'Accommodation', icon: 'fas fa-hotel' },
            meals: { label: 'Meals', icon: 'fas fa-utensils' },
            sightseeing: { label: 'Sightseeing & Activities', icon: 'fas fa-ticket-alt' },
            transfers: { label: 'Transfers & Transportation', icon: 'fas fa-shuttle-van' },
            other: { label: 'Other Exclusions', icon: 'fas fa-ban' }
        };
        var order = ['airfare', 'accommodation', 'meals', 'sightseeing', 'transfers', 'other'];
        var sections = {};
        order.forEach(function (k) { sections[k] = []; });
        var current = 'other';
        var lines = String(text || '').split(/\r?\n/);
        var hasHeadings = false;

        lines.forEach(function (raw) {
            var line = String(raw || '').trim();
            if (!line) {
                return;
            }
            var heading = line.replace(/^[\s#]+/, '');
            var isHeading = !/^[\s•\-\*]/.test(line)
                && (
                    /^(airfare|accommodation|meals|sightseeing|transfers|other)/i.test(heading)
                    || (/^[A-Z0-9 &]+$/.test(heading) && heading.length < 48)
                );
            if (isHeading && !/^•/.test(line)) {
                hasHeadings = true;
                current = aiInclusionsSectionKeyFromTitle(heading);
                return;
            }
            line = line.replace(/^[\s•\-\*\d\.\)\(]+/, '').trim();
            if (line) {
                sections[current].push(line);
            }
        });

        if (!hasHeadings) {
            sections = { airfare: [], accommodation: [], meals: [], sightseeing: [], transfers: [], other: [] };
            lines.forEach(function (raw) {
                var line = String(raw || '').replace(/^[\s•\-\*\d\.\)\(]+/, '').trim();
                if (line) {
                    sections.other.push(line);
                }
            });
        }

        var html = '';
        order.forEach(function (key) {
            var items = sections[key] || [];
            if (!items.length) {
                return;
            }
            var info = meta[key];
            html += '<div class="q-ai-excl-sec" data-sec="' + key + '">';
            html += '<p class="q-ai-excl-sec-title"><i class="' + info.icon + '" aria-hidden="true"></i> <strong>' + esc(info.label) + '</strong></p>';
            html += '<ul>';
            items.forEach(function (item) {
                html += '<li>' + esc(item) + '</li>';
            });
            html += '</ul></div>';
        });
        if (!html) {
            return '';
        }
        return '<div data-q-ai-exclusions="1" class="q-ai-excl-doc">' + html + '</div>';
    }

    function resetAiExclusionsResultUi() {
        pendingAiExclusionsHtml = '';
        $('#qAiExclResult').val('');
        $('#qAiExclResultWrap').addClass('d-none');
        $('#qAiExclRegenerate, #qAiExclUse').addClass('d-none');
        $('#qAiExclSourceBadge').text('');
        $('#qAiExclError, #qAiExclSuccess').addClass('d-none').text('');
    }

    function openAiExclusionsModal() {
        var ctx = collectAiExclusionsContext();
        refreshAiExclusionsChips(ctx);
        $('#qAiExclNotes').val('');
        resetAiExclusionsResultUi();
        $('#qAiExclGenerate').prop('disabled', false).html('<i class="fas fa-bolt mr-1"></i> Generate Exclusions');
        $('#qAiExclusionsModal').modal('show');
        window.setTimeout(function () {
            $('#qAiExclNotes').trigger('focus');
        }, 350);
    }

    function requestAiExclusionsGenerate() {
        var ctx = collectAiExclusionsContext();
        var contextText = String(formatAiInclusionsContextText(ctx) || '').trim();
        if (ctx.inclusions_text) {
            contextText += '\n\n=== CURRENT INCLUSIONS (do not duplicate) ===\n' + ctx.inclusions_text;
        }
        var notes = String($('#qAiExclNotes').val() || '').trim();

        if (!contextText && !(ctx.inclusions_text || '').trim()) {
            $('#qAiExclError').removeClass('d-none').text('Not enough booking details yet. Add tour details or inclusions first.');
            return;
        }

        $('#qAiExclError, #qAiExclSuccess').addClass('d-none').text('');
        var $btn = $('#qAiExclGenerate').prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Generating...');
        $('#qAiExclRegenerate').prop('disabled', true);

        $.ajax({
            url: absUrl('crm/ajax/ai_suggest_exclusions.php'),
            type: 'POST',
            contentType: 'application/json; charset=utf-8',
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            data: JSON.stringify({
                context: ctx,
                context_text: contextText,
                inclusions_text: ctx.inclusions_text || '',
                inclusions_html: ctx.inclusions_html || '',
                notes: notes
            })
        }).done(function (res) {
            if (!(res && res.success && res.exclusions_html)) {
                $('#qAiExclError').removeClass('d-none').text((res && res.message) ? res.message : 'Could not generate exclusions.');
                return;
            }
            pendingAiExclusionsHtml = res.exclusions_html;
            $('#qAiExclResult').val(aiInclusionsHtmlToEditableText(res.exclusions_html));
            $('#qAiExclResultWrap').removeClass('d-none');
            $('#qAiExclRegenerate, #qAiExclUse').removeClass('d-none');
            var src = res.source === 'ai' ? 'Gemini AI' : 'Booking facts';
            if (res.instant_mode) {
                src += ' (AI off)';
            }
            $('#qAiExclSourceBadge').text(src);
            var okMsg = res.message || 'Exclusions generated from booking details vs current inclusions. Review, then Use / Insert.';
            $('#qAiExclSuccess').removeClass('d-none').text(okMsg);
        }).fail(function (xhr) {
            var msg = 'Could not generate exclusions.';
            try {
                var j = JSON.parse(xhr.responseText);
                if (j && j.message) {
                    msg = j.message;
                }
            } catch (e) { /* ignore */ }
            $('#qAiExclError').removeClass('d-none').text(msg);
        }).always(function () {
            $btn.prop('disabled', false).html('<i class="fas fa-bolt mr-1"></i> Generate Exclusions');
            $('#qAiExclRegenerate').prop('disabled', false);
        });
    }

    function applyAiExclusionsToEditor() {
        var edited = String($('#qAiExclResult').val() || '').trim();
        var html = edited ? aiExclusionsEditableTextToHtml(edited) : pendingAiExclusionsHtml;
        if (!html) {
            $('#qAiExclError').removeClass('d-none').text('Nothing to insert. Generate exclusions first.');
            return;
        }

        var existing = (readSummernoteHtml($('#qed_exclusion')) || '').replace(/<[^>]*>/g, '').trim();
        if (existing && !window.confirm('Replace the current Exclusions content with the AI list?')) {
            return;
        }

        setRichEditorValue('qed_exclusion', html);
        var $ta = $('#qed_exclusion');
        if ($ta.length) {
            $ta.val(html);
        }
        var $body = $('#qbody_exclusion');
        if ($body.length && !$body.is(':visible')) {
            $body.closest('.q-terms-item').find('.q-terms-item-head').trigger('click');
        }
        $('#qAiExclusionsModal').modal('hide');
        $('#qAlert').html('<div class="alert alert-success"><i class="fas fa-check-circle mr-1"></i> AI exclusions inserted into the Exclusions field. Inclusions were not changed.</div>');
        try {
            markAutoAiInclExclDone();
            saveFormDraftToStorage();
        } catch (e) { /* ignore */ }
    }

    /* ------------------------------------------------------------------ */
    /* Automatic AI inclusions + exclusions (once per quotation)           */
    /* ------------------------------------------------------------------ */
    var qAutoAiInclExclState = {
        running: false,
        doneMemory: {}
    };

    function isAutoAiInclExclEnabledForPage() {
        // Page-load flag from PHP (create vs edit). Never infer from live #q_id —
        // autosave assigns a quotation id during the first create flow.
        if (typeof window.Q_AUTO_AI_INCL_EXCL_ENABLED !== 'undefined') {
            return !!window.Q_AUTO_AI_INCL_EXCL_ENABLED;
        }
        return true;
    }

    function getQuotationAutoAiStorageKey() {
        // During create sessions, prefer a stable lead/draft key so autosave q_id
        // changes do not fork the once-only flag mid-wizard.
        if (isAutoAiInclExclEnabledForPage()) {
            var leadCreate = parseInt($('#q_lead_id').val(), 10) || 0;
            if (leadCreate > 0) {
                return 'mz_q_auto_ai_incl_excl:lead:' + leadCreate;
            }
            var draftCreate = '';
            try {
                draftCreate = String(window.sessionStorage.getItem('mz_q_draft_token') || '');
                if (!draftCreate) {
                    draftCreate = 'd' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8);
                    window.sessionStorage.setItem('mz_q_draft_token', draftCreate);
                }
            } catch (eCreate) {
                draftCreate = 'session';
            }
            return 'mz_q_auto_ai_incl_excl:draft:' + draftCreate;
        }

        var qid = parseInt($('#q_id').val(), 10) || 0;
        if (qid > 0) {
            return 'mz_q_auto_ai_incl_excl:q:' + qid;
        }
        var lead = parseInt($('#q_lead_id').val(), 10) || 0;
        if (lead > 0) {
            return 'mz_q_auto_ai_incl_excl:lead:' + lead;
        }
        var draft = '';
        try {
            draft = String(window.sessionStorage.getItem('mz_q_draft_token') || '');
            if (!draft) {
                draft = 'd' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8);
                window.sessionStorage.setItem('mz_q_draft_token', draft);
            }
        } catch (e) {
            draft = 'session';
        }
        return 'mz_q_auto_ai_incl_excl:draft:' + draft;
    }

    function isAutoAiInclExclDone() {
        var key = getQuotationAutoAiStorageKey();
        if (qAutoAiInclExclState.doneMemory[key]) {
            return true;
        }
        try {
            if (window.localStorage.getItem(key) === '1') {
                qAutoAiInclExclState.doneMemory[key] = true;
                return true;
            }
        } catch (e) { /* ignore */ }
        return false;
    }

    function markAutoAiInclExclDone() {
        var key = getQuotationAutoAiStorageKey();
        qAutoAiInclExclState.doneMemory[key] = true;
        try {
            window.localStorage.setItem(key, '1');
        } catch (e) { /* ignore */ }
    }

    function clearAutoAiInclExclDone() {
        var keys = [];
        try {
            keys.push(getQuotationAutoAiStorageKey());
        } catch (e0) { /* ignore */ }
        try {
            var lead = parseInt($('#q_lead_id').val(), 10) || 0;
            if (!lead) {
                var params = new URLSearchParams(window.location.search || '');
                lead = parseInt(params.get('lead_id'), 10) || 0;
            }
            if (lead > 0) {
                keys.push('mz_q_auto_ai_incl_excl:lead:' + lead);
            }
        } catch (e1) { /* ignore */ }
        try {
            var draft = String(window.sessionStorage.getItem('mz_q_draft_token') || '');
            if (draft) {
                keys.push('mz_q_auto_ai_incl_excl:draft:' + draft);
            }
        } catch (e2) { /* ignore */ }
        keys.forEach(function (key) {
            if (!key) {
                return;
            }
            delete qAutoAiInclExclState.doneMemory[key];
            try {
                window.localStorage.removeItem(key);
            } catch (e3) { /* ignore */ }
        });
    }

    function readInclExclEditorHtml(selector) {
        try {
            return String(readSummernoteHtml($(selector)) || '');
        } catch (e) {
            return String($(selector).val() || '');
        }
    }

    function stripAutoManagedInclusionHtml(html) {
        var cleaned = String(html || '');
        if (typeof stripAutoReturnAirfareHtml === 'function') {
            cleaned = stripAutoReturnAirfareHtml(cleaned);
        } else if (typeof stripAutoTouristVisaHtml === 'function') {
            cleaned = stripAutoTouristVisaHtml(cleaned);
        }
        if (typeof stripAutoTravelInsuranceHtml === 'function') {
            cleaned = stripAutoTravelInsuranceHtml(cleaned);
        }
        return cleaned;
    }

    function quotationHasAiInclExclMarkers() {
        var inclHtml = readInclExclEditorHtml('#qed_inclusion');
        var exclHtml = readInclExclEditorHtml('#qed_exclusion');
        return /data-q-ai-inclusions/i.test(inclHtml) || /data-q-ai-exclusions/i.test(exclHtml);
    }

    function hasSubstantialNonAutoInclusion() {
        var remainingIncl = stripHtmlText(stripAutoManagedInclusionHtml(readInclExclEditorHtml('#qed_inclusion')));
        return remainingIncl.length >= 40;
    }

    function quotationAlreadyHasInclExclContent() {
        var inclHtml = readInclExclEditorHtml('#qed_inclusion');
        var exclHtml = readInclExclEditorHtml('#qed_exclusion');

        // Prior AI-formatted insert — never overwrite automatically again.
        if (/data-q-ai-inclusions/i.test(inclHtml) || /data-q-ai-exclusions/i.test(exclHtml)) {
            return true;
        }

        // Ignore auto-synced airfare / hotel / meals / visa / insurance when deciding.
        // Only block when the user/package typed real inclusion content beyond helpers.
        var remainingIncl = stripHtmlText(stripAutoManagedInclusionHtml(inclHtml));
        if (remainingIncl.length >= 40) {
            return true;
        }

        // On edit pages, also treat substantial exclusion text as existing content.
        // On create pages, terms-master exclusion prefill must not block AI.
        if (!isAutoAiInclExclEnabledForPage()) {
            var remainingExcl = stripHtmlText(exclHtml);
            return remainingExcl.length >= 40;
        }

        return false;
    }

    function applySilentAiInclusionsHtml(html) {
        html = String(html || '').trim();
        if (!html) {
            return false;
        }
        ensureInclExclEditorsReadyForAutoAi();
        var $ta = $('#qed_inclusion');
        if (!$ta.length) {
            return false;
        }
        // Same write path as the manual AI Generate → Use flow.
        writeInclusionEditorHtml($ta, html);
        $ta.val(html);
        try {
            $ta.trigger('change');
        } catch (e1) { /* ignore */ }
        pendingAiInclusionsHtml = html;
        if (typeof scheduleSyncReturnAirfareInclusion === 'function') {
            scheduleSyncReturnAirfareInclusion(true);
        }
        window.setTimeout(function () {
            if (typeof syncTravelInsuranceInclusion === 'function') {
                syncTravelInsuranceInclusion(true);
            }
        }, 160);
        return true;
    }

    function applySilentAiExclusionsHtml(html) {
        html = String(html || '').trim();
        if (!html) {
            return false;
        }
        ensureInclExclEditorsReadyForAutoAi();
        var $ta = $('#qed_exclusion');
        if (!$ta.length) {
            return false;
        }
        if ($.fn.summernote && $ta.data('summernote')) {
            $ta.summernote('code', html);
        } else {
            $ta.val(html);
        }
        $ta.val(html);
        try {
            $ta.trigger('change');
        } catch (e1) { /* ignore */ }
        pendingAiExclusionsHtml = html;
        return true;
    }

    function ensureInclExclEditorsReadyForAutoAi() {
        try {
            expandWizardSection(5);
        } catch (e0) { /* ignore */ }
        ['inclusion', 'exclusion'].forEach(function (field) {
            var $body = $('#qbody_' + field);
            if ($body.length && !$body.is(':visible')) {
                var $head = $body.closest('.q-terms-item').find('.q-terms-item-head').first();
                if ($head.length) {
                    try {
                        toggleAccordionHead($head, true);
                    } catch (e1) { /* ignore */ }
                }
            }
            var $ta = $('#qed_' + field);
            if ($ta.length && typeof initQuotationSummernote === 'function') {
                initQuotationSummernote($ta, quotationEditorHeight($ta));
            }
        });
    }

    function hasEnoughContextForAutoAiInclExcl() {
        var ctx = collectAiInclusionsContext();
        var dest = ctx.tour && ctx.tour.destination ? String(ctx.tour.destination).trim() : '';
        var nights = ctx.tour ? (parseInt(ctx.tour.nights, 10) || 0) : 0;
        if (!dest || nights < 1) {
            return false;
        }
        var hotels = (ctx.hotels || []).length;
        var days = (ctx.itinerary || []).length;
        var flights = (ctx.flights || []).length;
        return hotels > 0 || days > 0 || flights > 0;
    }

    function showAutoAiInclExclOverlay(message) {
        var $ov = $('#qAiAutoGenOverlay');
        if (!$ov.length) {
            return;
        }
        if (!$ov.parent().is('body')) {
            $ov.appendTo('body');
        }
        if (message) {
            $('#qAiAutoGenOverlayMsg').text(message);
        }
        $ov.prop('hidden', false).attr('aria-busy', 'true').addClass('is-on');
    }

    function hideAutoAiInclExclOverlay() {
        var $ov = $('#qAiAutoGenOverlay');
        if (!$ov.length) {
            return;
        }
        $ov.removeClass('is-on').attr('aria-busy', 'false').prop('hidden', true);
    }

    function fetchAiInclusionsHtmlSilent() {
        return new Promise(function (resolve, reject) {
            var ctx = collectAiInclusionsContext();
            var contextText = String(formatAiInclusionsContextText(ctx) || '').trim();
            if (!contextText) {
                reject(new Error('Not enough booking details yet.'));
                return;
            }
            $.ajax({
                url: absUrl('crm/ajax/ai_suggest_inclusions.php'),
                type: 'POST',
                contentType: 'application/json; charset=utf-8',
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                data: JSON.stringify({
                    context: ctx,
                    context_text: contextText,
                    notes: ''
                })
            }).done(function (res) {
                if (res && res.success && res.inclusions_html) {
                    resolve(String(res.inclusions_html));
                    return;
                }
                reject(new Error((res && res.message) ? res.message : 'Could not generate inclusions.'));
            }).fail(function (xhr) {
                var msg = 'Could not generate inclusions.';
                try {
                    var j = JSON.parse(xhr.responseText);
                    if (j && j.message) {
                        msg = j.message;
                    }
                } catch (e) { /* ignore */ }
                reject(new Error(msg));
            });
        });
    }

    function fetchAiExclusionsHtmlSilent() {
        return new Promise(function (resolve, reject) {
            var ctx = collectAiExclusionsContext();
            var contextText = String(formatAiInclusionsContextText(ctx) || '').trim();
            if (ctx.inclusions_text) {
                contextText += '\n\n=== CURRENT INCLUSIONS (do not duplicate) ===\n' + ctx.inclusions_text;
            }
            if (!contextText && !(ctx.inclusions_text || '').trim()) {
                reject(new Error('Not enough booking details for exclusions.'));
                return;
            }
            $.ajax({
                url: absUrl('crm/ajax/ai_suggest_exclusions.php'),
                type: 'POST',
                contentType: 'application/json; charset=utf-8',
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                data: JSON.stringify({
                    context: ctx,
                    context_text: contextText,
                    inclusions_text: ctx.inclusions_text || '',
                    inclusions_html: ctx.inclusions_html || '',
                    notes: ''
                })
            }).done(function (res) {
                if (res && res.success && res.exclusions_html) {
                    resolve(String(res.exclusions_html));
                    return;
                }
                reject(new Error((res && res.message) ? res.message : 'Could not generate exclusions.'));
            }).fail(function (xhr) {
                var msg = 'Could not generate exclusions.';
                try {
                    var j = JSON.parse(xhr.responseText);
                    if (j && j.message) {
                        msg = j.message;
                    }
                } catch (e) { /* ignore */ }
                reject(new Error(msg));
            });
        });
    }

    function writeRichEditorHtmlSilent(selector, html) {
        var $ta = $(selector);
        if (!$ta.length || !html) {
            return false;
        }
        if (selector === '#qed_inclusion' && typeof writeInclusionEditorHtml === 'function') {
            writeInclusionEditorHtml($ta, html);
        } else if ($.fn.summernote && $ta.data('summernote')) {
            $ta.summernote('code', html);
        } else {
            $ta.val(html);
        }
        $ta.val(html);
        try {
            $ta.trigger('change');
        } catch (e) { /* ignore */ }
        return true;
    }

    function maybeAutoGenerateInclusionsExclusions() {
        if (qAutoAiInclExclState.running) {
            return;
        }

        // Edit / continue-saved pages only — never key off live autosave #q_id.
        if (!isAutoAiInclExclEnabledForPage()) {
            return;
        }

        if (isAutoAiInclExclDone()) {
            // Recover from a stale "done" flag when AI content never landed.
            if (!quotationHasAiInclExclMarkers() && !hasSubstantialNonAutoInclusion()) {
                clearAutoAiInclExclDone();
            } else {
                return;
            }
        }

        if (quotationAlreadyHasInclExclContent()) {
            markAutoAiInclExclDone();
            return;
        }
        if (!hasEnoughContextForAutoAiInclExcl()) {
            return;
        }

        qAutoAiInclExclState.running = true;
        ensureInclExclEditorsReadyForAutoAi();
        showAutoAiInclExclOverlay('AI is preparing professional lists from your quotation details…');

        // Collect latest flight / hotel / itinerary context inside the fetch helpers
        // (same APIs + prompts as the AI Generate buttons).
        fetchAiInclusionsHtmlSilent().then(function (inclHtml) {
            showAutoAiInclExclOverlay('Inserting inclusions, then generating exclusions…');
            if (!applySilentAiInclusionsHtml(inclHtml)) {
                throw new Error('Could not populate the Inclusions editor.');
            }
            return new Promise(function (resolve) {
                window.setTimeout(resolve, 320);
            }).then(function () {
                showAutoAiInclExclOverlay('Generating exclusions from your inclusions…');
                return fetchAiExclusionsHtmlSilent();
            });
        }).then(function (exclHtml) {
            if (!applySilentAiExclusionsHtml(exclHtml)) {
                throw new Error('Could not populate the Exclusions editor.');
            }
            // Only mark completed after both editors are populated successfully.
            markAutoAiInclExclDone();
            try {
                saveFormDraftToStorage();
            } catch (e1) { /* ignore */ }
            hideAutoAiInclExclOverlay();
            qAutoAiInclExclState.running = false;
            if (typeof qCrmToast === 'function') {
                qCrmToast('Inclusions and exclusions generated from your quotation details.', 'success');
            }
            $('#qAlert').html(
                '<div class="alert alert-success"><i class="fas fa-check-circle mr-1"></i> ' +
                'AI inclusions and exclusions were generated automatically. You can refine them with AI Generate anytime.</div>'
            );
        }).catch(function (err) {
            hideAutoAiInclExclOverlay();
            qAutoAiInclExclState.running = false;
            // Do not mark done on failure — allow retry on next visit to this step.
            var msg = (err && err.message) ? err.message : 'Automatic AI generation failed.';
            if (typeof qCrmToast === 'function') {
                qCrmToast(msg + ' You can use AI Generate manually.', 'error');
            }
        });
    }

    function openFullItineraryModal() {
        var days = snapshotItinerary();
        var baseDate = $('#q_tentative_date').val();
        var dest = getItineraryDestinationLabel();
        var $list = $('#qFullItineraryList').empty();
        var currentIdx = activeItineraryDayIndex;

        $('#qFullItineraryModalSub').text(
            (dest ? dest + ' · ' : '') +
            (days.length ? (days.length + (days.length === 1 ? ' day' : ' days')) : 'No days yet') +
            ' — click a day to edit'
        );

        if (!days.length) {
            $list.append('<div class="q-full-itin-empty">No itinerary days yet. Set nights or load a package first.</div>');
            $('#qFullItineraryModal').modal('show');
            return;
        }

        days.forEach(function (day, i) {
            day = normalizeItineraryDay(day || {});
            var heading = fmtItineraryDayHeading(baseDate, i, i + 1);
            var dateOnly = heading.indexOf('|') >= 0
                ? heading.replace(/^Day\s+\d+\s*\|\s*/i, '').trim()
                : heading;
            var title = (day.title || '').trim() || ('Day ' + (i + 1));
            var desc = stripHtmlText(day.description || '');
            if (desc.length > 180) {
                desc = desc.slice(0, 180).replace(/\s+\S*$/, '') + '…';
            }
            var overnight = (day.overnight || '').trim();
            var meal = (day.meal || '').trim();
            var dayImage = (day.image || '').trim();
            var metaHtml = '';
            if (overnight) {
                metaHtml += '<span><i class="fas fa-bed"></i> Overnight Stay: ' + esc(overnight) + '</span>';
            }
            if (meal) {
                metaHtml += '<span><i class="fas fa-utensils"></i> Meal: ' + esc(meal) + '</span>';
            }
            var $item = $(
                '<button type="button" class="q-full-itin-item' + (i === currentIdx ? ' is-current' : '') + (dayImage ? ' has-photo' : '') + '" data-day-index="' + i + '">' +
                '<div class="q-full-itin-item-body">' +
                '<div class="q-full-itin-item-top">' +
                '<span class="q-full-itin-item-day">Day ' + (i + 1) + '</span>' +
                '<span class="q-full-itin-item-date"></span>' +
                '</div>' +
                '<div class="q-full-itin-item-title"></div>' +
                (desc ? '<p class="q-full-itin-item-desc"></p>' : '') +
                (metaHtml ? '<div class="q-full-itin-item-meta">' + metaHtml + '</div>' : '') +
                '</div>' +
                (dayImage
                    ? '<div class="q-full-itin-item-photo"><img alt=""></div>'
                    : '') +
                '</button>'
            );
            $item.find('.q-full-itin-item-date').text(dateOnly);
            $item.find('.q-full-itin-item-title').text(title);
            if (desc) {
                $item.find('.q-full-itin-item-desc').text(desc);
            }
            if (dayImage) {
                $item.find('.q-full-itin-item-photo img').attr({
                    src: absUrl(dayImage),
                    alt: title
                });
            }
            $list.append($item);
        });

        $('#qFullItineraryModal').modal('show');
    }

    function initAISuggestDay() {
        $(document).on('click', '.q-day-ai-btn', function (e) {
            e.preventDefault();
            openDayAiModal($(this).closest('.q-day-card'));
        });

        $(document).on('click', '.q-day-svc-option', function (e) {
            e.preventDefault();
            var $opt = $(this);
            var $dd = $opt.closest('.q-day-svc-dd');
            var $card = $opt.closest('.q-day-card');
            var kind = String($dd.attr('data-svc') || '');
            var val = normalizeDayServiceMode($opt.attr('data-svc-value'));
            if (!kind || !$card.length) {
                return;
            }
            var $input = $card.find('.q-day-' + kind);
            // Toggle off if the same option is clicked again.
            if (normalizeDayServiceMode($input.val()) === val) {
                val = '';
            }
            $input.val(val);
            syncDayServiceControl($card, kind);
            try {
                saveFormDraftToStorage();
            } catch (err) { /* ignore */ }
        });

        $(document).on('click', '.q-day-add-btn, .q-day-add-after', function (e) {
            e.preventDefault();
            var idx = parseInt($(this).closest('.q-day-card').attr('data-day-index'), 10);
            insertItineraryDayAfter(idx);
        });

        $(document).on('click', '.q-day-remove', function (e) {
            e.preventDefault();
            var $cards = $('#qItineraryDays .q-day-card');
            if ($cards.length <= 1) {
                qCrmToast('At least one itinerary day is required.', 'error');
                return;
            }
            var idx = parseInt($(this).closest('.q-day-card').attr('data-day-index'), 10);
            var dayNo = isNaN(idx) ? '' : String(idx + 1);
            qCrmConfirm({
                title: 'Remove Itinerary Day?',
                message: dayNo
                    ? ('Are you sure you want to remove Day ' + dayNo + ' from the itinerary? Later days will be renumbered. This action cannot be undone.')
                    : 'Are you sure you want to remove this day from the itinerary? Later days will be renumbered. This action cannot be undone.',
                confirmText: 'Yes, Remove',
                cancelText: 'Cancel',
                variant: 'danger',
                icon: 'fas fa-trash-alt'
            }).then(function (ok) {
                if (!ok) {
                    return;
                }
                try {
                    removeItineraryDay(idx);
                    qCrmToast(dayNo ? ('Day ' + dayNo + ' removed from the itinerary.') : 'Itinerary day removed.', 'success');
                } catch (err) {
                    if (window.console && console.error) {
                        console.error(err);
                    }
                    qCrmToast('Could not remove the itinerary day. Please try again.', 'error');
                }
            });
        });

        $(document).on('click', '.q-day-jump', function (e) {
            e.preventDefault();
            var idx = parseInt($(this).attr('data-day-index'), 10);
            showItineraryDay(idx, { scroll: true });
        });

        $(document).on('click', '.q-view-full-itinerary, #qViewFullItineraryBtn', function (e) {
            e.preventDefault();
            openFullItineraryModal();
        });

        $(document).on('click', '.q-full-itin-item', function (e) {
            e.preventDefault();
            var idx = parseInt($(this).attr('data-day-index'), 10);
            $('#qFullItineraryModal').modal('hide');
            expandWizardSection(4);
            showItineraryDay(idx, { scroll: true });
        });

        $(document).on('change input', '[name=destination]', function () {
            var dest = getItineraryDestinationLabel();
            $('#qItineraryDays .q-day-head-sub').text(dest || 'Destination');
            scheduleSyncReturnAirfareInclusion(true);
        });

        $('#qDayAiGenerate').on('click', function () {
            if (!dayAiTargetCard || !dayAiTargetCard.length) {
                alert('Please select a day first.');
                return;
            }
            requestAIDaySuggestion(dayAiTargetCard, $('#qDayAiPrompt').val());
        });

        $('#qDayAiPrompt').on('keydown', function (e) {
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                e.preventDefault();
                $('#qDayAiGenerate').trigger('click');
            }
        });

        $('#qDayAiModal').on('hidden.bs.modal', function () {
            dayAiTargetCard = null;
            $('#qDayAiPrompt').val('');
            $('#qDayAiGenerate').prop('disabled', false).html('<i class="fas fa-bolt mr-1"></i> Generate');
        });

        $(document).on('click', '#qAiInclusionsInlineBtn', function (e) {
            e.preventDefault();
            e.stopPropagation();
            openAiInclusionsModal();
        });

        $(document).on('click', '.q-incl-travel-insurance, #qAddTravelInsurance', function (e) {
            e.stopPropagation();
        });

        $(document).on('change', '#qAddTravelInsurance', function (e) {
            e.stopPropagation();
            syncTravelInsuranceInclusion(true);
            try {
                saveFormDraftToStorage();
            } catch (err) { /* ignore */ }
        });

        $('#qAiInclGenerate, #qAiInclRegenerate').on('click', function () {
            requestAiInclusionsGenerate();
        });

        $('#qAiInclUse').on('click', function () {
            applyAiInclusionsToEditor();
        });

        $('#qAiInclusionsModal').on('hidden.bs.modal', function () {
            $('#qAiInclGenerate').prop('disabled', false).html('<i class="fas fa-bolt mr-1"></i> Generate Inclusions');
        });

        $(document).on('click', '#qAiExclusionsInlineBtn', function (e) {
            e.preventDefault();
            e.stopPropagation();
            openAiExclusionsModal();
        });

        $('#qAiExclGenerate, #qAiExclRegenerate').on('click', function () {
            requestAiExclusionsGenerate();
        });

        $('#qAiExclUse').on('click', function () {
            applyAiExclusionsToEditor();
        });

        $('#qAiExclusionsModal').on('hidden.bs.modal', function () {
            $('#qAiExclGenerate').prop('disabled', false).html('<i class="fas fa-bolt mr-1"></i> Generate Exclusions');
        });
    }

    /* ------------------------------------------------------------------ */
    /* Image picker (uploads to server)                                    */
    /* ------------------------------------------------------------------ */
    function updateDayImagePreview($card, url) {
        var $wrap = $card.find('.q-img-preview-wrap');
        var $img = $card.find('.q-img-preview');
        var $empty = $card.find('.q-img-preview-empty');
        if (url) {
            $img.attr('src', absUrl(url)).show();
            $empty.hide();
            $wrap.addClass('has-image');
            $card.find('.q-day-image-count').text('1 Image');
        } else {
            $img.attr('src', '').hide();
            $empty.show();
            $wrap.removeClass('has-image');
            $card.find('.q-day-image-count').text('0 Image');
        }
    }

    window.qUpdateDayImagePreview = updateDayImagePreview;
    window.qQuotationAbsUrl = absUrl;

    var $imgInput = $('<input type="file" accept="image/*" style="display:none">').appendTo('body');
    var $imgTargetCard = null;

    $(document).on('click', '.q-choose-image', function () {
        $imgTargetCard = $(this).closest('.q-day-card');
        $imgInput.val('').trigger('click');
    });

    $imgInput.on('change', function () {
        if (!this.files || !this.files[0] || !$imgTargetCard) return;
        var fd = new FormData();
        fd.append('image', this.files[0]);
        var $card = $imgTargetCard;
        $.ajax({
            url: 'crm/ajax/upload_quotation_image.php',
            type: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            dataType: 'json'
        }).done(function (res) {
            if (res && res.success && res.url) {
                if (typeof setItineraryDayImage === 'function') {
                    setItineraryDayImage($card, res.url, 'manual');
                } else {
                    $card.find('.q-day-image').val(res.url);
                    $card.attr('data-image-source', 'manual');
                    updateDayImagePreview($card, res.url);
                }
            } else {
                alert((res && res.message) || 'Upload failed.');
            }
        }).fail(function () {
            alert('Upload failed.');
        });
    });

    // Expose for itinerary image search module (manual select / clear).
    window.qSetItineraryDayImage = setItineraryDayImage;
    window.qApplyStaticItineraryEndpointImages = applyStaticItineraryEndpointImages;

    /* ------------------------------------------------------------------ */
    /* Custom cost rows + multi option pricing sheets                      */
    /* ------------------------------------------------------------------ */
    var qPricingOptionsState = {};
    var qExtraCostTargetCatId = '';

    function openExtraCostModal(catId) {
        qExtraCostTargetCatId = String(catId || '');
        if (!qExtraCostTargetCatId) {
            return;
        }
        $('#qExtraCostError').addClass('d-none').text('');
        $('#qExtraCostName').val('');
        $('#qExtraCostAmount').val('');
        $('#qExtraCostModal').modal('show');
    }

    function saveExtraCostFromModal() {
        var id = String(qExtraCostTargetCatId || '');
        var name = $.trim($('#qExtraCostName').val() || '');
        var amountRaw = $.trim($('#qExtraCostAmount').val() || '');
        var amount = parseFloat(amountRaw);
        var $err = $('#qExtraCostError');
        if (!id) {
            $err.removeClass('d-none').text('No pricing option selected.');
            return;
        }
        if (!name) {
            $err.removeClass('d-none').text('Please enter a name.');
            $('#qExtraCostName').trigger('focus');
            return;
        }
        if (amountRaw === '' || isNaN(amount) || amount < 0) {
            $err.removeClass('d-none').text('Please enter a valid amount.');
            $('#qExtraCostAmount').trigger('focus');
            return;
        }
        snapshotPricingSheets();
        if (!qPricingOptionsState[id]) {
            qPricingOptionsState[id] = defaultPricingSheetState();
        }
        qPricingOptionsState[id].custom = (qPricingOptionsState[id].custom || []).filter(customCostRowHasData);
        qPricingOptionsState[id].custom.push({
            label: formatExtraCostDisplayName(name),
            amount: Math.round(amount * 100) / 100
        });
        $('#qExtraCostModal').modal('hide');
        // Skip DOM snapshot — new row exists only in state until re-render.
        renderPricingSheets({ skipSnapshot: true });
        saveFormDraftToStorage();
    }

    function formatExtraCostDisplayName(name) {
        name = String(name || '').trim().replace(/\s+/g, ' ');
        if (!name) {
            return '';
        }
        return name.replace(/\b([a-z])/g, function (m, c) {
            return c.toUpperCase();
        });
    }

    function customCostRowHtml(data) {
        data = data || {};
        if (!customCostRowHasData(data)) {
            return '<div class="q-custom-cost q-custom-cost-empty q-pricing-amount-cell" aria-hidden="true"></div>';
        }
        var label = String(data.label || '').trim();
        var amount = data.amount != null ? data.amount : '';
        return '' +
            '<div class="q-pricing-amount-cell has-supplier has-ico has-remove q-custom-cost">' +
            '<span class="q-pricing-row-ico" aria-hidden="true"><i class="fas fa-tag"></i></span>' +
            '<input type="text" class="q-pricing-detail-name cc-label" placeholder="Cost name" value="' + esc(label) + '" title="' + esc(label) + '" aria-label="Extra cost name">' +
            '<span class="q-pricing-supplier-name is-empty" aria-hidden="true"></span>' +
            '<div class="q-pricing-amount-input-wrap q-price-field">' +
            '<span class="q-pricing-inr" aria-hidden="true">₹</span>' +
            '<input type="number" step="0.01" class="form-control form-control-sm cost-input q-cost cc-amount" value="' + esc(amount) + '" placeholder="0" aria-label="Extra cost amount">' +
            '</div>' +
            '<div class="q-pricing-amount-action">' +
            '<button type="button" class="btn q-pricing-supplier-remove q-custom-cost-remove q-remove" data-remove=".q-custom-cost" title="Remove extra cost" aria-label="Remove">' +
            '<i class="fas fa-times" aria-hidden="true"></i></button>' +
            '</div>' +
            '</div>';
    }

    function defaultPricingSheetState() {
        return {
            fixed: {
                flight_train: '',
                land: '',
                hotel: '',
                transport: '',
                visa: '',
                travel_insurance: ''
            },
            fixed_parts: {},
            row_labels: {},
            custom: [],
            user_edited: { flight_train: 0, hotel: 0, land: 0 },
            profit_percent: '',
            profit_amount: '',
            profit_source: '',
            price_per_adult: '',
            price_per_adult_edited: 0,
            hide_gst: 0,
            hide_tcs: 0,
            gst_percent: 5,
            tcs_percent: 2
        };
    }

    function normalizeOptionTourTax(src) {
        src = src || {};
        var gstPct = parseFloat(src.gst_percent);
        if (isNaN(gstPct) || gstPct < 0) {
            gstPct = 5;
        }
        var tcsPct = parseFloat(src.tcs_percent);
        if (isNaN(tcsPct) || tcsPct < 0) {
            tcsPct = 2;
        }
        return {
            hide_gst: parseInt(src.hide_gst, 10) === 1 ? 1 : 0,
            hide_tcs: parseInt(src.hide_tcs, 10) === 1 ? 1 : 0,
            gst_percent: gstPct,
            tcs_percent: tcsPct
        };
    }

    function pricingStateFromSavedOption(opt, fallbackTax) {
        opt = opt || {};
        var taxSrc = (opt.tour_cost && typeof opt.tour_cost === 'object') ? opt.tour_cost : opt;
        var hasExplicitTax =
            (opt.hide_gst != null && opt.hide_gst !== '') ||
            (opt.hide_tcs != null && opt.hide_tcs !== '') ||
            (opt.gst_percent != null && opt.gst_percent !== '') ||
            (opt.tcs_percent != null && opt.tcs_percent !== '') ||
            (opt.tour_cost && (
                (opt.tour_cost.hide_gst != null && opt.tour_cost.hide_gst !== '') ||
                (opt.tour_cost.hide_tcs != null && opt.tour_cost.hide_tcs !== '') ||
                (opt.tour_cost.gst_percent != null && opt.tour_cost.gst_percent !== '') ||
                (opt.tour_cost.tcs_percent != null && opt.tour_cost.tcs_percent !== '')
            ));
        var tax = normalizeOptionTourTax(hasExplicitTax ? {
            hide_gst: taxSrc.hide_gst != null ? taxSrc.hide_gst : opt.hide_gst,
            hide_tcs: taxSrc.hide_tcs != null ? taxSrc.hide_tcs : opt.hide_tcs,
            gst_percent: taxSrc.gst_percent != null ? taxSrc.gst_percent : opt.gst_percent,
            tcs_percent: taxSrc.tcs_percent != null ? taxSrc.tcs_percent : opt.tcs_percent
        } : (fallbackTax || {
            hide_gst: $('#q_hide_gst_note').is(':checked') ? 1 : 0,
            hide_tcs: $('#q_hide_tcs').is(':checked') ? 1 : 0,
            gst_percent: (typeof qTourCostState !== 'undefined' && qTourCostState) ? qTourCostState.gst_percent : 5,
            tcs_percent: (typeof qTourCostState !== 'undefined' && qTourCostState) ? qTourCostState.tcs_percent : 2
        }));
        return {
            fixed: opt.fixed || {},
            fixed_parts: opt.fixed_parts || {},
            row_labels: opt.row_labels || {},
            custom: Array.isArray(opt.custom) ? opt.custom : [],
            user_edited: opt.user_edited || {},
            profit_percent: opt.profit_percent != null ? opt.profit_percent : '',
            profit_amount: opt.profit_amount != null ? opt.profit_amount : '',
            profit_source: opt.profit_source === 'amount' || opt.profit_source === 'percent' ? opt.profit_source : '',
            price_per_adult: opt.price_per_adult != null ? opt.price_per_adult : '',
            price_per_adult_edited: parseInt(opt.price_per_adult_edited, 10) === 1 ? 1 : 0,
            hide_gst: tax.hide_gst,
            hide_tcs: tax.hide_tcs,
            gst_percent: tax.gst_percent,
            tcs_percent: tax.tcs_percent
        };
    }

    function readSheetTourTaxState($sheet) {
        if ($sheet && $sheet.length) {
            var catId = String($sheet.attr('data-cat-id') || '');
            var st = (catId && qPricingOptionsState[catId]) ? qPricingOptionsState[catId] : {};
            var $gstSw = $sheet.find('.q-tour-gst-rate-switch').first();
            var $tcsSw = $sheet.find('.q-tour-tcs-rate-switch').first();
            var $gstIn = $sheet.find('.q-tour-gst-input').first();
            var $tcsIn = $sheet.find('.q-tour-tcs-input').first();
            var hideGst = $gstSw.length ? ($gstSw.is(':checked') ? 0 : 1) : (parseInt(st.hide_gst, 10) === 1 ? 1 : 0);
            var hideTcs = $tcsSw.length ? ($tcsSw.is(':checked') ? 0 : 1) : (parseInt(st.hide_tcs, 10) === 1 ? 1 : 0);
            var gstPct = $gstIn.length ? parseFloat($gstIn.val()) : parseFloat(st.gst_percent);
            var tcsPct = $tcsIn.length ? parseFloat($tcsIn.val()) : parseFloat(st.tcs_percent);
            return normalizeOptionTourTax({
                hide_gst: hideGst,
                hide_tcs: hideTcs,
                gst_percent: !isNaN(gstPct) ? gstPct : st.gst_percent,
                tcs_percent: !isNaN(tcsPct) ? tcsPct : st.tcs_percent
            });
        }
        return normalizeOptionTourTax({
            hide_gst: $('#q_hide_gst_note').is(':checked') ? 1 : 0,
            hide_tcs: $('#q_hide_tcs').is(':checked') ? 1 : 0,
            gst_percent: qTourCostState.gst_percent,
            tcs_percent: qTourCostState.tcs_percent
        });
    }

    function writeSheetTourTaxState($sheet, tax) {
        tax = normalizeOptionTourTax(tax);
        if ($sheet && $sheet.length) {
            var catId = String($sheet.attr('data-cat-id') || '');
            if (catId) {
                if (!qPricingOptionsState[catId]) {
                    qPricingOptionsState[catId] = defaultPricingSheetState();
                }
                qPricingOptionsState[catId].hide_gst = tax.hide_gst;
                qPricingOptionsState[catId].hide_tcs = tax.hide_tcs;
                qPricingOptionsState[catId].gst_percent = tax.gst_percent;
                qPricingOptionsState[catId].tcs_percent = tax.tcs_percent;
            }
        }
        return tax;
    }

    function syncActiveTourTaxMastersFromSheet($sheet) {
        if (!$sheet || !$sheet.length) {
            return;
        }
        var sheetId = String($sheet.attr('data-cat-id') || '');
        var activeId = String(qActiveHotelCategoryId || '');
        if (!$sheet.hasClass('is-active') && sheetId && activeId && sheetId !== activeId) {
            return;
        }
        var tax = readSheetTourTaxState($sheet);
        $('#q_hide_gst_note').prop('checked', !!tax.hide_gst);
        $('#q_hide_tcs').prop('checked', !!tax.hide_tcs);
        qTourCostState.gst_percent = tax.gst_percent;
        qTourCostState.tcs_percent = tax.tcs_percent;
    }

    function collectSheetStateFromDom($sheet) {
        var fixed = {};
        var fixedParts = {};
        var editedFlags = {};
        var rowLabels = {};
        $sheet.find('.q-cost').each(function () {
            var $c = $(this);
            if ($c.hasClass('cc-amount')) return;
            var key = String($c.data('key') || '');
            if (!key) return;
            if ($c.attr('type') === 'hidden') {
                if (fixed[key] == null || fixed[key] === '') {
                    fixed[key] = $c.val();
                }
                if ($c.attr('data-user-edited') === '1') {
                    editedFlags[key] = 1;
                }
                return;
            }
            if (!fixedParts[key]) {
                fixedParts[key] = [];
            }
            var partIdx = parseInt($c.attr('data-part-index'), 10);
            if (isNaN(partIdx) || partIdx < 0) {
                partIdx = fixedParts[key].length;
            }
            fixedParts[key][partIdx] = $c.val();
            if ($c.attr('data-user-edited') === '1') {
                editedFlags[key] = 1;
            }
        });
        $sheet.find('.q-pricing-amount-cell[data-cost-key]').each(function () {
            var $cell = $(this);
            if ($cell.hasClass('q-custom-cost') || $cell.hasClass('q-pricing-add-cell')) {
                return;
            }
            var key = String($cell.attr('data-cost-key') || '');
            if (!key) {
                return;
            }
            var partIdx = parseInt($cell.attr('data-part-index'), 10);
            if (isNaN(partIdx) || partIdx < 0) {
                partIdx = 0;
            }
            var $detail = $cell.find('input.q-pricing-detail-name');
            var $supplier = $cell.find('input.q-pricing-supplier-name');
            if (!$detail.length && !$supplier.length) {
                return;
            }
            if (!rowLabels[key]) {
                rowLabels[key] = [];
            }
            var detailEdited = $detail.attr('data-user-edited') === '1';
            var supplierEdited = $supplier.attr('data-user-edited') === '1';
            rowLabels[key][partIdx] = {
                detail: $detail.length ? String($detail.val() || '') : '',
                supplier: $supplier.length ? String($supplier.val() || '') : '',
                locked: (detailEdited || supplierEdited) ? 1 : 0
            };
        });
        Object.keys(fixedParts).forEach(function (key) {
            var sum = 0;
            var hasAny = false;
            (fixedParts[key] || []).forEach(function (val) {
                var n = parseFloat(val);
                if (!isNaN(n)) {
                    sum += n;
                    hasAny = true;
                }
            });
            fixed[key] = hasAny ? String(Math.round(sum * 100) / 100) : '';
        });
        var custom = [];
        $sheet.find('.q-custom-cost').each(function () {
            if ($(this).hasClass('q-custom-cost-empty')) {
                return;
            }
            custom.push({
                label: $(this).find('.cc-label').val(),
                amount: $(this).find('.cc-amount').val()
            });
        });
        var taxState = readSheetTourTaxState($sheet);
        return {
            fixed: fixed,
            fixed_parts: fixedParts,
            row_labels: rowLabels,
            custom: custom,
            user_edited: {
                flight_train: editedFlags.flight_train ? 1 : 0,
                hotel: editedFlags.hotel ? 1 : 0,
                land: editedFlags.land ? 1 : 0
            },
            profit_percent: $sheet.find('.q-sheet-profit-percent').val() || '',
            profit_amount: $sheet.find('.q-sheet-profit-amount').val() || '',
            profit_source: ($sheet.attr('data-profit-source') === 'amount' || $sheet.attr('data-profit-source') === 'percent') ? $sheet.attr('data-profit-source') : '',
            price_per_adult: $sheet.find('.q-sheet-price-per-adult').val() || '',
            price_per_adult_edited: $sheet.find('.q-sheet-price-per-adult').attr('data-user-edited') === '1' ? 1 : 0,
            hide_gst: taxState.hide_gst,
            hide_tcs: taxState.hide_tcs,
            gst_percent: taxState.gst_percent,
            tcs_percent: taxState.tcs_percent
        };
    }

    function snapshotPricingSheets() {
        $('#qPricingSheetsHost .q-pricing-option-sheet').each(function () {
            var id = String($(this).attr('data-cat-id') || '');
            if (!id) return;
            qPricingOptionsState[id] = collectSheetStateFromDom($(this));
        });
    }

    function hotelTotalForCategory(cat) {
        var hotelTotal = 0;
        (cat.hotels || []).forEach(function (h) {
            var v = parseFloat(h.rate);
            if (!isNaN(v)) hotelTotal += v;
        });
        return hotelTotal;
    }

    function pricingFixedCostKeys() {
        return [
            { key: 'flight_train', label: 'Flight / Train', icon: 'fas fa-plane' },
            { key: 'land', label: 'Land', icon: 'fas fa-bus' },
            { key: 'hotel', label: 'Hotel', icon: 'fas fa-bed' },
            { key: 'transport', label: 'Transport', icon: 'fas fa-mountain' },
            { key: 'visa', label: 'Visa', icon: 'fas fa-passport' },
            { key: 'travel_insurance', label: 'Insurance', icon: 'fas fa-shield-alt' }
        ];
    }

    function pricingCostHasAmount(val) {
        var n = parseFloat(val);
        return !isNaN(n) && n > 0;
    }

    function getItineraryLandTotal() {
        try {
            var meta = typeof collectItineraryMeta === 'function' ? collectItineraryMeta() : {};
            var entries = typeof normalizeItinerarySupplierEntries === 'function'
                ? normalizeItinerarySupplierEntries(meta)
                : [];
            var total = 0;
            (entries || []).forEach(function (item) {
                var rate = parseFloat(item && item.rate);
                if (!isNaN(rate) && rate > 0) {
                    total += rate;
                }
            });
            return total;
        } catch (e) {
            return 0;
        }
    }

    function customCostRowHasData(row) {
        if (!row) {
            return false;
        }
        var label = String(row.label || '').trim();
        return !!label || pricingCostHasAmount(row.amount);
    }

    /** Only show pricing rows that already have rates from earlier sections (or saved amounts). */
    function getVisiblePricingFixedKeys(cats, statesByCatId) {
        cats = cats || [];
        statesByCatId = statesByCatId || {};
        var flightTotal = sumNumericFields('#qFlightRows .f-fare');
        var hasFlightRate = flightTotal > 0;
        var landFromItin = getItineraryLandTotal() > 0;
        var anyHotelRate = cats.some(function (cat) {
            return hotelTotalForCategory(cat) > 0;
        });
        var saved = {};
        pricingFixedCostKeys().forEach(function (row) {
            saved[row.key] = false;
        });
        cats.forEach(function (cat) {
            var st = statesByCatId[cat.id] || qPricingOptionsState[cat.id] || defaultPricingSheetState();
            var fixed = st.fixed || {};
            Object.keys(saved).forEach(function (key) {
                if (pricingCostHasAmount(fixed[key])) {
                    saved[key] = true;
                }
            });
        });
        Object.keys(qPricingOptionsState || {}).forEach(function (id) {
            var fixed = (qPricingOptionsState[id] || {}).fixed || {};
            Object.keys(saved).forEach(function (key) {
                if (pricingCostHasAmount(fixed[key])) {
                    saved[key] = true;
                }
            });
        });

        return pricingFixedCostKeys().filter(function (row) {
            if (row.key === 'flight_train') {
                return saved.flight_train || hasFlightRate;
            }
            if (row.key === 'hotel') {
                return saved.hotel || anyHotelRate;
            }
            if (row.key === 'land') {
                return saved.land || landFromItin;
            }
            return !!saved[row.key];
        });
    }

    function getVisibleCustomCosts(state) {
        return ((state && state.custom) || []).filter(customCostRowHasData);
    }

    /** Extra costs shown in the matrix (filled rows only; add via modal). */
    function getRenderableCustomCosts(state) {
        return getVisibleCustomCosts(state);
    }

    function getMatrixCustomLabels(cats, maxCustom) {
        maxCustom = Math.max(0, parseInt(maxCustom, 10) || 0);
        cats = cats || [];
        var labels = [];
        var activeCustoms = getVisibleCustomCosts(qPricingOptionsState[qActiveHotelCategoryId] || {});
        for (var i = 0; i < maxCustom; i++) {
            var label = '';
            if (activeCustoms[i] && String(activeCustoms[i].label || '').trim()) {
                label = String(activeCustoms[i].label).trim();
            }
            if (!label) {
                cats.some(function (cat) {
                    var row = getVisibleCustomCosts(qPricingOptionsState[cat.id] || {})[i];
                    if (row && String(row.label || '').trim()) {
                        label = String(row.label).trim();
                        return true;
                    }
                    return false;
                });
            }
            labels.push(label || 'Extra Cost');
        }
        return labels;
    }

    function pricingOptionBadge(idx, isActive) {
        if (isActive) {
            return '<span class="q-pricing-option-badge is-selected"><i class="fas fa-check"></i> Selected</span>';
        }
        if (idx === 0) {
            return '<span class="q-pricing-option-badge"><i class="fas fa-wallet"></i> Budget</span>';
        }
        if (idx === 1) {
            return '<span class="q-pricing-option-badge"><i class="fas fa-star"></i> Popular</span>';
        }
        return '';
    }

    function pricingOptionTitle(cat, idx) {
        var base = defaultHotelCategoryLabel(idx);
        var label = String(cat.label || '').trim();
        var optionStar = normalizeOptionStar(cat && cat.option_star);
        if (!label || /^Option\s+\d+$/i.test(label) || /^Option\s+0?\d+$/i.test(label)) {
            if (optionStar) {
                return base + ' — ' + optionStarCategoryLabel(optionStar);
            }
            return base;
        }
        if (optionStar) {
            return label + ' — ' + optionStarCategoryLabel(optionStar);
        }
        return label;
    }

    /** Instantly sync Final Cost card headings with each option's star category. */
    function refreshPricingOptionTitles() {
        var $host = $('#qPricingSheetsHost');
        if (!$host.length) {
            return;
        }
        var data = collectHotelCategories();
        var cats = data.categories || [];
        cats.forEach(function (cat, idx) {
            var id = String(cat.id || '');
            if (!id) {
                return;
            }
            var title = pricingOptionTitle(cat, idx);
            $host.find('.q-pricing-option-sheet').filter(function () {
                return String($(this).attr('data-cat-id') || '') === id;
            }).find('.q-pricing-option-hd-meta > h4').first().text(title);
        });
    }

    function uniquePricingSupplierNames(names) {
        var seen = {};
        var out = [];
        (names || []).forEach(function (name) {
            name = String(name || '').trim();
            if (!name) {
                return;
            }
            var key = name.toLowerCase();
            if (seen[key]) {
                return;
            }
            seen[key] = 1;
            out.push(name);
        });
        return out;
    }

    function readPricingSupplierNameFromSelect($sel) {
        if (!$sel || !$sel.length) {
            return '';
        }
        var supplierVal = String($sel.val() || '').trim();
        if (!supplierVal || supplierVal === '__create__') {
            return '';
        }
        var supplierName = String($sel.find('option:selected').attr('data-name') || $sel.find('option:selected').text() || '').trim();
        if (!supplierName || supplierName === 'Select' || supplierName === 'Select supplier' || supplierName.indexOf('Create new') === 0) {
            return '';
        }
        return supplierName;
    }

    function pricingAirportCodeFromPlace(place) {
        place = String(place || '').trim();
        if (!place) {
            return '';
        }
        var paren = place.match(/\(([A-Za-z0-9]{2,4})\)\s*$/);
        if (paren) {
            return paren[1].toUpperCase();
        }
        if (/^[A-Za-z0-9]{2,4}$/.test(place)) {
            return place.toUpperCase();
        }
        var tokens = place.split(/[\s,\/\-–—]+/).filter(Boolean);
        var last = tokens.length ? tokens[tokens.length - 1] : '';
        if (/^[A-Za-z0-9]{2,4}$/.test(last)) {
            return last.toUpperCase();
        }
        return place;
    }

    function pricingFlightRouteLabel(f) {
        var fromCode = pricingAirportCodeFromPlace(f && f.from);
        var toCode = pricingAirportCodeFromPlace(f && f.to);
        if (fromCode && toCode) {
            return fromCode + '-' + toCode;
        }
        return fromCode || toCode || '';
    }

    /** Build IXR-BLR-COK (connecting) or IXR-COK (direct) from journey segments. */
    function pricingCombinedFlightRouteLabel(segments) {
        var codes = [];
        (segments || []).forEach(function (f, i) {
            var fromCode = pricingAirportCodeFromPlace(f && f.from);
            var toCode = pricingAirportCodeFromPlace(f && f.to);
            if (i === 0) {
                if (fromCode) {
                    codes.push(fromCode);
                }
                if (toCode) {
                    codes.push(toCode);
                }
                return;
            }
            if (fromCode && codes.length && codes[codes.length - 1] !== fromCode) {
                codes.push(fromCode);
            } else if (fromCode && !codes.length) {
                codes.push(fromCode);
            }
            if (toCode) {
                codes.push(toCode);
            }
        });
        return codes.join('-');
    }

    /**
     * Group flat flight rows into onward/return journeys for Pricing display.
     * Connecting segments of the same journey become one entry.
     */
    function pricingGroupFlightsForPricing(flights) {
        var groups = [];
        var current = null;
        (flights || []).forEach(function (f, idx) {
            var d = normalizeFlightData(f);
            var pseudo = current
                ? { rows: current.items.map(function (it) { return normalizeFlightData(it.flight); }) }
                : null;
            if (shouldStartNewFlightGroup(pseudo, d)) {
                if (current) {
                    groups.push(current);
                }
                current = { items: [{ flight: f, index: idx }] };
            } else {
                current.items.push({ flight: f, index: idx });
            }
        });
        if (current) {
            groups.push(current);
        }
        return groups;
    }

    function pricingJoinDetailSupplier(detail, supplier) {
        detail = String(detail || '').trim();
        supplier = String(supplier || '').trim();
        if (detail && supplier) {
            return detail + ' | ' + supplier;
        }
        return detail || supplier || '';
    }

    function pricingSupplierRateEntriesForKey(key, cat) {
        var entries = [];
        if (key === 'flight_train') {
            var flights = collectFlights();
            pricingGroupFlightsForPricing(flights).forEach(function (group) {
                var segs = (group.items || []).map(function (it) { return it.flight; });
                if (!segs.length) {
                    return;
                }
                var route = pricingCombinedFlightRouteLabel(segs);
                var supplier = '';
                var rateTotal = 0;
                var hasRate = false;
                group.items.forEach(function (it) {
                    var f = it.flight;
                    var segSupplier = String((f && f.supplier) || '').trim();
                    if (!supplier && segSupplier) {
                        supplier = segSupplier;
                    }
                    var rateNum = parseFloat(f && f.fare);
                    if (!isNaN(rateNum) && rateNum > 0) {
                        rateTotal += rateNum;
                        hasRate = true;
                    }
                });
                var name = pricingJoinDetailSupplier(route, supplier);
                if (!hasRate && !name) {
                    return;
                }
                entries.push({
                    detail: route,
                    supplier: supplier,
                    name: name,
                    rate: hasRate ? String(Math.round(rateTotal)) : '',
                    sourceIndex: group.items[0].index
                });
            });
            return entries;
        }
        if (key === 'hotel') {
            var hotels = (cat && Array.isArray(cat.hotels)) ? cat.hotels : [];
            hotels.forEach(function (h, idx) {
                var hotelName = String((h && (h.name || h.hotel_name)) || '').trim();
                var supplier = String((h && (h.supplier || h.supplier_name)) || '').trim();
                var name = pricingJoinDetailSupplier(hotelName, supplier);
                var rateNum = parseFloat(h && h.rate);
                var hasRate = !isNaN(rateNum) && rateNum > 0;
                if (!hasRate && !name) {
                    return;
                }
                entries.push({
                    detail: hotelName,
                    supplier: supplier,
                    name: name,
                    rate: hasRate ? String(Math.round(rateNum)) : '',
                    sourceIndex: idx
                });
            });
            return entries;
        }
        if (key === 'land') {
            $('#qItinerarySupplierRows .q-itin-supplier-row').each(function (idx) {
                var $row = $(this);
                var name = readPricingSupplierNameFromSelect($row.find('.q-itin-supplier'));
                var rateRaw = $.trim($row.find('.q-itin-rate').val() || '');
                var rateNum = parseFloat(rateRaw);
                var hasRate = !isNaN(rateNum) && rateNum > 0;
                if (!hasRate && !name) {
                    return;
                }
                entries.push({
                    detail: '',
                    supplier: name,
                    name: name,
                    rate: hasRate ? String(Math.round(rateNum)) : '',
                    sourceIndex: idx
                });
            });
            if (!entries.length && $('#q_itinerary_supplier').length) {
                var legacyName = readPricingSupplierNameFromSelect($('#q_itinerary_supplier'));
                if (legacyName) {
                    entries.push({
                        detail: '',
                        supplier: legacyName,
                        name: legacyName,
                        rate: '',
                        sourceIndex: 0,
                        legacy: true
                    });
                }
            }
            return entries;
        }
        return entries;
    }

    function pricingSupplierNamesForKey(key, cat) {
        return uniquePricingSupplierNames(pricingSupplierRateEntriesForKey(key, cat).map(function (e) {
            return e.name;
        }));
    }

    function getPricingKeySlotCounts(cats, visibleKeys) {
        var counts = {};
        (visibleKeys || []).forEach(function (row) {
            var max = 1;
            (cats || []).forEach(function (cat) {
                var n = pricingSupplierRateEntriesForKey(row.key, cat).length;
                if (n > max) {
                    max = n;
                }
            });
            counts[row.key] = max;
        });
        return counts;
    }

    function pricingSplitDetailSupplier(combined) {
        combined = String(combined || '').trim();
        if (!combined) {
            return { detail: '', supplier: '' };
        }
        var parts = combined.split(/\s*\|\s*/);
        if (parts.length >= 2) {
            return {
                detail: String(parts[0] || '').trim(),
                supplier: String(parts.slice(1).join(' | ') || '').trim()
            };
        }
        return { detail: '', supplier: combined };
    }

    function pricingAmountCellHtml(opts) {
        opts = opts || {};
        var key = opts.key || '';
        var value = opts.value != null ? opts.value : '';
        var edited = opts.edited ? '1' : '0';
        var synced = opts.synced ? ' q-cost-synced' : '';
        var icon = String(opts.icon || '').trim();
        var partIndex = opts.partIndex != null ? String(opts.partIndex) : '0';
        var sourceIndex = opts.sourceIndex;
        var hasSource = sourceIndex != null && sourceIndex !== '' && !isNaN(parseInt(sourceIndex, 10));
        var detail = String(opts.detail != null ? opts.detail : '').trim();
        var supplier = String(opts.supplier != null ? opts.supplier : '').trim();
        if (!detail && !supplier) {
            var split = pricingSplitDetailSupplier(opts.supplierName);
            detail = split.detail;
            supplier = split.supplier;
        }
        var hasLabel = !!(detail || supplier);
        var removable = !!(opts.removable && hasSource);
        var detailEdited = opts.detailEdited ? '1' : '0';
        var supplierEdited = opts.supplierEdited ? '1' : '0';
        var titleBits = [detail, supplier].filter(Boolean).join(' | ');
        var html = '<div class="q-pricing-amount-cell' +
            (hasLabel ? ' has-supplier' : '') +
            (icon ? ' has-ico' : '') +
            (removable ? ' has-remove' : '') +
            '" data-cost-key="' + esc(key) + '" data-part-index="' + esc(partIndex) + '"' +
            (removable ? ' data-source-index="' + esc(String(sourceIndex)) + '"' : '') + '>';
        html += '<span class="q-pricing-row-ico" aria-hidden="true">' +
            (icon ? '<i class="' + esc(icon) + '"></i>' : '') +
            '</span>';
        html += '<input type="text" class="q-pricing-detail-name' + (detail ? '' : ' is-empty') +
            '" value="' + esc(detail || '') + '" title="' + esc(detail) +
            '" placeholder="Detail" aria-label="Service detail" data-user-edited="' + detailEdited + '">';
        html += '<input type="text" class="q-pricing-supplier-name' + (supplier ? '' : ' is-empty') +
            '" value="' + esc(supplier || '') + '" title="' + esc(titleBits || supplier) +
            '" placeholder="Supplier" aria-label="Supplier name" data-user-edited="' + supplierEdited + '">';
        html += '<div class="q-pricing-amount-input-wrap q-price-field">';
        html += '<span class="q-pricing-inr" aria-hidden="true">₹</span>';
        html += '<input type="number" step="0.01" class="form-control form-control-sm cost-input q-cost' + synced + '" data-key="' + esc(key) + '" data-part-index="' + esc(partIndex) + '" value="' + esc(value) + '" data-user-edited="' + edited + '" placeholder="0">';
        html += '</div>';
        html += '<div class="q-pricing-amount-action">';
        if (removable) {
            html += '<button type="button" class="btn q-pricing-supplier-remove" title="Remove supplier and rate" aria-label="Remove supplier and rate">' +
                '<i class="fas fa-times" aria-hidden="true"></i></button>';
        }
        html += '</div>';
        html += '</div>';
        return html;
    }

    function clearPricingKeySyncedEdits(key, catId) {
        function clearState(st) {
            if (!st) {
                return;
            }
            if (!st.user_edited) {
                st.user_edited = {};
            }
            st.user_edited[key] = 0;
            if (st.fixed_parts && Object.prototype.hasOwnProperty.call(st.fixed_parts, key)) {
                delete st.fixed_parts[key];
            }
            if (st.fixed) {
                st.fixed[key] = '';
            }
        }
        if (key === 'hotel' && catId && qPricingOptionsState[catId]) {
            clearState(qPricingOptionsState[catId]);
            return;
        }
        Object.keys(qPricingOptionsState || {}).forEach(function (id) {
            clearState(qPricingOptionsState[id]);
        });
    }

    function clearPricingSupplierSelect($sel) {
        if (!$sel || !$sel.length) {
            return;
        }
        $sel.val('').trigger('change');
        $sel.data('prevSupplierVal', '');
    }

    /** Remove supplier + rate from the source section that feeds a Pricing row. */
    function removePricingSupplierSource(key, sourceIndex, catId) {
        sourceIndex = parseInt(sourceIndex, 10);
        if (isNaN(sourceIndex) || sourceIndex < 0) {
            return false;
        }
        snapshotPricingSheets();

        if (key === 'flight_train') {
            var $fRows = $('#qFlightRows .q-flight-row');
            var $fRow = $fRows.eq(sourceIndex);
            if (!$fRow.length) {
                return false;
            }
            // Clear fare/supplier for the whole journey (combined Pricing row), not one segment.
            var $card = $fRow.closest('.q-flight-journey-card');
            var $clearRows = $card.length ? $card.find('.q-flight-row') : $fRow;
            if (!$card.length) {
                // Legacy flat rows: clear from this index until the next journey_start.
                $clearRows = $();
                $fRows.each(function (idx) {
                    if (idx < sourceIndex) {
                        return;
                    }
                    if (idx > sourceIndex && $(this).find('.f-journey-start').val() === '1') {
                        return false;
                    }
                    $clearRows = $clearRows.add(this);
                });
            }
            $clearRows.each(function () {
                var $r = $(this);
                $r.find('.f-fare').val('');
                clearPricingSupplierSelect($r.find('.f-supplier'));
            });
            clearPricingKeySyncedEdits(key);
            return true;
        }

        if (key === 'hotel') {
            var catSel = String(catId || '').replace(/\\/g, '\\\\').replace(/"/g, '\\"');
            var $panel = catSel
                ? getHotelCategoryPanels().filter('[data-cat-id="' + catSel + '"]').first()
                : $();
            if (!$panel.length) {
                $panel = getHotelCategoryPanels().filter('.is-active').first();
            }
            if (!$panel.length) {
                $panel = getHotelCategoryPanels().first();
            }
            var $hRows = $panel.find('.q-hotel-rows .q-hotel-row');
            if (!$hRows.length) {
                $hRows = $panel.find('.q-hotel-row');
            }
            var $hRow = $hRows.eq(sourceIndex);
            if (!$hRow.length) {
                return false;
            }
            $hRow.find('.h-supplier').each(function () {
                qDestroySupplierSelect2($(this));
            });
            if ($hRows.length > 1) {
                $hRow.remove();
            } else {
                $hRow.find('.h-rate').val('');
                $hRow.find('.h-name').val('');
                $hRow.find('.h-hotel-id').val('');
                clearPricingSupplierSelect($hRow.find('.h-supplier'));
            }
            clearPricingKeySyncedEdits(key, catId);
            if (typeof scheduleItineraryMetaFromHotels === 'function') {
                scheduleItineraryMetaFromHotels();
            }
            return true;
        }

        if (key === 'land') {
            var $iRows = $('#qItinerarySupplierRows .q-itin-supplier-row');
            var $iRow = $iRows.eq(sourceIndex);
            if ($iRow.length) {
                if ($iRows.length > 1) {
                    qDestroySupplierSelect2($iRow.find('.q-itin-supplier'));
                    $iRow.remove();
                    refreshItinerarySupplierRemoveState();
                } else {
                    $iRow.find('.q-itin-rate').val('');
                    clearPricingSupplierSelect($iRow.find('.q-itin-supplier'));
                }
                clearPricingKeySyncedEdits(key);
                return true;
            }
            if ($('#q_itinerary_supplier').length) {
                clearPricingSupplierSelect($('#q_itinerary_supplier'));
                clearPricingKeySyncedEdits(key);
                return true;
            }
            return false;
        }

        return false;
    }

    function pricingPartValueForRender(state, key, partIndex, entryRate, slots) {
        var edited = state.user_edited && parseInt(state.user_edited[key], 10) === 1;
        var parts = (state.fixed_parts && state.fixed_parts[key]) || null;
        if (edited && parts && parts[partIndex] != null && parts[partIndex] !== '') {
            return parts[partIndex];
        }
        if (edited && (!parts || !parts.length) && partIndex === 0) {
            return state.fixed && state.fixed[key] != null ? state.fixed[key] : '';
        }
        if (!edited && entryRate != null && entryRate !== '') {
            return entryRate;
        }
        if (edited && parts && parts.length) {
            return parts[partIndex] != null ? parts[partIndex] : '';
        }
        if (!edited && partIndex === 0 && (!slots || slots <= 1) && state.fixed && state.fixed[key] != null) {
            return state.fixed[key];
        }
        return entryRate != null ? entryRate : '';
    }

    function pricingOptionColumnHtml(cat, state, idx, maxCustom, visibleKeys, slotCounts) {
        cat = cat || {};
        state = state || defaultPricingSheetState();
        var fixed = state.fixed || {};
        var id = cat.id || ('opt_' + (idx + 1));
        var title = pricingOptionTitle(cat, idx);
        var isActive = String(id) === String(qActiveHotelCategoryId);
        maxCustom = Math.max(0, parseInt(maxCustom, 10) || 0);
        visibleKeys = visibleKeys || pricingFixedCostKeys();
        slotCounts = slotCounts || {};
        var profitSource = state.profit_source === 'amount' || state.profit_source === 'percent' ? state.profit_source : '';
        var html = '<div class="q-pricing-option-sheet' + (isActive ? ' is-active' : '') + '" data-cat-id="' + esc(id) + '"' + (profitSource ? ' data-profit-source="' + profitSource + '"' : '') + '>';
        html += '<div class="q-pricing-option-hd">';
        html += '<div class="q-pricing-option-hd-top">';
        html += '<span class="q-pricing-option-hd-ico"><i class="fas fa-building"></i></span>';
        html += '<div class="q-pricing-option-hd-meta">';
        html += '<h4>' + esc(title) + '</h4>';
        html += '<div class="q-pricing-option-hd-badges">';
        html += pricingOptionBadge(idx, isActive);
        if (!isActive) {
            html += '<button type="button" class="btn q-set-active-pricing" data-cat-id="' + esc(id) + '">Use this option</button>';
        }
        html += '</div></div></div>';
        html += '</div><div class="q-pricing-option-body">';
        visibleKeys.forEach(function (row) {
            var synced = (row.key === 'flight_train' || row.key === 'hotel' || row.key === 'land');
            var edited = state.user_edited && parseInt(state.user_edited[row.key], 10) === 1;
            var entries = pricingSupplierRateEntriesForKey(row.key, cat);
            var slots = Math.max(1, parseInt(slotCounts[row.key], 10) || Math.max(1, entries.length || 1));
            var i;
            for (i = 0; i < slots; i++) {
                var entry = entries[i] || { name: '', rate: '' };
                var canRemove = synced && entry.sourceIndex != null && entry.sourceIndex !== '';
                var labelMeta = (state.row_labels && state.row_labels[row.key] && state.row_labels[row.key][i]) || null;
                var useLockedLabel = !!(labelMeta && parseInt(labelMeta.locked, 10) === 1);
                html += pricingAmountCellHtml({
                    key: row.key,
                    value: pricingPartValueForRender(state, row.key, i, entry.rate, slots),
                    edited: edited,
                    synced: synced,
                    detail: useLockedLabel ? String(labelMeta.detail || '') : (entry.detail || ''),
                    supplier: useLockedLabel ? String(labelMeta.supplier || '') : (entry.supplier || ''),
                    detailEdited: useLockedLabel,
                    supplierEdited: useLockedLabel,
                    supplierName: entry.name || '',
                    icon: row.icon || '',
                    partIndex: i,
                    sourceIndex: entry.sourceIndex,
                    removable: canRemove
                });
            }
        });
        // Keep hidden inputs for non-visible fixed keys so saved values are not lost on re-render.
        pricingFixedCostKeys().forEach(function (row) {
            if (visibleKeys.some(function (v) { return v.key === row.key; })) {
                return;
            }
            var edited = state.user_edited && parseInt(state.user_edited[row.key], 10) === 1 ? '1' : '0';
            html += '<input type="hidden" class="q-cost" data-key="' + row.key + '" value="' + esc(fixed[row.key] != null ? fixed[row.key] : '') + '" data-user-edited="' + edited + '">';
        });
        html += '<div class="q-custom-cost-rows">';
        var customs = getRenderableCustomCosts(state);
        for (var ci = 0; ci < maxCustom; ci++) {
            html += customCostRowHtml(customs[ci] || {});
        }
        html += '</div>';
        // Spacer only — Add Extra Cost (+) lives on the Extra Costs label, not in hotel options.
        if (maxCustom === 0) {
            html += '<div class="q-pricing-amount-cell q-pricing-add-cell is-spacer" aria-hidden="true"></div>';
        }

        html += '<div class="q-sheet-profit-block">';
        html += '<div class="q-tour-cost-grand q-profit-total-line">' +
            '<div class="q-tour-cost-grand-left">' +
            '<span class="q-tour-cost-grand-ico" aria-hidden="true">₹</span>' +
            '<div class="q-tour-cost-grand-text">' +
            '<span class="q-tour-cost-grand-label">Total Cost</span>' +
            '</div></div>' +
            '<span class="q-tour-cost-grand-divider" aria-hidden="true"></span>' +
            '<strong class="q-tour-cost-grand-amount q-sum-total" data-display="total">0</strong>' +
            '</div>';
        html += '<div class="q-profit-line q-profit-add-line">' +
            '<span class="q-profit-line-label">Add Profit</span>' +
            '<div class="q-profit-inputs">' +
            '<div class="q-profit-row">' +
            '<div class="q-profit-pct-group">' +
            '<input type="number" step="0.01" min="0" class="form-control q-sheet-profit-percent q-sum-pct" placeholder="0" value="' + esc(state.profit_percent || '') + '" title="Profit %">' +
            '<span class="q-profit-pct-suffix" aria-hidden="true">%</span>' +
            '</div>' +
            '<span class="q-profit-or">OR</span>' +
            '<input type="number" step="0.01" min="0" class="form-control form-control-sm q-sheet-profit-amount q-price-field" placeholder="Amount" value="' + esc(state.profit_amount || '') + '" title="Profit amount">' +
            '</div></div>' +
            '<div class="q-pricing-amount-action">' +
            '<button type="button" class="btn q-profit-clear" title="Clear profit" aria-label="Clear profit">' +
            '<i class="fas fa-times" aria-hidden="true"></i></button>' +
            '</div></div>';
        html += '<div class="q-tour-cost-grand q-profit-package-line">' +
            '<div class="q-tour-cost-grand-left">' +
            '<span class="q-tour-cost-grand-ico" aria-hidden="true">₹</span>' +
            '<div class="q-tour-cost-grand-text">' +
            '<span class="q-tour-cost-grand-label">Package Total</span>' +
            '</div></div>' +
            '<span class="q-tour-cost-grand-divider" aria-hidden="true"></span>' +
            '<strong class="q-tour-cost-grand-amount q-sum-selling" data-display="selling">0</strong>' +
            '</div>';
        html += '</div>';
        html += tourCostCardShellHtml(id);
        html += '<input type="hidden" class="q-sheet-total-cost" value="0">';
        html += '<input type="hidden" class="q-sheet-package-total" value="0">';
        html += '<input type="hidden" class="q-sheet-price-per-adult" value="' + esc(state.price_per_adult || '') + '"' +
            (parseInt(state.price_per_adult_edited, 10) === 1 ? ' data-user-edited="1"' : '') + '>';
        html += '<input type="hidden" class="q-sheet-quotation-total" value="0">';
        html += '<span class="q-sheet-adult-lbl d-none">1</span>';
        html += '</div></div>';
        return html;
    }

    function getPricingSlotSignature(cats) {
        cats = cats || (collectHotelCategories().categories || []);
        if (!cats.length) {
            cats = [{ id: 'opt_1', hotels: [] }];
        }
        var visibleKeys = getVisiblePricingFixedKeys(cats, qPricingOptionsState);
        var slotCounts = getPricingKeySlotCounts(cats, visibleKeys);
        var parts = visibleKeys.map(function (row) {
            var names = [];
            (cats || []).forEach(function (cat) {
                pricingSupplierRateEntriesForKey(row.key, cat).forEach(function (e) {
                    names.push(String((e && e.name) || ''));
                });
            });
            return row.key + ':' + (slotCounts[row.key] || 1) + '[' + names.join(',') + ']';
        });
        return getPricingVisibilitySignature(cats) + '|' + parts.join('|');
    }

    function refreshPricingSupplierNames() {
        if (qPricingRenderLock) {
            return;
        }
        var data = collectHotelCategories();
        var cats = data.categories || [];
        var sig = getPricingSlotSignature(cats);
        if (sig !== qPricingSlotSig) {
            renderPricingSheets();
        }
    }

    function pricingExtraCostsAddBtnHtml() {
        return '<button type="button" class="btn q-add-cost-row" title="Add extra cost" aria-label="Add extra cost">' +
            '<i class="fas fa-plus" aria-hidden="true"></i></button>';
    }

    function pricingLabelsColumnHtml(maxCustom, visibleKeys, customLabels, slotCounts) {
        maxCustom = Math.max(0, parseInt(maxCustom, 10) || 0);
        visibleKeys = visibleKeys || pricingFixedCostKeys();
        slotCounts = slotCounts || {};
        var html = '<div class="q-pricing-labels-col">';
        html += '<div class="q-pricing-labels-hd"></div>';
        html += '<div class="q-pricing-option-body">';
        visibleKeys.forEach(function (row) {
            var slots = Math.max(1, parseInt(slotCounts[row.key], 10) || 1);
            var i;
            for (i = 0; i < slots; i++) {
                if (i === 0) {
                    html += '<div class="q-pricing-row-label" data-cost-key="' + esc(row.key) + '"><i class="' + row.icon + '" aria-hidden="true"></i><span>' + esc(row.label) + '</span></div>';
                } else {
                    html += '<div class="q-pricing-row-label is-continuation" data-cost-key="' + esc(row.key) + '" aria-hidden="true"></div>';
                }
            }
        });
        for (var i = 0; i < maxCustom; i++) {
            if (i === 0) {
                html += '<div class="q-pricing-row-label q-pricing-custom-label has-add-cost">' +
                    '<i class="fas fa-ellipsis-h" aria-hidden="true"></i><span>Extra Costs</span>' +
                    pricingExtraCostsAddBtnHtml() +
                    '</div>';
            } else {
                html += '<div class="q-pricing-row-label q-pricing-custom-label"></div>';
            }
        }
        if (maxCustom === 0) {
            html += '<div class="q-pricing-row-label q-pricing-add-label has-add-cost">' +
                '<i class="fas fa-ellipsis-h" aria-hidden="true"></i><span>Extra Costs</span>' +
                pricingExtraCostsAddBtnHtml() +
                '</div>';
        }
        html += '</div></div>';
        return html;
    }

    var qPricingSlotSig = '';

    function renderPricingSheets(opts) {
        opts = opts || {};
        if (qPricingRenderLock) {
            return;
        }
        qPricingRenderLock = true;
        try {
            if (!opts.skipSnapshot) {
                snapshotPricingSheets();
            }
            var data = collectHotelCategories();
            var $host = $('#qPricingSheetsHost');
            if (!$host.length) {
                return;
            }
            $host.empty();
            var cats = data.categories || [];
            if (!cats.length) {
                cats = [{ id: 'opt_1', label: defaultHotelCategoryLabel(0), hotels: [] }];
            }
            if (!qActiveHotelCategoryId || !cats.some(function (c) { return String(c.id) === String(qActiveHotelCategoryId); })) {
                qActiveHotelCategoryId = String(cats[0].id || '');
            }
            // Keep state keyed to current category ids (also match loose string/number ids).
            var catIds = {};
            cats.forEach(function (cat) {
                catIds[String(cat.id)] = true;
            });
            // If save targeted an id that isn't in cats (stale), merge into active sheet.
            Object.keys(qPricingOptionsState).forEach(function (key) {
                if (!catIds[String(key)]) {
                    var orphan = qPricingOptionsState[key];
                    var activeId = String(qActiveHotelCategoryId || cats[0].id);
                    if (orphan && orphan.custom && orphan.custom.length && qPricingOptionsState[activeId]) {
                        qPricingOptionsState[activeId].custom = (qPricingOptionsState[activeId].custom || [])
                            .concat(orphan.custom)
                            .filter(customCostRowHasData);
                    } else if (orphan && orphan.custom && orphan.custom.length && !qPricingOptionsState[activeId]) {
                        qPricingOptionsState[activeId] = orphan;
                    }
                    delete qPricingOptionsState[key];
                }
            });
            $host.css('--q-opt-count', String(cats.length));
            $host.toggleClass('is-single-option', cats.length === 1);
            var maxCustom = 0;
            cats.forEach(function (cat) {
                var st = qPricingOptionsState[cat.id] || defaultPricingSheetState();
                maxCustom = Math.max(maxCustom, getRenderableCustomCosts(st).length);
            });
            var visibleKeys = getVisiblePricingFixedKeys(cats, qPricingOptionsState);
            var slotCounts = getPricingKeySlotCounts(cats, visibleKeys);
            var customLabels = getMatrixCustomLabels(cats, maxCustom);
            qPricingVisSig = getPricingVisibilitySignature(cats);
            qPricingSlotSig = getPricingSlotSignature(cats);
            $host.append(pricingLabelsColumnHtml(maxCustom, visibleKeys, customLabels, slotCounts));
            cats.forEach(function (cat, idx) {
                var state = qPricingOptionsState[cat.id] || defaultPricingSheetState();
                $host.append(pricingOptionColumnHtml(cat, state, idx, maxCustom, visibleKeys, slotCounts));
            });
            renderTourCostRows();
            recalcCosts();
            syncTourCostOptUiFromMasters();
        } finally {
            qPricingRenderLock = false;
        }
    }

    var qPricingVisSig = '';
    var qPricingRenderLock = false;

    function getPricingVisibilitySignature(cats) {
        cats = cats || (collectHotelCategories().categories || []);
        if (!cats.length) {
            cats = [{ id: 'opt_1', hotels: [] }];
        }
        var keys = getVisiblePricingFixedKeys(cats, qPricingOptionsState).map(function (r) {
            return r.key;
        }).join(',');
        var custom = 0;
        cats.forEach(function (cat) {
            custom = Math.max(custom, getRenderableCustomCosts(qPricingOptionsState[cat.id] || {}).length);
        });
        return keys + '#' + custom;
    }

    function refreshPricingVisibilityIfNeeded() {
        if (qPricingRenderLock) {
            return;
        }
        var data = collectHotelCategories();
        var cats = data.categories || [];
        var sig = getPricingSlotSignature(cats);
        if (sig !== qPricingSlotSig) {
            renderPricingSheets();
        }
    }

    function sumNumericFields(selector) {
        var total = 0;
        $(selector).each(function () {
            var v = parseFloat($(this).val());
            if (!isNaN(v)) {
                total += v;
            }
        });
        return total;
    }

    function isSheetCostUserEdited($sheet, key) {
        var edited = false;
        $sheet.find('.q-cost[data-key="' + key + '"]').each(function () {
            if ($(this).attr('data-user-edited') === '1') {
                edited = true;
            }
        });
        return edited;
    }

    function syncSheetCostPartsFromEntries($sheet, key, cat) {
        if (isSheetCostUserEdited($sheet, key)) {
            return;
        }
        var entries = pricingSupplierRateEntriesForKey(key, cat);
        var $inputs = $sheet.find('.q-cost[data-key="' + key + '"]').filter(function () {
            return $(this).attr('type') !== 'hidden';
        });
        if (!$inputs.length) {
            return;
        }
        if (entries.length) {
            $inputs.each(function (i) {
                var entry = entries[i];
                $(this).val(entry && entry.rate ? entry.rate : '');
            });
            return;
        }
        if ($inputs.length === 1) {
            var fallback = 0;
            if (key === 'hotel') {
                fallback = hotelTotalForCategory(cat || {});
            } else if (key === 'flight_train') {
                fallback = sumNumericFields('#qFlightRows .f-fare');
            } else if (key === 'land') {
                fallback = getItineraryLandTotal();
            }
            $inputs.first().val(fallback > 0 ? String(Math.round(fallback)) : '');
        } else {
            $inputs.val('');
        }
    }

    function syncSheetHotelFromCategory($sheet) {
        var catId = String($sheet.attr('data-cat-id') || '');
        var data = collectHotelCategories();
        var cat = (data.categories || []).find(function (c) { return String(c.id) === catId; });
        if (!cat) return;
        syncSheetCostPartsFromEntries($sheet, 'hotel', cat);
    }

    function syncSheetFlightFromServices($sheet) {
        var catId = String($sheet.attr('data-cat-id') || '');
        var data = collectHotelCategories();
        var cat = (data.categories || []).find(function (c) { return String(c.id) === catId; }) || { id: catId, hotels: [] };
        syncSheetCostPartsFromEntries($sheet, 'flight_train', cat);
    }

    function syncSheetLandFromItinerary($sheet) {
        var catId = String($sheet.attr('data-cat-id') || '');
        var data = collectHotelCategories();
        var cat = (data.categories || []).find(function (c) { return String(c.id) === catId; }) || { id: catId, hotels: [] };
        syncSheetCostPartsFromEntries($sheet, 'land', cat);
    }

    function formatInrDisplay(n) {
        var num = parseFloat(n);
        if (isNaN(num)) num = 0;
        return '₹ ' + money(num);
    }

    function getActiveHotelCommercialTotal() {
        var data = collectHotelCategories();
        var cats = data.categories || [];
        var activeId = String(qActiveHotelCategoryId || data.active_category_id || '');
        var cat = cats.find(function (c) { return String(c.id) === activeId; }) || cats[0] || null;
        return cat ? hotelTotalForCategory(cat) : 0;
    }

    function updateCommercialHeaderTotals() {
        var $flight = $('#qFlightCommercialTotal');
        if ($flight.length) {
            $flight.text(formatInrDisplay(sumNumericFields('#qFlightRows .f-fare')));
        }
        getHotelCategoryPanels().each(function () {
            var $panel = $(this);
            var total = 0;
            $panel.find('.q-hotel-rows .h-rate').each(function () {
                var n = parseFloat(String($(this).val() || '').replace(/,/g, ''));
                if (!isNaN(n)) {
                    total += n;
                }
            });
            $panel.find('.q-hotel-commercial-total').text(formatInrDisplay(total));
        });
        var $hotelLegacy = $('#qHotelCommercialTotal');
        if ($hotelLegacy.length) {
            $hotelLegacy.text(formatInrDisplay(getActiveHotelCommercialTotal()));
        }
        var $itin = $('#qItinCommercialTotal');
        if ($itin.length) {
            $itin.text(formatInrDisplay(getItineraryLandTotal()));
        }
    }

    /* ------------------------------------------------------------------ */
    /* Tour Cost Pricing card (Package Total distributed among travelers) */
    /* ------------------------------------------------------------------ */
    var qTourCostState = {
        adult_rate: '',
        adult_rate_edited: 0,
        child_rates: [],
        child_rates_edited: [],
        infant_rate: '',
        gst_percent: 5,
        tcs_percent: 2,
        children_ages: [],
        child_qtys: []
    };
    var qTourCostAutoSaveTimer = null;
    /** When true, #q_children handlers must not expand/rebuild child age rows. */
    var qTourCostChildQtySync = false;

    function pad2(n) {
        return (n < 10 ? '0' : '') + n;
    }

    function defaultTourCostState() {
        return {
            adult_rate: '',
            adult_rate_edited: 0,
            child_rates: [],
            child_rates_edited: [],
            infant_rate: '',
            gst_percent: 5,
            tcs_percent: 2,
            children_ages: [],
            child_qtys: []
        };
    }

    function tourCostRatesAreUserEdited() {
        if (parseInt(qTourCostState.adult_rate_edited, 10) === 1) {
            return true;
        }
        var flags = Array.isArray(qTourCostState.child_rates_edited) ? qTourCostState.child_rates_edited : [];
        return flags.some(function (f) { return !!f; });
    }

    function clearTourCostRateEdits() {
        qTourCostState.adult_rate_edited = 0;
        qTourCostState.child_rates_edited = [];
    }

    function ensureTourCostChildRateEditFlags(len) {
        len = Math.max(0, parseInt(len, 10) || 0);
        if (!Array.isArray(qTourCostState.child_rates_edited)) {
            qTourCostState.child_rates_edited = [];
        }
        while (qTourCostState.child_rates_edited.length < len) {
            qTourCostState.child_rates_edited.push(0);
        }
        if (qTourCostState.child_rates_edited.length > len) {
            qTourCostState.child_rates_edited = qTourCostState.child_rates_edited.slice(0, len);
        }
    }

    function isInternationalQuotationTour() {
        var raw = String($('[name=destination]').val() || $('#qDestinationInput').val() || '').trim().toLowerCase();
        if (!raw) {
            return false;
        }
        var map = window.Q_DESTINATION_TOUR_TYPE || {};
        if (map[raw] === 'international') {
            return true;
        }
        if (map[raw] === 'domestic') {
            return false;
        }
        var parts = raw.split(/[,;|]+/);
        var i;
        for (i = 0; i < parts.length; i++) {
            var key = parts[i].trim();
            if (key && map[key] === 'international') {
                return true;
            }
        }
        return false;
    }

    function roundTourMoney(n) {
        var num = parseFloat(n);
        if (isNaN(num)) {
            num = 0;
        }
        return Math.round(num);
    }

    function formatProfitPercent(pct) {
        var rounded = Math.round((parseFloat(pct) || 0) * 100) / 100;
        if (!isFinite(rounded) || rounded < 0) {
            return '';
        }
        if (Math.abs(rounded - Math.round(rounded)) < 0.001) {
            return String(Math.round(rounded));
        }
        return rounded.toFixed(2).replace(/0+$/, '').replace(/\.$/, '');
    }

    /**
     * Keep profit % and profit amount as the same value.
     * The field the user is editing stays as typed; the other field is derived from Total Cost.
     */
    function syncSheetProfitFields($sheet, total) {
        var $pct = $sheet.find('.q-sheet-profit-percent');
        var $amt = $sheet.find('.q-sheet-profit-amount');
        var pctRaw = String($pct.val() == null ? '' : $pct.val()).trim();
        var amtRaw = String($amt.val() == null ? '' : $amt.val()).trim();
        var pct = parseFloat(pctRaw);
        var amt = parseFloat(amtRaw);
        var pctSet = pctRaw !== '' && !isNaN(pct);
        var amtSet = amtRaw !== '' && !isNaN(amt);
        var source = $sheet.attr('data-profit-source') || '';
        var profit = 0;

        if (source === 'percent' && pctSet) {
            profit = roundTourMoney(total * pct / 100);
            if (!$amt.is(':focus')) {
                $amt.val(String(profit));
            }
        } else if (source === 'amount' && amtSet) {
            profit = roundTourMoney(amt);
            if (!$pct.is(':focus')) {
                $pct.val(total > 0 ? formatProfitPercent(amt / total * 100) : '');
            }
        } else if (pctSet && !amtSet) {
            profit = roundTourMoney(total * pct / 100);
            if (!$amt.is(':focus')) {
                $amt.val(String(profit));
            }
        } else if (amtSet && !pctSet) {
            profit = roundTourMoney(amt);
            if (!$pct.is(':focus')) {
                $pct.val(total > 0 ? formatProfitPercent(amt / total * 100) : '');
            }
        } else if (amtSet) {
            profit = roundTourMoney(amt);
        } else if (pctSet) {
            profit = roundTourMoney(total * pct / 100);
        }

        return profit;
    }

    function readGuestCounts() {
        var adults = parseInt($('#q_adults').val(), 10);
        var children = parseInt($('#q_children').val(), 10);
        if (isNaN(adults) || adults < 1) adults = 1;
        if (isNaN(children) || children < 0) children = 0;
        return { adults: adults, children: children };
    }

    function parseTourJsonArray(raw) {
        if (Array.isArray(raw)) {
            return raw.slice();
        }
        if (raw == null || raw === '') {
            return [];
        }
        if (typeof raw === 'string') {
            try {
                var parsed = JSON.parse(raw);
                return Array.isArray(parsed) ? parsed : [];
            } catch (e) {
                return [];
            }
        }
        return [];
    }

    function normalizeChildrenAges(raw, childCount) {
        childCount = Math.max(0, parseInt(childCount, 10) || 0);
        var ages = [];
        parseTourJsonArray(raw).forEach(function (age) {
            var n = parseInt(age, 10);
            ages.push(isNaN(n) || n < 0 ? 0 : n);
        });
        while (ages.length < childCount) {
            ages.push(0);
        }
        if (ages.length > childCount) {
            ages = ages.slice(0, childCount);
        }
        return ages;
    }

    /** Child cost rows: one UI row per age group, with editable qty (not one row per traveler). */
    function readChildCostRows() {
        var ages = parseTourJsonArray($('#q_children_ages').val() || '[]');
        if (!ages.length && Array.isArray(qTourCostState.children_ages)) {
            ages = qTourCostState.children_ages.slice();
        }
        var qtys = parseTourJsonArray($('#q_children_qtys').val() || '[]');
        if (!qtys.length && Array.isArray(qTourCostState.child_qtys)) {
            qtys = qTourCostState.child_qtys.slice();
        }
        var rows = [];
        var i;
        if (ages.length) {
            for (i = 0; i < ages.length; i++) {
                var age = parseInt(ages[i], 10);
                if (isNaN(age) || age < 0) {
                    age = 0;
                }
                var qty = parseInt(qtys[i], 10);
                if (isNaN(qty) || qty < 1) {
                    qty = 1;
                }
                rows.push({ age: age, qty: qty });
            }
        } else {
            var n = readGuestCounts().children;
            for (i = 0; i < n; i++) {
                rows.push({ age: 0, qty: 1 });
            }
        }
        return rows;
    }

    function writeChildCostRows(rows, opts) {
        opts = opts || {};
        rows = Array.isArray(rows) ? rows : [];
        var ages = [];
        var qtys = [];
        var total = 0;
        rows.forEach(function (r) {
            var age = parseInt(r && r.age, 10);
            if (isNaN(age) || age < 0) {
                age = 0;
            }
            var qty = parseInt(r && r.qty, 10);
            if (isNaN(qty) || qty < 1) {
                qty = 1;
            }
            ages.push(age);
            qtys.push(qty);
            total += qty;
        });
        qTourCostState.children_ages = ages.slice();
        qTourCostState.child_qtys = qtys.slice();
        $('#q_children_ages').val(JSON.stringify(ages));
        $('#q_children_qtys').val(JSON.stringify(qtys));
        if (!opts.skipChildrenField) {
            $('#q_children').val(String(total));
        }
        return { ages: ages, qtys: qtys, totalChildren: total, rows: rows };
    }

    function readChildrenAges() {
        var rows = readChildCostRows();
        writeChildCostRows(rows, { skipChildrenField: true });
        return rows.map(function (r) { return r.age; });
    }

    function writeChildrenAges(ages) {
        ages = parseTourJsonArray(ages);
        var existing = readChildCostRows();
        var rows = [];
        var i;
        for (i = 0; i < ages.length; i++) {
            var age = parseInt(ages[i], 10);
            if (isNaN(age) || age < 0) {
                age = 0;
            }
            var qty = existing[i] && existing[i].qty ? existing[i].qty : 1;
            rows.push({ age: age, qty: qty });
        }
        return writeChildCostRows(rows).ages;
    }

    function syncChildRowsToGuestChildrenCount() {
        var target = readGuestCounts().children;
        var rows = readChildCostRows();
        var total = 0;
        rows.forEach(function (r) { total += r.qty; });
        while (total < target) {
            rows.push({ age: 0, qty: 1 });
            total++;
        }
        while (total > target && rows.length) {
            var last = rows[rows.length - 1];
            if (last.qty > 1) {
                last.qty -= 1;
                total -= 1;
            } else {
                rows.pop();
                total -= 1;
            }
        }
        writeChildCostRows(rows, { skipChildrenField: true });
        return rows;
    }

    function ensureTourCostChildRates(childCount) {
        childCount = Math.max(0, parseInt(childCount, 10) || 0);
        if (!Array.isArray(qTourCostState.child_rates)) {
            qTourCostState.child_rates = [];
        }
        var rows = readChildCostRows();
        while (qTourCostState.child_rates.length < rows.length) {
            qTourCostState.child_rates.push('');
        }
        if (qTourCostState.child_rates.length > rows.length) {
            qTourCostState.child_rates = qTourCostState.child_rates.slice(0, rows.length);
        }
        ensureTourCostChildRateEditFlags(rows.length);
    }

    /** Split a whole-rupee total into `count` shares that always sum exactly to total. */
    function distributeEqualShares(total, count) {
        total = roundTourMoney(total);
        count = Math.max(0, parseInt(count, 10) || 0);
        if (count <= 0) {
            return [];
        }
        var base = Math.floor(total / count);
        var rem = total - (base * count);
        var out = [];
        var i;
        for (i = 0; i < count; i++) {
            out.push(base + (i < rem ? 1 : 0));
        }
        return out;
    }

    function buildPackageTravelerBreakdown(packageTotal, adults, childQtys) {
        adults = Math.max(1, parseInt(adults, 10) || 1);
        childQtys = Array.isArray(childQtys) ? childQtys : [];
        var childTotal = 0;
        var normalizedQtys = [];
        childQtys.forEach(function (q) {
            var qty = parseInt(q, 10);
            if (isNaN(qty) || qty < 0) {
                qty = 0;
            }
            normalizedQtys.push(qty);
            childTotal += qty;
        });
        var totalTravelers = Math.max(1, adults + childTotal);
        packageTotal = roundTourMoney(packageTotal);
        var shares = distributeEqualShares(packageTotal, totalTravelers);
        var adultShares = shares.slice(0, adults);
        var adultAmount = roundTourMoney(adultShares.reduce(function (sum, v) { return sum + v; }, 0));
        var childAmounts = [];
        var idx = adults;
        normalizedQtys.forEach(function (qty) {
            var part = shares.slice(idx, idx + qty);
            var amt = roundTourMoney(part.reduce(function (sum, v) { return sum + v; }, 0));
            childAmounts.push(amt);
            idx += qty;
        });
        var perPerson = roundTourMoney(packageTotal / totalTravelers);
        return {
            package_total: packageTotal,
            total_travelers: totalTravelers,
            per_person: perPerson,
            adult_amount: adultAmount,
            child_amounts: childAmounts,
            child_qtys: normalizedQtys,
            adult_rate: perPerson,
            child_rate: perPerson
        };
    }

    function formatTourMoney(n) {
        return money(n);
    }

    function formatTourRateValue(n) {
        var num = roundTourMoney(n);
        if (!num) {
            return '';
        }
        return String(num);
    }

    var qTourSwitchSeq = 0;

    function tourCostSwitchHtml(extraClass, checked, ariaLabel) {
        qTourSwitchSeq += 1;
        var id = 'q_sw_' + qTourSwitchSeq;
        return '' +
            '<span class="q-switch">' +
            '<input type="checkbox" class="q-switch-input ' + extraClass + '" id="' + id + '"' +
            (checked ? ' checked' : '') + ' aria-label="' + esc(ariaLabel || 'Toggle') + '">' +
            '<label class="q-switch-track" for="' + id + '"></label>' +
            '</span>';
    }

    function syncTourCostOptUiFromMasters() {
        var $sheets = $('#qPricingSheetsHost .q-pricing-option-sheet');
        if ($sheets.length) {
            // Multi-option: keep each card's own GST/TCS toggles; only sync form masters from active card.
            var $active = getActivePricingSheet();
            if ($active.length) {
                syncActiveTourTaxMastersFromSheet($active);
            }
            return;
        }
        $('.q-tour-gst-rate-switch').prop('checked', !$('#q_hide_gst_note').is(':checked'));
        $('.q-tour-tcs-rate-switch').prop('checked', !$('#q_hide_tcs').is(':checked'));
    }

    function tourCostCardShellHtml(suffix) {
        /* Grand Total sits outside the full-bleed tour-cost card (sibling of
           .q-sheet-profit-block) so it shares the same horizontal width. */
        return '' +
            '<div class="q-tour-cost-card q-sheet-tour-cost" aria-label="Tour Cost Summary">' +
            '<div class="q-tour-cost-hd">' +
            '<div class="q-tour-cost-hd-left">' +
            '<span class="q-tour-cost-hd-ico" aria-hidden="true"><i class="fas fa-suitcase-rolling"></i></span>' +
            '<div class="q-tour-cost-hd-copy">' +
            '<h4 class="q-tour-cost-title">Tour Cost Summary</h4>' +
            '</div></div>' +
            '</span></div>' +
            '<div class="q-tour-cost-body q-sheet-tour-cost-rows"></div>' +
            '</div>' +
            '<div class="q-tour-cost-grand-wrap q-sheet-tour-grand-wrap">' +
            '<div class="q-tour-cost-grand">' +
            '<div class="q-tour-cost-grand-left">' +
            '<span class="q-tour-cost-grand-ico" aria-hidden="true">₹</span>' +
            '<div class="q-tour-cost-grand-text">' +
            '<span class="q-tour-cost-grand-label">Grand Total</span>' +
            '</div></div>' +
            '<span class="q-tour-cost-grand-divider" aria-hidden="true"></span>' +
            '<strong class="q-tour-cost-grand-amount q-sheet-tour-grand">0</strong>' +
            '</div></div>';
    }

    function tourCostRowSubtitle(key, name) {
        return '';
    }

    function tourCostChildLabel(index, age) {
        var ageNum = parseInt(age, 10);
        if (!isNaN(ageNum) && ageNum > 0) {
            return 'Child – ' + ageNum + ' Yrs';
        }
        return 'Child – Yrs';
    }

    function tourCostRowHtml(opts) {
        opts = opts || {};
        var icon = opts.icon || 'fas fa-user';
        var name = opts.name || '';
        var key = opts.key || '';
        var rate = opts.rate != null ? opts.rate : '';
        var qty = opts.qty != null ? opts.qty : '';
        var amountText = opts.amountText || '0';
        var editable = opts.editable !== false;
        var rateReadonly = opts.rateReadonly !== false;
        var qtyEditable = !!opts.qtyEditable;
        var ageEditable = !!opts.ageEditable;
        var ageVal = opts.age != null ? opts.age : '';
        var summary = !!opts.summary;
        var hideMeta = !!opts.hideMeta;
        var gstEditable = !!opts.gstEditable;
        var gstPct = opts.gstPct != null ? opts.gstPct : 5;
        var tcsEditable = !!opts.tcsEditable;
        var tcsPct = opts.tcsPct != null ? opts.tcsPct : 2;
        var previewOn = opts.previewOn !== false;
        var removable = !!opts.removable;
        var removeIndex = opts.removeIndex != null ? String(opts.removeIndex) : '';
        var removeKind = opts.removeKind || (removable ? 'child' : '');
        var subtitle = '';
        var qtyMin = (key === 'adult') ? '0' : '1';

        var controlsHtml = '';
        if (!hideMeta && (editable || rateReadonly)) {
            controlsHtml =
                '<div class="q-tour-cost-controls">' +
                '<span class="q-tour-cost-rate-group">' +
                (rateReadonly
                    ? '<span class="q-tour-cost-meta-rate" data-tour-rate="' + esc(key) + '">' + esc(rate !== '' ? String(rate) : '0') + '</span>'
                    : '<input type="number" step="0.01" min="0" class="form-control q-tour-rate-input q-tour-cost-rate-inline" data-tour-key="' + esc(key) + '" value="' + esc(rate) + '" placeholder="0">') +
                '</span>' +
                '<span class="q-tour-cost-meta-mul">×</span>' +
                (qtyEditable
                    ? '<span class="q-tour-cost-qty-group">' +
                    '<input type="number" step="1" min="' + qtyMin + '" class="form-control q-tour-qty-input q-tour-cost-qty-inline" data-tour-qty="' + esc(key) + '" value="' + esc(qty) + '" aria-label="Quantity">' +
                    '</span>'
                    : '<span class="q-tour-cost-meta-qty">' + esc(String(qty)) + '</span>') +
                '</div>';
        } else if (gstEditable) {
            controlsHtml =
                '<div class="q-tour-cost-controls q-tour-cost-controls-gst">' +
                '<span class="q-tour-cost-gst-group">' +
                '<input type="number" step="0.01" min="0" max="100" class="form-control q-tour-gst-input q-tour-cost-gst-inline" value="' + esc(gstPct) + '" aria-label="GST percent">' +
                '<span class="q-tour-cost-gst-suffix" aria-hidden="true">%</span>' +
                '</span></div>';
        } else if (tcsEditable) {
            controlsHtml =
                '<div class="q-tour-cost-controls q-tour-cost-controls-gst">' +
                '<span class="q-tour-cost-gst-group">' +
                '<input type="number" step="0.01" min="0" max="100" class="form-control q-tour-tcs-input q-tour-cost-gst-inline" value="' + esc(tcsPct) + '" aria-label="TCS percent">' +
                '<span class="q-tour-cost-gst-suffix" aria-hidden="true">%</span>' +
                '</span></div>';
        }

        var rateSwitchHtml = '';
        if (gstEditable) {
            rateSwitchHtml = tourCostSwitchHtml('q-tour-gst-rate-switch', previewOn, 'Show GST in quotation preview');
        } else if (tcsEditable) {
            rateSwitchHtml = tourCostSwitchHtml('q-tour-tcs-rate-switch', previewOn, 'Show TCS in quotation preview');
        }

        var nameHtml;
        if (ageEditable) {
            var ageShow = parseInt(ageVal, 10);
            nameHtml =
                '<span class="q-tour-cost-traveller-name q-tour-cost-child-age-label">' +
                '<span class="q-tour-cost-child-name">Child</span>' +
                '<input type="number" step="1" min="0" max="17" class="form-control q-tour-age-input" data-tour-age="' + esc(key) + '" value="' +
                esc(!isNaN(ageShow) && ageShow > 0 ? String(ageShow) : '') +
                '" placeholder="—" aria-label="Child age">' +
                '<span class="q-tour-cost-child-age-unit">Y</span>' +
                '</span>';
        } else {
            nameHtml = '<span class="q-tour-cost-traveller-name">' + esc(name) + '</span>';
        }

        var rowClass = 'q-tour-cost-row' +
            (summary ? ' is-summary' : '') +
            (gstEditable ? ' q-tour-gst-row' : '') +
            (tcsEditable ? ' q-tour-tcs-row' : '') +
            (removable ? ' has-remove' : '') +
            (ageEditable ? ' has-child-age' : '');

        return '' +
            '<div class="' + rowClass + '" data-tour-key="' + esc(key) + '"' +
            (removable ? ' data-child-index="' + esc(removeIndex) + '"' : '') + '>' +
            '<div class="q-tour-cost-traveller">' +
            (rateSwitchHtml
                ? '<span class="q-tour-cost-avatar q-tour-cost-avatar-switch">' + rateSwitchHtml + '</span>'
                : '<span class="q-tour-cost-avatar" aria-hidden="true"><i class="' + icon + '"></i></span>') +
            '<div class="q-tour-cost-traveller-text">' +
            nameHtml +
            (subtitle ? '<span class="q-tour-cost-traveller-sub">' + esc(subtitle) + '</span>' : '') +
            '</div></div>' +
            controlsHtml +
            '<div class="q-tour-cost-amount q-price-field" data-tour-amount="' + esc(key) + '">' + esc(amountText) + '</div>' +
            '<div class="q-tour-cost-action">' +
            (removable
                ? (removeKind === 'child'
                    ? '<button type="button" class="btn q-tour-row-remove q-tour-child-remove" title="Remove child cost" aria-label="Remove child cost" data-remove-kind="child" data-child-index="' + esc(removeIndex) + '">' +
                    '<i class="fas fa-times" aria-hidden="true"></i></button>'
                    : '<button type="button" class="btn q-tour-row-remove" title="Remove" aria-label="Remove" data-remove-kind="' + esc(removeKind) + '">' +
                    '<i class="fas fa-times" aria-hidden="true"></i></button>')
                : '') +
            '</div>' +
            '</div>';
    }

    function removeTourCostChildAtIndex(childIndex) {
        childIndex = parseInt(childIndex, 10);
        if (isNaN(childIndex) || childIndex < 0) {
            return false;
        }
        var rows = readChildCostRows();
        if (childIndex >= rows.length) {
            return false;
        }
        rows.splice(childIndex, 1);
        qTourCostChildQtySync = true;
        try {
            writeChildCostRows(rows);
        } finally {
            qTourCostChildQtySync = false;
        }
        if (Array.isArray(qTourCostState.child_rates) && qTourCostState.child_rates.length > childIndex) {
            qTourCostState.child_rates.splice(childIndex, 1);
        }
        if (Array.isArray(qTourCostState.child_rates_edited) && qTourCostState.child_rates_edited.length > childIndex) {
            qTourCostState.child_rates_edited.splice(childIndex, 1);
        }
        snapshotTourCostFromDom();
        renderTourCostRows();
        recalcCosts();
        saveFormDraftToStorage();
        return true;
    }

    function getActivePricingSheet() {
        var $active = $('#qPricingSheetsHost .q-pricing-option-sheet.is-active');
        if (!$active.length) {
            $active = $('#qPricingSheetsHost .q-pricing-option-sheet').first();
        }
        return $active;
    }

    function getTourCostScope($fromEl) {
        if ($fromEl && $fromEl.length) {
            var $sheet = $fromEl.closest('.q-pricing-option-sheet');
            if ($sheet.length) {
                return $sheet.find('.q-sheet-tour-cost-rows');
            }
        }
        var $active = getActivePricingSheet();
        if ($active.length) {
            return $active.find('.q-sheet-tour-cost-rows');
        }
        return $('#qTourCostRows');
    }

    function tourCostRowsPresent() {
        return $('#qPricingSheetsHost .q-sheet-tour-cost-rows .q-tour-cost-row').length > 0 ||
            $('#qTourCostRows .q-tour-cost-row').length > 0;
    }

    function getSheetPackageBase($sheet) {
        var total = 0;
        $sheet.find('.q-cost').each(function () {
            var v = parseFloat($(this).val());
            if (!isNaN(v)) {
                total += v;
            }
        });
        var profit = syncSheetProfitFields($sheet, total);
        return roundTourMoney(total + profit);
    }

    function getSheetPerPersonRate($sheet, adults, children) {
        if (!$sheet || !$sheet.length) {
            return 0;
        }
        var counts = readGuestCounts();
        adults = adults != null ? adults : counts.adults;
        children = children != null ? children : counts.children;
        var pkgBase = getSheetPackageBase($sheet);
        if (pkgBase <= 0) {
            return 0;
        }
        var totalTravelers = Math.max(1, (parseInt(adults, 10) || 0) + (parseInt(children, 10) || 0));
        return roundTourMoney(pkgBase / totalTravelers);
    }

    /** @deprecated alias for older call sites */
    function getSheetAdultRate($sheet, adults) {
        return getSheetPerPersonRate($sheet, adults, readGuestCounts().children);
    }

    function buildTourCostRowsHtml(perPersonRate, taxOpts) {
        var counts = readGuestCounts();
        var childRows = readChildCostRows();
        qTourCostChildQtySync = true;
        try {
            writeChildCostRows(childRows);
        } finally {
            qTourCostChildQtySync = false;
        }
        counts = readGuestCounts();
        ensureTourCostChildRates(childRows.length);
        var tax = normalizeOptionTourTax(taxOpts || {
            hide_gst: $('#q_hide_gst_note').is(':checked') ? 1 : 0,
            hide_tcs: $('#q_hide_tcs').is(':checked') ? 1 : 0,
            gst_percent: qTourCostState.gst_percent,
            tcs_percent: qTourCostState.tcs_percent
        });
        var gstPct = tax.gst_percent;
        var rateStr = perPersonRate != null && perPersonRate !== '' ? String(perPersonRate) : '';
        var html = '';
        var adultRateShow = rateStr;
        if (parseInt(qTourCostState.adult_rate_edited, 10) === 1 && qTourCostState.adult_rate !== '' && qTourCostState.adult_rate != null) {
            adultRateShow = String(qTourCostState.adult_rate);
        }
        html += tourCostRowHtml({
            key: 'adult',
            icon: 'fas fa-user-friends',
            name: 'Adults',
            rate: adultRateShow,
            qty: counts.adults,
            qtyEditable: true,
            rateReadonly: false,
            editable: true,
            amountText: '0',
            removable: true,
            removeKind: 'adult'
        });
        ensureTourCostChildRateEditFlags(childRows.length);
        childRows.forEach(function (row, i) {
            var childRateShow = rateStr;
            if (qTourCostState.child_rates_edited[i] && qTourCostState.child_rates[i] !== '' && qTourCostState.child_rates[i] != null) {
                childRateShow = String(qTourCostState.child_rates[i]);
            } else if (parseInt(qTourCostState.adult_rate_edited, 10) === 1 && adultRateShow) {
                childRateShow = adultRateShow;
            }
            html += tourCostRowHtml({
                key: 'child_' + i,
                icon: 'fas fa-child',
                name: tourCostChildLabel(i, row.age),
                age: row.age,
                ageEditable: true,
                rate: childRateShow,
                qty: row.qty,
                qtyEditable: true,
                rateReadonly: false,
                editable: true,
                amountText: '0',
                removable: true,
                removeKind: 'child',
                removeIndex: i
            });
        });
        html += tourCostRowHtml({
            key: 'gst',
            icon: 'fas fa-percentage',
            name: 'GST',
            editable: false,
            hideMeta: true,
            summary: true,
            gstEditable: true,
            gstPct: gstPct,
            previewOn: !tax.hide_gst,
            amountText: '0',
            removable: true,
            removeKind: 'gst'
        });
        if (isInternationalQuotationTour()) {
            html += tourCostRowHtml({
                key: 'tcs',
                icon: 'fas fa-percentage',
                name: 'TCS',
                editable: false,
                hideMeta: true,
                summary: true,
                tcsEditable: true,
                tcsPct: tax.tcs_percent,
                previewOn: !tax.hide_tcs,
                amountText: '0'
            });
        }
        return html;
    }

    function renderTourCostRows() {
        var $sheets = $('#qPricingSheetsHost .q-pricing-option-sheet');
        var counts = readGuestCounts();
        if ($sheets.length) {
            $sheets.each(function () {
                var $sheet = $(this);
                var catId = String($sheet.attr('data-cat-id') || '');
                var tax = normalizeOptionTourTax(qPricingOptionsState[catId] || readSheetTourTaxState($sheet));
                var perPerson = getSheetPerPersonRate($sheet, counts.adults, counts.children);
                $sheet.find('.q-sheet-tour-cost-rows').html(buildTourCostRowsHtml(perPerson > 0 ? formatTourRateValue(perPerson) : '', tax));
            });
            return;
        }
        var $host = $('#qTourCostRows');
        if (!$host.length) {
            return;
        }
        var legacyRate = getSheetPerPersonRate(getActivePricingSheet(), counts.adults, counts.children);
        if (legacyRate <= 0 && qTourCostState.adult_rate) {
            legacyRate = parseFloat(qTourCostState.adult_rate) || 0;
        }
        $host.html(buildTourCostRowsHtml(legacyRate > 0 ? formatTourRateValue(legacyRate) : ''));
    }

    function snapshotTourCostFromDom($fromEl) {
        var $scope = getTourCostScope($fromEl);
        if ($scope.length) {
            var rows = readChildCostRows();
            var changed = false;
            rows.forEach(function (row, i) {
                var $qty = $scope.find('.q-tour-qty-input[data-tour-qty="child_' + i + '"]');
                if ($qty.length) {
                    var rawQty = String($qty.val() == null ? '' : $qty.val()).trim();
                    if (rawQty !== '') {
                        var q = parseInt(rawQty, 10);
                        if (!isNaN(q) && q >= 1 && q !== row.qty) {
                            row.qty = q;
                            changed = true;
                        }
                    }
                }
                var $age = $scope.find('.q-tour-age-input[data-tour-age="child_' + i + '"]');
                if ($age.length) {
                    var rawAge = String($age.val() == null ? '' : $age.val()).trim();
                    if (rawAge !== '') {
                        var a = parseInt(rawAge, 10);
                        if (!isNaN(a) && a >= 0 && a !== row.age) {
                            row.age = a;
                            changed = true;
                        }
                    }
                }
            });
            if (changed) {
                qTourCostChildQtySync = true;
                try {
                    writeChildCostRows(rows);
                } finally {
                    qTourCostChildQtySync = false;
                }
            }
            ensureTourCostChildRates(rows.length);
            var $sheetSnap = $scope.closest('.q-pricing-option-sheet');
            var taxSnap = readSheetTourTaxState($sheetSnap.length ? $sheetSnap : null);
            var $gst = $scope.find('.q-tour-gst-input').first();
            if ($gst.length) {
                var g = parseFloat($gst.val());
                if (!isNaN(g) && g >= 0) {
                    taxSnap.gst_percent = g;
                    if (!$sheetSnap.length || $sheetSnap.hasClass('is-active')) {
                        qTourCostState.gst_percent = g;
                    }
                }
            }
            var $tcs = $scope.find('.q-tour-tcs-input').first();
            if ($tcs.length) {
                var tcsVal = parseFloat($tcs.val());
                if (!isNaN(tcsVal) && tcsVal >= 0) {
                    taxSnap.tcs_percent = tcsVal;
                    if (!$sheetSnap.length || $sheetSnap.hasClass('is-active')) {
                        qTourCostState.tcs_percent = tcsVal;
                    }
                }
            }
            if ($sheetSnap.length) {
                writeSheetTourTaxState($sheetSnap, taxSnap);
            }
            return;
        }
        ensureTourCostChildRates(readChildCostRows().length);
    }

    function readTourRateFromScope($scope, key, fallback) {
        var $input = $scope && $scope.length ? $scope.find('.q-tour-rate-input[data-tour-key="' + key + '"]') : $();
        if ($input.length) {
            var raw = String($input.val() == null ? '' : $input.val()).trim();
            if (raw !== '') {
                var n = parseFloat(raw);
                if (!isNaN(n) && n >= 0) {
                    return roundTourMoney(n);
                }
            }
        }
        var fb = parseFloat(fallback);
        return !isNaN(fb) && fb >= 0 ? roundTourMoney(fb) : 0;
    }

    function buildTourCostBreakdownFromEditedRates($scope, adults, childRows) {
        adults = Math.max(0, parseInt(adults, 10) || 0);
        childRows = Array.isArray(childRows) ? childRows : [];
        ensureTourCostChildRateEditFlags(childRows.length);
        var adultRate = readTourRateFromScope($scope, 'adult', qTourCostState.adult_rate);
        var adultAmount = roundTourMoney(adultRate * adults);
        var childAmounts = [];
        var childRates = [];
        var childTotalQty = 0;
        childRows.forEach(function (row, i) {
            var qty = Math.max(0, parseInt(row.qty, 10) || 0);
            childTotalQty += qty;
            var fallback = (qTourCostState.child_rates_edited[i] && qTourCostState.child_rates[i] != null && qTourCostState.child_rates[i] !== '')
                ? qTourCostState.child_rates[i]
                : adultRate;
            var rate = readTourRateFromScope($scope, 'child_' + i, fallback);
            childRates.push(String(rate));
            childAmounts.push(roundTourMoney(rate * qty));
        });
        var packageTotal = roundTourMoney(adultAmount + childAmounts.reduce(function (s, v) { return s + v; }, 0));
        var totalTravelers = Math.max(1, adults + childTotalQty);
        return {
            package_total: packageTotal,
            total_travelers: totalTravelers,
            per_person: adultRate,
            adult_amount: adultAmount,
            child_amounts: childAmounts,
            child_qtys: childRows.map(function (r) { return r.qty; }),
            adult_rate: adultRate,
            child_rate: adultRate,
            child_rates: childRates
        };
    }

    function collectTourCostPayload(packageTotalOverride, $scopeEl) {
        snapshotTourCostFromDom($scopeEl);
        var counts = readGuestCounts();
        var childRows = readChildCostRows();
        var childQtys = childRows.map(function (r) { return r.qty; });
        var ages = childRows.map(function (r) { return r.age; });
        var $sheet = $scopeEl && $scopeEl.length ? $scopeEl.closest('.q-pricing-option-sheet') : getActivePricingSheet();
        var $scope = $scopeEl && $scopeEl.length
            ? ($scopeEl.hasClass('q-sheet-tour-cost-rows') || $scopeEl.is('#qTourCostRows') ? $scopeEl : getTourCostScope($scopeEl))
            : getTourCostScope($sheet);
        var packageTotal;
        if (packageTotalOverride != null && !isNaN(packageTotalOverride)) {
            packageTotal = roundTourMoney(packageTotalOverride);
        } else if ($sheet.length) {
            packageTotal = getSheetPackageBase($sheet);
        } else {
            packageTotal = roundTourMoney(String($('#q_package_total').val() || '').replace(/,/g, ''));
        }
        var breakdown;
        var ratesEdited = tourCostRatesAreUserEdited();
        if (ratesEdited) {
            breakdown = buildTourCostBreakdownFromEditedRates($scope, counts.adults, childRows);
            packageTotal = breakdown.package_total;
        } else {
            breakdown = buildPackageTravelerBreakdown(packageTotal, counts.adults, childQtys);
        }
        var taxForSheet = readSheetTourTaxState($sheet.length ? $sheet : null);
        var hideGstPreview = !!taxForSheet.hide_gst;
        var gstPct = taxForSheet.gst_percent;
        var gst = roundTourMoney(breakdown.package_total * gstPct / 100);
        var international = isInternationalQuotationTour();
        var hideTcsPreview = !!taxForSheet.hide_tcs;
        var tcsPct = taxForSheet.tcs_percent;
        var tcs = international ? roundTourMoney(breakdown.package_total * tcsPct / 100) : 0;
        var gstForTotal = hideGstPreview ? 0 : gst;
        var tcsForTotal = hideTcsPreview ? 0 : tcs;
        var grand = roundTourMoney(breakdown.package_total + gstForTotal + tcsForTotal);
        if ($sheet.length) {
            writeSheetTourTaxState($sheet, {
                hide_gst: hideGstPreview ? 1 : 0,
                hide_tcs: hideTcsPreview ? 1 : 0,
                gst_percent: gstPct,
                tcs_percent: tcsPct
            });
        }
        if (!$sheet.length || $sheet.hasClass('is-active')) {
            qTourCostState.gst_percent = gstPct;
            qTourCostState.tcs_percent = tcsPct;
        }
        var childRates = [];
        var i;
        if (ratesEdited && Array.isArray(breakdown.child_rates)) {
            childRates = breakdown.child_rates.slice();
        } else {
            for (i = 0; i < childRows.length; i++) {
                childRates.push(String(breakdown.per_person != null ? breakdown.per_person : 0));
            }
        }
        if (!ratesEdited) {
            qTourCostState.adult_rate = breakdown.per_person > 0 ? String(breakdown.per_person) : '';
            qTourCostState.child_rates = childRates.slice();
        } else {
            qTourCostState.adult_rate = String(breakdown.adult_rate != null ? breakdown.adult_rate : '');
            qTourCostState.child_rates = childRates.slice();
        }
        qTourCostState.child_qtys = childQtys.slice();
        qTourCostState.children_ages = ages.slice();
        return {
            adult_rate: qTourCostState.adult_rate,
            adult_rate_edited: parseInt(qTourCostState.adult_rate_edited, 10) === 1 ? 1 : 0,
            child_rates: childRates,
            child_rates_edited: Array.isArray(qTourCostState.child_rates_edited) ? qTourCostState.child_rates_edited.slice() : [],
            children_ages: ages.slice(),
            child_qtys: childQtys.slice(),
            infant_rate: '',
            adults: counts.adults,
            children: breakdown.total_travelers - counts.adults,
            total_travelers: breakdown.total_travelers,
            per_person: breakdown.per_person,
            adult_amount: breakdown.adult_amount,
            child_amount: roundTourMoney(breakdown.child_amounts.reduce(function (s, v) { return s + v; }, 0)),
            child_amounts: breakdown.child_amounts.slice(),
            infant_amount: 0,
            package_total: breakdown.package_total,
            subtotal: breakdown.package_total,
            gst_percent: gstPct,
            gst_amount: gst,
            tcs_percent: tcsPct,
            tcs_amount: tcs,
            hide_tcs: hideTcsPreview ? 1 : 0,
            international_tour: international ? 1 : 0,
            grand_total: grand,
            hide_gst: hideGstPreview ? 1 : 0,
            rates_edited: ratesEdited ? 1 : 0
        };
    }

    function setTourRateDisplay($scope, key, value, force) {
        var rateText = value != null && value !== '' ? String(roundTourMoney(value)) : '0';
        var $input = $scope.find('.q-tour-rate-input[data-tour-key="' + key + '"]');
        if ($input.length) {
            if (force || !$input.is(':focus')) {
                $input.val(rateText === '0' && (value === '' || value == null) ? '' : rateText);
            }
            return;
        }
        $scope.find('[data-tour-rate="' + key + '"]').text(rateText);
    }

    function updateTourCostDomFromPayload($scope, payload) {
        if (!$scope || !$scope.length || !payload) {
            return;
        }
        var childRows = readChildCostRows();
        var perPerson = payload.per_person != null ? payload.per_person : payload.adult_rate;
        var ratesEdited = !!payload.rates_edited || tourCostRatesAreUserEdited();
        ensureTourCostChildRateEditFlags(childRows.length);
        if (!ratesEdited || !parseInt(qTourCostState.adult_rate_edited, 10)) {
            setTourRateDisplay($scope, 'adult', perPerson);
        } else {
            setTourRateDisplay($scope, 'adult', qTourCostState.adult_rate || perPerson);
        }
        $scope.find('[data-tour-amount="adult"]').text(formatTourMoney(payload.adult_amount));
        var childAmounts = Array.isArray(payload.child_amounts) ? payload.child_amounts : [];
        var childRates = Array.isArray(payload.child_rates) ? payload.child_rates : [];
        var i;
        for (i = 0; i < childRows.length; i++) {
            var childAmt = childAmounts[i] != null ? childAmounts[i] : 0;
            var childRateVal = (ratesEdited && (qTourCostState.child_rates_edited[i] || parseInt(qTourCostState.adult_rate_edited, 10) === 1))
                ? (childRates[i] != null ? childRates[i] : (qTourCostState.child_rates[i] != null ? qTourCostState.child_rates[i] : perPerson))
                : perPerson;
            setTourRateDisplay($scope, 'child_' + i, childRateVal);
            $scope.find('[data-tour-amount="child_' + i + '"]').text(formatTourMoney(childAmt));
            var $qty = $scope.find('.q-tour-qty-input[data-tour-qty="child_' + i + '"]');
            if ($qty.length && !$qty.is(':focus')) {
                $qty.val(String(childRows[i].qty));
            }
            var $age = $scope.find('.q-tour-age-input[data-tour-age="child_' + i + '"]');
            if ($age.length && !$age.is(':focus')) {
                var ageNum = parseInt(childRows[i].age, 10);
                $age.val(!isNaN(ageNum) && ageNum > 0 ? String(ageNum) : '');
            }
        }
            $scope.find('.q-tour-gst-row').show();
            $scope.find('.q-tour-gst-input').each(function () {
                if (!$(this).is(':focus')) {
                    $(this).val(String(payload.gst_percent || 5));
                }
            });
        $scope.find('[data-tour-amount="gst"]').text(formatTourMoney(payload.gst_amount))
            .toggleClass('is-excluded', !!payload.hide_gst);
        $scope.find('.q-tour-gst-rate-switch').each(function () {
            if (!$(this).is(':focus')) {
                $(this).prop('checked', !payload.hide_gst);
            }
        });
        if (payload.international_tour) {
            $scope.find('.q-tour-tcs-row').show();
            $scope.find('.q-tour-tcs-input').each(function () {
                if (!$(this).is(':focus')) {
                    $(this).val(String(payload.tcs_percent != null ? payload.tcs_percent : 2));
                }
            });
            $scope.find('[data-tour-amount="tcs"]').text(formatTourMoney(payload.tcs_amount))
                .toggleClass('is-excluded', !!payload.hide_tcs);
            $scope.find('.q-tour-tcs-rate-switch').each(function () {
                if (!$(this).is(':focus')) {
                    $(this).prop('checked', !payload.hide_tcs);
                }
            });
        } else {
            $scope.find('.q-tour-tcs-row').hide();
        }
    }

    function applyRateDrivenPackageToSheet($sheet, packageTotal) {
        if (!$sheet || !$sheet.length) {
            return;
        }
        packageTotal = roundTourMoney(packageTotal);
        var totalCost = roundTourMoney(String($sheet.find('.q-sheet-total-cost').val() || '').replace(/,/g, ''));
        var profit = roundTourMoney(packageTotal - totalCost);
        if (profit < 0) {
            profit = 0;
            packageTotal = totalCost;
        }
        $sheet.attr('data-profit-source', 'amount');
        var $amt = $sheet.find('.q-sheet-profit-amount');
        var $pct = $sheet.find('.q-sheet-profit-percent');
        if (!$amt.is(':focus')) {
            $amt.val(profit > 0 ? String(profit) : '');
        }
        if (!$pct.is(':focus')) {
            $pct.val(totalCost > 0 && profit > 0 ? formatProfitPercent(profit / totalCost * 100) : (profit > 0 ? '' : '0'));
        }
        $sheet.find('.q-sum-selling').text(formatTourMoney(packageTotal));
        $sheet.find('.q-sheet-package-total').val(money(packageTotal));
        var counts = readGuestCounts();
        var totalTravelers = Math.max(1, counts.adults + counts.children);
        var perPerson = roundTourMoney(packageTotal / totalTravelers);
        var $ppa = $sheet.find('.q-sheet-price-per-adult');
        if (!$ppa.is(':focus')) {
            $ppa.val(packageTotal > 0 ? String(perPerson) : '').attr('data-user-edited', '1');
        }
    }

    function recalcTourCostForSheet($sheet) {
        if (!$sheet || !$sheet.length) {
            return null;
        }
        var $rows = $sheet.find('.q-sheet-tour-cost-rows');
        if (!$rows.length || !$rows.find('.q-tour-cost-row').length) {
            return null;
        }
        var counts = readGuestCounts();
        var packageTotal = getSheetPackageBase($sheet);
        var ratesEdited = tourCostRatesAreUserEdited();
        var perPerson = getSheetPerPersonRate($sheet, counts.adults, counts.children);
        var $ppa = $sheet.find('.q-sheet-price-per-adult');
        var payload = collectTourCostPayload(ratesEdited ? null : packageTotal, $sheet);
        if (ratesEdited && payload) {
            applyRateDrivenPackageToSheet($sheet, payload.package_total);
            packageTotal = payload.package_total;
            perPerson = payload.per_person;
        }
        if (!$ppa.is(':focus') && !ratesEdited) {
            $ppa.val(perPerson > 0 ? String(perPerson) : '').removeAttr('data-user-edited');
        }
        updateTourCostDomFromPayload($rows, payload);
        $sheet.find('.q-sheet-tour-grand').text(formatTourMoney(payload.grand_total));
        $sheet.find('.q-sheet-quotation-total').val(money(payload.grand_total));
        return payload;
    }

    function recalcTourCostCardLegacy() {
        var $host = $('#qTourCostRows');
        if (!$host.length || !$host.find('.q-tour-cost-row').length) {
            return null;
        }
        var payload = collectTourCostPayload(null, null);
        updateTourCostDomFromPayload($host, payload);
        $('#qTourCostGrand').text(formatTourMoney(payload.grand_total));
        return payload;
    }

    function recalcTourCostCard() {
        return recalcAllTourCostCards();
    }

    function recalcAllTourCostCards() {
        var $sheets = $('#qPricingSheetsHost .q-pricing-option-sheet');
        var activePayload = null;
        if ($sheets.length) {
            $sheets.each(function () {
                var $sheet = $(this);
                var payload = recalcTourCostForSheet($sheet);
                if ($sheet.hasClass('is-active')) {
                    activePayload = payload;
                }
            });
            if (!activePayload) {
                activePayload = recalcTourCostForSheet($sheets.first());
            }
        } else {
            activePayload = recalcTourCostCardLegacy();
        }
        if (activePayload) {
            var $active = getActivePricingSheet();
            $('#q_quotation_total').val(money(activePayload.grand_total));
            $('#q_package_total').val(money(activePayload.package_total != null ? activePayload.package_total : activePayload.subtotal));
            $('#q_price_per_adult').val($active.length ? ($active.find('.q-sheet-price-per-adult').val() || '') : (activePayload.per_person || activePayload.adult_rate || ''));
            qTourCostState.adult_rate = activePayload.adult_rate || '';
            if (Array.isArray(activePayload.children_ages) || Array.isArray(activePayload.child_qtys)) {
                var rows = [];
                var ages = Array.isArray(activePayload.children_ages) ? activePayload.children_ages : readChildCostRows().map(function (r) { return r.age; });
                var qtys = Array.isArray(activePayload.child_qtys) ? activePayload.child_qtys : [];
                var ri;
                for (ri = 0; ri < ages.length; ri++) {
                    rows.push({
                        age: ages[ri],
                        qty: qtys[ri] != null ? qtys[ri] : 1
                    });
                }
                qTourCostChildQtySync = true;
                try {
                    writeChildCostRows(rows, { skipChildrenField: true });
                    var totalKids = rows.reduce(function (s, r) { return s + (parseInt(r.qty, 10) || 0); }, 0);
                    $('#q_children').val(String(totalKids));
                } finally {
                    qTourCostChildQtySync = false;
                }
            }
            $('#q_tour_cost_json').val(JSON.stringify(activePayload));
        }
        return activePayload;
    }

    function syncTourCostAdultRateFromSheet($sheet, force) {
        if (!$sheet || !$sheet.length) {
            $sheet = getActivePricingSheet();
        }
        if (!$sheet.length) {
            return;
        }
        if (!force && tourCostRatesAreUserEdited()) {
            return;
        }
        var counts = readGuestCounts();
        var perPerson = getSheetPerPersonRate($sheet, counts.adults, counts.children);
        var $ppa = $sheet.find('.q-sheet-price-per-adult');
        if (!$ppa.is(':focus')) {
            $ppa.val(perPerson > 0 ? String(perPerson) : '').removeAttr('data-user-edited');
        }
        var $rows = $sheet.find('.q-sheet-tour-cost-rows');
        setTourRateDisplay($rows, 'adult', perPerson > 0 ? perPerson : '', !!force);
        $rows.find('.q-tour-rate-input[data-tour-key^="child_"]').each(function () {
            var key = String($(this).attr('data-tour-key') || '');
            setTourRateDisplay($rows, key, perPerson > 0 ? perPerson : '', !!force);
        });
        $rows.find('[data-tour-rate="adult"], [data-tour-rate^="child_"]').each(function () {
            $(this).text(perPerson > 0 ? String(perPerson) : '0');
        });
    }

    function markTourCostAutoSaved($badge) {
        if (!$badge || !$badge.length) {
            $badge = getActivePricingSheet().find('.q-sheet-tour-autosave');
        }
        if (!$badge.length) {
            $badge = $('#qTourCostAutoSave');
        }
        if (!$badge.length) {
            return;
        }
        $badge.addClass('is-on');
        if (qTourCostAutoSaveTimer) {
            clearTimeout(qTourCostAutoSaveTimer);
        }
        qTourCostAutoSaveTimer = setTimeout(function () {
            $badge.removeClass('is-on');
        }, 4000);
    }

    function applyTourCostState(state) {
        state = state || {};
        qTourCostState = defaultTourCostState();
        if (state.adult_rate != null) qTourCostState.adult_rate = state.adult_rate;
        if (state.adult_rate_edited != null) qTourCostState.adult_rate_edited = parseInt(state.adult_rate_edited, 10) === 1 ? 1 : 0;
        if (Array.isArray(state.child_rates)) qTourCostState.child_rates = state.child_rates.slice();
        if (Array.isArray(state.child_rates_edited)) qTourCostState.child_rates_edited = state.child_rates_edited.slice();
        if (state.infant_rate != null) qTourCostState.infant_rate = state.infant_rate;
        if (state.gst_percent != null) qTourCostState.gst_percent = state.gst_percent;
        if (state.tcs_percent != null && state.tcs_percent !== '') qTourCostState.tcs_percent = state.tcs_percent;
        if (state.hide_gst != null && state.hide_gst !== '') {
            $('#q_hide_gst_note').prop('checked', parseInt(state.hide_gst, 10) === 1);
        }
        if (state.hide_tcs != null && state.hide_tcs !== '') {
            $('#q_hide_tcs').prop('checked', parseInt(state.hide_tcs, 10) === 1);
        } else if (state.apply_tcs != null && state.apply_tcs !== '') {
            $('#q_hide_tcs').prop('checked', parseInt(state.apply_tcs, 10) !== 1);
        }
        var activeTaxId = String(qActiveHotelCategoryId || '');
        if (activeTaxId) {
            if (!qPricingOptionsState[activeTaxId]) {
                qPricingOptionsState[activeTaxId] = defaultPricingSheetState();
            }
            var appliedTax = normalizeOptionTourTax({
                hide_gst: state.hide_gst != null ? state.hide_gst : ($('#q_hide_gst_note').is(':checked') ? 1 : 0),
                hide_tcs: state.hide_tcs != null
                    ? state.hide_tcs
                    : (state.apply_tcs != null ? (parseInt(state.apply_tcs, 10) !== 1 ? 1 : 0) : ($('#q_hide_tcs').is(':checked') ? 1 : 0)),
                gst_percent: state.gst_percent != null ? state.gst_percent : qTourCostState.gst_percent,
                tcs_percent: state.tcs_percent != null && state.tcs_percent !== '' ? state.tcs_percent : qTourCostState.tcs_percent
            });
            qPricingOptionsState[activeTaxId].hide_gst = appliedTax.hide_gst;
            qPricingOptionsState[activeTaxId].hide_tcs = appliedTax.hide_tcs;
            qPricingOptionsState[activeTaxId].gst_percent = appliedTax.gst_percent;
            qPricingOptionsState[activeTaxId].tcs_percent = appliedTax.tcs_percent;
        }
        syncTourCostOptUiFromMasters();
        if (Array.isArray(state.children_ages) || Array.isArray(state.child_qtys)) {
            var agesApply = Array.isArray(state.children_ages) ? state.children_ages : [];
            var qtysApply = Array.isArray(state.child_qtys) ? state.child_qtys : [];
            var rowsApply = [];
            var ai;
            for (ai = 0; ai < agesApply.length; ai++) {
                rowsApply.push({
                    age: agesApply[ai],
                    qty: qtysApply[ai] != null ? qtysApply[ai] : 1
                });
            }
            qTourCostChildQtySync = true;
            try {
                writeChildCostRows(rowsApply);
            } finally {
                qTourCostChildQtySync = false;
            }
        }
        var $active = getActivePricingSheet();
        if ($active.length && (state.per_person != null || state.adult_rate != null)) {
            var pp = state.per_person != null ? state.per_person : state.adult_rate;
            $active.find('.q-sheet-price-per-adult').val(pp).removeAttr('data-user-edited');
        }
        renderTourCostRows();
        recalcAllTourCostCards();
    }

    function recalcOnePricingSheet($sheet, adults) {
        syncSheetFlightFromServices($sheet);
        syncSheetHotelFromCategory($sheet);
        syncSheetLandFromItinerary($sheet);

        var total = 0;
        $sheet.find('.q-cost').each(function () {
            var v = parseFloat($(this).val());
            if (!isNaN(v)) total += v;
        });
        $sheet.find('.q-sheet-total-cost').val(money(total));
        $sheet.find('.q-sum-total').text(formatTourMoney(total));

        var profit = syncSheetProfitFields($sheet, total);
        var pkgBase = total + profit;
        $sheet.find('.q-sheet-adult-lbl').text(adults);
        $('#qPricingSheetsHost .q-matrix-adult-lbl').text(adults);
        $sheet.find('.q-sum-selling').text(formatTourMoney(pkgBase));
        $sheet.find('.q-sheet-package-total').val(money(pkgBase));

        var counts = readGuestCounts();
        var totalTravelers = Math.max(1, counts.adults + counts.children);
        var $ppa = $sheet.find('.q-sheet-price-per-adult');
        var perPerson = roundTourMoney(roundTourMoney(pkgBase) / totalTravelers);
        if (!$ppa.is(':focus') && !tourCostRatesAreUserEdited()) {
            $ppa.val(pkgBase > 0 ? perPerson : '').removeAttr('data-user-edited');
        }
        $sheet.find('.q-sheet-quotation-total').val(money(pkgBase));
        if (tourCostRowsPresent() && $sheet.find('.q-sheet-tour-cost-rows .q-tour-cost-row').length) {
            recalcTourCostForSheet($sheet);
        }
    }

    function syncLegacyPricingFieldsFromActiveSheet() {
        var $active = getActivePricingSheet();
        if (!$active.length) {
            return;
        }
        $('#q_total_cost').val($active.find('.q-sheet-total-cost').val() || '0');
        $('#q_profit_percent').val($active.find('.q-sheet-profit-percent').val() || '');
        $('#q_profit_amount').val($active.find('.q-sheet-profit-amount').val() || '');
        syncActiveTourTaxMastersFromSheet($active);
        var payload = recalcTourCostForSheet($active);
        if (payload) {
            $('#q_quotation_total').val(money(payload.grand_total));
            $('#q_package_total').val(money(payload.package_total != null ? payload.package_total : payload.subtotal));
            $('#q_price_per_adult').val($active.find('.q-sheet-price-per-adult').val() || '');
            qTourCostState.adult_rate = payload.adult_rate || '';
            if (Array.isArray(payload.children_ages) || Array.isArray(payload.child_qtys)) {
                var agesLeg = Array.isArray(payload.children_ages) ? payload.children_ages : readChildCostRows().map(function (r) { return r.age; });
                var qtysLeg = Array.isArray(payload.child_qtys) ? payload.child_qtys : [];
                var rowsLeg = [];
                var li;
                for (li = 0; li < agesLeg.length; li++) {
                    rowsLeg.push({
                        age: agesLeg[li],
                        qty: qtysLeg[li] != null ? qtysLeg[li] : 1
                    });
                }
                qTourCostChildQtySync = true;
                try {
                    writeChildCostRows(rowsLeg, { skipChildrenField: true });
                    var kidsLeg = rowsLeg.reduce(function (s, r) { return s + (parseInt(r.qty, 10) || 0); }, 0);
                    $('#q_children').val(String(kidsLeg));
                } finally {
                    qTourCostChildQtySync = false;
                }
            }
            $('#q_tour_cost_json').val(JSON.stringify(payload));
        }
    }

    function recalcCosts() {
        var adults = readGuestCounts().adults;
        var $sheets = $('#qPricingSheetsHost .q-pricing-option-sheet');
        if (!$sheets.length) {
            if (!tourCostRowsPresent()) {
                renderTourCostRows();
            }
            recalcAllTourCostCards();
            updateCommercialHeaderTotals();
            return;
        }
        if (!tourCostRowsPresent()) {
            renderTourCostRows();
        }
        $sheets.each(function () {
            recalcOnePricingSheet($(this), adults);
        });
        $('#qPricingSheetsHost .q-pricing-option-sheet').removeClass('is-active');
        $('#qPricingSheetsHost .q-pricing-option-sheet[data-cat-id="' + String(qActiveHotelCategoryId || '').replace(/"/g, '\\"') + '"]').addClass('is-active');
        syncLegacyPricingFieldsFromActiveSheet();
        refreshPricingVisibilityIfNeeded();
        updateCommercialHeaderTotals();
    }

    function collectPricingOptionsPayload() {
        snapshotPricingSheets();
        var data = collectHotelCategories();
        var options = [];
        (data.categories || []).forEach(function (cat, idx) {
            var state = qPricingOptionsState[cat.id] || defaultPricingSheetState();
            var $sheet = $('#qPricingSheetsHost .q-pricing-option-sheet').filter(function () {
                return String($(this).attr('data-cat-id') || '') === String(cat.id);
            }).first();
            var taxOpt = $sheet.length
                ? readSheetTourTaxState($sheet)
                : normalizeOptionTourTax(state);
            var sheetTourCost = $sheet.length ? collectTourCostPayload(null, $sheet) : null;
            options.push({
                category_id: cat.id,
                label: cat.label || defaultHotelCategoryLabel(idx),
                fixed: state.fixed || {},
                fixed_parts: state.fixed_parts || {},
                row_labels: state.row_labels || {},
                custom: state.custom || [],
                user_edited: state.user_edited || {},
                profit_percent: state.profit_percent || '',
                profit_amount: state.profit_amount || '',
                profit_source: state.profit_source === 'amount' || state.profit_source === 'percent' ? state.profit_source : '',
                price_per_adult: state.price_per_adult || '',
                price_per_adult_edited: state.price_per_adult_edited || 0,
                hide_gst: taxOpt.hide_gst,
                hide_tcs: taxOpt.hide_tcs,
                gst_percent: taxOpt.gst_percent,
                tcs_percent: taxOpt.tcs_percent,
                tour_cost: sheetTourCost,
                total_cost: $sheet.length ? String($sheet.find('.q-sheet-total-cost').val() || '').replace(/,/g, '') : '',
                package_total: $sheet.length ? String($sheet.find('.q-sheet-package-total').val() || '').replace(/,/g, '') : '',
                quotation_total: $sheet.length ? String($sheet.find('.q-sheet-quotation-total').val() || '').replace(/,/g, '') : '',
                hotel_total: hotelTotalForCategory(cat),
                hotel_count: (cat.hotels || []).length
            });
        });
        var activeId = String(qActiveHotelCategoryId || '');
        var active = options.find(function (o) { return String(o.category_id) === activeId; }) || options[0] || null;
        return {
            fixed: active ? (active.fixed || {}) : {},
            custom: active ? (active.custom || []) : [],
            user_edited: active ? (active.user_edited || {}) : {},
            options: options,
            active_option_id: active ? active.category_id : activeId,
            pricing_notes: $.trim($('#q_pricing_notes').val() || ''),
            include_travel_insurance: isTravelInsuranceInclusionEnabled() ? 1 : 0,
            tour_cost: active && active.tour_cost ? active.tour_cost : collectTourCostPayload(),
            hotel_categories: {
                active_category_id: data.active_category_id,
                options: (function () {
                    var hc = {};
                    options.forEach(function (o) {
                        hc[o.category_id] = {
                            label: o.label,
                            hotel_total: o.hotel_total,
                            hotel_count: o.hotel_count
                        };
                    });
                    return hc;
                })()
            },
            itinerary_meta: collectItineraryMeta()
        };
    }

    function applyPricingNotes(notes) {
        $('#q_pricing_notes').val(notes != null ? String(notes) : '');
    }

    function rawNumber(id) {
        var v = ('' + $(id).val()).replace(/,/g, '');
        var n = parseFloat(v);
        return isNaN(n) ? 0 : n;
    }

    /* ------------------------------------------------------------------ */
    /* USD converter                                                       */
    /* ------------------------------------------------------------------ */
    var $lastFocusedCost = null;
    $(document).on('focus', '#qPricingSheetsHost .q-cost, #qPricingSheetsHost .q-sheet-profit-percent, #qPricingSheetsHost .q-sheet-profit-amount, #qPricingSheetsHost .q-sheet-price-per-adult, .q-sheet-tour-cost-rows .q-tour-rate-input, .q-sheet-tour-cost-rows .q-tour-gst-input, .q-sheet-tour-cost-rows .q-tour-tcs-input, .q-sheet-tour-cost-rows .q-tour-qty-input, #qTourCostRows .q-tour-rate-input, #qTourCostRows .q-tour-gst-input, #qTourCostRows .q-tour-tcs-input, #qTourCostRows .q-tour-qty-input', function () {
        $lastFocusedCost = $(this);
        qCalcUpdateTargetLabel();
    });

    $(document).on('input change', '.q-sheet-tour-cost-rows .q-tour-rate-input, #qTourCostRows .q-tour-rate-input', function () {
        var $input = $(this);
        var key = String($input.attr('data-tour-key') || '');
        var raw = String($input.val() == null ? '' : $input.val()).trim();
        var rate = parseFloat(raw);
        if (raw === '' || isNaN(rate) || rate < 0) {
            rate = 0;
        } else {
            rate = roundTourMoney(rate);
        }
        var $sheet = $input.closest('.q-pricing-option-sheet');
        var childRows = readChildCostRows();
        ensureTourCostChildRateEditFlags(childRows.length);
        if (key === 'adult') {
            qTourCostState.adult_rate_edited = 1;
            qTourCostState.adult_rate = String(rate);
            var $childRateTargets = $sheet.length
                ? $sheet.find('.q-tour-rate-input[data-tour-key^="child_"]')
                : $('#qTourCostRows .q-tour-rate-input[data-tour-key^="child_"]');
            $childRateTargets.each(function () {
                var cKey = String($(this).attr('data-tour-key') || '');
                var m = cKey.match(/^child_(\d+)$/);
                if (!m) {
                    return;
                }
                var idx = parseInt(m[1], 10);
                if (qTourCostState.child_rates_edited[idx]) {
                    return;
                }
                if (!$(this).is(':focus')) {
                    $(this).val(String(rate));
                }
                qTourCostState.child_rates[idx] = String(rate);
            });
        } else {
            var cm = key.match(/^child_(\d+)$/);
            if (cm) {
                var cIdx = parseInt(cm[1], 10);
                qTourCostState.child_rates_edited[cIdx] = 1;
                qTourCostState.child_rates[cIdx] = String(rate);
            }
        }
        if ($sheet.length) {
            var payload = recalcTourCostForSheet($sheet);
            if (payload && $sheet.hasClass('is-active')) {
                $('#q_quotation_total').val(money(payload.grand_total));
                $('#q_package_total').val(money(payload.package_total != null ? payload.package_total : payload.subtotal));
                $('#q_price_per_adult').val($sheet.find('.q-sheet-price-per-adult').val() || '');
                $('#q_total_cost').val($sheet.find('.q-sheet-total-cost').val() || '0');
                $('#q_profit_percent').val($sheet.find('.q-sheet-profit-percent').val() || '');
                $('#q_profit_amount').val($sheet.find('.q-sheet-profit-amount').val() || '');
                $('#q_tour_cost_json').val(JSON.stringify(payload));
            }
        } else {
            recalcAllTourCostCards();
        }
        markTourCostAutoSaved($sheet.find('.q-sheet-tour-autosave'));
        saveFormDraftToStorage();
    });

    $(document).on('input change', '.q-sheet-tour-cost-rows .q-tour-gst-input, #qTourCostRows .q-tour-gst-input', function () {
        var $sheet = $(this).closest('.q-pricing-option-sheet');
        snapshotTourCostFromDom($(this));
        if ($sheet.length) {
            var payload = recalcTourCostForSheet($sheet);
            syncActiveTourTaxMastersFromSheet($sheet);
            if (payload && $sheet.hasClass('is-active')) {
                $('#q_quotation_total').val(money(payload.grand_total));
                $('#q_package_total').val(money(payload.package_total != null ? payload.package_total : payload.subtotal));
                $('#q_price_per_adult').val($sheet.find('.q-sheet-price-per-adult').val() || '');
                qTourCostState.adult_rate = payload.adult_rate || '';
                $('#q_tour_cost_json').val(JSON.stringify(payload));
            }
        } else {
            recalcAllTourCostCards();
        }
        markTourCostAutoSaved($sheet.find('.q-sheet-tour-autosave'));
        saveFormDraftToStorage();
    });

    $(document).on('input change', '.q-sheet-tour-cost-rows .q-tour-tcs-input, #qTourCostRows .q-tour-tcs-input', function () {
        var $sheet = $(this).closest('.q-pricing-option-sheet');
        snapshotTourCostFromDom($(this));
        if ($sheet.length) {
            var payload = recalcTourCostForSheet($sheet);
            syncActiveTourTaxMastersFromSheet($sheet);
            if (payload && $sheet.hasClass('is-active')) {
                $('#q_quotation_total').val(money(payload.grand_total));
                $('#q_package_total').val(money(payload.package_total != null ? payload.package_total : payload.subtotal));
                $('#q_price_per_adult').val($sheet.find('.q-sheet-price-per-adult').val() || '');
                qTourCostState.adult_rate = payload.adult_rate || '';
                $('#q_tour_cost_json').val(JSON.stringify(payload));
            }
        } else {
            recalcAllTourCostCards();
        }
        markTourCostAutoSaved($sheet.find('.q-sheet-tour-autosave'));
        saveFormDraftToStorage();
    });

    function applyTourCostChildQty($input, newQty) {
        var key = String($input.attr('data-tour-qty') || '');
        var m = key.match(/^child_(\d+)$/);
        if (!m) {
            return;
        }
        var childIndex = parseInt(m[1], 10);
        var rows = readChildCostRows();
        if (childIndex < 0 || childIndex >= rows.length) {
            return;
        }
        newQty = Math.max(1, parseInt(newQty, 10) || 1);
        rows[childIndex].qty = newQty;
        $input.val(String(newQty));
        qTourCostChildQtySync = true;
        try {
            writeChildCostRows(rows);
            recalcCosts();
        } finally {
            qTourCostChildQtySync = false;
        }
        markTourCostAutoSaved($input.closest('.q-pricing-option-sheet').find('.q-sheet-tour-autosave'));
        saveFormDraftToStorage();
    }

    function applyTourCostChildAge($input, newAge) {
        var key = String($input.attr('data-tour-age') || '');
        var m = key.match(/^child_(\d+)$/);
        if (!m) {
            return;
        }
        var childIndex = parseInt(m[1], 10);
        var rows = readChildCostRows();
        if (childIndex < 0 || childIndex >= rows.length) {
            return;
        }
        newAge = parseInt(newAge, 10);
        if (isNaN(newAge) || newAge < 0) {
            newAge = 0;
        }
        if (newAge > 17) {
            newAge = 17;
        }
        rows[childIndex].age = newAge;
        if (newAge > 0) {
            $input.val(String(newAge));
        }
        qTourCostChildQtySync = true;
        try {
            writeChildCostRows(rows, { skipChildrenField: true });
        } finally {
            qTourCostChildQtySync = false;
        }
        markTourCostAutoSaved($input.closest('.q-pricing-option-sheet').find('.q-sheet-tour-autosave'));
        saveFormDraftToStorage();
    }

    $(document).on('change input', '.q-sheet-tour-cost-rows .q-tour-qty-input[data-tour-qty="adult"], #qTourCostRows .q-tour-qty-input[data-tour-qty="adult"]', function () {
        var n = parseInt($(this).val(), 10);
        if (isNaN(n) || n < 0) n = 0;
        $(this).val(String(n));
        $('#q_adults').val(n).trigger('change');
    });

    // Child qty: allow empty while typing — never delete the row (use × to remove).
    $(document).on('input', '.q-sheet-tour-cost-rows .q-tour-qty-input[data-tour-qty^="child_"], #qTourCostRows .q-tour-qty-input[data-tour-qty^="child_"]', function () {
        var raw = String($(this).val() == null ? '' : $(this).val()).trim();
        if (raw === '') {
            return;
        }
        var newQty = parseInt(raw, 10);
        if (isNaN(newQty) || newQty < 1) {
            return;
        }
        applyTourCostChildQty($(this), newQty);
    });

    $(document).on('blur', '.q-sheet-tour-cost-rows .q-tour-qty-input[data-tour-qty^="child_"], #qTourCostRows .q-tour-qty-input[data-tour-qty^="child_"]', function () {
        var $input = $(this);
        var key = String($input.attr('data-tour-qty') || '');
        var m = key.match(/^child_(\d+)$/);
        if (!m) {
            return;
        }
        var childIndex = parseInt(m[1], 10);
        var raw = String($input.val() == null ? '' : $input.val()).trim();
        var newQty = parseInt(raw, 10);
        if (raw === '' || isNaN(newQty) || newQty < 1) {
            var rows = readChildCostRows();
            newQty = (rows[childIndex] && rows[childIndex].qty) ? rows[childIndex].qty : 1;
            if (isNaN(newQty) || newQty < 1) {
                newQty = 1;
            }
            $input.val(String(newQty));
        }
        applyTourCostChildQty($input, newQty);
    });

    $(document).on('input change', '.q-sheet-tour-cost-rows .q-tour-age-input, #qTourCostRows .q-tour-age-input', function () {
        var raw = String($(this).val() == null ? '' : $(this).val()).trim();
        if (raw === '') {
            return;
        }
        var age = parseInt(raw, 10);
        if (isNaN(age) || age < 0) {
            return;
        }
        applyTourCostChildAge($(this), age);
    });

    $(document).on('blur', '.q-sheet-tour-cost-rows .q-tour-age-input, #qTourCostRows .q-tour-age-input', function () {
        var $input = $(this);
        var key = String($input.attr('data-tour-age') || '');
        var m = key.match(/^child_(\d+)$/);
        if (!m) {
            return;
        }
        var childIndex = parseInt(m[1], 10);
        var raw = String($input.val() == null ? '' : $input.val()).trim();
        var age = parseInt(raw, 10);
        if (raw === '' || isNaN(age) || age < 0) {
            var rows = readChildCostRows();
            age = (rows[childIndex] && rows[childIndex].age != null) ? rows[childIndex].age : 0;
            if (!isNaN(age) && age > 0) {
                $input.val(String(age));
            } else {
                $input.val('');
                age = 0;
            }
        }
        applyTourCostChildAge($input, age);
    });

    $(document).on('click', '.q-tour-child-remove', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var idx = $(this).attr('data-child-index');
        if (idx == null || idx === '') {
            idx = $(this).closest('.q-tour-cost-row').attr('data-child-index');
        }
        removeTourCostChildAtIndex(idx);
    });

    $(document).on('click', '.q-tour-row-remove', function (e) {
        var kind = String($(this).attr('data-remove-kind') || '');
        if (kind === 'child' || $(this).hasClass('q-tour-child-remove')) {
            return;
        }
        e.preventDefault();
        e.stopPropagation();
        if (kind === 'adult') {
            qTourCostChildQtySync = true;
            try {
                $('#q_adults').val(0);
                $('.q-tour-qty-input[data-tour-qty="adult"]').val(0);
            } finally {
                qTourCostChildQtySync = false;
            }
            snapshotTourCostFromDom();
            renderTourCostRows();
            recalcCosts();
            saveFormDraftToStorage();
            return;
        }
        if (kind === 'gst') {
            var $gstSheet = $(this).closest('.q-pricing-option-sheet');
            if ($gstSheet.length) {
                $gstSheet.find('.q-tour-gst-rate-switch').prop('checked', false);
                $gstSheet.find('.q-tour-gst-input').val(0);
                writeSheetTourTaxState($gstSheet, {
                    hide_gst: 1,
                    hide_tcs: readSheetTourTaxState($gstSheet).hide_tcs,
                    gst_percent: 0,
                    tcs_percent: readSheetTourTaxState($gstSheet).tcs_percent
                });
                snapshotTourCostFromDom($(this));
                var gstPayload = recalcTourCostForSheet($gstSheet);
                syncActiveTourTaxMastersFromSheet($gstSheet);
                if (gstPayload && $gstSheet.hasClass('is-active')) {
                    $('#q_quotation_total').val(money(gstPayload.grand_total));
                    $('#q_package_total').val(money(gstPayload.package_total != null ? gstPayload.package_total : gstPayload.subtotal));
                    $('#q_tour_cost_json').val(JSON.stringify(gstPayload));
                }
            } else {
                $('#q_hide_gst_note').prop('checked', true);
                $('.q-tour-gst-rate-switch').prop('checked', false);
                $('.q-tour-gst-input').val(0);
                qTourCostState.gst_percent = 0;
                snapshotTourCostFromDom();
                recalcAllTourCostCards();
            }
            refreshOpenQuotationPreview();
            saveFormDraftToStorage();
        }
    });

    $(document).on('change input', '#q_adults', function () {
        if (qTourCostChildQtySync) {
            return;
        }
        snapshotTourCostFromDom();
        renderTourCostRows();
        recalcCosts();
    });

    $(document).on('change input', '#q_children', function () {
        if (qTourCostChildQtySync) {
            return;
        }
        snapshotTourCostFromDom();
        syncChildRowsToGuestChildrenCount();
        renderTourCostRows();
        recalcCosts();
    });

    $(document).on('change', '[name=destination]', function () {
        snapshotTourCostFromDom();
        renderTourCostRows();
        recalcAllTourCostCards();
        scheduleSyncReturnAirfareInclusion(true);
    });

    function refreshOpenQuotationPreview() {
        var previewOpen = $('#qPreviewModal').hasClass('show') || $('body').hasClass('q-preview-only');
        if (!previewOpen || !$('#qPreviewPrintArea').length) {
            return;
        }
        refreshQuotationPreviewPreserveFocus();
    }

    $(document).on('change', '.q-tour-gst-rate-switch', function () {
        var showInPreview = $(this).is(':checked');
        var $sheet = $(this).closest('.q-pricing-option-sheet');
        if ($sheet.length) {
            var tax = readSheetTourTaxState($sheet);
            tax.hide_gst = showInPreview ? 0 : 1;
            writeSheetTourTaxState($sheet, tax);
            snapshotTourCostFromDom($(this));
            var payload = recalcTourCostForSheet($sheet);
            syncActiveTourTaxMastersFromSheet($sheet);
            if (payload && $sheet.hasClass('is-active')) {
                $('#q_quotation_total').val(money(payload.grand_total));
                $('#q_package_total').val(money(payload.package_total != null ? payload.package_total : payload.subtotal));
                $('#q_tour_cost_json').val(JSON.stringify(payload));
            }
        } else {
            $('#q_hide_gst_note').prop('checked', !showInPreview);
            $('.q-tour-gst-rate-switch').not(this).prop('checked', showInPreview);
            snapshotTourCostFromDom();
            recalcAllTourCostCards();
        }
        refreshOpenQuotationPreview();
        saveFormDraftToStorage();
    });

    $(document).on('change', '.q-tour-tcs-rate-switch', function () {
        var showInPreview = $(this).is(':checked');
        var $sheet = $(this).closest('.q-pricing-option-sheet');
        if ($sheet.length) {
            var tax = readSheetTourTaxState($sheet);
            tax.hide_tcs = showInPreview ? 0 : 1;
            writeSheetTourTaxState($sheet, tax);
            snapshotTourCostFromDom($(this));
            var payload = recalcTourCostForSheet($sheet);
            syncActiveTourTaxMastersFromSheet($sheet);
            if (payload && $sheet.hasClass('is-active')) {
                $('#q_quotation_total').val(money(payload.grand_total));
                $('#q_package_total').val(money(payload.package_total != null ? payload.package_total : payload.subtotal));
                $('#q_tour_cost_json').val(JSON.stringify(payload));
            }
        } else {
            $('#q_hide_tcs').prop('checked', !showInPreview);
            $('.q-tour-tcs-rate-switch').not(this).prop('checked', showInPreview);
            snapshotTourCostFromDom();
            recalcAllTourCostCards();
        }
        refreshOpenQuotationPreview();
        saveFormDraftToStorage();
    });

    /* ------------------------------------------------------------------ */
    /* Pricing calculator                                                  */
    /* ------------------------------------------------------------------ */
    var qCalc = { display: '0', prev: null, op: null, fresh: true, error: false };
    var qCalcFeedbackTimer = null;

    function qCalcOpSymbol(op) {
        if (op === '/') return '÷';
        if (op === '*') return '×';
        if (op === '-') return '−';
        if (op === '+') return '+';
        if (op === '%') return '%';
        return '';
    }

    function qCalcFormat(val) {
        var s = String(val);
        if (s === 'Error' || s === '' || s === 'NaN' || s === 'Infinity' || s === '-Infinity') return s === '' ? '0' : s;
        var neg = s.charAt(0) === '-';
        if (neg) s = s.slice(1);
        var parts = s.split('.');
        parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        return (neg ? '-' : '') + parts.join('.');
    }

    function qCalcUpdateUi() {
        var expr = '';
        if (qCalc.prev != null && qCalc.op) {
            expr = qCalcFormat(qCalc.prev) + ' ' + qCalcOpSymbol(qCalc.op);
        }
        $('#qCalcExpr').text(expr);
        $('#qCalcDisplay').val(qCalcFormat(qCalc.display));
        $('#qCalcKeys .q-calc-op').removeClass('is-active');
        if (qCalc.op && qCalc.fresh) {
            $('#qCalcKeys .q-calc-op[data-calc="' + qCalc.op + '"]').addClass('is-active');
        }
        $('#qCalcScreen').toggleClass('is-error', !!qCalc.error);
    }

    function qCalcSetDisplay(val, isError) {
        var s = String(val);
        if (s === '' || s === 'NaN' || s === 'Infinity' || s === '-Infinity') s = '0';
        qCalc.display = s;
        qCalc.error = !!isError;
        qCalcUpdateUi();
        if (isError) {
            window.setTimeout(function () {
                $('#qCalcScreen').removeClass('is-error');
            }, 320);
        }
    }

    function qCalcNum() {
        var n = parseFloat(String(qCalc.display).replace(/,/g, ''));
        return isNaN(n) ? 0 : n;
    }

    function qCalcCompute() {
        if (qCalc.prev == null || !qCalc.op) return qCalcNum();
        var a = qCalc.prev;
        var b = qCalcNum();
        var r = b;
        if (qCalc.op === '+') r = a + b;
        else if (qCalc.op === '-') r = a - b;
        else if (qCalc.op === '*') r = a * b;
        else if (qCalc.op === '/') r = b === 0 ? NaN : a / b;
        else if (qCalc.op === '%') r = a * (b / 100);
        if (isFinite(r)) {
            r = Math.round(r * 1e8) / 1e8;
            var out = String(r);
            if (out.indexOf('e') >= 0) out = r.toFixed(6).replace(/\.?0+$/, '');
            return parseFloat(out);
        }
        return r;
    }

    function qCalcFlash(msg) {
        var $fb = $('#qCalcFeedback');
        if (!$fb.length) return;
        $fb.text(msg || '').addClass('is-on');
        if (qCalcFeedbackTimer) window.clearTimeout(qCalcFeedbackTimer);
        qCalcFeedbackTimer = window.setTimeout(function () {
            $fb.removeClass('is-on').text('');
        }, 1400);
    }

    function qCalcCostLabel($el) {
        if (!$el || !$el.length) return 'Land';
        var key = String($el.attr('data-key') || '');
        var map = {
            flight_train: 'Flight/Train',
            land: 'Land',
            hotel: 'Hotel',
            transport: 'Transport',
            visa: 'Visa',
            travel_insurance: 'Insurance'
        };
        if (map[key]) return map[key];
        if ($el.hasClass('cc-amount') || $el.closest('.q-custom-cost').length) {
            var lbl = $.trim($el.closest('.q-custom-cost').find('.cc-label').val() || '');
            return lbl || 'Extra cost';
        }
        if ($el.hasClass('q-sheet-profit-percent')) return 'Profit %';
        if ($el.hasClass('q-sheet-profit-amount')) return 'Profit amt';
        if ($el.hasClass('q-sheet-price-per-adult')) return 'Price/Adult';
        if ($el.hasClass('q-tour-rate-input')) {
            var tk = String($el.attr('data-tour-key') || '');
            if (tk === 'adult') return 'Adult rate';
            if (tk.indexOf('child_') === 0) return 'Child rate';
            if (tk === 'infant') return 'Infant rate';
            return 'Tour rate';
        }
        return key ? key.replace(/_/g, ' ') : 'Cost field';
    }

    function qCalcResolveTarget() {
        var $target = $lastFocusedCost && $lastFocusedCost.length && $lastFocusedCost.closest('body').length
            ? $lastFocusedCost
            : $();
        if ($target.length && !$target.closest('#qPricingSheetsHost, .q-sheet-tour-cost-rows, #qTourCostRows').length) {
            $target = $();
        }
        if (!$target.length) {
            $target = $('#qPricingSheetsHost .q-pricing-option-sheet.is-active .q-cost[data-key="land"]').first();
        }
        if (!$target.length) {
            $target = $('#qPricingSheetsHost .q-cost[data-key="land"]').first();
        }
        return $target;
    }

    function qCalcUpdateTargetLabel() {
        var $t = qCalcResolveTarget();
        $('#qCalcTargetLabel').text(qCalcCostLabel($t));
    }

    function qCalcPress(key) {
        qCalc.error = false;
        if (key === 'C') {
            qCalc = { display: '0', prev: null, op: null, fresh: true, error: false };
            qCalcUpdateUi();
            return;
        }
        if (key === 'CE') {
            qCalcSetDisplay('0');
            qCalc.fresh = true;
            return;
        }
        if (key === 'BS') {
            if (qCalc.fresh || qCalc.display === 'Error') {
                qCalcSetDisplay('0');
                qCalc.fresh = true;
                return;
            }
            var next = String(qCalc.display);
            if (next.length <= 1 || (next.length === 2 && next.charAt(0) === '-')) {
                qCalcSetDisplay('0');
                qCalc.fresh = true;
            } else {
                qCalcSetDisplay(next.slice(0, -1));
            }
            return;
        }
        if (key === '±') {
            if (qCalc.display === '0' || qCalc.display === 'Error') return;
            qCalcSetDisplay(qCalc.display.charAt(0) === '-' ? qCalc.display.slice(1) : '-' + qCalc.display);
            qCalc.fresh = false;
            return;
        }
        if (key === '=') {
            var result = qCalcCompute();
            if (!isFinite(result)) {
                qCalcSetDisplay('Error', true);
                qCalc.prev = null;
                qCalc.op = null;
                qCalc.fresh = true;
                return;
            }
            qCalcSetDisplay(String(result));
            qCalc.prev = null;
            qCalc.op = null;
            qCalc.fresh = true;
            qCalcUpdateUi();
            return;
        }
        if (key === '+' || key === '-' || key === '*' || key === '/' || key === '%') {
            if (qCalc.display === 'Error') {
                qCalcSetDisplay('0');
            }
            if (qCalc.op && !qCalc.fresh) {
                var mid = qCalcCompute();
                if (!isFinite(mid)) {
                    qCalcSetDisplay('Error', true);
                    qCalc.prev = null;
                    qCalc.op = null;
                    qCalc.fresh = true;
                    return;
                }
                qCalcSetDisplay(String(mid));
            }
            qCalc.prev = qCalcNum();
            qCalc.op = key;
            qCalc.fresh = true;
            qCalcUpdateUi();
            return;
        }
        if (key === '.') {
            if (qCalc.display === 'Error') {
                qCalcSetDisplay('0.');
                qCalc.fresh = false;
                return;
            }
            if (qCalc.fresh) {
                qCalcSetDisplay('0.');
                qCalc.fresh = false;
                return;
            }
            if (qCalc.display.indexOf('.') >= 0) return;
            qCalcSetDisplay(qCalc.display + '.');
            return;
        }
        if (/^\d$/.test(key)) {
            if (qCalc.display === 'Error') {
                qCalcSetDisplay(key);
                qCalc.fresh = false;
                return;
            }
            if (qCalc.fresh || qCalc.display === '0') {
                qCalcSetDisplay(key);
                qCalc.fresh = false;
            } else if (String(qCalc.display).replace('-', '').replace('.', '').length >= 14) {
                return;
            } else {
                qCalcSetDisplay(qCalc.display + key);
            }
        }
    }

    function qCalcFillTarget() {
        var n = qCalcNum();
        if (!isFinite(n) || qCalc.display === 'Error') {
            qCalcSetDisplay('Error', true);
            qCalcFlash('Invalid');
            return;
        }
        var $target = qCalcResolveTarget();
        if (!$target.length) {
            qCalcFlash('No field');
            return;
        }
        $target.val(String(Math.round(n))).trigger('input');
        if ($target.hasClass('q-cost-synced')) {
            $target.attr('data-user-edited', '1');
        }
        $lastFocusedCost = $target;
        qCalcUpdateTargetLabel();
        recalcCosts();
        qCalcFlash('Filled');
        $target.addClass('q-calc-just-filled');
        window.setTimeout(function () { $target.removeClass('q-calc-just-filled'); }, 700);
    }

    function qCalcLoadFromTarget() {
        var $target = qCalcResolveTarget();
        if (!$target.length) {
            qCalcFlash('No field');
            return;
        }
        var raw = String($target.val() || '').replace(/,/g, '');
        var n = parseFloat(raw);
        if (isNaN(n)) {
            qCalcFlash('Empty');
            return;
        }
        qCalc = { display: String(n), prev: null, op: null, fresh: true, error: false };
        qCalcUpdateUi();
        qCalcUpdateTargetLabel();
        qCalcFlash('Loaded');
    }

    function qCalcCopyResult() {
        var text = String(qCalc.display || '0');
        if (text === 'Error') {
            qCalcFlash('Invalid');
            return;
        }
        var done = function () { qCalcFlash('Copied'); };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done).catch(function () {
                var $tmp = $('<input>').val(text).appendTo('body').select();
                try { document.execCommand('copy'); } catch (e) {}
                $tmp.remove();
                done();
            });
        } else {
            var $tmp = $('<input>').val(text).appendTo('body').select();
            try { document.execCommand('copy'); } catch (e2) {}
            $tmp.remove();
            done();
        }
    }

    // Keep legacy name used nowhere critical
    function qCalcFillLand() { qCalcFillTarget(); }

    /* ------------------------------------------------------------------ */
    /* Rich editors                                                        */
    /* ------------------------------------------------------------------ */
    function initRichEditors() {
        richEditors.forEach(function (field) {
            var $ta = $('#qed_' + field);
            var $section = $('#qbody_' + field);
            if ($section.is(':visible')) {
                initQuotationSummernote($ta, quotationEditorHeight($ta));
            }
        });
    }

    function syncAllEditors() {
        $('textarea.q-editor, #qItineraryDays .q-day-textarea').each(function () {
            var $ta = $(this);
            if ($.fn.summernote && $ta.data('summernote')) {
                $ta.val($ta.summernote('code'));
            }
        });
    }

    /* ------------------------------------------------------------------ */
    /* Collect full payload                                                */
    /* ------------------------------------------------------------------ */
    function collectPayload() {
        syncAllEditors();
        syncLegacyPricingFieldsFromActiveSheet();
        var costSheetObj = collectPricingOptionsPayload();
        var headerText = String($('#q_header_text').val() || '').trim();
        if (costSheetObj && typeof costSheetObj === 'object') {
            costSheetObj.header_text = headerText;
        }

        return {
            id: $('#q_id').val() || '',
            lead_id: $('#q_lead_id').val() || '',
            edit_from_version: $('#q_edit_from_version').val() || '',
            guest_name: $('[name=guest_name]').val(),
            reference_name: $('[name=reference_name]').val(),
            mobile_no: $('[name=mobile_no]').val(),
            email: $('[name=email]').val(),
            destination: $('[name=destination]').val(),
            header_text: headerText,
            tentative_date: normalizeLegacyDateInput($('#q_tentative_date').val()),
            no_of_nights: $('#q_nights').val(),
            no_of_adults: $('#q_adults').val(),
            no_of_children: $('#q_children').val(),
            no_of_infants: $('#q_infants').val(),
            flights_json: JSON.stringify(collectFlights()),
            hotels_json: JSON.stringify(collectHotelCategories()),
            itinerary_json: JSON.stringify(snapshotItinerary()),
            inclusion: readSummernoteHtml($('#qed_inclusion')),
            exclusion: readSummernoteHtml($('#qed_exclusion')),
            payment_policy: readSummernoteHtml($('#qed_payment_policy')),
            cancellation_policy: readSummernoteHtml($('#qed_cancellation_policy')),
            terms_conditions: readSummernoteHtml($('#qed_terms_conditions')),
            other_details: readSummernoteHtml($('#qed_other_details')),
            cost_sheet_json: JSON.stringify(costSheetObj),
            pricing_options: costSheetObj.options || [],
            active_option_id: costSheetObj.active_option_id || '',
            pricing_notes: costSheetObj.pricing_notes || '',
            total_cost: rawNumber('#q_total_cost'),
            profit_type: (parseFloat($('#q_profit_amount').val()) > 0) ? 'amount' : 'percent',
            profit_value: (parseFloat($('#q_profit_amount').val()) > 0) ? $('#q_profit_amount').val() : ($('#q_profit_percent').val() || 0),
            package_total: rawNumber('#q_package_total'),
            price_per_adult: $('#q_price_per_adult').val() || 0,
            quotation_total: rawNumber('#q_quotation_total'),
            without_itinerary: $('#q_without_itinerary').is(':checked') ? 1 : 0,
            hide_gst_note: $('#q_hide_gst_note').is(':checked') ? 1 : 0,
            wizard_step: qWizardCurrent
        };
    }

    /* ------------------------------------------------------------------ */
    /* Preview                                                             */
    /* ------------------------------------------------------------------ */
    var Q_PREVIEW_META = (typeof QUOTATION_PREVIEW_META === 'object' && QUOTATION_PREVIEW_META) ? QUOTATION_PREVIEW_META : {};
    var previewEditOrig = '';
    var previewHotelPillTimer = null;
    var previewDirty = false;

    function isPreviewOnlyMode() {
        return !!(document.body && document.body.classList.contains('q-preview-only'))
            || /[?&]preview_only=1(?:&|$)/.test(window.location.search || '');
    }

    function notifyParentPreviewState(extra) {
        try {
            if (!window.parent || window.parent === window) {
                return;
            }
            var payload = $.extend({
                type: 'mz-quotation-preview-state',
                dirty: previewDirty
            }, extra || {});
            window.parent.postMessage(payload, '*');
        } catch (e) { /* ignore */ }
    }

    function setPreviewDirty(isDirty) {
        previewDirty = !!isDirty;
        var $btn = $('#qPreviewSaveBtn');
        var $hint = $('#qPreviewUnsavedHint');
        if ($btn.length) {
            if (previewDirty) {
                $btn.removeClass('d-none').prop('disabled', false);
                $hint.removeClass('d-none');
            } else {
                $btn.addClass('d-none').prop('disabled', true);
                $hint.addClass('d-none');
            }
        }
        notifyParentPreviewState();
    }

    function previewVal(v, fallback) {
        var s = v == null ? '' : String(v).trim();
        return s !== '' ? s : (fallback || '—');
    }

    function previewHasHtmlContent(html) {
        if (!html) return false;
        return String(html).replace(/<[^>]*>/g, '').replace(/&nbsp;/gi, ' ').trim() !== '';
    }

    function qpTermsItemHtml(innerHtml) {
        return '<li class="qp-terms-item">' +
            '<span class="qp-terms-check" contenteditable="false" aria-hidden="true"><i class="fas fa-check"></i></span>' +
            '<div class="qp-terms-item-body">' + innerHtml + '</div>' +
            '</li>';
    }

    function qpPushChecklistLines(items, inner) {
        String(inner || '').split(/<br\b[^>]*>/i).forEach(function (chunk) {
            var $chunk = $('<div>').html(chunk);
            var text = String($chunk.text() || '').replace(/\u00a0/g, ' ').trim();
            if (text === '' && !$chunk.find('img').length) {
                return;
            }
            items.push(chunk);
        });
    }

    function qpFormatTermsChecklistHtml(html) {
        var raw = String(html || '').trim();
        if (!raw) {
            return '<ul class="qp-terms-check-list">' + qpTermsItemHtml('<br>') + '</ul>';
        }
        var $wrap = $('<div>').html(raw);
        var items = [];

        $wrap.find('li').each(function () {
            var $li = $(this);
            if ($li.parents('li').length) {
                return;
            }
            var $clone = $li.clone();
            $clone.find('.qp-terms-check').remove();
            var $body = $clone.children('.qp-terms-item-body').first();
            var inner = $body.length ? $body.html() : $clone.html();
            if (String($clone.text() || '').replace(/\u00a0/g, ' ').trim() === '' && !$clone.find('img').length) {
                return;
            }
            qpPushChecklistLines(items, inner);
        });

        if (!items.length) {
            $wrap.children('p, div').each(function () {
                var $el = $(this);
                if ($el.is('ul, ol, .qp-terms-check-list')) {
                    return;
                }
                var inner = $el.html();
                if (String($el.text() || '').replace(/\u00a0/g, ' ').trim() === '' && !$el.find('img').length) {
                    return;
                }
                qpPushChecklistLines(items, inner);
            });
        }

        if (!items.length) {
            var chunks = String($wrap.html() || '').split(/<br\b[^>]*>/i);
            chunks.forEach(function (chunk) {
                var text = $('<div>').html(chunk).text().replace(/\u00a0/g, ' ').trim();
                if (text) {
                    items.push($('<div>').text(text).html());
                }
            });
        }

        if (!items.length) {
            items.push(raw);
        }

        var out = '<ul class="qp-terms-check-list">';
        items.forEach(function (item) {
            out += qpTermsItemHtml(item);
        });
        out += '</ul>';
        return out;
    }

    function qpCleanTermsChecklistHtml(html) {
        var $wrap = $('<div>').html(String(html || ''));
        $wrap.find('.qp-terms-check').remove();
        if ($wrap.find('.qp-terms-check-list, .qp-terms-item').length) {
            var items = [];
            $wrap.find('.qp-terms-item').each(function () {
                var $li = $(this);
                var $body = $li.children('.qp-terms-item-body').first();
                var inner = $body.length ? $body.html() : $li.html();
                if (String($('<div>').html(inner).text() || '').replace(/\u00a0/g, ' ').trim() === '' &&
                    !$('<div>').html(inner).find('img').length) {
                    return;
                }
                items.push('<li>' + inner + '</li>');
            });
            if (items.length) {
                return '<ul>' + items.join('') + '</ul>';
            }
        }
        return $wrap.html();
    }

    function previewEditable(text, path, opts) {
        opts = opts || {};
        var type = opts.type || 'text';
        var tag = opts.tag || (type === 'html' ? 'div' : 'span');
        var cls = 'q-preview-editable' + (opts.cls ? (' ' + opts.cls) : '');
        var display = text == null ? '' : String(text);
        if (type !== 'html' && $.trim(display) === '') {
            display = opts.placeholder != null ? opts.placeholder : '—';
        }
        var html = '<' + tag + ' class="' + cls + '" contenteditable="true"'
            + ' data-q-edit="' + esc(path) + '"'
            + ' data-q-type="' + esc(type) + '"'
            + ' spellcheck="false"';
        if (opts.multiline || type === 'html') {
            html += ' data-q-multiline="1"';
        }
        html += '>';
        if (type === 'html') {
            html += display || '<p><br></p>';
        } else {
            html += esc(display);
        }
        html += '</' + tag + '>';
        return html;
    }

    function previewTd(text, path, opts) {
        opts = opts || {};
        var type = opts.type || 'text';
        var tdCls = opts.tdCls ? (' class="' + opts.tdCls + '"') : '';
        var display = text == null ? '' : String(text);
        if ($.trim(display) === '') {
            display = opts.placeholder != null ? opts.placeholder : '—';
        }
        return '<td' + tdCls + '>' +
            previewEditable(display, path, {
                type: type,
                multiline: opts.multiline,
                placeholder: opts.placeholder,
                cls: 'q-preview-cell-edit'
            }) +
            '</td>';
    }

    function parsePreviewDate(str) {
        if (!str) return null;
        var s = String(str).trim();
        var m = s.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})$/);
        if (m) {
            var dd = parseInt(m[1], 10);
            var mm = parseInt(m[2], 10);
            var yy = parseInt(m[3], 10);
            if (m[3].length === 2) {
                yy += yy >= 70 ? 1900 : 2000;
            }
            var dSlash = new Date(yy, mm - 1, dd);
            if (!isNaN(dSlash.getTime()) && dSlash.getDate() === dd && dSlash.getMonth() === mm - 1) {
                return dSlash;
            }
        }
        var months = {
            jan: 0, feb: 1, mar: 2, apr: 3, may: 4, jun: 5,
            jul: 6, aug: 7, sep: 8, oct: 9, nov: 10, dec: 11
        };
        var m2 = s.match(/^(\d{1,2})\s+([A-Za-z]{3,9})\s+(\d{4})$/);
        if (m2) {
            var monKey = m2[2].slice(0, 3).toLowerCase();
            if (months[monKey] !== undefined) {
                var dFlight = new Date(parseInt(m2[3], 10), months[monKey], parseInt(m2[1], 10));
                if (!isNaN(dFlight.getTime())) return dFlight;
            }
        }
        var d = new Date(s + (s.indexOf('T') >= 0 ? '' : 'T00:00:00'));
        return isNaN(d.getTime()) ? null : d;
    }

    function toIsoDateFromPreview(str) {
        var d = parsePreviewDate(str);
        if (!d) return '';
        return d.getFullYear() + '-' +
            String(d.getMonth() + 1).padStart(2, '0') + '-' +
            String(d.getDate()).padStart(2, '0');
    }

    function formatPreviewSlashDate(str) {
        var d = parsePreviewDate(str);
        if (!d) return previewVal(str, '—');
        return String(d.getDate()).padStart(2, '0') + '/' +
            String(d.getMonth() + 1).padStart(2, '0') + '/' +
            d.getFullYear();
    }

    function formatPreviewDashDate(str) {
        var d = parsePreviewDate(str);
        if (!d) return previewVal(str, '—');
        return String(d.getDate()).padStart(2, '0') + '-' +
            String(d.getMonth() + 1).padStart(2, '0') + '-' +
            d.getFullYear();
    }

    function formatPreviewLongDate(str) {
        var d = parsePreviewDate(str);
        if (!d) return previewVal(str, '—');
        var months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        return d.getDate() + ' ' + months[d.getMonth()] + ' ' + d.getFullYear();
    }

    function formatPreviewFlightDate(str) {
        var d = parsePreviewDate(str);
        if (!d) return previewVal(str, '—');
        var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        return d.getDate() + ' ' + months[d.getMonth()] + ' ' + d.getFullYear();
    }

    function qpHotelSectionHead(title) {
        title = title || 'Hotel Details';
        return qpSectionHead('fas fa-bed', title, 'YOUR JOURNEY • OUR CARE • MEMORABLE STAYS');
    }

    function qpParseHotelStarCount(starCategory) {
        var raw = String(starCategory || '').trim();
        if (!raw) {
            return 0;
        }
        var m = raw.match(/(\d+(?:\.\d+)?)/);
        if (!m) {
            return 0;
        }
        var n = Math.round(parseFloat(m[1]));
        if (isNaN(n) || n <= 0) {
            return 0;
        }
        return Math.min(5, n);
    }

    function qpHotelStarsHtml(starCategory) {
        var count = qpParseHotelStarCount(starCategory);
        if (count <= 0) {
            return '';
        }
        var html = '<div class="qp-hotel-stars" aria-label="' + count + ' star">';
        for (var i = 0; i < count; i++) {
            html += '<i class="fas fa-star" aria-hidden="true"></i>';
        }
        html += '</div>';
        return html;
    }

    function qpHotelMealCode(mealPlan) {
        var meal = String(mealPlan || '').trim();
        if (!meal) {
            return '';
        }
        var codeMatch = meal.match(/^\s*(EP|CP|MAP|AP|AI)\b/i);
        if (codeMatch) {
            return codeMatch[1].toUpperCase();
        }
        var key = meal.toLowerCase().replace(/\./g, '').replace(/\s+/g, ' ');
        if (/^(ep|european|ro|room only|none|-|nil|n\/a)(\b|$)/i.test(key)) {
            return 'EP';
        }
        if (/^(cp|continental)(\b|$)/i.test(key) || /^breakfast$/i.test(key)) {
            return 'CP';
        }
        if (/^(map|modified american|half board)(\b|$)/i.test(key) || /breakfast\s*&\s*dinner|bf\s*\+\s*d/i.test(key)) {
            return 'MAP';
        }
        if (/^(ap|american plan|full board)(\b|$)/i.test(key) || /all meals|bf\s*\+\s*l\s*\+\s*d/i.test(key)) {
            return 'AP';
        }
        if (/^(ai|all inclusive)(\b|$)/i.test(key)) {
            return 'AI';
        }
        if (/^(breakfast\s*&\s*dinner)$/i.test(key)) {
            return 'MAP';
        }
        if (/^(all meals)$/i.test(key)) {
            return 'AP';
        }
        if (/^[a-z]{1,4}$/i.test(meal)) {
            return meal.toUpperCase();
        }
        return meal;
    }

    function qpHotelMealLabels(mealPlan, roomType) {
        var meal = String(mealPlan || '').trim();
        var room = String(roomType || '').trim();
        var code = qpHotelMealCode(meal);
        var key = code.toLowerCase();
        var roomOnly = !meal || key === 'ep';
        if (roomOnly) {
            return {
                roomPrimary: 'Room Only',
                roomSecondary: room,
                meals: 'None',
                code: code || 'EP'
            };
        }
        var mealMap = {
            cp: 'Breakfast',
            map: 'Breakfast & Dinner',
            ap: 'All Meals',
            ai: 'All Inclusive'
        };
        return {
            roomPrimary: room || '—',
            roomSecondary: '',
            meals: mealMap[key] || meal,
            code: code || meal
        };
    }

    function qpHotelMealLegendForm(mealPlan) {
        var code = qpHotelMealCode(mealPlan);
        if (!code) {
            return '';
        }
        var legendMap = {
            EP: 'No Meals',
            CP: 'Breakfast',
            MAP: 'Breakfast & Dinner',
            AP: 'Breakfast, Lunch & Dinner',
            AI: 'All Inclusive'
        };
        var upper = String(code).toUpperCase();
        return legendMap[upper] || '';
    }

    /**
     * Preview meal text as included meals (Breakfast / Lunch / Dinner),
     * not plan codes or full plan names.
     * EP → (none), CP → Breakfast, MAP → Breakfast + Dinner,
     * AP/AI → Breakfast + Lunch + Dinner
     */
    function qpHotelMealFullName(mealPlan) {
        var raw = String(mealPlan || '').trim();
        if (!raw) {
            return '';
        }
        // Single meal labels (e.g. checkout breakfast) — keep as-is.
        if (/^(breakfast|lunch|dinner)$/i.test(raw)) {
            return raw.replace(/\b\w/g, function (c) { return c.toUpperCase(); });
        }
        if (/^none$/i.test(raw) || /^no meals$/i.test(raw) || /^room only$/i.test(raw)) {
            return '';
        }
        if (/^breakfast\s*([+&,]|and)\s*dinner$/i.test(raw)) {
            return 'Breakfast + Dinner';
        }
        if (/^breakfast\s*([+&,]|and)\s*lunch\s*([+&,]|and)\s*dinner$/i.test(raw) || /^all meals$/i.test(raw)) {
            return 'Breakfast + Lunch + Dinner';
        }
        if (/^all inclusive$/i.test(raw)) {
            return 'Breakfast + Lunch + Dinner';
        }
        // Strip accidental full plan names back to meal list.
        if (/european\s*plan/i.test(raw)) {
            return '';
        }
        if (/continental\s*plan/i.test(raw)) {
            return 'Breakfast';
        }
        if (/modified\s*american\s*plan/i.test(raw)) {
            return 'Breakfast + Dinner';
        }
        if (/american\s*plan/i.test(raw) || /all\s*inclusive/i.test(raw)) {
            return 'Breakfast + Lunch + Dinner';
        }

        var code = String(qpHotelMealCode(raw) || '').toUpperCase();
        var mealsMap = {
            EP: '',
            CP: 'Breakfast',
            MAP: 'Breakfast + Dinner',
            AP: 'Breakfast + Lunch + Dinner',
            AI: 'Breakfast + Lunch + Dinner'
        };
        if (Object.prototype.hasOwnProperty.call(mealsMap, code)) {
            return mealsMap[code];
        }
        // Already a descriptive meal list.
        if (raw.length > 4 && !/^(EP|CP|MAP|AP|AI)$/i.test(raw)) {
            return raw.replace(/\s*&\s*/g, ' + ');
        }
        return raw;
    }

    /**
     * Meal Plan legend for one hotel option (or a hotels list).
     * Accepts: hotels array, a category object, or hotelsData with categories.
     */
    function buildPreviewMealPlanLegendHtml(source) {
        var hotels = [];
        if (Array.isArray(source)) {
            hotels = source;
        } else if (source && Array.isArray(source.hotels)) {
            hotels = source.hotels;
        } else if (source && Array.isArray(source.categories)) {
            source.categories.forEach(function (cat) {
                hotels = hotels.concat(cat.hotels || []);
            });
        }

        var seen = {};
        var items = [];
        hotels.forEach(function (h) {
            var d = normalizeHotelData(h);
            var code = qpHotelMealCode(d.meal_plan);
            if (!code) {
                return;
            }
            var key = String(code).toUpperCase();
            if (seen[key]) {
                return;
            }
            seen[key] = true;
            var mealName = qpHotelMealLegendForm(code);
            items.push({
                code: key,
                name: mealName || key
            });
        });
        if (!items.length) {
            return '';
        }
        var parts = items.map(function (it) {
            return '<span class="qp-meal-legend-item"><strong>' + esc(it.name) + '</strong></span>';
        });
        return '<div class="qp-meal-legend">' +
            '<span class="qp-meal-legend-label">Meal Plan:</span> ' +
            parts.join('<span class="qp-meal-legend-dot"> • </span>') +
            '</div>';
    }

    function qpOptionStarSvgIcon(filled) {
        var fill = filled ? '#f5b301' : '#d1d5db';
        return '<svg class="qp-opt-star ' + (filled ? 'is-on' : 'is-off') + '" width="11" height="11" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' +
            '<path fill="' + fill + '" d="M12 2.5l2.89 6.17 6.76.74-5.05 4.58 1.42 6.61L12 17.77 6.98 20.6l1.42-6.61L3.35 9.41l6.76-.74L12 2.5z"/>' +
            '</svg>';
    }

    function qpOptionStarsHtml(stars, maxStars) {
        var n = normalizeOptionStar(stars);
        if (!n) {
            return '';
        }
        maxStars = maxStars == null ? 5 : Math.max(1, Math.min(5, parseInt(maxStars, 10) || 5));
        var html = '<span class="qp-opt-stars" aria-hidden="true">';
        for (var i = 1; i <= maxStars; i++) {
            html += qpOptionStarSvgIcon(i <= n);
        }
        html += '</span>';
        return html;
    }

    function qpHotelOptionStarBadgeHtml(cat, withEmDash) {
        var stars = normalizeOptionStar(cat && cat.option_star);
        if (!stars) {
            return '';
        }
        return '<span class="qp-hotel-option-star-label">' +
            (withEmDash ? '<span class="qp-hotel-option-star-sep" aria-hidden="true">—</span> ' : '') +
            esc(optionStarCategoryLabel(stars)) + ' ' + qpOptionStarsHtml(stars, 5) +
            '</span>';
    }

    function qpHotelOptionHeadingHtml(cat, idx, forceShowTab) {
        var label = (cat && cat.label) || defaultHotelCategoryLabel(idx || 0);
        var stars = normalizeOptionStar(cat && cat.option_star);
        var showTab = !!forceShowTab;
        if (!showTab && !stars) {
            return '';
        }
        var html = '<div class="qp-hotel-option-heading">';
        if (showTab) {
            html += '<div class="qp-hotel-option-tabs">' +
                '<span class="qp-hotel-option-tab is-active">' + esc(label) + '</span>' +
                '</div>';
            html += qpHotelOptionStarBadgeHtml(cat, true);
        } else {
            html += qpHotelOptionStarBadgeHtml(cat, false);
        }
        html += '</div>';
        return html;
    }

    function qpHotelOptionsTabsHtml(categories, activeIdx) {
        categories = categories || [];
        if (categories.length <= 1) {
            return '';
        }
        var html = '<div class="qp-hotel-option-tabs">';
        categories.forEach(function (cat, i) {
            var label = cat.label || defaultHotelCategoryLabel(i);
            html += '<span class="qp-hotel-option-tab' + (i === activeIdx ? ' is-active' : '') + '">' +
                esc(label) + '</span>';
        });
        html += '</div>';
        return html;
    }

    function buildPreviewHotelCardsHtml(hotels, catIdx) {
        hotels = hotels || [];
        if (!hotels.length) {
            return '';
        }

        function qpHotelValueCell(valueHtml, extraClass) {
            return '<div class="qp-hotel-field' + (extraClass ? ' ' + extraClass : '') + '">' +
                '<div class="qp-hotel-field-value">' + valueHtml + '</div>' +
                '</div>';
        }

        function qpHotelHeadCell(label, extraClass, iconFa) {
            var iconHtml = iconFa
                ? ('<i class="' + esc(iconFa) + ' qp-hotel-ico" aria-hidden="true"></i>')
                : '';
            return '<div class="qp-hotel-field' + (extraClass ? ' ' + extraClass : '') + '">' +
                iconHtml + '<span>' + esc(label) + '</span>' +
                '</div>';
        }

        var html = '<div class="qp-hotel-panel">';
        html += '<div class="qp-hotel-col-head" aria-hidden="true">' +
            qpHotelHeadCell('City', 'qp-hotel-field-city', 'fas fa-map-marker-alt') +
            qpHotelHeadCell('Hotel', 'qp-hotel-field-hotel') +
            qpHotelHeadCell('Nts', 'qp-hotel-field-nights', 'fas fa-moon') +
            qpHotelHeadCell('Room Type', 'qp-hotel-field-room', 'fas fa-bed') +
            qpHotelHeadCell('Check-In', 'qp-hotel-field-date', 'far fa-calendar-alt') +
            qpHotelHeadCell('Check-Out', 'qp-hotel-field-date', 'far fa-calendar-alt') +
            qpHotelHeadCell('Meals', 'qp-hotel-field-meals', 'fas fa-utensils') +
            '</div>';
        html += '<div class="qp-hotel-body">';

        hotels.forEach(function (h, hi) {
            var d = normalizeHotelData(h);
            var base = 'hotel.' + catIdx + '.' + hi + '.';
            var mealInfo = qpHotelMealLabels(d.meal_plan, d.room_type);
            var mealCode = qpHotelMealCode(d.meal_plan) || mealInfo.code || '';
            var cityText = String(d.city || '').trim();
            var starsHtml = qpHotelStarsHtml(d.star_category);
            var roomsNum = parseInt(d.rooms, 10);
            var roomsPad = (!isNaN(roomsNum) && roomsNum >= 0) ? pad2(roomsNum) : (d.rooms !== '' && d.rooms != null ? String(d.rooms) : '00');
            var roomTypeText = '';
            if (mealInfo.roomPrimary === 'Room Only') {
                roomTypeText = d.room_type ? String(d.room_type) : 'Room Only';
            } else {
                roomTypeText = String(d.room_type || mealInfo.roomPrimary || '—');
            }

            var cityValueHtml = '<div class="qp-hotel-primary qp-hotel-city-name">' +
                previewEditable(previewVal(cityText).toUpperCase(), base + 'city', { cls: 'q-preview-cell-edit' }) +
                '</div>';

            var roomCombinedHtml =
                '<div class="qp-hotel-room-combined">' +
                '<span class="qp-hotel-rooms-count">' +
                previewEditable(roomsPad, base + 'rooms', { type: 'int', cls: 'q-preview-cell-edit' }) +
                '</span>' +
                '<span class="qp-hotel-room-type-text">' +
                previewEditable(previewVal(roomTypeText), base + 'room_type', { cls: 'q-preview-cell-edit' }) +
                '</span>' +
                '</div>';

            html += '<div class="qp-hotel-row-card">';
            html += '<div class="qp-hotel-row-fields">';
            html += qpHotelValueCell(cityValueHtml, 'qp-hotel-field-city');
            html += qpHotelValueCell(
                '<div class="qp-hotel-primary">' +
                previewEditable(previewVal(d.name), base + 'name', { cls: 'q-preview-cell-edit' }) +
                '</div>' + starsHtml,
                'qp-hotel-field-hotel'
            );
            html += qpHotelValueCell(
                '<div class="qp-hotel-primary">' +
                previewEditable(previewVal(d.nights, '0'), base + 'nights', { type: 'int', cls: 'q-preview-cell-edit' }) +
                '</div>',
                'qp-hotel-field-nights'
            );
            html += qpHotelValueCell(roomCombinedHtml, 'qp-hotel-field-room');
            html += qpHotelValueCell(
                '<div class="qp-hotel-primary">' +
                previewEditable(formatPreviewFlightDate(d.checkin), base + 'checkin', { type: 'date', cls: 'q-preview-cell-edit' }) +
                '</div>',
                'qp-hotel-field-date'
            );
            html += qpHotelValueCell(
                '<div class="qp-hotel-primary">' +
                previewEditable(formatPreviewFlightDate(d.checkout), base + 'checkout', { type: 'date', cls: 'q-preview-cell-edit' }) +
                '</div>',
                'qp-hotel-field-date'
            );
            html += qpHotelValueCell(
                '<div class="qp-hotel-primary">' +
                previewEditable(previewVal(mealCode, '—'), base + 'meal_plan', { cls: 'q-preview-cell-edit' }) +
                '</div>',
                'qp-hotel-field-meals'
            );
            html += '</div>';
            html += '</div>';
        });

        html += '</div></div>';
        return html;
    }

    function qpFlightPlaneSvg(cls, size, orient) {
        size = size || 14;
        orient = orient || 'right';
        var transform = orient === 'right' ? ' transform="rotate(90 12 12)"' : '';
        return '<svg class="' + (cls || '') + '" viewBox="0 0 24 24" width="' + size + '" height="' + size + '" aria-hidden="true" focusable="false">' +
            '<path fill="currentColor" d="M21 16v-2l-8-5V3.5c0-.83-.67-1.5-1.5-1.5S10 2.67 10 3.5V9l-8 5v2l8-2.5V19l-2 1.5V22l3.5-1 3.5 1v-1.5L13 19v-5.5l8 2.5z"' + transform + '/>' +
            '</svg>';
    }

    function qpFlightSectionHead() {
        return qpSectionHead('fas fa-plane', 'Flight Details', 'TAILORED FOR A HIGHER TOMORROW');
    }

    function qpParseFlightPlace(place) {
        place = String(place || '').trim();
        if (!place) {
            return { city: '—', code: '—' };
        }
        var m = place.match(/^(.+?)\s*\(([A-Za-z]{3})\)\s*$/);
        if (m) {
            return { city: m[1].trim(), code: m[2].toUpperCase() };
        }
        m = place.match(/^([A-Za-z]{3})$/);
        if (m) {
            return { city: m[1].toUpperCase(), code: m[1].toUpperCase() };
        }
        m = place.match(/\(([A-Za-z]{3})\)/);
        if (m) {
            return {
                city: place.replace(/\s*\([A-Za-z]{3}\)\s*$/, '').trim() || m[1].toUpperCase(),
                code: m[1].toUpperCase()
            };
        }
        var codeGuess = place.replace(/[^A-Za-z]/g, '').slice(0, 3).toUpperCase();
        return { city: place, code: codeGuess || place.slice(0, 3).toUpperCase() };
    }

    function qpFormatTime12(timeStr) {
        var raw = String(timeStr || '').trim();
        if (!raw) {
            return '—';
        }
        var m = raw.match(/^(\d{1,2}):(\d{2})(?::\d{2})?\s*(AM|PM)?$/i);
        if (!m) {
            return raw;
        }
        var h = parseInt(m[1], 10);
        var min = m[2];
        var ampm = (m[3] || '').toUpperCase();
        if (!ampm) {
            ampm = h >= 12 ? 'PM' : 'AM';
            h = h % 12;
            if (h === 0) {
                h = 12;
            }
        } else {
            h = h % 12;
            if (h === 0) {
                h = 12;
            }
        }
        return h + ':' + min + ' ' + ampm;
    }

    function qpFormatFlightDayDate(dateStr) {
        var d = parsePreviewDate(dateStr);
        if (!d) {
            return '—';
        }
        var days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
        var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        return days[d.getDay()] + ', ' + d.getDate() + ' ' + months[d.getMonth()] + ' ' + d.getFullYear();
    }

    function qpFlightAirlineName(d) {
        return String((d && d.name) || '').trim();
    }

    function qpFlightNumber(d) {
        return String((d && (d.fl_tr_no || d.pnr || d.fno)) || '').trim();
    }

    function qpFlightOperatedBy(name) {
        name = String(name || '').trim();
        if (!name) {
            return '';
        }
        if (/airline/i.test(name)) {
            return 'Operated by ' + name;
        }
        return 'Operated by ' + name + ' Airlines';
    }

    function qpFormatDurationShort(totalMinutes) {
        var mins = parseInt(totalMinutes, 10);
        if (isNaN(mins) || mins <= 0) {
            return '';
        }
        var h = Math.floor(mins / 60);
        var m = mins % 60;
        if (h > 0 && m > 0) {
            return h + 'h ' + m + 'm';
        }
        if (h > 0) {
            return h + 'h';
        }
        return m + 'm';
    }

    function qpFormatLayoverBadge(totalMinutes, fallback) {
        var mins = parseInt(totalMinutes, 10);
        if (!isNaN(mins) && mins > 0) {
            var h = Math.floor(mins / 60);
            var m = mins % 60;
            var parts = [];
            if (h > 0) {
                parts.push(String(h).padStart(2, '0') + ' Hr');
            }
            if (m > 0 || h === 0) {
                parts.push(String(m).padStart(2, '0') + ' Min');
            }
            return parts.join(' ');
        }
        return String(fallback || '').trim();
    }

    function qpFlightDurationMinutesFromSeg(seg) {
        seg = normalizeFlightData(seg || {});
        var api = window.QAirportTz;
        if (api && typeof api.flightDurationMinutes === 'function') {
            return api.flightDurationMinutes({
                depDate: seg.dep_date,
                depTime: seg.dep_time,
                arrDate: seg.arr_date || seg.dep_date,
                arrTime: seg.arr_time || seg.dep_time,
                depPlace: seg.from,
                arrPlace: seg.to,
                depIata: qpParseFlightPlace(seg.from).code,
                arrIata: qpParseFlightPlace(seg.to).code
            }) || 0;
        }
        // Fallback (same-zone) only if timezone helper failed to load
        var start = parseFlightDateTimeMoment(seg.dep_date, seg.dep_time);
        var end = parseFlightDateTimeMoment(seg.arr_date || seg.dep_date, seg.arr_time || seg.dep_time);
        if (!start || !end) {
            return 0;
        }
        var mins = end.diff(start, 'minutes');
        if (mins < 0) {
            mins += 24 * 60;
        }
        return mins > 0 ? mins : 0;
    }

    function qpCalcSegmentTravelMinutes(seg) {
        return qpFlightDurationMinutesFromSeg(seg);
    }

    function qpCalcJourneyTravelTime(rows) {
        if (!rows || !rows.length) {
            return '';
        }
        var first = normalizeFlightData(rows[0]);
        var last = normalizeFlightData(rows[rows.length - 1]);
        var mins = 0;
        var api = window.QAirportTz;
        if (api && typeof api.flightDurationMinutes === 'function') {
            mins = api.flightDurationMinutes({
                depDate: first.dep_date,
                depTime: first.dep_time,
                arrDate: last.arr_date || last.dep_date,
                arrTime: last.arr_time || last.dep_time,
                depPlace: first.from,
                arrPlace: last.to,
                depIata: qpParseFlightPlace(first.from).code,
                arrIata: qpParseFlightPlace(last.to).code
            }) || 0;
        } else {
            var start = parseFlightDateTimeMoment(first.dep_date, first.dep_time);
            var end = parseFlightDateTimeMoment(last.arr_date || last.dep_date, last.arr_time || last.dep_time);
            if (!start || !end) {
                return '';
            }
            mins = end.diff(start, 'minutes');
            if (mins < 0) {
                mins += 24 * 60;
            }
        }
        return qpFormatDurationShort(mins);
    }

    function qpFlightPlaceLine(place) {
        var p = qpParseFlightPlace(place);
        if (p.city === '—' && p.code === '—') {
            return '—';
        }
        if (p.code && p.code !== '—' && p.city && p.city !== '—') {
            return p.city + ' (' + p.code + ')';
        }
        return p.city || p.code || '—';
    }

    function qpFlightEndpointBlockHtml(label, place, dateStr, timeStr, editPath) {
        return '<div class="qp-flight-endpoint">' +
            '<div class="qp-flight-loc-lbl">' + esc(label) + '</div>' +
            '<div class="qp-flight-endpoint-body">' +
            '<div class="qp-flight-endpoint-meta">' +
            '<div class="qp-flight-loc-city">' + esc(qpFlightPlaceLine(place)) + '</div>' +
            '<div class="qp-flight-sched-date">' + esc(qpFormatFlightDayDate(dateStr)) + '</div>' +
            '</div>' +
            '<div class="qp-flight-sched-time">' +
            previewEditable(qpFormatTime12(timeStr), editPath, {
                type: 'datetime',
                cls: 'q-preview-cell-edit qp-flight-time-edit'
            }) +
            '</div>' +
            '</div>' +
            '</div>';
    }

    function qpFlightLayoverHtml(prev, cur) {
        var mins = calcLayoverMinutesBetweenData(prev, cur);
        // Never show a "layover" between independent journeys (long gap / not connected).
        if (mins < 0 || mins > Q_FLIGHT_MAX_LAYOVER_MINUTES) {
            return '';
        }
        var duration = qpFormatLayoverBadge(mins, cur && cur.layover_time);
        if (!duration) {
            return '';
        }
        return '<div class="qp-flight-layover-wrap">' +
            '<div class="qp-flight-layover-line" aria-hidden="true"></div>' +
            '<div class="qp-flight-layover">' +
            '<i class="far fa-clock" aria-hidden="true"></i>' +
            '<span class="qp-flight-layover-text">Layover <span class="qp-flight-layover-dot">•</span> ' +
            esc(duration) + '</span>' +
            '</div>' +
            '</div>';
    }

    function qpFlightSegmentCardHtml(seg, _segIndex, flatIndex) {
        seg = normalizeFlightData(seg);
        var airline = qpFlightAirlineName(seg);
        var flightNo = qpFlightNumber(seg);
        var operated = qpFlightOperatedBy(airline);
        var durMins = qpCalcSegmentTravelMinutes(seg);
        var duration = qpFormatDurationShort(durMins);
        var labelPath = 'flight.' + flatIndex + '.flight_label';
        var displayAirline = airline || 'Flight';
        var displayNo = flightNo || '—';

        var html = '<div class="qp-flight-seg-card">';
        html += '<div class="qp-flight-seg-accent" aria-hidden="true"></div>';
        html += '<div class="qp-flight-seg-inner">';
        html += '<div class="qp-flight-seg-row">';

        html += '<div class="qp-flight-airline-col">';
        html += '<div class="qp-flight-airline-name">' +
            '<span class="qp-flight-airline-text">' +
            previewEditable(displayAirline, labelPath, {
                type: 'flight_label',
                cls: 'q-preview-cell-edit qp-flight-airline-edit'
            }) +
            '</span>' +
            qpFlightPlaneSvg('qp-flight-airline-plane', 12, 'right') +
            '</div>';
        html += '<div class="qp-flight-no">' +
            previewEditable(displayNo, 'flight.' + flatIndex + '.fl_tr_no', {
                type: 'text',
                cls: 'q-preview-cell-edit qp-flight-no-edit'
            }) +
            '</div>';
        if (operated) {
            html += '<div class="qp-flight-operated">' + esc(operated) + '</div>';
        }
        if (seg.hand_baggage || seg.checkin_baggage) {
            html += '<div class="qp-flight-baggage">';
            if (seg.hand_baggage) {
                html += '<span><i class="fas fa-briefcase" aria-hidden="true"></i> Hand ' +
                    previewEditable(seg.hand_baggage, 'flight.' + flatIndex + '.hand_baggage', {
                        type: 'text',
                        cls: 'q-preview-cell-edit'
                    }) + '</span>';
            }
            if (seg.checkin_baggage) {
                html += '<span><i class="fas fa-suitcase" aria-hidden="true"></i> Check-in ' +
                    previewEditable(seg.checkin_baggage, 'flight.' + flatIndex + '.checkin_baggage', {
                        type: 'text',
                        cls: 'q-preview-cell-edit'
                    }) + '</span>';
            }
            html += '</div>';
        }
        html += '</div>';

        html += qpFlightEndpointBlockHtml(
            'From',
            seg.from,
            seg.dep_date,
            seg.dep_time,
            'flight.' + flatIndex + '.dep_datetime'
        );

        html += '<div class="qp-flight-mid-col" aria-hidden="true">';
        html += '<div class="qp-flight-dur">' +
            '<i class="far fa-clock" aria-hidden="true"></i>' +
            '<span>' + esc(duration || '—') + '</span>' +
            '</div>';
        html += '<div class="qp-flight-path">' +
            '<span class="qp-flight-path-line"></span>' +
            qpFlightPlaneSvg('qp-flight-path-plane', 12, 'right') +
            '<span class="qp-flight-path-line"></span>' +
            '</div>';
        html += '<div class="qp-flight-stop-pill">Non-stop</div>';
        html += '</div>';

        html += qpFlightEndpointBlockHtml(
            'To',
            seg.to,
            seg.arr_date || seg.dep_date,
            seg.arr_time,
            'flight.' + flatIndex + '.arr_datetime'
        );

        html += '</div></div></div>';
        return html;
    }

    function buildPreviewFlightCardsHtml(flights) {
        var groups = groupFlightsForDisplay(flights || []);
        if (!groups.length) {
            return '';
        }
        var flatIndex = 0;
        var html = '<div class="qp-flight-cards">';
        groups.forEach(function (group) {
            var rows = (group.rows || []).map(normalizeFlightData);
            if (!rows.length) {
                return;
            }
            var journeyType = normalizeFlightJourneyType(group.label || (rows[0] && rows[0].journey_label) || '');
            html += '<div class="qp-flight-journey">';
            if (journeyType) {
                html += '<div class="qp-flight-journey-type' + (journeyType === 'Return' ? ' is-return' : ' is-onward') + '">' +
                    esc(journeyType) + '</div>';
            }
            rows.forEach(function (seg, si) {
                if (si > 0) {
                    html += qpFlightLayoverHtml(rows[si - 1], seg);
                }
                html += qpFlightSegmentCardHtml(seg, si, flatIndex);
                flatIndex += 1;
            });
            html += '</div>';
        });
        html += '</div>';
        return html;
    }

    function formatPreviewFlightDateTime(dateStr, timeStr) {
        var datePart = formatPreviewFlightDate(dateStr);
        var timePart = (timeStr || '').trim();
        if (datePart === '—' && !timePart) return '—';
        if (!timePart) return datePart;
        return datePart + ' | ' + timePart;
    }

    function previewDayMeta(baseStr, offset) {
        var d = parsePreviewDate(baseStr);
        if (!d) {
            return { dayName: '', dateDash: '' };
        }
        d.setDate(d.getDate() + offset);
        return {
            dayName: DAY_NAMES[d.getDay()].toUpperCase(),
            dateDash: String(d.getDate()).padStart(2, '0') + '/' +
                String(d.getMonth() + 1).padStart(2, '0') + '/' +
                d.getFullYear()
        };
    }

    function previewRefNo(p) {
        if (Q_PREVIEW_META.quotation_uid) {
            return Q_PREVIEW_META.quotation_uid;
        }
        if (p.id) {
            return 'QT-' + p.id;
        }
        var now = new Date();
        return 'MZQ/' + String(now.getMonth() + 1).padStart(2, '0') + String(now.getDate()).padStart(2, '0') + '/' +
            String(now.getFullYear()).slice(-2) + String(now.getMonth() + 1).padStart(2, '0');
    }

    /**
     * PDF filename reference only — maps lead-style LD-0015 → QTN0015.
     * Does not change quotation_uid / on-document REF display.
     */
    function quotationPdfFilenameRef(ref) {
        ref = String(ref || '').trim();
        var m = ref.match(/^LD-?(\d+)$/i);
        if (m) {
            return 'QTN' + m[1];
        }
        return ref;
    }

    /**
     * Shared sanitized PDF filename for Print / Download / server storage:
     * QTN0015 Mr Himanshu x 01 Goa 10 Jul.pdf
     * Traveller count = additional guests excluding the main guest (2-digit).
     * Travel date = DD MMM (day not zero-padded).
     */
    function buildQuotationExportFilename(opts) {
        opts = opts || {};
        var withExt = !!opts.withExt;
        var p = {};
        try {
            p = collectPayload() || {};
        } catch (e) {
            p = {};
        }
        var ref = quotationPdfFilenameRef(previewRefNo(p) || 'Quotation');
        var guest = String(p.guest_name || '').trim() || 'Guest';
        var adults = parseInt(p.no_of_adults, 10);
        var children = parseInt(p.no_of_children, 10);
        var infants = parseInt(p.no_of_infants, 10);
        if (isNaN(adults) || adults < 0) adults = 0;
        if (isNaN(children) || children < 0) children = 0;
        if (isNaN(infants) || infants < 0) infants = 0;
        var total = adults + children + infants;
        // Exclude main guest — e.g. 3 travellers → x 02
        var additional = Math.max(0, total - 1);
        var pax = String(additional).padStart(2, '0');
        var dest = String(p.destination || '').trim() || 'Destination';
        var travelLabel = '';
        var d = typeof parsePreviewDate === 'function' ? parsePreviewDate(p.tentative_date) : null;
        if (d) {
            var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            travelLabel = d.getDate() + ' ' + months[d.getMonth()];
        }
        var name = ref + ' ' + guest + ' x ' + pax + ' ' + dest;
        if (travelLabel) {
            name += ' ' + travelLabel;
        }
        name = String(name)
            .replace(/[\\/:*?"<>|]/g, '')
            .replace(/\s+/g, ' ')
            .trim()
            .replace(/\.+$/g, '')
            .trim();
        if (!name) {
            name = 'Quotation';
        }
        if (withExt && !/\.pdf$/i.test(name)) {
            name += '.pdf';
        }
        return name;
    }

    window.buildQuotationExportFilename = buildQuotationExportFilename;

    /**
     * Chrome "Save as PDF" uses the top-level browsing-context title when the
     * quotation page is embedded in admin/app.php tabs. Set/restore the whole
     * same-origin ancestor chain so the dialog filename matches export title
     * (without the " — Multizone Travels" shell suffix).
     */
    function qCapturePrintDocumentTitles(title) {
        var chain = [];
        var seen = [];
        var w = window;
        title = String(title || '').trim();
        if (!title) {
            return chain;
        }
        while (w) {
            if (seen.indexOf(w) >= 0) {
                break;
            }
            seen.push(w);
            try {
                chain.push({ win: w, prev: String(w.document.title || '') });
                w.document.title = title;
            } catch (e) {
                break;
            }
            if (w === w.top) {
                break;
            }
            try {
                w = w.parent;
            } catch (e2) {
                break;
            }
        }
        return chain;
    }

    function qRestorePrintDocumentTitles(chain) {
        if (!chain || !chain.length) {
            return;
        }
        for (var i = 0; i < chain.length; i++) {
            var item = chain[i];
            if (!item || !item.win) {
                continue;
            }
            try {
                item.win.document.title = item.prev;
            } catch (e) { /* ignore cross-origin / closed */ }
        }
    }

    function previewExpertInitial(name) {
        name = (name || '').trim();
        return name ? name.charAt(0).toUpperCase() : 'H';
    }

    function setEditorFieldValue(selector, htmlOrText, isHtml) {
        var $ta = $(selector);
        if (!$ta.length) return;
        var val = htmlOrText == null ? '' : String(htmlOrText);
        if ($.fn.summernote && $ta.data('summernote')) {
            try {
                $ta.summernote('code', isHtml ? val : esc(val));
            } catch (e) {
                $ta.val(val);
            }
        } else {
            $ta.val(val);
        }
    }

    function readPreviewEditableValue($el) {
        var type = $el.attr('data-q-type') || 'text';
        var raw;
        if (type === 'html') {
            raw = ($el.html() || '').trim();
            if ($el.hasClass('qp-terms-rich') || $el.find('.qp-terms-check-list, .qp-terms-check').length) {
                raw = qpCleanTermsChecklistHtml(raw);
            }
        } else {
            raw = ($el.text() || '').trim();
        }
        if (raw === '—' || raw === '-' || raw === '–') {
            raw = '';
        }
        return raw;
    }

    function normalizePreviewMoney(str) {
        return String(str || '').replace(/INR/gi, '').replace(/[,\s₹]/g, '').trim();
    }

    function parsePreviewDateTimeLabel(str) {
        var s = String(str || '').trim();
        var datePart = s;
        var timePart = '';
        var pipe = s.split('|');
        if (pipe.length >= 2) {
            datePart = pipe[0].trim();
            timePart = pipe.slice(1).join('|').trim();
        } else {
            var m = s.match(/^(.+?)\s+(\d{1,2}:\d{2}(?:\s*[AaPp][Mm])?)$/);
            if (m) {
                datePart = m[1].trim();
                timePart = m[2].trim();
            }
        }
        return {
            date: formatDisplayDate(toIsoDateFromPreview(datePart) || datePart) || datePart,
            time: timePart
        };
    }

    function parseFlightLabel(str) {
        var s = String(str || '').trim();
        var m = s.match(/^(.+?)\s*[-–—]\s*(.*)$/);
        if (m) {
            return { name: m[1].trim(), fl_tr_no: m[2].trim() };
        }
        return { name: s, fl_tr_no: '' };
    }

    function parseLayoverLabel(str) {
        var s = String(str || '').replace(/^Layover\s*/i, '').trim();
        var at = '';
        var time = '';
        var m = s.match(/^(?:at\s+)?([^:]+):\s*(.*)$/i);
        if (m) {
            at = m[1].trim();
            time = m[2].trim();
        } else {
            at = s;
        }
        return { layover_at: at, layover_time: time };
    }

    function parseNightsLabel(str) {
        var m = String(str || '').match(/(\d+)/);
        return m ? parseInt(m[1], 10) : 0;
    }

    function applyPreviewEdit($el) {
        if (!$el || !$el.length) return;
        var path = String($el.attr('data-q-edit') || '');
        if (!path) return;
        var type = $el.attr('data-q-type') || 'text';
        var value = readPreviewEditableValue($el);
        var parts = path.split('.');
        var needsItineraryRebuild = false;
        var needsCostRecalc = false;
        var needsPreviewRefresh = false;

        function setInput($input, val) {
            if (!$input || !$input.length) return;
            if ($input.hasClass('js-q-date-input')) {
                setDateInputValue($input, val);
            } else {
                $input.val(val);
            }
            $input.trigger('change');
        }

        if (parts[0] === 'flight' && parts.length >= 3) {
            var fi = parseInt(parts[1], 10) || 0;
            var fField = parts[2];
            var $fRow = $('#qFlightRows .q-flight-row').eq(fi);
            if (!$fRow.length) return;

            if (fField === 'dep_datetime') {
                var depParsed = parsePreviewDateTimeLabel(value);
                setInput($fRow.find('.f-dep-date'), depParsed.date);
                setInput($fRow.find('.f-dep-time'), depParsed.time);
            } else if (fField === 'arr_datetime') {
                var arrParsed = parsePreviewDateTimeLabel(value);
                setInput($fRow.find('.f-arr-date'), arrParsed.date);
                setInput($fRow.find('.f-arr-time'), arrParsed.time);
            } else if (fField === 'flight_label') {
                var labelParsed = parseFlightLabel(value);
                setInput($fRow.find('.f-name'), labelParsed.name);
                if (labelParsed.fl_tr_no) {
                    setInput($fRow.find('.f-fl-no'), labelParsed.fl_tr_no);
                }
            } else if (fField === 'layover') {
                var layParsed = parseLayoverLabel(value);
                setInput($fRow.find('.f-layover-at'), layParsed.layover_at);
                setInput($fRow.find('.f-layover-time'), layParsed.layover_time);
            } else {
                var fMap = {
                    from: '.f-from',
                    to: '.f-to',
                    name: '.f-name',
                    fl_tr_no: '.f-fl-no',
                    dep_date: '.f-dep-date',
                    dep_time: '.f-dep-time',
                    arr_date: '.f-arr-date',
                    arr_time: '.f-arr-time',
                    hand_baggage: '.f-hand-bag',
                    checkin_baggage: '.f-checkin-bag',
                    layover_time: '.f-layover-time',
                    layover_at: '.f-layover-at'
                };
                var fSel = fMap[fField];
                if (!fSel) return;
                if (fField === 'dep_date' || fField === 'arr_date') {
                    value = toIsoDateFromPreview(value) || value;
                }
                setInput($fRow.find(fSel), value);
            }
            if (typeof refreshFlightLayovers === 'function') {
                refreshFlightLayovers();
            }
            return;
        }

        if (parts[0] === 'hotel' && parts.length >= 4) {
            var ci = parseInt(parts[1], 10) || 0;
            var ri = parseInt(parts[2], 10) || 0;
            var hField = parts[3];
            var $panel = getHotelCategoryPanels().eq(ci);
            var $hRow = $panel.find('.q-hotel-row').eq(ri);
            if (!$hRow.length) return;
            var hMap = {
                city: '.h-city',
                name: '.h-name',
                nights: '.h-nights',
                rooms: '.h-rooms',
                room_type: '.h-room',
                checkin: '.h-checkin',
                checkout: '.h-checkout',
                meal_plan: '.h-meal',
                rate: '.h-rate',
                supplier: '.h-supplier'
            };
            var hSel = hMap[hField];
            if (!hSel) return;
            if (hField === 'checkin' || hField === 'checkout') {
                value = toIsoDateFromPreview(value) || value;
            }
            if (hField === 'rate') {
                value = String(value || '').replace(/INR/gi, '').replace(/[₹,\s]/g, '');
            }
            if (hField === 'supplier') {
                var $sup = $hRow.find('.h-supplier');
                if ($sup.length) {
                    var matchedSup = false;
                    $sup.find('option').each(function () {
                        var t = String($(this).attr('data-name') || $(this).text() || '').trim();
                        if (t.toLowerCase() === String(value || '').trim().toLowerCase()) {
                            $sup.val($(this).attr('value')).trigger('change');
                            matchedSup = true;
                            return false;
                        }
                    });
                    if (!matchedSup) {
                        // Keep display text editable without forcing unknown option.
                    }
                }
                return;
            }
            setInput($hRow.find(hSel), value);
            if (hField === 'nights') {
                $hRow.find('.h-nights').trigger('change');
            }
            if (hField === 'city' || hField === 'nights') {
                window.setTimeout(function () {
                    if ($('#qPreviewModal').hasClass('show')) {
                        refreshPreviewHotelRoutePills();
                    }
                }, 0);
            }
            return;
        }

        if (parts[0] === 'itinerary' && parts.length >= 3) {
            var di = parseInt(parts[1], 10) || 0;
            var iField = parts[2];
            var $day = $('#qItineraryDays .q-day-card').eq(di);
            if (!$day.length) {
                if (typeof scheduleItineraryRebuild === 'function') {
                    scheduleItineraryRebuild();
                }
                window.setTimeout(function () {
                    var $retryDay = $('#qItineraryDays .q-day-card').eq(di);
                    if (!$retryDay.length) return;
                    if (iField === 'title') {
                        setInput($retryDay.find('.q-day-title'), value);
                    } else if (iField === 'description') {
                        var $retryTa = $retryDay.find('.q-day-textarea');
                        if ($.fn.summernote && $retryTa.data('summernote')) {
                            try { $retryTa.summernote('code', value); } catch (e) { $retryTa.val(value); }
                        } else {
                            $retryTa.val(value);
                        }
                    }
                }, 180);
                return;
            }
            if (iField === 'title') {
                setInput($day.find('.q-day-title'), value);
            } else if (iField === 'description') {
                var $ta = $day.find('.q-day-textarea');
                if ($.fn.summernote && $ta.data('summernote')) {
                    try { $ta.summernote('code', value); } catch (e) { $ta.val(value); }
                } else {
                    $ta.val(value);
                }
            }
            return;
        }

        if (parts[0] === 'itinerary_meta' && parts.length >= 2) {
            var metaField = parts[1];
            if (metaField === 'rate') {
                setInput($('#qItinerarySupplierRows .q-itin-supplier-row').first().find('.q-itin-rate'), value);
            } else if (metaField === 'supplier') {
                var $firstSup = $('#qItinerarySupplierRows .q-itin-supplier-row').first().find('.q-itin-supplier');
                if ($firstSup.length) {
                    // Try match by name or id text.
                    var matched = false;
                    $firstSup.find('option').each(function () {
                        var $opt = $(this);
                        if (String($opt.attr('data-name') || $opt.text() || '').trim().toLowerCase() === String(value || '').trim().toLowerCase()) {
                            $firstSup.val($opt.attr('value')).trigger('change.select2');
                            matched = true;
                            return false;
                        }
                    });
                    if (!matched) {
                        setInput($firstSup, value);
                    }
                }
            }
            return;
        }

        switch (path) {
            case 'guest_name':
                setInput($('[name=guest_name]'), value);
                break;
            case 'mobile_no':
                setInput($('[name=mobile_no]'), value);
                break;
            case 'email':
                setInput($('[name=email]'), value);
                break;
            case 'destination':
                setInput($('[name=destination]'), value);
                $('#qPreviewPrintArea .q-preview-dest-title').text(value ? value.toUpperCase() : 'DESTINATION');
                break;
            case 'header_text':
                setInput($('#q_header_text'), value === '—' || value === 'Add heading text' ? '' : value);
                break;
            case 'tentative_date':
                value = toIsoDateFromPreview(value) || value;
                setInput($('#q_tentative_date'), value);
                needsItineraryRebuild = true;
                needsPreviewRefresh = true;
                break;
            case 'no_of_nights':
                value = String(parseNightsLabel(value) || 0);
                setInput($('#q_nights'), value);
                needsItineraryRebuild = true;
                needsCostRecalc = true;
                needsPreviewRefresh = true;
                break;
            case 'no_of_adults':
                value = String(Math.max(1, parseInt(value, 10) || 1));
                setInput($('#q_adults'), value);
                needsCostRecalc = true;
                needsPreviewRefresh = true;
                break;
            case 'no_of_children':
                value = String(Math.max(0, parseInt(value, 10) || 0));
                setInput($('#q_children'), value);
                break;
            case 'no_of_infants':
                value = String(Math.max(0, parseInt(value, 10) || 0));
                setInput($('#q_infants'), value);
                needsPreviewRefresh = true;
                break;
            case 'inclusion':
                setEditorFieldValue('#qed_inclusion', value, true);
                break;
            case 'exclusion':
                setEditorFieldValue('#qed_exclusion', value, true);
                break;
            case 'payment_policy':
                setEditorFieldValue('#qed_payment_policy', value, true);
                break;
            case 'cancellation_policy':
                setEditorFieldValue('#qed_cancellation_policy', value, true);
                break;
            case 'terms_conditions':
                setEditorFieldValue('#qed_terms_conditions', value, true);
                break;
            case 'other_details':
                setEditorFieldValue('#qed_other_details', value, true);
                break;
            case 'price_per_adult':
                value = normalizePreviewMoney(value);
                setInput($('#q_price_per_adult'), value);
                $('#q_price_per_adult').attr('data-user-edited', '1');
                needsCostRecalc = true;
                needsPreviewRefresh = true;
                break;
            case 'quotation_total':
                value = normalizePreviewMoney(value);
                setInput($('#q_quotation_total'), value);
                needsPreviewRefresh = true;
                break;
            default:
                break;
        }

        if (needsCostRecalc && typeof recalcCosts === 'function') {
            recalcCosts();
        }
        if (needsItineraryRebuild) {
            scheduleItineraryRebuild();
        }
        if (needsPreviewRefresh) {
            window.setTimeout(function () {
                if ($('#qPreviewModal').hasClass('show')) {
                    refreshQuotationPreviewPreserveFocus();
                }
            }, 120);
        }
    }

    function refreshPreviewHotelRoutePills() {
        var $area = $('#qPreviewPrintArea');
        if (!$area.length) {
            return;
        }
        var p;
        try {
            p = collectPayload();
        } catch (err) {
            return;
        }
        var hotelsData = normalizeHotelsPrefill(JSON.parse(p.hotels_json || '[]'));
        var pillsHtml = buildPreviewHotelRoutePillsHtml(
            hotelsData,
            String(p.active_option_id || hotelsData.active_category_id || '')
        );
        var $existing = $area.find('.qp-route-pills');
        if ($existing.length) {
            if (pillsHtml) {
                $existing.replaceWith(pillsHtml);
            } else {
                $existing.remove();
            }
            return;
        }
        if (pillsHtml) {
            var $headTop = $area.find('.qp-doc-head-top').first();
            if ($headTop.length) {
                $headTop.after(pillsHtml);
            } else {
                $area.find('.qp-duration-wrap').first().after(pillsHtml);
            }
        }
    }

    function refreshQuotationPreviewPreserveFocus() {
        var activePath = '';
        var $active = $('#qPreviewPrintArea .q-preview-editable:focus');
        if ($active.length) {
            activePath = $active.attr('data-q-edit') || '';
        }
        try {
            $('#qPreviewPrintArea').html(buildPreviewHtml(collectPayload()));
        } catch (err) {
            return;
        }
        if (activePath) {
            var $next = $('#qPreviewPrintArea .q-preview-editable[data-q-edit="' + activePath.replace(/"/g, '\\"') + '"]').first();
            if ($next.length) {
                $next.focus();
                try {
                    var range = document.createRange();
                    range.selectNodeContents($next.get(0));
                    range.collapse(false);
                    var sel = window.getSelection();
                    sel.removeAllRanges();
                    sel.addRange(range);
                } catch (e2) { /* ignore */ }
            }
        }
    }

    function qpFormatDestTitle(dest) {
        dest = String(dest || '').trim();
        if (!dest) {
            return 'DESTINATION';
        }
        return dest.toUpperCase();
    }

    function qpMountainSvg() {
        return '<svg class="qp-mtn-svg" viewBox="0 0 80 40" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">' +
            '<circle cx="62" cy="10" r="7" fill="#f5a623"/>' +
            '<path d="M2 38 L22 12 L32 24 L46 6 L78 38 Z" fill="#c4121a"/>' +
            '<path d="M2 38 L18 18 L28 28 L40 14 L58 38 Z" fill="#e11d2e" opacity="0.85"/>' +
            '</svg>';
    }

    function qpItinMountainSvg() {
        return '<svg class="qp-itin-mtn" viewBox="0 0 120 48" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">' +
            '<circle cx="98" cy="12" r="8" fill="none" stroke="#f3b4b8" stroke-width="1.6"/>' +
            '<path d="M4 44 L32 14 L46 28 L68 6 L116 44" fill="none" stroke="#f0a6ab" stroke-width="1.7" stroke-linejoin="round"/>' +
            '<path d="M14 44 L40 22 L54 34 L76 12 L108 44" fill="none" stroke="#e88990" stroke-width="1.4" stroke-linejoin="round"/>' +
            '</svg>';
    }

    function qpItinSectionHead() {
        return '<div class="qp-itin-head">' +
            '<div class="qp-itin-head-left">' +
            '<span class="qp-itin-vbar" aria-hidden="true"></span>' +
            '<div class="qp-itin-head-copy">' +
            '<div class="qp-itin-title">' +
            '<span class="qp-itin-black">DAY WISE</span> ' +
            '<span class="qp-itin-red">ITINERARY</span>' +
            '</div>' +
            '<div class="qp-itin-rule" aria-hidden="true"><span class="qp-itin-rule-accent"></span></div>' +
            '</div>' +
            '</div>' +
            '<div class="qp-itin-art" aria-hidden="true">' + qpItinMountainSvg() + '</div>' +
            '</div>';
    }

    function qpItinDateLabel(baseStr, offset) {
        var d = parsePreviewDate(baseStr);
        if (!d) {
            return '';
        }
        d.setDate(d.getDate() + offset);
        var dd = String(d.getDate()).padStart(2, '0');
        var mm = String(d.getMonth() + 1).padStart(2, '0');
        return dd + '-' + mm + '-' + d.getFullYear() + ' ' + DAY_NAMES[d.getDay()];
    }

    function qpExtractDayImage(day) {
        var img = String((day && (day.image || day.img || day.image_url)) || '').trim();
        if (img) {
            return absUrl(img);
        }
        var desc = String((day && day.description) || '');
        var m = desc.match(/<img[^>]+src=["']([^"']+)["']/i);
        if (m && m[1]) {
            return absUrl(m[1]);
        }
        return '';
    }

    function qpItinMealLabel(day) {
        var mealVal = String((day && (day.meal || day.meals || day.meal_plan)) || '').trim();
        if (mealVal) {
            // Expand codes (MAP → Modified American Plan) for preview pills only.
            var parts = mealVal.split(/\s*[·|,/]\s*/).map(function (part) {
                return qpHotelMealFullName(part);
            }).filter(Boolean);
            if (parts.length) {
                return parts.join(' + ');
            }
            return qpHotelMealFullName(mealVal);
        }
        var text = ((day && day.title) || '') + ' ' + String((day && day.description) || '').replace(/<[^>]*>/g, ' ');
        text = text.toLowerCase();
        var meals = [];
        if (/breakfast|\bbb\b|\bcp\b/.test(text)) meals.push('Breakfast');
        if (/lunch/.test(text)) meals.push('Lunch');
        if (/dinner/.test(text)) meals.push('Dinner');
        return meals.join(' + ');
    }

    function qpItinOvernightLabel(day) {
        var overnight = String((day && (day.overnight || day.overnight_stay || day.stay)) || '').trim();
        if (overnight) {
            return overnight;
        }
        var text = ((day && day.title) || '') + ' ' + String((day && day.description) || '').replace(/<[^>]*>/g, ' ');
        if (/overnight|night stay|stay overnight|hotel stay|check[- ]?in/i.test(text)) {
            return 'Included';
        }
        return '';
    }

    function qpItinPillsHtml(day) {
        var overnight = qpItinOvernightLabel(day);
        var meal = qpItinMealLabel(day);
        if (!overnight && !meal) {
            return '';
        }
        var html = '<div class="qp-day-pills">';
        if (overnight) {
            html += '<span class="qp-pill qp-pill-overnight">' +
                '<i class="fas fa-bed" aria-hidden="true"></i>' +
                '<span class="qp-pill-text">Overnight Stay: <strong>' + esc(overnight) + '</strong></span>' +
                '</span>';
        }
        if (overnight && meal) {
            html += '<span class="qp-day-pill-sep" aria-hidden="true"></span>';
        }
        if (meal) {
            html += '<span class="qp-pill qp-pill-meal">' +
                '<i class="fas fa-utensils" aria-hidden="true"></i>' +
                '<span class="qp-pill-text">Meal: <strong>' + esc(meal) + '</strong></span>' +
                '</span>';
        }
        html += '</div>';
        return html;
    }

    function qpAccreditationsPlaneSvg() {
        return '<svg class="qp-acc-plane" viewBox="0 0 120 48" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">' +
            '<path d="M8 36 C28 28, 48 18, 72 14 S108 10, 114 8" fill="none" stroke="#e11d2e" stroke-width="1.4" stroke-dasharray="2.2 3.2" stroke-linecap="round"/>' +
            '<g transform="translate(102 2) rotate(28)">' +
            '<path fill="#9ca3af" d="M2 10 L14 6 L16 8 L8 12 L14 14 L6 16 L4 12 L2 14 Z"/>' +
            '</g>' +
            '</svg>';
    }

    function buildPreviewAccreditationsHtml() {
        var stats = [
            { tone: 'red', icon: 'fas fa-suitcase-rolling', value: '1800+', label: 'Trips Sold' },
            { tone: 'gold', icon: 'fas fa-users', value: '6400+', label: 'Happy Travellers' },
            { tone: 'blue', icon: 'fas fa-map-marker-alt', value: '50+', label: 'Destinations Covered' },
            { tone: 'green', icon: 'fas fa-flag', value: '24', label: 'Group Tours' },
            { tone: 'maroon', icon: 'fas fa-award', value: '19+', label: 'Years of Experience' }
        ];

        var html = '<div class="qp-sec qp-sec-acc">';
        html += '<div class="qp-acc-wrap">';
        html += '<div class="qp-acc-head">' +
            '<div class="qp-acc-eyebrow"><span class="qp-acc-eyebrow-line" aria-hidden="true"></span>' +
            '<span class="qp-acc-eyebrow-text">OUR JOURNEY SO FAR</span>' +
            '<span class="qp-acc-eyebrow-line" aria-hidden="true"></span></div>' +
            '<div class="qp-acc-title">Adrenaliverse Live: <span class="qp-acc-title-accent">Journeys In Motion</span></div>' +
            '<div class="qp-acc-sub">See where the world is travelling right now.</div>' +
            '</div>';
        html += '<div class="qp-acc-grid">';
        stats.forEach(function (item) {
            html += '<div class="qp-acc-card tone-' + esc(item.tone) + '">' +
                '<div class="qp-acc-ico" aria-hidden="true"><i class="' + esc(item.icon) + '"></i></div>' +
                '<div class="qp-acc-value">' + esc(item.value) + '</div>' +
                '<div class="qp-acc-label">' + esc(item.label) + '</div>' +
                '<div class="qp-acc-card-rule" aria-hidden="true"></div>' +
                '</div>';
        });
        html += '</div></div></div>';
        return html;
    }

    function qpGoogleLogoSvg(size) {
        size = size || 18;
        return '<svg class="qp-rev-google-logo" viewBox="0 0 24 24" width="' + size + '" height="' + size + '" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg">' +
            '<path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>' +
            '<path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>' +
            '<path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>' +
            '<path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>' +
            '</svg>';
    }

    /**
     * Font Awesome Free 5 solid/regular paths used in the quotation preview.
     * Inline SVGs print/PDF reliably (icon fonts often fail in headless Chrome).
     */
    var QP_FA_SVG_PATHS = {
        'fa-star': 'M259.3 17.8L194 150.2 47.9 171.5c-26.2 3.8-36.7 36.1-17.7 54.6l105.7 103-25 145.5c-4.5 26.3 23.2 46 46.4 33.7L288 439.6l130.7 68.7c23.2 12.2 50.9-7.4 46.4-33.7l-25-145.5 105.7-103c19-18.5 8.5-50.8-17.7-54.6L382 150.2 316.7 17.8c-11.7-23.6-45.6-23.9-57.4 0z',
        'fa-star-half-alt': 'M508.55 171.51L362.18 150.2 296.77 17.81C290.89 5.78 279.42 0 267.95 0c-11.4 0-22.79 5.78-28.67 17.81l-65.43 132.39-146.38 21.29c-26.25 3.8-36.77 36.09-17.74 54.59l105.89 103-25.06 145.48C86.98 495.33 96.58 512 111.96 512c4.93 0 10.03-1.17 14.89-3.6L267.95 416l141.1 92.4c4.86 2.43 9.96 3.6 14.89 3.6 15.38 0 25-16.67 20.48-36.81l-25.06-145.48 105.89-103c19.03-18.5 8.52-50.79-17.74-54.59zM288 384.5V64.74l52.57 106.43 5.24 10.62 11.65 1.7 117.82 17.14-85.23 82.95-8.55 8.32 2.02 11.76 20.18 117.14L288 384.5z',
        'fa-check': 'M173.898 439.404l-166.4-166.4c-9.997-9.997-9.997-26.206 0-36.204l36.203-36.204c9.997-9.998 26.207-9.998 36.204 0L192 312.69 432.095 72.596c9.997-9.997 26.207-9.997 36.204 0l36.203 36.204c9.997 9.997 9.997 26.206 0 36.204l-294.4 294.401c-9.998 9.997-26.207 9.997-36.204-.001z',
        'fa-ban': 'M256 8C119.034 8 8 119.033 8 256s111.034 248 248 248 248-111.034 248-248S392.967 8 256 8zm130.458 358.458C347.042 397.942 304.536 416 256 416s-91.042-18.058-130.458-49.542L361.458 130.542C397.942 169.958 416 212.464 416 256c0 48.536-18.058 91.042-49.542 130.458zM150.542 130.542C169.958 114.058 212.464 96 256 96c48.536 0 91.042 18.058 130.458 49.542L150.542 381.458C114.058 342.042 96 299.536 96 256c0-48.536 18.058-91.042 49.542-130.458z',
        'fa-file-alt': 'M288 248v28c0 6.6-5.4 12-12 12H108c-6.6 0-12-5.4-12-12v-28c0-6.6 5.4-12 12-12h168c6.6 0 12 5.4 12 12zm-12 72H108c-6.6 0-12 5.4-12 12v28c0 6.6 5.4 12 12 12h168c6.6 0 12-5.4 12-12v-28c0-6.6-5.4-12-12-12zm108-188.1V452c0 6.6-5.4 12-12 12H28c-6.6 0-12-5.4-12-12V12C16 5.4 21.4 0 28 0h232.1c3.2 0 6.2 1.3 8.5 3.5l115.9 116c2.2 2.3 3.5 5.3 3.5 8.4zm-96-4.9V32H32v416h336V224H284c-12.6 0-24-10.8-24-24z',
        'fa-external-link-alt': 'M432 320h-32a16 16 0 0 0-16 16v112H64V128h144a16 16 0 0 0 16-16V80a16 16 0 0 0-16-16H48A48 48 0 0 0 0 112v352a48 48 0 0 0 48 48h352a48 48 0 0 0 48-48V336a16 16 0 0 0-16-16zM488 0H336c-21.5 0-32.1 25.9-17 41l32.2 32.2L320 160.4a16 16 0 0 0 0 22.6l22.6 22.6a16 16 0 0 0 22.6 0L486.8 96.4 519 64c15.1-15.1 4.3-41-17-41z',
        'fa-chevron-right': 'M285.476 272.971L91.132 467.314c-9.373 9.373-24.569 9.373-33.941 0l-22.667-22.667c-9.357-9.357-9.375-24.522-.04-33.901L188.505 256 34.484 101.255c-9.335-9.379-9.317-24.544.04-33.901l22.667-22.667c9.373-9.373 24.569-9.373 33.941 0L285.475 239.03c9.373 9.372 9.373 24.568.001 33.941z',
        'fa-suitcase-rolling': 'M478.21 210.44L335.79 49.22A47.88 47.88 0 0 0 300.36 32H208a16 16 0 0 0-16 16v16H80a48 48 0 0 0-48 48v288a48 48 0 0 0 48 48h288a48 48 0 0 0 48-48V256h16a16 16 0 0 0 16-16v-21.56a16 16 0 0 0-1.79-7.99zM224 64h64v32h-64zm160 352H80V128h112v32a16 16 0 0 0 16 16h96a16 16 0 0 0 16-16v-32h48.36L448 256v160z',
        'fa-users': 'M96 224c35.3 0 64-28.7 64-64s-28.7-64-64-64-64 28.7-64 64 28.7 64 64 64zm448 0c35.3 0 64-28.7 64-64s-28.7-64-64-64-64 28.7-64 64 28.7 64 64 64zm32 32h-64c-17.6 0-33.5 7.1-45.1 18.6 40.3 22.1 68.9 62 75.1 109.4h75c17.7 0 32-14.3 32-32v-32c0-35.3-28.7-64-64-64zm-256 0h-64c-35.3 0-64 28.7-64 64v32c0 17.7 14.3 32 32 32h192c17.7 0 32-14.3 32-32v-32c0-35.3-28.7-64-64-64zm-64-64c70.7 0 128-57.3 128-128S334.7 0 264 0 136 57.3 136 128s57.3 128 128 128zm266.1 18.6c-11.6-11.5-27.5-18.6-45.1-18.6h-16.7c23.3 16.9 39.4 41.5 45.1 70.2 18.1-6.3 32.8-20.1 38.4-38.1-2.2-4.9-7.7-8.5-13.5-8.5h-8.2zM96 288c-53 0-96 43-96 96v32c0 17.7 14.3 32 32 32h192c17.7 0 32-14.3 32-32v-32c0-53-43-96-96-96H96z',
        'fa-map-marker-alt': 'M172.268 501.67C26.97 291.031 0 269.413 0 192 0 85.961 85.961 0 192 0s192 85.961 192 192c0 77.413-26.97 99.031-172.268 309.67-9.535 13.774-29.93 13.773-39.464 0zM192 272c44.183 0 80-35.817 80-80s-35.817-80-80-80-80 35.817-80 80 35.817 80 80 80z',
        'fa-flag': 'M349.565 98.783C295.978 98.783 251.721 64 184.565 64c-66.837 0-116.688 35.783-165 35.783V464c0 26.51 21.49 48 48 48h16c26.51 0 48-21.49 48-48V288c48.312 0 98.163-35.783 165-35.783 54.202 0 96.878 20.047 138.435 35.783V134.566c-41.557-15.736-84.233-35.783-138.435-35.783z',
        'fa-award': 'M451.339 162.102l-67.877 28.215A166.688 166.688 0 0 1 392 240c0 91.962-74.563 166.45-166.225 166.45S59.55 331.962 59.55 240 134.113 73.55 225.775 73.55c41.401 0 79.153 15.199 108.041 40.259l67.877-28.215C361.589 39.158 297.489 0 225.775 0 101.017 0 0 101.017 0 225.775S101.017 451.55 225.775 451.55 451.55 350.533 451.55 225.775c0-22.206-3.239-43.641-9.211-63.673zM225.775 351.1c-60.939 0-110.325-49.386-110.325-110.325S164.836 130.45 225.775 130.45s110.325 49.386 110.325 110.325S286.714 351.1 225.775 351.1zm126.564-288.45l-40.909 98.182 98.182 40.909 40.909-98.182-98.182-40.909z',
        'fa-utensils': 'M480 384H32c-17.67 0-32 14.33-32 32v32c0 17.67 14.33 32 32 32h448c17.67 0 32-14.33 32-32v-32c0-17.67-14.33-32-32-32zm-48-48c0-70.69-57.31-128-128-128H256V32c0-17.67-14.33-32-32-32s-32 14.33-32 32v176h-48c-70.69 0-128 57.31-128 128v16c0 8.84 7.16 16 16 16h416c8.84 0 16-7.16 16-16v-16z',
        'fa-bed': 'M176 256c44.11 0 80-35.89 80-80s-35.89-80-80-80-80 35.89-80 80 35.89 80 80 80zm352-128H304c-8.84 0-16 7.16-16 16v144H64V48c0-8.84-7.16-16-16-16H16C7.16 32 0 39.16 0 48v416c0 8.84 7.16 16 16 16h32c8.84 0 16-7.16 16-16v-80h512v80c0 8.84 7.16 16 16 16h32c8.84 0 16-7.16 16-16V240c0-61.86-50.14-112-112-112z',
        'fa-moon': 'M283.211 512c78.962 0 151.079-35.925 198.857-94.792 7.068-8.708-.639-21.43-11.562-19.35-124.203 23.654-238.262-71.61-238.262-196.954 0-72.221 38.662-136.524 98.208-171.15 9.405-5.459 7.03-20.209-3.7-22.009A258.156 258.156 0 0 0 283.211 0c-141.309 0-256 114.511-256 256 0 141.309 114.511 256 256 256z',
        'fa-plane': 'M480 192H365.71L260.61 8.06A16.006 16.006 0 0 0 246.71 0h-65.5c-10.63 0-18.3 10.17-15.38 20.39L214.86 192H112l-43.2-57.6c-3.02-4.03-7.77-6.4-12.8-6.4H16.01C5.08 128-2.4 137.72.97 147.88L32 256 .97 364.12C-2.4 374.28 5.08 384 16.01 384H56c5.04 0 9.78-2.37 12.8-6.4L112 320h102.86l-49.03 171.61c-2.92 10.22 4.75 20.39 15.38 20.39h65.5c5.74 0 11.04-3.08 13.89-8.06L365.71 320H480c35.35 0 96-28.65 96-64s-60.65-64-96-64z',
        'fa-user': 'M256 288c79.5 0 144-64.5 144-144S335.5 0 256 0 112 64.5 112 144s64.5 144 144 144zm128 32h-55.1c-22.2 10.2-46.9 16-72.9 16s-50.6-5.8-72.9-16H128C57.31 320 0 377.31 0 448v16c0 26.51 21.49 48 48 48h416c26.51 0 48-21.49 48-48v-16c0-70.69-57.31-128-128-128z',
        'fa-clipboard-list': 'M48 48h208v48H48V48zm0 96h208v48H48v-48zm0 96h208v48H48v-48zM432 0H144C117.5 0 96 21.5 96 48v416c0 26.5 21.5 48 48 48h288c26.5 0 48-21.5 48-48V128L336 0h-48v112h144V48c0-26.5-21.5-48-48-48z',
        'fa-file-invoice-dollar': 'M377 105L279.1 7.1c-4.5-4.5-10.6-7.1-17-7.1H24C10.7 0 0 10.7 0 24v464c0 13.3 10.7 24 24 24h336c13.3 0 24-10.7 24-24V122.1c0-6.4-2.5-12.5-7-17zM256 32.5L351.5 128H256V32.5zM128 192h160c8.8 0 16 7.2 16 16v16c0 8.8-7.2 16-16 16H128c-8.8 0-16-7.2-16-16v-16c0-8.8 7.2-16 16-16zm160 96c0 35.3-28.7 64-64 64s-64-28.7-64-64 28.7-64 64-64 64 28.7 64 64z',
        'fa-phone-alt': 'M497.39 361.8l-112-48a24 24 0 0 0-28 6.9l-49.6 60.6A370.66 370.66 0 0 1 130.6 204.11l60.6-49.6a23.94 23.94 0 0 0 6.9-28l-48-112A24.16 24.16 0 0 0 122.6.61l-104 24A24 24 0 0 0 0 48c0 256.5 207.9 464 464 464a24 24 0 0 0 23.4-18.6l24-104a24.29 24.29 0 0 0-14.01-27.6z',
        'fa-globe': 'M256 8C119.034 8 8 119.033 8 256s111.034 248 248 248 248-111.034 248-248S392.967 8 256 8zm130.458 158.459c-3.4-5.1-6.5-10.5-9.5-16.1-22-31.4-52.3-56.1-87.1-71.5 10.9 27 18.8 57.1 23.3 89.2h71.4c.5-.7.8-1.1 1.9-1.6zm-96.4 0c-3.1-17.5-9.3-37.7-17.9-54.6-11.1-21.8-24.9-35.2-39.3-40.9V192h57.2zm-120.2 0H119.7c-3.1-17.5-9.3-37.7-17.9-54.6C90.7 115.6 76.9 102.2 62.5 96.5V192h57.25zm-31.9-95.2C90.7 81.4 121 56.7 155.8 41.3c-3 5.6-6.1 11-9.5 16.1-1.1.5-1.3.9-1.9 1.6H23.7c3-5.6 6.1-11 9.5-16.1 2.1 4.2 3.4 6.8 4.3 8.4zM23.7 224h71.4c-4.5 32.1-12.4 62.2-23.3 89.2-34.8-15.4-65.1-40.1-87.1-71.5-3.4-5.1-6.5-10.5-9.5-16.1 1.1-.5 1.3-.9 1.9-1.6h46.6zm96.4 0h88.2v95.5c-14.4-5.7-28.2-19.1-39.3-40.9-8.6-16.9-14.8-37.1-17.9-54.6h-31zm120.2 0h88.2c-3.1 17.5-9.3 37.7-17.9 54.6-11.1 21.8-24.9 35.2-39.3 40.9V224h-31zm31.9 95.2c22.5-12.4 41.9-31.4 55.8-55.2h71.4c-3 5.6-6.1 11-9.5 16.1-22 31.4-52.3 56.1-87.1 71.5 2.1-4.2 3.4-6.8 4.3-8.4z',
        'fa-briefcase': 'M320 336c0 8.84-7.16 16-16 16h-96c-8.84 0-16-7.16-16-16v-48H0v144c0 25.6 22.4 48 48 48h416c25.6 0 48-22.4 48-48V288H320v48zm144-208h-80V80c0-25.6-22.4-48-48-48H176c-25.6 0-48 22.4-48 48v48H48c-25.6 0-48 22.4-48 48v80h512v-80c0-25.6-22.4-48-48-48zm-144 0H192V96h128v32z',
        'fa-suitcase': 'M128 480h256V128H128v352zM480 96h-48V48c0-26.5-21.5-48-48-48H128C101.5 0 80 21.5 80 48v48H32C14.3 96 0 110.3 0 128v320c0 17.7 14.3 32 32 32h448c17.7 0 32-14.3 32-32V128c0-17.7-14.3-32-32-32zM176 48h160v48H176V48z',
        'fa-calendar-alt': 'M0 464c0 26.5 21.5 48 48 48h352c26.5 0 48-21.5 48-48V192H0v272zm320-240c0-8.8 7.2-16 16-16h32c8.8 0 16 7.2 16 16v32c0 8.8-7.2 16-16 16h-32c-8.8 0-16-7.2-16-16v-32zM176 288h-32c-8.8 0-16-7.2-16-16v-32c0-8.8 7.2-16 16-16h32c8.8 0 16 7.2 16 16v32c0 8.8-7.2 16-16 16zm-16 112h-32c-8.8 0-16-7.2-16-16v-32c0-8.8 7.2-16 16-16h32c8.8 0 16 7.2 16 16v32c0 8.8-7.2 16-16 16zm96 0h-32c-8.8 0-16-7.2-16-16v-32c0-8.8 7.2-16 16-16h32c8.8 0 16 7.2 16 16v32c0 8.8-7.2 16-16 16zm96 0h-32c-8.8 0-16-7.2-16-16v-32c0-8.8 7.2-16 16-16h32c8.8 0 16 7.2 16 16v32c0 8.8-7.2 16-16 16zm-96-112h-32c-8.8 0-16-7.2-16-16v-32c0-8.8 7.2-16 16-16h32c8.8 0 16 7.2 16 16v32c0 8.8-7.2 16-16 16zm192-192h-48V16c0-8.8-7.2-16-16-16h-32c-8.8 0-16 7.2-16 16v48H160V16c0-8.8-7.2-16-16-16h-32c-8.8 0-16 7.2-16 16v48H48C21.5 64 0 85.5 0 112v48h448v-48c0-26.5-21.5-48-48-48z',
        'fa-clock': 'M256 8C119 8 8 119 8 256s111 248 248 248 248-111 248-248S393 8 256 8zm0 448c-110.5 0-200-89.5-200-200S145.5 56 256 56s200 89.5 200 200-89.5 200-200 200zm61.8-104.4l-84.9-61.7c-3.1-2.3-4.9-5.9-4.9-9.7V116c0-6.6 5.4-12 12-12h32c6.6 0 12 5.4 12 12v141.7l66.8 48.6c5.4 3.9 6.5 11.4 2.6 16.8L334.6 376c-3.9 5.3-11.4 6.5-16.8 2.6z'
    };

    // Hollow star for far fa-star.
    QP_FA_SVG_PATHS['fa-star-o'] =
        'M528.1 171.5L382 150.2 316.7 17.8c-11.7-23.6-45.6-23.9-57.4 0L194 150.2 47.9 171.5c-26.2 3.8-36.7 36.1-17.7 54.6l105.7 103-25 145.5c-4.5 26.3 23.2 46 46.4 33.7L288 439.6l130.7 68.7c23.2 12.2 50.9-7.4 46.4-33.7l-25-145.5 105.7-103c19-18.5 8.5-50.8-17.7-54.6zM288 366.5l-92.3 48.5 17.6-102.6-74.7-72.8 103.2-15 46.2-93.5 46.2 93.5 103.2 15-74.7 72.8 17.6 102.6L288 366.5z';

    function qpFaIconKeyFromClass(className) {
        var classes = String(className || '').split(/\s+/);
        var i;
        for (i = 0; i < classes.length; i++) {
            if (/^fa-[a-z0-9-]+$/i.test(classes[i]) && classes[i] !== 'fa-fw' && classes[i] !== 'fa-spin' && classes[i] !== 'fa-lg' && classes[i] !== 'fa-sm' && classes[i] !== 'fa-xs') {
                return classes[i];
            }
        }
        return '';
    }

    function qpFaSvgHtml(iconKey, className, opts) {
        opts = opts || {};
        var isRegularStar = iconKey === 'fa-star' && /\bfar\b/.test(String(className || ''));
        var pathKey = isRegularStar ? 'fa-star-o' : iconKey;
        var d = QP_FA_SVG_PATHS[pathKey] || QP_FA_SVG_PATHS[iconKey];
        if (!d) {
            return '';
        }
        var cls = String(className || '').replace(/\s+/g, ' ').trim();
        if (cls.indexOf('qp-fa-svg') < 0) {
            cls = (cls ? cls + ' ' : '') + 'qp-fa-svg';
        }
        var fill = opts.fill || 'currentColor';
        var vbMap = {
            'fa-star': '0 0 576 512',
            'fa-star-half-alt': '0 0 536 512',
            'fa-star-o': '0 0 576 512',
            'fa-map-marker-alt': '0 0 384 512',
            'fa-users': '0 0 640 512',
            'fa-suitcase-rolling': '0 0 512 512',
            'fa-bed': '0 0 640 512',
            'fa-plane': '0 0 576 512',
            'fa-calendar-alt': '0 0 448 512',
            'fa-briefcase': '0 0 512 512'
        };
        var vb = vbMap[pathKey] || vbMap[iconKey] || '0 0 512 512';
        return '<svg class="' + esc(cls) + '" viewBox="' + vb + '" width="1em" height="1em" fill="' + esc(fill) + '" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg">' +
            '<path d="' + d + '"></path>' +
            '</svg>';
    }

    function qInlineFaIconsInPreviewClone($root) {
        if (!$root || !$root.length) {
            return;
        }
        $root.find('i.fa, i.fas, i.far, i.fal, i.fab').each(function () {
            var $i = $(this);
            var cls = $i.attr('class') || '';
            var key = qpFaIconKeyFromClass(cls);
            if (!key) {
                return;
            }
            var svg = qpFaSvgHtml(key, cls);
            if (!svg) {
                return;
            }
            $i.replaceWith(svg);
        });
    }

    function qpReviewStarsHtml(count) {
        count = count || 5;
        var html = '<div class="qp-rev-stars" aria-hidden="true">';
        for (var i = 0; i < count; i++) {
            html += '<i class="fas fa-star"></i>';
        }
        html += '</div>';
        return html;
    }

    function qpRatingStarsHtml(rating) {
        rating = Math.max(0, Math.min(5, Number(rating) || 0));
        var html = '<span class="qp-rev-rating-stars" aria-hidden="true">';
        for (var i = 1; i <= 5; i++) {
            if (rating >= i) {
                html += '<i class="fas fa-star"></i>';
            } else if (rating >= i - 0.5) {
                html += '<i class="fas fa-star-half-alt"></i>';
            } else {
                html += '<i class="far fa-star"></i>';
            }
        }
        html += '</span>';
        return html;
    }

    function qpReviewAvatarHtml(name, tone) {
        var initials = String(name || 'G').trim().split(/\s+/).map(function (p) {
            return p.charAt(0);
        }).join('').slice(0, 2).toUpperCase();
        return '<div class="qp-rev-avatar tone-' + (tone || 'a') + '" aria-hidden="true">' + esc(initials) + '</div>';
    }

    function buildPreviewReviewsHtml() {
        var reviews = [
            {
                text: 'Everything was perfectly planned from hotels to transfers. A truly hassle-free and memorable trip!',
                name: 'Riya Sharma',
                place: 'Bali, Indonesia',
                tone: 'a'
            },
            {
                text: 'Excellent service and attention to detail. The team made our Europe trip smooth and special.',
                name: 'Arjun Mehta',
                place: 'Paris, France',
                tone: 'b'
            },
            {
                text: 'Well-organized itinerary, great hotels and 24/7 support. Highly recommend for a premium experience!',
                name: 'Sneha Kapoor',
                place: 'Switzerland',
                tone: 'c'
            }
        ];
        var googleHref = 'https://www.google.com/search?q=Multizone+Travels+reviews';

        var html = '<div class="qp-sec qp-sec-reviews">';
        html += '<div class="qp-rev-wrap">';
        html += '<div class="qp-rev-head">' +
            '<div class="qp-rev-eyebrow">' +
            '<span class="qp-rev-eyebrow-line" aria-hidden="true"></span>' +
            '<span class="qp-rev-brand" aria-hidden="true">' + qpGoogleLogoSvg(18) + '</span>' +
            '<span class="qp-rev-eyebrow-line" aria-hidden="true"></span>' +
            '</div>' +
            '<div class="qp-rev-title">Trusted by <span class="qp-rev-title-accent">Happy Travellers</span></div>' +
            '<div class="qp-rev-badge">' +
            '<span class="qp-rev-badge-label">Google Reviews</span>' +
            '<span class="qp-rev-badge-sep" aria-hidden="true"></span>' +
            '<span class="qp-rev-badge-score">4.6</span>' +
            qpRatingStarsHtml(4.6) +
            '<span class="qp-rev-badge-sep" aria-hidden="true"></span>' +
            '<span class="qp-rev-badge-verified">' +
            '<span class="qp-rev-shield" aria-hidden="true"><i class="fas fa-check"></i></span>' +
            '<span>Verified Google Reviews</span>' +
            '</span>' +
            '</div>' +
            '</div>';

        html += '<div class="qp-rev-grid">';
        reviews.forEach(function (r) {
            html += '<div class="qp-rev-card">' +
                '<div class="qp-rev-person">' +
                qpReviewAvatarHtml(r.name, r.tone) +
                '<div class="qp-rev-person-meta">' +
                '<div class="qp-rev-name">' + esc(r.name) + '</div>' +
                '<div class="qp-rev-place">' + esc(r.place) + '</div>' +
                '</div>' +
                '</div>' +
                '<div class="qp-rev-text">&ldquo;' + esc(r.text) + '&rdquo;</div>' +
                '<div class="qp-rev-verified">' +
                
                '</div>' +
                '</div>';
        });
        html += '</div>';

        html += '<a class="qp-rev-more-btn" href="' + esc(googleHref) + '" target="_blank" rel="noopener noreferrer">' +
            '<span class="qp-rev-more-g" aria-hidden="true">' + qpGoogleLogoSvg(14) + '</span>' +
            '<span>Read more reviews on Google</span>' +
            '<i class="fas fa-chevron-right" aria-hidden="true"></i>' +
            '</a>';

        html += '</div></div>';
        return html;
    }

    function buildPreviewMembershipsHtml() {
        var items = [
            {
                img: 'crm/assets/accreditations/YI.png',
                title: 'Young Indians',
                desc: 'Confederation of Indian Industry (CII), Youth Leadership Network'
            },
            {
                img: 'crm/assets/accreditations/BNI_Logo.jpg',
                title: 'BNI Member',
                desc: 'Business Network International, Business Referral Organization'
            },
            {
                img: 'crm/assets/accreditations/FJCCI-Logo.png',
                title: 'FJCCI Member',
                desc: 'Federation of Jharkhand Chamber of Commerce & Industries'
            },
            {
                img: 'crm/assets/accreditations/Tia.png',
                title: 'Tourism India Alliance',
                desc: 'National Travel & Tourism Industry Association'
            }
        ];

        var html = '<div class="qp-sec qp-sec-memberships">';
        html += '<div class="qp-mem-head">' +
            '<div class="qp-mem-heading">Global Accreditations</div>' +
            '<div class="qp-mem-heading-rule" aria-hidden="true"></div>' +
            '</div>';
        html += '<div class="qp-mem-row">';
        items.forEach(function (item) {
            html += '<div class="qp-mem-cell">' +
                '<img class="qp-mem-logo" src="' + esc(absUrl(item.img)) + '" alt="' + esc(item.title) + '" loading="eager" decoding="sync">' +
                '<div class="qp-mem-copy">' +
                '<div class="qp-mem-title">' + esc(item.title) + '</div>' +
                '<div class="qp-mem-desc">' + esc(item.desc) + '</div>' +
                '</div>' +
                '</div>';
        });
        html += '</div></div>';
        return html;
    }

    function buildPreviewTrustStatsHtml() {
        return '';
    }

    function buildPreviewSupportHtml() {
        var phone = String(Q_PREVIEW_META.phone || '+91 9709400140').trim();
        var phoneAlt = String(Q_PREVIEW_META.phone_alt || '+91 9709100140').trim();
        var website = String(Q_PREVIEW_META.website || 'www.multizonetravels.com').trim().replace(/^https?:\/\//i, '');
        var email = String(Q_PREVIEW_META.email || 'info@multizonetravels.com').trim();
        var address = String(Q_PREVIEW_META.address || 'ByPass Road, Dibadih, Ranchi-834002').trim();

        function formatPhone(p) {
            p = String(p || '').replace(/\s+/g, ' ').trim();
            var m = p.match(/^(\+?\d{1,3})\s*(\d{5})\s*(\d{5})$/);
            if (m) {
                return m[1] + ' ' + m[2] + ' ' + m[3];
            }
            m = p.match(/^(\+?\d{1,3})\s*(\d{10})$/);
            if (m) {
                return m[1] + ' ' + m[2].slice(0, 5) + ' ' + m[2].slice(5);
            }
            return p;
        }

        var addressLines = [];
        if (/Dibadih|Dibdih/i.test(address)) {
            addressLines = ['ByPass Road, Dibadih,', 'Ranchi-834002'];
        } else {
            var parts = address.split(/,\s*/);
            if (parts.length >= 2) {
                addressLines = [parts.slice(0, Math.ceil(parts.length / 2)).join(', ') + (parts.length > 2 ? ',' : ''), parts.slice(Math.ceil(parts.length / 2)).join(', ')];
            } else {
                addressLines = [address];
            }
        }

        return '<div class="qp-sec qp-sec-support">' +
            '<div class="qp-support-footer">' +
            '<div class="qp-support-row">' +
            '<div class="qp-support-cell">' +
            '<span class="qp-support-ico is-red" aria-hidden="true"><i class="fas fa-phone-alt"></i></span>' +
            '<div class="qp-support-copy">' +
            '<span>' + esc(formatPhone(phone)) + '</span>' +
            '<span>' + esc(formatPhone(phoneAlt)) + '</span>' +
            '</div>' +
            '</div>' +
            '<div class="qp-support-cell">' +
            '<span class="qp-support-ico is-dark" aria-hidden="true"><i class="fas fa-globe"></i></span>' +
            '<div class="qp-support-copy">' +
            '<span>' + esc(website) + '</span>' +
            '<span>' + esc(email) + '</span>' +
            '</div>' +
            '</div>' +
            '<div class="qp-support-cell" style="margin: 0px 27px 0px 0px;">' +
            '<span class="qp-support-ico is-red" aria-hidden="true"><i class="fas fa-map-marker-alt"></i></span>' +
            '<div class="qp-support-copy">' +
            addressLines.map(function (line) {
                return '<span>' + esc(line) + '</span>';
            }).join('') +
            '</div>' +
            '</div>' +
            '</div>' +
            '<div class="qp-support-bar" aria-hidden="true"></div>' +
            '</div>' +
            '</div>';
    }

    function buildPreviewFooterHtml() {
        return '';
    }

    function qpSectionHead(iconFa, title, slogan) {
        return '<div class="qp-sec-head">' +
            '<div class="qp-sec-head-left">' +
            '<span class="qp-sec-icon"><i class="' + esc(iconFa) + '"></i></span>' +
            '<span class="qp-sec-title">' + esc(title) + '</span>' +
            '<span class="qp-sec-line"></span>' +
            '</div>' +
            (slogan ? '<div class="qp-sec-slogan">' + esc(slogan) + '</div>' : '') +
            '</div>';
    }

    function qpInfoCell(label, valueHtml, extraClass) {
        return '<div class="qp-info-cell' + (extraClass ? (' ' + extraClass) : '') + '">' +
            '<span class="qp-info-label">' + esc(label) + '</span>' +
            '<div class="qp-info-value">' + valueHtml + '</div>' +
            '</div>';
    }

    function inferItineraryPills(day) {
        var overnight = String((day && (day.overnight || day.overnight_stay)) || '').trim();
        var mealVal = String((day && (day.meal || day.meals)) || '').trim();
        var text = ((day && day.title) || '') + ' ' + String((day && day.description) || '').replace(/<[^>]*>/g, ' ');
        text = text.toLowerCase();
        var pills = [];
        if (overnight || /overnight|night stay|stay overnight|hotel stay|check[- ]?in/.test(text)) {
            pills.push({ cls: 'qp-pill-overnight', icon: 'fas fa-moon', label: overnight ? ('Overnight · ' + overnight) : 'Overnight' });
        }
        var meals = [];
        if (mealVal) {
            meals.push(mealVal);
        } else {
            if (/breakfast|\bbb\b|\bcp\b/.test(text)) meals.push('Breakfast');
            if (/lunch/.test(text)) meals.push('Lunch');
            if (/dinner/.test(text)) meals.push('Dinner');
            if (!meals.length && /\b(map|ap|ai)\b|meal plan|meals? included/.test(text)) {
                meals.push('Meals');
            }
        }
        if (meals.length) {
            pills.push({ cls: 'qp-pill-meal', icon: 'fas fa-utensils', label: meals.join(' · ') });
        }
        return pills;
    }

    function qpSocialClass(type) {
        type = String(type || '').toLowerCase();
        if (type === 'facebook') return 'fb';
        if (type === 'twitter' || type === 'x') return 'tw';
        if (type === 'linkedin') return 'li';
        if (type === 'instagram') return 'ig';
        if (type === 'youtube') return 'yt';
        if (type === 'google' || type === 'googleplus' || type === 'google-plus') return 'gp';
        return 'web';
    }

    function qpFormatHotelStayPill(nights, city) {
        var n = parseInt(nights, 10);
        if (isNaN(n) || n < 0) {
            n = 0;
        }
        var cityName = String(city || '').trim();
        if (!cityName) {
            return '';
        }
        var unit = n === 1 ? 'Nt' : 'Nts';
        var num = String(n).padStart(2, '0');
        return num + ' ' + unit + ' ' + cityName;
    }

    function buildPreviewHotelRoutePillsHtml(hotelsData, activeOptionId) {
        hotelsData = hotelsData || { categories: [] };
        var cats = hotelsData.categories || [];
        var hotels = [];
        var activeId = String(activeOptionId || hotelsData.active_category_id || '');
        var activeCat = null;
        cats.forEach(function (cat) {
            if (!activeCat && String(cat.id) === activeId && (cat.hotels || []).length) {
                activeCat = cat;
            }
        });
        if (!activeCat) {
            cats.forEach(function (cat) {
                if (!activeCat && (cat.hotels || []).length) {
                    activeCat = cat;
                }
            });
        }
        if (activeCat) {
            hotels = activeCat.hotels || [];
        }
        var pills = [];
        hotels.forEach(function (h) {
            var d = normalizeHotelData(h);
            var label = qpFormatHotelStayPill(d.nights, d.city);
            if (label) {
                pills.push(label);
            }
        });
        if (!pills.length) {
            return '';
        }
        var html = '<div class="qp-route-pills">';
        pills.forEach(function (label, i) {
            if (i > 0) {
                html += '<span class="qp-route-arrow" aria-hidden="true">→</span>';
            }
            html += '<span class="qp-route-pill">' + esc(label) + '</span>';
        });
        html += '</div>';
        return html;
    }

    function buildPreviewHtml(p) {
        var flights = JSON.parse(p.flights_json || '[]');
        var hotelsRaw = JSON.parse(p.hotels_json || '[]');
        var hotelsData = normalizeHotelsPrefill(hotelsRaw);
        var itinerary = JSON.parse(p.itinerary_json || '[]');
        var nights = parseInt(p.no_of_nights, 10);
        if (isNaN(nights) || nights < 0) nights = 0;
        var days = nights + 1;
        var adults = parseInt(p.no_of_adults, 10);
        if (isNaN(adults) || adults < 1) adults = 1;
        var children = parseInt(p.no_of_children, 10);
        if (isNaN(children) || children < 0) children = 0;
        var infants = parseInt(p.no_of_infants, 10);
        if (isNaN(infants) || infants < 0) infants = 0;
        var destination = previewVal(p.destination, 'Destination');
        var destTitle = qpFormatDestTitle(destination);
        var logoUrl = absUrl(Q_PREVIEW_META.logo || 'img/MZ_LOGO_1.jpeg');
        var trustUrl = absUrl(Q_PREVIEW_META.trust_badge || 'img/19-years-of-trust.png');
        var todayLong = formatPreviewLongDate(new Date().toISOString().slice(0, 10));
        var paxChildren = children > 0 ? String(children) : '0';
        var paxInfants = infants > 0 ? String(infants) : '0';
        var nightsLabel = nights + ' Nights / ' + days + ' Days';
        var refNoLabel = 'REF: ' + previewRefNo(p);

        var html = '';

        /* —— 1. Header —— */
        html += '<div class="qp-doc-head q-preview-head">';
        html += '<div class="qp-doc-head-top">';
        html += '<div class="qp-logo q-preview-logo"><img src="' + esc(logoUrl) + '" alt="Multi Zone Travels"></div>';
        html += '<div class="qp-title-block q-preview-title-block">';
        html += '<div class="qp-header-text">' +
            previewEditable(
                String(p.header_text || '').trim(),
                'header_text',
                { cls: 'q-preview-header-text', placeholder: 'Add heading text' }
            ) +
            '</div>';
        html += '<h1>' +
            previewEditable(destTitle, 'destination', { cls: 'q-preview-dest-title qp-dest-red' }) +
            '</h1>';
        html += '<div class="qp-duration-wrap">' +
            '<span class="qp-duration-line"></span>' +
            '<div class="qp-duration q-preview-duration">' +
            previewEditable(nightsLabel, 'no_of_nights', { type: 'nights_label', placeholder: '0 Nights / 1 Days' }) +
            '</div>' +
            '<span class="qp-duration-line"></span>' +
            '</div>';
        html += '<div class="qp-meta-row q-preview-ref-block">' +
            '<span class="qp-meta-value ref">' + esc(refNoLabel) + '</span>' +
            '<span class="qp-meta-sep" aria-hidden="true"></span>' +
            '<span class="qp-meta-value">' + esc(todayLong) + '</span>' +
            '</div>';
        html += '</div>';
        html += '<div class="qp-trust q-preview-trust">' +
            '<img class="qp-trust-img" src="' + esc(trustUrl) + '" alt="19 Years of Trust">' +
            '</div>';
        html += '</div>';
        html += buildPreviewHotelRoutePillsHtml(hotelsData, String(p.active_option_id || hotelsData.active_category_id || ''));
        html += '</div>';

        /* —— 2. Guest Information —— */
        html += '<div class="qp-sec">';
        html += qpSectionHead('fas fa-user', 'Guest Information', 'TRAVEL MORE • EXPLORE BEYOND');
        html += '<div class="qp-info-card qp-cols-3">';
        html += qpInfoCell('Guest Name', previewEditable(previewVal(p.guest_name), 'guest_name', { cls: 'q-preview-cell-edit' }));
        html += qpInfoCell('Mobile Number', previewEditable(previewVal(p.mobile_no), 'mobile_no', { cls: 'q-preview-cell-edit' }));
        html += qpInfoCell('Email Address', previewEditable(previewVal(p.email), 'email', { cls: 'q-preview-cell-edit' }));
        html += '</div></div>';

        /* —— 3. Travel Details —— */
        html += '<div class="qp-sec">';
        html += qpSectionHead('fas fa-map-marker-alt', 'Travel Details', 'DISCOVER • EXPERIENCE • BELONG');
        html += '<div class="qp-info-card qp-cols-6 qp-travel-details">';
        html += qpInfoCell('Destination', previewEditable(destination.toUpperCase(), 'destination', { cls: 'q-preview-cell-edit' }), 'qp-cell-wide');
        html += qpInfoCell('No Of Nights', previewEditable(nightsLabel, 'no_of_nights', { type: 'nights_label', cls: 'q-preview-cell-edit' }), 'qp-cell-grow');
        html += qpInfoCell('Tentative Date', previewEditable(formatPreviewSlashDate(p.tentative_date), 'tentative_date', { type: 'date', cls: 'q-preview-cell-edit' }), 'qp-cell-date');
        html += qpInfoCell('Adults', previewEditable(String(adults), 'no_of_adults', { type: 'int', cls: 'q-preview-cell-edit' }), 'qp-cell-narrow');
        html += qpInfoCell('Children', previewEditable(paxChildren, 'no_of_children', { type: 'int', cls: 'q-preview-cell-edit' }), 'qp-cell-narrow');
        html += qpInfoCell('Infants', previewEditable(paxInfants, 'no_of_infants', { type: 'int', cls: 'q-preview-cell-edit' }), 'qp-cell-narrow');
        html += '</div></div>';

        /* —— 4. Flight Details —— */
        if (flights.length) {
            html += '<div class="qp-sec qp-sec-flights">';
            html += qpFlightSectionHead();
            html += buildPreviewFlightCardsHtml(flights);
            html += '</div>';
        }

        var pricingOptions = Array.isArray(p.pricing_options) ? p.pricing_options : [];
        if (!pricingOptions.length && p.cost_sheet_json) {
            try {
                var csPrev = typeof p.cost_sheet_json === 'string' ? JSON.parse(p.cost_sheet_json) : p.cost_sheet_json;
                if (csPrev && Array.isArray(csPrev.options)) {
                    pricingOptions = csPrev.options;
                }
            } catch (e) { /* ignore */ }
        }
        var activeOptionId = String(p.active_option_id || hotelsData.active_category_id || '');
        var multiHotelOptions = hotelsData.categories.length > 1;

        function findPricingOptionForCategory(cat, catIdx) {
            if (!cat) return null;
            var byId = pricingOptions.find(function (o) {
                return String(o.category_id || o.id || '') === String(cat.id);
            });
            if (byId) return byId;
            if (pricingOptions[catIdx]) return pricingOptions[catIdx];
            return null;
        }

        function optionHasTourCost(opt) {
            if (!opt) return false;
            var ppa = parseFloat(opt.price_per_adult);
            var qt = parseFloat(String(opt.quotation_total || '').replace(/,/g, ''));
            var pkg = parseFloat(String(opt.package_total || '').replace(/,/g, ''));
            return (ppa > 0) || (qt > 0) || (pkg > 0);
        }

        function qpTourCostRowHtml(iconHtml, particularHtml, amountHtml, rowClass) {
            return '<div class="qp-tc-row' + (rowClass ? (' ' + rowClass) : '') + '">' +
                '<div class="qp-tc-row-left">' +
                '<span class="qp-tc-row-ico" aria-hidden="true">' + iconHtml + '</span>' +
                '<span class="qp-tc-row-label">' + particularHtml + '</span>' +
                '</div>' +
                '<div class="qp-tc-row-amt">' + amountHtml + '</div>' +
                '</div>';
        }

        function qpTourCostNotesCardHtml() {
            var notes = [
                'Rates subject to availability.',
                'Valid at quotation time only.',
                'Final rates to be re-checked on confirmation.',
                'Confirm early to secure booking.'
            ];
            var list = notes.map(function (text, i) {
                return '<li class="qp-notes-item">' +
                    '<span class="qp-notes-num" aria-hidden="true">' + (i + 1) + '</span>' +
                    '<span class="qp-notes-text">' + esc(text) + '</span>' +
                    '</li>';
            }).join('');
            return '<div class="qp-notes-card">' +
                '<div class="qp-notes-hd">' +
                '<span class="qp-notes-hd-ico" aria-hidden="true"><i class="fas fa-clipboard-list"></i></span>' +
                '<span class="qp-notes-hd-divider" aria-hidden="true"></span>' +
                '<div class="qp-notes-hd-text">' +
                '<h3 class="qp-notes-title">Notes</h3>' +
                '<div class="qp-notes-sub">IMPORTANT INFORMATION</div>' +
                '</div></div>' +
                '<ul class="qp-notes-list">' + list + '</ul>' +
                '</div>';
        }

        function wrapTourCostBlock(rowsHtml, grandHtml) {
            var out = '<div class="qp-cost-notes-row">';
            out += '<div class="qp-tour-card">';
            out += '<div class="qp-tour-hd">' +
                '<div class="qp-tour-hd-left">' +
                '<span class="qp-tour-hd-ico" aria-hidden="true">₹</span>' +
                '<span class="qp-tour-hd-divider" aria-hidden="true"></span>' +
                '<div class="qp-tour-hd-text">' +
                '<h3 class="qp-tour-title">Tour Cost</h3>' +
                '<div class="qp-tour-sub"></div>' +
                '</div></div>' +
                '<div class="qp-tour-tagline">TRAVEL <span></span> EXPLORE <span></span> CREATE MEMORIES</div>' +
                '</div>';
            out += '<div class="qp-tc-thead"><span>PARTICULARS</span><span>AMOUNT (INR)</span></div>';
            out += '<div class="qp-tc-body">' + rowsHtml + '</div>';
            out += grandHtml;
            out += '</div>';
            out += qpTourCostNotesCardHtml();
            out += '</div>';
            return out;
        }

        function qpTourGrandHtml(amountHtml, inclusiveGst) {
            return '<div class="qp-tc-grand">' +
                '<div class="qp-tc-grand-left">' +
                '<div class="qp-tc-grand-label">Grand Total</div>' +
                (inclusiveGst ? '' : '<div class="qp-tc-grand-sub">TOTAL AMOUNT</div>') +
                '</div>' +
                '<span class="qp-tc-grand-divider" aria-hidden="true"></span>' +
                '<strong class="qp-tc-grand-amt">' + amountHtml + '</strong>' +
                '</div>';
        }

        function buildPreviewTourCostTable(opt, opts) {
            opts = opts || {};
            var editable = !!opts.editable;
            var tourCost = null;
            if (opt && opt.tour_cost && typeof opt.tour_cost === 'object' && parseFloat(opt.tour_cost.grand_total) > 0) {
                tourCost = opt.tour_cost;
            } else {
                try {
                    var csFull = typeof p.cost_sheet_json === 'string' ? JSON.parse(p.cost_sheet_json || '{}') : (p.cost_sheet || {});
                    if (csFull && csFull.tour_cost) tourCost = csFull.tour_cost;
                } catch (e) { /* ignore */ }
            }

            if (tourCost && parseFloat(tourCost.grand_total) > 0) {
                var rowsTc = '';
                var adultRate = parseFloat(tourCost.per_person != null ? tourCost.per_person : tourCost.adult_rate) || 0;
                var adultQty = parseInt(tourCost.adults, 10) || adults;
                var adultAmt = parseFloat(tourCost.adult_amount);
                if (isNaN(adultAmt)) adultAmt = adultRate * adultQty;
                if (adultRate > 0 || adultAmt > 0) {
                    rowsTc += qpTourCostRowHtml(
                        '<i class="fas fa-users"></i>',
                        'INR ' + esc(money(adultRate)) + ' × ' + esc(adultQty) + ' Adults',
                        esc(money(adultAmt))
                    );
                }
                var childAmounts = Array.isArray(tourCost.child_amounts) ? tourCost.child_amounts : null;
                var childRates = tourCost.child_rates || [];
                var childAges = Array.isArray(tourCost.children_ages) ? tourCost.children_ages : [];
                var childQtysPrev = Array.isArray(tourCost.child_qtys) ? tourCost.child_qtys : null;
                var childRowCount = childQtysPrev && childQtysPrev.length
                    ? childQtysPrev.length
                    : (childAges.length || (childAmounts ? childAmounts.length : childRates.length));
                var ci;
                for (ci = 0; ci < childRowCount; ci++) {
                    var cQty = childQtysPrev && childQtysPrev[ci] != null
                        ? Math.max(1, parseInt(childQtysPrev[ci], 10) || 1)
                        : 1;
                    var cAmt = childAmounts && childAmounts[ci] != null
                        ? parseFloat(childAmounts[ci])
                        : parseFloat(childRates[ci]);
                    if (isNaN(cAmt)) cAmt = adultRate * cQty;
                    var ageNum = parseInt(childAges[ci], 10);
                    var childLabel = (!isNaN(ageNum) && ageNum > 0)
                        ? ('Child – ' + ageNum + ' Yrs')
                        : ('Child – Yrs');
                    rowsTc += qpTourCostRowHtml(
                        '<i class="far fa-user"></i>',
                        'INR ' + esc(money(adultRate > 0 ? adultRate : (cQty > 0 ? (cAmt / cQty) : cAmt))) + ' × ' + esc(cQty) + ' ' + esc(childLabel),
                        esc(money(cAmt))
                    );
                }
                var showGst = !parseInt(tourCost.hide_gst, 10) && parseFloat(tourCost.gst_amount) > 0;
                if (showGst) {
                    rowsTc += qpTourCostRowHtml(
                        '<i class="fas fa-file-invoice-dollar"></i>',
                        'GST @ ' + esc(String(tourCost.gst_percent || 5)) + '%',
                        esc(money(tourCost.gst_amount)),
                        'is-gst'
                    );
                }
                var showTcs = !parseInt(tourCost.hide_tcs, 10) && parseFloat(tourCost.tcs_amount) > 0;
                if (showTcs) {
                    rowsTc += qpTourCostRowHtml(
                        '<i class="fas fa-file-invoice-dollar"></i>',
                        'TCS @ ' + esc(String(tourCost.tcs_percent != null ? tourCost.tcs_percent : 2)) + '%',
                        esc(money(tourCost.tcs_amount)),
                        'is-gst'
                    );
                }
                return wrapTourCostBlock(rowsTc, qpTourGrandHtml(esc(money(tourCost.grand_total)), showGst || showTcs));
            }

            var ppa = parseFloat(opt && opt.price_per_adult);
            var qt = parseFloat(String((opt && opt.quotation_total) || '').replace(/,/g, ''));
            var pkg = parseFloat(String((opt && opt.package_total) || '').replace(/,/g, ''));
            if (isNaN(ppa)) ppa = 0;
            if (isNaN(qt)) qt = 0;
            if (isNaN(pkg)) pkg = 0;
            if (!(ppa > 0 || qt > 0 || pkg > 0)) {
                return '';
            }
            var packageTotal = pkg > 0 ? pkg : (qt > 0 ? qt : (ppa * adults));
            var childCountFb = parseInt(p.no_of_children, 10) || 0;
            var totalTravelers = Math.max(1, adults + childCountFb);
            var perPerson = Math.round((packageTotal / totalTravelers) * 100) / 100;
            var rows = '';
            rows += qpTourCostRowHtml(
                '<i class="fas fa-users"></i>',
                'INR ' + (editable ? previewEditable(money(perPerson), 'price_per_adult', { type: 'money' }) : esc(money(perPerson))) +
                    ' × ' + esc(adults) + ' Adults',
                esc(money(Math.round(perPerson * adults * 100) / 100))
            );
            var agesFb = Array.isArray(p.children_ages) ? p.children_ages : [];
            var cfi;
            for (cfi = 0; cfi < childCountFb; cfi++) {
                var ageFb = parseInt(agesFb[cfi], 10);
                var lblFb = (!isNaN(ageFb) && ageFb > 0) ? ('Child – Age ' + ageFb) : 'Child – Age —';
                rows += qpTourCostRowHtml(
                    '<i class="far fa-user"></i>',
                    'INR ' + esc(money(perPerson)) + ' × 1 ' + esc(lblFb),
                    esc(money(perPerson))
                );
            }
            var totalPart = editable
                ? previewEditable(money(packageTotal), 'quotation_total', { type: 'money' })
                : esc(money(qt > 0 ? qt : packageTotal));
            return wrapTourCostBlock(rows, qpTourGrandHtml(totalPart, false));
        }

        /* —— 5. Hotel Details —— */
        var hotelCatsWithRows = [];
        hotelsData.categories.forEach(function (cat, idx) {
            if ((cat.hotels || []).length) {
                hotelCatsWithRows.push({ cat: cat, idx: idx });
            }
        });
        if (hotelCatsWithRows.length) {
            html += '<div class="qp-sec qp-sec-hotels' + (multiHotelOptions ? ' has-multi-options' : '') + '">';
            html += qpHotelSectionHead();
            hotelCatsWithRows.forEach(function (item, viewIdx) {
                var cat = item.cat;
                var idx = item.idx;
                var wrapMulti = multiHotelOptions;
                if (wrapMulti) {
                    html += '<div class="qp-hotel-option-block qp-hotel-option-tone-' + (viewIdx % 3) + '">';
                }
                html += qpHotelOptionHeadingHtml(cat, idx, multiHotelOptions);
                html += buildPreviewHotelCardsHtml(cat.hotels || [], idx);
                // Per-option meal plan (from that option's Hotel Details only).
                html += buildPreviewMealPlanLegendHtml(cat.hotels || []);

                if (multiHotelOptions) {
                    var optForCat = findPricingOptionForCategory(cat, idx);
                    if (optionHasTourCost(optForCat)) {
                        var isActiveOpt = activeOptionId
                            ? String(optForCat.category_id || optForCat.id || cat.id) === activeOptionId
                            : String(cat.id) === String(hotelsData.active_category_id);
                        html += buildPreviewTourCostTable(optForCat, {
                            editable: isActiveOpt,
                            showGst: true
                        });
                    }
                }
                if (wrapMulti) {
                    html += '</div>';
                }
            });
            html += '</div>';
        }

        /* —— 5b. Tour Cost (directly after Hotel Details) —— */
        if (!multiHotelOptions) {
            var pricePerAdult = parseFloat(p.price_per_adult);
            var quotationTotal = parseFloat(String(p.quotation_total || '').replace(/,/g, ''));
            var packageTotal = parseFloat(String(p.package_total || '').replace(/,/g, ''));
            if (isNaN(pricePerAdult)) pricePerAdult = 0;
            if (isNaN(quotationTotal)) quotationTotal = 0;
            if (isNaN(packageTotal)) packageTotal = 0;

            var singleOpt = pricingOptions[0] || {
                price_per_adult: pricePerAdult,
                quotation_total: quotationTotal,
                package_total: packageTotal
            };
            if (!optionHasTourCost(singleOpt) && (pricePerAdult > 0 || quotationTotal > 0 || packageTotal > 0)) {
                singleOpt = {
                    price_per_adult: pricePerAdult,
                    quotation_total: quotationTotal,
                    package_total: packageTotal
                };
            }
            if (optionHasTourCost(singleOpt) || pricePerAdult > 0 || quotationTotal > 0 || packageTotal > 0) {
                html += buildPreviewTourCostTable({
                    price_per_adult: parseFloat(singleOpt.price_per_adult) > 0 ? singleOpt.price_per_adult : pricePerAdult,
                    quotation_total: singleOpt.quotation_total || quotationTotal,
                    package_total: singleOpt.package_total || packageTotal
                }, {
                    editable: true,
                    showGst: true
                });
            }
        }

        /* —— 6. Day Wise Itinerary —— */
        if (!parseInt(p.without_itinerary, 10)) {
            var itineraryHtml = '';
            itinerary.forEach(function (day, di) {
                var dayTitle = day && day.title ? String(day.title).trim() : '';
                var descHtml = stripDayMetaFromDescription((day && day.description) || '');
                var dayDesc = String(descHtml || '').replace(/<[^>]*>/g, '').trim();
                var overnightPreview = String((day && (day.overnight || day.overnight_stay)) || '').trim();
                var mealPreview = String((day && (day.meal || day.meals || day.meal_plan)) || '').trim();
                if (!dayTitle && !dayDesc && !overnightPreview && !mealPreview) {
                    return;
                }
                var dateLabel = qpItinDateLabel(p.tentative_date, di);
                var dayImage = qpExtractDayImage(day);

                itineraryHtml += '<div class="q-preview-day qp-day">';
                itineraryHtml += '<div class="q-preview-day-head qp-day-head">';
                itineraryHtml += '<span class="qp-day-badge">DAY ' + (di + 1) + '</span>';
                if (dateLabel) {
                    itineraryHtml += '<span class="qp-day-sep" aria-hidden="true"></span>';
                    itineraryHtml += '<span class="qp-day-meta"><i class="far fa-calendar-alt" aria-hidden="true"></i>' +
                        '<span>' + esc(dateLabel) + '</span></span>';
                }
                itineraryHtml += '<span class="qp-day-sep" aria-hidden="true"></span>';
                itineraryHtml += '<div class="qp-day-title"><i class="fas fa-map-marker-alt" aria-hidden="true"></i>' +
                    previewEditable(previewVal(day.title, ''), 'itinerary.' + di + '.title', {
                        placeholder: 'Day title',
                        cls: 'q-preview-cell-edit qp-day-title-edit'
                    }) + '</div>';
                itineraryHtml += '</div>';

                itineraryHtml += '<div class="q-preview-day-body qp-day-body">';
                itineraryHtml += '<div class="qp-day-main' + (dayImage ? ' has-photo' : '') + '">';
                itineraryHtml += '<div class="qp-day-content">';
                itineraryHtml += previewEditable(descHtml, 'itinerary.' + di + '.description', {
                    type: 'html',
                    multiline: true,
                    cls: 'q-preview-rich qp-day-desc'
                });
                itineraryHtml += qpItinPillsHtml(day);
                itineraryHtml += '</div>';
                if (dayImage) {
                    itineraryHtml += '<div class="qp-day-photo">' +
                        '<img src="' + esc(dayImage) + '" alt="' + esc(dayTitle || ('Day ' + (di + 1))) + '">' +
                        '</div>';
                }
                itineraryHtml += '</div></div></div>';
            });
            if (itineraryHtml) {
                html += '<div class="qp-sec qp-sec-itinerary">';
                html += qpItinSectionHead();
                html += itineraryHtml;
                html += '</div>';
                var tourEndDest = String(destTitle || destination || '').trim().toUpperCase();
                if (!tourEndDest || tourEndDest === 'DESTINATION') {
                    tourEndDest = 'YOUR JOURNEY';
                }
                html += '<div class="qp-sec qp-sec-tour-end">' +
                    '<div class="qp-tour-end-banner" role="note">' +
                    '<span class="qp-tour-end-text">A JOURNEY TO REMEMBER, MEMORIES TO CHERISH – ' +
                    esc(tourEndDest) + '! ❤️</span>' +
                    '</div></div>';
            }
        }

        /* —— 7. Inclusions —— */
        if (previewHasHtmlContent(p.inclusion)) {
            html += '<div class="qp-sec qp-sec-incl">';
            html += '<div class="qp-incl-card">';
            html += '<div class="qp-incl-head">' +
                '<div class="qp-incl-head-copy">' +
                '<div class="qp-incl-title">Inclusions</div>' +
                '<div class="qp-incl-sub">What\'s included in your journey</div>' +
                '</div>' +
                '<div class="qp-incl-slogan">' +
                '<span>Journeys</span>' +
                '<span>That Create</span>' +
                '<span>Lasting Memories</span>' +
                '</div>' +
                '</div>';
            html += '<div class="qp-incl-body">';
            html += previewEditable(p.inclusion || '', 'inclusion', {
                type: 'html',
                multiline: true,
                cls: 'q-preview-rich qp-incl-edit'
            });
            html += '</div></div></div>';
        }

        /* —— 8. Exclusions (directly after inclusions) —— */
        if (previewHasHtmlContent(p.exclusion)) {
            html += '<div class="qp-sec qp-sec-excl">';
            html += '<div class="qp-terms-card">';
            html += '<div class="qp-terms-head">' +
                '<span class="qp-terms-vbar" aria-hidden="true"></span>' +
                '<span class="qp-terms-icon" aria-hidden="true"><i class="fas fa-ban"></i></span>' +
                '<div class="qp-terms-head-copy">' +
                '<div class="qp-terms-title">Exclusions</div>' +
                '<div class="qp-terms-sub">What is not included in your journey</div>' +
                '</div>' +
                '</div>';
            html += '<div class="qp-terms-body">';
            html += previewEditable(qpFormatTermsChecklistHtml(p.exclusion || ''), 'exclusion', {
                type: 'html',
                multiline: true,
                cls: 'q-preview-rich qp-terms-rich qp-excl-edit'
            });
            html += '</div></div></div>';
        }

        /* —— 9. Terms —— */
        var policyBlocks = [
            { key: 'payment_policy', title: 'Payment Policy', html: p.payment_policy },
            { key: 'cancellation_policy', title: 'Cancellation Policy', html: p.cancellation_policy },
            { key: 'terms_conditions', title: 'Terms & Conditions', html: p.terms_conditions },
            { key: 'other_details', title: 'Other Details', html: p.other_details }
        ];
        var visiblePolicies = [];
        policyBlocks.forEach(function (b) {
            if (previewHasHtmlContent(b.html)) {
                visiblePolicies.push(b);
            }
        });
        if (visiblePolicies.length) {
            var multiPolicies = visiblePolicies.length > 1;
            var termsMoreHref = '';
            var site = String(Q_PREVIEW_META.website || 'www.multizonetravels.com').trim();
            if (site) {
                termsMoreHref = /^(https?:)?\/\//i.test(site) ? site : ('https://' + site.replace(/^\/+/, ''));
            }
            var policyHtml = '';
            visiblePolicies.forEach(function (b) {
                policyHtml += '<div class="q-preview-policy-block qp-policy-block">';
                if (multiPolicies) {
                    policyHtml += '<div class="q-preview-policy-title qp-policy-title">' + esc(b.title) + '</div>';
                }
                policyHtml += previewEditable(qpFormatTermsChecklistHtml(b.html || ''), b.key, {
                    type: 'html',
                    multiline: true,
                    cls: 'q-preview-rich qp-terms-rich'
                });
                policyHtml += '</div>';
            });

            html += '<div class="qp-sec qp-sec-terms">';
            html += '<div class="qp-terms-card">';
            html += '<div class="qp-terms-head">' +
                '<span class="qp-terms-vbar" aria-hidden="true"></span>' +
                '<span class="qp-terms-icon" aria-hidden="true"><i class="fas fa-file-alt"></i></span>' +
                '<div class="qp-terms-head-copy">' +
                '<div class="qp-terms-title">QUOTATION TERMS &amp; CONDITIONS</div>' +
                '<div class="qp-terms-sub">PLEASE READ CAREFULLY BEFORE CONFIRMING YOUR BOOKING</div>' +
                '</div>' +
                '</div>';
            html += '<div class="qp-terms-body">' + policyHtml + '</div>';
            if (termsMoreHref) {
                html += '<div class="qp-terms-foot">' +
                    '<a class="qp-terms-more" href="' + esc(termsMoreHref) + '" target="_blank" rel="noopener noreferrer">' +
                    '<span class="qp-terms-more-label">For more details click </span>' +
                    '<strong class="qp-terms-more-here">here</strong>' +
                    '<i class="fas fa-external-link-alt" aria-hidden="true"></i>' +
                    '</a>' +
                    '</div>';
            }
            html += '</div></div>';
        }

        /* —— Last print page: Journey + Reviews + Memberships + Footer —— */
        html += '<div class="qp-print-last-page">';
        html += '<div class="qp-last-main"><div class="qp-last-main-inner">';
        html += buildPreviewAccreditationsHtml();
        html += buildPreviewReviewsHtml();
        html += '</div></div>';
        html += '<div class="qp-last-foot"><div class="qp-last-foot-inner">';
        html += buildPreviewMembershipsHtml();
        html += buildPreviewSupportHtml();
        html += '</div></div>';
        html += '</div>';

        return html;
    }


    window.qGetQuotationPreviewHtml = function () {
        try {
            return buildPreviewHtml(collectPayload());
        } catch (err) {
            return '';
        }
    };

    function openQuotationPreview() {
        var p;
        try {
            p = collectPayload();
        } catch (err) {
            alert('Could not prepare preview. ' + (err && err.message ? err.message : ''));
            return;
        }
        $('#qPreviewPrintArea').html(buildPreviewHtml(p));
        setPreviewDirty(false);
        $('#qPreviewModal').modal('show');
    }

    function flushPreviewActiveEdit() {
        var $active = $('#qPreviewPrintArea .q-preview-editable:focus');
        if ($active.length) {
            $active.blur();
        }
    }

    function initPreviewInlineEditing() {
        $(document).on('focus', '#qPreviewPrintArea .q-preview-editable', function () {
            previewEditOrig = readPreviewEditableValue($(this));
            $(this).addClass('is-editing');
            var text = ($(this).text() || '').trim();
            if (text === '—' || text === '-' || text === '–') {
                try {
                    var range = document.createRange();
                    range.selectNodeContents(this);
                    var sel = window.getSelection();
                    sel.removeAllRanges();
                    sel.addRange(range);
                } catch (e) { /* ignore */ }
            }
        });

        $(document).on('input', '#qPreviewPrintArea .q-preview-editable', function () {
            var $el = $(this);
            var current = readPreviewEditableValue($el);
            if (current !== previewEditOrig) {
                setPreviewDirty(true);
            }
            var path = String($el.attr('data-q-edit') || '');
            if (/^hotel\.\d+\.\d+\.(city|nights)$/.test(path)) {
                clearTimeout(previewHotelPillTimer);
                previewHotelPillTimer = window.setTimeout(function () {
                    applyPreviewEdit($el);
                    refreshPreviewHotelRoutePills();
                }, 120);
            }
        });

        $(document).on('blur', '#qPreviewPrintArea .q-preview-editable', function () {
            var $el = $(this);
            $el.removeClass('is-editing');
            var current = readPreviewEditableValue($el);
            applyPreviewEdit($el);
            if (current !== previewEditOrig) {
                setPreviewDirty(true);
            }
        });

        $(document).on('click', '#qPreviewPrintArea td, #qPreviewPrintArea .qp-info-cell, #qPreviewPrintArea .q-preview-day-head, #qPreviewPrintArea .qp-day-head, #qPreviewPrintArea .q-preview-day-body, #qPreviewPrintArea .qp-day-body, #qPreviewPrintArea .q-preview-policy-block, #qPreviewPrintArea .qp-policy-block, #qPreviewPrintArea .q-preview-rich', function (e) {
            var $target = $(e.target);
            if ($target.closest('.q-preview-editable').length) return;
            var $edit = $(this).find('.q-preview-editable').first();
            if ($edit.length) {
                e.preventDefault();
                $edit.focus();
            }
        });

        $(document).on('keydown', '#qPreviewPrintArea .q-preview-editable', function (e) {
            var $el = $(this);
            var multiline = $el.attr('data-q-multiline') === '1' || ($el.attr('data-q-type') || '') === 'html';
            if (e.key === 'Escape') {
                e.preventDefault();
                if (($el.attr('data-q-type') || '') === 'html') {
                    $el.html(previewEditOrig);
                } else {
                    $el.text(previewEditOrig || '—');
                }
                $el.blur();
                return;
            }
            if (e.key === 'Enter' && !multiline) {
                e.preventDefault();
                $el.blur();
            }
        });
    }

    /* ------------------------------------------------------------------ */
    /* Lead lookup (guest name / mobile / email)                           */
    /* ------------------------------------------------------------------ */
    var leadLookupTimer = null;
    var leadLookupSeq = 0;
    var leadLookupCache = {};

    function hideAllLeadMenus() {
        $('.js-q-lead-menu').hide().empty();
    }

    function renderLeadMenu($menu, items, query) {
        $menu.empty();
        if (!items || !items.length) {
            $menu.append('<div class="q-lead-empty">No leads found' + (query ? ' for "' + esc(query) + '"' : '') + '</div>');
        } else {
            items.forEach(function (item) {
                var $btn = $('<button type="button" class="q-lead-item"></button>');
                $btn.append($('<span class="q-lead-item-title"></span>').text(item.label || item.guest_name || 'Lead'));
                if (item.sub_label) {
                    $btn.append($('<span class="q-lead-item-meta"></span>').text(item.sub_label));
                }
                $btn.data('lead', item);
                $menu.append($btn);
            });
        }
        $menu.show();
    }

    function searchLeadsForQuotation(query, callback) {
        var q = (query || '').trim();
        if (q.length < 2) {
            callback([]);
            return;
        }
        if (leadLookupCache[q]) {
            callback(leadLookupCache[q]);
            return;
        }
        var seq = ++leadLookupSeq;
        $.getJSON('crm/ajax/search_leads_for_quotation.php', { q: q, limit: 10 })
            .done(function (res) {
                if (seq !== leadLookupSeq) return;
                var items = (res && res.success && Array.isArray(res.data)) ? res.data : [];
                leadLookupCache[q] = items;
                callback(items);
            })
            .fail(function () {
                if (seq !== leadLookupSeq) return;
                callback([]);
            });
    }

    function applyLeadSuggestion(lead) {
        if (!lead) return;
        if (lead.lead_id) {
            $('#q_lead_id').val(lead.lead_id);
        }
        $('[name=guest_name]').val(lead.guest_name || '');
        $('[name=mobile_no]').val(lead.mobile_no || '');
        $('[name=email]').val(lead.email || '');
        if (lead.reference_name) {
            $('[name=reference_name]').val(lead.reference_name);
        }
        if (lead.destination) {
            $('[name=destination]').val(lead.destination);
        }
        if (lead.tentative_date) {
            setDateInputValue($('#q_tentative_date'), lead.tentative_date);
        }
        if (lead.no_of_nights != null && lead.no_of_nights !== '') {
            $('#q_nights').val(parseInt(lead.no_of_nights, 10) || 0);
        }
        if (lead.no_of_adults != null && lead.no_of_adults !== '') {
            $('#q_adults').val(Math.max(1, parseInt(lead.no_of_adults, 10) || 1));
        }
        if (lead.no_of_children != null && lead.no_of_children !== '') {
            $('#q_children').val(Math.max(0, parseInt(lead.no_of_children, 10) || 0));
        }
        if (lead.no_of_infants != null && lead.no_of_infants !== '') {
            $('#q_infants').val(Math.max(0, parseInt(lead.no_of_infants, 10) || 0));
        }
        if (Array.isArray(lead.children_ages)) {
            writeChildrenAges(lead.children_ages);
        }
        suspendItineraryRebuild();
        rebuildItinerary();
        resumeItineraryRebuild();
        recalcCosts();
    }

    function initLeadLookup() {
        $(document).on('input', '.js-q-lead-lookup', function () {
            var $input = $(this);
            var $menu = $input.closest('.q-lead-combobox').find('.js-q-lead-menu');
            var query = ($input.val() || '').trim();

            hideAllLeadMenus();
            if (query.length < 2) {
                return;
            }

            clearTimeout(leadLookupTimer);
            leadLookupTimer = setTimeout(function () {
                searchLeadsForQuotation(query, function (items) {
                    renderLeadMenu($menu, items, query);
                });
            }, 280);
        });

        $(document).on('click', '.js-q-lead-lookup', function () {
            var $input = $(this);
            var query = ($input.val() || '').trim();
            if (query.length < 2) {
                hideAllLeadMenus();
                return;
            }
            var $menu = $input.closest('.q-lead-combobox').find('.js-q-lead-menu');
            searchLeadsForQuotation(query, function (items) {
                renderLeadMenu($menu, items, query);
            });
        });

        $(document).on('mousedown', '.q-lead-item', function (e) {
            e.preventDefault();
            var lead = $(this).data('lead');
            hideAllLeadMenus();
            applyLeadSuggestion(lead);
        });

        $(document).on('blur', '.js-q-lead-lookup', function () {
            window.setTimeout(hideAllLeadMenus, 180);
        });

        $(document).on('click', function (e) {
            if (!$(e.target).closest('.q-lead-combobox').length) {
                hideAllLeadMenus();
            }
        });
    }

    /* ------------------------------------------------------------------ */
    /* Prefill (edit mode)                                                 */
    /* ------------------------------------------------------------------ */
    function applyPrefill(p) {
        if (!p) return;
        suspendItineraryRebuild();
        $('#q_id').val(p.id || '');
        $('[name=guest_name]').val(p.guest_name || '');
        $('[name=reference_name]').val(p.reference_name || '');
        $('[name=mobile_no]').val(p.mobile_no || '');
        $('[name=email]').val(p.email || '');
        $('[name=destination]').val(p.destination || '');
        var headerTextPrefill = '';
        if (p.header_text) {
            headerTextPrefill = String(p.header_text);
        } else if (p.cost_sheet && p.cost_sheet.header_text) {
            headerTextPrefill = String(p.cost_sheet.header_text);
        }
        $('#q_header_text').val(headerTextPrefill);
        setDateInputValue(
            $('#q_tentative_date'),
            p.tentative_date && p.tentative_date !== '0000-00-00' ? p.tentative_date : ''
        );
        $('#q_nights').val(p.no_of_nights || 0);
        $('#q_adults').val(p.no_of_adults || 1);
        $('#q_children').val(p.no_of_children || 0);
        $('#q_infants').val(p.no_of_infants || 0);
        if (Array.isArray(p.children_ages)) {
            writeChildrenAges(p.children_ages);
        } else if (p.cost_sheet && p.cost_sheet.tour_cost && Array.isArray(p.cost_sheet.tour_cost.children_ages)) {
            writeChildrenAges(p.cost_sheet.tour_cost.children_ages);
        } else {
            writeChildrenAges([]);
        }

        var draft = loadFormDraftFromStorage();
        // Never reuse another quotation's session draft when creating a new quote from a lead.
        if (draft && !p.id) {
            var draftQid = parseInt(draft.quotation_id, 10) || 0;
            var draftLid = parseInt(draft.lead_id, 10) || 0;
            var prefillLid = parseInt(p.lead_id, 10) || 0;
            if (draftQid > 0 || !prefillLid || draftLid !== prefillLid) {
                draft = null;
            }
        } else if (draft && p.id) {
            var draftForId = parseInt(draft.quotation_id, 10) || 0;
            if (draftForId > 0 && draftForId !== (parseInt(p.id, 10) || 0)) {
                draft = null;
            }
        }
        var flights = Array.isArray(p.flights) ? p.flights.slice() : [];
        if ((!flights || !flights.length) && draft && Array.isArray(draft.flights) && draft.flights.length) {
            flights = draft.flights;
        }
        renderFlightList(flights);

        var cs = p.cost_sheet || {};
        qPricingOptionsState = {};
        var legacyPricing = null;
        if (Array.isArray(cs.options) && cs.options.length) {
            var csTaxFallback = normalizeOptionTourTax(cs.tour_cost || {});
            cs.options.forEach(function (opt) {
                var id = String(opt.category_id || opt.id || '');
                if (!id) return;
                qPricingOptionsState[id] = pricingStateFromSavedOption(opt, csTaxFallback);
            });
            if (cs.active_option_id) {
                qActiveHotelCategoryId = String(cs.active_option_id);
            }
        } else {
            legacyPricing = {
                fixed: cs.fixed || {},
                fixed_parts: cs.fixed_parts || {},
                row_labels: cs.row_labels || {},
                custom: Array.isArray(cs.custom) ? cs.custom : [],
                user_edited: cs.user_edited || cs.manual || {},
                profit_percent: '',
                profit_amount: '',
                profit_source: '',
                price_per_adult: '',
                price_per_adult_edited: 0
            };
            if (p.profit_type === 'amount') {
                legacyPricing.profit_amount = p.profit_value || '';
                legacyPricing.profit_source = 'amount';
            } else if (parseFloat(p.profit_value) > 0) {
                legacyPricing.profit_percent = p.profit_value;
                legacyPricing.profit_source = 'percent';
            }
            var savedPpa = parseFloat(p.price_per_adult);
            if (savedPpa > 0) {
                legacyPricing.price_per_adult = p.price_per_adult;
                legacyPricing.price_per_adult_edited = 1;
            }
            if (parseInt(legacyPricing.user_edited.flight_train, 10) === 1 || (p.id && legacyPricing.fixed.flight_train !== undefined && legacyPricing.fixed.flight_train !== '')) {
                legacyPricing.user_edited.flight_train = 1;
            }
            if (parseInt(legacyPricing.user_edited.hotel, 10) === 1 || (p.id && legacyPricing.fixed.hotel !== undefined && legacyPricing.fixed.hotel !== '')) {
                legacyPricing.user_edited.hotel = 1;
            }
        }

        // Same draft preference as flights/itinerary — session hotel edits must survive refresh.
        var hotelsToLoad = pickPreferredHotels(
            p.hotels || [],
            draft && draft.hotels ? draft.hotels : null
        );
        // First-time create from lead: seed one Hotel Details option per preferred star category.
        // Skip when editing a saved quotation or when hotels are already configured.
        if (!p.id && (parseInt(p.lead_id, 10) || 0) > 0 && hotelsNeedLeadCategorySeed(hotelsToLoad)) {
            var seededHotels = buildHotelsPrefillFromLeadPreferredCategories(p);
            if (seededHotels) {
                hotelsToLoad = seededHotels;
            }
        }
        if (draft && draft.cost_sheet && Array.isArray(draft.cost_sheet.options) && !Array.isArray(cs.options)) {
            var draftTaxFallback = normalizeOptionTourTax((draft.cost_sheet && draft.cost_sheet.tour_cost) || cs.tour_cost || {});
            draft.cost_sheet.options.forEach(function (opt) {
                var id = String(opt.category_id || opt.id || '');
                if (!id || qPricingOptionsState[id]) return;
                qPricingOptionsState[id] = pricingStateFromSavedOption(opt, draftTaxFallback);
            });
            if (draft.active_option_id || draft.cost_sheet.active_option_id) {
                qActiveHotelCategoryId = String(draft.active_option_id || draft.cost_sheet.active_option_id);
            }
        }
        renderHotelCategories(hotelsToLoad);

        if (legacyPricing) {
            var hotelData = collectHotelCategories();
            var activeId = String(qActiveHotelCategoryId || (hotelData.categories[0] && hotelData.categories[0].id) || '');
            hotelData.categories.forEach(function (cat) {
                var st = JSON.parse(JSON.stringify(legacyPricing));
                if (String(cat.id) !== activeId) {
                    st.fixed = st.fixed || {};
                    st.fixed.hotel = '';
                    st.user_edited = st.user_edited || {};
                    st.user_edited.hotel = 0;
                    st.price_per_adult = '';
                    st.price_per_adult_edited = 0;
                    st.profit_percent = '';
                    st.profit_amount = '';
                    st.profit_source = '';
                }
                qPricingOptionsState[cat.id] = st;
            });
            renderPricingSheets();
        }

        if (parseInt(p.without_itinerary, 10)) $('#q_without_itinerary').prop('checked', true);
        if (parseInt(p.hide_gst_note, 10)) $('#q_hide_gst_note').prop('checked', true);
        syncTourCostOptUiFromMasters();

        var notesVal = '';
        if (cs.pricing_notes != null && String(cs.pricing_notes) !== '') {
            notesVal = cs.pricing_notes;
        } else if (p.pricing_notes != null) {
            notesVal = p.pricing_notes;
        } else if (draft && draft.cost_sheet && draft.cost_sheet.pricing_notes != null) {
            notesVal = draft.cost_sheet.pricing_notes;
        } else if (draft && draft.pricing_notes != null) {
            notesVal = draft.pricing_notes;
        }
        applyPricingNotes(notesVal);

        var tourCostSrc = null;
        if (cs.tour_cost && typeof cs.tour_cost === 'object') {
            tourCostSrc = cs.tour_cost;
        } else if (draft && draft.cost_sheet && draft.cost_sheet.tour_cost) {
            tourCostSrc = draft.cost_sheet.tour_cost;
        } else if (parseFloat(p.price_per_adult) > 0) {
            tourCostSrc = {
                adult_rate: p.price_per_adult,
                adult_rate_edited: 1,
                child_rates: [],
                infant_rate: ''
            };
        }
        // Live lead ages (merged into prefill) must win over stale cost_sheet snapshot.
        if (tourCostSrc && Array.isArray(p.children_ages)) {
            tourCostSrc = $.extend({}, tourCostSrc, {
                children_ages: p.children_ages.slice()
            });
            var liveQtys = Array.isArray(tourCostSrc.child_qtys) ? tourCostSrc.child_qtys.slice() : [];
            var alignedLiveQtys = [];
            var qi;
            for (qi = 0; qi < p.children_ages.length; qi++) {
                alignedLiveQtys.push(liveQtys[qi] != null ? Math.max(1, parseInt(liveQtys[qi], 10) || 1) : 1);
            }
            tourCostSrc.child_qtys = alignedLiveQtys;
        }
        if (tourCostSrc) {
            applyTourCostState(tourCostSrc);
        } else {
            renderTourCostRows();
        }

        var itineraryMeta = cs.itinerary_meta || {};
        if (draft && draft.cost_sheet && draft.cost_sheet.itinerary_meta) {
            itineraryMeta = draft.cost_sheet.itinerary_meta;
        }
        applyItineraryMeta(itineraryMeta);

        var itinerary = Array.isArray(p.itinerary) ? p.itinerary : [];
        if ((!itinerary || !itinerary.length) && draft && Array.isArray(draft.itinerary) && draft.itinerary.length) {
            itinerary = draft.itinerary;
        }
        rebuildItinerary(itinerary);
        richEditors.forEach(function (field) {
            if (p[field]) {
                setRichEditorValue('qed_' + field, p[field]);
            }
        });
        var tiSource = cs;
        if ((cs.include_travel_insurance == null || cs.include_travel_insurance === '')
            && draft && draft.cost_sheet && draft.cost_sheet.include_travel_insurance != null) {
            tiSource = draft.cost_sheet;
        }
        restoreTravelInsuranceInclusionState(p, tiSource);
        resumeItineraryRebuild();
        if (!tourCostRowsPresent()) {
            renderTourCostRows();
        }
        initQuotationDatePickers();
        recalcCosts();
        saveFormDraftToStorage();
    }

    /* ------------------------------------------------------------------ */
    /* Step wizard (single-page scroll mode)                               */
    /* ------------------------------------------------------------------ */
    var Q_WIZARD_TOTAL = 7;
    var Q_WIZARD_SCROLL_MODE = true;
    var qWizardCurrent = 1;
    var qWizardMax = 1;
    var qWizardScrollTick = false;
    var qWizardScrollSpyObserver = null;

    function wizardIds() {
        var quotationId = 0;
        var leadId = 0;
        if (QUOTATION_PREFILL && typeof QUOTATION_PREFILL === 'object') {
            quotationId = parseInt(QUOTATION_PREFILL.id, 10) || 0;
            leadId = parseInt(QUOTATION_PREFILL.lead_id, 10) || 0;
        }
        if (!quotationId) {
            quotationId = parseInt($('#q_id').val() || $('[name="id"]').val() || 0, 10) || 0;
        }
        if (!leadId) {
            leadId = parseInt($('#q_lead_id').val() || $('[name="lead_id"]').val() || 0, 10) || 0;
        }
        return { quotationId: quotationId, leadId: leadId };
    }

    function wizardStorageKey() {
        var ids = wizardIds();
        if (ids.quotationId > 0) {
            return 'qWizardState:id:' + ids.quotationId;
        }
        if (ids.leadId > 0) {
            return 'qWizardState:lead:' + ids.leadId;
        }
        return 'qWizardState:new';
    }

    function formDraftStorageKey() {
        return wizardStorageKey() + ':formDraft';
    }

    function formDraftCandidateKeys() {
        var ids = wizardIds();
        var keys = [];
        // Keep drafts scoped to the current quotation / lead only.
        // Never mix in the shared "new" bucket — that leaked other tours into Create Quotation.
        if (ids.quotationId > 0) {
            keys.push('qWizardState:id:' + ids.quotationId + ':formDraft');
            // Also read the create-session lead draft so a same-browser reopen can
            // recover flights/hotels if V1 was briefly overwritten before this fix.
            if (ids.leadId > 0) {
                keys.push('qWizardState:lead:' + ids.leadId + ':formDraft');
            }
            return keys;
        }
        if (ids.leadId > 0) {
            keys.push('qWizardState:lead:' + ids.leadId + ':formDraft');
            return keys;
        }
        keys.push('qWizardState:new:formDraft');
        return keys;
    }

    function hotelEntryFillScore(h) {
        if (!h || typeof h !== 'object') {
            return 0;
        }
        var score = 0;
        ['city', 'name', 'hotel_name', 'room_type', 'meal_plan', 'meal', 'checkin', 'check_in', 'checkout', 'check_out', 'rate', 'amount', 'rooms', 'nights', 'city_id', 'hotel_id'].forEach(function (key) {
            var v = h[key];
            if (v == null) return;
            var s = String(v).trim();
            if (s === '' || s === '0') return;
            score += 1;
        });
        return score;
    }

    function hotelCategoriesScore(raw) {
        var data = normalizeHotelsPrefill(raw);
        var hotelCount = 0;
        var fillScore = 0;
        (data.categories || []).forEach(function (cat) {
            (cat.hotels || []).forEach(function (h) {
                hotelCount += 1;
                fillScore += hotelEntryFillScore(h);
            });
        });
        return {
            optionCount: (data.categories || []).length,
            hotelCount: hotelCount,
            fillScore: fillScore,
            data: data
        };
    }

    function pickPreferredHotels(prefillHotels, draftHotels) {
        var fromDb = hotelCategoriesScore(prefillHotels || []);
        if (!draftHotels) {
            return fromDb.data;
        }
        var fromDraft = hotelCategoriesScore(draftHotels);
        var draftUseful = fromDraft.hotelCount > 0 || fromDraft.fillScore > 0 || fromDraft.optionCount > 1;
        if (!draftUseful) {
            return fromDb.data;
        }
        // Prefer session draft whenever it has equal/more filled hotel content.
        // (Do not let empty multi-option DB shape beat a filled single-option draft.)
        if (fromDb.hotelCount === 0 && fromDb.fillScore === 0) {
            return fromDraft.data;
        }
        if (fromDraft.fillScore > fromDb.fillScore) {
            return fromDraft.data;
        }
        if (fromDraft.fillScore === fromDb.fillScore && fromDraft.hotelCount >= fromDb.hotelCount) {
            return fromDraft.data;
        }
        if (fromDraft.hotelCount > fromDb.hotelCount) {
            return fromDraft.data;
        }
        return fromDb.data;
    }

    /* ------------------------------------------------------------------ */
    /* Database autosave + recovery status                                 */
    /* ------------------------------------------------------------------ */
    var qDbAutoSave = {
        timer: null,
        inFlight: false,
        pending: false,
        dirty: false,
        paused: false,
        ready: false,
        lastFingerprint: '',
        lastSavedAt: 0,
        lastError: '',
        status: 'idle'
    };

    function quotationDbAutosaveEnabled() {
        if (qDbAutoSave.paused) {
            return false;
        }
        if (typeof isPreviewOnlyMode === 'function' && isPreviewOnlyMode()) {
            return false;
        }
        var $form = $('#quotationForm');
        if (!$form.length || String($form.attr('data-autosave') || '') !== '1') {
            return false;
        }
        // Never autosave while viewing an archived version (would overwrite current).
        if ($('#q_edit_from_version').length) {
            return false;
        }
        return true;
    }

    function setQuotationAutosaveStatus(state, message) {
        state = state || 'idle';
        var map = {
            idle: { cls: 'is-idle', icon: 'fa-cloud', text: 'Ready to autosave' },
            pending: { cls: 'is-pending', icon: 'fa-pen', text: 'Unsaved changes…' },
            saving: { cls: 'is-saving', icon: 'fa-spinner fa-spin', text: 'Saving…' },
            saved: { cls: 'is-saved', icon: 'fa-check', text: 'Saved' },
            failed: { cls: 'is-failed', icon: 'fa-exclamation-triangle', text: 'Save Failed' }
        };
        var conf = map[state] || map.idle;
        if (message) {
            conf.text = message;
        } else if (state === 'saved' && qDbAutoSave.lastSavedAt) {
            try {
                var t = new Date(qDbAutoSave.lastSavedAt);
                conf.text = 'Saved · ' + t.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
            } catch (eTime) {}
        }
        // Skip redundant DOM writes (status was rewritten on every keystroke before).
        if (qDbAutoSave.status === state && qDbAutoSave._statusText === conf.text) {
            return;
        }
        qDbAutoSave.status = state;
        qDbAutoSave._statusText = conf.text;
        var $el = $('#qAutoSaveStatus');
        if (!$el.length) {
            return;
        }
        $el
            .removeClass('is-idle is-pending is-saving is-saved is-failed')
            .addClass(conf.cls)
            .attr('title', state === 'failed' ? (qDbAutoSave.lastError || 'Click to retry') : conf.text)
            .html('<i class="fas ' + conf.icon + '" aria-hidden="true"></i><span class="q-autosave-text">' + esc(conf.text) + '</span>');
    }

    function buildAutosaveFingerprint(p) {
        try {
            return JSON.stringify({
                id: p.id || '',
                guest_name: p.guest_name || '',
                destination: p.destination || '',
                nights: p.no_of_nights || '',
                adults: p.no_of_adults || '',
                children: p.no_of_children || '',
                infants: p.no_of_infants || '',
                tentative_date: p.tentative_date || '',
                header_text: p.header_text || '',
                flights_json: p.flights_json || '',
                hotels_json: p.hotels_json || '',
                itinerary_json: p.itinerary_json || '',
                inclusion: p.inclusion || '',
                exclusion: p.exclusion || '',
                payment_policy: p.payment_policy || '',
                cancellation_policy: p.cancellation_policy || '',
                terms_conditions: p.terms_conditions || '',
                other_details: p.other_details || '',
                cost_sheet_json: p.cost_sheet_json || '',
                total_cost: p.total_cost || 0,
                profit_type: p.profit_type || '',
                profit_value: p.profit_value || 0,
                package_total: p.package_total || 0,
                price_per_adult: p.price_per_adult || 0,
                quotation_total: p.quotation_total || 0,
                wizard_step: p.wizard_step || 1,
                hide_gst_note: p.hide_gst_note || 0
            });
        } catch (e) {
            return String(Date.now());
        }
    }

    function bindQuotationIdAfterAutosave(res) {
        if (!res || !res.id) {
            return;
        }
        var newId = parseInt(res.id, 10) || 0;
        if (newId <= 0) {
            return;
        }
        var prevId = parseInt($('#q_id').val(), 10) || 0;
        var prevKey = formDraftStorageKey();
        $('#q_id').val(String(newId));
        if (res.status) {
            $('#quotationForm').attr('data-quotation-status', String(res.status));
        }
        if (res.lead_id) {
            var lid = parseInt(res.lead_id, 10) || 0;
            if (lid > 0 && !(parseInt($('#q_lead_id').val(), 10) || 0)) {
                $('#q_lead_id').val(String(lid));
            }
        }
        // Stay in create mode (lead_id URL) until an explicit Save/Publish.
        // Only bind the hidden quotation id so subsequent autosaves UPDATE the same row.
        try {
            var nextKey = formDraftStorageKey();
            if (prevKey && nextKey && prevKey !== nextKey) {
                sessionStorage.removeItem(prevKey);
            }
        } catch (eKey) {}
        if (typeof QUOTATION_PREFILL === 'object' && QUOTATION_PREFILL) {
            QUOTATION_PREFILL.id = newId;
            if (res.status) {
                QUOTATION_PREFILL.status = res.status;
            }
        }
        if (prevId !== newId) {
            // no-op: kept for clarity / future hooks
        }
    }

    function waitForQuotationAutosaveIdle(timeoutMs) {
        var deferred = $.Deferred();
        var started = Date.now();
        timeoutMs = Math.max(500, parseInt(timeoutMs, 10) || 12000);
        clearTimeout(qDbAutoSave.timer);
        qDbAutoSave.paused = true;
        function poll() {
            if (!qDbAutoSave.inFlight) {
                deferred.resolve();
                return;
            }
            if ((Date.now() - started) >= timeoutMs) {
                deferred.resolve();
                return;
            }
            window.setTimeout(poll, 120);
        }
        poll();
        return deferred.promise();
    }

    function ensureQuotationSaveOverlay() {
        var $el = $('#qSaveBusyOverlay');
        if ($el.length) {
            return $el;
        }
        $el = $(
            '<div id="qSaveBusyOverlay" class="q-save-busy-overlay" hidden aria-live="polite" aria-busy="false">' +
            '<div class="q-save-busy-card" role="status">' +
            '<div class="q-save-busy-spinner" aria-hidden="true"><i class="fas fa-spinner fa-spin"></i></div>' +
            '<h5 id="qSaveBusyTitle">Saving quotation</h5>' +
            '<p id="qSaveBusyMsg">Please wait while your quotation is saved…</p>' +
            '</div></div>'
        );
        $('body').append($el);
        return $el;
    }

    function showQuotationSaveOverlay(message) {
        var $el = ensureQuotationSaveOverlay();
        $('#qSaveBusyMsg').text(message || 'Please wait while your quotation is saved…');
        $el.attr({ hidden: false, 'aria-busy': 'true' }).addClass('is-on');
    }

    function hideQuotationSaveOverlay() {
        var $el = $('#qSaveBusyOverlay');
        if (!$el.length) {
            return;
        }
        $el.attr({ hidden: true, 'aria-busy': 'false' }).removeClass('is-on');
    }

    function normalizeAutosavePayload(p) {
        p = p || {};
        p.save_mode = 'autosave';
        ['hotels_json', 'flights_json', 'itinerary_json', 'cost_sheet_json'].forEach(function (key) {
            if (p[key] && typeof p[key] !== 'string') {
                p[key] = JSON.stringify(p[key]);
            }
        });
        // Drop nested objects that break application/x-www-form-urlencoded.
        delete p.pricing_options;
        return p;
    }

    function postQuotationAutosaveAjax(p) {
        var saveUrl = absUrl($('#quotationForm').attr('data-save-url') || 'crm/ajax/save_quotation.php');
        return $.ajax({
            url: saveUrl,
            type: 'POST',
            data: p,
            traditional: true,
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
    }

    function postQuotationAutosaveKeepalive(p) {
        var saveUrl = absUrl($('#quotationForm').attr('data-save-url') || 'crm/ajax/save_quotation.php');
        try {
            var fd = new FormData();
            Object.keys(p || {}).forEach(function (key) {
                var val = p[key];
                if (val == null) {
                    return;
                }
                if (typeof val === 'object') {
                    val = JSON.stringify(val);
                }
                fd.append(key, String(val));
            });
            if (typeof fetch === 'function') {
                fetch(saveUrl, {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin',
                    keepalive: true,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                }).catch(function () { /* ignore unload failures */ });
                return true;
            }
            if (navigator.sendBeacon) {
                return !!navigator.sendBeacon(saveUrl, fd);
            }
        } catch (e) {}
        return false;
    }

    function flushQuotationAutosave(opts) {
        opts = opts || {};
        if (!quotationDbAutosaveEnabled()) {
            return;
        }
        if (!qDbAutoSave.ready && !opts.force) {
            return;
        }
        if (qDbAutoSave.inFlight) {
            qDbAutoSave.pending = true;
            return;
        }
        if (!qDbAutoSave.dirty && !opts.force) {
            return;
        }

        var p;
        try {
            p = normalizeAutosavePayload(collectPayload());
        } catch (err) {
            qDbAutoSave.lastError = (err && err.message) ? err.message : 'Could not prepare autosave data.';
            setQuotationAutosaveStatus('failed', 'Save Failed');
            return;
        }

        var fingerprint = buildAutosaveFingerprint(p);
        if (!opts.force && fingerprint && fingerprint === qDbAutoSave.lastFingerprint && (parseInt(p.id, 10) || 0) > 0) {
            qDbAutoSave.dirty = false;
            setQuotationAutosaveStatus('saved');
            return;
        }

        if (opts.keepalive) {
            qDbAutoSave.dirty = false;
            postQuotationAutosaveKeepalive(p);
            return;
        }

        qDbAutoSave.inFlight = true;
        qDbAutoSave.dirty = false;
        setQuotationAutosaveStatus('saving');

        postQuotationAutosaveAjax(p)
            .done(function (res) {
                if (res && res.success) {
                    // Published quotation already exists for this lead — do not bind its id
                    // onto a Create/fresh page (would let later autosaves target V1).
                    if (res.skipped_overwrite) {
                        qDbAutoSave.paused = true;
                        qDbAutoSave.dirty = false;
                        qDbAutoSave.pending = false;
                        qDbAutoSave.lastError = '';
                        setQuotationAutosaveStatus('saved', 'Published');
                        return;
                    }
                    bindQuotationIdAfterAutosave(res);
                    qDbAutoSave.lastFingerprint = fingerprint;
                    qDbAutoSave.lastSavedAt = Date.now();
                    qDbAutoSave.lastError = '';
                    setQuotationAutosaveStatus('saved');
                    try {
                        saveFormDraftToStorage({ skipAutosave: true });
                    } catch (eLocal) {}
                } else {
                    qDbAutoSave.dirty = true;
                    qDbAutoSave.lastError = (res && res.message) ? res.message : 'Could not autosave.';
                    setQuotationAutosaveStatus('failed', 'Save Failed');
                }
            })
            .fail(function (xhr) {
                qDbAutoSave.dirty = true;
                var msg = 'Could not autosave. Check your connection.';
                if (xhr && xhr.responseJSON && xhr.responseJSON.message) {
                    msg = xhr.responseJSON.message;
                }
                qDbAutoSave.lastError = msg;
                setQuotationAutosaveStatus('failed', 'Save Failed');
            })
            .always(function () {
                qDbAutoSave.inFlight = false;
                if (qDbAutoSave.pending || qDbAutoSave.dirty) {
                    qDbAutoSave.pending = false;
                    scheduleQuotationAutosave(400);
                }
            });
    }

    function scheduleQuotationAutosave(delayMs) {
        if (!quotationDbAutosaveEnabled() || !qDbAutoSave.ready) {
            return;
        }
        qDbAutoSave.dirty = true;
        if (qDbAutoSave.status !== 'saving') {
            setQuotationAutosaveStatus('pending');
        }
        clearTimeout(qDbAutoSave.timer);
        qDbAutoSave.timer = setTimeout(function () {
            flushQuotationAutosave();
        }, Math.max(250, parseInt(delayMs, 10) || 1600));
    }

    function enableQuotationAutosave() {
        if (!quotationDbAutosaveEnabled()) {
            qDbAutoSave.ready = false;
            return;
        }
        try {
            var baseline = normalizeAutosavePayload(collectPayload());
            qDbAutoSave.lastFingerprint = buildAutosaveFingerprint(baseline);
        } catch (eBase) {
            qDbAutoSave.lastFingerprint = '';
        }
        qDbAutoSave.dirty = false;
        qDbAutoSave.pending = false;
        qDbAutoSave.ready = true;
        if ((parseInt($('#q_id').val(), 10) || 0) > 0) {
            qDbAutoSave.lastSavedAt = Date.now();
            setQuotationAutosaveStatus('saved', 'Saved');
        } else {
            setQuotationAutosaveStatus('idle');
        }
    }

    function saveFormDraftToStorage(opts) {
        opts = opts || {};
        try {
            var hotels = collectHotelCategories();
            var flights = collectFlights();
            var itinerary = snapshotItinerary();
            var costSheet = null;
            var activeOptionId = qActiveHotelCategoryId || '';
            try {
                snapshotPricingSheets();
                costSheet = collectPricingOptionsPayload();
                activeOptionId = (costSheet && costSheet.active_option_id) || activeOptionId;
            } catch (pricingErr) { /* pricing must not block hotel/flight draft save */ }

            // If hotel UI isn't mounted yet, keep previously saved hotels.
            if (!getHotelCategoryPanels().length) {
                var existing = loadFormDraftFromStorage();
                if (existing && existing.hotels) {
                    var scoreOld = hotelCategoriesScore(existing.hotels);
                    if (scoreOld.hotelCount > 0 || scoreOld.fillScore > 0) {
                        hotels = existing.hotels;
                    }
                }
            }

            var payload = {
                saved_at: Date.now(),
                hotels: hotels,
                flights: flights,
                itinerary: itinerary,
                cost_sheet: costSheet,
                active_option_id: activeOptionId,
                quotation_id: parseInt($('#q_id').val(), 10) || 0,
                lead_id: parseInt($('#q_lead_id').val(), 10) || 0
            };
            var raw = JSON.stringify(payload);
            // Save only to this page's scoped key (quotation id / lead id / new).
            try {
                sessionStorage.setItem(formDraftStorageKey(), raw);
            } catch (eKey) {}
            if (!qAutoInclusionSyncing) {
                scheduleSyncReturnAirfareInclusion();
            }
            if (!opts.skipAutosave) {
                scheduleQuotationAutosave();
            }
        } catch (e) {}
    }

    function loadFormDraftFromStorage() {
        var best = null;
        formDraftCandidateKeys().forEach(function (key) {
            try {
                var raw = sessionStorage.getItem(key);
                if (!raw) {
                    return;
                }
                var parsed = JSON.parse(raw);
                if (!parsed || typeof parsed !== 'object') {
                    return;
                }
                var ts = parseInt(parsed.saved_at, 10) || 0;
                var fill = hotelCategoriesScore(parsed.hotels || []).fillScore;
                if (!best) {
                    best = parsed;
                    best.saved_at = ts;
                    best._fill = fill;
                    return;
                }
                // Prefer newer drafts; if timestamps tie, prefer more filled hotel data.
                if (ts > best.saved_at || (ts === best.saved_at && fill > (best._fill || 0))) {
                    best = parsed;
                    best.saved_at = ts;
                    best._fill = fill;
                }
            } catch (e) {}
        });
        if (best) {
            delete best._fill;
        }
        return best;
    }

    function clearFormDraftFromStorage() {
        formDraftCandidateKeys().forEach(function (key) {
            try {
                sessionStorage.removeItem(key);
            } catch (e) {}
        });
    }

    function resolveHotelsForLoad(prefillHotels) {
        var draft = loadFormDraftFromStorage();
        return pickPreferredHotels(prefillHotels || [], draft && draft.hotels ? draft.hotels : null);
    }

    function saveWizardState() {
        try {
            sessionStorage.setItem(wizardStorageKey(), JSON.stringify({
                step: qWizardCurrent,
                max: qWizardMax
            }));
        } catch (e) {}
        saveFormDraftToStorage();
    }

    function loadWizardState() {
        try {
            var raw = sessionStorage.getItem(wizardStorageKey());
            if (!raw) {
                return null;
            }
            var data = JSON.parse(raw);
            if (!data || typeof data !== 'object') {
                return null;
            }
            var step = parseInt(data.step, 10) || 1;
            var max = parseInt(data.max, 10) || step;
            step = Math.max(1, Math.min(Q_WIZARD_TOTAL, step));
            max = Math.max(step, Math.min(Q_WIZARD_TOTAL, max));
            return { step: step, max: max };
        } catch (e) {
            return null;
        }
    }

    function validateWizardStep(step) {
        if (step === 1) {
            var guestName = $.trim($('[name=guest_name]').val());
            if (!guestName) {
                alert('Please enter the guest name.');
                $('[name=guest_name]').focus();
                return false;
            }
        }
        return true;
    }

    function getWizardSectionEl(step) {
        return document.getElementById('qWizardSection' + step) ||
            document.querySelector('.q-wizard-step[data-q-step="' + step + '"]');
    }

    function getFixedTopChromeHeight() {
        var h = 0;
        var header = document.querySelector('.main-header');
        if (header) {
            var hs = window.getComputedStyle(header);
            if (hs.position === 'fixed' || hs.position === 'sticky') {
                h += header.getBoundingClientRect().height || 0;
            }
        }
        return h;
    }

    function getWizardStickyStepperHeight() {
        var stepper = document.querySelector('#qWizard.is-scroll-mode .q-stepper, .q-wizard.is-scroll-mode .q-stepper');
        if (!stepper) {
            return 0;
        }
        return stepper.getBoundingClientRect().height || $(stepper).outerHeight() || 0;
    }

    function syncWizardStickyOffset() {
        var chrome = getFixedTopChromeHeight();
        var stepperH = getWizardStickyStepperHeight();
        var root = document.querySelector('.crm-quotation-gen') || document.documentElement;
        root.style.setProperty('--q-wizard-chrome-offset', chrome + 'px');
        root.style.setProperty('--q-wizard-stepper-offset', stepperH + 'px');
        root.style.setProperty('--q-wizard-scroll-offset', (chrome + stepperH + 10) + 'px');
        return chrome + stepperH + 10;
    }

    function getWizardScrollOffset() {
        return syncWizardStickyOffset();
    }

    /**
     * Pin the step tabs to the top while scrolling.
     * CSS sticky fails inside the admin tab iframe when ancestors use overflow,
     * so we fall back to position:fixed against a sentinel.
     */
    function initWizardStickyStepper() {
        if (!Q_WIZARD_SCROLL_MODE) {
            return;
        }
        var stepper = document.getElementById('qStepper');
        var wizard = document.getElementById('qWizard');
        if (!stepper || !wizard) {
            return;
        }

        var sentinel = wizard.querySelector('.q-stepper-sentinel');
        if (!sentinel) {
            sentinel = document.createElement('div');
            sentinel.className = 'q-stepper-sentinel';
            sentinel.setAttribute('aria-hidden', 'true');
            wizard.insertBefore(sentinel, stepper);
        }

        var pinned = false;
        var raf = 0;

        function clearPinStyles() {
            stepper.style.position = '';
            stepper.style.top = '';
            stepper.style.left = '';
            stepper.style.width = '';
            stepper.style.right = '';
            stepper.classList.remove('is-pinned');
            sentinel.style.height = '0px';
            pinned = false;
        }

        function applyPin() {
            var chrome = getFixedTopChromeHeight();
            var parent = stepper.parentElement || wizard;
            var parentRect = parent.getBoundingClientRect();
            var height = stepper.getBoundingClientRect().height || stepper.offsetHeight || 0;
            if (!pinned) {
                sentinel.style.height = height + 'px';
            }
            stepper.classList.add('is-pinned');
            stepper.style.position = 'fixed';
            stepper.style.top = chrome + 'px';
            stepper.style.left = Math.max(0, parentRect.left) + 'px';
            stepper.style.width = Math.max(0, parentRect.width) + 'px';
            stepper.style.zIndex = '1030';
            pinned = true;
        }

        function updatePin() {
            raf = 0;
            var chrome = getFixedTopChromeHeight();
            var sentTop = sentinel.getBoundingClientRect().top;
            var shouldPin = sentTop <= chrome + 0.5;
            if (shouldPin) {
                applyPin();
            } else if (pinned) {
                clearPinStyles();
            }
            syncWizardStickyOffset();
        }

        function scheduleUpdate() {
            if (raf) {
                return;
            }
            raf = window.requestAnimationFrame(updatePin);
        }

        clearPinStyles();
        scheduleUpdate();
        window.addEventListener('scroll', scheduleUpdate, { passive: true });
        document.addEventListener('scroll', scheduleUpdate, { passive: true, capture: true });
        window.addEventListener('resize', scheduleUpdate);
        $(window).off('resize.qWizardStickyPin').on('resize.qWizardStickyPin', scheduleUpdate);
    }

    function scrollToWizardStep(step, behavior) {
        var el = getWizardSectionEl(step);
        if (!el) {
            return;
        }
        var smooth = behavior !== 'auto';
        qWizardScrollTick = true;

        function pageY() {
            return window.pageYOffset || document.documentElement.scrollTop || 0;
        }

        function targetY() {
            var offset = getWizardScrollOffset();
            var y = el.getBoundingClientRect().top + pageY() - offset;
            return y < 0 ? 0 : y;
        }

        function applyScroll(useSmooth) {
            var y = targetY();
            try {
                window.scrollTo({
                    top: y,
                    behavior: useSmooth ? 'smooth' : 'auto'
                });
            } catch (e) {
                window.scrollTo(0, y);
            }
        }

        expandWizardSection(step, function () {
            // First scroll after accordion is open.
            applyScroll(smooth);
            // Correct once layout/fonts settle (sticky height can change).
            window.setTimeout(function () {
                var drift = Math.abs(targetY() - pageY());
                if (drift > 6) {
                    applyScroll(false);
                }
                window.setTimeout(function () {
                    qWizardScrollTick = false;
                }, smooth ? 350 : 40);
            }, smooth ? 220 : 40);
        });
    }

    function syncUnlockedWizardSections() {
        if (!Q_WIZARD_SCROLL_MODE) {
            return;
        }
        $('.q-wizard-step').each(function () {
            var step = parseInt($(this).attr('data-q-step'), 10) || 0;
            var unlocked = step > 0 && step <= qWizardMax;
            $(this).toggleClass('is-unlocked', unlocked);
            $(this).toggleClass('is-last-unlocked', step === qWizardMax);
            // Hide Next on sections that are no longer the furthest unlocked,
            // except keep Next on every unlocked section before Pricing.
            var $nextBar = $(this).find('.q-section-next-bar');
            if ($nextBar.length) {
                // Next sits at the bottom-right of each section body.
                $nextBar.toggle(unlocked && step < Q_WIZARD_TOTAL);
            }
        });
    }

    function initAllWizardSectionsVisible() {
        if (!Q_WIZARD_SCROLL_MODE) {
            return;
        }
        qWizardMax = Q_WIZARD_TOTAL;
        syncUnlockedWizardSections();
    }

    function ensureWizardSectionsReady() {
        var max = Math.max(1, Math.min(Q_WIZARD_TOTAL, qWizardMax || 1));
        for (var step = 1; step <= max; step++) {
            if (step === 4 || step === 7) {
                onWizardStepShown(step);
            }
        }
    }

    function updateWizardStepperUi(options) {
        options = options || {};
        $('.q-stepper-item').each(function () {
            var step = parseInt($(this).data('qStep'), 10);
            var $item = $(this);
            $item.removeClass('is-active is-complete is-locked');
            if (step < qWizardCurrent) {
                $item.addClass('is-complete');
            } else if (step === qWizardCurrent) {
                $item.addClass('is-active');
            } else if (step > qWizardMax) {
                $item.addClass('is-locked');
            }
            $item.attr('aria-current', step === qWizardCurrent ? 'step' : 'false');
            // Always keep every step visible in the top navigation.
            $item.show();
        });
        if (!Q_WIZARD_SCROLL_MODE) {
            $('#qWizardStepIndicator').text('Step ' + qWizardCurrent + ' of ' + Q_WIZARD_TOTAL);
            $('#qWizardPrev').css('visibility', qWizardCurrent <= 1 ? 'hidden' : 'visible');
            $('#qWizardNext').toggle(qWizardCurrent < Q_WIZARD_TOTAL);
        }
        if (Q_WIZARD_SCROLL_MODE) {
            syncUnlockedWizardSections();
        }
        if (options.save !== false) {
            saveWizardState();
        }
    }

    function onWizardStepShown(step) {
        if (step === 3) {
            ensureDefaultHotelRow();
        }
        if (step === 4) {
            refreshAiItineraryMeta();
            if (!$('#qItineraryDays .q-day-card').length) {
                rebuildItinerary(itineraryPreserveSeed.length ? itineraryPreserveSeed : undefined);
            } else {
                initItineraryEditors();
                refreshAllItineraryImagePreviews();
            }
        }
        if (step === 5) {
            // First visit to Inclusions: auto-generate inclusions + exclusions once.
            window.setTimeout(function () {
                maybeAutoGenerateInclusionsExclusions();
            }, 350);
        }
        if (step === 7) {
            if (!$('#qPricingSheetsHost .q-pricing-option-sheet').length) {
                renderPricingSheets();
            } else if (typeof recalcCosts === 'function') {
                recalcCosts();
            }
        }
    }

    function setWizardStep(step, scroll) {
        step = Math.max(1, Math.min(Q_WIZARD_TOTAL, step));
        if (step > qWizardMax) {
            return false;
        }
        if (!Q_WIZARD_SCROLL_MODE && step > qWizardCurrent && !validateWizardStep(qWizardCurrent)) {
            return false;
        }
        qWizardCurrent = step;
        if (qWizardCurrent > qWizardMax) {
            qWizardMax = qWizardCurrent;
        }
        if (Q_WIZARD_SCROLL_MODE) {
            $('.q-wizard-step').removeClass('is-active');
            $('.q-wizard-step[data-q-step="' + step + '"]').addClass('is-active');
            updateWizardStepperUi();
            onWizardStepShown(step);
            if (scroll !== false) {
                scrollToWizardStep(step);
            } else {
                expandWizardSection(step);
            }
            return true;
        }
        $('.q-wizard-step').removeClass('is-active');
        $('.q-wizard-step[data-q-step="' + step + '"]').addClass('is-active');
        updateWizardStepperUi();
        onWizardStepShown(step);
        if (scroll !== false) {
            var wizardEl = document.getElementById('qWizard');
            if (wizardEl) {
                wizardEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }
        return true;
    }

    function advanceWizardFrom(fromStep) {
        fromStep = parseInt(fromStep, 10) || qWizardCurrent;
        fromStep = Math.max(1, Math.min(Q_WIZARD_TOTAL, fromStep));
        if (!validateWizardStep(fromStep)) {
            return false;
        }
        if (fromStep >= Q_WIZARD_TOTAL) {
            return setWizardStep(Q_WIZARD_TOTAL, true);
        }
        var next = fromStep + 1;
        var newlyUnlocked = next > qWizardMax;
        if (newlyUnlocked) {
            qWizardMax = next;
            syncUnlockedWizardSections();
            initWizardScrollSpy();
        }
        return setWizardStep(next, true);
    }

    function unlockAllWizardSteps() {
        qWizardMax = Q_WIZARD_TOTAL;
        syncUnlockedWizardSections();
        updateWizardStepperUi();
    }

    function initWizardScrollSpy() {
        if (!Q_WIZARD_SCROLL_MODE || !window.IntersectionObserver) {
            return;
        }
        if (qWizardScrollSpyObserver) {
            qWizardScrollSpyObserver.disconnect();
            qWizardScrollSpyObserver = null;
        }
        var sections = document.querySelectorAll('.q-wizard-step.is-unlocked[data-q-step]');
        if (!sections.length) {
            return;
        }
        qWizardScrollSpyObserver = new IntersectionObserver(function (entries) {
            if (qWizardScrollTick) {
                return;
            }
            var visible = [];
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    visible.push({
                        step: parseInt(entry.target.getAttribute('data-q-step'), 10) || 0,
                        ratio: entry.intersectionRatio,
                        top: entry.boundingClientRect.top
                    });
                }
            });
            if (!visible.length) {
                return;
            }
            visible.sort(function (a, b) {
                if (b.ratio !== a.ratio) {
                    return b.ratio - a.ratio;
                }
                return a.top - b.top;
            });
            var nextStep = visible[0].step;
            if (!nextStep || nextStep === qWizardCurrent || nextStep > qWizardMax) {
                return;
            }
            qWizardCurrent = nextStep;
            updateWizardStepperUi({ save: true });
        }, {
            root: null,
            rootMargin: '-' + Math.max(80, Math.round(getWizardScrollOffset())) + 'px 0px -55% 0px',
            threshold: [0.08, 0.2, 0.35, 0.5]
        });
        sections.forEach(function (section) {
            qWizardScrollSpyObserver.observe(section);
        });
    }

    function restoreWizardStepOnLoad() {
        var saved = loadWizardState();
        var startStep = 1;
        var maxStep = 1;
        var isExistingSaved = !!(QUOTATION_PREFILL && QUOTATION_PREFILL.id && QUOTATION_PREFILL.status !== 'draft');

        if (isExistingSaved) {
            maxStep = Q_WIZARD_TOTAL;
            startStep = saved && saved.step ? saved.step : 1;
        } else if (saved) {
            startStep = saved.step;
            maxStep = saved.max || saved.step || 1;
        } else if (QUOTATION_PREFILL && QUOTATION_PREFILL.status === 'draft') {
            startStep = parseInt(QUOTATION_PREFILL.wizard_step, 10) || 1;
            maxStep = startStep;
        }

        startStep = Math.max(1, Math.min(Q_WIZARD_TOTAL, startStep));
        maxStep = Math.max(1, Math.min(Q_WIZARD_TOTAL, maxStep));
        if (startStep > maxStep) {
            maxStep = startStep;
        }

        qWizardCurrent = startStep;
        qWizardMax = maxStep;
        syncUnlockedWizardSections();
        ensureWizardSectionsReady();
        updateWizardStepperUi({ save: false });

        if (Q_WIZARD_SCROLL_MODE) {
            initWizardScrollSpy();
            expandWizardSection(startStep);
            window.setTimeout(function () {
                scrollToWizardStep(startStep, 'auto');
            }, 120);
        } else {
            setWizardStep(startStep, false);
        }
    }

    function initQuotationWizard() {
        if (!$('#qWizard').length) {
            return;
        }
        if (Q_WIZARD_SCROLL_MODE) {
            qWizardMax = Math.max(1, qWizardMax || 1);
            syncUnlockedWizardSections();
            syncWizardStickyOffset();
            initWizardStickyStepper();
            $(window).off('resize.qWizardSticky').on('resize.qWizardSticky', function () {
                syncWizardStickyOffset();
            });
        }
        updateWizardStepperUi({ save: false });
        if (!Q_WIZARD_SCROLL_MODE) {
            $('#qWizardNext').on('click', function () {
                setWizardStep(qWizardCurrent + 1);
            });
            $('#qWizardPrev').on('click', function () {
                setWizardStep(qWizardCurrent - 1, false);
            });
        }
        $(document).on('click', '.q-section-next-btn', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var from = parseInt($(this).attr('data-q-next-from'), 10) || qWizardCurrent;
            var advanced = advanceWizardFrom(from);
            // Explicit Itinerary → Next trigger (in addition to onWizardStepShown(5)).
            if (advanced && from === 4) {
                window.setTimeout(function () {
                    maybeAutoGenerateInclusionsExclusions();
                }, 450);
            }
        });
        $(document).on('click', '.q-qty-btn', function () {
            var targetId = String($(this).attr('data-qty-target') || '');
            var dir = parseInt($(this).attr('data-qty-dir'), 10) || 0;
            var $input = $('#' + targetId);
            if (!$input.length || !dir) {
                return;
            }
            var min = parseInt($input.attr('min'), 10);
            if (isNaN(min)) min = 0;
            var maxAttr = $input.attr('max');
            var max = maxAttr != null && maxAttr !== '' ? parseInt(maxAttr, 10) : null;
            var val = parseInt($input.val(), 10);
            if (isNaN(val)) val = min;
            val += dir;
            if (val < min) val = min;
            if (max != null && !isNaN(max) && val > max) val = max;
            $input.val(val).trigger('change').trigger('input');
        });
        $(document).on('click', '.q-stepper-item:not(.is-locked)', function () {
            var target = parseInt($(this).data('qStep'), 10);
            if (!target) {
                return;
            }
            if (target > qWizardMax) {
                $(this).blur();
                return;
            }
            if (target === qWizardCurrent && Q_WIZARD_SCROLL_MODE) {
                scrollToWizardStep(target);
                $(this).blur();
                return;
            }
            if (!Q_WIZARD_SCROLL_MODE && target > qWizardCurrent && !validateWizardStep(qWizardCurrent)) {
                $(this).blur();
                return;
            }
            setWizardStep(target, true);
            $(this).blur();
        });
    }

    /* ------------------------------------------------------------------ */
    /* Destination picker                                                  */
    /* ------------------------------------------------------------------ */
    function initDestinationPicker() {
        var $picker = $('#qDestPicker');
        var $input = $('#qDestinationInput');
        var $menu = $picker.find('.js-q-dest-menu');
        var $toggle = $picker.find('.js-q-dest-toggle');
        if (!$picker.length || !$input.length || !$menu.length) {
            return;
        }

        var destinations = Array.isArray(window.QUOTATION_DESTINATIONS)
            ? window.QUOTATION_DESTINATIONS.slice()
            : [];
        var activeIndex = -1;

        function positionMenu() {
            var rect = $input[0].getBoundingClientRect();
            var viewportH = window.innerHeight || document.documentElement.clientHeight || 0;
            var spaceBelow = viewportH - rect.bottom - 8;
            var spaceAbove = rect.top - 8;
            var maxHeight = 240;
            var openUp = spaceBelow < 160 && spaceAbove > spaceBelow;
            var height = Math.max(120, Math.min(maxHeight, openUp ? spaceAbove : spaceBelow));
            var width = Math.max(rect.width, 220);

            $menu.css({
                position: 'fixed',
                left: rect.left + 'px',
                width: width + 'px',
                maxHeight: height + 'px',
                top: openUp ? 'auto' : (rect.bottom + 4) + 'px',
                bottom: openUp ? (viewportH - rect.top + 4) + 'px' : 'auto',
                zIndex: 2000
            });
        }

        function closeMenu() {
            $menu.hide().empty();
            $picker.removeClass('is-open');
            $input.attr('aria-expanded', 'false');
            activeIndex = -1;
        }

        function openMenu() {
            renderMenu(String($input.val() || ''));
            positionMenu();
            $menu.show();
            $picker.addClass('is-open');
            $input.attr('aria-expanded', 'true');
        }

        function filteredDestinations(query) {
            var q = String(query || '').trim().toLowerCase();
            if (!q) {
                return destinations.slice(0, 50);
            }
            return destinations.filter(function (name) {
                return String(name).toLowerCase().indexOf(q) >= 0;
            }).slice(0, 50);
        }

        function renderMenu(query) {
            var items = filteredDestinations(query);
            $menu.empty();
            activeIndex = -1;

            if (!items.length) {
                var typed = String(query || '').trim();
                if (typed) {
                    $menu.append(
                        $('<div class="q-dest-empty"></div>').html(
                            'No match. Press Enter to use <strong>' + esc(typed) + '</strong>'
                        )
                    );
                } else {
                    $menu.append($('<div class="q-dest-empty"></div>').text('No destinations found'));
                }
                return;
            }

            items.forEach(function (name, index) {
                var $btn = $('<button type="button" class="q-dest-item" role="option"></button>')
                    .attr('data-index', index)
                    .attr('data-value', name)
                    .append($('<i class="fas fa-map-marker-alt"></i>'))
                    .append($('<span></span>').text(name));
                $menu.append($btn);
            });
        }

        function selectDestination(name) {
            $input.val(name).trigger('change').trigger('input');
            closeMenu();
        }

        function highlightActive() {
            var $items = $menu.find('.q-dest-item');
            $items.removeClass('is-active');
            if (activeIndex >= 0 && activeIndex < $items.length) {
                var $active = $items.eq(activeIndex).addClass('is-active');
                var el = $active.get(0);
                if (el && el.scrollIntoView) {
                    el.scrollIntoView({ block: 'nearest' });
                }
            }
        }

        $input.on('focus', function () {
            openMenu();
        });

        $input.on('input', function () {
            openMenu();
        });

        $toggle.on('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if ($menu.is(':visible')) {
                closeMenu();
            } else {
                $input.trigger('focus');
                openMenu();
            }
        });

        $menu.on('mousedown', '.q-dest-item', function (e) {
            e.preventDefault();
            selectDestination(String($(this).data('value') || ''));
        });

        $input.on('keydown', function (e) {
            var $items = $menu.find('.q-dest-item');
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (!$menu.is(':visible')) {
                    openMenu();
                }
                activeIndex = Math.min($items.length - 1, activeIndex + 1);
                highlightActive();
                return;
            }
            if (e.key === 'ArrowUp') {
                e.preventDefault();
                activeIndex = Math.max(0, activeIndex - 1);
                highlightActive();
                return;
            }
            if (e.key === 'Enter') {
                if ($menu.is(':visible') && activeIndex >= 0 && activeIndex < $items.length) {
                    e.preventDefault();
                    selectDestination(String($items.eq(activeIndex).data('value') || ''));
                    return;
                }
                closeMenu();
                return;
            }
            if (e.key === 'Escape') {
                closeMenu();
            }
        });

        $(document).on('mousedown.qDestPicker', function (e) {
            if (!$(e.target).closest('#qDestPicker, .js-q-dest-menu').length) {
                closeMenu();
            }
        });

        function onViewportChange() {
            if ($menu.is(':visible')) {
                positionMenu();
            }
        }

        $(window).on('resize.qDestPicker', onViewportChange);
        document.addEventListener('scroll', onViewportChange, true);
    }

    /* ------------------------------------------------------------------ */
    /* Wire events                                                         */
    /* ------------------------------------------------------------------ */
    $(function () {
        initQuotationWizard();
        initRichEditors();
        scheduleSyncReturnAirfareInclusion();
        initLeadLookup();
        initDestinationPicker();
        initPackageSuggest();
        initAISuggestDay();
        initAISuggestItinerary();
        initPreviewInlineEditing();
        initQuotationDatePickers();
        initFlightJourneySortable();

        function addFlightSegment(data, opts) {
            opts = opts || {};
            var rowData = normalizeFlightData(data || {});
            // Always create an independent flight card (never append into Direct/Connecting cards).
            // Connecting multi-leg cards come from flight search / OCR via appendFlightJourneyCard(rows).
            rowData.journey_start = true;
            rowData.journey_uid = rowData.journey_uid || nextFlightJourneyUid();
            appendFlightJourneyCard([rowData], {
                label: rowData.journey_label || opts.label || '',
                journey_uid: rowData.journey_uid
            });
            qInitSupplierSelect2In($('#qFlightRows'));
            initQuotationDatePickers($('#qFlightRows'));
            renumberFlightRows();
            refreshFlightLayovers();
            refreshFlightJourneyTypes();
            recalcCosts();
            scheduleSyncReturnAirfareInclusion();
            saveFormDraftToStorage();
        }

        $('#qAddFlight').on('click', function () {
            addFlightSegment({});
        });

        $('#qAddFlightSegment').on('click', function () {
            addFlightSegment({ journey_start: true });
        });

        function setFlightActionActive($el) {
            var $actions = $('.q-flight-actions .q-flight-btn');
            $actions.removeClass('is-active q-flight-btn-red').addClass('q-flight-btn-outline');
            $el.removeClass('q-flight-btn-outline').addClass('q-flight-btn-red is-active');
        }
        $(document).on('click', '.q-flight-actions .q-flight-btn', function () {
            setFlightActionActive($(this));
        });
        window.qQuotationAddFlightRow = function (data) {
            addFlightSegment(data || {});
        };
        window.qQuotationAddFlightJourney = function (rows, opts) {
            opts = opts || {};
            rows = rows || [];
            var journeyUid = String(opts.journey_uid || '').trim() || nextFlightJourneyUid();
            rows = rows.map(function (row, idx) {
                row = normalizeFlightData(row || {});
                row.journey_uid = journeyUid;
                row.journey_start = idx === 0;
                return row;
            });
            appendFlightJourneyCard(rows, $.extend({}, opts, { journey_uid: journeyUid }));
            qInitSupplierSelect2In($('#qFlightRows'));
            initQuotationDatePickers($('#qFlightRows'));
            renumberFlightRows();
            refreshFlightLayovers();
            refreshFlightJourneyTypes();
            recalcCosts();
            scheduleSyncReturnAirfareInclusion();
        };

        $('#qFlightOcrDrop').on('click', function () {
            this.focus();
        });
        $('#qFlightOcrBar').on('click', function (e) {
            if ($(e.target).closest('#qFlightOcrUploadBtn, #qFlightOcrClear, #qFlightOcrFile').length) {
                return;
            }
            $('#qFlightOcrDrop').trigger('focus');
        });
        $('#qFlightOcrClear').on('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            flightOcrClearPreview();
            flightOcrSetBusy(false);
            flightOcrSetStatus('', false);
            $('#qFlightOcrDrop').trigger('focus');
        });
        $('#qFlightOcrUploadBtn').on('click', function () {
            $('#qFlightOcrFile').trigger('click');
        });
        $('#qFlightOcrFile').on('change', function () {
            var file = this.files && this.files[0];
            if (file) {
                flightOcrReadFile(file);
            }
        });
        $('#qFlightOcrBar').on('dragover', function (e) {
            e.preventDefault();
            $('#qFlightOcrBar').addClass('is-drag');
        }).on('dragleave drop', function (e) {
            e.preventDefault();
            $('#qFlightOcrBar').removeClass('is-drag');
            if (e.type !== 'drop') {
                return;
            }
            var file = e.originalEvent && e.originalEvent.dataTransfer && e.originalEvent.dataTransfer.files[0];
            if (file) {
                flightOcrReadFile(file);
            }
        });
        $(document).on('paste.flightOcr', function (e) {
            if (!flightOcrSectionVisible() || $('#qFlightOcrModal').hasClass('show') || $('#qHotelOcrModal').hasClass('show')) {
                return;
            }
            if ($(e.target).closest('input, textarea, select, [contenteditable="true"]').length) {
                return;
            }
            var file = flightOcrFileFromClipboard(e);
            if (!file) {
                return;
            }
            e.preventDefault();
            flightOcrReadFile(file);
        });
        $(document).on('click', '#qFlightOcrTable .ocr-f-remove', function () {
            $(this).closest('tr').remove();
        });
        $('#qFlightOcrApply').on('click', function () {
            applyFlightOcrRows();
        });

        window.qQuotationAddHotelRow = function (data) {
            ensureHotelCategoriesReady();
            var $panel = getHotelCategoryPanels().filter('[data-cat-id="' + qActiveHotelCategoryId + '"]').first();
            if (!$panel.length) {
                $panel = getHotelCategoryPanels().first();
            }
            var rowData = data || {};
            if (!rowData.checkin && !rowData.check_in) {
                rowData = $.extend({}, buildNewHotelRowDefaults($panel), rowData);
            }
            var $row = $(hotelRowHtml(rowData));
            $panel.find('.q-hotel-rows').append($row);
            initHotelRow($row);
            qInitSupplierSelect2($row.find('.h-supplier'), { placeholder: 'Select' });
            syncHotelCheckoutFromNights($row);
            recalcCosts();
            saveFormDraftToStorage();
            scheduleItineraryMetaFromHotels();
            scheduleSyncReturnAirfareInclusion();
        };
        $(document).on('input change', '#qFlightRows .f-from, #qFlightRows .f-to, #qFlightRows .f-dep-date, #qFlightRows .f-dep-time, #qFlightRows .f-arr-date, #qFlightRows .f-arr-time', function () {
            refreshFlightLayovers();
            if ($(this).hasClass('f-from') || $(this).hasClass('f-to')) {
                scheduleSyncReturnAirfareInclusion(true);
                refreshPricingSupplierNames();
            }
        });

        $(document).on('input change', '.q-hotel-rows .h-name', function () {
            refreshPricingSupplierNames();
            saveFormDraftToStorage();
        });

        $(document).on('change', '#qFlightRows .f-supplier', function () {
            var $sel = $(this);
            var prev = $sel.data('prevSupplierVal');
            if (typeof prev === 'undefined') {
                prev = '';
            }
            if (String($sel.val() || '') === '__create__') {
                var typedFlightName = qReadSupplierSearchTerm($sel);
                $sel.val(prev || '').trigger('change.select2');
                openFlightSupplierCreateModal($sel, typedFlightName);
                return;
            }
            $sel.data('prevSupplierVal', $sel.val() || '');
            refreshPricingSupplierNames();
            saveFormDraftToStorage();
        });

        $(document).on('focus', '#qFlightRows .f-supplier', function () {
            $(this).data('prevSupplierVal', $(this).val() || '');
        });

        window.qOnFlightSupplierCreated = function (payload) {
            payload = payload || {};
            var id = parseInt(payload.id, 10) || 0;
            var name = String(payload.name || '').trim();
            if (id < 1 || !name) {
                return;
            }
            upsertFlightSupplierInList(id, name);
            // Also surface in hotel/itinerary supplier list when useful later.
            upsertHotelSupplierInList(id, name);
            refreshItinerarySupplierSelect();
            var prefer = {
                $el: qFlightSupplierCreateTarget,
                id: id,
                name: name
            };
            refreshAllFlightSupplierSelects(prefer);
            qFlightSupplierCreateTarget = null;
            window.qSupplierCreateContext = 'mail';
            refreshPricingSupplierNames();
            saveFormDraftToStorage();
        };

        window.qOnItinerarySupplierCreated = function (payload) {
            payload = payload || {};
            var id = parseInt(payload.id, 10) || 0;
            var name = String(payload.name || '').trim();
            if (id < 1 || !name) {
                return;
            }
            upsertHotelSupplierInList(id, name);
            refreshItinerarySupplierSelect({
                $el: qItinerarySupplierCreateTarget,
                id: id,
                name: name
            });
            refreshAllHotelSupplierSelects();
            qItinerarySupplierCreateTarget = null;
            window.qSupplierCreateContext = 'mail';
            refreshPricingSupplierNames();
            saveFormDraftToStorage();
        };

        window.qOnHotelSupplierCreated = function (payload) {
            payload = payload || {};
            var id = parseInt(payload.id, 10) || 0;
            var name = String(payload.name || '').trim();
            if (id < 1 || !name) {
                return;
            }
            upsertHotelSupplierInList(id, name);
            refreshItinerarySupplierSelect();
            refreshAllHotelSupplierSelects({
                $el: qHotelSupplierCreateTarget,
                id: id,
                name: name
            });
            qHotelSupplierCreateTarget = null;
            window.qSupplierCreateContext = 'mail';
            refreshPricingSupplierNames();
            saveFormDraftToStorage();
        };

        $(document).on('change', '.q-hotel-rows .h-supplier', function () {
            var $sel = $(this);
            var prev = $sel.data('prevSupplierVal');
            if (typeof prev === 'undefined') {
                prev = '';
            }
            if (String($sel.val() || '') === '__create__') {
                var typedHotelName = qReadSupplierSearchTerm($sel);
                $sel.val(prev || '').trigger('change.select2');
                openHotelSupplierCreateModal($sel, typedHotelName);
                return;
            }
            $sel.data('prevSupplierVal', $sel.val() || '');
            refreshPricingSupplierNames();
            saveFormDraftToStorage();
        });

        $(document).on('focus', '.q-hotel-rows .h-supplier', function () {
            $(this).data('prevSupplierVal', $(this).val() || '');
        });

        $(document).on('change', '#qItinerarySupplierRows .q-itin-supplier', function () {
            var $sel = $(this);
            var prev = $sel.data('prevSupplierVal');
            if (typeof prev === 'undefined') {
                prev = '';
            }
            if (String($sel.val() || '') === '__create__') {
                var typedItinName = qReadSupplierSearchTerm($sel);
                $sel.val(prev || '').trigger('change.select2');
                openItinerarySupplierCreateModal($sel, typedItinName);
                return;
            }
            $sel.data('prevSupplierVal', $sel.val() || '');
            refreshPricingSupplierNames();
            saveFormDraftToStorage();
        });

        $(document).on('focus', '#qItinerarySupplierRows .q-itin-supplier', function () {
            $(this).data('prevSupplierVal', $(this).val() || '');
        });

        $(document).on('input change', '#qItinerarySupplierRows .q-itin-rate', function () {
            recalcCosts();
            saveFormDraftToStorage();
        });

        $('#qAddItinerarySupplier').on('click', function () {
            addItinerarySupplierRow({});
            recalcCosts();
            saveFormDraftToStorage();
        });

        $(document).on('click', '.q-itin-supplier-remove', function () {
            var $rows = $('#qItinerarySupplierRows .q-itin-supplier-row');
            if ($rows.length <= 1) {
                return;
            }
            var $row = $(this).closest('.q-itin-supplier-row');
            qDestroySupplierSelect2($row.find('.q-itin-supplier'));
            $row.remove();
            refreshItinerarySupplierRemoveState();
            recalcCosts();
            saveFormDraftToStorage();
        });

        $('#qSupplierCreateModal').on('shown.bs.modal', function () {
            qApplyPendingSupplierCreateName();
        });

        $('#qSupplierCreateModal').on('hidden.bs.modal', function () {
            qPendingSupplierCreateName = '';
            if (window.qSupplierCreateContext === 'flight'
                || window.qSupplierCreateContext === 'itinerary'
                || window.qSupplierCreateContext === 'hotel') {
                window.qSupplierCreateContext = 'mail';
            }
            qFlightSupplierCreateTarget = null;
            qItinerarySupplierCreateTarget = null;
            qHotelSupplierCreateTarget = null;
        });

        $(document).on('click', '.q-flight-swap', function () {
            var $row = $(this).closest('.q-flight-row');
            var $from = $row.find('.f-from');
            var $to = $row.find('.f-to');
            var tmp = $from.val();
            $from.val($to.val());
            $to.val(tmp);
            refreshFlightLayovers();
        });
        $('#qSearchTrain').on('click', function () { alert('Live train search is not configured. Use "Add Flight /Train" to enter details manually.'); });
        $('#qAddHotelCategory').on('click', function () {
            if (getHotelCategoryPanels().length >= Q_MAX_HOTEL_OPTIONS) {
                refreshHotelCategoryTabs();
                return;
            }
            addHotelCategory();
            saveFormDraftToStorage();
        });
        $(document).on('click', '.q-hotel-add-btn', function () {
            var $panel = $(this).closest('.q-hotel-category');
            if (!$panel.length) {
                $panel = getHotelCategoryPanels().filter('.is-active').first();
            }
            if (!$panel.length) {
                $panel = getHotelCategoryPanels().first();
            }
            if (!$panel.length) {
                addHotelCategory();
                $panel = getHotelCategoryPanels().first();
            }
            qActiveHotelCategoryId = String($panel.attr('data-cat-id') || '');
            refreshHotelCategoryTabs();
            var $row = $(hotelRowHtml(buildNewHotelRowDefaults($panel)));
            $panel.find('.q-hotel-rows').append($row);
            initHotelRow($row);
            qInitSupplierSelect2($row.find('.h-supplier'), { placeholder: 'Select' });
            syncHotelCheckoutFromNights($row);
            renderPricingSheets();
            saveFormDraftToStorage();
        });

        $(document).on('click', '.q-hotel-ocr-drop', function () {
            hotelOcrBindContext($(this));
            this.focus();
        });
        $(document).on('click', '.q-hotel-ocr-bar', function (e) {
            if ($(e.target).closest('.q-hotel-ocr-upload, .q-hotel-ocr-clear, .q-hotel-ocr-file').length) {
                return;
            }
            var ui = hotelOcrBindContext($(this));
            ui.drop.trigger('focus');
        });
        $(document).on('click', '.q-hotel-ocr-clear', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var ui = hotelOcrBindContext($(this));
            hotelOcrClearPreview($(this));
            hotelOcrSetBusy(false);
            hotelOcrSetStatus('', false);
            ui.drop.trigger('focus');
        });
        $(document).on('click', '.q-hotel-ocr-upload', function () {
            var ui = hotelOcrBindContext($(this));
            ui.file.trigger('click');
        });
        $(document).on('change', '.q-hotel-ocr-file', function () {
            hotelOcrBindContext($(this));
            var file = this.files && this.files[0];
            if (file) {
                hotelOcrReadFile(file);
            }
        });
        $(document).on('dragover', '.q-hotel-ocr-bar', function (e) {
            e.preventDefault();
            hotelOcrBindContext($(this)).bar.addClass('is-drag');
        });
        $(document).on('dragleave drop', '.q-hotel-ocr-bar', function (e) {
            e.preventDefault();
            var ui = hotelOcrBindContext($(this));
            ui.bar.removeClass('is-drag');
            if (e.type !== 'drop') {
                return;
            }
            var file = e.originalEvent && e.originalEvent.dataTransfer && e.originalEvent.dataTransfer.files[0];
            if (file) {
                hotelOcrReadFile(file);
            }
        });
        $(document).on('paste', function (e) {
            if (!hotelOcrSectionVisible() || $('#qHotelOcrModal').hasClass('show') || $('#qFlightOcrModal').hasClass('show')) {
                return;
            }
            if ($(e.target).closest('input, textarea, select, [contenteditable="true"]').length) {
                return;
            }
            var file = hotelOcrFileFromClipboard(e);
            if (!file) {
                return;
            }
            e.preventDefault();
            hotelOcrBindContext(getActiveHotelCategoryPanel());
            hotelOcrReadFile(file);
        });
        $(document).on('focusin', '#qHotelCategories .q-hotel-category', function () {
            var id = String($(this).attr('data-cat-id') || '');
            if (!id || id === String(qActiveHotelCategoryId || '')) {
                return;
            }
            qActiveHotelCategoryId = id;
            getHotelCategoryPanels().removeClass('is-active');
            $(this).addClass('is-active');
            $('#qPricingSheetsHost .q-pricing-option-sheet').removeClass('is-active');
            $('#qPricingSheetsHost .q-pricing-option-sheet').filter(function () {
                return String($(this).attr('data-cat-id') || '') === id;
            }).addClass('is-active');
        });
        $(document).on('click', '#qHotelOcrTable .ocr-remove', function () {
            $(this).closest('tr').remove();
        });
        $(document).on('input', '#qHotelOcrTable .ocr-city, #qHotelOcrTable .ocr-hotel', function () {
            var $tr = $(this).closest('tr');
            $tr.removeAttr('data-hotel-id').removeAttr('data-star');
            $tr.find('.ocr-hotel-note').text('');
            if ($(this).hasClass('ocr-city')) {
                $tr.removeAttr('data-city-id');
                $tr.find('.ocr-city-note').text('');
            }
        });
        $(document).on('blur', '#qHotelOcrTable .ocr-city, #qHotelOcrTable .ocr-hotel', function () {
            matchHotelOcrReviewRow($(this).closest('tr'));
        });
        $(document).on('blur change', '#qHotelOcrTable .ocr-checkin, #qHotelOcrTable .ocr-checkout', function () {
            syncHotelOcrReviewNights($(this).closest('tr'));
        });
        $('#qHotelOcrApply').on('click', function () {
            applyHotelOcrRows();
        });

        $('#qUploadDocBtn').on('click', function () {
            qDocOpenPicker();
        });
        $('#qDocUploadDrop').on('click', function () {
            $('#qUploadDocFile').trigger('click');
        }).on('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                $('#qUploadDocFile').trigger('click');
            }
        });
        $('#qUploadDocFile').on('change', function () {
            var file = this.files && this.files[0];
            if (file) {
                if (!$('#qDocUploadModal').hasClass('show')) {
                    qDocOpenPicker();
                }
                qDocUploadFile(file);
            }
        });
        $('#qDocUploadRetryBtn').on('click', function () {
            if (!qDocLastFile) {
                qDocShowError('No previous file to retry. Please choose a document again.');
                return;
            }
            qDocUploadFile(qDocLastFile);
        });
        $('#qDocUploadDrop').on('dragenter dragover', function (e) {
            e.preventDefault();
            e.stopPropagation();
            $(this).addClass('is-drag');
        }).on('dragleave drop', function (e) {
            e.preventDefault();
            e.stopPropagation();
            $(this).removeClass('is-drag');
            if (e.type === 'drop') {
                var dt = e.originalEvent && e.originalEvent.dataTransfer;
                var file = dt && dt.files && dt.files[0];
                if (file) {
                    qDocUploadFile(file);
                }
            }
        });
        $('#qDocUploadAgain').on('click', function () {
            if (qDocReviewDirty && !qDocReviewApplied) {
                if (!window.confirm('Discard current review edits and upload another document?')) {
                    return;
                }
            }
            qDocResetModalToPick();
        });
        $('#qDocUploadApply').on('click', function () {
            qDocApplyToQuotation();
        });
        $(document).on('click', '#qDocItineraryList .q-doc-day-remove', function () {
            var $row = $(this).closest('.q-doc-day-row');
            var $ta = $row.find('.q-doc-day-desc');
            if ($.fn.summernote && $ta.data('summernote')) {
                try { $ta.summernote('destroy'); } catch (e) { /* ignore */ }
            }
            $row.remove();
            $('#qDocCountItinerary').text(String($('#qDocItineraryList .q-doc-day-row').length));
            qDocMarkDirty();
        });
        $(document).on('click', '#qDocHotelTable .q-doc-h-remove', function () {
            $(this).closest('tr').remove();
            var n = $('#qDocHotelTable tbody tr').length;
            $('#qDocCountHotels').text(String(n));
            if (!n) {
                $('#qDocHotelTable').closest('.table-responsive').addClass('d-none');
                $('#qDocHotelsEmpty').removeClass('d-none');
            }
            qDocMarkDirty();
        });
        $(document).on('click', '#qDocInclusionsList .q-doc-line-remove, #qDocExclusionsList .q-doc-line-remove, #qDocTermsList .q-doc-line-remove', function () {
            var $list = $(this).closest('#qDocInclusionsList, #qDocExclusionsList, #qDocTermsList');
            $(this).closest('.q-doc-line-row').remove();
            if ($list.is('#qDocInclusionsList')) {
                $('#qDocCountInclusions').text(String($list.find('.q-doc-line-row').length));
            } else if ($list.is('#qDocExclusionsList')) {
                $('#qDocCountExclusions').text(String($list.find('.q-doc-line-row').length));
            } else {
                $('#qDocCountTerms').text(String($list.find('.q-doc-line-row').length));
            }
            qDocMarkDirty();
        });
        $('#qDocAddInclusion').on('click', function () {
            $('#qDocInclusionsList .q-doc-incl-empty').remove();
            $('#qDocInclusionsList').append(qDocListItemHtml(''));
            $('#qDocCountInclusions').text(String($('#qDocInclusionsList .q-doc-line-row').length));
            qDocMarkDirty();
        });
        $('#qDocAddExclusion').on('click', function () {
            $('#qDocExclusionsList .q-doc-excl-empty').remove();
            $('#qDocExclusionsList').append(qDocListItemHtml(''));
            $('#qDocCountExclusions').text(String($('#qDocExclusionsList .q-doc-line-row').length));
            qDocMarkDirty();
        });
        $('#qDocAddTerm').on('click', function () {
            $('#qDocTermsList .q-doc-terms-empty').remove();
            $('#qDocTermsList').append(qDocListItemHtml(''));
            $('#qDocCountTerms').text(String($('#qDocTermsList .q-doc-line-row').length));
            qDocMarkDirty();
        });

        $(document).on('click', '#qDocUploadModal [data-q-doc-toggle]', function (e) {
            e.preventDefault();
            $(this).closest('.q-doc-sec').toggleClass('is-collapsed');
        });

        $(document).on('input change', '#qDocUploadStepReview input, #qDocUploadStepReview select, #qDocUploadStepReview textarea', function () {
            qDocMarkDirty();
        });

        $('#qDocUploadModal').on('hide.bs.modal', function (e) {
            if ($('#qDocUploadStepReview').hasClass('d-none')) {
                return;
            }
            if (qDocReviewDirty && !qDocReviewApplied) {
                if (!window.confirm('You have unsaved review edits. Close without applying them to the quotation?')) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                }
            }
        }).on('hidden.bs.modal', function () {
            qDocResetModalToPick();
        });

        $(document).on('click', '#qHotelCategories .q-hotel-step-btn', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var step = parseInt($(this).attr('data-hotel-step'), 10) || 0;
            var $control = $(this).closest('.q-hotel-stepper-control');
            var $input = $control.find('input.h-rooms, input.h-nights').first();
            if (!$input.length) {
                $input = $(this).closest('.q-hotel-field').find('input.h-rooms, input.h-nights').first();
            }
            if (!$input.length) {
                return;
            }
            var min = parseInt($input.attr('min'), 10);
            if (isNaN(min)) {
                min = 0;
            }
            var cur = parseInt($input.val(), 10);
            if (isNaN(cur)) {
                cur = 0;
            }
            var next = Math.max(min, cur + step);
            $input.val(String(next)).trigger('change');
            if ($input.hasClass('h-nights')) {
                // change handler already recalculates checkout and syncs across options.
                syncHotelCheckoutFromNights($input.closest('.q-hotel-row'));
            } else {
                $input.trigger('input');
            }
            renderPricingSheets();
            saveFormDraftToStorage();
        });
        $(document).on('click', '.q-hotel-option-star', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var $panel = $(this).closest('.q-hotel-category');
            if (!$panel.length) {
                ensureHotelCategoriesReady();
                $panel = getActiveHotelCategoryPanel();
            }
            if (!$panel.length) {
                return;
            }
            qActiveHotelCategoryId = String($panel.attr('data-cat-id') || qActiveHotelCategoryId || '');
            var clicked = normalizeOptionStar($(this).attr('data-star'));
            if (!clicked) {
                return;
            }
            var current = getHotelOptionStar($panel);
            setHotelOptionStar($panel, current === clicked ? '' : clicked);
            syncHotelOptionStarUi($panel);
            refreshHotelCategoryTabs();
            refreshPricingOptionTitles();
            saveFormDraftToStorage();
        });
        $(document).on('mouseenter', '.q-hotel-option-star', function () {
            var $wrap = $(this).closest('.q-hotel-option-stars');
            var hoverN = parseInt($(this).attr('data-star'), 10) || 0;
            $wrap.addClass('is-hovering');
            $wrap.find('.q-hotel-option-star').each(function () {
                var n = parseInt($(this).attr('data-star'), 10) || 0;
                $(this).toggleClass('is-hover', n > 0 && n <= hoverN);
            });
        });
        $(document).on('mouseleave', '.q-hotel-option-stars', function () {
            $(this).removeClass('is-hovering').find('.q-hotel-option-star').removeClass('is-hover');
        });
        $(document).on('input', '.q-hotel-cat-label', function () {
            refreshHotelCategoryTabs();
            renderPricingSheets();
            saveFormDraftToStorage();
        });
        $(document).on('click', '.q-hotel-remove-option-btn', function () {
            if (getHotelCategoryPanels().length <= 1) {
                qCrmToast('At least one hotel option is required.', 'error');
                return;
            }
            var $panel = $(this).closest('.q-hotel-category');
            if (!$panel.length) {
                qCrmToast('No hotel option was found to remove.', 'error');
                return;
            }
            qCrmConfirm({
                title: 'Remove Hotel Option?',
                message: 'Are you sure you want to remove this hotel option and all its associated hotel details? This action cannot be undone.',
                confirmText: 'Yes, Remove',
                cancelText: 'Cancel',
                variant: 'danger',
                icon: 'fas fa-trash-alt'
            }).then(function (ok) {
                if (!ok) {
                    return;
                }
                try {
                    var removedId = String($panel.attr('data-cat-id') || '');
                    snapshotPricingSheets();
                    $panel.remove();
                    if (qPricingOptionsState[removedId]) {
                        delete qPricingOptionsState[removedId];
                    }
                    renumberHotelCategoryLabels();
                    if (qActiveHotelCategoryId === removedId || !getHotelCategoryPanels().filter('[data-cat-id="' + String(qActiveHotelCategoryId).replace(/"/g, '\\"') + '"]').length) {
                        qActiveHotelCategoryId = String(getHotelCategoryPanels().first().attr('data-cat-id') || '');
                    }
                    refreshHotelCategoryTabs();
                    renderPricingSheets();
                    scheduleItineraryMetaFromHotels();
                    recalcCosts();
                    saveFormDraftToStorage();
                    qCrmToast('Hotel option removed successfully.', 'success');
                } catch (err) {
                    if (window.console && console.error) {
                        console.error(err);
                    }
                    qCrmToast('Could not remove the hotel option. Please try again.', 'error');
                }
            });
        });
        $(document).on('click', '.q-set-active-pricing', function () {
            setActiveHotelCategory($(this).attr('data-cat-id'));
            saveFormDraftToStorage();
        });
        $(document).on('click', '.q-add-cost-row', function () {
            var $sheet = $(this).closest('.q-pricing-option-sheet');
            var id = String($sheet.attr('data-cat-id') || '');
            if (!id) {
                var $active = getActivePricingSheet();
                id = String($active.attr('data-cat-id') || '');
            }
            if (!id) {
                return;
            }
            openExtraCostModal(id);
        });
        $(document).on('click', '#qPricingSheetsHost .q-pricing-supplier-remove', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if ($(this).hasClass('q-custom-cost-remove')) {
                return;
            }
            var $cell = $(this).closest('.q-pricing-amount-cell');
            var key = String($cell.attr('data-cost-key') || '');
            var sourceIndex = $cell.attr('data-source-index');
            var catId = String($cell.closest('.q-pricing-option-sheet').attr('data-cat-id') || '');
            if (!key || sourceIndex == null || sourceIndex === '') {
                return;
            }
            if (!removePricingSupplierSource(key, sourceIndex, catId)) {
                return;
            }
            renderPricingSheets({ skipSnapshot: true });
            recalcCosts();
            saveFormDraftToStorage();
        });
        $(document).on('click', '#qPricingSheetsHost .q-profit-clear', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var $sheet = $(this).closest('.q-pricing-option-sheet');
            if (!$sheet.length) {
                return;
            }
            $sheet.find('.q-sheet-profit-percent, .q-sheet-profit-amount').val('');
            $sheet.attr('data-profit-source', '');
            $sheet.find('.q-sheet-profit-percent').trigger('change');
            recalcCosts();
            saveFormDraftToStorage();
        });
        $(document).on('submit', '#qExtraCostForm', function (e) {
            e.preventDefault();
            saveExtraCostFromModal();
        });
        $(document).on('shown.bs.modal', '#qExtraCostModal', function () {
            $('#qExtraCostName').trigger('focus');
        });
        $(document).on('hidden.bs.modal', '#qExtraCostModal', function () {
            qExtraCostTargetCatId = '';
            $('#qExtraCostForm')[0].reset();
            $('#qExtraCostError').addClass('d-none').text('');
        });
        $(document).on('input change', '#qFlightRows input, #qFlightRows select, #qHotelCategories input, #qHotelCategories select, #qItineraryDays .q-day-title, #qItineraryDays .q-day-overnight, #qItineraryDays .q-day-meal, #q_nights, #q_tentative_date', function () {
            if (isQuotationSupplierSearchField(this)) {
                return;
            }
            scheduleSyncReturnAirfareInclusion(true);
        });
        $(document).on('focusin', '#qFlightRows, #qHotelCategories, #qItineraryDays, #q_nights, #q_tentative_date', function () {
            scheduleSyncReturnAirfareInclusion(true);
        });
        $(document).on('blur', '#qed_inclusion, #qbody_inclusion .note-editable', function () {
            scheduleSyncReturnAirfareInclusion(true);
        });
        $(document).on('click', '.q-inclusions-section .q-section-accordion-head, .q-inclusions-section .q-terms-item-head[data-target="#qbody_inclusion"]', function () {
            window.setTimeout(function () {
                syncReturnAirfareInclusion(true);
            }, 80);
        });
        $(document).on('input change', '#qHotelCategories .q-hotel-row input, #qHotelCategories .q-hotel-row select', function () {
            // Typing in Select2 supplier search must not snapshot the whole quotation.
            if (isQuotationSupplierSearchField(this)) {
                return;
            }
            saveFormDraftToStorage();
            scheduleItineraryMetaFromHotels();
        });

        // Meal / Overnight Stay: click to edit inline; hotel sync still refreshes on hotel changes.
        $(document).on('click', '#qItineraryDays .q-day-meta-card', function (e) {
            e.preventDefault();
            e.stopPropagation();
            beginDayMetaEdit($(this));
        });
        $(document).on('keydown', '#qItineraryDays .q-day-meta-value', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                $(this).trigger('blur');
                return;
            }
            if (e.key === 'Escape') {
                e.preventDefault();
                var $el = $(this);
                var $card = $el.closest('.q-day-card');
                var kind = $el.closest('.q-day-meta-card').attr('data-meta');
                var restore = kind === 'meal'
                    ? String($card.find('.q-day-meal').val() || '')
                    : String($card.find('.q-day-overnight').val() || '');
                $el.removeAttr('contenteditable').removeClass('is-editing')
                    .text(restore || '—').toggleClass('is-empty', !restore);
            }
        });
        $(document).on('blur', '#qItineraryDays .q-day-meta-value', function () {
            if ($(this).attr('contenteditable') === 'true' || $(this).hasClass('is-editing')) {
                commitDayMetaValue($(this));
            }
        });
        $(document).on('input change', '#qFlightRows input, #qFlightRows select', function () {
            if (isQuotationSupplierSearchField(this)) {
                return;
            }
            saveFormDraftToStorage();
        });
        $(window).on('beforeunload', function (e) {
            try {
                saveFormDraftToStorage({ skipAutosave: true });
            } catch (eLocal) {}
            if (quotationDbAutosaveEnabled() && (qDbAutoSave.dirty || qDbAutoSave.pending || qDbAutoSave.inFlight)) {
                try {
                    flushQuotationAutosave({ force: true, keepalive: true });
                } catch (eFlush) {}
                e.preventDefault();
                e.returnValue = 'You have unsaved quotation changes.';
                return e.returnValue;
            }
        });

        $(document).on('visibilitychange', function () {
            if (document.visibilityState === 'hidden' && quotationDbAutosaveEnabled() && qDbAutoSave.dirty) {
                flushQuotationAutosave({ force: true });
            }
        });

        $(document).on('click', '#qAutoSaveStatus.is-failed', function () {
            flushQuotationAutosave({ force: true });
        });

        // Catch edits across all quotation sections (inputs, editors, selects).
        $(document).on('input change', '#quotationForm input, #quotationForm select, #quotationForm textarea', function () {
            if (!qDbAutoSave.ready) {
                return;
            }
            if (isQuotationSupplierSearchField(this)) {
                return;
            }
            scheduleQuotationAutosave();
        });
        $(document).on('summernote.change', '#quotationForm .note-editable, #quotationForm textarea', function () {
            if (!qDbAutoSave.ready) {
                return;
            }
            scheduleQuotationAutosave();
        });
        $(document).on('change input', '[name=destination]', function () {
            hideHotelMenus();
            scheduleSyncReturnAirfareInclusion(true);
        });
        var qHotelCityTimer = null;
        var qHotelNameTimer = null;

        $(document).on('focus click', '.h-city', function () {
            if (qHotelSharedFieldSyncing) {
                return;
            }
            showHotelCitySuggestions($(this).closest('.q-hotel-row'));
        });
        $(document).on('input', '.h-city', function () {
            if (qHotelSharedFieldSyncing) {
                return;
            }
            var $input = $(this);
            var $row = $input.closest('.q-hotel-row');
            // Typing clears resolved master ids on the source row.
            $row.find('.h-city-id').val('');
            $row.find('.h-hotel-id').val('');
            $row.find('.h-star-category').val('');
            // Instant character-by-character mirror (DOM only — no API / autosave here).
            syncHotelSharedStayFieldsAcrossOptions($row, {
                only: ['city', 'city_id', 'country']
            });
            // Debounce city search API only (does not delay visible sync).
            clearTimeout(qHotelCityTimer);
            qHotelCityTimer = setTimeout(function () {
                showHotelCitySuggestions($row);
            }, 250);
            scheduleHotelSharedStayPersist({ delay: 500 });
        });
        $(document).on('mousedown', '.q-hotel-city-pick', function (e) {
            e.preventDefault();
            var $row = $(this).closest('.q-hotel-row');
            var cityId = $(this).data('id');
            var cityName = $(this).attr('data-name') || $(this).text();
            var countryName = $(this).attr('data-country') || '';
            $row.find('.h-city-id').val(cityId);
            $row.find('.h-city').val(cityName);
            if (countryName) {
                $row.find('.h-country').val(countryName);
            }
            hideHotelMenus($row);
            if ($.trim($row.find('.h-name').val())) {
                showHotelNameSuggestions($row);
            }
            syncHotelSharedStayFieldsAcrossOptions($row, {
                only: ['city', 'city_id', 'country']
            });
            scheduleHotelSharedStayPersist({ delay: 0 });
        });

        $(document).on('change', '.h-city', function () {
            if (qHotelSharedFieldSyncing) {
                return;
            }
            var $row = $(this).closest('.q-hotel-row');
            syncHotelSharedStayFieldsAcrossOptions($row, {
                only: ['city', 'city_id', 'country']
            });
            scheduleHotelSharedStayPersist({ delay: 150 });
        });

        $(document).on('mousedown', '.q-hotel-city-create', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var $row = $(this).closest('.q-hotel-row');
            var name = $(this).attr('data-name') || $.trim($row.find('.h-city').val());
            hideHotelMenus($row);
            openQCityCreateModal(name, $row);
        });

        $(document).on('mousedown', '.q-hotel-name-create', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var $row = $(this).closest('.q-hotel-row');
            var name = $(this).attr('data-name') || $.trim($row.find('.h-name').val());
            hideHotelMenus($row);
            openQHotelCreateModal(name, $row);
        });

        $(document).on('change', '#qCityCreateCountry', function () {
            loadQCityCreateStates($(this).val());
        });

        $('#qCityCreateForm').on('submit', function (e) {
            e.preventDefault();
            saveQCityCreateForm();
        });

        $('#qCityCreateModal').on('shown.bs.modal', function () {
            $('#qCityCreateName').trigger('focus');
        }).on('hidden.bs.modal', function () {
            qCityCreateTargetRow = null;
            resetQCityCreateForm();
        });

        $('#qHotelCreateForm').on('submit', function (e) {
            e.preventDefault();
            saveQHotelCreateForm();
        });

        $('#qHotelCreateModal').on('shown.bs.modal', function () {
            $('#qHotelCreateName').trigger('focus');
        }).on('hidden.bs.modal', function () {
            qHotelCreateTargetRow = null;
            resetQHotelCreateForm();
        });

        $(document).on('focus click', '.h-name', function () {
            showHotelNameSuggestions($(this).closest('.q-hotel-row'));
        });
        $(document).on('input', '.h-name', function () {
            var $row = $(this).closest('.q-hotel-row');
            $row.find('.h-hotel-id').val('');
            clearTimeout(qHotelNameTimer);
            qHotelNameTimer = setTimeout(function () {
                showHotelNameSuggestions($row);
            }, 250);
        });
        $(document).on('mousedown', '.q-hotel-name-pick', function (e) {
            e.preventDefault();
            var $row = $(this).closest('.q-hotel-row');
            var hotelId = parseInt($(this).data('id'), 10);
            var cache = getHotelRowCache($row);
            var hotel = (cache.hotels || []).find(function (h) { return parseInt(h.id, 10) === hotelId; });
            if (hotel) {
                applyHotelMasterToRow($row, hotel, { forceFill: true });
                // City may have been filled from the hotel master — keep options aligned.
                syncHotelSharedStayFieldsAcrossOptions($row);
            }
            hideHotelMenus($row);
            recalcCosts();
            saveFormDraftToStorage();
        });

        var qHotelRoomTimer = null;
        var qHotelMealTimer = null;

        $(document).on('focus click', '.h-room', function () {
            showHotelRoomSuggestions($(this).closest('.q-hotel-row'));
        });
        $(document).on('input', '.h-room', function () {
            var $row = $(this).closest('.q-hotel-row');
            clearTimeout(qHotelRoomTimer);
            qHotelRoomTimer = setTimeout(function () {
                showHotelRoomSuggestions($row);
            }, 200);
        });
        $(document).on('mousedown', '.q-hotel-room-pick', function (e) {
            e.preventDefault();
            var $row = $(this).closest('.q-hotel-row');
            var room = $(this).data('room') || {};
            $row.find('.h-room').val(room.type || $(this).find('span').first().text() || '');
            var price = parseFloat(room.price);
            if (!isNaN(price) && price > 0) {
                $row.find('.h-rate').val(Math.round(price));
            }
            hideHotelMenus($row);
            recalcCosts();
            saveFormDraftToStorage();
        });

        $(document).on('focus click', '.h-meal', function () {
            showHotelMealSuggestions($(this).closest('.q-hotel-row'));
        });
        $(document).on('input', '.h-meal', function () {
            var $row = $(this).closest('.q-hotel-row');
            clearTimeout(qHotelMealTimer);
            qHotelMealTimer = setTimeout(function () {
                showHotelMealSuggestions($row);
            }, 200);
        });
        $(document).on('mousedown', '.q-hotel-meal-pick', function (e) {
            e.preventDefault();
            var $row = $(this).closest('.q-hotel-row');
            var meal = $(this).data('meal') || {};
            $row.find('.h-meal').val(meal.name || $(this).find('span').first().text() || '');
            hideHotelMenus($row);
            saveFormDraftToStorage();
            scheduleItineraryMetaFromHotels();
        });

        $(document).on('change input', '.h-nights', function (e) {
            if (qHotelSharedFieldSyncing) {
                return;
            }
            var $row = $(this).closest('.q-hotel-row');
            syncHotelCheckoutFromNights($row);
            // Immediate mirror of nights + derived checkout.
            syncHotelSharedStayFieldsAcrossOptions($row, {
                only: ['nights', 'checkin', 'checkout']
            });
            scheduleHotelSharedStayPersist({
                delay: (e && e.type === 'input') ? 400 : 120,
                itinerary: false
            });
        });

        $(document).on('change', '.h-checkin', function () {
            if (qHotelSharedFieldSyncing) {
                return;
            }
            var $row = $(this).closest('.q-hotel-row');
            var nights = parseInt($row.find('.h-nights').val(), 10);
            if (!isNaN(nights) && nights > 0) {
                syncHotelCheckoutFromNights($row);
            } else {
                syncHotelNightsFromDates($row);
            }
            syncHotelSharedStayFieldsAcrossOptions($row, {
                only: ['nights', 'checkin', 'checkout']
            });
            scheduleHotelSharedStayPersist({ delay: 120, itinerary: false });
        });

        $(document).on('change', '.h-checkout', function () {
            if (qHotelSharedFieldSyncing) {
                return;
            }
            var $row = $(this).closest('.q-hotel-row');
            syncHotelNightsFromDates($row);
            syncHotelSharedStayFieldsAcrossOptions($row, {
                only: ['nights', 'checkin', 'checkout']
            });
            scheduleHotelSharedStayPersist({ delay: 120, itinerary: false });
        });

        $(document).on('click', function (e) {
            if (!$(e.target).closest('.q-hotel-combo').length) {
                hideHotelMenus();
            }
        });

        var pricingNumberSelector = '.q-wizard-step[data-q-step="7"] input[type="number"]';

        function sanitizePricingNumberValue(raw) {
            var value = String(raw == null ? '' : raw);
            value = value.replace(/[^\d.]/g, '');
            var firstDot = value.indexOf('.');
            if (firstDot >= 0) {
                value = value.slice(0, firstDot + 1) + value.slice(firstDot + 1).replace(/\./g, '');
            }
            return value;
        }

        $(document).on('keydown', pricingNumberSelector, function (e) {
            if (e.ctrlKey || e.metaKey || e.altKey) {
                return;
            }
            var key = e.key;
            if (
                key === 'Backspace' || key === 'Delete' || key === 'Tab' || key === 'Escape' ||
                key === 'Enter' || key === 'ArrowLeft' || key === 'ArrowRight' ||
                key === 'ArrowUp' || key === 'ArrowDown' || key === 'Home' || key === 'End'
            ) {
                return;
            }
            if (key === '.' || key === 'Decimal') {
                if (String($(this).val() || '').indexOf('.') >= 0) {
                    e.preventDefault();
                }
                return;
            }
            if (!/^\d$/.test(key)) {
                e.preventDefault();
            }
        });

        $(document).on('input', pricingNumberSelector, function () {
            var $input = $(this);
            var cleaned = sanitizePricingNumberValue($input.val());
            if (String($input.val()) !== cleaned) {
                $input.val(cleaned);
            }
        });

        $(document).on('paste', pricingNumberSelector, function (e) {
            e.preventDefault();
            var pasted = '';
            if (e.originalEvent && e.originalEvent.clipboardData) {
                pasted = e.originalEvent.clipboardData.getData('text');
            } else if (window.clipboardData) {
                pasted = window.clipboardData.getData('Text');
            }
            var cleaned = sanitizePricingNumberValue(pasted);
            var input = this;
            var start = input.selectionStart || 0;
            var end = input.selectionEnd || 0;
            var current = String($(input).val() || '');
            var next = sanitizePricingNumberValue(current.slice(0, start) + cleaned + current.slice(end));
            $(input).val(next).trigger('input');
        });

        $(document).on('input', '.q-cost-synced', function () {
            $(this).attr('data-user-edited', '1');
        });

        $(document).on('input change', '#qPricingSheetsHost input.q-pricing-detail-name, #qPricingSheetsHost input.q-pricing-supplier-name', function () {
            var $input = $(this);
            $input.attr('data-user-edited', '1');
            var val = String($input.val() || '').trim();
            $input.toggleClass('is-empty', val === '');
            $input.attr('title', val);
            var $cell = $input.closest('.q-pricing-amount-cell');
            var hasLabel = String($cell.find('input.q-pricing-detail-name').val() || '').trim() !== '' ||
                String($cell.find('input.q-pricing-supplier-name').val() || '').trim() !== '';
            $cell.toggleClass('has-supplier', hasLabel);
            snapshotPricingSheets();
            saveFormDraftToStorage();
        });

        $(document).on('input change', '.f-fare, .h-rate, .h-rooms, .h-nights', function () {
            if ($(this).hasClass('h-rate')) {
                var raw = String($(this).val() || '');
                if (raw !== '') {
                    var n = parseInt(raw.replace(/[^\d-]/g, ''), 10);
                    if (isNaN(n) || n < 0) {
                        $(this).val('');
                    } else if (String(n) !== raw) {
                        $(this).val(n);
                    }
                }
            }
            clearTourCostRateEdits();
            recalcCosts();
        });

        $(document).on('input change', '.q-cost', function () {
            clearTourCostRateEdits();
            recalcCosts();
        });
        $(document).on('input change', '.cc-label', function () {
            saveFormDraftToStorage();
        });
        $(document).on('input change', '.q-sheet-profit-percent, .q-sheet-profit-amount', function () {
            var $sheet = $(this).closest('.q-pricing-option-sheet');
            var isPercent = $(this).hasClass('q-sheet-profit-percent');
            if (String($(this).val() == null ? '' : $(this).val()).trim() === '') {
                $sheet.removeAttr('data-profit-source');
                $sheet.find(isPercent ? '.q-sheet-profit-amount' : '.q-sheet-profit-percent').val('');
            } else {
                $sheet.attr('data-profit-source', isPercent ? 'percent' : 'amount');
            }
            clearTourCostRateEdits();
            recalcCosts();
        });
        $(document).on('input', '.q-sheet-price-per-adult', function () {
            if ($.trim($(this).val()) === '') {
                $(this).removeAttr('data-user-edited');
            } else {
                $(this).attr('data-user-edited', '1');
            }
            clearTourCostRateEdits();
            recalcCosts();
        });

        $(document).on('change', '#qFlightRows .f-journey-type', function () {
            var $card = $(this).closest('.q-flight-journey-card');
            if (!$card.length) {
                return;
            }
            // First flight stays Onward; ignore attempts to change it.
            if ($card.is($('#qFlightRows > .q-flight-journey-card').first())) {
                refreshFlightJourneyTypes();
                return;
            }
            syncFlightJourneyCardType($card, $(this).val());
            scheduleSyncReturnAirfareInclusion();
            saveFormDraftToStorage();
        });

        $(document).on('click', '.q-remove', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var selector = $(this).attr('data-remove') || '.q-repeat-row';
            var $row = $(this).closest(selector);
            if (!$row.length) {
                $row = $(this).closest('.q-repeat-row');
            }
            var isCustomCost = $row.hasClass('q-custom-cost') || selector === '.q-custom-cost';
            if (isCustomCost) {
                var sheetId = String($row.closest('.q-pricing-option-sheet').attr('data-cat-id') || '');
                $row.remove();
                snapshotPricingSheets();
                if (sheetId && qPricingOptionsState[sheetId]) {
                    qPricingOptionsState[sheetId].custom = (qPricingOptionsState[sheetId].custom || []).filter(function (c) {
                        return $.trim(c.label || '') !== '' || $.trim(String(c.amount || '')) !== '';
                    });
                }
                renderPricingSheets();
                return;
            }
            $row.find('.f-supplier, .h-supplier').each(function () {
                qDestroySupplierSelect2($(this));
            });
            var wasHotelRow = $row.hasClass('q-hotel-row') || selector === '.q-hotel-row';
            var wasFlightRow = $row.hasClass('q-flight-row') || selector === '.q-flight-row';
            var $flightCard = wasFlightRow ? $row.closest('.q-flight-journey-card') : $();
            $row.remove();
            if (wasFlightRow && $flightCard.length && !$flightCard.find('.q-flight-row').length) {
                $flightCard.remove();
            }
            renumberFlightRows();
            if (wasFlightRow) {
                refreshFlightJourneyTypes();
            }
            recalcCosts();
            if (wasHotelRow) {
                scheduleItineraryMetaFromHotels();
                scheduleSyncReturnAirfareInclusion();
            }
            if (wasFlightRow) {
                scheduleSyncReturnAirfareInclusion();
                saveFormDraftToStorage();
            }
        });

        $('#q_tentative_date').on('change', function () {
            // First hotel Check-In follows Travel Date when date is set/changed.
            syncFirstHotelCheckinFromTravelDate(true);
            scheduleItineraryRebuild();
            saveFormDraftToStorage();
        });
        $('#q_nights').on('input change', function () { scheduleItineraryRebuild(); });
        $('#q_adults').on('input change', recalcCosts);

        (function initQuotationFx() {
            var box = document.getElementById('qFxBox');
            if (!box) {
                return;
            }
            var NAMES_URL = 'https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies.min.json';
            var RATES_URL = 'https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/usd.min.json';
            var FALLBACK_URL = 'https://open.er-api.com/v6/latest/USD';
            var fromCode = 'USD';
            var toCode = 'INR';
            var names = { usd: 'US Dollar', inr: 'Indian Rupee' };
            var usdRates = null;
            var rateDateLabel = '';
            var editing = '';
            var requestId = 0;
            var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

            function codeOf(value) {
                return String(value || '').trim().toUpperCase();
            }

            function currencyName(code) {
                return names[code.toLowerCase()] || code;
            }

            function parseAmount(raw) {
                var n = parseFloat(String(raw == null ? '' : raw).replace(/,/g, ''));
                return isNaN(n) ? null : n;
            }

            function formatAmount(n, code) {
                if (n == null || !isFinite(n)) {
                    return '';
                }
                var abs = Math.abs(n);
                var digits = abs >= 1 ? 2 : (abs >= 0.01 ? 4 : 6);
                var locale = code === 'INR' ? 'en-IN' : 'en-US';
                return n.toLocaleString(locale, { minimumFractionDigits: 2, maximumFractionDigits: digits });
            }

            function formatRate(n) {
                if (!isFinite(n)) {
                    return '';
                }
                var abs = Math.abs(n);
                var digits = abs >= 100 ? 2 : (abs >= 1 ? 4 : 6);
                return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: digits });
            }

            function formatRateDate(iso) {
                var parts = String(iso || '').split('-');
                if (parts.length !== 3) {
                    return String(iso || '');
                }
                var month = MONTHS[(parseInt(parts[1], 10) || 1) - 1] || parts[1];
                return String(parseInt(parts[2], 10)) + ' ' + month + ' ' + parts[0];
            }

            function unitRate() {
                if (!usdRates) {
                    return null;
                }
                var from = usdRates[fromCode.toLowerCase()];
                var to = usdRates[toCode.toLowerCase()];
                if (fromCode === 'USD') {
                    from = 1;
                }
                if (toCode === 'USD') {
                    to = 1;
                }
                if (!from || !to) {
                    return null;
                }
                return to / from;
            }

            function setPickerLabel(side, code) {
                var $btn = $('#qFxBox .q-fx-picker[data-fx-side="' + side + '"] .q-fx-picker-btn');
                $btn.find('.q-fx-code').text(code);
                $btn.find('.q-fx-name').text(currencyName(code));
            }

            function renderList($picker, query) {
                var q = String(query || '').trim().toLowerCase();
                var selected = $picker.attr('data-fx-side') === 'to' ? toCode : fromCode;
                var html = '';
                var count = 0;
                Object.keys(usdRates || {}).sort().forEach(function (key) {
                    var code = key.toUpperCase();
                    var name = currencyName(code);
                    if (q && code.toLowerCase().indexOf(q) === -1 && name.toLowerCase().indexOf(q) === -1) {
                return;
            }
                    count++;
                    html += '<li><button type="button" class="q-fx-option' + (code === selected ? ' is-active' : '') + '" data-code="' + esc(code) + '" role="option">' +
                        '<span class="q-fx-code">' + esc(code) + '</span><span class="q-fx-name">' + esc(name) + '</span></button></li>';
                });
                if (!usdRates || !Object.keys(usdRates).length) {
                    html = '<li class="q-fx-empty">Rates are still loading</li>';
                } else if (!count) {
                    html = '<li class="q-fx-empty">No matching currency</li>';
                }
                $picker.find('.q-fx-list').html(html);
            }

            function closeMenus() {
                $('#qFxBox .q-fx-menu').attr('hidden', 'hidden');
                $('#qFxBox .q-fx-picker-btn').attr('aria-expanded', 'false');
                $('#qFxBox .q-fx-list').empty();
            }

            function placeMenu($picker) {
                var btn = $picker.find('.q-fx-picker-btn')[0];
                var menu = $picker.find('.q-fx-menu')[0];
                if (!btn || !menu) {
                    return;
                }
                var rect = btn.getBoundingClientRect();
                var width = Math.max(rect.width, 220);
                var left = Math.min(rect.left, window.innerWidth - width - 8);
                menu.style.width = width + 'px';
                menu.style.left = Math.max(8, left) + 'px';
                menu.style.top = (rect.bottom + 4) + 'px';
            }

            function showStatus(message, kind) {
                var $result = $('#qUsdResult');
                $result.removeClass('is-empty is-error');
                if (kind === 'empty' || kind === 'error') {
                    $result.addClass(kind === 'error' ? 'is-error' : 'is-empty');
                }
                $('#qUsdResultText').text(message);
                if (kind !== 'ready') {
                    $('#qUsdCopyResult').hide();
                }
            }

            function convert(source) {
                $('#qFxTitle').text(fromCode + ' → ' + toCode + ' Converter');
                setPickerLabel('from', fromCode);
                setPickerLabel('to', toCode);
                if (!usdRates) {
                    return;
                }
                var rate = unitRate();
                if (rate == null) {
                    showStatus('No rate is available for this pair.', 'error');
                    $('#qFxUpdated').text(rateDateLabel ? ('Updated ' + rateDateLabel) : '');
                    return;
                }
                var fromVal = parseAmount($('#q_usd_amount').val());
                var toVal = parseAmount($('#q_fx_to_amount').val());
                if (source !== 'to') {
                    var nextTo = fromVal == null ? '' : formatAmount(fromVal * rate, toCode);
                    if (document.activeElement !== document.getElementById('q_fx_to_amount')) {
                        $('#q_fx_to_amount').val(nextTo);
                    }
                    toVal = fromVal == null ? null : fromVal * rate;
                } else if (toVal != null && rate !== 0) {
                    var nextFrom = formatAmount(toVal / rate, fromCode);
                    if (document.activeElement !== document.getElementById('q_usd_amount')) {
                        $('#q_usd_amount').val(nextFrom);
                    }
                }
                var shownTo = toVal == null ? null : (source === 'to' ? toVal : (fromVal == null ? null : fromVal * rate));
                var line = '1 ' + fromCode + ' = ' + formatRate(rate) + ' ' + toCode;
                if (fromVal != null && source !== 'to') {
                    line = formatAmount(fromVal, fromCode) + ' ' + fromCode + ' = ' + formatAmount(fromVal * rate, toCode) + ' ' + toCode;
                } else if (source === 'to' && toVal != null) {
                    line = formatAmount(toVal / rate, fromCode) + ' ' + fromCode + ' = ' + formatAmount(toVal, toCode) + ' ' + toCode;
                }
                showStatus(line, 'ready');
                $('#qFxUpdated').text(rateDateLabel ? ('Updated ' + rateDateLabel) : '');
                var copyVal = shownTo == null ? formatRate(rate) : formatAmount(shownTo, toCode);
                $('#qUsdCopyResult').show().data('copy', copyVal + ' ' + toCode);
            }

            function applyRates(rateMap, dateLabel) {
                usdRates = rateMap;
                if (usdRates.usd == null) {
                    usdRates.usd = 1;
                }
                rateDateLabel = dateLabel;
                convert(editing === 'to' ? 'to' : 'from');
            }

            function fetchJson(url) {
                return fetch(url).then(function (response) {
                    if (!response.ok) {
                        throw new Error('request failed');
                    }
                    return response.json();
                });
            }

            function loadRates() {
                var token = ++requestId;
                $('#qFxRefresh').addClass('is-loading').prop('disabled', true);
                if (!usdRates) {
                    showStatus('Loading latest rates…', 'empty');
                    $('#qFxUpdated').text('');
                }
                var bust = '?t=' + Date.now();
                Promise.all([
                    fetchJson(NAMES_URL + bust).catch(function () { return null; }),
                    fetchJson(RATES_URL + bust).catch(function () { return null; })
                ]).then(function (parts) {
                    if (token !== requestId) return;
                    if (parts[0] && typeof parts[0] === 'object') {
                        names = parts[0];
                    }
                    var table = parts[1] && parts[1].usd ? parts[1].usd : null;
                    if (!table) {
                        throw new Error('rates');
                    }
                    applyRates(table, formatRateDate(parts[1].date));
                }).catch(function () {
                    if (token !== requestId) return;
                    return fetchJson(FALLBACK_URL + bust).then(function (data) {
                        if (token !== requestId) return;
                        if (!data || data.result !== 'success' || !data.rates) {
                            throw new Error('fallback');
                        }
                        var table = {};
                        Object.keys(data.rates).forEach(function (code) {
                            table[code.toLowerCase()] = data.rates[code];
                        });
                        var when = data.time_last_update_unix ? new Date(data.time_last_update_unix * 1000) : null;
                        var label = when ? when.toLocaleString('en-IN', { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
                        applyRates(table, label);
                    });
                }).catch(function () {
                    if (token !== requestId) return;
                    if (usdRates) {
                        showStatus('Could not refresh rates. Showing the last rate.', 'error');
                        $('#qFxUpdated').text(rateDateLabel ? ('Updated ' + rateDateLabel) : '');
                    } else {
                        showStatus('Could not load exchange rates. Use refresh to try again.', 'error');
                        $('#qFxUpdated').text('');
                    }
                }).then(function () {
                    if (token === requestId) {
                        $('#qFxRefresh').removeClass('is-loading').prop('disabled', false);
                    }
                });
            }

            $('#q_usd_amount').on('input', function () {
                editing = 'from';
                convert('from');
            });
            $('#q_fx_to_amount').on('input', function () {
                editing = 'to';
                convert('to');
            });
            $('#qFxSwap').on('click', function () {
                var nextFrom = toCode;
                toCode = fromCode;
                fromCode = nextFrom;
                editing = 'from';
                convert('from');
            });
            $('#qFxRefresh').on('click', loadRates);
            $('#qFxBox').on('click', '.q-fx-picker-btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var $picker = $(this).closest('.q-fx-picker');
                var $menu = $picker.find('.q-fx-menu');
                var open = $menu.attr('hidden') == null;
                closeMenus();
                if (open) {
                    return;
                }
                $picker.find('.q-fx-search').val('');
                renderList($picker, '');
                $menu.removeAttr('hidden');
                $(this).attr('aria-expanded', 'true');
                placeMenu($picker);
                window.setTimeout(function () { $picker.find('.q-fx-search').trigger('focus'); }, 0);
            });
            $('#qFxBox').on('input', '.q-fx-search', function () {
                renderList($(this).closest('.q-fx-picker'), $(this).val());
            });
            $('#qFxBox').on('click', '.q-fx-option', function (e) {
                e.preventDefault();
                var code = codeOf($(this).attr('data-code'));
                var side = $(this).closest('.q-fx-picker').attr('data-fx-side');
                if (side === 'to') {
                    toCode = code;
                } else {
                    fromCode = code;
                }
                closeMenus();
                editing = 'from';
                convert('from');
            });
            $(document).on('click', function (e) {
                if (!$(e.target).closest('#qFxBox .q-fx-picker').length) {
                    closeMenus();
                }
            });
            function repositionOpenMenu() {
                $('#qFxBox .q-fx-menu').each(function () {
                    if (this.hasAttribute('hidden')) return;
                    placeMenu($(this).closest('.q-fx-picker'));
                });
            }
            $(window).on('resize', repositionOpenMenu);
            document.addEventListener('scroll', repositionOpenMenu, true);
        $('#qUsdCopyResult').on('click', function () {
            var val = String($(this).data('copy') || '');
            if (!val || !navigator.clipboard) return;
            navigator.clipboard.writeText(val).catch(function () {});
        });

            loadRates();
        })();

        $(document).on('click', '#qCalcKeys [data-calc]', function () {
            var key = String($(this).attr('data-calc') || '');
            var $btn = $(this);
            $btn.addClass('is-pressed');
            window.setTimeout(function () { $btn.removeClass('is-pressed'); }, 90);
            qCalcPress(key);
            $('#qCalcPanel').addClass('is-focused').focus();
        });
        $('#qCalcCopy').on('click', function () { qCalcCopyResult(); });
        $('#qCalcUseField, #qCalcUseLand').on('click', function () { qCalcFillTarget(); });
        $('#qCalcLoad').on('click', function () { qCalcLoadFromTarget(); });
        $('#qCalcPanel').on('focusin', function () {
            $(this).addClass('is-focused');
            qCalcUpdateTargetLabel();
        }).on('focusout', function (e) {
            var $panel = $(this);
            window.setTimeout(function () {
                if (!$panel.has(document.activeElement).length && document.activeElement !== $panel[0]) {
                    $panel.removeClass('is-focused');
                }
            }, 0);
        });
        $(document).on('keydown', function (e) {
            var $panel = $('#qCalcPanel');
            if (!$panel.length || !$panel.hasClass('is-focused')) return;
            var tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
            if (tag === 'textarea' || (tag === 'input' && !$(e.target).hasClass('q-calc-display'))) return;

            var key = e.key;
            var map = {
                Enter: '=',
                '=': '=',
                Escape: 'C',
                Backspace: 'BS',
                Delete: 'CE',
                '%': '%',
                '+': '+',
                '-': '-',
                '*': '*',
                '/': '/',
                '.': '.',
                ',': '.'
            };
            var calcKey = null;
            if (/^\d$/.test(key)) calcKey = key;
            else if (map[key] != null) calcKey = map[key];
            else if (key === 'c' || key === 'C') calcKey = 'C';

            if (!calcKey) return;
            e.preventDefault();
            var $btn = $('#qCalcKeys [data-calc="' + calcKey.replace(/"/g, '\\"') + '"]').first();
            if ($btn.length) {
                $btn.addClass('is-pressed');
                window.setTimeout(function () { $btn.removeClass('is-pressed'); }, 90);
            }
            qCalcPress(calcKey);
        });
        qCalcUpdateUi();
        qCalcUpdateTargetLabel();
        $(document).on('input change', '#q_pricing_notes', function () {
            saveFormDraftToStorage();
        });

        $('#qPreviewBtn').on('click', function () {
            openQuotationPreview();
        });

        $('#qPreviewEditBtn').on('click', function () {
            $('#qPreviewModal').modal('hide');
            try {
                var url = new URL(window.location.href);
                if (url.searchParams.has('preview')) {
                    url.searchParams.delete('preview');
                    window.history.replaceState({}, document.title, url.pathname + url.search + url.hash);
                }
            } catch (e) { /* ignore */ }
            $('html, body').animate({ scrollTop: 0 }, 200);
            window.setTimeout(function () {
                var $focus = $('#q_guest_name, #qGuestName, input[name="guest_name"]').filter(':visible').first();
                if ($focus.length) {
                    $focus.trigger('focus');
                }
            }, 250);
        });

        $('#qLoadTermsMasterBtn').on('click', function () {
            if (!window.confirm('Replace Terms & Policies fields with master content?')) {
                return;
            }
            loadTermsFromMaster(['exclusion', 'payment_policy', 'cancellation_policy', 'terms_conditions', 'other_details']);
        });

        $('#qPreviewPrintBtn').on('click', function () {
            if (typeof window.qPrintPreviewOnly === 'function') {
                window.qPrintPreviewOnly();
            }
        });

        $('#qPreviewDownloadBtn').on('click', function () {
            if (typeof window.qDownloadPreviewPdf === 'function') {
                window.qDownloadPreviewPdf();
            }
        });

        window.qBuildPreviewPrintHtml = function () {
            var $area = $('#qPreviewPrintArea');
            if (!$area.length || !$area.html()) {
                return null;
            }
            flushPreviewActiveEdit();
            var exportTitle = buildQuotationExportFilename({ withExt: false });

            var $clone = $area.clone();
            $clone.find('.q-preview-editable').each(function () {
                var $el = $(this);
                $el.removeAttr('contenteditable')
                    .removeAttr('spellcheck')
                    .removeClass('is-editing q-preview-editable q-preview-cell-edit')
                    .removeAttr('data-q-edit')
                    .removeAttr('data-q-type')
                    .removeAttr('data-q-multiline');
            });
            // Icon fonts often fail in headless/print PDF — convert FA <i> to inline SVG.
            qInlineFaIconsInPreviewClone($clone);

            var styles = '';
            $('style').each(function () {
                var txt = $(this).html() || '';
                if (txt.indexOf('.q-preview-') >= 0) {
                    styles = txt;
                }
            });
            styles +=
                'svg.qp-fa-svg{display:inline-block;width:1em;height:1em;vertical-align:-.125em;' +
                'fill:currentColor;overflow:visible;flex-shrink:0;}' +
                '.qp-acc-ico svg.qp-fa-svg,.qp-terms-icon svg.qp-fa-svg,.qp-terms-check svg.qp-fa-svg,' +
                '.qp-rev-rating-stars svg.qp-fa-svg,.qp-rev-stars svg.qp-fa-svg,.qp-rev-shield svg.qp-fa-svg,' +
                '.qp-hotel-stars svg.qp-fa-svg,.qp-support-ico svg.qp-fa-svg,.qp-day-meta svg.qp-fa-svg,' +
                '.qp-sec-ico svg.qp-fa-svg,.qp-notes-hd-ico svg.qp-fa-svg{width:1em;height:1em;}' +
                '.qp-acc-ico svg.qp-fa-svg{width:1.05em;height:1.05em;}' +
                '.qp-terms-check svg.qp-fa-svg{width:.72em;height:.72em;}' +
                '.qp-rev-rating-stars svg.qp-fa-svg,.qp-hotel-stars svg.qp-fa-svg{width:.95em;height:.95em;}';
            // Remove page-level @media print rules (they hide everything outside #qPreviewPrintArea
            // and can blank the popup if matched incorrectly). Rebuild print styles below.
            (function stripPrintMedia() {
                var lower = styles.toLowerCase();
                var idx = lower.indexOf('@media print');
                while (idx >= 0) {
                    var brace = styles.indexOf('{', idx);
                    if (brace < 0) break;
                    var depth = 0;
                    var end = -1;
                    var i;
                    for (i = brace; i < styles.length; i++) {
                        if (styles.charAt(i) === '{') depth++;
                        else if (styles.charAt(i) === '}') {
                            depth--;
                            if (depth === 0) {
                                end = i + 1;
                                break;
                            }
                        }
                    }
                    if (end < 0) break;
                    styles = styles.slice(0, idx) + styles.slice(end);
                    lower = styles.toLowerCase();
                    idx = lower.indexOf('@media print');
                }
            })();

            // Neutralize A4 “card” chrome copied from the modal (border/shadow/min-height/margins).
            // Keep itinerary photo shadows — restored below after the blanket strip.
            styles = styles
                .replace(/box-shadow\s*:[^;]+;/gi, 'box-shadow:none!important;')
                .replace(/min-height\s*:\s*var\(--qp-page-h\)\s*;/gi, 'min-height:0!important;')
                .replace(/min-height\s*:\s*297mm\s*;/gi, 'min-height:0!important;');

            // Match Quotation Preview itinerary image shadow exactly (color/intensity/radius).
            styles +=
                '.qp-day-photo{overflow:visible!important;}' +
                '.qp-day-photo img,' +
                '.q-preview-doc .qp-day-photo img,' +
                '#qPreviewPrintArea .qp-day-photo img{' +
                'box-shadow:0 6px 10px rgb(187 187 187 / 90%)!important;' +
                '-webkit-box-shadow:0 6px 10px rgb(187 187 187 / 90%)!important;' +
                'border-radius:14px!important;' +
                '-webkit-print-color-adjust:exact!important;' +
                'print-color-adjust:exact!important;' +
                'color-adjust:exact!important;' +
                '}';

            var printBleedCss =
                /* Last rules win — force full-bleed print, no outer frame/margin */
                '@page{size:A4;margin:0}' +
                '@page qp-last{size:A4;margin:0}' +
                '@page :first{margin:0}' +
                '@page :left{margin:0}' +
                '@page :right{margin:0}' +
                '@page :last{margin:0}' +
                'html,body{' +
                'margin:0!important;padding:0!important;background:#fff!important;' +
                'width:100%!important;max-width:none!important;min-width:0!important;' +
                '}' +
                'body.q-preview-print,body.q-preview-only{' +
                'margin:0!important;padding:0!important;background:#fff!important;' +
                'width:100%!important;min-width:0!important;' +
                '}' +
                '#qPreviewPrintArea.q-preview-doc,#qPreviewPrintArea,.q-preview-doc{' +
                'margin:0!important;' +
                'padding:5mm 12mm 0!important;' +
                'border:0!important;outline:0!important;' +
                'box-shadow:none!important;-webkit-box-shadow:none!important;' +
                'border-radius:0!important;' +
                'width:100%!important;max-width:none!important;min-width:0!important;' +
                'min-height:0!important;height:auto!important;' +
                'background:#fff!important;' +
                'box-sizing:border-box!important;' +
                'overflow:visible!important;' +
                'position:static!important;left:auto!important;top:auto!important;' +
                '}' +
                '.qp-sec-memberships,.qp-sec-support{' +
                'margin-left:-12mm!important;margin-right:-12mm!important;' +
                'width:calc(100% + 24mm)!important;max-width:none!important;' +
                '}' +
                '@media print{' +
                '@page{size:A4;margin:0}' +
                'html,body{' +
                'margin:0!important;padding:0!important;background:#fff!important;' +
                'width:100%!important;max-width:none!important;' +
                '-webkit-print-color-adjust:exact;print-color-adjust:exact;' +
                '}' +
                '#qPreviewPrintArea.q-preview-doc,#qPreviewPrintArea,.q-preview-doc{' +
                'margin:0!important;padding:5mm 12mm 0!important;' +
                'border:0!important;box-shadow:none!important;' +
                'width:100%!important;max-width:none!important;min-width:0!important;' +
                'min-height:0!important;background:#fff!important;' +
                'box-sizing:border-box!important;overflow:visible!important;' +
                '}' +
                '.qp-print-last-page{' +
                'page:qp-last!important;break-before:page!important;page-break-before:always!important;' +
                'display:table!important;width:100%!important;' +
                'height:292mm!important;min-height:292mm!important;max-height:292mm!important;' +
                'table-layout:fixed!important;border-collapse:collapse!important;' +
                'margin:0!important;padding:0!important;' +
                '}' +
                '.qp-last-main{display:table-row!important;height:100%!important;}' +
                '.qp-last-main-inner{display:table-cell!important;vertical-align:top!important;height:100%!important;}' +
                '.qp-last-foot{display:table-row!important;height:1px!important;}' +
                '.qp-last-foot-inner{display:table-cell!important;vertical-align:bottom!important;}' +
                '.qp-print-last-page .qp-sec-memberships,.qp-print-last-page .qp-sec-support{' +
                'margin-left:-12mm!important;margin-right:-12mm!important;' +
                'width:calc(100% + 24mm)!important;margin-top:0!important;margin-bottom:0!important;' +
                '}' +
                '.qp-support-footer{margin-bottom:0!important;padding-bottom:0!important;' +
                'border-bottom:18px solid #e11d2e!important;}' +
                '.q-preview-day,.qp-day,.qp-rev-card,.qp-hotel-row-card,.qp-flight-seg-card,' +
                '.qp-info-card,.qp-acc-card,.qp-tour-card,.qp-notes-card,.qp-terms-card,' +
                '.qp-incl-edit .q-ai-incl-sec,.qp-incl-edit.q-preview-rich>ul,.qp-policy-block{' +
                'break-inside:avoid!important;page-break-inside:avoid!important;' +
                '}' +
                '.qp-incl-card,.qp-sec-incl,.qp-incl-body,.qp-incl-edit{' +
                'break-inside:auto!important;page-break-inside:auto!important;' +
                'overflow:visible!important;' +
                '-webkit-box-decoration-break:clone!important;box-decoration-break:clone!important;' +
                '}' +
                '.qp-day,.q-preview-day,.qp-terms-card,.qp-tour-card,.qp-notes-card{' +
                'overflow:visible!important;' +
                '}' +
                '.qp-itin-head{break-after:avoid!important;page-break-after:avoid!important;}' +
                '.qp-incl-edit .q-ai-incl-sec[data-sec="sightseeing"] ul{' +
                'columns:auto!important;column-count:1!important;display:flex!important;flex-direction:column!important;' +
                '}' +
                '}';

            var faSolid = absUrl('plugins/fontawesome-free/webfonts/fa-solid-900.woff2');
            var faRegular = absUrl('plugins/fontawesome-free/webfonts/fa-regular-400.woff2');
            var faBrand = absUrl('plugins/fontawesome-free/webfonts/fa-brands-400.woff2');
            var faFaceCss =
                '@font-face{font-family:"Font Awesome 5 Free";font-style:normal;font-weight:900;font-display:block;' +
                'src:url("' + faSolid + '") format("woff2")}' +
                '@font-face{font-family:"Font Awesome 5 Free";font-style:normal;font-weight:400;font-display:block;' +
                'src:url("' + faRegular + '") format("woff2")}' +
                '@font-face{font-family:"Font Awesome 5 Brands";font-style:normal;font-weight:400;font-display:block;' +
                'src:url("' + faBrand + '") format("woff2")}' +
                '.fa,.fas{font-family:"Font Awesome 5 Free";font-weight:900}' +
                '.far{font-family:"Font Awesome 5 Free";font-weight:400}' +
                '.fab{font-family:"Font Awesome 5 Brands";font-weight:400}';

            var printHtml =
                '<!DOCTYPE html><html><head><title>' + esc(exportTitle) + '</title><meta charset="utf-8">' +
                '<meta name="viewport" content="width=device-width,initial-scale=1">' +
                '<link rel="stylesheet" href="' + esc(absUrl('plugins/fontawesome-free/css/all.min.css')) + '">' +
                '<style>' +
                faFaceCss +
                styles +
                'html,body{margin:0!important;padding:0!important;background:#fff!important;}' +
                'body.q-preview-print{margin:0!important;padding:0!important;background:#fff!important;}' +
                '.q-preview-doc{' +
                'box-sizing:border-box!important;' +
                'width:100%!important;max-width:none!important;min-width:0!important;' +
                'min-height:0!important;' +
                'margin:0!important;' +
                'padding:5mm 12mm 0!important;' +
                'background:#fff!important;' +
                'border:0!important;' +
                'border-radius:0!important;' +
                'box-shadow:none!important;' +
                'overflow:visible!important;' +
                '-webkit-print-color-adjust:exact!important;' +
                'print-color-adjust:exact!important;' +
                '}' +
                '.qp-sec-memberships,.qp-sec-support{' +
                'margin-left:-12mm!important;' +
                'margin-right:-12mm!important;' +
                'width:calc(100% + 24mm)!important;' +
                'max-width:none!important;' +
                '}' +
                '.qp-sec-support{margin-bottom:0!important;break-inside:avoid!important;page-break-inside:avoid!important;}' +
                '.qp-support-footer{' +
                'border-top:1px solid #d1d5db!important;' +
                'border-bottom:18px solid #e11d2e!important;' +
                'break-inside:avoid!important;' +
                'page-break-inside:avoid!important;' +
                'margin-bottom:0!important;' +
                '-webkit-print-color-adjust:exact!important;' +
                'print-color-adjust:exact!important;' +
                '}' +
                '.qp-support-bar{display:none!important;}' +
                '.qp-support-ico.is-red{background:#e11d2e!important;}' +
                '.qp-support-ico.is-dark{background:#1f2937!important;}' +
                '.qp-acc-grid{display:grid!important;grid-template-columns:repeat(5,minmax(0,1fr))!important;gap:6px!important;}' +
                '.qp-rev-grid{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;}' +
                '.qp-mem-row{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr))!important;}' +
                '.qp-mem-cell,.qp-mem-cell+.qp-mem-cell{border:0!important;border-left:0!important;}' +
                '.qp-mem-logo{display:block!important;visibility:visible!important;width:52px!important;height:52px!important;object-fit:contain!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;}' +
                '.qp-sec-memberships{border:0!important;border-top:0!important;}' +
                '.qp-print-last-page{' +
                'page:qp-last!important;' +
                'break-before:page!important;' +
                'page-break-before:always!important;' +
                'display:table!important;' +
                'width:100%!important;' +
                'height:292mm!important;' +
                'min-height:292mm!important;' +
                'max-height:292mm!important;' +
                'table-layout:fixed!important;' +
                'border-collapse:collapse!important;' +
                'box-sizing:border-box!important;' +
                'margin:0!important;' +
                'padding:0!important;' +
                '}' +
                '.qp-last-main{display:table-row!important;height:100%!important;}' +
                '.qp-last-main-inner{display:table-cell!important;vertical-align:top!important;height:100%!important;}' +
                '.qp-last-foot{display:table-row!important;height:1px!important;}' +
                '.qp-last-foot-inner{display:table-cell!important;vertical-align:bottom!important;}' +
                '.qp-print-last-page .qp-sec-acc{margin-top:2mm!important;padding-top:0!important;}' +
                '.qp-print-last-page .qp-sec-reviews{margin-top:4mm!important;padding-top:2mm!important;margin-bottom:0!important;}' +
                '.qp-print-last-page .qp-sec-memberships{margin-top:0!important;margin-bottom:0!important;padding-bottom:0!important;}' +
                '.qp-print-last-page .qp-sec-support{margin-top:0!important;margin-bottom:0!important;padding-bottom:0!important;break-inside:avoid!important;page-break-inside:avoid!important;}' +
                '@page{size:A4;margin:0;}' +
                '@page qp-last{size:A4;margin:0;}' +
                '@page :last{margin:0;}' +
                '@media print{' +
                'html,body{margin:0!important;padding:0!important;background:#fff!important;width:100%!important;max-width:none!important;-webkit-print-color-adjust:exact;print-color-adjust:exact;}' +
                '#qPreviewPrintArea.q-preview-doc,#qPreviewPrintArea,.q-preview-doc{' +
                'position:static!important;' +
                'box-sizing:border-box!important;' +
                'width:100%!important;' +
                'min-width:0!important;' +
                'max-width:none!important;' +
                'min-height:0!important;' +
                'height:auto!important;' +
                'margin:0!important;' +
                'padding:5mm 12mm 0!important;' +
                'border:0!important;' +
                'box-shadow:none!important;' +
                'overflow:visible!important;' +
                '-webkit-box-decoration-break:clone!important;' +
                'box-decoration-break:clone!important;' +
                '-webkit-print-color-adjust:exact!important;' +
                'print-color-adjust:exact!important;' +
                '}' +
                '.qp-cost-notes-row,.qp-terms-card,.qp-sec-excl,.qp-itin-head{' +
                'margin-top:8mm!important;' +
                '}' +
                '.qp-print-last-page{' +
                'page:qp-last!important;' +
                'break-before:page!important;' +
                'page-break-before:always!important;' +
                'display:table!important;' +
                'width:100%!important;' +
                'height:292mm!important;' +
                'min-height:292mm!important;' +
                'max-height:292mm!important;' +
                'table-layout:fixed!important;' +
                'border-collapse:collapse!important;' +
                'margin:0!important;' +
                'padding:0!important;' +
                '}' +
                '.qp-last-main{display:table-row!important;height:100%!important;}' +
                '.qp-last-main-inner{display:table-cell!important;vertical-align:top!important;height:100%!important;}' +
                '.qp-last-foot{display:table-row!important;height:1px!important;}' +
                '.qp-last-foot-inner{display:table-cell!important;vertical-align:bottom!important;}' +
                '.qp-print-last-page .qp-sec-acc{margin-top:2mm!important;padding-top:0!important;}' +
                '.qp-print-last-page .qp-sec-reviews{margin-top:4mm!important;padding-top:2mm!important;margin-bottom:0!important;}' +
                '.qp-print-last-page .qp-sec-memberships{margin-top:0!important;margin-bottom:0!important;padding-bottom:0!important;}' +
                '.qp-print-last-page .qp-sec-support{margin-top:0!important;margin-bottom:0!important;padding-bottom:0!important;break-inside:avoid!important;page-break-inside:avoid!important;}' +
                '.qp-sec-memberships,.qp-sec-support{' +
                'margin-left:-12mm!important;' +
                'margin-right:-12mm!important;' +
                'width:calc(100% + 24mm)!important;' +
                '}' +
                '.qp-sec-memberships{border:0!important;}' +
                '.qp-mem-cell,.qp-mem-cell+.qp-mem-cell{border:0!important;border-left:0!important;}' +
                '.qp-mem-logo{display:block!important;visibility:visible!important;width:52px!important;height:52px!important;object-fit:contain!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;}' +
                '.qp-sec-support{margin-bottom:0!important;break-inside:avoid!important;page-break-inside:avoid!important;}' +
                '.qp-support-footer{border-bottom:18px solid #e11d2e!important;break-inside:avoid!important;page-break-inside:avoid!important;margin-bottom:0!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;}' +
                '.qp-support-bar{display:none!important;}' +
                '.q-preview-editable,.q-preview-cell-edit{background:transparent!important;outline:none!important;box-shadow:none!important;}' +
                '}' +
                /* Force desktop A4 grids even if a screen media query still matches */
                '.q-preview-doc .qp-hotel-col-head,' +
                '.q-preview-doc .qp-hotel-row-fields{' +
                'display:grid!important;' +
                'grid-template-columns:minmax(0,1fr) minmax(0,2.2fr) minmax(0,.42fr) minmax(0,1fr) minmax(0,.9fr) minmax(0,.9fr) minmax(0,.5fr)!important;' +
                '}' +
                '.q-preview-doc .qp-hotel-field-hotel,' +
                '.q-preview-doc .qp-hotel-field-city,' +
                '.q-preview-doc .qp-hotel-field-room{grid-column:auto!important;}' +
                '.q-preview-doc .qp-hotel-col-head{display:grid!important;}' +
                '.q-preview-doc .qp-hotel-sec-rule{display:block!important;}' +
                '.q-preview-doc .qp-hotel-sec-slogan{width:auto!important;text-align:right!important;white-space:nowrap!important;}' +
                '.q-preview-doc .qp-acc-grid{display:grid!important;grid-template-columns:repeat(5,minmax(0,1fr))!important;gap:6px!important;}' +
                '.q-preview-doc .qp-acc-card{min-width:0!important;}' +
                '.q-preview-doc .qp-rev-grid{grid-template-columns:repeat(3,minmax(0,1fr))!important;}' +
                '.q-preview-doc .qp-info-card.qp-cols-3{grid-template-columns:repeat(3,1fr)!important;}' +
                '.q-preview-doc .qp-info-card.qp-cols-5{grid-template-columns:repeat(5,1fr)!important;}' +
                '.q-preview-doc .qp-info-card.qp-cols-6{grid-template-columns:repeat(6,1fr)!important;}' +
                '.q-preview-doc .qp-info-card.qp-cols-5.qp-travel-details,' +
                '.q-preview-doc .qp-info-card.qp-cols-6.qp-travel-details{' +
                'display:flex!important;flex-wrap:nowrap!important;align-items:stretch!important;' +
                'grid-template-columns:none!important;' +
                '}' +
                '.q-preview-doc .qp-travel-details .qp-info-cell,' +
                '.q-preview-doc .qp-travel-details .qp-info-cell.qp-cell-wide,' +
                '.q-preview-doc .qp-travel-details .qp-info-cell.qp-cell-grow,' +
                '.q-preview-doc .qp-travel-details .qp-info-cell.qp-cell-date,' +
                '.q-preview-doc .qp-travel-details .qp-info-cell.qp-cell-narrow{' +
                'flex:1 1 0!important;width:auto!important;min-width:0!important;max-width:none!important;' +
                'border-right:1px solid #d7e0ea!important;border-bottom:none!important;' +
                '}' +
                '.q-preview-doc .qp-travel-details .qp-info-cell.qp-cell-wide{flex:2.2 1 0!important;min-width:9em!important;}' +
                '.q-preview-doc .qp-travel-details .qp-info-cell.qp-cell-grow{flex:2 1 0!important;min-width:9em!important;}' +
                '.q-preview-doc .qp-travel-details .qp-info-cell.qp-cell-date{flex:0 0 auto!important;width:max-content!important;min-width:6.5em!important;}' +
                '.q-preview-doc .qp-travel-details .qp-info-cell.qp-cell-narrow{flex:0 0 auto!important;width:max-content!important;}' +
                '.q-preview-doc .qp-info-cell{border-right:1px solid #d7e0ea!important;border-bottom:none!important;}' +
                '.q-preview-doc .qp-info-cell:last-child{border-right:none!important;}' +
                '.q-preview-doc .qp-doc-head-top{flex-direction:row!important;align-items:flex-start!important;text-align:left!important;}' +
                '.q-preview-doc .qp-cost-notes-row{flex-direction:row!important;}' +
                '.qp-sec-hotels.has-multi-options .qp-hotel-option-block{' +
                'border-radius:12px!important;padding:10px 10px 8px!important;margin:0 0 12px!important;' +
                'box-sizing:border-box!important;' +
                '-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;' +
                '}' +
                '.qp-sec-hotels.has-multi-options .qp-hotel-option-tone-0{' +
                'background:#f4f7fb!important;border:1px solid #dbe4f0!important;' +
                '}' +
                '.qp-sec-hotels.has-multi-options .qp-hotel-option-tone-1{' +
                'background:#faf6f2!important;border:1px solid #ebe0d4!important;' +
                '}' +
                '.qp-sec-hotels.has-multi-options .qp-hotel-option-tone-2{' +
                'background:#f3f8f5!important;border:1px solid #d5e6dc!important;' +
                '}' +
                '.qp-sec-hotels.has-multi-options .qp-hotel-option-block .qp-hotel-option-heading{margin-top:0!important;margin-bottom:8px!important;}' +
                '.qp-sec-hotels.has-multi-options .qp-hotel-option-block .qp-meal-legend{margin:10px 0 0!important;background:rgba(255,255,255,0.78)!important;}' +
                '.qp-sec-hotels.has-multi-options .qp-hotel-option-block .qp-cost-notes-row{margin:10px 0 2px!important;}' +
                '.qp-sec-hotels.has-multi-options .qp-hotel-option-block .qp-hotel-panel{margin-bottom:0!important;}' +
                '.qp-hotel-option-block{break-inside:avoid;page-break-inside:avoid;}' +
                '.q-preview-doc .qp-flight-sec-rule{display:block!important;}' +
                '.q-preview-doc .qp-flight-seg-card{min-width:0!important;}' +
                '.q-preview-doc .qp-day-main.has-photo{grid-template-columns:minmax(0,1fr) 180px!important;}' +
                '.q-preview-doc .qp-trust-stats{grid-template-columns:repeat(4,minmax(0,1fr))!important;}' +
                '.q-preview-doc .qp-foot-contacts{grid-template-columns:repeat(4,minmax(0,1fr))!important;}' +
                /* Itinerary photo shadow must survive print/PDF (background graphics). */
                '.qp-day,.q-preview-day{overflow:visible!important;}' +
                '.qp-day-body,.q-preview-day-body,.qp-day-main,.qp-day-photo{overflow:visible!important;}' +
                '.qp-day-photo img{' +
                'box-shadow:0 6px 10px rgb(187 187 187 / 90%)!important;' +
                '-webkit-box-shadow:0 6px 10px rgb(187 187 187 / 90%)!important;' +
                'border-radius:14px!important;' +
                '-webkit-print-color-adjust:exact!important;' +
                'print-color-adjust:exact!important;' +
                'color-adjust:exact!important;' +
                '}' +
                '@media print{' +
                '.qp-day-photo img{' +
                'box-shadow:0 6px 10px rgb(187 187 187 / 90%)!important;' +
                '-webkit-box-shadow:0 6px 10px rgb(187 187 187 / 90%)!important;' +
                '-webkit-print-color-adjust:exact!important;' +
                'print-color-adjust:exact!important;' +
                '}' +
                '}' +
                printBleedCss +
                '</style></head><body class="q-preview-print q-preview-only">' +
                '<div id="qPreviewPrintArea" class="q-preview-doc">' + $clone.html() + '</div>' +
                '</body></html>';

            return {
                html: printHtml,
                title: exportTitle,
                filename: exportTitle + '.pdf'
            };
        };

        function qGetQuotationPdfIds() {
            var id = parseInt($('#q_id').val() || (window.QUOTATION_PREFILL && QUOTATION_PREFILL.id) || 0, 10) || 0;
            var version = 0;
            if (window.QUOTATION_PREFILL && typeof QUOTATION_PREFILL === 'object') {
                version = parseInt(QUOTATION_PREFILL.view_version || QUOTATION_PREFILL.editing_from_version || QUOTATION_PREFILL.version || 0, 10) || 0;
            }
            var editFrom = parseInt($('#q_edit_from_version').val() || 0, 10) || 0;
            if (editFrom > 0) {
                version = editFrom;
            }
            return { id: id, version: version };
        }

        function qPdfHtmlFingerprint(html) {
            var s = String(html || '');
            var hash = 0;
            var i;
            for (i = 0; i < s.length; i++) {
                hash = ((hash << 5) - hash) + s.charCodeAt(i);
                hash |= 0;
            }
            return String(hash) + ':' + s.length;
        }

        function qPdfRememberHtml(ids, html) {
            try {
                sessionStorage.setItem(
                    'qpdf_html_' + ids.id + '_v' + (ids.version || 0),
                    qPdfHtmlFingerprint(html)
                );
            } catch (e) { /* ignore */ }
        }

        function qQuotationPdfStatusUrl(ids) {
            ids = ids || qGetQuotationPdfIds();
            return absUrl('crm/ajax/quotation_pdf_status.php')
                + '?id=' + encodeURIComponent(ids.id)
                + (ids.version > 0 ? ('&version=' + encodeURIComponent(ids.version)) : '');
        }

        function qQuotationPdfDownloadUrl(ids) {
            ids = ids || qGetQuotationPdfIds();
            return absUrl('crm/ajax/download_quotation_pdf.php')
                + '?id=' + encodeURIComponent(ids.id)
                + (ids.version > 0 ? ('&version=' + encodeURIComponent(ids.version)) : '')
                + '&download=1';
        }

        function qFetchQuotationPdfStatus(ids) {
            return $.ajax({
                url: qQuotationPdfStatusUrl(ids),
                type: 'GET',
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            });
        }

        function qTriggerServerPdfDownload(ids) {
            var url = qQuotationPdfDownloadUrl(ids) + '&_ts=' + Date.now();
            var a = document.createElement('a');
            a.href = url;
            a.style.display = 'none';
            document.body.appendChild(a);
            a.click();
            window.setTimeout(function () {
                try { document.body.removeChild(a); } catch (e) { /* ignore */ }
            }, 1000);
        }

        /**
         * Save PDF on the server from the same print HTML.
         * Prefers Chrome headless on the server; optionally falls back to client html2pdf upload.
         * Print passes allowClientFallback:false so the UI is not frozen by a heavy canvas capture.
         */
        var qPersistPdfInFlight = null;
        function qPersistQuotationPdf(opts) {
            opts = opts || {};
            var silent = !!opts.silent;
            var allowClientFallback = opts.allowClientFallback !== false;
            var ids = opts.ids || qGetQuotationPdfIds();
            var html = opts.html || '';
            var filename = opts.filename || buildQuotationExportFilename({ withExt: true });
            var clientPdfBlob = opts.pdfBlob || null;

            if (!ids.id) {
                return Promise.reject(new Error('Save the quotation before generating a PDF.'));
            }
            if (!html && !clientPdfBlob) {
                return Promise.reject(new Error('Nothing to save as PDF.'));
            }

            var postOnce = function (blob) {
                var fd = new FormData();
                fd.append('quotation_id', String(ids.id));
                if (ids.version > 0) {
                    fd.append('version', String(ids.version));
                }
                fd.append('file_name', filename);
                if (html) {
                    fd.append('html', html);
                }
                if (blob) {
                    fd.append('pdf', blob, filename);
                }
                return fetch(absUrl('crm/ajax/generate_quotation_pdf.php'), {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                }).then(function (res) {
                    return res.json().then(function (data) {
                        return { http: res, data: data };
                    });
                });
            };

            var runClientCapture = function (stripImages) {
                if (clientPdfBlob) {
                    return Promise.resolve(clientPdfBlob);
                }
                if (typeof html2pdf !== 'function' || !html) {
                    return Promise.reject(new Error('Client PDF fallback unavailable.'));
                }
                // Sanitize SVG data-URI backgrounds in print HTML before html2canvas sees them.
                var safeHtml = qSanitizeCssTextForHtml2Canvas(html);

                var host = document.createElement('div');
                host.id = 'qPreviewPdfFallbackHost';
                host.setAttribute('aria-hidden', 'true');
                // Must stay opacity:1 — html2canvas paints transparent ancestors as blank white pages.
                host.style.cssText = 'position:fixed;left:-12000px;top:0;width:794px;height:1px;overflow:hidden;opacity:1;pointer-events:none;z-index:-1;';
                var iframe = document.createElement('iframe');
                iframe.style.cssText = 'width:794px;min-height:400px;border:0;opacity:1;';
                host.appendChild(iframe);
                document.body.appendChild(host);

                var stage = null;
                var cleanup = function () {
                    try {
                        if (stage && stage.parentNode) stage.parentNode.removeChild(stage);
                    } catch (e0) { /* ignore */ }
                    try {
                        if (host.parentNode) host.parentNode.removeChild(host);
                    } catch (e) { /* ignore */ }
                    try {
                        var leftover = document.getElementById('qPreviewPdfFallbackHost');
                        if (leftover && leftover.parentNode) leftover.parentNode.removeChild(leftover);
                    } catch (e2) { /* ignore */ }
                };

                var idoc = iframe.contentDocument || (iframe.contentWindow && iframe.contentWindow.document);
                if (!idoc) {
                    cleanup();
                    return Promise.reject(new Error('Could not open PDF capture frame.'));
                }
                idoc.open();
                idoc.write(safeHtml);
                idoc.close();

                return new Promise(function (resolve) {
                    window.setTimeout(resolve, 400);
                }).then(function () {
                    qSanitizeDomForHtml2Canvas(idoc.documentElement || idoc.body);
                    var src = idoc.getElementById('qPreviewPrintArea') || idoc.body;
                    stage = document.createElement('div');
                    stage.style.cssText = 'position:fixed;left:-12000px;top:0;width:794px;opacity:1;pointer-events:none;z-index:-1;background:#fff;';
                    var clone = document.createElement('div');
                    clone.className = 'q-preview-doc q-preview-pdf-capture';
                    clone.style.cssText = 'width:794px;max-width:794px;background:#fff;margin:0;padding:0;opacity:1;';
                    clone.innerHTML = src ? src.innerHTML : '';
                    try {
                        var styleNodes = idoc.querySelectorAll('style');
                        Array.prototype.forEach.call(styleNodes, function (st) {
                            var s = document.createElement('style');
                            s.textContent = qSanitizeCssTextForHtml2Canvas(st.textContent || '');
                            stage.appendChild(s);
                        });
                    } catch (styleErr) { /* ignore */ }
                    stage.appendChild(clone);
                    document.body.appendChild(stage);
                    void stage.offsetHeight;
                    qSanitizeDomForHtml2Canvas(stage);

                    var prep = stripImages
                        ? Promise.resolve().then(function () { qStripAllPdfImages(clone); })
                        : qPreparePreviewImagesForPdf(clone).then(function () {
                            return qWaitForPdfImages(clone, 4000);
                        });

                    return prep.then(function () {
                        qSimplifyPreviewForPdf(clone);
                        qSanitizeDomForHtml2Canvas(clone);
                        // JPEG-only page slices — never feed SVG/CSS images into jsPDF.
                        return qCaptureElementToPdfBlobSliced(clone, filename);
                    }).then(function (blob) {
                        cleanup();
                        return blob;
                    }, function (err) {
                        cleanup();
                        throw err;
                    });
                });
            };

            var makeClientPdfBlob = function () {
                return runClientCapture(false).catch(function (err) {
                    var msg = String((err && err.message) || err || '');
                    if (/unsupported image type|unsupported image function|image type/i.test(msg)) {
                        console.warn('PDF capture retry after CSS/image sanitize strip:', msg);
                        return runClientCapture(true);
                    }
                    throw err;
                });
            };

            var job = postOnce(null).then(function (resp) {
                if (resp.data && resp.data.success) {
                    if (html) {
                        qPdfRememberHtml({
                            id: ids.id,
                            version: ids.version || resp.data.version || 0
                        }, html);
                    }
                    return resp.data;
                }
                if (!allowClientFallback) {
                    // Print path: never run heavy client capture — keep CRM responsive.
                    if (silent) {
                        console.warn('Quotation PDF server persist skipped (no client fallback):',
                            (resp.data && resp.data.message) || 'server render unavailable');
                        return null;
                    }
                    throw new Error((resp.data && resp.data.message) || 'Could not save PDF on the server.');
                }
                if (!html && !clientPdfBlob) {
                    throw new Error((resp.data && resp.data.message) || 'Could not save PDF.');
                }
                return makeClientPdfBlob().then(function (blob) {
                    if (!blob || !blob.size || blob.size < 40000) {
                        throw new Error('Could not build a complete fallback PDF (output was blank or too small).');
                    }
                    return postOnce(blob).then(function (resp2) {
                        if (resp2.data && resp2.data.success) {
                            return resp2.data;
                        }
                        throw new Error((resp2.data && resp2.data.message) || 'Could not save PDF on server.');
                    });
                });
            }).catch(function (err) {
                if (!silent) {
                    throw err;
                }
                console.warn('Quotation PDF persist skipped:', err);
                return null;
            });

            qPersistPdfInFlight = job.then(function (res) {
                if (qPersistPdfInFlight === job) {
                    qPersistPdfInFlight = null;
                }
                return res;
            }, function (err) {
                if (qPersistPdfInFlight === job) {
                    qPersistPdfInFlight = null;
                }
                throw err;
            });
            return qPersistPdfInFlight;
        }

        window.qPrintPreviewOnly = function () {
            var built = window.qBuildPreviewPrintHtml();
            if (!built || !built.html) {
                return;
            }

            // Same-tab print via a hidden iframe (existing behaviour).
            var existingFrame = document.getElementById('qPreviewPrintFrame');
            if (existingFrame && existingFrame.parentNode) {
                existingFrame.parentNode.removeChild(existingFrame);
            }
            var printFrame = document.createElement('iframe');
            printFrame.id = 'qPreviewPrintFrame';
            printFrame.setAttribute('title', 'Quotation print');
            printFrame.setAttribute('aria-hidden', 'true');
            printFrame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;opacity:0;pointer-events:none;';
            document.body.appendChild(printFrame);

            var printWin = printFrame.contentWindow;
            var printDoc = printFrame.contentDocument || (printWin && printWin.document);
            if (!printWin || !printDoc) {
                if (printFrame.parentNode) {
                    printFrame.parentNode.removeChild(printFrame);
                }
                alert('Could not prepare print view. Please try again.');
                return;
            }

            printDoc.open();
            printDoc.write(built.html);
            printDoc.close();
            try {
                printDoc.title = built.title;
                printFrame.setAttribute('title', built.title);
            } catch (titleErr) { /* ignore */ }

            // Must update top/parent titles: Save as PDF reads the shell title
            // (e.g. "Edit Quotation — Multizone Travels"), not the print iframe.
            var titleChain = qCapturePrintDocumentTitles(built.title);

            var cleanedUp = false;
            var persistStarted = false;
            var onAfterPrint = null;

            // Start server PDF save as soon as print is ready (parallel with the dialog).
            // Download can then serve this file immediately without regenerating.
            // No client html2pdf here — that freezes the CRM; Download will generate if needed.
            var startPrintPdfPersist = function () {
                if (persistStarted) return;
                persistStarted = true;
                try {
                    qPersistQuotationPdf({
                        html: built.html,
                        filename: built.filename,
                        silent: true,
                        allowClientFallback: false
                    });
                } catch (persistErr) {
                    console.warn('Quotation PDF persist failed to start:', persistErr);
                }
            };

            var cleanupPrintFrame = function () {
                if (cleanedUp) return;
                cleanedUp = true;
                qRestorePrintDocumentTitles(titleChain);
                try {
                    if (onAfterPrint) {
                        printWin.removeEventListener('afterprint', onAfterPrint);
                        window.removeEventListener('afterprint', onAfterPrint);
                    }
                } catch (rmErr) { /* ignore */ }
                try {
                    if (printFrame && printFrame.parentNode) {
                        printFrame.parentNode.removeChild(printFrame);
                    }
                } catch (cleanupErr) { /* ignore */ }
                // Ensure persist ran even if print was cancelled early.
                startPrintPdfPersist();
            };
            onAfterPrint = cleanupPrintFrame;
            try {
                printWin.addEventListener('afterprint', onAfterPrint);
            } catch (afterErr) { /* ignore */ }
            try {
                window.addEventListener('afterprint', onAfterPrint);
            } catch (afterWinErr) { /* ignore */ }
            // Safety net — do not keep the print iframe for 2 minutes.
            window.setTimeout(cleanupPrintFrame, 45000);

            var triggerPrint = function () {
                // Kick off save before the system print dialog blocks the UI thread.
                startPrintPdfPersist();
                try {
                    printWin.focus();
                    printWin.print();
                } catch (err) {
                    cleanupPrintFrame();
                }
            };

            (function waitForPrintImages() {
                var doc = printDoc;
                var imgs = doc ? Array.prototype.slice.call(doc.images || []) : [];
                if (!imgs.length) {
                    window.setTimeout(triggerPrint, 200);
                    return;
                }
                var pending = imgs.length;
                var finished = false;
                var finish = function () {
                    if (finished) return;
                    finished = true;
                    window.setTimeout(triggerPrint, 100);
                };
                var onOne = function () {
                    pending -= 1;
                    if (pending <= 0) finish();
                };
                imgs.forEach(function (img) {
                    try {
                        img.loading = 'eager';
                        if (img.complete && img.naturalWidth > 0) {
                            onOne();
                            return;
                        }
                        img.addEventListener('load', onOne, { once: true });
                        img.addEventListener('error', onOne, { once: true });
                    } catch (e) {
                        onOne();
                    }
                });
                // Cap wait so a single broken image cannot stall print.
                window.setTimeout(finish, 3500);
            })();
        };

        /* ——— Quotation Preview → PDF helpers (client fallback capture) ——— */
        function qImageToPdfDataUrl(imgEl, maxWidth) {
            maxWidth = maxWidth || 480;
            try {
                var w = imgEl.naturalWidth || imgEl.width || 0;
                var h = imgEl.naturalHeight || imgEl.height || 0;
                if (w < 1 || h < 1) {
                    return '';
                }
                var scale = w > maxWidth ? (maxWidth / w) : 1;
                var cw = Math.max(1, Math.round(w * scale));
                var ch = Math.max(1, Math.round(h * scale));
                var canvas = document.createElement('canvas');
                canvas.width = cw;
                canvas.height = ch;
                var ctx = canvas.getContext('2d');
                // White fill so transparent WEBP/PNG become valid JPEG for jsPDF.
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, cw, ch);
                ctx.drawImage(imgEl, 0, 0, cw, ch);
                return canvas.toDataURL('image/jpeg', 0.82);
            } catch (err) {
                return '';
            }
        }

        function qHidePdfImage(img) {
            try {
                img.style.visibility = 'hidden';
                img.style.display = 'none';
                img.removeAttribute('src');
                img.removeAttribute('srcset');
                img.removeAttribute('data-src');
            } catch (e) { /* ignore */ }
        }

        function qStripAllPdfImages(rootEl) {
            if (!rootEl) return;
            Array.prototype.forEach.call(rootEl.querySelectorAll('img'), qHidePdfImage);
        }

        function qIsPdfUnsafeImageSrc(src) {
            src = String(src || '').trim().toLowerCase();
            if (!src) return true;
            if (/^data:image\/(svg\+xml|webp|gif|bmp|x-icon|vnd\.microsoft\.icon)/i.test(src)) {
                return true;
            }
            if (/\.(webp|svg|gif|bmp|ico)(\?|#|$)/i.test(src)) {
                return true;
            }
            return false;
        }

        function qPreparePreviewImagesForPdf(rootEl) {
            var imgs = rootEl ? Array.prototype.slice.call(rootEl.querySelectorAll('img')) : [];
            if (!imgs.length) {
                return Promise.resolve();
            }
            var tasks = imgs.map(function (img) {
                return new Promise(function (resolve) {
                    var src = '';
                    try {
                        src = String(img.getAttribute('src') || img.currentSrc || img.src || '').trim();
                    } catch (e) {
                        src = '';
                    }
                    if (!src) {
                        qHidePdfImage(img);
                        resolve();
                        return;
                    }

                    var finishWithProbe = function (probe) {
                        var dataUrl = qImageToPdfDataUrl(probe, 480);
                        if (dataUrl && /^data:image\/jpeg/i.test(dataUrl)) {
                            img.setAttribute('src', dataUrl);
                            img.removeAttribute('srcset');
                            img.removeAttribute('crossorigin');
                        } else {
                            qHidePdfImage(img);
                        }
                        resolve();
                    };

                    // Always rasterize to JPEG — including already-safe PNG/JPEG — so jsPDF
                    // never sees WEBP/SVG/GIF which throw "Unsupported image type".
                    var needsRaster = true;
                    if (/^data:image\/jpeg/i.test(src) && img.complete && img.naturalWidth > 0) {
                        // Already a JPEG data URL — keep as-is.
                        needsRaster = false;
                        resolve();
                        return;
                    }
                    void needsRaster;

                    if (/^data:/i.test(src)) {
                        if (img.complete && img.naturalWidth > 0) {
                            finishWithProbe(img);
                            return;
                        }
                        var dataProbe = new Image();
                        dataProbe.onload = function () { finishWithProbe(dataProbe); };
                        dataProbe.onerror = function () {
                            qHidePdfImage(img);
                            resolve();
                        };
                        try { dataProbe.src = src; } catch (eData) {
                            qHidePdfImage(img);
                            resolve();
                        }
                        return;
                    }

                    var probe = new Image();
                    try { probe.crossOrigin = 'anonymous'; } catch (e1) { /* ignore */ }
                    var settled = false;
                    var settle = function (fn) {
                        if (settled) return;
                        settled = true;
                        fn();
                    };
                    probe.onload = function () { settle(function () { finishWithProbe(probe); }); };
                    probe.onerror = function () {
                        settle(function () {
                            // Retry without CORS (may taint canvas — then we hide).
                            var probe2 = new Image();
                            probe2.onload = function () { finishWithProbe(probe2); };
                            probe2.onerror = function () {
                                qHidePdfImage(img);
                                resolve();
                            };
                            try { probe2.src = src; } catch (e2) {
                                qHidePdfImage(img);
                                resolve();
                            }
                        });
                    };
                    try { probe.src = src; } catch (e3) {
                        qHidePdfImage(img);
                        resolve();
                    }
                    // Don't hang forever on a single image.
                    window.setTimeout(function () {
                        settle(function () {
                            if (probe.complete && probe.naturalWidth > 0) {
                                finishWithProbe(probe);
                            } else {
                                qHidePdfImage(img);
                                resolve();
                            }
                        });
                    }, 4500);
                });
            });
            return Promise.all(tasks).then(function () {
                // Final sweep: hide anything still unsafe for jsPDF.
                Array.prototype.forEach.call(rootEl.querySelectorAll('img'), function (img) {
                    var s = '';
                    try { s = String(img.getAttribute('src') || ''); } catch (e) { s = ''; }
                    if (!s || qIsPdfUnsafeImageSrc(s)) {
                        qHidePdfImage(img);
                    }
                });
            });
        }

        function qWaitForPdfImages(rootEl, timeoutMs) {
            timeoutMs = timeoutMs || 5000;
            var imgs = rootEl ? Array.prototype.slice.call(rootEl.querySelectorAll('img[src]')) : [];
            if (!imgs.length) {
                return Promise.resolve();
            }
            return new Promise(function (resolve) {
                var pending = imgs.length;
                var done = false;
                var finish = function () {
                    if (done) return;
                    done = true;
                    resolve();
                };
                var onOne = function () {
                    pending -= 1;
                    if (pending <= 0) finish();
                };
                imgs.forEach(function (img) {
                    try {
                        if (img.complete) {
                            onOne();
                            return;
                        }
                        img.addEventListener('load', onOne);
                        img.addEventListener('error', onOne);
                    } catch (e) {
                        onOne();
                    }
                });
                window.setTimeout(finish, timeoutMs);
            });
        }

        function qTriggerBlobDownload(blob, filename) {
            if (!blob) {
                throw new Error('Empty PDF blob');
            }
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = filename || 'Quotation.pdf';
            a.style.display = 'none';
            document.body.appendChild(a);
            a.click();
            window.setTimeout(function () {
                try { document.body.removeChild(a); } catch (e) { /* ignore */ }
                try { URL.revokeObjectURL(url); } catch (e2) { /* ignore */ }
            }, 1200);
        }

        // Keep canvas under common browser limits (~8192–16384px / ~16M pixels).
        var Q_PDF_MAX_CANVAS_H = 7800;
        var Q_PDF_MAX_CANVAS_AREA = 14000000;

        function qPdfCaptureScale(rootEl) {
            var h = Math.max((rootEl && rootEl.scrollHeight) || 0, (rootEl && rootEl.offsetHeight) || 0, 1);
            var w = Math.max((rootEl && rootEl.scrollWidth) || 0, (rootEl && rootEl.offsetWidth) || 0, 794);
            var scaleH = Q_PDF_MAX_CANVAS_H / h;
            var scaleA = Math.sqrt(Q_PDF_MAX_CANVAS_AREA / (w * h));
            var scale = Math.min(1.25, scaleH, scaleA);
            if (scale < 0.4) scale = 0.4;
            return Math.round(scale * 100) / 100;
        }

        function qPdfNeedsSliceCapture(rootEl, scale) {
            var h = Math.max((rootEl && rootEl.scrollHeight) || 0, (rootEl && rootEl.offsetHeight) || 0, 1);
            var w = Math.max((rootEl && rootEl.scrollWidth) || 0, (rootEl && rootEl.offsetWidth) || 0, 794);
            scale = scale || 1;
            return (h * scale) > Q_PDF_MAX_CANVAS_H || (w * scale * h * scale) > Q_PDF_MAX_CANVAS_AREA;
        }

        function qPdfBaseOpt(filename, scale, windowWidth) {
            return {
                margin: [6, 8, 6, 8],
                filename: filename,
                image: { type: 'jpeg', quality: 0.9 },
                enableLinks: false,
                html2canvas: {
                    scale: scale || 1,
                    useCORS: true,
                    allowTaint: false,
                    scrollX: 0,
                    scrollY: 0,
                    backgroundColor: '#ffffff',
                    logging: false,
                    imageTimeout: 6000,
                    removeContainer: true,
                    foreignObjectRendering: false,
                    windowWidth: windowWidth || 794,
                    onclone: function (clonedDoc) {
                        try {
                            qSanitizeDomForHtml2Canvas(clonedDoc.documentElement || clonedDoc.body);
                        } catch (eOnclone) { /* ignore */ }
                    }
                },
                jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait', compress: true },
                pagebreak: { mode: ['css', 'legacy'] }
            };
        }

        function qExportElementToPdf(rootEl, filename, scale) {
            var opt = qPdfBaseOpt(filename, scale || 1, Math.max(794, (rootEl && rootEl.scrollWidth) || 794));
            return Promise.resolve(html2pdf().set(opt).from(rootEl).outputPdf('blob')).then(function (blob) {
                if (!blob || !blob.size || blob.size < 50) {
                    throw new Error('PDF blob invalid');
                }
                qTriggerBlobDownload(blob, filename);
                return true;
            });
        }

        /** True when a canvas is essentially blank white (would yield empty PDF pages). */
        function qCanvasHasVisibleInk(canvas) {
            try {
                var w = canvas.width || 0;
                var h = canvas.height || 0;
                if (w < 8 || h < 8) return false;
                var ctx = canvas.getContext('2d');
                if (!ctx) return false;
                var stepX = Math.max(1, Math.floor(w / 24));
                var stepY = Math.max(1, Math.floor(h / 24));
                var data = ctx.getImageData(0, 0, w, h).data;
                var ink = 0;
                var total = 0;
                var y;
                var x;
                for (y = 0; y < h; y += stepY) {
                    for (x = 0; x < w; x += stepX) {
                        var i = ((y * w) + x) * 4;
                        total += 1;
                        // Non-near-white pixel counts as content.
                        if (data[i] < 248 || data[i + 1] < 248 || data[i + 2] < 248) {
                            ink += 1;
                        }
                    }
                }
                return total > 0 && (ink / total) >= 0.004;
            } catch (e) {
                // If we cannot sample (tainted canvas), assume content exists.
                return true;
            }
        }

        /**
         * Capture tall quotations page-by-page as JPEG slices, then assemble a PDF blob.
         * Only JPEG data URLs are passed to jsPDF — avoids "Unsupported image type".
         */
        function qCaptureElementToPdfBlobSliced(rootEl, filename) {
            var pageWidthPx = 794;
            var marginMm = 6;
            var a4W = 210;
            var a4H = 297;
            var usableWmm = a4W - (marginMm * 2);
            var usableHmm = a4H - (marginMm * 2);
            var pageHeightPx = Math.max(900, Math.floor(pageWidthPx * usableHmm / usableWmm));
            var scale = 1.05;
            var totalH = Math.max(rootEl.scrollHeight || 0, rootEl.offsetHeight || 0, 1);
            var pageCount = Math.max(1, Math.ceil(totalH / pageHeightPx));

            qSanitizeDomForHtml2Canvas(rootEl);

            var clip = document.createElement('div');
            clip.id = 'qPreviewPdfClip';
            // opacity MUST be 1 — transparent capture hosts produce blank white PDF pages.
            clip.style.cssText = [
                'position:fixed',
                'left:-14000px',
                'top:0',
                'width:' + pageWidthPx + 'px',
                'height:' + pageHeightPx + 'px',
                'overflow:hidden',
                'background:#ffffff',
                'opacity:1',
                'pointer-events:none',
                'z-index:-1'
            ].join(';');

            var mover = document.createElement('div');
            mover.style.cssText = 'position:relative;width:' + pageWidthPx + 'px;margin:0;padding:0;top:0;opacity:1;';
            var parent = rootEl.parentNode;
            mover.appendChild(rootEl);
            rootEl.style.width = pageWidthPx + 'px';
            rootEl.style.maxWidth = pageWidthPx + 'px';
            rootEl.style.opacity = '1';
            rootEl.style.visibility = 'visible';
            clip.appendChild(mover);
            document.body.appendChild(clip);

            var opt = qPdfBaseOpt(filename || 'Quotation.pdf', scale, pageWidthPx);
            opt.margin = 0;
            opt.pagebreak = { mode: [] };
            opt.html2canvas.height = pageHeightPx;
            opt.html2canvas.width = pageWidthPx;
            opt.html2canvas.windowHeight = pageHeightPx;
            opt.html2canvas.x = 0;
            opt.html2canvas.y = 0;

            var cleanup = function () {
                try {
                    if (parent) parent.appendChild(rootEl);
                    if (clip.parentNode) clip.parentNode.removeChild(clip);
                } catch (e) { /* ignore */ }
            };

            var pageImages = [];
            var captureAll = function (pageIndex) {
                if (pageIndex >= pageCount) {
                    return Promise.resolve();
                }
                mover.style.top = (-pageIndex * pageHeightPx) + 'px';
                void clip.offsetHeight;
                return Promise.resolve(
                    html2pdf().set(opt).from(clip).toCanvas().get('canvas')
                ).then(function (canvas) {
                    if (!canvas || !canvas.width || !canvas.height) {
                        throw new Error('PDF page canvas empty at page ' + (pageIndex + 1));
                    }
                    if (!qCanvasHasVisibleInk(canvas)) {
                        throw new Error('PDF page capture is blank at page ' + (pageIndex + 1));
                    }
                    pageImages.push(canvas.toDataURL('image/jpeg', 0.88));
                    return captureAll(pageIndex + 1);
                });
            };

            return captureAll(0).then(function () {
                var boot = document.createElement('div');
                boot.textContent = '.';
                boot.style.cssText = 'width:20px;height:12px;color:#fff;background:#fff;';
                clip.appendChild(boot);
                return Promise.resolve(
                    html2pdf().set(opt).from(boot).toPdf().get('pdf')
                ).then(function (pdf) {
                    if (!pdf || typeof pdf.addImage !== 'function') {
                        throw new Error('jsPDF instance unavailable');
                    }
                    pageImages.forEach(function (img, idx) {
                        if (idx > 0) {
                            pdf.addPage();
                        }
                        pdf.addImage(img, 'JPEG', marginMm, marginMm, usableWmm, usableHmm);
                    });
                    var blob = pdf.output('blob');
                    if (!blob || !blob.size || blob.size < 40000) {
                        throw new Error('Sliced PDF blob is blank or too small.');
                    }
                    return blob;
                });
            }).then(function (blob) {
                cleanup();
                return blob;
            }, function (err) {
                cleanup();
                throw err;
            });
        }

        function qExportElementToPdfSliced(rootEl, filename) {
            return qCaptureElementToPdfBlobSliced(rootEl, filename).then(function (blob) {
                qTriggerBlobDownload(blob, filename);
                return true;
            });
        }

        function qSimplifyPreviewForPdf(rootEl) {
            if (!rootEl) return;
            try {
                rootEl.querySelectorAll('*').forEach(function (node) {
                    try {
                        node.style.boxShadow = 'none';
                        node.style.textShadow = 'none';
                        node.style.filter = 'none';
                        node.style.backdropFilter = 'none';
                        node.style.transform = 'none';
                        node.style.animation = 'none';
                        node.style.transition = 'none';
                    } catch (e) { /* ignore */ }
                });
            } catch (e2) { /* ignore */ }
        }

        /**
         * html2canvas (bundled in html2pdf) only understands linear-gradient() as a CSS
         * image function. Quotation CSS uses background-image: url("data:image/svg+xml,…")
         * for inclusion icons — that throws "Unsupported image type" on live (no Chrome
         * headless → client capture). Strip those values before capture.
         */
        function qSanitizeCssTextForHtml2Canvas(css) {
            css = String(css || '');
            // background-image: url("data:image/svg+xml…");
            css = css.replace(
                /background-image\s*:\s*url\(\s*(['"]?)data:image\/svg\+xml[\s\S]*?\1\s*\)\s*;?/gi,
                'background-image:none;'
            );
            css = css.replace(
                /background-image\s*:\s*url\(\s*data:image\/svg\+xml[^)]*\)\s*;?/gi,
                'background-image:none;'
            );
            // Unsupported CSS image functions (html2canvas only allows linear-gradient)
            css = css.replace(
                /background-image\s*:\s*(?:-webkit-)?(?:radial-gradient|conic-gradient|repeating-linear-gradient|repeating-radial-gradient|image-set|cross-fade)\([^;]*\)\s*;?/gi,
                'background-image:none;'
            );
            // Shorthand background: … url(data:image/svg+xml…) …
            css = css.replace(
                /url\(\s*(['"]?)data:image\/svg\+xml[\s\S]*?\1\s*\)/gi,
                'none'
            );
            return css;
        }

        function qSanitizeDomForHtml2Canvas(rootEl) {
            if (!rootEl) return;
            var doc = rootEl.ownerDocument || document;
            try {
                Array.prototype.forEach.call(doc.querySelectorAll('style'), function (st) {
                    st.textContent = qSanitizeCssTextForHtml2Canvas(st.textContent || '');
                });
            } catch (eStyle) { /* ignore */ }
            try {
                var nodes = rootEl.querySelectorAll ? rootEl.querySelectorAll('*') : [];
                Array.prototype.forEach.call(nodes, function (el) {
                    try {
                        if (!el.style) return;
                        var bi = String(el.style.backgroundImage || '');
                        if (/svg\+xml|radial-gradient|conic-gradient|image-set|cross-fade|repeating-/i.test(bi)) {
                            el.style.backgroundImage = 'none';
                        }
                        var bg = String(el.style.background || '');
                        if (/svg\+xml|radial-gradient|conic-gradient|image-set|cross-fade/i.test(bg)) {
                            el.style.backgroundImage = 'none';
                        }
                    } catch (eNode) { /* ignore */ }
                });
            } catch (eAll) { /* ignore */ }
            // Neutralize stylesheet-applied SVG backgrounds via computed style override.
            try {
                var view = doc.defaultView || window;
                Array.prototype.forEach.call(rootEl.querySelectorAll('*'), function (el) {
                    try {
                        var cs = view.getComputedStyle(el);
                        var cbi = cs ? String(cs.backgroundImage || '') : '';
                        if (cbi && cbi !== 'none' && /svg\+xml|radial-gradient|conic-gradient|image-set|cross-fade|repeating-/i.test(cbi)) {
                            el.style.setProperty('background-image', 'none', 'important');
                        }
                    } catch (eCs) { /* ignore */ }
                });
            } catch (eComp) { /* ignore */ }
        }

        window.qDownloadPreviewPdf = function () {
            var $area = $('#qPreviewPrintArea');
            if (!$area.length || !$area.html()) {
                return;
            }

            var ids = qGetQuotationPdfIds();
            if (!ids.id) {
                alert('Please save the quotation first, then download the PDF.');
                return;
            }

            flushPreviewActiveEdit();

            var $btn = $('#qPreviewDownloadBtn');
            var restored = false;
            var restoreBtn = function () {
                if (restored) return;
                restored = true;
                if ($btn.length) {
                    $btn.prop('disabled', false).removeClass('is-loading');
                    $btn.find('.qp-dl-btn__text').text('Download');
                }
            };
            if ($btn.length) {
                $btn.prop('disabled', true).addClass('is-loading');
                $btn.find('.qp-dl-btn__text').text('Downloading…');
            }

            var fail = function (err) {
                console.error('Quotation PDF download failed:', err);
                restoreBtn();
                alert((err && err.message) ? err.message : 'Could not download PDF. Please try again.');
            };

            var previewHasUnsavedEdits = function () {
                try {
                    if (typeof previewDirty !== 'undefined' && previewDirty) return true;
                } catch (e1) { /* ignore */ }
                try {
                    if (qDbAutoSave && qDbAutoSave.dirty) return true;
                } catch (e2) { /* ignore */ }
                return false;
            };

            var previewHtmlDriftedFromSavedPdf = function (html) {
                try {
                    var prev = sessionStorage.getItem('qpdf_html_' + ids.id + '_v' + (ids.version || 0));
                    if (prev && prev !== qPdfHtmlFingerprint(html)) return true;
                } catch (e3) { /* ignore */ }
                return false;
            };

            var startDownload = function () {
                qTriggerServerPdfDownload(ids);
                restoreBtn();
                return true;
            };

            /**
             * Fast path: if Print (or a prior generate) already saved a fresh PDF and the
             * preview has no unsaved edits, download that file immediately — no HTML rebuild.
             */
            var tryImmediateServerDownload = function () {
                return qFetchQuotationPdfStatus(ids).then(function (status) {
                    if (!(status && status.success && status.exists && status.fresh) || status.invalid_blank) {
                        return { reused: false, status: status || null };
                    }
                    if (status.byte_size && parseInt(status.byte_size, 10) < 40000) {
                        return { reused: false, status: status };
                    }
                    if (status.version) {
                        ids.version = parseInt(status.version, 10) || ids.version;
                    }
                    if (previewHasUnsavedEdits()) {
                        return { reused: false, status: status };
                    }
                    startDownload();
                    return { reused: true, status: status };
                });
            };

            var regenerateThenDownload = function () {
                var built = window.qBuildPreviewPrintHtml();
                if (!built || !built.html) {
                    throw new Error('Could not prepare quotation for PDF.');
                }
                // If server says fresh but local preview HTML drifted (rare), still regenerate.
                if (!previewHasUnsavedEdits() && !previewHtmlDriftedFromSavedPdf(built.html)) {
                    return qFetchQuotationPdfStatus(ids).then(function (status) {
                        if (status && status.success && status.exists && status.fresh) {
                            if (status.version) {
                                ids.version = parseInt(status.version, 10) || ids.version;
                            }
                            return startDownload();
                        }
                        return qPersistQuotationPdf({
                            ids: ids,
                            html: built.html,
                            filename: built.filename,
                            silent: false,
                            allowClientFallback: true
                        }).then(function (res) {
                            if (!res || !res.success) {
                                throw new Error((res && res.message) || 'Could not generate PDF on the server.');
                            }
                            if (res.version) {
                                ids.version = parseInt(res.version, 10) || ids.version;
                            }
                            qPdfRememberHtml(ids, built.html);
                            return startDownload();
                        });
                    });
                }
                return qPersistQuotationPdf({
                    ids: ids,
                    html: built.html,
                    filename: built.filename,
                    silent: false,
                    allowClientFallback: true
                }).then(function (res) {
                    if (!res || !res.success) {
                        throw new Error((res && res.message) || 'Could not generate PDF on the server.');
                    }
                    if (res.version) {
                        ids.version = parseInt(res.version, 10) || ids.version;
                    }
                    qPdfRememberHtml(ids, built.html);
                    return startDownload();
                });
            };

            // Wait briefly if Print just kicked off a server persist, then prefer that file.
            var pendingPersist = qPersistPdfInFlight || Promise.resolve(null);
            Promise.resolve(pendingPersist)
                .catch(function () { return null; })
                .then(function () {
                    return tryImmediateServerDownload();
                })
                .then(function (result) {
                    if (result && result.reused) {
                        return true;
                    }
                    return regenerateThenDownload();
                })
                .catch(fail);

            window.setTimeout(function () {
                if (!restored) restoreBtn();
            }, 180000);
        };

        var qPublishSaveBusy = false;

        function showSaveFailure(message, previewOnlySave) {
            var failMsg = String(message || 'Could not save. Please try again.');
            if (previewOnlySave || isPreviewOnlyMode()) {
                notifyParentPreviewState({ saveError: true, message: failMsg, dirty: true });
            }
            $('#qAlert').html('<div class="alert alert-danger">' + esc(failMsg) + '</div>');
            if (typeof qCrmAlert === 'function') {
                qCrmAlert({
                    title: 'Could not save',
                    message: failMsg,
                    type: 'error',
                    confirmText: 'OK'
                });
            } else {
                qCrmToast(failMsg, 'error');
            }
        }

        function promoteCreateTabToEditQuotation(quotationId, leadId) {
            quotationId = parseInt(quotationId, 10) || 0;
            if (quotationId <= 0) {
                return;
            }
            leadId = parseInt(leadId, 10) || 0;
            var editPath = 'crm/quotation_generator.php?id=' + encodeURIComponent(String(quotationId));
            if (leadId > 0) {
                editPath += '&lead_id=' + encodeURIComponent(String(leadId));
            }
            try {
                if (window.history && window.history.replaceState) {
                    window.history.replaceState({}, '', absUrl(editPath));
                }
            } catch (eHist) { /* ignore */ }
            try {
                if (window.parent && window.parent !== window) {
                    window.parent.postMessage({
                        type: 'mz-tabs-set-path',
                        path: editPath,
                        title: 'Edit Quotation',
                        quotation_id: quotationId,
                        lead_id: leadId,
                        reload: false
                    }, '*');
                }
            } catch (eMsg) { /* ignore */ }
            $('#quotationForm').attr('data-quotation-status', 'published');
            if (typeof QUOTATION_PREFILL === 'object' && QUOTATION_PREFILL) {
                QUOTATION_PREFILL.id = quotationId;
                QUOTATION_PREFILL.status = 'published';
            }
        }

        function postQuotationSave(p, saveMode, $btn, btnDefaultHtml, onSuccess, onFailure) {
            p = p || {};
            p.save_mode = saveMode;
            // Keep hotels_json / flights_json / itinerary_json as raw JSON strings
            // so PHP receives the multi-option hotel shape intact.
            if (p.hotels_json && typeof p.hotels_json !== 'string') {
                p.hotels_json = JSON.stringify(p.hotels_json);
            }
            if (p.flights_json && typeof p.flights_json !== 'string') {
                p.flights_json = JSON.stringify(p.flights_json);
            }
            if (p.itinerary_json && typeof p.itinerary_json !== 'string') {
                p.itinerary_json = JSON.stringify(p.itinerary_json);
            }
            if (p.cost_sheet_json && typeof p.cost_sheet_json !== 'string') {
                p.cost_sheet_json = JSON.stringify(p.cost_sheet_json);
            }
            delete p.pricing_options;
            // Always send the latest bound quotation id (autosave may have created it).
            var liveId = parseInt($('#q_id').val(), 10) || 0;
            if (liveId > 0) {
                p.id = String(liveId);
            }
            var liveLeadId = parseInt($('#q_lead_id').val(), 10) || 0;
            if (liveLeadId > 0) {
                p.lead_id = String(liveLeadId);
            }

            qDbAutoSave.paused = true;
            clearTimeout(qDbAutoSave.timer);
            var publishSucceeded = false;

            function runAjax(payload) {
                // Re-collect immediately before publish so idle wait cannot leave stale/empty JSON.
                if (saveMode === 'publish') {
                    try {
                        var fresh = collectPayload();
                        Object.keys(fresh).forEach(function (key) {
                            payload[key] = fresh[key];
                        });
                        if (payload.hotels_json && typeof payload.hotels_json !== 'string') {
                            payload.hotels_json = JSON.stringify(payload.hotels_json);
                        }
                        if (payload.flights_json && typeof payload.flights_json !== 'string') {
                            payload.flights_json = JSON.stringify(payload.flights_json);
                        }
                        if (payload.itinerary_json && typeof payload.itinerary_json !== 'string') {
                            payload.itinerary_json = JSON.stringify(payload.itinerary_json);
                        }
                        if (payload.cost_sheet_json && typeof payload.cost_sheet_json !== 'string') {
                            payload.cost_sheet_json = JSON.stringify(payload.cost_sheet_json);
                        }
                        delete payload.pricing_options;
                        payload.save_mode = 'publish';
                        var liveIdFresh = parseInt($('#q_id').val(), 10) || 0;
                        if (liveIdFresh > 0) {
                            payload.id = String(liveIdFresh);
                        }
                        var liveLeadFresh = parseInt($('#q_lead_id').val(), 10) || 0;
                        if (liveLeadFresh > 0) {
                            payload.lead_id = String(liveLeadFresh);
                        }
                    } catch (eFresh) { /* keep original payload */ }
                }
                var saveUrl = absUrl($('#quotationForm').attr('data-save-url') || 'crm/ajax/save_quotation.php');
                $.ajax({
                    url: saveUrl,
                    type: 'POST',
                    data: payload,
                    traditional: true,
                    dataType: 'json',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                    .done(function (res) {
                        if (res && res.success) {
                            if (saveMode === 'publish') {
                                publishSucceeded = true;
                            }
                            if (res.id) {
                                $('#q_id').val(res.id);
                            }
                            if (res.lead_id) {
                                var lid = parseInt(res.lead_id, 10) || 0;
                                if (lid > 0) {
                                    $('#q_lead_id').val(String(lid));
                                }
                            }
                            $('#q_edit_from_version').remove();
                            try {
                                if (window.QUOTATION_PREFILL && typeof QUOTATION_PREFILL === 'object') {
                                    if (res.id) QUOTATION_PREFILL.id = res.id;
                                    if (res.version) {
                                        QUOTATION_PREFILL.version = res.version;
                                        QUOTATION_PREFILL.view_version = res.version;
                                        delete QUOTATION_PREFILL.editing_from_version;
                                    }
                                    if (saveMode === 'publish') {
                                        QUOTATION_PREFILL.status = 'published';
                                    }
                                }
                                qDbAutoSave.lastFingerprint = buildAutosaveFingerprint(normalizeAutosavePayload($.extend({}, payload, { id: res.id || payload.id })));
                                qDbAutoSave.lastSavedAt = Date.now();
                                qDbAutoSave.dirty = false;
                                qDbAutoSave.pending = false;
                                setQuotationAutosaveStatus('saved');
                                try {
                                    sessionStorage.removeItem('qpdf_html_' + (res.id || payload.id));
                                } catch (eSs) { /* ignore */ }
                            } catch (eFp) {}
                            if (typeof onSuccess === 'function') {
                                onSuccess(res);
                            }
                        } else {
                            var failMsg = (res && res.message) || 'Could not save.';
                            if (typeof onFailure === 'function') {
                                onFailure(failMsg, res);
                            } else {
                                showSaveFailure(failMsg, isPreviewOnlyMode());
                            }
                        }
                    })
                    .fail(function (xhr) {
                        var msg = 'Could not save. Please try again.';
                        if (xhr && xhr.responseJSON && xhr.responseJSON.message) {
                            msg = xhr.responseJSON.message;
                        } else if (xhr && xhr.responseText) {
                            var text = $.trim(xhr.responseText);
                            if (text.indexOf('{') === 0) {
                                try {
                                    var parsed = JSON.parse(text);
                                    if (parsed && parsed.message) {
                                        msg = parsed.message;
                                    }
                                } catch (e) { /* ignore */ }
                            } else if (text !== '') {
                                msg = text.substring(0, 240);
                            }
                        }
                        if (typeof onFailure === 'function') {
                            onFailure(msg, null);
                        } else {
                            showSaveFailure(msg, isPreviewOnlyMode());
                        }
                    })
                    .always(function () {
                        // Keep autosave paused after a successful publish so a restored
                        // Create/?fresh=1 tab cannot overwrite Version 1 with empty data.
                        if (!(saveMode === 'publish' && publishSucceeded)) {
                            qDbAutoSave.paused = false;
                        } else {
                            qDbAutoSave.paused = true;
                            qDbAutoSave.dirty = false;
                            qDbAutoSave.pending = false;
                        }
                        qPublishSaveBusy = false;
                        hideQuotationSaveOverlay();
                        if ($btn && $btn.length) {
                            $btn.prop('disabled', false).html(btnDefaultHtml);
                        }
                        if (isPreviewOnlyMode()) {
                            notifyParentPreviewState({ saving: false });
                        }
                    });
            }

            // Wait for any in-flight autosave so we UPDATE the same row (no duplicate UID).
            waitForQuotationAutosaveIdle(12000).always(function () {
                var liveIdAfter = parseInt($('#q_id').val(), 10) || 0;
                if (liveIdAfter > 0) {
                    p.id = String(liveIdAfter);
                }
                runAjax(p);
            });
        }

        function saveQuotationDraft() {
            if (qPublishSaveBusy) {
                return;
            }
            var p;
            try {
                p = collectPayload();
            } catch (err) {
                qCrmAlert({
                    title: 'Could not prepare draft',
                    message: 'Could not prepare draft data. ' + (err && err.message ? err.message : ''),
                    type: 'error'
                });
                return;
            }
            qPublishSaveBusy = true;
            showQuotationSaveOverlay('Saving your draft…');
            var $btn = $('#qSaveDraftBtn').prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i>Saving...');
            postQuotationSave(p, 'draft', $btn, '<i class="fas fa-bookmark mr-1"></i> Save Draft', function (res) {
                var successMsg = res.message || 'Draft saved.';
                if (res.quotation_uid) {
                    successMsg += ' (' + res.quotation_uid + ')';
                }
                $('#qAlert').html('<div class="alert alert-success">' + esc(successMsg) + '</div>');
                window.scrollTo(0, 0);
                if (res.id) {
                    $('#q_id').val(res.id);
                }
                markTourCostAutoSaved();
                saveFormDraftToStorage();
                // Explicit draft save may switch to edit URL; keep lead_id when present.
                if (res.id && !window.location.search.match(/[?&]id=/)) {
                    var nextUrl = absUrl('crm/quotation_generator.php?id=' + encodeURIComponent(res.id));
                    var leadId = parseInt($('#q_lead_id').val(), 10) || 0;
                    if (leadId > 0) {
                        nextUrl += (nextUrl.indexOf('?') >= 0 ? '&' : '?') + 'lead_id=' + encodeURIComponent(String(leadId));
                    }
                    if (window.history && window.history.replaceState) {
                        window.history.replaceState({}, '', nextUrl);
                    }
                    saveFormDraftToStorage();
                }
                qCrmAlert({
                    title: 'Draft saved',
                    message: successMsg,
                    type: 'success',
                    confirmText: 'OK'
                });
            }, function (failMsg) {
                showSaveFailure(failMsg, false);
            });
        }

        function formatInrAmount(n) {
            n = Math.round((parseFloat(n) || 0) * 100) / 100;
            try {
                return '₹' + n.toLocaleString('en-IN', { maximumFractionDigits: n % 1 ? 2 : 0 });
            } catch (e) {
                return '₹' + String(n);
            }
        }

        function ensureFlightFareConfirmModal() {
            if ($('#qFlightFareConfirmModal').length) {
                return;
            }
            $('body').append(
                '<div class="modal fade" id="qFlightFareConfirmModal" tabindex="-1" role="dialog" aria-labelledby="qFlightFareConfirmTitle" aria-hidden="true" data-backdrop="static" data-keyboard="false">' +
                '<div class="modal-dialog modal-dialog-centered" role="document" style="max-width:520px;">' +
                '<div class="modal-content" style="border:0;border-radius:14px;overflow:hidden;">' +
                '<div class="modal-header py-2" style="background:#e11d2e;color:#fff;border:0;">' +
                '<h5 class="modal-title mb-0" id="qFlightFareConfirmTitle" style="font-weight:700;font-size:1rem;">' +
                '<i class="fas fa-plane mr-2"></i>Flight Fare Update</h5>' +
                '<button type="button" class="close text-white" data-dismiss="modal" aria-label="Close" style="opacity:1;text-shadow:none;">' +
                '<span aria-hidden="true">&times;</span></button></div>' +
                '<div class="modal-body" style="padding:1.15rem 1.25rem 0.85rem;">' +
                '<p class="mb-2" id="qFlightFareConfirmMsg" style="font-size:.95rem;color:#1e293b;line-height:1.45;"></p>' +
                '<div id="qFlightFareConfirmDetails" class="d-none" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:.65rem .75rem;margin-bottom:.75rem;font-size:.82rem;"></div>' +
                '<div id="qFlightFareConfirmWarnings" class="d-none alert alert-warning py-2 px-3 mb-2" style="font-size:.8rem;"></div>' +
                '</div>' +
                '<div class="modal-footer py-2" style="border-top:1px solid #eef2f7;">' +
                '<button type="button" class="btn btn-outline-secondary" id="qFlightFareConfirmCancel" style="min-width:110px;border-radius:10px;font-weight:700;" data-dismiss="modal">Cancel</button>' +
                '<button type="button" class="btn btn-danger" id="qFlightFareConfirmOk" style="min-width:110px;border-radius:10px;font-weight:700;background:#e11d48;border-color:#e11d48;">OK</button>' +
                '</div></div></div></div>'
            );
        }

        function buildFlightFareConfirmContent(result) {
            result = result || {};
            var changes = result.changes || [];
            var warnings = result.warnings || [];
            var totalDiff = parseFloat(result.totalDiff) || 0;
            var msg = '';
            var detailsHtml = '';

            if (!changes.length) {
                msg = 'Flight rates have not changed. Do you want to proceed with saving this quotation?';
            } else if (changes.length === 1) {
                var one = changes[0];
                var oneDiff = Math.abs(parseFloat(one.diff) || 0);
                if ((parseFloat(one.diff) || 0) > 0) {
                    msg = 'Flight rates have increased by ' + formatInrAmount(oneDiff)
                        + '. The updated flight fares will be applied to this quotation. Do you want to proceed?';
                } else {
                    msg = 'Flight rates have decreased by ' + formatInrAmount(oneDiff)
                        + '. The updated flight fares will be applied to this quotation. Do you want to proceed?';
                }
            } else {
                if (totalDiff > 0) {
                    msg = 'Flight rates have increased by ' + formatInrAmount(totalDiff)
                        + ' overall. The updated flight fares will be applied to this quotation. Do you want to proceed?';
                } else if (totalDiff < 0) {
                    msg = 'Flight rates have decreased by ' + formatInrAmount(Math.abs(totalDiff))
                        + ' overall. The updated flight fares will be applied to this quotation. Do you want to proceed?';
                } else {
                    msg = 'Some flight fares changed (net difference ' + formatInrAmount(0)
                        + '). The updated flight fares will be applied to this quotation. Do you want to proceed?';
                }
            }

            if (changes.length) {
                detailsHtml += '<div style="font-weight:700;margin-bottom:.35rem;color:#334155;">Fare comparison</div>';
                changes.forEach(function (c) {
                    var diff = parseFloat(c.diff) || 0;
                    var sign = diff > 0 ? '+' : (diff < 0 ? '−' : '');
                    var color = diff > 0 ? '#b91c1c' : (diff < 0 ? '#15803d' : '#475569');
                    detailsHtml += '<div style="display:flex;justify-content:space-between;gap:.75rem;padding:.28rem 0;border-bottom:1px solid #eef2f7;">' +
                        '<div style="min-width:0;">' +
                        '<div style="font-weight:700;color:#0f172a;">' + esc(c.label || 'Flight') +
                        (c.flightNo ? ' <span style="font-weight:600;color:#64748b;">(' + esc(c.flightNo) + ')</span>' : '') +
                        '</div>' +
                        '<div style="color:#64748b;">' + esc(c.route || '') + '</div>' +
                        '<div style="color:#64748b;">' + formatInrAmount(c.oldFare) + ' → ' + formatInrAmount(c.newFare) + '</div>' +
                        '</div>' +
                        '<div style="font-weight:800;white-space:nowrap;color:' + color + ';">' +
                        sign + formatInrAmount(Math.abs(diff)).replace(/^₹/, '₹') +
                        '</div></div>';
                });
                detailsHtml += '<div style="display:flex;justify-content:space-between;padding-top:.45rem;font-weight:800;color:#0f172a;">' +
                    '<span>Total difference</span><span>' +
                    (totalDiff > 0 ? '+' : (totalDiff < 0 ? '−' : '')) +
                    formatInrAmount(Math.abs(totalDiff)) +
                    '</span></div>';
            }

            return {
                message: msg,
                detailsHtml: detailsHtml,
                warningsHtml: warnings.length
                    ? ('<i class="fas fa-exclamation-triangle mr-1"></i>' + esc(warnings.join(' ')))
                    : ''
            };
        }

        function confirmFlightFareRecheck(result) {
            var deferred = $.Deferred();
            ensureFlightFareConfirmModal();
            var content = buildFlightFareConfirmContent(result);
            $('#qFlightFareConfirmMsg').text(content.message);
            if (content.detailsHtml) {
                $('#qFlightFareConfirmDetails').html(content.detailsHtml).removeClass('d-none');
            } else {
                $('#qFlightFareConfirmDetails').empty().addClass('d-none');
            }
            if (content.warningsHtml) {
                $('#qFlightFareConfirmWarnings').html(content.warningsHtml).removeClass('d-none');
            } else {
                $('#qFlightFareConfirmWarnings').empty().addClass('d-none');
            }

            var settled = false;
            var finish = function (ok) {
                if (settled) {
                    return;
                }
                settled = true;
                $('#qFlightFareConfirmOk').off('click.qFareConfirm');
                $('#qFlightFareConfirmCancel').off('click.qFareConfirm');
                $('#qFlightFareConfirmModal').off('hidden.bs.modal.qFareConfirm');
                $('#qFlightFareConfirmModal').modal('hide');
                deferred.resolve(!!ok);
            };

            $('#qFlightFareConfirmOk').off('click.qFareConfirm').on('click.qFareConfirm', function () {
                finish(true);
            });
            $('#qFlightFareConfirmCancel').off('click.qFareConfirm').on('click.qFareConfirm', function () {
                finish(false);
            });
            $('#qFlightFareConfirmModal').off('hidden.bs.modal.qFareConfirm').on('hidden.bs.modal.qFareConfirm', function () {
                finish(false);
            });
            $('#qFlightFareConfirmModal').modal('show');
            return deferred.promise();
        }

        function saveQuotation($btnOverride, options) {
            options = options || {};
            var previewOnlySave = !!options.previewOnly || isPreviewOnlyMode();
            if (qPublishSaveBusy) {
                return;
            }
            var p;
            try {
                p = collectPayload();
            } catch (err) {
                qCrmAlert({
                    title: 'Could not prepare quotation',
                    message: 'Could not prepare quotation data. ' + (err && err.message ? err.message : ''),
                    type: 'error'
                });
                return;
            }
            if (!p.guest_name) {
                qCrmAlert({
                    title: 'Guest name required',
                    message: 'Please enter the guest name before saving this quotation.',
                    type: 'error'
                });
                if (!previewOnlySave) {
                    expandWizardSection(1);
                    setWizardStep(1);
                }
                return;
            }
            var $btn = ($btnOverride && $btnOverride.length) ? $btnOverride : $('#qSaveBtn');
            var btnDefaultHtml = ($btn.length && $btn.is('#qPreviewSaveBtn')) || previewOnlySave
                ? '<i class="fas fa-save mr-1"></i>Save Changes'
                : '<i class="fas fa-save mr-1"></i>Save Quotation';

            function restoreSaveButton() {
                qPublishSaveBusy = false;
                hideQuotationSaveOverlay();
                if ($btn.length) {
                    $btn.prop('disabled', false).html(btnDefaultHtml);
                }
                if (previewOnlySave) {
                    notifyParentPreviewState({ saving: false });
                }
            }

            function runPublishSave(payload, flightRecheckResult) {
                qPublishSaveBusy = true;
                if ($btn.length) {
                    $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i>Saving...');
                }
                showQuotationSaveOverlay('Saving quotation. Please wait…');
                if (previewOnlySave) {
                    notifyParentPreviewState({ saving: true, dirty: true });
                }
                postQuotationSave(payload, 'publish', $btn, btnDefaultHtml, function (res) {
                    setPreviewDirty(false);
                    if (res.id) {
                        $('#q_id').val(res.id);
                    }
                    // Persist local draft under the published quotation id key; skip DB autosave.
                    try {
                        saveFormDraftToStorage({ skipAutosave: true });
                    } catch (eDraft) { /* ignore */ }

                    var savedLeadId = parseInt(res.lead_id, 10) || parseInt($('#q_lead_id').val(), 10) || 0;
                    var savedQuotationId = parseInt(res.id, 10) || parseInt($('#q_id').val(), 10) || 0;

                    // Convert Create tab → Edit tab with ?id= before leaving this page.
                    if (savedQuotationId > 0 && !previewOnlySave) {
                        promoteCreateTabToEditQuotation(savedQuotationId, savedLeadId);
                    }

                    // Embedded Leads preview: save in place, do not redirect away.
                    if (previewOnlySave) {
                        var previewMsg = res.message || 'Quotation saved.';
                        if (flightRecheckResult && flightRecheckResult.changed) {
                            previewMsg += ' Updated flight fares were applied to this quotation.';
                        }
                        notifyParentPreviewState({
                            saved: true,
                            dirty: false,
                            message: previewMsg,
                            id: res.id || null,
                            version: res.version || null,
                            quotation_uid: res.quotation_uid || null,
                            lead_id: savedLeadId || null,
                            flight_rates_changed: !!(flightRecheckResult && flightRecheckResult.changed)
                        });
                        try {
                            if (savedLeadId > 0 && window.parent && window.parent !== window) {
                                window.parent.postMessage({ type: 'mz-leads-refresh-row', lead_id: savedLeadId }, '*');
                            }
                        } catch (eRefreshPrev) { /* ignore */ }
                        qCrmToast(previewMsg, 'success');
                        return;
                    }

                    var successMsg = res.message || 'Quotation saved successfully.';
                    if (res.quotation_uid) {
                        successMsg += ' (' + res.quotation_uid + ')';
                    }
                    if (res.version) {
                        successMsg += ' — now at v' + String(res.version) + '.';
                    }
                    if (flightRecheckResult && flightRecheckResult.changed) {
                        successMsg += ' Updated flight fares were applied to this quotation.';
                    }
                    $('#qAlert').html('<div class="alert alert-success">' + esc(successMsg) + '</div>');
                    window.scrollTo(0, 0);
                    if ($('#qPreviewModal').hasClass('show')) {
                        $('#qPreviewModal').modal('hide');
                    }
                    var leadsUrl = 'crm/leads.php';
                    if (savedLeadId > 0) {
                        leadsUrl += '?highlight=' + encodeURIComponent(String(savedLeadId));
                    }
                    try {
                        if (savedLeadId > 0 && window.parent && window.parent !== window) {
                            window.parent.postMessage({ type: 'mz-leads-refresh-row', lead_id: savedLeadId }, '*');
                        }
                    } catch (eRefresh) { /* ignore */ }
                    qCrmAlert({
                        title: 'Quotation saved',
                        message: successMsg,
                        type: 'success',
                        confirmText: 'OK'
                    }).then(function () {
                        // Prefer opening/activating the Leads tab so this quotation iframe
                        // is not navigated away (which used to restore ?fresh=1 and wipe V1).
                        try {
                            if (window.parent && window.parent !== window) {
                                window.parent.postMessage({
                                    type: 'mz-tabs-open',
                                    path: leadsUrl,
                                    title: 'Leads'
                                }, '*');
                                if (savedLeadId > 0) {
                                    var refreshLeadId = savedLeadId;
                                    window.setTimeout(function () {
                                        try {
                                            window.parent.postMessage({ type: 'mz-leads-refresh-row', lead_id: refreshLeadId }, '*');
                                        } catch (eDelayed) { /* ignore */ }
                                    }, 350);
                                }
                                return;
                            }
                        } catch (eTab) { /* fall through */ }
                        window.location.href = absUrl(leadsUrl);
                    });
                }, function (failMsg) {
                    showSaveFailure(failMsg, previewOnlySave);
                });
            }

            function proceedAfterFlightConfirm(result) {
                result = result || { changed: false, pendingUpdates: [], warnings: [] };
                if (result.changed && result.pendingUpdates && result.pendingUpdates.length
                    && typeof window.qfsApplyPendingFlightRateUpdates === 'function') {
                    window.qfsApplyPendingFlightRateUpdates(result.pendingUpdates);
                    try {
                        if (typeof recalcCosts === 'function') {
                            recalcCosts();
                        }
                    } catch (eRecalc) { /* ignore */ }
                }

                var nextPayload;
                try {
                    nextPayload = collectPayload();
                } catch (errCollect) {
                    restoreSaveButton();
                    qCrmAlert({
                        title: 'Could not prepare quotation',
                        message: 'Could not prepare quotation data after flight recheck. ' + (errCollect && errCollect.message ? errCollect.message : ''),
                        type: 'error'
                    });
                    return;
                }
                if (!nextPayload.guest_name) {
                    nextPayload.guest_name = p.guest_name;
                }
                options._fromFlightConfirm = true;
                runPublishSave(nextPayload, result);
            }

            // Preview Save Quotation must persist finalized quotation flights/pricing only.
            // Do not fetch temporary search fares or overwrite existing flight details on save.
            var fromPreviewModal = previewOnlySave
                || !!options.skipFlightRecheck
                || ($btn.length && ($btn.is('#qSaveBtn') || $btn.is('#qPreviewSaveBtn')))
                || $('#qPreviewModal').hasClass('show');
            var existingId = parseInt($('#q_id').val(), 10) || parseInt(p.id, 10) || 0;
            var hasFlightRows = $('#qFlightRows .q-flight-row').length > 0;
            var shouldRecheckFlights = !fromPreviewModal
                && existingId > 0
                && hasFlightRows
                && typeof window.qfsRecheckQuotationFlightRates === 'function';

            if (!shouldRecheckFlights) {
                runPublishSave(p, null);
                return;
            }

            qPublishSaveBusy = true;
            if ($btn.length) {
                $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i>Checking flights...');
            }
            if (previewOnlySave) {
                notifyParentPreviewState({ saving: true, dirty: true });
            }

            window.qfsRecheckQuotationFlightRates()
                .done(function (result) {
                    result = result || { changed: false, warnings: [], pendingUpdates: [], changes: [] };
                    // Keep button in checking/disabled state until user confirms or cancels.
                    if ($btn.length) {
                        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i>Waiting…');
                    }
                    confirmFlightFareRecheck(result).done(function (confirmed) {
                        if (!confirmed) {
                            restoreSaveButton();
                            return;
                        }
                        proceedAfterFlightConfirm(result);
                    });
                })
                .fail(function () {
                    restoreSaveButton();
                    qCrmAlert({
                        title: 'Flight recheck failed',
                        message: 'Could not recheck flight fares. Quotation was not saved. Please try again.',
                        type: 'error'
                    });
                });
        }

        window.qSaveQuotation = saveQuotation;

        window.qSavePreviewOnly = function () {
            flushPreviewActiveEdit();
            window.setTimeout(function () {
                var $previewBtn = $('#qPreviewSaveBtn');
                saveQuotation($previewBtn.length ? $previewBtn : $(), {
                    previewOnly: true,
                    skipFlightRecheck: true
                });
            }, 80);
        };

        window.qIsPreviewDirty = function () {
            return !!previewDirty;
        };

        window.addEventListener('message', function (ev) {
            var data = ev && ev.data;
            if (!data || typeof data !== 'object') {
                return;
            }
            if (data.type === 'mz-quotation-preview-print') {
                if (typeof window.qPrintPreviewOnly === 'function') {
                    window.qPrintPreviewOnly();
                }
                return;
            }
            if (data.type === 'mz-quotation-preview-download') {
                if (typeof window.qDownloadPreviewPdf === 'function') {
                    window.qDownloadPreviewPdf();
                }
                return;
            }
            if (data.type !== 'mz-quotation-preview-save') {
                return;
            }
            if (typeof window.qSavePreviewOnly === 'function') {
                window.qSavePreviewOnly();
            }
        });

        $('#quotationForm').on('submit', function (e) {
            e.preventDefault();
            saveQuotation();
        });
        $('#qSaveBtn').on('click', function (e) {
            e.preventDefault();
            flushPreviewActiveEdit();
            window.setTimeout(function () {
                saveQuotation($('#qSaveBtn'), { skipFlightRecheck: true });
            }, 80);
        });
        $('#qSaveDraftBtn').on('click', function (e) {
            e.preventDefault();
            saveQuotationDraft();
        });
        $('#qPreviewSaveBtn').on('click', function (e) {
            e.preventDefault();
            flushPreviewActiveEdit();
            window.setTimeout(function () {
                saveQuotation($('#qPreviewSaveBtn'), { skipFlightRecheck: true });
            }, 80);
        });
        $('#qPreviewModal').on('hide.bs.modal', function (e) {
            if (!previewDirty) return;
            if (!window.confirm('You have unsaved preview edits. Close without saving?')) {
                e.preventDefault();
            }
        });
        $('#qPreviewModal').on('hidden.bs.modal', function () {
            setPreviewDirty(false);
        });

        $('#qVersionSelect').on('change', function () {
            var href = $.trim(String($(this).val() || ''));
            if (!href) {
                return;
            }
            window.location.href = absUrl(href);
        });

        $(document).on('click', '.js-q-side-collapse', function () {
            var $card = $(this).closest('.q-side-card');
            var isCollapsed = $card.hasClass('is-collapsed');
            $card.toggleClass('is-collapsed', !isCollapsed);
            $(this).attr('aria-expanded', isCollapsed ? 'true' : 'false');
        });

        (function initLeadSidebarCollapse() {
            var $layout = $('#qPageLayout');
            var $toggle = $('.js-q-lead-sidebar-toggle');
            if (!$layout.length || !$toggle.length) {
                return;
            }
            var storageKey = 'qLeadSidebarCollapsed';
            var mobileQuery = window.matchMedia('(max-width: 991.98px)');
            function isMobileLeadSidebar() {
                return mobileQuery.matches;
            }
            function syncMobileSidebarHeight() {
                var el = document.getElementById('qLeadSidebar');
                if (!el) {
                    return;
                }
                if (isMobileLeadSidebar() && $layout.hasClass('is-lead-sidebar-open')) {
                    var viewHeight = window.innerHeight || document.documentElement.clientHeight;
                    if (window.visualViewport && window.visualViewport.height) {
                        viewHeight = window.visualViewport.height;
                    }
                    el.style.top = '0px';
                    el.style.bottom = '0px';
                    el.style.height = viewHeight + 'px';
                    el.style.maxHeight = viewHeight + 'px';
                    el.style.minHeight = viewHeight + 'px';
                } else {
                    el.style.top = '';
                    el.style.bottom = '';
                    el.style.height = '';
                    el.style.maxHeight = '';
                    el.style.minHeight = '';
                }
            }
            function setMobileOpen(open) {
                $layout.toggleClass('is-lead-sidebar-open', !!open);
                $('body').toggleClass('q-lead-sidebar-lock', !!open);
                $('.js-q-lead-sidebar-backdrop').prop('hidden', !open);
                $toggle.attr('aria-expanded', open ? 'true' : 'false');
                $toggle.attr('title', open ? 'Close traveller info' : 'Collapse lead panel');
                syncMobileSidebarHeight();
            }
            function applyCollapsed(collapsed) {
                $layout.toggleClass('is-lead-sidebar-collapsed', !!collapsed);
                $toggle.attr('aria-expanded', collapsed ? 'false' : 'true');
                $toggle.attr('title', collapsed ? 'Expand lead panel' : 'Collapse lead panel');
                try {
                    window.localStorage.setItem(storageKey, collapsed ? '1' : '0');
                } catch (e) { /* ignore */ }
            }
            var saved = '';
            try {
                saved = window.localStorage.getItem(storageKey) || '';
            } catch (e) { /* ignore */ }
            if (!isMobileLeadSidebar() && saved === '1') {
                applyCollapsed(true);
            }
            $toggle.on('click', function () {
                if (isMobileLeadSidebar()) {
                    setMobileOpen(false);
                    return;
                }
                applyCollapsed(!$layout.hasClass('is-lead-sidebar-collapsed'));
            });
            $(document).on('click', '.js-q-lead-sidebar-open', function () {
                setMobileOpen(true);
            });
            $(document).on('click', '.js-q-lead-sidebar-backdrop', function () {
                setMobileOpen(false);
            });
            $(document).on('keydown', function (e) {
                if (e.key === 'Escape' && $layout.hasClass('is-lead-sidebar-open')) {
                    setMobileOpen(false);
                }
            });
            $(window).on('resize', syncMobileSidebarHeight);
            if (window.visualViewport) {
                window.visualViewport.addEventListener('resize', syncMobileSidebarHeight);
            }
        })();

        // When the linked lead is saved (Leads page or Edit Lead modal), refresh guest/tour fields.
        function applyLinkedLeadSync(data) {
            if (!data || data.type !== 'mz-data-changed' || data.resource !== 'leads') {
                return false;
            }
            var myLeadId = parseInt($('#q_lead_id').val(), 10) || 0;
            var msgLeadId = parseInt(data.lead_id, 10) || 0;
            if (!myLeadId || !msgLeadId || myLeadId !== msgLeadId) {
                return false;
            }

            if (data.guest_name != null && String(data.guest_name).trim() !== '') {
                $('[name=guest_name]').val(String(data.guest_name).trim());
            }
            if (data.mobile_no != null) {
                $('[name=mobile_no]').val(String(data.mobile_no).trim());
            }
            if (data.email != null) {
                $('[name=email]').val(String(data.email).trim());
            }
            if (data.reference_name != null && String(data.reference_name).trim() !== '') {
                $('[name=reference_name]').val(String(data.reference_name).trim());
            }
            if (data.destination != null && String(data.destination).trim() !== '') {
                $('[name=destination]').val(String(data.destination).trim());
            }
            if (data.tentative_date != null && String(data.tentative_date).trim() !== '' && String(data.tentative_date) !== '0000-00-00') {
                setDateInputValue($('#q_tentative_date'), String(data.tentative_date).trim());
                $('#q_tentative_date').trigger('change');
            }
            if (data.no_of_adults != null && data.no_of_adults !== '') {
                var adults = Math.max(1, parseInt(data.no_of_adults, 10) || 1);
                $('#q_adults').val(adults).trigger('change');
            }
            if (data.no_of_children != null && data.no_of_children !== '') {
                var children = Math.max(0, parseInt(data.no_of_children, 10) || 0);
                $('#q_children').val(children).trigger('change');
            }
            if (data.no_of_infants != null && data.no_of_infants !== '') {
                var infants = Math.max(0, parseInt(data.no_of_infants, 10) || 0);
                $('#q_infants').val(infants).trigger('change');
            }
            if (Array.isArray(data.children_ages)) {
                writeChildrenAges(data.children_ages);
            }
            if (data.sidebar && typeof data.sidebar === 'object') {
                applyLeadSidebarPanel(data.sidebar);
            }
            renderTourCostRows();
            recalcCosts();
            saveFormDraftToStorage();
            return true;
        }

        function applyLeadSidebarPanel(sidebar) {
            if (!sidebar || typeof sidebar !== 'object') {
                return;
            }
            var travel = sidebar.travel || {};
            var basic = sidebar.basic || {};
            var query = sidebar.query || {};
            var other = sidebar.other || {};
            var $side = $('#qLeadSidebar');
            if (!$side.length) {
                return;
            }
            if (travel.destination) {
                $side.find('[data-q-side="destination"]').text(travel.destination);
            }
            if (travel.travel_date) {
                $side.find('[data-q-side="travel_date"]').text(travel.travel_date);
            }
            if (travel.nights) {
                $side.find('[data-q-side="nights"]').text(travel.nights);
            }
            if (travel.hotel_star_category) {
                $side.find('[data-q-side="hotel_star"]').text(travel.hotel_star_category);
            }
            if (travel.travellers) {
                $side.find('[data-q-side="travellers"]').text(travel.travellers);
            }
            if (basic.guest_name) {
                $side.find('[data-q-side="guest_name"]').text(basic.guest_name);
            }
            if (basic.email) {
                $side.find('[data-q-side="email"]').text(basic.email);
            }
            if (basic.mobile) {
                $side.find('[data-q-side="mobile"]').text(basic.mobile);
            }
            if (query.lead_source_display || query.lead_source) {
                $side.find('[data-q-side="lead_source"]').text(query.lead_source_display || query.lead_source);
            }
            if (query.stage) {
                $side.find('[data-q-side="stage"]').text(query.stage);
            }
            if (sidebar.description) {
                $side.find('[data-q-side="description"]').text(sidebar.description);
            }
            if (other.owner) {
                $side.find('[data-q-side="owner"]').text(other.owner);
            }
            if (other.updated_at) {
                $side.find('[data-q-side="updated_at"]').html('Last Modified on <strong>' + $('<div>').text(other.updated_at).html() + '</strong>');
            }
        }
        window.applyLeadSidebarPanel = applyLeadSidebarPanel;
        window.applyLinkedLeadSync = applyLinkedLeadSync;

        window.addEventListener('message', function (ev) {
            applyLinkedLeadSync(ev && ev.data);
        });
        try {
            if (window.BroadcastChannel) {
                var leadSyncBc = new BroadcastChannel('crm_lead_sync');
                leadSyncBc.onmessage = function (ev) {
                    applyLinkedLeadSync(ev && ev.data);
                };
            }
        } catch (eBcListen) { /* ignore */ }
        window.addEventListener('storage', function (ev) {
            if (!ev || ev.key !== 'crm_lead_sync' || !ev.newValue) {
                return;
            }
            try {
                applyLinkedLeadSync(JSON.parse(ev.newValue));
            } catch (eStorage) { /* ignore */ }
        });

        // Create Quotation from Leads "+" should start clean (ignore polluted session drafts).
        (function clearFreshCreateDraft() {
            var fresh = false;
            try {
                var params = new URLSearchParams(window.location.search || '');
                fresh = params.get('fresh') === '1';
            } catch (eFresh) {
                fresh = /[?&]fresh=1(?:&|$)/.test(window.location.search || '');
            }
            if (!fresh) {
                return;
            }
            try {
                clearFormDraftFromStorage();
                // Also drop the legacy shared bucket that used to leak other tours.
                sessionStorage.removeItem('qWizardState:new:formDraft');
            } catch (eClear) {}
            // Allow first-time auto AI inclusions/exclusions again on a fresh create.
            try {
                if (typeof clearAutoAiInclExclDone === 'function') {
                    clearAutoAiInclExclDone();
                }
            } catch (eAiClear) {}
            try {
                var cleanUrl = window.location.pathname + window.location.search
                    .replace(/([?&])fresh=1(&|$)/, function (_, sep, end) {
                        if (end === '&') {
                            return sep;
                        }
                        return sep === '?' ? '' : '';
                    })
                    .replace(/\?$/, '');
                if (window.history && window.history.replaceState) {
                    window.history.replaceState({}, document.title, cleanUrl + (window.location.hash || ''));
                }
            } catch (eUrl) {}
        })();

        if (QUOTATION_PREFILL && (QUOTATION_PREFILL.id || QUOTATION_PREFILL.guest_name || QUOTATION_PREFILL.status === 'draft')) {
            applyPrefill(QUOTATION_PREFILL);
            if (QUOTATION_PREFILL.status === 'draft') {
                var draftStep = parseInt(QUOTATION_PREFILL.wizard_step, 10) || 1;
                qWizardMax = Math.max(draftStep, qWizardMax || 1);
            } else if (QUOTATION_PREFILL.id) {
                // Existing saved quotation: show all sections for review/edit.
                qWizardMax = Q_WIZARD_TOTAL;
            }
            restoreWizardStepOnLoad();
            if (QUOTATION_PREFILL.editing_from_version) {
                var archivedVer = QUOTATION_PREFILL.editing_from_version;
                $('#qAlert').html(
                    '<div class="alert alert-info mb-3">You are editing <strong>version v' + esc(String(archivedVer)) + '</strong>. '
                    + 'Saving will publish a new latest version while keeping earlier versions unchanged.</div>'
                );
            }
        } else {
            // Blank generator (no lead/quotation prefill): never pull a random shared draft.
            try {
                sessionStorage.removeItem('qWizardState:new:formDraft');
            } catch (eNew) {}
            var localDraft = loadFormDraftFromStorage();
            // Only resume a blank-new draft that was saved without a quotation id.
            if (localDraft && (parseInt(localDraft.quotation_id, 10) || 0) > 0) {
                localDraft = null;
            }
            if (localDraft) {
                if (Array.isArray(localDraft.flights) && localDraft.flights.length) {
                    renderFlightList(localDraft.flights);
                }
                if (localDraft.cost_sheet && Array.isArray(localDraft.cost_sheet.options)) {
                    qPricingOptionsState = {};
                    var localTaxFallback = normalizeOptionTourTax((localDraft.cost_sheet && localDraft.cost_sheet.tour_cost) || {});
                    localDraft.cost_sheet.options.forEach(function (opt) {
                        var id = String(opt.category_id || opt.id || '');
                        if (!id) return;
                        qPricingOptionsState[id] = pricingStateFromSavedOption(opt, localTaxFallback);
                    });
                    if (localDraft.active_option_id || localDraft.cost_sheet.active_option_id) {
                        qActiveHotelCategoryId = String(localDraft.active_option_id || localDraft.cost_sheet.active_option_id);
                    }
                }
                if (localDraft.cost_sheet && localDraft.cost_sheet.pricing_notes != null) {
                    applyPricingNotes(localDraft.cost_sheet.pricing_notes);
                } else if (localDraft.pricing_notes != null) {
                    applyPricingNotes(localDraft.pricing_notes);
                }
                if (localDraft.cost_sheet && localDraft.cost_sheet.tour_cost) {
                    applyTourCostState(localDraft.cost_sheet.tour_cost);
                }
                renderHotelCategories(resolveHotelsForLoad((localDraft && localDraft.hotels) || []));
                if (Array.isArray(localDraft.itinerary) && localDraft.itinerary.length) {
                    rebuildItinerary(localDraft.itinerary);
                } else {
                    rebuildItinerary();
                }
                if (localDraft.cost_sheet && localDraft.cost_sheet.itinerary_meta) {
                    applyItineraryMeta(localDraft.cost_sheet.itinerary_meta);
                } else {
                    ensureItinerarySupplierRows();
                }
            } else {
                rebuildItinerary();
                ensureItinerarySupplierRows();
            }
            ensureHotelCategoriesReady();
            renderPricingSheets();
            if (!tourCostRowsPresent()) {
                renderTourCostRows();
            }
            recalcCosts();
            restoreWizardStepOnLoad();
            initQuotationDatePickers();
            saveFormDraftToStorage({ skipAutosave: true });
        }
        ensureHotelCategoriesReady();
        ensureItinerarySupplierRows();
        initQuotationDatePickers();
        // Fill empty first-hotel Check-In from Travel Date (Tentative Date).
        syncFirstHotelCheckinFromTravelDate(false);
        if (!$('#qPricingSheetsHost .q-pricing-option-sheet').length) {
            renderPricingSheets();
        }
        if (!tourCostRowsPresent()) {
            renderTourCostRows();
        }
        qInitSupplierSelect2In();

        // Start DB autosave after initial restore so we don't write empty/bootstrap noise.
        window.setTimeout(function () {
            enableQuotationAutosave();
        }, 900);

        $(window).on('online', function () {
            if (quotationDbAutosaveEnabled() && qDbAutoSave.ready && (qDbAutoSave.dirty || qDbAutoSave.status === 'failed')) {
                flushQuotationAutosave({ force: true });
            }
        });

        // Open preview automatically when arriving from Leads view icon (quoted stage).
        (function autoOpenPreviewFromQuery() {
            var wantsPreview = false;
            var previewOnly = false;
            try {
                var params = new URLSearchParams(window.location.search || '');
                wantsPreview = params.get('preview') === '1' || params.get('preview') === 'true'
                    || params.get('preview_only') === '1';
                previewOnly = params.get('preview_only') === '1' || document.body.classList.contains('q-preview-only');
            } catch (e) {
                wantsPreview = /[?&]preview(?:_only)?=1(?:&|$)/.test(window.location.search || '');
                previewOnly = /[?&]preview_only=1(?:&|$)/.test(window.location.search || '')
                    || document.body.classList.contains('q-preview-only');
            }
            if (!wantsPreview) {
                return;
            }

            function renderPreviewOnlyPage() {
                var html;
                try {
                    html = buildPreviewHtml(collectPayload());
                } catch (err) {
                    html = '<div style="padding:1.5rem;color:#b91c1c;">Could not prepare preview.</div>';
                }

                // Remove AdminLTE shell height entirely — it was causing a huge blank gap
                // above the quotation inside the Leads iframe modal.
                $('.wrapper').hide();
                $('#qPreviewModal').hide();
                $('.modal-backdrop').remove();
                $('body')
                    .addClass('q-preview-only')
                    .removeClass('modal-open layout-fixed sidebar-mini sidebar-collapse hold-transition')
                    .css({ paddingRight: '', overflow: 'auto', height: 'auto', minHeight: 0 });

                var $mount = $('#qPreviewPrintArea');
                if (!$mount.length) {
                    $mount = $('<div id="qPreviewPrintArea" class="q-preview-doc"></div>');
                    $('body').prepend($mount);
                } else if ($mount.closest('.wrapper, #qPreviewModal').length) {
                    $mount = $mount.detach();
                    $('body').prepend($mount);
                }
                $mount.attr('id', 'qPreviewPrintArea').addClass('q-preview-doc').html(html).show();

                // Notify parent Leads modal that preview content is ready.
                try {
                    if (window.parent && window.parent !== window) {
                        window.parent.postMessage({ type: 'mz-quotation-preview-ready' }, '*');
                    }
                } catch (e2) { /* ignore */ }
            }

            window.setTimeout(function () {
                try {
                    if (previewOnly) {
                        renderPreviewOnlyPage();
                    } else {
                        openQuotationPreview();
                    }
                } catch (err) { /* ignore */ }
            }, previewOnly ? 150 : 350);
        })();

        (function initHeaderAiSuggest() {
            var $btn = $('#qHeaderAiBtn');
            var $modal = $('#qHeaderAiModal');
            var $refresh = $modal.find('.js-q-header-ai-refresh');
            var $headerInput = $('#q_header_text');
            if (!$btn.length || !$modal.length || !$headerInput.length) {
                return;
            }

            var request = null;
            var lastSuggestions = [];
            var autoFillRequest = null;
            var autoFillInFlight = false;
            var autoFilledForDest = '';
            // Capture create-mode once so later autosave IDs do not block first-time auto-fill.
            var allowAutoHeaderAi = !(window.QUOTATION_PREFILL
                && parseInt(QUOTATION_PREFILL.id, 10) > 0);

            function showStatus(html) {
                $modal.find('.js-q-header-ai-status').html(html);
            }

            function openModal() {
                if ($modal.parent()[0] !== document.body) {
                    $modal.appendTo(document.body);
                }
                $modal.modal('show');
            }

            function setLoading(isLoading) {
                $btn.prop('disabled', !!isLoading);
                $refresh.prop('disabled', !!isLoading);
                $refresh.find('i').toggleClass('fa-spin', !!isLoading);
            }

            function currentDestination() {
                return $.trim(String($('#qDestinationInput').val() || $('[name=destination]').val() || ''));
            }

            function currentHeaderText() {
                return $.trim(String($headerInput.val() || ''));
            }

            function applyHeaderSuggestion(text) {
                text = $.trim(String(text || ''));
                if (!text) {
                    return;
                }
                $headerInput.val(text).trigger('input').trigger('change');
                try {
                    if (typeof refreshOpenQuotationPreview === 'function') {
                        refreshOpenQuotationPreview();
                    }
                } catch (ePreview) { /* ignore */ }
                try {
                    if (typeof scheduleQuotationAutosave === 'function') {
                        scheduleQuotationAutosave(400);
                    }
                } catch (eSave) { /* ignore */ }
            }

            function renderSuggestions(items) {
                lastSuggestions = [];
                var html = '';
                (items || []).forEach(function (line) {
                    line = $.trim(String(line || ''));
                    if (!line) {
                        return;
                    }
                    lastSuggestions.push(line);
                    html += '<div class="q-header-ai-item">'
                        + '<div class="q-header-ai-item-text">' + esc(line) + '</div>'
                        + '<button type="button" class="btn btn-outline-danger btn-sm q-header-ai-use js-q-header-ai-use" data-header="' + esc(line).replace(/"/g, '&quot;') + '">Use</button>'
                        + '</div>';
                });
                $modal.find('.js-q-header-ai-list').html(html);
            }

            function requestHeaderSuggestions(opts) {
                opts = opts || {};
                var refresh = !!opts.refresh;
                var destination = currentDestination();
                var exclude = Array.isArray(opts.exclude) ? opts.exclude : [];
                var payload = {
                    destination: destination,
                    refresh: refresh ? 1 : 0
                };
                if (refresh && exclude.length) {
                    payload.exclude = exclude;
                }
                return $.ajax({
                    url: absUrl('crm/ajax/ai_suggest_header.php'),
                    method: 'POST',
                    dataType: 'json',
                    data: payload
                });
            }

            function loadSuggestions(opts) {
                opts = opts || {};
                var refresh = !!opts.refresh;
                var destination = currentDestination();
                $modal.find('.js-q-header-ai-dest').text(destination ? ('Destination: ' + destination) : '');

                if (!destination) {
                    $modal.find('.js-q-header-ai-list').empty();
                    lastSuggestions = [];
                    showStatus('<div class="alert alert-warning mb-0">Please select a destination first.</div>');
                    return;
                }

                if (request && request.abort) {
                    request.abort();
                }

                if (!refresh) {
                    $modal.find('.js-q-header-ai-list').empty();
                    lastSuggestions = [];
                }

                setLoading(true);
                showStatus('<div class="text-muted py-2"><i class="fas fa-spinner fa-spin mr-2"></i>'
                    + (refresh ? 'Loading more suggestions…' : 'Generating suggestions…')
                    + '</div>');

                request = requestHeaderSuggestions({
                    refresh: refresh,
                    exclude: refresh ? lastSuggestions : []
                }).done(function (res) {
                    var items = res && Array.isArray(res.suggestions) ? res.suggestions : [];
                    if (!res || !res.success || !items.length) {
                        showStatus('<div class="alert alert-danger mb-0">' + esc((res && res.message) || 'Could not generate suggestions. Please try again.') + '</div>');
                        if (!refresh) {
                            $modal.find('.js-q-header-ai-list').empty();
                            lastSuggestions = [];
                        }
                        return;
                    }
                    showStatus('');
                    renderSuggestions(items);
                }).fail(function (xhr, status) {
                    if (status === 'abort') {
                        return;
                    }
                    var message = 'Could not generate suggestions. Please try again.';
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        message = String(xhr.responseJSON.message);
                    } else if (xhr.status === 401) {
                        message = 'Session expired. Please sign in again.';
                    }
                    showStatus('<div class="alert alert-danger mb-0">' + esc(message) + '</div>');
                    if (!refresh) {
                        $modal.find('.js-q-header-ai-list').empty();
                        lastSuggestions = [];
                    }
                }).always(function () {
                    setLoading(false);
                    request = null;
                });
            }

            function maybeAutoFillHeader() {
                if (!allowAutoHeaderAi || autoFillInFlight) {
                    return;
                }
                if (currentHeaderText()) {
                    return;
                }
                var destination = currentDestination();
                if (!destination) {
                    return;
                }
                if (autoFilledForDest && autoFilledForDest.toLowerCase() === destination.toLowerCase()) {
                    return;
                }

                if (autoFillRequest && autoFillRequest.abort) {
                    var prevAutoFill = autoFillRequest;
                    autoFillRequest = null;
                    prevAutoFill.abort();
                }

                autoFillInFlight = true;
                setLoading(true);
                $btn.find('i').addClass('fa-spin');

                var thisAutoFill = requestHeaderSuggestions({ refresh: false });
                autoFillRequest = thisAutoFill;
                thisAutoFill.done(function (res) {
                    if (autoFillRequest !== thisAutoFill) {
                        return;
                    }
                    // Do not overwrite if the user typed while the request was in flight.
                    if (currentHeaderText()) {
                        return;
                    }
                    var items = res && Array.isArray(res.suggestions) ? res.suggestions : [];
                    if (!res || !res.success || !items.length) {
                        return;
                    }
                    var pick = $.trim(String(items[0] || ''));
                    if (!pick) {
                        return;
                    }
                    autoFilledForDest = destination;
                    applyHeaderSuggestion(pick);
                }).fail(function (xhr, status) {
                    if (status === 'abort' || autoFillRequest !== thisAutoFill) {
                        return;
                    }
                    // Silent failure — user can still click AI Suggestion.
                }).always(function () {
                    if (autoFillRequest !== thisAutoFill) {
                        return;
                    }
                    autoFillInFlight = false;
                    autoFillRequest = null;
                    $btn.find('i').removeClass('fa-spin');
                    // Keep modal refresh spinner accurate if a manual load is active.
                    if (!request) {
                        setLoading(false);
                    }
                });
            }

            $modal.on('click', '.js-q-header-ai-use', function () {
                var text = String($(this).attr('data-header') || '');
                if (!text) {
                    return;
                }
                applyHeaderSuggestion(text);
                $modal.modal('hide');
            });

            $refresh.on('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                loadSuggestions({ refresh: true });
            });

            $btn.on('click', function () {
                openModal();
                loadSuggestions({ refresh: false });
            });

            // Auto-populate on destination selection during new quotation create only.
            $(document).on('change', '#qDestinationInput, [name=destination]', function () {
                maybeAutoFillHeader();
            });

            // After prefill/destination restore; delay so DB autosave baseline is ready.
            window.setTimeout(maybeAutoFillHeader, 1100);
        })();

        // Edit Lead modal (opens the same lead form used on Leads page)
        (function initQuotationEditLeadModal() {
            var $btn = $('#qEditLeadBtn');
            var $modal = $('#qLeadFormModal');
            if (!$btn.length || !$modal.length) {
                return;
            }
            var $body = $('#qLeadFormModalBody');
            var leadFormUrl = 'crm/lead_add.php?embed=1&scope=qLeadFormModal';
            var loadSeq = 0;

            function showLoading() {
                $body.html(
                    '<div class="lead-form-loading">' +
                    '<div><i class="fas fa-spinner fa-spin d-block"></i></div>Loading form…</div>'
                );
            }

            function showError(msg) {
                $body.html(
                    '<div class="lead-form-error"><i class="fas fa-exclamation-triangle mr-2"></i>' +
                    esc(msg || 'Could not load the lead form.') + '</div>'
                );
            }

            function buildPrefillFromLead(editLead) {
                var prefill = $.extend({}, editLead.payload || {}, {
                    customer_name: editLead.customer_name || '',
                    customer_phone: editLead.customer_phone || '',
                    customer_email: editLead.customer_email || '',
                    lead_source: editLead.lead_source || (editLead.payload ? editLead.payload.lead_source : '') || '',
                    referred_by: editLead.referred_by || (editLead.payload ? editLead.payload.referred_by : '') || '',
                    referred_contact_source: editLead.referred_contact_source || (editLead.payload ? editLead.payload.referred_contact_source : '') || '',
                    referred_contact_id: editLead.referred_contact_id || (editLead.payload ? editLead.payload.referred_contact_id : '') || '',
                    assign_to: editLead.assign_to || (editLead.payload ? editLead.payload.assign_to : '') || '',
                    itinerary_total_nights: (editLead.itinerary_total_nights != null && editLead.itinerary_total_nights !== '')
                        ? editLead.itinerary_total_nights
                        : ((editLead.payload && editLead.payload.itinerary_total_nights != null)
                            ? editLead.payload.itinerary_total_nights
                            : '')
                });
                if (prefill.itinerary_total_nights === '' || prefill.itinerary_total_nights == null || Number(prefill.itinerary_total_nights) < 1) {
                    var nightMap = (editLead.payload && editLead.payload.itinerary_dest_nights) || {};
                    var nightSum = 0;
                    if (nightMap && typeof nightMap === 'object') {
                        Object.keys(nightMap).forEach(function (k) {
                            nightSum += Math.max(parseInt(nightMap[k], 10) || 0, 0);
                        });
                    }
                    if (nightSum > 0) {
                        prefill.itinerary_total_nights = nightSum;
                    }
                }
                return prefill;
            }

            function loadLeadForm(editLead) {
                var seq = ++loadSeq;
                showLoading();
                $body.load(leadFormUrl, function (response, status) {
                    if (seq !== loadSeq) {
                        return;
                    }
                    if (status === 'error' || !$.trim(response)) {
                        showError('Could not load the lead form. Please try again.');
                        return;
                    }
                    var $form = $body.find('form.crm-lead-create-form').first();
                    if (!$form.length) {
                        showError('Lead form markup is missing.');
                        return;
                    }
                    $form.attr('data-save-url', 'crm/ajax/update_lead.php');
                    $form.find('input[name="lead_id"]').remove();
                    $form.prepend('<input type="hidden" name="lead_id" value="' + String(editLead.id) + '">');
                    $form.attr('data-lead-prefill', JSON.stringify(buildPrefillFromLead(editLead)));
                    if (typeof window.initLeadCreateForm === 'function') {
                        window.initLeadCreateForm($form[0]);
                    }
                    $form.find('.js-lead-submit-btn').html('Save Changes <i class="fas fa-arrow-right"></i>');
                });
            }

            function openEditLeadModal() {
                var leadId = parseInt($('#q_lead_id').val(), 10) || parseInt($btn.attr('data-lead-id'), 10) || 0;
                if (!leadId) {
                    window.alert('No linked lead found for this quotation.');
                    return;
                }
                $('#qLeadFormModalLabel').html('<i class="fas fa-user-edit"></i><span>Edit Lead</span>');
                $modal.modal('show');
                showLoading();
                $.getJSON('crm/ajax/get_lead.php', { lead_id: leadId })
                    .done(function (res) {
                        if (!res || !res.success || !res.lead) {
                            showError((res && res.message) ? res.message : 'Could not load lead details.');
                            return;
                        }
                        loadLeadForm(res.lead);
                    })
                    .fail(function () {
                        showError('Could not load lead details. Please try again.');
                    });
            }

            $btn.on('click', function () {
                openEditLeadModal();
            });

            $(document).on('click', '#qLeadFormModal .btn-lead-form-cancel', function () {
                $modal.modal('hide');
            });

            $(document).on('crm:lead-created', function (_ev, response) {
                if (!$modal.hasClass('show') && !$modal.is(':visible')) {
                    // Still allow sync if save happened from this page's modal that already closed.
                }
                var lead = response && response.lead ? response.lead : null;
                if (!lead || !lead.id) {
                    return;
                }
                var myLeadId = parseInt($('#q_lead_id').val(), 10) || 0;
                if (myLeadId && myLeadId !== parseInt(lead.id, 10)) {
                    return;
                }
                var syncPayload = {
                    type: 'mz-data-changed',
                    resource: 'leads',
                    lead_id: parseInt(lead.id, 10) || 0,
                    guest_name: lead.guest_name || lead.customer_name || '',
                    mobile_no: lead.mobile_no || lead.customer_phone || '',
                    email: lead.email != null ? lead.email : (lead.customer_email || ''),
                    reference_name: lead.reference_name || '',
                    destination: lead.destination || '',
                    tentative_date: lead.tentative_date || '',
                    no_of_adults: lead.no_of_adults,
                    no_of_children: lead.no_of_children,
                    no_of_infants: lead.no_of_infants,
                    children_ages: Array.isArray(lead.children_ages) ? lead.children_ages : [],
                    sidebar: response.sidebar || null,
                    at: Date.now()
                };
                if (typeof window.applyLinkedLeadSync === 'function') {
                    window.applyLinkedLeadSync(syncPayload);
                }
                window.setTimeout(function () {
                    $modal.modal('hide');
                }, 350);
            });
        })();
    });

})(jQuery);
