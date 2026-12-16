<?php

/**
 * shared_content.php — An author's shared content library and the copies templates use.
 *
 * The library lives in the author's templates folder as common_content/ and is the only place
 * authors edit shared files: the editor hides each template's common/ folder and the file service
 * refuses author writes there. Each template keeps copies of the shared files it uses in its own
 * common/ folder and refers to them template-relatively, for example
 * requireOnce("common/Disclaimer.md") or ![](common/logo.png). Published packages and
 * created documents therefore stay self-contained, and a library change never alters a
 * template, a published release or an association's document until the author updates it.
 *
 * common/.shared-content.json records the library version each copy last received. Comparing
 * that with the current copy and library tells a library change apart from an edit made in
 * the template, so updates never overwrite an author's edit.
 *
 * Callers must hold the author's template lock (catalogAuthorLock) around sharedContentApply().
 */

declare(strict_types=1);

require_once __DIR__ . '/publications_manifest.php';
require_once __DIR__ . '/package_publish.php';

const SHARED_CONTENT_LIBRARY_FOLDER = 'common_content';
const SHARED_CONTENT_TEMPLATE_FOLDER = 'common';
const SHARED_CONTENT_RECORD = '.shared-content.json';
const SHARED_CONTENT_REVIEW = '.shared-review.json';

/** Extensions whose text may reference further shared files. */
const SHARED_CONTENT_TEXT_EXTENSIONS = ['md', 'markdown', 'txt', 'svg', 'html', 'htm', 'css'];

const SHARED_CONTENT_IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'pdf'];

/** Output that Test & Debug or rendering may leave beside a file; never shared content. */
function sharedContentIsGeneratedArtifact(string $name, bool $isDirectory): bool
{
    if ($isDirectory) {
        return (bool)preg_match('/(?:_files|_html_support|_cache)$/i', $name);
    }
    return (bool)preg_match('/^(?:Customized_|palette_|html_dependencies_|docx_(?:cover|svg)_|cover_pages_|temp_)/i', $name)
        || in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['rmd', 'log', 'tex', 'aux', 'out', 'toc'], true);
}

function sharedContentIsLibraryFolder(string $name): bool
{
    return strcasecmp(rtrim($name, '/'), SHARED_CONTENT_LIBRARY_FOLDER) === 0;
}

function sharedContentLibraryPath(string $templatesRoot): string
{
    return rtrim($templatesRoot, '/') . '/' . SHARED_CONTENT_LIBRARY_FOLDER;
}

/**
 * The library-relative path when $path lies in a template's managed common/ folder ('' for the
 * folder itself), otherwise null. Lexical, so it also covers paths that do not exist yet.
 */
function sharedContentManagedCopyPath(string $templatesRoot, string $path): ?string
{
    $root = rtrim(str_replace('\\', '/', $templatesRoot), '/') . '/';
    $path = str_replace('\\', '/', $path);
    if (!str_starts_with($path, $root)) {
        return null;
    }
    $segments = array_values(array_filter(explode('/', substr($path, strlen($root))), static fn($s) => $s !== '' && $s !== '.'));
    if (count($segments) < 2 || sharedContentIsLibraryFolder($segments[0])
        || strcasecmp($segments[1], SHARED_CONTENT_TEMPLATE_FOLDER) !== 0) {
        return null;
    }
    return implode('/', array_slice($segments, 2));
}

/** Library files, with whether each is an image. @return list<array{path:string, sha256:string, image:bool}> */
function sharedContentLibraryList(string $templatesRoot): array
{
    $list = [];
    foreach (sharedContentFiles(sharedContentLibraryPath($templatesRoot)) as $relative => $hash) {
        $list[] = ['path' => $relative, 'sha256' => $hash,
            'image' => in_array(strtolower(pathinfo($relative, PATHINFO_EXTENSION)), SHARED_CONTENT_IMAGE_EXTENSIONS, true)];
    }
    return $list;
}

