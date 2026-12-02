<?php
/**
 * Live online classes (api/modules/live/lib/live-classes.php v101, live-record.php v122).
 *
 *   GET  /api/live/join?session=N[&observe=1]   → what the class page needs to put this person in the call
 *                                                (observe: an admin or the safeguarding officer, visibly)
 *   POST /api/live/beat {session}               → "still here", once a minute while the call is open
 *   POST /api/live/register {session}           → staff: work out attendance from the call and write it
 *   POST /api/live/event {session, kind, data}  → something the class page saw (a hand, a share, the lobby…)
 *   POST /api/live/chat {session, text}         → a public chat message, screened and kept
 *   GET  /api/live/record?session=N             → the class record: admins, the officer, the class's teacher
 *   GET  /api/live/summary?session=N[&student=] → the family-safe summary for one child
 */
declare(strict_types=1);
$u = mam_require_user();
$step = (string) ($GLOBALS['mam_live_step'] ?? 'join');
$say = ['not_found' => [404, 'That class was not found.'], 'not_yours' => [403, 'That is not one of your classes.'],
        'cancelled' => [409, 'That class was cancelled.'], 'not_open_yet' => [409, 'The class opens 15 minutes before it starts.'],
        'over' => [409, 'That class has finished.'], 'jaas_key_invalid' => [500, 'The online class service is not set up correctly. Tell the office.'],
        'live_not_set_up' => [503, 'Live classes are not set up yet. The office adds JaaS keys in the console (Timetable & rooms → Integrations).'],
        'bad_kind' => [422, 'That is not something the class record keeps.'], 'moderator_only' => [403, 'Only the class\'s teacher can do that.'],
        'chat_off' => [409, 'Chat is off in this class.'], 'empty' => [422, 'Write something first.'],
        'waiting_for_teacher' => [409, 'Your teacher has not joined yet. This page will let you in as soon as they do.']];
try {
    if ($step === 'join') mam_ok(['live' => mam_live_join((int) ($_GET['session'] ?? 0), $u, null, !empty($_GET['observe']))]);
    if ($step === 'record') mam_ok(['record' => mam_live_record((int) ($_GET['session'] ?? 0), $u)]);
    if ($step === 'summary') mam_ok(['summary' => mam_live_family_summary((int) ($_GET['session'] ?? 0), (int) ($_GET['student'] ?? $u['id']), $u)]);
    $in = mam_json_input();
    $sid = (int) ($in['session'] ?? 0);
    if ($step === 'beat') { mam_live_beat($sid, $u); mam_ok(['ok' => true]); }
    if ($step === 'event') mam_ok(['recorded' => mam_live_page_event($sid, $u, (string) ($in['kind'] ?? ''), is_array($in['data'] ?? null) ? $in['data'] : [])]);
    if ($step === 'chat') {
        $r = mam_live_chat_post($sid, $u, (string) ($in['text'] ?? ''));
        mam_ok(['held' => $r['held'] !== null, 'message' => $r['held']]);
    }
    $sess = mam_live_session($sid);
    if (!$sess) throw new RuntimeException('not_found');
    if (!in_array(mam_live_role($sess, $u), ['teacher', 'admin'], true)) throw new RuntimeException('not_yours');
    mam_ok(['register' => mam_live_reconcile($sid)]);
} catch (RuntimeException $e) {
    [$st, $msg] = $say[$e->getMessage()] ?? [400, 'That could not be done.'];
    $extra = ['message' => $msg];
    if ($e->getMessage() === 'not_open_yet' && isset($GLOBALS['mam_live_opens_at'])) $extra['opens_at'] = gmdate('c', (int) $GLOBALS['mam_live_opens_at']);
    mam_fail($e->getMessage(), $st, $extra);
}
