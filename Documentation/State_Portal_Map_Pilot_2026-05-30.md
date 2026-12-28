# State Legislative Portal Map Pilot (2026-05-30)

Purpose: provide a 50-state ingestion template, populate a 10-state pilot with live portal evidence, estimate expected reliability, and define human-review thresholds.

## Scope and method

- Focus: official legislative or state code portals suitable for HOA-related statute ingestion.
- Validation approach: live fetch/browser sampling of chapter and section pages.
- Classification dimensions: portal archetype, URL stability, direct section access, blockers, extraction confidence.

## 50-state portal map template

Status key:
- TODO: not yet profiled in this map.
- PROFILED: template row completed with production-ready access pattern.
- BLOCKED: official path exists but access is currently blocked/gated and needs fallback.

| State | Primary portal host | HOA statute family (anchor) | Portal archetype | Section URL pattern | Chapter URL pattern | Known blockers | Status | Confidence (0-100) |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Alabama | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Alaska | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Arizona | azleg.gov | Title 33 Chapter 16 (33-1801 to 33-1820) | Title index + section wrapper endpoint | /viewdocument/?docName=https://www.azleg.gov/ars/33/01801.htm | /arsDetail/?title=33 | None observed | PROFILED | 94 |
| Arkansas | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| California | leginfo.legislature.ca.gov | Corp/Civ HOA sections | Expandable tree + direct text pages | /faces/codes_displayText.xhtml?... | /faces/codes_displayexpandedbranch.xhtml?... | None observed in-browser | PROFILED | 88 |
| Colorado | TBD | CCIOA and related chapters | Third-party/gated dependency likely | TBD | TBD | Lexis redirection/gate observed previously | TODO | 0 |
| Connecticut | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Delaware | delcode.delaware.gov | Title 25, Chapter 81 | Hierarchical chapter/subchapter HTML | /title25/c081/scXX/index.html and section pages beneath | /title25/c081/index.html | None observed | PROFILED | 90 |
| Florida | leg.state.fl.us / laws.flrules.org | Chapter 720 HOA; Chapter 718 Condominium | Chapter index + section detail pages | /Statutes/index.cfm?App_mode=Display_Statute&URL=0700-0799/0720/Sections/0720.xxx.html | /Statutes/index.cfm?App_mode=Display_Statute&URL=0700-0799/0720/0720.html | None observed | PROFILED | 92 |
| Georgia | legis.ga.gov | Property Owners' Association Act (Title 44, Chapter 3) target not directly retrievable from sampled endpoint | State legislation portal with route-dependent code views | TBD pending verified code endpoint | /legislation/georgia-code (sampled) | "Legislation Not Found" on sampled official route; alternate official code path still needed | BLOCKED | 30 |
| Hawaii | capitol.hawaii.gov | HRS chapter and section pages | Static HTML index + per-section files | /hrscurrent/.../HRS_xxxx-xxxx.htm | /hrscurrent/.../HRS_xxxx-.htm | None observed | PROFILED | 92 |
| Idaho | legislature.idaho.gov | Title 55, Chapter 32 | Chapter index + section pages + chapter PDF | /statutesrules/idstat/title55/t55ch32/ + section links | same as section index | None observed | PROFILED | 90 |
| Illinois | ilga.gov | Condo Act verified (765 ILCS 605); CICAA (765 ILCS 160) path not yet confirmed in sampled output | Act/chapter listing + article pages | /Legislation/ILCS/Articles?ActID=...&ChapterID=62 | /Legislation/ILCS/Acts?ChapterID=62 | ILCS 160 act discovery not yet confirmed by fetch extraction output | TODO | 35 |
| Indiana | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Iowa | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Kansas | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Kentucky | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Louisiana | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Maine | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Maryland | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Massachusetts | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Michigan | legislature.mi.gov | MCL Chapter 559 | Chapter index + chapter download + section pages | /Laws/MCL?objectName=... (to section links) | /Laws/MCL?objectName=mcl-Chap559 | None observed | PROFILED | 89 |
| Minnesota | revisor.mn.gov | Chapter 515B | Full chapter page + section pages + PDF | /statutes/cite/{section} and /full | /statutes/cite/515B/full | None observed | PROFILED | 96 |
| Mississippi | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Missouri | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Montana | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Nebraska | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Nevada | leg.state.nv.us | NRS Chapter 116 | Chapter page with embedded full section text and TOC | /NRS/NRS-116.html (section anchors in-page) | /NRS/NRS-116.html | None observed | PROFILED | 95 |
| New Hampshire | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| New Jersey | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| New Mexico | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| New York | nysenate.gov (sampled) | HOA/Condo/PUD chapters | Section page model exists but blocked in sample | /legislation/laws/... | chapter hierarchy by law name | HTTP 403 observed from sampling endpoint | BLOCKED | 35 |
| North Carolina | ncleg.gov | Chapter 47F Planned Community Act | Chapter index + per-section HTML pages | /EnactedLegislation/Statutes/HTML/BySection/Chapter_47F/GS_47F-x-xxx.html | /EnactedLegislation/Statutes/HTML/ByChapter/Chapter_47F.html | None observed | PROFILED | 93 |
| North Dakota | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Ohio | codes.ohio.gov | Chapter 5312 | Chapter index with linked sections | /ohio-revised-code/section-5312.xx | /ohio-revised-code/chapter-5312 | None observed | PROFILED | 95 |
| Oklahoma | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Oregon | oregonlegislature.gov | ORS Chapter 94 (Planned Communities) | Chapter index with embedded section text and section IDs | /bills_laws/ors/ors094.html (section citations in-page) | /bills_laws/ors/ors094.html | None observed | PROFILED | 94 |
| Pennsylvania | palegis.us | Title 68 Subpart D | Consolidated statute page with in-page section text | /statutes/consolidated/view-statute?... | same endpoint with chapter params | None observed | PROFILED | 93 |
| Rhode Island | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| South Carolina | scstatehouse.gov | Title 27 Chapter 30 | Chapter HTML page with embedded section text | /code/tXXcYY.php and section anchors in body | same chapter endpoint | None observed | PROFILED | 92 |
| South Dakota | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Tennessee | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Texas | statutes.capitol.texas.gov | Property Code Chapter 202 and Chapter 209 | Chapter pages with stable section anchors and direct section pages | /Docs/PR/htm/PR.209.00X.htm | /Docs/PR/htm/PR.209.htm | None observed | PROFILED | 96 |
| Utah | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | 403 observed previously on sampled endpoint | TODO | 0 |
| Vermont | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Virginia | law.lis.virginia.gov | Property Owners' Association Act (Title 55.1, Chapter 18) | Chapter index + direct section pages | /vacode/title55.1/chapter18/section55.1-18xx/ | /vacode/title55.1/chapter18/ | None observed | PROFILED | 94 |
| Washington | app.leg.wa.gov | RCW 64.38 HOA; RCW 64.90 WUCIOA | Chapter and section pages with direct cite query | /rcw/default.aspx?cite=64.38.xxx | /rcw/default.aspx?cite=64.38 | None observed | PROFILED | 95 |
| West Virginia | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |
| Wisconsin | docs.legis.wisconsin.gov | Chapter 703 | Chapter index + per-section pages + PDF | /document/statutes/703.xx | /statutes/statutes/703 | None observed | PROFILED | 95 |
| Wyoming | TBD | HOA/POA chapter TBD | TBD | TBD | TBD | TBD | TODO | 0 |

