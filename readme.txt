=== Sieve - Faceted Filter for WooCommerce ===
Contributors: motylanogha
Tags: product filter, woocommerce product filter, woocommerce filter, ajax filter, faceted search
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.6.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Help shoppers find the right product fast: filter by category, price and stock, see live counts, and get results without a page reload.

== Description ==

Sieve gives your shoppers a fast, modern way to find products. They tick a few boxes, drag a price range, type a keyword, and the grid updates instantly with no page reload. It is built to feel effortless and to stay quick on large catalogs, with accessible widgets, a mobile filter drawer, and a rendering approach designed for Core Web Vitals: no layout shift when results change.

Everything runs against a pre-built index, so filtering stays fast even with thousands of products, and the counts next to each option update live as shoppers narrow down.

Filtering that feels instant:

* AJAX filtering with no page reload, and shareable, bookmarkable URLs
* Live dependent counts that update as filters are applied
* Dual-handle price slider kept in sync with the minimum and maximum fields, and usable with the keyboard
* Options with no matches hidden, or shown dimmed with a count of 0 (your choice)
* Active-filter chips, one-click reset, sorting and pagination built in

Every facet type you need:

* Checkboxes, radio buttons and searchable dropdowns
* Color and image swatches, hierarchical (tree) categories
* Autocomplete (searchable options) and an A-Z index
* Range sliders, keyword search, sort, pagination and reset

Filter by anything in your catalog:

* Categories, tags and product attributes
* Price, stock status and on sale

Predictive product search:

* An instant typeahead dropdown with thumbnails, prices, SKU and category matches, and full keyboard navigation

Fast and accessible by design:

* Pre-built index for quick filtered queries on large catalogs
* Mobile filter drawer with a sticky Apply bar
* Keyboard and screen-reader friendly widgets
* Core Web Vitals by design: no layout shift when results update

Easy to place and configure:

* Gutenberg "Sieve Filter" block, an Elementor "Sieve Filter" widget, and the `[sieve]` shortcode
* A visual facet builder in the admin: add, reorder and retype facets, set the layout, and rebuild the index

= Sieve PRO =

Sieve PRO adds advanced control and integrations for growing stores:

* Star-rating facet with visual stars
* Conditional facet rules: show or hide facets by category, shop page or customer role
* A/B layout testing to find the filter layout that converts best
* Performance dashboard: index size, catalog coverage and filter-speed benchmarks
* Search integrations: SearchWP and Algolia, with native fallback
* SEO filter pages: chosen "category + one value" pages (for example a category filtered by one brand) become indexable with their own title, H1, canonical address and Yoast SEO sitemap entry; every other filtered address gets noindex, follow
* Meta field facets: filter by a numeric product meta field another plugin writes, such as a price per square metre, as a range slider or checkboxes with a unit

