<?php
/**
 * The live class record (v122, api/modules/live/lib/live-record.php) and the
 * upgraded join (live-classes.php): what a page may report, chat screened and
 * off for children by default, recording only with every child's consent, a
 * VISIBLE observer, the per-class summary (facts, never a score), the teacher's
 * clock from the call, the staff record and the family-safe summary.
 */
declare(strict_types=1);

$LR_t = gmdate('YmdHis') . random_int(100, 999);
$LR_u = static fn(string $tag, string $role) => (int) mam_db_insert('users', ['email' => "lr.$tag.$LR_t@test.local", 'name' => ucfirst($tag) . ' Live',
    'role' => $role, 'password_hash' => 'x', 'status' => 'active']);
$LR_user = static fn(int $id) => mam_db_row('SELECT * FROM users WHERE id = ?', [$id]);
$LR_teach = $LR_u('teacher', 'instructor');
$LR_other = $LR_u('stranger', 'instructor');
$LR_admin = $LR_u('admin', 'admin');
$LR_dso = $LR_u('officer', 'instructor');
$LR_kid = $LR_u('kemi', 'student');
$LR_kid2 = $LR_u('tobi', 'student');
$LR_mum = $LR_u('mum', 'parent');
$LR_outsider = $LR_u('outsider', 'student');
$LR_course = (int) mam_db_insert('courses', ['code' => 'lr_' . $LR_t, 'name' => 'Live ' . $LR_t, 'kind' => 'elective', 'active' => 1, 'sort_order' => 99]);
$LR_co = (int) mam_db_insert('cohorts', ['course_id' => $LR_course, 'instructor_id' => $LR_teach, 'title' => 'Violin L ' . $LR_t, 'status' => 'active']);
foreach ([$LR_kid, $LR_kid2] as $s) mam_db_insert('course_enrollments', ['student_id' => $s, 'course_id' => $LR_course, 'cohort_id' => $LR_co, 'status' => 'active']);
mam_db_insert('parent_links', ['parent_id' => $LR_mum, 'student_id' => $LR_kid]);
$LR_startTs = time() - 20 * 60;   // started twenty minutes ago, sixty minutes long: in progress
$LR_sess = (int) mam_db_insert('class_sessions', ['cohort_id' => $LR_co, 'title' => 'Bowing', 'scheduled_at' => mam_session_wall($LR_startTs),
    'status' => 'scheduled', 'duration_min' => 60, 'kind' => 'class', 'mode' => 'online']);
$LR_set = static function (array $kv): void { foreach ($kv as $k => $v) mam_setting_set($k, (string) $v); };
$LR_set(['live_recording_enabled' => 0, 'live_transcription_enabled' => 0, 'live_chat_minors' => 0, 'live_screenshare_students' => 0,
         'safeguarding_officer_user_id' => $LR_dso]);

t_group('live record — the schema keeps facts, never a score');

