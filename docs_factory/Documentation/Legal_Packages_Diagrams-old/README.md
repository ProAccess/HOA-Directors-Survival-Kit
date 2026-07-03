# Legal Packages Diagrams

This folder centralizes the legal package architecture/source diagrams.

## Files

- legal_packages_architecture.drawio
- legal_packages_architecture_simplified.drawio
- legal_packages_filesystem_tree.drawio
- legal_packages_ai_review_workflow.drawio

## Notes

- These are the active diagram source files.
- "copy" and experimental diagram variants remain outside this folder and should not be edited.
- Diagram labels in these files are aligned to the canonical model:
  - legalContent(topic, "brief"|"full")
  - topic files named *_brief.md and *_full.md
- Under the unified Context Entry model, "brief"/"full" is retained only as an
  internal file-naming detail for legacy compatibility; there is exactly one
  Context Entry per topic key per jurisdiction. Update diagram labels if they
  are revised to depict two separate content units per topic.
