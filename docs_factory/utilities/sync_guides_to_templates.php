<?php

/**
 * Mirror the publication source trees in docs_factory/Documentation/ into the
 * HOA_Directors_Survival_Kit template so the app can publish them.
 *
 * Structure contract:
 *   Documentation/author_guide/        -> template sections/author/
 *   Documentation/administrator_guide/ -> template sections/admin/
 *   Nothing else in Documentation/ is ever synced.
 *
 *   Folders are publication buckets; a file's path mirrors exactly, so a requireOnce()
 *   path always reveals its canonical source. Either parent may require from either
 *   tree, which is how a shared chapter is published once and used twice. Chapter
 *   files are unnumbered; each guide's reading order comes solely from the ordered
 *   requireOnce() list in that guide's own master template file.
 *
 * Why a copy rather than a link:
 *   validatePath() resolves symlinks with realpath() and rejects anything outside the
 *   templates base, so a symlink into Documentation/ is denied. Hard links pass but
 *   silently detach on editor save-and-rename. A one-way copy is the only safe option.
 *
 * Brace neutralization:
 *   These guides document template syntax, so they contain literal text like
 *   {assn_ID} and {ifThenElse(...) }. The expression engine protects fenced code
 *   blocks but NOT inline code spans, so such text would be silently evaluated on
 *   publish. Outside fenced blocks this converts {token} to [token]. Pandoc
 *   attribute blocks (image options, facelift markers) are left alone.
 *
 * Usage:
 *   php docs_factory/utilities/sync_guides_to_templates.php [--dry-run]
 *
 * Exit code: 0 on success, 1 if a write failed or a parent includes a missing file.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$repoRoot     = dirname(__DIR__, 2);
$docRoot      = 'docs_factory/Documentation';
$templateRoot = 'docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit';
$dryRun       = in_array('--dry-run', array_slice($argv, 1), true);

$trees = [
    "$docRoot/author_guide"        => "$templateRoot/sections/author",
    "$docRoot/administrator_guide" => "$templateRoot/sections/admin",
];

// Index files orient the Documentation folder; they are not publication content.
$skipFilenames = ['README.md'];

// The parent template generates its own contents page, so chapter-level TOCs are dropped.
$dropSections = ['Table Of Contents'];

/** Pandoc attribute blocks must survive verbatim; expression-looking braces must not. */
function isPandocAttributeBlock(string $inner): bool
{
    $inner = trim($inner);
    if ($inner === '') {
        return true;
    }
    if ($inner[0] === '#' || $inner[0] === '.') {
        return true;
    }

    return (bool)preg_match('/^(width|height|position|fill|class|style|adjust|cap_[a-z_]*|pdf\.[a-z_.]*)\s*=/i', $inner);
}

/**
 * Convert {token} to [token] outside fenced code blocks. Fenced blocks are already
 * protected by convertToSymfonySyntax(); inline code spans are not.
 *
 * Unmatched braces are converted too. The scanner pattern \{([^}]+)\} spans newlines,
 * so a single stray "{" swallows the document up to the next "}".
 *
 * @return array{markdown:string, neutralized:int, dangling:int, in_fence:int}
 */
function neutralizeExpressions(string $markdown): array
{
    $changed = 0;
    $dangling = 0;
    $inFenceHits = 0;
    $inFence = false;
    $out = [];

    foreach (preg_split('/\R/', $markdown) as $line) {
        if (preg_match('/^\s*```/', $line)) {
            $inFence = !$inFence;
            $out[] = $line;
            continue;
        }

        if ($inFence) {
            $inFenceHits += preg_match_all('/\{[^{}\r\n]+\}/', $line);
            $out[] = $line;
            continue;
        }

        $line = preg_replace_callback('/\{([^{}\r\n]+)\}/', function (array $m) use (&$changed) {
            if (isPandocAttributeBlock($m[1])) {
                return $m[0];
            }
            $changed++;
            return '[' . $m[1] . ']';
        }, $line);

        $leftovers = preg_match_all('/[{}]/', $line);
        if ($leftovers > 0) {
            $dangling += $leftovers;
            $line = strtr($line, ['{' => '[', '}' => ']']);
        }

        $out[] = $line;
    }

    return [
        'markdown' => implode("\n", $out),
        'neutralized' => $changed,
        'dangling' => $dangling,
        'in_fence' => $inFenceHits,
    ];
}

/** Remove a level-2 section and its body, up to the next level-2 heading. */
function dropSections(string $markdown, array $titles): string
{
    if (!$titles) {
        return $markdown;
    }

    $wanted = array_map(static fn($t) => strtolower(trim($t)), $titles);
    $kept = [];
    $skipping = false;

    foreach (preg_split('/\R/', $markdown) as $line) {
        if (preg_match('/^##\s+(.*)$/', $line, $m)) {
            $skipping = in_array(strtolower(trim($m[1])), $wanted, true);
        }
        if (!$skipping) {
            $kept[] = $line;
        }
    }

    return implode("\n", $kept);
}

/** Every .md under a source tree, as paths relative to that tree. */
function collectMarkdown(string $treeRoot, array $skipFilenames): array
{
    if (!is_dir($treeRoot)) {
        return [];
    }

    $found = [];
    $walker = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($treeRoot, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($walker as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'md') {
            continue;
        }
        if (in_array($file->getFilename(), $skipFilenames, true)) {
            continue;
        }
        $found[] = substr($file->getPathname(), strlen($treeRoot) + 1);
    }

    sort($found);
    return $found;
}

