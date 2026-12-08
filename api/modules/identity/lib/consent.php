<?php
/**
 * MAM Academy — consent & safeguarding center (Advanced Modernization §8.4).
 * ─────────────────────────────────────────────────────────────
 * One place for media, photo and data consent plus a safeguarding contact per
 * minor. Default-DENY: a student with no record has no consent. Every media /
 * showcase / public surface must gate on mam_consent_allows() so child-safety
 * and NDPR are systematic, not manual.
 */
declare(strict_types=1);

/**
 * Current consent state for a student. Each of media|photo|data is TRUE
 * (agreed), FALSE (declined) or NULL (not answered yet) — NULL is never "no"
 * on screen, and is still a refusal at the gate (mam_consent_allows()).
 * Answered-ness comes from the v112 *_decided_at stamps; before the migration
 * has run, a row a person wrote counts as answered.
 */
function mam_consent_get(int $studentId): array {
    $row = null;
    try { $row = mam_db_row("SELECT * FROM student_consents WHERE student_id = ?", [$studentId]); } catch (\Throwable $e) {}
    $out = [];
    foreach (['media', 'photo', 'data'] as $k) {
        if (!$row) { $out[$k] = null; continue; }
        $answered = array_key_exists($k . '_decided_at', $row)
            ? ($row[$k . '_decided_at'] !== null && $row[$k . '_decided_at'] !== '')
            : ($row['updated_by'] !== null);
        $out[$k] = $answered ? (bool) ($row[$k . '_consent'] ?? false) : null;
    }
    $out['safeguarding_contact'] = $row['safeguarding_contact'] ?? null;
    $out['updated_at'] = $row['updated_at'] ?? null;
    return $out;
}

/**
 * Record consent (upsert). $flags: media|photo|data — true, false, or ABSENT
 * (or null) to leave that one as it stands; plus safeguarding_contact. Only a
 * key that is given is stamped as answered, so recording one consent no
 * longer records the other two as "declined".
 */
function mam_consent_set(int $studentId, array $flags, ?int $by = null): void {
    $now = date('Y-m-d H:i:s');
    $data = ['updated_by' => $by, 'updated_at' => $now];
    foreach (['media', 'photo', 'data'] as $k) {
        if (!array_key_exists($k, $flags) || $flags[$k] === null) continue;
        $data[$k . '_consent'] = !empty($flags[$k]) ? 1 : 0;
        $data[$k . '_decided_at'] = $now;
    }
    if (array_key_exists('safeguarding_contact', $flags)) {
        $data['safeguarding_contact'] = mb_substr(trim((string) $flags['safeguarding_contact']), 0, 500) ?: null;
    }
    // What actually CHANGED, for the history (v127). An answer re-sent
    // unchanged is not a new decision and writes nothing.
    $before = mam_consent_get($studentId);
    $changed = [];
    foreach (['media', 'photo', 'data'] as $k) {
        if (!array_key_exists($k . '_consent', $data)) continue;
        $now01 = (bool) $data[$k . '_consent'];
        if ($before[$k] !== $now01) $changed[$k] = $now01;
    }
    if (mam_db_row("SELECT student_id FROM student_consents WHERE student_id = ?", [$studentId])) {
        mam_db_update('student_consents', $data, ['student_id' => $studentId]);
    } else {
        $data['student_id'] = $studentId;
        mam_db_insert('student_consents', $data);
    }
    foreach ($changed as $k => $granted) {
        try {
            mam_db_insert('consent_events', ['student_id' => $studentId, 'purpose' => $k, 'granted' => $granted ? 1 : 0,
                'by_user_id' => $by, 'created_at' => gmdate('Y-m-d H:i:s')]);
        } catch (\Throwable $e) {
            if (function_exists('mam_log')) mam_log('warn', 'consent_event_failed', ['student' => $studentId, 'err' => $e->getMessage()]);
        }
    }
    if (function_exists('mam_audit')) mam_audit('consent_set', 'user', $studentId, ['by' => $by,
        'media' => $data['media_consent'] ?? null, 'photo' => $data['photo_consent'] ?? null, 'data' => $data['data_consent'] ?? null]);
}

