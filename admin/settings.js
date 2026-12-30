/* Trackside Framework settings screen: tabs, colour pickers and the live preview. */
( function () {
	'use strict';

	var root = document.querySelector( '.tf' );
	if ( ! root ) {
		return;
	}
	var form = document.getElementById( 'tf-form' );
	var data = JSON.parse( document.getElementById( 'tf-data' ).textContent );
	var frame = root.querySelector( '.tf-stage iframe' );
	var stage = root.querySelector( '.tf-stage' );
	var HEX = /^#[0-9a-f]{6}$/i;

	function all( selector, inside ) {
		return Array.prototype.slice.call( ( inside || root ).querySelectorAll( selector ) );
	}
	function field( name ) {
		var el = form.elements[ 'tf[' + name + ']' ];
		return el ? el.value.trim() : '';
	}

	/* ---------------------------------------------------------------- Tabs */

	var tabs = all( '.tf-nav [role="tab"]' );

	function show( id, focus ) {
		tabs.forEach( function ( tab ) {
			var on = tab.dataset.tab === id;
			tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			tab.tabIndex = on ? 0 : -1;
			document.getElementById( 'tf-panel-' + tab.dataset.tab ).hidden = ! on;
			if ( on && focus ) {
				tab.focus();
			}
		} );
		try {
			sessionStorage.setItem( 'tf-tab', id );
		} catch ( e ) {} // Private windows can refuse storage.
	}
	tabs.forEach( function ( tab, i ) {
		tab.addEventListener( 'click', function () {
			show( tab.dataset.tab );
		} );
		tab.addEventListener( 'keydown', function ( e ) {
			var step = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[ e.key ];
			if ( step ) {
				e.preventDefault();
				show( tabs[ ( i + step + tabs.length ) % tabs.length ].dataset.tab, true );
			}
		} );
	} );
	var last = '';
	try {
		last = sessionStorage.getItem( 'tf-tab' ) || '';
	} catch ( e ) {}
	show( tabs.some( function ( t ) { return t.dataset.tab === last; } ) ? last : tabs[ 0 ].dataset.tab );

	/* ------------------------------------------------------------- Colours */

	function hex( value ) {
		value = String( value || '' ).trim().toLowerCase();
		if ( value && '#' !== value[ 0 ] ) {
			value = '#' + value;
		}
		if ( /^#[0-9a-f]{3}$/.test( value ) ) {
			value = '#' + value[ 1 ] + value[ 1 ] + value[ 2 ] + value[ 2 ] + value[ 3 ] + value[ 3 ];
		}
		return HEX.test( value ) ? value : '';
	}
	function luminance( h ) {
		return [ 0.2126, 0.7152, 0.0722 ].reduce( function ( sum, weight, i ) {
			var v = parseInt( h.substr( 1 + 2 * i, 2 ), 16 ) / 255;
			return sum + weight * ( v <= 0.04045 ? v / 12.92 : Math.pow( ( v + 0.055 ) / 1.055, 2.4 ) );
		}, 0 );
	}
	function contrast( a, b ) {
		a = luminance( a );
		b = luminance( b );
		return ( Math.max( a, b ) + 0.05 ) / ( Math.min( a, b ) + 0.05 );
	}
	function palette() {
		var c = {};
		data.colours.forEach( function ( name ) {
			c[ name ] = hex( field( 'colours][' + name ) );
		} );
		c.base = c.base || '#222222';
		c.secondary = c.secondary || '#555555';
		c.neutral = c.neutral || '#000000';
		c.primary = c.primary || c.base;
		c.tertiary = c.tertiary || c.secondary;
		c.accent = c.accent || c.primary;
		all( '.tf-extra' ).forEach( function ( tile ) {
			var name = tile.querySelector( '.tf-extra-name' ).value.trim().toLowerCase().replace( /[^a-z0-9]+/g, '-' );
			var value = hex( tile.querySelector( '.tf-hex' ).value );
			if ( name && value && ! c[ name ] ) {
				c[ name ] = value;
			}
		} );
		return c;
	}
	function resolve( value, c, fallback ) {
		value = value.toLowerCase();
		return { white: '#ffffff', black: '#000000' }[ value ] || c[ value ] || hex( value ) || fallback;
	}
	// Same rule as the plugin: white if it's readable, then the base colour, then black.
	function ink( h, c ) {
		return contrast( h, '#ffffff' ) >= 4.5 ? '#ffffff' : contrast( h, c.base ) >= 4.5 ? c.base : '#000000';
	}

	/* ------------------------------------------------------------- Preview */

	function refresh() {
		var c = palette();
		var vars = {};
		var page = resolve( field( 'page_bg' ), c, '#ffffff' );
		var text = resolve( field( 'text_colour' ), c, '#000000' );
		var compat = form.elements[ 'tf[compat]' ].checked;

		all( '[data-colour]' ).forEach( function ( tile ) {
			var own = tile.querySelector( '.tf-hex' );
			var name = tile.dataset.colour || '';
			var value = hex( own.value ) || c[ name ] || '#ffffff';
			tile.style.setProperty( '--c', value );
			tile.style.setProperty( '--ink', ink( value, c ) );
			tile.querySelector( '.tf-pick' ).value = value;
		} );
		all( '[data-surface]' ).forEach( function ( row ) {
			var value = resolve( row.querySelector( '.tf-hex' ).value.trim(), c, 'page_bg' === row.dataset.surface ? '#ffffff' : text );
			row.style.setProperty( '--c', value );
			row.querySelector( '.tf-pick' ).value = value;
		} );

		var doc = frame.contentDocument;
		if ( ! doc || ! doc.documentElement || ! doc.getElementById( 'tf-sample' ) ) {
			return;
		}
		Object.keys( c ).forEach( function ( name ) {
			vars[ '--' + name ] = c[ name ];
			vars[ '--' + name + '-text' ] = ink( c[ name ], c );
			vars[ '--' + name + '-outline-text' ] = contrast( c[ name ], page ) < 4.5 ? 'currentColor' : c[ name ];
		} );
		vars[ '--body-bg-color' ] = page;
		vars[ '--text-dark' ] = text;
		vars[ '--heading-color' ] = resolve( field( 'head_colour' ), c, text );
		vars[ '--text-font-family' ] = field( 'text_font' ) || 'system-ui, sans-serif';
		vars[ '--heading-font-family' ] = field( 'head_font' ) || vars[ '--text-font-family' ];
		vars[ '--heading-font-weight' ] = field( 'heading_weight' );
		vars[ '--heading-font-width' ] = field( 'heading_width' ) + '%';
		vars[ '--content-width' ] = field( 'content_width' ) / 16 + 'rem';
		[ 'gutter', 'space', 'text', 'heading' ].forEach( function ( k ) {
			vars[ '--tf-' + k + '-min' ] = field( k + '_min' ) / 16;
			vars[ '--tf-' + k + '-max' ] = field( k + '_max' ) / 16;
		} );
		vars[ '--tf-section-mult-min' ] = field( 'section_min' );
		vars[ '--tf-section-mult-max' ] = field( 'section_max' );
		vars[ '--tf-heading-ratio-min' ] = field( 'heading_ratio_min' );
		vars[ '--tf-heading-ratio-max' ] = field( 'heading_ratio_max' );
		vars[ '--radius' ] = field( 'radius' ) / 16 + 'rem';
		vars[ '--border-width' ] = field( 'border_width' ) / 16 + 'rem';
		vars[ '--btn-radius' ] = field( 'btn_radius' ) / 16 + 'rem';
		vars[ '--btn-border-width' ] = field( 'btn_border' ) / 16 + 'rem';
		vars[ '--btn-font-weight' ] = field( 'btn_weight' );
		( field( 'pins' ).match( /--[a-z][a-z0-9-]*\s*:\s*#[0-9a-f]{3,8}/gi ) || [] ).forEach( function ( pair ) {
			var bits = pair.split( ':' );
			vars[ bits[ 0 ].trim() ] = bits[ 1 ].trim();
		} );

		var css = ':root{';
		Object.keys( vars ).forEach( function ( name ) {
			css += name + ':' + String( vars[ name ] ).replace( /[<>{};]/g, '' ) + ';';
		} );
		doc.getElementById( 'tf-live' ).textContent = css + '}';
		doc.getElementById( 'tf-compat' ).disabled = ! compat;
		fit();
	}

	var width = 1366;
	function fit() {
		var scale = stage.clientWidth / width;
		frame.style.width = width + 'px';
		var doc = frame.contentDocument;
		var tall = doc && doc.getElementById( 'tf-sample' ) ? doc.getElementById( 'tf-sample' ).offsetHeight : 1100;
		frame.style.height = tall + 'px';
		stage.style.height = Math.ceil( tall * scale ) + 'px';
		frame.style.transform = 'scale(' + scale + ')';
	}
	all( '.tf-toggle button' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			width = Number( button.dataset.width );
			all( '.tf-toggle button' ).forEach( function ( b ) {
				b.setAttribute( 'aria-pressed', b === button ? 'true' : 'false' );
			} );
			fit();
		} );
	} );
	frame.addEventListener( 'load', refresh );
	window.addEventListener( 'resize', fit );

	/* -------------------------------------------------------------- Typing */

	var dirty = false;
	function changed() {
		if ( ! dirty ) {
			dirty = true;
			root.querySelector( '.tf-dirty' ).hidden = false;
		}
	}
	form.addEventListener( 'input', function ( e ) {
		if ( e.target.classList.contains( 'tf-pick' ) ) {
			e.target.closest( '[data-colour],[data-surface]' ).querySelector( '.tf-hex' ).value = e.target.value;
		}
		if ( e.target.form === form ) {
			changed();
		}
		refresh();
	} );
	// A bad number on a hidden tab would block saving without saying why: open that tab.
	form.addEventListener( 'invalid', function ( e ) {
		var panel = e.target.closest( '.tf-panel' );
		if ( panel.hidden && ! root.querySelector( '.tf-panel:not([hidden]) :invalid' ) ) {
			show( panel.id.replace( 'tf-panel-', '' ) );
		}
	}, true );
	form.addEventListener( 'submit', function () {
		dirty = false;
	} );
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( dirty ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	/* -------------------------------------------------------- More colours */

	var add = document.getElementById( 'tf-add' );
	var next = all( '.tf-extra' ).length;
	add.addEventListener( 'click', function () {
		var tile = document.getElementById( 'tf-extra-tile' ).content.firstElementChild.cloneNode( true );
		all( '[name]', tile ).forEach( function ( input ) {
			input.name = input.name.replace( '__i__', next );
		} );
		next++;
		add.parentNode.insertBefore( tile, add );
		refresh();
		tile.querySelector( '.tf-extra-name' ).focus();
	} );
	root.addEventListener( 'click', function ( e ) {
		if ( e.target.classList.contains( 'tf-remove' ) ) {
			e.target.closest( '.tf-extra' ).remove();
			changed();
			refresh();
			add.focus();
		}
	} );
	document.getElementById( 'tf-copy' ).addEventListener( 'click', function () {
		var box = document.getElementById( 'tf-code' );
		box.select();
		document.execCommand( 'copy' );
		this.textContent = 'Copied';
	} );

	fit();
	refresh();
}() );
