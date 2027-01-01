<?php
// MLC money the old catalog brought from before the first statement: listed, taken out after a backup, and put back (0.72.386).
// Made-up names and figures. Run by tests/versions.php; uses the helpers of share-gaps.php.
$sg_wipe();
$wpdb->query( "DELETE FROM wp_songpress_legacy_rows WHERE source_table = 'early_mlc'" );
$em     = 'Songpress_EarlyMlc';
$em_w   = array( array( 'writer', 'June Calloway', 60 ), array( 'writer', 'Theo Marsh', 40 ), array( 'performer', 'June Calloway', 25 ) );
$em_a   = $sg_song( 'Harbor Road', $em_w );
$em_b   = $sg_song( 'Paper Moons', $em_w );
$em_old = function ( $song, $title, $q, $amt, $src = 'mlc' ) use ( $sg_line ) { foreach ( array( 'June Calloway' => 0.6, 'Theo Marsh' => 0.4 ) as $who => $part ) { $sg_line( $who, $title, $song, $q, $src, round( $amt * $part, 6 ) ); } };
$em_sum = function ( $table, $where = '1=1' ) use ( $wpdb ) { return round( (float) $wpdb->get_var( "SELECT SUM(amount) FROM wp_songpress_$table WHERE $where" ), 2 ); };
$em_all = function () use ( $wpdb ) { $o = array(); foreach ( array( 'earnings' => 'song_id, quarter, src, amount', 'person_earnings' => 'person, person_key, work_title, song_id, quarter, src, amount' ) as $t => $c ) { $l = array_map( function ( $r ) { $r = (array) $r; $r['amount'] = round( (float) $r['amount'], 6 ); return implode( '|', $r ); }, $wpdb->get_results( "SELECT $c FROM wp_songpress_$t" ) ); sort( $l ); $o[] = $l; } return $o; };

// the old catalog: people's lines for both songs and a title that is no song here, and a little income on one song; ASCAP money of the same time
foreach ( array( array( '2021-Q2', 12.345678 ), array( '2022-Q1', 20.01 ), array( '2022-Q3', 7.77 ) ) as $x ) { $em_old( $em_a, 'Harbor Road', $x[0], $x[1] ); }
$em_old( $em_b, 'Paper Moons', '2022-Q3', 30 );
$em_old( 0, 'Old Pier', '2022-Q2', 5 );
put( 'earnings', array( 'song_id' => $em_a, 'quarter' => '2022-Q1', 'src' => 'mlc', 'amount' => 6 ) );
$em_old( $em_a, 'Harbor Road', '2022-Q1', 9, 'ascap' );
put( 'earnings', array( 'song_id' => $em_a, 'quarter' => '2022-Q1', 'src' => 'ascap', 'amount' => 9 ) );

check( 'early mlc: with no MLC statement loaded nothing is called early', array( $em::first_statement(), $em::rows(), $em::link() ), array( '', array( 'person_earnings' => array(), 'earnings' => array() ), '' ) );
check( 'early mlc: and nothing can be taken out', is_wp_error( $em::take_out( $em::key( $em::rows() ) ) ), true );

// statements, the first one in 2022 Q4, a later one after the settled quarters, DistroKid, and a payment since
$em_st = function ( $title, $amt, $q ) { return array( 'title' => $title, 'isrc' => '', 'amount' => $amt, 'quarter' => $q, 'month' => '', 'store' => '', 'units' => 0 ); };
$em_ls = array( $em_st( 'Harbor Road', 1, '2022-Q4' ), $em_st( 'Harbor Road', 50, '2024-Q1' ), $em_st( 'Paper Moons', 25, '2026-Q1' ) );
Songpress_Statements::keep( 'mlc', $em_ls );
Songpress_Uploads::apply( 'mlc', $em_ls );
$sg_load( 'distrokid', array( array( 'Harbor Road', 40, '2022-Q1' ), array( 'Harbor Road', 10, '2026-Q1' ) ) );
put( 'payments', array( 'pay_year' => 2026, 'pay_quarter' => 1, 'kind' => 'writer', 'party' => 'June Calloway', 'party_key' => Songpress_Money::person_key( 'June Calloway' ), 'amount' => 5, 'paid' => 1 ) );

