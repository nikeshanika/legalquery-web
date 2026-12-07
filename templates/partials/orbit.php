<?php
/**
 * The "orbit" picture of a page's hero (design "night", owner 2026-12-05): night.js draws one dot for every element of
 * the page that has `data-dot="<number>"` (bigger number = bigger dot) and `data-dot-label` (shown on hover); a click on
 * a dot opens that element's link, or scrolls to it. Decoration: the same facts are in the page's own list.
 *
 * @var string $count the number in the middle, formatted
 * @var string $unit the word under it ("Acts")
 * @var string $label what the picture shows, for screen readers
 * @var string $note the line under the picture
 */
?>
<div class="orbit-wrap">
  <div class="orbit-box">
    <canvas id="tn-orbit" role="img" aria-label="<?= e($label) ?>"></canvas>
    <div class="orbit-core" aria-hidden="true"><b><?= e($count) ?></b><span><?= e($unit) ?></span></div>
  </div>
  <p class="orbit-note"><?= e($note) ?></p>
</div>
