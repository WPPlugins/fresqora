/**
 * Fresqora admin: runs a full check in batches from the overview page.
 */
( function ( wp ) {
	'use strict';

	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;

	function init() {
		var wrap = document.querySelector( '.fresqora-scan' );
		if ( ! wrap ) {
			return;
		}
		var button = wrap.querySelector( '.fresqora-scan-start' );
		var progress = wrap.querySelector( '.fresqora-scan-progress' );
		var status = wrap.querySelector( '.fresqora-scan-status' );
		var total = parseInt( wrap.getAttribute( 'data-total' ), 10 ) || 0;

		function step( after ) {
			return wp.apiFetch( {
				path: '/fresqora/v1/scan',
				method: 'POST',
				data: { after: after },
			} ).then( function ( res ) {
				var checked = Math.min( total, res.summary.checked );
				progress.value = total ? Math.round( ( checked / total ) * 100 ) : 100;
				/* translators: 1: checked posts, 2: total posts. */
				status.textContent = sprintf( __( 'Checking… %1$d of %2$d', 'fresqora' ), checked, total );
				return res.done ? res : step( res.next );
			} );
		}

		button.addEventListener( 'click', function () {
			button.disabled = true;
			progress.hidden = false;
			progress.value = 0;
			status.textContent = __( 'Checking your content…', 'fresqora' );
			step( 0 ).then( function ( res ) {
				/* translators: 1: posts that need a review, 2: posts to review soon. */
				status.textContent = sprintf( __( 'Done. %1$d need a review, %2$d should be reviewed soon. Reloading…', 'fresqora' ), res.summary.stale, res.summary.soon );
				window.setTimeout( function () {
					window.location.reload();
				}, 1200 );
			} ).catch( function () {
				status.textContent = __( 'The check stopped because of an error. Please try again.', 'fresqora' );
				button.disabled = false;
			} );
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}( window.wp ) );
