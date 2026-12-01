<?php
/**
 * Module manifest: admissions.
 *
 * Getting in: student, scholarship and faculty applications, Auditer placement, completing an enrolment, the funnel and referrals.
 *
 * `libs` lists this module's files in api/modules/admissions/lib/, in load order.
 * `depends` names the modules this one calls. A call to a module not named
 * here fails test_module_boundaries.php, so new coupling is a deliberate
 * edit to this line. See api/modules/README.md.
 */
declare(strict_types=1);

return [
    'name'    => 'admissions',
    'depends' => ['academics', 'comms', 'finance', 'identity', 'integrations', 'kernel', 'safeguarding'],
    'libs'    => [
        'admissions',
        'scholarship',
        'faculty',
        'auditer',
        'enrol-complete',
        'decisions',
        // The admissions model (schema v115): one header per application across
        // every kind, the stage machine, decisions, notices, the status view;
        // the one conversion writer; and the copy with its review queue.
        'admission-model',
        'admission-convert',
        'admission-copy',
        // The guided decision (schema v117): readiness, the stage stepper, the
        // moves allowed from here, the family's answer to an offer, its expiry.
        'admission-decide',
        // The admissions policy (schema v119): the owner's answers — the
        // acceptance deposit, an intake's reply-by date, the second person who
        // releases, and scheduled batch releases.
        'admission-policy',
        // Admission letters (schema v118): the register, the frozen text, the
        // tokens and the verify code, the QR, and the PDF drawn with FPDF.
        'admission-letters',
        'letter-qr',
        'letter-pdf',
        'funnel',
        'referrals',
    ],
];
