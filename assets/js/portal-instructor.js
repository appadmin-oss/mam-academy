/* ─────────────────────────────────────────────────────────────────────────────
   MAM Academy — the instructor portal (redesign, 19 Sep 2026)

   Seven screens from the canonical design (`portals-mobile.dc.html`
   `data-phone="instructorv2"`, and `portals-desktop.dc.html`
   `data-portal="instructor"` for the rail): home · register · marking ·
   teachbacks · report · students · earnings.

   ── The rules this file is built around ─────────────────────────────────────

   1. **No inline styles, anywhere.** Every visual decision lives in
      `assets/css/portal-v2.css` as a named component. A template here that
      reached for `style="…"` would put a value the designer chose in a place
      nobody looks when they change it — which is how the previous portals ended
      up with three definitions of a card.

   2. **Never an optimistic tick** (design refusal 6). A write goes busy, then
      reports what actually happened. The register is the sharp case: each mark
      is its own request precisely so a dropped signal loses ONE mark rather
      than a register, and the screen says so in the design's own words.

   3. **The refusals are the server's, and this file does not re-derive them.**
      The Students screen renders the BAND and the SENTENCE the provider sends
      and has no branch that could compute a risk score; the audio-only marking
      rule is `show_video` from `GET /api/instructor/marking-sheet`, decided
      server-side, with the artifact URL withheld entirely from a technical-only
      sheet. A client-side flag is one devtools toggle away, and the instructor
      most likely to flip it is the one the control exists for.

   One request per screen — `GET /api/instructor/portal?screen=…`. The readers
   are on Nigerian mobile data, where six round trips to paint a dashboard is
   the difference between a screen that appears and one that unfolds.

   Extracted to its own file rather than inlined: the three legacy dashboards
   carry ~4,800 lines of inline `<script>` between them, which is why a change
   to one of them cannot be reviewed as a diff.
   ───────────────────────────────────────────────────────────────────────────── */
