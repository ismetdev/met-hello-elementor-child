/**
 * "Media details" box on the Post edit screen: choose a PDF from the Media Library.
 * Plain script, uses the media modal that wp_enqueue_media() provides.
 */
( function ( $ ) {
	'use strict';

	var pick = document.getElementById( 'met_release_pdf_pick' );
	var clear = document.getElementById( 'met_release_pdf_clear' );
	var field = document.getElementById( 'met_release_pdf' );
	var label = document.getElementById( 'met_release_pdf_name' );
	var frame = null;

	if ( ! pick || ! field || ! label || ! window.wp || ! wp.media ) {
		return;
	}

	pick.addEventListener( 'click', function () {
		if ( ! frame ) {
			frame = wp.media( {
				title: pick.getAttribute( 'data-title' ),
				button: { text: pick.getAttribute( 'data-button' ) },
				library: { type: 'application/pdf' },
				multiple: false
			} );
			frame.on( 'select', function () {
				var file = frame.state().get( 'selection' ).first().toJSON();
				field.value = file.id;
				label.textContent = file.filename || file.title;
				if ( clear ) {
					clear.hidden = false;
				}
			} );
		}
		frame.open();
	} );

	if ( clear ) {
		clear.addEventListener( 'click', function () {
			field.value = '';
			label.textContent = pick.getAttribute( 'data-none' );
			clear.hidden = true;
		} );
	}
}( window.jQuery ) );
