<?php

declare(strict_types=1);

namespace Sieve\Service;

defined('ABSPATH') || exit;

use Sieve\Model\Facet;
use Sieve\Support\FacetContext;
use Sieve\Vendor\StorefrontKit\Filter\FacetFilterEngine;

/**
 * The single source of truth for a filter render. Both the initial server-side
 * render (shortcode / block) and the AJAX endpoint call run(), so the markup is
 * identical and the frontend can swap fragments in place with zero layout shift.
 *
 * Delegates the filtering work to {@see FacetFilterEngine} when present; Sieve
 * keeps templates, settings and index access local.
 */
final class FilterEngine
{
    private ?FacetFilterEngine $kitEngine = null;

    /**
     * The request being rendered, kept for the fragments the kit engine renders
     * from page numbers alone (the pagination links carry the filter state).
     *
     * @var array{filters?: array<string, string>, orderby?: string, search?: string}
     */
    private array $request = [];

    public function __construct(
        private readonly Settings $settings,
        private readonly FilterService $filter,
        private readonly FacetCountService $counts,
        private readonly FacetRenderer $facetRenderer,
        private readonly ResultsRenderer $resultsRenderer,
        private readonly SearchResolver $resolver,
        private readonly AppearanceService $appearance,
    ) {
    }

    /**
     * @param array{filters: array<string, string>, orderby: string, paged: int, search: string} $request
     * @return array{facets_html: string, toolbar_html: string, results_html: string, pagination_html: string, found: int, count_text: string}
     */
    public function run(array $request): array
    {
        $this->request = $request;
        $kit = $this->kitEngine();

        if ($kit instanceof FacetFilterEngine) {
            return $kit->run($request);
        }

        return $this->runLegacy($request);
    }

    /**
     * @param array{filters: array<string, string>, orderby: string, paged: int, search: string} $request
     * @return array{facets_html: string, toolbar_html: string, results_html: string, pagination_html: string, found: int, count_text: string}
     */
    private function runLegacy(array $request): array
    {
        $config = $this->settings->all();
        $facets = $this->facetsForRequest($request);
        $filters = $request['filters'];

        // Resolve the search term to ids ONCE via the shared resolver, then thread
        // the same id set into the grid query and every dependent count so the
        // grid, the counts and the dropdown can never disagree. null = search
        // inactive, [] = matched nothing, int[] = ids.
        $searchIds = $this->restrict($request, $this->resolver->resolve($request['search']));

        $resolved = $this->filter->resolve($facets, $filters, null, $searchIds);
        $results = $this->resultsRenderer->render(
            $resolved,
            $request['orderby'],
            $request['paged'],
            // Pass '' deliberately: the folded index is authoritative for grid
            // search, so no diacritic-sensitive native 's' runs here.
            '',
            (int) $config['per_page'],
            (int) $config['columns'],
        );

        return [
            'facets_html' => $this->renderFacets($facets, $filters, $request['search'], $searchIds, $this->restrict($request, null)),
            'toolbar_html' => $this->renderToolbar($facets, $filters, $request, $results['count_text']),
            'results_html' => $results['html'],
            'pagination_html' => $this->renderPagination($request['paged'], $results['max_pages']),
            'found' => $results['found'],
            'count_text' => $results['count_text'],
        ];
    }

    /**
     * @param array{filters: array<string, string>, orderby: string, paged: int, search: string} $request
     * @return array<int, int>|null
     */
    public function resolveObjectIds(array $request): ?array
    {
        $searchIds = $this->restrict($request, $this->resolver->resolve($request['search']));

        return $this->filter->resolve(
            $this->facetsForRequest($request),
            $request['filters'],
            null,
            $searchIds,
        );
    }

    /**
     * @param array{filters: array<string, string>, orderby: string, paged: int, search: string} $request
     */
    public function renderFacetsForRequest(array $request): string
    {
        $searchIds = $this->restrict($request, $this->resolver->resolve($request['search']));

        return $this->renderFacets(
            $this->facetsForRequest($request),
            $request['filters'],
            $request['search'],
            $searchIds,
            $this->restrict($request, null),
        );
    }

