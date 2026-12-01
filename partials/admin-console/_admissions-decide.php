<?php
/**
 * The guided decision (admission-decide.php, schema v117), drawn on every
 * admissions card: the Applications inbox, Year-round, Summer, the Scholars
 * Initiative and Faculty. It replaced a "Move to: Choose the next step…"
 * select; on 2026-11-30 its seven always-open move cards became ONE action
 * bar, after NGG's inbox and the inbox practice it follows (one primary, a
 * short row, the rest in a menu; a form only when a move needs input).
 *
 * The SERVER decides what is shown: the stepper, the readiness checklist and
 * the moves all come from mam_adm_next_actions(), and mam_adm_action_bar()
 * splits them into the primary (the recommended move), up to three secondary
 * buttons and a More menu where the refused moves stay LISTED with their
 * reasons. Every form posts `adm_act` (or a fix) to admin/index.php, which
 * asks the server again before doing anything.
 *
 * ac_adm_decide($admId, $screen, $back, $self, $bare, $part):
 *   $screen  the console screen the forms return to (admissions | faculty)
 *   $back    which list: all | year | summer | scholarship | faculty
 *   $self    the current page's params, for the "ask for a suggestion" link
 *   $bare    true inside a card that already names the application (the
 *            inbox); false draws its own "Decide" card (the record screens)
 *   $part    'all' (default) draws everything, in reading order: the stepper,
 *            the action bar, its panels, then readiness. The inbox draws the
 *            parts where a record page puts them (2026-11-30, the second
 *            pass): 'head' — the action bar and why/what blocks it — INSIDE
 *            the card's header, beside the name; 'panels' right under it;
 *            'readiness' after the key facts.
 */
declare(strict_types=1);

/** mam_adm_next_actions() once per request per application: the header, the bar and readiness read the same answer. */
function ac_adm_na(int $admId): ?array {
    static $memo = [];
    // Who is looking matters for one move: with two-person release on, the decider's Release is refused.
    $viewer = ((int) ($GLOBALS['adminUser']['id'] ?? 0)) ?: null;
    if (!array_key_exists($admId, $memo)) $memo[$admId] = mam_console_try('adm.decide.' . $admId, fn() => mam_adm_next_actions($admId, $viewer), null);
    return $memo[$admId];
}

/**
 * The stepper as dots on a line. Each step's name stays in the list for a
 * screen reader and in its title; "Step 2 of 6" is the only words beside it —
 * the stage's NAME is the pill in the header, never written twice.
 * $compact draws it small, inline beside the pill (the inbox header).
 */
function ac_adm_steps(array $st, bool $compact = false): void {
    $cur = 0;
    foreach ($st['steps'] as $i => $s) if ($s['state'] === 'current' || $s['state'] === 'outcome') $cur = $i + 1;
    $of = $cur > 0 && empty($st['final']) ? 'Step ' . $cur . ' of ' . count($st['steps']) : ''; ?>
    <div class="ac-dec-track<?= $compact ? ' is-compact' : '' ?>"<?= $of !== '' ? ' title="' . ac_h($of . ' · ' . $st['label']) . '"' : '' ?>>
      <ol class="ac-steps" aria-label="Stages of this application">
        <?php foreach ($st['steps'] as $s): ?>
          <li class="ac-step is-<?= ac_h($s['state']) ?>"<?= $s['state'] === 'current' ? ' aria-current="step"' : '' ?> title="<?= ac_h($s['label']) ?>">
            <span class="ac-step-dot" aria-hidden="true"><?php if (!$compact && $s['state'] === 'done'): ?><i class="fa-solid fa-check"></i><?php elseif (!$compact && $s['state'] === 'outcome'): ?><i class="fa-solid fa-xmark"></i><?php endif; ?></span>
            <span class="ac-step-label"><?= ac_h($s['label']) ?><?php if ($s['state'] !== 'upcoming'): ?><span class="ac-vh"> (<?= ['done' => 'done', 'outcome' => 'final outcome'][$s['state']] ?? 'now' ?>)</span><?php endif; ?></span>
          </li>
        <?php endforeach; ?>
      </ol>
      <?php if ($of !== ''): ?><span class="ac-dec-now"><?= ac_h($of) ?></span><?php endif; ?>
    </div>
<?php }

