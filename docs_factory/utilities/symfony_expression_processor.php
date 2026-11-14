<?php

/**
 * Symfony Expression Processor - AJAX Endpoint
 * Handles template expression evaluation using Symfony ExpressionLanguage
 * 
 * CRITICAL WARNING FOR FUTURE DEVELOPERS & AI AGENTS
 * 
 * This file contains a CRITICAL FIX for mathematical expressions like {3 + 2}.
 * 
 * DO NOT automatically convert + to concatenation operators in all expressions!
 * 
 * PREVIOUS BUG: The original code had blanket operator conversion that BROKE math:
 *   All + operators were changed to string concatenation operators
 *   (Note: We cannot show the actual tilde character here as PHP flags it 
 *   as a syntax error in comments, but it's Symfony's ~ concatenation operator)
 * 
 * This caused {3 + 2} to become string concatenation = "32" instead of 5 (math).
 * 
 * CURRENT APPROACH: Smart conversion that preserves mathematical expressions
 *    - Mathematical: {3 + 2} = 5 
 *    - String concat: {"hello" + "world"} becomes string concatenation = "helloworld"
 *    - Functions: {numberToWords(yearsSince("yr_assn"))} = unchanged
 * 
 * IF YOU NEED TO MODIFY: Only convert + to string operators in very specific string contexts
 * where you can GUARANTEE it's string concatenation, not mathematical addition.
 * 
 * TESTING: Always test {3 + 2} = 5 after any changes to this file.
 */

session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../src/TemplateExpressionHandler.php';
require_once __DIR__ . '/../src/LegalPackageResolver.php';
require_once __DIR__ . '/../src/CompositionLedger.php';
require_once __DIR__ . '/../src/CompositionScreener.php';
require_once __DIR__ . '/../src/CompositionHarmonizer.php';

use HOAKit\TemplateExpressionHandler;
use HOAKit\LegalPackageResolver;

