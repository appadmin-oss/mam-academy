<?php
/**
 * Submissions & feedback (LMS L2). A student submits an artifact against an
 * assignment; the instructor leaves feedback whose outcome drives the
 * submission status. Resubmissions create new rows; feedback is 1:1 + editable.
 */
declare(strict_types=1);
t_group('submissions & feedback (L2)');

$ins = mam_db_insert('users', ['email' => 't_sub_ins@x.dev', 'password_hash' => 'x', 'role' => 'instructor', 'name' => 'Mentor M', 'status' => 'active']);
$stu = mam_db_insert('users', ['email' => 't_sub_stu@x.dev', 'password_hash' => 'x', 'role' => 'student', 'name' => 'Lerner L', 'status' => 'active']);
$other = mam_db_insert('users', ['email' => 't_sub_oth@x.dev', 'password_hash' => 'x', 'role' => 'student', 'name' => 'Other O', 'status' => 'active']);
$aid = mam_db_insert('assignments', ['student_id' => $stu, 'author_id' => $ins, 'title' => 'Record a C-major scale', 'status' => 'open']);

// ── Submit ──
$sub = mam_lms_submit($aid, $stu, 'https://example.com/scale.mp3', ['artifact_kind' => 'audio', 'note' => 'first try']);
t_ok($sub > 0, 'submit returns a submission id');
$row = mam_lms_submission($sub);
t_eq($row['status'], 'submitted', 'a new submission is "submitted"');
t_eq($row['artifact_kind'], 'audio', 'artifact kind carried');
t_eq($row['assignment_title'], 'Record a C-major scale', 'submission resolves the assignment title');
t_eq($row['student_name'], 'Lerner L', 'submission resolves the student name');

// invalid kind falls back to link
$sub2 = mam_lms_submit($aid, $stu, 'https://x/y', ['artifact_kind' => 'bogus']);
t_eq(mam_lms_submission($sub2)['artifact_kind'], 'link', 'an unknown artifact kind falls back to link');

// ── Ownership / existence guards ──
$threw = false; try { mam_lms_submit($aid, $other, 'https://x'); } catch (RuntimeException $e) { $threw = $e->getMessage() === 'not_your_assignment'; }
t_ok($threw, 'submitting to someone else\'s assignment throws not_your_assignment');
$threw = false; try { mam_lms_submit(99999, $stu, 'https://x'); } catch (RuntimeException $e) { $threw = $e->getMessage() === 'assignment_not_found'; }
t_ok($threw, 'submitting to a missing assignment throws assignment_not_found');
// A non-http(s) artifact URL is rejected (it would land in an instructor-facing href).
$threw = false; try { mam_lms_submit($aid, $stu, 'javascript:alert(document.cookie)'); } catch (RuntimeException $e) { $threw = $e->getMessage() === 'invalid_url'; }
t_ok($threw, 'a javascript: artifact URL is rejected with invalid_url');
$threw = false; try { mam_lms_submit($aid, $stu, 'data:text/html,<script>alert(1)</script>'); } catch (RuntimeException $e) { $threw = $e->getMessage() === 'invalid_url'; }
t_ok($threw, 'a data: artifact URL is rejected with invalid_url');

// ── Listing ──
t_eq(count(mam_lms_assignment_submissions($aid)), 2, 'assignment submissions lists both attempts');
t_eq(mam_lms_assignment_submissions($aid)[0]['student_name'], 'Lerner L', 'assignment submissions carry the student name');
t_eq(count(mam_lms_student_submissions($stu, $aid)), 2, 'student submissions scoped to the assignment');
t_eq(mam_lms_student_submissions($stu)[0]['assignment_title'], 'Record a C-major scale', 'student submissions carry the assignment title');

// ── Feedback: revise → needs_resubmission ──
$fb = mam_lms_give_feedback($sub, $ins, ['outcome' => 'revise', 'comments' => 'Watch the timing on bar 2.']);
t_eq($fb['status'], 'needs_resubmission', 'revise feedback sets needs_resubmission');
t_eq(mam_lms_submission($sub)['status'], 'needs_resubmission', 'submission status updated');
t_eq(mam_lms_submission($sub)['feedback_comments'], 'Watch the timing on bar 2.', 'feedback comments stored');

// ── Editing feedback (1:1 upsert): accept ──
$fb2 = mam_lms_give_feedback($sub, $ins, ['outcome' => 'accepted', 'comments' => 'Fixed — nice work.']);
t_eq($fb2['status'], 'accepted', 'editing to accepted updates the status');
t_eq((int)mam_db_row('SELECT COUNT(*) AS n FROM feedback WHERE submission_id = ?', [$sub])['n'], 1, 'feedback stays 1:1 with the submission (edit, not duplicate)');
t_eq(mam_lms_submission($sub)['feedback_outcome'], 'accepted', 'latest outcome reflected');

