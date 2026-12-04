"""Preview only: the whole text of a Parliament Bill PDF (Lok Sabha layout) as content/bills/<slug>/ (legalquery-web
docs/CONTENT.md › Bills): enacting formula, clauses (with chapters, marginal headings and the other marginal notes),
Statement of Objects and Reasons, Financial Memorandum, Annexure (headings, "* * *" rows, tables) and who moved it.

Reads `pdftotext -bbox-layout` (poppler). Text column x 115–476 pt; marginal notes (headings, Act citations) are
small type outside it; line and page numbers are dropped.

  python3 -I bill_extract.py <pdf> <out content dir> <slug> <json overrides>
"""
from __future__ import annotations

import hashlib
import html
import json
import os
import re
import shutil
import subprocess
import sys

COL_MIN, COL_MAX = 115.0, 476.0
SMALL = 8.5          # marginal notes and line numbers are 7.2 pt tall; text 9.5 or 11.7
PAGE_CENTRE = 297.6
CITATION = re.compile(r'(\d+ of \d{4}\.\s*)+')


def lines_of(pdf: str) -> list[dict]:
    out = subprocess.run(['pdftotext', '-bbox-layout', pdf, '-'], capture_output=True, text=True, check=True).stdout
    result = []
    for p, body in enumerate(re.findall(r'<page [^>]*>(.*?)</page>', out, re.S), 1):
        for x0, y0, x1, y1, inner in re.findall(
                r'<line xMin="([\d.]+)" yMin="([\d.]+)" xMax="([\d.]+)" yMax="([\d.]+)">(.*?)</line>', body, re.S):
            words = [(float(a), float(b), html.unescape(t)) for a, b, t in
                     re.findall(r'<word xMin="([\d.]+)" yMin="[\d.]+" xMax="([\d.]+)" yMax="[\d.]+">([^<]*)</word>', inner)]
            text = ''
            prev_end = None
            for a, b, t in words:
                # Small capitals come out as two words with no gap ("A SSEMBLY"): join them.
                if prev_end is not None:
                    text += '' if a - prev_end < 0.6 else ' '
                text += t
                prev_end = b
            result.append({'page': p, 'x': float(x0), 'y': float(y0), 'x1': float(x1), 'h': float(y1) - float(y0),
                           'text': text.strip()})
    return result


def is_text(line: dict) -> bool:
    """Any line of the page's text (not a marginal note, line number or page number)."""
    t = line['text']
    page_number = re.fullmatch(r'\d+', t) is not None and abs((line['x'] + line['x1']) / 2 - PAGE_CENTRE) < 20
    return line['h'] > SMALL and line['y'] > 50 and t != '' and not page_number and not re.fullmatch(r'[—–_\s]+', t)


def is_note(line: dict) -> bool:
    return (line['x1'] < COL_MIN or line['x'] > COL_MAX) and line['h'] <= SMALL and not re.fullmatch(r'\d+', line['text'])


def is_centred(line: dict) -> bool:
    # Text lines start at 123 or an indent (147, 150, 171 …) and end near 472: their centre is 10+ pt off.
    # Annexure pages centre their headings on 311 pt (their text runs to 499).
    centre = (line['x'] + line['x1']) / 2
    if re.match(r'\([a-z0-9]+\)\s', line['text']) or re.search(r'[;:,]$', line['text']):
        return False  # a short item of a list, "(a) the elected members …;"
    return (abs(centre - PAGE_CENTRE) < 6 or abs(centre - 311.4) < 4) and line['x1'] - line['x'] < 300 and line['x'] > 150


def notes(lines: list[dict]) -> list[dict]:
    """Marginal notes per page and side; a note ends at a line ending in '.'."""
    out = []
    for page in sorted({l['page'] for l in lines}):
        for left in (True, False):
            cur = None
            for l in sorted((l for l in lines if l['page'] == page and is_note(l) and (l['x1'] < COL_MIN) == left),
                            key=lambda l: l['y']):
                if cur is None or cur['done'] or l['y'] - cur['last'] > 14:
                    cur = {'page': page, 'y': l['y'], 'last': l['y'], 'text': l['text'], 'done': False, 'used': False}
                    out.append(cur)
                else:
                    cur['text'] += ('' if cur['text'].endswith('-') else ' ') + l['text']
                    cur['last'] = l['y']
                cur['done'] = cur['text'].endswith('.')
    for n in out:
        n['citation'] = bool(CITATION.fullmatch(n['text']))
    return out


