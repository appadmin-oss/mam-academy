/* ============================================================
   MAM Academy — Portal shared JS
   ============================================================ */
(function () {
  'use strict';

  var $  = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var on = function (el, ev, fn) { if (el) el.addEventListener(ev, fn, false); };

  function fmtDate(s) {
    if (!s) return '—';
    var d = new Date(s.replace(' ', 'T') + 'Z');
    if (isNaN(d.getTime())) return s;
    return d.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
  }
  // Today's date as YYYY-MM-DD in the user's LOCAL timezone. toISOString() is UTC,
  // which rolls to "tomorrow" for evening users in positive-offset zones (e.g. WAT).
  function today() {
    var d = new Date();
    var m = String(d.getMonth() + 1).padStart(2, '0'), day = String(d.getDate()).padStart(2, '0');
    return d.getFullYear() + '-' + m + '-' + day;
  }
  function fmtDateTime(s) {
    if (!s) return '—';
    var d = new Date(s.replace(' ', 'T') + 'Z');
    if (isNaN(d.getTime())) return s;
    return d.toLocaleString(undefined, { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
  }
  /* ── Lagos time, labelled (UX quick win 9) ─────────────────────────────
     Every time a student, guardian or instructor reads is the academy's time,
     Africa/Lagos, and says so: "4:30 PM WAT". A diaspora guardian's phone in
     London must not show a different hour from the one the class starts at in
     Lagos, and an unlabelled "4:30" there is ambiguous. Input: a server string
     with an offset (session times arrive as …+01:00) or a bare UTC timestamp
     (everything else is stored UTC), or a Date. */
  var LAGOS = 'Africa/Lagos';
  function lagosDate(v) {
    if (!v) return null;
    if (v instanceof Date) return isNaN(v) ? null : v;
    var t = String(v).trim();
    if (/^\d{4}-\d{2}-\d{2}$/.test(t)) t += ' 12:00:00';
    var d = new Date(t.replace(' ', 'T') + (/Z|[+-]\d\d:?\d\d$/.test(t) ? '' : 'Z'));
    return isNaN(d) ? null : d;
  }
  function lagosParts(d, opts) {
    try { return d.toLocaleString('en-GB', Object.assign({ timeZone: LAGOS }, opts)); }
    catch (e) { return d.toLocaleString('en-GB', opts); }
  }
  function timeLagos(v, opts) {
    var d = lagosDate(v); if (!d) return '';
    var t;
    try { t = d.toLocaleTimeString('en-US', { timeZone: LAGOS, hour: 'numeric', minute: '2-digit', hour12: true }); }
    catch (e) { t = d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true }); }
    return (opts && opts.label === false) ? t : t + ' WAT';
  }
  function dateLagos(v, opts) {
    var d = lagosDate(v); if (!d) return '';
    return lagosParts(d, Object.assign({ day: 'numeric', month: 'short', year: 'numeric' }, opts || {}));
  }
  function dateTimeLagos(v, opts) {
    var d = lagosDate(v); if (!d) return '';
    var o = opts || {};
    var datePart = lagosParts(d, o.weekday ? { weekday: 'short', day: 'numeric', month: 'short' } : { day: 'numeric', month: 'short', year: 'numeric' });
    return datePart + ', ' + timeLagos(d, o);
  }
  /* The Lagos calendar day of an instant, 'YYYY-MM-DD' — for Today/Tomorrow. */
  function dayKeyLagos(v) {
    var d = lagosDate(v); if (!d) return '';
    try { return d.toLocaleDateString('en-CA', { timeZone: LAGOS }); } catch (e) { return d.toISOString().slice(0, 10); }
  }

  /* A term in words. TONI / MEDI / SUMMER / DOMI are the academy's internal
     codes (academic-session.php) and mean nothing to a family; a stored label
     such as "TONI Term", "TONI 2026" or a cohort term "TONI-26A" reads as
     "First term (Jan–Apr) 2026". Anything else is returned unchanged. */
  var TERM_WORDS = { toni: 'First term (Jan–Apr)', medi: 'Second term (Apr–Jul)', summer: 'Summer term (Jul–Sep)', domi: 'Third term (Sep–Dec)' };
  function termName(label) {
    var t = String(label == null ? '' : label).trim();
    var m = /^(toni|medi|summer|domi)\b(?:\s*term)?[\s\-·]*(\d{2,4})?[a-z]?$/i.exec(t);
    if (!m) return t;
    var y = m[2] ? (m[2].length === 2 ? '20' + m[2] : m[2]) : '';
    return TERM_WORDS[m[1].toLowerCase()] + (y ? ' ' + y : '');
  }

  // Literal formatter: the amount is ALREADY in `currency`. Used for factual
  // records such as a completed payment in its settlement currency — never
  // converts. MAM_CCY.symbol widens symbol coverage beyond the old 4-currency map.
  function fmtMoney(amount, currency) {
    var cur = (currency || 'USD').toUpperCase();
    var sym = (window.MAM_CCY ? window.MAM_CCY.symbol(cur) : ({ USD: '$', NGN: '₦', GBP: '£', EUR: '€' }[cur])) || cur + ' ';
    return sym + Number(amount || 0).toLocaleString('en-US');
  }
  // Display a USD accounting figure (a price, total or store-credit balance) in
  // the visitor's local currency — mirrors the public store/tuition pages. USD is
  // the canonical unit, so this is a display-only conversion at the live rate.
  function fmtUsd(usd) {
    return window.MAM_CCY ? window.MAM_CCY.format(usd, window.MAM_CCY.detect()) : fmtMoney(usd, 'USD');
  }
  function initials(name) {
    if (!name) return '?';
    return name.split(' ').filter(Boolean).slice(0, 2).map(function (p) { return p[0].toUpperCase(); }).join('');
  }
  function escapeHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  // ── Shared portal-kit UI builders (P1) ──
  // One canonical implementation of the panel / KPI / empty / skeleton markup
  // both SPAs (and new views like My Learning) build on, so components stop
  // being re-implemented per portal. Markup matches the existing .panel/.kpi/
  // .empty-state CSS, so they're drop-in.
  function uiKpi(label, value, sub, cls) {
    return '<div class="kpi"><div class="kpi-label">' + escapeHtml(label) + '</div>'
      + '<div class="kpi-value ' + (cls || '') + '">' + value + '</div>'
      + '<div class="kpi-sub">' + escapeHtml(sub || '') + '</div></div>';
  }
  function uiEmpty(icon, msg) {
    return '<div class="empty-state"><i class="fa-solid fa-' + (icon || 'inbox') + '" aria-hidden="true"></i>' + escapeHtml(msg || 'Nothing here yet.') + '</div>';
  }
  function uiPanel(title, bodyHtml, actionHtml) {
    return '<section class="panel"><div class="panel-head"><h2>' + escapeHtml(title) + '</h2>' + (actionHtml || '') + '</div>' + (bodyHtml || '') + '</section>';
  }
  function uiSkeleton(rows) {
    rows = rows || 3; var s = '';
    for (var i = 0; i < rows; i++) s += '<div style="height:14px;border-radius:7px;background:rgba(255,255,255,.08);margin:12px 0;width:' + (100 - i * 12) + '%"></div>';
    return '<div class="panel-body" aria-busy="true" aria-label="Loading">' + s + '</div>';
  }

  // Progressive disclosure for long tables. Given an array of <tr>…</tr> strings,
  // returns tbody-inner HTML that shows only the first `opts.initial` rows plus a
  // "Show all N" control; the remaining rows render collapsed (hidden) and reveal
  // in one click (delegated handler wired in init()). Keeps big rosters/attendance
  // lists fast to paint and easy to scan without a full pagination widget.
  // `colspan` must span the table's columns so the control row sits flush.
  var _pagerSeq = 0;
  function pagedTbody(rows, colspan, opts) {
    opts = opts || {};
    var initial = opts.initial || 12;
    rows = rows || [];
    if (rows.length <= initial) return rows.join('');
    var id = 'pg' + (_pagerSeq++);
    var head = rows.slice(0, initial).join('');
    var tail = rows.slice(initial).map(function (r) {
      return r.replace(/^(\s*)<tr/i, '$1<tr hidden data-pg="' + id + '"');
    }).join('');
    var ctl = '<tr class="pager-ctl" data-pg-ctl="' + id + '"><td colspan="' + (colspan || 3) + '" style="text-align:center;padding:14px">'
      + '<button type="button" class="btn btn-ghost" data-pg-more="' + id + '">Show all ' + rows.length + ' ' + escapeHtml(opts.noun || 'rows') + '</button></td></tr>';
    return head + ctl + tail;
  }

  /* The scheme guard, shared. It existed only inside the notifications closure,
     so a page that needed it either re-implemented it or — the failure this
     export prevents — reached for a `P.safeUrl` that was not there and got
     `undefined` at render time. http(s) or a site-root path; everything else,
     including javascript: and data:, collapses to '#'. */
  function safeUrl(u) { u = String(u || ''); return /^(https?:\/\/|\/(?!\/))/i.test(u) ? u : '#'; }

  /* The top bar names the SCREEN, not the person.
     It used to say "Tola Teacher · Instructor · DOMI Term" on every screen,
     with the screen's own title ("Register", "Piano Saturday") drawn again
     directly underneath: two headers before anything to act on, and the
     upper one the same everywhere. Now the bar carries the screen's title and
     a short subtitle; the in-page heading stays in the document for a screen
     reader and as the focus target when a screen opens (`p-sr`, never
     removed). A screen with no page heading of its own (the instructor's Home)
     shows the person, set once by `identity()`.
     Only a heading that is a DIRECT child of the page counts — Home draws an
     h1 inside a card ("Nothing scheduled"), which is not the screen's name.
     A subtitle moves only when it is short; a sentence of explanation stays
     on the page rather than being cut to one line. */
  var topIdentity = null;
  function topEls() {
    return { bar: document.querySelector('.p-top'), name: document.getElementById('whoName'),
             meta: document.getElementById('whoMeta') };
  }
  function topShowIdentity(t) {
    if (!topIdentity || !t.name) return;
    t.name.textContent = topIdentity.name; t.meta.textContent = topIdentity.meta;
    if (t.bar) t.bar.classList.remove('is-screen');
  }
  function identity(name, meta) {
    topIdentity = { name: String(name || ''), meta: String(meta || '') };
    var t = topEls();
    if (t.bar && !t.bar.classList.contains('is-screen')) topShowIdentity(t);
  }
  function topTitle(main) {
    var t = topEls();
    if (!main || !t.name || !t.meta) return;
    var h = null;
    for (var i = 0; i < main.children.length; i++) {
      if (main.children[i].classList && main.children[i].classList.contains('p-h1')) { h = main.children[i]; break; }
    }
    if (!h) {
      // A loading state keeps the title of the screen being opened's caller
      // rather than flashing the person's name between two screens.
      if (main.querySelector('.p-spin') && main.children.length <= 1) return;
      topShowIdentity(t);
      return;
    }
    var sub = h.nextElementSibling;
    if (!(sub && sub.tagName === 'P' && sub.classList.contains('p-lead') && sub.textContent.length <= 80)) sub = null;
    t.name.textContent = h.textContent;
    t.meta.textContent = sub ? sub.textContent : '';
    h.classList.add('p-sr');
    if (sub) sub.classList.add('p-sr');
    if (t.bar) t.bar.classList.add('is-screen');
  }

  /* Display & access — the screen and its controls, ONCE.
     All three portals carried the same 30-line screen and the same handler,
     under the same storage key (deliberately shared: it is one person's
     preference about their own eyes, not a per-portal setting). Three copies of
     an accessibility control are three chances for one portal to behave
     differently from the others. */
  var A11Y_KEY = 'mam-guardian-a11y';
  function a11yHtml() {
    var r = document.documentElement;
    var cur = {
      text: r.getAttribute('data-text') || 'md',
      ease: r.getAttribute('data-ease') === '1',
      lowdata: r.getAttribute('data-lowdata') === '1',
      speak: r.getAttribute('data-speak') === '1',
      big: r.getAttribute('data-big') === '1',
      theme: r.getAttribute('data-theme') || 'system'
    };

    return '<h1 class="p-h1">Display &amp; access</h1>'
      + '<p class="p-body p-lead">These settings are kept on this device.</p>'
      + '<div class="p-stack">'
      + '<section class="p-card"><h2 class="p-title" id="tsLabel">Text size</h2>'
      + '<div class="p-seg p-gap-t" role="group" aria-labelledby="tsLabel">'
      + [['md', 'Normal'], ['lg', 'Larger'], ['xl', 'Largest']].map(function (o) {
          return '<button type="button" data-text-size="' + o[0] + '" aria-selected="'
            + (cur.text === o[0] ? 'true' : 'false') + '">' + o[1] + '</button>';
        }).join('') + '</div></section>'
      /* A page with no dark design (the instructor frame) carries data-no-theme. */
      + (r.hasAttribute('data-no-theme') ? '' : '<section class="p-card"><h2 class="p-title" id="thLabel">Appearance</h2>'
      + '<div class="p-seg p-gap-t" role="group" aria-labelledby="thLabel">'
      + [['system', 'Match my device'], ['light', 'Light'], ['dark', 'Dark']].map(function (o) {
          return '<button type="button" data-theme-set="' + o[0] + '" aria-selected="'
            + (cur.theme === o[0] ? 'true' : 'false') + '">' + o[1] + '</button>';
        }).join('') + '</div></section>')
      + '<section class="p-card">'
      + '<button type="button" class="p-switch" role="switch" aria-checked="' + (cur.ease ? 'true' : 'false')
      + '" data-toggle="ease"><span>Easier to read</span><span class="p-track" aria-hidden="true"></span></button>'
      + '<p class="p-caption">Wider spacing, more line height, and a face with clearer letter shapes.</p>'
      + '<button type="button" class="p-switch" role="switch" aria-checked="' + (cur.lowdata ? 'true' : 'false')
      + '" data-toggle="lowdata"><span>Use less data</span><span class="p-track" aria-hidden="true"></span></button>'
      + '<p class="p-caption">Skips the web fonts and the photographs. On a metered connection the fonts '
      + 'are the largest thing this page downloads.</p>'
      + (speechOk() ? '<button type="button" class="p-switch" role="switch" aria-checked="' + (cur.speak ? 'true' : 'false')
      + '" data-toggle="speak"><span>Read aloud when I tap</span><span class="p-track" aria-hidden="true"></span></button>'
      + '<p class="p-caption">Tap any words to hear them. Press and hold a button to hear what it does.</p>' : '')
      + '<button type="button" class="p-switch" role="switch" aria-checked="' + (cur.big ? 'true' : 'false')
      + '" data-toggle="big"><span>Bigger buttons</span><span class="p-track" aria-hidden="true"></span></button>'
      + '<p class="p-caption">Larger words and buttons that are easier for small hands to press.</p>'
      + '</section></div>';
  }
  /* ── Read aloud (research: Khan Academy Kids reads every line on tap) ──────
     Children of 5–8 are still learning to read, so on a portal with
     data-speak="1" a tap on words speaks them, and pressing and holding a
     button speaks its name WITHOUT pressing it. The browser's own speech is
     used: nothing is sent anywhere, and a device without it simply has no
     switch. Off unless chosen, or set for a young student by the portal. */
  function speechOk() { return typeof window !== 'undefined' && 'speechSynthesis' in window && typeof SpeechSynthesisUtterance === 'function'; }
  function speak(text) {
    if (!speechOk()) return;
    text = String(text || '').replace(/\s+/g, ' ').trim();
    if (!text) return;
    try {
      speechSynthesis.cancel();
      var u = new SpeechSynthesisUtterance(text.slice(0, 600));
      var vs = speechSynthesis.getVoices() || [];
      var v = vs.filter(function (x) { return /^en-NG/i.test(x.lang); })[0] || vs.filter(function (x) { return /^en-GB/i.test(x.lang); })[0]
        || vs.filter(function (x) { return /^en/i.test(x.lang); })[0];
      if (v) u.voice = v;
      u.lang = v ? v.lang : 'en-GB';
      u.rate = 0.92;
      speechSynthesis.speak(u);
    } catch (e) { /* speech is a help, never a requirement */ }
  }
  var SPEAK_ACTIVE = 'button, a, input, select, textarea, label, [role="button"], [role="switch"], [contenteditable]';
  var SPEAK_TEXT = 'h1, h2, h3, p, li, .p-title, .p-name, .p-caption, .p-meta, .p-body, .p-label, .p-chip, td, th, dt, dd';
  function speakOn() { return document.documentElement.getAttribute('data-speak') === '1'; }
  if (typeof document !== 'undefined') {
    document.addEventListener('click', function (e) {
      if (!speakOn() || !e.target.closest) return;
      if (e.target.closest(SPEAK_ACTIVE)) return;          // a control does its job; hold it to hear it
      var el = e.target.closest(SPEAK_TEXT);
      if (el) speak(el.innerText || el.textContent);
    });
    var holdTimer = null, held = null;
    document.addEventListener('pointerdown', function (e) {
      if (!speakOn() || !e.target.closest) return;
      var c = e.target.closest('button, a, [role="button"], [role="switch"]');
      if (!c) return;
      clearTimeout(holdTimer);
      holdTimer = setTimeout(function () {
        held = c;
        speak(c.getAttribute('aria-label') || c.innerText || c.textContent);
      }, 550);
    });
    ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (ev) {
      document.addEventListener(ev, function () { clearTimeout(holdTimer); }, true);
    });
    // A press long enough to be read out is a question, not a press: the click it ends in does nothing.
    document.addEventListener('click', function (e) {
      if (held && e.target.closest && e.target.closest('button, a, [role="button"], [role="switch"]') === held) {
        e.preventDefault(); e.stopImmediatePropagation();
      }
      held = null;
    }, true);
    document.addEventListener('contextmenu', function (e) { if (speakOn() && held) e.preventDefault(); });
  }

  /* Handles a click on one of the controls above; true when it did. */
  function a11yHandle(t) {
    if (!(t && t.hasAttribute && (t.hasAttribute('data-text-size') || t.hasAttribute('data-theme-set') || t.hasAttribute('data-toggle')))) return false;
    var root = document.documentElement, prefs = {};
    try { prefs = JSON.parse(localStorage.getItem(A11Y_KEY) || '{}'); } catch (er) { prefs = {}; }
    if (t.hasAttribute('data-text-size')) {
      var tv = t.getAttribute('data-text-size');
      prefs.text = tv === 'md' ? null : tv;
      if (prefs.text) root.setAttribute('data-text', prefs.text); else root.removeAttribute('data-text');
    }
    if (t.hasAttribute('data-theme-set')) {
      var th = t.getAttribute('data-theme-set');
      prefs.theme = th === 'system' ? null : th;
      if (prefs.theme) root.setAttribute('data-theme', prefs.theme);
      else if (window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches) root.setAttribute('data-theme', 'dark');
      else root.removeAttribute('data-theme');
    }
    if (t.hasAttribute('data-toggle')) {
      var tk = t.getAttribute('data-toggle');
      var cur = root.getAttribute('data-' + (tk === 'lowdata' ? 'lowdata' : tk)) === '1';
      prefs[tk] = !cur;
      var attr = { ease: 'data-ease', lowdata: 'data-lowdata', speak: 'data-speak', big: 'data-big' }[tk] || 'data-lowdata';
      if (prefs[tk]) root.setAttribute(attr, '1'); else root.removeAttribute(attr);
      if (tk === 'speak' && prefs[tk]) speak('Read aloud is on. Tap any words to hear them.');
    }
    try { localStorage.setItem(A11Y_KEY, JSON.stringify(prefs)); } catch (er) {}
    return true;
  }

  window.MAM_PORTAL = {
    a11yHtml: a11yHtml, a11yHandle: a11yHandle, speak: speak,
    /* A portal that knows its student is young turns read-aloud and bigger
       buttons on — unless this device already holds a choice either way. */
    youngDefaults: function () {
      var prefs = {};
      try { prefs = JSON.parse(localStorage.getItem(A11Y_KEY) || '{}'); } catch (er) { prefs = {}; }
      var r = document.documentElement;
      if (!('speak' in prefs) && speechOk()) r.setAttribute('data-speak', '1');
      if (!('big' in prefs)) r.setAttribute('data-big', '1');
    },
    identity: identity, topTitle: topTitle,
    fmtDate: fmtDate, fmtDateTime: fmtDateTime, fmtMoney: fmtMoney, fmtUsd: fmtUsd, today: today,
    timeLagos: timeLagos, dateLagos: dateLagos, dateTimeLagos: dateTimeLagos, dayKeyLagos: dayKeyLagos, termName: termName,
    initials: initials, escapeHtml: escapeHtml, safeUrl: safeUrl,
    kpi: uiKpi, empty: uiEmpty, panel: uiPanel, skeleton: uiSkeleton, pagedTbody: pagedTbody,

    /* Turn an API error into something a human can act on.
       MEASURED in the instructor portal: a failed mark save toasted
       "Could not record: server_error" — the server's machine code pasted into
       the sentence, which names nothing and suggests nothing. 17 call sites did
       this, so the translation belongs here rather than in each of them.

       `fallback` is what the CALLER was trying to do ("Could not record the
       score."); this adds why, when it knows. An unrecognised code is never
       printed as the reason — it becomes a short reference the person can quote
       to the academy, which is the only thing a code is actually good for. */
    errText: function (err, fallback) {
      var code = (err && err.body && err.body.error) || (err && err.message) || '';
      var MAP = {
        forbidden:            'You do not have access to that.',
        validation:           'Some of what was entered is not valid — check the fields and try again.',
        missing_field:        'Something required was left blank.',
        invalid_params:       'Some of what was entered is not valid — check the fields and try again.',
        not_found:            'We could not find that any more — it may have been removed. Reload the page.',
        session_not_found:    'That session no longer exists. Reload the page.',
        class_not_found:      'That class no longer exists. Reload the page.',
        cohort_not_found:     'That cohort no longer exists. Reload the page.',
        course_not_found:     'That course no longer exists. Reload the page.',
        enrollment_not_found: 'That enrolment no longer exists. Reload the page.',
        submission_not_found: 'That submission no longer exists. Reload the page.',
        user_not_found:       'We could not find that person any more. Reload the page.',
        illegal_transition:   'That change is not allowed from the current status.',
        already_enrolled:     'They are already enrolled.',
        not_enrolled:         'They are not enrolled on that.',
        save_failed:          'The change did not save. Please try again.',
        server_error:         'Something went wrong on our side. Please try again in a moment.',
        rate_limited:         'Too many attempts just now — wait a few minutes and try again.',
        csrf_invalid:         'Your session expired. Reload the page and try again.',
        unauthenticated:      'You have been signed out. Reload the page to sign in again.',
        api_unavailable:      'We could not reach the server. Check your connection and try again.'
      };
      // The server says exactly how long to wait, so saying "a few minutes" when
      // it told us nine is a worse answer than the one we were handed.
      if (code === 'rate_limited') {
        var wait = err && err.body && err.body.retry_after;
        if (wait > 0) {
          var mins = Math.ceil(wait / 60);
          return 'Too many attempts just now — try again in '
               + (mins > 1 ? mins + ' minutes.' : 'about a minute.');
        }
      }
      // A dropped connection surfaces as fetch's own "Failed to fetch"/TypeError
      // rather than a server code, and it needs the network answer, not a
      // reference number.
      if (!(err && err.body && err.body.error)
          && (code === 'Failed to fetch' || code === 'NetworkError when attempting to fetch resource.'
              || (err && (err.apiDown || err.name === 'TypeError')))) {
        return MAP.api_unavailable;
      }
      /* The server's own sentence wins when it wrote one for a refusal (4xx):
         "Tick the box to say the work will be your own" beats any generic line
         a code maps to here. Only a 4xx — a 5xx `message` can be an
         exception's text, which is for the log, not the person. */
      var said = err && err.body && typeof err.body.message === 'string' ? err.body.message.trim() : '';
      if (said && err.status >= 400 && err.status < 500 && said.length <= 300
          && code !== 'csrf_invalid' && code !== 'unauthenticated') return said;
      if (MAP[code]) return MAP[code];
      var base = fallback || 'That did not work. Please try again.';
      // A reference is only useful if it IS a code. A browser's own sentence
      // pasted after "(ref: …)" is noise the academy cannot look up.
      var isCode = /^[a-z][a-z0-9_]{2,39}$/.test(String(code));
      return isCode ? base + ' (ref: ' + code + ')' : base;
    },

    /* One place that reports a failure to the person in front of you. Falls all
       the way back to alert() so a missing dialog library can never make an
       error invisible — the failure mode this replaces. */
    fail: function (err, fallback) {
      var msg = this.errText(err, fallback);
      if (window.MAM_DIALOG && window.MAM_DIALOG.toast) window.MAM_DIALOG.toast(msg, 'error');
      else { try { window.alert(msg); } catch (e) {} }
      return msg;
    },

    requireAuth: function (allowedRoles) {
      return window.MAM_API.request('auth/me', { method: 'GET' }).then(function (r) {
        // Check ALL of the user's roles, not just the primary one, so a user who
        // is e.g. both student + instructor isn't bounced from either portal.
        var held = (r.user && r.user.roles && r.user.roles.length) ? r.user.roles : (r.user ? [r.user.role] : []);
        var ok = !allowedRoles || held.some(function (role) { return allowedRoles.indexOf(role) >= 0; });
        if (!r.authenticated || !ok) {
          window.location.href = '/portal/login?next=' + encodeURIComponent(window.location.pathname);
          throw new Error('unauthenticated');
        }
        return r.user;
      });
    },

    logout: function () {
      return window.MAM_API.request('auth/logout', { method: 'POST' })
        .catch(function () {}) // ignore — we still redirect
        .then(function () { window.location.href = '/portal/login'; });
    },

    mountUserCard: function (user) {
      var card = $('#userCard'); if (!card) return;
      card.innerHTML = ''
        + '<div class="portal-avatar">' + (user.avatar_url ? '<img src="' + escapeHtml(user.avatar_url) + '" alt="">' : escapeHtml(initials(user.name || user.email))) + '</div>'
        + '<div><div class="portal-user-name">' + escapeHtml(user.name || user.email) + '</div>'
        + '<div class="portal-user-role">' + escapeHtml(user.role) + '</div></div>';
    },

    /** Mobile drawer for the portal sidebar: scrim + body scroll-lock + Escape
        + close-on-navigate + ARIA state. Desktop (>880px) is untouched. */
    sidebarToggle: function () {
      var btn = $('#sidebarToggle');
      var side = $('.portal-side');
      if (!btn || !side) return;
      // Scrim behind the open drawer (created once, shared).
      var scrim = document.createElement('div');
      scrim.className = 'portal-scrim';
      document.body.appendChild(scrim);
      if (!side.id) side.id = 'portalSide';
      btn.setAttribute('aria-controls', side.id);
      btn.setAttribute('aria-expanded', 'false');
      function setOpen(open) {
        side.classList.toggle('open', open);
        scrim.classList.toggle('show', open);
        btn.setAttribute('aria-expanded', String(open));
        document.body.style.overflow = open ? 'hidden' : '';
      }
      on(btn, 'click', function () { setOpen(!side.classList.contains('open')); });
      on(scrim, 'click', function () { setOpen(false); });
      on(document, 'keydown', function (e) { if (e.key === 'Escape' && side.classList.contains('open')) setOpen(false); });
      // Tapping a nav item switches the SPA tab behind the drawer — close it so
      // the user actually sees the tab they chose.
      on(side, 'click', function (e) {
        if (window.innerWidth > 880) return;
        if (e.target.closest && e.target.closest('a, button')) setOpen(false);
      });
      // Never strand an open drawer (and a locked body) across a rotate/resize
      // to the desktop layout, where the drawer becomes a static column.
      on(window, 'resize', function () {
        if (window.innerWidth > 880 && side.classList.contains('open')) setOpen(false);
      });
    },

    /** Progressive a11y upgrade for the sidebar tabs: ARIA tablist semantics +
        keyboard navigation (arrow/Home/End to move focus, Enter/Space to
        activate), roving tabindex, and a panel labelled by the active tab.
        Purely additive — the existing click→show() path is untouched. Returns a
        sync(tab) the caller runs whenever the active tab changes, so ARIA stays
        correct for clicks, hash changes, and programmatic activation alike. */
    enhanceTabs: function (opts) {
      opts = opts || {};
      var list = opts.list || $('.portal-nav');
      var panel = opts.panel || $('#content');
      var onActivate = typeof opts.onActivate === 'function' ? opts.onActivate : function () {};
      if (!list) return function () {};
      var tabsEls = $$('[data-tab]', list);
      if (!tabsEls.length) return function () {};
      list.setAttribute('role', 'tablist');
      if (panel) { panel.setAttribute('role', 'tabpanel'); if (!panel.hasAttribute('tabindex')) panel.setAttribute('tabindex', '0'); }
      tabsEls.forEach(function (t) {
        t.setAttribute('role', 'tab');
        if (!t.id) t.id = 'ptab-' + t.getAttribute('data-tab');
        if (panel && panel.id) t.setAttribute('aria-controls', panel.id);
        var active = t.classList.contains('active');
        t.setAttribute('aria-selected', active ? 'true' : 'false');
        t.setAttribute('tabindex', active ? '0' : '-1');
      });
      function focusAt(i) { i = (i + tabsEls.length) % tabsEls.length; if (tabsEls[i]) tabsEls[i].focus(); }
      on(list, 'keydown', function (e) {
        var idx = tabsEls.indexOf(document.activeElement);
        if (idx < 0) return;
        switch (e.key) {
          case 'ArrowRight': case 'ArrowDown': e.preventDefault(); focusAt(idx + 1); break;
          case 'ArrowLeft':  case 'ArrowUp':   e.preventDefault(); focusAt(idx - 1); break;
          case 'Home': e.preventDefault(); focusAt(0); break;
          case 'End':  e.preventDefault(); focusAt(tabsEls.length - 1); break;
          case 'Enter': case ' ': e.preventDefault(); onActivate(tabsEls[idx].getAttribute('data-tab')); break;
        }
      });
      return function sync(active) {
        tabsEls.forEach(function (t) {
          var sel = t.getAttribute('data-tab') === active;
          t.setAttribute('aria-selected', sel ? 'true' : 'false');
          t.setAttribute('tabindex', sel ? '0' : '-1');
          if (sel && panel && t.id) panel.setAttribute('aria-labelledby', t.id);
        });
      };
    },

    /** Notification centre (L3): a bell + dropdown mounted into [data-notif-bell].
        Self-contained (injects its own styles once), owner-scoped, and entirely
        best-effort — a failed fetch never disturbs the portal. Polls lightly. */
    notifications: function () {
      var host = $('[data-notif-bell]');
      if (!host || !window.MAM_API) return;
      if (!document.getElementById('mam-notif-style')) {
        var st = document.createElement('style');
        st.id = 'mam-notif-style';
        st.textContent = [
          '.mam-notif{position:relative;display:inline-block}',
          '.mam-notif-btn{position:relative;background:transparent;border:1px solid var(--border,rgba(255,255,255,.16));color:inherit;border-radius:10px;width:42px;height:42px;cursor:pointer;font-size:1rem}',
          '.mam-notif-badge{position:absolute;top:-6px;right:-6px;min-width:18px;height:18px;padding:0 5px;border-radius:9px;background:#E11D48;color:#fff;font-size:.66rem;line-height:18px;text-align:center;font-weight:700;display:none}',
          '.mam-notif-panel{position:absolute;right:0;top:50px;width:344px;max-width:86vw;max-height:62vh;overflow:auto;background:var(--card,#1A120B);border:1px solid var(--border,rgba(255,255,255,.16));border-radius:14px;box-shadow:0 18px 50px rgba(0,0,0,.5);z-index:60;display:none}',
          '.mam-notif-panel.open{display:block}',
          '.mam-notif-head{display:flex;justify-content:space-between;align-items:center;padding:12px 14px;border-bottom:1px solid var(--border,rgba(255,255,255,.12));font-weight:700;font-size:.9rem}',
          '.mam-notif-head button{background:transparent;border:0;color:var(--gold,#FBBF24);cursor:pointer;font-size:.76rem}',
          '.mam-notif-item{display:block;padding:11px 14px;border-bottom:1px solid var(--border,rgba(255,255,255,.07));color:inherit;text-decoration:none;cursor:pointer}',
          '.mam-notif-item:hover{background:rgba(255,255,255,.05)}',
          '.mam-notif-item.unread{background:rgba(251,191,36,.08)}',
          '.mam-notif-title{font-weight:600;font-size:.85rem;margin-bottom:2px}',
          '.mam-notif-body{font-size:.77rem;opacity:.75}',
          '.mam-notif-time{font-size:.67rem;opacity:.5;margin-top:3px}',
          '.mam-notif-empty{padding:22px 14px;text-align:center;opacity:.6;font-size:.82rem}'
        ].join('');
        document.head.appendChild(st);
      }
      host.classList.add('mam-notif');
      host.innerHTML = '<button class="mam-notif-btn" type="button" aria-label="Notifications" aria-haspopup="true" aria-expanded="false"><i class="fa-solid fa-bell" aria-hidden="true"></i><span class="mam-notif-badge" aria-hidden="true">0</span></button>'
        + '<div class="mam-notif-panel" role="dialog" aria-label="Notifications"><div class="mam-notif-head"><span>Notifications</span><button type="button" data-notif-clear>Mark all read</button></div><div data-notif-list><div class="mam-notif-empty">Loading…</div></div></div>';
      var btn = $('.mam-notif-btn', host), badge = $('.mam-notif-badge', host),
          panel = $('.mam-notif-panel', host), listEl = $('[data-notif-list]', host);
      function setBadge(u) { u = u || 0; badge.style.display = u > 0 ? 'block' : 'none'; badge.textContent = u > 99 ? '99+' : String(u); }
      // Only same-origin paths or http(s) are navigable — never javascript:/data: etc.
      function render(data) {
        var items = (data && data.notifications) || [];
        setBadge(data && data.unread);
        if (!items.length) { listEl.innerHTML = '<div class="mam-notif-empty">You’re all caught up.</div>'; return; }
        listEl.innerHTML = items.map(function (n) {
          return '<a class="mam-notif-item' + (n.read_at ? '' : ' unread') + '" data-id="' + n.id + '" href="' + escapeHtml(safeUrl(n.url)) + '">'
            + '<div class="mam-notif-title">' + escapeHtml(n.title) + '</div>'
            + (n.body ? '<div class="mam-notif-body">' + escapeHtml(n.body) + '</div>' : '')
            + '<div class="mam-notif-time">' + fmtDateTime(n.created_at) + '</div></a>';
        }).join('');
      }
      function load() { window.MAM_API.request('notifications', { method: 'GET' }).then(render).catch(function () {}); }
      on(btn, 'click', function (e) {
        e.stopPropagation();
        var open = panel.classList.toggle('open');
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) load();
      });
      on(document, 'click', function (e) { if (!host.contains(e.target)) { panel.classList.remove('open'); btn.setAttribute('aria-expanded', 'false'); } });
      on(listEl, 'click', function (e) {
        var a = e.target.closest ? e.target.closest('[data-id]') : null;
        if (!a) return;
        e.preventDefault();
        var id = Number(a.getAttribute('data-id')), href = a.getAttribute('href');
        // Record the read FIRST, then navigate, so the count is correct on return.
        window.MAM_API.request('notifications/read', { method: 'POST', body: { id: id } })
          .catch(function () {})
          .then(function () { var safe = safeUrl(href); if (safe !== '#') window.location.href = safe; else load(); });
      });
      on($('[data-notif-clear]', host), 'click', function (e) {
        e.preventDefault(); e.stopPropagation();
        window.MAM_API.request('notifications/read', { method: 'POST', body: { all: true } }).catch(function () {}).then(load);
      });
      load();
      setInterval(load, 60000);
    },

    /** Active-session management (P5): renders into [data-sessions] with revoke
        controls. Call after the host element is in the DOM (e.g. profile render).
        Self-contained + best-effort. */
    mountSessions: function () {
      var host = document.querySelector('[data-sessions]');
      if (!host || !window.MAM_API) return;
      function render(sessions) {
        sessions = sessions || [];
        if (!sessions.length) { host.innerHTML = '<p class="empty-state">No active sessions.</p>'; return; }
        var rows = sessions.map(function (s) {
          return '<tr><td>' + escapeHtml(s.ua || 'Unknown device') + (s.current ? ' <span class="pill">this device</span>' : '') + '</td>'
            + '<td>' + escapeHtml(s.ip || '') + '</td><td>' + escapeHtml((s.created_at || '').slice(0, 16)) + '</td>'
            + '<td>' + (s.current ? '<span class="muted">—</span>' : '<button class="btn btn-ghost" type="button" data-revoke="' + escapeHtml(s.id) + '">Revoke</button>') + '</td></tr>';
        }).join('');
        host.innerHTML = '<table class="ptable"><thead><tr><th>Device</th><th>IP</th><th>Signed in</th><th></th></tr></thead><tbody>' + rows + '</tbody></table>'
          + (sessions.length > 1 ? '<div style="margin-top:12px"><button class="btn btn-ghost" type="button" data-revoke-others>Sign out everywhere else</button></div>' : '');
      }
      function load() { window.MAM_API.request('auth/sessions', { method: 'GET' }).then(function (r) { render(r.sessions); }).catch(function () {}); }
      on(host, 'click', function (e) {
        var rv = e.target.closest ? e.target.closest('[data-revoke]') : null;
        var ro = e.target.closest ? e.target.closest('[data-revoke-others]') : null;
        if (rv) { window.MAM_API.request('auth/revoke-session', { method: 'POST', body: { id: rv.getAttribute('data-revoke') } }).then(function (r) { render(r.sessions); }).catch(function () {}); }
        else if (ro) { window.MAM_API.request('auth/revoke-others', { method: 'POST', body: {} }).then(function (r) { render(r.sessions); }).catch(function () {}); }
      });
      load();
    },

    /** Patch the existing main.js API helper to add credentials and base path */
    init: function () {
      // window.MAM_API already adds same-origin credentials + auto CSRF.
      // Wire up logout / sidebar / footer year on every portal page.
      $$('[data-action=logout]').forEach(function (b) { on(b, 'click', function (e) { e.preventDefault(); window.MAM_PORTAL.logout(); }); });
      // Reveal collapsed rows for any pagedTbody() control (delegated, once).
      on(document, 'click', function (e) {
        var b = e.target.closest ? e.target.closest('[data-pg-more]') : null;
        if (!b) return;
        var id = b.getAttribute('data-pg-more');
        $$('[data-pg="' + id + '"]').forEach(function (tr) { tr.hidden = false; });
        var ctl = document.querySelector('[data-pg-ctl="' + id + '"]');
        if (ctl && ctl.parentNode) ctl.parentNode.removeChild(ctl);
      });
      window.MAM_PORTAL.sidebarToggle();
      window.MAM_PORTAL.notifications();
      $$('[data-year]').forEach(function (e) { e.textContent = new Date().getFullYear(); });
    },
  };
})();

