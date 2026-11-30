<?php
/**
 * The admission letter on the letterhead — the ONE HTML renderer
 * (admission-letters.php, schema v118).
 *
 * Used by the family's hosted letter (/letter/{ref}?k=…) and the console's
 * preview. It draws the letter's FROZEN content (the register row), never the
 * application as it is now, so what a family reads is what was issued. The
 * layout is A4 in points and mirrors letter-pdf.php's MAM_LETTER_GEO, so the
 * page printed at A4 and the PDF place every line alike. No style attributes:
 * classes only, styled by assets/css/letter.css.
 */
declare(strict_types=1);

/** The letter as an <article>, A4. $o: 'stamp' — a word shown across a letter that is no longer in force. */
function mam_letter_html(array $l, array $o = []): string {
    $e = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $c = mam_letter_content($l);
    $u = mam_letter_urls($l);
    $sig = (array) ($c['signatory'] ?? []);
    $sigPath = mam_letter_signature_path($sig['signature'] ?? null);
    $qr = mam_qr_svg(mam_qr_matrix($u['verify']), 'lt-qr', 'QR code: the verify address of this letter', 0);
    $h = '<article class="lt-page" aria-label="' . $e(($c['kind_label'] ?? 'Admission letter') . ' ' . $l['ref']) . '">';
    $h .= '<div class="lt-bar lt-bar--top" aria-hidden="true"><span class="lt-bar-navy"></span><span class="lt-bar-orange"></span></div>';
    $h .= '<header class="lt-head">'
        . '<img class="lt-logo" src="/assets/img/letters/letterhead-logo.jpg" alt="" width="83" height="83">'
        . '<p class="lt-name">' . $e(MAM_ACADEMY_NAME) . '</p>'
        . '<p class="lt-motto">Mystery · Art · Music</p>'
        . '<p class="lt-contact"><a class="lt-email" href="mailto:' . $e(MAM_LETTER_CONTACT['email']) . '">' . $e(MAM_LETTER_CONTACT['email']) . '</a>'
        . '<span class="lt-phone">' . $e(MAM_LETTER_CONTACT['phone']) . '</span>'
        . '<a class="lt-web" href="https://' . $e(MAM_LETTER_CONTACT['web']) . '">' . $e(MAM_LETTER_CONTACT['web']) . '</a></p>'
        . '</header><hr class="lt-rule lt-rule--top">';
    $h .= '<dl class="lt-meta"><div class="lt-meta-ref"><dt>Our ref</dt><dd>' . $e($l['ref']) . '</dd></div>'
        . '<div class="lt-meta-date"><dt>Date</dt><dd>' . $e($c['date'] ?? '') . '</dd></div></dl>';
    $h .= '<div class="lt-body"><address class="lt-to">';
    foreach (array_values((array) ($c['recipient'] ?? [])) as $i => $line) $h .= '<span class="lt-to-line' . ($i === 0 ? ' lt-to-name' : '') . '">' . $e($line) . '</span>';
    $h .= '</address>';
    $h .= '<p class="lt-dear">' . $e($c['salutation'] ?? '') . '</p>';
    $h .= '<h1 class="lt-subject">' . $e($c['subject'] ?? '') . '</h1>';
    foreach ((array) ($c['paragraphs'] ?? []) as $para) $h .= '<p class="lt-p">' . $e($para) . '</p>';
    $h .= '<p class="lt-yours">' . $e($c['closing'] ?? MAM_LETTER_CLOSING) . '</p>';
    $h .= '<div class="lt-sign">' . ($sigPath ? '<img class="lt-sign-img" src="data:image/jpeg;base64,' . base64_encode((string) file_get_contents($sigPath)) . '" alt="Signature">' : '') . '</div>';
    $h .= '<p class="lt-signatory">' . $e($sig['name'] ?? '') . '</p>';
    $h .= '<p class="lt-position">' . $e($sig['line'] ?? MAM_ACADEMY_NAME) . '</p>';
    $h .= '</div>';
    $h .= '<div class="lt-verify">' . $qr . '<p class="lt-verify-label">Verify this letter</p>'
        . '<p class="lt-verify-how">Scan the code, or open the address below. It shows whether this letter is valid.</p>'
        . '<p class="lt-verify-url"><a href="' . $e($u['verify']) . '">' . $e($u['verify_print']) . '</a></p></div>';
    $h .= '<footer class="lt-foot"><hr class="lt-rule lt-rule--foot">'
        . '<p class="lt-office"><strong>Office</strong> · ' . $e(MAM_LETTER_OFFICE_LINES[0]) . '<br>' . $e(MAM_LETTER_OFFICE_LINES[1]) . '</p>'
        . '<p class="lt-offer">Instruments · Voice · Theory<br>Onsite in Lagos and online</p></footer>';
    if (!empty($o['stamp'])) $h .= '<p class="lt-stamp" aria-hidden="true">' . $e($o['stamp']) . '</p>';
    $h .= '<div class="lt-bar lt-bar--foot" aria-hidden="true"><span class="lt-bar-orange"></span><span class="lt-bar-navy"></span></div>';
    return $h . '</article>';
}
