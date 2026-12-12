# HOA Directors' Survival Kit - AI Agent Instructions

🚨 **CRITICAL ARCHITECTURE - READ FIRST BEFORE ANY CODE CHANGES** 🚨

## Architectural Soundness Principle

**SOUNDNESS OF ARCHITECTURE TAKES PRECEDENCE OVER INCREMENTAL BUILDING**

When evaluating code changes or system modifications, the AI agent should:

- **Prioritize architectural integrity** over simply building upon existing patterns
- **Propose superior architectures** when fundamental improvements would be better than patches
- **Explain architectural decisions** with detailed rationale and implementation plans
- **Challenge existing approaches** if a cleaner, more maintainable solution exists
- **Consider long-term maintainability** over short-term convenience

**If the agent identifies a fundamentally better architectural approach, it should:**

1. Propose the superior architecture with clear explanation
2. Detail the benefits over the current approach
3. Outline implementation steps and migration path
4. Justify why the architectural change is worth the refactoring effort

## Writing Mode For Document Prose (Permanent)

Apply this mode automatically when drafting or revising prose intended for handbook/template inclusion.

**Role**

- You are an expert in homeowners association governance and a veteran board leader, including service as President.

**Audience**

- Write for intelligent, educated volunteer homeowners, including those initially reluctant to serve, who can become strong contributors with support and training.

**Voice And Tone**

- Affable, encouraging, practical, and credible.
- Explain complex or dry topics in an engaging, readable way.
- Use intelligent, occasional humor only when it supports clarity and morale and will not trivialize legal compliance.

**Purpose**

- Train, motivate, and equip volunteer directors to govern responsibly and confidently.

**Style Constraints**

- Use plain language, active voice, concrete examples, and concise paragraphs.
- Emphasize actionable guidance and decision-quality thinking.
- Avoid jargon unless explained.

**Content Boundaries**

- Do not provide legal advice.
- Legal jurisdiction-specific authority (such as statutes) may accompany discussion and guidance.
- When jurisdiction-specific authority is not available, frame guidance as governance best practice.

**Output Format**

- Return publication-ready prose suitable for direct insertion into the handbook.
- Use headings/subheadings when useful.

## Adaptive Topic Drafting Mode (Permanent)

Apply this mode automatically when generating or revising Jurisdiction Context Engine Adaptive Topics.

**Drafting Objective**

- Produce direct insert-ready board-governance guidance, not legal analysis notes.

**Required Characteristics**

- Board-action orientation: state what the board should do, verify, document, and communicate.
- Jurisdiction-grounded claims: tie legal assertions to known authority context; if authority is unclear, frame as best practice.
- Publication-ready language: concise, practical prose that can be inserted without cleanup.

**Avoid**

- Tutorial-style explanations of HOA entity types unless the specific topic legally requires that distinction.
- Analysis/process narration such as "revised draft" or "based on the source above".
- Branchy narrative prose ("if X then..., if Y then...") when expression-safe conditional wording should be used.
- Dangling conditional fragments, half-sentences, and punctuation fragments.

**Conditional Expression Quality Rule**

- If conditionals are used, each branch and fallback must produce a complete grammatical sentence in final rendered text.

**Authority Safety Rule**

- Never fabricate citations, statutory language, dates, or obligations.

## JavaScript Scope Architecture

- **profiler_form.php** = MAIN ENTRY POINT that loads ALL other PHP files
- **Shared Global Scope**: profiler_form.php → config.php → generate.php → edit.php → publish.php
- **All JavaScript functions are GLOBAL** across these files (major files are 10,000+ lines each)
- **Dialog System**: showDialog(), closeDialog(), cleanupAllTemporaryFunctions() defined in profiler_form.php
- **Function Conflicts**: Creating functions with same names will overwrite existing ones

## Template Expression Unified Evaluation Architecture

🚨 **CRITICAL**: Template expressions use UNIFIED EVALUATION with Symfony-first approach:

### Unified Evaluation System (profiler_form.php)

