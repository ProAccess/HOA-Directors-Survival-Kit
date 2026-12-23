<?php

namespace HOAKit;

/**
 * The complete text of an association's governing documents, taken from the analysis saved beside each file when it was
 * processed. Only an analysis that still matches its file is used.
 */
final class GoverningDocumentReader
{
    private string $directory;

    public function __construct(string $directory)
    {
        $this->directory = rtrim($directory, '/') . '/';
    }

    /**
     * Every governing document whose saved text is current; the rest are named, not skipped silently.
     *
     * @return array{documents: array<int,array{name:string,text:string}>, unavailable: string[]}
     */
    public function currentDocuments(): array
    {
        [$documents, $unavailable] = [[], []];
        foreach (is_dir($this->directory) ? new \DirectoryIterator($this->directory) : [] as $entry) {
            $name = $entry->getFilename();
            if (!$entry->isFile() || !in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['pdf', 'docx', 'doc', 'rtf', 'txt'], true)) {
                continue;
            }
            $text = $this->currentText($entry->getPathname());
            if ($text === '') {
                $unavailable[] = $name;
            } else {
                $documents[] = ['name' => $name, 'text' => $text];
            }
        }
        usort($documents, static fn($a, $b) => strcmp($a['name'], $b['name']));
        sort($unavailable);
        return ['documents' => $documents, 'unavailable' => $unavailable];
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

    /** '' when the file has not been processed, or has changed since. */
    private function currentText(string $path): string
    {
        $analysisPath = $this->directory . pathinfo($path, PATHINFO_FILENAME) . '.analysis.json';
        if (is_link($path) || is_link($analysisPath) || !is_file($analysisPath)) {
            return '';
        }
        $analysis = json_decode((string)@file_get_contents($analysisPath), true);
        $processedAt = is_array($analysis) ? strtotime((string)($analysis['processed_at'] ?? '')) : false;
        if ($processedAt === false || ($analysis['source_file'] ?? null) !== basename($path)
            || !isset($analysis['bytes']) || (int)$analysis['bytes'] !== filesize($path) || filemtime($path) > $processedAt) {
            return '';
        }
        $parts = array_map(static fn($chunk) => trim((string)preg_replace('/\s+/', ' ', (string)($chunk['text'] ?? ''))), (array)($analysis['chunks'] ?? []));
        return implode(' ', array_filter($parts, static fn($part) => $part !== ''));
    }
}
