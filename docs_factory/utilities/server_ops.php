<?php

/**
 * server_ops.php — The dashboard's side of the server job service.
 *
 * The web app can't touch the server or the backups. It files a request in the
 * job queue (/var/hoakit-ops/requests, mounted from the host); a root service on the
 * host (scripts/vps_ops_agent.py) runs it and writes results to /var/hoakit-ops/status,
 * which this file reads. The service re-validates everything; checks here give the
 * administrator immediate, specific feedback.
 */

declare(strict_types=1);

const OPS_JOB_ACTIONS = ['refresh_status', 'backup_now', 'verify', 'test_alert', 'list_files', 'restore', 'clear_errors'];
const OPS_ASSN_ID_PATTERN = '/^\d{9}[A-Z0-9]{3,30}$/';
const OPS_MAX_QUEUED = 20;

function opsDir(): string
{
    return rtrim((string)(getenv('HOAKIT_OPS_DIR') ?: '/var/hoakit-ops'), '/');
}

/** True when the job service is set up on this server (the queue is mounted and writable). */
function opsAvailable(): bool
{
    $requests = opsDir() . '/requests';
    return is_dir($requests) && is_writable($requests);
}

function opsReadJson(string $path): ?array
{
    if (!is_file($path)) {
        return null;
    }
    $data = json_decode((string)file_get_contents($path), true);
    return is_array($data) ? $data : null;
}

