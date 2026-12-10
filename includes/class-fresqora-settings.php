<?php
/**
 * Plugin settings.
 *
 * @package Fresqora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores the review schedule, scan scope, digest and uninstall settings in one option.
 */
class Fresqora_Settings {

	const OPTION = 'fresqora_settings';

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'post_types'          => array( 'post', 'page' ),
			'review_months'       => 12,
			'soon_days'           => 30,
			'relative_months'     => 6,
			'digest'              => 'none',
			'delete_on_uninstall' => false,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Review interval choices in months. 0 means the site default, -1 means evergreen.
	 *
	 * @return array
	 */
	public static function intervals() {
		return array(
			3  => __( 'Every 3 months', 'fresqora' ),
			6  => __( 'Every 6 months', 'fresqora' ),
			12 => __( 'Every 12 months', 'fresqora' ),
			24 => __( 'Every 2 years', 'fresqora' ),
		);
	}

	/**
	 * Digest choices.
	 *
	 * @return array
	 */
	public static function digests() {
		return array(
			'none'    => __( 'Do not send emails', 'fresqora' ),
			'admin'   => __( 'Weekly summary to the site admin email', 'fresqora' ),
			'authors' => __( 'Weekly email to each author about their own posts', 'fresqora' ),
		);
	}

	/**
	 * Public post types that can be checked.
	 *
	 * @return WP_Post_Type[]
	 */
	public static function available_post_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	/**
	 * Post types that are checked.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = array_values( array_intersect( (array) self::get( 'post_types' ), array_keys( self::available_post_types() ) ) );
		/**
		 * Filters the post types Fresqora checks.
		 *
		 * @param string[] $types Post type names.
		 */
		return (array) apply_filters( 'fresqora_post_types', $types ? $types : array( 'post' ) );
	}

	/**
	 * Sanitizes the settings form.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input  = is_array( $input ) ? $input : array();
		$types  = isset( $input['post_types'] ) && is_array( $input['post_types'] ) ? array_map( 'sanitize_key', $input['post_types'] ) : array();
		$types  = array_values( array_intersect( $types, array_keys( self::available_post_types() ) ) );
		$months = isset( $input['review_months'] ) && is_scalar( $input['review_months'] ) ? absint( $input['review_months'] ) : 12;
		$digest = isset( $input['digest'] ) && is_string( $input['digest'] ) ? sanitize_key( $input['digest'] ) : 'none';

		return array(
			'post_types'          => $types ? $types : array( 'post' ),
			'review_months'       => isset( self::intervals()[ $months ] ) ? $months : 12,
			'soon_days'           => isset( $input['soon_days'] ) && is_scalar( $input['soon_days'] ) ? min( 90, max( 1, absint( $input['soon_days'] ) ) ) : 30,
			'relative_months'     => isset( $input['relative_months'] ) && is_scalar( $input['relative_months'] ) ? min( 36, max( 1, absint( $input['relative_months'] ) ) ) : 6,
			'digest'              => isset( self::digests()[ $digest ] ) ? $digest : 'none',
			'delete_on_uninstall' => ! empty( $input['delete_on_uninstall'] ),
		);
	}
}
