<?php

declare(strict_types=1);

namespace LegalQueryWeb\Controller;

use LegalQueryWeb\HttpError;
use LegalQueryWeb\Pager;
use LegalQueryWeb\Redirect;
use LegalQueryWeb\Seo;
use LegalQueryWeb\Url;

/**
 * Bills passed by Parliament that India Code does not have yet (owner, 2026-12-04; content/bills/, docs/CONTENT.md):
 * the list (/bills), a Bill's Clauses tab (paged like an Act's Sections) and its Details tab, from official Parliament
 * PDFs. Once India Code publishes the Act and the export has it (`act` in bill.json), every Bill URL is a 301 to the
 * Act's page.
 */
final class BillController extends Controller
{
    /**
     * Clauses per page: a whole Bill on one page (owner, 2026-12-04: clauses 21-24 on a page 2 were missed). Paged only
     * past this, like an Act's Sections.
     */
    public const PER_PAGE = 300;

    public function index(): void
    {
        $bills = $this->content->bills();
        if (!$bills) {
            throw new HttpError(404);
        }
        $this->view->page('bills', ['bills' => $bills], [
            'nav' => 'bills',
            'title' => 'Bills passed by Parliament – full text and PDFs',
            'description' => Seo::description('Recent Bills of the Parliament of India with their clauses, status and official PDFs, '
                . 'until the Acts are published: ' . implode('; ', array_column($bills, 'title')) . '.'),
        ]);
    }

    public function clauses(string $bill, string $page = ''): void
    {
        $row = $this->loadBill($bill);
        $link = fn(int $n): string => Url::paged(Url::bill($bill), $n);
        $number = Pager::number($page, $link);
        $pager = Pager::make($number, count($row['clauses']), self::PER_PAGE, $link);
        $this->view->page('act-sections', [
            'head' => 'bill-head',
            'kind' => 'CLAUSE',
            'act' => $row,
            'tabs' => $this->tabs($row, ''),
            'sections' => $this->withText($row, array_slice($row['clauses'], $pager['offset'], $pager['per_page'])),
            'pager' => $pager,
            // "BE it enacted by Parliament … as follows:—" above clause 1 (owner, 2026-12-04: the whole PDF on the site).
            'intro' => $number === 1 ? (string) ($row['enacting_formula'] ?? '') : '',
        ], [
            'nav' => 'bills',
            'title' => $this->withPage($row['title'] . ' – Clauses and full text', $number),
            'description' => $this->describePage($this->description($row), $number),
            'canonical' => $link($number),
            'prev' => $pager['prev'],
            'next' => $pager['next'],
            'type' => 'article',
            'schema' => [Seo::bill($row, $this->absolute())],
        ]);
    }

    public function details(string $bill): void
    {
        $row = $this->loadBill($bill, 'details');
        $rows = ['Title' => (string) $row['title']];
        $rows['Bill No.'] = self::number($row);
        $rows['To be cited as'] = (string) ($row['act_title'] ?? '');
        $rows['Long title'] = (string) ($row['long_title'] ?? '');
        $rows['Introduced in'] = (string) ($row['house'] ?? '');
        $rows['Ministry'] = (string) ($row['ministry'] ?? '');
        $rows['Moved by'] = (string) ($row['moved_by'] ?? '');
        foreach ((array) $row['stages'] as $stage) {
            if (is_array($stage) && ($stage['label'] ?? '') !== '') {
                $rows[(string) $stage['label']] = format_date((string) ($stage['date'] ?? '')) ?: '–';
            }
        }
        $rows['Status'] = (string) ($row['status'] ?? '');
        $rows['Text shown'] = (string) ($row['text_version'] ?? '');
        $rows['Source'] = (string) ($row['source'] ?? '');
        $rows['Clauses'] = (string) count($row['clauses']);
        $rows['Last checked'] = format_date((string) ($row['last_checked_at'] ?? ''));
        $this->view->page('bill-details', [
            'act' => $row,
            'tabs' => $this->tabs($row, 'details'),
            'rows' => array_filter($rows, static fn(string $v): bool => $v !== '' && $v !== '0'),
        ], [
            'nav' => 'bills',
            'title' => $row['title'] . ' – Bill details and status',
            'description' => Seo::description(($row['long_title'] ?? '') !== ''
                ? $row['title'] . ': a Bill ' . $row['long_title']
                : 'Details of ' . $row['title'] . ': number, status, dates and Statement of Objects and Reasons.'),
            'type' => 'article',
            'schema' => [Seo::bill($row, $this->absolute())],
        ]);
    }

