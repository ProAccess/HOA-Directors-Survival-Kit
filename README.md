# HOA Directors' Survival Kit

The HOA Directors' Survival Kit helps volunteer directors and managers create
practical governance documents tailored to their association. Rather than
offering only a conventional, passive guidance book, it combines reusable
templates, association information, jurisdiction-specific guidance, and AI
assistance to generate documents that can be reviewed and edited as
circumstances change throughout the lifetime of the HOA.

Visit [HOAkit.org](https://hoakit.org/) to use the application.

## How it works

1. Create and validate an association profile.
2. Select a template and create a customized document.
3. Review and edit the document.
4. Publish it in Word, PDF, or HTML and check the result.

Prior to using or distributing, ensure your association's attorney has reviewed and approved it.

## Customization beyond a conventional handbook

- **Intelligent templates:** A library of expressions and functions uses
  profile information and conditions to compose language for an association's
  circumstances. Template authors can build and test their own reusable
  documents.
- **Jurisdiction Context Engine:** Adaptive Topics supply guidance for the
  association's jurisdiction when available, with broader best-practices fallback guidance
  where specific content is not yet available. AI-assisted research and
  drafting support the maintenance of source-grounded guidance, which is
  reviewed before accepted updates are applied.
- **Association governing documents:** The system is linked to AI to search and
  extract relevant provisions from uploaded CC&Rs and Bylaws, and incorporate
  association-specific explanations into generated guidance. PDFs must contain
  readable text; scanned documents need to be made searchable first.

This innovative, AI-enhanced approach helps turn general guidance into useful
starting points for a particular HOA. Generated documents and citations require
human review, including review by qualified legal counsel where appropriate.
The application does not provide legal advice.

## Guides

| Audience                            | Guide template                                                                                                   | Published PDF                                                                                    |
| ----------------------------------- | ---------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------ |
| Homeowners, directors, and managers | [Users Guide](<docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/Users Guide.md>)                   | [PDF](<docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/Users Guide.pdf>)          |
| Template authors                    | [Authors Guide](<docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/Authors Guide.md>)               | [PDF](<docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/Authors Guide.pdf>)        |
| Administrators and operators        | [Administrators Guide](<docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/Administrators Guide.md>) | [PDF](<docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/Administrators Guide.pdf>) |

The guide templates assemble the [guide chapters](docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/).
PDFs are generated snapshots and may need regeneration after source changes.
For engineering references and development documentation, see the
[documentation index](docs_factory/Documentation/README.md).

## Hosting and deployment

Conventional shared hosting generally cannot provide the required software,
permissions, and processing resources. Use a VPS or comparable environment
with control over the application runtime. The supplied Docker deployment
combines PHP and MySQL with Symfony ExpressionLanguage, R/RMarkdown, Pandoc,
TinyTeX/LaTeX, and PDF and image tools such as Ghostscript, librsvg, and qpdf.
AI features also require a configured provider.

See the [Server Deployment Guide](docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/admin/Server_Deployment_Guide.md)
and its [technical reference](docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/admin/Server_Deployment_Technical_Reference.md)
for prerequisites, setup, and operations.
