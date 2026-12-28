/**
 * Sieve frontend - dependency-free faceted filtering.
 *
 * Enhances the server-rendered widget: collects filter state from the DOM,
 * fetches fresh fragments from the REST endpoint, and swaps them in place. No
 * jQuery, no full reload. Designed for Core Web Vitals: the results container's
 * height is reserved during a fetch (zero CLS), input is debounced, and the swap
 * yields to the main thread to protect INP.
 */
import '../../css/frontend.css';
import { clampPair, percent, snap } from './range';

interface SieveData {
	restUrl: string;
	suggestUrl?: string;
	nonce: string;
	prefix: string;
	i18n?: {
		optionsCount: string;
		noOptions: string;
		searching?: string;
		oneResult?: string;
		manyResults?: string;
		noResults?: string;
		suggestionsLabel?: string;
		errorText?: string;
		retry?: string;
	};
}

interface FilterResponse {
	facets_html: string;
	toolbar_html: string;
	results_html: string;
	pagination_html: string;
	found: number;
	count_text: string;
}

interface SuggestProduct {
	id: number;
	name: string;
	url: string;
	image: string;
	sku: string;
	price_html: string;
}

interface SuggestResponse {
	results: SuggestProduct[];
	categories: unknown[];
	search_url: string;
}

declare global {
	interface Window {
		sieveData?: SieveData;
		scheduler?: { yield?: () => Promise< void > };
	}
}

const data = window.sieveData;
const PREFIX = data?.prefix ?? 'sf_';
const DEBOUNCE = 250;

function ready( fn: () => void ): void {
	if ( document.readyState !== 'loading' ) {
		fn();
	} else {
		document.addEventListener( 'DOMContentLoaded', fn );
	}
}

ready( () => {
	if ( ! data ) {
		return;
	}
	document
		.querySelectorAll< HTMLElement >( '[data-sieve-app]' )
		.forEach( ( app ) => setup( app ) );
} );

function setup( app: HTMLElement ): void {
	let timer: number | undefined;
	// A page link opened directly (?sf_paged=3, /page/3/) renders that page; keep it as
	// the state so a retry or a sort change starts from the right place.
	app.dataset.paged = pageFromUrl( app );

	const schedule = ( resetPage: boolean ): void => {
		if ( resetPage ) {
			app.dataset.paged = '1';
		}
		window.clearTimeout( timer );
		timer = window.setTimeout( () => run( app ), DEBOUNCE );
	};

	app.addEventListener( 'change', ( event ) => {
		const target = event.target as HTMLElement;
		// The autocomplete option-filter box is visual only; never treat it as a filter value.
		if ( target.hasAttribute( 'data-sieve-filter-options' ) ) {
			return;
		}
		// A price number field already scheduled the fetch on input. Its change
		// fires again on blur, and the facets swap blurs it, which sent the same
		// request twice and pushed a duplicate history entry (Back did nothing).
		if (
			target.classList.contains( 'sieve-range__min' ) ||
			target.classList.contains( 'sieve-range__max' )
		) {
			return;
		}
		if (
			target.closest( '[data-sieve-facets]' ) ||
			target.closest( '[data-sieve-sort]' )
		) {
			syncRanges( app );
			schedule( true );
		}
	} );

	app.addEventListener( 'input', ( event ) => {
		const target = event.target as HTMLElement;
		if ( target.hasAttribute( 'data-sieve-filter-options' ) ) {
			filterOptions( target as HTMLInputElement );
			return;
		}
		// A dragged thumb fires input on every step: mirror it into the number
		// inputs only. The fetch waits for change (pointer release or a key).
		if ( target.classList.contains( 'sieve-range__thumb' ) ) {
			onThumb( target as HTMLInputElement );
			return;
		}
		if (
			target.classList.contains( 'sieve-range__min' ) ||
			target.classList.contains( 'sieve-range__max' ) ||
			target.classList.contains( 'sieve-search' )
		) {
			syncRanges( app );
			schedule( true );
		}
	} );

	// Only Sieve's own forms: a form inside a product card (a sample order,
	// add to cart) must submit normally.
	app.addEventListener( 'submit', ( event ) => {
		const form = event.target as HTMLElement;
		if ( form.matches( '[data-sieve-form], [data-sieve-sort-buttons]' ) ) {
			event.preventDefault();
		}
	} );

	app.addEventListener( 'click', ( event ) => onClick( app, event ) );

	window.addEventListener( 'popstate', () => {
		hydrateFromUrl( app );
		run( app, false );
	} );

	setupSearchCombobox( app, schedule );
}

/**
 * Escape a string for safe insertion into double-quoted attributes and text.
 * @param value
 */
