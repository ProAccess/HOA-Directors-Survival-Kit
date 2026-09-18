# Architecture Diagrams

Visual companions to the [Technical Guide](Technical_Guide.md) and the [Composition Tier Implementation Guide](Composition_Tier_Implementation_Guide.md). Editable `.drawio` sources for these images live in `diagrams/` at the template root.

## Jurisdiction Context System Architecture — Simplified

Board-level view: what exists, who manages it, and how templates consume it.

![Jurisdiction Context System Architecture, simplified board-level view](images-md/legal_packages_architecture_simplified.png)

## Jurisdiction Context System Architecture

Full two-tier hierarchy, jurisdiction fallback chain, registry, admin tools, and template consumers.

![Jurisdiction Context System Architecture, full detail](images-md/legal_packages_architecture_cleaned.png)

## Composition Tier: Process Flow

How `adaptiveTopic()` resolves through prescan and screening during document generation. See [Composition Tier Implementation Guide](Composition_Tier_Implementation_Guide.md) for the full explanation.

![Composition Tier process flow diagram](images-md/composition_process_flow.png)

## Composition Tier: Data Structures

The JSON shapes ( `prescan-v1` , `screening-v1` ) and tuning parameters used by the Composition Tier.

![Composition Tier data structures diagram](images-md/composition_data_structures.png)
