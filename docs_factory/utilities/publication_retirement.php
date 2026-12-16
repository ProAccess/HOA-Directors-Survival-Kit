<?php
declare(strict_types=1);

use HOAKit\Db;

require_once __DIR__ . '/publication_catalog.php';
require_once __DIR__ . '/email.php';

/**
 * Author-scoped advisory locks serialize whole write requests, submissions and
 * retirement. They are connection scoped, including across transaction commits.
 */
function catalogAuthorLock(int $author): void
{
    static $locked = [];
    if ($author <= 0 || isset($locked[$author])) {
        return;
    }
    $name = 'hoakit-author-' . $author;
    if ((int)(Db::fetchOne('SELECT GET_LOCK(?, 15) acquired', [$name])['acquired'] ?? 0) !== 1) {
        throw new RuntimeException('Template is busy. Please retry.');
    }
    $locked[$author] = true;
    register_shutdown_function(static function () use ($name): void {
        try {
            Db::fetchOne('SELECT RELEASE_LOCK(?) released', [$name]);
        } catch (Throwable $e) {
            error_log('Unable to release template write lock.');
        }
    });
}

function activeCatalogRetirement(int $author, string $folder): ?array
{
    return Db::fetchOne('SELECT * FROM publication_retirements WHERE author_id = ? AND template_folder = ? AND active = 1', [$author, $folder]);
}

function assertCatalogTemplateWritable(int $author, string $folder): void
{
    catalogAuthorLock($author);
    if (activeCatalogRetirement($author, $folder) !== null) {
        throw new RuntimeException('This template folder is frozen for publication retirement. An administrator must cancel retirement before editing, packaging or resubmitting.');
    }
}

/** Check ancestors as well as descendants; resolving existing ancestors catches alias paths. */
function assertCatalogPathWritable(string $path, string $authorRoot): void
{
    if (!str_starts_with($path, '/')) $path = getcwd() . '/' . $path;
    $normalize = static function (string $value): string {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $value)) as $part) {
            if ($part === '..') {
                array_pop($parts);
            } elseif ($part !== '' && $part !== '.') {
                $parts[] = $part;
            }
        }
        return '/' . implode('/', $parts);
    };
    $root = realpath($authorRoot);
    if ($root === false) {
        return;
    }
    $lexical = $normalize($path);
    $ancestor = $lexical;
    $suffix = '';
    while (!file_exists($ancestor) && !is_link($ancestor) && dirname($ancestor) !== $ancestor) {
        $suffix = '/' . basename($ancestor) . $suffix;
        $ancestor = dirname($ancestor);
    }
    $resolved = realpath($ancestor);
    $paths = [$lexical, $resolved === false ? $lexical : $resolved . $suffix];
    $relevant = false;
    foreach ($paths as $candidate) {
        if ($candidate === $root || str_starts_with($candidate, $root . '/') || str_starts_with($root, rtrim($candidate, '/') . '/')) $relevant = true;
    }
    if (!$relevant) return;
    foreach ($paths as $candidate) {
        if (preg_match('#^' . preg_quote($root, '#') . '/(\d+)/#', $candidate, $match)) {
            catalogAuthorLock((int)$match[1]);
        }
    }
    foreach (Db::fetchAll('SELECT author_id, template_folder FROM publication_retirements WHERE active = 1') as $row) {
        $frozen = $root . '/' . (int)$row['author_id'] . '/templates/' . $row['template_folder'];
        foreach ($paths as $candidate) {
            $candidate = mb_strtolower(rtrim($candidate, '/'), 'UTF-8');
            $folded = mb_strtolower($frozen, 'UTF-8');
            if ($candidate === $folded || str_starts_with($candidate, $folded . '/') || str_starts_with($folded, $candidate . '/')) {
                throw new RuntimeException('Template folder is frozen for publication retirement; contact an administrator.');
            }
        }
    }
}

function assertCatalogDevelopmentWrite(string $path): void
{
    global $path_authorfiles;
    require_once __DIR__ . '/../../vendor/autoload.php';
    assertCatalogPathWritable($path, $path_authorfiles ?? dirname(__DIR__) . '/authorfiles');
}

