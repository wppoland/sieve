<?php

declare(strict_types=1);

/**
 * Page links: first, last and two around the current page, 0 for a skipped run.
 *
 *   php tests/pagination-window-test.php
 *
 * existing-checked: tests/range-presets-test.php - covers the range facet only; FilterEngine::pageWindow is pure and
 * needs no WordPress stubs.
 */

define('ABSPATH', __DIR__);
require __DIR__ . '/../src/Service/FilterEngine.php';

use Sieve\Service\FilterEngine;

$fails = 0;
$check = static function (string $label, array $got, array $want) use (&$fails): void {
    if ($got !== $want) {
        $fails++;
        echo "FAIL $label: " . json_encode($got) . "\n";
    }
};

$check('17 pages, on 1', FilterEngine::pageWindow(1, 17), [1, 2, 3, 4, 0, 17]);
$check('17 pages, on 9', FilterEngine::pageWindow(9, 17), [1, 0, 8, 9, 10, 0, 17]);
$check('17 pages, on 17', FilterEngine::pageWindow(17, 17), [1, 0, 14, 15, 16, 17]);
$check('17 pages, on 4', FilterEngine::pageWindow(4, 17), [1, 2, 3, 4, 5, 0, 17]);
$check('a one-page gap shows the page', FilterEngine::pageWindow(4, 9), [1, 2, 3, 4, 5, 0, 9]);
$check('5 pages', FilterEngine::pageWindow(1, 5), [1, 2, 3, 4, 5]);
$check('2 pages', FilterEngine::pageWindow(2, 2), [1, 2]);

echo 0 === $fails ? "OK\n" : "$fails failed\n";
exit(0 === $fails ? 0 : 1);
