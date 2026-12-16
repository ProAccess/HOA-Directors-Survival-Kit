# Tests

```bash
composer test                                   # or: npm test
php docs_factory/tests/run_tests.php            # same thing
php docs_factory/tests/run_tests.php recheck    # only files matching "recheck"
```

The runner covers `docs_factory/tests/*_test.php` **and** the older
`docs_factory/utilities/test_*.php`, so one command runs everything.

Exit code is 0 only if every file passed. Each test runs in its own process, so a
fatal error fails that file instead of ending the run.

These do **not** run during normal operation, and should not — they make network
calls and write scratch data, neither of which belongs in a user's request. Run
them before committing, and whenever a source fetcher, a finding rule, or the
integrity report changes.

## Why these exist

Every test here was written after a real defect, and most of those defects shared
one shape: **a check that confirmed something easy and reported it as something
hard.** A year matched as a section number. A page heading accepted as statutory
text. A count of findings labelled a count of sources. A deferred problem
rendered as a clean bill of health. Each looked like a green light.

So the assertions are worded as claims about behaviour rather than about code —
`an UNREACHABLE site is never settled`, not `test_settle_returns_false`. If one
starts failing, read the sentence: it says what the system is supposed to promise.

## Running them: examples

Run these from the repository root. Where `php` is not on your path (MAMP), use the full binary, for example
`/Applications/MAMP/bin/php/php8.4.17/bin/php`.

**Everything, once, before committing.** One line per file, then a total; the exit code is 0 only if all passed.

```bash
php docs_factory/tests/run_tests.php
```

**Only the files whose names contain a word.** After changing how official links are built, run the three tests that
mention "official":

```bash
php docs_factory/tests/run_tests.php official
```

```
official_upgrade_test         ok   (17 passed, 0 failed)
official_url_builder_test     ok   (25 passed, 0 failed)
official_url_inference_test   ok   (14 passed, 0 failed)

3 file(s): 56 assertion(s) passed, 0 failed
```

A word that matches no file prints `No test matches "..."` instead of running anything.

**One file directly, to see every claim it checks.** The runner shows only counts; running the file shows each
assertion in words:

```bash
php docs_factory/tests/official_upgrade_test.php
```

```
A: only admitted sources on a secondary site with a section are candidates
  PASS  secondary sources are candidates
  PASS  one already on an official page is not
  PASS  a rejected source is not
```

**Reading a failure.** A failing line states the claim, then what was actually found after the arrow. Read the claim
first, because it says what the system is supposed to promise. This one is shortened from a real failure on
2026-10-02, when a run of adjacent sections swallowed a section it should have stopped before:

```
  FAIL  a run of nine is one unit  -> ["14-3-851","14-3-852", ... ,"14-3-859","14-3-861"]
```

**After touching one area.** Run the file for that area directly or by word, then the whole suite once before you
commit. Useful words: `document_ingest` (reading a whole act), `citation` (how citations are read), `section`
(anchoring and section checks), `settle` and `recheck` (automatic rejection and not paying twice).

## What each file protects
**`settle_test.php`** — automatic rejection and restoration.
Only a page that was *read* and lacks its section may condemn a source; an
unreachable or unreadable page never does, because a network blip is not evidence
about the law. Every subject must be searched out first, and a page that starts
working again brings its source back by itself.

**`recheck_test.php`** — not paying twice for the same answer.
A settled answer inside its recheck window is not re-bought, with one deliberate
exception: an act that subject has never been searched in is a genuinely new
place to look. An incomplete run is retried — a failure that never finished
proves nothing. Also guards the reject → looks-uncovered → re-admit → reject loop.

**`coverage_gap_test.php`** — telling "nothing found" apart from "not started".
An act nobody has searched yet is work not started, not a defect, and is reported
as information rather than a problem. Once searched and settled, no further search
is offered for it.

