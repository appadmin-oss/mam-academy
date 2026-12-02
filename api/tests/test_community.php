<?php
/**
 * The community (schema v120, api/modules/community/lib/spaces.php): academy-wide spaces, several
 * files on a post, replies, edits, pins, @mentions, read markers, the home feed
 * and a student's "My work". Each group pins one rule a refactor could lose
 * without any screen looking wrong — most of them about who may see or say what.
 */
declare(strict_types=1);

$CM_now = gmdate('YmdHis') . random_int(100, 999);
$CM_u = static fn(string $tag, string $role) => (int) mam_db_insert('users', ['email' => "cm.$tag.$CM_now@test.local", 'name' => ucfirst($tag) . ' Commons',
    'role' => $role, 'password_hash' => 'x', 'status' => 'active']);
$CM_user = static fn(int $id) => mam_db_row('SELECT * FROM users WHERE id = ?', [$id]);
$CM_ada = $CM_u('ada', 'student'); $CM_bola = $CM_u('bola', 'student'); $CM_chidi = $CM_u('chidi', 'student');
$CM_teach = $CM_u('teacher', 'instructor'); $CM_other = $CM_u('otherteacher', 'instructor');
$CM_dad = $CM_u('dad', 'parent'); $CM_lone = $CM_u('lonely', 'parent'); $CM_admin = $CM_u('admin', 'admin');
mam_db_insert('parent_links', ['parent_id' => $CM_dad, 'student_id' => $CM_ada]);
$CM_file = static function (int $owner, string $kind = 'image') {
    $ext = ['image' => 'jpg', 'video' => 'mp4', 'audio' => 'mp3', 'pdf' => 'pdf'][$kind];
    $type = ['image' => 'image/jpeg', 'video' => 'video/mp4', 'audio' => 'audio/mpeg', 'pdf' => 'application/pdf'][$kind];
    $b = mam_media_begin($owner, 'community', "w.$ext", $type, 3);
    $st = fopen('php://memory', 'w+'); fwrite($st, 'abc'); rewind($st);
    mam_media_local_receive($b['id'], $owner, $st);
    // Three bytes are not a real picture or document, and finishing sniffs them; mark the row the way a good upload ends.
    if ($kind === 'video') mam_media_finish($b['id'], $owner);
    else mam_db_update('media_objects', ['status' => 'uploaded', 'uploaded_at' => gmdate('Y-m-d H:i:s')], ['id' => $b['id']]);
    return (int) $b['id'];
};
$CM_notes = static fn(int $uid, string $like) => (int) (mam_db_row("SELECT COUNT(*) AS n FROM notifications WHERE user_id = ? AND title LIKE ?", [$uid, $like])['n'] ?? 0);

t_group('community — the schema admits an academy space, and only the three kinds');

$CM_raw = (int) mam_db_insert('class_spaces', ['title' => 'Raw ' . $CM_now, 'visibility' => 'academy', 'created_at' => gmdate('Y-m-d H:i:s')]);
t_eq((string) mam_db_row('SELECT who_posts FROM class_spaces WHERE id = ?', [$CM_raw])['who_posts'], 'everyone', 'a new space lets everybody start a thread unless told otherwise');
t_throws(fn() => mam_db_insert('class_spaces', ['title' => 'Bad', 'visibility' => 'public', 'created_at' => gmdate('Y-m-d H:i:s')]), null,
    'the CHECK still refuses a visibility that is not one of the three — "public" in particular');
mam_db()->prepare('DELETE FROM class_spaces WHERE id = ?')->execute([$CM_raw]);
t_throws(fn() => mam_space_create('Academy with a class', 'academy', $CM_admin, 1), null, 'an academy space belongs to no one class');

t_group('community — the starter spaces open once');

$CM_opened = mam_space_seed_starters($CM_admin);
$CM_again = mam_space_seed_starters($CM_admin);
t_eq($CM_again, 0, 'opening the starters a second time opens nothing');
$CM_board = mam_space_get((int) mam_db_row("SELECT id FROM class_spaces WHERE seed_key = 'notices'")['id']);
$CM_room = mam_space_get((int) mam_db_row("SELECT id FROM class_spaces WHERE seed_key = 'practice'")['id']);
t_eq([$CM_board['visibility'], $CM_board['who_posts'], $CM_room['who_posts']], ['academy', 'staff', 'everyone'],
    'the notice board is an academy space where staff start threads; the practice room is open to all');