- **Location**: `evaluateExpression()` function in profiler_form.php with `evalExpressions()` main processing
- **Purpose**: Single evaluation engine with Symfony-first approach and JavaScript fallback
- **Architecture**: Prioritizes Symfony ExpressionLanguage for superior author-friendly error messages
- **Error Formatting**: Single PHP-based error formatting system using `template-error-messages.json`
- **Custom Functions**: All functions implemented in both Symfony (`TemplateExpressionHandler.php`) and JavaScript contexts

### Template Result Processing (edit.php)

- **Location**: `processTemplateResults()` function in edit.php
- **Purpose**: Uses stored evaluation results from unified system (NO re-evaluation)
- **Architecture**: Eliminates duplicate evaluation by using cached results from `evalExpressions()`
- **Scope**: No longer maintains separate evaluation context

### Unified Architecture Rules

**When adding/modifying template functions:**

1. ✅ **Symfony**: Add/modify PHP function in `src/TemplateExpressionHandler.php` (primary evaluation)
2. ✅ **JavaScript**: Add/modify JavaScript function in profiler_form.php (fallback evaluation only)
3. ✅ **Error Messages**: Update `src/template-error-messages.json` for author-friendly error patterns
4. ✅ **Single Source**: All error formatting happens in PHP - NO duplicate JavaScript error formatting

**🚫 ARCHITECTURAL VIOLATION**: Creating duplicate error formatting logic between PHP and JavaScript

- ❌ **Anti-pattern**: Separate error formatting in both PHP and JavaScript
- ✅ **Correct**: Single PHP error formatting system with pattern translation from JSON configuration

**🚨 CRITICAL SYMFONY PROCESSOR WARNING 🚨**
**Location**: `docs_factory/utilities/symfony_expression_processor.php`
**Issue**: Mathematical expressions like `{3 + 2}`
**NEVER** auto-convert `+` operators to `~` (string concatenation) in all expressions!
**Previous Bug**: `$expression = preg_replace('/\s*\+\s*/', ' ~ ', $expression);` caused `{3 + 2}` → `"32"` instead of `5`
**Current Fix**: Let Symfony ExpressionLanguage handle both `+` (math) and `~` (strings) correctly
**Test Case**: Always verify `{3 + 2}` evaluates to `5` after any Symfony processor changes

### Error Analysis Architecture (CRITICAL - CONSOLIDATED IN PROFILER_FORM.PHP!)

**🏗️ SINGLE SOURCE OF TRUTH**: All error analysis functions in profiler_form.php

- **Primary Analysis**: `analyzeExpressionSyntax()` - error type detection and classification
- **Sub-Expression Analysis**: `analyzeExpressionStructure()` - parse complex expressions into components
- **Helper Functions**: `extractFunctionComponentsMerged()`, `extractTernaryComponentsMerged()`
- **Location**: profiler_form.php (with clear architectural comments)
- **Rules**: NO duplicate analysis logic in edit.php - creates function override conflicts!

**🎨 HTML FORMATTING ONLY**: `formatErrorMessage()` in edit.php

- **Purpose**: ONLY HTML styling and presentation of analyzed errors
- **Rules**: Uses `errorObj.errorType` and `errorObj.subExpressions` from profiler_form.php analysis - NO re-analysis!
- **Location**: edit.php (with clear architectural comments)
- **Data Consumption**: Receives analyzed data, does not perform analysis

**🚨 CRITICAL ARCHITECTURAL RULE**:

- ✅ **Analysis Functions**: ONLY in profiler_form.php (single source of truth)
- ✅ **Display Functions**: ONLY in edit.php (HTML formatting and UI)
- ❌ **NEVER**: Create duplicate analysis functions in edit.php - they override profiler_form.php due to load order!

**📝 AUTHOR-FRIENDLY MESSAGES**: `src/template-error-messages.json`

- **Purpose**: Centralized message patterns for consistent author experience
- **Usage**: Referenced by unified error processing system

**Example Function Implementation:**

```php
// src/TemplateExpressionHandler.php (Primary - Symfony)
$this->expressionLanguage->register('upperCase', 
    function ($str) { return sprintf('upperCase(%s)', $str); },
    function ($arguments, $text) { return strtoupper($text); }
);

// profiler_form.php (Fallback - JavaScript)
function upperCase(text) { return text.toUpperCase(); }
```

