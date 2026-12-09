/* ─────────────────────────────────────────────────────────────────────────────
   MAM Academy — the kit every rebuilt portal shares (2026-12 prototype).

   The markup each portal paints uses the PROTOTYPE's own class names, so the
   prototype's CSS (assets/css/proto/prototype.css, generated, never edited)
   styles it exactly as it styles the prototype. This file holds only the
   plumbing; each portal (teach.js, learn.js, …) holds its screens.

   Rules kept from the portals this replaces (CLAUDE.md):
   • No inline style, from markup OR from script. Positions that the prototype
     computed in JS are classes in mam.css (the frame's anchors do not move).
   • Every write goes busy and stays busy until the server answers — never an
     optimistic tick. A failure is written beside the control that failed.
   • Focus moves on the PAINT, once, not on the navigation.
   • A dialog that says aria-modal moves focus in, traps Tab, closes on Escape
     and gives focus back.
   ───────────────────────────────────────────────────────────────────────────── */
(function () {
  'use strict';

  var API = window.MAM_API;
  var P = window.MAM_PORTAL || {};
  var SPRITE = '/assets/img/proto/icons.svg?v=20261209a';

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  /* An icon from the self-hosted Lucide sprite. Names are checked against a
     plain pattern so a value from data can never break out of the attribute. */
  function ic(name, cls) {
    var n = /^[a-z0-9-]+$/.test(String(name)) ? name : 'circle';
    return '<svg class="ac-ico' + (cls ? ' ' + esc(cls) : '') + '" aria-hidden="true" focusable="false">'
      + '<use href="' + SPRITE + '#i-' + n + '"></use></svg>';
  }
  /* The prototype's Ask mark (not a Lucide icon). */
  var ASK_SVG = '<svg class="ac-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="M12 3v4M12 17v4M3 12h4M17 12h4M6.3 6.3l2.5 2.5M15.2 15.2l2.5 2.5"></path></svg>';

  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  function plural(n, one, many) { return n === 1 ? one : (many || one + 's'); }
  function initials(name) {
    return String(name || '').replace(/^(Mrs?|Ms|Dr|Mr)\.?\s+/i, '').split(/\s+/).filter(Boolean)
      .slice(0, 2).map(function (w) { return w.charAt(0).toUpperCase(); }).join('') || '·';
  }
  /* "Sat 5 Dec" from a Lagos date. Built in UTC from the parts, so the reader's
     own clock cannot move it to another day. */
  var DOW = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  var MON = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  function dayLabel(ymd) {
    var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(ymd || ''));
    if (!m) return '';
    var d = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3]));
    return DOW[d.getUTCDay()] + ' ' + (+m[3]) + ' ' + MON[+m[2] - 1];
  }
  /* "16:00" — the Lagos wall clock the server sent, never re-zoned. */
  function hm(v) { var m = /[T ](\d{2}:\d{2})/.exec(String(v || '')); return m ? m[1] : ''; }

  /* ── Toast: the prototype's `.toast`. A success clears itself; a failure is
        an alert and stays until dismissed (CLAUDE.md a11y contract). ───────── */
  var toastTimer = null;
  function toast(msg, tone) {
    var t = $('#toast'); if (!t) return;
    var bad = tone === 'bad';
    $('#tmsg').textContent = msg;
    t.classList.toggle('bad', bad);
    t.setAttribute('role', bad ? 'alert' : 'status');
    t.setAttribute('aria-live', bad ? 'assertive' : 'polite');
    var x = $('#tclose'); if (x) x.hidden = !bad;
    var i = t.querySelector('use'); if (i) i.setAttribute('href', SPRITE + '#i-' + (bad ? 'circle-alert' : 'circle-check'));
    t.classList.add('on');
    clearTimeout(toastTimer);
    if (!bad) toastTimer = setTimeout(function () { t.classList.remove('on'); }, 4000);
  }

  /* ── Errors beside the control ─────────────────────────────────────────── */
  var errSeq = 0;
  function inlineErr(btn, msg, field) {
    if (!btn) return;
    var host = btn.closest('[data-err-host]') || btn.parentNode;
    if (!host) return;
    var el = host.querySelector(':scope > .mf-err') || host.querySelector('.mf-err');
    if (!el) { if (!msg) return; el = document.createElement('p'); el.className = 'mf-err'; host.appendChild(el); }
    if (!el.id) el.id = 'mxerr-' + (++errSeq);
    el.setAttribute('role', 'alert');
    el.textContent = msg || '';
    el.hidden = !msg;
    if (msg) btn.setAttribute('aria-describedby', el.id); else btn.removeAttribute('aria-describedby');
    $$('[aria-invalid="true"]', host).forEach(function (x) { x.removeAttribute('aria-invalid'); });
    if (msg && field) { field.setAttribute('aria-invalid', 'true'); field.setAttribute('aria-describedby', el.id); field.focus(); }
  }

  /* ── The one write path ────────────────────────────────────────────────── */
  var busy = false;
  var WORDS = {};
  function errText(err, fallback) {
    var code = err && err.body ? (err.body.error || '') : '';
    if (err && err.body && err.body.message) return String(err.body.message);
    /* A 422 names its rule in `reason` (lesson plans, time off): the words for
       the rule, not the generic "validation". */
    var reason = err && err.body ? String(err.body.reason || '') : '';
    if (reason && WORDS[reason]) return WORDS[reason];
    if (WORDS[code]) return WORDS[code];
    return P.errText ? P.errText(err, fallback) : fallback;
  }
  function write(btn, req, onOk, okMsg) {
    if (busy) return;
    busy = true;
    var label = btn ? btn.innerHTML : null;
    if (btn) { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); }
    if (btn) inlineErr(btn, '');
    var p = typeof req === 'function' ? req() : req;
    p.then(function (r) {
      busy = false;
      if (btn) { btn.disabled = false; btn.removeAttribute('aria-busy'); btn.innerHTML = label; }
      if (okMsg) toast(okMsg);
      if (onOk) onOk(r);
    }).catch(function (err) {
      busy = false;
      if (btn) { btn.disabled = false; btn.removeAttribute('aria-busy'); btn.innerHTML = label; }
      var msg = errText(err, 'That did not save.');
      if (btn && document.contains(btn)) inlineErr(btn, msg); else toast(msg, 'bad');
    });
  }
  function get(path) { return API.request(path, { method: 'GET' }); }
  function post(path, body) { return API.request(path, { method: 'POST', body: body || {} }); }

  /* ── Painting ──────────────────────────────────────────────────────────── */
  var pendingFocus = false;
  function paint(html, crumb) {
    var main = $('#main');
    main.innerHTML = html;
    var h = main.querySelector('h1');
    /* The crumb is one name, or a trail ['Lesson plans', 'Piano 1'] — the
       prototype's `span · chevron · b`, the last one being where you are. */
    var trail = Array.isArray(crumb) ? crumb : [crumb || (h && h.textContent.trim()) || 'Portal'];
    var nav = $('nav.crumbs');
    if (nav) nav.innerHTML = trail.slice(0, -1).map(function (t) { return '<span>' + esc(t) + '</span>' + ic('chevron-right', 'sep'); }).join('')
      + '<b id="crumb">' + esc(trail[trail.length - 1]) + '</b>';
    document.title = trail[trail.length - 1] + ' · MAM Academy';
    if (pendingFocus) {
      pendingFocus = false;
      var sc = $('.scroll'); if (sc) sc.scrollTop = 0;
      window.scrollTo(0, 0);
      var head = h || main;
      head.setAttribute('tabindex', '-1');
      head.focus({ preventScroll: true });
    }
  }
  /* A loading line deferred by 300ms: a fast screen never flickers, a slow
     one (Slow 3G measured ~500ms) says it is working. */
  var loadTimer = null;
  function loading(what) {
    clearTimeout(loadTimer);
    loadTimer = setTimeout(function () {
      var m = $('#main');
      if (m) m.innerHTML = '<p class="mx-loading" role="status">' + esc(what || 'Loading…') + '</p>';
    }, 300);
  }
  function loaded() { clearTimeout(loadTimer); }
  function failed(err, what) {
    loaded();
    paint('<div class="ph"><h1>' + esc(what || 'Something went wrong') + '</h1></div>'
      + '<p class="mx-fail" role="alert">' + esc(errText(err, 'This page could not load. Check the connection and try again.')) + '</p>'
      + '<p><button type="button" class="u-btn s" data-mx-retry>Try again</button></p>');
  }

  /* ── Router: hash → screen(args) ───────────────────────────────────────── */
  var R = { screens: {}, legacy: {}, def: 'today', current: '', onNav: null };
  function parse() {
    var h = decodeURIComponent(String(location.hash || '').replace(/^#\/?/, ''));
    if (R.legacy[h] != null) h = R.legacy[h];
    else { var head = h.split('/')[0]; if (R.legacy[head] != null && !R.screens[head]) h = R.legacy[head] + h.slice(head.length); }
    var parts = h.split('/').filter(Boolean);
    var name = parts[0] || R.def;
    if (!R.screens[name]) { name = R.def; parts = [name]; }
    return { name: name, args: parts.slice(1), hash: [name].concat(parts.slice(1)).join('/') };
  }
  function route() {
    var r = parse();
    R.current = r.hash;
    pendingFocus = true;
    closeMenus();
    var app = $('.app'); if (app) app.classList.remove('menu-open');
    if (R.onNav) R.onNav(r);
    /* A screen's delegated listeners belong to that screen only. */
    var m = $('#main'); if (m) { m.onclick = null; m.oninput = null; m.onsubmit = null; }
    R.screens[r.name].apply(null, r.args);
  }
  function go(hash) { if (('#' + hash) === location.hash) route(); else location.hash = hash; }

  /* ── Menus (`.dd`) and the phone sheet ─────────────────────────────────── */
  var openMenu = null, menuReturn = null;
  function closeMenus() {
    if (!openMenu) return;
    openMenu.hidden = true;
    var trig = $('[aria-controls="' + openMenu.id + '"]'); if (trig) trig.setAttribute('aria-expanded', 'false');
    var sc = $('#ddScrim'); if (sc) sc.hidden = true;
    var back = menuReturn; openMenu = null; menuReturn = null;
    if (back && document.contains(back)) back.focus();
  }
  function toggleMenu(btn) {
    var id = btn.getAttribute('aria-controls'), m = id && document.getElementById(id);
    if (!m) return;
    if (openMenu === m) { closeMenus(); return; }
    closeMenus();
    /* Under 640px the prototype's menu becomes a bottom sheet over a scrim. */
    var sheet = window.innerWidth < 640;
    m.classList.toggle('sheet', sheet);
    m.hidden = false; openMenu = m; menuReturn = btn;
    btn.setAttribute('aria-expanded', 'true');
    var sc = $('#ddScrim'); if (sc) sc.hidden = !sheet;
    var first = m.querySelector('a, button, [tabindex="0"]'); if (first) first.focus();
    if (m.dataset.onopen && MX.menuOpen[m.dataset.onopen]) MX.menuOpen[m.dataset.onopen](m);
  }
  function trapTab(e, box) {
    var f = $$('a[href], button:not([disabled]), input, select, textarea, [tabindex="0"]', box).filter(function (x) { return x.offsetParent !== null; });
    if (!f.length) return;
    var a = f[0], z = f[f.length - 1];
    if (e.shiftKey && document.activeElement === a) { e.preventDefault(); z.focus(); }
    else if (!e.shiftKey && document.activeElement === z) { e.preventDefault(); a.focus(); }
  }

  /* ── Frame wiring ──────────────────────────────────────────────────────── */
  function wireFrame() {
    document.addEventListener('click', function (e) {
      var t = e.target.closest('[data-mx-menu]');
      if (t) { e.preventDefault(); toggleMenu(t); return; }
      if (e.target.closest('#ddScrim')) { closeMenus(); return; }
      if (openMenu && !e.target.closest('.dd')) closeMenus();
      var mn = e.target.closest('[data-menu]');
      if (mn) {
        var app = $('.app'), on = !app.classList.contains('menu-open');
        app.classList.toggle('menu-open', on);
        mn.setAttribute('aria-expanded', on ? 'true' : 'false');
        if (on) { var f = $('aside.cf a, aside.cf button'); if (f) f.focus(); }
        return;
      }
      /* The drawer's dimmed page closes it (the prototype's .app.menu-open::after). */
      var app2 = $('.app');
      if (app2 && app2.classList.contains('menu-open') && !e.target.closest('aside.cf')) { app2.classList.remove('menu-open'); return; }
      var mini = e.target.closest('[data-mx-mini]');
      if (mini) {
        var cf = $('aside.cf'), on2 = !cf.classList.contains('mini');
        cf.classList.toggle('mini', on2);
        mini.setAttribute('aria-pressed', on2 ? 'true' : 'false');
        mini.setAttribute('aria-label', on2 ? 'Expand the sidebar' : 'Collapse the sidebar');
        try { localStorage.setItem('mam-rail-mini', on2 ? '1' : ''); } catch (x) { /* private mode */ }
        return;
      }
      var tog = e.target.closest('[data-mx-tog]');
      if (tog) {
        var sub = document.getElementById(tog.getAttribute('aria-controls'));
        var open = tog.getAttribute('aria-expanded') !== 'true';
        tog.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (sub) sub.hidden = !open;
        var chev = tog.querySelector('.cf-chev use'); if (chev) chev.setAttribute('href', SPRITE + '#i-chevron-' + (open ? 'down' : 'right'));
        return;
      }
      if (e.target.closest('[data-mx-retry]')) { route(); return; }
      if (e.target.closest('#tclose')) { $('#toast').classList.remove('on'); }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        if (openMenu) { closeMenus(); return; }
        var app = $('.app');
        if (app && app.classList.contains('menu-open')) { app.classList.remove('menu-open'); var mb = $('[data-menu]'); if (mb) mb.focus(); }
      }
      if (e.key === 'Tab' && openMenu) trapTab(e, openMenu);
    });
    try { if (localStorage.getItem('mam-rail-mini') === '1') { var cf = $('aside.cf'); cf.classList.add('mini'); var b = $('[data-mx-mini]'); if (b) { b.setAttribute('aria-pressed', 'true'); b.setAttribute('aria-label', 'Expand the sidebar'); } } } catch (x) { /* private mode */ }
    window.addEventListener('hashchange', route);
  }
  /* The rail item for the current screen is `on` with aria-current. */
  function markRail(name) {
    $$('aside.cf [data-rail]').forEach(function (a) {
      var on = a.getAttribute('data-rail').split(' ').indexOf(name) >= 0;
      a.classList.toggle('on', on);
      if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
  }


  /* ── The prototype's dialog (`.md-wrap`), for a question that needs words:
        "What's changing and why". Focus moves in and is trapped, Escape and the
        scrim close it, focus returns to the opener. onSave(values) returns a
        promise: the dialog stays open and busy until the server answers, and a
        refusal is written beside the footer, never as a silent close. ───── */
  var md = null;
  function mdField(f) {
    var id = 'mf-' + f.id, v = f.v == null ? '' : f.v, req = f.req ? ' aria-required="true"' : '';
    var hint = f.help ? '<small id="' + id + '-h" class="mf-help">' + esc(f.help) + '</small>' : '';
    var input = f.type === 'textarea'
      ? '<textarea id="' + id + '" name="' + f.id + '" rows="3"' + req + '>' + esc(v) + '</textarea>'
      : '<input id="' + id + '" name="' + f.id + '" type="' + (f.type || 'text') + '" value="' + esc(v) + '"' + req + (f.help ? ' aria-describedby="' + id + '-h"' : '') + '>';
    return '<div class="mf' + (f.half ? ' half' : '') + '"><label for="' + id + '">' + esc(f.l) + (f.req ? '' : ' <span class="mf-opt">optional</span>') + '</label>'
      + '<div class="mf-in">' + input + '</div>' + hint + '<small class="mf-err" id="' + id + '-e" hidden></small></div>';
  }
  function modalClose(silent) {
    if (!md) return;
    var w = md.wrap, op = md.opener; md = null; w.remove();
    if (!silent && op && document.contains(op)) op.focus({ preventScroll: true });
  }
  function modalSave() {
    if (!md || md.busy) return;
    var cfg = md.cfg, w = md.wrap, v = {}, bad = null;
    cfg.fields.forEach(function (f) {
      var el = w.querySelector('[name="' + f.id + '"]'); v[f.id] = el ? el.value.trim() : '';
      var m = el.closest('.mf'), er = m.querySelector('.mf-err');
      var msg = f.req && !v[f.id] ? f.l + ' is needed.' : (f.check ? (f.check(v[f.id], v) || '') : '');
      m.classList.toggle('bad', !!msg); er.hidden = !msg; er.textContent = msg;
      if (msg) { el.setAttribute('aria-invalid', 'true'); el.setAttribute('aria-describedby', er.id); bad = bad || el; } else el.removeAttribute('aria-invalid');
    });
    if (bad) { bad.focus(); return; }
    var btn = w.querySelector('[data-md-save]'), foot = w.querySelector('.md-ferr');
    md.busy = true; btn.disabled = true; btn.setAttribute('aria-busy', 'true'); foot.hidden = true;
    Promise.resolve(cfg.onSave ? cfg.onSave(v) : null).then(function () { modalClose(); }, function (err) {
      if (!md) return;
      md.busy = false; btn.disabled = false; btn.removeAttribute('aria-busy');
      foot.textContent = errText(err, 'That did not save.'); foot.hidden = false;
    });
  }
  function modal(cfg) {
    modalClose(true);
    var still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    var w = document.createElement('div');
    w.className = 'md-wrap' + (still ? ' still' : '');
    w.innerHTML = '<div class="md-scrim" data-md-cancel></div><div class="md" role="dialog" aria-modal="true" aria-labelledby="md-t"' + (cfg.sub ? ' aria-describedby="md-s"' : '') + '>'
      + '<header class="md-h"><div><h2 id="md-t">' + esc(cfg.title) + '</h2>' + (cfg.sub ? '<p id="md-s">' + esc(cfg.sub) + '</p>' : '') + '</div>'
      + '<button type="button" class="ap-btn" data-md-cancel aria-label="Close">' + ic('x') + '</button></header>'
      + '<form class="md-b" novalidate>' + (cfg.intro ? '<p class="md-intro">' + esc(cfg.intro) + '</p>' : '') + '<div class="md-grid">' + cfg.fields.map(mdField).join('') + '</div></form>'
      + '<footer class="md-f"><p class="mf-err md-ferr" role="alert" hidden></p><span class="sp"></span>'
      + '<button type="button" class="u-btn t sm" data-md-cancel>Cancel</button><button type="button" class="u-btn sm" data-md-save>' + esc(cfg.submit || 'Save changes') + '</button></footer></div>';
    ($('.cl') || document.body).appendChild(w);
    md = { wrap: w, cfg: cfg, opener: document.activeElement, busy: false };
    var first = w.querySelector('input,textarea'); (first || w.querySelector('[data-md-save]')).focus();
    w.addEventListener('click', function (e) {
      if (e.target.closest('[data-md-cancel]')) { e.preventDefault(); if (!md.busy) modalClose(); }
      else if (e.target.closest('[data-md-save]')) { e.preventDefault(); modalSave(); }
    });
    w.querySelector('form').addEventListener('submit', function (e) { e.preventDefault(); modalSave(); });
  }
  window.addEventListener('keydown', function (e) {
    if (!md) return;
    if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); if (!md.busy) modalClose(); return; }
    if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) { e.preventDefault(); modalSave(); return; }
    if (e.key === 'Tab') trapTab(e, md.wrap);
  }, true);

  var MX = {
    esc: esc, ic: ic, ASK_SVG: ASK_SVG, $: $, $$: $$, plural: plural, initials: initials,
    dayLabel: dayLabel, hm: hm, DOW: DOW, MON: MON,
    toast: toast, inlineErr: inlineErr, write: write, get: get, post: post, errText: errText, WORDS: WORDS,
    paint: paint, loading: loading, loaded: loaded, failed: failed, modal: modal, modalClose: modalClose,
    R: R, route: route, go: go, markRail: markRail, closeMenus: closeMenus, menuOpen: {},
    start: function () { wireFrame(); route(); }
  };
  window.MX = MX;
})();