/**
 * Copy the photo / recording consent an application gave at intake onto the
 * student's account (admissions fix 8). Called wherever the account is made,
 * next to mam_application_link_guardian(). An unanswered question (NULL) stays
 * unanswered, and an answer already recorded on the account — the guardian may
 * have changed it in the portal since — is never overwritten. Returns whether
 * anything was recorded.
 */
function mam_application_record_consent(array $app, int $studentId, ?int $by = null): bool {
    if ($studentId <= 0) return false;
    $flags = [];
    foreach (['photo', 'media'] as $k) {
        $v = $app[$k . '_consent'] ?? null;
        if ($v === null || $v === '') continue;
        $flags[$k] = (int) $v === 1;
    }
    if (!$flags) return false;
    $cur = mam_consent_get($studentId);
    foreach (array_keys($flags) as $k) if (($cur[$k] ?? null) !== null) unset($flags[$k]);
    if (!$flags) return false;
    mam_consent_set($studentId, $flags, $by);
    return true;
}

/**
 * The single enforcement gate. Returns true only if the named consent
 * ('media'|'photo'|'data') is explicitly granted. Default-deny, so any media
 * or showcase feature that calls this is safe-by-default for minors.
 */
function mam_consent_allows(int $studentId, string $type): bool {
    $c = mam_consent_get($studentId);
    return (bool) ($c[$type] ?? false);
}

/** What each consent is FOR, in words a family reads before deciding. */
const MAM_CONSENT_PURPOSES = [
    'media' => ['label' => 'Recordings of lessons and performances',
                'blurb' => 'Video and audio of your child playing, shared with their class and teacher. Without it, only the teacher sees what they hand in.'],
    'photo' => ['label' => 'Photographs',
                'blurb' => 'Photographs at classes and recitals, used inside the academy. Without it, your child is left out of class photos.'],
    'data'  => ['label' => 'Learning records',
                'blurb' => 'Keeping marks, attendance and reports so teachers can follow progress. Without it, we keep only what the law and your fees require.'],
];

/**
 * The consent history, newest first: each change, what it was, who made it.
 * A family sees what they agreed to and when — and that withdrawing is one tap.
 */
function mam_consent_history(int $studentId, int $limit = 50): array {
    try {
        $rows = mam_db_all(
            "SELECT ce.id, ce.purpose, ce.granted, ce.created_at, u.name AS by_name
               FROM consent_events ce LEFT JOIN users u ON u.id = ce.by_user_id
              WHERE ce.student_id = ? ORDER BY ce.id DESC LIMIT " . max(1, min(200, $limit)),
            [$studentId]
        );
    } catch (\Throwable $e) { return []; }
    return array_map(static fn(array $r): array => [
        'purpose' => (string) $r['purpose'],
        'label'   => MAM_CONSENT_PURPOSES[$r['purpose']]['label'] ?? (string) $r['purpose'],
        'granted' => (int) $r['granted'] === 1,
        'by'      => $r['by_name'] !== null ? (string) $r['by_name'] : null,
        'at'      => (string) $r['created_at'],
    ], $rows);
}

/** The consent screen's payload: each purpose with its state and words, plus the history. */
function mam_consent_view(int $studentId): array {
    $c = mam_consent_get($studentId);
    $purposes = [];
    foreach (MAM_CONSENT_PURPOSES as $k => $p) {
        $purposes[] = ['key' => $k, 'label' => $p['label'], 'blurb' => $p['blurb'], 'state' => $c[$k]];
    }
    return ['purposes' => $purposes, 'history' => mam_consent_history($studentId),
            'withdraw' => 'You can change any of these at any time. Withdrawing takes effect at once.'];
}
