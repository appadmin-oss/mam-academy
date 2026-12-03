<?php
/**
 * Recitals & events — the Recital Hall, run from the console (HANDOFF §4z25).
 *
 * Every button posts to an existing recital_* handler in admin/index.php, which
 * calls the recital lib: one implementation of "accept", "publish", "take off".
 * The lifecycle reads left to right on the stage track, and each move says what
 * it will do to families BEFORE it is pressed — publishing emails a programme,
 * re-opening un-publishes one, cancelling tells everyone.
 */
declare(strict_types=1);
/** @var array $d */
$r        = $d['recital'] ?? null;
$sel      = (int) ($d['selected'] ?? 0);
$running  = $d['running'] ?? [];
$pieces   = array_values(array_filter($running, fn($x) => empty($x['interval'])));
$proposed = $d['proposed'] ?? [];
$consent  = $d['consent'] ?? [];
$teachers = $d['teachers'] ?? [];
$guide    = (int) ($d['guide_min'] ?? 75);
$total    = (int) ($d['total_min'] ?? 0);
$status   = $r ? (string) $r['status'] : '';
$editable = in_array($status, ['draft', 'open'], true);
$hid      = ['recital_id' => $sel];
$dtl      = static fn($v) => $v ? str_replace(' ', 'T', substr((string) $v, 0, 16)) : '';
$secWords = ['opening' => 'Opening', 'main' => 'Programme', 'finale' => 'Finale'];
$named    = static fn(array $row) => mam_recital_public_name((int) $row['student_id'], (string) $row['student_name']);
$itemById = []; foreach ($d['items'] ?? [] as $it) $itemById[(int) $it['id']] = $it;

/* The order as the reorder handler reads it ("id:section,…"), and one swap of it. */
$order = array_map(fn($x) => [(int) $x['id'], (string) $x['section']], $pieces);
$tok   = static fn(array $o) => implode(',', array_map(fn($p) => $p[0] . ':' . $p[1], $o));
$moved = static function (array $o, int $i, int $dir) {
    $j = $i + $dir;
    if ($j < 0 || $j >= count($o)) return null;
    if ($o[$i][1] !== $o[$j][1]) { $o[$i][1] = $o[$j][1]; return $o; }   // crossing into the next section
    [$o[$i], $o[$j]] = [$o[$j], $o[$i]];
    return $o;
};

/* The four stages a family sees, and cancelled as an outcome. */
$stages = ['draft' => 'Draft', 'open' => 'Taking pieces', 'programmed' => 'Programme published', 'completed' => 'Performed'];
$moves = [
    'open'       => ['Open for pieces', 'Students can put a polished piece forward until the closing date.', 'ac-btn ac-btn--sm ac-btn--primary'],
    'programmed' => ['Publish the programme', 'Locks the running order, puts it on the public page and emails every performer and their guardians.', 'ac-btn ac-btn--sm ac-btn--primary'],
    'completed'  => ['Mark it performed', 'After the night: every piece still on the programme becomes "performed" in the student\'s repertoire. Take off anyone who did not play first.', 'ac-btn ac-btn--sm ac-btn--primary'],
    'draft'      => ['Back to draft', 'Hides the call from students. Proposals already made are kept.', 'ac-btn ac-btn--sm'],
];
if ($status === 'programmed') $moves['open'] = ['Re-open to change it', 'Un-locks the running order. The public page keeps showing the old programme until you publish again — then families are emailed again.', 'ac-btn ac-btn--sm'];
?>
<?php ac_head('Recitals & events',
    $r ? ac_h((string) $r['title']) . ' · ' . ac_h($r['starts_at'] ? mam_console_date((string) $r['starts_at'], 'l j F, H:i') : 'date to be set')
       . ($r['venue'] ? ' · ' . ac_h((string) $r['venue']) : '')
       : 'No recital yet',
    '<a class="ac-btn ac-btn--sm" href="' . ac_h(ac_url('events', ['new' => 1])) . '#rc-new">New recital</a>'); ?>

<?php if (count($d['recitals'] ?? []) > 1): ?>
  <nav class="ac-tabs" aria-label="Recitals">
    <?php foreach ($d['recitals'] as $rc): ?>
      <a class="ac-tab" href="<?= ac_h(ac_url('events', ['r' => (int) $rc['id']])) ?>"
         <?= (int) $rc['id'] === $sel ? 'aria-current="true"' : '' ?>>
        <?= ac_h((string) $rc['title']) ?><span class="ac-tabn"><?= (int) $rc['proposed'] > 0 ? (int) $rc['proposed'] . ' new' : (int) $rc['programmed'] ?></span>
      </a>
    <?php endforeach; ?>
  </nav>
<?php endif; ?>

