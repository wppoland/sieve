<?php

declare(strict_types=1);

namespace Sieve\Service;

defined('ABSPATH') || exit;

use Sieve\Enum\FacetType;
use Sieve\Model\Facet;

/**
 * Renders a single facet to accessible, zero-CLS HTML. Every widget is a real
 * form control with proper labels and ARIA, so it works without JavaScript and
 * the frontend script only enhances it.
 */
final class FacetRenderer
{
    private const DISABLED = ' disabled aria-disabled="true"';

    /**
     * @param array<string, int> $counts        value => count (already dependent)
     * @param array<int, string> $selected       currently selected values
     * @param array{min: float, max: float}|null $bounds price bounds for sliders
     */
    public function render(Facet $facet, array $counts, array $selected, ?array $bounds = null): string
    {
        /**
         * Filters the HTML body of one facet before the default renderer runs.
         *
         * Return a non-empty string to replace the built-in widget. Return null
         * to fall back to the core presentation for the facet type.
         *
         * @param string|null          $html     Custom body HTML, or null.
         * @param Facet                $facet    Configured facet.
         * @param array<string, int>   $counts   Value => dependent count.
         * @param array<int, string>   $selected Selected values.
         * @param array{min: float, max: float}|null $bounds Price bounds for sliders.
         */
        $custom = apply_filters('sieve_facet_body', null, $facet, $counts, $selected, $bounds);
        if (is_string($custom) && $custom !== '') {
            $body = $custom;
        } else {
            $body = match ($facet->type) {
                FacetType::RangeSlider => $this->renderRange($facet, $selected, $bounds),
                FacetType::Search => $this->renderSearch($facet, $selected),
                FacetType::Dropdown => $this->renderDropdown($facet, $counts, $selected),
                FacetType::Swatch => $this->renderSwatch($facet, $counts, $selected),
                FacetType::Hierarchy => $this->renderHierarchy($facet, $counts, $selected),
                FacetType::Autocomplete => $this->renderAutocomplete($facet, $counts, $selected),
                FacetType::AzIndex => $this->renderAzIndex($facet, $counts, $selected),
                FacetType::StarRating => $this->renderChoices($facet, $counts, $selected),
                default => $this->renderChoices($facet, $counts, $selected),
            };
        }

        if ('' === $body) {
            return '';
        }

        // A collapsible header: a real <button> wrapping the title with an
        // aria-expanded state and a chevron. Rendered open and inert without JS
        // (the frontend script wires the toggle), so it degrades gracefully and
        // never hides options from no-JS or screen-reader-only users. The body is
        // the group of the facet's controls, named by the title; the option lists
        // inside keep plain list semantics (a role on the <ul> would drop them).
        $bodyId = 'sieve-facet-' . $facet->slug . '-' . wp_unique_id();

        return sprintf(
            '<div class="sieve-facet sieve-facet--%1$s" data-sieve-facet="%2$s" data-sieve-source="%3$s">'
                . '<button type="button" class="sieve-facet__toggle" aria-expanded="true" aria-controls="%6$s" data-sieve-facet-toggle>'
                . '<span class="sieve-facet__title" id="%6$s-title">%4$s</span>'
                . '<span class="sieve-facet__chevron" aria-hidden="true"></span>'
                . '</button>'
                . '<div class="sieve-facet__body" id="%6$s" role="group" aria-labelledby="%6$s-title">%5$s</div>'
                . '</div>',
            esc_attr($facet->type->value),
            esc_attr($facet->slug),
            esc_attr($facet->source),
            esc_html($facet->label),
            $body,
            esc_attr($bodyId),
        );
    }

    /**
     * Human-readable label for one facet value (also used by the active chips).
     */
    public function valueLabel(Facet $facet, string $value): string
    {
        $taxonomy = $facet->taxonomy();
        if (null !== $taxonomy) {
            $term = get_term_by('slug', $value, $taxonomy);
            if ($term instanceof \WP_Term) {
                return $term->name;
            }
            return $value;
        }

        if (null !== $facet->metaKey()) {
            /**
             * Filters the label of one value of a meta field facet, shown in its
             * options and in the active chip ("min-max" for a range facet).
             * Return plain text; it is escaped on output.
             *
             * @param string $label Label, the stored value by default.
             * @param Facet  $facet Meta field facet.
             * @param string $value Stored value, or the raw "min-max" of a range.
             */
            return (string) apply_filters('sieve_meta_value_label', $value, $facet, $value);
        }

        return match ($facet->source) {
            'stock' => $this->stockLabel($value),
            'on_sale' => __('On sale', 'sieve'),
            'rating' => sprintf(
                /* translators: %s: number of stars. */
                _n('%s star', '%s stars', (int) $value, 'sieve'),
                number_format_i18n((int) $value)
            ),
            default => $value,
        };
    }

