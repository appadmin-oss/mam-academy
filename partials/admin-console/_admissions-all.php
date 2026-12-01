<?php
/**
 * Admissions → Applications: the triage inbox (2026-11-30, after NGG's
 * Control Room inbox). Every way in, in one list from the admissions model
 * (api/modules/admissions/lib/admission-model.php), sorted by what is costing
 * somebody most — Overdue · New · Waiting — with the open application beside
 * it: who, what for, where it stands, what is still missing, and ONE action
 * bar (the server's recommended move first). Every form posts to an adm_*
 * handler in admin/index.php; nothing here decides anything.
 *
 * Works without JavaScript: rows are links, actions are forms, a move that
 * needs input opens its panel by #anchor. admin-console.js adds the keys
 * (j/k, Enter, x, 1–3, ?), the menus, the live bulk bar and the toast.
 */
declare(strict_types=1);
/** @var array $d */
$A = $d['all'] ?? [];
$c = $A['counts'] ?? ['kind' => [], 'stage' => [], 'total' => 0];
$det = $A['detail'] ?? null;
$kindNow = (string) ($A['kind'] ?? '');
$stageNow = (string) ($A['stage'] ?? 'open');
$sortNow = (string) ($A['sort'] ?? 'triage');
$dueNow = (string) ($A['due'] ?? '');
$qNow = (string) ($d['q'] ?? '');
/* The Show menu: the views the office works from. "Needs assessment" is a flag,
   not a stage, so it is a chip of its own; the per-stage keys of the old stage
   row (Received, Under review, …) still work as addresses and name themselves. */
$views = ['open' => 'Open', 'unreleased' => 'Decided, not released', 'waitlist' => 'Waiting list', 'offer' => 'Offer out',
          'unfinished' => 'Accepted, not enrolled', 'enrolled' => 'Enrolled', 'closed' => 'Closed', 'all' => 'Everything'];
$chips = ['assess' => 'Needs assessment'];
$older = ['submitted' => 'Received', 'under_review' => 'Under review', 'assessment' => 'Assessment', 'decision_made' => 'Decision made'];
$viewN = static fn(string $k) => $k === 'all' ? (int) ($c['total'] ?? 0) : (int) ($c['stage'][$k] ?? 0);
$tone = static fn(string $st, ?string $o = null) => ['enrolled' => 'good', 'closed' => '', 'decision_made' => $o === 'waitlist' ? 'warn' : 'accent',
    'offer_accepted' => 'good', 'submitted' => 'warn', 'under_review' => 'warn', 'assessment' => 'warn'][$st] ?? '';
$bulk = $A['bulk'] ?? null;
$bulkIds = $bulk ? array_map('intval', $bulk['ids']) : [];
// The page's own parameters with $extra laid over them (array_merge: the right side wins — `+` would keep the old value).
$keep = static fn(array $extra = []) => array_filter(array_merge(['type' => 'all', 'kind' => $kindNow, 'stage' => $stageNow,
    'sort' => $sortNow === 'triage' ? '' : $sortNow, 'due' => $dueNow, 'q' => $qNow], $extra), static fn($v) => $v !== '' && $v !== null);
$listUrl = ac_url('admissions', $keep());
$rowsN = count($A['rows'] ?? []);
/* ONE count: the page title's number is the model's total (admissions.php reads
   the same $d['adm_counts']), and the list says how many of it this view shows. */
