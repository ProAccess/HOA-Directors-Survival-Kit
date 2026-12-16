<?php
chdir(dirname(__DIR__, 3));   // repo root
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';
$source = json_decode((string)file_get_contents(__DIR__ . '/.scratch_mu_source.json'), true);
$v = screenSourceLink($source, 20);
applySourceLinkVerdict($source, $v, date('c'), 'test/multiurl', 'system');
file_put_contents(__DIR__ . '/.scratch_mu_source.json', json_encode($source));
echo $v['status'] . "\n";