/** Endpoint adapter: fail visibly rather than let legacy callers swallow a freeze. */
function guardCatalogWritePaths(array $paths, string $authorRoot, int $author = 0): void
{
    require_once __DIR__ . '/../../vendor/autoload.php';
    try {
        if ($author > 0) catalogAuthorLock($author);
        foreach ($paths as $path) assertCatalogPathWritable((string)$path, $authorRoot);
    } catch (Throwable $e) {
        http_response_code(409);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => $e->getMessage(), 'message' => $e->getMessage()]);
        exit;
    }
}

/**
 * The private root must already be provisioned outside both the application and
 * HTTP document root. Never default to /tmp or a public downloads directory.
 */
function catalogRetirementPrivateRoot(?string $configured = null, ?array $webRoots = null): string
{
    $root = realpath($configured ?? (string)getenv('CATALOG_RETIREMENT_PRIVATE_DIR'));
    if ($root === false || !is_dir($root) || !is_writable($root)) {
        throw new RuntimeException('Private retirement storage is not configured or writable.');
    }
    foreach ($webRoots ?? [defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 2), $_SERVER['DOCUMENT_ROOT'] ?? ''] as $webRoot) {
        $web = $webRoot === '' ? false : realpath($webRoot);
        if ($web !== false && ($root === $web || str_starts_with($root, $web . '/'))) {
            throw new RuntimeException('Retirement storage must be outside the web root.');
        }
    }
    if (!chmod($root, 0700)) {
        throw new RuntimeException('Cannot protect private retirement storage.');
    }
    return $root;
}

/** Reject symlinked ancestors and package roots. Nested links are not traversed. */
function catalogRetirementFolder(string $root, int $author, string $folder, bool $distributed = false): string
{
    if ($author <= 0 || !isSafeCatalogFolderName($folder) || str_contains($folder, '\\') || str_contains($folder, "\0")) {
        throw new RuntimeException('Unsafe template folder identity.');
    }
    $base = realpath($root);
    if ($base === false) {
        throw new RuntimeException('Template storage root is unavailable.');
    }
    $path = $base . ($distributed ? '/authors' : '') . '/' . $author . '/templates/' . $folder;
    $part = $base;
    foreach (explode('/', substr($path, strlen($base) + 1)) as $name) {
        $part .= '/' . $name;
        if (is_link($part) || (file_exists($part) && !is_dir($part))) {
            throw new RuntimeException('Template path contains a symlink or is not a directory.');
        }
    }
    return $path;
}

