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

t_group('console design system — master-detail layout (2026-11-30, the owner\'s four faults)');

// 1. The rail runs the viewport's full height with its foot pinned; only the destinations scroll.
t_ok((bool) preg_match('/\.ac-rail \{[^}]*position: sticky; top: 0;[^}]*height: 100dvh/s', $CD_con), 'the rail is sticky and the viewport\'s full height (100dvh)');
t_ok((bool) preg_match('/\.ac-rail > \.ac-navlist \{[^}]*flex: 1 1 auto;[^}]*min-height: 0;[^}]*overflow-y: auto/s', $CD_con), 'the rail\'s destinations scroll inside it, so the foot is never pushed off');
t_ok((bool) preg_match('/\.ac-railfoot \{[^}]*margin-top: auto/s', $CD_con), '…and the person card sits pinned to the rail\'s bottom');
t_ok((bool) preg_match('/@media \(min-width: 901px\) \{\s*\[data-admin="v2"\] \.ac-shell \{\s*background: linear-gradient\(to right,\s*var\(--ac-sunken\)/s', $CD_con), 'the shell paints the rail\'s column, so no capture shows blank page under the rail');
$CD_js = (string) file_get_contents($CD_root . '/assets/js/admin-console.js');
t_ok(str_contains($CD_js, "rail.querySelector('.ac-navlist')") && str_contains($CD_js, 'railList.scrollTop'), 'the rail head lifts on the destinations\' own scroll');

// 2. The list sticks beside the detail at desktop widths; the document still scrolls.
t_ok((bool) preg_match('/--ac-strip-h:\s*50px;/', $CD_css), 'the strip\'s height is a token the sticky list offsets by');
t_ok((bool) preg_match('/@media \(min-width: 1181px\) \{\s*\[data-admin="v2"\] \.ac-cols--md > :first-child \{[^}]*--ac-md-top: calc\(var\(--ac-topbar-h\) \+ var\(--ac-strip-h\) \+ var\(--ac-sp-4\)\);[^}]*position: sticky; top: var\(--ac-md-top\);[^}]*max-height: calc\(100dvh - var\(--ac-md-top\)[^}]*overflow-y: auto/s', $CD_con),
    'a master-detail list is sticky under the top bar and the strip, viewport-tall, scrolling inside itself — only where the columns sit side by side');
t_ok(!preg_match('/\.ac-scroll \{[^}]*overflow(?:-y)?:\s*(?:auto|scroll)/s', $CD_con), 'the document still scrolls: .ac-scroll is never the scroll container');
$CD_md = [];
foreach (['admissions', '_admissions-all', '_admissions-summer', '_admissions-scholarship', 'faculty', 'roster'] as $CD_p) {
    if (!str_contains((string) file_get_contents($CD_root . '/partials/admin-console/' . $CD_p . '.php'), 'ac-cols--md')) $CD_md[] = $CD_p;
}
t_eq($CD_md, [], 'every list + detail screen marks its grid .ac-cols--md');
foreach (['dashboard', 'reports'] as $CD_p) {
    t_ok(!str_contains((string) file_get_contents($CD_root . '/partials/admin-console/' . $CD_p . '.php'), 'ac-cols--md'), "$CD_p is not a list + detail screen and keeps scrolling with the page");
}

// 3. The filter toolbar: pills then the joined search at the end, one row; stacked on a phone.
t_ok((bool) preg_match('/\.ac-toolbar \{ display: flex; align-items: center;/', $CD_con), 'the filter toolbar is one row, vertically centred');
t_ok((bool) preg_match('/\.ac-toolbar > \.ac-tabs \{ flex: 1 1 0;/', $CD_con), '…the pills wrap among themselves rather than pushing the search under them');
t_ok((bool) preg_match('/\.ac-searchform \{[^}]*margin: 0 0 0 auto;/', $CD_con), '…and the search sits at the end of the row');
t_ok((bool) preg_match('/\.ac-searchform \.ac-btn \{[^}]*margin-left: -1px; border-radius: 0 var\(--ac-r-md\) var\(--ac-r-md\) 0;/s', $CD_con), 'the field and its Find button are joined into one control');
t_ok((bool) preg_match('/@media \(max-width: 720px\) \{\s*\[data-admin="v2"\] \.ac-toolbar \{ flex-direction: column;/', $CD_con), 'on a phone the search takes its own line under the pills');
$CD_adm = (string) file_get_contents($CD_root . '/partials/admin-console/admissions.php') . (string) file_get_contents($CD_root . '/partials/admin-console/_admissions-all.php');
t_eq(substr_count($CD_adm, 'class="ac-searchform"'), 3, 'all three admissions searches use the joined search form');
t_ok(!str_contains($CD_adm, 'class="ac-row ac-push"'), 'no search floats as a stray flex item after the pills');

