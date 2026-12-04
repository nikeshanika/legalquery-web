<?php
/**
 * Top of a Bill's tabs (owner, 2026-12-04), like partials/act-head.php: breadcrumb Home › Central Acts › the Bill, title,
 * an introduction, the infobox, a note that this is a Bill and which text is shown, then the tabs and the PDF button.
 * The source is named as plain text from bill.json (`source`), never a URL.
 *
 * @var LegalQueryWeb\View $view
 * @var array<string, mixed> $act bill.json
 * @var list<array{label: string, count: ?int, url: string, active: bool}> $tabs
 */
use LegalQueryWeb\ActPdf;
use LegalQueryWeb\Controller\BillController;
use LegalQueryWeb\Jurisdiction;
use LegalQueryWeb\Url;

$bill = $act;
$crumbs = [['Home', Url::home()], [Jurisdiction::name(Jurisdiction::DEFAULT), Url::actList(Jurisdiction::DEFAULT)]];
$current = (string) $bill['title'];
foreach ($tabs as $tab) {
    if ($tab['active'] && $tab['url'] !== Url::bill($bill['slug'])) {
        $crumbs[] = [$bill['title'], Url::bill($bill['slug'])];
        $current = $tab['label'];
    }
}
$number = BillController::number($bill);
$status = (string) ($bill['status'] ?? '');
$statusDate = format_date((string) ($bill['status_date'] ?? ''));
$nClauses = count($bill['clauses']);
$facts = array_filter([
    'Bill No.' => $number,
    'Introduced in' => (string) ($bill['house'] ?? ''),
    'Status' => $status . ($statusDate !== '' ? " ($statusDate)" : ''),
    'Ministry' => (string) ($bill['ministry'] ?? ''),
    'Clauses' => $nClauses ? number_format($nClauses) : '',
], static fn(string $v): bool => $v !== '');
?>
<?= $view->partial('crumbs', ['crumbs' => $crumbs, 'current' => $current]) ?>
<header class="act-head">
  <div class="act-head-main">
    <h1><?= e($bill['title']) ?></h1>
    <p class="act-from">From <?= e($view->config['site_name']) ?></p>
    <p class="act-intro"><b><?= e($bill['title']) ?></b><?= $number !== '' ? ' (Bill No. ' . e($number) . ')' : '' ?> is a Bill of the Parliament of India<?= ($bill['ministry'] ?? '') !== '' ? ', moved by the ' . e($bill['ministry']) : '' ?>.<?php if (($bill['act_title'] ?? '') !== ''): ?> Once it becomes law it will be cited as <i><?= e($bill['act_title']) ?></i>.<?php endif; ?><?php if ($nClauses): ?> It has <?= e(number_format($nClauses)) ?> <?= $nClauses === 1 ? 'clause' : 'clauses' ?>.<?php endif; ?></p>
  </div>
  <aside class="infobox" aria-label="About this Bill">
    <div class="infobox-title"><?= e($bill['title']) ?></div>
    <table>
<?php foreach ($facts as $label => $value): ?>
      <tr><th scope="row"><?= e($label) ?></th><td><?= e($value) ?></td></tr>
<?php endforeach; ?>
    </table>
  </aside>
</header>
<p class="data-warn bill-note"><b>This is a Bill, not yet a published Act.</b><?php if (($bill['text_version'] ?? '') !== ''): ?> The text shown is the Bill <?= e(lcfirst((string) $bill['text_version'])) ?>; Parliament may have changed it before passing it.<?php endif; ?><?php if ($status !== ''): ?> Status: <?= e($status) ?><?= $statusDate !== '' ? ', ' . e($statusDate) : '' ?>.<?php endif; ?> This page will be replaced by the Act once it is published.<?php if (($bill['source'] ?? '') !== ''): ?> Source: <?= e($bill['source']) ?>.<?php endif; ?></p>
<div class="tabs-bar">
  <nav class="tabs" aria-label="Bill contents">
<?php foreach ($tabs as $tab): ?>
    <a class="tab<?= $tab['active'] ? ' active' : '' ?>" href="<?= e($tab['url']) ?>"<?= $tab['active'] ? ' aria-current="page"' : '' ?>><?= e($tab['label']) ?></a>
<?php endforeach; ?>
  </nav>
  <?= $view->partial('act-pdfs', ['act' => $bill, 'choices' => ActPdf::billChoices($bill)]) ?>
</div>
