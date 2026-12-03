<?php

declare(strict_types=1);

/**
 * Range thresholds: parsing and the "From" / "To" selects.
 *
 *   php tests/range-presets-test.php
 *
 * No framework on purpose: plain PHP with the few WordPress functions the
 * renderer calls stubbed.
 */

define('ABSPATH', __DIR__);

function __($text, $domain = null) { return $text; }
function _n($single, $plural, $number, $domain = null) { return 1 === $number ? $single : $plural; }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_html__($text, $domain = null) { return esc_html($text); }
function esc_attr__($text, $domain = null) { return esc_attr($text); }
function number_format_i18n($n) { return (string) $n; }
function apply_filters($hook, $value, ...$args) { return $value; }
function wp_unique_id($prefix = '') { static $i = 0; return $prefix . (string) ++$i; }
function sanitize_key($key) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $key)); }
function sanitize_text_field($s) { return trim((string) $s); }
function selected($a, $b, $echo = true) { return (string) $a === (string) $b ? ' selected="selected"' : ''; }

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Sieve\\')) {
        require_once dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, 6)) . '.php';
    }
});

use Sieve\Model\Facet;
use Sieve\Service\FacetRenderer;

$fail = 0;
function check(bool $ok, string $what): void
{
    global $fail;
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n";
    $fail += $ok ? 0 : 1;
}

// Parsing: a string or a list, numbers only, each once, ascending.
check([50.0, 100.0, 200.0] === Facet::presets('200, 50 ;100,50'), 'string thresholds are parsed, deduplicated and sorted');
check([10.5, 20.0] === Facet::presets(['20', '10,5', 'x', -3]), 'list thresholds drop non-numbers and negatives');
check([] === Facet::presets(''), 'empty thresholds mean none');
$stock = Facet::fromArray(['slug' => 'stock', 'label' => 'Stock', 'type' => 'checkbox', 'source' => 'stock', 'presets' => '10, 20']);
check([] === $stock->presets, 'thresholds are ignored on a facet that is not a range');

$renderer = new FacetRenderer();
$plain = Facet::fromArray(['slug' => 'price', 'label' => 'Price', 'type' => 'range_slider', 'source' => 'price']);
$html = $renderer->render($plain, [], [], ['min' => 12.0, 'max' => 400.0]);
check(str_contains($html, 'type="number"') && ! str_contains($html, '<select'), 'without thresholds the number inputs stay');

$price = Facet::fromArray(['slug' => 'price', 'label' => 'Price', 'type' => 'range_slider', 'source' => 'price', 'presets' => '5, 50, 100, 200, 500']);
$html = $renderer->render($price, [], [], ['min' => 12.0, 'max' => 400.0]);
check(2 === substr_count($html, '<select'), 'two selects with thresholds');
check(! str_contains($html, 'type="number"'), 'the number inputs are replaced');
check(str_contains($html, 'class="sieve-range__min sieve-range__select"') && str_contains($html, 'class="sieve-range__max sieve-range__select"'), 'selects keep the classes the script syncs');
check(str_contains($html, '<option value="12" selected>From 12</option><option value="50">From 50</option><option value="100">From 100</option><option value="200">From 200</option></select>'), 'from: the lower bound then the thresholds inside the bounds');
check(str_contains($html, '<option value="400" selected>To 400</option><option value="200">To 200</option><option value="100">To 100</option><option value="50">To 50</option></select>'), 'to: the upper bound then the thresholds, descending');
check(str_contains($html, 'name="sf_price" class="sieve-range__value" value=""'), 'no filter until something is chosen');
check(str_contains($html, 'for="sieve-price-min"') && str_contains($html, 'id="sieve-price-min"'), 'each select has a label');

$html = $renderer->render($price, [], ['37-200'], ['min' => 12.0, 'max' => 400.0]);
check(str_contains($html, '<option value="37" selected>From 37</option>'), 'a value from the URL that is not a threshold stays selectable');
check(str_contains($html, '<option value="200" selected>To 200</option>'), 'the chosen upper threshold is selected');

echo $fail ? "$fail failed\n" : "range-presets-test: ok\n";
exit($fail ? 1 : 0);
