<?php
/**
 * The admission letter as a PDF (2026-11-30 — schema v118).
 * ─────────────────────────────────────────────────────────────
 * Shared hosting has no headless browser, so the PDF is drawn here with FPDF
 * 1.86 (api/vendor/fpdf — its licence permits use, copying, modification and
 * redistribution; license.txt beside it). The letterhead is drawn, not pasted:
 * the navy and orange bars and the hairlines are vector rectangles, the logo is
 * the repo's own mark (assets/img/letters/letterhead-logo.jpg, cut from
 * mam-academy-logo.svg) with its corners rounded by vector masks, and the text
 * is set in the site's own fonts, embedded (Inter Regular and SemiBold,
 * Cormorant Garamond Bold — OFL, subset to Windows-1252), so it is selectable
 * and reads as the hosted page does.
 *
 * Every measurement below is in points on an A4 page, taken from the owner's
 * letterhead (docs/design/letterhead/Letterhead-A4.pdf); assets/css/letter.css
 * uses the same numbers, in pt, so the hosted letter printed at A4 and this PDF
 * put each line in the same place.
 *
 *   mam_letter_pdf(array $letter): string   the PDF bytes
 */
declare(strict_types=1);

/** The letterhead's geometry and colours, in points (A4, 595.28 × 841.89). One source for the PDF. */
const MAM_LETTER_GEO = [
    'margin' => 48.0, 'right' => 547.3, 'bar' => 6.0, 'bar_split_top' => 0.75, 'bar_split_bottom' => 0.25,
    'logo_x' => 48.0, 'logo_y' => 36.0, 'logo' => 62.5, 'logo_r' => 10.0,
    'title_x' => 126.0, 'title_base' => 69.5, 'title_size' => 27.7,
    'tag_base' => 86.75, 'tag_size' => 7.5, 'tag_track' => 2.08,
    'contact_size' => 8.5, 'contact_base' => [54.5, 70.25, 86.0],
    'rule_top' => 120.25,
    'label_base' => 156.5, 'label_size' => 7.5, 'label_track' => 0.64, 'value_base' => 173.0, 'value_size' => 9.45,
    'recipient_base' => 211.25, 'recipient_step' => 16.25,
    'body_size' => 10.1, 'line' => 16.5, 'para_gap' => 11.3,
    'dear_after' => 38.25, 'subject_after' => 40.75, 'subject_size' => 15.75, 'para_after' => 38.75,
    'yours_after' => 44.1, 'name_after' => 59.25, 'pos_after' => 18.0, 'pos_size' => 9.2,
    'verify_top' => 716.0, 'qr' => 50.0,
    'rule_bottom' => 781.0, 'foot_size' => 7.1, 'foot_base' => [800.0, 811.25],
];

const MAM_LETTER_RGB = [
    'navy' => [27, 36, 48], 'orange' => [226, 101, 15], 'orange_text' => [179, 71, 8],
    'ink' => [27, 36, 48], 'ink2' => [59, 68, 83], 'grey' => [102, 112, 126], 'rule' => [227, 230, 234], 'red' => [176, 32, 60],
];

/** The footer's office address, broken where the letterhead breaks it (the PDF and the hosted page both print these two lines). */
const MAM_LETTER_OFFICE_LINES = ['CACENTRE-Egbeda, 2 Abolude Oremeji Street, Off Akowonjo Road, Bakery Bus', 'Stop, Egbeda, Alimosho, Lagos, Nigeria'];
const MAM_LETTER_CONTACT = ['email' => 'academy@mamcentre.org', 'phone' => '+234 704 444 6517', 'web' => 'academy.mamcentre.org'];

/** Split a paragraph into lines that fit a width, in the current font. */
function mam_letter_pdf_wrap($pdf, string $text, float $width): array {
    $lines = []; $cur = '';
    foreach (preg_split('/\s+/', trim($text)) as $w) {
        $try = $cur === '' ? $w : $cur . ' ' . $w;
        if ($cur !== '' && $pdf->GetStringWidth($try) > $width) { $lines[] = $cur; $cur = $w; }
        else $cur = $try;
    }
    if ($cur !== '') $lines[] = $cur;
    return $lines;
}

