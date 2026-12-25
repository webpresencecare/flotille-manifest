/**
 * The Pixel Wall in the visitor's browser (Interactivity API, store `flotille-manifest/pixel-wall`).
 *
 * Drag (mouse) or tap (touch, pen) on an empty part of the wall, or use the keyboard, to choose a rectangle. It snaps
 * to the grid, keeps the minimum size, and turns invalid when it overlaps a logo or a reserved area, spacing included.
 * Only signed-in members who own a published directory entry can choose: "Send my request" posts the area and the
 * entry to the REST route (the server checks the area again); the area then shows as reserved at once. Everyone else
 * only sees the sponsors.
 *
 * Wall::render() (PHP) writes the context and the state, so the server already shows what this script would. The
 * visible values (selection frame, hint, buttons, sponsor card, tabs) are context values bound with directives; the
 * drawing that has to follow the pointer or the wall's width (scale, frame position, labels that do not fit) is done
 * by hand in callbacks, on the same elements, so nothing is redrawn.
 */
import {
	getContext,
	getElement,
	store,
	withScope,
	withSyncEvent,
} from '@wordpress/interactivity';

const STORE_KEY = 'flotille-manifest-wall-view';

/**
 * Per wall, what does not need to be shown: elements and the gesture under way.
 *
 * @type {WeakMap<Element, Object>}
 */
const walls = new WeakMap();

/** @return {Object} The current wall's runtime record. */
function wallOf() {
	const { ref } = getElement();
	const root = ref && ref.closest( '.flotille-manifest-wall' );
	return root ? walls.get( root ) : undefined;
}

function snap( value, step ) {
	if ( step < 1 ) {
		return Math.round( value );
	}
	// Floor, to match the server side (Flotille\Manifest\Wall\Geometry::snap()).
	return Math.floor( value / step ) * step;
}

function overlaps( a, b, buffer ) {
	return (
		a.x < b.x + b.w + buffer &&
		a.x + a.w > b.x - buffer &&
		a.y < b.y + b.h + buffer &&
		a.y + a.h > b.y - buffer
	);
}

/**
 * The colour the page really shows behind an element: the first ancestor with a background that is not transparent
 * (block themes paint it on body or a wrapper). Gives the sponsor card the theme's own surface.
 *
 * @param {Element} el Element.
 * @return {string} CSS colour, or ''.
 */
function surfaceColour( el ) {
	for (
		let node = el;
		node && 1 === node.nodeType;
		node = node.parentElement
	) {
		const bg = window.getComputedStyle( node ).backgroundColor;
		if ( bg && 'transparent' !== bg && ! /,\s*0\)$/.test( bg ) ) {
			return bg;
		}
	}
	return '';
}

function themeColours( root, el ) {
	const bg = surfaceColour( root );
	if ( bg ) {
		el.style.setProperty( '--flotille-manifest-wall-surface', bg );
	}
	el.style.setProperty(
		'--flotille-manifest-wall-text',
		window.getComputedStyle( root ).color
	);
}

function storedView() {
	try {
		const view = window.localStorage.getItem( STORE_KEY );
		return [ 'actual', 'fit', 'list' ].includes( view ) ? view : 'fit';
	} catch {
		return 'fit';
	}
}

function saveView( view ) {
	try {
		window.localStorage.setItem( STORE_KEY, view );
	} catch {}
}

/* ---- Geometry of the current wall ---- */

function clampRect( ctx, rect ) {
	const x = Math.max( 0, Math.min( rect.x, ctx.canvasW - ctx.minW ) );
	const y = Math.max( 0, Math.min( rect.y, ctx.canvasH - ctx.minH ) );
	const w = Math.min( rect.w, ctx.canvasW - x );
	const h = Math.min( rect.h, ctx.canvasH - y );
	return {
		x: snap( x, ctx.snap ),
		y: snap( y, ctx.snap ),
		w: Math.max( ctx.minW, snap( w, ctx.snap ) ),
		h: Math.max( ctx.minH, snap( h, ctx.snap ) ),
	};
}

