<?php

namespace HOAKit\AI;

use HOAKit\Db;

final class AiUsageAdminAccess
{
    public static function allowed(array $session): bool
    {
        if (empty($session['login']) || (int)($session['uid'] ?? 0) <= 0) return false;
        $row = Db::fetchOne('SELECT user_type, is_suspended FROM users WHERE uid = ? LIMIT 1', [(int)$session['uid']]);
        return $row !== null && empty($row['is_suspended']) && (int)$row['user_type'] === USER_TYPE_ADMIN;
    }
}