t_ok($CM_opened >= 0 && $CM_opened <= count(MAM_SPACE_STARTERS), 'no more starters are opened than are defined');

t_group('community — who an academy space holds');

t_eq(mam_space_role($CM_room, $CM_user($CM_ada)), 'student', 'every active student is in it, with no class needed');
t_eq(mam_space_role($CM_room, $CM_user($CM_teach)), 'member', 'an instructor is a MEMBER — teaching one class is not moderating the academy');
t_ok(!mam_space_is_staff('member'), '…and a member is not staff');
t_eq(mam_space_role($CM_room, $CM_user($CM_admin)), 'admin', 'admins moderate it');
t_eq(mam_space_role($CM_room, $CM_user($CM_dad)), 'guardian', 'a guardian reads it through their child');
t_eq(mam_space_role($CM_room, $CM_user($CM_lone)), null, 'a parent account with no linked child is not in it');
mam_db_update('parent_links', ['access_scope' => 'billing'], ['parent_id' => $CM_dad, 'student_id' => $CM_ada]);
t_eq(mam_space_role($CM_room, $CM_user($CM_dad)), null, '…nor a guardian whose access is billing-only');
mam_db_update('parent_links', ['access_scope' => 'standard'], ['parent_id' => $CM_dad, 'student_id' => $CM_ada]);
mam_db_update('users', ['status' => 'inactive'], ['id' => $CM_chidi]);
t_eq(mam_space_role($CM_room, $CM_user($CM_chidi)), null, 'a closed account is not in it');
mam_db_update('users', ['status' => 'active'], ['id' => $CM_chidi]);

mam_setting_set('safeguarding_gate_mode', 'enforce');
$GLOBALS['__mam_vetting_nomemo'] = true;
t_eq(mam_space_role($CM_room, $CM_user($CM_other)), null, 'under vetting enforce, an uncleared instructor is not in a space that holds children');
t_ok(!in_array($CM_other, array_column(mam_space_members($CM_room), 'id'), true), '…and is not in its directory either');
mam_setting_set('safeguarding_gate_mode', 'warn');
unset($GLOBALS['__mam_vetting_nomemo']);
t_eq(mam_space_role($CM_room, $CM_user($CM_other)), 'member', 'in warn mode they are a member');

