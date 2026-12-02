<?php
/**
 * The Recital Hall.
 *
 * Two things here are worth more than the CRUD: the LIFECYCLE (a published
 * running order must stop moving, and completing a recital is what turns
 * "polished" into "performed" in a student's record) and the PUBLIC SHAPE
 * (a programme is read by anyone with the link, so what it discloses about a
 * child is a decision, not an accident).
 */
declare(strict_types=1);

t_group('recital — lifecycle');

$RC_admin = mam_db_insert('users', ['name' => 'RC Faculty', 'email' => 'rc_fac@test.local', 'role' => 'admin', 'password_hash' => 'x', 'status' => 'active']);
$RC_id = mam_recital_create([
    'title'        => 'Test Michaelmas Recital',
    'venue'        => 'Hall A',
    'starts_at'    => '2026-11-14 18:00:00',
    'interval_min' => 15,
], $RC_admin);
t_ok($RC_id > 0, 'a recital is created');
$RC = mam_recital($RC_id);
t_eq($RC['status'], 'draft', 'and starts as a draft — invisible until staff say otherwise');
t_eq($RC['slug'], 'test-michaelmas-recital', 'the slug is derived from the title');

// A second recital with the same title must not collide on the slug, or the
// public URL would resolve to the wrong programme.
$RC_dupe = mam_recital_create(['title' => 'Test Michaelmas Recital'], $RC_admin);
t_eq(mam_recital($RC_dupe)['slug'], 'test-michaelmas-recital-2', 'a duplicate title gets a distinct slug');

t_ok(mam_recital_can_transition('draft', 'open'), 'draft may open');
t_ok(mam_recital_can_transition('open', 'programmed'), 'open may be programmed');
t_ok(mam_recital_can_transition('programmed', 'completed'), 'a programme may complete');
// The one-way doors. A completed or cancelled recital is history.
t_ok(!mam_recital_can_transition('completed', 'open'), 'a completed recital cannot reopen');
t_ok(!mam_recital_can_transition('completed', 'programmed'), 'nor be re-programmed');
t_ok(!mam_recital_can_transition('cancelled', 'open'), 'a cancelled recital cannot reopen');
t_ok(!mam_recital_can_transition('programmed', 'draft'), 'a published programme cannot slip back to a draft');

$threw = function (callable $fn) { try { $fn(); return null; } catch (\Throwable $e) { return $e->getMessage(); } };
t_eq($threw(fn() => mam_recital_set_status($RC_id, 'completed', $RC_admin)), 'illegal_transition', 'a draft cannot jump straight to completed');
t_eq($threw(fn() => mam_recital_set_status($RC_id, 'nonsense', $RC_admin)), 'bad_status', 'an unknown status is refused');
t_eq($threw(fn() => mam_recital_set_status(999999, 'open', $RC_admin)), 'not_found', 'an unknown recital is not found');

t_group('recital — the call for submissions');

// Nothing may be proposed until the call is open. A student offering a piece
// for a recital staff have not announced is a race, not a submission.
$RC_s1 = mam_db_insert('users', ['name' => 'Ada Grace Okafor', 'email' => 'rc_s1@test.local', 'role' => 'student', 'password_hash' => 'x', 'status' => 'active']);
$RC_s2 = mam_db_insert('users', ['name' => 'Benjamin Musa',    'email' => 'rc_s2@test.local', 'role' => 'student', 'password_hash' => 'x', 'status' => 'active']);
$RC_p1 = mam_repertoire_add($RC_s1, 'Fur Elise', 'Beethoven', 'polished');
$RC_p2 = mam_repertoire_add($RC_s2, 'Prelude in C', 'J. S. Bach', 'polished');

t_eq($threw(fn() => mam_recital_propose($RC_id, $RC_s1, ['repertoire_id' => $RC_p1])), 'submissions_closed', 'a draft accepts no proposals');
mam_recital_set_status($RC_id, 'open', $RC_admin);
t_ok(mam_recital_accepting(mam_recital($RC_id)), 'an open recital is accepting');

$RC_i1 = mam_recital_propose($RC_id, $RC_s1, ['repertoire_id' => $RC_p1, 'instrument' => 'Piano', 'duration_min' => 5]);
t_ok($RC_i1 > 0, 'a student proposes a polished piece');
$row = mam_db_row('SELECT * FROM recital_items WHERE id = ?', [$RC_i1]);
t_eq($row['status'], 'proposed', 'it lands as proposed');
// The title and composer are copied from the repertoire entry, so a student
// does not retype what the academy already knows.
t_eq($row['title'], 'Fur Elise', 'the title comes from the repertoire entry');
t_eq($row['composer'], 'Beethoven', 'as does the composer');

// Proposing the same piece twice is the same intent, not two performances.
t_eq(mam_recital_propose($RC_id, $RC_s1, ['repertoire_id' => $RC_p1]), $RC_i1, 're-proposing the same piece is idempotent');
// A student may not put forward somebody else's work under their own name.
t_eq($threw(fn() => mam_recital_propose($RC_id, $RC_s1, ['repertoire_id' => $RC_p2])), 'not_your_piece', 'a student cannot propose another student\'s repertoire');
t_eq($threw(fn() => mam_recital_propose($RC_id, $RC_s1, [])), 'title_required', 'a proposal needs a title if there is no repertoire entry');

// A closing date really closes the call.
mam_recital_update($RC_id, ['submissions_close_at' => '2020-01-01 00:00:00'], $RC_admin);
t_ok(!mam_recital_accepting(mam_recital($RC_id)), 'a past closing date stops submissions');
t_eq($threw(fn() => mam_recital_propose($RC_id, $RC_s2, ['repertoire_id' => $RC_p2])), 'submissions_closed', 'and proposals are refused');
mam_recital_update($RC_id, ['submissions_close_at' => null], $RC_admin);
t_ok(mam_recital_accepting(mam_recital($RC_id)), 'clearing the date reopens it');

$RC_i2 = mam_recital_propose($RC_id, $RC_s2, ['repertoire_id' => $RC_p2, 'instrument' => 'Piano', 'duration_min' => 3]);

t_group('recital — curation');

t_eq($threw(fn() => mam_recital_decide($RC_i1, 'maybe', $RC_admin)), 'bad_decision', 'only accept or decline are decisions');
t_ok(mam_recital_decide($RC_i1, 'accepted', $RC_admin), 'a piece is accepted');
// Accepting positions the item, so a curator's first pass is only ever yes/no.
t_ok((int) mam_db_row('SELECT sort_order FROM recital_items WHERE id = ?', [$RC_i1])['sort_order'] > 0, 'accepting places it in the running order');
t_ok(mam_recital_decide($RC_i2, 'accepted', $RC_admin), 'a second piece is accepted');

