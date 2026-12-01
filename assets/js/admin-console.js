/* MAM Academy — admin console behaviour (assets/js/admin-console.js)
 *
 * The console is server-rendered, so everything here is enhancement: the rail
 * collapse, the row-density toggle, the ⌘K palette and the go-to keyboard
 * chords. Nothing on the page depends on this file having loaded — a screen
 * still renders, every link still navigates, every form still posts.
 *
 * A registrar works this console for hours, so the mouse is the fallback, not
 * the interface (the design says so, and it is why the chords exist).
 */
(function () {
  'use strict';

  var CFG = window.MAM_CONSOLE || { destinations: [], screen: '' };
  var root = document.documentElement;
  /* The stylesheet's no-script fallbacks (a move's panel shown by its #anchor,
     the "Show moves for the selected" button) switch off under this class. */
  root.classList.add('ac-js');

  /* ── Preferences. A cookie, not a setting: one registrar's row density must
        not change another's console. Same-site, a year, no personal data. ─── */
  function remember(name, value) {
    document.cookie = name + '=' + encodeURIComponent(value) +
      '; path=/; max-age=31536000; samesite=lax' + (location.protocol === 'https:' ? '; secure' : '');
  }

  /* ── Section strip. On a phone the strip scrolls sideways, and its
        scrollbar is hidden, so the CURRENT section could sit off-screen
        (Instructor earnings is seventh of seven in Finance) with nothing to
        say more sections exist. Bring the current one into view, and mark
        the edge that has more beyond it so the CSS can fade it. ─────────── */
  var stripTabs = document.querySelector('.ac-strip-tabs');
  if (stripTabs) {
    var cur = stripTabs.querySelector('[aria-current="page"]');
    if (cur && stripTabs.scrollWidth > stripTabs.clientWidth) {
      stripTabs.scrollLeft = Math.max(0, cur.offsetLeft - stripTabs.offsetLeft - 24);
    }
    var edges = function () {
      var max = stripTabs.scrollWidth - stripTabs.clientWidth;
      stripTabs.classList.toggle('has-more-right', stripTabs.scrollLeft < max - 2);
      stripTabs.classList.toggle('has-more-left', stripTabs.scrollLeft > 2);
    };
    stripTabs.addEventListener('scroll', edges, { passive: true });
    window.addEventListener('resize', edges);
    edges();
  }

  /* ── Rail ─────────────────────────────────────────────────────────────── */
  var rail = document.getElementById('ac-rail');
  var stick = document.getElementById('ac-railstick');
  var toggle = document.getElementById('ac-railtoggle');

  /* The destinations scroll inside the rail (the head and the foot are
     pinned), so the head lifts when THAT list has scrolled under it. */
  var railList = rail ? rail.querySelector('.ac-navlist') : null;
  if (railList && stick) {
    var onScroll = function () { stick.classList.toggle('is-lifted', railList.scrollTop > 4); };
    railList.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }

  if (toggle) {
    toggle.addEventListener('click', function () {
      var next = root.getAttribute('data-rail') === 'collapsed' ? 'open' : 'collapsed';
      root.setAttribute('data-rail', next);
      remember('mam_ac_rail', next);
      var collapsed = next === 'collapsed';
      toggle.setAttribute('aria-pressed', String(collapsed));
      toggle.title = collapsed ? 'Expand the sidebar' : 'Collapse the sidebar';
      toggle.setAttribute('aria-label', toggle.title);
      toggle.innerHTML = '<i class="fa-solid fa-angles-' + (collapsed ? 'right' : 'left') + '"></i>';
    });
  }

  /* Off-canvas rail below 900px. */
  var hamburger = document.getElementById('ac-hamburger');
  var navscrim = document.getElementById('ac-navscrim');
  function setNav(open) {
    if (open) root.setAttribute('data-nav', 'open'); else root.removeAttribute('data-nav');
    if (navscrim) navscrim.hidden = !open;
  }
  if (hamburger) hamburger.addEventListener('click', function () { setNav(root.getAttribute('data-nav') !== 'open'); });
  if (navscrim) navscrim.addEventListener('click', function () { setNav(false); });

  /* ── Row density ──────────────────────────────────────────────────────── */
  Array.prototype.forEach.call(document.querySelectorAll('[data-density]'), function (btn) {
    btn.addEventListener('click', function () {
      var v = btn.getAttribute('data-density');
      root.setAttribute('data-density', v);
      remember('mam_ac_density', v);
      Array.prototype.forEach.call(document.querySelectorAll('[data-density]'), function (b) {
        b.setAttribute('aria-pressed', String(b === btn));
      });
    });
  });

  /* ── ⌘K palette ───────────────────────────────────────────────────────── */
  var overlay = document.getElementById('ac-palette');
  var input = document.getElementById('ac-q');
  var list = document.getElementById('ac-presults');
  var opener = document.getElementById('ac-open-palette');
  var lastFocus = null;
  var active = -1;
  var seq = 0;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  /* Highlight the matched run, escaped first so a name containing markup is
     text and never markup. */
  function mark(text, q) {
    var t = esc(text);
    if (!q) return t;
    var i = t.toLowerCase().indexOf(esc(q).toLowerCase());
    if (i < 0) return t;
    return t.slice(0, i) + '<mark>' + t.slice(i, i + q.length) + '</mark>' + t.slice(i + q.length);
  }

  function openPalette() {
    if (!overlay) return;
    lastFocus = document.activeElement;
    overlay.hidden = false;
    input.value = '';
    render([], '');
    input.focus();
  }
  function closePalette() {
    if (!overlay || overlay.hidden) return;
    overlay.hidden = true;
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  Array.prototype.forEach.call(document.querySelectorAll('[data-ac-close]'), function (b) {
    b.addEventListener('click', closePalette);
  });
  if (opener) opener.addEventListener('click', openPalette);

  /* Matches on the SECTION name or its AREA name — the handoff requires both,
     because with 22 destinations demoted to a second level, "finance" is how
     somebody looks for Price books when they cannot remember what it is
     called. */
  function destinationMatches(q) {
    var needle = q.toLowerCase().trim();
    var terms = needle.split(/\s+/).filter(Boolean);
    return (CFG.destinations || []).map(function (d) {
      if (!needle) return { d: d, s: 0 };
      var name = d.label.toLowerCase(), area = (d.area || '').toLowerCase(), words = ' ' + (d.words || '').toLowerCase();
      var s = name.indexOf(needle) >= 0 || d.key.indexOf(needle) === 0 ? 3 : area.indexOf(needle) >= 0 ? 2 : 0;
      /* Task words: every typed word must start a word in the section's list
         ("record pay" finds Invoices & payments, "refund" finds it too). */
      if (!s && terms.every(function (t) { return words.indexOf(' ' + t) >= 0 || name.indexOf(t) >= 0; })) s = 1;
      return { d: d, s: s };
    }).filter(function (x) { return !needle || x.s > 0; })
      .sort(function (a, b) { return b.s - a.s; })
      .map(function (x) { return x.d; }).slice(0, 6);
  }

  function render(results, q) {
    if (!list) return;
    var html = '';
    var dests = destinationMatches(q);
    if (dests.length) {
      html += '<div class="ac-palettegroup">Go to</div>';
      dests.forEach(function (d) {
        html += '<a class="ac-presult" href="?v=' + encodeURIComponent(d.key) + '">' +
          '<i class="fa-solid fa-arrow-right"></i><span>' + mark(d.label, q) + '</span>' +
          '<span class="ac-pmeta">section</span></a>';
      });
    }
    (results || []).forEach(function (group) {
      if (!group.items || !group.items.length) return;
      html += '<div class="ac-palettegroup">' + esc(group.label) + '</div>';
      group.items.forEach(function (it) {
        html += '<a class="ac-presult" href="' + esc(it.href) + '">' +
          '<i class="fa-solid ' + esc(it.icon || 'fa-circle') + '"></i>' +
          '<span>' + mark(it.title, q) + '</span>' +
          '<span class="ac-pmeta">' + esc(it.meta || '') + '</span></a>';
      });
    });
    if (!html) {
      html = '<div class="ac-empty"><div class="ac-empty-t">Nothing matched</div>' +
        '<div>Try a name, an application reference or an invoice number.</div></div>';
    }
    list.innerHTML = html;
    active = -1;
  }

  function items() { return list ? list.querySelectorAll('.ac-presult') : []; }

  function move(delta) {
    var rows = items();
    if (!rows.length) return;
    if (active >= 0 && rows[active]) rows[active].classList.remove('is-active');
    active = (active + delta + rows.length) % rows.length;
    rows[active].classList.add('is-active');
    rows[active].scrollIntoView({ block: 'nearest' });
  }

  var timer = null;
  if (input) {
    input.addEventListener('input', function () {
      var q = input.value.trim();
      render([], q);
      if (q.length < 2) return;
      clearTimeout(timer);
      var mine = ++seq;
      timer = setTimeout(function () {
        fetch('/api/admin/search?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
          .then(function (r) { return r.ok ? r.json() : null; })
          .then(function (data) {
            if (!data || mine !== seq) return;
            render(groupsFrom(data), q);
          })
          .catch(function () { /* a failed lookup leaves the destinations list, which still works */ });
      }, 140);
    });

    input.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
      else if (e.key === 'Enter') {
        var rows = items();
        var target = active >= 0 ? rows[active] : rows[0];
        if (target) { e.preventDefault(); target.click(); }
      }
    });
  }

  /* Shape the admin search payload into palette groups. The endpoint returns
     whatever it returns; anything unrecognised is skipped rather than guessed. */
  function groupsFrom(data) {
    var out = [];
    function push(label, rows, icon, href, meta) {
      if (!rows || !rows.length) return;
      out.push({
        label: label,
        items: rows.slice(0, 6).map(function (r) {
          return { title: r.name || r.title || r.reference || r.email || ('#' + r.id),
                   meta: meta(r), icon: icon, href: href(r) };
        })
      });
    }
    push('People', data.users, 'fa-user',
      function (r) { return '?v=students&q=' + encodeURIComponent(r.email || r.name || ''); },
      function (r) { return r.role || r.email || ''; });
    push('Applications', data.applications, 'fa-inbox',
      function (r) { return '?v=admissions&app=' + encodeURIComponent(r.id); },
      function (r) { return r.reference || r.status || ''; });
    push('Payments', data.payments, 'fa-file-invoice',
      function () { return '?v=ledger'; },
      function (r) { return (r.reference || '') + ' ' + (r.status || ''); });
    return out;
  }

  /* ── Keyboard: ⌘K / Ctrl-K, "/" to search, "g" then a letter to go. ───── */
  var chord = null;
  var chordTimer = null;

  document.addEventListener('keydown', function (e) {
    var t = e.target;
    var typing = t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable);

    if ((e.metaKey || e.ctrlKey) && (e.key === 'k' || e.key === 'K')) {
      e.preventDefault(); openPalette(); return;
    }
    if (e.key === 'Escape') { closePalette(); setNav(false); return; }
    if (typing) return;

    if (e.key === '/') { e.preventDefault(); openPalette(); return; }
    if (e.key === '[' || e.key === ']') { if (toggle) { e.preventDefault(); toggle.click(); } return; }

    if (chord === 'g') {
      clearTimeout(chordTimer); chord = null;
      /* G then D A S T C F P R G — the nine AREAS, per the handoff's keyboard
         table. This used to take the first DESTINATION whose key began with
         the letter, which across 31 keys is arbitrary: `G C` reached whichever
         of calendar / charges / cohorts / comms / curriculum happened to be
         registered first, and that answer changed whenever the rail was
         reordered. */
      var k = e.key.toLowerCase();
      var to = (CFG.areas || []).filter(function (a) { return a.letter === k; })[0];
      if (to) { e.preventDefault(); location.href = '?v=' + encodeURIComponent(to.home); }
      return;
    }
    if (e.key === 'g' || e.key === 'G') {
      chord = 'g';
      clearTimeout(chordTimer);
      chordTimer = setTimeout(function () { chord = null; }, 1400);
    }
  });

  /* ── Trap Tab inside the palette while it is open. ────────────────────── */
  if (overlay) {
    overlay.addEventListener('keydown', function (e) {
      if (e.key !== 'Tab') return;
      var focusables = overlay.querySelectorAll('a[href], button:not([disabled]), input, [tabindex]:not([tabindex="-1"])');
      if (!focusables.length) return;
      var first = focusables[0], last = focusables[focusables.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    });
  }

  /* ── Drawers rendered inline by a screen. A drawer is a URL parameter, so it
        survives a reload and can be linked to; closing one removes the
        parameter rather than hiding a node. ─────────────────────────────── */
  Array.prototype.forEach.call(document.querySelectorAll('[data-ac-drawer-close]'), function (b) {
    b.addEventListener('click', function () {
      var param = b.getAttribute('data-ac-drawer-close');
      var u = new URL(location.href);
      u.searchParams.delete(param);
      location.href = u.pathname + '?' + u.searchParams.toString();
    });
  });

  /* Clean ?ok=/?err= out of the address bar so a reload does not re-flash a
     message about something that already happened. */
  if (window.history && history.replaceState && /[?&](ok|err)=/.test(location.search)) {
    var u2 = new URL(location.href);
    u2.searchParams.delete('ok'); u2.searchParams.delete('err');
    history.replaceState(null, '', u2.pathname + (u2.searchParams.toString() ? '?' + u2.searchParams.toString() : ''));
  }

  /* "Tick every row on this page" for a bulk form. Progressive enhancement
     only: without it rows are ticked one by one, and "all N matching" is a
     server-side button that never needed a tick at all. The header box goes
     half-ticked when some rows are, which has to be set as a property. */
  /* A "to the ticked rows" button stays disabled until a row is ticked, and
     says how many it will act on, rather than failing after the click. */
  Array.prototype.forEach.call(document.querySelectorAll('[data-ac-needs-tick]'), function (btn) {
    var form = btn.form; if (!form) return;
    var name = btn.getAttribute('data-ac-needs-tick'), base = btn.textContent;
    function upd() {
      var n = Array.prototype.filter.call(form.elements, function (el) { return el.name === name && el.checked; }).length;
      btn.disabled = n === 0;
      btn.textContent = n ? 'To the ' + n + ' ticked' : base;
      btn.title = n ? '' : 'Tick at least one row first';
    }
    form.addEventListener('change', upd); form.addEventListener('click', function () { setTimeout(upd, 0); });
    upd();
  });

  /* Filter chips (ac_facet) are <details>: they open with no script. This adds what a menu
     owes a keyboard and a pointer — Escape closes it and returns focus to the chip, a click
     outside closes it, and opening one closes any other. */
  var facets = document.querySelectorAll('details.ac-facet, details.ac-pop');
  Array.prototype.forEach.call(facets, function (d) {
    d.addEventListener('toggle', function () {
      if (d.open) Array.prototype.forEach.call(facets, function (o) { if (o !== d) o.open = false; });
    });
    d.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && d.open) { d.open = false; var s = d.querySelector('summary'); if (s) s.focus(); }
    });
  });
  if (facets.length) document.addEventListener('click', function (e) {
    Array.prototype.forEach.call(facets, function (d) { if (d.open && !d.contains(e.target)) d.open = false; });
  });

  /* A bulk bar is there when something is ticked, as in the Control Room it is
     modelled on: an always-on "Do this…" row reads as the screen's main job,
     when the main job is the list. Without this script the bar is simply always
     shown, and "all N matching" is reached by ticking the header box first. */
  Array.prototype.forEach.call(document.querySelectorAll('[data-ac-bulkbar]'), function (bar) {
    var form = bar.closest('form'); if (!form) return;
    var name = bar.getAttribute('data-ac-bulkbar');
    function upd() {
      var n = Array.prototype.filter.call(form.elements, function (el) { return el.name === name && el.checked; }).length;
      bar.classList.toggle('is-idle', n === 0);
    }
    form.addEventListener('change', upd); form.addEventListener('click', function () { setTimeout(upd, 0); });
    upd();
  });

  /* The decline composer (admissions): choosing a reason code fills in its
     sentence for the family, which stays editable. A sentence the office has
     typed is never overwritten — only one this script put there. Without the
     script the office writes the sentence; the server requires it either way. */
  Array.prototype.forEach.call(document.querySelectorAll('textarea[data-ac-sentence-target]'), function (ta) {
    var form = ta.form; if (!form) return;
    /* The server pre-drafts the first reason's sentence; that one is ours to replace too. */
    var filled = ta.getAttribute('data-ac-filled') || '';
    form.addEventListener('change', function (e) {
      var r = e.target;
      if (!r || r.name !== 'reason_code' || !r.hasAttribute('data-ac-sentence')) return;
      if (ta.value.trim() !== '' && ta.value !== filled) return;
      filled = r.getAttribute('data-ac-sentence') || '';
      ta.value = filled;
      if (!filled) ta.focus();
    });
  });

  Array.prototype.forEach.call(document.querySelectorAll('[data-ac-checkall]'), function (all) {
    var form = all.form; if (!form) return;
    var name = all.getAttribute('data-ac-checkall');
    function boxes() { return Array.prototype.filter.call(form.elements, function (el) { return el.name === name && el.type === 'checkbox'; }); }
    function sync() {
      var b = boxes(), on = b.filter(function (x) { return x.checked; }).length;
      all.checked = b.length > 0 && on === b.length;
      all.indeterminate = on > 0 && on < b.length;
    }
    all.addEventListener('change', function () { boxes().forEach(function (x) { x.checked = all.checked; }); sync(); });
    form.addEventListener('change', function (e) { if (e.target && e.target.name === name) sync(); });
  });

  /* ── The Applications inbox (partials/admin-console/_admissions-all.php) ──
     Everything here is enhancement over links and forms that already work:
     a move's panel opens in place instead of by #anchor; the bulk bar follows
     the ticks; a toast clears itself; and the keys — j/k to move, Enter to
     open, x to select, 1–3 for the first moves, s to search, ? for the list —
     which never fire while somebody is typing. */
  function typingIn(t) {
    if (!t) return false;
    if (t.isContentEditable || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT') return true;
    return t.tagName === 'INPUT' && !/^(checkbox|radio|button|submit|reset)$/i.test(t.type || '');
  }

  /* Move panels: one open at a time, opened by any [data-ac-panel] that names it. */
  var panelFrom = null;
  function openPanel(id, from) {
    var p = document.getElementById(id);
    if (!p) return false;
    if (!p.classList.contains('ac-act-panel')) {           // a fix that is not a panel: go to it
      p.scrollIntoView({ block: 'center' });
      var f0 = p.matches('details') ? p.querySelector('summary') : p.querySelector('button, a, input');
      if (p.matches('details')) p.open = true;
      if (f0) f0.focus();
      return true;
    }
    Array.prototype.forEach.call(document.querySelectorAll('.ac-act-panel.is-open'), function (o) { if (o !== p) o.classList.remove('is-open'); });
    p.classList.add('is-open');
    Array.prototype.forEach.call(document.querySelectorAll('[data-ac-panel]'), function (b) {
      if (b.closest('.ac-actbar')) b.setAttribute('aria-expanded', String(b.getAttribute('data-ac-panel') === id));
    });
    Array.prototype.forEach.call(document.querySelectorAll('details.ac-pop[open]'), function (d) { d.open = false; });
    panelFrom = from || null;
    p.scrollIntoView({ block: 'nearest' });
    var field = p.querySelector('input:not([type=hidden]):not([type=radio]):not([type=checkbox]), textarea, select, input[type=radio]:checked');
    (field || p).focus({ preventScroll: true });
    return true;
  }
  function closePanels() {
    var open = document.querySelectorAll('.ac-act-panel.is-open');
    if (!open.length) return false;
    Array.prototype.forEach.call(open, function (o) { o.classList.remove('is-open'); });
    Array.prototype.forEach.call(document.querySelectorAll('.ac-actbar [data-ac-panel]'), function (b) { b.setAttribute('aria-expanded', 'false'); });
    if (panelFrom && document.contains(panelFrom)) panelFrom.focus();
    panelFrom = null;
    return true;
  }
  Array.prototype.forEach.call(document.querySelectorAll('.ac-actbar [data-ac-panel]'), function (b) {
    b.setAttribute('role', 'button'); b.setAttribute('aria-expanded', 'false'); b.setAttribute('aria-controls', b.getAttribute('data-ac-panel'));
  });
  document.addEventListener('click', function (e) {
    var t = e.target.closest && e.target.closest('[data-ac-panel], [data-ac-panel-close]');
    if (!t) return;
    if (t.hasAttribute('data-ac-panel-close')) { e.preventDefault(); closePanels(); return; }
    var id = t.getAttribute('data-ac-panel');
    var p = document.getElementById(id);
    if (p && p.classList.contains('ac-act-panel') && p.classList.contains('is-open') && t.closest('.ac-actbar')) { e.preventDefault(); closePanels(); return; }
    if (openPanel(id, t.closest('.ac-pop') ? null : t)) e.preventDefault();
  });
  if (/^#adm-act-/.test(location.hash)) openPanel(location.hash.slice(1), null);

  /* The toast clears itself; an error is a banner and stays. */
  Array.prototype.forEach.call(document.querySelectorAll('[data-ac-toast]'), function (t) {
    var close = function () { t.hidden = true; };
    var x = t.querySelector('[data-ac-toast-close]'); if (x) x.addEventListener('click', close);
    var timer = setTimeout(close, 6000);
    t.addEventListener('mouseenter', function () { clearTimeout(timer); });
    t.addEventListener('focusin', function () { clearTimeout(timer); });
  });

  var inbox = document.querySelector('[data-adm-inbox]');
  if (inbox) {
    /* The bulk bar: the server says which moves are open for EVERY ticked row. */
    var selForm = document.getElementById('admSel');
    var bulkBar = inbox.querySelector('[data-adm-bulk]');
    var bulkSeq = 0, bulkTimer = null;
    var ticks = function () { return Array.prototype.filter.call(selForm ? selForm.elements : [], function (el) { return el.name === 'sel[]' && el.checked; }); };
    var refreshBulk = function () {
      if (!selForm || !bulkBar) return;
      var n = ticks().length, mine = ++bulkSeq;
      if (!n) { bulkBar.classList.add('is-idle'); bulkBar.innerHTML = ''; return; }
      bulkBar.classList.remove('is-idle');
      bulkBar.innerHTML = '<strong class="ac-inbox-bulkn">' + n + ' selected</strong><span class="ac-sub">Finding the moves open for all of them…</span>';
      var q = new URLSearchParams(new FormData(selForm)).toString();
      fetch(location.pathname + '?' + q, { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.text() : null; })
        .then(function (html) {
          if (mine !== bulkSeq || html == null) return;
          var got = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-adm-bulk]');
          if (got) bulkBar.innerHTML = got.innerHTML;
        })
        .catch(function () { /* the bar keeps its count; the pick button still works */ });
    };
    /* The boxes belong to the form by its id (form="admSel") but sit in the rows,
       so their change bubbles through the list, not the form. */
    inbox.addEventListener('change', function (e) {
      if (!e.target || e.target.name !== 'sel[]') return;
      clearTimeout(bulkTimer); bulkTimer = setTimeout(refreshBulk, 180);
    });
    if (bulkBar) bulkBar.addEventListener('click', function (e) {
      if (!e.target.closest('[data-adm-bulk-clear]')) return;
      e.preventDefault();
      ticks().forEach(function (cb) { cb.checked = false; });
      refreshBulk();
    });

    /* The ? overlay: a real dialog — focus in, Tab trapped, Escape out, focus back. */
    var keys = document.getElementById('ac-keys'), keysFrom = null;
    var keysBtn = inbox.querySelector('[data-ac-keys-open]');
    if (keysBtn) keysBtn.hidden = false;
    var openKeys = function () {
      if (!keys || !keys.hidden) return;
      keysFrom = document.activeElement; keys.hidden = false;
      var c = keys.querySelector('[data-ac-keys-close]'); if (c) c.focus();
    };
    var closeKeys = function () {
      if (!keys || keys.hidden) return false;
      keys.hidden = true; if (keysFrom && keysFrom.focus) keysFrom.focus();
      return true;
    };
    if (keysBtn) keysBtn.addEventListener('click', openKeys);
    if (keys) {
      keys.addEventListener('click', function (e) { if (e.target === keys || e.target.closest('[data-ac-keys-close]')) closeKeys(); });
      keys.addEventListener('keydown', function (e) {
        if (e.key !== 'Tab') return;
        var f = keys.querySelectorAll('button:not([disabled]), a[href]');
        if (!f.length) return;
        if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
        else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
      });
    }

    var rows = function () { return Array.prototype.slice.call(inbox.querySelectorAll('[data-adm-row]')); };
    var cursorRow = function () {
      var r = rows();
      var a = document.activeElement && document.activeElement.closest && document.activeElement.closest('[data-adm-row]');
      return a || inbox.querySelector('[data-adm-row].is-selected') || null;
    };
    var moveCursor = function (d) {
      var r = rows(); if (!r.length) return;
      var c = cursorRow(), i = c ? r.indexOf(c) : -1;
      var next = r[Math.max(0, Math.min(r.length - 1, i < 0 ? 0 : i + d))];
      var link = next.querySelector('.ac-inbox-link');
      if (link) { link.focus({ preventScroll: true }); next.scrollIntoView({ block: 'nearest' }); }
    };

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { if (closeKeys() || closePanels()) e.preventDefault(); return; }
      if (e.metaKey || e.ctrlKey || e.altKey || typingIn(e.target)) return;
      if (keys && !keys.hidden) return;
      if (e.key === '?') { e.preventDefault(); openKeys(); return; }
      if (e.key === 'j' || e.key === 'k') { e.preventDefault(); moveCursor(e.key === 'j' ? 1 : -1); return; }
      if (e.key === 'x') {
        var c = cursorRow(), cb = c && c.querySelector('.ac-inbox-tick');
        if (cb) { e.preventDefault(); cb.checked = !cb.checked; cb.dispatchEvent(new Event('change', { bubbles: true })); }
        return;
      }
      if (e.key === 's') { var sb = document.querySelector('[data-adm-search]'); if (sb) { e.preventDefault(); sb.focus(); sb.select(); } return; }
      if (/^[1-3]$/.test(e.key)) {
        var btn = document.querySelector('.ac-inbox-detail [data-ac-key="' + e.key + '"]');
        if (btn && !btn.disabled) { e.preventDefault(); btn.click(); }
      }
    });
  }

  /* ── Letters: the live preview of a letter's wording and signatory ─────────
     The preview is the server's (mam_letters_editor → mam_letter_preview): the
     same screen fetched with the form's draft (pv=1), and its preview block
     swapped in. Without JS the "Preview" button asks for the same GET. Every
     control that shapes the letter carries data-ltr-pv="<param>". */
  var ltrBox = document.querySelector('[data-ltr-preview]');
  if (ltrBox) {
    var ltrSeq = 0, ltrTimer = null;
    var ltrRefresh = function () {
      var q = new URLSearchParams({ v: 'letters', tpl: ltrBox.getAttribute('data-ltr-preview') || 'offer', pv: '1' });
      Array.prototype.forEach.call(document.querySelectorAll('[data-ltr-pv]'), function (el) { q.set(el.getAttribute('data-ltr-pv'), el.value); });
      var mine = ++ltrSeq;
      ltrBox.setAttribute('aria-busy', 'true');
      fetch(location.pathname + '?' + q.toString(), { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.text() : null; })
        .then(function (html) {
          if (mine !== ltrSeq || html == null) return;
          var got = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-ltr-preview]');
          if (got) ltrBox.innerHTML = got.innerHTML;
        })
        .catch(function () { /* the last preview stays; Preview still works */ })
        .then(function () { if (mine === ltrSeq) ltrBox.removeAttribute('aria-busy'); });
    };
    document.addEventListener('input', function (e) {
      if (!e.target || !e.target.hasAttribute || !e.target.hasAttribute('data-ltr-pv')) return;
      clearTimeout(ltrTimer); ltrTimer = setTimeout(ltrRefresh, 350);
    });
  }
})();
