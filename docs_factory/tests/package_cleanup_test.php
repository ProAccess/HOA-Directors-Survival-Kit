<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/utilities/package_publish.php';

// Model entries appearing after scandir, without timing-dependent Finder activity.
final class PackageCleanupFixture
{
    public $context;
    public static array $entries = [];
    public static array $arrivals = [];
    public static array $deleted = [];
    public static int $attempts = 0;
    private array $listing = [];
    private int $position = 0;

    public function url_stat(string $path, int $flags): array|false
    {
        if (rtrim($path, '/') === 'packagecleanup://fixture') return ['mode' => 0040755];
        return isset(self::$entries[basename($path)]) ? ['mode' => self::$entries[basename($path)]] : false;
    }

    public function dir_opendir(string $path, int $options): bool
    {
        $this->listing = array_merge(['.', '..'], array_keys(self::$entries));
        $this->position = 0;
        return true;
    }

    public function dir_readdir(): string|false
    {
        return $this->listing[$this->position++] ?? false;
    }

    public function dir_closedir(): bool { return true; }
    public function dir_rewinddir(): bool { $this->position = 0; return true; }

    public function rmdir(string $path, int $options): bool
    {
        self::$attempts++;
        foreach (array_shift(self::$arrivals) ?? [] as $name => $mode) self::$entries[$name] = $mode;
        return self::$entries === [];
    }

    public function unlink(string $path): bool
    {
        $name = basename($path);
        self::$deleted[] = $name;
        unset(self::$entries[$name]);
        return true;
    }
}

if (!stream_wrapper_register('packagecleanup', PackageCleanupFixture::class)) throw new RuntimeException('Cannot register cleanup fixture.');
$passed = 0;
try {
    foreach ([
        ['Finder metadata', [['.DS_Store' => 0100644]], true, 2, ['.DS_Store']],
        ['other OS metadata', [['Thumbs.db' => 0100644, '._Guide.md' => 0100644]], true, 2, ['._Guide.md', 'Thumbs.db']],
        ['repeated metadata', array_fill(0, 3, ['.DS_Store' => 0100644]), false, 3, ['.DS_Store', '.DS_Store']],
        ['unexpected file', [['Guide.md' => 0100644]], false, 1, []],
        ['mixed files', [['.DS_Store' => 0100644, 'Guide.md' => 0100644]], false, 1, []],
        ['metadata-named directory', [['.DS_Store' => 0040755]], false, 1, []],
        ['empty directory', [], true, 1, []],
    ] as [$label, $arrivals, $expected, $attempts, $deleted]) {
        PackageCleanupFixture::$entries = [];
        PackageCleanupFixture::$arrivals = $arrivals;
        PackageCleanupFixture::$deleted = [];
        PackageCleanupFixture::$attempts = 0;
        clearstatcache();
        $result = deleteDirectoryRecursive('packagecleanup://fixture');
        $actualDeleted = PackageCleanupFixture::$deleted;
        sort($actualDeleted);
        sort($deleted);
        if ($result !== $expected || PackageCleanupFixture::$attempts !== $attempts || $actualDeleted !== $deleted) {
            throw new RuntimeException('FAIL ' . $label);
        }
        echo 'PASS ' . $label . "\n";
        $passed++;
    }
    echo "$passed deterministic package cleanup checks passed.\n";
} finally {
    stream_wrapper_unregister('packagecleanup');
}
