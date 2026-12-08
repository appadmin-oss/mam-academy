<?php
/** Staff & vetting — suitability evidence. References and dates only. */
declare(strict_types=1);
/** @var array $d */
$s = $d['summary'] ?? [];
$mode = (string) ($d['mode'] ?? 'warn');
$required = (array) ($d['required'] ?? []);
?>
<?php ac_head('Staff & vetting',
    'Suitability evidence for everyone who teaches a child · references and dates only'); ?>

<?php ac_kpis([
    ['label' => 'Instructors', 'value' => (string) count($d['instructors'] ?? []), 'note' => 'on the books'],
    ['label' => 'Cleared for minors', 'value' => (string) (int) ($s['cleared'] ?? 0), 'note' => 'full record held'],
    ['label' => 'Need action', 'value' => (string) (int) ($s['needs_action'] ?? 0),
     'tone' => (int) ($s['needs_action'] ?? 0) > 0 ? 'bad' : '', 'note' => 'missing a required check'],
    ['label' => 'Lapsing soon', 'value' => (string) (int) ($s['expiring_soon'] ?? 0),
     'tone' => (int) ($s['expiring_soon'] ?? 0) > 0 ? 'warn' : '', 'note' => 'validity is derived from the date'],
]); ?>

<?php ac_card_open('The gate', '', ac_pill(strtoupper($mode), $mode === 'enforce' ? 'good' : ($mode === 'off' ? 'bad' : 'warn'))); ?>
  <div class="ac-cardbody">
    <p class="ac-note"><strong>Warn</strong> records every gap and still lets an assignment through — the right
    setting while the records the academy already holds on paper are being loaded, and the wrong one to stay in.
    <strong>Enforce</strong> refuses to assign an uncleared instructor to any class containing a child, which is the
    target state. <strong>Off</strong> checks nothing and suits an academy that teaches no children.</p>
    <?php ac_form('safeguarding_mode', 'vetting'); ?>
      <div class="ac-inline ac-mt">
        <label class="ac-field ac-w-md"><span class="ac-label">Mode</span>
          <select class="ac-select" name="mode">
            <?php foreach (['off' => 'Off', 'warn' => 'Warn', 'enforce' => 'Enforce'] as $k => $label): ?>
              <option value="<?= ac_h($k) ?>" <?= $mode === $k ? 'selected' : '' ?>><?= ac_h($label) ?></option>
            <?php endforeach; ?>
          </select></label>
        <button type="submit" class="ac-btn ac-btn--primary">Save the mode</button>
        <?php if ((int) ($s['needs_action'] ?? 0) > 0): ?>
          <span class="ac-hint">Switching to Enforce with <?= (int) ($s['needs_action'] ?? 0) ?> gap<?= (int) ($s['needs_action'] ?? 0) === 1 ? '' : 's' ?>
          open would refuse those instructors on any class containing a child.</span>
        <?php endif; ?>
      </div>
    <?php ac_form_end(); ?>
  </div>
<?php ac_card_close('An unclear result never fails an enrolment — the student is enrolled and the instructor simply not attached, because "enrolled, awaiting a cleared teacher" is actionable and a refused placement is not. An adult-only cohort is not gated at all; unknown age counts as a minor.'); ?>