// ── §22 outcomes: reject + assign remedial map to their own statuses ──
$fb3 = mam_lms_give_feedback($sub, $ins, ['outcome' => 'remedial', 'comments' => 'Do the remedial set first.']);
t_eq($fb3['status'], 'remedial', 'remedial feedback sets a remedial status');
t_eq(mam_lms_submission($sub)['status'], 'remedial', 'submission reflects remedial');
$fb4 = mam_lms_give_feedback($sub, $ins, ['outcome' => 'rejected', 'comments' => 'Not this piece.']);
t_eq($fb4['status'], 'rejected', 'reject feedback sets a rejected status');
t_eq(mam_lms_submission($sub)['feedback_outcome'], 'rejected', 'latest §22 outcome reflected');

// ── Guards ──
$threw = false; try { mam_lms_give_feedback($sub, $ins, ['outcome' => 'bogus']); } catch (RuntimeException $e) { $threw = $e->getMessage() === 'invalid_outcome'; }
t_ok($threw, 'an invalid feedback outcome is rejected');
$threw = false; try { mam_lms_give_feedback(99999, $ins, ['outcome' => 'accepted']); } catch (RuntimeException $e) { $threw = $e->getMessage() === 'submission_not_found'; }
t_ok($threw, 'feedback on a missing submission throws submission_not_found');

// ── AI grading assist (mock provider) — drafts feedback the instructor edits ──
mam_test_env(['AI_PROVIDER' => 'none']);
t_ok(mam_ai_draft_feedback($sub, $ins) === null, 'AI feedback draft is null when AI is disabled');
mam_test_env(['AI_PROVIDER' => 'mock']);
$draft = mam_ai_draft_feedback($sub, $ins);
t_ok(is_array($draft) && !empty($draft['text']), 'AI feedback draft returns text when AI is enabled');
t_ok(mam_ai_draft_feedback(99999, $ins) === null, 'AI draft for a missing submission is null (no crash)');
mam_test_env(['AI_PROVIDER' => 'none']);

t_group('lms — timestamped feedback markers (§1.1)');
$m1 = mam_lms_marker_add($sub, $ins, 34.5, 'watch the wrist');
$m2 = mam_lms_marker_add($sub, $ins, 12.0, 'lovely dynamics');
$mks = mam_lms_markers($sub);
t_eq(count($mks), 2, 'both markers stored');
t_near((float)$mks[0]['at_seconds'], 12.0, 'markers return earliest-first');
t_eq($mks[0]['comment'], 'lovely dynamics', 'marker comment stored');
$threw = false; try { mam_lms_marker_add($sub, $ins, 5, '   '); } catch (\InvalidArgumentException $e) { $threw = $e->getMessage() === 'comment_required'; }
t_ok($threw, 'a blank marker comment is rejected');
$threw = false; try { mam_lms_marker_add(999999, $ins, 5, 'x'); } catch (\RuntimeException $e) { $threw = $e->getMessage() === 'submission_not_found'; }
t_ok($threw, 'a marker on a missing submission is rejected');
$threw = false; try { mam_lms_marker_delete($m1, 424242); } catch (\RuntimeException $e) { $threw = $e->getMessage() === 'forbidden'; }
t_ok($threw, 'only the author may delete a marker');
t_ok(mam_lms_marker_delete($m1, $ins), 'author deletes their marker');
t_eq(count(mam_lms_markers($sub)), 1, 'delete removes the marker');

t_group('assignments — reference recording (§1.3)');
$refAsg = mam_db_insert('assignments', ['student_id' => $stu, 'author_id' => $ins, 'title' => 'Play along', 'status' => 'open', 'reference_url' => 'https://x/ref.mp3', 'reference_kind' => 'audio']);
$rr = mam_db_row('SELECT reference_url, reference_kind FROM assignments WHERE id = ?', [$refAsg]);
t_eq($rr['reference_url'], 'https://x/ref.mp3', 'assignment stores a reference recording URL');
t_eq($rr['reference_kind'], 'audio', 'assignment stores the reference kind');

t_group('submissions — where handed-in work goes (audit 2026-12-03)');

$SF_mk = fn(string $tag, string $role) => (int) mam_db_insert('users', ['name' => ucfirst($tag) . ' SF', 'email' => "sf.$tag." . random_int(1000, 99999) . "@test.local", 'role' => $role, 'password_hash' => 'x', 'status' => 'active']);
$SF_t = $SF_mk('teach', 'instructor'); $SF_k = $SF_mk('kid', 'student');
$SF_a = (int) mam_db_insert('assignments', ['student_id' => $SF_k, 'author_id' => $SF_t, 'title' => 'Scale study', 'status' => 'open']);
$SF_s = mam_lms_submit($SF_a, $SF_k, 'https://example.org/take.mp3', ['artifact_kind' => 'audio']);
t_ok((bool) mam_db_row("SELECT id FROM notifications WHERE user_id = ? AND type = 'work.handed_in'", [$SF_t]), 'the teacher who set it hears that work was handed in');

// The marking sheet's marks reach the mastery score — by criterion, never as a zero for "not assessed".
$SF_before = array_keys(mam_mastery_components($SF_k));
mam_lms_give_feedback($SF_s, $SF_t, ['outcome' => 'accepted', 'comments' => 'Good.',
    'rubric' => [['key' => 'pitch', 'score' => 24], ['key' => 'time', 'score' => 27], ['key' => 'tone', 'score' => null], ['key' => 'shape', 'score' => 21]]]);