<?php if (!$r || !empty($d['new'])): ?>
  <?php ac_card_open('New recital', 'starts as a draft nobody else can see'); ?>
    <div class="ac-cardbody" id="rc-new">
      <?php ac_form('recital_create', 'events', [], 'class="ac-rc-form"'); ?>
        <div class="ac-grid ac-grid--2">
          <label class="ac-field"><span class="ac-label">Title</span><input class="ac-input" name="title" required maxlength="200" placeholder="Harmattan Recital"></label>
          <label class="ac-field"><span class="ac-label">Subtitle (optional)</span><input class="ac-input" name="subtitle" maxlength="200"></label>
          <label class="ac-field"><span class="ac-label">Venue</span><input class="ac-input" name="venue" maxlength="200" placeholder="MAM Centre, main hall"></label>
          <label class="ac-field"><span class="ac-label">Begins (Lagos time)</span><input class="ac-input" type="datetime-local" name="starts_at"></label>
          <label class="ac-field"><span class="ac-label">Doors open</span><input class="ac-input" type="datetime-local" name="doors_open_at"></label>
          <label class="ac-field"><span class="ac-label">Pieces close (Lagos time)</span><input class="ac-input" type="datetime-local" name="submissions_close_at"></label>
        </div>
        <label class="ac-field"><span class="ac-label">What families read at the top of the programme</span><textarea class="ac-textarea" name="description" rows="2" maxlength="1000"></textarea></label>
        <p class="ac-hint">Programmes elsewhere fix the running order two to four weeks before the night, so close the call at least a fortnight ahead — accompanists need rehearsals too.</p>
        <div class="ac-row"><button type="submit" class="ac-btn ac-btn--primary">Create the draft</button></div>
      <?php ac_form_end(); ?>
    </div>
  <?php ac_card_close(); ?>
<?php endif; ?>

<?php if ($r): ?>

<?php /* ── Where this recital is, and the ONE next step ───────────────────── */
  $primary = null; $others = [];
  foreach ($d['transitions'] ?? [] as $to) {
      if ($to === 'cancelled' || !isset($moves[$to])) continue;
      [$label, $why, $cls] = $moves[$to];
      $blocked = $to === 'programmed' && !$pieces ? 'Accept at least one piece first.' : '';
      if ($to === 'completed' && !empty($r['starts_at']) && mam_recital_now() < (string) $r['starts_at']) $blocked = 'Not before ' . mam_console_date((string) $r['starts_at'], 'j M, H:i') . '.';
      $m = ['to' => $to, 'label' => $label, 'why' => $why, 'blocked' => $blocked];
      // The forward move is the next step; going back is a secondary.
      if ($primary === null && in_array($to, ['open', 'programmed', 'completed'], true) && !($status === 'programmed' && $to === 'open')) $primary = $m; else $others[] = $m;
  } ?>
<?php ac_card_open('Stage', '',
    in_array($status, ['programmed', 'completed', 'cancelled'], true) && !empty($r['published_at'])
      ? '<a class="ac-btn ac-btn--sm ac-btn--ghost" href="/recital/' . ac_h(rawurlencode((string) $r['slug'])) . '" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> Public page<span class="ac-vh"> (new tab)</span></a>' : ''); ?>
  <div class="ac-cardbody">
    <ol class="ac-rc-steps" aria-label="Stages of this recital">
      <?php $reached = true; foreach ($stages as $k => $label):
        $state = $status === $k ? ($status === 'completed' ? 'done' : 'current') : ($reached ? 'done' : 'upcoming');
        // Cancelled: what was reached before the cancellation stays drawn done.
        if ($status === 'cancelled') $state = ($k === 'draft' || ($k !== 'completed' && !empty($r['published_at']))) ? 'done' : 'upcoming';
        if ($status === $k) $reached = false; ?>
        <li class="ac-rc-step is-<?= ac_h($state) ?>"<?= $state === 'current' ? ' aria-current="step"' : '' ?>>
          <span class="ac-rc-dot" aria-hidden="true"><?php if ($state === 'done'): ?><i class="fa-solid fa-check"></i><?php endif; ?></span>
          <span class="ac-rc-steplabel"><?= ac_h($label) ?><?php if ($state !== 'upcoming'): ?><span class="ac-vh"> (<?= $state === 'done' ? 'done' : 'now' ?>)</span><?php endif; ?></span>
        </li>
      <?php endforeach; ?>
      <?php if ($status === 'cancelled'): ?>
        <li class="ac-rc-step is-off" aria-current="step"><span class="ac-rc-dot" aria-hidden="true"><i class="fa-solid fa-xmark"></i></span><span class="ac-rc-steplabel">Cancelled</span></li>
      <?php endif; ?>
    </ol>

    <?php if ($status === 'cancelled'): ?>
      <div class="ac-rc-next"><div class="ac-rc-next-text"><div class="ac-rc-next-title">Cancelled</div>
        <div class="ac-rc-next-why"><?= !empty($r['cancelled_reason']) ? 'What families were told: ' . ac_h((string) $r['cancelled_reason']) : 'Nothing was published, so no family was told.' ?></div></div></div>
    <?php elseif ($status === 'completed'): ?>
      <div class="ac-rc-next"><div class="ac-rc-next-text"><div class="ac-rc-next-title">Performed</div>
        <div class="ac-rc-next-why">Every piece played is in the students' repertoire, and each performer has the "Performed in a recital" badge. Recordings can still be published below.</div></div></div>
    <?php elseif ($primary): ?>
      <div class="ac-rc-next">
        <div class="ac-rc-next-text">
          <div class="ac-rc-next-title">Next: <?= ac_h($primary['label']) ?></div>
          <div class="ac-rc-next-why"><?= ac_h($primary['why']) ?><?= $primary['blocked'] !== '' ? ' <strong>' . ac_h($primary['blocked']) . '</strong>' : '' ?></div>
        </div>
        <?php if ($primary['blocked'] === ''): ac_action_btn('recital_status', 'events', $hid + ['status' => $primary['to']], $primary['label'], 'ac-btn ac-btn--primary'); else: ?>
          <button type="button" class="ac-btn ac-btn--primary" disabled><?= ac_h($primary['label']) ?></button>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($others || in_array('cancelled', $d['transitions'] ?? [], true)): ?>
      <div class="ac-rc-more">
        <?php foreach ($others as $m): ?>
          <details class="ac-disclose"><summary class="ac-btn ac-btn--sm"><?= ac_h($m['label']) ?>…</summary>
            <?php ac_form('recital_status', 'events', $hid + ['status' => $m['to']]); ?>
              <p class="ac-hint"><?= ac_h($m['why']) ?></p>
              <div class="ac-row"><button type="submit" class="ac-btn ac-btn--sm ac-btn--primary"><?= ac_h($m['label']) ?></button></div>
            <?php ac_form_end(); ?>
          </details>
        <?php endforeach; ?>
        <?php if (in_array('cancelled', $d['transitions'] ?? [], true)): ?>
          <details class="ac-disclose ac-rc-cancel"><summary class="ac-btn ac-btn--sm ac-btn--ghost">Cancel the recital…</summary>
            <?php ac_form('recital_status', 'events', $hid + ['status' => 'cancelled'], 'class="ac-rc-form"'); ?>
              <label class="ac-field"><span class="ac-label">What families will read<?= !empty($r['published_at']) ? ' (required — they already have the programme)' : '' ?></span>
                <textarea class="ac-textarea" name="reason" rows="2" maxlength="500"<?= !empty($r['published_at']) ? ' required minlength="8"' : '' ?>></textarea></label>
              <p class="ac-hint">Everyone who put a piece forward is told, and the guardians of every child on the programme. <?= !empty($r['published_at']) ? 'The public page stays up and says it is cancelled.' : 'Nothing was published, so nothing public changes.' ?></p>
              <div class="ac-row"><button type="submit" class="ac-btn ac-btn--sm ac-btn--danger">Cancel the recital</button></div>
            <?php ac_form_end(); ?>
          </details>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if (!empty($d['checks'])): ?>
      <div class="ac-rc-notes">
        <?php foreach ($d['checks'] as $ck): ?>
          <div class="ac-inline-banner" role="note"><i class="fa-solid fa-calendar-xmark" aria-hidden="true"></i> <?= ac_h((string) $ck['text']) ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
