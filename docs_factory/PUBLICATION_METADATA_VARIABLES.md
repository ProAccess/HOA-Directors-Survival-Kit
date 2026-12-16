# Publication Metadata Variables in Template Expressions

## Overview

YAML front matter variables (title, subtitle, author, date, etc.) are now available in template expressions using the `pub_` prefix. This allows templates to reference publication metadata alongside profile data.

## Available Variables

All YAML front matter fields are accessible with the `pub_` prefix:

- `{pub_title}` - Document title
- `{pub_subtitle}` - Document subtitle  
- `{pub_description}` - Document description
- `{pub_author}` - Author name
- `{pub_author_prefix}` - Author prefix (Dr., Prof., etc.)
- `{pub_author_suffix}` - Author suffix (PhD, Esq., etc.)
- `{pub_author_position}` - Author's position/title
- `{pub_author_organization}` - Author's organization
- `{pub_author_complete}` - Complete formatted author attribution (e.g., "Dr. Jane Smith, PhD, Chief Engineer, Acme Corporation")
- `{pub_date}` - Publication date

## Usage Examples

### Simple Variable Reference
```markdown
This document, "{pub_title}", was prepared by {pub_author} on {pub_date}.
```

### Conditional Logic
```markdown
{pub_subtitle ? pub_title + ": " + pub_subtitle : pub_title}
```

### Combined with Profile Data
```markdown
**{pub_title}**

Prepared for {assn_name}  
By {pub_author_complete}  
{pub_date}
```

### Using Complete Author Attribution
The `{pub_author_complete}` field provides a pre-formatted author string that automatically combines all author components with proper punctuation:

```markdown
This guide was prepared by {pub_author_complete} for the members of {assn_name}.
```

If the author fields are filled as:
- Prefix: "Dr."
- Author: "Jane Smith"
- Suffix: "PhD"
- Position: "Chief Engineer"
- Organization: "Acme Corporation"

The output will be: "Dr. Jane Smith, PhD, Chief Engineer, Acme Corporation"

## How It Works

### Automatic Loading
When a template is evaluated, the system:
1. Loads the publication's `{publicationName}_YAML.yaml` file
2. Parses the YAML content
3. Resolves expressions in publication text metadata using the active profile and stores the results in the `fields` object with the `pub_` prefix
4. Makes them available to both Symfony and JavaScript evaluation contexts

### Reusable Author Metadata

Keep profile expressions in the source YAML, for example:

```yaml
title: '{assn_name} Directors Handbook'
subtitle: 'An orientation and guide for operating {assn_name}'
```

With the RedWood Acres profile selected, `fields.pub_title.value` becomes
`RedWood Acres Directors Handbook`. Selecting a different test profile and
generating again refreshes the publication fields from the original expressions.

Metadata uses the existing single-expression evaluator (Symfony first, JavaScript
fallback), not the full document/include pipeline. This avoids recursive metadata
loading. Invalid expressions stop publishing with an error.

Publishing reloads the selected YAML, refreshes the runtime publication fields,
and sends a resolved YAML copy for the generated RMarkdown front matter. It does
not save the resolved values back to the author's YAML. Nested publishing
settings, including LaTeX commands and cover configuration, remain unchanged.

### Manual Loading (Advanced)
For custom workflows, you can manually load publication metadata:

```javascript
// Load metadata for a specific publication
await loadPublicationMetadata('MyPublication');

// Initialize with default values
initializeDefaultPublicationMetadata();
```

## Architecture Notes

- **Unified Evaluation**: Publication metadata works in both Symfony (primary) and JavaScript (fallback) contexts
- **No Conflicts**: The `pub_` prefix prevents naming collisions with profile fields
- **Consistent Access**: Same expression syntax as profile variables (`{field_name}`)
- **Auto-sync**: Changes to YAML file are reflected when re-loading the publication

## Testing

In Author mode with Developer tools enabled, publication metadata appears in the Template Helper dialog under the "Variables" tab, clearly marked with the `pub_` prefix.

## Default Values

If a YAML file doesn't exist or a field is empty:
- String fields default to empty string (`''`)
- `pub_date` defaults to current date in format: "January 3, 2026"

## Integration Points

Publication metadata is automatically available when:
- Editing templates in the Template Editor
- Testing templates with Test Publish
- Generating documents in Publish mode
- Using the Template Variable Picker (Author mode)
