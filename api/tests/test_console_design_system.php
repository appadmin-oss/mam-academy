<?php
/**
 * The admin console's 2026-11 design-system pass (DESIGN.md, "The admin
 * console"), pinned where it can drift.
 *
 * Guarantees, not values: the portals' role scale and 4px spacing scale as
 * tokens, one depth ladder, the craft-floor bans staying out of the shell and
 * the stylesheet, a stacked phone row that is a hairline rather than a card in
 * a card, the 16px control floor on a phone, a focus ring on every control,
 * themed browser surfaces, and motion that answers a press and stays out of
 * the way under reduced motion. Each was MEASURED in a browser before the pass
 * (docs/design/2026-11-design-system/CRITIQUE-console.md).
 *
 * The phone subset (admin/phone.php, the `.ap-*` block) shares the stylesheet
 * but is a separate surface with its own 52px scale; it is cut out of the
 * sheet before the console's rules are checked.
 */
declare(strict_types=1);

$CD_root = dirname(__DIR__, 2);
$CD_css  = (string) file_get_contents($CD_root . '/assets/css/admin-v2.css');
$CD_rules = preg_replace('~/\*.*?\*/~s', '', $CD_css);
// The console's rules: everything except the phone subset's block.
$CD_a = strpos($CD_rules, '[data-admin="v2"] .ap-body');
$CD_b = strpos($CD_rules, '[data-admin="v2"] .ac-tick');
$CD_con = ($CD_a !== false && $CD_b !== false && $CD_b > $CD_a)
    ? substr($CD_rules, 0, $CD_a) . substr($CD_rules, $CD_b) : $CD_rules;
t_ok($CD_a !== false && $CD_b !== false, 'the phone subset\'s block can be told apart from the console\'s rules');
$CD_shell = (string) file_get_contents($CD_root . '/admin/console.php');

t_group('console design system — one type scale, the portals\' steps');

$CD_fs = ['caption' => 12, 'meta' => 13, 'body' => 14, 'title' => 15, 'name' => 17, 'h2' => 20, 'h1' => 26];
foreach ($CD_fs as $CD_k => $CD_v) {
    t_ok((bool) preg_match('/--ac-fs-' . $CD_k . ':\s*' . $CD_v . 'px;/', $CD_css), "--ac-fs-$CD_k is the {$CD_v}px step");
}
t_ok((bool) preg_match('/--ac-fs-control:\s*16px;/', $CD_css), '16px is declared as the form-control floor, not a role');
preg_match_all('/font-size:\s*([^;}]+)/', $CD_con, $m);
$CD_bad = array_values(array_unique(array_filter($m[1], fn($v) => !preg_match('/^var\(--ac-fs-[a-z0-9]+\)$/', trim($v)))));
t_eq($CD_bad, [], 'every console font-size names a role token — no literal can add a step nobody chose');
t_ok(!preg_match('/--ac-t-(?:xl|2xl)\b/', $CD_css), 'the 24 and 28 steps that sat off the ladder are gone');
t_ok((bool) preg_match('/\.ac-head h1 \{[^}]*font-family:\s*var\(--ac-serif\)/s', $CD_con), 'the page title is the serif the portals carry');
// Every rule that sets text in tracked capitals takes the one tracking token.
preg_match_all('/\{[^{}]*text-transform:\s*uppercase[^{}]*\}/', $CD_con, $m);
$CD_track = array_values(array_filter($m[0], fn($b) => !str_contains($b, 'letter-spacing: var(--ac-track-label)')));
t_eq($CD_track, [], 'tracked capitals use the one label tracking token, not four hand-picked values');
t_ok((bool) preg_match('/\.ac-table \{[^}]*font-variant-numeric:\s*tabular-nums/s', $CD_con), 'every figure in a console table is tabular');
t_ok((bool) preg_match('/\.ac-kpi-v \{[^}]*font-variant-numeric:\s*tabular-nums/s', $CD_con), 'KPI figures are tabular');

t_group('console design system — 4px spacing and one depth ladder');

