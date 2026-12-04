<?php
/**
 * Rows of Bills (the /bills list, home, search), like partials/act-rows.php (owner, 2026-12-04).
 *
 * @var list<array<string, mixed>> $bills content/bills/index.json entries
 */
use LegalQueryWeb\Url;

?>
<?php foreach ($bills as $bill): ?>
<div class="act-row">
  <div class="act-main">
    <h3><a href="<?= e(Url::bill($bill['slug'])) ?>"><?= e($bill['title']) ?></a></h3>
    <div class="meta">
<?php $bits = array_filter([
    ($bill['bill_number'] ?? '') !== '' ? 'Bill ' . $bill['bill_number'] . ' of ' . ($bill['year'] ?? '') : '',
    trim((string) ($bill['status'] ?? '') . (($bill['status_date'] ?? '') !== '' ? ' ' . format_date((string) $bill['status_date']) : '')),
    preg_replace('/^Ministry of /', '', (string) ($bill['ministry'] ?? '')),
]); ?>
      <?= e(implode(' · ', $bits)) ?>
    </div>
    <div class="chips">
      <span class="chip gold">Bill</span>
<?php if (!empty($bill['clauses'])): ?>
      <span class="chip plain"><?= number_format((int) $bill['clauses']) ?> <?= (int) $bill['clauses'] === 1 ? 'clause' : 'clauses' ?></span>
<?php endif; ?>
    </div>
  </div>
  <div class="act-side"><a class="btn btn-outline sm" href="<?= e(Url::bill($bill['slug'])) ?>">Read Bill</a></div>
</div>
<?php endforeach; ?>
