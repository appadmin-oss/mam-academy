<?php
/**
 * Admin-editable runtime settings (key/value), with safe fallbacks.
 *
 * Why this exists: programme prices, the online surcharge, the registration
 * fee and the store shipping flat-rate used to be hardcoded in PHP (and
 * mirrored by hand into assets/js/config.js). That meant a price change was a
 * code edit + redeploy. These now live in a `settings` table the admin can
 * edit from /admin/?v=settings, and the server reads them at charge time so
 * they're authoritative.
 *
 * Resilience: the table may not exist yet on a freshly-pointed MySQL database
 * that hasn't run migrations. Every read therefore falls back to the caller's
 * default, so the site keeps charging the correct shipped-default price instead
 * of 500-ing. Values are cached per-request (one SELECT) — admin saves bust the
 * cache implicitly because they happen on a separate request.
 */
declare(strict_types=1);

/** Mutable holder for the per-request settings cache, so mam_setting_set() can
 *  keep it consistent after a write (set-then-read returns the new value). */
function &mam_settings_cache(): ?array {
    static $cache = null;
    return $cache;
}

/** Load all settings once per request. Returns [] if the table isn't there. */
function mam_settings_all(): array {
    $cache = &mam_settings_cache();
    if ($cache !== null) return $cache;
    $cache = [];
    try {
        foreach (mam_db_all('SELECT skey, svalue FROM settings') as $row) {
            $cache[(string)$row['skey']] = $row['svalue'];
        }
    } catch (Throwable $e) {
        // Table missing / DB behind on migrations — fall back to defaults.
        mam_log('info', 'settings_table_unavailable', ['err' => $e->getMessage()]);
    }
    return $cache;
}

/**
 * Read one setting. Returns the stored value (string) or $default when the key
 * is unset/blank. Numeric callers should cast the result themselves.
 */
function mam_setting(string $key, $default = null) {
    $all = mam_settings_all();
    if (!array_key_exists($key, $all)) return $default;
    $v = $all[$key];
    if ($v === null || $v === '') return $default;
    return $v;
}

/**
 * A setting, falling back to the default REGISTERED in mam_settings_schema().
 *
 * mam_setting() only knows the default the caller passes it, so a freshly
 * registered setting reads as empty until somebody opens the admin form and
 * saves — the shipped default in the schema is never consulted. That is fine for
 * settings whose absence means "off", and wrong for ones that carry content (the
 * ID card's "if found" details print blank on every card until saved). Use this
 * where the schema default IS the intended value.
 */
function mam_setting_or_default(string $key, $fallback = '') {
    $v = mam_setting($key, null);
    if ($v !== null && $v !== '') return $v;
    foreach (mam_settings_schema() as $row) {
        if (($row[1] ?? null) === $key) {
            $d = $row[3] ?? null;
            if ($d !== null && $d !== '') return $d;
            break;
        }
    }
    return $fallback;
}

/** Typed convenience reader for the many numeric settings. */
function mam_setting_num(string $key, float $default): float {
    $v = mam_setting($key, null);
    return is_numeric($v) ? (float)$v : $default;
}

/** The academy's receiving bank account — one source of truth for the invoice
 *  and every bank-transfer instruction (apply, book, tuition, store checkout). */
function mam_bank_details(): array {
    return [
        'bank'           => (string)mam_setting('invoice_bank_name', 'GTBank'),
        'account_name'   => (string)mam_setting('invoice_account_name', 'The Just Folks Limited'),
        'account_number' => (string)mam_setting('invoice_account_number', '0117579643'),
    ];
}

/** A one-line bank-transfer instruction for a given reference + optional amount. */
function mam_bank_instructions(string $reference, ?string $amountLabel = null): string {
    $b = mam_bank_details();
    $amt = $amountLabel ? ('Transfer ' . $amountLabel . ' to ') : 'Transfer to ';
    return $amt . $b['account_name'] . ' — ' . $b['bank'] . ', account ' . $b['account_number']
         . '. Use reference ' . $reference . ' as the narration, then email proof to '
         . (string)mam_env('NOTIFY_EMAIL', 'academy@mamcentre.org') . '. We confirm within 24 hours.';
}

