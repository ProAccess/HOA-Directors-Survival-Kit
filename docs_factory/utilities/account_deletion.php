<?php
declare(strict_types=1);

require_once __DIR__ . '/association_access.php';

use HOAKit\Db;

function hoaDeleteUserAccount(int $uid): void
{
    hoaRequireAssociationAccessTable();
    $findMemberships = hoaAssociationStore()['byUser'];
    $assnIds = array_column($findMemberships($uid), 'assn_id');

    hoaWithAssociationLocks($assnIds, static function () use ($uid, $assnIds, $findMemberships): void {
        Db::transaction(static function () use ($uid, $assnIds, $findMemberships): void {
            // Membership creation locks the same user row. Never wait for new association locks after locking it.
            if (Db::fetchOne('SELECT uid FROM users WHERE uid = ? FOR UPDATE', [$uid]) === null) {
                throw new InvalidArgumentException('This account no longer exists.');
            }
            $memberships = $findMemberships($uid);
            if (array_diff(array_column($memberships, 'assn_id'), $assnIds) !== []) {
                throw new HoaAssociationAccessDenied('This account joined another association while deletion was starting. Please try again.', 409);
            }
            foreach ($memberships as $membership) {
                $assnId = $membership['assn_id'];
                if ($membership['role'] === 'owner' && !hoaHasOtherAssociationOwner(hoaAssociationMembers($assnId), $uid)) {
                    throw new InvalidArgumentException("This account is the last owner of association $assnId. Make another director an owner first.");
                }
            }

            foreach (['association_members', 'password_resets', 'user_info', 'users'] as $table) {
                Db::execute("DELETE FROM $table WHERE uid = ?", [$uid]);
            }
        });
    });
}
