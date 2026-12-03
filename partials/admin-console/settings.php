<?php
/** Settings & vocabulary — words, features and fields, changed here rather than in a deploy. */
declare(strict_types=1);
/** @var array $d */
$t = $d['tenant'] ?? [];
?>
<?php ac_head('Settings & vocabulary',
    'Words, features and fields · changed here, not in a deploy'); ?>

<?php
  $cfg = $d['config'] ?? [];
  $nCfg = array_sum(array_map('count', $cfg));
  $changed = 0;
  foreach ($cfg as $fs) foreach ($fs as $f) if ($f['value'] !== $f['default']) $changed++;
?>
<?php
  /* A manager can reach this screen (search, an old link) but cannot save it:
     `save_settings` needs the super-only `settings` capability, and the form
     used to look editable and fail on Save (UX quick win 15). Read-only here,
     said in words; admin/index.php's capability table still enforces it. */
  $cfgUser = $adminUser ?? ($GLOBALS['adminUser'] ?? null);
  $canEditSettings = !$cfgUser || mam_admin_can($cfgUser, 'settings');
  if (!$canEditSettings) {
      ac_banner('warn', 'fa-lock', 'You can read these settings but not change them. Changing settings needs a super admin — ask one to make the change.');
  }
?>
<?php
  /* Settings is a home and a page per section (2026-12, the console review):
     one 92-field form meant scrolling past prices to find a check-in window, and
     a save that wrote every key at once. Each section's form names itself
     (`_section`) and its save touches only that section's keys. */
  $sec = (string) ($d['section'] ?? '');
  $slugOf = static fn(string $g) => mam_settings_group_slug($g);
  $byslug = [];
  foreach ($cfg as $group => $fields) $byslug[$slugOf($group)] = [$group, $fields];
?>
<?php if ($sec !== '' && isset($byslug[$sec])): [$group, $fields] = $byslug[$sec];
  $gChanged = count(array_filter($fields, fn($f) => $f['value'] !== $f['default'])); ?>
