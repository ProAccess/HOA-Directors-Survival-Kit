<?php
session_start(); // Ensure session is started
include_once("../docs_factory/config.php"); // Inlude globals;
include_once("../hoa_kit_db.php");  // Include database connection

// Load TemplateExpressionHandler for dynamic metadata evaluation
require_once(__DIR__ . '/../vendor/autoload.php');
require_once(__DIR__ . '/../docs_factory/src/TemplateExpressionHandler.php');
require_once(__DIR__ . '/../docs_factory/utilities/publication_catalog.php');
require_once(__DIR__ . '/../docs_factory/utilities/publication_thumbnails.php');
require_once(__DIR__ . '/../docs_factory/utilities/documentation_guides.php');

use HOAKit\Db;

// Get theme information from URL parameters (passed from JavaScript body class check)
$primaryColor = isset($_GET['primaryColor']) ? urldecode($_GET['primaryColor']) : '#1e3a5f';
$isAuthorMode = hoaIsAuthorMode();

// Build profile data for expression evaluation
// First, try to get profile data from POST data (sent by JavaScript)
$profileData = [];

if (isset($_POST['profileData'])) {
    // Profile data sent via POST from generate.php
    $profileData = json_decode($_POST['profileData'], true);
} elseif (isset($_SESSION['assn_ID']) && $_SESSION['assn_ID']) {
    // Fallback: try to load from profile.json file
    $assn_ID = $_SESSION['assn_ID'];
    $profilePath = $path_userfiles . $assn_ID . '/profile.json';

    if (file_exists($profilePath)) {
        $profileJson = file_get_contents($profilePath);
        $profileObj = json_decode($profileJson, true);

        if ($profileObj && is_array($profileObj)) {
            foreach ($profileObj as $key => $field) {
                if (is_array($field) && isset($field['value'])) {
                    $profileData[$key] = $field['value'];
                } elseif (!is_array($field)) {
                    $profileData[$key] = $field;
                }
            }
        }
    }
}

// Fallback profile data if none loaded
if (empty($profileData)) {
    $profileData = [
        'assn_name' => 'Your Community Association',
        'formal_name' => 'Your Community Association'
    ];
}

// Query to fetch all publications with author information
// Only include enabled publications (pub_enable = 1) from authors with publishing enabled (enable_publishing = 1).
// Each row names its template folder and entry file explicitly (see publication_catalog.php).
$publications = Db::fetchAll(
    "SELECT p.*, u.*, p.pub_filename
     FROM publications p
     JOIN user_info u ON p.pub_author_ID = u.uid
     WHERE p.pub_enable = 1
     AND p.pub_author_withdrawn = 0
     AND u.enable_publishing = 1
     AND p.pub_template_folder IS NOT NULL
     AND p.pub_publication_key IS NOT NULL"
);

