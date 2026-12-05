/* global InfococheInformesAdmin, wp */
/**
 * Info Coche admin: background requests with step-by-step progress, batches,
 * "Conectar con mi cuenta" popup, live form preview, filters and small helpers.
 */
( function () {
	'use strict';

	var T = InfococheInformesAdmin.i18n;
	var FINAL = { OK: 1, ERROR: 1, CANCELLED: 1, PENDING: 1, AWAITING_PAYMENT: 1 };

	function $( sel, root ) { return ( root || document ).querySelector( sel ); }
	function $$( sel, root ) { return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) ); }
	function fmt( s ) {
		var args = Array.prototype.slice.call( arguments, 1 ), i = 0;
		return String( s ).replace( /%(\d\$)?[sd]/g, function ( m, pos ) {
			return pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
		} );
	}
	function sleep( ms ) { return new Promise( function ( r ) { setTimeout( r, ms ); } ); }

	function ajax( action, fields ) {
		var data = new FormData();
		data.append( 'action', 'infocoche_informes_' + action );
		data.append( '_ajax_nonce', InfococheInformesAdmin.nonce );
		Object.keys( fields || {} ).forEach( function ( k ) { data.append( k, fields[ k ] ); } );
		return fetch( InfococheInformesAdmin.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( r ) {
				if ( ! r || ! r.success ) {
					throw new Error( ( r && r.data && r.data.message ) || T.error );
				}
				return r.data;
			} );
	}

	function setCredits( n ) {
		if ( null === n || undefined === n ) { return; }
		$$( '.ic-pill-dark' ).forEach( function ( p ) {
			p.textContent = p.textContent.replace( /^[\d.]+/, String( n ) );
		} );
	}

	function showErr( box, msg ) {
		if ( ! box ) { return; }
		box.textContent = msg || '';
		box.hidden = ! msg;
	}

	/* -------------------------------------------------------------- */
	/* One report with its progress                                   */
	/* -------------------------------------------------------------- */

	var ICONS = {
		done: T.check,
		cur: '<svg class="ic-spin" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M12 3a9 9 0 1 1-9 9"/></svg>',
		err: T.alert,
		todo: '<i></i>'
	};

	function stepsFor( row, texts ) {
		var order = row.email ? [ 'dgt', 'pdf', 'email', 'done' ] : [ 'dgt', 'pdf' ];
		var stageIdx = { queued: 0, dgt: 0, pdf: 1, email: 2, done: order.length };
		var cur = row.stage in stageIdx ? stageIdx[ row.stage ] : 0;
		if ( 'OK' === row.status ) { cur = order.length; }
		var out = [];
		order.forEach( function ( key, i ) {
			var t = texts.steps[ key ];
			var title = 'email' === key ? fmt( t[ 0 ], row.email ) : t[ 0 ];
			var state = i < cur ? 'done' : ( i === cur ? 'cur' : 'todo' );
			var sub = state === 'done' ? t[ 2 ] : t[ 1 ];
			if ( 'queued' === row.stage && 0 === i ) { sub = texts.queued; }
			if ( 'ERROR' === row.status && i === Math.min( cur, order.length - 1 ) ) {
				state = 'err';
				sub = row.message;
			}
			if ( 'OK' === row.status && row.email && ! row.emailed && ( 'email' === key || 'done' === key ) ) {
				state = 'email' === key ? 'err' : 'todo';
				sub = 'email' === key ? ( row.mailInfo || texts.mailFailed ) : t[ 1 ];
			}
			if ( 'done' === key && 'done' === state ) {
				sub = fmt( t[ 2 ], 'wp_mail' === row.mailInfo ? texts.wp_mail : ( row.mailInfo || texts.wp_mail ) );
			}
			if ( 'email' === key && 'done' === state ) {
				sub = t[ 2 ];
			}
			out.push( { title: title, sub: sub, state: state } );
		} );
		return out;
	}

	function renderSteps( list, steps ) {
		list.innerHTML = '';
		steps.forEach( function ( s ) {
			var li = document.createElement( 'li' );
			li.className = 'is-' + s.state;
			li.innerHTML = '<span class="ic-step-dot">' + ICONS[ s.state === 'cur' ? 'cur' : s.state ] + '</span><div><strong></strong><small></small></div>';
			$( 'strong', li ).textContent = s.title;
			$( 'small', li ).textContent = s.sub || '';
			list.appendChild( li );
		} );
	}

	function initRequest( box ) {
		var texts = JSON.parse( box.getAttribute( 'data-texts' ) );
		var form = $( '.ic-reqform', box );
		var idle = $( '.ic-progress-idle', box );
		var run = $( '.ic-progress-run', box );
		var end = $( '.ic-progress-end', box );
		var err = $( '.ic-formerr', form );
		var btn = $( 'button[type=submit]', form );
		var timer = null;

		function finish( row ) {
			clearInterval( timer );
			btn.disabled = false;
			end.hidden = false;
			var msg = $( '.ic-progress-msg', box );
			var dl = $( '.ic-dl', box );
			if ( 'OK' === row.status ) {
				msg.textContent = row.email
					? ( row.emailed ? fmt( texts.mailed, row.name || row.email ) : texts.mailFailed )
					: texts.ready;
				end.className = 'ic-progress-end is-ok';
			} else {
				msg.textContent = texts.failed + ': ' + row.message;
				end.className = 'ic-progress-end is-err';
			}
			dl.hidden = ! row.download;
			dl.href = row.download || '#';
			$( '.ic-see', box ).href = row.detail;
		}

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			showErr( err, '' );
			var plate = form.plate.value.replace( /[^A-Za-z0-9]/g, '' ).toUpperCase();
			if ( plate.length < 4 ) {
				showErr( err, form.plate.closest( 'label' ).textContent.trim() + '?' );
				form.plate.focus();
				return;
			}
			btn.disabled = true;
			ajax( 'create', { plate: plate, name: form.elements.namedItem( 'name' ).value, email: form.email.value } ).then( function ( d ) {
				var id = d.ids[ 0 ];
				var start = Date.now();
				var row = { id: id, plate: plate, email: form.email.value.trim(), status: 'QUEUED', stage: 'queued' };
				idle.hidden = true;
				run.hidden = false;
				end.hidden = true;
				$( 'h2', run ).textContent = fmt( texts.title, plate );
				renderSteps( $( '.ic-steps', run ), stepsFor( row, texts ) );
				// Runs on the server; if this page closes it carries on.
				ajax( 'run', { id: id } ).catch( function () {} );
				var busy = false;
				timer = setInterval( function () {
					$( '.ic-elapsed', run ).textContent = fmt( T.elapsed, ( ( Date.now() - start ) / 1000 ).toFixed( 1 ).replace( '.', ',' ) );
					if ( busy ) { return; }
					busy = true;
					ajax( 'rows', { ids: id } ).then( function ( r ) {
						busy = false;
						var cur = r.rows[ 0 ];
						if ( ! cur ) { return; }
						setCredits( r.credits );
						renderSteps( $( '.ic-steps', run ), stepsFor( cur, texts ) );
						if ( ( 'OK' === cur.status || 'ERROR' === cur.status ) && 'PROCESSING' !== cur.status ) {
							finish( cur );
						}
					} ).catch( function () { busy = false; } );
				}, 700 );
			} ).catch( function ( ex ) {
				btn.disabled = false;
				showErr( err, ex.message );
			} );
		} );

		$( '.ic-again', box ).addEventListener( 'click', function () {
			form.reset();
			run.hidden = true;
			idle.hidden = false;
			form.plate.focus();
		} );
	}

	$$( '[data-ic-request]' ).forEach( initRequest );

	/* -------------------------------------------------------------- */
	/* Generate several (pending, failed, a batch)                    */
	/* -------------------------------------------------------------- */

	function runSequence( ids, onEach ) {
		var i = 0;
		function next() {
			if ( i >= ids.length ) { return Promise.resolve(); }
			var id = ids[ i++ ];
			return ajax( 'run', { id: id } ).then( function ( row ) {
				onEach( row, i );
			}, function () {
				onEach( null, i );
			} ).then( next );
		}
		return next();
	}

	$$( '[data-ic-runall]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var ids = b.getAttribute( 'data-ic-runall' ).split( ',' ).filter( Boolean );
			if ( ids.length > 1 && ! b.hasAttribute( 'data-ic-noconfirm' ) && ! window.confirm( fmt( T.confirmRun, ids.length ) ) ) {
				return;
			}
			b.disabled = true;
			b.classList.add( 'is-busy' );
			var label = b.textContent;
			b.textContent = fmt( T.reports, 0, ids.length );
			runSequence( ids, function ( row, n ) {
				b.textContent = fmt( T.reports, n, ids.length );
			} ).then( function () {
				b.textContent = label;
				window.location.reload();
			} );
		} );
	} );

	/* Batch ---------------------------------------------------------- */

	function parsePlates( text ) {
		var seen = {}, n = 0;
		text.split( /\r?\n/ ).forEach( function ( line ) {
			var p = ( line.split( /[,;\t]/ )[ 0 ] || '' ).replace( /[^A-Za-z0-9]/g, '' ).toUpperCase();
			if ( p.length >= 4 && p.length <= 17 && ! seen[ p ] ) { seen[ p ] = 1; n++; }
		} );
		return n;
	}

	$$( '[data-ic-bulk]' ).forEach( function ( wrap ) {
		var form = $( '.ic-bulkform', wrap );
		var ta = form.lines;
		var btn = $( 'button[type=submit]', form );
		var count = $( '.ic-bulk-count', wrap );
		var warn = $( '.ic-bulk-warn', wrap );
		var credits = wrap.getAttribute( 'data-credits' );
		var err = $( '.ic-formerr', form );

		function update() {
			var n = parsePlates( ta.value );
			count.textContent = n;
			btn.disabled = ! n;
			btn.textContent = fmt( btn.getAttribute( 'data-label' ), n );
			var over = credits !== '' && n > parseInt( credits, 10 );
			warn.hidden = ! over;
			warn.textContent = over ? ' · ' + fmt( T.reports, parseInt( credits, 10 ), n ) : '';
		}
		ta.addEventListener( 'input', update );
		update();

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			showErr( err, '' );
			btn.disabled = true;
			ajax( 'create', { lines: ta.value } ).then( function ( d ) {
				var live = $( '.ic-bulk-live', wrap );
				$( '.ic-bulk-idle', wrap ).hidden = true;
				live.hidden = false;
				$( '.ic-bulk-link', wrap ).href = d.list;
				var tbody = $( 'tbody', live );
				tbody.innerHTML = '';
				var rows = {};
				d.ids.forEach( function ( id ) {
					var tr = document.createElement( 'tr' );
					tr.innerHTML = '<td><span class="ic-plate"></span></td><td class="ic-client"></td><td class="ic-st"></td><td class="ic-right ic-act"></td>';
					tbody.appendChild( tr );
					rows[ id ] = tr;
				} );
				var done = 0;
				function paint( list ) {
					done = 0;
					list.forEach( function ( r ) {
						var tr = rows[ r.id ];
						if ( ! tr ) { return; }
						$( '.ic-plate', tr ).textContent = r.plate;
						$( '.ic-client', tr ).textContent = r.name || r.email || '';
						$( '.ic-st', tr ).innerHTML = r.badge;
						$( '.ic-act', tr ).innerHTML = r.download ? '<a class="ic-link" href="' + r.download + '">PDF</a>' : '';
						if ( FINAL[ r.status ] ) { done++; }
					} );
					$( '.ic-bulk-progress', wrap ).textContent = fmt( T.reports, done, d.ids.length );
					$( '.ic-bar i', wrap ).style.width = Math.round( done / d.ids.length * 100 ) + '%';
				}
				function refresh() {
					return ajax( 'rows', { ids: d.ids.join( ',' ) } ).then( function ( r ) {
						setCredits( r.credits );
						paint( r.rows );
					} );
				}
				refresh();
				var poll = setInterval( refresh, 2000 );
				// Two at a time: quicker, and gentle with the DGT.
				var queue = d.ids.slice();
				function worker() {
					var id = queue.shift();
					if ( ! id ) { return Promise.resolve(); }
					return ajax( 'run', { id: id } ).catch( function () {} ).then( worker );
				}
				Promise.all( [ worker(), worker() ] ).then( function () {
					clearInterval( poll );
					refresh();
					ta.value = '';
					update();
				} );
			} ).catch( function ( ex ) {
				btn.disabled = false;
				showErr( err, ex.message );
			} );
		} );
	} );

	/* -------------------------------------------------------------- */
	/* Conectar con mi cuenta de Info Coche                           */
	/* -------------------------------------------------------------- */

	$$( '[data-ic-connect]' ).forEach( function ( box ) {
		var go = $( '.ic-connect-go', box );
		var steps = $( '.ic-connect-steps', box );
		var err = $( '.ic-formerr', box );
		var popup = null, watch = null, got = false;

		function mark( step, state ) {
			var li = $( '[data-step="' + step + '"]', steps );
			li.className = 'is-' + state;
			$( '.ic-step-dot', li ).innerHTML = ICONS[ state ] || ICONS.todo;
		}
		function reset( msg ) {
			clearInterval( watch );
			go.disabled = false;
			steps.hidden = true;
			showErr( err, msg );
		}
		window.addEventListener( 'message', function ( e ) {
			if ( e.origin !== window.location.origin || ! e.data || ! e.data.icConnect ) { return; }
			got = true;
			clearInterval( watch );
			if ( 'ok' !== e.data.icConnect ) {
				reset( e.data.message );
				return;
			}
			mark( 'allow', 'done' );
			mark( 'link', 'done' );
			mark( 'read', 'cur' );
			ajax( 'health' ).then( function ( st ) {
				$( '.ic-connect-who', box ).textContent = st.email + ( null !== st.credits ? ' · ' + st.credits : '' );
				mark( 'read', 'done' );
				setTimeout( function () { window.location.href = box.getAttribute( 'data-next' ); }, 900 );
			} ).catch( function () {
				window.location.href = box.getAttribute( 'data-next' );
			} );
		} );
		go.addEventListener( 'click', function () {
			showErr( err, '' );
			var env = $( '.ic-connect-env:checked', box );
			var url = box.getAttribute( env && 'pre' === env.value ? 'data-url-pre' : 'data-url-prod' );
			var w = 520, h = 760;
			var left = window.screenX + Math.max( 0, ( window.outerWidth - w ) / 2 );
			var top = window.screenY + Math.max( 0, ( window.outerHeight - h ) / 2 );
			popup = window.open( url, 'icconnect', 'width=' + w + ',height=' + h + ',left=' + left + ',top=' + top );
			if ( ! popup ) {
				showErr( err, T.popup );
				return;
			}
			got = false;
			go.disabled = true;
			steps.hidden = false;
			[ 'open', 'allow', 'link', 'read' ].forEach( function ( s ) { mark( s, 'todo' ); } );
			mark( 'open', 'cur' );
			setTimeout( function () {
				if ( got ) { return; }
				mark( 'open', 'done' );
				mark( 'allow', 'cur' );
			}, 1200 );
			watch = setInterval( function () {
				if ( popup.closed && ! got ) {
					setTimeout( function () { if ( ! got ) { reset( T.closed ); } }, 600 );
					clearInterval( watch );
				}
			}, 500 );
		} );
	} );

	/* -------------------------------------------------------------- */
	/* Status pill                                                    */
	/* -------------------------------------------------------------- */

	$$( '.ic-js-health' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			b.classList.add( 'is-busy' );
			ajax( 'health' ).then( function () { window.location.reload(); } ).catch( function () { window.location.reload(); } );
		} );
	} );

	/* -------------------------------------------------------------- */
	/* Peticiones                                                     */
	/* -------------------------------------------------------------- */

	$$( '[data-ic-autosubmit]' ).forEach( function ( f ) {
		$$( '.ic-js-hide', f ).forEach( function ( b ) { b.hidden = true; } );
		$$( 'select', f ).forEach( function ( s ) { s.addEventListener( 'change', function () { f.submit(); } ); } );
		var q = $( 'input[type=search]', f ), t;
		if ( q ) {
			q.addEventListener( 'input', function () {
				clearTimeout( t );
				t = setTimeout( function () { f.submit(); }, 700 );
			} );
			if ( q.value ) {
				q.focus();
				q.setSelectionRange( q.value.length, q.value.length );
			}
		}
	} );

	$$( 'tr[data-href]' ).forEach( function ( tr ) {
		tr.addEventListener( 'click', function ( e ) {
			if ( e.target.closest( 'a,button' ) ) { return; }
			window.location.href = tr.getAttribute( 'data-href' );
		} );
	} );

	/* -------------------------------------------------------------- */
	/* Forms: show by payment mode, preview, logo, tags, mail          */
	/* -------------------------------------------------------------- */

	function syncShow() {
		var r = $( 'input[name="ic[payment_mode]"]:checked' );
		var mode = r ? r.value : '';
		$$( '[data-ic-show]' ).forEach( function ( el ) {
			el.hidden = r && el.getAttribute( 'data-ic-show' ).split( ',' ).indexOf( mode ) < 0;
		} );
	}
	$$( 'input[name="ic[payment_mode]"]' ).forEach( function ( r ) { r.addEventListener( 'change', syncShow ); } );
	syncShow();

	var frame = $( '[data-ic-preview-frame]' );
	if ( frame ) {
		var base = frame.getAttribute( 'src' ), pt;
		var refresh = function () {
			var p = [];
			$$( '[data-ic-preview]' ).forEach( function ( el ) {
				if ( 'radio' === el.type && ! el.checked ) { return; }
				var v = 'checkbox' === el.type ? ( el.checked ? '1' : '0' ) : el.value;
				p.push( encodeURIComponent( el.getAttribute( 'data-ic-preview' ) ) + '=' + encodeURIComponent( v ) );
			} );
			var m = $( 'input[name="ic[payment_mode]"]:checked' );
			if ( m ) { p.push( 'payment_mode=' + encodeURIComponent( m.value ) ); }
			frame.src = base + '&' + p.join( '&' );
		};
		$$( '[data-ic-preview], input[name="ic[payment_mode]"]' ).forEach( function ( el ) {
			el.addEventListener( 'input', function () { clearTimeout( pt ); pt = setTimeout( refresh, 350 ); } );
			el.addEventListener( 'change', function () { clearTimeout( pt ); pt = setTimeout( refresh, 100 ); } );
		} );
		$$( '[data-ic-device]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				$$( '[data-ic-device]' ).forEach( function ( x ) { x.classList.toggle( 'is-on', x === b ); } );
				$( '.ic-device' ).setAttribute( 'data-device', b.getAttribute( 'data-ic-device' ) );
			} );
		} );
	}

	$$( '[data-ic-logo]' ).forEach( function ( box ) {
		var id = $( 'input[type=hidden]', box ), pv = $( '.ic-logo-preview', box );
		var clear = $( '.ic-logo-clear', box ), media;
		$( '.ic-logo-pick', box ).addEventListener( 'click', function () {
			if ( ! window.wp || ! wp.media ) { return; }
			media = media || wp.media( { title: T.pickLogo, library: { type: 'image' }, multiple: false } );
			media.off( 'select' ).on( 'select', function () {
				var a = media.state().get( 'selection' ).first().toJSON();
				id.value = a.id;
				pv.innerHTML = '';
				var im = document.createElement( 'img' );
				im.src = ( a.sizes && a.sizes.medium ) ? a.sizes.medium.url : a.url;
				pv.appendChild( im );
				clear.hidden = false;
			} );
			media.open();
		} );
		clear.addEventListener( 'click', function () {
			id.value = 0;
			pv.innerHTML = '';
			clear.hidden = true;
		} );
	} );

	var lastField = $( '#ic-body' );
	[ '#ic-subject', '#ic-body', '#ic-footer' ].forEach( function ( s ) {
		var el = $( s );
		if ( el ) { el.addEventListener( 'focus', function () { lastField = el; } ); }
	} );
	$$( '[data-ic-tag]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var el = lastField, tag = b.getAttribute( 'data-ic-tag' );
			if ( ! el ) { return; }
			var a = el.selectionStart || el.value.length, z = el.selectionEnd || a;
			el.value = el.value.slice( 0, a ) + tag + el.value.slice( z );
			el.focus();
			el.selectionStart = el.selectionEnd = a + tag.length;
		} );
	} );

	$$( '[data-ic-mail]' ).forEach( function ( box ) {
		var own = $( '[data-ic-mail-own]', box );
		var key = $( '[data-ic-preset-key]', box );
		function sync() {
			var r = $( 'input[name="ic[smtp_on]"]:checked', box );
			own.hidden = ! r || '1' !== r.value;
			$( '[data-ic-google-hint]', box ).hidden = 'google' !== key.value;
		}
		$$( 'input[name="ic[smtp_on]"]', box ).forEach( function ( r ) { r.addEventListener( 'change', sync ); } );
		$$( '[data-ic-preset]', box ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				var p = JSON.parse( b.getAttribute( 'data-ic-preset' ) );
				$( '[data-ic-smtp=host]', box ).value = p.host;
				$( '[data-ic-smtp=port]', box ).value = p.port;
				$( '[data-ic-smtp=secure]', box ).value = p.secure;
				key.value = p.key;
				$$( '[data-ic-preset]', box ).forEach( function ( x ) { x.classList.toggle( 'is-on', x === b ); } );
				sync();
			} );
		} );
		$$( '[data-ic-smtp]', box ).forEach( function ( el ) {
			el.addEventListener( 'input', function () {
				key.value = 'other';
				$$( '[data-ic-preset]', box ).forEach( function ( x ) { x.classList.remove( 'is-on' ); } );
			} );
		} );
		sync();
	} );

	$$( '[data-ic-copy]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var txt = b.getAttribute( 'data-ic-copy' );
			var done = function () {
				var l = b.textContent;
				b.textContent = T.copied;
				setTimeout( function () { b.textContent = l; }, 1400 );
			};
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( txt ).then( done );
			} else {
				var ta = document.createElement( 'textarea' );
				ta.value = txt;
				document.body.appendChild( ta );
				ta.select();
				document.execCommand( 'copy' );
				ta.remove();
				done();
			}
		} );
	} );
}() );
