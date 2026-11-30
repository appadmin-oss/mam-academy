<?php
/**
 * /offer — the family answers an offer with one tap (admission-decide.php).
 *
 * The offer letter links here with the reference and a token bound to THIS
 * offer (mam_adm_respond_token). Following the link ANSWERS NOTHING: the page
 * shows the offer and plain POST buttons, so a mail scanner or a link
 * prefetcher that opens the email cannot accept or decline for the family
 * (NGG's offer page, the same rule). No JavaScript is needed. The answer is
 * CSRF-checked, throttled, and claimed by compare-and-set, so two taps answer
 * once. Accept → offer accepted and the next step (pay); decline → closed and
 * confirmed by email; "wait" (only on an offer of a different class than the
 * one chosen) → the waiting list for the first choice.
 */
declare(strict_types=1);
require __DIR__ . '/partials/site/shell.php';

$ref = (string) ($_REQUEST['ref'] ?? '');
$tok = (string) ($_REQUEST['t'] ?? '');
$said = null; $err = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $answer = ['accept' => 'accepted', 'decline' => 'declined', 'wait' => 'wait'][(string) ($_POST['answer'] ?? '')] ?? '';
    if (!mam_csrf_verify((string) ($_POST['csrf_token'] ?? ''))) {
        $err = 'The page had been open too long, so nothing was saved. Please press your answer again.';
    } elseif (!mam_adm_answer_allowed(mam_client_ip())) {
        $err = 'Too many answers from this connection. Please wait ten minutes, or contact us.';
    } else {
        try {
            mam_adm_family_respond($ref, $tok, $answer, mb_substr((string) ($_POST['note'] ?? ''), 0, 1000), 'status');
            $said = $answer;
        } catch (RuntimeException $e) {
            $err = mam_adm_respond_refusal($e->getMessage());
        }
    }
}
$page = mam_adm_offer_page($ref, $tok);
// After an answer the token no longer opens the offer (the decision moved on): show the status by reference.
$v = $page['view'] ?? null;
if ($said !== null && !$v) {
    $h = mam_db_row('SELECT * FROM admission_applications WHERE UPPER(reference) = ?', [strtoupper(trim($ref))]);
    $v = $h ? mam_adm_status_view($h) : null;
}

