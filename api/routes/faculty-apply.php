<?php
/**
 * Instructor application endpoint.
 *
 *   GET  /api/faculty-apply[?token=…]
 *        → { open, catalogue:{courses,levels,programmes,modes}, email? }
 *        With a token: also the invited address, or
 *        410 {error:'invite_used'} / 410 {error:'invite_expired'} / 404 {error:'invite_invalid'}
 *        Without one: 403 {error:'invite_required'} when open applications are off.
 *
 *   POST /api/faculty-apply → { ok, reference }
 *        body: { token?, email?, full_name, phone?, subjects[], referees[],
 *                bio, qualifications?, teaching_philosophy?, programmes[]?,
 *                teaching_modes[]?, availability[]?, weekly_hours?,
 *                earliest_start?, location?, links?, cv_url?, headshot_url?,
 *                safeguarding_ack, policy_ack }
 *
 * TWO WAYS IN, ONE WAY THROUGH. An invite proves the address up front (HMAC
 * over invite id + nonce, with the DB row the source of truth for
 * used/expired) and is consumed on submit, so a link never works twice. An
 * OPEN application carries no such proof, so the address is whatever the
 * candidate typed — it is rate-limited, honeypotted and CSRF-gated, and the
 * panel verifies the person at interview either way.
 *
 * ⚠️ On the invite path the email comes from the INVITE, never from the body.
 * Letting a request override it would turn a single-use link for one address
 * into an application for any address.
 */
declare(strict_types=1);

$gate = function ($v): array {
    if (is_array($v)) return $v;
    if ($v === 'used')    mam_fail('invite_used', 410);
    if ($v === 'expired') mam_fail('invite_expired', 410);
    mam_fail('invite_invalid', 404);
};

$open = mam_faculty_open_applications();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $token = trim((string)($_GET['token'] ?? ''));
    $out = ['open' => $open, 'catalogue' => mam_faculty_catalogue()];
    if ($token !== '') {
        $inv = $gate(mam_faculty_verify_token($token));
        $out['email'] = $inv['email'];
    } elseif (!$open) {
        mam_fail('invite_required', 403);
    }
    mam_ok($out);
}

$in = mam_json_input();
$token = trim((string)($in['token'] ?? ''));

$inv = $token !== '' ? $gate(mam_faculty_verify_token($token)) : null;

// One rule, stated once, in a place with tests on it: on the invite path the
// address is the INVITE's and the body is ignored. See the function's note for
// why honouring a body field here would be a real hole.
$email = mam_faculty_applicant_email($inv, $in);

// Honeypot: bots fill every field; humans never see this one. Answer as though
// it worked — telling a bot it was caught only tells it what to change.
if (trim((string)($in['website'] ?? '')) !== '') mam_ok(['ok' => true]);

$v = mam_faculty_validate_full($in);
if ($v['errors']) mam_fail('validation', 422, ['fields' => $v['errors']]);

$id = mam_faculty_application_save($email, $v, mam_client_ip());
if ($inv) mam_faculty_consume((int)$inv['id']);     // single-use: this link is now dead
// The admissions model (schema v115): this application's header, choices and
// people, beside the old row. Dual-write: logged, never fails the submission.
try { mam_adm_capture('instructor_applications', (int) $id); }
catch (Throwable $e) { mam_log('warn', 'admission_capture_failed', ['table' => 'instructor_applications', 'err' => $e->getMessage()]); }