/** Writes the screening JSON plus the human-readable summary; returns the report path. */
function compositionWriteArtifacts(
    HOAKit\CompositionLedger $ledger,
    HOAKit\CompositionScreener $screener,
    array $prescan,
    array $screening,
    string $assnId,
    string $docFolder,
    string $runId
): array {
    global $path_userfiles, $composition_retention;

    $ledger->pruneExpired(
        (int)($composition_retention['working_files_days'] ?? 30),
        (int)($composition_retention['reports_days'] ?? 90)
    );

    @file_put_contents(
        $ledger->screeningPath(),
        (string)json_encode($screening, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
    );

    $safeRun = preg_replace('/[^A-Za-z0-9\-_.]/', '_', $runId !== '' ? $runId : date('Ymd-His'));
    $reportsDir = rtrim((string)$path_userfiles, '/') . '/' . $assnId
        . '/documents/' . trim($docFolder, '/') . '/reports/';

    if (!is_dir($reportsDir) && !@mkdir($reportsDir, 0777, true) && !is_dir($reportsDir)) {
        return ['composition_report_path' => '', 'rewrite_report_path' => ''];
    }

    $reportPath = $reportsDir . 'Report_Composition-' . $safeRun . '.md';
    @file_put_contents($reportPath, $screener->renderReport($prescan, $screening));

    $rewriteReportPath = '';
    $harm = is_array($screening['harmonization'] ?? null) ? $screening['harmonization'] : [];
    $rewrites = is_array($harm['rewritten_entry_details'] ?? null) ? $harm['rewritten_entry_details'] : [];
    if (!empty($rewrites)) {
        $rewriteReportPath = $reportsDir . 'Report_Composition_Rewrite_Effects-' . $safeRun . '.md';
        $md = "# Composition Rewrite Effects\n\n";
        $md .= '- Generated at: ' . date('c') . "\n";
        $md .= '- Run: ' . ($prescan['run_id'] ?? '') . "\n";
        $md .= '- Rewritten entries: ' . count($rewrites) . "\n\n";

        foreach ($rewrites as $i => $r) {
            $md .= '## ' . ($i + 1) . '. ' . (string)($r['topic_key'] ?? 'unknown topic') . "\n\n";
            $md .= '- Entry key: ' . (string)($r['entry_key'] ?? '') . "\n";
            $md .= '- Window: ' . (string)($r['window_id'] ?? '') . "\n";
            $md .= '- Method: ' . (string)($r['strategy'] ?? '') . "\n";
            if (trim((string)($r['notes'] ?? '')) !== '') {
                $md .= '- What changed: ' . (string)$r['notes'] . "\n";
            }

            $before = is_array($r['citations_before'] ?? null) ? $r['citations_before'] : [];
            $after = is_array($r['citations_after'] ?? null) ? $r['citations_after'] : [];
            $dropped = array_values(array_diff($before, $after));
            if (!empty($dropped)) {
                $md .= '- Citations consolidated into a neighbouring entry: ' . implode(', ', $dropped) . "\n";
            }
            $md .= "\n";

            $md .= "### Before\n\n";
            $md .= "```markdown\n" . (string)($r['before_text'] ?? '') . "\n```\n\n";
            $md .= "### After\n\n";
            $md .= "```markdown\n" . (string)($r['after_text'] ?? '') . "\n```\n\n";
            $md .= "---\n\n";
        }

        @file_put_contents($rewriteReportPath, $md);
    }

    return [
        'composition_report_path' => $reportPath,
        'rewrite_report_path' => $rewriteReportPath,
    ];
}

function compositionToBool($value): bool
{
    if (is_bool($value)) {
        return $value;
    }
    $n = strtolower(trim((string)$value));
    return in_array($n, ['1', 'true', 'yes', 'on'], true);
}

function compositionProgressPath(string $assnId, string $docFolder, string $runId): string
{
    global $path_userfiles;

    $safeRun = preg_replace('/[^A-Za-z0-9\-_.]/', '_', trim($runId) !== '' ? trim($runId) : 'run');
    return rtrim((string)$path_userfiles, '/') . '/' . trim($assnId)
        . '/documents/' . trim($docFolder, '/') . '/.composition/progress_' . $safeRun . '.json';
}

function compositionWriteProgress(string $assnId, string $docFolder, string $runId, array $payload): void
{
    $path = compositionProgressPath($assnId, $docFolder, $runId);
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }

    $payload['updated_at'] = date('c');
    @file_put_contents($path, (string)json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

function compositionApplyHarmonization(
    HOAKit\CompositionLedger $ledger,
    array $prescan,
    array $screening,
    array $tuning,
    bool $aiEnhanceEnabled,
    ?callable $progressCallback = null
): array {
    $enabled = $aiEnhanceEnabled
        && !empty($tuning['rewrite_enabled'])
        && empty($tuning['dry_run']);

    $stats = [
        'enabled' => $enabled,
        'ai_enhance_enabled' => $aiEnhanceEnabled,
        'rewrite_enabled' => !empty($tuning['rewrite_enabled']),
        'dry_run' => !empty($tuning['dry_run']),
        'windows_examined' => 0,
        'harmonized_windows' => 0,
        'failed_windows' => 0,
        'rewritten_entries' => 0,
        'skipped_windows' => [],
        'window_notes' => [],
        'rewritten_entry_details' => [],
    ];

    if (!$enabled) {
        return $stats;
    }

    $harmonizer = new HOAKit\CompositionHarmonizer($tuning);
    $store = $ledger->readStore();
    $occurrenceByIndex = [];
    foreach ((array)($prescan['occurrences'] ?? []) as $occ) {
        $idx = (int)($occ['occurrence_index'] ?? 0);
        if ($idx > 0) {
            $occurrenceByIndex[$idx] = $occ;
        }
    }

    $windows = compositionSelectHarmonizationWindows((array)($screening['windows'] ?? []), (int)($tuning['harmonize_max_windows'] ?? 0));
    $selectedWindowIds = [];
    foreach ($windows as $selectedWindow) {
        $selectedWindowIds[(string)($selectedWindow['window_id'] ?? '')] = true;
    }
    foreach ((array)($screening['windows'] ?? []) as $screenedWindow) {
        if (!empty($screenedWindow['flagged']) && empty($selectedWindowIds[(string)($screenedWindow['window_id'] ?? '')])) {
            $stats['skipped_windows'][] = [
                'window_id' => (string)($screenedWindow['window_id'] ?? ''),
                'reason' => 'Skipped by AI composition optimization window limit.',
            ];
        }
    }

    foreach ($windows as $window) {
        $stats['windows_examined']++;

        $windowId = (string)($window['window_id'] ?? '');
        $triggers = array_keys(array_filter((array)($window['signals'] ?? [])));
        if ($progressCallback !== null) {
            $progressCallback('window_start', [
                'window_id' => $windowId,
                'topic_keys' => (array)($window['topic_keys'] ?? []),
                'triggers' => $triggers,
                'completed_windows' => (int)$stats['windows_examined'] - 1,
                'total_windows' => count($windows),
            ]);
        }
        $indexes = array_map('intval', (array)($window['occurrence_indexes'] ?? []));
        sort($indexes, SORT_NUMERIC);

        $windowEntries = [];
        foreach ($indexes as $idx) {
            $occ = $occurrenceByIndex[$idx] ?? null;
            if (!$occ) {
                continue;
            }
            $entryKey = (string)($occ['entry_key'] ?? '');
            if ($entryKey === '' || empty($store[$entryKey]['content'])) {
                continue;
            }
            $windowEntries[] = [
                'occurrence_index' => (int)$idx,
                'topic_key' => (string)($occ['topic_key'] ?? ''),
                'entry_key' => $entryKey,
                'content' => (string)$store[$entryKey]['content'],
            ];
        }

        if (count($windowEntries) < 2) {
            $stats['skipped_windows'][] = ['window_id' => $windowId, 'reason' => 'Fewer than two resolvable entries.'];
            if ($progressCallback !== null) {
                $progressCallback('window_end', [
                    'window_id' => $windowId,
                    'topic_keys' => (array)($window['topic_keys'] ?? []),
                    'status' => 'skipped',
                    'completed_windows' => (int)$stats['windows_examined'],
                    'total_windows' => count($windows),
                ]);
            }
            continue;
        }

        $harmonized = $harmonizer->harmonizeWindowWithRecovery($windowEntries, (string)($prescan['jurisdiction_key'] ?? ''));

        if (empty($harmonized['ok'])) {
            $stats['failed_windows']++;
            $reason = (string)($harmonized['error'] ?? 'Unknown error.');
            $stats['skipped_windows'][] = [
                'window_id' => $windowId,
                'reason' => str_contains(strtolower($reason), 'output token limit')
                    ? 'AI composition optimization hit the output token limit; this window was left unchanged.'
                    : $reason,
            ];
            if ($progressCallback !== null) {
                $progressCallback('window_end', [
                    'window_id' => $windowId,
                    'topic_keys' => (array)($window['topic_keys'] ?? []),
                    'status' => 'failed',
                    'reason' => (string)($harmonized['error'] ?? 'Unknown error.'),
                    'completed_windows' => (int)$stats['windows_examined'],
                    'total_windows' => count($windows),
                ]);
            }
            continue;
        }

        $stats['harmonized_windows']++;
        if (trim((string)($harmonized['notes'] ?? '')) !== '') {
            $stats['window_notes'][] = [
                'window_id' => $windowId,
                'triggers' => $triggers,
                'notes' => trim((string)($harmonized['notes'] ?? '') . (!empty($harmonized['recovery_strategy']) ? ' Recovery: ' . $harmonized['recovery_strategy'] . '.' : '')),
            ];
        }

        foreach ($windowEntries as $windowEntry) {
            $idx = (int)$windowEntry['occurrence_index'];
            $rewritten = (string)($harmonized['entries'][$idx]['entry'] ?? '');
            $currentText = (string)$windowEntry['content'];

            if ($rewritten === '' || $rewritten === $currentText) {
                continue;
            }

            $entryKey = (string)$windowEntry['entry_key'];
            $ok = $ledger->rewriteEntryContent($entryKey, $rewritten, [
                'window_id' => $windowId,
                'strategy' => 'ai_composition_optimization' . (!empty($harmonized['recovery_strategy']) ? '_' . $harmonized['recovery_strategy'] : ''),
                'notes' => (string)($harmonized['notes'] ?? ''),
            ]);
            if (!$ok) {
                continue;
            }

            $stats['rewritten_entries']++;
            $store[$entryKey]['content'] = $rewritten;
            $stats['rewritten_entry_details'][] = [
                'entry_key' => $entryKey,
                'topic_key' => (string)$windowEntry['topic_key'],
                'occurrence_index' => $idx,
                'window_id' => $windowId,
                'strategy' => 'ai_composition_optimization' . (!empty($harmonized['recovery_strategy']) ? '_' . $harmonized['recovery_strategy'] : ''),
                'notes' => (string)($harmonized['notes'] ?? ''),
                'citations_before' => \HOAKit\CompositionHarmonizer::citations($currentText),
                'citations_after' => \HOAKit\CompositionHarmonizer::citations($rewritten),
                'before_text' => $currentText,
                'after_text' => $rewritten,
            ];
        }

        if ($progressCallback !== null) {
            $progressCallback('window_end', [
                'window_id' => $windowId,
                'topic_keys' => (array)($window['topic_keys'] ?? []),
                'status' => 'ok',
                'completed_windows' => (int)$stats['windows_examined'],
                'total_windows' => count($windows),
            ]);
        }
    }

    return $stats;
}

function compositionOptimizeSavedRun(string $assnId, string $docFolder, string $runId, bool $aiEnhanceEnabled = true): array
{
    global $composition_tuning;

    $ledger = new HOAKit\CompositionLedger($assnId, $docFolder, $runId);
    $settledMarkdown = $ledger->readSettledMarkdown();
    if (!$ledger->isUsable() || $settledMarkdown === '' || empty($ledger->readStore())) {
        return ['success' => false, 'error' => 'Saved composition run is unavailable or incomplete.'];
    }

    $originalSubstitution = $ledger->substitute($settledMarkdown);
    if (!empty($originalSubstitution['unresolved'])) {
        return ['success' => false, 'error' => 'Saved composition run contains unresolved context topics.'];
    }

    $prescan = is_file($ledger->prescanPath())
        ? json_decode((string)@file_get_contents($ledger->prescanPath()), true)
        : null;
    if (!is_array($prescan)) {
        $prescan = $ledger->buildPrescan($settledMarkdown, '', '');
        $ledger->writePrescan($prescan);
    }

    $screener = new HOAKit\CompositionScreener($composition_tuning ?? []);
    $windows = $screener->buildWindows((array)($prescan['occurrences'] ?? []));
    $screening = $screener->screen($windows, $ledger->readStore());
    $preFlaggedCount = (int)($screening['flagged_count'] ?? 0);
    $harmonization = compositionApplyHarmonization($ledger, $prescan, $screening, $composition_tuning ?? [], $aiEnhanceEnabled);
    if (!empty($harmonization['rewritten_entries'])) {
        $screening = $screener->screen($windows, $ledger->readStore());
    }
    $harmonization['pre_flagged_count'] = $preFlaggedCount;
    $harmonization['post_flagged_count'] = (int)($screening['flagged_count'] ?? 0);
    $screening['harmonization'] = $harmonization;
    $artifactPaths = compositionWriteArtifacts($ledger, $screener, $prescan, $screening, $assnId, $docFolder, $runId);
    $substitution = $ledger->substitute($settledMarkdown);
    if (empty($substitution['unresolved'])) {
        @file_put_contents($ledger->optimizedMarkdownPath(), $substitution['markdown']);
    }
    $debugDiffPath = '';
    if (!empty($GLOBALS['debug']) && $originalSubstitution['markdown'] !== $substitution['markdown']) {
        $sourceTemp = tempnam(sys_get_temp_dir(), 'composition_source_');
        $optimizedTemp = tempnam(sys_get_temp_dir(), 'composition_optimized_');
        if ($sourceTemp !== false && $optimizedTemp !== false) {
            @file_put_contents($sourceTemp, $originalSubstitution['markdown']);
            @file_put_contents($optimizedTemp, $substitution['markdown']);
            $diff = shell_exec('diff -u -- ' . escapeshellarg($sourceTemp) . ' ' . escapeshellarg($optimizedTemp));
            @unlink($sourceTemp);
            @unlink($optimizedTemp);
            if (is_string($diff) && $diff !== '') {
                $debugDiffPath = $ledger->debugDiffPath();
                @file_put_contents($debugDiffPath, $diff);
            }
        }
    }
    if (empty($substitution['unresolved'])) {
        $ledger->discardStore();
    }

    return [
        'success' => true,
        'markdown' => $substitution['markdown'],
        'substituted' => $substitution['substituted'],
        'unresolved' => $substitution['unresolved'],
        'window_count' => $screening['window_count'] ?? 0,
        'flagged_count' => $screening['flagged_count'] ?? 0,
        'harmonization' => $harmonization,
        'report_path' => (string)($artifactPaths['composition_report_path'] ?? ''),
        'rewrite_report_path' => (string)($artifactPaths['rewrite_report_path'] ?? ''),
        'optimized_markdown_path' => $ledger->optimizedMarkdownPath(),
        'debug_diff_path' => $debugDiffPath,
    ];
}

function compositionSelectHarmonizationWindows(array $windows, int $maxWindows): array
{
    $flagged = array_values(array_filter($windows, static fn($window) => !empty($window['flagged'])));
    if ($maxWindows === 0 || count($flagged) <= $maxWindows) {
        return $flagged;
    }

    usort($flagged, static function ($a, $b) {
        $score = static function ($window): array {
            $signals = (array)($window['signals'] ?? []);
            $signalCount = count(array_filter($signals));
            $hasPhrase = !empty($signals['repeated_legal_phrase']) ? 1 : 0;
            $hasHeading = !empty($signals['same_heading_proximity']) ? 1 : 0;
            $hasCitation = !empty($signals['repeated_citation']) ? 1 : 0;
            return [$signalCount, $hasPhrase, $hasHeading, $hasCitation];
        };
        $aScore = $score($a);

        $bScore = $score($b);
        for ($i = 0; $i < count($aScore); $i++) {
            if ($aScore[$i] !== $bScore[$i]) {
                return $bScore[$i] <=> $aScore[$i];
            }
        }

        return ((int)preg_replace('/\D+/', '', (string)($a['window_id'] ?? '0')))
            <=> ((int)preg_replace('/\D+/', '', (string)($b['window_id'] ?? '0')));
    });

    return array_slice($flagged, 0, $maxWindows);
}

// Set JSON response headers
header('Content-Type: application/json');

try {
    // Validate request
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Only POST requests allowed');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'processTemplate') {
        $content = $_POST['content'] ?? '';
        $variables = $_POST['variables'] ?? [];
        $runtimeVariables = $_POST['runtimeVariables'] ?? []; // Variables created by let()
        foreach (['variables_json' => 'variables', 'runtimeVariables_json' => 'runtimeVariables'] as $jsonKey => $target) {
            if (!array_key_exists($jsonKey, $_POST)) continue;
            if (!is_string($_POST[$jsonKey])) throw new InvalidArgumentException("$jsonKey must be a JSON object.");
            $decoded = json_decode($_POST[$jsonKey], false, 64, JSON_THROW_ON_ERROR);
            if (!is_object($decoded)) throw new InvalidArgumentException("$jsonKey must be a JSON object.");
            $decoded = json_decode($_POST[$jsonKey], true, 64, JSON_THROW_ON_ERROR);
            if ($target === 'variables') $variables = $decoded;
            else $runtimeVariables = $decoded;
        }
        $context = $_POST['context'] ?? [];

        $toBool = static function ($v): bool {
            if (is_bool($v)) {
                return $v;
            }
            $n = strtolower(trim((string)$v));
            return in_array($n, ['1', 'true', 'yes', 'on'], true);
        };

        // Debug logging
        error_log("🔍 SYMFONY PROCESSOR: Received variables count: " . count($variables));
        error_log("🔍 SYMFONY PROCESSOR: Received runtime variables count: " . count($runtimeVariables));
        error_log("🔍 SYMFONY PROCESSOR: Has mg_type: " . (isset($variables['mg_type']) ? 'YES' : 'NO'));
        if (isset($variables['mg_type'])) {
            error_log("🔍 SYMFONY PROCESSOR: mg_type value: " . json_encode($variables['mg_type']));
        }
        error_log("🔍 SYMFONY PROCESSOR: Sample variable keys: " . implode(', ', array_slice(array_keys($variables), 0, 10)));

        // Initialize Symfony handler
        $handler = new TemplateExpressionHandler();

        // Set runtime variables from previous let() calls
        if (!empty($runtimeVariables)) {
            error_log("📥 SYMFONY PROCESSOR: Loading " . count($runtimeVariables) . " runtime variables");
            $handler->setAvailableVariables($runtimeVariables);
        }

        // Reset the included files registry at the start of each evaluation
        $handler->resetIncludedFiles();

        // Set template directory for include() path resolution if available
        if (isset($context['templateDir']) && !empty($context['templateDir'])) {
            $handler->setTemplateDirectory($context['templateDir']);
            error_log("📁 Template directory set for include() resolution: " . $context['templateDir']);
        }

        // Generation context is used by optional adaptiveTopic() overlays that may
        // consult uploaded governing docs.
        if (!is_array($context)) {
            $context = [];
        }

        // Flat-field backfills (defensive against nested context transport gaps)
        if (empty($context['assn_id']) && !empty($_POST['assn_id'])) {
            $context['assn_id'] = (string)$_POST['assn_id'];
        }
        if (empty($context['generated_doc_folder']) && !empty($_POST['generated_doc_folder'])) {
            $context['generated_doc_folder'] = (string)$_POST['generated_doc_folder'];
        }
        if (empty($context['generation_run_id']) && !empty($_POST['generation_run_id'])) {
            $context['generation_run_id'] = (string)$_POST['generation_run_id'];
        }
        if (!array_key_exists('create_ai_enhance_enabled', $context) && array_key_exists('create_ai_enhance_enabled', $_POST)) {
            $context['create_ai_enhance_enabled'] = $toBool($_POST['create_ai_enhance_enabled']);
        }
        if (!array_key_exists('is_author_mode_test_publish', $context) && array_key_exists('is_author_mode_test_publish', $_POST)) {
            $context['is_author_mode_test_publish'] = $toBool($_POST['is_author_mode_test_publish']);
        }
        if (!array_key_exists('force_overlay_refresh', $context) && array_key_exists('force_overlay_refresh', $_POST)) {
            $context['force_overlay_refresh'] = $toBool($_POST['force_overlay_refresh']);
        }
        if (!array_key_exists('disable_ai_overlay', $context) && array_key_exists('disable_ai_overlay', $_POST)) {
            $context['disable_ai_overlay'] = $toBool($_POST['disable_ai_overlay']);
        }

        if (empty($context['assn_id'])) {
            $context['assn_id'] = (string)($variables['assn_ID'] ?? hoaAssociationID() ?? '');
        }
        $handler->setGenerationContext($context);

        // Development bootstrap: ensure a report file exists for this generation
        // run when Create-page AIEnhance overlay is enabled. This guarantees the
        // report artifact is visible even if no adaptiveTopic() expressions execute.
        ensureGoverningReportStub($context);

        // Wire up legal package resolver so adaptiveTopic/legalExists/legalVersion
        // work in Test & Debug (same resolver as the publish path in convert_md.php).
        $authorIdForLegal = $_SESSION['author_id'] ?? ($_SESSION['user_id'] ?? null);
        $authorLegalBase  = $authorIdForLegal
            ? rtrim(getAuthorfilesLegalPackagesPath($authorIdForLegal), '/')
            : '';
        try {
            $legalResolver = new LegalPackageResolver(
                $authorLegalBase,
                $path_gendocs_abs . '/legal_packages'
            );
            $handler->setLegalPackageResolver($legalResolver);
            error_log('⚖️ SYMFONY PROCESSOR: LegalPackageResolver wired (author=' . ($authorIdForLegal ?? 'none') . ')');

            // Tier 0: Wire user's governing-document-customized entries when AIEnhance is on.
            if (!empty($context['create_ai_enhance_enabled']) && !empty($context['assn_id'])) {
                try {
                    $assnRoot = rtrim((string)$path_userfiles, '/') . '/' . $context['assn_id'];
                    $govdocModifiedService = new \HOAKit\GovdocModifiedService($context['assn_id'], $assnRoot);
                    $handler->setGovdocModifiedService($govdocModifiedService);
                } catch (\Exception $govEx) {
                    error_log('⚠️ SYMFONY PROCESSOR: Failed to wire GovdocModifiedService: ' . $govEx->getMessage());
                }
            }
        } catch (\Exception $legalEx) {
            // Non-fatal: legal functions return '' gracefully when resolver is absent
            error_log('⚠️ SYMFONY PROCESSOR: Failed to wire LegalPackageResolver: ' . $legalEx->getMessage());
        }

        // Apply quote tolerance preprocessing
        $content = applyQuoteTolerance($content, $variables);

        // Process {} syntax for Symfony (no conversion needed - native format)
        $symfonyContent = convertToSymfonySyntax($content);

        // Process template
        $result = $handler->processTemplate($symfonyContent, array_merge($variables, $runtimeVariables));
        $insertTraceBuffer = $handler->consumeInsertTraceBuffer();

        $hasLegalFunctionCall = preg_match('/\b(adaptiveTopic|legalExists|legalVersion)\s*\(/i', (string)$content) === 1;
        $insertOccurrences = preg_match_all('/\badaptiveTopic\s*\(/i', (string)$content, $dummyMatch);

        appendGoverningExpressionTrace($context, [
            'phase' => 'symfony_process_template',
            'timestamp' => date('c'),
            'expression_raw' => (string)$content,
            'expression_hash' => hash('sha256', (string)$content),
            'expression_length' => strlen((string)$content),
            'contains_legal_function' => $hasLegalFunctionCall,
            'contains_insert' => $insertOccurrences > 0,
            'insert_occurrences' => (int)$insertOccurrences,
            'contains_legal_exists' => preg_match('/\blegalExists\s*\(/i', (string)$content) === 1,
            'contains_legal_version' => preg_match('/\blegalVersion\s*\(/i', (string)$content) === 1,
            'ai_enhance_enabled' => !empty($context['create_ai_enhance_enabled']),
            'legal_optimization_enabled' => !empty($context['legal_optimization']),
            'is_author_mode_test_publish' => !empty($context['is_author_mode_test_publish']),
            'generated_doc_folder' => (string)($context['generated_doc_folder'] ?? ''),
            'generation_run_id' => (string)($context['generation_run_id'] ?? ''),
            'variables_count' => is_array($variables) ? count($variables) : 0,
            'runtime_variables_count' => is_array($runtimeVariables) ? count($runtimeVariables) : 0,
            'success' => !$result['hasErrors'],
            'error_count' => (int)($result['errorCount'] ?? 0),
            'processed_length' => strlen((string)($result['processedContent'] ?? '')),
            'processed_preview' => mb_substr((string)($result['processedContent'] ?? ''), 0, 280),
            'errors' => $result['hasErrors'] ? array_values(array_map(static function ($e) {
                return [
                    'error' => (string)($e['error'] ?? ''),
                    'expression' => (string)($e['expression'] ?? ''),
                ];
            }, (array)($result['errors'] ?? []))) : [],
        ]);

        // Return actual let() assignments, including reassignment of existing variables.
        $newRuntimeVariables = $handler->getAssignedRuntimeVariables();

        // Merge with existing runtime variables
        $updatedRuntimeVariables = array_merge($runtimeVariables, $newRuntimeVariables);

        error_log("📤 SYMFONY PROCESSOR: Returning " . count($updatedRuntimeVariables) . " runtime variables (" . count($newRuntimeVariables) . " new)");
        if (count($newRuntimeVariables) > 0) {
            error_log("📤 NEW RUNTIME VARS: " . implode(', ', array_keys($newRuntimeVariables)));
        }

        // Convert back to display format if needed
        $processedContent = $result['processedContent'];

        // Format errors for JavaScript compatibility (force numeric array and mirror into expressionErrors)
        $formattedErrors = [];
        if ($result['hasErrors']) {
            foreach ($result['errors'] as $index => $error) {
                $errorData = [
                    'expressionIndex' => $index,
                    'expression' => $error['expression'],
                    'fullMatch' => $error['fullMatch'],
                    'error' => $error['error'],
                    'position' => $error['position'],
                    'startPosition' => $error['startPosition'] ?? $error['position'] ?? null,
                    'endPosition' => $error['endPosition'] ?? null,
                    'itemBeingChecked' => $context['itemBeingChecked'] ?? 'template',
                    'fieldContext' => $context['fieldContext'] ?? null,
                    'isSymfonyError' => true,
                    'enhancedError' => $error['error'], // Symfony already provides enhanced errors
                    'canAutoFix' => false // Symfony errors typically require manual fixing
                ];

                // 🎯 PRESERVE SMART CONTEXT: Transfer context data if available
                if (isset($error['contextBefore'])) {
                    $errorData['contextBefore'] = $error['contextBefore'];
                    error_log("🎯 SYMFONY PROCESSOR: Preserving contextBefore: '{$error['contextBefore']}'");
                }
                if (isset($error['contextAfter'])) {
                    $errorData['contextAfter'] = $error['contextAfter'];
                }

                $formattedErrors[] = $errorData; // numeric array
            }
        }

        $response = [
            'success' => !$result['hasErrors'],
            'processedContent' => $processedContent,
            'evaluatedText' => $result['evaluatedText'] ?? null,
            'originalContent' => $content,
            'errorCount' => $result['errorCount'],
            'errors' => $formattedErrors,
            'expressionErrors' => $formattedErrors, // mirror for consumers expecting expressionErrors
            'hasErrors' => $result['hasErrors'],
            'runtimeVariables' => (object)$updatedRuntimeVariables, // Return updated runtime variables as a JSON object
            'occurrenceCacheStats' => $result['occurrenceCacheStats'] ?? ['hits' => 0, 'misses' => 0],
            'insertTraceBuffer' => $insertTraceBuffer,
            'usingSymfony' => true
        ];
    } elseif ($action === 'evaluateExpression') {
        // Single expression evaluation
        $expression = $_POST['expression'] ?? '';
        $variables = $_POST['variables'] ?? [];

        $handler = new TemplateExpressionHandler();
        $handler->resetIncludedFiles();
        $result = $handler->evaluate($expression, $variables);

        $response = [
            'success' => $result['success'],
            'result' => $result['result'],
            'error' => $result['error'],
            'expression' => $expression,
            'usingSymfony' => true
        ];
    } elseif ($action === 'compositionFinalize') {
        // Release session lock so compositionProgress polling can run concurrently.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        // AI optimization of several windows runs for minutes. The default web
        // execution limit aborts it mid-run, which silently degrades the document
        // to unoptimized output instead of failing visibly.
        set_time_limit(0);
        ignore_user_abort(true);

        // Replaces adaptiveTopic() sentinels in the settled document, then writes the
        // Phase 1 prescan and Phase 2 screening artifacts for that run.
        $markdown = (string)($_POST['markdown'] ?? '');
        $assnId = trim((string)($_POST['assn_id'] ?? ''));
        $docFolder = trim((string)($_POST['generated_doc_folder'] ?? ''));
        $runId = trim((string)($_POST['generation_run_id'] ?? ''));
        $templateId = trim((string)($_POST['template_id'] ?? ''));
        $jurisdictionKey = trim((string)($_POST['jurisdiction_key'] ?? ''));
        $aiEnhanceEnabled = compositionToBool($_POST['create_ai_enhance_enabled'] ?? false);
        $deferAiOptimization = compositionToBool($_POST['defer_ai_optimization'] ?? false);
        $isAuthorModeTestPublish = compositionToBool($_POST['is_author_mode_test_publish'] ?? false);

        $ledger = new HOAKit\CompositionLedger($assnId, $docFolder, $runId);

        if (!$ledger->isUsable()) {
            $response = [
                'success' => false,
                'error' => 'Composition finalize requires assn_id and generated_doc_folder.',
                'markdown' => $markdown,
            ];
        } else {
            compositionWriteProgress($assnId, $docFolder, $runId, [
                'phase' => 'starting',
                'message' => 'Preparing context-topic harmonization...',
                'completed_windows' => 0,
                'total_windows' => 0,
            ]);

            $prescan = $ledger->buildPrescan($markdown, $templateId, $jurisdictionKey);
            $ledger->writePrescan($prescan);
            $ledger->writeSettledMarkdown($markdown);

            $screener = new HOAKit\CompositionScreener($composition_tuning ?? []);
            $windows = $screener->buildWindows((array)($prescan['occurrences'] ?? []));
            $screening = $screener->screen($windows, $ledger->readStore());
            $preHarmonizationFlaggedCount = (int)($screening['flagged_count'] ?? 0);

            // Preserve a readable, resolved baseline for local debugging only.
            // The source template Markdown is never modified by this artifact.
            $preOptimized = $ledger->substitute($markdown);
            $preOptimizedFilename = trim((string)($_POST['pre_optimized_filename'] ?? ''));
            $preOptimizedPath = '';
            if (
                !empty($GLOBALS['composition_save_preoptimized_debug'])
                && empty($preOptimized['unresolved'])
                && $preOptimizedFilename !== ''
            ) {
                $safeFilename = basename(str_replace('\\', '/', $preOptimizedFilename));
                if ($safeFilename === $preOptimizedFilename && preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*_pre-optimized\.md$/', $safeFilename)) {
                    $debugBase = $isAuthorModeTestPublish && !empty($_SESSION['author_id'])
                        ? rtrim((string)$path_authorfiles, '/') . '/' . (string)$_SESSION['author_id'] . '/templates/'
                        : rtrim((string)$path_userfiles, '/') . '/' . $assnId . '/documents/';
                    $debugPath = $debugBase . trim($docFolder, '/') . '/' . $safeFilename;
                    require_once __DIR__ . '/publication_retirement.php';
                    guardCatalogWritePaths([$debugPath], $path_authorfiles, $isAuthorModeTestPublish ? (int)($_SESSION['author_id'] ?? 0) : 0);
                    $debugDir = dirname($debugPath);
                    if (!is_dir($debugDir)) {
                        @mkdir($debugDir, 0777, true);
                    }
                    if (@file_put_contents($debugPath, $preOptimized['markdown']) !== false) {
                        $preOptimizedPath = $debugPath;
                    }
                }
            }

            compositionWriteProgress($assnId, $docFolder, $runId, [
                'phase' => 'harmonizing',
                'message' => 'Harmonizing nearby context topics...',
                'completed_windows' => 0,
                'total_windows' => $preHarmonizationFlaggedCount,
            ]);

            $progressCallback = function (string $phase, array $payload) use ($assnId, $docFolder, $runId): void {
                $topicKeys = (array)($payload['topic_keys'] ?? []);
                compositionWriteProgress($assnId, $docFolder, $runId, [
                    'phase' => $phase,
                    'window_id' => (string)($payload['window_id'] ?? ''),
                    'topic_keys' => $topicKeys,
                    'current_topic_key' => (string)($topicKeys[0] ?? ''),
                    'triggers' => (array)($payload['triggers'] ?? []),
                    'status' => (string)($payload['status'] ?? ''),
                    'reason' => (string)($payload['reason'] ?? ''),
                    'completed_windows' => (int)($payload['completed_windows'] ?? 0),
                    'total_windows' => (int)($payload['total_windows'] ?? 0),
                ]);
            };

            $harmonization = $deferAiOptimization
                ? [
                    'enabled' => false,
                    'deferred' => true,
                    'ai_enhance_enabled' => $aiEnhanceEnabled,
                    'rewrite_enabled' => !empty(($composition_tuning ?? [])['rewrite_enabled']),
                    'dry_run' => !empty(($composition_tuning ?? [])['dry_run']),
                    'windows_examined' => 0,
                    'harmonized_windows' => 0,
                    'failed_windows' => 0,
                    'rewritten_entries' => 0,
                    'skipped_windows' => [],
                    'window_notes' => [],
                    'rewritten_entry_details' => [],
                ]
                : compositionApplyHarmonization(
                    $ledger,
                    $prescan,
                    $screening,
                    $composition_tuning ?? [],
                    $aiEnhanceEnabled,
                    $progressCallback
                );

            // Re-screen after any rewrite so report and counters reflect final output.
            if (!empty($harmonization['rewritten_entries'])) {
                $screening = $screener->screen($windows, $ledger->readStore());
            }
            $harmonization['pre_flagged_count'] = $preHarmonizationFlaggedCount;
            $harmonization['post_flagged_count'] = (int)($screening['flagged_count'] ?? 0);
            $screening['harmonization'] = $harmonization;

            compositionWriteProgress($assnId, $docFolder, $runId, [
                'phase' => 'done',
                'message' => 'Context-topic harmonization complete.',
                'completed_windows' => (int)($harmonization['windows_examined'] ?? 0),
                'total_windows' => $preHarmonizationFlaggedCount,
                'rewritten_entries' => (int)($harmonization['rewritten_entries'] ?? 0),
            ]);

            $substitution = $ledger->substitute($markdown);

            $artifactPaths = compositionWriteArtifacts($ledger, $screener, $prescan, $screening, $assnId, $docFolder, $runId);

            if (empty($substitution['unresolved']) && !$deferAiOptimization) {
                $ledger->discardStore();
            }

            $response = [
                'success' => true,
                'markdown' => $substitution['markdown'],
                'substituted' => $substitution['substituted'],
                'unresolved' => $substitution['unresolved'],
                'prescan_path' => $ledger->prescanPath(),
                'screening_path' => $ledger->screeningPath(),
                'report_path' => (string)($artifactPaths['composition_report_path'] ?? ''),
                'rewrite_report_path' => (string)($artifactPaths['rewrite_report_path'] ?? ''),
                'stats' => $prescan['stats'] ?? [],
                'window_count' => $screening['window_count'] ?? 0,
                'flagged_count' => $screening['flagged_count'] ?? 0,
                'harmonization' => $harmonization,
                'optimization_pending' => $deferAiOptimization,
                'run_id' => $runId,
                'pre_optimized_path' => $preOptimizedPath,
            ];
        }
    } elseif ($action === 'compositionOptimize') {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        set_time_limit(0);
        ignore_user_abort(true);

        $assnId = trim((string)($_POST['assn_id'] ?? ''));
        $docFolder = trim((string)($_POST['generated_doc_folder'] ?? ''));
        $runId = trim((string)($_POST['generation_run_id'] ?? ''));
        $response = compositionOptimizeSavedRun($assnId, $docFolder, $runId, true);
    } elseif ($action === 'compositionProgress') {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $assnId = trim((string)($_POST['assn_id'] ?? ''));
        $docFolder = trim((string)($_POST['generated_doc_folder'] ?? ''));
        $runId = trim((string)($_POST['generation_run_id'] ?? ''));

        if ($assnId === '' || $docFolder === '') {
            $response = [
                'success' => false,
                'error' => 'assn_id and generated_doc_folder are required.',
            ];
        } else {
            $path = compositionProgressPath($assnId, $docFolder, $runId);
            if (!is_file($path)) {
                $response = [
                    'success' => true,
                    'available' => false,
                ];
            } else {
                $decoded = json_decode((string)@file_get_contents($path), true);
                $response = [
                    'success' => true,
                    'available' => true,
                    'progress' => is_array($decoded) ? $decoded : [],
                ];
            }
        }
    } elseif ($action === 'translateError') {
        // Error message translation using unified pattern system
        $errorMessage = $_POST['errorMessage'] ?? '';
        $expression = $_POST['expression'] ?? '';

        $handler = new TemplateExpressionHandler();
        $handler->resetIncludedFiles();
        $translatedMessage = $handler->translateErrorForJavaScript($errorMessage);

        $response = [
            'success' => true,
            'originalMessage' => $errorMessage,
            'translatedMessage' => $translatedMessage,
            'expression' => $expression,
            'usingSymfony' => true
        ];
    } else {
        throw new Exception('Unknown action: ' . $action);
    }

    echo json_encode($response);
} catch (\Throwable $e) {
    // Without this the endpoint fails as an unexplained HTTP 500: the message
    // only reaches the response body, which no log captures.
    error_log(sprintf(
        'symfony_expression_processor action=%s %s: %s at %s:%d',
        (string)($_POST['action'] ?? '(none)'),
        get_class($e),
        $e->getMessage(),
        $e->getFile(),
        $e->getLine()
    ));

    $errorResponse = [
        'success' => false,
        'error' => $e->getMessage(),
        'usingSymfony' => true
    ];

    http_response_code(500);
    echo json_encode($errorResponse);
}

/**
 * Convert template expressions for Symfony processing
 * Since we now use native {expression} syntax, mainly handle string concatenation
 *
 * 📝 AUTHOR GUIDANCE: Symfony uses '~' for string concatenation but use '+' for ALL 
 * string concatenation in templates because the system intelligently converts + to ~ 
 * only in string contexts while preserving math.
 * Examples:
 *   ✅ {"Hello " + assn_name} → string concatenation
 *   ✅ {3 + 2} → mathematical addition (= 5)
 *   ✅ {assn_name + " was started in " + yr_assn} → string concatenation
 * 
 * CRITICAL FOR FUTURE DEVELOPERS & AI AGENTS:
 * 
 * This function fixes the MATHEMATICAL EXPRESSION BUG that occurred when
 * blanket conversion changed ALL + operators to concatenation operators.
 * 
 * NEVER USE THIS BROKEN PATTERN:
 *   Blanket conversion of all + operators to concatenation operators
 *   (Note: The actual operator is Symfony's tilde character, but PHP parser
 *   throws syntax errors when we include it in comments, even escaped)
 * 
 * This converted {3 + 2} to string concatenation = "32" instead of 5.
 * 
 * CURRENT INTELLIGENT APPROACH:
 *   - Detect string concatenation contexts using regex patterns
 *   - Only convert + to string operators when quotes or variables indicate strings
 *   - Preserve mathematical expressions: {3 + 2} = 5
 *   - Preserve function calls: {numberToWords(yearsSince("yr_assn"))}
 * 
 * STRING CONCATENATION PATTERNS WE DETECT:
 *   - "text" + "text" (quoted string + quoted string)
 *   - "text" + variableName (quoted string + variable)
 *   - variableName + "text" (variable + quoted string)
 * 
 * MATHEMATICAL PATTERNS WE PRESERVE:
 *   - Pure numbers: {3 + 2}, {10 + count}, {total + 5}
 *   - Function calls: {func(arg) + other}
 * 
 * IF YOU MODIFY: Test both {3 + 2} = 5 AND {"a" + "b"} = "ab"
 */
function convertToSymfonySyntax($content)
{
    // 🔒 Protect fenced code blocks (``` ... ```) from expression evaluation.
    // R chunks like ```{r chunk-name} contain {braces} that must NOT be sent to Symfony.
    $fencedBlocks = [];
    $fenceIndex = 0;
    $content = preg_replace_callback('/```[\s\S]*?```/U', function ($matches) use (&$fencedBlocks, &$fenceIndex) {
        $placeholder = '__FENCED_CODE_' . $fenceIndex . '__';
        $fencedBlocks[$placeholder] = $matches[0];
        $fenceIndex++;
        return $placeholder;
    }, $content);

    // Handle nested expressions by flattening them first
    $content = flattenNestedExpressions($content);

    // Expressions are already in {expression} format, no conversion needed

    // Smart string concatenation and operator conversion
    $content = preg_replace_callback('/\{([^}]+)\}/', function ($matches) {
        $expression = $matches[1];

        // Convert JavaScript-style operators to Symfony equivalents
        // Convert !== to != and === to == (Symfony doesn't support strict comparison)
        $expression = str_replace('!==', '!=', $expression);
        $expression = str_replace('===', '==', $expression);

        // 🎯 AUTHOR-FRIENDLY: Convert single = to == for equality comparison
        // This allows non-coders to use natural comparison syntax: ifThen(state="CA", "California")
        // Uses negative lookbehind and lookahead to avoid matching operators:
        // - NOT preceded by !, <, >, = (preserves !=, <=, >=, ==)
        // - NOT followed by = or > (preserves ==, ===, =>)
        // This allows: state="CA", state = "CA", (x=5), etc.
        $expression = preg_replace('/(?<![!<>=])=(?![=>])/', '==', $expression);

        // CRITICAL: Smart conversion of + operator
        // - In string contexts: Convert + to ~ (concatenation)
        // - In numeric contexts: Keep + (addition)

        // Pattern 1: "string" + anything → "string" ~ anything
        $expression = preg_replace(
            '/("[^"]*")\s*\+\s*/',
            '$1 ~ ',
            $expression
        );

        // Pattern 2: anything + "string" → anything ~ "string"
        $expression = preg_replace(
            '/\s*\+\s*("[^"]*")/',
            ' ~ $1',
            $expression
        );

        // Pattern 3: variable + "string" or "string" + variable
        // This catches cases where a variable is concatenated with strings
        // E.g., state + " some text" or "text " + state + " more"
        $expression = preg_replace(
            '/([a-zA-Z_][a-zA-Z0-9_\.]*)\s*\+\s*("[^"]*")/',
            '$1 ~ $2',
            $expression
        );

        $expression = preg_replace(
            '/("[^"]*")\s*\+\s*([a-zA-Z_][a-zA-Z0-9_\.]*)/',
            '$1 ~ $2',
            $expression
        );

        return '{' . $expression . '}';
    }, $content);

    // 🔒 Restore fenced code blocks now that expression evaluation is done
    if (!empty($fencedBlocks)) {
        foreach ($fencedBlocks as $placeholder => $original) {
            $content = str_replace($placeholder, $original, $content);
        }
    }

    return $content;
}

/**
 * Flatten nested expressions before conversion
 */
function flattenNestedExpressions($content)
{
    // This is a simplified version - in production you might want more sophisticated handling
    $maxIterations = 10;
    $iteration = 0;

    while ($iteration < $maxIterations && preg_match('/\{[^{}]*\{[^}]*\}[^{}]*\}/', $content)) {
        // Find and flatten simple nested patterns
        $content = preg_replace_callback('/\{([^{}]*)\{([^}]*)\}([^{}]*)\}/', function ($matches) {
            $before = $matches[1];
            $inner = $matches[2];
            $after = $matches[3];

            // If the nested token appears inside a quoted string segment,
            // convert it to explicit concatenation so the variable resolves.
            // Example:
            //   "our board of {num_directors} directors"
            // becomes:
            //   "our board of " ~ num_directors ~ " directors"
            $doubleBefore = preg_match_all('/(?<!\\\\)"/', $before);
            $doubleAfter = preg_match_all('/(?<!\\\\)"/', $after);
            $singleBefore = preg_match_all('/(?<!\\\\)\'/', $before);
            $singleAfter = preg_match_all('/(?<!\\\\)\'/', $after);

            $insideDoubleQuotedSegment = ($doubleBefore % 2 === 1) && ($doubleAfter % 2 === 1);
            $insideSingleQuotedSegment = ($singleBefore % 2 === 1) && ($singleAfter % 2 === 1);

            if ($insideDoubleQuotedSegment || $insideSingleQuotedSegment) {
                $quote = $insideDoubleQuotedSegment ? '"' : "'";
                return '{' . $before . $quote . ' ~ ' . trim($inner) . ' ~ ' . $quote . $after . '}';
            }

            // Simple flattening: if it's just concatenation, flatten it
            if (empty($before) && empty($after)) {
                return '{' . $inner . '}';
            } elseif (preg_match('/^["\s]*$/', $before) && preg_match('/^["\s]*$/', $after)) {
                return '{' . trim($before, '" ') . ' ~ ' . $inner . ' ~ ' . trim($after, '" ') . '}';
            } else {
                // More complex nesting - return flattened approximation
                return '{' . trim($before) . ' ~ (' . $inner . ') ~ ' . trim($after) . '}';
            }
        }, $content);

        $iteration++;
    }

    return $content;
}

/**
 * Apply quote tolerance preprocessing to make expressions more user-friendly
 */
function applyQuoteTolerance($content, $variables)
{
    $fieldNames = array_keys($variables);

    // Pattern to match function calls with quoted field names like yearsSince("yr_assn")
    $pattern = '/(\w+)\s*\(\s*["\']([^"\']+)["\']\s*\)/';

    $processedContent = preg_replace_callback($pattern, function ($matches) use ($fieldNames) {
        $funcName = $matches[1];
        $fieldName = $matches[2];

        // Check if the quoted string is actually a field name
        if (in_array($fieldName, $fieldNames)) {
            // Remove quotes to make it a direct field reference
            return $funcName . '(' . $fieldName . ')';
        }

        return $matches[0]; // Keep original if not a field name
    }, $content);

    return $processedContent;
}

/**
 * Ensure a per-run report file exists for governing-overlay diagnostics.
 * Non-fatal and gated to normal Create Document runs with AIEnhance enabled.
 */
function ensureGoverningReportStub(array $context): void
{
    global $path_userfiles;

    $aiEnhanceEnabled = !empty($context['create_ai_enhance_enabled']);
    $isAuthorModeRun = !empty($context['is_author_mode_test_publish']);
    if (!$aiEnhanceEnabled || $isAuthorModeRun) {
        return;
    }

    $assnId = trim((string)($context['assn_id'] ?? ''));
    $docFolder = trim((string)($context['generated_doc_folder'] ?? ''), '/');
    if ($assnId === '' || $docFolder === '') {
        return;
    }

    $runId = trim((string)($context['generation_run_id'] ?? ''));
    if ($runId === '') {
        $runId = date('Ymd-His');
    }
    $safeRun = preg_replace('/[^A-Za-z0-9\-_.]/', '_', $runId);

    $reportsDir = rtrim((string)$path_userfiles, '/') . '/' . $assnId . '/documents/' . $docFolder . '/reports/';
    if (!is_dir($reportsDir) && !@mkdir($reportsDir, 0777, true)) {
        return;
    }

    $reportFile = $reportsDir . 'Report_Issues in document generation-' . $safeRun . '.md';
    $stubMarker = '<!-- generation-trace-stub:' . $safeRun . ' -->';

    if (is_file($reportFile)) {
        $existing = (string)@file_get_contents($reportFile);
        if ($existing !== '' && str_contains($existing, $stubMarker)) {
            return;
        }
    }

    $header = "# Issues in document generation\n\n" .
        '- Generated at: ' . date('c') . "\n" .
        '- Association ID: ' . $assnId . "\n" .
        '- Generated folder: ' . $docFolder . "\n" .
        '- Mode: ' . (string)($context['mode'] ?? 'normal_create_document') . "\n\n";

    $bootstrap = "## Development bootstrap\n\n" .
        $stubMarker . "\n" .
        '- AIEnhance gate: enabled\n' .
        '- Report file created before adaptiveTopic() overlay processing for visibility.\n\n';

    if (!is_file($reportFile)) {
        @file_put_contents($reportFile, $header . $bootstrap);
        return;
    }

    @file_put_contents($reportFile, $bootstrap, FILE_APPEND);
}

/**
 * Append rich trace details for legal-function expression evaluations.
 */
function appendGoverningExpressionTrace(array $context, array $payload): void
{
    $reportFile = resolveGoverningReportPath($context);
    if ($reportFile === null) {
        return;
    }

    // Ensure parent directories exist if caller skipped bootstrap.
    $reportDir = dirname($reportFile);
    if (!is_dir($reportDir) && !@mkdir($reportDir, 0777, true)) {
        return;
    }

    if (!is_file($reportFile)) {
        ensureGoverningReportStub($context);
    }

    $markerSeed = (string)($payload['expression_hash'] ?? hash('sha256', json_encode($payload)));
    $marker = '<!-- expression-trace:' . (string)($context['generation_run_id'] ?? 'no-run') . ':' . $markerSeed . ':' . substr(hash('sha256', microtime(true) . random_int(1, PHP_INT_MAX)), 0, 10) . ' -->';

    $entry = "## Expression evaluation trace\n\n";
    $entry .= $marker . "\n";
    $entry .= "```json\n" . json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n```\n\n";

    @file_put_contents($reportFile, $entry, FILE_APPEND);
}

/**
 * Resolve the report path for the active generation context.
 */
function resolveGoverningReportPath(array $context): ?string
{
    global $path_userfiles;

    $hasRunContext = !empty($context['generation_run_id'])
        && !empty($context['assn_id'])
        && !empty($context['generated_doc_folder']);

    $aiEnhanceEnabled = !empty($context['create_ai_enhance_enabled']) || $hasRunContext;
    $isAuthorModeRun = !empty($context['is_author_mode_test_publish']);
    if (!$aiEnhanceEnabled || $isAuthorModeRun) {
        return null;
    }

    $assnId = trim((string)($context['assn_id'] ?? ''));
    $docFolder = trim((string)($context['generated_doc_folder'] ?? ''), '/');
    if ($assnId === '' || $docFolder === '') {
        return null;
    }

    $runId = trim((string)($context['generation_run_id'] ?? ''));
    if ($runId === '') {
        $runId = date('Ymd-His');
    }
    $safeRun = preg_replace('/[^A-Za-z0-9\-_.]/', '_', $runId);

    $reportsDir = rtrim((string)$path_userfiles, '/') . '/' . $assnId . '/documents/' . $docFolder . '/reports/';
    return $reportsDir . 'Report_Issues in document generation-' . $safeRun . '.md';
}