function escapeHtml( value: string ): string {
	const div = document.createElement( 'div' );
	div.textContent = value;
	return div.innerHTML.replace( /"/g, '&quot;' ).replace( /'/g, '&#39;' );
}

/**
 * Upgrade the in-grid search facet into an accessible predictive combobox. The
 * dropdown is a THIN keyboard/a11y assist anchored under the input (zero CLS): it
 * shows product suggestions and a live count, but the live grid (driven by the
 * existing input -> schedule(true)) remains the primary surface. Picking a
 * suggestion sets a precise term and re-filters the grid in place; it never
 * navigates (the standalone [sieve_search] widget still navigates).
 * @param app
 * @param schedule
 */
function setupSearchCombobox(
	app: HTMLElement,
	schedule: ( resetPage: boolean ) => void
): void {
	if ( ! data?.suggestUrl ) {
		return;
	}
	const wrap = app.querySelector< HTMLElement >( '[data-sieve-search]' );
	const input = wrap?.querySelector< HTMLInputElement >( '.sieve-search' );
	const listbox = wrap?.querySelector< HTMLElement >( '[role="listbox"]' );
	const status = wrap?.querySelector< HTMLElement >(
		'[data-sieve-search-status]'
	);
	if ( ! wrap || ! input || ! listbox ) {
		return;
	}

	const i18n = data.i18n ?? {
		optionsCount: '%d options',
		noOptions: 'No matching options',
	};
	const listId = listbox.id;
	const MIN_CHARS = 2;
	const SUGGEST_DEBOUNCE = 200;

	let timer: number | undefined;
	let controller: AbortController | undefined;
	let requestId = 0;
	let active = -1;
	let options: HTMLElement[] = [];

	const announce = ( message: string ): void => {
		if ( status ) {
			status.textContent = message;
		}
	};

	const close = (): void => {
		listbox.hidden = true;
		listbox.replaceChildren();
		input.setAttribute( 'aria-expanded', 'false' );
		input.removeAttribute( 'aria-activedescendant' );
		options = [];
		active = -1;
	};

	const open = (): void => {
		listbox.hidden = false;
		input.setAttribute( 'aria-expanded', 'true' );
	};

	const setActive = ( index: number ): void => {
		if ( options.length === 0 ) {
			return;
		}
		if ( index < 0 ) {
			index = options.length - 1;
		} else if ( index >= options.length ) {
			index = 0;
		}
		options.forEach( ( el, i ) => {
			const isActive = i === index;
			el.classList.toggle( 'is-active', isActive );
			el.setAttribute( 'aria-selected', isActive ? 'true' : 'false' );
		} );
		active = index;
		const current = options[ active ];
		input.setAttribute( 'aria-activedescendant', current.id );
		current.scrollIntoView( { block: 'nearest' } );
	};

	const render = ( payload: SuggestResponse ): void => {
		const products = payload.results ?? [];
		if ( products.length === 0 ) {
			listbox.innerHTML = `<div class="sieve-search__empty" role="presentation">${ escapeHtml(
				i18n.noResults ?? 'No results'
			) }</div>`;
			options = [];
			active = -1;
			announce( i18n.noResults ?? 'No results' );
			open();
			return;
		}

		listbox.innerHTML = products
			.map( ( product, i ) => {
				const optId = `${ listId }-opt-${ i }`;
				const thumb = product.image
					? `<span class="sieve-search__thumb"><img src="${ escapeHtml(
							product.image
					  ) }" alt="" loading="lazy" width="44" height="44"></span>`
					: '';
				const sku = product.sku
					? `<span class="sieve-search__sku">${ escapeHtml(
							product.sku
					  ) }</span>`
					: '';
				// price_html is trusted WooCommerce output.
				const price = product.price_html
					? `<span class="sieve-search__price">${ product.price_html }</span>`
					: '';
				return `<div id="${ optId }" class="sieve-search__item" role="option" aria-selected="false" data-name="${ escapeHtml(
					product.name
				) }">${ thumb }<span class="sieve-search__meta"><span class="sieve-search__name">${ escapeHtml(
					product.name
				) }</span>${ sku }${ price }</span></div>`;
			} )
			.join( '' );
		options = Array.from(
			listbox.querySelectorAll< HTMLElement >( '[role="option"]' )
		);
		active = -1;
		const count = products.length;
		const template =
			count === 1
				? i18n.oneResult ?? '%d product'
				: i18n.manyResults ?? '%d products';
		announce( template.replace( '%d', String( count ) ) );
		open();
	};

	// Serialize the OTHER active facets (never sf_q) for the suggestion scope.
	const scopeQuery = (): string => {
		const query = collectQuery( app );
		delete query[ `${ PREFIX }q` ];
		return new URLSearchParams( query ).toString();
	};

	const fetchSuggestions = async (): Promise< void > => {
		const term = input.value.trim();
		if ( term.length < MIN_CHARS ) {
			close();
			return;
		}
		controller?.abort();
		controller = new AbortController();
		const current = ++requestId;
		announce( i18n.searching ?? 'Searching…' );

		const url = new URL( data!.suggestUrl! );
		url.searchParams.set( 'q', term );
		url.searchParams.set( 'limit', '6' );
		url.searchParams.set( 'in_stock_only', '1' );
		const scope = scopeQuery();
		if ( scope ) {
			url.searchParams.set( 'scope', scope );
		}

		try {
			const response = await fetch( url.toString(), {
				headers: { 'X-WP-Nonce': data!.nonce },
				credentials: 'same-origin',
				signal: controller.signal,
			} );
			if ( current !== requestId ) {
				return;
			}
			const payload = ( await response.json() ) as SuggestResponse;
			if ( current !== requestId ) {
				return;
			}
			render( payload );
		} catch ( error ) {
			if ( ( error as Error ).name !== 'AbortError' ) {
				// eslint-disable-next-line no-console
				console.error( 'Sieve suggest request failed', error );
			}
		}
	};

	const scheduleSuggest = (): void => {
		window.clearTimeout( timer );
		timer = window.setTimeout( fetchSuggestions, SUGGEST_DEBOUNCE );
	};

	// Pick a suggestion (or apply the typed term): set the term and re-filter the
	// grid in place. Never navigate.
	const pick = ( name?: string ): void => {
		if ( name ) {
			input.value = name;
		}
		close();
		schedule( true );
	};

	input.addEventListener( 'input', scheduleSuggest );

	input.addEventListener( 'focus', () => {
		if (
			listbox.innerHTML.trim() !== '' &&
			input.value.trim().length >= MIN_CHARS
		) {
			open();
		}
	} );

	input.addEventListener( 'keydown', ( event ) => {
		switch ( event.key ) {
			case 'ArrowDown':
				if ( ! listbox.hidden ) {
					event.preventDefault();
					setActive( active + 1 );
				}
				break;
			case 'ArrowUp':
				if ( ! listbox.hidden ) {
					event.preventDefault();
					setActive( active - 1 );
				}
				break;
			case 'Enter':
				event.preventDefault();
				if ( active >= 0 && options[ active ] ) {
					pick( options[ active ].dataset.name );
				} else {
					pick();
				}
				break;
			case 'Escape':
				if ( ! listbox.hidden ) {
					event.preventDefault();
					close();
				}
				break;
			case 'Tab':
				close();
				break;
			default:
				break;
		}
	} );

	listbox.addEventListener( 'click', ( event ) => {
		const option = ( event.target as HTMLElement ).closest< HTMLElement >(
			'[role="option"]'
		);
		if ( option ) {
			event.preventDefault();
			pick( option.dataset.name );
		}
	} );

	document.addEventListener( 'click', ( event ) => {
		if ( ! wrap.contains( event.target as Node ) ) {
			close();
		}
	} );
}

function onClick( app: HTMLElement, event: Event ): void {
	const el = event.target as HTMLElement;

	const toggle = el.closest< HTMLElement >( '[data-sieve-facet-toggle]' );
	if ( toggle ) {
		event.preventDefault();
		toggleFacet( toggle );
		return;
	}

	const letter = el.closest< HTMLElement >( '.sieve-az__letter' );
	if ( letter ) {
		event.preventDefault();
		filterByLetter( letter );
		return;
	}

	const chip = el.closest< HTMLElement >( '[data-sieve-chip]' );
	if ( chip ) {
		event.preventDefault();
		removeFilter( app, chip.dataset.facet ?? '', chip.dataset.value ?? '' );
		app.dataset.paged = '1';
		run( app );
		return;
	}

	if ( el.closest( '[data-sieve-reset]' ) ) {
		event.preventDefault();
		resetAll( app );
		app.dataset.paged = '1';
		run( app );
		return;
	}

	const sortButton = el.closest< HTMLElement >( '[data-sieve-sort-value]' );
	if ( sortButton ) {
		event.preventDefault();
		const value = sortButton.dataset.sieveSortValue ?? '';
		// Pressing the active order again returns to default sorting.
		setSort( app, value === getSort( app ) ? '' : value );
		app.dataset.paged = '1';
		run( app );
		return;
	}

	const page = el.closest< HTMLElement >( '[data-sieve-page]' );
	if ( page ) {
		// Page numbers are real links: a modified or middle click opens the
		// address in a new tab the way any link does.
		const mouse = event as MouseEvent;
		if (
			mouse.button > 0 ||
			mouse.metaKey ||
			mouse.ctrlKey ||
			mouse.shiftKey ||
			mouse.altKey
		) {
			return;
		}
		event.preventDefault();
		app.dataset.paged = page.dataset.sievePage ?? '1';
		run( app );
		app
			.querySelector( '[data-sieve-results]' )
			?.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		return;
	}

	if ( el.closest( '[data-sieve-open]' ) ) {
		app.classList.add( 'is-drawer-open' );
		el
			.closest( '[data-sieve-open]' )
			?.setAttribute( 'aria-expanded', 'true' );
		(
			app.querySelector( '[data-sieve-apply]' ) as HTMLElement | null
		 )?.removeAttribute( 'hidden' );
		return;
	}

	// The open drawer's backdrop is the app's ::before, so a tap on it lands
	// on the app element itself.
	if (
		el.closest( '[data-sieve-close]' ) ||
		( el === app && app.classList.contains( 'is-drawer-open' ) )
	) {
		closeDrawer( app );
	}
}

/**
 * Collapse / expand a facet group. Toggles aria-expanded on the header button
 * and hides the controlled body, so keyboard and screen-reader users get the
 * same affordance as the visible chevron.
 * @param toggle
 */
function toggleFacet( toggle: HTMLElement ): void {
	const expanded = toggle.getAttribute( 'aria-expanded' ) === 'true';
	toggle.setAttribute( 'aria-expanded', String( ! expanded ) );
	const id = toggle.getAttribute( 'aria-controls' );
	const body = id ? toggle.ownerDocument.getElementById( id ) : null;
	if ( body ) {
		body.hidden = expanded;
	}
}

/**
 * Autocomplete facet: hide options whose label does not contain the typed text.
 * Purely client-side; the checkbox values are untouched so an active filter
 * stays applied even if its option is hidden by the search.
 * @param input
 */
function filterOptions( input: HTMLInputElement ): void {
	const wrap = input.closest( '.sieve-autocomplete' );
	if ( ! wrap ) {
		return;
	}
	const q = input.value.trim().toLowerCase();
	let visible = 0;
	wrap.querySelectorAll< HTMLElement >( '.sieve-choice' ).forEach(
		( item ) => {
			const label =
				item
					.querySelector( '.sieve-choice__label' )
					?.textContent?.toLowerCase() ?? '';
			const hide = q !== '' && ! label.includes( q );
			item.hidden = hide;
			if ( ! hide ) {
				visible++;
			}
		}
	);
	announceCount( wrap, visible );
}

/**
 * A-Z facet: show only options whose label starts with the chosen letter ("all"
 * shows everything). Client-side display filter; checkbox values are untouched.
 * @param btn
 */
function filterByLetter( btn: HTMLElement ): void {
	const wrap = btn.closest( '.sieve-az' );
	if ( ! wrap ) {
		return;
	}
	const letter = btn.dataset.letter ?? 'all';
	wrap.querySelectorAll( '.sieve-az__letter' ).forEach( ( b ) => {
		const on = b === btn;
		b.classList.toggle( 'is-active', on );
		b.setAttribute( 'aria-pressed', String( on ) );
	} );
	let visible = 0;
	wrap.querySelectorAll< HTMLElement >( '.sieve-choice' ).forEach(
		( item ) => {
			const label = (
				item.querySelector( '.sieve-choice__label' )?.textContent ?? ''
			).trim();
			// First code point (not UTF-16 unit), to match the PHP mb_substr letters.
			const first = ( [ ...label ][ 0 ] ?? '' ).toUpperCase();
			item.hidden = letter !== 'all' && first !== letter;
			if ( ! item.hidden ) {
				visible++;
			}
		}
	);
	announceCount( wrap, visible );
}

/**
 * Update a facet's visually-hidden live region with the remaining option count,
 * so screen-reader users hear the effect of typing / picking a letter.
 * @param wrap
 * @param visible
 */
function announceCount( wrap: Element, visible: number ): void {
	const status = wrap.querySelector( '[data-sieve-filter-status]' );
	if ( ! status ) {
		return;
	}
	status.textContent =
		visible === 0
			? data?.i18n?.noOptions ?? 'No matching options'
			: ( data?.i18n?.optionsCount ?? '%d options' ).replace(
					'%d',
					String( visible )
			  );
}

function closeDrawer( app: HTMLElement ): void {
	app.classList.remove( 'is-drawer-open' );
	app
		.querySelector( '[data-sieve-open]' )
		?.setAttribute( 'aria-expanded', 'false' );
	(
		app.querySelector( '[data-sieve-apply]' ) as HTMLElement | null
	 )?.setAttribute( 'hidden', '' );
}

/**
 * Mirror the two price number inputs into the hidden facet value, clearing it
 * when the range spans the full bounds so an untouched slider adds no filter,
 * and move the slider thumbs to match.
 * @param app
 */
function syncRanges( app: HTMLElement ): void {
	app.querySelectorAll< HTMLElement >( '.sieve-range' ).forEach( syncRange );
}

function syncRange( range: HTMLElement ): void {
	const minEl =
		range.querySelector< HTMLInputElement >( '.sieve-range__min' );
	const maxEl =
		range.querySelector< HTMLInputElement >( '.sieve-range__max' );
	const hidden = range.querySelector< HTMLInputElement >(
		'.sieve-range__value'
	);
	if ( ! minEl || ! maxEl || ! hidden ) {
		return;
	}
	const bMin = parseFloat( range.dataset.min ?? '0' );
	const bMax = parseFloat( range.dataset.max ?? '0' );
	const [ lo, hi ] = clampPair(
		parseFloat( minEl.value ),
		parseFloat( maxEl.value ),
		bMin,
		bMax,
		'min'
	);
	hidden.value = lo <= bMin && hi >= bMax ? '' : `${ lo }-${ hi }`;

	const slider = range.querySelector< HTMLElement >( '.sieve-range__slider' );
	const minThumb = slider?.querySelector< HTMLInputElement >(
		'.sieve-range__thumb--min'
	);
	const maxThumb = slider?.querySelector< HTMLInputElement >(
		'.sieve-range__thumb--max'
	);
	if ( ! slider || ! minThumb || ! maxThumb ) {
		return;
	}
	minThumb.value = String( lo );
	maxThumb.value = String( hi );
	const loPct = percent( lo, bMin, bMax );
	slider.style.setProperty( '--sieve-lo', `${ loPct }%` );
	slider.style.setProperty( '--sieve-hi', `${ percent( hi, bMin, bMax ) }%` );
	// Thumbs at the same spot: the one that can still move must be on top.
	slider.classList.toggle( 'is-min-top', loPct > 50 );
}

/**
 * A slider thumb moved: keep it behind the other thumb, copy both values into
 * the number inputs, then sync the hidden value and the track fill.
 * @param thumb
 */
function onThumb( thumb: HTMLInputElement ): void {
	const range = thumb.closest< HTMLElement >( '.sieve-range' );
	const minThumb = range?.querySelector< HTMLInputElement >(
		'.sieve-range__thumb--min'
	);
	const maxThumb = range?.querySelector< HTMLInputElement >(
		'.sieve-range__thumb--max'
	);
	const minEl =
		range?.querySelector< HTMLInputElement >( '.sieve-range__min' );
	const maxEl =
		range?.querySelector< HTMLInputElement >( '.sieve-range__max' );
	if ( ! range || ! minThumb || ! maxThumb || ! minEl || ! maxEl ) {
		return;
	}
	const moved = thumb === minThumb ? 'min' : 'max';
	const [ lo, hi ] = clampPair(
		parseFloat( minThumb.value ),
		parseFloat( maxThumb.value ),
		parseFloat( range.dataset.min ?? '0' ),
		parseFloat( range.dataset.max ?? '0' ),
		moved
	);
	minEl.value = String( atOption( minEl, lo, 'min' ) );
	maxEl.value = String( atOption( maxEl, hi, 'max' ) );
	syncRange( range );
}

/**
 * A number field takes any value; a preset select (range with thresholds)
 * only one of its options, so the thumb's value snaps to the nearest one.
 * @param el
 * @param value
 * @param side
 */
function atOption(
	el: HTMLInputElement | HTMLSelectElement,
	value: number,
	side: 'min' | 'max'
): number {
	if ( ! ( el instanceof HTMLSelectElement ) || ! el.options.length ) {
		return value;
	}
	return snap(
		Array.from( el.options, ( o ) => parseFloat( o.value ) ),
		value,
		side
	);
}

function removeFilter( app: HTMLElement, slug: string, value: string ): void {
	if ( 'q' === slug ) {
		const search = app.querySelector< HTMLInputElement >( '.sieve-search' );
		if ( search ) {
			search.value = '';
		}
		return;
	}

	const facet = app.querySelector< HTMLElement >(
		`[data-sieve-facet="${ slug }"]`
	);

	if ( ! facet ) {
		return;
	}

	if ( facet.querySelector( '.sieve-range' ) ) {
		const minEl =
			facet.querySelector< HTMLInputElement >( '.sieve-range__min' );
		const maxEl =
			facet.querySelector< HTMLInputElement >( '.sieve-range__max' );
		const range = facet.querySelector< HTMLElement >( '.sieve-range' );
		const hidden = facet.querySelector< HTMLInputElement >(
			'.sieve-range__value'
		);
		if ( minEl && maxEl && range ) {
			minEl.value = range.dataset.min ?? '';
			maxEl.value = range.dataset.max ?? '';
		}
		if ( hidden ) {
			hidden.value = '';
		}
		if ( range ) {
			syncRange( range );
		}
		return;
	}

	facet
		.querySelectorAll< HTMLInputElement >( 'input' )
		.forEach( ( input ) => {
			if ( '' === value || input.value === value ) {
				input.checked = false;
			}
		} );
	facet
		.querySelectorAll< HTMLSelectElement >( 'select' )
		.forEach( ( select ) => {
			select.value = '';
		} );
}

function resetAll( app: HTMLElement ): void {
	app.querySelectorAll< HTMLInputElement >(
		'[data-sieve-facets] input'
	).forEach( ( input ) => {
		if ( 'checkbox' === input.type || 'radio' === input.type ) {
			input.checked = false;
		} else {
			input.value = '';
		}
	} );
	app.querySelectorAll< HTMLSelectElement >(
		'[data-sieve-facets] select'
	).forEach( ( select ) => {
		select.value = '';
	} );
	app.querySelectorAll< HTMLElement >( '.sieve-range' ).forEach(
		( range ) => {
			const minEl =
				range.querySelector< HTMLInputElement >( '.sieve-range__min' );
			const maxEl =
				range.querySelector< HTMLInputElement >( '.sieve-range__max' );
			if ( minEl && maxEl ) {
				minEl.value = range.dataset.min ?? '';
				maxEl.value = range.dataset.max ?? '';
			}
			syncRange( range );
		}
	);
	setSort( app, '' );
}

/**
 * The chosen sort order, from the select or the sort buttons.
 * @param app
 */
function getSort( app: HTMLElement ): string {
	const select =
		app.querySelector< HTMLSelectElement >( '[data-sieve-sort]' );
	if ( select ) {
		return select.value;
	}
	return (
		app.querySelector< HTMLElement >( '[data-sieve-sort-buttons]' )?.dataset
			.value ?? ''
	);
}

function setSort( app: HTMLElement, value: string ): void {
	const select =
		app.querySelector< HTMLSelectElement >( '[data-sieve-sort]' );
	if ( select ) {
		select.value = value;
	}
	const group = app.querySelector< HTMLElement >(
		'[data-sieve-sort-buttons]'
	);
	if ( ! group ) {
		return;
	}
	group.dataset.value = value;
	group
		.querySelectorAll< HTMLElement >( '[data-sieve-sort-value]' )
		.forEach( ( button ) => {
			button.setAttribute(
				'aria-pressed',
				String( button.dataset.sieveSortValue === value )
			);
		} );
}

/**
 * Read the current state from the DOM into the query object the server expects.
 * @param app
 */
function collectQuery( app: HTMLElement ): Record< string, string > {
	const query: Record< string, string > = {};
	const multi: Record< string, string[] > = {};

	app.querySelectorAll< HTMLInputElement >(
		'[data-sieve-facets] input'
	).forEach( ( input ) => {
		if (
			( 'checkbox' === input.type || 'radio' === input.type ) &&
			! input.checked
		) {
			return;
		}
		if ( '' === input.value || ! input.name ) {
			return;
		}
		const base = input.name.replace( /\[\]$/, '' );
		( multi[ base ] ??= [] ).push( input.value );
	} );

	app.querySelectorAll< HTMLSelectElement >(
		'[data-sieve-facets] select'
	).forEach( ( select ) => {
		if ( select.value && select.name ) {
			( multi[ select.name ] ??= [] ).push( select.value );
		}
	} );

	Object.entries( multi ).forEach( ( [ name, values ] ) => {
		query[ name ] = values.join( ',' );
	} );

	const sort = getSort( app );
	if ( sort ) {
		query[ `${ PREFIX }orderby` ] = sort;
	}

	const paged = app.dataset.paged ?? '1';
	if ( '1' !== paged ) {
		query[ `${ PREFIX }paged` ] = paged;
	}

	const categoryId = app.dataset.sieveCtxCategory;
	if ( categoryId ) {
		query[ `${ PREFIX }ctx_category` ] = categoryId;
	}
	if ( app.dataset.sieveCtxShop === '1' ) {
		query[ `${ PREFIX }ctx_shop` ] = '1';
	}

	return query;
}

/**
 * Re-apply state from the URL (back/forward navigation).
 * @param app
 */
function hydrateFromUrl( app: HTMLElement ): void {
	const params = new URLSearchParams( window.location.search );
	resetAll( app );
	app.dataset.paged = pageFromUrl( app );

	params.forEach( ( value, key ) => {
		if ( ! key.startsWith( PREFIX ) ) {
			return;
		}
		const name = key.slice( PREFIX.length );
		if ( 'paged' === name ) {
			return;
		}
		if ( 'orderby' === name ) {
			setSort( app, value );
			return;
		}
		applyValueToFacet( app, name, value );
	} );
	syncRanges( app );
}

function applyValueToFacet(
	app: HTMLElement,
	name: string,
	value: string
): void {
	if ( 'q' === name ) {
		const search = app.querySelector< HTMLInputElement >( '.sieve-search' );
		if ( search ) {
			search.value = value;
		}
		return;
	}
	const facet = app.querySelector< HTMLElement >(
		`[data-sieve-facet="${ name }"]`
	);
	if ( ! facet ) {
		return;
	}
	if ( facet.querySelector( '.sieve-range' ) ) {
		const [ lo, hi ] = value.split( '-' );
		const minEl =
			facet.querySelector< HTMLInputElement >( '.sieve-range__min' );
		const maxEl =
			facet.querySelector< HTMLInputElement >( '.sieve-range__max' );
		if ( minEl && lo ) {
			minEl.value = lo;
		}
		if ( maxEl && hi ) {
			maxEl.value = hi;
		}
		return;
	}
	const wanted = value.split( ',' );
	facet
		.querySelectorAll< HTMLInputElement >( 'input' )
		.forEach( ( input ) => {
			if ( wanted.includes( input.value ) ) {
				input.checked = true;
			}
		} );
	facet
		.querySelectorAll< HTMLSelectElement >( 'select' )
		.forEach( ( select ) => {
			if ( wanted.includes( select.value ) || wanted[ 0 ] ) {
				select.value = wanted[ 0 ];
			}
		} );
}

async function yieldToMain(): Promise< void > {
	if ( window.scheduler?.yield ) {
		await window.scheduler.yield();
		return;
	}
	await new Promise< void >( ( resolve ) =>
		requestAnimationFrame( () => resolve() )
	);
}

// Race guard for the grid fetch: fast typing must never render a stale grid.
// A fresh request aborts the in-flight one and bumps the id, so any late
// response (before or after an await) is dropped. The state is PER-APP so a
// page hosting several [data-sieve-app] widgets cannot have one widget abort
// or supersede another's in-flight request.
interface GridState {
	controller?: AbortController;
	requestId: number;
}
const gridState = new WeakMap< HTMLElement, GridState >();

function gridStateFor( app: HTMLElement ): GridState {
	let state = gridState.get( app );
	if ( ! state ) {
		state = { requestId: 0 };
		gridState.set( app, state );
	}
	return state;
}

async function run( app: HTMLElement, pushHistory = true ): Promise< void > {
	if ( ! data ) {
		return;
	}

	const search = app.querySelector< HTMLInputElement >( '.sieve-search' );
	const query = collectQuery( app );
	// Without a search field in the filters the page's own term stays: page 2 of
	// the search results used to list the whole shop.
	const term = search ? search.value : app.dataset.sieveTerm;
	if ( term ) {
		query[ `${ PREFIX }q` ] = term;
	}

	const results = app.querySelector< HTMLElement >( '[data-sieve-results]' );
	if ( results ) {
		results.style.minHeight = `${ results.offsetHeight }px`;
	}
	app.classList.add( 'is-loading' );

	const state = gridStateFor( app );
	state.controller?.abort();
	state.controller = new AbortController();
	const current = ++state.requestId;

	try {
		const response = await fetch( data.restUrl, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': data.nonce,
			},
			body: JSON.stringify( { query } ),
			signal: state.controller.signal,
		} );
		if ( current !== state.requestId ) {
			return; // a newer request superseded this one
		}
		const payload = ( await response.json() ) as FilterResponse;
		if ( current !== state.requestId ) {
			return; // stale after the json await
		}

		await yieldToMain();
		if ( current !== state.requestId ) {
			return; // stale after the yield boundary
		}
		applyFragments( app, payload );
		linkPages( app, query );

		if ( pushHistory ) {
			updateHistory( app, query );
		}
	} catch ( error ) {
		if ( ( error as Error ).name === 'AbortError' ) {
			return; // superseded; the newer run() owns cleanup
		}
		// Network/parse failure: keep the current results in place and surface a
		// dismissible, retryable error so the shopper is never left guessing.
		if ( current === state.requestId ) {
			showError( app );
		}
		// eslint-disable-next-line no-console
		console.error( 'Sieve filter request failed', error );
	} finally {
		// Only the latest request restores the UI, so an aborted older request
		// does not clear the loading state of the newer one.
		if ( current === state.requestId ) {
			app.classList.remove( 'is-loading' );
			if ( results ) {
				results.style.minHeight = '';
			}
			// The drawer stays open: on a phone the shopper picks several
			// filters, then closes it with the sticky "Show results" bar.
		}
	}
}

