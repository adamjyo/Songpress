<?php
/* Run by tests/versions.php after shared-save.php (it uses its helpers). What one set for an original and its versions must never do:
   lose or overwrite writers, shares, words or numbers that nobody changed. */

$sf_w    = function ( $name, $share = '', $more = array() ) { return $more + array( 'role' => 'writer', 'name' => $name, 'share' => $share ); };
$sf_mk   = function () use ( $sf_w ) {
	$r = Songpress_Songs::create( array( 'title' => 'Safe Song', 'lyrics' => 'root words', 'musical_key' => 'G' ), 1 );
	Songpress_Songs::replace_credits( $r, array( $sf_w( 'Ann', '70' ), $sf_w( 'Bo', '30' ) ) );
	Songpress_Songs::replace_identifiers( $r, array( array( 'kind' => 'iswc', 'value' => 'T-1' ) ), 0 );
	Songpress_Songs::sync_shared( $r );
	return array( $r, Songpress_Songs::create_version( $r, 1 ), Songpress_Songs::create_version( $r, 1 ) );
};
$sf_all  = function ( $id ) use ( $ss_f, $ft_who, $ft_code ) { return array( $ss_f( $id, 'lyrics' ), $ft_who( $id ), $ft_code( $id ) ); };
$sf_earn = function ( $id ) use ( $wpdb ) { $wpdb->insert( 'wp_songpress_earnings', array( 'song_id' => $id, 'quarter' => '2025-Q1', 'src' => 'ascap', 'amount' => 100 ) ); Songpress_Uploads::rebuild_song_people( $id, false ); };
$sf_paid = function ( $id ) use ( $wpdb ) { $o = array(); foreach ( $wpdb->get_results( "SELECT person, ROUND(amount, 2) a FROM wp_songpress_person_earnings WHERE song_id = $id AND src = 'ascap' ORDER BY person" ) as $x ) { $o[] = $x->person . ' ' . (float) $x->a; } return implode( ', ', $o ); };
$sf_form = function ( $id, $change = array() ) use ( $ss_f ) { // what the editor sends for a work as it stands, with something changed
	$codes = array();
	foreach ( array( 'ascap', 'iswc', 'mlc' ) as $k ) {
		$codes[ $k ] = array( 'kind' => $k, 'value' => '' );
	}
	foreach ( Songpress_Songs::identifiers( $id ) as $i ) {
		$codes[ $i->kind ] = array( 'kind' => $i->kind, 'value' => $i->value );
	}
	$who = array();
	foreach ( Songpress_Songs::credits( $id ) as $c ) {
		$who[ $c->role ][] = array( 'name' => $c->name, 'share' => (string) $c->share, 'ipi' => $c->ipi, 'user_id' => $c->user_id );
	}
	return $change + array( 'title' => $ss_f( $id, 'title' ), 'lyrics' => $ss_f( $id, 'lyrics' ), 'musical_key' => $ss_f( $id, 'musical_key' ), 'codes' => array_values( $codes ), 'credits' => $who, 'credit_roles' => array( 'writer', 'publisher', 'performer', 'producer' ) );
};
$sf_safe = array( 'root words', 'Ann:70 Bo:30', 'iswc:T-1' );

