<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../docs_factory/config.php';
require_once __DIR__ . '/../hoa_kit_db.php';
require_once __DIR__ . '/../vendor/autoload.php';

if (empty($_SESSION['login'])) {
    $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'];
    header('Location: /pages/login.php');
    exit;
}

$uid = (int)($_SESSION['uid'] ?? 0);
$user = $uid > 0 ? \HOAKit\Db::fetchOne(
    'SELECT user_type, is_suspended FROM users WHERE uid = ? LIMIT 1', [$uid]
) : null;
if (!$user || !empty($user['is_suspended']) || (int)$user['user_type'] !== USER_TYPE_ADMIN) {
    http_response_code(403);
    exit('Administrator access is required.');
}
$_SESSION['user_type'] = USER_TYPE_ADMIN;
$_SESSION['is_admin'] = 1;
if (empty($_SESSION['author_catalog_csrf'])) {
    $_SESSION['author_catalog_csrf'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Forms Editor - Directors' Survival Kit</title>
    <link rel="stylesheet" href="/css/bootstrap-4.4.1.css">
    <link rel="stylesheet" href="/css/bootstrap-vue.css">
    <link rel="stylesheet" href="/css/style_sheet.css">
    <style>
        .forms-editor-page .dialog-button:not(.button-default) {
            background-color: <?php echo $color_lightest_dev; ?>;
            color: <?php echo $color_dark_dev; ?>;
            border-color: <?php echo $color_dark_dev; ?>;
        }
        .forms-editor-page .dialog-button:not(.button-default):hover {
            background-color: <?php echo $color_light_dev; ?>;
            border-color: <?php echo $color_light_dev; ?>;
        }
        .forms-editor-page .dialog-button.button-default {
            background-color: <?php echo $color_dark_dev; ?>;
            color: <?php echo $color_text_light; ?>;
            border-color: <?php echo $color_dark_dev; ?>;
        }
        .forms-editor-page .dialog-button.button-default:hover {
            background-color: <?php echo $color_medium_dev; ?>;
            border-color: <?php echo $color_medium_dev; ?>;
        }
        .forms-editor-page .dialog-button:disabled,
        .forms-editor-page .dialog-button:disabled:hover {
            opacity: 0.45;
            cursor: not-allowed;
        }
        .forms-editor-page .dialog-button:not(.button-default):disabled:hover {
            background-color: <?php echo $color_lightest_dev; ?>;
            border-color: <?php echo $color_dark_dev; ?>;
        }
        .forms-editor-page .dialog-button.button-default:disabled:hover {
            background-color: <?php echo $color_dark_dev; ?>;
            border-color: <?php echo $color_dark_dev; ?>;
        }
    </style>
</head>
<body class="forms-editor-page">
    <?php include __DIR__ . '/nav_header.php'; ?>
    <main class="container py-4">
        <h1>Forms Editor</h1>
        <p>Review and edit supported field text and appearance in the shared profile form. Saving affects all users.</p>
        <button type="button" class="dialog-button" id="open-profile-definition">Inspect profile definition</button>
        <p id="forms-editor-status" role="status" class="mt-3"></p>
    </main>
    <script src="/js/jquery-3.5.1.min.js"></script>
    <script src="/js/popper.min.js"></script>
    <script src="/js/bootstrap-4.4.1.js"></script>
    <script>
        window.HOA_CONFIG = {url_base: '/'};
        window.HOA_CONFIG.educationalOrganizations = <?php echo json_encode($educational_organizations, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        window.HOA_AUTHOR_CATALOG_CSRF = <?php echo json_encode($_SESSION['author_catalog_csrf'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        window.hoaFetch = window.fetch.bind(window);
    </script>
    <script src="/js/vue.js"></script>
    <script src="/js/bootstrap-vue.min.js"></script>
    <script src="/js/profile-form-components.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-form-components.js'); ?>"></script>
    <script src="/js/profile-smart-select.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-smart-select.js'); ?>"></script>
    <script src="/js/profile-form-initializer.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-form-initializer.js'); ?>"></script>
    <script src="/js/profile-expression-values.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-expression-values.js'); ?>"></script>
    <script src="/js/template-balanced-expressions.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/template-balanced-expressions.js'); ?>"></script>
    <script src="/js/profile-help.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-help.js'); ?>"></script>
    <script src="/js/profile-preview-help.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-preview-help.js'); ?>"></script>
    <script src="/js/profile-validation.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-validation.js'); ?>"></script>
    <script src="/js/profile-preview-validation.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-preview-validation.js'); ?>"></script>
    <script src="/js/profile-preview-recheck.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-preview-recheck.js'); ?>"></script>
    <script src="/js/profile-preview-proof.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-preview-proof.js'); ?>"></script>
    <script src="/js/profile-preview-actions.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-preview-actions.js'); ?>"></script>
    <script src="/js/ed-org-field-edits.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/ed-org-field-edits.js'); ?>"></script>
    <script src="/js/profile-preview-field-edits.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-preview-field-edits.js'); ?>"></script>
    <script src="/js/profile-preview-identifiers.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-preview-identifiers.js'); ?>"></script>
    <script src="/js/profile-appearance.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-appearance.js'); ?>"></script>
    <script src="/js/profile-disable-rules.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-disable-rules.js'); ?>"></script>
    <script src="/js/profile-preview-foundation.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-preview-foundation.js'); ?>"></script>
    <script src="/js/profile-preview-services.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-preview-services.js'); ?>"></script>
    <script src="/js/profile-preview-root.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-preview-root.js'); ?>"></script>
    <script src="/js/profile-preview-panel.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/profile-preview-panel.js'); ?>"></script>
    <script src="/js/form-definition-editor.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/form-definition-editor.js'); ?>"></script>
    <script>
        document.getElementById('open-profile-definition').addEventListener('click', async event => {
            const button = event.currentTarget;
            const status = document.getElementById('forms-editor-status');
            button.disabled = true;
            status.textContent = '';
            try {
                await window.HOAFormDefinitionEditor.openProfile();
            } catch (error) {
                status.textContent = `Cannot open the profile definition: ${error.message}`;
                console.error('Forms Editor:', error);
            } finally {
                button.disabled = false;
            }
        });
    </script>
</body>
</html>
