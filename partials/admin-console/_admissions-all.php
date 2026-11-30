<?php
/**
 * Admissions → All applications: every way in, in one list, from the
 * admissions model (schema v115 — api/modules/admissions/lib/admission-model.php).
 * Filter by kind and stage; the card shows what the family sees, the decision,
 * possible duplicates (keyed on the PERSON, never merged), the stage moves and
 * the conversion. Every form posts to an adm_* handler in admin/index.php.
 */
declare(strict_types=1);
/** @var array $d */
$A = $d['all'] ?? [];
$c = $A['counts'] ?? ['kind' => [], 'stage' => [], 'total' => 0];
$det = $A['detail'] ?? null;
$kindNow = (string) ($A['kind'] ?? '');
$stageNow = (string) ($A['stage'] ?? 'open');
$kinds = ['' => 'Every kind', 'student' => 'Year-round', 'summer' => 'Summer', 'scholarship' => 'Scholars Initiative', 'instructor' => 'Faculty'];
$stages = ['open' => 'Open', 'submitted' => 'Received', 'under_review' => 'Under review', 'assessment' => 'Assessment',
           'decision_made' => 'Decision made', 'offer_accepted' => 'Offer accepted', 'enrolled' => 'Enrolled', 'closed' => 'Closed', '' => 'Everything'];
$tone = static fn(string $st, ?string $o = null) => ['enrolled' => 'good', 'closed' => '', 'decision_made' => $o === 'waitlist' ? 'warn' : 'accent',
    'offer_accepted' => 'good', 'submitted' => 'warn', 'under_review' => 'warn', 'assessment' => 'warn'][$st] ?? '';
$keep = static fn(array $extra = []) => array_filter(['type' => 'all', 'kind' => $kindNow, 'stage' => $stageNow] + $extra, static fn($v) => $v !== '' && $v !== null);
?>
<div class="ac-tabs" aria-label="Kind">
  <?php foreach ($kinds as $k => $label):
    $n = $k === '' ? (int) ($c['total'] ?? 0) : (int) ($c['kind'][$k] ?? 0); ?>
    <a class="ac-tab" href="<?= ac_h(ac_url('admissions', array_filter(['type' => 'all', 'kind' => $k, 'stage' => $stageNow], static fn($v) => $v !== ''))) ?>"
       <?= $kindNow === $k ? 'aria-current="true"' : '' ?>><?= ac_h($label) ?><span class="ac-tabn"><?= $n ?></span></a>
  <?php endforeach; ?>
</div>
<div class="ac-toolbar">
<div class="ac-tabs" aria-label="Stage">
  <?php foreach ($stages as $k => $label): ?>
    <a class="ac-tab" href="<?= ac_h(ac_url('admissions', array_filter(['type' => 'all', 'kind' => $kindNow, 'stage' => $k === '' ? 'all' : $k], static fn($v) => $v !== ''))) ?>"
       <?= ($stageNow === $k || ($k === '' && $stageNow === 'all')) ? 'aria-current="true"' : '' ?>><?= ac_h($label) ?><?php if ($k !== ''): ?><span class="ac-tabn"><?= (int) ($c['stage'][$k] ?? 0) ?></span><?php endif; ?></a>
  <?php endforeach; ?>
</div>
  <form method="get" class="ac-searchform" role="search">
    <input type="hidden" name="v" value="admissions"><input type="hidden" name="type" value="all">
    <?php if ($kindNow !== ''): ?><input type="hidden" name="kind" value="<?= ac_h($kindNow) ?>"><?php endif; ?>
    <input type="hidden" name="stage" value="<?= ac_h($stageNow) ?>">
    <input class="ac-input ac-input--sm ac-searchbox" type="search" name="q" aria-label="Search every application by name, email or reference"
           value="<?= ac_h($d['q'] ?? '') ?>" placeholder="Name, email or reference…">
    <button type="submit" class="ac-btn ac-btn--sm">Find</button>
  </form>
</div>

