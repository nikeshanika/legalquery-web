<?php
/**
 * Paged list of one jurisdiction's Acts, all or one year, with title/number filter: a hero, a year ribbon, a filter bar
 * and a table (Year, Act No., Short title, Sections) whose rows site.css draws as cards; design "night" (owner 2026-12-05).
 *
 * @var LegalQueryWeb\View $view
 * @var string $heading
 * @var string $crumb the breadcrumb's last item (the short name, e.g. "Central Acts")
 * @var list<array{0: string, 1: string}> $crumbs
 * @var list<array<string, mixed>> $acts
 * @var array<string, mixed> $pager
 * @var string $jurisdiction e.g. central
 * @var string $search
 * @var string $year
 * @var array<string, int> $years
 * @var int $total_all
 * A row with `kind` 'bill' (Content::listed: Central, Bills first; owner 2026-12-04) shows "Bill No. 160", a Bill chip
 * after its title (its status is on its page) and its clauses in the Sections column.
 */
use LegalQueryWeb\Url;

$action = Url::actList($jurisdiction, $year);
// Design "night" (owner, 2026-12-05): a hero with counts and an "orbit" picture (night.js), a year ribbon, and the
// table's rows drawn as cards by site.css. Sort buttons only when the whole list is on this page.
$no = ['<span class="no">', '</span>'];
$sections = array_map(static fn(array $a): int => (int) $a['sections'], $acts);
$maxSec = max(1, ...($sections ?: [1]));
$secSum = array_sum($sections);
$allHere = $acts && $pager['total'] <= count($acts);
$longest = ['sections' => 0, 'title' => ''];
foreach ($acts as $a) {
    if ((int) $a['sections'] > $longest['sections']) {
        $longest = ['sections' => (int) $a['sections'], 'title' => preg_replace('/^The\s+|,?\s+\d{4}$/', '', (string) $a['title'])];
    }
}
?>
<?= $view->partial('crumbs', ['crumbs' => $crumbs, 'current' => $crumb ?? $heading]) ?>
<div class="list-hero">
<div class="page-head">
  <p class="eyebrow"><?= $jurisdiction === LegalQueryWeb\Jurisdiction::DEFAULT ? 'Acts of Parliament' : 'State and Union Territory Acts' ?></p>
  <h1><?= preg_replace('/(\d{4})$/', '<span class="yr">$1</span>', e($heading)) ?></h1>
<?php if ($jurisdiction === LegalQueryWeb\Jurisdiction::DEFAULT): ?>
  <p>Acts of Parliament with their full text, sections, schedules, rules, notifications and official PDFs.</p>
<?php else: ?>
  <p>Acts of <?= e(LegalQueryWeb\Jurisdiction::detail($jurisdiction)) ?>, with sections where available, rules, notifications and official PDFs.</p>
<?php endif; ?>
<?php if ($acts): ?>
  <dl class="hero-stats">
    <div><dd data-count="<?= (int) $pager['total'] ?>"><?= number_format($pager['total']) ?></dd><dt><?= $year !== '' ? 'Acts enacted in ' . e($year) : ($search !== '' ? 'Acts match the filter' : 'Acts in all') ?></dt></div>
<?php if ($allHere): ?>
    <div><dd data-count="<?= $secSum ?>"><?= number_format($secSum) ?></dd><dt>sections across all of them</dt></div>
    <div><dd data-count="<?= (int) $longest['sections'] ?>"><?= number_format($longest['sections']) ?></dd><dt>sections in the longest, <?= e($longest['title']) ?></dt></div>
<?php else: ?>
    <div><dd data-count="<?= count($years) ?>"><?= number_format(count($years)) ?></dd><dt>years with Acts</dt></div>
    <div><dd data-count="<?= $secSum ?>"><?= number_format($secSum) ?></dd><dt>sections in the <?= count($acts) ?> Acts on this page</dt></div>
<?php endif; ?>
  </dl>
<?php endif; ?>
</div>
<?php if ($acts): ?>
<?= $view->partial('orbit', [
    'count' => number_format($pager['total']), 'unit' => 'Acts',
    'label' => count($acts) . ' dots in orbit, one for each Act listed below. A bigger dot has more sections.',
    'note' => 'One dot for each Act' . ($allHere ? '' : ' on this page') . '. A bigger dot has more sections.',
]) ?>
<?php endif; ?>
</div>
<?php if ($years): ?>
<section class="year-ribbon" aria-labelledby="years-h">
  <div class="year-ribbon-head">
    <h2 id="years-h">Browse by year</h2>
    <div><button class="round" type="button" data-ribbon="-1" aria-label="Scroll to later years">‹</button> <button class="round" type="button" data-ribbon="1" aria-label="Scroll to earlier years">›</button></div>
  </div>
  <div class="ribbon" id="tn-ribbon" tabindex="0" aria-label="Years">
    <a href="<?= e(Url::actList($jurisdiction)) ?>"<?= $year === '' ? ' aria-current="page"' : '' ?>>All years <span><?= number_format($total_all) ?></span></a>
