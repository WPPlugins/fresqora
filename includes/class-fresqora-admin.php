<?php
/**
 * Admin screens: overview, settings, posts list column and dashboard widget.
 *
 * @package Fresqora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything editors see in wp-admin.
 */
class Fresqora_Admin {

	/**
	 * Registers admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_init', array( __CLASS__, 'list_columns' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_fresqora_review', array( __CLASS__, 'handle_review' ) );
		add_action( 'admin_post_fresqora_dismiss', array( __CLASS__, 'handle_dismiss' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FRESQORA_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Adds the menu pages.
	 */
	public static function menu() {
		$summary = get_transient( 'fresqora_menu_count' );
		if ( false === $summary ) {
			$summary = Fresqora_Scanner::summary()['stale'];
			set_transient( 'fresqora_menu_count', $summary, HOUR_IN_SECONDS );
		}
		$bubble = $summary ? ' <span class="awaiting-mod count-' . (int) $summary . '"><span class="pending-count" aria-hidden="true">' . esc_html( number_format_i18n( $summary ) ) . '</span><span class="screen-reader-text">' . esc_html(
			/* translators: %s: number of posts. */
			sprintf( _n( '%s post needs a review', '%s posts need a review', (int) $summary, 'fresqora' ), number_format_i18n( $summary ) )
		) . '</span></span>' : '';

		add_menu_page( __( 'Content Freshness', 'fresqora' ), __( 'Freshness', 'fresqora' ) . $bubble, 'edit_others_posts', 'fresqora', array( __CLASS__, 'overview_page' ), 'dashicons-update-alt', 26 );
		add_submenu_page( 'fresqora', __( 'Content Freshness', 'fresqora' ), __( 'Overview', 'fresqora' ), 'edit_others_posts', 'fresqora', array( __CLASS__, 'overview_page' ) );
		add_submenu_page( 'fresqora', __( 'Freshness Settings', 'fresqora' ), __( 'Settings', 'fresqora' ), 'manage_options', 'fresqora-settings', array( __CLASS__, 'settings_page' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=fresqora' ) ) . '">' . esc_html__( 'Overview', 'fresqora' ) . '</a>' );
		return $links;
	}

	/**
	 * Registers the settings option.
	 */
	public static function register_settings() {
		register_setting(
			'fresqora_settings',
			Fresqora_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => Fresqora_Settings::defaults(),
			)
		);
	}

	/**
	 * Sanitizes settings and refreshes results that depend on them.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$clean = Fresqora_Settings::sanitize( $input );
		delete_transient( 'fresqora_menu_count' );
		if ( ! wp_next_scheduled( Fresqora_Scanner::CRON . '_continue', array( 0 ) ) ) {
			wp_schedule_single_event( time() + 10, Fresqora_Scanner::CRON . '_continue', array( 0 ) );
		}
		return $clean;
	}

	/**
	 * Loads admin assets on the plugin screens.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		$ours   = false !== strpos( $hook, 'fresqora' ) || 'dashboard' === $hook || ( $screen && 'edit' === $screen->base && in_array( $screen->post_type, Fresqora_Settings::post_types(), true ) );
		if ( ! $ours ) {
			return;
		}
		wp_enqueue_style( 'fresqora-admin', FRESQORA_URL . 'assets/css/admin.css', array(), FRESQORA_VERSION );
		if ( 'toplevel_page_fresqora' === $hook ) {
			wp_enqueue_script( 'fresqora-admin', FRESQORA_URL . 'assets/js/admin.js', array( 'wp-api-fetch', 'wp-i18n' ), FRESQORA_VERSION, true );
			wp_set_script_translations( 'fresqora-admin', 'fresqora' );
		}
	}

	/**
	 * Status badge markup.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function badge( $status ) {
		$statuses = Fresqora_Scanner::statuses();
		if ( ! isset( $statuses[ $status ] ) ) {
			return '<span class="fresqora-badge is-none">' . esc_html__( 'Not checked', 'fresqora' ) . '</span>';
		}
		return '<span class="fresqora-badge is-' . esc_attr( $status ) . '">' . esc_html( $statuses[ $status ] ) . '</span>';
	}

	/**
	 * URL that marks a post as reviewed.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $redirect Where to go back to.
	 * @return string
	 */
	public static function review_url( $post_id, $redirect = '' ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'   => 'fresqora_review',
					'post'     => (int) $post_id,
					'redirect' => rawurlencode( $redirect ? $redirect : self::current_url() ),
				),
				admin_url( 'admin-post.php' )
			),
			'fresqora_review_' . (int) $post_id
		);
	}

	/**
	 * Current admin URL without plugin notices.
	 *
	 * @return string
	 */
	private static function current_url() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return remove_query_arg( array( 'fresqora_message', '_wpnonce' ), $uri ? $uri : admin_url( 'admin.php?page=fresqora' ) );
	}

	/**
	 * Safe redirect back after an action.
	 *
	 * @param string $message Message key.
	 */
	private static function redirect_back( $message ) {
		$target = isset( $_GET['redirect'] ) ? esc_url_raw( rawurldecode( sanitize_text_field( wp_unslash( $_GET['redirect'] ) ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified by the caller.
		$target = wp_validate_redirect( $target, admin_url( 'admin.php?page=fresqora' ) );
		wp_safe_redirect( add_query_arg( 'fresqora_message', $message, $target ) );
		exit;
	}

	/**
	 * Handles "Mark as reviewed".
	 */
	public static function handle_review() {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'fresqora_review_' . $post_id );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to review this content.', 'fresqora' ), 403 );
		}
		Fresqora_Scanner::mark_reviewed( $post_id );
		delete_transient( 'fresqora_menu_count' );
		self::redirect_back( 'reviewed' );
	}

	/**
	 * Handles ignoring a finding.
	 */
	public static function handle_dismiss() {
		$post_id   = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$signature = isset( $_GET['signature'] ) ? sanitize_text_field( wp_unslash( $_GET['signature'] ) ) : '';
		check_admin_referer( 'fresqora_dismiss_' . $post_id . '_' . $signature );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) || ! preg_match( '/^[a-z_]+:[A-Za-z0-9_-]{0,20}$/', $signature ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change this content.', 'fresqora' ), 403 );
		}
		Fresqora_Scanner::dismiss( $post_id, $signature );
		delete_transient( 'fresqora_menu_count' );
		self::redirect_back( 'dismissed' );
	}

	/**
	 * Confirmation notices after actions.
	 */
	public static function notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$message = isset( $_GET['fresqora_message'] ) ? sanitize_key( $_GET['fresqora_message'] ) : '';
		$texts   = array(
			'reviewed'  => __( 'Marked as reviewed today.', 'fresqora' ),
			'dismissed' => __( 'The finding will be ignored for this post.', 'fresqora' ),
		);
		if ( isset( $texts[ $message ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $texts[ $message ] ) . '</p></div>';
		}
	}

	/**
	 * Adds the freshness column to post lists.
	 */
	public static function list_columns() {
		foreach ( Fresqora_Settings::post_types() as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'add_column' ) );
			add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'column' ), 10, 2 );
			add_filter( "manage_edit-{$type}_sortable_columns", array( __CLASS__, 'sortable' ) );
		}
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'page_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'pre_get_posts', array( __CLASS__, 'sort_by_score' ) );
	}

	/**
	 * Column header.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function add_column( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			if ( 'date' === $key ) {
				$new['fresqora'] = __( 'Freshness', 'fresqora' );
			}
			$new[ $key ] = $label;
		}
		if ( ! isset( $new['fresqora'] ) ) {
			$new['fresqora'] = __( 'Freshness', 'fresqora' );
		}
		return $new;
	}

	/**
	 * Makes the column sortable.
	 *
	 * @param array $columns Sortable columns.
	 * @return array
	 */
	public static function sortable( $columns ) {
		$columns['fresqora'] = array( 'fresqora_score', false );
		return $columns;
	}

	/**
	 * Sorts the list by score when requested.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function sort_by_score( $query ) {
		if ( is_admin() && $query->is_main_query() && 'fresqora_score' === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', '_fresqora_score' );
			$query->set( 'orderby', 'meta_value_num' );
		}
	}

	/**
	 * Column content.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 */
	public static function column( $column, $post_id ) {
		if ( 'fresqora' !== $column ) {
			return;
		}
		if ( 'publish' !== get_post_status( $post_id ) ) {
			echo '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'Only published content is checked.', 'fresqora' ) . '</span>';
			return;
		}
		echo wp_kses_post( self::badge( (string) get_post_meta( $post_id, '_fresqora_status', true ) ) );
		$due = (int) get_post_meta( $post_id, '_fresqora_due', true );
		if ( $due ) {
			/* translators: %s: date. */
			$label = $due < time() ? __( 'Review was due on %s', 'fresqora' ) : __( 'Review by %s', 'fresqora' );
			echo '<br><span class="fresqora-muted">' . esc_html( sprintf( $label, wp_date( get_option( 'date_format' ), $due ) ) ) . '</span>';
		}
	}

	/**
	 * "Mark as reviewed" row action.
	 *
	 * @param array   $actions Actions.
	 * @param WP_Post $post    Post.
	 * @return array
	 */
	public static function row_actions( $actions, $post ) {
		if ( Fresqora_Scanner::in_scope( $post ) && current_user_can( 'edit_post', $post->ID ) ) {
			$actions['fresqora_review'] = '<a href="' . esc_url( self::review_url( $post->ID ) ) . '">' . esc_html__( 'Mark as reviewed', 'fresqora' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Dashboard widget.
	 */
	public static function dashboard() {
		if ( current_user_can( 'edit_posts' ) ) {
			wp_add_dashboard_widget( 'fresqora_dashboard', __( 'Content that needs a review', 'fresqora' ), array( __CLASS__, 'dashboard_widget' ) );
		}
	}

	/**
	 * Dashboard widget content.
	 */
	public static function dashboard_widget() {
		$author  = current_user_can( 'edit_others_posts' ) ? 0 : get_current_user_id();
		$list    = Fresqora_Scanner::query( 'stale', 1, 5, $author );
		$summary = Fresqora_Scanner::summary();
		echo '<ul class="fresqora-widget-counts">';
		foreach ( Fresqora_Scanner::statuses() as $key => $label ) {
			echo '<li class="is-' . esc_attr( $key ) . '"><strong>' . esc_html( number_format_i18n( $summary[ $key ] ) ) . '</strong> ' . esc_html( $label ) . '</li>';
		}
		echo '</ul>';
		if ( $list['posts'] ) {
			echo '<ul class="fresqora-widget-list">';
			foreach ( $list['posts'] as $post ) {
				$issues = array_filter( (array) get_post_meta( $post->ID, '_fresqora_issues', true ), 'is_array' );
				$first  = $issues ? Fresqora_Analyzer::message( reset( $issues ) ) : '';
				echo '<li><a href="' . esc_url( (string) get_edit_post_link( $post->ID ) ) . '">' . esc_html( get_the_title( $post ) ? get_the_title( $post ) : __( '(no title)', 'fresqora' ) ) . '</a>';
				if ( $first ) {
					echo '<br><span class="fresqora-muted">' . esc_html( $first ) . '</span>';
				}
				echo '</li>';
			}
			echo '</ul>';
		} else {
			echo '<p>' . esc_html__( 'Nothing needs a review right now. Nice work!', 'fresqora' ) . '</p>';
		}
		if ( current_user_can( 'edit_others_posts' ) ) {
			echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=fresqora' ) ) . '">' . esc_html__( 'Open the freshness overview', 'fresqora' ) . '</a></p>';
		}
	}

	/**
	 * Overview page.
	 */
	public static function overview_page() {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$summary  = Fresqora_Scanner::summary();
		$statuses = Fresqora_Scanner::statuses();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters and pagination.
		$status = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : 'stale';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		if ( 'all' !== $status && ! isset( $statuses[ $status ] ) ) {
			$status = 'stale';
		}
		$list  = Fresqora_Scanner::query( 'all' === $status ? '' : $status, $paged );
		$base  = admin_url( 'admin.php?page=fresqora' );
		$pages = (int) ceil( $list['total'] / 20 );
		?>
		<div class="wrap fresqora-wrap">
			<h1><?php esc_html_e( 'Content Freshness', 'fresqora' ); ?></h1>
			<p class="fresqora-lead"><?php esc_html_e( 'Fresqora reads your published content and finds what has quietly gone out of date: past years in titles, deadlines and events that have passed, "as of" phrases and reviews that are due. Fix the content, then mark it as reviewed.', 'fresqora' ); ?></p>

			<div class="fresqora-cards">
				<?php foreach ( $statuses as $key => $label ) : ?>
					<a class="fresqora-card is-<?php echo esc_attr( $key ); ?><?php echo $key === $status ? ' is-current' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'status', $key, $base ) ); ?>">
						<span class="fresqora-card-label"><?php echo esc_html( $label ); ?></span>
						<span class="fresqora-number"><?php echo esc_html( number_format_i18n( $summary[ $key ] ) ); ?></span>
					</a>
				<?php endforeach; ?>
				<div class="fresqora-card is-total">
					<span class="fresqora-card-label"><?php esc_html_e( 'Checked', 'fresqora' ); ?></span>
					<span class="fresqora-number"><?php echo esc_html( number_format_i18n( $summary['checked'] ) ); ?> / <?php echo esc_html( number_format_i18n( $summary['total'] ) ); ?></span>
				</div>
			</div>

			<div class="fresqora-scan" data-total="<?php echo esc_attr( $summary['total'] ); ?>">
				<button type="button" class="button button-primary fresqora-scan-start"><?php esc_html_e( 'Check all content now', 'fresqora' ); ?></button>
				<progress class="fresqora-scan-progress" max="100" value="0" hidden></progress>
				<span class="fresqora-scan-status" role="status" aria-live="polite">
					<?php
					if ( $summary['last_scan'] ) {
						/* translators: %s: date and time. */
						echo esc_html( sprintf( __( 'Last full check: %s. Content is also checked every day and whenever it is saved.', 'fresqora' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $summary['last_scan'] ) ) );
					}
					?>
				</span>
			</div>

			<ul class="subsubsub">
				<?php
				$tabs = array_merge( $statuses, array( 'all' => __( 'All checked', 'fresqora' ) ) );
				$i    = 0;
				foreach ( $tabs as $key => $label ) :
					++$i;
					?>
					<li><a href="<?php echo esc_url( add_query_arg( 'status', $key, $base ) ); ?>"<?php echo $key === $status ? ' class="current" aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a><?php echo $i < count( $tabs ) ? ' |' : ''; ?></li>
				<?php endforeach; ?>
			</ul>

			<?php if ( $list['posts'] ) : ?>
				<table class="widefat striped fresqora-results">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Content', 'fresqora' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'fresqora' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Score', 'fresqora' ); ?></th>
							<th scope="col"><?php esc_html_e( 'What to check', 'fresqora' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last reviewed', 'fresqora' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $list['posts'] as $post ) : ?>
							<?php
							$issues   = array_filter( (array) get_post_meta( $post->ID, '_fresqora_issues', true ), 'is_array' );
							$reviewed = (string) get_post_meta( $post->ID, '_fresqora_reviewed', true );
							$type     = get_post_type_object( $post->post_type );
							$labels   = Fresqora_Analyzer::labels();
							?>
							<tr>
								<td>
									<strong><a href="<?php echo esc_url( (string) get_edit_post_link( $post->ID ) ); ?>"><?php echo esc_html( get_the_title( $post ) ? get_the_title( $post ) : __( '(no title)', 'fresqora' ) ); ?></a></strong>
									<div class="fresqora-muted"><?php echo esc_html( $type ? $type->labels->singular_name : $post->post_type ); ?> · <a href="<?php echo esc_url( get_permalink( $post ) ); ?>"><?php esc_html_e( 'View', 'fresqora' ); ?></a></div>
									<div class="fresqora-row-actions"><a class="button button-small" href="<?php echo esc_url( self::review_url( $post->ID ) ); ?>"><?php esc_html_e( 'Mark as reviewed', 'fresqora' ); ?></a></div>
								</td>
								<td><?php echo wp_kses_post( self::badge( (string) get_post_meta( $post->ID, '_fresqora_status', true ) ) ); ?></td>
								<td><span class="fresqora-score"><?php echo esc_html( number_format_i18n( (int) get_post_meta( $post->ID, '_fresqora_score', true ) ) ); ?></span></td>
								<td>
									<?php if ( $issues ) : ?>
										<ul class="fresqora-issues">
											<?php foreach ( array_slice( $issues, 0, 6 ) as $issue ) : ?>
												<?php
												if ( ! isset( $labels[ $issue['code'] ] ) ) {
													continue;
												}
												?>
												<li class="is-<?php echo esc_attr( $issue['code'] ); ?>">
													<strong><?php echo esc_html( $labels[ $issue['code'] ][0] ); ?></strong> — <?php echo esc_html( Fresqora_Analyzer::message( $issue ) ); ?>
													<?php if ( ! empty( $issue['snippet'] ) && 'title_year' !== $issue['code'] ) : ?>
														<q class="fresqora-snippet"><?php echo esc_html( $issue['snippet'] ); ?></q>
													<?php endif; ?>
													<?php if ( Fresqora_Analyzer::can_dismiss( $issue ) ) : ?>
														<?php
														$signature = Fresqora_Analyzer::signature( $issue );
														$ignore    = wp_nonce_url(
															add_query_arg(
																array(
																	'action'    => 'fresqora_dismiss',
																	'post'      => $post->ID,
																	'signature' => rawurlencode( $signature ),
																	'redirect'  => rawurlencode( self::current_url() ),
																),
																admin_url( 'admin-post.php' )
															),
															'fresqora_dismiss_' . $post->ID . '_' . $signature
														);
														?>
														<a class="fresqora-ignore" href="<?php echo esc_url( $ignore ); ?>"><?php esc_html_e( 'Ignore', 'fresqora' ); ?><span class="screen-reader-text"> <?php echo esc_html( Fresqora_Analyzer::message( $issue ) ); ?></span></a>
													<?php endif; ?>
												</li>
											<?php endforeach; ?>
										</ul>
									<?php else : ?>
										<span class="fresqora-muted"><?php esc_html_e( 'Nothing found.', 'fresqora' ); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<?php
									if ( $reviewed ) {
										echo esc_html( Fresqora_Analyzer::format_label( $reviewed ) );
									} else {
										echo '<span class="fresqora-muted">' . esc_html__( 'Never', 'fresqora' ) . '</span>';
									}
									$due = (int) get_post_meta( $post->ID, '_fresqora_due', true );
									if ( $due ) {
										/* translators: %s: date. */
										$label = $due < time() ? __( 'Review was due on %s', 'fresqora' ) : __( 'Next review: %s', 'fresqora' );
										echo '<br><span class="fresqora-muted">' . esc_html( sprintf( $label, wp_date( get_option( 'date_format' ), $due ) ) ) . '</span>';
									}
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( $pages > 1 ) : ?>
					<div class="tablenav"><div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'    => add_query_arg( 'paged', '%#%' ),
									'format'  => '',
									'current' => $paged,
									'total'   => $pages,
								)
							)
						);
						?>
					</div></div>
				<?php endif; ?>
			<?php elseif ( ! $summary['checked'] ) : ?>
				<div class="fresqora-empty"><p><?php esc_html_e( 'Your content has not been checked yet. Click "Check all content now" to start. It runs in small batches and you can leave the page at any time.', 'fresqora' ); ?></p></div>
			<?php else : ?>
				<div class="fresqora-empty"><p><?php esc_html_e( 'Nothing in this list. Your content looks fresh!', 'fresqora' ); ?></p></div>
			<?php endif; ?>

			<p class="fresqora-muted fresqora-footnote"><?php esc_html_e( 'Fresqora looks for patterns in English and in the words your translation adds. It never changes your content by itself and sends nothing to external services.', 'fresqora' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Settings page.
	 */
	public static function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = Fresqora_Settings::all();
		?>
		<div class="wrap fresqora-wrap">
			<h1><?php esc_html_e( 'Freshness Settings', 'fresqora' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'fresqora_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Content to check', 'fresqora' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Content to check', 'fresqora' ); ?></legend>
								<?php foreach ( Fresqora_Settings::available_post_types() as $type ) : ?>
									<label class="fresqora-check"><input type="checkbox" name="<?php echo esc_attr( Fresqora_Settings::OPTION ); ?>[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) $s['post_types'], true ) ); ?>> <?php echo esc_html( $type->labels->name ); ?></label>
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="fresqora-months"><?php esc_html_e( 'Review content', 'fresqora' ); ?></label></th>
						<td>
							<select id="fresqora-months" name="<?php echo esc_attr( Fresqora_Settings::OPTION ); ?>[review_months]" aria-describedby="fresqora-months-help">
								<?php foreach ( Fresqora_Settings::intervals() as $months => $label ) : ?>
									<option value="<?php echo esc_attr( $months ); ?>" <?php selected( (int) $s['review_months'], $months ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description" id="fresqora-months-help"><?php esc_html_e( 'Counted from the last review, or from the last update when a post was never reviewed. Each post can use its own schedule or be marked as evergreen in the editor.', 'fresqora' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="fresqora-soon"><?php esc_html_e( 'Warn before a review is due', 'fresqora' ); ?></label></th>
						<td><input type="number" min="1" max="90" id="fresqora-soon" class="small-text" name="<?php echo esc_attr( Fresqora_Settings::OPTION ); ?>[soon_days]" value="<?php echo esc_attr( $s['soon_days'] ); ?>"> <?php esc_html_e( 'days', 'fresqora' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="fresqora-relative"><?php esc_html_e( 'Flag words like "currently" after', 'fresqora' ); ?></label></th>
						<td>
							<input type="number" min="1" max="36" id="fresqora-relative" class="small-text" name="<?php echo esc_attr( Fresqora_Settings::OPTION ); ?>[relative_months]" value="<?php echo esc_attr( $s['relative_months'] ); ?>" aria-describedby="fresqora-relative-help"> <?php esc_html_e( 'months', 'fresqora' ); ?>
							<p class="description" id="fresqora-relative-help"><?php esc_html_e( 'Time-relative phrases such as "this year", "coming soon" or "latest version" are only reported once the content is this old.', 'fresqora' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="fresqora-digest"><?php esc_html_e( 'Email reminders', 'fresqora' ); ?></label></th>
						<td>
							<select id="fresqora-digest" name="<?php echo esc_attr( Fresqora_Settings::OPTION ); ?>[digest]">
								<?php foreach ( Fresqora_Settings::digests() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['digest'], $key ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall', 'fresqora' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( Fresqora_Settings::OPTION ); ?>[delete_on_uninstall]" value="1" <?php checked( $s['delete_on_uninstall'] ); ?>> <?php esc_html_e( 'Also delete review dates and schedules when the plugin is deleted', 'fresqora' ); ?></label>
						<p class="description"><?php esc_html_e( 'Check results and settings are always removed. Review dates are kept by default so you do not lose your history.', 'fresqora' ); ?></p></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
