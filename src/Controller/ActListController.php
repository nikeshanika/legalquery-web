<?php

declare(strict_types=1);

namespace LegalQueryWeb\Controller;

use LegalQueryWeb\HttpError;
use LegalQueryWeb\Jurisdiction;
use LegalQueryWeb\Pager;
use LegalQueryWeb\Redirect;
use LegalQueryWeb\Search;
use LegalQueryWeb\Url;

/**
 * /acts/{jurisdiction}[/{year}][/page/N][?search=...]: paged list of Acts (/acts/central ...), and
 * /acts/{jurisdiction}/years: every year with its number of Acts, by decade (owner, 2026-11-30).
 */
final class ActListController extends Controller
{
    public function years(string $jurisdiction): void
    {
        $years = $this->content->years($jurisdiction);
        if (!$years) {
            throw new HttpError(404);
        }
        $decades = [];
        foreach ($years as $year => $count) {
            $decades[intdiv((int) $year, 10) * 10 . 's'][(string) $year] = $count;
        }
        $name = Jurisdiction::name($jurisdiction);
        $crumbs = [['Home', Url::home()]];
        if ($jurisdiction !== Jurisdiction::DEFAULT) {
            $crumbs[] = ['States', Url::states()];
        }
        $crumbs[] = [$name, Url::actList($jurisdiction)];
        $this->view->page('years', [
            'heading' => "$name by year",
            'crumbs' => $crumbs,
            'jurisdiction' => $jurisdiction,
            'decades' => $decades,
            'total' => array_sum($years),
        ], [
            'nav' => self::nav($jurisdiction),
            'title' => "$name by year",
            'description' => "$name of India by year of enactment: " . count($years) . ' years, from '
                . array_key_last($years) . ' to ' . array_key_first($years) . ', with full text and official PDFs.',
            'canonical' => Url::years($jurisdiction),
        ]);
    }

    /**
     * Years and their counts for the year dropdown, the Bills (Content::listed) counted in their year.
     *
     * @return array<string, int>
     */
    private function yearCounts(string $jurisdiction): array
    {
        $years = $this->content->years($jurisdiction);
        foreach ($this->content->listed($jurisdiction) as $row) {
            if (($row['kind'] ?? '') === 'bill' && $row['year'] !== '') {
                $years[$row['year']] = ($years[$row['year']] ?? 0) + 1;
            }
        }
        krsort($years);
        return $years;
    }

    public function index(string $jurisdiction, string $year = '', string $page = ''): void
    {
        $search = $this->queryString('search');
        // The year dropdown submits ?year=; send it to that year's own URL.
        if (array_key_exists('year', $this->query)) {
            $chosen = $this->queryString('year', 4);
            $target = Url::actList($jurisdiction, preg_match('/^\d{4}$/', $chosen) ? $chosen : '');
            throw new Redirect(Url::paged($target, 1, ['search' => $search]), 302);
        }
        $base = Url::actList($jurisdiction, $year);
        $link = fn(int $n): string => Url::paged($base, $n, ['search' => $search]);
        $number = Pager::number($page, $link);

        // Central: the Bills first (owner, 2026-12-04; Content::listed), also on their year's page.
        $acts = $this->content->listed($jurisdiction);
        if ($year !== '') {
            $acts = array_values(array_filter($acts, fn(array $a): bool => $a['year'] === $year));
            if (!$acts) {
                throw new HttpError(404);
            }
        }
        if ($search !== '') {
            $acts = Search::acts($acts, $search);
        }
        $pager = Pager::make($number, count($acts), $this->perPage(), $link);

        $name = Jurisdiction::name($jurisdiction);
        $title = $year === '' ? $name : "$name of $year";
        // The page heading of a State's list says "Andhra Pradesh Government Acts" (owner, 2026-11-30); Union
        // Territories (most have no government of their own) and Central keep "Delhi Acts", "Central Acts". The
        // <title>, the breadcrumb and the menu keep the short name.
        $headName = $jurisdiction !== Jurisdiction::DEFAULT && !Jurisdiction::isUnionTerritory($jurisdiction)
            ? Jurisdiction::detail($jurisdiction) . ' Government Acts' : $name;
        // The full Central list (/acts/central and its pages, not the year lists) says "Central Government Acts" (owner, 2026-11-30).
        if ($jurisdiction === Jurisdiction::DEFAULT && $year === '') {
            $headName = 'Central Government Acts';
        }
        $crumbs = [['Home', Url::home()]];
        if ($jurisdiction !== Jurisdiction::DEFAULT) {
            $crumbs[] = ['States', Url::states()];
        }
        if ($year !== '') {
            $crumbs[] = [$name, Url::actList($jurisdiction)];
        }
        $this->view->page('act-list', [
            'heading' => $year === '' ? $headName : "$headName of $year",
            // The breadcrumb's last item keeps the short name ("Central Acts", "Andhra Pradesh Acts"; owner, 2026-11-30).
            'crumb' => $title,
            'crumbs' => $crumbs,
            'acts' => array_slice($acts, $pager['offset'], $pager['per_page']),
            'pager' => $pager,
            'search' => $search,
            'jurisdiction' => $jurisdiction,
            'year' => $year,
            'years' => $this->yearCounts($jurisdiction),
            'total_all' => count($this->content->listed($jurisdiction)),
        ], [
            'nav' => self::nav($jurisdiction),
            'title' => $this->withPage($title, $number),
            'description' => $this->describePage($year === ''
                ? "All $name of India with full text, sections and official PDFs."
                : "$name of India enacted in $year, with full text, sections and official PDFs.", $number),
            'canonical' => Url::paged($base, $number),
            // Filtered results are thin, near-duplicate pages: keep them out of the index.
            'robots' => $search !== '' ? 'noindex, follow' : '',
            'prev' => $pager['prev'],
            'next' => $pager['next'],
        ]);
    }
}
