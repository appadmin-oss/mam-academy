<?php
/**
 * Curriculum › Lesson plans: plans waiting for review before their class, and
 * logs waiting to be signed off after it (academics/lib/lesson-plans.php).
 * The reviewer is never the plan's author — the form is not drawn for them,
 * and the server refuses it anyway (own_plan).
 */
declare(strict_types=1);
/** @var array $d */
$lpRows = (array) ($d['lesson_plans'] ?? []);
$lpMe = (int) ((mam_current_user() ?? [])['id'] ?? 0);
$lpCover = ['yes' => 'covered', 'part' => 'partly', 'no' => 'not yet'];
?>
<div id="lesson-plans">
<?php ac_card_open('Lesson plans and logs', count($lpRows) . ' waiting'); ?>
  <?php if (!$lpRows): ?>
    <?php ac_empty('Nothing waiting', 'Plans teachers send for review, and the logs they write after a class, arrive here.'); ?>
  <?php else: ?>
  <div class="ac-tablewrap" tabindex="0" role="region" aria-label="Lesson plans and logs waiting">
    <table class="ac-table">
      <thead><tr><th>Class</th><th>What</th><th>Content</th><th>Decide</th></tr></thead>
      <tbody>
      <?php foreach ($lpRows as $r): $plan = $r['kind'] === 'plan'; $c = (array) $r['plan']; ?>
        <tr>
          <td><div class="ac-strong"><?= ac_h((string) $r['class']) ?></div>
            <div class="ac-sub"><?= ac_h(mam_console_date((string) $r['at'], 'D j M · H:i')) ?><?= $r['room'] !== '' ? ' · ' . ac_h((string) $r['room']) : '' ?></div>
            <div class="ac-sub"><?= $r['week'] ? 'Week ' . (int) $r['week'] . ' · ' : '' ?><?= ac_h((string) $r['topic']) ?></div>
            <div class="ac-sub"><?= ac_h((string) $r['teacher']) ?></div></td>
          <td><?= ac_pill($plan ? 'Plan to review' : 'Log to sign off', 'warn') ?></td>
          <td>
            <?php if ($plan): ?>
              <div class="ac-sub"><strong>Objectives</strong></div>
              <ol class="ac-list"><?php foreach ((array) $c['objectives'] as $o): ?><li><?= ac_h((string) $o) ?></li><?php endforeach; ?></ol>
              <div class="ac-sub"><strong>Flow</strong> <?= ac_h(implode(' · ', array_map(static fn ($a) => (int) $a[0] . ' min ' . $a[1], (array) $c['activities']))) ?></div>
              <?php if ($c['homework'] !== ''): ?><div class="ac-sub"><strong>Task</strong> <?= ac_h((string) $c['homework']) ?></div><?php endif; ?>
              <?php if ($c['support'] !== ''): ?><div class="ac-sub"><strong>Support</strong> <?= ac_h((string) $c['support']) ?></div><?php endif; ?>
            <?php else: ?>
              <ul class="ac-list"><?php foreach ((array) $c['objectives'] as $i => $o): ?>
                <li><?= ac_h((string) $o) ?> — <?= ac_h($lpCover[(string) (($r['coverage'] ?? [])[$i] ?? '')] ?? 'not logged') ?></li>
              <?php endforeach; ?></ul>
              <div class="ac-sub"><strong>Private note</strong> <?= ac_h((string) $r['private_note']) ?></div>
              <?php if ($r['family_held'] !== null): ?>
                <div class="ac-mt"><?= ac_pill('Family note held: ' . (string) $r['family_held'], 'bad') ?>
                  <div class="ac-sub">Signing off sends it to the class's families. Read it in the plan's history first.</div></div>
              <?php elseif ($r['family_note'] !== ''): ?>
                <div class="ac-sub"><strong>Sent to families</strong> <?= ac_h((string) $r['family_note']) ?></div>
              <?php endif; ?>
            <?php endif; ?>
          </td>
          <td>
            <?php if ((int) $r['author_id'] === $lpMe): ?>
              <span class="ac-sub">Your own <?= $plan ? 'plan' : 'log' ?>: somebody else decides.</span>
            <?php elseif ($plan): ?>
              <?php ac_form('lesson_plan_decide', 'curriculum', ['id' => (string) (int) $r['id'], 'decision' => 'approve']); ?>
                <button type="submit" class="ac-btn ac-btn--sm ac-btn--primary">Approve</button>
              <?php ac_form_end(); ?>
              <?php ac_form('lesson_plan_decide', 'curriculum', ['id' => (string) (int) $r['id'], 'decision' => 'changes']); ?>
                <div class="ac-inline ac-mt">
                  <label class="ac-field ac-w-md"><span class="ac-label">What to change (the teacher reads this)</span>
                    <input class="ac-input" name="note" maxlength="500" required minlength="3"></label>
                  <button type="submit" class="ac-btn ac-btn--sm">Ask for changes</button>
                </div>
              <?php ac_form_end(); ?>
            <?php else: ?>
              <?php ac_form('lesson_plan_signoff', 'curriculum', ['id' => (string) (int) $r['id'], 'decision' => 'sign']); ?>
                <button type="submit" class="ac-btn ac-btn--sm ac-btn--primary">Sign off</button>
              <?php ac_form_end(); ?>
              <?php ac_form('lesson_plan_signoff', 'curriculum', ['id' => (string) (int) $r['id'], 'decision' => 'more']); ?>
                <div class="ac-inline ac-mt">
                  <label class="ac-field ac-w-md"><span class="ac-label">What’s missing (the teacher reads this)</span>
                    <input class="ac-input" name="note" maxlength="500" required minlength="3"></label>
                  <button type="submit" class="ac-btn ac-btn--sm">Ask for more</button>
                </div>
              <?php ac_form_end(); ?>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
<?php ac_card_close('Plans are reviewed before the class; logs are signed off after it. Every decision is kept in the plan’s history with who made it.'); ?>
</div>
