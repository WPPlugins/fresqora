<?php
/**
 * "Last Reviewed" block: front end.
 *
 * @package Fresqora
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$fresqora_post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
if ( ! $fresqora_post_id ) {
	return;
}

$fresqora_reviewed = Fresqora_Scanner::sanitize_date( (string) get_post_meta( $fresqora_post_id, '_fresqora_reviewed', true ) );
$fresqora_modified = (int) get_post_timestamp( $fresqora_post_id, 'modified' );
$fresqora_review_t = $fresqora_reviewed ? strtotime( $fresqora_reviewed . ' 12:00:00 UTC' ) : 0;

if ( $fresqora_review_t ) {
	$fresqora_text = '' !== trim( (string) $attributes['reviewedText'] ) ? $attributes['reviewedText'] : __( 'Last reviewed:', 'fresqora' );
	$fresqora_iso  = $fresqora_reviewed;
	$fresqora_date = wp_date( get_option( 'date_format' ), $fresqora_review_t, new DateTimeZone( 'UTC' ) );
	$fresqora_kind = 'is-reviewed';
} elseif ( 'modified' === $attributes['fallback'] && $fresqora_modified ) {
	$fresqora_text = '' !== trim( (string) $attributes['updatedText'] ) ? $attributes['updatedText'] : __( 'Last updated:', 'fresqora' );
	$fresqora_iso  = wp_date( 'c', $fresqora_modified );
	$fresqora_date = wp_date( get_option( 'date_format' ), $fresqora_modified );
	$fresqora_kind = 'is-updated';
} else {
	return;
}
?>
<p <?php echo get_block_wrapper_attributes( array( 'class' => $fresqora_kind ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<?php echo esc_html( $fresqora_text ); ?> <time datetime="<?php echo esc_attr( $fresqora_iso ); ?>"><?php echo esc_html( $fresqora_date ); ?></time>
</p>
