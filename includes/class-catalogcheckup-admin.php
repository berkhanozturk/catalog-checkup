<?php
/**
 * Admin screen: WooCommerce → Catalog Checkup.
 *
 * @package CatalogCheckup
 */

defined( 'ABSPATH' ) || exit;

/**
 * The report screen and its AJAX handlers.
 */
class CATALOGCHECKUP_Admin {

	/** Admin page slug. */
	const PAGE = 'catalog-checkup';

	/** Products checked per request. */
	const BATCH = 20;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_catalogcheckup_ids', array( __CLASS__, 'ajax_ids' ) );
		add_action( 'wp_ajax_catalogcheckup_batch', array( __CLASS__, 'ajax_batch' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CATALOGCHECKUP_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menu item under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Catalog Checkup', 'catalog-checkup' ),
			__( 'Catalog Checkup', 'catalog-checkup' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * "Open" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Open', 'catalog-checkup' ) . '</a>' );
		return $links;
	}

	/**
	 * Styles and script, only on this screen.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'catalogcheckup-admin', CATALOGCHECKUP_URL . 'assets/admin.css', array(), CATALOGCHECKUP_VERSION );
		wp_enqueue_script( 'catalogcheckup-admin', CATALOGCHECKUP_URL . 'assets/admin.js', array(), CATALOGCHECKUP_VERSION, true );
		wp_localize_script(
			'catalogcheckup-admin',
			'catalogcheckupData',
			array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'catalogcheckup_checkup' ),
				'batch'    => self::BATCH,
				'starting' => __( 'Getting the list of products…', 'catalog-checkup' ),
				/* translators: 1: products checked so far, 2: all products, 3: products with problems or warnings. */
				'progress' => __( 'Checked %1$d of %2$d products. Needs attention: %3$d.', 'catalog-checkup' ),
				'done'     => __( 'Done. Loading the report…', 'catalog-checkup' ),
				'stopped'  => __( 'Stopped. The products checked so far are in the report below (refresh the page).', 'catalog-checkup' ),
				'none'     => __( 'There are no published products to check.', 'catalog-checkup' ),
				'failed'   => __( 'The check could not continue. Please refresh the page and try again.', 'catalog-checkup' ),
			)
		);
	}

	/**
	 * The report.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$show  = isset( $_GET['show'] ) && in_array( $_GET['show'], array( 'all', 'error', 'warn' ), true ) ? sanitize_key( $_GET['show'] ) : 'problems';
		$issue = isset( $_GET['issue'] ) ? sanitize_key( $_GET['issue'] ) : '';
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$codes = CATALOGCHECKUP_Rules::codes();
		if ( ! isset( $codes[ $issue ] ) ) {
			$issue = '';
		}
		$base = admin_url( 'admin.php?page=' . self::PAGE );
		$run  = get_option( CATALOGCHECKUP_Check::RUN_OPTION, array() );

		$checked = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				'meta_key'       => CATALOGCHECKUP_Check::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		$counts  = array(
			'error' => 0,
			'warn'  => 0,
			'ok'    => 0,
		);
		$by_code = array_fill_keys( array_keys( $codes ), 0 );
		$rows    = array();
		$rank    = array(
			'error' => 0,
			'warn'  => 1,
			'ok'    => 2,
		);
		update_postmeta_cache( $checked );
		foreach ( $checked as $pid ) {
			$r = get_post_meta( $pid, CATALOGCHECKUP_Check::META, true );
			if ( ! is_array( $r ) || ! isset( $r['status'], $rank[ $r['status'] ] ) ) {
				continue;
			}
			++$counts[ $r['status'] ];
			$has = array();
			foreach ( (array) $r['issues'] as $i ) {
				if ( isset( $by_code[ $i[0] ] ) && ! isset( $has[ $i[0] ] ) ) {
					++$by_code[ $i[0] ];
					$has[ $i[0] ] = true;
				}
			}
			if ( '' !== $issue ) {
				$keep = isset( $has[ $issue ] );
			} else {
				$keep = 'all' === $show || $show === $r['status'] || ( 'problems' === $show && 'ok' !== $r['status'] );
			}
			if ( $keep ) {
				$rows[ $pid ] = $r;
			}
		}
		uasort(
			$rows,
			static function ( $a, $b ) use ( $rank ) {
				return array( $rank[ $a['status'] ], count( $b['issues'] ) ) <=> array( $rank[ $b['status'] ], count( $a['issues'] ) );
			}
		);
		$per   = 50;
		$total = count( $rows );
		$pages = max( 1, (int) ceil( $total / $per ) );
		$paged = min( $paged, $pages );
		$rows  = array_slice( $rows, ( $paged - 1 ) * $per, $per, true );
		if ( $rows ) {
			_prime_post_caches( array_keys( $rows ), false, false );
		}
		?>
		<div class="wrap catalogcheckup-wrap">
			<h1><?php esc_html_e( 'Catalog Checkup', 'catalog-checkup' ); ?></h1>
			<p class="catalogcheckup-intro"><?php esc_html_e( 'Finds products that lose sales or look unfinished: no price, a buy button with no link, a sale price that is not lower, no image or category, stock that does not add up and more. Only your own WooCommerce data is read; no website is visited and nothing is changed.', 'catalog-checkup' ); ?></p>

			<div class="catalogcheckup-bar">
				<p>
					<?php
					if ( ! empty( $run['finished'] ) ) {
						/* translators: %s: date and time. */
						echo esc_html( sprintf( __( 'Last full check: %s', 'catalog-checkup' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $run['finished'] ) ) );
					} elseif ( ! empty( $run['started'] ) ) {
						esc_html_e( 'The last full check was stopped before the end.', 'catalog-checkup' );
					} else {
						esc_html_e( 'Not checked yet.', 'catalog-checkup' );
					}
					?>
				</p>
				<button type="button" class="button button-primary" id="catalogcheckup-start"><?php esc_html_e( 'Check all products', 'catalog-checkup' ); ?></button>
				<button type="button" class="button" id="catalogcheckup-stop" hidden><?php esc_html_e( 'Stop', 'catalog-checkup' ); ?></button>
			</div>
			<p id="catalogcheckup-progress" class="catalogcheckup-progress" role="status" aria-live="polite"></p>

			<?php if ( array_sum( $counts ) ) : ?>
				<?php if ( array_sum( $by_code ) ) : ?>
					<h2><?php esc_html_e( 'What was found', 'catalog-checkup' ); ?></h2>
					<ul class="catalogcheckup-summary">
						<?php foreach ( $by_code as $code => $n ) : ?>
							<?php
							if ( ! $n ) {
								continue;
							}
							?>
							<li class="catalogcheckup-<?php echo esc_attr( $codes[ $code ] ); ?>">
								<a href="<?php echo esc_url( add_query_arg( 'issue', $code, $base ) ); ?>"<?php echo $code === $issue ? ' aria-current="page"' : ''; ?>>
									<span class="catalogcheckup-count"><?php echo esc_html( number_format_i18n( $n ) ); ?></span>
									<?php echo esc_html( self::label_with_level( $code ) ); ?>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<ul class="subsubsub catalogcheckup-filter">
					<?php
					$links = array(
						/* translators: %s: number of products. */
						'problems' => sprintf( __( 'Needs attention (%s)', 'catalog-checkup' ), number_format_i18n( $counts['error'] + $counts['warn'] ) ),
						/* translators: %s: number of products. */
						'error'    => sprintf( __( 'Problems (%s)', 'catalog-checkup' ), number_format_i18n( $counts['error'] ) ),
						/* translators: %s: number of products. */
						'warn'     => sprintf( __( 'Warnings (%s)', 'catalog-checkup' ), number_format_i18n( $counts['warn'] ) ),
						/* translators: %s: number of products. */
						'all'      => sprintf( __( 'All checked (%s)', 'catalog-checkup' ), number_format_i18n( array_sum( $counts ) ) ),
					);
					$last  = array_key_last( $links );
					foreach ( $links as $key => $label ) {
						$current = '' === $issue && $key === $show;
						printf(
							'<li><a href="%1$s"%2$s>%3$s</a>%4$s</li>',
							esc_url( add_query_arg( 'show', $key, $base ) ),
							$current ? ' class="current" aria-current="page"' : '',
							esc_html( $label ),
							$key === $last ? '' : ' |'
						);
					}
					?>
				</ul>
				<br class="clear">
				<?php if ( '' !== $issue ) : ?>
					<p class="catalogcheckup-showing">
						<?php
						/* translators: %s: issue type. */
						echo esc_html( sprintf( __( 'Showing: %s', 'catalog-checkup' ), CATALOGCHECKUP_Check::label( $issue ) ) );
						?>
						— <a href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'show everything that needs attention', 'catalog-checkup' ); ?></a>
					</p>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( ! $rows ) : ?>
				<?php if ( array_sum( $counts ) ) : ?>
					<p class="catalogcheckup-none"><?php esc_html_e( 'Nothing to show here.', 'catalog-checkup' ); ?></p>
				<?php endif; ?>
			<?php else : ?>
				<table class="widefat striped catalogcheckup-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Product', 'catalog-checkup' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Result', 'catalog-checkup' ); ?></th>
							<th scope="col"><?php esc_html_e( 'What to fix', 'catalog-checkup' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last checked', 'catalog-checkup' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Actions', 'catalog-checkup' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $rows as $pid => $r ) : ?>
						<?php $title = get_the_title( $pid ); ?>
						<tr>
							<td>
								<a href="<?php echo esc_url( (string) get_edit_post_link( $pid ) ); ?>"><strong><?php echo esc_html( '' !== $title ? $title : '#' . $pid ); ?></strong></a><br>
								<a class="catalogcheckup-muted" href="<?php echo esc_url( get_permalink( $pid ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View in shop', 'catalog-checkup' ); ?></a>
							</td>
							<td><?php echo self::badge( $r['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
							<td>
								<?php if ( $r['issues'] ) : ?>
									<ul class="catalogcheckup-issues">
										<?php foreach ( $r['issues'] as $i ) : ?>
											<li class="catalogcheckup-<?php echo esc_attr( $i[1] ); ?>"><?php echo esc_html( CATALOGCHECKUP_Check::message( $i ) ); ?></li>
										<?php endforeach; ?>
									</ul>
								<?php else : ?>
									<?php esc_html_e( 'Nothing to fix.', 'catalog-checkup' ); ?>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( sprintf( /* translators: %s: time, e.g. "5 mins". */ __( '%s ago', 'catalog-checkup' ), human_time_diff( (int) $r['time'] ) ) ); ?></td>
							<td>
								<button type="button" class="button button-small catalogcheckup-again" data-product="<?php echo esc_attr( $pid ); ?>"
									aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name. */ __( 'Check again: %s', 'catalog-checkup' ), $title ) ); ?>"><?php esc_html_e( 'Check again', 'catalog-checkup' ); ?></button>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php
				if ( $pages > 1 ) {
					echo '<div class="tablenav"><div class="tablenav-pages">';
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
					echo '</div></div>';
				}
				?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Summary label with its level in words, so the level is not shown by colour alone.
	 *
	 * @param string $code Issue code.
	 * @return string
	 */
	private static function label_with_level( $code ) {
		$codes  = CATALOGCHECKUP_Rules::codes();
		$levels = array(
			'error' => __( 'problem', 'catalog-checkup' ),
			'warn'  => __( 'warning', 'catalog-checkup' ),
			'info'  => __( 'tip', 'catalog-checkup' ),
		);
		/* translators: 1: issue type, 2: level (problem, warning or tip). */
		return sprintf( __( '%1$s (%2$s)', 'catalog-checkup' ), CATALOGCHECKUP_Check::label( $code ), $levels[ $codes[ $code ] ] ?? '' );
	}

	/**
	 * Coloured result label.
	 *
	 * @param string $status error, warn or ok.
	 * @return string HTML.
	 */
	private static function badge( $status ) {
		$map = array(
			'error' => array( 'catalogcheckup-bad', __( 'Problem', 'catalog-checkup' ) ),
			'warn'  => array( 'catalogcheckup-warnb', __( 'Warning', 'catalog-checkup' ) ),
			'ok'    => array( 'catalogcheckup-good', __( 'OK', 'catalog-checkup' ) ),
		);
		$b   = $map[ $status ] ?? $map['ok'];
		return '<span class="catalogcheckup-badge ' . esc_attr( $b[0] ) . '">' . esc_html( $b[1] ) . '</span>';
	}

	// ------------------------------------------------------------------
	// AJAX: the browser walks through the products in small batches.
	// ------------------------------------------------------------------

	/**
	 * Allowed to run the check? (The nonce is checked by each handler.)
	 */
	private static function guard() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'catalog-checkup' ) ), 403 );
		}
	}

	/**
	 * Start a full check: the list of products to check.
	 */
	public static function ajax_ids() {
		check_ajax_referer( 'catalogcheckup_checkup', 'nonce' );
		self::guard();
		update_option(
			CATALOGCHECKUP_Check::RUN_OPTION,
			array(
				'started'  => time(),
				'finished' => 0,
			),
			false
		);
		wp_send_json_success( array( 'ids' => CATALOGCHECKUP_Check::product_ids() ) );
	}

	/**
	 * Check a batch of products. With last=1 the run is marked finished.
	 */
	public static function ajax_batch() {
		check_ajax_referer( 'catalogcheckup_checkup', 'nonce' );
		self::guard();
		$ids = isset( $_POST['ids'] ) ? array_slice( array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) ) ), 0, self::BATCH ) : array();
		$bad = 0;
		foreach ( $ids as $pid ) {
			if ( ! current_user_can( 'edit_post', $pid ) ) {
				continue;
			}
			$r = CATALOGCHECKUP_Check::check( $pid );
			if ( $r && 'ok' !== $r['status'] ) {
				++$bad;
			}
		}
		if ( ! empty( $_POST['last'] ) ) {
			$run             = get_option( CATALOGCHECKUP_Check::RUN_OPTION, array() );
			$run             = is_array( $run ) ? $run : array();
			$run['finished'] = time();
			update_option( CATALOGCHECKUP_Check::RUN_OPTION, $run, false );
		}
		wp_send_json_success( array( 'bad' => $bad ) );
	}
}
