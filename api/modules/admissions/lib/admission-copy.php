<?php
/**
 * The admissions COPY and its review queue (restructure §5, schema v115).
 * ─────────────────────────────────────────────────────────────
 * docs/live-data-migration-plan.md, "Admissions": expand, copy, switch — the
 * same pattern as the identity copy (identity-copy.php), on purpose.
 *
 *   mam_adm_copy(['mode' => 'report'|'apply'])
 *     Fills admission_applications / application_choices / admission_decisions /
 *     admission_events from applications, summer_applications,
 *     scholarship_applications and instructor_applications. Rerunnable and
 *     idempotent: a second apply changes nothing. `report` runs the very same
 *     code inside a transaction and ROLLS IT BACK, so its counts are what
 *     `apply` would do and nothing is written but the run row.
 *
 *   What it will not decide, it QUEUES (admission_review) with the evidence:
 *     unknown_status       an old status no machine knows — the row is not
 *                          copied until a person says what it is
 *     no_applicant         a year-round application with no applicant record
 *     possible_duplicate   two open applications by the same PERSON (or, before
 *                          the identity copy reaches them, the same name, birth
 *                          date and address) — never merged, never closed by code
 *
 * Nothing is deleted, merged or emailed by the copy. The old status columns are
 * not written by it at all: it only reads them.
 */
declare(strict_types=1);

const MAM_ADM_REVIEW_REASONS = [
    'unknown_status' => ['label' => 'Old status nobody mapped', 'ask' => 'This row was not copied. Correct its status on the old screen, then run the copy again; or dismiss it with a note.', 'decisions' => ['dismiss']],
    'no_applicant' => ['label' => 'Application with no applicant record', 'ask' => 'The application names nobody. Dismiss it with a note once you know what it was.', 'decisions' => ['dismiss']],
    'possible_duplicate' => ['label' => 'Possible duplicate application', 'ask' => 'Is this the same learner applying twice? Close the later one as a duplicate, or say they are different applications.', 'decisions' => ['close_duplicate', 'not_duplicate']],
];

/** Settings mode for the job runner's copy step: off | report | apply. Ships `report`. */
function mam_adm_copy_mode(): string {
    $m = strtolower(trim((string) mam_setting_or_default('admission_copy_mode', 'report')));
    return in_array($m, ['off', 'report', 'apply'], true) ? $m : 'report';
}

/** Row counts the copy reports on, before and after. */
function mam_adm_copy_tallies(): array {
    $n = static fn(string $sql) => (int) (mam_db_row($sql)['n'] ?? 0);
    $t = [
        'applications' => $n('SELECT COUNT(*) AS n FROM admission_applications'),
        'choices' => $n('SELECT COUNT(*) AS n FROM application_choices'),
        'decisions' => $n('SELECT COUNT(*) AS n FROM admission_decisions'),
        'events' => $n('SELECT COUNT(*) AS n FROM admission_events'),
        'with_person' => $n('SELECT COUNT(*) AS n FROM admission_applications WHERE applicant_person_id IS NOT NULL'),
        'review_open' => $n("SELECT COUNT(*) AS n FROM admission_review WHERE status = 'open'"),
    ];
    foreach (mam_db_all('SELECT kind, COUNT(*) AS n FROM admission_applications GROUP BY kind') as $r) $t['kind_' . $r['kind']] = (int) $r['n'];
    foreach (mam_db_all('SELECT stage, COUNT(*) AS n FROM admission_applications GROUP BY stage') as $r) $t['stage_' . $r['stage']] = (int) $r['n'];
    foreach (mam_db_all("SELECT reason, COUNT(*) AS n FROM admission_review WHERE status = 'open' GROUP BY reason") as $r) $t['review_' . $r['reason']] = (int) $r['n'];
    return $t;
}

