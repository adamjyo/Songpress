<?php
// Suno is a tool: it is taken off works once, and never listed again (0.72.369). Run by tests/versions.php.
$np = 'Songpress_NotPeople';
foreach ( array( 'Suno', ' suno ', 'SUNO AI', 'Suno.ai', 'suno.com', 'https://suno.com/', 'Suno, Inc.', 'Suno v4.5', 'Made with Suno', 'AI (Suno)', 'Suno-AI', 'Suno Studio' ) as $x ) {
	check( "suno: $x is the tool", array( $np::is( $x ), $np::clean( $x ) ), array( true, '' ) );
}
foreach ( array( '', 'Sunoo', 'Kim Suno', 'Suno Music', 'Suno Singer', 'The Suno', 'Suno & the Band', 'Jo Lane', 'Asuno Kei', 'Sunol' ) as $x ) {
	check( "suno: \"$x\" is somebody's own name and stays", array( $np::is( $x ), $np::clean( $x ) ), array( false, $x ) );
}
foreach ( array( 'Jo Lane & Suno' => 'Jo Lane', 'Suno feat. Jo Lane' => 'Jo Lane', 'Jo, Suno & Al' => 'Jo & Al', 'Jo Lane (Suno AI)' => 'Jo Lane', 'Jo Lane, Suno, Inc.' => 'Jo Lane', 'Suno / Suno AI' => '' ) as $x => $y ) {
	check( "suno: \"$x\" keeps who is beside it", $np::clean( $x ), $y );
}
check( 'suno: other names lose it, and are otherwise as typed', array( $np::aliases( "JL, Suno,  Joey" ), $np::aliases( "JL,  Joey" ) ), array( 'JL, Joey', 'JL,  Joey' ) );

$su_t     = array( 'families', 'songs', 'credits', 'history', 'identifiers', 'links', 'earnings', 'person_earnings', 'stats', 'audit', 'profiles', 'artists', 'sessions', 'session_people', 'journal' );
$su_keep  = array();
foreach ( $su_t as $x ) { $su_keep[ $x ] = $wpdb->get_results( "SELECT * FROM wp_songpress_{$x}" ); }
$su_opts  = $GLOBALS['opts'];
$su_clear = function () use ( $wpdb, $su_t ) {
	foreach ( $su_t as $x ) { $wpdb->query( "DELETE FROM wp_songpress_{$x}" ); }
	Songpress_Songs::forget_credits();
	Songpress_Profiles::reset_cache();
	unset( $GLOBALS['opts'][ Songpress_NoSuno::OPTION ], $GLOBALS['opts']['songpress_default_artist'] );
	delete_transient( Songpress_NoSuno::WAIT );
};
$su_dump = function () use ( $wpdb, $su_t ) { $o = array(); foreach ( $su_t as $x ) { $o[ $x ] = $wpdb->get_results( "SELECT * FROM wp_songpress_{$x} ORDER BY id" ); } return md5( serialize( $o ) ); };
$su_who  = function ( $id ) use ( $wpdb ) { $o = array(); foreach ( $wpdb->get_results( "SELECT * FROM wp_songpress_credits WHERE song_id = $id ORDER BY position, id" ) as $c ) { $o[] = $c->role . ' ' . $c->name . ( null === $c->share ? '' : ' ' . (float) $c->share ); } return $o; };
$su_make = function ( $no, array $credits, array $song = array(), $versions = 0 ) use ( $wpdb ) { // rows written straight in, as releases before this one left them
	$wpdb->insert( 'wp_songpress_families', array( 'family_no' => $no, 'created_at' => '2020-01-01' ) );
	$fam = (int) $wpdb->insert_id;
	$ids = array();
	for ( $v = 0; $v <= $versions; $v++ ) {
		$wpdb->insert( 'wp_songpress_songs', $song + array( 'family_id' => $fam, 'version_no' => $v, 'serial' => Songpress_Serial::format( $no, $v ), 'title' => 'Work ' . $no, 'status' => 'released', 'stage' => 'Released', 'share_token' => "su{$no}x{$v}" . str_repeat( 'a', 20 ), 'created_at' => '2020-01-01', 'updated_at' => '2020-01-01' ) );
		$ids[ $v ] = (int) $wpdb->insert_id;
		foreach ( $credits as $i => $c ) { put( 'credits', array( 'song_id' => $ids[ $v ], 'role' => $c[0], 'name' => $c[1], 'share' => $c[2] ?? null, 'position' => $i ) ); }
	}
	return $ids;
};
$su_hist = function ( $id ) { return array_map( array( 'Songpress_History', 'describe' ), Songpress_History::for_song( $id ) ); };
$su_ppl  = function () use ( $wpdb ) { $o = array(); foreach ( $wpdb->get_results( 'SELECT person, SUM(amount) AS t FROM wp_songpress_person_earnings GROUP BY person ORDER BY person' ) as $r ) { $o[ $r->person ] = round( (float) $r->t, 2 ); } return $o; };
$su_net  = function () { $o = array(); foreach ( Songpress_Money::band_detail() as $b ) { $o[ $b['name'] . '>' . $b['payee'] ] = round( array_sum( array_column( $b['rows'], 'net' ) ), 2 ); } ksort( $o ); return $o; };

