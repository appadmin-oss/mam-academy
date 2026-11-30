<?php
/**
 * Letters — the register of admission letters (admission-letters.php, v118).
 * Every letter issued, newest first, with its derived state; the row actions
 * are the card's (_letters.php). Who signs the next letter is set here.
 */
declare(strict_types=1);
/** @var array $d */
$rows = (array) ($d['rows'] ?? []);
$counts = (array) ($d['counts'] ?? []);
$sig = (array) ($d['signatory'] ?? []);
$keep = array_filter(['state' => (string) ($d['state'] ?? ''), 'kind' => (string) ($d['kind'] ?? ''), 'q' => (string) ($d['q'] ?? '')], static fn($v) => $v !== '');
$maySet = isset($adminUser) ? (!$adminUser || mam_admin_can($adminUser, 'settings')) : false;
?>
<?php ac_head('Letters', (int) ($d['total'] ?? 0) . ' issued · signed by ' . ($sig['set'] ?? false ? (string) $sig['name'] : 'nobody yet')); ?>

<?php if (!($sig['set'] ?? false)): ?>
  <?php ac_banner('warn', 'fa-signature', 'No signatory is set, so letters are signed “The Admissions Office”.'); ?>
<?php endif; ?>

<div class="ac-toolbar">
  <form class="ac-searchform" method="get" action="/admin/console.php" role="search">
    <input type="hidden" name="v" value="letters">
    <?php foreach (array_diff_key($keep, ['q' => 1]) as $k => $v): ?><input type="hidden" name="<?= ac_h($k) ?>" value="<?= ac_h($v) ?>"><?php endforeach; ?>
    <input class="ac-input ac-search" type="search" name="q" value="<?= ac_h((string) ($d['q'] ?? '')) ?>" placeholder="Letter or application reference, or learner" aria-label="Search letters">
  </form>
  <?php ac_facet('letters', 'state', 'State', MAM_LETTER_STATES, $keep, $counts); ?>
  <?php ac_facet('letters', 'kind', 'Kind', MAM_LETTER_KINDS, $keep); ?>
</div>

<?php ac_card_open('Register', count($rows) . ' shown'); ?>
  <div class="ac-tablewrap">
    <table class="ac-table">
      <thead><tr><th>Reference</th><th>Learner</th><th>Kind</th><th>State</th><th>Last</th><th></th></tr></thead>
      <tbody>
        <?php if (!$rows): ?>
          <?php ac_table_empty(6, 'No letters match. A letter is issued when an offer is released, and another when the family accepts.'); ?>
        <?php else: foreach ($rows as $row): $l = $row['letter']; $s = $row['status']; ?>
          <tr>
            <td><div class="ac-mono"><?= ac_h($l['ref']) ?></div>
                <div class="ac-sub"><?= ac_h(mam_console_date((string) $l['issued_at'], 'j M Y')) ?><?= (int) $l['version'] > 1 ? ' · v' . (int) $l['version'] : '' ?></div></td>
            <td><?php if (!empty($l['admission_id'])): ?>
                  <a href="<?= ac_h(ac_url('admissions', ['type' => 'all', 'app' => (int) $l['admission_id']])) ?>"><?= ac_h(mam_admissions_first_word((string) ($l['applicant_name'] ?? ''), '—')) ?></a>
                  <div class="ac-sub ac-mono"><?= ac_h((string) ($l['app_ref'] ?? '')) ?></div>
                <?php else: ?><span class="ac-sub">Application removed</span><?php endif; ?></td>
            <td><?= ac_h(MAM_LETTER_KINDS[$l['kind']] ?? '') ?></td>
            <td><?= ac_pill($s['label'], ac_letter_tone($s['key'])) ?>
                <?php if (!empty($l['revoke_reason'])): ?><div class="ac-sub"><?= ac_h(mb_strimwidth((string) $l['revoke_reason'], 0, 80, '…')) ?></div><?php endif; ?></td>
            <td class="ac-sub"><?= ac_h(ac_letter_last($s)) ?></td>
            <td><?php ac_letter_actions($row, 'letters'); ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
<?php ac_card_close('Views count only a browser opening the family\'s link, downloads only the PDF through it: advisory, never proof. There is no tracking pixel.'); ?>

<?php if ($maySet): ?>
  <?php ac_card_open('Signatory', 'The next letter carries this; issued letters keep theirs'); ?>
    <div class="ac-cardbody">
      <?php ac_form('letters_settings', 'letters', [], 'enctype="multipart/form-data" class="ac-stack"'); ?>
        <label class="ac-field"><span class="ac-label">Name</span>
          <input class="ac-input" name="letters_signatory_name" maxlength="120" value="<?= ac_h((string) mam_setting('letters_signatory_name', '')) ?>" autocomplete="off"></label>
        <label class="ac-field"><span class="ac-label">Position</span>
          <input class="ac-input" name="letters_signatory_position" maxlength="120" value="<?= ac_h((string) mam_setting('letters_signatory_position', '')) ?>" autocomplete="off"></label>
        <label class="ac-field"><span class="ac-label">Signature image (PNG or JPEG, optional)</span>
          <input class="ac-input" type="file" name="signature" accept="image/png,image/jpeg"></label>
        <?php if (!empty($sig['file'])): ?>
          <label class="ac-tickrow"><input type="checkbox" name="signature_clear" value="1"> <span>Stop printing the stored signature</span></label>
        <?php endif; ?>
        <label class="ac-tickrow"><input type="checkbox" name="letters_scholarship_awards" value="1"<?= !empty($d['scholarship']) ? ' checked' : '' ?>> <span>Send a letter with a scholarship award</span></label>
        <div class="ac-row"><button type="submit" class="ac-btn ac-btn--primary">Save</button></div>
      <?php ac_form_end(); ?>
    </div>
  <?php ac_card_close(); ?>
<?php endif; ?>
