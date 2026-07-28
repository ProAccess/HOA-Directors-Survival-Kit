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
     * Stores results in a governing_doc_health.json sidecar file.
     *
     * @return array
     */
    public function runHealthCheck(): array
    {
        if (!is_dir($this->docsDir)) {
            return ['success' => false, 'error' => 'Documents directory not found', 'defects' => []];
        }

        $docs = $this->loadGoverningDocuments();
        if (empty($docs)) {
            return ['success' => true, 'defects' => [], 'files_analyzed' => 0, 'note' => 'No governing documents found'];
        }

        $allDefects = [];
        foreach ($docs as $doc) {
            $allDefects = array_merge($allDefects, $this->analyzeDocumentForDefects($doc));
        }

        usort($allDefects, function ($a, $b) {
            $severityMap = ['high' => 3, 'medium' => 2, 'low' => 1];
            $scoreA = ($severityMap[$a['severity'] ?? 'low'] ?? 1) * ($a['confidence'] ?? 0.5);
            $scoreB = ($severityMap[$b['severity'] ?? 'low'] ?? 1) * ($b['confidence'] ?? 0.5);
            return $scoreB <=> $scoreA;
        });

        $reportPath = $this->storeSidecarResults([
            'generated_at' => date('c'),
            'assn_id' => $this->assnId,
            'files_analyzed' => count($docs),
            'total_defects_found' => count($allDefects),
            'defects' => $allDefects,
        ]);

        return [
            'success' => true,
            'defects' => $allDefects,
            'files_analyzed' => count($docs),
            'report_path' => $reportPath,
            'high_severity_count' => count(array_filter($allDefects, fn($d) => ($d['severity'] ?? 'low') === 'high')),
        ];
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
                            $defects[] = [
                                'category'            => $categoryName,
                                'severity'            => $category['severity'] ?? 'medium',
                                'pattern_description' => $pattern['description'] ?? '',
                                'statute_reference'   => $category['statute_reference'] ?? '',
                                'matched_text'        => mb_substr($match[0], 0, 200),
                                'matched_position'    => $match[1],
                                'document'            => $docName,
                                'confidence'          => (float)($pattern['confidence'] ?? 0.7),
                                'recommendation'      => $category['recommendation'] ?? '',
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

    private function loadGoverningDocuments(): array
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

            if (is_file($sidecarPath)) {
                $decoded = json_decode((string)@file_get_contents($sidecarPath), true);
                if (is_array($decoded)) {
                    $parts = [];
                    foreach ((array)($decoded['chunks'] ?? []) as $chunk) {
                        $chunkText = trim((string)($chunk['text'] ?? ''));
                        if ($chunkText !== '') {
                            $parts[] = $chunkText;
                        }
                    }
                    $text = implode("\n\n", $parts);
                }
            }

            $text = trim(preg_replace('/\s+/', ' ', $text));
            if ($text !== '') {
                $docs[] = ['name' => $filename, 'text' => $text];
            }
        }

        return $docs;
    }

    private function storeSidecarResults(array $results): string
    {
        $sidecarPath = $this->docsDir . 'governing_doc_health.json';
        $payload = ['report_version' => self::REPORT_VERSION] + $results;
        @file_put_contents($sidecarPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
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
