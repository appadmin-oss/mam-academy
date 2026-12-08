<?php
/**
 * Instructor + guardian portal forms.
 *
 * Measured in a browser on 2026-08-17 by signing into each portal with real
 * teaching data seeded (four students on a class and a cohort, one scheduled
 * session) and walking every tab that renders a control.
 *
 * Two findings, one of them the same root cause as the apply wizard's dead
 * phone field: a third-party CDN script was load-bearing for a core function,
 * behind a fallback that was not one.
 */
declare(strict_types=1);

/* The instructor's legacy dashboard (classic.html) was RETIRED on 2026-11-30:
   it only forwards now. Every guarantee this file held against it is asserted
   below against the v2 surface that replaced it — the app
   (`assets/js/portal-instructor.js`) and its markup — not deleted. */
$inst   = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/js/portal-instructor.js');
$parent = (string) file_get_contents(dirname(__DIR__, 2) . '/portal/parent/index.html');
$libs   = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/js/libs.js');
$pjs    = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/js/portal.js');

t_group('portal toasts — an error is never written only to the console');

/* MEASURED: an instructor recorded a mark, the server answered 500, and NOTHING
 * appeared. The catch ran (the button re-enabled), MAM_DIALOG.toast existed —
 * and its no-SweetAlert2 branch was `console.log('[toast]', message)`.
 *
 * That mattered out of proportion to its size: toast IS the instructor
 * portal's entire error vocabulary ("Could not record: …", "Could not save
 * attendance.", "Could not update the mark."). On any network that blocks the
 * CDN — ad-blocker, corporate proxy, tightened CSP — every one of those
 * failures was silent, and the instructor watched the form reset and concluded
 * the mark had saved. `alert` and `confirm` degraded to native dialogs, which
 * are at least visible; only `toast` degraded to somewhere nobody looks.
 */
t_ok(strpos($libs, "console.log('[toast]', message)") === false,
    'the no-library branch no longer writes the error to the console and stops');
t_ok(strpos($libs, 'function fallbackToast(message, icon)') !== false,
    'there is a self-hosted toast for when SweetAlert2 does not arrive');
t_ok(strpos($libs, 'if (!swal) { fallbackToast(message, icon); return; }') !== false,
    '…and toast() uses it');
// It must not be able to fail the same way the thing it replaces did.
t_ok(strpos($libs, 'var TOAST_CSS_ID') !== false, 'its styles are injected, not fetched');
// Bound the check to the function body itself rather than a byte window —
// makeDialog() follows it and legitimately mentions the CDN-backed library.
$fbStart = strpos($libs, 'function fallbackToast(message, icon)');
$fbEnd   = strpos($libs, 'function makeDialog()', $fbStart ?: 0);
$fbBody  = ($fbStart !== false && $fbEnd !== false) ? substr($libs, $fbStart, $fbEnd - $fbStart) : '';
t_ok($fbBody !== '' && !preg_match('/loadJs|loadCss|CDN\.|fetch\(|<script/', $fbBody),
    '…and it loads nothing external');
// A failure interrupts; a confirmation is announced politely.
t_ok(strpos($libs, "t.setAttribute('role', bad ? 'alert' : 'status');") !== false,
    'an error toast is role=alert, a success is role=status');
t_ok(strpos($libs, 'txt.textContent = String(message == null') !== false,
    'the message is set as TEXT — callers pass server-derived strings');
t_ok(strpos($libs, 'setTimeout(close, bad ? 9000 : 4000);') !== false,
    'an error lingers longer than a confirmation, because a missed error is the whole problem');
t_ok(strpos($libs, "x.setAttribute('aria-label', 'Dismiss')") !== false, '…and can always be dismissed by hand');
t_ok(strpos($libs, '@media (prefers-reduced-motion:reduce){.mam-toast{animation:none}}') !== false,
    'it respects reduced motion');
// Borders carry the tone, so they clear WCAG 1.4.11. Computed against each
// toast's own background: err 4.77:1, warn 7.17:1, ok 7.38:1, base 3.42:1.
t_ok(strpos($libs, 'border:1px solid #856520') !== false,
    'the neutral border is #856520 — #7A5C1E measured 2.97:1, just under 3:1');

t_group('portal errors — one translator, not seventeen pasted codes');

/* MEASURED: "Could not record: server_error" — the server's machine code
 * pasted into the sentence. 17 call sites did this. */
