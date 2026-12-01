/* WP Connection admin helpers: confirmations, copy buttons, the app picker and dialogs. */
( function () {
	'use strict';

	document.addEventListener( 'click', function ( e ) {
		var el = e.target.closest( '[data-wpconn-confirm]' );
		if ( el && ! window.confirm( el.getAttribute( 'data-wpconn-confirm' ) ) ) {
			e.preventDefault();
			return;
		}

		el = e.target.closest( '[data-wpconn-copy]' );
		if ( el ) {
			var src = document.getElementById( el.getAttribute( 'data-wpconn-copy' ) );
			if ( src && navigator.clipboard ) {
				navigator.clipboard.writeText( 'value' in src ? src.value : src.textContent );
				el.textContent = 'Copied';
			}
			return;
		}

		el = e.target.closest( '[data-wpconn-select]' );
		if ( el && el.select ) {
			el.select();
			return;
		}

		el = e.target.closest( '[data-wpconn-close-dialog]' );
		if ( el ) {
			var dlg = document.getElementById( el.getAttribute( 'data-wpconn-close-dialog' ) );
			if ( dlg && dlg.close ) {
				dlg.close();
			}
		}
	} );

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( 'dialog[data-wpconn-autoopen]' ).forEach( function ( d ) {
			if ( d.showModal ) {
				d.showModal();
			}
		} );

		// Welcome screen: picking an app shows its next steps and enables Continue.
		var btn = document.getElementById( 'wpconn-continue' );
		if ( ! btn ) {
			return;
		}
		var names = {};
		try {
			names = JSON.parse( btn.getAttribute( 'data-wpconn-names' ) || '{}' );
		} catch ( err ) {}
		document.querySelectorAll( '.wpconn-pick input' ).forEach( function ( r ) {
			r.addEventListener( 'change', function () {
				document.querySelectorAll( '.wpconn-next-app' ).forEach( function ( d ) {
					d.hidden = d.getAttribute( 'data-app' ) !== r.value;
				} );
				var none = document.querySelector( '.wpconn-next-none' );
				if ( none ) {
					none.hidden = true;
				}
				btn.disabled = false;
				btn.textContent = 'Continue with ' + ( names[ r.value ] || r.value );
			} );
		} );
	} );
} )();
