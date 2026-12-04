<?php
/**
 * Rows of Acts (list pages, home, search).
 *
 * @var list<array<string, mixed>> $acts index.json entries
 * @var string $open_tab Optional: the button opens this tab of each Act (category pages).
 * @var bool $show_where Optional: a Central / State chip first (search, where jurisdictions mix).
 * A row with `kind` 'bill' (Content::listed, owner 2026-12-04) is a Bill: "Bill No. 160 of 2026 · status", a Bill chip,
 * its clauses, "Read Bill".
 */
use LegalQueryWeb\Jurisdiction;
use LegalQueryWeb\Url;

$open_tab ??= '';
$show_where ??= false;
?>
<?php foreach ($acts as $act): ?>
<?php $isBill = ($act['kind'] ?? '') === 'bill'; ?>
<div class="act-row<?= $isBill ? ' is-bill' : '' ?>">
  <div class="act-main">
    <h3><a href="<?= e(Url::act($act['jurisdiction'], $act['slug'])) ?>"><?= e($act['title']) ?></a></h3>
    <div class="meta">
<?php $bits = array_filter([
    $isBill && $act['bill_number'] !== '' ? 'Bill No. ' . $act['bill_number'] . ' of ' . $act['year'] : '',
    $isBill ? $act['status'] : '',
    $act['act_number'] !== '' ? 'Act ' . $act['act_number'] . ' of ' . $act['year'] : '',
    $act['enactment_date'] !== '' ? 'Enacted ' . format_date($act['enactment_date']) : '',
    preg_replace('/^Ministry of /', '', (string) $act['ministry']),
]); ?>
      <?= e(implode(' · ', $bits)) ?>
    </div>
    <div class="chips">
<?php if ($show_where): ?>
      <span class="chip green"><?= e(Jurisdiction::short($act['jurisdiction'])) ?></span>
<?php endif; ?>
<?php if ($isBill): ?>
      <span class="chip gold">Bill</span>
      <span class="chip plain"><?= number_format($act['sections']) ?> <?= $act['sections'] === 1 ? 'clause' : 'clauses' ?></span>
<?php else: ?>
      <span class="chip plain"><?= number_format($act['sections']) ?> <?= $act['sections'] === 1 ? 'section' : 'sections' ?></span>
<?php endif; ?>
<?php if ($act['schedules']): ?>
      <span class="chip plain"><?= number_format($act['schedules']) ?> <?= $act['schedules'] === 1 ? 'schedule' : 'schedules' ?></span>
<?php endif; ?>
<?php foreach ($act['tabs'] ?? [] as $tab): ?>
      <span class="chip gold"><?= e(ucfirst($tab)) ?></span>
<?php endforeach; ?>
    </div>
  </div>
<?php if ($open_tab !== ''): ?>
  <div class="act-side"><a class="btn btn-outline sm" href="<?= e(Url::act($act['jurisdiction'], $act['slug'], $open_tab)) ?>"><?= e(ucfirst($open_tab)) ?> ›</a></div>
<?php else: ?>
  <div class="act-side"><a class="btn btn-outline sm" href="<?= e(Url::act($act['jurisdiction'], $act['slug'])) ?>"><?= $isBill ? 'Read Bill' : 'Read Act' ?></a></div>
<?php endif; ?>
</div>
<?php endforeach; ?>