    /**
     * @param array{filters: array<string, string>, orderby: string, paged: int, search: string} $request
     */
    public function renderToolbarForRequest(array $request, string $countText): string
    {
        return $this->renderToolbar(
            $this->facetsForRequest($request),
            $request['filters'],
            $request,
            $countText,
        );
    }

    /**
     * @param array<int, int>|null $objectIds
     * @return array{html: string, count_text: string, found: int, max_pages: int}
     */
    public function renderResultsForRequest(?array $objectIds, string $orderby, int $paged, int $perPage): array
    {
        $config = $this->settings->all();

        return $this->resultsRenderer->render(
            $objectIds,
            $orderby,
            $paged,
            '',
            $perPage,
            (int) $config['columns'],
        );
    }

    public function renderPaginationForRequest(int $paged, int $maxPages): string
    {
        return $this->renderPagination($paged, $maxPages);
    }

    public function perPage(): int
    {
        $config = $this->settings->all();

        return max(1, (int) $config['per_page']);
    }

    public function columns(): int
    {
        $config = $this->settings->all();

        return max(1, (int) $config['columns']);
    }

    /**
     * On a category archive only that category's products are in play: the
     * grid, the counts and the dimmed options all read from the same subset,
     * the way the WooCommerce archive itself lists them.
     *
     * @param array{context?: array<string, mixed>} $request
     * @param array<int, int>|null $ids Search ids (null = no constraint).
     * @return array<int, int>|null
     */
    private function restrict(array $request, ?array $ids): ?array
    {
        $categoryId = (int) ($request['context']['category_id'] ?? 0);

        /**
         * Whether a filter on a category archive lists only that category's products.
         *
         * @param bool $scope      Default true.
         * @param int  $categoryId Archive category term ID.
         */
        if ($categoryId < 1 || ! apply_filters('sieve_scope_to_category', true, $categoryId)) {
            return $ids;
        }

        $scope = $this->filter->categoryScope($categoryId);
        if (null === $scope) {
            return $ids;
        }

        return null === $ids ? $scope : array_values(array_intersect($ids, $scope));
    }

    private function kitEngine(): ?FacetFilterEngine
    {
        if (null !== $this->kitEngine) {
            return $this->kitEngine;
        }

        $this->kitEngine = SieveFilterAdapter::engineFor($this);

        return $this->kitEngine;
    }

    /**
     * Full server-rendered widget for the shortcode / block.
     *
     * @param array{filters: array<string, string>, orderby: string, paged: int, search: string} $request
     */
    public function container(array $request): string
    {
        $this->request = $request;
        $kit = $this->kitEngine();

        if ($kit instanceof FacetFilterEngine) {
            return $kit->container(
                $request,
                fn (array $parts, int $columns): string => $this->wrapContainer($parts, $columns, $request['context'] ?? []),
            );
        }

        $parts = $this->runLegacy($request);

        return $this->wrapContainer($parts, $this->columns(), $request['context'] ?? []);
    }

    /**
     * @param array{filters: array<string, string>, orderby: string, paged: int, search: string, context?: array<string, mixed>} $request
     * @return array<int, Facet>
     */
    private function facetsForRequest(array $request): array
    {
        $context = isset($request['context']) && is_array($request['context']) ? $request['context'] : [];

        return $this->settings->facetsForContext($context);
    }

