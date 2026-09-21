<?php
// One screening pass per process, matching production: the admin UI issues a separate
// request per source, so the in-process URL cache never spans two screens.
chdir(dirname(__DIR__, 3));   // repo root
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';
require_once 'docs_factory/utilities/source_integrity.php';

$state = __DIR__ . '/.scratch_cd_source.json';
$jKey = 'test/changedetect';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);

$cmd = $argv[1] ?? '';

if ($cmd === 'init') {
    $source = [
        'citation' => 'Utah Code § 57-8a-109',
        'url' => 'http://127.0.0.1:8898/',
        'topic_keys' => ['architectural/approval_authority'],
        'topic_discovery' => ['architectural/approval_authority' => ['admission_status' => 'admitted']],
    ];
    file_put_contents($state, json_encode($source));
    exit(0);
}

$source = json_decode((string)file_get_contents($state), true);

if ($cmd === 'screen') {
    $v = screenSourceLink($source, 20);
    applySourceLinkVerdict($source, $v, date('c'), $jKey, 'system');
    file_put_contents($state, json_encode($source));
    file_put_contents($dir . '/rules.json', json_encode(['jurisdiction_label' => 'Change Detection Test', 'sources' => [$source]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    echo $v['status'] . "\n";
    exit(0);
}

if ($cmd === 'accept') {
    echo acceptSourceTextChanges($source, $jKey, 'system', date('c')) . "\n";
    file_put_contents($state, json_encode($source));
    file_put_contents($dir . '/rules.json', json_encode(['jurisdiction_label' => 'Change Detection Test', 'sources' => [$source]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    exit(0);
}

if ($cmd === 'report') {
    $v = $source['topic_discovery']['architectural/approval_authority']['verification'] ?? [];
    $c = (array)($v['change'] ?? []);
    $findings = [];
    foreach (sourceIntegrityFindings($jKey, 'system') as $f) $findings[] = $f['code'] . ':' . $f['severity'];
    echo json_encode([
        'content_hash' => (string)($v['content_hash'] ?? ''),
        'evidence_readable' => loadSourceEvidence($jKey, 'system', (string)($v['content_hash'] ?? '')) !== '',
        'last_change_check' => (string)($v['last_change_check'] ?? ''),
        'baseline_accepted_from' => (string)($v['baseline_accepted_from'] ?? ''),
        'change' => $c ? [
            'words_added' => (int)($c['words_added'] ?? 0),
            'words_removed' => (int)($c['words_removed'] ?? 0),
            'baseline_content_hash' => (string)($c['baseline_content_hash'] ?? ''),
            'current_content_hash' => (string)($c['current_content_hash'] ?? ''),
            'opening' => mb_substr((string)($c['current_excerpt_opening'] ?? ''), 0, 120),
        ] : null,
        'findings' => $findings,
        'detail' => (function () use ($jKey) {
            foreach (sourceIntegrityFindings($jKey, 'system') as $f) if ($f['code'] === 'source_text_changed') return $f['detail'];
            return '';
        })(),
    ]) . "\n";
    exit(0);
}
