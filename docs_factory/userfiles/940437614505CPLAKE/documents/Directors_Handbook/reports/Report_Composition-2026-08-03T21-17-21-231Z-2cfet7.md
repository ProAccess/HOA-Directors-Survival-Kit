# Composition analysis

- Generated at: 2026-08-03T21:17:43+00:00
- Template: https://proaccess:8890/docs_factory/publications/authors/1/templates/Directors_Handbook//Directors Handbook.md
- Jurisdiction: us/ca
- Run: 2026-08-03T21-17-21-231Z-2cfet7

## What this report is

Context Entries are written to stand alone. When several land close together, they can repeat a rule or cite the same statute twice. This report measures that. Nothing has been rewritten.

## Entries placed

- Occurrences: 25
- Distinct topics: 25
- Repeated topics: 0

## Windows examined

- Windows: 7
- Flagged: 2

### Flagged windows

#### w1 — open_meeting/executive_session + open_meeting/member_participation + open_meeting/minutes_requirement

- Section: Getting started › Board meetings{keep_with_next=6} › Proper notice is required
- Occurrences: 4, 5, 6
- Block similarity: 0
- Sentence similarity: 0
- Repeated citations: §4935
- Triggered by: repeated_citation


#### w7 — enforcement/idrs + enforcement/adrs

- Section: Dispute resolution{#dispute_resolution} › After the dispute
- Occurrences: 24, 25
- Block similarity: 0.0107
- Sentence similarity: 0
- Repeated citations: §§5900, §§5925
- Triggered by: repeated_citation


## Settings that produced this report

Change one value in `docs_factory/config.php`, regenerate, and compare.

| Setting | Value |
|---|---|
| adjacency_char_gap | 1200 |
| window_max_entries | 4 |
| window_max_chars | 8000 |
| similarity_threshold | 0.18 |
| sentence_dup_threshold | 0.6 |
| flag_repeated_citations | true |
| thresholds_version | thr-fb2270cf04 |

## How to tune

- Too many windows flagged: raise `similarity_threshold`, or lower `adjacency_char_gap`.
- Real redundancy missed: lower `similarity_threshold`, or raise `adjacency_char_gap`.
- Only exact repeats matter: raise `sentence_dup_threshold` toward 0.8.
- Citation repeats are noisy for this jurisdiction: set `flag_repeated_citations` to false.
