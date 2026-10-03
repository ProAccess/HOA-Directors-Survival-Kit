<?php

/**
 * A person can add an act a state's list is missing, but only one that can be recognised.
 *
 * The node is built from the range it governs, or from the section prefixes the person gives where the range cannot
 * be worked out (New Jersey cites "46:8B-8", a title and a colon before the chapter). No rule means no act: a missing
 * rule is reported, a wrong one silently admits or rejects sources. Nothing is read or written.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/regime_registry.php';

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

$entry = ['regimes' => [['key' => 'condominium', 'label' => 'Condominium Act', 'match' => ['section_prefixes' => ['8B']]]]];
$build = static fn(array $input, ?array $e = null): array => regimeBuildActNode($input, $e ?? $GLOBALS['entry'], 'person:1', '2026-10-02T12:00:00-07:00');

echo "A: what becomes an act\n";
$r = $build(['label' => 'Planned Real Estate Development Full Disclosure Act', 'citation' => 'Mont. Code Ann. 70-23-101 to 70-23-703']);
$check('a range that can be read gives its own rule', $r['ok'] && $r['node']['match'] === ['section_ranges' => [['min' => '70-23-101', 'max' => '70-23-703']]], json_encode($r));
$check('it is recorded as a person\'s addition, with no passage', ($r['node']['bootstrap_status'] ?? '') === 'person_added' && ($r['node']['evidence'] ?? null) === [] && ($r['node']['added_by'] ?? '') === 'person:1');
$check('it goes with the main acts by default', ($r['bucket'] ?? '') === 'regimes');
$check('an act that applies in addition goes with the overlays', ($build(['label' => 'Nonprofit Corporation Act', 'citation' => 'Mont. Code Ann. 35-2-101 to 35-2-1000', 'overlay' => true])['bucket'] ?? '') === 'overlays');
$check('its key comes from its name, kept short', ($r['node']['key'] ?? '') === 'planned_real_estate_development_full_dis', (string)($r['node']['key'] ?? ''));

echo "\nB: a range that cannot be read needs the prefixes\n";
$nj = $build(['label' => 'Cooperative Recording Act', 'citation' => 'N.J.S.A. 46:8D-1 to 46:8D-18']);
$check('without prefixes it says what to fill in', !$nj['ok'] && str_contains($nj['message'], 'Section numbers start with'), json_encode($nj));
$nj = $build(['label' => 'Cooperative Recording Act', 'citation' => 'N.J.S.A. 46:8D-1 to 46:8D-18', 'prefixes' => '8D-']);
$check('with prefixes it is accepted', $nj['ok'] && $nj['node']['match'] === ['section_prefixes' => ['8D-']], json_encode($nj));
$check('several prefixes are kept', ($build(['label' => 'Some Act', 'citation' => 'X 1 to 2', 'prefixes' => '8D-, 8E-'])['node']['match'] ?? null) === ['section_prefixes' => ['8D-', '8E-']]);
$check('an unusable prefix is refused', !$build(['label' => 'Some Act', 'citation' => 'X 1 to 2', 'prefixes' => 'bad prefix!'])['ok']);

echo "\nC: what is refused\n";
$check('a name that is too short', !$build(['label' => 'A', 'citation' => 'Mont. Code Ann. 70-23-101 to 70-23-703'])['ok']);
$check('no citation range', !$build(['label' => 'Some Act', 'citation' => ''])['ok']);
$dup = $build(['label' => 'condominium act', 'citation' => 'Mont. Code Ann. 70-23-101 to 70-23-703']);
$check('an act already recorded under that name, in any letter case', !$dup['ok'] && str_contains($dup['message'], 'already recorded'), json_encode($dup));
$same = $build(['label' => 'Another Name', 'citation' => 'N.J.S.A. 46:8B-1 to 46:8B-38', 'prefixes' => '8B']);
$check('a range that would match the same citations as an existing act', !$same['ok'] && str_contains($same['message'], 'Condominium Act'), json_encode($same));

echo "\nD: a key is never reused\n";
$twice = ['regimes' => [['key' => 'condo_act', 'label' => 'Condo Act', 'match' => ['section_prefixes' => ['1-']]]]];
$k = $build(['label' => 'Condo-Act', 'citation' => 'X 2-1 to 2-9', 'prefixes' => '2-'], $twice);
$check('a name that makes an existing key gets a new one', $k['ok'] && $k['node']['key'] === 'condo_act_2', json_encode($k));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