/* ============================================================
   Portal theme toggle — light ⇄ dark, persisted.
   The pre-paint <head> script sets the initial data-portal-theme on
   <html>; this wires the sidebar control and keeps its label/icon in
   sync. Self-contained and delegated, so it works on every portal shell
   regardless of that page's boot sequence.
   ============================================================ */
(function () {
  'use strict';
  var root = document.documentElement;
  function current() { return root.getAttribute('data-portal-theme') === 'dark' ? 'dark' : 'light'; }
  function sync() {
    var dark = current() === 'dark';
    var btns = document.querySelectorAll('[data-action="theme-toggle"]');
    for (var i = 0; i < btns.length; i++) {
      var b = btns[i];
      var lbl = b.querySelector('[data-theme-label]');
      var ic = b.querySelector('i');
      if (lbl) { lbl.textContent = dark ? 'Light mode' : 'Dark mode'; }
      if (ic) { ic.className = dark ? 'fa-solid fa-sun' : 'fa-solid fa-moon'; }
      b.setAttribute('aria-pressed', dark ? 'true' : 'false');
    }
  }
  function apply(mode) {
    root.setAttribute('data-portal-theme', mode);
    try { localStorage.setItem('mam-portal-theme', mode); } catch (e) {}
    sync();
  }
  document.addEventListener('click', function (e) {
    var b = (e.target && e.target.closest) ? e.target.closest('[data-action="theme-toggle"]') : null;
    if (!b) { return; }
    e.preventDefault();
    apply(current() === 'dark' ? 'light' : 'dark');
  }, false);
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', sync, false);
  } else {
    sync();
  }
})();

