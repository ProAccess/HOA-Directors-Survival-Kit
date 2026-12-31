<?php
/**
 * Daily housekeeping: removes generated files that have outlived their settings in
 * $publish_config['cleanup_config'] (docs_factory/config.php).
 *
 *   - Test-publish output at the top of each template folder (HTML/PDF/Word/LaTeX and
 *     the *_html_support/ and legacy *_files/ assets) older than test_output_days. 0 keeps it, which is the
 *     default on developer machines (APP_ENV other than 'production').
 *   - HTML download packages in temp_package (and legacy temp) older than temp_file_max_age.
 *   - *_pre-optimized.md debug snapshots older than test_debug_file_max_age.
 *   - Unclaimed guest associations unused for guest_profile_days (0 keeps them, the
 *     default on developer machines).
 *   - Abandoned project-root catalog/packaging test fixtures older than 24 hours;
 *     active test locks and symbolic links are preserved.
 *   - Due publication retirements and failed-cleanup retries; active development
 *     folders are protected from ordinary output/debug retention.
 *
 * On the server, scripts/vps_ops_agent.py runs it daily as the web user and records the
 * result in Site Administration's Recent activity. Command line only:
 *
 *   php docs_factory/utilities/housekeeping.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** Newest modification time of a file or anything inside a folder (links not followed). */
function housekeepingNewest(string $path): int
{
    $newest = (int)@lstat($path)['mtime'];
    if (is_dir($path) && !is_link($path)) {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($items as $item) {
            $newest = max($newest, (int)@lstat($item->getPathname())['mtime']);
        }
    }
    return $newest;
}

/** Deletes a file, or a folder and its contents, without following links. Returns bytes freed. */
function housekeepingRemove(string $path, bool $strict = false): int
{
    if (is_link($path) || !is_dir($path)) {
        $bytes = is_link($path) ? 0 : (int)@filesize($path);
        if (@unlink($path)) return $bytes;
        if ($strict) throw new RuntimeException("Failed to remove housekeeping file: $path");
        return 0;
    }
    $bytes = 0;
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $itemPath = $item->getPathname();
        if ($item->isDir() && !$item->isLink()) {
            if (!@rmdir($itemPath) && $strict) {
                throw new RuntimeException("Failed to remove housekeeping directory: $itemPath");
            }
        } else {
            $bytes += $item->isLink() ? 0 : (int)$item->getSize();
            if (!@unlink($itemPath) && $strict) {
                throw new RuntimeException("Failed to remove housekeeping file: $itemPath");
            }
        }
    }
    if (!@rmdir($path) && $strict) {
        throw new RuntimeException("Failed to remove housekeeping directory: $path");
    }
    return $bytes;
}

/** Removes only expired, inactive test fixtures directly under the project root. */
function housekeepingTestFixtures(string $projectRoot, int $now): array
{
    $result = ['items' => 0, 'bytes' => 0];
    foreach (new FilesystemIterator($projectRoot, FilesystemIterator::SKIP_DOTS) as $entry) {
        if ($entry->isLink() || !$entry->isDir()
            || !preg_match('/^\.(?:catalog-(?:freeze|submit)-[a-f0-9]{12}|package-manifest-[a-f0-9]{16})$/D', $entry->getFilename())) {
            continue;
        }
        $path = $entry->getPathname();
        if (housekeepingNewest($path) >= $now - 86400) continue;
        $lockPath = "$path/.test-active.lock";
        if (is_link($lockPath)) continue;
        $lock = null;
        try {
            if (file_exists($lockPath)) {
                if (!is_file($lockPath) || !($lock = @fopen($lockPath, 'r+'))) {
                    throw new RuntimeException("Cannot open test fixture lock: $lockPath");
                }
                $wouldBlock = 0;
                if (!flock($lock, LOCK_EX | LOCK_NB, $wouldBlock)) {
                    if ($wouldBlock) continue;
                    throw new RuntimeException("Cannot acquire test fixture lock: $lockPath");
                }
            }
            clearstatcache();
            if (is_link($path) || housekeepingNewest($path) >= $now - 86400) continue;
            $result['bytes'] += housekeepingRemove($path, true);
            $result['items']++;
        } finally {
            if (is_resource($lock)) fclose($lock);
        }
    }
    return $result;
}

/**
 * Removes expired test-publish output from the top level of each template folder.
 * Returns ['items' => count, 'bytes' => freed].
 */
