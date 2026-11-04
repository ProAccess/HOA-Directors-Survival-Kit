<?php

/**
 * publication_catalog.php — Catalog identity for published templates.
 *
 * Each catalog row in `publications` is one manifest publication, identified by
 * author + template folder + manifest publication id. The row stores the entry
 * file named by the manifest, so Create Documents never infers file names from
 * folder names. Title, subtitle, description, and type (pub_kind) are copies of
 * the template's own files; pub_id, pub_enable, and pub_pin_order belong to the
 * catalog administrator and survive resubmission.
 */

declare(strict_types=1);

require_once __DIR__ . '/publications_manifest.php';

use HOAKit\Db;

/**
 * Catalog entries must name a plain Markdown file in the template folder, and its
 * YAML file must use the name derived from it. Documents created from the entry
 * keep its file name; their folder and YAML file share its derived stem.
 */
function catalogPublicationNamingError(array $publication): ?string
{
    $entry = (string)($publication['entry_file'] ?? '');
    if (basename($entry) !== $entry || $entry === '' || $entry[0] === '.'
        || strtolower(pathinfo($entry, PATHINFO_EXTENSION)) !== 'md') {
        return "Entry file \"{$entry}\" must be a Markdown file in the template folder.";
    }
    $expectedYaml = derivePublicationYamlFilename($entry);
    $yaml = (string)($publication['yaml_file'] ?? $expectedYaml);
    if ($yaml !== $expectedYaml) {
        return "YAML file \"{$yaml}\" must be named \"{$expectedYaml}\" to match its entry file \"{$entry}\".";
    }
    return null;
}

function isSafeCatalogFolderName(string $folder): bool
{
    return $folder !== '' && basename($folder) === $folder && $folder[0] !== '.';
}

/** @return list<array<string,mixed>> */
function findCatalogPublicationsForTemplate(int $authorId, string $templateFolder): array
{
    return Db::fetchAll(
        'SELECT pub_id, pub_title, pub_publication_key, pub_filename, pub_enable
         FROM publications WHERE pub_author_ID = ? AND pub_template_folder = ? ORDER BY pub_id',
        [$authorId, $templateFolder]
    );
}

/**
 * Manifest publications that belong in the catalog: everything except "internal".
 *
 * @return list<array<string,mixed>>
 * @throws RuntimeException when the template has no catalog publications
 */
function catalogPublicationsInManifest(array $manifest): array
{
    $catalog = array_values(array_filter(
        $manifest['publications'],
        static fn(array $publication): bool => publicationType($publication) !== 'internal'
    ));
    if (empty($catalog)) {
        throw new RuntimeException('This template is marked internal in _publications.json, so it is not '
            . 'submitted to the catalog. To update its files on the server, use: '
            . './deploy-template.sh <TemplateFolder> --source-only');
    }
    return $catalog;
}

/**
 * Administrator settings for one catalog entry: shown to users or not, and its
 * featured position (null = not featured).
 */
function updateCatalogAdminSettings(int $pubId, bool $enabled, ?int $pinOrder): bool
{
    if ($pinOrder !== null && ($pinOrder < 1 || $pinOrder > 999)) {
        throw new InvalidArgumentException('Featured position must be between 1 and 999.');
    }
    if (Db::fetchOne('SELECT pub_id FROM publications WHERE pub_id = ?', [$pubId]) === null) {
        return false;
    }
    Db::execute('UPDATE publications SET pub_enable = ?, pub_pin_order = ? WHERE pub_id = ?', [$enabled ? 1 : 0, $pinOrder, $pubId]);
    return true;
}

/** The confirmation fingerprint prevents deleting a package whose entries changed. */
function catalogDeletionPreview(int $pubId, bool $lock = false): array
{
    $entry = Db::fetchOne('SELECT * FROM publications WHERE pub_id = ?' . ($lock ? ' FOR UPDATE' : ''), [$pubId]);
    if ($entry === null) {
        throw new InvalidArgumentException('This catalog entry no longer exists. Refresh the dashboard.');
    }
    $folder = (string)($entry['pub_template_folder'] ?? '');
    $entries = $folder === '' ? [$entry] : Db::fetchAll(
        'SELECT * FROM publications WHERE pub_author_ID = ? AND pub_template_folder = ? ORDER BY pub_id'
            . ($lock ? ' FOR UPDATE' : ''),
        [(int)$entry['pub_author_ID'], $folder]
    );
    return [
        'entry' => $entry,
        'entries' => $entries,
        'package_allowed' => (int)$entry['pub_author_ID'] > 0 && isSafeCatalogFolderName($folder),
        'confirmation' => hash('sha256', json_encode($entries, JSON_THROW_ON_ERROR)),
    ];
}

