<?php
/* Run by tests/versions.php. Adam's three columns as they stand in Songpress_Fields (nothing overridden), 2026-12-28: what each level can
   edit, what goes down, and the set that the original and its ordinary versions share both ways: writers, publishers, words, publishing
   numbers and copyright date. A Unique version follows each item of it until that item is changed there. */

foreach ( array( 'families', 'songs', 'credits', 'identifiers', 'history', 'lyric_versions', 'earnings', 'person_earnings' ) as $x ) {
	$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
}
Songpress_Songs::forget_credits();
Songpress_Fields::$ticks = array();

$ft_ann  = array( 'role' => 'writer', 'name' => 'Ann', 'share' => '100' );
$ft_make = function ( $data = array() ) use ( $ft_ann ) { // a made-up original with everything on it, and two versions
	$r = Songpress_Songs::create( $data + array( 'title' => 'Tick Song', 'alt_titles' => 'Tock Song', 'writing_date' => '2020-01-01', 'copyright_date' => '2021', 'stage' => 'Finished', 'work_type' => 'Studio', 'musical_key' => 'C', 'tempo' => '90', 'time_signature' => '4/4', 'genre' => 'Folk', 'themes' => 'sea', 'lyrics' => 'root words', 'chords_lyrics' => 'root chords', 'chordpro' => '{title: T}', 'story' => 'root story', 'art_id' => 71, 'audio_id' => 72 ), 1 );
	Songpress_Songs::replace_credits( $r, array( $ft_ann, array( 'role' => 'publisher', 'name' => 'Ann Pub' ), array( 'role' => 'performer', 'name' => 'Root Singer', 'share' => '10' ) ) );
	Songpress_Songs::replace_identifiers( $r, array( array( 'kind' => 'iswc', 'value' => 'T-1' ), array( 'kind' => 'ascap', 'value' => '11' ) ), 0 );
	Songpress_Songs::sync_shared( $r );
	return array( $r, Songpress_Songs::create_version( $r, 1 ), Songpress_Songs::create_version( $r, 1 ) );
};
$ft_get  = function ( $id, array $f ) { $s = Songpress_Songs::get( $id ); return array_map( function ( $k ) use ( $s ) { return (string) $s->$k; }, $f ); };
$ft_save = function ( $id, $data ) { Songpress_Songs::update( $id, $data ); Songpress_Songs::sync_shared( $id ); };
$ft_code = function ( $id ) { $o = array(); foreach ( Songpress_Songs::identifiers( $id ) as $i ) { $o[] = $i->kind . ':' . $i->value; } sort( $o ); return implode( ' ', $o ); };
$ft_log  = function ( $id, $action ) use ( $wpdb ) { $o = array(); foreach ( $wpdb->get_col( "SELECT detail FROM wp_songpress_history WHERE song_id = {$id} AND action = '{$action}' ORDER BY id" ) as $d ) { $o[] = json_decode( $d, true ); } return $o; };
$ft_who  = function ( $id ) { return implode( ' ', array_merge( people( $id, 'writer' ), people( $id, 'publisher' ) ) ); };

// ---- a new version starts with what is ticked on the original ----
list( $r, $v, $w ) = $ft_make();
check( 'ticks, new version: status, type, cover, audio and the musical details start as the original\'s', $ft_get( $v, array( 'stage', 'status', 'work_type', 'art_id', 'audio_id', 'musical_key', 'genre', 'themes', 'story', 'alt_titles', 'writing_date', 'copyright_date' ) ), array( 'Finished', 'finished', 'Studio', '71', '72', 'C', 'Folk', 'sea', 'root story', 'Tock Song', '2020-01-01', '2021' ) );
check( 'ticks, new version: so do the performers, with their shares', people( $v, 'performer' ), array( 'Root Singer:10' ) );
$ft_save( $r, array( 'stage' => 'Taken down!', 'work_type' => 'Live', 'art_id' => 81, 'audio_id' => 82, 'musical_key' => 'D' ) );
check( 'ticks, later changes: the key follows, but status, type, cover and audio are the version\'s own by then', $ft_get( $v, array( 'stage', 'work_type', 'art_id', 'audio_id', 'musical_key' ) ), array( 'Finished', 'Studio', '71', '72', 'D' ) );
Songpress_Songs::replace_credits( $r, array( $ft_ann, array( 'role' => 'publisher', 'name' => 'Ann Pub' ), array( 'role' => 'performer', 'name' => 'Later Singer' ) ) );
Songpress_Songs::sync_shared( $r );
check( 'ticks, later changes: and so are its performers', people( $v, 'performer' ), array( 'Root Singer:10' ) );

