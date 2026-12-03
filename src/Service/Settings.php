<?php

declare(strict_types=1);

namespace Sieve\Service;

defined('ABSPATH') || exit;

use Sieve\Model\Facet;
use Sieve\Support\FacetContext;

/**
 * Reads and writes the plugin settings (the configured facet set + layout
 * options), stored in a single wp_options row. Ships a sensible "WooCommerce
 * shop" preset so a fresh install filters out of the box.
 */
final class Settings
{
    public const OPTION = 'sieve_settings';

    /** Sort orders the results renderer understands ('' = default sorting). */
    public const SORT_KEYS = ['', 'popularity', 'rating', 'date', 'price', 'price-desc'];

    private const SORT_BUTTONS_DEFAULT = ['popularity', 'price', 'price-desc'];

    public function __construct(private readonly AppearanceService $appearance)
    {
    }

    /**
     * @return array{facets: array<int, array<string, mixed>>, per_page: int, columns: int, appearance: array{preset: string, colors: array<string, string>}}
     */
    public function all(): array
    {
        $stored = get_option(self::OPTION, []);
        if (! is_array($stored) || empty($stored['facets'])) {
            return $this->defaults();
        }

        return apply_filters('sieve_settings', [
            // Round-trip stored facets through the value object so the builder
            // shows the type the storefront will really render. Without it a
            // facet saved before the type/source pairing was enforced (Price as
            // Checkboxes, say) kept reading back as Checkboxes in the admin while
            // the shop drew a price slider.
            'facets' => is_array($stored['facets']) ? $this->normalizeFacets($stored['facets']) : [],
            'per_page' => isset($stored['per_page']) ? max(1, (int) $stored['per_page']) : 12,
            'columns' => isset($stored['columns']) ? max(1, (int) $stored['columns']) : 3,
            'appearance' => isset($stored['appearance']) && is_array($stored['appearance'])
                ? $this->appearance->normalize($stored['appearance'])
                : $this->appearance->defaults(),
            'layout' => isset($stored['layout']) ? sanitize_key((string) $stored['layout']) : 'sidebar',
            'zero_counts' => self::zeroCounts($stored['zero_counts'] ?? null),
            'sort_style' => self::sortStyle($stored['sort_style'] ?? null),
            'sort_buttons' => self::sortButtons($stored['sort_buttons'] ?? null),
        ]);
    }

    /**
     * @param array<string, mixed> $value
     */
    public function save(array $value): void
    {
        $facets = isset($value['facets']) && is_array($value['facets'])
            ? $this->normalizeFacets($value['facets'])
            : [];

        update_option(self::OPTION, [
            'facets' => $facets,
            'per_page' => isset($value['per_page']) ? max(1, (int) $value['per_page']) : 12,
            'columns' => isset($value['columns']) ? max(1, (int) $value['columns']) : 3,
            'appearance' => $this->appearance->normalize(
                isset($value['appearance']) && is_array($value['appearance']) ? $value['appearance'] : [],
            ),
            // layout was read by all() and the admin screen but never written here,
            // so the Filter layout choice fell back to Sidebar on every save.
            'layout' => isset($value['layout']) ? sanitize_key((string) $value['layout']) : 'sidebar',
            'zero_counts' => self::zeroCounts($value['zero_counts'] ?? null),
            'sort_style' => self::sortStyle($value['sort_style'] ?? null),
            'sort_buttons' => self::sortButtons($value['sort_buttons'] ?? null),
        ]);
    }

    /**
     * Options with no matching products: 'hide' (the default) or 'show' dimmed.
     */
    public static function zeroCounts(mixed $value): string
    {
        return 'show' === $value ? 'show' : 'hide';
    }

    /**
     * Sorting control in the toolbar: 'select' (the default) or 'buttons'.
     */
    public static function sortStyle(mixed $value): string
    {
        return 'buttons' === $value ? 'buttons' : 'select';
    }

    /**
     * Sort orders shown as buttons, in the toolbar's own order. Unknown keys are
     * dropped; an empty choice falls back to popularity and the two price orders.
     *
     * @return array<int, string>
     */
    public static function sortButtons(mixed $value): array
    {
        $chosen = is_array($value) ? array_map('strval', $value) : [];
        $keys = array_values(array_intersect(self::SORT_KEYS, $chosen));

        return [] === $keys ? self::SORT_BUTTONS_DEFAULT : $keys;
    }

    /**
     * @param array<int|string, mixed> $facets
     * @return array<int, array{slug: string, label: string, type: string, source: string, presets: array<int, float>}>
     */
    private function normalizeFacets(array $facets): array
    {
        $normalized = [];
        foreach ($facets as $facet) {
            if (is_array($facet)) {
                $normalized[] = Facet::fromArray($facet)->toArray();
            }
        }

        return $normalized;
    }

    /**
     * Configured facets as value objects.
     *
     * @return array<int, Facet>
     */
    public function facets(): array
    {
        $facets = [];
        foreach ($this->all()['facets'] as $raw) {
            $facets[] = Facet::fromArray($raw);
        }
        return $facets;
    }

    /**
     * Facets visible for the current page / shopper context.
     *
     * @param array<string, mixed> $context See {@see FacetContext}.
     * @return array<int, Facet>
     */
    public function facetsForContext(array $context = []): array
    {
        $facets = $this->facets();
        $context = FacetContext::normalize($context);

        /**
         * Filters the facet list before render and resolution.
         *
         * @param array<int, Facet> $facets  Configured facets.
         * @param array{is_shop: bool, category_id: int, user_roles: array<int, string>} $context Page context.
         */
        $filtered = apply_filters('sieve_facets', $facets, $context);

        return is_array($filtered) ? array_values($filtered) : $facets;
    }

    /**
     * The default "WooCommerce shop" preset.
     *
     * @return array{facets: array<int, array<string, mixed>>, per_page: int, columns: int, appearance: array{preset: string, colors: array<string, string>}}
     */
    public function defaults(): array
    {
        return apply_filters('sieve_settings', [
            'facets' => [
                Facet::fromArray([
                    'slug' => 'product_cat',
                    'label' => __('Category', 'sieve'),
                    'type' => 'checkbox',
                    'source' => 'tax:product_cat',
                ])->toArray(),
                Facet::fromArray([
                    'slug' => 'price',
                    'label' => __('Price', 'sieve'),
                    'type' => 'range_slider',
                    'source' => 'price',
                ])->toArray(),
                Facet::fromArray([
                    'slug' => 'stock',
                    'label' => __('Availability', 'sieve'),
                    'type' => 'checkbox',
                    'source' => 'stock',
                ])->toArray(),
                Facet::fromArray([
                    'slug' => 'on_sale',
                    'label' => __('On sale', 'sieve'),
                    'type' => 'checkbox',
                    'source' => 'on_sale',
                ])->toArray(),
            ],
            'per_page' => 12,
            'columns' => 3,
            'appearance' => $this->appearance->defaults(),
            'layout' => 'sidebar',
            'zero_counts' => 'hide',
            'sort_style' => 'select',
            'sort_buttons' => self::SORT_BUTTONS_DEFAULT,
        ]);
    }
}
