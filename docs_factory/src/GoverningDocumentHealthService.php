<?php

namespace HOAKit;

/**
 * Whole-Document Health Check for Governing Documents
 *
 * Runs independently from topic-scoped overlay analysis.
 * Detects known defect categories across entire CC&Rs/Bylaws documents,
 * produces attorney-readable health report with confidence scoring,
 * and caches results in a sidecar JSON file per association.
 *
 * Defect categories are loaded from docs_factory/src/defect_categories.json.
 */
class GoverningDocumentHealthService
{
    const REPORT_VERSION = 'v1';

    private string $assnId;
    private string $docsDir;
    private array $defectCategories;
    private array $unavailableDocuments = [];

    public function __construct(string $assnId, string $docsDir, array $defectCategories = [])
    {
        $this->assnId = $assnId;
        $this->docsDir = rtrim($docsDir, '/') . '/';
        $this->defectCategories = !empty($defectCategories)
            ? $defectCategories
            : $this->getDefaultDefectCategories();
    }

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Run health check across all governing documents in the directory.
     * Optionally stores results in a governing_doc_health.json sidecar file.
     *
     * @return array
     */
    public function runHealthCheck(bool $save = true, bool $requireCurrentAnalysis = false): array
    {
        if (!is_dir($this->docsDir)) {
            return ['success' => false, 'error' => 'Documents directory not found', 'defects' => []];
        }

        $this->unavailableDocuments = [];
        $docs = $this->loadGoverningDocuments($requireCurrentAnalysis);
        if ($save && $requireCurrentAnalysis && $this->unavailableDocuments) {
            return ['success' => false, 'error' => 'Some governing documents could not be screened.', 'defects' => []];
        }
        if (empty($docs)) {
            return ['success' => true, 'defects' => [], 'files_analyzed' => 0,
                'analyzed_documents' => [], 'unavailable_documents' => $this->unavailableDocuments,
                'generated_at' => date('c'),
                'note' => 'No governing documents could be analyzed'];
        }

        $allDefects = [];
        foreach ($docs as $doc) {
            $allDefects = array_merge($allDefects, $this->analyzeDocumentForDefects($doc));
        }

        // Multiple regex patterns can hit the same clause in the same document.
        // Collapse duplicates so reports do not repeat identical conflict rows.
        $allDefects = $this->dedupeDefects($allDefects);

        usort($allDefects, function ($a, $b) {
            $severityMap = ['high' => 3, 'medium' => 2, 'low' => 1];
            $scoreA = ($severityMap[$a['severity'] ?? 'low'] ?? 1) * ($a['confidence'] ?? 0.5);
            $scoreB = ($severityMap[$b['severity'] ?? 'low'] ?? 1) * ($b['confidence'] ?? 0.5);
            return $scoreB <=> $scoreA;
        });

        $generatedAt = date('c');
        $reportPath = $save ? $this->storeSidecarResults([
            'generated_at' => $generatedAt,
            'assn_id' => $this->assnId,
            'files_analyzed' => count($docs),
            'total_defects_found' => count($allDefects),
            'defects' => $allDefects,
        ]) : '';

        return [
            'success' => true,
            'defects' => $allDefects,
            'files_analyzed' => count($docs),
            'analyzed_documents' => array_column($docs, 'name'),
            'unavailable_documents' => $this->unavailableDocuments,
            'generated_at' => $generatedAt,
            'report_path' => $reportPath,
            'high_severity_count' => count(array_filter($allDefects, fn($d) => ($d['severity'] ?? 'low') === 'high')),
        ];
    }

    /**
     * Complete text of every governing document whose extraction is current; the rest are named, not skipped silently.
     *
     * @return array{documents: array<int,array{name:string,text:string}>, unavailable: string[]}
     */
    public function currentDocuments(): array
    {
        $this->unavailableDocuments = [];
        $documents = array_map(
            static fn(array $doc): array => ['name' => $doc['name'], 'text' => $doc['text']],
            $this->loadGoverningDocuments(true)
        );
        usort($documents, static fn($a, $b) => strcmp($a['name'], $b['name']));
        return ['documents' => $documents, 'unavailable' => $this->unavailableDocuments];
    }

    /**
     * Load defect categories from a JSON file.
     */
    public static function loadCategoriesFromFile(string $categoriesPath): array
    {
        if (!is_file($categoriesPath)) {
            error_log("GoverningDocumentHealthService: Categories file not found: {$categoriesPath}");
            return [];
        }
        $json = @file_get_contents($categoriesPath);
        $categories = $json !== false ? json_decode($json, true) : null;
        return is_array($categories) ? $categories : [];
    }