foreach ([1 => 4, 2 => 8, 3 => 12, 4 => 16, 5 => 20, 6 => 24, 8 => 32, 12 => 48] as $CD_k => $CD_v) {
    t_ok(str_contains($CD_css, "--ac-sp-$CD_k: {$CD_v}px"), "--ac-sp-$CD_k is {$CD_v}px");
}
preg_match_all('/(?:padding|margin|gap|row-gap|column-gap)(?:-(?:top|bottom|left|right))?\s*:([^;}]*)/', $CD_con, $m);
$CD_off = [];
foreach ($m[1] as $CD_val) {
    foreach (preg_match_all('/(?<![\d.])(\d+)px/', $CD_val, $px) ? $px[1] : [] as $CD_n) {
        if ((int) $CD_n > 1 && (int) $CD_n % 4 !== 0) $CD_off[] = $CD_n . 'px';
    }
}
t_eq(array_values(array_unique($CD_off)), [], 'no console spacing sits off the 4px grid (131 declarations did, at 14 values)');
foreach (['--ac-elev-1', '--ac-elev-2', '--ac-elev-3', '--ac-elev-overlay'] as $CD_t) {
    t_ok(str_contains($CD_css, $CD_t . ':'), "the depth step $CD_t is declared");
}
preg_match_all('/box-shadow:\s*([^;}]+)/', $CD_con, $m);
$CD_sh = array_values(array_unique(array_filter($m[1], function ($v) {
    $v = trim($v);
    if ($v === 'none' || preg_match('/^var\(--ac-elev-[a-z0-9]+\)$/', $v)) return false;
    // The KPI strip's cell dividers are hairlines drawn as zero-blur offsets, not depth.
    return !preg_match('/^-1px 0 0 var\(--ac-line\), 0 -1px 0 var\(--ac-line\)$/', $v);
})));
t_eq($CD_sh, [], 'every console shadow is a step of the ladder (there were nine one-off shadows)');

t_group('console design system — the craft-floor bans stay out');

t_eq(preg_match_all('/border-(?:left|right):\s*[2-9]px/', $CD_con), 0, 'no rule draws a side bar (border-left/right of 2px or more)');
t_ok(!str_contains($CD_con, '.ac-navbar') && !str_contains($CD_shell, 'ac-navbar'), 'the rail marks the current area without a side bar');
t_ok(!str_contains($CD_shell, 'ac-strip-eyebrow') && !str_contains($CD_con, '.ac-strip-eyebrow'), 'no area label in tracked caps above the section strip and the page title');
t_ok(str_contains($CD_shell, 'aria-label="<?= ac_h($activeArea[\'label\']) ?> sections"'), '…and the strip\'s accessible name still says which area it is');
t_ok(!preg_match('/backdrop-filter/', $CD_con), 'no glass as decoration');
t_ok(!preg_match('/repeating-(?:linear|radial)-gradient|background-clip:\s*text/', $CD_con), 'no decorative stripes or gradient text');
t_ok(!preg_match('/content:\s*[\'"][›»▸▶→]/u', $CD_con), 'no Unicode glyph standing in for an icon');
t_ok(!preg_match('/\.ac-kpis > \.ac-card/', $CD_con), 'no card grid reuses the KPI strip as page structure');
$CD_coh = (string) file_get_contents($CD_root . '/partials/admin-console/cohorts.php');
t_ok(!str_contains($CD_coh, '<div class="ac-kpis">') && str_contains($CD_coh, '<table class="ac-table">'), 'the cohort board is a table, one class a row');
t_ok(!preg_match('/\sstyle="/', $CD_shell), 'the console shell carries no inline style');

t_group('console design system — phone tables, controls and focus');

