# Start Here: How Jurisdiction Customization Works

## Who This Chapter Is For

Read this chapter first if you are new to the Jurisdiction Context Engine — the part of this application that makes generated HOA documents match the law of the state (or country) where the HOA is located. It assumes no prior knowledge of this system. It uses plain language and introduces every term you need before the rest of the Administrators Guide uses it.

If you already know this system well, skip ahead to the [Technical Guide](Technical_Guide.md) (for maintainers) or the [Adaptive Topics User Guide](Adaptive_Topics_User_Guide.md) (for day-to-day operators).

## The Problem This System Solves

HOA law is not one law. It is fifty-plus different sets of state statutes in the US alone, plus different rules in other countries, and it keeps changing. A handbook or disclosure document that is legally correct for a California HOA can be wrong — or illegal — for an HOA in Texas.

Rewriting every document by hand for every jurisdiction does not scale. Instead, this application stores legal guidance once per jurisdiction, in small reusable pieces, provides a means for updating that guidance as laws change, and lets each generated document automatically pull in the right piece for the HOA's actual location. That reusable-piece library, and the machinery that fills and resolves it, is what we call the **Jurisdiction Context Engine**.

## The Five Ideas You Need Before Anything Else Makes Sense

### 1. A Adaptive Topic is one reusable piece of legal content

A Adaptive Topic is a short piece of publication-ready text about one specific topic — for example, "how often the board must hold open meetings" or "what must be disclosed before a unit sale." It is written so it can be dropped into any generated document and read naturally, without further editing. On disk, each Adaptive Topic is one plain file named after its topic, for example `notice_requirement.md` — there is no separate "brief" vs "full" file for the same topic.

### 2. Every Adaptive Topic belongs to one topic, and topics come from one fixed list

The system does not invent topics on the fly. There is a single governed list of topics and subtopics (fiduciary duty, open meetings, elections, assessments, architectural review, disclosures, and so on), stored in one file: `manifest.json` . Every Adaptive Topic is filed under one of these topic keys, and every jurisdiction can have at most one Adaptive Topic per topic. See the [Topic/Subtopic Taxonomy Guide](Topic_Subtopic_Taxonomy_Guide.md) for how that list is maintained.

### 3. Content is organized by jurisdiction, and jurisdictions fall back gracefully

Each Adaptive Topic lives under a jurisdiction key such as `us/ca` (California), `us/default` (a US-wide rule when no state-specific rule applies), or `global/default` (a general best-practice fallback for anywhere in the world). When a document is generated, the system looks for the HOA's own jurisdiction first. If that specific Adaptive Topic does not exist yet, it falls back in this order:

1. The HOA's specific jurisdiction (for example `us/ca`)
2. `us/default` — only for genuinely US-wide or federal guidance
3. `global/default` — general best practice, used when no legal authority applies

This is why the library can be incomplete for a new jurisdiction and the app still produces a usable document — it just leans on broader guidance until local content is written.

### 4. Content has two layers: system and author

**System-layer** content is the shared baseline everyone starts from. **Author-layer** content is a local override an individual template author can add without changing the shared baseline for everyone else. Keeping these separate means one author's experiment can never silently break another author's templates. See [Layer Separation](Technical_Guide.md#layer-separation) in the Technical Guide.

### 5. A template pulls in a Adaptive Topic with one function call

Inside a template file, an author writes something like `{adaptiveTopic("meetings/open_meeting_notice")}` . At generation time, the system resolves that topic key through the fallback chain above, and substitutes the winning Adaptive Topic's text into the document. That is the entire mechanism that makes the same template produce different, jurisdiction-correct wording for a California HOA versus a Texas HOA.

## How New Legal Content Actually Gets Into The System

This is the workflow you will use when completing the library for a new state or country. In plain terms:

1. **Find the official source.** A human or an AI research pass identifies the authoritative statute (or, when none exists, a respected best-practice source) for a topic in a jurisdiction, and records its citation and URL as a **source**.
2. **Verify the source is real and accessible.** The Jurisdiction Sources tab can check that a citation's URL actually resolves to the right official page. See the [Verify Source Process Guide](Verify_Source_Process_Guide.md).
3. **Draft or update the Adaptive Topic.** AI assistance (or a human editor) proposes entry text grounded in that source.
4. **A human reviews and decides.** Every proposed change becomes a review record with a decision: accepted, accepted with edits, rejected, or deferred. Nothing is rewritten automatically — see [Review Before Write-Back](Technical_Guide.md#review-before-write-back).
5. **Apply the accepted text.** Clicking `Apply Accepted Text` writes the reviewed text to the actual Adaptive Topic file that templates use. Until this step, generated documents keep showing the previous text.
6. **The fallback chain does the rest.** Once a jurisdiction-specific Adaptive Topic exists, templates automatically prefer it over the broader default the next time a document is generated for that jurisdiction.

The [Rollout Workflow](Rollout_Workflow.md) chapter is the step-by-step playbook for repeating this process across many jurisdictions, and the [Utility Inventory](Utility_Inventory.md) lists the command-line tools that make bulk research and verification practical instead of one-by-one manual work.

## One More Layer: Per-HOA Customization From Uploaded Governing Documents

Everything above is shared jurisdiction content, common to every HOA in that state or country. Separately, if an individual HOA uploads its own governing documents (CC&Rs, bylaws), the system can use AI to extract that HOA's own specific customizations and store them as the highest-priority override for that one HOA only, above even its jurisdiction's Adaptive Topics. This does not add or change shared jurisdiction content — it only personalizes documents generated for that one association.

## Glossary

| Term                        | Plain-language meaning                                                                                                                          |
| --------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| Jurisdiction Context Engine | The overall subsystem that stores and resolves jurisdiction-specific legal content for templates.                                               |
| Adaptive Topic               | One reusable, publication-ready piece of legal guidance text for one topic in one jurisdiction.                                                 |
| Topic / Subtopic            | The governed category a Adaptive Topic is filed under (for example`meetings/open_meeting_notice` ), defined in `manifest.json` .             |
| Jurisdiction key            | A code identifying where a Adaptive Topic applies, such as`us/ca` , `us/default` , or `global/default` .                                   |
| Fallback chain              | The order the system searches for content: specific jurisdiction, then`us/default` , then `global/default` .                                |
| System layer                | The shared baseline content layer used by all templates unless explicitly overridden.                                                           |
| Author layer                | A template author's local override of system content, without changing the shared baseline.                                                     |
| Source                      | A citation plus URL identifying the legal authority (or best-practice reference) behind a Adaptive Topic.                                        |
| Verify Source               | The action that checks a source's citation/URL and produces suggested Adaptive Topic updates for human review.                                   |
| Review record               | The system's record of a suggested change and its human decision (accepted, rejected, deferred, etc.).                                          |
| Apply Accepted Text         | The action that writes an accepted review decision into the actual Adaptive Topic file used by templates.                                        |
| `adaptiveTopic()`          | The template function call that resolves and inserts a Adaptive Topic by topic key at generation time.                                           |
| Governing-document override | An AI-extracted, HOA-specific customization from that HOA's own uploaded governing documents; highest priority, scoped to one association only. |

## Where To Go Next

* Operating the Jurisdiction Sources tab day to day, reviewing suggestions, applying changes: [Adaptive Topics User Guide](Adaptive_Topics_User_Guide.md)
* Architecture, resolver behavior, and safe-change rules for maintainers: [Technical Guide](Technical_Guide.md)
* Expanding coverage to a new state or country: [Rollout Workflow](Rollout_Workflow.md)