function housekeepingTestOutputs(string $authorfilesRoot, int $days, array $extensions, int $now): array
{
    $result = ['items' => 0, 'bytes' => 0];
    if ($days <= 0) {
        return $result;
    }
    $cutoff = $now - $days * 86400;
    $extensions = array_map('strtolower', $extensions);
    foreach (glob(rtrim($authorfilesRoot, '/') . '/*/templates/*', GLOB_ONLYDIR) ?: [] as $template) {
        if (is_link($template)) {
            continue;
        }
        if (housekeepingRetirementFrozen($template)) continue;
        $names = scandir($template) ?: [];
        $expiredHtml = [];
        $assetNames = [];
        foreach ($names as $name) {
            $path = "$template/$name";
            if (is_dir($path) && !is_link($path) && \HOAKit\HtmlSupportAssets::isSupportFolder($name)) {
                $assetNames[] = $name;
            }
            if (is_file($path) && !is_link($path) && strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'html'
                && in_array('html', $extensions, true) && housekeepingNewest($path) < $cutoff) {
                $expiredHtml[] = $path;
            }
        }
        $referencedAssets = \HOAKit\HtmlSupportAssets::referencedFolders($template, $assetNames, $expiredHtml);
        foreach ($names as $name) {
            $path = "$template/$name";
            $isOutputFile = is_file($path) && !is_link($path) && in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), $extensions, true);
            $isAssetFolder = is_dir($path) && !is_link($path)
                && \HOAKit\HtmlSupportAssets::isSupportFolder($name)
                && !in_array($name, $referencedAssets, true);
            if (($isOutputFile || $isAssetFolder) && housekeepingNewest($path) < $cutoff) {
                $result['bytes'] += housekeepingRemove($path);
                $result['items']++;
            }
        }
    }
    return $result;
}

/** Removes expired HTML download packages and empty temp folders in each association's documents. */
function housekeepingDownloadPackages(string $userfilesRoot, int $maxAgeSeconds, int $now, ?string $authorfilesRoot = null): array
{
    $result = ['items' => 0, 'bytes' => 0];
    $tempDirs = [];
    foreach (['temp', 'temp_package'] as $name) {
        array_push($tempDirs, ...(glob(rtrim($userfilesRoot, '/') . '/*/documents/' . $name, GLOB_ONLYDIR) ?: []));
        if ($authorfilesRoot !== null) {
            array_push($tempDirs, ...(glob(rtrim($authorfilesRoot, '/') . '/*/templates/' . $name, GLOB_ONLYDIR) ?: []));
        }
    }
    foreach ($tempDirs as $tempDir) {
        if (is_link($tempDir)) {
            continue;
        }
        foreach (glob("$tempDir/html_pkg_*", GLOB_ONLYDIR) ?: [] as $package) {
            if (housekeepingNewest($package) < $now - $maxAgeSeconds) {
                $result['bytes'] += housekeepingRemove($package);
                $result['items']++;
            }
        }
        if (count(scandir($tempDir) ?: []) === 2) {
            @rmdir($tempDir);
        }
    }
    return $result;
}

/** Retain referenced HTML dependencies, pruning only old, generated orphan folders. */
function housekeepingLegacyHtmlSupport(string $authorfilesRoot, int $now): int
{
    $removed = 0;
    foreach (glob(rtrim($authorfilesRoot, '/') . '/*/templates/*', GLOB_ONLYDIR) ?: [] as $template) {
        if (is_link($template) || housekeepingRetirementFrozen($template)) continue;
        $removed += \HOAKit\HtmlSupportAssets::pruneLegacy($template, $now - 86400);
    }
    return $removed;
}

/** Removes expired *_pre-optimized.md debug snapshots anywhere under the given roots. */
function housekeepingDebugSnapshots(array $roots, int $maxAgeSeconds, int $now): array
{
    $result = ['items' => 0, 'bytes' => 0];
    foreach ($roots as $root) {
        if (!is_dir($root)) {
            continue;
        }
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (housekeepingRetirementFrozen($file->getPathname())) continue;
            if ($file->isFile() && !$file->isLink() && preg_match('/_pre-optimized\.md$/i', $file->getFilename())
                && $file->getMTime() < $now - $maxAgeSeconds) {
                $size = (int)$file->getSize();
                if (@unlink($file->getPathname())) {
                    $result['items']++;
                    $result['bytes'] += $size;
                }
            }
        }
    }
    return $result;
}

/**
 * Removes unclaimed guest associations (a guest key in .access.json, no account members)
 * whose folder has had no activity for $days. Guest use touches .access.json daily, so this
 * only removes profiles nobody has opened. Claimed and pre-access-control profiles are kept.
 */