/**
 * Show a dismissible, retryable error banner inside the toolbar. A single banner
 * per app; calling again replaces it. The Retry button re-runs the last query.
 * @param app
 */
function showError( app: HTMLElement ): void {
	const toolbar = app.querySelector< HTMLElement >( '[data-sieve-toolbar]' );
	if ( ! toolbar ) {
		return;
	}
	clearError( app );
	const banner = document.createElement( 'div' );
	banner.className = 'sieve-error';
	banner.setAttribute( 'role', 'alert' );
	banner.dataset.sieveError = '';
	const text = document.createElement( 'span' );
	text.textContent =
		data?.i18n?.errorText ?? 'Something went wrong. Please try again.';
	const retry = document.createElement( 'button' );
	retry.type = 'button';
	retry.className = 'sieve-error__retry';
	retry.textContent = data?.i18n?.retry ?? 'Retry';
	retry.addEventListener( 'click', () => {
		clearError( app );
		run( app );
	} );
	banner.append( text, retry );
	toolbar.append( banner );
}

function clearError( app: HTMLElement ): void {
	app.querySelector( '[data-sieve-error]' )?.remove();
}

function applyFragments( app: HTMLElement, payload: FilterResponse ): void {
	clearError( app );
	const facets = app.querySelector< HTMLElement >( '[data-sieve-facets]' );
	// The server re-renders facets with fresh counts but cannot know the client
	// -only display state (autocomplete text, active A-Z letter); capture it,
	// then re-apply it to the new nodes so it survives the swap.
	const display = snapshotDisplayFilters( facets );
	// The live search combobox carries directly-bound listeners, focus, caret and
	// any open suggestion dropdown that the server fragment cannot reproduce. Keep
	// the live node and graft it back over the server placeholder, so a grid
	// refresh (which fires on the very keystroke that opened the dropdown) does
	// not wipe the combobox. Other facets still get their fresh server counts.
	const liveSearch =
		facets?.querySelector< HTMLElement >( '[data-sieve-search]' ) ?? null;
	// Overwriting the facets innerHTML detaches the live node, which blurs a
	// focused input; capture focus + caret so mid-typing (where a grid refresh
	// fires between keystrokes) keeps the cursor where the shopper left it.
	const activeEl = liveSearch?.ownerDocument.activeElement ?? null;
	const focused =
		liveSearch && activeEl && liveSearch.contains( activeEl )
			? ( activeEl as HTMLInputElement )
			: null;
	const caret = focused
		? { start: focused.selectionStart, end: focused.selectionEnd }
		: null;
	// Same for a price range the shopper is using (a focused thumb or number
	// field): the live node keeps focus and any value typed since the request
	// left, so a key press on the slider does not drop keyboard focus.
	const pageActive = app.ownerDocument.activeElement;
	const liveRange =
		pageActive && facets?.contains( pageActive )
			? pageActive.closest< HTMLElement >( '.sieve-range' )
			: null;
	const rangeSlug =
		liveRange?.closest< HTMLElement >( '[data-sieve-facet]' )?.dataset
			.sieveFacet ?? '';
	setHtml( app, '[data-sieve-facets]', payload.facets_html );
	if ( liveRange && rangeSlug ) {
		facets
			?.querySelector< HTMLElement >(
				`[data-sieve-facet="${ CSS.escape( rangeSlug ) }"] .sieve-range`
			)
			?.replaceWith( liveRange );
		( pageActive as HTMLElement ).focus();
	}
	if ( liveSearch ) {
		const placeholder = facets?.querySelector< HTMLElement >(
			'[data-sieve-search]'
		);
		placeholder?.replaceWith( liveSearch );
		if ( focused ) {
			focused.focus();
			try {
				focused.setSelectionRange(
					caret?.start ?? focused.value.length,
					caret?.end ?? focused.value.length
				);
			} catch {
				// Some input types disallow selection range; focus alone is enough.
			}
		}
	}
	restoreDisplayFilters( facets, display );
	setHtml( app, '[data-sieve-toolbar]', payload.toolbar_html );
	setHtml( app, '[data-sieve-results]', payload.results_html );
	setHtml( app, '[data-sieve-pagination]', payload.pagination_html );
}

