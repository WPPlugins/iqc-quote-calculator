/**
 * Copy buttons beside the shortcodes on the Calculators screen.
 */
( function () {
	'use strict';

	var text = window.iqcquoteAdmin || { copy: 'Copy', copied: 'Copied' };

	function confirmCopy( button ) {
		button.textContent = text.copied;

		window.setTimeout( function () {
			button.textContent = text.copy;
		}, 2000 );
	}

	document.addEventListener( 'click', function ( event ) {
		var target = event.target;
		var field;

		// Clicking the shortcode itself selects all of it, ready for a manual copy.
		if ( target && target.classList && target.classList.contains( 'iqcquote-shortcode' ) ) {
			target.select();
			return;
		}

		if ( ! target || ! target.classList || ! target.classList.contains( 'iqcquote-copy' ) ) {
			return;
		}

		field = document.getElementById( target.getAttribute( 'data-iqcquote-copy' ) );

		if ( ! field ) {
			return;
		}

		// The clipboard API needs HTTPS; plenty of admin areas still run without it.
		if ( window.navigator.clipboard && window.isSecureContext ) {
			window.navigator.clipboard.writeText( field.value ).then( function () {
				confirmCopy( target );
			} );
			return;
		}

		field.select();

		if ( document.execCommand( 'copy' ) ) {
			confirmCopy( target );
		}
	} );
} )();