// A decline is recorded, not deleted — the student put themselves forward and
// that fact belongs to them.
$RC_i3 = mam_recital_propose($RC_id, $RC_s1, ['title' => 'Something unready', 'duration_min' => 9]);
mam_recital_decide($RC_i3, 'declined', $RC_admin, 'Bring this to the spring recital.');
$d = mam_db_row('SELECT * FROM recital_items WHERE id = ?', [$RC_i3]);
t_eq($d['status'], 'declined', 'a declined piece keeps its row');
t_eq($d['note'], 'Bring this to the spring recital.', 'with the teacher\'s note attached');
t_ok($d['decided_by'] !== null && $d['decided_at'] !== null, 'and a record of who decided, and when');

// Reordering rewrites positions in tens, leaving gaps to insert into later.
$moved = mam_recital_reorder($RC_id, [['id' => $RC_i2, 'section' => 'main'], ['id' => $RC_i1, 'section' => 'main']], $RC_admin);
t_eq($moved, 2, 'both items are repositioned');
$order = array_column(mam_recital_items($RC_id, ['accepted']), 'id');
t_eq((int) $order[0], $RC_i2, 'the running order now leads with the second piece');
// An item belonging to another recital must not be draggable into this one.
t_eq(mam_recital_reorder($RC_id, [['id' => 999999, 'section' => 'main']], $RC_admin), 0, 'an unknown item is ignored, not inserted');

t_group('recital — the running order computes real clock times');

mam_recital_update($RC_id, ['interval_after' => 1, 'interval_min' => 20], $RC_admin);
$prog = mam_recital_programme_full($RC_id);
$rows = $prog['items'];
t_eq(count($rows), 3, 'two pieces plus an interval');
t_eq($rows[0]['at'], '18:00', 'the first piece starts at the advertised time');
t_ok(!empty($rows[1]['interval']), 'the interval sits after the first piece, where it was placed');
t_eq($rows[1]['at'], '18:03', 'and begins when that piece ends (3 minutes in)');
t_eq($rows[2]['at'], '18:23', 'the next piece starts after the 20-minute interval');
t_eq($prog['total_min'], 3 + 20 + 5, 'the running time is pieces plus interval');
t_eq($prog['ends_at'], '18:28', 'and the finish time is computed, not guessed');
t_eq($prog['performer_count'], 2, 'two performers');
// Declined work never reaches the programme.
t_ok(!in_array('Something unready', array_column($rows, 'title'), true), 'a declined piece is not on the programme');

// A recital with no start time still produces a programme — it simply has no
// clock. Refusing to render one would make a date-less recital unpublishable.
$RC_noTime = mam_recital_create(['title' => 'Undated Recital'], $RC_admin);
mam_recital_set_status($RC_noTime, 'open', $RC_admin);
$ntItem = mam_recital_propose($RC_noTime, $RC_s1, ['title' => 'A piece', 'duration_min' => 4]);
mam_recital_decide($ntItem, 'accepted', $RC_admin);
$ntProg = mam_recital_programme_full($RC_noTime);
t_ok($ntProg['items'][0]['at'] === null, 'no start time means no clock time, not a crash');
t_eq($ntProg['total_min'], 4, 'but the running time is still known');
t_ok($ntProg['ends_at'] === null, 'and there is no computed finish');

t_group('recital — publishing and completing');

mam_recital_set_status($RC_id, 'programmed', $RC_admin);
t_eq(mam_recital($RC_id)['status'], 'programmed', 'the programme is published');
// Publishing tells the performers.
t_ok((int) (mam_db_row("SELECT COUNT(*) AS n FROM notifications WHERE user_id = ? AND type = 'recital.programmed'", [$RC_s1])['n'] ?? 0) > 0, 'performers are told the programme is out');

// Completing is the moment a piece becomes 'performed' — in the recital AND in
// the student's own repertoire. That promotion is the whole point of the Hall.
t_eq(mam_db_row('SELECT status FROM repertoire WHERE id = ?', [$RC_p1])['status'], 'polished', 'before the recital the piece is merely polished');
mam_recital_set_status($RC_id, 'completed', $RC_admin);
t_eq(mam_db_row('SELECT status FROM recital_items WHERE id = ?', [$RC_i1])['status'], 'performed', 'an accepted item becomes performed');
t_eq(mam_db_row('SELECT status FROM repertoire WHERE id = ?', [$RC_p1])['status'], 'performed', 'and the repertoire entry is promoted to performed');
// A declined piece is not retroactively performed.
t_eq(mam_db_row('SELECT status FROM recital_items WHERE id = ?', [$RC_i3])['status'], 'declined', 'a declined item is untouched by completion');

t_group('recital — what the public may see');

// A programme names its performers — that is the honour. But this academy
// teaches children and runs a consent register, so MEDIA consent is what earns
// a full name on a page anyone can open.
mam_consent_set($RC_s1, ['media' => true, 'photo' => true, 'data' => true]);
mam_consent_set($RC_s2, ['media' => false, 'photo' => true, 'data' => true]);
t_eq(mam_recital_public_name($RC_s1, 'Ada Grace Okafor'), 'Ada Grace Okafor', 'media consent earns a full name');
t_eq(mam_recital_public_name($RC_s2, 'Benjamin Musa'), 'Benjamin', 'without it, the first name only (NSPCC: never a surname, not even an initial)');
// Never a silent omission — a child dropped from the programme because a form
// was unsigned would be the cruellest reading of a consent flag.
$pubItems = array_map('mam_recital_public_item', mam_recital_programme_full($RC_id)['items']);
$names = array_column(array_filter($pubItems, fn($x) => empty($x['interval'])), 'performer');
t_eq(count($names), 2, 'both students still appear on the public programme');
t_ok(in_array('Benjamin', $names, true), 'the unconsented student is named privately, not removed');

// The public item must not leak internals.
$one = $pubItems[0];
t_ok(!array_key_exists('student_id', $one), 'no internal student id reaches the public programme');
t_ok(!array_key_exists('note', $one), 'no staff note reaches the public programme');
// A recording is access-gated (/api/media/take checks the caller). Publishing
// its URL on a page with no session would hand out a recording of a child.
t_ok(!array_key_exists('recording_url', $one), 'no recording URL is published');

