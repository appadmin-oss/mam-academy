<?php
/**
 * /status — where an application stands, for EVERY way in (MAM-, SUM-, SCH-,
 * FAC- references), by reference + an email that belongs to it.
 *
 * Redesigned 2026-11-28 with the admissions model (restructure §5): one
 * timeline of the same stages for every kind (received → under review →
 * assessment → decision → offer accepted → enrolled, or closed with a reason),
 * what happens next and by when, who to contact, and the reference — in the
 * words a family reads, never a stored code, and never a promise of an email
 * the system does not send. Mobile first (390px). The behaviour is
 * assets/js/status.js; the answer is GET /api/application/status
 * (mam_adm_status_lookup).
 *
 * The shell (partials/site/shell.php) defines MAM_HTML_RESPONSE, which keeps
 * bootstrap's JSON envelope out of this page; MAM_RESPONSE_SENT is never
 * pre-defined here.
 */
declare(strict_types=1);
require __DIR__ . '/partials/site/shell.php';

$stStyle = <<<'CSS'
<meta name="robots" content="noindex, follow">
<style>
.st-wrap{max-width:720px;margin:0 auto;padding:0 16px 72px;box-sizing:border-box;display:flex;flex-direction:column;gap:16px}
.st-hero{max-width:720px;margin:0 auto;padding:32px 16px 20px;box-sizing:border-box;display:flex;flex-direction:column;gap:12px}
.st-hero h1{margin:0;font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;font-size:clamp(40px,9vw,72px);line-height:1.02;letter-spacing:-.01em;color:#211A13}
.st-hero p{margin:0;font-size:17px;line-height:1.6;color:#3E342B}
.st-card{background:#FFFFFF;border:1px solid #E6DED2;border-radius:20px;padding:20px;box-sizing:border-box}
.st-eyebrow{margin:0;font-size:13px;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:#8A5208}
.st-h2{margin:6px 0 6px;font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;font-size:28px;line-height:1.15;color:#211A13}
.st-sub{margin:0;font-size:15px;line-height:1.6;color:#574B40}
.st-field{margin:14px 0 0}
.st-field label{display:block;font-size:14px;font-weight:600;color:#3E342B;margin-bottom:6px}
.st-field input{width:100%;box-sizing:border-box;min-height:48px;padding:0 14px;border-radius:12px;border:1px solid #CFC3B3;background:#FFFFFF;color:#211A13;font:inherit;font-size:16px}
.st-field input:focus{outline:3px solid #2563EB;outline-offset:1px;border-color:#211A13}
.st-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:48px;padding:0 22px;border-radius:999px;border:0;background:#211A13;color:#FAF8F4;font:inherit;font-size:16px;font-weight:600;text-decoration:none;cursor:pointer;box-sizing:border-box}
.st-btn--accent{background:#F2A93B;color:#211A13}
.st-btn--block{width:100%;margin-top:16px}
.st-btn[disabled]{opacity:.6;cursor:default}
.st-btn:focus-visible,.st-link:focus-visible{outline:3px solid #2563EB;outline-offset:2px}
.st-links{display:flex;flex-wrap:wrap;gap:4px 18px;margin-top:14px}
.st-link{display:inline-flex;align-items:center;min-height:44px;font-size:15px;font-weight:600;color:#8A5208;text-decoration:none}
.st-result{display:none;flex-direction:column;gap:16px}
.st-result.visible{display:flex}
.st-head{display:flex;gap:14px;align-items:center}
.st-photo{width:56px;height:56px;border-radius:999px;flex:none;object-fit:cover;background:#F3EEE6;display:flex;align-items:center;justify-content:center;font-family:'Cormorant Garamond',Georgia,serif;font-size:26px;color:#8A5208}
.st-name:focus{outline:none}
.st-name{margin:2px 0 0;font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;font-size:30px;line-height:1.1;color:#211A13;overflow-wrap:anywhere}
.st-prog{margin:4px 0 0;font-size:15px;color:#574B40}
.st-stage{display:inline-flex;align-items:center;gap:8px;margin:0;padding:6px 12px;border-radius:999px;background:#F3EEE6;color:#8A5208;font-size:14px;font-weight:700}
.st-stage.is-closed{background:#F3EEE6;color:#3E342B}
.st-stage.is-done{background:#211A13;color:#FAF8F4}
.st-next{border:2px solid #211A13;border-radius:20px;padding:20px;background:#FFFFFF}
.st-next h2{margin:0 0 8px;font-size:13px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:#8A5208}
.st-next p{margin:0;font-size:17px;line-height:1.6;color:#211A13}
.st-by{display:inline-block;margin-top:12px;padding:6px 12px;border-radius:10px;background:#F3EEE6;font-size:15px;color:#211A13}
.st-mailed{margin-top:10px !important;font-size:14px !important;color:#574B40 !important}
.st-reason{margin-top:14px;padding:14px 16px;border-left:3px solid #C27A12;background:#F3EEE6;border-radius:0 12px 12px 0}
.st-reason p{font-size:16px !important}
.st-reason strong{display:block;margin-bottom:4px;font-size:13px;letter-spacing:.1em;text-transform:uppercase;color:#8A5208}
.st-offer{display:grid;gap:4px;margin-top:12px;font-size:15px;color:#3E342B}
.st-answer{margin-top:16px;padding-top:16px;border-top:1px solid #E6DED2}
.st-answer-h{margin:0 0 6px;font-size:17px;font-weight:700;color:#211A13}
.st-answer-acts{display:flex;flex-wrap:wrap;gap:12px;margin-top:12px}
.st-btn--ghost{background:#FFFFFF;color:#211A13;border:2px solid #211A13}
.st-btn--danger{background:#B0361C;color:#FFFFFF;margin-top:12px}
.st-decline{margin-top:4px}
.st-decline[hidden],.st-answer-err[hidden]{display:none}
.st-field textarea{width:100%;box-sizing:border-box;padding:12px 14px;border-radius:12px;border:1px solid #CFC3B3;background:#FFFFFF;color:#211A13;font:inherit;font-size:16px}
.st-field textarea:focus{outline:3px solid #2563EB;outline-offset:1px;border-color:#211A13}
.st-answer-err{margin:12px 0 0 !important;padding:12px 14px;border-radius:12px;border:2px solid #B0361C;font-size:16px !important;color:#211A13 !important}
.st-count{margin:10px 0 0;font-size:16px;font-weight:600;color:#211A13}
.st-tl{list-style:none;margin:12px 0 0;padding:0}
.st-tl li{position:relative;display:flex;gap:14px;padding:0 0 18px}
.st-tl li:last-child{padding-bottom:0}
.st-tl li::before{content:'';position:absolute;left:13px;top:28px;bottom:0;width:2px;background:#E6DED2}
.st-tl li:last-child::before{display:none}
.st-tl li.done::before{background:#C27A12}
.st-dot{flex:none;width:28px;height:28px;border-radius:999px;border:2px solid #CFC3B3;background:#FFFFFF;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;color:#574B40;box-sizing:border-box}
.st-tl li.done .st-dot{background:#C27A12;border-color:#C27A12;color:#FFFFFF}
.st-tl li.current .st-dot{border-color:#211A13;background:#211A13;color:#FAF8F4}
.st-tl li.current.closed .st-dot{background:#574B40;border-color:#574B40}
.st-step{display:flex;flex-direction:column;justify-content:center;min-height:28px}
.st-step b{font-size:16px;font-weight:600;color:#211A13}
.st-tl li.upcoming .st-step b{font-weight:400;color:#574B40}
.st-step span{font-size:14px;color:#574B40}
.st-contact{display:flex;flex-direction:column;gap:2px}
.st-contact a{display:inline-flex;align-items:center;min-height:44px;font-size:16px;font-weight:600;color:#8A5208;text-decoration:none;overflow-wrap:anywhere}
.st-meta{display:flex;flex-wrap:wrap;gap:8px}
.st-chip{display:inline-flex;gap:6px;padding:6px 12px;border-radius:999px;background:#F3EEE6;font-size:14px;color:#574B40}
.st-chip strong{color:#211A13;font-family:'SF Mono',Menlo,Consolas,monospace;letter-spacing:.02em}
.st-not-found{padding:20px;border-radius:20px;border:2px solid #B0361C;background:#FFFFFF;color:#211A13;font-size:16px;line-height:1.6}
.st-not-found p{margin:0 0 8px}
.st-not-found a{color:#8A5208;font-weight:600}
@media (min-width:720px){
  .st-hero{padding:56px 24px 28px}
  .st-wrap{padding:0 24px 96px}
  .st-card,.st-next{padding:28px}
  .st-btn--block{width:auto}
}
</style>
CSS;

site_head([
    'title' => 'Application status — MAM Academy',
    'description' => 'Enter your reference and email to see where your MAM Academy application stands, what happens next and who to contact.',
    'path' => '/status',
    'jsonld' => $stStyle,
]);
site_header('inner');
?>
<main id="main">
  <section class="st-hero" aria-labelledby="page-h">
    <nav aria-label="Breadcrumb" style="font-size: 14px; color: #574B40; display: flex; gap: 8px"><a href="/" class="ul" style="color: #574B40; text-decoration: none">Home</a><span aria-hidden="true">/</span><span aria-current="page">Application status</span></nav>
    <h1 id="page-h">Where your application stands</h1>
    <p>Every application, for every programme: where it is, what happens next, and who to ask.</p>
  </section>

  <div class="st-wrap">
    <div class="st-card">
      <p class="st-eyebrow">Find your application</p>
      <h2 class="st-h2">Reference and email</h2>
      <p class="st-sub">Your reference is in the email we sent when you applied. It starts with <strong>MAM-</strong>, <strong>SUM-</strong> (summer), <strong>SCH-</strong> (MAM Scholars Initiative) or <strong>FAC-</strong> (faculty). For a child’s application, the parent’s or guardian’s email works too.</p>
      <form id="stForm" novalidate>
        <div class="st-field">
          <label for="stRef">Reference</label>
          <input id="stRef" type="text" autocomplete="off" autocapitalize="characters" placeholder="MAM-…" spellcheck="false" required>
        </div>
        <div class="st-field">
          <label for="stEmail">Email</label>
          <input id="stEmail" type="email" autocomplete="email" inputmode="email" placeholder="you@example.com" required>
        </div>
        <button class="st-btn st-btn--accent st-btn--block" id="stGo" type="submit">Show where it stands</button>
      </form>
      <div class="st-links">
        <a href="/apply" class="st-link">Apply to MAM</a>
        <a href="/summer" class="st-link">Summer programme</a>
        <a href="/contact" class="st-link">Contact admissions</a>
      </div>
    </div>

    <div class="st-result" id="stResult" aria-live="polite"></div>
  </div>
</main>
<?php site_footer(['status.js']); ?>
