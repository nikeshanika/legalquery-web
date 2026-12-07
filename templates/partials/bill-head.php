<?php
/**
 * Top of a Bill's tabs (owner, 2026-12-04), like partials/act-head.php: breadcrumb Home › Central Acts › the Bill, title,
 * an introduction, right of them the PDF box (partials/act-pdfs.php, `card`), below both the "Bill Details" table
 * (owner, 2026-12-05), a note that this is a Bill and which text is shown, then the tabs.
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
// The "Bill Details" table, below the title on every tab, as on an Act page (owner, 2026-12-05; it replaced the infobox).
$rows = ['Title' => (string) $bill['title'], 'Bill No.' => $number];
$rows['To be cited as'] = (string) ($bill['act_title'] ?? '');
$rows['Long title'] = (string) ($bill['long_title'] ?? '');
$rows['Introduced in'] = (string) ($bill['house'] ?? '');
$rows['Ministry'] = (string) ($bill['ministry'] ?? '');
$rows['Moved by'] = (string) ($bill['moved_by'] ?? '');
foreach ((array) ($bill['stages'] ?? []) as $stage) {
    if (is_array($stage) && ($stage['label'] ?? '') !== '') {
        $rows[(string) $stage['label']] = format_date((string) ($stage['date'] ?? '')) ?: '–';
    }
}
$rows['Status'] = $status;
$rows['Text shown'] = (string) ($bill['text_version'] ?? '');
$rows['Source'] = (string) ($bill['source'] ?? '');
$rows['Clauses'] = (string) $nClauses;
$rows['Last checked'] = format_date((string) ($bill['last_checked_at'] ?? ''));
$rows = array_filter($rows, static fn(string $v): bool => $v !== '' && $v !== '0');
?>
<?= $view->partial('crumbs', ['crumbs' => $crumbs, 'current' => $current]) ?>
<header class="act-head">
  <div class="act-head-main">
    <p class="eyebrow">Bill<?= ($bill['bill_number'] ?? '') !== '' ? ' · No. ' . e($bill['bill_number']) . ' of ' . e($bill['year']) : '' ?></p>
    <h1><?= e($bill['title']) ?></h1>
    <p class="act-from">From <?= e($view->config['site_name']) ?></p>
    <p class="act-intro"><b><?= e($bill['title']) ?></b><?= $number !== '' ? ' (Bill No. ' . e($number) . ')' : '' ?> is a Bill of the Parliament of India<?= ($bill['ministry'] ?? '') !== '' ? ', moved by the ' . e($bill['ministry']) : '' ?>.<?php if (($bill['act_title'] ?? '') !== ''): ?> Once it becomes law it will be cited as <i><?= e($bill['act_title']) ?></i>.<?php endif; ?><?php if ($nClauses): ?> It has <?= e(number_format($nClauses)) ?> <?= $nClauses === 1 ? 'clause' : 'clauses' ?>.<?php endif; ?></p>
  </div>
  <?= $view->partial('act-pdfs', ['act' => $bill, 'choices' => ActPdf::billChoices($bill), 'card' => true]) ?>
  <section class="act-facts" aria-label="Bill Details">
    <h2 class="act-facts-title">Bill Details</h2>
    <table class="kv">
      <tbody>
<?php foreach ($rows as $label => $value): ?>
        <tr><th scope="row"><?= e($label) ?></th><td><?= e($value) ?></td></tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </section>
</header>
<p class="data-warn bill-note"><b>This is a Bill, not yet a published Act.</b><?php if (($bill['text_version'] ?? '') !== ''): ?> The text shown is the Bill <?= e(lcfirst((string) $bill['text_version'])) ?>; Parliament may have changed it before passing it.<?php endif; ?><?php if ($status !== ''): ?> Status: <?= e($status) ?><?= $statusDate !== '' ? ', ' . e($statusDate) : '' ?>.<?php endif; ?> This page will be replaced by the Act once it is published.<?php if (($bill['source'] ?? '') !== ''): ?> Source: <?= e($bill['source']) ?>.<?php endif; ?></p>
<?php // id="tabs": a tab's link ends in #tabs, so its page opens at the tab row, not at the top (owner, 2026-12-05). ?>
<div class="tabs-bar" id="tabs">
  <nav class="tabs" aria-label="Bill contents">
<?php foreach ($tabs as $tab): ?>
    <a class="tab<?= $tab['active'] ? ' active' : '' ?>" href="<?= e($tab['url']) ?>#tabs"<?= $tab['active'] ? ' aria-current="page"' : '' ?>><?= e($tab['label']) ?></a>
<?php endforeach; ?>
  </nav>
</div>