/**
 * Persist one setting (upsert). Caller is responsible for auth + CSRF. Values
 * are stored as strings; reads cast as needed. Safe across SQLite + MySQL via
 * mam_db_upsert.
 */
function mam_setting_set(string $key, $value): void {
    mam_db_upsert(
        'settings',
        ['skey' => $key, 'svalue' => (string)$value, 'updated_at' => date('Y-m-d H:i:s')],
        ['skey'],
        ['svalue' => (string)$value, 'updated_at' => date('Y-m-d H:i:s')]
    );
    // Keep the per-request cache consistent so a later read sees the new value.
    $cache = &mam_settings_cache();
    if (is_array($cache)) $cache[$key] = (string)$value;
}

/**
 * Whether a setting is a QUANTITY (stored as a number) rather than text, from its shipped default.
 * A numeric-looking default with a leading zero is an identifier — a bank account number,
 * '0117579643' — and stored as a number it loses the zero: every invoice then printed an account
 * that does not exist. One predicate, read by the save handler and the console's form alike.
 */
function mam_setting_is_quantity($default): bool {
    if (!is_numeric($default)) return false;
    return !(is_string($default) && preg_match('/^0\d/', $default));
}

/**
 * Settings groups that have their OWN block, with its own validation, instead of
 * the generic Settings form: the generic form neither shows nor saves them (it
 * writes every key it is sent, and resets a missing key to its default — so a
 * group edited elsewhere must be left out of BOTH). Group => where it is edited.
 */
const MAM_SETTINGS_OWN_BLOCK = ['Admissions policy' => 'settings#adm-policy', 'Admission letters' => 'letters', 'Video analysis' => 'settings#video-analysis'];

/** mam_settings_schema() without the groups edited in their own block (MAM_SETTINGS_OWN_BLOCK). */
/** A settings group's address on the Settings screen ("Fees & surcharges" → "fees-surcharges"). */
function mam_settings_group_slug(string $group): string {
    return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($group)), '-');
}

/**
 * Where each group sits on the Settings home, so the office finds a setting by
 * what it is about rather than scrolling one long form. A group not named here
 * is listed under Other, so a new group is never hidden.
 */
const MAM_SETTINGS_AREAS = [
    'Money'           => ['Level base prices (USD)', 'Programme pricing (USD)', 'Programme adjustments', 'Programme pricing (legacy)',
                          'Fees & surcharges', 'Invoice', 'Currency', 'Scholarship', 'Store'],
    'Teaching'        => ['Academy (LMS)', 'Online classes', 'Check-in', 'Rescheduling', 'Accountability', 'Summer Programme', 'ID Cards'],
    'People & safety' => ['Safeguarding', 'Faculty', 'Data protection', 'Notifications'],
    'Services'        => ['CDN (Cloudinary)'],
];

function mam_settings_schema_generic(): array {
    return array_values(array_filter(mam_settings_schema(), static fn($r) => !isset(MAM_SETTINGS_OWN_BLOCK[$r[0]])));
}

/** The shipped default of one registered setting, or $fallback. The ONE place defaults live. */
function mam_setting_default(string $key, $fallback = null) {
    foreach (mam_settings_schema() as $row) if (($row[1] ?? null) === $key) return $row[3];
    return $fallback;
}

/**
 * The canonical list of admin-editable settings with their shipped defaults,
 * labels, groups and input hints. Single source for: seeding, the admin form,
 * and the public /api/config/public endpoint. Keep keys stable.
 */