/** Unlink symlinks themselves, never their targets. */
function removeCatalogDeletionTree(string $path): void
{
    if (is_link($path) || !is_dir($path)) {
        if (!unlink($path)) {
            throw new RuntimeException('Unable to remove a quarantined template file.');
        }
        return;
    }
    foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $item) {
        removeCatalogDeletionTree($item->getPathname());
    }
    if (!rmdir($path)) {
        throw new RuntimeException('Unable to remove a quarantined template directory.');
    }
}

/**
 * Move package files out of the web tree before committing database changes.
 * History retains its title and other download details, but no dangling pub_id.
 */
function deleteCatalogPublication(int $pubId, string $scope, string $confirmation, string $publicationsRoot): array
{
    if (!in_array($scope, ['entry', 'package'], true)) {
        throw new InvalidArgumentException('Choose catalog entry or entire template package.');
    }
    $quarantine = null;
    $packagePath = null;
    try {
        $ids = Db::transaction(static function () use ($pubId, $scope, $confirmation, $publicationsRoot, &$quarantine, &$packagePath): array {
            $preview = catalogDeletionPreview($pubId, true);
            if (!hash_equals($preview['confirmation'], $confirmation)) {
                throw new InvalidArgumentException('The catalog changed. Reopen Delete and review the affected entries.');
            }
            $entry = $preview['entry'];
            $ids = $scope === 'entry' ? [$pubId] : array_map(static fn(array $row): int => (int)$row['pub_id'], $preview['entries']);
            if ($scope === 'package') {
                if (!$preview['package_allowed']) {
                    throw new InvalidArgumentException('This entry has no safe package identity. Delete the catalog entry only.');
                }
                $root = realpath($publicationsRoot);
                if ($root === false) {
                    throw new RuntimeException('The distributed template root is unavailable.');
                }
                $packagePath = $root . '/authors/' . (int)$entry['pub_author_ID'] . '/templates/' . $entry['pub_template_folder'];
                if (file_exists($packagePath) || is_link($packagePath)) {
                    $resolved = realpath($packagePath);
                    if (is_link($packagePath) || $resolved === false || $resolved !== $packagePath || !is_dir($packagePath)) {
                        throw new RuntimeException('Package path is not a regular directory within the distributed template root.');
                    }
                    $quarantine = sys_get_temp_dir() . '/hoakit-catalog-delete-' . bin2hex(random_bytes(16));
                    if (!mkdir($quarantine, 0700)) {
                        $quarantine = null;
                        throw new RuntimeException('Unable to create private template deletion staging.');
                    }
                    if (!rename($packagePath, $quarantine . '/package')) {
                        throw new RuntimeException('Unable to stage the distributed package for deletion.');
                    }
                }
            }
            foreach ($ids as $id) {
                Db::execute('UPDATE published SET pub_id = NULL WHERE pub_id = ?', [$id]);
                Db::execute('DELETE FROM publications WHERE pub_id = ?', [$id]);
            }
            return $ids;
        });
    } catch (Throwable $e) {
        if ($quarantine !== null) {
            if (is_dir($quarantine . '/package') && !rename($quarantine . '/package', $packagePath)) {
                error_log('Catalog deletion rollback could not restore package from ' . $quarantine);
                throw new RuntimeException('Deletion failed and package restoration requires administrator attention.', 0, $e);
            }
            if (!rmdir($quarantine)) {
                error_log('Unable to remove empty catalog deletion staging: ' . $quarantine);
            }
        }
        throw $e;
    }
    $warning = null;
    if ($quarantine !== null) {
        try {
            removeCatalogDeletionTree($quarantine);
        } catch (Throwable $e) {
            error_log('Catalog deletion cleanup failed at ' . $quarantine . ': ' . $e->getMessage());
            $warning = 'The package is no longer available and its catalog entries were deleted, but private staging cleanup failed. An administrator must inspect the server error log.';
        }
    }
    return ['deleted_ids' => $ids, 'warning' => $warning];
}

/**
 * Create or refresh the catalog row for one manifest publication.
 * Existing rows keep their pub_id and enabled setting; a new row is enabled
 * only when its metadata passed validation.
 *
 * @return array{pub_id:int, publication_key:string, enabled:bool, created:bool}
 */