preg_match_all('/@media \(max-width: 720px\) \{(.*?)\n\}/s', $CD_con, $m);
$CD_phone = implode("\n", $m[1]);
t_ok((bool) preg_match('/\.ac-table tr \{[^}]*border-bottom:\s*1px solid/s', $CD_phone), 'a stacked row is divided by a hairline');
t_ok(!preg_match('/\.ac-table tr \{[^}]*border-radius/s', $CD_phone), '…and is not a rounded card inside the card holding the table');
t_ok((bool) preg_match('/\.ac-input, \[data-admin="v2"\] \.ac-select, \[data-admin="v2"\] \.ac-textarea,[^{]*\{[^}]*font-size:\s*var\(--ac-fs-control\)/s', $CD_phone), 'form controls are 16px on a phone, so iOS never zooms the page');
t_ok((bool) preg_match('/\.ac-btn \{ min-height: 44px; \}/', $CD_phone), 'a button is a 44px target on a phone');
t_ok((bool) preg_match('/:focus-visible \{ outline: 2px solid var\(--ac-accent-d\)/', $CD_con), 'one focus ring, in the text accent (the fill accent is 2.88:1 on the selected rail tint)');
t_ok((bool) preg_match('/\.ac-input:focus, [^{]*\{[^}]*outline: 2px solid/s', $CD_con), 'a focused field keeps a ring, in a date field too');
t_ok(!preg_match('/\.ac-input:focus[^{]*\{[^}]*outline:\s*0/s', $CD_con), 'no field swaps its ring for a wash nobody can see');
t_ok((bool) preg_match('/\.ac-tab\[aria-current="page"\]/', $CD_con), 'the current part of a parted screen is drawn (ac_parts() writes aria-current="page")');

t_group('console design system — browser surfaces and motion');

t_ok((bool) preg_match('/color-scheme:\s*light/', $CD_con), 'color-scheme is declared, so native controls follow the palette');
t_ok(str_contains($CD_con, '::selection') && str_contains($CD_con, 'caret-color') && str_contains($CD_con, 'scrollbar-color') && str_contains($CD_con, 'accent-color'), 'selection, caret, checkbox fill and scrollbar are themed');
t_ok(!preg_match('/\.sc \{[^}]*scrollbar-width:\s*none/s', $CD_con), 'the rail\'s scrollbar is thin, not hidden');
t_ok(!preg_match('/transition:\s*all\b/', $CD_con), 'no transition: all');
t_ok(!preg_match('/ease-in[^-]|transition:[^;]*(?<![-\w])ease(?![-\w])/', $CD_con), 'no ease-in and no default ease on UI motion');
t_ok(!preg_match('/transition:[^;]*\bleft\b/', $CD_con), 'the switch knob moves by transform, not by animating left');
t_ok((bool) preg_match('/:active:not\(:disabled\) \{\s*transform: scale\(0\.9[5-8]\);/', $CD_con), 'a press is answered with a 0.95-0.98 scale');
t_ok((bool) preg_match('/@media \(hover: hover\) and \(pointer: fine\) \{/', $CD_con), 'hover is gated to pointer devices');
$CD_ungated = preg_replace('/@media[^{]*\(hover: hover\)[^{]*\{(?:[^{}]*\{[^}]*\})*[^{}]*\}/s', '', $CD_con);
t_eq(preg_match_all('/:hover/', $CD_ungated), 0, 'no console hover rule sits outside the pointer gate');
t_ok((bool) preg_match('/prefers-reduced-motion: reduce\) \{[^}]*transition-property: background-color, border-color, color/s', $CD_con), 'reduced motion keeps colour changes and drops movement');
t_ok((bool) preg_match('/\[data-nav="open"\] \.ac-rail \{[^}]*var\(--ac-ease-drawer\)/s', $CD_con), 'the phone rail slides in on the drawer curve');

$CD_v = [];
foreach (['admin/console.php', 'admin/phone.php'] as $CD_f) {
    if (preg_match('~admin-v2\.css\?v=([^"\']+)~', (string) file_get_contents($CD_root . '/' . $CD_f), $mm)) $CD_v[] = $mm[1];
}
t_ok(count($CD_v) === 2 && $CD_v[0] === $CD_v[1] && $CD_v[0] >= '2026.11.30', 'both admin pages request the stylesheet version this pass shipped');