<p><a class="ac-btn ac-btn--sm ac-btn--ghost" href="<?= ac_h(ac_url('settings')) ?>">← All settings</a></p>
<?php ac_card_open($group, count($fields) . ' ' . (count($fields) === 1 ? 'setting' : 'settings') . ($gChanged ? ' · ' . $gChanged . ' changed from the default' : '')); ?>
  <div class="ac-cardbody">
  <?php ac_form('save_settings', 'settings', ['_section' => $sec], 'class="ac-cfg" id="settings-form"'); ?>
  <fieldset class="ac-plainset"<?= $canEditSettings ? '' : ' disabled' ?>>
        <div class="ac-cfg-fields ac-cfg-fields--page">
          <?php foreach ($fields as $f):
            $k = $f['key']; $val = $f['value']; $isChanged = $val !== $f['default'];
            $id = 'cfg-' . $k;
            $date = (bool) preg_match('/YYYY-MM-DD/', $f['label']);
            // A currency sign goes before the number; every other unit after it.
            $pre = in_array($f['suffix'], ['$', '₦', '£', '€'], true) ? $f['suffix'] : '';
            $post = $pre === '' ? $f['suffix'] : '';
            $hint = trim($f['hint'] . ($isChanged ? ($f['hint'] !== '' ? ' · ' : '') . 'Default: ' . ($f['default'] === '' ? '(blank)' : $f['default']) : '')); ?>
            <?php if ($f['kind'] === 'bool'): ?>
            <?php /* An on/off setting is a row with its switch on the right. The hidden 0 comes
                     FIRST so an unticked switch still posts a value (PHP keeps the last of two
                     same-named fields): the handler resets a key it is not sent to its default. */ ?>
            <div class="ac-cfg-row is-switch">
              <div class="ac-cfg-text">
                <label class="ac-label" for="<?= ac_h($id) ?>"><?= ac_h($f['title']) ?></label>
                <?php if ($hint !== ''): ?><p class="ac-hint" id="<?= ac_h($id) ?>-hint"><?= ac_h($hint) ?></p><?php endif; ?>
              </div>
              <span class="ac-toggle">
                <input type="hidden" name="<?= ac_h($k) ?>" value="0">
                <input type="checkbox" role="switch" id="<?= ac_h($id) ?>" name="<?= ac_h($k) ?>" value="1"<?= $val === '1' ? ' checked' : '' ?><?= $hint !== '' ? ' aria-describedby="' . ac_h($id) . '-hint"' : '' ?>>
                <label class="ac-switch" for="<?= ac_h($id) ?>" aria-hidden="true"></label>
              </span>
            </div>
            <?php continue; endif; ?>
            <div class="ac-cfg-row">
              <label class="ac-label" for="<?= ac_h($id) ?>"><?= ac_h($f['title']) ?></label>
              <?php if ($f['kind'] === 'enum'): ?>
                <select class="ac-select ac-w-fit" id="<?= ac_h($id) ?>" name="<?= ac_h($k) ?>">
                  <?php foreach ($f['options'] as $o): ?>
                    <option value="<?= ac_h($o) ?>"<?= $val === $o ? ' selected' : '' ?>><?= ac_h(ucfirst(str_replace('_', ' ', $o))) ?></option>
                  <?php endforeach; ?>
                </select>
              <?php elseif ($f['kind'] === 'number'): ?>
                <span class="ac-affix">
                  <?php if ($pre !== ''): ?><span class="ac-affix-unit" aria-hidden="true"><?= ac_h($pre) ?></span><?php endif; ?>
                  <input class="ac-input ac-w-num" id="<?= ac_h($id) ?>" type="number" step="any" min="0" name="<?= ac_h($k) ?>" value="<?= ac_h($val) ?>" required<?= $f['suffix'] !== '' ? ' aria-describedby="' . ac_h($id) . '-unit"' : '' ?>>
                  <?php if ($post !== ''): ?><span class="ac-affix-unit" aria-hidden="true"><?= ac_h($post) ?></span><?php endif; ?>
                  <?php if ($f['suffix'] !== ''): ?><span class="ac-sr" id="<?= ac_h($id) ?>-unit">in <?= ac_h($f['suffix']) ?></span><?php endif; ?>
                </span>
              <?php elseif ($f['size'] === 'long'): ?>
                <textarea class="ac-textarea ac-w-long" id="<?= ac_h($id) ?>" name="<?= ac_h($k) ?>" rows="3" maxlength="300"><?= ac_h($val) ?></textarea>
              <?php else: ?>
                <input class="ac-input <?= $f['size'] === 'short' || $date ? 'ac-w-short' : 'ac-w-text' ?>" id="<?= ac_h($id) ?>" type="<?= $date ? 'date' : 'text' ?>" maxlength="300" name="<?= ac_h($k) ?>" value="<?= ac_h($val) ?>">
              <?php endif; ?>
              <?php if ($hint !== ''): ?><p class="ac-hint"><?= ac_h($hint) ?></p><?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
  </fieldset>
    <?php if ($canEditSettings): ?>
    <div class="ac-row ac-mt">
      <button type="submit" class="ac-btn ac-btn--primary">Save <?= ac_h($group) ?></button>
      <span class="ac-hint">Only this section is saved.</span>
    </div>
    <?php endif; ?>
  <?php ac_form_end(); ?>
  </div>
<?php ac_card_close('A blank number goes back to its default, never to zero, so a cleared price cannot make a programme free.'); ?>
<?php else:
  // The home: every section, grouped by what it is about.
  $placed = []; $areas = [];
  foreach (MAM_SETTINGS_AREAS as $area => $groups) foreach ($groups as $g) if (isset($cfg[$g])) { $areas[$area][] = $g; $placed[$g] = true; }
  foreach (array_keys($cfg) as $g) if (!isset($placed[$g])) $areas['Other'][] = $g; ?>
