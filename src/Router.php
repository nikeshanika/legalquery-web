<?php

declare(strict_types=1);

namespace LegalQueryWeb;

use LegalQueryWeb\Controller\ActController;
use LegalQueryWeb\Controller\ActListController;
use LegalQueryWeb\Controller\BillController;
use LegalQueryWeb\Controller\CategoryController;
use LegalQueryWeb\Controller\FileController;
use LegalQueryWeb\Controller\HomeController;
use LegalQueryWeb\Controller\PageController;
use LegalQueryWeb\Controller\SearchController;
use LegalQueryWeb\Controller\StatesController;
use LegalQueryWeb\Controller\SeoController;

/**
 * URL patterns -> controller methods. Named groups become the method's arguments;
 * a group that did not match is passed as ''. The first matching pattern wins, so
 * fixed paths come before the patterns with an Act slug.
 */
final class Router
{
    private const SLUG = '(?<act>[a-z0-9]+(?:-[a-z0-9]+)*)';
    private const PAGE = '(?:/page/(?<page>\d+))?';
    private const TABS = 'rules|notifications|regulations|orders|ordinances|statutes|circulars|appendices|amendments';

    /**
     * @return list<array{0: string, 1: array{0: class-string, 1: string}}>
     */
    public static function routes(): array
    {
        $list = '/acts/(?<jurisdiction>' . Jurisdiction::pattern() . ')';
        $act = $list . '/' . self::SLUG;
        return [
            ['#^/$#', [HomeController::class, 'index']],
            ['#^/acts$#', [HomeController::class, 'acts']],
            ['#^/search' . self::PAGE . '$#', [SearchController::class, 'index']],
            ['#^/states$#', [StatesController::class, 'index']],
            ['#^/bills$#', [BillController::class, 'index']],
            ['#^/bills/(?<bill>[a-z0-9]+(?:-[a-z0-9]+)*)' . self::PAGE . '$#', [BillController::class, 'clauses']],
            ['#^/bills/(?<bill>[a-z0-9]+(?:-[a-z0-9]+)*)/details$#', [BillController::class, 'details']],
            ['#^/bills/(?<bill>[a-z0-9]+(?:-[a-z0-9]+)*)/annexure$#', [BillController::class, 'annexure']],
            ['#^/bills/(?<bill>[a-z0-9]+(?:-[a-z0-9]+)*)/(?<clause>clause-[a-z0-9-]+)$#', [BillController::class, 'clause']],
            ['#^/(?<page>' . implode('|', array_keys(PageController::PAGES)) . ')$#', [PageController::class, 'show']],
            ['#^/sitemap\.xml$#', [SeoController::class, 'sitemap']],
            ['#^/sitemap-(?<part>\d+)\.xml$#', [SeoController::class, 'sitemapPart']],
            ['#^/robots\.txt$#', [SeoController::class, 'robots']],
            ['#^/pdf-question$#', [FileController::class, 'question']],
            ['#^/pdf$#', [FileController::class, 'page']],
            ['#^/files/(?<sha>[0-9a-f]{64})/(?<name>[A-Za-z0-9._-]{1,120})$#', [FileController::class, 'pdf']],
            ['#^/(?<category>' . self::TABS . ')' . self::PAGE . '$#', [CategoryController::class, 'index']],
            ['#^' . $list . '/(?<name>[a-z0-9]+(?:-[a-z0-9]+)*)\.pdf$#', [FileController::class, 'actPdf']],
            ['#^' . $list . '/years$#', [ActListController::class, 'years']],
            ['#^' . $list . self::PAGE . '$#', [ActListController::class, 'index']],
            ['#^' . $list . '/(?<year>\d{4})' . self::PAGE . '$#', [ActListController::class, 'index']],
            ['#^' . $act . self::PAGE . '$#', [ActController::class, 'sections']],
            ['#^' . $act . '/schedules$#', [ActController::class, 'schedules']],
            ['#^' . $act . '/details$#', [ActController::class, 'details']],
            ['#^' . $act . '/(?<tab>' . self::TABS . ')' . self::PAGE . '$#', [ActController::class, 'tab']],
            ['#^' . $act . '/(?<provision>section-[a-z0-9-]+|[a-z]+-schedule|schedule-\d+)$#', [ActController::class, 'provision']],
        ];
    }

    /**
     * @return array{0: array{0: class-string, 1: string}, 1: array<string, string>}|null
     */
    public static function match(string $path): ?array
    {
        foreach (self::routes() as [$pattern, $handler]) {
            if (preg_match($pattern, $path, $m)) {
                $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
                return [$handler, $params];
            }
        }
        return null;
    }
}
