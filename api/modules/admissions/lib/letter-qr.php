<?php
/**
 * A small QR code encoder for the admission letter's verify link.
 * ─────────────────────────────────────────────────────────────
 * The ID card paints its QR in the browser (assets/js/vendor/qrcode.min.js),
 * which is fine for a page but not for the letter's PDF: the PDF is made on the
 * server, on shared hosting, with no browser to ask. So the letter draws its QR
 * from the matrix this file returns — the same matrix for the hosted page (as
 * SVG squares) and the PDF (as filled rectangles), so the two cannot disagree.
 *
 * Scope, deliberately narrow: byte mode, error-correction level M, versions
 * 1–10 (up to 213 bytes at M — a verify URL is about 80), all eight masks tried
 * and the lowest-penalty one kept, as ISO/IEC 18004 describes. The structure
 * follows the widely used reference design of Project Nayuki's QR generator
 * (MIT licence). test_admission_letters.php checks the output against known
 * properties; the browser check in docs decoded it with a real reader.
 *
 *   mam_qr_matrix(string $text): array   rows of booleans (true = dark), no quiet zone
 *   mam_qr_svg(array $m, string $class): string   one <svg> path, scalable, print-safe
 */
declare(strict_types=1);

/** Error-correction codewords per block and number of blocks, level M, versions 1–10. */
const MAM_QR_M_ECC_PER_BLOCK = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26];
const MAM_QR_M_BLOCKS        = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];
const MAM_QR_ALIGN           = [[], [], [6, 18], [6, 22], [6, 26], [6, 30], [6, 34], [6, 22, 38], [6, 24, 42], [6, 26, 46], [6, 28, 50]];

/** Raw data modules (bits) available in a version, after the function patterns. */
function mam_qr_raw_modules(int $ver): int {
    $r = (16 * $ver + 128) * $ver + 64;
    if ($ver >= 2) {
        $n = intdiv($ver, 7) + 2;
        $r -= (25 * $n - 10) * $n - 55;
        if ($ver >= 7) $r -= 36;
    }
    return $r;
}

/** Data codewords a version carries at level M. */
function mam_qr_data_codewords(int $ver): int {
    return intdiv(mam_qr_raw_modules($ver), 8) - MAM_QR_M_ECC_PER_BLOCK[$ver] * MAM_QR_M_BLOCKS[$ver];
}

/** GF(256) multiply, polynomial 0x11D. */
function mam_qr_gf_mul(int $x, int $y): int {
    $z = 0;
    for ($i = 7; $i >= 0; $i--) {
        $z = ($z << 1) ^ (($z >> 7) * 0x11D);
        $z ^= (($y >> $i) & 1) * $x;
    }
    return $z & 0xFF;
}

/** The Reed–Solomon generator polynomial of a degree (coefficients, highest first, leading 1 dropped). */
function mam_qr_rs_divisor(int $degree): array {
    $res = array_fill(0, $degree, 0);
    $res[$degree - 1] = 1;
    $root = 1;
    for ($i = 0; $i < $degree; $i++) {
        for ($j = 0; $j < $degree; $j++) {
            $res[$j] = mam_qr_gf_mul($res[$j], $root);
            if ($j + 1 < $degree) $res[$j] ^= $res[$j + 1];
        }
        $root = mam_qr_gf_mul($root, 0x02);
    }
    return $res;
}

/** The Reed–Solomon remainder (the ECC codewords) of some data. */
function mam_qr_rs_remainder(array $data, array $div): array {
    $res = array_fill(0, count($div), 0);
    foreach ($data as $b) {
        $factor = $b ^ array_shift($res);
        $res[] = 0;
        foreach ($div as $i => $c) $res[$i] ^= mam_qr_gf_mul($c, $factor);
    }
    return $res;
}

/**
 * The QR matrix for a string (byte mode, level M). Throws RuntimeException
 * 'qr_too_long' past version 10.
 */