$su_clear();
$dk = function ( $id, $amt, $src = 'distrokid' ) { put( 'earnings', array( 'song_id' => $id, 'quarter' => '2026-Q1', 'src' => $src, 'amount' => $amt ) ); foreach ( Songpress_Uploads::people_rows( $id, '2026-Q1', $src, $amt ) as $r ) { put( 'person_earnings', array( 'person' => $r[0], 'person_key' => $r[1], 'work_title' => $r[2], 'song_id' => $r[3], 'quarter' => $r[4], 'src' => $r[5], 'amount' => $r[6] ) ); } };
put( 'artists', array( 'name' => 'Suno', 'slug' => 'suno', 'settings' => '{}', 'created_at' => '2020-01-01' ) );
$a_suno = (int) $wpdb->insert_id;
put( 'artists', array( 'name' => 'The Amber Seals', 'slug' => 'seals', 'settings' => wp_json_encode( array( 'writer_name' => 'Suno', 'writer_share' => 50, 'publisher_name' => 'Pub Co', 'accent' => '#112233' ) ), 'created_at' => '2020-01-01' ) );
$a_seal = (int) $wpdb->insert_id;
$GLOBALS['opts']['songpress_default_artist'] = $a_suno;
$prof = function ( $kind, $name, $more = array() ) { put( 'profiles', $more + array( 'kind' => $kind, 'name' => $name, 'name_key' => Songpress_Profiles::key( $name ) ) ); };
$prof( 'band', 'The Amber Seals', array( 'payee' => 'Al Reed' ) );
$prof( 'band', 'The Robots', array( 'aliases' => 'Suno Studio, Robots', 'payee' => 'Cy Ray' ) );
$prof( 'band', 'Suno' );
$prof( 'person', 'Suno AI' );
$prof( 'person', 'Kim Suno' );
$prof( 'publisher', 'Suno' );