<?php ac_card_close(); ?>

<?php ac_kpis([
    ['label' => 'Waiting for a decision', 'value' => (string) count($proposed), 'tone' => $proposed && $editable ? 'warn' : '', 'note' => $editable ? 'pieces students have put forward' : 'decided while the call was open'],
    ['label' => 'On the programme', 'value' => (string) count($pieces), 'note' => (int) count(array_unique(array_map(fn($x) => (int) $x['student_id'], $pieces))) . ' performers'],
    ['label' => 'Running time', 'value' => $total . ' min', 'tone' => $total > $guide ? 'bad' : '', 'note' => 'with the interval' . ($d['ends_at'] ? ' · ends about ' . $d['ends_at'] : '')],
    ['label' => 'No photo consent', 'value' => (string) count($d['no_photo'] ?? []), 'tone' => !empty($d['no_photo']) ? 'warn' : '', 'note' => 'children on the photographer\'s brief'],
]); ?>

<?php if ($total > $guide): ?>
  <?php ac_banner('warn', 'fa-clock', '<strong>' . $total . ' minutes is long for a student recital.</strong> Guidance elsewhere is about '
      . $guide . ' minutes, changeovers and interval included — and the youngest performers\' families sit through all of it. Consider two shorter recitals.'); ?>
<?php endif; ?>

