/* Lesson plans — the teacher's half (academics/lib/lesson-plans.php).
   Built from the 2026-12 prototype's lpPage / lpEditor, in its own classes
   (lp-*, spa-seg, t3-chip, spill). The server says which state a plan is in
   and which buttons it has (`can`); this file draws that and sends the
   teacher's words. It never decides a state itself, and nothing ticks before
   the server has answered.
   #plans            the four lists (To plan · To log · With the reviewer · Approved and signed)
   #plan/<session>   one plan: write, submit, withdraw, change, log */
(function () {
  'use strict';
  var MX = window.MX, esc = MX.esc, ic = MX.ic;

  /* The refusals, in words a teacher reads beside the button. */
  Object.assign(MX.WORDS, {
    needs_objective: 'Add at least one objective first.',
    needs_step: 'Add at least one step to the lesson flow first.',
    too_long: 'The lesson flow is longer than the class. Take some minutes out.',
    bad_minutes: 'Each step needs a number of minutes.',
    locked: 'This plan is with the reviewer or approved, so it cannot be edited. Withdraw it or ask to change it first.',
    ended: 'This class has ended. Log it instead.',
    not_ended: 'You can log the lesson once the class has ended.',
    already_logged: 'This lesson is already logged.',
    coverage_missing: 'Say how far you got with every objective first.',
    note_required: 'Add a line about how it went in the private note.',
    reason_required: 'Say what is changing and why.',
    not_submitted: 'This plan is no longer with the reviewer.',
    not_approved: 'This plan is not approved, so there is nothing to reopen.',
    cancelled: 'This class was cancelled.'
  });

  var TABS = [['todo', 'To plan'], ['log', 'To log'], ['review', 'With the reviewer'], ['done', 'Approved and signed']];
  var EMPTY = { todo: 'Every lesson in the next two weeks has a plan.', log: 'Every taught lesson is logged.',
    review: 'Nothing with the reviewer.', done: 'Nothing approved yet.' };
  var tab = 'todo';

  function chip(c) {
    return '<span class="t3-chip ' + esc(c.tone || '') + '">' + (c.icon ? ic(c.icon) : '') + esc(c.label) + '</span>';
  }
  function place(r) { return r.mode === 'online' ? 'Online' : (r.room || ''); }
  function day(at) { var d = MX.dayLabel(String(at).slice(0, 10)).split(' '); return { dow: d[0] || '', n: d[1] || '' }; }
  function reviewerWords(r) { return r === 'the office' ? 'the office' : r; }

  /* ── #plans ──────────────────────────────────────────────────────────── */
  function plans() {
    MX.loading('Loading your lesson plans…');
    MX.get('instructor/portal?screen=plans').then(function (d) {
      MX.loaded();
      var T = d.tabs || {};
      function draw() {
        var rows = T[tab] || [];
        var seg = TABS.map(function (t) {
          var n = (T[t[0]] || []).length;
          return '<button type="button" class="' + (tab === t[0] ? 'on' : '') + '" data-lpt="' + t[0] + '" aria-pressed="' + (tab === t[0]) + '">'
            + esc(t[1]) + (n ? ' · ' + n : '') + '</button>';
        }).join('');
        var body = rows.length ? '<div class="lp-list">' + rows.map(function (r) {
          var dd = day(r.at), past = r.ended;
          var act = past ? (r.state === 'unlogged' ? 'Log the lesson' : 'View')
            : r.state === 'none' ? 'Write the plan' : r.state === 'changes' ? 'Make changes' : r.state === 'draft' ? 'Finish the draft' : 'View';
          return '<a class="lp-r" href="#plan/' + esc(r.session_id) + '"><span class="lp-d"><small>' + esc(dd.dow) + '</small><b>' + esc(dd.n) + '</b></span>'
            + '<span class="lp-b"><b>' + esc(r.class) + (r.week ? ' · week ' + esc(r.week) : '') + '</b>'
            + '<small>' + esc([r.topic, MX.hm(r.at), place(r)].filter(Boolean).join(' · ')) + '</small>'
            + (r.state === 'changes' && r.review_note ? '<em>“' + esc(r.review_note) + '”</em>' : '') + '</span>'
            + chip(r.chip) + '<span class="spill ' + (tab === 'done' || tab === 'review' ? 's' : '') + '">' + esc(act) + '</span></a>';
        }).join('') + '</div>' : '<div class="u-empty"><p>' + esc(EMPTY[tab]) + '</p></div>';
        MX.paint('<div class="ph"><h1>Lesson plans</h1><div class="ph-a"><a class="u-btn s" href="#curriculum">' + ic('library') + 'Curriculum</a></div></div>'
          + '<p class="t3-sum">Plans go to ' + esc(reviewerWords(d.reviewer)) + ' for review before the class. After it, log what was covered and they sign it off.</p>'
          + (d.required_since ? '' : '<p class="t3-sum">The academy has not started asking for plans yet, so nothing here is overdue.</p>')
          + '<div class="spa-seg" role="group" aria-label="Which plans">' + seg + '</div>' + body, 'Lesson plans');
      }
      draw();
      MX.$('#main').onclick = function (e) {
        var b = e.target.closest('[data-lpt]'); if (!b) return;
        tab = b.getAttribute('data-lpt'); draw();
        var nb = MX.$('[data-lpt="' + tab + '"]'); if (nb) nb.focus();
      };
    }).catch(function (e) { MX.failed(e, 'Lesson plans'); });
  }

  /* ── #plan/<session> ─────────────────────────────────────────────────── */
  function plan(sid) {
    MX.loading('Loading the plan…');
    MX.get('instructor/portal?screen=plan&id=' + encodeURIComponent(sid)).then(function (d) {
      MX.loaded();
      MX.$('#main').onclick = null;
      var P = d.plan, L = d.log, S = d.session, can = d.can || {};
      var ended = S.ended, state = d.chip.state;
      var edit = !!can.edit;
      var cover = (L.coverage || []).slice();
      var fam = L.family_note || '', priv = L.private_note || '';
      var logRO = ended && state !== 'unlogged';

      function total() { return P.activities.reduce(function (a, x) { return a + (+x[0] || 0); }, 0); }
      function ro(on) { return on ? ' readonly' : ''; }
      function ta(k, v, ph) {
        return '<textarea class="lp-in" data-lpf="' + k + '" rows="2" placeholder="' + esc(ph || '') + '"' + ro(!edit) + '>' + esc(v) + '</textarea>';
      }
      function planHtml() {
        var dur = S.duration_min, tot = total();
        return '<section class="lp-sec"><h2>Objectives<small>What students should be able to do by the end</small></h2>'
          + P.objectives.map(function (o, i) {
            return '<div class="lp-row"><span class="lp-n">' + (i + 1) + '</span><input class="lp-in" data-lpf="obj.' + i + '" value="' + esc(o) + '" aria-label="Objective ' + (i + 1) + '"' + ro(!edit) + '>'
              + (edit ? '<button type="button" class="ap-btn sm" data-lprm="obj.' + i + '" aria-label="Remove objective ' + (i + 1) + '">' + ic('x') + '</button>' : '') + '</div>';
          }).join('')
          + (edit ? '<button type="button" class="lk sm" data-lpadd="obj">' + ic('plus') + 'Add an objective</button>' : '') + '</section>'
          + '<section class="lp-sec"><h2>Lesson flow<small id="lpTot">' + tot + ' of ' + dur + ' minutes</small></h2>'
          + P.activities.map(function (a, i) {
            return '<div class="lp-row"><input class="lp-in lp-min" type="number" min="1" data-lpf="act.' + i + '.0" value="' + esc(a[0]) + '"' + ro(!edit) + ' aria-label="Minutes for step ' + (i + 1) + '">'
              + '<span class="lp-u">min</span><input class="lp-in" data-lpf="act.' + i + '.1" value="' + esc(a[1]) + '"' + ro(!edit) + ' aria-label="Step ' + (i + 1) + '">'
              + (edit ? '<button type="button" class="ap-btn sm" data-lprm="act.' + i + '" aria-label="Remove step ' + (i + 1) + '">' + ic('x') + '</button>' : '') + '</div>';
          }).join('')
          + (edit ? '<button type="button" class="lk sm" data-lpadd="act">' + ic('plus') + 'Add a step</button>' : '')
          + '<p class="lp-warn" id="lpOver"' + (tot > dur ? '' : ' hidden') + '>' + ic('triangle-alert') + '<span>That’s ' + Math.max(0, tot - dur) + ' minutes longer than the class.</span></p>'
          + '</section>'
          + '<section class="lp-sec"><h2>Materials</h2>' + ta('mat', P.materials, 'One per line') + '</section>'
          + '<section class="lp-sec"><h2>This week’s task<small>Goes to Classwork when the plan is approved</small></h2>' + ta('hw', P.homework) + '</section>'
          + '<section class="lp-sec"><h2>Supporting every student</h2>' + ta('diff', P.support, 'Who needs more help or more challenge, and how') + '</section>';
      }
      function logHtml() {
        if (!ended) return '';
        var reg = L.register ? L.register.here + ' of ' + L.register.of + ' here (from the door)' : 'No register yet';
        return '<section class="lp-sec lp-log"><h2>What happened<small>' + esc(reg) + '</small></h2>'
          + P.objectives.map(function (o, i) {
            return '<div class="lp-cov"><span>' + esc(o || 'Objective ' + (i + 1)) + '</span><span class="rc-rd" role="group" aria-label="How far: ' + esc(o) + '">'
              + [['yes', 'Covered'], ['part', 'Partly'], ['no', 'Not yet']].map(function (x) {
                var on = cover[i] === x[0];
                return '<button type="button" class="' + (on ? 'on ' + (x[0] === 'yes' ? 'ok' : 'wait') : '') + '" data-lpcov="' + i + '|' + x[0] + '" aria-pressed="' + on + '"' + (logRO ? ' disabled' : '') + '>' + x[1] + '</button>';
              }).join('') + '</span></div>';
          }).join('')
          + '<label class="lp-nl" for="lpfam">' + ic('users') + 'For families <small>They see this on their Home after you log the lesson. Checked before it sends.</small></label>'
          + '<textarea id="lpfam" class="lp-in" data-lpfam rows="2" placeholder="What we did and what to practise this week"' + ro(logRO) + '>' + esc(fam) + '</textarea>'
          + (L.family_held ? '<p class="lp-warn">' + ic('shield-alert') + '<span>Families won’t see this until the office checks it: ' + esc(String(L.family_held).replace(/\.$/, '').toLowerCase()) + '.</span></p>' : '')
          + '<label class="lp-nl" for="lpnotes">' + ic('lock') + 'Private <small>Staff only. Never shown to families or students.</small></label>'
          + '<textarea id="lpnotes" class="lp-in" data-lpf="notes" rows="3" placeholder="Who needs a follow-up, anything the office should know"' + ro(logRO) + '>' + esc(priv) + '</textarea>'
          + '</section>';
      }
      function histHtml() {
        return '<section class="lp-sec"><h2>History</h2>' + (d.history.length ? '<ol class="lp-h">' + d.history.map(function (x) {
          return '<li><b>' + esc(x.what) + '</b><small>' + esc(x.by) + ' · ' + esc(MX.dayLabel(x.at.slice(0, 10)) + ' ' + MX.hm(x.at)) + '</small>'
            + (x.note ? '<p>' + esc(x.note) + '</p>' : '') + '</li>';
        }).join('') + '</ol>' : '<p class="spmut">Nothing yet. Saving a draft starts the history.</p>') + '</section>';
      }
      function actHtml() {
        if (ended) return can.log ? '<button type="button" class="u-btn" data-lpdo="log">' + ic('send') + 'Submit the log</button>' : '';
        if (can.withdraw) return '<button type="button" class="u-btn s" data-lpdo="withdraw">Withdraw to edit</button>';
        if (can.reopen) return '<button type="button" class="u-btn s" data-lpdo="reopen">Change the plan</button>';
        if (can.submit) return '<button type="button" class="u-btn s" data-lpdo="save">Save draft</button>'
          + '<button type="button" class="u-btn" data-lpdo="submit">' + ic('send') + (state === 'changes' ? 'Resubmit' : 'Submit for review') + '</button>';
        return '';
      }
      function draw() {
        var c = d.curriculum || {};
        var when = MX.dayLabel(S.at.slice(0, 10)) + ' · ' + MX.hm(S.at) + '–' + endHm();
        MX.paint('<a class="tb-back" href="#plans">' + ic('arrow-left') + 'Lesson plans</a>'
          + '<div class="ph"><h1>' + esc(S.class + (c.week ? ' · week ' + c.week : '')) + '</h1><div class="ph-a"></div></div>'
          + '<p class="t3-sum">' + esc([when, place(S), c.topic].filter(Boolean).join(' · ')) + '</p>'
          + '<div class="lp-bar" data-err-host>' + chip(d.chip)
          + (d.review_note ? '<span class="lp-rev">' + ic('message-square') + esc(d.review_note) + '</span>' : '')
          + '<span class="sp"></span>' + actHtml() + '</div>'
          + '<div class="lp-grid"><div>' + logHtml() + planHtml() + '</div><aside>' + histHtml()
          + '<section class="lp-sec"><h2>From the curriculum</h2><p class="spmut">'
          + esc(c.week ? 'Week ' + c.week + (c.course ? ' of ' + c.course : '') + ': ' + c.topic + '. Next week: ' + (c.next || 'review') + '.' : c.topic || 'Not in the curriculum yet.')
          + '</p><a class="lk sm" href="#curriculum">Open the curriculum</a></section></aside></div>',
          ['Lesson plans', S.class]);
      }
      function endHm() {
        var m = /(\d{2}):(\d{2})/.exec(MX.hm(S.at)); if (!m) return '';
        var t = (+m[1]) * 60 + (+m[2]) + (+S.duration_min || 60);
        return ('0' + Math.floor(t / 60) % 24).slice(-2) + ':' + ('0' + t % 60).slice(-2);
      }
      function body() {
        return { session_id: S.id, plan: { objectives: P.objectives, activities: P.activities, materials: P.materials, homework: P.homework, support: P.support } };
      }
      function reload(msg) { if (msg) MX.toast(msg); plan(sid); }

      draw();
      var main = MX.$('#main');
      function clearBarErr() { var b = MX.$('.lp-bar [data-lpdo]'); if (b) MX.inlineErr(b, ''); }
      main.oninput = function (e) {
        var t = e.target;
        clearBarErr();
        if (t.hasAttribute('data-lpfam')) { fam = t.value; return; }
        var f = t.getAttribute('data-lpf'); if (!f) return;
        var k = f.split('.');
        if (k[0] === 'obj') P.objectives[+k[1]] = t.value;
        else if (k[0] === 'act') { P.activities[+k[1]][+k[2]] = k[2] === '0' ? (+t.value || 0) : t.value; }
        else if (k[0] === 'mat') P.materials = t.value;
        else if (k[0] === 'hw') P.homework = t.value;
        else if (k[0] === 'diff') P.support = t.value;
        else if (k[0] === 'notes') priv = t.value;
        if (k[0] === 'act') {
          var tot = total(), dur = S.duration_min, el = MX.$('#lpTot'), w = MX.$('#lpOver');
          if (el) el.textContent = tot + ' of ' + dur + ' minutes';
          if (w) { w.hidden = tot <= dur; w.querySelector('span').textContent = 'That’s ' + Math.max(0, tot - dur) + ' minutes longer than the class.'; }
        }
      };
      main.onclick = function (e) {
        var b = e.target.closest('[data-lpadd],[data-lprm],[data-lpcov],[data-lpdo]'); if (!b) return;
        if (b.hasAttribute('data-lpadd')) {
          var k = b.getAttribute('data-lpadd');
          if (k === 'obj') P.objectives.push(''); else P.activities.push([5, '']);
          draw();
          var all = MX.$$('[data-lpf^="' + k + '."]'); var x = k === 'act' ? all[all.length - 1] : all[all.length - 1];
          if (x) x.focus();
          return;
        }
        if (b.hasAttribute('data-lprm')) {
          var r = b.getAttribute('data-lprm').split('.');
          (r[0] === 'obj' ? P.objectives : P.activities).splice(+r[1], 1);
          if (r[0] === 'obj') cover.splice(+r[1], 1);
          draw();
          var nx = MX.$('[data-lpadd="' + r[0] + '"]'); if (nx) nx.focus();
          return;
        }
        if (b.hasAttribute('data-lpcov')) {
          var c = b.getAttribute('data-lpcov').split('|');
          cover[+c[0]] = c[1];
          clearBarErr();
          var grp = b.parentNode;
          MX.$$('button', grp).forEach(function (o) {
            var on = o === b;
            o.className = on ? 'on ' + (c[1] === 'yes' ? 'ok' : 'wait') : '';
            o.setAttribute('aria-pressed', String(on));
          });
          return;
        }
        var what = b.getAttribute('data-lpdo');
        if (what === 'save') MX.write(b, MX.post('instructor/lesson-plan', Object.assign({ do: 'save' }, body())), function () { reload('Draft saved'); });
        else if (what === 'submit') MX.write(b, MX.post('instructor/lesson-plan', Object.assign({ do: 'submit' }, body())), function (r) {
          reload('Sent to ' + reviewerWords(r.reviewer || d.reviewer) + ' · you’ll be told when it’s reviewed');
        });
        else if (what === 'withdraw') MX.write(b, MX.post('instructor/lesson-plan', { do: 'withdraw', session_id: S.id }), function () { reload('Withdrawn · you can edit it again'); });
        else if (what === 'reopen') MX.modal({
          title: 'Change an approved plan', sub: 'It goes back to ' + reviewerWords(d.reviewer) + ' for review.',
          fields: [{ id: 'w', l: 'What’s changing and why', type: 'textarea', req: 1 }], submit: 'Reopen the plan',
          onSave: function (v) { return MX.post('instructor/lesson-plan', { do: 'reopen', session_id: S.id, reason: v.w }).then(function () { reload('Reopened · edit it and send it again'); }); }
        });
        else if (what === 'log') {
          var miss = P.objectives.filter(function (o, i) { return !cover[i]; }).length;
          if (miss) { MX.inlineErr(b, 'Say how far you got with ' + miss + ' ' + MX.plural(miss, 'objective') + ' first.'); return; }
          if (!priv.trim()) { MX.inlineErr(b, 'Add a line about how it went in the private note.', MX.$('#lpnotes')); return; }
          MX.write(b, MX.post('instructor/lesson-plan', Object.assign({ do: 'log', coverage: cover, family_note: fam, private_note: priv }, body())), function (r) {
            reload(r.held ? 'Logged · the family note waits for the office to check it' : 'Logged · ' + reviewerWords(d.reviewer) + ' signs it off');
          });
        }
      };
    }).catch(function (e) { MX.failed(e, 'Lesson plan'); });
  }

  MX.R.screens.plans = plans;
  MX.R.screens.plan = function (sid) { if (!sid) return plans(); return plan(sid); };
})();