    /**
     * @param array<string, int> $counts
     * @param array<int, string> $selected
     */
    private function renderChoices(Facet $facet, array $counts, array $selected): string
    {
        if (empty($counts)) {
            return '';
        }

        $isRadio = FacetType::Radio === $facet->type;
        $inputType = $isRadio ? 'radio' : 'checkbox';
        $name = UrlService::PREFIX . $facet->slug . ($isRadio ? '' : '[]');

        $items = '';
        foreach ($this->sortValues($facet, $counts) as $value) {
            $checked = in_array($value, $selected, true);
            $empty = $this->isEmptyOption($counts[$value], $checked);
            $items .= sprintf(
                '<li class="sieve-choice%7$s"><label><input type="%1$s" name="%2$s" value="%3$s"%4$s>'
                    . '<span class="sieve-choice__label">%5$s</span>'
                    . '<span class="sieve-choice__count">%6$s</span></label></li>',
                esc_attr($inputType),
                esc_attr($name),
                esc_attr($value),
                ($checked ? ' checked' : '') . ($empty ? self::DISABLED : ''),
                esc_html($this->valueLabel($facet, $value)),
                esc_html(number_format_i18n($counts[$value])),
                $empty ? ' is-empty' : '',
            );
        }

        return '<ul class="sieve-choices">' . $items . '</ul>';
    }

    /**
     * A checkbox list with a search box that filters the visible options as the
     * shopper types. The filtering is purely client-side (no request), so it is
     * instant and works for facets with many values; without JavaScript it
     * degrades to a plain checkbox list.
     *
     * @param array<string, int> $counts
     * @param array<int, string> $selected
     */
    private function renderAutocomplete(Facet $facet, array $counts, array $selected): string
    {
        $choices = $this->renderChoices($facet, $counts, $selected);
        if ('' === $choices) {
            return '';
        }

        $input = sprintf(
            '<input type="search" class="sieve-autocomplete__input" placeholder="%1$s"'
                . ' aria-label="%2$s" autocomplete="off" data-sieve-filter-options>',
            esc_attr__('Filter options', 'sieve'),
            /* translators: %s: facet label. */
            esc_attr(sprintf(__('Filter %s options', 'sieve'), $facet->label)),
        );

        $status = '<span class="screen-reader-text" role="status" aria-live="polite" data-sieve-filter-status></span>';

        return '<div class="sieve-autocomplete" data-sieve-autocomplete>' . $input . $status . $choices . '</div>';
    }

    /**
     * A checkbox list preceded by an A-Z bar that filters the visible options to
     * those whose label starts with the chosen letter. Only letters actually
     * present are shown; filtering is client-side and degrades to a plain list.
     *
     * @param array<string, int> $counts
     * @param array<int, string> $selected
     */
    private function renderAzIndex(Facet $facet, array $counts, array $selected): string
    {
        $choices = $this->renderChoices($facet, $counts, $selected);
        if ('' === $choices) {
            return '';
        }

        $letters = [];
        foreach (array_keys($counts) as $value) {
            // Trim first so the first letter matches the client-side filter
            // (which trims too) and we never emit a phantom whitespace button.
            $label = trim($this->valueLabel($facet, (string) $value));
            if ('' === $label) {
                continue;
            }
            $first = function_exists('mb_strtoupper')
                ? mb_strtoupper(function_exists('mb_substr') ? mb_substr($label, 0, 1) : substr($label, 0, 1))
                : strtoupper(substr($label, 0, 1));
            $letters[$first] = true;
        }
        $keys = array_keys($letters);
        sort($keys);

        $buttons = sprintf(
            '<button type="button" class="sieve-az__letter is-active" aria-pressed="true" data-letter="all">%s</button>',
            esc_html__('All', 'sieve'),
        );
        foreach ($keys as $letter) {
            $buttons .= sprintf(
                '<button type="button" class="sieve-az__letter" aria-pressed="false" data-letter="%1$s">%1$s</button>',
                esc_html((string) $letter),
            );
        }

        $bar = sprintf(
            '<div class="sieve-az__bar" role="group" aria-label="%s" data-sieve-az>%s</div>',
            esc_attr__('Filter options by first letter', 'sieve'),
            $buttons,
        );

        $status = '<span class="screen-reader-text" role="status" aria-live="polite" data-sieve-filter-status></span>';

        return '<div class="sieve-az">' . $bar . $status . $choices . '</div>';
    }

