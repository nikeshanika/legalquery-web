<?php
/**
 * The Act's PDF at the right of the tab row: a button with a PDF icon, "PDF · English" (design "W", owner 2026-11-25;
 * button with icon, owner 2026-11-26). Every PDF of the Act
 * is in the page (ActPdf::choices: official ones first, AI translations last); site.js shows the one in the language
 * picked in the header menu (languages without a PDF of this Act are disabled there), or the first one (English)
 * when the saved language has no PDF here or without
 * JavaScript. Each link goes to the PDF's download page (/pdf?…; the PDF question, the thumbnail, Open / Download,
 * the Act's other PDFs; owner 2026-11-24). No QR code. Not archived yet → not shown (no links to India Code,
 * owner 2026-11-03).
 *
 * @var LegalQueryWeb\View $view
 * @var array<string, mixed> $act act.json
 * @var list<array<string, mixed>>|null $choices the PDFs, if not the Act's (a Bill's: ActPdf::billChoices)
 * @var bool|null $card an Act page (owner, 2026-12-05): not the button in the tab row but a box in the Act's header,
 *      right of the title, with the download page's PDF icon (drawn here so its down arrow can move: site.css)
 */
use LegalQueryWeb\ActPdf;
use LegalQueryWeb\Url;

$choices ??= ActPdf::choices($act);
if (!$choices) {
    return;
}
$first = $choices[0];
$title = static fn(array $f): string => $f['filename'] . (!empty($f['size']) ? ' · ' . format_size($f['size']) : '');
// Page with a folded corner and a red "PDF" band; aria-hidden, the link text says PDF.
$icon = '<svg class="pdf-icon" width="18" height="22" viewBox="0 0 18 22" aria-hidden="true" focusable="false">'
    . '<path d="M2.5 1.5h8.5l4.5 4.5v14.5h-13z" fill="#fff" stroke="currentColor" stroke-width="1.2" stroke-linejoin="round"/>'
    . '<path d="M11 1.5V6h4.5" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linejoin="round"/>'
    . '<rect x="0.5" y="10.5" width="13" height="6.5" rx="1" fill="#b3261e"/>'
    . '<text x="7" y="15.6" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="5.2" font-weight="700" fill="#fff">PDF</text>'
    . '</svg>';
// The picture of assets/img/pdf-thumb-demo.svg (the download page's), with the arrow in a group of its own.
$bigIcon = '<svg class="pdf-card-icon" width="85" height="110" viewBox="0 0 170 220" aria-hidden="true" focusable="false">'
    . '<path d="M52 38H112L138 64V176Q138 184 130 184H52Q44 184 44 176V46Q44 38 52 38Z" fill="#fff" stroke="#e53935" stroke-width="7" stroke-linejoin="round"/>'
    . '<path d="M112 38V58Q112 64 118 64H138" fill="none" stroke="#e53935" stroke-width="7" stroke-linejoin="round"/>'
    . '<rect x="28" y="76" width="82" height="36" rx="3" fill="#e53935"/>'
    . '<text x="69" y="102.5" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="25" font-weight="700" fill="#fff">PDF</text>'
    . '<g class="pdf-card-arrow" fill="#e53935"><rect x="83" y="124" width="16" height="26"/><path d="M70 148H112L91 172Z"/></g>'
    . '</svg>';
$langOf = static fn(array $f): string => in_array($f['lang'], ['en', 'bi', 'unknown'], true) ? '' : ' lang="' . e($f['lang']) . '"';
?>
<?php if (!empty($card)): ?>
<aside class="act-pdf act-pdf-card" data-act-pdf aria-label="PDF">
<?php foreach ($choices as $i => $file): ?>
  <a class="pdf-card-link" href="<?= e(Url::pdf($file)) ?>" rel="nofollow" title="<?= e($title($file)) ?>" data-lang="<?= e($file['lang']) ?>"<?= !empty($file['ai']) ? ' data-ai' : '' ?><?= $i ? ' hidden' : '' ?>><?= $bigIcon ?><span class="pdf-card-text"><span class="pdf-card-kind">Download PDF</span> <span class="act-pdf-lang"<?= $langOf($file) ?>><?= e($file['label']) ?></span></span></a>
<?php endforeach; ?>
</aside>
<?php return; endif; ?>
<span class="act-pdf" data-act-pdf>
<?php foreach ($choices as $i => $file): ?>
  <a class="act-pdf-link" href="<?= e(Url::pdf($file)) ?>" rel="nofollow" title="<?= e($title($file)) ?>" data-lang="<?= e($file['lang']) ?>"<?= !empty($file['ai']) ? ' data-ai' : '' ?><?= $i ? ' hidden' : '' ?>><?= $icon ?><span class="act-pdf-kind">PDF</span> <span class="act-pdf-lang"<?= $langOf($file) ?>><?= e($file['label']) ?></span></a>
<?php endforeach; ?>
</span>