def title_case(text: str) -> str:
    small = {'a', 'an', 'and', 'as', 'at', 'by', 'for', 'in', 'of', 'on', 'or', 'the', 'to', 'with'}
    words = text.lower().split()
    return ' '.join(w if i and w in small else w[:1].upper() + w[1:] for i, w in enumerate(words))


def join(a: str, b: str) -> str:
    return a + b if a.endswith('-') and not a.endswith(' -') else a + ' ' + b


def blocks(lines: list[dict], table_ok: bool = False) -> list[dict]:
    """Lines (reading order) → blocks: {'kind': 'p'|'h'|'stars'|'table', 'text', 'page', 'y', 'y_end'}.
    A paragraph breaks at a gap over 15 pt, a line level with the previous one but further right, or a new page after
    a finished sentence; centred short lines are headings; rows of '*' are omissions; a table (Year | Number | Short title
    | Amendments) is read by column when $table_ok."""
    out: list[dict] = []
    prev = None
    i = 0
    while i < len(lines):
        line = lines[i]
        t = line['text']
        if re.fullmatch(r'_+', t):
            prev = None
            i += 1
            continue
        if re.fullmatch(r'[*\s]+', t):
            if not out or out[-1]['kind'] != 'stars' or abs(out[-1]['y'] - line['y']) > 3 or out[-1]['page'] != line['page']:
                out.append({'kind': 'stars', 'text': '*', 'page': line['page'], 'y': line['y'], 'y_end': line['y']})
            prev = None
            i += 1
            continue
        if 'html' in line:
            out.append({'kind': 'table', 'text': line['html'], 'page': line['page'], 'y': line['y'], 'y_end': line['y']})
            prev = None
            i += 1
            continue
        if table_ok and t == 'Year' and line['x'] < COL_MIN:
            table, i = read_table(lines, i)
            out.append(table)
            prev = None
            continue
        if is_centred(line) and (prev is None or line['y'] - prev['y'] > 13 or line['page'] != prev['page'] or prev.get('centred')):
            if out and out[-1]['kind'] == 'h' and prev is not None and prev.get('centred') and line['page'] == prev['page'] \
                    and line['y'] - prev['y'] < 14 and not re.search(r'[.:)]$', out[-1]['text']) and not t.startswith('('):
                out[-1]['text'] = join(out[-1]['text'], t)
            else:
                out.append({'kind': 'h', 'text': t, 'page': line['page'], 'y': line['y'], 'y_end': line['y']})
            prev = line | {'centred': True}
            i += 1
            continue
        new = prev is None or bool(prev.get('centred'))
        if not new:
            if line['page'] != prev['page']:
                new = (bool(re.match(r'(\d+[A-Z]*\.\s|\([a-z0-9]+\)|“|‘|Provided|Explanation|CHAPTER\b)', t))
                       or (t.upper() == t and re.search('[A-Z]', t) is not None)
                       or bool(re.search(r'[.;:—–]\W*$', out[-1]['text'])))
            else:
                new = line['y'] - prev['y'] > 15 or (abs(line['y'] - prev['y']) < 3 and line['x'] > prev['x1'] + 20)
        if new or not out or out[-1]['kind'] != 'p':
            out.append({'kind': 'p', 'text': t, 'page': line['page'], 'y': line['y'], 'y_end': line['y'], 'x': line['x']})
        else:
            out[-1]['text'] = join(out[-1]['text'], t)
            if line['page'] == out[-1]['page']:
                out[-1]['y_end'] = line['y']
        prev = line
        i += 1
    return out