<?php ac_card_open('The record', count($d['instructors'] ?? []) . ' instructor' . (count($d['instructors'] ?? []) === 1 ? '' : 's')); ?>
  <?php /* One column per required clearance: wider than a laptop, so it scrolls sideways, and a
     keyboard can only scroll what it can focus (WCAG 2.1.1; axe scrollable-region-focusable). */ ?>
  <div class="ac-tablewrap" tabindex="0" role="region" aria-label="Vetting record, one column per clearance">
    <table class="ac-table">
      <thead>
        <tr><th>Instructor</th>
          <?php foreach ($required as $type): ?>
            <th><?= ac_h(str_replace('_', ' ', (string) $type)) ?></th>
          <?php endforeach; ?>
          <th>Clearance</th></tr>
      </thead>
      <tbody>
        <?php if (!($d['instructors'] ?? [])): ?>
          <?php ac_table_empty(count($required) + 2, 'No instructor accounts.'); ?>
        <?php else: foreach ($d['instructors'] as $i):
          $have = [];
          foreach ((array) ($i['records'] ?? []) as $rec) $have[(string) $rec['clearance_type']] = $rec;
          $g = $i['gate'] ?? null; ?>
          <tr>
            <td><div class="ac-strong"><?= ac_h((string) $i['name']) ?></div>
                <div class="ac-sub"><?= ac_h((string) $i['email']) ?></div></td>
            <?php foreach ($required as $type):
              $rec = $have[(string) $type] ?? null;
              $expires = $rec['expires_on'] ?? null;
              $lapsed = $expires !== null && (string) $expires < date('Y-m-d');
              $soon = $expires !== null && !$lapsed && strtotime((string) $expires) < time() + 90 * 86400; ?>
              <td>
                <?php if (!$rec): ?><?= ac_pill('Missing', 'bad') ?>
                <?php elseif ($lapsed): ?><?= ac_pill('Lapsed', 'bad') ?>
                <?php elseif ($soon): ?><?= ac_pill(mam_console_date((string) $expires, 'M y'), 'warn') ?>
                <?php elseif ($expires): ?><?= ac_pill('to ' . mam_console_date((string) $expires, 'M y'), 'good') ?>
                <?php else: ?><?= ac_pill('Held', 'good') ?><?php endif; ?>
              </td>
            <?php endforeach; ?>
            <td>
              <?php if (!is_array($g)): ?><span class="ac-sub">Unknown</span>
              <?php elseif (!empty($g['ok'])): ?><?= ac_pill('Cleared', 'good') ?>
              <?php else: ?><?= ac_pill('Not cleared', 'bad') ?><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
<?php ac_card_close('The required set is a <strong>constant, not a setting</strong>: an academy able to shorten it would have a gate that certifies nothing. Where a UK instructor holds an Enhanced DBS, that satisfies the criminal-record limb without a Lagos search they cannot obtain — an alternative, not an exemption. Re-recording a check REPLACES it, because the gate asks "is there a current one" and a history of superseded certificate numbers is exactly the sensitive data this avoids accumulating.'); ?>

<?php /* The teacher's desk (instructor-desk.php, v128): what teachers asked for from
   the portal's Availability and Training screens. Deciding books no cover and
   moves no class — the timetable is where that happens. */
$to = (array) ($d['time_off'] ?? []);
$tr = (array) ($d['training'] ?? ['courses' => [], 'bookings' => []]); ?>
<?php ac_card_open('Time off asked for', count($to) . ' waiting'); ?>
  <div class="ac-tablewrap" tabindex="0" role="region" aria-label="Time off waiting for a decision">
    <table class="ac-table">
      <thead><tr><th>Teacher</th><th>Day</th><th>Why</th><th>Classes</th><th>Decide</th></tr></thead>
      <tbody>
        <?php if (!$to): ?>
          <?php ac_table_empty(5, 'Nobody is waiting for an answer.'); ?>
        <?php else: foreach ($to as $t): ?>
          <tr>
            <td><div class="ac-strong"><?= ac_h((string) $t['instructor_name']) ?></div></td>
            <td><?= ac_h(mam_console_date((string) $t['date'], 'D j M Y')) ?></td>
            <td><?= ac_h((string) $t['reason']) ?></td>
            <td><?= $t['classes'] ? ac_pill((string) $t['affect'], 'warn') : '<span class="ac-sub">' . ac_h((string) $t['affect']) . '</span>' ?>
              <?php if ($t['classes']): ?><div class="ac-sub"><?= ac_h(implode(', ', (array) $t['classes'])) ?></div><?php endif; ?></td>
            <td>
              <?php ac_form('time_off_decide', 'vetting', ['id' => (string) (int) $t['id'], 'decision' => 'approved']); ?>
                <button type="submit" class="ac-btn ac-btn--sm ac-btn--primary">Approve</button>
              <?php ac_form_end(); ?>
              <?php ac_form('time_off_decide', 'vetting', ['id' => (string) (int) $t['id'], 'decision' => 'declined']); ?>
                <div class="ac-inline ac-mt">
                  <label class="ac-field ac-w-md"><span class="ac-label">Why not (the teacher reads this)</span>
                    <input class="ac-input" name="note" maxlength="500" required></label>
                  <button type="submit" class="ac-btn ac-btn--sm">Decline</button>
                </div>
              <?php ac_form_end(); ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
<?php ac_card_close('Approving books no cover and moves no class. Arrange cover on the timetable; the teacher is told it is approved and that the office will arrange cover.'); ?>

