<?php

declare(strict_types=1);

namespace LegalQueryWeb;

/**
 * The jurisdictions the site knows: each is a content folder (content/<code>/), a URL segment
 * (/acts/<code>) and the names shown for it. `central` is always known; States and UTs come from
 * the export's manifest.json (App calls register()), so a State is on the site once the scraper
 * exports it. URLs /acts/<code>/... (owner, 2026-11-16; docs/URLS.md).
 */
final class Jurisdiction
{
    /** Used by the pages that are not about one jurisdiction yet: home, categories (/rules ...). */
    public const DEFAULT = 'central';

    /**
     * code => [list heading, Act Details "Jurisdiction" row].
     */
    private const ALL = [
        'central' => ['Central Acts', 'Central (Parliament of India)'],
    ];

    /**
     * The Union Territories of India (codes as the export writes them). Every other exported
     * jurisdiction except central is a State. /states lists them apart, like India Code (owner, 2026-11-23).
     */
    private const UNION_TERRITORIES = [
        'andaman-and-nicobar-islands',
        'chandigarh',
        'dadra-and-nagar-haveli-and-daman-and-diu',
        'delhi',
        'jammu-and-kashmir',
        'ladakh',
        'lakshadweep',
        'puducherry',
    ];

    /**
     * Two-letter codes of the States and UTs (ISO 3166-2:IN, as revised in 2023: CG, OD, TG, UK), shown in the badge of
     * each State box on /states and the home page (owner, 2026-11-28). A State not listed gets its initials.
     */
    private const ABBR = [
        'andaman-and-nicobar-islands' => 'AN', 'andhra-pradesh' => 'AP', 'arunachal-pradesh' => 'AR', 'assam' => 'AS',
        'bihar' => 'BR', 'chandigarh' => 'CH', 'chhattisgarh' => 'CG', 'dadra-and-nagar-haveli-and-daman-and-diu' => 'DH',
        'delhi' => 'DL', 'goa' => 'GA', 'gujarat' => 'GJ', 'haryana' => 'HR', 'himachal-pradesh' => 'HP',
        'jammu-and-kashmir' => 'JK', 'jharkhand' => 'JH', 'karnataka' => 'KA', 'kerala' => 'KL', 'ladakh' => 'LA',
        'lakshadweep' => 'LD', 'madhya-pradesh' => 'MP', 'maharashtra' => 'MH', 'manipur' => 'MN', 'meghalaya' => 'ML',
        'mizoram' => 'MZ', 'nagaland' => 'NL', 'odisha' => 'OD', 'puducherry' => 'PY', 'punjab' => 'PB',
        'rajasthan' => 'RJ', 'sikkim' => 'SK', 'tamil-nadu' => 'TN', 'telangana' => 'TG', 'tripura' => 'TR',
        'uttar-pradesh' => 'UP', 'uttarakhand' => 'UK', 'west-bengal' => 'WB',
    ];

    /** @var array<string, array{0: string, 1: string}> Exported States/UTs (register()). */
    private static array $more = [];

    /**
     * Add the exported jurisdictions (Content::jurisdictions(): code => name, e.g. "Kerala").
     * `central` keeps its own names. Replaces any earlier registration.
     *
     * @param array<string, string> $names
     */
    public static function register(array $names): void
    {
        self::$more = [];
        foreach ($names as $code => $name) {
            if (!isset(self::ALL[$code]) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string) $code)) {
                self::$more[(string) $code] = [$name . ' Acts', $name];
            }
        }
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::ALL + self::$more);
    }

    public static function isUnionTerritory(string $code): bool
    {
        return in_array($code, self::UNION_TERRITORIES, true);
    }

    public static function exists(string $code): bool
    {
        return isset(self::ALL[$code]) || isset(self::$more[$code]);
    }

    /**
     * "Central Acts", "Kerala Acts": list heading, breadcrumb and menu label.
     */
    public static function name(string $code): string
    {
        return (self::ALL + self::$more)[$code][0] ?? throw new \InvalidArgumentException("Unknown jurisdiction $code");
    }

    /**
     * "Central", "Kerala": the short label on search results, where Acts of every jurisdiction mix.
     */
    public static function short(string $code): string
    {
        return $code === self::DEFAULT ? 'Central' : self::detail($code);
    }

    /**
     * "Central (Parliament of India)", "Kerala": the Act Details row.
     */
    public static function detail(string $code): string
    {
        return (self::ALL + self::$more)[$code][1] ?? throw new \InvalidArgumentException("Unknown jurisdiction $code");
    }

    /**
     * "JK", "KA": the State's two-letter code for its badge; initials of the code's words for one not in ABBR.
     */
    public static function abbr(string $code): string
    {
        if (isset(self::ABBR[$code])) {
            return self::ABBR[$code];
        }
        $words = array_filter(explode('-', $code), static fn(string $w): bool => !in_array($w, ['and', 'of', 'the'], true));
        return strtoupper(substr(implode('', array_map(static fn(string $w): string => $w[0], $words)), 0, 3)) ?: '?';
    }

    /**
     * Regex alternation of the codes, for the router.
     */
    public static function pattern(): string
    {
        return implode('|', array_map(static fn(string $c): string => preg_quote($c, '#'), self::codes()));
    }
}
