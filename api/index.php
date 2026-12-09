<?php
/**
 * MAM Academy API
 * ─────────────────────────────────────────────────────────────
 * Single entry point. The bootstrap loads .env, libraries, CORS
 * and structured logging. The router below declares every route
 * with its HTTP method, handler file, and middleware chain.
 *
 * Routes resolve from the `route` query parameter set by the
 * project root .htaccess rewrite (/api/foo → /api/index.php?route=foo).
 */
declare(strict_types=1);

require_once __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/router.php';

/** Helper: include a route file as the request handler. The router calls the
 *  returned closure with the captured path params, so route files (invoice,
 *  policy, certificate, …) can read them as $params['name']. */
$f = function (string $path): callable {
    return function ($params = []) use ($path) { require __DIR__ . '/routes/' . $path; };
};

$r = new MamRouter();

/* ─── Public ─── */
$r->get('/health',  $f('health.php'),  [mw_rate_limit('health', 60, 60)]);
$r->get('/csrf',    $f('csrf-token.php'));
$r->get('/diag',    $f('diag.php'),     [mw_rate_limit('diag', 30, 60)]);
// First-run installer (self-disables once any user exists). Token-guarded via
// SETUP_TOKEN env when set. No CSRF: it's a one-time bootstrap before any login.
$r->get ('/setup', $f('setup.php'), [mw_rate_limit('setup', 30, 600)]);
$r->post('/setup', $f('setup.php'), [mw_rate_limit('setup', 10, 600)]);
// Booking-fee status — public (no PII surfaced). /book polls this to decide
// whether to show the $5 CTA or the unlocked Google appointment embed.
$r->get('/booking/status',  $f('booking-status.php'),  [mw_rate_limit('booking_status', 60, 60)]);
$r->get('/booking/pricing', $f('booking-pricing.php'), [mw_rate_limit('booking_pricing', 60, 60)]);
// Public, admin-driven pricing/config — lets the front-end show live programme
// prices & fees without a redeploy (server stays authoritative at charge time).
$r->get('/config/public',   $f('config-public.php'),   [mw_rate_limit('config_public', 120, 60)]);
$r->get('/promo/active',     $f('promo-active.php'),    [mw_rate_limit('promo_active', 120, 60)]);
$r->get('/verify-certificate', $f('verify-certificate.php'), [mw_rate_limit('verify_cert', 60, 60)]);
// The Recital Hall — public programmes. No auth: a concert programme is meant
// to be forwarded to a grandparent, and only programmed/completed recitals
// are reachable, so a draft never leaks.
$r->get('/recitals',        $f('recital-public.php'), [mw_rate_limit('recitals', 120, 60)]);
$r->get('/recital/:slug',   $f('recital-public.php'), [mw_rate_limit('recital', 120, 60)]);
$r->post('/referral/capture', $f('referral-capture.php'), [mw_rate_limit('referral_capture', 30, 600)]);

// Academic session resolved from the calendar — applied silently by the form.
$r->get('/session/current', $f('session-current.php'), [mw_rate_limit('session_current', 120, 60)]);

// "Find Your Path" advisor — AI-driven recommendation (AI picks the programme +
// writes the rationale). Public + rate-limited; off unless ai_provider set, in
// which case the client falls back to its deterministic preview.
$r->get('/advisor/recommend', $f('advisor-recommend.php'), [mw_rate_limit('advisor_reco', 30, 600)]);

// Public academic catalogue (programmes, levels, courses) — drives the apply
// flow and the student "add a course" picker.
$r->get('/courses', $f('courses.php'), [mw_rate_limit('courses', 120, 60)]);
// Course week-by-week outline (programme plan + authored modules).
$r->get('/course/outline', $f('course-outline.php'), [mw_rate_limit('course_outline', 120, 60)]);

// Web-viewable invoice + signed policy. Replace the .html attachments that
// most mail clients render as source code with proper standalone pages
// (applicants click the link in the email and view in their browser, where
// "Save as PDF" + Print just work).
$r->get('/invoice/:ref',         $f('invoice.php'),         [mw_rate_limit('invoice', 30, 60)]);
$r->get('/tuition-invoice/:ref', $f('tuition-invoice.php'), [mw_rate_limit('invoice', 30, 60)]);
// Auto-generated OG/social card (flier-style PNG). Disk-cached per unique
// title/subtitle, so the rate limit only meets cold renders.
$r->get('/og', $f('og-image.php'), [mw_rate_limit('og', 60, 300)]);
$r->get('/policy/:ref',  $f('policy.php'),  [mw_rate_limit('policy',  30, 60)]);
// Web-viewable, printable course/programme certificate (issued on a pass).
$r->get('/certificate/:ref', $f('certificate.php'), [mw_rate_limit('certificate', 30, 60)]);

/* ─── Store / Library (public catalogue) ─── */
$r->get ('/store/items',       $f('store-list.php'),     [mw_rate_limit('store_list', 60, 60)]);
$r->get ('/store/item/:slug',  $f('store-detail.php'),   [mw_rate_limit('store_detail', 60, 60)]);
$r->post('/store/checkout',    $f('store-checkout.php'), [mw_csrf(), mw_rate_limit('store_checkout', 10, 60)]);

/* ─── Public forms (CSRF + rate-limited) ─── */
$r->post('/application', $f('application.php'), [mw_csrf(), mw_rate_limit('apply',       10, 600)]);
// MAM Scholars Initiative — opt-in scholarship assessment + status (§2c).
$r->post('/scholarship/apply',  $f('scholarship-apply.php'),  [mw_csrf(), mw_rate_limit('scholarship_apply', 6, 600)]);
$r->get ('/scholarship/status', $f('scholarship-status.php'), [mw_rate_limit('scholarship_status', 30, 600)]);
// Public applicant status lookup (reference + matching email; rate-limited).
$r->get ('/application/status', $f('application/status.php'), [mw_rate_limit('app_status', 30, 600)]);
// The family answers an offer (admission-decide.php): the token comes only from a
// status lookup that proved the reference and an email. CSRF + rate-limited.
$r->post('/application/offer', $f('application/offer.php'), [mw_csrf(), mw_rate_limit('app_offer', 10, 600)]);
// Summer Programme — public application form + status lookup.
// First-party headshot storage. Public because applicants are not signed in when
// they register; CSRF + a tight rate limit + GD re-encoding are the controls.
$r->post('/upload/headshot', $f('upload-headshot.php'), [mw_csrf(), mw_rate_limit('upload_headshot', 12, 600)]);
$r->get ('/media/headshot',  $f('media-headshot.php'),  [mw_rate_limit('media_headshot', 400, 600)]);
// Practice takes (§1.4). Unlike headshots this proxy is ACCESS-GATED inside the
// handler — a recording of a child playing is not "whoever holds the link".
$r->get ('/media/take',      $f('media-take.php'),      [mw_rate_limit('media_take', 240, 600)]);
// Stored files (v99, api/modules/integrations/lib/media-store.php): sign → PUT (to the bucket, or here) → done → read.
// Every read is checked by WHO is asking; a bucket file is then a ten-minute link.
$r->post('/media/sign',   $f('media/upload.php'), [mw_csrf(), mw_user(), mw_rate_limit('media_sign', 60, 600)]);
$r->put ('/media/put',    $f('media/upload.php'), [mw_user(), mw_rate_limit('media_put', 60, 600)]);
$r->post('/media/done',   function () use ($f) { $GLOBALS['mam_media_step'] = 'done'; ($f('media/upload.php'))(); },
         [mw_csrf(), mw_user(), mw_rate_limit('media_done', 60, 600)]);
