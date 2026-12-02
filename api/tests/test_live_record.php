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
$LR_js = mam_live_join($LR_sess, $LR_user($LR_kid));
t_eq($LR_claims($LR_js['jwt'])['context']['features']['recording'], 'false', 'a student\'s token never may');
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
t_ok(count(array_filter($LR_tv['timeline'], static fn($e) => $e['kind'] === 'observer')) >= 1, 'the teacher sees that the class was observed');
t_throws(fn() => mam_live_record($LR_sess, $LR_user($LR_other)), 'not_yours', 'another teacher sees nothing');
t_ok(mam_live_record($LR_sess, $LR_user($LR_dso))['full'], 'the safeguarding officer sees everything');
$LR_fam = mam_live_family_summary($LR_sess, $LR_kid, $LR_user($LR_mum));
$LR_famJson = json_encode($LR_fam);
t_eq([$LR_fam['you']['status'] ?? null, $LR_fam['covered'], $LR_fam['practise']], [$LR_fam['you']['status'] ?? null, 'Bow hold, détaché', 'Open strings, 10 minutes a day'],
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
// Leave the shared test database's catalogue as it was (other tests count the seeded courses).
foreach (['DELETE FROM class_sessions WHERE cohort_id = ?', 'DELETE FROM course_enrollments WHERE cohort_id = ?', 'DELETE FROM cohorts WHERE id = ?'] as $LR_sql) {
    mam_db()->prepare($LR_sql)->execute([$LR_co]);
}
mam_db()->prepare('DELETE FROM courses WHERE id = ?')->execute([$LR_course]);