    // -------------------------------------------------------------------------
    // Internal helpers
    // -------------------------------------------------------------------------

    private function analyzeDocumentForDefects(array $doc): array
    {
        $text = (string)($doc['text'] ?? '');
        $docName = (string)($doc['name'] ?? 'Unknown');
        $locatorIndex = (array)($doc['locator_index'] ?? []);
        $defects = [];

        foreach ($this->defectCategories as $category) {
            $categoryName = (string)($category['name'] ?? '');
            foreach ((array)($category['patterns'] ?? []) as $pattern) {
                $regex = (string)($pattern['regex'] ?? '');
                if ($regex === '') {
                    continue;
                }
                try {
                    if (preg_match_all($regex, $text, $matches, PREG_OFFSET_CAPTURE)) {
                        foreach ($matches[0] as $match) {
                            $matchOffset = (int)$match[1];
                            $locator = $this->resolveLocatorForMatch($locatorIndex, $matchOffset, $docName);
                            $defects[] = [
                                'category'            => $categoryName,
                                'severity'            => $category['severity'] ?? 'medium',
                                'pattern_description' => $pattern['description'] ?? '',
                                'statute_reference'   => $category['statute_reference'] ?? '',
                                'matched_text'        => mb_substr($match[0], 0, 200),
                                'matched_position'    => $matchOffset,
                                'document'            => $docName,
                                'confidence'          => (float)($pattern['confidence'] ?? 0.7),
                                'recommendation'      => $category['recommendation'] ?? '',
                                // Optional additive fields: deterministic locator hints for attorney follow-up.
                                'governing_reference' => $locator['governing_reference'] ?? '',
                                'source_page'         => $locator['source_page'] ?? null,
                                'source_chunk_id'     => $locator['source_chunk_id'] ?? null,
                                'source_chunk_start'  => $locator['source_chunk_start'] ?? null,
                                'source_chunk_end'    => $locator['source_chunk_end'] ?? null,
                                'section_heading'     => $locator['section_heading'] ?? '',
                            ];
                        }
                    }
                } catch (\Exception $e) {
                    error_log("Health check regex error in {$categoryName}: " . $e->getMessage());
                }
            }
        }

        return $defects;
    }

    private function loadGoverningDocuments(bool $requireCurrentAnalysis = false): array
    {
        $docs = [];

        if (!is_dir($this->docsDir)) {
            return [];
        }

        foreach (new \DirectoryIterator($this->docsDir) as $entry) {
            if ($entry->isDot() || !$entry->isFile()) {
                continue;
            }

            $filename = $entry->getFilename();
            $ext = strtolower((string)pathinfo($filename, PATHINFO_EXTENSION));

            if (!in_array($ext, ['pdf', 'docx', 'doc', 'rtf', 'txt'], true)) {
                continue;
            }

            $baseName = pathinfo($filename, PATHINFO_FILENAME);
            $sidecarPath = $this->docsDir . $baseName . '.analysis.json';
            $text = '';
            $locatorIndex = [];

            if (is_file($sidecarPath) && (!$requireCurrentAnalysis || (!is_link($entry->getPathname()) && !is_link($sidecarPath)))) {
                $decoded = json_decode((string)@file_get_contents($sidecarPath), true);
                $processedAt = is_array($decoded) ? strtotime((string)($decoded['processed_at'] ?? '')) : false;
                $current = !$requireCurrentAnalysis || (
                    is_array($decoded) && ($decoded['source_file'] ?? null) === $filename
                    && isset($decoded['bytes']) && (int)$decoded['bytes'] === $entry->getSize()
                    && $processedAt !== false && $entry->getMTime() <= $processedAt
                );
                if (is_array($decoded) && $current) {
                    [$text, $locatorIndex] = $this->buildTextAndLocatorIndexFromChunks(
                        (array)($decoded['chunks'] ?? []),
                        $filename
                    );
                }
            }

            if ($text === '') {
                $text = trim(preg_replace('/\s+/', ' ', $text));
            }
            if ($text !== '') {
                $docs[] = [
                    'name' => $filename,
                    'text' => $text,
                    'locator_index' => $locatorIndex ?? []
                ];
            } elseif ($requireCurrentAnalysis) {
                $this->unavailableDocuments[] = $filename;
            }
        }

        return $docs;
    }

