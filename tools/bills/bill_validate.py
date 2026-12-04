"""Validate a Bill's live pages against its PDF, word by word and in order.

  python3 -I bill_validate.py <pdf> <base url> <slug>

PDF side: every text line of the PDF (pdftotext -bbox-layout), page numbers dropped, a word broken at a line end
("up-to-" + "date") joined again. Site side: the text the site shows from the PDF: Clauses page (enacting formula,
chapters, clause numbers, headings, text), Bill Details (long title, Moved by, Statement, memoranda), Annexure.

A word counts as shown when a run of 3 words around it is on the other side; a run left over that is on the other
side as a phrase is only in another place (a margin note shown at the start of its paragraph). What is left after that
is reported: MISSING (in the PDF, not on the site) and EXTRA (on the site, not in the PDF).
"""
import html
import re
import subprocess
import sys
import urllib.request
from html.parser import HTMLParser

N = 3


def norm_words(text: str) -> list[str]:
    text = html.unescape(text).lower()
    text = re.sub(r'[‘’`´]', "'", text)
    text = re.sub(r'[“”]', '"', text)
    out = []
    for w in text.split():
        w = re.sub(r"[^\w]", '', w)
        if w:
            out.append(w)
    return out


def pdf_words(pdf: str) -> list[str]:
    xml = subprocess.run(['pdftotext', '-bbox-layout', pdf, '-'], capture_output=True, text=True, check=True).stdout
    words: list[str] = []
    for page in re.findall(r'<page .*?</page>', xml, re.S):
        width = float(re.search(r'width="([\d.]+)"', page).group(1))
        for line in re.findall(r'<line [^>]*>(.*?)</line>', page, re.S):
            ws = [(float(a), float(b), html.unescape(t)) for a, b, t in
                  re.findall(r'<word xMin="([\d.]+)" yMin="[\d.]+" xMax="([\d.]+)" yMax="[\d.]+">(.*?)</word>', line)]
            # Margin line numbers (5, 10, 15 … printed beside the text) are not content.
            ws = [w for k, w in enumerate(ws) if not (re.fullmatch(r'\d{1,2}', w[2]) and int(w[2]) % 5 == 0 and (w[0] < 110 or w[0] > 480)
                                                      and not (k + 1 < len(ws) and ws[k + 1][2] == 'of'))]
            if not ws:
                continue
            # Small capitals are printed as separate words ("L" "OK" "S" "ABHA"): join words less than 0.6 pt apart.
            joined = [list(ws[0])]
            for x0, x1, t in ws[1:]:
                if x0 - joined[-1][1] < 0.6:
                    joined[-1][1], joined[-1][2] = x1, joined[-1][2] + t
                else:
                    joined.append([x0, x1, t])
            ws = joined
            text = ' '.join(t for _, _, t in ws)
            centre = (ws[0][0] + ws[-1][1]) / 2 if ws else 0
            if re.fullmatch(r'\d{1,3}', text) and abs(centre - width / 2) < 40:
                continue  # page number
            if words and words[-1].endswith('-') and not words[-1].endswith('--'):
                first, *rest = text.split() or ['']
                words[-1] += first
                text = ' '.join(rest)
            words += text.split()
    return [n for w in words for n in norm_words(w)]


class Grab(HTMLParser):
    """Text inside elements whose class is one of `classes`, or whose id is in `ids` (to the end of that element)."""

    def __init__(self, classes: set[str], stop_ids: set[str] = frozenset()):
        super().__init__(convert_charrefs=True)
        self.classes, self.depth, self.out, self.stack = classes, 0, [], []

    def handle_starttag(self, tag, attrs):
        if tag in ('br', 'img', 'input', 'meta', 'link', 'hr', 'col', 'source', 'wbr'):
            return
        cls = set((dict(attrs).get('class') or '').split())
        hit = self.depth > 0 or bool(cls & self.classes)
        self.stack.append(hit and self.depth == 0 and bool(cls & self.classes))
        if self.stack[-1]:
            self.depth = 1
        elif self.depth:
            self.depth += 1
        self.out.append(' ')

    def handle_endtag(self, tag):
        if tag in ('br', 'img', 'input', 'meta', 'link', 'hr', 'col', 'source', 'wbr') or not self.stack:
            return
        self.stack.pop()
        if self.depth:
            self.depth -= 1
        self.out.append(' ')

    def handle_data(self, data):
        if self.depth:
            self.out.append(data)


