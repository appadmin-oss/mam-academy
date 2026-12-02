/* /status — where an application stands (status.php). Redesigned 2026-11-28 with
   the admissions model: ONE endpoint for every kind (GET /api/application/status
   answers MAM-, SUM-, SCH- and FAC- references, by the applicant's email or the
   guardian's), and ONE drawing: what happens next and by when, the reason when
   it closed, the timeline of the same stages for every kind, who to contact, and
   the reference. Every string comes from the server's view (mam_adm_status_view),
   written for families — no stored code is shown, and no email is promised that
   the view does not say was sent. Pre-fills and submits from ?ref=&email=. The
   page loads no config.js, so the request is a plain fetch (a GET; no CSRF). */
(function () {
  'use strict';

  var form  = document.getElementById('stForm');
  var out   = document.getElementById('stResult');
  var btn   = document.getElementById('stGo');
  var refEl = document.getElementById('stRef');
  var emEl  = document.getElementById('stEmail');
  if (!form || !out) return;

  var qs = new URLSearchParams(location.search);
  if (qs.get('ref'))   refEl.value = qs.get('ref');
  if (qs.get('email')) emEl.value  = qs.get('email');

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  /* A link the server named: same-site paths and mailto/tel/https only. */
  function safeHref(h) {
    h = String(h || '');
    return /^(\/(?!\/)|mailto:|tel:|https:\/\/)/i.test(h) ? h : '#';
  }
  function words(iso) {
    if (!iso) return '';
    var d = new Date(String(iso).slice(0, 10) + 'T12:00:00');
    if (isNaN(d.getTime())) return '';
    return d.toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' });
  }

  function timeline(a) {
    var steps = a.timeline || [];
    var cur = -1; steps.forEach(function (s, i) { if (s.state === 'current') cur = i; });
    /* Goal gradient: the stage you are at, counted — said before the list. */
    var html = (cur >= 0 && steps[cur].key !== 'closed' ? '<p class="st-count">Stage ' + (cur + 1) + ' of ' + steps.length + (steps.length - cur - 1 === 1 ? ' · one stage to go' : '') + '</p>' : '')
      + '<ol class="st-tl" aria-label="Stages of the application">';
    steps.forEach(function (s, i) {
      var mark = s.state === 'done' ? '✓' : (s.state === 'current' ? (s.key === 'closed' ? '–' : '●') : String(i + 1));
      var when = s.state === 'upcoming' ? 'Still to come' : (s.date ? words(s.date) : '');
      html += '<li class="' + esc(s.state) + (s.key === 'closed' ? ' closed' : '') + '"' + (s.state === 'current' ? ' aria-current="step"' : '') + '>'
        + '<span class="st-dot" aria-hidden="true">' + esc(mark) + '</span>'
        + '<span class="st-step"><b>' + esc(s.label) + '</b>' + (when ? '<span>' + esc(when) + '</span>' : '') + '</span></li>';
    });
    return html + '</ol>';
  }

  function render(a) {
    current = a;
    var n = a.next || {};
    var stageCls = a.closed ? ' is-closed' : (a.stage === 'enrolled' || a.stage === 'offer_accepted' ? ' is-done' : '');
    var name = a.first_name ? (a.for_child ? a.first_name + '’s application' : a.first_name) : 'Your application';
    var photo = a.headshot_url && /^(https:\/\/|\/api\/media\/)/.test(a.headshot_url)
      ? '<img class="st-photo" src="' + esc(a.headshot_url) + '" alt="">'
      : '<span class="st-photo" aria-hidden="true">' + esc((a.first_name || '·').charAt(0).toUpperCase()) + '</span>';

    var head = '<div class="st-card"><div class="st-head">' + photo + '<div style="min-width:0">'
      + '<p class="st-stage' + stageCls + '">' + esc(a.stage_label) + '</p>'
      + '<h2 class="st-name">' + esc(name) + '</h2>'
      + '<p class="st-prog">' + esc(a.kind_label) + (a.programme ? ' · ' + esc(a.programme) : '') + '</p>'
      + '</div></div></div>';

    var next = '<section class="st-next" aria-labelledby="stNextH"><h2 id="stNextH">What happens next</h2>'
      + '<p>' + esc(n.text || '') + '</p>'
      + (n.by_words ? '<span class="st-by">By <strong>' + esc(n.by_words) + '</strong></span>' : '')
      + (a.reason ? '<div class="st-reason"><strong>The reason we gave</strong><p>' + esc(a.reason) + '</p></div>' : '')
      + (a.offer && (a.offer.placement || a.offer.aid || a.offer.expires)
          ? '<div class="st-offer">' + (a.offer.placement ? '<span><strong>Place:</strong> ' + esc(a.offer.placement) + '</span>' : '')
            + (a.offer.aid ? '<span><strong>Aid:</strong> ' + esc(a.offer.aid) + '</span>' : '')
            + (a.offer.fee ? '<span><strong>Fee:</strong> ' + esc(a.offer.fee) + '</span>' : '')
            + (a.offer.expires ? '<span><strong>' + (a.offer.response === 'accepted' ? 'Was held until' : 'Held until') + ':</strong> ' + esc(a.offer.expires) + '</span>' : '') + '</div>'
          : '')
      + answer(a)
      + (n.action && n.action.href && !(a.offer && a.offer.respond) ? '<p style="margin-top:16px"><a class="st-btn" href="' + esc(safeHref(n.action.href)) + '">' + esc(n.action.label) + '</a></p>' : '')
      + (n.emailed ? '<p class="st-mailed">We emailed about this on ' + esc(words(n.emailed)) + '.</p>' : '')
      + '</section>';

    var dates = '';
    if (a.is_summer && (a.session_start || a.session_end)) {
      dates = '<p class="st-sub" style="margin-top:12px">Programme dates: <strong>'
        + esc(a.session_start && a.session_end ? words(a.session_start) + ' – ' + words(a.session_end) : (a.session_start ? 'from ' + words(a.session_start) : 'until ' + words(a.session_end)))
        + '</strong></p>';
    }
    var tl = '<section class="st-card" aria-labelledby="stTlH"><p class="st-eyebrow" id="stTlH">The stages</p>' + timeline(a) + dates + '</section>';

    var c = a.contact || {};
    var contact = '<section class="st-card" aria-labelledby="stCH"><p class="st-eyebrow" id="stCH">Questions</p>'
      + '<p class="st-sub" style="margin-top:6px">' + esc(c.note || '') + '</p>'
      + '<div class="st-contact">'
      + (c.email ? '<a href="mailto:' + esc(c.email) + '?subject=' + encodeURIComponent('Application ' + (a.reference || '')) + '">' + esc(c.email) + '</a>' : '')
      + (c.tel ? '<a href="tel:' + esc(c.tel) + '">Call ' + esc(c.phone || c.tel) + '</a>' : '')
      + (c.whatsapp ? '<a href="' + esc(safeHref(c.whatsapp)) + '" rel="noopener">WhatsApp ' + esc(c.phone || '') + '</a>' : '')
      + '</div></section>';

    var meta = '<div class="st-meta"><span class="st-chip">Reference <strong>' + esc(a.reference) + '</strong></span>'
      + (a.submitted_words ? '<span class="st-chip">Applied ' + esc(a.submitted_words) + '</span>' : '') + '</div>';

    /* "Your admission letter" (admission-letters.php): sent only to a lookup that
       proved the reference AND an email. The links carry the letter's own token;
       a withdrawn letter is listed without them. */
    var letters = (a.letters || []).map(function (l) {
      var href = l.view_url && /^\/letter\//.test(l.view_url) ? l.view_url : '';
      var pdf = l.pdf_url && /^\/letter\//.test(l.pdf_url) ? l.pdf_url : '';
      return '<section class="st-card" aria-label="Your admission letter"><p class="st-eyebrow">Your admission letter</p>'
        + '<p class="st-sub">' + esc(l.kind_label) + ' · ' + esc(l.ref) + ' · ' + esc(l.date) + (l.state === 'revoked' ? ' · withdrawn' : '') + '</p>'
        + (href ? '<p class="st-contact"><a class="st-btn" href="' + esc(href) + '">View the letter</a> <a href="' + esc(pdf) + '">Download PDF</a></p>' : '')
        + '</section>';
    }).join('');
    out.innerHTML = head + next + letters + tl + contact + meta;
    out.classList.add('visible');
    var h = out.querySelector('.st-name');
    if (h) { h.setAttribute('tabindex', '-1'); h.focus({ preventScroll: true }); }
    out.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  /* The family's answer to an offer (admission-decide.php). The server sends
     `offer.respond` only to a lookup that proved the reference AND an email,
     and only while the offer can still be answered; the token is bound to the
     current offer. Declining asks once more, in words, before it is sent. */
  function answer(a) {
    var o = a.offer || {};
    if (!o.respond || !o.respond.token) return '';
    return '<div class="st-answer" id="stAnswer">'
      + '<h3 class="st-answer-h">Your answer</h3>'
      + '<p class="st-sub">Accepting holds the place while you pay; declining frees it for someone else. Either way we email you.</p>'
      + '<div class="st-answer-acts">'
      + '<button type="button" class="st-btn" data-answer="accept">' + esc(o.respond.accept || 'Accept the place') + '</button>'
      + (o.respond.wait ? '<button type="button" class="st-btn st-btn--ghost" data-answer="wait">' + esc(o.respond.wait) + '</button>' : '')
      + '<button type="button" class="st-btn st-btn--ghost" data-answer="decline-open" aria-expanded="false" aria-controls="stDecline">' + esc(o.respond.decline || 'Decline the place') + '</button>'
      + '</div>'
      + '<div class="st-decline" id="stDecline" hidden>'
      + '<div class="st-field"><label for="stNote">Anything you want us to know (optional)</label>'
      + '<textarea id="stNote" rows="3" maxlength="1000"></textarea></div>'
      + '<button type="button" class="st-btn st-btn--danger" data-answer="decline">Yes, decline the offer</button>'
      + '</div>'
      + '<p class="st-answer-err" id="stAnswerErr" role="alert" hidden></p>'
      + '</div>';
  }

  var csrf = null;
  function token() {
    if (csrf) return Promise.resolve(csrf);
    return fetch('/api/csrf', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); }).then(function (j) { csrf = j && j.token; return csrf; });
  }
  function send(a, response, note, btn) {
    var err = document.getElementById('stAnswerErr');
    var label = btn.textContent;
    btn.disabled = true; btn.textContent = 'Sending…';
    if (err) { err.hidden = true; err.textContent = ''; }
    function fail(msg) {
      btn.disabled = false; btn.textContent = label;
      if (err) { err.textContent = msg || 'Your answer was not saved. Please try again, or contact us.'; err.hidden = false; }
    }
    function post(t, retry) {
      return fetch('/api/application/offer', {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': t || '' },
        body: JSON.stringify({ ref: a.reference, token: a.offer.respond.token, response: response, note: note || '' })
      }).then(function (r) { return r.json().catch(function () { return {}; }); }).then(function (j) {
        if (j && j.error === 'csrf_invalid' && retry) { csrf = null; return token().then(function (t2) { return post(t2, false); }); }
        return j;
      });
    }
    token().then(function (t) { return post(t, true); }).then(function (j) {
      if (j && j.application) render(j.application);
      else fail(j && j.message);
    }).catch(function () { fail(); });
  }
  out.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-answer]') : null;
    if (!b || !current) return;
    var what = b.getAttribute('data-answer');
    if (what === 'decline-open') {
      var box = document.getElementById('stDecline');
      if (box) { box.hidden = !box.hidden; b.setAttribute('aria-expanded', box.hidden ? 'false' : 'true'); if (!box.hidden) document.getElementById('stNote').focus(); }
      return;
    }
    if (what === 'accept') send(current, 'accept', '', b);
    if (what === 'wait') send(current, 'wait', '', b);
    if (what === 'decline') send(current, 'decline', (document.getElementById('stNote') || {}).value, b);
  });
  var current = null;

  function notFound() {
    out.innerHTML = '<div class="st-not-found" role="alert">'
      + '<p><strong>We could not find an application with that reference and email.</strong></p>'
      + '<p>Check both against the email we sent when you applied. For a child’s application, try the parent’s or guardian’s email.</p>'
      + '<p>Still stuck? Write to <a href="mailto:academy@mamcentre.org">academy@mamcentre.org</a> or call <a href="tel:+2347044446517">+234 704 444 6517</a> with your name, and we will find it.</p>'
      + '</div>';
    out.classList.add('visible');
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var ref = refEl.value.trim(), email = emEl.value.trim();
    if (!ref || !email) {
      notFound();
      return;
    }
    var label = btn.textContent;
    btn.disabled = true; btn.textContent = 'Looking…';
    out.classList.remove('visible'); out.innerHTML = '';
    var url = '/api/application/status?ref=' + encodeURIComponent(ref) + '&email=' + encodeURIComponent(email);
    fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return {}; }); })
      .then(function (r) {
        btn.disabled = false; btn.textContent = label;
        if (r && r.application) render(r.application); else notFound();
      })
      .catch(function () { btn.disabled = false; btn.textContent = label; notFound(); });
  });

  if (refEl.value && emEl.value) form.dispatchEvent(new Event('submit'));
})();
