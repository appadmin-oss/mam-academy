<?php
/**
 * Settings → Video analysis (learning/lib/video-analysis.php). Its own form
 * (video_analysis_save), validated whole; the generic Settings form does not
 * carry these keys (MAM_SETTINGS_OWN_BLOCK). The worker secret is never sent
 * to the page: only whether it is set, and a newly made one ONCE, to the
 * admin who made it.
 *
 * Expects $va (mam_va_settings_view()), $canEditSettings, $vaReveal (?string).
 */
declare(strict_types=1);

$vv = (array) ($va['values'] ?? []);
$vh = (array) ($va['health'] ?? []);
$on = ($vv['video_analysis_enabled'] ?? '0') === '1';
$hostWords = ['oracle' => 'Oracle Cloud (Always Free ARM VM)', 'google_cloud_run' => 'Google Cloud Run', 'own' => 'A machine the academy owns'];
$trWords = ['off' => 'Off — no transcription', 'local' => 'On the worker (whisper.cpp) — nothing leaves it', 'groq' => 'Groq’s API — only with its agreement on file'];
?>
<section class="ac-card" id="video-analysis" aria-labelledby="va-h">
  <div class="ac-cardhead"><h2 class="ac-cardtitle" id="va-h">Video analysis</h2>
    <span class="ac-cardmeta">Observations for teachers, never a score</span>
    <span class="ac-spacer"></span>
    <?= $on ? ac_pill('On', 'good') : ac_pill('Off', '') ?></div>
  <div class="ac-cardbody">
    <p class="ac-note">A worker outside this host listens to a performance and writes a few observations for the teacher —
      pitch drift, tempo steadiness, timing against the beat, dynamics. It never gives a mark, band or grade. A recording is
      analysed only when the student’s media consent is a recorded yes, and a child’s recording goes to the worker’s host only
      when that host’s data-processing agreement is on file (Governance → Data protection).</p>

    <?php if ($vaReveal): ?>
      <div class="ac-banner ac-banner--warn" role="alert">
        <p class="ac-strong">The new worker secret — copy it now. It is not shown again.</p>
        <p class="ac-mono ac-sub"><?= ac_h($vaReveal) ?></p>
        <p class="ac-hint">Put it in the worker’s <span class="ac-mono">/etc/mam-video-worker.env</span> as
          <span class="ac-mono">MAM_WORKER_SECRET</span> and restart it.</p>
      </div>
    <?php endif; ?>

    <dl class="ac-contacts ac-mt">
      <div><dt>Worker secret</dt><dd><?= !empty($va['has_secret']) ? 'Set' : 'Not set — analysis cannot be switched on' ?></dd></div>
      <div><dt>Worker</dt><dd><?php
        $alive = array_values(array_filter((array) ($vh['workers'] ?? []), static fn($w) => !empty($w['alive'])));
        echo $alive ? ac_h(count($alive) . ' up · last heard ' . (int) round($alive[0]['age_s'] / 60) . ' min ago · ' . $alive[0]['worker_id'] . ' ' . $alive[0]['version'])
                    : (($vh['workers'] ?? []) ? 'Not heard from in the last ten minutes' : 'Never heard from'); ?></dd></div>
      <div><dt>Queue</dt><dd><?php $q = (array) ($vh['queue'] ?? []);
        echo ac_h(($q['queued'] ?? 0) . ' waiting · ' . ($q['claimed'] ?? 0) . ' in progress · ' . ($q['done'] ?? 0) . ' done · ' . ($q['failed'] ?? 0) . ' failed · ' . ($q['skipped'] ?? 0) . ' skipped'); ?></dd></div>
      <div><dt>Storage bucket</dt><dd><?= !empty($va['bucket']) ? 'Set (System health → File storage)' : 'Not set — recordings are fetched from this host through a signed ten-minute link' ?></dd></div>
      <div><dt>Agreements on file</dt><dd><?php
        $hp = $va['host_processor'] ?? null;
        echo ac_h(($hp === null ? 'Worker host: the academy’s own machine' : 'Worker host: ' . (!empty($va['host_dpa']) ? 'yes' : 'NO — a child’s recording will not be sent'))
          . ' · Bucket: ' . (!empty($va['r2_dpa']) ? 'yes' : 'no') . ' · Groq: ' . (!empty($va['groq_dpa']) ? 'yes' : 'no')); ?></dd></div>
    </dl>

    <?php ac_form('video_analysis_save', 'settings', [], 'class="ac-stack ac-mt"'); ?>
    <fieldset class="ac-plainset ac-stack"<?= $canEditSettings ? '' : ' disabled' ?>>
      <div class="ac-cfg-row is-switch">
        <div class="ac-cfg-text"><label class="ac-label" for="va-on">Analyse performance recordings</label>
          <p class="ac-hint">Off by default. Needs the worker secret.</p></div>
        <span class="ac-toggle">
          <input type="hidden" name="video_analysis_enabled" value="0">
          <input type="checkbox" role="switch" id="va-on" name="video_analysis_enabled" value="1"<?= $on ? ' checked' : '' ?>>
          <label class="ac-switch" for="va-on" aria-hidden="true"></label>
        </span>
      </div>
      <fieldset class="ac-plainset ac-stack">
        <legend class="ac-label">Where the worker runs</legend>
        <?php foreach ($hostWords as $k => $w): ?>
          <label class="ac-tickrow"><input type="radio" name="video_analysis_worker_host" value="<?= ac_h($k) ?>"<?= ($vv['video_analysis_worker_host'] ?? 'oracle') === $k ? ' checked' : '' ?>><span><?= ac_h($w) ?></span></label>
        <?php endforeach; ?>
      </fieldset>
      <fieldset class="ac-plainset ac-stack">
        <legend class="ac-label">Speech transcription (used only to screen teach-backs for safeguarding; never stored)</legend>
        <?php foreach ($trWords as $k => $w): ?>
          <label class="ac-tickrow"><input type="radio" name="video_analysis_transcribe" value="<?= ac_h($k) ?>"<?= ($vv['video_analysis_transcribe'] ?? 'local') === $k ? ' checked' : '' ?>><span><?= ac_h($w) ?></span></label>
        <?php endforeach; ?>
      </fieldset>
      <div class="ac-policy-grid">
        <?php foreach (['video_analysis_max_minutes' => ['Longest recording analysed', 'minutes', 1, 60],
                        'video_analysis_max_mb' => ['Largest recording analysed', 'MB', 5, 2000],
                        'video_analysis_job_timeout_min' => ['How long a worker may hold a job', 'minutes', 5, 120],
                        'video_analysis_max_attempts' => ['Attempts before a job fails', '', 1, 10]] as $k => [$label, $unit, $lo, $hi]): ?>
          <div class="ac-cfg-row">
            <label class="ac-label" for="va-<?= ac_h($k) ?>"><?= ac_h($label) ?></label>
            <span class="ac-affix"><input class="ac-input ac-w-num" id="va-<?= ac_h($k) ?>" type="number" min="<?= $lo ?>" max="<?= $hi ?>" step="1" name="<?= ac_h($k) ?>" value="<?= ac_h($vv[$k] ?? '') ?>" required>
              <?php if ($unit !== ''): ?><span class="ac-affix-unit" aria-hidden="true"><?= ac_h($unit) ?></span><?php endif; ?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="ac-cfg-row is-switch">
        <div class="ac-cfg-text"><label class="ac-label" for="va-stu">Show the observations to the student and their guardian</label>
          <p class="ac-hint">Off by default: they are written for the teacher, who decides what to pass on.</p></div>
        <span class="ac-toggle">
          <input type="hidden" name="video_analysis_show_student" value="0">
          <input type="checkbox" role="switch" id="va-stu" name="video_analysis_show_student" value="1"<?= ($vv['video_analysis_show_student'] ?? '0') === '1' ? ' checked' : '' ?>>
          <label class="ac-switch" for="va-stu" aria-hidden="true"></label>
        </span>
      </div>
    </fieldset>
    <?php if ($canEditSettings): ?><div class="ac-row"><button type="submit" class="ac-btn ac-btn--primary">Save video analysis</button></div><?php endif; ?>
    <?php ac_form_end(); ?>

    <?php if ($canEditSettings): ?>
      <?php ac_form('video_analysis_secret', 'settings', [], 'class="ac-row ac-mt"'); ?>
        <button type="submit" class="ac-btn"><?= !empty($va['has_secret']) ? 'Make a new worker secret' : 'Make the worker secret' ?></button>
        <span class="ac-hint"><?= !empty($va['has_secret']) ? 'The old one stops working at once; the worker needs the new one.' : 'Shown once, to copy into the worker.' ?></span>
      <?php ac_form_end(); ?>
    <?php endif; ?>
  </div>
  <div class="ac-cardfoot">Setup: docs/video-analysis.md. Every change here is recorded in the audit log.</div>
</section>
