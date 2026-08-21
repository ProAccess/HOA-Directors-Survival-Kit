<!-- GENERATED FILE - DO NOT EDIT HERE.
     Canonical source: docs_factory/Documentation/administrator_guide/Rollout_Workflow.md
     Regenerate: php docs_factory/utilities/sync_guides_to_templates.php -->

# AI Jurisdiction Context Engine Rollout Workflow

## Purpose

Use the same AI-assisted process used during development to scale Context Entry population across:
* local jurisdictions
* us/default
* global/default

This workflow is designed for US states plus selected non-US country/province jurisdictions already represented in the registry.

## Layer Policy

1. local jurisdiction: highest priority and highest authority.
2. us/default: only true US/federal authority or broadly valid US-wide guidance.
3. global/default: best practice guidance when no local or US/federal authority exists.

If a local or us/default topic has no valid authority, leave it blank and rely on fallback resolution.

## Terminology Standard

Use the following naming convention in rollout materials and tooltips:
1. **Jurisdiction Context Engine** - system name.
2. **Context Entry** - individual topic/subtopic content unit.
3. **insert** - implementation detail for file/function compatibility where needed.

## End-to-End Process

1. Build topic/subtopic applicability map for each jurisdiction.
2. Build source register per jurisdiction and topic.
3. Run AI source triage to identify strongest applicable authority.
4. Run AI language synthesis using current text + selected authority.
5. Human legal/editorial review.
6. Save to local/us/default/global/default according to policy.
7. Run verification pass and apply accepted changes.

## Regenerate Planning Artifacts

Run this one-command utility when scope or registry changes:

```bash
/Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/regenerate_ai_legal_rollout_pack.php
```

Optional custom batch size:

```bash
/Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/regenerate_ai_legal_rollout_pack.php 200
```

Regenerated files:
* jurisdiction_research_scope.csv
* ai_research_queue.csv
* ai_research_batch_manifest.csv

## Priority-1 Section-Level Draft Utility

Run this utility to upgrade the Priority-1 queue from chapter defaults to section-level draft sources where stable mappings are known:

```bash
/Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/apply_priority1_section_level_sources.php
```

Current mapped states:
* FL, TX, NV, CO, AZ, VA, NC, WA, OR, UT

Post-run quick validation:

```bash
ruby -rcsv -e 'f="docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/us_source_research_queue_priority1.csv"; rows=CSV.read(f, headers:true); %w[us/fl us/tx us/nv us/co us/az us/va us/nc us/wa us/or us/ut].each{|j| subset=rows.select{|r| r["jurisdiction_key"]==j}; section=subset.count{|r| r["source_notes"].to_s.include?("Section-level")}; puts "#{j} rows=#{subset.size} section_level=#{section}" }'
```

## Queue-to-Rules Import Utility

Run this utility after queue updates when you want Sources and Sources & Review tabs to show source counts from the latest queue work:

```bash
/Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/import_priority1_queue_to_rules.php
```

This imports queue source rows into jurisdiction `rules.json` files under:
* `docs_factory/gendocs/legal_packages/jurisdictions/[country]/[region]/rules.json`

Quick verification:

```bash
ruby -rjson -e 'Dir["docs_factory/gendocs/legal_packages/jurisdictions/us/{az,co,fl,nc,nv,or,tx,ut,va,wa}/rules.json"].sort.each{|p| j=JSON.parse(File.read(p)); puts "#{File.basename(File.dirname(p))}: sources=#{(j["sources"]||[]).size} version=#{j["version"]}" }'
```

## Step 1: Topic/Subtopic Applicability

For each jurisdiction and topic key:
* mark one of: local_authority, us_federal_only, best_practice_only, not_applicable
* add short rationale
* add confidence (high, medium, low)

Use template: jurisdiction_coverage_matrix_template.csv

## Step 2: Source Register

For each jurisdiction + topic_key:
* list primary legal source(s)
* list secondary support source(s)
* list best-practice source(s) when legal authority is absent
* capture citation, url, authority type, and review metadata

Use template: source_register_template.csv

## Step 3: AI Source Triage Prompt (Starter)

Use AI to rank candidate sources:
* Inputs: jurisdiction, topic_key, candidate citations/urls
* Output: ranked list with rationale and confidence
* Rule: prefer binding legal authority over commentary
* If no binding source exists, identify best-practice source and mark as non-binding

## Step 4: AI Insert Generation Prompt (Starter)

Inputs:
* current Context Entry text (if any)
* selected source citation + excerpt
* jurisdiction and layer target
* voice constraints (plain English, practical board guidance)

Output:
* revised Context Entry only
* no headings unless target file convention requires
* retain legal caution language without giving legal advice

## Step 5: Human Review Checklist

* legal claim is traceable to source
* no fabricated citation details
* jurisdiction scope is correct
* fallback policy respected
* prose is clear for volunteer directors

## International Jurisdiction Notes

* Maintain country-specific local layer first where authority exists.
* Do not force US framing into non-US jurisdictions.
* For non-US jurisdictions lacking clear authority, prefer global/default best-practice text.
* Record country/province legal source hierarchy in the source register.

## California Preferred Source Paths

* See: [CA_Official_Source_Paths.md](reference-rollout/CA_Official_Source_Paths.md)
* Use those anchor URLs as the default starting point for California source discovery before section-level extraction.

## Deliverables

* populated coverage matrix
* populated source register
* generated inserts by layer
* review log and accepted decisions

## Next Documentation Linkage

When preparing full system documentation in:
* docs_factory/Documentation/administrator_guide/Technical_Guide.md

Include diagrams from:
* docs_factory/Jurisdiction Context System Diagrams/
