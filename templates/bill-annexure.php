<?php
/**
 * A Bill's "Annexure" tab (owner, 2026-12-04): the extracts of the Acts the Bill amends, as printed with the Bill
 * (headings, "* * *" for left-out text, marginal notes, tables). annexure_html was sanitised by the scraper's export.
 *
 * @var LegalQueryWeb\View $view
 * @var array<string, mixed> $act bill.json
 * @var list<array<string, mixed>> $tabs
 */
?>
<?= $view->partial('bill-head', ['act' => $act, 'tabs' => $tabs]) ?>
<section class="card panel" aria-label="Annexure">
  <div class="law-text bill-annexure"><?= $act['annexure_html'] ?></div>
</section>