<?php ac_card_open('Configuration', $nCfg . ' settings in ' . count($cfg) . ' sections · ' . $changed . ' changed from the default'); ?>
  <div class="ac-cardbody">
    <div class="ac-cols ac-cols--2">
    <?php foreach ($areas as $area => $groups): ?>
      <section aria-label="<?= ac_h($area) ?>">
        <h2 class="ac-label"><?= ac_h($area) ?></h2>
        <ul class="ac-list ac-setlist">
          <?php foreach ($groups as $g): $fs = $cfg[$g]; $gc = count(array_filter($fs, fn($f) => $f['value'] !== $f['default'])); ?>
            <li><a href="<?= ac_h(ac_url('settings', ['section' => $slugOf($g)])) ?>"><?= ac_h($g) ?></a>
              <span class="ac-sub"><?= count($fs) ?> <?= count($fs) === 1 ? 'setting' : 'settings' ?><?= $gc ? ' · ' . $gc . ' changed' : '' ?></span></li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endforeach; ?>
    </div>
  </div>
<?php ac_card_close('Each section saves on its own. Admissions policy, letters and video analysis have their own blocks below or on their own screens.'); ?>
<?php endif; ?>

<?php if ($sec === ''): /* the other blocks belong to the home, not to a section page */ ?>

<?php /* The admissions policy (admission-policy.php — the owner's answers of
         2026-11-30, "industry standard, configurable"). Its own form: validated
         whole, each change audited; the generic form above does not carry these
         keys (MAM_SETTINGS_OWN_BLOCK). Defaults live in mam_settings_schema(). */
  $ap = $d['adm_policy'] ?? null;
  if ($ap): $af = $ap['fields']; $val = static fn(string $k) => (string) ($af[$k]['value'] ?? '');
    $note = static fn(string $k) => (string) ($af[$k]['note'] ?? '');
    $dflt = static fn(string $k) => 'Default: ' . ($af[$k]['default'] ?? '') . (in_array($af[$k]['suffix'], ['', '$'], true) ? '' : ($af[$k]['suffix'] === '%' ? '%' : ' ' . $af[$k]['suffix']));
    $holders = (array) ($ap['holders'] ?? []); ?>
