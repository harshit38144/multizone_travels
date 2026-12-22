/**
 * Multizone admin — browser-style multi-tab workspace
 */
;(function (window, document, $) {
  'use strict'

  var STORAGE_KEY = 'mz.admin.tabs.v1'
  var MAX_TABS = 20

  var state = {
    tabs: [],
    activeId: null,
    mru: []
  }

  var els = {
    list: null,
    panes: null,
    scrollLeft: null,
    scrollRight: null
  }

  var cfg = {
    adminRoot: '/admin',
    dashboardUrl: 'dashboard.php',
    dashboardTitle: 'Dashboard',
    initialOpen: '',
    sessionKey: '',
    freshLogin: false
  }

  function normalizeAdminRoot (root) {
    // '' = admin is site document root (admin subdomain). Never coerce to '/admin'.
    if (root === '' || root === '/') return ''
    if (root == null) return '/admin'
    var s = String(root).replace(/\/$/, '')
    return s === '' ? '' : s
  }

  function shellAppUrl (openPath) {
    var url = (cfg.adminRoot ? cfg.adminRoot : '') + '/app.php'
    if (openPath) {
      url += '?open=' + encodeURIComponent(openPath)
    }
    return url
  }

  function extendCfg () {
    var t = window.MZ_TABS || {}
    if (typeof t.adminRoot === 'string') cfg.adminRoot = normalizeAdminRoot(t.adminRoot)
    if (t.dashboardUrl) cfg.dashboardUrl = t.dashboardUrl
    if (t.dashboardTitle) cfg.dashboardTitle = t.dashboardTitle
    if (typeof t.initialOpen === 'string') cfg.initialOpen = t.initialOpen
    if (typeof t.sessionKey === 'string') cfg.sessionKey = t.sessionKey
    if (t.freshLogin === true) cfg.freshLogin = true
  }

  function normalizePath (href) {
    if (!href || href === '#' || href.indexOf('javascript:') === 0) return null

    var a = document.createElement('a')
    a.href = href
    var path = a.pathname || ''
    var search = a.search || ''
    var hash = a.hash || ''

    // Ignore external / public site / logout / login
    if (a.target === '_blank') return null

    var root = cfg.adminRoot
    if (path.indexOf(root) !== 0 && path.indexOf('/admin') === -1) {
      // Relative resolution may already be under admin via <base>
      // Keep if it looks like an admin php page
    }

    // Strip admin root to get relative key
    var rel = path
    if (root && rel.indexOf(root) === 0) {
      rel = rel.slice(root.length)
    }
    rel = rel.replace(/^\/+/, '')

    // Non-admin destinations
    if (!rel || /\.\.\//.test(rel)) {
      // ../index.php (view website) — leave alone
      if (/index\.php$/i.test(path) && path.indexOf(root) !== 0) return null
    }

    if (!/\.php$/i.test(rel.split('?')[0])) {
      // Allow paths that ended up absolute
      if (!/\.php$/i.test(path)) return null
      rel = path.replace(/^\/+/, '')
      if (root && ('/' + rel).indexOf(root) === 0) {
        rel = ('/' + rel).slice(root.length).replace(/^\/+/, '')
      }
    }

    // Exclude auth / shell / ajax / assets
    var file = rel.split('?')[0].split('/').pop().toLowerCase()
    var skipFiles = {
      'index.php': 1,
      'logout.php': 1,
      'app.php': 1,
      'connection.php': 1,
      'bootstrap.php': 1
    }
    if (skipFiles[file]) return null
    if (/\/ajax\//i.test('/' + rel)) return null
    if (/^ajax\//i.test(rel)) return null

    // Drop mz_embed from identity key (same page with/without embed = same tab)
    var cleanSearch = search
    if (cleanSearch) {
      var params = cleanSearch.replace(/^\?/, '').split('&').filter(function (p) {
        return p && p.indexOf('mz_embed=') !== 0
      })
      cleanSearch = params.length ? ('?' + params.join('&')) : ''
    }

    return canonicalizeTabPath(rel + cleanSearch + hash)
  }

  /**
   * Map removed/legacy routes onto their replacement page so the tab bar
   * does not open two tabs for the same screen (e.g. city_master → hotel_master).
   */
  function canonicalizeTabPath (path) {
    if (!path) return path
    var hash = ''
    var hashIdx = path.indexOf('#')
    if (hashIdx >= 0) {
      hash = path.slice(hashIdx)
      path = path.slice(0, hashIdx)
    }
    var qIdx = path.indexOf('?')
    var file = (qIdx === -1 ? path : path.slice(0, qIdx)).replace(/^\/+/, '').toLowerCase()
    var aliases = {
      'crm/city_master.php': 'crm/hotel_master.php',
      'crm/city_create.php': 'crm/hotel_master.php',
      'credit_cards/bills.php': 'credit_cards/bill_entry.php',
      'credit_cards/payments.php': 'credit_cards/payment_entry.php'
    }
    if (aliases[file]) {
      if (file.indexOf('credit_cards/') === 0) {
        var aliasQuery = qIdx === -1 ? '' : path.slice(qIdx)
        return aliases[file] + aliasQuery + hash
      }
      return aliases[file] + hash
    }
    return path + hash
  }

  function pathFileKey (path) {
    return String(path || '').split('#')[0].split('?')[0].replace(/^\/+/, '').toLowerCase()
  }

  function sameTabPage (a, b) {
    return pathFileKey(a) === pathFileKey(b)
  }

  /** Pages that may have multiple tabs (keyed by quotation/lead id). */
  function isMultiInstancePage (file) {
    return pathFileKey(file) === 'crm/quotation_generator.php'
  }

  function parseQueryParams (path) {
    var clean = String(path || '').split('#')[0]
    var qi = clean.indexOf('?')
    var out = {}
    if (qi < 0) return out
    clean.slice(qi + 1).split('&').forEach(function (pair) {
      if (!pair) return
      var parts = pair.split('=')
      var k = decodeURIComponent((parts[0] || '').replace(/\+/g, ' '))
      var v = decodeURIComponent((parts.slice(1).join('=') || '').replace(/\+/g, ' '))
      if (k) out[k] = v
    })
    return out
  }

  /**
   * Tab identity:
   * - Most admin pages → one tab per PHP file (Leads, Bookings, …).
   * - quotation_generator.php → one tab per quotation id (or lead_id / blank create).
   */
  var CREDIT_CARD_TAB_ID = 'credit_cards_module'
  var CREDIT_CARD_TAB_TITLE = 'Credit Card'

  function isCreditCardModulePath (path) {
    return /^credit_cards\/[^/]+\.php$/i.test(pathFileKey(path))
  }

  function creditCardTabId (id) {
    var value = String(id || '')
    if (value === CREDIT_CARD_TAB_ID || value.indexOf('credit_cards/') === 0) {
      return CREDIT_CARD_TAB_ID
    }
    return value
  }

  function tabIdentityKey (path) {
    var clean = String(path || '').split('#')[0]
    var file = pathFileKey(clean)
    if (!file) return clean
    if (isCreditCardModulePath(file)) {
      return CREDIT_CARD_TAB_ID
    }
    if (!isMultiInstancePage(file)) {
      return file
    }
    var params = parseQueryParams(clean)
    if (params.id) return file + '?id=' + String(params.id)
    if (params.lead_id) return file + '?lead_id=' + String(params.lead_id)
    return file + '?new=1'
  }

  function tabIdFromPath (path) {
    return tabIdentityKey(path)
  }

  function isCreditCardFilterPage (file) {
    return /^credit_cards\//.test(pathFileKey(file))
  }

  function canonicalPathForTab (path) {
    var clean = String(path || '').split('#')[0]
    var file = pathFileKey(clean)
    if (isMultiInstancePage(file)) {
      return clean
    }
    // Keep credit-card query filters so dashboard KPI links open the matching page state.
    if (isCreditCardFilterPage(file) && clean.indexOf('?') >= 0) {
      return clean
    }
    return file
  }

  /** Prefer matching an open Edit Quotation tab by quotation id (path or live iframe). */
  function findQuotationTabById (quotationId) {
    if (!quotationId) return null
    var want = String(quotationId)
    for (var i = 0; i < state.tabs.length; i++) {
      var t = state.tabs[i]
      if (!isMultiInstancePage(t.path)) continue
      var tp = parseQueryParams(t.path)
      if (tp.id && String(tp.id) === want) return t
      var pane = findPaneEl(t.id)
      var iframe = pane && pane.querySelector('iframe.mz-tab-frame')
      var framePath = iframe ? readFramePath(iframe) : null
      if (framePath && isMultiInstancePage(framePath)) {
        var fp = parseQueryParams(framePath)
        if (fp.id && String(fp.id) === want) return t
      }
    }
    return null
  }

  function findExistingTabForPath (norm) {
    var id = tabIdFromPath(norm)
    var existing = findTab(id)
    if (existing) return existing
    if (!isMultiInstancePage(norm)) return null
    var params = parseQueryParams(norm)
    if (params.id) return findQuotationTabById(params.id)
    return null
  }

  function titleFromLink ($link, path) {
    var text = ''
    var $p = $link.children('p').first()
    if ($p.length) {
      text = $p.clone().children().remove().end().text()
    }
    if (!text) text = $link.text()
    text = String(text || '').replace(/\s+/g, ' ').trim()
    if (text) return text

    var file = (path || '').split('?')[0].split('/').pop() || 'Page'
    return file.replace(/\.php$/i, '').replace(/[-_]/g, ' ').replace(/\b\w/g, function (c) {
      return c.toUpperCase()
    })
  }

  function toAbsoluteUrl (path) {
    var clean = String(path || '').replace(/^\/+/, '')
    if (!cfg.adminRoot) return '/' + clean
    return cfg.adminRoot + '/' + clean
  }

  /** Frame URL relative to app.php (admin root) so query params are never dropped. */
  function toFrameSrc (path) {
    var clean = String(path || '').replace(/^\/+/, '')
    // Drop a mistaken leading "admin/" when the vhost docroot is already admin/
    if (!cfg.adminRoot && /^admin\//i.test(clean)) {
      clean = clean.replace(/^admin\//i, '')
    }
    var qIndex = clean.indexOf('?')
    var file = qIndex === -1 ? clean : clean.slice(0, qIndex)
    var search = qIndex === -1 ? '' : clean.slice(qIndex + 1)
    var params = search ? search.split('&').filter(Boolean) : []
    params = params.filter(function (p) { return p.indexOf('mz_embed=') !== 0 })
    params.push('mz_embed=1')
    return file + '?' + params.join('&')
  }

  function withEmbed (url) {
    var path = String(url || '').replace(/^https?:\/\/[^/]+/i, '')
    if (cfg.adminRoot && path.indexOf(cfg.adminRoot + '/') === 0) {
      path = path.slice(cfg.adminRoot.length + 1)
    } else {
      path = path.replace(/^\//, '')
    }
    return toFrameSrc(path)
  }

  function clearPersistedTabs () {
    try {
      sessionStorage.removeItem(STORAGE_KEY)
    } catch (e) {}
  }

  function persist () {
    try {
      var payload = {
        sessionKey: cfg.sessionKey || '',
        tabs: state.tabs.map(function (t) {
          return { id: t.id, path: t.path, title: t.title, pinned: !!t.pinned }
        }),
        activeId: state.activeId,
        mru: state.mru.slice(0, MAX_TABS)
      }
      sessionStorage.setItem(STORAGE_KEY, JSON.stringify(payload))
    } catch (e) {}
  }

  function restore () {
    try {
      var raw = sessionStorage.getItem(STORAGE_KEY)
      if (!raw) return null
      var data = JSON.parse(raw)
      // New login / different PHP session → never restore previous workspace tabs
      if (cfg.sessionKey) {
        if (!data || !data.sessionKey || String(data.sessionKey) !== String(cfg.sessionKey)) {
          clearPersistedTabs()
          return null
        }
      }
      return data
    } catch (e) {
      return null
    }
  }

  function touchMru (id) {
    state.mru = state.mru.filter(function (x) { return x !== id })
    state.mru.unshift(id)
  }

  function findTab (id) {
    for (var i = 0; i < state.tabs.length; i++) {
      if (state.tabs[i].id === id) return state.tabs[i]
    }
    return null
  }

  function renderTabButton (tab) {
    var btn = document.createElement('div')
    btn.className = 'mz-tab' + (tab.id === state.activeId ? ' is-active' : '') + (tab.pinned ? ' is-pinned' : '')
    btn.setAttribute('role', 'tab')
    btn.setAttribute('data-tab-id', tab.id)
    btn.setAttribute('aria-selected', tab.id === state.activeId ? 'true' : 'false')
    btn.title = tab.title

    var title = document.createElement('span')
    title.className = 'mz-tab-title'
    title.textContent = tab.title
    btn.appendChild(title)

    var actions = document.createElement('span')
    actions.className = 'mz-tab-actions'

    var refresh = document.createElement('button')
    refresh.type = 'button'
    refresh.className = 'mz-tab-refresh'
    refresh.setAttribute('aria-label', 'Refresh ' + tab.title)
    refresh.title = 'Refresh'
    refresh.innerHTML = '<i class="fas fa-sync-alt" aria-hidden="true"></i>'
    refresh.addEventListener('click', function (e) {
      e.preventDefault()
      e.stopPropagation()
      refresh.blur()
      refreshTab(tab.id, refresh)
    })
    actions.appendChild(refresh)

    if (!tab.pinned) {
      var close = document.createElement('button')
      close.type = 'button'
      close.className = 'mz-tab-close'
      close.setAttribute('aria-label', 'Close ' + tab.title)
      close.title = 'Close'
      close.innerHTML = '&times;'
      close.addEventListener('click', function (e) {
        e.preventDefault()
        e.stopPropagation()
        closeTab(tab.id)
      })
      actions.appendChild(close)
    }

    btn.appendChild(actions)

    btn.addEventListener('click', function (e) {
      if ($(e.target).closest('.mz-tab-close, .mz-tab-refresh').length) return
      activateTab(tab.id, { pushHistory: true })
    })

    btn.addEventListener('auxclick', function (e) {
      // Middle-click close
      if (e.button === 1 && !tab.pinned) {
        e.preventDefault()
        closeTab(tab.id)
      }
    })

    return btn
  }

  /** Reload only this tab's iframe; keep other tabs untouched. */
  function refreshTab (tabId, refreshBtn) {
    var tab = findTab(tabId)
    if (!tab) return
    var pane = findPaneEl(tabId)
    if (!pane) return
    var iframe = pane.querySelector('iframe.mz-tab-frame')
    if (!iframe) return

    var framePath = readFramePath(iframe)
    if (framePath) {
      if (tab.id === CREDIT_CARD_TAB_ID && isCreditCardModulePath(framePath)) {
        framePath = canonicalPathForTab(framePath)
        tab.title = CREDIT_CARD_TAB_TITLE
      }
      if (framePath !== tab.path) {
        tab.path = framePath
        persist()
      }
    }

    if (refreshBtn) {
      refreshBtn.classList.add('is-spinning')
      var clearSpin = function () {
        refreshBtn.classList.remove('is-spinning')
        iframe.removeEventListener('load', clearSpin)
      }
      iframe.addEventListener('load', clearSpin)
      setTimeout(clearSpin, 4000)
    }

    try {
      if (iframe.contentWindow && iframe.contentWindow.location &&
          String(iframe.contentWindow.location.href || '').indexOf('about:') !== 0) {
        iframe.contentWindow.location.reload()
        return
      }
    } catch (e) { /* fall through */ }

    iframe.src = toFrameSrc(tab.path)
  }

  function findPaneEl (tabId) {
    if (!els.panes) return null
    var panes = els.panes.querySelectorAll('.mz-tab-pane')
    for (var i = 0; i < panes.length; i++) {
      if (panes[i].getAttribute('data-tab-id') === tabId) return panes[i]
    }
    return null
  }

  function findTabButtonEl (tabId) {
    if (!els.list) return null
    var buttons = els.list.querySelectorAll('.mz-tab')
    for (var i = 0; i < buttons.length; i++) {
      if (buttons[i].getAttribute('data-tab-id') === tabId) return buttons[i]
    }
    return null
  }

  /** Relative admin path currently loaded in a tab iframe (or null). */
  function readFramePath (iframe) {
    try {
      var win = iframe && iframe.contentWindow
      if (!win) return null
      var loc = win.location
      if (!loc || !loc.pathname) return null
      var abs = loc.pathname + (loc.search || '') + (loc.hash || '')
      return normalizePath(abs) || normalizePath(toAbsoluteUrl(abs.replace(/^\//, '')))
    } catch (e) {
      return null
    }
  }

  function ensurePane (tab) {
    var existing = findPaneEl(tab.id)
    if (existing) return existing

    var pane = document.createElement('div')
    pane.className = 'mz-tab-pane'
    pane.setAttribute('data-tab-id', tab.id)

    var iframe = document.createElement('iframe')
    iframe.className = 'mz-tab-frame'
    iframe.title = tab.title
    iframe.setAttribute('data-tab-id', tab.id)
    iframe.src = toFrameSrc(tab.path)
    iframe.addEventListener('load', function () {
      onTabFrameLoad(tab, iframe)
    })

    pane.appendChild(iframe)
    els.panes.appendChild(pane)
    return pane
  }

  /**
   * If the iframe navigated to a different admin page (e.g. Leads → Edit Quotation
   * via a plain <a>), open that page in its own tab and restore this tab's URL.
   * Prevents "Edit Quotation" tab titles that still point at leads.php.
   */
  function onTabFrameLoad (tab, iframe) {
    if (iframe.getAttribute('data-mz-restoring') === '1') {
      iframe.removeAttribute('data-mz-restoring')
      syncTabTitleFromFrame(tab, iframe)
      return
    }

    var framePath = readFramePath(iframe)
    if (framePath && tab.id === CREDIT_CARD_TAB_ID && isCreditCardModulePath(framePath)) {
      var modulePath = canonicalPathForTab(framePath)
      if (modulePath && modulePath !== tab.path) {
        tab.path = modulePath
        persist()
        if (state.activeId === tab.id) replaceHistory(tab)
      }
      tab.title = CREDIT_CARD_TAB_TITLE
      var moduleBtn = findTabButtonEl(tab.id)
      var moduleTitle = moduleBtn && moduleBtn.querySelector('.mz-tab-title')
      if (moduleTitle) moduleTitle.textContent = CREDIT_CARD_TAB_TITLE
      if (state.activeId === tab.id) {
        document.title = CREDIT_CARD_TAB_TITLE + ' — Multizone Travels'
      }
      return
    }
    if (framePath && !sameTabPage(framePath, tab.path)) {
      var frameTitle = ''
      try {
        var doc = iframe.contentDocument || (iframe.contentWindow && iframe.contentWindow.document)
        if (doc && doc.title) {
          frameTitle = String(doc.title).split('|')[0].split('—')[0].split(' - ')[0].trim()
        }
      } catch (eTitle) {}
      openTab(framePath, frameTitle || titleFromPath(framePath), { pushHistory: true })
      iframe.setAttribute('data-mz-restoring', '1')
      iframe.src = toFrameSrc(tab.path)
      return
    }

    syncTabTitleFromFrame(tab, iframe)
  }

  function syncTabTitleFromFrame (tab, iframe) {
    if (tab.pinned) return
    if (tab.id === CREDIT_CARD_TAB_ID) {
      tab.title = CREDIT_CARD_TAB_TITLE
      var creditBtn = findTabButtonEl(tab.id)
      var creditTitle = creditBtn && creditBtn.querySelector('.mz-tab-title')
      if (creditTitle) creditTitle.textContent = CREDIT_CARD_TAB_TITLE
      if (state.activeId === tab.id) {
        document.title = CREDIT_CARD_TAB_TITLE + ' — Multizone Travels'
      }
      return
    }
    try {
      // Only rename when the iframe is still on this tab's page (same PHP file)
      var framePath = readFramePath(iframe)
      if (framePath && !sameTabPage(framePath, tab.path)) return

      // Keep Edit Quotation path in sync when a draft gains a quotation id
      if (framePath && isMultiInstancePage(framePath)) {
        var fp = parseQueryParams(framePath)
        var tp = parseQueryParams(tab.path)
        if (fp.id && String(fp.id) !== String(tp.id || '')) {
          tab.path = framePath
          persist()
        }
      }

      var doc = iframe.contentDocument || (iframe.contentWindow && iframe.contentWindow.document)
      if (!doc || !doc.title) return
      var pageTitle = String(doc.title).split('|')[0].split('—')[0].split(' - ')[0].trim()
      if (!pageTitle || pageTitle === tab.title) return
      // Ignore overly long or generic titles
      if (pageTitle.length > 48) pageTitle = pageTitle.slice(0, 45) + '…'
      tab.title = pageTitle
      var btn = findTabButtonEl(tab.id)
      var titleEl = btn && btn.querySelector('.mz-tab-title')
      if (titleEl) titleEl.textContent = pageTitle
      if (state.activeId === tab.id) {
        document.title = pageTitle + ' — Multizone Travels'
      }
      persist()
    } catch (e) {}
  }

  /** Keep iframe on the tab's registered page when activating. */
  function ensureFrameMatchesTab (tab) {
    var pane = findPaneEl(tab.id)
    if (!pane) return
    var iframe = pane.querySelector('iframe.mz-tab-frame')
    if (!iframe) return
    var framePath = readFramePath(iframe)
    if (!framePath) return
    if (sameTabPage(framePath, tab.path)) return
    iframe.setAttribute('data-mz-restoring', '1')
    iframe.src = toFrameSrc(tab.path)
  }

  function cssEscape (value) {
    if (window.CSS && CSS.escape) return CSS.escape(value)
    return String(value).replace(/"/g, '\\"')
  }

  function renderAll () {
    if (!els.list || !els.panes) return
    els.list.innerHTML = ''
    state.tabs.forEach(function (tab) {
      els.list.appendChild(renderTabButton(tab))
      ensurePane(tab)
    })

    // Remove panes for closed tabs
    Array.prototype.slice.call(els.panes.querySelectorAll('.mz-tab-pane')).forEach(function (pane) {
      var id = pane.getAttribute('data-tab-id')
      if (!findTab(id)) pane.parentNode.removeChild(pane)
    })

    Array.prototype.slice.call(els.panes.querySelectorAll('.mz-tab-pane')).forEach(function (pane) {
      var id = pane.getAttribute('data-tab-id')
      if (id === state.activeId) {
        pane.classList.add('is-active')
      } else {
        pane.classList.remove('is-active')
      }
    })

    updateSidebarActive()
    updateScrollButtons()
    persist()
  }

  function updateScrollButtons () {
    if (!els.list || !els.scrollLeft || !els.scrollRight) return
    var el = els.list
    var overflow = el.scrollWidth > el.clientWidth + 2
    els.scrollLeft.hidden = !overflow
    els.scrollRight.hidden = !overflow
  }

  function scrollTabs (dir) {
    if (!els.list) return
    els.list.scrollBy({ left: dir * 160, behavior: 'smooth' })
  }

  function pathsMatchSidebar (activePath, linkPath) {
    if (!activePath || !linkPath) return false
    if (linkPath === activePath) return true
    // Credit Card module pages all live under one sidebar item that opens the dashboard.
    if (linkPath === 'credit_cards/dashboard.php' && /^credit_cards\//.test(activePath)) return true
    // Allow query/hash variants and nested paths, but require a boundary so
    // e.g. crm/bookings.php does not match unrelated crm/* pages.
    return activePath.indexOf(linkPath + '/') === 0 || activePath.indexOf(linkPath + '?') === 0
  }

  function syncSidebarTreeForActiveLeaves () {
    var $activeLeaves = $('.nav-sidebar .nav-link.active').filter(function () {
      return !$(this).parent('li').hasClass('has-treeview')
    })
    var $keepOpen = $()
    $activeLeaves.each(function () {
      $keepOpen = $keepOpen.add($(this).parents('.nav-item.has-treeview'))
    })

    $('.nav-sidebar .nav-item.has-treeview').each(function () {
      var $li = $(this)
      var shouldOpen = $keepOpen.filter(this).length > 0
      $li.toggleClass('menu-open', shouldOpen)
      var panel = $li.children('.nav-treeview').get(0)
      if (!panel) return
      if (shouldOpen) {
        panel.style.display = 'block'
        panel.style.height = 'auto'
        panel.style.overflow = 'visible'
      } else {
        panel.style.display = 'none'
        panel.style.removeProperty('height')
        panel.style.removeProperty('overflow')
      }
    })

    if (window.MZSidebarTree && typeof window.MZSidebarTree.fixOpenTreeviewLayout === 'function') {
      window.MZSidebarTree.fixOpenTreeviewLayout()
    }
  }

  function updateSidebarActive () {
    var active = findTab(state.activeId)
    var activePath = active ? active.path.split('?')[0] : ''

    $('.nav-sidebar .nav-link').each(function () {
      var $link = $(this)
      var $li = $link.parent('li')
      if ($li.hasClass('has-treeview')) return

      var href = $link.attr('href')
      var path = normalizePath(href)
      if (!path) return

      var linkPath = path.split('?')[0]
      var isActive = pathsMatchSidebar(activePath, linkPath)
      $link.toggleClass('active', !!isActive)
    })

    // Only keep ancestors of the active leaf open (closes leftover Bookings, etc.).
    syncSidebarTreeForActiveLeaves()
  }

  function openTab (path, title, options) {
    options = options || {}
    var requested = normalizePath(path) || normalizePath(toAbsoluteUrl(path))
    if (!requested) return null

    var norm = canonicalPathForTab(requested)
    var id = tabIdFromPath(norm)
    var existing = findExistingTabForPath(norm)
    if (existing) {
      if (existing.id === CREDIT_CARD_TAB_ID) {
        existing.title = CREDIT_CARD_TAB_TITLE
        if (options.creditCardNavigate && existing.path !== norm) {
          existing.path = norm
          var creditPane = findPaneEl(existing.id)
          var creditFrame = creditPane && creditPane.querySelector('iframe.mz-tab-frame')
          if (creditFrame) {
            creditFrame.setAttribute('data-mz-restoring', '1')
            creditFrame.src = toFrameSrc(existing.path)
          }
        }
        activateTab(existing.id, {
          pushHistory: options.pushHistory !== false,
          skipFrameSync: true
        })
        return existing
      }
      if (title && !existing.pinned) existing.title = title
      // Prefer a concrete quotation id path when reopening / after save
      if (isMultiInstancePage(norm)) {
        var nextParams = parseQueryParams(norm)
        var curParams = parseQueryParams(existing.path)
        if (nextParams.id && (!curParams.id || String(curParams.id) !== String(nextParams.id))) {
          existing.path = norm
        } else if (norm !== existing.path && nextParams.id) {
          existing.path = norm
        }
      } else if (isCreditCardFilterPage(requested) && existing.path !== norm) {
        existing.path = norm
        var pane = findPaneEl(existing.id)
        var iframe = pane && pane.querySelector('iframe.mz-tab-frame')
        if (iframe) {
          iframe.setAttribute('data-mz-restoring', '1')
          iframe.src = toFrameSrc(existing.path)
        }
      }
      // Re-activate only — do not reload the iframe unless a filtered credit-card URL changed
      activateTab(existing.id, {
        pushHistory: options.pushHistory !== false,
        skipFrameSync: true
      })
      return existing
    }

    if (state.tabs.length >= MAX_TABS) {
      // Close oldest non-pinned non-active
      for (var i = state.mru.length - 1; i >= 0; i--) {
        var cand = findTab(state.mru[i])
        if (cand && !cand.pinned && cand.id !== state.activeId) {
          closeTab(cand.id, { skipActivate: true })
          break
        }
      }
    }

    var tab = {
      id: id,
      path: norm,
      title: id === CREDIT_CARD_TAB_ID ? CREDIT_CARD_TAB_TITLE : (title || titleFromPath(norm)),
      pinned: !!options.pinned
    }
    state.tabs.push(tab)
    activateTab(id, { pushHistory: options.pushHistory !== false, skipRender: false })
    return tab
  }

  function titleFromPath (path) {
    var file = (path || '').split('?')[0].split('/').pop() || 'Page'
    return file.replace(/\.php$/i, '').replace(/[-_]/g, ' ').replace(/\b\w/g, function (c) {
      return c.toUpperCase()
    })
  }

  function activateTab (id, options) {
    options = options || {}
    var tab = findTab(id)
    if (!tab) return

    state.activeId = id
    touchMru(id)
    ensurePane(tab)
    if (!options.skipFrameSync) {
      ensureFrameMatchesTab(tab)
    }
    renderAll()

    // Scroll active tab into view
    var btn = findTabButtonEl(id)
    if (btn && btn.scrollIntoView) {
      btn.scrollIntoView({ inline: 'nearest', block: 'nearest', behavior: 'smooth' })
    }

    if (options.pushHistory !== false) {
      pushHistory(tab)
    }

    document.title = tab.title + ' — Multizone Travels'
  }

  function closeTab (id, options) {
    options = options || {}
    var tab = findTab(id)
    if (!tab || tab.pinned) return

    var idx = state.tabs.indexOf(tab)
    state.tabs.splice(idx, 1)
    state.mru = state.mru.filter(function (x) { return x !== id })

    var pane = findPaneEl(id)
    if (pane && pane.parentNode) pane.parentNode.removeChild(pane)

    if (state.activeId === id && !options.skipActivate) {
      var nextId = state.mru[0] || (state.tabs[0] && state.tabs[0].id)
      if (nextId) {
        activateTab(nextId, { pushHistory: true })
        return
      }
    }

    renderAll()
  }

  function pushHistory (tab) {
    try {
      var open = (tab && tab.path && tab.path.split('?')[0] !== cfg.dashboardUrl) ? tab.path : ''
      window.history.pushState({ mzTabId: tab.id }, tab.title, shellAppUrl(open))
    } catch (e) {}
  }

  function replaceHistory (tab) {
    try {
      var open = (tab && tab.path && tab.path.split('?')[0] !== cfg.dashboardUrl) ? tab.path : ''
      window.history.replaceState({ mzTabId: tab.id }, tab.title, shellAppUrl(open))
    } catch (e) {}
  }

  function isTabbableAdminLink (el) {
    var $link = $(el)
    if (!$link.length) return false
    if ($link.attr('target') === '_blank') return false
    if ($link.data('mzNoTab')) return false
    if ($link.closest('.main-sidebar, .mz-topbar, .mz-tab-bar').length === 0 &&
        !$link.hasClass('mz-topbar-brand') &&
        !$link.hasClass('mz-topbar-link')) {
      // Only intercept shell chrome links, not random content (shell has no content links)
    }

    var href = $link.attr('href')
    if (!href || href === '#') return false

    var $li = $link.parent('li')
    if ($li.hasClass('has-treeview')) return false

    return !!normalizePath(href)
  }

  function onShellLinkClick (e) {
    var $link = $(e.currentTarget)
    if ($link.attr('target') === '_blank') return
    if ($link.data('mzNoTab')) return

    var href = $link.attr('href')
    if (!href || href === '#') return

    // Treeview parents
    if ($link.parent('li').hasClass('has-treeview')) return

    var path = normalizePath(href)
    if (!path) return

    e.preventDefault()
    e.stopPropagation()

    var title = titleFromLink($link, path)
    openTab(path, title, { pushHistory: true })
  }

  function bindShellNavigation () {
    // Sidebar leaf links
    $(document).on('click.mzTabs', '.nav-sidebar .nav-link', function (e) {
      var $li = $(this).parent('li')
      if ($li.hasClass('has-treeview')) return
      onShellLinkClick(e)
    })

    // Brand / home / profile / settings in topbar (same-window admin pages)
    $(document).on('click.mzTabs', '.mz-topbar-brand, .mz-topbar-link, .mz-brand-link, .main-header .dropdown-item', function (e) {
      var href = $(this).attr('href')
      if (!href || href === '#' || $(this).attr('target') === '_blank') return
      if (/logout\.php/i.test(href)) return
      if (!normalizePath(href)) return
      onShellLinkClick(e)
    })

    // Logout: wipe workspace tabs before the session ends
    $(document).on('click.mzTabsLogout', 'a[href*="logout.php"]', function () {
      clearPersistedTabs()
      state.tabs = []
      state.activeId = null
      state.mru = []
    })
  }

  function bootstrapTabs () {
    // Fresh login always starts Dashboard-only (ignore any leftover storage)
    if (cfg.freshLogin) {
      clearPersistedTabs()
    }
    var saved = cfg.freshLogin ? null : restore()
    var openParam = cfg.initialOpen ? normalizePath(toAbsoluteUrl(cfg.initialOpen)) || normalizePath(cfg.initialOpen) : ''
    if (openParam) openParam = canonicalPathForTab(openParam)

    // Always ensure Dashboard pinned first
    openTab(cfg.dashboardUrl, cfg.dashboardTitle, { pinned: true, pushHistory: false })

    if (saved && Array.isArray(saved.tabs)) {
      saved.tabs.forEach(function (t) {
        if (!t || !t.path) return
        var path = canonicalizeTabPath(normalizePath(t.path) || t.path)
        if (!path) return
        path = canonicalPathForTab(path)
        var id = tabIdFromPath(path)
        if (findTab(id)) {
          var ex = findTab(id)
          if (id === CREDIT_CARD_TAB_ID) {
            ex.title = CREDIT_CARD_TAB_TITLE
            if (saved.activeId && creditCardTabId(saved.activeId) === CREDIT_CARD_TAB_ID &&
                creditCardTabId(t.id || path) === CREDIT_CARD_TAB_ID &&
                String(t.id || '') === String(saved.activeId) &&
                ex.path !== path) {
              ex.path = path
              var restoredPane = findPaneEl(ex.id)
              var restoredFrame = restoredPane && restoredPane.querySelector('iframe.mz-tab-frame')
              if (restoredFrame) {
                restoredFrame.setAttribute('data-mz-restoring', '1')
                restoredFrame.src = toFrameSrc(ex.path)
              }
            }
            return
          }
          // Prefer Hotels title over legacy "City Master" / "Hotel Master" duplicates
          if (t.title && t.title !== 'City Master' && t.title !== 'Cities') {
            ex.title = t.title
          } else if (id.indexOf('hotel_master.php') !== -1) {
            ex.title = 'Hotel Master'
          }
          return
        }
        if (t.pinned) return // dashboard already added
        var title = t.title
        if (id === CREDIT_CARD_TAB_ID) {
          title = CREDIT_CARD_TAB_TITLE
        }
        if (title === 'City Master' || title === 'Cities') {
          title = titleFromPath(path)
        }
        // Repair tabs renamed by in-iframe navigation (e.g. Leads titled "Edit Quotation")
        if (/leads\.php$/i.test(pathFileKey(path)) && /quotation/i.test(String(title || ''))) {
          title = 'Leads'
        }
        if (/quotation_generator\.php$/i.test(pathFileKey(path)) && (!title || /leads/i.test(title))) {
          title = titleFromPath(path) === 'Quotation Generator' ? 'Edit Quotation' : titleFromPath(path)
        }
        openTab(path, title || titleFromPath(path), { pushHistory: false })
      })
      if (saved.mru && Array.isArray(saved.mru)) {
        state.mru = saved.mru
          .map(function (id) { return creditCardTabId(tabIdFromPath(canonicalizeTabPath(id) || id) || id) })
          .filter(function (id) { return !!findTab(id) })
        // de-dupe MRU
        state.mru = state.mru.filter(function (id, idx, arr) {
          return arr.indexOf(id) === idx
        })
      }
    }

    var activate = openParam || (saved && saved.activeId) || tabIdFromPath(cfg.dashboardUrl)
    if (saved && saved.activeId && !openParam) {
      activate = creditCardTabId(tabIdFromPath(canonicalizeTabPath(saved.activeId) || saved.activeId) || saved.activeId)
    }
    if (openParam) {
      var openTitle = titleFromPath(openParam)
      if (/quotation_generator\.php$/i.test(pathFileKey(openParam))) {
        openTitle = 'Edit Quotation'
      }
      if (isCreditCardModulePath(openParam)) {
        openTitle = CREDIT_CARD_TAB_TITLE
      }
      openTab(openParam, openTitle, { pushHistory: false, creditCardNavigate: true })
      activate = tabIdFromPath(openParam)
    }

    // After a fresh login, force Dashboard only (ignore ?open= leftovers)
    if (cfg.freshLogin) {
      activate = tabIdFromPath(cfg.dashboardUrl)
    }

    if (findTab(activate)) {
      activateTab(activate, { pushHistory: false, skipFrameSync: true })
      replaceHistory(findTab(activate))
    } else {
      activateTab(tabIdFromPath(cfg.dashboardUrl), { pushHistory: false, skipFrameSync: true })
      replaceHistory(findTab(state.activeId))
    }

    // Drop ?fresh=1 so a later refresh keeps in-session tabs
    if (cfg.freshLogin) {
      try {
        var cleanUrl = shellAppUrl('')
        window.history.replaceState(
          { mzTabId: tabIdFromPath(cfg.dashboardUrl) },
          cfg.dashboardTitle,
          cleanUrl
        )
      } catch (eFresh) {}
      cfg.freshLogin = false
      if (window.MZ_TABS) window.MZ_TABS.freshLogin = false
    }
  }

  function onPopState (e) {
    var params = new URLSearchParams(window.location.search)
    var open = params.get('open')
    var historyPath = open ? (normalizePath(toAbsoluteUrl(open)) || normalizePath(open) || open) : ''
    if (historyPath) historyPath = canonicalPathForTab(historyPath)

    // Credit Card pages share one tab, so browser history must reload that tab's iframe.
    if (historyPath && isCreditCardModulePath(historyPath)) {
      openTab(historyPath, CREDIT_CARD_TAB_TITLE, { pushHistory: false, creditCardNavigate: true })
      return
    }

    var id = e.state && e.state.mzTabId
    if (id) id = creditCardTabId(id)
    if (id && findTab(id)) {
      activateTab(id, { pushHistory: false })
      return
    }
    // Fallback: read ?open=
    if (historyPath) {
      openTab(historyPath, titleFromPath(historyPath), { pushHistory: false })
    }
  }

  function initShell () {
    extendCfg()
    // If history was previously rewritten to /admin/... on a subdomain where
    // admin is the docroot, fix the URL before relative iframe srcs resolve.
    if (!cfg.adminRoot) {
      try {
        var pathNow = window.location.pathname || ''
        if (/^\/admin(\/|$)/i.test(pathNow)) {
          var fixedPath = pathNow.replace(/^\/admin/i, '') || '/'
          window.history.replaceState(
            window.history.state,
            document.title,
            fixedPath + (window.location.search || '') + (window.location.hash || '')
          )
        }
      } catch (eFix) {}
    }
    els.list = document.getElementById('mzTabList')
    els.panes = document.getElementById('mzTabPanes')
    els.scrollLeft = document.getElementById('mzTabScrollLeft')
    els.scrollRight = document.getElementById('mzTabScrollRight')

    if (!els.list || !els.panes) return

    if (els.scrollLeft) {
      els.scrollLeft.addEventListener('click', function () { scrollTabs(-1) })
    }
    if (els.scrollRight) {
      els.scrollRight.addEventListener('click', function () { scrollTabs(1) })
    }
    if (els.list) {
      els.list.addEventListener('scroll', updateScrollButtons)
      window.addEventListener('resize', updateScrollButtons)
    }

    bindShellNavigation()
    window.addEventListener('popstate', onPopState)
    bootstrapTabs()

    // Messages from embed iframes (optional future: open tab requests)
    window.addEventListener('message', function (ev) {
      var data = ev.data
      if (!data || typeof data !== 'object') return

      if (data.type === 'mz-tabs-open') {
        if (data.path) {
          var openPath = normalizePath(data.path) || data.path
          if (isCreditCardModulePath(openPath)) {
            openTab(openPath, CREDIT_CARD_TAB_TITLE, { pushHistory: true, creditCardNavigate: true })
          } else {
            openTab(data.path, data.title || titleFromPath(data.path), { pushHistory: true })
          }
        }
        return
      }

      // Create Quotation → Edit Quotation after first successful publish.
      if (data.type === 'mz-tabs-set-path' && data.path) {
        retargetTabPathFromFrame(ev.source, data)
        return
      }

      // Relay lead-row refreshes + data-change notifications to every open tab pane.
      if ((data.type === 'mz-data-changed' || data.type === 'mz-leads-refresh-row') && els.panes) {
        Array.prototype.slice.call(els.panes.querySelectorAll('iframe.mz-tab-frame')).forEach(function (frame) {
          try {
            if (frame.contentWindow && frame.contentWindow !== ev.source) {
              frame.contentWindow.postMessage(data, '*')
            }
          } catch (e) {}
        })
      }
    })
  }

  /** Find the tab whose iframe contentWindow matches the postMessage source. */
  function findTabByFrameWindow (win) {
    if (!win || !els.panes) return null
    var panes = els.panes.querySelectorAll('.mz-tab-pane')
    for (var i = 0; i < panes.length; i++) {
      var pane = panes[i]
      var iframe = pane.querySelector('iframe.mz-tab-frame')
      if (!iframe) continue
      try {
        if (iframe.contentWindow === win) {
          return findTab(pane.getAttribute('data-tab-id'))
        }
      } catch (e) {}
    }
    return null
  }

  /**
   * Update a Create Quotation tab to Edit Quotation (?id=N) after publish,
   * including tab identity, title, and persisted path — without wiping the iframe.
   */
  function retargetTabPathFromFrame (sourceWin, data) {
    var norm = normalizePath(data.path) || normalizePath(toAbsoluteUrl(data.path))
    if (!norm) return

    var tab = findTabByFrameWindow(sourceWin)
    if (!tab && data.quotation_id) {
      tab = findQuotationTabById(data.quotation_id)
    }
    if (!tab && data.lead_id) {
      var leadKey = 'crm/quotation_generator.php?lead_id=' + String(data.lead_id)
      tab = findTab(leadKey)
      if (!tab) {
        for (var li = 0; li < state.tabs.length; li++) {
          var cand = state.tabs[li]
          if (!isMultiInstancePage(cand.path)) continue
          var p = parseQueryParams(cand.path)
          if (p.lead_id && String(p.lead_id) === String(data.lead_id) && !p.id) {
            tab = cand
            break
          }
        }
      }
    }
    if (!tab) return

    var oldId = tab.id
    var nextId = tabIdFromPath(norm)
    tab.path = canonicalPathForTab(norm)
    if (data.title) tab.title = String(data.title)

    if (nextId && nextId !== oldId) {
      tab.id = nextId
      if (state.activeId === oldId) state.activeId = nextId
      state.mru = state.mru.map(function (id) { return id === oldId ? nextId : id })
      var pane = findPaneEl(oldId)
      if (pane) {
        pane.setAttribute('data-tab-id', nextId)
        var iframe = pane.querySelector('iframe.mz-tab-frame')
        if (iframe) iframe.setAttribute('data-tab-id', nextId)
      }
      // Drop any duplicate Edit tab that already pointed at this quotation id.
      state.tabs = state.tabs.filter(function (t) {
        return t === tab || t.id !== nextId
      })
    }

    if (data.reload) {
      var paneReload = findPaneEl(tab.id)
      var iframeReload = paneReload && paneReload.querySelector('iframe.mz-tab-frame')
      if (iframeReload) {
        iframeReload.setAttribute('data-mz-restoring', '1')
        iframeReload.src = toFrameSrc(tab.path)
      }
    }

    persist()
    renderAll()
    if (state.activeId === tab.id) {
      replaceHistory(tab)
    }
  }

  /**
   * Top-level admin pages (not shell, not embed) → bounce into the tab workspace.
   */
  function maybeRedirectIntoShell () {
    if (window.top !== window.self) return
    if (document.documentElement.classList.contains('mz-embed')) return
    if (document.body && document.body.classList.contains('mz-tab-shell')) return

    var path = window.location.pathname || ''
    var root = (window.MZ_ADMIN && typeof window.MZ_ADMIN.adminRoot === 'string')
      ? window.MZ_ADMIN.adminRoot
      : cfg.adminRoot
    // Detect app.php / login / logout
    if (/\/app\.php$/i.test(path)) return
    if (/\/index\.php$/i.test(path)) return
    if (/\/logout\.php$/i.test(path)) return
    if (/\/ajax\//i.test(path)) return

    // Only redirect pages under admin root that look like app pages
    var adminRoot = normalizeAdminRoot(root)
    if (adminRoot && path.indexOf(adminRoot) !== 0) return

    var rel = (adminRoot ? path.slice(adminRoot.length) : path).replace(/^\/+/, '')
    if (!rel || !/\.php$/i.test(rel.split('?')[0])) return

    var open = rel + (window.location.search || '') + (window.location.hash || '')
    // Strip mz_embed if present
    open = open.replace(/([?&])mz_embed=1&?/, '$1').replace(/[?&]$/, '')

    window.location.replace(shellAppUrl(open))
  }

  // Public API
  window.MZTabWorkspace = {
    open: openTab,
    close: closeTab,
    activate: activateTab,
    refresh: refreshTab,
    clearPersisted: clearPersistedTabs,
    normalizePath: normalizePath
  }

  $(function () {
    extendCfg()
    if (document.body && document.body.classList.contains('mz-tab-shell')) {
      initShell()
      return
    }
    // Non-shell: optionally redirect into workspace (set by header-links gate)
    if (window.MZ_TABS && window.MZ_TABS.redirectToShell) {
      maybeRedirectIntoShell()
    }
  })
})(window, document, jQuery)
