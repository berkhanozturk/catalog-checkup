<?php
/**
 * Unit tests for CATALOGCHECKUP_Rules (no WordPress needed): php tests/test-rules.php
 *
 * @package CatalogCheckup
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../includes/class-catalogcheckup-rules.php';

$pass = 0;
$fail = 0;

/**
 * Record one result.
 *
 * @param string $name Test name.
 * @param bool   $ok   Passed.
 */
function t( $name, $ok ) {
	global $pass, $fail;
	if ( $ok ) {
		++$pass;
	} else {
		++$fail;
		echo "FAIL: $name\n";
	}
}

/**
 * Codes found for these facts, on top of a healthy product.
 *
 * @param array $f Facts that differ from a healthy simple product.
 * @return string[]
 */
function codes_for( array $f ) {
	$good = array(
		'type'         => 'simple',
		'price'        => '100',
		'regular'      => '100',
		'sale'         => '',
		'now'          => 1000000,
		'image_id'     => 5,
		'image_ok'     => true,
		'image_alt'    => 'Red phone case',
		'categories'   => array( 7 ),
		'default_cat'  => 15,
		'words'        => 40,
		'sku'          => 'A1',
		'manage_stock' => false,
	);
	return array_column( CATALOGCHECKUP_Rules::analyze( array_merge( $good, $f ) ), 0 );
}

// A healthy product has nothing to report.
t( 'healthy', array() === codes_for( array() ) );
t( 'missing image is a warning', 'warn' === CATALOGCHECKUP_Rules::status( CATALOGCHECKUP_Rules::analyze( array( 'price' => '1', 'image_id' => 0, 'categories' => array( 2 ), 'words' => 30, 'sku' => 'x' ) ) ) );

// Price.
t( 'no price', array( 'no_price' ) === codes_for( array( 'price' => '' ) ) );
t( 'blank price', array( 'no_price' ) === codes_for( array( 'price' => '  ' ) ) );
t( 'zero price', array( 'zero_price' ) === codes_for( array( 'price' => '0' ) ) );
t( 'zero decimal', array( 'zero_price' ) === codes_for( array( 'price' => '0.00' ) ) );
t( 'no price is error', 'error' === CATALOGCHECKUP_Rules::status( CATALOGCHECKUP_Rules::analyze( array( 'price' => '' ) ) ) );

// Variable products.
t( 'variable none', in_array( 'no_variation_price', codes_for( array( 'type' => 'variable', 'price' => '', 'variations' => 0 ) ), true ) );
t( 'variable all unpriced', in_array( 'no_variation_price', codes_for( array( 'type' => 'variable', 'price' => '', 'variations' => 3, 'unpriced' => 3 ) ), true ) );
t( 'variable some unpriced', array( 'variations_unpriced' ) === codes_for( array( 'type' => 'variable', 'price' => '10', 'variations' => 3, 'unpriced' => 1 ) ) );
t( 'variable ok', array() === codes_for( array( 'type' => 'variable', 'price' => '10', 'variations' => 3, 'unpriced' => 0 ) ) );
t( 'variable no stock check', array() === codes_for( array( 'type' => 'variable', 'variations' => 2, 'manage_stock' => true, 'stock_qty' => null ) ) );
$v = CATALOGCHECKUP_Rules::analyze( array( 'type' => 'variable', 'variations' => 4, 'unpriced' => 1 ) );
t( 'variable args', array( 1, 4 ) === $v[0][2] );

// Grouped.
t( 'grouped empty', in_array( 'grouped_empty', codes_for( array( 'type' => 'grouped', 'price' => '', 'children' => 0 ) ), true ) );
t( 'grouped ok, no price needed', array() === codes_for( array( 'type' => 'grouped', 'price' => '', 'children' => 2 ) ) );

