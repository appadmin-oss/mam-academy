<?php
/**
 * /recital — the Recital Hall's public face, on the 2026-11 site shell.
 *   /recital              what is coming up and what has been played
 *   /recital/{slug}       one programme: the running order with clock times
 *   /recital/{slug}.ics   the evening as a calendar entry (no child is named in it)
 *
 * Rendered SERVER-SIDE, deliberately: a programme is a document. It must read
 * with JavaScript off, print from a phone in a foyer, and unfurl with the
 * recital's own name when a parent forwards the link.
 *
 * What it says about a child is decided in api/modules/community/lib/recital.php
 * (mam_recital_public_name: the full name only with media consent, otherwise
 * the first name alone — NSPCC guidance). Recordings are never here for a
 * visitor; a signed-in member sees the listen-back gallery the lib allows.
 *
 * A recital that was PUBLISHED and then cancelled stays up and says so: the
 * families already hold the link, and a vanished page reads as a broken site,
 * not as a cancellation. (It used to 404.)
 *
 * The shell defines MAM_HTML_RESPONSE (never MAM_RESPONSE_SENT), so bootstrap's
 * JSON envelope stays out of the page and mam_fail() still exits.
 */
declare(strict_types=1);
require __DIR__ . '/partials/site/shell.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$recital = null; $prog = null; $viewer = null; $gallery = [];
if ($slug !== '') {
    $row = mam_recital_by_slug($slug);
    if ($row && mam_recital_is_public($row)) {
        $recital = $row;
        $prog = mam_recital_programme_full((int) $row['id']);
    }
}

/* ── The calendar entry ────────────────────────────────────────────────────
   RFC 5545. A stable UID and a rising SEQUENCE, so a calendar that already holds
   the evening UPDATES it when the time changes or it is cancelled, rather than
   adding a second one. Times in UTC; no child's name anywhere in it. */
if ($recital && !empty($_GET['ics'])) {
    $start = mam_session_ts((string) ($recital['starts_at'] ?? ''));
    if ($start === null) { http_response_code(404); echo 'No date has been set for this recital yet.'; exit; }
    $end = $start + max(30, (int) ($prog['total_min'] ?? 0)) * 60;
    $esc = static fn(string $s) => str_replace(["\\", ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $s);
    $fold = static function (string $line): string {
        $out = '';
        while (strlen($line) > 74) {
            $cut = 74;
            while ($cut > 1 && (ord($line[$cut]) & 0xC0) === 0x80) $cut--;   // never split a UTF-8 character
            $out .= substr($line, 0, $cut) . "\r\n ";
            $line = substr($line, $cut);
        }
        return $out . $line . "\r\n";
    };
    $url = 'https://academy.mamcentre.org/recital/' . $recital['slug'];
    $seq = max(0, (int) strtotime((string) $recital['updated_at']) - (int) strtotime((string) $recital['created_at']));
    $desc = trim(($recital['status'] === 'cancelled' ? 'CANCELLED. ' . ($recital['cancelled_reason'] ?? '') . ' ' : '')
        . 'The programme: ' . $url);
    $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//MAM Academy//Recital Hall//EN', 'METHOD:PUBLISH', 'CALSCALE:GREGORIAN',
        'BEGIN:VEVENT',
        'UID:recital-' . (int) $recital['id'] . '@academy.mamcentre.org',
        'SEQUENCE:' . $seq,
        'DTSTAMP:' . gmdate('Ymd\THis\Z'),
        'DTSTART:' . gmdate('Ymd\THis\Z', $start),
        'DTEND:' . gmdate('Ymd\THis\Z', $end),
        'SUMMARY:' . $esc((string) $recital['title'] . ' — MAM Academy'),
        'DESCRIPTION:' . $esc($desc),
        'URL:' . $url,
        'STATUS:' . ($recital['status'] === 'cancelled' ? 'CANCELLED' : 'CONFIRMED')];
    if (!empty($recital['venue'])) $lines[] = 'LOCATION:' . $esc((string) $recital['venue']);
    $lines[] = 'END:VEVENT';
    $lines[] = 'END:VCALENDAR';
    header_remove('Content-Type');
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9-]/', '', (string) $recital['slug']) . '.ics"');
    header('Cache-Control: no-cache');
    echo implode('', array_map($fold, $lines));
    exit;
}

