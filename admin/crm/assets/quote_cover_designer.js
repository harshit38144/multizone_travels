(function (window, $) {
    'use strict';

    var D = window.CrmCoverDesign;
    if (!D) {
        return;
    }

    var app = null;
    var state = {
        id: 0,
        name: '',
        image: '',
        destination: '',
        design: null,
        saved: '',
        data: null,
        selected: [],
        zoom: 0.62,
        history: [],
        future: [],
        dirty: false,
        quotations: [],
        drag: null
    };
    var propGesture = '';
    var livePaint = { background: false, elementId: '', boxOnly: true, frame: 0 };

    function byId(id) { return document.getElementById(id); }

    function notify(type, title, text) {
        if (window.Swal) {
            return Swal.fire({ icon: type, title: title, text: text, confirmButtonColor: '#c4121a' });
        }
        window.alert(text || title);
        return Promise.resolve();
    }

    function confirmBox(title, text, ok) {
        if (window.Swal) {
            return Swal.fire({
                icon: 'warning',
                title: title,
                text: text,
                showCancelButton: true,
                confirmButtonText: ok || 'Continue',
                confirmButtonColor: '#c4121a'
            }).then(function (result) {
                return !!(result && (result.isConfirmed || result.value === true));
            });
        }
        return Promise.resolve(window.confirm(text || title));
    }

    function snapshot() {
        return JSON.stringify(state.design);
    }

    function pushHistory() {
        state.history.push(snapshot());
        if (state.history.length > 40) {
            state.history.shift();
        }
        state.future = [];
        state.dirty = snapshot() !== state.saved;
        syncToolbar();
    }

    function restore(json) {
        state.design = D.normalizeDesign(JSON.parse(json), state.image);
        state.selected = [];
        renderAll();
        state.dirty = snapshot() !== state.saved;
        syncToolbar();
    }

    function undo() {
        if (!state.history.length) return;
        propGesture = '';
        flushLivePaintNow();
        state.future.push(snapshot());
        restore(state.history.pop());
    }

    function redo() {
        if (!state.future.length) return;
        propGesture = '';
        flushLivePaintNow();
        state.history.push(snapshot());
        restore(state.future.pop());
    }

    function elements() {
        return state.design.elements;
    }

    function findEl(id) {
        return elements().filter(function (el) { return el.id === id; })[0] || null;
    }

    function selectedEls() {
        return state.selected.map(findEl).filter(Boolean);
    }

    function primary() {
        return selectedEls()[0] || null;
    }

    function nextId(prefix) {
        return prefix + '_' + Date.now().toString(36) + Math.floor(Math.random() * 99);
    }

    function maxZ() {
        return elements().reduce(function (max, el) { return Math.max(max, el.z || 0); }, 0);
    }

    function clampEl(el) {
        el.w = Math.max(12, Math.min(D.CANVAS_W, el.w));
        el.h = Math.max(12, Math.min(D.CANVAS_H, el.h));
        el.x = Math.max(0, Math.min(D.CANVAS_W - el.w, el.x));
        el.y = Math.max(0, Math.min(D.CANVAS_H - el.h, el.y));
    }

    function sampleOrCurrent() {
        return state.data || D.sampleData(state.destination);
    }

    function renderCanvas() {
        var stage = byId('qcdStage');
        var canvasHtml = D.renderCanvas(state.design, sampleOrCurrent(), { editor: true, image: state.image });
        stage.innerHTML = canvasHtml + '<div class="qcd-guides" id="qcdGuides"></div><div id="qcdSelection"></div>';
        stage.style.width = (D.CANVAS_W * state.zoom) + 'px';
        stage.style.height = (D.CANVAS_H * state.zoom) + 'px';
        var canvas = stage.querySelector('.qcd-canvas');
        canvas.style.transform = 'scale(' + state.zoom + ')';
        D.fitText(canvas);
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(function () { D.fitText(canvas); });
        }
        drawSelection();
    }

    function drawSelection() {
        var box = byId('qcdSelection');
        if (!box) return;
        box.innerHTML = '';
        selectedEls().forEach(function (el) {
            var sel = document.createElement('div');
            sel.className = 'qcd-select';
            sel.style.left = (el.x * state.zoom) + 'px';
            sel.style.top = (el.y * state.zoom) + 'px';
            sel.style.width = (el.w * state.zoom) + 'px';
            sel.style.height = (el.h * state.zoom) + 'px';
            sel.style.transform = 'rotate(' + (el.rotation || 0) + 'deg)';
            if (!el.locked && state.selected.length === 1) {
                ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'].forEach(function (dir) {
                    var h = document.createElement('div');
                    h.className = 'qcd-handle';
                    h.setAttribute('data-dir', dir);
                    var pos = {
                        nw: [0, 0], n: [50, 0], ne: [100, 0], e: [100, 50],
                        se: [100, 100], s: [50, 100], sw: [0, 100], w: [0, 50]
                    }[dir];
                    h.style.left = 'calc(' + pos[0] + '% - 5px)';
                    h.style.top = 'calc(' + pos[1] + '% - 5px)';
                    sel.appendChild(h);
                });
                var rot = document.createElement('div');
                rot.className = 'qcd-handle rot';
                rot.setAttribute('data-dir', 'rot');
                rot.style.left = 'calc(50% - 5px)';
                rot.style.top = '-22px';
                sel.appendChild(rot);
            }
            box.appendChild(sel);
        });
    }

    function renderLayers() {
        var list = byId('qcdLayers');
        var html = '';
        elements().slice().sort(function (a, b) { return (b.z || 0) - (a.z || 0); }).forEach(function (el) {
            html += '<button type="button" class="qcd-layer' + (state.selected.indexOf(el.id) !== -1 ? ' is-on' : '') + '" data-id="' + el.id + '">' +
                '<span>' + (el.hidden ? 'Hidden · ' : '') + (el.locked ? 'Locked · ' : '') + (el.name || el.type) + '</span>' +
                '<span>' + (el.z || 0) + '</span></button>';
        });
        list.innerHTML = html || '<div class="qcd-status">No layers</div>';
    }

    function field(label, html) {
        return '<label class="qcd-field"><span>' + label + '</span>' + html + '</label>';
    }

    function numInput(key, value, step) {
        return '<input type="number" data-prop="' + key + '" value="' + value + '" step="' + (step || 1) + '">';
    }

    function normalizeHex(value) {
        var hex = String(value || '').trim();
        if (!hex) return '';
        if (hex.charAt(0) !== '#') hex = '#' + hex;
        if (/^#[0-9a-fA-F]{3}$/.test(hex)) {
            hex = '#' + hex.charAt(1) + hex.charAt(1) + hex.charAt(2) + hex.charAt(2) + hex.charAt(3) + hex.charAt(3);
        }
        return /^#[0-9a-fA-F]{6}$/.test(hex) ? hex.toLowerCase() : '';
    }

    function colorInput(key, value) {
        value = normalizeHex(value) || '#ffffff';
        return '<div class="qcd-row"><input type="color" data-prop="' + key + '" value="' + value + '"><input type="text" data-prop="' + key + '" value="' + value + '" maxlength="7"></div>';
    }

    function section(title, body, open) {
        return '<div class="qcd-sec' + (open ? ' is-open' : '') + '"><button type="button" data-sec="1">' + title + '</button><div class="qcd-sec-body">' + body + '</div></div>';
    }

    function propPath(prefix, key) {
        return prefix ? (prefix + '.' + key) : key;
    }

    function shadowFields(prefix, shadow, glow) {
        shadow = shadow || D.defaultShadow(false);
        glow = glow || D.defaultGlow(false);
        var presets = ['none', 'soft', 'medium', 'strong', '3d', 'white', 'dark'].map(function (name) {
            return '<button type="button" class="qcd-mini" data-shadow-preset="' + name + '">' + name + '</button>';
        }).join(' ');
        return presets +
            '<div class="qcd-checks"><label><input type="checkbox" data-prop="' + propPath(prefix, 'shadow.enabled') + '"' + (shadow.enabled ? ' checked' : '') + '> Shadow</label></div>' +
            field('Shadow color', colorInput(propPath(prefix, 'shadow.color'), shadow.color)) +
            '<div class="qcd-row">' + field('X', numInput(propPath(prefix, 'shadow.x'), shadow.x)) + field('Y', numInput(propPath(prefix, 'shadow.y'), shadow.y)) + '</div>' +
            '<div class="qcd-row">' + field('Blur', numInput(propPath(prefix, 'shadow.blur'), shadow.blur)) + field('Spread', numInput(propPath(prefix, 'shadow.spread'), shadow.spread)) + '</div>' +
            field('Opacity', numInput(propPath(prefix, 'shadow.opacity'), shadow.opacity)) +
            '<div class="qcd-checks"><label><input type="checkbox" data-prop="' + propPath(prefix, 'shadow.inner') + '"' + (shadow.inner ? ' checked' : '') + '> Inner shadow</label></div>' +
            '<div class="qcd-checks"><label><input type="checkbox" data-prop="' + propPath(prefix, 'glow.enabled') + '"' + (glow.enabled ? ' checked' : '') + '> Glow</label></div>' +
            field('Glow color', colorInput(propPath(prefix, 'glow.color'), glow.color)) +
            field('Glow intensity', numInput(propPath(prefix, 'glow.intensity'), glow.intensity));
    }

    function typeFields(style, prefix) {
        style = style || D.textStyle();
        var fonts = D.fonts.map(function (font) {
            return '<button type="button" data-font="' + font.id + '" data-font-prop="' + propPath(prefix, 'fontFamily') + '" style="font-family:' + font.stack + '">' + font.id + ' · ' + font.group + '</button>';
        }).join('');
        return field('Font', '<input type="search" data-font-search="' + (prefix || 'text') + '" placeholder="Search fonts" value="' + (style.fontFamily || '') + '"><div class="qcd-font-list" data-font-list="' + (prefix || 'text') + '">' + fonts + '</div>') +
            '<div class="qcd-row">' + field('Size', numInput(propPath(prefix, 'fontSize'), style.fontSize)) + field('Weight', numInput(propPath(prefix, 'fontWeight'), style.fontWeight, 100)) + '</div>' +
            '<div class="qcd-checks">' +
            '<label><input type="checkbox" data-prop="' + propPath(prefix, 'fontWeight') + '" data-bold="1"' + (Number(style.fontWeight) >= 700 ? ' checked' : '') + '> Bold</label>' +
            '<label><input type="checkbox" data-prop="' + propPath(prefix, 'italic') + '"' + (style.italic ? ' checked' : '') + '> Italic</label>' +
            '<label><input type="checkbox" data-prop="' + propPath(prefix, 'underline') + '"' + (style.underline ? ' checked' : '') + '> Underline</label>' +
            '<label><input type="checkbox" data-prop="' + propPath(prefix, 'autoFit') + '"' + (style.autoFit ? ' checked' : '') + '> Auto fit</label>' +
            '</div>' +
            field('Text color', colorInput(propPath(prefix, 'color'), style.color)) +
            field('Align', '<select data-prop="' + propPath(prefix, 'align') + '"><option' + (style.align === 'left' ? ' selected' : '') + '>left</option><option' + (style.align === 'center' ? ' selected' : '') + '>center</option><option' + (style.align === 'right' ? ' selected' : '') + '>right</option><option' + (style.align === 'justify' ? ' selected' : '') + '>justify</option></select>') +
            field('Case', '<select data-prop="' + propPath(prefix, 'transform') + '"><option value="none">Normal</option><option value="uppercase"' + (style.transform === 'uppercase' ? ' selected' : '') + '>Uppercase</option><option value="lowercase"' + (style.transform === 'lowercase' ? ' selected' : '') + '>Lowercase</option><option value="capitalize"' + (style.transform === 'capitalize' ? ' selected' : '') + '>Capitalize</option></select>') +
            '<div class="qcd-row">' + field('Letter spacing', numInput(propPath(prefix, 'letterSpacing'), style.letterSpacing, 0.1)) + field('Line height', numInput(propPath(prefix, 'lineHeight'), style.lineHeight, 0.05)) + '</div>' +
            field('Text opacity', numInput(propPath(prefix, 'opacity'), style.opacity)) +
            field('Outline color', colorInput(propPath(prefix, 'outlineColor'), style.outlineColor || '#000000')) +
            field('Outline thickness', numInput(propPath(prefix, 'outlineWidth'), style.outlineWidth || 0, 0.5)) +
            '<div class="qcd-row">' + field('Padding', numInput(propPath(prefix, 'padding'), style.padding || 0)) + field('Margin', numInput(propPath(prefix, 'margin'), style.margin || 0)) + '</div>';
    }

    function renderProps() {
        var panel = byId('qcdProps');
        var el = primary();
        if (!el) {
            var bg = state.design.background;
            panel.innerHTML = '<h3>Background</h3>' +
                section('Image', 
                    '<button type="button" class="qcd-mini" id="qcdReplaceBg">Replace background</button>' +
                    field('Zoom', numInput('background.zoom', bg.zoom)) +
                    '<div class="qcd-row">' + field('Position X', numInput('background.posX', bg.posX)) + field('Position Y', numInput('background.posY', bg.posY)) + '</div>' +
                    field('Brightness', numInput('background.brightness', bg.brightness)) +
                    field('Contrast', numInput('background.contrast', bg.contrast)) +
                    field('Saturation', numInput('background.saturation', bg.saturation)) +
                    field('Blur', numInput('background.blur', bg.blur)) +
                    field('Opacity', numInput('background.opacity', bg.opacity)), true) +
                section('Overlay',
                    field('Type', '<select data-prop="background.overlayType"><option value="none">None</option><option value="solid"' + (bg.overlayType === 'solid' ? ' selected' : '') + '>Solid</option><option value="linear"' + (bg.overlayType === 'linear' ? ' selected' : '') + '>Linear</option><option value="radial"' + (bg.overlayType === 'radial' ? ' selected' : '') + '>Radial</option></select>') +
                    field('Solid color', colorInput('background.overlayColor', bg.overlayColor)) +
                    field('Solid opacity', numInput('background.overlayOpacity', bg.overlayOpacity)) +
                    field('Gradient color 1', colorInput('background.gradientColor1', bg.gradientColor1)) +
                    field('Gradient color 2', colorInput('background.gradientColor2', bg.gradientColor2)) +
                    field('Gradient opacity', numInput('background.gradientOpacity', bg.gradientOpacity)) +
                    field('Direction', numInput('background.gradientAngle', bg.gradientAngle)) +
                    field('Gradient position', numInput('background.gradientPos', bg.gradientPos)) +
                    field('Top dark gradient', numInput('background.topDark', bg.topDark)) +
                    field('Bottom dark gradient', numInput('background.bottomDark', bg.bottomDark)), true);
            return;
        }
        var html = '<h3>' + (el.name || el.type) + '</h3>';
        html += section('Position',
            '<div class="qcd-row">' + field('X', numInput('x', Math.round(el.x))) + field('Y', numInput('y', Math.round(el.y))) + '</div>' +
            '<div class="qcd-row">' + field('Width', numInput('w', Math.round(el.w))) + field('Height', numInput('h', Math.round(el.h))) + '</div>' +
            field('Rotation', numInput('rotation', el.rotation || 0)) +
            field('Opacity', numInput('opacity', el.opacity == null ? 100 : el.opacity)) +
            '<div class="qcd-checks">' +
            '<button type="button" class="qcd-mini" data-align="left">Left</button>' +
            '<button type="button" class="qcd-mini" data-align="center">Center</button>' +
            '<button type="button" class="qcd-mini" data-align="right">Right</button>' +
            '<button type="button" class="qcd-mini" data-align="top">Top</button>' +
            '<button type="button" class="qcd-mini" data-align="middle">Middle</button>' +
            '<button type="button" class="qcd-mini" data-align="bottom">Bottom</button>' +
            '</div>' +
            '<div class="qcd-checks">' +
            '<button type="button" class="qcd-mini" data-layer="forward">Forward</button>' +
            '<button type="button" class="qcd-mini" data-layer="backward">Backward</button>' +
            '<button type="button" class="qcd-mini" data-layer="front">Front</button>' +
            '<button type="button" class="qcd-mini" data-layer="back">Back</button>' +
            '</div>' +
            '<div class="qcd-checks">' +
            '<button type="button" class="qcd-mini" data-act="lock">' + (el.locked ? 'Unlock' : 'Lock') + '</button>' +
            '<button type="button" class="qcd-mini" data-act="hide">' + (el.hidden ? 'Show' : 'Hide') + '</button>' +
            '<button type="button" class="qcd-mini" data-act="group">Group</button>' +
            '<button type="button" class="qcd-mini" data-act="ungroup">Ungroup</button>' +
            '<button type="button" class="qcd-mini" data-act="dup">Duplicate</button>' +
            (el.custom || el.type === 'guestpart' ? '<button type="button" class="qcd-mini" data-act="delete">Delete</button>' : '') +
            '</div>', true);
        if (el.type === 'text' || el.bind || el.type === 'guestpart') {
            html += section('Content', field('Text', '<textarea data-prop="text" rows="3">' + String(el.text || '').replace(/</g, '&lt;') + '</textarea>') +
                field('Dynamic field', '<select data-prop="bind"><option value="">Static text</option>' +
                    ['header_text', 'destination', 'duration', 'guest_name', 'travel_date', 'travellers', 'quotation_number', 'quotation_date', 'quotation_ref'].map(function (key) {
                        return '<option value="' + key + '"' + (el.bind === key ? ' selected' : '') + '>' + key + '</option>';
                    }).join('') + '</select>'), true);
            html += section('Typography', typeFields(el, ''), true);
            html += section('Shadow and glow', shadowFields('', el.shadow, el.glow), false);
        }
        if (el.type === 'logo') {
            html += section('Logo',
                '<button type="button" class="qcd-mini" id="qcdReplaceLogo">Change logo</button>' +
                '<div class="qcd-checks"><label><input type="checkbox" data-prop="showBackground"' + (el.showBackground ? ' checked' : '') + '> Logo background</label>' +
                '<label><input type="checkbox" data-prop="glowEnabled"' + (el.glowEnabled ? ' checked' : '') + '> White glow</label></div>' +
                field('Background color', colorInput('bgColor', el.bgColor || '#ffffff')) +
                field('Background opacity', numInput('bgOpacity', el.bgOpacity || 0)) +
                field('Glow blur', numInput('glowBlur', el.glowBlur || 16)) +
                field('Glow spread', numInput('glowSpread', el.glowSpread || 28)) +
                field('Glow opacity', numInput('glowOpacity', el.glowOpacity || 78)) +
                field('Border radius', numInput('radius', el.radius || 0)) +
                field('Padding', numInput('padding', el.padding || 0)), true);
            html += section('Shadow and glow', shadowFields('', el.shadow, el.glow), false);
        }
        if (el.type === 'guestbar') {
            html += section('Prepared For',
                field('Layout', '<select data-prop="layout"><option value="horizontal"' + (el.layout !== 'vertical' ? ' selected' : '') + '>Horizontal</option><option value="vertical"' + (el.layout === 'vertical' ? ' selected' : '') + '>Vertical</option></select>') +
                field('Column spacing', numInput('colGap', el.colGap || 0)) +
                field('Background', colorInput('bgColor', el.bgColor || '#0a101a')) +
                field('Background opacity', numInput('bgOpacity', el.bgOpacity || 64)) +
                '<div class="qcd-checks"><label><input type="checkbox" data-prop="glass"' + (el.glass ? ' checked' : '') + '> Glassmorphism</label>' +
                '<label><input type="checkbox" data-prop="showDividers"' + (el.showDividers !== false ? ' checked' : '') + '> Dividers</label></div>' +
                field('Blur', numInput('blur', el.blur || 12)) +
                field('Radius', numInput('radius', el.radius || 22)) +
                field('Border color', colorInput('borderColor', el.borderColor || '#ffffff')) +
                field('Border opacity', numInput('borderOpacity', el.borderOpacity || 24)) +
                field('Border width', numInput('borderWidth', el.borderWidth || 1)) +
                '<div class="qcd-checks">' +
                '<label><input type="checkbox" data-prop="showGuest"' + (el.showGuest !== false ? ' checked' : '') + '> Guest name</label>' +
                '<label><input type="checkbox" data-prop="showDate"' + (el.showDate !== false ? ' checked' : '') + '> Travel date</label>' +
                '<label><input type="checkbox" data-prop="showTravellers"' + (el.showTravellers !== false ? ' checked' : '') + '> Travellers</label>' +
                '</div>' +
                '<button type="button" class="qcd-mini" data-act="split-guest">Ungroup fields</button>', true);
            html += section('Label typography', typeFields(el.labelStyle, 'labelStyle'), false);
            html += section('Value typography', typeFields(el.valueStyle, 'valueStyle'), false);
            html += section('Shadow and glow', shadowFields('', el.shadow, el.glow), false);
        }
        if (el.type === 'services') {
            var order = (el.order || []).map(function (key) {
                return '<div draggable="true" data-svc="' + key + '">' + (D.serviceLabels[key] || key) +
                    ' <label><input type="checkbox" data-svc-hide="' + key + '"' + (!(el.hiddenServices && el.hiddenServices[key]) ? ' checked' : '') + '> Show</label></div>';
            }).join('');
            html += section('Services',
                '<div class="qcd-row">' + field('Icon size', numInput('iconSize', el.iconSize || 30)) + field('Radius', numInput('radius', el.radius || 10)) + '</div>' +
                '<div class="qcd-row">' + field('Box width', numInput('boxW', el.boxW || 42)) + field('Box height', numInput('boxH', el.boxH || 42)) + '</div>' +
                field('Box color', colorInput('boxColor', el.boxColor || '#ffffff')) +
                field('Box opacity', numInput('boxOpacity', el.boxOpacity == null ? 100 : el.boxOpacity)) +
                '<div class="qcd-row">' + field('Padding', numInput('padding', el.padding || 6)) + field('Spacing', numInput('gap', el.gap || 16)) + '</div>' +
                field('Arrangement', '<select data-prop="direction"><option value="horizontal"' + (el.direction !== 'vertical' ? ' selected' : '') + '>Horizontal</option><option value="vertical"' + (el.direction === 'vertical' ? ' selected' : '') + '>Vertical</option></select>') +
                field('Icons per row', numInput('perRow', el.perRow || 6)) +
                '<div class="qcd-checks"><label><input type="checkbox" data-prop="showLabels"' + (el.showLabels !== false ? ' checked' : '') + '> Labels</label></div>' +
                '<div class="qcd-svc-order" id="qcdSvcOrder">' + order + '</div>', true);
            html += section('Label typography', typeFields(el.labelStyle, 'labelStyle'), false);
            html += section('Shadow and glow', shadowFields('', el.shadow, el.glow), false);
        }
        if (el.type === 'image') {
            html += section('Image', field('Radius', numInput('radius', el.radius || 0)) + shadowFields('', el.shadow, el.glow), true);
        }
        if (el.type === 'shape' || el.type === 'divider') {
            html += section('Shape',
                field('Fill', colorInput('fill', el.fill || '#ffffff')) +
                field('Fill opacity', numInput('fillOpacity', el.fillOpacity || 40)) +
                field('Radius', numInput('radius', el.radius || 0)) +
                field('Thickness', numInput('thickness', el.thickness || 2)) +
                shadowFields('', el.shadow, el.glow), true);
        }
        panel.innerHTML = html;
    }

    function readProp(path) {
        var el = primary();
        var target = path.indexOf('background.') === 0 ? state.design.background : el;
        if (!target) return undefined;
        var parts = path.replace(/^background\./, '').split('.');
        var cursor = target;
        var i;
        for (i = 0; i < parts.length; i++) {
            if (cursor == null) return undefined;
            cursor = cursor[parts[i]];
        }
        return cursor;
    }

    function coerceProp(current, value) {
        if (typeof current === 'boolean' || value === true || value === false) {
            return !!value;
        }
        if (typeof current === 'number' || /^-?\d+(\.\d+)?$/.test(String(value))) {
            return parseFloat(value);
        }
        return value;
    }

    function sameProp(current, next) {
        if (typeof next === 'boolean') {
            return current === next;
        }
        if (typeof current === 'number' || typeof next === 'number') {
            return Number(current) === Number(next);
        }
        return String(current == null ? '' : current) === String(next == null ? '' : next);
    }

    function isBoxPath(path) {
        return path === 'x' || path === 'y' || path === 'w' || path === 'h' || path === 'rotation';
    }

    function flushLivePaint() {
        livePaint.frame = 0;
        var stage = byId('qcdStage');
        var canvas = stage ? stage.querySelector('.qcd-canvas') : null;
        if (!canvas || typeof D.patchCanvas !== 'function') {
            renderCanvas();
            livePaint.background = false;
            livePaint.elementId = '';
            livePaint.boxOnly = true;
            return;
        }
        var ok = D.patchCanvas(canvas, state.design, sampleOrCurrent(), {
            editor: true,
            background: livePaint.background,
            elementId: livePaint.elementId,
            boxOnly: livePaint.boxOnly && !livePaint.background
        });
        livePaint.background = false;
        livePaint.elementId = '';
        livePaint.boxOnly = true;
        if (!ok) {
            renderCanvas();
            return;
        }
        drawSelection();
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(function () {
                var live = byId('qcdStage') && byId('qcdStage').querySelector('.qcd-canvas');
                if (live) D.fitText(live);
            });
        }
    }

    function scheduleLivePaint(path) {
        if (path && path.indexOf('background.') === 0) {
            livePaint.background = true;
        } else {
            var el = primary();
            livePaint.elementId = el ? el.id : '';
            livePaint.boxOnly = livePaint.boxOnly && isBoxPath(path || '');
        }
        if (livePaint.frame) return;
        livePaint.frame = window.requestAnimationFrame(flushLivePaint);
    }

    function flushLivePaintNow() {
        if (livePaint.frame) {
            window.cancelAnimationFrame(livePaint.frame);
            livePaint.frame = 0;
        }
        if (livePaint.background || livePaint.elementId) {
            flushLivePaint();
        }
    }

    function beginPropGesture(key) {
        if (!key || propGesture === key) return;
        pushHistory();
        propGesture = key;
    }

    function endPropGesture() {
        propGesture = '';
        flushLivePaintNow();
        syncGeometryFields();
        state.dirty = snapshot() !== state.saved;
        syncToolbar();
    }

    function syncGeometryFields() {
        var el = primary();
        var panel = byId('qcdProps');
        if (!el || !panel) return;
        ['x', 'y', 'w', 'h'].forEach(function (key) {
            var input = panel.querySelector('[data-prop="' + key + '"]');
            if (input && document.activeElement !== input) {
                input.value = Math.round(el[key]);
            }
        });
    }

    function syncPropFields(prop, value, source) {
        var panel = byId('qcdProps');
        if (!panel) return;
        panel.querySelectorAll('[data-prop="' + prop + '"]').forEach(function (node) {
            if (node === source) return;
            if (node.getAttribute('data-bold')) {
                node.checked = Number(value) >= 700;
                return;
            }
            if (node.type === 'checkbox') {
                node.checked = !!value;
                return;
            }
            if (node.type === 'color') {
                var hex = normalizeHex(value);
                if (hex) node.value = hex;
                return;
            }
            node.value = value;
        });
    }

    function setProp(path, value, options) {
        options = options || {};
        var el = primary();
        var target = path.indexOf('background.') === 0 ? state.design.background : el;
        if (!target) return false;
        var parts = path.replace(/^background\./, '').split('.');
        var cursor = target;
        var i;
        for (i = 0; i < parts.length - 1; i++) {
            if (!cursor[parts[i]] || typeof cursor[parts[i]] !== 'object') {
                cursor[parts[i]] = {};
            }
            cursor = cursor[parts[i]];
        }
        var key = parts[parts.length - 1];
        var next = coerceProp(cursor[key], value);
        if (sameProp(cursor[key], next) && !(el && ['x', 'y', 'w', 'h'].indexOf(key) !== -1 && parts.length === 1)) {
            return false;
        }
        cursor[key] = next;
        if (el && ['x', 'y', 'w', 'h'].indexOf(key) !== -1 && parts.length === 1) {
            clampEl(el);
        }
        state.dirty = snapshot() !== state.saved;
        scheduleLivePaint(path);
        if (!options.live) {
            flushLivePaintNow();
        }
        syncToolbar();
        return true;
    }

    function controlValue(target) {
        if (target.type === 'checkbox') {
            return target.getAttribute('data-bold') ? (target.checked ? 700 : 500) : target.checked;
        }
        if (target.type === 'color') {
            return normalizeHex(target.value) || target.value;
        }
        if (target.type === 'number' || target.type === 'range') {
            var raw = String(target.value).trim();
            if (raw === '' || raw === '-' || raw === '.' || raw === '-.') return null;
            return isNaN(parseFloat(raw)) ? null : raw;
        }
        var row = target.closest('.qcd-row');
        if (target.type === 'text' && row && row.querySelector('input[type="color"]')) {
            return normalizeHex(target.value);
        }
        return target.value;
    }

    function applyPropControl(target, live) {
        var prop = target.getAttribute('data-prop');
        if (!prop) return false;
        var value = controlValue(target);
        if (value == null || value === '') {
            if (target.type === 'text' && target.closest('.qcd-row') && target.closest('.qcd-row').querySelector('input[type="color"]')) {
                return false;
            }
            if (target.type === 'number' || target.type === 'range') return false;
        }
        var current = readProp(prop);
        var next = coerceProp(current, value);
        if (sameProp(current, next)) {
            if (target.type === 'color' || (target.type === 'text' && normalizeHex(target.value))) {
                syncPropFields(prop, value, target);
            }
            return false;
        }
        beginPropGesture(prop + ':' + (target.getAttribute('data-bold') ? 'bold' : target.type));
        var changed = setProp(prop, value, { live: !!live });
        syncPropFields(prop, target.getAttribute('data-bold') ? next : value, target);
        return changed;
    }

    function applyServiceHide(target, live) {
        var hideKey = target.getAttribute('data-svc-hide');
        var el = primary();
        if (!hideKey || !el) return;
        beginPropGesture('svc:' + hideKey);
        el.hiddenServices = el.hiddenServices || {};
        var hidden = !target.checked;
        if (!!el.hiddenServices[hideKey] === hidden) return;
        el.hiddenServices[hideKey] = hidden;
        state.dirty = snapshot() !== state.saved;
        if (live) scheduleLivePaint('hiddenServices');
        else {
            livePaint.elementId = el.id;
            livePaint.boxOnly = false;
            flushLivePaintNow();
        }
        syncToolbar();
    }

    function applyPreset(prefix, name) {
        var el = primary();
        if (!el) return;
        var shadow = D.defaultShadow(name !== 'none');
        var glow = D.defaultGlow(false);
        if (name === 'soft') { shadow.y = 4; shadow.blur = 10; shadow.opacity = 22; }
        if (name === 'medium') { shadow.y = 8; shadow.blur = 18; shadow.opacity = 32; }
        if (name === 'strong') { shadow.y = 14; shadow.blur = 28; shadow.opacity = 46; }
        if (name === '3d') { shadow.x = 0; shadow.y = 10; shadow.blur = 0; shadow.spread = 0; shadow.opacity = 35; shadow.color = '#111827'; }
        if (name === 'white') { shadow.enabled = false; glow = { enabled: true, color: '#ffffff', intensity: 18, opacity: 90 }; }
        if (name === 'dark') { shadow.enabled = false; glow = { enabled: true, color: '#020617', intensity: 18, opacity: 80 }; }
        if (name === 'none') { shadow.enabled = false; glow.enabled = false; }
        el.shadow = shadow;
        el.glow = glow;
        if (el.type === 'text') {
            el.shadow = shadow;
        }
        pushHistory();
        renderAll();
    }

    function renderAll() {
        renderCanvas();
        renderLayers();
        renderProps();
        syncToolbar();
    }

    function syncToolbar() {
        byId('qcdUndo').disabled = !state.history.length;
        byId('qcdRedo').disabled = !state.future.length;
        byId('qcdZoomLabel').textContent = Math.round(state.zoom * 100) + '%';
        byId('qcdDirty').textContent = state.dirty ? 'Unsaved changes' : 'Saved';
    }

    function selectIds(ids, additive) {
        if (!additive) {
            state.selected = ids.slice();
        } else {
            ids.forEach(function (id) {
                var idx = state.selected.indexOf(id);
                if (idx === -1) state.selected.push(id);
                else state.selected.splice(idx, 1);
            });
        }
        var first = primary();
        if (first && first.groupId) {
            elements().forEach(function (el) {
                if (el.groupId === first.groupId && state.selected.indexOf(el.id) === -1) {
                    state.selected.push(el.id);
                }
            });
        }
        renderAll();
    }

    function canvasPoint(event) {
        var stage = byId('qcdStage').getBoundingClientRect();
        return {
            x: (event.clientX - stage.left) / state.zoom,
            y: (event.clientY - stage.top) / state.zoom
        };
    }

    function showGuides(x, y) {
        var guides = byId('qcdGuides');
        if (!guides) return;
        guides.innerHTML = '';
        if (x != null) {
            var v = document.createElement('div');
            v.className = 'qcd-guide v';
            v.style.left = (x * state.zoom) + 'px';
            guides.appendChild(v);
        }
        if (y != null) {
            var h = document.createElement('div');
            h.className = 'qcd-guide h';
            h.style.top = (y * state.zoom) + 'px';
            guides.appendChild(h);
        }
    }

    function snapValue(value, targets) {
        var best = value;
        var hit = null;
        targets.forEach(function (target) {
            if (Math.abs(value - target) <= 6) {
                best = target;
                hit = target;
            }
        });
        return { value: best, hit: hit };
    }

    function onPointerDown(event) {
        var handle = event.target.closest('.qcd-handle');
        var node = event.target.closest('.qcd-el');
        var point = canvasPoint(event);
        if (handle && primary()) {
            pushHistory();
            state.drag = { mode: handle.getAttribute('data-dir'), start: point, orig: D.clone(primary()) };
            event.preventDefault();
            return;
        }
        if (node) {
            var id = node.getAttribute('data-qcd-id');
            var el = findEl(id);
            if (!el) return;
            if (state.selected.indexOf(id) === -1) {
                selectIds([id], event.shiftKey);
            }
            if (el.locked) return;
            pushHistory();
            state.drag = {
                mode: 'move',
                start: point,
                orig: selectedEls().map(function (item) { return D.clone(item); })
            };
            event.preventDefault();
            return;
        }
        if (event.target.closest('.qcd-canvas') || event.target.id === 'qcdStage') {
            selectIds([], false);
        }
    }

    function onPointerMove(event) {
        if (!state.drag) return;
        var point = canvasPoint(event);
        var dx = point.x - state.drag.start.x;
        var dy = point.y - state.drag.start.y;
        if (state.drag.mode === 'move') {
            var guideX = null;
            var guideY = null;
            state.drag.orig.forEach(function (orig) {
                var el = findEl(orig.id);
                if (!el || el.locked) return;
                var nx = orig.x + dx;
                var ny = orig.y + dy;
                var sx = snapValue(nx, [0, (D.CANVAS_W - el.w) / 2, D.CANVAS_W - el.w]);
                var sy = snapValue(ny, [0, (D.CANVAS_H - el.h) / 2, D.CANVAS_H - el.h]);
                el.x = sx.value;
                el.y = sy.value;
                if (sx.hit != null) guideX = sx.hit + (sx.hit === (D.CANVAS_W - el.w) / 2 ? el.w / 2 : 0);
                if (sy.hit != null) guideY = sy.hit + (sy.hit === (D.CANVAS_H - el.h) / 2 ? el.h / 2 : 0);
                clampEl(el);
            });
            showGuides(guideX, guideY);
        } else if (state.drag.mode === 'rot') {
            var el = primary();
            var cx = state.drag.orig.x + state.drag.orig.w / 2;
            var cy = state.drag.orig.y + state.drag.orig.h / 2;
            el.rotation = Math.round(Math.atan2(point.y - cy, point.x - cx) * 180 / Math.PI + 90);
        } else {
            var item = primary();
            var o = state.drag.orig;
            var dir = state.drag.mode;
            var x = o.x, y = o.y, w = o.w, h = o.h;
            if (dir.indexOf('e') !== -1) w = o.w + dx;
            if (dir.indexOf('s') !== -1) h = o.h + dy;
            if (dir.indexOf('w') !== -1) { x = o.x + dx; w = o.w - dx; }
            if (dir.indexOf('n') !== -1) { y = o.y + dy; h = o.h - dy; }
            if (item.type === 'logo' && o.w && o.h) {
                var ratio = o.w / o.h;
                h = w / ratio;
            }
            item.x = x; item.y = y; item.w = w; item.h = h;
            clampEl(item);
        }
        renderCanvas();
        state.dirty = true;
        syncToolbar();
    }

    function onPointerUp() {
        if (!state.drag) return;
        state.drag = null;
        showGuides(null, null);
        renderProps();
        renderLayers();
    }

    function addElement(kind) {
        pushHistory();
        var el;
        if (kind === 'text') {
            el = D.baseElement(Object.assign({
                id: nextId('text'), type: 'text', name: 'Custom Text', custom: true,
                text: 'Custom text', x: 180, y: 520, w: 420, h: 48, z: maxZ() + 1
            }, D.textStyle({ fontSize: 22 })));
        } else if (kind === 'image') {
            byId('qcdFile').setAttribute('data-mode', 'image');
            byId('qcdFile').click();
            state.history.pop();
            return;
        } else if (kind === 'shape') {
            el = D.baseElement({
                id: nextId('shape'), type: 'shape', name: 'Shape', custom: true, shape: 'rect',
                x: 250, y: 500, w: 180, h: 80, z: maxZ() + 1, fill: '#ffffff', fillOpacity: 28, radius: 12,
                shadow: D.defaultShadow(false), glow: D.defaultGlow(false)
            });
        } else if (kind === 'divider') {
            el = D.baseElement({
                id: nextId('divider'), type: 'divider', name: 'Divider', custom: true,
                x: 180, y: 560, w: 420, h: 8, z: maxZ() + 1, fill: '#ffffff', fillOpacity: 70, thickness: 2,
                shadow: D.defaultShadow(false), glow: D.defaultGlow(false)
            });
        } else if (kind === 'overlay') {
            selectIds([], false);
            state.history.pop();
            return;
        } else {
            var existing = elements().filter(function (item) { return item.id === kind; })[0];
            if (existing) {
                existing.hidden = false;
                selectIds([existing.id], false);
            }
            state.history.pop();
            return;
        }
        elements().push(el);
        selectIds([el.id], false);
    }

    function uploadImage(file, mode) {
        var data = new FormData();
        data.append('action', 'upload');
        data.append('image', file);
        $.ajax({
            url: 'crm/ajax/quote_cover_design.php',
            method: 'POST',
            data: data,
            processData: false,
            contentType: false,
            dataType: 'json'
        }).done(function (res) {
            if (!res || !res.success) {
                notify('error', 'Upload failed', (res && res.message) || 'Could not upload the image.');
                return;
            }
            pushHistory();
            if (mode === 'background') {
                state.design.background.image = res.path;
            } else if (mode === 'logo' && primary()) {
                primary().src = res.path;
            } else {
                var el = D.baseElement({
                    id: nextId('image'), type: 'image', name: 'Image', custom: true,
                    src: res.path, x: 220, y: 420, w: 180, h: 140, z: maxZ() + 1, radius: 8,
                    shadow: D.defaultShadow(true), glow: D.defaultGlow(false)
                });
                elements().push(el);
                state.selected = [el.id];
            }
            renderAll();
        }).fail(function () {
            notify('error', 'Upload failed', 'Could not upload the image.');
        });
    }

    function fitScreen() {
        var wrap = byId('qcdStageWrap');
        var zoom = Math.min((wrap.clientWidth - 48) / D.CANVAS_W, (wrap.clientHeight - 48) / D.CANVAS_H);
        state.zoom = Math.max(0.25, Math.min(1.4, zoom));
        renderCanvas();
        syncToolbar();
    }

    function saveDesign() {
        $.ajax({
            url: 'crm/ajax/quote_cover_design.php',
            method: 'POST',
            dataType: 'json',
            data: { action: 'save', id: state.id, design: JSON.stringify(state.design) }
        }).done(function (res) {
            if (!res || !res.success) {
                notify('error', 'Could not save', (res && res.message) || 'Could not save the design.');
                return;
            }
            state.saved = snapshot();
            state.dirty = false;
            syncToolbar();
            if (window.QcpDesigner && typeof QcpDesigner.onSaved === 'function') {
                QcpDesigner.onSaved(state.id, state.design);
            }
            notify('success', 'Saved', 'Cover design saved.');
        }).fail(function () {
            notify('error', 'Could not save', 'Could not save the design.');
        });
    }

    function closeDesigner() {
        var done = function () {
            app.classList.remove('is-open');
            document.body.style.overflow = '';
        };
        if (!state.dirty) {
            done();
            return;
        }
        confirmBox('Unsaved changes', 'Close the designer without saving?', 'Close').then(function (ok) {
            if (ok) done();
        });
    }

    function resetDesign() {
        confirmBox('Reset design?', 'Restore the default cover layout for this page?', 'Reset').then(function (ok) {
            if (!ok) return;
            $.ajax({
                url: 'crm/ajax/quote_cover_design.php',
                method: 'POST',
                dataType: 'json',
                data: { action: 'reset', id: state.id }
            }).done(function (res) {
                if (!res || !res.success) {
                    notify('error', 'Could not reset', (res && res.message) || 'Could not reset the design.');
                    return;
                }
                state.design = D.defaultDesign(state.image);
                state.saved = '';
                state.dirty = false;
                state.history = [];
                state.future = [];
                renderAll();
                if (window.QcpDesigner && typeof QcpDesigner.onSaved === 'function') {
                    QcpDesigner.onSaved(state.id, null);
                }
            });
        });
    }

    function openPreview() {
        flushLivePaintNow();
        var mask = byId('qcdPreviewMask');
        var card = byId('qcdPreviewCard');
        card.innerHTML = D.pageHtml(state.design, sampleOrCurrent(), { image: state.image });
        mask.classList.add('is-open');
        var fitPreview = function () {
            D.fitCanvas(card.querySelector('.q-preview-cover-page'));
        };
        fitPreview();
        window.requestAnimationFrame(fitPreview);
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(fitPreview);
        }
    }

    function quotationData(row) {
        var nights = parseInt(row.no_of_nights, 10) || 0;
        var adults = parseInt(row.no_of_adults, 10) || 0;
        var children = parseInt(row.no_of_children, 10) || 0;
        var infants = parseInt(row.no_of_infants, 10) || 0;
        function pad(n) { return (n < 10 ? '0' : '') + n; }
        var guest = String(row.guest_name || 'Guest');
        var initial = String(row.guest_initial || '').replace(/\.$/, '');
        if (initial && guest.toLowerCase().indexOf(initial.toLowerCase()) !== 0) {
            guest = initial.replace(/^./, function (ch) { return ch.toUpperCase(); }) + '. ' + guest;
        }
        var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        var travel = String(row.tentative_date || '');
        var m = travel.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (m) travel = m[3] + ' ' + months[parseInt(m[2], 10) - 1] + ' ' + m[1];
        var bits = [];
        if (adults) bits.push(pad(adults) + ' Adult' + (adults === 1 ? '' : 's'));
        if (children) bits.push(pad(children) + ' Child' + (children === 1 ? '' : 'ren'));
        if (infants) bits.push(pad(infants) + ' Infant' + (infants === 1 ? '' : 's'));
        var uid = String(row.quotation_uid || '');
        var refMatch = uid.match(/^LD-?(\d+)$/i);
        var ref = refMatch ? ('QTN' + refMatch[1]) : (uid || 'Quotation');
        var services = typeof D.includedServices === 'function' ? D.includedServices(row) : [];
        var now = new Date();
        var longMonths = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        return {
            logo: D.absUrl('img/awer.png'),
            header_text: row.header_text || '',
            destination: row.destination || '',
            duration: pad(nights) + ' Nights | ' + pad(nights + 1) + ' Days',
            guest_name: guest,
            travel_date: travel,
            travellers: bits.join(' · '),
            quotation_number: ref,
            quotation_date: now.getDate() + ' ' + longMonths[now.getMonth()] + ' ' + now.getFullYear(),
            services: services,
            service_icons: (window.QCP_DESIGNER_META && QCP_DESIGNER_META.service_icons) || {}
        };
    }

    function bind() {
        app = byId('qcdApp');
        byId('qcdBack').addEventListener('click', closeDesigner);
        byId('qcdUndo').addEventListener('click', undo);
        byId('qcdRedo').addEventListener('click', redo);
        byId('qcdZoomIn').addEventListener('click', function () { state.zoom = Math.min(1.6, state.zoom + 0.08); renderCanvas(); syncToolbar(); });
        byId('qcdZoomOut').addEventListener('click', function () { state.zoom = Math.max(0.25, state.zoom - 0.08); renderCanvas(); syncToolbar(); });
        byId('qcdFit').addEventListener('click', fitScreen);
        byId('qcdReset').addEventListener('click', resetDesign);
        byId('qcdPreview').addEventListener('click', openPreview);
        byId('qcdSave').addEventListener('click', saveDesign);
        byId('qcdPreviewMask').addEventListener('click', function () { byId('qcdPreviewMask').classList.remove('is-open'); });
        byId('qcdStageWrap').addEventListener('mousedown', onPointerDown);
        window.addEventListener('mousemove', onPointerMove);
        window.addEventListener('mouseup', onPointerUp);
        byId('qcdElements').addEventListener('click', function (event) {
            var btn = event.target.closest('[data-add]');
            if (btn) addElement(btn.getAttribute('data-add'));
        });
        byId('qcdLayers').addEventListener('click', function (event) {
            var btn = event.target.closest('[data-id]');
            if (btn) selectIds([btn.getAttribute('data-id')], event.shiftKey);
        });
        byId('qcdProps').addEventListener('click', function (event) {
            if (event.target.getAttribute('data-sec')) {
                event.target.parentNode.classList.toggle('is-open');
            }
            var align = event.target.getAttribute('data-align');
            var el = primary();
            if (align && el) {
                pushHistory();
                if (align === 'left') el.x = 0;
                if (align === 'center') el.x = (D.CANVAS_W - el.w) / 2;
                if (align === 'right') el.x = D.CANVAS_W - el.w;
                if (align === 'top') el.y = 0;
                if (align === 'middle') el.y = (D.CANVAS_H - el.h) / 2;
                if (align === 'bottom') el.y = D.CANVAS_H - el.h;
                clampEl(el);
                renderAll();
            }
            var layer = event.target.getAttribute('data-layer');
            if (layer && el) {
                pushHistory();
                if (layer === 'forward') el.z = (el.z || 1) + 1;
                if (layer === 'backward') el.z = Math.max(1, (el.z || 1) - 1);
                if (layer === 'front') el.z = maxZ() + 1;
                if (layer === 'back') el.z = 1;
                renderAll();
            }
            var act = event.target.getAttribute('data-act');
            if (act && el) {
                pushHistory();
                if (act === 'lock') selectedEls().forEach(function (item) { item.locked = !el.locked; });
                if (act === 'hide') el.hidden = !el.hidden;
                if (act === 'group' && state.selected.length > 1) {
                    var gid = nextId('group');
                    selectedEls().forEach(function (item) { item.groupId = gid; });
                }
                if (act === 'ungroup') selectedEls().forEach(function (item) { item.groupId = ''; });
                if (act === 'dup' && (el.custom || el.type === 'text')) {
                    var copy = D.clone(el);
                    copy.id = nextId('copy');
                    copy.custom = true;
                    copy.x += 16;
                    copy.y += 16;
                    copy.z = maxZ() + 1;
                    elements().push(copy);
                    state.selected = [copy.id];
                }
                if (act === 'delete' && (el.custom || el.type === 'guestpart')) {
                    state.design.elements = elements().filter(function (item) { return state.selected.indexOf(item.id) === -1; });
                    state.selected = [];
                }
                if (act === 'split-guest' && el.type === 'guestbar') {
                    el.hidden = true;
                    [
                        { bind: 'guest_name', name: 'Guest Name', y: el.y },
                        { bind: 'travel_date', name: 'Travel Date', y: el.y + 36 },
                        { bind: 'travellers', name: 'Travellers', y: el.y + 72 }
                    ].forEach(function (part) {
                        elements().push(D.baseElement(Object.assign({
                            id: nextId('guestpart'), type: 'text', name: part.name, bind: part.bind,
                            custom: true, x: el.x, y: part.y, w: el.w, h: 32, z: maxZ() + 1
                        }, D.textStyle(el.valueStyle || {}))));
                    });
                }
                renderAll();
            }
            var preset = event.target.getAttribute('data-shadow-preset');
            if (preset) applyPreset('', preset);
            var font = event.target.getAttribute('data-font');
            if (font) {
                pushHistory();
                setProp(event.target.getAttribute('data-font-prop') || 'fontFamily', font);
                renderProps();
            }
            if (event.target.id === 'qcdReplaceBg') {
                byId('qcdFile').setAttribute('data-mode', 'background');
                byId('qcdFile').click();
            }
            if (event.target.id === 'qcdReplaceLogo') {
                byId('qcdFile').setAttribute('data-mode', 'logo');
                byId('qcdFile').click();
            }
        });
        byId('qcdProps').addEventListener('input', function (event) {
            var search = event.target.getAttribute('data-font-search');
            if (search) {
                var term = event.target.value.toLowerCase();
                document.querySelectorAll('[data-font-list="' + search + '"] button').forEach(function (btn) {
                    btn.style.display = btn.textContent.toLowerCase().indexOf(term) === -1 ? 'none' : 'block';
                });
                return;
            }
            if (event.target.getAttribute('data-svc-hide')) {
                applyServiceHide(event.target, true);
                return;
            }
            if (event.target.getAttribute('data-prop')) {
                applyPropControl(event.target, true);
            }
        });
        byId('qcdProps').addEventListener('change', function (event) {
            if (event.target.getAttribute('data-svc-hide')) {
                applyServiceHide(event.target, false);
                if (document.activeElement !== event.target) endPropGesture();
                return;
            }
            if (!event.target.getAttribute('data-prop')) return;
            applyPropControl(event.target, false);
            if (document.activeElement !== event.target) endPropGesture();
        });
        byId('qcdProps').addEventListener('focusout', function (event) {
            if (!event.target.getAttribute('data-prop') && !event.target.getAttribute('data-svc-hide')) return;
            endPropGesture();
        });
        byId('qcdFile').addEventListener('change', function () {
            var file = this.files && this.files[0];
            var mode = this.getAttribute('data-mode') || 'image';
            this.value = '';
            if (file) uploadImage(file, mode);
        });
        byId('qcdDataSource').addEventListener('change', function () {
            var id = this.value;
            if (!id) {
                state.data = D.sampleData(state.destination);
                state.data.service_icons = (window.QCP_DESIGNER_META && QCP_DESIGNER_META.service_icons) || {};
            } else {
                var row = state.quotations.filter(function (item) { return String(item.id) === String(id); })[0];
                state.data = row ? quotationData(row) : D.sampleData(state.destination);
            }
            renderCanvas();
        });
        window.addEventListener('keydown', function (event) {
            if (!app.classList.contains('is-open')) return;
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'z') { event.preventDefault(); undo(); }
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'y') { event.preventDefault(); redo(); }
            if (event.key === 'Delete' && primary() && (primary().custom || primary().type === 'guestpart')) {
                pushHistory();
                state.design.elements = elements().filter(function (item) { return state.selected.indexOf(item.id) === -1 || !(item.custom || item.type === 'guestpart'); });
                state.selected = [];
                renderAll();
            }
        });
        window.addEventListener('beforeunload', function (event) {
            if (app.classList.contains('is-open') && state.dirty) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
        var dragKey = '';
        byId('qcdProps').addEventListener('dragstart', function (event) {
            var row = event.target.closest('[data-svc]');
            if (row) dragKey = row.getAttribute('data-svc');
        });
        byId('qcdProps').addEventListener('dragover', function (event) {
            if (event.target.closest('[data-svc]')) event.preventDefault();
        });
        byId('qcdProps').addEventListener('drop', function (event) {
            var row = event.target.closest('[data-svc]');
            var el = primary();
            if (!row || !el || !dragKey) return;
            event.preventDefault();
            var target = row.getAttribute('data-svc');
            var order = (el.order || []).slice();
            var from = order.indexOf(dragKey);
            var to = order.indexOf(target);
            if (from === -1 || to === -1 || from === to) return;
            pushHistory();
            order.splice(from, 1);
            order.splice(to, 0, dragKey);
            el.order = order;
            renderAll();
        });
    }

    function open(card) {
        var id = parseInt(card.getAttribute('data-id'), 10) || 0;
        $.ajax({
            url: 'crm/ajax/quote_cover_design.php',
            method: 'GET',
            dataType: 'json',
            data: { action: 'load', id: id }
        }).done(function (res) {
            if (!res || !res.success) {
                notify('error', 'Could not open designer', (res && res.message) || 'Could not load the cover design.');
                return;
            }
            state.id = id;
            state.name = res.name || card.getAttribute('data-name') || '';
            state.image = res.image || card.getAttribute('data-image') || '';
            state.destination = card.getAttribute('data-destination') || '';
            state.design = D.normalizeDesign(res.design, state.image);
            state.design.background.image = state.design.background.image || state.image;
            state.saved = res.design ? snapshot() : '';
            state.dirty = false;
            state.history = [];
            state.future = [];
            state.selected = [];
            state.data = D.sampleData(state.destination || 'Dubai');
            state.data.service_icons = res.service_icons || {};
            state.data.logo = D.absUrl(res.logo || 'img/awer.png');
            byId('qcdTitle').textContent = state.name;
            app.classList.add('is-open');
            document.body.style.overflow = 'hidden';
            fitScreen();
            renderAll();
            $.ajax({
                url: 'crm/ajax/quote_cover_design.php',
                method: 'GET',
                dataType: 'json',
                data: { action: 'quotations' }
            }).done(function (list) {
                state.quotations = (list && list.quotations) || [];
                var select = byId('qcdDataSource');
                select.innerHTML = '<option value="">Sample data</option>' + state.quotations.map(function (row) {
                    return '<option value="' + row.id + '">' + (row.quotation_uid || ('#' + row.id)) + ' · ' + (row.guest_name || 'Guest') + '</option>';
                }).join('');
            });
        });
    }

    window.QcpDesigner = {
        open: open,
        onSaved: null
    };

    $(function () { bind(); });
})(window, window.jQuery);
