/* global austData, jQuery */
/**
 * Astartha Universal Slug Transliterator — admin UI.
 *
 * Runs bulk transliteration in sequential AJAX batches so that no PHP
 * execution-time limit is ever hit, regardless of the number of posts.
 */
( function ( $ ) {
	'use strict';

	var state = {
		postTotal:     0,
		termTotal:     0,
		postProcessed: 0,
		termProcessed: 0,
	};

	// ---- DOM refs (resolved after document-ready) ----------------------------
	var $btn, $wrap, $status, $bar, $detail;

	// ---- Helpers ---------------------------------------------------------------

	function ajax( action, data, success ) {
		$.post(
			austData.ajaxUrl,
			$.extend( { action: action, nonce: austData.nonce }, data ),
			function ( res ) {
				if ( ! res || ! res.success ) {
					showError( res && res.data ? res.data : austData.i18n.error );
					return;
				}
				success( res.data );
			}
		).fail( function () {
			showError( austData.i18n.error );
		} );
	}

	function updateBar() {
		var total     = state.postTotal + state.termTotal;
		var processed = state.postProcessed + state.termProcessed;
		var pct       = total > 0 ? Math.round( ( processed / total ) * 100 ) : 0;

		$bar.css( 'width', pct + '%' );
		$detail.text(
			processed + ' ' + austData.i18n.of + ' ' + total +
			'  (' + state.postProcessed + ' ' + austData.i18n.posts +
			', '  + state.termProcessed + ' ' + austData.i18n.terms + ')'
		);
	}

	function showError( message ) {
		$status.text( message ).css( 'color', '#d63638' );
		$btn.prop( 'disabled', false );
	}

	// ---- Processing stages ----------------------------------------------------

	function start() {
		$btn.prop( 'disabled', true );
		$wrap.show();
		$status.text( austData.i18n.counting ).css( 'color', '' );
		$bar.css( 'width', '0' );
		$detail.text( '' );

		ajax( 'aust_count', {}, function ( data ) {
			state.postTotal     = data.postCount;
			state.termTotal     = data.termCount;
			state.postProcessed = 0;
			state.termProcessed = 0;
			updateBar();
			processPosts( 0 );
		} );
	}

	function processPosts( offset ) {
		$status.text( austData.i18n.processing + ' ' + austData.i18n.posts + '\u2026' );

		ajax( 'aust_posts', { offset: offset }, function ( data ) {
			state.postProcessed += data.processed;
			updateBar();

			if ( data.done ) {
				processTerms( 0 );
			} else {
				processPosts( offset + austData.batchSize );
			}
		} );
	}

	function processTerms( offset ) {
		$status.text( austData.i18n.processing + ' ' + austData.i18n.terms + '\u2026' );

		ajax( 'aust_terms', { offset: offset }, function ( data ) {
			state.termProcessed += data.processed;
			updateBar();

			if ( data.done ) {
				finish();
			} else {
				processTerms( offset + austData.batchSize );
			}
		} );
	}

	function finish() {
		$status.text( austData.i18n.done ).css( 'color', '#00a32a' );
		$bar.css( 'width', '100%' );
		$btn.prop( 'disabled', false );
	}

	// ---- Init -----------------------------------------------------------------

	$( function () {
		$btn    = $( '#aust-start' );
		$wrap   = $( '#aust-progress-wrap' );
		$status = $( '#aust-status' );
		$bar    = $( '#aust-bar' );
		$detail = $( '#aust-detail' );

		$btn.on( 'click', start );
	} );

} )( jQuery );