    /**
     * @param array<string, int> $counts
     * @param array<int, string> $selected
     */
    private function renderDropdown(Facet $facet, array $counts, array $selected): string
    {
        if (empty($counts)) {
            return '';
        }

        $current = $selected[0] ?? '';
        $options = sprintf('<option value="">%s</option>', esc_html__('Any', 'sieve'));

        foreach ($this->sortValues($facet, $counts) as $value) {
            $options .= sprintf(
                '<option value="%1$s"%2$s>%3$s (%4$s)</option>',
                esc_attr($value),
                selected($current, $value, false)
                    . ($this->isEmptyOption($counts[$value], $current === (string) $value) ? self::DISABLED : ''),
                esc_html($this->valueLabel($facet, $value)),
                esc_html(number_format_i18n($counts[$value])),
            );
        }

        return sprintf(
            '<select class="sieve-dropdown" name="%1$s">%2$s</select>',
            esc_attr(UrlService::PREFIX . $facet->slug),
            $options,
        );
    }

    /**
     * @param array<int, string> $selected
     * @param array{min: float, max: float}|null $bounds
     */
    private function renderRange(Facet $facet, array $selected, ?array $bounds): string
    {
        // Whole-unit bounds, so step="1" reaches both ends of the slider and the
        // number inputs (a 9.99 minimum would otherwise offer 9.99, 10.99, ...).
        $min = floor($bounds['min'] ?? 0.0);
        $max = ceil($bounds['max'] ?? 0.0);
        $current = $selected[0] ?? '';
        $parts = explode('-', $current, 2);
        $curMin = isset($parts[0]) && '' !== $parts[0] ? (float) $parts[0] : $min;
        $curMax = isset($parts[1]) && '' !== $parts[1] ? (float) $parts[1] : $max;

        // Two native range inputs overlaid on one track: arrow keys, Page Up/Down,
        // Home and End come from the browser. The number inputs and the hidden
        // value stay the source of truth (no-JS form, URL state); the frontend
        // script keeps all four in step. No track when there is nothing to slide.
        $slider = '';
        if ($max > $min) {
            $lo = max(0.0, min(100.0, ($curMin - $min) / ($max - $min) * 100));
            $hi = max(0.0, min(100.0, ($curMax - $min) / ($max - $min) * 100));
            $slider = sprintf(
                '<div class="sieve-range__slider%7$s" style="--sieve-lo:%5$s%%;--sieve-hi:%6$s%%">'
                    . '<input type="range" class="sieve-range__thumb sieve-range__thumb--min" min="%1$s" max="%2$s" step="1" value="%3$s" aria-label="%8$s">'
                    . '<input type="range" class="sieve-range__thumb sieve-range__thumb--max" min="%1$s" max="%2$s" step="1" value="%4$s" aria-label="%9$s">'
                    . '</div>',
                esc_attr((string) $min),
                esc_attr((string) $max),
                esc_attr((string) $curMin),
                esc_attr((string) $curMax),
                esc_attr((string) round($lo, 2)),
                esc_attr((string) round($hi, 2)),
                $lo > 50 ? ' is-min-top' : '',
                esc_attr__('Minimum price', 'sieve'),
                esc_attr__('Maximum price', 'sieve'),
            );
        }

        if ([] !== $facet->presets) {
            return $this->renderRangePresets($facet, $current, $min, $max, $curMin, $curMax, $slider);
        }

        return sprintf(
            '<div class="sieve-range" data-min="%1$s" data-max="%2$s">%10$s'
                . '<div class="sieve-range__inputs">'
                . '<label class="screen-reader-text" for="sieve-%3$s-min">%8$s</label>'
                . '<input type="number" id="sieve-%3$s-min" class="sieve-range__min" placeholder="%8$s" inputmode="decimal" min="%1$s" max="%2$s" step="1" value="%4$s">'
                . '<span class="sieve-range__sep" aria-hidden="true">-</span>'
                . '<label class="screen-reader-text" for="sieve-%3$s-max">%9$s</label>'
                . '<input type="number" id="sieve-%3$s-max" class="sieve-range__max" placeholder="%9$s" inputmode="decimal" min="%1$s" max="%2$s" step="1" value="%5$s">'
                . '</div>'
                . '<input type="hidden" name="%6$s" class="sieve-range__value" value="%7$s">'
                . '</div>',
            esc_attr((string) $min),
            esc_attr((string) $max),
            esc_attr($facet->slug),
            esc_attr((string) $curMin),
            esc_attr((string) $curMax),
            esc_attr(UrlService::PREFIX . $facet->slug),
            esc_attr($current),
            esc_html__('Minimum price', 'sieve'),
            esc_html__('Maximum price', 'sieve'),
            $slider,
        );
    }

