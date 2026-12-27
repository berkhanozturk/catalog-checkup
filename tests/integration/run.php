<?php
/**
 * Integration tests: real WooCommerce products through CCU_Check.
 *
 * LOCAL TEST SITE ONLY: creates test products, checks them and deletes them again.
 *
 *   php tests/integration/run.php /path/to/wordpress/wp-load.php
 *
 * @package CatalogCheckup
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}
$ccu_wp_load = isset( $argv[1] ) ? $argv[1] : '';
if ( ! $ccu_wp_load || ! is_file( $ccu_wp_load ) ) {
	fwrite( STDERR, "Usage: php tests/integration/run.php /path/to/wordpress/wp-load.php\n" );
	exit( 2 );
}
$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = '/';
require $ccu_wp_load;
require_once ABSPATH . 'wp-admin/includes/plugin.php';

$ccu_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
if ( ! in_array( $ccu_host, array( 'localhost', '127.0.0.1', '[::1]' ), true ) && ! preg_match( '/\.(test|local|localhost)$/', $ccu_host ) ) {
	fwrite( STDERR, "Refusing to run on {$ccu_host}: this is for local test sites.\n" );
	exit( 2 );
}
if ( ! class_exists( 'WooCommerce' ) ) {
	fwrite( STDERR, "WooCommerce must be active.\n" );
	exit( 2 );
}
if ( ! class_exists( 'CCU_Check' ) ) {
	$ccu_act = activate_plugin( 'catalog-checkup/catalog-checkup.php' );
	if ( is_wp_error( $ccu_act ) || ! class_exists( 'CCU_Check' ) ) {
		fwrite( STDERR, "Could not activate Catalog Checkup.\n" );
		exit( 2 );
	}
	echo "(activated Catalog Checkup)\n";
}

$failures = 0;
$count    = 0;
$made     = array();

/**
 * Assert.
 *
 * @param bool   $ok   Passed.
 * @param string $name Test name.
 * @param mixed  $info Shown on failure.
 */
function ccu_ok( $ok, $name, $info = null ) {
	global $failures, $count;
	++$count;
	if ( $ok ) {
		echo "ok   {$name}\n";
		return;
	}
	++$failures;
	echo "FAIL {$name}" . ( null === $info ? '' : ': ' . var_export( $info, true ) ) . "\n";
}

/**
 * Codes stored for a product after a check.
 *
 * @param int $id Product ID.
 * @return string[]
 */
function ccu_codes( $id ) {
	$r = CCU_Check::check( $id );
	return $r ? array_column( $r['issues'], 0 ) : array();
}

/**
 * Save a product and remember it for clean-up.
 *
 * @param WC_Product $p Product.
 * @return int
 */
function ccu_save( $p ) {
	global $made;
	$id     = $p->save();
	$made[] = $id;
	return $id;
}

$cat = wp_insert_term( 'CCU test category ' . wp_rand(), 'product_cat' );
$cat = is_wp_error( $cat ) ? 0 : (int) $cat['term_id'];
$img = wp_insert_attachment(
	array(
		'post_title'     => 'ccu test image',
		'post_mime_type' => 'image/jpeg',
		'post_status'    => 'inherit',
	),
	'ccu-test.jpg'
);
update_post_meta( $img, '_wp_attachment_image_alt', 'Test image' );
$desc = str_repeat( 'A fine product for testing words. ', 5 );

// 1. A healthy simple product.
$p = new WC_Product_Simple();
$p->set_name( 'CCU healthy ' . wp_rand() );
$p->set_status( 'publish' );
$p->set_regular_price( '100' );
$p->set_sku( 'ccu-ok-' . wp_rand() );
$p->set_category_ids( array( $cat ) );
$p->set_image_id( $img );
$p->set_description( $desc );
$ok = ccu_save( $p );
$c  = ccu_codes( $ok );
ccu_ok( array() === $c, 'healthy product has no issues', $c );
ccu_ok( 'ok' === get_post_meta( $ok, CCU_Check::META, true )['status'], 'healthy status stored' );