Documentation: [plogins.com/sieve/docs/](https://plogins.com/sieve/docs/)

= You may also like these plugins =

More free WooCommerce plugins from WPPoland:

* [Plogins Tiers](https://wordpress.org/plugins/plogins-tiers/) - quantity and volume pricing tiers with a server-rendered price table.
* [Plogins Waitlist](https://wordpress.org/plugins/plogins-waitlist/) - back-in-stock waitlist that emails shoppers the moment a product returns.
* [Polski for WooCommerce](https://wordpress.org/plugins/polski/) - tools for Polish-market rules: GPSR, Omnibus, GDPR, invoices and storefront modules. It does not make a shop compliant on its own.

Browse the full catalogue at [plogins.com/](https://plogins.com/) .

Reporting a security issue: email hello@wppoland.com, and under our [coordinated disclosure policy](https://wppoland.com/en/security-policy/) we confirm within two business days, assess within five, and patch a critical issue within seven days of confirming it.

== Sieve PRO ==

The free edition is the full filtering MVP, with no limits. **Sieve PRO** is built for large or conversion-focused catalogs and adds:

* **Performance dashboard** - index health, catalogue coverage and a filter-resolve benchmark
* **Conditional facet rules** - show or hide facets by product category, customer role or the shop page
* **A/B layout testing** - rotate filter-panel layouts and product grid columns with impression tracking
* **Star rating facet** - visual star rows for the average-rating filter
* **Search integrations** - route predictive and in-grid search through SearchWP or Algolia
* **SEO filter pages** - make chosen "category + one value" pages indexable with their own title, H1 and canonical address, list them in the Yoast SEO sitemap, and set every other filtered address to noindex, follow
* **Meta field facets** - filter by a numeric product meta field another plugin writes, such as a price per square metre, as a range slider or checkboxes with a unit, step and decimals (needs Sieve 1.3.0)

Everything in the free edition stays free and open. Sieve PRO starts at 29 EUR per year, billed in EUR.

Compare editions and pricing: [plogins.com/sieve-pro/pricing/](https://plogins.com/sieve-pro/pricing/)

== Installation ==

1. Install and activate WooCommerce.
2. Install Sieve and activate it.
3. Open the Sieve menu, rebuild the index, and adjust the facet set if needed.
4. Place the filter on any page with the `[sieve]` shortcode or the "Sieve Filter" block.

== Frequently Asked Questions ==

= Documentation and links =

* **Documentation** - [plogins.com/sieve/docs/](https://plogins.com/sieve/docs/)
* **Plugin page** - [plogins.com/sieve/](https://plogins.com/sieve/)
* **Source code** - [github.com/wppoland/sieve](https://github.com/wppoland/sieve)
* **Bug reports and feature requests** - [github.com/wppoland/sieve/issues](https://github.com/wppoland/sieve/issues)
* **Discussions and questions** - [github.com/wppoland/sieve/discussions](https://github.com/wppoland/sieve/discussions)


= Does it require WooCommerce? =
Yes. Sieve filters WooCommerce product archives and any page where you place the filter.

= Does filtering reload the page? =
No. Filtering happens via AJAX with the URL kept in sync so results are shareable.

= What can shoppers filter by? =
Sieve can filter WooCommerce products by categories, tags, attributes, price, stock status, on-sale state and a keyword search field. It also supports range sliders, searchable options, color/image swatches, active-filter chips and sorting.

= Does a filter on a category page list the whole shop? =
No. On a product category archive the filter lists and counts only that category and its subcategories, like the archive itself. A filter address opened directly, from a shared link or a search engine, also filters the page's own product list before any script runs.

= Is it fast on large stores? =
Yes. Sieve builds a product filter index, so AJAX filter requests do not need to run slow live joins for every category, attribute and price query.

= How do I add the filter to a page? =
Use the `[sieve]` shortcode or the "Sieve Filter" block. Both render the facets, the results grid, sorting, active-filter chips and pagination together.

= Can sorting be shown as buttons? =
Yes. In the Sieve settings, set Sorting to Buttons and tick the sort orders to show (for example popularity and the two price orders). The buttons work with the keyboard, keep the `sf_orderby` parameter in the address, and still sort the products when JavaScript is off.

= Can search engines reach page 2 and beyond? =
Yes. Page numbers are links to a real address, for example `?sf_paged=2`, with the active filters, search and sorting added only when they are set. The page loads that results page directly; with JavaScript the click updates the grid in place. A theme can switch an archive to WordPress addresses (`/category/page/2/`) with `add_filter( 'sieve_path_pagination', '__return_true' );`.

= Can a theme add content to the filter column? =
Yes, with two actions fired inside the filter form on the page load: `sieve/before_facets` before the facets list and `sieve/after_facets` after it. Both receive the page context (`is_shop`, `category_id`, `user_roles`). The output stays in place when the filters update. Example:

`add_action( 'sieve/before_facets', function ( $context ) { echo '<h2>Categories</h2>'; } );`

= How do I add the predictive search box? =
Use the `[sieve_search]` shortcode or the "Sieve Search" block. As shoppers type, a dropdown shows matching products with thumbnails and prices; it is fully keyboard accessible and falls back to the standard product search when JavaScript is unavailable.

= Is Sieve accessible? =
Yes. The filter UI is built for keyboard use and screen readers, with labelled regions, accessible controls, polite result-count announcements and reduced-motion support.

= Does Sieve work on mobile? =
Yes. Sieve includes a mobile filter drawer with a sticky apply bar, so shoppers can filter products without fighting a long sidebar on small screens.

= Does this plugin work on WordPress Multisite? =

Yes. This plugin is compatible with WordPress Multisite. Network activate it or activate it on individual sites; each site keeps its own settings and data.

== Screenshots ==

1. Facet builder: configure product facets, index rebuild status, and storefront layout settings.
2. Appearance customizer: style presets, brand colors, border styling, and live preview.
3. Facet management: add new taxonomy or attribute facets, reorder controls, and adjust filter types.
4. Drag the price handles and the grid refilters; categories with nothing in that range stay in place, dimmed at 0.
5. Ticking On sale with "Show dimmed" on: options with no matching products are greyed out and disabled.

== Development ==

The full, human-readable source for the compiled assets is included in this plugin under `resources/`, alongside the build tooling (`package.json`, `scripts/build-wp.mjs`). The compiled files under `build/` are generated from those sources. To rebuild them:

1. `npm install`
2. `npm run build`

This uses Vite (admin and front-end scripts) and @wordpress/scripts (blocks). There is no obfuscation; every shipped asset can be regenerated from the included sources. The public source repository is also available at [github.com/wppoland/sieve](https://github.com/wppoland/sieve).

== Translations ==

Sieve is fully translatable and ships the `sieve.pot` template. Translations are delivered by WordPress.org language packs from translate.wordpress.org, which is where Polish, German and Spanish are being contributed; the package itself carries no compiled translation files.

== Privacy ==

Sieve stores its settings, a product filter index and optional swatch colors and images in your WordPress database; it sets no cookies and sends no data off-site.

Full details: [plogins.com/sieve/privacy/](https://plogins.com/sieve/privacy/)

== Changelog ==

= 1.6.0 =
* New: with the `sieve_path_pagination` filter an archive that lists its products with Sieve uses WordPress page addresses (`/category/page/2/`) for its result pages instead of `?sf_paged=2`, so SEO plugins print the right title and canonical address for each page. Off by default.

= 1.5.5 =
* Fixed: page 2 and further of a search results page listed the whole shop when the filters had no search field.
* Fixed: the internal page context (sf_ctx_category, sf_ctx_shop) no longer ends up in the address bar.
* Fixed: filter lists scrolled sideways and the filter arrows were cut off at the edge.

= 1.5.4 =
* Fixed: category suggestions in the predictive search squeezed their name into the thumbnail column.

= 1.5.3 =
* Improved: category suggestions in the predictive search match inflected words, so "deska taras" also suggests "Deski tarasowe".

= 1.5.2 =
* Tested with WooCommerce 11.3.

= 1.5.1 =
* Fixed: a long result list printed a link for every page (17 pages wrapped onto two rows). Pagination now shows the first and last page, the pages around the current one with "..." between, and previous and next arrows.

= 1.5.0 =
* New: a price (or other range) filter can offer fixed thresholds. Enter them in the filter's "Thresholds" field (for example 50, 100, 200) and shoppers pick "From" and "To" from two dropdowns instead of typing numbers. The slider stays and snaps to the thresholds. Leave the field empty to keep the number inputs.

= 1.4.0 =
* New: sorting can be shown as a row of toggle buttons instead of the dropdown, with the sort orders you choose. Without JavaScript the buttons still sort the products.
* New: page numbers are links to a real address (`?sf_paged=2`, plus the active filters, search and sorting), so search engines can reach every page of results.
* New: `sieve/before_facets` and `sieve/after_facets` actions let a theme add content, such as a category tree or a heading, to the filter column.
* Fixed: a form inside a product card in the results (for example a sample order or add to cart form) could not be submitted, because the filter script blocked every form in the filter area.
* Fixed: on phones the closed filter drawer left a dark shadow strip along the left edge of the screen.
* Fixed: screen readers and accessibility checkers reported the filter option lists as broken lists. Each filter is now a named group (by its title) and its options stay a normal list.

= 1.3.12 =
* Removed an unused field from the PRO notice config that still carried old release wording.

= 1.3.11 =
* PRO notice on the settings screen: cards corrected to what the PRO plugin does, and plainer wording.

= 1.3.10 =
* PRO notice: the Polish conditional rules card names the menu as it appears in Sieve PRO.

= 1.3.9 =
* Readme: lists the Sieve PRO SEO filter pages and answers whether a filter on a category page lists the whole shop. No code change.

= 1.3.8 =
* Fixed: a filter placed on a product category archive listed and counted products from the whole shop. It now lists only that category and its subcategories, like the archive itself. Developers can turn this off with the `sieve_scope_to_category` filter.
* New: a filter address opened directly (a shared link or a search engine) also filters the shop or category page's own product list, so the page shows the filtered products before any script runs. Turn off with the `sieve_filter_archive_query` filter.

= 1.3.7 =
* Fixed: the Sieve Filter and Sieve Search blocks are styled in the block editor the same way as on the storefront, including the store colors; the "unstyled" appearance stays unstyled there too.

= 1.3.6 =
* Plugins list shows a shortcut to the settings screen.

= 1.3.5 =
* Changed: dark styling follows the theme's color scheme instead of the visitor's operating system, so widgets stay light on light themes; older browsers keep the previous behaviour.

= 1.3.4 =
* Fixed: closing the filter search and product suggestion lists now clears them with a single DOM call instead of reparsing HTML, which also works on sites that enforce Trusted Types.

= 1.3.3 =
* Added: WooCommerce brands (product_brand) as a filter source. The index rebuilds once after the update so brands can be filtered.

= 1.3.2 =
* Translations: Polish wording fixed; German and Spanish completed.

= 1.3.1 =
* Readme: PRO features documented.

= 1.3.0 =
* New: product meta fields as a facet source (`meta:{key}`), shown as a range slider or as checkboxes. Sieve itself indexes no meta: an add-on supplies the values through the new `sieve_index_rows` filter, can label them (`sieve_meta_value_label`) and can ask for a full index rebuild with `do_action( 'sieve_request_reindex' )`.
* Fixed: a facet whose values look like whole numbers (a size attribute with "42", a rating) could stop the page with a fatal error.

= 1.2.6 =
* Fixed: the site could fatal ("Unknown named parameter") when another Plogins plugin with an older copy of the shared library was active. Sieve's bundled copy now lives under its own namespace, and the unused shared-library engines are gone from the repository.

= 1.2.5 =
* Swatch facets now fall back to the colour and image set in the Swatch plugin when a term has no Sieve swatch of its own.

= 1.2.4 =
* The Upgrade to PRO links open the pricing page in the admin's language where plogins.com has one, and tell plogins.com which plugin the visit came from (utm_source, utm_medium and utm_campaign in the link). Nothing is sent from your site.

= 1.2.3 =
* Readme: the Polski for WooCommerce cross-link no longer calls it "Polish-market compliance"; it describes tools for Polish-market rules that do not make a shop compliant on their own.

= 1.2.2 =
* Fixed: on Storefront and other themes with a clearfix on the product list, the product grid started with an empty cell in the top-left corner.

= 1.2.1 =
* Fixed: typing a price sent the filter request twice and added two browser history entries, so Back appeared to do nothing.

= 1.2.0 =
* New: the price filter has a dual-handle range slider, kept in sync with the minimum and maximum fields. Both handles work with the keyboard (arrow keys, Page Up, Page Down, Home, End).
* New: setting "Options with no matches" under Layout & Display. Hide (the default) removes options that would return no products; Show dimmed keeps them in place, greyed out and disabled with a count of 0.
* Fixed: the Filter layout setting was not saved and fell back to Sidebar.
* Fixed: clearing a price field no longer sends an invalid price range.
* Improved: facet counts are fetched in one batched query instead of one query per facet.

= 1.1.15 =
* Fixed: admin facet builder card layout and appearance color picker alignment.
* Fixed: filter presentation in widget areas and sidebars now strictly maintains a single-column layout, resetting theme-specific list bullets and button styles.
* Fixed: frontend filter UI refinements, including pill-style count badges, improved range slider inputs and placeholders, and thin scrollbars for choice lists.

= 1.1.14 =
* Fixed: the package shipped shared badge, waitlist, pricing and support code that Sieve never uses. Next to Marks or Waitlist, that copy could load in place of theirs and break them. It is no longer included.

= 1.1.13 =
* Fixed: ticking a parent category (Clothing above Shirts) in the category tree returned no products, and the parent showed no count. A product is now indexed under every ancestor of its categories, the way a WooCommerce category archive counts it, so a parent's count includes its subcategories. The index rebuilds itself once after the update.
* Fixed: facet counts and the price range bounds included products the grid does not show: products hidden from the catalogue, and out-of-stock products when "Hide out of stock items" is on. A count now matches the number of products the shopper gets when ticking it.
* Fixed: on phones the filter drawer closed after every change, so only one filter could be picked per opening and the "Show results" bar was never reached. The drawer now stays open until "Show results" or a tap on the backdrop.
* Uninstall now also removes the swatch colours and images stored on attribute terms.
* The package no longer carries the ESLint configuration file.

= 1.1.12 =
* The package no longer carries the compare engine, which Sieve never loads.

= 1.1.11 =
* Hardening: filter parameters read from the page URL by the shortcode and the block are now sanitised at the moment they are read, not only later in the URL parser.
* Fixed: an image swatch URL containing percent-encoded characters (for example %20 for a space) lost them on save, because the value went through a text sanitiser before the URL sanitiser. The URL is now sanitised with esc_url_raw() only.
* The package no longer carries seven shared storefront engines Sieve never loads (wishlist, quick view, add-ons, bundles, checkout, gift cards, media).

= 1.1.10 =
* Changed: a code comment claimed WooCommerce verifies a nonce on the add-to-cart form. That form carries no nonce, so the comment now says so. Comment correction only, no change in behaviour.

= 1.1.9 =
* Fixed: the first index build ran inside an admin page load. On a large catalogue that single request had to read every product, so the admin was slow while the index was being built and, past a few thousand products, the request could time out and start over from scratch on a later page load. The build now runs on a background cron tick in batches of 200 products, records the highest product ID it reached and carries on from there, and reads the list of products to index with one direct query per batch instead of `get_posts()`, so another plugin's `pre_get_posts` filter can no longer add to, reorder or trim the set Sieve indexes. The saved position carries the version that wrote it and is ignored when it does not match, so a build interrupted by a plugin update starts over instead of finishing with half the catalogue indexed by the previous version. A tick that finds the indexing lock held books a retry rather than dropping the build. On a site with wp-cron switched off (`DISABLE_WP_CRON`), where a scheduled event may never run at all, admin pages index one batch inline instead: one batch per page load, not the whole catalogue in one request. Developers can change the batch size with the `sieve_index_batch_size` filter.
* Fixed: rebuilding the index emptied it first, so filters and predictive search answered from an empty or half-filled table until the rebuild finished. The rebuild now replaces each product's rows in place and only at the end drops what is left over from products that no longer exist, so the previous index stays readable while the new one is written over it.
* Changed: the manual "Rebuild index" button on the settings screen walks the catalogue in those same batches and drops the per-request object cache between them, so the products it has already indexed are not all held in memory at once. On a site running a persistent object cache drop-in that cache is left in place, because clearing it is not this plugin's to do.
* Note: 1.1.6, 1.1.7 and 1.1.8 were development versions and were never published on WordPress.org. Upgrading from 1.1.5 brings all of the above at once.

= 1.1.5 =
* Fixed: the PRO upgrade promo kept selling to people who had already bought the paid edition. Only the banner could be dismissed, so the sidebar promo and the locked feature cards followed a paying customer around for good. The promo now checks whether the paid edition is active and steps aside when it is.
* Fixed: arrow glyphs in the admin menu paths, and in the strings handed to translators. An arrow inside a translatable string makes the glyph every translator's problem and changes the layout in any locale that drops it.

= 1.1.4 =
* Changed: the PRO feature cards printed an arrow glyph in menu paths where the rest of the plugin and the documentation use a plain ">". Same navigation, one character that renders everywhere.

= 1.1.3 =
* Fixed: the predictive search box never showed suggestions. The script that powers the typeahead was not being built, so the browser asked for a file that was not in the package and got nothing. Typing in the `[sieve_search]` box, the Sieve Search block or the Elementor widget produced no dropdown, no thumbnails and no prices; it only worked as a plain search form on Enter. The script ships again, and the build now fails if any enqueued file is missing from the package.

= 1.1.2 =
* Fixed: deleting the plugin left everything behind. Sieve had no uninstall routine at all, so its facet index table, three options and the per-user "dismiss" flag from the PRO notice stayed in the database permanently. Uninstall now removes all of them, on every site of a multisite network. The index is derived from your catalogue and is rebuilt on reinstall, so nothing you typed is lost.

= 1.1.1 =
* Housekeeping only, no change to what the plugin does. The JavaScript lint gate had been failing on 32 findings for long enough that nobody read it, so it caught nothing; it is green again. The two block editor components are now named components rather than inline methods, which is what the React rules were objecting to, and the built blocks are checked on every build to confirm they still register.

= 1.1.0 =
* Added: colour and image fields on product attribute terms. Swatch facets read both values off the term and no screen could set either, so an image swatch could never show an image and a colour swatch only ever worked when the term name happened to be a colour the plugin could guess. The colour field accepts a plain hex value, the image field an attachment ID or an image URL.

= 1.0.23 =
* Removed a defaults file that declared five settings the plugin never read: filter mode, mobile drawer, result counts, dependent counts and reserved results height. Nothing loaded the file and nothing stored those values, so no setting of yours changes. They describe how Sieve already works rather than anything you can switch, and leaving them in the source implied a settings screen that does not exist.

= 1.0.22 =
* "Tested up to" was declared in the plugin header as well as in this readme. WordPress.org reads the readme; declaring it in two places is how a listing ends up advertising a compatibility claim nobody wrote. The header line is gone, the readme is unchanged.

= 1.0.21 =
* The translation template was regenerated. 29 strings added to the plugin since the template was last built were missing from it, so no translator could reach them in any language, and 4 strings the plugin no longer uses have been dropped. Nothing you see changes; what a translator can see does.

= 1.0.20 =
* Fixed: the plugin reported an older version number internally than the one it was released under. That number versions the stylesheets and scripts the admin screen loads, so a browser holding the previous files kept them after an update instead of fetching the corrected ones.
* Fixed: the package no longer ships its own translation files. WordPress.org builds language packs from translate.wordpress.org, and a bundled catalogue shadows that pack, so a translation corrected upstream could not reach you until the next release. Your language now comes from the language pack, which is the copy that stays current.

= 1.0.19 =
* Declared compatibility with WooCommerce 11.0.

= 1.0.18 =
* Fixed the PRO promo on the settings screen quoting a price in PLN. PRO is priced and charged in EUR, so an admin on a Polish site was shown a zloty amount and then billed in euro, and the zloty figure was a fixed conversion that drifted from the real charge as the rate moved. The promo now shows the euro price that is actually taken.

= 1.0.17 =
* Corrected the PRO pricing line. It said the price is shown in PLN at checkout, which is not the case: the price is 29 EUR per year and the checkout charges in EUR.

= 1.0.16 =
* The Price facet now always shows as a price slider on the shop. If its type had been switched to checkboxes, radio, dropdown, swatches, hierarchy, autocomplete or A-Z index, the whole facet quietly disappeared from the storefront. The same applies to the search-box facet.
* The range slider is now offered only for the Price source. On any other source it rendered a 0 to 0 slider and shoppers who used it were shown no products at all; those facets now show their normal option list.

= 1.0.15 =
* Corrected the star-rating facet description in the admin. It said the facet "requires Sieve Pro for storefront rendering", which is not true: the facet works and renders as selectable options in this plugin. What the paid edition adds is the visual star rows. The old wording read as though a facet you can select here does nothing until you pay.

= 1.0.14 =
* The PRO notice in the admin repeated an older wording of the Sieve PRO feature list and no longer matched the plugin page. Regenerated from the same source the website uses, so both say the same thing, including which admin screen each feature lives on.

= 1.0.10 =
* Translations: completed Polish, German and Spanish for the PRO upgrade panel.

= 1.0.9 =
* Declared compatibility with WooCommerce 10.9.

= 1.0.8 =
* Security: strict color-format validation on attribute swatches, preventing style-attribute injection from term meta.

= 1.0.7 =
* Translation quality pass: corrected Polish, German and Spanish (product names kept in English, legal withdrawal terminology, WooCommerce glossary and grammar fixes).

= 1.0.6 =
* Documentation: readme links are now labelled links.

= 1.0.5 =
* Prefixed the (unused) storefront-kit product-badges filter as sieve_product_badges to satisfy WordPress plugin naming guidelines.

= 1.0.4 =
* New: an in-plugin overview of Sieve PRO on the admin screen (dismissible, advertising only).

= 1.0.3 =
* Added a Free vs PRO overview to the readme.

= 1.0.2 =
* Added bundled Polish, German and Spanish translations for the plugin interface.

= 1.0.1 =
* First stable release.