// 4. The applicant column takes the free width; its meta is one line with the whole text in title.
t_ok((bool) preg_match('/@media \(min-width: 721px\) \{\s*\[data-admin="v2"\] \.ac-cols--md \.ac-table > tbody > tr > td:first-child \{ max-width: 0; \}\s*\[data-admin="v2"\] \.ac-cols--md \.ac-table > :is\(thead, tbody\) > tr > :not\(:first-child\) \{ width: 1%; white-space: nowrap; \}/', $CD_con),
    'the name column is flexible and every other column sized to its content — above 720px only, where tables do not stack');
t_ok((bool) preg_match('/\.ac-meta1 \{[^}]*text-overflow: ellipsis; white-space: nowrap;[^}]*font-variant-numeric: tabular-nums/s', $CD_con), 'the meta line is one line with an ellipsis, the reference in tabular figures');
require_once $CD_root . '/partials/admin-console/_ui.php';
t_eq(ac_meta1(['piano', '', 'Level precert', 'MAM-<X>']), '<div class="ac-sub ac-meta1" title="piano · Level precert · MAM-&lt;X&gt;">piano · Level precert · MAM-&lt;X&gt;</div>', 'ac_meta1() carries the whole meta text in title, escaped');
$CD_m1 = [];
foreach (['admissions', '_admissions-all', '_admissions-summer', '_admissions-scholarship', 'faculty'] as $CD_p) {
    if (!str_contains((string) file_get_contents($CD_root . '/partials/admin-console/' . $CD_p . '.php'), 'ac_meta1(')) $CD_m1[] = $CD_p;
}
t_eq($CD_m1, [], 'every master-detail list writes its meta line with ac_meta1()');

t_group('console design system — the Applications inbox (2026-11-30)');

t_ok((bool) preg_match('/\.ac-inbox-bar \{ flex-wrap: wrap;/', $CD_con), 'the inbox toolbar is one row that wraps only where the width runs out');
t_ok((bool) preg_match('/\.ac-act-panel:not\(:target\) \{ display: none; \}/', $CD_con) && (bool) preg_match('/\.ac-js \.ac-act-panel:not\(\.is-open\) \{ display: none; \}/', $CD_con),
    'a move\'s panel opens by its #anchor with no script, by its button with one');
t_ok((bool) preg_match('/\.ac-inbox-detail \.ac-actbar \{\s*position: fixed; bottom: 0;[^}]*env\(safe-area-inset-bottom\)/s', $CD_con), 'on a phone the action bar stays at the bottom, above the safe area (fixed: it lives in the header now)');
t_ok((bool) preg_match('/@media \(max-width: 1180px\) \{[^@]*\.ac-inbox\.is-detail > \.ac-inbox-listcol \{ display: none; \}/s', $CD_con), 'below 1181px the open application is its own view, with a link back');
t_ok((bool) preg_match('/\.ac-step-label \{ position: absolute; width: 1px;/', $CD_con), 'the stepper is dots on a line, each name kept for a screen reader');
t_ok((bool) preg_match('/\.ac-toast \{[^}]*box-shadow: var\(--ac-elev-3\)/s', $CD_con) && str_contains($CD_con, '@starting-style'), 'the toast floats on the third depth step and rises in');
t_ok((bool) preg_match('/\.ac-keys\[hidden\] \{ display: none; \}/', $CD_con) && (bool) preg_match('/\.ac-toast\[hidden\] \{ display: none; \}/', $CD_con), 'the overlay and the toast honour [hidden] against their own display');
t_ok(!preg_match('/\sstyle="/', (string) file_get_contents($CD_root . '/partials/admin-console/_admissions-all.php') . (string) file_get_contents($CD_root . '/partials/admin-console/_admissions-decide.php')), 'the inbox and the decision carry no style attribute');