/**
 * Templates holding a copy of one library file, with each copy's status.
 *
 * @return list<array{template:string, status?:string, local_sha256?:string, library_sha256?:string, error?:string}>
 */
function sharedContentLibraryUsage(string $templatesRoot, string $path): array
{
    $relative = sharedContentRelativePath($path);
    $usage = [];
    $folders = scandir($templatesRoot);
    if ($folders === false) throw new RuntimeException('Cannot read the author templates folder.');
    foreach ($folders as $folder) {
        $templatePath = rtrim($templatesRoot, '/') . '/' . $folder;
        if ($folder[0] === '.' || sharedContentIsLibraryFolder($folder) || is_link($templatePath) || !is_dir($templatePath)
            || !is_file($templatePath . '/' . SHARED_CONTENT_TEMPLATE_FOLDER . '/' . $relative)) {
            continue;
        }
        try {
            foreach (sharedContentStatus($templatesRoot, $folder)['files'] as $file) {
                if ($file['path'] === $relative) {
                    $usage[] = ['template' => $folder, 'status' => $file['status'],
                        'local_sha256' => $file['local_sha256'], 'library_sha256' => $file['library_sha256']];
                }
            }
        } catch (InvalidArgumentException | RuntimeException $e) {
            $usage[] = ['template' => $folder, 'error' => $e->getMessage()];
        }
    }
    return $usage;
}

/**
 * Update unedited copies after a master changes. The caller must hold the author lock.
 * The callback checks each template's write and retirement guards.
 *
 * @return array{updated:list<string>,skipped:list<array{template:string,reason:string}>}
 */
function sharedContentPropagate(string $templatesRoot, string $path, callable $guard): array
{
    $updated = [];
    $skipped = [];
    foreach (sharedContentLibraryUsage($templatesRoot, $path) as $use) {
        if (($use['status'] ?? '') === 'current') continue;
        if (($use['status'] ?? '') !== 'library_updated') {
            $skipped[] = ['template' => $use['template'],
                'reason' => $use['error'] ?? 'Its copy needs your decision in Manage shared content.'];
            continue;
        }
        try {
            $guard($use['template']);
            sharedContentApply($templatesRoot, $use['template'], 'update', $path, $use['local_sha256'], $use['library_sha256']);
            $updated[] = $use['template'];
            foreach (sharedContentStatus($templatesRoot, $use['template'])['missing'] as $missing) {
                if (!$missing['in_library']) {
                    $skipped[] = ['template' => $use['template'], 'reason' => 'Missing shared dependency: common/' . $missing['path']];
                    continue;
                }
                sharedContentApply($templatesRoot, $use['template'], 'ensure', $missing['path']);
            }
        } catch (InvalidArgumentException | RuntimeException $e) {
            $skipped[] = ['template' => $use['template'], 'reason' => $e->getMessage()];
        }
    }
    return ['updated' => $updated, 'skipped' => $skipped];
}

function sharedContentTemplatePath(string $templatesRoot, string $templateFolder): string
{
    if ($templateFolder === '' || basename($templateFolder) !== $templateFolder || $templateFolder[0] === '.'
        || preg_match('/[\\\\\x00-\x1f\x7f]/', $templateFolder)) {
        throw new InvalidArgumentException('Invalid template folder.');
    }
    if (sharedContentIsLibraryFolder($templateFolder)) {
        throw new InvalidArgumentException('common_content is the shared content folder, not a template.');
    }
    $path = rtrim($templatesRoot, '/') . '/' . $templateFolder;
    if (is_link($path) || !is_dir($path)) {
        throw new InvalidArgumentException('Template folder not found: ' . $templateFolder);
    }
    return $path;
}

/** Persistent revision and successful per-publication test records. */
function sharedContentReview(string $templatePath): array
{
    $path = $templatePath . '/' . SHARED_CONTENT_REVIEW;
    if (!file_exists($path)) return ['revision' => '', 'tested' => []];
    if (is_link($path) || !is_file($path)) throw new RuntimeException('Unsafe shared content review record.');
    $data = json_decode((string)file_get_contents($path), true);
    if (!is_array($data) || !is_string($data['revision'] ?? null) || !is_array($data['tested'] ?? null)) {
        throw new RuntimeException('Shared content review record is unreadable.');
    }
    return $data;
}