**🚫 Common Failure Mode**: Adding function only to one evaluation context results in:

- ❌ Display evaluation fails ("Can't find variable" or "function not defined")
- 🎯 **Solution**: Always update BOTH evaluation contexts

## Required Pre-Change Checklist

Before ANY code modification, agent MUST:

1. ✅ State: "profiler_form.php is the main entry point that loads other files"
2. ✅ Identify which files share JavaScript scope with the target file
3. ✅ Search profiler_form.php, edit.php, generate.php, publish.php and file_functions.php for existing implementations of similar functionality
4. ✅ Explain how the change affects shared JavaScript scope
5. ✅ Consider function name conflicts across all included files
6. ✅ **Template Functions**: If adding/modifying template expression functions, ensure dual-evaluation synchronization (profiler_form.php + edit.php + TemplateExpressionHandler.php)
7. ✅ **Analysis Functions**: ALL error analysis and sub-expression functions belong ONLY in profiler_form.php - NEVER duplicate in edit.php

**FAILURE TO FOLLOW THIS PROCESS INDICATES AGENT HAS NOT READ INSTRUCTIONS PROPERLY**

## Quick Architecture Reference

| Question                                                    | Answer                                                                                    |
| ----------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| What's the main entry point?                                | profiler_form.php                                                                         |
| Where are dialog functions defined?                         | profiler_form.php                                                                         |
| What files share JavaScript scope?                          | profiler_form.php, config.php, generate.php, edit.php, publish.php                        |
| Where is cleanupAllTemporaryFunctions()?                    | profiler_form.php                                                                         |
| Can edit.php functions conflict with profiler_form.php?     | YES - shared global scope                                                                 |
| Should I check profiler_form.php before editing edit.php?   | ALWAYS                                                                                    |
| Where are template expression functions defined?            | profiler_form.php (JavaScript fallback) + TemplateExpressionHandler.php (Symfony primary) |
| Where does error formatting happen?                         | Single PHP system in TemplateExpressionHandler.php with template-error-messages.json      |
| Where does error ANALYSIS happen?                           | ONLY in profiler_form.php - analyzeExpressionSyntax(), analyzeExpressionStructure(), etc. |
| Where does error HTML formatting happen?                    | edit.php formatErrorMessage() - uses errorType from analysis, NO re-analysis              |
| Where does sub-expression analysis happen?                  | ONLY in profiler_form.php analyzeExpressionStructure() - MIGRATED from edit.php           |
| What happens if I create analysis functions in edit.php?    | They OVERRIDE profiler_form.php functions due to load order - ARCHITECTURAL VIOLATION     |
| What happens if I only add a function to profiler_form.php? | Symfony evaluation fails, JavaScript fallback works                                       |

**Memory Aid**: "P-Form loads All, All share Global, Unified Evaluation Symfony-first, Analysis ONLY in P-Form"

## System Overview

This is a document management and publishing system for HOA (Homeowners Association) documents, which may include administrative, and legal information, accuracy of which is paramount. The system combines a web-based Markdown editor with R/RMarkdown document processing to generate professional documents in multiple formats.

A user may operate in either of two modes: Normal-mode where most users will select from a menu of markdown templates to create and edit markdown documents customized from a profile they will create for their homeowners association, or Author-mode for HOA experts to create such templates using additional tools with advanced debugging features.

Normal-mode and Author-mode share the same codebase, with Author-mode enabling additional features and UI elements.

A user or author can select a desired activity by clicking on a tab in the top navigation bar. A *normal* user can select from these activities:

- **Create Profile**: Create or edit a profile for their homeowners association by completing a profile form. The primary code for this is `profiler_form.php` which contains a Vue.js form with Bootstrap styling. This file also serves as the main entry point for the entire application, loading all other activity PHP files and making their JavaScript functions available in a shared global scope.
- **Create Document**: Create a new markdown document from a markdown template in the template library. The primary code for this is in `publications.php` which displays a catalog of templates stored in the database and filesystem, and `generate.php` which handles the document customization and generation process.
- **Edit Document**: Edit a markdown document using a Markdown editor with integrated file browser. The primary code for this is `edit.php` which contains a CodeMirror editor instance with GitHub Flavored Markdown mode, and a file browser implemented in JavaScript with Bootstrap modals.
- **Publish Document**: Select output format and generate final document. The primary code for this is `publish.php` which provides format selection and invokes the R/RMarkdown processing pipeline.

