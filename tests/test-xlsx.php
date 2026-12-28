<?php
/**
 * Unit tests for CATALOGCHECKUP_Xlsx (no WordPress needed): php tests/test-xlsx.php
 *
 * @package CatalogCheckup
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../includes/class-catalogcheckup-xlsx.php';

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
	$ok ? ++$pass : ++$fail;
	if ( ! $ok ) {
		echo "FAIL $name\n";
	}
}

/**
 * The files in a zip, read through its list at the end, as Excel does. Checks sizes and checksums.
 *
 * @param string $zip Zip.
 * @return array<string, string>
 */
function unzip( $zip ) {
	$end = unpack( 'vdisk/vstart/vhere/vtotal/Vsize/Vat/vcomment', substr( $zip, -18 ) );
	t( 'zip: end mark', "PK\x05\x06" === substr( $zip, -22, 4 ) && strlen( $zip ) === $end['at'] + $end['size'] + 22 );
	$out = array();
	$at  = $end['at'];
	for ( $i = 0; $i < $end['total']; $i++ ) {
		$h    = unpack( 'vby/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vpacked/Vsize/vname/vextra/vcomment/vdisk/vint/Vext/Vat', substr( $zip, $at + 4, 42 ) );
		$name = substr( $zip, $at + 46, $h['name'] );
		$at  += 46 + $h['name'];
		t( "zip: $name has the same data in both places", "PK\x03\x04" === substr( $zip, $h['at'], 4 ) && substr( $zip, $h['at'] + 30, $h['name'] ) === $name );
		$data = substr( $zip, $h['at'] + 30 + $h['name'], $h['packed'] );
		$data = 8 === $h['method'] ? gzinflate( $data ) : $data;
		t( "zip: $name is complete", strlen( $data ) === $h['size'] && crc32( $data ) === $h['crc'] );
		$xml = new DOMDocument();
		t( "xml: $name is valid", $xml->loadXML( $data ) );
		$out[ $name ] = $data;
	}
	return $out;
}

/**
 * Texts of the sheet by cell address.
 *
 * @param string $sheet Sheet XML.
 * @return array<string, string>
 */
function cells( $sheet ) {
	$xml = new DOMDocument();
	$xml->loadXML( $sheet );
	$out = array();
	foreach ( $xml->getElementsByTagName( 'c' ) as $c ) {
		t( 'cell ' . $c->getAttribute( 'r' ) . ' is text', 'inlineStr' === $c->getAttribute( 't' ) );
		$out[ $c->getAttribute( 'r' ) ] = $c->textContent;
	}
	return $out;
}

$long  = str_repeat( 'ب', 40000 );
$files = unzip(
	CATALOGCHECKUP_Xlsx::build(
		"A/B: [shop's] list with a very long name indeed",
		array( 'One', 'Two', 'Three' ),
		array(
			array( '00123', '=1+1', 'گوشی شیائومی ۱۲' ),
			array( "a <b> & \"c\" 'd'", "bad \x00\x08\xFF byte\nline 2", $long ),
			array(
				array(
					'text' => 'Open',
					'url'  => 'https://shop.example/?a=1&b="2"',
				),
				array(
					'text' => 'Not a link',
					'url'  => 'javascript:alert(1)',
				),
				array(
					'text'  => 'Problem',
					'style' => 'error',
				),
			),
			array( '&amp;', null, '' ),
		),
		array( 10, 20 )
	)
);
$sheet = $files['xl/worksheets/sheet1.xml'];
$c     = cells( $sheet );
t( 'header', 'One' === $c['A1'] && 'Three' === $c['C1'] );
t( 'zeros at the start are kept', '00123' === $c['A2'] );
t( 'a formula stays text', '=1+1' === $c['B2'] && false === strpos( $sheet, '<f>' ) );
t( 'Persian', 'گوشی شیائومی ۱۲' === $c['C2'] );
t( 'special characters', "a <b> & \"c\" 'd'" === $c['A3'] );
t( 'characters that XML does not allow', "bad \u{FFFD} byte\nline 2" === $c['B3'] );
t( 'a very long text is cut between letters', str_repeat( 'ب', 32000 ) === $c['C3'] );
t( 'an entity in the text is not decoded', '&amp;' === $c['A5'] );
t( 'empty cells', '' === $c['B5'] && '' === $c['C5'] );
t( 'one link', 1 === substr_count( $sheet, '<hyperlink ' ) && false !== strpos( $sheet, '<hyperlink ref="A4" r:id="rId1"/>' ) );
t( 'the address of the link', false !== strpos( $files['xl/worksheets/_rels/sheet1.xml.rels'], 'Target="https://shop.example/?a=1&amp;b=&quot;2&quot;"' ) );
t( 'only web addresses are links', false === strpos( implode( '', $files ), 'javascript:' ) && 'Not a link' === $c['B4'] );
t( 'filter covers all rows', false !== strpos( $sheet, '<autoFilter ref="A1:C5"/>' ) );
t( 'left-to-right', false === strpos( $sheet, 'rightToLeft' ) );
preg_match( '/<sheet name="([^"]*)"/', $files['xl/workbook.xml'], $m );
t( 'sheet name that Excel accepts', '' !== $m[1] && strlen( $m[1] ) <= 31 && ! preg_match( '~[\[\]:*?/\\\\\']~', $m[1] ) );

$files = unzip( CATALOGCHECKUP_Xlsx::build( '', array( 'One' ), array(), array(), true ) );
t( 'right-to-left', false !== strpos( $files['xl/worksheets/sheet1.xml'], 'rightToLeft="1"' ) );
t( 'report texts run right-to-left', 5 === substr_count( $files['xl/styles.xml'], 'readingOrder="2"' ) );
t( 'no links, no link file', ! isset( $files['xl/worksheets/_rels/sheet1.xml.rels'] ) );
t( 'a sheet always has a name', false !== strpos( $files['xl/workbook.xml'], 'name="Sheet1"' ) );

echo "xlsx: $pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