// ---- the original only ----
list( $r, $v, $w ) = $ft_make();
$ft_save( $v, array( 'title' => 'Typed', 'alt_titles' => 'Typed', 'writing_date' => '1999-01-01', 'musical_key' => 'E' ) );
check( 'ticks, original only: title, other titles and written-on date sent from a version are not saved; its key is, and goes nowhere', array( $ft_get( $v, array( 'title', 'alt_titles', 'writing_date', 'musical_key' ) ), $ft_get( $r, array( 'title', 'musical_key' ) ) ), array( array( 'Tick Song', 'Tock Song', '2020-01-01', 'E' ), array( 'Tick Song', 'C' ) ) );
$ft_save( $r, array( 'title' => 'New Name', 'alt_titles' => 'Other', 'writing_date' => '2019-01-01', 'musical_key' => 'F' ) );
check( 'ticks, original only: a change on the original reaches a version, not its own key', $ft_get( $v, array( 'title', 'alt_titles', 'writing_date', 'musical_key' ) ), array( 'New Name', 'Other', '2019-01-01', 'E' ) );
Songpress_Songs::set_unique( $v, true );
$ft_save( $v, array( 'title' => 'Typed', 'copyright_date' => '2025', 'story' => 'typed story' ) );
$ft_save( $r, array( 'alt_titles' => 'Third', 'copyright_date' => '2017' ) );
check( 'ticks, Unique: the title and other titles stay the original\'s, its copyright date is its own, and its story cannot be changed', $ft_get( $v, array( 'title', 'alt_titles', 'copyright_date', 'story' ) ), array( 'New Name', 'Third', '2025', 'root story' ) );
Songpress_Songs::set_unique( $w, true );
$ft_save( $r, array( 'musical_key' => 'G', 'story' => 'later story' ) );
check( 'ticks, Unique: the key and the story go on following until they are changed on it', array( $ft_get( $w, array( 'musical_key', 'story' ) ), $ft_get( $v, array( 'musical_key', 'story' ) ) ), array( array( 'G', 'later story' ), array( 'E', 'later story' ) ) );
$ft_save( $r, array( 'style' => 'typed' ) );
check( 'ticks, nowhere: style is not saved', $ft_get( $r, array( 'style' ) ), array( '' ) );