<section class="ac-card" id="adm-policy" aria-labelledby="adm-policy-h">
  <div class="ac-cardhead"><h2 class="ac-cardtitle" id="adm-policy-h">Admissions policy</h2>
    <span class="ac-cardmeta">Offers, the acceptance deposit and releasing decisions</span></div>
  <div class="ac-cardbody">
  <?php ac_form('adm_policy_save', 'settings', [], 'class="ac-stack"'); ?>
  <fieldset class="ac-plainset ac-stack"<?= $canEditSettings ? '' : ' disabled' ?>>
    <div class="ac-policy-grid">
      <div class="ac-cfg-row">
        <label class="ac-label" for="ap-days">Days an offer is held</label>
        <span class="ac-affix"><input class="ac-input ac-w-num" id="ap-days" type="number" min="1" max="120" step="1" name="admissions_offer_days" value="<?= ac_h($val('admissions_offer_days')) ?>" required>
          <span class="ac-affix-unit" aria-hidden="true">days</span></span>
        <p class="ac-hint"><?= ac_h($note('admissions_offer_days') . ' ' . $dflt('admissions_offer_days') . '.') ?></p>
      </div>
      <div class="ac-cfg-row">
        <label class="ac-label" for="ap-grace">Days to pay the deposit after the reply-by date</label>
        <span class="ac-affix"><input class="ac-input ac-w-num" id="ap-grace" type="number" min="0" max="60" step="1" name="admissions_deposit_grace_days" value="<?= ac_h($val('admissions_deposit_grace_days')) ?>" required>
          <span class="ac-affix-unit" aria-hidden="true">days</span></span>
        <p class="ac-hint"><?= ac_h($note('admissions_deposit_grace_days') . ' ' . $dflt('admissions_deposit_grace_days') . '.') ?></p>
      </div>
    </div>
    <fieldset class="ac-plainset ac-stack">
      <legend class="ac-label">What accepting an offer needs paid</legend>
      <?php foreach ((array) $ap['modes'] as $mk => $ml): ?>
        <label class="ac-tickrow"><input type="radio" name="admissions_accept_deposit" value="<?= ac_h($mk) ?>"<?= $val('admissions_accept_deposit') === $mk ? ' checked' : '' ?>>
          <span><?= ac_h($ml) ?><?= $mk === (string) ($af['admissions_accept_deposit']['default'] ?? '') ? ' (standard)' : '' ?></span></label>
      <?php endforeach; ?>
      <p class="ac-hint"><?= ac_h($note('admissions_accept_deposit')) ?> With “Nothing”, a yes enrols the learner at once (when nothing else blocks it).</p>
    </fieldset>
    <div class="ac-policy-grid">
      <div class="ac-cfg-row">
        <label class="ac-label" for="ap-inst">Instalments the fee is split into</label>
        <input class="ac-input ac-w-num" id="ap-inst" type="number" min="1" max="12" step="1" name="admissions_deposit_instalments" value="<?= ac_h($val('admissions_deposit_instalments')) ?>" required>
        <p class="ac-hint"><?= ac_h($note('admissions_deposit_instalments') . ' ' . $dflt('admissions_deposit_instalments') . '.') ?></p>
      </div>
      <div class="ac-cfg-row">
        <label class="ac-label" for="ap-pct">Deposit percentage</label>
        <span class="ac-affix"><input class="ac-input ac-w-num" id="ap-pct" type="number" min="1" max="100" step="1" name="admissions_deposit_percent" value="<?= ac_h($val('admissions_deposit_percent')) ?>" required>
          <span class="ac-affix-unit" aria-hidden="true">%</span></span>
        <p class="ac-hint"><?= ac_h($note('admissions_deposit_percent') . ' ' . $dflt('admissions_deposit_percent') . '.') ?></p>
      </div>
      <div class="ac-cfg-row">
        <label class="ac-label" for="ap-fixed">Fixed deposit</label>
        <span class="ac-affix"><span class="ac-affix-unit" aria-hidden="true">$</span>
          <input class="ac-input ac-w-num" id="ap-fixed" type="number" min="0.01" max="100000" step="0.01" name="admissions_deposit_fixed" value="<?= ac_h($val('admissions_deposit_fixed')) ?>" required></span>
        <p class="ac-hint"><?= ac_h($note('admissions_deposit_fixed') . ' Default: $' . ($af['admissions_deposit_fixed']['default'] ?? '') . '.') ?></p>
      </div>
    </div>
    <div class="ac-cfg-row is-switch">
      <div class="ac-cfg-text"><label class="ac-label" for="ap-two">A second admissions person releases a decision</label>
        <p class="ac-hint"><?= ac_h($note('admissions_release_two_person')) ?>
          <?= count($holders) < 2 ? ' Only ' . count($holders) . ' person holds admissions now, so with this on nobody could release a decision they made — the screen says so rather than letting them.' : ' ' . count($holders) . ' people hold admissions.' ?></p></div>
      <span class="ac-toggle">
        <input type="hidden" name="admissions_release_two_person" value="0">
        <input type="checkbox" role="switch" id="ap-two" name="admissions_release_two_person" value="1"<?= $val('admissions_release_two_person') === '1' ? ' checked' : '' ?>>
        <label class="ac-switch" for="ap-two" aria-hidden="true"></label>
      </span>
    </div>
    <fieldset class="ac-plainset ac-stack">
      <legend class="ac-label">An intake’s own reply-by date (optional)</legend>
      <?php if (!$ap['intakes']): ?>
        <p class="ac-note">No session is authored ahead, so every offer is held for the number of days above.</p>
      <?php else: ?>
        <div class="ac-policy-intakes">
          <?php foreach ($ap['intakes'] as $it): ?>
            <label><span><?= ac_h((string) ($it['label'] ?: $it['code'])) ?> <span class="ac-sub">starts <?= ac_h(mam_adm_date_words((string) $it['starts_on'])) ?></span></span>
              <input class="ac-input" type="date" name="reply_by[<?= (int) $it['id'] ?>]" value="<?= ac_h(substr((string) ($it['offer_reply_by'] ?? ''), 0, 10)) ?>"></label>
          <?php endforeach; ?>
        </div>
        <p class="ac-hint">When set and still ahead, every offer for that intake is held until this date instead (Slate’s and Banner’s fixed reply date). Blank: the days above.</p>
      <?php endif; ?>
    </fieldset>
  </fieldset>
  <?php if ($canEditSettings): ?><div class="ac-row"><button type="submit" class="ac-btn ac-btn--primary">Save the admissions policy</button></div><?php endif; ?>
  <?php ac_form_end(); ?>
  </div>
  <div class="ac-cardfoot">A family’s figures are frozen when they are given: an offer keeps its date, and an acceptance keeps its deposit and due date, whatever is saved here later. Every change is recorded in the audit log.</div>
