/* ─────────────────────────────────────────────────────────────────────────────
   MAM Academy — the guardian portal (redesign, 19 Aug 2026)

   Six screens from the canonical design (`Portals Mobile.dc.html` #3b
   `data-phone="guardianv2"`): dashboard · children · reports · finance ·
   consents · messages, plus the More sheet's own destinations.

   ── Two rules this file is built around ─────────────────────────────────────

   1. **No inline styles, anywhere.** Every visual decision lives in
      `assets/css/portal-v2.css` as a named component. A template here that
      reached for `style="…"` would put a value the designer chose in a place
      nobody looks when they change it — which is how the previous portals ended
      up with three definitions of a card.

   2. **Never an optimistic tick.** A write goes busy, then reports what actually
      happened. Offline, it says "Saved on this phone" only when it really was
      queued; otherwise it says the truth, which is that it did not save. The
      design's refusal 7, and its reason: a dishonest success state loses the
      record, and a family that discovers a lost consent stops trusting the
      screen that showed it.

   Extracted to its own file rather than inlined. The other three dashboards
   carry ~4,800 lines of inline `<script>` between them, which is why a change to
   one of them cannot be reviewed as a diff.
   ───────────────────────────────────────────────────────────────────────────── */
(function () {
  'use strict';

  var P   = window.MAM_PORTAL || {};
  var API = window.MAM_API;
  var esc = P.escapeHtml || function (s) { return String(s == null ? '' : s); };

  /* State. `child` is the selected child id; the design pins the switcher above
     the rail because a multi-child household is the DEFAULT case. */
  var S = { children: [], child: null, dash: null, screen: 'dashboard', busy: false };

  var $  = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  var main = $('#main');

  /* ── Small helpers ──────────────────────────────────────────────────────── */

  /* Dates and times in the academy's zone, labelled (P.dateTimeLagos): a
     guardian abroad sees the hour the class starts in Lagos, and "WAT" says so. */
  /* Getting started (2026-12): the derived checklist, grouped by who acts —
     what is yours, what is the learner's, what is the academy's — so a family is
     never shown the office's work as theirs. Only while incomplete; "almost
     there" only when one or two items are left. */
  /* Motion marks CHANGE, never presence (2026-12, DESIGN.md › Motion): an item
     is "new" only if it was not here on this device's last visit. The first
     visit records and animates nothing — otherwise everything would move. */
  function sinceLast(key, ids) {
    var seen = null, fresh = {};
    try { seen = JSON.parse(localStorage.getItem('mam-seen:' + key) || 'null'); } catch (e) { seen = null; }
    if (Array.isArray(seen)) ids.forEach(function (id) { if (seen.indexOf(id) < 0) fresh[id] = true; });
    try { localStorage.setItem('mam-seen:' + key, JSON.stringify(ids.slice(0, 50))); } catch (e) {}
    return fresh;
  }
  function onboardingCard(o, title, learnerWord, seenKey) {
    if (!o) return '';
    var all = [].concat(o.yours || [], o.learner || [], o.academy || []);
    var fresh = sinceLast('onb:' + (seenKey || ''), all.filter(function (it) { return it.done; }).map(function (it) { return it.key; }));
    var row = function (it) {
      return '<li class="p-onb-item' + (it.done ? ' is-done' : '') + (it.done && fresh[it.key] ? ' is-new' : '') + '"><i class="fa-solid fa-' + (it.done ? 'circle-check' : 'circle') + '" aria-hidden="true"></i> '
        + '<span>' + esc(it.label) + '</span>' + (it.done ? '<span class="p-sr"> (done)</span>' : '')
        + (!it.done && it.screen ? ' <button type="button" class="p-link" data-screen="' + esc(it.screen) + '">Do it</button>' : '') + '</li>';
    };
    var group = function (label, items) {
      return items.length ? '<h3 class="p-label p-gap-t">' + label + '</h3><ul class="p-onb">' + items.map(row).join('') + '</ul>' : '';
    };
    return '<section class="p-card"><div class="p-line"><span class="p-strong">' + esc(title) + '</span>'
      + '<b class="p-num">' + esc(o.done) + ' of ' + esc(o.total) + '</b></div>'
      + '<span class="p-bar" aria-hidden="true"><span class="is-strong" data-pct="' + Math.max(0, Math.min(100, Math.round(o.done * 100 / Math.max(1, o.total)))) + '"></span></span>'
      + (o.almost ? '<p class="p-caption">Almost there — ' + esc(o.left) + ' to go.</p>' : '')
      + group('Yours to do', o.yours || []) + group(learnerWord, o.learner || []) + group('The academy’s part', o.academy || [])
      + '</section>';
  }
  function fmtDate(v) { return v ? (P.dateLagos ? P.dateLagos(v) : String(v).slice(0, 10)) : ''; }
  function fmtDateTime(v) { return v ? (P.dateTimeLagos ? P.dateTimeLagos(v, { weekday: true }) : String(v)) : ''; }
  function initials(name) {
    return String(name || '?').trim().split(/\s+/).slice(0, 2)
      .map(function (w) { return w.charAt(0).toUpperCase(); }).join('') || '?';
  }
  function plural(n, one, many) { return n === 1 ? one : many; }

  /* Feedback. `tone` is 'info' | 'good' | 'bad'; the icon and the words carry the
     meaning as well as the colour, because colour alone is not a signal (§4). */
  var toastTimer = null;
  /* ⚠️ An ERROR is not a polite status, and it does not time out. The element
     is declared `role="status" aria-live="polite"`, which a screen reader
     queues until it is idle — right for "Saved", wrong for "that did not
     save". A failure is swapped to `alert`/assertive and stays until it is
     dismissed, because it is often the only record that the thing the reader
     pressed did not happen. Successes still clear themselves. */
  function toast(msg, tone) {
    var el = $('#toast'), txt = $('#toastText'), ico = el.querySelector('i'), bad = tone === 'bad';
    txt.textContent = msg;
    el.className = 'p-toast' + (bad ? ' is-bad' : tone === 'good' ? ' is-good' : '');
    ico.className = 'fa-solid ' + (bad ? 'fa-triangle-exclamation'
                     : tone === 'good' ? 'fa-circle-check' : 'fa-circle-info');
    el.setAttribute('role', bad ? 'alert' : 'status');
    el.setAttribute('aria-live', bad ? 'assertive' : 'polite');
    var close = $('#toastClose');
    if (close) close.hidden = !bad;
    el.hidden = false;
    if (toastTimer) clearTimeout(toastTimer);
    if (!bad) toastTimer = setTimeout(function () { el.hidden = true; }, 5000);
  }

  /**
   * A write, with an honest report of what happened.
   *
   * The button goes busy for the whole round trip and is never given a success
   * appearance the server has not confirmed. On a network failure the message
   * distinguishes the two cases that matter to a family: we could not reach the
   * academy (nothing saved, try again) versus we saved it here (it will go up).
   * This portal does not yet hold an IndexedDB queue — the student Train loop is
   * where the design puts that — so it says the first, which is true.
   */
  function write(btn, req, onOk) {
    if (S.busy) return;
    S.busy = true;
    var label = null;
    if (btn) { btn.setAttribute('data-busy', '1'); label = btn.innerHTML; btn.innerHTML = '<i class="fa-solid fa-circle-notch p-spin" aria-hidden="true"></i>Saving…'; }
    return req.then(function (r) {
      if (btn) { btn.removeAttribute('data-busy'); btn.innerHTML = label; }
      S.busy = false;
      if (onOk) onOk(r);
      return r;
    }).catch(function (err) {
      if (btn) { btn.removeAttribute('data-busy'); btn.innerHTML = label; }
      S.busy = false;
      if (!navigator.onLine) {
        toast('You are offline, so this has NOT been saved. Nothing has been sent to the academy — '
            + 'try again when you have data.', 'bad');
      } else {
        toast((P.errText ? P.errText(err, 'That did not save.') : 'That did not save.'), 'bad');
      }
      throw err;
    });
  }

  /* ── Screens ────────────────────────────────────────────────────────────── */

  function selectedChild() {
    if (!S.children.length) return null;
    var found = S.children.filter(function (c) { return Number(c.student_id) === Number(S.child); })[0];
    return found || S.children[0];
  }

  /**
   * Set the screen's content, and move the focus target onto its heading.
   *
   * It used to do a second job — a `paintBars()` pass that wrote each
   * competency bar's width into a `style` attribute after render. That is gone:
   * the widths are a `[data-pct="N"]` table in portal-v2.css, so a bar is the
   * right length the moment the markup exists.
   *
   * Worth keeping the reason it was fragile. Most of these renders are
   * asynchronous, so `paintBars()` called at the end of the router ran against
   * the LOADING state and never against the real content — measured in
   * Chromium, every competency bar drew full width regardless of the mark,
   * which is the single most misleading thing this screen could do. Routing it
   * through one function fixed that; stating the length in CSS means there is
   * no second pass left to forget, and an unmatched bar is `width: 0` rather
   * than full.
   */
  function paint(html) {
    main.innerHTML = html;
    if (P && P.topTitle) P.topTitle(main);
    var head = main.querySelector('.p-h1') || main.querySelector('.p-back');
    if (head) head.setAttribute('tabindex', '-1');
  }

  function loading(what) {
    return '<div class="p-empty"><i class="fa-solid fa-circle-notch p-spin" aria-hidden="true"></i>'
         + '<p>' + esc(what) + '</p></div>';
  }
  function empty(icon, text) {
    return '<div class="p-empty"><i class="fa-solid fa-' + esc(icon) + '" aria-hidden="true"></i>'
         + '<p>' + text + '</p></div>';
  }
  function h1(title, sub) {
    return '<h1 class="p-h1">' + esc(title) + '</h1>'
         + (sub ? '<p class="p-meta p-lead">' + sub + '</p>' : '<div class="p-lead"></div>');
  }
  function backTo(screen, label) {
    return '<button type="button" class="p-back" data-screen="' + esc(screen) + '">'
         + '<i class="fa-solid fa-chevron-left" aria-hidden="true"></i>' + esc(label) + '</button>';
  }

  /* ── 1 · Dashboard ─────────────────────────────────────────────────────── */

  function renderDashboard() {
    var d = S.dash;
    if (!d) { paint(loading('Loading your children…')); return; }
    var out = [];

    /* "Action required" — money at the top, because it has a deadline. The card
       states the total and then names each child's part, exactly as the design
       does: a household needs to know the figure AND what it is made of. */
    if (d.owed && d.owed.length) {
      d.owed.forEach(function (o) {
        /* The invoice lines only when ONE child owes: with several, the rows
           below name each child and their balance, and the lines repeated
           them as a paragraph of references. */
        var parts = o.pay_child ? (d.needs_you || []).filter(function (n) { return n.kind === 'money'; }) : [];
        out.push('<section class="p-card is-urgent">'
          + '<h2 class="p-label is-bad">Action required</h2>'
          + '<div class="p-fig p-money">' + esc(o.display) + '</div>'
          + '<div class="p-body">' + parts.map(function (p) {
              return esc(p.title) + ' · ' + esc(p.detail);
            }).join('<br>') + '</div>'
          /* The button goes to the child who OWES. It used to carry no child, so
             Finance opened on the first child — often one with nothing
             outstanding. With several owing, each is listed with its balance. */
          + (o.pay_child
              ? '<button type="button" class="p-action is-pay" data-screen="finance" data-child="' + esc(o.pay_child) + '">'
                + '<i class="fa-solid fa-lock" aria-hidden="true"></i>'
                + (S.children.length > 1 ? 'Pay for ' + esc((o.children && o.children[0] && o.children[0].name) || 'your child') : 'Pay fees') + '</button>'
              : '<h3 class="p-label p-gap-t">Pay for each child</h3><div class="p-rows">'
                + (o.children || []).map(function (c) {
                    return '<button type="button" class="p-row" data-screen="finance" data-child="' + esc(c.student_id) + '">'
                      + '<span class="p-row-main"><span class="p-title">' + esc(c.name) + '</span></span>'
                      + '<span class="p-num">' + esc(c.display) + '</span></button>';
                  }).join('') + '</div>')
          + '</section>');
      });
    }

    /* An offer of a place (admission-decide.php): the placement, the fee, the
       date it is held until, and Accept / Decline. The server lists only the
       applications this guardian made or holds a guardianship for, and sends a
       token only while the offer can still be answered. */
    (S.offers || []).forEach(function (o) {
      var f = o.offer || {};
      var r = f.respond;
      out.push('<section class="p-card is-thread" data-offer-card="' + esc(o.reference) + '">'
        + '<h2 class="p-label">' + esc(o.stage_label || 'Place offered') + '</h2>'
        + '<p class="p-title">' + esc(o.first_name ? o.first_name + ' · ' : '') + esc(o.programme || '') + '</p>'
        + '<div class="p-body">'
        + (f.placement ? 'Place: ' + esc(f.placement) + '<br>' : '')
        + (f.fee ? 'Fee: ' + esc(f.fee) + '<br>' : '')
        + (f.aid ? 'Aid: ' + esc(f.aid) + '<br>' : '')
        + (f.expires && r ? 'Please answer by ' + esc(f.expires) + '.' : esc((o.next && o.next.text) || ''))
        + '</div>'
        + (r ? '<span class="p-actions"><button type="button" class="p-action" data-offer="' + esc(o.reference) + '" data-offer-answer="accept">' + esc(r.accept) + '</button>'
             + (r.wait ? '<button type="button" class="p-action p-outline" data-offer="' + esc(o.reference) + '" data-offer-answer="wait">' + esc(r.wait) + '</button>' : '')
             + '<button type="button" class="p-action p-outline" data-offer="' + esc(o.reference) + '" data-offer-answer="decline">' + esc(r.decline) + '</button></span>'
             + '<p class="p-err" data-offer-err="' + esc(o.reference) + '" role="alert" hidden></p>'
           : (o.next && o.next.action && /^\/(?!\/)/.test(o.next.action.href)
              ? '<a class="p-action" href="' + esc(o.next.action.href) + '">' + esc(o.next.action.label) + '</a>' : ''))
        + '</section>');
    });

    /* "Your admission letter" (admission-letters.php): every letter of an
       application this guardian may see, with its own tokened links. */
    (S.letters || []).forEach(function (l) {
      var href = l.view_url && /^\/letter\//.test(l.view_url) ? l.view_url : '';
      var pdf = l.pdf_url && /^\/letter\//.test(l.pdf_url) ? l.pdf_url : '';
      out.push('<section class="p-card" data-letter="' + esc(l.ref) + '">'
        + '<h2 class="p-label">Your admission letter</h2>'
        + '<p class="p-title">' + esc(l.learner ? l.learner + ' · ' : '') + esc(l.kind_label) + '</p>'
        + '<div class="p-body">' + esc(l.ref) + ' · ' + esc(l.date) + (l.state === 'revoked' ? ' · withdrawn by the academy' : '') + '</div>'
        + (href ? '<span class="p-actions"><a class="p-action" href="' + esc(href) + '">View</a><a class="p-action p-outline" href="' + esc(pdf) + '">Download PDF</a></span>' : '')
        + '</section>');
    });

    /* "This week" — a report released, a consent to decide, the next class. */
    var week = [];
    (d.this_week || []).forEach(function (w) {
      week.push('<button type="button" class="p-row is-tall" data-screen="' + esc(w.goto)
        + '" data-child="' + esc(w.student_id) + '">'
        + '<i class="fa-solid fa-' + esc(w.icon) + ' p-row-ico is-accent" aria-hidden="true"></i>'
        + '<span class="p-row-main"><span class="p-title">' + esc(w.title) + '</span>'
        + '<span class="p-caption">' + esc(w.detail) + '</span></span>'
        + '<i class="fa-solid fa-chevron-right p-row-go" aria-hidden="true"></i></button>');
    });
    /* Each consent names its child: two "Media and newsletter consent" rows
       with nothing to tell them apart was MEASURED on a two-child Home. */
    var nameOf = function (id) {
      var k = S.children.filter(function (c) { return Number(c.student_id) === Number(id); })[0];
      return k ? firstName(k.student_name) : '';
    };
    (d.needs_you || []).filter(function (n) { return n.kind === 'consent'; }).forEach(function (n) {
      var who = S.children.length > 1 ? nameOf(n.student_id) : '';
      week.push('<button type="button" class="p-row is-tall" data-screen="consents"'
        + ' data-child="' + esc(n.student_id) + '">'
        + '<i class="fa-solid fa-file-signature p-row-ico is-warn" aria-hidden="true"></i>'
        + '<span class="p-row-main"><span class="p-title">' + esc(n.title) + (who ? ' · ' + esc(who) : '') + '</span>'
        + '<span class="p-caption">' + esc(n.detail) + '</span></span>'
        + '<i class="fa-solid fa-chevron-right p-row-go" aria-hidden="true"></i></button>');
    });
    var nextClasses = (d.children || []).filter(function (c) { return c.next_class; });
    if (nextClasses.length) {
      var subParts = [];
      if (nextClasses[0].next_class.room) subParts.push(esc(nextClasses[0].next_class.room));
      nextClasses.slice(1).forEach(function (c) {
        subParts.push(esc(c.student_name) + ', ' + esc(fmtDateTime(c.next_class.at)));
      });
      week.push('<div class="p-row is-tall">'
        + '<i class="fa-solid fa-calendar-day p-row-ico" aria-hidden="true"></i>'
        + '<span class="p-row-main"><span class="p-title">'
        + esc(nextClasses[0].student_name) + ', ' + esc(fmtDateTime(nextClasses[0].next_class.at))
        + '</span><span class="p-caption">' + subParts.join(' · ') + '</span></span></div>');
    }
    /* "Lately" (2026-12, reciprocity): the children's good news BEFORE the
       week's asks. Achievements, accepted work, classes attended — never
       practice (MAM_PARENT_NEVER; the route sends none). Money keeps its place
       above, because it has a date. */
    var lately = [];
    (d.children || []).forEach(function (c) {
      (c.wins || []).forEach(function (w) { lately.push({ w: w, who: c.student_name }); });
    });
    lately.sort(function (a, b) { return String(b.w.at).localeCompare(String(a.w.at)); });
    if (lately.length) {
      var shown = lately.slice(0, 5);
      var freshWin = sinceLast('lately', shown.map(function (x) { return String(x.w.at) + '|' + x.w.text; }));
      out.push('<section class="p-card is-flush"><div class="p-card-head"><h2 class="p-label">Lately</h2></div><div class="p-rows">'
        + shown.map(function (x) {
          return '<div class="p-row' + (freshWin[String(x.w.at) + '|' + x.w.text] ? ' is-new' : '') + '"><i class="fa-solid fa-' + esc(x.w.icon || 'star') + ' p-row-ico is-good" aria-hidden="true"></i>'
            + '<span class="p-row-main"><span class="p-title">' + esc(x.w.text) + '</span>'
            + '<span class="p-caption">' + esc([S.children.length > 1 ? firstName(x.who) : '', fmtDate(x.w.at)].filter(Boolean).join(' · ')) + '</span></span></div>';
        }).join('') + '</div></section>');
    }
    if (week.length) {
      out.push('<section class="p-card is-flush"><div class="p-card-head">'
        + '<h2 class="p-label">This week</h2></div><div class="p-rows">' + week.join('') + '</div></section>');
    }

    // The children, as one row into the Children screen.
    if (S.children.length) {
      var names = S.children.map(function (c) { return c.student_name; });
      var joined = names.length > 1
        ? names.slice(0, -1).join(', ') + ' and ' + names[names.length - 1]
        : names[0];
      out.push('<button type="button" class="p-card p-row is-tall" data-screen="children">'
        + '<i class="fa-solid fa-children p-row-ico" aria-hidden="true"></i>'
        + '<span class="p-row-main"><span class="p-title">' + esc(joined) + '</span>'
        + '<span class="p-caption">Attendance, progress and reports</span></span>'
        + '<i class="fa-solid fa-chevron-right p-row-go" aria-hidden="true"></i></button>');
    }
    (d.children || []).forEach(function (c) {
      if (c.onboarding) out.push(onboardingCard(c.onboarding, 'Getting started · ' + firstName(c.student_name), 'For ' + firstName(c.student_name) + ' to do', c.student_id));
    });

    /* "What you cannot see, and why". The design's own panel, and it is not
       decoration: a boundary a family discovers by finding an empty screen reads
       as a bug or as concealment, while one stated in a sentence reads as the
       policy it is. */
    if (d.boundaries && d.boundaries.length) {
      out.push('<section class="p-card is-quiet">'
        + '<h2 class="p-title">What you can see, and what stays theirs</h2>'
        + '<div class="p-gap-t"></div>'
        + d.boundaries.map(function (b) {
            return '<p class="p-body">' + esc(b.why) + '</p>';
          }).join('<div class="p-gap-t"></div>')
        + '</section>');
    }

    if (!out.length) {
      out.push(empty('children', 'No children are linked to your account yet. The academy office links a '
        + 'child to you once their place is confirmed.'));
    }
    paint('<div class="p-stack">' + out.join('') + '</div>');
  }

  /* ── 2 · Children ──────────────────────────────────────────────────────── */

  function renderChildren() {
    if (!S.children.length) {
      paint(h1('Children') + empty('children',
        'No children are linked to your account yet. The academy office links a child to you '
        + 'once their place is confirmed.'));
      return;
    }
    var cards = S.children.map(function (c) {
      var w = c.weekly || {}, band = w.mastery_band || {};

      /* The BAND, never a percentage. `mastery_band.band` is null below the
         coverage floor, and the tile then says "Not enough yet" — which is a
         different statement from a low score and must not be rendered as one. */
      var bandTile;
      if (band.band && band.band.label) {
        bandTile = '<div class="p-kpi"><b>' + esc(band.band.label) + '</b><span>band</span></div>';
      } else {
        bandTile = '<div class="p-kpi"><b class="is-none">Not enough yet</b><span>band</span></div>';
      }

      var att = w.attendance_rate;
      var attTile = '<div class="p-kpi"><b' + (att == null ? ' class="is-none"' : '') + '>'
        + (att == null ? '—' : Math.round(att) + '%') + '</b><span>attended</span></div>';

      var credits = c.credits_available;
      var credTile = '<div class="p-kpi"><b' + (credits == null ? ' class="is-none"' : '') + '>'
        + (credits == null ? '—' : credits) + '</b><span>credits left'
        /* The first credit's real expiry, where the family decides to use it
           (loss aversion, told truthfully: a date from makeup_credits, no timer). */
        + (credits > 0 && c.credits_next_expiry ? ' · first lapses ' + esc(fmtDate(c.credits_next_expiry)) : '') + '</span></div>';

      /* Practice as progress: the last seven days and this week's days. */
      var pr = w.practice, prHtml = '';
      if (pr) {
        var mins = pr.last7_min || 0;
        prHtml = '<div class="p-line p-gap-t"><span>Practice, last 7 days</span><b class="p-num">'
          + (mins >= 60 ? Math.floor(mins / 60) + 'h ' + (mins % 60) + 'm' : mins + ' min') + '</b></div>'
          + '<ul class="p-week" aria-label="Days practised this week">' + (pr.week_days || []).map(function (d) {
            return '<li class="' + (d.on ? 'is-on' : '') + '"><span aria-hidden="true">' + esc(d.d) + '</span><span class="p-sr">' + esc(d.d) + (d.on ? ': practised' : ': no practice logged') + '</span></li>';
          }).join('') + '</ul>'
          + (pr.streak > 1 ? '<p class="p-caption">' + esc(pr.streak) + ' days in a row.</p>' : '');
      }
      return '<section class="p-card">'
        + '<div class="p-who">'
        +   '<div class="p-avatar" aria-hidden="true">' + esc(initials(c.student_name)) + '</div>'
        +   '<div class="p-who-main"><div class="p-name">' + esc(c.student_name) + '</div>'
        +     '<div class="p-caption">'
        +     esc([c.course_name, c.level_name].filter(Boolean).join(', ') || c.cohort_title || (c.relationship || 'guardian'))
        +     (c.enrollment_ref ? '<br>Student number ' + esc(c.enrollment_ref) : '')
        +     (c.username ? '<br>Signs in as <strong class="p-num">' + esc(c.username) + '</strong>' : '') + '</div></div>'
        + '</div>'
        + '<div class="p-kpis">' + attTile + bandTile + credTile + '</div>' + prHtml
        + (band.headline ? '<p class="p-caption p-gap-t">' + esc(band.headline) + '</p>' : '')
        + '<button type="button" class="p-action" data-screen="reports" data-child="' + esc(c.student_id) + '">'
        + 'Open ' + esc(c.student_name) + '’s report</button>'
        + '<button type="button" class="p-action is-alt" data-screen="finance" data-child="' + esc(c.student_id) + '">'
        + 'Fees for ' + esc(c.student_name) + '</button>'
        /* Identity module: the child's own sign-in. A managed account (under 13)
           cannot reset itself, so this is how a forgotten password is fixed. */
        + (c.username && c.can_reset_password
            ? '<button type="button" class="p-action is-alt" data-child-reset="' + esc(c.student_id) + '">'
              + 'Reset ' + esc(String(c.student_name).split(/\s+/)[0]) + '’s password</button>'
              + (c.managed ? '<p class="p-caption p-gap-t">' + esc(String(c.student_name).split(/\s+/)[0])
                + ' is under 13, so their password is reset by you or the academy office — never by email to them.</p>' : '')
            : '')
        + '<div data-reset-slot="' + esc(c.student_id) + '"></div>'
        + '</section>';
    });
    paint(h1('Children') + '<div class="p-stack">' + cards.join('') + '</div>');
  }

  /* ── 3 · Reports ───────────────────────────────────────────────────────── */

  function renderReports() {
    var c = selectedChild();
    if (!c) { paint(h1('Termly report') + empty('file-lines', 'No children are linked to your account yet.')); return; }
    paint(backTo('children', 'Children') + loading('Loading the report…'));

    API.request('parent/reports?student_id=' + encodeURIComponent(c.student_id), { method: 'GET' })
      .then(function (r) {
        if (r.scope_denied) {
          paint(backTo('children', 'Children') + h1('Termly report')
            + empty('lock', 'Your access for ' + esc(c.student_name) + ' is set to <strong>billing only</strong>, '
              + 'which covers invoices and receipts. The academy office can widen it.'));
          return;
        }
        var body = r.reports.length
          ? r.reports.map(reportCard).join('<div class="p-gap-t"></div>')
          : h1('Termly report')
            + empty('hourglass-half', 'No report has been published for ' + esc(c.student_name) + ' yet. '
              + 'A report appears here <strong>only after the examinations panel has ratified it</strong> — '
              + 'a provisional mark you could see and then have changed would be worse than one that '
              + 'arrives a week later.');
        paint(backTo('children', 'Children') + body);
        /* Work a teacher marked in a class space. The child detail withholds it
           unless the grant includes 'reports' (the same grant as this screen),
           so the server decides; a failed read just leaves the report alone. */
        API.request('parent/child?student_id=' + encodeURIComponent(c.student_id), { method: 'GET' })
          .then(function (d) {
            var sm = (d && d.space_marks) || [];
            var rc = (d && d.recitals) || {};
            var extra = (sm.length ? spaceMarksCard(sm) : '') + recitalsCard(rc, c.student_name);
            if (extra && S.screen === 'reports' && selectedChild() === c) paint(backTo('children', 'Children') + body + extra);
          })
          .catch(function () {});
      })
      .catch(function (err) {
        paint(backTo('children', 'Children')
          + empty('triangle-exclamation', esc(P.errText ? P.errText(err, 'Could not load the report.') : 'Could not load the report.')));
      });
  }

  /* The Recital Hall, for the person arranging the evening: when the child
     steps out (the clock time off the printed programme), the programme link,
     and — after the night — the recording, where the family agreed to one. A
     proposal still under consideration is not shown: that is the child's own
     business until a teacher has decided (mam_recital_for_guardian). */
  function recitalsCard(rc, who) {
    var up = rc.upcoming || [], past = rc.past || [];
    if (!up.length && !past.length) return '';
    var first = esc(String(who || '').split(/\s+/)[0]);
    var row = function (x, done) {
      return '<div class="p-row"><span class="p-row-main">'
        + '<span class="p-title">' + esc(x.title) + (x.composer ? ' <span class="p-caption">· ' + esc(x.composer) + '</span>' : '') + '</span>'
        + '<span class="p-caption">' + esc([x.recital_title, x.starts_at ? (done ? fmtDate(x.starts_at) : fmtDateTime(x.starts_at)) : 'Date to be confirmed', x.venue].filter(Boolean).join(' · ')) + '</span>'
        + (!done && x.slot_at ? '<span class="p-body">' + first + ' plays at about <b class="p-num">' + esc(x.slot_at) + '</b></span>' : '')
        + (done && x.audio_url ? '<audio controls preload="none" src="' + esc(x.audio_url) + '" aria-label="' + esc(x.title + ' — recording from the recital') + '"></audio>' : '')
        + '</span>'
        + '<a class="p-ghost" href="' + esc(x.programme_url) + '" target="_blank" rel="noopener">Programme<span class="p-sr"> (new tab)</span></a></div>'
        + (!done && x.day ? dayForms(x) : '');
    };
    /* The evening's arrangements: seats for the family, and the adults who may
       collect the child. A child leaves only with a guardian on the account or
       somebody named here — the door checks their ID against the name. */
    var dayForms = function (x) {
      var d = x.day, k = d.recital_id + '-' + d.student_id;
      var seatsLine = d.full && d.seats == null ? 'The hall is full.'
        : (d.per_performer != null ? 'Up to ' + d.per_performer + ' guests' : 'Guests') + (d.seats_left != null ? ' · ' + d.seats_left + ' seats left in the hall' : '');
      return '<div class="p-row"><span class="p-row-main">'
        + '<form data-rc="seats" data-rid="' + d.recital_id + '" data-sid="' + d.student_id + '" data-err-host>'
        + '<div class="p-field"><label for="rcs' + k + '">Seats for your family</label>'
        + '<input id="rcs' + k + '" type="number" min="0"' + (d.per_performer != null ? ' max="' + d.per_performer + '"' : '') + ' value="' + esc(d.seats != null ? d.seats : '') + '" inputmode="numeric"></div>'
        + '<span class="p-caption">' + esc(seatsLine) + (d.seats != null ? ' · You have reserved ' + d.seats + '.' : '') + '</span>'
        + '<div class="p-actions"><button type="submit" class="p-ghost">Save seats</button></div><p class="p-err" role="alert" hidden></p></form>'
        + '<span class="p-body">Who may collect ' + first + ' afterwards: you, any guardian on the account'
        + (d.collectors.length ? ', and ' + d.collectors.map(function (c) {
            return esc(c.name) + ' <button type="button" class="p-ghost" data-rc-del="' + c.id + '" data-rid="' + d.recital_id + '" data-sid="' + d.student_id + '" aria-label="Remove ' + esc(c.name) + '">Remove</button>';
          }).join(', ') : '') + '.</span>'
        + '<form data-rc="collector" data-rid="' + d.recital_id + '" data-sid="' + d.student_id + '" data-err-host>'
        + '<div class="p-field"><label for="rcn' + k + '">Name another adult (full name, as on their ID)</label><input id="rcn' + k + '" maxlength="120" autocomplete="off"></div>'
        + '<div class="p-field"><label for="rcp' + k + '">Their phone (optional)</label><input id="rcp' + k + '" type="tel" maxlength="40"></div>'
        + '<div class="p-actions"><button type="submit" class="p-ghost">Add</button></div><p class="p-err" role="alert" hidden></p></form>'
        + '</span></div>';
    };
    return '<div class="p-gap-t"></div><section class="p-card is-flush"><div class="p-card-head">'
      + '<span class="p-label">Recitals · ' + first + '</span></div><div class="p-rows">'
      + up.map(function (x) { return row(x, false); }).join('')
      + past.map(function (x) { return row(x, true); }).join('')
      + '</div></section>';
  }

  /* Marked class-space work, drawn as the student's own Learn list draws it:
     task, class space and date, the teacher's words, and the score as a chip. */
  function spaceMarksCard(sm, who) {
    return '<div class="p-gap-t"></div><section class="p-card is-flush"><div class="p-card-head">'
      + '<span class="p-label">Marked in class' + (who ? ' · ' + esc(String(who).split(/\s+/)[0]) : '') + '</span></div><div class="p-rows">'
      + sm.map(function (w) {
        return '<div class="p-row g-space-mark"><span class="p-row-main">'
          + '<span class="p-title">' + esc(w.task_title) + '</span>'
          + '<span class="p-caption">' + esc([w.space_title, w.marked_at ? 'Marked ' + String(w.marked_at).slice(0, 10) : ''].filter(Boolean).join(' · ')) + '</span>'
          + (w.feedback ? '<span class="p-body">' + esc(w.feedback) + '</span>' : '')
          + '</span><span class="p-chip p-num">' + esc(w.score + ' of ' + w.max_score) + '</span></div>';
      }).join('') + '</div></section>';
  }

  function reportCard(rep) {
    /* An unevidenced competency is VISIBLE and NAMED, never a silent zero and
       never dropped — dropping it would let a reader assume the report covers
       everything. It is not eight separate rows, though: ⚠️ MEASURED at 390,
       repeating "First assessed next term" under each of them filled 563px of
       a 1,788px report — 31% of the page — and buried the eight names it
       exists to show. The caveat is stated ONCE, under the set. The student's
       "Where I stand" shows the same competencies the same way, which is why
       `.p-none` is a shared primitive rather than either portal's own. */
    var myOpenAppeal = (rep.my_appeals || []).some(function (a) { return a.status === 'open'; });
    var unmarked = (rep.criteria || []).filter(function (c) { return c.level === 'insufficient'; });
    var crit = (rep.criteria || []).filter(function (c) { return c.level !== 'insufficient'; }).map(function (c) {
      /* Clamped and ROUNDED to the integer the `[data-pct="N"]` table in
         portal-v2.css matches on. This used to be applied as
         `el.style.width` after paint; a `style` attribute is banned in this
         repo, and a length belongs in the stylesheet even when the number
         reaching it is data. A fractional value matches no rule and draws an
         empty track, which is why the rounding is here. */
      var pct = Math.max(0, Math.min(100, Math.round(Number(c.pct) || 0)));
      return '<div class="p-crit">'
        + '<div class="p-crit-head"><span class="p-crit-name">' + esc(c.label) + '</span>'
        + '<span class="p-crit-grade">' + esc(c.grade_label || '') + '</span></div>'
        + '<div class="p-bar" role="img" aria-label="' + esc(c.label) + ': ' + esc(c.grade_label || '')
        + ', ' + pct + ' per cent"><span class="is-' + esc(c.level) + '" data-pct="' + pct + '"></span></div>'
        + '</div>';
    }).join('');

    if (unmarked.length) {
      crit += '<div class="p-crit p-insufficient">'
        + '<div class="p-crit-head"><span class="p-crit-name">Not assessed yet</span>'
        + '<span class="p-crit-grade">' + unmarked.length + '</span></div>'
        + '<p class="p-caption">First assessed next term. None of these is counted as a zero.</p>'
        + '<div class="p-none-list p-gap-t">' + unmarked.map(function (c) {
            return '<span class="p-none">' + esc(c.label) + '</span>';
          }).join('') + '</div></div>';
    }

    var cov = rep.coverage || {};
    var legend = rep.legend || {};

    return '<section class="p-stack">'
      + '<div>'
      +   '<h1 class="p-h1">Termly report</h1>'
      +   '<p class="p-meta p-lead">' + esc(rep.student_name)
      +   (rep.student_number ? ' · ' + esc(rep.student_number) : '') + ' · ' + esc(P.termName ? P.termName(rep.term_label) : rep.term_label) + '<br>'
      +   (rep.ratified_by
            ? 'Ratified by ' + esc(rep.ratified_by) + ', ' + esc(fmtDate(rep.ratified_at))
            : 'Ratified ' + esc(fmtDate(rep.ratified_at))) + '</p>'
      + '</div>'

      + '<div class="p-card">'
      +   '<h2 class="p-label">' + esc([rep.course_name, rep.level_name].filter(Boolean).join(' · ') || 'Overall')
      +   (rep.level_equiv ? ' (≈ ' + esc(rep.level_equiv) + ')' : '') + '</h2>'
      +   '<div class="p-gap-t"></div>' + crit
      +   '<div class="p-card-foot">'
      +     '<h3 class="p-label">Grading legend</h3>'
      +     '<div class="p-legend p-gap-t">' + (legend.grades || []).map(esc).join(' · ') + '<br>'
      +       (rep.band
              ? 'Overall band <b>' + esc(rep.band.label) + '</b> from ' + esc(cov.evidenced) + ' of '
                + esc(cov.total) + ' assessed parts (' + esc(cov.weight_pct) + '% of the weight).'
              : 'No overall band yet: ' + esc(cov.evidenced) + ' of ' + esc(cov.total)
                + ' parts assessed (' + esc(cov.weight_pct) + '% of the weight), which is not enough to '
                + 'report one honestly.')
      +       '<br>' + esc(legend.note || '') + '</div>'
      +   '</div>'
      + '</div>'

      + (rep.comment
          ? '<div class="p-card"><h2 class="p-label">Instructor’s comment</h2>'
            + '<p class="p-prose p-gap-t">' + esc(rep.comment) + '</p>'
            + '<p class="p-caption p-gap-t">' + esc(rep.instructor || 'Instructor')
            + (rep.attendance ? ' · ' + esc(rep.attendance) : '') + '</p></div>'
          : '')

      + '<div class="p-card is-flush"><div class="p-rows">'
      +   '<button type="button" class="p-row" data-print="1">'
      +     '<i class="fa-solid fa-print p-row-ico is-bad" aria-hidden="true"></i>'
      +     '<span class="p-row-main"><span class="p-title">Print or save this report</span></span>'
      +   '</button>'
      +   '<button type="button" class="p-row" data-ask="' + esc(rep.student_id) + '">'
      +     '<i class="fa-solid fa-comments p-row-ico is-good" aria-hidden="true"></i>'
      +     '<span class="p-row-main"><span class="p-title">Ask about this report</span></span>'
      +     '<i class="fa-solid fa-chevron-right p-row-go" aria-hidden="true"></i>'
      +   '</button>'
      +   (myOpenAppeal
          ? '<div class="p-row"><i class="fa-solid fa-scale-balanced p-row-ico is-warn" aria-hidden="true"></i>'
            + '<span class="p-row-main"><span class="p-title">Your appeal is with the panel</span>'
            + '<span class="p-caption">The decision will appear below, with the panel\u2019s reason.</span></span></div>'
          : rep.appeal && rep.appeal.open
          ? '<button type="button" class="p-row" data-appeal="' + esc(rep.id) + '">'
            + '<i class="fa-solid fa-scale-balanced p-row-ico" aria-hidden="true"></i>'
            + '<span class="p-row-main"><span class="p-title">Appeal a mark</span></span>'
            + '<span class="p-caption">' + esc(rep.appeal.days_left) + ' '
            + plural(rep.appeal.days_left, 'day', 'days') + ' left</span>'
            + '<i class="fa-solid fa-chevron-right p-row-go" aria-hidden="true"></i></button>'
          : '<div class="p-row"><i class="fa-solid fa-scale-balanced p-row-ico" aria-hidden="true"></i>'
            + '<span class="p-row-main"><span class="p-title">Appeal a mark</span>'
            + '<span class="p-caption">The three-month window has closed. The office can still help.</span>'
            + '</span></div>')
      + '</div></div>'

      + ((rep.my_appeals || []).length
          ? '<div class="p-card"><h2 class="p-label">Your appeals on this report</h2>'
            + '<div class="p-gap-t"></div>'
            + rep.my_appeals.map(function (a) {
                var word = { open: 'With the panel', upheld: 'Upheld', declined: 'Declined', withdrawn: 'Withdrawn' }[a.status] || a.status;
                return '<div class="p-line"><span>' + esc(fmtDate(a.opened_at)) + ' · ' + esc(a.reason) + '</span>'
                  + '<span class="p-chip ' + (a.status === 'upheld' ? 'is-good' : a.status === 'open' ? 'is-warn' : '')
                  + '">' + esc(word) + '</span></div>'
                  + (a.outcome_note ? '<p class="p-caption">Decision' + (a.closed_at ? ', ' + esc(fmtDate(a.closed_at)) : '') + ': ' + esc(a.outcome_note) + '</p>' : '');
              }).join('')
            + '</div>'
          : '')
      + '</section>';
  }

  /* ── 4 · Fees — ONE screen for the family (2026-11) ──────────────────────

     It used to be "Finance" for ONE child at a time: Home summed what the
     family owed, then the Pay button landed on one child and the other
     balance, plan, receipts and the transfer being checked were a switch
     away. A two-child household is the DEFAULT here, so the screen is the
     household's: the family total, then each child's invoices in turn (every
     control the invoice card already had — pay online, the plan and its next
     instalment, report a bank transfer, question it, a code), then every
     receipt across the children, then the help and the rules.

     Nothing new on the server: one `GET /api/parent/fees?student_id=` per
     child (the same statement, the same scope check — a child whose fees
     another guardian handles says so in a sentence), fetched together. The
     total is the server's own (`mam_fee_owed_headline`, on the dashboard
     payload), never summed here across currencies. */

  var FEES_FAIL = 'Could not load the statement.';

  function failed(msg) {
    /* A failure is not an absence: it says what went wrong, it is an alert,
       and it carries the way back. */
    return '<div class="p-empty is-error" role="alert"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>'
      + '<p>' + msg + '</p><button type="button" class="p-outline" data-retry>Try again</button></div>';
  }

  function firstName(n) { return String(n || '').split(/\s+/)[0] || 'your child'; }

  /* Where a child's fees stand, in words, for the family list. */
  function feeState(r) {
    if (!r) return 'Could not load';
    if (r.scope_denied) return 'Handled by another guardian';
    var live = (r.invoices || []).filter(function (i) { return i.status === 'issued' || i.status === 'part_paid'; });
    if (!live.length) return 'Nothing outstanding';
    var over = live.filter(function (i) { return i.overdue_days != null; })[0];
    var checking = live.some(function (i) { return (i.claims || []).some(function (k) { return k.status === 'pending'; }); });
    var parts = [];
    if (over) parts.push('Overdue ' + over.overdue_days + ' ' + plural(over.overdue_days, 'day', 'days'));
    else if (live[0].due_on) parts.push('Due ' + fmtDate(live[0].due_on));
    if (checking) parts.push('a transfer is being checked');
    if (live.length > 1) parts.push(live.length + ' invoices');
    return parts.join(' · ');
  }

  function renderFinance() {
    if (!S.children.length) { paint(h1('Fees') + empty('credit-card', 'No children are linked to your account yet.')); return; }
    var kids = S.children.slice();
    var names = kids.map(function (c) { return firstName(c.student_name); });
    var sub = kids.length > 1
      ? 'Every invoice for ' + esc(names.slice(0, -1).join(', ') + ' and ' + names[names.length - 1])
      : 'Every invoice for ' + esc(kids[0].student_name);
    paint(h1('Fees', sub) + loading('Loading your fees…'));

    Promise.all(kids.map(function (c) {
      return API.request('parent/fees?student_id=' + encodeURIComponent(c.student_id), { method: 'GET' })
        .then(function (r) { return { c: c, r: r }; }, function (err) { return { c: c, err: err }; });
    })).then(function (rows) {
      if (S.screen !== 'finance') return;
      var ok = rows.filter(function (x) { return x.r && !x.r.scope_denied; });
      if (!rows.some(function (x) { return x.r; })) {
        paint(h1('Fees') + failed(esc(P.errText ? P.errText(rows[0].err, FEES_FAIL) : FEES_FAIL)));
        return;
      }
      var any = ok[0] ? ok[0].r : rows.filter(function (x) { return x.r; })[0].r;
      S.bank = any.bank || null;
      S.online = any.online_pay !== false;
      var out = [];

      /* 1 · The household's position. The figure is the server's combined
         total (one per currency); each child is a row that takes the reader
         to that child's invoices below, with where they stand in words. */
      var owed = (S.dash && S.dash.owed) || [];
      out.push('<section class="p-card is-flush" aria-labelledby="feesTotal">'
        + '<div class="p-fees-total"><h2 class="p-label" id="feesTotal">'
        + (owed.length ? 'Outstanding' : 'Your fees') + '</h2>'
        + (owed.length
            ? owed.map(function (o) { return '<div class="p-fig p-money">' + esc(o.display) + '</div>'; }).join('')
            : '<p class="p-title p-gap-t">Nothing is outstanding. Thank you.</p>')
        + '</div>'
        + (rows.length > 1 || owed.length ? '<div class="p-rows">' + rows.map(function (x) {
            var r = x.r, due = r && !r.scope_denied && r.owed_minor > 0;
            return '<button type="button" class="p-row" data-fees-jump="' + esc(x.c.student_id) + '">'
              + '<div class="p-avatar is-sm" aria-hidden="true">' + esc(initials(x.c.student_name)) + '</div>'
              + '<span class="p-row-main"><span class="p-title">' + esc(x.c.student_name) + '</span>'
              + '<span class="p-caption">' + esc(feeState(r)) + '</span></span>'
              + '<span class="p-num p-strong">' + (due ? esc(r.owed) : '') + '</span>'
              + '<i class="fa-solid fa-chevron-down p-row-go" aria-hidden="true"></i></button>';
          }).join('') + '</div>' : '')
        + '</section>');

      /* 2 · Each child, in turn: their invoices with every control on them. */
      rows.forEach(function (x) {
        var c = x.c, r = x.r;
        var body;
        if (!r) {
          body = '<div class="p-notice is-bad" role="alert"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>'
            + esc(P.errText ? P.errText(x.err, FEES_FAIL) : FEES_FAIL) + '</span></div>';
        } else if (r.scope_denied) {
          body = '<div class="p-notice"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>'
            + esc(firstName(c.student_name)) + '’s fees are handled by another guardian’s account, so they are not shown here.</span></div>';
        } else {
          var live = (r.invoices || []).filter(function (i) { return i.status === 'issued' || i.status === 'part_paid'; });
          body = live.length
            ? live.map(function (inv) { return invoiceCard(inv); }).join('')
            : '<div class="p-notice is-good"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>Nothing is outstanding for '
              + esc(firstName(c.student_name)) + '.</span></div>';
        }
        out.push('<section class="p-fees-child p-stack" id="fees-' + esc(c.student_id) + '" aria-labelledby="feesH' + esc(c.student_id) + '">'
          + '<h2 class="p-h2" id="feesH' + esc(c.student_id) + '" tabindex="-1">' + esc(c.student_name) + '</h2>'
          + body + '</section>');
      });

      /* 3 · Every receipt, across the children, newest first. An office
         acknowledgement is NOT here — it is not a receipt and says so on the
         invoice it belongs to. */
      var receipts = [];
      ok.forEach(function (x) { (x.r.receipts || []).forEach(function (p) { receipts.push({ p: p, c: x.c }); }); });
      receipts.sort(function (a, b) { return String(b.p.at || '').localeCompare(String(a.p.at || '')); });
      if (receipts.length) {
        out.push('<section class="p-card is-flush"><div class="p-card-head"><h2 class="p-label">Receipts</h2></div><div class="p-rows">'
          + receipts.map(function (x) {
              var p = x.p;
              return '<div class="p-row"><span class="p-row-main">'
                + '<span class="p-title p-num">' + esc(p.amount) + '</span>'
                + '<span class="p-caption">' + esc(x.c.student_name) + ' · ' + esc(p.purpose)
                + ' · ' + esc(fmtDate(p.at))
                + (p.charged ? ' · charged ' + esc(p.charged) : '')
                + (p.unpriced ? ' · not converted' : '') + '</span></span>'
                + '<span class="p-chip is-good">Paid</span></div>';
            }).join('')
          + '</div></section>');
      }

      /* 4 · Help and the rules: aid, withdrawal, the assurance, reminders. */
      var help = ['<button type="button" class="p-row" data-screen="bursary">'
        + '<i class="fa-solid fa-hand-holding-dollar p-row-ico" aria-hidden="true"></i>'
        + '<span class="p-row-main"><span class="p-title">Apply for a bursary</span>'
        + '<span class="p-caption">Assessed on household income; an award shows on the invoice as a credit</span></span>'
        + '<i class="fa-solid fa-chevron-right p-row-go" aria-hidden="true"></i></button>'];
      out.push('<section class="p-card is-flush"><div class="p-card-head"><h2 class="p-label">Help with fees</h2></div>'
        + '<div class="p-rows">' + help.join('') + '</div>'
        + (any.refund_rule
            ? '<div class="p-card-foot"><h3 class="p-title">If you withdraw a child</h3>'
              + '<p class="p-body p-gap-t">Refunds follow the published week-by-week table. '
              + (any.refund_rule.percent != null
                  ? 'Today, ' + (any.refund_rule.week ? 'week ' + esc(any.refund_rule.week) + ', ' : '')
                    + 'a withdrawal would refund <strong>' + esc(any.refund_rule.percent) + '%</strong>. '
                  : '')
              + 'Lagos time decides the date.</p></div>'
            : '')
        + '</section>');
      out.push('<div class="p-notice is-good"><i class="fa-solid fa-shield-heart" aria-hidden="true"></i>'
        + '<span>' + esc(any.assurance || '') + '</span></div>');
      if (any.dunning) {
        out.push('<p class="p-caption">Reminders go out on the due date and again after '
          + esc((any.dunning.reminder_days || []).slice(1).join(' and ')) + ' days, then there is a '
          + esc(any.dunning.grace_days) + '-day grace window. After that the next step is '
          + esc(any.dunning.next_step) + ' — never a hold on your child’s lessons.</p>');
      }

      paint(h1('Fees', sub) + '<div class="p-stack">' + out.join('') + '</div>');

      /* Arriving for one child ("Fees for Ada" on Children, a Pay row on
         Home): bring that child's invoices into view. The scroll only — the
         screen's heading keeps the focus it was given on paint. */
      if (S.feesJump && kids.length > 1) {
        var sec = document.getElementById('fees-' + S.feesJump);
        if (sec && sec.scrollIntoView) sec.scrollIntoView({ block: 'start' });
      }
      S.feesJump = null;
    }).catch(function (err) {
      paint(h1('Fees') + failed(esc(P.errText ? P.errText(err, FEES_FAIL) : FEES_FAIL)));
    });
  }

  function invoiceCard(inv) {
    var lines = (inv.lines || []).map(function (l) {
      return '<div class="p-line"><span>' + esc(l.label) + '</span><b>' + esc(l.amount) + '</b></div>'
        + (l.waiver
            ? '<div class="p-line"><span>&nbsp;&nbsp;waived · ' + esc(l.waiver_reason || '') + '</span>'
              + '<b class="is-credit">−' + esc(l.waiver) + '</b></div>'
            : '');
    }).join('');
    var credits = (inv.credits || []).map(function (cr) {
      return '<div class="p-line"><span>' + esc(cr.kind === 'bursary' ? 'Bursary' : 'Scholarship')
        + '</span><b class="is-credit">−' + esc(cr.amount) + '</b></div>';
    }).join('');
    var sibling = inv.sibling
      ? '<div class="p-line"><span>Sibling discount</span><b class="is-credit">−' + esc(inv.sibling) + '</b></div>'
      : '';

    var overdue = inv.overdue_days != null;
    /* h3: on the family Fees screen each invoice sits under its child's h2. */
    return '<section class="p-card' + (overdue ? ' is-urgent' : '') + '">'
      + '<h3 class="p-label' + (overdue ? ' is-bad' : '') + '">'
      + (overdue ? 'Overdue ' + esc(inv.overdue_days) + ' ' + plural(inv.overdue_days, 'day', 'days') : 'Due now')
      + '</h3>'
      + '<div class="p-fig p-money-lg">' + esc(inv.due) + '</div>'
      + '<p class="p-caption p-lead">' + esc(inv.ref) + ' · ' + esc(P.termName ? P.termName(inv.term_label) : inv.term_label)
      + (inv.due_on ? ' · due ' + esc(fmtDate(inv.due_on)) : '') + '</p>'
      + lines + credits + sibling
      + '<div class="p-line"><span class="p-strong">Total</span><b>' + esc(inv.total) + '</b></div>'
      /* The contrast is the real one: the gross this invoice started from, and
         what aid and discounts took off it — nothing invented, no "was" price. */
      + (inv.reduced_by ? '<p class="p-caption">Before aid and discounts: ' + esc(inv.gross) + '. Reduced by ' + esc(inv.reduced_by) + '.</p>' : '')
      + (inv.paid_so_far ? '<div class="p-line"><span>Paid so far</span><b>' + esc(inv.paid_so_far) + '</b></div>' : '')

      /* The charge, and the two rates kept apart. The FROZEN rate is what an audit
         reconciles against; the LIVE one is what the gateway is about to take, and
         it is labelled an estimate because the rate it settles at is the payment's
         own. Conflating them is how a May statement disagrees with itself. */
      /* Only when the card can actually take the money: with online payment
         off nobody is "charged" a gateway estimate — the family pays the
         invoice figure by transfer. */
      + (inv.charge && S.online !== false
          ? '<div class="p-notice p-gap-t"><i class="fa-solid fa-circle-info" aria-hidden="true"></i>'
            + '<span>You will be charged <strong>' + esc(inv.charge.amount) + '</strong>. The '
            + esc(inv.due) + ' is the amount owed; this figure uses today’s rate of '
            + esc(inv.charge.rate_label) + ' and is an estimate until the payment clears.'
            /* ⚠️ Only when the two rates DIFFER. The frozen rate is what the
               invoice was issued at and today's is what the estimate uses;
               when they are the same the sentence printed "₦1,500 to $1"
               twice in four lines, which reads as a fault rather than as
               reassurance. */
            + (inv.frozen_rate_label && inv.frozen_rate_label !== inv.charge.rate_label
                ? ' This invoice was issued at ' + esc(inv.frozen_rate_label) + '.' : '')
            + '</span></div>'
          : '')

      /* A transfer the family reported is still being checked: say so ABOVE the
         Pay button, or the likeliest next thing is the same money sent twice. */
      + ((inv.claims || []).some(function (k) { return k.status === 'pending'; })
          ? '<div class="p-notice p-gap-t"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i><span>You reported a transfer for this invoice. '
            + 'The office is checking it against the bank statement — please wait for that before paying again.</span></div>'
          : '')
      /* With online payment off, a Pay button and Card/Transfer/USSD promise a
         checkout that cannot open; the bank details and the slip upload are
         the way to pay, shown at once. */
      + (S.online === false
          ? offlinePayBlock(inv)
          : '<button type="button" class="p-action is-pay" data-pay="' + esc(inv.id) + '">'
            + '<i class="fa-solid fa-lock" aria-hidden="true"></i>Pay '
            + esc(inv.charge ? inv.charge.amount : inv.due) + '</button>'
            + '<div class="p-methods"><span>Card</span><span>Transfer</span><span>USSD</span></div>')
      + (inv.plan
          ? '<div class="p-card-foot"><h3 class="p-label">' + (inv.plan.approved === false
                ? 'Payment plan requested — the office will confirm the dates' : 'Your payment plan') + '</h3>'
            + inv.plan.schedule.map(function (i) {
                return '<div class="p-line"><span>Instalment ' + esc(i.seq) + ' · ' + esc(fmtDate(i.due_on))
                  + '</span><b>' + esc(i.amount) + '</b>'
                  + (i.status === 'paid' ? ' <span class="p-chip is-good">Paid</span>' : '') + '</div>';
              }).join('')
            /* Only an AGREED plan offers its next instalment: a requested one is
               a proposal, and paying against it would read as the office having
               accepted dates it has not. Never more than what is owed — the
               server refuses that too, but the button should not offer it. */
            + (function () {
                if (inv.plan.approved !== true || S.online === false) return '';
                var next = inv.plan.schedule.filter(function (i) { return i.status !== 'paid'; })[0];
                if (!next || !(next.amount_minor > 0) || next.amount_minor >= inv.due_minor) return '';
                return '<button type="button" class="p-action is-alt" data-pay="' + esc(inv.id)
                  + '" data-amount="' + esc(next.amount_minor) + '">Pay instalment ' + esc(next.seq)
                  + ' · ' + esc(next.amount) + '</button>';
              })()
            + '</div>'
          : '<button type="button" class="p-action is-alt" data-plan="' + esc(inv.id) + '">'
            + 'Pay in 3 instalments instead' + (inv.plan_preview
              ? ' · ' + (inv.plan_preview.same ? '3 × ' + esc(inv.plan_preview.each) : esc(inv.plan_preview.first) + ', then 2 × ' + esc(inv.plan_preview.each))
                + ', same total ' + esc(inv.plan_preview.total) : '') + '</button>')
      + (S.online === false ? '' : transferBlock(inv))
      + queryBlock(inv)
      + '</section>';
  }

  /* Question an invoice, propose a different amount or instalments, or use a
     discount code (fee-review.php). The office answers on this card; a
     counter-offer is accepted or declined here too. Reminders stop while a
     question is open, and the card says so. */
  var QUERY_WORDS = { open: 'Waiting for the office', answered: 'Answered', accepted: 'Agreed', countered: 'The office made an offer', declined: 'Not agreed', withdrawn: 'Withdrawn' };
  function queryBlock(inv) {
    var qs = inv.queries || [];
    var open = qs.some(function (q) { return q.status === 'open' || q.status === 'countered'; });
    var rows = qs.map(function (q) {
      return '<div class="p-row"><span class="p-row-main"><span class="p-title">' + esc(q.message) + '</span>'
        + '<span class="p-caption">' + (q.proposed ? 'You proposed ' + esc(q.proposed) + '. ' : '') + (q.instalments ? 'You proposed ' + esc(q.instalments) + ' instalments. ' : '')
        + (q.reply ? 'The office: ' + esc(q.reply) : '') + '</span>'
        + (q.status === 'countered'
            ? '<span class="p-caption"><strong>Offer: ' + (q.counter ? esc(q.counter) : '') + (q.counter_instalments ? ' ' + esc(q.counter_instalments) + ' instalments' : '') + '</strong></span>'
              + '<span class="p-actions"><button type="button" class="p-action" data-qrespond="' + esc(q.id) + '" data-accept="1">Accept the offer</button>'
              + '<button type="button" class="p-action p-outline" data-qrespond="' + esc(q.id) + '" data-accept="0">Decline</button></span>'
            : '') + '</span>'
        + '<span class="p-chip' + (q.status === 'accepted' ? ' is-good' : '') + '">' + esc(QUERY_WORDS[q.status] || q.status) + '</span></div>';
    }).join('');
    return '<div class="p-card-foot">'
      + (rows ? '<h3 class="p-label">What you asked</h3><div class="p-rows">' + rows + '</div>' : '')
      + (open ? '<p class="p-caption">Reminders about this invoice are paused until the office has answered.</p>'
        : '<details class="p-gap-t"><summary class="p-label">Question this invoice</summary>'
          + '<div class="p-field p-gap-t"><label for="qk' + inv.id + '">What would you like?</label><select id="qk' + inv.id + '">'
          + '<option value="question">To ask a question</option><option value="amount">To pay a different amount</option><option value="plan">To pay in instalments</option></select></div>'
          + '<div class="p-field"><label for="qm' + inv.id + '">Tell the office</label><textarea id="qm' + inv.id + '" maxlength="3000"></textarea></div>'
          + '<div class="p-field"><label for="qa' + inv.id + '">Total you propose (if a different amount)</label><input id="qa' + inv.id + '" inputmode="decimal"></div>'
          + '<div class="p-field"><label for="qi' + inv.id + '">Instalments (2 to 6, if paying in parts)</label><input id="qi' + inv.id + '" type="number" min="2" max="6"></div>'
          + '<button type="button" class="p-action p-outline" data-qsend="' + esc(inv.id) + '">Send to the office</button></details>')
      + '<details class="p-gap-t"><summary class="p-label">Have a discount code?</summary>'
      + '<div class="p-field p-gap-t"><label for="qc' + inv.id + '">Code</label><input id="qc' + inv.id + '" maxlength="24" autocapitalize="characters"></div>'
      + '<button type="button" class="p-action p-outline" data-qcode="' + esc(inv.id) + '">Use the code</button></details>'
      + '</div>';
  }

  /* "I paid by bank transfer." Most families pay this way, and the bank details
     used to say "email the proof" with nothing on the screen to show it had
     arrived. The report is a CLAIM: nothing is credited until the office has
     seen the money on the statement, and the card says which state it is in. */
  var CLAIM_WORDS = { pending: 'Being checked', verified: 'Received', rejected: 'Not confirmed' };
  var CLAIM_SAYS  = { pending: 'The office is checking it against the bank statement.', verified: 'On the account.', rejected: '' };
  /* Recorded at the office (cash at the desk, a deposit, POS): a second member
     of staff checks it before it counts, and the family is told which stage. */
  var OFFICE_SAYS = { pending: 'Recorded at the office; a second member of staff checks it before it counts.', verified: 'Checked and on the account.', rejected: '' };
  var METHOD_WORDS = { transfer: 'Transfer', deposit: 'Bank deposit', pos: 'Card (POS)', cash: 'Cash' };
  function claimWhat(k) {
    return k.office ? ((METHOD_WORDS[k.method] || 'Payment') + ' paid') : 'Transfer sent';
  }
  /* `noOpener`: the offline block already has the report form open below the
     bank details, so an "I paid by bank transfer" button there was a second,
     dead route to the same form — MEASURED, both rendered on one invoice. */
  function transferBlock(inv, noOpener) {
    var claims = inv.claims || [];
    /* The receipts list's row shape, which wraps: a .p-line put the chip beside
       the sentence and squeezed the sentence into a column one word wide. */
    var rows = claims.map(function (k) {
      return '<div class="p-row"><span class="p-row-main">'
        + '<span class="p-title p-num">' + esc(k.amount) + '</span>'
        + '<span class="p-caption">' + esc(claimWhat(k)) + ' ' + esc(fmtDate(k.paid_on)) + '. '
        + esc(k.status === 'rejected' ? (k.reject_reason || '') : (k.office ? (OFFICE_SAYS[k.status] || '') : (CLAIM_SAYS[k.status] || '')))
        + (k.status === 'verified' && k.receipt_no ? ' Receipt ' + esc(k.receipt_no) + '.' : (k.status === 'pending' && k.ack_no ? ' Acknowledgement ' + esc(k.ack_no) + ' — not a receipt.' : ''))
        + '</span></span>'
        + '<span class="p-chip' + (k.status === 'verified' ? ' is-good' : k.status === 'rejected' ? ' is-bad' : '') + '">'
        + esc(CLAIM_WORDS[k.status] || k.status) + '</span></div>';
    }).join('');
    var waiting = claims.some(function (k) { return k.status === 'pending'; });
    return (rows ? '<div class="p-card-foot"><h3 class="p-label">Payments by transfer, deposit or cash</h3><div class="p-rows">' + rows + '</div></div>' : '')
      + (waiting || noOpener ? ''
         : '<div data-transfer-slot="' + esc(inv.id) + '"><button type="button" class="p-action p-outline" data-transfer-open="'
           + esc(inv.id) + '" data-due="' + esc(inv.due_minor) + '">I paid by bank transfer</button></div>');
  }

  /* Online payment off: pay by transfer. The account first, then the report
     form open (unless one is already being checked, which says so above). */
  function offlinePayBlock(inv) {
    var b = S.bank || {};
    var claims = inv.claims || [];
    var waiting = claims.some(function (k) { return k.status === 'pending'; });
    return '<div class="p-card-foot"><h3 class="p-label">Pay by bank transfer</h3>'
      + (b.account_number
          ? '<p class="p-body p-gap-t">' + esc(b.account_name) + ' · ' + esc(b.bank) + ' · <span class="p-num">' + esc(b.account_number) + '</span></p>'
            + '<p class="p-caption">Send ' + esc(inv.due) + ' and put <span class="p-num">' + esc(inv.ref || '') + '</span> as the narration.</p>'
          : '<p class="p-caption p-gap-t">Ask the academy office for the account to pay into.</p>')
      + '</div>'
      + (claims.length ? transferBlock(inv, true) : '')
      + (waiting ? '' : '<div data-transfer-slot="' + esc(inv.id) + '">' + transferForm(inv.id, inv.due_minor) + '</div>');
  }

  function transferForm(invId, dueMinor) {
    var b = S.bank || {};
    var today = new Date().toISOString().slice(0, 10);
    var due = (Number(dueMinor) / 100).toFixed(2);
    return '<div class="p-card-foot"><h3 class="p-label">Tell us about your transfer</h3>'
      + (b.account_number ? '<p class="p-caption p-gap-t">The academy\u2019s account: ' + esc(b.account_name) + ' · '
          + esc(b.bank) + ' · <span class="p-num">' + esc(b.account_number) + '</span></p>' : '')
      + '<div class="p-field p-gap-t"><label for="tfAmt' + invId + '">Amount you sent</label>'
      + '<input id="tfAmt' + invId + '" inputmode="decimal" value="' + esc(due) + '"></div>'
      + '<div class="p-field"><label for="tfOn' + invId + '">Date of the transfer</label>'
      + '<input id="tfOn' + invId + '" type="date" max="' + today + '" value="' + today + '"></div>'
      + '<div class="p-field"><label for="tfRef' + invId + '">Transaction reference or session ID, from the slip or the bank alert</label>'
      + '<input id="tfRef' + invId + '" autocomplete="off"></div>'
      + '<div class="p-field"><label for="tfBank' + invId + '">Bank you sent it from</label>'
      + '<input id="tfBank' + invId + '" autocomplete="off"></div>'
      + '<div class="p-field"><label for="tfName' + invId + '">Name on that account</label>'
      + '<input id="tfName' + invId + '" autocomplete="name"></div>'
      + '<div class="p-field"><label for="tfFile' + invId + '">Photo or PDF of the slip, receipt or alert</label>'
      + '<input id="tfFile' + invId + '" type="file" accept="image/jpeg,image/png,image/webp,application/pdf"></div>'
      + '<div class="p-field"><label for="tfNote' + invId + '">Anything the office should know (optional)</label>'
      + '<input id="tfNote' + invId + '" autocomplete="off"></div>'
      + '<p class="p-caption">We check it against the bank statement, usually within a day, and email you either way. '
      + 'Nothing about your child\u2019s lessons or report waits on it.</p>'
      + '<button type="button" class="p-action" data-transfer-send="' + esc(invId) + '">Send to the office</button></div>';
  }

  /* ── 5 · Consents ──────────────────────────────────────────────────────── */

  function renderConsents() {
    var c = selectedChild();
    if (!c) { paint(h1('Consents & forms') + empty('file-signature', 'No children are linked to your account yet.')); return; }
    if (!allows(c, 'consents')) {
      paint(h1('Consents & forms')
        + empty('lock', 'Consents are held by the guardian with <strong>Full access</strong> for '
          + esc(c.student_name) + '. The academy office can change who that is.'));
      return;
    }
    paint(h1('Consents & forms',
      'What you have agreed to, and when. You can withdraw any of these at any time.')
      + loading('Loading consents…'));

    /* The consent itself, and its history (v127): each change, when, by whom. */
    var hist = API.request('parent/consent?student_id=' + encodeURIComponent(c.student_id), { method: 'GET' })
      .then(function (r) { return r.history || []; }, function () { return null; });
    Promise.all([API.request('parent/child?student_id=' + encodeURIComponent(c.student_id), { method: 'GET' }), hist])
      .then(function (both) {
        var d = both[0], history = both[1];
        var con = d.consent || {};
        var lastOf = {};
        (history || []).forEach(function (h) { if (!lastOf[h.purpose]) lastOf[h.purpose] = h; });
        var items = [
          { key: 'photo', icon: 'camera', title: 'Photography at academy events',
            blurb: 'Photographs of ' + esc(c.student_name) + ' performing, used in the academy’s own '
                 + 'newsletter and website. Not shared with anyone else and not used for advertising.',
            note: 'Saying no changes nothing else about the event — ' + esc(c.student_name) + ' still performs.' },
          { key: 'media', icon: 'video', title: 'Recording online lessons',
            blurb: 'Recordings are kept for the term and seen only by ' + esc(c.student_name)
                 + ', you, and their instructor.',
            note: '' },
          { key: 'data', icon: 'shield-halved', title: 'Holding ' + esc(c.student_name) + '’s personal data',
            blurb: 'Reconfirmed each session while they are under 18.',
            note: '' }
        ];
        var cards = items.map(function (it) {
          var v = con[it.key];
          /* null = not answered yet: shown as a question, never as "Declined". */
          var decided = v === true || v === 1 || v === false || v === 0;
          var yes = v === true || v === 1;
          /* An unanswered consent is a QUESTION, not an alarm: it is optional and
             saying no changes nothing else (parent/dashboard.php). Red and
             "urgent" on it was pressure dressed as a warning (2026-12 audit). */
          return '<section class="p-card">'
            + '<div class="p-who"><i class="fa-solid fa-' + esc(it.icon)
            +   ' p-row-ico ' + (decided && yes ? 'is-good' : '') + '" aria-hidden="true"></i>'
            +   '<span class="p-who-main"><span class="p-title">' + it.title + '</span></span></div>'
            + '<p class="p-body p-gap-t">' + it.blurb + '</p>'
            + (!decided ? '<p class="p-caption p-gap-t">Not answered yet. It is your choice, and your answer changes nothing else about your child’s place.</p>' : '')
            + (decided
                ? '<p class="p-caption p-gap-t">' + (yes ? 'Agreed' : 'Declined')
                  + (lastOf[it.key] ? ' ' + esc(fmtDate(lastOf[it.key].at)) : (con.updated_at ? ' ' + esc(fmtDate(con.updated_at)) : '')) + '.</p>'
                  + '<button type="button" class="p-ghost p-gap-t" data-consent="' + esc(it.key)
                  + '" data-consent-value="' + (yes ? '0' : '1') + '">'
                  + (yes ? 'Withdraw this' : 'Change to yes') + '</button>'
                : '<div class="p-choice p-gap-t">'
                  + '<button type="button" class="p-action" data-consent="' + esc(it.key) + '" data-consent-value="1">I agree</button>'
                  + '<button type="button" class="p-action p-outline" data-consent="' + esc(it.key) + '" data-consent-value="0">No, thank you</button>'
                  + '</div>')
            + (it.note ? '<p class="p-caption p-gap-t">' + it.note + '</p>' : '')
            + '</section>';
        });

        cards.push('<section class="p-card"><div class="p-who">'
          + '<i class="fa-solid fa-file-contract p-row-ico" aria-hidden="true"></i>'
          + '<span class="p-who-main"><span class="p-title">Enrolment agreement</span></span></div>'
          + '<p class="p-body p-gap-t">The fee schedule, the refund table and the complaints route. '
          + 'The safeguarding policy and the academy’s Designated Safeguarding Officer are named in it.</p>'
          + '<button type="button" class="p-ghost p-gap-t" data-screen="safeguarding">Who to tell</button>'
          + '</section>');

        if (history && history.length) {
          cards.push('<section class="p-card is-quiet"><h2 class="p-title">History</h2>'
            + history.slice(0, 12).map(function (h) {
                return '<div class="p-line"><span>' + esc(h.label) + ': ' + (h.granted ? 'agreed' : 'withdrawn or declined')
                  + (h.by ? ' by ' + esc(h.by) : '') + '</span><span class="p-caption">' + esc(fmtDate(h.at)) + '</span></div>';
              }).join('')
            + '</section>');
        } else if (history === null) {
          cards.push('<p class="p-caption">The history could not be loaded just now. Your answers above are current.</p>');
        }
        paint(h1('Consents & forms',
          'What you have agreed to, and when. You can withdraw any of these at any time.')
          + '<div class="p-stack-sm">' + cards.join('') + '</div>');
      })
      .catch(function (err) {
        paint(h1('Consents & forms')
          + empty('triangle-exclamation', esc(P.errText ? P.errText(err, 'Could not load consents.') : 'Could not load consents.')));
      });
  }

  /* ── 6 · Messages ──────────────────────────────────────────────────────── */

  function renderMessages() {
    paint(h1('Messages') + loading('Loading your messages…'));
    API.request('parent/threads', { method: 'GET' }).then(function (r) {
      var out = [];
      if ((r.threads || []).length) {
        r.threads.forEach(function (t) {
          out.push('<button type="button" class="p-card is-thread" data-thread="' + esc(t.id) + '">'
            + '<div class="p-line"><span class="p-title">' + esc(t.last ? t.last.author : t.subject) + '</span>'
            + '<span class="p-caption">' + esc(fmtDate(t.at)) + '</span></div>'
            + '<p class="p-body p-gap-t">' + esc(t.last ? t.last.body : t.subject) + '</p>'
            + '<p class="p-caption">' + esc(t.subject) + ' · about ' + esc(t.student_name)
            + (t.unread ? ' · <span class="p-chip is-accent">New</span>' : '') + '</p>'
            + '</button>');
        });
      } else {
        out.push(empty('comments', 'No messages yet. When an instructor or the office writes to you '
          + 'about one of your children, it will appear here.'));
      }

      out.push('<button type="button" class="p-action" data-new-thread="1">'
        + '<i class="fa-solid fa-pen" aria-hidden="true"></i>Write to the academy</button>');

      // How we reach you, and the sentence that makes the toggles safe.
      var ch = r.channels || {};
      out.push('<section class="p-card is-quiet"><h2 class="p-title">How we reach you</h2>'
        + '<div class="p-gap-t"></div>'
        + ['whatsapp', 'email', 'sms'].map(function (k) {
            var on = !!ch[k];
            var label = k === 'whatsapp' ? 'WhatsApp' : k === 'sms' ? 'SMS' : 'Email';
            return '<button type="button" class="p-switch" role="switch" aria-checked="' + (on ? 'true' : 'false')
              + '" data-channel="' + k + '"><span>' + label + '</span>'
              + '<span class="p-track" aria-hidden="true"></span></button>';
          }).join('')
        + '<p class="p-caption p-gap-t">Anything about safeguarding or money reaches you on every '
        + 'channel we can use, whatever these settings say.</p>'
        + '</section>');

      paint(h1('Messages') + '<div class="p-stack-sm">' + out.join('') + '</div>');
    }).catch(function (err) {
      paint(h1('Messages')
        + empty('triangle-exclamation', esc(P.errText ? P.errText(err, 'Could not load your messages.') : 'Could not load your messages.')));
    });
  }

  function renderThread(id) {
    paint(backTo('messages', 'Messages') + loading('Loading the conversation…'));
    API.request('parent/threads?id=' + encodeURIComponent(id), { method: 'GET' }).then(function (r) {
      var t = r.thread;
      paint(backTo('messages', 'Messages')
        + h1(t.subject, 'About ' + esc(t.student_name)
            + ' · ' + esc(t.participants.map(function (p) { return p.name; }).join(', ')))
        + '<div class="p-stack-sm">'
        + t.messages.map(function (m) {
            return '<div class="p-card' + (m.author_role === 'guardian' ? ' is-quiet' : ' is-thread') + '">'
              + '<div class="p-line"><span class="p-title">' + esc(m.author_name) + '</span>'
              + '<span class="p-caption">' + esc(fmtDateTime(m.created_at)) + '</span></div>'
              + '<p class="p-body p-gap-t">' + esc(m.body) + '</p></div>';
          }).join('')
        + (t.status === 'open'
            ? '<div class="p-card"><label class="p-field" for="replyBody">'
              + '<span class="p-sr">Your reply</span></label>'
              + '<div class="p-field"><label for="replyBody">Your reply</label>'
              + '<textarea id="replyBody" data-reply-for="' + esc(t.id) + '"></textarea></div>'
              + '<button type="button" class="p-action" data-reply="' + esc(t.id) + '">Send</button></div>'
            : '<div class="p-notice"><i class="fa-solid fa-circle-check" aria-hidden="true"></i>'
              + '<span>This conversation has been closed. The office can reopen it.</span></div>')
        + '</div>');
    }).catch(function (err) {
      paint(backTo('messages', 'Messages')
        + empty('triangle-exclamation', esc(P.errText ? P.errText(err, 'Could not load the conversation.') : 'Could not load the conversation.')));
    });
  }

  /* ── More-sheet destinations ────────────────────────────────────────────── */

  function renderMakeup() {
    var c = selectedChild();
    if (!c) { paint(h1('Make-up lessons') + empty('ticket', 'No children are linked to your account yet.')); return; }
    paint(h1('Make-up lessons') + loading('Loading credits…'));
    API.request('parent/makeup?student_id=' + encodeURIComponent(c.student_id), { method: 'GET' })
      .then(function (r) {
        if (r.scope_denied) {
          paint(h1('Make-up lessons')
            + empty('lock', 'Your access for ' + esc(c.student_name) + ' is set to billing only. '
              + 'Make-up lessons are part of the timetable.')
            + '<div class="p-gap-t"></div>' + policyCard(r.policy));
          return;
        }
        paint(h1('Make-up lessons', 'For ' + esc(c.student_name))
          + '<div class="p-stack">'
          + '<section class="p-card"><div class="p-kpis">'
          +   '<div class="p-kpi"><b>' + esc(r.available) + '</b><span>available now</span></div>'
          +   '<div class="p-kpi"><b>' + esc(r.allowance_left) + '</b><span>of your ' + esc(r.allowance) + '</span></div>'
          +   '<div class="p-kpi"><b>' + esc(r.academy_credits) + '</b><span>from us</span></div>'
          + '</div>'
          + '<p class="p-caption p-gap-t">The middle figure counts only the lessons <strong>you</strong> '
          + 'cancelled. Anything we cancelled is the third figure and never comes out of your allowance.</p>'
          + ((r.credits || []).length
              ? '<div class="p-card-foot">' + r.credits.map(function (cr) {
                  return '<div class="p-line"><span>' + esc(cr.reason.replace(/_/g, ' ')) + '</span>'
                    + '<span class="p-caption">expires ' + esc(fmtDate(cr.expires_on)) + '</span></div>';
                }).join('') + '</div>'
              : '<p class="p-body p-gap-t">No credits at the moment.</p>')
          + '</section>'
          + makeupBookCard(r)
          + policyCard(r.policy) + '</div>');
      })
      .catch(function (err) {
        paint(h1('Make-up lessons')
          + empty('triangle-exclamation', esc(P.errText ? P.errText(err, 'Could not load credits.') : 'Could not load credits.')));
      });
  }

  /* Book a make-up yourself: a class on the same course in another group, with
     a free seat. The server re-checks every rule when the button is pressed. */
  function makeupBookCard(r) {
    var booked = r.booked || [], opts = r.options || [];
    var h = '';
    if (booked.length) {
      h += '<section class="p-card"><h2 class="p-title">Booked</h2>'
        + booked.map(function (b) {
            return '<div class="p-line"><span>' + esc(b.title || b.cohort_title) + '</span>'
              + '<span class="p-caption">' + esc(fmtDateTime(b.scheduled_at)) + '</span></div>';
          }).join('') + '</section>';
    }
    if (!r.available) return h;
    h += '<section class="p-card"><h2 class="p-title">Book a make-up</h2>'
      + '<p class="p-caption">Classes on the same course in another group, with a seat free. Booking uses one credit, and the teacher is told.</p>';
    h += opts.length
      ? opts.map(function (o) {
          return '<div class="p-line p-gap-t"><span><span class="p-body">' + esc(o.title) + '</span><br><span class="p-caption">'
            + esc(fmtDateTime(o.scheduled_at) + (o.teacher ? ' · ' + o.teacher : '')) + '</span></span>'
            + '<button type="button" class="p-action p-outline" data-makeup-book="' + esc(o.session_id) + '">Book</button></div>';
        }).join('')
      : '<p class="p-body p-gap-t">No class has a seat free in the next few weeks. Ask the office and they will find one.</p>';
    return h + '</section>';
  }

  function policyCard(pol) {
    if (!pol) return '';
    return '<section class="p-card is-quiet"><h2 class="p-title">The rules, in full</h2>'
      + '<div class="p-gap-t"></div>'
      + (pol.rules || []).map(function (r) { return '<p class="p-body">· ' + esc(r) + '</p>'; }).join('')
      + '</section>';
  }

  function renderBursary() {
    var c = selectedChild();
    if (!c) { paint(h1('Apply for a bursary') + empty('hand-holding-dollar', 'No children are linked to your account yet.')); return; }
    paint(h1('Apply for a bursary') + loading('Loading…'));
    API.request('parent/bursary?student_id=' + encodeURIComponent(c.student_id), { method: 'GET' })
      .then(function (r) {
        var open = (r.applications || []).filter(function (a) {
          return a.status === 'submitted' || a.status === 'assessing';
        })[0];

        var body = '<div class="p-notice is-good"><i class="fa-solid fa-circle-info" aria-hidden="true"></i>'
          + '<span>' + esc(r.assurance || '') + '</span></div>';

        if (open) {
          body += '<section class="p-card"><h2 class="p-label">Your application</h2>'
            + '<p class="p-body p-gap-t">Submitted for ' + esc(c.student_name) + ' on the '
            + esc(open.band_label) + ' band. Status: <strong>' + esc(open.status) + '</strong>.</p>'
            + '<p class="p-caption p-gap-t">We will write to you when the committee has decided.</p></section>';
        } else {
          body += '<section class="p-card">'
            + '<h2 class="p-title">Which band describes your household?</h2>'
            + '<p class="p-body p-gap-t">We ask for a band rather than a written account of your '
            + 'circumstances. The table below is published, so two families who declare the same '
            + 'thing get the same answer.</p>'
            + '<div class="p-field p-gap-t"><label for="bBand">Monthly household income</label>'
            + '<select id="bBand">'
            + (r.bands || []).map(function (b) {
                return '<option value="' + esc(b.code) + '">' + esc(b.label)
                  + (b.indicative_pct ? ' — up to ' + esc(b.indicative_pct) + '% off' : '') + '</option>';
              }).join('')
            + '</select></div>'
            + '<div class="p-field"><label for="bHouse">People in your household (optional)</label>'
            + '<input id="bHouse" type="number" min="1" max="20" inputmode="numeric"></div>'
            + '<div class="p-field"><label for="bDeps">Children of yours at the academy</label>'
            + '<input id="bDeps" type="number" min="1" max="10" value="' + esc(S.children.length) + '" inputmode="numeric"></div>'
            + '<button type="button" class="p-action" data-bursary="' + esc(c.student_id) + '">Send my application</button>'
            + '</section>';
        }

        var past = (r.applications || []).filter(function (a) {
          return a.status !== 'submitted' && a.status !== 'assessing';
        });
        if (past.length) {
          body += '<section class="p-card is-flush"><div class="p-card-head"><h2 class="p-label">Earlier applications</h2></div>'
            + '<div class="p-rows">' + past.map(function (a) {
                return '<div class="p-row"><span class="p-row-main">'
                  + '<span class="p-title">' + esc(a.band_label) + '</span>'
                  + '<span class="p-caption">' + esc(fmtDate(a.decided_at || a.created_at))
                  + (a.outcome_note ? ' · ' + esc(a.outcome_note) : '') + '</span></span>'
                  + '<span class="p-chip ' + (a.status === 'awarded' ? 'is-good' : '') + '">'
                  + esc(a.status) + (a.awarded_pct ? ' ' + esc(a.awarded_pct) + '%' : '') + '</span></div>';
              }).join('') + '</div></section>';
        }

        paint(h1('Apply for a bursary', 'For ' + esc(c.student_name))
          + '<div class="p-stack">' + body + '</div>');
      })
      .catch(function (err) {
        paint(h1('Apply for a bursary')
          + empty('triangle-exclamation', esc(P.errText ? P.errText(err, 'Could not load the bursary page.') : 'Could not load the bursary page.')));
      });
  }

  function renderTimetable() {
    var c = selectedChild();
    if (!c) { paint(h1('Timetable') + empty('calendar-days', 'No children are linked to your account yet.')); return; }
    paint(h1('Timetable & term dates') + loading('Loading the timetable…'));
    API.request('parent/child?student_id=' + encodeURIComponent(c.student_id), { method: 'GET' })
      .then(function (d) {
        var up = d.upcoming_sessions || [];
        paint(h1('Timetable & term dates', 'For ' + esc(c.student_name))
          + (up.length
              ? '<section class="p-card is-flush"><div class="p-card-head"><h2 class="p-label">Coming up</h2></div>'
                + '<div class="p-rows">' + up.map(function (s) {
                    return '<div class="p-row"><i class="fa-solid fa-calendar-day p-row-ico" aria-hidden="true"></i>'
                      + '<span class="p-row-main"><span class="p-title">' + esc(s.title || 'Session') + '</span>'
                      + '<span class="p-caption">' + esc(fmtDateTime(s.scheduled_at))
                      + (s.cohort_title ? ' · ' + esc(s.cohort_title) : '') + '</span></span></div>';
                  }).join('') + '</div></section>'
              : empty('calendar-days', 'Nothing is scheduled for ' + esc(c.student_name) + ' at the moment. '
                  + 'The academy office can tell you when the next term’s timetable is published.')));
      })
      .catch(function (err) {
        paint(h1('Timetable & term dates')
          + empty('triangle-exclamation', esc(P.errText ? P.errText(err, 'Could not load the timetable.') : 'Could not load the timetable.')));
      });
  }

  /* Safeguarding. Static on purpose: a named person and a route, not a form.
     The design refuses a message queue here because a concern that looks
     answered when it is only filed is worse than one with a phone number. */
  function renderSafeguarding() {
    paint(h1('Safeguarding & who to tell',
      'If you are worried about a child, tell us. You do not need to be certain.')
      + '<div class="p-stack">'
      + '<div class="p-notice is-warn"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>'
      + '<span>If a child is in immediate danger, contact the Lagos State emergency line on '
      + '<strong>112</strong> or the Lagos State Domestic and Sexual Violence Agency on '
      + '<strong>0813 796 0048</strong> first, then tell us.</span></div>'
      + '<section class="p-card"><h2 class="p-title">The academy’s Designated Safeguarding Officer</h2>'
      + '<p class="p-body p-gap-t">Every school and child-centred institution in Lagos State must name '
      + 'one, and ours is named in your enrolment agreement together with their direct contact. '
      + 'They keep the records and report to the Ministry of Youth and Social Development.</p>'
      + '<button type="button" class="p-action" data-screen="concern">Tell the safeguarding officer now</button>'
      + '<p class="p-caption p-gap-t">It goes straight to the officer, and nobody else reads it.</p>'
      + '<a class="p-ghost p-gap-t" href="/contact">Contact the academy office</a></section>'
      + '<section class="p-card is-quiet"><h2 class="p-title">What happens next</h2>'
      + '<p class="p-body p-gap-t">A concern is recorded, and the Designated Safeguarding Officer decides '
      + 'within one working day whether it is referred on. You will be told what was done unless telling '
      + 'you would put the child at greater risk — which is the only reason we would not.</p>'
      + '<p class="p-caption p-gap-t">Anything about safeguarding reaches you on every channel we can use, '
      + 'whatever your notification settings say.</p></section>'
      + '<div id="collectorsCard"></div>'
      + '</div>');
    loadCollectors();
  }

  /* Who may collect the selected child (safeguarding.php, v104). Read-only on
     purpose: a family asks the office to change it, so a lost or borrowed phone
     cannot add a stranger to the list. Billing-only access does not see it. */
  function loadCollectors() {
    var c = selectedChild(), slot = document.getElementById('collectorsCard');
    if (!c || !slot || !allows(c, 'attendance')) return;
    API.request('parent/collectors?student_id=' + encodeURIComponent(c.student_id), { method: 'GET' }).then(function (d) {
      var list = d.collectors || [];
      slot.innerHTML = '<section class="p-card"><h2 class="p-title">Who may collect ' + esc(c.student_name) + '</h2>'
        + (list.length
          ? list.map(function (p) {
              return '<p class="p-body p-gap-t"><strong>' + esc(p.name) + '</strong>' + (p.relation ? ' · ' + esc(p.relation) : '') + (p.phone ? ' · ' + esc(p.phone) : '') + '</p>';
            }).join('')
          : '<p class="p-body p-gap-t">Nobody is on the list yet. Until somebody is, the teacher records who collects '
            + esc(c.student_name) + ' but has nothing to check them against.</p>')
        + '<p class="p-caption p-gap-t">Only these people may take ' + esc(c.student_name) + ' home from an in-person class. '
        + 'If anybody else collects them, the teacher must check with you first and the safeguarding officer is told. '
        + 'To change the list, message the academy office.</p></section>';
    }).catch(function () { slot.innerHTML = ''; });
  }

  function renderComplaints() {
    paint(h1('Complaints & appeals', 'Three stages, and none of them costs you anything.')
      + '<div class="p-stack">'
      + '<section class="p-card"><h2 class="p-label">1 · The instructor or the office</h2>'
      + '<p class="p-body p-gap-t">Most things are settled here, usually within a couple of days. '
      + 'The Messages screen is the written record if you want one.</p>'
      + '<button type="button" class="p-ghost p-gap-t" data-screen="messages">Write to the academy</button></section>'
      + '<section class="p-card"><h2 class="p-label">2 · A formal complaint</h2>'
      + '<p class="p-body p-gap-t">Put in writing to the academy office. You will get an acknowledgement '
      + 'within three working days and an answer within fifteen.</p></section>'
      + '<section class="p-card"><h2 class="p-label">3 · A mark appeal</h2>'
      + '<p class="p-body p-gap-t">A mark on a ratified report can be appealed for three months from the '
      + 'day it was published. The appeal is on the report itself — open it and use '
      + '“Appeal a mark”.</p>'
      + '<button type="button" class="p-ghost p-gap-t" data-screen="reports">Go to reports</button></section>'
      + '<p class="p-caption">Nothing about a child’s lessons, report or safeguarding record is '
      + 'affected by a complaint or by an unpaid fee.</p>'
      + '</div>');
  }

  function renderA11y() { paint(P.a11yHtml()); }   // the screen lives in the shared kit (portal.js)

  function allows(child, what) {
    var scope = child && child.scope ? child.scope : 'standard';
    var grants = {
      billing:  ['invoices', 'receipts', 'payments', 'announcements'],
      standard: ['invoices', 'receipts', 'payments', 'announcements', 'reports', 'attendance', 'timetable', 'messages_staff'],
      full:     ['invoices', 'receipts', 'payments', 'announcements', 'reports', 'attendance', 'timetable', 'messages_staff', 'consents', 'act_for_child', 'data_requests']
    };
    /* A client-side mirror, for CHOOSING WHAT TO DRAW ONLY. Every one of these is
       also enforced server-side — the design says "not by hiding UI" — so a stale
       copy here can misdraw a screen but can never grant anything. */
    return (grants[scope] || grants.standard).indexOf(what) !== -1;
  }

  /* ── Router ─────────────────────────────────────────────────────────────── */

  var SCREENS = {
    dashboard: renderDashboard, children: renderChildren, reports: renderReports,
    finance: renderFinance, consents: renderConsents, messages: renderMessages,
    makeup: renderMakeup, bursary: renderBursary, timetable: renderTimetable,
    safeguarding: renderSafeguarding, complaints: renderComplaints, a11y: renderA11y, space: renderSpace, concern: renderConcern, growth: renderGrowth
  };
  /* The selected child's growth, read-only for a family except where the server allows otherwise. */
  function renderGrowth() {
    var c = selectedChild();
    if (!c) { paint(h1('Growth') + empty('arrow-trend-up', 'No children are linked to your account yet.')); return; }
    MAM_GROWTH.render(main, { toast: toast, paint: paint, student: c.student_id, back: function () { go('children'); } });
  }
  /* Class spaces (read-only for a guardian — the server refuses any write) and
     the safeguarding form: shared with the other portals (portal-spaces.js). */
  function renderSpace() {
    /* The child's marked class-space work, under the class list: the guardian's
       counterpart of the student's Learn list. It comes from the child detail,
       which withholds `space_marks` unless the guardian's grant includes
       'reports' (the same grant as the Reports screen), so the server decides
       and nothing new is exposed. */
    var c = selectedChild();
    MAM_SPACES.mount(main, { toast: toast, paint: paint, listExtra: c ? function () {
      return API.request('parent/child?student_id=' + encodeURIComponent(c.student_id), { method: 'GET' })
        .then(function (d) {
          var sm = (d && d.space_marks) || [];
          return sm.length && S.screen === 'space' && selectedChild() === c ? spaceMarksCard(sm, c.student_name) : '';
        });
    } : null });
  }
  function renderConcern() { MAM_SPACES.concernForm(main, { toast: toast, paint: paint, back: function () { go('safeguarding'); } }); }
  var TITLES = {
    dashboard: 'Home', children: 'Children', reports: 'Reports', finance: 'Fees',
    consents: 'Consents', messages: 'Messages', makeup: 'Make-up lessons',
    bursary: 'Bursary', timetable: 'Timetable', safeguarding: 'Safeguarding',
    complaints: 'Complaints', a11y: 'Display & access', space: 'Community', concern: 'Tell the safeguarding officer', growth: 'Growth'
  };
  /* Which bottom-bar tab owns each destination, so a More-sheet screen does not
     leave every tab looking inactive. */
  var TAB_OF = {
    dashboard: 'dashboard', children: 'children', reports: 'reports', finance: 'finance',
    consents: null, messages: null, makeup: null, bursary: null, timetable: null,
    safeguarding: null, complaints: null, a11y: null, space: null, concern: null, growth: 'children'
  };

  /* The screens that show ONE child, and so carry the child switcher in the
     top bar. Home, Children, Fees and Messages are the household's. */
  var CHILD_SCOPED = { reports: 1, consents: 1, timetable: 1, makeup: 1, bursary: 1, growth: 1, space: 1 };

  function go(screen, childId) {
    if (screen === 'fees') screen = 'finance';   // the tab's name since 2026-11; the hash keeps both
    if (!SCREENS[screen]) screen = 'dashboard';
    if (childId != null && childId !== '') S.child = Number(childId);
    S.feesJump = screen === 'finance' && childId != null && childId !== '' ? Number(childId) : null;
    S.screen = screen;
    closeSheet();
    $$('#nav button[data-screen]').forEach(function (b) {
      if (TAB_OF[screen] && b.getAttribute('data-screen') === TAB_OF[screen]) b.setAttribute('aria-current', 'page');
      else b.removeAttribute('aria-current');
    });
    document.title = TITLES[screen] + ' · Guardian portal · MAM Academy';
    var hash = '#' + screen + (S.child ? '/' + S.child : '');
    if (location.hash !== hash) history.replaceState(null, '', hash);
    SCREENS[screen]();
    renderSwitcher();
    // Focus the heading so a keyboard or screen-reader user lands on the new
    // screen rather than back at the top of the nav.
    var head = main.querySelector('.p-h1') || main.querySelector('.p-back');
    if (head) { head.setAttribute('tabindex', '-1'); head.focus({ preventScroll: true }); }
    main.scrollTop = 0;
    window.scrollTo(0, 0);
  }

  var sheetReturn = null;
  function openSheet(trigger) {
    var sh = $('#sheet');
    sheetReturn = trigger || document.activeElement;
    sh.hidden = false;
    var first = sh.querySelector('.p-row');
    if (first) first.focus();
  }
  function closeSheet() {
    var sh = $('#sheet');
    if (sh.hidden) { sheetReturn = null; return; }
    sh.hidden = true;
    /* Focus returns to the control that opened it. Without this it falls to
       <body> and the reader is put back at the top of the document. */
    if (sheetReturn && document.contains(sheetReturn)) sheetReturn.focus();
    sheetReturn = null;
  }

  /* ── Events. One delegated listener, so a re-render never loses a binding. ── */

  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-screen],[data-sheet-open],[data-sheet-close],[data-child],'
      + '[data-thread],[data-reply],[data-consent],[data-channel],[data-plan],[data-pay],'
      + '[data-appeal],[data-ask],[data-bursary],[data-new-thread],[data-compose-cancel],[data-print],[data-transfer-open],[data-transfer-send],'
      + '[data-text-size],[data-theme-set],[data-toggle],[data-qsend],[data-qcode],[data-qrespond],[data-child-reset],'
      + '[data-fees-jump],[data-retry],[data-offer],[data-makeup-book],#signOut');
    if (!t) return;

    /* Answer an offer (POST /api/parent/offers). A decline is asked twice. */
    if (t.hasAttribute('data-offer')) {
      e.preventDefault();
      var oref = t.getAttribute('data-offer'), oans = t.getAttribute('data-offer-answer');
      var off = (S.offers || []).filter(function (x) { return x.reference === oref; })[0];
      if (!off || !off.offer || !off.offer.respond) return;
      if (oans === 'decline' && !window.confirm('Decline the offer? The place goes to someone else, and the application closes.')) return;
      var oerr = document.querySelector('[data-offer-err="' + oref + '"]');
      if (oerr) { oerr.hidden = true; oerr.textContent = ''; }
      write(t, API.request('parent/offers', { method: 'POST', body: { ref: oref, token: off.offer.respond.token, response: oans } }), function (r) {
        S.offers = (S.offers || []).map(function (x) { return x.reference === oref ? (r.application || x) : x; });
        toast(oans === 'accept' ? 'Accepted — thank you. The next step is on the card.' : (oans === 'wait' ? 'You are on the waiting list for your first choice.' : 'Declined. We have emailed you to confirm.'), 'good');
        renderDashboard();
      }).catch(function (err) {
        if (oerr) { oerr.textContent = (err && err.body && err.body.message) || 'Your answer was not saved.'; oerr.hidden = false; }
      });
      return;
    }

    /* Reset my child's password (POST /api/parent/child-reset). The server
       checks the scope and mints a single-use LINK — no password is made,
       typed or emailed. It is emailed to the guardian and shown here, so it
       can be opened on the child's own device. */
    if (t.hasAttribute('data-child-reset')) {
      e.preventDefault();
      var sid = t.getAttribute('data-child-reset');
      write(t, API.request('parent/child-reset', { method: 'POST', body: { student_id: Number(sid) } }), function (r) {
        var slot = document.querySelector('[data-reset-slot="' + sid + '"]');
        if (!slot || !r || !r.link) return;
        var safe = /^https?:\/\//i.test(r.link) || r.link.charAt(0) === '/' ? r.link : '';
        slot.innerHTML = '<div class="p-notice p-gap-t" role="status">'
          + '<p class="p-body"><strong>Open this link on ' + esc(r.name || 'your child') + '’s device</strong> to choose a new password'
          + (r.username ? ' for <strong class="p-num">' + esc(r.username) + '</strong>' : '') + '. It works once'
          + (r.emailed ? ', and we have emailed it to you too.' : '.') + '</p>'
          + (safe ? '<p class="p-body p-gap-t"><a href="' + esc(safe) + '" rel="noopener">' + esc(safe) + '</a></p>' : '')
          + '</div>';
        toast('A reset link is ready.', 'good');
      });
      return;
    }

    if (t.id === 'signOut') {
      e.preventDefault();
      if (window.MAM_AUTH && MAM_AUTH.logout) MAM_AUTH.logout();
      else API.request('auth/logout', { method: 'POST' }).then(function () { location.href = '/portal/login'; });
      return;
    }
    if (t.hasAttribute('data-sheet-open'))  { e.preventDefault(); openSheet(t); return; }
    if (t.hasAttribute('data-sheet-close')) { e.preventDefault(); closeSheet(); return; }
    if (t.closest('#toastClose')) { e.preventDefault(); $('#toast').hidden = true; return; }
    if (t.hasAttribute('data-print'))       { e.preventDefault(); window.print(); return; }

    /* A failed screen offers to load itself again. */
    if (t.hasAttribute('data-retry')) { e.preventDefault(); go(S.screen); return; }
    /* The family list on Fees: move to that child's invoices. Focus goes to
       the child's heading so a keyboard reader lands where the eye does. */
    if (t.hasAttribute('data-fees-jump')) {
      e.preventDefault();
      var fj = document.getElementById('feesH' + t.getAttribute('data-fees-jump'));
      if (fj) { fj.scrollIntoView({ block: 'start' }); fj.focus({ preventScroll: true }); }
      return;
    }
    if (t.hasAttribute('data-screen')) {
      e.preventDefault();
      go(t.getAttribute('data-screen'), t.getAttribute('data-child'));
      return;
    }
    if (t.hasAttribute('data-thread')) { e.preventDefault(); renderThread(t.getAttribute('data-thread')); return; }

    /* Invoice queries and codes (fee-review.php). Each write re-renders Finance from the server. */
    if (t.hasAttribute('data-qsend') || t.hasAttribute('data-qcode') || t.hasAttribute('data-qrespond')) {
      e.preventDefault();
      var qid = t.getAttribute('data-qsend') || t.getAttribute('data-qcode');
      var val = function (p) { var el = document.getElementById(p + qid); return el ? el.value : ''; };
      var body = t.hasAttribute('data-qsend')
        ? { action: 'raise', invoice_id: Number(qid), kind: val('qk'), message: val('qm'), amount: val('qa'), instalments: Number(val('qi')) || null }
        : t.hasAttribute('data-qcode') ? { action: 'code', invoice_id: Number(qid), code: val('qc') }
        : { action: 'respond', query_id: Number(t.getAttribute('data-qrespond')), accept: t.getAttribute('data-accept') === '1' };
      write(t, API.request('parent/fee-query', { method: 'POST', body: body }), function (r) { if (r && r.message) toast(r.message, 'good'); renderFinance(); });
      return;
    }

    if (t.hasAttribute('data-ask')) {
      e.preventDefault();
      newThread(t.getAttribute('data-ask'), 'About the termly report', 'academic');
      return;
    }
    if (t.hasAttribute('data-compose-cancel')) {
      e.preventDefault();
      var wasAppeal = S.compose && S.compose.mode === 'appeal';
      S.compose = null;
      if (wasAppeal) renderReports(); else renderMessages();
      return;
    }
    if (t.hasAttribute('data-new-thread')) {
      e.preventDefault();
      var c = selectedChild();
      if (c) newThread(c.student_id, '', 'general');
      return;
    }
    if (t.hasAttribute('data-reply')) {
      e.preventDefault();
      var box = $('#replyBody');
      var body = box ? box.value.trim() : '';
      if (!body) { toast('Write something first.', 'bad'); return; }
      write(t, API.request('parent/thread-post', { method: 'POST', body: { thread_id: Number(t.getAttribute('data-reply')), body: body } }),
        function () { toast('Sent.', 'good'); renderThread(t.getAttribute('data-reply')); });
      return;
    }

    if (t.hasAttribute('data-makeup-book')) {
      e.preventDefault();
      var cm = selectedChild();
      if (!cm) return;
      write(t, API.request('parent/makeup', { method: 'POST',
        body: { student_id: cm.student_id, session_id: Number(t.getAttribute('data-makeup-book')) } }), function () {
        toast('Booked. The teacher knows ' + cm.student_name + ' is coming.', 'good');
        renderMakeup();
      }).catch(function () { /* write() has already said what went wrong */ });
      return;
    }

    if (t.hasAttribute('data-consent')) {
      e.preventDefault();
      var c2 = selectedChild();
      if (!c2) return;
      var key = t.getAttribute('data-consent');
      var val = t.getAttribute('data-consent-value') === '1';
      // The server takes the WHOLE consent set, so read the current switches and
      // send them with this one changed — a partial write would clear the others.
      API.request('parent/child?student_id=' + encodeURIComponent(c2.student_id), { method: 'GET' })
        .then(function (d) {
          /* Only the consent pressed is sent. The others are left as they
             stand — an unanswered one stays unanswered, never a "no". */
          var con = d.consent || {}, payload = { student_id: c2.student_id };
          payload[key] = val;
          if (con.safeguarding_contact) payload.safeguarding_contact = con.safeguarding_contact;
          return write(t, API.request('parent/consent', { method: 'POST', body: payload }), function () {
            toast(val ? 'Recorded — thank you.' : 'Recorded. Nothing else changes.', 'good');
            renderConsents();
          });
        }).catch(function () { /* write() has already reported it honestly */ });
      return;
    }

    if (t.hasAttribute('data-channel')) {
      e.preventDefault();
      var on = t.getAttribute('aria-checked') === 'true';
      var payload = {};
      $$('[data-channel]').forEach(function (b) {
        payload[b.getAttribute('data-channel')] = b === t ? !on : b.getAttribute('aria-checked') === 'true';
      });
      write(null, API.request('parent/channels', { method: 'POST', body: payload }), function (r) {
        t.setAttribute('aria-checked', on ? 'false' : 'true');
        toast('Saved. Safeguarding and money still reach you on every channel we can use.', 'good');
      });
      return;
    }

    if (t.hasAttribute('data-plan')) {
      e.preventDefault();
      write(t, API.request('parent/plan', { method: 'POST', body: { invoice_id: Number(t.getAttribute('data-plan')), instalments: 3 } }),
        function () { toast('Requested. The office will confirm the dates with you.', 'good'); renderFinance(); });
      return;
    }
    if (t.hasAttribute('data-pay')) {
      e.preventDefault();
      /* The server opens the charge and hands back the gateway's own checkout
         page; settlement happens when the browser comes back (`?paid=`) or by
         webhook, whichever lands first. The amount is never decided here — at
         most it names an instalment, and the server checks that against what
         is owed. */
      var amt = t.getAttribute('data-amount');
      write(t, API.request('parent/fee-pay', { method: 'POST', body: {
          invoice_id: Number(t.getAttribute('data-pay')),
          amount_minor: amt ? Number(amt) : null } }),
        function (r) {
          if (r && r.authorization_url) {
            toast('Opening the secure checkout for ' + (r.amount_ngn || 'this payment') + '…', 'info');
            location.href = r.authorization_url;
          }
        }).catch(function (err) {
          var code = (err && err.body && err.body.error) || '';
          if (code === 'online_payment_unavailable') {
            toast('Online payment is not switched on yet. The academy office will send you bank details '
              + 'for this invoice. Nothing about your child’s lessons or report is affected in the meantime.', 'info');
          }
        });
      return;
    }

    if (t.hasAttribute('data-appeal')) {
      e.preventDefault();
      newAppeal(t.getAttribute('data-appeal'));
      return;
    }

    if (t.hasAttribute('data-transfer-open')) {
      e.preventDefault();
      var tid = t.getAttribute('data-transfer-open');
      var slot = main.querySelector('[data-transfer-slot="' + tid + '"]');
      if (slot) {
        slot.innerHTML = transferForm(tid, t.getAttribute('data-due'));
        var first = slot.querySelector('input');
        if (first) first.focus();
      }
      return;
    }
    if (t.hasAttribute('data-transfer-send')) {
      e.preventDefault();
      var iid = t.getAttribute('data-transfer-send');
      var val = function (k) { var el = $('#' + k + iid); return el ? el.value.trim() : ''; };
      var fileEl = $('#tfFile' + iid);
      var f = fileEl && fileEl.files && fileEl.files[0];
      if (!val('tfRef')) { toast('Type the transaction reference from the slip or the bank alert.', 'bad'); return; }
      if (!f) { toast('Attach a photo or PDF of the slip, receipt or bank alert.', 'bad'); return; }
      if (f.size > 5 * 1024 * 1024) { toast('That file is larger than 5 MB. A phone photo of the slip is enough.', 'bad'); return; }
      var rd = new FileReader();
      rd.onerror = function () { toast('That file could not be read. Try attaching it again.', 'bad'); };
      rd.onload = function () {
        write(t, API.request('parent/fee-transfer', { method: 'POST', body: {
            invoice_id: Number(iid), amount: val('tfAmt'), paid_on: val('tfOn'), reference: val('tfRef'),
            bank_name: val('tfBank'), payer_name: val('tfName'), note: val('tfNote'), evidence: String(rd.result) } }),
          function () {
            toast('Sent. The office will check it against the bank statement and email you either way.', 'good');
            renderFinance();
          }).catch(function (err) {
            var d = err && err.body && err.body.detail;
            if (d) toast(d, 'bad');
          });
      };
      rd.readAsDataURL(f);
      return;
    }

    if (t.hasAttribute('data-bursary')) {
      e.preventDefault();
      var band = $('#bBand') ? $('#bBand').value : '';
      if (!band) { toast('Choose a band first.', 'bad'); return; }
      var payload2 = { student_id: Number(t.getAttribute('data-bursary')), income_band: band };
      if ($('#bHouse') && $('#bHouse').value) payload2.household_size = Number($('#bHouse').value);
      if ($('#bDeps') && $('#bDeps').value) payload2.dependants_in_academy = Number($('#bDeps').value);
      write(t, API.request('parent/bursary', { method: 'POST', body: payload2 }),
        function () { toast('Sent. This does not affect anything else about your child’s place.', 'good'); renderBursary(); });
      return;
    }

    if (P.a11yHandle && P.a11yHandle(t)) { e.preventDefault(); renderA11y(); return; }
  });

  /* Writing to the academy is an in-page form, not two window.prompt() boxes:
     a prompt cannot say which child a message is about, cannot show what was
     wrong with an answer, is not announced reliably to a screen reader, and on
     a phone loses the typing if it is dismissed (UX quick win 22). The same
     form takes an appeal on a termly report. */
  function newThread(studentId, subject, kind) {
    S.compose = { mode: 'thread', student: Number(studentId) || (selectedChild() || {}).student_id, subject: subject || '', kind: kind || 'general' };
    paintCompose();
  }
  function newAppeal(reportId) {
    S.compose = { mode: 'appeal', report: Number(reportId) };
    paintCompose();
  }
  function paintCompose() {
    var c = S.compose || {};
    var isAppeal = c.mode === 'appeal';
    var kids = S.children || [];
    var html = backTo(isAppeal ? 'reports' : 'messages', isAppeal ? 'Reports' : 'Messages')
      + h1(isAppeal ? 'Ask the panel to look again' : 'Write to the academy',
           isAppeal ? 'Say what you would like reconsidered. The panel will write to you.' : 'An instructor or the office will reply here.')
      + '<form class="p-card" id="composeForm" novalidate>';
    if (!isAppeal) {
      html += '<div class="p-field"><label for="cmpChild">Which child is this about?</label>'
        + '<select id="cmpChild">' + kids.map(function (k) {
            return '<option value="' + esc(k.student_id) + '"' + (Number(k.student_id) === Number(c.student) ? ' selected' : '') + '>'
              + esc(k.student_name) + '</option>';
          }).join('') + '</select></div>'
        + '<div class="p-field"><label for="cmpSubject">Subject</label>'
        + '<input id="cmpSubject" maxlength="150" autocomplete="off" aria-describedby="cmpSubjectErr" value="' + esc(c.subject || '') + '">'
        + '<p class="p-error" id="cmpSubjectErr" role="alert" hidden></p></div>';
    }
    html += '<div class="p-field"><label for="cmpBody">' + (isAppeal ? 'What would you like the panel to look at again?' : 'Your message') + '</label>'
      + '<textarea id="cmpBody" rows="6" maxlength="4000" aria-describedby="cmpBodyErr"></textarea>'
      + '<p class="p-error" id="cmpBodyErr" role="alert" hidden></p></div>'
      + '<div class="p-actions p-gap-t">'
      + '<button type="submit" class="p-action" id="cmpSend">' + (isAppeal ? 'Send the appeal' : 'Send') + '</button>'
      + '<button type="button" class="p-action p-outline" data-compose-cancel="1">Cancel</button>'
      + '</div></form>';
    paint(html);
    var first = document.getElementById(isAppeal ? 'cmpBody' : (c.subject ? 'cmpBody' : 'cmpSubject'));
    if (first) first.focus();
  }
  function composeErr(id, msg) {
    var el = document.getElementById(id + 'Err'), f = document.getElementById(id);
    if (el) { el.textContent = msg || ''; el.hidden = !msg; }
    if (f) { if (msg) f.setAttribute('aria-invalid', 'true'); else f.removeAttribute('aria-invalid'); }
  }
  function sendCompose() {
    var c = S.compose || {};
    var isAppeal = c.mode === 'appeal';
    var body = (document.getElementById('cmpBody') || {}).value || '';
    var subj = isAppeal ? '' : ((document.getElementById('cmpSubject') || {}).value || '');
    var bad = null;
    if (!isAppeal) {
      composeErr('cmpSubject', subj.trim() ? '' : 'Give the message a short subject, so the right person picks it up.');
      if (!subj.trim()) bad = bad || 'cmpSubject';
    }
    composeErr('cmpBody', body.trim() ? '' : (isAppeal ? 'Say what you would like the panel to look at again.' : 'Write your message before sending.'));
    if (!body.trim()) bad = bad || 'cmpBody';
    if (bad) { document.getElementById(bad).focus(); return; }
    var btn = document.getElementById('cmpSend');
    if (isAppeal) {
      write(btn, API.request('parent/appeal', { method: 'POST', body: { report_id: c.report, reason: body.trim() } }),
        function () { S.compose = null; toast('Your appeal has been recorded. The panel will write to you.', 'good'); renderReports(); })
        .catch(function () { /* write() has already said so; the typing stays on the screen */ });
      return;
    }
    var sid = Number((document.getElementById('cmpChild') || {}).value || c.student);
    write(btn, API.request('parent/thread-post', {
      method: 'POST',
      body: { student_id: sid, subject: subj.trim(), kind: c.kind || 'general', body: body.trim() }
    }), function (r) { S.compose = null; toast('Sent.', 'good'); renderThread(r.thread_id); })
      .catch(function () { /* write() has already said so; the typing stays on the screen */ });
  }
  document.addEventListener('submit', function (e) {
    if (e.target && e.target.id === 'composeForm') { e.preventDefault(); sendCompose(); }
    var f = e.target && e.target.closest ? e.target.closest('form[data-rc]') : null;
    if (!f) return;
    e.preventDefault();
    var body = { recital_id: Number(f.getAttribute('data-rid')), student_id: Number(f.getAttribute('data-sid')), action: f.getAttribute('data-rc') };
    var inputs = f.querySelectorAll('input');
    if (body.action === 'seats') body.seats = Number(inputs[0].value || 0);
    else { body.name = inputs[0].value.trim(); body.phone = inputs[1].value.trim(); }
    var errEl = f.querySelector('.p-err');
    if (errEl) errEl.hidden = true;
    write(f.querySelector('button[type=submit]'), API.request('parent/recital', { method: 'POST', body: body }),
      function () { toast(body.action === 'seats' ? 'Seats saved.' : 'Added. Ask them to bring ID.', 'good'); renderReports(); })
      .catch(function (err) { if (errEl) { errEl.textContent = RC_WORDS[err && err.body ? (err.body.error || '') : ''] || (P.errText ? P.errText(err, 'That did not save.') : 'That did not save.'); errEl.hidden = false; } });
  });
  var RC_WORDS = {
    over_allowance: 'That is more guests than each performer may bring.',
    hall_full: 'The hall is full — there are not that many seats left.',
    collector_name_required: 'Please give their full name.',
    recital_closed: 'Seats can no longer be changed for this recital.'
  };
  document.addEventListener('click', function (e) {
    var b = e.target && e.target.closest ? e.target.closest('[data-rc-del]') : null;
    if (!b) return;
    write(b, API.request('parent/recital', { method: 'POST', body: { action: 'uncollector', collector_id: Number(b.getAttribute('data-rc-del')),
      recital_id: Number(b.getAttribute('data-rid')), student_id: Number(b.getAttribute('data-sid')) } }),
      function () { toast('Removed.', 'good'); renderReports(); }).catch(function () {});
  });

  /* Escape closes the sheet; the sheet traps Tab while it is open. */
  document.addEventListener('keydown', function (e) {
    var sh = $('#sheet');
    if (sh.hidden) return;
    if (e.key === 'Escape') { closeSheet(); return; }
    if (e.key !== 'Tab') return;
    var items = $$('button, [href], textarea, select, input', sh).filter(function (el) { return !el.disabled; });
    if (!items.length) return;
    var first = items[0], last = items[items.length - 1];
    if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  });

  window.addEventListener('hashchange', function () {
    var parts = location.hash.replace('#', '').split('/');
    if (SCREENS[parts[0]] && parts[0] !== S.screen) go(parts[0], parts[1]);
  });

  /* A read may be stale, but it must be LABELLED stale (§2.4). */
  window.addEventListener('offline', function () {
    toast('You are offline. What is on screen is the last thing we loaded, and nothing you '
      + 'change will be saved until you have data again.', 'bad');
  });

  /* ── Boot ───────────────────────────────────────────────────────────────── */

  function renderSwitcher() {
    var sw = $('#switcher'), seg = $('#switcherSeg');
    if (S.children.length < 2 || !CHILD_SCOPED[S.screen]) { sw.hidden = true; return; }
    sw.hidden = false;
    /* aria-pressed, not aria-selected: a button in a group is a toggle;
       aria-selected belongs to tabs and options and was not announced. */
    seg.innerHTML = S.children.map(function (c) {
      return '<button type="button" data-child="' + esc(c.student_id) + '" data-screen="' + esc(S.screen)
        + '" aria-pressed="' + (Number(c.student_id) === Number(S.child) ? 'true' : 'false') + '">'
        + esc(String(c.student_name).split(/\s+/)[0]) + '</button>';
    }).join('');
  }

  API.request('parent/dashboard', { method: 'GET' })
    .then(function (d) {
      S.dash = d;
      S.children = d.children || [];
      if (S.children.length && !S.child) S.child = Number(S.children[0].student_id);

      var scope = S.children.length ? (S.children[0].scope || 'standard') : null;
      P.identity(d.guardian.name || 'Guardian', 'Guardian'
        + (scope ? ' · ' + (scope === 'full' ? 'full access' : scope === 'billing' ? 'billing only' : 'standard access') : '')
        + ' · ' + S.children.length + ' ' + plural(S.children.length, 'child', 'children'));

      var owed = (d.owed || []).length;
      var fb = $('#financeBadge');
      if (owed) { fb.hidden = false; fb.textContent = String(owed); fb.setAttribute('aria-label', owed + ' unpaid ' + plural(owed, 'invoice', 'invoices')); }
      var unread = d.unread_messages || 0;
      var mb = $('#msgBadge');
      /* Every badge carries its own accessible name. On mobile it paints as a
         bare dot, so without one a screen reader announces nothing at all —
         and `#bell`'s label below describes the BUTTON, not this. */
      if (unread) { mb.hidden = false; mb.textContent = String(unread);
        mb.setAttribute('aria-label', unread + ' unread ' + plural(unread, 'message', 'messages')); }
      $('#bell').setAttribute('aria-label', unread
        ? unread + ' unread ' + plural(unread, 'message', 'messages')
        : 'Messages from the academy');
      var pendingConsent = S.children.reduce(function (n, c) { return n + (c.consents_pending || 0); }, 0);
      if (pendingConsent) { var cb = $('#consentBadge'); cb.hidden = false;
        cb.textContent = String(pendingConsent);
        cb.setAttribute('aria-label', pendingConsent + ' ' + plural(pendingConsent, 'consent', 'consents') + ' to give'); }
      var mk = S.children[0];
      if (mk && mk.credits_available != null) {
        $('#makeupCount').textContent = mk.credits_available + ' · ' + (mk.credits_allowance_left != null ? mk.credits_allowance_left : '');
      }

      renderSwitcher();
      /* Offers on a child's application, answered on Home. Best effort: a
         failure here must not stop the portal loading. */
      API.request('parent/offers', { method: 'GET' }).then(function (o) {
        S.offers = (o && o.offers) || [];
        S.letters = (o && o.letters) || [];
        if ((S.offers.length || S.letters.length) && S.screen === 'dashboard') renderDashboard();
      }).catch(function () { S.offers = []; });
      /* Back from the gateway. Ask the academy — never the address bar — whether
         it went through: `?paid=` only says which charge to ask about. The query
         is dropped first so a refresh does not ask again. */
      var qs = new URLSearchParams(location.search);
      var paidRef = qs.get('paid');
      if (paidRef) {
        var payChild = qs.get('child');
        history.replaceState(null, '', location.pathname + '#finance' + (payChild ? '/' + payChild : ''));
        go('finance', payChild);
        API.request('payment/verify', { method: 'POST', body: { reference: paidRef, provider: 'paystack' } })
          .then(function () {
            toast('Payment received — thank you. A receipt is on its way to your email.', 'good');
            if (S.screen === 'finance') renderFinance();
          })
          .catch(function (err) {
            var code = (err && err.body && err.body.error) || '';
            toast(code === 'verification_failed'
              ? 'That payment did not go through, so nothing has been taken. You can try again below.'
              : 'We could not confirm that payment yet. If money left your account it will show here '
                + 'within a few minutes — please do not pay twice.', 'bad');
          });
        return;
      }
      var parts = location.hash.replace('#', '').split('/');
      go(SCREENS[parts[0]] || parts[0] === 'fees' ? parts[0] : 'dashboard', parts[1]);
    })
    .catch(function (err) {
      var code = (err && err.body && err.body.error) || '';
      if (code === 'unauthorized' || code === 'forbidden' || (err && err.status === 401)) {
        location.href = '/portal/login?next=' + encodeURIComponent('/portal/parent/');
        return;
      }
      paint(empty('triangle-exclamation',
        esc(P.errText ? P.errText(err, 'Could not load your account.') : 'Could not load your account.')
        + '<br><br>If this keeps happening, the academy office can help.'));
    });
})();
