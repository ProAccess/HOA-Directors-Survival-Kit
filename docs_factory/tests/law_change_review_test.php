<?php

/** Every state comes due for review when new laws take effect, however recently it was checked before that. Offline. */
chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

$passed = 0;
$check = static function (bool $ok, string $claim) use (&$passed): void {
    if (!$ok) throw new RuntimeException("FAILED: {$claim}");
    $passed++;
};
$due = static fn(string $checked): string => computeNextReviewDueDateFromVerification(new DateTimeImmutable($checked));
$check($due('2026-08-29') === '2027-01-01' && $due('2026-10-13T09:00:00-07:00') === '2027-01-01' && $due('2026-12-31 23:59:00') === '2027-01-01',
    'a check before January 1 leaves the review due on it');
$check($due('2027-01-01 08:00:00') === '2028-01-01' && $due('2027-01-20') === '2028-01-01', 'a check on or after January 1 counts for the year');
foreach (glob(systemBase() . '/jurisdictions/us/*/rules.json') as $path) {
    $rules = json_decode((string)file_get_contents($path), true);
    if (($rules['next_review_due'] ?? '') !== '' && ($rules['last_verified'] ?? '') !== '') {
        $check($rules['next_review_due'] <= $due($rules['last_verified']), basename(dirname($path)) . ' is not marked reviewed past the next law-change date');
    }
}

$check(substr(nextLawChangeRecheck((int)strtotime('2026-12-22')), 0, 10) === '2027-01-01' && substr(nextLawChangeRecheck((int)strtotime('2027-01-01')), 0, 10) === '2027-07-01',
    'the next law-change date follows the last check');
$status = static function (string $today): string {
    $rows = array_column(statuteCheckReviewRows(new DateTimeImmutable($today)), null, 'jurisdiction');
    return $rows['us/ca']['status'] . ' ' . $rows['us/ca']['jurisdiction_label'];
};
$checked = HOAKit\GoverningDocumentAdvisoryService::textCheckedOn(HOAKit\GoverningDocumentAdvisoryService::loadStatutes(systemBase() . '/jurisdictions/us/ca/advisory_statutes.json'));
$next = strtotime(nextLawChangeRecheck((int)strtotime($checked)));
$check($status(date('Y-m-d', $next - 90 * 86400)) === 'current California' && $status(date('Y-m-d', $next - 5 * 86400)) === 'due_soon California'
    && $status(date('Y-m-d', $next)) === 'overdue California', 'released statute text is listed as due when a law-change date arrives');
$group = static fn(string $date): array => ['sections' => [['source_checked' => $date]]];
$check(HOAKit\GoverningDocumentAdvisoryService::textCheckedOn(['groups' => [$group('2027-01-20'), $group('2026-12-22')]]) === '2026-12-22',
    'one section left unchecked keeps the whole file due');
echo "{$passed} passed, 0 failed\n";