<div class="ac-cols ac-cols--2">
  <?php ac_card_open('Training on offer', count(array_filter((array) $tr['courses'], fn($c) => (int) $c['active'] === 1)) . ' open'); ?>
    <div class="ac-tablewrap" tabindex="0" role="region" aria-label="Training courses">
      <table class="ac-table">
        <thead><tr><th>Course</th><th>Next date</th><th></th></tr></thead>
        <tbody>
          <?php if (!$tr['courses']): ?>
            <?php ac_table_empty(3, 'No courses yet. Teachers see an empty list until one is added.'); ?>
          <?php else: foreach ($tr['courses'] as $c): ?>
            <tr>
              <td><div class="ac-strong"><?= ac_h((string) $c['title']) ?></div>
                <?php if ($c['detail']): ?><div class="ac-sub"><?= ac_h((string) $c['detail']) ?></div><?php endif; ?></td>
              <td><?= $c['next_on'] ? ac_h(mam_console_date((string) $c['next_on'], 'j M Y')) : '<span class="ac-sub">Any time</span>' ?></td>
              <td><?php if ((int) $c['active'] === 1): ?>
                <?php ac_form('training_course_retire', 'vetting', ['id' => (string) (int) $c['id']]); ?>
                  <button type="submit" class="ac-btn ac-btn--sm">Take off the list</button>
                <?php ac_form_end(); ?>
              <?php else: ?><?= ac_pill('Off the list') ?><?php endif; ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <div class="ac-cardbody">
      <?php ac_form('training_course_save', 'vetting'); ?>
        <div class="ac-grid ac-grid--2">
          <label class="ac-field"><span class="ac-label">Course</span><input class="ac-input" name="title" maxlength="200" required placeholder="e.g. First aid at work"></label>
          <label class="ac-field"><span class="ac-label">Next date (optional)</span><input class="ac-input" type="date" name="next_on"></label>
        </div>
        <label class="ac-field ac-mt"><span class="ac-label">What teachers see under it</span>
          <input class="ac-input" name="detail" maxlength="300" placeholder="e.g. One Saturday · at the Lagos centre"></label>
        <div class="ac-row ac-mt"><button type="submit" class="ac-btn ac-btn--primary">Add the course</button></div>
      <?php ac_form_end(); ?>
    </div>
  <?php ac_card_close('A course a teacher completes is not a vetting record. Record safeguarding training as a check above when the certificate comes in.'); ?>

  <?php ac_card_open('Places asked for', count((array) $tr['bookings']) . ' open'); ?>
    <div class="ac-tablewrap" tabindex="0" role="region" aria-label="Training places asked for">
      <table class="ac-table">
        <thead><tr><th>Teacher</th><th>Course</th><th>Set</th></tr></thead>
        <tbody>
          <?php if (!$tr['bookings']): ?>
            <?php ac_table_empty(3, 'Nobody has asked for a place.'); ?>
          <?php else: foreach ($tr['bookings'] as $b): ?>
            <tr>
              <td><div class="ac-strong"><?= ac_h((string) $b['instructor_name']) ?></div>
                <div class="ac-sub"><?= $b['status'] === 'booked' ? 'Place confirmed' : 'Asked ' . ac_h(mam_console_date((string) $b['created_at'], 'j M')) ?></div></td>
              <td><?= ac_h((string) $b['title']) ?></td>
              <td>
                <?php ac_form('training_booking_set', 'vetting', ['id' => (string) (int) $b['id']]); ?>
                  <div class="ac-inline">
                    <label class="ac-field"><span class="ac-label">Status</span>
                      <select class="ac-select" name="status">
                        <option value="booked" <?= $b['status'] === 'booked' ? 'selected' : '' ?>>Place confirmed</option>
                        <option value="done">Done</option>
                        <option value="cancelled">Cancelled</option>
                      </select></label>
                    <button type="submit" class="ac-btn ac-btn--sm">Save</button>
                  </div>
                <?php ac_form_end(); ?>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  <?php ac_card_close(); ?>
</div>