</section>
<?php endif; ?>

<?php if (!empty($d['video_analysis'])):
  $va = $d['video_analysis'];
  $vaReveal = function_exists('mam_va_secret_reveal_take') && $canEditSettings ? mam_va_secret_reveal_take(((int) ($GLOBALS['adminUser']['id'] ?? 0)) ?: null) : null;
  require __DIR__ . '/_video-analysis.php';
endif; ?>

<?php ac_card_open('Sessions', count($d['terms'] ?? []) . ' authored',
    '<span class="ac-cardmeta">Four a year · MAM calls these sessions</span>'); ?>
  <div class="ac-tablewrap">
    <table class="ac-table">
      <thead><tr><th>Session</th><th>Runs</th><th class="ac-num">Weeks</th><th>State</th></tr></thead>
      <tbody>
        <?php if (!($d['terms'] ?? [])): ?>
          <?php ac_table_empty(4, 'No sessions authored. Until one is, dates come from the computed window.'); ?>
        <?php else: foreach ($d['terms'] as $tm): ?>
          <tr>
            <td><div class="ac-strong"><?= ac_h((string) ($tm['label'] ?: $tm['code'])) ?></div>
                <div class="ac-sub"><?= ac_h((string) $tm['year_label']) ?></div></td>
            <td><?= ac_h(mam_console_date((string) $tm['starts_on'], 'j M')) ?> –
                <?= ac_h(mam_console_date((string) $tm['ends_on'], 'j M Y')) ?></td>
            <td class="ac-num"><?= $tm['teaching_weeks'] !== null ? (int) $tm['teaching_weeks'] : '—' ?></td>
            <td><?= ac_status((string) ($tm['status'] ?? 'draft')) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
<?php ac_card_close('Renaming a session changes what every screen and every email calls it, and the prefix on NEW cohort references. Existing references keep the name they were created under, because a family has that on a receipt.'); ?>

<?php ac_card_open('Status vocabulary', count($d['statuses'] ?? []) . ' statuses',
    '<span class="ac-cardmeta">A status with no sentence cannot exist</span>'); ?>
  <div class="ac-tablewrap">
    <table class="ac-table">
      <thead><tr><th>Stored value</th><th>Shown to a family</th><th>What happens next</th><th>Needs an action?</th></tr></thead>
      <tbody>
        <?php foreach ($d['statuses'] ?? [] as $s): ?>
          <tr>
            <td class="ac-mono"><?= ac_h((string) $s['stored']) ?></td>
            <td class="ac-strong"><?= ac_h((string) $s['shown']) ?></td>
            <td class="ac-sub"><?= ac_h((string) $s['next']) ?></td>
            <td><?= !empty($s['action']) ? ac_pill('Yes', 'warn') : ac_pill('No') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php ac_card_close('These sentences ship with the code that produces the statuses, so a new status cannot be added without one — a stored value nobody can explain to a family is what makes a portal unreadable.'); ?>

