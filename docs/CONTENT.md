# content/ format (scraper → legalquery-web)

`content/` is written **only** by the scraper's export command and read **only** by this site:

```bash
cd /Users/user/Nikesh/indiacode-scraper
.venv/bin/python indiacode_scraper.py export-web --out ../legalquery-web/content
```

The export lives in `indiacode-scraper/src/web_export.py`. A field used by the site must not be
renamed or removed there without updating this file and the templates in the same change.
Format version: `3` (the `format` field in `manifest.json`, every `<j>/index.json` and every `act.json`),
since 2026-11-16. Format 3 = format 2 plus one folder per jurisdiction listed in `manifest.json`, and
`files.json` split into `files/<ab>.json`. Formats 1 and 2 are no longer read; the export deletes their
`files.json` / format-1 folders.

## What gets exported

- Acts with `crawl_status` `completed` or `partial` whose own PDFs (Act + schedule PDFs) are all downloaded.
  `partial` (owner, 2026-11-16): India Code has no section text for the Act (`sections` is empty; the text is in
  the Act's PDF) or no text for some schedules (empty `body_html` and `body_text`).
  Schedule PDFs are **not exported** (owner, 2026-11-03): every schedule's text is exported and the Act's PDF
  contains the schedules.
  Anything half-scraped is never exported.
- The scraper DB is opened read-only, in one snapshot.
- **No India Code URL anywhere in `content/`** (owner, 2026-11-03). India Code Act links in that HTML point to
  this site's Act page (`/acts/<j>/<slug>`); other India Code links keep only their text; the domain
  written as text is removed.
- **No "India Code" name in an Act's `summary_html` / `history_html`** (owner, 2026-11-26): the export removes
  the mention and keeps the sentence ("Source: India Code and X" → "Source: X", "Act ID (India Code)" → "Act ID").
  File names such as `indiacode30.pdf` stay.
- India Code HTML (section bodies, footnotes, summary, history) is sanitised by the export
  (scripts, styles, iframes, `on*` handlers and `javascript:` URLs removed). Templates print
  `*_html` fields as they are; everything else is escaped with `e()`.
- An Act that is no longer exportable is removed from its `<j>/index.json` and its folder deleted. A
  jurisdiction whose Acts are all gone keeps its folder with an empty `index.json`.
  Its slug stays in `slugs.json`, so it gets the same URL if it comes back.

## Layout

The folders follow the site's pages: one folder per jurisdiction (`<j>/`, e.g. `central/`, `kerala/`,
`andaman-and-nicobar-islands/`, all with the same layout), one folder per Act, and inside it one file per
section, schedule and tab, with the Act's PDFs next to them.
`<j>` is the jurisdiction code: the scraper's `jurisdiction_code()` of the India Code name (lowercase ASCII,
words joined by `-`; `CENTRAL` → `central`). It is both the folder name and the `/acts/<j>` URL segment
(owner, 2026-11-16), so it never changes once published. The site shows `central` always and every other
code listed in `manifest.json` › `jurisdictions` (`src/Jurisdiction.php::register`).

```
content/
  manifest.json                       format, exported_at, counts, jurisdictions
  slugs.json                          in git: published slugs never change
  files/<ab>.json                     sha256 -> PDF path, for checksums starting <ab> (for /files/{sha256}/…)
  central/                            one such folder per jurisdiction code
    index.json                        /acts/central, /acts/central/{year}, /rules, home
    search.json                       /search
    acts/
      companies-act-2013/             /acts/central/companies-act-2013
        act.json                      Act page header, Act Details, section/schedule lists, tab counts
        sections/
          section-1.json              /acts/central/companies-act-2013/section-1
          section-2a.json
        schedules/
          first-schedule.json         /acts/central/companies-act-2013/first-schedule
        rules.json                    /acts/central/companies-act-2013/rules (one file per non-empty tab)
        notifications.json
        pdf/
          A2013-18.pdf                the Act's own PDFs (act.json files[])
          H2013-18.pdf
          rules/<file>.pdf            PDFs of the documents in rules.json (same for every tab; a
                                      document linked only from a section goes in the folder of
                                      its collection's tab, or other/)
```

## Files