t_group('console design system — the Applications record page (2026-11-30, second pass)');

t_ok((bool) preg_match('/--ac-ctl-h: 36px;/', $CD_con) && (bool) preg_match('/@media \(max-width: 720px\) \{[^@]*\[data-admin="v2"\] \{ --ac-ctl-h: 44px; \}/s', $CD_con),
    'one toolbar control height: --ac-ctl-h, 36px on a desk and the 44px touch floor on a phone');
t_ok((bool) preg_match('/\.ac-inbox-bar :is\(\.ac-facet-chip, \.ac-fchip\) \{[^}]*height: var\(--ac-ctl-h\);[^}]*border: 1px solid var\(--ac-line-3\); border-radius: var\(--ac-r\);/s', $CD_con)
    && (bool) preg_match('/\.ac-inbox-bar \.ac-kindseg \{[^}]*height: var\(--ac-ctl-h\);/', $CD_con)
    && (bool) preg_match('/\.ac-inbox-bar \.ac-searchform \.ac-btn \{[^}]*height: var\(--ac-ctl-h\);/', $CD_con),
    '…read by the segmented control, the Show menu, every chip and the search, with one rule and one corner');
t_ok(!preg_match('/\.ac-fchip\.is-bad/', $CD_con) && (bool) preg_match('/\.ac-fchip-n\.is-bad \{ background: var\(--ac-bad\);/', $CD_con), 'the overdue chip is a chip; its count dot carries the bad token');
t_ok((bool) preg_match('/@media \(min-width: 1181px\) \{\s*\[data-admin="v2"\] \.ac-inbox-dhead \{ position: sticky; top: calc\(var\(--ac-topbar-h\) \+ var\(--ac-strip-h\)\);/', $CD_con),
    'the header with the moves stays in view under the top bar on a desktop');
t_ok((bool) preg_match('/\.ac-inbox-dtitle h2 \{[^}]*font-size: var\(--ac-fs-h2\); font-weight: 600;/', $CD_con) && (bool) preg_match('/\.ac-facts dd \{[^}]*font-size: var\(--ac-fs-body\);/', $CD_con)
    && (bool) preg_match('/\.ac-facts dt, \[data-admin="v2"\] \.ac-contacts dt \{[^}]*font-size: var\(--ac-fs-caption\);[^}]*color: var\(--ac-ink-4\);/', $CD_con),
    'the detail\'s hierarchy: the name 20/600, facts 14, labels 12 muted');
t_ok((bool) preg_match('/\.ac-ready-item\.is-todo > i, \[data-admin="v2"\] \.ac-ready-item\.is-wait > i \{ color: var\(--ac-ink-4\); \}/', $CD_con) && !preg_match('/\.ac-ready-item\.is-todo > i \{ color: var\(--ac-bad\)/', $CD_con),
    'a readiness to-do is neutral; red is .is-stop only');
t_ok((bool) preg_match('/\.ac-inbox-detail a:not\(\.ac-btn\):not\(\.ac-pop-opt\) \{ text-decoration: none; \}/', $CD_con), 'links in the detail underline on hover, not at rest (a blocker\'s inline fix keeps its underline)');
t_ok((bool) preg_match('/\.ac-keys \{ position: fixed; inset: 0; margin: 0;/', $CD_con), 'the ? overlay has no margin, so no strip of the top bar shows above its scrim');
t_ok(!preg_match('/\.ac-inbox-bar \.ac-kindseg \{[^}]*overflow-x: auto/', $CD_con), 'on a phone all five kinds are in view (they wrap), none behind a hidden scroll');
t_ok(!str_contains((string) file_get_contents($CD_root . '/partials/admin-console/_admissions-all.php'), 'class="ac-mono"'), 'the reference is the body face in tabular figures, not monospace');

