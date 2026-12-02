/* MAM Academy — the online class page (portal/live.html?session=N).
 *
 *   ?session=N             join the class (the server decides role, lobby, chat, recording)
 *   ?session=N&observe=1   an admin or the safeguarding officer joins VISIBLY as "(Observer)"
 *   ?session=N&record=1    staff: the class record (timeline, attendance, chat, flags)
 *   ?session=N&summary=1   a student or guardian (&student=ID): the family-safe summary
 *
 * Before joining, two choices: MUSIC MODE (no noise suppression, echo
 * cancellation or automatic gain — they flatten an instrument) and LOW
 * BANDWIDTH (360p video). JaaS's own pre-join screen then checks the devices.
 *
 * In the call the page reports what Jitsi tells it to the class record
 * (/api/live/event): this person's hand and screen share, connection drops,
 * and — on a moderator's page only — the lobby, mute-everyone, removals,
 * recording and breakout rooms. Public chat this person writes goes to
 * /api/live/chat, where it is screened. Private chat is always off.
 *
 * It beats once a minute while the call is open (paused when the tab is
 * hidden — a page left open in the background is not a person in class).
 */
(function () {
  'use strict';
  var main = document.getElementById('main');
  var qs = new URLSearchParams(location.search);
  var sid = Number(qs.get('session') || 0);
  var beat = null, live = null, api = null, retry = null;
  var names = {}, hands = {}, knocks = {}, myId = null;
  var P = window.MAM_PORTAL || {};   // the shared portal kit (portal.js); this page used to look for a window.P that does not exist

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); }
  function toast(msg, tone) {
    var t = document.getElementById('toast'); document.getElementById('toastText').textContent = msg;
    t.className = 'p-toast' + (tone ? ' is-' + tone : ''); t.setAttribute('role', tone === 'bad' ? 'alert' : 'status'); t.hidden = false;
    if (tone !== 'bad') setTimeout(function () { t.hidden = true; }, 5000);
  }
  function errText(e, fb) { return P.errText ? P.errText(e, fb) : fb; }
  function back() { return '<a class="p-back" href="/portal/"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i> Back</a>'; }
  function lagos(iso) { return P.dateTimeLagos ? P.dateTimeLagos(iso) : String(iso || '').replace('T', ' ').slice(0, 16); }
  function focusHead() { var h = main.querySelector('.p-h1'); if (h) h.focus(); }

  /* What the page saw, to the class record. Best effort: a call never stops because a record could not be written. */
  function report(kind, data) {
    MAM_API.request('/api/live/event', { method: 'POST', body: { session: sid, kind: kind, data: data || {} } })
      .catch(function () { /* the call carries on; the webhook and beats still record presence */ });
  }

  function startBeats() {
    if (beat) return;
    var send = function () {
      if (document.visibilityState !== 'visible') return;
      MAM_API.request('/api/live/beat', { method: 'POST', body: { session: sid } }).catch(function () { /* the next beat retries */ });
    };
    send();
    beat = setInterval(send, (live && live.beat_sec ? live.beat_sec : 60) * 1000);
  }
  function stopBeats() { if (beat) { clearInterval(beat); beat = null; } }

  function head() {
    return '<header class="lv-head"><div><h1 class="p-h1" tabindex="-1">' + esc(live.title) + '</h1>'
      + '<p class="p-caption">' + esc(lagos(live.starts_at)) + ' · ' + esc(live.minutes) + ' min'
      + (live.role === 'observer' ? ' · you are observing — everyone can see you are here' : (live.moderator ? ' · you are leading this class' : '')) + '</p></div>'
      + (live.moderator ? '<div class="p-actions"><button type="button" class="p-ghost" id="lvRegister"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i> Take the register from the call</button>'
          + '<a class="p-ghost" href="/portal/live.html?session=' + sid + '&record=1"><i class="fa-solid fa-list-ul" aria-hidden="true"></i> Class record</a></div>' : '')
      + '</header>';
  }

  /* ── Before joining: music mode and low bandwidth ── */
  function prejoin() {
    var saved = {};
    try { saved = JSON.parse(localStorage.getItem('mam-live-prefs') || '{}') || {}; } catch (e) { saved = {}; }
    main.innerHTML = head()
      + (live.minors && !live.moderator && live.role !== 'observer' ? '<p class="p-notice"><i class="fa-solid fa-door-open" aria-hidden="true"></i><span>You may wait in the lobby for a moment — your teacher lets everyone in.</span></p>' : '')
      + '<section class="p-card"><h2 class="p-title">Before you join</h2>'
      + '<label class="p-check"><input type="checkbox" id="lvMusic"' + (saved.music !== false ? ' checked' : '') + '><span><strong>Music mode</strong> — sends your instrument as it sounds. Noise suppression and automatic volume are turned off; use headphones so the call does not echo.</span></label>'
      + '<label class="p-check"><input type="checkbox" id="lvLow"' + (saved.low ? ' checked' : '') + '><span><strong>Low bandwidth</strong> — smaller video, for a weak connection or a small data plan.</span></label>'
      + '<p class="p-caption">' + (live.chat ? 'Chat is on for everyone in the class. ' : 'Chat is off in this class. ') + 'Private messages are always off.'
      + (live.recording_allowed ? ' This class may be recorded.' : '') + '</p>'
      + '<button type="button" class="p-action p-primary" id="lvGo">Join the class</button></section>';
    document.getElementById('lvGo').addEventListener('click', function () {
      var prefs = { music: document.getElementById('lvMusic').checked, low: document.getElementById('lvLow').checked };
      try { localStorage.setItem('mam-live-prefs', JSON.stringify(prefs)); } catch (e) { /* a preference, not a requirement */ }
      embed(prefs);
    });
    focusHead();
  }

  function overrides(prefs) {
    var c = Object.assign({}, live.config);
    if (prefs.music) Object.assign(c, { disableAP: true, disableAEC: true, disableNS: true, disableAGC: true, disableHPF: true,
      audioQuality: { stereo: true, opusMaxAverageBitrate: 510000 } });
    if (prefs.low) Object.assign(c, { resolution: 360, constraints: { video: { height: { ideal: 360, max: 360, min: 180 } } } });
    return c;
  }

  function panelHtml() {
    var k = Object.keys(knocks), h = Object.keys(hands);
    return '<section class="p-card" aria-labelledby="lvPanelH"><h2 class="p-title" id="lvPanelH">The room</h2>'
      + '<div class="p-actions"><button type="button" class="p-outline" id="lvMuteAll">Mute everyone</button></div>'
      + '<h3 class="p-label p-gap-t">Waiting in the lobby</h3>'
      + (k.length ? k.map(function (id) {
          return '<div class="p-row"><span class="p-row-main"><span class="p-title">' + esc(knocks[id]) + '</span></span>'
            + '<button type="button" class="p-outline" data-admit="' + esc(id) + '">Let in</button>'
            + '<button type="button" class="p-ghost" data-deny="' + esc(id) + '">Turn away</button></div>';
        }).join('') : '<p class="p-caption">Nobody is waiting.</p>')
      + '<h3 class="p-label p-gap-t">Hands up</h3>'
      + (h.length ? '<ol class="lv-hands">' + h.map(function (id) { return '<li>' + esc(names[id] || 'Someone') + '</li>'; }).join('') + '</ol>'
                  : '<p class="p-caption">No hands up.</p>')
      + '</section>';
  }
  function paintPanel() { var p = document.getElementById('lvPanel'); if (p && live.moderator) p.innerHTML = panelHtml(); }

  function embed(prefs) {
    main.innerHTML = head() + '<div class="lv-grid"><div id="meet" class="lv-meet"></div>'
      + (live.moderator ? '<aside id="lvPanel" class="lv-panel">' + panelHtml() + '</aside>' : '') + '</div><div id="lvReg"></div>';
    var s = document.createElement('script');
    s.src = live.script;
    s.onload = function () {
      api = new window.JitsiMeetExternalAPI(live.domain, {
        roomName: live.room, jwt: live.jwt, parentNode: document.getElementById('meet'), width: '100%', height: '100%',
        configOverwrite: overrides(prefs), userInfo: { displayName: live.name }
      });
      api.addListener('videoConferenceJoined', function (e) {
        myId = e && e.id; startBeats();
        if (live.moderator && live.lobby) { try { api.executeCommand('toggleLobby', true); report('lobby_on'); } catch (x) { /* the security menu still has it */ } }
      });
      api.addListener('participantJoined', function (e) { if (e && e.id) names[e.id] = e.displayName || 'Someone'; });
      api.addListener('participantLeft', function (e) { if (e && e.id) { delete hands[e.id]; paintPanel(); } });
      api.addListener('raiseHandUpdated', function (e) {
        if (!e) return;
        var up = !!e.handRaised;
        if (up) hands[e.id] = true; else delete hands[e.id];
        if (e.id === myId) report(up ? 'hand_up' : 'hand_down');
        paintPanel();
      });
      api.addListener('screenSharingStatusChanged', function (e) { report(e && e.on ? 'share_on' : 'share_off'); });
      api.addListener('peerConnectionFailure', function () { report('quality', { reason: 'connection failed' }); });
      api.addListener('cameraError', function (e) { report('quality', { reason: 'camera error' }); });
      api.addListener('micError', function (e) { report('quality', { reason: 'microphone error' }); });
      api.addListener('outgoingMessage', function (e) {
        if (!e || e.privateMessage) return;   // private chat is off; never record it even if it somehow arrives
        MAM_API.request('/api/live/chat', { method: 'POST', body: { session: sid, text: e.message } })
          .then(function (r) { if (r && r.held) toast(r.message || 'That message was held.', 'bad'); })
          .catch(function () { /* the message is in the call; the record misses it, which the officer's queue does not depend on */ });
      });
      if (live.moderator) {
        api.addListener('knockingParticipant', function (e) {
          var p = e && e.participant; if (!p || !p.id) return;
          knocks[p.id] = p.name || 'Someone'; paintPanel(); report('knock', { name: p.name });
          toast((p.name || 'Someone') + ' is waiting in the lobby.');
        });
        api.addListener('recordingStatusChanged', function (e) { report(e && e.on ? 'rec_on' : 'rec_off', { mode: e && e.mode }); });
        api.addListener('participantKickedOut', function (e) { report('removed', { name: e && e.kicked && (names[e.kicked.id] || '') }); });
        api.addListener('breakoutRoomsUpdated', function (e) { report('breakout', { count: e && e.rooms ? Object.keys(e.rooms).length : 0 }); });
      }
      api.addListener('videoConferenceLeft', function () { stopBeats(); });
      api.addListener('readyToClose', function () { stopBeats(); var m = main.querySelector('#meet'); if (m) m.innerHTML = '<div class="p-empty"><p>You have left the class.</p></div>'; });
    };
    s.onerror = function () { main.innerHTML = head() + '<div class="p-empty"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><p>The class could not load. Check your connection and try again.</p></div>'; };
    document.head.appendChild(s);
    var reg = document.getElementById('lvRegister');
    if (reg) reg.addEventListener('click', takeRegister);
  }

  main.addEventListener('click', function (ev) {
    var t = ev.target;
    var ad = t.closest && t.closest('[data-admit], [data-deny]');
    if (ad && api) {
      var id = ad.dataset.admit || ad.dataset.deny, yes = !!ad.dataset.admit;
      try { api.executeCommand('answerKnockingParticipant', id, yes); } catch (e) { toast('That could not be done from here; use the lobby in the call.', 'bad'); return; }
      report(yes ? 'admitted' : 'denied', { name: knocks[id] });
      delete knocks[id]; paintPanel();
      return;
    }
    if (t.closest && t.closest('#lvMuteAll') && api) {
      try { api.executeCommand('muteEveryone', 'audio'); report('mute_all'); toast('Everyone is muted.', 'good'); } catch (e) { toast('That could not be done from here.', 'bad'); }
    }
  });

  function render() {
    if (live.provider === 'jaas') { prejoin(); return; }
    main.innerHTML = head() + '<section class="p-card"><p class="p-body">This class runs in '
      + (live.provider === 'meet' ? 'Google Meet' : 'Zoom') + '. Keep this page open while you are in it — it is how your time in class is counted.</p>'
      + '<a class="p-action" href="' + esc(/^https:\/\//.test(live.link || '') ? live.link : '#') + '" target="_blank" rel="noopener" id="lvOpen">Join the class</a></section><div id="lvReg"></div>';
    document.getElementById('lvOpen').addEventListener('click', startBeats);
    var reg = document.getElementById('lvRegister');
    if (reg) reg.addEventListener('click', takeRegister);
    focusHead();
  }

  function takeRegister(ev) {
    var b = ev.currentTarget; b.disabled = true;
    MAM_API.request('/api/live/register', { method: 'POST', body: { session: sid } }).then(function (r) {
      b.disabled = false;
      var g = r.register, html = '<section class="p-card"><h2 class="p-title">Register from the call</h2>';
      if (g.note) html += '<p class="p-notice is-warn"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>' + esc(g.note) + '</span></p>';
      if (!g.rows.length) html += '<p class="p-caption">Nobody has been counted yet.</p>';
      g.rows.forEach(function (x) {
        html += '<div class="p-row"><span class="p-row-main"><span class="p-title">' + esc(x.name) + '</span><span class="p-caption">'
          + esc(x.minutes) + ' min in class' + (x.late ? ' · ' + esc(x.late) + ' min late' : '') + '</span></span>'
          + '<span class="p-chip">' + esc(x.role === 'student' ? String(x.written).replace('_', ' ') : 'staff') + '</span></div>';
      });
      document.getElementById('lvReg').innerHTML = html + '<p class="p-caption">A mark a teacher made by hand is kept; the call only fills in the times.</p></section>';
      toast('Register written.', 'good');
    }).catch(function (e) { b.disabled = false; toast(errText(e, 'The register could not be taken.'), 'bad'); });
  }

  /* ── The class record (staff) ── */
  function renderRecord() {
    MAM_API.request('/api/live/record?session=' + sid).then(function (r) {
      var g = r.record, s = g.summary || {}, html = back() + '<h1 class="p-h1" tabindex="-1">' + esc(g.session.title) + ' — class record</h1>'
        + '<p class="p-caption">' + esc(lagos(g.session.scheduled_at)) + ' · ' + esc(g.session.minutes) + ' min. Facts from the call, not a judgement of anyone.</p><div class="p-stack">';
      if ((g.flags || []).length) html += '<p class="p-notice is-warn"><i class="fa-solid fa-flag" aria-hidden="true"></i><span>' + esc(g.flags.join(' · ')) + '</span></p>';
      var fact = function (k, v) { return '<div class="p-line"><span>' + esc(k) + '</span><b class="p-num">' + esc(v) + '</b></div>'; };
      html += '<section class="p-card"><h2 class="p-title">The class</h2>'
        + fact('Teacher joined', s.no_show == 1 ? 'never' : (s.late_start_min > 0 ? s.late_start_min + ' min after the start' : 'on time'))
        + fact('Left before the end', s.early_end_min > 0 ? s.early_end_min + ' min early' : 'no')
        + fact('Students', s.students_present + ' of ' + s.students_expected)
        + fact('Adults present', s.adults) + fact('Hands raised', s.hands) + fact('Screen shares', s.shares)
        + fact('Recorded', s.recorded == 1 ? 'yes' : 'no') + fact('Chat', s.chat_messages + (s.chat_held > 0 ? ' (' + s.chat_held + ' held)' : ''))
        + fact('Observers', s.observers) + fact('Connection drops', s.quality_drops)
        + fact('Class note', s.note_written == 1 ? 'written' : 'not yet') + '</section>';
      html += '<section class="p-card is-flush"><div class="p-card-head"><h2 class="p-label">Attendance from the call</h2></div><div class="p-rows">'
        + ((g.attendance || []).map(function (a) {
            return '<div class="p-row"><span class="p-row-main"><span class="p-title">' + esc(a.name) + '</span><span class="p-caption">'
              + esc(a.minutes + ' min · ' + (a.role === 'student' ? (a.status || '—').replace('_', ' ') : 'staff')) + '</span></span></div>';
          }).join('') || '<p class="p-body i-pad">Nobody was counted from the call.</p>') + '</div></section>';
      html += '<section class="p-card is-flush"><div class="p-card-head"><h2 class="p-label">Timeline</h2></div><div class="p-rows">'
        + ((g.timeline || []).map(function (e) {
            var d = e.detail || {}, extra = [d.name, d.reason, d.count != null ? d.count + ' rooms' : null, d.held ? 'held' : null].filter(Boolean).join(' · ');
            return '<div class="p-row"><span class="p-row-main"><span class="p-title">' + esc(e.who + ' ' + e.what) + '</span><span class="p-caption p-num">'
              + esc(lagos(String(e.at).replace(' ', 'T') + 'Z') + (extra ? ' · ' + extra : '')) + '</span></span></div>';
          }).join('') || '<p class="p-body i-pad">Nothing recorded yet.</p>') + '</div></section>';
      if ((g.chat || []).length) {
        html += '<section class="p-card is-flush"><div class="p-card-head"><h2 class="p-label">Chat</h2></div><div class="p-rows">'
          + g.chat.map(function (c) {
            return '<div class="p-row"><span class="p-row-main"><span class="p-title">' + esc(c.who) + '</span><span class="p-caption">'
              + esc(c.body == null ? 'Held for the safeguarding officer.' : c.body) + (c.held && c.body != null ? ' — held: ' + esc(c.held) : '') + '</span></span></div>';
          }).join('') + '</div></section>';
      }
      main.innerHTML = html + '</div>'; focusHead();
    }).catch(function (e) { main.innerHTML = back() + '<div class="p-empty"><p>' + esc(errText(e, 'The class record cannot be opened.')) + '</p></div>'; });
  }

  /* ── The family-safe summary (a student or a guardian) ── */
  function renderSummary() {
    var st = qs.get('student');
    MAM_API.request('/api/live/summary?session=' + sid + (st ? '&student=' + encodeURIComponent(st) : '')).then(function (r) {
      var g = r.summary, y = g.you, html = back() + '<h1 class="p-h1" tabindex="-1">' + esc(g.title) + '</h1>'
        + '<p class="p-caption">' + esc(lagos(g.scheduled_at)) + ' · ' + esc(g.minutes) + ' min</p><div class="p-stack"><section class="p-card">';
      html += '<p class="p-body">' + esc(g.held === false ? 'This class did not go ahead online.' : (y ? (y.status === 'absent' ? 'Not in the call for this class.'
        : 'In the call for ' + (y.minutes != null ? y.minutes + ' minutes' : 'the class') + (y.late > 0 ? ', joining ' + y.late + ' min after the start' : '') + '.') : 'No attendance recorded yet.')) + '</p>';
      if (g.covered) html += '<h2 class="p-label p-gap-t">Covered</h2><p class="p-body">' + esc(g.covered) + '</p>';
      if (g.can_now) html += '<h2 class="p-label p-gap-t">What the class can now do</h2><p class="p-body">' + esc(g.can_now) + '</p>';
      if (g.practise) html += '<h2 class="p-label p-gap-t">To practise</h2><p class="p-body">' + esc(g.practise) + '</p>';
      if (!g.covered && !g.practise) html += '<p class="p-caption p-gap-t">The teacher’s note for this class has not been written yet.</p>';
      main.innerHTML = html + '</section></div>'; focusHead();
    }).catch(function (e) { main.innerHTML = back() + '<div class="p-empty"><p>' + esc(errText(e, 'This class summary cannot be opened.')) + '</p></div>'; });
  }

  /* ── Not open yet: say when, and open by itself ── */
  function notOpen(opensAt) {
    main.innerHTML = back() + '<div class="p-empty"><i class="fa-solid fa-clock" aria-hidden="true"></i><p>The class opens at '
      + esc(lagos(opensAt)) + '. This page will let you in then — no need to refresh.</p></div>';
    if (retry) clearTimeout(retry);
    var wait = Math.max(15000, Math.min(60000, new Date(opensAt).getTime() - Date.now()));
    retry = setTimeout(join, wait);
  }

  function join() {
    MAM_API.request('/api/live/join?session=' + sid + (qs.get('observe') ? '&observe=1' : '')).then(function (r) { live = r.live; render(); })
      .catch(function (e) {
        if (e && e.status === 401) { location.href = '/portal/login?next=' + encodeURIComponent(location.pathname + location.search); return; }
        var body = (e && (e.body || e.data)) || {};
        if (e && (e.code === 'not_open_yet' || body.error === 'not_open_yet') && (body.opens_at || e.opens_at)) { notOpen(body.opens_at || e.opens_at); return; }
        if (e && (e.code === 'waiting_for_teacher' || body.error === 'waiting_for_teacher')) {
          main.innerHTML = back() + '<div class="p-empty" role="status"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i><p>'
            + esc(errText(e, 'Your teacher has not joined yet. This page will let you in as soon as they do.')) + '</p></div>';
          if (retry) clearTimeout(retry);
          retry = setTimeout(join, 15000);
          return;
        }
        if (e && (e.code === 'over' || body.error === 'over')) {
          main.innerHTML = back() + '<div class="p-empty"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><p>This class has finished.</p>'
            + '<a class="p-action" href="/portal/live.html?session=' + sid + '&summary=1">See the class summary</a></div>';
          return;
        }
        main.innerHTML = back() + '<div class="p-empty"><i class="fa-solid fa-calendar-xmark" aria-hidden="true"></i><p>' + esc(errText(e, 'This class cannot be opened.')) + '</p></div>';
      });
  }

  if (!sid) { main.innerHTML = back() + '<div class="p-empty"><p>Open a class from your timetable.</p></div>'; return; }
  if (qs.get('record')) renderRecord();
  else if (qs.get('summary')) renderSummary();
  else join();
  window.addEventListener('pagehide', stopBeats);
})();
