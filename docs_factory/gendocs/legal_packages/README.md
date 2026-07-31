# HOA Kit Legal Packages — System Reference

## What this folder is

`legal_packages/` is the **system base layer** of the HOA Kit jurisdiction-aware legal content system. It supplies deterministic Context Entry text for `contextTopic()` and optional zone markers for future AI-assisted review.

Authors maintain their own layer at:
```
docs_factory/authorfiles/{user_ID}/legal_packages/
```
Author-layer content takes priority over this system base.

---

## Resolution chain

When a template calls `{contextTopic("open_meeting/notice_requirement")}`, the system searches in this order and uses the first file found:

```
author layer: us/ca  →  author layer: us/default  →  author layer: global/default
system base:  us/ca  →  system base:  us/default  →  system base:  global/default  →  "" (empty string)
```

The jurisdiction key (`us/ca`, `us/tx`, etc.) is derived automatically from the association's `state_abbr` profile field.

---

## Folder structure

```
legal_packages/
├── manifest.json                          ← topic key registry and jurisdiction list
├── README.md                              ← this file
├── cache/                                 ← AI zone cache (auto-managed, do not edit)
│   ├── {sha256}.md                        ← cached AI output for a zone
│   └── {sha256}.meta.json                 ← cache metadata (created, jurisdiction, review due)
└── jurisdictions/
    ├── global/
    │   └── default/
    │       ├── rules.json                 ← version metadata for this jurisdiction tier
    │       ├── fiduciary/
    │       │   ├── standard_of_care.md
    │       │   └── duties_overview.md
    │       └── open_meeting/
    │           ├── notice_requirement.md
    │           └── overview.md
    ├── us/
    │   ├── default/                       ← US-wide fallback (all unmapped US states)
    │   └── ca/                            ← California-specific overrides
    │       ├── rules.json
    │       ├── fiduciary/
    │       ├── open_meeting/
    │       ├── corp_structure/
    │       └── election/
    └── au/
        └── nsw/                           ← Australia NSW (add when needed)
```

---

## File naming convention

Canonical naming (only supported naming):

| Pattern | Description |
|---|---|
| `{sub_key}.md` | One canonical Context Entry per topic key and jurisdiction tier |

Any other suffix pattern is unsupported in active resolution.

Class C (AI-assisted zones) are marked in the **template itself**, not stored here. See "AI Legal Review Zones" below.

---

## Topic key taxonomy

Format: `"category/sub_key"` — matches the path inside the jurisdiction folder.

| Category | Sub-keys available |
|---|---|
| `fiduciary` | `standard_of_care`, `duty_of_loyalty`, `due_diligence`, `business_judgment`, `liability_exposure` |
| `open_meeting` | `notice_requirement`, `overview`, `executive_session`, `member_participation`, `minutes_requirement` |
| `election` | `timeline`, `ballot_requirements`, `inspector`, `quorum`, `candidate_eligibility` |
| `enforcement` | `due_process`, `fine_schedule`, `idrs`, `adrs` |
| `reserve` | `study_requirement`, `funding_standard`, `disclosure` |
| `disclosure` | `annual_disclosure`, `resale_disclosure`, `assessment_disclosure` |
| `corp_structure` | `entity_type`, `quasi_government`, `mutual_benefit`, `governing_hierarchy`, `transparency` |
| `arc` | `approval_authority`, `decision_timeline`, `appeal_rights` |

Adding a new sub-key requires no code changes — create the file and it becomes available automatically.

---

## Template functions

```
{contextTopic("open_meeting/notice_requirement")}
{contextTopic("corp_structure/quasi_government")}
{legalExists("open_meeting/executive_session")}
{legalVersion("open_meeting/notice_requirement")}
```

Notes:

- `contextTopic()` is the canonical insertion function.
- `legalExists()` and `legalVersion()` are diagnostic/provenance utilities.
- `legalExists()` and `legalVersion()` currently take one argument (`topic_key`) in active runtime paths.
- Functions above are registered in both Symfony (primary) and JavaScript fallback.

### Authoring reminder: use full expression support

When drafting or updating legal content files (`{sub_key}.md`), write with the full template expression system in mind. Legal prose often depends on profile attributes (size, governance model, amenities, etc.), so use profile variables and expression functions where appropriate instead of hard-coding one scenario.

Examples:

```markdown
Associations our size ({commafy(num_homes)}) {ifThen(num_homes > 10, "are obligated to ensure ...", "need only ...")}.
{ifThen(has_pool, "Pool safety and maintenance requirements apply.")}
```

This keeps legal text accurate across different HOA profiles and reduces template branching.

---

## AI Legal Review Zones (Class C, optional)

For nuanced prose that deterministic snippets cannot cover, authors mark sections in their templates:

```markdown
<!-- LEGAL:START open_meeting/overview -->
The Board of Directors of {assn_name} conducts its meetings under the transparency 
requirements applicable to homeowners associations in {state}. This means...
<!-- LEGAL:END -->
```

**Current behavior at publish time:**
1. Template expressions are resolved first — profile variables are already substituted.
2. `LegalZoneProcessor` scans the resolved markdown for `LEGAL:START` / `LEGAL:END` blocks.
3. Cache is checked. Hit → use cached content. Miss → call stub `callAI()`.
4. The stub currently returns zone content unchanged.
5. Processed content replaces the marked block (markers stripped) and result is cached.

**Cache key** — invalidated automatically when any of these change:
- Zone content (the text between the markers, after expression evaluation)
- Jurisdiction key
- `PROMPT_VERSION` constant in `src/LegalZoneProcessor.php`
- `MODEL_ID` constant in `src/LegalZoneProcessor.php`

**Current AI status:** Not implemented. Zone detection and caching are implemented; AI rewriting is still a stub that returns unchanged content.

### Should this be developed?

Potential value remains, but for a narrow scope:

- Good fit for nuanced prose that does not map cleanly to topic/subtopic Context Entries.
- Good fit for final QA checks on delineated sections after `contextTopic()` placement.
- Not a replacement for the Context Entry system or composition screening.

Recommended approach:

1. Keep markers and processor in place.
2. Treat zones as opt-in for difficult narrative sections.
3. Integrate later with composition reports so only flagged/problematic regions are AI-reviewed.

---

## `rules.json` schema

Each jurisdiction folder contains a `rules.json` with:

```json
{
  "jurisdiction":       "us/ca",
  "jurisdiction_label": "California",
  "version":           "1.0",
  "effective_date":    "2025-01-01",
  "last_verified":     "2025-12-01",
  "next_review_due":   "2026-12-01",
  "sources": ["California Civil Code §4000 et seq.", "..."],
  "notes": "..."
}
```

Increment `version` whenever content files in this jurisdiction are updated.

---

## Annual review process

Most US state HOA statutes take effect **January 1**. Recommended schedule:

**Each December:**
1. Check state legislative summaries for your covered jurisdictions.
2. Update any changed `{sub_key}.md` files.
3. Increment `version` and update `last_verified` and `next_review_due` in `rules.json`.
4. Increment `PROMPT_VERSION` in `src/LegalZoneProcessor.php` if AI prompts need refreshing — this invalidates all AI zone cache entries.
5. Test publish a pilot document for each updated jurisdiction.

---

## Adding a new jurisdiction

### Jurisdiction key standard

Jurisdiction keys follow two ISO 3166 standards, combined and lowercased:

| Level | Standard | Examples |
|---|---|---|
| Country | ISO 3166-1 alpha-2 (2-letter) | `us`, `au`, `gb`, `ca` |
| Subdivision | ISO 3166-2 subdivision code, country prefix stripped | `ca`, `tx`, `ny` (US states); `nsw`, `vic`, `qld` (AU states) |

The path format is `{country}/{subdivision}`, e.g. `us/ca`, `us/tx`, `au/nsw`.

Note: subdivision codes vary in length by country — US state codes are 2 letters, some Australian states are 3. That is correct ISO 3166-2 behaviour, not an inconsistency.

For US templates the jurisdiction key is derived automatically from the association's `state_abbr` profile field (a standard 2-letter postal abbreviation, which matches the ISO 3166-2 subdivision code for all US states).

### Steps

1. Create: `jurisdictions/{country}/{region}/rules.json` (copy from an existing one, update fields)
2. Create topic files as needed: `jurisdictions/{country}/{region}/{category}/{sub_key}.md`
3. Add the state abbreviation → jurisdiction key mapping in `src/LegalPackageResolver.php` `$stateKeyMap`.
4. Test with `{contextTopic("fiduciary/standard_of_care")}` in a template using a profile with that state.

---

## Adding a new topic key

1. Create the file in the appropriate jurisdiction(s): `{category}/{new_key}.md`
2. No code changes required — the resolver finds files dynamically.
3. Optionally document the new key in `manifest.json` under `topic_categories`.

---

## Cache management

The `cache/` directory is auto-managed. Manual operations:

| Task | How |
|---|---|
| Clear all AI cache | Delete all `cache/*.md` and `cache/*.meta.json` files |
| Clear one jurisdiction | Delete cache entries whose `.meta.json` has `"jurisdiction": "us/ca"` |
| Force refresh after prompt change | Increment `PROMPT_VERSION` in `LegalZoneProcessor.php` |
| Inspect a cache entry | Open `cache/{sha256}.md` and `cache/{sha256}.meta.json` |