/* ── The printed programme (A5 PDF) ──────────────────────────────────────
   Published programmes only; the lib applies the same naming rule as this page. */
if ($recital && ($_GET['print'] ?? '') === 'pdf') {
    try { $pdf = mam_recital_programme_pdf((int) $recital['id']); }
    catch (Throwable $e) { http_response_code(404); echo 'The programme has not been published yet.'; exit; }
    header_remove('Content-Type');
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . preg_replace('/[^a-z0-9-]/', '', (string) $recital['slug']) . '-programme.pdf"');
    header('Cache-Control: no-cache');
    echo $pdf;
    exit;
}

if ($slug !== '' && !$recital) http_response_code(404);
if ($recital && (string) $recital['status'] === 'completed') {
    // A signed-in member of the academy may hear the evening, where the lib allows.
    $viewer  = function_exists('mam_session_user') ? mam_session_user() : null;
    $gallery = $viewer ? mam_recital_gallery((int) $recital['id']) : [];
}

$day  = static function ($wall, string $f = 'l j F Y'): ?string {
    if (!$wall) return null;
    $t = strtotime((string) $wall);           // a Lagos wall time, printed as written
    return $t === false ? null : date($f, $t);
};
$e = 'site_h';

/* ── Structured data ───────────────────────────────────────────────────────
   Valid schema.org MusicEvent. Google does not show rich results for events
   whose performers and audience are minors, so this is for calendars and
   share sheets, not a promise of a search card. No performer is named. */
$jsonld = '';
if ($recital && !empty($recital['starts_at'])) {
    $ld = ['@context' => 'https://schema.org', '@type' => 'MusicEvent',
        'name' => (string) $recital['title'],
        'startDate' => mam_recital_iso((string) $recital['starts_at']),
        'eventStatus' => 'https://schema.org/' . ($recital['status'] === 'cancelled' ? 'EventCancelled' : 'EventScheduled'),
        'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
        'isAccessibleForFree' => true,
        'organizer' => ['@type' => 'Organization', 'name' => 'MAM Academy', 'url' => 'https://academy.mamcentre.org'],
        'url' => 'https://academy.mamcentre.org/recital/' . $recital['slug']];
    $st = mam_session_ts((string) $recital['starts_at']);
    if ($st !== null && (int) ($prog['total_min'] ?? 0) > 0) {
        $ld['endDate'] = mam_recital_iso(mam_session_wall($st + (int) $prog['total_min'] * 60));
    }
    if (!empty($recital['description'])) $ld['description'] = (string) $recital['description'];
    if (!empty($recital['venue'])) {
        $ld['location'] = ['@type' => 'Place', 'name' => (string) $recital['venue'],
            'address' => ['@type' => 'PostalAddress', 'streetAddress' => (string) $recital['venue'], 'addressLocality' => 'Lagos', 'addressCountry' => 'NG']];
    }
    $jsonld = '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>';
}

$facts = [];
if ($recital) {
    if ($d = $day($recital['starts_at'])) $facts[] = $d;
    if ($t = $day($recital['starts_at'], 'H:i')) $facts[] = 'Begins ' . $t;
    if ($t = $day($recital['doors_open_at'], 'H:i')) $facts[] = 'Doors ' . $t;
    if (!empty($recital['venue'])) $facts[] = (string) $recital['venue'];
}

