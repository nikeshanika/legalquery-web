<?php
/**
 * A Bill's /details tab ("Objects & Reasons"; owner, 2026-12-04): the Statement of Objects and Reasons and the
 * memoranda (the "Bill Details" table is in partials/bill-head.php, on every tab; owner, 2026-12-05). statement_html / memorandum_html were sanitised by the scraper's export.
 *
 * @var LegalQueryWeb\View $view
 * @var array<string, mixed> $act bill.json
 * @var list<array<string, mixed>> $tabs
 */
?>
<?= $view->partial('bill-head', ['act' => $act, 'tabs' => $tabs]) ?>
<section class="card panel" aria-label="Statement of Objects and Reasons">
<?php if (($act['statement_html'] ?? '') !== ''): ?>
  <h2 class="h2" id="statement">Statement of Objects and Reasons</h2>
  <div class="law-text"><?= $act['statement_html'] ?></div>
<?php endif; ?>
<?php if (($act['memorandum_html'] ?? '') !== ''): ?>
  <h2 class="h2" id="memorandum">Financial Memorandum</h2>
  <div class="law-text"><?= $act['memorandum_html'] ?></div>
<?php endif; ?>
</section>
