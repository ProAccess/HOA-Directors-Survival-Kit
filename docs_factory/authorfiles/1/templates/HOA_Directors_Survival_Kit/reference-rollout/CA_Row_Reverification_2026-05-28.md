<!-- GENERATED FILE - DO NOT EDIT HERE.
     Canonical source: docs_factory/Documentation/administrator_guide/reference-rollout/CA_Row_Reverification_2026-05-28.md
     Regenerate: php docs_factory/utilities/sync_guides_to_templates.php -->

# California Row Reverification (2026-05-28)

## Objective
Reverify existing California source-register seed rows using updated preferred California access paths:
- Davis-Stirling Act anchor:
  - https://leginfo.legislature.ca.gov/faces/codes_displayexpandedbranch.xhtml?tocCode=CIV&division=4.&title=&part=5.&chapter=&article=
- Nonprofit Mutual Benefit Corporations anchor:
  - https://leginfo.legislature.ca.gov/faces/codes_displayexpandedbranch.xhtml?tocCode=CORP&division=2.&title=1.&part=3.&chapter=&article=

## Verification Results
1. Anchor-level verification:
- CIV Davis-Stirling expanded-branch path resolves and exposes chapter/article navigation relevant to HOA topics.
- CORP Part 3 expanded-branch path resolves and exposes nonprofit mutual-benefit chapter/article navigation.

2. Row-level section-page verification:
- All California Civil Code sections currently cited in source_register_seed_ca.csv resolve to official section pages.
- Verified section IDs: 4360, 4920, 4935, 4950, 5105, 5110, 5300, 5310, 5550, 5600, 5605, 5855, 5910, 5965.

3. Text extraction status:
- Confirmed extraction-ready and substantively captured: 5600, 5605, 5855.
- Remaining cited sections are still official-page placeholders until reliable text extraction is completed.

4. Davis-Stirling article-range accessibility verification:
- Verified that remaining placeholder sections are directly reachable through article links/ranges from the Davis-Stirling expanded-branch path.
- Mapping results:
  - 4950 -> ARTICLE 2. Board Meeting (4900-4955)
  - 4935 -> ARTICLE 2. Board Meeting (4900-4955)
  - 5300 -> ARTICLE 7. Annual Reports (5300-5320)
  - 5310 -> ARTICLE 7. Annual Reports (5300-5320)
  - 5550 -> ARTICLE 3. Reserve Planning (5550-5580)
  - 4360 -> ARTICLE 5. Operating Rules (4340-4370)
  - 5105 -> ARTICLE 4. Member Election (5100-5145)
  - 5110 -> ARTICLE 4. Member Election (5100-5145)
  - 5910 -> ARTICLE 2. Internal Dispute Resolution (5900-5920)
  - 5965 -> ARTICLE 3. Alternative Dispute Resolution Prerequisite to Civil Action (5925-5965)

Note: candidate_eligibility currently references Section 5105 and shares the same ARTICLE 4 navigation range.

## Interpretation
- Citation integrity for current California seed rows is good (all cited section pages resolve).
- Extraction completeness is still partial; do not auto-promote placeholder rows to active/high without text capture.

## Recommended Immediate Next Step
- Keep current statuses in source_register_seed_ca.csv.
- Continue California extraction workflow by converting placeholder rows one-by-one to active/high only after substantive text capture from official pages.
