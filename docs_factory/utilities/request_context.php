<?php
declare(strict_types=1);

/**
 * Working mode belongs to a request, never to the shared login session.
 */
function resolveHoaRequestContext(array $server, array $query, array $post, array $session): array
{
    $values = [];
    foreach ([$server['HTTP_X_HOA_MODE'] ?? null, $query['hoa_mode'] ?? null] as $value) {
        if ($value !== null) {
            if (!is_string($value) || !in_array($value, ['normal', 'author'], true)) {
                throw new InvalidArgumentException('Invalid workspace mode. Reload the application.');
            }
            $values[] = $value;
        }
    }
    foreach (['isAuthorMode', 'forceAuthorMode'] as $key) {
        foreach ([$query, $post] as $source) {
            if (!array_key_exists($key, $source)) continue;
            $raw = $source[$key];
            if (!is_scalar($raw) || (is_string($raw) && trim($raw) === '')) {
                throw new InvalidArgumentException('Invalid workspace mode flag. Reload the application.');
            }
            $value = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($value === null) throw new InvalidArgumentException('Invalid workspace mode flag. Reload the application.');
            $values[] = $value ? 'author' : 'normal';
        }
    }
    if (count(array_unique($values)) > 1) {
        throw new InvalidArgumentException('Conflicting workspace modes. Reload the application.');
    }
    $mode = $values[0] ?? 'normal';
    if ($mode === 'author' && (empty($session['login']) || empty($session['is_author']) || empty($session['author_id']))) {
        throw new DomainException('Your current login does not have author-mode access. Sign in again or use normal mode.');
    }
    return ['mode' => $mode, 'explicit' => $values !== []];
}

function hoaRequestContext(): array
{
    if (!isset($GLOBALS['hoa_request_context'])) {
        $post = $_POST;
        if (str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
            $json = json_decode(file_get_contents('php://input'), true);
            if (is_array($json)) $post = array_merge($post, array_intersect_key($json, array_flip(['isAuthorMode', 'forceAuthorMode'])));
        }
        $GLOBALS['hoa_request_context'] = resolveHoaRequestContext($_SERVER, $_GET, $post, $_SESSION ?? []);
    }
    return $GLOBALS['hoa_request_context'];
}

function hoaIsAuthorMode(): bool
{
    return hoaRequestContext()['mode'] === 'author';
}

function hoaAssociationID(): ?string
{
    $value = $_SERVER['HTTP_X_HOA_ASSOCIATION'] ?? $_GET['hoa_assn'] ?? null;
    if ($value !== null && (!is_string($value) || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $value))) {
        throw new InvalidArgumentException('Invalid workspace association. Reload the application.');
    }
    return $value ?? ($_SESSION['assn_ID'] ?? null);
}

function initializeHoaRequestContext(): void
{
    try {
        $context = hoaRequestContext();
        hoaAssociationID();
        $script = basename($_SERVER['SCRIPT_FILENAME'] ?? '');
        $modeEndpoints = [
            'file_functions.php', 'compose_cover.php', 'convert_md.php',
            'save_cover_svg.php', 'list_cover_templates.php', 'upload_cover_template.php',
            'delete_cover_template.php', 'download_cover_pdf.php', 'get_image_path.php',
            'check_author_privileges.php', 'submit_template.php', 'package_zip.php',
            'submit_package_to_admin.php', 'submit_self_publish_to_admin.php',
            'publish_to_catalog.php', 'symfony_expression_processor.php', 'sync_author_mode.php',
            'catalog_deployment_actions.php', 'shared_content_actions.php',
            'publications.php',
            'save_json_profile.php', 'load_json_profile.php', 'association_directors.php',
        ];
        if (PHP_SAPI !== 'cli' && in_array($script, $modeEndpoints, true)) {
            hoaValidateWorkspaceRequest($context, $_SERVER, $_GET, $_SESSION ?? []);
        }
        if (PHP_SAPI !== 'cli' && $context['mode'] === 'normal'
            && !in_array($script, ['sync_author_mode.php', 'login.php', 'logout.php'], true)) {
            // Author mode keeps its data in authorfiles; normal-mode association folders are guarded here.
            require_once __DIR__ . '/association_access.php';
            hoaEnforceAssociationAccess();
        }
    } catch (InvalidArgumentException | DomainException | UnexpectedValueException $error) {
        error_log('Workspace context rejected: ' . $error->getMessage());
        if (PHP_SAPI === 'cli') throw $error;
        http_response_code($error instanceof DomainException ? 403 : 409);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => $error->getMessage()]);
        exit;
    }
}

function hoaValidateWorkspaceRequest(array $context, array $server, array $query, array $session): void
{
    $version = $server['HTTP_X_HOA_CONTEXT'] ?? $query['hoa_context'] ?? '';
    if (!$context['explicit'] || $version !== '1') {
        throw new UnexpectedValueException('This page is out of date. Reload the application before continuing.');
    }
    $account = $server['HTTP_X_HOA_ACCOUNT'] ?? $query['hoa_account'] ?? '';
    if ($account !== (string)($session['uid'] ?? 'guest')) {
        throw new UnexpectedValueException('Your login has changed. Reload the application before continuing.');
    }
}
