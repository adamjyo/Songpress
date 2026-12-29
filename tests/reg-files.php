<?php
// The registration files: the blank forms, which songs go in, what is missing, and what is written where. The forms here are made up for the
// test, with the headings the organizations show in their help pages. Run by tests/versions.php, after tests/guide.php, whose helpers it uses.
$rf_xlsx = function ( $rows, $extra = '' ) { // a small Excel file: a page of notes first, then the form. $rows: row number => list of texts
	$cell = function ( $r, $i, $t ) { return '<c r="' . Songpress_Xlsx::letters( $i + 1 ) . $r . '" s="1" t="inlineStr"><is><t>' . htmlspecialchars( $t ) . '</t></is></c>'; };
	$data = '';
	foreach ( $rows as $r => $cells ) {
		$data .= '<row r="' . $r . '" spans="1:3">';
		foreach ( $cells as $i => $t ) { $data .= '' === $t ? '' : $cell( $r, $i, $t ); }
		$data .= '</row>';
	}
	$ns  = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
	$rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
	$pk  = 'http://schemas.openxmlformats.org/package/2006';
	$ct  = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
	$f   = tempnam( sys_get_temp_dir(), 'rf' );
	$z   = new ZipArchive();
	$z->open( $f, ZipArchive::OVERWRITE );
	$z->addFromString( '[Content_Types].xml', '<Types xmlns="' . $pk . '/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="' . $ct . 'sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="' . $ct . 'worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="' . $ct . 'worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="' . $ct . 'styles+xml"/></Types>' );
	$z->addFromString( '_rels/.rels', '<Relationships xmlns="' . $pk . '/relationships"><Relationship Id="rId1" Type="' . $rel . '/officeDocument" Target="xl/workbook.xml"/></Relationships>' );
	$z->addFromString( 'xl/workbook.xml', '<workbook ' . $ns . ' xmlns:r="' . $rel . '"><sheets><sheet name="Field Definitions" sheetId="1" r:id="rId1"/><sheet name="Format" sheetId="2" r:id="rId2"/></sheets></workbook>' );
	$z->addFromString( 'xl/_rels/workbook.xml.rels', '<Relationships xmlns="' . $pk . '/relationships"><Relationship Id="rId1" Type="' . $rel . '/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="' . $rel . '/worksheet" Target="/xl/worksheets/sheet2.xml"/><Relationship Id="rId3" Type="' . $rel . '/styles" Target="styles.xml"/></Relationships>' );
	$z->addFromString( 'xl/styles.xml', '<styleSheet ' . $ns . '><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="1"><fill><patternFill patternType="none"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="3"><xf fontId="0"/><xf fontId="1" applyFont="1"/><xf numFmtId="9" applyNumberFormat="1"/></cellXfs></styleSheet>' );
	$z->addFromString( 'xl/worksheets/sheet1.xml', '<worksheet ' . $ns . '><sheetData><row r="1">' . $cell( 1, 0, 'PRIMARY TITLE' ) . $cell( 1, 1, 'The name of the song' ) . '</row></sheetData></worksheet>' );
	$z->addFromString( 'xl/worksheets/sheet2.xml', $extra . '<worksheet ' . $ns . '><dimension ref="A1:C2"/><cols><col min="1" max="40" width="24" customWidth="1"/></cols><sheetData>' . $data . '</sheetData></worksheet>' );
	$z->close();
	$b = file_get_contents( $f );
	unlink( $f );
	return $b;
};
$rf_mlc = $rf_xlsx( array(
	1 => array( 'Works Bulk Registration' ),
	3 => array( 'PRIMARY TITLE *', 'MLC SONG CODE', 'MEMBERS SONG ID', 'ISWC', 'AKA TITLE †', 'AKA TITLE TYPE CODE †', 'WRITER LAST NAME *', 'WRITER FIRST NAME', 'WRITER IPI NUMBER', 'WRITER ROLE CODE *', 'MLC PUBLISHER NUMBER', 'PUBLISHER NAME *', 'PUBLISHER IPI NUMBER *', 'PUBLISHER ROLE CODE *', 'COLLECTION SHARE *', 'RECORDING TITLE †', 'RECORDING ARTIST NAME †', 'RECORDING ISRC', 'RECORDING LABEL' ),
) );
$rf_sx  = $rf_xlsx( array(
	1 => array( 'ISRC Ingest Form' ),
	4 => array( 'Artist (*1)', 'Recording Title (*1)', 'ISRC (*1)', 'What is the basis of your claim? (Copyright Owner or Collections Designee) (*1)', 'Percentage Claimed (*1)', 'Collection Rights Begin Date (MM/DD/YYYY) (*1)', 'Collection Rights End Date (*1)', 'Artist (*2)', 'Album Title (*2)', 'UPC (*2)', 'Release Label (*2)' ),
	5 => array( 'Example Artist', 'Example Song', 'QZABC1900001' ),
) );
$rf_read = function ( $bytes, $path = 'xl/worksheets/sheet2.xml' ) { return Songpress_Xlsx::open( $bytes )->top( $path, 9999 ); };