    /**
     * Build normalized text plus locator index that maps character ranges
     * back to chunk-level metadata from the analysis sidecar.
     *
     * @return array{0:string,1:array<int,array<string,mixed>>}
     */
    private function buildTextAndLocatorIndexFromChunks(array $chunks, string $documentName): array
    {
        $parts = [];
        $locatorIndex = [];
        $cursor = 0;

        foreach ($chunks as $idx => $chunk) {
            $rawText = (string)($chunk['text'] ?? '');
            $normalized = $this->normalizeForMatching($rawText);
            if ($normalized === '') {
                continue;
            }

            $start = $cursor;
            $end = $start + strlen($normalized);

            $sectionHint = $this->extractSectionHintFromChunk($rawText);
            $headingHint = $this->extractHeadingHintFromChunk($rawText);
            $pageHint = $this->extractPageHintFromChunk($rawText, $documentName);

            $locatorIndex[] = [
                'chunk_index' => $idx,
                'chunk_id' => isset($chunk['chunk_id']) ? (int)$chunk['chunk_id'] : ($idx + 1),
                'start' => $start,
                'end' => $end,
                'source_page' => $pageHint,
                'section_heading' => $sectionHint !== '' ? $sectionHint : $headingHint,
                'source_chunk_start' => isset($chunk['start_offset']) ? (int)$chunk['start_offset'] : null,
                'source_chunk_end' => isset($chunk['end_offset']) ? (int)$chunk['end_offset'] : null,
            ];

            $parts[] = $normalized;
            // Joined with one space, so keep cursor in sync with normalized full text.
            $cursor = $end + 1;
        }

        return [implode(' ', $parts), $locatorIndex];
    }

    private function normalizeForMatching(string $text): string
    {
        return trim((string)preg_replace('/\s+/', ' ', $text));
    }

    /**
     * What to call a document, judged by its file name: 'CC&Rs' (also filed as a declaration or covenants), 'Bylaws', or
     * '' when the name suggests neither or both. "ACC Rules" is an architectural committee's rules, not the CC&Rs.
     */
    public static function documentLabel(string $documentName): string
    {
        $ccrs = preg_match('/(?<![a-z])cc[\s_]*(?:&|and)?[\s_]*rs?(?![a-z])|covenants?|declaration/i', $documentName) === 1;
        $bylaws = preg_match('/by[\s_-]?laws?/i', $documentName) === 1;
        return $ccrs === $bylaws ? '' : ($ccrs ? 'CC&Rs' : 'Bylaws');
    }

    private function inferDocumentLabel(string $documentName): string
    {
        return self::documentLabel($documentName) ?: pathinfo($documentName, PATHINFO_FILENAME);
    }

    private function extractSectionHintFromChunk(string $text): string
    {
        if (preg_match('/\bARTICLE\s+([IVXLCDM]+)/i', $text, $m)) {
            return 'Article ' . strtoupper($m[1]);
        }
        if (preg_match('/\b(\d+(?:\.\d+)+)\b/', $text, $m)) {
            return 'Section ' . $m[1];
        }
        return '';
    }

