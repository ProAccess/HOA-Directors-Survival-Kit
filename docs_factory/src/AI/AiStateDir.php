<?php

namespace HOAKit\AI;

/**
 * Where the app keeps what it learns and tracks about AI calls: call calibration,
 * batch spend ledgers, and account status.
 *
 * The server sets AI_STATE_DIR (docker-compose.prod.yml) to a folder in its data root
 * that it owns and backs up, so its calibration keeps learning and deploys never
 * overwrite it. Elsewhere (developer machines) the files stay in the legal packages
 * cache, where they are tracked in git.
 */
final class AiStateDir
{
    public static function path(string $name = ''): string
    {
        $dir = rtrim((string)(getenv('AI_STATE_DIR') ?: dirname(__DIR__) . '/../gendocs/legal_packages/cache'), '/');
        return $name === '' ? $dir : $dir . '/' . $name;
    }
}