$em_was  = $em_all();
$em_rows = $em::rows();
check( 'early mlc: only MLC lines from before the first statement are in it', array( $em::first_statement(), count( $em_rows['person_earnings'] ), count( $em_rows['earnings'] ), array_values( array_unique( array_column( array_merge( $em_rows['person_earnings'], $em_rows['earnings'] ), 'src' ) ) ), max( array_column( $em_rows['person_earnings'], 'quarter' ) ) ), array( '2022-Q4', 10, 1, array( 'mlc' ), '2022-Q3' ) );
check( 'early mlc: the list has each song once, the biggest first', array_map( function ( $s ) { return array( $s->title, round( $s->shares, 2 ), $s->income, array_keys( $s->rows ) ); }, $em::songs( $em_rows ) ), array( array( 'Harbor Road', 40.13, 6.0, array( '2021-Q2', '2022-Q1', '2022-Q3' ) ), array( 'Paper Moons', 30.0, 0.0, array( '2022-Q3' ) ), array( 'Old Pier', 5.0, 0.0, array( '2022-Q2' ) ) ) );
$em_html = $em::render();
check( 'early mlc: showing it changes nothing, and it says so', array( $em_all() === $em_was, false !== strpos( $em_html, 'Nothing has changed yet.' ), false !== strpos( $em_html, 'Take it out' ), false !== strpos( $em_html, 'Old Pier' ), false !== strpos( $em::link(), 'sp_page=early-mlc' ) ), array( true, true, true, true, true ) );
if ( getenv( 'SP_EARLY_PAGE' ) ) { file_put_contents( getenv( 'SP_EARLY_PAGE' ), str_replace( 'https://site.test/', '/', $em_html ) ); } // the screen as a file: SP_BODY=<it> php tests/works-pager.php '?sp_page=early-mlc'

// what the screen says beforehand is what happens; owed is the same for everyone, earned and paid go down alike
$em_owed = function () { $o = array(); $paid = Songpress_Money::paid_by_person(); foreach ( Songpress_Money::person_grid() as $r ) { $o[ $r->person_key ] = ( $o[ $r->person_key ] ?? 0 ) + (float) $r->total; } foreach ( $o as $k => $v ) { $o[ $k ] = $v - ( $paid[ $k ] ?? 0 ); } ksort( $o ); return $o; };
list( $em_b4, $em_af, $em_by ) = $em::effect();
$em_ow0 = $em_owed();
check( 'early mlc: now is what Money shows', $em_b4, Songpress_Money::people_totals() );
$em_key = $em::key( $em_rows );
$em_r   = $em::out( $em_key );
check( 'early mlc: taken out on both sides', is_wp_error( $em_r ) ? $em_r->get_error_message() : array( round( $em_r['shares'], 2 ), $em_r['income'], $em_sum( 'person_earnings', "src='mlc' AND quarter < '2022-Q4'" ), $em_sum( 'earnings', "src='mlc' AND quarter < '2022-Q4'" ) ), array( 75.13, 6.0, 0.0, 0.0 ) );
check( 'early mlc: the totals became what the screen said', Songpress_Money::people_totals(), $em_af );
$em_ow1 = $em_owed();
check( 'early mlc: everyone is owed what they were, to the rounding of a few quarters', array( array_keys( $em_ow0 ) === array_keys( $em_ow1 ), max( array_map( function ( $a, $b ) { return abs( $a - $b ); }, $em_ow0, $em_ow1 ) ) < 0.011, abs( $em_af['owed'] - $em_b4['owed'] ) < 0.02, $em_b4['owed'] > 15 ), array( true, true, true, true ) );
check( 'early mlc: earned and paid go down by what was taken out', array( abs( $em_b4['earned'] - $em_af['earned'] - 75.13 ) < 0.02, abs( $em_b4['paid'] - $em_af['paid'] - 75.13 ) < 0.02 ), array( true, true ) );
$em_rest = function ( $all ) { return array_map( function ( $l ) { return array_values( array_filter( $l, function ( $r ) { return ! preg_match( '/\|(2021-Q2|2022-Q[123])\|mlc\|/', $r ); } ) ); }, $all ); };
check( 'early mlc: statements, other income, performers and later quarters are untouched', $em_all(), $em_rest( $em_was ) );
check( 'early mlc: people have what the MLC statements brought in, no more', array( $em_sum( 'person_earnings', "src='mlc'" ), $em_sum( 'earnings', "src='mlc'" ) ), array( 76.0, 76.0 ) );

