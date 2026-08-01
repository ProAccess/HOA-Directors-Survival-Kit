# Jurisdiction Context Engine Documentation

This documentation set explains the Jurisdiction Context Engine and preserves the technical reference needed to maintain it safely.

User-facing Context Entry instructions are now treated as chapter content for the overall app user guide so authors and attorneys can see Jurisdiction Context Engine workflows in the same guide as template creation and customization workflows.

## Start Here

- Read the app-level user guide for integrated end-user and author workflows.
- Read the technical guide in this folder if your main job is maintaining the subsystem, extending behavior, debugging architecture issues, or onboarding future developers.

## Canonical Maintainer Source

For maintainers, [Technical Guide](./Technical_Guide.md) is the single canonical source for architecture contracts and safe change procedures.

Before merging subsystem changes, run the [Release Gate Checklist (Do Not Ship If Any Item Fails)](./Technical_Guide.md#release-gate-checklist-do-not-ship-if-any-item-fails).

To avoid fragmented or conflicting guidance:

1. Treat rollout notes, prompt packs, and utility inventories as supporting references.
2. Resolve any conflict in favor of the Technical Guide and then update supporting files.
3. Add new maintainer-critical procedures to the Technical Guide first.

## Documents In This Set

- [Technical Guide](./Technical_Guide.md) — Architecture and maintenance reference for coders and system maintainers.
- [Context Entries User Guide Chapter Draft](./Context_Entries_User_Guide.md) — Chapter material intended to be merged into the overall app User Guide.
- [App User Guide](../author_guide/01_App_User_Guide.md) — Primary user-facing guide where the Context Entries chapter belongs.

## Companion Diagrams

The following non-copy diagram sources are intended to support this documentation set:

- [legal_packages_architecture.drawio](../../Jurisdiction%20Context%20System%20Diagrams/legal_packages_architecture.drawio)
- [legal_packages_architecture_simplified.drawio](../../Jurisdiction%20Context%20System%20Diagrams/legal_packages_architecture_simplified.drawio)
- [legal_packages_filesystem_tree.drawio](../../Jurisdiction%20Context%20System%20Diagrams/legal_packages_filesystem_tree.drawio)
- [legal_packages_ai_review_workflow.drawio](../../Jurisdiction%20Context%20System%20Diagrams/legal_packages_ai_review_workflow.drawio)

Additional diagrams may be added later if a specific workflow or architecture step still feels too abstract after prose revision.

## Core Source Material

These manuals are being built from the strongest existing references in the repository:

- [docs_factory/gendocs/legal_packages/README.md](../../gendocs/legal_packages/README.md)
- [docs_factory/Documentation/author_guide/02_AI_Phase0_Operator_Runbook.md](../author_guide/02_AI_Phase0_Operator_Runbook.md)
- [docs_factory/Documentation/author_guide/appendices/A1_Jurisdiction_Author_System_Layers.md](../author_guide/appendices/A1_Jurisdiction_Author_System_Layers.md)
- [docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/Rollout_Workflow.md](../AI_Jurisdiction_Context_Engine_Rollout/Rollout_Workflow.md)
- [docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/AI_Research_Prompt_Pack.md](../AI_Jurisdiction_Context_Engine_Rollout/AI_Research_Prompt_Pack.md)
- [docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/AI_Research_Output_Merge_Guide.md](../AI_Jurisdiction_Context_Engine_Rollout/AI_Research_Output_Merge_Guide.md)
- [docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/Utility_Inventory.md](../AI_Jurisdiction_Context_Engine_Rollout/Utility_Inventory.md)

## Documentation Strategy

This set is intended to become the stable reference point for the subsystem. Existing rollout notes, prompt packs, and operational references remain valuable, but they are source material and appendices, not the main narrative.

## Source Assimilation Rule

When importing material from previously created documents into this set or into the app-level user guide:

1. Validate that the source text still matches current implementation and terminology.
2. Merge the validated material into the canonical destination document.
3. If a source file is substantially absorbed, delete that file as clutter rather than maintaining duplicate prose in two places.
4. Retain only genuinely distinct source files (for example: active runbooks, schemas, or appendix references).

The long-term goal is simple:

- one integrated app user guide that helps capable operators and authors do the work correctly
- one technical guide that helps capable maintainers understand and evolve the subsystem safely
