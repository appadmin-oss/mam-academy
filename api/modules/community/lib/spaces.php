<?php
/**
 * Class spaces (schema v99): a feed per class where students hand in work —
 * mostly videos of themselves playing — and teachers mark it, comment on a
 * moment in it, and keep the room safe. Ported in spirit from NGG's community,
 * with the three things NGG's lacked: a space belongs to a CLASS, a class can be
 * PRIVATE, and a submission is MARKED.
 *
 * Who is in a space:
 *   · a `class` space is everyone in its cohort (an active or completed
 *     course enrolment) plus its teachers, plus anybody added by hand;
 *   · a `private` space is only the people added by hand (and the cohort's
 *     teacher, who must be able to see the class they teach);
 *   · `space_members.status = 'removed'` takes somebody out of either, so a
 *     class space can still lose one disruptive member;
 *   · a guardian reads their child's spaces and writes nothing — not a post,
 *     not a comment, not a reaction. Their child's marks they see; nobody
 *     else's.
 *
 * The rules a refactor must not lose:
 *   · NO private messages, of any kind, between anybody. Everything said here
 *     is said in front of the class's teacher. That is the whole point of a
 *     class feed for children, and the reason there is no table for it.
 *   · A mark is private. Classmates see that a submission was reviewed, never
 *     the score or the feedback; the student, their guardians and the teachers
 *     do.
 *   · A video of a minor whose family has not given MEDIA consent is shown to
 *     the teacher only, whatever the task says — default-deny, as consent.php
 *     requires of every media surface.
 *   · Words are screened before anybody else sees them (mam_space_screen):
 *     words about harm hold the item AND open an urgent safeguarding concern;
 *     a phone number, an address, a link or "add me on…" holds it, because
 *     moving a child off a watched platform is the first step of grooming;
 *     unkind words hold it. Held means the author sees it waiting and a
 *     teacher decides.
 *   · With `review_media` on (the default) a student's video waits for a
 *     teacher before the class sees it. A teacher's own held item is decided by
 *     an admin, never by themselves.
 *   · Reports: "unsafe" holds the item at once and opens a concern; any three
 *     people reporting the same item hold it.
 *   · The future public community is a separate surface. Nothing here is ever
 *     shown to somebody who is not in the space, so turning that on cannot
 *     leak a class's videos.
 *
 * The community (schema v121) adds a third kind of space beside `class` and
 * `private`: an `academy` space, which an admin opens and every student and
 * instructor is in. It keeps every rule above, with two differences that are
 * deliberate:
 *   · an instructor in an academy space is a MEMBER (role `member`), not its
 *     teacher. Teaching one class does not make an adult the moderator of every
 *     child in the academy, so only admins (and the DSO, through safeguarding)
 *     decide what is held there, and "teacher only" means admins only;
 *   · under vetting `enforce`, an uncleared instructor is not in academy spaces
 *     at all, for the same reason they are not in a class space with a child.
 * And, in every kind of space: a post may carry up to four files, comments take
 * one level of replies, authors may edit (and the words are screened again) or
 * delete, staff may pin, @mentions tell the person named, and each person has a
 * read marker so a space can say what is new. Still no private messages.
 */
declare(strict_types=1);

const MAM_SPACE_BODY_MAX = 2000;
const MAM_SPACE_COMMENT_MAX = 800;
const MAM_SPACE_REPORTS_TO_HOLD = 3;
const MAM_SPACE_REACTIONS = ['clap', 'heart', 'star'];
const MAM_SPACE_ATTACH_MAX = 4;
const MAM_SPACE_PINS_MAX = 5;
const MAM_SPACE_MENTIONS_MAX = 10;

/**
 * The starter academy spaces an admin can open in one go. Keyed so opening
 * them twice opens nothing new. `who_posts = staff` is a notice board: staff
 * start threads, everybody may reply under them.
 */
const MAM_SPACE_STARTERS = [
    'notices'  => ['title' => 'Notice board', 'who_posts' => 'staff',
                   'about' => 'News from the academy. Staff post here; everybody can reply.'],
    'practice' => ['title' => 'Practice room', 'who_posts' => 'everyone',
                   'about' => 'Share what you are working on, ask how to get past a hard bar, cheer each other on.'],
    'showcase' => ['title' => 'Show and tell', 'who_posts' => 'everyone',
                   'about' => 'Performances you are proud of. Videos are checked before everybody sees them.'],
];

/* ─── Screening words ───────────────────────────────────────────────────── */

/**
 * Screen words before anybody else sees them. Returns
 * ['hold' => null|reason, 'safeguarding' => bool]. Order matters: harm is
 * checked first and cannot be switched off.
 */
function mam_space_screen(string $text): array {
    $t = ' ' . mb_strtolower($text) . ' ';
    if ($t === '  ') return ['hold' => null, 'safeguarding' => false];
    if (function_exists('mam_lesson_safeguarding_hit') && mam_lesson_safeguarding_hit($text)) {
        return ['hold' => 'Held for the safeguarding officer to read.', 'safeguarding' => true];
    }
    $digits = preg_replace('/[^0-9]/', '', preg_replace('/\b(19|20)\d{2}\b/', '', $text));   // a year is not a phone number
    if (strlen((string) $digits) >= 9 && preg_match('/(\+?\d[\d\s().-]{8,}\d)/', $text)) return ['hold' => 'It looks like a phone number.', 'safeguarding' => false];
    if (preg_match('/[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/i', $text)) return ['hold' => 'It looks like an email address.', 'safeguarding' => false];
    if (preg_match('#(https?://|www\.|\b[a-z0-9-]+\.(com|ng|net|org|io|me|ly|gg|tv)\b)#i', $text)) return ['hold' => 'It has a link in it.', 'safeguarding' => false];
    if (preg_match('/\b(whats\s?app|snap(chat)?|insta(gram)?|tik\s?tok|telegram|discord|facebook|messenger|dm me|text me|call me|my number|add me|follow me|meet (me|up)|my address|where do you live|send (me )?(a )?(pic|photo|picture))\b/i', $t)) {
        return ['hold' => 'It asks to talk somewhere else.', 'safeguarding' => false];
    }
    if (preg_match('/\b(stupid|idiot|dumb|ugly|loser|shut up|hate you|you suck|trash|useless|fat|moron|retard\w*)\b/i', $t)) {
        return ['hold' => 'Some of the words may be unkind.', 'safeguarding' => false];
    }
    return ['hold' => null, 'safeguarding' => false];
}

/* ─── Spaces ────────────────────────────────────────────────────────────── */

function mam_space_get(int $id): ?array {
    return mam_db_row("SELECT * FROM class_spaces WHERE id = ?", [$id]);
}

/** Create a space. A cohort has at most one; asking again returns it. */
function mam_space_create(string $title, string $visibility, ?int $by, ?int $cohortId = null, string $about = '',
                          string $whoPosts = 'everyone', ?string $seedKey = null): int {
    $title = trim($title);
    if ($title === '' || mb_strlen($title) > 160) throw new InvalidArgumentException('Give the space a name of up to 160 characters.');
    if (!in_array($visibility, ['class', 'private', 'academy'], true)) throw new InvalidArgumentException('A space is open to its class, to the whole academy, or private.');
    if (!in_array($whoPosts, ['everyone', 'staff'], true)) $whoPosts = 'everyone';
    if ($visibility === 'academy' && $cohortId) throw new InvalidArgumentException('An academy space belongs to no one class.');
    if ($seedKey !== null && ($have = mam_db_row("SELECT id FROM class_spaces WHERE seed_key = ?", [$seedKey]))) return (int) $have['id'];
    if ($cohortId) {
        if ($have = mam_db_row("SELECT id FROM class_spaces WHERE cohort_id = ?", [$cohortId])) return (int) $have['id'];
        if (!mam_db_row("SELECT id FROM cohorts WHERE id = ?", [$cohortId])) throw new InvalidArgumentException('That class does not exist.');
    } elseif ($visibility === 'class') {
        throw new InvalidArgumentException('A space with no class has nobody in it until people are added — make it private.');
    }
    $id = (int) mam_db_insert('class_spaces', ['cohort_id' => $cohortId ?: null, 'title' => $title, 'about' => mb_substr(trim($about), 0, 1000) ?: null,
        'visibility' => $visibility, 'who_posts' => $whoPosts, 'seed_key' => $seedKey, 'created_by' => $by, 'created_at' => gmdate('Y-m-d H:i:s')]);
    mam_audit('space_created', 'class_space', $id, ['cohort' => $cohortId, 'visibility' => $visibility, 'who_posts' => $whoPosts]);
    return $id;
}

/** Open the starter academy spaces that are not open yet. Returns how many were opened. */
function mam_space_seed_starters(?int $by): int {
    $n = 0;
    foreach (MAM_SPACE_STARTERS as $key => $def) {
        if (mam_db_row("SELECT 1 FROM class_spaces WHERE seed_key = ?", [$key])) continue;
        mam_space_create($def['title'], 'academy', $by, null, $def['about'], $def['who_posts'], $key);
        $n++;
    }
    return $n;
}

/** The space for a cohort, made on first use with the cohort's own name. */
function mam_space_for_cohort(int $cohortId, ?int $by = null): int {
    if ($have = mam_db_row("SELECT id FROM class_spaces WHERE cohort_id = ?", [$cohortId])) return (int) $have['id'];
    $c = mam_db_row("SELECT title FROM cohorts WHERE id = ?", [$cohortId]);
    if (!$c) throw new InvalidArgumentException('That class does not exist.');
    return mam_space_create((string) ($c['title'] ?: 'Class ' . $cohortId), 'class', $by, $cohortId);
}

/** Change a space's settings. Teachers of it and admins only (checked by the caller via mam_space_role). */
function mam_space_update(int $id, array $in, int $by): void {
    $s = mam_space_get($id);
    if (!$s) throw new RuntimeException('not_found');
    $upd = ['updated_at' => gmdate('Y-m-d H:i:s')];
    if (isset($in['title'])) { $t = trim((string) $in['title']); if ($t === '') throw new InvalidArgumentException('A space needs a name.'); $upd['title'] = mb_substr($t, 0, 160); }
    if (array_key_exists('about', $in)) $upd['about'] = mb_substr(trim((string) $in['about']), 0, 1000) ?: null;
    if (isset($in['visibility'])) {
        $v = (string) $in['visibility'];
        if ($s['visibility'] === 'academy' || $v === 'academy') {
            if ($v !== $s['visibility']) throw new InvalidArgumentException('An academy space stays open to the academy; open a new space instead.');
        } else {
            if (!in_array($v, ['class', 'private'], true)) throw new InvalidArgumentException('A space is open to its class or private.');
            if ($v === 'class' && !$s['cohort_id']) throw new InvalidArgumentException('Only a space that belongs to a class can be open to it.');
            $upd['visibility'] = $v;
        }
    }
    if (isset($in['who_posts']) && in_array($in['who_posts'], ['everyone', 'staff'], true)) $upd['who_posts'] = $in['who_posts'];
    foreach (['review_media', 'students_comment'] as $k) if (isset($in[$k])) $upd[$k] = !empty($in[$k]) ? 1 : 0;
    if (isset($in['status']) && in_array($in['status'], ['open', 'archived'], true)) $upd['status'] = $in['status'];
    mam_db_update('class_spaces', $upd, ['id' => $id]);
    mam_audit('space_updated', 'class_space', $id, array_diff_key($upd, ['updated_at' => 1]) + ['by' => $by]);
}