/** Entire folder, including hidden files and empty dirs; fail rather than omit links. */
function createVerifiedRetirementZip(string $source, string $destination): string
{
    if (!is_dir($source) || is_link($source)) {
        throw new RuntimeException('Author development folder is unavailable.');
    }
    if (is_link($destination)) throw new RuntimeException('Archive destination is a symlink.');
    $zip = new ZipArchive();
    if ($zip->open($destination, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Unable to create retirement archive.');
    }
    try {
        $expected = [];
        $zip->addEmptyDir(basename($source));
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($files as $file) {
            $name = basename($source) . '/' . substr($file->getPathname(), strlen($source) + 1);
            if ($file->isLink() || (!$file->isDir() && !$file->isFile())) {
                throw new RuntimeException('Author folder contains a symlink or special file. Resolve it before scheduling deletion.');
            }
            if ($file->isDir()) {
                if (!$zip->addEmptyDir($name)) {
                    throw new RuntimeException('Unable to archive a template directory.');
                }
            } else {
                $hash = hash_file('sha256', $file->getPathname());
                if ($hash === false || !$zip->addFile($file->getPathname(), $name)) {
                    throw new RuntimeException('Unable to archive a template file.');
                }
                $expected[$name] = $hash;
            }
        }
        if (!$zip->close()) {
            throw new RuntimeException('Unable to finish retirement archive.');
        }
        if (!chmod($destination, 0600) || $zip->open($destination, ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('Unable to verify retirement archive.');
        }
        foreach ($expected as $name => $hash) {
            $stream = $zip->getStream($name);
            if ($stream === false) {
                throw new RuntimeException('Retirement archive is missing a source file.');
            }
            $context = hash_init('sha256');
            hash_update_stream($context, $stream);
            fclose($stream);
            if (!hash_equals($hash, hash_final($context))) {
                throw new RuntimeException('Retirement archive verification failed.');
            }
        }
        $zip->close();
        $hash = hash_file('sha256', $destination);
        if ($hash === false) {
            throw new RuntimeException('Unable to checksum retirement archive.');
        }
        return $hash;
    } catch (Throwable $e) {
        try { $zip->close(); } catch (Throwable $ignored) {}
        if (file_exists($destination) && !unlink($destination)) {
            error_log('Failed retirement archive requires private-storage cleanup.');
        }
        throw $e;
    }
}

function catalogRetirementError(int $id, string $status, Throwable $error): void
{
    Db::execute('UPDATE publication_retirements SET status = ?, last_error = ?, attempts = attempts + 1 WHERE id = ? AND active = 1', [$status, $error->getMessage(), $id]);
}

/** Hide first and commit the freeze before archival/mail; failures stay visible and cancellable. */
function beginCatalogRetirement(int $pubId, string $operation, string $confirmation, int $admin): int
{
    if (!in_array($operation, ['unpublish', 'delete'], true)) {
        throw new InvalidArgumentException('Choose Unpublish or Schedule permanent deletion.');
    }
    $preview = catalogDeletionPreview($pubId);
    catalogAuthorLock((int)$preview['entry']['pub_author_ID']);
    return Db::transaction(static function () use ($pubId, $operation, $confirmation, $admin): int {
        $preview = catalogDeletionPreview($pubId, true);
        if (!$preview['package_allowed'] || !hash_equals($preview['confirmation'], $confirmation)) {
            throw new InvalidArgumentException('The package changed or has an unsafe identity. Reopen retirement and review all entries.');
        }
        $entry = $preview['entry'];
        if (activeCatalogRetirement((int)$entry['pub_author_ID'], $entry['pub_template_folder'])) {
            throw new InvalidArgumentException('This folder already has an active retirement. Use its dashboard actions.');
        }
        $id = Db::insertGetId(
            'INSERT INTO publication_retirements (author_id, template_folder, operation, status, requested_by, requested_at, visibility_snapshot) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [(int)$entry['pub_author_ID'], $entry['pub_template_folder'], $operation, $operation === 'delete' ? 'preparing' : 'unpublishing', $admin, time(), json_encode($preview['entries'], JSON_THROW_ON_ERROR)]
        );
        Db::execute('UPDATE publications SET pub_enable = 0 WHERE pub_author_ID = ? AND pub_template_folder = ?', [(int)$entry['pub_author_ID'], $entry['pub_template_folder']]);
        return $id;
    });
}

function notifyCatalogRetirement(int $id, string $authorRoot, string $privateRoot, string $baseUrl, ?callable $mailer = null, ?int $now = null): void
{
    $row = Db::fetchOne('SELECT * FROM publication_retirements WHERE id = ?', [$id]);
    if (!$row) throw new InvalidArgumentException('Unknown retirement.');
    catalogAuthorLock((int)$row['author_id']);
    try {
        Db::transaction(static function () use ($id, $authorRoot, $privateRoot, $baseUrl, $mailer, $now): void {
            $row = Db::fetchOne('SELECT * FROM publication_retirements WHERE id = ? FOR UPDATE', [$id]);
            if (!$row || !$row['active'] || $row['operation'] !== 'delete' || !in_array($row['status'], ['preparing', 'notification_failed'], true)) {
                throw new InvalidArgumentException('This retirement cannot be notified again.');
            }
            if (!preg_match('#^https://[^/]+(?:/.*)?$#D', $baseUrl)) {
                throw new RuntimeException('Configure an HTTPS CATALOG_RETIREMENT_BASE_URL.');
            }
            if ($mailer === null && defined('APP_ENV') && APP_ENV !== 'production') {
                throw new RuntimeException('Real warning-mail submission is required. Development email simulation cannot start a retirement countdown.');
            }
            $author = Db::fetchOne('SELECT login_email FROM users WHERE uid = ?', [(int)$row['author_id']]);
            $email = (string)($author['login_email'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $email)) {
                throw new RuntimeException('Author has no valid account email address.');
            }
            $source = catalogRetirementFolder($authorRoot, (int)$row['author_id'], $row['template_folder']);
            $archiveName = 'retirement-' . $id . '.zip';
            $checksum = createVerifiedRetirementZip($source, $privateRoot . '/' . $archiveName);
            $token = bin2hex(random_bytes(32));
            $start = $now ?? time();
            $downloadUntil = $start + 60 * 86400;
            $cleanupAfter = $start + 62 * 86400;
            // Fragments never reach HTTP access logs. The landing page posts the token.
            $link = rtrim($baseUrl, '/') . '/docs_factory/utilities/download_retired_template.php#token=' . $token;
            $body = "Your template folder \"{$row['template_folder']}\" and ALL related catalog publications have been unlisted and frozen for permanent deletion.\n\n"
                . "Download the verified archive of your entire development folder using this private link (anyone holding it can download):\n$link\n\n"
                . 'Download expires exactly ' . gmdate('Y-m-d H:i:s', $downloadUntil) . " UTC (60 days).\n"
                . 'Permanent cleanup is due ' . gmdate('Y-m-d H:i:s', $cleanupAfter) . " UTC (62 days), at the next daily housekeeping run.\n"
                . "Until cleanup, the development folder and distributed package remain unlisted on the server. Contact an administrator to cancel.\n"
                . "Previously created user documents and publishing history are preserved. Backup copies expire under the normal backup retention policy.\n";
            if (!($mailer ?? 'send_app_email')($email, 'Template scheduled for permanent deletion', $body, 'Content-Type: text/plain; charset=UTF-8')) {
                throw new RuntimeException('Warning email was not accepted. No deletion countdown has started. Retry notification or cancel retirement.');
            }
            Db::execute('UPDATE publication_retirements SET status = ?, archive_name = ?, archive_sha256 = ?, token_hash = ?, notified_email = ?, notified_at = ?, download_until = ?, cleanup_after = ?, last_error = NULL WHERE id = ?',
                ['pending', $archiveName, $checksum, hash('sha256', $token), $email, $start, $downloadUntil, $cleanupAfter, $id]);
        });
    } catch (Throwable $e) {
        if ($e instanceof InvalidArgumentException) throw $e;
        catalogRetirementError($id, 'notification_failed', $e);
        throw $e;
    }
}

function cancelCatalogRetirement(int $id, int $admin): void
{
    $row = Db::fetchOne('SELECT * FROM publication_retirements WHERE id = ?', [$id]);
    if (!$row) throw new InvalidArgumentException('Unknown retirement.');
    catalogAuthorLock((int)$row['author_id']);
    Db::transaction(static function () use ($id, $admin): void {
        $row = Db::fetchOne('SELECT * FROM publication_retirements WHERE id = ? FOR UPDATE', [$id]);
        if (!$row || !$row['active'] || $row['operation'] !== 'delete' || $row['cleanup_started_at'] !== null) {
            throw new InvalidArgumentException('Cleanup has started or this retirement is no longer cancellable.');
        }
        foreach (json_decode($row['visibility_snapshot'], true, 512, JSON_THROW_ON_ERROR) as $entry) {
            Db::execute('UPDATE publications SET pub_enable = ?, pub_pin_order = ? WHERE pub_id = ? AND pub_author_ID = ? AND pub_template_folder = ?',
                [(int)$entry['pub_enable'], $entry['pub_pin_order'], (int)$entry['pub_id'], (int)$row['author_id'], $row['template_folder']]);
        }
        Db::execute("UPDATE publication_retirements SET active = NULL, status = 'canceled', token_hash = NULL, canceled_by = ?, finished_at = ?, last_error = NULL WHERE id = ?", [$admin, time(), $id]);
    });
}

/** Idempotent, narrowly scoped cleanup. Record its irreversible boundary BEFORE deleting files. */
function cleanupCatalogRetirement(int $id, string $authorRoot, string $publicationsRoot, string $privateRoot, ?int $now = null): void
{
    $now ??= time();
    $row = Db::fetchOne('SELECT * FROM publication_retirements WHERE id = ?', [$id]);
    if (!$row) throw new InvalidArgumentException('Unknown retirement.');
    catalogAuthorLock((int)$row['author_id']);
    $started = false;
    try {
        $row = Db::transaction(static function () use ($id, $now): array {
            $row = Db::fetchOne('SELECT * FROM publication_retirements WHERE id = ? FOR UPDATE', [$id]);
            if (!$row || !$row['active']) throw new InvalidArgumentException('Retirement is not active.');
            if ($row['operation'] === 'delete' && ($row['notified_at'] === null || $row['cleanup_after'] === null || (int)$row['cleanup_after'] > $now)) {
                throw new InvalidArgumentException('Permanent cleanup is not due.');
            }
            Db::execute("UPDATE publication_retirements SET cleanup_started_at = COALESCE(cleanup_started_at, ?), status = 'cleaning', token_hash = NULL WHERE id = ?", [$now, $id]);
            return $row;
        });
        $started = true;
        $package = catalogRetirementFolder($publicationsRoot, (int)$row['author_id'], $row['template_folder'], true);
        if (file_exists($package)) removeCatalogDeletionTree($package);
        if ($row['operation'] === 'delete') {
            $source = catalogRetirementFolder($authorRoot, (int)$row['author_id'], $row['template_folder']);
            if (file_exists($source)) removeCatalogDeletionTree($source);
        }
        // Also removes an orphan created before a failed notification transaction.
        if ($row['operation'] === 'delete') {
            $archive = $privateRoot . '/retirement-' . $id . '.zip';
            if (is_link($archive)) throw new RuntimeException('Private archive unexpectedly became a symlink.');
            if (file_exists($archive) && !unlink($archive)) throw new RuntimeException('Unable to remove private archive.');
        }
        Db::transaction(static function () use ($row, $id, $now): void {
            foreach (Db::fetchAll('SELECT pub_id FROM publications WHERE pub_author_ID = ? AND pub_template_folder = ?', [(int)$row['author_id'], $row['template_folder']]) as $entry) {
                Db::execute('UPDATE published SET pub_id = NULL WHERE pub_id = ?', [(int)$entry['pub_id']]);
            }
            Db::execute('DELETE FROM publications WHERE pub_author_ID = ? AND pub_template_folder = ?', [(int)$row['author_id'], $row['template_folder']]);
            Db::execute("UPDATE publication_retirements SET active = NULL, status = 'completed', finished_at = ?, last_error = NULL WHERE id = ?", [$now, $id]);
        });
    } catch (Throwable $e) {
        if ($started) catalogRetirementError($id, 'cleanup_failed', $e);
        throw $e;
    }
}

function retirementDownloadArchive(string $token, string $privateRoot, ?int $now = null): array
{
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) throw new RuntimeException('Download unavailable.');
    $row = Db::fetchOne("SELECT * FROM publication_retirements WHERE token_hash = ? AND active = 1 AND status = 'pending'", [hash('sha256', $token)]);
    if (!$row || (int)$row['download_until'] <= ($now ?? time())) throw new RuntimeException('Download unavailable or expired.');
    $name = 'retirement-' . (int)$row['id'] . '.zip';
    $path = $privateRoot . '/' . $name;
    if ($row['archive_name'] !== $name || is_link($path) || !is_file($path) || !hash_equals((string)$row['archive_sha256'], (string)hash_file('sha256', $path))) {
        throw new RuntimeException('Download archive is unavailable or failed verification. Contact an administrator.');
    }
    return ['path' => $path, 'filename' => 'template-archive-' . (int)$row['id'] . '.zip'];
}