    /**
     * The range with the facet's thresholds as two native selects ("From 50",
     * "To 300") instead of the number inputs: one tap on a phone, no typing.
     * They carry the number inputs' classes, so the hidden value, the URL state,
     * the no-JS form and the slider keep working unchanged; a dragged thumb
     * snaps to the nearest threshold (frontend script). Thresholds outside the
     * bounds are left out; a value from the URL that is not a threshold stays
     * selectable, so the current filter is never lost.
     */
    private function renderRangePresets(Facet $facet, string $current, float $min, float $max, float $curMin, float $curMax, string $slider): string
    {
        $inner = array_values(array_filter($facet->presets, static fn (float $v): bool => $v > $min && $v < $max));
        $from = array_values(array_unique(array_merge([$min], $inner, [$curMin]), SORT_NUMERIC));
        $to = array_values(array_unique(array_merge([$max], $inner, [$curMax]), SORT_NUMERIC));
        sort($from, SORT_NUMERIC);
        rsort($to, SORT_NUMERIC);

        $options = function (array $values, float $chosen, string $format) use ($facet): string {
            $html = '';
            foreach ($values as $value) {
                $html .= sprintf(
                    '<option value="%1$s"%2$s>%3$s</option>',
                    esc_attr((string) $value),
                    (float) $value === $chosen ? ' selected' : '',
                    esc_html(sprintf($format, $this->rangeLabel($facet, (float) $value)))
                );
            }
            return $html;
        };

        return sprintf(
            '<div class="sieve-range sieve-range--presets" data-min="%1$s" data-max="%2$s">%9$s'
                . '<div class="sieve-range__inputs">'
                . '<label class="screen-reader-text" for="sieve-%3$s-min">%7$s</label>'
                . '<select id="sieve-%3$s-min" class="sieve-range__min sieve-range__select">%4$s</select>'
                . '<label class="screen-reader-text" for="sieve-%3$s-max">%8$s</label>'
                . '<select id="sieve-%3$s-max" class="sieve-range__max sieve-range__select">%5$s</select>'
                . '</div>'
                . '<input type="hidden" name="%6$s" class="sieve-range__value" value="%10$s">'
                . '</div>',
            esc_attr((string) $min),
            esc_attr((string) $max),
            esc_attr($facet->slug),
            /* translators: %s: amount, e.g. "50 zl". */
            $options($from, $curMin, __('From %s', 'sieve')),
            /* translators: %s: amount, e.g. "300 zl". */
            $options($to, $curMax, __('To %s', 'sieve')),
            esc_attr(UrlService::PREFIX . $facet->slug),
            esc_html__('Minimum price', 'sieve'),
            esc_html__('Maximum price', 'sieve'),
            $slider,
            esc_attr($current),
        );
    }

    /** An amount as the shop shows it, without decimals for whole numbers; a plain number off WooCommerce. */
    private function rangeLabel(Facet $facet, float $value): string
    {
        if ($facet->isPrice() && function_exists('wc_price')) {
            $decimals = floor($value) === $value ? 0 : 2;
            return trim(html_entity_decode(wp_strip_all_tags(wc_price($value, ['decimals' => $decimals])), ENT_QUOTES, 'UTF-8'));
        }

        return number_format_i18n($value, floor($value) === $value ? 0 : 2);
    }