$card = mam_recital_public_card(mam_recital($RC_id));
t_ok(!array_key_exists('id', $card), 'the public card exposes no row id');
t_ok(!array_key_exists('created_by', $card), 'nor who created it');
t_eq($card['url'], '/recital/' . mam_recital($RC_id)['slug'], 'it carries its own public URL');

// Only a published or completed recital is publicly listable — a draft must
// never leak, and neither must an open call's running order.
$RC_draft = mam_recital_create(['title' => 'Secret Draft Recital'], $RC_admin);
$slugs = array_column(mam_recital_public_list(50), 'slug');
t_ok(!in_array(mam_recital($RC_draft)['slug'], $slugs, true), 'a draft is not publicly listed');
t_ok(in_array(mam_recital($RC_id)['slug'], $slugs, true), 'a completed recital is');

t_group('recital — the student\'s own view');

$mine = mam_recital_for_student($RC_s1);
t_ok(count($mine) >= 2, 'a student sees everything they put forward');
$statuses = array_column($mine, 'status');
t_ok(in_array('performed', $statuses, true), 'including what they performed');
t_ok(in_array('declined', $statuses, true), 'and what was declined — putting yourself forward is a fact worth keeping');

// Withdrawing is the student's own decision and is theirs alone to make.
$RC_open2 = mam_recital_create(['title' => 'Withdrawal Test Recital'], $RC_admin);
mam_recital_set_status($RC_open2, 'open', $RC_admin);
$wItem = mam_recital_propose($RC_open2, $RC_s1, ['title' => 'Changed my mind', 'duration_min' => 3]);
t_eq($threw(fn() => mam_recital_withdraw($wItem, $RC_s2)), 'forbidden', 'a student cannot withdraw another student\'s piece');
t_ok(mam_recital_withdraw($wItem, $RC_s1), 'the owner withdraws it');
t_eq(mam_db_row('SELECT status FROM recital_items WHERE id = ?', [$wItem])['status'], 'withdrawn', 'and it is marked withdrawn, not deleted');
t_ok(!mam_recital_withdraw($wItem, $RC_s1), 'withdrawing twice is a no-op');

t_group('recital — the listen-back gallery');

// A recital recording is NOT a practice take, and the gate differs on purpose.
// Applying the take rule would give each parent a gallery of exactly one child.
$RG_stu = mam_db_insert('users', ['name' => 'Grace Nwosu', 'email' => 'rg_stu@test.local', 'role' => 'student', 'password_hash' => 'x', 'status' => 'active']);
$RG_other = mam_db_insert('users', ['name' => 'Other Player', 'email' => 'rg_other@test.local', 'role' => 'student', 'password_hash' => 'x', 'status' => 'active']);
$RG_rid = mam_recital_create(['title' => 'Gallery Test Recital', 'starts_at' => '2026-06-01 18:00:00'], $RC_admin);
mam_recital_set_status($RG_rid, 'open', $RC_admin);
$RG_item = mam_recital_propose($RG_rid, $RG_stu, ['title' => 'Recorded Piece', 'duration_min' => 4]);
mam_recital_decide($RG_item, 'accepted', $RC_admin);
// A second performer with no recording, proposed now while the call is open —
// the gallery must simply omit them later, without explanation.
$RG_item2 = mam_recital_propose($RG_rid, $RG_other, ['title' => 'Unrecorded piece', 'duration_min' => 3]);
mam_recital_decide($RG_item2, 'accepted', $RC_admin);

// A real audio submission to attach.
$RG_asg = mam_db_insert('assignments', ['student_id' => $RG_stu, 'title' => 'Recital take', 'status' => 'open']);
$RG_take = mam_take_store("\x1A\x45\xDF\xA3" . str_repeat("\x00", 64));
$RG_sub = mam_lms_submit($RG_asg, $RG_stu, $RG_take['url'], ['artifact_kind' => 'audio']);

t_ok(mam_recital_attach_recording($RG_item, $RG_sub, $RC_admin), 'staff attach a recording to a performance');
t_eq((int) mam_db_row('SELECT submission_id FROM recital_items WHERE id = ?', [$RG_item])['submission_id'], $RG_sub, 'and it is stored on the item');

// Publishing one child's playing under another child's name would be the worst
// mistake this feature could make, so ownership is checked, not trusted.
$RG_asg2 = mam_db_insert('assignments', ['student_id' => $RG_other, 'title' => 'Other take', 'status' => 'open']);
$RG_take2 = mam_take_store('OggS' . str_repeat("\x00", 64));
$RG_sub2 = mam_lms_submit($RG_asg2, $RG_other, $RG_take2['url'], ['artifact_kind' => 'audio']);
t_eq($threw(fn() => mam_recital_attach_recording($RG_item, $RG_sub2, $RC_admin)), 'not_their_recording', 'another student\'s recording cannot be attached');
t_eq($threw(fn() => mam_recital_attach_recording($RG_item, 999999, $RC_admin)), 'recording_not_found', 'an unknown recording is refused');
// A link submission is not a recording.
$RG_link = mam_lms_submit($RG_asg, $RG_stu, 'https://example.com/page', ['artifact_kind' => 'link']);
t_eq($threw(fn() => mam_recital_attach_recording($RG_item, $RG_link, $RC_admin)), 'not_audio', 'a non-audio submission is refused');

// RULE 1 — nothing is listenable before the night. A programme is a promise.
t_ok(!mam_recital_recording_published($RG_item), 'a recording is not published while the recital is only programmed');
mam_recital_set_status($RG_rid, 'programmed', $RC_admin);
t_ok(!mam_recital_recording_published($RG_item), 'still not, once merely programmed');
mam_recital_set_status($RG_rid, 'completed', $RC_admin);

// RULE 2 — media consent. The same flag that earns a full name on the
// programme is the one families read as "you may record and share my child".
mam_consent_set($RG_stu, ['media' => false, 'photo' => true, 'data' => true]);
t_ok(!mam_recital_recording_published($RG_item), 'without media consent the recording stays unpublished');
t_eq(count(mam_recital_gallery($RG_rid)), 0, 'and the gallery is empty');
mam_consent_set($RG_stu, ['media' => true, 'photo' => true, 'data' => true]);
t_ok(mam_recital_recording_published($RG_item), 'with media consent it is published');

$gal = mam_recital_gallery($RG_rid);
t_eq(count($gal), 1, 'the gallery carries the performance');
t_eq($gal[0]['title'], 'Recorded Piece', 'with its work title');
t_eq($gal[0]['audio_url'], '/api/media/recital-take?item=' . $RG_item, 'and a recital-scoped audio URL, not a raw storage key');
t_ok(!array_key_exists('student_id', $gal[0]), 'the gallery leaks no internal student id');