$r->get ('/media/object', $f('media/object.php'), [mw_rate_limit('media_object', 600, 600)]);
// Live online classes (v101, api/modules/live/lib/live-classes.php): the token to join, a heartbeat, the register from the call.
$r->get ('/live/join',     $f('live/live.php'), [mw_user(), mw_rate_limit('live_join', 60, 600)]);
$r->post('/live/beat',     function () use ($f) { $GLOBALS['mam_live_step'] = 'beat'; ($f('live/live.php'))(); }, [mw_csrf(), mw_user(), mw_rate_limit_user('live_beat', 200, 3600), mw_rate_limit('live_beat_ip', 6000, 3600)]);
$r->post('/live/register', function () use ($f) { $GLOBALS['mam_live_step'] = 'register'; ($f('live/live.php'))(); }, [mw_csrf(), mw_user(), mw_rate_limit('live_reg', 60, 600)]);
// The class record (v122, api/modules/live/lib/live-record.php): what the page saw, chat (screened), the record, the family summary.
$r->post('/live/event',    function () use ($f) { $GLOBALS['mam_live_step'] = 'event'; ($f('live/live.php'))(); }, [mw_csrf(), mw_user(), mw_rate_limit_user('live_event', 300, 3600), mw_rate_limit('live_event_ip', 6000, 3600)]);
$r->post('/live/chat',     function () use ($f) { $GLOBALS['mam_live_step'] = 'chat'; ($f('live/live.php'))(); }, [mw_csrf(), mw_user(), mw_rate_limit_user('live_chat', 60, 600), mw_rate_limit('live_chat_ip', 1200, 600)]);
$r->get ('/live/record',   function () use ($f) { $GLOBALS['mam_live_step'] = 'record'; ($f('live/live.php'))(); }, [mw_user(), mw_rate_limit('live_record', 120, 600)]);
$r->get ('/live/summary',  function () use ($f) { $GLOBALS['mam_live_step'] = 'summary'; ($f('live/live.php'))(); }, [mw_user(), mw_rate_limit('live_summary', 120, 600)]);
// Scheduling integrations (calendar-feeds.php, kapso.php): subscribed calendars
// (the hashed token is the credential), one session's .ics, a person's own feeds,
// and Kapso's signed WhatsApp delivery webhook.
$r->get ('/calendar/feed',    $f('calendar/feed.php'),    [mw_rate_limit('cal_feed', 240, 600)]);
$r->get ('/calendar/session', $f('calendar/session.php'), [mw_user(), mw_rate_limit('cal_session', 120, 600)]);
$r->get ('/calendar/mine',    $f('calendar/mine.php'),    [mw_user(), mw_rate_limit('cal_mine', 120, 600)]);
$r->post('/calendar/mine',    $f('calendar/mine.php'),    [mw_csrf(), mw_user(), mw_rate_limit('cal_mine_w', 20, 600)]);
$r->post('/whatsapp/kapso-webhook', $f('whatsapp/kapso-hook.php'), [mw_rate_limit('wh_kapso', 600, 60)]);
// Video analysis worker (learning/lib/video-analysis.php): signed with the worker secret, not a cookie.
foreach (['claim', 'result', 'fail', 'heartbeat'] as $vaAction) {
    $r->post('/worker/video/' . $vaAction, function () use ($f, $vaAction) { $GLOBALS['mam_va_action'] = $vaAction; ($f('worker/video.php'))(); },
        [mw_rate_limit('va_worker_' . $vaAction, 240, 600)]);
}
$r->get ('/worker/video/fetch', $f('worker/video-fetch.php'), [mw_rate_limit('va_worker_fetch', 60, 600)]);
// JaaS webhooks: signed with the webhook secret, not a CSRF cookie.
$r->post('/hooks/jaas',    $f('live/hook.php'), [mw_rate_limit('wh_jaas', 600, 60)]);
// Growth timeline and goals (v102, api/modules/learning/lib/growth.php) — the library decides who may see whom.
$r->get ('/growth', $f('growth.php'), [mw_user(), mw_rate_limit('growth_read', 300, 600)]);
$r->post('/growth', $f('growth.php'), [mw_csrf(), mw_user(), mw_rate_limit('growth_write', 60, 600)]);
// Incidents (v103, safeguarding.php) — teachers record; a safeguarding one goes to the officer.
$r->get ('/incidents', $f('incidents.php'), [mw_user(), mw_rate_limit('inc_read', 120, 600)]);
$r->post('/incidents', $f('incidents.php'), [mw_csrf(), mw_user(), mw_rate_limit('inc_write', 30, 600)]);
// Authorised collectors and sign-out (v104, safeguarding.php) — staff of the child only.
$r->get ('/collectors', $f('collectors.php'), [mw_user(), mw_rate_limit('coll_read', 300, 600)]);
$r->post('/collectors', $f('collectors.php'), [mw_csrf(), mw_user(), mw_rate_limit('coll_write', 120, 600)]);
// Class spaces (v99, api/modules/community/lib/spaces.php) — every signed-in role; the library decides who sees what.
$r->get ('/spaces',       $f('spaces.php'), [mw_user(), mw_rate_limit('spaces_read', 600, 600)]);
$r->post('/spaces',       $f('spaces.php'), [mw_csrf(), mw_user(), mw_rate_limit('spaces_write', 120, 600)]);
// Safeguarding concerns (v99, api/modules/safeguarding/lib/safeguarding.php): anybody signed in can raise one.
$r->get ('/safeguarding/concern',  $f('safeguarding-concern.php'), [mw_user(), mw_rate_limit('sg_read', 60, 600)]);
$r->post('/safeguarding/concern',  $f('safeguarding-concern.php'), [mw_csrf(), mw_user(), mw_rate_limit('sg_raise', 10, 3600)]);
// The recital listen-back gallery. Same audio files as /media/take, a
// deliberately different lock: published performance + signed-in academy
// member, rather than "your own recording". See api/modules/community/lib/recital.php.
$r->get ('/media/recital-take', $f('media-recital-take.php'), [mw_rate_limit('media_recital', 240, 600)]);
$r->post('/summer/apply',  $f('summer/apply.php'),  [mw_csrf(), mw_rate_limit('summer_apply', 8, 600)]);
$r->get ('/summer/status', $f('summer/status.php'), [mw_rate_limit('summer_status', 30, 600)]);
// Gated tuition lookup for the /tuition payment page (reference + matching email).
$r->get ('/tuition/status', $f('tuition-status.php'), [mw_rate_limit('tuition_status', 30, 600)]);
// Server-side resumable application drafts + magic-link (A1).
$r->get ('/application/draft',       $f('application/draft.php'),       [mw_rate_limit('app_draft',  240, 600)]);
$r->post('/application/draft',       $f('application/draft.php'),       [mw_csrf(), mw_rate_limit('app_draft', 240, 600)]);
$r->post('/application/resume-link', $f('application/resume-link.php'), [mw_csrf(), mw_rate_limit('app_resume', 6, 600)]);
// First-party funnel beacon (A3). No CSRF — it's an append-only analytics
// signal sent via navigator.sendBeacon; bounded by the rate limit + a strict
// event allowlist, and Do-Not-Track is honoured inside the handler.
$r->post('/track', $f('track.php'), [mw_rate_limit('track', 300, 600)]);
$r->post('/newsletter',  $f('newsletter.php'),  [mw_csrf(), mw_rate_limit('newsletter',  5,  600)]);
// Unsubscribe is reached from email links / mail-client one-click — no CSRF
// cookie available, so it relies on a signed token instead. Both verbs map
// to the same handler (GET = human click page, POST = RFC 8058 one-click).
$r->get ('/newsletter/unsubscribe', $f('newsletter-unsubscribe.php'), [mw_rate_limit('unsubscribe', 60, 600)]);
$r->post('/newsletter/unsubscribe', $f('newsletter-unsubscribe.php'), [mw_rate_limit('unsubscribe', 60, 600)]);
$r->post('/contact',     $f('contact.php'),     [mw_csrf(), mw_rate_limit('contact',     5,  600)]);
// Instructor application form (emailed, tokenized invite — api/modules/admissions/lib/faculty.php).
$r->get ('/faculty-apply', $f('faculty-apply.php'), [mw_rate_limit('faculty_check', 30, 600)]);
$r->post('/faculty-apply', $f('faculty-apply.php'), [mw_csrf(), mw_rate_limit('faculty_apply', 6, 600)]);