    /**
     * @param array{facets_html: string, toolbar_html: string, results_html: string, pagination_html: string, found: int, count_text: string} $parts
     * @param array{is_shop?: bool, category_id?: int, user_roles?: array<int, string>} $context
     */
    private function wrapContainer(array $parts, int $columns, array $context = []): string
    {
        $config = $this->settings->all();
        $preset = $this->appearance->resolveFrom($config)['preset'];
        $styleAttr = 'default' === $preset
            ? ''
            : ' data-sieve-style="' . esc_attr($preset) . '"';

        $categoryId = isset($context['category_id']) ? max(0, (int) $context['category_id']) : 0;
        $ctxAttr    = $categoryId > 0 ? ' data-sieve-ctx-category="' . esc_attr((string) $categoryId) . '"' : '';
        $ctxAttr   .= ! empty($context['is_shop']) ? ' data-sieve-ctx-shop="1"' : '';
        // A search results page without a search facet has no field to read the term from.
        $term       = (string) ($this->request['search'] ?? '');
        $ctxAttr   .= '' !== $term ? ' data-sieve-term="' . esc_attr($term) . '"' : '';

        $pageBase   = UrlService::pageBase();
        $ctxAttr   .= '' !== $pageBase ? ' data-sieve-page-base="' . esc_attr($pageBase) . '"' : '';

        $layout      = isset($config['layout']) ? sanitize_key((string) $config['layout']) : 'sidebar';
        $layoutClass = match ($layout) {
            'stacked' => ' sieve-app--stacked',
            'inline' => ' sieve-app--inline-facets',
            default => '',
        };

        return sprintf(
            '<div class="sieve-app%12$s" data-sieve-app%8$s%11$s style="--sieve-cols:%7$d">'
                . '<form class="sieve-filters" data-sieve-form aria-label="%9$s">'
                . '%13$s'
                . '<button type="button" class="sieve-drawer-toggle" data-sieve-open aria-expanded="false">%1$s</button>'
                . '<div class="sieve-facets" data-sieve-facets>%2$s</div>'
                . '%14$s'
                . '</form>'
                . '<div class="sieve-main">'
                . '<div class="sieve-toolbar" data-sieve-toolbar>%3$s</div>'
                . '<div class="sieve-results-wrap">'
                . '<div class="sieve-results" data-sieve-results>%4$s</div>'
                . '<div class="sieve-loading" aria-hidden="true"><span class="sieve-loading__spinner"></span></div>'
                . '</div>'
                . '<nav class="sieve-pagination" data-sieve-pagination aria-label="%10$s">%5$s</nav>'
                . '</div>'
                . '<div class="sieve-drawer-apply" data-sieve-apply hidden><button type="button" data-sieve-close>%6$s</button></div>'
                . '</div>',
            esc_html__('Filters', 'sieve'),
            $parts['facets_html'],
            $parts['toolbar_html'],
            $parts['results_html'],
            $parts['pagination_html'],
            esc_html__('Show results', 'sieve'),
            $columns,
            $styleAttr,
            esc_attr__('Product filters', 'sieve'),
            esc_attr__('Results pages', 'sieve'),
            $ctxAttr,
            $layoutClass,
            $this->capture('sieve/before_facets', $context),
            $this->capture('sieve/after_facets', $context),
        );
    }

    /**
     * Output of a theme hook in the filter column. Fired on the server render
     * only and kept outside [data-sieve-facets], so a filter update never wipes it.
     *
     * @param array<string, mixed> $context
     */
    private function capture(string $hook, array $context): string
    {
        ob_start();

        /**
         * Fires inside the filter form, before (sieve/before_facets) or after
         * (sieve/after_facets) the facets list.
         *
         * @param array{is_shop: bool, category_id: int, user_roles: array<int, string>} $context Page context.
         */
        do_action($hook, FacetContext::normalize($context));

        return (string) ob_get_clean();
    }

