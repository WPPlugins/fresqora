<?php
/**
 * Weekly email about content that needs a review.
 *
 * @package Fresqora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends a short list of overdue and upcoming reviews.
 */
class Fresqora_Digest {

	const CRON = 'fresqora_weekly_digest';

	/**
	 * Sends the digest according to the setting.
	 *
	 * @return int Number of emails sent.
	 */
	public static function send() {
		$mode = Fresqora_Settings::get( 'digest' );
		if ( 'admin' === $mode ) {
			$posts = self::due_posts( 0 );
			return ( $posts && self::mail( (string) get_option( 'admin_email' ), $posts ) ) ? 1 : 0;
		}
		if ( 'authors' !== $mode ) {
			return 0;
		}
		$sent    = 0;
		$authors = array();
		foreach ( self::due_posts( 0, 500 ) as $post ) {
			$authors[ (int) $post->post_author ][] = $post;
		}
		foreach ( $authors as $author_id => $posts ) {
			$user = get_userdata( $author_id );
			if ( $user && is_email( $user->user_email ) && user_can( $user, 'edit_posts' ) && self::mail( $user->user_email, $posts ) ) {
				++$sent;
			}
		}
		return $sent;
	}

	/**
	 * Posts that need a review or will soon.
	 *
	 * @param int $author Author ID or 0.
	 * @param int $limit  Maximum posts.
	 * @return WP_Post[]
	 */
	public static function due_posts( $author = 0, $limit = 50 ) {
		$stale = Fresqora_Scanner::query( 'stale', 1, $limit, $author );
		$soon  = Fresqora_Scanner::query( 'soon', 1, $limit, $author );
		return array_slice( array_merge( $stale['posts'], $soon['posts'] ), 0, $limit );
	}

	/**
	 * Sends one digest email.
	 *
	 * @param string    $to    Recipient.
	 * @param WP_Post[] $posts Posts.
	 * @return bool
	 */
	public static function mail( $to, array $posts ) {
		$statuses = Fresqora_Scanner::statuses();
		$lines    = array(
			__( 'These posts need a quick review to stay accurate:', 'fresqora' ),
			'',
		);
		foreach ( array_slice( $posts, 0, 25 ) as $post ) {
			$status  = (string) get_post_meta( $post->ID, '_fresqora_status', true );
			$lines[] = '- ' . html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) . ' (' . ( isset( $statuses[ $status ] ) ? $statuses[ $status ] : '' ) . ')';
			$lines[] = '  ' . get_edit_post_link( $post->ID, 'raw' );
		}
		if ( count( $posts ) > 25 ) {
			/* translators: %d: number of further posts. */
			$lines[] = sprintf( __( '…and %d more.', 'fresqora' ), count( $posts ) - 25 );
		}
		$lines[] = '';
		/* translators: %s: admin URL. */
		$lines[] = sprintf( __( 'See all content that needs a review: %s', 'fresqora' ), admin_url( 'admin.php?page=fresqora' ) );

		/* translators: 1: site name, 2: number of posts. */
		$subject = sprintf( _n( '[%1$s] %2$d post needs a review', '[%1$s] %2$d posts need a review', count( $posts ), 'fresqora' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), count( $posts ) );
		return wp_mail( $to, $subject, implode( "\n", $lines ) );
	}
}