interface DisplayFilters {
	autocomplete: Map< string, string >; // facet slug -> typed text
	az: Map< string, string >; // facet slug -> active letter
	collapsed: Set< string >; // facet slugs whose group is collapsed
}

function snapshotDisplayFilters( facets: HTMLElement | null ): DisplayFilters {
	const autocomplete = new Map< string, string >();
	const az = new Map< string, string >();
	const collapsed = new Set< string >();
	facets
		?.querySelectorAll< HTMLElement >( '.sieve-facet' )
		.forEach( ( f ) => {
			const toggle = f.querySelector< HTMLElement >(
				'[data-sieve-facet-toggle]'
			);
			if (
				toggle?.getAttribute( 'aria-expanded' ) === 'false' &&
				f.dataset.sieveFacet
			) {
				collapsed.add( f.dataset.sieveFacet );
			}
		} );
	facets
		?.querySelectorAll< HTMLElement >( '.sieve-facet--autocomplete' )
		.forEach( ( f ) => {
			const value =
				f.querySelector< HTMLInputElement >(
					'[data-sieve-filter-options]'
				)?.value ?? '';
			if ( value && f.dataset.sieveFacet ) {
				autocomplete.set( f.dataset.sieveFacet, value );
			}
		} );
	facets
		?.querySelectorAll< HTMLElement >( '.sieve-facet--az_index' )
		.forEach( ( f ) => {
			const letter =
				f.querySelector< HTMLElement >( '.sieve-az__letter.is-active' )
					?.dataset.letter ?? 'all';
			if ( letter !== 'all' && f.dataset.sieveFacet ) {
				az.set( f.dataset.sieveFacet, letter );
			}
		} );
	return { autocomplete, az, collapsed };
}