/* the forms */
$rf_m = Songpress_RegFiles::read( 'mlc', $rf_mlc );
check( 'regfiles: The MLC\'s columns are found by their headings, on the right sheet', array( $rf_m['path'], $rf_m['first'], $rf_m['cols'] ), array( 'xl/worksheets/sheet2.xml', 4, array( 1 => 'title', 3 => 'member', 4 => 'iswc', 5 => 'aka', 6 => 'aka_type', 7 => 'last', 8 => 'first', 9 => 'ipi', 10 => 'role', 12 => 'pub', 13 => 'pub_ipi', 15 => 'share', 16 => 'rec_title', 17 => 'rec_by', 18 => 'rec_isrc', 19 => 'rec_label' ) ) );
check( 'regfiles: a column that must be filled and isn\'t known is named, not guessed', $rf_m['odd'], array( 14 => 'PUBLISHER ROLE CODE' ) );
$rf_s = Songpress_RegFiles::read( 'soundex', $rf_sx );
check( 'regfiles: SoundExchange\'s too, the album\'s artist apart from the song\'s, below an example line', array( $rf_s['cols'], $rf_s['first'], $rf_s['skipped'], $rf_s['odd'] ), array( array( 1 => 'by', 2 => 'title', 3 => 'isrc', 4 => 'basis', 5 => 'pct', 6 => 'begin', 7 => 'end', 8 => 'rel_by', 9 => 'album', 10 => 'upc', 11 => 'label' ), 6, 1, array() ) );
check( 'regfiles: another file, no Excel file, and one with a document type are turned away in words', array_map( 'is_string', array( Songpress_RegFiles::read( 'mlc', $rf_sx ), Songpress_RegFiles::read( 'mlc', 'Title,ISRC' ), Songpress_RegFiles::read( 'mlc', $rf_xlsx( array( 1 => array( 'PRIMARY TITLE *' ) ), '<!DOCTYPE x [<!ENTITY a "b">]>' ) ) ) ), array( true, true, true ) );
check( 'regfiles: names as a form wants them', array_map( array( 'Songpress_RegFiles', 'name' ), array( 'June Calloway', 'Mary Ann Holt', 'Dale Reed Jr.', 'Sade' ) ), array( array( 'June', 'Calloway' ), array( 'Mary Ann', 'Holt' ), array( 'Dale', 'Reed Jr.' ), array( '', 'Sade' ) ) );
$rf_f = Songpress_RegFiles::split( array( array( 'title' => 'A', 'rows' => array( 1, 2 ) ), array( 'title' => 'a ', 'rows' => array( 1 ) ), array( 'title' => 'B', 'rows' => array( 1, 2 ) ), array( 'title' => 'C', 'rows' => array( 1 ) ) ), 3 );
check( 'regfiles: a song is never split, a title is in a file once, and no file has too many lines', array_map( function ( $f ) { return array_column( $f, 'title' ); }, $rf_f ), array( array( 'A', 'C' ), array( 'a ', 'B' ) ) );