    /**
     * @param array<int, Facet> $facets
     * @param array<string, string> $filters
     * @param array<int, int>|null $searchIds Resolved once in run() and threaded
     *        here so counts are search-aware without recomputing per facet.
     * @param array<int, int>|null $universeIds Products the dimmed options come from (null = whole catalogue).
     */
    private function renderFacets(array $facets, array $filters, string $search, ?array $searchIds, ?array $universeIds = null): string
    {
        $allCounts = $this->counts->batchCounts($facets, $filters, $searchIds);

        // "Show dimmed": the unfiltered value set (one batched query) supplies
        // the options the current selection rules out, merged in as count 0.
        $config = $this->settings->all();
        $universe = 'show' === Settings::zeroCounts($config['zero_counts'] ?? null)
            ? $this->counts->batchCounts($facets, [], $universeIds)
            : [];

        $html = '';
        foreach ($facets as $facet) {
            if ($facet->isSearch()) {
                $selected = '' !== $search ? [$search] : [];
                $html .= $this->facetRenderer->render($facet, [], $selected);
                continue;
            }

            $raw = $filters[$facet->slug] ?? '';
            $selected = '' !== $raw ? explode(',', $raw) : [];

            if ($facet->isRange()) {
                $html .= $this->facetRenderer->render($facet, [], $selected, $this->counts->priceBounds($facet));
                continue;
            }

            $counts = FacetCountService::withZeroes(
                $allCounts[$facet->slug] ?? $this->counts->countsFor($facet, $facets, $filters, $searchIds),
                $universe[$facet->slug] ?? [],
            );
            $html .= $this->facetRenderer->render($facet, $counts, $selected);
        }

        return $html;
    }

    /**
     * @param array<int, Facet> $facets
     * @param array<string, string> $filters
     * @param array{filters: array<string, string>, orderby: string, paged: int, search: string} $request
     */
    private function renderToolbar(array $facets, array $filters, array $request, string $countText): string
    {
        return sprintf(
            '<span class="sieve-count" data-sieve-count role="status" aria-live="polite">%1$s</span>'
                . '<div class="sieve-toolbar__right">%2$s%3$s</div>'
                . '<div class="sieve-chips" data-sieve-chips>%4$s</div>',
            esc_html($countText),
            $this->renderSort($request),
            $this->renderReset($filters, $request['search']),
            $this->renderChips($facets, $filters, $request['search']),
        );
    }

    /**
     * @param array{filters: array<string, string>, orderby: string, paged: int, search: string} $request
     */
    private function renderSort(array $request): string
    {
        $current = $request['orderby'];
        $config = $this->settings->all();

        if ('buttons' === Settings::sortStyle($config['sort_style'] ?? null)) {
            return $this->renderSortButtons($request, Settings::sortButtons($config['sort_buttons'] ?? null));
        }

        $options = [
            '' => __('Default sorting', 'sieve'),
            'popularity' => __('Sort by popularity', 'sieve'),
            'rating' => __('Sort by average rating', 'sieve'),
            'date' => __('Sort by latest', 'sieve'),
            'price' => __('Sort by price: low to high', 'sieve'),
            'price-desc' => __('Sort by price: high to low', 'sieve'),
        ];

        $opts = '';
        foreach ($options as $value => $label) {
            $opts .= sprintf(
                '<option value="%1$s"%2$s>%3$s</option>',
                esc_attr($value),
                selected($current, $value, false),
                esc_html($label),
            );
        }

        return sprintf(
            '<label class="sieve-sort"><span class="screen-reader-text">%1$s</span>'
                . '<select name="%2$s" data-sieve-sort>%3$s</select></label>',
            esc_html__('Sort products', 'sieve'),
            esc_attr(UrlService::PREFIX . 'orderby'),
            $opts,
        );
    }