$free = $su_make( 801, array( array( 'writer', 'Jo Lane', 50 ), array( 'writer', 'Al Reed', 50 ), array( 'performer', 'Suno' ), array( 'producer', 'Suno AI' ), array( 'label', 'Suno, Inc.' ), array( 'publisher', 'Suno' ) ), array( 'artist' => 'Suno', 'artist_id' => $a_suno, 'audio_id' => 71, 'audio_url' => 'https://a.test/0801-Suno-90bpm.mp3' ), 1 );
$both = $su_make( 802, array( array( 'writer', 'Jo Lane & Suno' ), array( 'performer', 'Al Reed' ), array( 'performer', 'Al Reed (Suno)' ) ) );
$perf = $su_make( 803, array( array( 'writer', 'Jo Lane' ), array( 'performer', 'Al Reed' ), array( 'performer', 'Suno' ) ), array( 'artist' => 'The Amber Seals' ) );
$dk( $perf[0], 100 );
$writ = $su_make( 804, array( array( 'writer', 'Jo Lane' ), array( 'writer', 'Suno' ), array( 'performer', 'Suno' ) ), array(), 1 );
$dk( $writ[1], 40, 'ascap' );
$typed = $su_make( 805, array( array( 'writer', 'Jo Lane', 60 ), array( 'writer', 'Suno', 40 ), array( 'publisher', 'Suno', 50 ) ) );
$zero = $su_make( 806, array( array( 'writer', 'Jo Lane', 100 ), array( 'writer', 'Suno' ), array( 'performer', 'Suno', 0 ) ) );
$dk( $zero[0], 10 );
$dk( $zero[0], 10, 'mlc' );
$real = $su_make( 807, array( array( 'writer', 'Kim Suno' ), array( 'performer', 'Sunoo' ), array( 'publisher', 'Suno Music' ) ), array( 'artist' => 'Suno & the Band' ) );
$ali  = $su_make( 808, array( array( 'performer', 'Al Reed' ) ), array( 'artist' => 'Suno Studio' ) );
$dk( $ali[0], 20 );
$join = $su_make( 809, array(), array( 'artist' => 'The Amber Seals & Suno' ) ); // no such band, so its money goes to nobody; as The Amber Seals it would go to Al Reed
$dk( $join[0], 30 );
$pubs = $su_make( 810, array(), array( 'version_pubs' => wp_json_encode( array( array( 'name' => 'Suno' ), array( 'name' => 'North Pub', 'share' => '50', 'writers' => 'Jo Lane, Suno' ) ) ) ) );
$pubh = $su_make( 811, array(), array( 'version_pubs' => wp_json_encode( array( array( 'name' => 'Suno', 'share' => '50' ), array( 'name' => 'North Pub', 'share' => '50' ) ) ) ) );
$none = $su_make( 812, array(), array( 'artist' => 'Suno' ) ); // money, but nobody is paid for a band called Suno
$dk( $none[0], 5 );
put( 'sessions', array( 'session_date' => '2026-02-01', 'title' => 'Porch', 'created_at' => '2026-02-01', 'updated_at' => '2026-02-01' ) );
$ses = (int) $wpdb->insert_id;
put( 'session_people', array( 'session_id' => $ses, 'name' => 'Suno', 'person_key' => 'suno', 'share' => '' ) );
put( 'session_people', array( 'session_id' => $ses, 'name' => 'Jo Lane', 'person_key' => 'jolane', 'share' => '50' ) );
put( 'session_people', array( 'session_id' => $ses, 'name' => 'Suno AI', 'person_key' => 'sunoai', 'share' => '50' ) );
put( 'journal', array( 'log_date' => '2026-02-02', 'title' => 'Hook', 'authors' => 'Jo Lane, Suno', 'created_at' => '2026-02-02' ) );

