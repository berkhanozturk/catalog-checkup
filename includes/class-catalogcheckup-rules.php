<?php
/**
 * The checks themselves. Pure PHP: takes plain facts about one product and
 * returns the problems found, so it can be tested without WordPress
 * (tests/test-rules.php).
 *
 * @package CatalogCheckup
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product checks.
 */
class CATALOGCHECKUP_Rules {

	/** Problem levels, worst first. */
	const LEVELS = array( 'error', 'warn', 'info' );

	/** Fewer words than this in the description and short description together counts as thin. */
	const THIN_WORDS = 15;

	/**
	 * Every issue code with its level, in the order they are listed in the summary.
	 *
	 * @return array<string, string>
	 */
	public static function codes() {
		return array(
			'no_price'           => 'error',
			'no_variation_price' => 'error',
			'sale_not_lower'     => 'error',
			'external_no_url'    => 'error',
			'external_bad_url'   => 'error',
			'zero_price'         => 'warn',
			'variations_unpriced'=> 'warn',
			'sale_ended'         => 'warn',
			'grouped_empty'      => 'warn',
			'no_image'           => 'warn',
			'image_missing'      => 'warn',
			'no_category'        => 'warn',
			'no_description'     => 'warn',
			'stock_qty_missing'  => 'warn',
			'negative_stock'     => 'warn',
			'stock_says_in'      => 'warn',
			'stock_says_out'     => 'warn',
			'check_failed'       => 'warn',
			'external_no_price'  => 'info',
			'thin_description'   => 'info',
			'no_alt'             => 'info',
			'no_sku'             => 'info',
			'same_name'          => 'info',
		);
	}

	/**
	 * Check one product.
	 *
	 * @param array $f Facts about the product (see defaults below).
	 * @return array List of [code, level, args].
	 */
	public static function analyze( array $f ) {
		$f = array_merge(
			array(
				'type'            => 'simple',
				'price'           => '',
				'regular'         => '',
				'sale'            => '',
				'sale_to'         => null,
				'now'             => 0,
				'variations'      => 0,
				'unpriced'        => 0,
				'children'        => 0,
				'product_url'     => '',
				'image_id'        => 0,
				'image_ok'        => false,
				'image_alt'       => '',
				'categories'      => array(),
				'default_cat'     => 0,
				'words'           => 0,
				'sku'             => '',
				'manage_stock'    => false,
				'stock_qty'       => null,
				'stock_status'    => 'instock',
				'backorders'      => 'no',
				'no_stock_at'     => 0,
				'same_name'       => 0,
			),
			$f
		);
		$out   = array();
		$add   = static function ( $code, array $args = array() ) use ( &$out ) {
			$codes = self::codes();
			$out[] = array( $code, $codes[ $code ], $args );
		};
		$type  = (string) $f['type'];
		$price = (string) $f['price'];

		// Price.
		if ( 'variable' === $type ) {
			if ( (int) $f['variations'] <= 0 || (int) $f['unpriced'] >= (int) $f['variations'] ) {
				$add( 'no_variation_price' );
			} elseif ( (int) $f['unpriced'] > 0 ) {
				$add( 'variations_unpriced', array( (int) $f['unpriced'], (int) $f['variations'] ) );
			}
		} elseif ( 'grouped' === $type ) {
			if ( (int) $f['children'] <= 0 ) {
				$add( 'grouped_empty' );
			}
		} elseif ( 'external' === $type && '' === trim( $price ) ) {
			// WooCommerce still shows the buy button of an external product without a price.
			$add( 'external_no_price' );
		} elseif ( '' === trim( $price ) ) {
			// Other product types (from other plugins) may keep their price somewhere else.
			if ( 'simple' === $type ) {
				$add( 'no_price' );
			}
		} elseif ( (float) $price <= 0 ) {
			$add( 'zero_price' );
		}

		// Sale price (simple and external products; variations are checked by WooCommerce on save).
		if ( in_array( $type, array( 'simple', 'external' ), true ) && '' !== trim( (string) $f['sale'] ) && '' !== trim( (string) $f['regular'] ) ) {
			if ( (float) $f['sale'] >= (float) $f['regular'] ) {
				$add( 'sale_not_lower', array( (string) $f['sale'], (string) $f['regular'] ) );
			} elseif ( null !== $f['sale_to'] && (int) $f['sale_to'] > 0 && (int) $f['sale_to'] < (int) $f['now'] && self::same_number( $price, $f['sale'] ) ) {
				$add( 'sale_ended', array( (int) $f['sale_to'] ) );
			}
		}

		// External / affiliate buy button.
		if ( 'external' === $type ) {
			$url = trim( (string) $f['product_url'] );
			if ( '' === $url ) {
				$add( 'external_no_url' );
			} elseif ( ! self::url_ok( $url ) ) {
				$add( 'external_bad_url', array( $url ) );
			}
		}

		// Image.
		if ( (int) $f['image_id'] <= 0 ) {
			$add( 'no_image' );
		} elseif ( ! $f['image_ok'] ) {
			$add( 'image_missing' );
		} elseif ( '' === trim( (string) $f['image_alt'] ) ) {
			$add( 'no_alt' );
		}

		// Category: none, or only the default ("Uncategorized") one.
		$cats = array_values( array_diff( array_map( 'intval', (array) $f['categories'] ), array( (int) $f['default_cat'], 0 ) ) );
		if ( ! $cats ) {
			$add( 'no_category' );
		}

		// Description.
		if ( (int) $f['words'] <= 0 ) {
			$add( 'no_description' );
		} elseif ( (int) $f['words'] < self::THIN_WORDS ) {
			$add( 'thin_description', array( (int) $f['words'] ) );
		}

		// Stock (not for variable/grouped/external: their stock lives elsewhere or does not apply).
		if ( 'simple' === $type && $f['manage_stock'] ) {
			$qty = $f['stock_qty'];
			if ( null === $qty || '' === $qty ) {
				$add( 'stock_qty_missing' );
			} else {
				$qty = (float) $qty; // Some shops sell by weight.
				if ( $qty < 0 ) {
					$add( 'negative_stock', array( $qty ) );
				}
				if ( $qty <= 0 && 'instock' === $f['stock_status'] && 'no' === $f['backorders'] ) {
					$add( 'stock_says_in', array( $qty ) );
				} elseif ( $qty > max( 0, (float) $f['no_stock_at'] ) && 'outofstock' === $f['stock_status'] ) {
					// At or below the shop's "out of stock threshold", WooCommerce sets this status itself.
					$add( 'stock_says_out', array( $qty ) );
				}
			}
		}

		if ( '' === trim( (string) $f['sku'] ) ) {
			$add( 'no_sku' );
		}
		if ( (int) $f['same_name'] > 0 ) {
			$add( 'same_name', array( (int) $f['same_name'] ) );
		}

		return $out;
	}

