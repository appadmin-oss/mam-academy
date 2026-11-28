<?php
/**
 * Identity review — the people the identity copy could not decide
 * (api/modules/identity/lib/identity-copy.php). Each item shows its evidence
 * side by side and offers only the decisions that fit it. Nothing is applied
 * until a person decides here; every decision is recorded with who took it.
 */
declare(strict_types=1);
/** @var array $d */
$reasons = (array) ($d['reasons'] ?? []);
$items = (array) ($d['items'] ?? []);
$status = (string) ($d['status'] ?? 'open');
$reasonF = $d['reason'] ?? null;
$open = (array) ($d['open_by_reason'] ?? []);
$labels = MAM_ID_DECISION_LABELS;

/** One record of evidence, as a definition panel. Every value escaped. */
$panel = static function (string $title, array $p): void {
    if (!$p) return; ?>
  <div class="ac-stack">
    <div class="ac-label"><?= ac_h($title) ?></div>
    <?php if (!empty($p['erased'])): ?>
      <div class="ac-note">An erased person. Nothing about them is shown.</div>
    <?php else: ?>
      <div class="ac-strong"><?= ac_h((string) ($p['name'] ?? '—')) ?></div>
      <div class="ac-defs">
        <?php
          ac_def('Date of birth', ac_h((string) (($p['dob'] ?? '') !== '' ? substr((string) $p['dob'], 0, 10) : 'not given')));
          if (!empty($p['emails'])) ac_def('Email', ac_h(implode(', ', (array) $p['emails'])));
          if (!empty($p['email'])) ac_def('Email', ac_h((string) $p['email']));
          if (!empty($p['phones'])) ac_def('Phone', ac_h(implode(', ', (array) $p['phones'])));
          if (!empty($p['roles'])) ac_def('Roles', ac_h(implode(', ', (array) $p['roles'])));
          foreach ((array) ($p['accounts'] ?? []) as $a) {
              ac_def('Signs in as', '<span class="ac-mono">' . ac_h((string) $a['username']) . '</span> · ' . ac_h((string) $a['role'])
                  . ((string) $a['status'] !== 'active' ? ' · ' . ac_h((string) $a['status']) : '') . (!empty($a['managed']) ? ' · managed' : ''));
          }
          foreach ((array) ($p['applications'] ?? []) as $a) {
              ac_def('Application', '<span class="ac-mono">' . ac_h((string) ($a['ref'] ?? '')) . '</span> · ' . ac_h((string) ($a['status'] ?? ''))
                  . (!empty($a['guardian']) ? ' · guardian ' . ac_h((string) $a['guardian']) : ''));
          }
          foreach ((array) ($p['payments'] ?? []) as $pay) {
              ac_def('Paid', ac_h((string) $pay['count']) . ' payment' . ((int) $pay['count'] === 1 ? '' : 's') . ' · ' . ac_h((string) $pay['currency']) . ' ' . ac_h(number_format((float) $pay['total'], 2)));
          }
        ?>
      </div>
    <?php endif; ?>
  </div>
<?php };

/** The scalar facts of an item (the guardian's text, an age, an application). */
$facts = static function (array $ev): void {
    $rows = [];
    foreach (['application' => 'Application', 'status' => 'Status', 'kind' => 'Intake', 'guardian_name' => 'Guardian named',
              'guardian_email' => 'Guardian email', 'guardian_phone' => 'Guardian phone', 'age' => 'Age', 'learner' => 'Learner',
              'learner_dob' => 'Learner born', 'guardian' => 'Guardian', 'scope' => 'Access scope', 'since' => 'Since'] as $k => $l) {
        if (!array_key_exists($k, $ev) || is_array($ev[$k]) || $ev[$k] === null || $ev[$k] === '') continue;
        $rows[$l] = (string) $ev[$k];
    }
    if (array_key_exists('learner_has_login', $ev)) $rows['Learner has a login'] = $ev['learner_has_login'] ? 'yes' : 'not yet';
    if (!$rows) return; ?>
  <div class="ac-stack">
    <div class="ac-label">What the record says</div>
    <div class="ac-defs"><?php foreach ($rows as $l => $v) ac_def($l, ac_h($v)); ?></div>
  </div>
<?php };
?>
<?php ac_head('Identity review',
    'People the identity copy could not decide on its own. Nothing here is merged, split or linked until you decide — and every decision is kept with your name.'); ?>

<?php ac_kpis([
    ['label' => 'Waiting for a decision', 'value' => (string) (int) ($d['open'] ?? 0), 'tone' => (int) ($d['open'] ?? 0) > 0 ? 'bad' : '',
     'note' => (int) ($d['decided'] ?? 0) . ' decided so far'],
    ['label' => 'People', 'value' => (string) (int) ($d['people'] ?? 0), 'note' => 'one row per human, child or adult'],
    ['label' => 'Accounts with a username', 'value' => (string) (int) ($d['accounts'] ?? 0),
     'note' => (int) ($d['unsynced'] ?? 0) > 0 ? (int) $d['unsynced'] . ' logins not copied yet' : 'every login copied'],
    ['label' => 'Guardianships', 'value' => (string) (int) ($d['guardianships'] ?? 0), 'note' => 'active or in review'],
]); ?>