$was   = $su_dump();
$money = array( $su_ppl(), $su_net() );
$tmpz  = $GLOBALS['sp_tmp'];
$dir   = Songpress_Backup::dir();
$GLOBALS['sp_tmp'] = '/dev/null/none';
$nob = @Songpress_NoSuno::run();
$GLOBALS['sp_tmp'] = $tmpz;
check( 'suno, once: no backup, no change, and Health says so', array( $nob, $su_dump() === $was, Songpress_NoSuno::done(), (bool) get_transient( Songpress_NoSuno::WAIT ), false !== strpos( Songpress_NoSuno::report_html(), 'Not done yet' ) ), array( false, true, false, true, true ) );
delete_transient( Songpress_NoSuno::WAIT );
$GLOBALS['sp_cron'] = array();
$ran = Songpress_NoSuno::run();
$st  = $GLOBALS['opts'][ Songpress_NoSuno::OPTION ];
$zip = (string) gzdecode( (string) file_get_contents( $dir . '/' . $st['backup'] ) );
check( 'suno, once: a backup was taken first, with it still in', array( $ran, false !== strpos( $zip, 'Suno, Inc.' ), false !== strpos( $zip, 'Al Reed (Suno)' ) ), array( true, true, true ) );
check( 'suno, once: off the original and its version in every role, nobody in its place', array( $su_who( $free[0] ), $su_who( $free[1] ) ), array( array( 'writer Jo Lane 50', 'writer Al Reed 50' ), array( 'writer Jo Lane 50', 'writer Al Reed 50' ) ) );
$s = Songpress_Songs::get( $free[1] );
check( 'suno, once: its artist is empty, the audio file keeps its name', array( $s->artist, (int) $s->audio_id, $s->audio_url ), array( '', 71, 'https://a.test/0801-Suno-90bpm.mp3' ) );
check( 'suno, once: its history says so', $su_hist( $free[0] ), array( 'Suno taken off, since it is an AI tool and not a person: Performer, Producer, Label, Publisher, Artist' ) );
check( 'suno, once: whoever was named beside it stays, once', array( $su_who( $both[0] ), $su_hist( $both[0] )[0] ), array( array( 'writer Jo Lane', 'performer Al Reed' ), 'Suno taken off, since it is an AI tool and not a person: Writer (now Jo Lane), Performer (now Al Reed)' ) );
check( 'suno, once: a performer paid from DistroKid is left', $su_who( $perf[0] ), array( 'writer Jo Lane', 'performer Al Reed', 'performer Suno' ) );
check( 'suno, once: a writer paid an equal part is left on the work and its versions, the unpaid performer is not', array( $su_who( $writ[0] ), $su_who( $writ[1] ) ), array( array( 'writer Jo Lane', 'writer Suno' ), array( 'writer Jo Lane', 'writer Suno' ) ) );
check( 'suno, once: a typed share is left', $su_who( $typed[0] ), array( 'writer Jo Lane 60', 'writer Suno 40', 'publisher Suno 50' ) );
check( 'suno, once: with no part of the money it comes off, whatever the work earned', $su_who( $zero[0] ), array( 'writer Jo Lane 100' ) );
check( 'suno, once: real names stay', array( $su_who( $real[0] ), Songpress_Songs::get( $real[0] )->artist ), array( array( 'writer Kim Suno', 'performer Sunoo', 'publisher Suno Music' ), 'Suno & the Band' ) );
check( 'suno, once: another name of a band becomes that band', Songpress_Songs::get( $ali[0] )->artist, 'The Robots' );
check( 'suno, once: an artist is left where money would start going to somebody', array( Songpress_Songs::get( $join[0] )->artist, Songpress_Songs::get( $none[0] )->artist ), array( 'The Amber Seals & Suno', '' ) );
$pv = Songpress_VersionInfo::publishers( Songpress_Songs::get( $pubs[0] ) );
check( 'suno, once: off a version\'s publishers, left where it has a share', array( array_column( $pv, 'name' ), $pv[0]['writers'], $pv[0]['share'], array_column( Songpress_VersionInfo::publishers( Songpress_Songs::get( $pubh[0] ) ), 'name' ) ), array( array( 'North Pub' ), 'Jo Lane', '50', array( 'Suno', 'North Pub' ) ) );
$after = $su_net();
unset( $money[1]['Suno>'] );
check( 'suno, once: nobody\'s money moved', array( $su_ppl(), $after ), $money );
$seal = json_decode( $wpdb->get_var( "SELECT settings FROM wp_songpress_artists WHERE id = $a_seal" ), true );
check( 'suno, once: no such artist; its works and the default go to the next one, whose new songs no longer start with it', array( $wpdb->get_col( 'SELECT name FROM wp_songpress_artists' ), (int) Songpress_Songs::get( $free[0] )->artist_id, (int) get_option( 'songpress_default_artist' ), $seal['writer_name'], $seal['writer_share'], $seal['publisher_name'], $seal['accent'] ), array( array( 'The Amber Seals' ), $a_seal, $a_seal, '', '', 'Pub Co', '#112233' ) );
check( 'suno, once: People keeps only what a work left alone still needs', array_map( function ( $p ) { return $p->kind . ' ' . $p->name . ( $p->aliases ? ' (' . $p->aliases . ')' : '' ); }, $wpdb->get_results( 'SELECT * FROM wp_songpress_profiles ORDER BY id' ) ), array( 'band The Amber Seals', 'band The Robots (Robots)', 'person Kim Suno', 'publisher Suno' ) );
check( 'suno, once: sessions and notes', array( $wpdb->get_col( 'SELECT name FROM wp_songpress_session_people ORDER BY id' ), $wpdb->get_var( 'SELECT authors FROM wp_songpress_journal' ) ), array( array( 'Jo Lane', 'Suno AI' ), 'Jo Lane' ) );
check( 'suno, once: the MP3s of changed works get their details again', count( $GLOBALS['sp_cron'][ Songpress_Tags::HOOK ] ), 2 );
$h = Songpress_NoSuno::report_html();
list( $h1, $h2 ) = explode( 'id="no-suno-left"', $h . 'id="no-suno-left"' );
check( 'suno, once: Health lists what changed, with the backup', array( substr_count( $h1, '/edit/' ), false !== strpos( $h1, $st['backup'] ), false !== strpos( $h1, 'Session: Porch' ), false !== strpos( $h1, 'Artist: Suno' ) ), array( 9, true, true, true ) );
check( 'suno, once: and what was left, each with its share', array( array_map( function ( $x ) use ( $h2 ) { return false !== strpos( $h2, $x ); }, array( '0803 Work 803', '0804-01 Work 804', '0805 Work 805', '0811 Work 811' ) ), false !== strpos( $h2, 'Writer 40%, Publisher 50%' ), false !== strpos( $h2, 'Money counted for Suno so far: $45.00' ), false === strpos( $h2, '0801' ), false !== strpos( $h2, 'Yes, take Suno off' ), false !== strpos( $h, 'id="no-suno-band"' ) ), array( array( true, true, true, true ), true, true, true, true, true ) );
$was = $su_dump();
check( 'suno, once: it never runs again', array( Songpress_NoSuno::run(), $su_dump() === $was ), array( true, true ) );