site_head([
    'title' => $recital ? $recital['title'] . ' — MAM Academy' : ($slug !== '' ? 'Programme not found — MAM Academy' : 'Recitals — MAM Academy'),
    'description' => $recital
        ? trim(implode(' · ', $facts) . ($recital['status'] === 'cancelled' ? ' · Cancelled' : ' · ' . (int) ($prog['performer_count'] ?? 0) . ' performers'))
        : 'Student recitals at MAM Academy, Lagos: programmes, running orders and how to be a good audience.',
    'path' => $recital ? '/recital/' . $recital['slug'] : '/recital',
    'jsonld' => $jsonld,
]);
site_header('inner', '/recital');
?>
<style>
  .rc-wrap { max-width: 1200px; margin: 0 auto; padding: 0 clamp(20px, 4vw, 40px) clamp(48px, 6vw, 88px); box-sizing: border-box; }
  .rc-measure { max-width: 760px; }
  .rc-facts { display: flex; flex-wrap: wrap; gap: 8px 24px; margin: 0 0 24px; padding: 0; list-style: none; font-size: 17px; color: #3E342B; }
  .rc-facts li:first-child { color: #211A13; font-weight: 600; }
  .rc-state { border: 1px solid #E6DED2; border-radius: 12px; padding: 16px 20px; margin: 0 0 32px; background: #FCF8F3; font-size: 17px; line-height: 1.6; color: #3E342B; }
  .rc-state.is-off { border-color: #B0361C; }
  .rc-state strong { color: #211A13; }
  .rc-state.is-off strong { color: #B0361C; }
  .rc-list { list-style: none; margin: 0; padding: 0; border-top: 1px solid #211A13; }
  .rc-item { display: grid; grid-template-columns: 40px 1fr auto; gap: 4px 16px; padding: 16px 0; border-bottom: 1px solid #E6DED2; align-items: baseline; break-inside: avoid; }
  .rc-num { font-family: 'Cormorant Garamond', Georgia, serif; font-size: 24px; color: #8A5208; text-align: right; font-variant-numeric: tabular-nums; }
  .rc-work { font-family: 'Cormorant Garamond', Georgia, serif; font-size: 24px; font-weight: 600; line-height: 1.25; margin: 0; }
  .rc-mvt { display: block; font-style: italic; font-weight: 400; font-size: 18px; color: #574B40; }
  .rc-composer { font-size: 15px; color: #574B40; margin: 4px 0 0; }
  .rc-who { grid-column: 2; font-size: 16px; font-weight: 600; color: #8A5208; margin: 4px 0 0; }
  .rc-who span { font-weight: 400; color: #574B40; }
  .rc-at { font-size: 15px; color: #3E342B; font-variant-numeric: tabular-nums; text-align: right; white-space: nowrap; }
  .rc-at small { display: block; font-size: 13px; color: #574B40; }
  .rc-sec { list-style: none; font-size: 13px; letter-spacing: .2em; text-transform: uppercase; color: #8A5208; font-weight: 600; padding: 28px 0 8px; border-bottom: 1px solid #E6DED2; }
  .rc-interval { list-style: none; text-align: center; padding: 20px 0; border-bottom: 1px solid #E6DED2; font-size: 15px; color: #574B40; break-inside: avoid; }
  .rc-interval strong { display: block; font-size: 13px; letter-spacing: .2em; text-transform: uppercase; color: #211A13; }
  .rc-sum { display: flex; flex-wrap: wrap; gap: 8px 24px; margin: 16px 0 0; font-size: 15px; color: #574B40; }
  .rc-actions { display: flex; flex-wrap: wrap; gap: 12px; margin: 32px 0 0; }
  .rc-btn { display: inline-flex; align-items: center; min-height: 44px; padding: 0 20px; border: 1px solid #211A13; border-radius: 999px; color: #211A13; text-decoration: none; font-size: 15px; font-weight: 600; }
  .rc-btn:focus-visible { outline: 2px solid #8A5208; outline-offset: 2px; }
  .rc-card { display: block; border-top: 1px solid #E6DED2; padding: 24px 0; text-decoration: none; color: inherit; }
  .rc-card h3 { margin: 0; font-family: 'Cormorant Garamond', Georgia, serif; font-weight: 500; font-size: 30px; line-height: 1.15; }
  .rc-card p { margin: 6px 0 0; font-size: 16px; color: #574B40; }
  .rc-tag { display: inline-block; font-size: 12px; letter-spacing: .16em; text-transform: uppercase; font-weight: 600; color: #8A5208; margin-bottom: 8px; }
  .rc-tag.is-off { color: #B0361C; }
  .rc-rec { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 24px; padding: 16px 0; border-bottom: 1px solid #E6DED2; }
  .rc-rec p { margin: 0; flex: 1 1 240px; font-size: 16px; color: #3E342B; }
  .rc-rec audio { max-width: 100%; }
  @media (max-width: 560px) { .rc-item { grid-template-columns: 32px 1fr; } .rc-at { grid-column: 2; text-align: left; } .rc-at small { display: inline; margin-left: 8px; } }
  @media print {
    header, footer, .rc-actions, .rc-rec, .rc-gallery, .skip, nav[aria-label="Breadcrumb"] { display: none !important; }
    body { background: #FFFFFF; }
    .rc-item, .rc-interval { break-inside: avoid; }
    .rc-sec { break-after: avoid; }
  }
</style>
<main id="main">
<?php if ($slug !== '' && !$recital): ?>
  <?php site_doc_open('Recitals', 'That programme is not available', 'It may not have been published yet. <a href="/recital" class="ul" style="color: #8A5208">See every recital</a>.'); ?>
<?php elseif ($recital):
  $st = (string) $recital['status'];
  $items = $prog['items'] ?? [];
  site_doc_open('Recitals', (string) $recital['title'], $recital['subtitle'] ? site_h((string) $recital['subtitle']) : 'A recital by the students of MAM Academy.'); ?>
  <div class="rc-wrap">
    <div class="rc-measure">
      <?php if ($facts): ?><ul class="rc-facts" aria-label="When and where"><?php foreach ($facts as $f): ?><li><?= $e($f) ?></li><?php endforeach; ?></ul><?php endif; ?>
      <?php if ($st === 'cancelled'): ?>
        <p class="rc-state is-off" role="status"><strong>This recital has been cancelled.</strong> <?= $e((string) ($recital['cancelled_reason'] ?? '')) ?></p>
      <?php elseif ($st === 'completed'): ?>
        <p class="rc-state"><strong>Performed<?= ($dd = $day($recital['starts_at'], 'j F Y')) ? ' on ' . $e($dd) : '' ?>.</strong> Thank you to every performer, accompanist and family who came.</p>
      <?php endif; ?>
      <?php if (!empty($recital['description'])): ?><p style="margin: 0 0 32px; font-size: 19px; line-height: 1.7; color: #3E342B"><?= $e((string) $recital['description']) ?></p><?php endif; ?>
    </div>

    <?php if ($st !== 'cancelled'): ?>
    <section aria-labelledby="rc-prog-h">
      <h2 id="rc-prog-h" style="margin: 0 0 16px; font-family: 'Cormorant Garamond', Georgia, serif; font-weight: 500; font-size: 40px; line-height: 1.1">The programme</h2>
      <?php if (!$items): ?>
        <p style="font-size: 17px; color: #574B40">The running order has not been published yet.</p>
      <?php else:
        $multi = count(array_unique(array_column(array_filter($items, fn($x) => empty($x['interval'])), 'section'))) > 1;
        $words = ['opening' => 'Opening', 'main' => 'Programme', 'finale' => 'Finale'];
        $last = null; ?>
        <ol class="rc-list">
          <?php foreach ($items as $it):
            if (!empty($it['interval'])): $last = 'interval'; ?>
              <li class="rc-interval"><strong>Interval</strong><?= (int) $it['duration_min'] ?> minutes<?= $it['at'] ? ' · ' . $e((string) $it['at']) : '' ?></li>
            <?php continue; endif;
            if ($multi && $it['section'] !== $last): ?><li class="rc-sec" aria-hidden="true"><?= $e($words[$it['section']] ?? (string) $it['section']) ?></li><?php endif;
            $last = $it['section'];
            $p = mam_recital_public_item($it); ?>
            <li class="rc-item">
              <span class="rc-num" aria-hidden="true"><?= (int) $p['position'] ?></span>
              <div>
                <p class="rc-work"><?= $e($p['title']) ?><?php if ($p['movement']): ?><span class="rc-mvt"><?= $e((string) $p['movement']) ?></span><?php endif; ?></p>
                <?php if ($p['composer'] || $p['arranger']): ?><p class="rc-composer"><?= $e((string) ($p['composer'] ?? '')) ?><?php if ($p['arranger']): ?><?= $p['composer'] ? ' · ' : '' ?>arr. <?= $e((string) $p['arranger']) ?><?php endif; ?></p><?php endif; ?>
              </div>
              <span class="rc-at"><?= $p['at'] ? $e((string) $p['at']) : '' ?><small><?= (int) $p['duration_min'] ?> min</small></span>
              <p class="rc-who"><?= $e($p['performer']) ?><?php if ($p['instrument'] || $p['accompanist']): ?> <span>— <?= $e(implode(', ', array_filter([(string) $p['instrument'], $p['accompanist'] ? 'with ' . $p['accompanist'] : '']))) ?></span><?php endif; ?></p>
            </li>
          <?php endforeach; ?>
        </ol>
        <p class="rc-sum">
          <span><?= (int) $prog['performer_count'] ?> performer<?= (int) $prog['performer_count'] === 1 ? '' : 's' ?></span>
          <span>About <?= (int) $prog['total_min'] ?> minutes</span>
          <?php if ($prog['ends_at']): ?><span>Ends about <?= $e((string) $prog['ends_at']) ?></span><?php endif; ?>
        </p>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($st === 'completed' && $gallery): ?>
      <section class="rc-gallery" aria-labelledby="rc-listen-h" style="margin-top: 56px">
        <h2 id="rc-listen-h" style="margin: 0 0 8px; font-family: 'Cormorant Garamond', Georgia, serif; font-weight: 500; font-size: 40px; line-height: 1.1">Listen back</h2>
        <p style="margin: 0 0 16px; font-size: 16px; color: #574B40">Recordings from the night, shared with the academy by families who agreed. Please keep them within MAM.</p>
        <?php foreach ($gallery as $g): ?>
          <div class="rc-rec">
            <p><strong><?= $e($g['title']) ?></strong><?= $g['composer'] ? ' · ' . $e((string) $g['composer']) : '' ?><br><span style="color: #8A5208"><?= $e($g['performer']) ?></span></p>
            <audio controls preload="none" src="<?= $e($g['audio_url']) ?>" aria-label="<?= $e($g['title'] . ' — ' . $g['performer']) ?>"></audio>
          </div>
        <?php endforeach; ?>
      </section>
    <?php elseif ($st === 'completed' && !$viewer): ?>
      <p class="rc-gallery" style="margin: 40px 0 0; font-size: 16px; color: #574B40">Recordings from this recital are shared with the MAM community only. <a class="ul" style="color: #8A5208" href="/portal/login?next=<?= $e(rawurlencode('/recital/' . $recital['slug'])) ?>">Sign in</a> to listen.</p>
    <?php endif; ?>

    <?php if ($st === 'programmed'): ?>
    <section aria-labelledby="rc-hall-h" class="rc-measure" style="margin-top: 56px">
      <h2 id="rc-hall-h" style="margin: 0 0 16px; font-family: 'Cormorant Garamond', Georgia, serif; font-weight: 500; font-size: 34px; line-height: 1.1">In the hall</h2>
      <ul style="margin: 0; padding-left: 20px; display: flex; flex-direction: column; gap: 8px; font-size: 17px; line-height: 1.7; color: #3E342B">
        <li>Please silence phones, and come in or go out only between pieces.</li>
        <li>Photograph and film your own child only, without flash, and please do not post pictures in which other children can be seen. Some families have asked that their child is not photographed at all.</li>
        <li>Every performer has worked hard to stand up there. Please stay to the end and applaud everyone.</li>
        <li>Performers: arrive at least fifteen minutes before the doors open, and sit with your teacher in running order.</li>
      </ul>
    </section>
    <?php endif; ?>

    <?php if (!empty($recital['programme_note'])): ?>
      <section aria-labelledby="rc-note-h" class="rc-measure" style="margin-top: 40px">
        <h2 id="rc-note-h" style="margin: 0 0 12px; font-family: 'Cormorant Garamond', Georgia, serif; font-weight: 500; font-size: 34px; line-height: 1.1">Getting there and access</h2>
        <p style="margin: 0; white-space: pre-line; font-size: 17px; line-height: 1.7; color: #3E342B"><?= $e((string) $recital['programme_note']) ?></p>
      </section>
    <?php endif; ?>

    <?php $seatInfo = $st === 'programmed' && function_exists('mam_recital_seats') ? mam_recital_seats((int) $recital['id']) : null;
      if ($seatInfo && $seatInfo['full']): ?>
      <p class="rc-measure" style="margin: 32px 0 0; font-size: 17px; color: #3E342B"><strong>The hall is full.</strong> Performers' families have reserved their seats; we are sorry we cannot take more.</p>
    <?php elseif ($seatInfo && $seatInfo['per_performer'] !== null): ?>
      <p class="rc-measure" style="margin: 32px 0 0; font-size: 17px; color: #3E342B">Seats are limited: each performer's family may reserve <?= (int) $seatInfo['per_performer'] ?> in the guardian portal.</p>
    <?php endif; ?>

    <div class="rc-actions">
      <?php if ($st === 'programmed' && !empty($recital['starts_at'])): ?><a class="rc-btn" href="/recital/<?= $e((string) $recital['slug']) ?>.ics">Add to calendar</a><?php endif; ?>
      <?php if (in_array($st, ['programmed', 'completed'], true)): ?><a class="rc-btn" href="/recital/<?= $e((string) $recital['slug']) ?>?print=pdf">Printed programme</a><?php endif; ?>
      <a class="rc-btn" href="/recital">All recitals</a>
    </div>
    <p style="margin: 24px 0 0; font-size: 14px; color: #574B40" class="rc-measure">This page is the large-print programme: it is real text and grows with your browser's text size. If you need anything else to come, <a class="ul" style="color: #8A5208" href="/contact">tell us</a>.</p>
  </div>
<?php else:
  $all = mam_recital_public_list(40);
  $now = mam_recital_now();
  $soon = array_values(array_filter($all, fn($r) => $r['status'] === 'programmed' || ($r['status'] === 'cancelled' && (string) $r['starts_at'] >= $now)));
  $past = array_values(array_filter($all, fn($r) => !in_array($r, $soon, true)));
  site_doc_open('Recitals', 'Recitals', 'Every term ends with students on stage. Here is what is coming up, and what has been played.'); ?>
  <div class="rc-wrap">
    <?php foreach (['Coming up' => array_reverse($soon), 'Performed' => $past] as $head => $rows): if (!$rows && $head === 'Performed') continue; ?>
      <section aria-labelledby="rc-<?= $head === 'Performed' ? 'past' : 'soon' ?>-h" class="rc-measure" style="margin-bottom: 40px">
        <h2 id="rc-<?= $head === 'Performed' ? 'past' : 'soon' ?>-h" style="margin: 0 0 8px; font-family: 'Cormorant Garamond', Georgia, serif; font-weight: 500; font-size: 34px; line-height: 1.1"><?= $e($head) ?></h2>
        <?php if (!$rows): ?><p style="margin: 0; font-size: 17px; color: #574B40">Nothing announced yet. Programmes appear here once the running order is set.</p><?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <a class="rc-card" href="/recital/<?= $e((string) $r['slug']) ?>">
            <?php if ($r['status'] === 'cancelled'): ?><span class="rc-tag is-off">Cancelled</span><?php elseif ($r['status'] === 'programmed'): ?><span class="rc-tag">Programme</span><?php endif; ?>
            <h3><?= $e((string) $r['title']) ?></h3>
            <p><?= $e(implode(' · ', array_filter([$day($r['starts_at']), $day($r['starts_at'], 'H:i'), (string) ($r['venue'] ?? '')]))) ?: 'Date to be confirmed' ?></p>
          </a>
        <?php endforeach; ?>
      </section>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
</main>
<?php site_footer([]);
