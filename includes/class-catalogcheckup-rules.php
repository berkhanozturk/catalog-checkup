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
			'no_name'            => 'warn',
			'no_image'           => 'warn',
			'image_missing'      => 'warn',
			'no_category'        => 'warn',
			'no_description'     => 'warn',
			'chatbot_text'       => 'warn',
			'stock_qty_missing'  => 'warn',
			'negative_stock'     => 'warn',
			'stock_says_in'      => 'warn',
			'stock_says_out'     => 'warn',
			'check_failed'       => 'warn',
			'external_search_url'=> 'info',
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
				'name'            => null, // Null: not known, so nothing is said about it.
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
				'same_name_others'=> array(),
				'chatbot_text'    => '',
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
			} elseif ( self::is_search_url( $url ) ) {
				$add( 'external_search_url' );
			}
		}

		// Name.
		if ( null !== $f['name'] && ! self::has_text( $f['name'] ) ) {
			$add( 'no_name' );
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
		if ( '' !== (string) $f['chatbot_text'] ) {
			$add( 'chatbot_text', array( (string) $f['chatbot_text'] ) );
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
			$add( 'same_name', array( (int) $f['same_name'], (string) $f['sku'], array_values( (array) $f['same_name_others'] ) ) );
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
	 * Does this link go to a search page instead of one product?
	 *
	 * @param string $url URL that passed url_ok().
	 * @return bool
	 */
	public static function is_search_url( $url ) {
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- fallback outside WordPress (unit tests).
		if ( ! is_array( $parts ) || empty( $parts['query'] ) ) {
			return false;
		}
		parse_str( (string) $parts['query'], $query );
		$words = array();
		foreach ( array( 's', 'q', 'k', 'query', 'search', 'search_key', 'search_query', 'keyword', 'keywords', '_nkw' ) as $key ) {
			if ( isset( $query[ $key ] ) && is_string( $query[ $key ] ) && '' !== trim( $query[ $key ] ) ) {
				$words[] = $key;
			}
		}
		if ( ! $words ) {
			return false;
		}
		// Product pages can carry the words of an earlier search too, so the address itself must be a search page.
		$segments = array_filter( explode( '/', strtolower( isset( $parts['path'] ) ? (string) $parts['path'] : '' ) ), 'strlen' );
		if ( array_intersect( $segments, array( 'search', 'sch', 's' ) ) ) {
			return true;
		}
		return ! $segments && (bool) array_diff( $words, array( 'k' ) );
	}

	/**
	 * A sentence that an AI chatbot wrote to the shop owner, not to customers, for example
	 * "Sure! Here is a product description:". Only clear cases, because a wrong warning is worse
	 * than a missing one.
	 *
	 * @param string $text Plain text of one description.
	 * @return string The start of the sentence, or '' when nothing was found.
	 */
	public static function chatbot_text( $text ) {
		$text = trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', (string) $text ) );
		if ( '' === $text ) {
			return ''; // Also when the text is not valid UTF-8.
		}
		$patterns = array(
			// Introductions, only at the very start and ending with a colon.
			'/^(?:sure|certainly|of course|absolutely)\s*[,!.]\s*(?:here|below)\b[^.:]{0,120}:/iu',
			'/^here(?:\s+is|[\'’]s|\s+are)\s+(?:a|an|the|your)\b[^.:]{0,60}\b(?:description|version|text|copy)\b[^.:]{0,60}:/iu',
			'/^(?:حتماً|حتما|البته)\s*[؛،,!.]\s*(?:این|در ادامه|متن|یک)[^.:]{0,40}(?:متن|نسخه|توضیحات)[^.:]{0,100}:/u',
			// Offers and remarks anywhere in the text.
			'/\bas an ai (?:language )?model\b,? i\b/iu',
			'/\bwould you like me to (?:write|make|create|change|adjust|add|rewrite|shorten|translate)\b/iu',
			'/\blet me know if you(?:[\'’]d| would) like me to\b/iu',
			'/می[\x{200C} ]?توانم[^.:؟]{0,60}(?:متن|نسخه|توضیحات)[^.:؟]{0,60}(?:بنویسم|آماده کنم|تهیه کنم)/u',
			// Marks that ChatGPT leaves in copied text and links.
			'/\boaicite\b|contentReference\[|citeturn\d+|\bturn\d+search\d+\b|utm_source=chatgpt\.com/iu',
		);
		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $text, $m ) ) {
				return preg_match( '/^.{0,40}/u', $m[0], $short ) && $short[0] !== $m[0] ? $short[0] . '…' : $m[0];
			}
		}
		return '';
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
	 * Does this HTML show any text? Tags, spaces ("&nbsp;" too) and invisible characters do not count.
	 *
	 * @param string $html HTML, such as a product name.
	 * @return bool
	 */
	public static function has_text( $html ) {
		$text = self::plain( $html );
		// Broken UTF-8 makes the pattern fail (false): then trim() has to do.
		return '' !== trim( $text ) && 1 !== preg_match( '/^[\s\p{Z}\p{Cf}]*$/u', $text );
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