## 10-state pilot results (this run)

### Summary

- States profiled: 10
- Fully usable patterns found: 10
- Hard block encountered in initial candidate set: New York sample endpoint returned HTTP 403 (replaced with Delaware to maintain pilot size).

### Detailed pilot table

| State | Portal type | Deep-link pattern for text | Content location quality | Notes |
| --- | --- | --- | --- | --- |
| California | Expandable tree + direct text pages | /faces/codes_displayText.xhtml?lawCode=... and /faces/codes_displayexpandedbranch.xhtml?... | High | Shared browser page confirms stable direct text endpoint pattern from tree links. |
| Ohio | Chapter index with linked sections | /ohio-revised-code/chapter-5312 and section pages under same host | High | Chapter page includes section list and stable internal linking. |
| Michigan | Chapter index + chapter download + section navigation | /Laws/MCL?objectName=mcl-Chap559 plus chapter index/download links | Medium-High | Chapter page is clean; section extraction depends on following index/document links. |
| Minnesota | Full chapter text page + section links | /statutes/cite/515B/full and /statutes/cite/{section} | Very High | Full chapter text, per-section URLs, and PDF endpoint all present. |
| Wisconsin | Chapter page with direct section links | /statutes/statutes/703 and /document/statutes/703.xx | Very High | Direct section links and chapter PDF feed are available. |
| Pennsylvania | Consolidated statute chapter view with section text embedded | /statutes/consolidated/view-statute?txtType=HTM&ttl=68&div=0&chapter=51 | Very High | Single endpoint returns chapter section list and full section text in-page. |
| South Carolina | Chapter endpoint with embedded section text | /code/t27c030.php | High | Chapter page includes section headers and body text inline. |
| Hawaii | Static chapter index linking to per-section files | /hrscurrent/.../HRS_0667-.htm and /HRS_0667-xxxx.htm | High | Predictable file naming from chapter index to section pages. |
| Idaho | Chapter listing with section entries + PDF | /statutesrules/idstat/title55/t55ch32/ | High | Chapter page includes section table and chapter PDF download. |
| Delaware | Title/chapter/subchapter hierarchy | /title25/c081/index.html then /sc0X/index.html | High | Clean hierarchy suitable for deterministic crawler adapters. |