// RULE 3 — signed in. A recording of a child never goes on the open web,
// however completed the recital or however freely the family consented.
t_ok(!mam_recital_can_hear(null, $RG_item), 'a logged-out visitor cannot hear a performance');
t_ok(!mam_recital_can_hear(['id' => 0], $RG_item), 'nor can a bogus user');
t_ok(mam_recital_can_hear(['id' => $RC_admin], $RG_item), 'any signed-in academy member can');
// Notably: a signed-in user who is NOT the performer or their family CAN hear
// it. That is the point of a gallery — the audience is the evening's audience.
t_ok(mam_recital_can_hear(['id' => $RG_other], $RG_item), 'another student can hear it — the gallery is the whole evening');

// An item with no recording is simply absent; the gallery explains nothing.
t_ok(!mam_recital_recording_published($RG_item2), 'an item with no recording is not published');
t_ok(!in_array('Unrecorded piece', array_column(mam_recital_gallery($RG_rid), 'title'), true), 'and does not appear in the gallery at all');

// Clearing is how a family withdraws a recording after the fact.
t_ok(mam_recital_attach_recording($RG_item, null, $RC_admin), 'a recording can be cleared');
t_ok(!mam_recital_recording_published($RG_item), 'and is then unpublished');
t_eq(count(mam_recital_gallery($RG_rid)), 0, 'leaving the gallery empty again');
mam_recital_attach_recording($RG_item, $RG_sub, $RC_admin);

// A gallery only exists for a completed recital.
t_eq(count(mam_recital_gallery($RC_dupe)), 0, 'a draft recital has no gallery');

t_group('recital — the guardian view');

$RG_parent = mam_parent_provision('rg_guardian@test.local', 'Ngozi Nwosu');
mam_parent_link('rg_guardian@test.local', $RG_stu, 'mother');
$RG_pid = (int) $RG_parent['user']['id'];

$gv = mam_recital_for_guardian($RG_stu);
t_ok(isset($gv['upcoming']) && isset($gv['past']), 'the guardian view splits upcoming from performed');
t_eq(count($gv['past']), 1, 'the completed recital appears under past');
t_eq($gv['past'][0]['recital_title'], 'Gallery Test Recital', 'named');
t_eq($gv['past'][0]['programme_url'], '/recital/' . mam_recital($RG_rid)['slug'], 'with a link to the programme they can share');
t_ok($gv['past'][0]['audio_url'] !== null, 'and the recording, since it is published');

// The slot time must match the printed programme exactly — a guardian planning
// the evening must not be given a second, drifting answer.
$RG_up = mam_recital_create(['title' => 'Guardian Slot Recital', 'starts_at' => '2027-01-10 15:00:00'], $RC_admin);
mam_recital_set_status($RG_up, 'open', $RC_admin);
$slotA = mam_recital_propose($RG_up, $RG_other, ['title' => 'First up', 'duration_min' => 7]);
$slotB = mam_recital_propose($RG_up, $RG_stu,   ['title' => 'Second up', 'duration_min' => 5]);
mam_recital_decide($slotA, 'accepted', $RC_admin);
mam_recital_decide($slotB, 'accepted', $RC_admin);
mam_recital_set_status($RG_up, 'programmed', $RC_admin);

$gv2 = mam_recital_for_guardian($RG_stu);
$upRow = array_values(array_filter($gv2['upcoming'], fn($x) => $x['recital_title'] === 'Guardian Slot Recital'))[0] ?? null;
t_ok($upRow !== null, 'a programmed recital appears under upcoming');
t_eq($upRow['slot_at'], '15:07', 'the slot time is when this child actually steps out (15:00 + a 7-minute opener)');
$progRow = array_values(array_filter(mam_recital_programme_full($RG_up)['items'], fn($x) => (int) ($x['id'] ?? 0) === $slotB))[0];
t_eq($upRow['slot_at'], $progRow['at'], 'and it matches the printed programme exactly');
t_ok($upRow['audio_url'] === null, 'an upcoming performance has no recording yet');

// A guardian is shown what is real. A proposal still under consideration is
// the student's own business until a teacher has decided.
$RG_pending = mam_recital_create(['title' => 'Pending Recital'], $RC_admin);
mam_recital_set_status($RG_pending, 'open', $RC_admin);
mam_recital_propose($RG_pending, $RG_stu, ['title' => 'Still deciding', 'duration_min' => 3]);
$gv3 = mam_recital_for_guardian($RG_stu);
$titles = array_column(array_merge($gv3['upcoming'], $gv3['past']), 'title');
t_ok(!in_array('Still deciding', $titles, true), 'an undecided proposal is not shown to a guardian');

// And a declined one never is either.
$decl = mam_recital_propose($RG_pending, $RG_stu, ['title' => 'Turned down', 'duration_min' => 3]);
mam_recital_decide($decl, 'declined', $RC_admin);
$titles2 = array_column(array_merge(mam_recital_for_guardian($RG_stu)['upcoming'], mam_recital_for_guardian($RG_stu)['past']), 'title');
t_ok(!in_array('Turned down', $titles2, true), 'nor is a declined one');

// It reaches the guardian payload the portal actually renders.
$detail = mam_parent_child_detail($RG_pid, $RG_stu);
t_ok(isset($detail['recitals']['upcoming']) && isset($detail['recitals']['past']), 'child detail carries the recital block');
t_eq(count($detail['recitals']['past']), 1, 'with the performed recital in it');

t_group('recital — emailing the programme');

// Publishing a running order and leaving it in a portal assumes families log
// in. They do not, reliably, and the one thing they must not miss is when
// their child is on stage.
$RE_rid = mam_recital_create(['title' => 'Email Test Recital', 'venue' => 'Hall B', 'starts_at' => '2027-05-09 17:00:00'], $RC_admin);
mam_recital_set_status($RE_rid, 'open', $RC_admin);

$RE_s1 = mam_db_insert('users', ['name' => 'Tobi Adewale', 'email' => 're_s1@test.local', 'role' => 'student', 'password_hash' => 'x', 'status' => 'active']);
$RE_s2 = mam_db_insert('users', ['name' => 'Zainab Bello', 'email' => 're_s2@test.local', 'role' => 'student', 'password_hash' => 'x', 'status' => 'active']);
$RE_i1 = mam_recital_propose($RE_rid, $RE_s1, ['title' => 'Opening piece', 'duration_min' => 6, 'instrument' => 'Piano']);
$RE_i2 = mam_recital_propose($RE_rid, $RE_s2, ['title' => 'Second piece',  'duration_min' => 4, 'instrument' => 'Voice']);
// A student with TWO pieces must still receive exactly one email.
$RE_i3 = mam_recital_propose($RE_rid, $RE_s1, ['title' => 'Third piece',   'duration_min' => 3, 'instrument' => 'Piano']);
foreach ([$RE_i1, $RE_i2, $RE_i3] as $i) mam_recital_decide($i, 'accepted', $RC_admin);