// ---- writers, publishers and words: one set for the original and its ordinary versions ----
list( $r, $v, $w ) = $ft_make();
$u = Songpress_Songs::create_version( $r, 1 );
Songpress_Songs::set_unique( $u, true );
check( 'shared: a Unique version starts from the shared set', array( $ft_get( $u, array( 'lyrics' ) ), $ft_who( $u ) ), array( array( 'root words' ), 'Ann:100 Ann Pub:-' ) );
$rev = array( (int) Songpress_Songs::get( $r )->revision, (int) Songpress_Songs::get( $w )->revision );
$words = array( 'lyrics', 'chords_lyrics', 'chordpro', 'copyright_date' );
Songpress_Songs::update( $v, array( 'lyrics' => 'from the version', 'chords_lyrics' => 'cl', 'chordpro' => '{title: V}', 'copyright_date' => '2024' ) );
check( 'shared: words and the copyright date changed on a version change on the original, every ordinary version, and a Unique one that has not changed them', array( $ft_get( $v, $words ), $ft_get( $r, $words ), $ft_get( $w, $words ), $ft_get( $u, $words ) ), array_fill( 0, 4, array( 'from the version', 'cl', '{title: V}', '2024' ) ) );
check( 'shared: a page still open on the original or another version is out of date after that', array( (int) Songpress_Songs::get( $r )->revision > $rev[0], (int) Songpress_Songs::get( $w )->revision > $rev[1] ), array( true, true ) );
check( 'shared: the words before are in the words history, once each', array_count_values( array_column( array_filter( Songpress_LyricVersions::of( $r ), function ( $x ) { return 'lyrics' === $x['field']; } ), 'body' ) ), array( 'from the version' => 1, 'root words' => 1 ) );
$two = array( array( 'role' => 'writer', 'name' => 'Ann', 'share' => '50', 'ipi' => '123' ), array( 'role' => 'writer', 'name' => 'Bo', 'share' => '50' ), array( 'role' => 'publisher', 'name' => 'Bo Pub' ) );
Songpress_Songs::replace_credits( $v, array_merge( $two, array( array( 'role' => 'performer', 'name' => 'V Singer' ) ) ) );
check( 'shared: writers, shares and publishers changed on a version change on the original, the other version and the Unique one', array( $ft_who( $v ), $ft_who( $r ), $ft_who( $w ), $ft_who( $u ) ), array_fill( 0, 4, 'Ann:50 Bo:50 Bo Pub:-' ) );
check( 'shared: performers stay each work\'s own', array( people( $v, 'performer' ), people( $r, 'performer' ), people( $w, 'performer' ) ), array( array( 'V Singer:-' ), array( 'Root Singer:10' ), array( 'Root Singer:10' ) ) );
$ipi = function ( $id ) { foreach ( Songpress_Songs::credits( $id ) as $c ) { if ( 'Ann' === $c->name ) { return (string) $c->ipi; } } };
check( 'shared: an IPI typed on a version goes along', array( $ipi( $r ), $ipi( $w ) ), array( '123', '123' ) );
$two[0]['ipi'] = '456';
Songpress_Songs::replace_credits( $w, array_merge( $two, array( array( 'role' => 'performer', 'name' => 'Root Singer', 'share' => '10' ) ) ) );
check( 'shared: also when only the IPI changed', array( $ipi( $r ), $ipi( $v ) ), array( '456', '456' ) );
Songpress_Songs::replace_credits( $v, array( array( 'role' => 'performer', 'name' => 'Only Performers Sent' ) ) );
check( 'shared: a save that sends no writers takes nobody off', array( $ft_who( $v ), $ft_who( $r ), people( $v, 'performer' ) ), array( 'Ann:50 Bo:50 Bo Pub:-', 'Ann:50 Bo:50 Bo Pub:-', array( 'Only Performers Sent:-' ) ) );
Songpress_Songs::replace_credits( $v, array( $two[0], $two[1] ), array( 'publisher' ) );
check( 'shared: unless it says the list was shown and is empty now', array( $ft_who( $v ), $ft_who( $r ), $ft_who( $w ) ), array_fill( 0, 3, 'Ann:50 Bo:50' ) );
Songpress_Songs::update( $w, array( 'lyrics' => '' ) );
check( 'shared: words cleared on a version are cleared for all of them', array( $ft_get( $v, array( 'lyrics' ) ), $ft_get( $r, array( 'lyrics' ) ) ), array( array( '' ), array( '' ) ) );
$ft_n = count( $ft_log( $w, 'synced' ) );
Songpress_Songs::update( $v, array( 'lyrics' => '', 'album' => 'V Album' ) );
check( 'shared: a save that changes none of them touches no other work', array( count( $ft_log( $w, 'synced' ) ), $ft_get( $r, array( 'album' ) ) ), array( $ft_n, array( '' ) ) );
// Unique: each item follows until it is changed there
Songpress_Songs::replace_credits( $u, array( $ft_ann, array( 'role' => 'writer', 'name' => 'Extra', 'share' => '5' ), array( 'role' => 'publisher', 'name' => 'Extra Pub' ) ) );
check( 'Unique: writers and publishers changed on it go nowhere', array( $ft_who( $u ), $ft_who( $r ), $ft_who( $v ) ), array( 'Ann:100 Extra:5 Extra Pub:-', 'Ann:50 Bo:50', 'Ann:50 Bo:50' ) );
Songpress_Songs::update( $v, array( 'lyrics' => 'second words' ) );
Songpress_Songs::replace_identifiers( $r, array( array( 'kind' => 'iswc', 'value' => 'T-2' ), array( 'kind' => 'ascap', 'value' => '22' ) ), 0 );
Songpress_Songs::replace_credits( $r, array( $two[0], array( 'role' => 'writer', 'name' => 'Cy', 'share' => '50' ), array( 'role' => 'performer', 'name' => 'Root Singer', 'share' => '10' ) ) );
Songpress_Songs::sync_shared( $r );
check( 'Unique: its writers stay from then on, while its words and numbers still follow', array( $ft_who( $u ), $ft_who( $v ), $ft_get( $u, array( 'lyrics' ) ), $ft_code( $u ) ), array( 'Ann:100 Extra:5 Extra Pub:-', 'Ann:50 Cy:50', array( 'second words' ), 'ascap:22 iswc:T-2' ) );
$ft_save( $u, array( 'lyrics' => 'unique words' ) );
Songpress_Songs::replace_identifiers( $u, array( array( 'kind' => 'iswc', 'value' => 'T-9' ), array( 'kind' => 'ascap', 'value' => '22' ), array( 'kind' => 'isrc', 'value' => 'USTIC2600001' ) ), 3 );
Songpress_Songs::replace_identifiers( $r, array( array( 'kind' => 'iswc', 'value' => 'T-3' ), array( 'kind' => 'ascap', 'value' => '33' ), array( 'kind' => 'bmi', 'value' => '44' ) ), 0 );
$ft_save( $r, array( 'lyrics' => 'shared again' ) );
check( 'Unique: one number changed on it is its own; the others go on following, a new one too', array( $ft_get( $u, array( 'lyrics' ) ), $ft_code( $u ), $ft_get( $v, array( 'lyrics' ) ), $ft_code( $v ), $ft_code( $r ) ), array( array( 'unique words' ), 'ascap:33 bmi:44 isrc:USTIC2600001 iswc:T-9', array( 'shared again' ), 'ascap:33 bmi:44 iswc:T-3', 'ascap:33 bmi:44 iswc:T-3' ) );
Songpress_Songs::set_unique( $u, false );
check( 'Unique off: back to the shared words and writers and the original\'s numbers, with its own ISRC', array( $ft_get( $u, array( 'lyrics' ) ), $ft_who( $u ), $ft_code( $u ) ), array( array( 'shared again' ), 'Ann:50 Cy:50 Extra Pub:-', 'ascap:33 bmi:44 isrc:USTIC2600001 iswc:T-3' ) );
$took = $ft_log( $u, 'took_original' );
check( 'Unique off: its own writers and numbers are in its history, its words in the words history', array( count( $took ), $took[0]['writer'] ?? null, $took[0]['iswc'] ?? null, in_array( 'unique words', array_column( Songpress_LyricVersions::of( $u ), 'body' ), true ) ), array( 1, 'Ann 100%, Extra 5%', 'T-9', true ) );
$h = array_values( array_filter( Songpress_History::for_song( $u ), function ( $x ) { return 'took_original' === $x->action; } ) );
check( 'Unique off: the history says it in words', Songpress_History::describe( $h[0] ), 'Takes the original work\'s from here on. Before that it had: Lyrics: kept in the lyric history; Writers: Ann 100%, Extra 5%; ISWC: T-9' );