$LR_cols = static fn(string $t) => mam_db_driver() === 'mysql'
    ? array_column(mam_db_all('SELECT COLUMN_NAME AS name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]), 'name')
    : array_column(mam_db_all("PRAGMA table_info($t)"), 'name');
foreach (['live_class_summaries', 'live_chat'] as $LR_tb) {
    t_ok(count($LR_cols($LR_tb)) > 4, "$LR_tb exists (v122)");
    t_eq(array_values(array_filter($LR_cols($LR_tb), static fn($c) => preg_match('/score|rating|grade|rank|engagement_index|points/i', (string) $c))), [],
        "$LR_tb has no score, rating, grade or rank column");
}
t_ok(mam_live_event($LR_sess, $LR_kid, 'hand_up', time(), 'api', 'lr-check-' . $LR_t), 'live_events admits the new kinds');
$LR_bad = false; try { mam_live_event($LR_sess, $LR_kid, 'mark', time(), 'api', 'lr-bad-' . $LR_t); } catch (\Throwable $e) { $LR_bad = true; }
t_ok($LR_bad, '…and still refuses one it does not know');

t_group('live record — what a class page may report, and whose page may report it');

t_ok(mam_live_page_event($LR_sess, $LR_user($LR_kid), 'hand_up', ['name' => 'x', 'secret' => 'y']), 'a student reports their own raised hand');
$LR_raw = mam_db_row("SELECT raw FROM live_events WHERE session_id = ? AND kind = 'hand_up' AND source = 'api' ORDER BY id DESC", [$LR_sess])['raw'];
t_ok(!str_contains((string) $LR_raw, 'secret'), 'only the allowed keys reach the record');
t_throws(fn() => mam_live_page_event($LR_sess, $LR_user($LR_kid), 'admitted', ['name' => 'Tobi']), 'moderator_only', 'a student cannot report letting someone in');
t_ok(mam_live_page_event($LR_sess, $LR_user($LR_teach), 'admitted', ['name' => 'Tobi']), '…the teacher can');
t_throws(fn() => mam_live_page_event($LR_sess, $LR_user($LR_kid), 'score', []), 'bad_kind', 'an unknown kind is refused');
t_throws(fn() => mam_live_page_event($LR_sess, $LR_user($LR_outsider), 'hand_up', []), 'not_yours', 'someone not in the class reports nothing');
$LR_now = time();
mam_live_page_event($LR_sess, $LR_user($LR_kid), 'quality', ['reason' => 'connection failed'], $LR_now);
t_eq(mam_live_page_event($LR_sess, $LR_user($LR_kid), 'quality', ['reason' => 'connection failed'], $LR_now + 30), false, 'a connection drop counts once in five minutes per person');

t_group('live record — chat is off with children, screened when on, and the officer hears of a worry');

t_throws(fn() => mam_live_chat_post($LR_sess, $LR_user($LR_kid), 'hello'), 'chat_off', 'chat is off by default in a class with a child in it');
$LR_set(['live_chat_minors' => 1]);
t_eq(mam_live_chat_post($LR_sess, $LR_user($LR_kid), 'Shall we start from bar 9?')['held'], null, 'with chat on, an ordinary message is kept, not held');
t_ok(mam_live_chat_post($LR_sess, $LR_user($LR_kid2), 'my number is 0803 123 4567')['held'] !== null, 'contact details are held');
$LR_before = (int) mam_db_row('SELECT COUNT(*) AS n FROM safeguarding_concerns WHERE about_id = ?', [$LR_kid])['n'];
$LR_sg = mam_live_chat_post($LR_sess, $LR_user($LR_kid), 'my uncle hits me when I play wrong');
t_ok($LR_sg['held'] !== null, 'words that read as a child at risk are held');
t_ok((int) mam_db_row('SELECT COUNT(*) AS n FROM safeguarding_concerns WHERE about_id = ?', [$LR_kid])['n'] > $LR_before
    || (int) mam_db_row("SELECT COUNT(*) AS n FROM safeguarding_notes WHERE body LIKE 'Also held: session%'")['n'] > 0, '…and reach the safeguarding officer');
t_ok(!str_contains(json_encode(mam_db_all("SELECT raw FROM live_events WHERE session_id = ? AND kind = 'chat'", [$LR_sess])), 'uncle'), 'the timeline says a message was written — never the words');
$LR_set(['live_chat_minors' => 0]);

t_group('live record — recording needs the switch AND every child\'s consent');

$LR_sRow = mam_live_session($LR_sess);
t_eq(mam_live_capture_ok($LR_sRow), false, 'switched off: no recording');
$LR_set(['live_recording_enabled' => 1]);
t_eq(mam_live_capture_ok($LR_sRow), false, 'switched on, but no child has a recorded yes: still no');
mam_consent_set($LR_kid, ['media' => true]);
t_eq(mam_live_capture_ok($LR_sRow), false, 'one child with consent is not enough — the other has none');
mam_consent_set($LR_kid2, ['media' => true]);
t_eq(mam_live_capture_ok($LR_sRow), true, 'every child with a recorded yes, and the switch on: it may be recorded');
t_eq(mam_live_capture_ok($LR_sRow, 'transcription'), false, 'transcription has its own switch');

// A signing key, so the join can be exercised end to end.
$LR_key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
openssl_pkey_export($LR_key, $LR_pem);
$LR_set(['jaas_app_id' => 'vpaas-magic-cookie-test', 'jaas_kid' => 'vpaas-magic-cookie-test/abc123', 'jaas_private_key' => $LR_pem]);
$LR_claims = static fn(string $jwt) => json_decode((string) base64_decode(strtr(explode('.', $jwt)[1], '-_', '+/')), true);
$LR_jt = mam_live_join($LR_sess, $LR_user($LR_teach));
t_eq($LR_claims($LR_jt['jwt'])['context']['features']['recording'], 'true', 'the teacher\'s token may record when every child consented');
// A child is never let into a call with no teacher in it (no lobby, no adult).
t_throws(fn() => mam_live_join($LR_sess, $LR_user($LR_kid)), 'waiting_for_teacher', 'a student waits until their teacher is in the call');
mam_live_event($LR_sess, $LR_teach, 'beat', time(), 'api', 'lr-tbeat-' . time());
$LR_js = mam_live_join($LR_sess, $LR_user($LR_kid));
t_eq($LR_claims($LR_js['jwt'])['context']['features']['recording'], 'false', 'a student\'s token never may');
t_eq([$LR_claims($LR_js['jwt'])['context']['features']['send-groupchat'] ?? null, $LR_claims($LR_js['jwt'])['context']['features']['screen-sharing'] ?? null],
    ['false', 'false'], 'chat off and no screen share are in the SIGNED token, not only the page a student can edit');
mam_consent_set($LR_kid2, ['media' => false]);
t_eq($LR_claims(mam_live_join($LR_sess, $LR_user($LR_teach))['jwt'])['context']['features']['recording'], 'false', 'one family saying no takes recording away from the teacher');
$LR_set(['live_recording_enabled' => 0]);

t_group('live record — the call: no private chat, screen share and chat only where allowed');

t_ok(!in_array('desktop', $LR_js['config']['toolbarButtons'], true), 'a student has no screen-share button by default');
t_ok(in_array('desktop', $LR_jt['config']['toolbarButtons'], true), '…the teacher does');
t_ok(!in_array('chat', $LR_js['config']['toolbarButtons'], true) && $LR_js['chat'] === false, 'chat is off in a class with children');
t_eq([$LR_js['config']['disablePrivateChat'], $LR_js['config']['remoteVideoMenu']['disablePrivateChat']], [true, 'all'], 'private chat is off, everywhere it could be opened');

t_group('live record — an observer is VISIBLE');

$LR_obs = mam_live_join($LR_sess, $LR_user($LR_admin), null, true);
t_eq([$LR_obs['role'], $LR_obs['moderator']], ['observer', false], 'an admin observes, and is not a moderator');
t_ok(str_ends_with($LR_obs['name'], '(Observer)') && str_ends_with($LR_claims($LR_obs['jwt'])['context']['user']['name'], '(Observer)'),
    'everyone in the call sees the name marked "(Observer)"');
t_eq($LR_obs['config']['startWithVideoMuted'], true, 'camera and microphone start off');
t_ok(!array_intersect(['microphone', 'camera', 'whiteboard', 'raisehand'], $LR_obs['config']['toolbarButtons']), '…and have no button to turn them on');
t_eq(mam_live_join($LR_sess, $LR_user($LR_admin))['role'], 'observer', 'an admin who does not teach the class is an observer even without asking — never an unmarked moderator');
t_ok((bool) mam_db_row("SELECT 1 FROM live_events WHERE session_id = ? AND user_id = ? AND kind = 'observer'", [$LR_sess, $LR_admin]), 'the joining is on the timeline');
t_ok(mam_live_join($LR_sess, $LR_user($LR_dso), null, true)['role'] === 'observer', 'the safeguarding officer may observe');
t_throws(fn() => mam_live_join($LR_sess, $LR_user($LR_other), null, true), 'not_yours', 'another teacher may not');

t_group('live record — the summary: when the teacher came and went, who came, and whether the note was written');

$LR_start = (int) mam_session_ts(mam_live_session($LR_sess)['scheduled_at']);
$LR_end = $LR_start + 3600;
mam_live_event($LR_sess, $LR_teach, 'joined', $LR_start + 8 * 60, 'webhook', 'lr-tj-' . $LR_t);
mam_live_event($LR_sess, $LR_teach, 'left', $LR_end - 15 * 60, 'webhook', 'lr-tl-' . $LR_t);
mam_live_event($LR_sess, $LR_kid, 'joined', $LR_start, 'webhook', 'lr-kj-' . $LR_t);
mam_live_event($LR_sess, $LR_kid, 'left', $LR_end, 'webhook', 'lr-kl-' . $LR_t);
$LR_sum = mam_live_summarise($LR_sess, $LR_end + 3 * 3600);
t_eq([$LR_sum['late_start_min'], $LR_sum['early_end_min'], $LR_sum['no_show']], [8, 15, 0], 'the teacher came 8 minutes late and left 15 minutes early');
t_eq([$LR_sum['students_present'], $LR_sum['students_expected']], [1, 2], 'one of two students came');
t_eq($LR_sum['single_adult'], 1, 'one adult alone with children is flagged');
$LR_flags = mam_live_flags($LR_sum, $LR_end + 3 * 3600);
foreach (['late_start', 'early_end', 'single_adult', 'note_missing', 'chat_held'] as $LR_f) t_ok(in_array($LR_f, $LR_flags, true), "flag: $LR_f");
$LR_clock = mam_db_row('SELECT * FROM instructor_clockins WHERE session_id = ? AND instructor_id = ?', [$LR_sess, $LR_teach]);
t_eq([$LR_clock['source'], $LR_clock['status'], (int) $LR_clock['minutes_late']], ['live', 'late', 8], 'the teacher\'s clock-in is filled from the call');
mam_db_update('instructor_clockins', ['source' => 'portal', 'status' => 'present', 'minutes_late' => 0], ['id' => (int) $LR_clock['id']]);
mam_live_summarise($LR_sess, $LR_end + 3 * 3600);
t_eq(mam_db_row('SELECT source FROM instructor_clockins WHERE id = ?', [(int) $LR_clock['id']])['source'], 'portal', 'a clock-in the teacher made themselves is never overwritten');
mam_lesson_record_save($LR_sess, 'Bow holds; détaché on open strings.', 'Bow hold, détaché', 'Hold the bow without tension', 'Open strings, 10 minutes a day');
t_ok(!in_array('note_missing', mam_live_flags(mam_live_summarise($LR_sess, $LR_end + 3 * 3600), $LR_end + 3 * 3600), true), 'writing the class note clears that flag');

// A class nobody joined still gets a summary, from the sweep.
$LR_ghost = (int) mam_db_insert('class_sessions', ['cohort_id' => $LR_co, 'title' => 'Ghost', 'scheduled_at' => mam_session_wall(time() - 3 * 3600),
    'status' => 'scheduled', 'duration_min' => 30, 'kind' => 'class', 'mode' => 'online']);
mam_live_sweep(24);
t_eq((int) (mam_db_row('SELECT no_show FROM live_class_summaries WHERE session_id = ?', [$LR_ghost])['no_show'] ?? -1), 1, 'an online class the teacher never joined is found by the sweep and flagged');

t_group('live record — the console report lists exceptions, filterable by one');

$LR_ex = mam_live_exceptions('single_adult', 30, $LR_end + 3 * 3600);
t_ok(in_array($LR_sess, array_map('intval', array_column($LR_ex['rows'], 'session_id')), true), 'the class shows under "One adult with children"');
t_ok(!in_array($LR_ghost, array_map('intval', array_column($LR_ex['rows'], 'session_id')), true), 'the no-show (no children came) does not');
t_ok(($LR_ex['counts']['no_show'] ?? 0) >= 1, 'and the no-show is counted under its own filter');

t_group('live record — who sees what');

$LR_full = mam_live_record($LR_sess, $LR_user($LR_admin));
t_ok($LR_full['full'] && in_array('my uncle hits me when I play wrong', array_column($LR_full['chat'], 'body'), true), 'an admin sees every message, held ones included');
$LR_tv = mam_live_record($LR_sess, $LR_user($LR_teach));
t_ok(!$LR_tv['full'] && !in_array('my uncle hits me when I play wrong', array_column($LR_tv['chat'], 'body'), true), 'the class\'s teacher sees that a message was held, not its words');
$LR_heldWords = array_values(array_unique(array_filter(array_column($LR_tv['chat'], 'held'))));
t_eq($LR_heldWords, ['Held.'], '…nor WHY: a safeguarding hold and a contact-details hold read the same to the teacher');
t_ok(count(array_filter($LR_tv['timeline'], static fn($e) => $e['kind'] === 'observer')) >= 1, 'the teacher sees that the class was observed');
t_throws(fn() => mam_live_record($LR_sess, $LR_user($LR_other)), 'not_yours', 'another teacher sees nothing');
t_ok(mam_live_record($LR_sess, $LR_user($LR_dso))['full'], 'the safeguarding officer sees everything');
mam_live_reconcile($LR_sess);   // the register from the call writes the child's attendance
$LR_fam = mam_live_family_summary($LR_sess, $LR_kid, $LR_user($LR_mum));
$LR_famJson = json_encode($LR_fam);
t_ok(is_array($LR_fam['you'] ?? null) && in_array($LR_fam['you']['status'], ['present', 'late', 'left_early', 'absent'], true), 'a guardian sees their own child\'s attendance');
t_eq([$LR_fam['covered'], $LR_fam['practise']], ['Bow hold, détaché', 'Open strings, 10 minutes a day'],
    'a guardian sees what the class covered and was set to practise');
t_ok(!str_contains($LR_famJson, 'Tobi') && !str_contains($LR_famJson, 'Bow holds;') && !str_contains($LR_famJson, 'bar 9'),
    '…and no other child\'s name, not the teacher\'s private notes, and no chat');
t_throws(fn() => mam_live_family_summary($LR_sess, $LR_kid2, $LR_user($LR_mum)), 'not_yours', 'a guardian cannot open another child\'s summary');
t_throws(fn() => mam_live_family_summary($LR_sess, $LR_outsider, $LR_user($LR_outsider)), 'not_yours', 'nor a child not in the class');

t_group('live record — the data-protection register');

$LR_p = mam_dp_purposes()['live_classes'] ?? null;
$LR_tables = mam_db_driver() === 'mysql'
    ? array_column(mam_db_all('SELECT TABLE_NAME AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'), 'n')
    : array_column(mam_db_all("SELECT name AS n FROM sqlite_master WHERE type = 'table'"), 'n');
t_ok($LR_p && !array_diff($LR_p['tables'], $LR_tables), 'the ROPA names the online-class purpose, with tables that exist');
foreach (['live_chat', 'live_events', 'live_class_summaries'] as $LR_k) {
    $LR_r = mam_dp_retention()[$LR_k] ?? null;
    t_ok($LR_r && in_array($LR_r['date'], $LR_cols($LR_r['table']), true), "retention covers $LR_k by a real date column");
}
t_ok(isset(mam_dp_processor_registry()['jaas']), 'JaaS (8x8) is in the processor register');

$LR_set(['jaas_app_id' => '', 'jaas_kid' => '', 'jaas_private_key' => '', 'safeguarding_officer_user_id' => 0]);
t_group('live record — the 2026-12-02 audit: cover reach, the clock, a child\'s free text');

// A cover booked for ONE session reaches that session — and not the class's
// other session the same day (mam_teaches() is true for them on the day).
$LR_cover = $LR_u('cover', 'instructor');
$LR_sess2 = (int) mam_db_insert('class_sessions', ['cohort_id' => $LR_co, 'title' => 'Scales', 'scheduled_at' => mam_session_wall($LR_startTs + 2 * 3600),
    'status' => 'scheduled', 'duration_min' => 60, 'kind' => 'class', 'mode' => 'online']);
mam_cohort_staff_add($LR_co, $LR_cover, 'cover', $LR_sess2, mam_session_today(), mam_session_today(), $LR_admin);
t_eq(mam_live_role(mam_live_session($LR_sess2), $LR_user($LR_cover)), 'teacher', 'a cover is the teacher of the session they cover');
t_eq(mam_live_role(mam_live_session($LR_sess), $LR_user($LR_cover)), null, '…and nothing on the class\'s other session that day');
t_throws(fn() => mam_live_record($LR_sess, $LR_user($LR_cover)), 'not_yours', 'so they cannot read the other session\'s record');

// The teacher's clock from the call: nothing while the class runs; once it is
// over, written — and recomputed later, because the call wrote it.
$LR_ck = (int) mam_db_insert('class_sessions', ['cohort_id' => $LR_co, 'title' => 'Clock', 'scheduled_at' => mam_session_wall(time() - 3 * 3600),
    'status' => 'scheduled', 'duration_min' => 60, 'kind' => 'class', 'mode' => 'online']);
$LR_ckStart = time() - 3 * 3600;
mam_live_event($LR_ck, $LR_teach, 'joined', $LR_ckStart + 60, 'webhook', 'lr-ck-j-' . $LR_t);
mam_live_event($LR_ck, $LR_teach, 'left', $LR_ckStart + 20 * 60, 'webhook', 'lr-ck-l1-' . $LR_t);
mam_live_summarise($LR_ck, $LR_ckStart + 20 * 60);
t_eq(mam_db_row('SELECT 1 AS x FROM instructor_clockins WHERE session_id = ?', [$LR_ck]), null, 'no clock is written while the class is still running');
mam_live_summarise($LR_ck);
t_eq(substr((string) mam_db_row('SELECT clock_out_at FROM instructor_clockins WHERE session_id = ?', [$LR_ck])['clock_out_at'], 0, 16), gmdate('Y-m-d H:i', $LR_ckStart + 20 * 60), 'after the class it is written from the call');
mam_live_event($LR_ck, $LR_teach, 'joined', $LR_ckStart + 25 * 60, 'webhook', 'lr-ck-j2-' . $LR_t);
mam_live_event($LR_ck, $LR_teach, 'left', $LR_ckStart + 60 * 60, 'webhook', 'lr-ck-l2-' . $LR_t);
mam_live_summarise($LR_ck);
t_eq(substr((string) mam_db_row('SELECT clock_out_at FROM instructor_clockins WHERE session_id = ?', [$LR_ck])['clock_out_at'], 0, 16), gmdate('Y-m-d H:i', $LR_ckStart + 60 * 60), 'and corrected when more of the call arrives (it was frozen at the first summary)');
mam_db()->prepare("UPDATE instructor_clockins SET source = 'manual', clock_out_at = '2000-01-01 00:00:00' WHERE session_id = ?")->execute([$LR_ck]);
mam_live_summarise($LR_ck);
t_eq((string) mam_db_row('SELECT clock_out_at FROM instructor_clockins WHERE session_id = ?', [$LR_ck])['clock_out_at'], '2000-01-01 00:00:00', 'a clock the teacher wrote themselves is never touched');

// A child's page cannot put words in front of staff outside the screened chat.
mam_live_page_event($LR_sess, $LR_user($LR_kid2), 'hand_up', ['name' => 'call me on 0803 123 4567', 'reason' => 'free text here']);
$LR_raw = (string) (mam_db_row("SELECT raw FROM live_events WHERE session_id = ? AND user_id = ? AND kind = 'hand_up' ORDER BY id DESC", [$LR_sess, $LR_kid2])['raw'] ?? '');
t_ok(!str_contains($LR_raw, '0803') && !str_contains($LR_raw, 'free text'), 'a student\'s event keeps no free text');
$LR_kept = 0;
for ($i = 0; $i < MAM_LIVE_STUDENT_EVENT_CAP + 10; $i++) $LR_kept += mam_live_page_event($LR_sess, $LR_user($LR_kid2), 'hand_down', ['count' => $i], time() + $i) ? 1 : 0;
t_ok($LR_kept < MAM_LIVE_STUDENT_EVENT_CAP + 10, 'and one page cannot flood the class record');

t_group('live record — a class may choose its own chat and screen sharing (v125); the safest is the default');

$LR_p = mam_live_class_prefs($LR_co);
t_eq([$LR_p['chat'], $LR_p['share'], $LR_p['chat_on'], $LR_p['share_on']], ['default', 'default', false, false],
    'out of the box a class with children follows the academy: no chat, no student sharing');
t_throws(fn() => mam_live_class_prefs_set($LR_co, $LR_other, 'on', 'on'), 'not_your_class', 'a teacher who does not teach the class cannot change it');
t_throws(fn() => mam_live_class_prefs_set($LR_co, $LR_cover, 'on', 'on'), 'not_your_class', 'a cover booked for one session cannot change the class');
t_throws(fn() => mam_live_class_prefs_set($LR_co, $LR_teach, 'yes', 'on'), 'invalid_choice', 'only default / on / off');
$LR_p = mam_live_class_prefs_set($LR_co, $LR_teach, 'on', 'on');
t_eq([$LR_p['chat_on'], $LR_p['share_on']], [true, true], 'the class\'s lead turns both on for THIS class');
$LR_set(['jaas_app_id' => 'vpaas-magic-cookie-test', 'jaas_kid' => 'vpaas-magic-cookie-test/abc123', 'jaas_private_key' => $LR_pem]);
mam_live_event($LR_sess, $LR_teach, 'joined', $LR_end - 10 * 60, 'api', 'lr-tbeat2-' . $LR_t);   // back in the call (after the earlier 'left'), so the child is let in
$LR_js2 = mam_live_join($LR_sess, $LR_user($LR_kid));
$LR_set(['jaas_app_id' => '', 'jaas_kid' => '', 'jaas_private_key' => '']);
t_ok(in_array('desktop', $LR_js2['config']['toolbarButtons'], true) && in_array('chat', $LR_js2['config']['toolbarButtons'], true) && $LR_js2['student_share'] === true,
    '…and a student then has the share and chat buttons');
t_eq([$LR_claims($LR_js2['jwt'])['context']['features']['send-groupchat'] ?? null, $LR_claims($LR_js2['jwt'])['context']['features']['screen-sharing'] ?? null], ['true', 'true'], '…in the SIGNED token too, not only the toolbar');
t_eq([$LR_js2['config']['disablePrivateChat'], $LR_js2['config']['remoteVideoMenu']['disablePrivateChat']], [true, 'all'], 'private chat stays off whatever the class chose');
t_ok(mam_live_chat_post($LR_sess, $LR_user($LR_kid2), 'call me on 0803 123 4567')['held'] !== null, 'messages are still screened when the class turns chat on');
mam_live_class_prefs_set($LR_co, $LR_teach, 'off', 'off');
mam_setting_set('live_chat_minors', '1'); mam_setting_set('live_screenshare_students', '1');
$LR_p = mam_live_class_prefs($LR_co);
t_eq([$LR_p['chat_on'], $LR_p['share_on']], [false, false], 'a class that chose OFF stays off even when the academy default is on');
mam_setting_set('live_chat_minors', '0'); mam_setting_set('live_screenshare_students', '0');
$LR_p = mam_live_class_prefs_set($LR_co, $LR_admin, 'default', 'default', true);
t_eq([$LR_p['chat'], $LR_p['share'], $LR_p['chat_on']], ['default', 'default', false], 'an admin can put a class back on the academy default');
t_ok(str_contains((string) file_get_contents(dirname(__DIR__) . '/modules/live/lib/live-record.php'), "mam_audit('live_class_prefs'"), 'every change is audited, from → to');

// Leave the shared test database's catalogue as it was (other tests count the seeded courses).
foreach (['DELETE FROM cohort_staff WHERE cohort_id = ?', 'DELETE FROM class_sessions WHERE cohort_id = ?', 'DELETE FROM course_enrollments WHERE cohort_id = ?', 'DELETE FROM cohorts WHERE id = ?'] as $LR_sql) {
    mam_db()->prepare($LR_sql)->execute([$LR_co]);
}
mam_db()->prepare('DELETE FROM courses WHERE id = ?')->execute([$LR_course]);