$ofStyle = <<<'CSS'
<meta name="robots" content="noindex, nofollow">
<style>
.of-wrap{max-width:640px;margin:0 auto;padding:32px 16px 72px;box-sizing:border-box;display:flex;flex-direction:column;gap:16px}
.of-wrap h1{margin:0;font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;font-size:clamp(34px,8vw,56px);line-height:1.05;color:#211A13}
.of-card{background:#FFFFFF;border:1px solid #E6DED2;border-radius:20px;padding:20px;box-sizing:border-box}
.of-card p{margin:0 0 10px;font-size:16px;line-height:1.6;color:#3E342B}
.of-terms{display:grid;gap:6px;margin:12px 0 0;font-size:16px;color:#3E342B}
.of-terms strong{color:#211A13}
.of-acts{display:flex;flex-direction:column;gap:12px;margin-top:16px}
.of-btn{display:inline-flex;align-items:center;justify-content:center;min-height:52px;padding:0 22px;border-radius:999px;border:2px solid #211A13;background:#211A13;color:#FAF8F4;font:inherit;font-size:17px;font-weight:600;cursor:pointer;text-decoration:none;box-sizing:border-box;width:100%}
.of-btn--ghost{background:#FFFFFF;color:#211A13}
.of-btn:focus-visible,.of-note textarea:focus-visible,.of-link:focus-visible{outline:3px solid #2563EB;outline-offset:2px}
.of-note{display:block;margin-top:16px}
.of-note span{display:block;font-size:15px;font-weight:600;color:#3E342B;margin-bottom:6px}
.of-note textarea{width:100%;box-sizing:border-box;padding:12px 14px;border-radius:12px;border:1px solid #CFC3B3;font:inherit;font-size:16px;color:#211A13;background:#FFFFFF}
.of-msg{padding:16px;border-radius:16px;font-size:16px;line-height:1.6;color:#211A13;border:2px solid #211A13}
.of-msg.is-bad{border-color:#B0361C}
.of-link{display:inline-flex;align-items:center;min-height:44px;font-size:16px;font-weight:600;color:#8A5208}
@media (min-width:720px){.of-acts{flex-direction:row;flex-wrap:wrap}.of-btn{width:auto}}
</style>
CSS;

site_head(['title' => 'Your offer — MAM Academy', 'description' => 'Accept or decline an offer from MAM Academy.', 'path' => '/offer', 'jsonld' => $ofStyle]);
site_header('inner');
$o = $v['offer'] ?? null;
?>
<main id="main">
  <div class="of-wrap">
    <h1><?= $said === 'accepted' ? 'Thank you' : ($said !== null ? 'We have your answer' : 'Your offer') ?></h1>
    <?php if ($err !== null): ?><div class="of-msg is-bad" role="alert"><?= site_h($err) ?></div><?php endif; ?>
    <?php if (!$v): ?>
      <div class="of-msg is-bad" role="alert">This link does not open an offer. It may have been replaced by a newer one — look the application up on the <a class="of-link" href="/status<?= $ref !== '' ? '?ref=' . site_h(rawurlencode($ref)) : '' ?>">status page</a>, or contact <a class="of-link" href="mailto:academy@mamcentre.org">academy@mamcentre.org</a>.</div>
    <?php else: ?>
      <?php if ($said !== null): ?>
        <div class="of-msg" role="status"><?= site_h((string) ($v['next']['text'] ?? '')) ?></div>
        <?php if (!empty($v['next']['action']['href']) && preg_match('#^/(?!/)#', (string) $v['next']['action']['href'])): ?>
          <a class="of-btn" href="<?= site_h((string) $v['next']['action']['href']) ?>"><?= site_h((string) $v['next']['action']['label']) ?></a>
        <?php endif; ?>
      <?php endif; ?>
      <section class="of-card" aria-labelledby="ofH">
        <p id="ofH"><strong><?= site_h($v['first_name'] !== '' ? ($v['for_child'] ? $v['first_name'] . '’s ' : $v['first_name'] . ', your ') : 'Your ') ?><?= site_h(strtolower((string) $v['kind_label'])) ?></strong> · <?= site_h((string) $v['programme']) ?></p>
        <p><?= site_h((string) $v['stage_label']) ?></p>
        <?php if ($o): ?>
          <div class="of-terms">
            <?php if ($o['placement'] !== ''): ?><span><strong>Place:</strong> <?= site_h($o['placement']) ?></span><?php endif; ?>
            <?php if (($o['fee'] ?? '') !== ''): ?><span><strong>Fee:</strong> <?= site_h($o['fee']) ?></span><?php endif; ?>
            <?php if ($o['aid'] !== ''): ?><span><strong>Aid:</strong> <?= site_h($o['aid']) ?></span><?php endif; ?>
            <?php if ($o['expires'] !== '' && !empty($o['respond'])): ?><span><strong>Please answer by:</strong> <?= site_h($o['expires']) ?></span><?php endif; ?>
          </div>
        <?php endif; ?>
        <?php if ($o && !empty($o['respond'])): $r = $o['respond']; ?>
          <form method="post" action="/offer">
            <input type="hidden" name="ref" value="<?= site_h($ref) ?>">
            <input type="hidden" name="t" value="<?= site_h($tok) ?>">
            <input type="hidden" name="csrf_token" value="<?= site_h(mam_csrf_token()) ?>">
            <label class="of-note"><span>Anything you want us to know (optional)</span>
              <textarea name="note" rows="3" maxlength="1000"></textarea></label>
            <div class="of-acts">
              <button class="of-btn" type="submit" name="answer" value="accept"><?= site_h((string) $r['accept']) ?></button>
              <?php if (($r['wait'] ?? '') !== ''): ?><button class="of-btn of-btn--ghost" type="submit" name="answer" value="wait"><?= site_h((string) $r['wait']) ?></button><?php endif; ?>
              <button class="of-btn of-btn--ghost" type="submit" name="answer" value="decline"><?= site_h((string) $r['decline']) ?></button>
            </div>
          </form>
        <?php elseif ($said === null): ?>
          <p><?= site_h((string) ($v['next']['text'] ?? '')) ?></p>
        <?php endif; ?>
      </section>
      <a class="of-link" href="/status?ref=<?= site_h(rawurlencode((string) $v['reference'])) ?>">See every step on the status page</a>
    <?php endif; ?>
  </div>
</main>
<?php site_footer([]); ?>