/** The PDF bytes of a letter, from its frozen content. */
function mam_letter_pdf(array $l): string {
    if (!class_exists('FPDF', false)) require_once dirname(__DIR__, 3) . '/vendor/fpdf/fpdf.php';
    $g = MAM_LETTER_GEO;
    $c = mam_letter_content($l);
    if (!$c) throw new RuntimeException('letter_no_content');
    $t = static fn(string $s): string => mam_letter_pdf_text($s);
    $pdf = new FPDF('P', 'pt', 'A4');
    $pdf->SetAutoPageBreak(false);
    $pdf->SetMargins($g['margin'], 0, 595.28 - $g['right']);
    $pdf->SetTitle((string) $l['ref'] . ' — ' . (string) ($c['subject'] ?? ''), true);
    $pdf->SetAuthor(MAM_ACADEMY_NAME, true);
    $pdf->SetSubject((string) ($c['kind_label'] ?? 'Admission letter'), true);
    $pdf->SetCreator(MAM_ACADEMY_NAME . ' admissions', true);
    $pdf->AddFont('Inter', '', 'Inter-Regular.php');
    $pdf->AddFont('Inter', 'B', 'Inter-SemiBold.php');
    $pdf->AddFont('Cormorant', 'B', 'CormorantGaramond-Bold.php');
    $pdf->AddPage();
    $W = $pdf->GetPageWidth(); $H = $pdf->GetPageHeight();
    // FPDF writes its operators through a protected method; this is the one raw operator we need (character spacing, a white mask).
    $raw = Closure::bind(function (string $s) { $this->_out($s); }, $pdf, FPDF::class);
    $color = static function (string $which, string $what = 'text') use ($pdf) {
        [$r, $gg, $b] = MAM_LETTER_RGB[$which];
        if ($what === 'fill') $pdf->SetFillColor($r, $gg, $b); elseif ($what === 'draw') $pdf->SetDrawColor($r, $gg, $b); else $pdf->SetTextColor($r, $gg, $b);
    };
    $text = static function (float $x, float $y, string $s, float $track = 0.0) use ($pdf, $raw) {
        if ($track > 0) $raw(sprintf('%.3F Tc', $track));
        $pdf->Text($x, $y, $s);
        if ($track > 0) $raw('0 Tc');
    };
    $width = static fn(string $s, float $track = 0.0) => $pdf->GetStringWidth($s) + $track * max(0, strlen($s) - 1);
    $right = static function (float $y, string $s, float $track = 0.0) use ($text, $width, $g) { $text($g['right'] - $width($s, $track), $y, $s, $track); };

    // Bars: navy with orange at the right on top; orange at the left, then navy, at the foot.
    $color('navy', 'fill'); $pdf->Rect(0, 0, $W * $g['bar_split_top'], $g['bar'], 'F');
    $color('orange', 'fill'); $pdf->Rect($W * $g['bar_split_top'], 0, $W * (1 - $g['bar_split_top']), $g['bar'], 'F');
    $color('orange', 'fill'); $pdf->Rect(0, $H - $g['bar'], $W * $g['bar_split_bottom'], $g['bar'], 'F');
    $color('navy', 'fill'); $pdf->Rect($W * $g['bar_split_bottom'], $H - $g['bar'], $W * (1 - $g['bar_split_bottom']), $g['bar'], 'F');

    // The logo tile, its corners rounded by white masks drawn over it.
    $logo = dirname(__DIR__, 4) . '/assets/img/letters/letterhead-logo.jpg';
    if (is_file($logo)) {
        $pdf->Image($logo, $g['logo_x'], $g['logo_y'], $g['logo'], $g['logo']);
        $x = $g['logo_x']; $y = $g['logo_y']; $s = $g['logo']; $r = $g['logo_r']; $k = 0.5523 * $r;
        $P = static fn(float $px, float $py) => sprintf('%.3F %.3F', $px, $H - $py);
        $corners = [
            [$x, $y, $x + $r, $y, $x + $r - $k, $y, $x, $y + $r - $k, $x, $y + $r],
            [$x + $s, $y, $x + $s, $y + $r, $x + $s, $y + $r - $k, $x + $s - $r + $k, $y, $x + $s - $r, $y],
            [$x + $s, $y + $s, $x + $s - $r, $y + $s, $x + $s - $r + $k, $y + $s, $x + $s, $y + $s - $r + $k, $x + $s, $y + $s - $r],
            [$x, $y + $s, $x, $y + $s - $r, $x, $y + $s - $r + $k, $x + $r - $k, $y + $s, $x + $r, $y + $s],
        ];
        $raw('q 1 1 1 rg');
        foreach ($corners as $q) {
            $raw($P($q[0], $q[1]) . ' m ' . $P($q[2], $q[3]) . ' l ' . $P($q[4], $q[5]) . ' ' . $P($q[6], $q[7]) . ' ' . $P($q[8], $q[9]) . ' c h f');
        }
        $raw('Q');
    }

    // The name, the motto and the contact column.
    $pdf->SetFont('Cormorant', 'B', $g['title_size']); $color('navy');
    $text($g['title_x'], $g['title_base'], MAM_ACADEMY_NAME);
    $pdf->SetFont('Inter', 'B', $g['tag_size']); $color('orange_text');
    $text($g['title_x'], $g['tag_base'], $t('MYSTERY · ART · MUSIC'), $g['tag_track']);
    $pdf->SetFont('Inter', '', $g['contact_size']); $color('orange_text'); $right($g['contact_base'][0], MAM_LETTER_CONTACT['email']);
    $color('ink2'); $right($g['contact_base'][1], MAM_LETTER_CONTACT['phone']);
    $pdf->SetFont('Inter', 'B', $g['contact_size']); $color('ink'); $right($g['contact_base'][2], MAM_LETTER_CONTACT['web']);
    $pdf->Link($g['right'] - $width(MAM_LETTER_CONTACT['web']), $g['contact_base'][2] - 8, $width(MAM_LETTER_CONTACT['web']), 10, 'https://' . MAM_LETTER_CONTACT['web']);
    $color('rule', 'fill'); $pdf->Rect($g['margin'], $g['rule_top'], $g['right'] - $g['margin'], 0.75, 'F');

    // Our ref / date.
    $pdf->SetFont('Inter', 'B', $g['label_size']); $color('grey');
    $text($g['margin'], $g['label_base'], 'OUR REF', $g['label_track']);
    $right($g['label_base'], 'DATE', $g['label_track']);
    $pdf->SetFont('Inter', '', $g['value_size']); $color('ink');
    $text($g['margin'], $g['value_base'], $t((string) $l['ref']));
    $right($g['value_base'], $t((string) ($c['date'] ?? '')));

    // The recipient.
    $y = $g['recipient_base'];
    foreach (array_values((array) ($c['recipient'] ?? [])) as $i => $line) {
        $pdf->SetFont('Inter', $i === 0 ? 'B' : '', $g['body_size']);
        $text($g['margin'], $y, $t((string) $line));
        $y += $g['recipient_step'];
    }
    $y = $y - $g['recipient_step'] + $g['dear_after'];
    $pdf->SetFont('Inter', '', $g['body_size']);
    $text($g['margin'], $y, $t((string) ($c['salutation'] ?? '')));
    $y += $g['subject_after'];
    $pdf->SetFont('Cormorant', 'B', $g['subject_size']);
    foreach (mam_letter_pdf_wrap($pdf, $t((string) ($c['subject'] ?? '')), $g['right'] - $g['margin']) as $i => $sl) {
        $text($g['margin'], $y + $i * 20, $sl);
        if ($i > 0) $y += 20;
    }
    $y += $g['para_after'];
    $pdf->SetFont('Inter', '', $g['body_size']);
    $last = $y;
    foreach ((array) ($c['paragraphs'] ?? []) as $para) {
        foreach (mam_letter_pdf_wrap($pdf, $t((string) $para), $g['right'] - $g['margin']) as $ln) {
            $text($g['margin'], $y, $ln);
            $last = $y; $y += $g['line'];
        }
        $y += $g['para_gap'];
    }
    $y = $last + $g['yours_after'];
    $text($g['margin'], $y, $t((string) ($c['closing'] ?? MAM_LETTER_CLOSING)));
    $sig = $c['signatory'] ?? [];
    $sigPath = mam_letter_signature_path($sig['signature'] ?? null);
    if ($sigPath) {
        $info = @getimagesize($sigPath);
        if ($info) {
            $h = min(38.0, 150.0 * $info[1] / max(1, $info[0]));
            $pdf->Image($sigPath, $g['margin'], $y + 9, $h * $info[0] / max(1, $info[1]), $h);
        }
    }
    $y += $g['name_after'];
    $pdf->SetFont('Inter', 'B', $g['body_size']); $color('ink');
    $text($g['margin'], $y, $t((string) ($sig['name'] ?? '')));
    $pdf->SetFont('Inter', '', $g['pos_size']); $color('grey');
    $text($g['margin'], $y + $g['pos_after'], $t((string) ($sig['line'] ?? MAM_ACADEMY_NAME)));

    // Verify: the QR and the short address, above the footer rule.
    $u = mam_letter_urls($l);
    $m = mam_qr_matrix($u['verify']);
    $n = count($m); $cell = $g['qr'] / $n; $qx = $g['margin']; $qy = $g['verify_top'];
    $color('navy', 'fill');
    foreach ($m as $ry => $row) {
        $run = -1;
        foreach ($row as $rx => $b) {
            if ($b && $run < 0) $run = $rx;
            if ((!$b || $rx === $n - 1) && $run >= 0) {
                $end = $b ? $rx + 1 : $rx;
                $pdf->Rect($qx + $run * $cell, $qy + $ry * $cell, ($end - $run) * $cell, $cell, 'F');
                $run = -1;
            }
        }
    }
    $vx = $qx + $g['qr'] + 10;
    $pdf->SetFont('Inter', 'B', $g['label_size']); $color('grey');
    $text($vx, $qy + 12, 'VERIFY THIS LETTER', $g['label_track']);
    $pdf->SetFont('Inter', '', $g['foot_size']); $color('grey');
    $text($vx, $qy + 26, 'Scan the code, or open the address below. It shows whether this letter is valid.');
    $color('ink');
    $text($vx, $qy + 38, $u['verify_print']);
    $pdf->Link($vx, $qy + 30, $width($u['verify_print']), 10, $u['verify']);

    // Footer.
    $color('rule', 'fill'); $pdf->Rect($g['margin'], $g['rule_bottom'], $g['right'] - $g['margin'], 0.75, 'F');
    $pdf->SetFont('Inter', 'B', $g['foot_size']); $color('ink2');
    $text($g['margin'], $g['foot_base'][0], 'Office');
    $ow = $width('Office');
    $pdf->SetFont('Inter', '', $g['foot_size']); $color('grey');
    $text($g['margin'] + $ow, $g['foot_base'][0], $t(' · ' . MAM_LETTER_OFFICE_LINES[0]));
    $text($g['margin'], $g['foot_base'][1], $t(MAM_LETTER_OFFICE_LINES[1]));
    $right($g['foot_base'][0], $t('Instruments · Voice · Theory'));
    $right($g['foot_base'][1], 'Onsite in Lagos and online');

    return $pdf->Output('S');
}