	/**
	 * Worst level among the issues: 'error', 'warn' or 'ok' (info only counts as ok).
	 *
	 * @param array $issues Issues from analyze().
	 * @return string
	 */
	public static function status( array $issues ) {
		$levels = array_column( $issues, 1 );
		if ( in_array( 'error', $levels, true ) ) {
			return 'error';
		}
		if ( in_array( 'warn', $levels, true ) ) {
			return 'warn';
		}
		return 'ok';
	}

	/**
	 * Is this a link a buy button can use: http(s) with a host, or a path on this site ("/go/item")?
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function url_ok( $url ) {
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- fallback outside WordPress (unit tests).
		if ( is_array( $parts ) && empty( $parts['host'] ) && empty( $parts['scheme'] ) && preg_match( '#^/[^/\s]#', $url ) ) {
			return true;
		}
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return false;
		}
		if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return false;
		}
		// A host needs a dot ("example.com") or must be localhost; "http://#" or "http://test" is a placeholder.
		$host = strtolower( $parts['host'] );
		return false !== strpos( $host, '.' ) || 'localhost' === $host;
	}

	/**
	 * Two prices that are the same number ("1000" and "1000.00").
	 *
	 * @param mixed $a Price.
	 * @param mixed $b Price.
	 * @return bool
	 */
	private static function same_number( $a, $b ) {
		return '' !== trim( (string) $a ) && '' !== trim( (string) $b ) && abs( (float) $a - (float) $b ) < 1e-6;
	}

	/**
	 * Plain text of an HTML description: tags separate words, and "&nbsp;" is a space.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function plain( $html ) {
		$html  = (string) $html;
		$clean = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html );
		$html  = null === $clean ? $html : $clean; // A huge script can hit PHP's regex limit: then keep the text.
		$html = (string) preg_replace( '#</?(?:p|div|br|li|ul|ol|h[1-6]|tr|td|th|table|section|blockquote|figure|figcaption|hr)\b[^>]*>#i', ' ', $html );
		return html_entity_decode( strip_tags( $html ), ENT_QUOTES, 'UTF-8' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- must also work without WordPress (unit tests); scripts are removed above, and the text is only counted.
	}

	/**
	 * Number of words in plain text (works for Persian and other scripts split by spaces).
	 *
	 * @param string $text Plain text.
	 * @return int
	 */
	public static function words( $text ) {
		$text = trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', (string) $text ) );
		return '' === $text ? 0 : count( explode( ' ', $text ) );
	}
}