$RE_g = mam_parent_provision('re_guardian@test.local', 'Bunmi Adewale');
mam_parent_link('re_guardian@test.local', $RE_s1, 'father');

mam_recital_set_status($RE_rid, 'programmed', $RC_admin);

// Publishing sends it. Three performers-worth of rows, but three ADDRESSES:
// two students and one guardian.
$ev = mam_db_row("SELECT payload FROM events WHERE type = 'recital.programme_emailed' AND entity_id = ?", [$RE_rid]);
t_ok($ev !== null && $ev !== false, 'publishing a programme emails it');
$payload = json_decode((string) $ev['payload'], true) ?: [];
t_eq((int) ($payload['recipients'] ?? 0), 3, 'one message per ADDRESS — two students and one guardian, not one per piece');

// Idempotent. Re-publishing after adding a piece is normal staff behaviour and
// must not mean everybody is emailed twice.
$again = mam_recital_email_programme($RE_rid, false, $RC_admin);
t_eq($again['skipped'], 1, 'a second unforced send is skipped');
t_eq($again['sent'], 0, 'and sends nothing');
t_eq((int) (mam_db_row("SELECT COUNT(*) AS n FROM events WHERE type = 'recital.programme_emailed' AND entity_id = ?", [$RE_rid])['n'] ?? 0), 1, 'leaving a single event row');

// The deliberate resend, for when the order really has changed.
$forced = mam_recital_email_programme($RE_rid, true, $RC_admin);
t_eq($forced['recipients'], 3, 'a forced resend reaches everyone again');
t_ok($forced['skipped'] === 0, 'and is not skipped');

// A recital that was never published is never emailed.
$RE_draft = mam_recital_create(['title' => 'Never Published'], $RC_admin);
t_eq(mam_recital_email_programme($RE_draft, true, $RC_admin)['recipients'], 0, 'a draft programme is not emailed');
// Nor is an empty one.
$RE_empty = mam_recital_create(['title' => 'Empty Programme'], $RC_admin);
$RE_refused = null;
try { mam_recital_set_status($RE_empty, 'programmed', $RC_admin); } catch (RuntimeException $e) { $RE_refused = $e->getMessage(); }
t_eq($RE_refused, 'nothing_accepted', 'an empty programme cannot be published at all');
t_eq(mam_recital_email_programme($RE_empty, true, $RC_admin)['recipients'], 0, 'and is never emailed');

// It must never throw. A mail server that is down cannot undo a publication.
$noSuch = mam_recital_email_programme(999999, true, $RC_admin);
t_eq($noSuch['recipients'], 0, 'an unknown recital returns an empty result rather than throwing');

t_group('recital — the programme email itself');

$RE_prog  = mam_recital_programme_full($RE_rid);
$RE_items = $RE_prog['items'];
foreach ($RE_items as &$__r) {
    if (!empty($__r['student_id'])) $__r['performer_display'] = mam_recital_public_name((int) $__r['student_id'], (string) $__r['student_name']);
}
unset($__r);

$html = mam_email_recital_programme(mam_recital($RE_rid), $RE_items, [
    'highlight_item_id' => $RE_i1,
    'highlight_lede'    => 'Tobi performs at',
    'url'               => 'https://example.test/recital/email-test-recital',
]);

// A LINK IS NOT A PROGRAMME. The running order has to be in the message.
t_ok(strpos($html, 'Opening piece') !== false, 'the email contains the running order, not just a link');
t_ok(strpos($html, 'Second piece') !== false, 'including other performers');
t_ok(strpos($html, 'Third piece') !== false, 'and every piece');
t_ok(strpos($html, 'Email Test Recital') !== false, 'it names the recital');
t_ok(strpos($html, 'Hall B') !== false, 'and the venue');
t_ok(strpos($html, '17:00') !== false, 'and the start time');

// The recipient's own slot is lifted out — "you play at 17:00" is the fact
// they opened the email for.
t_ok(strpos($html, 'Tobi performs at') !== false, 'the recipient\'s own slot is lifted to the top');
t_ok(strpos($html, 'https://example.test/recital/email-test-recital') !== false, 'with a shareable link to the online programme');

// Table-based and inline-styled: Outlook has no flexbox, and a running order
// that collapses to one column in a desktop client is worse than no email.
t_ok(strpos($html, '<table') !== false, 'it is table-based for Outlook');
t_ok(strpos($html, 'display:flex') === false, 'and uses no flexbox');

// Transactional, not marketing — nobody unsubscribes from being told when
// their own child is on stage.
t_ok(strpos($html, '{{UNSUB_URL}}') === false, 'it carries no unsubscribe token');

// Names follow the SAME consent rule as the printed programme, so a family
// reading both never sees two different versions of a child.
mam_consent_set($RE_s2, ['media' => false, 'photo' => true, 'data' => true]);
$items2 = mam_recital_programme_full($RE_rid)['items'];
foreach ($items2 as &$__q) {
    if (!empty($__q['student_id'])) $__q['performer_display'] = mam_recital_public_name((int) $__q['student_id'], (string) $__q['student_name']);
}
unset($__q);
$html2 = mam_email_recital_programme(mam_recital($RE_rid), $items2, []);
t_ok(preg_match('/>Zainab( <|<)/', $html2) === 1, 'a performer without media consent is named privately in the email too');
t_ok(strpos($html2, 'Zainab Bello') === false, 'and their full name does not appear');
// But they are still ON the programme — never a silent omission.
t_ok(strpos($html2, 'Second piece') !== false, 'their piece is still listed');

// The interval is rendered, not skipped.
mam_recital_update($RE_rid, ['interval_after' => 1, 'interval_min' => 10], $RC_admin);
$items3 = mam_recital_programme_full($RE_rid)['items'];
$html3  = mam_email_recital_programme(mam_recital($RE_rid), $items3, []);
t_ok(strpos($html3, 'Interval') !== false, 'the interval appears in the emailed running order');
t_ok(strpos($html3, '10 minutes') !== false, 'with its length');