function ac_adm_decide(int $admId, string $screen, string $back, array $self = [], bool $bare = false, string $part = 'all'): void {
    $na = ac_adm_na($admId);
    if (!$na) return;
    $h = mam_adm_get($admId);
    $kind = (string) $h['kind'];
    $hidden = ['adm' => $admId, '_back' => $back];
    $st = $na['stepper'];
    $bar = mam_adm_action_bar($na);
    $p = $bar['primary'];
    $all = $part === 'all';
    $pid = static fn(string $key) => 'adm-act-' . $admId . '-' . $key;
    $fixLink = static function (?array $fix) use ($pid): string {
        if (!$fix) return '';
        if (isset($fix['screen'])) return '<a href="' . ac_h(ac_url((string) $fix['screen'], (array) ($fix['params'] ?? []))) . '">' . ac_h($fix['label']) . '</a>';
        return '<a href="#' . ac_h($pid((string) $fix['act'])) . '" data-ac-panel="' . ac_h($pid((string) $fix['act'])) . '">' . ac_h($fix['label']) . '</a>';
    };
    if ($all && !$bare) ac_card_open('Decide', !empty($st['final']) ? $st['label'] : $st['label'] . ' · ' . $st['days'] . ' day' . ($st['days'] === 1 ? '' : 's') . ' at this stage',
        $st['overdue'] ? ac_pill('Overdue', 'bad') : '');
    ?>
    <div class="ac-dec<?= $all && !$bare ? ' ac-cardbody' : '' ?><?= $all ? '' : ' is-' . ac_h($part) ?>">
      <?php if ($all): ac_adm_steps($st); ?>
        <?php if (!$bare && $st['sla']): ?><p class="ac-dec-sla<?= $st['overdue'] ? ' is-overdue' : '' ?>"><?= ac_h($st['sla']) ?></p><?php endif; ?>
      <?php endif; ?>

      <?php if ($all || $part === 'head'): ?>
        <?php if (!$na['actions']): ?>
          <p class="ac-dec-none"><?= ac_h((string) $na['why_none']) ?></p>
        <?php else:
          $keyN = 0; ?>
          <div class="ac-actbar" role="group" aria-label="Moves">
            <?php if ($p) ac_adm_bar_btn($p, $kind, $screen, $hidden, $pid, 'ac-btn ac-btn--primary', (string) ++$keyN, $p['enabled'] ? '' : $pid('blocked')); ?>
            <?php foreach ($bar['secondary'] as $a) ac_adm_bar_btn($a, $kind, $screen, $hidden, $pid, ($a['key'] === 'decline' ? 'ac-btn ac-btn--danger' : 'ac-btn') . ' is-sec', $keyN < 3 ? (string) ++$keyN : ''); ?>
            <?php if ($bar['more'] || $bar['secondary']): ?>
              <?php /* On a phone the bar keeps the primary and More; the secondary moves are
                       the first entries of More there (.ac-pop-phone), so the bar is one row. */ ?>
              <details class="ac-pop ac-actmore<?= $bar['more'] ? '' : ' is-phone-only' ?>">
                <summary class="ac-btn">More <i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>
                <div class="ac-pop-menu is-end">
                  <?php foreach ($bar['secondary'] as $a) ac_adm_bar_btn($a, $kind, $screen, $hidden, $pid, 'ac-pop-opt ac-pop-phone', '', '', false); ?>
                  <?php foreach ($bar['more'] as $a): ?>
                    <?php if ($a['enabled']): ?>
                      <?php ac_adm_bar_btn($a, $kind, $screen, $hidden, $pid, 'ac-pop-opt', ''); ?>
                    <?php else: ?>
                      <div class="ac-pop-off" id="<?= ac_h($pid($a['key'])) ?>">
                        <span class="ac-pop-offt"><?= ac_h($a['label']) ?></span>
                        <ul class="ac-dec-blockers" aria-label="Why <?= ac_h(lcfirst($a['label'])) ?> is not open">
                          <?php foreach ($a['blockers'] as $b): ?><li><?= ac_h($b['text']) ?><?php if (!empty($b['fix'])): ?> · <?= $fixLink($b['fix']) ?><?php endif; ?></li><?php endforeach; ?>
                        </ul>
                      </div>
                    <?php endif; ?>
                  <?php endforeach; ?>
                </div>
              </details>
            <?php endif; ?>
          </div>
          <?php if ($p && !$p['enabled']): ?>
            <ul class="ac-dec-blockers" id="<?= ac_h($pid('blocked')) ?>" aria-label="Why <?= ac_h(lcfirst($p['label'])) ?> is not open">
              <?php foreach ($p['blockers'] as $b): ?><li><i class="fa-solid fa-ban" aria-hidden="true"></i> <?= ac_h($b['text']) ?><?php if (!empty($b['fix'])): ?> · <?= $fixLink($b['fix']) ?><?php endif; ?></li><?php endforeach; ?>
            </ul>
          <?php elseif ($p && $p['recommended'] && $p['why'] !== ''): ?>
            <p class="ac-dec-why"><?= ac_h($p['why']) ?></p>
          <?php elseif ($p && !$p['recommended'] && $na['why_none']): ?>
            <?php /* Nothing recommended (waiting on the family): the one line says why, under the moves. */ ?>
            <p class="ac-dec-none"><?= ac_h($na['why_none']) ?></p>
          <?php endif; ?>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ($all || $part === 'panels'):
        /* A move that needs input opens ONE panel under the bar: what it does in
           one line, then its form. Without the script a panel is shown by its
           #anchor (:target); with it, by the button. */
        foreach ($na['actions'] as $a):
          if (!$a['enabled'] || !mam_adm_act_needs_form($a, $kind)) continue; ?>
        <section class="ac-act-panel" id="<?= ac_h($pid($a['key'])) ?>" aria-labelledby="<?= ac_h($pid($a['key'])) ?>-h" tabindex="-1">
          <div class="ac-act-panel-head">
            <h3 id="<?= ac_h($pid($a['key'])) ?>-h"><?= ac_h($a['label']) ?></h3>
            <a class="ac-btn ac-btn--ghost ac-btn--icon" href="#adm-dec-<?= (int) $admId ?>" data-ac-panel-close aria-label="Close <?= ac_h(lcfirst($a['label'])) ?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></a>
          </div>
          <p class="ac-act-conseq"><?= ac_h($a['consequence']) ?></p>
          <?php foreach ($a['cautions'] as $c): ?><p class="ac-dec-caution"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> <?= ac_h($c) ?></p><?php endforeach; ?>
          <?php ac_adm_composer($a, $h, $na, $screen, $hidden); ?>
        </section>
      <?php endforeach; endif; ?>

      <?php if (($all || $part === 'readiness') && $na['readiness']):
        $open = array_values(array_filter($na['readiness'], static fn($it) => in_array($it['state'], ['todo', 'wait'], true)));
        $done = array_values(array_filter($na['readiness'], static fn($it) => !in_array($it['state'], ['todo', 'wait'], true)));
        $total = count($na['readiness']);
        /* Red is kept for what really stops the main move: an open item whose fix
           is a fix the refused primary names. Everything else open is a plain to-do. */
        $fk = static fn(?array $fix) => $fix ? (string) ($fix['act'] ?? ('screen:' . ($fix['screen'] ?? ''))) : '';
        $stops = $p && !$p['enabled'] ? array_filter(array_map(static fn($b) => $fk($b['fix'] ?? null), $p['blockers'])) : [];
        $blocks = static fn(array $it) => $it['state'] === 'todo' && $it['fix'] && in_array($fk($it['fix']), $stops, true);
        usort($open, static fn($a, $b) => (int) $blocks($b) <=> (int) $blocks($a)); ?>
        <section class="ac-ready-box" aria-labelledby="adm-ready-<?= (int) $admId ?>">
          <div class="ac-ready-sum">
            <h3 class="ac-dec-h" id="adm-ready-<?= (int) $admId ?>"><strong><?= count($done) ?> of <?= $total ?></strong> ready</h3>
            <?= ac_meter((int) round(count($done) * 100 / max(1, $total)), $open ? 'warn' : 'good') ?>
          </div>
          <?php if ($open): ?>
            <ul class="ac-ready">
              <?php foreach ($open as $it): $stop = $blocks($it); ?>
                <li class="ac-ready-item is-<?= ac_h($it['state']) ?><?= $stop ? ' is-stop' : '' ?>" id="<?= ac_h($pid((string) ($it['fix']['act'] ?? $it['key']))) ?>-fix">
                  <i class="<?= $stop ? 'fa-solid fa-circle-exclamation' : ($it['state'] === 'wait' ? 'fa-regular fa-clock' : 'fa-regular fa-circle') ?>" aria-hidden="true"></i>
                  <div class="ac-ready-main">
                    <span class="ac-ready-label"><?= ac_h($it['label']) ?><span class="ac-vh"> — <?= $stop ? 'stops ' . ac_h(lcfirst($p['label'])) : ($it['state'] === 'wait' ? 'waiting' : 'to do') ?></span></span>
                    <span class="ac-sub"><?= ac_h($it['detail']) ?></span>
                  </div>
                  <?php /* ONE affordance for every fix: a quiet small button with a verb,
                           whether it posts (release a hold), opens a small form (a waiver),
                           opens a move's panel, or goes to another screen. */
                    if ($it['fix']): $fx = $it['fix']; $btn = 'ac-btn ac-btn--sm ac-ready-btn'; ?>
                    <?php if (($fx['act'] ?? '') === 'identity'): ?>
                      <?php ac_form('adm_act', $screen, $hidden + ['act' => 'identity'], 'class="ac-ready-fixform" id="' . $pid('identity') . '" onsubmit="return confirm(' . ac_h(json_encode('Release the hold? Only if you have checked this application is for the same person who already holds the email.')) . ')"'); ?>
                        <button type="submit" class="<?= $btn ?>" title="Only for the same person who already holds the email"><?= ac_h($fx['label']) ?></button>
                      <?php ac_form_end(); ?>
                    <?php elseif (($fx['act'] ?? '') === 'waiver'): ?>
                      <details class="ac-pop ac-ready-fixform" id="<?= ac_h($pid('waiver')) ?>">
                        <summary class="<?= $btn ?>"><?= ac_h($fx['label']) ?></summary>
                        <div class="ac-pop-menu is-end">
                          <?php ac_form('adm_act', $screen, $hidden + ['act' => 'waiver'], 'class="ac-pop-form"'); ?>
                            <label class="ac-field"><span class="ac-label">Why it is waived</span>
                              <input class="ac-input ac-input--sm" name="reason" maxlength="500" required></label>
                            <button type="submit" class="ac-btn ac-btn--sm ac-btn--primary">Record the waiver</button>
                          <?php ac_form_end(); ?>
                        </div>
                      </details>
                    <?php elseif (isset($fx['screen'])): ?>
                      <a class="<?= $btn ?> ac-ready-fixform" href="<?= ac_h(ac_url((string) $fx['screen'], (array) ($fx['params'] ?? []))) ?>"><?= ac_h($fx['label']) ?></a>
                    <?php else: ?>
                      <a class="<?= $btn ?> ac-ready-fixform" href="#<?= ac_h($pid((string) $fx['act'])) ?>" data-ac-panel="<?= ac_h($pid((string) $fx['act'])) ?>"><?= ac_h($fx['label']) ?></a>
                    <?php endif; ?>
                  <?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <?php if ($done): ?>
            <details class="ac-more ac-ready-done">
              <summary><?= $open ? 'Show the ' . count($done) . ' ready' : 'Show all ' . count($done) ?></summary>
              <ul class="ac-ready is-done">
                <?php foreach ($done as $it): ?>
                  <li class="ac-ready-item is-<?= ac_h($it['state']) ?>">
                    <i class="fa-solid <?= $it['state'] === 'na' ? 'fa-circle-minus' : 'fa-circle-check' ?>" aria-hidden="true"></i>
                    <span class="ac-ready-label"><?= ac_h($it['label']) ?><span class="ac-vh"> — <?= $it['state'] === 'na' ? 'not needed' : 'done' ?></span></span>
                    <span class="ac-sub"><?= ac_h($it['detail']) ?></span>
                  </li>
                <?php endforeach; ?>
              </ul>
            </details>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <?php if (($all || $part === 'readiness') && mam_adm_ai_available($h)): ac_adm_suggestion($h, $self); endif; ?>

      <?php if (($all || $part === 'readiness') && function_exists('ac_letters_line')) ac_letters_line($admId, $screen); ?>
    </div>
  <?php if ($all && !$bare) ac_card_close();
}

