<?php
declare(strict_types=1);

session_start();
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/hoa_kit_db.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

try {
    $uid = (int)($_SESSION['uid'] ?? 0);
    if (empty($_SESSION['login']) || !hoaIsAuthorMode() || $uid <= 0) {
        http_response_code(403);
        throw new RuntimeException('Sign in and enable author mode to preview template settings.');
    }
    $user = \HOAKit\Db::fetchOne(
        'SELECT u.is_suspended, ui.enable_author_mode FROM users u JOIN user_info ui ON ui.uid = u.uid WHERE u.uid = ?',
        [$uid]
    );
    if (!$user || !empty($user['is_suspended']) || (int)$user['enable_author_mode'] !== 1) {
        http_response_code(403);
        throw new RuntimeException('Your account does not have author-mode permission.');
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        throw new InvalidArgumentException('Use POST to request a draft preview.');
    }
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 100000) {
        throw new InvalidArgumentException('Draft preview request is too large.');
    }
    $request = json_decode(file_get_contents('php://input'), true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($request)) throw new InvalidArgumentException('Draft preview request must be a JSON object.');
    $folder = $request['folder'] ?? '';
    if (!is_string($folder) || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9 _-]*$/D', $folder)) {
        throw new InvalidArgumentException('Invalid template folder.');
    }
    $root = realpath(getAuthorfilesTemplatesPath($uid));
    $directory = realpath(getAuthorfilesTemplateBasePath($uid, $folder));
    if (!$root || !$directory || !str_starts_with($directory, $root . DIRECTORY_SEPARATOR)) {
        throw new InvalidArgumentException('Template folder is unavailable in your author workspace.');
    }
    $yamlFile = $request['yaml_file'] ?? ($folder . '_YAML.yaml');
    if (!is_string($yamlFile) || basename($yamlFile) !== $yamlFile || !str_ends_with($yamlFile, '_YAML.yaml')) {
        throw new InvalidArgumentException('Invalid publication YAML filename.');
    }
    $yamlPath = $directory . '/' . $yamlFile;
    if (is_link($yamlPath)) throw new InvalidArgumentException('Publication YAML cannot be a symbolic link.');
    $yaml = is_file($yamlPath) ? \HOAKit\TemplateSettings::readYaml($yamlPath) : [];
    $settings = new \HOAKit\TemplateSettings();
    $loaded = $settings->load($directory, $yaml);
    if ($loaded === null) {
        echo json_encode(['success' => true, 'available' => false]);
        exit;
    }
    if (!is_file($yamlPath)) throw new InvalidArgumentException('Select a publication with a saved YAML file.');
    $definition = $loaded['definition'];
    $engine = new \HOAKit\TemplateSettingsPreview();
    if (($request['action'] ?? '') === 'describe') {
        echo json_encode([
            'success' => true, 'available' => true, 'definition' => $definition,
            'definition_file' => $loaded['file'], 'definition_revision' => $loaded['revision'],
            'yaml_revision' => hash_file('sha256', $yamlPath),
            'draft' => $settings->values($definition, $yaml),
        ], JSON_THROW_ON_ERROR);
        exit;
    }
    $profile = $request['profile'] ?? [];
    $draft = $request['draft'] ?? [];
    if (!is_array($profile) || !is_array($draft)) throw new InvalidArgumentException('Invalid profile or draft values.');
    session_write_close();
    $result = $engine->evaluate($definition, $profile, $draft, true);
    $normalized = [];
    foreach ($draft as $id => $value) $normalized[$id] = $result['values'][$id];
    echo json_encode(['success' => true, 'available' => true, 'draft' => $normalized] + $result, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('Template settings draft preview: ' . $error->getMessage());
    if (http_response_code() < 400) {
        http_response_code($error instanceof InvalidArgumentException || $error instanceof JsonException ? 422 : 500);
    }
    echo json_encode(['success' => false, 'error' => $error->getMessage()]);
}
