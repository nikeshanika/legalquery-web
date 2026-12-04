<?php
/**
 * Sections or schedules that expand in place. Each row has the provision's slug as id,
 * so ".../act#section-2" opens Section 2. There is no separate page per section (owner, 2026-11-03).
 *
 * @var LegalQueryWeb\View $view
 * @var array<string, mixed> $act
 * @var list<array<string, mixed>> $list
 * @var string $kind SECTION, SCHEDULE or CLAUSE (a Bill's; a clause's `chapter` starts a chapter heading row)
 */
$chapter = '';
?>
<div class="sec-list" data-sections>
  <div class="sec-list-head"><?= ['SCHEDULE' => 'Schedule', 'CLAUSE' => 'Clause'][$kind] ?? 'Section' ?></div>
<?php foreach ($list as $item): ?>
<?php $item['kind'] = $kind; $label = provision_label($item); ?>
<?php if (($item['chapter'] ?? '') !== '' && $item['chapter'] !== $chapter): $chapter = (string) $item['chapter']; ?>
  <h3 class="sec-chapter"><?= e($chapter) ?></h3>
<?php endif; ?>
  <details class="sec" id="<?= e($item['slug']) ?>">
    <summary>
      <span class="badge<?= $kind === 'SCHEDULE' ? ' gold' : '' ?>"><?= e($label) ?></span>
      <span class="sec-title"><?= e($item['heading'] !== '' ? $item['heading'] : $label) ?></span>
<?php if (!empty($item['linked'])): ?>
      <span class="sec-docs" title="Linked rules and notifications"><?= count($item['linked']) ?> docs</span>
<?php endif; ?>
      <span class="chev" aria-hidden="true"></span>
    </summary>
    <div class="sec-body">
      <?= $view->partial('provision-body', ['act' => $act, 'item' => $item]) ?>
    </div>
  </details>
<?php endforeach; ?>
<?php if (!$list): ?>
<?php if ($kind === 'SCHEDULE'): ?>
  <p class="empty pad">No schedules.</p>
<?php elseif ($kind === 'CLAUSE'): ?>
  <p class="empty pad">The full text is in the Bill's PDF.</p>
<?php else: ?>
<?php if (array_filter($act['files'] ?? [], static fn(array $f): bool => isset($f['sha256']))): ?>
  <p class="empty pad">The full text is in the Act's PDF.</p>
<?php else: ?>
  <p class="empty pad">No text or PDF available.</p>
<?php endif; ?>
<?php endif; ?>
<?php endif; ?>
</div>
