# Composition analysis

- Generated at: 2026-08-04T20:48:57+00:00
- Template: https://proaccess:8890/docs_factory/publications/authors/1/templates/Directors_Handbook//Directors Handbook.md
- Jurisdiction: us/ca
- Run: 2026-08-04T13-47-09-943-qomjcw

## What this report is

Context Entries are written to stand alone. When several land close together, they can repeat a rule or cite the same statute twice. This report measures that. Entries in flagged windows were harmonized so the passage reads as one continuous discussion.

## Entries placed

- Occurrences: 25
- Distinct topics: 25
- Repeated topics: 0

## Windows examined

- Windows: 7
- Flagged: 5

## Harmonization

- Enabled: yes
- AI Enhance enabled: yes
- Rewrite switch enabled: yes
- Dry run: no
- Flagged windows (pre → post): 5 → 5

Every flagged window is sent to the AI to be recomposed as one continuous passage. A window is flagged when neighbouring entries repeat wording, repeat a sentence, cite the same statute twice, or simply sit close together under the same heading.

- Windows sent for harmonization: 5
- Windows harmonized successfully: 4
- Windows left unchanged after a failed or skipped harmonization: 1
- Entries rewritten for harmonization: 6

### Windows left unchanged

- w6: Window spans multiple topic categories; skipped by configuration.

### What was harmonized

- w1 (flagged by repeated_citation, same_heading_proximity): Removed the duplicate §4935 executive-session list and citation from the member-participation entry and trimmed the restated secretary recordkeeping duty in the minutes entry, adding a brief transition there.
- w2 (flagged by same_heading_proximity): Trimmed the repeated "Under the Davis-Stirling Act" lead-in and restated open-meeting setup in the teleconference entry, and consolidated its two closing legal-advice caveats into one.
- w4 (flagged by same_heading_proximity): Trimmed Entry 2's restated assessment definition, owner covenant, and Davis-Stirling citation already given in Entry 1, and shortened the repeated Civil Code full citations to short form.
- w7 (flagged by repeated_citation): Trimmed the duplicated IDR/ADR distinction and repeated §§5925–5965 and §5965 annual-notice references so each appears once, at the point it is first relied upon.

### Rewritten entries

- Entry key: 6e3e62c33d02-1; Topic: open_meeting/member_participation; Occurrence: 5; Window: w1; Method: ai_harmonize_window
- Entry key: 97abc5ab081c-1; Topic: open_meeting/minutes_requirement; Occurrence: 6; Window: w1; Method: ai_harmonize_window
- Entry key: 6b4fbb946edc-1; Topic: open_meeting/virtual_meetings; Occurrence: 8; Window: w2; Method: ai_harmonize_window
- Entry key: 726631a43a55-1; Topic: assessments/regular_assessment_procedures; Occurrence: 12; Window: w4; Method: ai_harmonize_window
- Entry key: 6067ff2f228c-1; Topic: enforcement/idrs; Occurrence: 24; Window: w7; Method: ai_harmonize_window
- Entry key: d82f9e5589c8-1; Topic: enforcement/adrs; Occurrence: 25; Window: w7; Method: ai_harmonize_window

### Flagged windows

#### w1 — open_meeting/executive_session + open_meeting/member_participation + open_meeting/minutes_requirement

- Section: Getting started › Board meetings{keep_with_next=6} › Proper notice is required
- Occurrences: 4, 5, 6
- Block similarity: 0
- Sentence similarity: 0
- Triggered by: same_heading_proximity


#### w2 — open_meeting/notice_requirement + open_meeting/virtual_meetings

- Section: Getting started › Board meetings{keep_with_next=6} › Recording meetings
- Occurrences: 7, 8
- Block similarity: 0
- Sentence similarity: 0
- Triggered by: same_heading_proximity


#### w4 — assessments/general_and_notices + assessments/regular_assessment_procedures

- Section: Financial management and reserves{#financial_management} › Reading financial statements
- Occurrences: 11, 12
- Block similarity: 0.0116
- Sentence similarity: 0
- Triggered by: same_heading_proximity


#### w6 — fiduciary/business_judgment + election/quorum + election/candidate_eligibility

- Section: Our Annual Meeting and Elections › Preparation checklist for our Annual Meeting and Elections › Two months before the meeting
- Occurrences: 18, 19, 20
- Block similarity: 0.0014
- Sentence similarity: 0
- Triggered by: same_heading_proximity


#### w7 — enforcement/idrs + enforcement/adrs

- Section: Dispute resolution{#dispute_resolution} › After the dispute
- Occurrences: 24, 25
- Block similarity: 0.0099
- Sentence similarity: 0
- Repeated citations: §5310
- Triggered by: repeated_citation


## Settings that produced this report

Change one value in `docs_factory/config.php`, regenerate, and compare.

| Setting | Value |
|---|---|
| adjacency_char_gap | 1200 |
| window_max_entries | 4 |
| window_max_chars | 8000 |
| similarity_threshold | 0.12 |
| sentence_dup_threshold | 0.6 |
| flag_repeated_citations | true |
| flag_same_heading_proximity | true |
| same_heading_gap_chars | 600 |
| thresholds_version | thr-242fdca042 |

## How to tune

- Too many windows flagged: raise `similarity_threshold`, or lower `adjacency_char_gap`.
- Real redundancy missed: lower `similarity_threshold`, or raise `adjacency_char_gap`.
- Only exact repeats matter: raise `sentence_dup_threshold` toward 0.8.
- Citation repeats are noisy for this jurisdiction: set `flag_repeated_citations` to false.
- Awkward seams between entries are being missed: raise `same_heading_gap_chars`.
- Entries under one heading are being harmonized when they read fine apart: lower `same_heading_gap_chars`, or set `flag_same_heading_proximity` to false.