    /**
     * @param array<int, string> $selected
     */
    private function renderSearch(Facet $facet, array $selected): string
    {
        $current = $selected[0] ?? '';
        // Stable per-request id so the listbox can be associated with the input.
        $listId = 'sieve-grid-suggest-' . wp_unique_id();

        // The combobox ARIA is rendered server-side but inert without JS; the
        // frontend script (setupSearchCombobox) takes over. name="sf_q" keeps the
        // no-JS GET-form fallback working on the shop archive.
        return sprintf(
            '<div class="sieve-search__wrap" data-sieve-search>'
                . '<input type="search" class="sieve-search" name="%1$s" value="%2$s" placeholder="%3$s" aria-label="%4$s"'
                . ' autocomplete="off" role="combobox" aria-expanded="false" aria-autocomplete="list"'
                . ' aria-controls="%5$s" aria-haspopup="listbox">'
                . '<div id="%5$s" class="sieve-search__dropdown" role="listbox" aria-label="%6$s" hidden></div>'
                . '<span class="screen-reader-text" role="status" aria-live="polite" data-sieve-search-status></span>'
                . '</div>',
            esc_attr(UrlService::PREFIX . 'q'),
            esc_attr($current),
            esc_attr__('Search products', 'sieve'),
            esc_attr($facet->label),
            esc_attr($listId),
            esc_attr__('Product suggestions', 'sieve'),
        );
    }

    /**
     * Color / image swatches for a taxonomy facet (e.g. an attribute like colour).
     * Each option is a real checkbox visually replaced by a swatch, so it stays
     * keyboard accessible and works without JavaScript.
     *
     * @param array<string, int> $counts
     * @param array<int, string> $selected
     */
    private function renderSwatch(Facet $facet, array $counts, array $selected): string
    {
        if (empty($counts)) {
            return '';
        }

        $taxonomy = $facet->taxonomy();
        $name = UrlService::PREFIX . $facet->slug . '[]';

        $items = '';
        foreach ($this->sortValues($facet, $counts) as $value) {
            $checked = in_array($value, $selected, true);
            $label = $this->valueLabel($facet, $value);
            $empty = $this->isEmptyOption($counts[$value], $checked);

            $items .= sprintf(
                '<li class="sieve-swatch%8$s"><label title="%5$s">'
                    . '<input type="checkbox" class="sieve-swatch__input screen-reader-text" name="%1$s" value="%2$s"%3$s>'
                    . '%4$s'
                    . '<span class="sieve-swatch__label">%6$s</span>'
                    . '<span class="sieve-swatch__count">%7$s</span></label></li>',
                esc_attr($name),
                esc_attr($value),
                ($checked ? ' checked' : '') . ($empty ? self::DISABLED : ''),
                $this->swatchVisual($taxonomy, $value, $label),
                esc_attr($label),
                esc_html($label),
                esc_html(number_format_i18n($counts[$value])),
                $empty ? ' is-empty' : '',
            );
        }

        return '<ul class="sieve-swatches">' . $items . '</ul>';
    }

    private function swatchVisual(?string $taxonomy, string $value, string $label): string
    {
        $image = null !== $taxonomy ? $this->swatchImage($taxonomy, $value) : '';
        if ('' !== $image) {
            return sprintf(
                '<span class="sieve-swatch__visual sieve-swatch__visual--image"><img src="%1$s" alt="%2$s" loading="lazy" width="40" height="40"></span>',
                esc_url($image),
                esc_attr($label),
            );
        }

        $color = null !== $taxonomy ? $this->swatchColor($taxonomy, $value) : '';
        if ('' === $color) {
            $color = $this->guessColor($label);
        }
        if ('' !== $color && ! $this->isSafeCssColor($color)) {
            $color = ''; // esc_attr does not neutralize CSS syntax; drop anything that could break out.
        }
        if ('' !== $color) {
            return sprintf(
                '<span class="sieve-swatch__visual sieve-swatch__visual--color" style="background-color:%1$s"></span>',
                esc_attr($color),
            );
        }

        return sprintf(
            '<span class="sieve-swatch__visual sieve-swatch__visual--text">%1$s</span>',
            esc_html(function_exists('mb_substr') ? mb_substr($label, 0, 2) : substr($label, 0, 2)),
        );
    }

