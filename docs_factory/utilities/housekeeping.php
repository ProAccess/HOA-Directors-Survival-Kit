<?php
/**
 * Daily housekeeping: removes generated files that have outlived their settings in
 * $publish_config['cleanup_config'] (docs_factory/config.php).
 *
 *   - Test-publish output at the top of each template folder (HTML/PDF/Word/LaTeX and
 *     the *_files/ web assets) older than test_output_days. 0 keeps it, which is the
 *     default on developer machines (APP_ENV other than 'production').
 *   - HTML download packages (documents/temp/html_pkg_*) older than temp_file_max_age.
 *   - *_pre-optimized.md debug snapshots older than test_debug_file_max_age.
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
function housekeepingRemove(string $path): int
{
    if (is_link($path) || !is_dir($path)) {
        $bytes = is_link($path) ? 0 : (int)@filesize($path);
        return @unlink($path) ? $bytes : 0;
    }
    $bytes = 0;
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $itemPath = $item->getPathname();
        if ($item->isDir() && !$item->isLink()) {
            @rmdir($itemPath);
        } else {
            $bytes += $item->isLink() ? 0 : (int)$item->getSize();
            @unlink($itemPath);
        }
    }
    @rmdir($path);
    return $bytes;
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
        foreach (scandir($template) ?: [] as $name) {
            $path = "$template/$name";
            $isOutputFile = is_file($path) && !is_link($path) && in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), $extensions, true);
            $isAssetFolder = is_dir($path) && !is_link($path) && str_ends_with($name, '_files');
            if (($isOutputFile || $isAssetFolder) && housekeepingNewest($path) < $cutoff) {
                $result['bytes'] += housekeepingRemove($path);
                $result['items']++;
            }
        }
    }
    return $result;
}

/** Removes expired HTML download packages and empty temp folders in each association's documents. */
function housekeepingDownloadPackages(string $userfilesRoot, int $maxAgeSeconds, int $now): array
{
    $result = ['items' => 0, 'bytes' => 0];
    foreach (glob(rtrim($userfilesRoot, '/') . '/*/documents/temp', GLOB_ONLYDIR) ?: [] as $tempDir) {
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

function housekeepingSize(int $bytes): string
{
    return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : round($bytes / 1024) . ' KB';
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require_once __DIR__ . '/../config.php';
    $settings = $publish_config['cleanup_config'] ?? [];
    $now = time();
    $days = (int)($settings['test_output_days'] ?? 0);

    $outputs = housekeepingTestOutputs((string)$path_authorfiles, $days,
        (array)($settings['test_output_extensions'] ?? ['html', 'pdf', 'docx', 'tex']), $now);
    $packages = housekeepingDownloadPackages((string)$path_userfiles, (int)($settings['temp_file_max_age'] ?? 86400), $now);
    $snapshots = housekeepingDebugSnapshots([(string)$path_userfiles, (string)$path_authorfiles],
        (int)($settings['test_debug_file_max_age'] ?? 1800), $now);

    echo $days > 0
        ? "Test-publish output older than $days days: removed {$outputs['items']} item(s), " . housekeepingSize($outputs['bytes']) . ".\n"
        : "Test-publish output is kept on this machine (test_output_days is 0).\n";
    echo "HTML download packages: removed {$packages['items']}. Debug snapshots: removed {$snapshots['items']}.\n";
    $freed = $outputs['bytes'] + $packages['bytes'] + $snapshots['bytes'];
    echo "Cleanup complete: " . ($outputs['items'] + $packages['items'] + $snapshots['items']) . " item(s) removed, "
        . housekeepingSize($freed) . " freed.\n";
}
