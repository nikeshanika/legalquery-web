#!/bin/bash
# Stopgap until the scraper's export-web writes content/bills/ (owner, 2026-12-04): extract the three Bills from
# their PDFs into $C/bills/, rebuild index.json and search.json, then count PDF words not in the output.
#   tools/bills/run_all.sh [content dir]   (default: ../legalquery-web/content; PDFs in $BILLS_PDF_DIR)
# Check the pages afterwards: python3 -I tools/bills/bill_validate.py <pdf> <site url> <slug>
set -e
T="$(cd "$(dirname "$0")" && pwd)"
D="${BILLS_PDF_DIR:-$HOME/Downloads/3 New Acts}"
C="${1:-$T/../../../legalquery-web/content}"
common='"year":"2026","house":"Lok Sabha","status":"PREVIEW – status to be confirmed","status_date":"","stages":[{"label":"Introduced in Lok Sabha","date":""}],"text_version":"As introduced in Lok Sabha","last_checked_at":"2026-12-04T00:00:00Z"'
run() {
  python3 -I "$T/bill_extract.py" "$D/$1" "$C" "$2" "$3"
}
run "The Constitution (132 Amendment) Act 2026.pdf" constitution-one-hundred-and-thirty-second-amendment-bill-2026 \
  "{\"title\":\"The Constitution (One Hundred and Thirty-second Amendment) Bill, 2026\",\"act_title\":\"The Constitution (One Hundred and Thirty-second Amendment) Act, 2026\",\"long_title\":\"further to amend the Constitution of India.\",\"bill_number\":\"158\",\"ministry\":\"Ministry of Law and Justice\",\"source\":\"Lok Sabha, Bill No. 158 of 2026\",$common}"
run "The Delimitation (Second) Act 2026.pdf" delimitation-second-bill-2026 \
  "{\"title\":\"The Delimitation (Second) Bill, 2026\",\"act_title\":\"The Delimitation (Second) Act, 2026\",\"long_title\":\"to give effect to the reservation of seats for women in the House of the People and Legislative Assemblies of the States and Union territories and to provide for the readjustment of the allocation of seats in the House of the People to the States and Union territories, the total number of seats in the Legislative Assembly of each State and Union territory and the division of each State and each Union territory having a Legislative Assembly into territorial constituencies for elections to the House of the People and Legislative Assemblies of the States and Union territories and for matters connected therewith.\",\"bill_number\":\"159\",\"ministry\":\"Ministry of Law and Justice\",\"source\":\"Lok Sabha, Bill No. 159 of 2026\",$common}"
run "The Union Territories Laws (Amendment) Second Act 2026.pdf" union-territories-laws-amendment-second-bill-2026 \
  "{\"title\":\"The Union Territories Laws (Amendment) Second Bill, 2026\",\"act_title\":\"The Union Territories Laws (Amendment) Second Act, 2026\",\"long_title\":\"further to amend the Government of Union Territories Act, 1963, the Government of National Capital Territory of Delhi Act, 1991 and the Jammu and Kashmir Reorganisation Act, 2019.\",\"bill_number\":\"160\",\"ministry\":\"Ministry of Home Affairs\",\"source\":\"Lok Sabha, Bill No. 160 of 2026\",$common}"
python3 -I - "$C" <<'EOF'
import json, sys
C = sys.argv[1]; rows = []; search = []
for s in ['union-territories-laws-amendment-second-bill-2026', 'delimitation-second-bill-2026', 'constitution-one-hundred-and-thirty-second-amendment-bill-2026']:
    b = json.load(open(f'{C}/bills/{s}/bill.json'))
    rows.append({k: b[k] for k in ['slug', 'title', 'bill_number', 'year', 'status', 'status_date', 'ministry', 'act']} | {'clauses': len(b['clauses']), 'annexure': b.get('annexure_html', '') != ''})
    search += [[s, c['slug'], 'Clause ' + c['number'], c['heading']] for c in b['clauses']]
json.dump({'format': 1, 'bills': rows}, open(f'{C}/bills/index.json', 'w'), ensure_ascii=False)
json.dump(search, open(f'{C}/bills/search.json', 'w'), ensure_ascii=False)
EOF
python3 -I "$T/bill_verify.py" "$D/The Constitution (132 Amendment) Act 2026.pdf" "$C" constitution-one-hundred-and-thirty-second-amendment-bill-2026 ${N:-8}
python3 -I "$T/bill_verify.py" "$D/The Delimitation (Second) Act 2026.pdf" "$C" delimitation-second-bill-2026 ${N:-8}
python3 -I "$T/bill_verify.py" "$D/The Union Territories Laws (Amendment) Second Act 2026.pdf" "$C" union-territories-laws-amendment-second-bill-2026 ${N:-8}