## Continuation batch update (post-pilot)

### Batch summary

- Additional states sampled in continuation: 10
- Newly set to PROFILED: 8 (AZ, FL, NV, NC, OR, TX, VA, WA)
- Newly set to BLOCKED: 1 (GA)
- Still pending verification details: 1 (IL)

### Continuation details

| State | Result | What was confirmed | Remaining issue |
| --- | --- | --- | --- |
| Arizona | PROFILED | Official Title 33 index and direct section wrapper links for Chapter 16 | None |
| Florida | PROFILED | Official chapter and section pattern for Chapters 720 and 718 | None |
| Nevada | PROFILED | Full chapter endpoint with stable in-page section text (NRS 116) | None |
| North Carolina | PROFILED | By-chapter and by-section pattern for Chapter 47F | None |
| Oregon | PROFILED | ORS 94 chapter endpoint and in-page section text | None |
| Texas | PROFILED | Deterministic chapter and per-section URL pattern in Property Code | None |
| Virginia | PROFILED | Title/chapter/section direct path pattern for POA statute family | None |
| Washington | PROFILED | RCW cite query pattern for chapter and section endpoints | None |
| Georgia | BLOCKED | Official legislative host reachable | Sampled code route returned "Legislation Not Found"; alternate official code path still needed |
| Illinois | TODO | Official ILCS chapter listing and act-link structure confirmed | Common Interest Community Association Act route was not cleanly extractable in this fetch pass |

## Reliability estimate

Pilot-only estimate:

- Success rate for pilot states: 10/10 usable pathways = 100%.
- Conservative operational estimate after broader rollout: 80%-90% automated extraction success before human intervention.

Why conservative despite 100% pilot:

- Pilot excluded some known problematic jurisdictions (gated vendors, strict anti-bot protections, inconsistent legacy pages).
- Full 50-state run will include more portal heterogeneity and occasional temporary availability/access controls.

Working planning number:

- Expected straight-through automation: 85% of states.
- Expected human-review queue: 15% of states (temporary or persistent blockers, ambiguous extraction, legal text formatting anomalies).

## Human-review thresholds

Queue a state or page for human review when any of the following is true:

1. Access/availability threshold
- HTTP 403/401/429 persists across 2 attempts at least 10 minutes apart.
- Content rendered only through blocked scripts or gated third-party service without accessible official alternative.

2. Structure confidence threshold
- The extractor cannot identify both a chapter heading and at least one valid section heading/citation pattern on the page.
- Section boundaries cannot be determined with confidence (for example, duplicate section headers without stable anchors).

3. Completeness threshold
- Fewer than 80% of expected sections for a chapter are captured compared to portal index counts.
- Critical page elements (amendment notes, effective-date qualifiers) are repeatedly dropped.

4. Citation integrity threshold
- Parsed citation ID mismatches source citation text in more than 2% of sections in a chapter.
- Cross-reference links are systematically malformed in normalized output.

5. Change-detection threshold
- DOM/HTML structure drift causes parser failure for a state adapter in 2 consecutive refresh runs.

## Suggested next execution steps

1. Build adapter stubs for the 10 profiled states now (deterministic URL and extraction rules).
2. Expand profiling to the next 20 states, prioritizing known difficult hosts.
3. Add automated confidence scoring and route low-confidence chapters to review queue.
4. Run first full 50-state dry run and report: automation pass rate, review volume, and top failure modes.