    private function extractHeadingHintFromChunk(string $text): string
    {
        $lines = preg_split('/\R+/', (string)$text) ?: [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || strlen($trimmed) < 4) {
                continue;
            }
            if (preg_match('/^[A-Z0-9\s\-,:&().]{4,}$/', $trimmed)) {
                return $trimmed;
            }
        }
        return '';
    }

    private function extractPageHintFromChunk(string $text, string $documentName): ?int
    {
        if (preg_match('/\b(?:CC&R\S*|Bylaws)\s+(\d{1,4})\b/i', $text, $m)) {
            return (int)$m[1];
        }
        if (preg_match('/\bpage\s+(\d{1,4})\b/i', $text, $m)) {
            return (int)$m[1];
        }
        return null;
    }

    private function resolveLocatorForMatch(array $locatorIndex, int $matchOffset, string $documentName): array
    {
        $docLabel = $this->inferDocumentLabel($documentName);
        $chosen = null;

        foreach ($locatorIndex as $entry) {
            $start = (int)($entry['start'] ?? 0);
            $end = (int)($entry['end'] ?? 0);
            if ($matchOffset >= $start && $matchOffset <= $end) {
                $chosen = $entry;
                break;
            }
        }

        if ($chosen === null && !empty($locatorIndex)) {
            // Fallback to nearest chunk by absolute distance.
            $bestDistance = PHP_INT_MAX;
            foreach ($locatorIndex as $entry) {
                $start = (int)($entry['start'] ?? 0);
                $end = (int)($entry['end'] ?? 0);
                $distance = min(abs($matchOffset - $start), abs($matchOffset - $end));
                if ($distance < $bestDistance) {
                    $bestDistance = $distance;
                    $chosen = $entry;
                }
            }
        }

        if ($chosen === null) {
            return ['governing_reference' => $docLabel];
        }

        $sectionHeading = trim((string)($chosen['section_heading'] ?? ''));
        $sourcePage = $chosen['source_page'] ?? null;
        $chunkId = $chosen['chunk_id'] ?? null;

        if ($sectionHeading !== '') {
            $governingReference = $docLabel . ', ' . $sectionHeading;
        } elseif ($sourcePage !== null) {
            $governingReference = $docLabel . ', page ' . (int)$sourcePage;
        } elseif ($chunkId !== null) {
            $governingReference = $docLabel . ', chunk ' . (int)$chunkId;
        } else {
            $governingReference = $docLabel;
        }

        return [
            'governing_reference' => $governingReference,
            'source_page' => $sourcePage,
            'source_chunk_id' => $chunkId,
            'source_chunk_start' => $chosen['source_chunk_start'] ?? null,
            'source_chunk_end' => $chosen['source_chunk_end'] ?? null,
            'section_heading' => $sectionHeading,
        ];
    }

    /**
     * Collapse duplicates generated by multiple regex patterns matching the
     * same category at the same location in the same source document.
     *
     * Keeps the highest-confidence row and tracks merged pattern descriptions.
     *
     * @param array<int,array<string,mixed>> $defects
     * @return array<int,array<string,mixed>>
     */
    private function dedupeDefects(array $defects): array
    {
        $deduped = [];

        foreach ($defects as $defect) {
            $key = implode('|', [
                (string)($defect['category'] ?? ''),
                (string)($defect['severity'] ?? ''),
                (string)($defect['document'] ?? ''),
                (string)($defect['matched_position'] ?? ''),
                (string)($defect['statute_reference'] ?? ''),
            ]);

            if (!isset($deduped[$key])) {
                $base = $defect;
                $base['matched_patterns'] = [];
                if (!empty($defect['pattern_description'])) {
                    $base['matched_patterns'][] = (string)$defect['pattern_description'];
                }
                $deduped[$key] = $base;
                continue;
            }

            $existing = $deduped[$key];
            $existingConf = (float)($existing['confidence'] ?? 0);
            $candidateConf = (float)($defect['confidence'] ?? 0);

            if ($candidateConf > $existingConf) {
                $defect['matched_patterns'] = $existing['matched_patterns'] ?? [];
                if (!empty($defect['pattern_description'])) {
                    $defect['matched_patterns'][] = (string)$defect['pattern_description'];
                }
                $defect['matched_patterns'] = array_values(array_unique(array_filter($defect['matched_patterns'])));
                $deduped[$key] = $defect;
            } else {
                if (empty($existing['matched_patterns']) || !is_array($existing['matched_patterns'])) {
                    $existing['matched_patterns'] = [];
                }
                if (!empty($defect['pattern_description'])) {
                    $existing['matched_patterns'][] = (string)$defect['pattern_description'];
                }
                $existing['matched_patterns'] = array_values(array_unique(array_filter($existing['matched_patterns'])));
                $deduped[$key] = $existing;
            }
        }

        return array_values($deduped);
    }

    private function storeSidecarResults(array $results): string
    {
        $sidecarPath = $this->docsDir . 'governing_doc_health.json';
        $payload = ['report_version' => self::REPORT_VERSION] + $results;
        if (file_put_contents($sidecarPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)) === false) {
            throw new \RuntimeException('Cannot save governing-document screening results.');
        }
        return $sidecarPath;
    }

    private function getDefaultDefectCategories(): array
    {
        return [
            [
                'id'                => 'committee_rule_adoption',
                'name'              => 'Committee Rule-Adoption Authority',
                'severity'          => 'high',
                'statute_reference' => 'California Civil Code §§4340, 4350, 4360',
                'description'       => 'Provisions delegating rule-adoption authority to committees instead of the board.',
                'patterns'          => [
                    [
                        'regex'       => '/\bcommittee\b.{0,80}\b(adopt|amend|repeal|promulgate)\b.{0,80}\b(rules|regulations|standards|guidelines)/i',
                        'description' => 'Committee adopting or amending rules/standards',
                        'confidence'  => 0.8,
                    ],
                ],
                'recommendation'    => 'Amend to clarify all operating rules are adopted by the board only.',
            ],
        ];
    }
}