/* the songs, on a catalog of their own */
$wpdb = new FakeWpdb();
Songpress_Songs::forget_credits();
Songpress_Profiles::reset_cache();
unset( $GLOBALS['opts'][ Songpress_Guide::OPT ], $GLOBALS['opts'][ Songpress_RegFiles::OPT ] );
Songpress_Guide::forget();
$rf_no   = 0;
$rf_song = function ( $title, $credits, $vers = array(), $d = array() ) use ( &$rf_no, $wpdb ) { // an original and its versions as array( isrc, fields ), all with these credits
	$rf_no++;
	$wpdb->insert( 'wp_songpress_families', array( 'family_no' => $rf_no, 'created_at' => '2020-01-01' ) );
	$fam = (int) $wpdb->insert_id;
	$ids = array();
	foreach ( array_merge( array( array( '', $d ) ), $vers ) as $n => $v ) {
		$wpdb->insert( 'wp_songpress_songs', $v[1] + array( 'family_id' => $fam, 'version_no' => $n, 'serial' => Songpress_Serial::format( $rf_no, $n ), 'title' => $title, 'share_token' => "rf$fam-$n" ) );
		$ids[] = $id = (int) $wpdb->insert_id;
		foreach ( $credits as $i => $c ) {
			$wpdb->insert( 'wp_songpress_credits', array( 'song_id' => $id, 'role' => $c[2] ?? 'writer', 'name' => $c[0], 'share' => $c[1], 'ipi' => $c[3] ?? '', 'position' => $i ) );
		}
		if ( '' !== $v[0] ) { $wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $id, 'kind' => 'isrc', 'value' => $v[0] ) ); }
	}
	return (object) array( 'id' => $ids[0], 'fam' => $fam, 'ids' => $ids );
};
$rf_out  = array( 'artist' => 'The Lanterns', 'release_date' => '2025-05-05', 'stage' => 'Released', 'genre' => 'Folk' );
$rf_pub  = array( 'Tin Roof Songs', 60, 'publisher', '00123456789' );
$rf_june = array( 'June Calloway', 60, 'writer', '00987654321' );
$rf_a    = $rf_song( 'Rest Awhile', array( $rf_june, array( 'Theo Marsh', 40 ), $rf_pub, array( 'Marsh Music', 40, 'publisher' ), array( 'Tin Roof Records', null, 'label' ) ), array( array( 'QZ-KIT-19-00002', $rf_out + array( 'release_title' => 'Rest Awhile (Acoustic)', 'album' => 'Porch Light' ) ), array( '', $rf_out + array( 'release_title' => 'Rest Awhile (Live)' ) ) ), array( 'alt_titles' => "Rest a While\nAwhile", 'genre' => 'Folk' ) );
$rf_solo = array( 'June Calloway', 100, 'writer', '00987654321' );
$rf_b    = $rf_song( 'Slow River Home', array( $rf_solo, array( 'Hollow Creek Music', 60, 'publisher' ) ), array( array( 'QZKIT1900003', $rf_out ) ) );
$rf_c    = $rf_song( 'Copper Sky', array( $rf_solo, array( 'Tin Roof Songs', null, 'publisher', '00123456789' ) ), array( array( 'QZKIT1900004', $rf_out ) ) );
$rf_d    = $rf_song( 'Suno & <Sons>', array( array( 'Suno', 100 ) ), array( array( 'QZKIT1900005', $rf_out ) ) );
$rf_e    = $rf_song( 'Not Out Yet', array( $rf_solo, $rf_pub ) );
$wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $rf_a->ids[1], 'kind' => 'upc', 'value' => '0198000012345' ) );
Songpress_Guide::set_society( 'June Calloway', 'ASCAP' );
$rf_do = function ( $what, $post ) { $_POST = $post; try { call_user_func( array( 'Songpress_RegFiles', 'handle_' . $what ) ); } catch ( SP_Went $e ) { $_POST = array(); return rawurldecode( rawurldecode( $e->getMessage() ) ); } return ''; };
$rf_by = function ( $org ) { $o = array(); foreach ( Songpress_RegFiles::due( $org ) as $s ) { $o[ $s['title'] ] = $s; } return $o; };

