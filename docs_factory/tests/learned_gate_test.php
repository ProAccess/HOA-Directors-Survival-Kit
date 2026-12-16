<?php

/**
 * A learned "secondary only" gate is lifted once the state's official site proves readable (2026-10-12). Ten states
 * learned the gate from one failed attempt in late September and nothing revisited it, so every search was confined to
 * one law-firm or publisher site; DC's firm then took its Condominium Act PDFs down while code.dccouncil.gov read fine.
 * A gate a person set is never touched. Also covers DC's official page builder.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok, string $got = '') use (&$pass, &$fail) {
    if ($ok) {
        $pass++;
        echo "  PASS  $label\n";
    } else {
        $fail++;
        echo "  FAIL  $label  -> $got\n";
    }
};

$jKey = 'test/learned-gate-' . getmypid();
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);
$gate = ['authority_preference' => 'secondary_only', 'search_domains' => ['www.lawfirm.example.com'], 'reason' => 'The official site could not be verified for this state.', 'recorded_on' => '2026-09-30', 'learned' => true];
$source = static fn(string $url, string $status = 'ok'): array => ['citation' => 'D.C. Code § 42-1903.08', 'url' => $url, 'link_status' => $status, 'admission_status' => 'admitted'];
$write = static function (array $sources, array $discovery) use ($dir): void {
    file_put_contents($dir . '/rules.json', json_encode(['jurisdiction_label' => 'Gate Test', 'sources' => $sources, 'source_discovery' => $discovery]));
};
$read = static fn(): array => json_decode((string)file_get_contents($dir . '/rules.json'), true);

try {
    // One official source reading is not yet proof.
    $write([$source('https://code.dccouncil.gov/us/dc/council/code/sections/42-1903.08'), $source('https://www.lawfirm.example.com/act.pdf')], $gate);
    $check('one official source does not lift the gate', sourceDiscoveryRevisitLearnedGate($jKey, 'system') === '' && $read()['source_discovery']['authority_preference'] === 'secondary_only');

    // Official sources that do not read are not proof either.
    $write([$source('https://code.dccouncil.gov/a', 'not_found'), $source('https://code.dccouncil.gov/b', 'heading_only')], $gate);
    $check('official sources that fail do not lift the gate', sourceDiscoveryRevisitLearnedGate($jKey, 'system') === '');

    // Two reading: lifted, the publisher kept as a fallback, searches no longer confined to it.
    $write([$source('https://code.dccouncil.gov/a'), $source('https://code.dccouncil.gov/b'), $source('https://www.lawfirm.example.com/act.pdf', 'not_found')], $gate);
    $check('a dry run reports the lift but writes nothing', sourceDiscoveryRevisitLearnedGate($jKey, 'system', true) !== '' && $read()['source_discovery']['authority_preference'] === 'secondary_only');
    $reason = sourceDiscoveryRevisitLearnedGate($jKey, 'system');
    $d = $read()['source_discovery'];
    $check('two official sources reading lift the gate', $reason !== '' && $d['authority_preference'] === 'official_first', json_encode($d));
    $check('searches are no longer confined to the publisher', !isset($d['search_domains']) && jurisdictionSearchDomains($jKey, $read()) === []);
    $check('the publisher is kept as a fallback', ($d['publisher_fallback']['hosts'] ?? []) === ['www.lawfirm.example.com']);
    $check('the lift is recorded with its reason and the old one', ($d['gate_lifted']['on'] ?? '') === date('Y-m-d') && str_contains($d['gate_lifted']['previous_reason'] ?? '', 'could not be verified'));
    $check('a lifted gate is not lifted again', sourceDiscoveryRevisitLearnedGate($jKey, 'system') === '');

    // A gate a person set stays.
    $write([$source('https://code.dccouncil.gov/a'), $source('https://code.dccouncil.gov/b')], ['learned' => false] + $gate);
    $check('a gate a person set is never lifted', sourceDiscoveryRevisitLearnedGate($jKey, 'system') === '' && $read()['source_discovery']['authority_preference'] === 'secondary_only');
} finally {
    array_map('unlink', glob($dir . '/*') ?: []);
    @rmdir($dir);
}

// DC's official page builder.
$check('DC builds the Council\'s section page', sourceOfficialUrlForCitation('us/dc', 'D.C. Code § 42-1903.08(a)(11) (Condominium Act)') === 'https://code.dccouncil.gov/us/dc/council/code/sections/42-1903.08');
$check('DC builds nothing for a citation that is not the D.C. Code', sourceOfficialUrlForCitation('us/dc', 'Md. Code, Real Prop. § 11-109') === '');

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