/** Paths each parent guide template pulls in, relative to the template root. */
function collectIncludedPaths(string $templateRootAbs): array
{
    $included = [];
    foreach (glob($templateRootAbs . '/*.md') ?: [] as $parent) {
        $text = (string)file_get_contents($parent);
        if (preg_match_all('/\b(?:include|includeOnce|require|requireOnce)\(\s*"([^"]+)"\s*\)/', $text, $m)) {
            foreach ($m[1] as $path) {
                $included[$path] = true;
            }
        }
    }

    return $included;
}

$created = 0;
$updated = 0;
$unchanged = 0;
$failed = 0;
$producedPaths = [];

foreach ($trees as $sourceTree => $targetTree) {
    foreach (collectMarkdown($repoRoot . '/' . $sourceTree, $skipFilenames) as $relative) {
        $sourceRel = "$sourceTree/$relative";

        if ($sourceTree === "$docRoot/author_guide" && str_starts_with($relative, 'appendices/')) {
            $targetRel = "$templateRoot/$relative";
        } elseif ($sourceTree === "$docRoot/administrator_guide" && str_starts_with($relative, 'reference-rollout/')) {
            $targetRel = "$templateRoot/$relative";
        } else {
            $targetRel = "$targetTree/$relative";
        }

        $targetPath = $repoRoot . '/' . $targetRel;
        $label = str_replace($templateRoot . '/', '', $targetRel);
        $producedPaths[$label] = true;

        $markdown = (string)file_get_contents($repoRoot . '/' . $sourceRel);
        $markdown = dropSections($markdown, $dropSections);
        $scan = neutralizeExpressions($markdown);

        $banner = "<!-- GENERATED FILE - DO NOT EDIT HERE.\n"
            . "     Canonical source: {$sourceRel}\n"
            . "     Regenerate: php docs_factory/utilities/sync_guides_to_templates.php -->\n\n";

        // LF matches what git stores, so a fresh clone does not show every file as drifted.
        $payload = str_replace(["\r\n", "\r"], "\n", $banner . $scan['markdown']);

        $existing = is_file($targetPath) ? (string)file_get_contents($targetPath) : null;
        $state = $existing === null ? 'create' : ($existing === $payload ? 'same' : 'update');

        $note = '';
        if ($scan['neutralized'] > 0) {
            $note .= sprintf('  [%d brace]', $scan['neutralized']);
        }
        if ($scan['dangling'] > 0) {
            $note .= sprintf('  [%d UNMATCHED brace]', $scan['dangling']);
        }

        if ($state === 'same') {
            printf("  unchanged   %-62s%s\n", $label, $note);
            $unchanged++;
            continue;
        }

        if ($dryRun) {
            printf("  would %-5s %-62s%s\n", $state, $label, $note);
            $state === 'create' ? $created++ : $updated++;
            continue;
        }

        $targetFolder = dirname($targetPath);
        if (!is_dir($targetFolder) && !@mkdir($targetFolder, 0777, true)) {
            printf("  FAILED mkdir  %s\n", $label);
            $failed++;
            continue;
        }

        if (@file_put_contents($targetPath, $payload) === false) {
            printf("  FAILED write  %s\n", $label);
            $failed++;
            continue;
        }

        printf("  %-11s %-62s%s\n", $state === 'create' ? 'created' : 'updated', $label, $note);
        $state === 'create' ? $created++ : $updated++;
    }
}

// A stale copy left behind by a rename would still be publishable, so remove it.
// Includes the flattened special-case directories (appendices/, reference-rollout/),
// not just sections/admin and sections/author, so a rename there is pruned too.
$pruned = 0;
$pruneScanDirs = array_values($trees);
$pruneScanDirs[] = "$templateRoot/appendices";
$pruneScanDirs[] = "$templateRoot/reference-rollout";
foreach ($pruneScanDirs as $targetTree) {
    $treeAbs = $repoRoot . '/' . $targetTree;
    foreach (collectMarkdown($treeAbs, []) as $relative) {
        $label = str_replace($templateRoot . '/', '', "$targetTree/$relative");
        if (isset($producedPaths[$label])) {
            continue;
        }
        printf("  %-11s %s\n", $dryRun ? 'would prune' : 'pruned', $label);
        if (!$dryRun) {
            @unlink($treeAbs . '/' . $relative);
        }
        $pruned++;
    }
}

// Reconcile against what the parent guides actually include, in both directions.
$included = collectIncludedPaths($repoRoot . '/' . $templateRoot);
$notIncluded = array_diff_key($producedPaths, $included);
$missing = array_diff_key($included, $producedPaths);

if ($notIncluded) {
    echo "\n  Synced but included by no parent guide (staged, not published):\n";
    foreach (array_keys($notIncluded) as $path) {
        echo "    - $path\n";
    }
}

if ($missing) {
    echo "\n  INCLUDED BY A PARENT BUT NOT PRODUCED BY SYNC:\n";
    foreach (array_keys($missing) as $path) {
        echo "    - $path\n";
    }
    $failed += count($missing);
}

echo "\n" . str_repeat('-', 72) . "\n";
printf(
    "%s%d created, %d updated, %d unchanged, %d failed.\n",
    $dryRun ? 'Dry run: ' : '',
    $created,
    $updated,
    $unchanged,
    $failed
);
echo "Target template: {$templateRoot}\n";
echo "Copies are build output. Edit only the canonical files under {$docRoot}/.\n";

exit($failed > 0 ? 1 : 0);