// Sale price.
t( 'sale equal', in_array( 'sale_not_lower', codes_for( array( 'regular' => '100', 'sale' => '100', 'price' => '100' ) ), true ) );
t( 'sale higher', in_array( 'sale_not_lower', codes_for( array( 'regular' => '100', 'sale' => '120', 'price' => '120' ) ), true ) );
t( 'sale lower ok', array() === codes_for( array( 'regular' => '100', 'sale' => '80', 'price' => '80' ) ) );
t( 'sale ended still on', array( 'sale_ended' ) === codes_for( array( 'regular' => '100', 'sale' => '80', 'price' => '80', 'sale_to' => 999, 'now' => 1000 ) ) );
t( 'sale ended and price reset', array() === codes_for( array( 'regular' => '100', 'sale' => '80', 'price' => '100', 'sale_to' => 999, 'now' => 1000 ) ) );
t( 'sale in future end', array() === codes_for( array( 'regular' => '100', 'sale' => '80', 'price' => '80', 'sale_to' => 2000, 'now' => 1000 ) ) );
t( 'sale without regular', array() === codes_for( array( 'regular' => '', 'sale' => '80', 'price' => '80' ) ) );

// External buy button.
t( 'external empty url', in_array( 'external_no_url', codes_for( array( 'type' => 'external', 'product_url' => '' ) ), true ) );
t( 'external hash url', in_array( 'external_bad_url', codes_for( array( 'type' => 'external', 'product_url' => '#' ) ), true ) );
t( 'external no scheme', in_array( 'external_bad_url', codes_for( array( 'type' => 'external', 'product_url' => 'www.example.com/p' ) ), true ) );
t( 'external javascript', in_array( 'external_bad_url', codes_for( array( 'type' => 'external', 'product_url' => 'javascript:alert(1)' ) ), true ) );
t( 'external placeholder host', in_array( 'external_bad_url', codes_for( array( 'type' => 'external', 'product_url' => 'http://test' ) ), true ) );
t( 'external ok', array() === codes_for( array( 'type' => 'external', 'product_url' => 'https://www.digikala.com/product/dkp-1/' ) ) );
t( 'external path on this site ok', array() === codes_for( array( 'type' => 'external', 'product_url' => '/go/item' ) ) );
t( 'external bare slash', in_array( 'external_bad_url', codes_for( array( 'type' => 'external', 'product_url' => '/' ) ), true ) );
t( 'external no price is only a tip', array( 'external_no_price' ) === codes_for( array( 'type' => 'external', 'product_url' => 'https://example.com/p', 'price' => '', 'regular' => '' ) ) );
t( 'unknown type without price', array() === codes_for( array( 'type' => 'other', 'price' => '', 'regular' => '' ) ) );
t( 'below the out of stock threshold', array() === codes_for( array( 'manage_stock' => true, 'stock_qty' => 3, 'stock_status' => 'outofstock', 'no_stock_at' => 5 ) ) );
t( 'above the out of stock threshold', array( 'stock_says_out' ) === codes_for( array( 'manage_stock' => true, 'stock_qty' => 6, 'stock_status' => 'outofstock', 'no_stock_at' => 5 ) ) );
t( 'half a kilo is stock', array() === codes_for( array( 'manage_stock' => true, 'stock_qty' => 0.5 ) ) );
t( 'empty paragraph has no words', 0 === CATALOGCHECKUP_Rules::words( CATALOGCHECKUP_Rules::plain( '<p>&nbsp;</p>' ) ) );
t( 'tags separate words', 4 === CATALOGCHECKUP_Rules::words( CATALOGCHECKUP_Rules::plain( '<p>one</p><p>two</p><ul><li>three</li><li>four</li></ul>' ) ) );
t( 'huge script does not hide the text', 0 < CATALOGCHECKUP_Rules::words( CATALOGCHECKUP_Rules::plain( 'Good mug <script>' . str_repeat( 'abcdefghi ', 300000 ) . '</script>' ) ) );
t( 'bold inside a word', 1 === CATALOGCHECKUP_Rules::words( CATALOGCHECKUP_Rules::plain( 'Wo<b>rd</b>' ) ) );
t( 'external persian path ok', array() === codes_for( array( 'type' => 'external', 'product_url' => 'https://shop.example.ir/محصول/1' ) ) );
t( 'simple ignores url', array() === codes_for( array( 'product_url' => '' ) ) );

// Image.
t( 'no image', array( 'no_image' ) === codes_for( array( 'image_id' => 0 ) ) );
t( 'image deleted', array( 'image_missing' ) === codes_for( array( 'image_ok' => false ) ) );
t( 'no alt', array( 'no_alt' ) === codes_for( array( 'image_alt' => ' ' ) ) );
t( 'no alt is only a tip', 'ok' === CATALOGCHECKUP_Rules::status( CATALOGCHECKUP_Rules::analyze( array( 'price' => '1', 'image_id' => 3, 'image_ok' => true, 'categories' => array( 2 ), 'words' => 30, 'sku' => 'x' ) ) ) );

