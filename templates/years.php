<?php
/**
 * /acts/{jurisdiction}/years: every year with Acts, newest first, grouped by decade; each year is a box like the State
 * boxes (owner, 2026-11-30: centred, the year, then its number of Acts) and links its list
 * (/acts/central/2020). Linked from the home page's "Years" box (owner, 2026-11-30).
 *
 * @var LegalQueryWeb\View $view
 * @var string $heading
 * @var list<array{0: string, 1: string}> $crumbs
 * @var string $jurisdiction
 * @var array<string, array<string, int>> $decades "2020s" => [year => number of Acts], newest first
 * @var int $total
 */
use LegalQueryWeb\Url;

?>
<?= $view->partial('crumbs', ['crumbs' => $crumbs, 'current' => 'By year']) ?>
<?php $nYears = array_sum(array_map('count', $decades)); ?>
<div class="list-hero">
<div class="page-head">
  <p class="eyebrow">Year of enactment</p>
  <h1><?= preg_replace('/(year)$/', '<span class="yr">$1</span>', e($heading)) ?></h1>
  <p><?= number_format($total) ?> Acts in <?= number_format($nYears) ?> years. Open a year to see its Acts.</p>
  <dl class="hero-stats">
    <div><dd data-count="<?= (int) $total ?>"><?= number_format($total) ?></dd><dt>Acts in all</dt></div>
    <div><dd data-count="<?= $nYears ?>"><?= number_format($nYears) ?></dd><dt>years with Acts</dt></div>
    <div><dd data-count="<?= count($decades) ?>"><?= number_format(count($decades)) ?></dd><dt>decades, <?= e((string) array_key_last($decades)) ?> to <?= e((string) array_key_first($decades)) ?></dt></div>
  </dl>
</div>
<?= $view->partial('orbit', [
    'count' => number_format($total), 'unit' => 'Acts',
    'label' => count($decades) . ' dots in orbit, one for each decade listed below. A bigger dot has more Acts.',
    'note' => 'One dot for each decade. A bigger dot has more Acts.',
]) ?>
</div>
<?php foreach ($decades as $decade => $years): ?>
<section class="year-decade">
  <h2 data-dot="<?= array_sum($years) ?>" data-dot-label="<?= e($decade . ' · ' . number_format(array_sum($years)) . (array_sum($years) === 1 ? ' Act' : ' Acts')) ?>"><?= e($decade) ?> <span class="count"><?= number_format(array_sum($years)) ?> <?= array_sum($years) === 1 ? 'Act' : 'Acts' ?></span></h2>
  <ul class="card-grid sm state-grid year-grid">
<?php foreach ($years as $year => $n): ?>
    <li><a class="link-card state-card" href="<?= e(Url::actList($jurisdiction, (string) $year)) ?>"><span class="lc-name"><?= e((string) $year) ?></span><span class="lc-stats"><span><b><?= number_format($n) ?></b> <?= $n === 1 ? 'Act' : 'Acts' ?></span></span></a></li>
<?php endforeach; ?>
  </ul>
</section>
<?php endforeach; ?>
