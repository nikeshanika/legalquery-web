<?php

/**
 * Small helpers used by templates.
 */

declare(strict_types=1);

/**
 * Escapes text for HTML. Use it for every value printed in a template, except
 * section/summary HTML, which the scraper's export has already sanitised.
 */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * "2026-04-09" -> "9 Apr 2026"; anything else is returned as is.
 */
function format_date(?string $iso): string
{
    $iso = (string) $iso;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', substr($iso, 0, 10));
    return $date ? $date->format('j M Y') : $iso;
}

function format_size(?int $bytes): string
{
    if (!$bytes) {
        return '';
    }
    if ($bytes < 1024 * 1024) {
        return max(1, (int) round($bytes / 1024)) . ' KB';
    }
    return number_format($bytes / 1024 / 1024, 1) . ' MB';
}

/**
 * Label for a linked-document collection or tab, e.g. RULE -> Rule / Rules.
 */
function collection_label(string $collection, bool $plural = false): string
{
    $labels = [
        'RULE' => ['Rule', 'Rules'],
        'NOTIFICATION' => ['Notification', 'Notifications'],
        'REGULATION' => ['Regulation', 'Regulations'],
        'ORDER' => ['Order', 'Orders'],
        'ORDINANCE' => ['Ordinance', 'Ordinances'],
        'STATUTE' => ['Statute', 'Statutes'],
        'CIRCULAR' => ['Circular', 'Circulars'],
        'APPENDIX' => ['Appendix', 'Appendices'],
        'ACT_AMENDMENT' => ['Amendment', 'Amendments'],
    ];
    if (isset($labels[$collection])) {
        return $labels[$collection][$plural ? 1 : 0];
    }
    $word = ucwords(strtolower(str_replace('_', ' ', $collection ?: 'Document')));
    return $plural ? $word . 's' : $word;
}

/**
 * "Section 2A", or "First Schedule" from the slug "first-schedule".
 *
 * @param array<string, mixed> $item A section (number) or schedule (kind SCHEDULE, slug).
 */
function provision_label(array $item): string
{
    if (($item['kind'] ?? 'SECTION') === 'SCHEDULE') {
        return ucwords(str_replace('-', ' ', (string) $item['slug']));
    }
    // A Bill's clauses (owner, 2026-12-04).
    $noun = ($item['kind'] ?? 'SECTION') === 'CLAUSE' ? 'Clause' : 'Section';
    $number = trim((string) ($item['number'] ?? ''));
    return $number !== '' ? "$noun $number" : $noun;
}

/**
 * "Section 2A: Definitions" or "First Schedule". Schedule headings usually just repeat
 * the label ("THE FIRST SCHEDULE"), so they are left out then.
 *
 * @param array<string, mixed> $item
 */
function provision_heading(array $item): string
{
    $label = provision_label($item);
    $heading = rtrim(trim((string) ($item['heading'] ?? '')), '.');
    $repeats = ($item['kind'] ?? '') === 'SCHEDULE'
        && str_contains(mb_strtolower($heading), mb_strtolower($label));
    return $heading !== '' && !$repeats ? "$label: $heading" : $label;
}

/**
 * Plain text extracted from a PDF (schedules), tidied for display only: trailing spaces cut, runs of
 * blank lines become one. The words themselves are not touched.
 */
function tidy_text(string $text): string
{
    $lines = array_map('rtrim', preg_split('/\R/u', $text) ?: []);
    return trim(preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)) ?? '', "\n");
}

/**
 * At most $max characters, then "…" (the PDF name under the Act's thumbnail, like India Code).
 * Counts whole letters (\X), so a Devanagari vowel sign is never cut off its consonant.
 */
function short_text(string $text, int $max = 12): string
{
    preg_match_all('/\X/u', $text, $m);
    return count($m[0]) > $max ? implode('', array_slice($m[0], 0, $max)) . '…' : $text;
}

/**
 * PDF languages: code => [name, URL word] (ActPdf). Order = button order.
 */
const PDF_LANGUAGES = [
    'en' => ['English', 'english'],
    'bi' => ['English + हिन्दी', 'english-hindi'],
    'hi' => ['हिन्दी', 'hindi'],
    'as' => ['অসমীয়া', 'assamese'],
    'bn' => ['বাংলা', 'bengali'],
    'gu' => ['ગુજરાતી', 'gujarati'],
    'kn' => ['ಕನ್ನಡ', 'kannada'],
    'ml' => ['മലയാളം', 'malayalam'],
    'or' => ['ଓଡ଼ିଆ', 'odia'],
    'pa' => ['ਪੰਜਾਬੀ', 'punjabi'],
    'ta' => ['தமிழ்', 'tamil'],
    'te' => ['తెలుగు', 'telugu'],
];

/**
 * Every archived PDF of a document or Act, one choice per file, for the language buttons (owner,
 * 2026-11-18: show all available languages; replaces "English only", 2026-11-04). Order: English,
 * Bilingual, Hindi, the State languages (Gujarati, Malayalam … owner, 2026-11-23), unknown. The same file (sha256) is listed once; files not archived yet are skipped.
 *
 * Each choice is the file entry plus `lang` (en|bi|hi, a State language code from PDF_LANGUAGES, or
 * unknown) and `label` ("English", "हिन्दी", "English + हिन्दी", "ગુજરાતી" …, "PDF"): each language
 * by its own name, as India Code names Hindi. A file the export labels `en` whose India Code name starts with H and a
 * digit (H2018-17.pdf, h201949.pdf) is a Hindi PDF mislabelled by the export, shown as Hindi until the
 * export fixes it. Two files with the same label get "2", "3" after it.
 *
 * @param list<array<string, mixed>> $files
 *
 * @return list<array<string, mixed>>
 */
