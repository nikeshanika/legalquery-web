#!/usr/bin/env python3
"""Translation ledger: which handover translations were received, matched, staged and sent live to legalquery-web.

Python 3 standard library only. The handover folders are read only; the only files this writes are
ledger.sqlite (next to this script, or --db) and, for `stage`, copies: the PDF under <site>/translations/, its
text JSON (+ RAG) next to it in <site>/translations/ (since 2026-12-01; --text DIR uses another folder).

  ledger.py import  HANDOVER_DIR                 record every translation of one handover package
  ledger.py import-text PROJECT_DIR             the owner's project archive without PDFs: its draft_ready
                                                 translations not in the ledger yet, text only (no PDF)
  ledger.py match   --site ../..     find each source PDF on the site, decide matched/blocked
  ledger.py stage   --site ../.. --ids 198,2929   copy into <site>/translations, verify SHA-256
                                                 (a PDF whose text says "India Code" is blocked, not copied)
  ledger.py unstage --site ../.. --ids 6,7 [--block REASON]   remove staged copies again
  ledger.py reopen  --ids 6,7 --note "..."       blocked -> received, then `match` decides again
  ledger.py edition --site ../legalquery-web --ids 3012 --note "..."   attach a translation made from an older
                                                 edition of the Act's PDF to the one now on the site (owner OK)
  ledger.py live   --ids 198,2929 --note "..."  record that the staged files reached the live server
  ledger.py receipt --site ../legalquery-web --out DIR   import report for the owner (IMPORT_GUIDE step 8):
                                                 every key received and what became of it, so the next
                                                 handover brings only new translations
  ledger.py report  [--csv out.csv]              counts (and one CSV row per translation with its UUIDs)
  ledger.py show    ID                           one translation and its history

Status: received -> matched | unmatched | blocked -> staged -> live.  `changed` = a later handover brought
different files for a key already in the ledger; nothing is overwritten, it waits for a decision.
Key of a translation: indiacode-translation:<translation_id>:v<version> (IMPORT_GUIDE.txt).
"""
from __future__ import annotations

import argparse
import csv
import glob
import hashlib
import json
import os
import re
import shutil
import sqlite3
import subprocess
import sys
from datetime import datetime, timezone
from pathlib import Path

HERE = Path(__file__).resolve().parent
DEFAULT_DB = HERE / "ledger.sqlite"
# Text of staged translations (translation.json, document.rag.json), same <sha>/<lang>/vN layout as the site's
# translations/ folder, which holds only document.pdf. legalquery-ai reads this (dev.sh TRANSLATIONS_TEXT_DIR).
# Languages legalquery-web can show as AI translations (src/Content.php AI_LANGUAGES). Keep in step.
SITE_LANGUAGES = ["hi", "bn", "mr", "gu", "kn", "ml", "or", "pa", "ta", "te"]
# Statuses `match` may (re)decide. staged / live / changed are never touched by it.
OPEN = ("received", "matched", "unmatched", "blocked")
# legalquery-web shows no "India Code" anywhere (its CLAUDE.md). Some drafts carry the source page footer
# "India Code" into the PDF; `stage` blocks those with this reason, and `match` keeps that block.
BRAND_RE = re.compile(r"india\s*code", re.I)
URL_RE = re.compile(r"indiacode\.(nic|gov)\.in", re.I)
BRAND_BLOCK = "india_code_text_in_pdf"   # only with `stage --block-india-code`; no longer the default (owner, 2026-12-01)
URL_BLOCK = "india_code_url_in_pdf"      # an India Code web address in the PDF: never staged (owner rule, 2026-11-03)

SCHEMA = """
CREATE TABLE IF NOT EXISTS handovers(
  id INTEGER PRIMARY KEY, name TEXT UNIQUE NOT NULL, path TEXT NOT NULL, schema_version TEXT,
  created_at_utc TEXT, imported_at_utc TEXT NOT NULL, manifest_sha256 TEXT NOT NULL,
  translations INTEGER NOT NULL, verification_status TEXT, new INTEGER, unchanged INTEGER, changed INTEGER);
CREATE TABLE IF NOT EXISTS translations(
  key TEXT PRIMARY KEY, translation_id INTEGER NOT NULL, version INTEGER NOT NULL,
  language TEXT NOT NULL, language_name TEXT, title TEXT, jurisdiction TEXT, publication_eligibility TEXT,
  ai_name TEXT, ai_provider TEXT, translation_date TEXT,
  source_sha256 TEXT NOT NULL, source_md5 TEXT, record_uuid TEXT, act_id TEXT, source_package_path TEXT,
  pdf_sha256 TEXT NOT NULL, pdf_md5 TEXT, pdf_package_path TEXT NOT NULL, pdf_pages INTEGER,
  text_json_sha256 TEXT, text_json_package_path TEXT, rag_sha256 TEXT, rag_package_path TEXT,
  page_map_package_path TEXT, source_review_issue_count INTEGER,
  first_handover_id INTEGER REFERENCES handovers(id), last_handover_id INTEGER REFERENCES handovers(id),
  status TEXT NOT NULL, status_reason TEXT, site_act_path TEXT, site_official_languages TEXT,
  staged_path TEXT, staged_at_utc TEXT, live_at_utc TEXT, live_note TEXT, updated_at_utc TEXT NOT NULL);
CREATE INDEX IF NOT EXISTS translations_status ON translations(status);
CREATE INDEX IF NOT EXISTS translations_source ON translations(source_sha256);
CREATE TABLE IF NOT EXISTS events(
  id INTEGER PRIMARY KEY, at_utc TEXT NOT NULL, key TEXT NOT NULL, from_status TEXT, to_status TEXT,
  reason TEXT, handover_id INTEGER);
"""