function housekeepingGuestAssociations(int $days, int $now): array
{
    $result = ['items' => 0, 'bytes' => 0];
    if ($days <= 0) {
        return $result;
    }
    require_once __DIR__ . '/association_access.php';
    hoaRequireAssociationAccessTable(); // Without the members table, ownership is unknown: delete nothing
    foreach (glob(hoaUserfilesRoot() . '*', GLOB_ONLYDIR) ?: [] as $dir) {
        $assnId = basename($dir);
        if (is_link($dir) || !hoaValidAssociationID($assnId) || !is_file("$dir/.access.json")) continue;
        $removed = hoaWithAssociationLock($assnId, static function () use ($dir, $assnId, $days, $now): ?int {
            if (!is_dir($dir) || is_link($dir) || hoaReadAccessFile($assnId)['guest_key_hashes'] === []
                || hoaAssociationMembers($assnId) !== [] || housekeepingNewest($dir) >= $now - $days * 86400) {
                return null;
            }
            return housekeepingRemove($dir, true);
        });
        if ($removed !== null) {
            $result['bytes'] += $removed;
            $result['items']++;
            error_log("Housekeeping: removed unclaimed guest association $assnId after $days days unused");
        }
    }
    return $result;
}

/**
 * Waits for the database, which may still be starting when the job runs at login
 * (the Mac's LaunchAgent uses RunAtLoad and MAMP starts MySQL afterwards).
 * Returns true once $probe succeeds, false when $timeoutSecs passes first.
 */
function housekeepingWaitForDatabase(callable $probe, int $timeoutSecs, int $intervalSecs = 10, ?callable $sleep = null): bool
{
    $sleep ??= static function (int $secs): void { sleep($secs); };
    for ($waited = 0; ; $waited += $intervalSecs) {
        if ($probe()) return true;
        if ($waited + $intervalSecs > $timeoutSecs) return false;
        $sleep($intervalSecs);
    }
}

function housekeepingDatabaseReachable(): bool
{
    // mysqli_report() returns a success flag, not the old mode, so read the mode from the driver.
    $previous = (new mysqli_driver())->report_mode;
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $db = new mysqli(getenv('DB_HOST') ?: 'localhost', getenv('DB_USER') ?: 'root',
            getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : 'root', getenv('DB_NAME') ?: 'hoa_kit');
        $db->close();
        return true;
    } catch (Throwable $e) {
        return false;
    } finally {
        mysqli_report($previous);
    }
}

function housekeepingSize(int $bytes): string
{
    return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : round($bytes / 1024) . ' KB';
}

function housekeepingRetirementFrozen(string $path): bool
{
    // The snapshot is useful for tests and canceled folders, but a live check
    // under the writer lock also protects retirements started during this run.
    $root = $GLOBALS['housekeeping_author_root'] ?? null;
    if ($root !== null && str_starts_with($path, rtrim($root, '/') . '/')) {
        $relative = substr($path, strlen(rtrim($root, '/')) + 1);
        $parts = explode('/', $relative);
        if (count($parts) >= 3 && ctype_digit($parts[0]) && $parts[1] === 'templates') {
            catalogAuthorLock((int)$parts[0]);
            if (activeCatalogRetirement((int)$parts[0], $parts[2]) !== null) return true;
        }
    }
    foreach ($GLOBALS['housekeeping_retirement_folders'] ?? [] as $folder) {
        if ($path === $folder || str_starts_with($path, $folder . '/')) return true;
    }
    return false;
}