/* ============================================================
   Display & access settings (Advanced Modernization §7.2, §7.4).
   Text size, dyslexia-friendly font, and a low-bandwidth mode that
   reduces motion and hides non-essential imagery. Persisted to
   localStorage; the pre-paint <head> script applies the classes on
   load so there is no flash. Self-contained + delegated.
   ============================================================ */
(function () {
  'use strict';
  var root = document.documentElement, KEY = 'mam-a11y', panel = null;
  function read() { try { return JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { return {}; } }
  function write(s) { try { localStorage.setItem(KEY, JSON.stringify(s)); } catch (e) {} }
  function apply(s) {
    root.classList.toggle('a11y-lowbw', !!s.lowbw);
    root.classList.toggle('a11y-dyslexia', !!s.dyslexia);
    root.classList.toggle('a11y-text-lg', s.textSize === 'lg');
    root.classList.toggle('a11y-text-xl', s.textSize === 'xl');
  }
  function esc(x) { return String(x == null ? '' : x).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function build() {
    var el = document.createElement('div');
    el.className = 'a11y-pop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-label', 'Display and access settings');
    el.innerHTML =
      '<div class="a11y-pop-head"><strong><i class="fa-solid fa-universal-access" aria-hidden="true"></i> Display &amp; access</strong>'
      + '<button type="button" class="a11y-x" data-a11y-close aria-label="Close">&times;</button></div>'
      + '<div class="a11y-row"><span>Text size</span><div class="a11y-seg" role="group" aria-label="Text size">'
      + '<button type="button" data-a11y="textSize" data-val="normal" style="font-size:.8rem">A</button>'
      + '<button type="button" data-a11y="textSize" data-val="lg" style="font-size:1rem">A+</button>'
      + '<button type="button" data-a11y="textSize" data-val="xl" style="font-size:1.2rem">A++</button></div></div>'
      + '<div class="a11y-row"><span>Dyslexia-friendly font</span><button type="button" class="a11y-switch" data-a11y="dyslexia" role="switch"><span class="track"><span class="knob"></span></span></button></div>'
      + '<div class="a11y-row"><span>Low-bandwidth mode</span><button type="button" class="a11y-switch" data-a11y="lowbw" role="switch"><span class="track"><span class="knob"></span></span></button></div>'
      + '<p class="a11y-note">Low-bandwidth reduces motion and hides non-essential images. All settings stay on this device.</p>';
    document.body.appendChild(el);
    return el;
  }
  function render() {
    if (!panel) return;
    var s = read();
    var segs = panel.querySelectorAll('[data-a11y="textSize"]');
    for (var i = 0; i < segs.length; i++) {
      var on = (segs[i].getAttribute('data-val') === (s.textSize || 'normal'));
      segs[i].classList.toggle('active', on);
      segs[i].setAttribute('aria-pressed', on ? 'true' : 'false');
    }
    ['dyslexia', 'lowbw'].forEach(function (k) {
      var b = panel.querySelector('[data-a11y="' + k + '"]');
      if (b) { b.classList.toggle('on', !!s[k]); b.setAttribute('aria-checked', s[k] ? 'true' : 'false'); }
    });
  }
  function open() { if (!panel) panel = build(); panel.classList.add('open'); render(); }
  function close() { if (panel) panel.classList.remove('open'); }
  document.addEventListener('click', function (e) {
    var t = e.target.closest ? e.target.closest('[data-action="a11y-menu"]') : null;
    if (t) { e.preventDefault(); if (panel && panel.classList.contains('open')) { close(); } else { open(); } return; }
    if (e.target.closest && e.target.closest('[data-a11y-close]')) { close(); return; }
    var c = e.target.closest ? e.target.closest('[data-a11y]') : null;
    if (c) {
      e.preventDefault();
      var s = read(), k = c.getAttribute('data-a11y');
      if (k === 'textSize') { s.textSize = c.getAttribute('data-val'); }
      else { s[k] = !s[k]; }
      write(s); apply(s); render(); return;
    }
    // click-away closes
    if (panel && panel.classList.contains('open') && !e.target.closest('.a11y-pop')) { close(); }
  }, false);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); }, false);
  apply(read()); // belt-and-braces if the pre-paint script was skipped
})();

