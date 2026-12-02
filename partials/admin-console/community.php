<?php
/**
 * Community — the moderation desk for every space (api/modules/community/lib/spaces.php, v121):
 * what is held for a decision, what has been reported, and the academy-wide
 * spaces. Teachers decide their own classes' items in the portal; this screen
 * shows them too, so nothing waits unseen, but it is the ONLY place an academy
 * space's items are decided (an instructor there is a member, not a moderator).
 */
declare(strict_types=1);
/** @var array $d */
$c = $d['counts'] ?? [];
$reasons = ['unkind' => 'Unkind or bullying', 'unsafe' => 'Makes them feel unsafe', 'private_info' => 'Shares private details', 'spam' => 'Spam or off topic', 'other' => 'Something else'];
?>
<?php ac_head('Community',
    'Class and academy spaces · everything said there is seen by staff · no private messages, ever'); ?>

<?php ac_kpis([
    ['label' => 'Held for a decision', 'value' => (string) (int) ($c['held'] ?? 0), 'tone' => (int) ($c['held'] ?? 0) > 0 ? 'bad' : '', 'note' => 'posts and comments'],
    ['label' => 'Reported', 'value' => (string) (int) ($c['reports'] ?? 0), 'tone' => (int) ($c['reports'] ?? 0) > 0 ? 'bad' : '', 'note' => 'open reports'],
    ['label' => 'Open spaces', 'value' => (string) (int) ($c['spaces'] ?? 0), 'note' => 'class, private and academy'],
    ['label' => 'Posts, 7 days', 'value' => (string) (int) ($c['posts_7d'] ?? 0), 'note' => 'across every space'],
]); ?>

<?php ac_card_open('Held for a decision', count($d['held'] ?? []) . '', '<span class="ac-cardmeta">Words that might hurt or move a child off the platform, and videos waiting to be checked</span>'); ?>
  <div class="ac-tablewrap">
    <table class="ac-table">
      <thead><tr><th>Who</th><th>Where</th><th>What</th><th>Why it is held</th><th class="ac-num">Decide</th></tr></thead>
      <tbody>
        <?php if (!($d['held'] ?? [])): ?>
          <?php ac_table_empty(5, 'Nothing is held.'); ?>
        <?php else: foreach ($d['held'] as $h): ?>
          <tr>
            <td><?= ac_h((string) ($h['author'] ?? 'Somebody')) ?><div class="ac-sub"><?= ac_h(mam_console_date((string) $h['created_at'], 'j M, H:i')) ?></div></td>
            <td><?= ac_h((string) $h['space_title']) ?><div class="ac-sub"><?= (string) $h['type'] === 'comment' ? 'a comment' : 'a post' ?></div></td>
            <td><?= ac_h(mb_strimwidth((string) ($h['body'] ?? ''), 0, 160, '…')) ?>
              <?php if (!empty($h['media_id'])): ?><div><a class="ac-subi" href="/api/media/object?id=<?= (int) $h['media_id'] ?>" target="_blank" rel="noopener">Open the file</a></div><?php endif; ?></td>
            <td><?= (string) $h['hold_reason'] === 'review' ? ac_pill('A video or photo to check') : ac_pill((string) ($h['hold_reason'] ?? 'Held'), 'bad') ?></td>
            <td class="ac-num"><div class="ac-inline">
              <?php ac_action_btn('space_moderate', 'community', ['type' => (string) $h['type'], 'id' => (int) $h['id'], 'decision' => 'approve'], 'Let it through', 'ac-btn ac-btn--sm ac-btn--primary'); ?>
              <?php ac_form('space_moderate', 'community', ['type' => (string) $h['type'], 'id' => (int) $h['id'], 'decision' => 'remove'], 'class="ac-row"'); ?>
                <label class="ac-sr" for="cmn<?= ac_h($h['type'] . $h['id']) ?>">Why it is coming down</label>
                <input class="ac-input" id="cmn<?= ac_h($h['type'] . $h['id']) ?>" name="note" placeholder="Why (the author is told)" maxlength="200">
                <button type="submit" class="ac-btn ac-btn--sm">Take it down</button>
              <?php ac_form_end(); ?>
            </div></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
<?php ac_card_close('Anything held for words about harm also opened a safeguarding concern; the officer decides those on Safeguarding, and approving one here is refused until they have.'); ?>