/** Redact diagnostics at the read boundary; original server records stay intact. */
function opsRedactJob(array $job): array
{
    $secrets = [];
    foreach (getenv() as $key => $value) {
        if ($value !== '' && preg_match('/PASSWORD|SECRET|TOKEN|API_KEY|ACCESS_KEY/i', $key)) {
            $secrets[] = $value;
        }
    }
    usort($secrets, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
    foreach (['summary', 'output'] as $field) {
        if (!isset($job[$field]) || !is_string($job[$field])) continue;
        $text = str_replace($secrets, '[REDACTED]', $job[$field]);
        $text = preg_replace('/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]+/i', '$1 [REDACTED]', $text);
        $text = preg_replace('#(https?://)[^/\s:@]+:[^/\s@]+@#i', '$1[REDACTED]@', $text);
        $text = preg_replace('/(\b(?:[\w-]*(?:password|secret|token|api[_-]?key|access[_-]?key))\b\s*[=:]\s*)(?:"[^"]*"|\'[^\']*\'|[^\s&,;]+)/i', '$1[REDACTED]', $text);
        $job[$field] = $text;
    }
    return $job;
}

/** @return list<array<string,mixed>> newest first */
function opsRecentJobs(int $limit = 15): array
{
    $files = glob(opsDir() . '/status/jobs/*.json') ?: [];
    usort($files, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
    $jobs = [];
    foreach (array_slice($files, 0, $limit) as $file) {
        $job = opsReadJson($file);
        if ($job !== null) {
            unset($job['result']); // File lists can be large; fetched per job when needed
            $jobs[] = opsRedactJob($job);
        }
    }
    return $jobs;
}

/**
 * @return array{state:string}|array<string,mixed> the job, or state "queued"/"unknown"
 */
function opsJob(string $id): array
{
    if (!preg_match('/^\d{8}-\d{6}-[0-9a-f]{6}$/', $id)) {
        return ['id' => $id, 'state' => 'unknown'];
    }
    $job = opsReadJson(opsDir() . "/status/jobs/{$id}.json");
    if ($job !== null) {
        return opsRedactJob($job);
    }
    return ['id' => $id, 'state' => is_file(opsDir() . "/requests/{$id}.json") ? 'queued' : 'unknown'];
}

/** True while a job of this action is waiting or running. */
function opsActionInProgress(string $action): bool
{
    foreach (glob(opsDir() . '/requests/*.json') ?: [] as $file) {
        if ((opsReadJson($file)['action'] ?? '') === $action) {
            return true;
        }
    }
    foreach (opsRecentJobs(OPS_MAX_QUEUED) as $job) {
        if (($job['action'] ?? '') === $action && ($job['state'] ?? '') === 'running') {
            return true;
        }
    }
    return false;
}

/**
 * Queue a job and return its id.
 *
 * @throws InvalidArgumentException with a message for the administrator
 */
function opsSubmit(string $action, array $params, string $requestedBy): string
{
    if (!opsAvailable()) {
        throw new InvalidArgumentException('Server operations are not set up on this server.');
    }
    if (!in_array($action, OPS_JOB_ACTIONS, true)) {
        throw new InvalidArgumentException('Unknown operation.');
    }
    $clean = [];
    if ($action === 'list_files' || $action === 'restore') {
        $assn = (string)($params['assn_id'] ?? '');
        $snapshot = (string)($params['snapshot'] ?? '');
        if (!preg_match(OPS_ASSN_ID_PATTERN, $assn)) {
            throw new InvalidArgumentException('Choose an association.');
        }
        if (!preg_match('/^[0-9a-f]{8,64}$/', $snapshot)) {
            throw new InvalidArgumentException('Choose a backup.');
        }
        $clean = ['assn_id' => $assn, 'snapshot' => $snapshot];
    }
    if ($action === 'restore') {
        $path = trim((string)($params['path'] ?? ''), '/');
        $mode = (string)($params['mode'] ?? '');
        $badSegment = $path !== '' && preg_match('#(^|/)\.{0,2}(/|$)#', $path) === 1; // empty, ".", or ".."
        if (strlen($path) > 500 || $badSegment || str_contains($path, "\0")) {
            throw new InvalidArgumentException('That file path is not valid.');
        }
        if (!in_array($mode, ['alongside', 'replace'], true)) {
            throw new InvalidArgumentException('Choose whether to restore beside the current files or replace them.');
        }
        $clean += ['path' => $path, 'mode' => $mode];
    }
    if ($action !== 'list_files' && opsActionInProgress($action)) {
        throw new InvalidArgumentException('That operation is already waiting or running. Please wait for it to finish.');
    }
    if (count(glob(opsDir() . '/requests/*.json') ?: []) >= OPS_MAX_QUEUED) {
        throw new InvalidArgumentException('Too many operations are waiting. Please try again in a few minutes.');
    }

    $id = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $request = json_encode([
        'action' => $action,
        'params' => (object)$clean, // Always a JSON object, even when empty
        'requested_by' => mb_substr($requestedBy, 0, 200),
        'requested_at' => date('c'),
    ]);
    // Write under a hidden name, then rename, so the service never reads a partial file.
    $temporary = opsDir() . "/requests/.{$id}.tmp";
    if (file_put_contents($temporary, $request) === false || !rename($temporary, opsDir() . "/requests/{$id}.json")) {
        @unlink($temporary);
        throw new InvalidArgumentException('The operation could not be queued.');
    }
    return $id;
}

/**
 * Associations with a folder on this server, for the Restore panel.
 *
 * @return list<array{id:string, name:string}>
 */
function opsAssociations(string $userfilesRoot): array
{
    $associations = [];
    foreach (scandir($userfilesRoot) ?: [] as $entry) {
        $folder = rtrim($userfilesRoot, '/') . '/' . $entry;
        if (!preg_match(OPS_ASSN_ID_PATTERN, $entry) || is_link($folder) || !is_dir($folder)) {
            continue;
        }
        $profile = opsReadJson("{$folder}/Profile_{$entry}.json") ?? [];
        $name = $profile['formal_name']['value'] ?? $profile['assn_name']['value'] ?? '';
        $associations[] = ['id' => $entry, 'name' => is_string($name) ? $name : ''];
    }
    // Named associations alphabetically, then any without a name by ID
    usort($associations, static fn(array $a, array $b): int =>
        [$a['name'] === '', strtolower($a['name'] ?: $a['id'])] <=> [$b['name'] === '', strtolower($b['name'] ?: $b['id'])]);
    return $associations;
}
