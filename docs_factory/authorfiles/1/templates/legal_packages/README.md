# Author Legal Packages — Author Layer Reference

This folder (`legal_packages/`) is your **author-owned override layer** for jurisdiction-specific legal content.

## Purpose

Content you place here takes priority over the system base layer at:
```
docs_factory/gendocs/legal_packages/
```

You only need files here for topics where you want to override the system base or add content not yet in the base. Everything else falls back automatically.

## Resolution chain reminder

```
THIS folder: us/ca  →  THIS: us/default  →  THIS: global/default
system base: us/ca  →  system base: us/default  →  system base: global/default  →  ""
```

## Structure

```
legal_packages/
├── manifest.json                          ← your overrides registry
└── jurisdictions/
    ├── global/default/                    ← overrides for all jurisdictions
    ├── us/default/                        ← overrides for all US states
    └── us/ca/                             ← California-specific overrides
        ├── rules.json
        ├── fiduciary/
        │   └── standard_of_care.snippet.md
        ├── open_meeting/
        │   ├── notice_requirement.snippet.md
        │   └── executive_session.snippet.md
        └── corp_structure/
            └── quasi_government.section.md
```

## When this is published

When you Package & Publish a template, this entire `legal_packages/` folder is copied alongside the template into:
```
docs_factory/publications/authors/{user_ID}/templates/{template_name}/legal_packages/
```

Users who select your template automatically get your legal packages for their jurisdiction.

## Full documentation

See the system base README for the full topic key taxonomy, AI zone syntax, rules.json schema, and annual review process:
```
docs_factory/gendocs/legal_packages/README.md
```
