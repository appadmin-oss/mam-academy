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
      <?php ac_form('recital_create', 'events'); ?>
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

<?php /* ── Where this recital is, and the moves open from here ───────────── */ ?>
<?php ac_card_open('Stage', $status === 'cancelled' ? 'cancelled' : ($stages[$status] ?? $status),
    in_array($status, ['programmed', 'completed', 'cancelled'], true) && !empty($r['published_at'])
      ? '<a class="ac-btn ac-btn--sm ac-btn--ghost" href="/recital/' . ac_h(rawurlencode((string) $r['slug'])) . '" target="_blank" rel="noopener">Public page<span class="ac-vh"> (new tab)</span></a>' : ''); ?>
  <div class="ac-cardbody">
    <div class="ac-dec-track">
      <ol class="ac-steps" aria-label="Stages of this recital">
        <?php $reached = true; foreach ($stages as $k => $label):
          $state = $status === $k ? ($status === 'completed' ? 'done' : 'current') : ($reached ? 'done' : 'upcoming');
          if ($status === 'cancelled') $state = 'upcoming';
          if ($status === $k) $reached = false; ?>
          <li class="ac-step is-<?= ac_h($state) ?>"<?= $state === 'current' ? ' aria-current="step"' : '' ?>>
            <span class="ac-step-dot" aria-hidden="true"><?php if ($state === 'done'): ?><i class="fa-solid fa-check"></i><?php endif; ?></span>
            <span class="ac-step-label"><?= ac_h($label) ?></span>
          </li>
        <?php endforeach; ?>
        <?php if ($status === 'cancelled'): ?>
          <li class="ac-step is-outcome"><span class="ac-step-dot" aria-hidden="true"><i class="fa-solid fa-xmark"></i></span><span class="ac-step-label">Cancelled</span></li>
        <?php endif; ?>
      </ol>
    </div>
    <?php if ($status === 'cancelled' && !empty($r['cancelled_reason'])): ?>
      <p class="ac-note ac-mt-sm">What families were told: <?= ac_h((string) $r['cancelled_reason']) ?></p>
    <?php endif; ?>

    <?php foreach ($d['checks'] ?? [] as $ck): ?>
      <div class="ac-inline-banner ac-mt-sm" role="note"><i class="fa-solid fa-calendar-xmark" aria-hidden="true"></i> <?= ac_h((string) $ck['text']) ?></div>
    <?php endforeach; ?>

    <?php foreach ($d['transitions'] ?? [] as $to):
      if ($to === 'cancelled' || !isset($moves[$to])) continue;
      [$label, $why, $cls] = $moves[$to];
      $blocked = $to === 'programmed' && !$pieces ? 'Accept at least one piece first.' : '';
      if ($to === 'completed' && !empty($r['starts_at']) && mam_recital_now() < (string) $r['starts_at']) $blocked = 'Not before ' . mam_console_date((string) $r['starts_at'], 'j M, H:i') . '.'; ?>
      <div class="ac-banner ac-banner--flat ac-mt-sm">
        <div class="ac-grow"><div class="ac-bannertitle"><?= ac_h($label) ?></div><div class="ac-sub"><?= ac_h($why) ?><?= $blocked !== '' ? ' <strong>' . ac_h($blocked) . '</strong>' : '' ?></div></div>
        <?php if ($blocked === ''): ac_action_btn('recital_status', 'events', $hid + ['status' => $to], $label, $cls); else: ?>
          <button type="button" class="<?= ac_h($cls) ?>" disabled><?= ac_h($label) ?></button>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>

    <?php if (in_array('cancelled', $d['transitions'] ?? [], true)): ?>
      <details class="ac-disclose ac-mt-sm"><summary class="ac-btn ac-btn--sm ac-btn--danger">Cancel this recital…</summary>
        <?php ac_form('recital_status', 'events', $hid + ['status' => 'cancelled']); ?>
          <label class="ac-field"><span class="ac-label">What families will read<?= !empty($r['published_at']) ? ' (required — they already have the programme)' : '' ?></span>
            <textarea class="ac-textarea" name="reason" rows="2" maxlength="500"<?= !empty($r['published_at']) ? ' required minlength="8"' : '' ?>></textarea></label>
          <p class="ac-hint">Everyone who put a piece forward is told, and the guardians of every child on the programme. <?= !empty($r['published_at']) ? 'The public page stays up and says it is cancelled.' : 'Nothing was published, so nothing public changes.' ?></p>
          <div class="ac-row"><button type="submit" class="ac-btn ac-btn--danger">Cancel the recital</button></div>
        <?php ac_form_end(); ?>
      </details>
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
      <table class="ac-table">
        <thead><tr><th class="ac-num">#</th><th class="ac-num">Time</th><th>Work</th><th>Performer</th><th class="ac-num">Min</th><th><span class="ac-vh">Change</span></th></tr></thead>
        <tbody>
          <?php if (!$running): ?>
            <?php ac_table_empty(6, $editable ? 'Nothing accepted yet. Accept a piece from the queue, or place one below.' : 'Nothing was programmed.'); ?>
          <?php else: $lastSec = null; foreach ($running as $row):
            if (!empty($row['interval'])): ?>
              <tr><td></td><td class="ac-num ac-mono"><?= ac_h((string) ($row['at'] ?? '')) ?></td><td colspan="4"><span class="ac-strong">Interval</span> <span class="ac-sub">· <?= (int) $row['duration_min'] ?> min</span></td></tr>
            <?php continue; endif;
            $i = array_search((int) $row['id'], array_column($order, 0), true);
            $sid = (int) $row['student_id']; ?>
            <tr>
              <td class="ac-num"><?= (int) $row['position'] ?></td>
              <td class="ac-num ac-mono"><?= ac_h((string) ($row['at'] ?? '—')) ?></td>
              <td><div class="ac-strong"><?= ac_h((string) $row['title']) ?><?php if (!empty($row['movement'])): ?> <span class="ac-sub">— <?= ac_h((string) $row['movement']) ?></span><?php endif; ?></div>
                <div class="ac-sub"><?= ac_h(ac_join([(string) ($row['composer'] ?? ''), (string) ($row['instrument'] ?? ''),
                    !empty($row['accompanist']) ? 'with ' . $row['accompanist'] : '', ($secWords[$row['section']] ?? '') !== 'Programme' ? ($secWords[$row['section']] ?? '') : ''])) ?></div></td>
              <td><?= ac_h((string) $row['student_name']) ?>
                <?php if (empty($consent[$sid]['media'])): ?><div class="ac-sub">Printed as “<?= ac_h($named($row)) ?>”</div><?php endif; ?>
                <?php if (empty($consent[$sid]['photo'])): ?><?= ac_pill('No photo', 'warn') ?><?php endif; ?>
                <?php $iv = $itemById[(int) $row['id']] ?? []; if (($iv['teacher_verdict'] ?? '') === 'not_yet'): ?>
                  <div class="ac-sub"><?= ac_pill('Teacher: not yet', 'warn') ?> “<?= ac_h((string) $iv['teacher_note']) ?>”</div>
                <?php endif; ?></td>
              <td class="ac-num"><?= (int) $row['duration_min'] ?></td>
              <td>
                <div class="ac-row">
                <?php if ($editable && $i !== false): ?>
                  <?php if ($up = $moved($order, (int) $i, -1)) ac_action_btn('recital_reorder', 'events', $hid + ['order' => $tok($up)], 'Up', 'ac-btn ac-btn--sm ac-btn--ghost'); ?>
                  <?php if ($dn = $moved($order, (int) $i, 1)) ac_action_btn('recital_reorder', 'events', $hid + ['order' => $tok($dn)], 'Down', 'ac-btn ac-btn--sm ac-btn--ghost'); ?>
                <?php endif; ?>
                <?php if (in_array($status, ['draft', 'open', 'programmed'], true) && (string) $row['status'] === 'accepted'): ?>
                  <details class="ac-disclose"><summary class="ac-btn ac-btn--sm ac-btn--ghost">Take off…</summary>
                    <?php ac_form('recital_withdraw_item', 'events', $hid + ['item_id' => (int) $row['id']]); ?>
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
      <div class="ac-cardbody">
        <?php ac_form('recital_interval', 'events', $hid, 'class="ac-inline"'); ?>
          <label class="ac-field"><span class="ac-label">Interval after piece</span>
            <select class="ac-select" name="interval_after"><option value="">No interval</option>
              <?php for ($n = 1; $n < count($pieces); $n++): ?><option value="<?= $n ?>"<?= (int) ($r['interval_after'] ?? 0) === $n ? ' selected' : '' ?>><?= $n ?></option><?php endfor; ?>
            </select></label>
          <label class="ac-field"><span class="ac-label">Minutes</span><input class="ac-input" type="number" name="interval_min" min="0" max="45" value="<?= (int) ($r['interval_min'] ?? 15) ?>"></label>
          <button type="submit" class="ac-btn ac-btn--sm">Place the interval</button>
        <?php ac_form_end(); ?>
      </div>
    <?php endif; ?>
  <?php ac_card_close($editable
      ? 'Order by pacing, not by level: a confident player first and last, nervous ones early, never two slow pieces back to back. Times are computed from the start, each piece\'s minutes and the interval.'
      : ($status === 'programmed' ? 'Published: the order is locked. "Take off" still works for a child who cannot play; to change anything else, re-open it.' : '')); ?>

  <?php if (!empty($d['suggest'])): $sg = $d['suggest']; ?>
    <?php ac_card_open('A suggested order', 'nothing changes until you use it'); ?>
      <div class="ac-cardbody">
        <?php if ($sg['changed']): ?>
          <ol class="ac-list"><?php foreach ($sg['lines'] as $ln): ?><li><?= ac_h($ln) ?></li><?php endforeach; ?></ol>
        <?php endif; ?>
        <ul class="ac-list ac-mt-sm"><?php foreach ($sg['reasons'] as $why): ?><li class="ac-sub"><?= ac_h($why) ?></li><?php endforeach; ?></ul>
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
        <?php else: foreach ($proposed as $it): $sid = (int) $it['student_id']; ?>
          <div class="ac-banner ac-banner--flat ac-mb-sm">
            <div class="ac-grow">
              <div class="ac-bannertitle"><?= ac_h((string) $it['title']) ?></div>
              <div class="ac-sub"><?= ac_h(ac_join([(string) $it['student_name'], (int) $it['duration_min'] . ' min', (string) ($it['composer'] ?? ''), (string) ($it['instrument'] ?? '')])) ?></div>
              <?php $tv = (string) ($it['teacher_verdict'] ?? ''); $tby = $d['verdict_by'][(int) ($it['teacher_id'] ?? 0)] ?? ($teachers[$sid] ?? 'Their teacher'); ?>
              <?php if ($tv === 'ready'): ?>
                <div class="ac-sub"><?= ac_pill('Teacher: ready', 'good') ?> <?= ac_h($tby) ?></div>
              <?php elseif ($tv === 'not_yet'): ?>
                <div class="ac-sub"><?= ac_pill('Teacher: not yet', 'warn') ?> <?= ac_h($tby) ?> — “<?= ac_h((string) $it['teacher_note']) ?>”</div>
              <?php else: ?>
                <div class="ac-sub"><?= isset($teachers[$sid]) ? 'Waiting for ' . ac_h($teachers[$sid]) . ' to say whether it is ready (asked in their portal).' : 'No current teacher on record — ask whoever taught the piece.' ?></div>
              <?php endif; ?>
              <?php if ($editable): ?>
                <details class="ac-disclose"><summary class="ac-btn ac-btn--sm ac-btn--ghost">Not this time…</summary>
                  <?php ac_form('recital_decide', 'events', $hid + ['item_id' => (int) $it['id'], 'decision' => 'declined']); ?>
                    <label class="ac-field"><span class="ac-label">A sentence for <?= ac_h(explode(' ', (string) $it['student_name'])[0]) ?>: why not now, and what to bring next</span>
                      <textarea class="ac-textarea" name="note" rows="2" required minlength="8" maxlength="1000"></textarea></label>
                    <div class="ac-row"><button type="submit" class="ac-btn ac-btn--sm">Send kindly</button></div>
                  <?php ac_form_end(); ?>
                </details>
              <?php endif; ?>
            </div>
            <?php if ($editable) ac_action_btn('recital_decide', 'events', $hid + ['item_id' => (int) $it['id'], 'decision' => 'accepted'], 'Accept', 'ac-btn ac-btn--sm ac-btn--primary',
                ($it['teacher_verdict'] ?? '') === 'not_yet' ? 'Their teacher said not yet. Accept anyway?' : ''); ?>
          </div>
        <?php endforeach; endif; ?>
      </div>
    <?php ac_card_close($editable ? 'Accepting places a piece at the end of its section; ordering is a separate step.' : ''); ?>
    <?php endif; ?>

    <?php if ($editable): ?>
    <?php ac_card_open('Place a piece'); ?>
      <div class="ac-cardbody">
        <?php ac_form('recital_add_item', 'events', $hid); ?>
          <label class="ac-field"><span class="ac-label">Student</span>
            <select class="ac-select" name="student_id" required><option value="">Choose…</option>
              <?php foreach ($d['students'] as $s): ?><option value="<?= (int) $s['id'] ?>"><?= ac_h((string) $s['name']) ?></option><?php endforeach; ?>
            </select></label>
          <label class="ac-field"><span class="ac-label">Work</span><input class="ac-input" name="title" required maxlength="200"></label>
          <div class="ac-grid ac-grid--2">
            <label class="ac-field"><span class="ac-label">Composer (with dates)</span><input class="ac-input" name="composer" maxlength="160" placeholder="Fela Sowande (1905–1987)"></label>
            <label class="ac-field"><span class="ac-label">Movement</span><input class="ac-input" name="movement" maxlength="160"></label>
            <label class="ac-field"><span class="ac-label">Instrument</span><input class="ac-input" name="instrument" maxlength="80"></label>
            <label class="ac-field"><span class="ac-label">Accompanist</span><input class="ac-input" name="accompanist" maxlength="160"></label>
            <label class="ac-field"><span class="ac-label">Minutes</span><input class="ac-input" type="number" name="duration_min" min="1" max="60" value="4"></label>
          </div>
          <div class="ac-row"><button type="submit" class="ac-btn ac-btn--sm ac-btn--primary">Add to the programme</button></div>
        <?php ac_form_end(); ?>
      </div>
    <?php ac_card_close('The student and their guardians are told. Beginners\' pieces run about a minute; older students\' three or four.'); ?>
    <?php endif; ?>

    <?php if (!empty($d['no_photo'])): ?>
    <?php ac_card_open('Photographer\'s brief', count($d['no_photo']) . ' not to photograph'); ?>
      <div class="ac-cardbody">
        <ul class="ac-list">
          <?php foreach ($d['no_photo'] as $row): ?><li><?= ac_h((string) $row['student_name']) ?> <span class="ac-sub">· <?= ac_h(implode(', ', $row['slots'])) ?></span></li><?php endforeach; ?>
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

    <?php if (!in_array($status, ['completed', 'cancelled'], true)): ?>
    <?php ac_card_open('Details'); ?>
      <div class="ac-cardbody">
        <details class="ac-disclose"><summary class="ac-btn ac-btn--sm">Change the details…</summary>
        <?php ac_form('recital_update', 'events', $hid + ['interval_after' => (string) ($r['interval_after'] ?? ''), 'interval_min' => (int) ($r['interval_min'] ?? 15)]); ?>
          <label class="ac-field"><span class="ac-label">Title</span><input class="ac-input" name="title" required maxlength="200" value="<?= ac_h((string) $r['title']) ?>"></label>
          <label class="ac-field"><span class="ac-label">Subtitle</span><input class="ac-input" name="subtitle" maxlength="200" value="<?= ac_h((string) ($r['subtitle'] ?? '')) ?>"></label>
          <label class="ac-field"><span class="ac-label">Venue</span><input class="ac-input" name="venue" maxlength="200" value="<?= ac_h((string) ($r['venue'] ?? '')) ?>"></label>
          <label class="ac-field"><span class="ac-label">Begins (Lagos time)</span><input class="ac-input" type="datetime-local" name="starts_at" value="<?= ac_h($dtl($r['starts_at'])) ?>"></label>
          <label class="ac-field"><span class="ac-label">Doors open</span><input class="ac-input" type="datetime-local" name="doors_open_at" value="<?= ac_h($dtl($r['doors_open_at'])) ?>"></label>
          <label class="ac-field"><span class="ac-label">Pieces close</span><input class="ac-input" type="datetime-local" name="submissions_close_at" value="<?= ac_h($dtl($r['submissions_close_at'])) ?>"></label>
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
