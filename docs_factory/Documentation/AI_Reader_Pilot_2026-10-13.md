# AI Reader Pilot — 2026-10-13

**Question.** Can a small AI model (Haiku 5.5) locate a cited section on a source page as well as the code's reader?
Should AI do some or all of the page reading that produced this month's reader bugs?

**Tool.** `php docs_factory/utilities/ai_reader_pilot.php [--sample=30] [--limit-usd=3] [--model=claude-haiku-5] [--out=file.json]`

**How it works**
- The model returns only short verbatim quotes of the section's first and last words.
- The code checks both quotes exist exactly in the page, then cuts the text itself. The model never writes statute text.
- If a quote is not on the page, the model gets one retry with that feedback.

**Total cost.** $0.67 for 39 pages, plus about $0.15 for earlier calibration runs.

## Results

| | Pages | Code reader right | AI reader right |
|---|---|---|---|
| Known bug pages (MI, VA ×2, GA, ME, SC, NV, TX, CO) | 9 | 6 *(overran on MI, SC, VA)* | 9 |
| Random sample of sources that screen "ok" today | 30 | 21 | 30 *(one after a locate fix in the pilot)* |

Each disagreement was judged by reading both excerpts. Where the two readings differed only in whether the history note was included, they were counted as agreeing (SD, RI, and NV 82.221).

**AI reliability**
- Every quote it gave was verbatim on the page: 37 of 37, after one retry (Maine).
- It correctly said the Virginia heading-list page holds no text.
- It correctly said a Nevada Real Estate Division *manual* only paraphrases NRS 116.31152, where the code had accepted it as the statute.
- It picked the version of Va. Code § 13.1-870 that is in force today.

**Cost and speed (Haiku 5.5, including its built-in reasoning)**
- Mean $0.017 per page; median $0.012.
- Pages over 100,000 characters average $0.035 (whole chapters and titles, sent as windows around the section's heading).
- About 4.5 seconds per page.

## Code-reader faults the pilot exposed

None of these were caught by tests or by screening, because the section *was* found. The excerpt was simply wrong. That matters, because excerpts are stored as evidence, compared for "changed section" alerts, judged for subjects, and used to ground drafting.

| Where | Fault |
|---|---|
| South Carolina chapter pages | The stop test does not recognise "SECTION 27-30-150." in capitals. The § 27-30-140 excerpt ran through §§ 150, 160, 170, 310 and 320, up to the 4,000-character cap. |
| Virginia dated versions | The page-check excerpt holds both versions of § 13.1-870 (the dated-version fix covered document reading only). |
| Michigan, Maine section pages | The excerpt runs into page navigation and footers. Maine's footer, "Data for this page extracted on *date*", changes on every extraction, a likely source of Maine's false "Cited text changed" alerts. |
| Minnesota, Alaska PDFs | The excerpt overruns into the following sections. |
| Wisconsin section pages | The excerpt starts at a subsection, sometimes the wrong one (§ 710.18(4) returned (6)), and misses the heading. |
| West Virginia section pages | The excerpt is the heading plus navigation ("Next §31E-10-1001… Loading Articles") but was accepted as containing the section. |
| Wyoming PDF | The excerpt is from a different place that mentions § 17-19-202. |
| Nevada manual | An educational paraphrase was accepted as the statute's text. |

## Conclusion

- AI reading was right on every page; the code reader was wrong on about a third.
- AI reading is cheap: about $14 to read every one of the 795 unique pages once with Haiku.
- It does not help with fetching or text extraction (Alabama's data service, PDF text order). The Reader Doctor remains for those.

**Recommended next step.** Make the AI the arbiter of excerpt boundaries (the start and end of the cited section) wherever an excerpt is stored, which is about $1–3 per screening pass:
1. The code reads first; it is free and fast.
2. The AI locates the section on pages whose excerpt is new or changed, and audits a sample of unchanged ones.
3. Its verified span becomes the stored excerpt. Each disagreement is logged as a test case for the code reader.

Fix the code-reader faults above as well, so the free first pass agrees more often.

## Implemented (2026-10-13)

The recommendation is built as `docs_factory/utilities/ai_excerpt.php`. See Technical Guide §12.35. `ai_reader_pilot.php` now measures that production reader, so rerunning it shows the effect of any change.