/* ─── Payments ─── */
$r->group('/payment', function (MamRouter $r) use ($f) {
    $r->post('/initialize', $f('payment-init.php'),   [mw_csrf(), mw_rate_limit('payment_init',   20, 600)]);
    $r->post('/verify',     $f('payment-verify.php'), [mw_csrf(), mw_rate_limit('payment_verify', 30, 600)]);
    // Webhooks rely on HMAC signatures, not CSRF cookies. Rate-limited so an
    // unauthenticated flood can't fill webhook_events with raw payloads (the
    // handlers also reject an invalid signature before persisting).
    $r->post('/webhook/paystack',    $f('webhook-paystack.php'),    [mw_rate_limit('wh_paystack', 120, 60)]);
    $r->post('/webhook/flutterwave', $f('webhook-flutterwave.php'), [mw_rate_limit('wh_flutterwave', 120, 60)]);
});

/* ─── Auth ─── */
$r->group('/auth', function (MamRouter $r) use ($f) {
    $r->get ('/me',                $f('auth/me.php'));
    $r->post('/login',             $f('auth/login.php'),            [mw_csrf(), mw_rate_limit_failures('login', 8)]);
    $r->post('/pick',              $f('auth/pick.php'),             [mw_csrf(), mw_rate_limit_failures('login', 8)]);
    $r->post('/logout',            $f('auth/logout.php'),           [mw_csrf()]);
    $r->post('/change-password',   $f('auth/change-password.php'),  [mw_csrf(), mw_user()]);
    $r->post('/request-reset',     $f('auth/request-reset.php'),    [mw_csrf(), mw_rate_limit('reset_request',  5,  600)]);
    $r->post('/perform-reset',     $f('auth/perform-reset.php'),    [mw_csrf(), mw_rate_limit('reset_perform', 10, 600)]);
    // Session management (P5): see + revoke your active sessions.
    $r->get ('/sessions',          $f('auth/sessions.php'),         [mw_user()]);
    $r->post('/revoke-session',    $f('auth/revoke-session.php'),   [mw_csrf(), mw_user()]);
    $r->post('/revoke-others',     $f('auth/revoke-others.php'),    [mw_csrf(), mw_user()]);
});

/* ─── Attendance QR self-check-in (student scans the instructor's session QR; #9/#10) ─── */
// Cohort-model twin: self-check-in against a class_session → session_attendance (P2).
$r->post('/attendance/session-checkin', $f('attendance-session-checkin.php'), [mw_csrf(), mw_role('student'), mw_rate_limit('attendance_checkin', 30, 600)]);

/* ─── Drive file proxy: access-gated fetch of a Drive-backed resource (#5) ─── */
$r->get('/drive/file', $f('drive-file.php'), [mw_rate_limit('drive_file', 120, 600)]);

/* ─── Public progress report (token-gated, no auth required) ─── */
$r->get('/report',         $f('report.php'),         [mw_rate_limit('progress_report', 60, 600)]);
// Printable (PDF-ready) HTML variant of the same token-gated report.
$r->get('/report-print',   $f('report-print.php'),   [mw_rate_limit('progress_report', 60, 600)]);
// Learner progress lookup by enrollment ref (public, no login required).
// Rate-limited tightly (5 per min per IP) to deter enumeration.
$r->get('/learner-lookup', $f('learner-lookup.php'), [mw_rate_limit('learner_lookup', 5, 60)]);

/* ─── Studio AI practice feedback (any signed-in user; S3) ─── */
/* Practice Studio · Transcribe (Klangio audio→notation, api/modules/integrations/lib/klangio.php). POST submits a
   clip, GET polls or streams a result. Signed-in only: each submission spends a paid quota. */
