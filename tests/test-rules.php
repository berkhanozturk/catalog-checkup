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

// Name.
t( 'name present', array() === codes_for( array( 'name' => 'Red phone case' ) ) );
t( 'name in Persian', array() === codes_for( array( 'name' => 'قاب گوشی' ) ) );
t( 'name is a zero', array() === codes_for( array( 'name' => '0' ) ) );
t( 'name inside tags', array() === codes_for( array( 'name' => '<b>Case</b>' ) ) );
t( 'name not known: says nothing', array() === codes_for( array() ) );
foreach ( array( '', '   ', "\t\n", '<b></b>', '<span> </span><br>', '&nbsp;', "\u{00A0}\u{00A0}", '<i>&nbsp;</i> ', "\u{200B}", "\u{200C}\u{FEFF}", "\u{3000}" ) as $empty ) {
	t( 'no name: ' . json_encode( $empty ), array( 'no_name' ) === codes_for( array( 'name' => $empty ) ) );
}
t( 'broken UTF-8 still counts as a name', array() === codes_for( array( 'name' => "Caf\xE9" ) ) );
t( 'no name is a warning', 'warn' === CATALOGCHECKUP_Rules::codes()['no_name'] );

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

// Text left over from an AI chatbot.
$chat = array(
	'fa intro'       => 'حتماً؛ این متن برای صفحه محصول فروشگاهی مناسب است:',
	'fa intro long'  => "البته! در ادامه یک متن سئو شده برای محصول شما آمده است:\nگوشی خوب",
	'fa offer'       => 'گوشی خوبی است. اگر بخواهید، می‌توانم نسخه کوتاه‌تری از این متن بنویسم.',
	'en intro'       => "Sure! Here's a product description for your shop: A fine lamp.",
	'en certainly'   => 'Certainly, below is an SEO-friendly version: A fine lamp.',
	'en here is'     => 'Here is a rewritten product description: A fine lamp.',
	'en model'       => 'A fine lamp. As an AI language model, I cannot check the size.',
	'en offer'       => 'A fine lamp. Would you like me to write a shorter version?',
	'en let me know' => "A fine lamp. Let me know if you'd like me to change the tone.",
	'citation'       => 'A fine lamp :contentReference[oaicite:0]{index=0}',
	'citation 2'     => 'A fine lamp citeturn0search3',
	'link'           => 'More at https://example.com/?utm_source=chatgpt.com',
);
foreach ( $chat as $name => $text ) {
	t( "chatbot text: $name", '' !== CATALOGCHECKUP_Rules::chatbot_text( $text ) );
}
$fine = array(
	'fa advice'     => 'حتماً قبل از خرید، توضیحات را بخوانید: این گوشی شارژر ندارد.',
	'fa of course'  => 'البته، این گوشی در سه رنگ عرضه می‌شود: مشکی، سفید و آبی.',
	'fa spec'       => 'در ادامه مشخصات گوشی را می‌بینید: حافظه ۲۵۶ گیگابایت.',
	'fa can'        => 'با این قلم می‌توانید متن بنویسید و نقاشی بکشید.',
	'en sure'       => 'Sure-grip handle: never slips.',
	'en of course'  => 'Of course, it fits every phone. Colours: red, blue.',
	'en ai product' => 'A smart speaker with ChatGPT and an AI model built in.',
	'en here'       => 'Here is the lamp your desk needs. Colour: red.',
	'en contact'    => 'Let me know if you need a custom size.',
	'en would you'  => 'Would you like a warm light? This lamp has it.',
	'empty'         => '',
);
foreach ( $fine as $name => $text ) {
	t( "ordinary text: $name", '' === CATALOGCHECKUP_Rules::chatbot_text( $text ) );
}
t( 'chatbot text is a warning', array( 'chatbot_text' ) === codes_for( array( 'chatbot_text' => 'Sure! Here is' ) ) );
t( 'chatbot snippet is short', 90 > strlen( CATALOGCHECKUP_Rules::chatbot_text( 'Here is a product description: ' . str_repeat( 'word ', 100 ) ) ) );
t( 'chatbot snippet is valid UTF-8', 1 === preg_match( '//u', CATALOGCHECKUP_Rules::chatbot_text( $chat['fa intro'] . str_repeat( 'متن ', 60 ) ) ) );
t( 'broken UTF-8 does not fail', '' === CATALOGCHECKUP_Rules::chatbot_text( "abc \xC3\x28 def" ) );

// Buy button that goes to a search page.
$search = array(
	'https://ariyauranus.example/products/search?search_key=Xiaomi%20Scooter',
	'https://www.digikala.com/search/?q=poco',
	'https://shop.example/?s=poco&post_type=product',
	'https://www.amazon.com/s?k=lamp',
	'https://www.google.com/search?q=lamp',
	'https://www.ebay.com/sch/i.html?_nkw=lamp',
	'/?s=lamp',
);
foreach ( $search as $url ) {
	t( "search link: $url", array( 'external_search_url' ) === codes_for( array( 'type' => 'external', 'product_url' => $url ) ) );
}
$product = array(
	'https://www.amazon.com/dp/B0TEST?keywords=lamp&qid=1',
	'https://www.digikala.com/product/dkp-123/?q=1',
	'https://shop.example/product/search-light/',
	'https://ad.example/click?url=https%3A%2F%2Fshop.example%2Fsearch%3Fq%3Dx',
	'https://shop.example/?product=12',
	'https://shop.example/?s=',
	'https://shop.example/',
	'/go/item',
);
foreach ( $product as $url ) {
	t( "not a search link: $url", array() === codes_for( array( 'type' => 'external', 'product_url' => $url ) ) );
}

// Same name: the SKUs are passed on.
$twin = CATALOGCHECKUP_Rules::analyze( array( 'price' => '1', 'sku' => 'A1', 'same_name' => 2, 'same_name_others' => array( 'B2', '#14' ) ) );
t( 'same name lists the others', array( 2, 'A1', array( 'B2', '#14' ) ) === end( $twin )[2] );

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
