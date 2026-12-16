<?php
declare(strict_types=1);

namespace HOAKit;

final class ProfileDefinitionStore
{
    /**
     * Serialize cooperating writers and back up the exact bytes being replaced.
     *
     * @return array{path:string, backup:string, bytes:int}
     */
    public static function update(string $path, callable $transform): array
    {
        $lock = fopen($path . '.lock', 'c');
        if ($lock === false) throw new \RuntimeException("Cannot lock profile definition: $path");
        try {
            if (!flock($lock, LOCK_EX)) throw new \RuntimeException("Cannot lock profile definition: $path");
            $original = file_get_contents($path);
            if ($original === false) throw new \RuntimeException("Cannot read profile definition: $path");
            $content = $transform($original);
            if (!is_string($content)) throw new \RuntimeException('Profile definition update must return text.');

            $current = file_get_contents($path);
            if ($current === false || $current !== $original) {
                throw new \RuntimeException('The profile definition changed during the update.');
            }
            $backup = self::temporaryPath($path, basename($path) . '.bak-' . date('Ymd-His') . '-');
            if (file_put_contents($backup, $original) !== strlen($original)) {
                unlink($backup);
                throw new \RuntimeException("Cannot write profile definition backup: $backup");
            }
            $staged = self::temporaryPath($path, '.profile-definition-');
            try {
                $permissions = fileperms($path);
                if ($permissions === false ||
                    file_put_contents($staged, $content) !== strlen($content) ||
                    !chmod($staged, $permissions & 0777) ||
                    !rename($staged, $path)) {
                    throw new \RuntimeException("Cannot save profile definition: $path");
                }
            } finally {
                if (is_file($staged)) unlink($staged);
            }
            return ['path' => $path, 'backup' => $backup, 'bytes' => strlen($content)];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function temporaryPath(string $path, string $prefix): string
    {
        $directory = realpath(dirname($path));
        if ($directory === false) throw new \RuntimeException("Cannot find profile definition directory: $path");
        $temporary = @tempnam($directory, $prefix);
        if ($temporary === false) throw new \RuntimeException("Cannot stage profile definition: $path");
        if (realpath(dirname($temporary)) !== $directory) {
            unlink($temporary);
            throw new \RuntimeException("Cannot stage profile definition in its directory: $path");
        }
        return $temporary;
    }
}