<?php if ((int) ($c['total'] ?? 0) === 0): ?>
  <?php ac_banner('warn', 'fa-circle-info', '<strong>The admissions model is empty.</strong> New applications land here as they are submitted; older ones arrive when the copy runs (below). Until then the Year-round, Summer and Scholars lists show them as before.'); ?>
<?php endif; ?>

<div class="ac-cols ac-cols--main ac-cols--md">
  <div class="ac-stack">
  <div class="ac-card">
    <div class="ac-tablewrap">
      <table class="ac-table">
        <thead><tr><th>Applicant</th><th>Kind</th><th>Stage</th><th class="ac-num">Waiting</th><th></th></tr></thead>
        <tbody>
          <?php if (!($A['rows'] ?? [])): ?>
            <?php ac_table_empty(5, 'Nothing matches that filter.'); ?>
          <?php else: foreach ($A['rows'] as $r):
            $days = mam_console_days_since((string) ($r['submitted_at'] ?: $r['created_at']));
            $sel = $det && (int) $det['id'] === (int) $r['id']; ?>
            <tr class="<?= $sel ? 'is-selected' : '' ?>">
              <td>
                <div class="ac-strong"><?= ac_h((string) $r['applicant_name'] ?: '—') ?></div>
                <?= ac_meta1([(string) $r['reference'], (string) ($r['relationship'] === 'guardian' ? 'by ' . ($r['guardian_name'] ?: 'a guardian') : '')]) ?>
              </td>
              <td><?= ac_tag((string) $r['kind_short']) ?>
                <?php if ((int) $r['needs_assessment'] === 1 && !in_array((string) $r['stage'], ['enrolled', 'closed'], true)): ?><?= ac_pill('Assess', 'warn') ?><?php endif; ?>
                <?php if ((int) $r['duplicates'] > 0): ?><?= ac_pill('Possible duplicate', 'bad') ?><?php endif; ?></td>
              <td><?= ac_pill((string) $r['stage_label'], $tone((string) $r['stage'], $r['outcome'] ?? null)) ?></td>
              <td class="ac-num"><?= in_array((string) $r['stage'], ['enrolled', 'closed'], true) ? '—' : $days . 'd' ?></td>
              <td class="ac-num"><a class="ac-btn ac-btn--sm" href="<?= ac_h(ac_url('admissions', $keep(['app' => (int) $r['id']]))) ?>">Open</a></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <div class="ac-cardfoot">One stage machine for every kind, in the words families read. Decisions, moves and enrolment post here; the old status columns are kept in step, so the Year-round, Summer, Scholars and Faculty screens still show the same thing.</div>
  </div>

  <?php if ($A['review'] ?? []): ?>
    <?php ac_card_open('Needs a person', count($A['review']) . ' open'); ?>
      <div class="ac-cardbody ac-stack">
        <?php foreach ($A['review'] as $rv): $ev = $rv['evidence']; ?>
          <div class="ac-def-block">
            <div class="ac-strong"><?= ac_h($rv['meta']['label']) ?></div>
            <div class="ac-sub"><?= ac_h($rv['meta']['ask']) ?></div>
            <?php if (!empty($ev['first']) && !empty($ev['second'])): ?>
              <div class="ac-sub"><?= ac_h(ac_join([$ev['first']['reference'], $ev['first']['kind'], $ev['first']['name'], $ev['first']['dob'], $ev['first']['stage']])) ?></div>
              <div class="ac-sub"><?= ac_h(ac_join([$ev['second']['reference'], $ev['second']['kind'], $ev['second']['name'], $ev['second']['dob'], $ev['second']['stage']])) ?></div>
            <?php else: ?>
              <div class="ac-sub"><?= ac_h(ac_join(array_map('strval', array_filter($ev, 'is_scalar')))) ?></div>
            <?php endif; ?>
            <?php ac_form('adm_review_decide', 'admissions', ['id' => (int) $rv['id']], 'class="ac-row ac-mt"'); ?>
              <select class="ac-select ac-select--sm" name="decision" aria-label="Decision" required>
                <?php foreach ($rv['meta']['decisions'] as $dc): ?>
                  <option value="<?= ac_h($dc) ?>"><?= ac_h(['close_duplicate' => 'Close the later one as a duplicate', 'not_duplicate' => 'Different applications', 'dismiss' => 'Dismiss'][$dc] ?? $dc) ?></option>
                <?php endforeach; ?>
              </select>
              <input class="ac-input ac-input--sm" name="note" maxlength="500" placeholder="Note (required except to close)" aria-label="Note">
              <button type="submit" class="ac-btn ac-btn--sm">Decide</button>
            <?php ac_form_end(); ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php ac_card_close('Nothing here is merged or closed by code: each item waits for a person.'); ?>
  <?php endif; ?>

  <?php ac_card_open('The copy', 'mode: ' . (string) ($A['copy_mode'] ?? 'report')); ?>
    <div class="ac-cardbody">
      <p class="ac-sub">Fills this list from the four application tables. <strong>Report</strong> runs it and rolls it back, so you see what it would do; <strong>Copy now</strong> writes. It never changes the old tables, merges, closes or emails. The nightly job follows the <code>admission_copy_mode</code> setting.</p>
      <?php if (!empty($A['last_run'])): $lr = json_decode((string) $A['last_run']['counts'], true) ?: []; ?>
        <p class="ac-sub">Last run: <?= ac_h(ac_join([(string) $A['last_run']['mode'], (string) $A['last_run']['finished_at'],
            'applications ' . sprintf('%+d', (int) ($lr['delta']['applications'] ?? 0)), 'review open ' . (int) ($lr['after']['review_open'] ?? 0)])) ?></p>
      <?php endif; ?>
      <div class="ac-row">
        <?php ac_form('adm_copy_run', 'admissions', ['mode' => 'report'], 'class="ac-row"'); ?><button type="submit" class="ac-btn ac-btn--sm">Report</button><?php ac_form_end(); ?>
        <?php ac_form('adm_copy_run', 'admissions', ['mode' => 'apply'], 'class="ac-row" onsubmit="return confirm(' . ac_h(json_encode('Copy now? Headers, choices and decisions are written. Nothing old is changed, merged or emailed.')) . ')"'); ?><button type="submit" class="ac-btn ac-btn--sm">Copy now</button><?php ac_form_end(); ?>
      </div>
    </div>
  <?php ac_card_close('Running the copy needs the settings capability.'); ?>
  </div>

  <div class="ac-stack">
    <?php if (!$det): ?>
      <?php ac_card_open('Application'); ?>
        <div class="ac-cardbody"><?php ac_empty('No application selected', 'Open one from the list.'); ?></div>
      <?php ac_card_close(); ?>
    <?php else:
      $fv = $det['family_view'];
      $dc = $det['decision'];
      $kind = (string) $det['kind']; ?>
      <?php ac_card_open((string) $det['applicant_name'] ?: '—', ac_join([(string) $det['reference'], (string) $det['kind_short']]),
          ac_pill((string) $det['stage_label'], $tone((string) $det['stage'], $dc['outcome'] ?? null))); ?>
        <div class="ac-cardbody">
          <div class="ac-defs">
            <?php
              $ch = array_map(static fn($x) => ac_join([(string) ($x['course_name'] ?? '') ?: ((string) ($x['instrument_text'] ?? '') !== '' ? '“' . $x['instrument_text'] . '” (not a course)' : 'No course'),
                  (string) ($x['level_name'] ?? '') ?: ($kind === 'instructor' ? '' : 'level: the assessment sets it'), (string) ($x['programme_name'] ?? ''),
                  ($x['expression'] ?? '') === 'all' ? 'all three expressions' : (string) ($x['expression'] ?? ''), (string) ($x['mode'] ?? '')]), $det['choices']);
              ac_def($kind === 'instructor' ? 'Would teach' : 'Applying for', $ch ? implode('<br>', array_map('ac_h', $ch)) : '<span class="ac-sub">—</span>');
              if ((int) $det['needs_assessment'] === 1) ac_def('Assessment', ac_pill('Needs the assessment to place', 'warn'));
              ac_def('Learner', ac_h(ac_join([(string) $det['applicant_email'] ?: 'no email of their own', (string) ($det['applicant_dob'] ?? '')])));
              if ($det['relationship'] === 'guardian') ac_def('Guardian', ac_h(ac_join([(string) $det['guardian_name'], (string) $det['guardian_email']])) . ' <span class="ac-subi">applied, signs and is written to</span>');
              ac_def('Person', $det['applicant_person_id'] ? 'Keyed to person #' . (int) $det['applicant_person_id'] : '<span class="ac-sub">Not keyed to a person yet (the identity copy has not reached them, or the application is held)</span>');
              ac_def('Applied', ac_h(ac_join([mam_adm_date_words($det['submitted_at'] ?? null), (string) ($det['intake_label'] ?? '')])));
              if (!empty($det['intake_term'])) {
                  ac_def('Intake', ac_h((string) $det['intake_term']['label'] . ' ' . (string) $det['intake_term']['year_label']) . ' <span class="ac-subi">'
                      . ac_h(mam_adm_date_words((string) $det['intake_term']['starts_on'])) . ' – ' . ac_h(mam_adm_date_words((string) $det['intake_term']['ends_on'])) . '</span>');
              } elseif ((string) ($det['intake_label'] ?? '') !== '') {
                  ac_def('Intake', ac_h((string) $det['intake_label']) . ' <span class="ac-subi">not on the academic calendar yet</span>');
              }
              if ($dc) ac_def('Decision', ac_h(ac_join([['offer' => 'Offer', 'waitlist' => 'Waiting list', 'decline' => 'Decline'][$dc['outcome']] ?? $dc['outcome'],
                  mam_adm_aid_label($dc), !empty($dc['expires_at']) ? 'held until ' . mam_adm_date_words($dc['expires_at']) : '', !empty($dc['accepted_at']) ? 'accepted' : '',
                  ($dc['source'] ?? '') === 'legacy' ? 'copied from the old status' : ''])));
              if (!empty($det['fee_invoice_id'])) ac_def('Invoice', ac_h((string) (mam_db_row('SELECT public_ref FROM fee_invoices WHERE id = ?', [(int) $det['fee_invoice_id']])['public_ref'] ?? '')));
              if ($det['old_link']) ac_def('Old screen', '<a href="' . ac_h(ac_url($det['old_link'][0], $det['old_link'][1])) . '">Open the ' . ac_h(strtolower((string) $det['kind_short'])) . ' record</a>');
            ?>
          </div>
        </div>
      <?php ac_card_close(); ?>

      <?php if ($det['duplicates']): ?>
        <?php ac_card_open('Possible duplicate'); ?>
          <div class="ac-cardbody ac-stack">
            <?php foreach ($det['duplicates'] as $dup): ?>
              <div>
                <p class="ac-sub"><strong><?= ac_h((string) $dup['reference']) ?></strong> · <?= ac_h(mam_adm_kind_short((string) $dup['kind'])) ?> ·
                  <?= ac_h(mam_adm_stage_label((string) $dup['kind'], (string) $dup['stage'])) ?> ·
                  <?= ac_h($dup['basis'] === 'person' ? 'the same person' : 'same name, birth date and email (identity not copied yet)') ?>
                  · <a href="<?= ac_h(ac_url('admissions', $keep(['app' => (int) $dup['id']]))) ?>">Open</a></p>
                <?php ac_form('adm_close_duplicate', 'admissions', ['adm' => (int) $det['id'], 'of' => (int) $dup['id']], 'class="ac-row" onsubmit="return confirm(' . ac_h(json_encode('Close this application as a repeat of ' . $dup['reference'] . '? The family is told; the other one carries on.')) . ')"'); ?>
                  <input class="ac-input ac-input--sm" name="note" maxlength="500" placeholder="Note for the record (optional)" aria-label="Note">
                  <button type="submit" class="ac-btn ac-btn--sm">Close this one as a duplicate</button>
                <?php ac_form_end(); ?>
                <?php ac_form('adm_not_duplicate', 'admissions', ['adm' => (int) $det['id'], 'of' => (int) $dup['id']], 'class="ac-row ac-mt"'); ?>
                  <input class="ac-input ac-input--sm" name="note" maxlength="500" required placeholder="Why they are different" aria-label="Why they are different">
                  <button type="submit" class="ac-btn ac-btn--sm">Different applications</button>
                <?php ac_form_end(); ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php ac_card_close('Never merged: a person decides, and either way it is recorded.'); ?>
      <?php endif; ?>

      <?php ac_card_open('What the family sees', '/status'); ?>
        <div class="ac-cardbody">
          <ol class="ac-list">
            <?php foreach ($fv['timeline'] as $s): ?>
              <li><?= $s['state'] === 'done' ? '✓' : ($s['state'] === 'current' ? '●' : '○') ?> <?= $s['state'] === 'current' ? '<strong>' . ac_h($s['label']) . '</strong>' : ac_h($s['label']) ?>
                <?php if ($s['date'] !== '' && $s['state'] !== 'upcoming'): ?><span class="ac-sub"> · <?= ac_h(mam_adm_date_words($s['date'])) ?></span><?php endif; ?></li>
            <?php endforeach; ?>
          </ol>
          <p class="ac-mt"><strong>Next:</strong> <?= ac_h($fv['next']['text']) ?></p>
          <?php if ($fv['reason']): ?><p class="ac-sub">Reason shown: <?= ac_h($fv['reason']) ?></p><?php endif; ?>
        </div>
      <?php ac_card_close(); ?>

      <?php if (!in_array((string) $det['stage'], ['enrolled', 'closed'], true)): ?>
        <?php ac_card_open('Decision'); ?>
          <div class="ac-cardbody">
            <?php ac_form('adm_decide', 'admissions', ['adm' => (int) $det['id']]); ?>
              <div class="ac-grid">
                <label class="ac-field"><span class="ac-label">Outcome</span>
                  <select class="ac-select" name="outcome" required>
                    <option value="">Choose…</option>
                    <option value="offer"><?= ac_h(['scholarship' => 'Award', 'instructor' => 'Offer a place on the faculty', 'summer' => 'Confirm a place'][$kind] ?? 'Offer a place') ?></option>
                    <option value="waitlist">Waiting list</option>
                    <option value="decline">Decline</option>
                  </select></label>
                <?php if (in_array($kind, ['student', 'summer'], true)):
                  $first = $det['choices'][0] ?? []; ?>
                  <label class="ac-field"><span class="ac-label">Course</span>
                    <select class="ac-select" name="course"><option value="">As applied</option>
                      <?php foreach (mam_db_all('SELECT code, name FROM courses WHERE active = 1 ORDER BY name') as $o): ?>
                        <option value="<?= ac_h($o['code']) ?>"<?= ($first['course_code'] ?? '') === $o['code'] ? ' selected' : '' ?>><?= ac_h($o['name']) ?></option>
                      <?php endforeach; ?></select></label>
                  <?php if ($kind === 'student'): ?>
                  <label class="ac-field"><span class="ac-label">Level</span>
                    <select class="ac-select" name="level"><option value="">As applied / the assessment sets it</option>
                      <?php foreach (mam_db_all('SELECT code, name FROM levels ORDER BY sort_order, id') as $o): ?>
                        <option value="<?= ac_h($o['code']) ?>"<?= ($first['level_code'] ?? '') === $o['code'] ? ' selected' : '' ?>><?= ac_h($o['name']) ?></option>
                      <?php endforeach; ?></select></label>
                  <label class="ac-field"><span class="ac-label">Programme</span>
                    <select class="ac-select" name="programme"><option value="">As applied</option>
                      <?php foreach (mam_db_all('SELECT code, name FROM programs WHERE active = 1 ORDER BY name') as $o): ?>
                        <option value="<?= ac_h($o['code']) ?>"<?= ($first['programme_code'] ?? '') === $o['code'] ? ' selected' : '' ?>><?= ac_h($o['name']) ?></option>
                      <?php endforeach; ?></select></label>
                  <?php endif; ?>
                <?php endif; ?>
                <?php if ($kind !== 'instructor'): ?>
                  <label class="ac-field"><span class="ac-label">Aid with an offer</span>
                    <select class="ac-select" name="aid_kind"><option value="">None</option>
                      <option value="scholarship">Scholarship</option><option value="bursary">Bursary</option>
                      <option value="sibling">Sibling discount</option><option value="waiver">Fee waiver</option></select></label>
                  <label class="ac-field"><span class="ac-label">Aid % (or an amount)</span>
                    <input class="ac-input" name="aid_pct" inputmode="decimal" placeholder="e.g. 50"></label>
                  <label class="ac-field"><span class="ac-label">Aid amount, USD</span>
                    <input class="ac-input" name="aid_amount" inputmode="decimal" placeholder="e.g. 120.00"></label>
                <?php endif; ?>
                <label class="ac-field"><span class="ac-label">Offer held until</span>
                  <input class="ac-input" type="date" name="expires_at"></label>
                <label class="ac-field"><span class="ac-label">Reason the family can read</span>
                  <textarea class="ac-textarea" name="reason" rows="3" maxlength="2000" placeholder="Required to decline — it is emailed in these words."></textarea></label>
              </div>
              <div class="ac-row ac-mt">
                <button type="submit" class="ac-btn ac-btn--primary">Save the decision</button>
                <span class="ac-hint">Every decision is emailed to <?= ac_h($det['relationship'] === 'guardian' ? 'the guardian' : 'the applicant') ?> and shown on /status. Earlier decisions are kept.</span>
              </div>
            <?php ac_form_end(); ?>
            <?php if ($dc && $dc['outcome'] === 'offer' && empty($dc['accepted_at']) && in_array('offer_accepted', mam_adm_transitions()[$kind][(string) $det['stage']] ?? [], true)): ?>
              <?php ac_action_btn('adm_accept_offer', 'admissions', ['adm' => (int) $det['id']], 'The family accepted the offer', 'ac-btn ac-btn--sm ac-mt'); ?>
            <?php endif; ?>
          </div>
        <?php ac_card_close(); ?>
      <?php endif; ?>

      <?php if ($det['moves']): ?>
        <?php ac_card_open('Move the stage'); ?>
          <div class="ac-cardbody">
            <?php ac_form('adm_transition', 'admissions', ['adm' => (int) $det['id']]); ?>
              <div class="ac-grid">
                <label class="ac-field"><span class="ac-label">Move to</span>
                  <select class="ac-select" name="to" required><option value="">Choose…</option>
                    <?php foreach ($det['moves'] as $mv): ?><option value="<?= ac_h($mv) ?>"><?= ac_h($mv === 'closed' ? 'Closed' : mam_adm_stage_label($kind, $mv)) ?></option><?php endforeach; ?>
                  </select></label>
                <label class="ac-field"><span class="ac-label">If closing, why</span>
                  <select class="ac-select" name="closed_reason"><option value="">—</option>
                    <option value="withdrawn">Withdrawn</option><option value="not_this_intake">Not this intake</option><option value="expired">Lapsed</option>
                  </select></label>
                <label class="ac-field"><span class="ac-label">Note the family can read</span>
                  <input class="ac-input" name="reason" maxlength="500"></label>
              </div>
              <div class="ac-row ac-mt"><button type="submit" class="ac-btn">Move</button>
                <span class="ac-hint">The assessment and every closure are emailed. A refusal is a decision (above), not a move.</span></div>
            <?php ac_form_end(); ?>
          </div>
        <?php ac_card_close(); ?>
      <?php endif; ?>

      <?php if ($det['convertible'] && ($kind === 'instructor' || ($dc && $dc['outcome'] === 'offer') || in_array((string) $det['stage'], ['offer_accepted'], true))):
        $feeOpen = false; $held = false;
        if ($kind === 'student') {
            $fa = mam_db_row('SELECT * FROM applications WHERE id = ?', [(int) $det['source_id']]);
            $feeOpen = $fa && !mam_enrol_fee_settled($fa);
            $held = $fa && mam_application_identity_held($fa) !== null;
        } elseif ($kind === 'summer') {
            $held = (string) (mam_db_row('SELECT identity_hold FROM summer_applications WHERE id = ?', [(int) $det['source_id']])['identity_hold'] ?? '') !== '';
        } ?>
        <?php ac_card_open($kind === 'instructor' ? 'Take on' : 'Enrol'); ?>
          <div class="ac-cardbody">
            <?php ac_form('adm_convert', 'admissions', ['adm' => (int) $det['id']]); ?>
              <p class="ac-sub"><?= ac_h($kind === 'instructor'
                  ? 'Makes their instructor account (an invitation to choose a password, never a password) and records that they joined the faculty.'
                  : 'Makes the account and the guardian’s, places them in the class the decision names (with the safeguarding check on the teacher), issues the placement’s fee invoice with the aid applied, the ID card, and marks them enrolled.') ?></p>
              <?php if ($kind === 'student'): ?>
                <label class="ac-field"><span class="ac-label"><input type="checkbox" name="confirm_enrol" value="1" required> I have checked the payment and the class</span></label>
                <?php if ($feeOpen): ?>
                  <label class="ac-field"><span class="ac-label"><input type="checkbox" name="waive_fee" value="1"> Waive the registration fee</span></label>
                  <label class="ac-field"><span class="ac-label">Why it is waived</span><input class="ac-input" name="waiver_reason" maxlength="500"></label>
                <?php endif; ?>
              <?php endif; ?>
              <?php if ($held): ?>
                <label class="ac-field"><span class="ac-label"><input type="checkbox" name="identity_confirmed" value="1"> I have checked: this is the same person who already holds this email</span></label>
              <?php endif; ?>
              <div class="ac-row ac-mt"><button type="submit" class="ac-btn ac-btn--primary"><?= ac_h($kind === 'instructor' ? 'Take on' : 'Enrol') ?></button></div>
            <?php ac_form_end(); ?>
          </div>
        <?php ac_card_close($kind === 'instructor' ? 'Taking on a teacher needs the users capability.' : 'The invoice is issued only by an admin who may issue invoices, and never when tuition was paid or is being paid on the application.'); ?>
      <?php endif; ?>

      <?php ac_card_open('History'); ?>
        <div class="ac-cardbody">
          <ul class="ac-list">
            <?php foreach ($det['events'] as $ev): ?>
              <li><span class="ac-sub"><?= ac_h(substr((string) $ev['created_at'], 0, 16)) ?></span>
                <?= ac_h(ac_join([$ev['from_stage'] ? mam_adm_stage_label($kind, (string) $ev['from_stage']) . ' → ' . mam_adm_stage_label($kind, (string) $ev['to_stage'], $ev['closed_reason'] ?? null)
                    : mam_adm_stage_label($kind, (string) $ev['to_stage'], $ev['closed_reason'] ?? null), (string) $ev['what'], (string) ($ev['actor_name'] ?? ''), (string) ($ev['reason'] ?? '')])) ?></li>
            <?php endforeach; ?>
            <?php foreach ($det['notices'] as $n): ?>
              <li><span class="ac-sub"><?= ac_h(substr((string) ($n['sent_at'] ?: $n['created_at']), 0, 16)) ?></span>
                Letter “<?= ac_h(str_replace('_', ' ', (string) $n['template'])) ?>” — <?= ac_h(['sent' => 'sent to ' . ($n['to_email'] ?? ''), 'failed' => 'not sent yet (retried)', 'queued' => 'queued', 'skipped' => 'no address to write to'][(string) $n['status']] ?? (string) $n['status']) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php ac_card_close(); ?>
    <?php endif; ?>
  </div>
</div>