function mam_qr_matrix(string $text): array {
    $len = strlen($text);
    $ver = 0;
    for ($v = 1; $v <= 10; $v++) {
        $bits = 4 + ($v <= 9 ? 8 : 16) + 8 * $len;
        if ($bits <= mam_qr_data_codewords($v) * 8) { $ver = $v; break; }
    }
    if ($ver === 0) throw new RuntimeException('qr_too_long');

    // The bit stream: mode 0100, length, the bytes, terminator, pad to bytes, pad codewords.
    $bb = [];
    $put = static function (int $val, int $n) use (&$bb): void { for ($i = $n - 1; $i >= 0; $i--) $bb[] = ($val >> $i) & 1; };
    $put(0x4, 4);
    $put($len, $ver <= 9 ? 8 : 16);
    for ($i = 0; $i < $len; $i++) $put(ord($text[$i]), 8);
    $cap = mam_qr_data_codewords($ver) * 8;
    $put(0, min(4, $cap - count($bb)));
    $put(0, (8 - count($bb) % 8) % 8);
    for ($pad = 0xEC; count($bb) < $cap; $pad ^= 0xEC ^ 0x11) $put($pad, 8);
    $data = [];
    for ($i = 0; $i < count($bb); $i += 8) {
        $b = 0;
        for ($j = 0; $j < 8; $j++) $b = ($b << 1) | $bb[$i + $j];
        $data[] = $b;
    }

    // Split into blocks, add ECC, interleave.
    $nb = MAM_QR_M_BLOCKS[$ver];
    $eccLen = MAM_QR_M_ECC_PER_BLOCK[$ver];
    $raw = intdiv(mam_qr_raw_modules($ver), 8);
    $numShort = $nb - $raw % $nb;
    $shortLen = intdiv($raw, $nb);
    $div = mam_qr_rs_divisor($eccLen);
    $blocks = [];
    for ($i = 0, $k = 0; $i < $nb; $i++) {
        $dl = $shortLen - $eccLen + ($i < $numShort ? 0 : 1);
        $dat = array_slice($data, $k, $dl);
        $k += $dl;
        $ecc = mam_qr_rs_remainder($dat, $div);
        if ($i < $numShort) $dat[] = -1;       // a placeholder so every block has the same length
        $blocks[] = array_merge($dat, $ecc);
    }
    $codewords = [];
    for ($i = 0; $i < count($blocks[0]); $i++) {
        foreach ($blocks as $j => $blk) {
            if ($i !== $shortLen - $eccLen || $j >= $numShort) $codewords[] = $blk[$i];
        }
    }

    $size = $ver * 4 + 17;
    $mod = array_fill(0, $size, array_fill(0, $size, false));
    $fn = array_fill(0, $size, array_fill(0, $size, false));
    $set = static function (int $x, int $y, bool $dark) use (&$mod, &$fn): void { $mod[$y][$x] = $dark; $fn[$y][$x] = true; };

    // Function patterns: timing, finders, alignment, format (reserved), version.
    for ($i = 0; $i < $size; $i++) { $set(6, $i, $i % 2 === 0); $set($i, 6, $i % 2 === 0); }
    foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) {
        for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
            $d = max(abs($dx), abs($dy));
            $x = $cx + $dx; $y = $cy + $dy;
            if ($x >= 0 && $x < $size && $y >= 0 && $y < $size) $set($x, $y, $d !== 2 && $d !== 4);
        }
    }
    $al = MAM_QR_ALIGN[$ver];
    $na = count($al);
    for ($i = 0; $i < $na; $i++) for ($j = 0; $j < $na; $j++) {
        if (($i === 0 && $j === 0) || ($i === 0 && $j === $na - 1) || ($i === $na - 1 && $j === 0)) continue;
        for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) $set($al[$i] + $dx, $al[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
    }
    $drawFormat = static function (int $mask) use ($size, $set): void {
        $data = (0 << 3) | $mask;                  // level M = 0b00
        $rem = $data;
        for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $g = static fn(int $i) => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) $set(8, $i, $g($i));
        $set(8, 7, $g(6)); $set(8, 8, $g(7)); $set(7, 8, $g(8));
        for ($i = 9; $i < 15; $i++) $set(14 - $i, 8, $g($i));
        for ($i = 0; $i < 8; $i++) $set($size - 1 - $i, 8, $g($i));
        for ($i = 8; $i < 15; $i++) $set(8, $size - 15 + $i, $g($i));
        $set(8, $size - 8, true);
    };
    $drawFormat(0);
    if ($ver >= 7) {
        $rem = $ver;
        for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        $bits = ($ver << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $b = (($bits >> $i) & 1) === 1;
            $a = $size - 11 + $i % 3; $c = intdiv($i, 3);
            $set($a, $c, $b); $set($c, $a, $b);
        }
    }

    // The codewords, in the zigzag.
    $bitsAll = [];
    foreach ($codewords as $cw) for ($i = 7; $i >= 0; $i--) $bitsAll[] = ($cw >> $i) & 1;
    $bi = 0;
    for ($right = $size - 1; $right >= 1; $right -= 2) {
        if ($right === 6) $right = 5;
        for ($vert = 0; $vert < $size; $vert++) {
            for ($j = 0; $j < 2; $j++) {
                $x = $right - $j;
                $upward = (($right + 1) & 2) === 0;
                $y = $upward ? $size - 1 - $vert : $vert;
                if (!$fn[$y][$x] && $bi < count($bitsAll)) { $mod[$y][$x] = $bitsAll[$bi] === 1; $bi++; }
            }
        }
    }

    // Try every mask; keep the lowest penalty.
    $best = null; $bestPen = PHP_INT_MAX;
    for ($m = 0; $m < 8; $m++) {
        $t = $mod;
        for ($y = 0; $y < $size; $y++) for ($x = 0; $x < $size; $x++) {
            if ($fn[$y][$x]) continue;
            $inv = [($x + $y) % 2 === 0, $y % 2 === 0, $x % 3 === 0, ($x + $y) % 3 === 0, (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    $x * $y % 2 + $x * $y % 3 === 0, ($x * $y % 2 + $x * $y % 3) % 2 === 0, (($x + $y) % 2 + $x * $y % 3) % 2 === 0][$m];
            if ($inv) $t[$y][$x] = !$t[$y][$x];
        }
        $mod2 = $t;
        $setT = static function (int $x, int $y, bool $d) use (&$mod2): void { $mod2[$y][$x] = $d; };
        // Draw this mask's format bits into the candidate.
        $data = $m; $rem = $data;
        for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $g = static fn(int $i) => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) $setT(8, $i, $g($i));
        $setT(8, 7, $g(6)); $setT(8, 8, $g(7)); $setT(7, 8, $g(8));
        for ($i = 9; $i < 15; $i++) $setT(14 - $i, 8, $g($i));
        for ($i = 0; $i < 8; $i++) $setT($size - 1 - $i, 8, $g($i));
        for ($i = 8; $i < 15; $i++) $setT(8, $size - 15 + $i, $g($i));
        $setT(8, $size - 8, true);
        $pen = mam_qr_penalty($mod2);
        if ($pen < $bestPen) { $bestPen = $pen; $best = $mod2; }
    }
    return $best;
}

