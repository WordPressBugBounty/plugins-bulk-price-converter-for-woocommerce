/**
 * Bulk Price Converter - Admin JS
 *
 * The page sends one small request after the other, so big shops do not run into a time limit.
 *
 * @version 3.0.0
 * @since   3.0.0
 *
 * @author  WPFactory
 */

( function ( $, data ) {
	'use strict';

	var form      = document.getElementById( 'alg-wc-bpc-form' );
	var progress  = document.getElementById( 'alg-wc-bpc-progress' );
	var result    = document.getElementById( 'alg-wc-bpc-result' );
	var error     = document.getElementById( 'alg-wc-bpc-error' );
	var count     = document.getElementById( 'alg-wc-bpc-count' );
	var isWorking = false;
	var isStopped = false;
	var isWriting = false;
	var last      = null; // The request to repeat after a stop or a lost connection
	var timer     = null;
	var countNr   = 0;

	if ( ! progress ) {
		return;
	}

	function send( fields, source ) {
		var body = source ? new FormData( source ) : new FormData();
		body.set( 'action', 'alg_wc_bpc' );
		body.set( 'alg_wc_bpc_nonce', data.nonce );
		Object.keys( fields ).forEach( function ( key ) {
			body.set( key, fields[ key ] );
		} );
		return fetch( data.url, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( response ) {
			return response.json();
		} );
	}

	function showError( message ) {
		if ( error ) {
			error.textContent = message;
			if ( message ) {
				error.scrollIntoView( { block: 'center' } );
			}
		} else if ( message ) {
			window.alert( message );
		}
	}

	function showProgress( text, value ) {
		progress.hidden = false;
		progress.querySelector( 'p' ).textContent = text;
		progress.querySelector( 'progress' ).value = value;
	}

	function pause( text ) {
		isWorking = false;
		progress.querySelector( 'p' ).textContent = text;
		progress.querySelector( '.alg-wc-bpc-stop' ).hidden = true;
		progress.querySelector( '.alg-wc-bpc-resume' ).hidden = false;
	}

	function finish() {
		isWorking       = false;
		isWriting       = false;
		progress.hidden = true;
	}

	function run( fields, source ) {
		if ( isWorking ) {
			return;
		}
		isWorking = true;
		isStopped = false;
		showError( '' );
		result.innerHTML = '';
		progress.querySelector( '.alg-wc-bpc-stop' ).hidden = false;
		progress.querySelector( '.alg-wc-bpc-resume' ).hidden = true;
		showProgress( progress.querySelector( 'p' ).textContent, 0 );
		progress.scrollIntoView( { block: 'center' } );
		step( fields, source, 0 );
	}

	function step( fields, source, tries ) {
		last      = { fields: fields, source: source };
		isWriting = 'apply' === fields.do || 'undo' === fields.do || ( isWriting && 'step' === fields.do );
		send( fields, source ).then( function ( response ) {
			var info = response.data;
			if ( ! response.success ) {
				// Another request is still busy, for example the one before a reload
				if ( info && 'alg_wc_bpc_busy' === info.code && tries < 5 ) {
					window.setTimeout( function () {
						step( fields, source, tries + 1 );
					}, 2000 );
					return;
				}
				finish();
				showError( ( info && info.message ) || info );
				return;
			}
			if ( info.html ) {
				finish();
				if ( 'checked' !== info.status ) {
					hideForm();
				}
				result.innerHTML = info.html;
				$( document.body ).trigger( 'alg_wc_bpc_result', [ info ] );
				result.querySelector( '.alg-wc-bpc-result__title' ).focus( { preventScroll: true } );
				result.scrollIntoView( { block: 'start' } );
				return;
			}
			showProgress( info.text, info.progress );
			last = { fields: { do: 'step', run: info.id }, source: null };
			if ( isStopped ) {
				pause( data.stopped );
				return;
			}
			step( last.fields, null, 0 );
		} ).catch( function () {
			// "Apply" may have started before the connection was lost: go on with the next step
			if ( fields.run ) {
				last = { fields: { do: 'undo' === fields.do ? 'undo' : 'step', run: fields.run }, source: null };
			}
			pause( data.offline );
		} );
	}

	// After a change the form is gone: a second click must not change the prices again
	function hideForm() {
		document.querySelectorAll( '#alg-wc-bpc-form, .alg-wc-bpc-last, .alg-wc-bpc-saved, .alg-wc-bpc-planned' ).forEach( function ( element ) {
			element.hidden = true;
		} );
		if ( form ) {
			form.reset();
		}
	}

	function forget() {
		if ( ! isWorking && result.querySelector( '.is-checked' ) ) {
			result.innerHTML = ''; // The check no longer fits the form
		}
	}

	function getAction() {
		var checked = form.querySelector( '[name="alg_wc_bpc_action"]:checked' );
		return checked ? checked.value : '';
	}

	function showFields() {
		var action = getAction();
		form.querySelectorAll( '[data-for]' ).forEach( function ( element ) {
			element.hidden = -1 === element.getAttribute( 'data-for' ).split( ' ' ).indexOf( action );
		} );
	}

	function updateCount() {
		window.clearTimeout( timer );
		timer = window.setTimeout( function () {
			var nr = ++countNr;
			send( { do: 'count' }, form ).then( function ( response ) {
				if ( nr === countNr && response.success ) {
					count.textContent = response.data;
				}
			} ).catch( function () {} );
		}, 400 );
	}

	if ( form ) {
		// The arrow keys would change the last decimal only
		form.addEventListener( 'keydown', function ( event ) {
			if ( 'number' === event.target.type && ( 'ArrowUp' === event.key || 'ArrowDown' === event.key ) ) {
				event.preventDefault();
			}
		} );

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			run( { do: 'check' }, form );
		} );
		form.addEventListener( 'reset', function () {
			window.setTimeout( function () {
				$( form ).find( 'select[multiple]' ).val( null ).trigger( 'change' );
				showError( '' );
				showFields();
				updateCount();
				forget();
			} );
		} );
		// jQuery, because the lists with search send jQuery events only
		$( form ).on( 'change', function ( event ) {
			forget();
			if ( 'alg_wc_bpc_action' === event.target.name ) {
				showFields();
			} else {
				updateCount();
			}
		} );
		form.addEventListener( 'input', forget );
		showFields();
		updateCount();
	}

	function getRun( element ) {
		return element.closest( '[data-run]' ).getAttribute( 'data-run' );
	}

	function showRows( target, id, show, paged ) {
		target.setAttribute( 'aria-busy', 'true' );
		send( { do: 'rows', run: id, show: show, paged: paged } ).then( function ( response ) {
			target.removeAttribute( 'aria-busy' );
			if ( response.success ) {
				target.innerHTML = response.data;
			} else {
				showError( response.data );
			}
		} ).catch( function () {
			target.removeAttribute( 'aria-busy' );
		} );
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( 'button' );
		var rows;
		if ( ! button || ! button.closest( '.alg-wc-bpc' ) ) {
			return;
		}
		if ( button.classList.contains( 'alg-wc-bpc-apply' ) ) {
			run( { do: 'apply', run: getRun( button ) } );
		} else if ( button.classList.contains( 'alg-wc-bpc-undo' ) ) {
			if ( window.confirm( button.getAttribute( 'data-old' ) ? data.undoOld : data.undo ) ) {
				run( { do: 'undo', run: getRun( button ) } );
			}
		} else if ( button.classList.contains( 'alg-wc-bpc-continue' ) ) {
			isWriting = true;
			run( { do: 'step', run: getRun( button ) } );
		} else if ( button.classList.contains( 'alg-wc-bpc-stop' ) ) {
			isStopped = true;
			progress.querySelector( 'p' ).textContent = data.stopping;
		} else if ( button.classList.contains( 'alg-wc-bpc-resume' ) && last ) {
			run( last.fields, last.source );
		} else if ( button.classList.contains( 'alg-wc-bpc-see' ) ) {
			rows        = button.closest( '.alg-wc-bpc-change' ).querySelector( '.alg-wc-bpc-change__rows' );
			rows.hidden = ! rows.hidden;
			button.setAttribute( 'aria-expanded', rows.hidden ? 'false' : 'true' );
			if ( ! rows.hidden && ! rows.innerHTML ) {
				showRows( rows, getRun( button ), 'all', 1 );
			}
		} else if ( button.hasAttribute( 'data-paged' ) ) {
			rows = button.closest( '.alg-wc-bpc-rows' );
			showRows( rows.parentNode.classList.contains( 'alg-wc-bpc-change__rows' ) ? rows.parentNode : rows, getRun( button ), button.getAttribute( 'data-show' ), button.getAttribute( 'data-paged' ) );
		}
	} );

	window.addEventListener( 'beforeunload', function ( event ) {
		if ( isWorking && isWriting ) {
			event.preventDefault();
			event.returnValue = data.leave;
		}
	} );

	window.algWcBpcSend = send;

}( window.jQuery, window.algWcBpc ) );
