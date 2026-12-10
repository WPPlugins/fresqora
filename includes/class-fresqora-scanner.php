<?php
/**
 * Stores analysis results, keeps them current and exposes them over REST.
 *
 * @package Fresqora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scans posts on save, in daily batches and on request.
 */
class Fresqora_Scanner {

	const BATCH = 50;

	const CRON = 'fresqora_daily_scan';

	/**
	 * Meta keys written by the scanner, removed on uninstall.
	 *
	 * @return string[]
	 */
	public static function result_keys() {
		return array( '_fresqora_score', '_fresqora_status', '_fresqora_issues', '_fresqora_due', '_fresqora_scanned' );
	}

	/**
	 * Meta keys set by editors.
	 *
	 * @return string[]
	 */
	public static function user_keys() {
		return array( '_fresqora_reviewed', '_fresqora_interval', '_fresqora_dismissed' );
	}

	/**
	 * Status labels.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'stale' => __( 'Needs review', 'fresqora' ),
			'soon'  => __( 'Review soon', 'fresqora' ),
			'fresh' => __( 'Fresh', 'fresqora' ),
		);
	}

	/**
	 * Registers the editor meta so the block editor can read and save it.
	 */
	public static function register_meta() {
		foreach ( Fresqora_Settings::post_types() as $type ) {
			$auth = function ( $allowed, $meta_key, $post_id ) {
				return current_user_can( 'edit_post', $post_id );
			};
			register_post_meta(
				$type,
				'_fresqora_interval',
				array(
					'type'              => 'integer',
					'single'            => true,
					'default'           => 0,
					'show_in_rest'      => true,
					'sanitize_callback' => array( __CLASS__, 'sanitize_interval' ),
					'auth_callback'     => $auth,
				)
			);
			register_post_meta(
				$type,
				'_fresqora_reviewed',
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'show_in_rest'      => true,
					'sanitize_callback' => array( __CLASS__, 'sanitize_date' ),
					'auth_callback'     => $auth,
				)
			);
		}
	}

	/**
	 * Keeps only valid intervals.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	public static function sanitize_interval( $value ) {
		$value = (int) $value;
		return ( -1 === $value || 0 === $value || isset( Fresqora_Settings::intervals()[ $value ] ) ) ? $value : 0;
	}

	/**
	 * Keeps only Y-m-d dates.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_date( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return $value;
		}
		return '';
	}

	/**
	 * Whether a post is in scope.
	 *
	 * @param WP_Post|null $post Post.
	 * @return bool
	 */
	public static function in_scope( $post ) {
		return $post instanceof WP_Post && 'publish' === $post->post_status && in_array( $post->post_type, Fresqora_Settings::post_types(), true );
	}

	/**
	 * Analyzes a post with its saved review data.
	 *
	 * @param WP_Post $post    Post.
	 * @param array   $changes Optional unsaved title, content and interval from the editor.
	 * @return array
	 */
	public static function analyze_post( WP_Post $post, array $changes = array() ) {
		return Fresqora_Analyzer::analyze(
			array(
				'title'     => isset( $changes['title'] ) ? $changes['title'] : $post->post_title,
				'content'   => isset( $changes['content'] ) ? $changes['content'] : $post->post_content,
				'modified'  => (int) get_post_timestamp( $post, 'modified' ),
				'reviewed'  => (string) get_post_meta( $post->ID, '_fresqora_reviewed', true ),
				'interval'  => isset( $changes['interval'] ) ? self::sanitize_interval( $changes['interval'] ) : (int) get_post_meta( $post->ID, '_fresqora_interval', true ),
				'dismissed' => (array) get_post_meta( $post->ID, '_fresqora_dismissed', true ),
			)
		);
	}

	/**
	 * Checks one post and stores the result.
	 *
	 * @param WP_Post|int $post Post.
	 * @return array|null
	 */
	public static function check_post( $post ) {
		$post = get_post( $post );
		if ( ! self::in_scope( $post ) ) {
			return null;
		}
		$result = self::analyze_post( $post );
		if ( get_post_meta( $post->ID, '_fresqora_status', true ) !== $result['status'] ) {
			delete_transient( 'fresqora_menu_count' );
		}
		update_post_meta( $post->ID, '_fresqora_score', $result['score'] );
		update_post_meta( $post->ID, '_fresqora_status', $result['status'] );
		update_post_meta( $post->ID, '_fresqora_issues', $result['issues'] );
		update_post_meta( $post->ID, '_fresqora_due', $result['due'] ? (int) $result['due'] : 0 );
		update_post_meta( $post->ID, '_fresqora_scanned', time() );
		return $result;
	}

	/**
	 * Removes stored results.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function forget( $post_id ) {
		if ( metadata_exists( 'post', $post_id, '_fresqora_status' ) ) {
			delete_transient( 'fresqora_menu_count' );
		}
		foreach ( self::result_keys() as $key ) {
			delete_post_meta( $post_id, $key );
		}
	}

	/**
	 * Re-checks a post when it is saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( self::in_scope( $post ) ) {
			self::check_post( $post );
		} else {
			self::forget( $post_id );
		}
	}

	/**
	 * Re-checks after review meta changes made through the editor.
	 *
	 * @param int    $meta_id  Meta ID.
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 */
	public static function on_meta_change( $meta_id, $post_id, $meta_key ) {
		if ( in_array( $meta_key, self::user_keys(), true ) ) {
			self::check_post( $post_id );
		}
	}

	/**
	 * Marks a post as reviewed today.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	public static function mark_reviewed( $post_id ) {
		update_post_meta( $post_id, '_fresqora_reviewed', current_time( 'Y-m-d' ) );
		return self::check_post( $post_id );
	}

	/**
	 * Ignores one finding on a post.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $signature Finding signature.
	 * @return array|null
	 */
	public static function dismiss( $post_id, $signature ) {
		$list   = array_filter( (array) get_post_meta( $post_id, '_fresqora_dismissed', true ), 'is_string' );
		$list[] = sanitize_text_field( $signature );
		update_post_meta( $post_id, '_fresqora_dismissed', array_values( array_unique( array_slice( $list, -100 ) ) ) );
		return self::check_post( $post_id );
	}

	/**
	 * Checks the next batch of published posts.
	 *
	 * @param int $after_id Last checked post ID, 0 to start.
	 * @return array Next cursor and whether the scan is done.
	 */
	public static function scan_batch( $after_id ) {
		global $wpdb;

		$types        = Fresqora_Settings::post_types();
		$placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$args         = array_merge( array( (int) $after_id ), $types, array( self::BATCH ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Resumable batch by ID; placeholders are generated for each post type.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_type IN ( {$placeholders} ) ORDER BY ID ASC LIMIT %d", $args ) );

		foreach ( $ids as $id ) {
			self::check_post( (int) $id );
		}
		$done = count( $ids ) < self::BATCH;
		if ( $done ) {
			update_option( 'fresqora_last_scan', time(), false );
		}
		return array(
			'next' => $ids ? (int) end( $ids ) : (int) $after_id,
			'done' => $done,
		);
	}

	/**
	 * Daily background scan, so review dates move from fresh to due without anyone saving a post.
	 *
	 * @param int $after_id Cursor when a scan continues.
	 */
	public static function cron( $after_id = 0 ) {
		$start = microtime( true );
		do {
			$batch    = self::scan_batch( (int) $after_id );
			$after_id = $batch['next'];
		} while ( ! $batch['done'] && microtime( true ) - $start < 20 );

		if ( ! $batch['done'] ) {
			wp_schedule_single_event( time() + 120, self::CRON . '_continue', array( (int) $after_id ) );
		}
	}

	/**
	 * Number of published posts in scope.
	 *
	 * @return int
	 */
	public static function total_posts() {
		$total = 0;
		foreach ( Fresqora_Settings::post_types() as $type ) {
			$counts = wp_count_posts( $type );
			$total += isset( $counts->publish ) ? (int) $counts->publish : 0;
		}
		return $total;
	}

	/**
	 * Count of checked posts per status.
	 *
	 * @return array
	 */
	public static function summary() {
		global $wpdb;

		$types        = Fresqora_Settings::post_types();
		$placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Aggregate over the plugin's own meta key; placeholders are generated for each post type.
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT m.meta_value AS status, COUNT(*) AS total FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_fresqora_status' AND p.post_status = 'publish' AND p.post_type IN ( {$placeholders} ) GROUP BY m.meta_value", $types ) );
		$counts = array_fill_keys( array_keys( self::statuses() ), 0 );
		foreach ( (array) $rows as $row ) {
			if ( isset( $counts[ $row->status ] ) ) {
				$counts[ $row->status ] = (int) $row->total;
			}
		}
		$counts['checked']   = array_sum( $counts );
		$counts['total']     = self::total_posts();
		$counts['last_scan'] = (int) get_option( 'fresqora_last_scan', 0 );
		return $counts;
	}

	/**
	 * Posts for the overview, lowest score first.
	 *
	 * @param string $status Status filter or empty for all.
	 * @param int    $page   Page number.
	 * @param int    $limit  Posts per page.
	 * @param int    $author Only posts of this author, 0 for all.
	 * @return array Posts and total.
	 */
	public static function query( $status = '', $page = 1, $limit = 20, $author = 0 ) {
		$args = array(
			'post_type'      => Fresqora_Settings::post_types(),
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'paged'          => max( 1, (int) $page ),
			'meta_key'       => '_fresqora_score', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin report on the plugin's own meta.
			'orderby'        => array(
				'meta_value_num' => 'ASC',
				'modified'       => 'ASC',
			),
			'no_found_rows'  => false,
		);
		if ( $status && isset( self::statuses()[ $status ] ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin report on the plugin's own meta.
			$args['meta_query'] = array(
				array(
					'key'   => '_fresqora_status',
					'value' => $status,
				),
			);
		}
		if ( $author ) {
			$args['author'] = (int) $author;
		}
		$query = new WP_Query( $args );
		return array(
			'posts' => $query->posts,
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * Adds labels and messages to an analysis for display.
	 *
	 * @param array $result Analysis.
	 * @return array
	 */
	public static function present( array $result ) {
		$labels = Fresqora_Analyzer::labels();
		$issues = array();
		foreach ( (array) $result['issues'] as $issue ) {
			if ( ! is_array( $issue ) || ! isset( $labels[ $issue['code'] ] ) ) {
				continue;
			}
			$issues[] = array(
				'code'        => $issue['code'],
				'label'       => $labels[ $issue['code'] ][0],
				'help'        => $labels[ $issue['code'] ][1],
				'message'     => Fresqora_Analyzer::message( $issue ),
				'snippet'     => isset( $issue['snippet'] ) ? (string) $issue['snippet'] : '',
				'value'       => isset( $issue['value'] ) ? $issue['value'] : '',
				'signature'   => Fresqora_Analyzer::signature( $issue ),
				'dismissible' => Fresqora_Analyzer::can_dismiss( $issue ),
			);
		}
		$statuses = self::statuses();
		return array(
			'score'       => (int) $result['score'],
			'status'      => $result['status'],
			'statusLabel' => $statuses[ $result['status'] ],
			'issues'      => $issues,
			'due'         => $result['due'] ? wp_date( get_option( 'date_format' ), (int) $result['due'] ) : '',
			'duePast'     => $result['due'] && (int) $result['due'] < time(),
			'baseline'    => $result['baseline'] ? wp_date( get_option( 'date_format' ), (int) $result['baseline'] ) : '',
			'year'        => (int) current_time( 'Y' ),
		);
	}

	/**
	 * Registers the REST routes.
	 */
	public static function register_rest() {
		$can_edit = function ( WP_REST_Request $request ) {
			return current_user_can( 'edit_post', (int) $request['id'] );
		};
		$id_arg   = array(
			'id' => array(
				'type'     => 'integer',
				'required' => true,
				'minimum'  => 1,
			),
		);

		register_rest_route(
			'fresqora/v1',
			'/analyze/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can_edit,
				'args'                => array_merge(
					$id_arg,
					array(
						'title'    => array( 'type' => 'string' ),
						'content'  => array( 'type' => 'string' ),
						'interval' => array( 'type' => 'integer' ),
					)
				),
				'callback'            => function ( WP_REST_Request $request ) {
					$post = get_post( (int) $request['id'] );
					if ( ! $post ) {
						return new WP_Error( 'fresqora_not_found', __( 'Post not found.', 'fresqora' ), array( 'status' => 404 ) );
					}
					$changes = array();
					foreach ( array( 'title', 'content' ) as $field ) {
						if ( is_string( $request[ $field ] ) ) {
							$changes[ $field ] = $request[ $field ];
						}
					}
					if ( null !== $request['interval'] ) {
						$changes['interval'] = (int) $request['interval'];
					}
					return rest_ensure_response( self::present( self::analyze_post( $post, $changes ) ) );
				},
			)
		);

		register_rest_route(
			'fresqora/v1',
			'/review/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can_edit,
				'args'                => $id_arg,
				'callback'            => function ( WP_REST_Request $request ) {
					$post = get_post( (int) $request['id'] );
					if ( ! $post ) {
						return new WP_Error( 'fresqora_not_found', __( 'Post not found.', 'fresqora' ), array( 'status' => 404 ) );
					}
					self::mark_reviewed( $post->ID );
					$data             = self::present( self::analyze_post( $post ) );
					$data['reviewed'] = (string) get_post_meta( $post->ID, '_fresqora_reviewed', true );
					return rest_ensure_response( $data );
				},
			)
		);

		register_rest_route(
			'fresqora/v1',
			'/dismiss/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can_edit,
				'args'                => array_merge(
					$id_arg,
					array(
						'signature' => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[a-z_]+:[A-Za-z0-9_-]{0,20}$',
						),
					)
				),
				'callback'            => function ( WP_REST_Request $request ) {
					$post = get_post( (int) $request['id'] );
					if ( ! $post ) {
						return new WP_Error( 'fresqora_not_found', __( 'Post not found.', 'fresqora' ), array( 'status' => 404 ) );
					}
					self::dismiss( $post->ID, $request['signature'] );
					return rest_ensure_response( self::present( self::analyze_post( $post ) ) );
				},
			)
		);

		register_rest_route(
			'fresqora/v1',
			'/scan',
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'edit_others_posts' );
				},
				'args'                => array(
					'after' => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
				),
				'callback'            => function ( WP_REST_Request $request ) {
					$batch            = self::scan_batch( (int) $request['after'] );
					$batch['summary'] = self::summary();
					return rest_ensure_response( $batch );
				},
			)
		);
	}
}
