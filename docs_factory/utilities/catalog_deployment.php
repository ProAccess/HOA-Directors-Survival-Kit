<?php
declare(strict_types=1);

use HOAKit\Db;
use HOAKit\CatalogPackageImport;

require_once __DIR__ . '/author_publication.php';

function requireCatalogDeploymentAdministrator(int $uid): void
{
    $account = $uid > 0 ? Db::fetchOne(
        'SELECT u.user_type, u.is_suspended, ui.enable_author_mode, ui.enable_publishing
         FROM users u JOIN user_info ui ON ui.uid = u.uid WHERE u.uid = ?', [$uid]
    ) : null;
    if (!$account || (int)$account['user_type'] !== USER_TYPE_ADMIN || !empty($account['is_suspended']) ||
        (int)$account['enable_author_mode'] !== 1 || (int)$account['enable_publishing'] !== 1) {
        throw new RuntimeException('An active administrator account with author and publishing permission is required.');
    }
}

function requireCatalogImportAuthor(string $header): int
{
    $expected = catalogDeploymentCredential('CATALOG_IMPORT_TOKEN');
    if (strlen($expected) < 32 || !hash_equals('Bearer ' . $expected, $header)) {
        throw new RuntimeException('Remote catalog import is disabled or the deployment credential is invalid.');
    }
    $author = filter_var(getenv('CATALOG_IMPORT_AUTHOR_ID'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($author === false) throw new RuntimeException('Remote publishing author account is not configured.');
    requireCatalogDeploymentAdministrator($author);
    return $author;
}

function catalogDeploymentCredential(string $setting): string
{
    $token = (string)getenv($setting);
    $file = (string)getenv($setting . '_FILE');
    if ($token === '' && $file !== '') {
        $path = realpath($file);
        if ($path === false || is_link($file) || !is_file($path) || !is_readable($path) || filesize($path) > 4096) {
            throw new RuntimeException('The publishing credential file is missing, unsafe or unreadable.');
        }
        foreach ([APP_ROOT, $_SERVER['DOCUMENT_ROOT'] ?? ''] as $root) {
            $resolved = $root !== '' ? realpath($root) : false;
            if ($resolved !== false && str_starts_with($path, rtrim($resolved, '/') . '/')) {
                throw new RuntimeException('Publishing credentials must be stored outside the application and web roots.');
            }
        }
        $contents = file_get_contents($path);
        if ($contents === false) throw new RuntimeException('Cannot read the publishing credential file.');
        $token = trim($contents);
    }
    if (preg_match('/[\r\n]/', $token)) throw new RuntimeException('Publishing credential contains invalid characters.');
    return $token;
}

function catalogRemoteConfiguration(): array
{
    $origin = rtrim((string)(getenv('CATALOG_REMOTE_URL') ?: 'https://www.hoakit.org'), '/');
    $url = parse_url($origin);
    if (!$url || ($url['scheme'] ?? '') !== 'https' || empty($url['host']) || isset($url['user']) ||
        isset($url['pass']) || isset($url['query']) || isset($url['fragment']) || !empty($url['path'])) {
        throw new RuntimeException('Remote catalog destination must be an HTTPS origin without credentials or a path.');
    }
    $token = catalogDeploymentCredential('CATALOG_REMOTE_TOKEN');
    return ['origin' => $origin, 'token' => $token, 'available' => APP_ENV === 'development' && strlen($token) >= 32];
}

function catalogRemoteRequest(array $fields, ?string $zipPath = null): array
{
    $config = catalogRemoteConfiguration();
    if (!$config['available']) throw new RuntimeException('Remote publishing is not configured on this development installation.');
    if (!extension_loaded('curl')) throw new RuntimeException('PHP cURL is required for remote publishing.');
    if ($zipPath !== null) $fields['package'] = new CURLFile($zipPath, 'application/zip', 'package.zip');
    $response = '';
    $curl = curl_init($config['origin'] . '/docs_factory/utilities/catalog_import.php');
    if ($curl === false) throw new RuntimeException('Cannot initialize the remote publication connection.');
    try {
        curl_setopt_array($curl, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $fields,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $config['token'], 'Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 180,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_PROXY => '',
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$response): int {
                if (strlen($response) + strlen($chunk) > 1048576) return 0;
                $response .= $chunk;
                return strlen($chunk);
            },
        ]);
        if (curl_exec($curl) === false) {
            throw new RuntimeException('Remote publication connection failed. If confirmation was sent, use Check status before preparing another release. ' . curl_error($curl));
        }
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        try {
            $result = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new RuntimeException("Remote site returned an unexpected response (HTTP {$status}). Check that the import endpoint is installed.", 0, $error);
        }
        if ($status !== 200 || !is_array($result) || ($result['success'] ?? false) !== true) {
            throw new RuntimeException(is_array($result) ? ($result['error'] ?? "Remote publication failed (HTTP {$status}).") : 'Invalid remote response.');
        }
        return $result;
    } finally {
        curl_close($curl);
    }
}

function catalogDeploymentZip(int $author, string $template, string $authorRoot): string
{
    $folder = catalogRetirementFolder($authorRoot, $author, $template);
    $zip = $folder . '/' . $author . '_' . $template . '.zip';
    if (!is_file($zip) || is_link($zip)) throw new RuntimeException('Package ZIP not found. Click Package Template first.');
    $bytes = filesize($zip);
    if ($bytes === false || $bytes <= 0 || $bytes > CatalogPackageImport::MAX_ZIP_BYTES) throw new RuntimeException('Package ZIP must be nonempty and no larger than 200 MiB.');
    return $zip;
}
