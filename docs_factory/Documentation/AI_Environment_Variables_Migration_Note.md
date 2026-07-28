# AI Environment Variables Migration Note

This project now uses provider-neutral AI environment variable names.

## Required Variables

- `AI_PROVIDER`
- `AI_MODEL`
- `AI_API_KEY`

## Optional Variables

- `AI_LEGAL_MODEL`
- `AI_MODEL_STRATEGY`
- `AI_API_BASE`
- `AI_TIMEOUT_SECS`
- `AI_EXTRACTION_MODEL`
- `AI_EXTRACTION_TIMEOUT_SECS`
- `AI_PROMPT_VERSION`
- `AI_SOFT_BUDGET_ALERT_USD`

## Current Provider

The runtime provider key is currently `anthropic`.

## Notes

- Runtime code no longer reads `ANTHROPIC_*` environment variable names.
- Existing operational/deployment docs have been updated to use `AI_*` names.
- If a deployment still sets only `ANTHROPIC_*` vars, AI features will appear unconfigured until variables are renamed.
