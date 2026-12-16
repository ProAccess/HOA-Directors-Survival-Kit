<?php
declare(strict_types=1);

namespace HOAKit;

require_once dirname(__DIR__) . '/utilities/catalog_submission.php';

final class CatalogPackageImport
{
    public const MAX_ZIP_BYTES = 209715200;
    public const MAX_EXPANDED_BYTES = 536870912;
    public const MAX_ENTRIES = 10000;

    private string $root;

    public function __construct(string $privateRoot, private int $authorId, private string $publicationsRoot)
    {
        $privateRoot = \catalogRetirementPrivateRoot($privateRoot);
        if ($authorId <= 0) throw new \RuntimeException('Invalid remote author identity.');
        $base = $privateRoot . '/catalog-import';
        if (is_link($base) || (!is_dir($base) && !mkdir($base, 0700))) {
            throw new \RuntimeException('Cannot prepare private publication staging.');
        }
        $this->root = $base . '/' . $authorId;
        if (is_link($this->root) || (!is_dir($this->root) && !mkdir($this->root, 0700))) {
            throw new \RuntimeException('Cannot prepare private publication staging.');
        }
        if (!chmod($this->root, 0700)) throw new \RuntimeException('Cannot protect publication staging.');
    }

    public function stage(string $zipPath, string $templateName): array
    {
        if (!\isSafeCatalogFolderName($templateName) || is_link($zipPath) || !is_file($zipPath)) {
            throw new \RuntimeException('Invalid template package.');
        }
        $size = filesize($zipPath);
        if ($size === false || $size <= 0 || $size > self::MAX_ZIP_BYTES) {
            throw new \RuntimeException('Package ZIP must be nonempty and no larger than 200 MiB.');
        }
        \assertCatalogTemplateWritable($this->authorId, $templateName);
        $this->prune();
        $id = bin2hex(random_bytes(16));
        $dir = $this->root . '/' . $id;
        if (!mkdir($dir, 0700)) throw new \RuntimeException('Cannot create a private staging directory.');
        try {
            if (!copy($zipPath, $dir . '/upload.zip') || !chmod($dir . '/upload.zip', 0600)) {
                throw new \RuntimeException('Cannot stage the uploaded ZIP.');
            }
            self::extractArchive($dir . '/upload.zip', $dir . '/package');
            $details = \catalogPackageDetails($dir . '/package', $templateName, true);
            $existing = \findCatalogPublicationsForTemplate($this->authorId, $templateName);
            $keys = array_column(array_column($details['entries'], 'publication'), 'id');
            foreach ($existing as $entry) {
                if (!in_array($entry['pub_publication_key'], $keys, true)) {
                    throw new \RuntimeException('This release omits an existing catalog publication. Retain its manifest entry or remove it from the catalog before replacing the package.');
                }
                $existingByKey = array_column($existing, null, 'pub_publication_key');
            }
            $job = [
                'id' => $id, 'authorId' => $this->authorId, 'templateName' => $templateName,
                'status' => 'ready', 'createdAt' => time(), 'bytes' => $size,
                'packageHash' => \catalogPackageFingerprint($dir . '/package'),
                'catalogSnapshot' => $this->snapshot($templateName),
                'publications' => array_map(static fn(array $entry): array => [
                    'id' => $entry['publication']['id'], 'title' => $entry['metadata']['title'],
                    'entryFile' => $entry['publication']['entry_file'],
                    'enabled' => !isset($existingByKey[$entry['publication']['id']]) ||
                        ((int)$existingByKey[$entry['publication']['id']]['pub_enable'] === 1 &&
                        (int)$existingByKey[$entry['publication']['id']]['pub_author_withdrawn'] === 0),
                ], $details['entries']),
                'replacing' => count($existing) > 0 || is_dir($this->destination($templateName)),
            ];
            $job['confirmation'] = hash('sha256', json_encode($job, JSON_THROW_ON_ERROR));
            $this->write($dir, $job);
            if (!unlink($dir . '/upload.zip')) throw new \RuntimeException('Cannot remove the staged ZIP.');
            return $this->publicStatus($job);
        } catch (\Throwable $error) {
            \removeCatalogDeletionTree($dir);
            throw $error;
        }
    }