// 2. No price, no image, no category, no description, no SKU.
$p = new WC_Product_Simple();
$p->set_name( 'CCU bare ' . wp_rand() );
$p->set_status( 'publish' );
$bare = ccu_save( $p );
$c    = ccu_codes( $bare );
foreach ( array( 'no_price', 'no_image', 'no_category', 'no_description', 'no_sku' ) as $code ) {
	ccu_ok( in_array( $code, $c, true ), "bare product: $code", $c );
}
ccu_ok( 'error' === get_post_meta( $bare, CCU_Check::META, true )['status'], 'bare product is a problem' );

// 3. Sale price higher than regular. WooCommerce clears that on a normal save,
// so write it the way an import or another plugin writing post meta would.
$p = new WC_Product_Simple();
$p->set_name( 'CCU sale ' . wp_rand() );
$p->set_status( 'publish' );
$p->set_regular_price( '100' );
$sale = ccu_save( $p );
update_post_meta( $sale, '_sale_price', '150' );
update_post_meta( $sale, '_price', '150' );
wc_delete_product_transients( $sale );
ccu_ok( in_array( 'sale_not_lower', ccu_codes( $sale ), true ), 'sale higher than regular (written by an import)' );

// 4. External product with no link, then with "#".
$p = new WC_Product_External();
$p->set_name( 'CCU external ' . wp_rand() );
$p->set_status( 'publish' );
$p->set_regular_price( '50' );
$ext = ccu_save( $p );
ccu_ok( in_array( 'external_no_url', ccu_codes( $ext ), true ), 'external with empty link' );
$p = wc_get_product( $ext );
$p->set_product_url( '#' );
$p->save();
ccu_ok( in_array( 'external_bad_url', ccu_codes( $ext ), true ), 'external with # link' );
$p = wc_get_product( $ext );
$p->set_product_url( 'https://example.com/item' );
$p->save();
ccu_ok( ! array_intersect( array( 'external_no_url', 'external_bad_url' ), ccu_codes( $ext ) ), 'external with real link' );

// 5. Variable product: one variation priced, one not, one disabled without price.
$p = new WC_Product_Variable();
$p->set_name( 'CCU variable ' . wp_rand() );
$p->set_status( 'publish' );
$var = ccu_save( $p );
$c   = ccu_codes( $var );
ccu_ok( in_array( 'no_variation_price', $c, true ), 'variable without variations', $c );
foreach ( array( array( '10', 'publish' ), array( '', 'publish' ), array( '', 'private' ) ) as $vd ) {
	$v = new WC_Product_Variation();
	$v->set_parent_id( $var );
	$v->set_regular_price( $vd[0] );
	$v->set_status( $vd[1] );
	$made[] = $v->save();
}
$c = ccu_codes( $var );
ccu_ok( in_array( 'variations_unpriced', $c, true ), 'variable with one unpriced variation', $c );
$r = get_post_meta( $var, CCU_Check::META, true );
foreach ( $r['issues'] as $i ) {
	if ( 'variations_unpriced' === $i[0] ) {
		ccu_ok( array( 1, 2 ) === $i[2], 'disabled variation not counted', $i[2] );
	}
}

// 6. Stock: managed with quantity 0 but forced "instock" (as an import would).
$p = new WC_Product_Simple();
$p->set_name( 'CCU stock ' . wp_rand() );
$p->set_status( 'publish' );
$p->set_regular_price( '20' );
$p->set_manage_stock( true );
$p->set_stock_quantity( 0 );
$stock = ccu_save( $p );
update_post_meta( $stock, '_stock_status', 'instock' );
wc_delete_product_transients( $stock );
ccu_ok( in_array( 'stock_says_in', ccu_codes( $stock ), true ), 'in stock with 0 quantity' );

// 7. Same name.
$p = new WC_Product_Simple();
$p->set_name( get_the_title( $ok ) );
$p->set_status( 'publish' );
$p->set_regular_price( '100' );
$twin = ccu_save( $p );
ccu_ok( in_array( 'same_name', ccu_codes( $twin ), true ), 'same name found' );
ccu_ok( in_array( 'same_name', ccu_codes( $ok ), true ), 'same name found both ways' );

// 8. Deleted image.
$p = wc_get_product( $twin );
$p->set_image_id( 999999 );
$p->save();
ccu_ok( in_array( 'image_missing', ccu_codes( $twin ), true ), 'image id pointing nowhere' );