def read_table(lines: list[dict], i: int) -> tuple[dict, int]:
    """A Schedule table: header rows, then rows that start with a year in the first column. Columns by x: Year < 75,
    Number < 120, Short title < 205, Amendments (paragraphs) beyond. Ends at a '____' rule or a centred heading."""
    cols = [75.0, 120.0, 205.0]
    head: list[list[str]] = [['', '', '', '']]
    numbers = ['', '', '', '']  # "(1) (2) (3) (4)" printed under the column headings
    rows: list[dict] = []
    in_head = True
    while i < len(lines):
        l = lines[i]
        t = l['text']
        if is_centred(l) and rows and l['x'] < 205:
            break
        c = sum(l['x'] >= b for b in cols)
        if re.fullmatch(r'\(\d\)', t):
            if not numbers[c]:
                numbers[c] = t
            i += 1
            continue
        if in_head and not re.fullmatch(r'\d{4}', t) and c < 3 or (in_head and t in ('Amendments',)):
            if t not in ('(1)', '(2)', '(3)', '(4)'):
                head[0][c] = join(head[0][c], t).strip()
            i += 1
            continue
        if c == 0 and re.fullmatch(r'\d{4}', t):
            in_head = False
            rows.append({'cells': [t, '', '', ''], 'paras': [], 'prev': None})
            i += 1
            continue
        if not rows:
            i += 1
            continue
        # A row's first Amendments line can sit a few points above its year: start that row first.
        ahead = next((m for m in lines[i + 1:i + 4] if m['page'] == l['page'] and 0 <= m['y'] - l['y'] < 5
                      and m['x'] < cols[0] and re.fullmatch(r'\d{4}', m['text'])), None)
        if ahead is not None and c == 3:
            lines.remove(ahead)
            lines.insert(i, ahead)
            continue
        row = rows[-1]
        if c < 3:
            row['cells'][c] = join(row['cells'][c], t).strip()
        else:
            p = row['prev']
            new = p is None or (l['page'] == p['page'] and l['y'] - p['y'] > 15) or (
                l['page'] != p['page'] and bool(re.search(r'[.;:—–]\W*$', row['paras'][-1])))
            if new:
                row['paras'].append(t)
            else:
                row['paras'][-1] = join(row['paras'][-1], t)
            row['prev'] = l
        i += 1
    body = ''.join(
        '<tr>' + ''.join(f'<td>{esc(c)}</td>' for c in r['cells'][:3])
        + '<td>' + ''.join(f'<p>{esc(p)}</p>' for p in r['paras']) + '</td></tr>' for r in rows)
    headings = ''.join(f'<th scope="col">{esc(h)}</th>' for h in head[0])
    if any(numbers):
        headings += '</tr><tr class="col-numbers">' + ''.join(f'<th scope="col">{esc(n)}</th>' for n in numbers)
    text = f'<div class="table-wrap"><table class="law-table"><thead><tr>{headings}</tr></thead><tbody>{body}</tbody></table></div>'
    return {'kind': 'table', 'text': text, 'page': lines[i - 1]['page'] if i else 0, 'y': 0, 'y_end': 0}, i


def numbered_tables(lines: list[dict]) -> list[dict]:
    """A small table printed as a row of column numbers "1 2 3 … k" (k >= 3, one word each, level with each other)
    with its row(s) just below: e.g. "‘‘3. Jammu and Kashmir | 90 | 7 | 9 | 90 | 7 | 9”." Its lines are replaced by one
    line carrying the table's HTML; each word goes to the column whose number is nearest to its left edge."""
    out = list(lines)
    for page in sorted({l['page'] for l in lines}):
        on_page = [l for l in out if l['page'] == page and l['h'] > SMALL and re.fullmatch(r'\d', l['text'])]
        for y in sorted({round(l['y'], 0) for l in on_page}):
            head = sorted((l for l in on_page if abs(l['y'] - y) < 1.5), key=lambda l: l['x'])
            if len(head) < 3 or [l['text'] for l in head] != [str(n) for n in range(1, len(head) + 1)]:
                continue
            body = [l for l in out if l['page'] == page and l not in head and l['h'] > SMALL
                    and 2 < l['y'] - head[0]['y'] < 22 and l['x'] >= head[0]['x'] - 5]
            if not body:
                continue
            rows: dict[int, list[str]] = {}
            for l in sorted(body, key=lambda l: (round(l['y'] / 6), l['x'])):
                col = max(k for k, h in enumerate(head) if h['x'] <= l['x'] + 3) if l['x'] + 3 >= head[0]['x'] else 0
                key = round(l['y'] / 6)
                rows.setdefault(key, [''] * len(head))
                rows[key][col] = (rows[key][col] + ' ' + l['text']).strip()
            # Lines of one row can be a few points apart (bigger type): merge rows that fill different columns.
            merged: list[list[str]] = []
            for r in rows.values():
                if merged and all(not a or not b for a, b in zip(merged[-1], r)):
                    merged[-1] = [a or b for a, b in zip(merged[-1], r)]
                else:
                    merged.append(r)
            html_ = ('<div class="table-wrap"><table class="law-table law-table-numbered"><thead><tr>'
                     + ''.join(f'<th scope="col">{esc(h["text"])}</th>' for h in head) + '</tr></thead><tbody>'
                     + ''.join('<tr>' + ''.join(f'<td>{esc(c)}</td>' for c in r) + '</tr>' for r in merged)
                     + '</tbody></table></div>')
            at = out.index(head[0])
            table = {'page': page, 'x': head[0]['x'], 'x1': max(l['x1'] for l in head + body), 'y': head[0]['y'],
                     'h': 11.7, 'text': '[table]', 'html': html_}
            out = [l for l in out if l not in head and l not in body]
            out.insert(min(at, len(out)), table)
    return out