// ---- publishing numbers: in the shared set ----
list( $r, $v, $w ) = $ft_make();
Songpress_Songs::replace_identifiers( $v, array( array( 'kind' => 'iswc', 'value' => 'T-typed' ), array( 'kind' => 'isrc', 'value' => 'USTIC2600002' ) ), 1 );
check( 'numbers: an ISWC typed on a version is on the original and the other version too; its ISRC is its own; one not sent stays', array( $ft_code( $v ), $ft_code( $r ), $ft_code( $w ) ), array( 'ascap:11 isrc:USTIC2600002 iswc:T-typed', 'ascap:11 iswc:T-typed', 'ascap:11 iswc:T-typed' ) );
Songpress_Songs::replace_identifiers( $w, array( array( 'kind' => 'iswc', 'value' => 'T-typed' ), array( 'kind' => 'ascap', 'value' => '' ) ), 2 );
check( 'numbers: one cleared on a version is cleared for all of them', array( $ft_code( $v ), $ft_code( $r ), $ft_code( $w ) ), array( 'isrc:USTIC2600002 iswc:T-typed', 'iswc:T-typed', 'iswc:T-typed' ) );
Songpress_Songs::replace_identifiers( $r, array( array( 'kind' => 'iswc', 'value' => 'T-2' ), array( 'kind' => 'mlc', 'value' => '33' ) ), 0 );
Songpress_Songs::sync_shared( $r );
check( 'numbers: a change on the original reaches the versions', array( $ft_code( $v ), $ft_code( $w ) ), array( 'isrc:USTIC2600002 iswc:T-2 mlc:33', 'iswc:T-2 mlc:33' ) );
Songpress_Corrections::add_code( $v, 'ccli', '7001' );
check( 'numbers: a CCLI number found for a version goes on the original, and so on all of them', array( $ft_code( $r ), $ft_code( $w ) ), array( 'ccli:7001 iswc:T-2 mlc:33', 'ccli:7001 iswc:T-2 mlc:33' ) );
Songpress_Corrections::add_title( $v, 'Found Title' );
check( 'numbers: so does another title', array( $ft_get( $r, array( 'alt_titles' ) ), $ft_get( $v, array( 'alt_titles' ) ) ), array( array( "Tock Song\nFound Title" ), array( "Tock Song\nFound Title" ) ) );

