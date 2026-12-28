<?php
// Signed agreements whose song has different writers or shares now (0.72.364). Run by tests/versions.php, which has the stand-ins it needs.
if ( ! class_exists( 'Songpress_Screens', false ) || ! method_exists( 'Songpress_Screens', 'back' ) ) {
	echo "FAIL split check: the Songpress_Screens stand-in needs back()\n";
	$fail++;
	return;
}
foreach ( array( 'families', 'songs', 'credits', 'agreements', 'signers', 'audit', 'profiles' ) as $x ) {
	$wpdb->query( "DELETE FROM wp_songpress_{$x}" );
}
Songpress_Songs::forget_credits();
Songpress_Profiles::reset_cache();
$_GET = array();

$sc_song = function ( $no, $title, $credits ) use ( $wpdb ) {
	$wpdb->insert( 'wp_songpress_families', array( 'family_no' => $no, 'created_at' => '2020-01-01' ) );
	$wpdb->insert( 'wp_songpress_songs', array( 'family_id' => (int) $wpdb->insert_id, 'version_no' => 0, 'serial' => Songpress_Serial::format( $no, 0 ), 'title' => $title, 'revision' => 0, 'share_token' => "sc$no" ) );
	$id = (int) $wpdb->insert_id;
	$GLOBALS['sc_credits']( $id, $credits );
	return $id;
};
$GLOBALS['sc_credits'] = function ( $id, $credits ) use ( $wpdb ) { // role, name, share, ipi
	$wpdb->query( 'DELETE FROM wp_songpress_credits WHERE song_id = ' . (int) $id );
	foreach ( $credits as $i => $c ) {
		$wpdb->insert( 'wp_songpress_credits', array( 'song_id' => $id, 'role' => $c[0], 'name' => $c[1], 'share' => $c[2] ?? null, 'ipi' => $c[3] ?? '', 'position' => $i ) );
	}
	Songpress_Songs::forget_credits();
	Songpress_SplitCheck::forget();
};
$sc_set  = $GLOBALS['sc_credits'];
$sc_sign = function ( $ag, $how_many = 99 ) {
	foreach ( array_slice( Songpress_Agreements::signers( $ag ), 0, $how_many ) as $s ) { Songpress_Agreements::sign( $s->token, $s->name, true, '1.1.1.1' ); }
	Songpress_SplitCheck::forget();
};
$sc_of   = function ( $ag ) { $r = Songpress_SplitCheck::of( $ag ); return $r ? array( $r->state, $r->reasons ) : null; };
$sc_dump = function () use ( $wpdb ) { return md5( serialize( array( $wpdb->get_results( 'SELECT * FROM wp_songpress_agreements ORDER BY id' ), $wpdb->get_results( 'SELECT * FROM wp_songpress_signers ORDER BY id' ), $wpdb->get_results( 'SELECT * FROM wp_songpress_credits ORDER BY id' ) ) ) ); };
$sc_two  = array( array( 'writer', 'Ann Lee', '50' ), array( 'writer', 'Bo Diaz', '50' ), array( 'publisher', 'Red Pub', '100' ), array( 'performer', 'The Band' ) );

// nothing changed, or only how it is typed
$s1 = $sc_song( 1, 'Harbor', $sc_two );
$a1 = Songpress_Agreements::create( $s1, 'split' );
$sc_sign( $a1 );
check( 'splits: a signed agreement that still matches is not marked', array( $sc_of( $a1 ), Songpress_SplitCheck::count() ), array( array( 'same', array() ), 0 ) );
$sc_set( $s1, array( array( 'writer', ' bo  DIAZ', '50.0000' ), array( 'writer', 'Ann-Lee', '50.00' ), array( 'performer', 'Someone Else' ) ) );
check( 'splits: order, spaces, capitals, 50 and 50.00, performers and publishers are no change on a split confirmation', $sc_of( $a1 ), array( 'same', array() ) );
$s2 = $sc_song( 2, 'Thirds', array( array( 'writer', 'A One', '33.3333' ), array( 'writer', 'B Two', '33.3333' ), array( 'writer', 'C Three', '33.3334' ) ) );
$a2 = Songpress_Agreements::create( $s2, 'split' );
$sc_sign( $a2 );
$sc_set( $s2, array( array( 'writer', 'A One', '33.33' ), array( 'writer', 'B Two', '33.3' ), array( 'writer', 'C Three', '33.34' ) ) );
check( 'splits: the same share rounded is no change', $sc_of( $a2 ), array( 'same', array() ) );
$sc_set( $s2, array( array( 'writer', 'A One', '33' ), array( 'writer', 'B Two', '33.33' ), array( 'writer', 'C Three', '34' ) ) );
check( 'splits: a real move of a fraction is one', $sc_of( $a2 ), array( 'out', array( "A One's share went from 33.33% to 33%.", "C Three's share went from 33.33% to 34%." ) ) );