$r->post('/transcribe', $f('transcribe.php'), [mw_csrf(), mw_user(), mw_rate_limit('transcribe', 12, 600)]);
$r->get ('/transcribe', $f('transcribe.php'), [mw_user(), mw_rate_limit('transcribe_poll', 180, 60)]);
$r->post('/studio/feedback', $f('studio/feedback.php'), [mw_csrf(), mw_user(), mw_rate_limit('studio_feedback', 60, 600)]);

/* ─── Studio leaderboard (opt-in; S2) ─── */
$r->post('/studio/score',       $f('studio/score.php'),       [mw_csrf(), mw_role('student'), mw_rate_limit('studio_score', 60, 600)]);
$r->get ('/studio/leaderboard', $f('studio/leaderboard.php'), [mw_user(), mw_rate_limit('studio_board', 120, 600)]);
// Shareable score card (public SVG; inputs clamped + escaped).
$r->get ('/studio/card',        $f('studio/card.php'),        [mw_rate_limit('studio_card', 120, 600)]);

/* ─── Notification centre (any signed-in user; LMS L3) ─── */
$r->get ('/referrals',          $f('referrals.php'),         [mw_user(), mw_rate_limit('referrals', 120, 600)]);
$r->get ('/notifications',      $f('notifications/list.php'), [mw_user(), mw_rate_limit('notif_list', 240, 600)]);
$r->post('/notifications/read', $f('notifications/read.php'), [mw_csrf(), mw_user(), mw_rate_limit('notif_read', 240, 600)]);

/* ─── Student portal ─── */
$r->group('/student', function (MamRouter $r) use ($f) {
    $r->get ('/dashboard',           $f('student/dashboard.php'),           [mw_role('student')]);
    $r->get ('/courses',             $f('student/courses.php'),             [mw_role('student')]);
    // Internal wallet (#12): read-only balance/history + store-only redemption.
    $r->get ('/wallet',              $f('student/wallet.php'),              [mw_role('student')]);
    $r->post('/store-redeem',        $f('student/store-redeem.php'),        [mw_csrf(), mw_role('student'), mw_rate_limit('store_redeem', 20, 600)]);
    $r->post('/add-course',          $f('student/add-course.php'),          [mw_csrf(), mw_role('student'), mw_rate_limit('add_course', 30, 600)]);
    $r->post('/update-profile',      $f('student/update-profile.php'),      [mw_csrf(), mw_role('student')]);
    $r->post('/avatar',              $f('student/avatar.php'),              [mw_csrf(), mw_role('student'), mw_rate_limit('student_avatar', 20, 600)]);
    $r->post('/practice-log',        $f('student/practice-log.php'),        [mw_csrf(), mw_role('student')]);
    $r->post('/assignment-complete', $f('student/assignment-complete.php'), [mw_csrf(), mw_role('student')]);
    // Per-component gradebook breakdown for one of the student's own courses.
    $r->get ('/assessments',         $f('student/assessments.php'),         [mw_role('student')]);
    // AI progress note (provider-agnostic gateway; off unless ai_provider set).
    $r->get ('/ai-narrative',        $f('student/ai-narrative.php'),        [mw_role('student'), mw_rate_limit('ai_narrative', 20, 600)]);
    // AI practice coach (L4) — a weekly plan from the student's own logs/results.
    $r->get ('/practice-coach',      $f('student/practice-coach.php'),      [mw_role('student'), mw_rate_limit('practice_coach', 20, 600)]);
    // Cohort session attendance (LMS L2 dual-read view).
    $r->get ('/session-attendance',  $f('student/session-attendance.php'),  [mw_role('student')]);
    // Submissions against assignments (LMS L2).
    $r->post('/submit',              $f('student/submit.php'),              [mw_csrf(), mw_role('student'), mw_rate_limit('submit', 60, 600)]);
    $r->post('/analysis-measurements', $f('student/analysis-measurements.php'), [mw_csrf(), mw_role('student'), mw_rate_limit('va_measure', 60, 600)]);
    // §1.4 — submit a recorded take (audio) against one of your own assignments.
    $r->post('/take',                $f('student/take.php'),                [mw_csrf(), mw_role('student'), mw_rate_limit('take_upload', 20, 600)]);
    $r->get ('/submissions',         $f('student/submissions.php'),         [mw_role('student')]);
    // The Recital Hall — see open calls, offer a polished piece, track it.
    $r->get ('/recitals',            $f('student/recitals.php'),            [mw_role('student')]);
    $r->post('/recitals',            $f('student/recitals.php'),            [mw_csrf(), mw_role('student'), mw_rate_limit('recital_propose', 30, 600)]);
    $r->get ('/repertoire',          $f('student/repertoire.php'),          [mw_role('student')]);
    $r->post('/repertoire',          $f('student/repertoire.php'),          [mw_csrf(), mw_role('student')]);
    $r->get ('/challenges',          $f('student/challenges.php'),          [mw_role('student')]);
    $r->post('/challenges',          $f('student/challenges.php'),          [mw_csrf(), mw_role('student')]);
    $r->get ('/makeup',              $f('student/makeup.php'),              [mw_role('student')]);
    // Full programme curriculum for the Curriculum tab.
    $r->get ('/curriculum',          $f('student/curriculum.php'),          [mw_role('student'), mw_rate_limit('student_curriculum', 30, 60)]);
    // Upcoming class sessions from LMS L2 cohorts.
    $r->get ('/upcoming-sessions',   $f('student/upcoming-sessions.php'),   [mw_role('student')]);
    // Support hub: feedback, surveys, tickets.
    $r->get ('/feedback',            $f('student/feedback.php'),            [mw_role('student')]);
    $r->post('/feedback',            $f('student/feedback.php'),            [mw_csrf(), mw_role('student'), mw_rate_limit('feedback', 20, 600)]);
    $r->get ('/surveys',             $f('student/surveys.php'),             [mw_role('student')]);
    $r->post('/surveys',             $f('student/surveys.php'),             [mw_csrf(), mw_role('student'), mw_rate_limit('survey_respond', 30, 600)]);
    $r->get ('/tickets',             $f('student/tickets.php'),             [mw_role('student')]);
    $r->post('/tickets',             $f('student/tickets.php'),             [mw_csrf(), mw_role('student'), mw_rate_limit('ticket_create', 10, 600)]);
    // Own progress report — same data as the public report but authenticated.
    // Also handles enrollment-ref generation and token management.
    $r->get ('/progress',            $f('student/progress.php'),            [mw_role('student')]);
    $r->post('/progress',            $f('student/progress.php'),            [mw_csrf(), mw_role('student'), mw_rate_limit('student_progress', 20, 600)]);
    // Per-session instructor-submitted progress reports for the student.
    $r->get ('/session-reports',     $f('student/session-reports.php'),     [mw_role('student')]);
    // The student portal v2 — ONE payload per screen (Home/Train/Learn/Attend/More).
    // Mirrors GET /api/instructor/portal; see api/modules/portals/lib/student-portal.php for why
    // a provider layer rather than six more routes.
    $r->get ('/portal',              $f('student/portal.php'),              [mw_role('student')]);
    // The student's own ID card: claim it when enrolled and none was issued.
    $r->post('/id-card',             $f('student/id-card.php'),             [mw_csrf(), mw_role('student'), mw_rate_limit('student_id_card', 5, 600)]);
    // An adult student pays their own fee invoice (they are its payer).
    $r->post('/fee-pay',             $f('student/fee-pay.php'),             [mw_csrf(), mw_role('student'), mw_rate_limit('fee_pay', 20, 3600)]);
    // Waitlist: join or leave a cohort queue when class is at capacity.
    $r->get ('/waitlist',            $f('student/waitlist.php'),            [mw_role('student')]);
    $r->post('/waitlist',            $f('student/waitlist.php'),            [mw_csrf(), mw_role('student'), mw_rate_limit('student_waitlist', 20, 600)]);
    // ID card: student views their own card serial and QR payload.
    $r->get ('/my-card',             $f('student/my-card.php'),             [mw_role('student')]);

    // Paid rescheduling (LMS 2.0 Part C) — server-priced request + wallet pay.
    $r->get ('/reschedule',          $f('student/reschedule.php'),          [mw_role('student')]);
    $r->post('/reschedule',          $f('student/reschedule.php'),          [mw_csrf(), mw_role('student'), mw_rate_limit('reschedule', 30, 600)]);

    // NGG-style check-in — private dashboard (GET) + daily self check-in (POST).
    $r->get ('/checkin',             $f('student/checkin.php'),             [mw_role('student')]);
    $r->post('/checkin',             $f('student/checkin.php'),             [mw_csrf(), mw_role('student'), mw_rate_limit('checkin', 30, 600)]);

    // Student gradebook — GPA / trend / percentile / results.
    $r->get ('/grades',              $f('student/grades.php'),              [mw_role('student')]);

    // Punctuality accountability ledger + §15 exception requests — PDF §13, §37.
    $r->get ('/accountability',      $f('student/accountability.php'),      [mw_role('student')]);
    $r->post('/accountability',      $f('student/accountability.php'),      [mw_csrf(), mw_role('student'), mw_rate_limit('acct_exception', 20, 3600)]);

    // MAM Mastery Score™ + the six-level competency scale — PDF §23-24.
    $r->get ('/mastery',             $f('student/mastery.php'),             [mw_role('student')]);

    // Pre-class learning + teach-back (LMS 2.0, PDF §8-9).
    $r->get ('/preclass',            $f('student/preclass.php'),            [mw_role('student')]);
    $r->post('/preclass',            $f('student/preclass.php'),            [mw_csrf(), mw_role('student'), mw_rate_limit('preclass', 40, 600)]);

    // Lessons: the syllabus with questions and per-student progress (v97, api/modules/learning/lib/lessons.php).
    $r->get ('/lessons',             $f('student/lessons.php'),             [mw_role('student')]);
    $r->post('/lessons',             $f('student/lessons.php'),             [mw_csrf(), mw_role('student'), mw_rate_limit('lesson_submit', 150, 600)]);
});

