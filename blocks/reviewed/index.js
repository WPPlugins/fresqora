/**
 * "Last Reviewed" block: editor.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var SelectControl = wp.components.SelectControl;
	var Disabled = wp.components.Disabled;
	var ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType( 'fresqora/reviewed', {
		edit: function ( props ) {
			var a = props.attributes;
			var postId = props.context && props.context.postId;

			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Settings', 'fresqora' ) },
						el( TextControl, {
							label: __( 'Text before the review date', 'fresqora' ),
							placeholder: __( 'Last reviewed:', 'fresqora' ),
							value: a.reviewedText,
							onChange: function ( v ) {
								props.setAttributes( { reviewedText: v } );
							},
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} ),
						el( SelectControl, {
							label: __( 'When the content was never reviewed', 'fresqora' ),
							value: a.fallback,
							options: [
								{ label: __( 'Show the last updated date', 'fresqora' ), value: 'modified' },
								{ label: __( 'Show nothing', 'fresqora' ), value: 'hide' },
							],
							onChange: function ( v ) {
								props.setAttributes( { fallback: v } );
							},
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} ),
						'modified' === a.fallback && el( TextControl, {
							label: __( 'Text before the updated date', 'fresqora' ),
							placeholder: __( 'Last updated:', 'fresqora' ),
							value: a.updatedText,
							onChange: function ( v ) {
								props.setAttributes( { updatedText: v } );
							},
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} )
					)
				),
				postId
					? el( Disabled, null, el( ServerSideRender, { block: 'fresqora/reviewed', attributes: a, urlQueryArgs: { post_id: postId } } ) )
					: el( 'p', null, __( 'Last reviewed: the date appears here on posts and pages.', 'fresqora' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
}( window.wp ) );