// ---- the serial number ----
check( 'serial: an original\'s can be typed, and its versions follow', array( Songpress_Songs::set_serial( $r, '0778' ), (string) Songpress_Songs::get( $v )->serial ), array( '0778', '0778-01' ) );
Songpress_Songs::replace_identifiers( $v, array( array( 'kind' => 'isrc', 'value' => 'USTIC2600005' ) ), 0 );
$ft_all = function ( $id ) use ( $ft_get, $ft_who, $ft_code ) { return array( $ft_get( $id, array( 'title', 'lyrics', 'chordpro', 'copyright_date' ) ), $ft_who( $id ), $ft_code( $id ) ); };
$ft_was = $ft_all( $v );
$ft_save( $v, array( 'tempo' => '120' ) );
$ft_save( $r, array( 'tempo' => '120' ) );
check( 'serial: a version\'s can be typed too; another place in the same work changes only the number', array( Songpress_Songs::set_serial( $v, '0778-07' ), $ft_all( $v ), is_wp_error( Songpress_Songs::set_serial( $v, '0778-02' ) ), is_wp_error( Songpress_Songs::set_serial( $v, '0778' ) ) ), array( '0778-07', $ft_was, true, true ) );
$ft_save( $r, array( 'tempo' => '130' ) );
check( 'serial: and a tempo that is the version\'s own stays its own', $ft_get( $v, array( 'tempo' ) ), array( '120' ) );
check( 'serial: a plain number makes it an original with its words, writers, publishers and numbers', array( Songpress_Songs::set_serial( $v, '0779' ), (int) Songpress_Songs::get( $v )->version_no, (string) Songpress_Songs::get( $v )->own_keys, $ft_all( $v ) ), array( '0779', 0, '', $ft_was ) );
$ft_save( $v, array( 'lyrics' => 'its words now' ) );
check( 'serial: from then on the two works have nothing to do with each other', array( $ft_get( $r, array( 'lyrics' ) ), $ft_get( $w, array( 'lyrics' ) ) ), array( array( $ft_was[0][1] ), array( $ft_was[0][1] ) ) );
Songpress_Songs::update( $v, array( 'title' => 'Second Song', 'alt_titles' => 'Second Name' ) );
Songpress_Songs::replace_credits( $v, array( array( 'role' => 'writer', 'name' => 'Dee', 'share' => '100' ) ) );
Songpress_Songs::sync_shared( $v );
check( 'serial: an ordinary version moved to another work takes that work\'s set', array( Songpress_Songs::set_serial( $w, '0779-01' ), $ft_get( $w, array( 'title', 'lyrics' ) ), people( $w, 'writer' ), $ft_get( $r, array( 'lyrics' ) ) ), array( '0779-01', array( 'Second Song', 'its words now' ), array( 'Dee:100' ), array( $ft_was[0][1] ) ) );
$u = Songpress_Songs::create_version( $r, 1 );
Songpress_Songs::set_unique( $u, true );
$ft_save( $u, array( 'lyrics' => 'unique words' ) );
check( 'serial: a Unique version moved there keeps its own words and writers, under that work\'s title', array( Songpress_Songs::set_serial( $u, '0779-02' ), $ft_get( $u, array( 'title', 'alt_titles', 'lyrics' ) ), people( $u, 'writer' ), $ft_get( $v, array( 'lyrics' ) ) ), array( '0779-02', array( 'Second Song', 'Second Name', 'unique words' ), array( 'Ann:100' ), array( 'its words now' ) ) );
$ft_save( $v, array( 'lyrics' => 'later words' ) );
check( 'serial: and goes on keeping them', array( $ft_get( $u, array( 'lyrics' ) ), $ft_get( $w, array( 'lyrics' ) ) ), array( array( 'unique words' ), array( 'later words' ) ) );