// real changes, in plain words
$sc_set( $s1, array( array( 'writer', 'Ann Lee', '25' ), array( 'writer', 'Bo Diaz', '50' ), array( 'writer', 'Cy Ross', '25' ) ) );
check( 'splits: a writer added and a share moved', $sc_of( $a1 ), array( 'out', array( "Ann Lee's share went from 50% to 25%.", 'Cy Ross was added as a writer, with 25%.' ) ) );
check( 'splits: it counts once', Songpress_SplitCheck::count(), 2 );
$sc_set( $s1, array( array( 'writer', 'Ann Lee', '100' ) ) );
check( 'splits: a writer taken off', $sc_of( $a1 ), array( 'out', array( "Ann Lee's share went from 50% to 100%.", 'Bo Diaz is no longer a writer. They had 50% when it was signed.' ) ) );
$sc_set( $s1, array( array( 'writer', 'Ann Lee', '50' ), array( 'writer', 'Bo Diaz', null ), array( 'writer', 'Cy Ross', null ) ) );
check( 'splits: a share emptied, and a writer added with none', $sc_of( $a1 ), array( 'out', array( 'Bo Diaz had 50% when it was signed and has no share now.', 'Cy Ross was added as a writer, with no share.' ) ) );
$sc_set( $s1, array( array( 'performer', 'The Band' ) ) );
check( 'splits: no writers left', $sc_of( $a1 ), array( 'out', array( 'The song has no writers now.' ) ) );
$sc_set( $s1, $sc_two );
check( 'splits: put back as signed, the mark goes by itself', $sc_of( $a1 ), array( 'same', array() ) );
$s3 = $sc_song( 3, 'Blank', array( array( 'writer', 'Ann Lee', null ), array( 'writer', 'Bo Diaz', null ) ) );
$a3 = Songpress_Agreements::create( $s3, 'split' );
$sc_sign( $a3 );
check( 'splits: no shares then and none now is no change', $sc_of( $a3 ), array( 'same', array() ) );
$sc_set( $s3, $sc_two );
check( 'splits: shares filled in after signing', $sc_of( $a3 ), array( 'out', array( 'Ann Lee had no share when it was signed and has 50% now.', 'Bo Diaz had no share when it was signed and has 50% now.' ) ) );
$s4 = $sc_song( 4, 'Twice', array( array( 'writer', 'Ann Lee', '25' ), array( 'writer', 'Ann Lee', '25' ), array( 'writer', 'Bo Diaz', '50' ) ) );
$a4 = Songpress_Agreements::create( $s4, 'split' );
$sc_sign( $a4 );
$sc_set( $s4, array( array( 'writer', 'Ann Lee', '50' ), array( 'writer', 'Bo Diaz', '50' ) ) );
check( 'splits: one person listed twice is added together', $sc_of( $a4 ), array( 'same', array() ) );