// 9. Drafts are not checked and lose their result.
wp_update_post(
	array(
		'ID'          => $twin,
		'post_status' => 'draft',
	)
);
ccu_ok( null === CCU_Check::check( $twin ) && '' === get_post_meta( $twin, CCU_Check::META, true ), 'draft not checked, result removed' );
ccu_ok( ! in_array( $twin, CCU_Check::product_ids(), true ) && in_array( $ok, CCU_Check::product_ids(), true ), 'product_ids has published only' );

// 10. Saving a product after a full check re-checks it at the end of the request.
update_option( CCU_Check::RUN_OPTION, array( 'started' => time(), 'finished' => time() ), false );
CCU_Check::init();
$p = wc_get_product( $sale );
$p->set_sale_price( '80' );
$p->save();
CCU_Check::run_queue();
$r = get_post_meta( $sale, CCU_Check::META, true );
ccu_ok( ! in_array( 'sale_not_lower', array_column( $r['issues'], 0 ), true ), 'saved product re-checked' );

// 10b. A product published on a schedule is checked too, and a draft loses its result.
delete_post_meta( $twin, CCU_Check::META );
wp_publish_post( $twin );
CCU_Check::run_queue();
ccu_ok( is_array( get_post_meta( $twin, CCU_Check::META, true ) ), 'published without a normal save: checked' );

// 10c. Shop-wide stock settings.
$ccu_opts = array();
foreach ( array( 'woocommerce_manage_stock', 'woocommerce_notify_no_stock_amount' ) as $o ) {
	$ccu_opts[ $o ] = get_option( $o );
}
update_option( 'woocommerce_manage_stock', 'no' );
ccu_ok( ! in_array( 'stock_says_in', ccu_codes( $stock ), true ), 'stock management off: no stock warnings' );
update_option( 'woocommerce_manage_stock', 'yes' );
update_option( 'woocommerce_notify_no_stock_amount', 5 );
$p = new WC_Product_Simple();
$p->set_name( 'CCU threshold ' . wp_rand() );
$p->set_status( 'publish' );
$p->set_regular_price( '20' );
$p->set_manage_stock( true );
$p->set_stock_quantity( 3 );
$low = ccu_save( $p );
ccu_ok( 'outofstock' === wc_get_product( $low )->get_stock_status() && ! in_array( 'stock_says_out', ccu_codes( $low ), true ), 'below the out of stock threshold: no warning' );
foreach ( $ccu_opts as $o => $v ) {
	update_option( $o, $v );
}

// 10d. Own checks, and a product that cannot be checked.
$own = static function ( $issues ) {
	$issues[] = array( 'my_check', 'warn', array() );
	return $issues;
};
$own_text = static function ( $text, $issue ) {
	return 'my_check' === $issue[0] ? 'My own text' : $text;
};
add_filter( 'ccu_product_issues', $own );
add_filter( 'ccu_issue_message', $own_text, 10, 2 );
$r = CCU_Check::check( $ok );
ccu_ok( 'My own text' === CCU_Check::message( end( $r['issues'] ) ), 'own check with its own text' );
remove_filter( 'ccu_product_issues', $own );
$boom = static function () {
	throw new Exception( 'boom' );
};
add_filter( 'ccu_product_facts', $boom );
$r = CCU_Check::check( $ok );
remove_filter( 'ccu_product_facts', $boom );
ccu_ok( array( 'check_failed' ) === array_column( $r['issues'], 0 ), 'a broken product is reported, the check goes on' );

// 11. Every message and label has text.
foreach ( array_keys( CCU_Rules::codes() ) as $code ) {
	ccu_ok( CCU_Check::label( $code ) !== $code && CCU_Check::message( array( $code, 'x', array( 1, 2 ) ) ) !== $code, "text for $code" );
}

// Clean up.
foreach ( array_reverse( $made ) as $id ) {
	wp_delete_post( $id, true );
}
wp_delete_attachment( $img, true );
if ( $cat ) {
	wp_delete_term( $cat, 'product_cat' );
}
delete_option( CCU_Check::RUN_OPTION );

echo "\n{$count} checks, {$failures} failed\n";
exit( $failures ? 1 : 0 );
