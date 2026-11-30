<?php
/**
 * The guided decision panel (admission-decide.php, schema v117) — drawn on
 * every admissions card: All applications, Year-round, Summer, the Scholars
 * Initiative and Faculty. It replaced a "Move to: Choose the next step…"
 * select and a reason box.
 *
 * The SERVER decides what is shown: the stepper, the readiness checklist and
 * the moves all come from mam_adm_next_actions(). This file only lays them
 * out: the recommended move first and open, the other allowed moves as
 * closed composers, the refused ones listed with their reason and where to
 * fix it. Every form posts `adm_act` (or a fix) to admin/index.php, which asks
 * the server again before doing anything.
 *
 * ac_adm_decide($admId, $screen, $back, $self):
 *   $screen  the console screen the forms return to (admissions | faculty)
 *   $back    which list: all | year | summer | scholarship | faculty
 *   $self    the current page's params, for the "ask for a suggestion" link
 */
declare(strict_types=1);

function ac_adm_decide(int $admId, string $screen, string $back, array $self = []): void {
    $na = mam_console_try('adm.decide.' . $admId, fn() => mam_adm_next_actions($admId), null);
    if (!$na) return;
    $h = mam_adm_get($admId);
    $kind = (string) $h['kind'];
    $hidden = ['adm' => $admId, '_back' => $back];
    $st = $na['stepper'];
    $byKey = [];
    foreach ($na['actions'] as $a) $byKey[$a['key']] = $a;
    $fixHref = static fn(array $fix) => isset($fix['screen']) ? ac_url((string) $fix['screen'], (array) ($fix['params'] ?? [])) : '#adm-act-' . $admId . '-' . $fix['act'];
    ?>
  <?php ac_card_open('Decide', !empty($st['final']) ? $st['label'] : $st['label'] . ' · ' . $st['days'] . ' day' . ($st['days'] === 1 ? '' : 's') . ' at this stage',
      $st['overdue'] ? ac_pill('Overdue', 'bad') : ''); ?>
    <div class="ac-cardbody ac-dec">
      <ol class="ac-steps" aria-label="Stages of this application">
        <?php foreach ($st['steps'] as $s): ?>
          <li class="ac-step is-<?= ac_h($s['state']) ?>"<?= $s['state'] === 'current' ? ' aria-current="step"' : '' ?>>
            <span class="ac-step-dot" aria-hidden="true"><?php if ($s['state'] === 'done'): ?><i class="fa-solid fa-check"></i><?php elseif ($s['state'] === 'outcome'): ?><i class="fa-solid fa-xmark"></i><?php endif; ?></span>
            <span class="ac-step-label"><?= ac_h($s['label']) ?><?php if ($s['state'] !== 'upcoming'): ?><span class="ac-vh"> (<?= ['done' => 'done', 'outcome' => 'final outcome'][$s['state']] ?? 'now' ?>)</span><?php endif; ?></span>
          </li>
        <?php endforeach; ?>
      </ol>
      <?php if ($st['sla']): ?>
        <p class="ac-dec-sla<?= $st['overdue'] ? ' is-overdue' : '' ?>"><i class="fa-solid <?= $st['overdue'] ? 'fa-clock' : 'fa-calendar' ?>" aria-hidden="true"></i> <?= ac_h($st['sla']) ?></p>
      <?php endif; ?>

      <?php if ($na['readiness']): ?>
        <h3 class="ac-dec-h">Ready to decide?</h3>
        <ul class="ac-ready">
          <?php foreach ($na['readiness'] as $it):
            $icon = ['ok' => 'fa-circle-check', 'todo' => 'fa-circle-exclamation', 'wait' => 'fa-hourglass-half', 'na' => 'fa-circle-minus'][$it['state']] ?? 'fa-circle';
            $word = ['ok' => 'Done', 'todo' => 'To do', 'wait' => 'Waiting', 'na' => 'Not needed'][$it['state']] ?? ''; ?>
            <li class="ac-ready-item is-<?= ac_h($it['state']) ?>">
              <i class="fa-solid <?= ac_h($icon) ?>" aria-hidden="true"></i>
              <div class="ac-ready-main">
                <span class="ac-ready-label"><?= ac_h($it['label']) ?> <span class="ac-ready-state"><?= ac_h($word) ?></span></span>
                <span class="ac-sub"><?= ac_h($it['detail']) ?></span>
                <?php if ($it['fix']): ?>
                  <?php if (($it['fix']['act'] ?? '') === 'identity'): ?>
                    <?php ac_form('adm_act', $screen, $hidden + ['act' => 'identity'], 'class="ac-row ac-mt-sm" onsubmit="return confirm(' . ac_h(json_encode('Release the hold? Only if you have checked this application is for the same person who already holds the email.')) . ')"'); ?>
                      <button type="submit" class="ac-btn ac-btn--sm">Release the hold: same person</button>
                    <?php ac_form_end(); ?>
                  <?php elseif (($it['fix']['act'] ?? '') === 'waiver'): ?>
                    <?php ac_form('adm_act', $screen, $hidden + ['act' => 'waiver'], 'class="ac-row ac-mt-sm"'); ?>
                      <input class="ac-input ac-input--sm ac-grow" name="reason" maxlength="500" required aria-label="Why the registration fee is waived" placeholder="Why it is waived (kept on the application)">
                      <button type="submit" class="ac-btn ac-btn--sm">Record the waiver</button>
                    <?php ac_form_end(); ?>
                  <?php else: ?>
                    <a class="ac-ready-fix" href="<?= ac_h($fixHref($it['fix'])) ?>"><?= ac_h($it['fix']['label']) ?></a>
                  <?php endif; ?>
                <?php endif; ?>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>

      <?php if (mam_adm_ai_available($h)): ac_adm_suggestion($h, $self); endif; ?>

      <?php if (!$na['actions']): ?>
        <p class="ac-note ac-mt"><?= ac_h((string) $na['why_none']) ?></p>
      <?php else: ?>
        <h3 class="ac-dec-h">Next</h3>
        <?php if (!$na['primary'] && $na['why_none']): ?><p class="ac-note"><?= ac_h($na['why_none']) ?></p><?php endif; ?>
        <div class="ac-dec-list">
          <?php foreach ($na['actions'] as $a): ?>
            <?php if (!$a['enabled']): ?>
              <div class="ac-dec-act is-off" id="adm-act-<?= (int) $admId ?>-<?= ac_h($a['key']) ?>">
                <div class="ac-dec-sum">
                  <span class="ac-dec-verb"><?= ac_h($a['label']) ?></span>
                  <span class="ac-sub"><?= ac_h($a['consequence']) ?></span>
                </div>
                <ul class="ac-dec-blockers" aria-label="Why <?= ac_h(lcfirst($a['label'])) ?> is not open">
                  <?php foreach ($a['blockers'] as $b): ?>
                    <li><i class="fa-solid fa-ban" aria-hidden="true"></i> <?= ac_h($b['text']) ?><?php if (!empty($b['fix'])): ?> · <a href="<?= ac_h($fixHref($b['fix'])) ?>"><?= ac_h($b['fix']['label']) ?></a><?php endif; ?></li>
                  <?php endforeach; ?>
                </ul>
                <button type="button" class="ac-btn ac-btn--sm" disabled><?= ac_h($a['label']) ?></button>
              </div>
            <?php else: ?>
              <details class="ac-dec-act<?= $a['recommended'] ? ' is-rec' : '' ?>" id="adm-act-<?= (int) $admId ?>-<?= ac_h($a['key']) ?>"<?= $a['recommended'] ? ' open' : '' ?>>
                <summary class="ac-dec-sum">
                  <span class="ac-dec-verb"><?= ac_h($a['label']) ?><?php if ($a['recommended']): ?> <?= ac_pill('Recommended', 'accent') ?><?php endif; ?></span>
                  <span class="ac-sub"><?= ac_h($a['consequence']) ?></span>
                  <?php if ($a['recommended'] && $a['why'] !== ''): ?><span class="ac-dec-why">Why: <?= ac_h($a['why']) ?></span><?php endif; ?>
                </summary>
                <?php foreach ($a['cautions'] as $c): ?><p class="ac-dec-caution"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> <?= ac_h($c) ?></p><?php endforeach; ?>
                <?php ac_adm_composer($a, $h, $na, $screen, $hidden); ?>
              </details>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if (function_exists('ac_letters_line')) ac_letters_line($admId, $screen); ?>
    </div>
  <?php ac_card_close('The server decides which moves are open and checks again when you press one. A person always decides; nothing here moves an application on its own.'); ?>
<?php }

