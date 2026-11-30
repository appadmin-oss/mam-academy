<?php
/**
 * /letter — an admission letter (admission-letters.php, schema v118).
 *
 *   /letter/{MAM-ADM-YYYY-NNNN}?k=<token>      the family's hosted letter, A4, with Download PDF
 *   /letter/{MAM-ADM-YYYY-NNNN}.pdf?k=<token>  the PDF (counted as a download)
 *   /letter/verify?ref=…&c=…                   the public check printed on every letter
 *
 * (.htaccess rewrites these to letter.php?ref=…[&pdf=1] and letter.php?verify=1.)
 *
 * The token is an HMAC bound to the letter, under mam_app_key(); without it
 * the page says only that the link does not open a letter — the same answer
 * for an unknown reference and a wrong token. A view is counted only when the
 * request carries a browser's navigation signal and the viewer is not the
 * office (mam_letter_browser_signal): a mail scanner following the link counts
 * nothing. The verify page shows valid / replaced / withdrawn, the reference,
 * the date, the learner's first name and initial and the programme — nothing else.
 */
declare(strict_types=1);

require_once __DIR__ . '/api/lib/bootstrap.php';
require_once __DIR__ . '/partials/admission-letter.php';
if (!defined('MAM_HTML_RESPONSE')) define('MAM_HTML_RESPONSE', true);
header_remove('Content-Type');
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');

$lh = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$office = false;
try { $me = mam_current_user(); $office = $me && mam_user_has_role($me, 'admin'); } catch (Throwable $e) { $office = false; }

/** A small page around a message (no letter). */
$plain = static function (string $title, string $html, int $code = 200) use ($lh): void {
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><title>' . $lh($title) . ' · MAM Academy</title>'
        . '<link rel="stylesheet" href="/assets/css/letter.css"></head><body><main class="lt-check">' . $html . '</main></body></html>';
};

/* ── The public check ────────────────────────────────────────────────────── */
if (!empty($_GET['verify'])) {
    $v = mam_letter_verify((string) ($_GET['ref'] ?? ''), (string) ($_GET['c'] ?? ''));
    if (!$v) {
        $plain('Check a letter', '<h1>Check a letter</h1><div class="lt-check-card"><p class="lt-check-state is-unknown">We could not verify this letter</p>'
            . '<p>The reference and code do not match a letter MAM Academy issued. Check them against the foot of the letter, or ask the office: academy@mamcentre.org, +234 704 444 6517.</p></div>');
        exit;
    }
    $words = ['valid' => 'Valid: MAM Academy issued this letter', 'superseded' => 'Replaced: a newer letter was issued in its place', 'revoked' => 'Withdrawn by MAM Academy'][$v['state']];
    $plain('Check a letter', '<h1>Check a letter</h1><div class="lt-check-card"><p class="lt-check-state is-' . $lh($v['state']) . '">' . $lh($words) . '</p><dl>'
        . '<dt>Reference</dt><dd>' . $lh($v['ref']) . '</dd><dt>Letter</dt><dd>' . $lh($v['kind']) . '</dd><dt>Date</dt><dd>' . $lh($v['date']) . '</dd>'
        . '<dt>Learner</dt><dd>' . $lh($v['learner']) . '</dd><dt>Programme</dt><dd>' . $lh($v['programme']) . '</dd></dl></div>'
        . '<p>This page shows only whether the letter is genuine. For anything else, contact the office: academy@mamcentre.org.</p>');
    exit;
}

/* ── The letter itself ───────────────────────────────────────────────────── */
$ref = mam_letter_ref_from_slug((string) ($_GET['ref'] ?? ''));
$l = $ref ? mam_letter_by_ref($ref) : null;
$k = (string) ($_GET['k'] ?? '');
if (!$l || !mam_letter_token_ok($l, $k)) {
    $plain('Letter', '<h1>Letter not found</h1><div class="lt-check-card"><p>This link does not open a letter. It may have been mistyped, or replaced by a newer one — the newest is always on your status page.</p>'
        . '<p><a href="/status">Go to the status page</a></p></div>', 404);
    exit;
}
$state = mam_letter_status($l);
if (!empty($_GET['pdf'])) {
    if (!empty($l['revoked_at'])) { $plain('Letter withdrawn', '<h1>Letter withdrawn</h1><div class="lt-check-card"><p>MAM Academy withdrew this letter. Contact the office: academy@mamcentre.org.</p></div>', 410); exit; }
    try { $bytes = mam_letter_pdf($l); }
    catch (Throwable $e) { mam_log('error', 'admission_letter_pdf_failed', ['letter' => (int) $l['id'], 'err' => $e->getMessage()]); $plain('Letter', '<h1>The PDF could not be made</h1><div class="lt-check-card"><p>Please try again in a moment, or print the letter from the page instead.</p></div>', 500); exit; }
    mam_letter_record_download($l, $_SERVER, $office);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . mam_letter_slug((string) $l['ref']) . '.pdf"');
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
    exit;
}
mam_letter_record_view($l, $_SERVER, $office);
header('Content-Type: text/html; charset=utf-8');
$c = mam_letter_content($l);
$u = mam_letter_urls($l);
$revoked = !empty($l['revoked_at']);
$replaced = !$revoked && !empty($l['superseded_at']);
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $lh($l['ref']) ?> · MAM Academy</title>
<link rel="stylesheet" href="/assets/css/letter.css">
</head>
<body>
<main class="lt-desk">
  <div class="lt-tools">
    <p class="lt-tools-title"><?= $lh($c['kind_label'] ?? 'Your admission letter') ?> · <?= $lh($l['ref']) ?></p>
    <?php if (!$revoked): ?>
      <div class="lt-tools-acts">
        <a class="lt-btn" href="<?= $lh($u['pdf_path']) ?>">Download PDF</a>
      </div>
    <?php endif; ?>
  </div>
  <?php if ($revoked): ?>
    <p class="lt-note is-bad" role="status">MAM Academy withdrew this letter on <?= $lh(mam_adm_date_words((string) $l['revoked_at'])) ?>. It is no longer valid. If you have a question, contact the office: academy@mamcentre.org.</p>
  <?php else: ?>
    <?php if ($replaced): ?>
      <p class="lt-note" role="status">A newer letter replaced this one on <?= $lh(mam_adm_date_words((string) $l['superseded_at'])) ?>. The newest is on your status page.</p>
    <?php endif; ?>
    <div class="lt-scroll"><?= mam_letter_html($l, $replaced ? ['stamp' => 'Replaced'] : []) ?></div>
  <?php endif; ?>
</main>
</body>
</html>
