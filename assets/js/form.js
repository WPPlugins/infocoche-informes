/* global InfococheInformes */
( function () {
	'use strict';

	var T = InfococheInformes.i18n;

	function post( action, fields ) {
		var data = fields instanceof FormData ? fields : new FormData();
		if ( fields instanceof FormData ) { fields = {}; }
		data.append( 'action', 'infocoche_informes_' + action );
		Object.keys( fields ).forEach( function ( k ) {
			data.append( k, fields[ k ] );
		} );
		return fetch( InfococheInformes.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' } )
			.then( function ( r ) { return r.json(); } );
	}

	function show( box, state, message, url, title ) {
		box.className = 'ic-result ic-' + state;
		box.textContent = '';
		if ( title ) {
			var h = document.createElement( 'strong' );
			h.className = 'ic-result-title';
			h.textContent = title;
			box.appendChild( h );
		}
		box.appendChild( document.createTextNode( message || '' ) );
		if ( url ) {
			var a = document.createElement( 'a' );
			a.href = url;
			a.className = 'ic-download';
			a.textContent = T.download;
			box.appendChild( document.createElement( 'br' ) );
			box.appendChild( a );
		}
	}

	/* Spanish plates: show "1234 BCD" while typing, send it without spaces. */
	function formatPlate( input ) {
		input.addEventListener( 'input', function () {
			var v = input.value.toUpperCase().replace( /[^A-Z0-9]/g, '' );
			input.value = /^\d{4}[A-Z]{1,3}$/.test( v ) ? v.slice( 0, 4 ) + ' ' + v.slice( 4 ) : v;
		} );
	}

	function onSubmit( form ) {
		var btn = form.querySelector( '.ic-submit' );
		var out = form.querySelector( '.ic-result' );
		var plate = ( form.querySelector( '.ic-plate' ).value || '' ).replace( /[^A-Za-z0-9]/g, '' );
		var email = form.querySelector( '.ic-email' );
		var terms = form.querySelector( 'input[name=terms]' );

		if ( plate.length < 4 ) {
			show( out, 'err', T.plate );
			return;
		}
		var bad = Array.prototype.filter.call( form.querySelectorAll( 'input' ), function ( i ) {
			return 'hidden' !== i.type && ! i.closest( '[hidden]' ) && ! i.checkValidity();
		} );
		if ( bad.length ) {
			bad[ 0 ].reportValidity();
			return;
		}
		if ( terms && ! terms.checked ) {
			terms.reportValidity();
			return;
		}

		btn.disabled = true;
		form.classList.add( 'ic-busy' );
		show( out, 'info', T.working );

		var fd = new FormData( form );
		fd.set( 'plate', plate );
		fd.append( 'page_url', window.location.href.split( '#' )[ 0 ] );
		post( 'request', fd ).then( function ( res ) {
			var d = res && res.data ? res.data : {};
			if ( res && res.success && d.state === 'redirect' ) {
				show( out, 'info', T.redirect );
				window.location.href = d.url;
				return;
			}
			btn.disabled = false;
			form.classList.remove( 'ic-busy' );
			if ( res && res.success && ( d.state === 'ok' || d.state === 'queued' ) ) {
				show( out, 'ok', d.message, d.download_url, d.title );
			} else {
				show( out, 'err', d.message || T.error );
			}
		} ).catch( function () {
			btn.disabled = false;
			form.classList.remove( 'ic-busy' );
			show( out, 'err', T.error );
		} );
	}

	/* Back from Stripe: confirm the payment, then poll while the report is made. */
	function onReturn( box ) {
		var out = box.querySelector( '.ic-result' );
		var token = box.getAttribute( 'data-token' );
		var tries = 0;

		function done( d ) {
			box.classList.add( 'ic-done' );
			show( out, d.state === 'ok' ? 'ok' : 'err', d.message, d.download_url, d.title );
		}

		function handle( res ) {
			var d = res && res.data ? res.data : {};
			if ( ! res || ! res.success ) {
				return done( { state: 'error', message: d.message || T.error } );
			}
			if ( d.state === 'processing' && tries < 40 ) {
				tries++;
				show( out, 'info', T.confirming );
				return setTimeout( function () {
					post( 'status', { token: token } ).then( handle ).catch( function () { handle( null ); } );
				}, 2500 );
			}
			done( d.state === 'processing' ? { state: 'error', message: T.error } : d );
		}

		show( out, 'info', T.confirming );
		post( 'confirm', { token: token, session: box.getAttribute( 'data-session' ) || '' } )
			.then( handle )
			.catch( function () { handle( null ); } );

		// Clean the URL so a reload or a shared link doesn't show the return panel.
		if ( window.history && window.history.replaceState ) {
			window.history.replaceState( null, '', window.location.pathname );
		}
	}

	function init() {
		Array.prototype.forEach.call( document.querySelectorAll( '.ic-informes-form' ), function ( form ) {
			var plate = form.querySelector( '.ic-plate' );
			if ( plate ) {
				formatPlate( plate );
			}
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				onSubmit( form );
			} );
		} );
		Array.prototype.forEach.call( document.querySelectorAll( '.ic-return' ), onReturn );
		Array.prototype.forEach.call( document.querySelectorAll( '.ic-invoice-toggle' ), function ( cb ) {
			var box = cb.closest( 'form' ).querySelector( '.ic-billing' );
			function sync() {
				box.hidden = ! cb.checked;
				Array.prototype.forEach.call( box.querySelectorAll( '[data-ic-bill-required]' ), function ( i ) { i.required = cb.checked; } );
			}
			cb.addEventListener( 'change', sync );
			sync();
		} );
		Array.prototype.forEach.call( document.querySelectorAll( '.ic-billing:not([hidden]) [data-ic-bill-required]' ), function ( i ) { i.required = true; } );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