function isValid( ctx, rect ) {
	if ( rect.w < ctx.minW || rect.h < ctx.minH || rect.x < 0 || rect.y < 0 ) {
		return false;
	}
	if ( rect.x + rect.w > ctx.canvasW || rect.y + rect.h > ctx.canvasH ) {
		return false;
	}
	return ! ctx.occupied.some( ( taken ) =>
		overlaps( rect, taken, ctx.buffer )
	);
}

/**
 * The estimated price of an area for the chosen entry: pixels × price per pixel, minus what a paid sponsor already
 * paid, never below 0 (the server works it out again at approval).
 *
 * @param {Object} ctx  The wall's context.
 * @param {Object} rect Rectangle.
 * @return {string} Price text, or '' when the wall has no price.
 */
function priceText( ctx, rect ) {
	if ( ! ( ctx.pricePerPixel > 0 ) ) {
		return '';
	}
	const chosen = ctx.entries.find( ( entry ) => entry.id === ctx.entry );
	const credit = chosen ? chosen.credit : 0;
	const amount = Math.max( 0, rect.w * rect.h * ctx.pricePerPixel - credit );
	const number = amount % 1 === 0 ? String( amount ) : amount.toFixed( 2 );
	if ( ! ctx.currency ) {
		return number;
	}
	return ctx.currencyRight
		? number + ' ' + ctx.currency
		: ctx.currency + ' ' + number;
}

/**
 * The first free spot for a default box, row by row.
 *
 * @param {Object} ctx The wall's context.
 * @return {Object|null} Rectangle, or null when the wall is full.
 */
function firstFreeSpot( ctx ) {
	const w = Math.max( ctx.minW, ctx.snap * 8 );
	const h = Math.max( ctx.minH, ctx.snap * 8 );
	const step = Math.max( ctx.snap, 10 );
	for ( let y = 0; y + h <= ctx.canvasH; y += step ) {
		for ( let x = 0; x + w <= ctx.canvasW; x += step ) {
			const rect = {
				x: snap( x, ctx.snap ),
				y: snap( y, ctx.snap ),
				w,
				h,
			};
			if ( isValid( ctx, rect ) ) {
				return rect;
			}
		}
	}
	return null;
}

function scale( wall, ctx ) {
	return wall.canvas.getBoundingClientRect().width / ctx.canvasW || 1;
}

function pointFromEvent( wall, ctx, event ) {
	const box = wall.canvas.getBoundingClientRect();
	const s = scale( wall, ctx );
	return {
		x: Math.min(
			ctx.canvasW,
			Math.max( 0, ( event.clientX - box.left ) / s )
		),
		y: Math.min(
			ctx.canvasH,
			Math.max( 0, ( event.clientY - box.top ) / s )
		),
	};
}

