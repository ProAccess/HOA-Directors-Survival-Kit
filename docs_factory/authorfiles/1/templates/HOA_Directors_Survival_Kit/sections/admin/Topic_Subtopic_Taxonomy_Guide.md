<!-- GENERATED FILE - DO NOT EDIT HERE.
     Canonical source: docs_factory/Documentation/administrator_guide/Topic_Subtopic_Taxonomy_Guide.md
     Regenerate: php docs_factory/utilities/sync_guides_to_templates.php -->

# Topic/Subtopic Taxonomy Guide

## Purpose

This guide explains how the Jurisdiction Context Engine topic/subtopic list was determined, where it is stored, and how it is changed safely.

It is intended for maintainers and authors working on legal package architecture and AI verification behavior.

## Short Answer

The topic/subtopic list is defined explicitly in the legal package manifest, not discovered automatically from source citations.

The authoritative list is stored in:
* `docs_factory/gendocs/legal_packages/manifest.json`

Specifically, the taxonomy is under:
* `topic_categories`
* each category's `topic_keys`

## How The List Was Determined

The current list reflects a curated governance/legal coverage model for HOA board operations. The categories were selected to cover recurring statutory and operational domains (for example fiduciary duties, open meetings, elections, assessments, ARC, disclosures).

In implementation terms, the list is policy-defined (manifest-driven), then used operationally by the engine and AI workflows.

## Origin Notes

The taxonomy does not appear to have been copied from a single external topic list. The evidence in this repository points to a maintainer-authored seed manifest that established the core HOA coverage buckets, followed by later expansion when additional governance areas were needed.

In particular:
* The initial manifest commit already contained the main top-level categories for fiduciary, meetings, election, enforcement, reserves, disclosures, corp_structure, and architectural. (These last four were originally named `reserve`,  `disclosure`,  `corp_structure`, and `arc`; the current names are authoritative.)
* A later manifest update added assessments and rules.
* The Directors Handbook content was used as a practical source of coverage gaps and legal discussion areas, but the handbook itself consumes the manifest taxonomy rather than defining it.
* AI prompt packs and verification workflows use the existing manifest taxonomy as input for source research and content synthesis; they do not create the canonical topic list.

For maintainer context, "maintainer" in this subsystem refers to the person who can edit the system-base legal package layer. In this repository, that role is effectively the sole developer/author operating the system.

## Source Of Truth And Runtime Use

### 1. Manifest Is Canonical
`manifest.json` is loaded by backend maintenance and runtime inventory builders. Topic keys in this file define what the system considers valid coverage units.

### 2. Inventory Builders Use Manifest Topics

Backend inventory functions iterate manifest categories/subtopics to build canonical Context Entry coverage sets.

### 3. Verify Source Uses This Taxonomy

`runSourceValidityCheck` and helper functions operate against canonical inventory built from manifest topic keys, then filter/recommend per source context.

Important: source verification does not create new topic keys. It only evaluates existing taxonomy entries.

## How New Topics/Subtopics Are Added

Topics are added through the `createTopicSubtopic` action in:
* `docs_factory/utilities/legal_maint.php`

That workflow:
1. Validates `category_key` and `sub_key` format.
2. Loads `manifest.json`.
3. Creates category if needed (requires category description).
4. Adds new subtopic key and description.
5. Sorts categories/topic_keys deterministically for stable diffs.
6. Saves manifest back to disk.
7. Ensures corresponding defaults exist in context entry catalog.
8. Optionally writes topic-level override guidance.
9. Appends audit log event.

## Relationship To Context Entry Catalog

Taxonomy and writing guidance are separate concerns:

* Taxonomy (what exists): `manifest.json`
* Parameter defaults/authoring guidance (how entries should be synthesized): `context_entry_catalog.json`

When topics are added, catalog defaults and optional topic overrides are updated so AI recommendation flows have guidance for the new key.

## Governance Implications

Because Verify Source, coverage matrix, and apply pipelines all depend on manifest taxonomy, changing topic/subtopic keys is an architecture-level change.

Recommended discipline:
1. Treat new topic keys as schema evolution.
2. Add or update catalog defaults when adding taxonomy.
3. Keep category intent descriptions clear and stable.
4. Use deterministic ordering to reduce noisy diffs.
5. Record rationale in documentation and rely on audit entries.

## Why This Matters For Duplicate/Overlap Behavior

A topic key may appear in multiple source review records because records are source-context aware, but all records still map back to the same curated taxonomy entry.

So overlap across sources is expected, while taxonomy itself remains centrally governed by manifest.

## Key Files

* `docs_factory/gendocs/legal_packages/manifest.json`
* `docs_factory/gendocs/legal_packages/context_entry_catalog.json`

* `docs_factory/utilities/legal_maint.php`
* [Technical Guide](Technical_Guide.md)
* [Verify Source Process Guide](Verify_Source_Process_Guide.md)
