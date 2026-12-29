<?php
/**
 * Integration tests: real WooCommerce products through CATALOGCHECKUP_Check.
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
$catalogcheckup_wp_load = isset( $argv[1] ) ? $argv[1] : '';
if ( ! $catalogcheckup_wp_load || ! is_file( $catalogcheckup_wp_load ) ) {
	fwrite( STDERR, "Usage: php tests/integration/run.php /path/to/wordpress/wp-load.php\n" );
	exit( 2 );
}
$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = '/';
require $catalogcheckup_wp_load;
require_once ABSPATH . 'wp-admin/includes/plugin.php';

$catalogcheckup_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
if ( ! in_array( $catalogcheckup_host, array( 'localhost', '127.0.0.1', '[::1]' ), true ) && ! preg_match( '/\.(test|local|localhost)$/', $catalogcheckup_host ) ) {
	fwrite( STDERR, "Refusing to run on {$catalogcheckup_host}: this is for local test sites.\n" );
	exit( 2 );
}
if ( ! class_exists( 'WooCommerce' ) ) {
	fwrite( STDERR, "WooCommerce must be active.\n" );
	exit( 2 );
}
if ( ! class_exists( 'CATALOGCHECKUP_Check' ) ) {
	$catalogcheckup_act = activate_plugin( 'catalog-checkup/catalog-checkup.php' );
	if ( is_wp_error( $catalogcheckup_act ) || ! class_exists( 'CATALOGCHECKUP_Check' ) ) {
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
function catalogcheckup_ok( $ok, $name, $info = null ) {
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
function catalogcheckup_codes( $id ) {
	$r = CATALOGCHECKUP_Check::check( $id );
	return $r ? array_column( $r['issues'], 0 ) : array();
}

/**
 * Save a product and remember it for clean-up.
 *
 * @param WC_Product $p Product.
 * @return int
 */
function catalogcheckup_save( $p ) {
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
	'catalogcheckup-test.jpg'
);
update_post_meta( $img, '_wp_attachment_image_alt', 'Test image' );
$desc = str_repeat( 'A fine product for testing words. ', 5 );

// 1. A healthy simple product.
$p = new WC_Product_Simple();
$p->set_name( 'CCU healthy ' . wp_rand() );
$p->set_status( 'publish' );
$p->set_regular_price( '100' );
$p->set_sku( 'catalogcheckup-ok-' . wp_rand() );
$p->set_category_ids( array( $cat ) );
$p->set_image_id( $img );
$p->set_description( $desc );
$ok = catalogcheckup_save( $p );
$c  = catalogcheckup_codes( $ok );
catalogcheckup_ok( array() === $c, 'healthy product has no issues', $c );
catalogcheckup_ok( 'ok' === get_post_meta( $ok, CATALOGCHECKUP_Check::META, true )['status'], 'healthy status stored' );

// 2. No price, no image, no category, no description, no SKU.
$p = new WC_Product_Simple();
$p->set_name( 'CCU bare ' . wp_rand() );
$p->set_status( 'publish' );
$bare = catalogcheckup_save( $p );
$c    = catalogcheckup_codes( $bare );
foreach ( array( 'no_price', 'no_image', 'no_category', 'no_description', 'no_sku' ) as $code ) {
	catalogcheckup_ok( in_array( $code, $c, true ), "bare product: $code", $c );
}
catalogcheckup_ok( 'error' === get_post_meta( $bare, CATALOGCHECKUP_Check::META, true )['status'], 'bare product is a problem' );

// 3. Sale price higher than regular. WooCommerce clears that on a normal save,
// so write it the way an import or another plugin writing post meta would.
$p = new WC_Product_Simple();
$p->set_name( 'CCU sale ' . wp_rand() );
$p->set_status( 'publish' );
$p->set_regular_price( '100' );
$sale = catalogcheckup_save( $p );
update_post_meta( $sale, '_sale_price', '150' );
update_post_meta( $sale, '_price', '150' );
wc_delete_product_transients( $sale );
catalogcheckup_ok( in_array( 'sale_not_lower', catalogcheckup_codes( $sale ), true ), 'sale higher than regular (written by an import)' );

// 4. External product with no link, then with "#".
$p = new WC_Product_External();
$p->set_name( 'CCU external ' . wp_rand() );
$p->set_status( 'publish' );
$p->set_regular_price( '50' );
$ext = catalogcheckup_save( $p );
catalogcheckup_ok( in_array( 'external_no_url', catalogcheckup_codes( $ext ), true ), 'external with empty link' );
$p = wc_get_product( $ext );
$p->set_product_url( '#' );
$p->save();
catalogcheckup_ok( in_array( 'external_bad_url', catalogcheckup_codes( $ext ), true ), 'external with # link' );
$p = wc_get_product( $ext );
$p->set_product_url( 'https://example.com/item' );
$p->save();
catalogcheckup_ok( ! array_intersect( array( 'external_no_url', 'external_bad_url' ), catalogcheckup_codes( $ext ) ), 'external with real link' );

