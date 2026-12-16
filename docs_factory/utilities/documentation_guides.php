<?php
declare(strict_types=1);

function documentationGuides(): array
{
    return [
        'users' => ['label' => 'Users Guide', 'file' => 'Users Guide.pdf', 'access' => 'public',
            'publication_id' => 'users-guide', 'entry_file' => 'Users Guide.md'],
        'authors' => ['label' => 'Authors Guide', 'file' => 'Authors Guide.pdf', 'access' => 'author',
            'publication_id' => 'hoa-directors-survival-kit-authors-guide', 'entry_file' => 'Authors Guide.md'],
        'administrators' => ['label' => 'Administrators Guide', 'file' => 'Administrators Guide.pdf', 'access' => 'admin',
            'publication_id' => 'hoa-directors-survival-kit-administrators-guide', 'entry_file' => 'Administrators Guide.md'],
    ];
}

function isDocumentationGuideCatalogEntry(array $row): bool
{
    if ((int)($row['pub_author_ID'] ?? 0) !== (int)OUR_AUTHOR_ID ||
        ($row['pub_template_folder'] ?? '') !== 'HOA_Directors_Survival_Kit') {
        return false;
    }
    foreach (documentationGuides() as $guide) {
        if (($row['pub_publication_key'] ?? '') === $guide['publication_id'] ||
            ($row['pub_filename'] ?? '') === $guide['entry_file']) {
            return true;
        }
    }
    return false;
}

function documentationGuidePermissions(array $session): array
{
    $permissions = ['public' => true, 'author' => false, 'admin' => false];
    $uid = (int)($session['uid'] ?? 0);
    if (empty($session['login']) || $uid <= 0) {
        return $permissions;
    }

    $account = \HOAKit\Db::fetchOne(
        'SELECT u.user_type, u.is_suspended, ui.enable_author_mode, ui.enable_publishing
         FROM users u LEFT JOIN user_info ui ON ui.uid = u.uid WHERE u.uid = ? LIMIT 1',
        [$uid]
    );
    if ($account && empty($account['is_suspended'])) {
        $permissions['author'] = !empty($account['enable_author_mode']) && !empty($account['enable_publishing']);
        $permissions['admin'] = (int)$account['user_type'] === USER_TYPE_ADMIN;
    }
    return $permissions;
}
