<?php
/* Run by tests/versions.php. The one table (Songpress_Fields) says, for each field, where it can be edited: on the original work (standard),
   on a version, on a Unique version. Values go from the original to its versions, never back. */

foreach ( array( 'families', 'songs', 'credits', 'history', 'lyric_versions', 'earnings', 'person_earnings' ) as $x ) {
	$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
}
Songpress_Songs::forget_credits();

$fl_new = function ( $rules ) { // a made-up work, one version made with these rules
	Songpress_Fields::$ticks = $rules;
	$r = Songpress_Songs::create( array( 'title' => 'Level Song', 'musical_key' => 'C', 'tempo' => '90', 'lyrics' => 'root words', 'story' => 'root story', 'album' => 'root album' ), 1 );
	Songpress_Songs::replace_credits( $r, array( array( 'role' => 'writer', 'name' => 'Ann', 'share' => '100' ), array( 'role' => 'performer', 'name' => 'Root Singer' ) ) );
	Songpress_Songs::sync_shared( $r );
	return array( $r, Songpress_Songs::create_version( $r, 1 ) );
};
$fl = function ( $id, $f ) { return (string) Songpress_Songs::get( $id )->$f; };
$fl_save = function ( $id, $data ) { Songpress_Songs::update( $id, $data ); Songpress_Songs::sync_shared( $id ); };

// ticked on the original, a version and a Unique version
$open = array( 'musical_key' => array( 1, 1, 1, 2 ) );
list( $r, $v ) = $fl_new( $open );
$w = Songpress_Songs::create_version( $r, 1 );
check( 'levels, all three: a new version starts with the original\'s', $fl( $v, 'musical_key' ), 'C' );
$fl_save( $v, array( 'musical_key' => 'E' ) );
check( 'levels, all three: a version keeps what is typed on it, and it goes nowhere else', array( $fl( $v, 'musical_key' ), $fl( $r, 'musical_key' ), $fl( $w, 'musical_key' ) ), array( 'E', 'C', 'C' ) );
$fl_save( $r, array( 'musical_key' => 'D' ) );
check( 'levels, all three: a change on the original reaches only the version that was not changed', array( $fl( $v, 'musical_key' ), $fl( $w, 'musical_key' ) ), array( 'E', 'D' ) );
Songpress_Songs::set_unique( $w, true );
$fl_save( $r, array( 'musical_key' => 'G' ) );
check( 'levels, all three: a Unique version follows the original until it is changed there', $fl( $w, 'musical_key' ), 'G' );
Songpress_Songs::set_unique( $v, true );
Songpress_Songs::set_unique( $v, false );
check( 'levels, all three: unticking Unique leaves what is the version\'s own', $fl( $v, 'musical_key' ), 'E' );
$x = Songpress_Songs::create_version( $v, 1 );
check( 'levels, all three: a version made from a version starts with the original\'s', $fl( $x, 'musical_key' ), 'G' );

// ticked on the original and a Unique version
list( $r, $v ) = $fl_new( array( 'lyrics' => array( 1, 0, 1, 2 ) ) );
$fl_save( $v, array( 'lyrics' => 'typed on the version' ) );
check( 'levels, not on a version: the version shows the original\'s, whatever is sent', $fl( $v, 'lyrics' ), 'root words' );
Songpress_Songs::set_unique( $v, true );
$fl_save( $v, array( 'lyrics' => 'its own words' ) );
$fl_save( $r, array( 'lyrics' => 'new root words' ) );
check( 'levels, not on a version: a Unique version has its own', array( $fl( $v, 'lyrics' ), $fl( $r, 'lyrics' ) ), array( 'its own words', 'new root words' ) );

// ticked on the original only
list( $r, $v ) = $fl_new( array( 'story' => array( 1, 0, 0, 2 ) ) );
Songpress_Songs::set_unique( $v, true );
$fl_save( $v, array( 'story' => 'typed' ) );
$fl_save( $r, array( 'story' => 'new story' ) );
check( 'levels, original only: even a Unique version has the original\'s', $fl( $v, 'story' ), 'new story' );

// not on the original
list( $r, $v ) = $fl_new( array() );
check( 'levels, not on the original: starts empty on a version', $fl( $v, 'album' ), '' );

// people go by the same table
$perf = array( 'performer' => array( 1, 1, 1, 2 ) );
list( $r, $v ) = $fl_new( $perf );
$w = Songpress_Songs::create_version( $r, 1 );
check( 'levels, people: ticked everywhere, a new version starts with the original\'s performers', people( $v, 'performer' ), array( 'Root Singer:-' ) );
$cast = function ( $id, $who ) { Songpress_Songs::replace_credits( $id, array( array( 'role' => 'writer', 'name' => 'Ann', 'share' => '100' ), array( 'role' => 'performer', 'name' => $who ) ) ); Songpress_Songs::sync_shared( $id ); };
$cast( $v, 'Own Singer' );
$cast( $r, 'New Singer' );
check( 'levels, people: a version\'s own performers stay, the others follow', array( people( $v, 'performer' ), people( $w, 'performer' ) ), array( array( 'Own Singer:-' ), array( 'New Singer:-' ) ) );
list( $r, $v ) = $fl_new( array( 'performer' => array( 1, 0, 1, 2 ) ) );
$cast( $v, 'Typed Singer' );
check( 'levels, people: not ticked on a version, it shows the original\'s', people( $v, 'performer' ), array( 'Root Singer:-' ) );

// a version whose performers are blank today is not filled in by a catch-up: performers share DistroKid money
list( $r, $v ) = $fl_new( array( 'performer' => array( 1, 1, 1, 0 ) ) );
Songpress_Fields::$ticks = $perf;
Songpress_Songs::set_unique( $v, true );
Songpress_Songs::set_unique( $v, false );
check( 'levels, people: a version made before with no performers stays that way', people( $v, 'performer' ), array() );
Songpress_Fields::$ticks = array();