function upsertCatalogPublication(int $authorId, string $templateFolder, array $publication, array $metadata, bool $enableIfNew): array
{
    $key = (string)$publication['id'];
    $entryFile = (string)$publication['entry_file'];
    $kind = publicationType($publication);
    if ($kind === 'internal') {
        throw new InvalidArgumentException("Publication {$key} is internal and does not belong in the catalog.");
    }
    $existing = Db::fetchOne(
        'SELECT pub_id, pub_enable FROM publications
         WHERE pub_author_ID = ? AND pub_template_folder = ? AND pub_publication_key = ?',
        [$authorId, $templateFolder, $key]
    );

    if ($existing !== null) {
        Db::execute(
            'UPDATE publications SET pub_title = ?, pub_subtitle = ?, pub_description = ?, pub_filename = ?, pub_kind = ? WHERE pub_id = ?',
            [$metadata['title'], $metadata['subtitle'], $metadata['description'], $entryFile, $kind, (int)$existing['pub_id']]
        );
        return [
            'pub_id' => (int)$existing['pub_id'],
            'publication_key' => $key,
            'enabled' => (int)$existing['pub_enable'] === 1,
            'created' => false,
            'kind' => $kind,
        ];
    }

    $pubId = Db::insertGetId(
        'INSERT INTO publications
            (pub_title, pub_subtitle, pub_description, pub_author_ID, pub_filename,
             pub_template_folder, pub_publication_key, pub_kind, pub_enable, pub_rating)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$metadata['title'], $metadata['subtitle'], $metadata['description'], $authorId, $entryFile,
            $templateFolder, $key, $kind, $enableIfNew ? 1 : 0, 5]
    );
    return ['pub_id' => $pubId, 'publication_key' => $key, 'enabled' => $enableIfNew, 'created' => true, 'kind' => $kind];
}

/**
 * Catalog entries with their author, for the Site Administration catalog panel.
 *
 * @return list<array<string,mixed>>
 */
function fetchCatalogEntriesForAdmin(?int $pubId = null): array
{
    $sql = 'SELECT p.pub_id, p.pub_title, p.pub_subtitle, p.pub_author_ID, p.pub_filename,
                   p.pub_template_folder, p.pub_publication_key, p.pub_kind, p.pub_enable, p.pub_pin_order,
                   ui.name_first, ui.name_last, ui.organization,
                   IFNULL(ui.enable_publishing, 0) AS enable_publishing,
                   (SELECT COUNT(*) FROM published d WHERE d.pub_id = p.pub_id) AS uses
            FROM publications p LEFT JOIN user_info ui ON ui.uid = p.pub_author_ID';
    if ($pubId !== null) {
        return Db::fetchAll($sql . ' WHERE p.pub_id = ?', [$pubId]);
    }
    return Db::fetchAll($sql . ' ORDER BY p.pub_kind = \'companion\', p.pub_pin_order IS NULL, p.pub_pin_order, p.pub_title, p.pub_id');
}

/**
 * Whether Create Documents lists an entry, and if not, why. Mirrors the checks in
 * pages/publications.php.
 *
 * @return array{listed:bool, reason:string}
 */
function catalogEntryStatus(array $entry, string $publicationsRoot): array
{
    $folder = (string)($entry['pub_template_folder'] ?? '');
    $file = (string)($entry['pub_filename'] ?? '');
    if ($folder === '' || (string)($entry['pub_publication_key'] ?? '') === '') {
        return ['listed' => false, 'reason' => 'Not listed: resubmit the template to give this entry its catalog identity.'];
    }
    if ((int)$entry['enable_publishing'] !== 1) {
        return ['listed' => false, 'reason' => "Not listed: the author's publishing permission is off."];
    }
    $entryPath = rtrim($publicationsRoot, '/') . '/authors/' . (int)$entry['pub_author_ID'] . '/templates/' . $folder . '/' . $file;
    if (!isSafeCatalogFolderName($folder) || basename($file) !== $file || !is_file($entryPath)) {
        return ['listed' => false, 'reason' => 'Not listed: the catalog files are missing on this server; resubmit the template.'];
    }
    if ((int)$entry['pub_enable'] !== 1) {
        return ['listed' => false, 'reason' => 'Hidden by an administrator.'];
    }
    return ['listed' => true, 'reason' => 'Listed in Create Documents.'];
}