    /**
     * Only a hex color (#rgb..#rrggbbaa) or a plain CSS color keyword may reach
     * the style attribute. rgb()/hsl() and anything with CSS syntax is rejected
     * (falls back to a text swatch), preventing style-attribute breakout from a
     * compromised term-meta value.
     */
    private function isSafeCssColor(string $color): bool
    {
        return 1 === preg_match('/^#[0-9a-f]{3,8}$/i', $color)
            || 1 === preg_match('/^[a-z]+$/i', $color);
    }

    private function swatchColor(string $taxonomy, string $value): string
    {
        $term = get_term_by('slug', $value, $taxonomy);
        if (! $term instanceof \WP_Term) {
            return '';
        }
        $color = get_term_meta($term->term_id, 'sieve_swatch_color', true);
        if (! is_string($color) || '' === trim($color)) {
            $fallback = get_term_meta($term->term_id, 'swatch_color', true);
            if (is_string($fallback) && '' !== trim($fallback)) {
                $color = $fallback;
            }
        }
        return is_string($color) ? trim($color) : '';
    }

    private function swatchImage(string $taxonomy, string $value): string
    {
        $term = get_term_by('slug', $value, $taxonomy);
        if (! $term instanceof \WP_Term) {
            return '';
        }
        $image = get_term_meta($term->term_id, 'sieve_swatch_image', true);
        if (! $image) {
            $fallbackId = absint(get_term_meta($term->term_id, 'swatch_image_id', true));
            if ($fallbackId > 0) {
                $image = $fallbackId;
            }
        }
        if (is_numeric($image)) {
            $url = wp_get_attachment_image_url((int) $image, 'thumbnail');
            return is_string($url) ? $url : '';
        }
        return is_string($image) && '' !== $image ? $image : '';
    }

    /**
     * Best-effort colour from a common colour name, so colour attributes show as
     * swatches without any per-term configuration.
     */
    private function guessColor(string $label): string
    {
        $map = [
            'black' => '#000000', 'czarny' => '#000000',
            'white' => '#ffffff', 'bialy' => '#ffffff', 'biały' => '#ffffff',
            'red' => '#e11d48', 'czerwony' => '#e11d48',
            'green' => '#16a34a', 'zielony' => '#16a34a',
            'blue' => '#2563eb', 'niebieski' => '#2563eb',
            'yellow' => '#facc15', 'zolty' => '#facc15', 'żółty' => '#facc15',
            'orange' => '#f97316', 'pomaranczowy' => '#f97316',
            'purple' => '#9333ea', 'fioletowy' => '#9333ea',
            'pink' => '#ec4899', 'rozowy' => '#ec4899', 'różowy' => '#ec4899',
            'grey' => '#9ca3af', 'gray' => '#9ca3af', 'szary' => '#9ca3af',
            'brown' => '#92400e', 'brazowy' => '#92400e', 'brązowy' => '#92400e',
            'navy' => '#1e3a8a', 'granatowy' => '#1e3a8a',
            'beige' => '#e7d8b1', 'bezowy' => '#e7d8b1', 'beżowy' => '#e7d8b1',
            'gold' => '#d4af37', 'zloty' => '#d4af37', 'złoty' => '#d4af37',
            'silver' => '#c0c0c0', 'srebrny' => '#c0c0c0',
        ];
        $key = function_exists('mb_strtolower') ? mb_strtolower(trim($label)) : strtolower(trim($label));
        return $map[$key] ?? '';
    }