/* ============================================================
   Continue where you left off (Advanced Modernization §4.10).
   Remembers the last tab per portal and, on a fresh visit with no
   explicit hash, restores it — so returning lands you where you were.
   Runs at parse time (before each portal's inline init reads the hash).
   ============================================================ */
(function () {
  'use strict';
  var key = 'mam-lasttab:' + location.pathname;
  function store() { if (location.hash && location.hash.length > 1) { try { localStorage.setItem(key, location.hash); } catch (e) {} } }
  if (!location.hash || location.hash.length <= 1) {
    try { var last = localStorage.getItem(key); if (last && /^#[a-z0-9-]+$/i.test(last)) { location.hash = last; } } catch (e) {}
  } else { store(); }
  window.addEventListener('hashchange', store, false);
})();

/* ============================================================
   Pins & favorites (Advanced Modernization §4.7).
   Per-device favourites (students, cohorts, …). window.MAM_PORTAL.pins
   exposes has/toggle/all; a delegated handler wires any [data-pin] star
   button (toggle + icon), and reflows lists tagged data-pin-reflow via a
   "mam:pins-changed" event so callers can re-sort pinned-first.
   ============================================================ */
(function () {
  'use strict';
  var KEY = 'mam-pins';
  function read() { try { return JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { return {}; } }
  function write(o) { try { localStorage.setItem(KEY, JSON.stringify(o)); } catch (e) {} }
  var api = {
    has: function (k) { return !!read()[k]; },
    toggle: function (k) { var o = read(); if (o[k]) { delete o[k]; } else { o[k] = 1; } write(o); return !!o[k]; },
    all: function () { return Object.keys(read()); },
  };
  if (window.MAM_PORTAL) { window.MAM_PORTAL.pins = api; }
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-pin]') : null;
    if (!b) { return; }
    e.preventDefault(); e.stopPropagation();
    var on = api.toggle(b.getAttribute('data-pin'));
    b.classList.toggle('pinned', on);
    b.setAttribute('aria-pressed', on ? 'true' : 'false');
    var i = b.querySelector('i'); if (i) { i.className = on ? 'fa-solid fa-star' : 'fa-regular fa-star'; }
    if (b.hasAttribute('data-pin-reflow')) { document.dispatchEvent(new CustomEvent('mam:pins-changed')); }
  }, false);
})();