    /**
     * Sorting as a group of toggle buttons. Without JavaScript the small GET form
     * submits the current filters with the chosen order; the pressed button
     * submits an empty order, so pressing it again returns to default sorting.
     *
     * @param array{filters: array<string, string>, orderby: string, paged: int, search: string} $request
     * @param array<int, string> $keys
     */
    private function renderSortButtons(array $request, array $keys): string
    {
        $labels = [
            '' => __('Default', 'sieve'),
            'popularity' => __('Popularity', 'sieve'),
            'rating' => __('Rating', 'sieve'),
            'date' => __('Latest', 'sieve'),
            'price' => __('Price: low to high', 'sieve'),
            'price-desc' => __('Price: high to low', 'sieve'),
        ];
        $current = $request['orderby'];
        $name = UrlService::PREFIX . 'orderby';

        $hidden = '';
        foreach ($this->stateParams($request) as $key => $value) {
            $hidden .= sprintf('<input type="hidden" name="%1$s" value="%2$s">', esc_attr($key), esc_attr($value));
        }

        $buttons = '';
        foreach ($keys as $key) {
            $pressed = $key === $current;
            $buttons .= sprintf(
                '<button type="submit" class="sieve-sort__button" name="%1$s" value="%2$s" data-sieve-sort-value="%3$s" aria-pressed="%4$s">%5$s</button>',
                esc_attr($name),
                esc_attr($pressed ? '' : $key),
                esc_attr($key),
                $pressed ? 'true' : 'false',
                esc_html($labels[$key] ?? $key),
            );
        }

        $labelId = wp_unique_id('sieve-sort-label-');

        return sprintf(
            '<form class="sieve-sort sieve-sort--buttons" method="get" action="" data-sieve-sort-buttons data-value="%1$s">%2$s'
                . '<span class="sieve-sort__label" id="%3$s">%4$s</span>'
                . '<div class="sieve-sort__buttons" role="group" aria-labelledby="%3$s">%5$s</div></form>',
            esc_attr($current),
            $hidden,
            esc_attr($labelId),
            esc_html__('Sort by:', 'sieve'),
            $buttons,
        );
    }

    /**
     * @param array<string, string> $filters
     */
    private function renderReset(array $filters, string $search): string
    {
        if (empty($filters) && '' === $search) {
            return '';
        }

        return sprintf(
            '<button type="button" class="sieve-reset" data-sieve-reset>%s</button>',
            esc_html__('Clear all', 'sieve'),
        );
    }

    /**
     * @param array<int, Facet> $facets
     * @param array<string, string> $filters
     */
    private function renderChips(array $facets, array $filters, string $search): string
    {
        $chips = '';

        foreach ($facets as $facet) {
            $raw = $filters[$facet->slug] ?? '';
            if ('' === $raw) {
                continue;
            }

            if ($facet->isRange()) {
                // Price keeps the raw "min-max"; a meta range may add its unit.
                $chips .= $this->chip($facet->slug, '', $this->facetRenderer->valueLabel($facet, $raw));
                continue;
            }

            foreach (explode(',', $raw) as $value) {
                $chips .= $this->chip($facet->slug, $value, $this->facetRenderer->valueLabel($facet, $value));
            }
        }

        if ('' !== $search) {
            $chips .= $this->chip('q', '', $search);
        }

        if ('' === $chips) {
            return '';
        }

        // A leading label so the chip row reads as "Active filters: …" for both
        // sighted shoppers and screen readers.
        return sprintf(
            '<span class="sieve-chips__label">%s</span>%s',
            esc_html__('Active filters:', 'sieve'),
            $chips,
        );
    }

    private function chip(string $slug, string $value, string $label): string
    {
        return sprintf(
            '<button type="button" class="sieve-chip" data-sieve-chip data-facet="%1$s" data-value="%2$s" aria-label="%4$s">'
                . '<span class="sieve-chip__text">%3$s</span>'
                . '<span class="sieve-chip__x" aria-hidden="true">&times;</span></button>',
            esc_attr($slug),
            esc_attr($value),
            esc_html($label),
            /* translators: %s: the active filter being removed. */
            esc_attr(sprintf(__('Remove filter: %s', 'sieve'), $label)),
        );
    }

