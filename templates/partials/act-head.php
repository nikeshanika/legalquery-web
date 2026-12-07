<?php
/**
 * Top of every Act tab (design "W", owner 2026-11-25): breadcrumb, title, a one-line introduction made from
 * the Act's own fields, and the "Act details" table on the right (below it on small screens). Right of the title and introduction, where the infobox
 * was: the PDF (a page icon with a moving down arrow, the PDF in the language picked in the header menu;
 * partials/act-pdfs.php, `card`; owner, 2026-12-05). Below both, full width, the "Act details" table. Then the tabs.
 *
 * @var LegalQueryWeb\View $view
 * @var array<string, mixed> $act
 * @var list<array{label: string, count: ?int, url: string, active: bool}> $tabs
 */
use LegalQueryWeb\Jurisdiction;
use LegalQueryWeb\Url;

// Sections tab: the trail ends at the Act. Other tabs: the Act is a link and the tab is the current page.
$crumbs = [['Home', Url::home()]];
if ($act['jurisdiction'] !== Jurisdiction::DEFAULT) {
    $crumbs[] = ['States', Url::states()];
}
$crumbs[] = [Jurisdiction::name($act['jurisdiction']), Url::actList($act['jurisdiction'])];
$current = $act['title'];
foreach ($tabs as $tab) {
    if ($tab['active'] && $tab['url'] !== Url::act($act['jurisdiction'], $act['slug'])) {
        $crumbs[] = [$act['title'], Url::act($act['jurisdiction'], $act['slug'])];
        $current = $tab['label'];
    }
}

$number = $act['act_number'] !== '' ? $act['act_number'] . ' of ' . $act['year'] : '';
$kind = $act['jurisdiction'] === Jurisdiction::DEFAULT ? 'a Central Act' : 'an Act of ' . Jurisdiction::detail($act['jurisdiction']);
// "NO MINISTRY / Legal Department" in the data: leave the placeholder out.
$ministry = trim((string) preg_replace('~^\s*no ministry\s*/?\s*~i', '', (string) $act['ministry']));
$nSections = count($act['sections']);
$nSchedules = count($act['schedules']);
$counts = array_values(array_filter([
    $nSections ? number_format($nSections) . ($nSections === 1 ? ' section' : ' sections') : '',
    $nSchedules ? number_format($nSchedules) . ($nSchedules === 1 ? ' schedule' : ' schedules') : '',
]));
// The "Act details" table, beside the title on every tab (owner, 2026-12-05; it replaced the infobox).
$rows = array_filter([
    'Short title' => (string) $act['title'],
    'Long title' => (string) ($act['long_title'] ?? ''),
    'Act number' => $number,
    'Act year' => (string) $act['year'],
    'Enactment date' => format_date($act['enactment_date']),
    'In force from' => format_date($act['enforcement_date'] ?? ''),
    'Ministry' => $ministry,
    'Department' => (string) ($act['department'] ?? ''),
    'Jurisdiction' => Jurisdiction::detail($act['jurisdiction']),
    'Sections' => (string) $nSections,
    'Schedules' => (string) $nSchedules,
    'Status' => ($act['repeal_status'] ?? '') === 'not_repealed' ? 'Not repealed' : '',
    'Last checked' => format_date($act['last_checked_at'] ?? ''),
], static fn(string $v): bool => $v !== '' && $v !== '0');
?>
<?= $view->partial('crumbs', ['crumbs' => $crumbs, 'current' => $current]) ?>
<header class="act-head">
  <div class="act-head-main">
    <p class="eyebrow"><?= e(($act['jurisdiction'] === Jurisdiction::DEFAULT ? 'Central Act' : 'Act of ' . Jurisdiction::detail($act['jurisdiction'])) . ($number !== '' ? ' · No. ' . $number : '')) ?></p>
    <h1><?= e($act['title']) ?></h1>
    <p class="act-from">From <?= e($view->config['site_name']) ?></p>
    <p class="act-intro"><b><?= e($act['title']) ?></b><?= $number !== '' ? ' (Act No. ' . e($number) . ')' : '' ?> is <?= e($kind) ?><?= $act['enactment_date'] !== '' ? ', enacted on ' . e(format_date($act['enactment_date'])) : '' ?><?= $ministry !== '' ? ' and administered by the ' . e($ministry) : '' ?>.<?php if ($counts !== []): ?> It has <?= e(implode(' and ', $counts)) ?>.<?php endif; ?></p>
  </div>
  <?= $view->partial('act-pdfs', ['act' => $act, 'card' => true]) ?>
  <section class="act-facts" aria-label="Act Details">
    <h2 class="act-facts-title">Act Details</h2>
    <table class="kv">
      <tbody>
<?php foreach ($rows as $label => $value): ?>
        <tr><th scope="row"><?= e($label) ?></th><td><?= e($value) ?></td></tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </section>
</header>
<?php // id="tabs": a tab's link ends in #tabs, so its page opens at the tab row, not at the top (owner, 2026-12-05). ?>
<div class="tabs-bar" id="tabs">
  <nav class="tabs" aria-label="Act contents">
<?php foreach ($tabs as $tab): ?>
    <a class="tab<?= $tab['active'] ? ' active' : '' ?>" href="<?= e($tab['url']) ?>#tabs"<?= $tab['active'] ? ' aria-current="page"' : '' ?>><?= e($tab['label']) ?></a>
<?php endforeach; ?>
  </nav>
</div>
<?php if (!$act['links_complete']): ?>
<p class="data-warn">Rules, notifications and other linked documents for this Act are still being collected.</p>
<?php endif; ?>