/** Failures are durable in the dashboard and also fail the server-ops job. */
function housekeepingCatalogRetirements(string $authorRoot, string $publicationsRoot, string $privateRoot, int $now): array
{
    $result = ['completed' => 0, 'failed' => 0];
    foreach (\HOAKit\Db::fetchAll('SELECT * FROM publication_retirements WHERE active = 1 AND (operation = ? OR (notified_at IS NOT NULL AND cleanup_after <= ?))', ['unpublish', $now]) as $row) {
        try {
            cleanupCatalogRetirement((int)$row['id'], $authorRoot, $publicationsRoot, $privateRoot, $now);
            $result['completed']++;
        } catch (Throwable $e) {
            $result['failed']++;
            fwrite(STDERR, 'Retirement #' . (int)$row['id'] . ' cleanup failed: ' . $e->getMessage() . "\n");
        }
    }
    foreach (\HOAKit\Db::fetchAll("SELECT id FROM publication_retirements WHERE status = 'canceled'") as $row) {
        $archive = $privateRoot . '/retirement-' . (int)$row['id'] . '.zip';
        if ((file_exists($archive) || is_link($archive)) && !unlink($archive)) {
            $result['failed']++;
            \HOAKit\Db::execute('UPDATE publication_retirements SET last_error = ? WHERE id = ?', ['Unable to purge canceled private archive.', (int)$row['id']]);
        } else {
            \HOAKit\Db::execute('UPDATE publication_retirements SET last_error = NULL WHERE id = ?', [(int)$row['id']]);
        }
    }
    return $result;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require_once __DIR__ . '/../config.php';
    set_exception_handler(static function (Throwable $e): void {
        fwrite(STDERR, 'Housekeeping failed: ' . $e->getMessage() . "\n");
        exit(1);
    });
    require_once __DIR__ . '/../../vendor/autoload.php';
    require_once __DIR__ . '/publication_retirement.php';
    $settings = $publish_config['cleanup_config'] ?? [];
    if (!housekeepingWaitForDatabase('housekeepingDatabaseReachable', 600)) {
        throw new RuntimeException('The database did not become available within 10 minutes.');
    }
    $now = time();
    $fixtures = housekeepingTestFixtures(dirname(__DIR__, 2), $now);
    echo "Abandoned test fixtures: removed {$fixtures['items']} item(s), " . housekeepingSize($fixtures['bytes']) . ".\n";
    $auditRemoved = \HOAKit\AI\AiUsageAudit::prune();
    echo "AI usage audit: removed {$auditRemoved} record(s) older than one year (UTC).\n";
    $days = (int)($settings['test_output_days'] ?? 0);
    // Missing migration/private storage must never silently turn cleanup into a success.
    try {
        $retirements = housekeepingCatalogRetirements($path_authorfiles, $path_publications, catalogRetirementPrivateRoot(), $now);
        $GLOBALS['housekeeping_retirement_folders'] = [];
        $GLOBALS['housekeeping_author_root'] = $path_authorfiles;
        foreach (\HOAKit\Db::fetchAll('SELECT author_id, template_folder FROM publication_retirements WHERE active = 1') as $row) {
            $GLOBALS['housekeeping_retirement_folders'][] = rtrim($path_authorfiles, '/') . '/' . (int)$row['author_id'] . '/templates/' . $row['template_folder'];
        }
        echo "Publication retirements: {$retirements['completed']} completed, {$retirements['failed']} failed.\n";
    } catch (Throwable $e) {
        fwrite(STDERR, 'Publication retirement housekeeping failed: ' . $e->getMessage() . "\n");
        exit(1);
    }

    $outputs = housekeepingTestOutputs((string)$path_authorfiles, $days,
        (array)($settings['test_output_extensions'] ?? ['html', 'pdf', 'docx', 'tex']), $now);
    $packages = housekeepingDownloadPackages((string)$path_userfiles, (int)($settings['temp_file_max_age'] ?? 86400), $now,
        (string)$path_authorfiles);
    $legacySupport = housekeepingLegacyHtmlSupport((string)$path_authorfiles, $now);
    echo "Unreferenced legacy HTML support folders: removed $legacySupport.\n";
    $snapshots = housekeepingDebugSnapshots([(string)$path_userfiles, (string)$path_authorfiles],
        (int)($settings['test_debug_file_max_age'] ?? 1800), $now);
    $guestDays = (int)($settings['guest_profile_days'] ?? 0);
    $guestFailed = false;
    try {
        $guests = housekeepingGuestAssociations($guestDays, $now);
    } catch (Throwable $e) {
        $guests = ['items' => 0, 'bytes' => 0];
        $guestFailed = true;
        fwrite(STDERR, 'Guest association cleanup failed: ' . $e->getMessage() . "\n");
    }

    echo $days > 0
        ? "Test-publish output older than $days days: removed {$outputs['items']} item(s), " . housekeepingSize($outputs['bytes']) . ".\n"
        : "Test-publish output is kept on this machine (test_output_days is 0).\n";
    echo "HTML download packages: removed {$packages['items']}. Debug snapshots: removed {$snapshots['items']}.\n";
    echo $guestDays > 0
        ? "Unclaimed guest profiles unused for $guestDays days: removed {$guests['items']}, " . housekeepingSize($guests['bytes']) . ".\n"
        : "Unclaimed guest profiles are kept on this machine (guest_profile_days is 0).\n";
    $freed = $outputs['bytes'] + $packages['bytes'] + $snapshots['bytes'] + $fixtures['bytes'] + $guests['bytes'];
    echo "Cleanup complete: " . ($outputs['items'] + $packages['items'] + $snapshots['items'] + $fixtures['items'] + $guests['items']) . " item(s) removed, "
        . housekeepingSize($freed) . " freed.\n";
    exit($retirements['failed'] > 0 || $guestFailed ? 1 : 0);
}