/* ─── Who is in a space ─────────────────────────────────────────────────── */

/** Is this person a teacher of the space's cohort? */
function mam_space_teaches_cohort(int $cohortId, int $uid): bool {
    return mam_teaches($uid, $cohortId); // teaching.php — lead, assistant, or cover on its day
}

/** A student's role in a space from membership alone (never via a guardian). */
function mam_space_member_role(array $s, int $uid): ?string {
    $m = mam_db_row("SELECT role, status FROM space_members WHERE space_id = ? AND user_id = ?", [(int) $s['id'], $uid]);
    if ($m && $m['status'] === 'removed') return null;
    if (($s['visibility'] ?? '') === 'academy') return mam_space_academy_role($uid);
    if ($m) return (string) $m['role'];
    $cid = (int) ($s['cohort_id'] ?? 0);
    if ($cid <= 0) return null;
    if (mam_space_teaches_cohort($cid, $uid)) {
        // An uncleared teacher of a class with children is not its teacher under `enforce` (vetting.php).
        return (!function_exists('mam_vetting_may_see_cohort') || mam_vetting_may_see_cohort($uid, $cid)) ? 'teacher' : null;
    }
    if ($s['visibility'] === 'class' && mam_db_row("SELECT 1 FROM course_enrollments WHERE cohort_id = ? AND student_id = ? AND status IN ('active','completed')", [$cid, $uid])) {
        return 'student';
    }
    return null;
}

/**
 * Who an academy space holds, from the account alone: an active student is a
 * student; an active instructor is a member — never its teacher — and, under
 * vetting `enforce`, only once cleared, because the space holds children.
 */
function mam_space_academy_role(int $uid): ?string {
    $u = mam_db_row("SELECT * FROM users WHERE id = ?", [$uid]);
    if (!$u || ($u['status'] ?? '') !== 'active') return null;
    if (mam_user_has_role($u, 'student')) return 'student';
    if (mam_user_has_role($u, 'instructor')) {
        if (function_exists('mam_vetting_mode') && mam_vetting_mode() === 'enforce' && !mam_vetting_gate_cached($uid)['ok']) return null;
        return 'member';
    }
    return null;
}

/** May this role start a thread here? A notice-board space (`who_posts = staff`) takes threads from staff and adult members only. */
function mam_space_may_start(array $s, ?string $role): bool {
    if (!$role || $role === 'guardian') return false;
    if (($s['who_posts'] ?? 'everyone') === 'staff') return mam_space_is_staff($role) || $role === 'member';
    return true;
}

/**
 * This person's role in a space: admin | teacher | student | member | guardian, or null.
 * A guardian is returned only where their scope reaches class spaces, and
 * carries the children it is through, because a guardian sees their own
 * child's marks and nobody else's.
 */
function mam_space_role(array $s, ?array $user): ?string {
    if (!$user) return null;
    $uid = (int) $user['id'];
    if (mam_user_has_role($user, 'admin')) return 'admin';
    $r = mam_space_member_role($s, $uid);
    if ($r !== null) return $r;
    if (mam_space_guardian_children($s, $uid)) return 'guardian';
    return null;
}

/** The children through whom a guardian reads this space. */
function mam_space_guardian_children(array $s, int $parentId): array {
    $kids = [];
    foreach (mam_db_all("SELECT student_id FROM parent_links WHERE parent_id = ?", [$parentId]) as $l) {
        $kid = (int) $l['student_id'];
        if (mam_space_member_role($s, $kid) === 'student' && mam_parent_scope_allows($parentId, $kid, 'class_space')) $kids[] = $kid;
    }
    return $kids;
}

function mam_space_is_staff(?string $role): bool { return $role === 'teacher' || $role === 'admin'; }

/**
 * Make sure each live class this person is in has its space, so a class's
 * space exists from the first time anybody in it looks — nobody has to
 * remember to open one. Cheap: one query, and an insert only for a class
 * that has none.
 */
