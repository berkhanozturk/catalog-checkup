<?php
/**
 * Writes a small Excel file (.xlsx). Plain PHP without WordPress, so it can be tested on its own.
 *
 * A real Excel file instead of CSV: Excel opens it the same way in every country, a SKU such as
 * "00123" keeps its zeros, and a text that starts with "=" is never run as a formula.
 *
 * @package CatalogCheckup
 */

defined( 'ABSPATH' ) || exit;

/**
 * One sheet with a header row.
 */
class CATALOGCHECKUP_Xlsx {

	/** Longest text in a cell. Excel allows 32,767 characters. */
	const MAX_TEXT = 32000;

	/** Excel opens no file with more links than this in one sheet. */
	const MAX_LINKS = 65000;

	/**
	 * Cell styles, in the order of cellXfs in styles(). 'text' can be in any language, such as a product
	 * name. The others are in the language of the report and always run in its direction.
	 */
	const STYLES = array( 'text', 'head', 'link', 'error', 'warn', 'own' );

	/**
	 * Build the file.
	 *
	 * @param string   $name   Name of the sheet.
	 * @param string[] $head   Column titles.
	 * @param array    $rows   Rows of cells. A cell is a text, or an array with 'text' and 'url' or 'style'.
	 * @param int[]    $widths Column widths in characters.
	 * @param bool     $rtl    Right-to-left sheet?
	 * @return string The contents of the .xlsx file.
	 */
	public static function build( $name, array $head, array $rows, array $widths, $rtl = false ) {
		$links = '';
		$rels  = '';
		$n     = 0;
		$cols  = '';
		$cells = '<row r="1">';
		foreach ( array_values( $head ) as $c => $text ) {
			$cells .= self::cell( $c, 1, $text, 'head' );
			$cols  .= '<col min="' . ( $c + 1 ) . '" max="' . ( $c + 1 ) . '" width="' . (int) ( $widths[ $c ] ?? 20 ) . '" customWidth="1"/>';
		}
		$cells .= '</row>';
		$r      = 1;
		foreach ( $rows as $row ) {
			++$r;
			$cells .= '<row r="' . $r . '">';
			foreach ( array_values( $row ) as $c => $cell ) {
				$cell  = is_array( $cell ) ? $cell : array( 'text' => $cell );
				$style = $cell['style'] ?? 'text';
				$url   = (string) ( $cell['url'] ?? '' );
				if ( preg_match( '~^https?://~i', $url ) && strlen( $url ) < 2000 && $n < self::MAX_LINKS ) {
					++$n;
					$style  = 'link';
					$links .= '<hyperlink ref="' . self::ref( $c, $r ) . '" r:id="rId' . $n . '"/>';
					$rels  .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink" Target="' . self::text( $url ) . '" TargetMode="External"/>';
				}
				$cells .= self::cell( $c, $r, $cell['text'] ?? '', $style );
			}
			$cells .= '</row>';
		}
		$range = 'A1:' . self::ref( max( 0, count( $head ) - 1 ), $r );
		$name  = trim( (string) preg_replace( '~[\[\]:*?/\\\\\']+~', ' ', (string) $name ) );
		$name  = preg_match( '/^.{1,31}/us', $name, $m ) ? $m[0] : 'Sheet1';
		$main  = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
		$rel   = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
		$pack  = 'http://schemas.openxmlformats.org/package/2006/';
		$app   = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
		$files = array(
			'[Content_Types].xml'        => '<Types xmlns="' . $pack . 'content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
				. '<Override PartName="/xl/workbook.xml" ContentType="' . $app . 'sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="' . $app . 'worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="' . $app . 'styles+xml"/></Types>',
			'_rels/.rels'                => '<Relationships xmlns="' . $pack . 'relationships"><Relationship Id="rId1" Type="' . $rel . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
			'xl/workbook.xml'            => '<workbook xmlns="' . $main . '" xmlns:r="' . $rel . '"><sheets><sheet name="' . self::text( $name ) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
			'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="' . $pack . 'relationships"><Relationship Id="rId1" Type="' . $rel . '/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="' . $rel . '/styles" Target="styles.xml"/></Relationships>',
			'xl/styles.xml'              => self::styles( $main, $rtl ),
			'xl/worksheets/sheet1.xml'   => '<worksheet xmlns="' . $main . '" xmlns:r="' . $rel . '"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
				. '<sheetViews><sheetView' . ( $rtl ? ' rightToLeft="1"' : '' ) . ' workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
				. '<cols>' . $cols . '</cols><sheetData>' . $cells . '</sheetData><autoFilter ref="' . $range . '"/>'
				. ( $links ? '<hyperlinks>' . $links . '</hyperlinks>' : '' )
				. '<pageSetup orientation="landscape" fitToHeight="0"/><ignoredErrors><ignoredError sqref="' . $range . '" numberStoredAsText="1"/></ignoredErrors></worksheet>',
		);
		if ( $rels ) {
			$files['xl/worksheets/_rels/sheet1.xml.rels'] = '<Relationships xmlns="' . $pack . 'relationships">' . $rels . '</Relationships>';
		}
		foreach ( $files as $path => $xml ) {
			$files[ $path ] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . $xml;
		}
		return self::zip( $files );
	}

