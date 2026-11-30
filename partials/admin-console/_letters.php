<?php
/**
 * Admission letters in the console (admission-letters.php, schema v118):
 * the compact Letters line every admissions card draws, and the row actions
 * the Letters register shares with it. Every form posts to admin/index.php
 * (letter_resend / letter_revoke / letter_reissue / letter_retry), which owns
 * the capability check; the lib re-checks and audits.
 */
declare(strict_types=1);

/** The tone of a letter's derived state. */
function ac_letter_tone(string $key): string {
    return ['issued' => 'warn', 'delivered' => '', 'viewed' => 'accent', 'accepted' => 'good', 'declined' => 'bad',
            'expired' => 'bad', 'revoked' => 'bad', 'superseded' => ''][$key] ?? '';
}

/** "Viewed 2 Dec · 2 views, 1 download (advisory)". */
function ac_letter_last(array $s): string {
    $parts = [];
    if ($s['last']['label'] !== '') $parts[] = $s['last']['label'] . ' ' . mam_console_date($s['last']['at']);
    if ($s['views'] || $s['downloads']) $parts[] = $s['views'] . ' view' . ($s['views'] === 1 ? '' : 's') . ', ' . $s['downloads'] . ' download' . ($s['downloads'] === 1 ? '' : 's') . ' (advisory)';
    if ($s['email_failed']) $parts[] = 'email not delivered yet';
    return implode(' · ', $parts);
}

/** The actions on one letter: View, Resend, Re-issue, Revoke with a reason. $hidden carries `adm` back to a card. */
function ac_letter_actions(array $row, string $screen, array $hidden = []): void {
    $l = $row['letter'];
    $live = empty($l['revoked_at']) && empty($l['superseded_at']);
    $h = $hidden + ['letter_id' => (int) $l['id']]; ?>
  <div class="ac-row">
    <a class="ac-btn ac-btn--sm" href="<?= ac_h($row['urls']['view_path']) ?>" target="_blank" rel="noopener">View</a>
    <?php if ($live): ?>
      <?php ac_action_btn('letter_resend', $screen, $h, 'Resend', 'ac-btn ac-btn--sm', 'Email a copy of ' . $l['ref'] . ' to the family?'); ?>
    <?php endif; ?>
    <?php if (empty($l['superseded_at'])): ?>
      <?php ac_action_btn('letter_reissue', $screen, $h, 'Re-issue', 'ac-btn ac-btn--sm', 'Issue a new letter from today\'s text? ' . $l['ref'] . ' will be marked replaced.'); ?>
    <?php endif; ?>
    <?php if (empty($l['revoked_at'])): ?>
      <details class="ac-disclose"><summary class="ac-btn ac-btn--sm">Revoke…</summary>
        <?php ac_form('letter_revoke', $screen, $h, 'class="ac-row ac-mt-sm"'); ?>
          <input class="ac-input ac-input--sm ac-grow" name="reason" required minlength="5" maxlength="1000" autocomplete="off" aria-label="Why the letter is withdrawn" placeholder="Why it is withdrawn (kept, audited)">
          <button type="submit" class="ac-btn ac-btn--sm">Withdraw the letter</button>
        <?php ac_form_end(); ?>
      </details>
    <?php endif; ?>
  </div>
<?php }

/** The Letters line on an admissions card. Draws nothing until there is a letter or a failure. */
function ac_letters_line(int $admId, string $screen): void {
    $card = mam_console_try('letters.card.' . $admId, fn() => mam_letter_card($admId), null);
    if (!$card || (!$card['letters'] && !$card['failure'])) return;
    $hidden = ['adm' => $admId]; ?>
  <h3 class="ac-dec-h">Letters</h3>
  <ul class="ac-list">
    <?php foreach ($card['letters'] as $row): $l = $row['letter']; $s = $row['status']; ?>
      <li class="ac-stack ac-mt-sm">
        <div class="ac-row">
          <span class="ac-mono"><?= ac_h($l['ref']) ?></span>
          <span class="ac-sub"><?= ac_h(MAM_LETTER_KINDS[$l['kind']] ?? '') ?><?= (int) $l['version'] > 1 ? ' · version ' . (int) $l['version'] : '' ?></span>
          <?= ac_pill($s['label'], ac_letter_tone($s['key'])) ?>
          <?php if ($s['stale']): ?><?= ac_pill('Offer has changed — re-issue', 'warn') ?><?php endif; ?>
        </div>
        <span class="ac-sub"><?= ac_h(ac_letter_last($s)) ?></span>
        <?php ac_letter_actions($row, $screen, $hidden); ?>
      </li>
    <?php endforeach; ?>
    <?php if ($card['failure']): $f = $card['failure']; ?>
      <li class="ac-stack ac-mt-sm">
        <div class="ac-row"><?= ac_pill('Letter not issued', 'bad') ?><span class="ac-sub"><?= ac_h(MAM_LETTER_KINDS[$f['kind']] ?? '') ?> · <?= ac_h(mam_console_date($f['at'])) ?></span></div>
        <?php ac_action_btn('letter_retry', $screen, $hidden + ['kind' => $f['kind']], 'Retry', 'ac-btn ac-btn--sm ac-btn--primary'); ?>
      </li>
    <?php endif; ?>
  </ul>
  <?php if ($card['older']): ?><p class="ac-sub"><?= (int) $card['older'] ?> earlier version<?= $card['older'] === 1 ? '' : 's' ?> kept in the <a href="<?= ac_h(ac_url('letters', ['q' => (string) (mam_adm_get($admId)['reference'] ?? '')])) ?>">Letters register</a>.</p><?php endif; ?>
<?php }