// 5. Variable product: one variation priced, one not, one disabled without price.
$p = new WC_Product_Variable();
$p->set_name( 'CCU variable ' . wp_rand() );
$p->set_status( 'publish' );
$var = catalogcheckup_save( $p );
$c   = catalogcheckup_codes( $var );
catalogcheckup_ok( in_array( 'no_variation_price', $c, true ), 'variable without variations', $c );
foreach ( array( array( '10', 'publish' ), array( '', 'publish' ), array( '', 'private' ) ) as $vd ) {
	$v = new WC_Product_Variation();
	$v->set_parent_id( $var );
	$v->set_regular_price( $vd[0] );
	$v->set_status( $vd[1] );
	$made[] = $v->save();
}
$c = catalogcheckup_codes( $var );
catalogcheckup_ok( in_array( 'variations_unpriced', $c, true ), 'variable with one unpriced variation', $c );
$r = get_post_meta( $var, CATALOGCHECKUP_Check::META, true );
foreach ( $r['issues'] as $i ) {
	if ( 'variations_unpriced' === $i[0] ) {
		catalogcheckup_ok( array( 1, 2 ) === $i[2], 'disabled variation not counted', $i[2] );
	}
}

// 6. Stock: managed with quantity 0 but forced "instock" (as an import would).
$p = new WC_Product_Simple();
$p->set_name( 'CCU stock ' . wp_rand() );
$p->set_status( 'publish' );
$p->set_regular_price( '20' );
$p->set_manage_stock( true );
$p->set_stock_quantity( 0 );
$stock = catalogcheckup_save( $p );
update_post_meta( $stock, '_stock_status', 'instock' );
wc_delete_product_transients( $stock );
catalogcheckup_ok( in_array( 'stock_says_in', catalogcheckup_codes( $stock ), true ), 'in stock with 0 quantity' );

// 7. Same name.
$p = new WC_Product_Simple();
$p->set_name( get_the_title( $ok ) );
$p->set_status( 'publish' );
$p->set_regular_price( '100' );
$twin = catalogcheckup_save( $p );
catalogcheckup_ok( in_array( 'same_name', catalogcheckup_codes( $twin ), true ), 'same name found' );
catalogcheckup_ok( in_array( 'same_name', catalogcheckup_codes( $ok ), true ), 'same name found both ways' );
$issue = array();
foreach ( CATALOGCHECKUP_Check::check( $twin )['issues'] as $i ) {
	if ( 'same_name' === $i[0] ) {
		$issue = $i;
	}
}
$text = CATALOGCHECKUP_Check::message( $issue );
catalogcheckup_ok( false !== strpos( $text, (string) get_post_meta( $ok, '_sku', true ) ), 'same name shows the SKU of the other product', $text );
$text = CATALOGCHECKUP_Check::message( array( 'same_name', 'info', array( 1 ) ) );
catalogcheckup_ok( false !== strpos( $text, '1' ) && false === strpos( $text, 'SKU:' ), 'a result stored by an older version still reads well', $text );

// Leftover chatbot text, in either description.
foreach ( array( 'set_description', 'set_short_description' ) as $setter ) {
	$p = wc_get_product( $bare );
	$p->set_description( $desc );
	$p->set_short_description( '' );
	$p->$setter( '<p class="lead">حتماً؛ این متن برای صفحه محصول فروشگاهی مناسب است:</p>' . $desc );
	$p->save();
	catalogcheckup_ok( in_array( 'chatbot_text', catalogcheckup_codes( $bare ), true ), "chatbot text found: $setter" );
}
$p = wc_get_product( $bare );
$p->set_description( $desc );
$p->set_short_description( '' );
$p->save();
catalogcheckup_ok( ! in_array( 'chatbot_text', catalogcheckup_codes( $bare ), true ), 'chatbot warning goes away when fixed' );

// A buy button that goes to a search page is a tip.
$p = wc_get_product( $ext );
$p->set_product_url( 'https://example.com/products/search?search_key=Red%20lamp' );
$p->save();
catalogcheckup_ok( in_array( 'external_search_url', catalogcheckup_codes( $ext ), true ), 'search link found' );

// 8. Deleted image.
$p = wc_get_product( $twin );
$p->set_image_id( 999999 );
$p->save();
catalogcheckup_ok( in_array( 'image_missing', catalogcheckup_codes( $twin ), true ), 'image id pointing nowhere' );

// 9. Drafts are not checked and lose their result.
wp_update_post(
	array(
		'ID'          => $twin,
		'post_status' => 'draft',
	)
);
catalogcheckup_ok( null === CATALOGCHECKUP_Check::check( $twin ) && '' === get_post_meta( $twin, CATALOGCHECKUP_Check::META, true ), 'draft not checked, result removed' );
catalogcheckup_ok( ! in_array( $twin, CATALOGCHECKUP_Check::product_ids(), true ) && in_array( $ok, CATALOGCHECKUP_Check::product_ids(), true ), 'product_ids has published only' );