/* ============================================================
   Milestone celebrations (Advanced Modernization §3.6).

   MAM_PORTAL.celebrate(kind, label) marks a moment worth marking: a badge,
   a streak, a certificate. It is deliberately ONE moment — a card that
   announces itself, holds, and leaves — not a permanent ornament, and not
   something that fires on every render.

   Two things it will not do:
     • It never animates for someone who asked not to be animated. Under
       prefers-reduced-motion the particles are never CREATED (not merely
       hidden), so there is nothing to composite.
     • It never fires twice for the same milestone. Callers pass a stable
       key to seenOnce(); the key is recorded per-device in localStorage, so
       returning to the page tomorrow does not replay yesterday's badge.

   Concurrent milestones queue rather than stack: three new badges are three
   sequential beats, not three cards overlapping in the same corner.
   ============================================================ */
(function () {
  'use strict';
  var SEEN_KEY = 'mam-ach-seen';
  var HOLD_MS  = 3200;
  var GAP_MS   = 420;
  var MAX_QUEUE = 3; // a backlog of ten badges is a list, not a celebration

  function reduced() {
    try { return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches; }
    catch (e) { return false; }
  }
  function readSeen() { try { return JSON.parse(localStorage.getItem(SEEN_KEY) || '{}') || {}; } catch (e) { return {}; } }
  function writeSeen(o) { try { localStorage.setItem(SEEN_KEY, JSON.stringify(o)); } catch (e) {} }

  /**
   * True the FIRST time a key is offered, false forever after. Records the
   * key as a side effect, so a caller can guard directly on it.
   */
  function seenOnce(key) {
    if (!key) { return false; }
    var o = readSeen();
    if (o[key]) { return false; }
    o[key] = 1; writeSeen(o);
    return true;
  }

  var KINDS = {
    badge:       { icon: 'award',            kicker: 'Achievement unlocked' },
    streak:      { icon: 'fire',             kicker: 'Streak milestone' },
    certificate: { icon: 'graduation-cap',   kicker: 'Certificate earned' },
    milestone:   { icon: 'star',             kicker: 'Milestone' }
  };

  var queue = [], running = false;

  function particles(host) {
    if (reduced()) { return; }
    var colors = ['#FCC647', '#EEA02A', '#F7B23A', '#FFF3D2'];
    for (var i = 0; i < 26; i++) {
      var p = document.createElement('span');
      p.className = 'mam-celebrate-particle';
      p.setAttribute('aria-hidden', 'true');
      var angle = (Math.PI * 2 * i) / 26 + Math.random() * 0.25;
      var dist  = 90 + Math.random() * 130;
      p.style.background = colors[i % colors.length];
      p.style.left = '50%';
      p.style.top  = '12vh';
      p.style.setProperty('--dx', (Math.cos(angle) * dist).toFixed(1) + 'px');
      p.style.setProperty('--dy', (Math.sin(angle) * dist + 60).toFixed(1) + 'px');
      p.style.setProperty('--rot', Math.round(Math.random() * 540 - 270) + 'deg');
      p.style.animationDelay = (Math.random() * 0.12).toFixed(2) + 's';
      host.appendChild(p);
    }
  }

  function show(item, done) {
    var meta = KINDS[item.kind] || KINDS.milestone;
    var host = document.createElement('div');
    host.className = 'mam-celebrate';
    // Polite, not assertive: this is good news, never an interruption worth
    // cutting across whatever the screen reader is already saying.
    host.setAttribute('role', 'status');
    host.setAttribute('aria-live', 'polite');

    var esc = (window.MAM_PORTAL && window.MAM_PORTAL.escapeHtml)
      ? window.MAM_PORTAL.escapeHtml
      : function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); };

    var card = document.createElement('div');
    card.className = 'mam-celebrate-card';
    card.innerHTML = '<div class="mam-celebrate-icon" aria-hidden="true"><i class="fa-solid fa-' + esc(meta.icon) + '"></i></div>'
      + '<div><div class="mam-celebrate-kicker">' + esc(meta.kicker) + '</div>'
      + '<div class="mam-celebrate-label">' + esc(item.label || '') + '</div></div>';

    particles(host);
    host.appendChild(card);
    document.body.appendChild(host);

    window.setTimeout(function () {
      card.classList.add('is-leaving');
      window.setTimeout(function () {
        if (host.parentNode) { host.parentNode.removeChild(host); }
        done();
      }, 360);
    }, HOLD_MS);
  }

  function pump() {
    if (running) { return; }
    var item = queue.shift();
    if (!item) { return; }
    running = true;
    show(item, function () {
      running = false;
      window.setTimeout(pump, GAP_MS);
    });
  }

  /** Mark a moment. Returns nothing; safe to call before the DOM settles. */
  function celebrate(kind, label) {
    if (!label) { return; }
    if (queue.length >= MAX_QUEUE) { return; }
    queue.push({ kind: kind || 'milestone', label: label });
    if (document.body) { pump(); }
    else { document.addEventListener('DOMContentLoaded', pump, { once: true }); }
  }

  if (window.MAM_PORTAL) {
    window.MAM_PORTAL.celebrate = celebrate;
    window.MAM_PORTAL.seenOnce  = seenOnce;
  }
})();
