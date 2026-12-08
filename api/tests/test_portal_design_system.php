<?php
/**
 * The portals' 2026-11 design system (DESIGN.md), pinned where it can drift.
 *
 * Guarantees, not values: a role scale with no half steps, the craft-floor
 * bans staying out, browser surfaces themed in both palettes, motion that
 * answers a press and leaves the reader alone under reduced motion, and the
 * guardian's one Fees screen for the whole family. Each was a defect MEASURED
 * in a browser before the pass (docs/design/2026-11-design-system/CRITIQUE.md).
 */
declare(strict_types=1);

$PD_root = dirname(__DIR__, 2);
$PD_css  = (string) file_get_contents($PD_root . '/assets/css/portal-v2.css');
$PD_code = static fn(string $f) => preg_replace(['~/\*.*?\*/~s', '~^\s*//.*$~m'], '', (string) file_get_contents($PD_root . '/' . $f));
/* The owner, 2026-12-08: the instructor Today is the 2026-12 prototype AS IS —
   its half-pixel and 11px sizes and its "Next class" kicker included. That
   block is marked ⟦prototype⟧ … ⟦end prototype⟧ in the stylesheet and read
   out here; everything else keeps the role scale. */
t_group('portal design system — the prototype block is marked and bounded');
t_eq(substr_count($PD_css, '⟦prototype⟧'), 1, 'exactly one prototype block opens');
t_eq(substr_count($PD_css, '⟦end prototype⟧'), 1, 'and it closes');
t_ok(str_contains($PD_css, 'The owner, 2026-12-08'), 'it carries the owner\'s decision');
$PD_proto = preg_replace('~/\* ── Today \(2026-12 prototype.*?⟦end prototype⟧ \*/~s', '', $PD_css);
t_ok(strlen($PD_proto) < strlen($PD_css) && !str_contains($PD_proto, '.i-day-dow'), 'the block is cut out cleanly before the scale rules are read');
$PD_rules = preg_replace('~/\*.*?\*/~s', '', $PD_proto);

t_group('portal design system — the type scale has no half steps');

preg_match_all('/font(?:-size)?:\s*(?:\d{3}\s+)?(\d+(?:\.\d+)?)px/', $PD_rules, $m);
$PD_half = array_values(array_unique(array_filter($m[1], fn($v) => str_contains($v, '.'))));
t_eq($PD_half, [], 'no text size is a half pixel (12.5 / 13.5 / 14.5 / 15.5 were twenty sizes no reader could tell apart)');
preg_match_all('/font(?:-size)?:\s*(?:\d{3}\s+)?(\d+)px/', $PD_rules, $m);
t_eq(array_values(array_filter(array_unique($m[1]), fn($v) => (int) $v < 12)), [], 'no text is set below the 12px floor — the label included');
foreach (['--fs-caption', '--fs-meta', '--fs-body', '--fs-title', '--fs-name', '--fs-h2', '--fs-h1', '--sp-4', '--elev-1', '--ease-out'] as $PD_t) {
    t_ok(str_contains($PD_css, $PD_t . ':'), "the token $PD_t is declared");
}

t_group('portal design system — the craft-floor bans stay out');

/* A bar down one side of a rounded box: a one-sided border on any rule. */
t_eq(preg_match_all('/border-(?:left|right):\s*[2-9]px/', $PD_rules), 0, 'no rule draws a side bar (border-left/right of 2px or more)');
t_ok(!preg_match('/repeating-(?:linear|radial)-gradient/', $PD_rules), 'no decorative stripes');
t_ok(!preg_match('/background-clip:\s*text/', $PD_rules), 'no gradient text');
t_ok((bool) preg_match('/\.p-nav button\[aria-current="page"\]::before \{ content: none; \}/', $PD_css), 'the desktop rail marks the active item without a side bar');
t_ok((bool) preg_match('/:is\(\.p-card, \.p-sheet-body\) \.p-empty \{[^}]*border: 0/', $PD_css), 'an empty state inside a card is not a second card');
/* An eyebrow: a .p-label written immediately before a heading in a template. */
foreach (['portal-student.js', 'portal-instructor.js', 'portal-guardian.js'] as $PD_f) {
    $PD_src = $PD_code('assets/js/' . $PD_f);
    t_eq(preg_match_all('/class="p-label[^"]*">[^<]*<\/div>\'\s*\n?\s*\+\s*\'<h[1-3]/', $PD_src), 0, "$PD_f: no kicker label above a heading");
    /* The one sanctioned kicker is the prototype's "Next class" on the instructor Today. */
    t_eq(substr_count($PD_src, 'i-hero-k"'), $PD_f === 'portal-instructor.js' ? 1 : 0, "$PD_f: the prototype kicker appears only on the instructor Today");
}

t_group('portal design system — browser surfaces and motion');

t_ok(preg_match_all('/color-scheme:\s*(light|dark)/', $PD_rules, $m) >= 2 && in_array('dark', $m[1], true), 'color-scheme is declared for both palettes, so native controls follow dark mode');
t_ok(str_contains($PD_rules, '::selection') && str_contains($PD_rules, 'caret-color') && str_contains($PD_rules, 'scrollbar-color'), 'selection, caret and scrollbar are themed');
t_ok(!preg_match('/transition:\s*all\b/', $PD_rules), 'no transition: all');
t_ok(!preg_match('/ease-in[^-]/', $PD_rules), 'no ease-in on UI');
t_ok((bool) preg_match('/:active:not\(:disabled\) \{\s*transform: scale\(0\.9[5-8]\);/', $PD_rules), 'a press is answered with a 0.95–0.98 scale');
t_ok((bool) preg_match('/@media \(hover: hover\) and \(pointer: fine\)/', $PD_rules), 'hover is gated to pointer devices');
t_ok((bool) preg_match('/prefers-reduced-motion: reduce\) \{[^}]*transition-property: opacity/s', $PD_rules), 'reduced motion keeps fades and drops movement');

t_group('guardian — one Fees screen for the family, and the switcher in the header');

$PD_g = $PD_code('assets/js/portal-guardian.js');
$PD_gh = (string) file_get_contents($PD_root . '/portal/parent/index.html');
t_ok((bool) preg_match('/Promise\.all\(kids\.map\(function \(c\) \{\s*return API\.request\(\'parent\/fees\?student_id=/', $PD_g), 'Fees reads every child\'s statement through the existing route');
t_ok(str_contains($PD_g, 'S.dash && S.dash.owed'), 'the family total is the server\'s, never summed across currencies in the browser');
t_ok(str_contains($PD_g, 'transferBlock(inv, true)'), 'with online pay off the open transfer form is not offered a second time');
t_ok(str_contains($PD_g, 'data-retry'), 'a failed screen offers to load itself again');
preg_match('~<header class="p-top">.*?</header>~s', $PD_gh, $PD_head);
t_ok(isset($PD_head[0]) && str_contains($PD_head[0], 'id="switcher"'), 'the child switcher is in the header');
preg_match('~<nav class="p-nav".*?</nav>~s', $PD_gh, $PD_nav);
t_ok(isset($PD_nav[0]) && !str_contains($PD_nav[0], 'id="switcher"'), '…and no longer only on the desktop rail');
t_ok(str_contains($PD_g, 'aria-pressed="') && !str_contains($PD_g, "'\" aria-selected=\"'"), 'its buttons are toggles (aria-pressed), not orphaned aria-selected');