    public static function extractArchive(string $zipPath, string $destination): void
    {
        if (file_exists($destination) || is_link($destination)) throw new \RuntimeException('Extraction directory already exists.');
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CHECKCONS) !== true) throw new \RuntimeException('Cannot read a valid package ZIP.');
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRIES) throw new \RuntimeException('Package ZIP has too many entries or is empty.');
            $entries = [];
            $nodes = [];
            $total = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                if ($stat === false) throw new \RuntimeException('Cannot inspect ZIP entry.');
                $name = $stat['name'];
                $path = rtrim($name, '/');
                if ($path === '' || str_contains($path, '\\') || str_contains($path, ':') || str_starts_with($path, '/') ||
                    preg_match('/[\x00-\x1f\x7f]/', $path)) throw new \RuntimeException('ZIP contains an unsafe path.');
                $parts = explode('/', $path);
                $prefix = '';
                foreach ($parts as $partIndex => $part) {
                    if ($part === '' || str_starts_with($part, '.')) throw new \RuntimeException('ZIP contains a hidden or traversing path: "' . $name . '".');
                    $prefix .= ($prefix === '' ? '' : '/') . $part;
                    $nodeKey = strtolower($prefix);
                    $directory = $partIndex < count($parts) - 1 || str_ends_with($name, '/');
                    if (isset($nodes[$nodeKey]) && ($nodes[$nodeKey]['name'] !== $prefix || $nodes[$nodeKey]['directory'] !== $directory)) {
                        throw new \RuntimeException('ZIP contains duplicate or case-conflicting paths.');
                    }
                    $nodes[$nodeKey] = ['name' => $prefix, 'directory' => $directory];
                }
                if (preg_match('/\.(?:php\d*|phtml|phar|cgi|pl|py|sh|exe|dll|so)(?:\.|$)/i', $path)) {
                    throw new \RuntimeException('ZIP contains an executable web/server file.');
                }
                $key = strtolower($path);
                if (isset($entries[$key])) throw new \RuntimeException('ZIP contains duplicate or case-conflicting paths.');
                $entries[$key] = true;
                $opsys = $attributes = 0;
                if (!$zip->getExternalAttributesIndex($index, $opsys, $attributes)) throw new \RuntimeException('Cannot inspect ZIP entry attributes.');
                $type = ($attributes >> 16) & 0170000;
                if ($opsys === \ZipArchive::OPSYS_UNIX && !in_array($type, [0, 0100000, 0040000], true)) {
                    throw new \RuntimeException('ZIP contains a symbolic link or non-regular entry.');
                }
                if (($stat['encryption_method'] ?? 0) !== 0) throw new \RuntimeException('Encrypted ZIP entries are not supported.');
                if ($stat['size'] > self::MAX_EXPANDED_BYTES - $total) throw new \RuntimeException('Expanded package exceeds 512 MiB.');
                $total += $stat['size'];
            }
            if (!mkdir($destination, 0700)) throw new \RuntimeException('Cannot create the extraction directory.');
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                $path = $destination . '/' . rtrim($stat['name'], '/');
                if (str_ends_with($stat['name'], '/')) {
                    if (!is_dir($path) && !mkdir($path, 0700, true)) throw new \RuntimeException('Cannot extract package directory.');
                    continue;
                }
                if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0700, true)) throw new \RuntimeException('Cannot extract package parent directory.');
                $input = $zip->getStream($stat['name']);
                $output = fopen($path, 'xb');
                if ($input === false || $output === false) {
                    if (is_resource($input)) fclose($input);
                    if (is_resource($output)) fclose($output);
                    throw new \RuntimeException('Cannot extract package file.');
                }
                try {
                    $copied = stream_copy_to_stream($input, $output, $stat['size'] + 1);
                } finally {
                    fclose($input);
                    fclose($output);
                }
                if ($copied !== $stat['size'] || !chmod($path, 0600) ||
                    hash_file('crc32b', $path) !== sprintf('%08x', $stat['crc'] & 0xffffffff)) {
                    throw new \RuntimeException('Extracted package file failed verification.');
                }
            }
        } finally {
            $zip->close();
        }
    }

    public function status(string $id): array
    {
        return $this->publicStatus($this->read($this->directory($id)));
    }

    public function publish(string $id, string $confirmation, ?bool $catalogHidden = null): array
    {
        $dir = $this->directory($id);
        $lock = fopen($dir . '/lock', 'c');
        if ($lock === false) throw new \RuntimeException('Cannot lock the staged publication.');
        try {
            if (!chmod($dir . '/lock', 0600) || !flock($lock, LOCK_EX | LOCK_NB)) {
                throw new \RuntimeException('Another publication request is running. Check status shortly.');
            }
            $job = $this->read($dir);
            if (!hash_equals($job['confirmation'], $confirmation)) throw new \RuntimeException('Publication confirmation does not match.');
            if ($job['status'] === 'completed') return $this->publicStatus($job);
            if ($job['status'] !== 'ready') throw new \RuntimeException('This release cannot be retried automatically. Check its status and contact an administrator.');
            if ($job['createdAt'] < time() - 86400) throw new \RuntimeException('Staged release expired. Prepare the package again.');
            \assertCatalogTemplateWritable($this->authorId, $job['templateName']);
            if (!hash_equals($job['catalogSnapshot'], $this->snapshot($job['templateName']))) {
                throw new \RuntimeException('The live catalog changed after review. Prepare a fresh release and review it again.');
            }
            if (!hash_equals($job['packageHash'], \catalogPackageFingerprint($dir . '/package'))) {
                throw new \RuntimeException('The staged package changed. Prepare it again.');
            }
            $job['status'] = 'applying';
            $this->write($dir, $job);
            try {
                $result = \submitCatalogPackage($this->authorId, $job['templateName'], $dir . '/package', $this->publicationsRoot, $dir . '/previous', true, $catalogHidden);
            } catch (\Throwable $error) {
                $job['status'] = 'failed';
                $job['message'] = $error->getMessage();
                $this->write($dir, $job);
                throw $error;
            }
            $job['status'] = 'completed';
            $job['result'] = $result;
            try {
                $this->write($dir, $job);
            } catch (\Throwable $error) {
                throw new \RuntimeException('Publication was installed, but its completion receipt could not be saved. Check the catalog before attempting another release.', 0, $error);
            }
            try {
                \removeCatalogDeletionTree($dir . '/package');
            } catch (\Throwable $error) {
                error_log('Published package staging cleanup failed: ' . $error->getMessage());
                $job['result']['warnings'][] = 'Published successfully, but private staging cleanup needs administrator attention.';
                $this->write($dir, $job);
            }
            return $this->publicStatus($job);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function destination(string $template): string
    {
        return \catalogRetirementFolder($this->publicationsRoot, $this->authorId, $template, true);
    }

    private function snapshot(string $template): string
    {
        return hash('sha256', json_encode([
            \findCatalogPublicationsForTemplate($this->authorId, $template),
            \catalogPackageFingerprint($this->destination($template)),
        ], JSON_THROW_ON_ERROR));
    }

    private function directory(string $id): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new \RuntimeException('Invalid release identifier.');
        $dir = $this->root . '/' . $id;
        if (!is_dir($dir) || is_link($dir)) throw new \RuntimeException('Staged release is unavailable or expired.');
        return $dir;
    }

    private function read(string $dir): array
    {
        $text = file_get_contents($dir . '/release.json');
        if ($text === false) throw new \RuntimeException('Cannot read staged release.');
        $job = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        if (($job['authorId'] ?? 0) !== $this->authorId) throw new \RuntimeException('This release belongs to another author.');
        return $job;
    }

    private function write(string $dir, array $job): void
    {
        $path = $dir . '/release.json';
        if (file_put_contents($path . '.tmp', json_encode($job, JSON_THROW_ON_ERROR), LOCK_EX) === false ||
            !chmod($path . '.tmp', 0600) || !rename($path . '.tmp', $path)) throw new \RuntimeException('Cannot save staged release state.');
    }

    private function publicStatus(array $job): array
    {
        return [
            'success' => true, 'releaseId' => $job['id'], 'status' => $job['status'],
            'authorId' => $this->authorId, 'templateName' => $job['templateName'],
            'confirmation' => $job['confirmation'], 'publications' => $job['publications'],
            'replacing' => $job['replacing'], 'bytes' => $job['bytes'],
            'result' => $job['result'] ?? null,
            'message' => $job['message'] ?? ($job['status'] === 'applying'
                ? 'Publication is running or was interrupted. Do not upload again; check status or contact an administrator.'
                : ($job['status'] === 'ready' ? 'Package validated. Review and confirm publication.' : '')),
        ];
    }

    private function prune(): void
    {
        foreach (new \FilesystemIterator($this->root, \FilesystemIterator::SKIP_DOTS) as $item) {
            if (!$item->isDir() || $item->isLink() || !preg_match('/^[a-f0-9]{32}$/D', $item->getFilename())) continue;
            $dir = $item->getPathname();
            $job = $this->read($dir);
            $age = time() - $job['createdAt'];
            if (($job['status'] === 'ready' && $age > 86400) || ($job['status'] === 'completed' && $age > 604800)) {
                $lock = fopen($dir . '/lock', 'c');
                if ($lock === false) throw new \RuntimeException('Cannot lock an expired release.');
                try {
                    if (flock($lock, LOCK_EX | LOCK_NB)) \removeCatalogDeletionTree($dir);
                } finally {
                    fclose($lock);
                }
            }
        }
    }
}