/** One move's form. */
function ac_adm_composer(array $a, array $h, array $na, string $screen, array $hidden): void {
    $kind = (string) $h['kind'];
    $id = (int) $h['id'];
    $f = 'adm-' . $id . '-' . $a['key'];
    $hid = $hidden + ['act' => $a['key']];
    $btn = static fn(string $label, string $cls = 'ac-btn ac-btn--primary') => '<div class="ac-row ac-mt"><button type="submit" class="' . $cls . '">' . ac_h($label) . '</button></div>';
    switch ($a['composer']) {
        case 'offer':
            $pv = mam_console_try('adm.offerpv.' . $id, fn() => mam_adm_offer_preview($id), null);
            $code = static function (string $t, ?int $v) { if (!$v) return ''; $r = mam_db_row("SELECT code FROM $t WHERE id = ?", [$v]); return (string) ($r['code'] ?? ''); };
            ac_form('adm_act', $screen, $hid, 'class="ac-dec-form"'); ?>
              <?php if (in_array($kind, ['student', 'summer'], true) && $pv): ?>
                <div class="ac-grid ac-grid--3 ac-dec-grid">
                  <label class="ac-field" for="<?= $f ?>-course"><span class="ac-label">Course</span>
                    <select class="ac-select" id="<?= $f ?>-course" name="course" required>
                      <option value="">Choose…</option>
                      <?php foreach (mam_db_all('SELECT code, name FROM courses WHERE active = 1 ORDER BY name') as $o): ?>
                        <option value="<?= ac_h($o['code']) ?>"<?= $code('courses', $pv['course_id']) === $o['code'] ? ' selected' : '' ?>><?= ac_h($o['name']) ?></option>
                      <?php endforeach; ?></select></label>
                  <?php if ($kind === 'student'): ?>
                  <label class="ac-field" for="<?= $f ?>-level"><span class="ac-label">Level</span>
                    <select class="ac-select" id="<?= $f ?>-level" name="level"><option value="">No level yet</option>
                      <?php foreach (mam_db_all('SELECT code, name FROM levels ORDER BY sort_order, id') as $o): ?>
                        <option value="<?= ac_h($o['code']) ?>"<?= $code('levels', $pv['level_id']) === $o['code'] ? ' selected' : '' ?>><?= ac_h($o['name']) ?></option>
                      <?php endforeach; ?></select></label>
                  <label class="ac-field" for="<?= $f ?>-prog"><span class="ac-label">Programme</span>
                    <select class="ac-select" id="<?= $f ?>-prog" name="programme"><option value="">As applied</option>
                      <?php foreach (mam_db_all('SELECT code, name FROM programs WHERE active = 1 ORDER BY name') as $o): ?>
                        <option value="<?= ac_h($o['code']) ?>"<?= $code('programs', $pv['programme_id']) === $o['code'] ? ' selected' : '' ?>><?= ac_h($o['name']) ?></option>
                      <?php endforeach; ?></select></label>
                  <?php endif; ?>
                </div>
                <p class="ac-hint">Filled in from <?= ac_h($pv['source'] !== '' ? $pv['source'] : 'nothing yet — choose the course') ?>.
                  <?php $co = $pv['cohort']; if ($co): ?>
                    Class: <strong><?= ac_h($co['title'] ?: 'a new class') ?></strong> —
                    <?= ac_h($co['new'] ? 'not made yet; it is made on enrolment.' : ($co['capacity'] === null ? 'no seat limit.' : $co['left'] . ' of ' . $co['capacity'] . ' seats left.')) ?>
                  <?php endif; ?></p>
                <?php if ($pv['alternatives']): ?>
                  <fieldset class="ac-dec-codes ac-mt">
                    <legend class="ac-label">That class is full. Offer a class with room instead</legend>
                    <?php foreach ($pv['alternatives'] as $i => $alt): ?>
                      <label class="ac-dec-code"><input type="radio" name="cohort_id" value="<?= (int) $alt['id'] ?>"<?= $i === 0 ? ' checked' : '' ?>> <?= ac_h($alt['words']) ?></label>
                    <?php endforeach; ?>
                    <label class="ac-dec-code"><input type="radio" name="cohort_id" value="0"> The placement above (refused while it is full)</label>
                  </fieldset>
                  <p class="ac-hint">The letter says it is a different class, and the family can answer “we would rather wait for our first choice” — that puts them on its waiting list.</p>
                <?php endif; ?>
              <?php endif; ?>
              <?php if ($kind !== 'instructor'): ?>
                <div class="ac-grid ac-grid--3 ac-dec-grid ac-mt">
                  <label class="ac-field" for="<?= $f ?>-aid"><span class="ac-label">Aid with the offer</span>
                    <select class="ac-select" id="<?= $f ?>-aid" name="aid_kind"><option value="">None</option>
                      <option value="scholarship">Scholarship</option><option value="bursary">Bursary</option>
                      <option value="sibling">Sibling discount</option><option value="waiver">Fee waiver</option></select></label>
                  <label class="ac-field" for="<?= $f ?>-pct"><span class="ac-label">Aid, % of the fee</span>
                    <input class="ac-input" id="<?= $f ?>-pct" name="aid_pct" inputmode="decimal" placeholder="e.g. 50"></label>
                  <label class="ac-field" for="<?= $f ?>-amt"><span class="ac-label">or an amount, USD</span>
                    <input class="ac-input" id="<?= $f ?>-amt" name="aid_amount" inputmode="decimal" placeholder="e.g. 120.00"></label>
                </div>
              <?php endif; ?>
              <?php if ($pv && $pv['takes_response']): ?>
                <label class="ac-field ac-mt" for="<?= $f ?>-exp"><span class="ac-label">Held until</span>
                  <input class="ac-input ac-dec-date" type="date" id="<?= $f ?>-exp" name="expires_at" value="<?= ac_h((string) $pv['expires_at']) ?>" min="<?= ac_h(mam_session_today()) ?>" required>
                  <span class="ac-hint">The family accepts or declines on the status page by this date; after it the offer lapses and they are told. Default <?= (int) mam_adm_offer_days() ?> days (setting <code>admissions_offer_days</code>).</span></label>
              <?php endif; ?>
              <label class="ac-field ac-mt" for="<?= $f ?>-line"><span class="ac-label">A line for the family (optional)</span>
                <textarea class="ac-textarea" id="<?= $f ?>-line" name="reason" rows="2" maxlength="2000" placeholder="Shown with the offer. Leave empty for none."></textarea></label>
              <?php if ($pv): ?>
                <div class="ac-dec-quote">
                  <span class="ac-label">The fee</span>
                  <p><?= ac_h($pv['quote']['words']) ?></p>
                  <p class="ac-sub">For the placement filled in above, before any aid you add here; the invoice applies aid in its own order (a sibling discount comes off after the rest).</p>
                </div>
                <?php ac_adm_letter($pv['letter']); ?>
              <?php endif; ?>
              <fieldset class="ac-dec-codes ac-mt">
                <legend class="ac-label">Tell the family</legend>
                <label class="ac-dec-code"><input type="radio" name="send" value="now" checked> Now — email the letter and show it on their status page</label>
                <label class="ac-dec-code"><input type="radio" name="send" value="hold"> Hold it — release later, alone or with others (the family sees nothing until then)</label>
                <label class="ac-dec-code"><input type="radio" name="send" value="quiet"> File quietly — show it on the status page, send no letter (you are telling them another way)</label>
              </fieldset>
              <?= $btn($a['label']) ?>
            <?php ac_form_end();
            return;
        case 'waitlist':
            ac_form('adm_act', $screen, $hid, 'class="ac-dec-form"'); ?>
              <p class="ac-note">They would be <strong>number <?= (int) mam_adm_waitlist_position($h) ?></strong> on the waiting list<?= in_array($kind, ['student', 'summer'], true) ? ' for this course' : '' ?>, in the order it was joined.</p>
              <label class="ac-field ac-mt" for="<?= $f ?>-line"><span class="ac-label">A line for the family (optional)</span>
                <textarea class="ac-textarea" id="<?= $f ?>-line" name="reason" rows="2" maxlength="2000"></textarea></label>
              <?php ac_adm_letter(mam_adm_letter_preview($h, 'waitlist', [])); ?>
              <fieldset class="ac-dec-codes ac-mt">
                <legend class="ac-label">Tell the family</legend>
                <label class="ac-dec-code"><input type="radio" name="send" value="now" checked> Now — email the letter and show it on their status page</label>
                <label class="ac-dec-code"><input type="radio" name="send" value="hold"> Hold it — release later, alone or with others (the family sees nothing until then)</label>
                <label class="ac-dec-code"><input type="radio" name="send" value="quiet"> File quietly — show it on the status page, send no letter (you are telling them another way)</label>
              </fieldset>
              <?= $btn($a['label']) ?>
            <?php ac_form_end();
            return;
        case 'decline':
            $first = mam_admissions_first_word((string) $h['applicant_name'], 'them');
            $who = (string) ($h['relationship'] ?? '') === 'guardian' ? $first : 'you';
            ac_form('adm_act', $screen, $hid, 'class="ac-dec-form"'); ?>
              <fieldset class="ac-dec-codes">
                <legend class="ac-label">Why</legend>
                <?php foreach (mam_adm_decline_codes($kind) as $k => $c): $sentence = str_replace('{who}', $who, $c['sentence']); ?>
                  <label class="ac-dec-code"><input type="radio" name="reason_code" value="<?= ac_h($k) ?>" required data-ac-sentence="<?= ac_h($sentence) ?>"> <?= ac_h($c['label']) ?></label>
                <?php endforeach; ?>
              </fieldset>
              <label class="ac-field ac-mt" for="<?= $f ?>-why"><span class="ac-label">What the family reads (required)</span>
                <textarea class="ac-textarea" id="<?= $f ?>-why" name="reason" rows="3" maxlength="2000" required data-ac-sentence-target
                  placeholder="Choosing a reason above fills in a sentence you can change. It is emailed in these words."></textarea></label>
              <label class="ac-dec-code ac-mt"><input type="checkbox" name="send" value="quiet"> File quietly — send no letter (you have told them another way). A refusal is never held: it closes the application.</label>
              <p class="ac-hint">Never in bulk: each family gets its own reason.</p>
              <?= $btn($a['label'], 'ac-btn ac-btn--danger') ?>
            <?php ac_form_end();
            return;
        case 'duplicate':
            ac_form('adm_act', $screen, $hid, 'class="ac-dec-form"'); ?>
              <fieldset class="ac-dec-codes">
                <legend class="ac-label">Which application carries on?</legend>
                <?php foreach (mam_adm_possible_duplicates($h) as $i => $dup): ?>
                  <label class="ac-dec-code"><input type="radio" name="keep" value="<?= (int) $dup['id'] ?>" required<?= $i === 0 ? ' checked' : '' ?>>
                    <?= ac_h(ac_join([(string) $dup['reference'], mam_adm_kind_short((string) $dup['kind']), mam_adm_stage_label((string) $dup['kind'], (string) $dup['stage']),
                        $dup['basis'] === 'person' ? 'the same person' : 'same name, birth date and email'])) ?></label>
                <?php endforeach; ?>
              </fieldset>
              <p class="ac-hint">This one (<?= ac_h((string) $h['reference']) ?>) closes; the one you choose carries on. Two different people? Record that on the All applications card instead.</p>
              <label class="ac-field ac-mt" for="<?= $f ?>-note"><span class="ac-label">Note for the record (optional)</span>
                <input class="ac-input" id="<?= $f ?>-note" name="note" maxlength="500"></label>
              <?= $btn('Close this one as a duplicate') ?>
            <?php ac_form_end();
            return;
        case 'enrol':
            ac_form('adm_act', $screen, $hid, 'class="ac-dec-form"'); ?>
              <label class="ac-field"><span class="ac-label"><input type="checkbox" name="confirm_enrol" value="1"<?= $kind === 'student' ? ' required' : '' ?>> I have checked the payment and the class</span></label>
              <?= $btn($a['label']) ?>
            <?php ac_form_end();
            return;
        case 'withdraw':
            ac_form('adm_act', $screen, $hid, 'class="ac-dec-form"'); ?>
              <label class="ac-field" for="<?= $f ?>-note"><span class="ac-label">Why (kept in the history, not sent)</span>
                <input class="ac-input" id="<?= $f ?>-note" name="note" maxlength="500" required placeholder="For example: the family phoned to withdraw"></label>
              <?= $btn($a['label'], 'ac-btn') ?>
            <?php ac_form_end();
            return;
        case 'ask':
            ac_form('adm_act', $screen, $hid, 'class="ac-dec-form"'); ?>
              <label class="ac-field" for="<?= $f ?>-msg"><span class="ac-label">What you need from them</span>
                <textarea class="ac-textarea" id="<?= $f ?>-msg" name="message" rows="3" maxlength="2000" required minlength="5"
                  placeholder="For example: please send a clearer photo, and tell us which days after school suit you."></textarea></label>
              <p class="ac-hint">Emailed in these words with where the application stands, and kept in its history. Nothing is decided.</p>
              <?= $btn('Send the question', 'ac-btn') ?>
            <?php ac_form_end();
            return;
        default: // confirm, approve, release
            ac_form('adm_act', $screen, $hid, 'class="ac-dec-form"'); ?>
              <label class="ac-field" for="<?= $f ?>-note"><span class="ac-label">Note for the record (optional)</span>
                <input class="ac-input" id="<?= $f ?>-note" name="note" maxlength="500"></label>
              <?= $btn($a['label']) ?>
            <?php ac_form_end();
    }
}