/* ─── Parent portal (LMS 2.0, PDF §26) ─── */
$r->group('/parent', function (MamRouter $r) use ($f) {
    $r->get('/children', $f('parent/children.php'), [mw_role('parent')]);
    $r->get('/child',    $f('parent/child.php'),    [mw_role('parent')]);
    // Reset my child's password (identity module): scope-checked, audited, a link.
    $r->post('/child-reset', $f('parent/child-reset.php'), [mw_csrf(), mw_role('parent'), mw_rate_limit('child_reset', 10, 3600)]);
    $r->get('/collectors', $f('parent/collectors.php'), [mw_role('parent')]);   // v104, read-only
    // The recital evening: seats and who may collect the child (recital-day.php).
    $r->post('/recital', $f('parent/recital.php'), [mw_csrf(), mw_role('parent'), mw_rate_limit_user('parent_recital', 60, 3600)]);
    $r->post('/consent', $f('parent/consent.php'),  [mw_csrf(), mw_role('parent', 'admin')]);
    $r->get ('/consent', $f('parent/consent.php'),  [mw_role('parent', 'admin')]);   // with its history (v127)
    // Ratified termly reports (guardian redesign §3.3). The design writes these
    // as /api/guardian/*; they live here because /parent is this repo's guardian
    // namespace and role, and a parallel group would mean two middleware stacks
    // to keep in step for one audience.
    $r->get ('/reports', $f('parent/reports.php'), [mw_role('parent')]);
    $r->post('/appeal',  $f('parent/appeal.php'),  [mw_csrf(), mw_role('parent'), mw_rate_limit('appeal', 10, 3600)]);
    // The whole Home screen in one request: a phone on metered data should not
    // make four round trips to draw one card.
    $r->get ('/dashboard', $f('parent/dashboard.php'), [mw_role('parent')]);
    // Fees, and the four kinds of aid (§3.4). Every scope reaches these,
    // including billing-only — that is what the scope exists for.
    $r->get ('/fees',    $f('parent/fees.php'),    [mw_role('parent')]);
    $r->post('/plan',    $f('parent/plan.php'),    [mw_csrf(), mw_role('parent')]);
    $r->post('/fee-pay', $f('parent/fee-pay.php'), [mw_csrf(), mw_role('parent'), mw_rate_limit('fee_pay', 20, 3600)]);
    $r->post('/fee-transfer', $f('parent/fee-transfer.php'), [mw_csrf(), mw_role('parent'), mw_rate_limit('fee_transfer', 10, 3600)]);
    // Query an invoice, answer a counter-offer, use a discount code (fee-review.php, v100).
    $r->post('/fee-query',    $f('parent/fee-query.php'),    [mw_csrf(), mw_role('parent'), mw_rate_limit('fee_query', 20, 3600)]);
    $r->get ('/bursary', $f('parent/bursary.php'), [mw_role('parent')]);
    $r->post('/bursary', $f('parent/bursary.php'), [mw_csrf(), mw_role('parent'), mw_rate_limit('bursary', 5, 3600)]);
    // Offers on a child's application, answered in the portal (admission-decide.php).
    $r->get ('/offers',  $f('parent/offers.php'),  [mw_role('parent')]);
    $r->post('/offers',  $f('parent/offers.php'),  [mw_csrf(), mw_role('parent'), mw_rate_limit('parent_offer', 10, 600)]);
    $r->get ('/makeup',  $f('parent/makeup.php'),  [mw_role('parent')]);
    $r->post('/makeup',  $f('parent/makeup.php'),  [mw_csrf(), mw_role('parent'), mw_rate_limit_user('parent_makeup', 30, 3600)]);
    // Threads + how the academy reaches a family.
    $r->get ('/threads',      $f('parent/threads.php'),     [mw_role('parent')]);
    $r->post('/thread-post',  $f('parent/thread-post.php'), [mw_csrf(), mw_role('parent'), mw_rate_limit('thread', 40, 3600)]);
    $r->post('/channels',     $f('parent/channels.php'),    [mw_csrf(), mw_role('parent')]);
});