// 10. Saving a product after a full check re-checks it at the end of the request.
update_option( CATALOGCHECKUP_Check::RUN_OPTION, array( 'started' => time(), 'finished' => time() ), false );
CATALOGCHECKUP_Check::init();
$p = wc_get_product( $sale );
$p->set_sale_price( '80' );
$p->save();
CATALOGCHECKUP_Check::run_queue();
$r = get_post_meta( $sale, CATALOGCHECKUP_Check::META, true );
catalogcheckup_ok( ! in_array( 'sale_not_lower', array_column( $r['issues'], 0 ), true ), 'saved product re-checked' );

// 10b. A product published on a schedule is checked too, and a draft loses its result.
delete_post_meta( $twin, CATALOGCHECKUP_Check::META );
wp_publish_post( $twin );
CATALOGCHECKUP_Check::run_queue();
catalogcheckup_ok( is_array( get_post_meta( $twin, CATALOGCHECKUP_Check::META, true ) ), 'published without a normal save: checked' );

// 10c. Shop-wide stock settings.
$catalogcheckup_opts = array();
foreach ( array( 'woocommerce_manage_stock', 'woocommerce_notify_no_stock_amount' ) as $o ) {
	$catalogcheckup_opts[ $o ] = get_option( $o );
}
update_option( 'woocommerce_manage_stock', 'no' );
catalogcheckup_ok( ! in_array( 'stock_says_in', catalogcheckup_codes( $stock ), true ), 'stock management off: no stock warnings' );
update_option( 'woocommerce_manage_stock', 'yes' );
update_option( 'woocommerce_notify_no_stock_amount', 5 );
$p = new WC_Product_Simple();
$p->set_name( 'CCU threshold ' . wp_rand() );
$p->set_status( 'publish' );
$p->set_regular_price( '20' );
$p->set_manage_stock( true );
$p->set_stock_quantity( 3 );
$low = catalogcheckup_save( $p );
catalogcheckup_ok( 'outofstock' === wc_get_product( $low )->get_stock_status() && ! in_array( 'stock_says_out', catalogcheckup_codes( $low ), true ), 'below the out of stock threshold: no warning' );
foreach ( $catalogcheckup_opts as $o => $v ) {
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
add_filter( 'catalogcheckup_product_issues', $own );
add_filter( 'catalogcheckup_issue_message', $own_text, 10, 2 );
$r = CATALOGCHECKUP_Check::check( $ok );
catalogcheckup_ok( 'My own text' === CATALOGCHECKUP_Check::message( end( $r['issues'] ) ), 'own check with its own text' );
remove_filter( 'catalogcheckup_product_issues', $own );
$boom = static function () {
	throw new Exception( 'boom' );
};
add_filter( 'catalogcheckup_product_facts', $boom );
$r = CATALOGCHECKUP_Check::check( $ok );
remove_filter( 'catalogcheckup_product_facts', $boom );
catalogcheckup_ok( array( 'check_failed' ) === array_column( $r['issues'], 0 ), 'a broken product is reported, the check goes on' );

// 11. Every message and label has text.
foreach ( array_keys( CATALOGCHECKUP_Rules::codes() ) as $code ) {
	catalogcheckup_ok( CATALOGCHECKUP_Check::label( $code ) !== $code && CATALOGCHECKUP_Check::message( array( $code, 'x', array( 1, 2 ) ) ) !== $code, "text for $code" );
}

// 12. The report screen, in each state it can be in.
require_once ABSPATH . 'wp-admin/includes/admin.php';
$admins = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
	)
);
wp_set_current_user( $admins[0]->ID );
/**
 * The report for only these products.
 *
 * @param int[] $ids Products.
 * @param array $get Query parameters.
 * @return string
 */
function catalogcheckup_report( $ids, $get = array() ) {
	$only = static function ( $q ) use ( $ids ) {
		if ( 'product' === $q->get( 'post_type' ) ) {
			$q->set( 'post__in', $ids );
		}
	};
	add_action( 'pre_get_posts', $only );
	$_GET = $get;
	ob_start();
	CATALOGCHECKUP_Admin::render();
	$html = ob_get_clean();
	$_GET = array();
	remove_action( 'pre_get_posts', $only );
	return $html;
}
$tip = static function ( $name, $url ) use ( $cat, $img, $desc ) {
	$p = new WC_Product_External();
	$p->set_name( $name );
	$p->set_status( 'publish' );
	$p->set_category_ids( array( $cat ) );
	$p->set_image_id( $img );
	$p->set_description( $desc );
	$p->set_product_url( $url );
	return catalogcheckup_save( $p );
};
$tips = array( $tip( 'CCU tip <b>one</b> ' . wp_rand(), 'https://example.com/p/1' ), $tip( 'CCU tip two ' . wp_rand(), 'https://example.com/search?q=two' ) );
foreach ( array_merge( $tips, array( $ok, $bare, $twin ) ) as $id ) {
	CATALOGCHECKUP_Check::check( $id );
}