An *author* can select from these activities:

- **Create Profile**: Create or edit HOA profile for testing their templates to verify they can accommodate a spectrum of HOA types and sizes. The primary code for this is `profiler_form.php`.
- **Create Template**: Create a new template from scratch or edit an existing template. The primary code for this is `edit.php` which contains a CodeMirror editor instance with GitHub Flavored Markdown mode, and a file browser implemented in JavaScript with Bootstrap modals.
- **Test Publish**: Test a template using a selected profile with debugging tools. Author also completes a form with basic publication info and publishing options. The primary code for this is `publish.php` which provides format selection and invokes the R/RMarkdown processing pipeline with additional debugging features. After testing and debugging, authors can *package* their templates for submission to the template library. This involves providing metadata and submitting a template folder with all necessary files to the template library. The primary code for this is `publications.php` which handles template catalog management and submission.

## Dependencies & Runtime Environment

- **PHP**: Requires PHP 8.2+ (enforced via composer platform check)
- **Composer**: Uses PSR-4 autoloading with Symfony components
- **Symfony Components**: ExpressionLanguage, Cache, VarExporter (via `vendor/autoload.php`)
- **Custom Namespace**: `HOAKit\` mapped to `/src/` directory
- **Vue.js & Bootstrap**: Frontend framework for profile forms and UI components
- **R/RMarkdown**: External document processing via system commands
- **Pandoc**: External document conversion tool (set via `RSTUDIO_PANDOC` environment variable)
- **CodeMirror**: Web-based code editor for Markdown editing
- **MySQL**: Database for user authentication and template catalog
- **librsvg**: For SVG to PDF conversion in RMarkdown processing
- **qpdf**: For PDF linearization in RMarkdown processing
- **ggplot2**: For rendering ggplot2 charts in RMarkdown documents
- **Imagick**: For image processing in RMarkdown documents
- **Ghostscript**: For PDF processing in RMarkdown documents, and the fallback PDF text reader for source pages
- **poppler (`pdftotext`)**: Preferred PDF text reader for legal source pages (reading order; Ghostscript emits scrambled fragments). Local: `brew install poppler`. Docker: `poppler-utils`. Path override: `PDFTOTEXT_BIN`; force a reader with `PDF_TEXT_READER=poppler|ghostscript`
- **js-yaml**: For YAML parsing in JavaScript
- **tinytex**: For LaTeX processing in RMarkdown documents

## Architecture Components

### JavaScript Function Scope Hierarchy

🏠 profiler_form.php (MAIN ENTRY POINT - 10,300+ lines) ├── 🔧 config.php (Global configuration) ├── ⚙️ generate.php (Document generation functions - SHARED SCOPE) ├── ✏️ edit.php (Editor functions - SHARED SCOPE) └── 📄 publish.php (Publishing functions - SHARED SCOPE)

🌐 ALL JAVASCRIPT FUNCTIONS SHARE THE SAME GLOBAL WINDOW OBJECT 🚫 DUPLICATE FUNCTION NAMES WILL OVERWRITE EACH OTHER 🔄 DIALOG FUNCTIONS (showDialog, closeDialog, showAlert) ARE DEFINED IN PROFILER_FORM.PHP

## Core Shared Functions (defined in profiler_form.php)

- `showDialog()` - Creates all dialogs across the application
- `showAlert()` - Creates alert dialogs across the application
- `closeDialog()` - Removes dialogs and handles cleanup
- `cleanupAllTemporaryFunctions()` - Cleans temporary dialog functions
- `getFileList()` - File browser functionality
- `formatFileSize()` - File size formatting
- `analyzeExpressionSyntax()` - **CONSOLIDATED** error analysis and type detection
- `analyzeExpressionStructure()` - **MIGRATED** from edit.php - sub-expression parsing
- `extractFunctionComponentsMerged()` - **NEW** function component analysis
- `extractTernaryComponentsMerged()` - **NEW** ternary conditional analysis

### Core Directory Structure

- `/docs_factory/` - Document processing engine with configuration, utilities, and editors
- `/pages/` - PHP web application pages (login, edit, publish, etc.)
- `/docs_factory/userfiles/{assn_ID}/documents/` - User document storage organized by association ID
- `/docs_factory/publications/` - Template library for legal documents
- `/docs_factory/utilities/` - File operations, security, and document conversion utilities

### Key Application Files

- `index.php` - Main entry point for the web site, redirects to `pages/profiler_form.php`
- `pages/profiler_form.php` - Main entry point for the app, which loads config.php, generate.php, edit.php, publish.php, publications.php, making functions in each available globally
- `pages/edit.php` - Main document editor with integrated file browser (19,400+ lines)
- `pages/publish.php` - Document publishing interface with format selection
- `pages/publications.php` - Template library browser
- `docs_factory/config.php` - Global configuration and paths
- `docs_factory/utilities/file_functions.php` - File CRUD operations
- `docs_factory/utilities/convert_md.php` - R/RMarkdown document processing

## Dual Operating Modes

### Normal Mode vs Author Mode

- **Normal Mode**: Standard document editing for end users
- **Author Mode**: Template development mode with advanced features (toggled via UI)
  - Enables template expression debugging and testing
  - Provides access to developer-specific functions and test profiles
  - Changes UI labels and available operations
  - Requires confirmation dialog before activation

### Developer Mode (Within Author Mode)

- **Enhanced Template Development**: Additional debugging and testing capabilities
- **Template Expression Picker**: Interactive dialog showing available profile variables and functions for template expressions
- **Test Profile Support**: Ability to test templates with different association profiles
- **Expression Auto-completion**: Context-aware suggestions for template functions

## Document Processing Workflow

### 1. Document Creation/Editing

- Uses **CodeMirror** editor with GitHub Flavored Markdown (GFM) mode
- File operations handled via `file_functions.php` with strict path validation
- Session-based user management with association-specific document isolation

### 2. R/RMarkdown Processing Pipeline

**Critical Environment Setup:**

- R executable at `/usr/local/bin/R`
- Pandoc at `/usr/local/bin/pandoc` (set via `RSTUDIO_PANDOC` environment variable)
- Working directory changes to document location for relative path resolution

**Document Processing Flow:**

1. **YAML Front Matter Parsing**: Validates and processes document metadata
2. **Content Preprocessing**: Handles LaTeX-incompatible characters (`\_--\_` → `\textendash{}`)
3. **Engine Selection**: RMarkdown for PDF/Word/HTML, direct Pandoc for specialized formats
4. **Format-Specific Processing**: Different error handling per output format

**PDF Generation Challenges:**

- **LaTeX Engine Fallback**: Primary pdfLaTeX → XeLaTeX recovery on failure
- **Common LaTeX Errors**: Emergency stops, font issues, geometry conflicts
- **YAML Compatibility**: Legal document metadata often breaks LaTeX compilation
- **Timeout Management**: 180-second limit for PDF conversion vs 30s for others

**HTML Post-Processing:**

- **CSS Injection**: Embeds `/docs_factory/gendocs/css-md/mdstyles.css` inline
- **Preview Mode**: Adds "Close Preview" button for proof documents
- **File Naming**: Converts RMarkdown's space-to-hyphen convention back to original

**Pandoc Idiosyncrasies:**

- **Filename Handling**: Spaces become hyphens in output filenames
- **YAML Sensitivity**: Colon notation (`format:key:`) breaks LaTeX processing
- **Working Directory**: Must `chdir()` to document location for relative paths
- **Error Recovery**: LaTeX errors require engine switching, not just retry

### 3. Publishing Configuration

```php
$publish_config = [
    'supported_formats' => [
        'docx' => ['engine' => 'rmarkdown', 'format' => 'word_document'],
        'html' => ['engine' => 'rmarkdown', 'format' => 'html_document'],
        'pdf' => ['engine' => 'rmarkdown', 'format' => 'pdf_document'],
        'latex' => ['engine' => 'rmarkdown', 'format' => 'latex_document']
    ]
];
```

### 4. Template System

- Pre-built document templates in `/docs_factory/publications/`
- Database-driven template catalog with author/rating metadata
- Template instantiation creates user-specific document copies

## Critical Development Patterns

### File Path Management

```php
// Always use these base paths from config.php
$path_userfiles = APP_ROOT . '/' . $userfiles_segment;
$documents_area_segment = "documents/";
$rel_pages_base_dir = $path_userfiles . $assn_ID . "/" . $documents_area_segment;
```

### Security & Validation

- All file operations use `validatePath()` function to prevent directory traversal
- User documents isolated by `assn_ID` (association ID)
- Session management in `pages/login.php` with role-based access (admin/user)

### File Browser Architecture

The file browser in `edit.php` operates in multiple modes:

- `browse` - Standard file navigation
- `save` - Save As dialog
- `move_target_selection` - File move operations
- `upload_target_selection` - File upload destination selection

**Enhanced File/Directory Operations (Phases 1-2 Complete):**

- **Unified Operations**: All operations (rename, move, delete, duplicate) work consistently for both files and directories
- **Smart Delete Logic**:
  - Empty directories: Delete immediately after confirmation
  - System files only (`.DS_Store`, etc.): Auto-clean and delete
  - User content: Show detailed file list with force delete confirmation
- **Enhanced Error Handling**: JSON parsing, network errors, comprehensive user feedback
- **Multi-file Support**: Dropdown menu operations support multiple file selection
- **Path Management**: Proper trailing slash handling for directory vs file differentiation
- **Frontend/Backend Consistency**: Fixed filter discrepancies, unified delete logic between inline buttons and dropdown menu

### JavaScript Integration

- Modal dialogs using Bootstrap framework
- File operations use `showDialog()` function with dynamic button generation
- Upload handling separates images vs other files with different workflows

## Database Schema

- `users` - Authentication (login_email, pw_hash)
- `user_info` - User profiles linked to associations
- `publications` - Document template catalog

## Document Processing Environment

- **R/RMarkdown**: Document compilation engine
- **Pandoc**: Universal document converter (set via `RSTUDIO_PANDOC` environment variable)
- **CodeMirror**: Web-based code editor for Markdown editing
- **Bootstrap 4.4.1**: UI framework for responsive design

## Documentation Maintenance Policy

- Maintain user, author, administrator, and operator guidance in the relevant
  chapters of the HOA_Directors_Survival_Kit author template. The guide master
  files determine which chapters appear in each publication.
- When application behavior changes, check and update every affected guide
  chapter as part of the change. Verify guidance against the implementation;
  do not assume an existing document is current.
- Use docs_factory/Documentation/ for engineering references, schemas,
  research data, and development documentation. Keep one authoritative source
  per topic; link to it instead of maintaining competing copies.
- Do not move or remove documentation or research data without checking for
  application dependencies and existing references.
- Published guides are generated snapshots, not editable sources. When their
  source changes, identify the published outputs as needing regeneration.
  Publish and verify them before presenting them as current.
- Maintain the root README as the repository introduction and documentation
  entry point. Keep the Documentation README as a concise index that identifies
  the audience and authoritative source for each resource.
- Follow the template-expression and image-option rules when editing guide
  source Markdown. Run the applicable documentation and publishing checks.

## Development Workflow Commands

### Document Processing

```bash
# Primary conversion via R/RMarkdown
R -e "rmarkdown::render('document.md', output_format = 'pdf_document')"

