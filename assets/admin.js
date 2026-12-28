/* Catalog Checkup: walks through the products in small batches. */
( function () {
	'use strict';
	var cfg = window.catalogcheckupData || {};
	var start = document.getElementById( 'catalogcheckup-start' );
	if ( ! start ) {
		return;
	}
	var stop = document.getElementById( 'catalogcheckup-stop' );
	var exportButton = document.getElementById( 'catalogcheckup-export' );
	var progress = document.getElementById( 'catalogcheckup-progress' );
	var meter = document.getElementById( 'catalogcheckup-meter' );
	var size = parseInt( cfg.batch, 10 ) || 20;
	var stopped = false;

	function post( data ) {
		var body = new URLSearchParams();
		body.append( 'nonce', cfg.nonce || '' );
		Object.keys( data ).forEach( function ( k ) {
			body.append( k, data[ k ] );
		} );
		return fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json();
			} )
			.catch( function () {
				// No connection, or an error page instead of an answer.
				throw new Error( cfg.failed );
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					throw new Error( ( json && json.data && json.data.message ) || cfg.failed );
				}
				return json.data;
			} );
	}

	function say( text ) {
		progress.textContent = text;
	}

	function number( n ) {
		var own = Array.from( cfg.digits || '0123456789' );
		return String( n ).replace( /[0-9]/g, function ( d ) {
			return own[ d ];
		} );
	}

	function format( tpl, a, b, c ) {
		return String( tpl ).replace( '%1$d', number( a ) ).replace( '%2$d', number( b ) ).replace( '%3$d', number( c ) );
	}

	function busy( on ) {
		start.disabled = on;
		start.hidden = on;
		stop.hidden = ! on;
		if ( exportButton ) {
			exportButton.hidden = on; // The report is not complete while a check is running.
		}
		meter.hidden = ! on;
		if ( on ) {
			stop.focus();
		}
	}

	function run( ids ) {
		var i = 0;
		var bad = 0;
		function next() {
			if ( stopped ) {
				say( cfg.stopped );
				window.location.reload();
				return;
			}
			if ( i >= ids.length ) {
				say( cfg.done );
				window.location.reload();
				return;
			}
			var chunk = ids.slice( i, i + size );
			var last = i + size >= ids.length;
			post( { action: 'catalogcheckup_batch', ids: chunk.join( ',' ), last: last ? '1' : '' } )
				.then( function ( d ) {
					bad += parseInt( d.bad, 10 ) || 0;
					i += chunk.length;
					meter.value = Math.round( 100 * i / ids.length );
					say( format( cfg.progress, i, ids.length, bad ) );
					next();
				} )
				.catch( function ( e ) {
					busy( false );
					say( e.message || cfg.failed );
				} );
		}
		next();
	}

	start.addEventListener( 'click', function () {
		stopped = false;
		meter.value = 0;
		busy( true );
		say( cfg.starting );
		post( { action: 'catalogcheckup_ids' } )
			.then( function ( d ) {
				var ids = d.ids || [];
				if ( ! ids.length ) {
					busy( false );
					say( cfg.none );
					return;
				}
				run( ids );
			} )
			.catch( function ( e ) {
				busy( false );
				say( e.message || cfg.failed );
			} );
	} );

	stop.addEventListener( 'click', function () {
		stopped = true;
		stop.disabled = true;
	} );

	document.addEventListener( 'click', function ( e ) {
		var again = e.target.closest( '.catalogcheckup-again' );
		if ( ! again ) {
			return;
		}
		e.preventDefault();
		again.disabled = true;
		post( { action: 'catalogcheckup_batch', ids: again.getAttribute( 'data-product' ) } )
			.then( function () {
				window.location.reload();
			} )
			.catch( function ( err ) {
				again.disabled = false;
				say( err.message || cfg.failed );
			} );
	} );
} )();
