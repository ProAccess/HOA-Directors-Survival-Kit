<?php
declare(strict_types=1);

session_start();
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/hoa_kit_db.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        throw new RuntimeException('POST required.');
    }
    $uid = (int)($_SESSION['uid'] ?? 0);
    if (empty($_SESSION['login']) || $uid <= 0) {
        http_response_code(403);
        throw new RuntimeException('Sign in to inspect form definitions.');
    }
    $user = \HOAKit\Db::fetchOne(
        'SELECT u.user_type, u.is_suspended, ui.enable_author_mode FROM users u JOIN user_info ui ON ui.uid = u.uid WHERE u.uid = ?', [$uid]
    );
    if (!$user || !empty($user['is_suspended'])) {
        http_response_code(403);
        throw new RuntimeException('Your account cannot access form definitions.');
    }
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 250000) throw new InvalidArgumentException('Definition request is too large.');
    $raw = file_get_contents('php://input', false, null, 0, 250001);
    if ($raw === false || strlen($raw) > 250000) throw new InvalidArgumentException('Definition request is too large.');
    $request = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
    if (!is_array($request)) throw new InvalidArgumentException('A JSON request object is required.');
    if (empty($_SESSION['author_catalog_csrf']) ||
        !hash_equals($_SESSION['author_catalog_csrf'], (string)($request['csrf'] ?? ''))) {
        http_response_code(403);
        throw new RuntimeException('Your confirmation session expired. Reload the page.');
    }
    $admin = (int)$user['user_type'] === USER_TYPE_ADMIN;
    $action = $request['action'] ?? '';
    if (in_array($action, ['profile', 'profile_validate', 'profile_preview_validation', 'profile_preview_proof', 'profile_save', 'profile_backups', 'profile_recovery'], true)) {
        if (!$admin) {
            http_response_code(403);
            throw new RuntimeException('Administrator access is required to inspect profile definitions.');
        }
        if ($action === 'profile_preview_proof') {
            $objectRequest = json_decode($raw, false, 64, JSON_THROW_ON_ERROR);
            if (!$objectRequest instanceof stdClass ||
                !is_string($objectRequest->proof ?? null) ||
                !($objectRequest->types ?? null) instanceof stdClass ||
                !($objectRequest->values ?? null) instanceof stdClass ||
                array_diff(array_keys($request), ['action', 'csrf', 'proof', 'types', 'values'])) {
                throw new InvalidArgumentException('Preview proof requires text and type and value objects.');
            }
            foreach ($objectRequest->values as $value) {
                if (is_array($value)) {
                    throw new InvalidArgumentException('Preview proof checkbox values must be objects.');
                }
            }
            $html = (new \HOAKit\ProfilePreviewProofRequest())->render(
                $request['proof'], $request['types'], $request['values']
            );
            echo json_encode(['success' => true, 'read_only' => true, 'html' => $html],
                JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }
        if ($action === 'profile_preview_validation') {
            $objectRequest = json_decode($raw, false, 64, JSON_THROW_ON_ERROR);
            if (!$objectRequest instanceof stdClass ||
                !($objectRequest->fields ?? null) instanceof stdClass ||
                !($objectRequest->values ?? null) instanceof stdClass ||
                array_diff(array_keys($request), ['action', 'csrf', 'fields', 'values'])) {
                throw new InvalidArgumentException('Preview validation requires field and value objects.');
            }
            $results = (new \HOAKit\ProfilePreviewValidationRequest())->evaluate($request['fields'], $request['values']);
            foreach ($results as $name => $result) {
                if ($result['status'] === 'error') error_log("Profile preview validation failed for field $name.");
            }
            echo json_encode(['success' => true, 'read_only' => true, 'results' => $results],
                JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }
        $path = dirname(__DIR__) . '/formfields.json';
        $editor = new \HOAKit\ProfileDefinitionEditor();
        if ($action === 'profile_backups') {
            echo json_encode(['success' => true, 'backups' => $editor->backups($path)], JSON_THROW_ON_ERROR);
            exit;
        }
        if ($action === 'profile_recovery') {
            if (!is_string($request['backup'] ?? null) || !is_string($request['revision'] ?? null)) {
                throw new InvalidArgumentException('A backup and revision are required.');
            }
            echo json_encode(['success' => true] + $editor->recovery($path, $request['backup'], $request['revision']), JSON_THROW_ON_ERROR);
            exit;
        }
        if ($action === 'profile_save') {
            $objectRequest = json_decode($raw, false, 64, JSON_THROW_ON_ERROR);
            if (!$objectRequest instanceof stdClass || !isset($objectRequest->revision) ||
                !is_string($objectRequest->revision) || !property_exists($objectRequest, 'definition')) {
                throw new InvalidArgumentException('A profile draft and revision are required.');
            }
            echo json_encode(['success' => true] + $editor->save($path, $objectRequest->definition, $objectRequest->revision), JSON_THROW_ON_ERROR);
            exit;
        }
        $text = file_get_contents($path);
        if ($text === false) throw new RuntimeException('Cannot read the profile definition.');
        if ($action === 'profile_validate') {
            $objectRequest = json_decode($raw, false, 64, JSON_THROW_ON_ERROR);
            if (!$objectRequest instanceof stdClass || !isset($objectRequest->revision) ||
                !is_string($objectRequest->revision) || !property_exists($objectRequest, 'definition')) {
                throw new InvalidArgumentException('A profile draft and revision are required.');
            }
            $review = (new \HOAKit\ProfileDefinitionDraft())->validate($text, $objectRequest->definition, $objectRequest->revision);
            echo json_encode(['success' => true, 'read_only' => true] + $review, JSON_THROW_ON_ERROR);
            exit;
        }
        // Decode as objects: empty objects must not become arrays in the adapter round trip.
        echo json_encode(['success' => true, 'source' => json_decode($text, false, 64, JSON_THROW_ON_ERROR),
            'revision' => hash('sha256', $text), 'read_only' => false], JSON_THROW_ON_ERROR);
        exit;
    }
    if (!hoaIsAuthorMode() || (int)$user['enable_author_mode'] !== 1) {
        http_response_code(403);
        throw new RuntimeException('Author mode and author permission are required to edit template definitions.');
    }
    if (!in_array($action, ['describe', 'validate', 'save', 'previous'], true)) {
        throw new InvalidArgumentException('Unsupported definition action.');
    }
    $folder = $request['folder'] ?? '';
    if (!is_string($folder) || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9 _-]*$/D', $folder)) {
        throw new InvalidArgumentException('Invalid template folder.');
    }
    $root = realpath(getAuthorfilesTemplatesPath($uid));
    $directory = realpath(getAuthorfilesTemplateBasePath($uid, $folder));
    if (!$root || !$directory || !str_starts_with($directory, $root . '/')) {
        throw new InvalidArgumentException('Use a template in your own author workspace.');
    }
    $yamlPath = \HOAKit\TemplateSettings::workspaceYaml($root, $folder . '/' . ($request['yaml_file'] ?? $folder . '_YAML.yaml'));
    if (dirname($yamlPath) !== $directory || is_link($yamlPath)) throw new InvalidArgumentException('Invalid publication YAML.');
    $yaml = \HOAKit\TemplateSettings::readYaml($yamlPath);
    $editor = new \HOAKit\TemplateDefinitionEditor();
    $current = $editor->describe($directory, $yaml);
    $result = $current;
    if ($action === 'previous') $result = ['definition' => $editor->previous($directory, $yaml)];
    if ($action === 'validate' || $action === 'save') {
        $definition = $request['definition'] ?? null;
        $profile = $request['profile'] ?? [];
        if (!is_array($definition) || !is_array($profile)) throw new InvalidArgumentException('Invalid definition or profile.');
        // The schema models an empty input map as a PHP array internally.
        if ($action === 'save') {
            if (!is_string($request['definition_file'] ?? null)) throw new InvalidArgumentException('A definition filename is required to save.');
            $result = $editor->save($directory, $yamlPath, $definition, (string)($request['revision'] ?? ''), $profile, $request['definition_file']);
        } else {
            $result = $editor->validate($definition, $current['exists'] ? $current['definition'] : null, $profile);
            $editor->validatePublications($directory, $current['file'], $definition, $profile);
            if (isset($request['draft'])) {
                if (!is_array($request['draft'])) throw new InvalidArgumentException('Invalid preview values.');
                $result = (new \HOAKit\TemplateSettingsPreview())->evaluate($definition, $profile, $request['draft'], true);
                $normalized = [];
                foreach ($request['draft'] as $id => $value) $normalized[$id] = $result['values'][$id];
                $result['draft'] = $normalized;
            }
        }
    }
    echo json_encode(['success' => true, 'is_admin' => $admin] + $result, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('Form definition editor: ' . $error->getMessage());
    if (http_response_code() < 400) http_response_code($error instanceof InvalidArgumentException || $error instanceof JsonException ? 422 : 500);
    echo json_encode(['success' => false, 'error' => $error->getMessage()]);
}