mam_after_response(function () use ($email, $v, $id) {
    // The console's Faculty applications screen (the old ?v=users#faculty link
    // named a retired view and an anchor nothing drew).
    $adminUrl = rtrim((string)mam_env('APP_URL', 'https://academy.mamcentre.org'), '/') . '/admin/console.php?v=faculty&app=' . (int) $id;
    $notify = (string)mam_env('NOTIFY_EMAIL', mam_env('MAIL_FROM', ''));
    $name = (string)$v['data']['full_name'];

    if ($notify) {
        $rows = '';
        foreach (['full_name' => 'Name', 'disciplines' => 'Teaches', 'experience_years' => 'Years',
                  'qualifications' => 'Qualifications', 'location' => 'Location', 'phone' => 'Phone',
                  'weekly_hours' => 'Hours/week', 'earliest_start' => 'Can start', 'links' => 'Links',
                  'cv_url' => 'CV', 'headshot_url' => 'Headshot'] as $k => $label) {
            $val = (string)($v['data'][$k] ?? '');
            if ($val !== '') $rows .= "<tr><td style='padding:4px 10px 4px 0;color:#A89682'>$label</td><td style='padding:4px 0;color:#1A120B'>" . htmlspecialchars($val) . "</td></tr>";
        }
        // Referees are listed so the panel can take them up — the OUTCOME is
        // recorded in vetting_records by whoever does, never from this email.
        $refs = '';
        foreach ($v['referees'] as $r) {
            $refs .= '<li>' . htmlspecialchars($r['name'])
                . ($r['relationship'] ? ' — ' . htmlspecialchars($r['relationship']) : '')
                . ($r['organisation'] ? ', ' . htmlspecialchars($r['organisation']) : '')
                . ($r['email'] ? ' &middot; ' . htmlspecialchars($r['email']) : '')
                . ($r['phone'] ? ' &middot; ' . htmlspecialchars($r['phone']) : '')
                . '</li>';
        }
        mam_send($notify, '[MAM Faculty] Application — ' . $name,
            mam_email_layout(['header' => 'MAM ACADEMY', 'preheader' => 'New instructor application received.',
                'reason' => 'You received this because a prospective instructor completed the faculty application form.',
                'body' => "<h2 style='font-family:Georgia,serif;margin:0 0 12px;font-size:20px'>Instructor application #{$id}</h2>"
                    . "<p style='margin:0 0 10px'>From <strong>" . htmlspecialchars($email) . "</strong></p>"
                    . "<table style='font-size:14px;border-collapse:collapse'>$rows</table>"
                    . ($refs ? "<p style='margin:14px 0 4px;font-weight:700'>Referees to take up</p><ul style='margin:0;padding-left:18px;font-size:14px'>$refs</ul>" : '')
                    . "<p style='margin:12px 0 0;white-space:pre-wrap'>" . nl2br(htmlspecialchars(mb_substr((string)$v['data']['bio'], 0, 1200))) . "</p>"
                    . mam_email_button($adminUrl, 'Review in admin')]),
            'faculty_application', true, ['reply_to' => $email]);
    }

    /* THE POLICY THEY JUST AGREED TO.
       The form asks every candidate to tick "I have read and agree to abide by
       the Academy's child-protection and code-of-conduct policies"; until now
       the academy never sent them one, so the tick was a consent to a document
       the person had not been given. It goes out stamped with the name they
       typed and the date, and stays readable at /api/policy/<reference>.
       Sent BEFORE the interview mail so the two arrive in the order they are
       referred to, and best-effort like every other message in this block — a
       policy that failed to send must never lose the application. */
    mam_send($email, MAM_POLICY_INSTRUCTOR_TITLE,
        mam_email_policy_instructor($name, 'FAC-' . $id,
            rtrim((string)mam_env('APP_URL', 'https://academy.mamcentre.org'), '/') . '/api/policy/FAC-' . $id),
        'faculty_policy', true);

    mam_send($email, 'Your MAM Academy instructor application (FAC-' . $id . ')',
        mam_email_layout(['header' => 'MAM ACADEMY', 'preheader' => 'Your application is with the faculty panel — we will email you a time to meet.',
            'reason' => 'You received this because you submitted an instructor application to MAM Academy.',
            'body' => "<h2 style='font-family:Georgia,serif;margin:0 0 12px;font-size:20px'>Thank you, " . htmlspecialchars($name) . "</h2>"
                . "<p style='margin:0 0 10px'>Your instructor application (reference <strong>FAC-{$id}</strong>) is with our faculty panel. The panel meets every candidate before an offer, and <strong>we will email you a time for your interview</strong>. There is nothing to book.</p>"
                . "<p style='margin:0 0 10px;font-size:14px;color:#6B5B49'>Because you would be teaching children, an offer follows safer-recruitment checks: we take up both references and confirm your clearances before any teaching begins.</p>"
                . "<p style='margin:0 0 10px;font-size:14px;color:#6B5B49'>We have also sent you the <strong>" . htmlspecialchars(MAM_POLICY_INSTRUCTOR_TITLE) . "</strong> in a separate email — the policy you agreed to when you applied. Please keep it.</p>"
                . mam_adm_email_status_block_for('instructor_applications', (int) $id)]),
        'faculty_application_ack', true);
});

mam_ok(['ok' => true, 'reference' => 'FAC-' . $id]);