$allN = (int) ($c['total'] ?? 0);
$countLine = $rowsN === $allN ? $rowsN . ' application' . ($rowsN === 1 ? '' : 's') : $rowsN . ' of ' . $allN . ' shown';
$viewLabel = $dueNow !== '' ? 'Overdue' : ($views[$stageNow] ?? $chips[$stageNow] ?? $older[$stageNow] ?? 'Open');
?>
<div class="ac-toolbar ac-inbox-bar">
  <?php $kindSeg(); ?>
  <details class="ac-facet ac-showmenu<?= $stageNow !== 'open' || $dueNow !== '' ? ' is-on' : '' ?>">
    <summary class="ac-facet-chip">Show: <strong><?= ac_h($viewLabel) ?></strong></summary>
    <div class="ac-facet-menu">
      <?php foreach ($views as $k => $l): ?>
        <a class="ac-facet-opt" href="<?= ac_h(ac_url('admissions', array_diff_key($keep(['stage' => $k]), ['due' => 1]))) ?>"<?= $stageNow === $k && $dueNow === '' ? ' aria-current="true"' : '' ?>>
          <span><?= ac_h($l) ?></span><span class="ac-sub"><?= $viewN($k) ?></span></a>
      <?php endforeach; ?>
      <a class="ac-facet-opt ac-facet-clear" href="<?= ac_h(ac_url('funnel')) ?>"><span>Where they stop</span><span class="ac-sub">Intake funnel</span></a>
    </div>
  </details>
  <?php foreach ($chips as $k => $l): $on = $stageNow === $k && $dueNow === ''; ?>
    <a class="ac-fchip" href="<?= ac_h(ac_url('admissions', array_diff_key($keep(['stage' => $on ? 'open' : $k]), ['due' => 1]))) ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= ac_h($l) ?><span class="ac-fchip-n"><?= $viewN($k) ?></span></a>
  <?php endforeach; ?>
  <?php $od = (int) ($A['overdue'] ?? 0); if ($od > 0 || $dueNow !== ''): ?>
    <?php /* A filter chip like the others; only its count is toned, as a dot (the bad token), never the whole pill. */ ?>
    <a class="ac-fchip" href="<?= ac_h(ac_url('admissions', $dueNow !== '' ? array_diff_key($keep(), ['due' => 1]) : $keep(['due' => 'overdue']))) ?>"<?= $dueNow !== '' ? ' aria-current="true"' : '' ?>
       title="Past the reply-by date, or longer at a stage than it should take">Overdue<span class="ac-fchip-n is-bad"><?= $od ?></span></a>
  <?php endif; ?>
  <form method="get" class="ac-searchform" role="search">
    <input type="hidden" name="v" value="admissions"><input type="hidden" name="type" value="all">
    <?php if ($kindNow !== ''): ?><input type="hidden" name="kind" value="<?= ac_h($kindNow) ?>"><?php endif; ?>
    <input type="hidden" name="stage" value="<?= ac_h($stageNow) ?>">
    <input class="ac-input ac-input--sm ac-searchbox" type="search" name="q" aria-label="Search every application by name, email or reference"
           value="<?= ac_h($qNow) ?>" placeholder="Name, email or reference" data-adm-search>
    <button type="submit" class="ac-btn ac-btn--sm">Find</button>
  </form>
</div>

<?php if ((int) ($c['total'] ?? 0) === 0): ?>
  <?php ac_banner('warn', 'fa-circle-info', '<strong>The admissions model is empty.</strong> New applications land here as they are submitted; older ones arrive when the copy runs (System health → Admissions copy).'); ?>
<?php endif; ?>

