# Jurisdiction Selector Orientation Maps

This page is a practical orientation aid for two different editors:

- Authors editing template layer content
- Authorized attorneys editing system layer content

Both editors work with the same three selector levels:

1. Specific jurisdiction
2. US default
3. Global default

The same selector applies to both content types:

- Snippets (small reusable text blocks)
- Sections (larger assembled document blocks)

## Author Layer Map (Template Editing)

```mermaid
flowchart LR
    subgraph S[Level Selector Visible to Author]
        L1[Specific jurisdiction]
        L2[US default]
        L3[Global default]
    end

    subgraph SN[Snippets in Author Layer]
        SN1[Snippet set: Specific jurisdiction]
        SN2[Snippet set: US default]
        SN3[Snippet set: Global default]
    end

    subgraph SE[Sections in Author Layer]
        SE1[Section set: Specific jurisdiction]
        SE2[Section set: US default]
        SE3[Section set: Global default]
    end

    L1 --> SN1
    L2 --> SN2
    L3 --> SN3

    L1 --> SE1
    L2 --> SE2
    L3 --> SE3

    SN1 --> E1[Effective template output]
    SN2 --> E1
    SN3 --> E1
    SE1 --> E1
    SE2 --> E1
    SE3 --> E1

    N1[Author chooses one level at a time\nand edits snippets or sections for that level]
    N1 -.guidance.-> S
```

### Author Reading Notes

| Selector Level | What author edits | Typical use |
| --- | --- | --- |
| Specific jurisdiction | Snippets and sections scoped to one jurisdiction | Override defaults when local law/practice differs |
| US default | Shared baseline snippets and sections for US contexts | Common language used by many jurisdictions |
| Global default | Most general fallback snippets and sections | Universal starter content when nothing else is defined |

## Attorney/System Layer Map (System Editing)

```mermaid
flowchart LR
    subgraph S2[Level Selector Visible to Authorized Attorney]
        A1[Specific jurisdiction]
        A2[US default]
        A3[Global default]
    end

    subgraph ASN[Snippets in System Layer]
        ASN1[System snippet set: Specific jurisdiction]
        ASN2[System snippet set: US default]
        ASN3[System snippet set: Global default]
    end

    subgraph ASE[Sections in System Layer]
        ASE1[System section set: Specific jurisdiction]
        ASE2[System section set: US default]
        ASE3[System section set: Global default]
    end

    A1 --> ASN1
    A2 --> ASN2
    A3 --> ASN3

    A1 --> ASE1
    A2 --> ASE2
    A3 --> ASE3

    ASN1 --> E2[Effective system-layer output]
    ASN2 --> E2
    ASN3 --> E2
    ASE1 --> E2
    ASE2 --> E2
    ASE3 --> E2

    N2[Authorized attorney chooses one level at a time\nand edits system snippets or system sections for that level]
    N2 -.guidance.-> S2
```

### Attorney Reading Notes

| Selector Level | What attorney edits | Typical use |
| --- | --- | --- |
| Specific jurisdiction | System snippets and sections for one jurisdiction | Jurisdiction-specific legal language maintenance |
| US default | Shared US-level system text | Cross-jurisdiction legal baseline updates |
| Global default | Universal system fallback text | Platform-wide legal baseline where no jurisdiction/default override exists |

## Quick Mental Model

Use the same process in both maps:

1. Pick one selector level.
2. Choose content type (snippet or section).
3. Edit only within that level and type.
4. Repeat at another level only when you intend a broader or narrower override.
