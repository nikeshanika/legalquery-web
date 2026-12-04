<?php
/**
 * /bills (owner, 2026-12-04): Bills of Parliament that are not on India Code yet, newest first. Each moves to the
 * Acts once India Code publishes it (its URL then redirects to the Act).
 *
 * @var LegalQueryWeb\View $view
 * @var list<array<string, mixed>> $bills
 */
use LegalQueryWeb\Url;

?>
<?= $view->partial('crumbs', ['crumbs' => [['Home', Url::home()]], 'current' => 'Bills']) ?>
<div class="page-head">
  <h1>Bills</h1>
  <p>Recent Bills of the Parliament of India, with their clauses and official PDFs, shown until the Acts are published.
    A Bill's text may change before it is passed: check its status on its page.</p>
</div>
<div class="card">
  <?= $view->partial('bill-rows', ['bills' => $bills]) ?>
</div>
