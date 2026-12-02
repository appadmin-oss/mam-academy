<?php
/**
 * GET  /api/admin/recitals                → all recitals + proposal counts
 * GET  /api/admin/recitals?id=N           → one recital, every item, the running order
 * POST /api/admin/recitals {action:…}
 *
 * Staff curation. Actions: create, update, status, decide, reorder, add_item.
 * The 'curriculum' capability owns this — programming a recital is an academic
 * judgement about what a student is ready to perform, not an office task.
 */
declare(strict_types=1);

/* The route already carries mw_admin_cap('curriculum'), which is the stronger
   check, so re-checking here adds nothing except a mam_require_user() that
   401s a Basic-Auth break-glass operator — this route did exactly that, on the
   GET as well as the POST, so during a recovery nobody could even READ the
   programme. What is still needed is an identity to attribute a decision to,
   which is what mam_admin_require_actor() returns. */
$by = (int) mam_admin_require_actor()['id'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $in     = mam_json_input();
    $action = (string) ($in['action'] ?? '');

    try {
        if ($action === 'create') {
            mam_ok(['id' => mam_recital_create($in, $by)]);
        }
        if ($action === 'update') {
            mam_ok(['updated' => mam_recital_update((int) ($in['id'] ?? 0), $in, $by)]);
        }
        if ($action === 'status') {
            mam_ok(['changed' => mam_recital_set_status((int) ($in['id'] ?? 0), (string) ($in['status'] ?? ''), $by, isset($in['reason']) ? (string) $in['reason'] : null)]);
        }
        if ($action === 'decide') {
            mam_ok(['decided' => mam_recital_decide((int) ($in['item_id'] ?? 0), (string) ($in['decision'] ?? ''), $by, $in['note'] ?? null)]);
        }
        if ($action === 'reorder') {
            mam_ok(['moved' => mam_recital_reorder((int) ($in['id'] ?? 0), (array) ($in['order'] ?? []), $by)]);
        }
        if ($action === 'add_item') {
            mam_ok(['item_id' => mam_recital_add_item((int) ($in['recital_id'] ?? 0), (int) ($in['student_id'] ?? 0), $in, $by)]);
        }
        if ($action === 'withdraw_item') {
            mam_ok(['withdrawn' => mam_recital_staff_withdraw((int) ($in['item_id'] ?? 0), (string) ($in['reason'] ?? ''), $by)]);
        }
    } catch (InvalidArgumentException $e) {
        mam_fail('validation', 422, ['reason' => $e->getMessage()]);
    } catch (RuntimeException $e) {
        $m = $e->getMessage();
        mam_fail($m, $m === 'not_found' ? 404 : 409);
    }
    mam_fail('unknown_action', 422);
}

$id = (int) ($_GET['id'] ?? 0);
if ($id > 0) {
    $r = mam_recital($id);
    if (!$r) mam_fail('not_found', 404);
    $p = mam_recital_programme_full($id);
    mam_ok([
        'recital'     => $r,
        'items'       => mam_recital_items($id),
        'running'     => $p['items'],
        'total_min'   => $p['total_min'],
        'ends_at'     => $p['ends_at'],
        'transitions' => mam_recital_transitions()[(string) $r['status']] ?? [],
    ]);
}

mam_ok(['recitals' => mam_recital_admin_list()]);
