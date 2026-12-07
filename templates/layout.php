<?php
/**
 * The one page shell: <head>, header, footer. Design "night" (owner, 2026-12-05): the fonts come from Google Fonts; the
 * progress bar, colour clouds and sky canvas behind every page are drawn by site.css and night.js. Every page template is printed in $content.
 *
 * @var LegalQueryWeb\View $view
 * @var string $content
 * @var array{title: string, description: string, canonical: ?string, robots: string,
 *   prev: ?string, next: ?string, nav: string, type: string, schema: list<array<string, mixed>>} $meta
 */
use LegalQueryWeb\Seo;

$site = $view->config['site_name'];
$title = $meta['title'] . ' | ' . $site;
$image = (string) $view->config['share_image'];
$image = str_starts_with($image, 'http') ? $image : $view->asset($image);
?>
<!doctype html>
<html lang="en-IN" class="theme-night">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?></title>
<?php if ($meta['description'] !== ''): ?>
  <meta name="description" content="<?= e($meta['description']) ?>">
<?php endif; ?>
<?php if ($meta['robots'] !== ''): ?>
  <meta name="robots" content="<?= e($meta['robots']) ?>">
<?php endif; ?>
<?php if ($meta['canonical'] !== null): ?>
  <link rel="canonical" href="<?= e($view->absolute($meta['canonical'])) ?>">
<?php endif; ?>
<?php foreach (['prev', 'next'] as $rel): ?>
<?php if ($meta[$rel]): ?>
  <link rel="<?= $rel ?>" href="<?= e($view->absolute($meta[$rel])) ?>">
<?php endif; ?>
<?php endforeach; ?>
  <meta property="og:site_name" content="<?= e($site) ?>">
  <meta property="og:type" content="<?= e($meta['type']) ?>">
  <meta property="og:title" content="<?= e($meta['title']) ?>">
<?php if ($meta['description'] !== ''): ?>
  <meta property="og:description" content="<?= e($meta['description']) ?>">
<?php endif; ?>
<?php if ($meta['canonical'] !== null): ?>
  <meta property="og:url" content="<?= e($view->absolute($meta['canonical'])) ?>">
<?php endif; ?>
  <meta property="og:locale" content="en_IN">
  <meta property="og:image" content="<?= e($image) ?>">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="theme-color" content="#121d3d">
  <link rel="icon" href="<?= e($view->asset('/assets/img/favicon.svg')) ?>" type="image/svg+xml">
  <link rel="icon" href="<?= e($view->asset('/favicon.png')) ?>" type="image/png" sizes="48x48">
  <link rel="apple-touch-icon" href="<?= e($view->asset('/assets/img/apple-touch-icon.png')) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&amp;family=Manrope:wght@400;500;600;700;800&amp;family=Noto+Sans+Devanagari:wght@500;600&amp;display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e($view->asset('/assets/css/site.css?v=95')) ?>">
<?php foreach ($meta['schema'] as $block): ?>
  <?= Seo::script($block) ?>
<?php endforeach; ?>
</head>
<body>
<div class="tn-progress" id="tn-progress" aria-hidden="true"></div>
<div class="tn-aurora" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
<canvas id="tn-sky" aria-hidden="true"></canvas>
<?= $view->partial('header', ['nav' => $meta['nav']]) ?>
<main class="container">
<?= $content ?>
</main>
<?= $view->partial('footer') ?>
<script src="<?= e($view->asset('/assets/js/site.js?v=30')) ?>" defer></script>
<script src="<?= e($view->asset('/assets/js/night.js?v=3')) ?>" defer></script>
<script src="/lib/icc-common.js?v=1.3.0"></script><script>ICC.start('act');</script>
</body>
</html>
