<?php
/**
 * Reads the facts of a product from WooCommerce, runs the rules and stores the result.
 *
 * @package CatalogCheckup
 */

defined( 'ABSPATH' ) || exit;

/**
 * WordPress side of the checks.
 */
class CATALOGCHECKUP_Check {

	/** Post meta holding the latest result of a product. */
	const META = '_catalogcheckup_result';

	/** Option holding when the last full check started and finished. */
	const RUN_OPTION = 'catalogcheckup_run';

	/** Products changed during this request, checked again at the end of it. */
	private static $changed = array();

	/**
	 * Hooks: products saved after a full check are checked again, so the list stays current.
	 */
	public static function init() {
		add_action( 'woocommerce_new_product', array( __CLASS__, 'queue' ) );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'queue' ) );
		add_action( 'woocommerce_new_product_variation', array( __CLASS__, 'queue_parent' ) );
		add_action( 'woocommerce_update_product_variation', array( __CLASS__, 'queue_parent' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'queue_status' ), 10, 3 );
		add_action( 'shutdown', array( __CLASS__, 'run_queue' ) );
	}

	/**
	 * Remember a saved product.
	 *
	 * @param int $id Product ID.
	 */
	public static function queue( $id ) {
		self::$changed[ (int) $id ] = true;
	}

	/**
	 * Remember a product that was published or unpublished without a normal save (for example on a schedule).
	 *
	 * @param string  $new  New status.
	 * @param string  $old  Old status.
	 * @param WP_Post $post Post.
	 */
	public static function queue_status( $new, $old, $post ) {
		if ( $new !== $old && 'product' === $post->post_type ) {
			self::queue( $post->ID );
		}
	}

	/**
	 * Remember the parent of a saved variation.
	 *
	 * @param int $id Variation ID.
	 */
	public static function queue_parent( $id ) {
		$parent = wp_get_post_parent_id( (int) $id );
		if ( $parent ) {
			self::$changed[ (int) $parent ] = true;
		}
	}

	/**
	 * Check the saved products again, once the save has finished.
	 * Only after the owner has run a check at least once.
	 */
	public static function run_queue() {
		if ( ! self::$changed || ! get_option( self::RUN_OPTION ) ) {
			return;
		}
		foreach ( array_keys( self::$changed ) as $id ) {
			if ( 'product' === get_post_type( $id ) ) {
				self::check( $id );
			}
		}
		self::$changed = array();
	}

	/**
	 * Published products, oldest first.
	 *
	 * @return int[]
	 */
	public static function product_ids() {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'product',
					'lang'           => '', // Every language: Polylang would otherwise give only one of them.
					'post_status'    => 'publish',
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			)
		);
	}

	/**
	 * Facts about a product, for CATALOGCHECKUP_Rules::analyze().
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 */
	public static function facts( $product ) {
		$type = $product->get_type();
		// WooCommerce Subscriptions has its own names for simple and variable products.
		$same = array(
			'subscription'          => 'simple',
			'variable-subscription' => 'variable',
		);
		$type = $same[ $type ] ?? $type;
		$f    = array(
			'type'         => in_array( $type, array( 'simple', 'variable', 'grouped', 'external' ), true ) ? $type : 'other',
			'name'         => (string) $product->get_name( 'edit' ),
			'price'        => (string) $product->get_price( 'edit' ),
			'regular'      => (string) $product->get_regular_price( 'edit' ),
			'sale'         => (string) $product->get_sale_price( 'edit' ),
			'sale_to'      => $product->get_date_on_sale_to( 'edit' ) ? $product->get_date_on_sale_to( 'edit' )->getTimestamp() : null,
			'now'          => time(),
			'image_id'     => (int) $product->get_image_id( 'edit' ),
			'categories'   => $product->get_category_ids( 'edit' ),
			'default_cat'  => (int) get_option( 'default_product_cat', 0 ),
			'words'        => CATALOGCHECKUP_Rules::words( CATALOGCHECKUP_Rules::plain( $product->get_description( 'edit' ) . ' ' . $product->get_short_description( 'edit' ) ) ),
			'sku'          => (string) $product->get_sku( 'edit' ),
			// WooCommerce ignores the product's own stock settings when stock management is off for the shop.
			'manage_stock' => 'yes' === get_option( 'woocommerce_manage_stock' ) && $product->get_manage_stock( 'edit' ),
			'no_stock_at'  => (float) get_option( 'woocommerce_notify_no_stock_amount', 0 ),
			'stock_qty'    => $product->get_stock_quantity( 'edit' ),
			'stock_status' => (string) $product->get_stock_status( 'edit' ),
			'backorders'   => (string) $product->get_backorders( 'edit' ),
		);

		$others                = self::same_name_others( $product );
		$f['same_name']        = count( $others );
		$f['same_name_others'] = $others;

		// The HTML is looked at too: a link copied from a chatbot shows only there.
		$f['chatbot_text'] = '';
		foreach ( array( $product->get_short_description( 'edit' ), $product->get_description( 'edit' ) ) as $html ) {
			foreach ( array( CATALOGCHECKUP_Rules::plain( $html ), $html ) as $text ) {
				if ( '' === $f['chatbot_text'] ) {
					$f['chatbot_text'] = CATALOGCHECKUP_Rules::chatbot_text( $text );
				}
			}
		}

		if ( $f['image_id'] > 0 ) {
			$f['image_ok']  = wp_attachment_is_image( $f['image_id'] );
			$f['image_alt'] = (string) get_post_meta( $f['image_id'], '_wp_attachment_image_alt', true );
		}

		if ( 'variable' === $type ) {
			$variations = 0;
			$unpriced   = 0;
			foreach ( $product->get_children() as $vid ) {
				$v = wc_get_product( $vid );
				if ( ! $v || 'publish' !== $v->get_status() ) {
					continue; // Disabled variations are not offered to customers.
				}
				++$variations;
				if ( '' === (string) $v->get_price( 'edit' ) ) {
					++$unpriced;
				}
			}
			$f['variations'] = $variations;
			$f['unpriced']   = $unpriced;
		} elseif ( 'grouped' === $type ) {
			$f['children'] = count( array_filter( array_map( 'wc_get_product', $product->get_children() ) ) );
		} elseif ( 'external' === $type ) {
			$f['product_url'] = (string) $product->get_product_url( 'edit' );
		}

		/**
		 * Filter the facts the checks use for a product, for example to add data from another plugin.
		 *
		 * @param array      $f       Facts (see CATALOGCHECKUP_Rules::analyze()).
		 * @param WC_Product $product Product.
		 */
		return apply_filters( 'catalogcheckup_product_facts', $f, $product );
	}

	/**
	 * Products of this batch that share their name with no other product: product ID => name.
	 *
	 * @var array<int, string>
	 */
	private static $unique_names = array();

	/**
	 * Find the products of a batch that have a name of their own, with one search for all of them.
	 *
	 * Searching by name reads through all products, so one search per product makes a big shop
	 * very slow. The others are left to same_name_others(), which searches for each of them.
	 *
	 * @param int[] $ids Product IDs.
	 */
	public static function look_up_names( array $ids ) {
		global $wpdb;
		self::$unique_names = array();
		_prime_post_caches( $ids, true, true );
		$names = array();
		foreach ( $ids as $id ) {
			$name = (string) get_post_field( 'post_title', $id, 'raw' );
			if ( '' !== trim( $name ) ) {
				$names[ (int) $id ] = $name;
			}
		}
		if ( ! $names ) {
			return;
		}
		// Grouped by the database, because it decides which names are the same (it may ignore capitals and accents).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$groups = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- only %s placeholders are put in.
				"SELECT MIN(ID) AS id, COUNT(*) AS products FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND post_title IN (" . implode( ',', array_fill( 0, count( $names ), '%s' ) ) . ') GROUP BY post_title',
				array_values( $names )
			)
		);
		foreach ( (array) $groups as $group ) {
			if ( 1 === (int) $group->products && isset( $names[ (int) $group->id ] ) ) {
				self::$unique_names[ (int) $group->id ] = $names[ (int) $group->id ];
			}
		}
	}

	/**
	 * Other published products with exactly the same name (up to 5): the SKU of each, or "#ID" without one.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	private static function same_name_others( $product ) {
		$name = (string) $product->get_name( 'edit' );
		if ( ! CATALOGCHECKUP_Rules::has_text( $name ) ) {
			return array();
		}
		if ( isset( self::$unique_names[ $product->get_id() ] ) && self::$unique_names[ $product->get_id() ] === $name ) {
			return array();
		}
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'title'          => $name,
				// A translation often keeps the name, so only the product's own language counts (Polylang).
				'lang'           => function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $product->get_id() ) : '',
				'fields'         => 'ids',
				'posts_per_page' => 6,
				'no_found_rows'  => true,
			)
		);
		$out = array();
		foreach ( array_slice( array_diff( array_map( 'intval', $ids ), array( (int) $product->get_id() ) ), 0, 5 ) as $id ) {
			$sku   = trim( (string) get_post_meta( $id, '_sku', true ) );
			$out[] = '' !== $sku ? $sku : '#' . $id;
		}
		return $out;
	}

	/**
	 * Check one product and store the result.
	 *
	 * @param int $id Product ID.
	 * @return array|null The stored result, or null when the product cannot be checked.
	 */
	public static function check( $id ) {
		$product = wc_get_product( $id );
		if ( ! $product || 'publish' !== $product->get_status() ) {
			delete_post_meta( (int) $id, self::META );
			return null;
		}
		try {
			$issues = CATALOGCHECKUP_Rules::analyze( self::facts( $product ) );
			/**
			 * Filter the problems found for a product. Give your own codes a text with catalogcheckup_issue_message.
			 *
			 * @param array      $issues  List of [code, level, args]. Level is error, warn or info.
			 * @param WC_Product $product Product.
			 */
			$issues = (array) apply_filters( 'catalogcheckup_product_issues', $issues, $product );
		} catch ( \Throwable $e ) {
			// One broken product (or another plugin's code) must not stop the check of all the others.
			$issues = array( array( 'check_failed', 'warn', array( $e->getMessage() ) ) );
		}
		$result = array(
			'time'   => time(),
			'issues' => $issues,
			'status' => CATALOGCHECKUP_Rules::status( $issues ),
		);
		update_post_meta( (int) $id, self::META, $result );
		return $result;
	}

	/**
	 * Write the numbers in a text with the digits of the current language, such as ۱۲۳ in Persian.
	 *
	 * Only for text to read. Never for links, SKUs or anything a computer reads.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function digits( $text ) {
		/* translators: The ten digits of your language, from 0 to 9. Leave them as they are if your language uses 0123456789. */
		$own = preg_split( '//u', __( '0123456789', 'catalog-checkup' ), -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $own ) && 10 === count( $own ) ? strtr( (string) $text, $own ) : (string) $text;
	}

	/**
	 * Text of one issue, for people.
	 *
	 * @param array $issue [code, level, args].
	 * @return string
	 */
	public static function message( array $issue ) {
		list( $code, , $a ) = array_pad( $issue, 3, array() );
		$a                  = (array) $a;
		switch ( $code ) {
			case 'no_price':
				return __( 'No price. WooCommerce hides the "Add to cart" button, so nobody can buy it.', 'catalog-checkup' );
			case 'no_variation_price':
				return __( 'None of the variations has a price (or there are no variations), so nobody can buy this product.', 'catalog-checkup' );
			case 'variations_unpriced':
				/* translators: 1: variations without a price, 2: all enabled variations. */
				return self::digits( sprintf( __( '%1$d of %2$d variations have no price. Customers cannot choose them.', 'catalog-checkup' ), (int) ( $a[0] ?? 0 ), (int) ( $a[1] ?? 0 ) ) );
			case 'zero_price':
				return __( 'The price is 0. If the product is not meant to be free, customers can order it for nothing.', 'catalog-checkup' );
			case 'sale_not_lower':
				/* translators: 1: sale price, 2: regular price. */
				return self::digits( sprintf( __( 'The sale price (%1$s) is not lower than the regular price (%2$s), so WooCommerce does not treat it as a sale. Enter a lower sale price or leave it empty.', 'catalog-checkup' ), (string) ( $a[0] ?? '' ), (string) ( $a[1] ?? '' ) ) );
			case 'sale_ended':
				return sprintf(
					/* translators: %s: date the sale ended. */
					__( 'The sale ended on %s, but the product is still sold at the sale price. WordPress scheduled tasks (WP-Cron) may not be running.', 'catalog-checkup' ),
					self::digits( wp_date( get_option( 'date_format' ), (int) ( $a[0] ?? 0 ) ) )
				);
			case 'grouped_empty':
				return __( 'This grouped product contains no products.', 'catalog-checkup' );
			case 'external_no_url':
				return __( 'The buy button has no link: the "Product URL" of this external product is empty.', 'catalog-checkup' );
			case 'external_bad_url':
				/* translators: %s: the link. */
				return sprintf( __( 'The buy button links to "%s", which is not a full web address.', 'catalog-checkup' ), (string) ( $a[0] ?? '' ) );
			case 'no_name':
				return __( 'No name. Customers and search engines see a product without a title. Open the product and enter its name.', 'catalog-checkup' );
			case 'no_image':
				return __( 'No product image. Customers cannot see what they are buying, and the shop shows a placeholder.', 'catalog-checkup' );
			case 'image_missing':
				return __( 'The product image was deleted from the Media Library, so the shop shows a placeholder.', 'catalog-checkup' );
			case 'no_alt':
				return __( 'The product image has no alternative text. Screen readers and image search cannot tell what it shows.', 'catalog-checkup' );
			case 'no_category':
				return __( 'No category (or only the default "Uncategorized"). Customers browsing categories will not find it.', 'catalog-checkup' );
			case 'no_description':
				return __( 'No description at all. Customers and search engines learn nothing about the product.', 'catalog-checkup' );
			case 'thin_description':
				/* translators: %d: number of words. */
				return self::digits( sprintf( __( 'The description is very short (%d words).', 'catalog-checkup' ), (int) ( $a[0] ?? 0 ) ) );
			case 'stock_qty_missing':
				return __( 'Stock is managed, but no quantity is set.', 'catalog-checkup' );
			case 'negative_stock':
				/* translators: %d: stock quantity. */
				return self::digits( sprintf( __( 'The stock quantity is negative (%d). More was sold than you had.', 'catalog-checkup' ), (int) ( $a[0] ?? 0 ) ) );
			case 'stock_says_in':
				/* translators: %d: stock quantity. */
				return self::digits( sprintf( __( 'Marked "In stock" but the quantity is %d and backorders are off. Usually caused by an import or another plugin.', 'catalog-checkup' ), (int) ( $a[0] ?? 0 ) ) );
			case 'stock_says_out':
				/* translators: %d: stock quantity. */
				return self::digits( sprintf( __( 'Marked "Out of stock" although %d are in stock. You may be losing sales.', 'catalog-checkup' ), (int) ( $a[0] ?? 0 ) ) );
			case 'check_failed':
				/* translators: %s: error message. */
				return sprintf( __( 'This product could not be checked: %s', 'catalog-checkup' ), (string) ( $a[0] ?? '' ) );
			case 'chatbot_text':
				/* translators: %s: the start of the sentence that was found. */
				return sprintf( __( 'The description seems to contain text an AI chatbot wrote to you, not to customers: "%s". Read it and delete what does not belong.', 'catalog-checkup' ), (string) ( $a[0] ?? '' ) );
			case 'external_search_url':
				return __( 'The buy button goes to a search page, not to this product. Customers have to find it themselves.', 'catalog-checkup' );
			case 'external_no_price':
				return __( 'No price. WooCommerce still shows the buy button, but customers do not see what it costs before they click.', 'catalog-checkup' );
			case 'no_sku':
				return __( 'No SKU. SKUs help with imports, stock lists and price-comparison sites.', 'catalog-checkup' );
			case 'same_name':
				if ( ! empty( $a[2] ) ) {
					$text = sprintf(
						/* translators: 1: number of other products, 2: SKU of this product, 3: SKUs of the others. */
						__( 'Another %1$d published product(s) have exactly the same name. SKU: this one %2$s, the others %3$s. If they are different versions, put the difference (size, colour, storage) in the name.', 'catalog-checkup' ),
						(int) ( $a[0] ?? 0 ),
						"\x01",
						"\x02"
					);
					// The SKUs go in last, so their digits stay as they are.
					return strtr(
						self::digits( $text ),
						array(
							"\x01" => '' !== (string) ( $a[1] ?? '' ) ? (string) $a[1] : '—',
							"\x02" => implode( ', ', array_map( 'strval', (array) $a[2] ) ),
						)
					);
				}
				// A result stored by version 1.1.0 or older has only the number.
				/* translators: %d: number of other products. */
				return self::digits( sprintf( __( 'Another %d published product(s) have exactly the same name. Customers may not tell them apart.', 'catalog-checkup' ), (int) ( $a[0] ?? 0 ) ) );
		}
		/**
		 * Text of a problem that was added with the catalogcheckup_product_issues filter.
		 *
		 * @param string $text  Text to show. Default: the code.
		 * @param array  $issue [code, level, args].
		 */
		return (string) apply_filters( 'catalogcheckup_issue_message', (string) $code, $issue );
	}

	/**
	 * Short label of an issue type, for the summary.
	 *
	 * @param string $code Issue code.
	 * @return string
	 */
	public static function label( $code ) {
		$labels = array(
			'no_price'            => __( 'No price', 'catalog-checkup' ),
			'no_variation_price'  => __( 'Variable product with no priced variation', 'catalog-checkup' ),
			'sale_not_lower'      => __( 'Sale price not lower than regular price', 'catalog-checkup' ),
			'external_no_url'     => __( 'Buy button with no link', 'catalog-checkup' ),
			'external_bad_url'    => __( 'Buy button with a broken link', 'catalog-checkup' ),
			'zero_price'          => __( 'Price is 0', 'catalog-checkup' ),
			'variations_unpriced' => __( 'Some variations have no price', 'catalog-checkup' ),
			'sale_ended'          => __( 'Ended sale still active', 'catalog-checkup' ),
			'grouped_empty'       => __( 'Empty grouped product', 'catalog-checkup' ),
			'no_name'             => __( 'No name', 'catalog-checkup' ),
			'no_image'            => __( 'No image', 'catalog-checkup' ),
			'image_missing'       => __( 'Image deleted', 'catalog-checkup' ),
			'no_category'         => __( 'No category', 'catalog-checkup' ),
			'no_description'      => __( 'No description', 'catalog-checkup' ),
			'chatbot_text'        => __( 'Leftover chatbot text', 'catalog-checkup' ),
			'stock_qty_missing'   => __( 'Stock quantity missing', 'catalog-checkup' ),
			'negative_stock'      => __( 'Negative stock', 'catalog-checkup' ),
			'stock_says_in'       => __( '"In stock" with no stock', 'catalog-checkup' ),
			'stock_says_out'      => __( '"Out of stock" with stock', 'catalog-checkup' ),
			'check_failed'        => __( 'Could not be checked', 'catalog-checkup' ),
			'external_search_url' => __( 'Buy button goes to a search page', 'catalog-checkup' ),
			'external_no_price'   => __( 'External product with no price', 'catalog-checkup' ),
			'thin_description'    => __( 'Very short description', 'catalog-checkup' ),
			'no_alt'              => __( 'Image without alternative text', 'catalog-checkup' ),
			'no_sku'              => __( 'No SKU', 'catalog-checkup' ),
			'same_name'           => __( 'Same name as another product', 'catalog-checkup' ),
		);
		return $labels[ $code ] ?? (string) $code;
	}
}
