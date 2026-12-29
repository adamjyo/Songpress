<?php
defined( 'ABSPATH' ) || exit;

/**
 * Fills in somebody else's Excel form (.xlsx). Only the cells asked for are written; every sheet, column, color, rule and hidden tab of the
 * form stays as it was. An .xlsx is a zip of XML files, so this needs nothing but PHP's own zip and XML. It knows nothing about songs.
 */
class Songpress_Xlsx {
	const MAX   = 1500000;  // bytes of a form somebody can choose
	const BIG   = 60000000; // bytes it may unpack to
	const M     = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
	const R     = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

	private $file;
	private $zip;
	private $strings = null;
	private $percent = null; // cell style number => true when it shows a percent

	/** The form, or null when these bytes are not an Excel file this can read. */
	public static function open( $bytes ) {
		if ( ! class_exists( 'ZipArchive' ) || ! class_exists( 'DOMDocument' ) || 0 !== strpos( (string) $bytes, "PK\x03\x04" ) || strlen( $bytes ) > self::MAX ) {
			return null;
		}
		$x       = new self();
		$x->file = tempnam( sys_get_temp_dir(), 'spx' );
		$x->zip  = new ZipArchive();
		if ( ! $x->file || false === file_put_contents( $x->file, $bytes ) || true !== $x->zip->open( $x->file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return null;
		}
		$size = 0;
		for ( $i = 0; $i < $x->zip->numFiles; $i++ ) {
			$size += (int) ( $x->zip->statIndex( $i )['size'] ?? 0 );
		}
		return $size <= self::BIG && $x->zip->numFiles < 1000 && $x->sheets() ? $x : null;
	}

	public function __destruct() {
		if ( $this->file && file_exists( $this->file ) ) {
			unlink( $this->file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/** One XML file inside it. A document type is never part of a real one, and could point at other files, so it is turned away. */
	private function xml( $path ) {
		$s = $this->zip->getFromName( $path );
		if ( false === $s || false !== stripos( $s, '<!DOCTYPE' ) ) {
			return null;
		}
		$d  = new DOMDocument();
		$on = libxml_use_internal_errors( true );
		$ok = $d->loadXML( $s, LIBXML_NONET | LIBXML_PARSEHUGE );
		libxml_clear_errors();
		libxml_use_internal_errors( $on );
		return $ok ? $d : null;
	}

	/** Its sheets in order: name => file inside. */
	public function sheets() {
		$book = $this->xml( 'xl/workbook.xml' );
		$rels = $this->xml( 'xl/_rels/workbook.xml.rels' );
		$out  = array();
		$to   = array();
		if ( ! $book || ! $rels ) {
			return $out;
		}
		foreach ( $rels->getElementsByTagName( 'Relationship' ) as $r ) {
			$t                             = $r->getAttribute( 'Target' );
			$to[ $r->getAttribute( 'Id' ) ] = '/' === substr( $t, 0, 1 ) ? substr( $t, 1 ) : 'xl/' . $t;
		}
		foreach ( $book->getElementsByTagNameNS( self::M, 'sheet' ) as $s ) {
			$p = $to[ $s->getAttributeNS( self::R, 'id' ) ] ?? '';
			if ( '' !== $p && false !== $this->zip->locateName( $p ) ) {
				$out[ $s->getAttribute( 'name' ) ] = $p;
			}
		}
		return $out;
	}

	/** Pure: "AB12" is column 28. */
	public static function col( $ref ) {
		$n = 0;
		foreach ( str_split( (string) preg_replace( '/[^A-Z]/', '', strtoupper( (string) $ref ) ) ) as $c ) {
			$n = '' === $c ? $n : $n * 26 + ord( $c ) - 64;
		}
		return $n;
	}

	/** Pure: column 28 is "AB". */
	public static function letters( $n ) {
		$s = '';
		while ( $n > 0 ) {
			$s = chr( 65 + ( $n - 1 ) % 26 ) . $s;
			$n = intdiv( $n - 1, 26 );
		}
		return $s;
	}

	private function text( $cell ) {
		$v = '';
		foreach ( $cell->getElementsByTagNameNS( self::M, 't' ) as $t ) { // written in the cell itself
			$v .= $t->textContent;
		}
		$n = $cell->getElementsByTagNameNS( self::M, 'v' )->item( 0 );
		if ( ! $n || 's' !== $cell->getAttribute( 't' ) ) {
			return $n ? $n->textContent : $v;
		}
		if ( null === $this->strings ) { // the texts all sheets share
			$this->strings = array();
			$d             = $this->xml( 'xl/sharedStrings.xml' );
			foreach ( $d ? $d->getElementsByTagNameNS( self::M, 'si' ) : array() as $si ) {
				$s = '';
				foreach ( $si->getElementsByTagNameNS( self::M, 't' ) as $t ) {
					$s .= 'rPh' === $t->parentNode->localName ? '' : $t->textContent;
				}
				$this->strings[] = $s;
			}
		}
		return $this->strings[ (int) $n->textContent ] ?? '';
	}

	/** The filled cells of a sheet's first rows: row number => column number => text. */
	public function top( $path, $rows = 60 ) {
		$d   = $this->xml( $path );
		$out = array();
		foreach ( $d ? $d->getElementsByTagNameNS( self::M, 'row' ) : array() as $r ) {
			$n = (int) $r->getAttribute( 'r' );
			if ( $n > $rows ) {
				break;
			}
			foreach ( $r->getElementsByTagNameNS( self::M, 'c' ) as $c ) {
				$v = trim( $this->text( $c ) );
				if ( '' !== $v ) {
					$out[ $n ][ self::col( $c->getAttribute( 'r' ) ) ] = $v;
				}
			}
		}
		return $out;
	}

	/** Does this cell style show 0.5 as 50%? */
	private function is_percent( $style ) {
		if ( null === $this->percent ) {
			$this->percent = array();
			$d             = $this->xml( 'xl/styles.xml' );
			$own           = array( 9 => true, 10 => true );
			foreach ( $d ? $d->getElementsByTagNameNS( self::M, 'numFmt' ) : array() as $f ) {
				if ( false !== strpos( $f->getAttribute( 'formatCode' ), '%' ) ) {
					$own[ (int) $f->getAttribute( 'numFmtId' ) ] = true;
				}
			}
			$xfs = $d ? $d->getElementsByTagNameNS( self::M, 'cellXfs' )->item( 0 ) : null;
			foreach ( $xfs ? $xfs->getElementsByTagNameNS( self::M, 'xf' ) : array() as $x ) {
				$this->percent[] = isset( $own[ (int) $x->getAttribute( 'numFmtId' ) ] );
			}
		}
		return ! empty( $this->percent[ (int) $style ] );
	}

	/**
	 * The form with these rows written into one sheet, as bytes, or ''. $rows: list of array( column number => value ), from row $first down.
	 * A text goes in as text, so a code keeps its leading zeros. array( 'pct' => 50 ) is fifty percent, however the column shows it.
	 */
	public function fill( $path, $first, array $rows ) {
		$d    = $this->xml( $path );
		$data = $d ? $d->getElementsByTagNameNS( self::M, 'sheetData' )->item( 0 ) : null;
		if ( ! $data ) {
			return '';
		}
		$cols = array(); // the look of a whole column, for a cell the form does not have yet
		foreach ( $d->getElementsByTagNameNS( self::M, 'col' ) as $c ) {
			for ( $i = (int) $c->getAttribute( 'min' ), $to = min( 400, (int) $c->getAttribute( 'max' ) ); $i <= $to; $i++ ) {
				$cols[ $i ] = $c->getAttribute( 'style' );
			}
		}
		$have = array();
		foreach ( iterator_to_array( $data->childNodes ) as $r ) {
			if ( XML_ELEMENT_NODE === $r->nodeType ) {
				$have[ (int) $r->getAttribute( 'r' ) ] = $r;
			}
		}
		$nos  = array_keys( $have );
		sort( $nos );
		$at   = 0;
		$last = $nos ? end( $nos ) : 0;
		$wide = 1;
		foreach ( $rows as $i => $cells ) {
			$no  = $first + $i;
			$row = $have[ $no ] ?? null;
			while ( isset( $nos[ $at ] ) && $nos[ $at ] <= $no ) {
				++$at;
			}
			if ( ! $row ) {
				$row = $d->createElementNS( self::M, 'row' );
				$row->setAttribute( 'r', (string) $no );
				$data->insertBefore( $row, isset( $nos[ $at ] ) ? $have[ $nos[ $at ] ] : null );
			}
			$row->removeAttribute( 'spans' );
			$in = array();
			foreach ( iterator_to_array( $row->childNodes ) as $c ) {
				if ( XML_ELEMENT_NODE === $c->nodeType && 'c' === $c->localName ) {
					$in[ self::col( $c->getAttribute( 'r' ) ) ] = $c;
				}
			}
			ksort( $cells );
			foreach ( $cells as $col => $value ) {
				if ( ! is_array( $value ) && '' === (string) $value ) {
					continue;
				}
				$wide = max( $wide, $col );
				$cell = $in[ $col ] ?? null;
				if ( ! $cell ) {
					$cell = $d->createElementNS( self::M, 'c' );
					$cell->setAttribute( 'r', self::letters( $col ) . $no );
					$look = $row->getAttribute( 's' );
					$look = '' !== $look ? $look : ( $cols[ $col ] ?? '' );
					if ( '' !== $look ) {
						$cell->setAttribute( 's', $look );
					}
					$next = null;
					foreach ( $in as $k => $c ) {
						$next = $k > $col && ( ! $next || $k < $next[0] ) ? array( $k, $c ) : $next;
					}
					$row->insertBefore( $cell, $next ? $next[1] : null );
					$in[ $col ] = $cell;
				}
				while ( $cell->firstChild ) {
					$cell->removeChild( $cell->firstChild );
				}
				if ( is_array( $value ) ) {
					$cell->removeAttribute( 't' );
					$n = (float) $value['pct'];
					$n = $this->is_percent( $cell->getAttribute( 's' ) ) ? $n / 100 : $n;
					$cell->appendChild( $d->createElementNS( self::M, 'v', rtrim( rtrim( number_format( $n, 6, '.', '' ), '0' ), '.' ) ) );
				} else {
					$cell->setAttribute( 't', 'inlineStr' );
					$is = $cell->appendChild( $d->createElementNS( self::M, 'is' ) );
					$t  = $is->appendChild( $d->createElementNS( self::M, 't' ) );
					$t->appendChild( $d->createTextNode( (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value ) ) );
				}
			}
			$last = max( $last, $no );
		}
		$dim = $d->getElementsByTagNameNS( self::M, 'dimension' )->item( 0 );
		if ( $dim ) {
			$end = explode( ':', $dim->getAttribute( 'ref' ) );
			$dim->setAttribute( 'ref', 'A1:' . self::letters( max( $wide, self::col( end( $end ) ) ) ) . $last );
		}
		$copy = tempnam( sys_get_temp_dir(), 'spx' );
		$z    = new ZipArchive();
		if ( ! $copy || ! copy( $this->file, $copy ) || true !== $z->open( $copy ) ) {
			return '';
		}
		$z->addFromString( $path, $d->saveXML() );
		$ok  = $z->close();
		$out = $ok ? (string) file_get_contents( $copy ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		unlink( $copy ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $out;
	}
}