// An email is safe to build for a recital with no start time.
$RE_nt = mam_recital_create(['title' => 'Undated Email Recital'], $RC_admin);
mam_recital_set_status($RE_nt, 'open', $RC_admin);
$ntI = mam_recital_propose($RE_nt, $RE_s1, ['title' => 'Undated piece', 'duration_min' => 4]);
mam_recital_decide($ntI, 'accepted', $RC_admin);
mam_recital_set_status($RE_nt, 'programmed', $RC_admin);
$htmlNt = mam_email_recital_programme(mam_recital($RE_nt), mam_recital_programme_full($RE_nt)['items'], ['highlight_item_id' => $ntI]);
t_ok(strpos($htmlNt, 'Date to be confirmed') !== false, 'a recital with no date says so rather than printing a broken date');
t_ok(strpos($htmlNt, 'a time to be confirmed') !== false, 'and the highlighted slot degrades to words');

// HTML injection through a work title must not escape into the markup.
$RE_x = mam_recital_create(['title' => 'Escaping Recital'], $RC_admin);
mam_recital_set_status($RE_x, 'open', $RC_admin);
$xI = mam_recital_propose($RE_x, $RE_s1, ['title' => '<script>alert(1)</script>', 'composer' => '"><b>x', 'duration_min' => 3]);
mam_recital_decide($xI, 'accepted', $RC_admin);
mam_recital_set_status($RE_x, 'programmed', $RC_admin);
$htmlX = mam_email_recital_programme(mam_recital($RE_x), mam_recital_programme_full($RE_x)['items'], []);
t_ok(strpos($htmlX, '<script>alert(1)</script>') === false, 'a work title cannot inject script into the email');
t_ok(strpos($htmlX, '&lt;script&gt;') !== false, 'it is escaped instead');

// Regression: the facts line escaped its OWN separator, so every recipient
// read "Saturday 14 November &middot; Begins 18:00" as literal text. Caught by
// looking at a rendered email, not by any string assertion — which is why the
// assertion now exists.
t_ok(strpos($html, '&amp;middot;') === false, 'the facts separator is a real entity, not double-escaped text');
t_ok(strpos($html, 'Hall B</strong>') !== false || strpos($html, 'Hall B') !== false, 'and the venue survives it');

// Regression: mam_email_button renders align="left" (a float), so anything
// emitted after it wrapped alongside the button instead of below. The share
// line now precedes it and a clearing div closes the float.
t_ok(strpos($html, 'clear:both') !== false, 'the floated CTA is cleared so the footer cannot ride up beside it');
t_ok(strpos($html, 'Share this link') < strpos($html, 'View the programme online'), 'the share line is placed before the floated button, not after it');

t_group('recital — restored hall (2026-12): Lagos time, the lock, the night itself');

$RH_t = fn(callable $fn) => (function () use ($fn) { try { $fn(); return null; } catch (\Throwable $e) { return $e->getMessage(); } })();
$RH_s = mam_db_insert('users', ['name' => 'Ada Okafor', 'email' => 'rh_s@test.local', 'role' => 'student', 'password_hash' => 'x', 'status' => 'active']);
$RH_g = mam_db_insert('users', ['name' => 'Ngozi Okafor', 'email' => 'rh_g@test.local', 'role' => 'parent', 'password_hash' => 'x', 'status' => 'active']);
mam_db_insert('parent_links', ['parent_id' => $RH_g, 'student_id' => $RH_s]);

// The deadline is a Lagos wall time: an hour before it in Lagos is still open,
// and the comparison must not use the server's UTC clock.
$RH_close = mam_session_wall(time() + 1800);            // 30 min from now, Lagos
$RH = mam_recital_create(['title' => 'RH Harmattan Recital', 'starts_at' => mam_session_wall(time() + 7 * 86400), 'submissions_close_at' => $RH_close], $RC_admin);
mam_recital_set_status($RH, 'open', $RC_admin);
t_ok(mam_recital_accepting(mam_recital($RH)), 'a call closing in 30 minutes (Lagos) is still open');
mam_db_update('recitals', ['submissions_close_at' => mam_session_wall(time() - 1800)], ['id' => $RH]);
t_ok(!mam_recital_accepting(mam_recital($RH)), 'and one that closed 30 minutes ago (Lagos) is shut — date() would still read it open for half an hour');
mam_db_update('recitals', ['submissions_close_at' => null], ['id' => $RH]);
t_eq(mam_recital_iso('2026-12-20 18:00:00'), '2026-12-20T18:00:00+01:00', 'a recital time leaves for a browser as an instant with Lagos\'s offset');

// One add-a-piece implementation, which checks what the two copies did not.
t_eq($RH_t(fn() => mam_recital_add_item($RH, 999999, ['title' => 'X'], $RC_admin)), 'student_required', 'staff cannot place a piece for nobody');
t_eq($RH_t(fn() => mam_recital_add_item(999999, $RH_s, ['title' => 'X'], $RC_admin)), 'not_found', 'nor on a recital that does not exist');
$RH_a = mam_recital_add_item($RH, $RH_s, ['title' => 'Gnossienne No. 1', 'composer' => 'Erik Satie (1866–1925)', 'accompanist' => 'Mr T. Bello', 'duration_min' => 4], $RC_admin);
t_eq(mam_db_row('SELECT status FROM recital_items WHERE id = ?', [$RH_a])['status'], 'accepted', 'a staff-placed piece is accepted at once');
$RH_p = mam_recital_propose($RH, $RH_s, ['title' => 'Arabesque No. 1', 'duration_min' => 5]);

// Publishing stamps published_at; then the running order is LOCKED.
mam_recital_set_status($RH, 'programmed', $RC_admin);
t_ok(!empty(mam_recital($RH)['published_at']), 'publishing records when the programme went public');
t_eq($RH_t(fn() => mam_recital_decide($RH_p, 'accepted', $RC_admin)), 'programme_locked', 'a decision behind a published programme is refused');
t_eq($RH_t(fn() => mam_recital_reorder($RH, [['id' => $RH_a, 'section' => 'finale']], $RC_admin)), 'programme_locked', 'so is a reorder');
t_eq($RH_t(fn() => mam_recital_add_item($RH, $RH_s, ['title' => 'Late'], $RC_admin)), 'programme_locked', 'and a piece placed by staff');
$RH_pub = mam_recital_programme_full($RH)['items'];
t_eq($RH_pub[0]['accompanist'] ?? null, 'Mr T. Bello', 'the accompanist is printed on the programme');
t_eq(mam_recital_public_item($RH_pub[0])['performer'], 'Ada', 'a child without media consent is named by first name only');

