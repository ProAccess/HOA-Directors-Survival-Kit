# Governing Document Extraction System - Implementation Guide

**Status**: ✅ Production Ready (AI Extraction Live)  
**Date Completed**: 2026-07-25  
**Component**: AIEnhance Governing Document Modification Pipeline

## Overview

The Governing Document Extraction system enables users to upload their association's governing documents (PDFs, etc.) and have the system intelligently extract jurisdiction-specific customizations for each legal topic, storing them in a high-priority cache layer.

## Architecture

### Extraction Pipeline Flow

```
1. User generates document with AIEnhance ENABLED
   ↓
2. Frontend calls: prepareGovdocModifiedTopics action
   ↓
3. Backend extracts jurisdiction from profile (e.g., us/ca)
   ↓
4. Scans legal_packages/jurisdictions/us/ca for all topics
   ↓
5. FOR EACH TOPIC:
   - Load base legal content
   - Call AI extraction with: topic + governing docs + base content
   - IF AI finds modifications:
     * Save to Govdoc_Modified/[category]/[topic].md
     * Track in extraction_metadata.json
   ↓
6. adaptiveTopic() calls use Govdoc_Modified as HIGHEST priority source
```

### Storage Location

```
docs_factory/userfiles/{assn_id}/Govdoc_Modified/
├── extraction_metadata.json        # Fingerprints, timestamps, conflicts
├── architectural/
│   ├── appeal_rights.md
│   ├── approval_authority.md
│   └── decision_timeline.md
├── assessments/
│   ├── general_and_notices.md
│   ├── regular_assessment_procedures.md
│   └── special_assessment_procedures.md
├── corp_structure/
│   └── quasi_government.md
├── disclosures/
│   ├── annual_disclosure.md
│   └── assessment_disclosure.md
├── election/
│   ├── ballot_requirements.md
│   ├── candidate_eligibility.md
│   ├── inspector.md
│   ├── quorum.md
│   └── timeline.md
├── enforcement/
│   ├── adrs.md
│   ├── due_process.md
│   └── idrs.md
├── fiduciary/
│   ├── business_judgment.md
│   ├── due_diligence.md
│   ├── duty_of_loyalty.md
│   └── standard_of_care.md
├── meetings/
│   ├── executive_session.md
│   ├── member_participation.md
│   ├── minutes_requirement.md
│   ├── notice_requirement.md
│   └── virtual_meetings.md
├── reserves/
│   ├── funding_standard.md
│   └── study_requirement.md
└── rules/
    ├── amendment_procedures.md
    └── enforcement_consistency.md
```

## Key Design Principles

### 1. **Only AI-Modified Topics Are Cached**

The `Govdoc_Modified/` folder contains ONLY topics where AI found relevant modifications in the source documents. Topics without relevant content use default legal content.

```php
// Only save if AI confirms modifications
if ($result['ai_modified']) {
    $extracted[] = $topicKey;
}
```

### 2. **Jurisdiction-Based Discovery**

Topics are automatically discovered based on the association's jurisdiction (country/state). This is derived from the profile:

```php
// Profile extraction
$country = $profileData['country']['value'];      // e.g., "us"
$stateAbbr = $profileData['state_abbr']['value']; // e.g., "ca"
$jurisdictionKey = Jurisdictions::keyFromProfile($country, $stateAbbr);
```

### 3. **Change Detection via Fingerprinting**

The system tracks document fingerprints to detect when source documents change:

```json
{
    "govdoc_fingerprints": {
        "CP Lakes Bylaws.pdf": "858e1d03cfe6061b18e3fb3c00ac68...",
        "CP Lakes CC&R's.pdf": "e940901cb1b36d876e72e05bf32c6c4..."
    },
    "last_extraction": "2026-07-25T21:13:22+00:00"
}
```

If fingerprints change, extraction is invalidated and re-run on next generation.

### 4. **Fallback Resolution Hierarchy**

When `adaptiveTopic(topic)` is called, content is resolved in this priority order:

