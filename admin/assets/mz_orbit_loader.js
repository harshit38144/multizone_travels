(function (window, document) {
    'use strict';

    var OVERLAY_ID = 'mzOrbitLoaderOverlay';
    var STYLE_ID = 'mzOrbitLoaderHostCss';
    var hideTimer = null;
    var showToken = 0;

    function escapeAttr(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;');
    }

    function markup(options) {
        options = options || {};
        var style = '';
        if (options.size) {
            style += '--mz-orbit-loader-size:' + String(options.size) + ';';
        }
        if (options.color) {
            style += '--mz-orbit-loader-color:' + String(options.color) + ';';
        }
        return '<span class="mz-orbit-loader" aria-hidden="true"' +
            (style ? ' style="' + escapeAttr(style) + '"' : '') +
            '></span>';
    }

    function hostWindow() {
        try {
            if (window.top && window.top !== window && window.top.document) {
                return window.top;
            }
        } catch (e) { /* cross-origin parent */ }
        return window;
    }

    function hostDocument() {
        return hostWindow().document;
    }

    function loaderCssHref() {
        var scripts = document.querySelectorAll('script[src*="mz_orbit_loader.js"]');
        var src = scripts.length ? scripts[scripts.length - 1].getAttribute('src') : 'assets/mz_orbit_loader.js';
        return String(src || '').replace('mz_orbit_loader.js', 'mz_orbit_loader.css');
    }

    function overlay() {
        return hostDocument().getElementById(OVERLAY_ID);
    }

    function ensureHostStyles(doc, done) {
        if (doc === document || doc.getElementById(STYLE_ID)) {
            done();
            return;
        }
        var link = doc.createElement('link');
        link.id = STYLE_ID;
        link.rel = 'stylesheet';
        link.href = loaderCssHref();
        link.onload = function () { done(); };
        link.onerror = function () { done(); };
        doc.head.appendChild(link);
    }

    function ensureOverlay() {
        var doc = hostDocument();
        var el = doc.getElementById(OVERLAY_ID);
        if (el) {
            return el;
        }
        el = doc.createElement('div');
        el.id = OVERLAY_ID;
        el.className = 'mz-orbit-loader-overlay';
        el.setAttribute('role', 'status');
        el.setAttribute('aria-live', 'polite');
        el.setAttribute('aria-hidden', 'true');
        el.innerHTML = markup() + '<p class="mz-orbit-loader-overlay-text"></p>';
        el.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
        });
        doc.body.appendChild(el);
        return el;
    }

    function applyLoaderOptions(el, options) {
        var loader = el.querySelector('.mz-orbit-loader');
        var label = el.querySelector('.mz-orbit-loader-overlay-text');
        if (loader) {
            if (options.size) {
                loader.style.setProperty('--mz-orbit-loader-size', String(options.size));
            } else {
                loader.style.removeProperty('--mz-orbit-loader-size');
            }
            if (options.color) {
                loader.style.setProperty('--mz-orbit-loader-color', String(options.color));
            } else {
                loader.style.removeProperty('--mz-orbit-loader-color');
            }
        }
        if (label) {
            label.textContent = options.text ? String(options.text) : '';
            label.hidden = !options.text;
        }
    }

    function reveal(el) {
        el.setAttribute('aria-hidden', 'false');
        hostDocument().documentElement.classList.add('mz-orbit-loader-lock');
        hostWindow().requestAnimationFrame(function () {
            el.classList.add('is-visible');
        });
    }

    function show(options) {
        options = options || {};
        var token = ++showToken;
        var doc = hostDocument();
        if (hideTimer) {
            hostWindow().clearTimeout(hideTimer);
            hideTimer = null;
        }
        ensureHostStyles(doc, function () {
            if (token !== showToken) {
                return;
            }
            var el = ensureOverlay();
            applyLoaderOptions(el, options);
            reveal(el);
        });
    }

    function hide() {
        showToken += 1;
        var el = overlay();
        var doc = hostDocument();
        var win = hostWindow();
        if (!el) {
            doc.documentElement.classList.remove('mz-orbit-loader-lock');
            return;
        }
        el.classList.remove('is-visible');
        el.setAttribute('aria-hidden', 'true');
        if (hideTimer) {
            win.clearTimeout(hideTimer);
        }
        hideTimer = win.setTimeout(function () {
            hideTimer = null;
            if (!el.classList.contains('is-visible')) {
                doc.documentElement.classList.remove('mz-orbit-loader-lock');
            }
        }, 240);
    }

    window.addEventListener('pagehide', function () {
        var el = overlay();
        if (el && el.parentNode) {
            el.parentNode.removeChild(el);
        }
        hostDocument().documentElement.classList.remove('mz-orbit-loader-lock');
    });

    window.MzOrbitLoader = {
        markup: markup,
        show: show,
        hide: hide
    };
})(window, document);
