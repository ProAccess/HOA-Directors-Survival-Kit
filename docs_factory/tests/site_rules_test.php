<?php

/**
 * Site reading rules (site_rules.php): data a fixed interpreter applies, so a reader that broke can be repaired
 * without code. Offline: answers are given as text; the safety checks run without the network.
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

$tmp = sys_get_temp_dir() . '/site_rules_test_' . getmypid() . '.json';
@unlink($tmp);
siteRulesPath($tmp);

// Alabama's reader, the one that broke on 2026-10-12, written as a rule.
$alabama = [
    'id' => 'al-graphql',
    'jurisdiction' => 'us/al',
    'host' => 'alison.legislature.state.al.us',
    'path_prefix' => '/code-of-alabama',
    'status' => 'active',
    'per_section' => true,
    'fetch' => [
        'method' => 'POST',
        'url' => 'https://alison.legislature.state.al.us/graphql',
        'headers' => ['Content-Type' => 'application/json'],
        'body_json' => [
            'operationName' => 'codeOfAlabamaSection',
            'query' => 'query codeOfAlabamaSection($displayId: String!) { codesOfAlabama(where: { type: { eq: Section }, displayId: { eq: $displayId } }) { data { displayId title content } } }',
            'variables' => ['displayId' => '{section}'],
        ],
        'response' => 'json',
    ],
    'json' => ['content' => 'data.codesOfAlabama.data.0.content', 'title' => 'data.codesOfAlabama.data.0.title'],
];
$check('the Alabama rule is valid', siteRuleValidate($alabama) === [], json_encode(siteRuleValidate($alabama)));
$answer = json_encode(['data' => ['codesOfAlabama' => ['data' => [[
    'displayId' => '35-20-11', 'title' => 'Section 35-20-11 Powers of Board.',
    'content' => '<p>(a) The board of directors may do the following:</p><p>(1) Suspend a member&rsquo;s right to use facilities.</p>',
]]]]]);
$text = siteRuleTextFromAnswer($alabama, (string)$answer, 'Ala. Code § 35-20-11');
$check('a JSON answer gives the title and the text, one paragraph per line', $text === "Section 35-20-11 Powers of Board.\n(a) The board of directors may do the following:\n(1) Suspend a member’s right to use facilities.", $text);
$check('a JSON answer without the path gives nothing', siteRuleTextFromAnswer($alabama, '{"errors":[{"message":"Unknown argument"}]}', 'Ala. Code § 35-20-11') === '');
$check('the body template carries the section raw (JSON-escaped by encoding, not URL-encoded)', siteRuleFillTemplate('{section}', ['section' => '10A-3-2.06'], false) === '10A-3-2.06');
$check('a URL template encodes the section', siteRuleFillTemplate('https://x.gov/s?id={section}', ['section' => '1 2'], true) === 'https://x.gov/s?id=1%202');
$check('a query parameter of the source URL can be used', siteRuleFillTemplate('{query.section}', ['query' => ['section' => '35-20-11']], false) === '35-20-11');

// Michigan's quirk, written as a rule on its pages: drop the Act's own "Sec. 106." line.
$michigan = [
    'id' => 'mi-label', 'host' => 'www.legislature.mi.gov', 'path_prefix' => '/Laws/MCL', 'status' => 'active',
    'fetch' => ['method' => 'GET', 'response' => 'html'],
    'extract' => ['xpath' => "//div[contains(@class,'sectionWrapper')]", 'ignore_lines' => ['^Sec\. \d+\.$']],
];
$check('the Michigan rule is valid', siteRuleValidate($michigan) === [], json_encode(siteRuleValidate($michigan)));
$page = '<html><body><nav>Menu 559.206</nav><div class="sectionWrapper"><h1>559.206 Default by co-owner; relief.</h1><p>Sec. 106.</p><p>A default by a co-owner shall entitle the association of co-owners to the following relief:</p><p>(a) Failure to comply is grounds for relief.</p></div></body></html>';
$text = siteRuleTextFromAnswer($michigan, $page, 'MCL 559.206');
$check('a page rule reads only the selected part and drops ignored lines', str_contains($text, 'shall entitle the association') && !str_contains($text, 'Sec. 106.') && !str_contains($text, 'Menu'), $text);
$check('a selector that matches nothing gives nothing', siteRuleTextFromAnswer(['extract' => ['xpath' => '//article']] + $michigan, $page, 'MCL 559.206') === '');

// Matching.
$check('a rule matches its host and path', siteRuleMatchesUrl($alabama, 'https://alison.legislature.state.al.us/code-of-alabama?section=35-20-11'));
$check('a rule does not match another path', !siteRuleMatchesUrl($alabama, 'https://alison.legislature.state.al.us/files/pdf/x.pdf'));
$check('a rule does not match another host', !siteRuleMatchesUrl($alabama, 'https://example.com/code-of-alabama'));

// Safety: a rule can only fetch from its own site family, on public addresses, with listed headers.
$check('the base domain of a state legislature host', siteRuleBaseDomain('alison.legislature.state.al.us') === 'legislature.state.al.us');
$check('the base domain of a .gov host', siteRuleBaseDomain('statutes.capitol.texas.gov') === 'texas.gov');
$check('a sibling host on the same base is allowed', siteRuleFetchHostAllowed('tcss.legis.texas.gov', 'statutes.capitol.texas.gov', false));
$check('another site is refused', !siteRuleFetchHostAllowed('evil.example.com', 'statutes.capitol.texas.gov', false));
$check('a look-alike suffix is refused', !siteRuleFetchHostAllowed('nottexas.gov', 'statutes.capitol.texas.gov', false));
$check('an IP address is refused', !siteRuleFetchHostAllowed('127.0.0.1', '127.0.0.1', false));
$bad = $alabama;
$bad['fetch']['url'] = 'https://evil.example.com/collect?s={section}';
$check('a rule fetching elsewhere does not validate', (bool)siteRuleValidate($bad));
$bad = $alabama;
$bad['fetch']['headers'] = ['Cookie' => 'session=1'];
$check('a cookie header does not validate', (bool)siteRuleValidate($bad));
$bad = $michigan;
$bad['extract']['ignore_lines'] = ['(unclosed'];
$check('an invalid pattern does not validate', (bool)siteRuleValidate($bad));
$check('a runaway pattern reads as no match instead of hanging', siteRuleSafeMatch('^(a+)+$', str_repeat('a', 5000) . 'b') === 0);
$check('a request to another site is refused at fetch time', siteRuleRequest($alabama, 'https://evil.example.com/', 'GET', [], null)['ok'] === false);

// Only active rules are used; a rule under trial is used in their place.
siteRulesUpdate(static function (array &$rules) use ($alabama) {
    $rules['al-graphql'] = ['status' => 'proposed'] + $alabama;
    return true;
});
$url = 'https://alison.legislature.state.al.us/code-of-alabama?section=35-20-11';
$check('a proposed rule is not used', siteRuleFor($url) === null);
siteRulesUpdate(static function (array &$rules) {
    $rules['al-graphql']['status'] = 'active';
    return true;
});
$check('an active rule is used', (siteRuleFor($url)['id'] ?? '') === 'al-graphql');
$g = siteRulesGeneration();
siteRuleTrial(['status' => 'proposed', 'id' => 'trial'] + $alabama, true);
$check('a rule under trial is used in place of the stored ones', (siteRuleFor($url)['id'] ?? '') === 'trial');
$check('starting a trial changes the generation, so cached text is not reused', siteRulesGeneration() !== $g);
siteRuleTrial(null, true);
$check('ending the trial restores the stored rules', (siteRuleFor($url)['id'] ?? '') === 'al-graphql');
$check('a per-section rule marks its URLs as section-keyed', sourceUrlUsesSpecializedContentFetcher($url, true));

@unlink($tmp);
@unlink($tmp . '.lock');
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
