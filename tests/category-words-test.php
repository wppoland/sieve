<?php

declare(strict_types=1);

/**
 * Category suggestions match inflected query words ("deska taras" finds "Deski tarasowe").
 *
 *   php tests/category-words-test.php
 */

define('ABSPATH', __DIR__ . '/');
function remove_accents($text) { return strtr($text, ['ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z']); }
function apply_filters($hook, $value, ...$args) { return $value; }
require __DIR__ . '/../src/Support/Normalizer.php';
require __DIR__ . '/../src/Service/SuggestService.php';

use Sieve\Service\SuggestService;

$cases = [
	['deska taras', 'Deski tarasowe', true],
	['legarów', 'Legary aluminiowe', true],
	['kompozytowa', 'Deski kompozytowe', true],
	['desk', 'Deski tarasowe', true],
	['deska ogrod', 'Deski tarasowe', false],
	['dom', 'Domki', true],
	['pies', 'Piasek', false],
];
$fail = 0;
foreach ($cases as [$term, $name, $want]) {
	$ok = SuggestService::wordsMatch($term, $name) === $want;
	$fail += $ok ? 0 : 1;
	echo ($ok ? 'PASS ' : 'FAIL ') . "$term / $name\n";
}
exit($fail ? 1 : 0);
