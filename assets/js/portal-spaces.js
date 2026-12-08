/* MAM Academy — the community: class spaces, academy spaces, a home feed, a
 * student's "My work", and "tell the safeguarding officer". Shared by the
 * student, instructor and guardian portals.
 *
 *   MAM_SPACES.mount(root, { toast, paint, start, mywork, listExtra })   Home · Spaces · My work · Waiting
 *   MAM_SPACES.concernForm(root, { toast, aboutPost })        a concern, from anywhere
 *
 * The server decides everything about who sees what (api/modules/community/lib/spaces.php): this
 * file draws what it is sent and offers the actions the role allows. It never
 * hides a mark or a held post itself — if a payload carries a score, the viewer
 * was allowed it. There are no private messages anywhere in it, by design.
 *
 * Markup is class-only (no style attributes — this repo bans them) and every
 * write keeps its button busy until the server answers. A file is uploaded the
 * moment it is chosen, dropped or recorded, so its progress is visible and a
 * failure can be retried without choosing it again.
 */
(function () {
  'use strict';

  var REACT = { clap: 'hands-clapping', heart: 'heart', star: 'star' };
  var REASONS = { unkind: 'Unkind or bullying', unsafe: 'Makes me feel unsafe', private_info: 'Shares private details', spam: 'Spam or off topic', other: 'Something else' };
  var MAX_FILES = 4;

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); }
  function api(path, opts) { return window.MAM_API.request(path, opts); }
  function when(ts) {
    if (!ts) return '';
    var d = new Date(String(ts).replace(' ', 'T') + (String(ts).indexOf('Z') < 0 && String(ts).length <= 19 ? 'Z' : ''));
    if (isNaN(d)) return esc(ts);
    var mins = Math.round((Date.now() - d.getTime()) / 60000);
    if (mins < 1) return 'just now';
    if (mins < 60) return mins + ' min ago';
    if (mins < 60 * 24) return Math.round(mins / 60) + ' h ago';
    return d.toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
  }
  function clock(sec) { sec = Math.max(0, Math.round(sec || 0)); return Math.floor(sec / 60) + ':' + ('0' + (sec % 60)).slice(-2); }
  function errText(e, fb) { return (window.P && P.errText) ? P.errText(e, fb) : ((e && e.body && e.body.message) || fb); }
  function staff(role) { return role === 'teacher' || role === 'admin'; }
  function roleWord(role) { return ({ teacher: 'Teacher', admin: 'Admin', student: 'Student', member: 'Member', guardian: 'Reading as a guardian' })[role] || ''; }
  function mb(bytes) { return bytes >= 1048576 ? Math.round(bytes / 1048576) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB'; }

  function busy(btn, on, label) {
    if (!btn) return;
    if (on) { btn.dataset.label = btn.innerHTML; btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-circle-notch p-spin" aria-hidden="true"></i> ' + (label || 'Saving…'); }
    else { btn.disabled = false; if (btn.dataset.label) btn.innerHTML = btn.dataset.label; }
  }

  /* ── Mount ───────────────────────────────────────────────────────── */

  function mount(root, opts) {
    opts = opts || {};
    var st = { root: root, toast: opts.toast || function () {}, paint: opts.paint || function (h) { root.innerHTML = h; },
               mywork: !!opts.mywork, space: null, data: null, view: 'home', anyStaff: false, isAdmin: false,
               uploads: {}, recorder: null, spaces: [],
               /* Optional: a function returning a Promise of HTML that the portal
                  adds under Home and the Spaces list (the guardian's marked work).
                  The caller escapes it; a failure just leaves it out. */
               listExtra: typeof opts.listExtra === 'function' ? opts.listExtra : null };
    root.__sp = st;
    if (!root.__spBound) {
      root.addEventListener('click', onClick); root.addEventListener('submit', onSubmit); root.addEventListener('change', onChange);
      root.addEventListener('input', onInput); root.addEventListener('keydown', onKey);
      root.addEventListener('dragover', onDrag); root.addEventListener('dragleave', onDrag); root.addEventListener('drop', onDrop);
      root.__spBound = true;
    }
    var start = opts.start || 'home';
    if (start === 'mywork' && st.mywork) showWork(st);
    else if (start === 'spaces') showList(st);
    else showHome(st);
    return st;
  }
  function S(root) { return root.__sp; }

  function tabs(st, active) {
    var t = [['home', 'Home'], ['spaces', 'Spaces']];
    if (st.mywork) t.push(['mywork', 'My work']);
    if (st.anyStaff) t.push(['queue', 'Waiting for you']);
    var html = '<div class="p-seg sp-tabs" role="tablist" aria-label="Community">';
    t.forEach(function (x) {
      html += '<button type="button" role="tab" data-sp="tab" data-tab="' + x[0] + '" aria-selected="' + (x[0] === active ? 'true' : 'false') + '">' + x[1] + '</button>';
    });
    return html + '</div>';
  }
  function head(st, active, lead) {
    return '<h1 class="p-h1" tabindex="-1">Community</h1>' + (lead ? '<p class="p-body p-lead">' + lead + '</p>' : '') + tabs(st, active);
  }
  function withExtra(st, view, html) {
    var extra = st.listExtra ? Promise.resolve().then(st.listExtra).catch(function () { return ''; }) : Promise.resolve('');
    return extra.then(function (x) { if (st.view === view) st.paint(html + (x || '')); });
  }
  function learnRoles(st, list) {
    st.spaces = list || [];
    st.anyStaff = st.spaces.some(function (s) { return staff(s.role); });
    st.isAdmin = st.spaces.some(function (s) { return s.role === 'admin'; });
  }

  /* ── Home: the newest across every space ─────────────────────────── */

  function showHome(st) {
    st.view = 'home'; st.space = null;
    api('/api/spaces?home=1').then(function (d) {
      learnRoles(st, d.spaces);
      var html = head(st, 'home', 'What is new in your classes and across the academy. Everything here is seen by staff, and there are no private messages.')
        + '<div class="p-stack">';
      var unread = st.spaces.filter(function (s) { return s.unread > 0 && s.status === 'open'; });
      if (unread.length) {
        html += '<div class="sp-strip" role="list" aria-label="Spaces with something new">';
        unread.forEach(function (s) {
          html += '<button type="button" role="listitem" class="p-chip is-accent" data-sp="open" data-id="' + s.id + '">' + esc(s.title) + ' · ' + s.unread + ' new</button>';
        });
        html += '</div>';
      }
      var posts = (d.feed && d.feed.posts) || [];
      if (!posts.length) {
        html += '<div class="p-empty"><i class="fa-regular fa-comments" aria-hidden="true"></i><p>'
          + (st.spaces.length ? 'Nothing has been posted yet. Open a space and say hello, or share something you are practising.'
                              : 'You are not in any spaces yet. Your class\'s space appears here once you are in a class.')
          + '</p>' + (st.spaces.length ? '<button type="button" class="p-ghost" data-sp="tab" data-tab="spaces">See your spaces</button>' : '') + '</div>';
      }
      posts.forEach(function (p) { html += drawPost(p, p.space ? p.space.role : 'student', { home: true }); });
      if (d.feed && d.feed.more) html += '<button type="button" class="p-ghost" data-sp="home-more" data-before="' + d.feed.next + '">Older posts</button>';
      return withExtra(st, 'home', html + '</div>');
    }).catch(function (e) { st.paint(head(st, 'home') + emptyErr(errText(e, 'Could not load the community.'), 'home')); });
  }

  /* ── Spaces ──────────────────────────────────────────────────────── */

  function showList(st) {
    st.view = 'list'; st.space = null;
    api('/api/spaces').then(function (d) {
      var list = d.spaces || [];
      learnRoles(st, list);
      var html = head(st, 'spaces', 'Your class spaces, and the spaces the whole academy shares.') + '<div class="p-stack">';
      if (!list.length) html += '<div class="p-empty"><i class="fa-solid fa-people-group" aria-hidden="true"></i><p>No spaces yet. Your class\'s space appears here by itself once you are in a class.</p></div>';
      var groups = [['academy', 'Across the academy'], ['class', 'Your classes']];
      groups.forEach(function (g) {
        var rows = list.filter(function (s) { return g[0] === 'academy' ? s.visibility === 'academy' : s.visibility !== 'academy'; });
        if (!rows.length) return;
        html += '<h2 class="p-label">' + g[1] + '</h2>';
        rows.forEach(function (s) { html += drawSpaceCard(s); });
      });
      if (st.isAdmin) {
        html += '<details class="p-card is-quiet sp-new"><summary class="p-title">Open an academy space</summary>'
          + '<form class="p-form" data-sp-form="create-academy"><label class="p-field"><span class="p-label">Name</span><input name="title" maxlength="160" required></label>'
          + '<label class="p-field"><span class="p-label">What it is for</span><input name="about" maxlength="1000"></label>'
          + '<label class="p-field"><span class="p-label">Who starts threads</span><select name="who_posts"><option value="everyone">Everybody</option><option value="staff">Staff only (everybody may reply)</option></select></label>'
          + '<p class="p-caption">Every student and instructor is in an academy space. Videos and photos are checked before everybody sees them, and only admins decide what is held.</p>'
          + '<button class="p-primary" type="submit">Open it</button></form>'
          + '<button type="button" class="p-ghost" data-sp="starters">Open the starter spaces (notice board, practice room, show and tell)</button></details>';
      }
      if (st.anyStaff) {
        html += '<details class="p-card is-quiet sp-new"><summary class="p-title">Open a private space</summary>'
          + '<form class="p-form" data-sp-form="create"><label class="p-field"><span class="p-label">Name</span>'
          + '<input name="title" maxlength="160" required></label>'
          + '<p class="p-caption">A private space has only the people you add. Your classes\' own spaces appear above by themselves.</p>'
          + '<button class="p-primary" type="submit">Open it</button></form></details>';
      }
      return withExtra(st, 'list', html + '</div>');
    }).catch(function (e) { st.paint(head(st, 'spaces') + emptyErr(errText(e, 'Could not load your spaces.'), 'spaces')); });
  }

  function drawSpaceCard(s) {
    return '<button type="button" class="p-card sp-space" data-sp="open" data-id="' + s.id + '">'
      + '<span class="sp-space-head"><span class="p-title">' + esc(s.title) + '</span>'
      + (s.visibility === 'private' ? '<span class="p-chip"><i class="fa-solid fa-lock" aria-hidden="true"></i> Private</span>' : '')
      + (s.visibility === 'academy' ? '<span class="p-chip"><i class="fa-solid fa-building-columns" aria-hidden="true"></i> Whole academy</span>' : '')
      + (s.status === 'archived' ? '<span class="p-chip">Archived</span>' : '')
      + (s.unread ? '<span class="p-chip is-accent">' + s.unread + ' new</span>' : '') + '</span>'
      + (s.about ? '<span class="p-caption">' + esc(s.about) + '</span>' : '')
      + '<span class="p-caption">' + esc(roleWord(s.role)) + ' · ' + s.members + ' people'
      + (s.tasks && s.tasks.length ? ' · ' + s.tasks.length + ' open task' + (s.tasks.length > 1 ? 's' : '') : '') + '</span>'
      + (s.held ? '<span class="p-chip is-warn">' + s.held + ' waiting for a decision</span>' : '')
      + (s.to_mark ? '<span class="p-chip">' + s.to_mark + ' to mark</span>' : '')
      + '</button>';
  }

  function emptyErr(msg, tab) {
    return '<div class="p-empty"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><p>' + esc(msg) + '</p>'
      + '<button type="button" class="p-ghost" data-sp="tab" data-tab="' + (tab || 'home') + '">Try again</button></div>';
  }

  function showSpace(st, id) {
    st.view = 'space';
    api('/api/spaces?id=' + id).then(function (d) { st.space = id; st.data = d; drawSpace(st); })
      .catch(function (e) { st.paint(back() + emptyErr(errText(e, 'Could not open this space.'), 'spaces')); });
  }

  function back() { return '<button type="button" class="p-back" data-sp="tab" data-tab="spaces"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i> All spaces</button>'; }

  function drawSpace(st) {
    var d = st.data, s = d.space, role = s.role, isStaff = staff(role);
    var html = back() + '<h1 class="p-h1" tabindex="-1">' + esc(s.title) + '</h1>'
      + '<p class="p-body p-lead">' + (s.about ? esc(s.about) + ' · ' : '') + esc(roleWord(role))
      + (s.visibility === 'private' ? ' · private space' : s.visibility === 'academy' ? ' · the whole academy' : ' · everyone in the class') + '</p><div class="p-stack">';
    if (d.needs_consent) {
      html += '<div class="p-notice"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Your videos and photos go to '
        + (s.visibility === 'academy' ? 'the academy\'s staff' : 'your teacher') + ' only, until your family agrees to class videos in the parent portal. Your work still counts.</span></div>';
    }
    if (s.visibility !== 'academy' || (d.tasks || []).length || isStaff) html += drawTasks(st, d.tasks || [], role);
    if (d.can_post && s.may_start) html += drawComposer(st, d.tasks || [], role, s);
    else if (d.can_post) html += '<p class="p-notice"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Staff start the threads here. You can reply under any of them.</span></p>';
    html += '<h2 class="p-label sp-feedhead">' + (s.visibility === 'academy' ? 'Posts' : 'The class feed') + '</h2>';
    var posts = (d.feed && d.feed.posts) || [];
    if (!posts.length) html += '<div class="p-empty"><i class="fa-regular fa-comments" aria-hidden="true"></i><p>'
      + (s.may_start && d.can_post ? 'Nothing here yet. Be the first to post.' : 'Nothing here yet.') + '</p></div>';
    posts.forEach(function (p) { html += drawPost(p, role, { seen: d.seen_up_to || 0 }); });
    if (d.feed && d.feed.more) html += '<button type="button" class="p-ghost" data-sp="more" data-before="' + d.feed.next + '">Older posts</button>';
    html += drawPeople(d.members || [], role, d.member_count, s);
    if (isStaff) html += drawSettings(s);
    html += '<button type="button" class="p-link sp-tell" data-sp="concern"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Worried about something? Tell the safeguarding officer</button>';
    st.paint(html + '</div>');
  }

  function drawTasks(st, tasks, role) {
    var isStaff = staff(role);
    var html = '<section class="p-card"><h2 class="p-title">Tasks</h2>';
    if (!tasks.length) html += '<p class="p-caption">' + (isStaff ? 'No tasks yet. Set one below.' : 'No tasks yet.') + '</p>';
    tasks.forEach(function (t) {
      html += '<div class="sp-task' + (t.status !== 'open' ? ' is-closed' : '') + '"><div class="p-row-main"><span class="p-title">' + esc(t.title) + '</span>'
        + '<span class="p-caption">' + (t.wants === 'video' ? 'A video' : t.wants === 'audio' ? 'A recording' : 'Any file') + ' · ' + t.points + ' points'
        + (t.due_at ? ' · due ' + esc(String(t.due_at).slice(0, 10)) : '') + (t.share === 'teacher' ? ' · seen by the teacher only' : '')
        + (t.status !== 'open' ? ' · closed' : '') + '</span>'
        + (t.brief ? '<span class="p-body">' + esc(t.brief) + '</span>' : '') + '</div>';
      if (role === 'student') {
        if (t.mine) html += '<span class="p-chip' + (t.mine.reviewed ? ' is-good' : '') + '">' + (t.mine.reviewed ? 'Marked · ' + t.mine.score + '/' + t.mine.max : (t.mine.status === 'held' ? 'Handed in · waiting for a check' : 'Handed in')) + '</span>';
        else if (t.status === 'open') html += '<span class="p-chip' + (t.overdue ? ' is-warn' : '') + '">' + (t.overdue ? 'Overdue' : 'To do') + '</span>';
      } else if (isStaff) {
        html += '<span class="p-caption">' + t.handed_in + ' handed in' + (t.to_mark ? ' · ' + t.to_mark + ' to mark' : '') + '</span>'
          + '<button type="button" class="p-link" data-sp="task-feed" data-task="' + t.id + '">See the work</button>'
          + (t.status === 'open' ? ' <button type="button" class="p-link" data-sp="task-close" data-task="' + t.id + '">Close it</button>' : '');
      }
      html += '</div>';
    });
    if (isStaff) {
      html += '<details class="sp-newtask"><summary class="p-link">Set a task</summary><form class="p-form" data-sp-form="task">'
        + '<label class="p-field"><span class="p-label">What to do</span><input name="title" maxlength="160" required></label>'
        + '<label class="p-field"><span class="p-label">Instructions</span><textarea name="brief" rows="3" maxlength="2000"></textarea></label>'
        + '<div class="p-grid2"><label class="p-field"><span class="p-label">They hand in</span><select name="wants"><option value="video">A video</option><option value="audio">A recording</option><option value="any">Any file</option></select></label>'
        + '<label class="p-field"><span class="p-label">Points</span><input name="points" type="number" min="1" max="100" value="10"></label></div>'
        + '<div class="p-grid2"><label class="p-field"><span class="p-label">Due</span><input name="due_at" type="date"></label>'
        + '<label class="p-field"><span class="p-label">Who sees the work</span><select name="share"><option value="class">The class</option><option value="teacher">Only teachers</option></select></label></div>'
        + '<button class="p-primary" type="submit">Set it</button></form></details>';
    }
    return html + '</section>';
  }

  /* ── Files: pick, drop, record; upload at once; retry ─────────────── */

  function filesBlock(key, label) {
    return '<div class="sp-drop" data-drop="' + key + '">'
      + '<p class="p-caption"><i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i> ' + esc(label) + '</p>'
      + '<div class="sp-filebtns"><label class="p-ghost sp-pick"><input type="file" class="p-sr" data-files="' + key + '" multiple accept="video/*,audio/*,image/*,application/pdf"> Choose files</label>'
      + (canRecord() ? ' <button type="button" class="p-ghost" data-sp="rec-open" data-rec="audio" data-key="' + key + '"><i class="fa-solid fa-microphone" aria-hidden="true"></i> Record sound</button>'
                     + ' <button type="button" class="p-ghost" data-sp="rec-open" data-rec="video" data-key="' + key + '"><i class="fa-solid fa-video" aria-hidden="true"></i> Record video</button>' : '')
      + '</div><div class="sp-rec" data-recbox="' + key + '" hidden></div>'
      + '<ul class="sp-files" data-filelist="' + key + '" aria-live="polite"></ul></div>';
  }

  function list(st, key) { return st.uploads[key] || (st.uploads[key] = []); }

  function addFiles(st, key, files) {
    var l = list(st, key);
    Array.prototype.forEach.call(files, function (f) {
      if (l.filter(function (u) { return u.state !== 'removed'; }).length >= MAX_FILES) { st.toast('Up to ' + MAX_FILES + ' files at a time.', 'bad'); return; }
      var u = { n: l.length, file: f, name: f.name || 'file', state: 'queued', pct: 0, stage: '', media: null, error: '' };
      l.push(u); startUpload(st, key, u);
    });
    drawFiles(st, key);
  }

  function startUpload(st, key, u) {
    var words = { prepare: 'Getting it ready', compress: 'Making it smaller', upload: 'Sending', check: 'Checking it arrived' };
    u.state = 'uploading'; u.error = ''; u.pct = 0;
    drawFiles(st, key);
    MAM_MEDIA.upload(u.file, { purpose: 'community', onProgress: function (f, stage) { u.pct = Math.round(f * 100); u.stage = words[stage] || ''; drawFiles(st, key); } })
      .then(function (m) { u.state = 'done'; u.media = m; drawFiles(st, key); if (u.after) u.after(m); })
      .catch(function (e) { u.state = 'failed'; u.error = (e && e.message) || 'It did not send.'; drawFiles(st, key); });
  }

  function drawFiles(st, key) {
    var ul = st.root.querySelector('[data-filelist="' + key + '"]'); if (!ul) return;
    var html = '';
    list(st, key).forEach(function (u) {
      if (u.state === 'removed') return;
      html += '<li class="sp-file is-' + u.state + '"><span class="p-title">' + esc(u.name) + '</span> <span class="p-caption">' + mb(u.file.size) + '</span>';
      if (u.state === 'uploading') html += '<progress max="100" value="' + u.pct + '" aria-label="' + esc(u.name) + '"></progress><span class="p-caption">' + esc(u.stage) + (u.pct ? ' ' + u.pct + '%' : '') + '…</span>';
      if (u.state === 'done') html += ' <span class="p-chip is-good">Ready</span>';
      if (u.state === 'failed') html += ' <span class="p-chip is-bad">' + esc(u.error) + '</span> <button type="button" class="p-link" data-sp="file-retry" data-key="' + key + '" data-n="' + u.n + '">Try again</button>';
      html += ' <button type="button" class="p-link" data-sp="file-remove" data-key="' + key + '" data-n="' + u.n + '">Remove</button></li>';
    });
    ul.innerHTML = html;
  }

  function readyIds(st, key) {
    var l = list(st, key).filter(function (u) { return u.state !== 'removed'; });
    if (l.some(function (u) { return u.state === 'uploading' || u.state === 'queued'; })) return { wait: true };
    if (l.some(function (u) { return u.state === 'failed'; })) return { failed: true };
    return { ids: l.map(function (u) { return u.media.id; }) };
  }

  function canRecord() { return !!(window.MediaRecorder && navigator.mediaDevices && navigator.mediaDevices.getUserMedia); }

  function pickType(video) {
    var c = video ? ['video/mp4', 'video/webm;codecs=vp9,opus', 'video/webm;codecs=vp8,opus', 'video/webm'] : ['audio/mp4', 'audio/webm;codecs=opus', 'audio/webm'];
    for (var i = 0; i < c.length; i++) if (MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(c[i])) return c[i];
    return '';
  }

  /* Music mode: no echo cancellation, noise suppression or gain control, so a
     violin's quiet passage is not "cleaned" away. */
  function openRecorder(st, key, kind) {
    var box = st.root.querySelector('[data-recbox="' + key + '"]'); if (!box) return;
    if (st.recorder) stopStream(st);
    var video = kind === 'video';
    var cons = { audio: (window.MAM_MEDIA && MAM_MEDIA.recordingConstraints && MAM_MEDIA.recordingConstraints.audio) || true,
                 video: video ? { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 720 } } : false };
    box.hidden = false;
    box.innerHTML = '<p class="p-caption" role="status">Asking to use your ' + (video ? 'camera and microphone' : 'microphone') + '…</p>';
    navigator.mediaDevices.getUserMedia(cons).then(function (stream) {
      st.recorder = { stream: stream, key: key, video: video, chunks: [], rec: null, started: 0, timer: null };
      box.innerHTML = (video ? '<video class="sp-media" autoplay muted playsinline data-recpreview></video>' : '<p class="p-body"><i class="fa-solid fa-microphone" aria-hidden="true"></i> Microphone ready.</p>')
        + '<p class="p-caption sp-rectime" role="timer" aria-live="off">0:00</p>'
        + '<div class="sp-acts"><button type="button" class="p-primary" data-sp="rec-start">Start recording</button>'
        + ' <button type="button" class="p-ghost" data-sp="rec-cancel">Cancel</button></div>';
      var pv = box.querySelector('[data-recpreview]'); if (pv) pv.srcObject = stream;
    }).catch(function () {
      box.innerHTML = '<p class="p-notice is-warn"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>We could not use your '
        + (video ? 'camera' : 'microphone') + '. Check the browser\'s permission for this site, or record on your phone and choose the file instead.</span></p>'
        + '<button type="button" class="p-ghost" data-sp="rec-cancel">Close</button>';
    });
  }

  function startRec(st) {
    var r = st.recorder; if (!r) return;
    var type = pickType(r.video);
    try { r.rec = type ? new MediaRecorder(r.stream, { mimeType: type }) : new MediaRecorder(r.stream); }
    catch (e) { st.toast('This browser cannot record here. Record on your phone and choose the file instead.', 'bad'); return; }
    r.chunks = [];
    r.rec.ondataavailable = function (ev) { if (ev.data && ev.data.size) r.chunks.push(ev.data); };
    r.rec.onstop = function () {
      var mime = (r.rec.mimeType || type || (r.video ? 'video/webm' : 'audio/webm')).split(';')[0];
      var ext = mime.indexOf('mp4') >= 0 ? (r.video ? 'mp4' : 'm4a') : (r.video ? 'webm' : 'weba');
      var file = new File(r.chunks, 'recording-' + new Date().toISOString().slice(0, 16).replace(/[:T]/g, '-') + '.' + ext, { type: mime });
      var key = r.key;
      stopStream(st);
      addFiles(st, key, [file]);
    };
    r.rec.start(1000); r.started = Date.now();
    var box = st.root.querySelector('[data-recbox="' + r.key + '"]');
    var t = box && box.querySelector('.sp-rectime');
    r.timer = setInterval(function () { if (t) t.textContent = '● ' + clock((Date.now() - r.started) / 1000); }, 500);
    var acts = box && box.querySelector('.sp-acts');
    if (acts) acts.innerHTML = '<button type="button" class="p-primary" data-sp="rec-stop">Stop and use it</button> <button type="button" class="p-ghost" data-sp="rec-cancel">Throw it away</button>';
  }

  function stopStream(st) {
    var r = st.recorder; if (!r) return;
    if (r.timer) clearInterval(r.timer);
    try { r.stream.getTracks().forEach(function (tr) { tr.stop(); }); } catch (e) {}
    var box = st.root.querySelector('[data-recbox="' + r.key + '"]'); if (box) { box.hidden = true; box.innerHTML = ''; }
    st.recorder = null;
  }

  /* ── Composer ────────────────────────────────────────────────────── */

  function drawComposer(st, tasks, role, s) {
    var open = tasks.filter(function (t) { return t.status === 'open'; });
    st.uploads.post = [];
    var html = '<section class="p-card"><h2 class="p-title">' + (role === 'student' && open.length ? 'Post or hand in' : 'Post') + '</h2>'
      + '<form class="p-form" data-sp-form="post">';
    if (role === 'student' && open.length) {
      html += '<label class="p-field"><span class="p-label">This is</span><select name="task_id"><option value="">A post for everybody here</option>';
      open.forEach(function (t) { html += '<option value="' + t.id + '">Work for: ' + esc(t.title) + '</option>'; });
      html += '</select></label>';
    }
    if (staff(role)) html += '<label class="p-check"><input type="checkbox" name="notice" value="1"> <span>A notice (everybody is told)</span></label>';
    html += '<label class="p-field sp-mentionable"><span class="p-label">Say something</span><textarea name="body" rows="3" maxlength="2000" data-mention></textarea>'
      + '<span class="p-caption">Type @ and a name to mention somebody in this space.</span></label>'
      + filesBlock('post', 'Add up to ' + MAX_FILES + ' videos, recordings, photos or PDFs — drop them here, choose them, or record one now.')
      + '<p class="p-caption">Videos are made smaller on your device before they are sent. Keep the phone still and close enough to hear.</p>'
      + '<button class="p-primary" type="submit">Send</button></form></section>';
    return html;
  }

  /* ── Posts ───────────────────────────────────────────────────────── */

  function drawMedia(m, pid) {
    if (!m) return '';
    if (m.kind === 'video') return '<video class="sp-media" controls playsinline preload="metadata" src="' + esc(m.url) + '" data-post-video="' + pid + '"></video>';
    if (m.kind === 'audio') return '<audio class="sp-audio" controls preload="metadata" src="' + esc(m.url) + '"></audio>';
    if (m.kind === 'image') return '<img class="sp-media" alt="" loading="lazy" src="' + esc(m.url) + '">';
    return '<a class="p-link" href="' + esc(m.url) + '" target="_blank" rel="noopener"><i class="fa-regular fa-file-pdf" aria-hidden="true"></i> Open the file</a>';
  }

  function drawComment(c, p, role) {
    var isStaff = staff(role), canTalk = role !== 'guardian' && p.status === 'visible';
    return '<div class="sp-comment' + (c.parent_id ? ' sp-reply' : '') + (c.status !== 'visible' ? ' is-held' : '') + '" data-comment="' + c.id + '">'
      + '<span class="p-title">' + esc(c.author) + (c.author_is_staff ? ' <span class="p-chip">Staff</span>' : c.author_is_family ? ' <span class="p-chip">Family</span>' : '') + '</span> '
      + (c.at_sec !== null && c.at_sec !== undefined ? '<button type="button" class="p-link" data-sp="seek" data-at="' + c.at_sec + '">at ' + clock(c.at_sec) + '</button> ' : '')
      + '<span class="p-body sp-cbody">' + esc(c.body) + '</span>'
      + (c.edited_at ? ' <span class="p-caption">(edited)</span>' : '')
      + (c.status === 'held' ? ' <span class="p-chip is-warn">Waiting for a decision' + (c.hold_reason ? ' · ' + esc(c.hold_reason) : '') + '</span>' : '')
      + (c.status === 'removed' ? ' <span class="p-chip">Taken down</span>' : '')
      + '<span class="sp-cacts">'
      + (canTalk && c.status === 'visible' ? '<button type="button" class="p-link" data-sp="reply" data-parent="' + (c.parent_id || c.id) + '" data-name="' + esc(c.author) + '">Reply</button>' : '')
      + (c.mine && c.status !== 'removed' ? ' <button type="button" class="p-link" data-sp="c-edit">Edit</button> <button type="button" class="p-link" data-sp="c-remove">Delete</button>' : '')
      + (isStaff && !c.mine && c.status !== 'removed' ? ' <button type="button" class="p-link" data-sp="c-remove">Take down</button>' : '')
      + (isStaff && c.status === 'held' && !c.mine ? ' <button type="button" class="p-link" data-sp="moderate" data-type="comment" data-id="' + c.id + '" data-decision="approve">Let it through</button>' : '')
      + (!c.mine && !isStaff && c.status === 'visible' ? ' <button type="button" class="p-link sp-report" data-sp="report-open" data-type="comment" data-id="' + c.id + '">Report</button>' : '')
      + '</span></div>';
  }

  function drawPost(p, role, ctx) {
    ctx = ctx || {};
    var isStaff = staff(role), spaceId = p.space ? p.space.id : 0;
    var html = '<article class="p-card sp-post' + (p.status !== 'visible' ? ' is-held' : '') + (p.pinned ? ' is-pinned' : '') + '" data-post="' + p.id + '"'
      + (spaceId ? ' data-space="' + spaceId + '"' : '') + ' data-role="' + esc(role) + '">';
    if (ctx.home && p.space) html += '<button type="button" class="p-link sp-from" data-sp="open" data-id="' + p.space.id + '"><i class="fa-solid fa-'
      + (p.space.visibility === 'academy' ? 'building-columns' : 'people-group') + '" aria-hidden="true"></i> ' + esc(p.space.title) + '</button>';
    html += '<header class="sp-post-head"><span class="p-title">' + esc(p.author) + (p.author_is_staff ? ' <span class="p-chip">Staff</span>' : '') + '</span>'
      + '<span class="p-caption">' + when(p.created_at) + (p.edited_at && p.kind !== 'submission' ? ' · edited' : '') + (p.kind === 'notice' ? ' · notice' : '')
      + (ctx.seen && p.id > ctx.seen && !p.mine ? ' <span class="p-chip is-accent">New</span>' : '') + '</span></header>';
    if (p.pinned) html += '<p class="p-caption"><i class="fa-solid fa-thumbtack" aria-hidden="true"></i> Pinned</p>';
    if (p.task_title) html += '<p class="p-caption">Work for: ' + esc(p.task_title) + '</p>';
    if (p.status === 'held') html += '<p class="p-chip is-warn">' + (p.hold_reason === 'review' ? 'Waiting to be checked' : 'Waiting for a decision' + (p.hold_reason ? ' · ' + esc(p.hold_reason) : '')) + '</p>';
    if (p.status === 'removed') html += '<p class="p-chip">Taken down' + (p.hold_reason ? ' · ' + esc(p.hold_reason) : '') + '</p>';
    if (p.audience === 'teacher') html += '<p class="p-chip"><i class="fa-solid fa-eye-slash" aria-hidden="true"></i> Only staff' + (role === 'student' ? ' and you' : role === 'guardian' ? ' and your family' : '') + ' see this</p>';
    html += '<div class="sp-bodywrap">' + (p.body ? '<p class="p-body sp-body">' + esc(p.body) + '</p>' : '') + '</div>';
    var files = (p.attachments && p.attachments.length) ? p.attachments : (p.media ? [p.media] : []);
    if (files.length) { html += '<div class="sp-attach' + (files.length > 1 ? ' is-many' : '') + '">'; files.forEach(function (m) { html += drawMedia(m, p.id); }); html += '</div>'; }
    if (p.score !== null && p.score !== undefined) {
      html += '<div class="p-notice is-good sp-mark"><span><strong>' + p.score + ' / ' + p.max_score + '</strong>' + (p.feedback ? ' — ' + esc(p.feedback) : '') + '</span></div>';
      // The teacher's spoken reply travels with the written one, to the same people.
      if (p.feedback_voice) html += '<p class="p-caption">' + (staff(role) ? 'Spoken reply' : 'Your teacher\'s spoken reply') + '</p>' + drawMedia(p.feedback_voice, p.id);
    } else if (p.reviewed) {
      html += '<p class="p-caption">Reviewed by the teacher.</p>';
    }
    if (p.status === 'visible') {
      html += '<div class="sp-react">';
      Object.keys(REACT).forEach(function (k) {
        var r = (p.reactions || {})[k] || { n: 0, mine: false };
        html += '<button type="button" class="p-chip' + (r.mine ? ' is-on' : '') + '" data-sp="react" data-kind="' + k + '" data-on="' + (r.mine ? 0 : 1) + '"'
          + (role === 'guardian' ? ' disabled' : '') + ' aria-pressed="' + (r.mine ? 'true' : 'false') + '" aria-label="' + k + ' (' + r.n + ')">'
          + '<i class="fa-solid fa-' + REACT[k] + '" aria-hidden="true"></i> ' + (r.n || '') + '</button>';
      });
      html += '</div>';
    }
    // One level of replies: each top-level comment, then the replies under it.
    var cs = p.comments || [], tops = cs.filter(function (c) { return !c.parent_id || !cs.some(function (x) { return x.id === c.parent_id; }); });
    tops.forEach(function (c) {
      html += drawComment(c, p, role);
      cs.filter(function (r) { return r.parent_id === c.id; }).forEach(function (r) { html += drawComment(r, p, role); });
    });
    /* A family writes on their own child's handed-in work. It always goes to
       the teacher first (spaces.php, mam_space_family_comment). */
    if (role === 'guardian' && p.kind === 'submission' && p.status !== 'removed') {
      html += '<form class="sp-commentform" data-sp-form="family-comment"><label class="p-sr" for="fc' + p.id + '">A note for the teacher</label>'
        + '<input id="fc' + p.id + '" name="body" maxlength="800" placeholder="A note for the teacher about this piece" autocomplete="off">'
        + '<button class="p-ghost" type="submit">Send</button></form>'
        + '<p class="p-caption">The teacher reads it before anyone else does.</p>';
    }
    if (p.status === 'visible' && role !== 'guardian') {
      html += '<form class="sp-commentform" data-sp-form="comment"><label class="p-sr" for="c' + p.id + '">Comment</label>'
        + '<input id="c' + p.id + '" name="body" maxlength="800" placeholder="Say something kind and useful" data-mention autocomplete="off">'
        + (files.some(function (m) { return m.kind === 'video' || m.kind === 'audio'; }) ? '<label class="p-check"><input type="checkbox" name="at" value="1"> <span>At this moment in the recording</span></label>' : '')
        + '<button class="p-ghost" type="submit">Comment</button></form>';
    }
    var acts = [];
    if (isStaff && p.status === 'held' && !p.mine) {
      acts.push('<button type="button" class="p-primary" data-sp="moderate" data-type="post" data-id="' + p.id + '" data-decision="approve">Let everybody see it</button>');
      acts.push('<button type="button" class="p-ghost" data-sp="moderate" data-type="post" data-id="' + p.id + '" data-decision="remove">Take it down</button>');
    }
    if (isStaff && p.kind === 'submission' && p.status !== 'removed') {
      html += '<details class="sp-review"' + (p.reviewed ? '' : ' open') + '><summary class="p-link">' + (p.reviewed ? 'Change the mark' : 'Mark this work') + '</summary>'
        + '<form class="p-form" data-sp-form="review"><div class="p-grid2"><label class="p-field"><span class="p-label">Mark out of ' + (p.max_score || 10) + '</span>'
        + '<input name="score" type="number" min="0" max="' + (p.max_score || 10) + '" required value="' + (p.score != null ? p.score : '') + '"></label></div>'
        + '<label class="p-field"><span class="p-label">What to keep and what to work on</span><textarea name="feedback" rows="3" required>' + esc(p.feedback || '') + '</textarea></label>'
        + '<label class="p-field"><span class="p-label">Say it instead (optional)</span><input name="voice" type="file" accept="audio/*" capture></label>'
        + '<p class="p-caption">A short recording goes with your words, to the same people. Written words are still needed.</p>'
        + '<p class="p-caption">Only the student, their family and teachers see the mark. The class sees that it was reviewed. To comment on one moment, pause the video there and tick "At this moment" below.</p>'
        + '<button class="p-primary" type="submit">Save the mark</button></form></details>';
    }
    if (isStaff && p.status === 'visible' && p.audience === 'class') acts.push('<button type="button" class="p-link" data-sp="pin" data-on="' + (p.pinned ? 0 : 1) + '">' + (p.pinned ? 'Unpin' : 'Pin to the top') + '</button>');
    if (p.can_edit) acts.push('<button type="button" class="p-link" data-sp="edit">Edit</button>');
    if ((p.mine || isStaff) && p.status !== 'removed') acts.push('<button type="button" class="p-link" data-sp="remove">' + (p.mine ? 'Delete' : 'Take down') + '</button>');
    if (!p.mine && !isStaff && p.status === 'visible') acts.push('<button type="button" class="p-link sp-report" data-sp="report-open" data-type="post" data-id="' + p.id + '">Report</button>');
    if (acts.length) html += '<div class="sp-acts">' + acts.join(' ') + '</div>';
    return html + '</article>';
  }

  function drawPeople(members, role, count, s) {
    if (s.visibility === 'academy') {
      return '<section class="p-card is-quiet"><h2 class="p-title">People</h2><p class="p-caption">' + (count || 0)
        + ' students and staff are in this space. Names only — nobody\'s contact details are shown anywhere in the community.</p></section>';
    }
    var html = '<details class="p-card is-quiet"><summary class="p-title">People (' + members.length + ')</summary><ul class="sp-people">';
    members.forEach(function (m) {
      html += '<li><span>' + esc(m.name) + '</span> <span class="p-caption">' + (m.role === 'teacher' ? 'Teacher' : 'Student') + '</span>'
        + (staff(role) && m.role === 'student' ? ' <button type="button" class="p-link" data-sp="member-remove" data-user="' + m.id + '">Remove</button>' : '') + '</li>';
    });
    html += '</ul><p class="p-caption">Names only — nobody\'s contact details are shown here.</p>';
    if (staff(role)) {
      html += '<form class="p-form" data-sp-form="members"><label class="p-field"><span class="p-label">Add students by account number</span>'
        + '<input name="ids" placeholder="e.g. 112, 118" inputmode="numeric"></label>'
        + '<p class="p-caption">You can add only students you teach.</p><button class="p-ghost" type="submit">Add</button></form>';
    }
    return html + '</details>';
  }

  function drawSettings(s) {
    return '<details class="p-card is-quiet"><summary class="p-title">Space settings</summary><form class="p-form" data-sp-form="settings">'
      + '<label class="p-field"><span class="p-label">Name</span><input name="title" maxlength="160" value="' + esc(s.title) + '"></label>'
      + '<label class="p-field"><span class="p-label">About</span><input name="about" maxlength="1000" value="' + esc(s.about) + '"></label>'
      + (s.cohort_id ? '<label class="p-field"><span class="p-label">Who is in it</span><select name="visibility"><option value="class"' + (s.visibility === 'class' ? ' selected' : '') + '>Everyone in the class</option><option value="private"' + (s.visibility === 'private' ? ' selected' : '') + '>Only people I add</option></select></label>' : '')
      + '<label class="p-field"><span class="p-label">Who starts threads</span><select name="who_posts"><option value="everyone"' + (s.who_posts !== 'staff' ? ' selected' : '') + '>Everybody</option><option value="staff"' + (s.who_posts === 'staff' ? ' selected' : '') + '>Staff only (everybody may reply)</option></select></label>'
      + '<label class="p-check"><input type="checkbox" name="review_media" value="1"' + (s.review_media ? ' checked' : '') + '> <span>Check students\' videos and photos before everybody sees them</span></label>'
      + '<label class="p-check"><input type="checkbox" name="students_comment" value="1"' + (s.students_comment ? ' checked' : '') + '> <span>Students may comment</span></label>'
      + '<label class="p-check"><input type="checkbox" name="archived" value="1"' + (s.status === 'archived' ? ' checked' : '') + '> <span>Archived (read-only)</span></label>'
      + '<button class="p-primary" type="submit">Save</button></form></details>';
  }

  /* ── Waiting for you (staff) ─────────────────────────────────────── */

  function showQueue(st) {
    st.view = 'queue'; st.space = null;
    api('/api/spaces?queue=1').then(function (d) {
      var q = d.queue || {}, html = head(st, 'queue') + '<div class="p-stack">';
      html += '<h2 class="p-label">Held for a decision</h2>';
      if (!(q.held || []).length) html += '<p class="p-caption">Nothing is held.</p>';
      (q.held || []).forEach(function (h) {
        html += '<article class="p-card sp-post is-held"><header class="sp-post-head"><span class="p-title">' + esc(h.author || 'Somebody') + '</span>'
          + '<span class="p-caption">' + esc(h.space_title) + ' · ' + when(h.created_at) + '</span></header>'
          + '<p class="p-chip is-warn">' + (h.hold_reason === 'review' ? 'A video or photo to check' : esc(h.hold_reason || 'Held')) + '</p>'
          + (h.body ? '<p class="p-body sp-body">' + esc(h.body) + '</p>' : '') + drawMedia(h.media, h.id)
          + (h.own ? '<p class="p-caption">This is yours, so an admin decides it.</p>'
             : '<div class="sp-acts"><button type="button" class="p-primary" data-sp="moderate" data-type="' + h.type + '" data-id="' + h.id + '" data-decision="approve">Let it through</button>'
             + ' <button type="button" class="p-ghost" data-sp="moderate" data-type="' + h.type + '" data-id="' + h.id + '" data-decision="remove">Take it down</button></div>')
          + '</article>';
      });
      html += '<h2 class="p-label">Reported</h2>';
      if (!(q.reports || []).length) html += '<p class="p-caption">Nothing is reported.</p>';
      (q.reports || []).forEach(function (r) {
        var type = r.comment_id ? 'comment' : 'post', id = r.comment_id || r.post_id;
        html += '<article class="p-card sp-post"><header class="sp-post-head"><span class="p-title">' + esc(REASONS[r.reason] || r.reason) + '</span>'
          + '<span class="p-caption">' + esc(r.space_title) + ' · ' + when(r.created_at) + '</span></header>'
          + (r.body ? '<p class="p-body sp-body">' + esc(r.body) + '</p>' : '') + (r.note ? '<p class="p-caption">They said: ' + esc(r.note) + '</p>' : '')
          + '<div class="sp-acts"><button type="button" class="p-ghost" data-sp="moderate" data-type="' + type + '" data-id="' + id + '" data-decision="approve">Keep it up</button>'
          + ' <button type="button" class="p-ghost" data-sp="moderate" data-type="' + type + '" data-id="' + id + '" data-decision="remove">Take it down</button></div></article>';
      });
      html += '<h2 class="p-label">Work to mark</h2>';
      if (!(q.to_mark || []).length) html += '<p class="p-caption">Everything handed in is marked.</p>';
      (q.to_mark || []).forEach(function (m) {
        html += '<button type="button" class="p-row" data-sp="open" data-id="' + m.space_id + '"><span class="p-row-main"><span class="p-title">' + esc(m.author || 'A student') + ' · ' + esc(m.task_title || 'Work') + '</span>'
          + '<span class="p-caption">' + esc(m.space_title) + ' · ' + when(m.created_at) + '</span></span><i class="fa-solid fa-chevron-right p-row-go" aria-hidden="true"></i></button>';
      });
      st.paint(html + '</div>');
    }).catch(function (e) { st.paint(head(st, 'queue') + emptyErr(errText(e, 'Could not load what is waiting.'), 'queue')); });
  }

  /* ── My work ─────────────────────────────────────────────────────── */

  function showWork(st) {
    st.view = 'mywork'; st.space = null;
    Promise.all([api('/api/spaces?mywork=1'), st.spaces.length ? Promise.resolve({ spaces: st.spaces }) : api('/api/spaces')]).then(function (r) {
      var d = r[0]; learnRoles(st, r[1].spaces);
      st.work = d.work || [];
      st.uploads.work = [];
      var html = head(st, 'mywork', 'Everything you have recorded or uploaded to share, where it went, and what your teachers said about it. Only you see this list.')
        + '<div class="p-stack"><section class="p-card"><h2 class="p-title">Add work</h2>'
        + filesBlock('work', 'Drop videos, recordings, photos or PDFs here, choose them, or record now. They wait here, private to you, until you share them.')
        + (d.needs_consent ? '<p class="p-caption">Until your family agrees to class videos and photos, a video or photo you share goes to staff only.</p>' : '')
        + '</section>';
      if (!st.work.length) html += '<div class="p-empty"><i class="fa-solid fa-music" aria-hidden="true"></i><p>Nothing yet. Record yourself playing and it will appear here, ready to hand in or share.</p></div>';
      st.work.forEach(function (w) { html += drawWork(w); });
      st.paint(html + '</div>');
    }).catch(function (e) { st.paint(head(st, 'mywork') + emptyErr(errText(e, 'Could not load your work.'), 'mywork')); });
  }

  function drawWork(w) {
    var html = '<article class="p-card sp-work" data-work="' + w.id + '"><header class="sp-post-head"><span class="p-title">' + esc(w.name || 'A file') + '</span>'
      + '<span class="p-caption">' + when(w.created_at) + ' · ' + mb(w.bytes) + (w.duration ? ' · ' + clock(w.duration) : '') + '</span></header>'
      + drawMedia(w, 'w' + w.id);
    if (!w.uses.length) html += '<p class="p-caption">Not shared yet.</p>';
    w.uses.forEach(function (u) {
      html += '<div class="sp-use"><p class="p-body"><button type="button" class="p-link" data-sp="open" data-id="' + u.space_id + '">' + esc(u.space) + '</button>'
        + (u.task ? ' · work for ' + esc(u.task) : '') + ' · '
        + (u.status === 'held' ? 'waiting to be checked' : u.status === 'removed' ? 'taken down' : 'shared') + '</p>';
      if (u.reviewed && u.score !== null) html += '<div class="p-notice is-good sp-mark"><span><strong>' + u.score + ' / ' + u.max + '</strong>' + (u.mark_note ? ' — ' + esc(u.mark_note) : '') + '</span></div>';
      (u.feedback || []).forEach(function (f) {
        html += '<p class="sp-comment"><span class="p-title">' + esc(f.by) + '</span> '
          + (f.at_sec !== null ? '<button type="button" class="p-link" data-sp="seek" data-at="' + f.at_sec + '">at ' + clock(f.at_sec) + '</button> ' : '')
          + '<span class="p-body">' + esc(f.body) + '</span></p>';
      });
      html += '</div>';
    });
    html += '<div class="sp-acts"><button type="button" class="p-ghost" data-sp="share-open">' + (w.uses.length ? 'Share it again' : 'Share or hand it in') + '</button>'
      + (w.can_delete ? ' <button type="button" class="p-link" data-sp="work-delete">Delete</button>' : '') + '</div>';
    return html + '</article>';
  }

  function shareForm(st, art) {
    if (art.querySelector('.sp-shareform')) return;
    var mine = st.spaces.filter(function (s) { return s.may_start && s.status === 'open' && (s.role === 'student' || s.role === 'member'); });
    if (!mine.length) { st.toast('There is no space you can post in yet.', 'bad'); return; }
    var html = '<form class="p-form sp-shareform" data-sp-form="share"><label class="p-field"><span class="p-label">Where</span><select name="space_id" data-share-space>'
      + mine.map(function (s) { return '<option value="' + s.id + '">' + esc(s.title) + '</option>'; }).join('') + '</select></label>'
      + '<label class="p-field" data-share-taskwrap hidden><span class="p-label">This is</span><select name="task_id"></select></label>'
      + '<label class="p-field"><span class="p-label">Say something (optional)</span><textarea name="body" rows="2" maxlength="2000"></textarea></label>'
      + '<button class="p-primary" type="submit">Share it</button></form>';
    art.insertAdjacentHTML('beforeend', html);
    loadShareTasks(art.querySelector('[data-share-space]'));
  }

  function loadShareTasks(sel) {
    var form = sel.closest('form'), wrap = form.querySelector('[data-share-taskwrap]'), tsel = form.querySelector('[name="task_id"]');
    api('/api/spaces?id=' + sel.value).then(function (d) {
      var open = (d.tasks || []).filter(function (t) { return t.status === 'open'; });
      tsel.innerHTML = '<option value="">A post for everybody here</option>' + open.map(function (t) { return '<option value="' + t.id + '">Work for: ' + esc(t.title) + '</option>'; }).join('');
      wrap.hidden = !open.length || d.space.role !== 'student';
    }).catch(function () { wrap.hidden = true; });
  }

  /* ── @mentions ───────────────────────────────────────────────────── */

  var mentionTimer = null;
  function mentionSpace(st, el) { var a = el.closest('[data-space]'); return a ? +a.dataset.space : st.space; }
  function onInput(ev) {
    var el = ev.target; if (!el.hasAttribute || !el.hasAttribute('data-mention')) return;
    var st = S(ev.currentTarget); if (!st) return;
    var upto = el.value.slice(0, el.selectionStart || el.value.length), m = /(^|\s)@([^\s@]{1,30})$/.exec(upto);
    var box = el.parentNode.querySelector('.sp-mentionbox');
    if (!m) { if (box) box.remove(); return; }
    var sid = mentionSpace(st, el); if (!sid) return;
    clearTimeout(mentionTimer);
    mentionTimer = setTimeout(function () {
      api('/api/spaces?id=' + sid + '&people=' + encodeURIComponent(m[2])).then(function (d) {
        var people = d.people || [];
        if (box) box.remove();
        if (!people.length) return;
        var html = '<ul class="sp-mentionbox" role="listbox" aria-label="People to mention">';
        people.forEach(function (p, i) {
          html += '<li role="option" tabindex="-1" aria-selected="' + (i === 0 ? 'true' : 'false') + '" data-sp="mention-pick" data-uid="' + p.id + '" data-name="' + esc(p.name) + '">'
            + esc(p.name) + ' <span class="p-caption">' + (p.role === 'teacher' ? 'Staff' : 'Student') + '</span></li>';
        });
        el.insertAdjacentHTML('afterend', html + '</ul>');
      }).catch(function () {});
    }, 200);
  }
  function pickMention(li) {
    var box = li.closest('.sp-mentionbox'), el = box.previousElementSibling;
    var form = el.closest('form'), pos = el.selectionStart || el.value.length;
    var before = el.value.slice(0, pos).replace(/@([^\s@]{1,30})$/, '@' + li.dataset.name + ' ');
    el.value = before + el.value.slice(pos);
    var ids = (form.dataset.mentions ? form.dataset.mentions.split('|') : []);
    ids.push(li.dataset.uid + ':' + li.dataset.name); form.dataset.mentions = ids.join('|');
    box.remove(); el.focus(); el.selectionStart = el.selectionEnd = before.length;
  }
  function onKey(ev) {
    var box = ev.target.parentNode && ev.target.parentNode.querySelector && ev.target.parentNode.querySelector('.sp-mentionbox');
    if (!box) return;
    var opts = box.querySelectorAll('[role="option"]'), cur = Array.prototype.findIndex.call(opts, function (o) { return o.getAttribute('aria-selected') === 'true'; });
    if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
      ev.preventDefault();
      var n = (cur + (ev.key === 'ArrowDown' ? 1 : -1) + opts.length) % opts.length;
      opts.forEach(function (o, i) { o.setAttribute('aria-selected', i === n ? 'true' : 'false'); });
    } else if ((ev.key === 'Enter' || ev.key === 'Tab') && cur >= 0) { ev.preventDefault(); pickMention(opts[cur]); }
    else if (ev.key === 'Escape') box.remove();
  }
  /* Only names still in the text count — deleting "@Ada" un-mentions Ada. */
  function mentionIds(form, text) {
    return (form.dataset.mentions || '').split('|').filter(Boolean).map(function (x) { var i = x.indexOf(':'); return { id: +x.slice(0, i), name: x.slice(i + 1) }; })
      .filter(function (m) { return text.indexOf('@' + m.name) >= 0; }).map(function (m) { return m.id; });
  }

  /* ── Events ──────────────────────────────────────────────────────── */

  function postIdOf(el) { var a = el.closest('[data-post]'); return a ? +a.dataset.post : 0; }
  function refresh(st) {
    if (st.view === 'space' && st.space) return showSpace(st, st.space);
    if (st.view === 'queue') return showQueue(st);
    if (st.view === 'mywork') return showWork(st);
    if (st.view === 'list') return showList(st);
    return showHome(st);
  }

  function act(st, btn, body, ok, after) {
    busy(btn, true);
    return api('/api/spaces', { method: 'POST', body: body }).then(function (r) {
      busy(btn, false);
      if (r && r.note) st.toast(r.note, 'good'); else if (ok) st.toast(ok, 'good');
      if (after) after(r); else refresh(st);
    }).catch(function (e) { busy(btn, false); st.toast(errText(e, 'That did not work.'), 'bad'); });
  }

  function onClick(ev) {
    var b = ev.target.closest('[data-sp]'); if (!b) return;
    var root = ev.currentTarget, st = S(root); if (!st) return;
    var a = b.dataset.sp;
    if (a === 'tab') {
      var t = b.dataset.tab;
      if (st.recorder) stopStream(st);
      return t === 'spaces' ? showList(st) : t === 'mywork' ? showWork(st) : t === 'queue' ? showQueue(st) : showHome(st);
    }
    if (a === 'list') return showList(st);
    if (a === 'open') return showSpace(st, +b.dataset.id);
    if (a === 'concern') return concernForm(root, { toast: st.toast, paint: st.paint, back: function () { refresh(st); } });
    if (a === 'starters') return act(st, b, { action: 'starters' }, null, function (r) { st.toast(r.opened ? r.opened + ' spaces opened.' : 'They are all open already.', 'good'); showList(st); });
    if (a === 'more' || a === 'home-more') {
      busy(b, true, 'Loading…');
      var url = a === 'more' ? '/api/spaces?id=' + st.space + '&before=' + b.dataset.before : '/api/spaces?home=1&before=' + b.dataset.before;
      return api(url).then(function (d) {
        var html = ''; (d.feed.posts || []).forEach(function (p) { html += a === 'more' ? drawPost(p, st.data.space.role, { seen: st.data.seen_up_to }) : drawPost(p, p.space.role, { home: true }); });
        b.insertAdjacentHTML('beforebegin', html);
        if (d.feed.more) { busy(b, false); b.dataset.before = d.feed.next; } else b.remove();
      }).catch(function (e) { busy(b, false); st.toast(errText(e, 'Could not load more.'), 'bad'); });
    }
    if (a === 'task-feed') {
      return api('/api/spaces?id=' + st.space + '&task=' + b.dataset.task).then(function (d) {
        st.data.feed = d.feed; drawSpace(st);
        var h = root.querySelector('.sp-feedhead'); if (h) { h.textContent = 'Work for this task'; h.scrollIntoView({ block: 'start' }); }
      });
    }
    if (a === 'task-close') return act(st, b, { action: 'task', space_id: st.space, id: +b.dataset.task, status: 'closed',
      title: (st.data.tasks.filter(function (x) { return x.id === +b.dataset.task; })[0] || {}).title }, 'Task closed.');
    if (a === 'react') return act(st, b, { action: 'react', post_id: postIdOf(b), kind: b.dataset.kind, on: b.dataset.on === '1' });
    if (a === 'pin') return act(st, b, { action: 'pin', post_id: postIdOf(b), on: b.dataset.on === '1' }, b.dataset.on === '1' ? 'Pinned.' : 'Unpinned.');
    if (a === 'remove') {
      if (!window.confirm(b.textContent.indexOf('Delete') >= 0 ? 'Delete your post?' : 'Take this post down?')) return;
      return act(st, b, { action: 'remove', post_id: postIdOf(b) }, 'Done.');
    }
    if (a === 'edit') {
      var art = b.closest('.sp-post'), wrap = art.querySelector('.sp-bodywrap');
      if (wrap.querySelector('form')) return;
      var cur = (wrap.querySelector('.sp-body') || {}).textContent || '';
      wrap.innerHTML = '<form class="p-form" data-sp-form="edit"><label class="p-field"><span class="p-label">Your words</span><textarea name="body" rows="3" maxlength="2000">' + esc(cur) + '</textarea></label>'
        + '<p class="p-caption">Edits are checked again, like a new post.</p><div class="sp-acts"><button class="p-primary" type="submit">Save</button> <button type="button" class="p-ghost" data-sp="edit-cancel">Cancel</button></div></form>';
      wrap.querySelector('textarea').focus();
      return;
    }
    if (a === 'edit-cancel') return refresh(st);
    if (a === 'reply') {
      var p = b.closest('.sp-post'), f = p.querySelector('[data-sp-form="comment"]'); if (!f) return;
      f.dataset.parent = b.dataset.parent;
      var inp = f.querySelector('input[name="body"]'); inp.placeholder = 'Reply to ' + b.dataset.name; inp.focus();
      return;
    }
    if (a === 'c-edit') {
      var c = b.closest('.sp-comment'), body = c.querySelector('.sp-cbody');
      if (c.querySelector('form')) return;
      c.insertAdjacentHTML('beforeend', '<form class="sp-commentform" data-sp-form="c-edit" data-id="' + c.dataset.comment + '"><label class="p-sr" for="ce' + c.dataset.comment + '">Edit your comment</label>'
        + '<input id="ce' + c.dataset.comment + '" name="body" maxlength="800" value="' + esc(body ? body.textContent : '') + '"><button class="p-ghost" type="submit">Save</button></form>');
      c.querySelector('form input').focus();
      return;
    }
    if (a === 'c-remove') {
      if (!window.confirm('Take this comment down?')) return;
      return act(st, b, { action: 'comment_remove', comment_id: +b.closest('.sp-comment').dataset.comment }, 'Done.');
    }
    if (a === 'moderate') {
      var note = '';
      if (b.dataset.decision === 'remove') { note = window.prompt('Why is it coming down? (the author is told)') || ''; }
      return act(st, b, { action: 'moderate', type: b.dataset.type, id: +b.dataset.id, decision: b.dataset.decision, note: note },
        b.dataset.decision === 'approve' ? 'It is up.' : 'Taken down.');
    }
    if (a === 'member-remove') {
      if (!window.confirm('Take this person out of the space? Their work stays on the record.')) return;
      return act(st, b, { action: 'member_remove', space_id: st.space, user_id: +b.dataset.user }, 'Removed.');
    }
    if (a === 'seek') {
      var host = b.closest('.sp-post') || b.closest('.sp-work'), v = host && host.querySelector('video, audio');
      if (v) { v.currentTime = +b.dataset.at; v.focus(); v.play().catch(function () {}); }
      return;
    }
    if (a === 'mention-pick') return pickMention(b);
    if (a === 'rec-open') return openRecorder(st, b.dataset.key, b.dataset.rec);
    if (a === 'rec-start') return startRec(st);
    if (a === 'rec-stop') { if (st.recorder && st.recorder.rec && st.recorder.rec.state !== 'inactive') st.recorder.rec.stop(); return; }
    if (a === 'rec-cancel') { if (st.recorder && st.recorder.rec) st.recorder.rec.onstop = null; return stopStream(st); }
    if (a === 'file-retry') { var u = list(st, b.dataset.key)[+b.dataset.n]; if (u) startUpload(st, b.dataset.key, u); return; }
    if (a === 'file-remove') { var r = list(st, b.dataset.key)[+b.dataset.n]; if (r) { r.state = 'removed'; drawFiles(st, b.dataset.key); } return; }
    if (a === 'share-open') return shareForm(st, b.closest('.sp-work'));
    if (a === 'work-delete') {
      if (!window.confirm('Delete this file? Nobody has seen it, and it cannot be brought back.')) return;
      return act(st, b, { action: 'work_delete', media_id: +b.closest('.sp-work').dataset.work }, 'Deleted.');
    }
    if (a === 'report-open') {
      var h = b.closest('.sp-comment') || b.closest('.sp-post');
      if (h.querySelector('.sp-reportform')) return;
      var html = '<form class="p-form sp-reportform" data-sp-form="report" data-type="' + b.dataset.type + '" data-id="' + b.dataset.id + '">'
        + '<label class="p-field"><span class="p-label">What is wrong?</span><select name="reason">';
      Object.keys(REASONS).forEach(function (k) { html += '<option value="' + k + '">' + REASONS[k] + '</option>'; });
      html += '</select></label><label class="p-field"><span class="p-label">Anything else (optional)</span><input name="note" maxlength="1000"></label>'
        + '<p class="p-caption">Only staff see who reported it. "Makes me feel unsafe" hides it at once and tells the safeguarding officer.</p>'
        + '<button class="p-primary" type="submit">Report</button></form>';
      h.insertAdjacentHTML('beforeend', html);
      h.querySelector('.sp-reportform select').focus();
    }
  }

  function onChange(ev) {
    var st = S(ev.currentTarget); if (!st) return;
    var key = ev.target.dataset && ev.target.dataset.files;
    if (key && ev.target.files && ev.target.files.length) {
      addFiles(st, key, ev.target.files);
      if (key === 'work') afterWorkUploads(st);
      ev.target.value = '';
      return;
    }
    if (ev.target.hasAttribute && ev.target.hasAttribute('data-share-space')) loadShareTasks(ev.target);
  }

  /* An upload into My work appears in the list as soon as it has arrived. */
  function afterWorkUploads(st) {
    list(st, 'work').forEach(function (u) {
      if (u.after || u.state === 'removed') return;
      u.after = function () { if (list(st, 'work').every(function (x) { return x.state !== 'uploading' && x.state !== 'queued'; })) showWork(st); };
      if (u.state === 'done') u.after();
    });
  }

  function onDrag(ev) {
    var z = ev.target.closest && ev.target.closest('[data-drop]'); if (!z) return;
    ev.preventDefault();
    z.classList.toggle('is-over', ev.type === 'dragover');
  }
  function onDrop(ev) {
    var z = ev.target.closest && ev.target.closest('[data-drop]'); if (!z) return;
    ev.preventDefault(); z.classList.remove('is-over');
    var st = S(ev.currentTarget); if (!st || !ev.dataTransfer || !ev.dataTransfer.files.length) return;
    addFiles(st, z.dataset.drop, ev.dataTransfer.files);
    if (z.dataset.drop === 'work') afterWorkUploads(st);
  }

  function onSubmit(ev) {
    var form = ev.target.closest('[data-sp-form]'); if (!form) return;
    ev.preventDefault();
    var root = ev.currentTarget, st = S(root) || {}, kind = form.dataset.spForm, btn = form.querySelector('[type="submit"]');
    var val = function (n) { var el = form.elements[n]; return el ? (el.type === 'checkbox' ? el.checked : el.value) : undefined; };
    if (kind === 'concern') return;
    if (kind === 'create') return act(st, btn, { action: 'create', title: val('title') }, 'Space opened.', function (r) { showSpace(st, r.id); });
    if (kind === 'create-academy') return act(st, btn, { action: 'create', visibility: 'academy', title: val('title'), about: val('about'), who_posts: val('who_posts') }, 'Space opened. Everybody can see it now.', function (r) { showSpace(st, r.id); });
    if (kind === 'task') return act(st, btn, { action: 'task', space_id: st.space, title: val('title'), brief: val('brief'), wants: val('wants'),
        points: +val('points'), due_at: val('due_at'), share: val('share') }, 'Task set. The class has been told.');
    if (kind === 'settings') return act(st, btn, { action: 'settings', space_id: st.space, title: val('title'), about: val('about'), visibility: val('visibility'),
        who_posts: val('who_posts'), review_media: val('review_media'), students_comment: val('students_comment'), status: val('archived') ? 'archived' : 'open' }, 'Saved.');
    if (kind === 'members') {
      var ids = String(val('ids') || '').split(/[^0-9]+/).filter(Boolean).map(Number);
      return act(st, btn, { action: 'members_add', space_id: st.space, user_ids: ids, role: 'student' }, null, function (r) {
        st.toast(r.added + ' added' + (r.refused && r.refused.length ? '; ' + r.refused.map(function (x) { return '#' + x.id + ': ' + x.why; }).join(' ') : '.'), r.refused && r.refused.length ? 'bad' : 'good');
        showSpace(st, st.space);
      });
    }
    if (kind === 'review') {
      var body = { action: 'review', post_id: postIdOf(form), score: +val('score'), feedback: val('feedback') };
      var vf = form.elements.voice && form.elements.voice.files && form.elements.voice.files[0];
      if (!vf || !window.MAM_MEDIA) return act(st, btn, body, 'Marked. The student has been told.');
      busy(btn, true, 'Sending the recording…');
      return MAM_MEDIA.upload(vf, { purpose: 'community' }).then(function (m) {
        busy(btn, false);
        body.voice_media_id = m.id;
        return act(st, btn, body, 'Marked, with your spoken reply. The student has been told.');
      }, function (e) { busy(btn, false); st.toast((e && e.message) || 'The recording did not send. Nothing was saved.', 'bad'); });
    }
    if (kind === 'family-comment') return act(st, btn, { action: 'family_comment', post_id: postIdOf(form), body: val('body') });
    if (kind === 'edit') return act(st, btn, { action: 'edit', post_id: postIdOf(form), body: val('body') });
    if (kind === 'c-edit') return act(st, btn, { action: 'comment_edit', comment_id: +form.dataset.id, body: val('body') });
    if (kind === 'comment') {
      var at = null, v = form.closest('.sp-post').querySelector('video, audio'), text = val('body');
      if (val('at') && v) at = v.currentTime;
      return act(st, btn, { action: 'comment', post_id: postIdOf(form), body: text, at_sec: at, parent_id: +(form.dataset.parent || 0), mentions: mentionIds(form, text) });
    }
    if (kind === 'report') return act(st, btn, { action: 'report', type: form.dataset.type, id: +form.dataset.id, reason: val('reason'), note: val('note') });
    if (kind === 'post') return sendPost(st, form, btn);
    if (kind === 'share') {
      var task = +val('task_id') || 0;
      return act(st, btn, { action: 'post', space_id: +val('space_id'), kind: task ? 'submission' : 'post', task_id: task || null, body: val('body'),
        media_ids: [+form.closest('.sp-work').dataset.work] }, task ? 'Handed in.' : 'Shared.');
    }
  }

  function sendPost(st, form, btn) {
    var body = form.elements.body.value.trim();
    var task = form.elements.task_id ? +form.elements.task_id.value : 0;
    var notice = form.elements.notice && form.elements.notice.checked;
    var files = readyIds(st, 'post');
    if (files.wait) { st.toast('Wait for your files to finish sending.', 'bad'); return; }
    if (files.failed) { st.toast('A file did not send. Try it again, or remove it.', 'bad'); return; }
    if (!files.ids.length && !body) { st.toast('Write something or add a file.', 'bad'); return; }
    return act(st, btn, { action: 'post', space_id: st.space, kind: task ? 'submission' : (notice ? 'notice' : 'post'),
      task_id: task || null, body: body, media_ids: files.ids, mentions: mentionIds(form, body) }, task ? 'Handed in.' : 'Posted.');
  }

  /* ── Tell the safeguarding officer ───────────────────────────────── */

  function concernForm(root, opts) {
    var paint = opts.paint || function (h) { root.innerHTML = h; };
    api('/api/safeguarding/concern').then(function (d) {
      var cats = d.categories || {};
      var html = (opts.back ? '<button type="button" class="p-back" data-sg-back><i class="fa-solid fa-chevron-left" aria-hidden="true"></i> Back</button>' : '')
        + '<h1 class="p-h1" tabindex="-1">Tell the safeguarding officer</h1>'
        + '<p class="p-body p-lead">If something has worried you, tell us here. You do not need to be sure. Only the safeguarding officer reads it.</p>'
        + '<div class="p-stack"><div class="p-notice is-warn"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>'
        + '<span>If anybody is in danger right now, call <strong>112</strong> first.</span></div>'
        + '<form class="p-card p-form" data-sg-form><label class="p-field"><span class="p-label">What is it about?</span><select name="category">';
      Object.keys(cats).forEach(function (k) { html += '<option value="' + k + '">' + esc(cats[k]) + '</option>'; });
      html += '</select></label><label class="p-field"><span class="p-label">What happened?</span>'
        + '<textarea name="body" rows="6" required minlength="10" maxlength="5000"></textarea></label>'
        + '<label class="p-check"><input type="checkbox" name="urgent" value="1"> <span>This is urgent</span></label>'
        + '<button class="p-primary" type="submit">Send to the officer</button></form>';
      if ((d.mine || []).length) {
        html += '<section class="p-card is-quiet"><h2 class="p-title">What you have told us</h2>';
        d.mine.forEach(function (m) { html += '<p class="p-caption">' + esc(cats[m.category] || m.category) + ' · ' + when(m.created_at) + ' · received</p>'; });
        html += '</section>';
      }
      paint(html + '</div>');
      var form = root.querySelector('[data-sg-form]');
      form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var btn = form.querySelector('[type="submit"]'); busy(btn, true, 'Sending…');
        api('/api/safeguarding/concern', { method: 'POST', body: { category: form.elements.category.value, body: form.elements.body.value,
          urgency: form.elements.urgent.checked ? 'urgent' : 'normal' } }).then(function (r) {
          busy(btn, false);
          form.outerHTML = '<div class="p-notice is-good" role="status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>' + esc(r.message) + '</span></div>';
        }).catch(function (e) { busy(btn, false); (opts.toast || function () {})(errText(e, 'That did not send. Try again, or tell a teacher.'), 'bad'); });
      });
      var b = root.querySelector('[data-sg-back]');
      if (b && opts.back) b.addEventListener('click', opts.back);
    }).catch(function (e) { paint('<h1 class="p-h1" tabindex="-1">Tell the safeguarding officer</h1>' + emptyErr(errText(e, 'Could not open the form.'))); });
  }

  window.MAM_SPACES = { mount: mount, concernForm: concernForm };
})();