def now() -> str:
    return datetime.now(timezone.utc).isoformat(timespec="seconds")


def sha256_file(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as f:
        for block in iter(lambda: f.read(1 << 20), b""):
            h.update(block)
    return h.hexdigest()


def connect(db: Path) -> sqlite3.Connection:
    conn = sqlite3.connect(db)
    conn.row_factory = sqlite3.Row
    conn.execute("PRAGMA foreign_keys = ON")
    conn.executescript(SCHEMA)
    if "site_source_sha256" not in {r[1] for r in conn.execute("PRAGMA table_info(translations)")}:
        # Set by `edition`: the site's current PDF of the Act when the translation was made from an older edition.
        conn.execute("ALTER TABLE translations ADD COLUMN site_source_sha256 TEXT")
    return conn


def site_sha(t) -> str:
    """The PDF on the site this translation belongs to: its own source, or the newer edition `edition` chose."""
    return t["site_source_sha256"] or t["source_sha256"]


def set_status(conn, key, old, new, reason=None, handover_id=None, **fields):
    cols = {"status": new, "status_reason": reason, "updated_at_utc": now(), **fields}
    conn.execute(f"UPDATE translations SET {', '.join(f'{c} = ?' for c in cols)} WHERE key = ?", [*cols.values(), key])
    if old != new or reason:
        conn.execute("INSERT INTO events(at_utc, key, from_status, to_status, reason, handover_id) VALUES (?,?,?,?,?,?)",
                     (now(), key, old, new, reason, handover_id))


def row_values(r: dict) -> dict:
    src, pdf, txt, prov = r["source"], r["translated_pdf"], r["translated_text_json"], r["provenance"]
    rag = r.get("rag") or {}
    return {
        "translation_id": r["translation_id"], "version": r["version"], "language": r["language"],
        "language_name": r.get("language_name"), "title": r.get("title"), "jurisdiction": r.get("jurisdiction"),
        "publication_eligibility": r.get("publication_eligibility"), "ai_name": prov.get("ai_name"),
        "ai_provider": prov.get("ai_provider"), "translation_date": prov.get("translation_date"),
        "source_sha256": src["sha256"], "source_md5": src.get("md5"), "record_uuid": src.get("record_uuid"),
        "act_id": src.get("act_id"), "source_package_path": src.get("package_path"),
        "pdf_sha256": pdf["sha256"], "pdf_md5": pdf.get("md5"), "pdf_package_path": pdf["package_path"],
        "pdf_pages": pdf.get("page_count"), "text_json_sha256": txt.get("sha256"),
        "text_json_package_path": txt.get("package_path"), "rag_sha256": rag.get("sha256"),
        "rag_package_path": rag.get("path"), "page_map_package_path": (r.get("page_mapping") or {}).get("package_path"),
        "source_review_issue_count": r.get("source_review_issue_count"),
    }


def cmd_import(conn, args):
    root = Path(args.handover).resolve()
    manifest = root / "manifest.jsonl"
    if not manifest.is_file():
        sys.exit(f"{root}: no manifest.jsonl (not a handover package)")
    summary = json.loads((root / "package_summary.json").read_text())
    report = root / "verification_report.json"
    verification = json.loads(report.read_text()).get("status") if report.is_file() else None
    if verification != "passed" and not args.allow_unverified:
        sys.exit(f"{root}: verification_report.json status is {verification!r}; run verify_package.py first "
                 "(or --allow-unverified)")
    msha = sha256_file(manifest)
    name = root.name
    old = conn.execute("SELECT * FROM handovers WHERE name = ?", (name,)).fetchone()
    if old and old["manifest_sha256"] != msha:
        sys.exit(f"handover {name} was imported before with a different manifest; rename the new folder")
    records = [json.loads(line) for line in manifest.open() if line.strip()]
    if len(records) != summary["completed_translations"]:
        sys.exit(f"manifest has {len(records)} records, package_summary says {summary['completed_translations']}")
    with conn:
        if old:
            hid = old["id"]
        else:
            hid = conn.execute(
                "INSERT INTO handovers(name, path, schema_version, created_at_utc, imported_at_utc, manifest_sha256,"
                " translations, verification_status) VALUES (?,?,?,?,?,?,?,?)",
                (name, str(root), summary.get("schema_version"), summary.get("created_at_utc"), now(), msha,
                 len(records), verification)).lastrowid
        new = same = changed = 0
        for r in records:
            key = f"indiacode-translation:{r['translation_id']}:v{r['version']}"
            v = row_values(r)
            cur = conn.execute("SELECT * FROM translations WHERE key = ?", (key,)).fetchone()
            if cur is None:
                conn.execute(
                    f"INSERT INTO translations(key, {', '.join(v)}, first_handover_id, last_handover_id, status,"
                    f" updated_at_utc) VALUES (?, {', '.join('?' * len(v))}, ?, ?, 'received', ?)",
                    [key, *v.values(), hid, hid, now()])
                conn.execute("INSERT INTO events(at_utc, key, to_status, handover_id) VALUES (?,?,?,?)",
                             (now(), key, "received", hid))
                new += 1
            elif (cur["pdf_sha256"], cur["text_json_sha256"], cur["source_sha256"]) == \
                    (v["pdf_sha256"], v["text_json_sha256"], v["source_sha256"]):
                conn.execute("UPDATE translations SET last_handover_id = ? WHERE key = ?", (hid, key))
                same += 1
            else:
                # Different files under a key we already have: keep what we have, flag it for a decision.
                reason = (f"handover {name}: pdf {v['pdf_sha256'][:12]} text {str(v['text_json_sha256'])[:12]} "
                          f"(was pdf {cur['pdf_sha256'][:12]} text {str(cur['text_json_sha256'])[:12]})")
                set_status(conn, key, cur["status"], "changed", reason, hid, last_handover_id=hid)
                changed += 1
        if not old:  # a re-run of the same package keeps the counts of its first import
            conn.execute("UPDATE handovers SET new = ?, unchanged = ?, changed = ? WHERE id = ?", (new, same, changed, hid))
    print(f"{name}: {len(records)} translations — {new} new, {same} already in the ledger, {changed} changed")


TEXT_ONLY = "text_only_no_pdf"  # staged without a PDF: only legalquery-ai (PostgreSQL) gets it, the site shows nothing


def cmd_import_text(conn, args):
    """Owner's project archive (indiacode_rag_text_code_*/project, no PDFs): add its draft_ready translations that the
    ledger does not have yet, from its database (outputs/pdf_catalog/indiacode.sqlite, opened read only) and its
    translations/<sha>/<lang>/vN/translation.json. pdf_package_path stays empty: `stage` then copies only the text."""
    root = Path(args.project).resolve()
    db = root / "outputs" / "pdf_catalog" / "indiacode.sqlite"
    files_list = root.parent / "FILES_SHA256.jsonl"
    if not db.is_file() or not files_list.is_file():
        sys.exit(f"{root}: not an owner project archive (needs outputs/pdf_catalog/indiacode.sqlite and ../FILES_SHA256.jsonl)")
    owner = sqlite3.connect(f"file:{db}?immutable=1", uri=True)
    owner.row_factory = sqlite3.Row
    rows = owner.execute(
        "SELECT t.*, p.record_uuid, p.act_id, p.jurisdiction, p.title AS catalog_title, p.relative_path AS source_path "
        "FROM translations t JOIN pdf_catalog p ON p.id = t.source_file_id WHERE t.status = 'draft_ready' "
        "ORDER BY t.id, t.version").fetchall()
    name = root.parent.name
    msha = sha256_file(files_list)
    old = conn.execute("SELECT * FROM handovers WHERE name = ?", (name,)).fetchone()
    if old and old["manifest_sha256"] != msha:
        sys.exit(f"archive {name} was imported before with a different FILES_SHA256.jsonl")
    with conn:
        hid = old["id"] if old else conn.execute(
            "INSERT INTO handovers(name, path, schema_version, created_at_utc, imported_at_utc, manifest_sha256,"
            " translations, verification_status) VALUES (?,?,?,?,?,?,?,?)",
            (name, str(root), "owner project archive (no PDFs)", None, now(), msha, len(rows),
             "VERIFY_ARCHIVE.py passed")).lastrowid
        new = same = changed = missing = 0
        for t in rows:
            key = f"indiacode-translation:{t['id']}:v{t['version']}"
            cur = conn.execute("SELECT * FROM translations WHERE key = ?", (key,)).fetchone()
            if cur is not None:
                if cur["pdf_sha256"] == t["translated_sha256"] and cur["source_sha256"] == t["source_sha256"]:
                    same += 1
                else:
                    set_status(conn, key, cur["status"], "changed", f"archive {name}: pdf {t['translated_sha256'][:12]} "
                               f"(was {cur['pdf_sha256'][:12]})", hid, last_handover_id=hid)
                    changed += 1
                continue
            text_rel = t["translated_text_relative_path"]
            if not text_rel or not (root / text_rel).is_file():
                missing += 1
                continue
            rag_rel = str(Path(text_rel).parent / "document.rag.json")
            has_rag = (root / rag_rel).is_file()
            v = {"translation_id": t["id"], "version": t["version"], "language": t["target_language"],
                 "language_name": t["target_language_name"], "title": t["source_title"] or t["catalog_title"],
                 "jurisdiction": t["jurisdiction"],
                 "publication_eligibility": "pending_independent_review" if t["jurisdiction"] == "CENTRAL"
                 else "requires_state_language_scope_review",
                 "ai_name": t["ai_name"], "ai_provider": t["ai_provider"], "translation_date": t["translation_date"],
                 "source_sha256": t["source_sha256"], "source_md5": t["source_md5"], "record_uuid": t["record_uuid"],
                 "act_id": t["act_id"], "source_package_path": None, "pdf_sha256": t["translated_sha256"],
                 "pdf_md5": t["translated_md5"], "pdf_package_path": "", "pdf_pages": t["output_page_count"],
                 "text_json_sha256": sha256_file(root / text_rel), "text_json_package_path": text_rel,
                 "rag_sha256": sha256_file(root / rag_rel) if has_rag else None,
                 "rag_package_path": rag_rel if has_rag else None, "page_map_package_path": None,
                 "source_review_issue_count": None}
            conn.execute(
                f"INSERT INTO translations(key, {', '.join(v)}, first_handover_id, last_handover_id, status,"
                f" updated_at_utc) VALUES (?, {', '.join('?' * len(v))}, ?, ?, 'received', ?)",
                [key, *v.values(), hid, hid, now()])
            conn.execute("INSERT INTO events(at_utc, key, to_status, reason, handover_id) VALUES (?,?,?,?,?)",
                         (now(), key, "received", "text only: the archive has no PDFs", hid))
            new += 1
        if not old:
            conn.execute("UPDATE handovers SET new = ?, unchanged = ?, changed = ? WHERE id = ?", (new, same, changed, hid))
    print(f"{name}: {len(rows)} draft_ready — {new} new (text only), {same} already in the ledger, {changed} changed, "
          f"{missing} without translation.json")


def site_files(site: Path) -> dict[str, str]:
    out: dict[str, str] = {}
    for f in glob.glob(str(site / "content" / "files" / "*.json")):
        out.update(json.loads(Path(f).read_text()))
    if not out:
        sys.exit(f"{site}/content/files/*.json not found: export the site content first")
    return out


def site_holders(site: Path) -> dict[str, list[str]]:
    """source sha256 -> every Act folder whose own PDFs include it. One PDF can belong to several Acts (a Central
    Act and its copy listed under a UT); content/files/ names only one of them."""
    out: dict[str, list[str]] = {}
    for f in sorted(glob.glob(str(site / "content" / "*" / "acts" / "*" / "act.json"))):
        act_dir = str(Path(f).parent.relative_to(site / "content"))
        for pdf in json.loads(Path(f).read_text()).get("files", []):
            if pdf.get("sha256"):
                out.setdefault(pdf["sha256"], []).append(act_dir)
    return out


def official_hindi_elsewhere(site: Path, holders: list[str], acts: dict[str, dict]) -> str | None:
    """The first Act holding the PDF that has an official Hindi or English + Hindi PDF (legalquery-ai's
    has_official_hindi: language hi/bi or a file named H<digits>…), else None."""
    for act_dir in holders:
        if act_dir not in acts:
            acts[act_dir] = json.loads((site / "content" / act_dir / "act.json").read_text())
        for f in acts[act_dir].get("files", []):
            name = str(f.get("filename") or "")
            if f.get("language") in ("hi", "bi") or re.match(r"(?i)h[0-9]", name):
                return act_dir
    return None


def cmd_match(conn, args):
    site = Path(args.site).resolve()
    files = site_files(site)
    holders = site_holders(site)
    acts: dict[str, dict] = {}
    counts: dict[str, int] = {}
    with conn:
        rows = conn.execute(f"SELECT * FROM translations WHERE status IN ({','.join('?' * len(OPEN))})", OPEN).fetchall()
        for t in rows:
            if t["status_reason"] == BRAND_BLOCK:  # a property of the PDF itself: kept until a new version comes
                counts[f"blocked {BRAND_BLOCK}"] = counts.get(f"blocked {BRAND_BLOCK}", 0) + 1
                continue
            path = files.get(site_sha(t))
            act_dir, official, reason = None, None, None
            if path is None:
                status, reason = "unmatched", "source PDF not in the site's content/ yet"
            else:
                act_dir = path.split("/pdf/")[0]
                if act_dir not in acts:
                    acts[act_dir] = json.loads((site / "content" / act_dir / "act.json").read_text())
                langs = sorted({str(f.get("language")) for f in acts[act_dir].get("files", [])})
                official = ",".join(langs)
                if t["jurisdiction"] != "CENTRAL":
                    status, reason = "blocked", "state_language_scope_review"
                elif t["language"] not in SITE_LANGUAGES:
                    status, reason = "blocked", "language_not_supported_by_site"
                elif t["language"] == "hi" and official_hindi_elsewhere(site, holders.get(site_sha(t), [act_dir]), acts):
                    status, reason = "blocked", "official_hindi_pdf_exists"
                else:
                    status = "matched"
            counts[f"{status} {reason or ''}".strip()] = counts.get(f"{status} {reason or ''}".strip(), 0) + 1
            if (status, reason, act_dir) != (t["status"], t["status_reason"], t["site_act_path"]):
                set_status(conn, t["key"], t["status"], status, reason, site_act_path=act_dir,
                           site_official_languages=official)
    for k in sorted(counts):
        print(f"{counts[k]:6}  {k}")


def ids_arg(text: str) -> list[int]:
    return [int(x) for x in text.replace(" ", "").split(",") if x]


def pick(conn, ids):
    out = []
    for i in ids:
        rows = conn.execute("SELECT * FROM translations WHERE translation_id = ? ORDER BY version DESC", (i,)).fetchall()
        if not rows:
            sys.exit(f"translation {i} is not in the ledger")
        out.append(rows[0])
    return out


def cmd_stage(conn, args):
    site = Path(args.site).resolve()
    dest_root = site / "translations"
    text_root = Path(args.text).resolve() if args.text else dest_root  # JSON beside the PDF unless --text
    rows = pick(conn, ids_arg(args.ids))
    for t in rows:
        if t["status"] == "staged":
            print(f"{t['translation_id']}: already staged")
            continue
        if t["status"] != "matched" and not (args.allow_blocked and t["status"] == "blocked"):
            sys.exit(f"{t['translation_id']}: status {t['status']} ({t['status_reason']}); only matched can be staged")
    for t in rows:
        if t["status"] == "staged":
            continue
        handover = Path(conn.execute("SELECT path FROM handovers WHERE id = ?", (t["last_handover_id"],)).fetchone()[0])
        text_only = not t["pdf_package_path"]
        if text_only:  # no PDF in the package: check the translated text itself
            pdf_text_ = " ".join(p.get("translated_text") or "" for p in
                                 json.loads((handover / t["text_json_package_path"]).read_text()).get("pages") or [])
        else:
            pdf_text_ = pdf_text(handover / t["pdf_package_path"])
        has_brand = bool(BRAND_RE.search(pdf_text_))
        block = URL_BLOCK if URL_RE.search(pdf_text_) else (BRAND_BLOCK if args.block_india_code and has_brand else None)
        if block:
            with conn:
                set_status(conn, t["key"], t["status"], "blocked", block)
            print(f"{t['translation_id']} {t['language']}: NOT staged, India Code text in the PDF (blocked {block})")
            continue
        rel_folder = Path(site_sha(t)) / t["language"] / f"v{t['version']}"
        folder, text_folder = dest_root / rel_folder, text_root / rel_folder
        # The site only serves the PDF; the text JSON (+ RAG) goes to the ledger's text folder for legalquery-ai.
        copies = [] if text_only else [(t["pdf_package_path"], folder / "document.pdf", t["pdf_sha256"])]
        copies.append((t["text_json_package_path"], text_folder / "translation.json", t["text_json_sha256"]))
        if t["rag_package_path"]:
            copies.append((t["rag_package_path"], text_folder / "document.rag.json", t["rag_sha256"]))
        for rel, dst, sha in copies:
            src = handover / rel
            dst.parent.mkdir(parents=True, exist_ok=True)
            if dst.exists():
                if sha256_file(dst) != sha:
                    sys.exit(f"{dst} exists with different content; not overwritten")
                continue
            if sha256_file(src) != sha:
                sys.exit(f"{src}: SHA-256 differs from the manifest; handover damaged?")
            tmp = dst.with_name(dst.name + ".part")
            shutil.copyfile(src, tmp)
            if sha256_file(tmp) != sha:
                tmp.unlink()
                sys.exit(f"{dst}: copy does not match SHA-256")
            os.replace(tmp, dst)
        if site_sha(t) != t["source_sha256"]:  # legalquery-ai accepts translation.json's older source sha with this
            (text_folder / "edition.json").write_text(json.dumps(edition_info(t), indent=2) + "\n")
        with conn:
            reason = t["status_reason"] if t["status"] == "blocked" else None
            if has_brand:
                reason = "india_code_text_allowed"
            if text_only:
                reason = TEXT_ONLY  # the owner's decision (2026-12-01: default), kept in the event history
            set_status(conn, t["key"], t["status"], "staged", reason,
                       staged_path=str(folder.relative_to(site)), staged_at_utc=now())
        what = "no PDF" if text_only else "PDF"
        print(f"{t['translation_id']} {t['language']}: staged {folder.relative_to(site)} ({what}; "
              f"{len(copies) - (0 if text_only else 1)} text file(s) in {text_root.name}/, SHA-256 ok)")


def pdf_text(pdf: Path) -> str:
    """The PDF's text (needs pdftotext, poppler)."""
    if not shutil.which("pdftotext"):
        sys.exit("pdftotext not found (brew install poppler): needed to check PDFs for India Code text")
    out = subprocess.run(["pdftotext", "-q", str(pdf), "-"], capture_output=True, check=False).stdout
    return out.decode("utf-8", "replace")


def pdf_has_brand(pdf: Path) -> bool:
    """True when the PDF's text says "India Code"."""
    return bool(BRAND_RE.search(pdf_text(pdf)))


def cmd_unstage(conn, args):
    """Remove staged copies (the site's PDF, the text folder's JSON) again (never a live one) and record why."""
    site = Path(args.site).resolve()
    text_root = Path(args.text).resolve() if args.text else site / "translations"
    rows = pick(conn, ids_arg(args.ids))
    bad = [t["translation_id"] for t in rows if t["status"] != "staged"]
    if bad:
        sys.exit(f"not staged: {bad}; only staged translations can be unstaged (a live one needs the server too)")
    for t in rows:
        folder = site / t["staged_path"]
        text_folder = text_root / Path(t["staged_path"]).relative_to("translations")
        expected = {"document.pdf": t["pdf_sha256"], "translation.json": t["text_json_sha256"],
                    "document.rag.json": t["rag_sha256"]}
        found = sorted({f for d in (folder, text_folder) if d.is_dir() for f in d.iterdir() if f.name != ".DS_Store"})  # a set: the two folders are one by default
        for f in found:
            if f.name == "edition.json" and f.parent == text_folder and \
                    json.loads(f.read_text()).get("translated_from_sha256") == t["source_sha256"]:
                continue
            if f.name not in expected or sha256_file(f) != expected[f.name]:
                sys.exit(f"{f}: not a file the ledger staged; nothing removed for {t['translation_id']}")
        for f in found:
            f.unlink()
        for top in (folder, text_folder):
            for d in (top, top.parent, top.parent.parent):  # vN, lang, source sha folders when empty
                (d / ".DS_Store").unlink(missing_ok=True)  # Finder's, never the ledger's
                if d.is_dir() and not any(d.iterdir()):
                    d.rmdir()
        new, reason = ("blocked", args.block) if args.block else ("matched", None)
        with conn:
            set_status(conn, t["key"], "staged", new, reason, staged_path=None, staged_at_utc=None)
        print(f"{t['translation_id']} {t['language']}: unstaged -> {new} {reason or ''}".rstrip())


def cmd_reopen(conn, args):
    """blocked -> received, so the next `match` decides again (e.g. after the owner lifts the India Code block)."""
    rows = pick(conn, ids_arg(args.ids))
    bad = [t["translation_id"] for t in rows if t["status"] != "blocked"]
    if bad:
        sys.exit(f"not blocked: {bad}; only blocked translations can be reopened")
    with conn:
        for t in rows:
            set_status(conn, t["key"], "blocked", "received", f"reopened ({t['status_reason']}): {args.note}")
            conn.execute("UPDATE translations SET status_reason = NULL WHERE key = ?", (t["key"],))
    print(f"{len(rows)} reopened; run match next")


def edition_info(t) -> dict:
    return {"translated_from_sha256": t["source_sha256"], "site_source_sha256": t["site_source_sha256"],
            "translation_id": t["translation_id"], "record_uuid": t["record_uuid"],
            "note": "Translation made from an older edition of this PDF; same law text (checked), owner approved. "
                    "The new edition adds a cover page, so page numbers are shifted."}


def cmd_edition(conn, args):
    """unmatched -> received with site_source_sha256 = the English PDF the site now has for the same Act (found by
    record UUID), for translations whose source PDF was re-issued (edition_check_*.md). `match` then decides."""
    site = Path(args.site).resolve()
    by_uuid = {}
    for f in glob.glob(str(site / "content" / "*" / "acts" / "*" / "act.json")):
        a = json.loads(Path(f).read_text())
        by_uuid.setdefault(a.get("record_id"), []).append(a)
    rows = pick(conn, ids_arg(args.ids))
    plan = []
    for t in rows:
        if t["status"] != "unmatched":
            sys.exit(f"{t['translation_id']}: status {t['status']}; only unmatched translations get an edition")
        acts = by_uuid.get(t["record_uuid"]) or []
        english = {f["sha256"] for a in acts for f in a.get("files", []) if f.get("language") == "en" and f.get("sha256")}
        if len(english) != 1:
            sys.exit(f"{t['translation_id']}: {len(english)} English PDFs on the site for record {t['record_uuid']}; "
                     "need exactly one")
        plan.append((t, english.pop()))
    with conn:
        for t, sha in plan:
            set_status(conn, t["key"], t["status"], "received",
                       f"source_edition_differs: attached to site PDF {sha[:12]}…: {args.note}", site_source_sha256=sha)
            conn.execute("UPDATE translations SET status_reason = NULL WHERE key = ?", (t["key"],))
    print(f"{len(plan)} attached to the site's current PDF edition; run match next")


RECEIPT_COLS = ["key", "translation_id", "version", "language", "title", "jurisdiction", "record_uuid", "act_id",
                "source_sha256", "pdf_sha256", "result", "detail", "attached_to_site_pdf_sha256", "act_page"]


def receipt_row(t, uuids_on_site: set, site_url: str) -> dict:
    """One translation in the IMPORT_GUIDE's report categories."""
    status, reason = t["status"], t["status_reason"] or ""
    detail = ""
    if status in ("staged", "live"):
        result = "attached" if status == "staged" else "attached_live"
        if reason == TEXT_ONLY:
            detail = "text only (the package had no translated PDF): in the search database, not shown on the website"
        elif t["site_source_sha256"]:
            detail = ("attached to the newer edition of the source PDF now on the site (same law text checked); "
                      "page numbers shifted by its new cover page")
    elif status == "blocked":
        result = "restricted_unpublished"
        detail = {"state_language_scope_review": "State/UT draft: territorial-scope and language check pending",
                  "official_hindi_pdf_exists": "the Act has an official Hindi PDF; no AI Hindi is shown",
                  "india_code_url_in_pdf": "the translated PDF contains an India Code web address",
                  "india_code_text_in_pdf": "the translated PDF contains the text India Code",
                  "language_not_supported_by_site": "language not offered by the site"}.get(reason, reason)
    elif status == "unmatched":
        if t["record_uuid"] in uuids_on_site:
            result = "unmatched_newer_edition_on_site"
            detail = "the Act is on the site, but its PDF is a newer edition than the one translated"
        else:
            result = "unmatched_act_not_on_site_yet"
            detail = "the source Act is not on the site yet; kept, attached when it is added"
    elif status == "changed":
        result, detail = "checksum_conflict", "a later handover brought different files for this key"
    else:
        result, detail = status, reason
    page = ""
    if t["site_act_path"]:
        jur, _, slug = t["site_act_path"].partition("/acts/")
        page = f"{site_url.rstrip('/')}/acts/{jur}/{slug}"
    return {"key": t["key"], "translation_id": t["translation_id"], "version": t["version"],
            "language": t["language"], "title": t["title"], "jurisdiction": t["jurisdiction"],
            "record_uuid": t["record_uuid"], "act_id": t["act_id"], "source_sha256": t["source_sha256"],
            "pdf_sha256": t["pdf_sha256"], "result": result, "detail": detail,
            "attached_to_site_pdf_sha256": t["site_source_sha256"] or "", "act_page": page}


def cmd_receipt(conn, args):
    """Write the import report the owner asked for (IMPORT_GUIDE.txt step 8) into --out: import_report.csv (one row
    per translation key received), received_keys.txt (one key per line, to leave out of the next handover) and
    summary.json (counts). Reads the site only for record UUIDs; writes nothing else."""
    site = Path(args.site).resolve()
    uuids = set()
    for f in glob.glob(str(site / "content" / "*" / "acts" / "*" / "act.json")):
        uuids.add(json.loads(Path(f).read_text()).get("record_id"))
    out = Path(args.out)
    out.mkdir(parents=True, exist_ok=True)
    rows = [receipt_row(t, uuids, args.site_url)
            for t in conn.execute("SELECT * FROM translations ORDER BY translation_id, version")]
    with open(out / "import_report.csv", "w", newline="", encoding="utf-8") as f:
        w = csv.DictWriter(f, RECEIPT_COLS)
        w.writeheader()
        w.writerows(rows)
    (out / "received_keys.txt").write_text("".join(f"{r['key']}\n" for r in rows))
    counts: dict[str, int] = {}
    by_lang: dict[str, dict[str, int]] = {}
    for r in rows:
        counts[r["result"]] = counts.get(r["result"], 0) + 1
        by_lang.setdefault(r["language"], {}).setdefault(r["result"], 0)
        by_lang[r["language"]][r["result"]] += 1
    handovers = [dict(h) for h in conn.execute("SELECT name, translations, manifest_sha256 FROM handovers ORDER BY id")]
    summary = {"generated_at_utc": now(), "handovers_received": handovers, "translations_received": len(rows),
               "by_result": dict(sorted(counts.items())), "by_language": dict(sorted(by_lang.items()))}
    (out / "summary.json").write_text(json.dumps(summary, indent=2, ensure_ascii=False) + "\n")
    print(json.dumps(summary["by_result"], indent=1))
    print(f"{len(rows)} rows: {out}/import_report.csv, received_keys.txt, summary.json")


def cmd_live(conn, args):
    rows = pick(conn, ids_arg(args.ids))
    bad = [t["translation_id"] for t in rows if t["status"] != "staged"]
    if bad:
        sys.exit(f"not staged: {bad}; only staged translations can be marked live")
    with conn:
        for t in rows:
            set_status(conn, t["key"], "staged", "live", args.note, live_at_utc=now(), live_note=args.note)
    print(f"{len(rows)} marked live")


def cmd_report(conn, args):
    total = conn.execute("SELECT count(*) FROM translations").fetchone()[0]
    print(f"Translations in the ledger: {total}")
    for h in conn.execute("SELECT * FROM handovers ORDER BY id"):
        print(f"  handover {h['name']}: {h['translations']} ({h['new']} new, {h['unchanged']} unchanged, "
              f"{h['changed']} changed), verification {h['verification_status']}")
    print("\nBy status:")
    for r in conn.execute("SELECT status, coalesce(status_reason, '') reason, count(*) n FROM translations "
                          "GROUP BY 1, 2 ORDER BY 1, 3 DESC"):
        print(f"{r['n']:6}  {r['status']:10} {r['reason']}")
    print("\nStaged / live by language:")
    for r in conn.execute("SELECT language, sum(status = 'staged') s, sum(status = 'live') l FROM translations "
                          "GROUP BY 1 HAVING s + l > 0 ORDER BY 1"):
        print(f"  {r['language']}: staged {r['s']}, live {r['l']}")
    if args.csv:
        cols = ["key", "translation_id", "version", "language", "title", "jurisdiction", "ai_provider",
                "record_uuid", "act_id", "source_sha256", "site_source_sha256", "pdf_sha256", "status", "status_reason", "site_act_path",
                "staged_path", "staged_at_utc", "live_at_utc"]
        with open(args.csv, "w", newline="", encoding="utf-8") as f:
            w = csv.writer(f)
            w.writerow(cols)
            for r in conn.execute(f"SELECT {', '.join(cols)} FROM translations ORDER BY translation_id, version"):
                w.writerow(list(r))
        print(f"\nCSV: {args.csv}")


def cmd_show(conn, args):
    for t in pick(conn, [args.id]):
        for k in t.keys():
            print(f"{k:26} {t[k]}")
        print("\nHistory:")
        for e in conn.execute("SELECT * FROM events WHERE key = ? ORDER BY id", (t["key"],)):
            print(f"  {e['at_utc']}  {e['from_status'] or '-'} -> {e['to_status']}  {e['reason'] or ''}")


def main(argv=None):
    p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    p.add_argument("--db", default=str(DEFAULT_DB))
    sub = p.add_subparsers(dest="cmd", required=True)
    s = sub.add_parser("import"); s.add_argument("handover"); s.add_argument("--allow-unverified", action="store_true")
    s = sub.add_parser("import-text"); s.add_argument("project")
    s = sub.add_parser("match"); s.add_argument("--site", required=True)
    s = sub.add_parser("stage"); s.add_argument("--site", required=True); s.add_argument("--ids", required=True)
    s.add_argument("--text", default=None, help="folder for translation.json / document.rag.json (default: <site>/translations, beside the PDF)")
    s.add_argument("--allow-blocked", action="store_true", help="also stage blocked ones (owner decision needed)")
    s.add_argument("--block-india-code", action="store_true",
                   help="block PDFs whose text says 'India Code' (off by default since 2026-12-01; a PDF with an India "
                        "Code web address is always blocked)")
    s.add_argument("--allow-india-code", action="store_true", help=argparse.SUPPRESS)  # old flag, now the default
    s = sub.add_parser("reopen"); s.add_argument("--ids", required=True); s.add_argument("--note", required=True)
    s = sub.add_parser("edition"); s.add_argument("--site", required=True); s.add_argument("--ids", required=True)
    s.add_argument("--note", required=True)
    s = sub.add_parser("unstage"); s.add_argument("--site", required=True); s.add_argument("--ids", required=True)
    s.add_argument("--text", default=None, help="default: <site>/translations")
    s.add_argument("--block", metavar="REASON", help="mark them blocked with this reason (else back to matched)")
    s = sub.add_parser("live"); s.add_argument("--ids", required=True); s.add_argument("--note", required=True)
    s = sub.add_parser("receipt"); s.add_argument("--site", required=True); s.add_argument("--out", required=True)
    s.add_argument("--site-url", default="https://act.legalquery.in")
    s = sub.add_parser("report"); s.add_argument("--csv")
    s = sub.add_parser("show"); s.add_argument("id", type=int)
    args = p.parse_args(argv)
    conn = connect(Path(args.db))
    {"import": cmd_import, "import-text": cmd_import_text, "match": cmd_match, "stage": cmd_stage, "unstage": cmd_unstage, "reopen": cmd_reopen, "edition": cmd_edition,
     "live": cmd_live,
     "report": cmd_report, "receipt": cmd_receipt, "show": cmd_show}[args.cmd](conn, args)


if __name__ == "__main__":
    main()
