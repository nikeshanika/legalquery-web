<?php
/**
 * Act page, "Act Details" tab: summary and legislative history (the details table is in partials/act-head.php,
 * on every tab).
 * summary_html / history_html were sanitised by the scraper's export.
 *
 * @var LegalQueryWeb\View $view
 * @var array<string, mixed> $act
 * @var list<array<string, mixed>> $tabs
 */
?>
<?= $view->partial('act-head', ['act' => $act, 'tabs' => $tabs]) ?>
<section class="card panel" aria-label="Summary and legislative history">
<?php if ($act['summary_html'] !== ''): ?>
  <h2 class="h2" id="summary">Summary</h2>
  <div class="law-text"><?= $act['summary_html'] ?></div>
<?php endif; ?>
<?php if ($act['history_html'] !== ''): ?>
  <h2 class="h2" id="history">Legislative history</h2>
  <div class="law-text"><?= $act['history_html'] ?></div>
<?php endif; ?>
</section>
