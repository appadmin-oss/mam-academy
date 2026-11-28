<?php
/**
 * The identity copy, by hand (restructure step 5).
 *
 *   php api/tools/identity-backfill.php            # report: counts, writes nothing
 *   php api/tools/identity-backfill.php --apply    # writes; rerunnable, idempotent
 *   php api/tools/identity-backfill.php --json     # the same, as JSON
 *
 * Fills people / contact_points / accounts / memberships / guardianships /
 * identity_ref_map from users, customers, parent_links, applications and
 * summer_applications (api/modules/identity/lib/identity-copy.php). Nothing is
 * merged, deleted or overwritten; anything ambiguous goes to the Identity
 * review queue (console → Students & families → Identity review).
 *
 * Runbook: docs/live-data-migration-plan.md, "Identity: runbook".
 * Exit: 0 ran, 1 failed.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); echo "This tool is CLI-only.\n"; exit(1); }
require_once __DIR__ . '/../lib/bootstrap.php';

$apply = in_array('--apply', $argv, true);
$json  = in_array('--json', $argv, true);
try {
    $r = mam_id_copy(['mode' => $apply ? 'apply' : 'report']);
} catch (Throwable $e) {
    fwrite(STDERR, 'identity copy failed: ' . $e->getMessage() . "\n");
    exit(1);
}
if ($json) { echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n"; exit(0); }

echo "── Identity copy — mode: {$r['mode']}" . ($apply ? '' : ' (nothing written; run with --apply to write)') . " ──\n";
printf("%-34s %8s %8s %8s\n", '', 'before', 'after', 'change');
foreach ($r['after'] as $k => $v) {
    printf("%-34s %8d %8d %+8d\n", $k, (int) ($r['before'][$k] ?? 0), (int) $v, (int) ($r['delta'][$k] ?? 0));
}
echo "\nNotes:\n";
foreach ($r['notes'] as $k => $v) printf("  %-28s %d\n", $k, (int) $v);
echo "\nRun #{$r['run_id']} recorded in identity_runs.\n";
exit(0);
