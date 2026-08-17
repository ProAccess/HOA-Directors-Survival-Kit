<!-- GENERATED FILE - DO NOT EDIT HERE.
     Canonical source: docs_factory/Documentation/administrator_guide/05_Cross_Jurisdiction_Access_Strategy.md
     Regenerate: php docs_factory/utilities/sync_guides_to_templates.php -->

# Cross-Jurisdiction Access Strategy

## Goal
Provide a repeatable method to verify source accessibility when direct section extraction is inconsistent.

## Verification Layers
1. Section page resolution
- Confirm cited section URLs resolve to expected official page titles.

2. Anchor range mapping
- Use expanded-branch or TOC anchor pages.
- Confirm section numbers fall inside displayed article/chapter ranges.
- Record article/chapter label + range URL for traceability.

3. Substantive text capture
- Treat this as separate from access verification.
- Promote rows to active/high only after substantive text is captured and summarized.

## Automatic Tool
Use:
- /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/verify_jurisdiction_source_access.php \
  --seed=<seed_csv> \
  --jurisdiction=<jurisdiction_key> \
  --anchor-url=<expanded_branch_or_toc_url> \
  --section-url-template=<url_with_[section]> \
  --title-pattern=<expected_page_title_with_[section]> \
  --output=<report_csv>

Optional:
- --section-regex to parse non-standard citation formats.

## Example (California)
- Seed: docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/source_register_seed_ca.csv
- Jurisdiction: us/ca
- Anchor URL: Davis-Stirling expanded-branch
- Section URL template: codes_displaySection CIV endpoint
- Title pattern: California Code,  CIV [section].

## Fallback Use
If direct section text extraction fails:
1. Verify section page + range accessibility first.
2. Keep row as official_page_placeholder.
3. Continue extraction attempts via article-level paths.
4. Only then upgrade to active/high.
