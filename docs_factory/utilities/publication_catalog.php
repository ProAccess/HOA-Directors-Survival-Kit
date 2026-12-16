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
 * YAML file is identified by the manifest, with a derived name only if omitted.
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
    if (!isSafeCatalogFolderName($yaml) || !str_ends_with($yaml, '_YAML.yaml')) {
        return "YAML file \"{$yaml}\" must be a file in the template folder ending with _YAML.yaml.";
    }
    return null;
}

function isSafeCatalogFolderName(string $folder): bool
{
    return $folder !== '' && basename($folder) === $folder && $folder[0] !== '.'
        && !preg_match('/[\\\\\x00-\x1f\x7f]/', $folder);
}

/** @return list<array<string,mixed>> */
function findCatalogPublicationsForTemplate(int $authorId, string $templateFolder): array
{
    return Db::fetchAll(
        'SELECT pub_id, pub_title, pub_publication_key, pub_filename, pub_enable, pub_author_withdrawn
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
    require_once __DIR__ . '/publication_retirement.php';
    if ($pinOrder !== null && ($pinOrder < 1 || $pinOrder > 999)) {
        throw new InvalidArgumentException('Featured position must be between 1 and 999.');
    }
    $entry = Db::fetchOne('SELECT * FROM publications WHERE pub_id = ?', [$pubId]);
    if ($entry === null) {
        return false;
    }
    assertCatalogTemplateWritable((int)$entry['pub_author_ID'], (string)$entry['pub_template_folder']);
    Db::execute('UPDATE publications SET pub_enable = ?, pub_pin_order = ? WHERE pub_id = ?', [$enabled ? 1 : 0, $pinOrder, $pubId]);
    return true;
}

function updateCatalogAdminToggle(int $pubId, string $setting, bool $value, bool $expected): bool
{
    require_once __DIR__ . '/publication_retirement.php';
    if (!in_array($setting, ['shown', 'featured'], true) || $value === $expected) {
        throw new InvalidArgumentException('Invalid catalog setting.');
    }
    $entry = Db::fetchOne('SELECT pub_author_ID, pub_template_folder FROM publications WHERE pub_id = ?', [$pubId]);
    if ($entry === null) {
        throw new InvalidArgumentException('This catalog entry no longer exists. Reload the dashboard.');
    }
    assertCatalogTemplateWritable((int)$entry['pub_author_ID'], (string)$entry['pub_template_folder']);
    if ($setting === 'shown') {
        $updated = Db::execute('UPDATE publications SET pub_enable = ? WHERE pub_id = ? AND pub_enable = ?',
            [$value ? 1 : 0, $pubId, $expected ? 1 : 0]);
    } else {
        $updated = $expected
            ? Db::execute('UPDATE publications SET pub_pin_order = NULL WHERE pub_id = ? AND pub_pin_order IS NOT NULL', [$pubId])
            : Db::execute('UPDATE publications SET pub_pin_order = 1 WHERE pub_id = ? AND pub_pin_order IS NULL', [$pubId]);
    }
    if ($updated !== 1) {
        throw new InvalidArgumentException('This setting changed elsewhere. Reload the dashboard and try again.');
    }
    return true;
}

function catalogOrderVersion(array $rows): string
{
    $snapshot = [];
    foreach ($rows as $row) {
        $snapshot[(int)$row['pub_id']] = $row['pub_display_order'] === null ? null : (int)$row['pub_display_order'];
    }
    ksort($snapshot);
    return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
}

function reorderCatalogSection(string $kind, array $ids, string $version): string
{
    if (!in_array($kind, ['publication', 'companion'], true) || !$ids
        || count($ids) !== count(array_unique($ids))
        || array_filter($ids, static fn($id): bool => !is_int($id) || $id <= 0)) {
        throw new InvalidArgumentException('Invalid catalog ordering.');
    }
    return Db::transaction(static function () use ($kind, $ids, $version): string {
        $rows = Db::fetchAll('SELECT pub_id, pub_display_order FROM publications WHERE pub_kind = ? ORDER BY pub_id FOR UPDATE', [$kind]);
        $currentIds = array_map(static fn(array $row): int => (int)$row['pub_id'], $rows);
        $requestedIds = $ids;
        sort($requestedIds);
        if ($currentIds !== $requestedIds || !hash_equals(catalogOrderVersion($rows), $version)) {
            throw new InvalidArgumentException('The catalog order changed. Reload the dashboard and try again.');
        }
        foreach ($ids as $index => $id) {
            Db::execute('UPDATE publications SET pub_display_order = ? WHERE pub_id = ?', [$index + 1, $id]);
        }
        return catalogOrderVersion(array_map(static fn(int $id, int $index): array =>
            ['pub_id' => $id, 'pub_display_order' => $index + 1], $ids, array_keys($ids)));
    });
}

/** The confirmation fingerprint prevents retiring a package whose entries changed. */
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
        'package_allowed' => (int)$entry['pub_author_ID'] > 0 && isSafeCatalogFolderName($folder) && !str_contains($folder, '\\'),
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
 * Create or refresh the catalog row for one manifest publication.
 * Existing rows keep their pub_id and enabled setting; a new row is enabled
 * only when its metadata passed validation.
 *
 * @return array{pub_id:int, publication_key:string, enabled:bool, author_withdrawn:bool, created:bool}
 */
function upsertCatalogPublication(int $authorId, string $templateFolder, array $publication, array $metadata, bool $enableIfNew): array
{
    require_once __DIR__ . '/publication_retirement.php';
    assertCatalogTemplateWritable($authorId, $templateFolder);
    $key = (string)$publication['id'];
    $entryFile = (string)$publication['entry_file'];
    $kind = publicationType($publication);
    if ($kind === 'internal') {
        throw new InvalidArgumentException("Publication {$key} is internal and does not belong in the catalog.");
    }
    $existing = Db::fetchOne(
        'SELECT pub_id, pub_enable, pub_author_withdrawn FROM publications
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
            'enabled' => (int)$existing['pub_enable'] === 1 && (int)$existing['pub_author_withdrawn'] === 0,
            'author_withdrawn' => (bool)$existing['pub_author_withdrawn'],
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
    return ['pub_id' => $pubId, 'publication_key' => $key, 'enabled' => $enableIfNew, 'author_withdrawn' => false, 'created' => true, 'kind' => $kind];
}

/**
 * Catalog entries with their author, for the Site Administration catalog panel.
 *
 * @return list<array<string,mixed>>
 */
function fetchCatalogEntriesForAdmin(?int $pubId = null): array
{
    $sql = 'SELECT p.pub_id, p.pub_title, p.pub_subtitle, p.pub_author_ID, p.pub_filename,
                   p.pub_template_folder, p.pub_publication_key, p.pub_kind, p.pub_enable, p.pub_pin_order, p.pub_display_order, p.pub_author_withdrawn,
                   ui.name_first, ui.name_last, ui.organization,
                   IFNULL(ui.enable_publishing, 0) AS enable_publishing,
                   (SELECT COUNT(*) FROM published d WHERE d.pub_id = p.pub_id) AS uses
            FROM publications p LEFT JOIN user_info ui ON ui.uid = p.pub_author_ID';
    if ($pubId !== null) {
        return Db::fetchAll($sql . ' WHERE p.pub_id = ?', [$pubId]);
    }
    return Db::fetchAll($sql . ' ORDER BY p.pub_kind = \'companion\', p.pub_display_order IS NULL, p.pub_display_order, p.pub_title, p.pub_id');
}

/** @return list<array<string,mixed>> */
function catalogDashboardEntries(string $publicationsRoot): array
{
    $entries = fetchCatalogEntriesForAdmin();
    foreach ($entries as &$entry) {
        $entry['status'] = catalogEntryStatus($entry, $publicationsRoot);
        $entry['admin_presentation'] = catalogAdminPublicationPresentation($entry, $publicationsRoot);
    }
    unset($entry);
    return $entries;
}

function catalogDashboardRevision(array $entries): string
{
    return hash('sha256', json_encode($entries, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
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
        return ['listed' => false, 'reason' => 'Hidden by an administrator.' . (!empty($entry['pub_author_withdrawn']) ? ' Also temporarily withdrawn by the author.' : '')];
    }
    if (!empty($entry['pub_author_withdrawn'])) {
        return ['listed' => false, 'reason' => 'Temporarily withdrawn by the author. Restore to catalog explicitly to list it again.'];
    }
    return ['listed' => true, 'reason' => 'Listed in Create Documents.'];
}

function catalogDisplayTitle(string $kind, string $title, string $specialLabel): string
{
    return $kind === 'companion' && trim($specialLabel) !== '' ? trim($specialLabel) : $title;
}

/** @return array{name:string, subtitle:string} */
function catalogAdminPublicationPresentation(array $entry, string $publicationsRoot): array
{
    $folder = (string)($entry['pub_template_folder'] ?? '');
    $file = (string)($entry['pub_filename'] ?? '');
    $key = (string)($entry['pub_publication_key'] ?? '');
    $filename = pathinfo(basename($file), PATHINFO_FILENAME);
    $name = str_replace(['_', '-'], ' ', $filename !== '' ? $filename : $folder);
    $subtitle = (string)($entry['pub_subtitle'] ?? '');
    if (isSafeCatalogFolderName($folder)) {
        $templatePath = rtrim($publicationsRoot, '/') . '/authors/' . (int)$entry['pub_author_ID']
            . '/templates/' . $folder;
        $manifest = loadPublicationsManifest($templatePath);
        if ($manifest === null && is_file($templatePath . '/_publications.json')) {
            error_log('Cannot read publication labels from manifest: ' . $templatePath . '/_publications.json');
        }
        foreach (($manifest['publications'] ?? []) as $publication) {
            if (!is_array($publication)) continue;
            $matches = $key !== ''
                ? ($publication['id'] ?? '') === $key
                : ($publication['entry_file'] ?? '') === $file;
            if ($matches) {
                $label = is_string($publication['label'] ?? null) ? trim($publication['label']) : '';
                $specialLabel = $key !== '' && ($publication['entry_file'] ?? '') === $file
                    && is_string($publication['special_label'] ?? null) ? $publication['special_label'] : '';
                $displayName = catalogDisplayTitle((string)($entry['pub_kind'] ?? 'publication'), $label, $specialLabel);
                if ($displayName !== '') {
                    $name = $displayName;
                }
                if (($entry['pub_kind'] ?? '') === 'companion' && $key !== ''
                    && ($publication['entry_file'] ?? '') === $file
                    && is_string($publication['special_description'] ?? null)
                    && trim($publication['special_description']) !== '') {
                    $subtitle = trim($publication['special_description']);
                }
                break;
            }
        }
    }
    return ['name' => $name, 'subtitle' => str_contains($subtitle, '{') ? '' : $subtitle];
}

function catalogAdminPublicationName(array $entry, string $publicationsRoot): string
{
    return catalogAdminPublicationPresentation($entry, $publicationsRoot)['name'];
}
