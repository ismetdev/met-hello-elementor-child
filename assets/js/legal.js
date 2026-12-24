/**
 * Legal document template: shows the print button, marks the current section in
 * "On this page", and closes the phone list after a pick. The page works without
 * this file; only the print button and the active marker need it.
 *
 * Plain IIFE, no jQuery.
 */
( function () {
	'use strict';

	var root = document.querySelector( '.met-legal' );
	if ( ! root ) {
		return;
	}

	/* ----- Print button ----- */
	var printBtn = root.querySelector( '.met-legal__print' );
	if ( printBtn ) {
		printBtn.hidden = false;
		printBtn.addEventListener( 'click', function () {
			window.print();
		} );
	}

	/* ----- Phone list: close after a pick ----- */
	var mtoc = root.querySelector( '.met-legal__mtoc' );
	if ( mtoc ) {
		mtoc.addEventListener( 'click', function ( event ) {
			if ( event.target.closest( 'a' ) ) {
				mtoc.removeAttribute( 'open' );
			}
		} );
	}

	/* ----- Current section in the desktop list ----- */
	var links = root.querySelectorAll( '.met-legal__toc a' );
	if ( ! links.length ) {
		return;
	}

	var items = [];
	Array.prototype.forEach.call( links, function ( link ) {
		var id = decodeURIComponent( link.getAttribute( 'href' ).slice( 1 ) );
		var heading = document.getElementById( id );
		if ( heading ) {
			items.push( { link: link, heading: heading } );
		}
	} );
	if ( ! items.length ) {
		return;
	}

	var bar = root.querySelector( '.met-legal__bar' );
	var current = -1;
	var ticking = false;

	function update() {
		ticking = false;
		var line = ( bar ? bar.getBoundingClientRect().bottom : 0 ) + 32;
		var active = 0;
		for ( var i = 0; i < items.length; i++ ) {
			if ( items[ i ].heading.getBoundingClientRect().top <= line ) {
				active = i;
			}
		}
		// At the very bottom the last heading may never reach the line.
		if ( window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2 ) {
			active = items.length - 1;
		}
		if ( active === current ) {
			return;
		}
		current = active;
		items.forEach( function ( item, index ) {
			item.link.setAttribute( 'aria-current', index === active ? 'true' : 'false' );
		} );
	}

	function request() {
		if ( ! ticking ) {
			ticking = true;
			window.requestAnimationFrame( update );
		}
	}

	window.addEventListener( 'scroll', request, { passive: true } );
	window.addEventListener( 'resize', request );
	update();
} )();
