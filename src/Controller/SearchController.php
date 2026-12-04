<?php

declare(strict_types=1);

namespace LegalQueryWeb\Controller;

use LegalQueryWeb\Jurisdiction;
use LegalQueryWeb\Pager;
use LegalQueryWeb\Search;
use LegalQueryWeb\Url;

/**
 * /search?q=...: Acts first, then sections and schedules, of every jurisdiction, in one paged list.
 */
final class SearchController extends Controller
{
    public function index(string $page = ''): void
    {
        $q = $this->queryString('q');
        $link = fn(int $n): string => Url::search($q, $n);
        $number = Pager::number($page, $link);

        $results = [];
        if ($q !== '') {
            $acts = $sets = [];
            foreach (Jurisdiction::codes() as $code) {
                $own = $this->content->acts($code);
                $acts = [...$acts, ...$own];
                $sets[$code] = ['rows' => $this->content->searchRows($code), 'acts' => $own];
            }
            // Bills first (owner, 2026-12-04): few, and recent. Search::acts matches title, number and year.
            foreach (Search::acts(array_map(static fn(array $b): array => $b + ['act_number' => (string) ($b['bill_number'] ?? ''), 'year' => (string) ($b['year'] ?? '')], $this->content->bills()), $q) as $bill) {
                $results[] = ['type' => 'bill', 'bill' => $bill];
            }
            foreach (Search::acts($acts, $q) as $act) {
                $results[] = ['type' => 'act', 'act' => $act];
            }
            // A section belongs to the Act of its own jurisdiction: Act slugs are unique only within one.
            foreach (Search::provisionsByJurisdiction($sets, $q) as $hit) {
                $results[] = ['type' => 'provision'] + $hit;
            }
            $bills = array_column($this->content->bills(), null, 'slug');
            foreach (Search::provisions($this->content->billSearchRows(), $bills, $q) as $hit) {
                $results[] = ['type' => 'clause', 'bill' => $hit['act']] + $hit;
            }
        }
        $pager = Pager::make($number, count($results), $this->perPage(), $link);
        $shown = array_slice($results, $pager['offset'], $pager['per_page']);
        foreach ($shown as &$hit) {
            if ($hit['type'] === 'clause') {
                $bill = $this->content->bill((string) $hit['bill']['slug']);
                $at = $bill ? array_search($hit['slug'], array_column($bill['clauses'], 'slug'), true) : false;
                $hit['url'] = $at === false ? Url::bill((string) $hit['bill']['slug']) : Url::clause((string) $hit['bill']['slug'], $hit['slug'], intdiv((int) $at, BillController::PER_PAGE) + 1);
            }
            if ($hit['type'] === 'provision') {
                // Only the hits on this page: each needs its Act's section list for the page number.
                [$where, $slug] = [$hit['act']['jurisdiction'], $hit['act']['slug']];
                $act = $this->content->act($where, $slug);
                $hit['url'] = ($act ? $this->provisionUrl($act, $hit['slug']) : null) ?? Url::act($where, $slug);
            }
        }
        unset($hit);
        $this->view->page('search', [
            'q' => $q,
            'results' => $shown,
            'pager' => $pager,
        ], [
            'title' => $this->withPage($q !== '' ? "Search: $q" : 'Search', $number),
            'robots' => 'noindex, follow',
            'canonical' => null,
            'nav' => 'search',
        ]);
    }
}