<div class="ac-cols ac-cols--2">
  <?php ac_card_open('Gates', 'Each is a decision, not a default'); ?>
    <div class="ac-cardbody">
      <div class="ac-defs">
        <?php
          ac_def('Safeguarding gate', ac_pill(ucfirst((string) ($d['vetting_mode'] ?? 'warn')),
              ($d['vetting_mode'] ?? '') === 'enforce' ? 'good' : 'warn')
              . ' <a class="ac-subi" href="' . ac_h(ac_url('vetting')) . '">change</a>');
          ac_def('Retention sweep', ac_pill(ucfirst((string) ($d['retention_mode'] ?? 'report')),
              ($d['retention_mode'] ?? '') === 'enforce' ? 'warn' : '')
              . ' <a class="ac-subi" href="' . ac_h(ac_url('dataprotection')) . '">change</a>');
          ac_def('Automations on', (int) count(array_filter($d['automation_state'] ?? [], fn($s) => (int) ($s['enabled'] ?? 0) === 1))
              . ' of ' . count($d['automations'] ?? [])
              . ' <a class="ac-subi" href="' . ac_h(ac_url('system')) . '">change</a>');
        ?>
      </div>
      <p class="ac-note ac-mt">Both gates ship in their non-destructive mode. The reliable outcome
      of safeguarding theatre is somebody disabling the feature, and a retention job that starts deleting on the first
      run of an install nobody has reviewed is how an academy loses records it needed.</p>
    </div>
  <?php ac_card_close(); ?>

  <?php ac_card_open('This academy'); ?>
    <div class="ac-cardbody">
      <div class="ac-defs">
        <?php
          ac_def('Accounting currency', ac_h((string) ($t['base_currency'] ?? 'USD')) . ' · integer cents');
          ac_def('Reporting currency', ac_h((string) ($t['reporting_currency'] ?? 'NGN')));
          ac_def('Today\'s rate', !empty($t['rate']) ? '1 USD = ₦' . ac_h(number_format((float) $t['rate'], 2)) : 'not warmed');
          ac_def('Timezone', ac_h((string) ($t['timezone'] ?? 'Africa/Lagos')));
        ?>
      </div>
      <p class="ac-note ac-mt">Deadlines are adjudicated in the academy's zone and displayed in the
      reader's, so a diaspora guardian in New York and a Lagos guardian get the same refund.</p>
    </div>
  <?php ac_card_close('The accounting unit never changes with the reader — only the display does.'); ?>
</div>

<?php ac_card_open('Automation rules', count($d['automations'] ?? []) . ' registered'); ?>
  <div class="ac-tablewrap">
    <table class="ac-table">
      <thead><tr><th>Rule</th><th>What it does</th><th>State</th></tr></thead>
      <tbody>
        <?php if (!($d['automations'] ?? [])): ?>
          <?php ac_table_empty(3, 'The registry could not be read.'); ?>
        <?php else: foreach ($d['automations'] as $key => $rule):
          $on = (int) (($d['automation_state'][$key]['enabled'] ?? 0)) === 1; ?>
          <tr>
            <td><div class="ac-strong"><?= ac_h((string) ($rule['action'] ?? $key)) ?></div>
                <div class="ac-sub ac-mono"><?= ac_h((string) $key) ?></div></td>
            <td class="ac-sub"><?= ac_h((string) ($rule['trigger'] ?? '')) ?></td>
            <td><?= $on ? ac_pill('On', 'good') : ac_pill('Off') ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
<?php ac_card_close('Toggle them on <a href="' . ac_h(ac_url('system')) . '">System health</a>, where the telemetry for each rule sits beside its switch.'); ?>
<?php endif; ?>
