<?php
/**
 * WP-CLI commands.
 *
 * @package Fresqora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks content freshness from the command line.
 */
class Fresqora_CLI {

	/**
	 * Checks all published content in scope.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fresqora scan
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function scan( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI command signature.
		$after = 0;
		do {
			$batch = Fresqora_Scanner::scan_batch( $after );
			$after = $batch['next'];
		} while ( ! $batch['done'] );
		delete_transient( 'fresqora_menu_count' );
		$summary = Fresqora_Scanner::summary();
		/* translators: 1: checked posts, 2: posts that need review, 3: posts to review soon. */
		WP_CLI::success( sprintf( __( 'Checked %1$d posts: %2$d need a review, %3$d should be reviewed soon.', 'fresqora' ), $summary['checked'], $summary['stale'], $summary['soon'] ) );
	}

	/**
	 * Lists content by freshness.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<status>]
	 * : stale, soon, fresh or all.
	 * ---
	 * default: stale
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp fresqora report --status=soon --format=csv
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function report( $args, $assoc_args ) {
		$status = isset( $assoc_args['status'] ) ? sanitize_key( $assoc_args['status'] ) : 'stale';
		$list   = Fresqora_Scanner::query( 'all' === $status ? '' : $status, 1, 1000 );
		$rows   = array();
		foreach ( $list['posts'] as $post ) {
			$issues = array_filter( (array) get_post_meta( $post->ID, '_fresqora_issues', true ), 'is_array' );
			$rows[] = array(
				'ID'       => $post->ID,
				'title'    => get_the_title( $post ),
				'status'   => get_post_meta( $post->ID, '_fresqora_status', true ),
				'score'    => (int) get_post_meta( $post->ID, '_fresqora_score', true ),
				'reviewed' => (string) get_post_meta( $post->ID, '_fresqora_reviewed', true ),
				'findings' => implode( ' | ', array_map( array( 'Fresqora_Analyzer', 'message' ), $issues ) ),
			);
		}
		WP_CLI\Utils\format_items( isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table', $rows, array( 'ID', 'title', 'status', 'score', 'reviewed', 'findings' ) );
	}

	/**
	 * Marks posts as reviewed today.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : One or more post IDs.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fresqora review 12 34
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function review( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI command signature.
		foreach ( $args as $id ) {
			if ( Fresqora_Scanner::mark_reviewed( absint( $id ) ) ) {
				/* translators: %d: post ID. */
				WP_CLI::log( sprintf( __( 'Marked post %d as reviewed.', 'fresqora' ), absint( $id ) ) );
			} else {
				/* translators: %d: post ID. */
				WP_CLI::warning( sprintf( __( 'Post %d is not published or not checked by Fresqora.', 'fresqora' ), absint( $id ) ) );
			}
		}
		delete_transient( 'fresqora_menu_count' );
	}
}