// the same person under another name
$s5 = $sc_song( 5, 'Names', array( array( 'writer', 'Eddie Reyes', '50' ), array( 'writer', 'Bo Diaz', '25', '00123456789' ), array( 'writer', 'Дмитрий', '25' ) ) );
$a5 = Songpress_Agreements::create( $s5, 'split' );
$sc_sign( $a5 );
$sc_set( $s5, array( array( 'writer', 'Edward Reyes', '50' ), array( 'writer', 'Robert Diaz', '25', '123456789' ), array( 'writer', 'Дмитрий', '25' ) ) );
check( 'splits: the same IPI is the same person; an unknown new name is not', $sc_of( $a5 ), array( 'out', array( 'Eddie Reyes is no longer a writer. They had 50% when it was signed.', 'Edward Reyes was added as a writer, with 50%.' ) ) );
Songpress_Audit::log( 'people', 'A name changed on credits', 'Eddie Reyes to Ed Reyes', array( 'credits' => 1 ) );
Songpress_Audit::log( 'people', 'A name changed on credits', 'Ed Reyes to Edward Reyes', array( 'credits' => 1 ) );
Songpress_SplitCheck::forget();
check( 'splits: a person renamed in People, twice, is still that person', $sc_of( $a5 ), array( 'same', array() ) );
$wpdb->query( 'DELETE FROM wp_songpress_audit' );
Songpress_Profiles::upsert( 'person', 'Edward Reyes', array( 'aliases' => 'Eddie Reyes' ) );
Songpress_Profiles::reset_cache();
Songpress_SplitCheck::forget();
check( 'splits: another name kept on the person in People counts as them', $sc_of( $a5 ), array( 'same', array() ) );

// partly signed, unsigned, replaced
$s6 = $sc_song( 6, 'Partly', $sc_two );
$a6 = Songpress_Agreements::create( $s6, 'split' );
$u6 = Songpress_Agreements::create( $s6, 'split' );
$sc_sign( $a6, 1 );
$sc_set( $s6, array( array( 'writer', 'Ann Lee', '60' ), array( 'writer', 'Bo Diaz', '40' ) ) );
$n0 = Songpress_SplitCheck::count();
check( 'splits: one signature is enough to be out of date; none is only noted', array( $sc_of( $a6 )[0], $sc_of( $u6 )[0], count( $sc_of( $u6 )[1] ) ), array( 'out', 'unsigned', 2 ) );
$b6 = Songpress_Agreements::create( $s6, 'split' );
Songpress_SplitCheck::forget();
check( 'splits: a new one not signed yet leaves the old one marked, and is pointed to', array( Songpress_SplitCheck::of( $a6 )->state, Songpress_SplitCheck::of( $a6 )->newer, Songpress_SplitCheck::count() ), array( 'out', $b6, $n0 ) );
$sc_sign( $b6, 1 );
check( 'splits: half signed is not enough to replace it', $sc_of( $a6 )[0], 'out' );
$sc_sign( $b6 );
check( 'splits: once the new one is signed by everyone, the old one is replaced', array( $sc_of( $a6 )[0], $sc_of( $u6 )[0], $sc_of( $b6 ), Songpress_SplitCheck::count(), Songpress_SplitCheck::of( $a6 )->newer ), array( 'replaced', 'replaced', array( 'same', array() ), $n0 - 1, $b6 ) );
$p6 = Songpress_Agreements::create( $s6, 'publishing' );
$sc_sign( $p6 );
$sc_set( $s6, $sc_two );
check( 'splits: when the new one goes out of date too, only it is marked; the other kind stands alone', array( $sc_of( $a6 )[0], $sc_of( $b6 )[0], $sc_of( $p6 )[0] ), array( 'replaced', 'out', 'out' ) );

