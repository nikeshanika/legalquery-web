<?php
/**
 * A Bill's "Bill Details" tab (owner, 2026-12-04): facts, then the Statement of Objects and Reasons and the
 * memoranda. statement_html / memorandum_html were sanitised by the scraper's export.
 *
 * @var LegalQueryWeb\View $view
 * @var array<string, mixed> $act bill.json
 * @var list<array<string, mixed>> $tabs
 * @var array<string, string> $rows
 */
?>
<?= $view->partial('bill-head', ['act' => $act, 'tabs' => $tabs]) ?>
<section class="card panel" aria-label="Bill details">
  <h2 class="h2">Bill details</h2>
  <div class="table-wrap">
    <table class="kv">
      <tbody>
<?php foreach ($rows as $label => $value): ?>
        <tr><th scope="row"><?= e($label) ?></th><td><?= e($value) ?></td></tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php if (($act['statement_html'] ?? '') !== ''): ?>
  <h2 class="h2" id="statement">Statement of Objects and Reasons</h2>
  <div class="law-text"><?= $act['statement_html'] ?></div>
<?php endif; ?>
<?php if (($act['memorandum_html'] ?? '') !== ''): ?>
  <h2 class="h2" id="memorandum">Financial Memorandum</h2>
  <div class="law-text"><?= $act['memorandum_html'] ?></div>
<?php endif; ?>
</section>