def fetch(url: str) -> str:
    with urllib.request.urlopen(url) as r:
        return r.read().decode('utf-8')


def site_text(base: str, slug: str) -> tuple[str, list[str]]:
    parts = []
    page = fetch(f'{base}/bills/{slug}')
    badges = re.findall(r'<span class="badge">Clause (\w+)</span>', page)
    # The site's "Clause 7" label is the PDF's "7.": keep only the number.
    page = re.sub(r'<span class="badge">Clause (\w+)</span>', r'<span class="badge">\1</span>', page)
    g = Grab({'enacting', 'sec-chapter', 'badge', 'sec-title', 'law-text'})
    g.feed(page)
    parts.append(''.join(g.out))
    details = fetch(f'{base}/bills/{slug}/details')
    rows = dict(re.findall(r'<th scope="row">(.*?)</th><td>(.*?)</td>', details, re.S))
    for k in ('Title', 'Long title', 'Moved by'):
        parts.append(re.sub(r'<[^>]+>', ' ', rows.get(k, '')))
    g = Grab({'law-text'})
    g.feed(details)
    parts.append(''.join(g.out))
    for h in re.findall(r'<h2 class="h2" id="\w+">(.*?)</h2>', details):
        parts.append(h)
    try:
        annex = fetch(f'{base}/bills/{slug}/annexure')
        g = Grab({'bill-annexure'})
        g.feed(annex)
        parts.append('ANNEXURE ' + ''.join(g.out))
    except Exception:
        pass
    return ' '.join(parts), badges


def covered(a: list[str], b: list[str]) -> list[bool]:
    grams = {tuple(b[i:i + N]) for i in range(len(b) - N + 1)}
    ok = [False] * len(a)
    for i in range(len(a) - N + 1):
        if tuple(a[i:i + N]) in grams:
            for j in range(i, i + N):
                ok[j] = True
    return ok


def runs(a: list[str], ok: list[bool], other: str) -> list[str]:
    out, i = [], 0
    while i < len(a):
        if ok[i]:
            i += 1
            continue
        j = i
        while j < len(a) and not ok[j]:
            j += 1
        phrase = ' '.join(a[i:j])
        if f' {phrase} ' not in other:
            out.append(phrase)
        i = j
    return out


def main() -> None:
    pdf, base, slug = sys.argv[1:4]
    p = pdf_words(pdf)
    text, badges = site_text(base.rstrip('/'), slug)
    s = norm_words(text)
    missing = runs(p, covered(p, s), ' ' + ' '.join(s) + ' ')
    extra = runs(s, covered(s, p), ' ' + ' '.join(p) + ' ')
    pdf_raw = subprocess.run(['pdftotext', '-layout', pdf, '-'], capture_output=True, text=True).stdout
    body = re.split(r'STATEMENT OF OBJECTS AND REASONS', pdf_raw)[0]
    print(f'== {slug}')
    print(f'   PDF words {len(p)}, site words {len(s)}; clauses on the page: {len(badges)} '
          f'(1..{len(badges)} in order: {badges == [str(i) for i in range(1, len(badges) + 1)]})')
    # Words of a table are read row by row on the site but cell by cell from the PDF: a run left on one side whose
    # words are all in the runs left on the other side is the same text in another order.
    import collections
    left_m = collections.Counter(w for m in missing for w in m.split())
    left_e = collections.Counter(w for m in extra for w in m.split())
    print(f'   after order-only differences: MISSING {sum((left_m - left_e).values())} words {dict(left_m - left_e)}, '
          f'EXTRA {sum((left_e - left_m).values())} words {dict(left_e - left_m)}')
    print(f'   MISSING from the site: {sum(len(m.split()) for m in missing)} words in {len(missing)} runs')
    for m in missing:
        print('     -', m[:160])
    print(f'   EXTRA on the site (not in the PDF): {sum(len(m.split()) for m in extra)} words in {len(extra)} runs')
    for m in extra:
        print('     +', m[:160])


if __name__ == '__main__':
    main()