<?php foreach ($years as $y => $n): ?>
    <a href="<?= e(Url::actList($jurisdiction, (string) $y)) ?>"<?= (string) $y === $year ? ' aria-current="page"' : '' ?>><?= e($y) ?> <span><?= $n ?></span></a>
<?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
<form class="filter-bar" method="get" action="<?= e($action) ?>" role="search">
  <label for="f-q">Filter</label>
  <input type="search" class="input" id="f-q" name="search" value="<?= e($search) ?>" placeholder="Title or Act number, e.g. labour, 37 of 2020">
  <label for="f-year">Year</label>
  <select class="input" id="f-year" name="year" data-autosubmit>
    <option value="">All years (<?= number_format($total_all) ?>)</option>
<?php foreach ($years as $y => $n): ?>
    <option value="<?= e($y) ?>"<?= (string) $y === $year ? ' selected' : '' ?>><?= e($y) ?> (<?= $n ?>)</option>
<?php endforeach; ?>
  </select>
  <button class="btn" type="submit">Apply</button>
<?php if ($search !== '' || $year !== ''): ?>
  <a href="<?= e(Url::actList($jurisdiction)) ?>">Reset</a>
<?php endif; ?>
</form>
<div class="list-tools">
  <p class="results-bar"><?php if ($pager['total']): ?>Showing <?= $pager['from'] ?> to <?= $pager['to'] ?> of <?= number_format($pager['total']) ?> Acts<?php else: ?>No Acts<?php endif; ?></p>
<?php if ($allHere && count($acts) > 1): ?>
  <div class="sort" hidden><span id="sort-l">Sort by</span>
    <div class="seg" role="group" aria-labelledby="sort-l">
      <button type="button" data-sort="no" aria-pressed="true">Act No.</button>
      <button type="button" data-sort="sec" aria-pressed="false">Sections</button>
      <button type="button" data-sort="az" aria-pressed="false">A to Z</button>
    </div>
  </div>
<?php endif; ?>
</div>
<?php if ($acts): ?>
<div class="table-wrap">
  <table class="wikitable act-table">
    <thead><tr><th scope="col">Year</th><th scope="col">Act No.</th><th scope="col">Short title</th><th scope="col" class="num">Sections</th></tr></thead>
    <tbody>
<?php foreach ($acts as $i => $act): ?>
<?php $isBill = ($act['kind'] ?? '') === 'bill'; ?>
      <tr<?= $isBill ? ' class="is-bill"' : '' ?> data-sec="<?= (int) $act['sections'] ?>" data-dot="<?= (int) $act['sections'] ?>" data-dot-label="<?= e(($isBill ? 'Bill' : 'No. ' . $act['act_number']) . ' · ' . number_format((int) $act['sections']) . ((int) $act['sections'] === 1 ? ' section' : ' sections')) ?>" style="--i:<?= $i ?>;--w:<?= round(100 * (int) $act['sections'] / $maxSec, 1) ?>%">
        <td class="nowrap"><?= e($act['year']) ?></td>
        <td class="nowrap"><?= $isBill ? ($act['bill_number'] !== '' ? 'Bill No. ' . $no[0] . e($act['bill_number']) . $no[1] : 'Bill') : $no[0] . e($act['act_number']) . $no[1] ?></td>
        <td><a href="<?= e(Url::act($act['jurisdiction'], $act['slug'])) ?>"><?= e($act['title']) ?></a><?php if ($isBill): ?> <span class="chip gold">Bill</span><?php endif; ?></td>
        <td class="num"><?= $act['sections'] ? number_format($act['sections']) . ($isBill ? ' clauses' : '') : '–' ?><?= $act['sections'] && !$isBill ? '<span class="unit"> sections</span>' : '' ?><span class="bar" aria-hidden="true"><i></i></span></td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php else: ?>
<p class="empty pad">No Acts match these filters.</p>
<?php endif; ?>
<?= $view->partial('pager', ['pager' => $pager]) ?>