/* ---------- saving a work that was left, and adding it anew ---------- */
$form = function ( $id ) { return array_map( function ( $c ) { return array( 'role' => $c->role, 'name' => $c->name, 'share' => $c->share ); }, Songpress_Songs::credits( $id ) ); };
Songpress_Songs::replace_credits( $typed[0], $form( $typed[0] ) );
$w = $su_who( $typed[0] );
sort( $w );
check( 'suno: an ordinary save does not decide its share', $w, array( 'publisher Suno 50', 'writer Jo Lane 60', 'writer Suno 40' ) );
Songpress_Songs::replace_credits( $free[0], array_merge( $form( $free[0] ), array( array( 'role' => 'performer', 'name' => 'Suno' ), array( 'role' => 'performer', 'name' => 'Jo Lane & Suno AI' ), array( 'role' => 'publisher', 'name' => 'suno.com' ) ) ) );
Songpress_Songs::update( $free[0], array( 'artist' => 'Suno' ) );
check( 'suno: saving it anew does nothing, and keeps who is beside it', array( $su_who( $free[0] ), Songpress_Songs::get( $free[0] )->artist ), array( array( 'writer Jo Lane 50', 'writer Al Reed 50', 'performer Jo Lane' ), '' ) );
$nw = Songpress_Songs::create( array( 'title' => 'New one', 'artist' => 'Suno AI' ), 1 );
check( 'suno: nor on a new work', Songpress_Songs::get( $nw )->artist, '' );
$nv = Songpress_Songs::create_version( $perf[0], 1 );
check( 'suno: a new version of a work left alone starts without it', in_array( 'performer Suno', $su_who( $nv ), true ), false );
check( 'suno: no artist, band or person of that name', array( Songpress_Artists::save( 0, 'Suno', array() ), Songpress_Profiles::upsert( 'band', 'Suno', array() ), Songpress_Profiles::upsert( 'person', 'Suno AI', array() ), Songpress_Artists::save( 0, 'Suno Music', array() ) > 0 ), array( 0, 0, 0, true ) );
Songpress_Sessions::set_people( $ses, array( array( 'name' => 'Suno', 'ipi' => '', 'share' => '10' ), array( 'name' => 'Jo Lane', 'ipi' => '', 'share' => '50' ), array( 'name' => 'Suno AI', 'ipi' => '', 'share' => '50' ) ) );
check( 'suno: not added to a session; one listed there with a share stays until it is taken off', $wpdb->get_col( 'SELECT name FROM wp_songpress_session_people ORDER BY id' ), array( 'Jo Lane', 'Suno AI' ) );
check( 'suno: nobody joins a session under that name', Songpress_Sessions::check_new_guest( 'Suno', 'a@b.test', 'password1' )[2], $np::note() );
$tag = Songpress_Tags::build( array( 'TIT2' => 'Old', 'TPE1' => 'Suno', 'TCOM' => 'Jo Lane / Suno', 'USLT' => 'Words' ) ) . str_repeat( "\xFF\xFB\x90\x00", 400 );
$kept = Songpress_Tags::old_frames( $tag, array( 'TIT2' => 1 ) );
check( 'suno: an MP3 does not keep it from its old details', array( false !== strpos( $kept, 'TPE1' ), false !== strpos( $kept, 'Suno' ), false !== strpos( $kept, 'USLT' ) ), array( false, false, true ) );