t_ok(strpos($pjs, 'errText: function (err, fallback)') !== false, 'the portal kit translates API codes');
t_ok(strpos($pjs, 'fail: function (err, fallback)') !== false, '…and has one way to report a failure');
t_ok(strpos($pjs, "else { try { window.alert(msg); } catch (e) {} }") !== false,
    'P.fail falls all the way back to alert, so a missing dialog cannot hide an error');
foreach (['forbidden', 'validation', 'not_found', 'server_error', 'csrf_invalid', 'rate_limited', 'illegal_transition'] as $code) {
    t_ok((bool) preg_match('/\b' . $code . ':\s*\'/', $pjs), "$code has words");
}
// A dropped connection surfaces as fetch's own sentence, not a server code.
t_ok(strpos($pjs, "code === 'Failed to fetch'") !== false,
    'a network failure gets the network answer, not a reference number');
t_ok(strpos($pjs, "var isCode = /^[a-z][a-z0-9_]{2,39}\$/.test(String(code));") !== false,
    'only an actual code is offered as a reference — a browser sentence is not one');
t_ok(substr_count($inst, 'err.body && err.body.error') <= 2,
    'at most two instructor sites still read the raw code, and both map it to words themselves');
t_ok(strpos($inst, 'var WORDS = {') !== false && strpos($inst, "P.errText(err, WORDS[code] || 'That did not save.')") !== false,
    '…every write reports through the shared translator, with this portal\'s own refusals in words');

t_group('instructor portal — every control has a name');

/* MEASURED on the classic dashboard: 51 visible controls, 20 unnamed — a
 * `<label>` sibling that neither wrapped the control nor carried `for`. The v2
 * screens build every field through ONE helper that writes `<label for>`
 * beside the control's id, so a caption that names nothing cannot be written. */
$PF_ia = strpos($inst, 'The screens rebuilt from the RETIRED classic dashboard');
$PF_ib = strpos($inst, '/* ── Routing');
$PF_inew = ($PF_ia !== false && $PF_ib !== false) ? substr($inst, $PF_ia, $PF_ib - $PF_ia) : '';
t_ok($PF_inew !== '', 'the rebuilt screens are one block the checks can find');
t_ok(strpos($PF_inew, "return '<div class=\"p-field\"><label for=\"' + id + '\">' + esc(label) + '</label>' + control") !== false,
    'one field helper writes a <label for> beside every control');
preg_match_all("/fld\('([A-Za-z]+)'/", $PF_inew, $PF_fld);
foreach (array_unique($PF_fld[1]) as $PF_id) {
    t_ok((bool) preg_match('/<(?:input|select|textarea) id="' . $PF_id . '["\x27]/', $PF_inew), "the control labelled '$PF_id' carries that id");
}
t_ok(count(array_unique($PF_fld[1])) >= 40, 'the portal names its controls [' . count(array_unique($PF_fld[1])) . ' labelled fields]');
t_eq(preg_match_all("/<label>[^<]{1,48}<\/label>[^<]{0,12}<(?:input|select|textarea)\b(?![^>]*aria-label)/", $inst),
    0, 'no control is left with only a caption beside it');
/* The classic gradebook repeated the same four controls per student card, so
   it had to name the child in each label. v2 records a mark on ONE student's
   screen, headed with their name, with one form on it — the ambiguity that
   made recording a mark against the wrong child possible cannot arise. */
t_ok(strpos($inst, "h1(e.student_name || 'Student', [e.course, e.cohort_title]") !== false
    && substr_count($inst, 'data-form="mark-add"') === 1, 'a mark is recorded on one named student\'s screen, one form to it');
t_ok(strpos($inst, "fld('me' + m.id, 'Mark'") !== false, '…and each correction form is keyed to its own mark');
t_ok(strpos($inst, "fld('asTo', 'Set it to'") !== false && strpos($inst, "fld('anTo', 'To'") !== false,
    'the class pickers (set work, post a notice) are named');

t_group('instructor portal — nothing fails silently');

t_ok(!preg_match("/\.catch\(function \(\) \{\}\);/", $inst),
    'no catch swallows a failure without saying anything');
t_ok(strpos($inst, "if (btn && document.contains(btn)) inlineErr(btn, msg); else toast(msg, 'bad');") !== false,
    'a failed write is written beside the control that failed (role=alert), the toast only when it is gone');