<?php
  $run = $d['last_run'] ?? null;
  $mode = (string) ($d['mode'] ?? 'report');
  $runHtml = '<strong>The nightly copy is set to ' . ac_h($mode) . '.</strong> '
    . ($mode === 'report' ? 'It runs, counts, and writes nothing. ' : ($mode === 'apply' ? 'It writes new people, accounts and guardianships; it never merges or deletes. ' : 'It does not run. '))
    . ($run ? 'Last run: ' . ac_h($run['mode']) . ' on ' . ac_h(mam_console_date((string) $run['at'], 'j M Y, H:i'))
        . ' — people ' . ac_h(sprintf('%+d', (int) ($run['counts']['delta']['people'] ?? 0)))
        . ', accounts ' . ac_h(sprintf('%+d', (int) ($run['counts']['delta']['accounts'] ?? 0)))
        . ', guardianships ' . ac_h(sprintf('%+d', (int) ($run['counts']['delta']['guardianships'] ?? 0))) . '.'
      : 'It has not run yet.')
    . ' Change the mode in Settings (identity_copy_mode).';
  ob_start();
  ac_form('identity_copy_run', 'identity', ['mode' => 'report'], 'class="ac-row"'); ?>
    <button type="submit" class="ac-btn ac-btn--sm">Run a report</button>
  <?php ac_form_end();
  ac_form('identity_copy_run', 'identity', ['mode' => 'apply'], 'class="ac-row" onsubmit="return confirm(' . ac_h(json_encode('Copy now? New people, accounts and usernames are written. Nothing is merged or deleted.')) . ')"'); ?>
    <button type="submit" class="ac-btn ac-btn--sm ac-btn--primary">Copy now</button>
  <?php ac_form_end();
  $runActions = (string) ob_get_clean();
  ac_banner('info', 'fa-people-arrows', $runHtml, $runActions);
?>

<nav class="ac-tabs" aria-label="Which items">
  <?php foreach (['open' => 'Waiting', 'decided' => 'Decided', 'dismissed' => 'Dismissed'] as $k => $l): ?>
    <a class="ac-tab<?= $status === $k ? ' is-active' : '' ?>" href="<?= ac_h(ac_url('identity', ['status' => $k])) ?>"<?= $status === $k ? ' aria-current="page"' : '' ?>><?= ac_h($l) ?><?php if ($k === 'open'): ?> <span class="ac-tabn"><?= (int) ($d['open'] ?? 0) ?></span><?php endif; ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($status === 'open' && $open): ?>
  <div class="ac-row ac-mt">
    <a class="ac-btn ac-btn--sm<?= $reasonF === null ? ' ac-btn--primary' : '' ?>" href="<?= ac_h(ac_url('identity', ['status' => 'open'])) ?>">All</a>
    <?php foreach ($reasons as $rk => $meta): if (empty($open[$rk])) continue; ?>
      <a class="ac-btn ac-btn--sm<?= $reasonF === $rk ? ' ac-btn--primary' : '' ?>" href="<?= ac_h(ac_url('identity', ['status' => 'open', 'reason' => $rk])) ?>"><?= ac_h((string) $meta['label']) ?> · <?= (int) $open[$rk] ?></a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if (!$items): ?>
  <?php ac_empty($status === 'open' ? 'Nothing is waiting' : 'Nothing here yet',
      $status === 'open' ? 'Every person the copy has met so far was clear enough to copy without asking. Run a report to see what the next copy would find.'
                         : 'Decisions appear here once they are taken.'); ?>
<?php endif; ?>

<?php foreach ($items as $it):
  $ev = (array) ($it['evidence'] ?? []);
  $meta = (array) ($it['meta'] ?? []);
  $rk = (string) $it['reason'];
  $hid = ['review_id' => (int) $it['id'], 'reason_filter' => (string) ($reasonF ?? '')];
  // Who the split would make: the applicant record's person is the child.
  $kid = (array) ($ev['applicant'] ?? ($ev['login'] ?? []));