**`ai_account_failure_test.php`** — an AI account that stops working.
Running out of credit, hitting a spend limit or losing the API key is recorded and
explained in plain words, and cleared by the next call that works; a rate limit or
network blip is not treated as an account problem. While the AI cannot be asked,
nothing is recorded as done: a split whose AI checks could not run leaves its source
unchecked, and a search that never ran neither settles its subject nor erases an
earlier real answer. Otherwise an outage would quietly mark unfinished work as finished.

**`integrity_report_test.php`** — honest counts in the report.
Findings are raised per subject, so a source covering three subjects raises three;
reporting that as three sources overstated the work. A law change is its own
category, not a defect: it must not inflate the review tally, must not make a
state unhealthy, and must not be described as though the stored record is broken.

**`contents_page_test.php`** — whether a stored link actually reaches the section.
Judged by what a *person clicking it* gets, not what a server returns. A URL
fragment counts, because a site's own script can resolve it — `akleg.gov`'s
`statutes.js` turns `statutes.asp#34.08.590` into that section, while the bare
URL leaves a reader on an empty shell. Reasoning about this server-side looks
correct and condemns the working link along with the useless one.

**`heading_only_test.php`** — that a verified page actually contains law.
The containment check proves the cited section number appears; it does not prove
the statute is there. Alaska's cross-reference endpoint served a heading, a
history note and a disclaimer — 595 bytes, no law — and fourteen sources verified
against it. Pins the measured threshold (the bad response leaves 4 words of
substance, the shortest real statute 23) and the rule that the boilerplate
patterns stay case-sensitive: matching "notice" loosely deleted the operative
text of five sound sources.

**`citation_list_test.php`** — that the text on a verified page is law, not a
reference to it. The heading-only rule proves a page carries *some* text; a
footnote block is long and wordy, so it clears that bar. Arkansas's proof was a
2009 guide's endnotes — forty citations in a row — standing as authority for
three fiduciary subjects. Pins both measured signals and the rule that **both**
are required: citation density alone flags a short statute that points elsewhere,
and prose share alone flags a densely cross-referencing quorum section.

**`official_url_builder_test.php`** — that the official publisher's URL can be
built from the citation alone. Ranking candidates official-first only works on
pages a search returned; 13 sources sat on `public.law` mirrors whose official
equivalents verified first try. Pins the three publisher patterns and, more
importantly, that a builder **refuses rather than guesses** — an unmapped
California code is not built as `CIV`, and a jurisdiction with no entry builds
nothing.

**`official_url_inference_test.php`** — that a jurisdiction's URL pattern can be
recovered from its own stored links. A state gathers official links before it
picks up a stray mirror, so the pattern is usually already on file. Pins the
three known templates the learner must still recover, and the three details that
make that possible: `{code}` (without it a Corporations Code cite rebuilds as
`CIV` and resolves to a real but wrong section), `{head_padded}` (Colorado files
title 7 as `07`), and the two-character minimum that stops a stray digit being
substituted. Also pins that it refuses rather than invents when a citation lacks
a piece the template needs.

**`source_field_whitelist_test.php`** — that a saved field can be read back.
`loadRulesJsonFromBase()` rebuilds each source from a fixed list; anything written
but not on it is discarded on the next read and deleted on the next save, while
the write reports success. This has happened at least six times, most recently to
the `consolidated_*` merge history on 8 live records. One check round-trips every
field; the other scans the maintenance code for field assignments and fails if any
is missing from the list — that second one is what catches a *new* field, since a
round trip only tests fields someone remembered to add to the fixture.

**`admission_screening_test.php`** — that a newly admitted source counts as screened.
Admission runs the same containment test as page screening, so its pass is recorded
as one. Without it, sources created by a split or repair after the screening step
read "never screened" and kept a state's Health column off green (us/al, 2026-09-27).
It also checks outage tolerance: silence never overturns a source whose page last proved
out within `unanswered_grace_days` (90 by default); after that, three unanswered
screenings in a row are also needed. A page that answers and shows the section gone is
still reported at once (akleg.gov stalled on most requests on 2026-09-27 and every
verified Alaska source was reported unusable).