function sharedContentReviewChanged(string $templatePath): void
{
    $data = sharedContentReview($templatePath);
    $data['revision'] = bin2hex(random_bytes(16));
    sharedContentWriteFile($templatePath . '/' . SHARED_CONTENT_REVIEW,
        json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n");
}

function sharedContentReviewTested(string $templatePath, string $entry, string $revision): void
{
    if ($entry === '' || basename($entry) !== $entry || $entry[0] === '.') {
        throw new InvalidArgumentException('Invalid publication entry file.');
    }
    $manifest = loadPublicationsManifest($templatePath);
    $entries = array_column($manifest['publications'] ?? [], 'entry_file');
    if (!in_array($entry, $entries, true)) throw new InvalidArgumentException('Publication entry is not registered.');
    $data = sharedContentReview($templatePath);
    if (!hash_equals($data['revision'], $revision)) {
        throw new RuntimeException('Shared content changed during Test Publish. Please test again.');
    }
    $data['tested'][$entry] = $revision;
    sharedContentWriteFile($templatePath . '/' . SHARED_CONTENT_REVIEW,
        json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n");
}

function sharedContentReviewPublished(string $templatePath, string $destination, string $revision): void
{
    if (!in_array($destination, ['local', 'live'], true)) throw new InvalidArgumentException('Invalid publication destination.');
    $data = sharedContentReview($templatePath);
    if (!hash_equals($data['revision'], $revision)) {
        throw new RuntimeException('Shared content changed since the published package was prepared.');
    }
    if ($revision === '') return;
    $data['published'][$destination] = $revision;
    sharedContentWriteFile($templatePath . '/' . SHARED_CONTENT_REVIEW,
        json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n");
}

/** A package made before a managed copy changed must not be published. */
function sharedContentAssertPackageCurrent(string $templatePath, string $packagePath, ?string $zipPath = null): void
{
    $issues = sharedContentPackagingIssues(dirname($templatePath), basename($templatePath));
    if ($issues) throw new RuntimeException('Shared content is not ready. Open Manage shared content: ' . implode(' ', $issues));
    $current = sharedContentFiles($templatePath . '/' . SHARED_CONTENT_TEMPLATE_FOLDER);
    $packaged = sharedContentFiles($packagePath . '/' . SHARED_CONTENT_TEMPLATE_FOLDER);
    ksort($current);
    ksort($packaged);
    if ($current !== $packaged) throw new RuntimeException('Shared content changed since packaging. Click Package Template again before publishing (package folder differs).');
    if ($zipPath === null) return;
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) throw new RuntimeException('Cannot verify the package ZIP. Package the template again.');
    try {
        $zipped = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (!is_string($name) || !str_starts_with($name, 'common/') || str_ends_with($name, '/')) continue;
            $relative = substr($name, strlen('common/'));
            if (isset($zipped[$relative])) throw new RuntimeException('Package ZIP contains duplicate shared content.');
            $stream = $zip->getStream($name);
            if ($stream === false) throw new RuntimeException('Cannot read shared content in package ZIP.');
            try {
                $hash = hash_init('sha256');
                if (hash_update_stream($hash, $stream) === false) throw new RuntimeException('Cannot verify shared content in package ZIP.');
                $zipped[$relative] = hash_final($hash);
            } finally {
                fclose($stream);
            }
        }
        ksort($zipped);
        if ($current !== $zipped) throw new RuntimeException('Shared content changed since packaging. Click Package Template again before publishing (ZIP differs).');
    } finally {
        $zip->close();
    }
}

/** A library-relative path such as "Disclaimer.md" or "logos/firm.png". */
function sharedContentRelativePath(string $path): string
{
    $parts = explode('/', str_replace('\\', '/', $path));
    foreach ($parts as $part) {
        if ($part === '' || $part === '.' || $part === '..' || $part[0] === '.' || str_starts_with($part, '~$')
            || preg_match('/[\x00-\x1f\x7f]/', $part)) {
            throw new InvalidArgumentException('Invalid shared content path: ' . $path);
        }
    }
    return implode('/', $parts);
}

/**
 * Files in a shared content folder with their SHA-256 hashes, keyed by relative path.
 * Skips the same system, backup and conflict-copy files packaging skips.
 *
 * @return array<string,string>
 */
function sharedContentFiles(string $directory): array
{
    if (is_link($directory)) {
        throw new RuntimeException('Shared content folders cannot be symbolic links.');
    }
    if (!is_dir($directory)) {
        return [];
    }
    $files = [];
    $walk = static function (string $dir, string $prefix) use (&$walk, &$files): void {
        $names = scandir($dir);
        if ($names === false) {
            throw new RuntimeException('Cannot read shared content folder ' . ($prefix === '' ? '' : $prefix));
        }
        foreach ($names as $name) {
            if ($name === '.' || $name === '..') continue;
            $full = $dir . '/' . $name;
            if ($name[0] === '.' || packagePublishShouldSkipCopyEntry($full)) continue;
            if (is_link($full)) {
                throw new RuntimeException('Shared content cannot contain symbolic links: ' . $prefix . $name);
            }
            if (sharedContentIsGeneratedArtifact($name, is_dir($full))) continue;
            if (is_dir($full)) {
                $walk($full, $prefix . $name . '/');
            } elseif (is_file($full)) {
                $hash = hash_file('sha256', $full);
                if ($hash === false) {
                    throw new RuntimeException('Cannot read shared content file: ' . $prefix . $name);
                }
                $files[$prefix . $name] = $hash;
            }
        }
    };
    $walk($directory, '');
    uksort($files, 'strnatcasecmp');
    return $files;
}

/**
 * Library version each copy last received, keyed by relative path. A damaged record is
 * treated as empty: unrecorded copies that differ from the library are never overwritten
 * automatically, so protection is kept and the next change rewrites the record.
 *
 * @return array{0: array<string,string>, 1: ?string}
 */
function sharedContentReadRecord(string $commonPath): array
{
    $path = $commonPath . '/' . SHARED_CONTENT_RECORD;
    if (!is_file($path)) {
        return [[], null];
    }
    $data = json_decode((string)file_get_contents($path), true);
    if (!is_array($data) || ($data['version'] ?? null) !== 1 || !is_array($data['files'] ?? null)) {
        error_log('Shared content record is unreadable: ' . $path);
        return [[], 'The shared content record was unreadable, so copies that differ from common_content are shown for review.'];
    }
    $record = [];
    foreach ($data['files'] as $relative => $entry) {
        if (is_string($relative) && is_array($entry) && is_string($entry['library_sha256'] ?? null)) {
            $record[$relative] = $entry['library_sha256'];
        }
    }
    return [$record, null];
}

function sharedContentWriteFile(string $path, string $content): void
{
    $directory = dirname($path);
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Cannot create shared content folder.');
    }
    if (is_link($path) || is_dir($path)) {
        throw new RuntimeException('Cannot replace ' . basename($path) . ': it is not a regular file.');
    }
    $temp = tempnam($directory, '.shared-');
    if ($temp === false) {
        throw new RuntimeException('Cannot stage shared content file.');
    }
    try {
        if (file_put_contents($temp, $content) !== strlen($content) || !chmod($temp, 0644) || !rename($temp, $path)) {
            throw new RuntimeException('Cannot save shared content file ' . basename($path) . '.');
        }
    } finally {
        if (is_file($temp) && !unlink($temp)) {
            error_log('Cannot remove shared content staging file: ' . $temp);
        }
    }
}