t_ok((bool) preg_match("/'marker-del': function \(b\) \{\s*write\(b, API\.request\('instructor\/markers'/", $inst),
    'a note delete goes through write(): a failure says so beside the note, which stays listed — it looked identical to success');
t_ok(strpos($inst, "errOf(err, 'Could not load the hand-ins.')") !== false,
    'the notes on a take arrive with the hand-ins, and a failed load says so rather than reading as "no notes"');

t_group('instructor portal — a failed boot resolves');

t_ok((bool) preg_match("/location\.href = '\/portal\/login\?next=' \+ encodeURIComponent\('\/portal\/instructor\/'\);\s*\n\s*return;/", $inst),
    'the redirect case exits early rather than painting an error over it');
/* The 2026-12 frame's top bar names the page ("Today"), never a loading
   sentence, so there is nothing in it to resolve. */
$IFhtml = (string) file_get_contents(dirname(__DIR__, 2) . '/portal/instructor/index.html');
t_ok(strpos($IFhtml, 'Loading your teaching') === false && strpos($IFhtml, '<b id="crumb">Today</b>') !== false,
    'the header never says "Loading your teaching…": the top bar names the page');
t_ok(strpos($inst, 'id="dashRetry"') !== false && strpos($inst, "closest('#dashRetry')") !== false, 'and there is a Try again button');

t_group('guardian portal — rebuilt from the design, and the invariants moved with it');

/* The guardian portal was rebuilt from the design package, so the assertions that
 * quoted its old strings now quote the new ones. The invariants are unchanged:
 * every failure path SAYS what happened, every input has a real label, and no
 * write is reported as a success the server has not confirmed. */
$guardJs  = file_get_contents(__DIR__ . '/../../assets/js/portal-guardian.js');
$guardCss = file_get_contents(__DIR__ . '/../../assets/css/portal-v2.css');

// Every render path has a .catch that paints a sentence, not a blank screen.
$guardCatches = preg_match_all('/\.catch\(function \(err\) \{/', $guardJs);
t_ok($guardCatches >= 6, "every screen's load has a failure branch ($guardCatches found)");
t_ok(strpos($guardJs, "P.errText ? P.errText(err,") !== false,
    'and it translates the error rather than pasting a machine code into a sentence');
t_ok(strpos($guardJs, 'Could not load the report.') !== false, 'a failed report load says so');
t_ok(strpos($guardJs, 'Could not load the statement.') !== false, 'and so does a failed statement');
t_ok(strpos($guardJs, 'Could not load your account.') !== false, 'and a failed boot');

/* No optimistic tick — the design's refusal 7. A write goes busy and then reports
 * what actually happened; offline it says plainly that nothing was saved, rather
 * than showing a success state that loses the record. */
t_ok(strpos($guardJs, "if (!navigator.onLine)") !== false, 'a failed write distinguishes offline from an error');
t_ok(strpos($guardJs, 'has NOT been saved') !== false,
    'and says so in as many words, instead of an optimistic tick');
t_ok(strpos($guardJs, "setAttribute('data-busy', '1')") !== false, 'the control goes busy for the round trip');
t_ok(strpos($guardCss, '[data-busy="1"]') !== false, 'and the stylesheet makes that visible and non-clickable');

// Labels are real and persistent, never a placeholder and never a bare caption.
t_eq(preg_match_all('/<input[^>]*placeholder=/', $guardJs), 0,
    'no input uses a placeholder — a placeholder is not a label (§4)');
$guardInputs = preg_match_all('/<(?:input|select|textarea)\b/', $guardJs);
$guardLabels = preg_match_all('/<label for="/', $guardJs);
t_ok($guardLabels >= $guardInputs - 1,
    "each field carries a <label for> ($guardLabels labels for $guardInputs fields)");
// A caption above a GROUP of buttons is not a label — the design says to use
// role="group" + aria-labelledby, and the segmented controls do.
// The two segmented controls of Display & access moved into the shared kit
// (portal.js) on 2026-11-20, so they are counted there.
$kitJs = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/js/portal.js');
t_eq(preg_match_all('/role="group" aria-labelledby="/', $guardJs)
   + preg_match_all('/role="group" aria-labelledby="/', $kitJs)
   + preg_match_all('/role="group" aria-labelledby="/', $parent), 3,
    'and a group of controls is labelled with role="group" + aria-labelledby, not a floating caption');

// The whole point of the rebuild: no inline styles anywhere in the markup.
t_eq(preg_match_all('/\sstyle="/', $parent), 0,
    'the guardian page carries no inline style attribute — every visual decision is in portal-v2.css');