    /**
     * Hierarchical (tree) rendering for a hierarchical taxonomy such as product
     * categories. Shows only branches that lead to available results.
     *
     * @param array<string, int> $counts
     * @param array<int, string> $selected
     */
    private function renderHierarchy(Facet $facet, array $counts, array $selected): string
    {
        $taxonomy = $facet->taxonomy();
        if (null === $taxonomy || empty($counts) || ! is_taxonomy_hierarchical($taxonomy)) {
            return $this->renderChoices($facet, $counts, $selected);
        }

        /** @var array<int, \WP_Term> $present */
        $present = [];
        foreach (array_keys($counts) as $slug) {
            $term = get_term_by('slug', $slug, $taxonomy);
            if (! $term instanceof \WP_Term) {
                continue;
            }
            $present[$term->term_id] = $term;
            foreach (get_ancestors($term->term_id, $taxonomy) as $ancestorId) {
                if (! isset($present[$ancestorId])) {
                    $ancestor = get_term($ancestorId, $taxonomy);
                    if ($ancestor instanceof \WP_Term) {
                        $present[$ancestorId] = $ancestor;
                    }
                }
            }
        }

        if ([] === $present) {
            return '';
        }

        /** @var array<int, array<int, int>> $children */
        $children = [];
        foreach ($present as $term) {
            $children[$term->parent][] = $term->term_id;
        }

        $name = UrlService::PREFIX . $facet->slug . '[]';

        return $this->renderTreeLevel(0, $children, $present, $counts, $selected, $name);
    }

    /**
     * @param array<int, array<int, int>> $children parent term id => child term ids
     * @param array<int, \WP_Term> $present
     * @param array<string, int> $counts
     * @param array<int, string> $selected
     */
    private function renderTreeLevel(int $parentId, array $children, array $present, array $counts, array $selected, string $name): string
    {
        if (empty($children[$parentId])) {
            return '';
        }

        $ids = $children[$parentId];
        usort($ids, static fn (int $a, int $b): int => strcasecmp($present[$a]->name, $present[$b]->name));

        $items = '';
        foreach ($ids as $id) {
            $term = $present[$id];
            $count = $counts[$term->slug] ?? 0;
            $checked = in_array($term->slug, $selected, true);
            // Only a value present in $counts with 0 is "no matches"; an ancestor
            // added for the tree shape has no entry and stays a plain node.
            $empty = isset($counts[$term->slug]) && $this->isEmptyOption($count, $checked);
            $sub = $this->renderTreeLevel($id, $children, $present, $counts, $selected, $name);

            $items .= sprintf(
                '<li class="sieve-tree__item%7$s"><label><input type="checkbox" name="%1$s" value="%2$s"%3$s>'
                    . '<span class="sieve-choice__label">%4$s</span>'
                    . '<span class="sieve-choice__count">%5$s</span></label>%6$s</li>',
                esc_attr($name),
                esc_attr($term->slug),
                ($checked ? ' checked' : '') . ($empty ? self::DISABLED : ''),
                esc_html($term->name),
                $count > 0 || $empty ? esc_html(number_format_i18n($count)) : '',
                $sub,
                $empty ? ' is-empty' : '',
            );
        }

        return '<ul class="sieve-tree">' . $items . '</ul>';
    }

    /**
     * A value with no matching products under the current selection. Only
     * present when the "show dimmed" setting merged it in; a selected one stays
     * enabled so the shopper can still clear it.
     */
    private function isEmptyOption(int $count, bool $selected): bool
    {
        return 0 === $count && ! $selected;
    }

    /**
     * Sort taxonomy values by label, fixed orders for the built-in fields.
     *
     * @param array<string, int> $counts
     * @return array<int, string>
     */
    private function sortValues(Facet $facet, array $counts): array
    {
        // PHP turns a numeric-string key ("42", a size slug or a meta value)
        // into an int, which valueLabel() rejects with a TypeError and which
        // never matches a selected value in a strict in_array().
        $values = array_map('strval', array_keys($counts));

        if ('stock' === $facet->source) {
            $order = ['instock', 'onbackorder', 'outofstock'];
            usort($values, static fn ($a, $b): int => array_search($a, $order, true) <=> array_search($b, $order, true));
            return $values;
        }

        if ('rating' === $facet->source) {
            rsort($values, SORT_NUMERIC);
            return $values;
        }

        // Meta values are mostly numbers: "8, 10, 12", not "10, 12, 8".
        if (null !== $facet->metaKey()) {
            usort($values, 'strnatcasecmp');
            return $values;
        }

        usort($values, fn ($a, $b): int => strcasecmp($this->valueLabel($facet, $a), $this->valueLabel($facet, $b)));
        return $values;
    }

    private function stockLabel(string $value): string
    {
        return match ($value) {
            'instock' => __('In stock', 'sieve'),
            'outofstock' => __('Out of stock', 'sieve'),
            'onbackorder' => __('On backorder', 'sieve'),
            default => $value,
        };
    }
}