	/**
	 * One cell. Always text, never a number or a formula.
	 *
	 * @param int    $col   Column, from 0.
	 * @param int    $row   Row, from 1.
	 * @param mixed  $text  Text.
	 * @param string $style One of STYLES.
	 * @return string
	 */
	private static function cell( $col, $row, $text, $style ) {
		$s = (int) array_search( $style, self::STYLES, true );
		return '<c r="' . self::ref( $col, $row ) . '" s="' . $s . '" t="inlineStr"><is><t xml:space="preserve">' . self::text( $text ) . '</t></is></c>';
	}

	/**
	 * Cell address such as "B7". Up to 26 columns.
	 *
	 * @param int $col Column, from 0.
	 * @param int $row Row, from 1.
	 * @return string
	 */
	private static function ref( $col, $row ) {
		return chr( 65 + $col ) . $row;
	}

	/**
	 * Text that is safe in XML. One character that XML does not allow would make the file unreadable.
	 *
	 * @param mixed $text Text.
	 * @return string
	 */
	private static function text( $text ) {
		$text = htmlspecialchars_decode( htmlspecialchars( (string) $text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8' ), ENT_NOQUOTES ); // Valid UTF-8 from here on.
		$text = (string) preg_replace( '/[\x{0}-\x{8}\x{B}\x{C}\x{E}-\x{1F}\x{FFFE}\x{FFFF}]+/u', '', $text );
		if ( strlen( $text ) > self::MAX_TEXT && preg_match( '/^.{' . self::MAX_TEXT . '}/us', $text, $m ) ) {
			$text = $m[0];
		}
		return htmlspecialchars( $text, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}

	/**
	 * The look of the cells.
	 *
	 * @param string $main XML namespace.
	 * @param bool   $rtl  Right-to-left?
	 * @return string
	 */
	private static function styles( $main, $rtl ) {
		$font = '<sz val="11"/>%s<name val="Calibri"/>';
		$xf   = '<xf numFmtId="49" fontId="%d" fillId="%d" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="top" wrapText="1"%s/></xf>';
		// Without this, Excel puts a number or a quotation mark at the start of a Persian text on the wrong side.
		$dir  = ' readingOrder="' . ( $rtl ? 2 : 1 ) . '"';
		return '<styleSheet xmlns="' . $main . '"><fonts count="5">'
			. '<font>' . sprintf( $font, '' ) . '</font>'
			. '<font><b/>' . sprintf( $font, '' ) . '</font>'
			. '<font><u/>' . sprintf( $font, '<color rgb="FF0563C1"/>' ) . '</font>'
			. '<font><b/>' . sprintf( $font, '<color rgb="FFB32D2E"/>' ) . '</font>'
			. '<font><b/>' . sprintf( $font, '<color rgb="FF8A6100"/>' ) . '</font></fonts>'
			. '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE7EAED"/><bgColor indexed="64"/></patternFill></fill></fills>'
			. '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="6">' . sprintf( $xf, 0, 0, '' ) . sprintf( $xf, 1, 2, $dir ) . sprintf( $xf, 2, 0, $dir ) . sprintf( $xf, 3, 0, $dir ) . sprintf( $xf, 4, 0, $dir ) . sprintf( $xf, 0, 0, $dir ) . '</cellXfs>'
			. '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
	}

	/**
	 * Put files in a zip. Done here because not every host has PHP's zip extension.
	 *
	 * @param array<string, string> $files Contents by path.
	 * @return string
	 */
	private static function zip( array $files ) {
		$body    = '';
		$central = '';
		$date    = 33; // 1 January 1980, the first date a zip can hold.
		foreach ( $files as $path => $data ) {
			$packed   = function_exists( 'gzdeflate' ) ? gzdeflate( $data ) : false;
			$method   = false === $packed ? 0 : 8;
			$packed   = false === $packed ? $data : $packed;
			$info     = pack( 'vvvvvVVVvv', 20, 0, $method, 0, $date, crc32( $data ), strlen( $packed ), strlen( $data ), strlen( $path ), 0 );
			$central .= "PK\x01\x02" . pack( 'v', 20 ) . $info . pack( 'vvvVV', 0, 0, 0, 0, strlen( $body ) ) . $path;
			$body    .= "PK\x03\x04" . $info . $path . $packed;
		}
		return $body . $central . "PK\x05\x06" . pack( 'vvvvVVv', 0, 0, count( $files ), count( $files ), strlen( $central ), strlen( $body ), 0 );
	}
}
