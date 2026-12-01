# Edition check: unmatched Central translations vs the site's current PDF (2026-11-30)

The 30 Central-Act translations the ledger left `unmatched` (21 source PDFs) were made from an older edition of
the Act's PDF than the one now on the site (India Code re-issued them in 2026). Each old/new pair was compared as
text (`pdftotext`, word and character diff, India Code watermark letters, page numbers and the usual abbreviations
— Notifn., Sch., s., cl. — normalised). Nothing was changed in the ledger or on the site.

**Result: 20 of 21 Acts have the same law text** (covering 29 of the 30 translations). The new PDFs only add a
cover page ("As on …", abbreviations, list of amending Acts) and the "Statement of Objects and Reasons" at the end,
and renumber the pages. **1 Act is different: The Insecticides Act, 1968** (its Schedule grew).

Two more points before staging any of them:
- Page numbers differ: the translation's page 1 is the new PDF's page 3 or so (the cover is new). Page links between
  the original and the translation (`page_maps/`) would be off by that many pages.
- 129 (Hindi, Domestic Violence Act) stays out anyway: that Act has an official Hindi PDF (owner rule).

| Act | Translations (ID:language) | Old → new pages | New PDF as on | Old text found in new | Verdict | Note |
|---|---|---|---|---|---|---|
| The Andhra Pradesh Legislative Council Act, 2005 | 238:hi, 717:bn | 3 → 6 | 27th September, 2026 | 99.7% | Same law text |  |
| The Central Laws (Extension to Jammu and Kashmir) Act, 1968 | 2915:bn | 6 → 9 | 30th August, 2026 | 99.2% | Same law text |  |
| The Civil Defence Act, 1968 | 3012:bn | 11 → 11 | 1st June, 2026 | 100.0% | Same law text | Same page count; only "notification" written as "Notifn." in two footnotes. |
| The Commissions for Protection of Child Rights Act, 2005 | 181:hi, 409:bn | 13 → 16 | 27th September, 2026 | 99.5% | Same law text | Index typos fixed ("Salary and allowances and" → "of", "CHILDRENS’S" → "CHILDREN’S"). |
| The Credit Information Companies (Regulation) Act, 2005. | 3121:bn | 20 → 24 | 27th September, 2026 | 99.6% | Same law text | Citation "(50 of 2019)" added after "International Financial Services Centres Authority Act, 2019". |
| The Delhi High Court Act, 1966 | 2950:bn | 6 → 9 | 30th August, 2026 | 99.0% | Same law text |  |
| The Enemy Property Act, 1968 | 3136:bn | 11 → 14 | 30th August, 2026 | 97.1% | Same law text | Footnotes moved between pages; "the Fifth Schedule" → "Sch. V", "section" → "s.". |
| The Government Securities Act, 2006 | 3025:bn | 12 → 15 | 27th September, 2026 | 99.8% | Same law text | Citation "(50 of 2019)" added (same IFSCA clause); "Reorganization" → "Reorganisation". |
| The Industrial Development Bank (Transfer of Undertaking and Repeal) Act, 2003 | 2954:bn | 7 → 10 | 15th September, 2026 | 99.8% | Same law text |  |
| The Insecticides Act, 1968 | 196:hi | 46 → 60 | 30th August, 2026 | 94.7% | **Different** | DIFFERENT: old PDF is from 2020 (46 pages); the current one (60 pages, as on 30 Aug 2026) has a much longer Schedule of insecticides (entries added by later notifications, e.g. S.O. 826(E) of 18-02-2021). The translation lacks those entries. |
| The Jammu and Kashmir Representation of the People (Supplementary) Act, 1968 | 252:hi | 2 → 5 | 30th August, 2026 | 99.6% | Same law text |  |
| The Legislative Assembly of Nagaland (Change in Representation) Act, 1968 | 2820:bn | 2 → 6 | 30th August, 2026 | 97.7% | Same law text |  |
| The National Commission for Minority Educational Institutions Act, 2004 | 186:hi | 10 → 14 | 27th September, 2026 | 99.4% | Same law text | Footnote (Ins. by Act 18 of 2006) moved; "cl." spelled out. |
| The National Institute of Fashion Technology Act, 2006 | 3047:bn | 13 → 15 | 27th September, 2026 | 99.7% | Same law text | Index typo fixed ("Fund by Institute" → "of"); "three months" → "three month’s"; quote marks in s. 2(k). No Statement of Objects and Reasons added. |
| The Parel Investments and Trading Private Limited and Domestic Gas Private Limited (Taking Over of Management) Repeal Act, 2005 | 2841:bn | 3 → 6 | 27th September, 2026 | 99.4% | Same law text |  |
| The Passports Act, 1967 | 2991:bn | 10 → 13 | 30th August, 2026 | 99.6% | Same law text | Index lines reordered (same entries). |
| The Post-Graduate Institute of Medical Education and Research, Chandigarh, Act 1966 | 2979:bn | 9 → 12 | 30th August, 2026 | 99.6% | Same law text |  |
| The Protection of Women from Domestic Violence Act, 2005 | 129:hi, 130:mr, 131:bn, 132:ta, 133:te, 134:gu, 135:kn, 136:ml | 12 → 15 | 27th September, 2026 | 99.8% | Same law text |  |
| The Railway Property (Unlawful Possession) Act, 1966 | 2824:bn | 4 → 7 | 30th August, 2026 | 99.6% | Same law text |  |
| The Repatriation of Prisoners Act, 2003 | 2840:bn | 5 → 8 | 27th September, 2026 | 99.8% | Same law text |  |
| The Weapons of Mass Destruction and their Delivery Systems (Prohibition of Unlawful Activities) Act, 2005 | 2987:bn | 9 → 12 | 27th September, 2026 | 99.8% | Same law text |  |

"Old text found in new" is the raw word match before normalising; after normalising, the law text of every "Same"
Act matched character for character, except the editorial fixes in the Note column.