$CM_dir = mam_space_members($CM_room);
t_ok(in_array($CM_ada, array_column($CM_dir, 'id'), true) && in_array($CM_teach, array_column($CM_dir, 'id'), true), 'the directory lists students and staff');
t_eq(array_keys($CM_dir[0] ?? []), ['id', 'name', 'role', 'how'], 'by name and role ONLY — no email, no phone, no class');
t_ok(!in_array($CM_dad, array_column($CM_dir, 'id'), true) && !in_array($CM_admin, array_column($CM_dir, 'id'), true), 'guardians and admins are not in the roll');
t_eq(mam_space_member_count($CM_room), (int) mam_db_row("SELECT COUNT(*) AS n FROM users u WHERE u.status = 'active'
      AND (u.role IN ('student','instructor') OR EXISTS (SELECT 1 FROM user_roles r WHERE r.user_id = u.id AND r.role IN ('student','instructor')))")['n'],
    'the count is the whole roll, computed without walking it');
t_ok(in_array((int) $CM_room['id'], array_column(mam_space_list_for($CM_user($CM_bola)), 'id'), true), 'it appears in every student\'s list of spaces');
t_eq(mam_space_list_for($CM_user($CM_bola))[0]['visibility'] ?? '', 'academy', 'academy spaces lead the list');

t_group('community — the notice board, and who moderates an academy space');

t_throws(fn() => mam_space_post($CM_board, $CM_user($CM_ada), ['body' => 'Can I post here?']), null,
    'a student cannot start a thread on a staff-only board');
$CM_notice = mam_space_post($CM_board, $CM_user($CM_teach), ['body' => 'Recital rehearsals move to Hall B.']);
t_eq($CM_notice['status'], 'visible', 'an instructor (a member) can');
$CM_rep = mam_space_comment($CM_notice['id'], $CM_user($CM_ada), 'Thank you, see you there');
t_eq($CM_rep['status'], 'visible', 'and a student can reply under it');
$CM_bad = mam_space_post($CM_room, $CM_user($CM_bola), ['body' => 'Call me on 0803 123 4567']);
t_eq($CM_bad['status'], 'held', 'words are screened in an academy space exactly as in a class');
t_throws(fn() => mam_space_moderate($CM_user($CM_teach), 'post', $CM_bad['id'], 'approve'), 'forbidden',
    'an instructor cannot decide a held post in an academy space');
$CM_bolaHeld = $CM_notes($CM_admin, 'Something was reported%');
mam_space_report($CM_user($CM_ada), 'post', $CM_notice['id'], 'spam');
t_eq($CM_notes($CM_admin, 'Something was reported%'), $CM_bolaHeld + 1, 'a report in an academy space goes to the admins');
t_eq($CM_notes($CM_teach, 'Something was reported%'), 0, 'not to every instructor');
mam_space_moderate($CM_user($CM_admin), 'post', $CM_bad['id'], 'remove', 'No phone numbers here.');
t_eq((string) mam_db_row('SELECT status FROM space_posts WHERE id = ?', [$CM_bad['id']])['status'], 'removed', 'an admin can');
$CM_q = mam_space_queue($CM_user($CM_admin));
t_ok(in_array($CM_notice['id'], array_map('intval', array_column($CM_q['reports'], 'post_id')), true), 'the queue carries open reports, for the console');

t_group('community — several files on one post');

$CM_course = (int) mam_db_insert('courses', ['code' => 'cm_' . $CM_now, 'name' => 'Commons ' . $CM_now, 'kind' => 'elective', 'active' => 1, 'sort_order' => 99]);
$CM_co = (int) mam_db_insert('cohorts', ['course_id' => $CM_course, 'instructor_id' => $CM_teach, 'title' => 'Piano B ' . $CM_now, 'status' => 'active']);
foreach ([$CM_ada, $CM_bola] as $sid) mam_db_insert('course_enrollments', ['student_id' => $sid, 'course_id' => $CM_course, 'cohort_id' => $CM_co, 'status' => 'active']);
$CM_cls = mam_space_get(mam_space_for_cohort($CM_co, $CM_teach));
mam_space_update((int) $CM_cls['id'], ['review_media' => 0], $CM_teach);
$CM_cls = mam_space_get((int) $CM_cls['id']);
mam_consent_set($CM_ada, ['media' => true], $CM_dad);

$CM_f1 = $CM_file($CM_ada, 'image'); $CM_f2 = $CM_file($CM_ada, 'pdf');
$CM_two = mam_space_post($CM_cls, $CM_user($CM_ada), ['body' => 'My two pages', 'media_ids' => [$CM_f1, $CM_f2]]);
$CM_view = array_column(mam_space_feed($CM_cls, $CM_user($CM_bola))['posts'], null, 'id')[$CM_two['id']] ?? [];
t_eq(array_column($CM_view['attachments'] ?? [], 'id'), [$CM_f1, $CM_f2], 'a post carries its files in the order given');
t_eq($CM_view['media']['id'] ?? null, $CM_f1, 'the first is still `media` for older readers');
$CM_f2row = mam_db_row('SELECT * FROM media_objects WHERE id = ?', [$CM_f2]);
t_ok(mam_media_can_read($CM_f2row, $CM_user($CM_bola)), 'a classmate may open the SECOND file — the access check knows about every attachment');
t_ok(!mam_media_can_read($CM_f2row, $CM_user($CM_chidi)), 'somebody outside the class may not');
$CM_five = array_map(fn() => $CM_file($CM_ada, 'image'), range(1, MAM_SPACE_ATTACH_MAX + 1));
t_throws(fn() => mam_space_post($CM_cls, $CM_user($CM_ada), ['media_ids' => $CM_five]), null, 'more than ' . MAM_SPACE_ATTACH_MAX . ' files are refused');
t_throws(fn() => mam_space_post($CM_cls, $CM_user($CM_bola), ['media_ids' => [$CM_five[0]]]), null, 'nobody can attach another person\'s file');
t_throws(fn() => mam_space_post($CM_room, $CM_user($CM_ada), ['media_ids' => [$CM_f1]]), null, 'nor reuse a file already shown in another space');
$CM_bolaPic = $CM_file($CM_bola, 'image');
$CM_noConsent = mam_space_post($CM_cls, $CM_user($CM_bola), ['media_ids' => [$CM_file($CM_bola, 'pdf'), $CM_bolaPic]]);
t_eq($CM_noConsent['audience'], 'teacher', 'a photo anywhere among the files still needs the family\'s media consent');

t_group('community — replies, edits and deletes');

$CM_c1 = mam_space_comment($CM_two['id'], $CM_user($CM_bola), 'Lovely handwriting');
$CM_c2 = mam_space_comment($CM_two['id'], $CM_user($CM_ada), 'Thank you!', null, $CM_c1['id']);
$CM_c3 = mam_space_comment($CM_two['id'], $CM_user($CM_teach), 'Agreed', null, $CM_c2['id']);
t_eq((int) mam_db_row('SELECT parent_id FROM space_comments WHERE id = ?', [$CM_c3['id']])['parent_id'], $CM_c1['id'],
    'a reply to a reply hangs under the comment it answers — one level, never a tree');
t_ok($CM_notes($CM_bola, '%replied to you') >= 1, 'the person replied to is told');
t_throws(fn() => mam_space_comment($CM_two['id'], $CM_user($CM_ada), 'x', null, 999999999), null, 'a reply to nothing is refused');

$CM_ed = mam_space_post_edit($CM_two['id'], $CM_user($CM_ada), 'My two pages — whatsapp me');
t_eq($CM_ed['status'], 'held', 'an edit is screened again: words that would hold a new post hold an edited one');
t_throws(fn() => mam_space_post_edit($CM_two['id'], $CM_user($CM_bola), 'mine now'), 'forbidden', 'only the author edits');
mam_space_moderate($CM_user($CM_teach), 'post', $CM_two['id'], 'approve');
mam_space_post_edit($CM_two['id'], $CM_user($CM_ada), 'My two pages, tidied');
t_ok(mam_db_row('SELECT edited_at FROM space_posts WHERE id = ?', [$CM_two['id']])['edited_at'] !== null, 'an edit is marked as one');
$CM_ce = mam_space_comment_edit($CM_c1['id'], $CM_user($CM_bola), 'You are stupid');
t_eq($CM_ce['status'], 'held', 'a comment edit is screened too');
t_throws(fn() => mam_space_comment_edit($CM_c1['id'], $CM_user($CM_ada), 'x'), 'forbidden', 'only its author edits a comment');
t_throws(fn() => mam_space_comment_remove($CM_c3['id'], $CM_user($CM_bola)), 'forbidden', 'a student cannot delete somebody else\'s comment');
mam_space_comment_remove($CM_c2['id'], $CM_user($CM_ada));
t_eq((string) mam_db_row('SELECT status FROM space_comments WHERE id = ?', [$CM_c2['id']])['status'], 'removed', 'an author deletes their own (kept, hidden, for the record)');

$CM_task = mam_space_task_save($CM_cls, ['title' => 'Scales', 'wants' => 'video', 'points' => 10], $CM_user($CM_teach));
$CM_sub = mam_space_post($CM_cls, $CM_user($CM_ada), ['kind' => 'submission', 'task_id' => $CM_task, 'media_ids' => [$CM_file($CM_ada, 'video')], 'body' => 'Take one']);
mam_space_review($CM_sub['id'], $CM_user($CM_teach), 8, 'Even tone, rush less.');
t_throws(fn() => mam_space_post_edit($CM_sub['id'], $CM_user($CM_ada), 'Take two'), null, 'marked work stays as it was marked');

t_group('community — pins');

t_throws(fn() => mam_space_pin($CM_two['id'], $CM_user($CM_ada), true), 'forbidden', 'a student cannot pin');
$CM_old = mam_space_post($CM_cls, $CM_user($CM_teach), ['body' => 'Welcome to Piano B']);
mam_space_post($CM_cls, $CM_user($CM_teach), ['body' => 'A newer post']);
mam_space_pin($CM_old['id'], $CM_user($CM_teach), true);
$CM_f = mam_space_feed($CM_cls, $CM_user($CM_bola))['posts'];
t_eq([$CM_f[0]['id'] ?? 0, $CM_f[0]['pinned'] ?? false], [$CM_old['id'], true], 'a pinned post leads the feed, though it is older');
t_eq(count(array_filter($CM_f, fn($p) => $p['id'] === $CM_old['id'])), 1, 'and is not shown a second time below');
t_throws(fn() => mam_space_pin($CM_noConsent['id'], $CM_user($CM_teach), true), null, 'a post only teachers can see cannot be pinned for everybody');
mam_space_pin($CM_old['id'], $CM_user($CM_teach), false);
t_eq(mam_space_feed($CM_cls, $CM_user($CM_bola))['posts'][0]['pinned'] ?? null, false, 'unpinned, it goes back to its place');

t_group('community — @mentions');

$CM_before = $CM_notes($CM_bola, '%mentioned you%');
$CM_m = mam_space_post($CM_cls, $CM_user($CM_ada), ['body' => '@Bola Commons want to duet?', 'mentions' => [$CM_bola, $CM_chidi, $CM_ada]]);
t_eq($CM_notes($CM_bola, '%mentioned you%'), $CM_before + 1, 'somebody in the space who is named is told');
t_eq($CM_notes($CM_chidi, '%mentioned you%'), 0, 'somebody outside the space is not — a mention is no way to reach a stranger');
t_eq((int) mam_db_row('SELECT COUNT(*) AS n FROM space_mentions WHERE post_id = ?', [$CM_m['id']])['n'], 1, 'and neither the outsider nor the author is recorded');
$CM_held = mam_space_comment($CM_m['id'], $CM_user($CM_ada), '@Bola Commons you idiot, kidding', null, 0, [$CM_bola]);
t_eq([$CM_held['status'], $CM_notes($CM_bola, '%mentioned you%')], ['held', $CM_before + 1], 'a HELD comment tells nobody it named them');
mam_space_moderate($CM_user($CM_teach), 'comment', $CM_held['id'], 'approve');
t_eq($CM_notes($CM_bola, '%mentioned you%'), $CM_before + 2, '…until a teacher lets it through');
mam_space_moderate($CM_user($CM_teach), 'comment', $CM_held['id'], 'approve');
t_eq($CM_notes($CM_bola, '%mentioned you%'), $CM_before + 2, 'and they are told once, however often it is approved');

t_group('community — what is new');

mam_space_mark_read($CM_cls, $CM_bola);
t_eq(mam_space_unread($CM_cls, $CM_bola), 0, 'having looked, nothing is new');
$CM_n1 = mam_space_post($CM_cls, $CM_user($CM_ada), ['body' => 'New thing']);
mam_space_post($CM_cls, $CM_user($CM_bola), ['body' => 'My own thing']);
t_eq(mam_space_unread($CM_cls, $CM_bola), 1, 'a classmate\'s new post is new; their own is not');
$CM_hidden = mam_space_post($CM_cls, $CM_user($CM_ada), ['body' => 'text me on 08031234567']);
t_eq(mam_space_unread($CM_cls, $CM_bola), 1, 'a held post is not counted — it would announce a thing they cannot open');
mam_space_mark_read($CM_cls, $CM_bola);
t_eq(mam_space_unread($CM_cls, $CM_bola), 0, 'and looking again clears it');
t_eq((int) mam_db_row('SELECT last_post_id FROM space_reads WHERE user_id = ? AND space_id = ?', [$CM_bola, (int) $CM_cls['id']])['last_post_id'],
    (int) mam_db_row('SELECT MAX(id) AS m FROM space_posts WHERE space_id = ?', [(int) $CM_cls['id']])['m'], 'the marker is the newest post in the space');

t_group('community — the home feed across spaces');

$CM_h = array_column(mam_space_home($CM_user($CM_bola))['posts'], null, 'id');
t_ok(isset($CM_h[$CM_n1['id']]) && isset($CM_h[$CM_notice['id']]), 'it holds the class space\'s posts and the academy\'s');
t_eq($CM_h[$CM_notice['id']]['space']['title'] ?? '', $CM_board['title'], 'each says which space it came from');
t_ok(!isset($CM_h[$CM_hidden['id']]), 'a held post by somebody else is not in it');
t_ok(!isset($CM_h[$CM_noConsent['id']]) || $CM_h[$CM_noConsent['id']]['mine'], 'a teacher-only post is shown only to its author');
t_ok(!isset(array_column(mam_space_home($CM_user($CM_ada))['posts'], null, 'id')[$CM_noConsent['id']]), '…so a classmate never sees it');
t_ok(isset(array_column(mam_space_home($CM_user($CM_teach))['posts'], null, 'id')[$CM_noConsent['id']]), 'while the class\'s teacher does');
$CM_dh = array_column(mam_space_home($CM_user($CM_dad))['posts'], null, 'id');
t_ok(isset($CM_dh[$CM_two['id']]) && !($CM_dh[$CM_two['id']]['can_edit'] ?? true), 'a guardian sees their child\'s class, and can edit nothing');
t_eq(mam_space_home($CM_user($CM_lone))['posts'], [], 'a parent with no child sees nothing');
$CM_page = mam_space_home($CM_user($CM_bola), 0, 2);
$CM_page2 = mam_space_home($CM_user($CM_bola), $CM_page['next'], 2);
t_ok($CM_page['more'] && !array_intersect(array_column($CM_page['posts'], 'id'), array_column($CM_page2['posts'], 'id')), 'it pages without repeating');

t_group('community — My work');

$CM_loose = $CM_file($CM_ada, 'audio');
$CM_work = array_column(mam_space_my_work($CM_user($CM_ada)), null, 'id');
t_ok(isset($CM_work[$CM_loose]) && $CM_work[$CM_loose]['can_delete'] && !$CM_work[$CM_loose]['uses'], 'an upload not yet shared is listed, unused, and deletable');
t_ok(!$CM_work[$CM_f1]['can_delete'] && ($CM_work[$CM_f1]['uses'][0]['space'] ?? '') === $CM_cls['title'], 'a shared file says where it went, and cannot be deleted from here');
t_ok(!isset(array_column(mam_space_my_work($CM_user($CM_bola)), null, 'id')[$CM_loose]), 'a person sees only their own files');
$CM_subFile = (int) mam_db_row('SELECT media_id FROM space_posts WHERE id = ?', [$CM_sub['id']])['media_id'];
mam_space_comment($CM_sub['id'], $CM_user($CM_teach), 'Bar 3 — the thumb goes under here', 12.5);
mam_space_comment($CM_sub['id'], $CM_user($CM_bola), 'Nice!');
$CM_use = array_column(mam_space_my_work($CM_user($CM_ada)), null, 'id')[$CM_subFile]['uses'][0] ?? [];
t_eq([$CM_use['score'] ?? null, $CM_use['max'] ?? null], [8, 10], 'their own mark shows beside the file');
t_eq(array_column($CM_use['feedback'] ?? [], 'at_sec'), [12.5], 'staff feedback comes with its moment in the video — and a classmate\'s comment is not feedback');
t_throws(fn() => mam_space_work_delete($CM_user($CM_ada), $CM_f1), null, 'a file on a post cannot be deleted from My work');
t_throws(fn() => mam_space_work_delete($CM_user($CM_bola), $CM_loose), 'not_found', 'nor anybody else\'s');
mam_space_work_delete($CM_user($CM_ada), $CM_loose);
t_eq((string) mam_db_row('SELECT status FROM media_objects WHERE id = ?', [$CM_loose])['status'], 'deleted', 'an unused file is deleted by its owner');

t_group('community — removal and archiving still hold');

mam_space_member_remove($CM_room, $CM_bola, $CM_user($CM_admin));
$CM_room = mam_space_get((int) $CM_room['id']);
t_eq(mam_space_role($CM_room, $CM_user($CM_bola)), null, 'an admin can take one person out of an academy space');
t_ok(!in_array((int) $CM_room['id'], array_column(mam_space_list_for($CM_user($CM_bola)), 'id'), true), '…and it leaves their list');
mam_space_members_add($CM_room, [$CM_bola], 'student', $CM_user($CM_admin));
t_eq(mam_space_role(mam_space_get((int) $CM_room['id']), $CM_user($CM_bola)), 'student', 'adding them back undoes the removal');
t_throws(fn() => mam_space_update((int) $CM_room['id'], ['visibility' => 'private'], $CM_admin), null, 'an academy space cannot quietly become private');

// Leave the catalogue as found: a later file counts the seeded courses exactly.
mam_db()->prepare('DELETE FROM course_enrollments WHERE course_id = ?')->execute([$CM_course]);
mam_db()->prepare('DELETE FROM cohorts WHERE course_id = ?')->execute([$CM_course]);
mam_db()->prepare('DELETE FROM courses WHERE id = ?')->execute([$CM_course]);
