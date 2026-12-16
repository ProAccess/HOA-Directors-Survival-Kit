<?php
declare(strict_types=1);

namespace HOAKit {
    final class Db
    {
        public static ?array $account = null;
        public static bool $fail = false;

        public static function fetchOne(string $sql, array $parameters): ?array
        {
            if (self::$fail) throw new \RuntimeException('Database unavailable');
            if ($parameters !== [17]) throw new \RuntimeException('Unexpected account lookup');
            return self::$account;
        }
    }
}

namespace {
    final class DocumentationTestSession implements \SessionHandlerInterface
    {
        private string $data = '';
        public function open(string $path, string $name): bool { return true; }
        public function close(): bool { return true; }
        public function read(string $id): string { return $this->data; }
        public function write(string $id, string $data): bool { $this->data = $data; return true; }
        public function destroy(string $id): bool { $this->data = ''; return true; }
        public function gc(int $maxLifetime): int { return 0; }
    }

    if (($argv[1] ?? '') === '--endpoint') {
        putenv('APP_ENV=production');
        $role = $argv[2];
        session_set_save_handler(new DocumentationTestSession());
        session_id('documentationtest');
        session_start();
        $_SESSION = $role === 'guest' ? [] : ['login' => true, 'uid' => 17];
        session_write_close();
        \HOAKit\Db::$account = [
            'user_type' => $role === 'admin' ? 1 : 0,
            'is_suspended' => $role === 'suspended' ? 1 : 0,
            'enable_author_mode' => in_array($role, ['author', 'suspended'], true) ? 1 : 0,
            'enable_publishing' => in_array($role, ['author', 'suspended'], true) ? 1 : 0,
        ];
        $_GET['guide'] = $argv[3];
        register_shutdown_function(static function (): void {
            fwrite(STDERR, 'HTTP ' . (http_response_code() ?: 200));
        });
        require __DIR__ . '/../../pages/documentation_download.php';
        exit;
    }

    require __DIR__ . '/../utilities/documentation_guides.php';
    define('USER_TYPE_ADMIN', 1);
    define('USER_TYPE_USER', 0);
    define('OUR_AUTHOR_ID', '1');
    $session = ['login' => true, 'uid' => 17];
    $account = ['user_type' => 0, 'is_suspended' => 0, 'enable_author_mode' => 0, 'enable_publishing' => 0];
    $check = static function (bool $result, string $message): void {
        if (!$result) throw new \RuntimeException($message);
        echo "PASS $message\n";
    };

    $check(documentationGuidePermissions([]) === ['public' => true, 'author' => false, 'admin' => false], 'anonymous users see only the Users Guide');
    \HOAKit\Db::$account = $account;
    $check(documentationGuidePermissions($session) === ['public' => true, 'author' => false, 'admin' => false], 'ordinary users see only the Users Guide');
    \HOAKit\Db::$account = array_replace($account, ['enable_author_mode' => 1]);
    $check(!documentationGuidePermissions($session)['author'], 'author registration without publishing approval does not grant author guide access');
    \HOAKit\Db::$account['enable_publishing'] = 1;
    $check(documentationGuidePermissions($session)['author'], 'approved authors can access the Authors Guide in any mode');
    \HOAKit\Db::$account = array_replace($account, ['user_type' => USER_TYPE_ADMIN]);
    $permissions = documentationGuidePermissions($session);
    $check($permissions['admin'] && !$permissions['author'], 'administrator access does not require author status');
    \HOAKit\Db::$account['is_suspended'] = 1;
    $permissions = documentationGuidePermissions($session);
    $check(!$permissions['admin'] && !$permissions['author'], 'suspended accounts cannot access restricted guides');
    \HOAKit\Db::$account = null;
    $check(!documentationGuidePermissions($session)['admin'], 'deleted accounts cannot retain administrator access');
    \HOAKit\Db::$fail = true;
    try {
        documentationGuidePermissions($session);
        throw new \RuntimeException('Database failure was hidden');
    } catch (\RuntimeException $error) {
        $check($error->getMessage() === 'Database unavailable', 'database failure is surfaced');
    }

    $root = dirname(__DIR__, 2);
    $guides = documentationGuides();
    foreach ($guides as $guide) {
        $file = $root . '/docs_factory/Documentation/Downloads/' . $guide['file'];
        $check(is_file($file) && file_get_contents($file, false, null, 0, 5) === '%PDF-', $guide['label'] . ' has a downloadable PDF');
    }
    $check(is_file($root . '/docs_factory/Documentation/Downloads/.htaccess'), 'downloads folder includes direct-access protection');
    $legacy = ['pub_author_ID' => 1, 'pub_template_folder' => 'HOA_Directors_Survival_Kit',
        'pub_publication_key' => 'old-key', 'pub_filename' => 'Authors Guide.md'];
    $check(isDocumentationGuideCatalogEntry($legacy), 'old guide catalog entries are excluded by filename');
    $check(!isDocumentationGuideCatalogEntry(array_replace($legacy, ['pub_author_ID' => 2])), 'another author is not excluded');
    $check(!isDocumentationGuideCatalogEntry(array_replace($legacy, ['pub_filename' => 'Another Publication.md'])), 'unrelated variants are not excluded');

    $_SESSION = ['login' => true, 'user_type' => USER_TYPE_ADMIN];
    $url_path_kit_images = '/images/';
    ob_start();
    require $root . '/pages/nav_header.php';
    $navigation = ob_get_clean();
    $document = new \DOMDocument();
    @$document->loadHTML($navigation);
    $links = (new \DOMXPath($document))->query('//a[contains(@href, "/pages/documentation_download.php?guide=")]');
    $link = $links->item(0);
    $check($links->length === 1 && $link->getAttribute('target') === '_blank'
        && in_array('noopener', explode(' ', $link->getAttribute('rel')), true),
        'visible guide link opens safely in a new tab');
    $check((new \DOMXPath($document))->query(
        '//a[@id="documentation-nav"]/../following-sibling::li[1]/a[@id="contact-nav-link"]'
    )->length === 1, 'Documentation appears immediately before Contact');

    $endpoint = static function (string $role, string $guide): array {
        $process = proc_open([PHP_BINARY, __FILE__, '--endpoint', $role, $guide],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new \RuntimeException('Cannot start endpoint test');
        fclose($pipes[0]);
        $body = stream_get_contents($pipes[1]);
        $status = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) throw new \RuntimeException('Endpoint test failed: ' . $status);
        return [$body, $status];
    };
    foreach ([
        ['guest', 'users', 200],
        ['guest', 'authors', 403],
        ['user', 'administrators', 403],
        ['author', 'authors', 200],
        ['author', 'administrators', 403],
        ['admin', 'administrators', 200],
        ['suspended', 'authors', 403],
        ['guest', '../authors', 404],
    ] as [$role, $guide, $expected]) {
        [$body, $status] = $endpoint($role, $guide);
        $check($status === 'HTTP ' . $expected && ($expected !== 200 || str_starts_with($body, '%PDF-')),
            "$role requesting $guide receives HTTP $expected");
        if ($expected === 200) {
            $downloadFile = $root . '/docs_factory/Documentation/Downloads/' . $guides[$guide]['file'];
            $check(hash('sha256', $body) === hash_file('sha256', $downloadFile),
                "$role receives the $guide PDF from Downloads");
        }
    }
}
