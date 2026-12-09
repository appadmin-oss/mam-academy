/* ─────────────────────────────────────────────────────────────────────────────
   MAM Academy — the teacher portal, rebuilt from the 2026-12 prototype
   (`#teach/*` in docs/design/2026-12-prototype). Markup uses the prototype's
   own class names; the data is the server's (GET /api/instructor/portal).

   The server's refusals stay the server's: bands not scores, the audio-only
   marking sheet decided server-side, no ranking, no risk score. This file
   draws what it is sent.
   ───────────────────────────────────────────────────────────────────────────── */
(function () {
  'use strict';
  var MX = window.MX, esc = MX.esc, ic = MX.ic, $ = MX.$;

  var S = { home: null };

  Object.assign(MX.WORDS, {
    not_your_student: 'You do not teach this student, so the office will ask their own teacher.',
    note_required: 'Say in a sentence what to work on — the student reads it.',
    invalid_current_password: 'That is not your current password.',
    weak_password: 'The new password needs at least 8 characters.',
    not_clocked_in: 'Clock in first, then clock out.',
    student_not_in_session: 'That student is not in this class any more.'
  });

  function screen(name, extra) { return MX.get('instructor/portal?screen=' + name + (extra || '')); }

  /* Where a job on Today goes. The provider names the OLD screen; this is the
     one map from those names to this portal's addresses. */
  function hashOf(a) {
    var arg = a.arg != null ? '/' + encodeURIComponent(a.arg) : '';
    switch (a.screen) {
      case 'register': return 'register' + arg;
      case 'session': return 'register' + arg;
      case 'marking': return 'marking';
      case 'teachbacks': return 'marking/teachbacks';
      case 'cohort': return 'class' + arg;
      case 'messages': return 'messages';
      case 'account': return 'account';
      case 'collect': return 'notes';
      case 'report': return 'termly';
      default: return a.screen ? a.screen + arg : '';
    }
  }

  /* Which drawing a class gets, as the prototype picks it. */
  function drawOf(name) {
    var n = String(name || '').toLowerCase();
    return /piano|keyboard/.test(n) ? 'piano' : /guitar|bass/.test(n) ? 'guitar' : /drum|percussion/.test(n) ? 'drums'
      : /voice|vocal|sing/.test(n) ? 'mic' : /theory/.test(n) ? 'metronome' : 'notes';
  }

  /* ── The frame's own data: name, initials, classes in the rail ─────────── */
  function fillFrame(d) {
    var me = d.me || {};
    var name = String(me.name || 'Teacher');
    $('#railName').textContent = name;
    $('#railSub').textContent = d.subjects ? d.subjects + ' · teacher' : 'Teacher';
    $('#railAv').textContent = MX.initials(name);
    $('#barAv').textContent = MX.initials(name);
    var sub = $('#railClasses');
    if (sub) sub.innerHTML = (d.classes || []).map(function (c) {
      return '<a class="cf-s" href="#class/' + esc(c.id) + '">' + esc(c.title) + '</a>';
    }).join('') || '<span class="cf-s">No classes yet</span>';
    var unread = Number(d.unread_messages || 0), n = $('#railMsgN');
    if (n) { n.hidden = !unread; n.textContent = unread; }
  }

  /* ── Today (`#teach/today`) ─────────────────────────────────────────────── */
  var TASK_ICON = { password: 'key-round', register: 'clipboard-check', marking: 'pen-line', teachbacks: 'messages-square', progress: 'notebook-pen', messages: 'message-circle', lesson_plan: 'notebook-pen', lesson_log: 'clipboard-check' };

  function taskHtml(a) {
    var late = !!a.overdue || Number(a.overdue_days) > 0;
    var est = (late ? 'Overdue · ' : '') + (a.est_min ? '~' + a.est_min + ' min' : '');
    var inner = '<span class="td2-ti">' + ic(TASK_ICON[a.kind] || 'circle-dot') + '</span>'
      + '<span><b>' + esc(a.label || '') + '</b>' + (a.detail ? '<small>' + esc(a.detail) + '</small>' : '') + '</span>'
      + (est ? '<em>' + esc(est) + '</em>' : '');
    var to = hashOf(a);
    /* A row the provider names no screen for is not a link: a control that
       looks tappable and does nothing is how a queue stops being believed. */
    return to ? '<a class="td2-t" href="#' + esc(to) + '">' + inner + '</a>' : '<div class="td2-t">' + inner + '</div>';
  }

  function today() {
    MX.loading('Loading today…');
    screen('home').then(function (d) {
      MX.loaded();
      S.home = d;
      fillFrame(d);
      var n = d.next, c = n || d.soon;
      var first = String((d.me && d.me.name) || '').replace(/^(Mrs?|Ms|Dr|Mr)\.?\s+/i, '').split(' ')[0];
      var hr = Number(d.hour);
      var greet = hr < 12 ? 'Good morning' : (hr < 17 ? 'Good afternoon' : 'Good evening');
      var away = d.soon ? Number(d.soon.days_away) : 0;
      var when = n ? 'next class today' : (d.soon ? 'next class in ' + away + ' ' + MX.plural(away, 'day') : 'no classes booked');

      var html = '<div class="ph"><h1>' + esc(greet + (first ? ', ' + first : '')) + '</h1><div class="ph-a"></div></div>'
        + '<p class="tt-date">' + esc(MX.dayLabel(d.today) + ' · ' + when) + '</p>';

      if (c) {
        var place = c.mode === 'online' ? 'Google Meet' : (c.room || '');
        var meta = [MX.dayLabel(String(c.scheduled_at || '').slice(0, 10)), MX.hm(c.scheduled_at), place].filter(Boolean).join(' · ');
        var ready = (d.readiness || []).map(function (r) {
          return '<li class="' + (r.ok ? 'ok' : 'no') + '">' + ic(r.ok ? 'circle-check' : 'circle-dashed') + esc(r.text) + '</li>';
        }).join('');
        html += '<section class="td2-hero" aria-label="Your next class">'
          + '<div class="td2-hl"><small>Next class</small><h2>' + esc(c.cohort_title || c.title || 'Your next class') + '</h2>'
          + '<p>' + esc(meta) + '</p>'
          + (c.topic ? '<p class="td2-topic">' + esc(c.topic) + '</p>' : '') + '</div>'
          + (ready ? '<ul class="td2-ready">' + ready + '</ul>' : '')
          + '<img class="td2-ill" src="/assets/img/draw/draw-' + drawOf(c.course_name || c.cohort_title) + '.svg" alt="" aria-hidden="true">'
          + '<div class="td2-ha">'
          + (n ? '<a class="u-btn" href="#register/' + esc(n.id) + '">' + (n.register_taken ? 'Open the register' : 'Take the register') + '</a>' : '')
          + '<a class="u-btn s" href="#class/' + esc(c.cohort_id) + '">Open the class</a>'
          + '</div></section>';
      }

      var acts = d.actions || [];
      var week = (d.week || []).map(function (day) {
        var ss = (day.sessions || []).map(function (s) {
          return '<a href="#class/' + esc(s.cohort_id) + '" class="td2-s">' + esc(s.time + ' ' + String(s.title || 'Class').split(' · ')[0]) + '</a>';
        }).join('');
        return '<div class="td2-day' + (day.today ? ' today' : '') + '"><small>' + esc(day.today ? 'Today' : day.dow) + '</small>'
          + '<b>' + esc(day.day) + '</b>' + (ss || '<span class="td2-free">Free</span>') + '</div>';
      }).join('');
      html += '<div class="td2-grid">'
        + '<section aria-labelledby="tThree"><div class="td2-sh"><h3 id="tThree">Three things</h3><span>' + acts.length + ' in all</span></div>'
        + (acts.length ? acts.slice(0, 3).map(taskHtml).join('') : '<p class="tc2-ok">' + ic('circle-check') + 'All done. Enjoy the evening.</p>')
        + '</section>'
        + '<section aria-labelledby="tWeek"><div class="td2-sh"><h3 id="tWeek">This week</h3><a class="lk sm" href="#classes">Timetable</a></div>'
        + '<div class="td2-week">' + week + '</div></section></div>';
      MX.paint(html, 'Today');
    }).catch(function (e) { MX.failed(e, 'Today'); });
  }

  /* ── Screens not rebuilt yet ─────────────────────────────────────────────
     This page is not linked from anywhere until every teacher screen is
     rebuilt (REBUILD-SPEC.md). Until then a screen not yet here says so and
     opens the same screen in the current portal — never a dead page. */
  var OLD = { classes: 'classes', 'class': 'cohort', register: 'register', registers: 'register', marking: 'marking',
    students: 'students', student: 'students', messages: 'messages', earnings: 'earnings', availability: 'availability',
    training: 'training', account: 'account', handbook: 'handbook', space: 'space', recitals: 'recitals', notices: 'notices',
    concern: 'concern', display: 'a11y', notes: 'collect', termly: 'report', plans: 'classes', plan: 'classes', curriculum: 'classes' };
  function notYet(name) {
    return function () {
      MX.paint('<div class="ph"><h1>' + esc(name.charAt(0).toUpperCase() + name.slice(1)) + '</h1></div>'
        + '<p class="tt-date">This screen is still being rebuilt.</p>'
        + '<p><a class="u-btn s" href="/portal/instructor/#' + esc(OLD[name] || 'home') + '">Open it in the current portal</a></p>');
    };
  }

  MX.R.def = 'today';
  MX.R.screens.today = today;
  Object.keys(OLD).forEach(function (k) { if (!MX.R.screens[k]) MX.R.screens[k] = notYet(k); });
  /* Old addresses (emails, bookmarks) → this portal's. */
  MX.R.legacy = { home: 'today', cohort: 'class', session: 'register', collect: 'notes', report: 'termly', a11y: 'display', teachbacks: 'marking/teachbacks', assignments: 'class', gradebook: 'class' };
  MX.R.onNav = function (r) { MX.markRail(r.name); };

  /* Sign out, as every portal does. */
  document.addEventListener('click', function (e) {
    if (e.target.closest('#signOut')) {
      MX.post('auth/logout').then(function () { location.href = '/portal/login'; }, function () { location.href = '/portal/login'; });
    }
  });

  /* The frame needs the name before Today has painted on any other screen. */
  if (!/^#?(today|home)?$/.test(location.hash)) screen('home').then(fillFrame, function () {});
  MX.start();
})();