const { state, actions, callbacks } = store( 'flotille-manifest/pixel-wall', {
	state: {
		get cannotSend() {
			const ctx = getContext();
			return ! ctx.selValid || ctx.sending;
		},
		get isActiveTab() {
			const ctx = getContext();
			return ctx.tab === ctx.mode;
		},
		get boxLeft() {
			return getContext().box.x + 'px';
		},
		get boxTop() {
			return getContext().box.y + 'px';
		},
		get boxWidth() {
			return getContext().box.w + 'px';
		},
		get boxHeight() {
			return getContext().box.h + 'px';
		},
	},

	actions: {
		/* ---- Views: "Whole wall" (scaled to fit), "Actual size", "List" ---- */

		setView() {
			const ctx = getContext();
			ctx.view = ctx.tab;
			saveView( ctx.tab );
			actions.hideCard();
			actions.cancel();
			callbacks.applyView();
		},

		/* ---- Selection ---- */

		/** The readout of the selection, also what is announced. */
		readout() {
			const ctx = getContext();
			if ( ! ctx.sel ) {
				return '';
			}
			if ( ! ctx.selValid ) {
				return state.strings.invalid;
			}
			const { x, y, w, h } = ctx.sel;
			let line = `${ w } × ${ h } px  ·  ${ x }, ${ y }`;
			const price = priceText( ctx, ctx.sel );
			if ( price ) {
				line += `  ·  ${ state.strings.price } ${ price }`;
			}
			return line;
		},

		/**
		 * Screen reader announcement, on discrete steps only (not on every pointer move).
		 *
		 * @param {string} text Text.
		 */
		announce( text ) {
			const ctx = getContext();
			// The same text twice would not be read again: a no-break space makes it new.
			ctx.announcement =
				text === ctx.announcement ? text + '\u00a0' : text;
		},

		select( rect ) {
			const ctx = getContext();
			const clamped = clampRect( ctx, rect );
			ctx.sel = clamped;
			ctx.selValid = isValid( ctx, clamped );
			ctx.toolbar = true;
			ctx.hint = actions.readout();
		},

		cancel() {
			const ctx = getContext();
			ctx.sel = null;
			ctx.selValid = false;
			ctx.toolbar = false;
			ctx.hint = state.strings.hint;
		},

		*confirm() {
			const ctx = getContext();
			if ( ! ctx.sel || ! ctx.selValid || ctx.sending ) {
				return;
			}
			const rect = { ...ctx.sel };
			ctx.sending = true;
			actions.announce( state.strings.sending );
			let message = state.strings.failed;
			try {
				const response = yield window.fetch( state.restUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': state.restNonce,
					},
					body: JSON.stringify( { ...rect, entry: ctx.entry } ),
				} );
				const body = yield response.json();
				if ( response.ok && body && body.rect ) {
					ctx.added = [ ...ctx.added, body.rect ];
					ctx.occupied = [ ...ctx.occupied, body.rect ];
					actions.cancel();
					message = state.strings.done;
					const wall = wallOf();
					window.requestAnimationFrame( () =>
						callbacks.fitLabels( wall )
					);
				} else if ( body && body.message ) {
					message = body.message;
				}
			} catch {}
			ctx.sending = false;
			ctx.hint = message;
			actions.announce( message );
		},

		chooseEntry: withSyncEvent( ( event ) => {
			const ctx = getContext();
			ctx.entry = parseInt( event.target.value, 10 ) || 0;
			if ( ctx.sel ) {
				ctx.hint = actions.readout();
			}
		} ),

		/* ---- Sponsor card: a tap on a logo (touch, pen) or keyboard focus ---- */

		showCard( tile, byFocus ) {
			const ctx = getContext();
			const wall = wallOf();
			const img = tile.querySelector( 'img' );
			ctx.card = {
				open: true,
				name: tile.dataset.name || '',
				cats: tile.dataset.cats || '',
				img: img ? img.currentSrc || img.src : null,
				href: tile.getAttribute( 'href' ),
				// A card shown for keyboard focus only repeats the logo's own label.
				byFocus: !! byFocus,
			};
			if ( wall && wall.card ) {
				themeColours( wall.root, wall.card );
			}
		},

		hideCard() {
			const ctx = getContext();
			if ( ctx.card.open ) {
				ctx.card = { ...ctx.card, open: false, byFocus: false };
			}
		},

		/* ---- Pointer on the wall: drag to choose (mouse), tap to place (touch, pen), tap a logo for its card ---- */

		canvasPointerDown: withSyncEvent( ( event ) => {
			const ctx = getContext();
			const wall = wallOf();
			wall.pointer = event.pointerType || 'mouse';
			wall.tapClosedCard = false;
			if (
				! event.target.closest( '.flotille-manifest-wall__tile' ) &&
				ctx.card.open
			) {
				// A tap on the empty wall while a card is open only closes the card.
				wall.tapClosedCard = true;
				actions.hideCard();
			}
			if (
				! ctx.selectable ||
				event.target.closest(
					'.flotille-manifest-wall__tile, .flotille-manifest-wall__reserved, .flotille-manifest-wall__marquee'
				)
			) {
				return;
			}
			// Touch and pen keep the browser's own scrolling: a box is placed only on a tap, a pointerup close to its
			// pointerdown that the browser did not turn into a scroll (that sends pointercancel instead).
			if ( 'mouse' !== event.pointerType ) {
				wall.tap = wall.tapClosedCard
					? null
					: {
							id: event.pointerId,
							cx: event.clientX,
							cy: event.clientY,
							p: pointFromEvent( wall, ctx, event ),
						};
				return;
			}
			if ( 0 !== event.button ) {
				return;
			}
			event.preventDefault();
			wall.canvas.focus( { preventScroll: true } );
			wall.dragStart = pointFromEvent( wall, ctx, event );
			wall.dragMoved = false;
			wall.canvas.setPointerCapture( event.pointerId );
		} ),

		canvasPointerMove( event ) {
			const wall = wallOf();
			const tap = wall.tap;
			if (
				tap &&
				tap.id === event.pointerId &&
				( Math.abs( event.clientX - tap.cx ) > 10 ||
					Math.abs( event.clientY - tap.cy ) > 10 )
			) {
				wall.tap = null;
			}
			const start = wall.dragStart;
			if ( ! start ) {
				return;
			}
			const ctx = getContext();
			const p = pointFromEvent( wall, ctx, event );
			if (
				Math.abs( p.x - start.x ) > 3 ||
				Math.abs( p.y - start.y ) > 3
			) {
				wall.dragMoved = true;
			}
			if ( ! wall.dragMoved ) {
				return;
			}
			const rect = clampRect( ctx, {
				x: Math.min( start.x, p.x ),
				y: Math.min( start.y, p.y ),
				w: Math.abs( p.x - start.x ),
				h: Math.abs( p.y - start.y ),
			} );
			ctx.sel = rect;
			ctx.selValid = isValid( ctx, rect );
		},

		canvasPointerUp( event ) {
			const ctx = getContext();
			const wall = wallOf();
			if ( wall.tap && wall.tap.id === event.pointerId ) {
				// Tap to place: a default box centred on the tap.
				const w = Math.max( ctx.minW, ctx.snap * 8 );
				const h = Math.max( ctx.minH, ctx.snap * 8 );
				actions.select( {
					x: wall.tap.p.x - w / 2,
					y: wall.tap.p.y - h / 2,
					w,
					h,
				} );
				actions.announce( actions.readout() );
				wall.tap = null;
				return;
			}
			if ( ! wall.dragStart ) {
				return;
			}
			try {
				wall.canvas.releasePointerCapture( event.pointerId );
			} catch {}
			wall.dragStart = null;
			// A click without a real drag chooses nothing.
			if ( ! wall.dragMoved || ! ctx.sel ) {
				actions.cancel();
				return;
			}
			actions.select( ctx.sel );
			actions.announce( actions.readout() );
		},

		canvasPointerCancel() {
			wallOf().tap = null;
		},

		// On a touch screen a tiny logo would otherwise open the sponsor's site at the first touch: the tap shows the
		// card, its button visits. A click made by the keyboard (Enter, detail 0) follows the link.
		canvasClick: withSyncEvent( ( event ) => {
			const wall = wallOf();
			const tile = event.target.closest(
				'.flotille-manifest-wall__tile'
			);
			if ( tile && 'mouse' !== wall.pointer && 0 !== event.detail ) {
				event.preventDefault();
				actions.showCard( tile, false );
			}
		} ),

		canvasFocusIn( event ) {
			const tile = event.target.closest(
				'.flotille-manifest-wall__tile'
			);
			if ( tile && tile.matches( ':focus-visible' ) ) {
				actions.showCard( tile, true );
			}
		},

		canvasFocusOut() {
			if ( getContext().card.byFocus ) {
				actions.hideCard();
			}
		},

		/* ---- Move or resize the chosen box ---- */

		marqueePointerDown: withSyncEvent( ( event ) => {
			const ctx = getContext();
			if ( ! ctx.sel ) {
				return;
			}
			const wall = wallOf();
			event.preventDefault();
			event.stopPropagation();
			const p = pointFromEvent( wall, ctx, event );
			// The resize corner: at least the visible handle, bigger for a finger, never more than half the box
			// (the rest of the box moves it).
			let zone = Math.max(
				ctx.snap,
				( 'mouse' === event.pointerType ? 12 : 28 ) / scale( wall, ctx )
			);
			zone = Math.min( zone, ctx.sel.w / 2, ctx.sel.h / 2 );
			const nearRight = p.x > ctx.sel.x + ctx.sel.w - zone;
			const nearBottom = p.y > ctx.sel.y + ctx.sel.h - zone;
			wall.moveMode = nearRight && nearBottom ? 'resize' : 'move';
			wall.moveAnchor = { px: p.x, py: p.y, rect: { ...ctx.sel } };
			event.currentTarget.setPointerCapture( event.pointerId );
		} ),

		marqueePointerMove( event ) {
			const wall = wallOf();
			if ( ! wall.moveMode || ! wall.moveAnchor ) {
				return;
			}
			const ctx = getContext();
			const p = pointFromEvent( wall, ctx, event );
			const dx = p.x - wall.moveAnchor.px;
			const dy = p.y - wall.moveAnchor.py;
			const base = wall.moveAnchor.rect;
			actions.select(
				'move' === wall.moveMode
					? { x: base.x + dx, y: base.y + dy, w: base.w, h: base.h }
					: { x: base.x, y: base.y, w: base.w + dx, h: base.h + dy }
			);
		},

		marqueePointerUp( event ) {
			const wall = wallOf();
			if ( wall.moveMode ) {
				actions.announce( actions.readout() );
			}
			wall.moveMode = null;
			wall.moveAnchor = null;
			try {
				wall.marquee.releasePointerCapture( event.pointerId );
			} catch {}
		},

		/* ---- Keyboard ---- */

		canvasKeydown: withSyncEvent( ( event ) => {
			const wall = wallOf();
			if ( event.target !== wall.canvas ) {
				return; // A focused sponsor link keeps its own keys.
			}
			const ctx = getContext();
			const arrows = {
				ArrowLeft: [ -1, 0 ],
				ArrowRight: [ 1, 0 ],
				ArrowUp: [ 0, -1 ],
				ArrowDown: [ 0, 1 ],
			};
			const { key } = event;
			if ( 'Escape' === key ) {
				if ( ctx.sel ) {
					event.preventDefault();
					actions.cancel();
				}
				return;
			}
			if ( 'Enter' === key || ' ' === key ) {
				event.preventDefault();
				if ( ctx.sel && ctx.selValid && 'Enter' === key ) {
					actions.confirm();
					return;
				}
				if ( ! ctx.sel ) {
					const spot = firstFreeSpot( ctx );
					if ( ! spot ) {
						actions.announce( state.strings.full );
						return;
					}
					actions.select( spot );
					callbacks.keepInView();
				}
				actions.announce( actions.readout() );
				return;
			}
			const move = arrows[ key ];
			if ( ! move ) {
				return;
			}
			event.preventDefault();
			const step = ctx.snap;
			if ( ! ctx.sel ) {
				const first = firstFreeSpot( ctx );
				if ( ! first ) {
					actions.announce( state.strings.full );
					return;
				}
				actions.select( first );
			} else if ( event.shiftKey ) {
				actions.select( {
					...ctx.sel,
					w: ctx.sel.w + move[ 0 ] * step,
					h: ctx.sel.h + move[ 1 ] * step,
				} );
			} else {
				actions.select( {
					...ctx.sel,
					x: ctx.sel.x + move[ 0 ] * step,
					y: ctx.sel.y + move[ 1 ] * step,
				} );
			}
			callbacks.keepInView();
			actions.announce( actions.readout() );
		} ),

		// Sighted keyboard users see the keyboard help in the bar while the wall has focus and nothing is chosen.
		canvasFocus() {
			const ctx = getContext();
			const { ref } = getElement();
			if ( ! ctx.sel && ref.matches( ':focus-visible' ) ) {
				ctx.hint = state.strings.keyboard;
			}
		},

		canvasBlur() {
			const ctx = getContext();
			if ( ! ctx.sel ) {
				ctx.hint = state.strings.hint;
			}
		},
	},

	callbacks: {
		init() {
			const ctx = getContext();
			const { ref: root } = getElement();
			const wall = {
				root,
				canvas: root.querySelector( '.flotille-manifest-wall__canvas' ),
				scroll: root.querySelector( '.flotille-manifest-wall__scroll' ),
				marquee: root.querySelector(
					'.flotille-manifest-wall__marquee'
				),
				list: root.querySelector( '.flotille-manifest-wall__list' ),
				bar: root.querySelector( '.flotille-manifest-wall__bar' ),
				card: root.querySelector( '.flotille-manifest-wall__card' ),
				pointer: 'mouse',
			};
			walls.set( root, wall );

			ctx.view = storedView();
			const apply = withScope( () => callbacks.applyView() );
			if ( 'ResizeObserver' in window ) {
				new window.ResizeObserver( apply ).observe( root );
			} else {
				window.addEventListener( 'resize', apply );
			}
			apply();
		},

		/** Shows the chosen view at the wall's current width. */
		applyView() {
			const wall = wallOf();
			if ( ! wall || ! wall.canvas ) {
				return;
			}
			const ctx = getContext();
			const { root, canvas, scroll, list, bar } = wall;
			const avail = root.clientWidth || ctx.canvasW;
			// "Actual size" is offered only when the screen is narrower than the wall (on a wide screen the wall
			// still scales to its column, without that switch); "List" whenever there are sponsors to list.
			const narrow = ( window.innerWidth || ctx.canvasW ) < ctx.canvasW;
			let mode = ctx.view;
			if (
				( 'actual' === mode && ! narrow ) ||
				( 'list' === mode && ! list )
			) {
				mode = 'fit';
			}
			ctx.narrow = narrow;
			ctx.mode = mode;
			ctx.tabsShown = narrow || ctx.hasList;

			const listMode = 'list' === mode;
			scroll.hidden = listMode;
			if ( list ) {
				list.hidden = ! listMode;
			}
			if ( bar ) {
				bar.hidden = listMode;
			}

			let s = 1;
			if ( 'fit' === mode && avail < ctx.canvasW - 1 ) {
				s = Math.max( 0.05, Math.min( 1, avail / ctx.canvasW ) );
				canvas.style.transform = `scale(${ s })`;
				scroll.style.width = Math.round( ctx.canvasW * s ) + 'px';
				scroll.style.height = Math.round( ctx.canvasH * s ) + 'px';
				scroll.style.overflow = 'hidden';
			} else {
				canvas.style.transform = '';
				scroll.style.width = '';
				scroll.style.height = '';
				scroll.style.overflow = '';
			}
			// Keeps labels, tips, the frame and its handle at their normal size on screen whatever the scale.
			root.style.setProperty(
				'--flotille-manifest-wall-inv',
				String( 1 / s )
			);
			callbacks.fitLabels( wall );
		},

		/**
		 * Hides a reserved area's label that does not fit its box at this scale.
		 *
		 * @param {Object} wall The wall's runtime record.
		 */
		fitLabels( wall ) {
			wall.canvas
				.querySelectorAll( '.flotille-manifest-wall__reserved' )
				.forEach( ( box ) => {
					const label = box.firstElementChild;
					if ( label ) {
						box.classList.remove( 'is-label-hidden' );
						box.classList.toggle(
							'is-label-hidden',
							label.offsetWidth > box.clientWidth ||
								label.offsetHeight > box.clientHeight
						);
					}
				} );
		},

		/** Draws the chosen box (data-wp-watch on the frame). */
		drawMarquee() {
			const { sel } = getContext();
			if ( ! sel ) {
				return;
			}
			const { ref } = getElement();
			ref.style.left = sel.x + 'px';
			ref.style.top = sel.y + 'px';
			ref.style.width = sel.w + 'px';
			ref.style.height = sel.h + 'px';
		},

		keepInView() {
			const wall = wallOf();
			window.requestAnimationFrame( () => {
				if ( wall && ! wall.marquee.hidden ) {
					wall.marquee.scrollIntoView( {
						block: 'nearest',
						inline: 'nearest',
					} );
				}
			} );
		},

		documentKeydown( event ) {
			if ( 'Escape' === event.key && getContext().card.open ) {
				actions.hideCard();
			}
		},
	},
} );
