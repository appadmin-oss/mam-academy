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

<?php if ($maySet): $ed = (array) ($d['editor'] ?? []); $ek = (string) ($ed['kind'] ?? 'offer'); $pv = (array) ($ed['preview'] ?? []);
  $dsig = (array) ($ed['default_sig'] ?? []); ?>
  <?php /* The wording of each kind of letter and who signs it (owner, 2026-11-30):
           a template with merge fields, validated on save (an unknown field is
           refused); the preview is the server's, of the draft as typed. Issued
           letters keep their frozen text whatever is saved here. */ ?>
  <section class="ac-card" id="ltr-template" aria-labelledby="ltr-template-h">
    <div class="ac-cardhead"><h2 class="ac-cardtitle" id="ltr-template-h">Wording and signatory</h2>
      <span class="ac-cardmeta">The next letter uses what is saved here; issued letters keep their own text</span></div>
    <nav class="ac-tabs ac-ltr-kinds" aria-label="Kind of letter">
      <?php foreach ((array) ($ed['kinds'] ?? MAM_LETTER_KINDS) as $k => $l): ?>
        <a class="ac-tab" href="<?= ac_h(ac_url('letters', ['tpl' => $k])) ?>#ltr-template"<?= $k === $ek ? ' aria-current="page"' : '' ?>><?= ac_h($l) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="ac-cardbody ac-cols ac-cols--2 ac-ltr-edit">
      <div class="ac-stack">
        <?php ac_form('letters_template_save', 'letters', ['kind' => $ek, 'v' => 'letters', 'tpl' => $ek, 'pv' => '1'], 'class="ac-stack" id="ltrForm"'); ?>
          <fieldset class="ac-plainset ac-stack">
            <legend class="ac-label">Signed by, for this kind</legend>
            <div class="ac-ltr-sigrow">
              <label class="ac-field"><span class="ac-label">Name</span>
                <input class="ac-input" name="sig_name" maxlength="120" autocomplete="off" data-ltr-pv="sig_name"
                  value="<?= ac_h((string) ($ed['own']['name'] ?? '')) ?>" placeholder="<?= ac_h((string) ($dsig['name'] ?? '')) ?>"></label>
              <label class="ac-field"><span class="ac-label">Position</span>
                <input class="ac-input" name="sig_position" maxlength="120" autocomplete="off" data-ltr-pv="sig_position"
                  value="<?= ac_h((string) ($ed['own']['position'] ?? '')) ?>" placeholder="<?= ac_h((string) ($dsig['position'] ?? '')) ?>"></label>
            </div>
            <p class="ac-hint">Blank: the default signatory below signs it. A kind with its own signatory never prints the default signature image.</p>
          </fieldset>
          <label class="ac-field"><span class="ac-label">Subject</span>
            <input class="ac-input" name="subject" maxlength="160" required data-ltr-pv="subject" value="<?= ac_h((string) ($ed['subject'] ?? '')) ?>"></label>
          <label class="ac-field"><span class="ac-label">Letter</span>
            <textarea class="ac-textarea ac-ltr-body" name="body" rows="18" maxlength="6000" required data-ltr-pv="body"
              aria-describedby="ltr-body-hint"><?= ac_h((string) ($ed['body'] ?? '')) ?></textarea></label>
          <p class="ac-hint" id="ltr-body-hint">A blank line starts a new paragraph. A paragraph whose field has no value for a letter is left out, so put optional terms — aid, a deposit — in a paragraph of their own. The salutation, date, address and closing are added for you (“Yours sincerely” when the letter is addressed by name).</p>
          <details class="ac-ltr-fields">
            <summary>Merge fields (<?= count((array) ($ed['fields'] ?? [])) ?>)</summary>
            <dl class="ac-ltr-fieldlist">
              <?php foreach ((array) ($ed['fields'] ?? []) as $fk => $fl): ?>
                <div><dt class="ac-mono">{<?= ac_h($fk) ?>}</dt><dd><?= ac_h($fl) ?></dd></div>
              <?php endforeach; ?>
            </dl>
          </details>
          <div class="ac-row">
            <button type="submit" class="ac-btn ac-btn--primary">Save the wording</button>
            <button type="submit" class="ac-btn" formmethod="get" formaction="/admin/console.php" formnovalidate>Preview</button>
          </div>
        <?php ac_form_end(); ?>
        <?php if (!empty($ed['template']['custom'])): ?>
          <?php ac_action_btn('letters_template_reset', 'letters', ['kind' => $ek], 'Go back to the standard wording', 'ac-btn ac-btn--ghost ac-btn--sm',
              'Replace this wording with the standard text? Letters already issued are not changed.'); ?>
        <?php else: ?>
          <p class="ac-note">This is the standard wording, written to common admission-letter practice.</p>
        <?php endif; ?>
      </div>
      <div class="ac-ltr-previewcol">
        <p class="ac-label" id="ltr-pv-h">Preview, with a sample applicant</p>
        <div class="ac-ltr-preview" data-ltr-preview="<?= ac_h($ek) ?>" aria-labelledby="ltr-pv-h" aria-live="polite">
          <?php if (!empty($pv['problems'])): ?>
            <div class="ac-ltr-problems" role="alert"><strong>This wording would be refused:</strong>
              <ul><?php foreach ($pv['problems'] as $pp): ?><li><?= ac_h($pp) ?></li><?php endforeach; ?></ul></div>
          <?php endif; ?>
          <article class="ac-ltr-page">
            <p class="ac-ltr-meta"><span class="ac-mono"><?= ac_h((string) ($pv['ref'] ?? '')) ?></span><span><?= ac_h((string) ($pv['date'] ?? '')) ?></span></p>
            <address class="ac-ltr-to"><?php foreach ((array) ($pv['recipient'] ?? []) as $ln): ?><?= ac_h($ln) ?><br><?php endforeach; ?></address>
            <p><?= ac_h((string) ($pv['salutation'] ?? '')) ?></p>
            <p class="ac-ltr-subject"><?= ac_h((string) ($pv['subject'] ?? '')) ?></p>
            <?php foreach ((array) ($pv['paragraphs'] ?? []) as $pp): ?><p><?= ac_h($pp) ?></p><?php endforeach; ?>
            <p><?= ac_h((string) ($pv['closing'] ?? '')) ?></p>
            <p class="ac-ltr-sig"><strong><?= ac_h((string) ($pv['signatory']['name'] ?? '')) ?></strong><br><?= ac_h((string) ($pv['signatory']['line'] ?? '')) ?></p>
          </article>
        </div>
      </div>
    </div>
  </section>

  <?php ac_card_open('Default signatory and when letters go', 'Every kind without its own signatory is signed by this person'); ?>
    <div class="ac-cardbody">
      <?php ac_form('letters_settings', 'letters', [], 'enctype="multipart/form-data" class="ac-stack"'); ?>
        <div class="ac-ltr-sigrow">
          <label class="ac-field"><span class="ac-label">Name</span>
            <input class="ac-input" name="letters_signatory_name" maxlength="120" autocomplete="off" data-ltr-pv="d_name" value="<?= ac_h((string) mam_setting('letters_signatory_name', '')) ?>"></label>
          <label class="ac-field"><span class="ac-label">Position</span>
            <input class="ac-input" name="letters_signatory_position" maxlength="120" autocomplete="off" data-ltr-pv="d_position" value="<?= ac_h((string) mam_setting('letters_signatory_position', '')) ?>"></label>
        </div>
        <div class="ac-ltr-sigrow">
          <label class="ac-field"><span class="ac-label">Signature image (PNG or JPEG, optional)</span>
            <input class="ac-input" type="file" name="signature" accept="image/png,image/jpeg"></label>
          <label class="ac-field"><span class="ac-label">For</span>
            <select class="ac-select" name="signature_for">
              <option value="">The default signatory</option>
              <?php foreach (MAM_LETTER_KINDS as $k => $l): ?><option value="<?= ac_h($k) ?>"><?= ac_h($l) ?> letters’ own signatory</option><?php endforeach; ?>
            </select></label>
        </div>
        <label class="ac-tickrow"><input type="checkbox" name="signature_clear" value="1"> <span>Stop printing the stored signature for the one chosen under “For”</span></label>
        <fieldset class="ac-plainset ac-stack">
          <legend class="ac-label">The place-confirmed letter is issued</legend>
          <label class="ac-tickrow"><input type="radio" name="letters_confirm_on" value="payment"<?= ($d['confirm_on'] ?? 'payment') === 'payment' ? ' checked' : '' ?>>
            <span>When the acceptance deposit is paid — online, or recorded at the office and checked by a second person (standard)</span></label>
          <label class="ac-tickrow"><input type="radio" name="letters_confirm_on" value="acceptance"<?= ($d['confirm_on'] ?? '') === 'acceptance' ? ' checked' : '' ?>>
            <span>When the family accepts the offer</span></label>
        </fieldset>
        <div class="ac-cfg-row is-switch">
          <div class="ac-cfg-text"><label class="ac-label" for="ltr-sch">Send a letter with a scholarship award</label>
            <p class="ac-hint">On by default: an award is a formal offer, and the family keeps the letter.</p></div>
          <span class="ac-toggle">
            <input type="hidden" name="letters_scholarship_awards" value="0">
            <input type="checkbox" role="switch" id="ltr-sch" name="letters_scholarship_awards" value="1"<?= !empty($d['scholarship']) ? ' checked' : '' ?>>
            <label class="ac-switch" for="ltr-sch" aria-hidden="true"></label>
          </span>
        </div>
        <div class="ac-row"><button type="submit" class="ac-btn ac-btn--primary">Save</button></div>
      <?php ac_form_end(); ?>
    </div>
  <?php ac_card_close('Issued letters keep the signatory, signature and wording they were issued with.'); ?>
<?php endif; ?>