/* ─── Instructor portal ─── */
$r->group('/instructor', function (MamRouter $r) use ($f) {
    $r->get ('/dashboard',        $f('instructor/dashboard.php'),       [mw_role('instructor', 'admin')]);
    $r->get ('/student',          $f('instructor/student.php'),         [mw_role('instructor', 'admin')]);
    // Per-session QR check-in token for a class the instructor teaches (#9/#10).
    // The Grade entry sheet. The SERVER decides whether video travels with a
    // criterion — see the route file and api/modules/learning/lib/marking.php.
    $r->get ('/marking-sheet',    $f('instructor/marking-sheet.php'),   [mw_role('instructor', 'admin')]);
    // The instructor portal v2 — one payload per screen (api/modules/portals/lib/instructor-portal.php).
    $r->get ('/portal',           $f('instructor/portal.php'),          [mw_role('instructor', 'admin')]);
    // The instructor's half of the termly report. It writes a DRAFT; the
    // Examinations panel is the only thing that releases one to a family.
    $r->post('/report',           $f('instructor/report.php'),          [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('iportal_report', 120, 600)]);
    $r->post('/update-profile',   $f('instructor/update-profile.php'),  [mw_csrf(), mw_role('instructor', 'admin')]);
    // The teacher's desk (instructor-desk.php): availability, time off, training, family messages, Ask.
    $r->post('/availability',     $f('instructor/availability.php'),    [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit_user('iportal_avail', 60, 3600)]);
    $r->post('/time-off',         $f('instructor/time-off.php'),        [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit_user('iportal_timeoff', 30, 3600)]);
    // Lesson plans (lesson-plans.php): save / submit / withdraw / reopen / log. The office decides on the console.
    $r->post('/lesson-plan',      $f('instructor/lesson-plan.php'),     [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit_user('iportal_lplan', 240, 3600)]);
    $r->post('/training',         $f('instructor/training.php'),        [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit_user('iportal_training', 30, 3600)]);
    $r->get ('/thread',           $f('instructor/thread.php'),          [mw_role('instructor', 'admin')]);
    $r->post('/thread-post',      $f('instructor/thread-post.php'),     [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit_user('iportal_thread', 60, 3600)]);
    $r->post('/ask',              $f('instructor/ask.php'),             [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit_user('iportal_ask', 120, 3600)]);
    $r->post('/announce',         $f('instructor/announce.php'),        [mw_csrf(), mw_role('instructor', 'admin')]);
    // The teacher's word on a recital piece (recital-hall.php); the lib checks they teach the student.
    $r->post('/recital-verdict',  $f('instructor/recital-verdict.php'), [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit_user('recital_verdict', 120, 3600)]);
    $r->post('/live-prefs',       $f('instructor/live-prefs.php'),      [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit_user('live_prefs', 60, 3600)]);
    $r->post('/resource',         $f('instructor/resource.php'),        [mw_csrf(), mw_role('instructor', 'admin')]);
    // File upload to Drive via the Apps Script gateway (#5) → stored as a resource.
    $r->post('/drive-upload',     $f('instructor/drive-upload.php'),    [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('drive_upload', 40, 600)]);
    $r->post('/assignment',        $f('instructor/assignment.php'),        [mw_csrf(), mw_role('instructor', 'admin')]);
    $r->post('/assignment-delete', $f('instructor/assignment-delete.php'), [mw_csrf(), mw_role('instructor', 'admin')]);
    $r->post('/assignment-update', $f('instructor/assignment-update.php'), [mw_csrf(), mw_role('instructor', 'admin')]);
    // LMS gradebook — weekly weighted assessments → auto-computed results.
    $r->get ('/gradebook',        $f('instructor/gradebook.php'),       [mw_role('instructor', 'admin')]);
    $r->get ('/analytics',        $f('instructor/analytics.php'),       [mw_role('instructor', 'admin')]);
    $r->get ('/assessments',      $f('instructor/assessments.php'),     [mw_role('instructor', 'admin')]);
    $r->get ('/earnings',         $f('instructor/earnings.php'),        [mw_role('instructor', 'admin')]);
    $r->get ('/curriculum',       $f('instructor/curriculum.php'),      [mw_role('instructor', 'admin')]);
    $r->post('/curriculum',       $f('instructor/curriculum.php'),      [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('curriculum_propose', 40, 600)]);
    $r->post('/assess',           $f('instructor/assess.php'),          [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('assess', 120, 600)]);
    // LMS L2 — cohort scheduling + session attendance.
    $r->get ('/sessions',           $f('instructor/sessions.php'),           [mw_role('instructor', 'admin')]);
    $r->post('/sessions',           $f('instructor/sessions.php'),           [mw_csrf(), mw_role('instructor', 'admin')]);
    $r->get ('/session-attendance', $f('instructor/session-attendance.php'), [mw_role('instructor', 'admin')]);
    $r->post('/session-attendance', $f('instructor/session-attendance.php'), [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('sess_att', 240, 600)]);
    // The group ("general") check-in — one action for a whole roster. Summer camp
    // arrives together; a card queue for twenty children is not a register.
    $r->post('/session-checkin-all', $f('instructor/session-checkin-all.php'), [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('sess_att_all', 60, 600)]);
    // Paid rescheduling (LMS 2.0 Part C) — approve/decline queue for owned cohorts.
    $r->get ('/reschedule',         $f('instructor/reschedule.php'),         [mw_role('instructor', 'admin')]);
    $r->post('/reschedule',         $f('instructor/reschedule.php'),         [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('reschedule_decide', 60, 600)]);
    // Rubric management + rubric-grid competency scoring (LMS 2.0, PDF §20-21).
    $r->get ('/rubrics',            $f('instructor/rubrics.php'),            [mw_role('instructor', 'admin')]);
    $r->post('/rubrics',            $f('instructor/rubrics.php'),            [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('rubrics', 60, 600)]);
    // Pre-class command centre + teach-back review + module content (§17-19).
    $r->get ('/preclass',           $f('instructor/preclass.php'),           [mw_role('instructor', 'admin')]);
    $r->post('/preclass',           $f('instructor/preclass.php'),           [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('preclass_ins', 80, 600)]);
    // Lessons: written answers to mark, and ticking a lesson done (v97, api/modules/learning/lib/lessons.php).
    $r->get ('/lessons',            $f('instructor/lessons.php'),            [mw_role('instructor', 'admin')]);
    $r->post('/lessons',            $f('instructor/lessons.php'),            [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('lesson_mark', 200, 600)]);
    // Module status + carry-forward (LMS 2.0, PDF §6-7, 29-30).
    $r->get ('/module',             $f('instructor/module.php'),             [mw_role('instructor', 'admin')]);
    $r->post('/module',             $f('instructor/module.php'),             [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('module_status', 80, 600)]);
    // Instructor clock-in/out + meeting view (LMS 2.0, PDF §10-11, 14).
    $r->get ('/clock',              $f('instructor/clock.php'),              [mw_role('instructor', 'admin')]);
    $r->post('/clock',              $f('instructor/clock.php'),              [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('clock', 60, 600)]);
    // Attendance status + mode correction across the full §12/§16 vocabulary.
    $r->post('/attendance-status',  $f('instructor/attendance-status.php'),  [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('att_status', 200, 600)]);
    // Per-session QR check-in token for a cohort session (P2 twin of attendance-qr).
    $r->get ('/session-attendance-qr', $f('instructor/session-attendance-qr.php'), [mw_role('instructor', 'admin')]);
    // ID card scan: instructor scans a student's card QR to mark attendance.
    $r->post('/card-scan', $f('instructor/card-scan.php'), [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('card_scan', 240, 600)]);
    $r->post('/lesson-record',         $f('instructor/lesson-record.php'),          [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('lesson_record', 60, 600)]);
    // Post-session progress report (v46): per-student form → email + 2-hr deadline fine.
    $r->get ('/progress-report',       $f('instructor/progress-report.php'),        [mw_role('instructor', 'admin')]);
    $r->post('/progress-report',       $f('instructor/progress-report.php'),        [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('progress_report', 120, 600)]);
    // Submissions review + feedback (LMS L2) + AI grading assist (L4).
    $r->get ('/submissions',        $f('instructor/submissions.php'),     [mw_role('instructor', 'admin')]);
    $r->get ('/markers',            $f('instructor/markers.php'),         [mw_role('instructor', 'admin')]);
    $r->post('/markers',            $f('instructor/markers.php'),         [mw_csrf(), mw_role('instructor', 'admin')]);
    $r->post('/feedback',           $f('instructor/feedback.php'),        [mw_csrf(), mw_role('instructor', 'admin')]);
    $r->post('/feedback-draft',     $f('instructor/feedback-draft.php'),  [mw_csrf(), mw_role('instructor', 'admin'), mw_rate_limit('ai_draft', 30, 600)]);
});