// publishing agreements
$s7 = $sc_song( 7, 'Pubs', $sc_two );
$p7 = Songpress_Agreements::create( $s7, 'publishing' );
$c7 = Songpress_Agreements::create( $s7, 'split' );
$sc_sign( $p7 );
$sc_sign( $c7 );
$sc_set( $s7, array( array( 'writer', 'Ann Lee', '50' ), array( 'writer', 'Bo Diaz', '50' ), array( 'publisher', 'RED  pub', '60' ), array( 'publisher', 'Blue Music', '40' ) ) );
check( 'splits: publishers count on a publishing agreement only', array( $sc_of( $p7 ), $sc_of( $c7 )[0] ), array( array( 'out', array( 'The publisher share of Red Pub went from 100% to 60%.', 'Blue Music was added as a publisher, with 40%.' ) ), 'same' ) );
$sc_set( $s7, array( array( 'writer', 'Ann Lee', '50' ), array( 'writer', 'Bo Diaz', '50' ) ) );
check( 'splits: the publisher taken off', $sc_of( $p7 ), array( 'out', array( 'Red Pub is no longer a publisher.' ) ) );
$s8 = $sc_song( 8, 'No Pub', array( array( 'writer', 'Ann Lee', '100' ) ) );
$p8 = Songpress_Agreements::create( $s8, 'publishing' );
$sc_sign( $p8 );
check( 'splits: no publisher then or now is no change', $sc_of( $p8 ), array( 'same', array() ) );
$sc_set( $s8, array( array( 'writer', 'Ann Lee', '100' ), array( 'publisher', 'Test Site', '100' ) ) );
check( 'splits: your own company, named on the paper all along, is no change', $sc_of( $p8 ), array( 'same', array() ) );
$sc_set( $s8, array( array( 'writer', 'Ann Lee', '100' ), array( 'publisher', 'Blue Music', null ) ) );
check( 'splits: a publisher added', $sc_of( $p8 ), array( 'out', array( 'Blue Music was added as a publisher, with no share.' ) ) );

// agreements brought over from the old software: every signer is a writer, shares are free text
$sc_old = function ( $no, $song, $kind, $body, $signers ) use ( $wpdb ) {
	$wpdb->insert( 'wp_songpress_agreements', array( 'song_id' => $song, 'serial' => sprintf( '%04d', $no ), 'kind' => $kind, 'title' => 'Old', 'body' => $body, 'print_token' => "old$no", 'source_key' => "old:$no", 'created_at' => '2020-01-01 00:00:00' ) );
	$ag = (int) $wpdb->insert_id;
	foreach ( $signers as $i => $s ) { $wpdb->insert( 'wp_songpress_signers', array( 'agreement_id' => $ag, 'name' => $s[0], 'role' => 'writer', 'share' => $s[1], 'token' => "old$no-$i", 'signed_as' => $s[0], 'signed_at' => '2020-02-01 00:00:00' ) ); }
	Songpress_SplitCheck::forget();
	return $ag;
};
$s9 = $sc_song( 9, 'Old', $sc_two );
$o9 = $sc_old( 9, $s9, 'split', 'Words with no list of writers in them.', array( array( 'Ann Lee', '50 %' ), array( 'Bo Diaz', '1/2' ) ) );
check( 'splits: an old one is read from its signers, 50 % and 1/2 included', $sc_of( $o9 ), array( 'same', array() ) );
$sc_set( $s9, array( array( 'writer', 'Ann Lee', '40' ), array( 'writer', 'Bo Diaz', '60' ) ) );
check( 'splits: and marked when it differs', $sc_of( $o9 ), array( 'out', array( "Ann Lee's share went from 50% to 40%.", "Bo Diaz's share went from 50% to 60%." ) ) );
$s10 = $sc_song( 10, 'Old 2', $sc_two );
$o10 = $sc_old( 10, $s10, 'split', '', array( array( 'Ann Lee', '' ), array( 'Bo Diaz', 'as agreed' ) ) );
check( 'splits: an old one with no readable shares is compared by names only', $sc_of( $o10 ), array( 'same', array() ) );
$sc_set( $s10, array( array( 'writer', 'Ann Lee', '50' ), array( 'writer', 'Cy Ross', '50' ) ) );
check( 'splits: and a different name is still seen', $sc_of( $o10 ), array( 'out', array( 'Bo Diaz is no longer a writer.', 'Cy Ross was added as a writer, with 50%.' ) ) );
$s11 = $sc_song( 11, 'Old 3', $sc_two );
$o11 = $sc_old( 11, $s11, 'publishing', "PUBLISHING AGREEMENT\nPublisher of record: Red Pub (IPI 5)\nCompany: Test Site", array( array( 'Ann Lee', '50' ), array( 'Bo Diaz', '50' ), array( 'Red Pub', '100' ) ) );
check( 'splits: the publisher among the signers of an old one is not a writer', $sc_of( $o11 ), array( 'same', array() ) );
$sc_set( $s11, array( array( 'writer', 'Ann Lee', '50' ), array( 'writer', 'Bo Diaz', '50' ), array( 'publisher', 'Blue Music', '100' ) ) );
check( 'splits: another publisher on an old one', $sc_of( $o11 ), array( 'out', array( 'Red Pub is no longer a publisher.', 'Blue Music was added as a publisher, with 100%.' ) ) );
$o12 = $sc_old( 12, 0, 'split', '', array( array( 'Ann Lee', '50' ) ) );
$o13 = $sc_old( 13, 999999, 'split', '', array( array( 'Ann Lee', '50' ) ) );
check( 'splits: no song to compare with means it cannot be checked, and is not marked', array( $sc_of( $o12 ), $sc_of( $o13 ) ), array( array( 'unknown', array() ), array( 'unknown', array() ) ) );
check( 'splits: an agreement that is not there has no answer', $sc_of( 999999 ), null );