1. **Govdoc_Modified** - AI-extracted jurisdiction-customized content (HIGHEST)
2. **Author legal packages** - Author-curated templates (if author mode)
3. **System legal packages** - Standard legal content (FALLBACK)

## Implementation Files

### Backend

**[docs_factory/utilities/file_functions.php](../utilities/file_functions.php)**
* `prepareGovdocModifiedTopics` action handler
* Profile loading and jurisdiction extraction
* Topic scanning with recursive DirectoryIterator
* LegalPackageResolver initialization
* Extraction result tracking

**[docs_factory/src/GovdocModifiedService.php](../src/GovdocModifiedService.php)**
* `extractAndSaveTopic()` - Orchestrates extraction for one topic
* `callExtractionAI()` - Live provider call using configured AI client
* File persistence (`saveTopicFile()`,  `markTopicExtracted()`)
* Change detection (`computeGovdocFingerprints()`,  `needsInvalidation()`)
* Metadata tracking

**[docs_factory/src/LegalPackageResolver.php](../src/LegalPackageResolver.php)**
* Dual-layer resolution (author layer + system layer)
* Jurisdiction-based file discovery
* Fallback chain for context-specific content

### Frontend

**[pages/generate.php](../pages/generate.php)** (genDoc2 function)
* Performs AI preflight availability check before extraction (`checkAiProviderHealth`)
* Calls `prepareGovdocModifiedTopics` when `governingOverlayActive && assnIdForGeneration`
* Displays status updates to user
* Handles success/error responses

### Preflight and Live Diagnostics

**[docs_factory/utilities/file_functions.php](../utilities/file_functions.php)**
* `checkAiProviderHealth` action: lightweight provider probe (`/models`) with short timeouts
* `getGovdocExtractionProgress` action: live extraction status feed for UI polling

If preflight fails, generation continues but governing-document extraction is skipped with an explicit reason.

Optional debug artifact mode:

* Config flag: `SAVE_GOVDOC_ANALYSIS` (env var; accepted truthy values: `1`,  `true`,  `yes`,  `on`)
* Runtime variable: `$save_govdoc_analysis` in [docs_factory/config.php](../config.php)
* Behavior: when enabled, raw AI responses are saved as `Govdoc_Modified/[topic].analysis.txt`
* Purpose: preserve AI reasoning/process output for debugging while keeping `Govdoc_Modified/[topic].md` publication-clean

Configurable conflict-pattern guardrails:

* Config variable: `$govdoc_conflict_patterns` in [docs_factory/config.php](../config.php)
* Purpose: provide reusable, topic-agnostic pattern rules for recurring statutory conflicts
* Source of truth JSON (optional): `docs_factory/src/govdoc_conflict_patterns.json`
* Current status: disabled by default until a jurisdiction-safe, non-overfit pattern set is ready
* Pattern schema: use `reason_template` for jurisdiction-neutral wording and `jurisdiction_overrides` for any state-specific wording that truly needs it
* Extend by adding new pattern objects with `name`,  `source`,  `text`,  `reason_template`,  `jurisdiction_overrides`,  `needles`, and `min_hits`

Standalone terminal test for AI access:

```bash
curl -ksS -X POST 'https://proaccess:8890/docs_factory/utilities/file_functions.php' \
    -d 'action=checkAiProviderHealth&assn_ID=940437614505CPLAKE'
```

Expected response shape:

```json
{"success":true,"available":true|false,"provider":"anthropic","reason":"...","latency_ms":123}
```

## AI Prompt Instruction Locations (for review/tuning)

Primary prompt instructions are in **[docs_factory/src/GovdocModifiedService.php](../src/GovdocModifiedService.php)** inside `callExtractionAI()` :

* **System instructions block**: `$system = implode("\\n", [...])`
    - Contains extraction rules, conflict formatting, scope discipline, and the assessment-disclosure scope example.
* **User prompt assembly**: `$user = "TOPIC: {$topicKey} ..."`
    - Injects topic key, jurisdiction, base adaptive topic, and governing document text.

Related parsing/behavior points in the same file:

