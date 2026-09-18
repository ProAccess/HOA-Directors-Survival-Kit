# Verify Source Process Guide

## Purpose

This guide explains how the Sources tab `Verify Source` action builds its topic list, why topic overlap across sources is expected, what the discovery outcomes mean, and what steps are required to make accepted updates live for template `adaptiveTopic()` resolution.

This document is part of the Jurisdiction Context Engine documentation set. For the qualification model behind the outcomes described below, see [Technical Guide, Chapter 11](Technical_Guide.md).

## Short Answer To The Observed Behavior

Seeing the same topic (for example `corp_structure/quasi_government` ) under multiple California citations is expected.

`Verify Source` is not a one-source-to-one-topic mapping. It is a source-scoped relevance pass that can match the same topic from multiple citations when those citations contain overlapping legal context terms or when explicit topic hints are shared.

## End-To-End Flow (Verify Source)

`Verify Source` is handled by `runSourceValidityCheck` in `docs_factory/utilities/legal_maint.php` .

At a high level, the pipeline is:

1. Load jurisdiction rules and normalize sources
2. Determine run scope (single source, specific topic, category, or verify-all)
3. Build candidate topic inventory (canonical unified Adaptive Topic model)
4. Filter candidate topics by source signal
5. Build or refresh check records for matched topics
6. Save run records with decision state `deferred` (Pending)

## What Determines The Topic List For One Source

For a `Verify Source` click on one source row:

1. The system identifies that source by `source_index`.
2. It computes a `sourceContext` string from source fields (citation, notes, url).
3. It runs topic filtering in this order:

* If source has explicit `topic_keys[]` in `rules.json`:
  + Only those exact topics are considered.
* Else:
  + Topic candidates are scored against source context tokens and statute-like markers.
  + In strict source mode for single-source runs, only positively matched topics are kept (`source_match_score > 0`).

Because legal citations often share vocabulary (board authority, procedural standards, governance terms), one topic can score as relevant for multiple sources.

## A Second Cause Of Overlap: Several Acts In One Citation

Shared vocabulary is not the only reason a topic appears under several sources. In most states a citation may name more than one act, because several parallel acts genuinely govern different associations: a condominium act, a planned community or homeowners association act, and often the nonprofit corporation act on top.

This matters when reading a topic list:

1. A source whose citation spans several acts is relevant to the topic for **some** associations, not all of them, in a jurisdiction that genuinely declares several parallel acts. It is reported as ambiguous by the regime coverage report in that case. It is not automatically a defect, though: a single act can legitimately cover several association types at once (California's Davis-Stirling Act covers condominiums, planned developments, and cooperatives together), so a citation spanning acts is not evidence of a mistake by itself. The free "Check saved sources for problems" check in the Sources tab reports this as an informational note for exactly that reason — see [Technical Guide, section 12.5](Technical_Guide.md).
2. A citation naming both an association act and the nonprofit corporation act is usually **correct law rather than an error**. Several association acts expressly adopt the corporate standard of care by cross-reference, so the corporate act applies in addition to, not instead of, the association act.
3. A source can look clean and still be wrong for half the associations in the state, because an unqualified search may silently pick one act without saying so.

To see which acts a given citation actually touches:

```bash
php docs_factory/utilities/citation_regimes.php --explain="<citation>" --jurisdiction=us/xx
php docs_factory/utilities/regime_registry.php --report --jurisdictions=us/xx
```

## Why Overlap Across Different California Citations Happens

Using these examples:

* `California Civil Code §4000 et seq.`
* `California Civil Code §4040`
* `California Civil Code §4765`
* `California Civil Code §4935`

The same topic can appear in multiple source result sets because:

1. Shared terminology causes positive token matches across multiple citations.
2. Some topics are broad governance anchors and are intentionally eligible under many contexts.
3. Per-source records are tracked by topic plus `source_index`, so duplicates across sources are allowed by design.

Important: deduping is per topic per source index, not globally across all sources.

## Why One Source Shows 1 Topic While Another Shows 12

Typical reasons:

1. Richness of source text context:
* A narrow citation string yields fewer matched tokens.
* A citation with richer notes/url context can match many topics.

2. Explicit topic hints:
* If `topic_keys[]` is present for a source, it can tightly constrain or broaden selection depending on the list.

3. Strict source filtering:
* Single-source verification keeps only positive-score matches.
* Different source context strings naturally produce different positive sets.

## Decision State And Review Queue

After `Verify Source` , records are created with decision `deferred` (Pending) and shown for review.

A record is only a recommendation until reviewed.

Review actions:

* `accepted`
* `accepted_with_edits`
* `rejected`
* `deferred`

## Discovery Outcomes And What They Mean For A Reviewer

Automated source discovery reports one of several outcomes. Three of them need interpretation, because they look similar in a results list but call for different responses.

| Shown as | Meaning | What to do |
| --- | --- | --- |
| **Not required here** | The state imposes no requirement of this kind on associations like this one. | Nothing. This is a settled finding, not a missing source. |
| **Use fallback** | No suitable local authority could be identified. | Add a known official source manually, or rely on the fallback text. |
| **Cannot use** | The result failed source requirements (missing citation, bad link, unusable response). | Retry later; this is usually an infrastructure problem. |

**"Not required here" is a result, not a gap.** The clearest example is reserve studies in Florida: chapter 720 imposes no reserve-study duty on homeowners associations, because that obligation is the Structural Integrity Reserve Study in chapter 718 and reaches condominiums only. Before this outcome existed, discovery returned the nearest related provision with high confidence and it was admitted as though it were the reserve-study authority. Recording the absence also stops the topic being re-searched at cost on every future sweep.

A source may also be admitted but marked **partial coverage**, meaning the provision addresses only part of the topic. Such a record carries an explicit review reason and should not be relied on as a complete statement of the duty without a reviewer confirming what it leaves out.

A source can also become **Rejected** without a reviewer clicking anything. The free "Check saved sources for problems" check (a different, separate check from the discovery run described above) can find that a source's own citation is defective — the wrong body of law, or an unsecure or uncodified link. If an AI-search repair is then attempted and confirms no replacement, the source is rejected automatically: it stays on file with its reason recorded, marked Rejected, and can be restored in one click, exactly like a reviewer's own manual reject. See [Technical Guide, section 12.4](Technical_Guide.md) for the full model and why this is not the same as deleting a source.

## Critical Step: Making Accepted Changes Live

Accepting in the Review modal does not by itself update the file used by `adaptiveTopic()` .

You must click:

 `Apply Accepted Text`

in the results panel.

That action writes accepted text to canonical Adaptive Topic files ( `.md` ) under the selected layer and jurisdiction, then bumps package metadata.

Without this apply step, template preview may continue showing previous file content.

## Layer Awareness (System vs Author)

`Verify Source` , review decisions, and apply operations run against the selected Sources layer:

* `system` layer updates system legal package files
* `author` layer updates author legal package files

If your template runtime resolves from a different layer than the one you updated, you may not see expected text changes.

## Practical Troubleshooting Checklist

If a topic appears unchanged after review:

1. Confirm you clicked `Apply Accepted Text`.
2. Confirm apply summary reported updated files (not only skipped records).
3. Confirm the same jurisdiction and layer were used in Sources and preview.
4. Reopen preview (or reload dependency index) to avoid stale anchors.
5. Verify the topic key is exactly the one used in `adaptiveTopic("...")`.

## Notes On Current Design

Current behavior intentionally permits a topic to be reviewed from multiple source perspectives. This supports evidence triangulation rather than forcing a single citation-to-topic ownership model.

If desired in the future, stricter source-to-topic constraints can be implemented by increasing use of source `topic_keys[]` and/or by tightening source token scoring thresholds.

## Known Limits Of Verification

Two limits are worth holding in mind when judging a verified source.

1. **Verification proves display, not relevance, on its own.** The core check answers "is this section actually on this page?" and never answered "does this section govern this topic?" by itself. A newly admitted source now also gets a separate, deterministic reading of the fetched text against the topic (`verify_topic_match` — see [Technical Guide, section 11.11](Technical_Guide.md)), which can downgrade a source to partial coverage when the text plainly does not address the topic. It flags rather than rejects, and it runs only at admission, so a source admitted before it existed carries no verdict either way — absence of the field is not a passing result.
2. **A passing check may be a partial check.** Verification passes when *any* cited section is found on the page, not all of them. For a citation naming several acts, a pass confirms only one of them. Treat `ok` as "at least one cited section is displayed," not "this citation is fully correct."

The `governs_topic` judgement described above is the gate that addresses the first limit at admission time. It is deliberately separate from the confidence score, which grades whether the citation is correct rather than whether the duty exists; measured on live results, confidence alone caught none of the proposals the model itself reported as non-governing.
