<!-- GENERATED FILE - DO NOT EDIT HERE.
     Canonical source: docs_factory/Documentation/author_guide/appendices/A1_Jurisdiction_Author_System_Layers.md
     Regenerate: php docs_factory/utilities/sync_guides_to_templates.php -->

# Jurisdiction and Author/System Layers - Quick Diagram

This one-page map is meant for new contributors. It separates two often-confused stacks:

- legal authority layers (what controls decisions), and
- author/system layers (where work is authored, tested, and published).

## Layer Diagram

```mermaid
flowchart TD
    subgraph A[Authority Stack - Highest to Lowest]
        A1[Federal law]
        A2[State statutes]
        A3[County and city ordinances]
        A4[Recorded HOA governing docs\nCC&Rs and Bylaws]
        A5[Board-adopted rules and standards]
        A6[Handbooks, policies, procedures]
        A1 --> A2 --> A3 --> A4 --> A5 --> A6
    end

    subgraph B[Author and System Stack - Draft to Delivery]
        B1[authorfiles\nAuthor working templates]
        B2[Test Publish\nAuthor mode validation and conversion]
        B3[publications/authors\nPublished template catalog source]
        B4[userfiles\nUser-instantiated copies and edits]
        B5[Final output\nDOCX, PDF, HTML exports]
        B1 --> B2 --> B3 --> B4 --> B5
    end

    B2 -.uses.-> C1[profiler_form.php\nmain entry point]
    B2 -.uses.-> C2[publish.php\npublish UI and properties]
    B2 -.calls.-> C3[convert_md.php\nR and Pandoc conversion]
```

## Object Notes

| Object | What it controls | Practical note |
| --- | --- | --- |
| Federal law | Highest-level legal constraints | Rarely HOA-specific, but always preempts lower layers. |
| State statutes | Core HOA operating law | Most day-to-day legal obligations come from here. |
| County/city ordinances | Local requirements | Can affect enforcement, safety, permits, and operations. |
| CC&Rs and Bylaws | Recorded contract and governance rules | Must align with higher law; board cannot ignore these. |
| Board rules/standards | Operational behavior and architecture standards | Must be reasonable, published, and consistently enforced. |
| Handbooks/policies | Implementation guidance | Useful and important, but subordinate to all higher layers. |
| authorfiles | Author drafting workspace | Where templates and support files are actively developed. |
| Test Publish | Validation and conversion test stage | Catches expression, YAML, and formatting issues before release. |
| publications/authors | Published template source | What users pull from when creating documents. |
| userfiles | User-owned document instances | User edits happen here; do not assume these are template sources. |
| convert_md.php | Conversion engine path | Handles RMarkdown/Pandoc execution and filter wiring. |

## Rule of Thumb

When in doubt:

1. Resolve legal conflicts using the Authority Stack (top-down).
2. Resolve file/source confusion using the Author/System Stack (left-to-right).