* `stripConflictBlock()` removes non-contract comment artifacts from saved topic text.
* `extractAndSaveTopic()` determines whether content is AI-modified and should be written to `Govdoc_Modified/`.
* `normalizeAiExtractionOutput()` strips analysis/process narration leakage and falls back to base content when output is meta-textual.
* `detectKnownConflictPatterns()` adds deterministic guardrails for recurring conflict patterns across topics (for example, default-disapproval vs deemed-approved language), without hard-coding a single topic as special.

## AI Extraction Implementation

### Current Implementation Location

**File**: [docs_factory/src/GovdocModifiedService.php](../src/GovdocModifiedService.php)  
**Method**: `private function callExtractionAI(...)`

### What It Does

```php
private function callExtractionAI(
    string $topicKey,              // e.g., "rules/enforcement_consistency"
    string $jurisdictionKey,       // e.g., "us/ca"
    string $baseContent,           // Standard legal content from legal_packages
    array  $govdocTexts            // [['name' => 'Bylaws.pdf', 'text' => '...'], ...]
): array {
    // 1. Builds system instructions + user payload for current topic
    // 2. Calls configured provider client via createMessage(...)
    // 3. Returns strict JSON payload (status, entry, conflicts)
    // 4. Upstream flow parses conflicts and persists modified topics
}
```

### Expected Input

```php
$govdocTexts = [
    [
        'name' => 'CP Lakes Bylaws.pdf',
        'text' => 'Full extracted text from bylaws...'
    ],
    [
        'name' => 'CP Lakes CC&R\'s.pdf', 
        'text' => 'Full extracted text from CC&Rs...'
    ]
];
```

### Expected Output

```php
[
    'success' => true,
        'content' => 'publication-ready subtopic text',
    'conflicts' => [
                ['source' => 'citation', 'text' => 'quote', 'reason' => 'conflict reason']
    ],
        'ai_modified' => true  // Key flag: only save if true
]
```

### AI Response Contract (Strict JSON)

```json
{
    "status": "modified|unchanged",
    "entry": "full entry text",
    "conflicts": [
        {"source": "citation", "text": "brief quote", "reason": "why it conflicts"}
    ]
}
```

The backend parses this JSON, normalizes `entry` , and persists `.md` from parsed fields instead of freeform prose.

## Testing Checklist

* ✅ Profile extraction works (country/state from form fields)
* ✅ Jurisdiction discovery works (finds all 30 topics for us/ca)
* ✅ Extraction metadata is created and tracked
* ✅ Folder structure is created correctly
* ✅ Only AI-modified topics are saved to `Govdoc_Modified/`
* ✅ Non-modified topics fall back to system legal content
* ✅ Document generation completes successfully with AIEnhance enabled

## Performance Notes

* **Extraction Time**: Depends on topic count, cache hit rate, and provider latency
* **Typical first run**: Longer due to per-topic AI calls
* **Subsequent runs**: Faster due to cache reuse + fingerprint-based invalidation checks
* **Caching**: Dramatically speeds up subsequent generations (cached lookups)
* **Invalidation**: Only re-extracts if source documents change

## Security Considerations

* File paths use `sanitizeTopicKey()` to prevent directory traversal
* Only topics in jurisdiction folder are accessible
* Governing docs are only read, never modified
* Metadata is JSON (human-readable for auditing)

## Future Enhancements

1. **Batch Processing**: Extract multiple topics in parallel via OpenAI batch API
2. **Conflict Resolution UI**: Let users choose between conflicting extractions
3. **Content Versioning**: Track extraction history for each topic
4. **Export Function**: Let users download extracted modifications as a package
5. **Template Override**: Let users manually add/modify topics in Govdoc_Modified

## Related Documentation

* [Legal Packages Architecture](../Documentation/Jurisdiction%20Context%20System%20Diagrams/)
* [Insert Expression System](../src/TemplateExpressionHandler.php)
* [Profile Form Structure](../formfields.json)

---

**Questions?** See the inline comments in the implementation files or check the debug logs for extraction traces.
