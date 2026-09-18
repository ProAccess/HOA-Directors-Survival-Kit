# Adaptive Topic Generation and Modification Lessons

Date: 2026-08-22
Scope: Jurisdiction Context Engine (Adaptive Topic synthesis and revision)

## Purpose

Capture the writing-quality lessons that materially improved Adaptive Topics during recent California and multi-jurisdiction refinement work, and translate them into durable instruction for future AI-assisted generation and modification.

## Material Lessons (Now Mandatory)

1. Write Adaptive Topics as operational governance guidance, not as educational tutorials.

* Do not explain HOA types at length unless the distinction is legally necessary for the topic.
* Favor what the board should do, verify, document, and communicate.

1. Use publication-ready prose only.

* No analysis framing, no process narration, no "here is a revised version" wrappers.
* Return direct insertable text body.

1. Avoid branchy narrative prose.

* Avoid text such as "if your HOA is X, then..., if Y, then..." in plain narrative form.
* Where profile-specific behavior is needed, use template expressions with branch-safe complete sentences.

1. Keep claims authority-grounded and scoped.

* Do not invent statute language, citations, dates, or obligations.
* If authority is absent or uncertain, preserve fallback strategy rather than overreaching.

1. Remove hedge-heavy and generic filler.

* Avoid vague prefacing and generalized legal tutorial language.
* Prefer concise, concrete, action-oriented governance language.

1. Ensure grammatical branch safety.

* Every conditional branch and fallback path must produce complete, grammatical, semantically valid output.
* Never emit dangling clauses, half-sentences, or punctuation fragments.

1. Preserve minimum-maintenance layering.

* Do not duplicate equivalent content across tiers unless there is true jurisdictional value.
* Prefer fallback usage when content is truly equivalent.

## Operational Quality Gate

Before accepting a generated or revised Adaptive Topic, confirm:

* The entry reads like board-facing manual language, not a legal explainer.
* Every legal claim is traceable to provided authority or clearly framed as best practice.
* No fabricated legal detail is present.
* Conditionals are expression-based and branch-safe.
* Text is directly publishable without post-cleanup.

## Translation Targets Implemented

These lessons should be encoded in:

* AI recommendation prompt rules in docs_factory/src/AI/AbstractAiClient.php
* Adaptive Topic guidance defaults in docs_factory/gendocs/legal_packages/adaptive_topic_catalog.json
* Maintainer prompt pack in docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/AI_Research_Prompt_Pack.md
* Agent-level project instructions in .github/copilot-instructions.md
