<?php
/**
 * The States and Union Territories on the site, in two groups (States, then Union Territories, as on
 * India Code), each a box linking to its Act list with its Act and section counts (owner, 2026-11-28): centred, with the
 * State's two-letter code in a badge on top (Jurisdiction::abbr(); owner 2026-11-28, no pictures). A filter box
 * and All / States / Union Territories buttons (site.js) narrow the boxes; without JavaScript all are shown.
 *
 * @var LegalQueryWeb\View $view
 * @var array<string, list<array{code: string, name: string, acts: int, sections: int}>> $groups
 *   heading ('States', 'Union Territories') => entries, A to Z; empty groups are left out.
 */
use LegalQueryWeb\Jurisdiction;
use LegalQueryWeb\Url;

?>
<?= $view->partial('crumbs', ['crumbs' => [['Home', Url::home()]], 'current' => 'States and Union Territories']) ?>
<?php
$totals = ['places' => 0, 'acts' => 0, 'sections' => 0];
foreach ($groups as $entries) {
    foreach ($entries as $state) {
        $totals['places']++;
        $totals['acts'] += $state['acts'];
        $totals['sections'] += $state['sections'];
    }
}
$groupKey = static fn(string $heading): string => $heading === 'Union Territories' ? 'ut' : 'state';
?>
<div class="list-hero">
<div class="page-head jur-head">
  <p class="eyebrow">Acts of the States</p>
  <h1>States and <span class="yr">Union Territories</span></h1>
  <p>Acts of each State and Union Territory, with sections where available, rules, notifications and official PDFs. More States are being added.</p>
  <dl class="hero-stats">
    <div><dd data-count="<?= $totals['places'] ?>"><?= number_format($totals['places']) ?></dd><dt>States and Union Territories</dt></div>
    <div><dd data-count="<?= $totals['acts'] ?>"><?= number_format($totals['acts']) ?></dd><dt>Acts in all of them</dt></div>
    <div><dd data-count="<?= $totals['sections'] ?>"><?= number_format($totals['sections']) ?></dd><dt>sections with their text</dt></div>
  </dl>
</div>
<?= $view->partial('orbit', [
    'count' => number_format($totals['places']), 'unit' => 'States & UTs',
    'label' => $totals['places'] . ' dots in orbit, one for each State and Union Territory listed below. A bigger dot has more Acts.',
    'note' => 'One dot for each State or Union Territory. A bigger dot has more Acts.',
]) ?>
</div>
<div class="jur-tools" data-jur-tools hidden>
  <label class="jur-find">
    <span class="visually-hidden">Find a State or Union Territory</span>
    <input class="input" type="search" placeholder="Find a State or Union Territory" autocomplete="off" data-jur-find>
  </label>
  <div class="jur-tabs" role="group" aria-label="Show">
    <button type="button" class="jur-tab" aria-pressed="true" data-jur-show="all">All <span class="n"><?= $totals['places'] ?></span></button>
<?php foreach ($groups as $heading => $entries): ?>
    <button type="button" class="jur-tab" aria-pressed="false" data-jur-show="<?= e($groupKey($heading)) ?>"><?= e($heading) ?> <span class="n"><?= count($entries) ?></span></button>
<?php endforeach; ?>
  </div>
</div>
<p class="empty jur-none" data-jur-none hidden>No State or Union Territory matches.</p>
<?php foreach ($groups as $heading => $entries): ?>
<?php $groupId = 'jur-' . strtolower(str_replace(' ', '-', $heading)); ?>
<section class="jur-group" aria-labelledby="<?= e($groupId) ?>" data-jur-group="<?= e($groupKey($heading)) ?>">
  <h2 id="<?= e($groupId) ?>"><?= e($heading) ?> <span class="count"><?= count($entries) ?></span></h2>
  <ul class="card-grid state-grid">
<?php foreach ($entries as $state): ?>
    <li data-jur-name="<?= e(mb_strtolower($state['name'])) ?>">
      <a class="link-card state-card" href="<?= e(Url::actList($state['code'])) ?>" data-dot="<?= (int) $state['acts'] ?>" data-dot-label="<?= e($state['name'] . ' · ' . number_format($state['acts']) . ($state['acts'] === 1 ? ' Act' : ' Acts')) ?>">
        <span class="lc-badge" aria-hidden="true"><?= e(Jurisdiction::abbr($state['code'])) ?></span>
        <span class="lc-name"><?= e($state['name']) ?></span>
        <span class="lc-stats">
          <span><b><?= number_format($state['acts']) ?></b> <?= $state['acts'] === 1 ? 'Act' : 'Acts' ?></span>
          <span<?= $state['sections'] ? '' : ' class="is-zero"' ?>><b><?= number_format($state['sections']) ?></b> <?= $state['sections'] === 1 ? 'section' : 'sections' ?></span>
        </span>
      </a>
    </li>
<?php endforeach; ?>
  </ul>
</section>
<?php endforeach; ?>
