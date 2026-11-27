<?php
declare(strict_types=1);

use HOAKit\Db;
use HOAKit\CatalogPackageImport;

require_once __DIR__ . '/author_publication.php';

function catalogDeploymentHiddenChoice(array $fields): ?bool
{
    if (!array_key_exists('catalogHidden', $fields)) return null;
    if (!in_array($fields['catalogHidden'], ['0', '1'], true)) {
        throw new RuntimeException('Invalid catalog visibility choice.');
    }
    return $fields['catalogHidden'] === '1';
}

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
        error_log('Catalog import authentication rejected: ' . (strlen($expected) < 32
            ? 'receiver credential is missing or too short.'
            : ($header === '' ? 'Authorization header is missing.' : 'Authorization credential does not match.')));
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
    $origin = rtrim((string)(getenv('CATALOG_REMOTE_URL') ?: 'https://hoakit.org'), '/');
    $url = parse_url($origin);
    if (!$url || ($url['scheme'] ?? '') !== 'https' || empty($url['host']) || isset($url['user']) ||
        isset($url['pass']) || isset($url['query']) || isset($url['fragment']) || !empty($url['path'])) {
        throw new RuntimeException('Remote catalog destination must be an HTTPS origin without credentials or a path.');
    }
    $token = catalogDeploymentCredential('CATALOG_REMOTE_TOKEN');
    return ['origin' => $origin, 'token' => $token, 'available' => APP_ENV === 'development' && strlen($token) >= 32];
}

function catalogDeploymentStreamEvent(string $type, array $data): void
{
    echo json_encode(['type' => $type, $type => $data], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
    flush();
}

function catalogRemoteRequest(array $fields, ?string $zipPath = null, ?callable $onProgress = null): array
{
    $config = catalogRemoteConfiguration();
    if (!$config['available']) throw new RuntimeException('Remote publishing is not configured on this development installation.');
    if (!extension_loaded('curl')) throw new RuntimeException('PHP cURL is required for remote publishing.');
    if ($zipPath !== null) $fields['package'] = new CURLFile($zipPath, 'application/zip', 'package.zip');
    $response = '';
    $curl = curl_init($config['origin'] . '/docs_factory/utilities/catalog_import.php');
    if ($curl === false) throw new RuntimeException('Cannot initialize the remote publication connection.');
    $action = $fields['action'] ?? '';
    $started = microtime(true);
    $lastReport = 0.0;
    $phase = 'connecting';
    $sent = 0;
    $total = 0;
    try {
        curl_setopt_array($curl, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $fields,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $config['token'], 'Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => $zipPath !== null ? 600 : ($action === 'status' ? 30 : 180),
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_PROXY => '',
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$response): int {
                if (strlen($response) + strlen($chunk) > 1048576) return 0;
                $response .= $chunk;
                return strlen($chunk);
            },
        ]);
        if ($zipPath !== null) {
            curl_setopt_array($curl, [
                CURLOPT_NOPROGRESS => false,
                CURLOPT_XFERINFOFUNCTION => static function ($handle, $downloadTotal, $downloaded, $uploadTotal, $uploaded) use (
                    $onProgress, $started, &$lastReport, &$phase, &$sent, &$total
                ): int {
                    $now = microtime(true);
                    $nextPhase = $uploadTotal > 0 && $uploaded >= $uploadTotal ? 'validating' :
                        ($uploadTotal > 0 ? 'uploading' : 'connecting');
                    $changed = $nextPhase !== $phase;
                    $phase = $nextPhase;
                    $sent = (int)$uploaded;
                    $total = (int)$uploadTotal;
                    if ($onProgress !== null && ($changed || $now - $lastReport >= 0.5)) {
                        $elapsed = max(0.001, $now - $started);
                        $speed = $sent / $elapsed;
                        $onProgress(['phase' => $phase, 'sent' => $sent, 'total' => $total,
                            'elapsed' => $elapsed, 'bytesPerSecond' => $speed,
                            'remainingSeconds' => $phase === 'uploading' && $speed > 0 ? ($total - $sent) / $speed : null]);
                        $lastReport = $now;
                    }
                    return 0;
                },
            ]);
        }
        if (curl_exec($curl) === false) {
            $context = $zipPath === null
                ? 'Remote publication connection failed. If confirmation was sent, use Check status before preparing another release.'
                : ($total === 0
                    ? 'Connection to the live website failed before upload started. Nothing was published by this preparation.'
                    : ($phase === 'validating'
                    ? 'Upload completed, but the live website did not return a validated release. Nothing was published by this preparation.'
                    : sprintf('Live upload failed after sending %.1f of %.1f MB. Nothing was published by this preparation.',
                        $sent / 1000000, $total / 1000000)));
            throw new RuntimeException($context . ' ' . curl_error($curl));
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
    require_once __DIR__ . '/shared_content.php';
    assertCatalogTemplateWritable($author, $template);
    $folder = catalogRetirementFolder($authorRoot, $author, $template);
    $zip = $folder . '/' . $author . '_' . $template . '.zip';
    if (!is_file($zip) || is_link($zip)) throw new RuntimeException('Package ZIP not found. Click Package Template first.');
    $bytes = filesize($zip);
    if ($bytes === false || $bytes <= 0 || $bytes > CatalogPackageImport::MAX_ZIP_BYTES) throw new RuntimeException('Package ZIP must be nonempty and no larger than 200 MiB.');
    sharedContentAssertPackageCurrent($folder, $folder . '/' . $author . '_' . $template, $zip);
    return $zip;
}
