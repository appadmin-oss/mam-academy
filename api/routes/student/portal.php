<?php
/**
 * GET /api/student/portal?screen=home|train|learn|attend|more|money|repertoire|card|
 *     work|courses|syllabus[&program=]|notices|reschedule|recitals|orders|support|account|applications
 *   → the payload for ONE screen of the student portal v2.
 *
 * One request per screen rather than one per panel: the design is mobile-first
 * and its readers are on Nigerian mobile data, where six round trips to paint
 * a dashboard is the difference between a screen that appears and one that
 * unfolds. Mirrors GET /api/instructor/portal exactly.
 *
 * ⚠️ Every screen name in MAM_SPORTAL_SCREENS must have a `case` here. A name
 * that passes the unknown-screen check and then falls through to `default`
 * renders the HOME payload under another screen's heading — silently, because
 * the client has something to draw. That shipped once on the instructor portal
 * (`report`), and `test_student_portal.php` now asserts every name dispatches.
 */
declare(strict_types=1);

// Session times leave with their +01:00 offset (session-time.php, UX quick win 9).
$mamPortalOk = fn(array $p) => mam_ok(mam_session_iso_payload($p));

$user = mam_require_role('student');
$me   = (int) $user['id'];

$screen = strtolower(trim((string) ($_GET['screen'] ?? 'home')));
if (!in_array($screen, MAM_SPORTAL_SCREENS, true)) mam_fail('unknown_screen', 404);

switch ($screen) {
    case 'train':      $mamPortalOk(['screen' => 'train']      + mam_sportal_train($me));
    case 'learn':      $mamPortalOk(['screen' => 'learn']      + mam_sportal_learn($me));
    case 'attend':     $mamPortalOk(['screen' => 'attend']     + mam_sportal_attend($me));
    case 'money':      $mamPortalOk(['screen' => 'money']      + mam_sportal_money($me));
    case 'repertoire': $mamPortalOk(['screen' => 'repertoire'] + mam_sportal_repertoire($me));
    case 'more':       $mamPortalOk(['screen' => 'more']       + mam_sportal_more($me));
    case 'card':       $mamPortalOk(['screen' => 'card']       + mam_sportal_card($me));
    case 'work':       $mamPortalOk(['screen' => 'work']       + mam_sportal_work($me));
    case 'courses':    $mamPortalOk(['screen' => 'courses']    + mam_sportal_courses($me));
    case 'syllabus':   $mamPortalOk(['screen' => 'syllabus']   + mam_sportal_syllabus($me, substr(preg_replace('/[^a-z0-9_-]/i', '', (string) ($_GET['program'] ?? '')), 0, 40)));
    case 'notices':    $mamPortalOk(['screen' => 'notices']    + mam_sportal_notices($me));
    case 'reschedule': $mamPortalOk(['screen' => 'reschedule'] + mam_sportal_reschedule($me));
    case 'recitals':   $mamPortalOk(['screen' => 'recitals']   + mam_sportal_recitals($me));
    case 'orders':     $mamPortalOk(['screen' => 'orders']     + mam_sportal_orders($me));
    case 'support':    $mamPortalOk(['screen' => 'support']    + mam_sportal_support($me));
    case 'account':    $mamPortalOk(['screen' => 'account']    + mam_sportal_account($me));
    case 'applications': $mamPortalOk(['screen' => 'applications'] + mam_sportal_applications($me));
    case 'home':
    default:           $mamPortalOk(['screen' => 'home']       + mam_sportal_home($me));
}
