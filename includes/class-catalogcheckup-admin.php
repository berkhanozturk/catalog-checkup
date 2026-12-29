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

	/** Option holding the kinds of tips the shop owner does not want to see. */
	const HIDDEN_OPTION = 'catalogcheckup_hidden_tips';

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
		add_action( 'admin_post_catalogcheckup_tip', array( __CLASS__, 'save_tip' ) );
		add_action( 'admin_post_catalogcheckup_export', array( __CLASS__, 'export' ) );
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
				'digits'   => CATALOGCHECKUP_Check::digits( '0123456789' ),
				'starting' => __( 'Getting the list of products…', 'catalog-checkup' ),
				/* translators: 1: products checked so far, 2: all products, 3: products with problems or warnings. */
				'progress' => __( 'Checked %1$d of %2$d products. Needs attention: %3$d. Please keep this page open.', 'catalog-checkup' ),
				'done'     => __( 'Done. Loading the report…', 'catalog-checkup' ),
				'stopped'  => __( 'Stopped. Loading the products checked so far…', 'catalog-checkup' ),
				'none'     => __( 'There are no published products to check.', 'catalog-checkup' ),
				'failed'   => __( 'The check could not continue. Please refresh the page and try again.', 'catalog-checkup' ),
			)
		);
	}

	/**
	 * The kinds of tips that are hidden. Only tips: a problem or warning always stays visible.
	 *
	 * @return string[]
	 */
	public static function hidden() {
		$codes = CATALOGCHECKUP_Rules::codes();
		$out   = array();
		foreach ( (array) get_option( self::HIDDEN_OPTION, array() ) as $code ) {
			if ( is_string( $code ) && isset( $codes[ $code ] ) && 'info' === $codes[ $code ] ) {
				$out[ $code ] = $code;
			}
		}
		return array_values( $out );
	}

	/**
	 * Hide a kind of tip, or show it again.
	 *
	 * @param string $code Issue code.
	 * @param bool   $hide Hide it?
	 * @return bool False when it is not a tip.
	 */
	public static function set_hidden( $code, $hide ) {
		$codes = CATALOGCHECKUP_Rules::codes();
		if ( ! isset( $codes[ $code ] ) || 'info' !== $codes[ $code ] ) {
			return false;
		}
		$hidden = array_diff( self::hidden(), array( $code ) );
		if ( $hide ) {
			$hidden[] = $code;
		}
		update_option( self::HIDDEN_OPTION, array_values( $hidden ), false );
		return true;
	}

	/**
	 * The "Hide this tip" and "Show again" buttons.
	 */
	public static function save_tip() {
		check_admin_referer( 'catalogcheckup_tip' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'catalog-checkup' ), '', array( 'response' => 403 ) );
		}
		$hide = ! empty( $_POST['hide'] );
		self::set_hidden( isset( $_POST['tip'] ) ? sanitize_key( $_POST['tip'] ) : '', $hide );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) . ( $hide ? '#catalogcheckup-hidden' : '' ) );
		exit;
	}

	/**
	 * A button that hides a tip or shows it again.
	 *
	 * @param string $code  Issue code.
	 * @param bool   $hide  Hide it?
	 * @param string $label Text of the button.
	 */
	private static function tip_button( $code, $hide, $label ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="catalogcheckup_tip">
			<input type="hidden" name="tip" value="<?php echo esc_attr( $code ); ?>">
			<input type="hidden" name="hide" value="<?php echo $hide ? '1' : ''; ?>">
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'catalogcheckup_tip' ) ); ?>">
			<button type="submit" class="button" aria-label="<?php echo esc_attr( $label . ': ' . CATALOGCHECKUP_Check::label( $code ) ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * The stored results of all published products.
	 *
	 * @return array<int, array> Results by product ID.
	 */
	private static function results() {
		global $wpdb;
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
		$out = array();
		// Only the stored results are read. Loading every field of every product would need too much memory in a big shop.
		foreach ( array_chunk( array_map( 'intval', $checked ), 500 ) as $ids ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$stored = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- only %d placeholders are put in.
					"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY meta_id DESC',
					array_merge( array( CATALOGCHECKUP_Check::META ), $ids )
				)
			);
			$by_id = array_column( (array) $stored, 'meta_value', 'post_id' );
			foreach ( $ids as $pid ) {
				$r = isset( $by_id[ $pid ] ) ? maybe_unserialize( $by_id[ $pid ] ) : null;
				if ( is_array( $r ) && isset( $r['status'] ) && in_array( $r['status'], array( 'error', 'warn', 'ok' ), true ) ) {
					$out[ $pid ] = $r;
				}
			}
		}
		return $out;
	}

	/**
	 * The rows of the Excel report: one per thing found, problems first. Hidden tips are left out.
	 *
	 * @return array Rows for CATALOGCHECKUP_Xlsx::build().
	 */
	public static function export_rows() {
		$hidden = self::hidden();
		$order  = array_flip( array_keys( CATALOGCHECKUP_Rules::codes() ) );
		$levels = array_flip( CATALOGCHECKUP_Rules::LEVELS );
		$names  = array(
			'error' => __( 'Problem', 'catalog-checkup' ),
			'warn'  => __( 'Warning', 'catalog-checkup' ),
			'info'  => __( 'Tip', 'catalog-checkup' ),
		);
		$found  = array();
		$texts  = array();
		$all    = self::results();
		$ids    = array_keys( $all );
		foreach ( $ids as $n => $pid ) {
			if ( 0 === $n % 200 ) {
				// A few products at a time, and the ones before are forgotten: a big shop does not fit in memory.
				if ( $n > 0 && function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) ) {
					wp_cache_flush_runtime();
				}
				_prime_post_caches( array_slice( $ids, $n, 200 ), false, true );
			}
			$r      = $all[ $pid ];
			$issues = array_filter(
				(array) $r['issues'],
				static function ( $i ) use ( $hidden, $names ) {
					return isset( $names[ $i[1] ] ) && ! in_array( $i[0], $hidden, true );
				}
			);
			if ( ! $issues ) {
				continue;
			}
			$title = html_entity_decode( wp_strip_all_tags( get_the_title( $pid ) ), ENT_QUOTES, 'UTF-8' );
			$title = CATALOGCHECKUP_Rules::has_text( get_the_title( $pid ) ) ? $title : '#' . $pid;
			$edit  = (string) get_edit_post_link( $pid, 'raw' );
			foreach ( $issues as $i ) {
				if ( ! empty( $i[2] ) || ! isset( $texts[ $i[0] ] ) ) {
					$texts[ $i[0] ] = CATALOGCHECKUP_Check::message( $i );
				}
				$found[] = array(
					// Checks added by other code come after the built-in ones of the same level.
					array( $levels[ $i[1] ], $order[ $i[0] ] ?? 999, $i[0], $title, $pid ),
					array(
						array(
							'text'  => $names[ $i[1] ],
							'style' => 'info' === $i[1] ? 'own' : $i[1],
						),
						$title,
						(string) get_post_meta( $pid, '_sku', true ),
						array(
							'text'  => CATALOGCHECKUP_Check::label( $i[0] ),
							'style' => 'own',
						),
						array(
							'text'  => $texts[ $i[0] ],
							'style' => 'own',
						),
						'' === $edit ? '' : array(
							'text' => __( 'Edit product', 'catalog-checkup' ),
							'url'  => $edit,
						),
						array(
							'text' => __( 'View in shop', 'catalog-checkup' ),
							'url'  => (string) get_permalink( $pid ),
						),
					),
				);
			}
		}
		usort(
			$found,
			static function ( $a, $b ) {
				return $a[0] <=> $b[0];
			}
		);
		return array_column( $found, 1 );
	}

	/**
	 * The "Download for Excel" button.
	 */
	public static function export() {
		check_admin_referer( 'catalogcheckup_export' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'catalog-checkup' ), '', array( 'response' => 403 ) );
		}
		$rows = self::export_rows();
		if ( ! $rows ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
			exit;
		}
		require_once CATALOGCHECKUP_DIR . 'includes/class-catalogcheckup-xlsx.php';
		$file = CATALOGCHECKUP_Xlsx::build(
			__( 'Catalog Checkup', 'catalog-checkup' ),
			array(
				__( 'Level', 'catalog-checkup' ),
				__( 'Product', 'catalog-checkup' ),
				__( 'SKU', 'catalog-checkup' ),
				__( 'Found', 'catalog-checkup' ),
				__( 'Details', 'catalog-checkup' ),
				__( 'Edit product', 'catalog-checkup' ),
				__( 'View in shop', 'catalog-checkup' ),
			),
			$rows,
			array( 12, 40, 18, 32, 70, 16, 16 ),
			is_rtl()
		);
		// Anything another plugin printed before would break the file.
		while ( ob_get_level() && ob_end_clean() ) {
			continue;
		}
		nocache_headers();
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		header( 'Content-Disposition: attachment; filename="catalog-checkup-' . wp_date( 'Y-m-d' ) . '.xlsx"' );
		header( 'Content-Length: ' . strlen( $file ) );
		header( 'X-Content-Type-Options: nosniff' );
		echo $file; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an Excel file, not HTML. Its texts are escaped for XML.
		exit;
	}

	/**
	 * The report.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$show  = isset( $_GET['show'] ) && in_array( $_GET['show'], array( 'all', 'error', 'warn', 'tips', 'problems' ), true ) ? sanitize_key( $_GET['show'] ) : '';
		$issue = isset( $_GET['issue'] ) ? sanitize_key( $_GET['issue'] ) : '';
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$codes = CATALOGCHECKUP_Rules::codes();
		if ( ! isset( $codes[ $issue ] ) ) {
			$issue = '';
		}
		$base = admin_url( 'admin.php?page=' . self::PAGE );
		$run  = get_option( CATALOGCHECKUP_Check::RUN_OPTION, array() );

		$counts  = array(
			'error' => 0,
			'warn'  => 0,
			'ok'    => 0,
		);
		$hidden  = self::hidden();
		$tips    = 0; // Products that are fine, but have a tip.
		$by_code = array_fill_keys( array_keys( $codes ), 0 );
		$all     = array();
		$rank    = array(
			'error' => 0,
			'warn'  => 1,
			'ok'    => 2,
		);
		foreach ( self::results() as $pid => $r ) {
			++$counts[ $r['status'] ];
			$has = array();
			foreach ( (array) $r['issues'] as $i ) {
				if ( isset( $by_code[ $i[0] ] ) && ! isset( $has[ $i[0] ] ) ) {
					++$by_code[ $i[0] ];
					$has[ $i[0] ] = true;
				}
			}
			$visible = array();
			$listed  = array();
			foreach ( (array) $r['issues'] as $i ) {
				if ( ! in_array( $i[0], $hidden, true ) ) {
					$visible[] = $i;
					$listed[]  = $i;
				} elseif ( $i[0] === $issue ) {
					$listed[] = $i; // Hidden, but its own page was opened.
				}
			}
			$tips       += 'ok' === $r['status'] && $visible ? 1 : 0;
			$r['issues'] = $listed;
			$all[ $pid ] = array( $r, $has );
		}
		$urgent   = $counts['error'] + $counts['warn'];
		$overview = '' === $issue && '' === $show;
		if ( '' === $show ) {
			$show = 'problems';
		}
		$rows = array();
		foreach ( $all as $pid => $item ) {
			list( $r, $has ) = $item;
			if ( '' !== $issue ) {
				$keep = isset( $has[ $issue ] );
			} elseif ( 'tips' === $show ) {
				$keep = 'ok' === $r['status'] && $r['issues'];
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
			_prime_post_caches( array_keys( $rows ), false, true );
		}
		?>
		<div class="wrap catalogcheckup-wrap">
			<h1><?php esc_html_e( 'Catalog Checkup', 'catalog-checkup' ); ?></h1>
			<?php self::render_status( $run, $counts, $tips, (bool) array_filter( array_intersect_key( $by_code, array_flip( $hidden ) ) ), $urgent + $tips > 0 ); ?>

			<?php if ( $all ) : ?>
				<?php
				if ( '' === $issue ) {
					self::render_groups( array_diff_key( $by_code, array_flip( $hidden ) ), $base );
				}
				?>
				<?php if ( '' !== $issue ) : ?>
					<p><a class="catalogcheckup-back" href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Back to the overview', 'catalog-checkup' ); ?></a></p>
					<div class="catalogcheckup-about catalogcheckup-<?php echo esc_attr( $codes[ $issue ] ); ?>">
						<h2><?php echo esc_html( CATALOGCHECKUP_Check::label( $issue ) ); ?> <?php echo self::badge( $codes[ $issue ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></h2>
						<?php
						// The same for every product: say it once here, not in every row.
						$once = ! self::has_details( $rows, $issue );
						if ( $once && $rows ) {
							echo '<p>' . esc_html( CATALOGCHECKUP_Check::message( array( $issue, $codes[ $issue ], array() ) ) ) . '</p>';
						}
						if ( in_array( $issue, $hidden, true ) ) {
							self::tip_button( $issue, false, __( 'Show this tip again', 'catalog-checkup' ) );
						} elseif ( 'info' === $codes[ $issue ] ) {
							self::tip_button( $issue, true, __( 'Hide this tip', 'catalog-checkup' ) );
							echo '<p class="catalogcheckup-muted">' . esc_html__( 'Is this on purpose in your shop? Hide it. You can show it again at any time.', 'catalog-checkup' ) . '</p>';
						}
						?>
					</div>
				<?php else : ?>
					<h2 id="catalogcheckup-products"><?php esc_html_e( 'Products', 'catalog-checkup' ); ?></h2>
					<ul class="catalogcheckup-filter">
						<?php
						$links = array(
							/* translators: %s: number of products. */
							'problems' => sprintf( __( 'Needs attention (%s)', 'catalog-checkup' ), self::number( $urgent ) ),
							/* translators: %s: number of products. */
							'error'    => sprintf( __( 'Problems (%s)', 'catalog-checkup' ), self::number( $counts['error'] ) ),
							/* translators: %s: number of products. */
							'warn'     => sprintf( __( 'Warnings (%s)', 'catalog-checkup' ), self::number( $counts['warn'] ) ),
							/* translators: %s: number of products. */
							'tips'     => sprintf( __( 'Only tips (%s)', 'catalog-checkup' ), self::number( $tips ) ),
							/* translators: %s: number of products. */
							'all'      => sprintf( __( 'All checked (%s)', 'catalog-checkup' ), self::number( array_sum( $counts ) ) ),
						);
						foreach ( $links as $key => $label ) {
							printf(
								'<li><a href="%1$s"%2$s>%3$s</a></li>',
								esc_url( add_query_arg( 'show', $key, $base ) . '#catalogcheckup-products' ),
								$key === $show ? ' class="current" aria-current="page"' : '',
								esc_html( $label )
							);
						}
						?>
					</ul>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( ! $rows ) : ?>
				<?php if ( $all ) : ?>
					<p class="catalogcheckup-none"><?php $overview ? esc_html_e( 'None of the checked products needs attention. Choose another list above to see them.', 'catalog-checkup' ) : esc_html_e( 'No products here.', 'catalog-checkup' ); ?></p>
				<?php endif; ?>
			<?php else : ?>
				<p class="catalogcheckup-hint"><?php esc_html_e( 'Open a product, fix it and save it. It is checked again as soon as you save.', 'catalog-checkup' ); ?></p>
				<table class="widefat striped catalogcheckup-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Product', 'catalog-checkup' ); ?></th>
							<th scope="col"><?php '' !== $issue && $once ? esc_html_e( 'Also found', 'catalog-checkup' ) : esc_html_e( 'What to fix', 'catalog-checkup' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Actions', 'catalog-checkup' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $rows as $pid => $r ) : ?>
						<?php
						$title = get_the_title( $pid );
						$title = CATALOGCHECKUP_Rules::has_text( $title ) ? $title : '#' . $pid;
						$edit  = (string) get_edit_post_link( $pid );
						?>
						<tr>
							<td class="catalogcheckup-product">
								<span class="catalogcheckup-thumb" aria-hidden="true"><?php echo get_the_post_thumbnail( $pid, array( 40, 40 ), array( 'alt' => '' ) ); ?></span>
								<span>
									<strong><bdi><?php echo esc_html( $title ); ?></bdi></strong>
									<?php
									if ( '' === $issue ) {
										echo self::badge( 'ok' === $r['status'] && $r['issues'] ? 'info' : $r['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
									}
									?>
									<br><span class="catalogcheckup-muted"><?php echo esc_html( sprintf( /* translators: %s: time, e.g. "5 mins". */ __( 'Checked %s ago', 'catalog-checkup' ), CATALOGCHECKUP_Check::digits( human_time_diff( (int) $r['time'] ) ) ) ); ?></span>
								</span>
							</td>
							<td><?php self::render_issues( $r['issues'], $issue, '' !== $issue && $once ); ?></td>
							<td class="catalogcheckup-actions">
								<?php if ( '' !== $edit ) : ?>
									<a class="button button-primary" href="<?php echo esc_url( $edit ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name. */ __( 'Edit product: %s', 'catalog-checkup' ), $title ) ); ?>"><?php esc_html_e( 'Edit product', 'catalog-checkup' ); ?></a>
								<?php endif; ?>
								<a class="button" href="<?php echo esc_url( get_permalink( $pid ) ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name. */ __( 'View in shop: %s (opens in a new tab)', 'catalog-checkup' ), $title ) ); ?>"><?php esc_html_e( 'View in shop', 'catalog-checkup' ); ?></a>
								<button type="button" class="button-link catalogcheckup-again" data-product="<?php echo esc_attr( $pid ); ?>"
									aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name. */ __( 'Check again: %s', 'catalog-checkup' ), $title ) ); ?>"><?php esc_html_e( 'Check again', 'catalog-checkup' ); ?></button>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php
				if ( $pages > 1 ) {
					echo '<div class="tablenav"><div class="tablenav-pages">';
					$links = paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%' ),
							'format'  => '',
							'current' => $paged,
							'total'   => $pages,
						)
					);
					// Only the numbers people see, not the ones in the links.
					echo wp_kses_post(
						preg_replace_callback(
							'/>[^<]+</',
							static function ( $m ) {
								return CATALOGCHECKUP_Check::digits( $m[0] );
							},
							(string) $links
						)
					);
					echo '</div></div>';
				}
				?>
			<?php endif; ?>
			<?php
			if ( '' === $issue ) {
				self::render_hidden( $hidden, $by_code, $base );
			}
			?>
		</div>
		<?php
	}

	/**
	 * The hidden tips, with a button to show each one again.
	 *
	 * @param string[] $hidden  Hidden issue codes.
	 * @param array    $by_code Products per issue code.
	 * @param string   $base    Address of this screen.
	 */
	private static function render_hidden( array $hidden, array $by_code, $base ) {
		if ( ! $hidden ) {
			return;
		}
		?>
		<section class="catalogcheckup-hidden" id="catalogcheckup-hidden">
			<h2><?php esc_html_e( 'Hidden tips', 'catalog-checkup' ); ?></h2>
			<ul>
				<?php foreach ( $hidden as $code ) : ?>
					<li>
						<a href="<?php echo esc_url( add_query_arg( 'issue', $code, $base ) ); ?>"><?php echo esc_html( CATALOGCHECKUP_Check::label( $code ) ); ?></a>
						<span class="catalogcheckup-muted"><?php echo esc_html( sprintf( /* translators: %s: number of products. */ _n( '%s product', '%s products', $by_code[ $code ], 'catalog-checkup' ), self::number( $by_code[ $code ] ) ) ); ?></span>
						<?php self::tip_button( $code, false, __( 'Show again', 'catalog-checkup' ) ); ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/**
	 * The box at the top: how the shop is doing, and the button to check it.
	 *
	 * @param mixed $run    Stored times of the last full check.
	 * @param array $counts Products per status: error, warn, ok.
	 * @param int   $tips   Products without problems or warnings that have a tip.
	 * @param bool  $hiding Are there hidden tips that apply to some products?
	 * @param bool  $export Is there anything to put in an Excel file?
	 */
	private static function render_status( $run, array $counts, $tips, $hiding, $export ) {
		$total = array_sum( $counts );
		if ( ! $total ) {
			$mood  = 'new';
			$title = __( 'Find the products that need fixing', 'catalog-checkup' );
			$text  = __( 'Click the button to check every published product: prices, buy buttons, images, categories, descriptions and stock.', 'catalog-checkup' );
		} elseif ( $counts['error'] ) {
			$mood = 'error';
			/* translators: %s: number of products. */
			$title = sprintf( _n( '%s product has a problem', '%s products have a problem', $counts['error'], 'catalog-checkup' ), self::number( $counts['error'] ) );
			$text  = __( 'Start with the problems: customers cannot buy these products, or see something wrong.', 'catalog-checkup' );
		} elseif ( $counts['warn'] ) {
			$mood = 'warn';
			/* translators: %s: number of products. */
			$title = sprintf( _n( '%s product has a warning', '%s products have a warning', $counts['warn'], 'catalog-checkup' ), self::number( $counts['warn'] ) );
			$text  = __( 'No problems were found. The warnings are worth a look.', 'catalog-checkup' );
		} elseif ( empty( $run['finished'] ) ) {
			// Do not say that all is well when part of the shop was never looked at.
			$mood  = 'warn';
			$title = __( 'The check is not complete', 'catalog-checkup' );
			$text  = __( 'No problems so far, but not every product was checked. Check all products to see the whole shop.', 'catalog-checkup' );
		} elseif ( $tips ) {
			$mood  = 'ok';
			$title = __( 'Nothing urgent', 'catalog-checkup' );
			/* translators: %s: number of products. */
			$text = sprintf( _n( 'No problems or warnings. %s product has a tip you can look at when you have time.', 'No problems or warnings. %s products have tips you can look at when you have time.', $tips, 'catalog-checkup' ), self::number( $tips ) );
		} else {
			$mood  = 'ok';
			$title = __( 'Everything looks good', 'catalog-checkup' );
			$text  = $hiding ? __( 'No problems or warnings. Some tips are hidden.', 'catalog-checkup' ) : __( 'No problems, warnings or tips.', 'catalog-checkup' );
		}
		?>
		<div class="catalogcheckup-status catalogcheckup-is-<?php echo esc_attr( $mood ); ?>">
			<div>
				<h2><?php echo esc_html( $title ); ?></h2>
				<p><?php echo esc_html( $text ); ?></p>
				<p class="catalogcheckup-muted">
					<?php
					if ( ! empty( $run['finished'] ) ) {
						/* translators: 1: number of products, 2: date and time. */
						echo esc_html( sprintf( __( 'Products checked: %1$s. Last full check: %2$s.', 'catalog-checkup' ), self::number( $total ), CATALOGCHECKUP_Check::digits( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $run['finished'] ) ) ) );
					} elseif ( ! empty( $run['started'] ) ) {
						esc_html_e( 'The last full check was stopped before the end.', 'catalog-checkup' );
					}
					?>
					<?php esc_html_e( 'Only your own shop data is read. No website is visited and nothing is changed.', 'catalog-checkup' ); ?>
				</p>
			</div>
			<div class="catalogcheckup-run">
				<button type="button" class="button button-primary button-hero" id="catalogcheckup-start"><?php $total ? esc_html_e( 'Check all products again', 'catalog-checkup' ) : esc_html_e( 'Check all products', 'catalog-checkup' ); ?></button>
				<button type="button" class="button button-hero" id="catalogcheckup-stop" hidden><?php esc_html_e( 'Stop', 'catalog-checkup' ); ?></button>
				<?php if ( $export ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="catalogcheckup_export">
						<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'catalogcheckup_export' ) ); ?>">
						<button type="submit" class="button" id="catalogcheckup-export"><?php esc_html_e( 'Download for Excel', 'catalog-checkup' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
			<div class="catalogcheckup-running">
				<progress id="catalogcheckup-meter" max="100" value="0" hidden aria-label="<?php esc_attr_e( 'Progress of the check', 'catalog-checkup' ); ?>"></progress>
				<p id="catalogcheckup-progress" class="catalogcheckup-progress" role="status" aria-live="polite"></p>
			</div>
		</div>
		<?php
	}

	/**
	 * What was found, grouped by level. Each kind links to its products.
	 *
	 * @param array  $by_code Products per issue code.
	 * @param string $base    Address of this screen.
	 */
	private static function render_groups( array $by_code, $base ) {
		$codes  = CATALOGCHECKUP_Rules::codes();
		$groups = array(
			'error' => array( __( 'Problems', 'catalog-checkup' ), __( 'Fix these first. Customers cannot buy the product, or see something wrong.', 'catalog-checkup' ) ),
			'warn'  => array( __( 'Warnings', 'catalog-checkup' ), __( 'Something is missing or does not add up.', 'catalog-checkup' ) ),
			'info'  => array( __( 'Tips', 'catalog-checkup' ), __( 'Not urgent. Improve these when you have time. If one does not matter for your shop, open it to hide it.', 'catalog-checkup' ) ),
		);
		foreach ( $groups as $level => $group ) {
			$found = array();
			foreach ( $by_code as $code => $n ) {
				if ( $n && $level === $codes[ $code ] ) {
					$found[ $code ] = $n;
				}
			}
			if ( ! $found ) {
				continue;
			}
			arsort( $found );
			?>
			<section class="catalogcheckup-group catalogcheckup-<?php echo esc_attr( $level ); ?>">
				<h2><?php echo esc_html( $group[0] ); ?></h2>
				<p><?php echo esc_html( $group[1] ); ?></p>
				<ul>
					<?php foreach ( $found as $code => $n ) : ?>
						<li>
							<a href="<?php echo esc_url( add_query_arg( 'issue', $code, $base ) ); ?>">
								<span class="catalogcheckup-count"><?php echo esc_html( self::number( $n ) ); ?></span>
								<span><?php echo esc_html( CATALOGCHECKUP_Check::label( $code ) ); ?></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
			<?php
		}
	}

	/**
	 * Does the text of this issue differ per product (a price, a number, a name)?
	 *
	 * @param array  $rows Stored results.
	 * @param string $code Issue code.
	 * @return bool
	 */
	private static function has_details( array $rows, $code ) {
		foreach ( $rows as $r ) {
			foreach ( $r['issues'] as $i ) {
				if ( $code === $i[0] && ! empty( $i[2] ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * The issues of one product.
	 *
	 * @param array  $issues Issues of the product.
	 * @param string $issue  The kind that is being shown, or ''.
	 * @param bool   $once   True when that kind is already explained above the list.
	 */
	private static function render_issues( array $issues, $issue, $once ) {
		$main  = array();
		$other = array();
		foreach ( $issues as $i ) {
			if ( '' === $issue || $i[0] === $issue ) {
				$main[] = $i;
			} else {
				$other[] = $i;
			}
		}
		if ( ! $issues ) {
			esc_html_e( 'Nothing to fix.', 'catalog-checkup' );
			return;
		}
		if ( $main && ! $once ) {
			echo '<ul class="catalogcheckup-issues">';
			foreach ( $main as $i ) {
				echo '<li class="catalogcheckup-' . esc_attr( $i[1] ) . '">' . esc_html( CATALOGCHECKUP_Check::message( $i ) ) . '</li>';
			}
			echo '</ul>';
		}
		if ( $other ) {
			/* translators: %s: number of other things found for this product. */
			echo '<details><summary>' . esc_html( sprintf( _n( '%s more thing', '%s more things', count( $other ), 'catalog-checkup' ), self::number( count( $other ) ) ) ) . '</summary><ul class="catalogcheckup-issues">';
			foreach ( $other as $i ) {
				echo '<li class="catalogcheckup-' . esc_attr( $i[1] ) . '">' . esc_html( CATALOGCHECKUP_Check::message( $i ) ) . '</li>';
			}
			echo '</ul></details>';
		} elseif ( $once ) {
			esc_html_e( 'Nothing else.', 'catalog-checkup' );
		}
	}

	/**
	 * A number for people to read, in the digits of the current language.
	 *
	 * @param int $n Number.
	 * @return string
	 */
	private static function number( $n ) {
		return CATALOGCHECKUP_Check::digits( number_format_i18n( $n ) );
	}

	/**
	 * Coloured result label.
	 *
	 * @param string $status error, warn, info or ok.
	 * @return string HTML.
	 */
	private static function badge( $status ) {
		$map = array(
			'error' => array( 'catalogcheckup-bad', __( 'Problem', 'catalog-checkup' ) ),
			'warn'  => array( 'catalogcheckup-warnb', __( 'Warning', 'catalog-checkup' ) ),
			'info'  => array( 'catalogcheckup-tip', __( 'Tip', 'catalog-checkup' ) ),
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
		CATALOGCHECKUP_Check::look_up_names( $ids );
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