// ---- a work that joins a family takes the family's set, it does not replace it ----
list( $r, $v, $w ) = $sf_mk();
$sf_earn( $r );
$a = $ss_send( 0, array( 'title' => 'Safe Song live', 'new_serial' => $ss_f( $r, 'serial' ) . '-05', 'lyrics' => 'typed words', 'musical_key' => 'A', 'credits' => array( 'writer' => array( array( 'name' => 'Starter Name', 'share' => '100' ) ), 'performer' => array( array( 'name' => 'Band' ) ) ), 'credit_roles' => array( 'writer', 'publisher', 'performer' ), 'codes' => array( array( 'kind' => 'iswc', 'value' => '' ), array( 'kind' => 'isrc', 'value' => 'QZSAF2600001' ) ) ) );
$x = (int) $wpdb->get_var( "SELECT id FROM wp_songpress_songs WHERE serial = '" . $ss_f( $r, 'serial' ) . "-05'" );
check( 'joins: a new work typed with a version\'s number leaves the original and its versions as they are', array( $a->ok, $sf_all( $r ), $sf_all( $v ), $sf_paid( $r ) ), array( true, $sf_safe, $sf_safe, 'Ann 70, Bo 30' ) );
check( 'joins: it takes their words, writers and numbers, and keeps its own key, band and ISRC', array( $ss_f( $x, 'lyrics' ), trim( $ft_who( $x ) . ' ' . implode( ' ', people( $x, 'performer' ) ) ), $ft_code( $x ), $ss_f( $x, 'musical_key' ), $ss_f( $x, 'release_title' ) ), array( 'root words', 'Ann:70 Bo:30 Band:-', 'isrc:QZSAF2600001 iswc:T-1', 'A', 'Safe Song live' ) );
check( 'joins: what was typed is kept in its history', array( false !== strpos( wp_json_encode( $ft_log( $x, 'took_original' ) ), 'Starter Name' ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_lyric_versions WHERE body LIKE '%typed words%'" ) > 0 ), array( true, true ) );
$y = Songpress_Songs::create( array( 'title' => 'Other', 'lyrics' => 'other words' ), 1 );
Songpress_Songs::replace_credits( $y, array( $sf_w( 'Cy', '100' ) ) );
Songpress_Songs::change_serial( $y, $ss_f( $r, 'serial' ) . '-06' );
check( 'joins: a work renumbered to be a version takes them at once', array( $sf_all( $y ), $sf_all( $r ) ), array( $sf_safe, $sf_safe ) );

// ---- a version that is out of step: only what was changed on the page goes to the others ----
list( $r, $v, $w ) = $sf_mk();
$sf_earn( $r );
$wpdb->query( "DELETE FROM wp_songpress_identifiers WHERE song_id = $v" );
$wpdb->query( "DELETE FROM wp_songpress_credits WHERE song_id = $v AND name = 'Bo'" );
$wpdb->query( "UPDATE wp_songpress_credits SET share = 100 WHERE song_id = $v" );
Songpress_Songs::forget_credits();
$ss_send( $v, $sf_form( $v, array( 'lyrics' => 'new words' ) ) );
check( 'out of step: a change of words on a version leaves the writers and numbers of the others alone', array( $sf_all( $r ), $sf_all( $v ), $sf_all( $w ), $sf_paid( $r ) ), array( array( 'new words', 'Ann:70 Bo:30', 'iswc:T-1' ), array( 'new words', 'Ann:70 Bo:30', 'iswc:T-1' ), array( 'new words', 'Ann:70 Bo:30', 'iswc:T-1' ), 'Ann 70, Bo 30' ) );
put( 'identifiers', array( 'song_id' => $r, 'kind' => 'mlc', 'value' => 'M9' ) );
$ss_send( $v, $sf_form( $v, array( 'lyrics' => 'newer words' ) ) );
check( 'out of step: nor is a number that only the original has taken away', array( $ft_code( $r ), $ft_code( $v ) ), array( 'iswc:T-1 mlc:M9', 'iswc:T-1 mlc:M9' ) );
list( $r, $v, $w ) = $sf_mk();
Songpress_Corrections::add_code( $r, 'mlc', 'M7' );
check( 'Corrections: a number added to an original is on its versions too', array( $ft_code( $r ), $ft_code( $v ), $ft_code( $w ) ), array_fill( 0, 3, 'iswc:T-1 mlc:M7' ) );

// ---- an original's page left open while a version is changed ----
list( $r, $v, $w ) = $sf_mk();
$sf_old = $sf_form( $r ) + array( 'revision' => (int) Songpress_Songs::get( $r )->revision );
$ss_send( $v, $sf_form( $v, array( 'credits' => array( 'writer' => array( array( 'name' => 'Ann', 'share' => '60' ), array( 'name' => 'Bo', 'share' => '40' ) ) ) ) ) );
$a = $ss_send( $r, $sf_old );
check( 'open page: a save from the original\'s page opened before a version\'s writers changed is turned away', array( $a->ok, $ft_who( $r ), $ft_who( $w ) ), array( false, 'Ann:60 Bo:40', 'Ann:60 Bo:40' ) );
$sf_old = $sf_form( $r ) + array( 'revision' => (int) Songpress_Songs::get( $r )->revision );
$ss_send( $v, $sf_form( $v, array( 'codes' => array( array( 'kind' => 'iswc', 'value' => 'T-2' ) ) ) ) );
$a = $ss_send( $r, $sf_old );
check( 'open page: and before a version\'s number changed', array( $a->ok, $ft_code( $r ) ), array( false, 'iswc:T-2' ) );

// ---- a UPC or DistroKid number on an original stays ----
list( $r, $v, $w ) = $sf_mk();
put( 'identifiers', array( 'song_id' => $r, 'kind' => 'upc', 'value' => '123' ) );
put( 'identifiers', array( 'song_id' => $r, 'kind' => 'distrokid', 'value' => 'DK1' ) );
$ss_send( $v, $sf_form( $v, array( 'codes' => array( array( 'kind' => 'ascap', 'value' => '5' ), array( 'kind' => 'iswc', 'value' => 'T-1' ) ) ) ) );
check( 'release numbers: an original keeps its UPC and DistroKid number when a version\'s ASCAP number changes', array( $ft_code( $r ), $ft_code( $w ) ), array( 'ascap:5 distrokid:DK1 iswc:T-1 upc:123', 'ascap:5 iswc:T-1' ) );
$sf_pass = function ( $fam, $st = array() ) { // the one-time pass over this family and any after it
	$GLOBALS['opts']['songpress_put_back']      = array( 'done' => 1 );
	$GLOBALS['opts']['songpress_take_original'] = $st + array( 'backup' => 'x', 'after' => $fam - 1, 'took' => array() );
	while ( ! Songpress_TakeOriginal::batch( 50 ) ) {}
	return $GLOBALS['opts']['songpress_take_original']['took'];
};
list( $r, $v, $w ) = $sf_mk();
$sf_fam = (int) $ss_f( $r, 'family_id' );
put( 'identifiers', array( 'song_id' => $r, 'kind' => 'upc', 'value' => '123' ) );
put( 'identifiers', array( 'song_id' => $v, 'kind' => 'mlc', 'value' => 'M1' ) );
$sf_pass( $sf_fam );
check( 'release numbers: and in the one-time pass, when a number only a version had goes to it', array( $ft_code( $r ), $ft_code( $w ) ), array( 'iswc:T-1 mlc:M1 upc:123', 'iswc:T-1 mlc:M1' ) );

// ---- the one-time pass: cut off half-way, and words ----
list( $r, $v, $w ) = $sf_mk();
$sf_fam = (int) $ss_f( $r, 'family_id' );
$wpdb->query( "UPDATE wp_songpress_credits SET share = 50 WHERE song_id = $v" );
Songpress_Songs::forget_credits();
$sf_earn( $v );
$was = $sf_paid( $v );
class SP_Cut_Off extends Exception {}
class CutWpdb extends FakeWpdb { function __construct( $o ) { $this->pdo = $o->pdo; } function query( $sql ) { if ( false !== strpos( $sql, 'person_earnings' ) ) { throw new SP_Cut_Off( '' ); } return parent::query( $sql ); } }
$GLOBALS['wpdb'] = $wpdb = new CutWpdb( $ss_db ); // the request ends between the writers and the money
try { $sf_pass( $sf_fam ); } catch ( SP_Cut_Off $e ) { $was .= ', cut off'; }
$GLOBALS['wpdb'] = $wpdb = $ss_db;
Songpress_Songs::forget_credits();
while ( ! Songpress_TakeOriginal::batch( 50 ) ) {}
check( 'one-time pass, cut off: the next request finishes the money and lists the version', array( $was, $ft_who( $v ), $sf_paid( $v ), $GLOBALS['opts']['songpress_take_original']['took'] ), array( 'Ann 50, Bo 50, cut off', 'Ann:70 Bo:30', 'Ann 70, Bo 30', array( $v ) ) );
list( $r, $v, $w ) = $sf_mk();
$sf_fam = (int) $ss_f( $r, 'family_id' );
$wpdb->query( "UPDATE wp_songpress_songs SET lyrics = 'its own rewrite' WHERE id = $v" );
check( 'one-time pass: a version that lost only its words is listed', array( $sf_pass( $sf_fam ), $ss_f( $v, 'lyrics' ), false !== strpos( Songpress_TakeOriginal::report_html(), $ss_f( $v, 'serial' ) . ' ' ) ), array( array( $v ), 'root words', true ) );
$GLOBALS['wpdb'] = $wpdb = new BusyWpdb( $ss_db );
$GLOBALS['opts']['songpress_take_original'] = array( 'backup' => 'x', 'after' => $sf_fam - 1, 'took' => array() );
$sf_busy = Songpress_TakeOriginal::batch( 50 );
$GLOBALS['wpdb'] = $wpdb = $ss_db;
check( 'one-time pass: it waits while somebody is saving the same song', array( $sf_busy, $GLOBALS['opts']['songpress_take_original']['after'] ), array( false, $sf_fam - 1 ) );
while ( ! Songpress_TakeOriginal::batch( 50 ) ) {}

// ---- a writing session with no shares filled in ----
list( $r, $v, $w ) = $sf_mk();
$wpdb->insert( 'wp_songpress_sessions', array( 'title' => 'S', 'song_id' => $v, 'session_date' => '2026-01-01', 'lyrics' => '', 'audio_url' => '', 'notes' => '', 'owner_user_id' => 1 ) );
$sf_s = (int) $wpdb->insert_id;
foreach ( array( 'ann', 'Bo', 'Cy' ) as $nm ) {
	$wpdb->insert( 'wp_songpress_session_people', array( 'session_id' => $sf_s, 'name' => $nm, 'person_key' => strtolower( $nm ), 'share' => '' ) );
}
Songpress_Sessions::make_work( $wpdb->get_row( "SELECT * FROM wp_songpress_sessions WHERE id = $sf_s" ) );
check( 'session: somebody with no share typed keeps the share they have on the work', array( $ft_who( $r ), $ft_who( $v ), $ft_who( $w ) ), array_fill( 0, 3, 'ann:70 Bo:30 Cy:-' ) );

// ---- what was changed on a version stays, even when the original once holds the same ----
list( $r, $v, $w ) = $sf_mk();
Songpress_Songs::update( $v, array( 'musical_key' => 'C' ) );
Songpress_Songs::set_unique( $w, true );
Songpress_Songs::replace_credits( $w, array( $sf_w( 'Ann', '50' ), $sf_w( 'Bo', '50' ) ) );
Songpress_Songs::replace_identifiers( $w, array( array( 'kind' => 'iswc', 'value' => 'T-9' ) ), 2 );
foreach ( array( array( 'C', '50', '50', 'T-9' ), array( 'C#m', '55', '45', 'T-10' ) ) as $z ) { // typed on the original with a pause in the middle, so it is saved twice
	Songpress_Songs::update( $r, array( 'musical_key' => $z[0] ) );
	Songpress_Songs::replace_credits( $r, array( $sf_w( 'Ann', $z[1] ), $sf_w( 'Bo', $z[2] ) ) );
	Songpress_Songs::replace_identifiers( $r, array( array( 'kind' => 'iswc', 'value' => $z[3] ) ), 0 );
	Songpress_Songs::sync_shared( $r );
}
check( 'its own: a key changed on a version, and writers and a number on a Unique one, stay when the original passes through the same', array( $ss_f( $v, 'musical_key' ), $ss_f( $w, 'musical_key' ), $ft_who( $w ), $ft_code( $w ) ), array( 'C', 'C#m', 'Ann:50 Bo:50', 'iswc:T-9' ) );
Songpress_Songs::update( $v, array( 'musical_key' => 'C#m' ) );
Songpress_Songs::update( $r, array( 'musical_key' => 'D' ) );
Songpress_Songs::sync_shared( $r );
check( 'its own: set back to the original\'s on the version, it follows again', $ss_f( $v, 'musical_key' ), 'D' );
Songpress_Songs::update( $v, array( 'musical_key' => 'E' ) );
$x = Songpress_Songs::duplicate_version( $v, 1 );
foreach ( array( 'E', 'F' ) as $z ) {
	Songpress_Songs::update( $r, array( 'musical_key' => $z ) );
	Songpress_Songs::sync_shared( $r );
}
check( 'its own: so does the key a copy of a version came with', array( $ss_f( $v, 'musical_key' ), $ss_f( $x, 'musical_key' ) ), array( 'E', 'E' ) );
list( $r, $v, $w ) = $sf_mk();
$wpdb->query( "UPDATE wp_songpress_songs SET musical_key = 'B' WHERE id = $v" ); // from before this was kept
$sf_pass( (int) $ss_f( $r, 'family_id' ) );
foreach ( array( 'B', 'Bb' ) as $z ) {
	Songpress_Songs::update( $r, array( 'musical_key' => $z ) );
	Songpress_Songs::sync_shared( $r );
}
check( 'its own: the one-time pass marks what versions already have of their own', array( $ss_f( $v, 'musical_key' ), $ss_f( $w, 'musical_key' ) ), array( 'B', 'Bb' ) );

// ---- an account typed for a writer ----
list( $r, $v, $w ) = $sf_mk();
Songpress_Songs::replace_credits( $v, array( $sf_w( 'Ann', '70', array( 'user_id' => 55 ) ), $sf_w( 'Bo', '30', array( 'user_id' => 66 ) ) ) );
check( 'accounts: one typed for a writer on a version is on the original and the others too', array_map( function ( $z ) { return array_map( function ( $c ) { return (int) $c->user_id; }, Songpress_Songs::credits( $z ) ); }, array( $r, $v, $w ) ), array_fill( 0, 3, array( 55, 66 ) ) );

// ---- an original copied from a release ----
$wpdb->insert( 'wp_songpress_families', array( 'family_no' => 8801 ) );
$sf_fam = (int) $wpdb->insert_id;
$wpdb->insert( 'wp_songpress_songs', array( 'family_id' => $sf_fam, 'version_no' => 1, 'serial' => '8801-01', 'title' => 'T', 'stage' => 'Released', 'status' => 'released', 'audio_id' => 5, 'art_id' => 6, 'work_type' => 'Live', 'musical_key' => 'G' ) );
put( 'identifiers', array( 'song_id' => (int) $wpdb->insert_id, 'kind' => 'isrc', 'value' => 'QZSAF2600002' ) );
$x = Songpress_Songs::get( Songpress_Songs::make_root( $sf_fam )[0] );
check( 'missing original: one copied from a release does not take its status, type, cover or recording', array( (string) $x->stage, (string) $x->work_type, (int) $x->audio_id, (int) $x->art_id, $x->musical_key ), array( '', '', 0, 0, 'G' ) );