// Completing before the night would record performances that did not happen.
t_eq($RH_t(fn() => mam_recital_set_status($RH, 'completed', $RC_admin)), 'not_yet_happened', 'a recital cannot be completed before it starts');

// A child who is unwell is taken off — the one change the lock still takes —
// and is NOT marked performed when the recital closes.
t_eq($RH_t(fn() => mam_recital_staff_withdraw($RH_a, '', $RC_admin)), 'reason_required', 'taking a piece off needs a reason');
t_ok(mam_recital_staff_withdraw($RH_a, 'Unwell on the day', $RC_admin), 'staff can take a piece off a published programme');
mam_db_update('recitals', ['starts_at' => mam_session_wall(time() - 3600)], ['id' => $RH]);
mam_recital_set_status($RH, 'completed', $RC_admin);
$RH_row = mam_db_row('SELECT status, outcome_note FROM recital_items WHERE id = ?', [$RH_a]);
t_eq($RH_row['status'], 'withdrawn', 'completing the recital leaves the withdrawn piece unperformed');
t_eq($RH_row['outcome_note'], 'Unwell on the day', 'with the reason kept');
t_eq($RH_t(fn() => mam_recital_staff_withdraw($RH_p, 'late', $RC_admin)), 'recital_closed', 'nothing is taken off a finished recital');

// Cancelled: a published recital stays visible saying so; a draft never shows.
$RH_c = mam_recital_create(['title' => 'RH Cancelled After Publishing', 'starts_at' => mam_session_wall(time() + 86400 * 10)], $RC_admin);
$RH_ci = mam_recital_add_item($RH_c, $RH_s, ['title' => 'Minuet in G'], $RC_admin);
mam_recital_set_status($RH_c, 'programmed', $RC_admin);
t_eq($RH_t(fn() => mam_recital_set_status($RH_c, 'cancelled', $RC_admin)), 'reason_required', 'cancelling a published recital needs a sentence for the families');
mam_recital_set_status($RH_c, 'cancelled', $RC_admin, 'The hall is closed for repairs; we will set a new date.');
$RH_cr = mam_recital($RH_c);
t_ok(mam_recital_is_public($RH_cr), 'a published-then-cancelled recital stays public');
t_eq(mam_recital_public_card($RH_cr)['cancelled_reason'], 'The hall is closed for repairs; we will set a new date.', 'carrying its reason');
$RH_d = mam_recital_create(['title' => 'RH Draft Cancelled'], $RC_admin);
mam_recital_set_status($RH_d, 'cancelled', $RC_admin);
t_ok(!mam_recital_is_public(mam_recital($RH_d)), 'a cancelled draft never existed for the public');
$RH_slugs = array_column(mam_recital_public_list(100), 'slug');
t_ok(in_array($RH_cr['slug'], $RH_slugs, true) && !in_array(mam_recital($RH_d)['slug'], $RH_slugs, true), 'the public list agrees with the page');
t_ok((bool) mam_db_row("SELECT id FROM notifications WHERE user_id = ? AND type = 'recital.cancelled'", [$RH_g]), 'the guardian of a child on the programme is told it is cancelled');

t_group('recital — the console screen reads what the lib writes');

if (function_exists('mam_console_events')) {
    $RH_o = mam_recital_create(['title' => 'RH Console Check', 'starts_at' => mam_session_wall(time() + 30 * 86400)], $RC_admin);
    mam_recital_set_status($RH_o, 'open', $RC_admin);
    $RH_op = mam_recital_propose($RH_o, $RH_s, ['title' => 'Für Elise', 'duration_min' => 3]);
    mam_recital_add_item($RH_o, $RH_s, ['title' => 'Minuet', 'duration_min' => 2], $RC_admin);
    mam_recital_add_item($RH_o, $RH_s, ['title' => 'Prelude', 'duration_min' => 2], $RC_admin);
    $RH_cv = mam_console_events(['r' => $RH_o]);
    t_eq(array_map('intval', array_column($RH_cv['proposed'], 'id')), [$RH_op], 'the queue shows the proposal (it read a status no CHECK admits, so it was always empty)');
    t_eq(count($RH_cv['no_photo']), 1, 'a child playing twice is ONE line on the photographer\'s brief');
    t_eq(count($RH_cv['no_photo'][0]['slots']), 2, '…naming both of their slots');
    $RH_badge = (int) (mam_db_row("SELECT COUNT(*) AS n FROM recital_items i JOIN recitals r ON r.id = i.recital_id WHERE i.status = 'proposed' AND r.status IN ('draft','open')")['n'] ?? 0);
    t_ok($RH_badge >= 1, 'and the rail badge counts real proposals');
}

t_group('recital hall — the teacher\'s word, pacing, the date, reminders, celebration (recital-hall.php)');

$RJ_t = fn(callable $fn) => (function () use ($fn) { try { $fn(); return null; } catch (\Throwable $e) { return $e->getMessage(); } })();
$RJ_mk = fn(string $tag, string $role) => (int) mam_db_insert('users', ['name' => ucfirst($tag) . ' RJ', 'email' => "rj.$tag@test.local", 'role' => $role, 'password_hash' => 'x', 'status' => 'active']);
$RJ_teach = $RJ_mk('teach', 'instructor'); $RJ_other = $RJ_mk('other', 'instructor');
$RJ_kid = $RJ_mk('kid', 'student'); $RJ_kid2 = $RJ_mk('kid2', 'student'); $RJ_mum = $RJ_mk('mum', 'parent');
mam_db_insert('parent_links', ['parent_id' => $RJ_mum, 'student_id' => $RJ_kid]);
$RJ_course = (int) mam_db_insert('courses', ['code' => 'rj_' . random_int(1000, 9999), 'name' => 'RJ Piano', 'kind' => 'elective', 'active' => 1, 'sort_order' => 99]);
$RJ_co = (int) mam_db_insert('cohorts', ['course_id' => $RJ_course, 'instructor_id' => $RJ_teach, 'title' => 'RJ Piano 1', 'status' => 'active']);
foreach ([$RJ_kid, $RJ_kid2] as $k) mam_db_insert('course_enrollments', ['student_id' => $k, 'course_id' => $RJ_course, 'cohort_id' => $RJ_co, 'status' => 'active']);

t_eq(array_map('intval', array_column(mam_recital_teachers_of($RJ_kid), 'id')), [$RJ_teach], 'a student\'s teachers are the ones teaching.php says teach them');