/* ────────────────────────────────────────────────────────────────────────────
 * Student portal — pass 6. Signed in with a student enrolled on both a legacy
 * class and a cohort, and walked all 23 tabs.
 * ──────────────────────────────────────────────────────────────────────────── */

/* The legacy dashboard these assertions were written against
 * (portal/student/classic.html) was RETIRED on 2026-11-30 and now only
 * redirects. Every guarantee below moved, unweakened, to the student portal
 * v2 that carries the same controls — assets/js/portal-student.js. */
$stu = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/js/portal-student.js');

t_group('student portal — every control has a name');

// Every control the rebuilt screens render takes a programmatically associated
// <label for> (or a fieldset legend) — never a caption beside it.
t_ok(substr_count($stu, '<label for=') >= 17, 'the student portal names its controls');
t_eq(preg_match_all("/<label>[^<]{1,48}<\/label>[^<]{0,12}<(?:input|select|textarea)\b(?![^>]*aria-label)/", $stu),
    0, 'no control is left with only a caption beside it');
// The screens rebuilt from the classic dashboard use <label for>; the older v2
// cards wrap the control in its <label> (implicit, and equally associated).
$PF_a = strpos($stu, 'Screens rebuilt from the retired classic dashboard');
$PF_b = strpos($stu, '/* ── Routing');
$PF_new = ($PF_a !== false && $PF_b !== false) ? substr($stu, $PF_a, $PF_b - $PF_a) : $stu;
t_ok($PF_a !== false && $PF_b !== false, 'the rebuilt screens are one block the checks can find');
preg_match_all('/<label for="([A-Za-z]+)[-"]/', $PF_new, $PF_for);
preg_match_all('/<(?:input|select|textarea)\b[^>]*\bid="([A-Za-z]+)[-"]/', $PF_new, $PF_ids);
t_eq(array_values(array_diff(array_unique($PF_ids[1]), array_unique($PF_for[1]), ['fbAnon' /* wrapped in its own <label class="p-check"> */])), [],
    'every form control the student app renders has a <label for> naming it');
t_ok(strpos($stu, '<label for="shDays">Expires after</label>') !== false && strpos($stu, 'id="shDays"') !== false,
    'the progress-share expiry select is named');
t_ok(strpos($stu, '<label for="refLink">Your link</label>') !== false && strpos($stu, 'id="refLink"') !== false,
    'the referral link field is named');

t_group('student portal — a blank panel is a statement, not a shrug');

/* A dropped read must not paint as "you have none". Each card that used to
 * fetch on its own now arrives with its screen; where its part of the payload
 * could not be read, the provider says so and the screen states it. */
t_ok(strpos($stu, 'Could not load your challenges right now.') !== false, 'a failed challenges load says so');
t_ok(strpos($stu, 'Could not load your referral link right now.') !== false, 'a failed referral load says so');
t_ok(strpos($stu, 'submission status unavailable') !== false,
    'assignment rows stop claiming a submission state we could not confirm');
t_ok(strpos($stu, 'Could not check your submissions just now') !== false, '…and the student is told');

t_group('student portal — no message claims something that did not happen');

t_ok(strpos($stu, "navigator.clipboard.writeText(rl.value).then(function () { say('Copied.'); }") !== false,
    'the copy message follows the actual result of the copy');
t_ok(strpos($stu, 'The link is selected — press Ctrl+C or Cmd+C to copy it.') !== false,
    '…and the failure points at what the reader can do instead');

t_group('student portal — errors are words, and the boot resolves');

t_ok(substr_count($stu, 'err.body && err.body.error') <= 1,
    'at most one site still reads the raw code, and it is a control-flow check, not a message');
t_ok(substr_count($stu, 'P.errText') >= 3, 'failures report through the shared translator');
t_ok((bool) preg_match("/location\.href = '\/portal\/login\?next=' \+ encodeURIComponent\('\/portal\/student\/'\);\s*\n\s*return;/", $stu),
    'the redirect case exits early');
t_ok(strpos($stu, "var wm = $('#whoMeta'); if (wm) wm.textContent = 'Student';") !== false,
    'a failed boot resolves the user card instead of leaving it on "Loading…"');
t_ok(strpos($stu, 'id="dashRetry"') !== false && strpos($stu, "t.closest('#dashRetry')") !== false, '…and offers Try again');