| File | Content |
|---|---|
| `manifest.json` | `format` (3), `exported_at` (UTC), `acts`, `sections`, `schedules`, `files` (distinct PDFs) — totals over all jurisdictions — and `jurisdictions`: `[{code, name, acts, sections, schedules}]`, `central` first, then by code. `name` is the India Code name (`CENTRAL`, `Kerala`, `Andaman and Nicobar Islands`) |
| `slugs.json` | `{acts: {record_id: slug}, sections: {section_uuid: slug}}`. **In git**: published URLs never change. Act slugs are unique within a jurisdiction (the same slug can exist under `central` and `kerala`) |
| `files/<ab>.json` | `{sha256: path}` for every exported PDF whose sha256 starts with `<ab>` (256 files at most), path relative to `content/` of one copy of that PDF (e.g. `central/acts/x/pdf/A2026-18.pdf`); when several Acts hold it, the copy in the first Act by `record_id`. The site reads only the one file it needs per PDF request |
| `<j>/index.json` | `{format, acts: [...]}`, newest enactment first. Each entry: `slug`, `record_id`, `jurisdiction` (`<j>`), `title`, `act_number` (text, leading zeros kept), `year`, `enactment_date` (ISO or ''), `ministry`, `sections` (count), `schedules` (count), `tabs` (names of non-empty tabs, in the order of the site's tabs), `last_checked_at` |
| `<j>/search.json` | `[[act slug, provision slug, label, heading], ...]` for every section and schedule |
| `<j>/acts/<slug>/act.json` | The Act without section/schedule text (below) |
| `…/sections/<slug>.json`, `…/schedules/<slug>.json` | One provision with its text (below) |
| `…/<tab>.json` | One linked-document tab (below). Tabs: `rules`, `notifications`, `regulations`, `orders`, `ordinances`, `statutes`, `circulars`, `appendices`, `amendments`. Only non-empty tabs have a file |
| `…/pdf/…` | The Act's PDFs (below) |

## act.json

| Field | Notes |
|---|---|
| `format` | 2 |
| `record_id`, `slug`, `jurisdiction`, `title`, `long_title`, `act_number`, `year` | |
| `enactment_date`, `enforcement_date` | ISO date or '' |
| `ministry`, `department` | |
| `repeal_status` | `not_repealed` or '' (not crawl state) |
| `summary_html`, `history_html` | sanitised HTML or '', without the name "India Code" (since 2026-11-26) |
| `last_checked_at` | UTC ISO-8601 |
| `links_complete` | false while Rules/Notifications/... are still being collected |
| `original` | `null`, or the Act this one is a copy of (`dc.identifier.refact`, e.g. a Central Act listed under a UT; since 2026-11-18): `{record_id, title, jurisdiction, path}` (`path` = its page here, '' if it is not exported). Then `files`, `sections`, `schedules` and their `linked` documents are the **original's**, as India Code shows them; `tabs` and the other fields are this Act's own. The site does not show the original (owner, 2026-11-18) |
| `files` | the Act's PDFs (see *File entry*), English first |
| `sections[]` | in Act order: `uuid`, `slug` (`section-2a`), `number`, `heading`, `docs` (number of linked documents) |
| `schedules[]` | in Act order: `uuid`, `slug` (`first-schedule`), `heading`, `docs` |
| `tabs` | `{rules: 12, notifications: 3, ...}` number of documents, only non-empty tabs |

## Section / schedule file

`sections/<slug>.json`: `uuid`, `slug`, `number`, `heading`, `body_html`, `footnote_html`, `linked`.
`schedules/<slug>.json`: `uuid`, `slug`, `heading`, `body_html`, `body_text` (plain text when there
is no HTML), `linked`. (No `files`: schedule PDFs are not exported since 2026-11-03.)
Since 2026-11-04 `body_text` is clean text: no PDF page numbers, no "India Code" watermark or link
lines, no trailing spaces, at most one blank line in a row; footnote marks sit before their passage
(`1[THE SECOND SCHEDULE`). It can be `""` (shown as "No text is published").

The section and schedule files feed the Act page's Sections and Schedules tabs; there is no page per
section or schedule (owner, 2026-11-03; old URLs 301 to the tab, see `URLS.md`).

`linked` is the list of documents linked to that provision, each a *Document* (below), newest first.

## Tab file

`<tab>.json`: `{tab, collection, items: [Document, ...]}`, newest first. `collection` is the India
Code collection (`RULE`, `NOTIFICATION`, `REGULATION`, `ORDER`, `ORDINANCE`, `STATUTE`, `CIRCULAR`,
`APPENDIX`, `ACT_AMENDMENT`).

Document: `{uuid, collection, title, date, state, files}`. `date`: ISO date, or only the year (`YYYY`)
when India Code gives just that (every amendment: the amending Act's year), or ''.

## File entry

`{filename, language, size, sha256, path}` when the PDF was exported; `path` is
relative to `content/` (e.g. `central/acts/x/pdf/rules/G-123.pdf`). `language` is `en`, `hi`, `bi`
(English + Hindi in one PDF), a State language (since 2026-11-23: `as` Assamese, `bn` Bengali, `gu`
Gujarati, `kn` Kannada, `ml` Malayalam, `or` Odia, `pa` Punjabi, `ta` Tamil, `te` Telugu) or
`unknown`. India Code tags a State-language PDF English (the Act's metadata) or not at all, so the
export finds it from the PDF's India Code TEXT file: its script (Gujarati, Malayalam … letters), or,
for an Act PDF next to an English one in a State with its own language, text that is not English
(an old non-Unicode font; `src/web_export.py` `_pdf_probe` in the scraper). The site names each
language in its own script (`PDF_LANGUAGES` in `src/helpers.php`). Or `{filename, language, size}`
when the scraper has not downloaded it yet: no link. `remote_url` is never an India Code URL (since
2026-11-03), so in practice it is absent.

PDFs in an Act's `pdf/` folder:

- Name: the India Code file name made safe (`A-Za-z0-9._-`, ends in `.pdf`); a second, different
  file with the same name in the same folder gets `-2`, `-3` before `.pdf`. Names are compared
  without case (`A2020-14.pdf` and `a2020-14.pdf` clash: macOS disks ignore case).
- The same PDF (same sha256) is stored once per Act, at the first place it is used; every entry
  for it in that Act has that `path`.
- A PDF used by several Acts is in each Act's folder. They are hard links when on the same disk as
  the scraper's `data/`, so they take the space once (`rsync -H` keeps that on the server).
- The site serves PDFs by checksum only (`/files/<sha256>/<name>.pdf`, found through `files/<ab>.json`);
  these URLs did not change with formats 2 and 3.

## Bills (`bills/`, since 2026-12-04)

Bills passed by Parliament that India Code does not have yet (owner, 2026-12-04), from official Parliament
PDFs (Lok Sabha / Rajya Sabha / Gazette of India) that the owner supplies to the scraper project. Written by the same
export into its own folder, so it can be deployed alone (`rsync -avH content/bills/ …/content/bills/`) and touches no
other file (`manifest.json`, `files/<ab>.json` and the jurisdictions stay as they are). No folder = no Bills on the site.

```
content/bills/
  slugs.json                          in git: bill key -> slug (published Bill URLs never change)
  index.json                          the Central Acts list (Bills first), home, sitemap
  search.json                         /search: [[bill slug, clause slug, label, heading], ...]
  delimitation-second-bill-2026/      /acts/central/delimitation-second-bill-2026
    bill.json                         the Bill without clause text
    clauses/clause-1.json             one clause with its text
    pdf/Bill-159-2026.pdf             the Bill's PDFs (bill.json files[])
```

| File | Content |
|---|---|
| `index.json` | `{format: 1, bills: [...]}`, newest first. Each: `slug`, `title`, `bill_number`, `year`, `status`, `status_date` (ISO or ''), `ministry`, `clauses` (count), `annexure` (true when it has one), `act` (below) |
| `bill.json` | `format` (1), `slug`, `title` ("The Delimitation (Second) Bill, 2026"), `act_title` (the Act it becomes, from its clause 1: "The Delimitation (Second) Act, 2026", or ''), `long_title`, `bill_number` ("159"), `year`, `house` (where it was introduced), `ministry`, `status` (plain text: "Passed by Lok Sabha"), `status_date`, `stages` (`[{label, date}]` in order: "Introduced in Lok Sabha", "Passed by Lok Sabha" …), `text_version` (which text the clauses and PDF are: "As introduced in Lok Sabha"), `source` (plain text, no URL: "Lok Sabha, Bill No. 159 of 2026"), `enacting_formula` ("BE it enacted by Parliament … as follows:—"), `moved_by` (from the back page: "Shri Amit Shah, Minister of Home Affairs and Cooperation"), `statement_html` (Statement of Objects and Reasons), `memorandum_html` (Financial Memorandum and other memoranda), `annexure_html` (the Annexure: extracts of the Acts amended, '' if none), `files` (*File entry*, `path` under `bills/<slug>/pdf/`), `clauses[]` (`slug`, `number`, `heading`, `chapter`), `act`, `last_checked_at` |
| `clauses/<slug>.json` | `slug`, `number`, `heading`, `chapter` ("CHAPTER II – Amendments to the Government of Union Territories Act, 1963" or ''), `body_html` |

- `*_html` fields are sanitised by the export like India Code HTML (the site prints them as they are).
- Clause slugs: `clause-<number>` (`clause-2a`), as for sections.
- `act`: `null`, or `{jurisdiction, slug}` once the Act is exported (India Code published it). Then every `/acts/central/<slug>…`
  URL is a **301** to that Act's page and the Bill leaves the list, search and sitemap; keep the folder (it can be
  just `bill.json`) so the old URLs keep redirecting.
- The whole PDF is on the site (owner, 2026-12-04): the enacting formula, every clause, the Statement, the memoranda
  and the Annexure. In `*_html`, a marginal heading is `<span class="margin-note">` at the start of its paragraph and a
  marginal Act citation (`20 of 1963`) `<span class="margin-cite">` at its end; `<p class="omitted">` is a row of
  `* * *` (text left out); `<h4 class="law-heading">` a centred heading; a Schedule table `<table class="law-table">` (its "(1) (2) (3) (4)" column numbers a second head row `tr.col-numbers`); a small table whose columns are numbered 1 2 3 … `<table class="law-table law-table-numbered">`.
  Only the cover's repeated long title and the back page's layout are left out (`moved_by` keeps who moved it).

## Slugs

Same rules as the LegalQuery Drupal module:

- Act: short title without a leading "The", ASCII `a-z0-9-` (Hindi and other scripts dropped,
  accents removed): `The Companies Act, 2013` → `companies-act-2013`. Taken already → append
  `-act-<number>`, then `-2`, `-3`. `page` and `search` are reserved.
- Section `2A` → `section-2a`; a repeated number gets `-<order>`; no number → `section-order-<n>`.
- Schedules by position: `first-schedule` … `twentieth-schedule`, then `schedule-21`.
- Once in `slugs.json`, a slug is never changed, even if the title changes.