**`document_ingest_test.php`** — reading a whole act without paying twice or filing it wrongly.
A section judged once is not judged again: not on a second read, not when only a subject is added, and not when a
mirror carries the same section. A section whose text changed starts over. Only a confirmed pairing counts. A
document's designation comes from the act it names or the sections it carries, never from what other sources say
about it (Illinois's condominium page was filed under the wrong act; Maine's Title 33 under 13-B). Anchors, letter
case, archives and older editions of one page are one candidate. Adjacent confirmed sections are one range source,
never one that names a section the document lacks.

**`citation_profile_test.php`** — a state's citation habits are data.
Heading prefixes (`IC`, `NRS`) come from the state's profile and reproduce what the hardcoded list did; Illinois's
`765 ILCS 160/` is read as an act and a section, not as sections; an act can match by identity; a profile whose
pattern does not compile is dropped, not fatal.

**`official_upgrade_test.php`** — when to look for an official page again.
Only admitted sources on a secondary site are candidates; a free check repeats only when the state's pattern
changes; a paid search is owed once, then yearly; searches are spread across chapters so their proofs can teach the
pattern.

**`rules_storage_test.php`** and **`ai_json_test.php`** — the two shared writers.
A state's rules are written only under their lock and atomically, and fields the reader does not know survive; an AI
reply is read by joining its text blocks first (a web-search citation block can split a JSON string), with one
tool-free rewrite as the only retry.

**`act_match_rules_test.php`** — a state's act rules match its own citations.
Indiana's two acts each match the sections that belong to them and not each other's (`32-25-` against `32-25.5-`),
and the states corrected on 2026-10-01 match their real citations (Illinois's `765 ILCS 160/1-35` is one section, not
three). Reads the live registry for the states it names; the estate-wide audit is `audit_act_matching.php`, which
reports other states' mismatches without failing the suite.

**`act_rule_repair_test.php`** — a wrong rule repairs itself, but only when it can prove the repair.
A rule is derived from both ends of the act's own span, replaced only if the new one matches everything the old one
missed and takes no stored citation from another act, and an act recorded twice becomes one. Replays the faults fixed
by hand on 2026-10-01 against copies of the entries.

**`regime_range_test.php`** — citation ranges and act identity.
`47-200 to 47-295` is a range inside one chapter, not the number 47; a flat range such as `317A.001 to 317A.909` is
not 1 to 317; differently decorated names of one act are one act.

**`regime_evidence_search_test.php`** — an act with no evidence gets a next step.
The targeted search may propose anything; what is kept is decided by rules, with page checks injected so nothing is
fetched.

**`source_split_test.php`** — a citation bundling several acts becomes one source per act.
Each piece is judged on its own text, no subject is forced onto a section that does not address it, and a
single-section citation is never split. Page reads and AI verdicts are stubbed.

**`section_anchor_test.php`** — where a section starts and where the next one begins.
Anchoring a section's start is deliberately looser than deciding the next one has begun: loosening both truncated
three Alaska sources to nothing (241 of 260 sources ok), loosening only the start fixed South Carolina's capitalised
`SECTION 27-30-110.` and kept the baseline (244).

**`toc_section_links_test.php`** — a link to a section is taken from a contents list only when it is that section's.
Entries on the same host that name the section are found; an external link or one with an unrelated label is not.

**`contents_listing_test.php`** — a table of contents is not law.
A chapter's contents list names every section, so the cited one is "on the page" without its text. The measured
thresholds come from a real listing and from the 128 sound passages on file, where no passage carries more than five
headings.

**`repealed_section_test.php`** — a section its own heading calls repealed is not the law.
Virginia's resale provisions were still being cited from repealed sections on 2026-09-26.