/* ─── Admin (JSON endpoints; the HTML dashboard is at /admin/) ─── */
$r->group('/admin', function (MamRouter $r) use ($f) {
    // RBAC: sensitive control is super-only; operational endpoints allow managers.
    $r->get ('/list-users',      $f('admin/list-users.php'),     [mw_admin_cap('users')]);
    $r->get ('/fee-evidence',    $f('admin/fee-evidence.php'),   [mw_admin_cap('fees')]);
    // The console's ⌘K palette. Read-only, capped at six rows a group, and
    // gated on `users` because every group it returns can name a person.
    $r->get ('/search',          $f('admin/search.php'),         [mw_admin_cap('users')]);
    $r->post('/create-user',     $f('admin/create-user.php'),    [mw_csrf(), mw_admin_cap('users')]);
    $r->post('/reset-password',  $f('admin/reset-password.php'), [mw_csrf(), mw_admin_cap('users')]);
    $r->post('/mail-test',       $f('admin/mail-test.php'),      [mw_csrf(), mw_admin_cap('mail'), mw_rate_limit('mail_test', 10, 600)]);
    // Outbound-mail outbox: viewing is operational; re-sending is super-only.
    $r->get ('/mail-log',        $f('admin/mail-log.php'),       [mw_admin_cap('view')]);
    $r->post('/mail-retry',      $f('admin/mail-retry.php'),     [mw_csrf(), mw_admin_cap('mail'), mw_rate_limit('mail_retry', 30, 600)]);
    $r->post('/migrate',         $f('admin/migrate.php'),        [mw_csrf(), mw_admin_cap('migrate'), mw_rate_limit('migrate', 5, 300)]);
    // Form builder + AI generation (v46): survey & progress-report templates.
    $r->get ('/survey-forms', $f('admin/survey-forms.php'), [mw_admin_cap('content')]);
    $r->post('/survey-forms', $f('admin/survey-forms.php'), [mw_csrf(), mw_admin_cap('content'), mw_rate_limit('survey_forms', 30, 600)]);
    // Store catalogue admin CRUD (one file dispatches by method).
    $r->get ('/store/items',     $f('admin/store-items.php'),    [mw_admin_cap('view')]);
    $r->post('/store/items',     $f('admin/store-items.php'),    [mw_csrf(), mw_admin_cap('store_catalog')]);
    // LMS course-registration approvals + instructor assignment (operational).
    $r->get ('/course-enrollments', $f('admin/course-enrollments.php'), [mw_admin_cap('enrollments')]);
    $r->post('/course-enrollments', $f('admin/course-enrollments.php'), [mw_csrf(), mw_admin_cap('enrollments')]);
    // Standard curriculum authoring + JSON/CSV import & export (one file by method).
    $r->get ('/curriculum',         $f('admin/curriculum.php'),         [mw_admin_cap('curriculum')]);
    $r->post('/curriculum',         $f('admin/curriculum.php'),         [mw_csrf(), mw_admin_cap('curriculum'), mw_rate_limit('curriculum', 120, 600)]);
    // Assign admin tiers (super-only).
    // Inline field editing (§4.4). The per-field admin capability is enforced
    // INSIDE the handler, from the field's own allowlist entry — a blanket cap
    // here would mean whoever may rename a cohort may rewrite the catalogue.
    $r->post('/inline-edit',     $f('admin/inline-edit.php'),    [mw_csrf(), mw_user(), mw_rate_limit('inline_edit', 240, 600)]);
    $r->post('/set-admin-tier',  $f('admin/set-admin-tier.php'), [mw_csrf(), mw_admin_cap('rbac')]);
    $r->post('/set-student-type', $f('admin/set-student-type.php'), [mw_csrf(), mw_admin_cap('users')]);
    $r->post('/wallet-credit',    $f('admin/wallet-credit.php'),    [mw_csrf(), mw_admin_cap('users')]);
    // AI placement assist (L4 / A4) — advisory pathway/level suggestion for an
    // application. Operational (admissions); rate-limited; off unless ai_provider set.
    $r->get ('/placement',       $f('admin/placement.php'),      [mw_admin_cap('admissions'), mw_rate_limit('ai_placement', 30, 600)]);
    $r->get ('/ai-triage',       $f('admin/ai-triage.php'),      [mw_admin_cap('admissions'), mw_rate_limit('ai_triage', 30, 600)]);
    // Media & documents library — aggregated class resources + portal photos.
    // Recital curation. Capability is 'curriculum': programming a recital is an
    // academic judgement about what a student is ready to perform.
    $r->get ('/recitals',        $f('admin/recitals.php'),       [mw_admin_cap('curriculum')]);
    $r->post('/recitals',        $f('admin/recitals.php'),       [mw_csrf(), mw_admin_cap('curriculum'), mw_rate_limit('admin_recitals', 120, 600)]);
    $r->get ('/media',           $f('admin/media.php'),          [mw_admin_cap('media')]);
    // Support hub — feedback, surveys, tickets (operational; super for full access).
    $r->get ('/support',         $f('admin/support.php'),        [mw_admin_cap('view')]);
    $r->post('/support',         $f('admin/support.php'),        [mw_csrf(), mw_admin_cap('support'), mw_rate_limit('admin_support', 60, 600)]);
    // Progress report token management (admin generates learner links).
    $r->get ('/progress-report', $f('admin/progress-report.php'), [mw_admin_cap('view')]);
    $r->post('/progress-report', $f('admin/progress-report.php'), [mw_csrf(), mw_admin_cap('enrollments'), mw_rate_limit('progress_token', 30, 600)]);
    // Instructor fine management.
    $r->get ('/fines', $f('admin/fines.php'), [mw_admin_cap('view')]);
    $r->post('/fines', $f('admin/fines.php'), [mw_csrf(), mw_admin_cap('enrollments'), mw_rate_limit('admin_fines', 60, 600)]);
    // Accountability ledger — punctuality charges + §15 waiver decisions.
    $r->get ('/accountability', $f('admin/accountability.php'), [mw_admin_cap('view')]);
    $r->post('/accountability', $f('admin/accountability.php'), [mw_csrf(), mw_admin_cap('enrollments'), mw_rate_limit('admin_accountability', 60, 600)]);
    // Upper Admin strategic intelligence + drill-down — PDF §34-35.
    $r->get ('/upper', $f('admin/upper.php'), [mw_admin_cap('settings')]);
    // The unified student academic record — PDF §43.
    $r->get ('/academic-record', $f('admin/academic-record.php'), [mw_admin_cap('users')]);
    // Meeting reconciliation import (Meet CSV / Jitsi) — PDF §11.
    $r->post('/meet-reconcile', $f('admin/meet-reconcile.php'), [mw_csrf(), mw_admin_cap('enrollments'), mw_rate_limit('admin_meet', 30, 600)]);
    // Guardian ↔ student links + parent provisioning — PDF §26.
    $r->get ('/parent-link', $f('admin/parent-link.php'), [mw_admin_cap('view')]);
    $r->post('/parent-link', $f('admin/parent-link.php'), [mw_csrf(), mw_admin_cap('enrollments'), mw_rate_limit('admin_parent', 60, 600)]);
    // LMS 2.0 academic analytics — academy health, instructor performance (§32-35).
    $r->get ('/analytics', $f('admin/analytics.php'), [mw_admin_cap('view')]);
    // Enterprise scheduling: academy-wide calendar + cohort waitlist management.
    $r->get ('/schedule', $f('admin/schedule.php'),  [mw_admin_cap('view')]);
    $r->get ('/waitlist', $f('admin/waitlist.php'),  [mw_admin_cap('enrollments')]);
    $r->post('/waitlist', $f('admin/waitlist.php'),  [mw_csrf(), mw_admin_cap('enrollments')]);
    // On-demand self-heal: re-runs criticalRepairs + required-column verification; returns status report.
    $r->get ('/heal',     $f('admin/heal.php'),      [mw_admin_cap('settings'), mw_rate_limit('admin_heal', 10, 300)]);
    // Summer programme admin: list applications + update status.
    $r->get ('/summer',         $f('admin/summer.php'), [mw_admin_cap('admissions')]);
    $r->post('/summer/status',  $f('admin/summer.php'), [mw_csrf(), mw_admin_cap('admissions')]);
    // Headshot upload for staff fixing a card photo. Same handler as the public
    // route, but admin-gated — so it carries a limit fit for working through a
    // batch of students rather than the tight cap an anonymous form needs.
    $r->post('/upload-headshot', $f('upload-headshot.php'), [mw_csrf(), mw_admin_cap('enrollments'), mw_rate_limit('admin_upload_headshot', 120, 600)]);
    // ID cards: list all cards + admin actions (reissue, revoke, mark printed).
    $r->get ('/id-cards',       $f('admin/id-cards.php'),      [mw_admin_cap('enrollments')]);
    $r->post('/id-cards',       $f('admin/id-cards.php'),      [mw_csrf(), mw_admin_cap('enrollments')]);
    $r->post('/session-remind', $f('admin/session-remind.php'), [mw_csrf(), mw_admin_cap('enrollments')]);
});

/* ─── Dispatch ─── */
$route  = '/' . trim((string)($_GET['route'] ?? ''), '/');
// Versioned prefix: /api/v1/... is an alias of the current (v1) surface, so
// integrations can pin a major. An unknown major fails loudly instead of
// silently hitting the wrong contract.
if (preg_match('#^/v(\d+)(/.*)?$#', $route, $vm)) {
    if ((int)$vm[1] !== (int)explode('.', MAM_API_VERSION)[0]) {
        mam_fail('unsupported_api_version', 404, ['supported' => 'v' . explode('.', MAM_API_VERSION)[0], 'requested' => 'v' . $vm[1]]);
    }
    $route = ($vm[2] ?? '') !== '' ? $vm[2] : '/';
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$r->dispatch($method, $route);
