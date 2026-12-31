<?php
declare(strict_types=1);
require_once __DIR__ . '/../utilities/request_context.php';

if (($argv[1] ?? '') === '--paths') {
    $_SESSION = ['login' => true, 'uid' => 1, 'is_author' => true, 'author_id' => 1, 'is_author_mode' => $argv[2] !== 'author'];
    $_GET['hoa_mode'] = $argv[2];
    require __DIR__ . '/../config.php';
    echo json_encode(['area' => getAreaSegment(), 'base' => getFileOperationBasePath('fixture-association'), 'theme' => getThemeClass()]);
    exit;
}

function checkContext(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$session = ['login' => true, 'uid' => 1, 'is_author' => true, 'author_id' => 1, 'is_author_mode' => true];
$before = $session;
checkContext(resolveHoaRequestContext([], [], [], $session)['mode'] === 'normal', 'Legacy session mode must not control requests.');
checkContext(resolveHoaRequestContext(['HTTP_X_HOA_MODE' => 'normal'], [], ['isAuthorMode' => 'false'], $session)['mode'] === 'normal', 'Explicit normal cannot fall back to author.');
checkContext(resolveHoaRequestContext(['HTTP_X_HOA_MODE' => 'author'], [], ['forceAuthorMode' => 'true'], $session)['mode'] === 'author', 'Explicit author is accepted.');
checkContext(resolveHoaRequestContext([], ['hoa_mode' => 'author'], [], $session)['mode'] === 'author', 'Direct author entry is supported.');
checkContext($before === $session, 'Resolution must not mutate session identity or mode.');

$normal = ['mode' => 'normal', 'explicit' => true];
hoaValidateWorkspaceRequest($normal, ['HTTP_X_HOA_CONTEXT' => '1', 'HTTP_X_HOA_ACCOUNT' => '1'], [], $session);
hoaValidateWorkspaceRequest($normal, [], ['hoa_context' => '1', 'hoa_account' => 'guest'], []);
foreach ([
    [['HTTP_X_HOA_CONTEXT' => '1', 'HTTP_X_HOA_ACCOUNT' => 'guest'], 'Your login has changed'],
    [['HTTP_X_HOA_CONTEXT' => '0', 'HTTP_X_HOA_ACCOUNT' => '1'], 'This page is out of date'],
] as [$headers, $message]) {
    try {
        hoaValidateWorkspaceRequest($normal, $headers, [], $session);
        throw new RuntimeException('Stale workspace context was accepted.');
    } catch (UnexpectedValueException $error) {
        checkContext(str_starts_with($error->getMessage(), $message), 'Wrong workspace context rejection.');
    }
}

foreach ([
    [['HTTP_X_HOA_MODE' => 'author'], ['hoa_mode' => 'normal'], [], $session],
    [[], [], ['forceAuthorMode' => 'true', 'isAuthorMode' => 'false'], $session],
    [[], ['hoa_mode' => ['author']], [], $session],
    [[], [], ['isAuthorMode' => ''], $session],
    [[], [], ['isAuthorMode' => ['true']], $session],
    [[], ['hoa_mode' => 'author'], [], []],
    [[], ['hoa_mode' => 'author'], [], array_merge($session, ['is_author' => false])],
] as $args) {
    try {
        resolveHoaRequestContext(...$args);
        throw new RuntimeException('Invalid/unauthorized context was accepted.');
    } catch (InvalidArgumentException | DomainException $expected) {
    }
}

foreach (['normal', 'author', 'normal'] as $mode) {
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --paths ' . escapeshellarg($mode);
    exec($command, $output, $status);
    checkContext($status === 0, 'Configuration path subprocess failed.');
    $paths = json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    $output = [];
    checkContext($paths['area'] === ($mode === 'author' ? 'templates/' : 'documents/'), 'Wrong area for explicit mode.');
    checkContext(str_contains($paths['base'], $mode === 'author' ? '/authorfiles/1/templates/' : '/userfiles/fixture-association/documents/'), 'Wrong file-operation root.');
    checkContext($paths['theme'] === "$mode-mode", 'Wrong initial theme.');
}
echo "PASS request-mode validation, permissions, session immutability, and real configuration path/theme helpers\n";