$h = catalogcheckup_report( array( 0 ) );
catalogcheckup_ok( false !== strpos( $h, 'catalogcheckup-is-new' ) && false !== strpos( $h, 'id="catalogcheckup-start"' ) && false === strpos( $h, '<table' ), 'report: nothing checked yet' );

$h = catalogcheckup_report( $tips );
catalogcheckup_ok( false !== strpos( $h, 'Nothing urgent' ) && false !== strpos( $h, 'issue=external_no_price' ), 'report: only tips says so and lists them' );
catalogcheckup_ok( false === strpos( $h, '<table' ) && false === strpos( $h, 'No products here' ), 'report: only tips has no empty list' );

update_option( CATALOGCHECKUP_Check::RUN_OPTION, array( 'started' => time(), 'finished' => 0 ), false );
$h = catalogcheckup_report( $tips );
catalogcheckup_ok( false === strpos( $h, 'Nothing urgent' ) && false !== strpos( $h, 'The check is not complete' ), 'report: a stopped check does not say all is well' );
update_option( CATALOGCHECKUP_Check::RUN_OPTION, array( 'started' => time(), 'finished' => time() ), false );

$h = catalogcheckup_report( $tips, array( 'show' => 'tips' ) );
catalogcheckup_ok( 2 === substr_count( $h, 'catalogcheckup-tip"' ) && false === strpos( $h, 'catalogcheckup-good"' ), 'report: products with tips are not marked OK' );
catalogcheckup_ok( false === strpos( $h, '<b>one</b>' ), 'report: product names are escaped' );

$h    = catalogcheckup_report( $tips, array( 'issue' => 'external_no_price' ) );
$text = esc_html( CATALOGCHECKUP_Check::message( array( 'external_no_price', 'info', array() ) ) );
catalogcheckup_ok( 1 === substr_count( $h, $text ) && 2 === substr_count( $h, 'data-product=' ), 'report: the same text is shown once, not per product' );
catalogcheckup_ok( false !== strpos( $h, '<details>' ), 'report: other things found are kept, folded' );

$h = catalogcheckup_report( array( $ok, $twin ), array( 'issue' => 'same_name' ) );
catalogcheckup_ok( 2 === substr_count( $h, 'have exactly the same name' ), 'report: a text with details stays with its product' );

$h = catalogcheckup_report( array_merge( $tips, array( $bare ) ) );
catalogcheckup_ok( false !== strpos( $h, 'catalogcheckup-is-error' ) && 1 === substr_count( $h, 'data-product=' ), 'report: problems first' );
catalogcheckup_ok( strpos( $h, 'issue=no_price' ) < strpos( $h, 'issue=no_image' ) && strpos( $h, 'issue=no_image' ) < strpos( $h, 'issue=no_sku' ), 'report: problems, then warnings, then tips' );

$h = catalogcheckup_report( $tips, array( 'show' => 'nonsense', 'issue' => '<script>' ) );
catalogcheckup_ok( false !== strpos( $h, 'Nothing urgent' ) && false === strpos( $h, '<script' ), 'report: unknown filters show the overview' );
$h = catalogcheckup_report( $tips, array( 'issue' => 'no_price' ) );
catalogcheckup_ok( false !== strpos( $h, 'No products here' ), 'report: a kind that is fixed says so' );

// 13. Tips that do not matter for this shop can be hidden.
$had = get_option( CATALOGCHECKUP_Admin::HIDDEN_OPTION, null );
delete_option( CATALOGCHECKUP_Admin::HIDDEN_OPTION );
$h = catalogcheckup_report( $tips, array( 'issue' => 'external_no_price' ) );
catalogcheckup_ok( false !== strpos( $h, 'Hide this tip' ) && false !== strpos( $h, 'name="_wpnonce"' ), 'hide: a tip has the button' );
$h = catalogcheckup_report( array( $bare ), array( 'issue' => 'no_price' ) ) . catalogcheckup_report( array( $bare ), array( 'issue' => 'no_image' ) );
catalogcheckup_ok( false === strpos( $h, 'Hide this tip' ), 'hide: a problem or warning has no button' );
catalogcheckup_ok( ! CATALOGCHECKUP_Admin::set_hidden( 'no_price', true ) && ! CATALOGCHECKUP_Admin::set_hidden( 'no_image', true ) && ! CATALOGCHECKUP_Admin::set_hidden( 'nonsense', true ) && array() === CATALOGCHECKUP_Admin::hidden(), 'hide: only tips can be hidden' );
update_option( CATALOGCHECKUP_Admin::HIDDEN_OPTION, array( 'no_price', 'nonsense', array( 'x' ) ), false );
catalogcheckup_ok( array() === CATALOGCHECKUP_Admin::hidden(), 'hide: a broken setting never hides a problem' );