/** The ISO penalty score of a finished matrix (lower is easier to read). */
function mam_qr_penalty(array $m): int {
    $n = count($m);
    $p = 0;
    $lines = [];
    for ($i = 0; $i < $n; $i++) {
        $lines[] = $m[$i];
        $col = [];
        for ($j = 0; $j < $n; $j++) $col[] = $m[$j][$i];
        $lines[] = $col;
    }
    foreach ($lines as $line) {
        // Runs of five or more of one colour.
        $run = 1;
        for ($i = 1; $i <= $n; $i++) {
            if ($i < $n && $line[$i] === $line[$i - 1]) { $run++; continue; }
            if ($run >= 5) $p += 3 + ($run - 5);
            $run = 1;
        }
        // Finder-like patterns: 1:1:3:1:1 with four light modules on one side.
        $s = '';
        foreach ($line as $b) $s .= $b ? '1' : '0';
        $p += 40 * (substr_count('0000' . $s, '00001011101') + substr_count($s . '0000', '10111010000'));
    }
    // 2×2 blocks of one colour.
    for ($y = 0; $y < $n - 1; $y++) for ($x = 0; $x < $n - 1; $x++) {
        $c = $m[$y][$x];
        if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) $p += 3;
    }
    // Balance of dark and light.
    $dark = 0;
    foreach ($m as $row) foreach ($row as $b) if ($b) $dark++;
    $total = $n * $n;
    $k = intdiv(abs($dark * 20 - $total * 10) + $total - 1, $total) - 1;
    return $p + max(0, $k) * 10;
}

/** The matrix as one SVG path (a four-module quiet zone unless told otherwise — the letter's white page is its own). */
function mam_qr_svg(array $m, string $class = '', string $label = '', int $q = 4): string {
    $n = count($m);
    $d = '';
    foreach ($m as $y => $row) foreach ($row as $x => $b) if ($b) $d .= 'M' . ($x + $q) . ' ' . ($y + $q) . 'h1v1h-1z';
    $s = $n + 2 * $q;
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $s . ' ' . $s . '" shape-rendering="crispEdges"'
        . ($class !== '' ? ' class="' . htmlspecialchars($class, ENT_QUOTES) . '"' : '')
        . ($label !== '' ? ' role="img" aria-label="' . htmlspecialchars($label, ENT_QUOTES) . '"' : ' aria-hidden="true"') . '>'
        . '<rect width="' . $s . '" height="' . $s . '" fill="#FFFFFF"/><path fill="#1B2430" d="' . $d . '"/></svg>';
}