    /**
     * Page links with a real address (the active filters, search and sort plus
     * sf_paged), so search engines can reach page 2 and beyond. The script
     * intercepts plain clicks and loads the page in place.
     */
    private function renderPagination(int $paged, int $maxPages): string
    {
        if ($maxPages < 2) {
            return '';
        }

        $state = $this->stateParams($this->request);
        $orderby = (string) ($this->request['orderby'] ?? '');
        if ('' !== $orderby) {
            $state[UrlService::PREFIX . 'orderby'] = $orderby;
        }

        $link = function (int $i, string $class, string $label, string $attrs = '') use ($state): string {
            $params = $i > 1 ? $state + [UrlService::PREFIX . 'paged' => (string) $i] : $state;
            return sprintf('<a class="%1$s" href="%2$s" data-sieve-page="%3$d"%4$s>%5$s</a>', $class, esc_url($this->href($params)), $i, $attrs, $label);
        };
        $chevron = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M9 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2"/></svg>';

        $links = $paged > 1
            ? $link($paged - 1, 'sieve-page sieve-page--prev', '<span class="screen-reader-text">' . esc_html__('Previous page', 'sieve') . '</span>' . $chevron)
            : '';
        foreach (self::pageWindow($paged, $maxPages) as $i) {
            $links .= 0 === $i
                ? '<span class="sieve-page-gap" aria-hidden="true">...</span>'
                : $link($i, 'sieve-page' . ($i === $paged ? ' is-current' : ''), esc_html(number_format_i18n($i)), $i === $paged ? ' aria-current="page"' : '');
        }
        if ($paged < $maxPages) {
            $links .= $link($paged + 1, 'sieve-page sieve-page--next', '<span class="screen-reader-text">' . esc_html__('Next page', 'sieve') . '</span>' . $chevron);
        }

        return $links;
    }

    /**
     * Page numbers to show: the first, the last and two around the current one,
     * 0 where a run is skipped. Seventeen pages used to print seventeen links
     * that wrapped onto two rows.
     *
     * @return list<int>
     */
    public static function pageWindow(int $paged, int $maxPages): array
    {
        $pages = [];
        $last  = 0;
        for ($i = 1; $i <= $maxPages; $i++) {
            if (1 === $i || $maxPages === $i || abs($i - $paged) <= 1 || ($paged <= 3 && $i <= 4) || ($paged >= $maxPages - 2 && $i >= $maxPages - 3)) {
                if ($i - $last === 2) {
                    $pages[] = $i - 1; // a gap of one page shows the page, not "..."
                } elseif ($i - $last > 2) {
                    $pages[] = 0;
                }
                $pages[] = $i;
                $last    = $i;
            }
        }
        return $pages;
    }

    /**
     * The filter state as URL params: other plugins' params on a page load,
     * then every active facet and the search term. Empty when nothing is
     * filtered, so an unfiltered page links to plain ?sf_paged=N addresses.
     *
     * @param array{filters?: array<string, string>, search?: string} $request
     * @return array<string, string>
     */
    private function stateParams(array $request): array
    {
        $params = [];

        if (! (defined('REST_REQUEST') && REST_REQUEST)) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only public URL state, nothing is changed.
            $get = map_deep(wp_unslash($_GET), 'sanitize_text_field');
            foreach (is_array($get) ? $get : [] as $key => $value) {
                if (is_string($value) && '' !== $value && ! str_starts_with((string) $key, UrlService::PREFIX)) {
                    $params[(string) $key] = $value;
                }
            }
        }

        foreach ($request['filters'] ?? [] as $slug => $value) {
            $params[UrlService::PREFIX . $slug] = $value;
        }

        $search = (string) ($request['search'] ?? '');
        if ('' !== $search) {
            $params[UrlService::PREFIX . 'q'] = $search;
        }

        return $params;
    }

    /**
     * A link to the current page with these params. The page load knows its own
     * path; a REST render returns a relative "?..." link the script rewrites.
     *
     * @param array<string, string> $params
     */
    private function href(array $params): string
    {
        $path = '';
        if (! (defined('REST_REQUEST') && REST_REQUEST) && isset($_SERVER['REQUEST_URI'])) {
            $path = (string) wp_parse_url(esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])), PHP_URL_PATH);
        }

        $base = UrlService::pageBase();
        if ('' !== $base) {
            $path = (string) preg_replace('#/' . preg_quote($base, '#') . '/\d+/?$#', '/', $path);
            $page = (int) ($params[UrlService::PREFIX . 'paged'] ?? 1);
            unset($params[UrlService::PREFIX . 'paged']);
            if ($page > 1) {
                $path = user_trailingslashit(trailingslashit($path) . $base . '/' . $page, 'paged');
            }
        }

        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        return $path . ('' === $query ? ('' === $path ? '?' : '') : '?' . $query);
    }
}