def esc(text: str) -> str:
    return html.escape(text, quote=False)


def attach_notes(blocks_: list[dict], margin: list[dict]) -> None:
    """Each marginal note not used yet goes with the paragraph or heading level with it: a heading-type note in front
    (marginal heading), an Act citation after it."""
    for n in margin:
        if n['used']:
            continue
        best = None
        for b in blocks_:
            if b['kind'] not in ('p',) or b['page'] != n['page']:
                continue
            if b['y'] - 6 <= n['y'] <= b['y_end'] + 12:
                best = b
                break
        if best is None:
            # Beside a '* * *' row or a table: the nearest paragraph on that page.
            near = [b for b in blocks_ if b['kind'] == 'p' and b['page'] == n['page']]
            best = min(near, key=lambda b: min(abs(b['y'] - n['y']), abs(b['y_end'] - n['y'])), default=None)
        if best is None:
            continue
        n['used'] = True
        best.setdefault('cite' if n['citation'] else 'note', []).append(n['text'])


def render(blocks_: list[dict]) -> str:
    out = []
    for b in blocks_:
        if b['kind'] == 'p':
            note = ''.join(f'<span class="margin-note">{esc(n)}</span> ' for n in b.get('note', []))
            cite = ''.join(f' <span class="margin-cite">{esc(c.rstrip("."))}</span>' for c in b.get('cite', []))
            out.append(f'<p>{note}{esc(b["text"])}{cite}</p>')
        elif b['kind'] == 'h':
            out.append(f'<h4 class="law-heading">{esc(b["text"])}</h4>')
        elif b['kind'] == 'stars':
            out.append('<p class="omitted">* * * * *</p>')
        else:
            out.append(b['text'])
    return ''.join(out)