function mam_space_ensure_for_user(array $user): void {
    $uid = (int) $user['id'];
    [$teach, $targs] = mam_teaching_cohort_sql('co.id', $uid);
    $rows = mam_db_all(
        "SELECT DISTINCT co.id FROM cohorts co
           LEFT JOIN class_spaces s ON s.cohort_id = co.id
          WHERE s.id IS NULL AND COALESCE(co.status, 'active') = 'active'
            AND ($teach
                 OR EXISTS (SELECT 1 FROM course_enrollments ce WHERE ce.cohort_id = co.id AND ce.status IN ('active','completed')
                             AND ce.student_id = ?))
          LIMIT 20", array_merge($targs, [$uid]));
    foreach ($rows as $r) {
        try { mam_space_for_cohort((int) $r['id']); } catch (Throwable $e) { /* a race with another request made it first */ }
    }
}

/** Every space this person can open, with their role in each. */
function mam_space_list_for(array $user): array {
    $uid = (int) $user['id'];
    $isAdmin = mam_user_has_role($user, 'admin');
    $ids = [];
    if ($isAdmin) {
        foreach (mam_db_all("SELECT id FROM class_spaces ORDER BY status, title") as $r) $ids[] = (int) $r['id'];
    } else {
        $people = [$uid];
        foreach (mam_db_all("SELECT student_id FROM parent_links WHERE parent_id = ?", [$uid]) as $l) $people[] = (int) $l['student_id'];
        [$teach, $targs] = mam_teaching_cohort_sql('s.cohort_id', $uid);
        $in = implode(',', array_fill(0, count($people), '?'));
        $rows = mam_db_all(
            "SELECT DISTINCT s.id FROM class_spaces s
               LEFT JOIN space_members m ON m.space_id = s.id AND m.user_id IN ($in) AND m.status = 'active'
               LEFT JOIN cohorts co ON co.id = s.cohort_id
               LEFT JOIN course_enrollments ce ON ce.cohort_id = s.cohort_id AND ce.student_id IN ($in) AND ce.status IN ('active','completed')
              WHERE m.id IS NOT NULL OR $teach OR (s.visibility = 'class' AND ce.id IS NOT NULL)",
            array_merge($people, $people, $targs));
        foreach ($rows as $r) $ids[] = (int) $r['id'];
        foreach (mam_db_all("SELECT id FROM class_spaces WHERE visibility = 'academy'") as $r) $ids[] = (int) $r['id'];
    }
    $out = [];
    foreach (array_unique($ids) as $id) {
        $s = mam_space_get($id);
        $role = $s ? mam_space_role($s, $user) : null;
        if (!$s || !$role) continue;
        if ($s['status'] === 'archived' && !mam_space_is_staff($role)) continue;
        $out[] = mam_space_summary($s, $role, $uid);
    }
    // Academy spaces first (everybody shares them), then the person's classes, archived last.
    usort($out, static fn($a, $b) => [$a['status'] === 'archived', $a['visibility'] !== 'academy', $a['title']]
                                  <=> [$b['status'] === 'archived', $b['visibility'] !== 'academy', $b['title']]);
    return $out;
}

function mam_space_summary(array $s, string $role, int $uid): array {
    $sid = (int) $s['id'];
    $open = mam_db_all("SELECT id, title, due_at FROM space_tasks WHERE space_id = ? AND status = 'open' ORDER BY COALESCE(due_at, '9999') LIMIT 3", [$sid]);
    $held = mam_space_is_staff($role)
        ? (int) (mam_db_row("SELECT (SELECT COUNT(*) FROM space_posts WHERE space_id = ? AND status = 'held')
                                 + (SELECT COUNT(*) FROM space_comments c JOIN space_posts p ON p.id = c.post_id WHERE p.space_id = ? AND c.status = 'held') AS n", [$sid, $sid])['n'] ?? 0)
        : 0;
    $toMark = mam_space_is_staff($role)
        ? (int) (mam_db_row("SELECT COUNT(*) AS n FROM space_posts WHERE space_id = ? AND kind = 'submission' AND status <> 'removed' AND reviewed_at IS NULL", [$sid])['n'] ?? 0)
        : 0;
    return ['id' => $sid, 'title' => (string) $s['title'], 'about' => (string) ($s['about'] ?? ''), 'visibility' => (string) $s['visibility'],
            'status' => (string) $s['status'], 'role' => $role, 'cohort_id' => $s['cohort_id'] ? (int) $s['cohort_id'] : null,
            'review_media' => (int) $s['review_media'] === 1, 'students_comment' => (int) $s['students_comment'] === 1,
            'who_posts' => (string) ($s['who_posts'] ?? 'everyone'), 'may_start' => mam_space_may_start($s, $role) && $s['status'] === 'open',
            'members' => mam_space_member_count($s), 'tasks' => $open, 'held' => $held, 'to_mark' => $toMark,
            'unread' => mam_space_unread($s, $uid)];
}

/* ─── What is new ───────────────────────────────────────────────────────── */

/** Posts in this space newer than this person last looked, that the whole space can see and that are not their own. */
function mam_space_unread(array $s, int $uid): int {
    $last = (int) (mam_db_row("SELECT last_post_id FROM space_reads WHERE user_id = ? AND space_id = ?", [$uid, (int) $s['id']])['last_post_id'] ?? 0);
    return (int) (mam_db_row("SELECT COUNT(*) AS n FROM space_posts WHERE space_id = ? AND id > ? AND status = 'visible' AND audience = 'class'
                                 AND (author_id IS NULL OR author_id <> ?)", [(int) $s['id'], $last, $uid])['n'] ?? 0);
}

/** Remember that this person has seen the space up to its newest post. Never moves backwards. */
function mam_space_mark_read(array $s, int $uid): void {
    $top = (int) (mam_db_row("SELECT MAX(id) AS m FROM space_posts WHERE space_id = ?", [(int) $s['id']])['m'] ?? 0);
    $have = mam_db_row("SELECT last_post_id FROM space_reads WHERE user_id = ? AND space_id = ?", [$uid, (int) $s['id']]);
    if ($have && (int) $have['last_post_id'] >= $top) return;
    mam_db_upsert('space_reads', ['user_id' => $uid, 'space_id' => (int) $s['id'], 'last_post_id' => $top, 'seen_at' => gmdate('Y-m-d H:i:s')],
        ['user_id', 'space_id'], ['last_post_id' => $top, 'seen_at' => gmdate('Y-m-d H:i:s')]);
}

/** Everyone in a space, for the members list (names only — no contact details, ever). */
function mam_space_members(array $s): array {
    $sid = (int) $s['id']; $cid = (int) ($s['cohort_id'] ?? 0);
    if (($s['visibility'] ?? '') === 'academy') return mam_space_academy_members($s);
    $people = [];
    if ($cid > 0) {
        // The class's current staff (teaching.php), not every teacher ever named on an enrolment.
        foreach (mam_cohort_staff($cid) as $r) {
            if (!mam_teaches((int) $r['instructor_id'], $cid)) continue; // a cover only on their day
            $people[(int) $r['instructor_id']] = ['id' => (int) $r['instructor_id'], 'name' => (string) $r['instructor_name'], 'role' => 'teacher', 'how' => 'class'];
        }
        if ($lead = mam_cohort_lead_id($cid)) {
            $people[$lead] ??= ['id' => $lead, 'name' => (string) (mam_db_row('SELECT name FROM users WHERE id = ?', [$lead])['name'] ?? ''), 'role' => 'teacher', 'how' => 'class'];
        }
        if ($s['visibility'] === 'class') {
            foreach (mam_db_all("SELECT DISTINCT u.id, u.name FROM course_enrollments ce JOIN users u ON u.id = ce.student_id
                                  WHERE ce.cohort_id = ? AND ce.status IN ('active','completed')", [$cid]) as $r) {
                $people[(int) $r['id']] ??= ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'role' => 'student', 'how' => 'class'];
            }
        }
    }
    foreach (mam_db_all("SELECT m.user_id, m.role, m.status, u.name FROM space_members m JOIN users u ON u.id = m.user_id WHERE m.space_id = ?", [$sid]) as $r) {
        if ($r['status'] === 'removed') { unset($people[(int) $r['user_id']]); continue; }
        $people[(int) $r['user_id']] = ['id' => (int) $r['user_id'], 'name' => (string) $r['name'], 'role' => (string) $r['role'], 'how' => 'added'];
    }
    $out = array_values($people);
    usort($out, static fn($a, $b) => [$a['role'] !== 'teacher', $a['name']] <=> [$b['role'] !== 'teacher', $b['name']]);
    return $out;
}

function mam_space_member_count(array $s): int {
    if (($s['visibility'] ?? '') === 'academy') {
        return (int) (mam_db_row("SELECT COUNT(*) AS n FROM users u WHERE u.status = 'active'
              AND (u.role IN ('student','instructor') OR EXISTS (SELECT 1 FROM user_roles r WHERE r.user_id = u.id AND r.role IN ('student','instructor')))
              AND NOT EXISTS (SELECT 1 FROM space_members m WHERE m.space_id = ? AND m.user_id = u.id AND m.status = 'removed')", [(int) $s['id']])['n'] ?? 0);
    }
    return count(mam_space_members($s));
}

/**
 * An academy space's directory: every active student and instructor, by name
 * and nothing else — no email, no phone, no class. Staff are listed as staff
 * so a child can tell an adult's post from a classmate's. Capped, because a
 * directory is for finding a name to @mention, not for harvesting a roll.
 */
function mam_space_academy_members(array $s, int $cap = 1000): array {
    $removed = [];
    foreach (mam_db_all("SELECT user_id FROM space_members WHERE space_id = ? AND status = 'removed'", [(int) $s['id']]) as $r) $removed[(int) $r['user_id']] = true;
    $enforce = function_exists('mam_vetting_mode') && mam_vetting_mode() === 'enforce';
    $out = [];
    // Classified in SQL, not per person: a directory of a thousand names must not cost a thousand queries.
    foreach (mam_db_all("SELECT u.id, u.name,
                                CASE WHEN u.role = 'student' OR EXISTS (SELECT 1 FROM user_roles r WHERE r.user_id = u.id AND r.role = 'student') THEN 1 ELSE 0 END AS is_student
                           FROM users u
                          WHERE u.status = 'active'
                            AND (u.role IN ('student','instructor') OR EXISTS (SELECT 1 FROM user_roles r2 WHERE r2.user_id = u.id AND r2.role IN ('student','instructor')))
                          ORDER BY u.name LIMIT " . max(1, $cap)) as $r) {
        $id = (int) $r['id'];
        if (isset($removed[$id])) continue;
        $student = (int) $r['is_student'] === 1;
        if (!$student && $enforce && !mam_vetting_gate_cached($id)['ok']) continue;   // instructors are few; the gate is memoised
        $out[] = ['id' => $id, 'name' => (string) $r['name'], 'role' => $student ? 'student' : 'teacher', 'how' => 'academy'];
    }
    usort($out, static fn($a, $b) => [$a['role'] !== 'teacher', $a['name']] <=> [$b['role'] !== 'teacher', $b['name']]);
    return $out;
}

/** Who decides what is held in a space: its teachers, or for an academy space the admins. */
function mam_space_moderator_ids(array $s): array {
    if (($s['visibility'] ?? '') === 'academy') {
        return array_map('intval', array_column(mam_db_all("SELECT DISTINCT u.id FROM users u WHERE u.status = 'active'
            AND (u.role = 'admin' OR EXISTS (SELECT 1 FROM user_roles r WHERE r.user_id = u.id AND r.role = 'admin'))"), 'id'));
    }
    $ids = [];
    foreach (mam_space_members($s) as $m) if ($m['role'] === 'teacher') $ids[] = (int) $m['id'];
    return $ids;
}

/**
 * Add people. A teacher may add only students they teach (so a private space
 * cannot become a way for an adult to gather children they have no class with)
 * and other instructors; an admin may add anyone. Returns [added, refused].
 */
function mam_space_members_add(array $s, array $userIds, string $role, array $actor): array {
    $actorRole = mam_space_role($s, $actor);
    if (!mam_space_is_staff($actorRole)) throw new RuntimeException('forbidden');
    if (($s['visibility'] ?? '') === 'academy') {
        // Everybody is already in an academy space; "adding" means undoing a removal.
        $n = 0;
        foreach (array_slice(array_unique(array_map('intval', $userIds)), 0, 200) as $uid) {
            $n += mam_db_update('space_members', ['status' => 'active', 'added_by' => (int) $actor['id']], ['space_id' => (int) $s['id'], 'user_id' => $uid, 'status' => 'removed']);
        }
        return ['added' => $n, 'refused' => []];
    }
    if (!in_array($role, ['student', 'teacher'], true)) $role = 'student';
    $added = 0; $refused = [];
    foreach (array_slice(array_unique(array_map('intval', $userIds)), 0, 200) as $uid) {
        $u = mam_db_row("SELECT id, name, role, status FROM users WHERE id = ?", [$uid]);
        if (!$u || $u['status'] !== 'active') { $refused[] = ['id' => $uid, 'why' => 'Not an active account.']; continue; }
        if ($role === 'teacher' && !mam_user_has_role($u, 'instructor') && !mam_user_has_role($u, 'admin')) { $refused[] = ['id' => $uid, 'why' => 'Only staff can be added as a teacher.']; continue; }
        if ($role === 'student' && !mam_user_has_role($u, 'student')) { $refused[] = ['id' => $uid, 'why' => 'Not a student.']; continue; }
        if ($actorRole === 'teacher' && $role === 'student' && !mam_media_student_reader($uid, $actor)) {
            $refused[] = ['id' => $uid, 'why' => 'You can add only students you teach.']; continue;
        }
        $have = mam_db_row("SELECT id FROM space_members WHERE space_id = ? AND user_id = ?", [(int) $s['id'], $uid]);
        if ($have) mam_db_update('space_members', ['status' => 'active', 'role' => $role, 'added_by' => (int) $actor['id']], ['id' => (int) $have['id']]);
        else mam_db_insert('space_members', ['space_id' => (int) $s['id'], 'user_id' => $uid, 'role' => $role, 'status' => 'active',
            'added_by' => (int) $actor['id'], 'created_at' => gmdate('Y-m-d H:i:s')]);
        $added++;
    }
    mam_audit('space_members_added', 'class_space', (int) $s['id'], ['added' => $added, 'refused' => count($refused), 'role' => $role, 'by' => (int) $actor['id']]);
    return ['added' => $added, 'refused' => $refused];
}

/** Take somebody out of a space (even a class space). Their work stays, for the record. */
function mam_space_member_remove(array $s, int $uid, array $actor): void {
    if (!mam_space_is_staff(mam_space_role($s, $actor))) throw new RuntimeException('forbidden');
    if ($uid === (int) $actor['id']) throw new InvalidArgumentException('You cannot remove yourself.');
    $have = mam_db_row("SELECT id FROM space_members WHERE space_id = ? AND user_id = ?", [(int) $s['id'], $uid]);
    if ($have) mam_db_update('space_members', ['status' => 'removed', 'added_by' => (int) $actor['id']], ['id' => (int) $have['id']]);
    else mam_db_insert('space_members', ['space_id' => (int) $s['id'], 'user_id' => $uid, 'role' => 'student', 'status' => 'removed',
        'added_by' => (int) $actor['id'], 'created_at' => gmdate('Y-m-d H:i:s')]);
    mam_audit('space_member_removed', 'class_space', (int) $s['id'], ['user' => $uid, 'by' => (int) $actor['id']]);
}

/* ─── Tasks ─────────────────────────────────────────────────────────────── */

function mam_space_task_save(array $s, array $in, array $actor): int {
    if (!mam_space_is_staff(mam_space_role($s, $actor))) throw new RuntimeException('forbidden');
    $title = trim((string) ($in['title'] ?? ''));
    if ($title === '' || mb_strlen($title) > 160) throw new InvalidArgumentException('Give the task a title of up to 160 characters.');
    $due = trim((string) ($in['due_at'] ?? ''));
    if ($due !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', str_replace('T', ' ', $due))) throw new InvalidArgumentException('Give the due date as a date.');
    $row = ['title' => $title, 'brief' => mb_substr(trim((string) ($in['brief'] ?? '')), 0, 2000) ?: null,
        'wants' => in_array($in['wants'] ?? '', ['video', 'audio', 'any'], true) ? $in['wants'] : 'video',
        'share' => ($in['share'] ?? '') === 'teacher' ? 'teacher' : 'class',
        'points' => max(1, min(100, (int) ($in['points'] ?? 10))),
        'due_at' => $due !== '' ? str_replace('T', ' ', $due) : null];
    $id = (int) ($in['id'] ?? 0);
    if ($id > 0) {
        $t = mam_db_row("SELECT * FROM space_tasks WHERE id = ? AND space_id = ?", [$id, (int) $s['id']]);
        if (!$t) throw new RuntimeException('not_found');
        if (isset($in['status']) && in_array($in['status'], ['open', 'closed'], true)) $row['status'] = $in['status'];
        mam_db_update('space_tasks', $row, ['id' => $id]);
    } else {
        $id = (int) mam_db_insert('space_tasks', $row + ['space_id' => (int) $s['id'], 'status' => 'open', 'created_by' => (int) $actor['id'], 'created_at' => gmdate('Y-m-d H:i:s')]);
        mam_space_notify_class($s, 'New task: ' . $title, $row['due_at'] ? 'Due ' . substr((string) $row['due_at'], 0, 10) . '.' : null, (int) $actor['id']);
    }
    mam_audit('space_task_saved', 'space_task', $id, ['space' => (int) $s['id']]);
    return $id;
}

/** The tasks in a space, each with this viewer's own submission state where they are a student. */
function mam_space_tasks(array $s, array $user, string $role): array {
    $rows = mam_db_all("SELECT * FROM space_tasks WHERE space_id = ? ORDER BY CASE WHEN status = 'open' THEN 0 ELSE 1 END, COALESCE(due_at, '9999'), id DESC", [(int) $s['id']]);
    $uid = (int) $user['id']; $now = gmdate('Y-m-d H:i:s');
    foreach ($rows as &$t) {
        $t['id'] = (int) $t['id']; $t['points'] = (int) $t['points'];
        $t['overdue'] = $t['status'] === 'open' && $t['due_at'] && $t['due_at'] < $now;
        if ($role === 'student') {
            $mine = mam_db_row("SELECT id, status, reviewed_at, score, max_score FROM space_posts WHERE task_id = ? AND author_id = ? AND status <> 'removed' ORDER BY id DESC", [$t['id'], $uid]);
            $t['mine'] = $mine ? ['post_id' => (int) $mine['id'], 'status' => $mine['status'], 'reviewed' => $mine['reviewed_at'] !== null,
                'score' => $mine['score'] !== null ? (int) $mine['score'] : null, 'max' => $mine['max_score'] !== null ? (int) $mine['max_score'] : null] : null;
        } elseif (mam_space_is_staff($role)) {
            $t['handed_in'] = (int) (mam_db_row("SELECT COUNT(DISTINCT author_id) AS n FROM space_posts WHERE task_id = ? AND status <> 'removed'", [$t['id']])['n'] ?? 0);
            $t['to_mark'] = (int) (mam_db_row("SELECT COUNT(*) AS n FROM space_posts WHERE task_id = ? AND status <> 'removed' AND reviewed_at IS NULL", [$t['id']])['n'] ?? 0);
        }
    }
    return $rows;
}

/* ─── Posts ─────────────────────────────────────────────────────────────── */

/**
 * Post to a space. $in: kind (post|submission|notice), body, media_ids[] (or
 * the older single media_id), task_id?, mentions[] (user ids).
 * Returns ['id', 'status', 'audience', 'note'] — the note says, in a sentence,
 * why a post is waiting or who will see it.
 */
function mam_space_post(array $s, array $user, array $in): array {
    $role = mam_space_role($s, $user);
    if (!$role || $role === 'guardian') throw new RuntimeException('forbidden');
    if ($s['status'] !== 'open') throw new InvalidArgumentException('This space is archived.');
    $uid = (int) $user['id'];
    $staff = mam_space_is_staff($role);
    if (!mam_space_may_start($s, $role)) throw new InvalidArgumentException('Staff start the threads here. You can reply under any of them.');
    $kind = in_array($in['kind'] ?? '', ['post', 'submission', 'notice'], true) ? (string) $in['kind'] : 'post';
    if ($kind === 'notice' && !$staff) $kind = 'post';
    if ($kind === 'submission' && ($staff || $role === 'member')) throw new InvalidArgumentException('Teachers set tasks; students hand work in.');
    $body = trim((string) ($in['body'] ?? ''));
    if (mb_strlen($body) > MAM_SPACE_BODY_MAX) throw new InvalidArgumentException('Keep a post under ' . MAM_SPACE_BODY_MAX . ' characters.');
    $files = mam_space_post_files($s, $uid, $in);
    $media = $files[0] ?? null;
    $mediaId = $media ? (int) $media['id'] : 0;
    if ($body === '' && !$media) throw new InvalidArgumentException('Write something or add a file.');

    $task = null; $audience = 'class'; $notes = [];
    if ($kind === 'submission') {
        $task = mam_db_row("SELECT * FROM space_tasks WHERE id = ? AND space_id = ?", [(int) ($in['task_id'] ?? 0), (int) $s['id']]);
        if (!$task) throw new InvalidArgumentException('Choose the task this is for.');
        if ($task['status'] !== 'open') throw new InvalidArgumentException('That task is closed.');
        if (!$media) throw new InvalidArgumentException('Add your ' . ($task['wants'] === 'audio' ? 'recording' : ($task['wants'] === 'any' ? 'file' : 'video')) . '.');
        if ($task['wants'] === 'video' && $media['kind'] !== 'video') throw new InvalidArgumentException('This task asks for a video.');
        if ($task['wants'] === 'audio' && !in_array($media['kind'], ['audio', 'video'], true)) throw new InvalidArgumentException('This task asks for a recording.');
        $audience = $task['share'] === 'teacher' ? 'teacher' : 'class';
        if ($audience === 'teacher') $notes[] = 'Only your teacher will see it.';
    }
    $kinds = array_column($files, 'kind');
    $picture = array_values(array_intersect($kinds, ['video', 'image']));
    if (!$staff && $picture && mam_space_needs_media_consent($uid)) {
        $audience = 'teacher';
        $notes[] = 'Only ' . (($s['visibility'] ?? '') === 'academy' ? 'the academy\'s staff' : 'your teacher') . ' will see your ' . $picture[0]
            . ', because your family has not yet agreed to class videos and photos.';
    }

    $status = 'visible'; $holdReason = null;
    $scr = mam_space_screen($body);
    if ($scr['hold'] !== null) { $status = 'held'; $holdReason = $scr['hold']; }
    elseif (!$staff && $files && (int) $s['review_media'] === 1 && array_intersect($kinds, ['video', 'image', 'audio'])) {
        $status = 'held'; $holdReason = 'review';
    }

    // A resubmission before it is marked replaces the earlier one; after marking it is a new attempt.
    $existing = $task ? mam_db_row("SELECT id FROM space_posts WHERE task_id = ? AND author_id = ? AND status <> 'removed' AND reviewed_at IS NULL ORDER BY id DESC", [(int) $task['id'], $uid]) : null;
    $row = ['body' => $body !== '' ? $body : null, 'media_id' => $media ? $mediaId : null, 'audience' => $audience,
            'status' => $status, 'hold_reason' => $holdReason, 'max_score' => $task ? (int) $task['points'] : null];
    $keep = array_map('intval', array_column($files, 'id'));
    if ($existing) {
        $id = (int) $existing['id'];
        $old = mam_space_post_media_ids($id);
        mam_db_update('space_posts', $row + ['edited_at' => gmdate('Y-m-d H:i:s')], ['id' => $id]);
        mam_db()->prepare("DELETE FROM space_post_media WHERE post_id = ?")->execute([$id]);
        foreach (array_diff($old, $keep) as $gone) mam_media_delete((int) $gone);
        $notes[] = 'This replaces what you handed in before.';
    } else {
        $id = (int) mam_db_insert('space_posts', $row + ['space_id' => (int) $s['id'], 'author_id' => $uid, 'kind' => $kind,
            'task_id' => $task ? (int) $task['id'] : null, 'created_at' => gmdate('Y-m-d H:i:s')]);
    }
    foreach ($files as $i => $f) {
        mam_db_insert('space_post_media', ['post_id' => $id, 'media_id' => (int) $f['id'], 'position' => $i]);
        mam_media_attach((int) $f['id'], $uid, 'space', (int) $s['id']);
    }
    mam_space_mentions_record($s, $user, $id, null, (array) ($in['mentions'] ?? []), $status === 'visible' && $audience === 'class');
    if ($scr['safeguarding']) mam_sg_auto($uid, 'post', $id, 'wellbeing', 'Words in a class post were held for you to read.');
    if ($scr['safeguarding']) $notes[] = mam_sg_help_text(true);
    elseif ($status === 'held') $notes[] = $holdReason === 'review'
        ? (($s['visibility'] ?? '') === 'academy' ? 'Somebody from the academy will check it before everybody sees it.' : 'A teacher will check it before the class sees it.')
        : 'It is waiting for a teacher. ' . $holdReason;
    if ($kind === 'notice' && $status === 'visible') mam_space_notify_class($s, 'Notice in ' . $s['title'], mb_substr($body, 0, 140), $uid);
    if ($kind === 'submission') mam_space_notify_teachers($s, 'Work handed in: ' . ($task['title'] ?? ''), (string) ($user['name'] ?? 'A student'), $id);
    mam_audit('space_post', 'space_post', $id, ['space' => (int) $s['id'], 'kind' => $kind, 'status' => $status, 'files' => count($files)]);
    return ['id' => $id, 'status' => $status, 'audience' => $audience, 'note' => implode(' ', $notes)];
}

/**
 * The files a post carries, checked: this person's own, finished, community
 * uploads, not already used in another space, at most MAM_SPACE_ATTACH_MAX.
 * Accepts `media_ids` (a list) and the older single `media_id`.
 */
function mam_space_post_files(array $s, int $uid, array $in): array {
    $ids = array_map('intval', (array) ($in['media_ids'] ?? []));
    if (!empty($in['media_id'])) array_unshift($ids, (int) $in['media_id']);
    $ids = array_values(array_unique(array_filter($ids, static fn($i) => $i > 0)));
    if (count($ids) > MAM_SPACE_ATTACH_MAX) throw new InvalidArgumentException('A post can carry up to ' . MAM_SPACE_ATTACH_MAX . ' files.');
    $out = [];
    foreach ($ids as $mid) {
        $m = mam_db_row("SELECT * FROM media_objects WHERE id = ? AND owner_id = ? AND status = 'uploaded' AND purpose = 'community'", [$mid, $uid]);
        if (!$m) throw new InvalidArgumentException('That file has not finished uploading.');
        if ($m['scope_type'] && !($m['scope_type'] === 'space' && (int) $m['scope_id'] === (int) $s['id'])) throw new InvalidArgumentException('That file is already used somewhere else.');
        $out[] = $m;
    }
    return $out;
}

/** Every file on a post, in order (the first is also `space_posts.media_id`, for older readers). */
function mam_space_post_media_ids(int $postId): array {
    $ids = array_map('intval', array_column(mam_db_all("SELECT media_id FROM space_post_media WHERE post_id = ? ORDER BY position, media_id", [$postId]), 'media_id'));
    if (!$ids) {
        $p = mam_db_row("SELECT media_id FROM space_posts WHERE id = ?", [$postId]);
        if ($p && $p['media_id']) $ids = [(int) $p['media_id']];
    }
    return $ids;
}

/**
 * An author changes their own words. They are screened again exactly as new
 * words are: harm holds the item and opens a concern; anything else that
 * would hold a new post holds this one. Marked work is on the record, and a
 * removed post stays removed.
 */
function mam_space_post_edit(int $postId, array $user, string $body): array {
    $p = mam_db_row("SELECT * FROM space_posts WHERE id = ?", [$postId]);
    $s = $p ? mam_space_get((int) $p['space_id']) : null;
    if (!$p || !$s) throw new RuntimeException('not_found');
    $uid = (int) $user['id'];
    if ((int) $p['author_id'] !== $uid || !mam_space_role($s, $user)) throw new RuntimeException('forbidden');
    if ($p['status'] === 'removed') throw new InvalidArgumentException('That was taken down.');
    if ($p['reviewed_at'] !== null) throw new InvalidArgumentException('Marked work stays as it was marked.');
    if ($s['status'] !== 'open') throw new InvalidArgumentException('This space is archived.');
    $body = trim($body);
    if (mb_strlen($body) > MAM_SPACE_BODY_MAX) throw new InvalidArgumentException('Keep a post under ' . MAM_SPACE_BODY_MAX . ' characters.');
    if ($body === '' && !mam_space_post_media_ids($postId)) throw new InvalidArgumentException('Write something, or delete the post instead.');
    $scr = mam_space_screen($body);
    $upd = ['body' => $body !== '' ? $body : null, 'edited_at' => gmdate('Y-m-d H:i:s')];
    if ($scr['hold'] !== null) { $upd['status'] = 'held'; $upd['hold_reason'] = $scr['hold']; }
    mam_db_update('space_posts', $upd, ['id' => $postId]);
    if ($scr['safeguarding']) mam_sg_auto($uid, 'post', $postId, 'wellbeing', 'Words in an edited class post were held for you to read.');
    mam_audit('space_post_edited', 'space_post', $postId, ['held' => $scr['hold'] !== null]);
    $status = $upd['status'] ?? (string) $p['status'];
    return ['id' => $postId, 'status' => $status,
            'note' => $scr['safeguarding'] ? mam_sg_help_text(true) : ($scr['hold'] !== null ? 'It is waiting for a teacher. ' . $scr['hold'] : 'Saved.')];
}

/** Pin or unpin a post. Staff only, a visible post only, and only a few at once — a wall of pins is no pin at all. */
function mam_space_pin(int $postId, array $user, bool $on): void {
    $p = mam_db_row("SELECT * FROM space_posts WHERE id = ?", [$postId]);
    $s = $p ? mam_space_get((int) $p['space_id']) : null;
    if (!$p || !$s) throw new RuntimeException('not_found');
    if (!mam_space_is_staff(mam_space_role($s, $user))) throw new RuntimeException('forbidden');
    if ($on) {
        if ($p['status'] !== 'visible' || $p['audience'] !== 'class') throw new InvalidArgumentException('Only a post everybody can see can be pinned.');
        $n = (int) (mam_db_row("SELECT COUNT(*) AS n FROM space_posts WHERE space_id = ? AND pinned_at IS NOT NULL AND id <> ?", [(int) $s['id'], $postId])['n'] ?? 0);
        if ($n >= MAM_SPACE_PINS_MAX) throw new InvalidArgumentException('Unpin one first — a space keeps at most ' . MAM_SPACE_PINS_MAX . ' pinned.');
        mam_db_update('space_posts', ['pinned_at' => gmdate('Y-m-d H:i:s'), 'pinned_by' => (int) $user['id']], ['id' => $postId]);
    } else {
        mam_db_update('space_posts', ['pinned_at' => null, 'pinned_by' => null], ['id' => $postId]);
    }
    mam_audit($on ? 'space_post_pinned' : 'space_post_unpinned', 'space_post', $postId, ['by' => (int) $user['id']]);
}

/* ─── @mentions ─────────────────────────────────────────────────────────── */

/**
 * Record who a post or comment names, and tell them — but only people in the
 * space (a mention is not a way to reach somebody outside it), never the
 * author, and only once the words are visible: a held item tells nobody until
 * it is approved (mam_space_mentions_tell, from mam_space_moderate).
 */
function mam_space_mentions_record(array $s, array $author, int $postId, ?int $commentId, array $ids, bool $tellNow): int {
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids), static fn($i) => $i > 0))), 0, MAM_SPACE_MENTIONS_MAX);
    if (!$ids) return 0;
    $in = array_flip(array_map(static fn($m) => (int) $m['id'], mam_space_members($s)));
    $n = 0;
    foreach ($ids as $uid) {
        if ($uid === (int) $author['id'] || !isset($in[$uid])) continue;
        mam_db_insert('space_mentions', ['user_id' => $uid, 'by_id' => (int) $author['id'], 'post_id' => $postId, 'comment_id' => $commentId,
            'created_at' => gmdate('Y-m-d H:i:s')]);
        $n++;
    }
    if ($n && $tellNow) mam_space_mentions_tell($postId, $commentId);
    return $n;
}

/** Tell everybody named in this post (or comment) who has not been told yet. */
function mam_space_mentions_tell(int $postId, ?int $commentId): void {
    $rows = mam_db_all("SELECT m.id, m.user_id, u.name AS by_name, s.title FROM space_mentions m
                          JOIN space_posts p ON p.id = m.post_id JOIN class_spaces s ON s.id = p.space_id
                          LEFT JOIN users u ON u.id = m.by_id
                         WHERE m.post_id = ? AND " . ($commentId ? 'm.comment_id = ?' : 'm.comment_id IS NULL') . " AND m.told_at IS NULL",
        $commentId ? [$postId, $commentId] : [$postId]);
    foreach ($rows as $r) {
        try { mam_notify((int) $r['user_id'], 'space', ($r['by_name'] ?: 'Somebody') . ' mentioned you in ' . $r['title'], 'Open the space to read it.', null); } catch (Throwable $e) {}
        mam_db_update('space_mentions', ['told_at' => gmdate('Y-m-d H:i:s')], ['id' => (int) $r['id']]);
    }
}

/** Does this student need media consent they do not have? Adults (age known) do not. */
function mam_space_needs_media_consent(int $uid): bool {
    $minor = function_exists('mam_vetting_student_is_minor') ? mam_vetting_student_is_minor($uid) : null;
    if ($minor === false) return false;
    return !(function_exists('mam_consent_allows') && mam_consent_allows($uid, 'media'));
}

/**
 * Can this viewer see this post at all? Visible class posts: anybody in the
 * space. Teacher-only posts and held or removed posts: the author, the
 * space's staff, and a guardian of the author.
 */
function mam_space_post_visible(array $p, string $role, int $uid, array $kids): bool {
    if (mam_space_is_staff($role)) return true;
    $author = (int) ($p['author_id'] ?? 0);
    $own = $author === $uid || in_array($author, $kids, true);
    if ($p['status'] !== 'visible') return $own && $p['status'] === 'held';
    if ($p['audience'] === 'teacher') return $own;
    return true;
}

/**
 * The feed: newest first, paged by id. Marks travel only to those who may see
 * them; a classmate sees "reviewed" and nothing more.
 */
function mam_space_feed(array $s, array $user, int $before = 0, int $limit = 20, int $taskId = 0): array {
    $role = mam_space_role($s, $user);
    if (!$role) throw new RuntimeException('forbidden');
    $uid = (int) $user['id'];
    $kids = $role === 'guardian' ? mam_space_guardian_children($s, $uid) : [];
    $limit = max(1, min(50, $limit));
    $where = 'p.space_id = ?'; $args = [(int) $s['id']];
    if ($before > 0) { $where .= ' AND p.id < ?'; $args[] = $before; }
    if ($taskId > 0) { $where .= ' AND p.task_id = ?'; $args[] = $taskId; }
    if (!mam_space_is_staff($role)) $where .= " AND p.status <> 'removed'";
    // Pinned posts lead the first page of the whole feed and are not repeated below it.
    $pinned = [];
    if ($taskId <= 0) {
        if ($before <= 0) {
            foreach (mam_db_all("SELECT p.*, u.name AS author_name, u.role AS author_role, t.title AS task_title
                                   FROM space_posts p LEFT JOIN users u ON u.id = p.author_id LEFT JOIN space_tasks t ON t.id = p.task_id
                                  WHERE p.space_id = ? AND p.pinned_at IS NOT NULL AND p.status = 'visible' ORDER BY p.pinned_at DESC LIMIT " . MAM_SPACE_PINS_MAX,
                                 [(int) $s['id']]) as $p) {
                if (mam_space_post_visible($p, $role, $uid, $kids)) $pinned[] = mam_space_post_view($p, $role, $uid, $kids);
            }
        }
        $where .= " AND (p.pinned_at IS NULL OR p.status <> 'visible')";
    }
    $rows = mam_db_all("SELECT p.*, u.name AS author_name, u.role AS author_role, t.title AS task_title
                          FROM space_posts p LEFT JOIN users u ON u.id = p.author_id LEFT JOIN space_tasks t ON t.id = p.task_id
                         WHERE $where ORDER BY p.id DESC LIMIT " . ($limit * 3), $args);
    $out = [];
    foreach ($rows as $p) {
        if (!mam_space_post_visible($p, $role, $uid, $kids)) continue;
        $out[] = mam_space_post_view($p, $role, $uid, $kids);
        if (count($out) >= $limit) break;
    }
    return ['posts' => array_merge($pinned, $out), 'more' => count($rows) >= $limit * 3 || count($out) >= $limit,
            'next' => $out ? (int) end($out)['id'] : 0];
}

/**
 * The community home: the newest posts across every open space this person
 * is in, each with the space it came from. Every post passes the same
 * visibility check its own space's feed applies, with that space's role.
 */
function mam_space_home(array $user, int $before = 0, int $limit = 20): array {
    $uid = (int) $user['id'];
    $limit = max(1, min(50, $limit));
    $ctx = [];
    foreach (mam_space_list_for($user) as $sum) {
        if ($sum['status'] !== 'open') continue;
        $s = mam_space_get((int) $sum['id']);
        $ctx[(int) $sum['id']] = ['s' => $s, 'role' => $sum['role'], 'title' => $sum['title'], 'visibility' => $sum['visibility'],
            'kids' => $sum['role'] === 'guardian' ? mam_space_guardian_children($s, $uid) : []];
    }
    if (!$ctx) return ['posts' => [], 'more' => false, 'next' => 0];
    $ids = array_keys($ctx);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $args = $ids; $extra = '';
    if ($before > 0) { $extra = ' AND p.id < ?'; $args[] = $before; }
    $rows = mam_db_all("SELECT p.*, u.name AS author_name, u.role AS author_role, t.title AS task_title
                          FROM space_posts p LEFT JOIN users u ON u.id = p.author_id LEFT JOIN space_tasks t ON t.id = p.task_id
                         WHERE p.space_id IN ($in) AND p.status <> 'removed'$extra ORDER BY p.id DESC LIMIT " . ($limit * 3), $args);
    $out = [];
    foreach ($rows as $p) {
        $c = $ctx[(int) $p['space_id']];
        if (!mam_space_post_visible($p, $c['role'], $uid, $c['kids'])) continue;
        $v = mam_space_post_view($p, $c['role'], $uid, $c['kids']);
        $v['space'] = ['id' => (int) $p['space_id'], 'title' => $c['title'], 'visibility' => $c['visibility'], 'role' => $c['role']];
        $out[] = $v;
        if (count($out) >= $limit) break;
    }
    return ['posts' => $out, 'more' => count($rows) >= $limit * 3 || count($out) >= $limit, 'next' => $out ? (int) end($out)['id'] : 0];
}

function mam_space_post_view(array $p, string $role, int $uid, array $kids): array {
    $pid = (int) $p['id'];
    $author = (int) ($p['author_id'] ?? 0);
    $mayMark = mam_space_is_staff($role) || $author === $uid || in_array($author, $kids, true);
    $files = [];
    foreach (mam_space_post_media_ids($pid) as $mid) {
        $v = mam_media_public_view(mam_db_row("SELECT * FROM media_objects WHERE id = ?", [$mid]));
        if ($v) $files[] = $v;
    }
    $media = $files[0] ?? null;
    $reactions = [];
    foreach (mam_db_all("SELECT kind, COUNT(*) AS n, SUM(CASE WHEN user_id = ? THEN 1 ELSE 0 END) AS mine FROM space_reactions WHERE post_id = ? GROUP BY kind", [$uid, $pid]) as $r) {
        $reactions[(string) $r['kind']] = ['n' => (int) $r['n'], 'mine' => (int) $r['mine'] > 0];
    }
    $comments = [];
    foreach (mam_db_all("SELECT c.*, u.name AS author_name, u.role AS author_role FROM space_comments c LEFT JOIN users u ON u.id = c.author_id
                          WHERE c.post_id = ? ORDER BY c.id", [$pid]) as $c) {
        $ownC = (int) $c['author_id'] === $uid;
        if ($c['status'] === 'removed' && !mam_space_is_staff($role)) continue;
        if ($c['status'] === 'held' && !mam_space_is_staff($role) && !$ownC) continue;
        $comments[] = ['id' => (int) $c['id'], 'body' => (string) $c['body'], 'at_sec' => $c['at_sec'] !== null ? (float) $c['at_sec'] : null,
            'author' => (string) ($c['author_name'] ?? 'Somebody'), 'author_is_staff' => in_array($c['author_role'], ['instructor', 'admin'], true),
            'author_is_family' => $c['author_role'] === 'parent',
            'mine' => $ownC, 'status' => (string) $c['status'], 'hold_reason' => mam_space_is_staff($role) || $ownC ? $c['hold_reason'] : null,
            'parent_id' => !empty($c['parent_id']) ? (int) $c['parent_id'] : null, 'edited_at' => $c['edited_at'] ?? null,
            'created_at' => (string) $c['created_at']];
    }
    return ['id' => $pid, 'kind' => (string) $p['kind'], 'body' => (string) ($p['body'] ?? ''),
        'author' => (string) ($p['author_name'] ?? 'Somebody'), 'author_id' => $author,
        'author_is_staff' => in_array($p['author_role'] ?? '', ['instructor', 'admin'], true),
        'mine' => $author === $uid, 'task_id' => $p['task_id'] ? (int) $p['task_id'] : null, 'task_title' => $p['task_title'],
        'audience' => (string) $p['audience'], 'status' => (string) $p['status'],
        'hold_reason' => $p['status'] !== 'visible' && $mayMark ? (string) ($p['hold_reason'] ?? '') : null,
        'media' => $media, 'attachments' => $files, 'reactions' => $reactions, 'comments' => $comments,
        'pinned' => !empty($p['pinned_at']) && $p['status'] === 'visible',
        'can_edit' => $author === $uid && $p['status'] !== 'removed' && $p['reviewed_at'] === null && $role !== 'guardian',
        'reviewed' => $p['reviewed_at'] !== null,
        'score' => $mayMark && $p['score'] !== null ? (int) $p['score'] : null,
        'max_score' => $mayMark && $p['max_score'] !== null ? (int) $p['max_score'] : null,
        'feedback' => $mayMark ? $p['feedback'] : null,
        // The spoken reply travels exactly where the written one does.
        'feedback_voice' => $mayMark && !empty($p['feedback_media_id'])
            ? mam_media_public_view(mam_db_row("SELECT * FROM media_objects WHERE id = ?", [(int) $p['feedback_media_id']])) : null,
        'created_at' => (string) $p['created_at'], 'edited_at' => $p['edited_at']];
}

/** Read one post (the media proxy uses it to decide who may play a file). */
function mam_space_post_can_view_media(int $mediaId, array $user): bool {
    $p = mam_db_row("SELECT p.* FROM space_post_media pm JOIN space_posts p ON p.id = pm.post_id WHERE pm.media_id = ? ORDER BY p.id DESC", [$mediaId])
      ?: mam_db_row("SELECT * FROM space_posts WHERE media_id = ? ORDER BY id DESC", [$mediaId]);
    if (!$p) {
        // A teacher's spoken reply is heard by whoever may read the mark: staff, the author, their guardians.
        $p = mam_db_row("SELECT * FROM space_posts WHERE feedback_media_id = ? ORDER BY id DESC", [$mediaId]);
        if (!$p) return false;
        $s = mam_space_get((int) $p['space_id']);
        $role = $s ? mam_space_role($s, $user) : null;
        if (!$role) return false;
        if (mam_space_is_staff($role)) return true;
        $kids = $role === 'guardian' ? mam_space_guardian_children($s, (int) $user['id']) : [];
        $author = (int) $p['author_id'];
        return $author === (int) $user['id'] || in_array($author, $kids, true);
    }
    $s = mam_space_get((int) $p['space_id']);
    $role = $s ? mam_space_role($s, $user) : null;
    if (!$role) return false;
    $kids = $role === 'guardian' ? mam_space_guardian_children($s, (int) $user['id']) : [];
    return mam_space_post_visible($p, $role, (int) $user['id'], $kids);
}

/** An author may delete their own post; staff may remove anybody's (it stays, hidden, for the record). */
function mam_space_post_remove(int $postId, array $user, string $note = ''): void {
    $p = mam_db_row("SELECT * FROM space_posts WHERE id = ?", [$postId]);
    $s = $p ? mam_space_get((int) $p['space_id']) : null;
    if (!$p || !$s) throw new RuntimeException('not_found');
    $role = mam_space_role($s, $user);
    $own = (int) $p['author_id'] === (int) $user['id'];
    if (!$own && !mam_space_is_staff($role)) throw new RuntimeException('forbidden');
    if ($own && $p['reviewed_at'] !== null && !mam_space_is_staff($role)) throw new InvalidArgumentException('Marked work stays on the record. Ask your teacher if it needs taking down.');
    mam_db_update('space_posts', ['status' => 'removed', 'hold_reason' => $own ? 'Deleted by its author.' : (mb_substr(trim($note), 0, 200) ?: 'Removed by a teacher.')], ['id' => $postId]);
    mam_audit('space_post_removed', 'space_post', $postId, ['by' => (int) $user['id'], 'own' => $own]);
}

/* ─── Comments, reactions, reports ──────────────────────────────────────── */

function mam_space_comment(int $postId, array $user, string $body, ?float $atSec = null, int $parentId = 0, array $mentions = []): array {
    $p = mam_db_row("SELECT * FROM space_posts WHERE id = ?", [$postId]);
    $s = $p ? mam_space_get((int) $p['space_id']) : null;
    if (!$p || !$s) throw new RuntimeException('not_found');
    $role = mam_space_role($s, $user);
    if (!$role || $role === 'guardian') throw new RuntimeException('forbidden');
    $uid = (int) $user['id'];
    if (!mam_space_post_visible($p, $role, $uid, [])) throw new RuntimeException('not_found');
    if ($s['status'] !== 'open') throw new InvalidArgumentException('This space is archived.');
    $staff = mam_space_is_staff($role);
    if (!$staff && (int) $s['students_comment'] !== 1) throw new InvalidArgumentException('Comments in this space are for teachers.');
    if (!$staff && $p['status'] !== 'visible') throw new InvalidArgumentException('You can comment once a teacher has checked it.');
    $body = trim($body);
    if ($body === '') throw new InvalidArgumentException('Write a comment.');
    if (mb_strlen($body) > MAM_SPACE_COMMENT_MAX) throw new InvalidArgumentException('Keep a comment under ' . MAM_SPACE_COMMENT_MAX . ' characters.');
    // One level of replies: a reply to a reply hangs under the comment it answers.
    $parent = null;
    if ($parentId > 0) {
        $parent = mam_db_row("SELECT * FROM space_comments WHERE id = ? AND post_id = ?", [$parentId, $postId]);
        if (!$parent || $parent['status'] !== 'visible') throw new InvalidArgumentException('That comment cannot be replied to.');
        if (!empty($parent['parent_id'])) $parent = mam_db_row("SELECT * FROM space_comments WHERE id = ?", [(int) $parent['parent_id']]) ?: $parent;
    }
    $scr = mam_space_screen($body);
    $status = $scr['hold'] !== null ? 'held' : 'visible';
    $id = (int) mam_db_insert('space_comments', ['post_id' => $postId, 'author_id' => $uid, 'body' => $body,
        'at_sec' => $atSec !== null && $atSec >= 0 ? round($atSec, 2) : null, 'status' => $status, 'hold_reason' => $scr['hold'],
        'parent_id' => $parent ? (int) $parent['id'] : null, 'created_at' => gmdate('Y-m-d H:i:s')]);
    if ($scr['safeguarding']) mam_sg_auto($uid, 'comment', $id, 'wellbeing', 'Words in a class comment were held for you to read.');
    $who = $staff ? 'Your teacher' : (($s['visibility'] ?? '') === 'academy' ? 'Somebody' : 'A classmate');
    if ($status === 'visible' && (int) $p['author_id'] !== $uid && $p['author_id']) {
        try { mam_notify((int) $p['author_id'], 'space', $who . ' commented on your post', mb_substr($body, 0, 140), null); } catch (Throwable $e) {}
    }
    if ($status === 'visible' && $parent && (int) $parent['author_id'] !== $uid && (int) $parent['author_id'] !== (int) $p['author_id'] && $parent['author_id']) {
        try { mam_notify((int) $parent['author_id'], 'space', $who . ' replied to you', mb_substr($body, 0, 140), null); } catch (Throwable $e) {}
    }
    mam_space_mentions_record($s, $user, $postId, $id, $mentions, $status === 'visible' && $p['audience'] === 'class');
    return ['id' => $id, 'status' => $status, 'note' => $scr['safeguarding'] ? mam_sg_help_text(true) : ($status === 'held' ? 'It is waiting for a teacher. ' . $scr['hold'] : '')];
}

/**
 * A family writes on their own child's handed-in work. ALWAYS held: a teacher
 * reads it before anybody else — the child, classmates, other families — does.
 * A family sees the work; they did not join the class, and words from home
 * about one child are the teacher's to pass on. Screened like any other words;
 * harm goes to the officer. Only on a SUBMISSION by a child this guardian
 * follows, under the class_space grant.
 */
function mam_space_family_comment(int $postId, array $user, string $body): array {
    $p = mam_db_row("SELECT * FROM space_posts WHERE id = ?", [$postId]);
    $s = $p ? mam_space_get((int) $p['space_id']) : null;
    if (!$p || !$s) throw new RuntimeException('not_found');
    if (mam_space_role($s, $user) !== 'guardian') throw new RuntimeException('forbidden');
    $uid = (int) $user['id'];
    $kids = mam_space_guardian_children($s, $uid);
    if (!in_array((int) $p['author_id'], $kids, true)) throw new RuntimeException('not_found');
    if ($p['kind'] !== 'submission' || $p['status'] === 'removed') throw new InvalidArgumentException('Families comment on their own child\'s handed-in work.');
    $body = trim($body);
    if ($body === '') throw new InvalidArgumentException('Write a comment.');
    if (mb_strlen($body) > MAM_SPACE_COMMENT_MAX) throw new InvalidArgumentException('Keep a comment under ' . MAM_SPACE_COMMENT_MAX . ' characters.');
    $scr = mam_space_screen($body);
    $reason = $scr['hold'] ?? 'From a family. The teacher reads it first.';
    $id = (int) mam_db_insert('space_comments', ['post_id' => $postId, 'author_id' => $uid, 'body' => $body,
        'status' => 'held', 'hold_reason' => mb_substr($reason, 0, 200), 'created_at' => gmdate('Y-m-d H:i:s')]);
    if ($scr['safeguarding']) mam_sg_auto($uid, 'comment', $id, 'wellbeing', 'Words in a family comment were held for you to read.');
    mam_space_notify_teachers($s, 'A family commented on handed-in work', mb_substr($body, 0, 140), $postId);
    mam_audit('space_family_comment', 'space_comment', $id, ['post' => $postId, 'space' => (int) $s['id']]);
    return ['id' => $id, 'status' => 'held',
        'note' => $scr['safeguarding'] ? mam_sg_help_text(true) : 'Sent to the teacher. They read it before anyone else sees it.'];
}

function mam_space_react(int $postId, array $user, string $kind, bool $on): void {
    if (!in_array($kind, MAM_SPACE_REACTIONS, true)) throw new InvalidArgumentException('Unknown reaction.');
    $p = mam_db_row("SELECT * FROM space_posts WHERE id = ?", [$postId]);
    $s = $p ? mam_space_get((int) $p['space_id']) : null;
    if (!$p || !$s) throw new RuntimeException('not_found');
    $role = mam_space_role($s, $user);
    if (!$role || $role === 'guardian' || !mam_space_post_visible($p, $role, (int) $user['id'], []) || $p['status'] !== 'visible') throw new RuntimeException('forbidden');
    if ($on) {
        if (!mam_db_row("SELECT 1 FROM space_reactions WHERE post_id = ? AND user_id = ? AND kind = ?", [$postId, (int) $user['id'], $kind])) {
            mam_db_insert('space_reactions', ['post_id' => $postId, 'user_id' => (int) $user['id'], 'kind' => $kind, 'created_at' => gmdate('Y-m-d H:i:s')]);
        }
    } else {
        mam_db()->prepare("DELETE FROM space_reactions WHERE post_id = ? AND user_id = ? AND kind = ?")->execute([$postId, (int) $user['id'], $kind]);
    }
}

/**
 * Report a post or comment. "unsafe" holds it at once and opens a
 * safeguarding concern; otherwise three different people reporting the same
 * thing hold it. A guardian may report too — they can see the feed.
 */
function mam_space_report(array $user, string $type, int $id, string $reason, string $note = ''): array {
    if (!in_array($reason, ['unkind', 'unsafe', 'private_info', 'spam', 'other'], true)) $reason = 'other';
    $table = $type === 'comment' ? 'space_comments' : 'space_posts';
    $row = mam_db_row("SELECT * FROM $table WHERE id = ?", [$id]);
    if (!$row) throw new RuntimeException('not_found');
    $p = $type === 'comment' ? mam_db_row("SELECT * FROM space_posts WHERE id = ?", [(int) $row['post_id']]) : $row;
    $s = $p ? mam_space_get((int) $p['space_id']) : null;
    $role = $s ? mam_space_role($s, $user) : null;
    if (!$role) throw new RuntimeException('not_found');
    $col = $type === 'comment' ? 'comment_id' : 'post_id';
    if (mam_db_row("SELECT 1 FROM space_reports WHERE $col = ? AND reporter_id = ? AND status = 'open'", [$id, (int) $user['id']])) {
        return ['held' => $row['status'] === 'held', 'note' => 'You have already reported this. A teacher will look.'];
    }
    mam_db_insert('space_reports', [$col => $id, 'reporter_id' => (int) $user['id'], 'reason' => $reason,
        'note' => mb_substr(trim($note), 0, 1000) ?: null, 'status' => 'open', 'created_at' => gmdate('Y-m-d H:i:s')]);
    $count = (int) (mam_db_row("SELECT COUNT(DISTINCT reporter_id) AS n FROM space_reports WHERE $col = ? AND status = 'open'", [$id])['n'] ?? 0);
    $hold = $reason === 'unsafe' || $count >= MAM_SPACE_REPORTS_TO_HOLD;
    if ($hold && $row['status'] === 'visible') {
        mam_db_update($table, ['status' => 'held', 'hold_reason' => $reason === 'unsafe' ? 'Reported as unsafe.' : 'Reported by ' . $count . ' people.'], ['id' => $id]);
    }
    if ($reason === 'unsafe') {
        mam_sg_raise((int) $user['id'], ['category' => 'content', 'urgency' => 'urgent', 'about_id' => (int) ($row['author_id'] ?? 0),
            'ref_type' => $type === 'comment' ? 'comment' : 'post', 'ref_id' => $id,
            'body' => 'Reported as unsafe in a class space.' . (trim($note) !== '' ? ' They said: ' . mb_substr(trim($note), 0, 1000) : '')]);
    }
    mam_space_notify_teachers($s, 'Something was reported in ' . $s['title'], 'Open the space to look.', (int) $p['id']);
    mam_audit('space_reported', $type === 'comment' ? 'space_comment' : 'space_post', $id, ['reason' => $reason, 'held' => $hold]);
    return ['held' => $hold, 'note' => $hold ? 'Thank you. It is hidden until a teacher looks at it.' : 'Thank you. A teacher will look at it.'];
}

/* ─── Teachers: decide, mark ─────────────────────────────────────────────── */

/**
 * Approve or remove a held post or comment, or close its reports. A teacher
 * never decides their own held item — an admin does — so the check on adults
 * is not one the adult can wave through.
 */
function mam_space_moderate(array $user, string $type, int $id, string $decision, string $note = ''): void {
    if (!in_array($decision, ['approve', 'remove'], true)) throw new InvalidArgumentException('Approve or remove.');
    $table = $type === 'comment' ? 'space_comments' : 'space_posts';
    $row = mam_db_row("SELECT * FROM $table WHERE id = ?", [$id]);
    if (!$row) throw new RuntimeException('not_found');
    $p = $type === 'comment' ? mam_db_row("SELECT * FROM space_posts WHERE id = ?", [(int) $row['post_id']]) : $row;
    $s = mam_space_get((int) $p['space_id']);
    $role = mam_space_role($s, $user);
    if (!mam_space_is_staff($role)) throw new RuntimeException('forbidden');
    if ($role !== 'admin' && (int) $row['author_id'] === (int) $user['id']) throw new InvalidArgumentException('An admin decides your own held posts.');
    if ($decision === 'approve' && $row['status'] === 'held' && mam_db_row("SELECT 1 FROM safeguarding_concerns WHERE ref_type = ? AND ref_id = ? AND status <> 'closed'", [$type === 'comment' ? 'comment' : 'post', $id]) && $role !== 'admin' && !mam_sg_can_manage($user)) {
        throw new InvalidArgumentException('The safeguarding officer is looking at this one. They will decide.');
    }
    $new = $decision === 'approve' ? 'visible' : 'removed';
    mam_db_update($table, ['status' => $new, 'hold_reason' => $decision === 'remove' ? (mb_substr(trim($note), 0, 200) ?: 'Removed by a teacher.') : null], ['id' => $id]);
    $col = $type === 'comment' ? 'comment_id' : 'post_id';
    mam_db()->prepare("UPDATE space_reports SET status = 'closed', outcome = ?, handled_by = ?, handled_at = ? WHERE $col = ? AND status = 'open'")
        ->execute([$decision === 'approve' ? 'kept' : 'removed', (int) $user['id'], gmdate('Y-m-d H:i:s'), $id]);
    if ($row['author_id'] && (int) $row['author_id'] !== (int) $user['id']) {
        try { mam_notify((int) $row['author_id'], 'space', $decision === 'approve' ? 'Your post is up' : 'Your post was taken down',
            $decision === 'approve' ? 'Your class can see it now.' : (trim($note) !== '' ? mb_substr(trim($note), 0, 200) : 'Ask your teacher why.'), null); } catch (Throwable $e) {}
    }
    if ($decision === 'approve' && $p['audience'] === 'class' && ($type === 'comment' || $p['status'] === 'held' || $row['status'] === 'held')) {
        mam_space_mentions_tell((int) $p['id'], $type === 'comment' ? $id : null);
    }
    mam_audit('space_moderated', $type === 'comment' ? 'space_comment' : 'space_post', $id, ['decision' => $decision, 'by' => (int) $user['id']]);
}

/** An author edits their own comment; the words are screened again. */
function mam_space_comment_edit(int $commentId, array $user, string $body): array {
    $c = mam_db_row("SELECT * FROM space_comments WHERE id = ?", [$commentId]);
    $p = $c ? mam_db_row("SELECT * FROM space_posts WHERE id = ?", [(int) $c['post_id']]) : null;
    $s = $p ? mam_space_get((int) $p['space_id']) : null;
    if (!$c || !$s) throw new RuntimeException('not_found');
    $uid = (int) $user['id'];
    if ((int) $c['author_id'] !== $uid || !mam_space_role($s, $user)) throw new RuntimeException('forbidden');
    if ($c['status'] === 'removed') throw new InvalidArgumentException('That was taken down.');
    if ($s['status'] !== 'open') throw new InvalidArgumentException('This space is archived.');
    $body = trim($body);
    if ($body === '') throw new InvalidArgumentException('Write a comment, or delete it instead.');
    if (mb_strlen($body) > MAM_SPACE_COMMENT_MAX) throw new InvalidArgumentException('Keep a comment under ' . MAM_SPACE_COMMENT_MAX . ' characters.');
    $scr = mam_space_screen($body);
    $upd = ['body' => $body, 'edited_at' => gmdate('Y-m-d H:i:s')];
    if ($scr['hold'] !== null) { $upd['status'] = 'held'; $upd['hold_reason'] = $scr['hold']; }
    // A family's note goes back to the teacher whenever its words change: a note
    // the teacher let through must not become different words nobody read.
    $family = mam_space_role($s, $user) === 'guardian';
    if ($family && $scr['hold'] === null) { $upd['status'] = 'held'; $upd['hold_reason'] = 'From a family. The teacher reads it first.'; }
    mam_db_update('space_comments', $upd, ['id' => $commentId]);
    if ($family) mam_space_notify_teachers($s, 'A family changed a note on handed-in work', mb_substr($body, 0, 140), (int) $p['id']);
    if ($scr['safeguarding']) mam_sg_auto($uid, 'comment', $commentId, 'wellbeing', 'Words in an edited class comment were held for you to read.');
    mam_audit('space_comment_edited', 'space_comment', $commentId, ['held' => $scr['hold'] !== null]);
    return ['id' => $commentId, 'status' => $upd['status'] ?? (string) $c['status'],
            'note' => $scr['safeguarding'] ? mam_sg_help_text(true) : ($scr['hold'] !== null ? 'It is waiting for a teacher. ' . $scr['hold']
                : ($family ? 'Saved. The teacher reads it again before anyone else sees it.' : 'Saved.'))];
}

/** The author deletes their own comment, or staff take one down. It stays, hidden, for the record. */
function mam_space_comment_remove(int $commentId, array $user, string $note = ''): void {
    $c = mam_db_row("SELECT * FROM space_comments WHERE id = ?", [$commentId]);
    $p = $c ? mam_db_row("SELECT * FROM space_posts WHERE id = ?", [(int) $c['post_id']]) : null;
    $s = $p ? mam_space_get((int) $p['space_id']) : null;
    if (!$c || !$s) throw new RuntimeException('not_found');
    $own = (int) $c['author_id'] === (int) $user['id'];
    if (!$own && !mam_space_is_staff(mam_space_role($s, $user))) throw new RuntimeException('forbidden');
    mam_db_update('space_comments', ['status' => 'removed', 'hold_reason' => $own ? 'Deleted by its author.' : (mb_substr(trim($note), 0, 200) ?: 'Removed by a teacher.')], ['id' => $commentId]);
    mam_audit('space_comment_removed', 'space_comment', $commentId, ['by' => (int) $user['id'], 'own' => $own]);
}

/** Mark a submission: a score out of the task's points, and words. Teachers of the space only. */
function mam_space_review(int $postId, array $user, int $score, string $feedback, int $voiceMediaId = 0): void {
    $p = mam_db_row("SELECT * FROM space_posts WHERE id = ?", [$postId]);
    $s = $p ? mam_space_get((int) $p['space_id']) : null;
    if (!$p || !$s) throw new RuntimeException('not_found');
    if (!mam_space_is_staff(mam_space_role($s, $user))) throw new RuntimeException('forbidden');
    if ($p['kind'] !== 'submission') throw new InvalidArgumentException('Only handed-in work is marked.');
    if ($p['status'] === 'removed') throw new InvalidArgumentException('That was taken down.');
    $max = (int) ($p['max_score'] ?: 10);
    if ($score < 0 || $score > $max) throw new InvalidArgumentException('Give a mark from 0 to ' . $max . '.');
    $feedback = trim($feedback);
    if (mb_strlen($feedback) < 3) throw new InvalidArgumentException('Say something about the work — a mark alone teaches nothing.');
    /* A spoken reply (v127): the teacher's OWN finished audio upload, not used
       anywhere else. Written words stay required — a recording is not
       searchable and not every family can play it on the bus. */
    $voice = null;
    if ($voiceMediaId > 0) {
        $voice = mam_db_row("SELECT * FROM media_objects WHERE id = ? AND owner_id = ? AND status = 'uploaded' AND purpose = 'community'",
            [$voiceMediaId, (int) $user['id']]);
        if (!$voice || $voice['kind'] !== 'audio') throw new InvalidArgumentException('That recording has not finished uploading.');
        if ($voice['scope_type'] && !($voice['scope_type'] === 'space' && (int) $voice['scope_id'] === (int) $s['id'])) {
            throw new InvalidArgumentException('That recording is already used somewhere else.');
        }
    }
    $upd = ['score' => $score, 'feedback' => mb_substr($feedback, 0, 3000), 'reviewed_by' => (int) $user['id'],
        'reviewed_at' => gmdate('Y-m-d H:i:s')];
    if ($voice) $upd['feedback_media_id'] = (int) $voice['id'];
    mam_db_update('space_posts', $upd, ['id' => $postId]);
    if ($voice) mam_media_attach((int) $voice['id'], (int) $user['id'], 'space', (int) $s['id']);
    if ($p['author_id']) {
        try { mam_notify((int) $p['author_id'], 'space', 'Your work was marked', $score . ' out of ' . $max . '. Open it to '
            . ($voice ? 'hear and read' : 'read') . ' what your teacher said.', null); } catch (Throwable $e) {}
    }
    mam_audit('space_reviewed', 'space_post', $postId, ['score' => $score, 'max' => $max, 'by' => (int) $user['id'], 'voice' => $voice ? (int) $voice['id'] : null]);
}

/** What a teacher must decide now, across every space they teach (or all, for an admin). */
function mam_space_queue(array $user): array {
    $spaces = array_filter(mam_space_list_for($user), static fn($sp) => mam_space_is_staff($sp['role']));
    $ids = array_column($spaces, 'id');
    if (!$ids) return ['held' => [], 'reports' => [], 'to_mark' => []];
    $in = implode(',', array_fill(0, count($ids), '?'));
    // ⚠️ Every column ALIASED: a UNION's ORDER BY on SQLite must name result columns (CLAUDE.md gotcha #2).
    $held = mam_db_all("SELECT 'post' AS type, p.id AS id, p.space_id AS space_id, s.title AS space_title, p.body AS body, p.hold_reason AS hold_reason,
                               p.media_id AS media_id, p.author_id AS author_id, u.name AS author, p.created_at AS created_at
                          FROM space_posts p JOIN class_spaces s ON s.id = p.space_id LEFT JOIN users u ON u.id = p.author_id
                         WHERE p.space_id IN ($in) AND p.status = 'held'
                         UNION ALL
                        SELECT 'comment' AS type, c.id AS id, p.space_id AS space_id, s.title AS space_title, c.body AS body, c.hold_reason AS hold_reason,
                               NULL AS media_id, c.author_id AS author_id, u.name AS author, c.created_at AS created_at
                          FROM space_comments c JOIN space_posts p ON p.id = c.post_id JOIN class_spaces s ON s.id = p.space_id LEFT JOIN users u ON u.id = c.author_id
                         WHERE p.space_id IN ($in) AND c.status = 'held'
                         ORDER BY created_at, id", array_merge($ids, $ids));
    foreach ($held as &$h) {
        $h['media'] = $h['media_id'] ? mam_media_public_view(mam_db_row("SELECT * FROM media_objects WHERE id = ?", [(int) $h['media_id']])) : null;
        $h['own'] = (int) $h['author_id'] === (int) $user['id'];
    }
    $toMark = mam_db_all("SELECT p.id, p.space_id, s.title AS space_title, t.title AS task_title, u.name AS author, p.created_at
                            FROM space_posts p JOIN class_spaces s ON s.id = p.space_id LEFT JOIN space_tasks t ON t.id = p.task_id LEFT JOIN users u ON u.id = p.author_id
                           WHERE p.space_id IN ($in) AND p.kind = 'submission' AND p.status <> 'removed' AND p.reviewed_at IS NULL
                           ORDER BY p.created_at LIMIT 100", $ids);
    // The post is resolved FIRST (a comment's report through its comment). Joining class_spaces on a
    // COALESCE of two LEFT-joined posts returned no rows at all on SQLite — measured, not assumed.
    $reports = mam_db_all("SELECT r.id, r.reason, r.note, r.created_at, r.post_id, r.comment_id, u.name AS reporter,
                                  p.space_id AS space_id, s.title AS space_title,
                                  CASE WHEN r.comment_id IS NOT NULL THEN c.body ELSE p.body END AS body,
                                  CASE WHEN r.comment_id IS NOT NULL THEN c.status ELSE p.status END AS item_status
                             FROM space_reports r
                             LEFT JOIN space_comments c ON c.id = r.comment_id
                             JOIN space_posts p ON p.id = COALESCE(r.post_id, c.post_id)
                             JOIN class_spaces s ON s.id = p.space_id
                             LEFT JOIN users u ON u.id = r.reporter_id
                            WHERE r.status = 'open' AND p.space_id IN ($in)
                            ORDER BY r.id LIMIT 100", $ids);
    return ['held' => $held, 'to_mark' => $toMark, 'reports' => $reports];
}

/* ─── Space marks in the rest of the system (classes audit §3.10) ────────── */

/**
 * Handed-in space work waiting for a mark, from the classes this instructor
 * teaches (mam_teaches, via cohort_staff) — the instructor Marking screen's
 * `spaces` list. Marking from there posts the same `review` action to
 * /api/spaces, so it is the same mam_space_review() and the same record.
 */
function mam_space_marking_queue_for_instructor(int $instructorId, int $limit = 50): array {
    [$teach, $targs] = mam_teaching_cohort_sql('s.cohort_id', $instructorId);
    $rows = mam_db_all(
        "SELECT p.id, p.space_id, s.title AS space_title, t.title AS task_title, u.name AS student_name,
                COALESCE(p.max_score, t.points, 10) AS max_score, p.created_at AS submitted_at
           FROM space_posts p
           JOIN class_spaces s ON s.id = p.space_id
           LEFT JOIN space_tasks t ON t.id = p.task_id
           LEFT JOIN users u ON u.id = p.author_id
          WHERE $teach AND s.status <> 'archived'
            AND p.kind = 'submission' AND p.status <> 'removed' AND p.reviewed_at IS NULL
          ORDER BY p.created_at, p.id LIMIT " . max(1, min(200, $limit)), $targs);
    foreach ($rows as &$r) { $r['id'] = (int) $r['id']; $r['space_id'] = (int) $r['space_id']; $r['max_score'] = (int) $r['max_score']; }
    unset($r);
    return $rows;
}

/**
 * A student's OWN marked space work, newest first: task, mark out of what,
 * what the teacher said, when. Marks are private (rules above), so this takes
 * the student and nobody else's id; a guardian reaches it only through
 * mam_parent_child_detail(), under the 'reports' grant.
 */
function mam_space_marked_work(int $studentId, int $limit = 20): array {
    $rows = mam_db_all(
        "SELECT p.id, s.title AS space_title, COALESCE(t.title, 'Handed-in work') AS task_title,
                p.score, COALESCE(p.max_score, t.points, 10) AS max_score, p.feedback, p.reviewed_at AS marked_at
           FROM space_posts p
           JOIN class_spaces s ON s.id = p.space_id
           LEFT JOIN space_tasks t ON t.id = p.task_id
          WHERE p.author_id = ? AND p.kind = 'submission' AND p.status <> 'removed'
            AND p.reviewed_at IS NOT NULL AND p.score IS NOT NULL
          ORDER BY p.reviewed_at DESC, p.id DESC LIMIT " . max(1, min(100, $limit)), [$studentId]);
    foreach ($rows as &$r) { $r['id'] = (int) $r['id']; $r['score'] = (int) $r['score']; $r['max_score'] = (int) $r['max_score']; }
    unset($r);
    return $rows;
}

/* ─── Telling people ────────────────────────────────────────────────────── */

function mam_space_notify_class(array $s, string $title, ?string $body, int $exceptId): void {
    foreach (mam_space_members($s) as $m) {
        if ($m['id'] === $exceptId) continue;
        try { mam_notify($m['id'], 'space', $title, $body, null); } catch (Throwable $e) {}
    }
}

function mam_space_notify_teachers(array $s, string $title, ?string $body, int $postId): void {
    foreach (mam_space_moderator_ids($s) as $id) {
        try { mam_notify($id, 'space', $title, $body, null); } catch (Throwable $e) {}
    }
}

/* ─── My work ───────────────────────────────────────────────────────────── */

/**
 * A student's own files: everything they have uploaded to share, newest first,
 * with where each one went and what staff said about it — including the
 * comments pinned to a moment in a video. Their own, so marks show.
 */
function mam_space_my_work(array $user, int $limit = 60): array {
    $uid = (int) $user['id'];
    $out = [];
    foreach (mam_db_all("SELECT * FROM media_objects WHERE owner_id = ? AND purpose = 'community' AND status = 'uploaded' ORDER BY id DESC LIMIT " . max(1, min(200, $limit)), [$uid]) as $m) {
        $view = mam_media_public_view($m);
        if (!$view) continue;
        $uses = [];
        $posts = mam_db_all("SELECT DISTINCT p.*, s.title AS space_title, t.title AS task_title FROM space_posts p
                               JOIN class_spaces s ON s.id = p.space_id LEFT JOIN space_tasks t ON t.id = p.task_id
                               LEFT JOIN space_post_media pm ON pm.post_id = p.id
                              WHERE p.author_id = ? AND (pm.media_id = ? OR p.media_id = ?) ORDER BY p.id DESC", [$uid, (int) $m['id'], (int) $m['id']]);
        foreach ($posts as $p) {
            $feedback = [];
            foreach (mam_db_all("SELECT c.body, c.at_sec, c.created_at, u.name FROM space_comments c JOIN users u ON u.id = c.author_id
                                  WHERE c.post_id = ? AND c.status = 'visible'
                                    AND (u.role IN ('instructor','admin') OR EXISTS (SELECT 1 FROM user_roles r WHERE r.user_id = u.id AND r.role IN ('instructor','admin')))
                                  ORDER BY CASE WHEN c.at_sec IS NULL THEN 1 ELSE 0 END, c.at_sec, c.id", [(int) $p['id']]) as $c) {
                $feedback[] = ['body' => (string) $c['body'], 'at_sec' => $c['at_sec'] !== null ? (float) $c['at_sec'] : null,
                               'by' => (string) $c['name'], 'created_at' => (string) $c['created_at']];
            }
            $uses[] = ['post_id' => (int) $p['id'], 'space_id' => (int) $p['space_id'], 'space' => (string) $p['space_title'],
                'kind' => (string) $p['kind'], 'task' => $p['task_title'], 'status' => (string) $p['status'],
                'reviewed' => $p['reviewed_at'] !== null, 'score' => $p['score'] !== null ? (int) $p['score'] : null,
                'max' => $p['max_score'] !== null ? (int) $p['max_score'] : null, 'mark_note' => $p['feedback'], 'feedback' => $feedback];
        }
        $out[] = $view + ['name' => (string) ($m['original_name'] ?? ''), 'created_at' => (string) $m['created_at'],
            'uses' => $uses, 'can_delete' => !$m['scope_type']];
    }
    return $out;
}

/** Delete a file from My work. Only one nobody has been shown yet — a file on a post is on the record. */
function mam_space_work_delete(array $user, int $mediaId): void {
    $m = mam_db_row("SELECT * FROM media_objects WHERE id = ? AND owner_id = ? AND purpose = 'community'", [$mediaId, (int) $user['id']]);
    if (!$m || $m['status'] === 'deleted') throw new RuntimeException('not_found');
    if ($m['scope_type']) throw new InvalidArgumentException('That file is on a post. Delete the post, or ask your teacher.');
    if (!mam_media_delete($mediaId)) throw new RuntimeException('failed');
    mam_audit('media_deleted_by_owner', 'media_object', $mediaId, []);
}