$before = get_post_meta( $tips[0], CATALOGCHECKUP_Check::META, true );
catalogcheckup_ok( CATALOGCHECKUP_Admin::set_hidden( 'external_no_price', true ), 'hide: a tip can be hidden' );
$h = catalogcheckup_report( $tips );
catalogcheckup_ok( strpos( $h, 'issue=external_no_price' ) > strpos( $h, 'id="catalogcheckup-hidden"' ) && false !== strpos( $h, 'Show again' ), 'hide: a hidden tip is only in the list at the bottom' );
catalogcheckup_ok( false !== strpos( $h, 'issue=external_search_url' ), 'hide: other tips stay' );
$h = catalogcheckup_report( $tips, array( 'show' => 'all' ) );
catalogcheckup_ok( false === strpos( $h, $text ), 'hide: products no longer show it' );
$h = catalogcheckup_report( $tips, array( 'issue' => 'external_no_price' ) );
catalogcheckup_ok( 2 === substr_count( $h, 'data-product=' ) && false !== strpos( $h, 'Show this tip again' ), 'hide: its own page still works' );
$h = catalogcheckup_report( array( $bare ) );
catalogcheckup_ok( false !== strpos( $h, 'issue=no_price"' ), 'hide: problems are still shown' );
foreach ( array_keys( CATALOGCHECKUP_Rules::codes(), 'info', true ) as $code ) {
	CATALOGCHECKUP_Admin::set_hidden( $code, true );
}
$h = catalogcheckup_report( $tips );
catalogcheckup_ok( false !== strpos( $h, 'Everything looks good' ) && false !== strpos( $h, 'Some tips are hidden' ), 'hide: when all tips are hidden the report says so' );
foreach ( CATALOGCHECKUP_Admin::hidden() as $code ) {
	CATALOGCHECKUP_Admin::set_hidden( $code, false );
}
$h = catalogcheckup_report( $tips );
catalogcheckup_ok( array() === CATALOGCHECKUP_Admin::hidden() && false === strpos( $h, 'id="catalogcheckup-hidden"' ) && false !== strpos( $h, 'issue=external_no_price' ), 'hide: a tip can be shown again' );
catalogcheckup_ok( get_post_meta( $tips[0], CATALOGCHECKUP_Check::META, true ) === $before, 'hide: stored results are not touched' );
null === $had ? delete_option( CATALOGCHECKUP_Admin::HIDDEN_OPTION ) : update_option( CATALOGCHECKUP_Admin::HIDDEN_OPTION, $had, false );

// A sale price that is not lower: WooCommerce does not call it a sale, and the message says so.
$sale = new WC_Product_Simple();
$sale->set_regular_price( '60' );
$sale->set_sale_price( '75' );
catalogcheckup_ok( ! $sale->is_on_sale(), 'sale: WooCommerce ignores a sale price that is not lower' );
$t = CATALOGCHECKUP_Check::message( array( 'sale_not_lower', 'error', array( '75', '60' ) ) );
catalogcheckup_ok( false !== strpos( $t, 'does not treat it as a sale' ) && false === strpos( $t, 'badge' ), 'sale: the message says what really happens', $t );

// Digits of the language, such as Persian.
catalogcheckup_ok( 'A-12, 3' === CATALOGCHECKUP_Check::digits( 'A-12, 3' ), 'digits: unchanged in English' );
$own  = '۰۱۲۳۴۵۶۷۸۹';
$fake = static function ( $t, $source, $domain ) use ( &$own ) {
	return 'catalog-checkup' === $domain && '0123456789' === $source ? $own : $t;
};
add_filter( 'gettext', $fake, 10, 3 );
catalogcheckup_ok( '۲۸۸ of ۱۰' === CATALOGCHECKUP_Check::digits( '288 of 10' ), 'digits: written in the language' );
$t = CATALOGCHECKUP_Check::message( array( 'same_name', 'info', array( 2, 'AB-10', array( 'AB-11', '#42' ) ) ) );
catalogcheckup_ok( false !== strpos( $t, '۲' ) && false !== strpos( $t, 'AB-10' ) && false !== strpos( $t, 'AB-11, #42' ), 'digits: SKUs keep their digits', $t );
$t = CATALOGCHECKUP_Check::message( array( 'external_bad_url', 'error', array( 'shop/12' ) ) );
catalogcheckup_ok( false !== strpos( $t, 'shop/12' ), 'digits: links keep their digits', $t );
$t = CATALOGCHECKUP_Check::message( array( 'sale_not_lower', 'error', array( '75', '60' ) ) );
catalogcheckup_ok( false !== strpos( $t, '۷۵' ) && false !== strpos( $t, '۶۰' ), 'digits: prices are written in the language', $t );
$h = catalogcheckup_report( array( $bare ) );
catalogcheckup_ok( false !== strpos( $h, 'Problems (۱)' ), 'digits: counts in the report' );
catalogcheckup_ok( ! preg_match( '/(?:href|value|data-product)="[^"]*[۰-۹]/u', $h ), 'digits: never in links or form values' );
$own = '۰۱۲';
catalogcheckup_ok( '288' === CATALOGCHECKUP_Check::digits( '288' ), 'digits: an incomplete translation is ignored' );
remove_filter( 'gettext', $fake, 10 );

