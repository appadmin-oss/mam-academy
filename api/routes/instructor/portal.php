<?php
/**
 * GET /api/instructor/portal?screen=home|register|marking|teachbacks|report|students|earnings|more
 *                                   |classes|cohort|session|assignments|handins|gradebook|grades
 *                                   |analytics|notices|account|record
 *                                   |messages|availability|training|search|plans|plan
 *   → the payload for ONE screen of the instructor portal v2.
 *
 * One request per screen rather than one per panel: the design is mobile-first
 * and its readers are on Nigerian mobile data, where six round trips to paint
 * a dashboard is the difference between a screen that appears and one that
 * unfolds.
 *
 * `?session=N` selects which register, `?student=N` which termly report,
 * `?id=N` which class / session / enrolment / student, `?set=KEY` which assignment set.
 * Omitted, the register resolves to the next
 * session the caller teaches today, which is what the Home screen's "Take the
 * register" hands over.
 */
declare(strict_types=1);

// Session times leave with their +01:00 offset (session-time.php, UX quick win 9).
$mamPortalOk = fn(array $p) => mam_ok(mam_session_iso_payload($p));

$user = mam_require_role('instructor', 'admin');
$me   = (int) $user['id'];

$screen = strtolower(trim((string) ($_GET['screen'] ?? 'home')));
if (!in_array($screen, MAM_IPORTAL_SCREENS, true)) mam_fail('unknown_screen', 404);

switch ($screen) {
    case 'register':
        $sid = (int) ($_GET['session'] ?? 0);
        if ($sid <= 0) {
            // Fall back to the next session today — the Home card's own target.
            $home = mam_iportal_home($me);
            $sid = (int) ($home['next']['id'] ?? 0);
        }
        if ($sid <= 0) $mamPortalOk(['screen' => 'register', 'session' => null, 'roster' => []]);
        $data = mam_iportal_register($me, $sid);
        if (!$data) mam_fail('forbidden', 403);
        $mamPortalOk(['screen' => 'register'] + $data);

    case 'report':
        /* ⚠️ 'report' was in MAM_IPORTAL_SCREENS from the start, so it passed
           the unknown-screen check and then fell through to `default` — the
           Termly report screen silently received the HOME payload. A screen
           name that validates and does not dispatch is worse than one that
           404s, because the client renders something. */
        $sid = (int) ($_GET['student'] ?? 0);
        $data = mam_iportal_report($me, $sid);
        if (!$data) mam_fail('forbidden', 403);
        $mamPortalOk(['screen' => 'report'] + $data);

    case 'more':
        /* The More sheet's badges come from the queues themselves rather than a
           count endpoint of their own, so the sheet cannot disagree with the
           screens it links to. */
        $mamPortalOk([
            'screen'     => 'more',
            'marking'    => count(mam_iportal_marking($me)['queue']),
            'teachbacks' => count(mam_iportal_teachbacks($me)['queue']),
        ]);

    /* The screens rebuilt from the retired classic dashboard (2026-11-30). A
       provider that refuses returns [] — the caller does not teach that class,
       session, enrolment or student (teaching.php) — and that is a 403, never
       an empty screen that reads as "nothing here". */
    case 'classes':     $mamPortalOk(['screen' => 'classes']     + mam_iportal_classes($me));
    case 'assignments': $mamPortalOk(['screen' => 'assignments'] + mam_iportal_assignments($me));
    case 'gradebook':   $mamPortalOk(['screen' => 'gradebook']   + mam_iportal_gradebook($me));
    case 'analytics':   $mamPortalOk(['screen' => 'analytics']   + mam_iportal_analytics($me));
    case 'notices':     $mamPortalOk(['screen' => 'notices']     + mam_iportal_notices($me));
    case 'recitals':    $mamPortalOk(['screen' => 'recitals']    + mam_iportal_recitals($me));
    case 'account':     $mamPortalOk(['screen' => 'account']     + mam_iportal_account($me));
    // The teacher's desk (instructor-desk.php).
    case 'messages':     $mamPortalOk(['screen' => 'messages']     + mam_desk_threads($me));
    case 'availability': $mamPortalOk(['screen' => 'availability'] + mam_desk_availability($me) + ['time_off' => mam_desk_time_off_list($me)]);
    case 'training':     $mamPortalOk(['screen' => 'training']     + mam_desk_training($me));
    case 'search':       $mamPortalOk(['screen' => 'search']       + mam_desk_search_index($me));
    // Lesson plans (academics/lib/lesson-plans.php): the four lists, and one plan.
    case 'plans':        $mamPortalOk(['screen' => 'plans']        + mam_lp_list($me));
    case 'plan':
        try { $mamPortalOk(['screen' => 'plan'] + mam_lp_view($me, (int) ($_GET['id'] ?? 0))); }
        catch (\RuntimeException $e) { mam_fail($e->getMessage() === 'not_found' ? 'not_found' : 'forbidden', $e->getMessage() === 'not_found' ? 404 : 403); }
    case 'cohort':
    case 'session':
    case 'grades':
    case 'record':
        $id = (int) ($_GET['id'] ?? 0);
        $data = match ($screen) {
            'cohort'  => mam_iportal_cohort($me, $id),
            'session' => mam_iportal_session($me, $id),
            'grades'  => mam_iportal_grades($me, $id),
            'record'  => mam_iportal_record($me, $id),
        };
        if (!$data) mam_fail('forbidden', 403);
        $mamPortalOk(['screen' => $screen] + $data);
    case 'handins':
        $data = mam_iportal_handins($me, strtolower(trim((string) ($_GET['set'] ?? ''))));
        if (!$data) mam_fail('forbidden', 403);
        $mamPortalOk(['screen' => 'handins'] + $data);

    case 'marking':    $mamPortalOk(['screen' => 'marking']    + mam_iportal_marking($me));
    case 'teachbacks': $mamPortalOk(['screen' => 'teachbacks'] + mam_iportal_teachbacks($me));
    case 'students':   $mamPortalOk(['screen' => 'students', 'students' => mam_iportal_students($me)]);
    case 'earnings':   $mamPortalOk(['screen' => 'earnings']   + mam_iportal_earnings($me));
    default:           $mamPortalOk(['screen' => 'home']       + mam_iportal_home($me));
}
