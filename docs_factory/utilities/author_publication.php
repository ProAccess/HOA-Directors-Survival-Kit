<?php
declare(strict_types=1);

use HOAKit\Db;

require_once __DIR__ . '/publication_retirement.php';
require_once __DIR__ . '/request_context.php';

/** Never accept the author identity or publishing permission from the browser. */
function requireAuthorCatalogSession(array $session): int
{
    $uid = (int)($session['uid'] ?? 0);
    if (empty($session['login']) || !hoaIsAuthorMode() || $uid <= 0) {
        throw new RuntimeException('Sign in and enable author mode to manage your catalog entries.');
    }
    $user = Db::fetchOne(
        'SELECT u.is_suspended, ui.enable_author_mode, ui.enable_publishing FROM users u JOIN user_info ui ON ui.uid = u.uid WHERE u.uid = ?',
        [$uid]
    );
    if (!$user || !empty($user['is_suspended']) || (int)$user['enable_author_mode'] !== 1 || (int)$user['enable_publishing'] !== 1) {
        throw new RuntimeException('Your current account does not have catalog publishing permission.');
    }
    return $uid;
}

function authorCatalogPreview(int $author, int $pubId, string $folder): array
{
    if ($author <= 0 || !isSafeCatalogFolderName($folder)) {
        throw new InvalidArgumentException('Invalid template identity.');
    }
    catalogAuthorLock($author);
    $entry = Db::fetchOne('SELECT * FROM publications WHERE pub_id = ? AND pub_author_ID = ? AND pub_template_folder = ?', [$pubId, $author, $folder]);
    if (!$entry) {
        throw new InvalidArgumentException('This catalog entry no longer exists or is not yours. Return to Publish and refresh.');
    }
    $preview = catalogDeletionPreview($pubId);
    if (!$preview['package_allowed']) {
        throw new InvalidArgumentException('This entry has no safe package identity. Contact an administrator.');
    }
    return $preview;
}

/** Only immediate distributed-package removal is exposed; never scheduled source deletion. */
function changeAuthorCatalogEntry(int $author, int $pubId, string $folder, string $action, string $confirmation, string $authorRoot, string $publicationsRoot): void
{
    if (!in_array($action, ['withdraw', 'restore', 'remove'], true)) {
        throw new InvalidArgumentException('Unknown author catalog action.');
    }
    $preview = authorCatalogPreview($author, $pubId, $folder);
    assertCatalogTemplateWritable($author, $folder);
    if (!hash_equals($preview['confirmation'], $confirmation)) {
        throw new InvalidArgumentException('The package changed. Reopen Unpublish and review its affected entries before confirming.');
    }
    if ($action === 'remove') {
        $id = beginCatalogRetirement($pubId, 'unpublish', $confirmation, $author);
        try {
            cleanupCatalogRetirement($id, $authorRoot, $publicationsRoot, '');
        } catch (Throwable $e) {
            throw new RuntimeException("Package removal did not finish (retirement #{$id}). It remains frozen and hidden. Ask an administrator to retry immediate unpublishing; do not schedule source deletion.", 0, $e);
        }
        return;
    }
    Db::execute(
        'UPDATE publications SET pub_author_withdrawn = ? WHERE pub_id = ? AND pub_author_ID = ? AND pub_template_folder = ?',
        [$action === 'withdraw' ? 1 : 0, $pubId, $author, $folder]
    );
}
