<?php
/**
 * The 2026-12 prototype's assets (api/tools/build-proto-assets.php).
 * The owner's rule is "use everything as is", so the CSS is a COPY; these
 * guards make a hand edit to the copy, or a prototype change nobody re-built,
 * a red build instead of a quiet drift.
 */
declare(strict_types=1);
t_group('prototype assets are generated, never hand-edited');

$PA_ROOT = dirname(MAM_API_ROOT);
require_once MAM_API_ROOT . '/tools/build-proto-assets.php';

$src = proto_css_source($PA_ROOT . '/docs/design/2026-12-prototype');
$copy = (string) @file_get_contents($PA_ROOT . '/assets/css/proto/prototype.css');
t_ok($copy !== '' && str_ends_with($copy, $src), 'prototype.css is the prototype CSS, verbatim, from the built index.html (re-run build-proto-assets.php)');

$tok = (string) @file_get_contents($PA_ROOT . '/assets/css/proto/tokens.css');
t_ok($tok === proto_tokens_css(proto_tokens($src)), 'tokens.css matches what the tool derives from the prototype');
$t = proto_tokens($src);
t_ok(($t['.cl']['--u-ink'] ?? '') === '#211A13', 'the warm ink is the resolved .cl --u-ink');
t_ok(($t['.cl.u-dark']['--u-ink'] ?? '') === '#F4EFE9', 'dark mode inverts --u-ink');
t_ok(($t['.cl']['--u-amber'] ?? '') === '#F2A93B', 'amber is the prototype\'s');

$sprite = (string) @file_get_contents($PA_ROOT . '/assets/img/proto/icons.svg');
$names = array_values(array_filter(array_map('trim', file($PA_ROOT . '/docs/design/2026-12-prototype/icons.txt'))));
$missing = array_filter($names, fn ($n) => !str_contains($sprite, 'id="i-' . $n . '"'));
t_ok(count($names) > 100 && !$missing, 'every icon the prototype draws is in the sprite (' . implode(',', $missing) . ')');
t_ok(!preg_match('/<script|\son[a-z]+=|href="(?!#)|xlink:href/i', $sprite), 'the sprite carries no script, handler or outside reference');
t_ok(str_contains($sprite, 'Lucide') && str_contains($sprite, 'ISC'), 'the sprite keeps its licence notice');

$mam = (string) @file_get_contents($PA_ROOT . '/assets/css/proto/mam.css');
t_ok(!preg_match('/animation-duration/', $mam), 'reduced motion does not freeze a progress spinner');