$RJ = mam_recital_create(['title' => 'RJ Spring Recital', 'starts_at' => mam_session_wall(time() + 30 * 3600)], $RC_admin);
mam_recital_set_status($RJ, 'open', $RC_admin);
$RJ_p = mam_recital_propose($RJ, $RJ_kid, ['title' => 'Für Elise', 'instrument' => 'Piano', 'duration_min' => 3]);
t_ok((bool) mam_db_row("SELECT id FROM notifications WHERE user_id = ? AND type = 'recital.proposed'", [$RJ_teach]), 'proposing a piece asks the student\'s teacher');
t_eq($RJ_t(fn() => mam_recital_teacher_verdict($RJ_p, $RJ_other, 'ready')), 'not_your_student', 'a teacher who does not teach the child has no say');
t_eq($RJ_t(fn() => mam_recital_teacher_verdict($RJ_p, $RJ_teach, 'not_yet', 'no')), 'note_required', '"not yet" needs a sentence for the student');
mam_recital_teacher_verdict($RJ_p, $RJ_teach, 'not_yet', 'The middle section still rushes — two more weeks of slow practice.');
t_ok((bool) mam_db_row("SELECT id FROM notifications WHERE user_id = ? AND type = 'recital.teacher'", [$RJ_kid]), 'and the student hears it from their own teacher');
$RJ_for = mam_recital_for_teacher($RJ_teach);
t_eq([count($RJ_for), $RJ_for[0]['teacher_verdict'] ?? null], [1, 'not_yet'], 'the teacher\'s portal lists their student\'s piece with their answer');
t_eq(mam_recital_for_teacher($RJ_other), [], '…and another teacher\'s lists nothing of it');
t_eq(mam_db_row('SELECT status FROM recital_items WHERE id = ?', [$RJ_p])['status'], 'proposed', 'the teacher advises; the office still decides');
mam_recital_teacher_verdict($RJ_p, $RJ_teach, 'ready');
t_eq(mam_db_row('SELECT teacher_verdict FROM recital_items WHERE id = ?', [$RJ_p])['teacher_verdict'], 'ready', 'a teacher can change their mind');

// Pacing: shortest first, longest in the middle, never the same instrument or child twice running.
$RJ_pieces = [
    ['id' => 1, 'section' => 'main', 'instrument' => 'Piano',  'duration_min' => 2, 'student_id' => 11],
    ['id' => 2, 'section' => 'main', 'instrument' => 'Piano',  'duration_min' => 3, 'student_id' => 12],
    ['id' => 3, 'section' => 'main', 'instrument' => 'Violin', 'duration_min' => 9, 'student_id' => 13],
    ['id' => 4, 'section' => 'main', 'instrument' => 'Piano',  'duration_min' => 4, 'student_id' => 14],
    ['id' => 5, 'section' => 'main', 'instrument' => 'Cello',  'duration_min' => 5, 'student_id' => 15],
];
$RJ_sg = mam_recital_suggest_order($RJ_pieces);
$RJ_ids = array_column($RJ_sg['order'], 0);
t_eq($RJ_ids[0], 1, 'the shortest piece opens');
t_ok(end($RJ_ids) !== 3, 'the longest piece is never last');
$RJ_inst = []; foreach ($RJ_pieces as $p) $RJ_inst[$p['id']] = $p['instrument'];
$RJ_rep = 0; for ($i = 1; $i < count($RJ_ids); $i++) if ($RJ_inst[$RJ_ids[$i]] === $RJ_inst[$RJ_ids[$i - 1]]) $RJ_rep++;
t_eq($RJ_rep, 0, 'no two pieces in a row on the same instrument when the programme allows it');
t_eq(mam_recital_suggest_order($RJ_pieces), $RJ_sg, 'the same programme always gets the same suggestion');
t_eq(count($RJ_sg['order']), 5, 'and nothing is dropped');
$RJ_long = array_map(fn($p) => ['duration_min' => 12] + $p, $RJ_pieces);
t_ok(mam_recital_suggest_order($RJ_long)['interval_after'] !== null, 'a long programme is offered an interval near halfway');

// The date: a class the performer would be in.
mam_db_insert('class_sessions', ['cohort_id' => $RJ_co, 'title' => 'RJ class', 'scheduled_at' => mam_session_wall(time() + 30 * 3600), 'status' => 'scheduled', 'duration_min' => 60, 'kind' => 'class']);
$RJ_ck = array_column(mam_recital_date_checks(mam_recital($RJ), 20), 'kind');
t_ok(in_array('class_clash', $RJ_ck, true), 'a performer with a class at the same time is flagged to the office');

// Reminders: two days out, each family's own slot, once, gated.
mam_recital_decide($RJ_p, 'accepted', $RC_admin);
mam_recital_set_status($RJ, 'programmed', $RC_admin);
mam_automation_set('recital_reminder', false);
t_eq(mam_recital_reminder_sweep(), 0, 'with the automation off, nobody is reminded');
mam_automation_set('recital_reminder', true);
$RJ_n = mam_recital_reminder_sweep();
t_ok($RJ_n >= 2, 'the performer and their guardian are reminded');
$RJ_rem = mam_db_row("SELECT body FROM notifications WHERE user_id = ? AND type = 'recital.reminder'", [$RJ_mum]);
t_ok($RJ_rem && str_contains((string) $RJ_rem['body'], 'Für Elise') && str_contains((string) $RJ_rem['body'], 'at about'), 'the guardian reads their child\'s piece and time');
t_eq(mam_recital_reminder_sweep(), 0, 'a recital is reminded once');

// Celebration: the badge for standing up, and the line in the family's wins.
mam_db_update('recitals', ['starts_at' => mam_session_wall(time() - 3600)], ['id' => $RJ]);
mam_recital_set_status($RJ, 'completed', $RC_admin);
t_ok((bool) mam_db_row("SELECT id FROM achievements WHERE student_id = ? AND code = 'first_recital'", [$RJ_kid]), 'performing earns "Performed in a recital"');
t_ok(in_array('Performed "Für Elise" in RJ Spring Recital', array_column(mam_wins_feed($RJ_kid, 20), 'text'), true), 'and it appears in the family\'s wins');
t_eq($RJ_t(fn() => mam_recital_teacher_verdict($RJ_p, $RJ_teach, 'ready')), 'recital_closed', 'nothing is said about a finished recital');

foreach (['DELETE FROM class_sessions WHERE cohort_id = ?', 'DELETE FROM course_enrollments WHERE cohort_id = ?', 'DELETE FROM cohorts WHERE id = ?'] as $RJ_sql) mam_db()->prepare($RJ_sql)->execute([$RJ_co]);
mam_db()->prepare('DELETE FROM courses WHERE id = ?')->execute([$RJ_course]);