def main() -> None:
    pdf, out, slug, overrides = sys.argv[1], sys.argv[2], sys.argv[3], json.loads(sys.argv[4])
    lines = numbered_tables(lines_of(pdf))
    margin = notes(lines)
    text = sorted((l for l in lines if is_text(l)), key=lambda l: (l['page'], round(l['y']), l['x']))

    # Split the lines into parts by their marker lines.
    parts: dict[str, list[dict]] = {k: [] for k in ('front', 'clauses', 'statement', 'memo', 'annexure', 'back')}
    part = 'front'
    last_page = max(l['page'] for l in lines)
    for l in text:
        t = l['text']
        if part == 'front' and parts['front'] and re.search(r'as follows:\s*[—–-]+$', parts['front'][-1]['text']):
            part = 'clauses'
        if t == 'STATEMENT OF OBJECTS AND REASONS':
            part = 'statement'
        elif t == 'FINANCIAL MEMORANDUM':
            part = 'memo'
        elif t == 'ANNEXURE':
            part = 'annexure'
        elif t == 'LOK SABHA' and l['page'] == last_page:
            part = 'back'
        parts[part].append(l)

    # Front: the enacting formula ("BE it enacted … as follows:—").
    front = blocks(parts['front'])
    formula = next((b['text'] for b in front if b['kind'] == 'p' and b['text'].upper().startswith('BE IT ENACTED')), '')

    # Clauses, with chapters; only the text column (the clause part has no tables).
    clause_lines = [l for l in parts['clauses'] if l['x'] >= COL_MIN and l['x1'] <= COL_MAX + 2]
    clauses: list[dict] = []
    chapter = ''
    pending: list[str] | None = None
    for b in blocks(clause_lines):
        t = b['text']
        m = re.fullmatch(r'CHAPTER ([IVXLC]+)', t)
        if m:
            pending = [f'CHAPTER {m.group(1)}']
            continue
        # A chapter's title: the all-caps lines after it (a long one is wider than a centred heading).
        if pending is not None and (b['kind'] == 'h' or (not re.search(r'[a-z]', t) and not re.match(r'\d', t))):
            pending.append(t)
            continue
        if pending is not None:
            chapter = pending[0] + (' – ' + title_case(' '.join(pending[1:])) if len(pending) > 1 else '')
            pending = None
        m = re.match(r'(\d+)\.\s+(.*)', t, re.S)
        if b['kind'] == 'p' and m and int(m.group(1)) == len(clauses) + 1 and b['x'] < 160:
            clauses.append({'number': m.group(1), 'page': b['page'], 'y': b['y'], 'chapter': chapter,
                            'blocks': [b | {'text': m.group(2)}]})
        elif clauses:
            clauses[-1]['blocks'].append(b)
    # Clause headings: the marginal note level with the clause's first line; then the other notes go with their lines.
    for c in clauses:
        near = [n for n in margin if n['page'] == c['page'] and not n['citation'] and abs(n['y'] - c['y']) < 8]
        best = min(near, key=lambda n: abs(n['y'] - c['y'])) if near else None
        c['heading'] = re.sub(r'\.$', '', best['text']) if best else ''
        if best:
            best['used'] = True
    attach_notes([b for c in clauses for b in c['blocks']], margin)

    statement = blocks(parts['statement'][1:])
    memo = blocks(parts['memo'][1:])
    annexure = blocks(parts['annexure'], table_ok=True)
    attach_notes(statement + memo + annexure, margin)
    back = ' '.join(l['text'] for l in parts['back'])
    moved = re.search(r'\((Shri|Smt\.|Dr\.)[^()]*(\([^()]*\)[^()]*)*\)\s*$', back)

    folder = f'{out}/bills/{slug}'
    shutil.rmtree(folder, ignore_errors=True)
    os.makedirs(f'{folder}/clauses')
    os.makedirs(f'{folder}/pdf')
    name = f"Bill-{overrides['bill_number']}-{overrides['year']}.pdf"
    shutil.copyfile(pdf, f'{folder}/pdf/{name}')
    entries = []
    for c in clauses:
        entry = {'slug': f"clause-{c['number']}", 'number': c['number'], 'heading': c['heading'], 'chapter': c['chapter']}
        entries.append(entry)
        with open(f"{folder}/clauses/{entry['slug']}.json", 'w', encoding='utf-8') as f:
            json.dump(entry | {'body_html': render(c['blocks'])}, f, ensure_ascii=False)
    data = open(f'{folder}/pdf/{name}', 'rb').read()
    bill = {'format': 1, 'slug': slug} | overrides | {
        'enacting_formula': formula,
        'moved_by': moved.group(0).strip()[1:-1] if moved else '',
        'statement_html': render(statement), 'memorandum_html': render(memo), 'annexure_html': render(annexure),
        'files': [{'filename': name, 'language': 'en', 'size': len(data), 'sha256': hashlib.sha256(data).hexdigest(),
                   'path': f'bills/{slug}/pdf/{name}'}],
        'clauses': entries, 'act': None,
    }
    with open(f'{folder}/bill.json', 'w', encoding='utf-8') as f:
        json.dump(bill, f, ensure_ascii=False, indent=1)
    unused = [n['text'] for n in margin if not n['used']]
    print(json.dumps({'slug': slug, 'clauses': len(entries), 'no_heading': [e['number'] for e in entries if not e['heading']],
                      'chapters': len({e['chapter'] for e in entries if e['chapter']}), 'formula': formula[:40],
                      'moved_by': bill['moved_by'], 'statement': len(statement), 'memo': len(memo),
                      'annexure': len(annexure), 'tables': sum(b['kind'] == 'table' for b in annexure),
                      'notes_unused': unused}, ensure_ascii=False))


if __name__ == '__main__':
    main()
