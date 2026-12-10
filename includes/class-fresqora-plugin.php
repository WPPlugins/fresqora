<?php
/**
 * Plugin bootstrap.
 *
 * @package Fresqora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires the hooks of all parts of the plugin.
 */
class Fresqora_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Fresqora_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the instance.
	 *
	 * @return Fresqora_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Registers hooks.
	 */
	private function __construct() {
		add_action( 'init', array( 'Fresqora_Scanner', 'register_meta' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'rest_api_init', array( 'Fresqora_Scanner', 'register_rest' ) );
		add_action( 'save_post', array( 'Fresqora_Scanner', 'on_save' ), 20, 2 );
		add_action( 'updated_post_meta', array( 'Fresqora_Scanner', 'on_meta_change' ), 10, 3 );
		add_action( 'added_post_meta', array( 'Fresqora_Scanner', 'on_meta_change' ), 10, 3 );
		add_action( Fresqora_Scanner::CRON, array( 'Fresqora_Scanner', 'cron' ) );
		add_action( Fresqora_Scanner::CRON . '_continue', array( 'Fresqora_Scanner', 'cron' ) );
		add_action( Fresqora_Digest::CRON, array( 'Fresqora_Digest', 'send' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );

		if ( is_admin() ) {
			Fresqora_Admin::init();
		}
	}

	/**
	 * Activation: default settings and scheduled events.
	 */
	public static function activate() {
		if ( false === get_option( Fresqora_Settings::OPTION ) ) {
			add_option( Fresqora_Settings::OPTION, Fresqora_Settings::defaults() );
		}
		if ( ! wp_next_scheduled( Fresqora_Scanner::CRON ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'daily', Fresqora_Scanner::CRON );
		}
		if ( ! wp_next_scheduled( Fresqora_Digest::CRON ) ) {
			wp_schedule_event( strtotime( 'next monday 08:00' ), 'weekly', Fresqora_Digest::CRON );
		}
	}

	/**
	 * Deactivation: remove scheduled events.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( Fresqora_Scanner::CRON );
		wp_clear_scheduled_hook( Fresqora_Scanner::CRON . '_continue' );
		wp_clear_scheduled_hook( Fresqora_Digest::CRON );
	}

	/**
	 * Registers the "Last reviewed" block.
	 */
	public static function register_block() {
		wp_register_script( 'fresqora-reviewed-editor', FRESQORA_URL . 'blocks/reviewed/index.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ), FRESQORA_VERSION, true );
		wp_set_script_translations( 'fresqora-reviewed-editor', 'fresqora' );
		register_block_type( FRESQORA_DIR . 'blocks/reviewed' );
	}

	/**
	 * Loads the freshness panel in the block editor for checked post types.
	 */
	public static function editor_assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->post_type, Fresqora_Settings::post_types(), true ) ) {
			return;
		}
		wp_enqueue_script( 'fresqora-editor', FRESQORA_URL . 'assets/js/editor.js', array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n', 'wp-core-data' ), FRESQORA_VERSION, true );
		wp_set_script_translations( 'fresqora-editor', 'fresqora' );
		wp_enqueue_style( 'fresqora-editor', FRESQORA_URL . 'assets/css/editor.css', array(), FRESQORA_VERSION );

		$options = array(
			array(
				'value' => 0,
				/* translators: %s: default review interval, for example "Every 12 months". */
				'label' => sprintf( __( 'Site default (%s)', 'fresqora' ), Fresqora_Settings::intervals()[ (int) Fresqora_Settings::get( 'review_months' ) ] ),
			),
		);
		foreach ( Fresqora_Settings::intervals() as $months => $label ) {
			$options[] = array(
				'value' => $months,
				'label' => $label,
			);
		}
		$options[] = array(
			'value' => -1,
			'label' => __( 'Evergreen, no review reminders', 'fresqora' ),
		);
		wp_add_inline_script( 'fresqora-editor', 'window.fresqoraEditor = ' . wp_json_encode( array( 'intervals' => $options ) ) . ';', 'before' );
	}
}