$SF_c = mam_mastery_components($SF_k);
t_ok(!in_array('musical_accuracy', $SF_before, true) && isset($SF_c['musical_accuracy']), 'a marked performance is evidence the mastery score reads (it read none of it)');
t_eq([(int) round((float) ($SF_c['musical_accuracy']['pct'] ?? -1)), (int) round((float) ($SF_c['rhythm_timing']['pct'] ?? -1))], [80, 90],
    'pitch counts as musical accuracy and TIME as rhythm & timing (label matching filed "Time" under technique)');
t_ok(!isset($SF_c['technical_competence']), 'a criterion left "Not assessed" is no evidence — never a zero');
t_ok(isset($SF_c['expression']), 'shape counts as expression');

// "Ask for another go" on marked work keeps the marks.
mam_lms_give_feedback($SF_s, $SF_t, ['outcome' => 'revise', 'comments' => 'Once more, slower.']);
t_ok(str_contains((string) mam_db_row('SELECT rubric_json FROM feedback WHERE submission_id = ?', [$SF_s])['rubric_json'], '"pitch"'), '"another go" keeps the marks already given (it wrote NULL over them)');

// The student is never handed provisional marks by the old route.
$SF_route = (string) file_get_contents(dirname(__DIR__) . '/routes/student/submissions.php');
t_ok(str_contains($SF_route, "unset(\$s['rubric_json'])"), 'GET /api/student/submissions withholds the marks, as the v2 work screen does');

// A recital piece not yet played is not a failure at performance.
$SF_r = mam_recital_create(['title' => 'SF Recital', 'starts_at' => mam_session_wall(time() + 86400 * 20)], $SF_t);
mam_recital_add_item($SF_r, $SF_k, ['title' => 'Minuet'], $SF_t);
t_ok(!isset(mam_mastery_components($SF_k)['performance']), 'an accepted piece for a recital still to come is no evidence (it read as 0% performance)');

// Interim results do not award "Passed a course".
$SF_ach = (string) file_get_contents(dirname(__DIR__) . '/modules/community/lib/achievements.php');
t_ok(str_contains($SF_ach, "r.outcome = 'pass' AND ce.status = 'completed'"), '"Passed a course" needs a completed course, not one interim mark over the pass line');

// Recorded takes reach video analysis: the sweep is scheduled.
t_ok(str_contains((string) file_get_contents(dirname(__DIR__) . '/tools/run-jobs.php'), 'mam_va_enqueue_sweep()'), 'the nightly job queues hand-ins the browser did not (it was never called)');

// Timed notes on a VIDEO hand-in reach the student; lateness is a Lagos-day fact.
$SF_va = (int) mam_db_insert('assignments', ['student_id' => $SF_k, 'author_id' => $SF_t, 'title' => 'Video study', 'status' => 'open', 'due_on' => '2026-03-10']);
$SF_vs = mam_lms_submit($SF_va, $SF_k, 'https://example.org/take.mp4', ['artifact_kind' => 'video']);
mam_db_insert('submission_markers', ['submission_id' => $SF_vs, 'author_id' => $SF_t, 'at_seconds' => 42, 'comment' => 'Wrist drops here.']);
// 23:30 UTC on the due day is 00:30 the NEXT day in Lagos — late.
mam_db_update('submissions', ['submitted_at' => '2026-03-10 23:30:00'], ['id' => $SF_vs]);
$SF_row = null;
foreach ((mam_sportal_work($SF_k)['assignments'] ?? []) as $r) if ((int) $r['id'] === $SF_va) $SF_row = $r;
t_eq(array_column($SF_row['submission']['markers'] ?? [], 'note'), ['Wrist drops here.'], 'a teacher\'s timed note on a VIDEO hand-in reaches the student (audio only, before)');
t_ok(($SF_row['submission']['late'] ?? null) === true, 'handed in after the due day IN LAGOS reads as late (23:30 UTC is tomorrow there)');
mam_db_update('submissions', ['submitted_at' => '2026-03-10 22:30:00'], ['id' => $SF_vs]);
foreach ((mam_sportal_work($SF_k)['assignments'] ?? []) as $r) if ((int) $r['id'] === $SF_va) $SF_row = $r;
t_ok(($SF_row['submission']['late'] ?? null) === false, '23:30 Lagos on the due day is on time');
t_eq(mam_sportal_handed_day(null), null, 'an unreadable hand-in time is no claim of lateness');

// The old instructor list: a class's other teachers may see the hand-ins of students they teach — and only those.
$SF_route2 = (string) file_get_contents(dirname(__DIR__) . '/routes/instructor/submissions.php');
t_ok(str_contains($SF_route2, 'mam_iportal_may_mark') && !preg_match("/author_id'\\] !== \\(int\\)\\\$u\\['id'\\]\\) mam_fail/", $SF_route2),
    'GET /api/instructor/submissions asks the marking rule, not "did you write it" (it refused a class\'s lead)');
