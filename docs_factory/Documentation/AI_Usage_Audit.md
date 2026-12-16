# Application AI usage and estimated cost

Site Administration → **AI usage and estimated cost** shows today, the last seven UTC calendar days (including today), and the current UTC month. The administrator-only CSV includes each request's start/finish timestamps, requested model, outcome, provider request ID when available, CLI/web source, numeric user ID for web requests, a fixed feature category, measured token/cache/search usage, and estimated USD.

Use this record to compare application activity with the provider's usage and billing records. It is not a theft detector or evidence that every logged request was authorized. It does not capture provider calls made outside the application, and it cannot recover historical usage before the displayed coverage start.

## Recording boundary and privacy

`AuditedProviderTransport` records at the actual cURL execution boundary. `ProviderAiClient` message calls, model-catalog calls, model fallbacks, external retries, and every server-tool continuation pass through it. Availability probes in `file_functions.php` and `GovdocModifiedService` use the same helper. Other cURL calls fetch documents or non-AI services and are not AI usage. New provider transports must use this boundary.

The audit stores no key, prompt, response content, raw error, or URL. Models and request IDs are strictly validated; source, endpoint, outcome, and feature use fixed categories. No CLI arguments, paths, URL parameters, or user names are recorded. CSV cells are protected against spreadsheet formula execution. Every HTML/CSV request authenticates the session and refreshes the administrator role and suspension state from the database. The dashboard is standalone; its JavaScript runs in a private closure. It performs no writes, so no CSRF-controlled change action is exposed.

The existing account-status indicator now also persists only a classified problem and validated request ID, not the provider's raw error text. Historical account-status files are not rewritten by this change.

## Interpretation

* A durable pending row is written before outbound execution through an independent autocommit connection, unaffected by callers' database transactions. A crash leaves it pending. It may have stopped before the provider received the request. Calls include these start records and nonbillable model/probe requests, not just successful billable messages.
* Success, HTTP failure, transport failure, and invalid JSON response are separate outcomes. Missing usage is unknown, not zero. Failures can have measured usage; measured usage does not prove billing accuracy.
* Tokens are provider-reported input, output, cache creation, and cache read tokens, added without weighting in dashboard token totals. Searches are exported separately.
* Estimated cost reuses `AiSpendLedger::estimateResponseUsd()` and `estimateUsd()` with configured rates. Cache writes cost 1.25× input, reads 0.1×, using the existing rounded weighted-input calculation. Server web searches use the configured per-search estimate. Unknown models use the existing default rate, if configured. Missing required rates or usage leaves estimated USD empty in CSV; dashboard identifies unknown counts and known-cost subtotals. Catalog/probe requests are `not_applicable` with estimated cost zero.
* This is not exact Anthropic billing. Rates, cache policies, discounts, rounding, and provider billing adjustments can differ. Stored estimates reflect configuration when each request completed and are not repriced later.
* Audit write failures log only a fixed diagnostic and throw a fixed exception. A start-write failure prevents sending. A finish-write failure leaves the durable row pending and reports failure rather than pretending the record succeeded. Fix database connectivity/schema before resuming AI activity. Provider responses without request IDs remain identifiable by local row ID and timestamp.

## Deployment and retention

Apply **0007_ai_usage_audit.sql** and **0008_ai_usage_audit_coverage.sql** before enabling this code in production. Inspect `php migrate.php status` first; the normal `php migrate.php apply` applies *all* pending migrations, so review unrelated pending migrations before running it. Production requires its own migration application; local MAMP migration does not change production. No provider Usage API or additional provider credentials are required.

Migration 0008 stores the immutable UTC coverage start separately from request rows. Daily `docs_factory/utilities/housekeeping.php`, already scheduled by the server operations agent, removes request rows older than one calendar year while keeping coverage metadata. Failure is explicit and fails housekeeping. Keep the existing daily schedule running; no cleanup is performed by viewing the dashboard. Pending rows are retained on the same schedule, not automatically relabeled as failures.

Tests use session-local MySQL temporary audit/coverage/users tables and a repository-local HTTP fixture. They do not use a paid provider, modify live audit records, or change live users. Run with the configured MAMP PHP:

```sh
/Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/tests/ai_usage_audit_test.php
```
