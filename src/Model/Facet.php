<?php

declare(strict_types=1);

namespace Sieve\Model;

defined('ABSPATH') || exit;

use Sieve\Enum\FacetType;

/**
 * Immutable value object describing one configured facet.
 *
 * A facet has a URL-facing slug (also the query var suffix), a display label, a
 * presentation type (FacetType), and a data source string that tells the indexer
 * and resolver where its values come from. Source formats:
 *   - "tax:{taxonomy}"  product_cat, product_tag, product_brand, pa_* attribute taxonomies
 *   - "price"           numeric price range
 *   - "stock"           stock status (instock / outofstock / onbackorder)
 *   - "on_sale"         products currently on sale
 *   - "rating"          rounded average rating
 *   - "search"          free-text product search (handled by the query, not the index)
 *   - "meta:{key}"      a product meta field. FREE only knows the format; the rows
 *                       come from an add-on through the sieve_index_rows filter.
 */
final class Facet
{
    public const META_PREFIX = 'meta:';

    public function __construct(
        public readonly string $slug,
        public readonly string $label,
        public readonly FacetType $type,
        public readonly string $source,
        /** @var array<int, float> Thresholds a range facet offers as "from" / "to" choices; empty = number inputs. */
        public readonly array $presets = [],
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $slug = isset($data['slug']) ? sanitize_key((string) $data['slug']) : '';
        $label = isset($data['label']) ? sanitize_text_field((string) $data['label']) : $slug;
        $source = isset($data['source']) ? self::sanitizeSource((string) $data['source']) : '';
        $type = FacetType::tryFrom(isset($data['type']) ? (string) $data['type'] : '') ?? FacetType::Checkbox;

        $type = self::typeForSource($type, $source);

        return new self($slug, $label, $type, $source, FacetType::RangeSlider === $type ? self::presets($data['presets'] ?? []) : []);
    }

    /**
     * Range thresholds from a list or a comma separated string ("50, 100, 200"):
     * non-negative numbers, each once, ascending. Anything else is dropped.
     *
     * @return array<int, float>
     */
    public static function presets(mixed $value): array
    {
        $items = is_array($value) ? $value : preg_split('/[\s,;]+/', (string) $value);
        $numbers = [];
        foreach (is_array($items) ? $items : [] as $item) {
            $item = str_replace(',', '.', trim((string) $item));
            if (is_numeric($item) && (float) $item >= 0) {
                $numbers[] = (float) $item;
            }
        }
        $numbers = array_values(array_unique($numbers, SORT_NUMERIC));
        sort($numbers, SORT_NUMERIC);

        return array_slice($numbers, 0, 20);
    }

    /**
     * Pins the presentation type to one the source can actually render.
     *
     * The builder used to offer all nine types for every source, but the render
     * pipeline dispatches on the source: a price facet is always handed an empty
     * option list (prices live in the numeric column), and so is a search facet.
     * A merchant who set Price to Checkboxes saved happily and the shopper saw no
     * price facet at all, because every option widget bails out on empty counts.
     * The other way round, a range slider on a taxonomy or on rating came out
     * min 0 max 0 and whatever the shopper picked was matched as a literal value,
     * so the grid went empty. The builder no longer offers those pairings, and
     * anything already stored is pinned here so live installs heal on read.
     */
    private static function typeForSource(FacetType $type, string $source): FacetType
    {
        // A meta field can hold numbers (a slider) or labels (options), so the
        // stored type stands, except the search box, which the index cannot back.
        if (str_starts_with($source, self::META_PREFIX)) {
            return FacetType::Search === $type ? FacetType::Checkbox : $type;
        }

        if ('price' === $source) {
            return FacetType::RangeSlider;
        }

        if ('search' === $source) {
            return FacetType::Search;
        }

        return FacetType::RangeSlider === $type ? FacetType::Checkbox : $type;
    }

    /**
     * @return array{slug: string, label: string, type: string, source: string, presets: array<int, float>}
     */
    public function toArray(): array
    {
        return [
            'slug' => $this->slug,
            'label' => $this->label,
            'type' => $this->type->value,
            'source' => $this->source,
            'presets' => $this->presets,
        ];
    }

    /**
     * The key this facet's values are stored under in the index table.
     */
    public function indexKey(): string
    {
        if (str_starts_with($this->source, 'tax:')) {
            return substr($this->source, 4);
        }
        return $this->source;
    }

    /**
     * The taxonomy backing this facet, or null when it is not taxonomy-based.
     */
    public function taxonomy(): ?string
    {
        return str_starts_with($this->source, 'tax:') ? substr($this->source, 4) : null;
    }

    public function isPrice(): bool
    {
        return 'price' === $this->source;
    }

    /**
     * Product meta key behind this facet, or null when it is not meta-based.
     */
    public function metaKey(): ?string
    {
        return str_starts_with($this->source, self::META_PREFIX) ? substr($this->source, strlen(self::META_PREFIX)) : null;
    }

    /**
     * Whether the facet filters on the numeric index column (a min-max range)
     * rather than on stored values. Price always does; a meta facet does when
     * it is shown as a range slider. Every other source is pinned off the
     * slider by typeForSource(), so this is isPrice() for them.
     */
    public function isRange(): bool
    {
        return $this->isPrice() || (null !== $this->metaKey() && FacetType::RangeSlider === $this->type);
    }

    public function isSearch(): bool
    {
        return 'search' === $this->source;
    }

    private static function sanitizeSource(string $source): string
    {
        // Meta keys are case-sensitive and often start with an underscore, so
        // sanitize_key() (which lowercases) would point at another field. The
        // index column is VARCHAR(100), hence the cap.
        if (str_starts_with($source, self::META_PREFIX)) {
            $key = (string) preg_replace('/[^A-Za-z0-9_\-]/', '', substr($source, strlen(self::META_PREFIX)));
            return '' === $key ? '' : self::META_PREFIX . substr($key, 0, 100 - strlen(self::META_PREFIX));
        }

        if (str_starts_with($source, 'tax:')) {
            return 'tax:' . sanitize_key(substr($source, 4));
        }
        return sanitize_key($source);
    }
}
