<?php
/**
 * Home page (design "night", owner 2026-12-05: the top like the Act list's hero, with the orbit showing the categories;
 * before: redesigned 2026-11-28): a hero with the search and
 * example searches, then the count tiles (left, 2 × 2; "Years" links /acts/central/years) and
 * the recent Central Acts (right; owner 2026-11-30, the years box is gone), then the category boxes (no State boxes since
 * 2026-11-30, owner: the "State Government Acts" box links /states). Same boxes as /states (.stat-tiles, .card-grid,
 * .link-card). No outside reference links (owner 2026-11-03).
 *
 * @var LegalQueryWeb\View $view
 * @var array{acts: int, state_acts: int, states_only: int, ut_acts: int, sections: int, schedules: int} $counts
 *   (sections, schedules: Central; state_acts = states_only + ut_acts)
 * @var list<array<string, mixed>> $latest
 * @var int $year_count
 * @var array{0?: string, 1?: string} $year_span oldest and newest year with a Central Act
 * @var array<string, int> $categories linked-document tab => number of Acts
 * @var string $updated
 */
use LegalQueryWeb\Controller\ActController;
use LegalQueryWeb\Jurisdiction;
use LegalQueryWeb\Url;

$several = count(Jurisdiction::codes()) > 1;
// Well-known Acts (owner, 2026-12-05).
$examples = ['Bharatiya Nyaya Sanhita', 'Constitution of India', 'Right to Information', 'Consumer Protection'];
?>
<div class="list-hero home-hero-open">
<section class="page-head">
  <p class="eyebrow">Central, State and Union Territory Acts</p>
  <h1>Laws of <span class="yr">India</span></h1>
  <p>Central Acts and Acts of States and Union Territories, with sections, schedules, rules, notifications and official PDFs in English and <span lang="hi">हिन्दी</span>.</p>
  <form class="hero-search" action="/search" method="get" role="search">
    <input class="input" type="search" name="q" placeholder="Search an Act title, number or section" aria-label="Search Acts and sections" autofocus>
    <button class="btn btn-primary" type="submit">Search</button>
  </form>
  <p class="hero-try"><span>Try:</span>
<?php foreach ($examples as $q): ?>
    <a href="/search?q=<?= e(rawurlencode($q)) ?>"><?= e($q) ?></a>
<?php endforeach; ?>
  </p>
</section>
<?= $view->partial('orbit', [
    'count' => number_format($counts['acts']), 'unit' => 'Central Acts',
    'label' => (count($categories) + 1) . ' dots in orbit, one for each category listed below. A bigger dot has more Acts.',
    'note' => 'One dot for each category below. A bigger dot has more Acts.',
]) ?>
</div>

<div class="home-grid home-top">
  <dl class="stat-tiles home-stats">
    <div><dt><a href="<?= e(Url::actList(Jurisdiction::DEFAULT)) ?>">Central Government Acts</a></dt><dd data-count="<?= (int) $counts['acts'] ?>"><?= number_format($counts['acts']) ?></dd></div>
<?php if ($several): ?>
    <div><dt><a href="<?= e(Url::states()) ?>#jur-states">State Government Acts</a></dt><dd data-count="<?= (int) $counts['states_only'] ?>"><?= number_format($counts['states_only']) ?></dd></div>
<?php endif; ?>
<?php if ($counts['ut_acts'] > 0): ?>
    <div><dt><a href="<?= e(Url::states()) ?>#jur-union-territories">Union Territories</a></dt><dd data-count="<?= (int) $counts['ut_acts'] ?>"><?= number_format($counts['ut_acts']) ?></dd></div>
<?php endif; ?>
    <div><dt><a href="<?= e(Url::years(Jurisdiction::DEFAULT)) ?>">Acts by year</a></dt><dd><?php if ($year_span): ?><?= e($year_span[0]) ?>–<?= e($year_span[1]) ?><span class="dd-note"><?= number_format($year_count) ?> years</span><?php else: ?><?= number_format($year_count) ?><?php endif; ?></dd></div>
  </dl>
  <section class="home-panel">
    <h2>Recent Central Acts</h2>
    <ul class="recent-acts">
<?php foreach ($latest as $act): ?>
      <li>
        <a href="<?= e(Url::act($act['jurisdiction'], $act['slug'])) ?>"><?= e($act['title']) ?></a>
<?php if (($act['kind'] ?? '') === 'bill'): ?>
        <span class="note">Bill<?= $act['bill_number'] !== '' ? ' No. ' . e($act['bill_number']) . ' of ' . e($act['year']) : '' ?></span>
<?php elseif ($act['act_number'] !== ''): ?>
        <span class="note">Act <?= e($act['act_number']) ?> of <?= e($act['year']) ?></span>
<?php endif; ?>
      </li>
<?php endforeach; ?>
    </ul>
    <p class="panel-more"><a href="<?= e(Url::actList(Jurisdiction::DEFAULT)) ?>">All <?= number_format($counts['acts']) ?> Central Acts →</a></p>
<?php if ($updated !== ''): ?>
    <p class="note home-updated">Archive updated <?= e(format_date($updated)) ?>.</p>
<?php endif; ?>
  </section>
</div>

<section class="home-sec">
  <h2>Browse by category</h2>
  <ul class="card-grid sm">
    <li><a class="link-card" href="<?= e(Url::actList(Jurisdiction::DEFAULT)) ?>" data-dot="<?= (int) $counts['acts'] ?>" data-dot-label="Acts · <?= number_format($counts['acts']) ?> Central Acts"><span class="lc-name">Acts</span><span class="lc-stats"><span><b><?= number_format($counts['acts']) ?></b> Central Acts</span></span></a></li>
<?php foreach ($categories as $tab => $n): ?>
    <li><a class="link-card" href="<?= e(Url::category($tab)) ?>" data-dot="<?= (int) $n ?>" data-dot-label="<?= e(collection_label(ActController::TABS[$tab], true) . ' · under ' . number_format($n) . ($n === 1 ? ' Act' : ' Acts')) ?>"><span class="lc-name"><?= e(collection_label(ActController::TABS[$tab], true)) ?></span><span class="lc-stats"><span>under <b><?= number_format($n) ?></b> <?= $n === 1 ? 'Act' : 'Acts' ?></span></span></a></li>
<?php endforeach; ?>
  </ul>
</section>

