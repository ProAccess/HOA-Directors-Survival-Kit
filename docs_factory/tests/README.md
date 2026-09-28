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

**`docs_factory/utilities/test_governs_topic_gate.php`** — the admission gate.
Older than this folder and left where it is, because the Technical Guide links to
it by path in several places. The runner picks it up there. It stubs the AI
client, and snapshots and restores `rules.json` itself.

## Conventions

- **Self-contained.** A test builds its own scratch jurisdiction, asserts against
  it, and deletes it. Never assert against live jurisdiction data — an earlier
  version of `integrity_report_test` pinned itself to Alaska's pending findings
  and reported failure the moment those were legitimately cleared.
- **Clean up, and prove it.** All three tests that build a scratch jurisdiction
  end with an assertion that it is gone. The other two touch no files at all.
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

## `needs-fixture/`

Three tests that need a local web server which no longer exists. They are kept
out of the suite so they cannot report false failures — see the README there for
what they cover and how to restore them.