<?php ac_card_open('Reported', count($d['reports'] ?? []) . '', '<span class="ac-cardmeta">"Makes me feel unsafe" hides the item at once; three reports from different people hide it too</span>'); ?>
  <div class="ac-tablewrap">
    <table class="ac-table">
      <thead><tr><th>Reason</th><th>Where</th><th>What was reported</th><th>Reported by</th><th class="ac-num">Decide</th></tr></thead>
      <tbody>
        <?php if (!($d['reports'] ?? [])): ?>
          <?php ac_table_empty(5, 'Nothing is reported.'); ?>
        <?php else: foreach ($d['reports'] as $r):
          $type = !empty($r['comment_id']) ? 'comment' : 'post';
          $id = (int) ($r['comment_id'] ?: $r['post_id']); ?>
          <tr>
            <td><?= ac_pill($reasons[(string) $r['reason']] ?? (string) $r['reason'], (string) $r['reason'] === 'unsafe' ? 'bad' : '') ?></td>
            <td><?= ac_h((string) $r['space_title']) ?><div class="ac-sub"><?= $type === 'comment' ? 'a comment' : 'a post' ?> · <?= ac_h((string) $r['item_status']) ?></div></td>
            <td><?= ac_h(mb_strimwidth((string) ($r['body'] ?? ''), 0, 160, '…')) ?>
              <?php if (!empty($r['note'])): ?><div class="ac-sub">They said: <?= ac_h(mb_strimwidth((string) $r['note'], 0, 200, '…')) ?></div><?php endif; ?></td>
            <td><?= ac_h((string) ($r['reporter'] ?? '')) ?><div class="ac-sub"><?= ac_h(mam_console_date((string) $r['created_at'], 'j M, H:i')) ?></div></td>
            <td class="ac-num"><div class="ac-inline">
              <?php ac_action_btn('space_moderate', 'community', ['type' => $type, 'id' => $id, 'decision' => 'approve'], 'Keep it up'); ?>
              <?php ac_action_btn('space_moderate', 'community', ['type' => $type, 'id' => $id, 'decision' => 'remove'], 'Take it down', 'ac-btn ac-btn--sm', 'Take this down? The author is told.'); ?>
            </div></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
<?php ac_card_close('Only staff see who reported something. Keeping it up closes every open report on it.'); ?>

<?php ac_card_open('Academy spaces', count($d['academy'] ?? []) . '', '<span class="ac-cardmeta">Every student and instructor is in these · admins moderate them</span>'); ?>
  <div class="ac-tablewrap">
    <table class="ac-table">
      <thead><tr><th>Space</th><th>Who starts threads</th><th class="ac-num">Posts</th><th>Last post</th><th>Status</th><th class="ac-num"></th></tr></thead>
      <tbody>
        <?php if (!($d['academy'] ?? [])): ?>
          <?php ac_table_empty(6, 'No academy spaces yet. Open the starter set below, or one of your own.'); ?>
        <?php else: foreach ($d['academy'] as $a): ?>
          <tr>
            <td><span class="ac-strong"><?= ac_h((string) $a['title']) ?></span><?php if (!empty($a['about'])): ?><div class="ac-sub"><?= ac_h(mb_strimwidth((string) $a['about'], 0, 120, '…')) ?></div><?php endif; ?></td>
            <td><?= (string) $a['who_posts'] === 'staff' ? 'Staff (everybody replies)' : 'Everybody' ?></td>
            <td class="ac-num"><?= (int) $a['posts'] ?></td>
            <td><?= $a['last_post'] ? ac_h(mam_console_date((string) $a['last_post'], 'j M')) : '—' ?></td>
            <td><?= ac_status((string) $a['status']) ?></td>
            <td class="ac-num"><?php ac_action_btn('space_archive', 'community', ['id' => (int) $a['id'], 'status' => (string) $a['status'] === 'archived' ? 'open' : 'archived'],
                (string) $a['status'] === 'archived' ? 'Reopen' : 'Archive'); ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <div class="ac-cardbody">
    <?php if ((int) ($d['starters_missing'] ?? 0) > 0): ?>
      <?php ac_form('space_starters', 'community', [], 'class="ac-row"'); ?>
        <button type="submit" class="ac-btn ac-btn--primary">Open the starter spaces</button>
        <span class="ac-sub">A notice board (staff post, everybody replies), a practice room, and show and tell — with videos checked first.</span>
      <?php ac_form_end(); ?>
    <?php endif; ?>
    <details class="ac-mt"><summary class="ac-strong">Open an academy space</summary>
      <?php ac_form('space_academy_create', 'community'); ?>
        <div class="ac-grid ac-grid--2 ac-mt">
          <label class="ac-field"><span class="ac-label">Name</span><input class="ac-input" name="title" maxlength="160" required></label>
          <label class="ac-field"><span class="ac-label">Who starts threads</span><select class="ac-select" name="who_posts">
            <option value="everyone">Everybody</option><option value="staff">Staff only (everybody may reply)</option></select></label>
        </div>
        <label class="ac-field ac-mt"><span class="ac-label">What it is for</span><input class="ac-input" name="about" maxlength="1000"></label>
        <div class="ac-row ac-mt"><button type="submit" class="ac-btn">Open it</button></div>
      <?php ac_form_end(); ?>
    </details>
  </div>
<?php ac_card_close('A student\'s video or photo is checked before everybody sees it; a minor whose family has not agreed to class media is shown to staff only. Nobody\'s contact details appear anywhere in a space.'); ?>
