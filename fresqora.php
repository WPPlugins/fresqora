<?php
/**
 * Plugin Name:       Fresqora – Outdated Content Finder & Content Audit
 * Plugin URI:        https://wordpress.org/plugins/fresqora/
 * Description:       Find outdated content before your readers do: past years in titles, expired dates, stale "as of" phrases and overdue reviews, with a review workflow, an editor panel and a "Last reviewed" block.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Muhammad Mujahid Sarfraz
 * Author URI:        https://profiles.wordpress.org/mujahidwp/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fresqora
 *
 * @package Fresqora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FRESQORA_VERSION', '1.0.0' );
define( 'FRESQORA_FILE', __FILE__ );
define( 'FRESQORA_DIR', plugin_dir_path( __FILE__ ) );
define( 'FRESQORA_URL', plugin_dir_url( __FILE__ ) );

require_once FRESQORA_DIR . 'includes/class-fresqora-settings.php';
require_once FRESQORA_DIR . 'includes/class-fresqora-analyzer.php';
require_once FRESQORA_DIR . 'includes/class-fresqora-scanner.php';
require_once FRESQORA_DIR . 'includes/class-fresqora-digest.php';
require_once FRESQORA_DIR . 'includes/class-fresqora-admin.php';
require_once FRESQORA_DIR . 'includes/class-fresqora-plugin.php';

register_activation_hook( __FILE__, array( 'Fresqora_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Fresqora_Plugin', 'deactivate' ) );

Fresqora_Plugin::instance();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once FRESQORA_DIR . 'includes/class-fresqora-cli.php';
	WP_CLI::add_command( 'fresqora', 'Fresqora_CLI' );
}