    /**
     * /bills/{bill}/annexure: the Annexure of the Bill (extracts of the Acts it amends; owner, 2026-12-04), 404 when it has none.
     */
    public function annexure(string $bill): void
    {
        $row = $this->loadBill($bill, 'annexure');
        if (($row['annexure_html'] ?? '') === '') {
            throw new HttpError(404);
        }
        $this->view->page('bill-annexure', [
            'act' => $row,
            'tabs' => $this->tabs($row, 'annexure'),
        ], [
            'nav' => 'bills',
            'title' => 'Annexure to ' . $row['title'] . ' – extracts of the Acts amended',
            'description' => Seo::description('Annexure to ' . $row['title'] . ': the provisions of the Acts that the Bill amends, as printed with the Bill.'),
            'type' => 'article',
        ]);
    }

    /**
     * /bills/{bill}/clause-3: clauses have no page of their own; 301 to where the Clauses tab shows it.
     */
    public function clause(string $bill, string $clause): void
    {
        $row = $this->loadBill($bill, '', $clause);
        foreach ($row['clauses'] as $i => $entry) {
            if (($entry['slug'] ?? null) === $clause) {
                throw new Redirect(Url::clause($bill, $clause, intdiv($i, self::PER_PAGE) + 1), 301);
            }
        }
        throw new HttpError(404);
    }

    /**
     * bill.json, or a 301 to the Act it has become ($tab: '', 'details' or 'annexure' (→ the Act page); $clause: a clause slug). 404 when there is
     * no such Bill.
     *
     * @return array<string, mixed>
     */
    private function loadBill(string $slug, string $tab = '', string $clause = ''): array
    {
        $bill = $this->content->bill($slug) ?? throw new HttpError(404);
        $act = $this->actOf($bill);
        if ($act !== null) {
            $target = Url::act($act['jurisdiction'], $act['slug'], $tab === 'details' ? 'details' : '');
            if ($clause !== '') {
                $target = $this->provisionUrl($act, (string) preg_replace('/^clause-/', 'section-', $clause)) ?? $target;
            }
            throw new Redirect($target, 301);
        }
        return $bill;
    }

    /**
     * The exported Act a Bill has become (bill.json `act`), or null while there is none.
     *
     * @param array<string, mixed> $bill
     *
     * @return array<string, mixed>|null
     */
    public function actOf(array $bill): ?array
    {
        $ref = $bill['act'] ?? null;
        if (!is_array($ref) || !is_string($ref['jurisdiction'] ?? null) || !is_string($ref['slug'] ?? null)) {
            return null;
        }
        return $this->content->act($ref['jurisdiction'], $ref['slug']);
    }

    /**
     * Clauses, Bill Details, Annexure (when the Bill has one).
     *
     * @param array<string, mixed> $bill
     *
     * @return list<array{label: string, count: ?int, url: string, active: bool}>
     */
    private function tabs(array $bill, string $active): array
    {
        $tabs = [
            ['label' => 'Clauses', 'count' => count($bill['clauses']), 'url' => Url::bill($bill['slug']), 'active' => $active === ''],
            ['label' => 'Bill Details', 'count' => null, 'url' => Url::bill($bill['slug'], 'details'), 'active' => $active === 'details'],
        ];
        if (($bill['annexure_html'] ?? '') !== '') {
            $tabs[] = ['label' => 'Annexure', 'count' => null, 'url' => Url::bill($bill['slug'], 'annexure'), 'active' => $active === 'annexure'];
        }
        return $tabs;
    }

    /**
     * Clause entries of bill.json with their text (clauses/<slug>.json); one whose file is missing shows "no text".
     *
     * @param array<string, mixed> $bill
     * @param list<array<string, mixed>> $list
     *
     * @return list<array<string, mixed>>
     */
    private function withText(array $bill, array $list): array
    {
        return array_map(
            fn(array $entry): array => ($this->content->clause($bill['slug'], (string) ($entry['slug'] ?? '')) ?? []) + $entry + ['kind' => 'CLAUSE', 'heading' => ''],
            $list,
        );
    }

    /**
     * "159 of 2026", or ''.
     *
     * @param array<string, mixed> $bill
     */
    public static function number(array $bill): string
    {
        $n = (string) ($bill['bill_number'] ?? '');
        return $n !== '' ? $n . ' of ' . ($bill['year'] ?? '') : '';
    }

    /**
     * @param array<string, mixed> $bill
     */
    private function description(array $bill): string
    {
        $parts = [(string) $bill['title']];
        if (self::number($bill) !== '') {
            $parts[] = 'Bill No. ' . self::number($bill);
        }
        if (($bill['status'] ?? '') !== '') {
            $parts[] = (string) $bill['status'];
        }
        $parts[] = count($bill['clauses']) . ' clauses with full text and the official PDF';
        return Seo::description(implode(' – ', $parts) . '.');
    }
}
