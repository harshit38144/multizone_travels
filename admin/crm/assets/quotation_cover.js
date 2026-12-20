/**
 * Optional quotation cover page: picker, preview markup, and footer toggle.
 */
(function (window, $) {
    'use strict';

    var state = {
        id: 0,
        image: '',
        name: '',
        destination: '',
        overlay: false,
        enabled: false,
        design: null
    };
    var pickerSelection = null;
    var pickerOpenedFromToggle = false;
    var covers = [];
    var bound = false;

    function locked() {
        return window.Q_COVER_LOCKED === true;
    }

    function absUrl(path) {
        path = String(path || '');
        if (!path) {
            return '';
        }
        if (/^(https?:)?\/\//i.test(path) || /^data:/i.test(path)) {
            return path;
        }
        try {
            var base = document.querySelector('base[href]');
            return new URL(path.replace(/^\//, ''), base && base.href ? base.href : window.location.href).href;
        } catch (err) {
            return path;
        }
    }

    function esc(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function fieldValue(selector, fallback) {
        try {
            var value = String($(selector).val() || '').trim();
            if (value) {
                return value;
            }
        } catch (err) { /* ignore */ }
        return String(fallback || '').trim();
    }

    function pad2(value) {
        var n = parseInt(value, 10);
        if (isNaN(n) || n < 0) {
            n = 0;
        }
        return String(n).padStart(2, '0');
    }

    function titleCase(value) {
        return String(value || '').toLowerCase().replace(/\b([a-z])/g, function (ch) {
            return ch.toUpperCase();
        });
    }

    function formatDestinations(raw) {
        var text = String(raw || '').trim();
        if (!text) {
            return 'Destination';
        }
        var parts = text.split(/\s*(?:,|\/|&|\band\b)\s*/i).map(function (part) {
            return part.trim();
        }).filter(Boolean);
        if (parts.length > 1) {
            return parts.map(titleCase).join(' & ');
        }
        if (text === text.toUpperCase()) {
            return titleCase(text);
        }
        return text;
    }

    function destSizeClass(name) {
        var len = String(name || '').length;
        if (len > 28) {
            return ' is-xs';
        }
        if (len > 18) {
            return ' is-sm';
        }
        if (len > 12) {
            return ' is-md';
        }
        return '';
    }

    function formatSalutation(value) {
        var key = String(value || '').trim().toLowerCase().replace(/\.$/, '');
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
        return titleMap[key] || '';
    }

    function formatGuestName(name, initial) {
        name = String(name || '').trim();
        if (!name) {
            return 'Guest';
        }
        var titleMatch = name.match(/^(mr|mrs|ms|miss|mstr|master|dr|prof)\.?\s+/i);
        if (titleMatch) {
            var existing = formatSalutation(titleMatch[1]) || titleMatch[1];
            return existing + ' ' + name.slice(titleMatch[0].length).trim();
        }
        var salutation = formatSalutation(initial);
        return salutation ? (salutation + ' ' + name) : name;
    }

    function parseDate(str) {
        str = String(str || '').trim();
        var m = str.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/);
        if (m) {
            return new Date(parseInt(m[3], 10), parseInt(m[2], 10) - 1, parseInt(m[1], 10));
        }
        m = str.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (m) {
            return new Date(parseInt(m[1], 10), parseInt(m[2], 10) - 1, parseInt(m[3], 10));
        }
        var d = new Date(str);
        return isNaN(d.getTime()) ? null : d;
    }

    function formatShortDate(str) {
        var d = parseDate(str);
        if (!d) {
            return String(str || '').trim();
        }
        var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        return pad2(d.getDate()) + ' ' + months[d.getMonth()] + ' ' + d.getFullYear();
    }

    function formatLongDate(date) {
        var months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        return date.getDate() + ' ' + months[date.getMonth()] + ' ' + date.getFullYear();
    }

    function coverRef(payload) {
        var meta = window.QUOTATION_PREVIEW_META || {};
        var ref = String(meta.quotation_uid || '').trim();
        if (!ref && payload && payload.id) {
            ref = 'QT-' + payload.id;
        }
        var m = ref.match(/^LD-?(\d+)$/i);
        if (m) {
            return 'QTN' + m[1];
        }
        return ref || 'Quotation';
    }

    function plainText(html) {
        return String(html || '')
            .replace(/<style[\s\S]*?<\/style>/gi, ' ')
            .replace(/<[^>]+>/g, ' ')
            .replace(/&nbsp;/gi, ' ')
            .replace(/&amp;/gi, '&')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function editorHtml(selector, fallback) {
        try {
            var $el = $(selector);
            if ($el.length && typeof $el.summernote === 'function' && $el.next('.note-editor').length) {
                return String($el.summernote('code') || '');
            }
            if ($el.length) {
                return String($el.val() || '');
            }
        } catch (err) { /* ignore */ }
        return String(fallback || '');
    }

    function parseJson(value, fallback) {
        if (Array.isArray(value) || (value && typeof value === 'object')) {
            return value;
        }
        try {
            var parsed = JSON.parse(String(value || ''));
            return parsed == null ? fallback : parsed;
        } catch (err) {
            return fallback;
        }
    }

    function inclusionSections(html) {
        var found = {};
        String(html || '').replace(/data-sec=["']([^"']+)["']/gi, function (_, key) {
            found[String(key || '').toLowerCase()] = true;
            return _;
        });
        return found;
    }

    function sectionExcluded(exclusionHtml, key, pattern) {
        var html = String(exclusionHtml || '');
        var re = new RegExp('data-sec=["\\\']' + key + '["\\\'][\\s\\S]*?(?=data-sec=|$)', 'i');
        var block = html.match(re);
        var text = plainText(block ? block[0] : '');
        if (!text) {
            text = plainText(html);
        }
        return pattern.test(text) && /\b(not included|none are included|excluded|not part of)\b/i.test(text);
    }

    function flightRows(payload) {
        var rows = parseJson(payload && payload.flights_json, []);
        if (!Array.isArray(rows) || !rows.length) {
            try {
                if (typeof window.collectFlights === 'function') {
                    rows = window.collectFlights() || [];
                }
            } catch (err) { /* ignore */ }
        }
        return Array.isArray(rows) ? rows : [];
    }

    function rowLooksLikeTrain(row) {
        var blob = [row && row.name, row && row.fl_tr_no, row && row.pnr].join(' ');
        return /\b(train|railway|rail|express|rajdhani|shatabdi|duronto|vande|irctc)\b/i.test(blob);
    }

    function hotelRows(payload) {
        var data = parseJson(payload && payload.hotels_json, []);
        var rows = [];
        if (Array.isArray(data)) {
            rows = data;
        } else if (data && Array.isArray(data.categories)) {
            data.categories.forEach(function (cat) {
                (cat && Array.isArray(cat.hotels) ? cat.hotels : []).forEach(function (hotel) {
                    rows.push(hotel);
                });
            });
        } else if (data && Array.isArray(data.hotels)) {
            rows = data.hotels;
        }
        return rows;
    }

    function mealLabel(inclusionText) {
        var text = String(inclusionText || '');
        var breakfastOnly = /\bbreakfast\b/i.test(text) && !/\b(lunch|dinner|map|ap|all meals)\b/i.test(text);
        return breakfastOnly ? 'Breakfast' : 'Meals';
    }

    function coverIcon(name) {
        var icons = {
            user: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 12a4.2 4.2 0 1 0-4.2-4.2A4.2 4.2 0 0 0 12 12zm0 2.1c-3.5 0-7.2 1.8-7.2 4.4V20h14.4v-1.5c0-2.6-3.7-4.4-7.2-4.4z"/></svg>',
            calendar: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3.2h1.6V5h6.8V3.2H17V5h1.6A1.8 1.8 0 0 1 20.4 6.8v12A1.8 1.8 0 0 1 18.6 20.6H5.4A1.8 1.8 0 0 1 3.6 18.8v-12A1.8 1.8 0 0 1 5.4 5H7V3.2zM5.4 9.2v9.6h13.2V9.2H5.4zm2.2 2.2h2.2v2.2H7.6v-2.2zm4.2 0h2.2v2.2h-2.2v-2.2zm4.2 0H18v2.2h-2.2v-2.2z"/></svg>',
            users: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9.2 11.2a3.4 3.4 0 1 0-3.4-3.4 3.4 3.4 0 0 0 3.4 3.4zm7.2.4a2.8 2.8 0 1 0-2.8-2.8 2.8 2.8 0 0 0 2.8 2.8zM9.2 13c-2.9 0-6 1.5-6 3.7V18h12v-1.3c0-2.2-3.1-3.7-6-3.7zm7.2.5c-.5 0-1 .1-1.5.2 1.2.8 2 1.9 2 3.2V18H21v-1.1c0-1.9-2.3-3.4-4.6-3.4z"/></svg>',
            flight: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15.2 13.4 11V5.4a1.4 1.4 0 0 0-2.8 0V11L3 15.2v1.7l7.6-2.3v4.2l-2 1.2v1.3L12 20.4l3.4.9V20l-2-1.2v-4.2l7.6 2.3z"/></svg>',
            train: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7.2 3.4h9.6A2.8 2.8 0 0 1 19.6 6.2v8.4a2.6 2.6 0 0 1-1.5 2.4l1.5 2.6h-1.8l-1.2-2.1H7.4L6.2 19.6H4.4l1.5-2.6a2.6 2.6 0 0 1-1.5-2.4V6.2A2.8 2.8 0 0 1 7.2 3.4zM6.6 7v3.2h10.8V7H6.6zm1.5 8.4a1.1 1.1 0 1 0-1.1-1.1 1.1 1.1 0 0 0 1.1 1.1zm7.8 0a1.1 1.1 0 1 0-1.1-1.1 1.1 1.1 0 0 0 1.1 1.1z"/></svg>',
            visa: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.2 3.4h11.6A1.8 1.8 0 0 1 19.6 5.2v13.6a1.8 1.8 0 0 1-1.8 1.8H6.2a1.8 1.8 0 0 1-1.8-1.8V5.2A1.8 1.8 0 0 1 6.2 3.4zm1.4 3.2v1.6h8.8V6.6H7.6zm0 3.2v1.5h5.4V9.8H7.6zM12 12.2a2.3 2.3 0 1 0 2.3 2.3A2.3 2.3 0 0 0 12 12.2zm-3.6 6.2h7.2c0-1.5-1.6-2.6-3.6-2.6s-3.6 1.1-3.6 2.6z"/></svg>',
            hotel: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4.2 20.4V6.2A1.8 1.8 0 0 1 6 4.4h7.2A1.8 1.8 0 0 1 15 6.2v2.2h3.2A1.8 1.8 0 0 1 20 10.2v10.2h-1.8v-2.2H5.9v2.2H4.2zm3.2-12.2h2.2V6.2H7.4zm3.6 0h2.2V6.2H11zm-3.6 3.4h2.2V9.4H7.4zm3.6 0h2.2V9.4H11zm5.4 1.2h1.8v-1.6h-1.8zm0 3.4h1.8v-1.6h-1.8zM8.6 18.2h6.8v-3.2H8.6z"/></svg>',
            meals: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7.2 3.4v7.1a2.3 2.3 0 0 0 1.6 2.2V20.6H7.1V12.7A2.3 2.3 0 0 0 5.5 10.5V3.4h1.7zm3.1 0v5.2c0 .7.3 1.3.9 1.6V3.4h1.5v16.9h-1.7v-8.3A3.2 3.2 0 0 1 8.6 8.8V3.4h1.7zM16.8 3.4c1.8 0 3.2 2.2 3.2 5.3 0 2.4-1 4.3-2.4 5v6.9h-1.7V3.4z"/></svg>',
            sightseeing: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4.2a5.2 5.2 0 0 1 5.2 5.2c0 3.7-5.2 9.8-5.2 9.8S6.8 13.1 6.8 9.4A5.2 5.2 0 0 1 12 4.2zm0 3.1A2.1 2.1 0 1 0 14.1 9.4 2.1 2.1 0 0 0 12 7.3zM4.4 19.2h15.2v1.6H4.4z"/></svg>',
            transfers: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5.2 11.2 6.6 7.4A2 2 0 0 1 8.5 6h7a2 2 0 0 1 1.9 1.4l1.4 3.8H20v5.2h-1.4v1.5a1.3 1.3 0 0 1-2.6 0v-1.5H8v1.5a1.3 1.3 0 0 1-2.6 0v-1.5H4v-5.2zm2.3-.2h9l-.8-2.3a.6.6 0 0 0-.6-.4h-6.2a.6.6 0 0 0-.6.4zM7.4 14.6a1 1 0 1 0-1-1 1 1 0 0 0 1 1zm9.2 0a1 1 0 1 0-1-1 1 1 0 0 0 1 1z"/></svg>',
            insurance: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3.2 19.4 6v5.3c0 4.5-3 7.7-7.4 9.3-4.4-1.6-7.4-4.8-7.4-9.3V6zm-1.1 11.3 4.6-4.6-1.2-1.2-3.4 3.4-1.6-1.6-1.2 1.2z"/></svg>',
            cruise: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4.2 16.2h15.6l-1.5 3.1a2 2 0 0 1-1.8 1.1H7.5a2 2 0 0 1-1.8-1.1zm2.2-1.6 1.2-5.2h2.1V6.2h4.6v3.2h2.2l1.3 5.2zM11.2 4h1.6v1.6h-1.6z"/></svg>',
            activities: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13.2 4.2a1.7 1.7 0 1 1-1.7 1.7 1.7 1.7 0 0 1 1.7-1.7zM8.1 8.1l2.2 1.1 1.5-1.8 2.4 2.2-1.3 1.5 2.2 1.1-.7 1.6-2.8-1.4-1.2 1.5 2.4 4.3-1.6.9-2.6-4.6-1.8 2.2H4.6l3.1-4.2-1.8-.9.8-1.6 1.4.1z"/></svg>',
            itinerary: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7.2 4.2h9.6A1.8 1.8 0 0 1 18.6 6v13.2l-2.4-1.4-2.4 1.4-2.4-1.4-2.4 1.4V6A1.8 1.8 0 0 1 7.2 4.2zm1.6 3.2v1.5h6.4V7.4H8.8zm0 3.2v1.5h6.4v-1.5H8.8zm0 3.2v1.5h4.2v-1.5H8.8z"/></svg>'
        };
        return icons[name] || '';
    }

    function detectIncludedServices(payload) {
        payload = payload || {};
        var inclusionHtml = editorHtml('#qed_inclusion', payload.inclusion);
        var exclusionHtml = editorHtml('#qed_exclusion', payload.exclusion);
        if (window.CrmCoverDesign && typeof CrmCoverDesign.includedServices === 'function') {
            return CrmCoverDesign.includedServices(payload, {
                inclusionHtml: inclusionHtml,
                exclusionHtml: exclusionHtml,
                flights: flightRows(payload),
                hotels: hotelRows(payload),
                itinerary: parseJson(payload.itinerary_json != null ? payload.itinerary_json : payload.itinerary, [])
            }).map(function (service) {
                return { key: service.key, label: service.label, icon: service.key };
            });
        }
        return [];
    }

    function readCoverData(payload) {
        payload = payload || {};
        var nights = parseInt(fieldValue('#q_nights', payload.no_of_nights), 10);
        if (isNaN(nights) || nights < 0) {
            nights = 0;
        }
        var adults = parseInt(fieldValue('#q_adults', payload.no_of_adults), 10);
        var children = parseInt(fieldValue('#q_children', payload.no_of_children), 10);
        var infants = parseInt(fieldValue('#q_infants', payload.no_of_infants), 10);
        if (isNaN(adults) || adults < 0) adults = 0;
        if (isNaN(children) || children < 0) children = 0;
        if (isNaN(infants) || infants < 0) infants = 0;
        var meta = window.QUOTATION_PREVIEW_META || {};
        return {
            logo: absUrl(meta.cover_logo || 'img/awer.png'),
            header: fieldValue('#q_header_text', payload.header_text),
            destination: formatDestinations(fieldValue('[name=destination]', payload.destination)),
            nights: nights,
            days: nights + 1,
            guest: formatGuestName(fieldValue('[name=guest_name]', payload.guest_name), meta.guest_initial),
            travelDate: formatShortDate(fieldValue('#q_tentative_date', payload.tentative_date)),
            adults: adults,
            children: children,
            infants: infants,
            travellers: travellerLabel(adults, children, infants),
            services: detectIncludedServices(payload),
            ref: coverRef(payload),
            quoteDate: formatLongDate(new Date())
        };
    }

    function travellerLabel(adults, children, infants) {
        var bits = [];
        if (adults > 0) {
            bits.push(pad2(adults) + ' Adult' + (adults === 1 ? '' : 's'));
        }
        if (children > 0) {
            bits.push(pad2(children) + ' Child' + (children === 1 ? '' : 'ren'));
        }
        if (infants > 0) {
            bits.push(pad2(infants) + ' Infant' + (infants === 1 ? '' : 's'));
        }
        return bits.join(' · ');
    }

    function guestBarHtml(data) {
        var cols = [];
        cols.push(
            '<div class="q-cover-guest-col">' +
            '<div class="q-cover-guest-label">' + coverIcon('user') + 'Prepared For</div>' +
            '<div class="q-cover-guest-value">' + esc(data.guest) + '</div>' +
            '</div>'
        );
        if (data.travelDate) {
            cols.push(
                '<div class="q-cover-guest-col">' +
                '<div class="q-cover-guest-label">' + coverIcon('calendar') + 'Travel Date</div>' +
                '<div class="q-cover-guest-value">' + esc(data.travelDate) + '</div>' +
                '</div>'
            );
        }
        if (data.travellers) {
            cols.push(
                '<div class="q-cover-guest-col">' +
                '<div class="q-cover-guest-label">' + coverIcon('users') + 'Travellers</div>' +
                '<div class="q-cover-guest-value">' + esc(data.travellers) + '</div>' +
                '</div>'
            );
        }
        return '<div class="q-cover-guest-bar" data-cols="' + cols.length + '">' + cols.join('') + '</div>';
    }

    function coverServiceImage(key) {
        var meta = window.QUOTATION_PREVIEW_META || {};
        var icons = meta.service_icons || {};
        var path = icons && icons[key] ? String(icons[key]) : '';
        if (!path) {
            return '';
        }
        return absUrl(path);
    }

    function servicesHtml(services) {
        if (!services || !services.length) {
            return '';
        }
        return '<div class="q-cover-services">' + services.map(function (service) {
            var image = coverServiceImage(service.key);
            var icon = image
                ? '<img src="' + esc(image) + '" alt="">'
                : coverIcon(service.icon);
            return '<div class="q-cover-svc">' +
                '<span class="q-cover-svc-ico">' + icon + '</span>' +
                '<span class="q-cover-svc-label">' + esc(service.label) + '</span>' +
                '</div>';
        }).join('') + '</div>';
    }

    function notifyParent() {
        try {
            if (window.parent && window.parent !== window) {
                window.parent.postMessage({
                    type: 'mz-quotation-cover-state',
                    enabled: !!state.enabled,
                    locked: locked()
                }, '*');
            }
        } catch (err) { /* ignore */ }
    }

    function syncToggle() {
        var on = !!state.enabled;
        $('#qCoverPageToggle, #leadQPreviewCoverBtn')
            .toggleClass('is-on', on)
            .attr('aria-pressed', on ? 'true' : 'false')
            .prop('disabled', locked());
        $('#q_cover_page_id').val(on ? String(state.id || 0) : '0');
        $('#q_cover_page_image').val(on ? String(state.image || '') : '');
        notifyParent();
    }

    function emitChange() {
        syncToggle();
        $(document).trigger('qCoverPageChanged');
    }

    function buildPreviewHtml(payload) {
        if (!state.enabled || !state.image) {
            return '';
        }
        var data = readCoverData(payload);
        var changeBtn = locked()
            ? ''
            : '<button type="button" class="q-cover-change-btn">Change Cover</button>';
        if (state.design && window.CrmCoverDesign) {
            var html = CrmCoverDesign.pageHtml(state.design, CrmCoverDesign.fromCoverData(data), {
                image: state.image,
                changeBtn: changeBtn
            });
            window.setTimeout(function () {
                CrmCoverDesign.fitAll(document);
            }, 0);
            return html;
        }
        var header = data.header
            ? '<div class="q-cover-kicker">' + esc(data.header) + '</div>'
            : '';
        return '<div class="q-preview-cover-page">' +
            '<img class="q-preview-cover-image" src="' + esc(absUrl(state.image)) + '" alt="Quotation cover">' +
            '<div class="q-cover-stage">' +
            '<div class="q-cover-top">' +
            '<div class="q-cover-logo"><img src="' + esc(data.logo) + '" alt="Multi Zone Travels"></div>' +
            header +
            '<div class="q-cover-dest' + destSizeClass(data.destination) + '">' + esc(data.destination) + '</div>' +
            '<div class="q-cover-duration">' + pad2(data.nights) + ' Nights | ' + pad2(data.days) + ' Days</div>' +
            '</div>' +
            '<div class="q-cover-bottom">' +
            guestBarHtml(data) +
            servicesHtml(data.services) +
            '<div class="q-cover-foot">' + esc(data.ref) + ' &nbsp;|&nbsp; ' + esc(data.quoteDate) + '</div>' +
            '</div>' +
            '</div>' +
            changeBtn +
            '</div>';
    }

    function refreshPreview(payload) {
        var page = document.querySelector('#qPreviewPrintArea .q-preview-cover-page');
        if (!page) {
            return;
        }
        var wrap = document.createElement('div');
        wrap.innerHTML = buildPreviewHtml(payload);
        if (wrap.firstElementChild) {
            page.parentNode.replaceChild(wrap.firstElementChild, page);
        }
        if (window.CrmCoverDesign) {
            CrmCoverDesign.fitAll(document);
        }
    }

    function paintCoverCards() {
        if (!window.CrmCoverDesign) {
            return;
        }
        var data = CrmCoverDesign.fromCoverData(readCoverData(window.QUOTATION_PREFILL || {}));
        $('#qCoverGrid .q-cover-card').each(function () {
            var id = Number($(this).attr('data-id') || 0);
            var cover = covers.filter(function (item) {
                return Number(item.id) === id;
            })[0];
            if (!cover || !cover.design) {
                return;
            }
            var art = this.querySelector('.q-cover-card-art');
            if (!art) {
                return;
            }
            art.innerHTML = '<span class="qcp-designed-thumb">' + CrmCoverDesign.renderCanvas(cover.design, data, { image: cover.image }) + '</span>';
            CrmCoverDesign.fitCanvas(art);
        });
    }

    function currentDestination() {
        var dest = '';
        try {
            dest = String($('[name=destination]').val() || '').trim();
        } catch (err) { /* ignore */ }
        if (!dest && window.QUOTATION_PREFILL && QUOTATION_PREFILL.destination) {
            dest = String(QUOTATION_PREFILL.destination || '').trim();
        }
        return dest;
    }

    function renderGrid(filter) {
        var term = String(filter || '').toLowerCase().trim();
        var $grid = $('#qCoverGrid');
        var $empty = $('#qCoverEmpty');
        var html = '';
        var shown = 0;
        covers.forEach(function (cover) {
            var hay = (String(cover.name || '') + ' ' + String(cover.destination || '')).toLowerCase();
            if (term && hay.indexOf(term) === -1) {
                return;
            }
            shown += 1;
            var selected = pickerSelection && Number(pickerSelection.id) === Number(cover.id);
            html += '<button type="button" class="q-cover-card' + (selected ? ' is-selected' : '') + '" data-id="' + esc(cover.id) + '">' +
                '<span class="q-cover-card-check"><i class="fas fa-check"></i></span>' +
                '<span class="q-cover-card-art">' +
                '<img src="' + esc(absUrl(cover.image)) + '" alt="' + esc(cover.name || 'Cover') + '">' +
                '</span>' +
                '<span class="q-cover-card-meta">' +
                '<span class="q-cover-card-name">' + esc(cover.name || 'Cover page') + '</span>' +
                '<span class="q-cover-card-dest">' + esc(cover.destination || '') + '</span>' +
                '</span>' +
                '</button>';
        });
        $grid.html(html);
        paintCoverCards();
        window.requestAnimationFrame(function () {
            paintCoverCards();
        });
        $empty.prop('hidden', shown > 0 || covers.length > 0 && shown > 0);
        if (!covers.length) {
            $empty.prop('hidden', false);
            $grid.empty();
        } else if (!shown) {
            $empty.prop('hidden', false).find('h6').text('No Cover Pages Found');
            $empty.find('p').text('No cover pages matched your search.');
        } else {
            $empty.find('h6').text('No Cover Pages Found');
            $empty.find('p').text('Create a quotation cover page in Masters, then select it here.');
        }
        $('#qCoverApplyBtn').prop('disabled', !pickerSelection);
    }

    function openPicker(fromToggle) {
        if (locked()) {
            return;
        }
        pickerOpenedFromToggle = !!fromToggle;
        pickerSelection = state.enabled ? {
            id: state.id,
            image: state.image,
            name: state.name,
            destination: state.destination,
            overlay: state.overlay,
            design: state.design
        } : null;
        var $modal = $('#qCoverSelectModal');
        if (!$modal.length) {
            return;
        }
        if (!$modal.parent().is('body')) {
            $modal.appendTo('body');
        }
        $('#qCoverSearch').val('');
        $('#qCoverLoading').show();
        $('#qCoverGrid').empty();
        $('#qCoverEmpty').prop('hidden', true);
        $('#qCoverApplyBtn').prop('disabled', true);
        $modal.modal('show');
        $.ajax({
            url: 'crm/ajax/quote_cover_options.php',
            method: 'GET',
            dataType: 'json',
            data: { destination: currentDestination() }
        }).done(function (res) {
            covers = (res && res.success && Array.isArray(res.covers)) ? res.covers : [];
            if (pickerSelection) {
                var still = covers.filter(function (cover) {
                    return Number(cover.id) === Number(pickerSelection.id);
                })[0];
                if (still) {
                    pickerSelection = still;
                }
            } else if (covers.length) {
                var dest = currentDestination().toLowerCase();
                var preferred = covers.filter(function (cover) {
                    return dest && String(cover.destination || '').toLowerCase() === dest && cover.is_default;
                })[0] || covers.filter(function (cover) {
                    return dest && String(cover.destination || '').toLowerCase() === dest;
                })[0] || null;
                if (preferred) {
                    pickerSelection = preferred;
                }
            }
            $('#qCoverLoading').hide();
            renderGrid('');
        }).fail(function () {
            covers = [];
            $('#qCoverLoading').hide();
            renderGrid('');
        });
    }

    function applySelection() {
        if (!pickerSelection || !pickerSelection.image) {
            return;
        }
        state.id = Number(pickerSelection.id) || 0;
        state.image = String(pickerSelection.image || '');
        state.name = String(pickerSelection.name || '');
        state.destination = String(pickerSelection.destination || '');
        state.overlay = false;
        state.design = pickerSelection.design || null;
        state.enabled = state.id > 0 && state.image !== '';
        pickerOpenedFromToggle = false;
        $('#qCoverSelectModal').modal('hide');
        emitChange();
    }

    function clearCover() {
        state.id = 0;
        state.image = '';
        state.name = '';
        state.destination = '';
        state.overlay = false;
        state.design = null;
        state.enabled = false;
        emitChange();
    }

    function toggleFromFooter() {
        if (locked()) {
            return;
        }
        if (state.enabled) {
            clearCover();
            return;
        }
        syncTogglePending(true);
        openPicker(true);
    }

    function syncTogglePending(on) {
        $('#qCoverPageToggle, #leadQPreviewCoverBtn')
            .toggleClass('is-on', !!on)
            .attr('aria-pressed', on ? 'true' : 'false');
    }

    function restoreParentPreview() {
        if ($('#qPreviewModal').hasClass('show')) {
            $('body').addClass('modal-open');
        }
    }

    function bind() {
        if (bound) {
            return;
        }
        bound = true;

        $(document).on('click', '#qCoverPageToggle', function (e) {
            e.preventDefault();
            toggleFromFooter();
        });

        $(document).on('click', '.q-cover-change-btn', function (e) {
            e.preventDefault();
            e.stopPropagation();
            openPicker(false);
        });

        $(document).on('click', '#qCoverGrid .q-cover-card', function () {
            var id = Number($(this).attr('data-id') || 0);
            pickerSelection = covers.filter(function (cover) {
                return Number(cover.id) === id;
            })[0] || null;
            renderGrid($('#qCoverSearch').val());
        });

        $(document).on('input', '#qCoverSearch', function () {
            renderGrid($(this).val());
        });

        $(document).on('click', '#qCoverApplyBtn', function () {
            applySelection();
        });

        $('#qCoverSelectModal').on('shown.bs.modal', function () {
            $('.modal-backdrop').last().addClass('q-cover-backdrop');
            $('body').addClass('q-cover-picker-open');
            if (window.CrmCoverDesign) {
                CrmCoverDesign.fitAll(document.getElementById('qCoverSelectModal') || document);
            }
        });

        $('#qCoverSelectModal').on('hidden.bs.modal', function () {
            $('body').removeClass('q-cover-picker-open');
            if (pickerOpenedFromToggle && !state.enabled) {
                syncTogglePending(false);
            }
            pickerOpenedFromToggle = false;
            restoreParentPreview();
            notifyParent();
        });

        window.addEventListener('message', function (ev) {
            var data = ev && ev.data;
            if (!data || typeof data !== 'object') {
                return;
            }
            if (data.type === 'mz-quotation-cover-toggle') {
                toggleFromFooter();
            }
        });

        window.qToggleQuotationCover = toggleFromFooter;
        syncToggle();
        $(document).on('shown.bs.modal', '#qPreviewModal', function () {
            if (window.CrmCoverDesign) {
                CrmCoverDesign.fitAll(document);
            }
        });
    }

    window.CrmQuotationCover = {
        buildPreviewHtml: buildPreviewHtml,
        refreshPreview: refreshPreview,
        printCss: [
            '.q-preview-cover-page{position:relative!important;width:210mm!important;margin:-5mm -12mm 0!important;height:297mm!important;max-height:297mm!important;overflow:hidden!important;background:#fff!important;page-break-after:always!important;break-after:page!important;page-break-inside:avoid!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;}',
            '.q-preview-cover-page img.q-preview-cover-image{width:100%!important;height:100%!important;object-fit:cover!important;object-position:center!important;display:block!important;}',
            '.q-preview-cover-page::before{content:""!important;position:absolute!important;inset:0!important;z-index:1!important;background:linear-gradient(180deg,rgba(8,18,32,.46) 0%,rgba(8,18,32,.18) 30%,rgba(8,18,32,0) 50%,rgba(6,12,22,.2) 66%,rgba(4,8,16,.74) 86%,rgba(3,6,12,.9) 100%)!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;}',
            '.q-cover-stage{position:absolute!important;inset:0!important;z-index:2!important;display:flex!important;flex-direction:column!important;align-items:center!important;justify-content:space-between!important;padding:26px 28px 18px!important;text-align:center!important;}',
            '.q-cover-top,.q-cover-bottom{display:flex!important;flex-direction:column!important;align-items:center!important;width:100%!important;}',
            '.q-cover-logo{position:relative!important;display:inline-flex!important;align-items:center!important;justify-content:center!important;background:transparent!important;border:0!important;border-radius:0!important;padding:16px 28px!important;box-shadow:none!important;overflow:visible!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;}',
            '.q-cover-logo::before{content:""!important;position:absolute!important;left:50%!important;top:50%!important;width:148%!important;height:168%!important;transform:translate(-50%,-50%)!important;background:radial-gradient(ellipse at center,rgba(255,255,255,.94) 0%,rgba(255,255,255,.62) 36%,rgba(255,255,255,.22) 60%,rgba(255,255,255,0) 78%)!important;filter:blur(16px)!important;-webkit-filter:blur(16px)!important;pointer-events:none!important;z-index:0!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;}',
            '.q-cover-logo img{position:relative!important;z-index:1!important;display:block!important;height:58px!important;width:auto!important;max-width:210px!important;object-fit:contain!important;background:transparent!important;}',
            '.q-cover-kicker{margin-top:16px!important;color:#fff!important;font-family:"Playfair Display",Georgia,serif!important;font-size:22px!important;font-weight:700!important;letter-spacing:.16em!important;text-transform:uppercase!important;text-shadow:0 2px 10px rgba(15,23,42,.35)!important;max-width:92%!important;}',
            '.q-cover-dest{margin-top:2px!important;color:#fff!important;font-family:"Great Vibes","Segoe Script",cursive!important;font-size:72px!important;line-height:1.02!important;text-shadow:0 3px 14px rgba(15,23,42,.38)!important;max-width:92%!important;overflow-wrap:anywhere!important;}',
            '.q-cover-dest.is-md{font-size:56px!important;}.q-cover-dest.is-sm{font-size:44px!important;}.q-cover-dest.is-xs{font-size:34px!important;}',
            '.q-cover-duration{margin-top:4px!important;color:#fff!important;font-size:16px!important;font-weight:700!important;letter-spacing:.04em!important;text-shadow:0 2px 8px rgba(15,23,42,.35)!important;}',
            '.q-cover-guest-bar{width:88%!important;display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;align-items:stretch!important;padding:14px 6px!important;border-radius:22px!important;border:1px solid rgba(255,255,255,.24)!important;background:rgba(10,16,26,.64)!important;box-shadow:0 16px 32px rgba(0,0,0,.28)!important;color:#fff!important;backdrop-filter:blur(12px)!important;-webkit-backdrop-filter:blur(12px)!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;}',
            '.q-cover-guest-bar[data-cols="2"]{grid-template-columns:repeat(2,minmax(0,1fr))!important;}',
            '.q-cover-guest-bar[data-cols="1"]{grid-template-columns:minmax(0,1fr)!important;}',
            '.q-cover-guest-col{padding:2px 12px!important;min-width:0!important;}',
            '.q-cover-guest-col + .q-cover-guest-col{border-left:1px solid rgba(255,255,255,.28)!important;}',
            '.q-cover-guest-label{display:flex!important;align-items:center!important;justify-content:center!important;gap:6px!important;color:rgba(255,255,255,.78)!important;font-size:11px!important;font-weight:700!important;letter-spacing:.12em!important;text-transform:uppercase!important;}',
            '.q-cover-guest-label svg{width:13px!important;height:13px!important;fill:#fff!important;flex:0 0 auto!important;}',
            '.q-cover-guest-value{margin-top:4px!important;color:#fff!important;font-family:"Playfair Display",Georgia,serif!important;font-size:18px!important;font-weight:700!important;line-height:1.25!important;}',
            '.q-cover-services{margin-top:16px!important;width:92%!important;display:flex!important;justify-content:center!important;align-items:flex-start!important;flex-wrap:wrap!important;gap:12px 16px!important;}',
            '.q-cover-svc{width:72px!important;text-align:center!important;}',
            '.q-cover-svc-ico{width:42px!important;height:42px!important;margin:0 auto 6px!important;border-radius:10px!important;background:#fff!important;display:flex!important;align-items:center!important;justify-content:center!important;box-shadow:0 8px 14px rgba(0,0,0,.24)!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;}',
            '.q-cover-svc-ico svg{width:20px!important;height:20px!important;fill:#1d4ed8!important;}',
            '.q-cover-svc-ico img{display:block!important;width:30px!important;height:30px!important;object-fit:contain!important;}',
            '.q-cover-svc-label{display:block!important;color:#fff!important;font-size:12px!important;font-weight:600!important;line-height:1.2!important;text-shadow:0 1px 6px rgba(0,0,0,.35)!important;}',
            '.q-cover-foot{margin-top:12px!important;color:#fff!important;font-size:12px!important;font-weight:600!important;letter-spacing:.04em!important;text-shadow:0 2px 8px rgba(15,23,42,.45)!important;}',
            '.q-cover-change-btn{display:none!important;}',
            '@import url("https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700&family=Cormorant+Garamond:wght@600;700&family=Dancing+Script:wght@600;700&family=Great+Vibes&family=Lora:wght@600;700&family=Merriweather:wght@700&family=Montserrat:wght@500;600;700&family=Oswald:wght@500;600&family=Pacifico&family=Playfair+Display:wght@600;700&family=Poppins:wght@500;600;700&family=Roboto:wght@500;700&display=swap");',
            '.q-preview-cover-page.q-cover-designed{width:210mm!important;height:297mm!important;max-height:297mm!important;aspect-ratio:auto!important;margin:-5mm -12mm 0!important;padding:0!important;background:#0b1220!important;overflow:hidden!important;}',
            '.q-preview-cover-page.q-cover-designed::before{display:none!important;}',
            '.qcd-canvas{position:relative!important;width:794px!important;height:1123px!important;overflow:hidden!important;background:#0b1220!important;color:#fff!important;}',
            '.q-preview-cover-page.q-cover-designed .qcd-canvas{position:absolute!important;left:0!important;top:0!important;width:794px!important;height:1123px!important;transform:none!important;transform-origin:0 0!important;}',
            '.qcd-bg,.qcd-bg-dark,.qcd-bg-overlay{position:absolute!important;inset:0!important;}',
            '.qcd-bg{z-index:0!important;overflow:hidden!important;}',
            '.qcd-bg-image{width:100%!important;height:100%!important;object-fit:cover!important;display:block!important;}',
            '.qcd-el{position:absolute!important;box-sizing:border-box!important;}',
            '.qcd-text{width:100%!important;height:100%!important;display:flex!important;align-items:center!important;justify-content:center!important;}',
            '.qcd-logo{position:relative!important;width:100%!important;height:100%!important;display:flex!important;align-items:center!important;justify-content:center!important;}',
            '.qcd-logo-glow{position:absolute!important;border-radius:50%!important;background:radial-gradient(ellipse at center,rgba(255,255,255,.94) 0%,rgba(255,255,255,.62) 36%,rgba(255,255,255,.22) 60%,rgba(255,255,255,0) 78%)!important;}',
            '.qcd-logo img{position:relative!important;z-index:1!important;max-width:100%!important;max-height:100%!important;object-fit:contain!important;}',
            '.qcd-guest{width:100%!important;height:100%!important;display:flex!important;}',
            '.qcd-guest.is-vertical{flex-direction:column!important;}',
            '.qcd-guest-col{flex:1 1 0!important;display:flex!important;flex-direction:column!important;align-items:center!important;justify-content:center!important;}',
            '.qcd-services{width:100%!important;height:100%!important;display:flex!important;flex-direction:column!important;align-items:center!important;justify-content:flex-start!important;}',
            '.qcd-svc-row{display:flex!important;justify-content:center!important;align-items:flex-start!important;width:100%!important;}',
            '.qcd-svc{display:flex!important;flex-direction:column!important;align-items:center!important;text-align:center!important;}',
            '.qcd-svc-label{display:block!important;width:100%!important;text-align:center!important;}',
            '.qcd-svc-ico{margin:0 auto 6px!important;display:flex!important;align-items:center!important;justify-content:center!important;}',
            '.qcd-svc-ico img{width:100%!important;height:100%!important;object-fit:contain!important;}',
            '.qcd-extra-image,.qcd-shape,.qcd-divider{width:100%!important;height:100%!important;display:block!important;}'
        ].join(''),
        payload: function () {
            return {
                cover_page_id: state.enabled ? (state.id || 0) : 0,
                cover_page_image: state.enabled ? (state.image || '') : ''
            };
        },
        applyPrefill: function (prefill) {
            prefill = prefill || {};
            var id = parseInt(prefill.cover_page_id, 10) || 0;
            var image = String(prefill.cover_page_image || '').trim();
            state.id = id;
            state.image = image;
            state.name = '';
            state.destination = String(prefill.destination || '');
            state.overlay = false;
            state.design = prefill.cover_page_design ? (typeof prefill.cover_page_design === 'string' ? (function () {
                try { return JSON.parse(prefill.cover_page_design); } catch (err) { return null; }
            }()) : prefill.cover_page_design) : null;
            state.enabled = id > 0 && image !== '';
            syncToggle();
        },
        syncToggle: syncToggle,
        isEnabled: function () {
            return !!state.enabled;
        }
    };

    $(function () {
        bind();
        if (window.QUOTATION_PREFILL) {
            window.CrmQuotationCover.applyPrefill(window.QUOTATION_PREFILL);
        }
    });
})(window, window.jQuery);
