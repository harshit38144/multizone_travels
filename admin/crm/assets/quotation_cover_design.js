/**
 * Shared quotation cover design renderer.
 * Canvas coordinates are A4 pixels at 96dpi: 794 x 1123.
 */
(function (window) {
    'use strict';

    var CANVAS_W = 794;
    var CANVAS_H = 1123;

    var FONTS = [
        { id: 'Playfair Display', stack: "'Playfair Display', Georgia, serif", group: 'Serif' },
        { id: 'Cormorant Garamond', stack: "'Cormorant Garamond', Georgia, serif", group: 'Serif' },
        { id: 'Merriweather', stack: 'Merriweather, Georgia, serif', group: 'Serif' },
        { id: 'Lora', stack: 'Lora, Georgia, serif', group: 'Serif' },
        { id: 'Cinzel', stack: 'Cinzel, Georgia, serif', group: 'Serif' },
        { id: 'Georgia', stack: 'Georgia, serif', group: 'Serif' },
        { id: 'Montserrat', stack: 'Montserrat, Arial, sans-serif', group: 'Sans-serif' },
        { id: 'Poppins', stack: 'Poppins, Arial, sans-serif', group: 'Sans-serif' },
        { id: 'Roboto', stack: 'Roboto, Arial, sans-serif', group: 'Sans-serif' },
        { id: 'Oswald', stack: 'Oswald, Arial, sans-serif', group: 'Sans-serif' },
        { id: 'Arial', stack: 'Arial, Helvetica, sans-serif', group: 'Sans-serif' },
        { id: 'Great Vibes', stack: "'Great Vibes', 'Segoe Script', cursive", group: 'Cursive' },
        { id: 'Dancing Script', stack: "'Dancing Script', 'Segoe Script', cursive", group: 'Cursive' },
        { id: 'Pacifico', stack: "Pacifico, 'Segoe Script', cursive", group: 'Handwritten' },
        { id: 'Segoe Script', stack: "'Segoe Script', 'Comic Sans MS', cursive", group: 'Handwritten' }
    ];

    var SERVICE_LABELS = {
        flight: 'Flight',
        train: 'Train',
        hotel: 'Hotel',
        visa: 'Visa',
        meals: 'Breakfast',
        sightseeing: 'Sightseeing',
        transfers: 'Transfers',
        insurance: 'Travel Insurance',
        cruise: 'Cruise',
        activities: 'Activities',
        itinerary: 'Itinerary'
    };

    function clone(value) {
        return JSON.parse(JSON.stringify(value));
    }

    function esc(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function num(value, fallback) {
        var n = parseFloat(value);
        return isNaN(n) ? fallback : n;
    }

    function clamp(value, min, max) {
        return Math.max(min, Math.min(max, value));
    }

    function absUrl(path) {
        path = String(path || '');
        if (!path) {
            return '';
        }
        if (/^(https?:)?\/\//i.test(path) || /^data:/i.test(path) || /^blob:/i.test(path)) {
            return path;
        }
        try {
            var base = document.querySelector('base[href]');
            return new URL(path.replace(/^\//, ''), base && base.href ? base.href : window.location.href).href;
        } catch (err) {
            return path;
        }
    }

    function fontStack(family) {
        var i;
        for (i = 0; i < FONTS.length; i++) {
            if (FONTS[i].id === family) {
                return FONTS[i].stack;
            }
        }
        return family ? (family + ', sans-serif') : 'Arial, sans-serif';
    }

    function shadowCss(shadow, asText) {
        if (!shadow || !shadow.enabled) {
            return 'none';
        }
        var color = shadow.color || '#000000';
        var opacity = clamp(num(shadow.opacity, 45), 0, 100) / 100;
        var rgba = hexToRgba(color, opacity);
        var x = num(shadow.x, 0);
        var y = num(shadow.y, 4);
        var blur = Math.max(0, num(shadow.blur, 12));
        var spread = num(shadow.spread, 0);
        if (asText) {
            return x + 'px ' + y + 'px ' + blur + 'px ' + rgba;
        }
        return (shadow.inner ? 'inset ' : '') + x + 'px ' + y + 'px ' + blur + 'px ' + spread + 'px ' + rgba;
    }

    function glowFilter(glow) {
        if (!glow || !glow.enabled) {
            return '';
        }
        var intensity = Math.max(0, num(glow.intensity, 12));
        return 'drop-shadow(0 0 ' + intensity + 'px ' + hexToRgba(glow.color || '#ffffff', clamp(num(glow.opacity, 80), 0, 100) / 100) + ')';
    }

    function hexToRgba(hex, alpha) {
        hex = String(hex || '#000000').replace('#', '');
        if (hex.length === 3) {
            hex = hex.charAt(0) + hex.charAt(0) + hex.charAt(1) + hex.charAt(1) + hex.charAt(2) + hex.charAt(2);
        }
        var r = parseInt(hex.slice(0, 2), 16);
        var g = parseInt(hex.slice(2, 4), 16);
        var b = parseInt(hex.slice(4, 6), 16);
        if (isNaN(r) || isNaN(g) || isNaN(b)) {
            r = 0;
            g = 0;
            b = 0;
        }
        return 'rgba(' + r + ',' + g + ',' + b + ',' + alpha + ')';
    }

    function defaultShadow(enabled) {
        return {
            enabled: !!enabled,
            color: '#0f172a',
            x: 0,
            y: 3,
            blur: 12,
            spread: 0,
            opacity: 40,
            inner: false
        };
    }

    function defaultGlow(enabled) {
        return {
            enabled: !!enabled,
            color: '#ffffff',
            intensity: 16,
            opacity: 80
        };
    }

    function textStyle(partial) {
        return Object.assign({
            fontFamily: 'Montserrat',
            fontSize: 16,
            fontWeight: 700,
            italic: false,
            underline: false,
            color: '#ffffff',
            align: 'center',
            transform: 'none',
            letterSpacing: 0,
            lineHeight: 1.2,
            opacity: 100,
            outlineColor: '#000000',
            outlineWidth: 0,
            padding: 0,
            margin: 0,
            autoFit: true,
            rotation: 0,
            shadow: defaultShadow(true),
            glow: defaultGlow(false)
        }, partial || {});
    }

    function baseElement(partial) {
        return Object.assign({
            id: '',
            type: 'text',
            name: '',
            bind: '',
            text: '',
            x: 40,
            y: 40,
            w: 200,
            h: 40,
            rotation: 0,
            z: 1,
            locked: false,
            hidden: false,
            groupId: '',
            custom: false,
            opacity: 100
        }, partial || {});
    }

    function defaultDesign(image) {
        return {
            version: 1,
            canvas: { w: CANVAS_W, h: CANVAS_H },
            background: {
                image: image || '',
                zoom: 100,
                posX: 50,
                posY: 50,
                brightness: 100,
                contrast: 100,
                saturation: 100,
                blur: 0,
                opacity: 100,
                overlayType: 'none',
                overlayColor: '#081220',
                overlayOpacity: 0,
                gradientColor1: '#081220',
                gradientColor2: '#03060c',
                gradientOpacity: 0,
                gradientAngle: 180,
                gradientPos: 50,
                topDark: 46,
                bottomDark: 90
            },
            elements: [
                baseElement({
                    id: 'logo',
                    type: 'logo',
                    name: 'Company Logo',
                    x: 287,
                    y: 28,
                    w: 220,
                    h: 96,
                    z: 2,
                    src: '',
                    keepRatio: true,
                    showBackground: false,
                    bgColor: '#ffffff',
                    bgOpacity: 0,
                    radius: 0,
                    padding: 8,
                    glowEnabled: true,
                    glowBlur: 16,
                    glowSpread: 28,
                    glowOpacity: 78,
                    shadow: defaultShadow(false),
                    glow: defaultGlow(false)
                }),
                baseElement(Object.assign({
                    id: 'header',
                    type: 'text',
                    name: 'Header Text',
                    bind: 'header_text',
                    x: 47,
                    y: 138,
                    w: 700,
                    h: 36,
                    z: 3
                }, textStyle({
                    fontFamily: 'Playfair Display',
                    fontSize: 22,
                    letterSpacing: 3.5,
                    transform: 'uppercase'
                }))),
                baseElement(Object.assign({
                    id: 'destination',
                    type: 'text',
                    name: 'Destination Name',
                    bind: 'destination',
                    x: 37,
                    y: 168,
                    w: 720,
                    h: 110,
                    z: 4
                }, textStyle({
                    fontFamily: 'Great Vibes',
                    fontSize: 72,
                    fontWeight: 400,
                    lineHeight: 1.02
                }))),
                baseElement(Object.assign({
                    id: 'duration',
                    type: 'text',
                    name: 'Tour Duration',
                    bind: 'duration',
                    x: 147,
                    y: 268,
                    w: 500,
                    h: 28,
                    z: 5
                }, textStyle({
                    fontFamily: 'Montserrat',
                    fontSize: 16,
                    letterSpacing: 0.6
                }))),
                baseElement({
                    id: 'guestbar',
                    type: 'guestbar',
                    name: 'Prepared For',
                    x: 48,
                    y: 848,
                    w: 698,
                    h: 96,
                    z: 6,
                    layout: 'horizontal',
                    colGap: 0,
                    bgColor: '#0a101a',
                    bgOpacity: 64,
                    glass: true,
                    blur: 12,
                    radius: 22,
                    borderColor: '#ffffff',
                    borderOpacity: 24,
                    borderWidth: 1,
                    showDividers: true,
                    showGuest: true,
                    showDate: true,
                    showTravellers: true,
                    labelStyle: textStyle({
                        fontFamily: 'Montserrat',
                        fontSize: 11,
                        letterSpacing: 1.3,
                        transform: 'uppercase',
                        color: '#ffffff',
                        opacity: 78,
                        shadow: defaultShadow(false)
                    }),
                    valueStyle: textStyle({
                        fontFamily: 'Playfair Display',
                        fontSize: 18,
                        shadow: defaultShadow(false)
                    }),
                    shadow: {
                        enabled: true,
                        color: '#000000',
                        x: 0,
                        y: 16,
                        blur: 32,
                        spread: 0,
                        opacity: 28,
                        inner: false
                    },
                    glow: defaultGlow(false)
                }),
                baseElement({
                    id: 'services',
                    type: 'services',
                    name: 'Included Services',
                    x: 40,
                    y: 956,
                    w: 714,
                    h: 108,
                    z: 7,
                    iconSize: 30,
                    boxW: 42,
                    boxH: 42,
                    boxColor: '#ffffff',
                    boxOpacity: 100,
                    radius: 10,
                    padding: 6,
                    gap: 16,
                    direction: 'horizontal',
                    perRow: 6,
                    showLabels: true,
                    order: ['flight', 'train', 'visa', 'hotel', 'meals', 'sightseeing', 'transfers', 'insurance', 'cruise', 'activities', 'itinerary'],
                    hiddenServices: {},
                    labelStyle: textStyle({
                        fontFamily: 'Montserrat',
                        fontSize: 12,
                        fontWeight: 600,
                        shadow: defaultShadow(true)
                    }),
                    shadow: {
                        enabled: true,
                        color: '#000000',
                        x: 0,
                        y: 8,
                        blur: 14,
                        spread: 0,
                        opacity: 24,
                        inner: false
                    },
                    glow: defaultGlow(false)
                }),
                baseElement(Object.assign({
                    id: 'quote_ref',
                    type: 'text',
                    name: 'Quotation Reference',
                    bind: 'quotation_ref',
                    x: 147,
                    y: 1072,
                    w: 500,
                    h: 24,
                    z: 8
                }, textStyle({
                    fontFamily: 'Montserrat',
                    fontSize: 12,
                    letterSpacing: 0.5
                })))
            ]
        };
    }

    function normalizeDesign(design, image) {
        var fallback = defaultDesign(image || '');
        if (!design || !Array.isArray(design.elements) || !design.elements.length) {
            return fallback;
        }
        var next = clone(design);
        next.version = 1;
        next.canvas = { w: CANVAS_W, h: CANVAS_H };
        next.background = Object.assign({}, fallback.background, next.background || {});
        if (!next.background.image && image) {
            next.background.image = image;
        }
        next.elements = next.elements.map(function (el, index) {
            var item = Object.assign(baseElement({ id: 'el_' + index, z: index + 1 }), el || {});
            item.x = num(item.x, 0);
            item.y = num(item.y, 0);
            item.w = Math.max(8, num(item.w, 40));
            item.h = Math.max(8, num(item.h, 20));
            item.rotation = num(item.rotation, 0);
            item.opacity = clamp(num(item.opacity, 100), 0, 100);
            return item;
        });
        return next;
    }

    function sampleData(destination) {
        return {
            logo: absUrl('img/awer.png'),
            header_text: 'VIBRANT',
            destination: destination || 'Dubai',
            duration: '06 Nights | 07 Days',
            guest_name: 'Mr. Anshuman',
            travel_date: '12 Jan 2027',
            travellers: '02 Adults',
            quotation_number: 'QTN0038',
            quotation_date: '20 December 2026',
            quotation_ref: 'QTN0038  |  20 December 2026',
            services: [
                { key: 'flight', label: 'Flight' },
                { key: 'visa', label: 'Visa' },
                { key: 'hotel', label: 'Hotel' },
                { key: 'meals', label: 'Breakfast' },
                { key: 'insurance', label: 'Travel Insurance' },
                { key: 'itinerary', label: 'Itinerary' }
            ],
            service_icons: {}
        };
    }

    function boundText(el, data) {
        data = data || {};
        var bind = String(el.bind || '');
        var value = '';
        if (bind === 'header_text') value = data.header_text || data.header || '';
        else if (bind === 'destination') value = data.destination || '';
        else if (bind === 'duration') value = data.duration || '';
        else if (bind === 'guest_name') value = data.guest_name || data.guest || '';
        else if (bind === 'travel_date') value = data.travel_date || data.travelDate || '';
        else if (bind === 'travellers') value = data.travellers || '';
        else if (bind === 'quotation_number') value = data.quotation_number || data.ref || '';
        else if (bind === 'quotation_date') value = data.quotation_date || data.quoteDate || '';
        else if (bind === 'quotation_ref') {
            value = data.quotation_ref || ((data.quotation_number || data.ref || '') + (data.quotation_date || data.quoteDate ? '  |  ' + (data.quotation_date || data.quoteDate) : ''));
        } else {
            value = el.text || '';
        }
        if (bind && el.text && String(el.text).indexOf('{{') !== -1) {
            value = String(el.text).replace(/\{\{\s*([a-z_]+)\s*\}\}/gi, function (_, key) {
                return boundText({ bind: key }, data);
            });
        } else if (!bind) {
            value = el.text || '';
        }
        value = String(value || '').trim();
        if (!value && bind) {
            return '';
        }
        return value;
    }

    function applyCase(text, transform) {
        text = String(text || '');
        if (transform === 'uppercase') return text.toUpperCase();
        if (transform === 'lowercase') return text.toLowerCase();
        if (transform === 'capitalize') {
            return text.toLowerCase().replace(/\b([a-z])/g, function (ch) { return ch.toUpperCase(); });
        }
        return text;
    }

    function textCss(style) {
        style = style || {};
        var outline = num(style.outlineWidth, 0) > 0
            ? '-webkit-text-stroke:' + num(style.outlineWidth, 0) + 'px ' + (style.outlineColor || '#000') + ';'
            : '';
        var glow = style.glow && style.glow.enabled
            ? 'filter:' + glowFilter(style.glow) + ';'
            : '';
        return [
            'font-family:' + fontStack(style.fontFamily) + ';',
            'font-size:' + num(style.fontSize, 16) + 'px;',
            'font-weight:' + num(style.fontWeight, 400) + ';',
            'font-style:' + (style.italic ? 'italic' : 'normal') + ';',
            'text-decoration:' + (style.underline ? 'underline' : 'none') + ';',
            'color:' + (style.color || '#fff') + ';',
            'text-align:' + (style.align || 'center') + ';',
            'letter-spacing:' + num(style.letterSpacing, 0) + 'px;',
            'line-height:' + num(style.lineHeight, 1.2) + ';',
            'opacity:' + (clamp(num(style.opacity, 100), 0, 100) / 100) + ';',
            'padding:' + num(style.padding, 0) + 'px;',
            'margin:' + num(style.margin, 0) + 'px;',
            'text-shadow:' + shadowCss(style.shadow, true) + ';',
            outline,
            glow,
            'white-space:pre-wrap;overflow-wrap:anywhere;word-break:break-word;'
        ].join('');
    }

    function boxShadow(el) {
        var parts = [];
        if (el.shadow && el.shadow.enabled) {
            parts.push(shadowCss(el.shadow, false));
        }
        if (el.glow && el.glow.enabled) {
            parts.push('0 0 ' + Math.max(0, num(el.glow.intensity, 12)) + 'px ' + hexToRgba(el.glow.color || '#ffffff', clamp(num(el.glow.opacity, 80), 0, 100) / 100));
        }
        return parts.length ? parts.join(', ') : 'none';
    }

    function serviceIcon(key, data) {
        var icons = (data && data.service_icons) || (window.QUOTATION_PREVIEW_META && QUOTATION_PREVIEW_META.service_icons) || {};
        var path = icons[key] ? absUrl(icons[key]) : '';
        if (path) {
            return '<img src="' + esc(path) + '" alt="">';
        }
        return '<span class="qcd-svc-fallback">' + esc((SERVICE_LABELS[key] || key).charAt(0)) + '</span>';
    }

    function renderBackground(bg) {
        bg = bg || {};
        var image = absUrl(bg.image || '');
        var zoom = Math.max(100, num(bg.zoom, 100)) / 100;
        var filters = 'brightness(' + num(bg.brightness, 100) + '%) contrast(' + num(bg.contrast, 100) + '%) saturate(' + num(bg.saturation, 100) + '%) blur(' + num(bg.blur, 0) + 'px)';
        var html = '<div class="qcd-bg">';
        if (image) {
            html += '<img class="qcd-bg-image" src="' + esc(image) + '" alt="" style="object-position:' + num(bg.posX, 50) + '% ' + num(bg.posY, 50) + '%;transform:scale(' + zoom + ');filter:' + filters + ';opacity:' + (clamp(num(bg.opacity, 100), 0, 100) / 100) + ';">';
        }
        var topDark = clamp(num(bg.topDark, 0), 0, 100) / 100;
        var bottomDark = clamp(num(bg.bottomDark, 0), 0, 100) / 100;
        if (topDark > 0 || bottomDark > 0) {
            html += '<div class="qcd-bg-dark" style="background:linear-gradient(180deg, rgba(8,18,32,' + topDark + ') 0%, rgba(8,18,32,' + (topDark * 0.35) + ') 28%, rgba(8,18,32,0) 50%, rgba(4,8,16,' + (bottomDark * 0.35) + ') 72%, rgba(3,6,12,' + bottomDark + ') 100%);"></div>';
        }
        if (bg.overlayType === 'solid' && num(bg.overlayOpacity, 0) > 0) {
            html += '<div class="qcd-bg-overlay" style="background:' + hexToRgba(bg.overlayColor || '#000000', clamp(num(bg.overlayOpacity, 0), 0, 100) / 100) + ';"></div>';
        }
        if ((bg.overlayType === 'linear' || bg.overlayType === 'radial') && num(bg.gradientOpacity, 0) > 0) {
            var a = clamp(num(bg.gradientOpacity, 0), 0, 100) / 100;
            var c1 = hexToRgba(bg.gradientColor1 || '#000000', a);
            var c2 = hexToRgba(bg.gradientColor2 || '#000000', a);
            var pos = clamp(num(bg.gradientPos, 50), 0, 100);
            var gradient = bg.overlayType === 'radial'
                ? 'radial-gradient(circle at ' + pos + '% ' + pos + '%, ' + c1 + ' 0%, ' + c2 + ' 100%)'
                : 'linear-gradient(' + num(bg.gradientAngle, 180) + 'deg, ' + c1 + ' 0%, ' + c2 + ' 100%)';
            html += '<div class="qcd-bg-overlay" style="background:' + gradient + ';"></div>';
        }
        html += '</div>';
        return html;
    }

    function renderLogo(el, data) {
        var src = absUrl(el.src || (data && data.logo) || 'img/awer.png');
        var glow = el.glowEnabled
            ? '<span class="qcd-logo-glow" style="filter:blur(' + num(el.glowBlur, 16) + 'px);opacity:' + (clamp(num(el.glowOpacity, 78), 0, 100) / 100) + ';inset:-' + num(el.glowSpread, 28) + '%;"></span>'
            : '';
        var bg = el.showBackground
            ? 'background:' + hexToRgba(el.bgColor || '#ffffff', clamp(num(el.bgOpacity, 80), 0, 100) / 100) + ';'
            : 'background:transparent;';
        return '<div class="qcd-logo" style="' + bg + 'border-radius:' + num(el.radius, 0) + 'px;padding:' + num(el.padding, 0) + 'px;box-shadow:' + boxShadow(el) + ';">' +
            glow +
            '<img src="' + esc(src) + '" alt="Company logo">' +
            '</div>';
    }

    function guestColumns(el, data) {
        var cols = [];
        if (el.showGuest !== false) {
            cols.push({ label: 'Prepared For', value: data.guest_name || data.guest || '' });
        }
        if (el.showDate !== false && (data.travel_date || data.travelDate)) {
            cols.push({ label: 'Travel Date', value: data.travel_date || data.travelDate || '' });
        }
        if (el.showTravellers !== false && data.travellers) {
            cols.push({ label: 'Travellers', value: data.travellers || '' });
        }
        return cols;
    }

    function renderGuest(el, data) {
        var cols = guestColumns(el, data || {});
        var vertical = el.layout === 'vertical';
        var divider = el.showDividers !== false;
        var html = '<div class="qcd-guest' + (vertical ? ' is-vertical' : '') + '" style="background:' + hexToRgba(el.bgColor || '#0a101a', clamp(num(el.bgOpacity, 64), 0, 100) / 100) + ';' +
            (el.glass ? 'backdrop-filter:blur(' + num(el.blur, 12) + 'px);-webkit-backdrop-filter:blur(' + num(el.blur, 12) + 'px);' : '') +
            'border-radius:' + num(el.radius, 22) + 'px;border:' + num(el.borderWidth, 1) + 'px solid ' + hexToRgba(el.borderColor || '#ffffff', clamp(num(el.borderOpacity, 24), 0, 100) / 100) + ';' +
            'box-shadow:' + boxShadow(el) + ';gap:' + num(el.colGap, 0) + 'px;">';
        cols.forEach(function (col, index) {
            html += '<div class="qcd-guest-col"' + (divider && index > 0 ? ' data-divider="1"' : '') + '>' +
                '<div class="qcd-guest-label" style="' + textCss(el.labelStyle) + '">' + esc(col.label) + '</div>' +
                '<div class="qcd-guest-value" style="' + textCss(el.valueStyle) + '">' + esc(col.value || '—') + '</div>' +
                '</div>';
        });
        html += '</div>';
        return html;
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

    function rowLooksLikeTrain(row) {
        var blob = [row && row.name, row && row.fl_tr_no, row && row.pnr].join(' ');
        return /\b(train|railway|rail|express|rajdhani|shatabdi|duronto|vande|irctc)\b/i.test(blob);
    }

    function hotelRowsFrom(data) {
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

    function includedServices(payload, options) {
        payload = payload || {};
        options = options || {};
        var inclusionHtml = options.inclusionHtml != null ? String(options.inclusionHtml) : String(payload.inclusion || '');
        var exclusionHtml = options.exclusionHtml != null ? String(options.exclusionHtml) : String(payload.exclusion || '');
        var inclusionText = plainText(inclusionHtml);
        var sections = inclusionSections(inclusionHtml);
        var flights = Array.isArray(options.flights) ? options.flights : parseJson(payload.flights_json, []);
        if (!Array.isArray(flights)) {
            flights = [];
        }
        var hotels = Array.isArray(options.hotels) ? options.hotels : hotelRowsFrom(parseJson(payload.hotels_json, []));
        var itinerary = Array.isArray(options.itinerary) ? options.itinerary : parseJson(payload.itinerary_json != null ? payload.itinerary_json : payload.itinerary, []);
        var trainRows = flights.filter(rowLooksLikeTrain);
        var planeRows = flights.filter(function (row) { return !rowLooksLikeTrain(row); });
        var hasInclusion = inclusionText !== '';
        var services = [];

        function add(key, label) {
            if (services.some(function (item) { return item.key === key; })) {
                return;
            }
            services.push({ key: key, label: label || SERVICE_LABELS[key] || key });
        }

        var flightIncluded = sections.airfare || /\b(airfare|flight|airline)\b/i.test(inclusionText);
        var trainNamed = /\b(train|railway)\b/i.test(inclusionText);
        var trainIncluded = trainNamed || (trainRows.length > 0 && (flightIncluded || !hasInclusion));
        var planeIncluded = planeRows.length > 0 || (flightIncluded && trainRows.length === 0);
        if (trainIncluded && !sectionExcluded(exclusionHtml, 'airfare', /\b(train|railway)\b/i)) {
            add('train', 'Train');
        }
        if (planeIncluded && (flightIncluded || !hasInclusion)) {
            add('flight', 'Flight');
        }
        if (sections.visa || /\bvisa\b/i.test(inclusionText)) {
            add('visa', 'Visa');
        }
        if (sections.accommodation || /\b(hotel|accommodation)\b/i.test(inclusionText) || (!hasInclusion && hotels.length > 0)) {
            add('hotel', 'Hotel');
        }
        if (sections.meals || /\b(breakfast|lunch|dinner|meals?)\b/i.test(inclusionText)) {
            add('meals', mealLabel(inclusionText));
        }
        var sightseeingExcluded = sectionExcluded(exclusionHtml, 'sightseeing', /\b(sightseeing|tour|excursion)/i);
        if ((sections.sightseeing || /\b(sightseeing|excursion)\b/i.test(inclusionText)) && !sightseeingExcluded) {
            add('sightseeing', 'Sightseeing');
        }
        var transfersExcluded = sectionExcluded(exclusionHtml, 'transfers', /\btransfer/i);
        if ((sections.transfers || /\b(transfer|airport pickup)\b/i.test(inclusionText)) && !transfersExcluded) {
            add('transfers', 'Transfers');
        }
        if (sections.insurance || /\btravel insurance\b/i.test(inclusionText)) {
            add('insurance', 'Travel Insurance');
        }
        if (/\bcruise\b/i.test(inclusionText)) {
            add('cruise', 'Cruise');
        }
        var activitiesExcluded = sectionExcluded(exclusionHtml, 'sightseeing', /\bactivit(?:y|ies)\b/i);
        if ((sections.activities || /\bactivit(?:y|ies)\b/i.test(inclusionText)) && !activitiesExcluded) {
            add('activities', 'Activities');
        }
        if ((Array.isArray(itinerary) && itinerary.length > 0) || sections.itinerary || /\bitinerary\b/i.test(inclusionText)) {
            add('itinerary', 'Itinerary');
        }
        return services;
    }

    function orderedServices(el, data) {
        var included = Array.isArray(data && data.services) ? data.services : [];
        var byKey = {};
        included.forEach(function (service) {
            if (service && service.key) {
                byKey[service.key] = service;
            }
        });
        var order = Array.isArray(el.order) && el.order.length ? el.order.slice() : Object.keys(byKey);
        included.forEach(function (service) {
            if (service && service.key && order.indexOf(service.key) === -1) {
                order.push(service.key);
            }
        });
        var hidden = el.hiddenServices || {};
        return order.map(function (key) {
            return byKey[key] || null;
        }).filter(function (service) {
            return service && !hidden[service.key];
        });
    }

    function renderServices(el, data) {
        var services = orderedServices(el, data || {});
        if (!services.length) {
            return '<div class="qcd-services"></div>';
        }
        var vertical = el.direction === 'vertical';
        var perRow = Math.max(1, parseInt(el.perRow, 10) || 6);
        var gap = num(el.gap, 16);
        function serviceItem(service) {
            return '<div class="qcd-svc">' +
                '<span class="qcd-svc-ico" style="width:' + num(el.boxW, 42) + 'px;height:' + num(el.boxH, 42) + 'px;background:' + hexToRgba(el.boxColor || '#ffffff', clamp(num(el.boxOpacity, 100), 0, 100) / 100) + ';border-radius:' + num(el.radius, 10) + 'px;padding:' + num(el.padding, 6) + 'px;box-shadow:' + boxShadow(el) + ';">' +
                '<span style="width:' + num(el.iconSize, 30) + 'px;height:' + num(el.iconSize, 30) + 'px;">' + serviceIcon(service.key, data) + '</span>' +
                '</span>' +
                (el.showLabels === false ? '' : '<span class="qcd-svc-label" style="' + textCss(el.labelStyle) + '">' + esc(service.label || SERVICE_LABELS[service.key] || service.key) + '</span>') +
                '</div>';
        }
        var html = '<div class="qcd-services' + (vertical ? ' is-vertical' : '') + '" style="gap:' + gap + 'px;">';
        if (vertical) {
            services.forEach(function (service) {
                html += serviceItem(service);
            });
        } else {
            var index = 0;
            while (index < services.length) {
                html += '<div class="qcd-svc-row" style="gap:' + gap + 'px;">';
                services.slice(index, index + perRow).forEach(function (service) {
                    html += serviceItem(service);
                });
                html += '</div>';
                index += perRow;
            }
        }
        html += '</div>';
        return html;
    }

    function renderShape(el) {
        var fill = hexToRgba(el.fill || '#ffffff', clamp(num(el.fillOpacity, 40), 0, 100) / 100);
        if (el.shape === 'line' || el.type === 'divider') {
            return '<div class="qcd-divider" style="background:' + fill + ';height:' + Math.max(1, num(el.thickness, 2)) + 'px;box-shadow:' + boxShadow(el) + ';"></div>';
        }
        var radius = el.shape === 'circle' ? '50%' : (num(el.radius, 0) + 'px');
        return '<div class="qcd-shape" style="background:' + fill + ';border-radius:' + radius + ';border:' + num(el.borderWidth, 0) + 'px solid ' + (el.borderColor || 'transparent') + ';box-shadow:' + boxShadow(el) + ';"></div>';
    }

    function renderElement(el, data, editor) {
        if (!el || (el.hidden && !editor)) {
            return '';
        }
        var inner = '';
        if (el.type === 'logo') {
            inner = renderLogo(el, data);
        } else if (el.type === 'guestbar') {
            inner = renderGuest(el, data);
        } else if (el.type === 'services') {
            inner = renderServices(el, data);
        } else if (el.type === 'image') {
            inner = '<img class="qcd-extra-image" src="' + esc(absUrl(el.src || '')) + '" alt="" style="border-radius:' + num(el.radius, 0) + 'px;box-shadow:' + boxShadow(el) + ';opacity:' + (clamp(num(el.opacity, 100), 0, 100) / 100) + ';">';
        } else if (el.type === 'shape' || el.type === 'divider') {
            inner = renderShape(el);
        } else {
            var text = applyCase(boundText(el, data), el.transform);
            inner = '<div class="qcd-text" data-autofit="' + (el.autoFit ? '1' : '0') + '" data-size="' + num(el.fontSize, 16) + '" data-min="' + Math.max(10, Math.round(num(el.fontSize, 16) * 0.55)) + '" style="' + textCss(el) + '">' + esc(text).replace(/\n/g, '<br>') + '</div>';
        }
        var hideClass = el.hidden ? ' is-hidden-el' : '';
        return '<div class="qcd-el' + hideClass + '" data-qcd-id="' + esc(el.id) + '" data-qcd-type="' + esc(el.type) + '" style="left:' + num(el.x, 0) + 'px;top:' + num(el.y, 0) + 'px;width:' + num(el.w, 40) + 'px;height:' + num(el.h, 20) + 'px;z-index:' + num(el.z, 1) + ';opacity:' + (el.type === 'image' ? 1 : clamp(num(el.opacity, 100), 0, 100) / 100) + ';transform:rotate(' + num(el.rotation, 0) + 'deg);">' +
            inner +
            '</div>';
    }

    function htmlNode(html) {
        var wrap = document.createElement('div');
        wrap.innerHTML = html;
        return wrap.firstElementChild;
    }

    function applyBackgroundImage(img, bg) {
        var zoom = Math.max(100, num(bg.zoom, 100)) / 100;
        var filters = 'brightness(' + num(bg.brightness, 100) + '%) contrast(' + num(bg.contrast, 100) + '%) saturate(' + num(bg.saturation, 100) + '%) blur(' + num(bg.blur, 0) + 'px)';
        img.style.objectPosition = num(bg.posX, 50) + '% ' + num(bg.posY, 50) + '%';
        img.style.transform = 'scale(' + zoom + ')';
        img.style.filter = filters;
        img.style.opacity = String(clamp(num(bg.opacity, 100), 0, 100) / 100);
    }

    function patchBackground(canvas, bg) {
        bg = bg || {};
        var root = canvas.querySelector('.qcd-bg');
        if (!root) {
            canvas.insertAdjacentHTML('afterbegin', renderBackground(bg));
            return;
        }
        var image = absUrl(bg.image || '');
        var img = root.querySelector('.qcd-bg-image');
        if (image) {
            if (!img) {
                root.insertAdjacentHTML('afterbegin', '<img class="qcd-bg-image" src="' + esc(image) + '" alt="">');
                img = root.querySelector('.qcd-bg-image');
            } else if (img.getAttribute('src') !== image) {
                img.setAttribute('src', image);
            }
            applyBackgroundImage(img, bg);
        } else if (img) {
            img.parentNode.removeChild(img);
        }
        Array.prototype.slice.call(root.querySelectorAll('.qcd-bg-dark, .qcd-bg-overlay')).forEach(function (node) {
            node.parentNode.removeChild(node);
        });
        var fresh = htmlNode(renderBackground(bg));
        if (!fresh) {
            return;
        }
        Array.prototype.slice.call(fresh.querySelectorAll('.qcd-bg-dark, .qcd-bg-overlay')).forEach(function (node) {
            root.appendChild(node);
        });
    }

    function findCanvasElement(canvas, id) {
        var nodes = canvas.querySelectorAll('.qcd-el');
        var i;
        for (i = 0; i < nodes.length; i++) {
            if (nodes[i].getAttribute('data-qcd-id') === id) {
                return nodes[i];
            }
        }
        return null;
    }

    function applyElementBox(node, el) {
        node.style.left = num(el.x, 0) + 'px';
        node.style.top = num(el.y, 0) + 'px';
        node.style.width = num(el.w, 40) + 'px';
        node.style.height = num(el.h, 20) + 'px';
        node.style.zIndex = String(num(el.z, 1));
        node.style.opacity = el.type === 'image' ? '1' : String(clamp(num(el.opacity, 100), 0, 100) / 100);
        node.style.transform = 'rotate(' + num(el.rotation, 0) + 'deg)';
        if (el.hidden) {
            node.classList.add('is-hidden-el');
        } else {
            node.classList.remove('is-hidden-el');
        }
    }

    function patchElement(canvas, el, data, editor, boxOnly) {
        var node = findCanvasElement(canvas, el.id);
        if (boxOnly && node) {
            applyElementBox(node, el);
            return true;
        }
        var html = renderElement(el, data, editor);
        if (!html) {
            if (node) {
                node.parentNode.removeChild(node);
            }
            return true;
        }
        var next = htmlNode(html);
        if (!next) {
            return false;
        }
        if (node && node.parentNode) {
            node.parentNode.replaceChild(next, node);
        } else {
            canvas.appendChild(next);
        }
        return true;
    }

    function patchCanvas(canvas, design, data, options) {
        options = options || {};
        if (!canvas || !design) {
            return false;
        }
        data = data || sampleData();
        if (!data.logo) {
            data.logo = absUrl((window.QUOTATION_PREVIEW_META && QUOTATION_PREVIEW_META.cover_logo) || 'img/awer.png');
        }
        if (!data.service_icons && window.QUOTATION_PREVIEW_META) {
            data.service_icons = QUOTATION_PREVIEW_META.service_icons || {};
        }
        if (options.background) {
            patchBackground(canvas, design.background || {});
        }
        if (options.elementId) {
            var el = (design.elements || []).filter(function (item) {
                return item && item.id === options.elementId;
            })[0];
            if (!el) {
                return false;
            }
            if (!patchElement(canvas, el, data, !!options.editor, !!options.boxOnly)) {
                return false;
            }
        }
        fitText(canvas);
        return true;
    }

    function renderCanvas(design, data, options) {
        options = options || {};
        design = normalizeDesign(design, options.image || (design && design.background && design.background.image) || '');
        data = data || sampleData();
        if (!data.logo) {
            data.logo = absUrl((window.QUOTATION_PREVIEW_META && QUOTATION_PREVIEW_META.cover_logo) || 'img/awer.png');
        }
        if (!data.service_icons && window.QUOTATION_PREVIEW_META) {
            data.service_icons = QUOTATION_PREVIEW_META.service_icons || {};
        }
        var elements = design.elements.slice().sort(function (a, b) {
            return num(a.z, 0) - num(b.z, 0);
        });
        var html = '<div class="qcd-canvas" data-w="' + CANVAS_W + '" data-h="' + CANVAS_H + '">' + renderBackground(design.background);
        elements.forEach(function (el) {
            html += renderElement(el, data, !!options.editor);
        });
        html += '</div>';
        return html;
    }

    function fitText(root) {
        if (!root) {
            return;
        }
        root.querySelectorAll('.qcd-text[data-autofit="1"]').forEach(function (node) {
            var parent = node.parentNode;
            if (!parent || parent.clientHeight < 4 || parent.clientWidth < 4) {
                return;
            }
            var size = parseFloat(node.getAttribute('data-size') || window.getComputedStyle(node).fontSize) || 16;
            var min = parseFloat(node.getAttribute('data-min') || '10') || 10;
            var guard = 0;
            node.style.fontSize = size + 'px';
            while (guard < 48 && size > min && (node.scrollHeight > parent.clientHeight + 2 || node.scrollWidth > parent.clientWidth + 2)) {
                size -= 1;
                node.style.fontSize = size + 'px';
                guard += 1;
            }
        });
    }

    function fitCanvas(page) {
        if (!page) {
            return;
        }
        var canvas = page.querySelector('.qcd-canvas');
        if (!canvas) {
            return;
        }
        var width = page.clientWidth;
        var height = page.clientHeight;
        if (width < 2 || height < 2) {
            var rect = page.getBoundingClientRect();
            width = rect.width;
            height = rect.height;
        }
        if (width < 2 || height < 2) {
            var tries = parseInt(page.getAttribute('data-qcd-fit-tries') || '0', 10) || 0;
            if (tries < 12) {
                page.setAttribute('data-qcd-fit-tries', String(tries + 1));
                window.requestAnimationFrame(function () { fitCanvas(page); });
            }
            return;
        }
        page.removeAttribute('data-qcd-fit-tries');
        var scale = Math.min(width / CANVAS_W, height / CANVAS_H);
        if (!isFinite(scale) || scale <= 0) {
            return;
        }
        var offsetX = (width - CANVAS_W * scale) / 2;
        var offsetY = (height - CANVAS_H * scale) / 2;
        canvas.style.transformOrigin = '0 0';
        canvas.style.transform = 'translate(' + offsetX + 'px,' + offsetY + 'px) scale(' + scale + ')';
        fitText(canvas);
    }

    function fitAll(root) {
        (root || document).querySelectorAll('.q-preview-cover-page.q-cover-designed, .qcp-designed-thumb, .q-cover-card-art, .qcp-preview').forEach(function (page) {
            if (page.querySelector('.qcd-canvas')) {
                fitCanvas(page);
            }
        });
    }

    function pageHtml(design, data, options) {
        options = options || {};
        var changeBtn = options.changeBtn || '';
        return '<div class="q-preview-cover-page q-cover-designed">' + renderCanvas(design, data, options) + changeBtn + '</div>';
    }

    function fromCoverData(data) {
        data = data || {};
        var nights = parseInt(data.nights, 10);
        var days = parseInt(data.days, 10);
        if (isNaN(nights)) nights = 0;
        if (isNaN(days)) days = nights + 1;
        function pad(n) {
            n = parseInt(n, 10) || 0;
            return (n < 10 ? '0' : '') + n;
        }
        return {
            logo: data.logo || absUrl('img/awer.png'),
            header_text: data.header || data.header_text || '',
            destination: data.destination || '',
            duration: data.duration || (pad(nights) + ' Nights | ' + pad(days) + ' Days'),
            guest_name: data.guest || data.guest_name || '',
            travel_date: data.travelDate || data.travel_date || '',
            travellers: data.travellers || '',
            quotation_number: data.ref || data.quotation_number || '',
            quotation_date: data.quoteDate || data.quotation_date || '',
            services: data.services || [],
            service_icons: data.service_icons || ((window.QUOTATION_PREVIEW_META && QUOTATION_PREVIEW_META.service_icons) || {})
        };
    }

    window.CrmCoverDesign = {
        CANVAS_W: CANVAS_W,
        CANVAS_H: CANVAS_H,
        fonts: FONTS,
        serviceLabels: SERVICE_LABELS,
        clone: clone,
        absUrl: absUrl,
        defaultDesign: defaultDesign,
        normalizeDesign: normalizeDesign,
        sampleData: sampleData,
        fromCoverData: fromCoverData,
        renderCanvas: renderCanvas,
        patchCanvas: patchCanvas,
        pageHtml: pageHtml,
        fitCanvas: fitCanvas,
        fitAll: fitAll,
        fitText: fitText,
        includedServices: includedServices,
        defaultShadow: defaultShadow,
        defaultGlow: defaultGlow,
        textStyle: textStyle,
        baseElement: baseElement
    };

    window.addEventListener('resize', function () {
        fitAll(document);
    });
})(window);