// 14. The Excel report.

/**
 * Rows of the Excel report for these products only.
 *
 * @param int[] $ids Product IDs.
 * @return array
 */
function catalogcheckup_rows( $ids ) {
	$only = static function ( $q ) use ( $ids ) {
		if ( 'product' === $q->get( 'post_type' ) ) {
			$q->set( 'post__in', $ids );
		}
	};
	add_action( 'pre_get_posts', $only );
	$rows = CATALOGCHECKUP_Admin::export_rows();
	remove_action( 'pre_get_posts', $only );
	return $rows;
}
$h = catalogcheckup_report( array_merge( $tips, array( $bare ) ) );
catalogcheckup_ok( false !== strpos( $h, 'Download for Excel' ) && false !== strpos( $h, 'value="catalogcheckup_export"' ), 'excel: the report has the button' );
$rows = catalogcheckup_rows( array_merge( $tips, array( $bare ) ) );
$want = 0;
foreach ( array_merge( $tips, array( $bare ) ) as $id ) {
	$want += count( get_post_meta( $id, CATALOGCHECKUP_Check::META, true )['issues'] );
}
catalogcheckup_ok( $want > 3 && count( $rows ) === $want, 'excel: one row per thing found', array( count( $rows ), $want ) );
$levels = array_column( array_column( $rows, 0 ), 'style' );
$sorted = $levels;
usort(
	$sorted,
	static function ( $a, $b ) {
		$order = array( 'error', 'warn', 'own' );
		return array_search( $a, $order, true ) <=> array_search( $b, $order, true );
	}
);
catalogcheckup_ok( 'error' === $levels[0] && 'own' === end( $levels ) && $levels === $sorted, 'excel: problems, then warnings, then tips', $levels );
catalogcheckup_ok( 'No price' === $rows[0][3]['text'] && 0 === strpos( $rows[0][4]['text'], 'No price. WooCommerce hides' ), 'excel: says what was found and what it means', $rows[0] );
catalogcheckup_ok( get_permalink( $bare ) === $rows[0][6]['url'] && false !== strpos( $rows[0][5]['url'], 'post=' . $bare . '&action=edit' ), 'excel: links to edit and view the product', $rows[0] );
CATALOGCHECKUP_Admin::set_hidden( 'external_no_price', true );
catalogcheckup_ok( ! in_array( CATALOGCHECKUP_Check::label( 'external_no_price' ), array_column( array_column( catalogcheckup_rows( $tips ), 3 ), 'text' ), true ), 'excel: hidden tips are left out' );
CATALOGCHECKUP_Admin::set_hidden( 'external_no_price', false );
wp_update_post(
	array(
		'ID'         => $bare,
		'post_title' => 'Mug &amp; <b>spoon</b>',
	)
);
update_post_meta( $bare, '_sku', '00123' );
$own_check = static function ( $issues ) {
	$issues[] = array( 'my_own', 'error', array() );
	return $issues;
};
add_filter( 'catalogcheckup_product_issues', $own_check );
CATALOGCHECKUP_Check::check( $bare );
remove_filter( 'catalogcheckup_product_issues', $own_check );
$rows = catalogcheckup_rows( array_merge( $tips, array( $bare ) ) );
catalogcheckup_ok( 'Mug & spoon' === $rows[0][1] && '00123' === $rows[0][2], 'excel: plain product name, SKU with its zeros', $rows[0] );
catalogcheckup_ok( in_array( 'my_own', array_column( array_column( $rows, 3 ), 'text' ), true ), 'excel: checks added by other code are included' );