<div class="ac-cols ac-cols--2">
  <?php ac_card_open('What is stored, and what is not'); ?>
    <div class="ac-cardbody">
      <div class="ac-defs">
        <?php
          ac_def('Stored', 'A reference number, the date it was verified, the issuing body, and where the paper is filed.');
          ac_def('Never stored', 'The content of any check. No certificate scan, no referee\'s words, no search result, no offence data.');
        ?>
      </div>
      <p class="ac-note ac-mt">A system that holds the documents becomes the thing that leaks them.
      Holding the index instead is a smaller promise the academy can actually keep — and under the NDPA this is
      sensitive personal data about the instructor, so a certificate scan in a shared-hosting database is a
      liability, not a control.</p>
    </div>
  <?php ac_card_close(); ?>

  <?php ac_card_open('Designated Safeguarding Officer'); ?>
    <div class="ac-cardbody">
      <?php if ($d['dso'] ?? null): ?>
        <div class="ac-defs">
          <?php
            ac_def('Named officer', ac_h((string) ($d['dso']['name'] ?? '—')));
            ac_def('Contact', ac_h((string) ($d['dso']['email'] ?? '—')));
          ?>
        </div>
      <?php else: ?>
        <?php ac_banner('warn', 'fa-user-shield',
          '<strong>No officer is named.</strong> The policy requires a named person who keeps these records and '
          . 'reports quarterly. A policy with nobody responsible for it is the commonest way this requirement is missed.',
          ''); ?>
      <?php endif; ?>
    </div>
  <?php ac_card_close('Validity is DERIVED from the expiry date, never a stored status column — so a clearance lapsing at midnight reads as lapsed on the next page load rather than the next cron run.'); ?>
</div>

<div class="ac-cols ac-cols--2">
  <?php ac_card_open('Record a check'); ?>
    <div class="ac-cardbody">
      <?php ac_form('vetting_record', 'vetting'); ?>
        <div class="ac-grid ac-grid--2">
          <label class="ac-field"><span class="ac-label">Instructor</span>
            <select class="ac-select" name="instructor_id" required><option value="">Choose…</option>
              <?php foreach ($d['instructors'] ?? [] as $vi): ?><option value="<?= (int) $vi['id'] ?>"><?= ac_h((string) $vi['name']) ?></option><?php endforeach; ?>
            </select></label>
          <label class="ac-field"><span class="ac-label">Check</span>
            <select class="ac-select" name="clearance_type" required>
              <?php foreach ($d['types'] ?? [] as $tk => $tv): ?><option value="<?= ac_h($tk) ?>"><?= ac_h((string) $tv['label']) ?></option><?php endforeach; ?>
            </select></label>
          <label class="ac-field"><span class="ac-label">Issued on</span><input class="ac-input" type="date" name="issued_on"></label>
          <label class="ac-field"><span class="ac-label">Expires on (empty: the usual period)</span><input class="ac-input" type="date" name="expires_on"></label>
          <label class="ac-field"><span class="ac-label">Issued by</span><input class="ac-input" name="issuing_body" maxlength="120"></label>
          <label class="ac-field"><span class="ac-label">Reference number</span><input class="ac-input" name="reference_no" maxlength="80"></label>
        </div>
        <label class="ac-field ac-mt"><span class="ac-label">Where the evidence is filed (not the evidence itself)</span>
          <input class="ac-input" name="evidence_held" maxlength="200" placeholder="e.g. HR cabinet, file 12"></label>
        <div class="ac-row ac-mt"><button type="submit" class="ac-btn ac-btn--primary">Record it</button>
          <span class="ac-hint">Recording a check again replaces the last one of that kind.</span></div>
      <?php ac_form_end(); ?>
    </div>
  <?php ac_card_close('Dates and references only — never what a certificate says.'); ?>

  <?php ac_card_open('Name the safeguarding officer'); ?>
    <div class="ac-cardbody">
      <?php ac_form('dso_set', 'vetting'); ?>
        <label class="ac-field"><span class="ac-label">Officer</span>
          <select class="ac-select" name="user_id" required><option value="">Choose…</option>
            <?php foreach ($d['staff'] ?? [] as $sf): ?>
              <option value="<?= (int) $sf['id'] ?>" <?= (int) ($d['dso']['id'] ?? 0) === (int) $sf['id'] ? 'selected' : '' ?>><?= ac_h((string) $sf['name'] . ' · ' . (string) $sf['role']) ?></option>
            <?php endforeach; ?>
          </select></label>
        <div class="ac-row ac-mt"><button type="submit" class="ac-btn ac-btn--primary">Save</button></div>
      <?php ac_form_end(); ?>
      <p class="ac-note ac-mt">Every concern raised in the portals and every post held for harm goes to this person at once.
      With nobody named, every super admin is told.</p>
    </div>
  <?php ac_card_close(); ?>
</div>