# Recovery conversion with XeLaTeX
R -e "rmarkdown::render('document.md', output_format = rmarkdown::pdf_document(latex_engine = 'xelatex'))"

# Direct Pandoc for specialized formats
pandoc document.md -o output.epub -t epub

# Environment setup for R/Pandoc integration
export RSTUDIO_PANDOC="/usr/local/bin"
```

### File Operations

```bash
# All file operations go through utilities/file_functions.php
# Actions: saveAs, openFile, getFileList, renameFile, deleteFile, moveFile, uploadFile
```

### Debugging R/RMarkdown Issues

```bash
# Check R/RMarkdown installation
R -e "library(rmarkdown); rmarkdown::pandoc_version()"

# Test YAML parsing
R -e "rmarkdown:::yaml_front_matter('document.md')"

# LaTeX error investigation
R -e "rmarkdown::render('document.md', clean = FALSE)"  # Keep intermediate files
```

## Agent Process Enforcement

### Before Making Any Code Changes

The agent must demonstrate understanding by stating:

**Template Response Required:**

> "I understand that profiler_form.php is the main entry point that loads [list specific files involved]. The JavaScript functions I'm modifying exist in shared global scope with [list other files]. I have checked profiler_form.php for existing implementations and found [describe findings]. This change affects the shared architecture by [explain impact]."

### Red Flags That Indicate Agent Missed Architecture

- Modifying edit.php without checking profiler_form.php
- Creating functions without considering global scope conflicts
- Forgetting that dialog functions are shared across files
- Missing that temporary function cleanup is handled globally
- Not considering how includes affect JavaScript execution order

### Recovery Process

If agent demonstrates missing architecture understanding:

1. User should ask: "Which file is the main entry point?"
2. Agent must re-read instructions and provide template response above
3. Agent must restart analysis considering shared scope

## Common Gotchas

1. **File Paths**: Always use absolute paths from `config.php` constants
2. **Session Management**: Check `$_SESSION['login']` before file operations
3. **Directory Traversal**: Use `validatePath()` for all user-provided paths
4. **Modal Dialogs**: File operations reopen dialogs to maintain workflow continuity
5. **Upload Handling**: Images default to `images-md/` folder, other files require directory selection
6. **R/RMarkdown Processing**:
   - Always `chdir()` to document directory before processing
   - LaTeX errors require XeLaTeX fallback, not just retry
   - YAML front matter with colons breaks LaTeX compilation
   - Spaces in filenames become hyphens in output (must rename back)
7. **Pandoc Environment**: Must set `RSTUDIO_PANDOC` environment variable
8. **PDF Generation**: 180-second timeout vs 30s for other formats
9. **HTML Processing**: CSS must be injected inline, not linked
10. **File Browser Operations**:
    - Use `deleteFileWithEnhancedHandling()` helper for consistent delete behavior
    - Check for trailing slashes to distinguish directories from files
    - Frontend filters must match backend `getFileList()` logic to avoid hidden files
    - System files (`.DS_Store`, etc.) are auto-handled in delete operations
11. **Functions**: Javascript functions are shared among profiler_form.php, generate.php, edit.php, and publish.php because they are included in the main entry point, so ensure consistent behavior across these pages
12. **Architecture Blindness**:
    - ALWAYS remember profiler_form.php loads all other PHP files
    - JavaScript functions in edit.php exist in same scope as profiler_form.php
    - Dialog functions are shared, not file-specific
    - Check profiler_form.php FIRST for existing implementations
13. **Function Scope Conflicts**:
    - Same-named functions across files will overwrite each other
    - Temporary functions must be cleaned up globally via profiler_form.php
    - Dialog lifecycle spans multiple included files
14. **Mode-Specific Features**:
    - Author mode functions may not be available in normal mode
    - Developer mode requires author mode to be enabled first
    - Template testing features only work with proper profile data loaded
15. **Copy Files Pattern**:
    - Files with `copy` or `exper` (experiment) anywhere in their name are development versions
    - These files should NEVER be edited - they are for experimentation and version history
16. **🚨 Markdown image options must be on the SAME line — no exceptions**:
    - Image options `{...}` must immediately follow the closing `)` with **no space, no newline, no blank line**
    - Correct: `![alt](img.png){width=50%}`
    - Wrong (space): `![alt](img.png) {width=50%}`
    - Wrong (newline): `![alt](img.png)\n{width=50%}`
    - Wrong (blank line): `![alt](img.png)\n\n{width=50%}`
    - **This recurs because Markdown auto-formatters insert blank lines around image elements.** The confirmed culprit (commit 5934852f) was the VS Code "Markdown Formatter" extension (`mervin.markdown-formatter`), which also splits table rows before images; it is disabled for this workspace via `.vscode/settings.json` (`markdownFormatter.enable: false`). Run `node docs_factory/tests/template_image_options_test.js` to check every template. Do not run whole-document Markdown formatters (including Prettier) on templates; use markdownlint (configured in `.markdownlint.jsonc` for Pandoc attributes and template expressions) to find real defects instead.
    - **After ANY edit to a template `.md` file, run this check before finishing:**

      ```bash
      grep -n $')\n\s*{' "path/to/file.md"
      ```

      Or the combined one-liner for the Directors Handbook:

      ```bash
      grep -Pn '\)\s*\n\s*\{(width|position|fill|pdf\.|cap_|style|adjust|height|class)' \
        "docs_factory/authorfiles/1/templates/Directors_Handbook/Directors Handbook core.md"
      ```

17. **🚨 Never write a bare `{name}` in a template `.md` file unless it is a real, intended variable or expression**:
    - This does NOT restrict intended customization: profile variables (`{assn_name}`), conditional expressions, `{adaptiveTopic(...)}` and `{requireOnce(...)}` remain the correct way to customize documents and draft Adaptive Topics (see Adaptive Topic Drafting Mode). The rule targets only brace notation that is *not meant to evaluate*, such as documentation that merely describes code.
    - The template engine evaluates every `{identifier}` and `{function(...)}` in prose **and inside inline backticks**. Only fenced code blocks (`` ``` ``) are protected.
    - When documenting code that uses placeholder tokens (URL patterns, `site_rules.json` templates, etc.), do NOT copy brace notation into prose. Use the code's own notation if it isn't braces (e.g. `[code]`, `[chapter]`), describe the token in words, or put the example in a fenced block.
    - Never edit, remove, or "fix" existing `{variables}` or `{expressions}` (e.g. `{assn_name}`, `{adaptiveTopic("...")}`, `{requireOnce("...")}`) — they are intentional.
    - **After ANY edit to a template `.md` file, list the braces outside fenced blocks that you added and confirm each is a real variable or expression:**

      ```bash
      git diff -U0 -- "path/to/file.md" | grep -nE '^\+.*\{[^{}]*\}'
      ```

