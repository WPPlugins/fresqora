/**
 * Fresqora: freshness panel in the block editor.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var useSelect = wp.data.useSelect;
	var useDispatch = wp.data.useDispatch;
	var Button = wp.components.Button;
	var SelectControl = wp.components.SelectControl;
	var Spinner = wp.components.Spinner;
	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	var settings = window.fresqoraEditor || { intervals: [] };

	if ( ! Panel ) {
		return;
	}

	function today() {
		var d = new Date();
		var pad = function ( n ) {
			return n < 10 ? '0' + n : String( n );
		};
		return d.getFullYear() + '-' + pad( d.getMonth() + 1 ) + '-' + pad( d.getDate() );
	}

	function FreshnessPanel() {
		var post = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			return {
				id: editor.getCurrentPostId(),
				type: editor.getCurrentPostType(),
				title: editor.getEditedPostAttribute( 'title' ) || '',
				content: editor.getEditedPostContent(),
				meta: editor.getEditedPostAttribute( 'meta' ) || {},
				status: editor.getEditedPostAttribute( 'status' ),
				saving: editor.isSavingPost(),
			};
		}, [] );
		var editPost = useDispatch( 'core/editor' ).editPost;
		var notices = useDispatch( 'core/notices' );
		var coreDispatch = useDispatch( 'core' );
		var persisted = useSelect( function ( select ) {
			return post.id ? select( 'core' ).getEntityRecord( 'postType', post.type, post.id ) : null;
		}, [ post.id, post.type ] );

		var state = useState( null );
		var result = state[ 0 ];
		var setResult = state[ 1 ];
		var busyState = useState( false );
		var busy = busyState[ 0 ];
		var setBusy = busyState[ 1 ];
		var errorState = useState( '' );
		var error = errorState[ 0 ];
		var setError = errorState[ 1 ];
		var timer = useRef( null );
		var interval = parseInt( post.meta._fresqora_interval, 10 ) || 0;
		var reviewed = post.meta._fresqora_reviewed || '';

		function analyze() {
			if ( ! post.id ) {
				return;
			}
			wp.apiFetch( {
				path: '/fresqora/v1/analyze/' + post.id,
				method: 'POST',
				data: { title: post.title, content: post.content, interval: interval },
			} ).then( function ( data ) {
				setResult( data );
				setError( '' );
			} ).catch( function () {
				setError( __( 'The freshness check could not run. Save the post and try again.', 'fresqora' ) );
			} );
		}

		useEffect( function () {
			clearTimeout( timer.current );
			timer.current = setTimeout( analyze, 1200 );
			return function () {
				clearTimeout( timer.current );
			};
		}, [ post.id, post.title, post.content, interval, reviewed ] );

		function markReviewed() {
			setBusy( true );
			wp.apiFetch( { path: '/fresqora/v1/review/' + post.id, method: 'POST' } ).then( function ( data ) {
				setResult( data );
				// Update the saved copy of the post so the editor does not show unsaved changes.
				if ( persisted && persisted.meta ) {
					var record = Object.assign( {}, persisted, { meta: Object.assign( {}, persisted.meta, { _fresqora_reviewed: data.reviewed || today() } ) } );
					coreDispatch.receiveEntityRecords( 'postType', post.type, [ record ] );
				}
				notices.createNotice( 'success', __( 'Marked as reviewed today.', 'fresqora' ), { type: 'snackbar' } );
			} ).catch( function () {
				notices.createNotice( 'error', __( 'Could not mark the post as reviewed.', 'fresqora' ), { type: 'snackbar' } );
			} ).finally( function () {
				setBusy( false );
			} );
		}

		function dismiss( issue ) {
			wp.apiFetch( {
				path: '/fresqora/v1/dismiss/' + post.id,
				method: 'POST',
				data: { signature: issue.signature },
			} ).then( function () {
				analyze();
			} );
		}

		function fixYear( issue ) {
			var updated = post.title.split( String( issue.value ) ).join( String( result.year ) );
			editPost( { title: updated } );
			notices.createNotice( 'info', __( 'Year updated in the title. Check that the content is current too, then save.', 'fresqora' ), { type: 'snackbar' } );
		}

		var published = 'publish' === post.status;
		var children = [];

		if ( error ) {
			children.push( el( 'p', { key: 'err', className: 'fresqora-panel__error' }, error ) );
		} else if ( ! result ) {
			children.push( el( Spinner, { key: 'spin' } ) );
		} else {
			children.push(
				el(
					'div',
					{ key: 'head', className: 'fresqora-panel__head' },
					el( 'span', { className: 'fresqora-badge is-' + result.status }, result.statusLabel ),
					el( 'span', { className: 'fresqora-panel__score' }, sprintf( /* translators: %d: freshness score from 0 to 100. */ __( 'Score %d / 100', 'fresqora' ), result.score ) )
				)
			);
			if ( result.due ) {
				children.push( el( 'p', { key: 'due', className: 'fresqora-panel__muted' }, result.duePast ? sprintf( /* translators: %s: date. */ __( 'Review was due on %s', 'fresqora' ), result.due ) : sprintf( /* translators: %s: date. */ __( 'Next review: %s', 'fresqora' ), result.due ) ) );
			}
			if ( result.issues.length ) {
				children.push(
					el(
						'ul',
						{ key: 'list', className: 'fresqora-panel__issues' },
						result.issues.map( function ( issue, i ) {
							return el(
								'li',
								{ key: i, className: 'is-' + issue.code },
								el( 'strong', null, issue.label ),
								el( 'span', null, issue.message ),
								issue.snippet && 'title_year' !== issue.code ? el( 'q', null, issue.snippet ) : null,
								el( 'span', { className: 'fresqora-panel__help' }, issue.help ),
								el(
									'span',
									{ className: 'fresqora-panel__actions' },
									'title_year' === issue.code ? el( Button, { variant: 'secondary', size: 'small', onClick: function () {
										fixYear( issue );
									} }, sprintf( /* translators: 1: old year, 2: current year. */ __( 'Change %1$s to %2$s in the title', 'fresqora' ), issue.value, result.year ) ) : null,
									issue.dismissible && published ? el( Button, { variant: 'link', onClick: function () {
										dismiss( issue );
									} }, __( 'Ignore', 'fresqora' ) ) : null
								)
							);
						} )
					)
				);
			} else {
				children.push( el( 'p', { key: 'none' }, __( 'Nothing looks out of date.', 'fresqora' ) ) );
			}
		}

		children.push(
			el( SelectControl, {
				key: 'interval',
				label: __( 'Review this content', 'fresqora' ),
				value: String( interval ),
				options: settings.intervals.map( function ( o ) {
					return { label: o.label, value: String( o.value ) };
				} ),
				onChange: function ( v ) {
					editPost( { meta: { _fresqora_interval: parseInt( v, 10 ) } } );
				},
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} )
		);

		if ( published ) {
			children.push(
				el(
					'div',
					{ key: 'review', className: 'fresqora-panel__review' },
					el( Button, { variant: 'primary', isBusy: busy, disabled: busy || post.saving, onClick: markReviewed }, __( 'Mark as reviewed', 'fresqora' ) ),
					el( 'p', { className: 'fresqora-panel__muted' }, result && result.baseline ? sprintf( /* translators: %s: date. */ __( 'Review clock started on %s.', 'fresqora' ), result.baseline ) : __( 'Not reviewed yet.', 'fresqora' ) )
				)
			);
		} else {
			children.push( el( 'p', { key: 'draft', className: 'fresqora-panel__muted' }, __( 'Reviews and reminders start once the content is published.', 'fresqora' ) ) );
		}

		return el( Panel, { name: 'fresqora-freshness', title: __( 'Content freshness', 'fresqora' ), className: 'fresqora-panel' }, children );
	}

	wp.plugins.registerPlugin( 'fresqora', { render: FreshnessPanel, icon: 'update-alt' } );
}( window.wp ) );