// The same code can have another text for each product: every row must say what the report on the screen says.
$many  = array(
	array( 'my_size', 'warn', array( 'XL' ) ),
	array( 'my_size', 'warn', array() ),
	array( 'my_size', 'warn' ),
	array( 'my_size', 'error', array() ),
	array( 'my_size', 'warn', array( 'S' ) ),
	array( 'my_size', 'warn', array() ),
);
$sized = array();
foreach ( $many as $n => $issue ) {
	$p = new WC_Product_Simple();
	$p->set_name( 'Sized ' . $n );
	$p->set_regular_price( '5' );
	$sized[ catalogcheckup_save( $p ) ] = $issue;
}
$own_check = static function ( $issues, $product ) use ( $sized ) {
	return array( $sized[ $product->get_id() ] );
};
$own_text  = static function ( $text, $issue ) {
	return 'my_size' === $issue[0] ? $issue[1] . ': ' . ( empty( $issue[2] ) ? 'no size' : 'size ' . $issue[2][0] ) : $text;
};
add_filter( 'catalogcheckup_product_issues', $own_check, 10, 2 );
array_map( array( 'CATALOGCHECKUP_Check', 'check' ), array_keys( $sized ) );
remove_filter( 'catalogcheckup_product_issues', $own_check, 10 );
add_filter( 'catalogcheckup_issue_message', $own_text, 10, 2 );
$got = array();
foreach ( catalogcheckup_rows( array_keys( $sized ) ) as $row ) {
	$got[ $row[1] ] = $row[4]['text'];
}
ksort( $got );
$want = array( 'warn: size XL', 'warn: no size', 'warn: no size', 'error: no size', 'warn: size S', 'warn: no size' );
catalogcheckup_ok( array_values( $got ) === $want, 'excel: every product has its own text, with or without details and at any level', $got );
$h = catalogcheckup_report( array_keys( $sized ) );
foreach ( array_count_values( $want ) as $text => $times ) {
	catalogcheckup_ok( substr_count( $h, $text ) === $times, 'excel: the report on the screen says the same, ' . $text, substr_count( $h, $text ) );
}
remove_filter( 'catalogcheckup_issue_message', $own_text, 10 );
foreach ( array_keys( CATALOGCHECKUP_Rules::codes(), 'info', true ) as $code ) {
	CATALOGCHECKUP_Admin::set_hidden( $code, true );
}
catalogcheckup_ok( false === strpos( catalogcheckup_report( $tips ), 'Download for Excel' ) && array() === catalogcheckup_rows( $tips ), 'excel: no button when there is nothing to export' );
foreach ( CATALOGCHECKUP_Admin::hidden() as $code ) {
	CATALOGCHECKUP_Admin::set_hidden( $code, false );
}

// Shops with more than one language. Polylang gives a list that does not name a language only one of them.
$langs = array();
foreach ( array( 'en', 'en', 'xx' ) as $n => $lang ) {
	$p = new WC_Product_Simple();
	$p->set_name( 'Model X100' );
	$p->set_regular_price( '5' );
	$p->set_sku( 'cc-lang-' . $n );
	$langs[ catalogcheckup_save( $p ) ] = $lang;
}
list( $en1, $en2, $xx ) = array_keys( $langs );
if ( ! function_exists( 'pll_get_post_language' ) ) {
	/**
	 * Stands in for Polylang's function.
	 *
	 * @param int $id Post ID.
	 * @return string|false
	 */
	function pll_get_post_language( $id ) {
		return $GLOBALS['langs'][ $id ] ?? false;
	}
}
$one_language = static function ( $q ) use ( $langs ) {
	if ( 'product' === $q->get( 'post_type' ) ) {
		$lang = $q->query_vars['lang'] ?? 'en';
		if ( '' !== $lang ) {
			$other = array_keys( array_diff( $langs, array( $lang ) ) );
			if ( $q->get( 'post__in' ) ) {
				$q->set( 'post__in', array_merge( array( 0 ), array_diff( $q->get( 'post__in' ), $other ) ) );
			} else {
				$q->set( 'post__not_in', $other );
			}
		}
	}
};
add_action( 'pre_get_posts', $one_language, 20 );
catalogcheckup_ok( array() === array_diff( array_keys( $langs ), CATALOGCHECKUP_Check::product_ids() ), 'languages: the full check covers every language' );
$same = array();
foreach ( $langs as $id => $lang ) {
	foreach ( CATALOGCHECKUP_Check::check( $id )['issues'] as $i ) {
		if ( 'same_name' === $i[0] ) {
			$same[ $id ] = $i[2][2];
		}
	}
}
catalogcheckup_ok( array( $en1 => array( 'cc-lang-1' ), $en2 => array( 'cc-lang-0' ) ) === $same, 'languages: a translation with the same name is not a duplicate', $same );
$h = catalogcheckup_report( array_keys( $langs ), array( 'show' => 'all' ) );
catalogcheckup_ok( false !== strpos( $h, 'data-product="' . $xx . '"' ), 'languages: the report shows every language' );
remove_action( 'pre_get_posts', $one_language, 20 );