// Pass 1: evaluate each entry's text for this profile and resolve its files.
$entries = [];
$specialManifests = [];
foreach ($publications as $row) {
    if (isDocumentationGuideCatalogEntry($row)) continue;
    $pub_id = clean_input($row['pub_id']);
    $pub_title = clean_input($row['pub_title']);
    $pub_subtitle = clean_input($row['pub_subtitle']);

    // Extract author information with new fields
    $name_first = clean_input($row['name_first']);
    $name_last = clean_input($row['name_last']);
    $prefix = clean_input($row['prefix'] ?? '');
    $suffix = clean_input($row['suffix'] ?? '');
    $organization = clean_input($row['organization'] ?? '');
    $position = clean_input($row['position'] ?? '');

    // Build author name with prefix and suffix
    $pub_author = trim(($prefix ? $prefix . ' ' : '') . $name_first . ' ' . $name_last . ($suffix ? ', ' . $suffix : ''));

    $pub_description = $row['pub_description'];

    // Extract author information
    // Use pub_author_ID as the author identifier (author_id column may not exist)
    $author_id = clean_input($row['pub_author_ID']);

    // The catalog row names the template folder and the manifest's entry file
    $template_dir_name = (string)$row['pub_template_folder'];
    $base_pub_filename = (string)$row['pub_filename']; // e.g., "Directors Handbook.md"
    if (!isSafeCatalogFolderName($template_dir_name) || basename($base_pub_filename) !== $base_pub_filename
        || strtolower(pathinfo($base_pub_filename, PATHINFO_EXTENSION)) !== 'md') {
        error_log("publications.php: skipping pub_id {$pub_id} with invalid template folder or entry file");
        continue;
    }

    // Example outputs are named for the entry file
    $example_base = pathinfo($base_pub_filename, PATHINFO_FILENAME); // e.g., "Directors Handbook"
    $link_example_pdf = $example_base . '.pdf';
    $link_example_html = $example_base . '.html';

    if ($isAuthorMode && !empty($author_id)) {
        // Author Mode: Use authorfiles structure with config.php functions
        $template_folder_filesystem_path = getAuthorfilesTemplateBasePath($author_id, $template_dir_name);
        $template_folder_url = getAuthorfilesTemplateBaseUrl($author_id, $template_dir_name);
    } else {
        // Normal Mode: Use publications structure with config.php functions
        $effective_author_id = !empty($author_id) ? $author_id : OUR_AUTHOR_ID;
        $template_folder_filesystem_path = getPubAuthorTemplatePath($effective_author_id, $template_dir_name);
        $template_folder_url = getPubAuthorTemplateUrl($effective_author_id, $template_dir_name);
    }
    $pub_examples_folder_filesystem = $template_folder_filesystem_path . "examples/";
    // For links in HTML, use the URL path
    $pub_examples_folder_url = $template_folder_url . "examples/";


    if (!is_file($template_folder_filesystem_path . $base_pub_filename)) {
        error_log("publications.php: skipping pub_id {$pub_id}; entry file not found: {$template_folder_filesystem_path}{$base_pub_filename}");
        continue;
    }
    try {
        $delivery = getPublicationDeliverySettings($template_folder_filesystem_path, $base_pub_filename);
        $coverOnly = $delivery['customized'] && isCoverOnlyPublication($template_folder_filesystem_path, $base_pub_filename);
        $allowAiEnhancement = getPublicationAiEnhancementAllowed($template_folder_filesystem_path, $base_pub_filename);
    } catch (Exception $e) {
        error_log("publications.php: delivery settings for {$pub_id}: " . $e->getMessage());
        continue;
    }

    // Catalog metadata follows the same expression policy as the publication.
    if ($delivery['customized'] && $delivery['customize'] &&
        (strpos($pub_title, '{') !== false || strpos($pub_subtitle, '{') !== false || strpos($pub_description, '{') !== false)) {
        $expressionHandler = new \HOAKit\TemplateExpressionHandler();
        if (strpos($pub_title, '{') !== false) {
            $titleResult = $expressionHandler->processTemplate($pub_title, $profileData);
            if (!$titleResult['hasErrors']) {
                $pub_title = $titleResult['processedContent'];
            } elseif ($isAuthorMode) {
                $pub_title .= ' ⚠️';
            }
        }
        if (strpos($pub_subtitle, '{') !== false) {
            $subtitleResult = $expressionHandler->processTemplate($pub_subtitle, $profileData);
            if (!$subtitleResult['hasErrors']) {
                $pub_subtitle = $subtitleResult['processedContent'];
            } elseif ($isAuthorMode) {
                $pub_subtitle .= ' ⚠️';
            }
        }
        if (strpos($pub_description, '{') !== false) {
            $descResult = $expressionHandler->processTemplate($pub_description, $profileData);
            if (!$descResult['hasErrors']) {
                $pub_description = $descResult['processedContent'];
            } elseif ($isAuthorMode) {
                $pub_description .= '<div style="color: #d9534f; background: #fff3cd; padding: 8px; margin-top: 8px; border-left: 4px solid #d9534f; font-size: 12px;">';
                $pub_description .= '<strong>Expression Errors:</strong><br>';
                foreach ($descResult['errors'] as $error) {
                    $pub_description .= htmlspecialchars($error['error']) . '<br>';
                }
                $pub_description .= '</div>';
            }
        }
    }

    $specialLabel = '';
    $specialDescription = '';
    if (($row['pub_kind'] ?? '') === 'companion') {
        if (!array_key_exists($template_folder_filesystem_path, $specialManifests)) {
            $specialManifests[$template_folder_filesystem_path] = loadPublicationsManifest($template_folder_filesystem_path);
        }
        $manifest = $specialManifests[$template_folder_filesystem_path];
        foreach ($manifest['publications'] ?? [] as $publication) {
            if (($publication['id'] ?? '') === $row['pub_publication_key']
                && ($publication['entry_file'] ?? '') === $base_pub_filename) {
                $specialLabel = trim((string)($publication['special_label'] ?? ''));
                $specialDescription = trim((string)($publication['special_description'] ?? ''));
                break;
            }
        }
    }

    // The user's document folder is named for the entry file, matching its YAML file name
    $generated_doc_folder_base = derivePublicationFolderStem($base_pub_filename);

    // The user's document folder is named for the entry file, matching its YAML file name
    $generated_doc_folder_base = derivePublicationFolderStem($base_pub_filename);

    $thumbnail = null;
    if (!$isAuthorMode) {
        try {
            $thumbnail = publicationCatalogThumbnail($template_folder_filesystem_path, $template_folder_url, $base_pub_filename);
        } catch (Exception $e) {
            error_log("publications.php: thumbnail for {$pub_id}: " . $e->getMessage());
        }
    }
    $entries[] = compact(
        'pub_id', 'pub_title', 'pub_subtitle', 'pub_author', 'position', 'organization',
        'pub_description', 'author_id', 'template_dir_name', 'base_pub_filename',
        'link_example_pdf', 'link_example_html', 'pub_examples_folder_filesystem',
        'pub_examples_folder_url', 'template_folder_url', 'generated_doc_folder_base'
    ) + [
        'kind' => (string)($row['pub_kind'] ?? 'publication'),
        'special_label' => $specialLabel,
        'special_description' => $specialDescription,
        'customized' => $delivery['customized'],
        'customize' => $delivery['customize'],
        'cover_only' => $coverOnly,
        'allow_ai_enhancement' => $allowAiEnhancement,
        'available_formats' => $delivery['available_formats'],
        'pin_order' => $row['pub_pin_order'] === null ? null : (int)$row['pub_pin_order'],
        'display_order' => $row['pub_display_order'] === null ? null : (int)$row['pub_display_order'],
        'thumbnail' => $thumbnail,
    ];
}

