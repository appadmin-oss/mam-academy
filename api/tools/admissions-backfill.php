<?php
/**
 * The admissions copy, by hand (restructure §5, schema v115).
 *
 *   php api/tools/admissions-backfill.php            # report: counts, writes nothing
 *   php api/tools/admissions-backfill.php --apply    # writes; rerunnable, idempotent
 *   php api/tools/admissions-backfill.php --json     # the same, as JSON
 *
 * Fills admission_applications / application_choices / admission_decisions /
 * admission_events from applications, summer_applications,
 * scholarship_applications and instructor_applications
 * (api/modules/admissions/lib/admission-copy.php). Nothing is merged, deleted,
 * emailed or written back to the old tables; anything ambiguous goes to the
 * admissions review queue (console → Admissions → Applications → All).
 *
 * Run the identity copy first: an application is keyed on its PERSON, and the
 * persons come from there (a rerun after it fills the ones that were missing).
 *
 * Runbook: docs/live-data-migration-plan.md, "Admissions: runbook".
 * Exit: 0 ran, 1 failed.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); echo "This tool is CLI-only.\n"; exit(1); }
require_once __DIR__ . '/../lib/bootstrap.php';

$apply = in_array('--apply', $argv, true);
$json  = in_array('--json', $argv, true);
try {
    $r = mam_adm_copy(['mode' => $apply ? 'apply' : 'report']);
} catch (Throwable $e) {
    fwrite(STDERR, 'admissions copy failed: ' . $e->getMessage() . "\n");
    exit(1);
}
if ($json) { echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n"; exit(0); }

echo "── Admissions copy — mode: {$r['mode']}" . ($apply ? '' : ' (nothing written; run with --apply to write)') . " ──\n";
printf("%-34s %8s %8s %8s\n", '', 'before', 'after', 'change');
foreach ($r['after'] as $k => $v) {
    printf("%-34s %8d %8d %+8d\n", $k, (int) ($r['before'][$k] ?? 0), (int) $v, (int) ($r['delta'][$k] ?? 0));
}
echo "\nNotes:\n";
foreach ($r['notes'] as $k => $v) printf("  %-28s %d\n", $k, (int) $v);
echo "\nRun #{$r['run_id']} recorded in admission_runs.\n";
exit(0);