function mam_settings_schema(): array {
    return [
        // group, key, label, default, suffix
        // Level base prices — the single source from which every programme price
        // is derived (Standard = 1×, Certified = 2×, Grand = 3× − discount).
        ['Level base prices (USD)', 'price_level_precert',      'Pre-Certificate base',  120, '$'],
        ['Level base prices (USD)', 'price_level_cert',         'Certificate base',      130, '$'],
        ['Level base prices (USD)', 'price_level_prediploma',   'Pre-Diploma base',      160, '$'],
        ['Level base prices (USD)', 'price_level_diploma',      'Diploma base',          180, '$'],
        // Standalone / flat programmes — not level-based.
        ['Programme pricing (USD)', 'price_crash',              'Crash Programme (flat)', 70, '$'],
        ['Programme pricing (USD)', 'price_meta_order',         'MetaMusic Order',        60, '$'],
        // Certified compulsory-courses fee (Rhythm&Pitch, Theory, Performance,
        // Meta Music) — added on top of the level base.
        ['Programme pricing (USD)', 'compulsory_fee_usd',       'Compulsory courses fee (Certified)', 120, '$'],
        // Grand = 3×base − this discount.
        ['Programme adjustments',   'grand_discount_pct',       'Grand discount', 13, '%'],
        // Legacy flat programme prices — drive the current form/charging until
        // the level-based form rebuild lands; then these can be retired.
        ['Programme pricing (legacy)', 'price_certified_musician', 'Certified Musician (legacy flat)', 230, '$'],
        ['Programme pricing (legacy)', 'price_grand_musician',     'Grand Musician (legacy flat)',     310, '$'],
        ['Fees & surcharges',       'online_surcharge_pct',     'Online surcharge',       20, '%'],
        ['Fees & surcharges',       'registration_fee_usd',     'Registration fee',        5, '$'],
        ['Store',                   'store_shipping_flat_usd',  'Store shipping (flat, physical goods)', 5, '$'],
        // Invoice / bank transfer — the academy's receiving account, shown on the
        // invoice AND every bank-transfer instruction (apply, book, tuition, store).
        ['Invoice',                 'invoice_bank_name',        'Bank name', 'GTBank', ''],
        ['Invoice',                 'invoice_account_name',     'Bank account name', 'The Just Folks Limited', ''],
        ['Invoice',                 'invoice_account_number',   'Bank account number', '0117579643', ''],
        ['Invoice',                 'invoice_finance_name',     'Finance signatory name', 'Anuoluwapo O. Ogunbanjo', ''],
        // Application invoice lifecycle (auto-invoice when due, expire when overdue).
        ['Invoice',                 'invoice_auto',             'Auto-invoice & auto-expire unpaid applications (1=on, 0=off)', 1, ''],
        ['Invoice',                 'invoice_due_days',         'Days after submission to send the auto-invoice reminder', 3, 'days'],
        ['Invoice',                 'invoice_expiry_days',      'Days after submission an unpaid application expires (restart required)', 14, 'days'],
        ['Currency',                'fx_auto',                  'Auto-update USD→NGN from live rate API (1=on, 0=off)', 1, ''],
        ['Currency',                'usd_to_ngn',               'USD → NGN fallback rate (used when live FX is off/unreachable)', 1500, '₦'],
        // Scholarship CTA shown in emails (the website reads its own copy from
        // assets/js/config.js → scholarship). Set enabled to 0 to hide it.
        ['Scholarship',             'scholarship_enabled',      'Show scholarship CTA in emails (1=on, 0=off)', 1, ''],
        ['Scholarship',             'scholarship_url',          'Scholarship application URL', 'https://academy.mamcentre.org/scholarship', ''],
        // LMS — course-registration policy. 0 = pending review (admin approves +
        // assigns an instructor); 1 = students self-enrol straight into active.
        ['Academy (LMS)',           'lms_auto_approve',         'Auto-approve course additions (1=on, 0=manual review)', 0, ''],
        ['Academy (LMS)',           'lms_pass_mark',            'Pass mark for course results', 50, '%'],
        ['Academy (LMS)',           'lms_auto_promote',         'Auto-advance a passed course to the next level on completion (1=on, 0=manual)', 0, ''],
        ['Academy (LMS)',           'lesson_plans_since',       'Lesson plans are needed for classes from this date (YYYY-MM-DD; empty = not yet)', '', ''],
        ['Academy (LMS)',           'lesson_plan_reviewer_id',  'Who reviews lesson plans (a user number; 0 = anyone with the curriculum permission)', 0, ''],
        // Paid class rescheduling (LMS 2.0 Part C). Off by default — the feature
        // and its endpoints stay inert until enabled here.
        ['Rescheduling',            'reschedule_enabled',          'Enable paid class rescheduling (1=on, 0=off)', 0, ''],
        ['Rescheduling',            'reschedule_fee_usd',          'Reschedule fee', 10, '$'],
        ['Rescheduling',            'reschedule_fee_mode',         'Fee basis (per_session or per_request)', 'per_session', ''],
        ['Rescheduling',            'reschedule_free_per_term',    'Free reschedules per student per cohort', 1, ''],
        ['Rescheduling',            'reschedule_max_per_term',     'Max reschedules per student per cohort', 3, ''],
        ['Rescheduling',            'reschedule_window_hours',     'Minimum lead time before a session to allow rescheduling', 24, 'hrs'],
        ['Rescheduling',            'reschedule_payment_expiry_hours', 'Hours an unpaid request stays open before it expires', 24, 'hrs'],
        ['Rescheduling',            'reschedule_approval_required','Require instructor approval before applying (1=on, 0=auto-apply)', 1, ''],
        // NGG-style student check-in (LMS 2.0). Self check-in on by default;
        // geofence off until an admin sets a centre location.
        ['Check-in',                'checkin_self_enabled',        'Allow students to self check-in (1=on, 0=off)', 1, ''],
        ['Check-in',                'checkin_open_before_min',     'Minutes before a session that check-in opens', 30, 'min'],
        ['Check-in',                'checkin_late_grace_min',      'Grace period after start before a check-in counts as late', 10, 'min'],
        ['Check-in',                'checkin_geofence_enabled',    'Require students to be on-site to check in (1=on, 0=off)', 0, ''],
        ['Check-in',                'checkin_geofence_lat',        'Centre latitude for the geofence', '', ''],
        ['Check-in',                'checkin_geofence_lng',        'Centre longitude for the geofence', '', ''],
        ['Check-in',                'checkin_geofence_radius_m',   'Geofence radius', 200, 'm'],
        ['Check-in',                'program_total_weeks',         'Programme length for the check-in dashboard (fallback)', 12, 'weeks'],
        // Punctuality accountability (PDF §13-15). Off by default — turning it
        // on records (does not auto-charge) a fee on late check-ins.
        // ── Safeguarding (Child Rights Act 2003 s.2(2); Lagos State Safeguarding
        //    and Child Protection Policy 2016). The MODE is configurable; WHICH
        //    checks are required is not — see MAM_VETTING_REQUIRED.
        ['Safeguarding',            'safeguarding_gate_mode',      'Vetting gate: off | warn | enforce. `enforce` blocks assigning an uncleared instructor to a minor.', 'warn', ''],
        ['Safeguarding',            'safeguarding_unknown_age_is_minor', 'Treat a student of unknown age as a minor for safeguarding (1=yes)', 1, ''],
        ['Safeguarding',            'safeguarding_officer_user_id', 'Designated Safeguarding Officer (user id) — required by the Lagos policy', 0, ''],
        ['Safeguarding',            'safeguarding_policy_url',     'Published child-protection policy URL', '', ''],
        // ── Faculty recruitment. Open applications publish /instructor-apply to
        //    anyone; turning this off restores the v36 invite-only flow exactly
        //    (an emailed single-use link remains the only way in). Either way the
        //    panel interviews, and safer-recruitment checks precede any offer.
        ['Faculty',                 'faculty_open_applications',   'Accept instructor applications without an invitation (1=open, 0=invite-only)', 1, ''],
        // ── Data protection (NDPA 2023 / GAID 2025). The statutory deadlines are
        //    constants in dataprotection.php; what is configurable is the
        //    academy's OWN response commitment (the NDPA fixes none), who the DPO
        //    is, and how far the retention sweep is trusted to act.
        ['Data protection',         'dp_officer',                  'Data Protection Officer (name and contact) — published in the privacy notice', '', ''],
        ['Data protection',         'dp_request_days',             'Days the academy commits to answering a rights request in (the NDPA sets no deadline; 30 is the professional expectation)', 30, 'days'],
        ['Data protection',         'identity_copy_mode',          'Identity copy (people, accounts, usernames, guardianships) in the nightly job: off | report | apply. `report` runs it and rolls it back, so you see the counts and nothing is written; `apply` writes. Nothing is ever merged or deleted by it — ambiguity goes to Identity review.', 'report', ''],
        ['Data protection',         'admission_copy_mode',         'Admissions copy (every application into the one admissions model) in the nightly job: off | report | apply. `report` runs it and rolls it back, so you see the counts and nothing is written; `apply` writes. It never writes the old tables, merges, closes or emails — a possible duplicate goes to the review queue on Admissions → Applications → All.', 'report', ''],
        ['Data protection',         'dp_retention_mode',           'Retention sweep: off | report | enforce. `report` counts and audits; only `enforce` deletes.', 'report', ''],
        ['Data protection',         'dp_log_retention_days',       'Days of application log files (api/logs) to keep. A log line holds an IP and a user agent, so it is personal data; the same off|report|enforce mode gates the sweep.', 90, 'days'],
        ['Data protection',         'backup_max_age_hours',        'Warn when the newest database snapshot is older than this. The backup job stopping silently is the failure this catches.', 36, 'hours'],
        ['Data protection',         'backup_keep_days',            'Days of snapshots to keep. Each is a full copy of every table and every uploaded photograph; the newest is never deleted whatever its age.', 30, 'days'],
        ['Data protection',         'dp_ndpc_registration',        'NDPC registration reference, once registered', '', ''],
        ['Accountability',          'late_charge_enabled',         'Charge STUDENTS for late arrival (1=on, 0=off). Off = lateness is recorded, no money owed.', 0, ''],
        ['Accountability',          'late_charge_student_usd',     'Student late-arrival charge', 1, '$'],
        // Separate from the student flag on purpose: a deduction from an
        // instructor's pay is a wage deduction, and Nigeria's Labour Act s.5(1)
        // restricts fines against wages. Leave off unless counsel has advised
        // otherwise for your instructors' employment status.
        ['Accountability',          'late_charge_instructor_enabled', 'Charge INSTRUCTORS for lateness (1=on, 0=off). Leave off without legal advice — see Labour Act s.5(1).', 0, ''],
        ['Accountability',          'late_charge_instructor_usd',  'Instructor lateness accountability amount', 2, '$'],
        // Academic email engine (PDF §28). Off by default — turning it on sends
        // pre-class/attendance/late/absence/weekly emails to students & parents.
        ['Notifications',           'academic_emails_enabled',     'Send academic emails (pre-class, attendance, late, weekly) (1=on, 0=off)', 0, ''],
        // CDN (Cloudinary) — image delivery and headshot uploads.
        // cloudinary_cloud_name:    your Cloudinary cloud name (e.g. "mam-academy").
        //   When set, every public <img> on the site is served via Cloudinary's
        //   /image/fetch/ pipeline (f_auto + q_auto), saving bandwidth and serving
        //   WebP/AVIF to browsers that support it. Leave blank to disable the CDN.
        // cloudinary_upload_preset: an UNSIGNED upload preset from Cloudinary →
        //   Settings → Upload → "Upload presets" (mode = Unsigned, allowed formats
        //   = jpg,png,webp, folder restriction = mam-academy/headshots).
        //   When set, the apply form and portal photo tab upload directly from the
        //   applicant's browser to Cloudinary, and the returned URL is saved as
        //   applications.headshot_url / users.avatar_url. Leave blank to disable
        //   in-browser headshot upload (staff can request photos manually).
        ['CDN (Cloudinary)',        'cloudinary_cloud_name',    'Cloudinary cloud name (e.g. mam-academy)', '', ''],
        ['CDN (Cloudinary)',        'cloudinary_upload_preset', 'Unsigned upload preset for headshots (create in Cloudinary → Upload → Presets)', '', ''],
        // Optional. Leave BLANK unless your unsigned preset explicitly allows a
        // folder override — sending one otherwise makes Cloudinary reject the upload.
        ['CDN (Cloudinary)',        'cloudinary_folder',        'Optional Cloudinary folder (blank = use the preset\'s own folder)', '', ''],
        // ── Summer Programme ───────────────────────────────────────────────────
        // Dates use YYYY-MM-DD format. The chooser appears on /apply when today
        // is within [summer_app_open, summer_app_close]. The form is live within
        // that same window. summer_session_* are the actual programme run dates,
        // shown to applicants on /summer. Age limits are inclusive; set max to 0
        // to impose no upper bound.
        // ── ID cards ───────────────────────────────────────────────────────────
        // Printed on the BACK of every ID card (partials/id-card-face.php). Kept as
        // settings, not constants: a card sits in a student's pocket for a year, so
        // the "if found" details must be changeable without a deploy.
        // Validity is per card KIND: a summer camp badge and a year-round student
        // card have genuinely different lifetimes. Stamped onto the row at mint, so
        // changing these affects cards issued AFTERWARDS, never one already printed.
        ['ID Cards', 'card_validity_months',        'Student card validity', 12, 'months'],
        ['ID Cards', 'summer_card_validity_months', 'Summer programme card validity', 2, 'months'],
        ['ID Cards', 'card_expiry_warn_days',       'Warn this many days before a card expires', 14, 'days'],
        ['ID Cards', 'card_found_tel',   'Phone printed on the back of ID cards ("If found …")', '+234-704-444-6517', ''],
        ['ID Cards', 'card_found_email', 'Email printed on the back of ID cards', 'mailmamcentre@gmail.com', ''],
        ['ID Cards', 'card_found_url',   'Website printed on the back of ID cards', 'https://academy.mamcentre.org', ''],

        // Admission letters (admission-letters.php): who signs them. A letter
        // freezes the signatory it was issued with; changing these changes the
        // NEXT letter only. Unset, a letter is signed "The Admissions Office".
        // The signature image is uploaded on the Letters screen.
        ['Admission letters', 'letters_signatory_name',     'Signatory name printed on admission letters', '', ''],
        ['Admission letters', 'letters_signatory_position', 'Signatory position (printed as “[Position], MAM Academy”)', '', ''],
        // Per kind of letter (owner, 2026-11-30): blank = the default signatory above.
        ['Admission letters', 'letters_signatory_name_offer',             'Offer letters: signatory name (blank = the default)', '', ''],
        ['Admission letters', 'letters_signatory_position_offer',         'Offer letters: signatory position', '', ''],
        ['Admission letters', 'letters_signatory_name_place_confirmed',   'Place-confirmed letters: signatory name (blank = the default)', '', ''],
        ['Admission letters', 'letters_signatory_position_place_confirmed', 'Place-confirmed letters: signatory position', '', ''],
        ['Admission letters', 'letters_signatory_name_award',             'Scholarship award letters: signatory name (blank = the default)', '', ''],
        ['Admission letters', 'letters_signatory_position_award',         'Scholarship award letters: signatory position', '', ''],
        // Owner, 2026-11-30: scholarship awards get a letter, on by default.
        ['Admission letters', 'letters_scholarship_awards', 'Send a letter with a scholarship award (1=on, 0=off)', 1, ''],
        // Owner, 2026-11-30: the place-confirmed letter waits for the money.
        ['Admission letters', 'letters_confirm_on', 'When the place-confirmed letter is issued: payment | acceptance. Payment: when the acceptance deposit settles (online, or an office payment after its second check)', 'payment', ''],

        // The admissions policy (admission-decide.php, owner's answers of
        // 2026-11-30: "industry standard, configurable"). Edited in its own block
        // on the Settings screen (adm_policy_save validates and audits each
        // change), not in the generic form — see MAM_SETTINGS_OWN_BLOCK.
        ['Admissions policy', 'admissions_offer_days', 'Days an offer is held for the family to answer', 14, 'days'],
        ['Admissions policy', 'admissions_accept_deposit', 'What accepting an offer needs paid: none | first_instalment | percent | fixed', 'first_instalment', ''],
        ['Admissions policy', 'admissions_deposit_instalments', 'Instalments the placement fee is split into (1 = paid in full)', 1, ''],
        ['Admissions policy', 'admissions_deposit_percent', 'Deposit as a percentage of the tuition', 25, '%'],
        ['Admissions policy', 'admissions_deposit_fixed', 'Deposit as a fixed amount', 100, '$'],
        ['Admissions policy', 'admissions_deposit_grace_days', 'Days after the reply-by date to pay the deposit', 7, 'days'],
        ['Admissions policy', 'admissions_release_two_person', 'A second admissions person releases a decision (1=on, 0=off)', 0, ''],
        ['Summer Programme', 'summer_prog_name',          'Programme name shown on all pages', 'MAM Summer Music Camp', ''],
        ['Summer Programme', 'summer_tagline',             'Short tagline (one sentence)', '', ''],
        ['Summer Programme', 'summer_description',         'Full description paragraph shown on /summer', '', ''],
        ['Summer Programme', 'summer_highlights',          'Key programme highlights, one per line (displayed as bullet points)', '', ''],
        ['Summer Programme', 'summer_disciplines',         'Disciplines / instruments offered, one per line', '', ''],
        ['Summer Programme', 'summer_session_start',       'Session start date (YYYY-MM-DD) — the actual programme dates', '', ''],
        ['Summer Programme', 'summer_session_end',         'Session end date (YYYY-MM-DD)', '', ''],
        ['Summer Programme', 'summer_app_open',            'Applications open date — chooser appears on /apply from this date (YYYY-MM-DD)', '', ''],
        ['Summer Programme', 'summer_app_close',           'Applications close date (YYYY-MM-DD)', '', ''],
        ['Summer Programme', 'summer_min_age',             'Minimum age in years (inclusive)', '8', ''],
        ['Summer Programme', 'summer_max_age',             'Maximum age in years (inclusive) — set 0 for no upper limit', '18', ''],
        ['Summer Programme', 'summer_fee',                 'Programme fee', '0', '$'],
        ['Summer Programme', 'summer_capacity',            'Maximum participants per discipline — also sets the SUMMER-<year> cohort capacity; 0 means unlimited', '0', ''],
        ['Summer Programme', 'summer_location',            'Location / venue name', '', ''],
        ['Summer Programme', 'summer_contact_email',       'Contact email shown on /summer for enquiries', '', ''],
        ['Summer Programme', 'main_prog_chooser_name',     'Name for the regular admission on the chooser card (e.g. "Full Year Programmes")', 'Full Year Programmes', ''],
        ['Summer Programme', 'main_prog_chooser_desc',     'Short description for the regular admission chooser card', 'Apply to our year-round music academy. Choose your programme, mode, and level.', ''],
        // Online classes (live/lib/live-classes.php, live-record.php). Recording and
        // transcription also need a recorded yes to media consent from EVERY child
        // enrolled in the class (mam_live_capture_ok) — the switch alone is not enough.
        ['Online classes', 'live_recording_enabled',      'Allow teachers to record online classes (1=on, 0=off)', 0, ''],
        ['Online classes', 'live_transcription_enabled',  'Allow live transcription of online classes (1=on, 0=off)', 0, ''],
        ['Online classes', 'live_chat_minors',            'Academy default: public chat in classes with children (1=on, 0=off). A class\'s teacher may choose otherwise for their class; private chat is always off', 0, ''],
        ['Online classes', 'live_screenshare_students',   'Academy default: students may share their screen (1=on, 0=off). A class\'s teacher may choose otherwise for their class; staff always can', 0, ''],
        // Video analysis (learning/lib/video-analysis.php): observations for a
        // teacher, never a score. Edited in its own Settings block
        // (video_analysis_save); the worker secret is NOT a schema setting and
        // is never sent to a page.
        ['Video analysis', 'video_analysis_enabled',          'Analyse performance recordings (1=on, 0=off)', 0, ''],
        ['Video analysis', 'video_analysis_worker_host',      'Where the worker runs: oracle | google_cloud_run | own', 'oracle', ''],
        ['Video analysis', 'video_analysis_transcribe',       'Speech transcription, for screening teach-backs only: off | local | groq', 'local', ''],
        ['Video analysis', 'video_analysis_show_student',     'Show the observations to the student and their guardian too (1=on, 0=off)', 0, ''],
        ['Video analysis', 'video_analysis_max_minutes',      'Longest recording analysed', 15, 'minutes'],
        ['Video analysis', 'video_analysis_max_mb',           'Largest recording analysed', 300, 'MB'],
        ['Video analysis', 'video_analysis_job_timeout_min',  'How long a worker may hold one job', 20, 'minutes'],
        ['Video analysis', 'video_analysis_max_attempts',     'Attempts before a job is marked failed', 3, ''],
    ];
}