check( 'regfiles: a form is kept once it is one', array( Songpress_RegFiles::take( 'mlc', $rf_mlc ), Songpress_RegFiles::take( 'soundex', $rf_sx ), '' !== Songpress_RegFiles::take( 'mlc', 'nothing' ) ), array( '', '', true ) );
$rf_do( 'setup', array( 'org' => 'mlc', 'pubs' => array( 'Tin Roof Songs', 'Hollow Creek Music' ), 'same' => array( 14 => 'E', 99 => 'x' ) ) );
$rf_l = $rf_by( 'mlc' );
check( 'regfiles: only released songs still due, each once', array_keys( $rf_l ), array( 'Rest Awhile', 'Slow River Home', 'Copper Sky', 'Suno & <Sons>' ) );
check( 'regfiles: what each is missing, and Suno is no writer', array_map( function ( $s ) { return array_keys( $s['gaps'] ); }, array_values( $rf_l ) ), array( array(), array( 'pipi Hollow Creek Music' ), array( 'pshare' ), array( 'writers', 'pub' ) ) );
$rf_do( 'setup', array( 'org' => 'mlc', 'pubs' => array( 'Tin Roof Songs', 'Hollow Creek Music' ), 'solo' => '1' ) );
$rf_l = $rf_by( 'mlc' );
check( 'regfiles: one publisher and no share counts as all of it, once the person says so', array( $rf_l['Copper Sky']['gaps'], $rf_l['Copper Sky']['rows'][0]['share'] ), array( array(), array( 'pct' => 100.0 ) ) );
$rf_t = $rf_read( Songpress_RegFiles::make( 'mlc', array( $rf_l['Rest Awhile'], $rf_l['Copper Sky'] ), get_option( Songpress_RegFiles::OPT )['blank']['mlc'], $rf_mlc ) );
check( 'regfiles: the headings stay as they were', array( $rf_t[1], $rf_t[3] ), array( $rf_read( $rf_mlc )[1], $rf_read( $rf_mlc )[3] ) );
check( 'regfiles: a song\'s first line has the song, a writer, your publisher and one recording', $rf_t[4], array( 1 => 'Rest Awhile', 3 => Songpress_Serial::format( 1, 0 ), 5 => 'Rest a While', 6 => 'AT', 7 => 'Calloway', 8 => 'June', 9 => '00987654321', 10 => 'CA', 12 => 'Tin Roof Songs', 13 => '00123456789', 14 => 'E', 15 => '60', 16 => 'Rest Awhile (Acoustic)', 17 => 'The Lanterns', 18 => 'QZKIT1900002', 19 => 'Tin Roof Records' ) );
check( 'regfiles: the next writer has a line with nothing before the name, and somebody else\'s publisher stays out', array( $rf_t[5], $rf_t[6][1] ), array( array( 7 => 'Marsh', 8 => 'Theo', 10 => 'CA' ), 'Copper Sky' ) );
check( 'regfiles: marking without a saved file changes nothing', array( false !== strpos( $rf_do( 'mark', array( 'org' => 'mlc', 'do' => 'sent' ) ), 'Nothing was marked' ), count( $rf_by( 'mlc' ) ) ), array( true, 4 ) );
$rf_o = get_option( Songpress_RegFiles::OPT );
update_option( Songpress_RegFiles::OPT, array( 'last' => array( 'mlc' => array( 'day' => '2026-12-29', 'ids' => array( $rf_a->fam, $rf_c->fam ) ) ) ) + $rf_o, false );
$rf_do( 'mark', array( 'org' => 'mlc', 'do' => 'sent' ) );
check( 'regfiles: uploaded songs are In progress and leave the list', array_keys( $rf_by( 'mlc' ) ), array( 'Slow River Home', 'Suno & <Sons>' ) );