// Category.
t( 'no category', array( 'no_category' ) === codes_for( array( 'categories' => array() ) ) );
t( 'only uncategorized', array( 'no_category' ) === codes_for( array( 'categories' => array( 15 ) ) ) );
t( 'uncategorized plus real', array() === codes_for( array( 'categories' => array( 15, 7 ) ) ) );

// Description.
t( 'no description', array( 'no_description' ) === codes_for( array( 'words' => 0 ) ) );
t( 'thin description', array( 'thin_description' ) === codes_for( array( 'words' => 5 ) ) );
t( 'enough words', array() === codes_for( array( 'words' => 15 ) ) );
t( 'words english', 4 === CATALOGCHECKUP_Rules::words( " Red  phone\ncase\tcover " ) );
t( 'words persian half-space kept', 3 === CATALOGCHECKUP_Rules::words( 'گوشی می‌خواهم ارزان' ) );
t( 'words nbsp', 2 === CATALOGCHECKUP_Rules::words( "a\u{00A0}b" ) );
t( 'words empty', 0 === CATALOGCHECKUP_Rules::words( "  \n " ) );

// Stock.
t( 'stock qty missing', array( 'stock_qty_missing' ) === codes_for( array( 'manage_stock' => true, 'stock_qty' => null ) ) );
t( 'stock negative', array( 'negative_stock', 'stock_says_in' ) === codes_for( array( 'manage_stock' => true, 'stock_qty' => -2, 'stock_status' => 'instock' ) ) );
t( 'stock negative out', array( 'negative_stock' ) === codes_for( array( 'manage_stock' => true, 'stock_qty' => -2, 'stock_status' => 'outofstock' ) ) );
t( 'stock zero in', array( 'stock_says_in' ) === codes_for( array( 'manage_stock' => true, 'stock_qty' => 0, 'stock_status' => 'instock' ) ) );
t( 'stock zero backorders', array() === codes_for( array( 'manage_stock' => true, 'stock_qty' => 0, 'stock_status' => 'instock', 'backorders' => 'notify' ) ) );
t( 'stock has but out', array( 'stock_says_out' ) === codes_for( array( 'manage_stock' => true, 'stock_qty' => 5, 'stock_status' => 'outofstock' ) ) );
t( 'stock ok', array() === codes_for( array( 'manage_stock' => true, 'stock_qty' => 5, 'stock_status' => 'instock' ) ) );
t( 'stock not managed', array() === codes_for( array( 'manage_stock' => false, 'stock_qty' => null, 'stock_status' => 'outofstock' ) ) );

// SKU and names.
t( 'no sku', array( 'no_sku' ) === codes_for( array( 'sku' => '' ) ) );
t( 'same name', array( 'same_name' ) === codes_for( array( 'same_name' => 2 ) ) );

// Levels and status.
foreach ( CATALOGCHECKUP_Rules::codes() as $code => $level ) {
	t( "level $code", in_array( $level, CATALOGCHECKUP_Rules::LEVELS, true ) );
}
t( 'status error wins', 'error' === CATALOGCHECKUP_Rules::status( array( array( 'a', 'warn', array() ), array( 'b', 'error', array() ) ) ) );
t( 'status warn', 'warn' === CATALOGCHECKUP_Rules::status( array( array( 'a', 'info', array() ), array( 'b', 'warn', array() ) ) ) );
t( 'status info only', 'ok' === CATALOGCHECKUP_Rules::status( array( array( 'a', 'info', array() ) ) ) );
t( 'status empty', 'ok' === CATALOGCHECKUP_Rules::status( array() ) );

// Every issue has the level listed in codes().
foreach ( CATALOGCHECKUP_Rules::analyze( array( 'price' => '', 'manage_stock' => true ) ) as $i ) {
	$codes = CATALOGCHECKUP_Rules::codes();
	t( 'issue level ' . $i[0], $codes[ $i[0] ] === $i[1] );
}

echo "rules: $pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