(function () {
  'use strict';

  var P   = window.MAM_PORTAL || {};
  var API = window.MAM_API;
  var esc = P.escapeHtml || function (s) { return String(s == null ? '' : s); };

  var S = {
    screen: 'home', home: null, sessionId: null,
    marking: null, sheet: null, marks: {}, comment: '',
    students: [], filter: '', reportStudent: null, busy: false
  };

  var $  = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  var main = $('#main');

  /* ── Small helpers ──────────────────────────────────────────────────────── */

  /* One clock everywhere: the academy's (Africa/Lagos), 12-hour, labelled
     WAT on a meta line. The narrow "Rest of today" column drops only the
     label, never the meridiem — it used to be 24-hour beside 12-hour cards
     on the same screen (UX quick win 25). */
  function fmtTime(v) { return P.timeLagos ? P.timeLagos(v) : ''; }
  function fmtClock(v) { return P.timeLagos ? P.timeLagos(v, { label: false }) : ''; }
  function fmtDate(v) { return P.dateLagos ? P.dateLagos(v) : ''; }
  function initials(name) {
    return String(name || '?').trim().split(/\s+/).slice(0, 2).map(function (w) { return w[0]; }).join('').toUpperCase();
  }
  function plural(n, one, many) { return n === 1 ? one : many; }
  function money(cents) {
    var v = (Number(cents) || 0) / 100;
    return '$' + v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  /* "Starts in 8 minutes" is the design's headline. The provider sends MINUTES,
     not a string, so a session already running reads as what it is rather than
     as a negative number or an error. */
  function startsIn(min) {
    var m = Number(min);
    if (isNaN(m)) return 'Scheduled';
    if (m > 90)  return 'Later today';
    if (m > 1)   return 'Starts in ' + m + ' minutes';
    if (m >= 0)  return 'Starts now';
    if (m > -90) return 'Started ' + Math.abs(m) + ' ' + plural(Math.abs(m), 'minute', 'minutes') + ' ago';
    return 'Earlier today';
  }

  var toastTimer = null;
  /* ⚠️ An ERROR is not a polite status, and it does not time out. The element
     is declared `role="status" aria-live="polite"`, which a screen reader
     queues until it is idle — right for "Saved", wrong for "that did not
     save". A failure is swapped to `alert`/assertive and stays until it is
     dismissed, because it is often the only record that the thing the reader
     pressed did not happen. Successes still clear themselves. */
  function toast(msg, tone) {
    var t = $('#toast'), bad = tone === 'bad';
    $('#toastText').textContent = msg;
    t.className = 'p-toast' + (tone ? ' is-' + tone : '');
    t.setAttribute('role', bad ? 'alert' : 'status');
    t.setAttribute('aria-live', bad ? 'assertive' : 'polite');
    var close = $('#toastClose');
    if (close) close.hidden = !bad;
    t.hidden = false;
    clearTimeout(toastTimer);
    if (!bad) toastTimer = setTimeout(function () { t.hidden = true; }, 5200);
  }

  /**
   * Every write on this portal goes through here.
   *
   * The control goes busy and STAYS busy until the server answers; there is no
   * branch that paints success before the response. That is design refusal 6,
   * and its reason is that a dishonest success state loses the record — an
   * instructor who saw a register tick and later finds it empty stops trusting
   * the screen, which is the one thing a register cannot afford.
   */
  function write(btn, req, onOk, okMsg) {
    if (S.busy) return;
    S.busy = true;
    var label = btn ? btn.innerHTML : null;
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-circle-notch p-spin" aria-hidden="true"></i> Saving…'; }
    req.then(function (r) {
      S.busy = false;
      if (btn) { btn.disabled = false; btn.innerHTML = label; }
      if (okMsg) toast(okMsg, 'good');
      if (onOk) onOk(r);
    }).catch(function (err) {
      S.busy = false;
      if (btn) { btn.disabled = false; btn.innerHTML = label; }
      var code = err && err.body ? (err.body.error || '') : '';
      var msg = (P.errText ? P.errText(err, WORDS[code] || 'That did not save.') : 'That did not save.');
      if (WORDS[code] && !(err && err.body && err.body.message)) msg = WORDS[code];
      /* A failure is written BESIDE the control that failed when that control
         is still on the page — a toast at the foot of the screen is a long way
         from the field an instructor has to fix. The toast is the fallback. */
      if (btn && document.contains(btn)) inlineErr(btn, msg); else toast(msg, 'bad');
    });
    if (btn) inlineErr(btn, '');
  }

  /* What this portal's own refusals MEAN, for the codes the shared translator
     (P.errText) does not know. The refusal is the server's; this only says it
     in a sentence an instructor can act on. A refusal that arrives with its own
     `message` (the announcement screen's "Not posted — …") keeps it. */
  var WORDS = {
    not_your_student: 'You do not teach this student, so the office will ask their own teacher.',
    note_required: 'Say in a sentence what to work on — the student reads it.',
    already_decided: 'The office has already decided on this piece.',
    invalid_current_password: 'That is not your current password.',
    weak_password: 'The new password needs at least 8 characters.',
    has_submissions: 'Somebody has handed this in, so it stays.',
    cohort_empty: 'Nobody is enrolled in that class yet.',
    not_clocked_in: 'Clock in first, then clock out.',
    invalid_url: 'A link has to start with https://',
    comment_required: 'Write the note first.',
    type_not_found: 'Choose a component.',
    drive_disabled: 'File upload is not switched on — paste a link instead.',
    upload_failed: 'That file did not upload. Try a smaller file, or paste a link.',
    student_not_in_session: 'That student is not in this class any more.',
    title_required: 'Give it a title.',
    criteria_required: 'Add at least one criterion.'
  };

  /**
   * An error beside the control, announced (`role="alert"`, which does not
   * time out). It goes into the nearest `[data-err-host]`'s own `.p-err` if the
   * markup put one there (a form's), or into one made for the purpose after
   * the control's container. `field` — the input to fix — gets `aria-invalid`
   * and focus; with no field, the control keeps focus. An empty message clears.
   */
  var errSeq = 0;
  function inlineErr(btn, msg, field) {
    if (!btn) return;
    var host = btn.closest('[data-err-host]') || btn.parentNode;
    if (!host) return;
    var el = host.querySelector('.p-err');
    if (!el) {
      if (!msg) return;
      el = document.createElement('p');
      el.className = 'p-err';
      host.appendChild(el);
    }
    if (!el.id) el.id = 'ierr-' + (++errSeq);
    el.setAttribute('role', 'alert');
    el.textContent = msg || '';
    el.hidden = !msg;
    if (msg) btn.setAttribute('aria-describedby', el.id); else btn.removeAttribute('aria-describedby');
    Array.prototype.forEach.call(host.querySelectorAll('[aria-invalid="true"]'), function (x) { x.removeAttribute('aria-invalid'); });
    if (msg && field) {
      field.setAttribute('aria-invalid', 'true');
      field.setAttribute('aria-describedby', el.id);
      field.focus();
    }
  }

  /* ⚠️ Focus moves on the PAINT, not on the navigation — every screen here
     fetches, so `go()` returns while `#main` still holds the previous screen.
     One-shot, because `paint()` also runs after a write (each register mark
     re-renders the roster) and pulling focus to the heading there would throw
     an instructor out of the row they are marking. */
  var pendingFocus = false;
  function paint(html) {
    main.innerHTML = html;
    if (P && P.topTitle) P.topTitle(main);
    /* Messages fills the whole area under the bar, as the artifact's .ms does as
       a direct child of .scroll: the page drops its padding and width cap. */
    main.classList.toggle('is-ms', !!main.querySelector(':scope > .ms'));
    /* The artifact's top bar names the page (its breadcrumb). */
    var cr = $('#crumb'), h = main.querySelector('.p-h1');
    if (cr) cr.textContent = CRUMB[S.screen] || (h && h.textContent.trim()) || cr.textContent;
    if (pendingFocus) {
      pendingFocus = false;
      var sc = $('#scroll'); if (sc) sc.scrollTop = 0;
      var head = main.querySelector('.p-h1') || main.querySelector('.p-back');
      if (head) { head.setAttribute('tabindex', '-1'); head.focus({ preventScroll: true }); }
    }
  }
  function loading(what) {
    return '<div class="p-empty"><i class="fa-solid fa-circle-notch p-spin" aria-hidden="true"></i><p>' + esc(what) + '</p></div>';
  }
  function empty(icon, text) {
    return '<div class="p-empty"><i class="fa-solid fa-' + icon + '" aria-hidden="true"></i><p>' + text + '</p></div>';
  }
  function h1(title, sub) {
    return '<h1 class="p-h1">' + esc(title) + '</h1>'
      + (sub ? '<p class="p-body p-lead">' + esc(sub) + '</p>' : '');
  }
  function backTo(screen, label) {
    return '<button type="button" class="p-ghost p-lead" data-screen="' + esc(screen) + '">'
      + '<i class="fa-solid fa-chevron-left" aria-hidden="true"></i>' + esc(label) + '</button>';
  }
  function errOf(err, fallback) {
    return esc(P.errText ? P.errText(err, fallback) : fallback);
  }
  function screenReq(screen, extra) {
    return API.request('instructor/portal?screen=' + screen + (extra || ''), { method: 'GET' });
  }

  /* ── 1 · Home ───────────────────────────────────────────────────────────── */

  /* Today (2026-12 prototype, `#teach/today`): the class comes first — one dark
     card for the next class with the checks that say whether it is ready — then
     at most three jobs, then the week. Everything is read from the HOME payload
     (`mam_iportal_home()`); a check the academy keeps no record of (a lesson
     plan's review) is not shown, rather than guessed. */
  function renderHome() {
    paint(loading('Loading today…'));
    screenReq('home').then(function (d) {
      S.home = d;
      var n = d.next, c = n || d.soon;
      var first = String((d.me && d.me.name) || '').split(' ')[0];
      var hr = Number(d.hour);
      var greet = hr < 12 ? 'Good morning' : (hr < 17 ? 'Good afternoon' : 'Good evening');
      var away = d.soon ? Number(d.soon.days_away) : 0;
      var when = n ? 'next class today'
        : (d.soon ? 'next class in ' + away + ' ' + plural(away, 'day', 'days') : 'no classes booked');
      var html = '<div class="i-today"><header class="i-today-h"><h1 class="p-h1">' + esc(greet + (first ? ', ' + first : '')) + '</h1>'
        + '<p class="i-today-date">' + esc(dayLabel(d.today) + ' · ' + when) + '</p></header>';

      if (c) {
        if (n) S.sessionId = Number(n.id);
        var place = c.mode === 'online' ? 'Google Meet' : (c.room || '');
        /* 24-hour, as the prototype and the week below: the Lagos wall clock the server sent. */
        var meta = [dayLabel(String(c.scheduled_at || '').slice(0, 10)) + ' · ' + String(c.scheduled_at || '').slice(11, 16), place]
          .filter(Boolean).join(' · ');
        var ready = (d.readiness || []).map(function (r) {
          return '<li class="' + (r.ok ? 'is-ok' : 'is-no') + '">' + lucide(r.ok ? 'circle-check' : 'circle-dashed') + esc(r.text) + '</li>';
        }).join('');
        html += '<section class="i-hero" aria-label="Your next class">'
          + '<div class="i-hero-main"><span class="i-hero-k">Next class</span><h2 class="i-hero-title">' + esc(c.cohort_title || c.title || 'Your next class') + '</h2>'
          + '<p class="i-hero-meta">' + esc(meta) + '</p>'
          + (c.title && c.title !== c.cohort_title ? '<p class="i-hero-topic">' + esc(c.title) + '</p>' : '') + '</div>'
          + (ready ? '<ul class="i-ready">' + ready + '</ul>' : '')
          /* The artifact's drawing of the class's instrument (`td2-ill`). */
          + '<img class="i-hero-ill" src="/assets/img/draw/draw-' + drawOf(c.course_name || c.cohort_title) + '.svg" alt="" aria-hidden="true" width="190" height="143">'
          + '<div class="i-hero-acts">'
          + (n ? '<button type="button" class="is-primary" data-screen="register" data-session="' + esc(n.id) + '">'
            + (n.register_taken ? 'Open the register' : 'Take the register') + '</button>' : '')
          + '<button type="button" class="is-second" data-screen="cohort" data-arg="' + esc(c.cohort_id) + '">Open the class</button>'
          + '</div></section>';
      }

      var acts = d.actions || [];
      var tasks = acts.slice(0, 3).map(taskRow).join('');
      var week = (d.week || []).map(function (day) {
        var ss = (day.sessions || []).map(function (s) {
          return '<button type="button" class="i-day-s" data-screen="cohort" data-arg="' + esc(s.cohort_id) + '">'
            + esc(s.time + ' ' + String(s.title || 'Class').split(' · ')[0]) + '</button>';
        }).join('');
        return '<div class="i-day' + (day.today ? ' is-today' : '') + '">'
          + '<span class="i-day-dow">' + esc(day.today ? 'Today' : day.dow) + '</span>'
          + '<span class="i-day-n">' + esc(day.day) + '</span>'
          + (ss || '<span class="i-day-free">Free</span>') + '</div>';
      }).join('');
      html += '<div class="i-today-grid">'
        + '<section aria-labelledby="iThree"><div class="i-sh"><h3 id="iThree">Three things</h3>'
        + '<span>' + acts.length + ' in all</span></div>'
        + (tasks || '<p class="i-alldone"><i class="fa-solid fa-circle-check" aria-hidden="true"></i>All done. Enjoy the evening.</p>')
        + '</section>'
        + '<section aria-labelledby="iWeek"><div class="i-sh"><h3 id="iWeek">This week</h3>'
        + '<button type="button" class="i-link" data-screen="classes">Timetable</button></div>'
        + '<div class="i-week">' + week + '</div></section></div></div>';
      paint(html);
    }).catch(function (err) { paint(empty('triangle-exclamation', errOf(err, 'Could not load today.'))); });
  }

  /* The artifact's icons on Today (Lucide, ISC), inline, as it draws them. */
  var LUCIDE = {
    'circle-check': '<circle cx="12" cy="12" r="10"></circle><path d="m9 12 2 2 4-4"></path>',
    'circle-dashed': '<path d="M10.1 2.182a10 10 0 0 1 3.8 0"></path><path d="M13.9 21.818a10 10 0 0 1-3.8 0"></path><path d="M17.609 3.721a10 10 0 0 1 2.69 2.7"></path><path d="M2.182 13.9a10 10 0 0 1 0-3.8"></path><path d="M20.279 17.609a10 10 0 0 1-2.7 2.69"></path><path d="M21.818 10.1a10 10 0 0 1 0 3.8"></path><path d="M3.721 6.391a10 10 0 0 1 2.7-2.69"></path><path d="M6.391 20.279a10 10 0 0 1-2.69-2.7"></path>',
    'clipboard-check': '<rect width="8" height="4" x="8" y="2" rx="1" ry="1"></rect><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path><path d="m9 14 2 2 4-4"></path>',
    'pen-line': '<path d="M12 20h9"></path><path d="M16.376 3.622a1 1 0 0 1 3.002 3.002L7.368 18.635a2 2 0 0 1-.855.506l-2.872.838a.5.5 0 0 1-.62-.62l.838-2.872a2 2 0 0 1 .506-.854z"></path>',
    'messages-square': '<path d="M14 9a2 2 0 0 1-2 2H6l-4 4V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2z"></path><path d="M18 9h2a2 2 0 0 1 2 2v11l-4-4h-6a2 2 0 0 1-2-2v-1"></path>',
    'notebook-pen': '<path d="M13.4 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-7.4"></path><path d="M2 6h4"></path><path d="M2 10h4"></path><path d="M2 14h4"></path><path d="M2 18h4"></path><path d="M21.378 5.626a1 1 0 1 0-3.004-3.004l-5.01 5.012a2 2 0 0 0-.506.854l-.837 2.87a.5.5 0 0 0 .62.62l2.87-.837a2 2 0 0 0 .854-.506z"></path>',
    'key-round': '<path d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z"></path><circle cx="16.5" cy="7.5" r=".5" fill="currentColor"></circle>'
  };
  function lucide(name) {
    return '<svg class="ac-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (LUCIDE[name] || '') + '</svg>';
  }

  /* Which of the artifact's drawings a class gets, as the prototype picks it
     (Piano · Guitar · Drums · Voice · Theory, anything else the notes). */
  function drawOf(name) {
    var n = String(name || '').toLowerCase();
    return /piano|keyboard/.test(n) ? 'piano' : /guitar|bass/.test(n) ? 'guitar' : /drum|percussion/.test(n) ? 'drums'
      : /voice|vocal|sing/.test(n) ? 'mic' : /theory/.test(n) ? 'metronome' : 'notes';
  }

  /* "Tue 8 Dec" from a Lagos date (YYYY-MM-DD). Built in UTC from the parts, so
     the reader's own clock cannot move it to another day. */
  function dayLabel(ymd) {
    var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(ymd || ''));
    if (!m) return '';
    var dt = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3]));
    return ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][dt.getUTCDay()] + ' ' + (+m[3]) + ' '
      + ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][+m[2] - 1];
  }

  /* One job. A BUTTON when the provider names a screen and a plain row when it
     does not — a control that looks tappable and does nothing is how a queue
     stops being believed. The minutes are the provider's estimate, said "~". */
  function taskRow(a) {
    var to = a.screen && SCREENS[a.screen] ? a.screen : null;
    var late = !!a.overdue || Number(a.overdue_days) > 0;
    /* The prototype's icon for each job (tActions in its teach2.js). */
    var ico = a.kind === 'password' ? 'key-round' : (a.kind === 'register' ? 'clipboard-check'
      : (a.kind === 'marking' ? 'pen-line' : (a.kind === 'teachbacks' ? 'messages-square' : 'notebook-pen')));
    var est = (late ? 'Overdue · ' : '') + (a.est_min ? '~' + a.est_min + ' min' : '');
    var inner = '<span class="i-task-ico' + (late ? ' is-bad' : '') + '">' + lucide(ico) + '</span>'
      + '<span class="i-task-main"><b>' + esc(a.label || '') + '</b>'
      + (a.detail ? '<small>' + esc(a.detail) + '</small>' : '') + '</span>'
      + (est ? '<em class="i-task-est">' + esc(est) + '</em>' : '');
    return to
      ? '<button type="button" class="i-task" data-screen="' + esc(to) + '"'
        + (a.arg != null ? ' data-arg="' + esc(a.arg) + '"' : '') + '>' + inner + '</button>'
      : '<div class="i-task">' + inner + '</div>';
  }

  /* ── 2 · Register ───────────────────────────────────────────────────────── */

  var MARKS = [['present', 'Present'], ['late', 'Late'], ['absent', 'Absent']];

  function renderRegister(sessionId) {
    if (sessionId) S.sessionId = Number(sessionId);
    paint(loading('Loading the register…'));
    screenReq('register', S.sessionId ? '&session=' + encodeURIComponent(S.sessionId) : '')
      .then(function (d) {
        if (!d.session) { paint(h1('Register') + empty('calendar-xmark', 'No class to take a register for just now.')); return; }
        S.sessionId = Number(d.session.id);
        /* Under `enforce`, an uncleared teacher of a class with children gets no
           roster (vetting.php). Said in words — an empty register reads as a class
           nobody is enrolled in. */
        if (d.refused) { paint(h1('Register', d.session.cohort_title || '') + empty('lock', esc(d.save_notice))); return; }
        var sub = [d.session.cohort_title, fmtTime(d.session.scheduled_at),
                   (d.total + ' ' + plural(d.total, 'student', 'students'))].filter(Boolean).join(' · ');
        /* ⚠️ "Saved N of M" was a `<button class="p-primary">` with NO handler
           anywhere — a dead control, and the most prominent thing on the
           screen. It is a READOUT: each mark saves on its own, so there is
           nothing to press, and dressing the progress figure as the primary
           action made the one real action ("All present") look secondary to
           it. Now a status with a bar, beside the action. */
        var pct = d.total > 0 ? Math.round(d.marked / d.total * 100) : 0;
        paint(h1('Register', sub)
          + '<div class="i-regbar p-lead">'
          + '<button type="button" class="p-outline" id="allPresent">All present</button>'
          /* The online class: the call itself counts who was there and for how
             long (live-classes.php); "Take the register from the call" is on that page. */
          + '<a class="p-outline" href="/portal/live.html?session=' + esc(S.sessionId) + '"><i class="fa-solid fa-video" aria-hidden="true"></i> Online class</a>'
          + '<div class="i-saved" role="status">'
          +   '<span class="p-caption"><b class="p-num">' + d.marked + ' of ' + d.total + '</b> marked</span>'
          +   '<span class="p-bar"><span class="' + (d.marked === d.total ? 'is-strong' : 'is-secure')
          +     '" data-pct="' + pct + '"></span></span>'
          + '</div>'
          + '</div>'
          + '<section class="p-card is-flush">' + (d.roster || []).map(rosterRow).join('') + '</section>'
          + '<div class="p-notice p-gap-t"><i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i>'
          + '<span>' + esc(d.save_notice) + '</span></div>');
      })
      .catch(function (err) { paint(h1('Register') + empty('triangle-exclamation', errOf(err, 'Could not load the register.'))); });
  }

  function rosterRow(r) {
    var st = r.status || '';
    var absent = st === 'absent' || st === 'unauthorised' || st === 'excused';
    /* "Checked herself in, 3:58 PM" — a mark the instructor did not make must
       not look like one they did. */
    var note = r.self_checked ? 'Checked in at ' + fmtTime(r.checked_in_at)
      : (st === 'late' && r.checked_in_at) ? 'Arrived ' + fmtTime(r.checked_in_at)
      : r.notes ? r.notes
      : r.marked ? 'Marked' : 'Not marked';
    if (r.guest) note = 'Make-up from another group · ' + note;
    return '<div class="i-roster-row" data-student="' + esc(r.student_id) + '">'
      + '<div class="i-roster-head"><div class="p-row-main">'
      + '<div class="p-name">' + esc(r.name) + '</div>'
      + '<div class="p-caption' + (r.self_checked ? ' p-good' : '') + '">' + esc(note) + '</div>'
      + '</div></div>'
      + '<div class="i-marks" role="group" aria-label="Attendance for ' + esc(r.name) + '">'
      + MARKS.map(function (m) {
        return '<button type="button" data-mark="' + m[0] + '" data-student="' + esc(r.student_id) + '"'
          + ' aria-pressed="' + (st === m[0] || (m[0] === 'absent' && absent) ? 'true' : 'false') + '">' + m[1] + '</button>';
      }).join('') + '</div>'
      /* The second question is asked only once the first is answered "absent" —
       * authorised vs unauthorised is meaningless for a student who was there. */
      + (absent
        ? '<div class="i-auth" role="group" aria-label="Was the absence authorised for ' + esc(r.name) + '">'
          + '<button type="button" data-auth="excused" data-student="' + esc(r.student_id) + '" aria-pressed="' + (st === 'excused' ? 'true' : 'false') + '">Authorised</button>'
          + '<button type="button" data-auth="unauthorised" data-student="' + esc(r.student_id) + '" aria-pressed="' + (st === 'unauthorised' ? 'true' : 'false') + '">Unauthorised</button>'
          + '</div>'
        : '')
      + collectLine(r)
      + '</div>';
  }

  /* Each mark is its OWN request. That is not a performance choice — it is what
     makes the design's promise true ("a dropped signal can't lose the register"). */
  function markOne(btn, studentId, status) {
    write(btn, API.request('instructor/session-attendance', {
      method: 'POST',
      body: { session_id: S.sessionId, student_id: Number(studentId), status: status }
    }), function () { renderRegister(S.sessionId); });
  }

  /* ── 3 · Marking ────────────────────────────────────────────────────────── */

  function renderMarking() {
    paint(loading('Loading the marking queue…'));
    screenReq('marking').then(function (d) {
      S.marking = d;
      var q = d.queue || [], lq = d.lessons || [], xq = d.exams || [], sq = d.spaces || [];
      if (!q.length && !lq.length && !xq.length && !sq.length) { paint(h1('Marking') + empty('circle-check', 'Nothing waiting to be marked.')); return; }
      if (!q.length) {
        var other = lq.length + xq.length + sq.length;
        paint(h1('Marking', other + ' ' + plural(other, 'item', 'items') + ' waiting, oldest first') + lessonMarking(lq) + examMarking(xq) + spaceMarking(sq));
        return;
      }
      paint(h1('Marking', q.length + ' ' + plural(q.length, 'performance', 'performances') + ' waiting, oldest first')
        + lessonMarking(lq) + examMarking(xq) + spaceMarking(sq)
        + '<section class="p-card is-flush"><div class="p-rows">'
        + q.map(function (s) {
          var sub = [s.title, s.days != null ? s.days + 'd waiting' : null].filter(Boolean).join(' · ');
          return '<button type="button" class="p-row" data-sheet-mark="' + esc(s.id) + '">'
            + '<span class="p-avatar" aria-hidden="true">' + esc(initials(s.student_name)) + '</span>'
            + '<span class="p-row-main"><span class="p-title">' + esc(s.student_name) + '</span>'
            + (sub ? '<span class="p-caption">' + esc(sub) + '</span>' : '') + '</span>'
            + (s.second_marker ? '<span class="p-chip">2nd marker</span>' : '')
            + '<i class="fa-solid fa-chevron-right p-row-go" aria-hidden="true"></i></button>';
        }).join('')
        + '</div></section>'
        + '<div class="p-notice p-gap-t"><i class="fa-solid fa-headphones" aria-hidden="true"></i>'
        + '<span>' + esc(d.audio_only_notice) + '</span></div>');
    }).catch(function (err) { paint(h1('Marking') + empty('triangle-exclamation', errOf(err, 'Could not load the queue.'))); });
  }

  /**
   * Work handed in to a class space (api/modules/community/lib/spaces.php) from
   * the classes this teacher teaches. The mark is the space's own review — the
   * same record the space shows — so it posts to /api/spaces, not a copy.
   */
  function spaceMarking(sq) {
    if (!sq.length) return '';
    return '<h2 class="p-label p-gap-t">Class space work</h2>' + sq.map(function (w) {
      var sub = [w.space_title, w.submitted_at ? 'handed in ' + String(w.submitted_at).slice(0, 10) : null].filter(Boolean).join(' · ');
      return '<section class="p-card i-lsn" data-space-card="' + esc(w.id) + '">'
        + '<div class="p-title">' + esc(w.student_name || 'A student') + ' — ' + esc(w.task_title || 'Handed-in work') + '</div>'
        + (sub ? '<p class="p-caption">' + esc(sub) + '</p>' : '')
        + '<div class="i-lsn-row p-gap-t"><label class="p-field"><span>' + esc('Mark out of ' + w.max_score) + '</span>'
        + '<input type="number" inputmode="numeric" min="0" max="' + esc(w.max_score) + '" step="1" data-space-score></label></div>'
        + '<label class="p-field p-gap-t"><span>What you would say to them</span><textarea maxlength="3000" data-space-feedback></textarea></label>'
        + '<button type="button" class="p-primary" data-space-mark="' + esc(w.id) + '">Save the mark</button></section>';
    }).join('');
  }

  /**
   * Written answers to lesson questions (api/modules/learning/lib/lessons.php). Each attempt is
   * a card: the question, what a good answer looks like, the student's answer
   * and a mark out of the question's worth. Only the questions a person marks
   * arrive here — multiple choice and put-in-order were marked by the server
   * and are not the teacher's to change.
   */
  function lessonMarking(lq) {
    if (!lq.length) return '';
    return '<h2 class="p-label p-gap-t">Lesson answers</h2>' + lq.map(function (a) {
      return '<section class="p-card i-lsn" data-lsn-card="' + esc(a.progress_id) + '">'
        + '<div class="p-title">' + esc(a.student_name) + '</div>'
        + '<p class="p-caption">' + esc([a.course_name, 'Week ' + a.week + ' · ' + a.title].join(' · ')) + '</p>'
        + a.items.map(function (it) {
          var ans = it.answer == null ? '' : String(it.answer);
          var shown = it.kind === 'evidence' && /^https:\/\//i.test(ans)
            ? '<a href="' + esc(ans) + '" target="_blank" rel="noopener">Open the recording or photo</a>'
            : esc(ans);
          return '<div class="i-lsn-item p-gap-t" data-check="' + esc(it.check_id) + '">'
            + '<div class="p-label">' + esc(it.prompt) + '</div>'
            + (it.rubric ? '<p class="p-caption">' + esc('A good answer: ' + it.rubric) + '</p>' : '')
            + '<p class="p-body i-lsn-ans">' + shown + '</p>'
            /* The assistant's mark is a suggestion the teacher can change; a
               held answer is one a person must read — say which, plainly. */
            + (it.held ? '<p class="p-notice is-warn"><i class="fa-solid fa-shield-heart" aria-hidden="true"></i><span>Held for a person to read: the words may be about the child\'s safety. The safeguarding lead has been told.</span></p>' : '')
            + (it.ai_awarded != null ? '<p class="p-caption">' + esc('The assistant gave ' + it.ai_awarded + ' of ' + it.points + ' — change it if you disagree.') + '</p>' : '')
            + '<div class="i-lsn-row"><label class="p-field"><span>' + esc('Mark out of ' + it.points) + '</span>'
            + '<input type="number" inputmode="decimal" min="0" max="' + esc(it.points) + '" step="0.5" data-award' + (it.ai_awarded != null ? ' value="' + esc(it.ai_awarded) + '"' : '') + '></label>'
            + '<label class="p-field"><span>A line for the student (optional)</span><input type="text" maxlength="1000" data-comment></label></div></div>';
        }).join('')
        + '<label class="p-field p-gap-t"><span>A note on the whole attempt (optional)</span><textarea maxlength="2000" data-feedback></textarea></label>'
        + '<button type="button" class="p-primary" data-lsn-mark="' + esc(a.progress_id) + '">Save the marks</button></section>';
    }).join('');
  }

  /**
   * Grade entry for one submission.
   *
   * ⚠️ `show_video` and the artifact URL are the SERVER's. A technical-only
   * sheet arrives with no artifact URL at all — the video is not hidden here,
   * it was never sent. Nothing in this function may re-derive either.
   */
  function renderGrade(submissionId) {
    paint(loading('Loading the marking sheet…'));
    API.request('instructor/marking-sheet?submission=' + encodeURIComponent(submissionId), { method: 'GET' })
      .then(function (sheet) {
        S.sheet = sheet; S.marks = {}; S.comment = '';
        var crit = sheet.criteria || [];
        /* Technical criteria come first — the server sorts them that way so the
           technical marks are committed before the video is ever shown. The
           first one is therefore the one being marked now. */
        var first = crit[0];
        var showVideo = !!(first && first.show_video);

        var html = backTo('marking', 'Marking')
          + '<h1 class="p-h1">Grade entry</h1>'
          + '<p class="p-body p-lead">' + esc([sheet.student_name, sheet.title].filter(Boolean).join(' · ')) + '</p>'
          + '<div class="p-stack">';

        /* The player, and the sentence that makes the control legible rather
           than a malfunction. Both are constants from the server. */
        /* ⚠️ The heading states what is ACTUALLY being played, and it is read off
           the criterion the server put first — not off "does any criterion
           allow video", which said "Audio and video" directly above a notice
           explaining that the video was hidden. The notice only prints when the
           control is in force; a bias control that appears beside video the
           marker can see reads as a malfunction. */
        html += '<section class="p-card">'
          + '<div class="p-line p-lead"><span class="p-title">'
          + (showVideo ? 'Audio and video' : 'Listen without the video') + '</span></div>'
          + '<div class="i-player">'
          + '<button type="button" class="i-play" id="gradePlay" aria-label="Play the performance">'
          + '<i class="fa-solid fa-play" aria-hidden="true"></i></button>'
          + '<div class="p-row-main"><div class="i-wave" aria-hidden="true"></div>'
          + '<div class="p-caption p-num">'
          + (!sheet.artifact_url ? 'withheld for this criterion' : (showVideo ? 'audio and video' : 'audio only'))
          + '</div></div></div>'
          + (showVideo ? '' : '<p class="p-meta p-gap-t">' + esc(sheet.audio_only_notice || '') + '</p>')
          /* The recording as SOUND only: an <audio> element plays a video file's
             sound and shows no picture, so the audio-only control holds. It is
             present only when the server sent the artifact at all. */
          + (sheet.artifact_url ? '<audio id="gradeAudio" preload="none" src="' + esc(sheet.artifact_url) + '"></audio>' : '')
          + '</section>';

        html += analysisHtml(sheet.analysis, !!sheet.artifact_url);

        S.critIdx = 0;
        html += '<div id="critArea">' + critAreaHtml() + '</div>';

        html += '<section class="p-card">'
          + '<div class="p-field"><label for="gradeComment">Comment to the student</label>'
          + '<textarea id="gradeComment" rows="3" placeholder="What to do next, not what went wrong"></textarea></div>'
          + '<div class="p-card-foot">'
          + '<div class="p-line"><span class="p-row-main"><span class="p-title">Send to a second marker</span>'
          + '<span class="p-caption">' + esc(sheet.second_marker
              ? 'This one is double-marked — 1 in 8 is, to check agreement'
              : '1 in 8 is double-marked to check agreement') + '</span></span></div>'
          + '</div>'
          + '<p class="p-error" id="gradeErr" role="alert" hidden></p>'
          + '<button type="button" class="p-action p-primary p-gap-t" id="gradeSave">Save and open the next student</button>'
          + '<p class="p-meta p-gap-t">' + esc(sheet.publication_notice || '') + '</p>'
          + '</section></div>';
        paint(html);
      })
      .catch(function (err) { paint(backTo('marking', 'Marking') + empty('triangle-exclamation', errOf(err, 'Could not open the marking sheet.'))); });
  }

  /* Video analysis (video-analysis.php): OBSERVATIONS from the worker, never a
     mark — the panel says so in its own words, from the server. Times seek the
     sound; there is no picture here, so the audio-only control still holds.
     Nothing on the panel is a number about the child: no score field exists. */
  function analysisHtml(a, canSeek) {
    if (!a) return '';
    var head = '<div class="p-card-head"><h2 class="p-label">Analysis (observations, not a mark)</h2></div>';
    var note = '<p class="p-meta i-pad">' + esc(a.notice || 'Suggestions for you. Nothing here is a mark.') + '</p>';
    if (a.status === 'skipped') return '<section class="p-card is-flush">' + head + '<p class="p-body i-pad">Not analysed. ' + esc(a.reason || '') + '</p></section>';
    if (a.status !== 'done') return '<section class="p-card is-flush">' + head
      + '<p class="p-body i-pad">' + esc(a.status === 'failed' ? 'The analysis could not be finished for this recording.' : 'Waiting for the analysis. It usually arrives within a few minutes of the hand-in.') + '</p></section>';
    if (a.held) return '<section class="p-card is-flush">' + head
      + '<p class="p-body i-pad">Nothing to show here: something said in the recording was passed to the safeguarding officer, and no observations were kept.</p></section>';
    var obs = a.observations || [];
    /* The worker's "where" already names the time range (and the bars, when it
       could count them); the start/end seconds are what a seek needs. */
    var at = function (o) {
      if (o.where) return o.where;
      return o.start_s == null ? '' : mmss(o.start_s) + (o.end_s != null ? '–' + mmss(o.end_s) : '');
    };
    var rows = obs.length ? obs.map(function (o) {
      var when = at(o);
      var inner = '<span class="p-row-main"><span class="p-title">' + esc(o.observation) + '</span>'
        + (o.suggestion ? '<span class="p-caption">Try: ' + esc(o.suggestion) + '</span>' : '')
        + (when ? '<span class="p-caption p-num">' + esc(when) + '</span>' : '') + '</span>';
      return canSeek && o.start_s != null
        ? '<button type="button" class="p-row" data-va-seek="' + esc(o.start_s) + '">' + inner + '<span class="p-sr"> — play from here</span></button>'
        : '<div class="p-row">' + inner + '</div>';
    }).join('') : '<p class="p-body i-pad">Nothing stood out in the measurements.</p>';
    var tools = a.tools || {};
    var tl = Object.keys(tools).slice(0, 8).map(function (k) { return k + ' ' + tools[k]; }).join(' · ');
    return '<section class="p-card is-flush" aria-labelledby="vaHead">' + head.replace('<h2 class="p-label">', '<h2 class="p-label" id="vaHead">')
      + note + '<div class="p-rows">' + rows + '</div>'
      + (tl ? '<p class="p-caption i-pad">Made with ' + esc(tl) + '</p>' : '') + '</section>';
  }

  /* Every criterion on the sheet is markable here, one card at a time, in the
     server's order. The list underneath says what each one holds — a mark,
     "Not assessed", or nothing yet — and opens it. Before this only the first
     criterion had a card, so the other three could never be marked at all. */
  function critAreaHtml() {
    var crit = (S.sheet && S.sheet.criteria) || [];
    var cur = crit[S.critIdx || 0];
    var html = cur ? criterionCard(cur) : '';
    if (crit.length > 1) {
      html += '<section class="p-card is-flush"><div class="p-rows">'
        + crit.map(function (c, i) {
          var has = Object.prototype.hasOwnProperty.call(S.marks, c.key);
          var state = !has ? 'Not marked yet' : (S.marks[c.key] == null ? 'Not assessed' : S.marks[c.key] + ' of ' + c.max);
          return '<button type="button" class="p-row" data-crit-go="' + i + '"'
            + (i === (S.critIdx || 0) ? ' aria-current="true"' : '') + '>'
            + '<span class="p-row-main"><span class="p-title">' + esc(c.label) + '</span>'
            + '<span class="p-caption">' + esc(c.show_video ? 'Video shown for this one' : 'Audio only') + '</span></span>'
            + '<span class="p-caption">' + esc(state) + '</span></button>';
        }).join('') + '</div></section>';
    }
    return html;
  }
  function paintCrit() {
    var area = document.getElementById('critArea');
    if (!area) return;
    area.innerHTML = critAreaHtml();
    var cur = ((S.sheet && S.sheet.criteria) || [])[S.critIdx || 0];
    if (cur && Object.prototype.hasOwnProperty.call(S.marks, cur.key)) {
      var v = S.marks[cur.key];
      var btns = Array.prototype.slice.call(area.querySelectorAll('[data-band]'));
      var pick = null;
      btns.forEach(function (b) {
        if (v == null) { if (b.dataset.band === 'none') pick = b; return; }
        if (b.dataset.band !== 'none' && Number(b.dataset.lo) <= v && (!pick || Number(b.dataset.lo) > Number(pick.dataset.lo))) pick = b;
      });
      btns.forEach(function (b) { b.setAttribute('aria-pressed', b === pick ? 'true' : 'false'); });
      var mv = document.getElementById('markVal');
      if (mv) mv.textContent = v == null ? '—' : String(v);
    }
  }

  function criterionCard(c) {
    /* `mam_marking_bands()` returns DESCENDING — Distinction first — because
       `mam_marking_band_of()` walks it to find the first band a score reaches,
       and that order is load-bearing there. The design reads left-to-right as
       Pass · Merit · Distinction, so the copy is sorted here rather than the
       lib being reordered under its own lookup. */
    var bands = (c.bands || []).slice().sort(function (a, b) { return Number(a.low) - Number(b.low); });
    return '<section class="p-card" data-crit="' + esc(c.key) + '">'
      + '<div class="p-line p-lead"><span class="p-name">' + esc(c.label) + '</span>'
      + '<span class="p-caption">out of ' + esc(c.max) + '</span></div>'
      + '<div class="i-bands" role="group" aria-label="Band for ' + esc(c.label) + '">'
      + bands.map(function (b) {
        return '<button type="button" data-band="' + esc(b.band) + '" data-lo="' + esc(b.low) + '"'
          + ' aria-pressed="false">' + esc(b.label) + '<br>' + esc(b.low) + '–' + esc(b.high) + '</button>';
      }).join('')
      /* "Not assessed" is NOT a fourth grade — it is the absence of one, and a
         real 0 is an assessment where not marking is not. */
      + '<button type="button" class="is-none" data-band="none" aria-pressed="false">Not<br>assessed</button>'
      + '</div>'
      + '<div class="i-desc" id="critDesc">Choose a band to see its descriptor.</div>'
      + '<div class="i-step"><span class="p-body">Mark</span>'
      + '<button type="button" data-step="-1" aria-label="One mark lower">−</button>'
      + '<span class="i-step-val" id="markVal" aria-live="polite">—</span>'
      + '<button type="button" data-step="1" aria-label="One mark higher">+</button></div>'
      + '</section>';
  }

  /* ── 4 · Teach-backs ────────────────────────────────────────────────────── */

  function renderTeachbacks() {
    paint(loading('Loading teach-backs…'));
    screenReq('teachbacks').then(function (d) {
      var q = d.queue || [];
      if (!q.length) {
        paint(h1('Teach-backs') + empty('circle-check', 'Nothing waiting.')
          + '<div class="p-notice p-gap-t"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>' + esc(d.notice) + '</span></div>');
        return;
      }
      var first = q[0];
      paint(h1('Teach-backs', q.length + ' waiting · about two minutes each')
        + '<div class="p-stack">'
        + '<section class="p-card is-focus" data-tb="' + esc(first.id) + '">'
        + '<div class="p-who p-lead"><span class="p-avatar" aria-hidden="true">' + esc(initials(first.student_name)) + '</span>'
        + '<span class="p-who-main"><span class="p-name">' + esc(first.student_name) + '</span>'
        + '<span class="p-caption">' + esc([first.week_label, first.topic].filter(Boolean).join(' · ')) + '</span></span></div>'
        + '<div class="i-player p-lead"><button type="button" class="i-play" aria-label="Play the recording">'
        + '<i class="fa-solid fa-play" aria-hidden="true"></i></button>'
        + '<div class="i-wave p-row-main" aria-hidden="true"></div></div>'
        + (first.self_checks ? '<div class="i-desc p-lead"><div class="p-label">They told you</div>'
            + '<div class="p-body">' + esc(first.self_checks) + '</div></div>' : '')
        + '<div class="p-title p-lead">Did the explanation hold up?</div>'
        + '<div class="i-bands" role="group" aria-label="How the explanation held up">'
        /* The design asks "Did the explanation hold up?" in three words; the
           server's vocabulary is `MAM_TEACHBACK_DECISIONS`. The mapping is
           stated once, here, rather than the words being changed to match the
           column or the column being widened to match the words. */
        + [['more_prep', 'Not yet'], ['clarify', 'Mostly'], ['ready', 'Fully']].map(function (o) {
          return '<button type="button" data-tbverdict="' + o[0] + '" aria-pressed="false">' + o[1] + '</button>';
        }).join('') + '</div>'
        + '<div class="p-field p-gap-t"><label for="tbNote">Your reply</label>'
        + '<textarea id="tbNote" rows="3" placeholder="One sentence back — what to say differently next time"></textarea></div>'
        /* The six areas the classic review scored, 1–5 and each optional —
           formative like the verdict, never part of the band. */
        + '<details class="i-fold p-gap-t"><summary class="p-title">Score the six areas (optional)</summary><div class="i-dims">'
        + (d.dimensions || []).map(function (dm) {
          return '<div class="p-field"><label for="tbd_' + esc(dm) + '">' + esc(words(dm)) + '</label><select id="tbd_' + esc(dm) + '" data-dim="' + esc(dm) + '">'
            + '<option value="">—</option>' + [1, 2, 3, 4, 5].map(function (n) { return '<option value="' + n + '">' + n + ' of 5</option>'; }).join('') + '</select></div>';
        }).join('') + '</div></details>'
        + '<div data-err-host><button type="button" class="p-action p-primary p-gap-t" id="tbSend">Send and open the next</button>' + errSlot() + '</div>'
        + '<p class="p-meta p-gap-t">' + esc(d.notice) + '</p>'
        + '</section>'
        /* Where the student is on the lesson itself — the classic review's
           module status, mastery and carry-forward (instructor/module). */
        + (first.lesson_id ? '<form class="p-card" data-form="module" data-lesson="' + esc(first.lesson_id) + '" data-student="' + esc(first.student_id) + '" data-err-host novalidate>'
          + '<h2 class="p-title">Where ' + esc(String(first.student_name || 'they').split(' ')[0]) + ' is on this lesson</h2>'
          + '<div class="i-pair"><div class="p-field"><label for="mdStatus">Status</label><select id="mdStatus" name="status">'
          + (d.module_statuses || []).map(function (st) { return '<option value="' + esc(st) + '">' + esc(words(st)) + '</option>'; }).join('') + '</select></div>'
          + '<div class="p-field"><label for="mdMastery">Mastery % (optional)</label><input id="mdMastery" name="mastery" type="number" min="0" max="100" inputmode="numeric"></div></div>'
          + errSlot()
          + '<button type="submit" class="p-action p-outline">Save the status</button>'
          + '<div class="i-pair p-gap-t"><div class="p-field"><label for="mdWeek">Carry it forward to week (optional)</label><input id="mdWeek" name="week" type="number" min="1" max="24" inputmode="numeric"></div></div>'
          + '<button type="submit" class="p-action p-outline" data-carry="1">Carry it forward</button></form>' : '')
        + (q.length > 1 ? '<section class="p-card is-flush"><div class="p-rows">'
            + q.slice(1).map(function (t) {
              return '<div class="p-row"><span class="p-avatar is-sm" aria-hidden="true">' + esc(initials(t.student_name)) + '</span>'
                + '<span class="p-row-main"><span class="p-title">' + esc(t.student_name) + '</span></span>'
                + '<span class="p-caption">' + esc(fmtDate(t.submitted_at)) + '</span></div>';
            }).join('') + '</div></section>' : '')
        + '</div>');
    }).catch(function (err) { paint(h1('Teach-backs') + empty('triangle-exclamation', errOf(err, 'Could not load teach-backs.'))); });
  }

  /* ── 5 · Termly report ──────────────────────────────────────────────────── */

  function renderReport(studentId) {
    paint(loading('Loading the report…'));
    screenReq('report', studentId ? '&student=' + encodeURIComponent(studentId) : '')
      .then(function (d) {
        var pr = d.progress || {};
        if (!d.student) {
          paint(h1('Termly report', pr.written + ' of ' + pr.total + ' written')
            + '<section class="p-card is-flush"><div class="p-rows">'
            + (d.students || []).map(function (s) {
              return '<button type="button" class="p-row" data-report="' + esc(s.id) + '">'
                + '<span class="p-avatar" aria-hidden="true">' + esc(initials(s.name)) + '</span>'
                + '<span class="p-row-main"><span class="p-title">' + esc(s.name) + '</span></span>'
                + '<i class="fa-solid fa-chevron-right p-row-go" aria-hidden="true"></i></button>';
            }).join('') + '</div></section>');
          return;
        }
        S.reportStudent = d.student;
        var k = d.student.known || {};
        var rows = [['Instrument', k.instrument], ['Working level', k.working_level],
                    ['Attendance', k.attendance], ['Repertoire', k.repertoire], ['Assessment', k.assessment]];
        paint(backTo('report', 'All students')
          + h1('Termly report', [d.student.name, P.termName ? P.termName(d.student.term_label) : d.student.term_label, pr.written + ' of ' + pr.total + ' written'].filter(Boolean).join(' · '))
          + '<div class="p-stack">'
          + '<section class="p-card"><div class="p-label p-lead">Filled in for you</div>'
          + '<dl class="i-known">' + rows.map(function (r) {
            return '<div><dt>' + esc(r[0]) + '</dt><dd' + (r[1] ? '' : ' class="is-none"') + '>'
              + esc(r[1] || 'Not recorded yet') + '</dd></div>';
          }).join('') + '</dl></section>'
          + '<section class="p-card">'
          + '<div class="p-field"><label for="teacherComment">Your comment</label>'
          + '<textarea id="teacherComment" rows="4" required aria-describedby="reportErr" placeholder="Specific, and pointed at the next term">'
          + esc(d.student.comment || '') + '</textarea>'
          + '<p class="p-error" id="reportErr" role="alert" hidden></p></div>'
          + '<div class="i-desc p-gap-t"><span class="p-strong">Two prompts:</span> ' + esc(d.prompts) + '</div>'
          /* Where the report is, in the panel's words. A ratified report is the
             family's record and is not edited (the route refuses), so the send
             button is replaced by the fact rather than left to fail. */
          + (d.student.status && !String(d.student.comment || '').trim() ? '<p class="p-meta p-gap-t">'
              + 'Not sent yet — the panel sees the report once your comment is written and sent.</p>'
            : d.student.status ? '<p class="p-meta p-gap-t">' + esc({
              draft: 'With the Examinations panel — not yet moderated. You can still change your comment.',
              moderating: 'Being moderated by the Examinations panel. You can still change your comment.',
              ratified: 'Ratified and released to the student and their guardians. It can no longer be edited.'
            }[d.student.status] || '') + '</p>' : '')
          + (d.student.status === 'ratified' ? ''
            : '<button type="button" class="p-action p-primary p-gap-t" id="reportSend">'
              + (d.student.status ? 'Update and resend to the panel' : 'Send to the Examinations panel') + '</button>')
          + '<p class="p-meta p-gap-t">' + esc(d.notice) + '</p>'
          + '</section></div>');
      })
      .catch(function (err) { paint(h1('Termly report') + empty('triangle-exclamation', errOf(err, 'Could not load the report.'))); });
  }

  /* ── 6 · Students ───────────────────────────────────────────────────────── */

  /**
   * ⚠️ Bands and sentences. There is no risk score here — the design: "a label
   * a child could be given is not a substitute for you ringing a guardian."
   * The provider sends `band_label` and `attention`, and this function has no
   * branch that computes, sorts by, or colours a rating.
   */
  function renderStudents() {
    paint(loading('Loading your students…'));
    screenReq('students').then(function (d) {
      S.students = d.students || [];
      paintStudents();
    }).catch(function (err) { paint(h1('Students') + empty('triangle-exclamation', errOf(err, 'Could not load your students.'))); });
  }

  function paintStudents() {
    var q = S.filter.toLowerCase();
    var list = S.students.filter(function (s) { return !q || String(s.name).toLowerCase().indexOf(q) !== -1; });
    paint(h1('Students')
      + '<div class="i-search p-lead"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>'
      + '<input type="search" id="stuSearch" value="' + esc(S.filter) + '" aria-label="Search your students"'
      + ' placeholder="Search ' + S.students.length + ' ' + plural(S.students.length, 'student', 'students') + '"></div>'
      + (list.length
        ? '<section class="p-card is-flush"><div class="p-rows">' + list.map(function (s) {
            return '<button type="button" class="p-row is-tall" data-screen="lessons" data-student="' + esc(s.id) + '">'
              + '<span class="p-avatar" aria-hidden="true">' + esc(initials(s.name)) + '</span>'
              + '<span class="p-row-main"><span class="p-title">' + esc(s.name) + '</span>'
              /* The design's caption is the standing facts; the attention
                 sentence REPLACES them when there is one, because a row that
                 needs a person should not also be reciting an attendance
                 percentage. */
              + '<span class="p-caption">' + (s.attention
                  ? '<span class="p-accent">' + esc(s.attention) + '</span>'
                  : esc(s.summary || '')) + '</span></span>'
              + '<span class="p-caption p-strong">' + esc(s.band_label) + '</span>'
              + '<i class="fa-solid fa-chevron-right p-row-go" aria-hidden="true"></i></button>';
          }).join('') + '</div></section>'
        : empty('magnifying-glass', 'No student matches that.'))
      + '<div class="p-notice p-gap-t"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>'
      + 'Bands, and a plain sentence where something needs a person. There is no risk score here — a label a child '
      + 'could be given is not a substitute for you ringing a guardian.</span></div>');
    var inp = $('#stuSearch');
    if (inp && S.filter) { inp.focus(); inp.setSelectionRange(inp.value.length, inp.value.length); }
  }

  /* ── 6b · One student's lessons ─────────────────────────────────────────────

     The lessons a teacher teaches this child, and where they stand on each
     (api/modules/learning/lib/lessons.php). A lesson done in the room is ticked here — it is the
     only record a question-free syllabus week can have. An untick takes back
     only a tick: a lesson the student did online stays theirs, and the server
     refuses it, so this screen offers it only where it can work. */
  function lessonState(l) {
    if (l.state === 'completed') return l.ticked ? 'Ticked done' : 'Done online' + (l.best_pct != null ? ' · ' + l.best_pct + '%' : '');
    if (l.pending) return 'Answers waiting for you';
    if (l.state === 'attempted') return 'Tried' + (l.best_pct != null ? ' · best ' + l.best_pct + '%' : '');
    if (l.state === 'started') return 'Opened';
    return 'Not started';
  }
  /**
   * Exam sittings (lesson-exams.php): written answers to mark and an appeal to
   * answer. Only the written questions are shown — the machine-marked ones are
   * not the teacher's to change. An appeal needs a sentence back, upheld or not.
   */
  function examMarking(xq) {
    if (!xq.length) return '';
    return '<h2 class="p-label p-gap-t">Exams</h2>' + xq.map(function (x) {
      return '<section class="p-card i-lsn" data-ex-card="' + esc(x.sitting_id) + '">'
        + '<div class="p-title">' + esc(x.student_name) + '</div>'
        + '<p class="p-caption">' + esc([x.course_name, x.kind === 'trial' ? 'Course trial' : (x.lesson_title || 'Lesson exam')].join(' · ')) + '</p>'
        + (x.appeal ? '<div class="p-notice p-gap-t"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i><span>' + esc('Appeal: ' + x.appeal) + '</span></div>' : '')
        + x.items.map(function (it) {
          return '<div class="i-lsn-item p-gap-t" data-check="' + esc(it.check_id) + '">'
            + '<div class="p-label">' + esc(it.prompt) + '</div>'
            + (it.rubric ? '<p class="p-caption">' + esc('A good answer: ' + it.rubric) + '</p>' : '')
            + '<p class="p-body i-lsn-ans">' + esc(it.answer == null ? '(no answer)' : String(it.answer)) + '</p>'
            + (it.hold ? '<p class="p-notice is-warn"><i class="fa-solid fa-shield-heart" aria-hidden="true"></i><span>Held for a person to read: the words may be about the child\'s safety.</span></p>' : '')
            + '<div class="i-lsn-row"><label class="p-field"><span>' + esc('Mark out of ' + it.points) + '</span>'
            + '<input type="number" inputmode="decimal" min="0" max="' + esc(it.points) + '" step="0.5" data-award' + (it.awarded != null ? ' value="' + esc(it.awarded) + '"' : '') + '></label>'
            + '<label class="p-field"><span>A line for the student (optional)</span><input type="text" maxlength="600" data-comment></label></div></div>';
        }).join('')
        + (x.appeal ? '<label class="p-field p-gap-t"><span>Your answer to the appeal</span><textarea maxlength="2000" data-appeal-outcome></textarea></label>' : '')
        + '<button type="button" class="p-primary p-gap-t" data-ex-mark="' + esc(x.sitting_id) + '">Save</button></section>';
    }).join('');
  }

  function renderStudentLessons(studentId) {
    paint(loading('Loading their lessons…'));
    API.request('instructor/lessons?student=' + encodeURIComponent(studentId || ''), { method: 'GET' }).then(function (d) {
      var html = backTo('students', 'Students') + h1((d.student && d.student.name) || 'Student', 'Lessons on the courses you teach them')
        + '<div class="p-actions p-gap-t"><button type="button" class="p-outline" data-screen="growth" data-student="' + esc(studentId) + '"><i class="fa-solid fa-arrow-trend-up" aria-hidden="true"></i> Growth, practice and goals</button>'
        + '<button type="button" class="p-outline" data-screen="incidents" data-student="' + esc(studentId) + '"><i class="fa-solid fa-kit-medical" aria-hidden="true"></i> Incidents</button>'
        + '<button type="button" class="p-outline" data-screen="collect" data-student="' + esc(studentId) + '"><i class="fa-solid fa-person-walking-arrow-right" aria-hidden="true"></i> Who may collect them</button>'
        + '<button type="button" class="p-outline" data-screen="record" data-student="' + esc(studentId) + '"><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i> Attendance record</button></div>';
      var cs = d.courses || [];
      if (!cs.length) { paint(html + empty('book-open', 'No published lessons on the courses you teach them yet.')); return; }
      var lv = d.levels || [];
      paint(html + cs.map(function (c) {
        var t = c.tier || {};
        var curLv = c.placed_level_id;
        return '<section class="p-card is-flush"><div class="p-card-head"><span class="p-label">'
          + esc(c.course_name + (c.level_name ? ' · ' + c.level_name : '')) + '</span>'
          + '<span class="p-caption p-num">' + esc(c.done + ' of ' + c.total + ' done') + '</span></div>'
          + (t.name ? '<p class="p-caption i-lsn-pad">' + esc('Tier: ' + (t.tier ? t.name : 'Not started') + ' · ' + t.next) + '</p>' : '')
          /* Placement is the LESSON level, never the class or the price. */
          + (lv.length ? '<div class="i-lsn-place i-lsn-pad"><label class="p-field"><span>Lesson level</span><select data-place-level="' + esc(c.course_id) + '">'
            + lv.map(function (x) { return '<option value="' + esc(x.id) + '"' + (x.id === curLv ? ' selected' : '') + '>' + esc(x.name) + '</option>'; }).join('')
            + '</select></label><label class="p-field"><span>Why (optional)</span><input type="text" maxlength="300" data-place-reason="' + esc(c.course_id) + '"></label>'
            + '<button type="button" class="p-outline" data-place="' + esc(c.course_id) + '" data-student-id="' + esc(d.student.id) + '">Move</button></div>'
            + '<p class="p-caption i-lsn-pad">Moves which lessons they work on. Their class, its places and the fees do not change.</p>' : '')
          + '<div class="p-rows">'
          + c.lessons.map(function (l) {
            var act = l.state !== 'completed'
              ? '<button type="button" class="p-outline i-lsn-tick" data-lsn-tick="' + esc(l.id) + '" data-student-id="' + esc(d.student.id) + '" data-done="1"'
                + ' aria-label="' + esc('Tick “' + l.title + '” done') + '">Tick done</button>'
              : (l.ticked ? '<button type="button" class="p-outline i-lsn-tick" data-lsn-tick="' + esc(l.id) + '" data-student-id="' + esc(d.student.id) + '" data-done="0"'
                + ' aria-label="' + esc('Take back the tick on “' + l.title + '”') + '">Untick</button>' : '');
            var where = l.stage === 'catchup' ? ' · catch-up' : (l.stage === 'early' ? ' · opened early' : '');
            return '<div class="p-row"><span class="i-lsn-wk p-num">' + esc('W' + l.week) + '</span>'
              + '<span class="p-row-main"><span class="p-title">' + esc(l.title) + '</span>'
              + '<span class="p-caption">' + esc(lessonState(l) + where + (l.late ? ' · overdue' : '') + (l.syllabus_only ? ' · no questions' : '')) + '</span></span>' + act + '</div>';
          }).join('') + '</div>'
          /* A teacher can SEND material for a lesson; the curriculum office decides whether it goes live. */
          + '<details class="i-lsn-pad i-lsn-mat"><summary>Send a material for one of these lessons</summary>'
          + '<label class="p-field p-gap-t"><span>Lesson</span><select data-mat-lesson>' + c.lessons.map(function (l) {
            return '<option value="' + esc(l.id) + '">' + esc('Week ' + l.week + ' · ' + l.title) + '</option>'; }).join('') + '</select></label>'
          + '<label class="p-field"><span>Title</span><input type="text" maxlength="200" data-mat-title></label>'
          + '<label class="p-field"><span>Link (https://)</span><input type="url" inputmode="url" placeholder="https://" data-mat-url></label>'
          + '<button type="button" class="p-outline p-gap-t" data-mat-send>Send for approval</button></details></section>';
      }).join(''));
    }).catch(function (err) { paint(backTo('students', 'Students') + h1('Lessons') + empty('triangle-exclamation', errOf(err, 'Could not load their lessons.'))); });
  }

  /* ── 7 · Earnings & clearance ───────────────────────────────────────────── */

  function renderEarnings() {
    paint(loading('Loading your statement…'));
    screenReq('earnings').then(function (d) {
      var p = d.punctuality || {};
      var cl = d.clearance || {};
      var items = (cl.records || cl.items || []);
      var html = h1('Earnings', d.statement_notice)
        + '<div class="p-stack">'
        + '<section class="p-card"><div class="p-label">Balance</div>'
        + '<div class="p-fig p-money">' + esc(money(d.balance_cents)) + '</div></section>';

      var led = d.ledger || [];
      html += '<section class="p-card is-flush"><div class="p-card-head"><span class="p-label">Statement</span></div><div class="p-rows">';
      html += led.length ? led.map(function (l) {
        var amt = Number(l.amount_cents || l.amount || 0);
        return '<div class="p-row"><span class="p-row-main"><span class="p-title">' + esc(l.reason_label || l.reason) + '</span>'
          + '<span class="p-caption">' + esc(fmtDate(l.created_at)) + '</span></span>'
          + '<span class="p-num p-strong' + (amt > 0 ? ' p-good' : '') + '">'
          + (amt > 0 ? '+' : '') + esc(money(amt)) + '</span></div>';
      }).join('') : '<div class="p-row"><span class="p-row-main"><span class="p-caption">Nothing recorded yet.</span></span></div>';

      /* ⚠️ A recorded lateness is shown AT ZERO, never omitted. An instructor
         who sees nothing cannot tell whether the academy noticed, disagreed, or
         never looked — and Labour Act s.5(1) is why there is no deduction. */
      if (p.recorded) {
        html += '<div class="p-row"><span class="p-row-main">'
          + '<span class="p-title">' + p.recorded + ' late ' + plural(p.recorded, 'arrival', 'arrivals') + ' recorded</span>'
          + '<span class="p-caption">' + esc(p.notice) + '</span></span>'
          + '<span class="p-num p-strong">' + esc(money(p.deducted_cents)) + '</span></div>';
      }
      html += '</div></section>';

      /* What was taught this month, from the timetable — the record the
         statement above is checked against (instructor-portal.php). */
      var tg = d.taught;
      if (tg) {
        var hrs = Math.floor(tg.minutes / 60), mm = tg.minutes % 60;
        html += '<section class="p-card is-flush"><div class="p-card-head"><span class="p-label">Taught this month</span>'
          + '<span class="p-caption p-num">' + esc(tg.count + ' ' + plural(tg.count, 'class', 'classes') + ' · ' + hrs + 'h' + (mm ? ' ' + mm + 'm' : '')) + '</span></div>'
          + '<div class="p-rows">'
          + (tg.sessions.length ? tg.sessions.map(function (x) {
              return '<div class="p-row"><span class="p-row-main"><span class="p-title">' + esc(x.title) + '</span>'
                + '<span class="p-caption">' + esc([x.cohort_title, fmtDate(x.scheduled_at), x.source === 'clock' ? 'from your clock-in' : 'timetabled length'].join(' · ')) + '</span></span>'
                + '<span class="p-num">' + esc(x.minutes + ' min') + '</span></div>';
            }).join('') : '<div class="p-row"><span class="p-row-main"><span class="p-caption">No classes held yet this month.</span></span></div>')
          + '</div><div class="p-card-foot"><p class="p-caption">' + esc(tg.notice) + '</p></div></section>';
      }

      if (items.length) {
        html += '<section class="p-card is-flush"><div class="p-rows">' + items.map(function (v) {
          var ok = String(v.state || v.status || '') === 'valid' || v.valid === true;
          return '<div class="p-row"><i class="fa-solid fa-' + (ok ? 'shield-halved p-row-ico is-good' : 'triangle-exclamation p-row-ico is-warn') + '" aria-hidden="true"></i>'
            + '<span class="p-row-main"><span class="p-title">' + esc(v.label || v.clearance_type || 'Clearance') + '</span>'
            + '<span class="p-caption' + (ok ? '' : ' p-warn p-strong') + '">'
            + esc(v.expires_on ? 'Valid to ' + fmtDate(v.expires_on) : (v.note || '')) + '</span></span></div>';
        }).join('') + '</div></section>';
      }
      paint(html + '</div>');
    }).catch(function (err) { paint(h1('Earnings') + empty('triangle-exclamation', errOf(err, 'Could not load your statement.'))); });
  }

  /* ── Display & access ───────────────────────────────────────────────────── */

  /**
   * The same screen the guardian portal has, against the SAME storage key.
   *
   * That is deliberate and not a shortcut: it is one person's preference about
   * their own eyes, not a per-portal setting, and an instructor who is also a
   * guardian would otherwise have to set larger text twice and wonder which
   * one took. The pre-paint block in the markup reads the same key, so a
   * reload never shows one frame of the other theme.
   */
  function renderA11y() { paint(P.a11yHtml()); }   // the screen lives in the shared kit (portal.js)

  /* Who took this child home (safeguarding.php, v104). Asked only of a child who
     was in the room for an in-person class; the server sends `collect: null`
     where there is nothing to ask. A collection by somebody NOT on the child's
     list is written in the warning colour — the officer has already been told. */
  function collectLine(r) {
    var c = r.collect;
    if (!c) return '';
    if (c.done) {
      var words = { authorised: '', not_listed: ' — not on the list; the safeguarding officer was told', no_list: ' — no list on file', adult: '' };
      return '<p class="p-caption i-collect' + (c.done.verdict === 'not_listed' ? ' p-bad' : '') + '">Collected by ' + esc(c.done.name)
        + ' at ' + esc(fmtTime(c.done.at)) + esc(words[c.done.verdict] || '') + '</p>';
    }
    return '<p class="p-caption i-collect">' + (c.on_file ? '' : 'No collectors on file. ')
      + '<button type="button" class="p-link" data-screen="collect" data-student="' + esc(r.student_id) + '.' + esc(S.sessionId) + '">'
      + 'Record who collected ' + esc((r.name || '').split(' ')[0]) + '</button></p>';
  }

  /* One child's collectors, and — reached from the register — the sign-out
     itself. arg is "studentId" or "studentId.sessionId". */
  function renderCollect(arg) {
    var bits = String(arg || '').split('.'), sid = Number(bits[0]), sess = Number(bits[1] || 0);
    S.collect = { student: sid, session: sess };
    paint(loading('Loading…'));
    API.request('collectors?student=' + encodeURIComponent(sid) + (sess ? '&session=' + encodeURIComponent(sess) : ''), { method: 'GET' }).then(function (d) {
      var name = (d.student && d.student.name) || 'This student', first = name.split(' ')[0];
      var back = sess
        ? '<button type="button" class="p-back" data-screen="register" data-session="' + esc(sess) + '"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i> Register</button>'
        : '<button type="button" class="p-back" data-screen="lessons" data-student="' + esc(sid) + '"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i> Back</button>';
      var list = d.collectors || [];
      var html = back + h1(name, sess ? 'Who is taking ' + first + ' home?' : 'Who may collect ' + first) + '<div class="p-stack">';
      if (sess && d.collected) {
        html += '<section class="p-card"><p class="p-body">Already recorded: collected by <b>' + esc(d.collected.collector_name)
          + '</b> at ' + esc(fmtTime(d.collected.collected_at)) + '.</p></section>';
      } else if (sess) {
        html += '<section class="p-card"><h2 class="p-title">On the list</h2>'
          + (list.length
            ? '<div class="p-stack">' + list.map(function (c) {
                return '<button type="button" class="p-outline i-collector" data-collect-by="' + esc(c.id) + '">' + esc(c.name)
                  + (c.relation ? ' · ' + esc(c.relation) : '') + (c.phone ? ' · ' + esc(c.phone) : '') + '</button>';
              }).join('') + '</div>'
            : '<p class="p-body">Nobody is on ' + esc(first) + '\'s list yet. Record who collected them below, then add the family\'s collectors so the register can check next time.</p>')
          + '</section>'
          + '<section class="p-card"><h2 class="p-title">Somebody else</h2>'
          + '<div class="p-field"><label for="colName">Their name</label><input id="colName" maxlength="160" autocomplete="off"></div>'
          + (list.length
            ? '<div class="p-field"><label for="colWhy">How you checked it was all right</label><input id="colWhy" maxlength="500" placeholder="I phoned the mother on her number on file"></div>'
              + '<p class="p-caption">They are not on the list, so the safeguarding officer is told as soon as you record this.</p>'
            : '')
          + '<button type="button" class="p-primary" data-collect-other="1">Record it</button></section>';
      }
      /* From the register the job is the sign-out, so the list editor folds away;
         from the student's page it is the job, so it is open. */
      html += (sess ? '<details class="p-card i-col-edit"><summary class="p-title">Change who may collect ' + esc(first) + '</summary>'
                    : '<section class="p-card"><h2 class="p-title">Who may collect ' + esc(first) + ' (up to ' + esc(d.max) + ')</h2>')
        + '<p class="p-caption">The family sees this list in their portal and asks the academy to change it. Phone numbers stay with staff and the family.</p>'
        + '<div class="p-stack">';
      var rows = list.slice();
      var upto = Math.min(d.max || 8, rows.length + 2);
      while (rows.length < upto) rows.push({});
      rows.forEach(function (c, i) {
        html += '<fieldset class="p-field i-col-row"><legend class="p-caption">Person ' + (i + 1) + '</legend>'
          + '<label for="cn' + i + '">Name</label><input id="cn' + i + '" data-col-name value="' + esc(c.name || '') + '" maxlength="160">'
          + '<label for="cr' + i + '">Relationship</label><input id="cr' + i + '" data-col-rel value="' + esc(c.relation || '') + '" maxlength="60">'
          + '<label for="cp' + i + '">Phone</label><input id="cp' + i + '" data-col-phone type="tel" value="' + esc(c.phone || '') + '" maxlength="24"></fieldset>';
      });
      html += '</div><p class="p-caption">To take somebody off, clear their name.</p>'
        + '<button type="button" class="p-outline" data-collect-save="1">Save the list</button>' + (sess ? '</details>' : '</section>');
      if ((d.recent || []).length) {
        html += '<section class="p-card"><h2 class="p-title">Recent sign-outs</h2>' + d.recent.map(function (c) {
          return '<p class="p-caption' + (c.verdict === 'not_listed' ? ' p-bad' : '') + '">' + esc(fmtTime(c.collected_at)) + ' · ' + esc(c.collector_name)
            + (c.verdict === 'not_listed' ? ' (not on the list)' : '') + (c.recorded_by_name ? ' · recorded by ' + esc(c.recorded_by_name) : '') + '</p>';
        }).join('') + '</section>';
      }
      paint(html + '</div>');
    }).catch(function (err) { paint(h1('Collection') + empty('triangle-exclamation', errOf(err, 'Could not load the collectors.'))); });
  }

  /* ═══════════════════════════════════════════════════════════════════════════
     The screens rebuilt from the RETIRED classic dashboard (2026-11-30)

     `portal/instructor/classic.html` now only forwards (LEGACY_HASH below maps
     its old `#tab` links). Each screen reads ONE provider
     (`GET /api/instructor/portal?screen=…`, instructor-portal.php) and writes
     through the routes the classic page always used. Forms are real <form>s,
     so Enter submits from any field; a failure is written beside the form
     (`inlineErr`), never only in a toast. No style attribute, none from here.
     Inventory: docs/design/2026-08-portal-redesign/BUILD-NOTES-instructor-classic-retirement.md
     ═══════════════════════════════════════════════════════════════════════ */

  function errSlot() { return '<p class="p-err" role="alert" hidden></p>'; }
  function fld(id, label, control, hint) {
    return '<div class="p-field"><label for="' + id + '">' + esc(label) + '</label>' + control
      + (hint ? '<p class="p-caption">' + esc(hint) + '</p>' : '') + '</div>';
  }
  function notice(text, tone, icon) {
    return '<div class="p-notice' + (tone ? ' is-' + tone : '') + '"><i class="fa-solid fa-' + (icon || 'circle-info') + '" aria-hidden="true"></i><span>' + esc(text) + '</span></div>';
  }
  function whenOf(v) { return v ? [fmtDate(v), fmtTime(v)].filter(Boolean).join(' · ') : 'Not scheduled yet'; }
  function words(s) { s = String(s || ''); return s ? s.charAt(0).toUpperCase() + s.slice(1).replace(/_/g, ' ') : ''; }
  function fval(f, name) { var el = f.elements[name]; return el ? String(el.value || '').trim() : ''; }
  function fel(f, name) { return f.elements[name] || null; }
  function mmss(sec) { sec = Math.max(0, Math.floor(Number(sec) || 0)); var m = Math.floor(sec / 60), r = sec % 60; return m + ':' + (r < 10 ? '0' : '') + r; }
  function pctN(v) { var n = Math.round(Number(v) || 0); return Math.max(0, Math.min(100, n)); }
  var KINDS = { 'class': 'Class', revision: 'Revision', exam: 'Exam', makeup: 'Make-up' };
  var DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  var STATUS_WORD = { scheduled: 'Scheduled', held: 'Held', cancelled: 'Cancelled' };

  /* ── Classes ───────────────────────────────────────────────────────────── */

  function renderClasses() {
    paint(loading('Loading your classes…'));
    screenReq('classes').then(function (d) {
      var cs = d.cohorts || [], cv = d.covers || [];
      var sub = cs.length
        ? 'You teach ' + cs.length + ' ' + plural(cs.length, 'class', 'classes') + ' with ' + d.students + ' ' + plural(Number(d.students), 'student', 'students') + '.'
        : (cv.length ? 'You are covering sessions only.' : 'No classes are assigned to you yet. The office assigns them.');
      var html = h1('Classes', sub) + '<div class="p-stack">';
      if (cs.length) {
        html += '<section class="p-card is-flush"><div class="p-rows">' + cs.map(function (c) {
          var cap = [ [c.course_name, c.level_name].filter(Boolean).join(' · '), c.mode_label,
                      c.students + ' ' + plural(Number(c.students), 'student', 'students') + (c.capacity ? ' of ' + c.capacity : ''),
                      c.next_at ? 'next ' + fmtDate(c.next_at) : null ].filter(Boolean).join(' · ');
          return '<button type="button" class="p-row is-tall" data-screen="cohort" data-arg="' + esc(c.id) + '">'
            + '<span class="p-row-main"><span class="p-title">' + esc(c.title) + '</span><span class="p-caption">' + esc(cap) + '</span></span>'
            + (c.role && c.role !== 'lead' ? '<span class="p-chip">' + esc(c.role === 'assistant' ? 'Assistant' : 'Cover') + '</span>' : '')
            + '<i class="fa-solid fa-chevron-right p-row-go" aria-hidden="true"></i></button>';
        }).join('') + '</div></section>';
      }
      if (cv.length) {
        html += '<section class="p-card is-flush"><div class="p-card-head"><span class="p-label">Sessions you cover</span></div><div class="p-rows">'
          + cv.map(function (s) {
            return '<button type="button" class="p-row" data-screen="session" data-arg="' + esc(s.id) + '">'
              + '<span class="p-row-main"><span class="p-title">' + esc(s.title || s.cohort_title || 'Session') + '</span>'
              + '<span class="p-caption">' + esc([s.cohort_title, whenOf(s.scheduled_at), s.room].filter(Boolean).join(' · ')) + '</span></span>'
              + '<i class="fa-solid fa-chevron-right p-row-go" aria-hidden="true"></i></button>';
          }).join('') + '</div></section>'
          + '<p class="p-meta">You cover these sessions only — the class\'s timetable stays with its teachers.</p>';
      }
      if (!cs.length && !cv.length) html += empty('chalkboard-user', 'Nothing to show yet.');
      html += '<div class="p-actions"><a class="p-outline" href="/scan"><i class="fa-solid fa-qrcode" aria-hidden="true"></i> Take the register at the door</a></div>';
      paint(html + '</div>');
    }).catch(function (err) { paint(h1('Classes') + empty('triangle-exclamation', errOf(err, 'Could not load your classes.'))); });
  }

  /* ── One class: its timetable, one session or a series, the syllabus ──── */

  function sessionRow(s) {
    var cap = [whenOf(s.scheduled_at), s.room, KINDS[s.kind] && s.kind !== 'class' ? KINDS[s.kind] : null,
               s.cover_name ? 'cover: ' + s.cover_name : null,
               s.status !== 'scheduled' ? STATUS_WORD[s.status] || s.status : null,
               s.status === 'held' ? (Number(s.marked) ? s.marked + ' marked' : 'register not taken') : null].filter(Boolean).join(' · ');
    return '<button type="button" class="p-row" data-screen="session" data-arg="' + esc(s.id) + '">'
      + '<span class="p-row-main"><span class="p-title">' + esc(s.title || 'Session') + '</span><span class="p-caption">' + esc(cap) + '</span></span>'
      + '<i class="fa-solid fa-chevron-right p-row-go" aria-hidden="true"></i></button>';
  }

  function renderCohort(id) {
    S.cohortId = Number(id) || S.cohortId;
    paint(loading('Loading the class…'));
    screenReq('cohort', '&id=' + encodeURIComponent(S.cohortId || '')).then(function (d) {
      var c = d.cohort || {}, f = d.fill;
      var kinds = d.kinds || KINDS;
      var html = backTo('classes', 'Classes')
        + h1(c.title || 'Class', [[c.course_name, c.level_name].filter(Boolean).join(' · '), c.mode_label].filter(Boolean).join(' · '))
        + '<div class="p-stack">';
      if (f) html += '<p class="p-caption">' + esc(f.enrolled + ' enrolled' + (f.capacity ? ' of ' + f.capacity + ' places' : '') + (f.waiting ? ' · ' + f.waiting + ' waiting' : '')) + '</p>';

      html += '<section class="p-card is-flush"><div class="p-card-head"><span class="p-label">Coming up</span></div>'
        + ((d.upcoming || []).length ? '<div class="p-rows">' + d.upcoming.map(sessionRow).join('') + '</div>'
           : '<p class="p-body i-pad">Nothing scheduled. Add a session or a weekly series below.</p>') + '</section>';
      if ((d.past || []).length) {
        html += '<section class="p-card is-flush"><div class="p-card-head"><span class="p-label">Earlier</span></div><div class="p-rows">'
          + d.past.map(sessionRow).join('') + '</div></section>';
      }

      /* Online classes: may students chat and share their screen? The academy's
         default, this class's choice over it, and the rules no choice changes. */
      var lv = d.live;
      if (lv) {
        var opt = function (name, cur, academyOn) {
          var lab = { 'default': 'Academy default (' + (academyOn ? 'on' : 'off') + ')', on: 'On for this class', off: 'Off for this class' };
          return ['default', 'on', 'off'].map(function (k) {
            return '<label class="p-check"><input type="radio" name="' + name + '" value="' + k + '"' + (cur === k ? ' checked' : '') + (lv.can_change ? '' : ' disabled') + '><span>' + esc(lab[k]) + '</span></label>';
          }).join('');
        };
        html += '<form class="p-card" data-form="live-prefs" data-err-host novalidate><h2 class="p-title">Online class: chat and screen sharing</h2>'
          + '<p class="p-caption">' + esc('Now: chat is ' + (lv.chat_on ? 'on' : 'off') + ', students ' + (lv.share_on ? 'can' : 'cannot') + ' share their screen.'
              + (lv.minors ? ' There are children in this class.' : '')) + '</p>'
          + '<fieldset class="p-field"><legend>Students can chat</legend>' + opt('chat', lv.chat, lv.academy_chat) + '</fieldset>'
          + '<fieldset class="p-field"><legend>Students can share their screen</legend>' + opt('share', lv.share, lv.academy_share) + '</fieldset>'
          + '<p class="p-caption">' + esc(lv.rule || '') + '</p>'
          + (lv.can_change ? errSlot() + '<button type="submit" class="p-action p-primary">Save</button>'
                           : '<p class="p-caption">Only the class\u2019s lead teacher or the office can change this.</p>')
          + '</form>';
      }

      /* Defaults from the class's last session (mam_iportal_schedule_defaults),
         said aloud; with no history, the plain 16:00 / 60 and no claim. */
      var df = d.schedule_defaults || null;
      var dTime = df ? df.time : '16:00', dMin = df ? df.minutes : 60, dRoom = df ? df.room : '';
      var said = df ? '<p class="p-caption">' + esc(df.basis) + '</p>' : '';
      var kindOpts = Object.keys(kinds).map(function (k) {
        return '<option value="' + esc(k) + '"' + (df && df.kind === k ? ' selected' : '') + '>' + esc(kinds[k]) + '</option>';
      }).join('');

      /* One session. No mode field: it takes the class's (mam_lms_session_mode). */
      html += '<form class="p-card" data-form="sess-one" data-err-host novalidate><h2 class="p-title">Schedule one session</h2>'
        + '<p class="p-caption">' + esc(d.mode_rule || '') + '</p>' + said
        + fld('soTitle', 'Title (optional)', '<input id="soTitle" name="title" maxlength="160" placeholder="Week 3 — scales">')
        + '<div class="i-pair">'
        + fld('soDate', 'Date', '<input id="soDate" name="date" type="date"' + (df ? ' value="' + esc(df.date) + '"' : '') + ' required>')
        + fld('soTime', 'Start time', '<input id="soTime" name="time" type="time" value="' + esc(dTime) + '" required>')
        + '</div><div class="i-pair">'
        + fld('soMin', 'Minutes', '<input id="soMin" name="minutes" type="number" min="15" max="480" value="' + esc(dMin) + '" inputmode="numeric">')
        + fld('soKind', 'Kind', '<select id="soKind" name="kind">' + kindOpts + '</select>')
        + '</div>'
        + fld('soRoom', 'Room (optional)', '<input id="soRoom" name="room" maxlength="80" placeholder="Studio A" value="' + esc(dRoom) + '">')
        + errSlot()
        + '<button type="submit" class="p-action p-primary">Schedule it</button></form>';

      /* A weekly series, from the ONE slot builder the admin timetable uses. */
      html += '<form class="p-card" data-form="sess-series" data-err-host novalidate><h2 class="p-title">Schedule a weekly series</h2>'
        + '<p class="p-caption">' + esc(d.series_rule || '') + '</p>' + said
        + '<div class="i-pair">'
        + fld('ssFrom', 'From', '<input id="ssFrom" name="from" type="date"' + (df ? ' value="' + esc(df.date) + '"' : '') + ' required>')
        + fld('ssTo', 'To', '<input id="ssTo" name="to" type="date" required>')
        + '</div>'
        + '<fieldset class="p-field i-days"><legend>On these days</legend>'
        + DAYS.map(function (dn, i) { return '<label class="p-check"><input type="checkbox" name="day" value="' + i + '"' + (df && df.weekday === i ? ' checked' : '') + '><span>' + dn + '</span></label>'; }).join('')
        + '</fieldset>'
        + '<div class="i-pair">'
        + fld('ssTime', 'Start time', '<input id="ssTime" name="time" type="time" value="' + esc(dTime) + '" required>')
        + fld('ssMin', 'Minutes', '<input id="ssMin" name="minutes" type="number" min="15" max="480" value="' + esc(dMin) + '" inputmode="numeric">')
        + '</div><div class="i-pair">'
        + fld('ssKind', 'Kind', '<select id="ssKind" name="kind">' + kindOpts + '</select>')
        + fld('ssPrefix', 'Name them (optional)', '<input id="ssPrefix" name="prefix" maxlength="40" placeholder="Week">', 'Week → Week 1, Week 2 …')
        + '</div>'
        + fld('ssRoom', 'Room (optional)', '<input id="ssRoom" name="room" maxlength="80" value="' + esc(dRoom) + '">')
        + fld('ssSkip', 'Leave out these dates (optional)', '<input id="ssSkip" name="skip" placeholder="2026-12-25, 2027-01-01">', 'Holidays on the academy calendar are left out already.')
        + '<div id="seriesPlan" class="i-plan" aria-live="polite"></div>'
        + errSlot()
        + '<div class="p-actions"><button type="button" class="p-outline" data-act="series-check">Check the dates</button>'
        + '<button type="submit" class="p-primary">Create them</button></div></form>';

      /* The syllabus for this course and level, and proposing a change to it. */
      var weeks = d.weeks || [];
      html += '<details class="p-card i-fold"><summary class="p-title">Syllabus · ' + weeks.length + ' ' + plural(weeks.length, 'week', 'weeks') + '</summary>'
        + (weeks.length ? '<div class="p-rows">' + weeks.map(function (w) {
            return '<div class="p-row"><span class="i-lsn-wk p-num">' + esc('W' + w.week) + '</span><span class="p-row-main"><span class="p-title">'
              + esc(w.title || ('Week ' + w.week)) + '</span>' + (w.content ? '<span class="p-caption">' + esc(w.content) + '</span>' : '') + '</span></div>';
          }).join('') + '</div>' : '<p class="p-body">No syllabus has been written for this course yet.</p>')
        + '</details>';
      html += '<form class="p-card" data-form="propose" data-err-host novalidate><h2 class="p-title">Propose a change to the syllabus</h2>'
        + '<p class="p-caption">' + esc(d.proposal_rule || '') + '</p>'
        + '<div class="i-pair">'
        + fld('prWeek', 'Week', '<input id="prWeek" name="week" type="number" min="1" max="24" inputmode="numeric" required>')
        + fld('prKind', 'Kind', '<select id="prKind" name="kind"><option value="module">Module</option><option value="revision">Revision</option><option value="exam">Exam</option></select>')
        + '</div>'
        + fld('prTitle', 'Title', '<input id="prTitle" name="title" maxlength="200" required>')
        + fld('prBody', 'What the week covers (optional)', '<textarea id="prBody" name="content" maxlength="4000"></textarea>')
        + errSlot()
        + '<button type="submit" class="p-action p-outline">Send the proposal</button>'
        + ((d.proposals || []).length ? '<div class="p-rows p-gap-t">' + d.proposals.map(function (p) {
            return '<div class="p-row"><span class="p-row-main"><span class="p-title">' + esc('Week ' + p.week + ' · ' + p.title) + '</span>'
              + (p.review_note ? '<span class="p-caption">' + esc(p.review_note) + '</span>' : '') + '</span>'
              + '<span class="p-chip' + (p.status === 'approved' ? ' is-good' : (p.status === 'rejected' ? ' is-bad' : '')) + '">' + esc(words(p.status)) + '</span></div>';
          }).join('') + '</div>' : '')
        + '</form>';
      paint(html + '</div>');
    }).catch(function (err) { paint(backTo('classes', 'Classes') + h1('Class') + empty('triangle-exclamation', errOf(err, 'Could not load the class.'))); });
  }

  function seriesBody(f) {
    var days = $$('input[name="day"]:checked', f).map(function (x) { return Number(x.value); });
    return {
      cohort_id: S.cohortId, start_date: fval(f, 'from'), end_date: fval(f, 'to'), day_of_week: days,
      time_of_day: fval(f, 'time') || '16:00', duration_min: Number(fval(f, 'minutes')) || 60,
      kind: fval(f, 'kind') || 'class', title_prefix: fval(f, 'prefix'), room: fval(f, 'room'),
      skip_dates: fval(f, 'skip').split(',').map(function (x) { return x.trim(); }).filter(Boolean)
    };
  }
  function seriesInvalid(f, btn) {
    var b = seriesBody(f);
    if (!b.start_date) { inlineErr(btn, 'Choose the first date.', fel(f, 'from')); return true; }
    if (!b.end_date || b.end_date < b.start_date) { inlineErr(btn, 'Choose a last date on or after the first.', fel(f, 'to')); return true; }
    if (!b.day_of_week.length) { inlineErr(btn, 'Tick at least one day of the week.', $('input[name="day"]', f)); return true; }
    return false;
  }

  /* ── One session ────────────────────────────────────────────────────────── */

  function renderSession(id) {
    S.sessionView = Number(id) || S.sessionView;
    paint(loading('Loading the session…'));
    screenReq('session', '&id=' + encodeURIComponent(S.sessionView || '')).then(function (d) {
      var s = d.session || {}, can = d.can || {}, rg = d.register || {}, ck = d.clock;
      S.sessionCohort = s.cohort_id;
      var back = d.role === 'class' ? '<button type="button" class="p-ghost p-lead" data-screen="cohort" data-arg="' + esc(s.cohort_id) + '"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i>' + esc(s.cohort_title || 'Class') + '</button>'
        : backTo('classes', 'Classes');
      var html = back + h1(s.title || 'Session', [s.cohort_title, whenOf(s.scheduled_at), s.mode_label].filter(Boolean).join(' · '))
        + '<div class="p-stack">';
      if (s.status !== 'scheduled') html += notice(s.status === 'cancelled' ? 'Cancelled' + (s.cancellation_reason ? ': ' + s.cancellation_reason : '.') : 'Held.', s.status === 'cancelled' ? 'warn' : 'good', s.status === 'cancelled' ? 'ban' : 'circle-check');
      if (d.role === 'cover') html += notice('You are covering this session. Its class\'s timetable stays with its teachers.', '', 'user-clock');
      var guests = d.makeup_guests || [];
      if (guests.length) html += notice('Make-up ' + (guests.length === 1 ? 'guest' : 'guests') + ' from another group: ' + guests.join(', ') + '.', '', 'user-plus');

      if (can.register) {
        html += '<section class="p-card"><div class="p-line"><span class="p-title">Register</span><span class="p-caption p-num">' + esc(rg.marked + ' of ' + rg.total + ' marked') + '</span></div>'
          + '<div class="p-actions p-gap-t"><button type="button" class="p-primary" data-screen="register" data-session="' + esc(s.id) + '">' + (rg.marked ? 'Open the register' : 'Take the register') + '</button>'
          + '<button type="button" class="p-outline" data-screen="qr" data-arg="' + esc(s.id) + '"><i class="fa-solid fa-qrcode" aria-hidden="true"></i> Check-in code</button></div>'
          + (can.online ? '<div class="p-actions p-gap-t"><a class="p-outline" href="/portal/live.html?session=' + esc(s.id) + '"><i class="fa-solid fa-video" aria-hidden="true"></i> Open the online class</a></div>' : '')
          + '</section>';
      }
      if (can.clock) {
        var cin = ck && ck.clock_in_at, cout = ck && ck.clock_out_at;
        html += '<section class="p-card" data-err-host><div class="p-title">You at this class</div>'
          + '<p class="p-caption">' + esc(cin ? 'Clocked in ' + fmtTime(cin) + (Number(ck.minutes_late) ? ' · ' + ck.minutes_late + ' min late' : '') + (cout ? ' · out ' + fmtTime(cout) : '') : 'Not clocked in yet.') + '</p>'
          + '<div class="p-actions p-gap-t">'
          + (cin ? '' : '<button type="button" class="p-outline" data-act="clock" data-dir="in">Clock in</button>')
          + (cin && !cout ? '<button type="button" class="p-outline" data-act="clock" data-dir="out">Clock out</button>' : '')
          + '</div>' + errSlot() + '</section>';
      }
      if (can.manage) {
        var day = s.scheduled_at ? String(s.scheduled_at).slice(0, 10) : '', tm = s.scheduled_at ? String(s.scheduled_at).slice(11, 16) : '';
        html += '<form class="p-card" data-form="sess-move" data-err-host novalidate><h2 class="p-title">Move it</h2>'
          + '<div class="i-pair">' + fld('mvDate', 'New date', '<input id="mvDate" name="date" type="date" value="' + esc(day) + '" required>')
          + fld('mvTime', 'New start time', '<input id="mvTime" name="time" type="time" value="' + esc(tm) + '" required>') + '</div>'
          + fld('mvWhy', 'Why (optional, the class is told)', '<input id="mvWhy" name="reason" maxlength="300">')
          + errSlot() + '<button type="submit" class="p-action p-outline">Move the session</button></form>';
        html += '<section class="p-card" data-err-host><h2 class="p-title">Tell the class</h2>'
          + '<p class="p-caption">Sends each enrolled student a reminder by email.</p>'
          + '<button type="button" class="p-action p-outline p-gap-t" data-act="sess-remind">Send a reminder</button>' + errSlot() + '</section>';
        html += '<form class="p-card" data-form="sess-link" data-err-host novalidate><h2 class="p-title">Call link</h2>'
          + fld('lkUrl', 'A Zoom, Meet or other link (blank removes it)', '<input id="lkUrl" name="link" type="url" inputmode="url" placeholder="https://" value="' + esc(s.meeting_link || '') + '">')
          + errSlot() + '<button type="submit" class="p-action p-outline">Save the link</button></form>';
        html += '<form class="p-card" data-form="sess-status" data-err-host novalidate><h2 class="p-title">Held or cancelled</h2>'
          + fld('stWhy', 'If cancelling, why (the class is told)', '<input id="stWhy" name="reason" maxlength="300">')
          + errSlot()
          + '<div class="p-actions"><button type="submit" class="p-outline" data-status="held">Mark it held</button>'
          + '<button type="submit" class="p-outline" data-status="cancelled">Cancel it</button></div></form>';
      }
      html += '<form class="p-card" data-form="lesson-record" data-err-host novalidate><h2 class="p-title">Lesson record</h2>'
        + fld('lrTopics', 'Topics covered', '<input id="lrTopics" name="topics" maxlength="2000" value="' + esc(s.topics || '') + '" placeholder="C major scale, inversions">')
        + fld('lrNotes', 'For families: what was taught and how it went', '<textarea id="lrNotes" name="notes" maxlength="8000">' + esc(s.lesson_notes || '') + '</textarea>',
              'Every family in the class reads this. Leave out anything about one child.')
        + fld('lrOut', 'What the class can now do', '<textarea id="lrOut" name="outcomes" maxlength="2000">' + esc(s.learning_outcomes || '') + '</textarea>')
        + fld('lrPrac', 'Set to practise', '<textarea id="lrPrac" name="practice" maxlength="2000">' + esc(s.practice_set || '') + '</textarea>',
              'Families see this and the topics in their class summary. Due within two hours of the class.')
        + fld('lrPriv', 'Private note (staff only)', '<textarea id="lrPriv" name="private" maxlength="8000">' + esc(s.private_notes || '') + '</textarea>',
              'For you and the office. No family or student sees it.')
        + '<div data-lr-names hidden></div>'
        + errSlot() + '<button type="submit" class="p-action p-outline">Save the record</button></form>';

      var rp = d.reports;
      if (rp) {
        var qs = (rp.template && rp.template.questions) || [];
        html += '<h2 class="p-label p-gap-t">Progress reports · ' + esc(rp.written + ' of ' + rp.students.length + ' written') + '</h2>'
          + '<p class="p-caption">' + esc(rp.rule) + '</p>'
          + (rp.template ? '' : notice('No report questions are set up, so only your note is sent. The office sets the questions.', 'warn', 'triangle-exclamation'))
          + rp.students.map(function (st) {
            var a = st.answers || {};
            return '<form class="p-card" data-form="progress" data-student="' + esc(st.id) + '" data-err-host novalidate>'
              + '<div class="p-line"><span class="p-title">' + esc(st.name) + '</span>' + (st.written ? '<span class="p-chip is-good">' + (st.sent ? 'Sent' : 'Saved') + '</span>' : '') + '</div>'
              + qs.map(function (q, i) {
                var qid = 'pq' + st.id + '_' + i, v = a[q.label] != null ? String(a[q.label]) : '', ctl;
                if (q.type === 'textarea') ctl = '<textarea id="' + qid + '" data-q="' + esc(q.label) + '">' + esc(v) + '</textarea>';
                else if (q.type === 'rating' || q.type === 'select') {
                  var opts = q.type === 'rating' ? ['1', '2', '3', '4', '5'] : (q.options || []);
                  ctl = '<select id="' + qid + '" data-q="' + esc(q.label) + '"><option value="">—</option>' + opts.map(function (o) {
                    return '<option value="' + esc(o) + '"' + (String(o) === v ? ' selected' : '') + '>' + esc(o) + (q.type === 'rating' ? ' of 5' : '') + '</option>'; }).join('') + '</select>';
                } else ctl = '<input id="' + qid + '" data-q="' + esc(q.label) + '" value="' + esc(v) + '">';
                return fld(qid, q.label + (q.required ? ' (needed)' : ''), ctl);
              }).join('')
              + fld('pn' + st.id, 'Your note (optional)', '<textarea id="pn' + st.id + '" name="narrative" maxlength="3000">' + esc(st.narrative || '') + '</textarea>')
              + errSlot() + '<button type="submit" class="p-action p-outline">' + (st.written ? 'Update and resend' : 'Send the report') + '</button></form>';
          }).join('');
      }
      paint(html + '</div>');
    }).catch(function (err) { paint(backTo('classes', 'Classes') + h1('Session') + empty('triangle-exclamation', errOf(err, 'Could not load the session.'))); });
  }

  /* The session check-in code. Drawn by the vendored qrcodejs into a canvas that
     is never attached, then shown as an <img> this file made — so the page gets
     the picture and none of the library's inline styling. */
  function renderQr(id) {
    var sid = Number(id) || S.sessionView;
    paint(loading('Making the check-in code…'));
    API.request('instructor/session-attendance-qr?session_id=' + encodeURIComponent(sid), { method: 'GET' }).then(function (r) {
      var img = '';
      try {
        if (window.QRCode && r.url) {
          var tmp = document.createElement('div');
          new window.QRCode(tmp, { text: r.url, width: 320, height: 320, correctLevel: window.QRCode.CorrectLevel.M });
          var cv = tmp.querySelector('canvas');
          if (cv) img = '<img class="i-qr-img" src="' + cv.toDataURL('image/png') + '" alt="Check-in code for this session" width="320" height="320">';
        }
      } catch (e) { img = ''; }
      paint('<button type="button" class="p-ghost p-lead" data-screen="session" data-arg="' + esc(sid) + '"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i>Session</button>'
        + h1('Scan to check in', [r.cohort_title, r.session_title, r.date ? fmtDate(r.date) : null].filter(Boolean).join(' · '))
        + '<div class="p-stack"><section class="p-card i-qr">' + (img || '<p class="p-body">The code could not be drawn here. Students can open the link below.</p>')
        + '<p class="p-caption i-qr-url"><a class="p-link" href="' + esc(r.url) + '" target="_blank" rel="noopener">' + esc(r.url) + '</a></p></section>'
        + notice('Enrolled students sign in and scan it. It works on the day of this session only.') + '</div>');
    }).catch(function (err) { paint(h1('Check-in code') + empty('triangle-exclamation', errOf(err, 'Could not make the code.'))); });
  }

  /* ── Assignments and hand-ins ──────────────────────────────────────────── */

  function renderAssignments() {
    paint(loading('Loading assignments…'));
    screenReq('assignments').then(function (d) {
      var t = d.targets || {}, sets = d.sets || [];
      var opts = ((t.cohorts || []).length ? '<optgroup label="A whole class">' + t.cohorts.map(function (c) {
          return '<option value="cohort:' + esc(c.id) + '">' + esc(c.title + ' (' + c.students + ' ' + plural(Number(c.students), 'student', 'students') + ')') + '</option>'; }).join('') + '</optgroup>' : '')
        + ((t.students || []).length ? '<optgroup label="One student">' + t.students.map(function (s) {
          return '<option value="student:' + esc(s.id) + '">' + esc(s.name) + '</option>'; }).join('') + '</optgroup>' : '');
      var html = h1('Assignments', 'Set work, then see who has handed it in.') + '<div class="p-stack">';
      html += opts
        ? '<form class="p-card" data-form="assign" data-err-host novalidate><h2 class="p-title">Set an assignment</h2>'
          + fld('asTo', 'Set it to', '<select id="asTo" name="to" required>' + opts + '</select>')
          + fld('asTitle', 'Title', '<input id="asTitle" name="title" maxlength="160" required placeholder="C major scale, hands together">')
          + fld('asWhat', 'What to do (optional)', '<textarea id="asWhat" name="instructions" maxlength="4000"></textarea>')
          + '<div class="i-pair">' + fld('asDue', 'Due (optional)', '<input id="asDue" name="due" type="date">')
          + fld('asRef', 'A recording to play against (optional)', '<input id="asRef" name="ref" type="url" inputmode="url" placeholder="https://">') + '</div>'
          + errSlot() + '<button type="submit" class="p-action p-primary">Set it</button></form>'
        : empty('list-check', 'You can set work once you teach a class with students in it.');
      html += '<section class="p-card is-flush"><div class="p-card-head"><span class="p-label">Set so far</span></div>'
        + (sets.length ? '<div class="p-rows">' + sets.map(function (x) {
          var cap = [x['for'], x.due_on ? 'due ' + fmtDate(x.due_on) : null,
                     x.handed_in + ' of ' + x.count + ' handed in', x.answered ? x.answered + ' marked' : null].filter(Boolean).join(' · ');
          return '<div class="p-row" data-err-host><button type="button" class="p-row-main i-rowbtn" data-screen="handins" data-arg="' + esc(x.key) + '">'
            + '<span class="p-title">' + esc(x.title) + '</span><span class="p-caption">' + esc(cap) + '</span></button>'
            + (x.can_remove ? '<button type="button" class="p-ghost" data-act="asg-remove" data-ids="' + esc(x.ids.join(',')) + '">Remove<span class="p-sr"> ' + esc(x.title) + '</span></button>' : '')
            + '</div>';
        }).join('') + '</div>' : '<p class="p-body i-pad">Nothing set yet.</p>') + '</section>'
        + '<p class="p-meta">' + esc(d.marks_rule || '') + '</p>';
      paint(html + '</div>');
    }).catch(function (err) { paint(h1('Assignments') + empty('triangle-exclamation', errOf(err, 'Could not load assignments.'))); });
  }

  var HANDIN = { waiting: 'Not handed in', done: 'Marked done by the student', to_mark: 'Handed in — to mark', marked: 'Marked', redo: 'Asked for another go' };
  function renderHandins(key) {
    S.handinKey = key || S.handinKey;
    paint(loading('Loading who has handed in…'));
    screenReq('handins', '&set=' + encodeURIComponent(S.handinKey || '')).then(function (d) {
      var x = d.set || {}, rows = x.rows || [];
      var html = backTo('assignments', 'Assignments') + h1(x.title || 'Assignment', [x['for'], x.due_on ? 'due ' + fmtDate(x.due_on) : null].filter(Boolean).join(' · '))
        + '<div class="p-stack">' + (x.instructions ? '<section class="p-card"><p class="p-body">' + esc(x.instructions) + '</p></section>' : '');
      html += rows.map(function (r) {
        var tone = r.state === 'to_mark' ? ' is-warn' : (r.state === 'marked' ? ' is-good' : '');
        var out = '<section class="p-card" data-err-host><div class="p-line"><span class="p-title">' + esc(r.student_name) + '</span>'
          + '<span class="p-chip' + tone + '">' + esc(HANDIN[r.state] || r.state) + '</span></div>';
        if (r.submission_id) {
          out += '<p class="p-caption">' + esc('Handed in ' + fmtDate(r.submitted_at)) + (r.note ? ' · ' + esc(r.note) : '') + '</p>'
            /* Not while it waits to be marked: opening the video here, before the
               audio-only sheet, is exactly the bias the sheet exists to prevent. */
            + (r.artifact_url && r.state !== 'to_mark' ? '<p><a class="p-link" href="' + esc(r.artifact_url) + '" target="_blank" rel="noopener">Open what they handed in</a></p>' : '')
            + (r.feedback_comments ? '<div class="i-desc p-gap-t"><div class="p-label">You said</div><div class="p-body">' + esc(r.feedback_comments) + '</div></div>' : '');
          if (r.state === 'to_mark') {
            out += '<div class="p-actions p-gap-t"><button type="button" class="p-primary" data-sheet-mark="' + esc(r.submission_id) + '">Mark it</button></div>';
          }
          if (r.state === 'to_mark' || r.state === 'marked') {
            out += '<details class="i-fold p-gap-t"><summary class="p-title">Ask for another go</summary>'
              + '<form data-form="redo" data-sub="' + esc(r.submission_id) + '" data-err-host novalidate>'
              + fld('rd' + r.submission_id, 'What to do differently', '<textarea id="rd' + r.submission_id + '" name="comments" maxlength="3000" required></textarea>')
              + errSlot() + '<button type="submit" class="p-action p-outline">Send it back</button></form></details>';
          }
          out += '<details class="i-fold p-gap-t"><summary class="p-title">Notes on the recording · ' + (r.markers || []).length + '</summary>'
            + ((r.markers || []).length ? '<ul class="i-marks-list">' + r.markers.map(function (m) {
                return '<li data-err-host><span class="p-num p-strong">' + esc(mmss(m.at)) + '</span><span class="p-row-main">' + esc(m.comment) + '</span>'
                  + '<button type="button" class="p-ghost" data-act="marker-del" data-id="' + esc(m.id) + '">Remove<span class="p-sr"> the note at ' + esc(mmss(m.at)) + '</span></button></li>';
              }).join('') + '</ul>' : '')
            + '<form data-form="marker" data-sub="' + esc(r.submission_id) + '" data-err-host novalidate><div class="i-pair">'
            + fld('mkAt' + r.submission_id, 'At (minutes:seconds)', '<input id="mkAt' + r.submission_id + '" name="at" inputmode="numeric" placeholder="1:05" required>')
            + fld('mkC' + r.submission_id, 'The note', '<input id="mkC' + r.submission_id + '" name="comment" maxlength="500" required>')
            + '</div>' + errSlot() + '<button type="submit" class="p-action p-outline">Pin the note</button></form></details>';
        }
        return out + '</section>';
      }).join('');
      paint(html + '<p class="p-meta">' + esc(d.marks_rule || '') + '</p></div>');
    }).catch(function (err) { paint(backTo('assignments', 'Assignments') + h1('Assignment') + empty('triangle-exclamation', errOf(err, 'Could not load the hand-ins.'))); });
  }

  /* ── Gradebook ─────────────────────────────────────────────────────────── */

  function renderGradebook() {
    paint(loading('Loading the gradebook…'));
    screenReq('gradebook').then(function (d) {
      var gs = d.groups || [];
      var html = h1('Gradebook', d.rule) + '<div class="p-stack">';
      html += gs.length ? gs.map(function (g) {
        return '<section class="p-card is-flush"><div class="p-card-head"><span class="p-label">' + esc(g.cohort_title) + '</span></div><div class="p-rows">'
          + g.rows.map(function (r) {
            return '<button type="button" class="p-row" data-screen="grades" data-arg="' + esc(r.id) + '">'
              + '<span class="p-row-main"><span class="p-title">' + esc(r.student_name) + '</span>'
              + '<span class="p-caption">' + esc([r.course, r.my_marks + ' ' + plural(r.my_marks, 'mark', 'marks') + ' from you'].filter(Boolean).join(' · ')) + '</span></span>'
              + '<span class="p-caption p-strong">' + esc(r.outcome) + '</span>'
              + '<i class="fa-solid fa-chevron-right p-row-go" aria-hidden="true"></i></button>';
          }).join('') + '</div></section>';
      }).join('') : empty('graduation-cap', 'No course students to grade yet. They appear once the office places them in a class you teach.');
      paint(html + '</div>');
    }).catch(function (err) { paint(h1('Gradebook') + empty('triangle-exclamation', errOf(err, 'Could not load the gradebook.'))); });
  }

  function renderGrades(id) {
    S.gradesId = Number(id) || S.gradesId;
    paint(loading('Loading their marks…'));
    screenReq('grades', '&id=' + encodeURIComponent(S.gradesId || '')).then(function (d) {
      var e = d.enrolment || {}, comps = d.components || [], rubrics = d.rubrics || [];
      S.rubrics = rubrics;
      var compOpts = comps.map(function (c) { return '<option value="' + esc(c.code) + '">' + esc(c.name) + '</option>'; }).join('');
      var html = backTo('gradebook', 'Gradebook') + h1(e.student_name || 'Student', [e.course, e.cohort_title].filter(Boolean).join(' · '))
        + '<div class="p-stack"><p class="p-caption">Where they stand: <span class="p-strong">' + esc(e.outcome || '') + '</span></p>';
      html += '<form class="p-card" data-form="mark-add" data-err-host novalidate><h2 class="p-title">Record a mark</h2>'
        + fld('mkComp', 'Component', '<select id="mkComp" name="type">' + compOpts + '</select>')
        + '<div class="i-pair">' + fld('mkScore', 'Mark', '<input id="mkScore" name="score" type="number" min="0" step="0.5" inputmode="decimal" required>')
        + fld('mkMax', 'Out of', '<input id="mkMax" name="max" type="number" min="1" step="0.5" value="100" inputmode="decimal">') + '</div>'
        + '<div class="i-pair">' + fld('mkWeek', 'Week (optional)', '<input id="mkWeek" name="week" type="number" min="1" max="24" inputmode="numeric">')
        + fld('mkNote', 'Note (optional)', '<input id="mkNote" name="notes" maxlength="300">') + '</div>'
        + errSlot() + '<button type="submit" class="p-action p-primary">Record the mark</button></form>';
      html += '<section class="p-card is-flush"><div class="p-card-head"><span class="p-label">Marks you gave</span></div>'
        + ((d.marks || []).length ? '<div class="p-rows">' + d.marks.map(function (m) {
          return '<div class="p-row i-mark" data-err-host><span class="p-row-main"><span class="p-title">' + esc(m.component) + ' · <span class="p-num">' + esc(m.score + ' of ' + m.max) + '</span></span>'
            + '<span class="p-caption">' + esc([m.week ? 'week ' + m.week : null, m.notes, fmtDate(m.at)].filter(Boolean).join(' · ')) + '</span>'
            + '<details class="i-fold"><summary class="p-link">Correct it</summary>'
            + '<form data-form="mark-edit" data-id="' + esc(m.id) + '" data-err-host novalidate><div class="i-pair">'
            + fld('me' + m.id, 'Mark', '<input id="me' + m.id + '" name="score" type="number" min="0" step="0.5" value="' + esc(m.score) + '" inputmode="decimal">')
            + fld('mx' + m.id, 'Out of', '<input id="mx' + m.id + '" name="max" type="number" min="1" step="0.5" value="' + esc(m.max) + '" inputmode="decimal">')
            + '</div>' + errSlot() + '<button type="submit" class="p-outline">Save the correction</button></form></details></span>'
            + '<button type="button" class="p-ghost" data-act="mark-void" data-id="' + esc(m.id) + '">Remove<span class="p-sr"> this mark</span></button></div>';
        }).join('') + '</div>' : '<p class="p-body i-pad">You have not recorded a mark for them yet.</p>') + '</section>'
        + '<p class="p-meta">' + esc(d.rule || '') + '</p>';
      html += '<details class="p-card i-fold"><summary class="p-title">Score with a rubric</summary>'
        + (rubrics.length ? '<form data-form="rubric-grade" data-err-host novalidate>'
          + fld('rbPick', 'Rubric', '<select id="rbPick" name="rubric"><option value="">Choose a rubric…</option>' + rubrics.map(function (r) {
              return '<option value="' + esc(r.id) + '">' + esc(r.title) + '</option>'; }).join('') + '</select>')
          + '<div id="rbCrit"></div>'
          + fld('rbComp', 'Component', '<select id="rbComp" name="type">' + compOpts + '</select>')
          + fld('rbNote', 'Note for the record (optional)', '<input id="rbNote" name="feedback" maxlength="500">')
          + errSlot() + '<button type="submit" class="p-action p-outline">Score it</button></form>'
          : '<p class="p-body">No rubrics yet — make one below.</p>')
        + '</details>';
      html += '<details class="p-card i-fold"><summary class="p-title">Make a rubric</summary>'
        + '<form data-form="rubric-new" data-err-host novalidate>'
        + fld('rnTitle', 'Title', '<input id="rnTitle" name="title" maxlength="190" required placeholder="Piano technique — Grade 2">')
        + fld('rnCrit', 'Criteria — one per line: name | points | weight', '<textarea id="rnCrit" name="criteria" required placeholder="Note accuracy | 10 | 1&#10;Rhythm | 10 | 1"></textarea>')
        + errSlot() + '<button type="submit" class="p-action p-outline">Make the rubric</button></form></details>';
      paint(html + '</div>');
    }).catch(function (err) { paint(backTo('gradebook', 'Gradebook') + h1('Marks') + empty('triangle-exclamation', errOf(err, 'Could not load their marks.'))); });
  }
  function paintRubricCriteria(rid) {
    var host = $('#rbCrit');
    if (!host) return;
    var r = (S.rubrics || []).filter(function (x) { return String(x.id) === String(rid); })[0];
    host.innerHTML = r ? r.criteria.map(function (c) {
      return fld('rc' + c.id, c.label + ' (out of ' + c.max + ')', '<input id="rc' + c.id + '" data-crit-id="' + esc(c.id) + '" type="number" min="0" max="' + esc(c.max) + '" step="0.5" inputmode="decimal">');
    }).join('') : '';
  }

  /* ── Analytics — formative only ─────────────────────────────────────────── */

  function renderAnalytics() {
    paint(loading('Loading your figures…'));
    screenReq('analytics').then(function (d) {
      /* The sentence comes FIRST and from the payload (MAM_ANALYTICS_INSTRUCTOR_NOTICE):
         these figures exist to spot where help is needed, never to rank. The
         classes arrive ordered by name and this file does not re-sort them. */
      var html = h1('Analytics', 'Your classes, for spotting where help would make a difference.')
        + '<div class="p-stack">' + notice(d.notice, 'warn', 'scale-balanced');
      var cs = d.cohorts || [];
      html += cs.length ? cs.map(function (c) {
        var rows = [['Students', String(c.students)],
                    ['Attendance', c.attendance_pct == null ? null : c.attendance_pct + '% of marked sessions'],
                    ['Lessons finished', c.completion_pct == null ? null : c.completion_pct + '%'],
                    ['Average lesson mark', c.avg_mastery == null ? null : c.avg_mastery + '%']];
        return '<section class="p-card"><div class="p-title">' + esc(c.title) + '</div>'
          + '<p class="p-caption">' + esc([c.course_name, c.level_name].filter(Boolean).join(' · ')) + '</p>'
          + '<dl class="i-known p-gap-t">' + rows.map(function (r) {
            return '<div><dt>' + esc(r[0]) + '</dt><dd' + (r[1] ? '' : ' class="is-none"') + '>' + esc(r[1] || 'Not enough yet') + '</dd></div>';
          }).join('') + '</dl>'
          + (c.comparable ? '' : '<p class="p-meta p-gap-t">' + esc('Averages are withheld below ' + d.min_roster + ' students — on a class this size they say more about chance than teaching.') + '</p>')
          + '</section>';
      }).join('') : empty('chart-line', 'Figures appear once you have students and registers.');
      var a = d.arrival || {}, b = a.buckets || {};
      var tot = (b.early || 0) + (b.on_time || 0) + (b.late || 0) + (b.very_late || 0);
      if (tot > 0) {
        html += '<section class="p-card"><div class="p-line"><span class="p-title">When students arrive</span>'
          + (a.punctual_pct != null ? '<span class="p-caption">' + esc(a.punctual_pct + '% on time') + '</span>' : '') + '</div>'
          + [['early', 'Early or on the dot'], ['on_time', 'Within 5 minutes'], ['late', '5–15 minutes late'], ['very_late', 'More than 15 minutes late']].map(function (x) {
            var n = b[x[0]] || 0;
            return '<div class="i-arr p-gap-t"><div class="p-line"><span class="p-caption">' + esc(x[1]) + '</span><span class="p-num p-strong">' + n + '</span></div>'
              + '<span class="p-bar"><span class="is-secure" data-pct="' + pctN(n / tot * 100) + '"></span></span></div>';
          }).join('')
          + (a.no_shows ? '<p class="p-caption p-gap-t">' + esc(a.no_shows + ' absences recorded') + '</p>' : '') + '</section>';
      }
      paint(html + '</div>');
    }).catch(function (err) { paint(h1('Analytics') + empty('triangle-exclamation', errOf(err, 'Could not load your figures.'))); });
  }

  /* ── Notices and resources ──────────────────────────────────────────────── */

  function renderNotices() {
    paint(loading('Loading notices…'));
    screenReq('notices').then(function (d) {
      S.driveOn = !!d.drive_enabled;
      var au = d.audiences || [];
      var auOpts = au.map(function (a) { return '<option value="' + esc(a.id) + '">' + esc(a.title) + '</option>'; }).join('');
      var html = h1('Notices and resources', 'Posted to a class you teach.') + '<div class="p-stack">';
      if (!au.length) html += empty('bullhorn', 'You can post once you teach a class.');
      else {
        html += '<form class="p-card" data-form="announce" data-err-host novalidate><h2 class="p-title">Post a notice</h2>'
          + '<p class="p-caption">' + esc(d.screen_rule || '') + '</p>'
          + fld('anTo', 'To', '<select id="anTo" name="cohort">' + auOpts + '</select>')
          + fld('anTitle', 'Title (optional)', '<input id="anTitle" name="title" maxlength="160" placeholder="Recital this Friday">')
          + fld('anBody', 'Message', '<textarea id="anBody" name="body" maxlength="4000" required></textarea>')
          + errSlot() + '<button type="submit" class="p-action p-primary">Post it</button></form>';
        html += '<form class="p-card" data-form="resource" data-err-host novalidate><h2 class="p-title">Share a resource</h2>'
          + '<div class="i-pair">' + fld('rsTo', 'With', '<select id="rsTo" name="cohort">' + auOpts + '</select>')
          + fld('rsType', 'Kind', '<select id="rsType" name="type"><option value="link">Link</option><option value="sheet">Sheet music</option><option value="video">Video</option><option value="doc">Document</option></select>') + '</div>'
          + fld('rsTitle', 'Title', '<input id="rsTitle" name="title" maxlength="200" required placeholder="Week 3 scales sheet">')
          + (S.driveOn ? fld('rsFile', 'Upload a file (video, PDF, audio or image)', '<input id="rsFile" name="file" type="file" accept="video/*,audio/*,image/*,.pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx">', 'Kept in the academy\'s Drive. Up to 256 MB.') : '')
          + fld('rsUrl', S.driveOn ? '…or paste a link' : 'Link', '<input id="rsUrl" name="url" type="url" inputmode="url" placeholder="https://">')
          + errSlot() + '<button type="submit" class="p-action p-outline">Share it</button></form>';
      }
      var an = d.announcements || [];
      html += '<section class="p-card is-flush"><div class="p-card-head"><span class="p-label">Posted</span></div>'
        + (an.length ? '<div class="p-rows">' + an.map(function (a) {
          return '<div class="p-row"><span class="p-row-main"><span class="p-title">' + esc(a.title || 'Notice') + '</span>'
            + '<span class="p-body i-pre">' + esc(a.body) + '</span>'
            + '<span class="p-caption">' + esc([a.cohort_title, a.author, fmtDate(a.created_at)].filter(Boolean).join(' · ')) + '</span></span></div>';
        }).join('') + '</div>' : '<p class="p-body i-pad">Nothing posted yet.</p>') + '</section>';
      var rs = d.resources || [];
      html += '<section class="p-card is-flush"><div class="p-card-head"><span class="p-label">Shared</span></div>'
        + (rs.length ? '<div class="p-rows">' + rs.map(function (r) {
          return '<div class="p-row"><i class="fa-solid fa-' + ({ sheet: 'file-lines', video: 'video', doc: 'file' }[r.type] || 'link') + ' p-row-ico" aria-hidden="true"></i>'
            + '<span class="p-row-main">' + (r.url ? '<a class="p-link" href="' + esc(r.url) + '" target="_blank" rel="noopener">' + esc(r.title) + '</a>' : '<span class="p-title">' + esc(r.title) + '</span>')
            + '<span class="p-caption">' + esc([r.cohort_title, fmtDate(r.created_at)].filter(Boolean).join(' · ')) + '</span></span></div>';
        }).join('') + '</div>' : '<p class="p-body i-pad">Nothing shared yet.</p>') + '</section>';
      paint(html + '</div>');
    }).catch(function (err) { paint(h1('Notices and resources') + empty('triangle-exclamation', errOf(err, 'Could not load notices.'))); });
  }

  /* ── Recitals: is your student's piece ready? (recital-hall.php) ───────── */

  function renderRecitals() {
    paint(loading('Loading recital pieces…'));
    screenReq('recitals').then(function (d) {
      var ps = d.pieces || [];
      var html = h1('Recitals', 'Pieces your students have offered. Say whether each is ready.') + '<div class="p-stack">';
      if (!ps.length) html += empty('masks-theater', 'None of your students has offered a piece for a recital being planned.');
      else html += '<p class="p-caption">' + esc(d.rule || '') + '</p>';
      ps.forEach(function (p) {
        var said = p.teacher_verdict === 'ready' ? '<span class="p-chip is-good">You said ready</span>'
          : p.teacher_verdict === 'not_yet' ? '<span class="p-chip">You said not yet</span>' : '<span class="p-chip is-warn">Waiting for you</span>';
        html += '<form class="p-card" data-form="recital-verdict" data-item="' + esc(p.id) + '" data-err-host novalidate>'
          + '<div class="p-line"><h2 class="p-title">' + esc(p.title) + '</h2>' + said + '</div>'
          + '<p class="p-caption">' + esc([p.student_name, p.composer, p.instrument, p.duration_min ? p.duration_min + ' min' : null].filter(Boolean).join(' · ')) + '</p>'
          + '<p class="p-caption">' + esc([p.recital_title, p.starts_at ? fmtDate(p.starts_at) : 'date to be set', p.status === 'accepted' ? 'on the programme' : 'waiting for the office'].join(' · ')) + '</p>'
          + fld('rvNote' + esc(p.id), 'If not yet: what to work on (the student reads this)', '<textarea id="rvNote' + esc(p.id) + '" name="note" maxlength="600">' + esc(p.teacher_note || '') + '</textarea>')
          + errSlot()
          + '<div class="p-actions"><button type="submit" class="p-action p-primary" value="ready">Ready</button>'
          + '<button type="submit" class="p-action p-outline" value="not_yet">Not yet</button></div></form>';
      });
      paint(html + '</div>');
    }).catch(function (err) { paint(h1('Recitals') + empty('triangle-exclamation', errOf(err, 'Could not load recital pieces.'))); });
  }

  /* ── Your account ───────────────────────────────────────────────────────── */

  function renderAccount() {
    paint(loading('Loading your account…'));
    screenReq('account').then(function (d) {
      var me = d.me || {}, pr = d.profile || {};
      var html = h1('Your account') + '<div class="p-stack">';
      if (me.temp_password) html += notice('You are signed in with a temporary password. Choose your own below.', 'warn', 'key');
      html += '<form class="p-card" data-form="profile" data-err-host novalidate><h2 class="p-title">Your details</h2>'
        + fld('acName', 'Full name', '<input id="acName" name="name" maxlength="120" autocomplete="name" required value="' + esc(me.name) + '">')
        + fld('acPhone', 'Phone', '<input id="acPhone" name="phone" type="tel" maxlength="24" autocomplete="tel" value="' + esc(me.phone) + '">')
        + '<p class="p-caption">' + esc('Email ' + (me.email || '—') + '. The office changes it.') + '</p>'
        + fld('acSpec', 'What you teach', '<input id="acSpec" name="specialties" maxlength="300" placeholder="Piano, theory, choral" value="' + esc(pr.specialties) + '">')
        + fld('acYears', 'Years teaching', '<input id="acYears" name="years" type="number" min="0" max="80" inputmode="numeric" value="' + esc(pr.years_experience == null ? '' : pr.years_experience) + '">')
        + fld('acBio', 'A short bio (shown on the faculty page)', '<textarea id="acBio" name="bio" maxlength="1000">' + esc(pr.bio) + '</textarea>')
        + errSlot() + '<button type="submit" class="p-action p-primary">Save my details</button></form>';
      html += '<form class="p-card" data-form="password" data-err-host novalidate><h2 class="p-title">Password</h2>'
        + fld('pwCur', 'Current password', '<input id="pwCur" name="current" type="password" autocomplete="current-password" required>')
        + fld('pwNew', 'New password (8 characters or more)', '<input id="pwNew" name="next" type="password" autocomplete="new-password" minlength="8" required>')
        + errSlot() + '<button type="submit" class="p-action p-outline">Change my password</button></form>';
      html += '<section class="p-card is-flush"><div class="p-card-head"><span class="p-label">Where you are signed in</span></div><div id="acSessions">' + loading('Loading…') + '</div></section>';
      paint(html + '</div>');
      loadSignins();
    }).catch(function (err) { paint(h1('Your account') + empty('triangle-exclamation', errOf(err, 'Could not load your account.'))); });
  }
  function uaName(ua) {
    ua = String(ua || '');
    if (!ua) return 'A device';
    var b = /Edg\//.test(ua) ? 'Edge' : (/OPR\//.test(ua) ? 'Opera' : (/Firefox\//.test(ua) ? 'Firefox'
      : (/Chrome\//.test(ua) ? 'Chrome' : (/Safari\//.test(ua) ? 'Safari' : 'A browser'))));
    var o = /Android/.test(ua) ? 'Android' : (/iPhone|iPad/.test(ua) ? 'iPhone or iPad' : (/Windows/.test(ua) ? 'Windows'
      : (/Mac OS X/.test(ua) ? 'Mac' : (/Linux/.test(ua) ? 'Linux' : ''))));
    return b + (o ? ' on ' + o : '');
  }
  function loadSignins() {
    var host = $('#acSessions');
    if (!host) return;
    API.request('auth/sessions', { method: 'GET' }).then(function (r) {
      var ss = r.sessions || [];
      host.innerHTML = '<div class="p-rows">' + ss.map(function (s) {
        return '<div class="p-row" data-err-host><span class="p-row-main"><span class="p-title">' + esc(uaName(s.ua)) + '</span>'
          + '<span class="p-caption">' + esc(['signed in ' + fmtDate(s.created_at), s.current ? 'this device' : null].filter(Boolean).join(' · ')) + '</span></span>'
          + (s.current ? '' : '<button type="button" class="p-ghost" data-act="signin-revoke" data-id="' + esc(s.id) + '">Sign it out</button>') + '</div>';
      }).join('') + '</div>'
        + (ss.length > 1 ? '<div class="p-card-foot" data-err-host><button type="button" class="p-outline" data-act="signin-others">Sign out everywhere else</button></div>' : '');
    }).catch(function (err) { host.innerHTML = '<p class="p-err" role="alert">' + errOf(err, 'Could not load where you are signed in.') + '</p>'; });
  }

  /* ── One student's attendance record ───────────────────────────────────── */

  function renderRecord(id) {
    var sid = Number(id);
    paint(loading('Loading their record…'));
    screenReq('record', '&id=' + encodeURIComponent(sid)).then(function (d) {
      var st = d.student || {}, sm = d.summary || {};
      var back = '<button type="button" class="p-ghost p-lead" data-screen="lessons" data-student="' + esc(sid) + '"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i>' + esc(st.name || 'Student') + '</button>';
      if (d.refused) { paint(back + h1(st.name || 'Student') + empty('lock', esc(d.notice))); return; }
      var html = back + h1(st.name || 'Student', 'Attendance in the classes you teach them') + '<div class="p-stack">'
        + '<div class="p-kpis">'
        + '<div class="p-kpi"><b' + (sm.attended_pct == null ? ' class="is-none"' : '') + '>' + esc(sm.attended_pct == null ? '—' : sm.attended_pct + '%') + '</b><span>attended</span></div>'
        + '<div class="p-kpi"><b>' + esc(sm.present) + '</b><span>present</span></div>'
        + '<div class="p-kpi"><b>' + esc(sm.late) + '</b><span>late</span></div>'
        + '<div class="p-kpi"><b>' + esc(sm.absent) + '</b><span>absent</span></div></div>'
        + '<p class="p-caption">' + esc('Enrolled in: ' + ((d.courses || []).map(function (c) {
            return [c.course_name, c.level_name, c.cohort_title].filter(Boolean).join(' · '); }).join('; ') || '—')) + '</p>'
        + '<p class="p-meta">' + esc(d.contact_rule || '') + '</p>';
      var rows = d.attendance || [];
      html += '<section class="p-card is-flush"><div class="p-card-head"><span class="p-label">Sessions</span></div>'
        + (rows.length ? '<div class="p-rows">' + rows.map(function (a) {
          var tone = a.status === 'present' ? ' is-good' : (a.status === 'late' ? ' is-warn' : (a.status === 'absent' || a.status === 'unauthorised' ? ' is-bad' : ''));
          return '<div class="p-row"><span class="p-row-main"><span class="p-title">' + esc(a.session_title || a.cohort_title || 'Session') + '</span>'
            + '<span class="p-caption">' + esc([a.cohort_title, whenOf(a.scheduled_at), a.notes].filter(Boolean).join(' · ')) + '</span></span>'
            + '<span class="p-chip' + tone + '">' + esc(words(a.status)) + '</span></div>';
        }).join('') + '</div>' : '<p class="p-body i-pad">No attendance recorded for them yet.</p>') + '</section>';
      paint(html + '</div>');
    }).catch(function (err) { paint(h1('Record') + empty('triangle-exclamation', errOf(err, 'Could not load their record.'))); });
  }

  /* ── The handbook — the academy's words, as an inert <template> ────────── */

  function renderHandbook() {
    var tpl = $('#handbookTpl');
    paint(h1('Instructor handbook') + '<div class="s-hb-wrap">' + (tpl ? tpl.innerHTML : '') + '</div>');
  }

  /* ── The writes for these screens. One submit listener, one click listener. ── */

  var FORMS = {
    'live-prefs': function (f, btn) {
      var pick = function (n) { var el = f.querySelector('input[name="' + n + '"]:checked'); return el ? el.value : 'default'; };
      write(btn, API.request('instructor/live-prefs', { method: 'POST', body: { cohort_id: S.cohortId, chat: pick('chat'), share: pick('share') } }),
        function () { renderCohort(S.cohortId); }, 'Saved. It applies from the next time someone joins the call.');
    },
    'recital-verdict': function (f, btn) {
      var v = btn && btn.value === 'not_yet' ? 'not_yet' : 'ready';
      if (v === 'not_yet' && fval(f, 'note').length < 8) return inlineErr(btn, 'Say in a sentence what to work on — the student reads it.', fel(f, 'note'));
      write(btn, API.request('instructor/recital-verdict', { method: 'POST', body: { item_id: Number(f.dataset.item), verdict: v, note: fval(f, 'note') || undefined } }),
        function () { renderRecitals(); }, v === 'ready' ? 'Told the office it is ready.' : 'Sent to the office and the student.');
    },
    'sess-one': function (f, btn) {
      var date = fval(f, 'date'), time = fval(f, 'time');
      if (!date) return inlineErr(btn, 'Choose the date.', fel(f, 'date'));
      if (!/^\d{2}:\d{2}$/.test(time)) return inlineErr(btn, 'Choose a start time.', fel(f, 'time'));
      write(btn, API.request('instructor/sessions', { method: 'POST', body: { action: 'create', cohort_id: S.cohortId,
        title: fval(f, 'title') || null, scheduled_at: date + ' ' + time + ':00', duration_min: Number(fval(f, 'minutes')) || 60,
        kind: fval(f, 'kind') || 'class', room: fval(f, 'room') || null } }), function (r) {
        var n = (r && r.conflicts || []).length;
        toast(n ? 'Scheduled — but it clashes with ' + n + ' other ' + plural(n, 'session', 'sessions') + '. Open it to move it.' : 'Session scheduled.', n ? 'bad' : 'good');
        renderCohort(S.cohortId);
      });
    },
    'sess-series': function (f, btn) {
      if (seriesInvalid(f, btn)) return;
      var b = seriesBody(f); b.action = 'bulk_create';
      write(btn, API.request('instructor/sessions', { method: 'POST', body: b }), function (r) {
        var c = (r && r.conflicts || []).length, sk = (r && r.skipped || []).length;
        toast(r.count + ' ' + plural(r.count, 'session', 'sessions') + ' made' + (sk ? ', ' + sk + ' left out' : '') + (c ? ', ' + c + ' clashing — open them to move them' : '') + '.', c ? 'bad' : 'good');
        renderCohort(S.cohortId);
      });
    },
    'propose': function (f, btn) {
      if (!(Number(fval(f, 'week')) > 0)) return inlineErr(btn, 'Say which week.', fel(f, 'week'));
      if (!fval(f, 'title')) return inlineErr(btn, 'Give the week a title.', fel(f, 'title'));
      write(btn, API.request('instructor/curriculum', { method: 'POST', body: { cohort_id: S.cohortId, week: Number(fval(f, 'week')),
        kind: fval(f, 'kind'), title: fval(f, 'title'), content: fval(f, 'content') || undefined } }),
        function () { renderCohort(S.cohortId); }, 'Sent for review.');
    },
    'sess-move': function (f, btn) {
      var date = fval(f, 'date'), time = fval(f, 'time');
      if (!date) return inlineErr(btn, 'Choose the new date.', fel(f, 'date'));
      if (!/^\d{2}:\d{2}$/.test(time)) return inlineErr(btn, 'Choose the new start time.', fel(f, 'time'));
      write(btn, API.request('instructor/sessions', { method: 'POST', body: { action: 'reschedule', session_id: S.sessionView,
        scheduled_at: date + ' ' + time + ':00', reason: fval(f, 'reason') || null } }), function (r) {
        var n = (r && r.conflicts || []).length;
        toast(n ? 'Moved — but it now clashes with ' + n + ' other ' + plural(n, 'session', 'sessions') + '.' : 'Session moved.', n ? 'bad' : 'good');
        renderSession(S.sessionView);
      });
    },
    'sess-link': function (f, btn) {
      var u = fval(f, 'link');
      if (u && !/^https?:\/\//i.test(u)) return inlineErr(btn, 'A link has to start with https://', fel(f, 'link'));
      write(btn, API.request('instructor/sessions', { method: 'POST', body: { action: 'set_meeting_link', session_id: S.sessionView, meeting_link: u } }),
        function () { renderSession(S.sessionView); }, u ? 'Link saved.' : 'Link removed.');
    },
    'sess-status': function (f, btn) {
      var to = btn && btn.dataset.status;
      if (to !== 'held' && to !== 'cancelled') return;
      write(btn, API.request('instructor/sessions', { method: 'POST', body: { action: 'status', session_id: S.sessionView, status: to, reason: fval(f, 'reason') || null } }),
        function () { renderSession(S.sessionView); }, to === 'held' ? 'Marked held. Progress reports are due within two hours.' : 'Cancelled.');
    },
    'lesson-record': function (f, btn) {
      write(btn, API.request('instructor/lesson-record', { method: 'POST', body: { session_id: S.sessionView,
        topics: fval(f, 'topics'), lesson_notes: fval(f, 'notes'), learning_outcomes: fval(f, 'outcomes'), practice_set: fval(f, 'practice'),
        private_notes: fval(f, 'private') } }), function (r) {
        /* The server names any child of this class that the family-facing words
           mention. Saved either way — it is a check, not a refusal. */
        var box = f.querySelector('[data-lr-names]'), names = (r && r.names) || [];
        if (!box) return;
        box.innerHTML = names.length ? notice('Every family in the class reads this note, and it names ' + names.join(', ')
          + '. If that is about one child, move it to your private note.', 'warn', 'triangle-exclamation') : '';
        box.hidden = !names.length;
      }, 'Lesson record saved.');
    },
    'progress': function (f, btn) {
      var answers = {}, missing = null;
      $$('[data-q]', f).forEach(function (el) {
        answers[el.dataset.q] = el.value;
        var lab = f.querySelector('label[for="' + el.id + '"]');
        if (!missing && !String(el.value).trim() && lab && /\(needed\)$/.test(lab.textContent)) missing = el;
      });
      if (missing) return inlineErr(btn, 'Answer every question marked "needed".', missing);
      write(btn, API.request('instructor/progress-report', { method: 'POST', body: { session_id: S.sessionView, student_id: Number(f.dataset.student),
        answers: answers, narrative: fval(f, 'narrative') || null } }), function (r) {
        toast(r && r.email_sent ? 'Report sent.' : 'Saved, but the email could not be sent — the office can resend it.', r && r.email_sent ? 'good' : 'bad');
        renderSession(S.sessionView);
      });
    },
    'assign': function (f, btn) {
      var to = fval(f, 'to').split(':'), title = fval(f, 'title'), ref = fval(f, 'ref');
      if (!title) return inlineErr(btn, 'Give it a title.', fel(f, 'title'));
      if (ref && !/^https?:\/\//i.test(ref)) return inlineErr(btn, 'A link has to start with https://', fel(f, 'ref'));
      var body = { title: title, instructions: fval(f, 'instructions'), due_on: fval(f, 'due') || null };
      if (ref) { body.reference_url = ref; body.reference_kind = /\.(mp3|m4a|aac|wav|ogg|oga|flac|webm)(\?|#|$)/i.test(ref) ? 'audio' : 'link'; }
      if (to[0] === 'cohort') body.cohort_id = Number(to[1]); else body.student_id = Number(to[1]);
      write(btn, API.request('instructor/assignment', { method: 'POST', body: body }), function (r) {
        var n = (r && r.created) || 1;
        toast('Set for ' + n + ' ' + plural(n, 'student', 'students') + '.', 'good');
        renderAssignments();
      });
    },
    'redo': function (f, btn) {
      if (!fval(f, 'comments')) return inlineErr(btn, 'Say what to do differently — they will read it.', fel(f, 'comments'));
      write(btn, API.request('instructor/feedback', { method: 'POST', body: { submission_id: Number(f.dataset.sub), outcome: 'revise', comments: fval(f, 'comments') } }),
        function () { renderHandins(S.handinKey); }, 'Sent back with your words.');
    },
    'marker': function (f, btn) {
      var m = /^(\d{1,3}):([0-5]\d)$/.exec(fval(f, 'at')) || /^(\d{1,5})$/.exec(fval(f, 'at'));
      if (!m) return inlineErr(btn, 'Write the time as minutes:seconds, like 1:05.', fel(f, 'at'));
      if (!fval(f, 'comment')) return inlineErr(btn, 'Write the note first.', fel(f, 'comment'));
      var at = m[2] != null ? Number(m[1]) * 60 + Number(m[2]) : Number(m[1]);
      write(btn, API.request('instructor/markers', { method: 'POST', body: { submission_id: Number(f.dataset.sub), at: at, comment: fval(f, 'comment') } }),
        function () { renderHandins(S.handinKey); }, 'Note pinned at ' + mmss(at) + '.');
    },
    'mark-add': function (f, btn) {
      var sc = fval(f, 'score'), mx = Number(fval(f, 'max')) || 100;
      if (sc === '' || isNaN(Number(sc)) || Number(sc) < 0) return inlineErr(btn, 'Write the mark.', fel(f, 'score'));
      if (Number(sc) > mx) return inlineErr(btn, 'The mark is more than it is out of.', fel(f, 'score'));
      var body = { enrollment_id: S.gradesId, type: fval(f, 'type'), score: Number(sc), max_score: mx, notes: fval(f, 'notes') || undefined };
      if (fval(f, 'week')) body.week = Number(fval(f, 'week'));
      write(btn, API.request('instructor/assess', { method: 'POST', body: body }), function () { renderGrades(S.gradesId); }, 'Mark recorded.');
    },
    'mark-edit': function (f, btn) {
      var sc = fval(f, 'score'), mx = Number(fval(f, 'max')) || 100;
      if (sc === '' || isNaN(Number(sc)) || Number(sc) < 0) return inlineErr(btn, 'Write the mark.', fel(f, 'score'));
      if (Number(sc) > mx) return inlineErr(btn, 'The mark is more than it is out of.', fel(f, 'score'));
      write(btn, API.request('instructor/assess', { method: 'POST', body: { assessment_id: Number(f.dataset.id), score: Number(sc), max_score: mx } }),
        function () { renderGrades(S.gradesId); }, 'Mark corrected.');
    },
    'rubric-grade': function (f, btn) {
      var rid = fval(f, 'rubric'), scores = {}, any = false;
      if (!rid) return inlineErr(btn, 'Choose a rubric.', fel(f, 'rubric'));
      $$('[data-crit-id]', f).forEach(function (el) { if (el.value !== '') { scores[el.dataset.critId] = Number(el.value); any = true; } });
      if (!any) return inlineErr(btn, 'Score at least one criterion.', $('[data-crit-id]', f));
      write(btn, API.request('instructor/rubrics', { method: 'POST', body: { action: 'grade', enrollment_id: S.gradesId, rubric_id: Number(rid),
        scores: scores, type_code: fval(f, 'type'), feedback: fval(f, 'feedback') } }), function () { renderGrades(S.gradesId); }, 'Scored with the rubric and recorded.');
    },
    'rubric-new': function (f, btn) {
      var title = fval(f, 'title');
      var crit = fval(f, 'criteria').split('\n').map(function (line) {
        var p = line.split('|'); if (!p[0] || !p[0].trim()) return null;
        return { label: p[0].trim(), max_points: parseInt(p[1], 10) || 10, weight: parseFloat(p[2]) || 1 };
      }).filter(Boolean);
      if (!title) return inlineErr(btn, 'Give the rubric a title.', fel(f, 'title'));
      if (!crit.length) return inlineErr(btn, 'Add at least one criterion, one per line.', fel(f, 'criteria'));
      write(btn, API.request('instructor/rubrics', { method: 'POST', body: { action: 'create', title: title, criteria: crit } }),
        function () { renderGrades(S.gradesId); }, 'Rubric made.');
    },
    'announce': function (f, btn) {
      if (!fval(f, 'body')) return inlineErr(btn, 'Write the message.', fel(f, 'body'));
      write(btn, API.request('instructor/announce', { method: 'POST', body: { cohort_id: Number(fval(f, 'cohort')), title: fval(f, 'title'), body: fval(f, 'body') } }),
        function () { renderNotices(); }, 'Posted to the class.');
    },
    'resource': function (f, btn) {
      var title = fval(f, 'title'), url = fval(f, 'url'), fileEl = fel(f, 'file'), file = fileEl && fileEl.files && fileEl.files[0];
      var cohort = Number(fval(f, 'cohort'));
      if (!title) return inlineErr(btn, 'Give it a title.', fel(f, 'title'));
      if (file) {
        if (file.size > 256 * 1024 * 1024) return inlineErr(btn, 'That file is over the 256 MB limit.', fileEl);
        var rd = new FileReader();
        rd.onload = function () {
          var b64 = String(rd.result || '').split(',')[1] || '';
          write(btn, API.request('instructor/drive-upload', { method: 'POST', body: { cohort_id: cohort, name: file.name,
            mime: file.type || 'application/octet-stream', data: b64, title: title } }), function () { renderNotices(); }, 'Uploaded and shared.');
        };
        rd.onerror = function () { inlineErr(btn, 'That file could not be read. Try another.', fileEl); };
        rd.readAsDataURL(file);
        return;
      }
      if (!/^https?:\/\//i.test(url)) return inlineErr(btn, S.driveOn ? 'Choose a file, or paste a link starting https://' : 'Paste a link starting https://', fel(f, 'url'));
      write(btn, API.request('instructor/resource', { method: 'POST', body: { cohort_id: cohort, type: fval(f, 'type'), title: title, url: url } }),
        function () { renderNotices(); }, 'Shared with the class.');
    },
    'profile': function (f, btn) {
      if (!fval(f, 'name')) return inlineErr(btn, 'Your name cannot be blank.', fel(f, 'name'));
      write(btn, API.request('instructor/update-profile', { method: 'POST', body: { name: fval(f, 'name'), phone: fval(f, 'phone'),
        specialties: fval(f, 'specialties'), years_experience: fval(f, 'years'), bio: fval(f, 'bio') } }), function () {
        P.identity && P.identity(fval(f, 'name'), 'Instructor');
        $('#railInitials').textContent = initials(fval(f, 'name'));
        $('#barInitials').textContent = initials(fval(f, 'name'));
        $('#railName').textContent = fval(f, 'name');
      }, 'Saved.');
    },
    'password': function (f, btn) {
      if (!fval(f, 'current')) return inlineErr(btn, 'Write your current password.', fel(f, 'current'));
      if (String((fel(f, 'next') || {}).value || '').length < 8) return inlineErr(btn, 'The new password needs at least 8 characters.', fel(f, 'next'));
      write(btn, API.request('auth/change-password', { method: 'POST', body: { current: fel(f, 'current').value, next: fel(f, 'next').value } }),
        function () { renderAccount(); }, 'Password changed.');
    },
    'module': function (f, btn) {
      var body = { lesson_id: Number(f.dataset.lesson), student_id: Number(f.dataset.student) };
      if (btn && btn.dataset.carry) {
        body.action = 'carry_forward';
        if (fval(f, 'week')) body.to_week = Number(fval(f, 'week'));
      } else {
        body.action = 'status'; body.status = fval(f, 'status');
        if (fval(f, 'mastery') !== '') body.mastery_pct = Number(fval(f, 'mastery'));
      }
      write(btn, API.request('instructor/module', { method: 'POST', body: body }), null,
        body.action === 'carry_forward' ? 'Carried forward.' : 'Lesson status saved.');
    }
  };

  /* `submit` carries which button was pressed only as `e.submitter`; the held /
     cancelled pair needs it, so the last-clicked submit button is remembered. */
  var lastSubmitter = null;
  document.addEventListener('click', function (e) {
    var sb = e.target && e.target.closest && e.target.closest('form[data-form] [type="submit"]');
    if (sb) lastSubmitter = sb;
  }, true);
  document.addEventListener('submit', function (e) {
    var f = e.target && e.target.closest && e.target.closest('form[data-form]');
    if (!f || !FORMS[f.dataset.form]) return;
    e.preventDefault();
    var btn = (e.submitter && f.contains(e.submitter)) ? e.submitter
      : (lastSubmitter && f.contains(lastSubmitter) ? lastSubmitter : f.querySelector('[type="submit"]'));
    lastSubmitter = null;
    FORMS[f.dataset.form](f, btn);
  });

  var ACTS = {
    'series-check': function (b) {
      var f = b.closest('form');
      if (seriesInvalid(f, b)) return;
      var body = seriesBody(f); body.action = 'preview';
      var out = $('#seriesPlan');
      write(b, API.request('instructor/sessions', { method: 'POST', body: body }), function (r) {
        var sl = r.slots || [], by = { ok: 0, clash: 0, exists: 0, closed: 0 };
        sl.forEach(function (x) { by[x.status] = (by[x.status] || 0) + 1; });
        var word = { ok: 'free', clash: 'clashes — made, so you can move it', exists: 'the class already meets — left out', closed: 'holiday or break — left out' };
        if (out) out.innerHTML = '<p class="p-body"><span class="p-strong">' + esc(r.count + ' ' + plural(r.count, 'session', 'sessions') + ' would be made.') + '</span>'
          + esc((by.clash ? ' ' + by.clash + ' ' + plural(by.clash, 'clashes', 'clash') + '.' : '') + ((by.exists + by.closed) ? ' ' + (by.exists + by.closed) + ' left out.' : '')) + '</p>'
          + (sl.length ? '<ul class="i-plan-list">' + sl.slice(0, 40).map(function (x) {
              return '<li class="is-' + esc(x.status) + '"><span class="p-num">' + esc(fmtDate(x.date)) + '</span> <span class="p-caption">' + esc(word[x.status] + (x.closure ? ' (' + x.closure + ')' : '')) + '</span></li>';
            }).join('') + '</ul>' : '');
      });
    },
    'clock': function (b) {
      var dir = b.dataset.dir;
      write(b, API.request('instructor/clock', { method: 'POST', body: { action: dir, session_id: S.sessionView } }), function (r) {
        var c = (r && r.clock) || {};
        toast(dir === 'in' ? 'Clocked in' + (Number(c.minutes_late) ? ' — ' + c.minutes_late + ' min late, noted for appraisal.' : '.') : 'Clocked out.', 'good');
        renderSession(S.sessionView);
      });
    },
    'sess-remind': function (b) {
      write(b, API.request('instructor/sessions', { method: 'POST', body: { action: 'send_reminder', session_id: S.sessionView } }), function (r) {
        var n = (r && r.sent) || 0;
        toast('Reminder sent to ' + n + ' ' + plural(n, 'student', 'students') + '.', 'good');
      });
    },
    'asg-remove': function (b) {
      var ids = String(b.dataset.ids || '').split(',').map(Number).filter(Boolean);
      if (!ids.length) return;
      if (!window.confirm('Remove this assignment? The students will no longer see it.')) return;
      /* One request per row, each authorised on its own — a set is many rows. */
      write(b, ids.reduce(function (p, id) {
        return p.then(function () { return API.request('instructor/assignment-delete', { method: 'POST', body: { id: id } }); });
      }, Promise.resolve()), function () { renderAssignments(); }, 'Removed.');
    },
    'marker-del': function (b) {
      write(b, API.request('instructor/markers', { method: 'POST', body: { action: 'delete', id: Number(b.dataset.id) } }),
        function () { renderHandins(S.handinKey); }, 'Note removed.');
    },
    'mark-void': function (b) {
      if (!window.confirm('Remove this mark? Where they stand is worked out again without it.')) return;
      write(b, API.request('instructor/assess', { method: 'POST', body: { assessment_id: Number(b.dataset.id), action: 'void' } }),
        function () { renderGrades(S.gradesId); }, 'Mark removed.');
    },
    'signin-revoke': function (b) {
      write(b, API.request('auth/revoke-session', { method: 'POST', body: { id: b.dataset.id } }), function () { loadSignins(); }, 'Signed out.');
    },
    'signin-others': function (b) {
      write(b, API.request('auth/revoke-others', { method: 'POST', body: {} }), function () { loadSignins(); }, 'Signed out everywhere else.');
    }
  };
  document.addEventListener('click', function (e) {
    var b = e.target && e.target.closest && e.target.closest('[data-act]');
    if (!b || !ACTS[b.dataset.act]) return;
    e.preventDefault();
    ACTS[b.dataset.act](b);
  });
  document.addEventListener('change', function (e) {
    if (e.target && e.target.id === 'rbPick') paintRubricCriteria(e.target.value);
  });

  /* ── The teacher's desk (2026-12-08) ─────────────────────────────────────
     Search, Messages, Availability, Training and Ask, from the artifact's
     teacher frame (`#teach/availability`, `#teach/training`,
     `#teach/messages`, its ⌘K palette and its Ask panel), markup and classes
     as the artifact draws them. The server is instructor-desk.php: the grid is
     instructor_availability (which the scheduler reads), time off and a course
     place are REQUESTS the office decides, a conversation is a guardian thread
     (no student is ever in one), and Ask is rules over the teacher's own
     records — no model. */

  var DESK_ICONS = {
    search: '<circle cx="11" cy="11" r="8"></circle><path d="m21 21-4.3-4.3"></path>',
    'message-circle': '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"></path>',
    'calendar-clock': '<path d="M21 7.5V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h3.5"></path><path d="M16 2v4"></path><path d="M8 2v4"></path><path d="M3 10h5"></path><path d="M17.5 17.5 16 16.3V14"></path><circle cx="16" cy="16" r="6"></circle>',
    'graduation-cap': '<path d="M21.42 10.922a1 1 0 0 0-.019-1.838L12.83 5.18a2 2 0 0 0-1.66 0L2.6 9.08a1 1 0 0 0 0 1.832l8.57 3.908a2 2 0 0 0 1.66 0z"></path><path d="M22 10v6"></path><path d="M6 12.5V16a6 3 0 0 0 12 0v-3.5"></path>',
    check: '<path d="M20 6 9 17l-5-5"></path>',
    music: '<path d="M9 18V5l12-2v13"></path><circle cx="6" cy="18" r="3"></circle><circle cx="18" cy="16" r="3"></circle>',
    'calendar-x': '<path d="M8 2v4"></path><path d="M16 2v4"></path><rect width="18" height="18" x="3" y="4" rx="2"></rect><path d="M3 10h18"></path><path d="m14 14-4 4"></path><path d="m10 14 4 4"></path>',
    'calendar-check': '<path d="M8 2v4"></path><path d="M16 2v4"></path><rect width="18" height="18" x="3" y="4" rx="2"></rect><path d="M3 10h18"></path><path d="m9 16 2 2 4-4"></path>',
    'shield-check': '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"></path><path d="m9 12 2 2 4-4"></path>',
    'shield-alert': '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"></path><path d="M12 8v4"></path><path d="M12 16h.01"></path>',
    x: '<path d="M18 6 6 18"></path><path d="m6 6 12 12"></path>',
    'arrow-up': '<path d="m5 12 7-7 7 7"></path><path d="M12 19V5"></path>',
    'arrow-right': '<path d="M5 12h14"></path><path d="m12 5 7 7-7 7"></path>',
    users: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M22 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path>',
    'search-x': '<path d="m13.5 8.5-5 5"></path><path d="m8.5 8.5 5 5"></path><circle cx="11" cy="11" r="8"></circle><path d="m21 21-4.3-4.3"></path>',
    'chevron-left': '<path d="m15 18-6-6 6-6"></path>',
    'user-round': '<circle cx="12" cy="8" r="5"></circle><path d="M20 21a8 8 0 0 0-16 0"></path>'
  };
  Object.keys(DESK_ICONS).forEach(function (k) { LUCIDE[k] = DESK_ICONS[k]; });
  var ASK_SVG = '<svg class="ac-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="M12 3v4M12 17v4M3 12h4M17 12h4M6.3 6.3l2.5 2.5M15.2 15.2l2.5 2.5"></path></svg>';

  /* The artifact's card (`card(h, body, act)`), page head and status dot. */
  function dCard(title, body, act) {
    return '<section class="card pc"><div class="ch"><b>' + esc(title) + '</b><span class="sp"></span>' + (act || '') + '</div>' + body + '</section>';
  }
  function dHead(title, act) {
    return '<div class="ph"><h1 class="p-h1">' + esc(title) + '</h1><div class="ph-a">' + (act || '') + '</div></div>';
  }
  function dDot(tone, label) { return '<span class="sd ' + tone + '"><i></i>' + esc(label) + '</span>'; }
  function dLi(icon, title, sub, tail, cls) {
    return '<li' + (cls ? ' class="' + cls + '"' : '') + '>' + lucide(icon) + '<span><b>' + esc(title) + '</b>' + (sub ? '<small>' + esc(sub) + '</small>' : '') + '</span>' + (tail ? '<span class="g2-tail">' + tail + '</span>' : '') + '</li>';
  }
  function ymdWords(ymd) { return dayLabel(ymd) || ymd; }
  function hh(h) { return (h < 10 ? '0' : '') + h + ':00'; }

  /* ── Availability ── */
  function renderAvailability() {
    paint(loading('Loading your hours…'));
    screenReq('availability').then(function (d) {
      S.av = { d: d, on: {}, toff: false };
      (d.on || []).forEach(function (k) { S.av.on[k] = true; });
      paintAvailability();
    }).catch(function (err) { paint(dHead('Availability') + empty('triangle-exclamation', errOf(err, 'Could not load your hours.'))); });
  }
  function paintAvailability() {
    var A = S.av, d = A.d, teach = d.teach || {};
    var grid = '<span></span>' + d.days.map(function (x) { return '<b>' + esc(x.label) + '</b>'; }).join('');
    d.hours.forEach(function (h) {
      grid += '<span class="av-t">' + hh(h) + '</span>';
      d.days.forEach(function (x) {
        var k = x.dow + '|' + h, cls = teach[k] ? ' teach' : (A.on[k] ? ' on' : '');
        var label = x.label + ' ' + hh(h) + (teach[k] ? ', your class: ' + teach[k] : '');
        grid += '<button type="button" class="av-c' + cls + '" data-av="' + k + '" aria-label="' + esc(label) + '"'
          + (teach[k] ? ' disabled title="Your class"' : '') + ' aria-pressed="' + (!!(A.on[k] || teach[k])) + '">'
          + (teach[k] ? lucide('music') : (A.on[k] ? lucide('check') : '')) + '</button>';
      });
    });
    var ticked = Object.keys(A.on).length;
    var toff = d.time_off || [];
    var word = { pending: ['wait', 'Waiting for the office'], approved: ['ok', 'Approved'], declined: ['bad', 'Not approved'] };
    var list = toff.length ? toff.map(function (t) {
      var w = word[t.status] || ['', t.status];
      return dLi(t.status === 'approved' ? 'calendar-check' : 'calendar-x', ymdWords(t.date),
        t.reason + ' · ' + t.affect + (t.status === 'declined' && t.office_note ? ' · ' + t.office_note : ''),
        dDot(w[0], w[1]) + (t.status === 'pending' ? '<button type="button" class="g2-go" data-act="toff-withdraw" data-id="' + esc(t.id) + '">Withdraw</button>' : ''));
    }).join('') : dLi('calendar-check', 'None booked', 'Ask at least two weeks ahead where you can.');
    var form = A.toff ? dCard('Ask for time off', '<form class="i-desk-f" data-form="toff" data-err-host>'
        + fld('toffDate', 'Date', '<input id="toffDate" name="date" type="date" required>')
        + fld('toffWhy', 'Reason (the office sees this)', '<input id="toffWhy" name="reason" maxlength="500" required>')
        + '<div class="p-actions"><button type="submit" class="u-btn sm">Ask</button><button type="button" class="lk" data-act="toff-close">Cancel</button></div>'
        + errSlot() + '</form>') : '';
    paint(dHead('Availability', '<button type="button" class="u-btn sm" data-act="toff-open">' + lucide('calendar-x') + 'Ask for time off</button>')
      + '<p class="pintro">Tick the hours you can teach. The office uses this to place new classes and find cover; changes don’t move classes you already have.</p>'
      + form
      + '<section class="card"><div class="av-g" role="group" aria-label="The hours you can teach">' + grid + '</div></section>'
      + (ticked ? '' : '<p class="pintro">Nothing is ticked, so the office treats you as free at any time.</p>')
      + ((d.outside || []).length ? '<p class="pintro">Also on file, outside these hours: '
        + esc(d.outside.map(function (o) { return o.day + ' ' + o.from + '–' + o.to; }).join(', ')) + '. Saving here keeps them.</p>' : '')
      + dCard('Time off', '<ul class="g2-l pl">' + list + '</ul>'));
    if (A.toff) { var f = $('#toffDate'); if (f) f.focus(); }
  }
  /* A tick is saved before it shows: the cell is busy until the server answers
     (refusal 6 — never an optimistic tick). The whole grid is sent each time,
     so what is on screen is exactly what is on file. */
  function toggleCell(btn) {
    if (S.busy || !S.av) return;
    var k = btn.dataset.av, next = {};
    Object.keys(S.av.on).forEach(function (x) { next[x] = true; });
    if (next[k]) delete next[k]; else next[k] = true;
    S.busy = true; btn.disabled = true; btn.setAttribute('aria-busy', 'true');
    API.request('instructor/availability', { method: 'POST', body: { cells: Object.keys(next) } }).then(function (r) {
      S.busy = false; S.av.on = next; paintAvailability();
      var again = $('[data-av="' + k + '"]'); if (again) again.focus();
      if (r && r.unconstrained) toast(r.message, 'good');
    }).catch(function (err) {
      S.busy = false; btn.disabled = false; btn.removeAttribute('aria-busy');
      toast(P.errText ? P.errText(err, 'That hour was not saved.') : 'That hour was not saved.', 'bad');
    });
  }

  /* ── Training ── */
  function renderTraining() {
    paint(loading('Loading your checks…'));
    screenReq('training').then(paintTraining).catch(function (err) { paint(dHead('Training') + empty('triangle-exclamation', errOf(err, 'Could not load your checks.'))); });
  }
  function paintTraining(d) {
    S.training = d;
    var checks = (d.checks || []).map(function (c) {
      var bad = c.state === 'missing' || c.state === 'expired';
      return dLi(bad ? 'shield-alert' : 'shield-check', c.label, c.note, c.state === 'expiring' ? dDot('wait', 'Renew soon') : '', bad ? 'bad' : '');
    }).join('') || dLi('shield-check', 'Nothing on file yet', 'The office records each check when you bring it in.');
    var head = d.cleared === true ? '<p class="pintro">You are cleared to teach children. The office keeps these records; tell them when something changes.</p>'
      : '<p class="pintro">The office records each check when the paper comes in. Until every one is on file you may not be placed with children.</p>';
    var courses = (d.courses || []).map(function (c) {
      var tail = c.booking === 'requested' ? dDot('wait', 'Asked') + '<button type="button" class="g2-go" data-act="train-cancel" data-id="' + esc(c.id) + '">Cancel</button>'
        : c.booking === 'booked' ? dDot('ok', 'Place confirmed')
        : c.booking === 'done' ? dDot('ok', 'Done')
        : '<button type="button" class="g2-go" data-act="train-book" data-id="' + esc(c.id) + '">Book<span class="p-sr"> ' + esc(c.title) + '</span></button>';
      var sub = [c.detail, c.next_on ? 'next ' + ymdWords(c.next_on) : ''].filter(Boolean).join(' · ');
      return dLi('graduation-cap', c.title, sub, tail);
    }).join('') || dLi('graduation-cap', 'No courses on offer yet', 'The office adds them here.');
    paint(dHead('Training') + head + '<div class="pgrid" data-err-host>'
      + dCard('Your checks', '<ul class="g2-l pl">' + checks + '</ul>')
      + dCard('Courses', '<ul class="g2-l pl">' + courses + '</ul>') + errSlot() + '</div>');
  }

  /* ── Messages ── */
  var KIND_WORD = { general: 'Something else', academic: 'Learning and practice', timetable: 'Times and classes', money: 'Fees',
    safeguarding: 'A worry about the child (goes to the safeguarding officer)' };
  function msTime(v) {
    var day = P.dayKeyLagos ? P.dayKeyLagos(v) : '', today = P.dayKeyLagos ? P.dayKeyLagos(new Date()) : '';
    return day && day === today ? fmtClock(v) : (P.dateLagos ? P.dateLagos(v, { year: undefined }) : '');
  }
  function renderMessages(arg) {
    paint(loading('Loading your messages…'));
    screenReq('messages').then(function (d) {
      S.ms = { d: d, sel: arg ? Number(arg) : null, f: (S.ms && S.ms.f) || 'all', q: '', t: null, compose: arg === 'new' };
      setMsgBadge(d.unread);
      var wide = !(window.matchMedia && window.matchMedia('(max-width: 900px)').matches);
      if (!S.ms.sel && !S.ms.compose && wide && d.threads.length) S.ms.sel = d.threads[0].id;
      if (S.ms.sel) openThread(S.ms.sel); else paintMessages();
    }).catch(function (err) { paint(h1('Messages') + empty('triangle-exclamation', errOf(err, 'Could not load your messages.'))); });
  }
  function myName() { return String((S.home && S.home.me && S.home.me.name) || ''); }
  function msMine(m) { return m && m.role === 'instructor' && m.author === myName(); }
  function msList() {
    var M = S.ms, q = M.q.trim().toLowerCase();
    return (M.d.threads || []).filter(function (t) {
      if (M.f === 'unread' && !t.unread) return false;
      if (M.f === 'reply' && !(t.last && !msMine(t.last) && t.status === 'open')) return false;
      return !q || (t.subject + ' ' + t.student_name + ' ' + (t.last ? t.last.body : '')).toLowerCase().indexOf(q) > -1;
    });
  }
  function msRow(t) {
    var M = S.ms, l = t.last, first = String(t.student_name || '').split(' ')[0];
    return '<button type="button" class="ms-r' + (M.sel === t.id ? ' on' : '') + (t.unread ? ' un' : '') + '" data-msopen="' + esc(t.id) + '"'
      + (M.sel === t.id ? ' aria-current="true"' : '') + '>'
      + '<span class="u-av" aria-hidden="true">' + esc(initials(t.student_name)) + '</span>'
      + '<span class="ms-rb"><span class="ms-rt"><b>' + esc(t.subject) + '</b><time>' + esc(l ? msTime(l.at) : '') + '</time></span>'
      + '<small class="ms-rs">' + esc(first) + '’s family' + (t.status === 'closed' ? ' · closed' : '') + '</small>'
      + '<span class="ms-rl">' + (l ? (msMine(l) ? 'You: ' : '') + esc(l.body) : '') + '</span></span>'
      + (t.unread ? '<i class="ms-u">1</i>' : '') + '</button>';
  }
  function paintMessages() {
    var M = S.ms, d = M.d, all = d.threads || [], L = msList();
    var narrow = window.matchMedia && window.matchMedia('(max-width: 900px)').matches;
    var open = M.t || M.compose;
    var fs = [['all', 'All'], ['unread', 'Unread', all.filter(function (t) { return t.unread; }).length],
      ['reply', 'Needs a reply', all.filter(function (t) { return t.last && !msMine(t.last) && t.status === 'open'; }).length]];
    var list = '<aside class="ms-l' + (narrow && open ? ' hide' : '') + '" aria-label="Conversations"><div class="ms-lh"><h1 class="p-h1">Messages</h1>'
      + (d.can_open.length ? '<button type="button" class="spill" data-msnew>' + lucide('pen-line') + 'New</button>' : '') + '</div>'
      + '<label class="ms-s">' + lucide('search') + '<input id="msqs" value="' + esc(M.q) + '" placeholder="Search people and messages" aria-label="Search messages"></label>'
      + '<div class="ms-fs" role="group" aria-label="Show">' + fs.map(function (x) {
          return '<button type="button" class="' + (M.f === x[0] ? 'on' : '') + '" data-msf="' + x[0] + '" aria-pressed="' + (M.f === x[0]) + '">' + x[1] + (x[2] ? ' <i>' + x[2] + '</i>' : '') + '</button>';
        }).join('') + '</div>'
      + '<div class="ms-rows">' + (L.map(msRow).join('') || '<div class="u-empty"><p>' + (M.q ? 'Nothing matches “' + esc(M.q) + '”.' : (all.length ? 'No conversations here.' : 'No conversations yet. Families who write to you appear here.')) + '</p></div>') + '</div>'
      + '<p class="ms-foot">' + all.length + ' ' + plural(all.length, 'conversation', 'conversations') + ' · ' + esc(d.notice) + '</p></aside>';
    var conv = M.compose ? msCompose() : (M.t ? msConv(M.t) : '<section class="ms-cv ms-empty"><div class="u-empty"><p>Choose a conversation</p></div></section>');
    paint('<div class="ms' + (narrow && open ? ' open' : '') + '">' + list + (narrow && !open ? '' : conv) + '</div>');
    var box = $('#msms'); if (box) box.scrollTop = box.scrollHeight;
  }
  function msConv(t) {
    var narrow = window.matchMedia && window.matchMedia('(max-width: 900px)').matches;
    var lastDay = '';
    var bubbles = (t.messages || []).map(function (m) {
      var mine = m.author_role === 'instructor' && m.author_name === myName();
      var day = P.dayKeyLagos ? P.dayKeyLagos(m.created_at) : '';
      var dh = day !== lastDay ? '<p class="ms-day">' + esc(day === (P.dayKeyLagos ? P.dayKeyLagos(new Date()) : '') ? 'Today' : (P.dateLagos ? P.dateLagos(m.created_at, { weekday: 'long', year: undefined }) : day)) + '</p>' : '';
      lastDay = day;
      return dh + '<div class="ms-b' + (mine ? ' me' : '') + '">' + (mine ? '' : '<span class="u-av" aria-hidden="true">' + esc(initials(m.author_name)) + '</span>')
        + '<div class="ms-bb">' + (mine ? '' : '<small class="ms-by">' + esc(m.author_name) + '</small>') + '<p>' + esc(m.body) + '</p>'
        + (mine ? '<span class="ms-st">' + esc(msTime(m.created_at)) + '</span>' : '<small class="ms-tm">' + esc(fmtClock(m.created_at)) + '</small>') + '</div></div>';
    }).join('');
    var who = (t.participants || []).filter(function (p) { return p.role === 'guardian'; }).map(function (p) { return p.name; });
    var first = String(t.student_name || '').split(' ')[0];
    var head = '<header class="ms-ch">' + (narrow ? '<button type="button" class="ap-btn sm" data-msback aria-label="Back to conversations">' + lucide('chevron-left') + '</button>' : '')
      + '<span class="u-av" aria-hidden="true">' + esc(initials(t.student_name)) + '</span><span class="ms-chb"><b>' + esc(t.subject) + '</b>'
      + '<small>About ' + esc(t.student_name) + (who.length ? ' · ' + esc(who.join(', ')) : '') + '</small></span>'
      + '<button type="button" class="ap-btn sm ms-rec" data-screen="lessons" data-student="' + esc(t.student_id) + '" title="Student record" aria-label="' + esc(first) + '’s record">' + lucide('user-round') + '</button></header>';
    var note = '<p class="ms-note">' + lucide('shield-check') + '<span>' + esc(first) + '’s family read this conversation, and so can the office.</span></p>';
    var comp = t.status === 'open'
      ? '<form class="ms-cp" data-form="ms-send" data-err-host><div class="ms-cpr"><textarea id="msq" name="body" rows="1" maxlength="4000" placeholder="Write to ' + esc(first) + '’s family" aria-label="Your message"></textarea>'
        + '<button type="submit" class="ms-send" aria-label="Send">' + lucide('arrow-up') + '</button></div>' + errSlot() + '</form>'
      : '<p class="ms-note">' + lucide('x') + '<span>This conversation is closed. Start a new one to write again.</span></p>';
    return '<section class="ms-cv" aria-label="Conversation">' + head + note + '<div class="ms-ms" id="msms">' + bubbles + '</div>' + comp + '</section>';
  }
  function msCompose() {
    var d = S.ms.d, narrow = window.matchMedia && window.matchMedia('(max-width: 900px)').matches;
    var opts = d.can_open.map(function (s) {
      return '<option value="' + esc(s.student_id) + '">' + esc(s.student_name.split(' ')[0] + '’s family (' + s.guardians.join(', ') + ')') + '</option>';
    }).join('');
    var kinds = (d.kinds || []).map(function (k) { return '<option value="' + esc(k) + '">' + esc(KIND_WORD[k] || words(k)) + '</option>'; }).join('');
    return '<section class="ms-cv" aria-label="New message"><header class="ms-ch">' + (narrow ? '<button type="button" class="ap-btn sm" data-msback aria-label="Back to conversations">' + lucide('chevron-left') + '</button>' : '')
      + '<span class="ms-chb"><b>New message</b><small>To a family whose child you teach</small></span></header>'
      + '<form class="ms-ms i-desk-f" data-form="ms-new" data-err-host>'
      + fld('msTo', 'To', '<select id="msTo" name="student_id" required>' + opts + '</select>')
      + fld('msKind', 'About', '<select id="msKind" name="kind">' + kinds + '</select>')
      + fld('msSubj', 'Subject', '<input id="msSubj" name="subject" maxlength="200" required>')
      + fld('msBody', 'Message', '<textarea id="msBody" name="body" rows="5" maxlength="4000" required></textarea>')
      + '<div class="p-actions"><button type="submit" class="u-btn sm">Send</button></div>' + errSlot()
      + '<p class="pintro">Students are not messaged here; their families are. A worry about a child goes to the safeguarding officer, not into a conversation.</p></form></section>';
  }
  function openThread(id) {
    S.ms.sel = Number(id); S.ms.compose = false;
    API.request('instructor/thread?id=' + encodeURIComponent(id), { method: 'GET' }).then(function (r) {
      S.ms.t = r.thread;
      var row = (S.ms.d.threads || []).filter(function (t) { return t.id === Number(id); })[0];
      if (row && row.unread) { row.unread = false; S.ms.d.unread = Math.max(0, (S.ms.d.unread || 1) - 1); setMsgBadge(S.ms.d.unread); }
      S.hash = 'messages/' + id; history.replaceState(null, '', '#' + S.hash);
      paintMessages();
      var q = $('#msq'); if (q && !(window.matchMedia && window.matchMedia('(max-width: 900px)').matches)) q.focus();
    }).catch(function (err) { S.ms.t = null; paintMessages(); toast(P.errText ? P.errText(err, 'Could not open that conversation.') : 'Could not open that conversation.', 'bad'); });
  }
  function setMsgBadge(n) {
    var b = $('#msgBadge'); if (!b) return;
    n = Number(n) || 0;
    b.hidden = !n; b.textContent = String(n);
    if (n) b.setAttribute('aria-label', n + ' unread'); else b.removeAttribute('aria-label');
  }

  /* ── Search (⌘K), the artifact's palette ── */
  var K = { open: false, q: '', i: 0, res: [], idx: null, ret: null };
  var K_PAGES = [['home', 'Today'], ['classes', 'Timetable and classes'], ['marking', 'Marking'], ['messages', 'Messages'], ['students', 'Students'],
    ['register', 'Who’s here'], ['teachbacks', 'Teach-backs'], ['report', 'Termly reports'], ['assignments', 'Assignments'], ['gradebook', 'Gradebook'],
    ['earnings', 'Earnings and clearance'], ['availability', 'Availability'], ['training', 'Training'], ['account', 'Account'], ['handbook', 'Handbook'],
    ['space', 'Space'], ['recitals', 'Recitals'], ['notices', 'Notices and resources'], ['analytics', 'Analytics'], ['a11y', 'Display and access']];
  function kIndex() {
    var out = [];
    var add = function (group, label, sub, icon, go) { out.push({ group: group, label: label, sub: sub || '', icon: icon, go: go, kw: (label + ' ' + (sub || '')).toLowerCase() }); };
    K_PAGES.forEach(function (p) { add('Pages', p[1], '', 'arrow-right', function () { go(p[0]); }); });
    add('Actions', 'Take a register', '', 'clipboard-check', function () { go('register'); });
    add('Actions', 'Ask about your records', 'Ask', 'search', function () { askOpen(); });
    add('Actions', 'Ask for time off', 'Availability', 'calendar-x', function () { go('availability'); setTimeout(function () { var b = $('[data-act="toff-open"]'); if (b) b.click(); }, 400); });
    add('Actions', 'Write to a family', 'Messages', 'message-circle', function () { go('messages', 'new'); });
    add('Actions', 'Raise a safeguarding concern', 'Goes to the safeguarding officer', 'shield-alert', function () { go('concern'); });
    var x = K.idx || {};
    (x.classes || []).forEach(function (c) { add('Classes', c.title, c.course || '', 'music', function () { go('cohort', c.id); }); });
    (x.students || []).forEach(function (s) { add('Students', s.name, s['class'] || '', 'user-round', function () { go('lessons', s.id); }); });
    return out;
  }
  function kOpen() {
    if (K.open) return;
    askClose();
    K.open = true; K.q = ''; K.i = 0; K.ret = document.activeElement;
    var box = $('#kbox');
    box.innerHTML = '<div class="k-scrim" data-kclose></div><div class="k" role="dialog" aria-modal="true" aria-label="Search"><div class="k-in">' + lucide('search')
      + '<input id="kq" autocomplete="off" spellcheck="false" placeholder="Search pages, classes, students, actions…" aria-label="Search" aria-controls="klist" role="combobox" aria-expanded="true" aria-autocomplete="list"><kbd>Esc</kbd></div>'
      + '<div class="k-list" id="klist" role="listbox" aria-label="Results"></div>'
      + '<div class="k-f"><span><kbd>↑</kbd><kbd>↓</kbd> to move</span><span><kbd>↵</kbd> to open</span></div></div>';
    box.hidden = false;
    var q = $('#kq');
    q.addEventListener('input', function () { K.q = q.value; K.i = 0; kList(); });
    q.focus();
    kList();
    if (!K.idx) screenReq('search').then(function (d) { K.idx = d; if (K.open) kList(); }).catch(function () { K.idx = { classes: [], students: [], failed: true }; if (K.open) kList(); });
  }
  function kClose() {
    if (!K.open) return;
    K.open = false;
    var box = $('#kbox'); box.hidden = true; box.innerHTML = '';
    if (K.ret && document.contains(K.ret)) K.ret.focus();
    K.ret = null;
  }
  function kList() {
    var list = $('#klist'); if (!list) return;
    var q = K.q.trim().toLowerCase(), all = kIndex(), res;
    if (!q) res = all.filter(function (x) { return x.group === 'Actions'; }).concat(all.filter(function (x) { return x.group === 'Pages'; }).slice(0, 6));
    else {
      var w = q.split(/\s+/);
      res = all.filter(function (x) { return w.every(function (t) { return x.kw.indexOf(t) > -1; }); }).map(function (x) {
        var l = x.label.toLowerCase();
        return { x: x, s: (l.indexOf(q) === 0 ? 0 : l.indexOf(q) > -1 ? 1 : 2) + ({ Pages: 0, Actions: 0.2, Students: 0.1 }[x.group] || 0.5) };
      }).sort(function (a, b) { return a.s - b.s; }).map(function (o) { return o.x; }).slice(0, 40);
    }
    K.res = res; K.i = Math.min(K.i, Math.max(0, res.length - 1));
    var last = '', h = '';
    res.forEach(function (r, n) {
      if (r.group !== last) { h += '<div class="k-g" role="presentation">' + esc(r.group) + '</div>'; last = r.group; }
      h += '<button type="button" class="k-r' + (n === K.i ? ' on' : '') + '" role="option" aria-selected="' + (n === K.i) + '" data-kn="' + n + '" id="kr' + n + '">'
        + lucide(r.icon) + '<span><b>' + esc(r.label) + '</b>' + (r.sub ? '<small>' + esc(r.sub) + '</small>' : '') + '</span>' + (n === K.i ? '<kbd>↵</kbd>' : '') + '</button>';
    });
    list.innerHTML = h || '<div class="k-none">' + lucide('search-x') + '<b>Nothing called “' + esc(K.q) + '”</b><small>'
      + (K.idx && K.idx.failed ? 'Your classes and students could not be loaded just now.' : 'Try a student’s first name, a class or a page.') + '</small></div>';
    var q2 = $('#kq'); if (q2) { if (res.length) q2.setAttribute('aria-activedescendant', 'kr' + K.i); else q2.removeAttribute('aria-activedescendant'); }
    var on = list.querySelector('.k-r.on'); if (on && on.scrollIntoView) on.scrollIntoView({ block: 'nearest' });
  }
  function kGo(n) {
    var r = K.res[n]; if (!r) return;
    K.ret = null; kClose(); r.go();
  }

  /* ── Ask, the artifact's side panel ── */
  var ASK = { open: false, log: [], sug: [], ret: null, busy: false };
  var ASK_SUGGEST = ['What needs me today?', 'Which registers haven’t I taken?', 'Who has missed classes?', 'What’s on this week?', 'Am I cleared to teach?'];
  function askOpen() {
    if (ASK.open) return;
    kClose(); closeSheet(); closeNotif();
    ASK.open = true; ASK.ret = document.activeElement;
    var b = $('#openAsk'); if (b) b.setAttribute('aria-expanded', 'true');
    askRender();
  }
  function askClose() {
    if (!ASK.open) return;
    ASK.open = false;
    var p = $('#askp'); p.hidden = true; p.innerHTML = '';
    var b = $('#openAsk'); if (b) b.setAttribute('aria-expanded', 'false');
    if (ASK.ret && document.contains(ASK.ret)) ASK.ret.focus();
    ASK.ret = null;
  }
  function askRender() {
    var p = $('#askp');
    var log = ASK.log.map(function (a, i) {
      return '<div class="ask-q">' + esc(a.q) + '</div><div class="ask-a' + (i === ASK.log.length - 1 ? ' ask-new' : '') + '"><pre>' + esc(a.t) + '</pre>'
        + (a.src ? '<small>From: ' + esc(a.src) + (a.go ? ' · <a href="#' + esc(a.go) + '" data-askgo="' + esc(a.go) + '">Open</a>' : '') + '</small>' : '') + '</div>';
    }).join('');
    p.innerHTML = '<div class="ask-scrim" data-askx></div><aside class="ask" role="dialog" aria-modal="true" aria-labelledby="askTitle">'
      + '<header><b id="askTitle">' + ASK_SVG + 'Ask</b><small>Answers come from your records, worked out just now.</small>'
      + '<button type="button" class="ap-btn" data-askx aria-label="Close">' + lucide('x') + '</button></header>'
      + '<div class="ask-log" aria-live="polite">' + (log || '<p class="ask-hint">Try one of these:</p>')
      + '<div class="ask-sug">' + ASK_SUGGEST.map(function (s) { return '<button type="button" data-asks="' + esc(s) + '">' + esc(s) + '</button>'; }).join('') + '</div></div>'
      + '<form class="ask-f" data-askf><div class="ask-box"><textarea id="askin" rows="1" placeholder="Ask about your classes, students, registers…" autocomplete="off" aria-label="Your question" maxlength="300"></textarea>'
      + '<button class="ask-send" type="submit" aria-label="Send"' + (ASK.busy ? ' disabled aria-busy="true"' : '') + '>' + lucide('arrow-up') + '</button></div>'
      + '<small class="ask-hint">Enter to send · Shift+Enter for a new line</small></form></aside>';
    p.hidden = false;
    var lg = p.querySelector('.ask-log'); lg.scrollTop = lg.scrollHeight;
    $('#askin').focus();
  }
  function askSend(q) {
    q = String(q || '').trim();
    if (!q || ASK.busy) return;
    ASK.busy = true;
    var send = $('.ask-send'); if (send) { send.disabled = true; send.setAttribute('aria-busy', 'true'); }
    API.request('instructor/ask', { method: 'POST', body: { q: q } }).then(function (a) {
      ASK.busy = false; ASK.log.push(a); if (ASK.open) askRender();
    }).catch(function (err) {
      ASK.busy = false;
      ASK.log.push({ q: q, t: P.errText ? P.errText(err, 'I could not work that out just now. Try again.') : 'I could not work that out just now. Try again.', src: '' });
      if (ASK.open) askRender();
    });
  }

  /* One listener for the desk's controls; FORMS and ACTS carry the writes. */
  document.addEventListener('click', function (e) {
    var t = e.target && e.target.closest ? e.target : null; if (!t) return;
    if (t.closest('#openK')) { e.preventDefault(); kOpen(); return; }
    if (t.closest('#openAsk')) { e.preventDefault(); if (ASK.open) askClose(); else askOpen(); return; }
    if (t.closest('[data-kclose]')) { kClose(); return; }
    var kr = t.closest('[data-kn]'); if (kr) { kGo(Number(kr.dataset.kn)); return; }
    if (t.closest('[data-askx]')) { e.preventDefault(); askClose(); return; }
    var ag = t.closest('[data-askgo]'); if (ag) { e.preventDefault(); ASK.ret = null; askClose(); go(ag.dataset.askgo); return; }
    var as = t.closest('[data-asks]'); if (as) { askSend(as.dataset.asks); return; }
    var av = t.closest('[data-av]'); if (av && !av.disabled) { toggleCell(av); return; }
    if (!S.ms || S.screen !== 'messages') return;
    var mo = t.closest('[data-msopen]'); if (mo) { openThread(Number(mo.dataset.msopen)); return; }
    var mf = t.closest('[data-msf]'); if (mf) { S.ms.f = mf.dataset.msf; paintMessages(); var again = $('[data-msf="' + S.ms.f + '"]'); if (again) again.focus(); return; }
    if (t.closest('[data-msnew]')) { S.ms.compose = true; S.ms.t = null; S.ms.sel = null; paintMessages(); var to = $('#msTo'); if (to) to.focus(); return; }
    if (t.closest('[data-msback]')) { S.ms.compose = false; S.ms.t = null; S.ms.sel = null; S.hash = 'messages'; history.replaceState(null, '', '#messages'); paintMessages(); return; }
  });
  document.addEventListener('input', function (e) {
    if (e.target && e.target.id === 'msqs' && S.ms) {
      S.ms.q = e.target.value;
      var rows = $('.ms-rows'); var L = msList();
      if (rows) rows.innerHTML = L.map(msRow).join('') || '<div class="u-empty"><p>Nothing matches “' + esc(S.ms.q) + '”.</p></div>';
    }
    /* The composers grow with the text by ROWS, not a style height (no inline styling, even from script). */
    if (e.target && (e.target.id === 'askin' || e.target.id === 'msq')) {
      var lines = String(e.target.value).split('\n').length;
      e.target.rows = Math.max(1, Math.min(6, lines));
    }
  });
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (f && f.matches && f.matches('[data-askf]')) { e.preventDefault(); var v = $('#askin').value; askSend(v); }
  });
  document.addEventListener('keydown', function (e) {
    var tag = e.target && e.target.tagName, typing = /INPUT|TEXTAREA|SELECT/.test(tag) || (e.target && e.target.isContentEditable);
    if (K.open) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); kClose(); return; }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); K.i = Math.max(0, Math.min(K.res.length - 1, K.i + (e.key === 'ArrowDown' ? 1 : -1))); kList(); return; }
      if (e.key === 'Enter') { e.preventDefault(); kGo(K.i); return; }
      if (e.key === 'Tab') { e.preventDefault(); var q = $('#kq'); if (q) q.focus(); return; }
      return;
    }
    if (ASK.open) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); askClose(); return; }
      if (e.key === 'Enter' && !e.shiftKey && e.target && e.target.id === 'askin') { e.preventDefault(); askSend(e.target.value); return; }
      if (e.key === 'Tab') {
        var items = $$('#askp button:not([disabled]), #askp [href], #askp textarea');
        if (items.length) {
          var first = items[0], last = items[items.length - 1];
          if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
          else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        }
      }
      return;
    }
    if ((e.metaKey || e.ctrlKey) && String(e.key).toLowerCase() === 'k') { e.preventDefault(); kOpen(); return; }
    if (e.key === '/' && !typing) { e.preventDefault(); kOpen(); return; }
    if (e.key === 'Enter' && !e.shiftKey && e.target && e.target.id === 'msq') { e.preventDefault(); var mf2 = e.target.form; if (mf2 && mf2.requestSubmit) mf2.requestSubmit(); }
  }, true);

  /* The desk's writes, added to the portal's one FORMS / ACTS tables. */
  FORMS.toff = function (f, btn) {
    var date = fval(f, 'date'), reason = fval(f, 'reason');
    if (!date) return inlineErr(btn, 'Choose the day.', fel(f, 'date'));
    if (reason.length < 3) return inlineErr(btn, 'Say why, in a few words — the office reads it.', fel(f, 'reason'));
    write(btn, API.request('instructor/time-off', { method: 'POST', body: { date: date, reason: reason } }), function (r) {
      toast('Asked · ' + (r && r.classes && r.classes.length ? r.classes.join(', ') + ' will need cover' : 'no classes affected'), 'good');
      renderAvailability();
    }, null);
  };
  FORMS['ms-send'] = function (f, btn) {
    var body = fval(f, 'body');
    if (!body) return inlineErr(btn, 'Write the message first.', fel(f, 'body'));
    var id = S.ms.sel;
    write(btn, API.request('instructor/thread-post', { method: 'POST', body: { thread_id: id, body: body } }), function () {
      var row = (S.ms.d.threads || []).filter(function (t) { return t.id === id; })[0];
      if (row) row.last = { author: myName(), role: 'instructor', body: body, at: new Date().toISOString() };
      openThread(id);
    }, null);
  };
  FORMS['ms-new'] = function (f, btn) {
    var subj = fval(f, 'subject'), body = fval(f, 'body'), kind = fval(f, 'kind') || 'general';
    if (!subj) return inlineErr(btn, 'Give it a subject.', fel(f, 'subject'));
    if (!body) return inlineErr(btn, 'Write the message first.', fel(f, 'body'));
    write(btn, API.request('instructor/thread-post', { method: 'POST', body: { student_id: Number(fval(f, 'student_id')), subject: subj, kind: kind, body: body } }), function (r) {
      if (r && r.concern_id) { toast(r.message || 'Sent to the safeguarding officer.', 'good'); S.ms.compose = false; renderMessages(); return; }
      toast('Sent.', 'good');
      renderMessages(r.thread_id);
    }, null);
  };
  ACTS['toff-open'] = function () { if (S.av) { S.av.toff = true; paintAvailability(); } };
  ACTS['toff-close'] = function () { if (S.av) { S.av.toff = false; paintAvailability(); var b = $('[data-act="toff-open"]'); if (b) b.focus(); } };
  ACTS['toff-withdraw'] = function (b) {
    write(b, API.request('instructor/time-off', { method: 'POST', body: { withdraw: Number(b.dataset.id) } }), function () { renderAvailability(); }, 'Withdrawn. The office has nothing to decide.');
  };
  ACTS['train-book'] = function (b) {
    write(b, API.request('instructor/training', { method: 'POST', body: { course_id: Number(b.dataset.id), action: 'book' } }), paintTraining, 'Asked · the office confirms your place.');
  };
  ACTS['train-cancel'] = function (b) {
    write(b, API.request('instructor/training', { method: 'POST', body: { course_id: Number(b.dataset.id), action: 'cancel' } }), paintTraining, 'Request taken back.');
  };
  WORDS.already_asked = 'You have already asked for that day.';
  WORDS.already_booked = 'You have already asked for a place on this course.';
  WORDS.not_pending = 'The office has already decided on that.';
  WORDS.not_requested = 'The office has confirmed that place, so ask them to change it.';
  WORDS.no_guardian = 'This student has no guardian on file to write to. Tell the office.';
  WORDS.thread_closed = 'This conversation is closed. Start a new one.';

  /* ── Routing ────────────────────────────────────────────────────────────── */

  var SCREENS = {
    home: renderHome, register: renderRegister, marking: renderMarking,
    teachbacks: renderTeachbacks, report: renderReport, students: renderStudents, lessons: renderStudentLessons,
    earnings: renderEarnings, a11y: renderA11y, space: renderSpace, concern: renderConcern, growth: renderGrowth, incidents: renderIncidents, collect: renderCollect,
    classes: renderClasses, cohort: renderCohort, session: renderSession, qr: renderQr, assignments: renderAssignments, handins: renderHandins,
    gradebook: renderGradebook, grades: renderGrades, analytics: renderAnalytics, notices: renderNotices, account: renderAccount,
    record: renderRecord, handbook: renderHandbook, recitals: renderRecitals,
    messages: renderMessages, availability: renderAvailability, training: renderTraining
  };
  /**
   * The retired classic dashboard's `#tab` links, mapped onto this portal.
   * `portal/instructor/classic.html` now only forwards its hash here, so a
   * bookmark or a link written before the retirement (`/portal/instructor/classic.html#gradebook`,
   * `/portal/instructor/#attendance`) lands on the screen that carries the
   * capability rather than on Home. ONE map — the redirect page keeps no copy.
   * `test_instructor_classic_retired.php` holds every classic tab to it.
   */
  var LEGACY_HASH = {
    overview: 'home', classes: 'classes', sessions: 'classes', preclass: 'teachbacks', students: 'students',
    assignments: 'assignments', gradebook: 'gradebook', analytics: 'analytics', attendance: 'register',
    earnings: 'earnings', announce: 'notices', account: 'account', handbook: 'handbook'
  };
  function resolveHash(name) { return SCREENS[name] ? name : (LEGACY_HASH[name] || name); }
  /* Incidents for one student (safeguarding.php). A safeguarding one goes to the
     officer, who alone decides who is told; its details come back restricted. */
  function renderIncidents(studentId) {
    S.incStudent = studentId;
    paint(loading('Loading…'));
    API.request('incidents?student=' + encodeURIComponent(studentId), { method: 'GET' }).then(function (d) {
      var kinds = d.kinds || {};
      var html = '<button type="button" class="p-back" data-screen="lessons" data-student="' + esc(studentId) + '"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i> Back</button>'
        + h1('Incidents', 'First aid, health, behaviour, collection — and anything that worries you') + '<div class="p-stack">';
      (d.incidents || []).forEach(function (i) {
        html += '<section class="p-card"><h2 class="p-title">' + esc(kinds[i.kind] || i.kind) + ' · ' + esc(fmtTime(i.happened_at)) + '</h2>'
          + '<p class="p-body">' + esc(i.what) + '</p>'
          + '<p class="p-caption">' + (i.status === 'closed' ? 'Closed' + (i.outcome ? ': ' + esc(i.outcome) : '') : 'Open') + (i.told_at ? ' · family told' : '') + '</p>'
          + (i.kind !== 'safeguarding' && i.status === 'open'
             ? '<div class="p-actions">' + (!i.told_at && i.family_note ? '<button type="button" class="p-outline" data-inc-tell="' + esc(i.id) + '">Tell the family</button>' : '')
               + '<button type="button" class="p-outline" data-inc-close="' + esc(i.id) + '">Close</button></div>' : '')
          + '</section>';
      });
      html += '<section class="p-card"><h2 class="p-title">Record an incident</h2>'
        + '<div class="p-field"><label for="incKind">What kind</label><select id="incKind">'
        + Object.keys(kinds).map(function (k) { return '<option value="' + esc(k) + '">' + esc(kinds[k]) + '</option>'; }).join('') + '</select></div>'
        + '<div class="p-field"><label for="incWhat">What happened (stays with staff)</label><textarea id="incWhat" maxlength="4000"></textarea></div>'
        + '<div class="p-field"><label for="incDone">What you did</label><input id="incDone" maxlength="2000"></div>'
        + '<div class="p-field"><label for="incFamily">What the family will be told (not for safeguarding)</label><textarea id="incFamily" maxlength="1000"></textarea></div>'
        + '<button type="button" class="p-primary" data-inc-save="' + esc(studentId) + '">Record it</button>'
        + '<p class="p-caption p-gap-t">Choose Safeguarding for anything that worries you about the child\'s safety: it goes straight to the safeguarding officer, who decides who is told.</p></section></div>';
      paint(html);
    }).catch(function (err) { paint(h1('Incidents') + empty('triangle-exclamation', errOf(err, 'Could not load incidents.'))); });
  }
  /* One student's growth — practice, attendance, marks, goals, and (teachers only) the adaptive suggestion. */
  function renderGrowth(studentId) { MAM_GROWTH.render(main, { toast: toast, paint: paint, student: studentId, back: function () { go('lessons', studentId); } }); }
  /* Class spaces and the safeguarding form: shared (assets/js/portal-spaces.js). */
  function renderSpace() { MAM_SPACES.mount(main, { toast: toast, paint: paint }); }
  function renderConcern() { MAM_SPACES.concernForm(main, { toast: toast, paint: paint }); }
  /* Which rail row lights for a screen (the 2026-12 prototype's rail). A screen
     the rail does not list lights the row it belongs under, or none. */
  var TAB_OF = { home: 'home', students: 'students', lessons: 'students', record: 'students', growth: 'students',
    incidents: 'students', collect: 'students', earnings: 'earnings', account: 'account', handbook: 'handbook',
    space: 'space', recitals: 'recitals', notices: 'notices', messages: 'messages', availability: 'availability', training: 'training' };
  /* The top bar's page name, as the prototype words each one. */
  var CRUMB = { home: 'Today', register: 'Register', marking: 'Marking', teachbacks: 'Teach-backs', report: 'Termly reports',
    students: 'Students', earnings: 'Earnings and clearance', a11y: 'Display and access', space: 'Space',
    concern: 'Raise a safeguarding concern', classes: 'Classes and sessions', assignments: 'Assignments',
    gradebook: 'Gradebook', analytics: 'Analytics', notices: 'Notices and resources', account: 'Account',
    handbook: 'Handbook', recitals: 'Recitals', messages: 'Messages', availability: 'Availability', training: 'Training' };

  function go(screen, arg) {
    if (!SCREENS[screen]) screen = 'home';
    S.screen = screen;
    closeSheet();
    closeNotif();
    var app = $('#app'); if (app) app.classList.remove('menu-open');
    var mb = $('[data-menu]'); if (mb) mb.setAttribute('aria-expanded', 'false');
    $$('#nav .cf-i[data-screen]').forEach(function (b) {
      var on = b.dataset.screen === TAB_OF[screen];
      b.classList.toggle('on', on);
      if (on) b.setAttribute('aria-current', 'page'); else b.removeAttribute('aria-current');
    });
    $$('#nav .cf-s').forEach(function (b) {
      var on = screen === 'cohort' && String(b.dataset.arg) === String(arg);
      b.classList.toggle('on', on);
      if (on) b.setAttribute('aria-current', 'page'); else b.removeAttribute('aria-current');
    });
    S.hash = screen + (arg ? '/' + arg : '');
    location.hash = S.hash;
    pendingFocus = true;
    SCREENS[screen](arg);
  }

  /* The sheet claims `aria-modal="true"`, so it has to behave like one: focus
     moves in, Tab is trapped, Escape closes, and focus returns to the control
     that opened it. Declaring the role without the behaviour tells a screen
     reader the rest of the page is inert when it is not. */
  var sheetReturn = null;
  /* The account menu is the artifact's dropdown under the account button, and
     its bottom sheet (`.dd.sheet`, with a scrim) on a phone. */
  var narrow = window.matchMedia ? window.matchMedia('(max-width: 760px)') : { matches: false };
  function openSheet(trigger) {
    var sh = $('#sheet');
    if (!sh) return;
    closeNotif();
    sheetReturn = trigger || document.activeElement;
    sh.classList.toggle('sheet', !!narrow.matches);
    sh.hidden = false;
    /* Only the phone's sheet has a scrim; the desktop dropdown closes on any click outside it. */
    var scr = $('#sheetScrim'); if (scr) scr.hidden = !narrow.matches;
    var ab = $('#acctBtn'); if (ab) ab.setAttribute('aria-expanded', 'true');
    var first = sh.querySelector('.dd-i');
    if (first) first.focus();
  }
  function closeSheet() {
    var s = $('#sheet');
    if (!s || s.hidden) { sheetReturn = null; return; }
    s.hidden = true;
    var scr = $('#sheetScrim'); if (scr) scr.hidden = true;
    var ab = $('#acctBtn'); if (ab) ab.setAttribute('aria-expanded', 'false');
    if (sheetReturn && document.contains(sheetReturn)) sheetReturn.focus();
    sheetReturn = null;
  }

  /* The bell: the academy's own notifications (/api/notifications), in the
     artifact's dropdown. The dot shows only when something is unread. */
  function notifPaint(d) {
    var items = (d && d.notifications) || [];
    var dot = $('#notifDot'); if (dot) dot.hidden = !(d && Number(d.unread) > 0);
    var list = $('#notifList'); if (!list) return;
    list.innerHTML = items.length ? items.slice(0, 20).map(function (n) {
      var url = P.safeUrl ? P.safeUrl(n.url) : '#';
      return '<a class="dd-i' + (n.read_at ? '' : ' is-unread') + '" data-notif-id="' + esc(n.id) + '" href="' + esc(url) + '">'
        + '<span class="dd-t"><span class="dd-l">' + esc(n.title || '') + '</span>'
        + (n.body ? '<small>' + esc(n.body) + '</small>' : '') + '</span></a>';
    }).join('') : '<p class="dd-empty">Nothing new.</p>';
  }
  function notifLoad() {
    return API.request('notifications', { method: 'GET' }).then(notifPaint).catch(function (err) {
      var list = $('#notifList');
      if (list) list.innerHTML = '<p class="dd-empty">' + errOf(err, 'Could not load your notifications.') + '</p>';
    });
  }
  function openNotif() {
    var p = $('#notifPanel'); if (!p) return;
    closeSheet();
    p.hidden = false; $('#notifBtn').setAttribute('aria-expanded', 'true');
    notifLoad();
  }
  function closeNotif() {
    var p = $('#notifPanel'); if (!p || p.hidden) return;
    p.hidden = true; $('#notifBtn').setAttribute('aria-expanded', 'false');
  }

  /* The rail's "My classes": one row per class, each opening that class. */
  function paintClasses(list) {
    var box = $('#cfClasses'); if (!box) return;
    box.innerHTML = (list || []).map(function (c) {
      return '<a class="cf-s" href="#cohort/' + esc(c.id) + '" data-screen="cohort" data-arg="' + esc(c.id) + '">' + esc(c.title) + '</a>';
    }).join('') || '<span class="cf-s">No classes yet</span>';
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      var np = $('#notifPanel');
      if (np && !np.hidden) { closeNotif(); $('#notifBtn').focus(); return; }
      var ap = $('#app');
      if (ap && ap.classList.contains('menu-open')) { ap.classList.remove('menu-open'); $('[data-menu]').setAttribute('aria-expanded', 'false'); $('[data-menu]').focus(); return; }
    }
    var sh = $('#sheet');
    if (!sh || sh.hidden) return;
    if (e.key === 'Escape') { e.preventDefault(); closeSheet(); return; }
    if (e.key !== 'Tab') return;
    var items = $$('button, [href], textarea, select, input', sh).filter(function (el) { return !el.disabled; });
    if (!items.length) return;
    var first = items[0], last = items[items.length - 1];
    if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  });

  /* ── Events. One delegated listener; every control is a real <button>. ───── */

  document.addEventListener('click', function (e) {
    /* Save the marks on one lesson attempt. A blank mark is left unmarked, not
       zero — the server keeps that answer waiting. */
    var tk = e.target && e.target.closest && e.target.closest('[data-lsn-tick]');
    if (tk) {
      var sid = tk.dataset.studentId;
      write(tk, API.request('instructor/lessons', { method: 'POST', body: { action: 'tick', lesson_id: Number(tk.dataset.lsnTick),
        student_id: Number(sid), done: tk.dataset.done === '1' } }),
        function () { renderStudentLessons(sid); }, tk.dataset.done === '1' ? 'Ticked done.' : 'Tick taken back.');
      return;
    }
    var col = e.target && e.target.closest && e.target.closest('[data-collect-by],[data-collect-other],[data-collect-save]');
    if (col && S.collect) {
      var C = S.collect;
      var again = function () { renderCollect(C.student + (C.session ? '.' + C.session : '')); };
      if (col.dataset.collectSave) {
        var people = $$('.i-col-row').map(function (f) {
          return { name: (f.querySelector('[data-col-name]') || {}).value || '', relation: (f.querySelector('[data-col-rel]') || {}).value || '',
                   phone: (f.querySelector('[data-col-phone]') || {}).value || '' };
        });
        write(col, API.request('collectors', { method: 'POST', body: { action: 'save', student_id: C.student, collectors: people } }), again, 'List saved.');
      } else {
        var cb = { action: 'collect', student_id: C.student, session_id: C.session || null };
        if (col.dataset.collectBy) cb.collector_id = Number(col.dataset.collectBy);
        else { cb.other_name = ($('#colName') || {}).value || ''; cb.reason = ($('#colWhy') || {}).value || ''; }
        write(col, API.request('collectors', { method: 'POST', body: cb }), function (r) {
          if (r && r.verdict === 'not_listed') toast('Recorded. The safeguarding officer has been told.', 'bad');
          else toast('Recorded.', 'good');
          if (C.session) go('register', C.session); else again();
        }, null);
      }
      return;
    }
    var inc = e.target && e.target.closest && e.target.closest('[data-inc-save],[data-inc-tell],[data-inc-close]');
    if (inc) {
      var sidI = inc.dataset.incSave || S.incStudent, body;
      if (inc.dataset.incSave) {
        S.incStudent = sidI;
        body = { action: 'record', student_id: Number(sidI), kind: ($('#incKind') || {}).value, what: ($('#incWhat') || {}).value,
          action_taken: ($('#incDone') || {}).value, family_note: ($('#incFamily') || {}).value };
      } else if (inc.dataset.incTell) {
        body = { action: 'tell', id: Number(inc.dataset.incTell) };
      } else {
        var oc = window.prompt('How did it end?'); if (!oc) return;
        body = { action: 'close', id: Number(inc.dataset.incClose), outcome: oc };
      }
      write(inc, API.request('incidents', { method: 'POST', body: body }), function (r) {
        if (r && r.message) toast(r.message, r.told === false ? 'bad' : 'good');
        renderIncidents(S.incStudent || sidI);
      }, inc.dataset.incSave ? 'Recorded.' : null);
      return;
    }
    var pb = e.target && e.target.closest && e.target.closest('[data-place]');
    if (pb) {
      var cidP = pb.dataset.place, sidP = pb.dataset.studentId;
      write(pb, API.request('instructor/lessons', { method: 'POST', body: { action: 'place', student_id: Number(sidP), course_id: Number(cidP),
        level_id: Number((document.querySelector('[data-place-level="' + cidP + '"]') || {}).value || 0),
        reason: (document.querySelector('[data-place-reason="' + cidP + '"]') || {}).value || '' } }),
        function () { renderStudentLessons(sidP); }, 'Lesson level changed.');
      return;
    }
    var ms = e.target && e.target.closest && e.target.closest('[data-mat-send]');
    if (ms) {
      var box = ms.closest('details');
      write(ms, API.request('instructor/lessons', { method: 'POST', body: { action: 'material',
        lesson_id: Number((box.querySelector('[data-mat-lesson]') || {}).value || 0),
        title: (box.querySelector('[data-mat-title]') || {}).value || '', url: (box.querySelector('[data-mat-url]') || {}).value || '' } }),
        function () { box.querySelector('[data-mat-title]').value = ''; box.querySelector('[data-mat-url]').value = ''; }, 'Sent — the curriculum office will review it.');
      return;
    }
    var xm = e.target && e.target.closest && e.target.closest('[data-ex-mark]');
    if (xm) {
      var xc = xm.closest('[data-ex-card]'), xa = {}, xcm = {};
      Array.prototype.slice.call(xc.querySelectorAll('[data-check]')).forEach(function (it) {
        var v = (it.querySelector('[data-award]') || {}).value;
        if (v !== '' && v != null) xa[it.dataset.check] = Number(v);
        var c = (it.querySelector('[data-comment]') || {}).value;
        if (c) xcm[it.dataset.check] = c;
      });
      var ao = xc.querySelector('[data-appeal-outcome]');
      write(xm, API.request('instructor/lessons', { method: 'POST', body: { action: 'exam_mark', exam_id: Number(xm.dataset.exMark),
        awards: xa, comments: xcm, appeal_outcome: ao ? ao.value : '' } }),
        function () { renderMarking(); }, 'Saved — the student has been told.');
      return;
    }
    var lm = e.target && e.target.closest && e.target.closest('[data-lsn-mark]');
    var spm = e.target.closest && e.target.closest('[data-space-mark]');
    if (spm) {
      var spCard = spm.closest('[data-space-card]');
      var spScore = (spCard.querySelector('[data-space-score]') || {}).value;
      if (spScore === '' || spScore == null) { toast('Give a mark first.', 'bad'); return; }
      write(spm, API.request('spaces', { method: 'POST', body: { action: 'review', post_id: Number(spm.dataset.spaceMark),
        score: Number(spScore), feedback: (spCard.querySelector('[data-space-feedback]') || {}).value || '' } }),
        function () { renderMarking(); }, 'Marked — the student has been told.');
      return;
    }
    if (lm) {
      var card = lm.closest('[data-lsn-card]'), awards = {}, comments = {};
      Array.prototype.slice.call(card.querySelectorAll('[data-check]')).forEach(function (it) {
        var v = (it.querySelector('[data-award]') || {}).value;
        if (v !== '' && v != null) awards[it.dataset.check] = Number(v);
        var c = (it.querySelector('[data-comment]') || {}).value;
        if (c) comments[it.dataset.check] = c;
      });
      write(lm, API.request('instructor/lessons', { method: 'POST', body: { action: 'mark', progress_id: Number(lm.dataset.lsnMark),
        awards: awards, comments: comments, feedback: (card.querySelector('[data-feedback]') || {}).value || '' } }),
        function () { renderMarking(); }, 'Marks saved — the student has been told.');
      return;
    }
    var t = e.target;

    var acct = t.closest && t.closest('[data-acct-open]');
    if (acct) { if ($('#sheet').hidden) openSheet(acct); else closeSheet(); return; }
    if (t.closest && t.closest('[data-sheet-close]')) { closeSheet(); return; }
    if (t.closest && t.closest('[data-menu]')) {
      var ap = $('#app'), open = ap.classList.toggle('menu-open');
      t.closest('[data-menu]').setAttribute('aria-expanded', open ? 'true' : 'false');
      return;
    }
    /* The scrim the artifact draws behind the open phone menu is the app's ::after. */
    if (t.id === 'app' && t.classList.contains('menu-open')) { t.classList.remove('menu-open'); $('[data-menu]').setAttribute('aria-expanded', 'false'); return; }
    var mini = t.closest && t.closest('[data-cf-mini]');
    if (mini) {
      var cf = $('#nav'), on = cf.classList.toggle('mini');
      mini.setAttribute('aria-pressed', on ? 'true' : 'false');
      mini.setAttribute('aria-label', on ? 'Expand the sidebar' : 'Collapse the sidebar');
      return;
    }
    var ct = t.closest && t.closest('[data-classes-toggle]');
    if (ct) {
      var box = $('#cfClasses'), exp = box.hidden;
      box.hidden = !exp; ct.setAttribute('aria-expanded', exp ? 'true' : 'false');
      return;
    }
    if (t.closest && t.closest('#notifBtn')) { if ($('#notifPanel').hidden) openNotif(); else closeNotif(); return; }
    if (t.closest && t.closest('[data-notif-all]')) {
      API.request('notifications/read', { method: 'POST', body: { all: true } }).catch(function () {}).then(notifLoad);
      return;
    }
    var ni = t.closest && t.closest('[data-notif-id]');
    if (ni) {
      e.preventDefault();
      var href = ni.getAttribute('href');
      API.request('notifications/read', { method: 'POST', body: { id: Number(ni.dataset.notifId) } }).catch(function () {})
        .then(function () { if (href && href !== '#') location.href = href; else notifLoad(); });
      return;
    }
    if (!(t.closest && t.closest('#notifPanel'))) closeNotif();
    if (!(t.closest && t.closest('#sheet'))) closeSheet();
    if (t.closest && t.closest('#toastClose')) { $('#toast').hidden = true; return; }

    var nav = t.closest && t.closest('[data-screen]');
    if (nav) { if (nav.tagName === 'A') e.preventDefault(); go(nav.dataset.screen, nav.dataset.arg || nav.dataset.session || nav.dataset.student || null); return; }

    var mk = t.closest && t.closest('[data-sheet-mark]');
    if (mk) { S.screen = 'marking'; renderGrade(mk.dataset.sheetMark); return; }

    var rep = t.closest && t.closest('[data-report]');
    if (rep) { go('report', rep.dataset.report); return; }

    var mark = t.closest && t.closest('.i-marks button');
    if (mark) { markOne(mark, mark.dataset.student, mark.dataset.mark); return; }

    var auth = t.closest && t.closest('.i-auth button');
    if (auth) { markOne(auth, auth.dataset.student, auth.dataset.auth); return; }

    if (t.closest && t.closest('#allPresent')) {
      write(t.closest('#allPresent'),
        API.request('instructor/session-checkin-all', { method: 'POST', body: { session_id: S.sessionId } }),
        function () { renderRegister(S.sessionId); }, 'Everyone marked present.');
      return;
    }

    /* The player: sound only (see renderGrade). */
    var gp = t.closest && t.closest('#gradePlay');
    if (gp) {
      var ga = document.getElementById('gradeAudio');
      if (!ga) { toast('The recording is withheld for this criterion.'); return; }
      if (ga.paused) { ga.play().catch(function () { toast('The recording would not play.', 'bad'); }); gp.setAttribute('aria-label', 'Pause the performance'); }
      else { ga.pause(); gp.setAttribute('aria-label', 'Play the performance'); }
      return;
    }
    var vs = t.closest && t.closest('[data-va-seek]');
    if (vs) {
      var va = document.getElementById('gradeAudio');
      if (va) { va.currentTime = Number(vs.dataset.vaSeek) || 0; va.play().catch(function () { toast('The recording would not play.', 'bad'); }); }
      return;
    }

    var cgo = t.closest && t.closest('[data-crit-go]');
    if (cgo) { S.critIdx = Number(cgo.dataset.critGo) || 0; paintCrit(); return; }

    var band = t.closest && t.closest('.i-bands button');
    if (band) {
      var group = band.parentNode;
      $$('button', group).forEach(function (b) { b.setAttribute('aria-pressed', b === band ? 'true' : 'false'); });
      if (band.dataset.band) chooseBand(band);
      refreshCritList();
      return;
    }

    var step = t.closest && t.closest('.i-step button');
    if (step) { stepMark(Number(step.dataset.step)); refreshCritList(); return; }

    if (t.closest && t.closest('#gradeSave')) {
      /* The marks recorded so far go as the rubric; `null` for a criterion
         means Not assessed and travels as null, never as 0. The outcome is
         'accepted' — this screen marks work, it does not reject it; a
         resubmission is a different decision made on a different screen. */
      var gbtn = t.closest('#gradeSave');
      /* Refused here AND on the server: a criterion with no mark and no
         explicit "Not assessed" must not save, and the item stays queued. */
      var gcrit = (S.sheet && S.sheet.criteria) || [];
      var missing = gcrit.filter(function (c) { return !Object.prototype.hasOwnProperty.call(S.marks, c.key); });
      var gerr = document.getElementById('gradeErr');
      if (missing.length) {
        if (gerr) {
          gerr.textContent = 'Give every criterion a mark, or choose “Not assessed” for it. Still to do: '
            + missing.map(function (c) { return c.label; }).join(', ') + '.';
          gerr.hidden = false;
        }
        S.critIdx = gcrit.indexOf(missing[0]);
        paintCrit();
        return;
      }
      if (gerr) gerr.hidden = true;
      write(gbtn, API.request('instructor/feedback', {
        method: 'POST',
        body: {
          submission_id: S.sheet && S.sheet.submission_id,
          outcome: 'accepted',
          comments: ($('#gradeComment') || {}).value || '',
          rubric: S.marks
        }
      }), function () {
        /* "…and open the next student": back to the queue, which is now one
           shorter, and straight into its head. */
        renderMarking();
      }, 'Mark saved. It stays unpublished until the panel ratifies it.');
      return;
    }

    if (t.closest && t.closest('#tbSend')) {
      var tbBtn = t.closest('#tbSend');
      var card = document.querySelector('[data-tb]');
      var chosen = document.querySelector('.i-bands button[data-tbverdict][aria-pressed="true"]');
      if (!chosen) { inlineErr(tbBtn, 'Choose whether the explanation held up first.', document.querySelector('.i-bands button[data-tbverdict]')); return; }
      var tbBody = {
        action: 'review',
        teachback_id: card && Number(card.dataset.tb),
        decision: chosen.dataset.tbverdict,
        feedback: ($('#tbNote') || {}).value || ''
      };
      $$('[data-dim]').forEach(function (el) { if (el.value) tbBody[el.dataset.dim] = Number(el.value); });
      write(tbBtn, API.request('instructor/preclass', { method: 'POST', body: tbBody }),
        function () { renderTeachbacks(); }, 'Sent. Formative only — it does not enter the band.');
      return;
    }

    if (t.closest && t.closest('#reportSend')) {
      var btn = t.closest('#reportSend');
      var rc = $('#teacherComment');
      var rerr = document.getElementById('reportErr');
      /* The comment is required (the server refuses too). Said beside the box,
         and the box gets focus, rather than a toast that disappears. */
      if (!rc || !rc.value.trim()) {
        if (rerr) { rerr.textContent = 'Write your comment before sending the report to the panel.'; rerr.hidden = false; }
        if (rc) { rc.setAttribute('aria-invalid', 'true'); rc.focus(); }
        return;
      }
      if (rerr) rerr.hidden = true;
      rc.removeAttribute('aria-invalid');
      /* "Sent" only when the server says the panel now holds it. */
      write(btn, API.request('instructor/report', {
        method: 'POST',
        body: {
          student_id: S.reportStudent && S.reportStudent.id,
          cohort_id: S.reportStudent && S.reportStudent.cohort_id,
          comment: rc.value
        }
      }), function (r) {
        toast(r && r.sent ? 'Sent to the Examinations panel.' : 'Saved, but it has not reached the panel yet.', r && r.sent ? 'good' : 'bad');
        renderReport(S.reportStudent && S.reportStudent.id);
      });
      return;
    }

    if (P.a11yHandle && P.a11yHandle(t)) { e.preventDefault(); renderA11y(); return; }

    if (t.closest && t.closest('#signOut')) {
      API.request('auth/logout', { method: 'POST' }).catch(function () {})
        .then(function () { location.href = '/portal/login'; });
    }
  });

  document.addEventListener('input', function (e) {
    if (e.target && e.target.id === 'stuSearch') { S.filter = e.target.value; paintStudents(); }
  });

  /* A band selects the mark at the BOTTOM of its range, and the stepper moves
     within it. The descriptor is shown because a marker choosing "Merit" is
     choosing a description, and the range is what stops it drifting. */
  function chooseBand(btn) {
    var card = btn.closest('[data-crit]');
    if (!card) return;
    var key = card.dataset.crit;
    if (btn.dataset.band === 'none') {
      S.marks[key] = null;
      $('#markVal').textContent = '—';
      $('#critDesc').textContent = 'Not assessed. This is not a zero — a real 0 is an assessment, and not marking is not.';
      return;
    }
    var lo = Number(btn.dataset.lo);
    S.marks[key] = lo;
    $('#markVal').textContent = String(lo);
    var crit = (S.sheet.criteria || []).filter(function (c) { return c.key === key; })[0];
    var b = ((crit && crit.bands) || []).filter(function (x) { return String(x.band) === btn.dataset.band; })[0];
    /* The design prints a per-BAND descriptor. The marking lib has no such
       field — it carries one `help` line per CRITERION — so what is shown is
       the band, its range, and that help. Inventing a descriptor per band would
       be putting words in an examiner's mouth, and a band boundary is a pass or
       a fail for a real child. Flagged in the report as an open question. */
    $('#critDesc').innerHTML = '<span class="p-strong">' + esc((b && b.label) || '') + ' · '
      + esc((b && b.low) + '–' + (b && b.high)) + '</span>'
      + (crit && crit.help ? ' ' + esc(crit.help) : '');
  }

  /* Repaints only the status list, so the card the marker is on keeps focus. */
  function refreshCritList() {
    var area = document.getElementById('critArea');
    var list = area && area.querySelector('.is-flush');
    if (!list) return;
    var tmp = document.createElement('div');
    tmp.innerHTML = critAreaHtml();
    var fresh = tmp.querySelector('.is-flush');
    if (fresh) list.replaceWith(fresh);
  }

  function stepMark(delta) {
    var card = $('[data-crit]');
    if (!card) return;
    var key = card.dataset.crit;
    if (S.marks[key] == null) return;
    var crit = (S.sheet.criteria || []).filter(function (c) { return c.key === key; })[0];
    var max = crit ? Number(crit.max) : 30;
    S.marks[key] = Math.max(0, Math.min(max, S.marks[key] + delta));
    $('#markVal').textContent = String(S.marks[key]);
  }

  window.addEventListener('hashchange', function () {
    var parts = location.hash.replace('#', '').split('/');
    var to = resolveHash(parts[0]);
    /* Compared on the WHOLE hash: Back from one session to another is the same
       screen with a different argument, and must repaint. */
    if (to && (location.hash.replace('#', '') !== S.hash || parts[0] !== to)) go(to, parts[1]);
  });

  window.addEventListener('offline', function () {
    toast('You are offline. What is on screen is the last thing we loaded, and nothing you '
      + 'change will be saved until you have data again.', 'bad');
  });

  /* ── Boot ───────────────────────────────────────────────────────────────── */

  screenReq('home')
    .then(function (d) {
      S.home = d;
      var me = d.me || {};
      P.identity(me.name || 'Instructor', ['Instructor', P.termName ? P.termName(d.term_label) : d.term_label].filter(Boolean).join(' · '));
      $('#railName').textContent = me.name || 'Instructor';
      $('#railInitials').textContent = initials(me.name);
      $('#barInitials').textContent = initials(me.name);
      /* "Piano and theory · teacher", as the artifact's account button reads:
         the courses they teach, from the classes on the Today payload. */
      var courses = [];
      (d.classes || []).forEach(function (c) {
        var n = String(c.course_name || '').trim();
        if (n && courses.indexOf(n) < 0) courses.push(n);
      });
      var subj = courses.length > 1 ? courses.slice(0, -1).join(', ') + ' and ' + courses[courses.length - 1].toLowerCase() : (courses[0] || '');
      $('#railSubjects').textContent = (subj ? subj + ' · ' : '') + 'teacher';
      paintClasses(d.classes);
      notifLoad();
      /* The rail's Messages count: unread family conversations (instructor-desk.php). */
      screenReq('messages').then(function (m) { setMsgBadge(m.unread); }).catch(function () { setMsgBadge(0); });

      return screenReq('more').catch(function () { return null; });
    })
    .then(function (counts) {
      if (counts) {
        if (counts.marking) {
          var nb = $('#markBadge'); nb.hidden = false; nb.textContent = String(counts.marking);
          nb.setAttribute('aria-label', counts.marking + ' waiting to be marked');
        }
        if (counts.teachbacks) {
          var tb = $('#sheetTbBadge'); tb.hidden = false; tb.textContent = String(counts.teachbacks);
        }
      }
      var parts = location.hash.replace('#', '').split('/');
      var to = resolveHash(parts[0]);
      /* A temporary password is changed first — the classic page landed on
         Account for it, and Home's first action row says so too. */
      var temp = ((S.home && S.home.actions) || []).some(function (a) { return a.kind === 'password'; });
      if (temp && !parts[0]) to = 'account';
      go(SCREENS[to] ? to : 'home', parts[1]);
    })
    .catch(function (err) {
      var code = (err && err.body && err.body.error) || '';
      if (code === 'unauthorized' || code === 'forbidden' || (err && err.status === 401)) {
        location.href = '/portal/login?next=' + encodeURIComponent('/portal/instructor/');
        return;
      }
      /* A failed boot RESOLVES: the top bar stops saying "Loading your
         teaching…" (a page that claims to be both finished and still working
         makes people wait instead of retrying), and Try again is offered. */
      paint(empty('triangle-exclamation', errOf(err, 'Could not load your teaching.')
        + '<br><br>If this keeps happening, the academy office can help.')
        + '<div class="p-actions"><button type="button" class="p-outline" id="dashRetry">Try again</button></div>');
    });

  document.addEventListener('click', function (e) {
    var rb = e.target && e.target.closest && e.target.closest('#dashRetry');
    if (!rb) return;
    rb.disabled = true; rb.textContent = 'Loading…';
    window.location.reload();
  });
})();
