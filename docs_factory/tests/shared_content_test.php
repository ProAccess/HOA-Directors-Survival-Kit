<?php

/**
 * Shared content library and template copies: status, protected edits, dependency copying,
 * stale-review protection and packaging.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/utilities/shared_content.php';

$passed = 0;
$failed = 0;
function checkShared(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS $label\n";
    } else {
        $failed++;
        echo "FAIL $label\n";
    }
}
function throwsShared(callable $fn, string $class, string $contains = ''): bool
{
    try {
        $fn();
    } catch (Throwable $e) {
        return $e instanceof $class && ($contains === '' || str_contains($e->getMessage(), $contains));
    }
    return false;
}
function removeSharedTree(string $path): void
{
    if (is_dir($path) && !is_link($path)) {
        foreach (array_diff(scandir($path), ['.', '..']) as $name) removeSharedTree($path . '/' . $name);
        rmdir($path);
    } elseif (file_exists($path) || is_link($path)) {
        unlink($path);
    }
}

$root = sys_get_temp_dir() . '/shared-content-' . bin2hex(random_bytes(8)) . '/templates/';
$library = $root . 'common_content/';
$guide = $root . 'Guide/';
$status = static fn(string $folder = 'Guide') => sharedContentStatus($root, $folder);
$file = static function (array $status, string $path): ?array {
    foreach ($status['files'] as $item) if ($item['path'] === $path) return $item;
    return null;
};

try {
    mkdir($library . 'logos', 0755, true);
    mkdir($guide, 0755, true);
    mkdir($root . 'Other', 0755, true);
    file_put_contents($library . 'Disclaimer.md', "Disclaimer text\n\n![](common/logos/firm.png){width=40%}\n");
    file_put_contents($library . 'logos/firm.png', 'PNG v1');
    file_put_contents($library . 'Signature.md', "Signed\n");
    file_put_contents($guide . '_publications.json', json_encode(['template_id' => 'guide', 'template_label' => 'Guide', 'primary_publication' => 'guide',
        'publications' => [['id' => 'guide', 'label' => 'Guide', 'entry_file' => 'Guide.md', 'yaml_file' => 'Guide_YAML.yaml']]]));
    file_put_contents($guide . 'Guide.md', "# Guide\n\n{requireOnce(\"body.md\")}\n");
    file_put_contents($guide . 'body.md', "{requireOnce(\"common/Disclaimer.md\")}\n");
    file_put_contents($guide . 'Guide_YAML.yaml', "title: Guide\nsubtitle: Test\ndescription: A guide.\nauthor: Author\n");
    file_put_contents($guide . 'unused.md', "{requireOnce(\"common/Unlisted.md\")}\n");
    file_put_contents($root . 'Other/Other.md', "# Other\n");

    $references = sharedContentReferences("{requireOnce(\"common/A b.md\")} ![](common/img/x%20y.png){width=1in} "
        . "images-md/common/no.png common_content/no.md uncommon/no.md ../common/no.md <common/c.svg>");
    sort($references);
    checkShared($references === ['A b.md', 'c.svg', 'img/x y.png'], 'references cover includes, images, encoded spaces and angle brackets only');
    checkShared(sharedContentReferences("```text\n{requireOnce(\"common/Example.md\")}\n```\n~~~~\n![](common/x.png)\n~~~~\n![](common/real.png)\n") === ['real.png']
        && sharedContentIncludeTargets("```\n{requireOnce(\"example.md\")}\n```\n") === [],
        'examples in fenced code blocks are not references, matching the template engine');

    $initial = $status();
    checkShared(count($initial['missing']) === 1 && $initial['missing'][0]['path'] === 'Disclaimer.md'
        && $initial['missing'][0]['used_by'] === ['body.md'] && $initial['missing'][0]['in_library'],
        'usage follows includes from manifest entries, not unrelated root files');
    checkShared(array_column($initial['available'], 'path') === ['logos/firm.png', 'Signature.md'], 'library files not yet used are available');
    checkShared(sharedContentPackagingIssues($root, 'Guide') !== [], 'missing shared content blocks packaging');

    $libraryFiles = sharedContentFiles($library);
    $added = sharedContentApply($root, 'Guide', 'add', 'Disclaimer.md', null, $libraryFiles['Disclaimer.md']);
    checkShared($added['changed'] === ['Disclaimer.md', 'logos/firm.png'] && is_file($guide . 'common/logos/firm.png'),
        'adding a file also adds the shared files it references');
    $afterAdd = $status();
    checkShared($afterAdd['attention'] === 0 && $file($afterAdd, 'logos/firm.png')['used_by'] === ['common/Disclaimer.md'],
        'added copies are current and dependencies are attributed to the shared file');
    checkShared(sharedContentPackagingIssues($root, 'Guide') === [], 'current shared content is ready to package');
    checkShared(throwsShared(fn() => sharedContentApply($root, 'Guide', 'add', 'Disclaimer.md', null, $libraryFiles['Disclaimer.md']),
        RuntimeException::class, 'already'), 'adding an existing copy is refused');

    // Library update reaches the template only when updated.
    file_put_contents($library . 'logos/firm.png', 'PNG v2');
    checkShared($file($status(), 'logos/firm.png')['status'] === 'library_updated' && file_get_contents($guide . 'common/logos/firm.png') === 'PNG v1',
        'library changes are reported without changing the template');
    checkShared(str_contains(implode(' ', sharedContentPackagingIssues($root, 'Guide')), 'newer version'), 'library updates block packaging');

    // Template edit is protected from Update and Update all.
    file_put_contents($guide . 'common/Disclaimer.md', "Edited in template\n\n![](common/logos/firm.png)\n");
    $edited = $status();
    checkShared($file($edited, 'Disclaimer.md')['status'] === 'edited_here', 'template edits are distinguished from library updates');
    $all = sharedContentApply($root, 'Guide', 'update_all');
    checkShared($all['changed'] === ['logos/firm.png'] && $all['skipped'] === ['Disclaimer.md']
        && str_starts_with(file_get_contents($guide . 'common/Disclaimer.md'), 'Edited in template'),
        'Update all updates library changes and never overwrites template edits');
    $editedItem = $file($status(), 'Disclaimer.md');
    checkShared(throwsShared(fn() => sharedContentApply($root, 'Guide', 'update', 'Disclaimer.md', $editedItem['local_sha256'], $editedItem['library_sha256']),
        RuntimeException::class, 'not updated automatically'), 'Update refuses an edited copy');

    // Reviewed versions are required for overwrites, and stale reviews are refused.
    checkShared(throwsShared(fn() => sharedContentApply($root, 'Guide', 'use_library', 'Disclaimer.md'), InvalidArgumentException::class),
        'overwrites require the reviewed versions');
    file_put_contents($guide . 'common/Disclaimer.md', "Edited again\n");
    checkShared(throwsShared(fn() => sharedContentApply($root, 'Guide', 'save_to_library', 'Disclaimer.md', $editedItem['local_sha256'], $editedItem['library_sha256']),
        RuntimeException::class, 'changed since'), 'a copy edited after review is not saved over the library');
    checkShared(file_get_contents($library . 'Disclaimer.md') === "Disclaimer text\n\n![](common/logos/firm.png){width=40%}\n",
        'a refused save leaves the library unchanged');

    // Save to library makes the edit the master; other users of it then see an update.
    sharedContentApply($root, 'Other', 'add', 'Disclaimer.md', null, sharedContentFiles($library)['Disclaimer.md']);
    $current = $file($status(), 'Disclaimer.md');
    sharedContentApply($root, 'Guide', 'save_to_library', 'Disclaimer.md', $current['local_sha256'], $current['library_sha256']);
    checkShared(file_get_contents($library . 'Disclaimer.md') === "Edited again\n" && $file($status(), 'Disclaimer.md')['status'] === 'current',
        'Save to library makes the template copy the library version');
    checkShared($file($status('Other'), 'Disclaimer.md')['status'] === 'library_updated', 'other templates then show the library update');

    // Both sides changed: neither is chosen automatically, and Use library version resolves it.
    file_put_contents($guide . 'common/Disclaimer.md', "Template side\n");
    file_put_contents($library . 'Disclaimer.md', "Library side\n");
    $both = $file($status(), 'Disclaimer.md');
    checkShared($both['status'] === 'both_changed', 'concurrent template and library changes require a choice');
    sharedContentApply($root, 'Guide', 'use_library', 'Disclaimer.md', $both['local_sha256'], $both['library_sha256']);
    checkShared(file_get_contents($guide . 'common/Disclaimer.md') === "Library side\n" && $file($status(), 'Disclaimer.md')['status'] === 'current',
        'Use library version replaces the template copy');

    // Unrecorded and orphaned copies.
    file_put_contents($guide . 'common/Local only.md', "Only here\n");
    checkShared($file($status(), 'Local only.md')['status'] === 'not_in_library', 'a new file in common/ is reported as not in the library');
    file_put_contents($library . 'Signature.md', "Library signature\n");
    file_put_contents($guide . 'common/Signature.md', "Different signature\n");
    checkShared($file($status(), 'Signature.md')['status'] === 'differs_from_library', 'an unrecorded copy that differs is never treated as updatable');
    unlink($library . 'Signature.md');
    $local = $file($status(), 'Local only.md');
    sharedContentApply($root, 'Guide', 'save_to_library', 'Local only.md', $local['local_sha256'], '');
    unlink($library . 'Local only.md');
    checkShared($file($status(), 'Local only.md')['status'] === 'library_missing', 'a copy whose library file was removed is reported');
    checkShared(str_contains(implode(' ', sharedContentPackagingIssues($root, 'Guide')), 'removed from the shared library'),
        'removed library files block packaging');

    // A damaged record keeps protection.
    file_put_contents($guide . 'common/.shared-content.json', '{not json');
    $damaged = $status();
    checkShared($damaged['warning'] !== null && $file($damaged, 'Disclaimer.md')['status'] === 'current'
        && $file($damaged, 'logos/firm.png')['status'] === 'current', 'a damaged record is reported and matching copies remain current');

    // Safety.
    checkShared(throwsShared(fn() => sharedContentStatus($root, 'common_content'), InvalidArgumentException::class, 'library'),
        'the library is not treated as a template');
    checkShared(throwsShared(fn() => sharedContentApply($root, 'Guide', 'add', '../Guide.md', null, ''), InvalidArgumentException::class),
        'paths cannot leave the library');
    checkShared(throwsShared(fn() => sharedContentStatus($root, '../Guide'), InvalidArgumentException::class), 'template names cannot traverse folders');
    symlink($guide . 'Guide.md', $library . 'link.md');
    checkShared(throwsShared(fn() => sharedContentStatus($root, 'Guide'), RuntimeException::class, 'symbolic'), 'symbolic links in the library are refused');
    unlink($library . 'link.md');

    // Packaging: blocked until current, then common/ travels with the release.
    $publish_config = [];
    $blocked = packageTemplateForPublication('1', 'Guide', 'Guide.md', $root);
    checkShared(!$blocked['success'] && str_contains($blocked['message'], 'Shared content is not ready'), 'packaging is blocked while shared content needs attention');
    removeSharedTree($guide . 'common/Local only.md');
    removeSharedTree($guide . 'common/Signature.md');
    $logo = $file($status(), 'logos/firm.png');
    if ($logo['status'] !== 'current') sharedContentApply($root, 'Guide', 'update_all');
    $library = $root . 'common_content/';
    $disclaimer = $file($status(), 'Disclaimer.md');
    if ($disclaimer['status'] !== 'current') {
        sharedContentApply($root, 'Guide', 'use_library', 'Disclaimer.md', $disclaimer['local_sha256'], $disclaimer['library_sha256']);
    }
    checkShared(sharedContentPackagingIssues($root, 'Guide') === [], 'resolved shared content is ready to package');
    $packaged = packageTemplateForPublication('1', 'Guide', 'Guide.md', $root);
    $package = $guide . '1_Guide/';
    checkShared($packaged['success'] && is_file($package . 'common/Disclaimer.md') && is_file($package . 'common/logos/firm.png'),
        'packages include the template\'s common/ copies');
    checkShared(is_file($package . 'examples/common/logos/firm.png') && !is_file($package . 'examples/common/Disclaimer.md'),
        'HTML examples receive shared images but not Markdown');
    checkShared(!file_exists($package . 'common/.shared-content.json') && !file_exists($package . 'common_content'),
        'packages exclude the copy record and the library');
    $libraryPackage = packageTemplateForPublication('1', 'common_content', 'Disclaimer.md', $root);
    checkShared(!$libraryPackage['success'] && str_contains($libraryPackage['message'], 'shared content library'),
        'the library cannot be packaged as a template');
} catch (Throwable $e) {
    $failed++;
    echo 'FAIL unexpected ' . get_class($e) . ': ' . $e->getMessage() . "\n";
} finally {
    removeSharedTree(dirname($root));
}

echo "$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