/** @param array<string,string> $record */
function sharedContentWriteRecord(string $commonPath, array $record): void
{
    uksort($record, 'strnatcasecmp');
    $files = [];
    foreach ($record as $relative => $hash) {
        $files[$relative] = ['library_sha256' => $hash];
    }
    sharedContentWriteFile($commonPath . '/' . SHARED_CONTENT_RECORD,
        json_encode(['version' => 1, 'files' => (object)$files], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
}

/** Text outside fenced code blocks, which the template engine leaves unevaluated. */
function sharedContentWithoutFencedCode(string $content): string
{
    return preg_replace('#^[ \t]{0,3}(`{3,}|~{3,})[^\r\n]*\R.*?^[ \t]{0,3}\1[`~]*[ \t]*$#ms', '', $content) ?? $content;
}

/**
 * Shared files a text names, as library-relative paths. A reference is any "common/..." path
 * not preceded by another path segment, e.g. in an include or a Markdown image.
 *
 * @return list<string>
 */
function sharedContentReferences(string $content): array
{
    $content = sharedContentWithoutFencedCode($content);
    $folder = preg_quote(SHARED_CONTENT_TEMPLATE_FOLDER, '~');
    preg_match_all('~(?<![A-Za-z0-9_./\\\\-])' . $folder . '/([^"\'()<>\[\]{}\r\n|*?]+?\.[A-Za-z0-9]{1,8})(?=$|["\')>\]{}\s,;|?#])~m',
        $content, $matches);
    $references = [];
    foreach ($matches[1] as $raw) {
        try {
            $references[sharedContentRelativePath(rawurldecode(trim($raw)))] = true;
        } catch (InvalidArgumentException $e) {
            // Not a path this library could contain.
        }
    }
    return array_keys($references);
}

/** Template-relative files a text includes. @return list<string> */
function sharedContentIncludeTargets(string $content): array
{
    preg_match_all('~\{\s*(?:include|includeOnce|require|requireOnce)\(\s*["\']([^"\']+)["\']\s*\)\s*\}~',
        sharedContentWithoutFencedCode($content), $matches);
    $targets = [];
    foreach ($matches[1] as $target) {
        $target = preg_replace('~^\./~', '', str_replace('\\', '/', trim($target)));
        if ($target === '' || $target[0] === '/' || preg_match('~(^|/)\.\.(/|$)~', $target)) continue;
        $targets[] = $target;
    }
    return $targets;
}

/**
 * Shared files a template uses, found by following includes from its publications' entry
 * files (every root Markdown file when it has no manifest).
 *
 * @return array<string, list<string>> library-relative path => template files that reference it
 */
function sharedContentTemplateUsage(string $templatePath): array
{
    $queue = [];
    $manifest = loadPublicationsManifest($templatePath);
    foreach (is_array($manifest['publications'] ?? null) ? $manifest['publications'] : [] as $publication) {
        if (is_array($publication) && is_string($publication['entry_file'] ?? null)) {
            $queue[] = $publication['entry_file'];
        }
    }
    if (!$queue) {
        foreach (scandir($templatePath) ?: [] as $name) {
            if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'md' && !packagePublishShouldSkipCopyEntry($templatePath . '/' . $name)) {
                $queue[] = $name;
            }
        }
    }
    $seen = [];
    $usage = [];
    while ($queue) {
        $file = array_shift($queue);
        if (isset($seen[$file])) continue;
        $seen[$file] = true;
        $full = $templatePath . '/' . $file;
        if (is_link($full) || !is_file($full)) continue;
        $content = file_get_contents($full);
        if ($content === false) {
            throw new RuntimeException('Cannot read template file: ' . $file);
        }
        foreach (sharedContentReferences($content) as $relative) {
            $usage[$relative][] = $file;
        }
        foreach (sharedContentIncludeTargets($content) as $target) {
            $queue[] = $target;
        }
    }
    foreach ($usage as &$files) {
        $files = array_values(array_unique($files));
    }
    unset($files);
    ksort($usage, SORT_NATURAL | SORT_FLAG_CASE);
    return $usage;
}

function sharedContentFileState(string $local, ?string $library, ?string $recorded): string
{
    if ($library === null) {
        return $recorded === null ? 'not_in_library' : 'library_missing';
    }
    if ($local === $library) {
        return 'current';
    }
    if ($recorded === null) {
        return 'differs_from_library';
    }
    $localChanged = $local !== $recorded;
    $libraryChanged = $library !== $recorded;
    if ($libraryChanged && !$localChanged) return 'library_updated';
    if ($localChanged && !$libraryChanged) return 'edited_here';
    return 'both_changed';
}

/** How a template refers to a shared file. */
function sharedContentReferenceText(string $relative): string
{
    $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
    $path = SHARED_CONTENT_TEMPLATE_FOLDER . '/' . $relative;
    if (in_array($extension, ['md', 'markdown', 'txt'], true)) {
        return '{requireOnce("' . $path . '")}';
    }
    if (in_array($extension, ['png', 'jpg', 'jpeg', 'gif', 'svg', 'pdf', 'webp'], true)) {
        return '![](' . $path . ')';
    }
    return $path;
}

function sharedContentModifiedTime(string $directory, string $relative): int
{
    $path = rtrim($directory, '/') . '/' . $relative;
    clearstatcache(true, $path);
    $modified = filemtime($path);
    if ($modified === false) {
        throw new RuntimeException('Cannot read modification time for shared content file: ' . $relative);
    }
    return $modified;
}

/** Status of one template's shared content copies, the library and the template's references. */
function sharedContentStatus(string $templatesRoot, string $templateFolder): array
{
    $templatePath = sharedContentTemplatePath($templatesRoot, $templateFolder);
    $commonPath = $templatePath . '/' . SHARED_CONTENT_TEMPLATE_FOLDER;
    $libraryPath = sharedContentLibraryPath($templatesRoot);
    $library = sharedContentFiles($libraryPath);
    $local = sharedContentFiles($commonPath);
    [$record, $warning] = sharedContentReadRecord($commonPath);
    $usage = sharedContentTemplateUsage($templatePath);

    $files = [];
    $attention = 0;
    foreach ($local as $relative => $hash) {
        $state = sharedContentFileState($hash, $library[$relative] ?? null, $record[$relative] ?? null);
        if ($state !== 'current') $attention++;
        $files[] = [
            'path' => $relative,
            'status' => $state,
            'local_sha256' => $hash,
            'library_sha256' => $library[$relative] ?? '',
            'local_modified' => sharedContentModifiedTime($commonPath, $relative),
            'library_modified' => isset($library[$relative]) ? sharedContentModifiedTime($libraryPath, $relative) : null,
            'used_by' => $usage[$relative] ?? [],
            'reference' => sharedContentReferenceText($relative),
        ];
    }
    $missing = [];
    foreach ($usage as $relative => $usedBy) {
        if (isset($local[$relative])) continue;
        $attention++;
        $missing[] = [
            'path' => $relative,
            'in_library' => isset($library[$relative]),
            'library_sha256' => $library[$relative] ?? '',
            'library_modified' => isset($library[$relative]) ? sharedContentModifiedTime($libraryPath, $relative) : null,
            'used_by' => $usedBy,
        ];
    }
    $available = [];
    foreach ($library as $relative => $hash) {
        if (isset($local[$relative]) || isset($usage[$relative])) continue;
        $available[] = ['path' => $relative, 'library_sha256' => $hash,
            'library_modified' => sharedContentModifiedTime($libraryPath, $relative),
            'reference' => sharedContentReferenceText($relative)];
    }
    return [
        'template' => $templateFolder,
        'files' => $files,
        'missing' => $missing,
        'available' => $available,
        'attention' => $attention,
        'warning' => $warning,
    ];
}

/** Reasons a template's shared content is not ready to package. @return list<string> */
function sharedContentPackagingIssues(string $templatesRoot, string $templateFolder): array
{
    $status = sharedContentStatus($templatesRoot, $templateFolder);
    $messages = [
        'library_updated' => 'common_content has a newer version. Update this template\'s copy.',
        'edited_here' => 'was changed outside common_content. Save it to common_content or use the common_content version.',
        'both_changed' => 'was changed both here and in common_content. Choose which version to keep.',
        'differs_from_library' => 'differs from the common_content version. Choose which version to keep.',
        'not_in_library' => 'is not in common_content. Save it to common_content, or move it out of common/ if it belongs only to this template.',
        'library_missing' => 'was removed from common_content. Save it to common_content again, or delete it from this template.',
    ];
    $issues = [];
    foreach ($status['files'] as $file) {
        if (isset($messages[$file['status']])) {
            $issues[] = 'common/' . $file['path'] . ' ' . $messages[$file['status']];
        }
    }
    foreach ($status['missing'] as $file) {
        $issues[] = 'common/' . $file['path'] . ' is used by ' . implode(', ', $file['used_by']) . ' but is missing'
            . ($file['in_library'] ? '. Add it from common_content.' : ' from this template and common_content.');
    }
    return $issues;
}

/**
 * Change a template's shared content. Operations:
 *  - add: copy a library file, and the shared files it references, into the template
 *  - ensure: add unless the template already has a copy (used when inserting a reference)
 *  - update: bring a copy the template has not edited up to the library version
 *  - update_all: update every such copy; edited copies are skipped
 *  - use_library: replace the template's copy with the library version, discarding edits
 *  - save_to_library: make the template's copy the library version
 *
 * Overwrites require the hashes the author was shown ('' for an absent file), so a change
 * made meanwhile stops the operation instead of being lost.
 *
 * @return array{message:string, changed:list<string>, skipped:list<string>}
 */
function sharedContentApply(string $templatesRoot, string $templateFolder, string $operation, string $path = '',
    ?string $expectedLocal = null, ?string $expectedLibrary = null): array
{
    $templatePath = sharedContentTemplatePath($templatesRoot, $templateFolder);
    $commonPath = $templatePath . '/' . SHARED_CONTENT_TEMPLATE_FOLDER;
    $libraryPath = sharedContentLibraryPath($templatesRoot);
    $library = sharedContentFiles($libraryPath);
    $local = sharedContentFiles($commonPath);
    [$record] = sharedContentReadRecord($commonPath);
    $changed = [];
    $skipped = [];

    $requireExpected = static function (?string $expected, string $actual, string $label) {
        if ($expected === null) {
            throw new InvalidArgumentException('The ' . $label . ' version you reviewed is required.');
        }
        if (!hash_equals($expected, $actual)) {
            throw new RuntimeException('The ' . $label . ' changed since this list was shown. Review the refreshed list and try again.');
        }
    };
    $copy = static function (string $from, string $to, string $hash): void {
        $content = file_get_contents($from);
        if ($content === false || !hash_equals($hash, hash('sha256', $content))) {
            throw new RuntimeException(basename($from) . ' changed while it was being copied. Try again.');
        }
        sharedContentWriteFile($to, $content);
    };
    $fromLibrary = static function (string $relative) use (&$local, &$record, &$changed, $library, $libraryPath, $commonPath, $copy): void {
        sharedContentReviewChanged(dirname($commonPath));
        $copy($libraryPath . '/' . $relative, $commonPath . '/' . $relative, $library[$relative]);
        $local[$relative] = $library[$relative];
        $record[$relative] = $library[$relative];
        $changed[] = $relative;
    };

    if ($operation === 'update_all') {
        foreach ($local as $relative => $hash) {
            $state = sharedContentFileState($hash, $library[$relative] ?? null, $record[$relative] ?? null);
            if ($state === 'library_updated') {
                $fromLibrary($relative);
            } elseif ($state !== 'current') {
                $skipped[] = $relative;
            }
        }
        $message = $changed ? 'Updated ' . count($changed) . ' shared file' . (count($changed) === 1 ? '' : 's') . '.' : 'No copies needed updating.';
        if ($skipped) {
            $message .= ' Not changed because they need your decision: common/' . implode(', common/', $skipped) . '.';
        }
    } else {
        $relative = sharedContentRelativePath($path);
        $localHash = $local[$relative] ?? '';
        $libraryHash = $library[$relative] ?? '';
        if ($operation === 'ensure' && $localHash !== '') {
            $state = sharedContentFileState($localHash, $libraryHash === '' ? null : $libraryHash, $record[$relative] ?? null);
            $message = $state === 'current'
                ? 'common/' . $relative . ' is already in this template and up to date.'
                : 'common/' . $relative . ' is already in this template but needs attention. Open Manage shared content in Publish before packaging.';
        } elseif ($operation === 'add' || $operation === 'ensure') {
            if ($localHash !== '') throw new RuntimeException('common/' . $relative . ' is already in this template.');
            if ($libraryHash === '') throw new RuntimeException($relative . ' is not in common_content.');
            // ensure is the author's immediate choice of the current library file, not a reviewed list.
            if ($operation === 'add') $requireExpected($expectedLibrary, $libraryHash, 'common_content file');
            $queue = [$relative];
            while ($queue) {
                $next = array_shift($queue);
                if (isset($local[$next])) continue;
                if (!isset($library[$next])) {
                    $skipped[] = $next;
                    continue;
                }
                $fromLibrary($next);
                if (in_array(strtolower(pathinfo($next, PATHINFO_EXTENSION)), SHARED_CONTENT_TEXT_EXTENSIONS, true)) {
                    $content = file_get_contents($commonPath . '/' . $next);
                    if ($content === false) throw new RuntimeException('Cannot read common/' . $next . '.');
                    array_push($queue, ...sharedContentReferences($content));
                }
            }
            $message = 'Added common/' . implode(', common/', $changed) . '. Refer to it as ' . sharedContentReferenceText($relative) . '.';
            if ($skipped) {
                $message .= ' Referenced but not in common_content: common/' . implode(', common/', array_unique($skipped)) . '.';
            }
        } elseif ($operation === 'update' || $operation === 'use_library') {
            if ($localHash === '') throw new RuntimeException('common/' . $relative . ' is not in this template. Use Add instead.');
            if ($libraryHash === '') throw new RuntimeException($relative . ' is not in common_content.');
            $requireExpected($expectedLocal, $localHash, 'template copy');
            $requireExpected($expectedLibrary, $libraryHash, 'common_content file');
            $state = sharedContentFileState($localHash, $libraryHash, $record[$relative] ?? null);
            if ($operation === 'update' && $state !== 'library_updated' && $state !== 'current') {
                throw new RuntimeException('common/' . $relative . ' was changed outside common_content, so it is not updated automatically. Choose Replace Shared File or Use Shared File.');
            }
            if ($state !== 'current') $fromLibrary($relative);
            $message = 'common/' . $relative . ' now matches common_content.';
        } elseif ($operation === 'save_to_library') {
            if ($localHash === '') throw new RuntimeException('common/' . $relative . ' is not in this template.');
            $requireExpected($expectedLocal, $localHash, 'template copy');
            $requireExpected($expectedLibrary, $libraryHash, 'common_content file');
            if ($localHash !== $libraryHash) {
                sharedContentReviewChanged($templatePath);
                $copy($commonPath . '/' . $relative, $libraryPath . '/' . $relative, $localHash);
                $changed[] = $relative;
            }
            $record[$relative] = $localHash;
            $message = 'common_content/' . $relative . ' now matches this template.';
        } else {
            throw new InvalidArgumentException('Unknown shared content operation.');
        }
    }

    // Copies that match the library get a fresh baseline; records for deleted copies are dropped.
    $library = sharedContentFiles($libraryPath);
    foreach ($local as $relative => $hash) {
        if (($library[$relative] ?? null) === $hash) $record[$relative] = $hash;
    }
    $record = array_intersect_key($record, $local);
    if ($record || is_file($commonPath . '/' . SHARED_CONTENT_RECORD)) {
        sharedContentWriteRecord($commonPath, $record);
    }
    return ['message' => $message, 'changed' => $changed, 'skipped' => array_values(array_unique($skipped))];
}