/** Open a review item (idempotent on its subject). Returns its id, or null when it was already decided. */
function mam_adm_review_open(string $reason, string $subject, array $evidence, array $refs = []): ?int {
    $ex = mam_db_row('SELECT id, status FROM admission_review WHERE subject_key = ?', [$subject]);
    if ($ex) {
        if ((string) $ex['status'] !== 'open') return null;
        return (int) $ex['id'];
    }
    return (int) mam_db_insert('admission_review', [
        'reason' => $reason, 'subject_key' => $subject, 'status' => 'open',
        'evidence' => json_encode($evidence, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'admission_id' => $refs['admission_id'] ?? null, 'other_admission_id' => $refs['other_admission_id'] ?? null,
        'source_table' => $refs['source_table'] ?? null, 'source_id' => $refs['source_id'] ?? null,
    ]);
}

/** A header as review evidence: who, what, where it stands. */
function mam_adm_evidence(int $id): array {
    $h = mam_adm_get($id);
    if (!$h) return [];
    $d = mam_adm_decision($id);
    return ['id' => $id, 'reference' => (string) $h['reference'], 'kind' => mam_adm_kind_short((string) $h['kind']),
            'name' => (string) $h['applicant_name'], 'dob' => (string) ($h['applicant_dob'] ?? ''),
            'email' => (string) ($h['applicant_email'] ?? ''), 'guardian' => trim((string) ($h['guardian_name'] ?? '') . ' ' . (string) ($h['guardian_email'] ?? '')),
            'stage' => mam_adm_stage_label((string) $h['kind'], (string) $h['stage'], $h['closed_reason'] ?? null, $d['outcome'] ?? null),
            'applied' => substr((string) ($h['submitted_at'] ?? ''), 0, 10), 'person_id' => $h['applicant_person_id'] !== null ? (int) $h['applicant_person_id'] : null];
}

/**
 * Run the copy. $opts: mode (report|apply), actor.
 * @return array{mode:string, before:array, after:array, delta:array, notes:array, run_id:int}
 */
function mam_adm_copy(array $opts = []): array {
    $mode = ($opts['mode'] ?? 'report') === 'apply' ? 'apply' : 'report';
    $actor = mam_adm_actor($opts['actor'] ?? null);
    $started = date('Y-m-d H:i:s');
    $notes = ['copied' => 0, 'refreshed' => 0, 'followed' => 0, 'unknown_status' => 0, 'no_applicant' => 0, 'held' => 0, 'duplicates' => 0];
    $db = mam_db();
    $before = mam_adm_copy_tallies();
    $db->beginTransaction();
    try {
        foreach (MAM_ADM_SOURCES as $kind => $table) {
            foreach (mam_db_all("SELECT id, status FROM $table ORDER BY id") as $r) {
                $sid = (int) $r['id'];
                if ($kind === 'student') {
                    $a = mam_db_row('SELECT customer_id, reference, identity_hold FROM applications WHERE id = ?', [$sid]);
                    if (empty($a['customer_id'])) {
                        $notes['no_applicant']++;
                        mam_adm_review_open('no_applicant', 'nocust:' . $sid, ['application' => (string) $a['reference'], 'status' => (string) $r['status']],
                            ['source_table' => $table, 'source_id' => $sid]);
                        continue;
                    }
                    if (!empty($a['identity_hold'])) $notes['held']++;
                }
                $map = mam_adm_legacy_map($kind, mam_adm_source_row($table, $sid) ?? []);
                if ($map === null) {
                    $notes['unknown_status']++;
                    mam_adm_review_open('unknown_status', 'status:' . $table . ':' . $sid, ['table' => $table, 'id' => $sid, 'status' => (string) $r['status']],
                        ['source_table' => $table, 'source_id' => $sid]);
                    continue;
                }
                $had = mam_adm_for_source($table, $sid);
                if (!$had) {
                    if (mam_adm_capture($table, $sid, ['source' => 'copy', 'actor' => $actor])) $notes['copied']++;
                    continue;
                }
                $stageBefore = (string) $had['stage'];
                mam_adm_capture($table, $sid, ['source' => 'copy']);
                mam_adm_follow($table, $sid, null, 'copy: the old status moved');
                $now = mam_adm_for_source($table, $sid);
                if ($now && (string) $now['stage'] !== $stageBefore) $notes['followed']++;
                else $notes['refreshed']++;
            }
        }
        // Possible duplicates, keyed on the person: shown and queued, never acted on.
        foreach (mam_db_all("SELECT * FROM admission_applications WHERE kind IN ('student','summer') AND stage <> 'closed' ORDER BY id") as $h) {
            foreach (mam_adm_possible_duplicates($h) as $o) {
                if ((int) $o['id'] < (int) $h['id']) continue;          // each pair once
                $lo = (int) $h['id']; $hi = (int) $o['id'];
                if (mam_adm_review_open('possible_duplicate', 'dup:' . $lo . ':' . $hi,
                    ['basis' => $o['basis'], 'first' => mam_adm_evidence($lo), 'second' => mam_adm_evidence($hi)],
                    ['admission_id' => $hi, 'other_admission_id' => $lo])) $notes['duplicates']++;
            }
        }
        $after = mam_adm_copy_tallies();
        if ($mode === 'apply') $db->commit(); else $db->rollBack();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    $delta = [];
    foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $k) $delta[$k] = (int) ($after[$k] ?? 0) - (int) ($before[$k] ?? 0);
    $runId = (int) mam_db_insert('admission_runs', ['mode' => $mode, 'counts' => json_encode(['before' => $before, 'after' => $after, 'delta' => $delta, 'notes' => $notes]),
        'run_by' => $actor, 'started_at' => $started, 'finished_at' => date('Y-m-d H:i:s')]);
    mam_audit('admission_copy', 'admission_run', $runId, ['mode' => $mode, 'delta' => array_filter($delta)]);
    return ['mode' => $mode, 'before' => $before, 'after' => $after, 'delta' => $delta, 'notes' => $notes, 'run_id' => $runId];
}

/** The job runner's step: honours the automation flag and the mode setting. Also retries unsent family notices. */
function mam_adm_copy_sweep(): ?array {
    $sent = mam_adm_notice_sweep();
    if (function_exists('mam_automation_on') && !mam_automation_on('admission_copy')) return null;
    $mode = mam_adm_copy_mode();
    if ($mode === 'off') return null;
    return mam_adm_copy(['mode' => $mode]) + ['notices_retried' => $sent];
}

/** Review items for the console, newest first, with their evidence decoded. */
function mam_adm_review_list(string $status = 'open', int $limit = 100): array {
    $status = in_array($status, ['open', 'decided', 'dismissed'], true) ? $status : 'open';
    $rows = mam_db_all('SELECT r.*, u.name AS decided_by_name FROM admission_review r LEFT JOIN users u ON u.id = r.decided_by
                         WHERE r.status = ? ORDER BY r.id DESC LIMIT ' . max(1, min(500, $limit)), [$status]);
    foreach ($rows as &$r) {
        $r['evidence'] = json_decode((string) ($r['evidence'] ?? ''), true) ?: [];
        $r['meta'] = MAM_ADM_REVIEW_REASONS[(string) $r['reason']] ?? ['label' => (string) $r['reason'], 'ask' => '', 'decisions' => ['dismiss']];
    }
    unset($r);
    return $rows;
}

/**
 * Decide a review item. close_duplicate closes the LATER application of the
 * pair as a repeat of the earlier (through mam_adm_transition, so the family
 * is told); not_duplicate and dismiss need a note. Every decision is recorded
 * on the item and audited. Throws: not_found, already_decided, bad_decision,
 * note_required.
 */
function mam_adm_review_decide(int $id, string $decision, string $note, int $actorId): array {
    $r = mam_db_row('SELECT * FROM admission_review WHERE id = ?', [$id]);
    if (!$r) throw new RuntimeException('not_found');
    if ((string) $r['status'] !== 'open') throw new RuntimeException('already_decided');
    $allowed = MAM_ADM_REVIEW_REASONS[(string) $r['reason']]['decisions'] ?? ['dismiss'];
    if (!in_array($decision, $allowed, true)) throw new RuntimeException('bad_decision');
    $note = trim($note);
    if ($decision !== 'close_duplicate' && $note === '') throw new RuntimeException('note_required');
    $said = 'Recorded.';
    if ($decision === 'close_duplicate') {
        $later = (int) $r['admission_id']; $earlier = (int) $r['other_admission_id'];
        mam_adm_close_duplicate($later, $earlier, $actorId, $note);
        $said = 'Closed as a duplicate; the earlier application carries on and the family was told.';
    }
    mam_db_update('admission_review', ['status' => $decision === 'dismiss' ? 'dismissed' : 'decided', 'decision' => $decision,
        'decision_note' => $note !== '' ? mb_substr($note, 0, 2000) : null, 'decided_by' => $actorId, 'decided_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s')], ['id' => $id]);
    mam_audit('admission_review_decide', 'admission_review', $id, ['decision' => $decision, 'reason' => $r['reason']]);
    return ['ok' => true, 'message' => $said];
}

/** A pair the office has looked at from the card: same two applications, recorded on the queue. */
function mam_adm_not_duplicate(int $a, int $b, string $note, int $actorId): void {
    $note = trim($note);
    if ($note === '') throw new RuntimeException('note_required');
    $lo = min($a, $b); $hi = max($a, $b);
    $rid = mam_adm_review_open('possible_duplicate', 'dup:' . $lo . ':' . $hi, ['first' => mam_adm_evidence($lo), 'second' => mam_adm_evidence($hi)],
        ['admission_id' => $hi, 'other_admission_id' => $lo]);
    if ($rid) mam_adm_review_decide($rid, 'not_duplicate', $note, $actorId);
}

/** The sentence the office reads when a review decision was refused. */
function mam_adm_review_refusal(string $code): string {
    return ['not_found' => 'That review item no longer exists.', 'already_decided' => 'Somebody has already decided that one.',
            'bad_decision' => 'That decision does not apply to this item.', 'note_required' => 'Add a note saying why.'][$code]
        ?? mam_adm_refusal($code);
}