?>
  <?php ac_card_open((string) ($meta['label'] ?? $rk), '#' . (int) $it['id'] . ' · ' . mam_console_date((string) $it['created_at'], 'j M Y'),
      $status !== 'open' ? ac_pill((string) ($labels[(string) $it['decision']] ?? (string) $it['decision']), $status === 'decided' ? 'good' : '') : ''); ?>
    <div class="ac-cardbody">
      <p class="ac-note"><?= ac_h((string) ($meta['ask'] ?? '')) ?></p>
      <div class="ac-cols ac-cols--2 ac-mt">
        <?php
          $shown = 0;
          foreach (['account' => 'The account', 'applicant' => 'The applicant record', 'login' => 'The login', 'person' => 'The person',
                    'learner' => 'The learner', 'guardian' => 'The guardian’s account', 'submitted' => 'What the application says'] as $k => $t) {
              if (!empty($ev[$k]) && is_array($ev[$k])) { $panel($t, (array) $ev[$k]); $shown++; }
          }
          foreach ((array) ($ev['holders'] ?? []) as $h) { $panel('Already on this address', (array) $h); $shown++; }
          $facts($ev);
        ?>
      </div>

      <?php if ($status === 'open'): ?>
        <div class="ac-row ac-mt">
          <?php foreach ((array) ($meta['decisions'] ?? []) as $dec):
            $label = (string) ($labels[$dec] ?? $dec); ?>
            <?php if ($dec === 'parent_child' && in_array($rk, ['user_customer_name_differs', 'minor_on_guardian_email'], true)): ?>
              <details class="ac-disclose"><summary class="ac-btn ac-btn--sm ac-btn--primary">Parent and child — split…</summary>
                <?php ac_form('identity_review_decide', 'identity', $hid + ['decision' => 'parent_child'], 'class="ac-mt"'); ?>
                  <p class="ac-note">The existing login stays with the <strong>parent</strong>, who becomes the child’s guardian. The child gets their own login and username (managed if under 13). The applicant record goes with the child. Payments stay with whoever paid.</p>
                  <div class="ac-fields">
                    <label class="ac-field"><span class="ac-label">Child’s full name</span>
                      <input class="ac-input" name="child_name" required maxlength="120" autocomplete="off" value="<?= ac_h((string) ($kid['name'] ?? '')) ?>"></label>
                    <label class="ac-field"><span class="ac-label">Child’s date of birth</span>
                      <input class="ac-input" type="date" name="child_dob" required value="<?= ac_h(substr((string) ($kid['dob'] ?? ''), 0, 10)) ?>"></label>
                  </div>
                  <label class="ac-tick"><input type="checkbox" name="move_enrolments" value="1" checked> Move the course enrolments on this login to the child</label>
                  <label class="ac-tick"><input type="checkbox" name="share_email" value="1"> The child may also sign in with the family email (then “Who’s signing in?” appears)</label>
                  <label class="ac-field"><span class="ac-label">Note (optional)</span>
                    <input class="ac-input" name="note" maxlength="500" autocomplete="off"></label>
                  <div class="ac-row ac-mt"><button type="submit" class="ac-btn ac-btn--primary">Split into parent and child</button></div>
                <?php ac_form_end(); ?>
              </details>
            <?php elseif ($dec === 'set_dob'): ?>
              <?php ac_form('identity_review_decide', 'identity', $hid + ['decision' => 'set_dob'], 'class="ac-row"'); ?>
                <label class="ac-field"><span class="ac-label">Date of birth</span>
                  <input class="ac-input" type="date" name="dob" required></label>
                <button type="submit" class="ac-btn ac-btn--sm ac-btn--primary"><?= ac_h($label) ?></button>
              <?php ac_form_end(); ?>
            <?php elseif (in_array($dec, ['dismiss', 'unrelated', 'continue', 'end'], true)): ?>
              <details class="ac-disclose"><summary class="ac-btn ac-btn--sm<?= $dec === 'end' ? ' ac-btn--danger' : '' ?>"><?= ac_h($label) ?>…</summary>
                <?php ac_form('identity_review_decide', 'identity', $hid + ['decision' => $dec], 'class="ac-mt"'); ?>
                  <label class="ac-field"><span class="ac-label"><?= ac_h($dec === 'continue' ? 'How the learner agreed (kept on the guardianship)' : 'Why — kept with the decision') ?></span>
                    <input class="ac-input" name="note" required minlength="3" maxlength="500" autocomplete="off"></label>
                  <div class="ac-row ac-mt"><button type="submit" class="ac-btn ac-btn--sm<?= $dec === 'end' ? ' ac-btn--danger' : ' ac-btn--primary' ?>"><?= ac_h($label) ?></button></div>
                <?php ac_form_end(); ?>
              </details>
            <?php else: ?>
              <?php ac_action_btn('identity_review_decide', 'identity', $hid + ['decision' => $dec],
                  $dec === 'parent_child' ? ($rk === 'guardian_account_unlinked' || $rk === 'guardian_text_unlinked' ? 'Link this guardian' : 'Parent and child') : $label,
                  'ac-btn ac-btn--sm' . ($dec === 'same' || $dec === 'parent_child' ? ' ac-btn--primary' : ''),
                  $dec === 'parent_child' && $rk === 'guardian_text_unlinked' ? 'Make this guardian an account, link them to the learner and email them an invitation?' : ''); ?>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="ac-defs ac-mt">
          <?php
            ac_def('Decided by', ac_h((string) ($it['decided_by_name'] ?? '—')) . ' · ' . ac_h(mam_console_date((string) $it['decided_at'], 'j M Y, H:i')));
            if (!empty($it['decision_note'])) ac_def('Note', ac_h((string) $it['decision_note']));
          ?>
        </div>
      <?php endif; ?>
    </div>
  <?php ac_card_close(); ?>
<?php endforeach; ?>
