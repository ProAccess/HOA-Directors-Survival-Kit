<!-- GENERATED FILE - DO NOT EDIT HERE.
     Canonical source: docs_factory/Documentation/author_guide/02_AI_Phase0_Operator_Runbook.md
     Regenerate: php docs_factory/utilities/sync_guides_to_templates.php -->

# AI Phase 0 Operator Runbook

This runbook explains how to verify AI Phase 0 setup from the Legal Packages admin page.

## Purpose

Phase 0 confirms that:
- AI configuration is present
- provider/model metadata are visible in UI
- connection tests can be run by authorized users

No legal text updates or source rewrites occur in Phase 0.

## Preconditions

1. You are signed in.
2. Your account has access to Legal Packages admin.
3. Environment variables are set on the server (especially `AI_API_KEY`).

## Where To Check

1. Open Legal Packages Administration page.
2. Go to the **Sources** tab.
3. Find the **AI Phase 0 Status** panel.

## Expected Workflow

1. Click **Refresh Status**.
2. Verify panel displays:
   - provider
   - model
   - prompt version
   - soft budget threshold
   - configured/missing API key badge
3. Click **Test Connection**.
4. Confirm one of these outcomes:
   - **Connection OK** (success)
   - Friendly failure message (configuration/network/access issue)

## Friendly Message Behavior

User-facing messages intentionally avoid technical backend wording.
- Access limitations are shown as simple access messages.
- Connection failures are shown as generic connection guidance.
- Internal permission labels are not shown to lay users.

## Audit Trail

A connection test writes an audit event:
- `aiPhase0ConnectionTest`

Audit fields include:
- provider
- model
- prompt version
- result status
- HTTP status
- request ID (if available)

## Troubleshooting

If status shows **Missing API key**:
- Add `AI_API_KEY` in runtime environment.
- Restart/reload the PHP runtime host as needed.

If connection test fails repeatedly:
- Confirm outbound network access to `api.anthropic.com`.
- Verify `AI_API_BASE` and timeout values.
- Recheck API key validity and account limits.

If user cannot run connection test:
- Confirm account access settings in admin permissions.
- Use an authorized admin account to perform infrastructure tests.

## Next Phase

After Phase 0 passes, proceed to Phase 1 skeleton:
- run placeholder source checks
- retrieve check results
- dismiss check records

Actions exposed by backend endpoint:
- `runSourceValidityCheck`
- `getCheckResults`
- `dismissCheckResult`
