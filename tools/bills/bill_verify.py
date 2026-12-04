"""Which words of a Bill PDF are not in its preview HTML (bill.json *_html fields + clauses), page by page.

  python3 -I bill_verify.py <pdf> <content dir> <slug>

Page and line numbers are ignored; each PDF line is checked word by word against the site text in order-free form
(a multiset of words), so a line is reported only when its words are not on the site.
"""
import collections
import glob
import html
import json
import re
import sys

sys.path.insert(0, __file__.rsplit('/', 1)[0])
import bill_extract as bx  # noqa: E402


def words(text: str) -> list[str]:
    return re.findall(r'[\w’\'.,;:()“”‘\-–—*…]+', text.lower())


def norm(w: str) -> str:
    return re.sub(r'[^\w]', '', w)


def main() -> None:
    pdf, content, slug = sys.argv[1:4]
    bill = json.load(open(f'{content}/bills/{slug}/bill.json', encoding='utf-8'))
    site = ' '.join(str(bill.get(k, '')) for k in bill if k.endswith('_html') or k in (
        'title', 'long_title', 'act_title', 'enacting_formula', 'moved_by', 'source', 'text_version'))
    for c in bill['clauses']:
        site += ' ' + c['heading'] + ' ' + c.get('chapter', '') + ' ' + c['number']
        site += ' ' + json.load(open(f"{content}/bills/{slug}/clauses/{c['slug']}.json", encoding='utf-8'))['body_html']
    site = html.unescape(re.sub(r'<[^>]+>', ' ', site))
    have = collections.Counter(n for n in map(norm, site.lower().split()) if n)
    pdf_words = collections.Counter()
    missing = []
    total = 0
    for line in bx.lines_of(pdf):
        if re.fullmatch(r'\d+', line['text']):
            continue
        ws = [n for n in map(norm, line['text'].lower().split()) if n]
        total += len(ws)
        gone = [w for w in ws if have[w] <= pdf_words[w]]
        for w in ws:
            pdf_words[w] += 1
        if gone and len(gone) >= max(1, len(ws) // 2):
            missing.append((line['page'], line['text']))
    lost = sum(max(0, n - have[w]) for w, n in pdf_words.items())
    print(f'{slug}: {total} words in the PDF, {lost} not on the site ({100 * lost / max(1, total):.1f}%)')
    pages = collections.Counter(p for p, _ in missing)
    print('  lines mostly missing, by page:', dict(sorted(pages.items())))
    for p, t in missing[:int(sys.argv[4]) if len(sys.argv) > 4 else 12]:
        print(f'   p{p}: {t[:100]}')


if __name__ == '__main__':
    main()