/* SoundExchange */
$rf_do( 'setup', array( 'org' => 'soundex', 'basis' => 'mine', 'pct' => '250', 'label' => 'Calloway' ) );
check( 'regfiles: a claim is never made up', array( get_option( Songpress_RegFiles::OPT )['basis'], get_option( Songpress_RegFiles::OPT )['pct'], false !== strpos( $rf_do( 'save', array( 'org' => 'soundex' ) ), 'how you claim' ) ), array( '', '100', true ) );
$rf_do( 'setup', array( 'org' => 'soundex', 'basis' => 'owner', 'pct' => '50%', 'label' => 'Calloway Records' ) );
$rf_l = $rf_by( 'soundex' );
check( 'regfiles: one line for each recording, and one without an ISRC says so', array( array_keys( $rf_l ), array_keys( $rf_l['Rest Awhile (Live)']['gaps'] )[0] ), array( array( 'Rest Awhile (Acoustic)', 'Rest Awhile (Live)', 'Slow River Home', 'Copper Sky', 'Suno & <Sons>' ), 'isrc' ) );
check( 'regfiles: a column the form marks as needed is a gap when it is empty', array_keys( $rf_l['Slow River Home']['gaps'] ), array( 'upc' ) );
$rf_t = $rf_read( Songpress_RegFiles::make( 'soundex', array( $rf_l['Rest Awhile (Acoustic)'], $rf_l['Suno & <Sons>'] ), get_option( Songpress_RegFiles::OPT )['blank']['soundex'], $rf_sx ) );
check( 'regfiles: the recording\'s line, below the example', array( $rf_t[5][1], $rf_t[6], $rf_t[7][2], $rf_t[7][11] ), array( 'Example Artist', array( 1 => 'The Lanterns', 2 => 'Rest Awhile (Acoustic)', 3 => 'QZKIT1900002', 4 => 'Copyright Owner', 5 => '50', 6 => '05/05/2025', 7 => 'Perpetuity', 8 => 'The Lanterns', 9 => 'Porch Light', 10 => '0198000012345', 11 => 'Tin Roof Records' ), 'Suno & <Sons>', 'Calloway Records' ) );
$wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $rf_c->ids[1], 'kind' => 'isrc', 'value' => 'QZKIT1900003' ) );
$rf_two = (int) $wpdb->insert_id;
$rf_l   = $rf_by( 'soundex' );
check( 'regfiles: an ISRC on two songs goes in for neither', array( isset( $rf_l['Slow River Home']['gaps']['bad'] ), $rf_l['Copper Sky']['rows'][0]['isrc'] ), array( true, 'QZKIT1900004' ) );
$wpdb->delete( 'wp_songpress_identifiers', array( 'id' => $rf_two ) );

/* ASCAP */
$rf_l = $rf_by( 'ascap' );
check( 'regfiles: ASCAP\'s songs, with what is missing', array( array_keys( $rf_l ), array_keys( $rf_l['Rest Awhile']['gaps'] ) ), array( array( 'Rest Awhile', 'Slow River Home', 'Copper Sky' ), array( 'wipi Theo Marsh', 'pipi Marsh Music' ) ) );
$_GET = array( 'song' => (string) $rf_a->fam );
$rf_h = Songpress_RegFiles::render( 'ascap' );
$_GET = array();
check( 'regfiles: its sheet shows a share as the form counts it, half for the writers', array( false !== strpos( $rf_h, 'Share 60%, which is 30% on the form' ), false !== strpos( $rf_h, 'data-copy="00987654321"' ) ), array( true, true ) );
$rf_do( 'mark', array( 'org' => 'ascap', 'fam' => (string) $rf_a->fam ) );
check( 'regfiles: sent, it is In progress at ASCAP', array_keys( $rf_by( 'ascap' ) ), array( 'Slow River Home', 'Copper Sky' ) );
$rf_h = Songpress_RegFiles::render( 'mlc' ) . Songpress_RegFiles::render( 'soundex' ) . Songpress_RegFiles::render( 'ascap' ) . Songpress_RegFiles::box();
check( 'regfiles: the pages come out whole, with titles made safe', array( substr_count( $rf_h, '<div' ) - substr_count( $rf_h, '</div>' ), substr_count( $rf_h, '<form' ) - substr_count( $rf_h, '</form>' ), false === strpos( $rf_h, '<Sons>' ) ), array( 0, 0, true ) );