function restoreDisplayFilters(
	facets: HTMLElement | null,
	state: DisplayFilters
): void {
	if ( ! facets ) {
		return;
	}
	state.autocomplete.forEach( ( value, slug ) => {
		const input = facets.querySelector< HTMLInputElement >(
			`.sieve-facet--autocomplete[data-sieve-facet="${ slug }"] [data-sieve-filter-options]`
		);
		if ( input ) {
			input.value = value;
			filterOptions( input );
		}
	} );
	state.az.forEach( ( letter, slug ) => {
		const btn = facets.querySelector< HTMLElement >(
			`.sieve-facet--az_index[data-sieve-facet="${ slug }"] .sieve-az__letter[data-letter="${ letter }"]`
		);
		if ( btn ) {
			filterByLetter( btn );
		}
	} );
	state.collapsed.forEach( ( slug ) => {
		const toggle = facets.querySelector< HTMLElement >(
			`.sieve-facet[data-sieve-facet="${ slug }"] [data-sieve-facet-toggle]`
		);
		if ( toggle?.getAttribute( 'aria-expanded' ) === 'true' ) {
			toggleFacet( toggle );
		}
	} );
}

function setHtml( app: HTMLElement, selector: string, html: string ): void {
	const el = app.querySelector< HTMLElement >( selector );
	if ( el ) {
		el.innerHTML = html;
	}
}