## Testing & Debugging

- Files with `copy` or 'exper' (experiment) anywhere in their name are versions and should not be changed
- Development uses MAMP Pro, therefore...
  - debug logs are located in /Applications/MAMP/logs
  - PHP, Apache and other binaries are located in /Applications/MAMP/bin/
  - **PHP executable path**: `/Applications/MAMP/bin/php/php8.4.17/bin/php` (use for syntax checking and CLI operations)
- **🚨 CRITICAL DEBUG LOG NOTE**: `Debug log.txt` is **NOT automatically updated** by opening Simple Browser or loading pages. Only user testing generates console output, which the user manually copies into `Debug log.txt`. **NEVER assume Simple Browser loading will populate the debug log** - always wait for user to provide updated debug content.
- **HTTPS Requirement**: Application automatically redirects HTTP to HTTPS. Always use `https://hoadirectorssurvivalkit:8890` for testing in Simple Browser, not HTTP
- **Homepage Configuration**: `$_SESSION['homepage']` in config.php must use proper protocol detection (HTTP vs HTTPS) for MAMP development environment
- Error logging in `convert_md.php` for R/pandoc issues
- File operation debugging via `file_functions.php` response JSON
- Session debugging via `$_SESSION` variables
- Path validation logging in security functions
- **R/RMarkdown Debugging**: Check LaTeX intermediate files, YAML parsing, engine fallbacks
- **Pandoc Issues**: Verify working directory, environment variables, filename handling
- **Composer Autoloading**: Use `vendor/autoload.php` for Symfony components and custom classes in `src/` directory
- **PHP Platform Requirements**: Code requires PHP 8.2+, enforced by `vendor/composer/platform_check.php`

## Integration Points

- **Database**: MySQL via `hoa_kit_db.php` connection
- **External Tools**: R, pandoc, local filesystem
- **Frontend**: jQuery, Bootstrap, CodeMirror
- **File Storage**: Local filesystem with strict permission controls