if ( getenv( 'SP_REG_PAGES' ) ) { // the same screens as files to look at: tests/reg-pages.sh puts the app around them
	$rf_dir = rtrim( getenv( 'SP_REG_PAGES' ), '/' );
	foreach ( array( $rf_a->fam, $rf_c->fam ) as $f ) { foreach ( array( 'mlc', 'ascap' ) as $k ) { Songpress_Registrations::set_progress( $f, $k, false ); } }
	$wpdb->update( 'wp_songpress_songs', array( 'archived_at' => '2026-01-01' ), array( 'family_id' => $rf_d->fam ) );
	foreach ( array( 'Paper Boats', 'Window Seat', 'Halfway to Tulsa' ) as $i => $t ) {
		$rf_x = $rf_song( $t, array( $rf_june, array( 'Theo Marsh', 40 ), $rf_pub ), array( array( 'QZKIT190001' . $i, array( 'release_date' => '2024-0' . ( $i + 3 ) . '-15' ) + $rf_out ) ) );
		$wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $rf_x->ids[1], 'kind' => 'upc', 'value' => '19800001240' . $i ) );
	}
	Songpress_Songs::forget_credits();
	$rf_save = function ( $name, $html ) use ( $rf_dir ) { file_put_contents( "$rf_dir/$name.body", str_replace( array( 'https://site.test/', 'https:\\/\\/site.test\\/' ), '/', $html ) ); };
	$rf_save( 'mlc', Songpress_RegFiles::render( 'mlc' ) );
	$rf_save( 'soundexchange', Songpress_RegFiles::render( 'soundex' ) );
	$rf_save( 'ascap', Songpress_RegFiles::render( 'ascap' ) );
	$_GET = array( 'song' => (string) $rf_a->fam );
	$rf_save( 'ascap-song', Songpress_RegFiles::render( 'ascap' ) );
	$_GET = array();
	if ( ! function_exists( 'size_format' ) ) { function size_format( $b ) { return round( $b / 1048576, 1 ) . ' MB'; } }
	if ( ! function_exists( 'wp_max_upload_size' ) ) { function wp_max_upload_size() { return 67108864; } }
	if ( ! function_exists( 'wp_nonce_url' ) ) { function wp_nonce_url( $u ) { return $u; } }
	if ( ! class_exists( 'Songpress_DbExport', false ) ) { require __DIR__ . '/../includes/class-dbexport.php'; }
	$rf_save( 'uploads', Songpress_Uploads::render() );
	$rf_ok = function ( $org ) { return array_values( array_filter( Songpress_RegFiles::due( $org ), function ( $s ) { return ! $s['gaps']; } ) ); };
	file_put_contents( "$rf_dir/mlc-filled.xlsx", Songpress_RegFiles::make( 'mlc', $rf_ok( 'mlc' ), get_option( Songpress_RegFiles::OPT )['blank']['mlc'], $rf_mlc ) );
	file_put_contents( "$rf_dir/soundexchange-filled.xlsx", Songpress_RegFiles::make( 'soundex', $rf_ok( 'soundex' ), get_option( Songpress_RegFiles::OPT )['blank']['soundex'], $rf_sx ) );
}
