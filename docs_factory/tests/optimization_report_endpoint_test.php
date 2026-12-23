<?php

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$sandbox = sys_get_temp_dir() . '/hoa-report-test-' . bin2hex(random_bytes(8));
$root = dirname(__DIR__, 2);
mkdir($sandbox, 0700, true);
$router = <<<'PHP'
<?php
session_start();
$_SESSION = [
    'login' => ($_GET['login'] ?? '1') === '1', 'is_author' => true, 'author_id' => '47', 'uid' => '47',
    'user_type' => ($_GET['admin'] ?? '1') === '1' ? 1 : 0,
];
session_write_close();
$_SERVER['HTTP_X_HOA_MODE'] = $_GET['mode'] ?? 'author';
$_SERVER['HTTP_X_HOA_CONTEXT'] = '1';
$_SERVER['HTTP_X_HOA_ACCOUNT'] = '47';
$_SERVER['HTTP_X_HOA_ASSOCIATION'] = $_GET['association'] ?? ($_POST['assn_ID'] ?? '');
$_SERVER['SCRIPT_FILENAME'] = getenv('HOA_TEST_ROOT') . '/docs_factory/utilities/file_functions.php';
require_once getenv('HOA_TEST_ROOT') . '/vendor/autoload.php';
require getenv('HOA_TEST_SANDBOX') . '/stand_in_ai.php';
require getenv('HOA_TEST_ROOT') . '/docs_factory/config.php';
$path_userfiles = getenv('HOA_TEST_SANDBOX') . '/userfiles/';
$path_authorfiles = getenv('HOA_TEST_SANDBOX') . '/authorfiles/';
require getenv('HOA_TEST_ROOT') . '/docs_factory/utilities/file_functions.php';
PHP;
file_put_contents($sandbox . '/router.php', $router);
// Takes the real client's name, so no request leaves this machine or reaches the usage log.
file_put_contents($sandbox . '/stand_in_ai.php', <<<'PHP'
<?php
namespace HOAKit\AI;
final class ProviderAiClient extends AbstractAiClient
{
    public function getProviderName(): string { return 'stand-in'; }
    public function isConfigured(): bool { return true; }
    public function resolveEffectiveModel(): string { return 'stand-in'; }
    public function createMessage(array $messages, string $system = '', int $maxTokens = 512, ?float $temperature = null): array
    {
        file_put_contents(getenv('HOA_TEST_SANDBOX') . '/ai_calls', '.', FILE_APPEND);
        return ['ok' => true, 'response' => ['stop_reason' => 'end_turn', 'usage' => ['output_tokens' => 5], 'content' => [['type' => 'text',
            'text' => json_encode(['status' => 'unchanged', 'entry' => 'Synthetic Florida guidance.', 'conflicts' => []])]]]];
    }
    public function createMessageWithTools(array $messages, string $system, int $maxTokens, array $tools, int $maxContinuations = 4): array
    {
        return $this->createMessage($messages, $system, $maxTokens);
    }
}
PHP);
$profile = '123456789012TESTAA';
$otherProfile = '123456789013TESTBB';
$reports = "$sandbox/authorfiles/47/test_profile_inputs/$profile/documents/Guide/reports";
$otherReports = "$sandbox/authorfiles/47/test_profile_inputs/$otherProfile/documents/Guide/reports";
mkdir($reports, 0700, true);
mkdir($otherReports, 0700, true);
file_put_contents("$reports/Report_Composition-older.md", 'Older report');
file_put_contents("$reports/Report_Composition-newer.md", 'Latest report');
file_put_contents("$reports/Report_Composition_Rewrite_Effects-newer.md", 'Different report');
file_put_contents("$otherReports/Report_Composition-other.md", 'Other profile');
touch("$reports/Report_Composition-older.md", time() - 60);
touch("$reports/Report_Composition_Rewrite_Effects-newer.md", time() + 60);
symlink("$otherReports/Report_Composition-other.md", "$reports/Report_Composition-link.md");
mkdir("$sandbox/outside", 0700);
mkdir("$sandbox/authorfiles/47/test_profile_inputs/$profile/documents/Linked", 0700, true);
symlink("$sandbox/outside", "$sandbox/authorfiles/47/test_profile_inputs/$profile/documents/Linked/reports");
mkdir("$sandbox/authorfiles/47/test_profile_inputs/$profile/documents/OtherGuide", 0700, true);
symlink($reports, "$sandbox/authorfiles/47/test_profile_inputs/$profile/documents/OtherGuide/reports");
$profileDir = "$sandbox/authorfiles/47/test_profiles";
mkdir($profileDir, 0700, true);
$profileData = ['country' => ['value' => 'us'], 'state_abbr' => ['value' => 'CA']];
file_put_contents("$profileDir/Profile_$profile.json", json_encode($profileData));
file_put_contents("$profileDir/Profile_$otherProfile.json", json_encode([
    'country' => ['value' => 'us'], 'state_abbr' => ['value' => 'FL'],
]));
$canadianProfile = '123456789014TESTCC';
file_put_contents("$profileDir/Profile_$canadianProfile.json", json_encode([
    'country' => ['value' => 'ca'], 'state_abbr' => ['value' => 'CA'],
]));
$emptyProfile = '123456789015TESTDD';
file_put_contents("$profileDir/Profile_$emptyProfile.json", json_encode([
    'country' => ['value' => 'us'], 'state_abbr' => ['value' => 'FL'],
]));
$governing = "$sandbox/authorfiles/47/test_profile_inputs/$profile/governing_docs";
$normalGoverning = "$sandbox/userfiles/$profile/governing_docs";
mkdir($governing, 0700, true);
mkdir($normalGoverning, 0700, true);
file_put_contents("$sandbox/userfiles/$profile/Profile_$profile.json", json_encode($profileData));
foreach ([$governing, $normalGoverning] as $folder) {
    $text = 'The committee may adopt operating rules for the association.';
    file_put_contents("$folder/Bylaws.txt", $text);
    file_put_contents("$folder/Bylaws.analysis.json", json_encode([
        'source_file' => 'Bylaws.txt', 'processed_at' => date('c'), 'bytes' => strlen($text),
        'chunks' => [['text' => $text]],
    ]));
    file_put_contents("$folder/CCRs.txt", 'No processed extraction exists.');
}
$flRoot = "$sandbox/authorfiles/47/test_profile_inputs/$otherProfile";
$flGoverning = "$flRoot/governing_docs";
mkdir($flGoverning, 0700, true);
mkdir("$flRoot/Govdoc_Modified", 0700, true);
$flText = 'Board meetings require one day of notice.';
file_put_contents("$flGoverning/Bylaws.txt", $flText);
file_put_contents("$flGoverning/Bylaws.analysis.json", json_encode([
    'source_file' => 'Bylaws.txt', 'processed_at' => date('c'), 'bytes' => strlen($flText),
    'chunks' => [['text' => $flText]],
]));
$flTopic = 'meetings/notice_requirement';
$flLegal = "$sandbox/authorfiles/47/legal_packages/jurisdictions/us/fl";
mkdir("$flLegal/meetings", 0700, true);
$flTopicFile = "$flLegal/$flTopic.md";
file_put_contents($flTopicFile, 'Synthetic Florida guidance.');
file_put_contents("$flLegal/rules.json", json_encode(['sources' => [
    ['admission_status' => 'admitted', 'topic_discovery' => [$flTopic => ['admission_status' => 'admitted', 'verification' => [
        'citation_claimed' => 'Example FL section', 'verified_url' => 'https://example.test/statute',
        'verified_at' => '2026-01-01', 'sections_not_on_page' => [],
    ]]]],
    ['admission_status' => 'rejected', 'topic_discovery' => [$flTopic => ['admission_status' => 'admitted', 'verification' => [
        'citation_claimed' => 'Rejected citation', 'verified_url' => 'https://example.test/rejected',
        'verified_at' => '2026-01-01',
    ]]]],
]]));
$flDocHash = hash('sha256', json_encode((new \HOAKit\GovdocModifiedService($otherProfile, $flRoot))->computeGovdocFingerprints(),
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
$flCache = [
    'topic_key' => $flTopic, 'jurisdiction_key' => 'us/fl',
    'base_hash' => hash_file('sha256', $flTopicFile), 'govdoc_hash' => $flDocHash,
    'updated_at' => date('c'),
    'conflicts' => [['source' => 'Bylaws Section 2', 'text' => $flText,
        'reason' => 'Compare the notice period with the applicable state requirements.']],
];
$flCache['attorney_conflicts'] = $flCache['conflicts'];
file_put_contents("$flRoot/Govdoc_Modified/topic_result_cache.json", json_encode(['test' => $flCache]));
$normalFlRoot = "$sandbox/userfiles/$otherProfile";
mkdir("$normalFlRoot/governing_docs", 0700, true);
mkdir("$normalFlRoot/Govdoc_Modified", 0700, true);
file_put_contents("$normalFlRoot/Profile_$otherProfile.json", json_encode([
    'country' => ['value' => 'us'], 'state_abbr' => ['value' => 'FL'],
]));
file_put_contents("$normalFlRoot/governing_docs/Bylaws.txt", $flText);
file_put_contents("$normalFlRoot/governing_docs/Bylaws.analysis.json", json_encode([
    'source_file' => 'Bylaws.txt', 'processed_at' => date('c'), 'bytes' => strlen($flText),
    'chunks' => [['text' => $flText]],
]));
file_put_contents("$normalFlRoot/Govdoc_Modified/topic_result_cache.json", json_encode(['test' => $flCache]));

$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (!$socket) throw new RuntimeException("Cannot allocate test port: $error");
$address = stream_socket_get_name($socket, false);
fclose($socket);
$env = array_merge($_ENV, [
    'PATH' => getenv('PATH'), 'APP_ENV' => 'production',
    'HOA_TEST_ROOT' => $root, 'HOA_TEST_SANDBOX' => $sandbox,
    'AI_STATE_DIR' => $sandbox,
]);
$server = proc_open([PHP_BINARY, '-S', $address, $sandbox . '/router.php'],
    [['pipe', 'r'], ['file', $sandbox . '/server.log', 'a'], ['file', $sandbox . '/server.log', 'a']],
    $pipes, $root, $env);
if (!is_resource($server)) throw new RuntimeException('Cannot start test server.');
fclose($pipes[0]);

$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) throw new RuntimeException($message);
    $checks++;
};
$readDocument = static function (string $text, int $secondsFromNow) use ($flGoverning, $flText): void {
    file_put_contents("$flGoverning/Bylaws.analysis.json", json_encode([
        'source_file' => 'Bylaws.txt', 'processed_at' => date('c', time() + $secondsFromNow), 'bytes' => strlen($flText),
        'chunks' => [['text' => $text]],
    ]));
};
$post = static function (array $fields, string $query = '') use ($address): array {
    $context = stream_context_create(['http' => [
        'method' => 'POST', 'ignore_errors' => true, 'timeout' => 10,
        'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
        'content' => http_build_query($fields),
    ]]);
    $body = file_get_contents("http://$address/$query", false, $context);
    if ($body === false) throw new RuntimeException('Report request failed.');
    $data = json_decode($body, true);
    if (!is_array($data)) throw new RuntimeException("Invalid endpoint response: $body");
    preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $match);
    return [(int)($match[1] ?? 0), $data];
};
$remove = static function (string $dir) use (&$remove): void {
    foreach (new DirectoryIterator($dir) as $entry) {
        if ($entry->isDot()) continue;
        if ($entry->isDir() && !$entry->isLink()) $remove($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($dir);
};

try {
    $ready = false;
    for ($i = 0; $i < 100; $i++) {
        $connection = @fsockopen('127.0.0.1', (int)substr(strrchr($address, ':'), 1), $errno, $error, 0.1);
        if ($connection) { fclose($connection); $ready = true; break; }
        usleep(50000);
    }
    $check($ready, 'Test server did not start.');
    $request = ['action' => 'readDocumentReport', 'assn_ID' => $profile,
        'latest_optimization_report' => '1', 'template_folder' => 'Guide'];
    [$status, $result] = $post($request);
    $check($status === 200 && ($result['content'] ?? '') === 'Latest report'
        && ($result['filename'] ?? '') === 'Report_Composition-newer.md',
        'Latest report selection must ignore other report types and symlinks.');
    [$status, $result] = $post(array_replace($request, ['assn_ID' => $otherProfile]));
    $check($status === 200 && ($result['content'] ?? '') === 'Other profile', 'Profiles must remain isolated.');
    [$status] = $post(array_replace($request, ['template_folder' => 'Missing']));
    $check($status === 404, 'A missing template must not return another report.');
    [$status] = $post(array_replace($request, ['template_folder' => '../Guide']));
    $check($status === 400, 'A traversal template must be rejected.');
    [$status] = $post(array_replace($request, ['template_folder' => 'Linked']));
    $check($status === 403, 'A reports directory symlink outside the profile must be rejected.');
    [$status] = $post(array_replace($request, ['template_folder' => 'OtherGuide']));
    $check($status === 403, 'A reports directory symlink must not select another template report.');
    [$status] = $post($request, '?admin=0');
    $check($status === 403, 'The saved-report endpoint must remain admin-only.');
    [$status] = $post($request, '?mode=normal');
    $check($status === 400, 'Author report discovery must not run in normal mode.');
    [$status, $result] = $post(['action' => 'readDocumentReport', 'assn_ID' => $profile,
        'pathFile' => 'Guide/reports/Report_Composition-older.md']);
    $check($status === 200 && ($result['content'] ?? '') === 'Older report', 'Explicit report reads must still work.');
    $attorneyRequest = ['action' => 'getAttorneyGoverningReport', 'assn_ID' => $profile];
    foreach (['author', 'normal'] as $mode) {
        [$status, $result] = $post($attorneyRequest, '?mode=' . $mode);
        $check($status === 200 && ($result['jurisdiction'] ?? '') === 'California'
            && ($result['analyzed_documents'] ?? []) === ['Bylaws.txt']
            && ($result['unavailable_documents'] ?? []) === ['CCRs.txt']
            && ($result['defects'][0]['severity'] ?? '') === 'high'
            && ($result['topics_compared'] ?? null) === []
            && ($result['pattern_screening'] ?? false)
            && !isset($result['report_content']), "$mode attorney screening must show findings and unavailable sources only.");
    }
    $check(!is_file("$governing/governing_doc_health.json") && !is_file("$normalGoverning/governing_doc_health.json"),
        'Viewing an attorney report must not overwrite saved health results.');
    [$status, $result] = $post(array_replace($attorneyRequest, ['assn_ID' => $otherProfile]));
    $check($status === 200 && ($result['jurisdiction'] ?? '') === 'Florida'
        && empty($result['pattern_screening']) && ($result['topics_available'] ?? 0) > 0
        && ($result['topics_compared'][0]['topic'] ?? '') === $flTopic
        && ($result['topics_compared'][0]['outcome'] ?? '') === 'recorded'
        && ($result['topics_compared'][0]['authorities'][0]['citation'] ?? '') === 'Example FL section'
        && count($result['topics_compared'][0]['authorities'] ?? []) === 1
        && ($result['defects'][0]['matched_text'] ?? '') === $flText
        && ($result['defects'][0]['severity'] ?? '') === 'unclassified',
        'A Florida report must show matching state-topic comparisons, not California rules.');
    [$status, $result] = $post(array_replace($attorneyRequest, ['assn_ID' => $otherProfile]),
        '?mode=normal&association=' . $otherProfile);
    $check($status === 200 && ($result['jurisdiction'] ?? '') === 'Florida'
        && ($result['topics_compared'][0]['outcome'] ?? '') === 'recorded',
        'The state-specific report must work with a normal-mode association.');
    $legacyCache = $flCache;
    unset($legacyCache['attorney_conflicts']);
    file_put_contents("$flRoot/Govdoc_Modified/topic_result_cache.json", json_encode(['test' => $legacyCache]));
    [$status, $result] = $post(array_replace($attorneyRequest, ['assn_ID' => $otherProfile]));
    $check($status === 200 && ($result['topics_compared'][0]['outcome'] ?? '') === 'unverified',
        'Older cached results must not claim a verified conflict-analysis outcome.');
    $wrongStateCache = $flCache;
    $wrongStateCache['jurisdiction_key'] = 'us/ca';
    file_put_contents("$flRoot/Govdoc_Modified/topic_result_cache.json", json_encode(['test' => $wrongStateCache]));
    [$status, $result] = $post(array_replace($attorneyRequest, ['assn_ID' => $otherProfile]));
    $check($status === 200 && ($result['topics_compared'] ?? null) === [] && ($result['defects'] ?? null) === [],
        'Comparisons from another state must not be reported.');
    file_put_contents("$flRoot/Govdoc_Modified/topic_result_cache.json", json_encode(['test' => $flCache]));
    $readDocument('Different text read from the same file.', 0);
    [$status, $result] = $post(array_replace($attorneyRequest, ['assn_ID' => $otherProfile]));
    $check($status === 200 && ($result['topics_compared'] ?? null) === [],
        'Different text read from the same document must invalidate the comparison.');
    $readDocument($flText, 0);
    file_put_contents($flTopicFile, 'Changed Florida guidance.');
    [$status, $result] = $post(array_replace($attorneyRequest, ['assn_ID' => $otherProfile]));
    $check($status === 200 && ($result['topics_compared'] ?? null) === [],
        'A changed Adaptive Topic must invalidate the prior comparison.');
    file_put_contents($flTopicFile, 'Synthetic Florida guidance.');
    file_put_contents("$flGoverning/CCRs.txt", 'An unprocessed document.');
    [$status, $result] = $post(array_replace($attorneyRequest, ['assn_ID' => $otherProfile]));
    $check($status === 200 && ($result['topics_compared'] ?? null) === []
        && ($result['unavailable_documents'] ?? []) === ['CCRs.txt'],
        'An unavailable document must prevent reuse of an incomplete comparison.');
    unlink("$flGoverning/CCRs.txt");
    file_put_contents("$flGoverning/Bylaws.txt", 'The document has changed.');
    [$status, $result] = $post(array_replace($attorneyRequest, ['assn_ID' => $otherProfile]));
    $check($status === 200 && ($result['topics_compared'] ?? null) === []
        && in_array('Bylaws.txt', $result['unavailable_documents'] ?? [], true),
        'Changed documents must invalidate saved comparisons.');
    [$status] = $post(array_replace($attorneyRequest, ['assn_ID' => $canadianProfile]));
    $check($status === 422, 'California screening rules must not run for a Canadian profile.');
    [$status, $result] = $post(array_replace($attorneyRequest, ['assn_ID' => $emptyProfile]));
    $check($status === 200 && ($result['jurisdiction'] ?? '') === 'Florida'
        && ($result['files_analyzed'] ?? -1) === 0 && ($result['topics_compared'] ?? null) === [],
        'An association without governing documents must receive an explicitly incomplete report.');
    [$status] = $post(['action' => 'runGoverningDocumentHealthCheck', 'assn_ID' => $otherProfile]);
    $check($status === 422, 'The automatic health check must also reject the wrong jurisdiction.');
    [$status] = $post(['action' => 'runGoverningDocumentHealthCheck', 'assn_ID' => $profile], '?mode=normal');
    $check($status === 422 && !is_file("$normalGoverning/governing_doc_health.json"),
        'The automatic health check must not save an incomplete scan.');
    [$status] = $post($attorneyRequest, '?mode=normal&association=different');
    $check($status === 400, 'Normal screening must match the active workspace association.');
    [$status] = $post($attorneyRequest, '?login=0');
    $check($status === 403, 'Attorney reports require a signed-in user.');
    $reviewRequest = ['action' => 'reviewGoverningDocumentsGroup', 'assn_ID' => $profile, 'statute_group' => 'meetings'];
    [$status, $result] = $post($attorneyRequest, '?mode=normal');
    $check(count($result['advisory']['groups'] ?? []) === 10 && $result['advisory']['can_run'] === false && $result['advisory']['findings'] === [],
        'The California report must list the statute check and refuse to offer it while a document is unprocessed.');
    [$status] = $post($reviewRequest, '?mode=normal');
    $check($status === 422, 'An incomplete set of documents must never be sent for review.');
    [$status, $result] = $post(array_replace($attorneyRequest, ['assn_ID' => $otherProfile]));
    $check(!isset($result['advisory']), 'A state without released statute text must not offer the check.');
    [$status] = $post(array_replace($reviewRequest, ['assn_ID' => $otherProfile]));
    $check($status === 422, 'A state without released statute text must not run the check.');
    [$status] = $post($reviewRequest, '?login=0');
    $check($status === 403, 'The statute check requires a signed-in user.');
    [$status] = $post($reviewRequest, '?mode=normal&association=different');
    $check($status === 400, 'The statute check must match the active workspace association.');
    $ccrText = file_get_contents("$normalGoverning/CCRs.txt");
    file_put_contents("$normalGoverning/CCRs.analysis.json", json_encode([
        'source_file' => 'CCRs.txt', 'processed_at' => date('c'), 'bytes' => strlen($ccrText),
        'chunks' => [['text' => $ccrText]],
    ]));
    [$status, $result] = $post(['action' => 'runGoverningDocumentHealthCheck', 'assn_ID' => $profile], '?mode=normal');
    $check($status === 200 && ($result['success'] ?? false) && ($result['files_analyzed'] ?? 0) === 2
        && is_file("$normalGoverning/governing_doc_health.json"), 'A complete California health check remains available.');
    [$status] = $post(array_replace($reviewRequest, ['statute_group' => 'unknown']), '?mode=normal');
    $check($status === 422, 'An unknown statute group must be rejected.');
    $law = \HOAKit\GoverningDocumentAdvisoryService::loadStatutes("$root/docs_factory/gendocs/legal_packages/jurisdictions/us/ca/advisory_statutes.json");
    $loaded = (new \HOAKit\GoverningDocumentHealthService('t', $normalGoverning, [['name' => 'none', 'patterns' => []]]))->currentDocuments()['documents'];
    $citation = $law['groups']['meetings']['sections'][0]['citation'];
    $key = (new ReflectionMethod(\HOAKit\GoverningDocumentAdvisoryService::class, 'resultKey'))->invoke(null, $law['groups']['meetings'], $loaded, '');
    file_put_contents(dirname($normalGoverning) . '/' . \HOAKit\GoverningDocumentAdvisoryService::RESULTS_FILE, json_encode(['groups' => ['meetings' => [
        'key' => $key, 'reviewed_at' => '2026-12-22T00:00:00+00:00', 'result' => ['success' => true, 'error' => '', 'sections' => [$citation => 'conflict'], 'sections_not_applicable' => [],
            'findings' => [['section' => $citation, 'effect' => 'Test.', 'statute' => [], 'conflict' => 'Test.', 'document' => 'Bylaws.txt', 'location' => '', 'quote' => 'The committee may adopt operating rules', 'priority' => 'high']]],
    ]]]));
    [$status, $result] = $post($reviewRequest, '?mode=normal');
    $check($status === 200 && $result['success'] && $result['from_saved'], 'A saved part must be returned without calling the AI.');
    [$status, $result] = $post($attorneyRequest, '?mode=normal');
    $check($result['advisory']['can_run'] && $result['advisory']['findings'][0]['points'][0]['section'] === $citation
        && count(array_filter(array_column($result['advisory']['groups'], 'reviewed_at'))) === 1, 'The report must show saved findings and which parts remain.');
    file_put_contents("$normalGoverning/Bylaws.txt", 'Changed after extraction.');
    [$status, $result] = $post($attorneyRequest, '?mode=normal');
    $check($status === 200 && ($result['files_analyzed'] ?? -1) === 1
        && in_array('Bylaws.txt', $result['unavailable_documents'] ?? [], true),
        'Stale analysis must be reported as unavailable, not as a clean scan.');
    // Preparing topics, then reading the same document again: with the same outcome, and with a better one.
    file_put_contents("$flGoverning/Bylaws.txt", $flText);
    $readDocument($flText, 0);
    unlink("$flRoot/Govdoc_Modified/topic_result_cache.json");
    $report = static fn(): array => $post(array_replace($attorneyRequest, ['assn_ID' => $otherProfile]))[1]['topics_compared'] ?? [];
    $prepare = static function () use ($post, $otherProfile, $flTopic, $sandbox): int {
        [$status, $result] = $post(['action' => 'prepareGovdocModifiedTopics', 'assn_ID' => $otherProfile, 'topic_keys' => json_encode([$flTopic])]);
        if ($status !== 200 || empty($result['success'])) throw new RuntimeException('Topics were not prepared: ' . json_encode($result));
        return strlen((string)@file_get_contents("$sandbox/ai_calls"));
    };
    $check($prepare() === 1 && ($report()[0]['outcome'] ?? '') === 'recorded', 'Preparing topics must save the explicit conflict result, even when it is empty.');
    $readDocument($flText, 60);
    $check(count($report()) === 1 && $prepare() === 1 && count($report()) === 1, 'Reading a document again with the same outcome must keep its comparisons and not pay for them again.');
    $readDocument($flText . ' Two days for a budget meeting.', 120);
    $check($report() === [], 'A comparison made from text that has since changed must not be reported.');
    $check($prepare() === 2 && count($report()) === 1, 'Preparing topics must replace the comparisons the report rejected.');
    $check($prepare() === 2, 'The replacements must then be reused.');
    // The same publication in the author's template and in a user's renamed copy.
    $manifest = json_encode(['publications' => [['id' => 'sample-guide', 'entry_file' => 'Guide.md']]]);
    foreach (["$sandbox/authorfiles/47/templates/Guide", dirname($normalGoverning) . '/documents/Our Renamed Copy'] as $folder) {
        if (!is_dir($folder)) mkdir($folder, 0700, true);
        file_put_contents("$folder/_publications.json", $manifest);
    }
    $timeRequest = ['action' => 'processingTime', 'run_kind' => 'publish', 'run_entry' => 'Guide/Guide.md', 'run_format' => 'pdf', 'run_options' => 'test', 'assn_ID' => $profile];
    [$status, $result] = $post($timeRequest);
    $check($status === 200 && array_key_exists('usual_seconds', $result) && $result['usual_seconds'] === null && is_bool($result['busy']), 'An untimed run must report no usual time.');
    foreach ([30, 30, 30] as $seconds) [$status, $result] = $post($timeRequest + ['seconds' => $seconds]);
    $check($status === 200 && ($result['busy'] || $result['usual_seconds'] === 36), 'Timed runs must produce an estimate.');
    [$status, $result] = $post(array_replace($timeRequest, ['run_entry' => 'Our Renamed Copy/Guide.md']), '?mode=normal');
    $check($status === 200 && ($result['busy'] || $result['usual_seconds'] === 36), 'A renamed copy must share its publication\'s times: ' . json_encode($result));
    [$status, $result] = $post(array_replace($timeRequest, ['run_entry' => 'Unregistered/Private Name.md', 'seconds' => 30]));
    $check($status === 200 && $result['usual_seconds'] === null && !str_contains((string)@file_get_contents("$sandbox/processing_times.json"), 'Private'), 'A document without a publication ID must not be recorded.');
    [$status] = $post(array_replace($timeRequest, ['run_kind' => 'other']));
    $check($status === 400, 'An unknown kind of run must be rejected.');
    [$status] = $post($timeRequest, '?login=0');
    $check($status === 403, 'Processing times require a signed-in user.');
    echo "$checks optimization and attorney report endpoint checks passed\n";
} finally {
    proc_terminate($server);
    proc_close($server);
    $remove($sandbox);
}