<div class="ac-cols ac-cols--main ac-cols--md ac-inbox<?= isset($_GET['app']) ? ' is-detail' : '' ?>" data-adm-inbox>
  <div class="ac-stack ac-inbox-listcol">
  <section class="ac-card ac-inbox-list" aria-label="Applications">
    <div class="ac-inbox-head">
      <span class="ac-inbox-count" data-adm-count><?= ac_h($countLine) ?></span>
      <nav class="ac-inbox-sort" aria-label="Order">
        <?php foreach (['triage' => 'Triage', 'newest' => 'Newest', 'oldest' => 'Oldest'] as $k => $l): ?>
          <a href="<?= ac_h(ac_url('admissions', $keep(['sort' => $k === 'triage' ? null : $k]))) ?>"<?= $sortNow === $k ? ' aria-current="true"' : '' ?>><?= ac_h($l) ?></a>
        <?php endforeach; ?>
      </nav>
      <button type="button" class="ac-btn ac-btn--ghost ac-btn--sm ac-keys-open" data-ac-keys-open hidden aria-haspopup="dialog">Shortcuts <kbd class="ac-kbd">?</kbd></button>
    </div>

    <?php /* The bulk bar: only the moves open for EVERY selected application,
             computed by the server (mam_adm_bulk_actions) — never a refusal and
             never a move that asks for words. The script refreshes it as rows
             are ticked; without it, "Show moves for the selected" asks. */ ?>
    <div class="ac-inbox-bulk<?= $bulk ? '' : ' is-idle' ?>" data-adm-bulk role="region" aria-label="Moves for the selected applications" aria-live="polite">
      <?php if ($bulk): ?>
        <strong class="ac-inbox-bulkn"><?= count($bulk['ids']) ?> selected<?= $bulk['stage'] ? ' · ' . ac_h(mam_adm_stage_label((string) $bulk['kind'], (string) $bulk['stage'])) : '' ?></strong>
        <?php if (!$bulk['actions']): ?>
          <span class="ac-sub"><?= ac_h($bulk['why']) ?></span>
        <?php else: foreach ($bulk['actions'] as $bk => $bl): ?>
          <form method="post" action="/admin/" onsubmit="return confirm(<?= ac_h(json_encode($bl . ' — all ' . count($bulk['ids']) . '? Each is checked again, and every family is told.')) ?>)">
            <input type="hidden" name="csrf_token" value="<?= ac_h($GLOBALS['MAM_CONSOLE_CSRF'] ?? '') ?>">
            <input type="hidden" name="action" value="adm_bulk"><input type="hidden" name="_console" value="admissions">
            <input type="hidden" name="act" value="<?= ac_h($bk) ?>">
            <?php foreach ($bulk['ids'] as $bid): ?><input type="hidden" name="ids[]" value="<?= (int) $bid ?>"><?php endforeach; ?>
            <button type="submit" class="ac-btn ac-btn--sm"><?= ac_h($bl) ?></button>
          </form>
        <?php endforeach; endif; ?>
        <?php if (isset($bulk['actions']['release'])):
          /* Scheduled release (admission-policy.php): the same held decisions,
             released by the job runner at a Lagos date and time, as the person
             scheduling them. Tomorrow 9:00 is offered; anything after now works. */
          $tz = new DateTimeZone(defined('MAM_CALENDAR_TZ') ? MAM_CALENDAR_TZ : 'Africa/Lagos');
          $tomorrow = (new DateTimeImmutable('tomorrow 09:00', $tz))->format('Y-m-d\TH:i'); ?>
          <form method="post" action="/admin/" class="ac-relsched">
            <input type="hidden" name="csrf_token" value="<?= ac_h($GLOBALS['MAM_CONSOLE_CSRF'] ?? '') ?>">
            <input type="hidden" name="action" value="adm_release_schedule"><input type="hidden" name="_console" value="admissions">
            <?php foreach ($bulk['ids'] as $bid): ?><input type="hidden" name="ids[]" value="<?= (int) $bid ?>"><?php endforeach; ?>
            <label class="ac-sub" for="admRelAt">or release at</label>
            <input class="ac-input ac-input--sm" type="datetime-local" id="admRelAt" name="at" value="<?= ac_h($tomorrow) ?>" required>
            <span class="ac-sub">Lagos time</span>
            <button type="submit" class="ac-btn ac-btn--sm">Schedule the release</button>
          </form>
        <?php endif; ?>
        <a class="ac-btn ac-btn--ghost ac-btn--sm" href="<?= ac_h($listUrl) ?>" data-adm-bulk-clear>Clear</a>
      <?php endif; ?>
    </div>

    <?php $rel = $A['releases'] ?? null;
      if ($rel && ($rel['upcoming'] || $rel['recent'])): ?>
      <?php /* Scheduled releases (admission-policy.php): what will go out, when, and
               who scheduled it; cancellable until the job runner takes it. */ ?>
      <section class="ac-inbox-releases" aria-labelledby="adm-rel-h">
        <h3 class="ac-inbox-group" id="adm-rel-h">Scheduled releases <span class="ac-inbox-groupn"><?= count($rel['upcoming']) ?></span></h3>
        <?php foreach ($rel['upcoming'] as $b): ?>
          <div class="ac-relbatch">
            <div class="ac-strong"><?= ac_h($b['words']) ?></div>
            <div class="ac-sub"><?= count($b['items']) ?> decision<?= count($b['items']) === 1 ? '' : 's' ?><?= $b['by_name'] !== '' ? ' · scheduled by ' . ac_h($b['by_name']) : '' ?> ·
              <?= ac_h(implode(', ', array_map(static fn($i) => (string) $i['reference'], array_slice($b['items'], 0, 6)))) ?><?= count($b['items']) > 6 ? ' …' : '' ?></div>
            <?php if ((string) $b['status'] === 'scheduled'): ?>
              <?php ac_action_btn('adm_release_cancel', 'admissions', ['batch' => (int) $b['id']], 'Cancel this release', 'ac-btn ac-btn--ghost ac-btn--sm',
                  'Cancel the scheduled release? The decisions stay held until somebody releases them.'); ?>
            <?php else: ?><span class="ac-sub">Running now</span><?php endif; ?>
          </div>
        <?php endforeach; ?>
        <?php foreach ($rel['recent'] as $b): ?>
          <div class="ac-relbatch">
            <div class="ac-sub"><?= ac_h($b['words']) ?> · <?= ac_h((string) $b['status'] === 'cancelled' ? 'cancelled' : (int) $b['released'] . ' released' . ((int) $b['skipped'] ? ', ' . (int) $b['skipped'] . ' skipped' : '')) ?></div>
          </div>
        <?php endforeach; ?>
      </section>
    <?php endif; ?>
    <?php if (!($A['groups'] ?? [])): ?>
      <?php ac_empty($dueNow !== '' ? 'Nothing is overdue' : 'Nothing here', $qNow !== '' ? 'No application matches “' . $qNow . '”.' : 'No application is in this view.'); ?>
    <?php else: foreach ($A['groups'] as $g): $gid = 'adm-g-' . $g['key'];
      /* A run's usual stage is said once, in its heading; a row names its stage
         only when it differs (a dot and the words), so "Application received" is
         not printed seven times and the waiting time stays on the first line. */
      $sc = array_count_values(array_map(static fn($r) => (string) $r['stage_label'], $g['rows']));
      arsort($sc);
      $usual = $g['label'] !== '' ? (string) array_key_first($sc) : ''; ?>
      <?php if ($g['label'] !== ''): ?>
        <h3 class="ac-inbox-group<?= $g['key'] === 'overdue' ? ' is-bad' : '' ?>" id="<?= ac_h($gid) ?>"><?= ac_h($g['label']) ?> <span class="ac-inbox-groupn"><?= count($g['rows']) ?></span>
          <?php if ($usual !== ''): ?><span class="ac-inbox-gstage"><?= ac_h($usual) ?></span><?php endif; ?></h3>
      <?php endif; ?>
      <ul class="ac-inbox-rows"<?= $g['label'] !== '' ? ' aria-labelledby="' . ac_h($gid) . '"' : '' ?>>
        <?php foreach ($g['rows'] as $r):
          $sel = $det && (int) $det['id'] === (int) $r['id'];
          $sla = $r['sla'];
          $name = (string) $r['applicant_name'] ?: '—';
          $waitTitle = $sla['open'] ? ac_join([$sla['days'] . ' day' . ($sla['days'] === 1 ? '' : 's') . ' at this stage',
              $sla['due'] ? ($sla['overdue'] ? 'past ' : 'due ') . mam_adm_date_words($sla['due']) : '']) : '';
          $by = (string) ($r['relationship'] ?? '') === 'guardian' ? ((string) ($r['guardian_name'] ?? '') ?: 'a guardian') : '';
          $stageHere = (string) $r['stage_label'] !== $usual ? (string) $r['stage_label'] : ''; ?>
          <li class="ac-inbox-row<?= $sel ? ' is-selected' : '' ?>" data-adm-row>
            <input class="ac-inbox-tick" type="checkbox" form="admSel" name="sel[]" value="<?= (int) $r['id'] ?>"
              aria-label="Select <?= ac_h($name) ?>"<?= in_array((int) $r['id'], $bulkIds, true) ? ' checked' : '' ?>>
            <a class="ac-inbox-link" href="<?= ac_h(ac_url('admissions', $keep(['app' => (int) $r['id']]))) ?>"<?= $sel ? ' aria-current="true"' : '' ?>>
              <div class="ac-inbox-l1">
                <span class="ac-inbox-name"><?= ac_h($name) ?></span>
                <span class="ac-inbox-wait<?= $sla['tone'] !== '' ? ' is-' . ac_h($sla['tone']) : '' ?>"<?= $waitTitle !== '' ? ' title="' . ac_h($waitTitle) . '"' : '' ?>>
                  <?php if ($sla['open']): ?><?= (int) $sla['days'] ?>d<span class="ac-vh"> waiting<?= $sla['overdue'] ? ', overdue' : '' ?></span><?php else: ?><span aria-hidden="true">—</span><?php endif; ?></span>
              </div>
              <div class="ac-inbox-l2">
                <?php if ($stageHere !== ''): ?><span class="ac-inbox-stage is-<?= ac_h($tone((string) $r['stage'], $r['outcome'] ?? null) ?: 'none') ?>"><?= ac_h($stageHere) ?></span><?php endif; ?>
                <?= ac_meta1([(string) $r['reference'], (string) $r['kind_short'], (string) ($r['applying_for'] ?? '')]) ?>
                <?php if ($by !== ''): ?><span class="ac-inbox-by" title="Applied by <?= ac_h($by) ?>"><span class="ac-inbox-byw">by </span><?= ac_h($by) ?></span><?php endif; ?>
                <?php if ((int) $r['duplicates'] > 0): ?><?= ac_pill('Duplicate?', 'bad') ?><?php endif; ?>
                <?php if ((int) $r['needs_assessment'] === 1 && $sla['open']): ?><?= ac_pill('Assess', 'warn') ?><?php endif; ?>
                <?php if (!empty($r['known'])): ?><?= ac_pill('Already ours') ?><?php endif; ?>
                <?php if ((int) ($r['earlier'] ?? 0) > 0): ?><?= ac_pill((int) $r['earlier'] . ' earlier') ?><?php endif; ?>
              </div>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endforeach; endif; ?>

    <form id="admSel" method="get" class="ac-inbox-pick">
      <input type="hidden" name="v" value="admissions"><input type="hidden" name="type" value="all">
      <?php foreach (array_diff_key($keep(), ['type' => 1]) as $hk => $hv): ?><input type="hidden" name="<?= ac_h($hk) ?>" value="<?= ac_h($hv) ?>"><?php endforeach; ?>
      <?php if ($det): ?><input type="hidden" name="app" value="<?= (int) $det['id'] ?>"><?php endif; ?>
      <button type="submit" class="ac-btn ac-btn--sm" data-ac-needs-tick="sel[]">Show moves for the selected</button>
    </form>
  </section>

  <?php if ($A['review'] ?? []): ?>
    <details class="ac-card ac-inbox-review">
      <summary class="ac-cardhead"><span class="ac-cardtitle">Needs a person</span><span class="ac-cardmeta"><?= count($A['review']) ?> open</span></summary>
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
    </details>
  <?php endif; ?>
  <?php /* The copy (Report / Copy now) is an operator tool, not part of the list: it is on System health. */ ?>
  </div>

  <div class="ac-inbox-detailcol">
    <?php if (!$det): ?>
      <div class="ac-card"><div class="ac-cardbody"><?php ac_empty('No application open', 'Choose one from the list.'); ?></div></div>
    <?php else:
      require_once __DIR__ . '/_admissions-decide.php';
      $fv = $det['family_view'];
      $dc = $det['decision'];
      $kind = (string) $det['kind'];
      $na = ac_adm_na((int) $det['id']);
      $st = $na['stepper'] ?? null;
      $hl = mam_adm_highlights($det);
      $self = ['v' => 'admissions'] + $keep(['app' => (int) $det['id']]);
      $stLink = '/status?ref=' . rawurlencode((string) $det['reference']); ?>
    <?php /* The open application as a record page (Salesforce's highlights panel,
             Linear's issue view): WHO and WHERE IT STANDS and WHAT TO DO first, in a
             header that stays in view while the rest scrolls on a desktop; the key
             facts as a strip under it; then what is missing, the details, history. */ ?>
    <article class="ac-card ac-inbox-detail" aria-labelledby="adm-d-name" id="adm-dec-<?= (int) $det['id'] ?>">
      <header class="ac-inbox-dhead">
        <a class="ac-inbox-back" href="<?= ac_h($listUrl) ?>"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i> Applications</a>
        <div class="ac-inbox-dtitle">
          <h2 id="adm-d-name"><?= ac_h((string) $det['applicant_name'] ?: '—') ?></h2>
          <?= ac_pill((string) $det['stage_label'], $tone((string) $det['stage'], $dc['outcome'] ?? null)) ?>
          <?php if ($st) ac_adm_steps($st, true); ?>
        </div>
        <p class="ac-inbox-dmeta">
          <span><?= ac_h((string) $det['reference']) ?></span>
          <span><?= ac_h((string) $det['kind_short']) ?></span>
          <?php if ($st && empty($st['final'])): ?><span><?= (int) $st['days'] ?> day<?= (int) $st['days'] === 1 ? '' : 's' ?> at this stage</span><?php endif; ?>
          <?php if ($st && $st['sla']): ?><span class="<?= $st['overdue'] ? 'is-bad' : '' ?>"><?= ac_h(rtrim(preg_replace('/\. The family was promised.*$/', '', (string) $st['sla']), '.')) ?></span><?php endif; ?>
        </p>
        <?php /* The moves: the server's recommended one first (admission-decide.php). */
          ac_adm_decide((int) $det['id'], 'admissions', 'all', $self, true, 'head'); ?>
      </header>

      <?php ac_adm_decide((int) $det['id'], 'admissions', 'all', $self, true, 'panels'); ?>

      <?php if ($det['duplicates']): foreach ($det['duplicates'] as $dup): ?>
        <div class="ac-inline-banner is-bad" role="note">
          <i class="fa-solid fa-clone" aria-hidden="true"></i>
          <span class="ac-inline-banner-t" title="<?= ac_h(($dup['basis'] === 'person' ? 'The same person' : 'Same name, birth date and email') . '. Never merged: a person decides, and either way it is recorded.') ?>">Possible duplicate of
            <a class="ac-nowrap" href="<?= ac_h(ac_url('admissions', $keep(['app' => (int) $dup['id']]))) ?>"><?= ac_h((string) $dup['reference']) ?></a></span>
          <?php if (isset(array_column($na['actions'] ?? [], null, 'key')['duplicate'])): ?>
            <a class="ac-btn ac-btn--sm" href="#adm-act-<?= (int) $det['id'] ?>-duplicate" data-ac-panel="adm-act-<?= (int) $det['id'] ?>-duplicate">Close this one</a>
          <?php endif; ?>
          <details class="ac-pop">
            <summary class="ac-btn ac-btn--sm">Different applications</summary>
            <div class="ac-pop-menu">
              <?php ac_form('adm_not_duplicate', 'admissions', ['adm' => (int) $det['id'], 'of' => (int) $dup['id']], 'class="ac-pop-form"'); ?>
                <label class="ac-field"><span class="ac-label">Why they are different</span>
                  <input class="ac-input ac-input--sm" name="note" maxlength="500" required></label>
                <button type="submit" class="ac-btn ac-btn--sm ac-btn--primary">Record it</button>
              <?php ac_form_end(); ?>
            </div>
          </details>
        </div>
      <?php endforeach; endif; ?>

      <?php /* The key facts (mam_adm_highlights): a label over a clean value each. */ ?>
      <section class="ac-inbox-facts" aria-label="<?= $kind === 'instructor' ? 'Would teach' : 'Applying for' ?>">
        <dl class="ac-facts">
          <?php foreach ($hl['facts'] as $f): ?>
            <div<?= $f['title'] !== '' ? ' title="' . ac_h($f['title']) . '"' : '' ?>><dt><?= ac_h($f['label']) ?></dt><dd><?= ac_h($f['value']) ?><?php if ($f['note'] !== ''): ?> <span class="ac-facts-note"><?= ac_h($f['note']) ?></span><?php endif; ?></dd></div>
          <?php endforeach; ?>
        </dl>
        <dl class="ac-contacts">
          <div><dt>Learner</dt><dd><?= ac_h($hl['learner']) ?></dd></div>
          <?php if ($hl['guardian'] !== null): ?><div><dt>Guardian</dt><dd><?= ac_h($hl['guardian']) ?></dd></div><?php endif; ?>
          <?php if ($dc): ?>
            <div><dt>Decision</dt><dd><?= ac_h(ac_join([['offer' => 'Offer', 'waitlist' => 'Waiting list', 'decline' => 'Decline'][$dc['outcome']] ?? $dc['outcome'],
                mam_adm_aid_label($dc), !empty($dc['expires_at']) ? 'held until ' . mam_adm_date_words($dc['expires_at']) : '', !empty($dc['accepted_at']) ? 'accepted' : '',
                !empty($dc['held_at']) && empty($dc['released_at']) ? 'not released' : '', ($dc['source'] ?? '') === 'legacy' ? 'copied from the old status' : ''])) ?></dd></div>
          <?php endif; ?>
          <?php /* Letters: the admission-letters work adds ONE row here — <div><dt>Letters</dt><dd>…</dd></div> —
                   (the last letter and its state). Keep this list a plain label/value list so it slots in. */ ?>
        </dl>
      </section>

      <?php ac_adm_decide((int) $det['id'], 'admissions', 'all', $self, true, 'readiness'); ?>

      <details class="ac-more ac-inbox-more">
        <summary>More details</summary>
        <dl class="ac-contacts">
          <?php /* What the family reads, in one sentence, and the page they read it on. The stages are drawn once, by the stepper. */ ?>
          <div><dt>Family sees</dt><dd><?= ac_h($fv['next']['text']) ?><?= $fv['reason'] ? ' <span class="ac-subi">Reason shown: ' . ac_h($fv['reason']) . '</span>' : '' ?>
            · <a href="<?= ac_h($stLink) ?>" target="_blank" rel="noopener">Open /status</a></dd></div>
          <div><dt>Person</dt><dd><?= $det['applicant_person_id'] ? 'Keyed to person #' . (int) $det['applicant_person_id'] : 'Not keyed to a person yet' ?></dd></div>
          <?php if ((int) $det['needs_assessment'] === 1): ?><div><dt>Assessment</dt><dd>Needs the assessment to place</dd></div><?php endif; ?>
          <?php if (!empty($det['intake_term'])): ?>
            <div><dt>Intake</dt><dd><?= ac_h((string) $det['intake_term']['label'] . ' ' . (string) $det['intake_term']['year_label'] . ' · '
                . mam_adm_date_words((string) $det['intake_term']['starts_on']) . ' – ' . mam_adm_date_words((string) $det['intake_term']['ends_on'])) ?></dd></div>
          <?php elseif ((string) ($det['intake_label'] ?? '') !== ''): ?>
            <div><dt>Intake</dt><dd><?= ac_h((string) $det['intake_label']) ?> <span class="ac-subi">not on the academic calendar yet</span></dd></div>
          <?php endif; ?>
          <?php if (!empty($det['fee_invoice_id'])): ?>
            <div><dt>Invoice</dt><dd><?= ac_h((string) (mam_db_row('SELECT public_ref FROM fee_invoices WHERE id = ?', [(int) $det['fee_invoice_id']])['public_ref'] ?? '')) ?></dd></div>
          <?php endif; ?>
          <?php if ($det['old_link']): ?>
            <div><dt>Old screen</dt><dd><a href="<?= ac_h(ac_url($det['old_link'][0], $det['old_link'][1])) ?>">Open the <?= ac_h(strtolower((string) $det['kind_short'])) ?> record</a></dd></div>
          <?php endif; ?>
        </dl>
      </details>

      <?php /* History: the last thing that happened, the rest on request. */
        $hist = [];
        foreach ($det['events'] as $ev) {
            $hist[] = [(string) $ev['created_at'], ac_join([$ev['from_stage'] ? mam_adm_stage_label($kind, (string) $ev['from_stage']) . ' → ' . mam_adm_stage_label($kind, (string) $ev['to_stage'], $ev['closed_reason'] ?? null)
                : mam_adm_stage_label($kind, (string) $ev['to_stage'], $ev['closed_reason'] ?? null), (string) $ev['what'], (string) ($ev['actor_name'] ?? ''), (string) ($ev['reason'] ?? '')])];
        }
        foreach ($det['notices'] as $n) {
            $hist[] = [(string) ($n['sent_at'] ?: $n['created_at']), 'Letter “' . str_replace('_', ' ', (string) $n['template']) . '” — '
                . (['sent' => 'sent to ' . ($n['to_email'] ?? ''), 'failed' => 'not sent yet (retried)', 'queued' => 'queued', 'skipped' => 'no address to write to'][(string) $n['status']] ?? (string) $n['status'])];
        }
        usort($hist, static fn($a, $b) => strcmp($b[0], $a[0]));
        $histLine = static fn(array $h) => '<li><span class="ac-sub">' . ac_h(mam_console_date($h[0], 'j M H:i')) . '</span> ' . ac_h($h[1]) . '</li>'; ?>
      <?php if ($hist): ?>
        <section class="ac-inbox-hist" aria-labelledby="adm-hist-<?= (int) $det['id'] ?>">
          <h3 class="ac-dec-h" id="adm-hist-<?= (int) $det['id'] ?>">History</h3>
          <ul class="ac-list"><?= $histLine($hist[0]) ?></ul>
          <?php if (count($hist) > 1): ?>
            <details class="ac-more"><summary>Show all <?= count($hist) ?></summary>
              <ul class="ac-list"><?php foreach (array_slice($hist, 1) as $h) echo $histLine($h); ?></ul>
            </details>
          <?php endif; ?>
        </section>
      <?php endif; ?>
      <?php /* ← A "Letters" section, if the letters work wants more than its row above, goes here: after History, before the card ends. */ ?>
    </article>
    <?php endif; ?>
  </div>
