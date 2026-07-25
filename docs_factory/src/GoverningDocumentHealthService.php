<?php

namespace HOAKit;

/**
 * Whole-Document Health Check for Governing Documents
 *
 * Runs independently from topic-scoped overlay analysis.
 * Detects known defect categories across entire CC&Rs/Bylaws documents,
 * produces attorney-readable health report with confidence scoring,
 * caches results in sidecar JSON file.
 *
 * This is Phase 1 of multi-jurisdiction defect pattern library.
 */
class GoverningDocumentHealthService
{
    const SIDECAR_SUFFIX = '.governing_doc_health.json';
    const REPORT_VERSION = 'v1';

    private $assnId;
    private $docsDir;
    private $defectCategories = [];

    public function __construct(string $assnId, string $docsDir, array $defectCategories = [])
    {
        $this->assnId = $assnId;
        $this->docsDir = rtrim($docsDir, '/') . '/';
        // Load default categories or use provided ones
        $this->defectCategories = !empty($defectCategories) 
            ? $defectCategories 
            : $this->getDefaultDefectCategories();
    }

    /**
     * Run health check across all governing documents in the directory.
     * Stores results in sidecar JSON file.
     *
     * @return array Results with 'success', 'defects', 'files_analyzed', 'report_path'
     */
    public function runHealthCheck(): array
    {
        if (!is_dir($this->docsDir)) {
            return [
                'success' => false,
                'error' => 'Documents directory not found',
                'defects' => [],
            ];
        }

        // Collect all governing docs (PDF text sidecars)
        $docs = $this->loadGoverningDocuments();
        if (empty($docs)) {
            return [
                'success' => true,
                'defects' => [],
                'files_analyzed' => 0,
                'note' => 'No governing documents found',
            ];
        }

        // Run defect detection across collected docs
        $allDefects = [];
        foreach ($docs as $doc) {
            $docDefects = $this->analyzeDocumentForDefects($doc);
            $allDefects = array_merge($allDefects, $docDefects);
        }

        // Score and rank defects by severity
        usort($allDefects, function ($a, $b) {
            $severityMap = ['high' => 3, 'medium' => 2, 'low' => 1];
            $scoreA = ($severityMap[$a['severity'] ?? 'low'] ?? 1) * ($a['confidence'] ?? 0.5);
            $scoreB = ($severityMap[$b['severity'] ?? 'low'] ?? 1) * ($b['confidence'] ?? 0.5);
            return $scoreB <=> $scoreA; // Descending
        });

        // Store results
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
     * Analyze a single document for known defect patterns.
     *
     * @param array $doc Document with 'name' and 'text'
     * @return array Array of detected defects
     */
    private function analyzeDocumentForDefects(array $doc): array
    {
        $text = (string)($doc['text'] ?? '');
        $docName = (string)($doc['name'] ?? 'Unknown');
        $defects = [];

        foreach ($this->defectCategories as $category) {
            $categoryName = $category['name'] ?? '';
            $patterns = (array)($category['patterns'] ?? []);

            foreach ($patterns as $pattern) {
                $regex = $pattern['regex'] ?? '';
                if (empty($regex)) continue;

                try {
                    if (preg_match_all($regex, $text, $matches, PREG_OFFSET_CAPTURE)) {
                        foreach ($matches[0] as $match) {
                            $defects[] = [
                                'category' => $categoryName,
                                'severity' => $category['severity'] ?? 'medium',
                                'pattern_description' => $pattern['description'] ?? '',
                                'statute_reference' => $category['statute_reference'] ?? '',
                                'matched_text' => mb_substr($match[0], 0, 200),
                                'matched_position' => $match[1],
                                'document' => $docName,
                                'confidence' => $pattern['confidence'] ?? 0.7,
                                'recommendation' => $category['recommendation'] ?? '',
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

    /**
     * Load all governing documents from the sidecar analysis files.
     *
     * @return array Array of documents with 'name' and 'text'
     */
    private function loadGoverningDocuments(): array
    {
        $docs = [];
        $files = @glob($this->docsDir . '*.analysis_sidecar.json');

        if (!is_array($files)) {
            return [];
        }

        foreach ($files as $sidecarPath) {
            $content = @file_get_contents($sidecarPath);
            if (!$content) continue;

            $data = json_decode($content, true);
            if (!is_array($data)) continue;

            $docName = basename($sidecarPath, '.analysis_sidecar.json');
            $text = (string)($data['document_text'] ?? '');

            if (!empty($text)) {
                $docs[] = [
                    'name' => $docName,
                    'text' => $text,
                ];
            }
        }

        return $docs;
    }

    /**
     * Store health check results in sidecar JSON file.
     *
     * @param array $results Health check results
     * @return string Path to sidecar file
     */
    private function storeSidecarResults(array $results): string
    {
        $sidecarPath = $this->docsDir . 'health_check' . self::SIDECAR_SUFFIX;

        $payload = [
            'report_version' => self::REPORT_VERSION,
        ] + $results;

        @file_put_contents($sidecarPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $sidecarPath;
    }

    /**
     * Get default (placeholder) defect categories.
     * Will be populated from Fable 5 analysis results.
     *
     * @return array Array of defect category definitions
     */
    private function getDefaultDefectCategories(): array
    {
        return [
            [
                'name' => 'Committee Authority Delegation',
                'severity' => 'high',
                'statute_reference' => 'California Civil Code §4350',
                'description' => 'Provisions delegating rule-adoption or architectural authority to committees instead of board',
                'patterns' => [
                    [
                        'regex' => '/committee.*\bauthority\b.*\badopt\b|\bcommittee\b.*\b(rules|standards)/i',
                        'description' => 'Committee rule-adoption language',
                        'confidence' => 0.6,
                    ],
                ],
                'recommendation' => 'Review and clarify that board retains final authority; statute requires board governance.',
            ],
        ];
    }
}