// No name. WordPress may clean a name on save, so the odd ones go straight into the database, like an import does.
$p = new WC_Product_Simple();
$p->set_name( 'CCU no name ' . wp_rand() );
$p->set_status( 'publish' );
$p->set_regular_price( '100' );
$p->set_description( 'A product with a description but no name.' );
$nameless = catalogcheckup_save( $p );
catalogcheckup_ok( ! in_array( 'no_name', catalogcheckup_codes( $nameless ), true ), 'a named product has no name warning' );
foreach ( array( '', '   ', '<b></b>', "\u{00A0}", '&nbsp;' ) as $name ) {
	$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_title' => $name ), array( 'ID' => $nameless ) );
	clean_post_cache( $nameless );
	$codes = catalogcheckup_codes( $nameless );
	catalogcheckup_ok( 1 === count( array_keys( $codes, 'no_name', true ) ) && ! in_array( 'same_name', $codes, true ), 'no name: ' . wp_json_encode( $name ), $codes );
	catalogcheckup_ok( false !== strpos( catalogcheckup_report( array( $nameless ) ), '<bdi>#' . $nameless . '</bdi>' ), 'no name: the report shows the product ID, ' . wp_json_encode( $name ) );
	catalogcheckup_ok( '#' . $nameless === catalogcheckup_rows( array( $nameless ) )[0][1], 'no name: so does the Excel file, ' . wp_json_encode( $name ) );
}
// Code that gives its own facts and knows nothing about names must not cause a warning.
$own_facts = static function ( $f ) {
	unset( $f['name'] );
	return $f;
};
add_filter( 'catalogcheckup_product_facts', $own_facts );
catalogcheckup_ok( ! in_array( 'no_name', catalogcheckup_codes( $nameless ), true ), 'no name: other code that leaves the name out gets no warning' );
remove_filter( 'catalogcheckup_product_facts', $own_facts );

// A batch looks all names up at once. It must find exactly what a search per product finds.
$name_ids = array();
$run_id   = wp_rand();
foreach ( array( "CCU batch A $run_id", "CCU batch A $run_id", "CCU batch B $run_id", "ccu BATCH b $run_id", "CCU batch C $run_id", "CCU batch D 1 $run_id", "CCU batch D ۱ $run_id", "CCU caf\u{00E9} $run_id", "CCU cafe $run_id", "CCU quote's \"x\" $run_id" ) as $name ) {
	$p = new WC_Product_Simple();
	$p->set_name( $name );
	$p->set_status( 'publish' );
	$p->set_regular_price( '10' );
	$name_ids[] = catalogcheckup_save( $p );
}
$found_names = static function () use ( $name_ids ) {
	$out = array();
	foreach ( $name_ids as $id ) {
		$out[ $id ] = array();
		foreach ( CATALOGCHECKUP_Check::check( $id )['issues'] as $i ) {
			if ( 'same_name' === $i[0] ) {
				$out[ $id ] = $i[2];
			}
		}
	}
	return $out;
};
CATALOGCHECKUP_Check::look_up_names( array() );
$one_by_one = $found_names();
CATALOGCHECKUP_Check::look_up_names( $name_ids );
catalogcheckup_ok( $one_by_one === $found_names(), 'same name: a batch finds what single searches find', $one_by_one );
CATALOGCHECKUP_Check::look_up_names( array_slice( $name_ids, 1, 3 ) );
catalogcheckup_ok( $one_by_one === $found_names(), 'same name: also when the other product is in another batch' );
catalogcheckup_ok( 1 === $one_by_one[ $name_ids[0] ][0] && array() === $one_by_one[ $name_ids[4] ], 'same name: twins are found, a name of its own is not' );
CATALOGCHECKUP_Check::look_up_names( array( $name_ids[4], $name_ids[9] ) );
$text = '';
$log  = static function ( $sql ) use ( &$text ) {
	$text .= $sql . "\n";
	return $sql;
};
add_filter( 'query', $log );
CATALOGCHECKUP_Check::check( $name_ids[4] );
CATALOGCHECKUP_Check::check( $name_ids[9] );
remove_filter( 'query', $log );
catalogcheckup_ok( ! preg_match( '/^\s*SELECT.*post_title = /mis', $text ), 'same name: no search per product after a batch search' );
CATALOGCHECKUP_Check::look_up_names( array() );

// Nothing needs attention: the report says so.
$h = catalogcheckup_report( $tips );
catalogcheckup_ok( false !== strpos( $h, 'None of the checked products needs attention' ), 'report: says when nothing needs attention' );
$h = catalogcheckup_report( array( $bare ) );
catalogcheckup_ok( false === strpos( $h, 'None of the checked products' ), 'report: does not say so when a product has a problem' );

wp_set_current_user( 0 );
catalogcheckup_ok( '' === catalogcheckup_report( $tips ), 'report: nothing without permission' );

// Clean up.
foreach ( array_reverse( $made ) as $id ) {
	wp_delete_post( $id, true );
}
wp_delete_attachment( $img, true );
if ( $cat ) {
	wp_delete_term( $cat, 'product_cat' );
}
delete_option( CATALOGCHECKUP_Check::RUN_OPTION );

echo "\n{$count} checks, {$failures} failed\n";
exit( $failures ? 1 : 0 );