</div>

<?php /* What happened, to whom, and who was told — the flash as a toast (admin/console.php
         leaves it to this screen). A success clears itself; an error stays a banner. */
  if (($flashOk ?? null) !== null): ?>
  <div class="ac-toast" role="status" data-ac-toast>
    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
    <span><?= isset($_GET['app']) && $det ? '<strong>' . ac_h((string) $det['applicant_name']) . '</strong> · ' : '' ?><?= ac_h((string) $flashOk) ?></span>
    <button type="button" class="ac-toast-x" data-ac-toast-close aria-label="Dismiss"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
  </div>
<?php endif; ?>

<?php /* The ? overlay: every key the inbox answers. A dialog with its focus trapped;
         shown only by the script, so it never promises keys that are not there. */ ?>
<div class="ac-keys" id="ac-keys" role="dialog" aria-modal="true" aria-labelledby="ac-keys-t" hidden>
  <div class="ac-keys-box">
    <div class="ac-keys-head"><h2 id="ac-keys-t">Keyboard shortcuts</h2>
      <button type="button" class="ac-btn ac-btn--ghost ac-btn--icon" data-ac-keys-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></div>
    <dl class="ac-keys-list">
      <div><dt><kbd class="ac-kbd">j</kbd> <kbd class="ac-kbd">k</kbd></dt><dd>Next · previous application</dd></div>
      <div><dt><kbd class="ac-kbd">Enter</kbd></dt><dd>Open it</dd></div>
      <div><dt><kbd class="ac-kbd">x</kbd></dt><dd>Select it, for a move on several</dd></div>
      <div><dt><kbd class="ac-kbd">1</kbd> <kbd class="ac-kbd">2</kbd> <kbd class="ac-kbd">3</kbd></dt><dd>The first three moves on the open application</dd></div>
      <div><dt><kbd class="ac-kbd">s</kbd></dt><dd>Search this list</dd></div>
      <div><dt><kbd class="ac-kbd">Esc</kbd></dt><dd>Close a panel or menu</dd></div>
      <div><dt><kbd class="ac-kbd">?</kbd></dt><dd>This list</dd></div>
    </dl>
    <p class="ac-sub">Keys never fire while you are typing.</p>
  </div>
</div>