/* ---------- the button on Health ---------- */
$GLOBALS['sp_tmp'] = '/dev/null/none';
$was = $su_dump();
$bad = @Songpress_NoSuno::off_all();
$GLOBALS['sp_tmp'] = $tmpz;
check( 'suno, button: no backup, no change', array( $bad[0], $su_dump() === $was ), array( false, true ) );
$ok = Songpress_NoSuno::off_all();
check( 'suno, button: off every work that was left', array( $ok[0], $su_who( $perf[0] ), $su_who( $writ[0] ), $su_who( $writ[1] ), $su_who( $typed[0] ), array_column( Songpress_VersionInfo::publishers( Songpress_Songs::get( $pubh[0] ) ), 'name' ) ), array( true, array( 'writer Jo Lane', 'performer Al Reed' ), array( 'writer Jo Lane' ), array( 'writer Jo Lane' ), array( 'writer Jo Lane 60' ), array( 'North Pub' ) ) );
check( 'suno, button: the writers left share its part, a performer\'s part stays with the band, and it is counted nowhere', array( $su_ppl(), $su_net()['The Amber Seals>Al Reed'] ), array( array( 'Al Reed' => 30.0, 'Jo Lane' => 50.0 ), 75.0 ) );
$h = Songpress_NoSuno::report_html();
check( 'suno, button: the list is empty, the artist to pick is still there', array( strpos( $h, 'no-suno-left' ), false !== strpos( $h, '0809 Work 809' ), Songpress_Songs::get( $join[0] )->artist ), array( false, true, 'The Amber Seals & Suno' ) );
Songpress_Songs::update( $join[0], array( 'artist' => 'The Amber Seals' ) );
check( 'suno, button: picking the artist clears it', strpos( Songpress_NoSuno::report_html(), 'no-suno-band' ), false );

/* ---------- nothing to do, and through the page load ---------- */
$su_clear();
$su_make( 821, array( array( 'writer', 'Kim Sunoo' ) ) );
$wpdb->query( "UPDATE wp_songpress_credits SET name = 'Jo Lane'" );
$bk = count( glob( $dir . '/*.gz' ) );
check( 'suno, once: nothing there, no backup, nothing on Health', array( Songpress_NoSuno::run(), count( glob( $dir . '/*.gz' ) ) - $bk, Songpress_NoSuno::report_html() ), array( true, 0, '' ) );
unset( $GLOBALS['opts'][ Songpress_NoSuno::OPTION ] );
$pl = $su_make( 822, array( array( 'performer', 'Suno' ) ) );
$GLOBALS['opts']['songpress_roots_made'] = array( 'tried' => time() );
Songpress_Install::maybe_upgrade();
$w1 = $su_who( $pl[0] );
$GLOBALS['opts']['songpress_roots_made'] = array( 'done' => 1 );
$GLOBALS['opts'][ Songpress_RootCodes::OPTION ] = array( 'done' => 1 );
Songpress_Install::maybe_upgrade();
check( 'suno, page load: waits for the originals, then runs', array( $w1, $su_who( $pl[0] ), Songpress_NoSuno::done() ), array( array( 'performer Suno' ), array(), true ) );

$su_clear();
foreach ( $su_keep as $x => $rows ) { foreach ( $rows as $r ) { $wpdb->insert( "wp_songpress_{$x}", (array) $r ); } }
$GLOBALS['opts'] = $su_opts;