function updateHistory(
	app: HTMLElement,
	query: Record< string, string >
): void {
	window.history.pushState( {}, '', urlFor( app, query ) );
}

/**
 * Archives that page through the path (/category/page/2/) name the segment in
 * data-sieve-page-base; elsewhere the page is the sf_paged parameter.
 * @param app
 */
function pagePath( app: HTMLElement ): RegExp | null {
	const base = app.dataset.sievePageBase;
	return base
		? new RegExp( `/${ base.replace( /[^\w-]/g, '\\$&' ) }/(\\d+)/?$` )
		: null;
}

function pageFromUrl( app: HTMLElement ): string {
	const path = pagePath( app );
	return (
		new URLSearchParams( window.location.search ).get(
			`${ PREFIX }paged`
		) ??
		( path && window.location.pathname.match( path )?.[ 1 ] ) ??
		'1'
	);
}

/**
 * This page's address with the given Sieve params, keeping other plugins' params.
 * @param app
 * @param query
 */
function urlFor( app: HTMLElement, query: Record< string, string > ): string {
	const params = new URLSearchParams( window.location.search );
	[ ...params.keys() ].forEach( ( key ) => {
		if ( key.startsWith( PREFIX ) ) {
			params.delete( key );
		}
	} );
	// The page context (sf_ctx_*) is for the REST request only; the address
	// itself says which category this is.
	Object.entries( query ).forEach( ( [ key, value ] ) => {
		if ( value && ! key.startsWith( `${ PREFIX }ctx_` ) ) {
			params.set( key, value );
		}
	} );
	let pathname = window.location.pathname;
	const path = pagePath( app );
	if ( path ) {
		const slash = pathname.endsWith( '/' ) ? '/' : '';
		const page = params.get( `${ PREFIX }paged` );
		params.delete( `${ PREFIX }paged` );
		pathname = pathname.replace( path, '/' );
		if ( page ) {
			pathname = `${ pathname.replace( /\/$/, '' ) }/${
				app.dataset.sievePageBase
			}/${ page }${ slash }`;
		}
	}
	const qs = params.toString();
	return qs ? `${ pathname }?${ qs }` : pathname;
}

/**
 * Point the swapped-in page links at this page's own address. The REST render
 * cannot know it, so it sends relative links.
 * @param app
 * @param query
 */
function linkPages( app: HTMLElement, query: Record< string, string > ): void {
	const state: Record< string, string > = {};
	Object.entries( query ).forEach( ( [ key, value ] ) => {
		if ( `${ PREFIX }paged` !== key ) {
			state[ key ] = value;
		}
	} );
	app.querySelectorAll< HTMLAnchorElement >( 'a[data-sieve-page]' ).forEach(
		( link ) => {
			const page = link.dataset.sievePage ?? '1';
			link.href = urlFor(
				app,
				'1' === page
					? state
					: { ...state, [ `${ PREFIX }paged` ]: page }
			);
		}
	);
}
