<?php

/**
 * publication_catalog.php — Catalog identity for published templates.
 *
 * Each catalog row in `publications` is one manifest publication, identified by
 * author + template folder + manifest publication id. The row stores the entry
 * file named by the manifest, so Create Documents never infers file names from
 * folder names. Title, subtitle, and description are copies of the publication
 * YAML; pub_id and pub_enable belong to the catalog and survive resubmission.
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
    $existing = Db::fetchOne(
        'SELECT pub_id, pub_enable FROM publications
         WHERE pub_author_ID = ? AND pub_template_folder = ? AND pub_publication_key = ?',
        [$authorId, $templateFolder, $key]
    );

    if ($existing !== null) {
        Db::execute(
            'UPDATE publications SET pub_title = ?, pub_subtitle = ?, pub_description = ?, pub_filename = ? WHERE pub_id = ?',
            [$metadata['title'], $metadata['subtitle'], $metadata['description'], $entryFile, (int)$existing['pub_id']]
        );
        return [
            'pub_id' => (int)$existing['pub_id'],
            'publication_key' => $key,
            'enabled' => (int)$existing['pub_enable'] === 1,
            'created' => false,
        ];
    }

    $pubId = Db::insertGetId(
        'INSERT INTO publications
            (pub_title, pub_subtitle, pub_description, pub_author_ID, pub_filename,
             pub_template_folder, pub_publication_key, pub_enable, pub_rating)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$metadata['title'], $metadata['subtitle'], $metadata['description'], $authorId, $entryFile,
            $templateFolder, $key, $enableIfNew ? 1 : 0, 5]
    );
    return ['pub_id' => $pubId, 'publication_key' => $key, 'enabled' => $enableIfNew, 'created' => true];
}