// Pass 2: publications before companion items; custom order first, then new
// entries by title as this association sees it.
usort($entries, static function (array $a, array $b): int {
    return [$a['kind'] === 'companion', $a['display_order'] === null, $a['display_order'] ?? 0]
        <=> [$b['kind'] === 'companion', $b['display_order'] === null, $b['display_order'] ?? 0]
        ?: strnatcasecmp($a['pub_title'], $b['pub_title'])
        ?: (int)$a['pub_id'] <=> (int)$b['pub_id'];
});

if (count($entries) > 0) {
    echo "<div>";
    foreach ($entries as $entry) {
        renderPublicationEntry($entry, $url_path_kit_images);
    }
    echo "</div>";
} else {
    echo "No publications found.";
}

/** Render one catalog entry. Its data attributes are read by generate.php and publish.php. */
function renderPublicationEntry(array $entry, string $url_path_kit_images): void
{
    extract($entry);
    $customized = $entry['customized'] ?? true;
    $customize = $entry['customize'] ?? true;
    $coverOnly = $customized && ($entry['cover_only'] ?? false);
    $allowAiEnhancement = $customize && ($entry['allow_ai_enhancement'] ?? !$coverOnly);
    $available_formats = $entry['available_formats'] ?? ['docx', 'pdf'];
    $attr = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');

    $catalogTitle = catalogDisplayTitle($kind, $pub_title, $special_label ?? '');
    $catalogSubtitle = $kind === 'companion' && trim($special_description ?? '') !== ''
        ? trim($special_description) : $pub_subtitle;

    echo "<div class='pub-container'
                  data-cover-only='" . ($coverOnly ? 'true' : 'false') . "'
                  data-allow-ai-enhancement='" . ($allowAiEnhancement ? 'true' : 'false') . "'
                  data-pub-id='" . $attr($pub_id) . "'
                  data-pub-title='" . $attr($pub_title) . "'
                  data-pub-subtitle='" . $attr($pub_subtitle) . "'
                  data-pub-author='" . $attr($pub_author) . "'
                  data-position='" . $attr($position) . "'
                  data-organization='" . $attr($organization) . "'
                  data-template-folder-path='" . $attr($template_folder_url) . "'
                  data-template-folder-name='" . $attr($template_dir_name) . "'
                  data-template-filename='" . $attr($base_pub_filename) . "'
                  data-author-id='" . $attr($author_id) . "'
                  data-generated-doc-folder-base='" . $attr($generated_doc_folder_base) . "'
                  data-pub-kind='" . $attr($kind) . "'
                  data-customized='" . ($customized ? 'true' : 'false') . "'
                  data-customize='" . ($customize ? 'true' : 'false') . "'
                  >";

    echo "<div class='pub-header'>";
    $featured = $pin_order !== null
        ? "<span class='pub-featured' style='margin-left: 10px; padding: 1px 6px; border-radius: 3px; background: #f5c542; color: #183F71; font-size: .7rem; font-weight: 600; vertical-align: middle;'>&#9733; Featured</span>"
        : '';
    echo "<div class='pub-title'>" . $attr($catalogTitle) . $featured . "</div><div class='pub-subtitle'>" . $attr($catalogSubtitle) . "</div>";

    // Build complete author identification
    $author_display = $pub_author; // This already includes prefix and suffix

    // Add position and organization on new line if present
    $additional_info = '';
    if (!empty($position) || !empty($organization)) {
        $additional_info = ', ';
        if (!empty($position)) {
            $additional_info .= htmlspecialchars($position);
            if (!empty($organization)) {
                $additional_info .= ', ' . htmlspecialchars($organization);
            }
        } else if (!empty($organization)) {
            $additional_info .= htmlspecialchars($organization);
        }
    }

    echo "<div class='pub-actions'>";
    if ($customized) {
        $tip = $attr('When checked, compares context topics with your CC&Rs and Bylaws and enhances customization using AI. AI output still requires review.');
        if ($allowAiEnhancement) {
            echo "<label for='aiEnhanceCreate_$pub_id' data-toggle='tooltip' title='$tip'><input type='checkbox' class='ai-enhance-checkbox' id='aiEnhanceCreate_$pub_id' checked> AI Enhance</label>";
        }
        $disabled = empty($_SESSION['login']) ? ' disabled' : '';
        $createLabel = $coverOnly ? 'Create &amp; Customize' : 'Create &amp; Edit';
        echo "<div><button type='button' class='dialog-button button-default publication-create-button' onclick='genDoc(this.closest(\".pub-container\"))'$disabled>$createLabel</button></div>";
    } else {
        $pdfOnly = count($available_formats) === 1 && in_array('pdf', $available_formats, true);
        echo "<div class='publication-downloads'>" . ($pdfOnly ? '' : 'Download: ');
        foreach ($available_formats as $format) {
            $file = pathinfo($base_pub_filename, PATHINFO_FILENAME) . '.' . $format;
            $label = $format === 'docx' ? 'Word (.docx)' : ($pdfOnly ? 'Download PDF' : 'PDF (.pdf)');
            if (is_file($pub_examples_folder_filesystem . $file) && filesize($pub_examples_folder_filesystem . $file) > 0) {
                echo "<a class='dialog-button publication-download-button' download href='" . $attr($pub_examples_folder_url . rawurlencode($file)) . "'>" . $attr($label) . "</a> ";
            } else {
                error_log("publications.php: missing fixed download {$pub_id}: {$file}");
                echo "<span class='publication-download-unavailable'>" . $attr($label) . " — not yet published</span> ";
            }
        }
        echo "</div>";
    }
    echo "</div><div class='pub-author'><span>&mdash;&nbsp;" . htmlspecialchars($author_display) . $additional_info . "</span></div>";
    echo "</div>";

    echo "<div class='pub-examples'>";
    echo "<div class='pub-examples-label'>EXAMPLE</div>";
    if (strlen($link_example_pdf) > 0 || strlen($link_example_html) > 0) {
        if (strlen($link_example_pdf) > 0 && file_exists($pub_examples_folder_filesystem . $link_example_pdf)) {
            echo "<div class='pub-example'><a href='" . htmlspecialchars($pub_examples_folder_url . $link_example_pdf, ENT_QUOTES, 'UTF-8') . "' target='_blank'><img src='" . htmlspecialchars($url_path_kit_images, ENT_QUOTES, 'UTF-8') . "pdf_icon.svg'></a></div>";
        }
        if (strlen($link_example_html) > 0 && file_exists($pub_examples_folder_filesystem . $link_example_html)) {
            echo "<div class='pub-example'><a href='" . htmlspecialchars($pub_examples_folder_url . $link_example_html, ENT_QUOTES, 'UTF-8') . "' target='_blank'><img src='" . htmlspecialchars($url_path_kit_images, ENT_QUOTES, 'UTF-8') . "www-icon.svg'></a></div>";
        }
    }
    echo "</div>";

    $thumbnailHtml = !empty($entry['thumbnail'])
        ? "<img class='pub-cover-thumbnail' src='" . $attr($entry['thumbnail']) . "' alt='" . $attr($catalogTitle . ' — example PDF first page') . "' loading='lazy' decoding='async'>"
        : '';
    echo "<div class='pub-description'>$thumbnailHtml$pub_description</div>";
    // Companion items (e.g. binder inserts) are not legal documents
    if ($kind !== 'companion') {
        echo "<div class='pub-legal'>Only an attorney specializing in HOA law can review and provide final approval for distribution and use.";
        if ($customized && $allowAiEnhancement) echo " A customized version of the document will be generated for the jurisdiction that optionally (using the AI Enhance checkbox) may be further optimized for association governing documents and corrected for document assembly deficiencies using artificial intelligence. But AI is subject to errors and document must not be distributed or used without such legal review.";
        echo "</div>";
    }
    echo "</div>";
}
mysqli_close($conn);

function clean_input($data)
{
    if (isset($data)) {
        $data = trim($data);
        $data = stripslashes($data);
    } else {
        $data = "";
    }
    return $data;
}