function pdf_choices(array $files): array
{
    $order = array_flip(array_keys(PDF_LANGUAGES));
    $names = array_map(static fn(array $l): string => $l[0], PDF_LANGUAGES);
    $seen = [];
    $choices = [];
    foreach ($files as $i => $file) {
        $sha = (string) ($file['sha256'] ?? '');
        if ($sha === '' || isset($seen[$sha])) {
            continue;
        }
        $seen[$sha] = true;
        $lang = (string) ($file['language'] ?? 'unknown');
        if ($lang === 'en' && preg_match('/^h\d/i', (string) ($file['filename'] ?? ''))) {
            $lang = 'hi';
        }
        $lang = isset($order[$lang]) ? $lang : 'unknown';
        $choices[] = [$order[$lang] ?? count($order), $i, $file + ['lang' => $lang, 'label' => $names[$lang] ?? 'PDF']];
    }
    usort($choices, static fn(array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
    $choices = array_column($choices, 2);
    $count = array_count_values(array_column($choices, 'label'));
    $n = [];
    foreach ($choices as &$choice) {
        $label = $choice['label'];
        if ($count[$label] > 1) {
            $n[$label] = ($n[$label] ?? 0) + 1;
            if ($n[$label] > 1) {
                $choice['label'] = $label . ' ' . $n[$label];
            }
        }
    }
    unset($choice);
    return $choices;
}

/**
 * An Act's name as shown on the site (owner, 2026-12-01): a name written in CAPITAL LETTERS (many State and UT
 * records on India Code) in Title Case, and the first letter always a capital ("the Andhra Pradesh … Act" →
 * "The Andhra Pradesh … Act"). Only the case changes: words, spelling, brackets, punctuation and years stay as they
 * are, and URLs and slugs are never built from it. Names already in mixed case only get the first capital.
 *
 * Title Case rules: every word starts with a capital, except small words (and, of, the …) that are not the first
 * word or the first word in brackets; kept in capitals: Roman numerals (II, IV, XII), abbreviations with dots (U.P.,
 * A.D., initials like "D."), words without vowels (MP, GST, NCT) and a few known acronyms (VAT, AIDS, OBC …);
 * ordinals after a number in lower case (1ST → 1st).
 */
function act_title(string $title): string
{
    static $cache = [];
    if (isset($cache[$title])) {
        return $cache[$title];
    }
    $out = $title;
    preg_match_all('/[A-Za-z]/', $title, $latin);
    if ($latin[0] && !preg_match('/[a-z]/', $title)) {
        $small = ['a', 'an', 'the', 'and', 'or', 'nor', 'but', 'of', 'in', 'on', 'at', 'to', 'for', 'by', 'as', 'from', 'with', 'into', 'upon', 'via', 'vs', 'cum'];
        $acronyms = ['VAT', 'AIDS', 'OBC', 'OBCS', 'NRI', 'NRIS', 'IIT', 'IIM', 'AIIMS', 'NIT', 'IIIT', 'SEZ', 'MSME', 'ICAR', 'ISRO', 'UNESCO', 'NOIDA'];
        $first = true;     // the next word starts the name or a bracket
        $out = preg_replace_callback("/[A-Za-z0-9][A-Za-z0-9.'’]*/u", static function (array $m) use (&$first, $small, $acronyms, $title): string {
            $word = $m[0];
            $start = $first;
            $first = false;
            $letters = preg_replace('/[^A-Za-z]/', '', $word);
            if ($letters === '') {
                return $word;
            }
            if (preg_match('/^\d/', $word)) {                       // 1ST, 2ND, 73RD
                return strtolower($word);
            }
            if (preg_match('/^(?:[A-Z]\.)+[A-Z]?\.?$/', $word)) {   // U.P., A.D., D.
                return $word;
            }
            if (strlen($letters) >= 2 && preg_match('/^M{0,3}(CM|CD|D?C{0,3})(XC|XL|L?X{0,3})(IX|IV|V?I{0,3})$/', $letters) && !in_array($letters, ['MI', 'DI', 'CI', 'LI', 'MIX', 'DIV', 'CIVIL', 'MID', 'LID', 'DID'], true)) {
                return $word;                                       // Roman numerals II, IV, XII
            }
            $titles = ['ST', 'DR', 'MR', 'MRS', 'MS', 'SMT', 'JR', 'SR'];  // St. Xavier's, Dr., Smt.: words, not acronyms
            if (in_array($letters, $acronyms, true) || (strlen($letters) >= 2 && !in_array($letters, $titles, true) && !preg_match('/[AEIOUY]/', $letters))) {
                return $word;                                       // GST, NCT, MP, VAT
            }
            $lower = strtolower($word);
            if (!$start && in_array(rtrim($lower, '.'), $small, true)) {
                return $lower;
            }
            return ucfirst($lower);
        }, $title) ?? $title;
        // "Co-Operative" is written "Co-operative".
        $out = preg_replace_callback('/\bCo-([A-Z])(?=[a-z])/', static fn(array $m): string => 'Co-' . strtolower($m[1]), $out) ?? $out;
        // A word right after "(", "[", ":" or a dash starts a new phrase: capitalise a small word there.
        $out = preg_replace_callback('/([(\[:—–]\s*)([a-z])/u', static fn(array $m): string => $m[1] . strtoupper($m[2]), $out) ?? $out;
    }
    // The first letter of the name is always a capital.
    $out = preg_replace_callback('/^([^A-Za-z]*)([a-z])/', static fn(array $m): string => $m[1] . strtoupper($m[2]), $out) ?? $out;
    return $cache[$title] = $out;
}