<div class="ac-cols ac-cols--main">
  <div class="ac-stack">
  <?php /* ── The running order ─────────────────────────────────────────── */ ?>
  <?php ac_card_open('Running order', count($pieces) . ' piece' . (count($pieces) === 1 ? '' : 's') . ($status === 'programmed' ? ' · locked' : '')); ?>
    <div class="ac-tablewrap">
      <table class="ac-table ac-rc-table">
        <thead><tr><th class="ac-num">#</th><th class="ac-num">Time</th><th>Piece</th><th>Performer</th><th><span class="ac-vh">Change</span></th></tr></thead>
        <tbody>
          <?php if (!$running): ?>
            <?php ac_table_empty(5, $editable ? 'Nothing accepted yet. Accept a piece from the queue, or place one yourself.' : 'Nothing was programmed.'); ?>
          <?php else: foreach ($running as $row):
            if (!empty($row['interval'])): ?>
              <tr class="ac-rc-interval"><td></td><td class="ac-num ac-mono"><?= ac_h((string) ($row['at'] ?? '')) ?></td><td colspan="3"><span class="ac-strong">Interval</span> · <?= (int) $row['duration_min'] ?> min</td></tr>
            <?php continue; endif;
            $i = array_search((int) $row['id'], array_column($order, 0), true);
            $sid = (int) $row['student_id'];
            $iv = $itemById[(int) $row['id']] ?? []; ?>
            <tr>
              <td class="ac-num"><?= (int) $row['position'] ?></td>
              <td class="ac-num"><div class="ac-mono"><?= ac_h((string) ($row['at'] ?? '—')) ?></div><div class="ac-rc-meta"><?= (int) $row['duration_min'] ?> min</div></td>
              <td class="ac-rc-work">
                <div class="ac-rc-title"><?= ac_h((string) $row['title']) ?></div>
                <div class="ac-rc-meta"><?= ac_h(ac_join([(string) ($row['movement'] ?? ''), (string) ($row['composer'] ?? '')])) ?></div>
                <?php $more = ac_join([(string) ($row['instrument'] ?? ''), !empty($row['accompanist']) ? 'with ' . $row['accompanist'] : '',
                    ($secWords[$row['section']] ?? '') !== 'Programme' ? ($secWords[$row['section']] ?? '') : '']);
                  if ($more !== ''): ?><div class="ac-rc-meta"><?= ac_h($more) ?></div><?php endif; ?>
              </td>
              <td>
                <div><?= ac_h((string) $row['student_name']) ?></div>
                <?php $tags = [];
                  if (empty($consent[$sid]['media'])) $tags[] = ac_pill('Printed as “' . $named($row) . '”');
                  if (empty($consent[$sid]['photo'])) $tags[] = ac_pill('No photo', 'warn');
                  if (($iv['teacher_verdict'] ?? '') === 'not_yet') $tags[] = ac_pill('Teacher: not yet', 'warn');
                  if (($iv['teacher_verdict'] ?? '') === 'ready') $tags[] = ac_pill('Teacher: ready', 'good');
                  if ($tags): ?><div class="ac-rc-tags"><?= implode('', $tags) ?></div><?php endif; ?>
                <?php if (($iv['teacher_verdict'] ?? '') === 'not_yet' && !empty($iv['teacher_note'])): ?><div class="ac-rc-quote">“<?= ac_h((string) $iv['teacher_note']) ?>”</div><?php endif; ?>
              </td>
              <td>
                <div class="ac-rc-acts">
                <?php if ($editable && $i !== false): ?>
                  <?php if ($up = $moved($order, (int) $i, -1)): ac_form('recital_reorder', 'events', $hid + ['order' => $tok($up)]); ?>
                    <button type="submit" class="ac-btn ac-btn--sm ac-btn--ghost ac-btn--icon" aria-label="Move <?= ac_h((string) $row['title']) ?> earlier" title="Earlier"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></button>
                  <?php ac_form_end(); endif; ?>
                  <?php if ($dn = $moved($order, (int) $i, 1)): ac_form('recital_reorder', 'events', $hid + ['order' => $tok($dn)]); ?>
                    <button type="submit" class="ac-btn ac-btn--sm ac-btn--ghost ac-btn--icon" aria-label="Move <?= ac_h((string) $row['title']) ?> later" title="Later"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></button>
                  <?php ac_form_end(); endif; ?>
                <?php endif; ?>
                <?php if (in_array($status, ['draft', 'open', 'programmed'], true) && (string) $row['status'] === 'accepted'): ?>
                  <details class="ac-disclose"><summary class="ac-btn ac-btn--sm ac-btn--ghost">Take off…</summary>
                    <?php ac_form('recital_withdraw_item', 'events', $hid + ['item_id' => (int) $row['id']], 'class="ac-rc-form"'); ?>
                      <label class="ac-field"><span class="ac-label">Why (kept on the record)</span><input class="ac-input" name="reason" required minlength="3" maxlength="300" placeholder="Unwell on the day"></label>
                      <div class="ac-row"><button type="submit" class="ac-btn ac-btn--sm ac-btn--danger">Take it off</button></div>
                    <?php ac_form_end(); ?>
                  </details>
                <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php if ($editable && $pieces): ?>
      <?php ac_form('recital_interval', 'events', $hid, 'class="ac-rc-foot"'); ?>
        <label class="ac-field"><span class="ac-label">Interval after piece</span>
          <select class="ac-select" name="interval_after"><option value="">No interval</option>
            <?php for ($n = 1; $n < count($pieces); $n++): ?><option value="<?= $n ?>"<?= (int) ($r['interval_after'] ?? 0) === $n ? ' selected' : '' ?>><?= $n ?></option><?php endfor; ?>
          </select></label>
        <label class="ac-field"><span class="ac-label">Minutes</span><input class="ac-input" type="number" name="interval_min" min="0" max="45" value="<?= (int) ($r['interval_min'] ?? 15) ?>"></label>
        <button type="submit" class="ac-btn">Place the interval</button>
      <?php ac_form_end(); ?>
    <?php endif; ?>
  <?php ac_card_close($editable
      ? 'Order by pacing, not by level: a confident player first and last, nervous ones early, never two slow pieces back to back. Times are computed from the start, each piece\'s minutes and the interval.'
      : ($status === 'programmed' ? 'Published: the order is locked. "Take off" still works for a child who cannot play; to change anything else, re-open it.' : '')); ?>

  <?php if (!empty($d['suggest'])): $sg = $d['suggest']; ?>
    <?php ac_card_open('A suggested order', 'nothing changes until you use it'); ?>
      <div class="ac-cardbody">
        <?php if ($sg['changed']): ?>
          <ol class="ac-rc-sugg"><?php foreach ($sg['lines'] as $k => $ln): ?><li><span class="ac-rc-pos" aria-hidden="true"><?= $k + 1 ?></span><?= ac_h($ln) ?></li><?php endforeach; ?></ol>
        <?php endif; ?>
        <ul class="ac-rc-why"><?php foreach ($sg['reasons'] as $why): ?><li><?= ac_h($why) ?></li><?php endforeach; ?></ul>
        <div class="ac-row ac-mt-sm">
          <?php if ($sg['changed']) ac_action_btn('recital_reorder', 'events', $hid + ['order' => $tok($sg['order'])], 'Use this order', 'ac-btn ac-btn--sm ac-btn--primary'); ?>
          <?php if ($sg['interval_after'] !== null && (int) ($r['interval_after'] ?? 0) !== (int) $sg['interval_after'])
              ac_action_btn('recital_interval', 'events', $hid + ['interval_after' => (int) $sg['interval_after'], 'interval_min' => (int) ($r['interval_min'] ?? 15) ?: 15],
                  'Interval after piece ' . (int) $sg['interval_after'], 'ac-btn ac-btn--sm'); ?>
        </div>
      </div>
    <?php ac_card_close('Ordered by pacing, never by level: ordering by level ranks children in front of their families.'); ?>
  <?php endif; ?>

  <?php if ($status === 'completed'): ?>
    <?php ac_card_open('Recordings from the night', 'signed-in members only'); ?>
      <div class="ac-cardbody">
        <p class="ac-note">A recording reaches the listen-back gallery only if the performer's family said yes to media. It is never on the open web, and never shown with a child who has not consented.</p>
        <?php foreach ($d['items'] as $it): if ((string) $it['status'] !== 'performed') continue;
          $recs = $d['recordings'][(int) $it['id']] ?? []; $sid = (int) $it['student_id']; ?>
          <?php ac_form('recital_recording', 'events', $hid + ['item_id' => (int) $it['id']], 'class="ac-inline ac-mt-sm"'); ?>
            <label class="ac-field"><span class="ac-label"><?= ac_h((string) $it['title'] . ' — ' . $it['student_name']) ?></span>
              <select class="ac-select" name="submission_id"<?= empty($consent[$sid]['media']) ? ' disabled' : '' ?>>
                <option value="">No recording</option>
                <?php foreach ($recs as $rec): ?><option value="<?= (int) $rec['id'] ?>"<?= (int) ($it['submission_id'] ?? 0) === (int) $rec['id'] ? ' selected' : '' ?>><?= ac_h(ac_join([(string) ($rec['assignment_title'] ?? 'Recording'), mam_console_date((string) $rec['submitted_at'], 'j M')])) ?></option><?php endforeach; ?>
              </select></label>
            <?php if (empty($consent[$sid]['media'])): ?><span class="ac-sub">No media consent</span><?php else: ?><button type="submit" class="ac-btn ac-btn--sm">Save</button><?php endif; ?>
          <?php ac_form_end(); ?>
        <?php endforeach; ?>
      </div>
    <?php ac_card_close(); ?>
  <?php endif; ?>
  </div>

  <div class="ac-stack">
    <?php /* ── The queue ─────────────────────────────────────────────────── */ ?>
    <?php if ($proposed || $editable): ?>
    <?php ac_card_open('Waiting for a decision', (string) count($proposed)); ?>
      <div class="ac-cardbody">
        <?php if (!$proposed): ?>
          <?php ac_empty('Nothing waiting', $status === 'open' ? 'Students can put pieces forward until the call closes.' : 'Open the recital for pieces when it is ready.'); ?>
        <?php else: foreach ($proposed as $it): $sid = (int) $it['student_id'];
          $tv = (string) ($it['teacher_verdict'] ?? ''); $tby = $d['verdict_by'][(int) ($it['teacher_id'] ?? 0)] ?? ($teachers[$sid] ?? 'Their teacher'); ?>
          <div class="ac-rc-prop">
            <div class="ac-rc-title"><?= ac_h((string) $it['title']) ?></div>
            <div class="ac-rc-meta"><?= ac_h(ac_join([(string) $it['student_name'], (string) ($it['composer'] ?? ''), (string) ($it['instrument'] ?? ''), (int) $it['duration_min'] . ' min'])) ?></div>
            <div class="ac-rc-tags">
              <?php if ($tv === 'ready'): ?><?= ac_pill('Teacher: ready', 'good') ?>
              <?php elseif ($tv === 'not_yet'): ?><?= ac_pill('Teacher: not yet', 'warn') ?>
              <?php else: ?><?= ac_pill(isset($teachers[$sid]) ? 'Waiting for ' . $teachers[$sid] : 'No teacher on record') ?><?php endif; ?>
            </div>
            <?php if ($tv === 'not_yet' && !empty($it['teacher_note'])): ?><div class="ac-rc-quote"><?= ac_h($tby) ?>: “<?= ac_h((string) $it['teacher_note']) ?>”</div><?php endif; ?>
            <?php if ($editable): ?>
              <div class="ac-rc-prop-acts">
                <?php ac_action_btn('recital_decide', 'events', $hid + ['item_id' => (int) $it['id'], 'decision' => 'accepted'], 'Accept', 'ac-btn ac-btn--sm ac-btn--primary',
                    $tv === 'not_yet' ? 'Their teacher said not yet. Accept anyway?' : ''); ?>
                <details class="ac-disclose"><summary class="ac-btn ac-btn--sm">Not this time…</summary>
                  <?php ac_form('recital_decide', 'events', $hid + ['item_id' => (int) $it['id'], 'decision' => 'declined'], 'class="ac-rc-form"'); ?>
                    <label class="ac-field"><span class="ac-label">A sentence for <?= ac_h(explode(' ', (string) $it['student_name'])[0]) ?>: why not now, and what to bring next</span>
                      <textarea class="ac-textarea" name="note" rows="3" required minlength="8" maxlength="1000"></textarea></label>
                    <div class="ac-row"><button type="submit" class="ac-btn ac-btn--sm">Send kindly</button></div>
                  <?php ac_form_end(); ?>
                </details>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; endif; ?>
      </div>
    <?php ac_card_close($editable ? 'Accepting places a piece at the end of its section. The student\'s own teacher is asked first; their answer shows here.' : ''); ?>
    <?php endif; ?>

    <?php if ($editable): ?>
    <?php ac_card_open('Place a piece', 'for when the teacher already knows'); ?>
      <div class="ac-cardbody">
        <details class="ac-disclose"><summary class="ac-btn ac-btn--sm">Place a piece yourself…</summary>
        <?php ac_form('recital_add_item', 'events', $hid, 'class="ac-rc-form"'); ?>
          <label class="ac-field"><span class="ac-label">Student</span>
            <select class="ac-select" name="student_id" required><option value="">Choose…</option>
              <?php foreach ($d['students'] as $st): ?><option value="<?= (int) $st['id'] ?>"><?= ac_h((string) $st['name']) ?></option><?php endforeach; ?>
            </select></label>
          <label class="ac-field"><span class="ac-label">Piece</span><input class="ac-input" name="title" required maxlength="200" placeholder="Minuet in G"></label>
          <label class="ac-field"><span class="ac-label">Composer, with dates</span><input class="ac-input" name="composer" maxlength="160" placeholder="Fela Sowande (1905–1987)"></label>
          <div class="ac-grid ac-grid--2">
            <label class="ac-field"><span class="ac-label">Movement</span><input class="ac-input" name="movement" maxlength="160"></label>
            <label class="ac-field"><span class="ac-label">Instrument</span><input class="ac-input" name="instrument" maxlength="80"></label>
            <label class="ac-field"><span class="ac-label">Accompanist</span><input class="ac-input" name="accompanist" maxlength="160"></label>
            <label class="ac-field"><span class="ac-label">Minutes</span><input class="ac-input" type="number" name="duration_min" min="1" max="60" value="4"></label>
          </div>
          <div class="ac-row"><button type="submit" class="ac-btn ac-btn--sm ac-btn--primary">Add to the programme</button></div>
        <?php ac_form_end(); ?>
        </details>
      </div>
    <?php ac_card_close('The student and their guardians are told. Beginners\' pieces run about a minute; older students\' three or four.'); ?>
    <?php endif; ?>

    <?php if (!empty($d['no_photo'])): ?>
    <?php ac_card_open('Photographer\'s brief', count($d['no_photo']) . ' not to photograph'); ?>
      <div class="ac-cardbody">
        <ul class="ac-rc-brief">
          <?php foreach ($d['no_photo'] as $row): ?><li><?= ac_h((string) $row['student_name']) ?> <span><?= ac_h(implode(', ', $row['slots'])) ?></span></li><?php endforeach; ?>
        </ul>
      </div>
    <?php ac_card_close('Staff only, never public. Agree a discreet marker with the photographer beforehand (a lanyard colour) — the child is never left out of the performance or the bow.'); ?>
    <?php endif; ?>

    <?php if (in_array($status, ['programmed', 'completed'], true)): ?>
    <?php ac_card_open('Email the programme'); ?>
      <div class="ac-cardbody">
        <p class="ac-note">Publishing sent it once. Send again only when the running order has really changed — every performer and guardian gets it again, their own time at the top.</p>
        <?php ac_action_btn('recital_email', 'events', $hid, 'Send it again', 'ac-btn ac-btn--sm', 'Email the programme to every performer and guardian again?'); ?>
      </div>
    <?php ac_card_close(); ?>
    <?php endif; ?>

    <?php /* ── The day (recital-day.php): the crew, the door, the hall ─────── */ ?>
    <?php if (isset($d['crew']) && $status !== 'cancelled'):
      $sup = $d['supervision'] ?? null; $seats = $d['seats'] ?? null; ?>
    <?php ac_card_open('Crew', $sup && $sup['children'] ? $sup['cleared_adults'] . ' of ' . $sup['needed'] . ' cleared adults' : count($d['crew']) . ' on the night'); ?>
      <div class="ac-cardbody">
        <?php if ($sup && $sup['children'] && !$sup['ok']): ?>
          <div class="ac-inline-banner" role="note"><i class="fa-solid fa-user-shield" aria-hidden="true"></i> <?= (int) $sup['children'] ?> child<?= $sup['children'] === 1 ? '' : 'ren' ?> on the programme: at least <?= (int) $sup['needed'] ?> cleared adults must supervise backstage.</div>
        <?php endif; ?>
        <?php if (!$d['crew']): ?><p class="ac-note">Nobody yet. A lead and two chaperones is the usual start.</p><?php else: ?>
          <ul class="ac-rc-brief">
            <?php foreach ($d['crew'] as $c): ?>
              <li><?= ac_h((string) $c['name']) ?> <span><?= ac_h((string) $c['role_label']) ?></span>
                <?php if ($c['supervises']) echo $c['cleared'] ? ac_pill('Cleared', 'good') : ac_pill('No clearance', 'warn'); ?>
                <?php if ($status !== 'completed') ac_action_btn('recital_crew_remove', 'events', $hid + ['staff_id' => (int) $c['id']], 'Remove', 'ac-btn ac-btn--sm ac-btn--ghost'); ?></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <?php if (!empty($d['staff'])): ?>
          <details class="ac-disclose ac-mt-sm"><summary class="ac-btn ac-btn--sm">Add to the crew…</summary>
          <?php ac_form('recital_crew_add', 'events', $hid, 'class="ac-rc-form"'); ?>
            <label class="ac-field"><span class="ac-label">Who</span><select class="ac-select" name="user_id" required><option value="">Choose…</option>
              <?php foreach ($d['staff'] as $s): ?><option value="<?= (int) $s['id'] ?>"><?= ac_h((string) $s['name']) ?></option><?php endforeach; ?></select></label>
            <label class="ac-field"><span class="ac-label">Role</span><select class="ac-select" name="role" required>
              <?php foreach ($d['roles'] as $k => $lab): ?><option value="<?= ac_h($k) ?>"><?= ac_h($lab) ?></option><?php endforeach; ?></select></label>
            <div class="ac-row"><button type="submit" class="ac-btn ac-btn--sm ac-btn--primary">Add</button></div>
          <?php ac_form_end(); ?>
          </details>
        <?php endif; ?>
      </div>
    <?php ac_card_close('A lead, chaperone or stage manager supervises children, so they need the same clearance as a teacher. Ushers and page-turners do not.'); ?>

    <?php if ($seats && ($seats['capacity'] !== null || $seats['taken'] > 0)): ?>
    <?php ac_card_open('The hall', $seats['capacity'] !== null ? $seats['taken'] . ' of ' . $seats['capacity'] . ' seats' : $seats['taken'] . ' guests'); ?>
      <div class="ac-cardbody"><p class="ac-note"><?= $seats['full'] ? 'Full. Families asking now are told so.' : ($seats['capacity'] !== null ? (int) $seats['left'] . ' seats left.' : 'No limit set.') ?>
        <?= $seats['per_performer'] !== null ? ' Each performer may bring ' . (int) $seats['per_performer'] . '.' : '' ?></p></div>
    <?php ac_card_close('Families answer from the guardian portal.'); ?>
    <?php endif; ?>

    <?php if (!empty($d['register'])): ?>
    <div id="rc-door"></div>
    <?php ac_card_open('At the door', count(array_filter($d['register'], fn($x) => $x['state'] === 'here')) . ' here'); ?>
      <div class="ac-cardbody">
        <ul class="ac-rc-brief">
        <?php foreach ($d['register'] as $p): $sid = (int) $p['student_id']; ?>
          <li><?= ac_h((string) $p['name']) ?>
            <span><?= $p['state'] === 'here' ? 'Here since ' . ac_h(substr((string) $p['arrived_at'], 11, 5)) : ($p['state'] === 'gone' ? 'Left ' . ac_h(substr((string) $p['collected_at'], 11, 5)) . ($p['collected_by_name'] || $p['collector_name'] ? ' with ' . ac_h((string) ($p['collected_by_name'] ?: $p['collector_name'])) : '') : 'Not here yet') ?></span>
            <?php if ($p['state'] === 'expected' && $status === 'programmed') ac_action_btn('recital_check_in', 'events', $hid + ['student_id' => $sid], 'Check in', 'ac-btn ac-btn--sm'); ?>
            <?php if ($p['state'] === 'here'): ?>
              <?php if (!$p['child']): ac_action_btn('recital_collect', 'events', $hid + ['student_id' => $sid], 'Sign out', 'ac-btn ac-btn--sm'); else:
                $opts = array_merge(array_map(fn($g) => ['g:' . $g['id'], $g['name'] . ' (guardian)'], $d['guardians'][$sid] ?? []),
                                    array_map(fn($c) => ['n:' . $c['name'], $c['name'] . ' (named by ' . ($c['named_by'] ?? 'a guardian') . ')'], $p['collectors'] ?? [])); ?>
                <?php if (!$opts): ?><?= ac_pill('Nobody authorised — call the guardian', 'warn') ?><?php else: ?>
                <?php ac_form('recital_collect', 'events', $hid + ['student_id' => $sid], 'class="ac-inline"'); ?>
                  <label class="ac-vh" for="col<?= $sid ?>">Collected by</label>
                  <select class="ac-select" id="col<?= $sid ?>" name="collector" required><option value="">Collected by…</option>
                    <?php foreach ($opts as [$v, $lab]): ?><option value="<?= ac_h($v) ?>"><?= ac_h($lab) ?></option><?php endforeach; ?></select>
                  <button type="submit" class="ac-btn ac-btn--sm">Sign out</button>
                <?php ac_form_end(); endif; endif; ?>
            <?php endif; ?></li>
        <?php endforeach; ?>
        </ul>
      </div>
    <?php ac_card_close('A child goes home only with a guardian on the account or an adult their guardian named for this recital — check their ID. A child still signed in half an hour after the end is raised with the safeguarding officer.'); ?>
    <?php endif; ?>

    <?php if (!empty($d['run_sheet']['rows'])): ?>
    <div id="rc-run"></div>
    <?php ac_card_open('Run sheet', 'for whoever runs the stage'); ?>
      <div class="ac-cardbody">
        <details class="ac-disclose"><summary class="ac-btn ac-btn--sm">Open the run sheet…</summary>
        <ol class="ac-rc-sugg ac-mt-sm">
          <?php foreach ($d['run_sheet']['rows'] as $row): ?>
            <?php if (!empty($row['interval'])): ?><li><strong><?= ac_h((string) ($row['at'] ?? '')) ?> Interval</strong> · <?= (int) $row['minutes'] ?> min</li><?php continue; endif; ?>
            <li><strong><?= ac_h((string) ($row['at'] ?? '')) ?></strong> <?= ac_h((string) $row['performer']) ?> — <?= ac_h((string) $row['piece']) ?>
              <?= $row['presence'] === 'here' ? ac_pill('Here', 'good') : ($row['presence'] === 'gone' ? ac_pill('Left', 'warn') : '') ?>
              <?= $row['rights'] === 'unknown' ? ac_pill('Rights not checked', 'warn') : ac_pill($d['rights_words'][$row['rights']] ?? '') ?>
              <div class="ac-rc-meta"><?= ac_h(ac_join([$row['accompanist'] ? 'with ' . $row['accompanist'] : '', $row['stage'] ? 'Stage: ' . $row['stage'] : '', $row['next'] ? 'Next: ' . $row['next'] : 'Last'])) ?></div>
            </li>
          <?php endforeach; ?>
        </ol>
        <?php if ($status !== 'completed'): ?>
          <p class="ac-hint ac-mt-sm">Stage notes and music rights, one piece at a time:</p>
          <?php foreach (array_filter($d['items'], fn($x) => in_array((string) $x['status'], ['accepted', 'performed'], true)) as $it): ?>
            <?php ac_form('recital_item_stage', 'events', $hid + ['item_id' => (int) $it['id']], 'class="ac-rc-form ac-mt-sm"'); ?>
              <span class="ac-label"><?= ac_h((string) $it['title'] . ' — ' . $it['student_name']) ?></span>
              <div class="ac-grid ac-grid--2">
                <label class="ac-field"><span class="ac-label">Stage (piano lid, stand, chair, mic)</span><input class="ac-input" name="stage_notes" maxlength="300" value="<?= ac_h((string) ($it['stage_notes'] ?? '')) ?>"></label>
                <label class="ac-field"><span class="ac-label">Music rights</span><select class="ac-select" name="rights">
                  <?php foreach ($d['rights_words'] as $k => $lab): ?><option value="<?= ac_h($k) ?>"<?= ((string) ($it['rights'] ?? 'unknown') ?: 'unknown') === $k ? ' selected' : '' ?>><?= ac_h($lab) ?></option><?php endforeach; ?></select></label>
              </div>
              <div class="ac-row"><button type="submit" class="ac-btn ac-btn--sm">Save</button></div>
            <?php ac_form_end(); ?>
          <?php endforeach; ?>
        <?php endif; ?>
        </details>
        <?php if (in_array($status, ['programmed', 'completed'], true)): ?>
          <p class="ac-mt-sm"><a class="ac-btn ac-btn--sm" href="/recital/<?= ac_h(rawurlencode((string) $r['slug'])) ?>?print=pdf">Printed programme (PDF)</a></p>
        <?php endif; ?>
      </div>
    <?php ac_card_close('A piece by a composer who died more than 70 years ago is public domain. Anything newer needs the academy\'s performance licence (MCSN).'); ?>
    <?php endif; ?>
    <?php endif; ?>

    <?php if (!in_array($status, ['completed', 'cancelled'], true)): ?>
    <?php ac_card_open('Details'); ?>
      <div class="ac-cardbody">
        <details class="ac-disclose"><summary class="ac-btn ac-btn--sm">Change the details…</summary>
        <?php ac_form('recital_update', 'events', $hid + ['interval_after' => (string) ($r['interval_after'] ?? ''), 'interval_min' => (int) ($r['interval_min'] ?? 15)], 'class="ac-rc-form ac-mt-sm"'); ?>
          <label class="ac-field"><span class="ac-label">Title</span><input class="ac-input" name="title" required maxlength="200" value="<?= ac_h((string) $r['title']) ?>"></label>
          <label class="ac-field"><span class="ac-label">Subtitle</span><input class="ac-input" name="subtitle" maxlength="200" value="<?= ac_h((string) ($r['subtitle'] ?? '')) ?>"></label>
          <label class="ac-field"><span class="ac-label">Venue</span><input class="ac-input" name="venue" maxlength="200" value="<?= ac_h((string) ($r['venue'] ?? '')) ?>"></label>
          <label class="ac-field"><span class="ac-label">Begins (Lagos time)</span><input class="ac-input" type="datetime-local" name="starts_at" value="<?= ac_h($dtl($r['starts_at'])) ?>"></label>
          <label class="ac-field"><span class="ac-label">Doors open</span><input class="ac-input" type="datetime-local" name="doors_open_at" value="<?= ac_h($dtl($r['doors_open_at'])) ?>"></label>
          <label class="ac-field"><span class="ac-label">Pieces close</span><input class="ac-input" type="datetime-local" name="submissions_close_at" value="<?= ac_h($dtl($r['submissions_close_at'])) ?>"></label>
          <div class="ac-grid ac-grid--2">
            <label class="ac-field"><span class="ac-label">Seats in the hall</span><input class="ac-input" type="number" name="capacity" min="1" max="5000" value="<?= ac_h((string) ($r['capacity'] ?? '')) ?>" placeholder="Not limited"></label>
            <label class="ac-field"><span class="ac-label">Guests per performer</span><input class="ac-input" type="number" name="guests_per_performer" min="0" max="20" value="<?= ac_h((string) ($r['guests_per_performer'] ?? '')) ?>" placeholder="Not limited"></label>
            <label class="ac-field"><span class="ac-label">Longest piece (minutes)</span><input class="ac-input" type="number" name="max_piece_min" min="1" max="60" value="<?= ac_h((string) ($r['max_piece_min'] ?? '')) ?>" placeholder="Not limited"></label>
          </div>
          <label class="ac-field"><span class="ac-label">Introduction</span><textarea class="ac-textarea" name="description" rows="3" maxlength="1000"><?= ac_h((string) ($r['description'] ?? '')) ?></textarea></label>
          <label class="ac-field"><span class="ac-label">Note at the foot (access, parking, thanks)</span><textarea class="ac-textarea" name="programme_note" rows="3" maxlength="2000"><?= ac_h((string) ($r['programme_note'] ?? '')) ?></textarea></label>
          <?php if ($status === 'programmed'): ?><p class="ac-hint">The programme is public. A new time or venue reaches families only when you email it again.</p><?php endif; ?>
          <div class="ac-row"><button type="submit" class="ac-btn ac-btn--sm ac-btn--primary">Save details</button></div>
        <?php ac_form_end(); ?>
        </details>
      </div>
    <?php ac_card_close(); ?>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