**`nonexistent_section_test.php`** — a citation naming a section the code does not contain.
Removing a section from a citation is editing law, so it needs two signals and never touches the section the
citation rests on. Existence is injected; no requests are made.

**`url_pattern_proof_test.php`** — a link pattern is trusted for existence checks only after a strict free proof.
Each case is a way a pattern fooled the old single test: Oregon's `ors0{chapter}` (right for chapter 94, wrong for
100) and Connecticut's hard-coded chapter 828.

**`session_token_url_test.php`** — a session token rides on a stable address and expires.
Michigan's cookieless `/(S(...))/` segment is stripped (the same PDF and text); what must be left alone is pinned.

**`topic_basis_test.php`** — topic text is only as current as its sources.
Rejected sources never reach generation, and a change in a topic's sources marks it out of date.

**`readiness_authority_test.php`** — the Authority gauge counts every subject a state has a source for.
It once read only the last check's evidence, so a state sourced by reading a whole act and not yet re-checked showed
0 of 35 beside a source list covering a third of them. A rejected source, one recorded as not governing the subject,
and a subject no longer in the manifest are not counted.

**`act_add_test.php`** — a person can add an act, but only one that can be recognised.
The act is built from the range it governs, or from the section prefixes the person gives where the range cannot be
worked out (New Jersey's `46:8B-8`); with neither, there is no act. A name already recorded, in any letter case, and a
range matching the same citations as an existing act are refused, and a key is never reused.

**`statutes_nj_test.php`** — New Jersey's code is read from the Legislature's own file, not from pages that refuse software.
A citation is read as title, colon and section; the plain-text file is cut at its heading lines so each section carries
its own text and history and stops where the next begins; a bare section number two titles share is not guessed. Any
publisher's New Jersey page is read this way, another state's is not, and a bill is recognised from its address.
Nothing is downloaded.

**`docs_factory/utilities/test_governs_topic_gate.php`** — the admission gate.
Older than this folder and left where it is, because the Technical Guide links to
it by path in several places. The runner picks it up there. It stubs the AI
client, and snapshots and restores `rules.json` itself.

## Conventions

- **Self-contained.** A test builds its own scratch jurisdiction, asserts against
  it, and deletes it. Never assert against live jurisdiction data — an earlier
  version of `integrity_report_test` pinned itself to Alaska's pending findings
  and reported failure the moment those were legitimately cleared.
- **Clean up, and prove it.** A test that builds a scratch jurisdiction or index
  ends with an assertion that it is gone. Many touch no files at all: their page
  reads, AI verdicts and existence checks are injected.
- **Portable.** Resolve the repo root with `chdir(dirname(__DIR__, 2))`, never an
  absolute path. Scratch files go beside the test and are gitignored.
- **Assert something.** The runner fails any file that finishes without
  assertions. Exiting 0 having checked nothing is the most expensive kind of
  green light, because it looks like coverage.
- **Print a summary line** in the form `N passed, M failed` — that is what the
  runner reads.

## Adding a test

Copy the shape of an existing file: a `$check(label, condition, actual)` helper, a
scratch jurisdiction under `systemBase() . '/jurisdictions/test/...'`, cleanup at
the end, and a final `N passed, M failed` line with a matching exit code. Name it
`*_test.php` and the runner will find it.

## Naming a jurisdiction-specific file

Put what the file is first and the state last, `statutes_nj.php`, `statutes_nj_test.php`, so that every reader or test
for one kind of thing sorts together in the folder (`statutes_ak`, `statutes_nj`, `statutes_tx`) instead of being scattered
by state code. The cache folder a reader keeps follows the same name (`cache/statutes_nj/`).

## `needs-fixture/`

Three tests that need a local web server which no longer exists. They are kept
out of the suite so they cannot report false failures — see the README there for
what they cover and how to restore them.
