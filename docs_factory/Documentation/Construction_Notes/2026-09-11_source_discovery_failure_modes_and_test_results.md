# Source Discovery & Qualification — Failure Modes, Tests, and Results

**Date:** 2026-09-11
**Status:** Working reference. Intended to be drawn from later for a permanent chapter/appendix.
**Scope:** The AI source-discovery pipeline that finds statutory authority for each
jurisdiction/topic pair, the verification that qualifies it, and the maintenance tooling
that keeps it honest over time.

---

## 1. Why this document exists

Finding the right statute for a topic in a jurisdiction turned out to involve at least four
independent problems that look identical from the outside ("no source found" / "a wrong source
was accepted"), but which have completely different causes and completely different remedies:

1. **The host can't be read at all** — infrastructure.
2. **The page is read but the section isn't on it** — verification.
3. **The section is real and displayed but doesn't govern the topic** — relevance.
4. **Several different statutes are all genuinely correct, for different associations** — schema.

Most of the effort so far has gone into (1) and (2), which are now largely solved and
measurable. Problem (3) is partially addressed and is the main open correctness risk.
Problem (4) was discovered on 2026-09-11 and is an architectural question, not a bug.

The single most important lesson so far:

> **Host reachability beat model capability by a wide margin.**
> Gating Colorado to a readable host moved it from 0/5 to 4/5 for about $0.30.
> The best available model upgrade moved the same jurisdiction from 0/5 to only 2/5,
> at roughly 14x the cost. **Check whether the host can be read before blaming the model.**

---

## 2. The pipeline in brief

```
topic + jurisdiction
   -> AI web search (model + search terms + domain gate)
   -> candidate citation + URL
   -> verifyCandidateContainsSection()   <-- "is the cited section actually displayed?"
   -> admitted into rules.json  (sources[])
   -> evidence/relevance pass maps source -> topics   (deterministic, no AI)
   -> synthesis generates Adaptive Topic text          (AI, the expensive stage)
```

Two things are worth internalising about this chain:

- **Verification proves *display*, not *relevance*.** It answers "is this section on this page?"
  It has never answered "does this section govern this topic?" Every relevance failure below
  flows from that gap.
- **Discovery writes to `rules.json` as a side effect.** `discoverSourceForTopic()` admits
  accepted sources directly. This matters enormously for testing (see §7).

---

## 3. Failure modes

### FM-1 — Official host cannot be verified *(infrastructure)*

The official state host returns HTTP 200 yet the cited section can never be confirmed.
**A plain reachability/status check cannot detect this** — the page loads fine.

Measured across 13 states with existing sources on 2026-09-11: **5 of 13 (38%) are affected.**

| Cause                                                | Example                                                                                                          | Symptom             |
| ---------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- | ------------------- |
| Portal/landing URL that never contained statute text | **us/co** `leg.colorado.gov` (40KB, no statute text)                                                     | `section_missing` |
| Page is correct but**rendered client-side**    | **us/tx** `statutes.capitol.texas.gov` (250KB, section absent from raw HTML)                             | `section_missing` |
| Host unreachable / refuses automated fetch           | **us/nc** `ncleg.gov`                                                                                    | `unreachable`     |
| Aggregators blocked                                  | Justia and FindLaw return**HTTP 403** to any automated fetch, browser UA included; `law.onecle.com` 404s | `unreachable`     |

**Remedy — the problem-jurisdiction gate.** Per-jurisdiction block in
`jurisdictions/<c>/<s>/rules.json`:

```json
"source_discovery": {
  "authority_preference": "secondary_only",
  "search_domains": ["colorado.public.law"],
  "reason": "...",
  "recorded_on": "YYYY-MM-DD"
}
```

Readers (both in `utilities/legal_maint.php`):

- `jurisdictionAuthorityPreference($jKey, $rules)` -> `official_first` | `secondary_only`
- `jurisdictionSearchDomains($jKey, $rules)` -> `search_domains`, else `official_domains`

`<state>.public.law` rescued **both** Colorado and Texas and should be the first thing tried
for any broken state.

> **Gotcha:** `try_source_search.php` keeps its **own** candidate loop. It must mirror any gate
> added to `discoverSourceForTopic()` or its traces silently disagree with production. This has
> already bitten once (the `secondary_only` filter).

### FM-2 — Stale/dead sources accumulate silently *(verification over time)*

A source verified months ago can stop displaying its section — site redesign, renumbering,
content moved. Nothing re-checked it, so dead weight accumulated invisibly and then fed the
relevance pass, producing a large backlog of low-quality matches.

Colorado held **19 sources; 10 were unusable.** All returned HTTP 200.

**Remedy — "Screen source pages"** (Sources tab, step 1). Re-runs
`verifyCandidateContainsSection()` over every existing source and records the verdict on the
source record (`link_status`, `link_status_detail`, `link_checked_at`, `link_content_hash`).
Failures can be bulk-selected and deleted. A failed screen also clears `last_verified` /
`last_verified_method`, because a relevance claim computed from a page that no longer shows
the section is not trustworthy.

Status vocabulary: `ok`, `section_missing`, `not_found`, `unreachable`, `blocked`,
`bill_not_statute`, `no_section_token`, `no_url`.

> **Do not replace this with a status/HEAD check.** Every dead Colorado source returned
> HTTP 200. A reachability check would have marked all ten green.

### FM-3 — Wrong-but-verifiable source admitted *(relevance)* — **largest open risk**

The section exists, is displayed, and passes verification, but does not govern the topic.

Observed examples:

| Topic                                                                 | Correct                                                | Wrongly admitted                                      | Why it passed                         |
| --------------------------------------------------------------------- | ------------------------------------------------------ | ----------------------------------------------------- | ------------------------------------- |
| `fiduciary/due_diligence` (CA)                                      | Corp Code**§ 7231** (director standard of care) | Civil Code**§ 4775** (common-area maintenance) | § 4775 is real and displayed         |
| `meetings/notice_requirement` (NV) — defined as *board* meetings | **§ 116.31083** (executive board)               | **§ 116.3108** (units' owners)                 | both are real meeting-notice statutes |
| `meetings/notice_requirement` (VA)                                  | **§ 55.1-1816**                                 | **§ 55.1-1815(G)**                             | adjacent section, plausible           |

In the 2026-09-10 runs the cheap model was the outlier in two of three disagreements, meaning
**its raw yield overstated its quality** (~7/15 admitted, but ~2 of those wrong).

**Partial remedy — deterministic relevance scorer** (`utilities/source_relevance.php`).
Scores the section-anchored excerpt against every topic's vocabulary (curated search terms +
topic description + labels), with IDF weighting so shared words like "meeting" don't dominate,
and reports which topic the text *actually* looks like.

Validation against labelled cases (2026-09-11):

| Case                      | Requested topic score | Rank         | Verdict                                                            |
| ------------------------- | --------------------- | ------------ | ------------------------------------------------------------------ |
| **BAD** § 4775     | **0.00**        | #28          | **caught decisively**                                        |
| GOOD § 7231              | 1.99                  | #3           | best match was sibling`fiduciary/standard_of_care` — defensible |
| GOOD § 116.31083         | 3.86                  | #1           | pass                                                               |
| **BAD** § 116.3108 | 3.08                  | **#1** | **missed**                                                   |
| GOOD § 5550              | 1.57                  | #3           | would false-flag under an argmax rule                              |
| GOOD § 4765              | 0.91                  | #15          | would false-flag badly                                             |

**Honest conclusion:** argmax-over-all-topics is the wrong rule — it false-flags good sources,
partly because a broad topic (`disclosures/general_disclosures`) acts as an attractor. What
survives is a narrow, high-precision rule: **flag only when the requested score is at or near
zero** (catches § 4775 with no false positives on the good set). Precise but low recall; it
cannot catch subtle cases.

Contributing cause worth noting: the curated `search_terms_reference` for
`meetings/notice_requirement` describes notice mechanics but never says "board", so it cannot
separate the board statute from the owners' statute. The discriminating words live in the
**topic description**, which is why the scorer must use both.

**Not yet tested:** a cheap AI relevance judge (topic definition + excerpt, no web search,
~$0.002/item) measured head-to-head against the deterministic scorer on a labelled set.

### FM-4 — Several statutes are all correct *(schema)* — **newly identified, unresolved**

Washington produced a genuine three-way split, all three verifiable:

| Topic                          | Opus 5                       | Sonnet 5                          | Haiku 4.5                             |
| ------------------------------ | ---------------------------- | --------------------------------- | ------------------------------------- |
| `fiduciary/standard_of_care` | **64.90.410** (WUCIOA) | **64.38.025** (old HOA Act) | **24.03A.495** (Nonprofit Corp) |
| `reserves/study_requirement` | **64.90.545** (WUCIOA) | **64.38.065** (old HOA Act) | 64.90.545 (WUCIOA)                    |

This is probably **not** a model error. Washington has overlapping regimes: WUCIOA (64.90)
governs newer communities, the Homeowners' Associations Act (64.38) older ones, and 24.03A the
corporate layer. **Both leading answers may be right for different associations.**

The data model assumes *one statute per topic per jurisdiction*. Reality appears to be *one
statute per topic per jurisdiction **per association type/vintage***. No relevance gate can fix
this, because there is no single correct answer to gate toward. Candidate directions: qualify
topics by association type, or allow a source record to carry an applicability condition.

Virginia (POAA vs Condominium Act) and Arizona have the same dual-regime shape and should be
expected to show it.

### FM-5 — Duplicate-merge false positives *(data integrity)*

Grouping "same source" by canonical URL alone is unsound where official sites don't support
section-specific deep links — Alabama's `alison.legislature.state.al.us` returns the same
generic landing URL for many different citations. us/al once showed 7 unrelated statutes as one
mergeable group; merging would have silently collapsed distinct authorities.

**Remedy:** `sourceCitationSignature()` — grouping key is now
`location:<url>|<citation_signature>`, so the same URL only merges when the primary section
token also matches.

> Alabama *does* accept `?section=<num>` deep links, but it's a client-rendered SPA returning
> HTTP 200 for **any** section value, real or fake — so reachability still can't validate
> correctness there. Handled via the centralized `sourceDiscoveryUrlSpecializers()` registry;
> do not scatter jurisdiction URL quirks elsewhere.

### FM-6 — Over-lenient fuzzy relevance threshold *(fixed 2026-09-09)*

Sources without explicit `topic_keys` fell back to bag-of-words overlap gated at
`$matchScore > 0` — a single incidental shared word ("board", "notice") marked a source
relevant, flooding the review queue. Raised to `>= 3` and made configurable via
`$legal_check_cache_policy['evidence_fuzzy_relevance_min_score']`. A companion bug meant stale
evidence records were never recomputed, so the fix initially didn't apply to existing data.

### FM-7 — Silent field-stripping on read *(recurring trap)*

`loadRulesJsonFromBase()` rebuilds every source object from an explicit **field whitelist**.
Any new field written onto a source record is silently dropped on every read, even though it
saves correctly to disk. Symptom: the value looks right immediately after the write (client
still holds the action response) but reverts on the next reload.

This has now happened **twice** — once for discovery/admission fields, once for the
`link_*` screening fields.

> **Rule:** when adding any new field to a source record, add it to **both** branches of
> `loadRulesJsonFromBase()`'s `array_map` (object case *and* non-array fallback) in the same change.

---

## 4. Jurisdiction status map

Measured 2026-09-11 by screening existing sources (free, no AI).

| Jurisdiction    | Host health                         | Notes                                                          |
| --------------- | ----------------------------------- | -------------------------------------------------------------- |
| us/al           | healthy 14/14                       | Sparse HOA law; genuinely hard topics. No deep links (FM-5).   |
| us/az           | healthy 19/19                       | Dual regime                                                    |
| us/ca           | healthy                             | **Hand-optimized** — not representative for testing     |
| us/fl           | healthy 32/32                       | Old-code sources all still valid                               |
| us/nv           | healthy                             |                                                                |
| us/or           | healthy 25/25                       |                                                                |
| us/va           | healthy 17/17                       | Dual regime (POAA vs Condo Act)                                |
| us/wa           | healthy 17/17                       | **Three overlapping acts — FM-4**                       |
| **us/co** | **BROKEN** — portal page     | Gated ->`colorado.public.law`. 0/5 -> 4/5.                   |
| **us/tx** | **BROKEN** — client-rendered | Gated ->`texas.public.law`. Was 0/14.                        |
| **us/ut** | **BROKEN** 0/20               | `le.utah.gov`, `section_missing`. **Not yet gated.** |
| **us/ak** | **BROKEN** 0/2                | `akleg.gov`, `section_missing`. **Not yet gated.**   |
| **us/nc** | **BROKEN** 0/9                | `ncleg.gov`, `unreachable`. **Not yet gated.**       |

**Open action:** UT, AK and NC still need the `public.law` treatment.

---

## 5. Test results

### 5.1 Model comparison — 2026-09-11 (current, trustworthy)

4 states (WA, VA, AZ, AL) x 5 topics x 3 models = 60 items, 16.6 min, isolated baseline.
All three models confirmed answering as themselves.

| Model     | Admitted        | Cost            | Per item |
| --------- | --------------- | --------------- | -------- |
| Opus 5    | **15/20** | $11.97          | $0.599   |
| Sonnet 5  | **15/20** | **$3.31** | $0.166   |
| Haiku 4.5 | 12/20           | $1.30           | $0.065   |

Per state (admitted/5):

| Model     | WA | VA | AZ | AL |
| --------- | -- | -- | -- | -- |
| Opus 5    | 5  | 5  | 4  | 1  |
| Sonnet 5  | 4  | 5  | 4  | 2  |
| Haiku 4.5 | 4  | 4  | 3  | 1  |

Overlap:

- admitted by all three: **11/20**
- admitted by at least one (**union ceiling**): **17/20**
- admitted by none (structurally hard): **3/20**
- **only Opus: 2** — the true marginal value of the expensive model
- **only Sonnet: 1**

**Cascade economics** (derived from the same run):

| Strategy                                | Yield           | Cost            |
| --------------------------------------- | --------------- | --------------- |
| Opus 5 alone                            | 15/20           | $11.97          |
| Sonnet 5 alone                          | 15/20           | $3.31           |
| **Sonnet 5 -> Opus 5 on failure** | **17/20** | **$6.31** |

The cascade beats Opus alone on **both** yield and cost by reaching the union ceiling.

> **Caveat: n=1 per cell.** The 15-15 tie is exactly the case where sampling noise could flip
> the order. The cascade figure is derived arithmetic, not a measured run.

### 5.2 Earlier model comparison — 2026-09-10 (superseded)

NV/CA/CO x 5 topics. Recorded as "Opus 5 / Sonnet 5" but the IDs silently fell back a
generation — it actually measured **Opus 4.7 / Sonnet 4.6 / Haiku 4.5**. Results: 11 / 10 / 7
of 15. Marginal value of the top model was **1 item**. All four of its failures were Colorado,
i.e. host failures, not model failures.

> **Lesson:** stamp the model that *answered*, not the one requested. The run reported a model
> that never ran.

### 5.3 Curated search terms

Curated per-topic reference terms did **not** raise yield (Haiku 4/6 -> 4/6; Opus 5/6 -> 4/6)
but **did fix precision** — e.g. NRS 116.31083 vs the truncated 116.3108, reproducible 3/3.
Correctness improved even though the headline count didn't.

### 5.4 Stability

Repeat runs of the same model/jurisdiction/topic set produced stable admitted counts
(Haiku 4/6 three times), so **counts are meaningful**, but **authority-tier assignment is
noisy** — official/secondary flips between runs. Do not build metrics on tier.

---

## 6. Cross-model agreement as a quality signal

Yield alone is not correctness. Comparing what models return for the *same* item:

- 2026-09-10: 3 genuine disagreements out of 10 comparable items; cheap model was the outlier
  in 2, both demonstrably wrong.
- 2026-09-11: 5 of 14 multi-model admissions disagreed; **errors clustered precisely where
  models diverged.**

This suggests agreement is usable as a free confidence signal: converging models mean high
confidence; diverging models flag exactly the records a human should review. Two cheap models
(Sonnet + Haiku ~ $0.23/item) cost less than Opus alone ($0.60) and produce a confidence signal
a single model cannot.

**Caveat (FM-4):** in multi-regime states, disagreement may mean *both are right for different
associations*, not that one is wrong.

---

## 7. Testing methodology — hard-won requirements

1. **Discovery mutates `rules.json`.** `discoverSourceForTopic()` admits sources as a side
   effect. A naive A/B run lets the first model's admissions contaminate the corpus the second
   model sees. `compare_discovery_models.php` snapshots every target `rules.json`, restores it
   **before each model leg**, and restores again at the end via
   `register_shutdown_function()` so an aborted run still leaves data clean.
   *Verify isolation by asserting source counts return to baseline.*
2. **Never test on an optimized jurisdiction.** us/ca has been hand-tuned; its near-perfect
   scores measure that tuning, not the model, and won't generalise.
3. **Avoid ceiling effects.** If the top model scores 100%, the test can only detect
   regressions. Include hard jurisdictions (us/al) and multi-regime ones (us/wa, us/va).
4. **Exclude gated jurisdictions from model comparisons.** `secondary_only` restricts search to
   one domain, compressing the differences being measured. Keep them as a regression track.
5. **Confirm which model actually answered.** Requested != answered (see §5.2).
6. **Call the production function, not a copy.** A parallel implementation drifts
   (see FM-1 gotcha).

---

## 8. Open questions / next steps

| Priority | Item                                                                                                                                                                                                         |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| High     | **FM-4 schema question** — should topics be qualified by association type/vintage? Needs governance judgment, not analysis.                                                                           |
| High     | **Relevance gate head-to-head** — deterministic scorer vs cheap AI judge (Haiku and/or Sonnet) on a proper labelled set. Requires labelled data (model agreement + human adjudication of exceptions). |
| Medium   | **Gate UT, AK, NC** to `public.law` and re-verify.                                                                                                                                                   |
| Medium   | **Implement and measure the Sonnet -> Opus cascade** directly rather than by arithmetic.                                                                                                               |
| Medium   | **Repeat runs** to firm up the Opus/Sonnet tie (n=1 today).                                                                                                                                            |
| Low      | Pre-flight all 50 states' hosts before any full sweep — free, and ~38% are expected to need gating.                                                                                                         |

---

## 9. Reference — key code locations

| Concern                                     | Location                                                                     |
| ------------------------------------------- | ---------------------------------------------------------------------------- |
| Discovery entry point                       | `discoverSourceForTopic()` — `utilities/legal_maint.php`                |
| Verification                                | `verifyCandidateContainsSection()` — same file                            |
| Section-anchored excerpt                    | `fetchSourceExcerptForRecommendation()`, `extractSectionExcerptsByDom()` |
| Problem-jurisdiction gate                   | `jurisdictionAuthorityPreference()`, `jurisdictionSearchDomains()`       |
| Source field whitelist**(FM-7 trap)** | `loadRulesJsonFromBase()`                                                  |
| Duplicate grouping                          | `sourceDuplicateGroupKey()`, `sourceCitationSignature()`                 |
| Jurisdiction URL quirks                     | `sourceDiscoveryUrlSpecializers()`                                         |
| Relevance scorer (prototype)                | `utilities/source_relevance.php`                                           |
| Model comparison harness                    | `utilities/compare_discovery_models.php`                                   |
| Discovery trace tool                        | `utilities/try_source_search.php`                                          |
| Screening + bulk delete UI                  | `pages/admin_legal_packages.php` (Sources tab)                             |
| Screening backend action                    | `checkSourceLinks` — `utilities/legal_maint.php`                        |