/**
 * One move on the action bar or in its More menu: a disabled button (refused),
 * a link that opens the move's panel (it needs input), or a one-button form
 * that posts it at once (it needs none). A move that writes to the family, or
 * makes an account, asks once before it goes; `data-ac-key` is its number key.
 */
function ac_adm_bar_btn(array $a, string $kind, string $screen, array $hidden, callable $pid, string $cls, string $key, string $describedBy = '', bool $withId = true): void {
    $k = $key !== '' ? ' data-ac-key="' . ac_h($key) . '" aria-keyshortcuts="' . ac_h($key) . '"' : '';
    $kbd = $key !== '' ? '<kbd class="ac-kbd ac-kbd--btn" aria-hidden="true">' . ac_h($key) . '</kbd>' : '';
    if (!$a['enabled']) {
        echo '<button type="button" class="' . ac_h($cls) . '" disabled' . ($describedBy !== '' ? ' aria-describedby="' . ac_h($describedBy) . '"' : '') . '>' . ac_h($a['label']) . '</button>';
        return;
    }
    if (mam_adm_act_needs_form($a, $kind)) {
        echo '<a class="' . ac_h($cls) . '" href="#' . ac_h($pid($a['key'])) . '" data-ac-panel="' . ac_h($pid($a['key'])) . '" title="' . ac_h($a['consequence']) . '"' . $k . '>'
            . ac_h($a['label']) . $kbd . '</a>';
        return;
    }
    $ask = in_array($a['key'], ['assess', 'release', 'approve', 'enrol'], true)
        ? ' onsubmit="return confirm(' . ac_h(json_encode($a['label'] . '? ' . $a['consequence'])) . ')"' : '';
    ac_form('adm_act', $screen, $hidden + ['act' => $a['key']], 'class="ac-actform"' . ($withId ? ' id="' . ac_h($pid($a['key'])) . '"' : '') . $ask);
    echo '<button type="submit" class="' . ac_h($cls) . '" title="' . ac_h($a['consequence']) . '"' . $k . '>' . ac_h($a['label']) . $kbd . '</button>';
    ac_form_end();
}