/** The family's letter, as it will read. */
function ac_adm_letter(array $l): void { ?>
  <details class="ac-dec-letter ac-mt">
    <summary>Preview the letter to <?= ac_h($l['to'] ?? 'the family') ?></summary>
    <div class="ac-dec-letterbody">
      <p class="ac-strong"><?= ac_h($l['subject'] ?? '') ?></p>
      <?php foreach ($l['lines'] ?? [] as $ln): ?><p><?= ac_h($ln) ?></p><?php endforeach; ?>
    </div>
  </details>
<?php }

/** The AI's placement suggestion, asked for on purpose (it calls a provider), labelled as advice. */
function ac_adm_suggestion(array $h, array $self): void {
    $asked = (string) ($_GET['suggest'] ?? '') === (string) $h['id'];
    $me = $GLOBALS['adminUser']['id'] ?? null;
    ?>
  <div class="ac-dec-suggest">
    <?php if (!$asked): ?>
      <a class="ac-btn ac-btn--sm" href="<?= ac_h(ac_url((string) ($self['v'] ?? 'admissions'), array_diff_key($self, ['v' => 1]) + ['suggest' => (int) $h['id']])) ?>">Ask for a placement suggestion</a>
      <span class="ac-sub">Optional. Sends the application’s answers, without the name or email, to the configured AI provider.</span>
    <?php else: $s = mam_console_try('adm.ai.' . $h['id'], fn() => mam_adm_ai_suggestion($h, $me ? (int) $me : null), null); ?>
      <p class="ac-dec-h">Suggestion — not a decision</p>
      <?php if (!$s || !$s['ok']): ?>
        <p class="ac-sub">No suggestion came back. Decide from the application as usual.</p>
      <?php else: ?>
        <p><strong><?= ac_h(ac_join([$s['pathway'], $s['level'] !== '' ? 'level ' . $s['level'] : '', $s['confidence'] !== '' ? $s['confidence'] . ' confidence' : ''])) ?></strong></p>
        <p class="ac-sub"><?= ac_h($s['reasons']) ?></p>
        <p class="ac-sub">A suggestion from the AI provider. It changed nothing on the application; a person decides.</p>
      <?php endif; ?>
    <?php endif; ?>
  </div>
<?php }
