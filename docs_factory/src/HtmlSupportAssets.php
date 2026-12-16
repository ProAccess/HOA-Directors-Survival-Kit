<?php
declare(strict_types=1);

namespace HOAKit;

final class HtmlSupportAssets
{
    public static function isSupportFolder(string $name): bool
    {
        return str_ends_with($name, '_files') || str_ends_with($name, '_html_support');
    }

    public static function normalize(string $htmlPath, string $publicationStem): void
    {
        if ($publicationStem === '' || basename($publicationStem) !== $publicationStem) {
            throw new \RuntimeException('Invalid HTML support folder name.');
        }
        $html = file_get_contents($htmlPath);
        if ($html === false) throw new \RuntimeException('Cannot read HTML support references.');
        $originalHtml = $html;
        $directory = dirname($htmlPath);
        $targetName = $publicationStem . '_html_support';
        $items = scandir($directory);
        if ($items === false) throw new \RuntimeException('Cannot inspect HTML support folders.');
        foreach ($items as $name) {
            $source = $directory . '/' . $name;
            if (!str_ends_with($name, '_files') || !is_dir($source)) continue;
            $references = [$name . '/', rawurlencode($name) . '/'];
            if (!str_contains($html, $references[0]) && !str_contains($html, $references[1])) continue;
            self::copy($source, $directory . '/' . $targetName);
            $html = str_replace($references, [rawurlencode($targetName) . '/', rawurlencode($targetName) . '/'], $html);
        }
        if ($html !== $originalHtml && file_put_contents($htmlPath, $html, LOCK_EX) === false) {
            throw new \RuntimeException('Cannot update HTML support references.');
        }
    }

    public static function pruneLegacy(string $directory, int $olderThan): int
    {
        $candidates = [];
        foreach (new \DirectoryIterator($directory) as $item) {
            if ($item->isDir() && !$item->isLink() && $item->getMTime() < $olderThan
                && preg_match('/^temp_hoakit_[a-f0-9]{32}_.+_files$/i', $item->getFilename())) {
                $candidates[$item->getFilename()] = $item->getPathname();
            }
        }
        foreach (self::referencedFolders($directory, array_keys($candidates)) as $name) {
            unset($candidates[$name]);
        }
        $removed = 0;
        foreach ($candidates as $path) {
            $recent = false;
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST) as $item) {
                if ($item->getMTime() >= $olderThan) {
                    $recent = true;
                    break;
                }
            }
            if ($recent) continue;
            self::remove($path);
            $removed++;
        }
        return $removed;
    }

    public static function referencedFolders(string $directory, array $names, array $excludedHtml = []): array
    {
        if (!$names) return [];
        $referenced = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->isLink() || !$file->isFile() || strtolower($file->getExtension()) !== 'html'
                || in_array($file->getPathname(), $excludedHtml, true)) continue;
            $html = file_get_contents($file->getPathname());
            if ($html === false) throw new \RuntimeException('Cannot check existing HTML support references.');
            $html = rawurldecode(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            foreach ($names as $name) {
                if (str_contains($html, $name . '/')) $referenced[$name] = true;
            }
        }
        return array_keys($referenced);
    }

    private static function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (new \DirectoryIterator($path) as $item) {
                if (!$item->isDot()) self::remove($item->getPathname());
            }
            if (!rmdir($path)) throw new \RuntimeException('Cannot remove an obsolete HTML support folder.');
        } elseif (!unlink($path)) {
            throw new \RuntimeException('Cannot remove an obsolete HTML support asset.');
        }
    }

    private static function copy(string $source, string $target): void
    {
        if (is_link($source) || is_link($target)) {
            throw new \RuntimeException('HTML support folders must not contain symbolic links.');
        }
        if (is_dir($source)) {
            if (!is_dir($target) && !mkdir($target, 0755, true)) {
                throw new \RuntimeException('Cannot create the HTML support folder.');
            }
            $items = scandir($source);
            if ($items === false) throw new \RuntimeException('Cannot read HTML support assets.');
            foreach ($items as $name) {
                if ($name !== '.' && $name !== '..') self::copy($source . '/' . $name, $target . '/' . $name);
            }
        } elseif (!is_file($source) || !copy($source, $target)) {
            throw new \RuntimeException('Cannot copy an HTML support asset.');
        }
    }
}
