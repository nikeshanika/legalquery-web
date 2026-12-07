# translation-ledger

Lives in `legalquery-web/tools/translation-ledger/` (moved there from `../translation-ledger`, 2026-12-01). Run it from
this folder; `--site ../..` is the legalquery-web root. Not part of the site: it is never served (the web root is `public/`).
`ledger.sqlite` is not in git (back it up). The staged files live in `../../translations/` (not in git).

Record of the AI translations the owner exports (handover packages), and which of them were sent to
legalquery-web and to the live site — one row per translation, with its source record UUID.

```
Owner's export (handover ZIP)  →  ../../../IndiaCode_Translation_Handover_<date>/   (read only, never changed)
                               →  ledger.py import / match                     (ledger.sqlite)
                               →  ledger.py stage  →  <legalquery-web>/translations/<source sha256>/<lang>/v<N>/document.pdf
                                                    →  <legalquery-web>/translations/<source sha256>/<lang>/v<N>/translation.json (+ document.rag.json), beside the PDF
                               →  deploy (rsync)   →  ledger.py live
```

Python 3, standard library only. Nothing is read from or written to `/Users/user/Nikesh/indiacode`.

## Each new handover

```bash
cd ../../../IndiaCode_Translation_Handover_<date> && python3 -I verify_package.py . && cd -
python3 -I ledger.py import ../../../IndiaCode_Translation_Handover_<date>
python3 -I ledger.py match --site ../..     # also after every site content export
python3 -I ledger.py report --csv ledger_report.csv
```

`import` is safe to repeat. A translation already in the ledger with the same files is left alone; one whose
files differ becomes `changed` and nothing is overwritten.

**Owner's project archive without PDFs** (e.g. `indiacode_rag_text_code_20261202`, run its `VERIFY_ARCHIVE.py` first):
`python3 -I ledger.py import-text <archive>/project` adds the `draft_ready` translations the ledger does not have
(from its `outputs/pdf_catalog/indiacode.sqlite`, opened read only). They have no PDF: `stage` copies only
`translation.json` (+ RAG) and records `text_only_no_pdf`, so PostgreSQL gets them and the site shows nothing until a
package with their `document.pdf` arrives.

**Owner's project folder with PDFs but no database or manifest** (e.g. `project_filtered_*`):
`python3 -I ledger.py import-dir <folder>/project --catalog <an owner indiacode.sqlite> --archive <the .7z>`. Each
`document.pdf` must hash to its `translation.json` `translated_sha256`; a text-only key gets its PDF (back to
received, then `match` + `stage`). Folders in the `section-html-v1` format (`translation.<lang>.pdf`) are counted, not
imported.

**Section-html translations (PDF only) and Bills.** The owner's newer `section-html-v1` folders (`manifest.json`,
`translation.<lang>.pdf`): `import-section-pdf <project> --ids 3421,3422` imports just the PDF (no text JSON, so
PostgreSQL is unchanged). `match` also knows the site's Bill PDFs (`content/bills/*/bill.json`). When the owner
translated another copy of a PDF the site has, compare the text first, then `edition --site ../.. --ids … --site-pdf
bills/<slug>/pdf/<file>.pdf --note "…"` attaches them to the site's PDF.

## Send translations to the site

```bash
python3 -I ledger.py stage --site ../.. --ids 198,2929   # PDF and text JSON (+ RAG) into the site's translations/, checks SHA-256
python3 -I ledger.py show 198                                         # one translation and its history
```

`stage` first reads each PDF's text (`pdftotext`, `brew install poppler`). A PDF that says "India Code" (the source
page footer, carried into some translations) **is staged** (owner, 2026-12-01) and the event history records
`india_code_text_allowed`; `stage --block-india-code` blocks them again (`india_code_text_in_pdf`). A PDF that contains an
India Code **web address** (indiacode.nic.in / indiacode.gov.in) is never staged: blocked `india_code_url_in_pdf` (owner
rule 2026-11-03: no India Code URL anywhere).
`unstage --site ../.. --ids 6,7 [--block REASON]` removes staged copies again (only files whose SHA-256
the ledger knows; never a live one) and sets them back to `matched`, or `blocked` with the reason.
To lift a block by hand: `reopen --ids … --note "…"` (blocked → received), then `match` (the other rules still apply).

**Older PDF edition.** India Code re-issued many Act PDFs in 2026 (cover page and Statement of Objects and Reasons
added), so a translation made from the old PDF stays `unmatched` although its Act is on the site. Compare the law
text first (`edition_check_2026-11-30.md`), then, with the owner's OK:
`edition --site ../.. --ids 3012 --note "…"` finds the Act by record UUID, records the site's current English PDF in
`site_source_sha256` (unmatched → received), and `match` / `stage` then use that PDF's sha. `stage` also writes
`translations/<new sha>/<lang>/vN/edition.json` (`translated_from_sha256` = the old PDF), which legalquery-ai needs to accept
translation.json's older source sha. Page numbers are shifted by the new cover page.

Each staged translation is one folder in the site's `translations/<source sha256>/<lang>/v<N>/` (since 2026-12-01, owner):
`document.pdf` (the only file the site reads), `translation.json` (page-wise text, record and review checks),
`document.rag.json` (section-wise units, not every translation has one) and, rarely, `edition.json`. `legalquery-ai`
reads the same folder (`LQAI_TRANSLATIONS_DIR`, dev.sh `TRANSLATIONS_TEXT_DIR`, default `translations/`), so one rsync
of `translations/` sends both. Do not empty or lose `translations/` before a load: `load-translations` deletes from
PostgreSQL the translations whose folder is gone. The site does not show the JSON content yet (later).
`--text DIR` on `stage` / `unstage` puts the JSON in another folder instead.

The site shows every PDF in its `translations/` folder (`ai_translations_dir` in `config.local.php`).
After the files reach the live server (owner's OK first):

```bash
python3 -I ledger.py live --ids 198,2929 --note "rsync to act.legalquery.in 2026-11-26"
```

## Report back to the owner

Before asking for a new handover, send the owner the import report (IMPORT_GUIDE.txt step 8), so the next zip holds
only new keys and new versions:

```bash
python3 -I ledger.py receipt --site ../.. --out owner_report_$(date +%F)
```

It writes `import_report.csv` (one row per key: attached / restricted_unpublished / unmatched_… with the reason),
`received_keys.txt` and `summary.json`. Add a short `README.txt` for the owner (see `owner_report_2026-12-02/`). `owner_report_*` and `owner_request_*`
(folders and their archives) stay on this machine: `.gitignore`, as the repository is public.

## Status

| Status | Meaning |
|---|---|
| `received` | In a handover, not matched yet |
| `unmatched` | Its source PDF is not on the site yet (Act not exported) |
| `blocked` | `state_language_scope_review` (State/UT Act: publication needs the territorial-language check), `official_hindi_pdf_exists` (owner rule: no AI Hindi then), `language_not_supported_by_site`, `india_code_url_in_pdf` (set by `stage`; `match` keeps it; `reopen` lifts it), `india_code_text_in_pdf` (only with `stage --block-india-code`) |
| `matched` | On the site, may be staged |
| `staged` | Copied to `legalquery-web/translations/`, SHA-256 checked |
| `live` | On the live server |
| `changed` | A later handover brought different files for this key: decide by hand |

Key: `indiacode-translation:<translation_id>:v<version>`. Every status change is in the `events` table.
`--allow-blocked` on `stage` overrides a block: only on the owner's decision.