// ---- a copy of a version ----
list( $r, $v, $w ) = $ft_make();
Songpress_Songs::replace_identifiers( $r, array( array( 'kind' => 'iswc', 'value' => 'T-2' ) ), 0 );
Songpress_Songs::sync_shared( $r );
Songpress_Songs::set_unique( $v, true );
$ft_save( $v, array( 'lyrics' => 'own', 'copyright_date' => '1990', 'tempo' => '77' ) );
$d = Songpress_Songs::duplicate_version( $v, 1 );
check( 'a copy of a Unique version has the shared words and numbers, and the copied one\'s tempo, with nothing noted as replaced', array( $ft_get( $d, array( 'lyrics', 'copyright_date', 'tempo' ) ), $ft_code( $d ), $ft_log( $d, 'took_original' ) ), array( array( 'root words', '2021', '77' ), 'iswc:T-2', array() ) );

// ---- once: versions made before this follow the original from now on ----
$ft_old = function () use ( $ft_make, $wpdb ) { // versions as they were before: things of their own in what is now the original's
	list( $r, $v, $w ) = $ft_make();
	$wpdb->update( 'wp_songpress_songs', array( 'title' => 'Own Title', 'alt_titles' => 'Own Other', 'writing_date' => '', 'copyright_date' => '1980', 'stage' => '', 'work_type' => '', 'art_id' => 0, 'audio_id' => 0, 'musical_key' => 'E', 'tempo' => '', 'story' => '', 'style' => 'Old Style' ), array( 'id' => $v ) );
	$wpdb->query( "DELETE FROM wp_songpress_credits WHERE role = 'performer' AND song_id = {$v}" );
	$wpdb->query( "DELETE FROM wp_songpress_identifiers WHERE song_id = {$v}" );
	$wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $v, 'kind' => 'iswc', 'value' => 'T-own' ) );
	$wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $v, 'kind' => 'bmi', 'value' => 'B-own' ) );
	Songpress_Songs::forget_credits();
	return array( $r, $v, $w );
};
list( $r, $v, $w ) = $ft_old();
$own = Songpress_Songs::create( array( 'title' => 'No Original' ), 1 );
$wpdb->update( 'wp_songpress_songs', array( 'version_no' => 1 ), array( 'id' => $own ) );
unset( $GLOBALS['opts']['songpress_take_original'] );
$GLOBALS['opts']['songpress_put_back'] = array();
check( 'once: it waits for the pass before it', array( Songpress_TakeOriginal::batch(), isset( $GLOBALS['opts']['songpress_take_original'] ) ), array( false, false ) );
$GLOBALS['opts']['songpress_put_back'] = array( 'done' => 1 );
$tmp0 = $GLOBALS['sp_tmp'];
file_put_contents( $tmp0 . '-file', 'x' );
$GLOBALS['sp_tmp'] = $tmp0 . '-file/no';
$x = @Songpress_TakeOriginal::batch();
unlink( $tmp0 . '-file' );
$GLOBALS['sp_tmp'] = $tmp0;
check( 'once: no backup, no change', array( $x, Songpress_TakeOriginal::done(), $ft_get( $v, array( 'title', 'copyright_date' ) ) ), array( false, false, array( 'Own Title', '1980' ) ) );
while ( ! Songpress_TakeOriginal::batch( 1 ) ) {}
check( 'once: a version takes the original\'s title, other titles, dates and numbers; a number only the version has goes to all of them', array( $ft_get( $v, array( 'title', 'alt_titles', 'writing_date', 'copyright_date' ) ), $ft_code( $v ), $ft_code( $r ), $ft_code( $w ) ), array( array( 'Tick Song', 'Tock Song', '2020-01-01', '2021' ), 'ascap:11 bmi:B-own iswc:T-1', 'ascap:11 bmi:B-own iswc:T-1', 'ascap:11 bmi:B-own iswc:T-1' ) );
check( 'once: blanks that follow are filled, its own key stays; status, type, cover, audio, performers and style are left alone', array( $ft_get( $v, array( 'musical_key', 'tempo', 'story', 'stage', 'work_type', 'art_id', 'audio_id', 'style' ) ), people( $v, 'performer' ) ), array( array( 'E', '90', 'root story', '', '', '0', '0', 'Old Style' ), array() ) );
check( 'once: what was replaced is in the version\'s history, and its own title is its release title now', array( $ft_log( $v, 'took_original' ), $ft_get( $v, array( 'release_title' ) ) ), array( array( array( 'title' => 'Own Title', 'alt_titles' => 'Own Other', 'copyright_date' => '1980', 'iswc' => 'T-own' ) ), array( 'Own Title' ) ) );
check( 'once: a version with no original keeps its title, and one that already matched has nothing noted', array( $ft_get( $own, array( 'title' ) ), $ft_log( $w, 'took_original' ) ), array( array( 'No Original' ), array() ) );
check( 'once: Health says what was done, and where the backup is', false !== strpos( Songpress_TakeOriginal::report_line(), 'Versions that took something from their original work: 1.' ), true );
$ft_n = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_history' );
unset( $GLOBALS['opts']['songpress_take_original'] );
while ( ! Songpress_TakeOriginal::batch( 1 ) ) {}
check( 'once: run again, it changes nothing', (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_history' ), $ft_n );

// ---- who may change the shared set from a version: whoever may change the original ----
list( $r, $v, $w ) = $ft_make();
Songpress_Songs::replace_credits( $v, array( $ft_ann, array( 'role' => 'publisher', 'name' => 'Ann Pub' ), array( 'role' => 'performer', 'name' => 'Guest', 'user_id' => 44 ) ) );
check( 'shared: nobody but an editor of the original may change it from a version', array( Songpress_Songs::not_mine( Songpress_Songs::get( $v ), false ), Songpress_Songs::not_mine( Songpress_Songs::get( $v ), true ) ), array( array( 'title', 'alt_titles', 'writing_date', 'copyright_date', 'lyrics', 'chords_lyrics', 'chordpro', 'writer', 'publisher', 'codes' ), array( 'title', 'alt_titles', 'writing_date' ) ) );
