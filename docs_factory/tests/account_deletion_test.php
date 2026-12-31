<?php
declare(strict_types=1);

use HOAKit\Db;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$case = $argv[1] ?? '';
if ($case !== '') {
    require_once __DIR__ . '/../../hoa_kit_db.php';
    require_once __DIR__ . '/../utilities/association_access.php';

    foreach ([
        'users' => 'uid INT PRIMARY KEY, user_type INT, login_email VARCHAR(100)',
        'user_info' => 'uid INT PRIMARY KEY, name_first VARCHAR(50), name_last VARCHAR(50)',
        'password_resets' => $case === 'cleanup-failed' ? 'account_id INT PRIMARY KEY' : 'uid INT PRIMARY KEY',
        'association_members' => 'assn_id VARCHAR(128), uid INT, role VARCHAR(16), added_by INT NULL, added_at BIGINT,
            PRIMARY KEY (assn_id, uid), KEY member_uid (uid)',
    ] as $table => $definition) {
        Db::execute("CREATE TEMPORARY TABLE $table ($definition) ENGINE=InnoDB");
    }

    $target = 12;
    $replacement = $case === 'missing-owner' ? 99 : 13;
    Db::execute('INSERT INTO users (uid, user_type) VALUES (1, 1), (12, 0), (13, 0)');
    Db::execute("INSERT INTO user_info VALUES (12, 'Target', 'Fixture'), (13, 'Other', 'Fixture')");
    Db::execute('INSERT INTO password_resets VALUES (12), (13)');
    Db::execute("INSERT INTO association_members VALUES
        ('MOCKBOARD-A', 12, 'director', NULL, 1), ('MOCKBOARD-A', 13, 'owner', NULL, 1),
        ('MOCKBOARD-B', 12, 'owner', NULL, 1), ('MOCKBOARD-B', ?, 'owner', NULL, 1)", [$replacement]);

    // Apply the competing change before taking the first lock, after the deletion request's initial lookup.
    $store = hoaAssociationStore();
    $lock = $store['lock'];
    $store['ready'] = static fn(): bool => true;
    $changed = false;
    $store['lock'] = static function (string $assnId, callable $action) use ($case, $lock, &$changed): mixed {
        if (!$changed) {
            $changed = true;
            if ($case === 'owner-left') {
                Db::execute("DELETE FROM association_members WHERE assn_id = 'MOCKBOARD-B' AND uid = 13");
            } elseif ($case === 'new-membership') {
                Db::execute("INSERT INTO association_members VALUES ('MOCKBOARD-C', 12, 'owner', NULL, 1)");
            }
        }
        return $lock($assnId, $action);
    };
    hoaUseAssociationStore($store);

    $_SESSION = ['login' => true, 'uid' => 1];
    session_write_close();
    $_POST = ['action' => 'delete_user', 'uid' => $target];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    ob_start();
    register_shutdown_function(static function () use ($case, $target): void {
        $response = json_decode(ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
        $addRejected = false;
        if ($case === 'success') {
            try {
                hoaAddAssociationMember('MOCKBOARD-C', $target, 'director');
            } catch (HoaAssociationAccessDenied $denied) {
                $addRejected = true;
            }
        }
        $state = [];
        foreach (['users', 'user_info', 'password_resets', 'association_members'] as $table) {
            $uidColumn = $table === 'password_resets' && $case === 'cleanup-failed' ? 'account_id' : 'uid';
            $state[$table] = (int)Db::fetchOne("SELECT COUNT(*) AS count FROM $table WHERE $uidColumn = ?", [$target])['count'];
        }
        $state['other_members'] = (int)Db::fetchOne('SELECT COUNT(*) AS count FROM association_members WHERE uid = 13')['count'];
        $state['deleted_user_rejected'] = $addRejected;
        if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
        echo json_encode(['response' => $response, 'state' => $state], JSON_THROW_ON_ERROR);
    });
    require __DIR__ . '/../utilities/admin_user_actions.php';
    exit;
}

$failures = 0;
foreach ([
    'missing-owner' => [false, 'MOCKBOARD-B', 2, 1],
    'owner-left' => [false, 'MOCKBOARD-B', 2, 1],
    'new-membership' => [false, 'Please try again', 3, 2],
    'cleanup-failed' => [false, 'Unable to delete', 2, 2],
    'success' => [true, 'permanently deleted', 0, 2],
] as $case => [$success, $message, $memberCount, $otherCount]) {
    $child = proc_open([PHP_BINARY, __FILE__, $case], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($child)) throw new RuntimeException('Cannot start the account deletion fixture.');
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($child);
    $result = json_decode($output, true);
    $ok = $status === 0 && ($result['response']['success'] ?? null) === $success
        && str_contains($result['response']['message'] ?? '', $message)
        && $result['state'] === [
            'users' => (int)!$success, 'user_info' => (int)!$success, 'password_resets' => (int)!$success,
            'association_members' => $memberCount, 'other_members' => $otherCount, 'deleted_user_rejected' => $success,
        ];
    echo ($ok ? 'PASS ' : 'FAIL ') . $case . PHP_EOL;
    if (!$ok) {
        fwrite(STDERR, $output . PHP_EOL . $errors);
        $failures++;
    }
}
exit($failures === 0 ? 0 : 1);