// a backup was made with the lines still in it
$em_files = glob( Songpress_Backup::dir() . '/*before-old-mlc-money-was-taken-out*.json.gz' );
check( 'early mlc: the backup made first still has them', array( count( $em_files ) > 0, false !== strpos( implode( '', gzfile( end( $em_files ) ) ), '2021-Q2' ) ), array( true, true ) );

// pressed twice, or after the list changed: nothing happens
$em_now = $em_all();
check( 'early mlc: a second press does nothing', array( is_wp_error( $em::take_out( $em_key ) ), $em_all() === $em_now, count( $em::records() ) ), array( true, true, 1 ) );
// working a song's money out again does not bring it back
Songpress_Uploads::rebuild_song_people( $em_a );
check( 'early mlc: changing a song\'s writers later does not bring it back', $em_sum( 'person_earnings', "src='mlc' AND quarter < '2022-Q4'" ), 0.0 );
check( 'early mlc: the way back is offered', array( false !== strpos( $em::link(), 'See or undo' ), false !== strpos( $em::render(), 'songpress_early_mlc_undo' ) ), array( true, true ) );

// undo: every line as it was
$em_u = $em::undo( $em_r['record'] );
check( 'early mlc: undo puts every line back', array( is_wp_error( $em_u ) ? $em_u->get_error_message() : $em_u['left'], array_map( 'array_values', $em_all() ) ), array( array(), $em_was ) );
check( 'early mlc: undone once', is_wp_error( $em::undo( $em_r['record'] ) ), true );
$em_old( $em_b, 'Paper Moons', '2022-Q2', 1 );
check( 'early mlc: a list that changed since it was opened is not taken out', array( is_wp_error( $em::take_out( $em_key ) ), $em_sum( 'person_earnings', "src='mlc' AND quarter < '2022-Q4'" ) ), array( true, 76.13 ) );

// an undo after an older statement was loaded leaves that quarter to the statement
$em_r = $em::take_out( $em::key( $em::rows() ) );
$em_l = array( $em_st( 'Harbor Road', 2, '2022-Q3' ) );
Songpress_Statements::keep( 'mlc', $em_l );
Songpress_Uploads::apply( 'mlc', $em_l );
$em_u = $em::undo( $em_r['record'] );
check( 'early mlc: undo leaves a quarter that has a statement now', array( $em_u['left'], $em_sum( 'person_earnings', "src='mlc' AND quarter = '2022-Q3'" ), $em_sum( 'person_earnings', "src='mlc' AND quarter < '2022-Q3'" ) ), array( array( '2022-Q3' ), 2.0, 38.36 ) );

// quarters that are not settled are never in it: there it would change what is owed
$GLOBALS['opts']['songpress_band_settled'] = '2021-Q4';
check( 'early mlc: only quarters paid in full', array_values( array_unique( array_column( $em::rows()['person_earnings'], 'quarter' ) ) ), array( '2021-Q2' ) );
unset( $GLOBALS['opts']['songpress_band_settled'] );
$wpdb->query( "DELETE FROM wp_songpress_legacy_rows WHERE source_table = 'early_mlc'" );
$sg_wipe();