// the screens
$html   = Songpress_Agreements::render();
$top    = substr( $html, 0, (int) strpos( $html, 'All agreements' ) );
check( 'splits screen: the ones out of date are listed first, with what changed', array( substr_count( $top, 'class="spag-out-row"' ), false !== strpos( $top, 'Out of date (' . Songpress_SplitCheck::count() . ')' ), false !== strpos( $top, esc_html( "Ann Lee's share went from 50% to 40%." ) ) ), array( Songpress_SplitCheck::count(), true, true ) );
check( 'splits screen: a replaced or unsigned one is not in that list', false !== strpos( $top, 'ag=' . $a6 . '"' ), false );
check( 'splits screen: each row in the full list carries its mark', array( substr_count( $html, 'spag-mark out' ), false !== strpos( $html, 'Replaced' ), false !== strpos( $html, 'Can&#039;t be checked' ) || false !== strpos( $html, "Can't be checked" ) ), array( Songpress_SplitCheck::count(), true, true ) );
$_GET = array( 'ag' => $a6 );
$one  = Songpress_Agreements::render();
check( 'splits screen: a replaced one points to the new one', array( false !== strpos( $one, 'ag=' . $b6 ), false !== strpos( $one, 'spe-note bad' ) ), array( true, false ) );
$_GET = array( 'ag' => $b6 );
$one  = Songpress_Agreements::render();
check( 'splits screen: an out of date one says why and offers a new one', array( false !== strpos( $one, esc_html( "Ann Lee's share went from 60% to 50%." ) ), false !== strpos( $one, 'songpress_agreement_create' ), false !== strpos( $one, 'name="serial" value="0006"' ), false !== strpos( $one, 'not signed yet' ) ), array( true, true, true, false ) );
$h7 = Songpress_Agreements::create( $s7, 'split' );
$sc_sign( $h7, 1 );
$sc_set( $s7, array( array( 'writer', 'Ann Lee', '70' ), array( 'writer', 'Bo Diaz', '30' ) ) );
$_GET = array( 'ag' => $h7 );
$one  = Songpress_Agreements::render();
check( 'splits screen: a half signed one also says to hold the other links', false !== strpos( $one, 'has not signed yet' ), true );
$_GET = array( 'ag' => $a1 );
check( 'splits screen: one that matches has no notice', false !== strpos( Songpress_Agreements::render(), 'spag-note' ), false );
$_GET = array( 'song' => $s1 );
check( 'splits screen: one song\'s agreements do not list other songs\' changes', false !== strpos( Songpress_Agreements::render(), 'spag-out-row' ), false );
$_GET = array();
$sc_set( $s7, array( array( 'writer', 'Ann Lee', '50' ), array( 'writer', 'Bo Diaz', '50' ) ) );
$was = $sc_dump();
Songpress_Agreements::render();
Songpress_SplitCheck::count();
check( 'splits: looking changes nothing', $sc_dump(), $was );
$pr = new ReflectionMethod( 'Songpress_Agreements', 'render_print' );
$pr->setAccessible( true );
check( 'splits: the printed page still shows what was signed, with no mark', array( false !== strpos( $pr->invoke( null, Songpress_Agreements::get( $o9 ) ), 'Out of date' ), false !== strpos( $pr->invoke( null, Songpress_Agreements::get( $a1 ) ), 'Ann Lee — writer share 50%' ) ), array( false, true ) );
