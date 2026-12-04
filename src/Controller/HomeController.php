<?php

declare(strict_types=1);

namespace LegalQueryWeb\Controller;

use LegalQueryWeb\Jurisdiction;
use LegalQueryWeb\Redirect;
use LegalQueryWeb\Seo;
use LegalQueryWeb\Url;

/**
 * Home page (laid out like India Code's home): search band, counts, latest Acts, browse by year,
 * browse by category. The lists are Central Acts (Jurisdiction::DEFAULT); the search and the State Acts
 * card cover the States and UTs too.
 */
final class HomeController extends Controller
{
    public function index(): void
    {
        $acts = $this->content->acts(Jurisdiction::DEFAULT);
        $manifest = $this->content->manifest();
        $counts = $this->content->counts(Jurisdiction::DEFAULT);
        $this->view->page('home', [
            'counts' => [
                'acts' => count($acts),
                // Every exported State / UT (manifest.json), for the State Acts card.
                'state_acts' => $this->stateActs(),
                // The home boxes split them (owner, 2026-11-30): States alone, then Union Territories alone.
                'ut_acts' => $ut = $this->stateActs(true),
                'states_only' => $this->stateActs() - $ut,
                'sections' => (int) ($counts['sections'] ?? array_sum(array_column($acts, 'sections'))),
                'schedules' => (int) ($counts['schedules'] ?? array_sum(array_column($acts, 'schedules'))),
            ],
            // Five, so the list and the 2 × 2 count boxes beside it are about as tall (owner, 2026-11-30); the Bills
            // first (owner, 2026-12-04), then the newest Acts.
            'latest' => array_slice($this->content->listed(Jurisdiction::DEFAULT), 0, 5),
            'year_count' => count($years = $this->content->years(Jurisdiction::DEFAULT)),
            // Oldest and newest year with a Central Act, for the "Acts by year" box (newest first in $years).
            'year_span' => $years ? [(string) array_key_last($years), (string) array_key_first($years)] : [],
            'categories' => $this->content->categories(Jurisdiction::DEFAULT, array_keys(ActController::TABS)),
            'updated' => (string) ($manifest['exported_at'] ?? ''),
        ], [
            'title' => 'Laws of India – Central and State Acts, sections and PDFs',
            'description' => 'Read Central Acts and Acts of States and Union Territories section by section, '
                . 'with schedules, rules, notifications and official PDFs.',
            'nav' => 'home',
            'schema' => [Seo::website($this->config['site_name'], $this->absolute())],
        ]);
    }

    /**
     * Acts of every exported State and UT, or of the Union Territories only.
     */
    private function stateActs(bool $utOnly = false): int
    {
        $total = 0;
        foreach (array_keys($this->content->jurisdictions()) as $code) {
            if ($code !== Jurisdiction::DEFAULT && (!$utOnly || Jurisdiction::isUnionTerritory($code))) {
                $total += (int) ($this->content->counts($code)['acts'] ?? 0);
            }
        }
        return $total;
    }

    /**
     * /acts has no page of its own; the home page is the Laws landing.
     */
    public function acts(): void
    {
        throw new Redirect(Url::home(), 301);
    }
}