/** How the family is told: now, held for a release, or quietly (no letter). */
function ac_adm_send_choice(): void { ?>
  <fieldset class="ac-dec-send">
    <legend class="ac-label">Tell the family</legend>
    <label title="Email the letter and show it on their status page"><input type="radio" name="send" value="now" checked> Email now</label>
    <label title="Decide now, release later — alone or with others. The family sees nothing until then."><input type="radio" name="send" value="hold"> Hold to release</label>
    <label title="Show it on the status page and send no letter: you are telling them another way."><input type="radio" name="send" value="quiet"> No letter</label>
  </fieldset>
<?php }

/** One move's form (only the moves that need input reach here). */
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
                        <option value="<?= ac_h($o['code']) ?>"<?= $code('programs', $pv['programme_id']) === $o['code'] ? ' selected' : '' ?>><?= ac_h(mam_adm_programme_name((string) $o['code'], (string) $o['name'])) ?></option>
                      <?php endforeach; ?></select></label>
                  <?php endif; ?>
                </div>
                <?php $co = $pv['cohort']; if ($co): ?>
                  <p class="ac-hint" title="Filled in from <?= ac_h($pv['source'] !== '' ? $pv['source'] : 'nothing yet — choose the course') ?>">Class: <strong><?= ac_h($co['title'] ?: 'a new class') ?></strong> ·
                    <?= ac_h($co['new'] ? 'made on enrolment' : ($co['capacity'] === null ? 'no seat limit' : $co['left'] . ' of ' . $co['capacity'] . ' seats left')) ?></p>
                <?php endif; ?>
                <?php if ($pv['alternatives']): ?>
                  <fieldset class="ac-dec-codes ac-mt">
                    <legend class="ac-label" title="The letter says it is a different class; the family can answer that they would rather wait for their first choice.">That class is full. Offer a class with room</legend>
                    <?php foreach ($pv['alternatives'] as $i => $alt): ?>
                      <label class="ac-dec-code"><input type="radio" name="cohort_id" value="<?= (int) $alt['id'] ?>"<?= $i === 0 ? ' checked' : '' ?>> <?= ac_h($alt['words']) ?></label>
                    <?php endforeach; ?>
                    <label class="ac-dec-code"><input type="radio" name="cohort_id" value="0"> The placement above (refused while it is full)</label>
                  </fieldset>
                <?php endif; ?>
              <?php endif; ?>
              <?php if ($pv && $pv['takes_response']): ?>
                <label class="ac-field ac-mt" for="<?= $f ?>-exp"><span class="ac-label">Held until</span>
                  <input class="ac-input ac-dec-date" type="date" id="<?= $f ?>-exp" name="expires_at" value="<?= ac_h((string) $pv['expires_at']) ?>" min="<?= ac_h(mam_session_today()) ?>" required
                    title="After this date an unanswered offer lapses and the family is told. Default <?= (int) mam_adm_offer_days() ?> days (setting admissions_offer_days)."></label>
              <?php endif; ?>
              <?php if ($kind !== 'instructor'): ?>
                <details class="ac-more ac-mt">
                  <summary>Add aid</summary>
                  <div class="ac-grid ac-grid--3 ac-dec-grid">
                    <label class="ac-field" for="<?= $f ?>-aid"><span class="ac-label">Aid</span>
                      <select class="ac-select" id="<?= $f ?>-aid" name="aid_kind"><option value="">None</option>
                        <option value="scholarship">Scholarship</option><option value="bursary">Bursary</option>
                        <option value="sibling">Sibling discount</option><option value="waiver">Fee waiver</option></select></label>
                    <label class="ac-field" for="<?= $f ?>-pct"><span class="ac-label">% of the fee</span>
                      <input class="ac-input" id="<?= $f ?>-pct" name="aid_pct" inputmode="decimal" placeholder="e.g. 50"></label>
                    <label class="ac-field" for="<?= $f ?>-amt"><span class="ac-label">or USD</span>
                      <input class="ac-input" id="<?= $f ?>-amt" name="aid_amount" inputmode="decimal" placeholder="e.g. 120.00"></label>
                  </div>
                </details>
              <?php endif; ?>
              <label class="ac-field ac-mt" for="<?= $f ?>-line"><span class="ac-label">A line for the family (optional)</span>
                <textarea class="ac-textarea" id="<?= $f ?>-line" name="reason" rows="2" maxlength="2000" placeholder="Goes with the offer letter"></textarea></label>
              <?php if ($pv): ?>
                <p class="ac-hint" title="For the placement above, before any aid added here; the invoice applies aid in its own order (a sibling discount comes off after the rest).">Fee: <?= ac_h($pv['quote']['words']) ?></p>
              <?php endif; ?>
              <?php ac_adm_send_choice(); ?>
              <?php if ($pv) ac_adm_letter($pv['letter']); ?>
              <?= $btn($a['label']) ?>
            <?php ac_form_end();
            return;
        case 'waitlist':
            ac_form('adm_act', $screen, $hid, 'class="ac-dec-form"'); ?>
              <label class="ac-field" for="<?= $f ?>-line"><span class="ac-label">A line for the family (optional)</span>
                <textarea class="ac-textarea" id="<?= $f ?>-line" name="reason" rows="2" maxlength="2000" placeholder="Goes with the waiting-list letter"></textarea></label>
              <?php ac_adm_send_choice(); ?>
              <?php ac_adm_letter(mam_adm_letter_preview($h, 'waitlist', [])); ?>
              <?= $btn($a['label']) ?>
            <?php ac_form_end();
            return;
        case 'decline':
            $first = mam_admissions_first_word((string) $h['applicant_name'], 'them');
            $who = (string) ($h['relationship'] ?? '') === 'guardian' ? $first : 'you';
            $codes = mam_adm_decline_codes($kind);
            $k0 = (string) array_key_first($codes);
            $s0 = str_replace('{who}', $who, (string) ($codes[$k0]['sentence'] ?? ''));
            ac_form('adm_act', $screen, $hid, 'class="ac-dec-form"'); ?>
              <fieldset class="ac-dec-codes">
                <legend class="ac-label">Why</legend>
                <?php foreach ($codes as $k => $c): $sentence = str_replace('{who}', $who, $c['sentence']); ?>
                  <label class="ac-dec-code"><input type="radio" name="reason_code" value="<?= ac_h($k) ?>" required data-ac-sentence="<?= ac_h($sentence) ?>"<?= $k === $k0 ? ' checked' : '' ?>> <?= ac_h($c['label']) ?></label>
                <?php endforeach; ?>
              </fieldset>
              <label class="ac-field ac-mt" for="<?= $f ?>-why"><span class="ac-label">What the family reads</span>
                <textarea class="ac-textarea" id="<?= $f ?>-why" name="reason" rows="3" maxlength="2000" required data-ac-sentence-target data-ac-filled="<?= ac_h($s0) ?>"><?= ac_h($s0) ?></textarea></label>
              <label class="ac-dec-code ac-mt" title="A refusal is never held, and never made in bulk: each family gets its own reason."><input type="checkbox" name="send" value="quiet"> No letter — you have told them another way</label>
              <?= $btn($a['label'], 'ac-btn ac-btn--danger') ?>
            <?php ac_form_end();
            return;
        case 'duplicate':
            ac_form('adm_act', $screen, $hid, 'class="ac-dec-form"'); ?>
              <fieldset class="ac-dec-codes">
                <legend class="ac-label">Which one carries on? This one (<?= ac_h((string) $h['reference']) ?>) closes.</legend>
                <?php foreach (mam_adm_possible_duplicates($h) as $i => $dup): ?>
                  <label class="ac-dec-code"><input type="radio" name="keep" value="<?= (int) $dup['id'] ?>" required<?= $i === 0 ? ' checked' : '' ?>>
                    <?= ac_h(ac_join([(string) $dup['reference'], mam_adm_kind_short((string) $dup['kind']), mam_adm_stage_label((string) $dup['kind'], (string) $dup['stage'])])) ?></label>
                <?php endforeach; ?>
              </fieldset>
              <label class="ac-field ac-mt" for="<?= $f ?>-note"><span class="ac-label">Note for the record (optional)</span>
                <input class="ac-input" id="<?= $f ?>-note" name="note" maxlength="500"></label>
              <?= $btn('Close this one as a duplicate') ?>
            <?php ac_form_end();
            return;
        case 'enrol':
            ac_form('adm_act', $screen, $hid, 'class="ac-dec-form"'); ?>
              <label class="ac-dec-code"><input type="checkbox" name="confirm_enrol" value="1"<?= $kind === 'student' ? ' required' : '' ?>> I have checked the payment and the class</label>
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
              <?= $btn('Send the question', 'ac-btn ac-btn--primary') ?>
            <?php ac_form_end();
            return;
        default: // confirm, approve, release: posted from the bar's own button
            ac_form('adm_act', $screen, $hid, 'class="ac-dec-form"'); ?>
              <?= $btn($a['label']) ?>
            <?php ac_form_end();
    }
}

/** The family's letter, as it will read. */
function ac_adm_letter(array $l): void { ?>
  <details class="ac-more ac-dec-letter ac-mt">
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
      <?php /* Optional: sends the answers, without the name or email, to the configured AI provider. */ ?>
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
