<?php
// The publishing guide: what each song needs next, a society for each writer, the places to join and the words on copyright. Run by tests/versions.php, which has the stand-ins it needs.
$wpdb = new FakeWpdb();
foreach ( array( 'selected', 'checked' ) as $gx ) { if ( ! function_exists( $gx ) ) { eval( "function $gx( \$a, \$b, \$e = true ) { return (string) \$a === (string) \$b ? ' $gx' : ''; }" ); } } // phpcs:ignore
if ( ! function_exists( 'date_i18n' ) ) { function date_i18n( $f, $t ) { return gmdate( $f, $t ); } }
if ( ! function_exists( 'wp_get_current_user' ) ) { function wp_get_current_user() { return (object) array( 'ID' => 7, 'display_name' => $GLOBALS['g_user'] ?? 'Ann Lee' ); } }
Songpress_Songs::forget_credits();
Songpress_Profiles::reset_cache();
Songpress_SplitCheck::forget();
unset( $GLOBALS['opts'][ Songpress_Guide::OPT ] );
Songpress_Guide::forget();
$_GET = array();

$g_no   = 0;
$g_song = function ( $title, $credits, $vers = array(), $d = array() ) use ( $wpdb, &$g_no ) { // an original, its writers, and its versions as array( isrc, fields )
	$g_no++;
	$wpdb->insert( 'wp_songpress_families', array( 'family_no' => $g_no, 'created_at' => '2020-01-01' ) );
	$fam = (int) $wpdb->insert_id;
	$wpdb->insert( 'wp_songpress_songs', $d + array( 'family_id' => $fam, 'version_no' => 0, 'serial' => Songpress_Serial::format( $g_no, 0 ), 'title' => $title, 'share_token' => "g$fam" ) );
	$root = (int) $wpdb->insert_id;
	foreach ( $credits as $i => $c ) {
		$wpdb->insert( 'wp_songpress_credits', array( 'song_id' => $root, 'role' => $c[2] ?? 'writer', 'name' => $c[0], 'share' => $c[1], 'ipi' => '', 'position' => $i ) );
	}
	foreach ( $vers as $n => $v ) {
		$wpdb->insert( 'wp_songpress_songs', $v[1] + array( 'family_id' => $fam, 'version_no' => $n + 1, 'serial' => Songpress_Serial::format( $g_no, $n + 1 ), 'title' => $title, 'share_token' => "g$fam-$n" ) );
		$id = (int) $wpdb->insert_id;
		if ( '' !== $v[0] ) { $wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $id, 'kind' => 'isrc', 'value' => $v[0] ) ); }
	}
	return (object) array( 'id' => $root, 'fam' => $fam );
};
$g_code  = function ( $s, $kind, $v = '12345' ) use ( $wpdb ) { $wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $s->id, 'kind' => $kind, 'value' => $v ) ); };
$g_steps = function ( $s ) { $w = Songpress_Guide::songs( array( $s->fam ) )[0]; return Songpress_Guide::steps( $w, Songpress_Guide::around( $w ) ); };
$g_next  = function ( $s ) use ( $g_steps ) { return Songpress_Guide::next( $g_steps( $s ) ); };
$g_st    = function ( $s, $k ) use ( $g_steps ) { $o = $g_steps( $s ); return $o[ $k ][0] ?? null; };
$g_dump  = function () use ( $wpdb ) { $o = array(); foreach ( array( 'songs', 'credits', 'identifiers', 'registrations', 'profiles', 'agreements' ) as $t ) { $o[] = $wpdb->get_results( "SELECT * FROM wp_songpress_$t ORDER BY id" ); } return md5( serialize( array( $o, $GLOBALS['opts'] ) ) ); };
$out     = array( 'release_date' => '2025-05-05', 'stage' => 'Released' );
$g_do    = function ( $what, $post ) { $_POST = $post; try { call_user_func( array( 'Songpress_Guide', 'handle_' . $what ) ); } catch ( SP_Went $e ) { $_POST = array(); return $e->getMessage(); } return ''; };

/* the society behind what somebody typed */
$k = array( 'Songpress_GuideApply', 'key_of' );
check( 'guide: a society is known by its own words', array_map( $k, array( 'ASCAP', ' ascap ', 'ASCAP (writer)', 'PRS for Music', 'APRA', 'APRA AMCOS', 'BMI', '', 'None', 'KODA', 'Imprso' ) ), array( 'ascap', 'ascap', 'ascap', 'prs', 'apra', 'apra', 'bmi', '', '', 'other', 'other' ) );
check( 'guide: every place has its walk-through, and every one that can be joined has steps and an https address', array_filter( array_merge( array_keys( Songpress_GuideApply::SOCIETIES ), array( 'abroad', 'publisher', 'mlc', 'soundex' ) ), function ( $x ) { $t = Songpress_GuideApply::get( $x ); return ! $t || ( ! in_array( $x, array( 'sesac', 'gmr' ), true ) && ( ! $t['steps'] || ! $t['links'] || array_filter( $t['links'], function ( $u ) { return 0 !== strpos( $u, 'https://' ); } ) ) ); } ), array() );
check( 'guide: no walk-through for a word that is not a place', Songpress_GuideApply::get( 'nope' ), null );

/* the steps, one after the other */
$a = $g_song( 'Harbor', array(), array( array( '', $out ) ) );
check( 'guide: a released song with nothing on it starts at its writers', array( $g_next( $a ), $g_st( $a, 'shares' ) ), array( 'writers', 'later' ) );
$b = $g_song( 'Harbor Two', array( array( 'Ann Lee', null ), array( 'Bo Diaz', null ) ), array( array( '', $out ) ) );
check( 'guide: then the shares', array( $g_next( $b ), $g_steps( $b )['shares'][1] ), array( 'shares', 'Give each writer a share' ) );
$c = $g_song( 'Harbor Three', array( array( 'Ann Lee', 50 ), array( 'Bo Diaz', 40 ) ), array( array( '', $out ) ) );
check( 'guide: shares that are short say how far they are', array( $g_next( $c ), $g_steps( $c )['shares'][1] ), array( 'shares', 'Make the shares add up to 100% (now 90%)' ) );
$t = $g_song( 'Thirds', array( array( 'Ann Lee', 33.33 ), array( 'Bo Diaz', 33.33 ), array( 'Cy Fox', 33.33 ) ), array( array( '', $out ) ) );
check( 'guide: three thirds are the whole', $g_st( $t, 'shares' ), 'done' );
$s = $g_song( 'Rest', array( array( 'Ann Lee', 50 ), array( 'Bo Diaz', 50 ), array( 'Red Pub', 100, 'publisher' ) ), array( array( '', $out ) ) );
check( 'guide: then a society, when no writer has one', $g_next( $s ), 'society' );
check( 'guide: a split sheet is not asked for once a song is out', $g_st( $s, 'split' ), 'opt' );
Songpress_Guide::set_society( 'Bo Diaz', 'BMI' );
check( 'guide: with a co-writer at BMI the song goes there, and the other is only good to have', array( $g_next( $s ), $g_steps( $s )['pro'][1], $g_st( $s, 'society' ) ), array( 'pro', 'Register it with BMI', 'opt' ) );
Songpress_Guide::save( array( 'me' => 'Ann Lee' ) );
check( 'guide: once Ann is the one using it, her own society comes first', array( $g_next( $s ), $g_steps( $s )['society'][1] ), array( 'society', 'Choose your own society' ) );
Songpress_Guide::set_society( 'Ann Lee', 'ASCAP' );
check( 'guide: and her songs then go to hers, not to the co-writer\'s', $g_steps( $s )['pro'][1], 'Register it with ASCAP' );
check( 'guide: naming her society made her profile and changed nobody else', array( Songpress_Profiles::find( 'Ann Lee' )->pro, Songpress_Profiles::find( 'Bo Diaz' )->pro ), array( 'ASCAP', 'BMI' ) );
Songpress_Registrations::set_progress( $s->fam, 'ascap', true );
check( 'guide: sent to ASCAP, the next one is the ISRC, since it is released', array( $g_st( $s, 'pro' ), $g_st( $s, 'release' ), $g_next( $s ) ), array( 'wait', 'done', 'isrc' ) );
$g_code( $s, 'ascap' );
check( 'guide: with its number it is registered', $g_st( $s, 'pro' ), 'done' );
$v = (int) $wpdb->get_var( "SELECT id FROM wp_songpress_songs WHERE family_id = {$s->fam} AND version_no = 1" );
$wpdb->insert( 'wp_songpress_identifiers', array( 'song_id' => $v, 'kind' => 'isrc', 'value' => 'QZ-GDE-26-00001' ) );
check( 'guide: then The MLC', $g_next( $s ), 'mlc' );
$g_code( $s, 'mlc' );
check( 'guide: then SoundExchange', $g_next( $s ), 'soundex' );
Songpress_SoundExchange::set( 'QZGDE2600001', 'progress' );
check( 'guide: a filing there that waits', $g_next( $s ), 'wait' );
Songpress_SoundExchange::set( 'QZGDE2600001', 'filed' );
check( 'guide: and at the end nothing is left, with no word of copyright', array( $g_next( $s ), array_keys( $g_steps( $s ) ) ), array( 'done', array( 'writers', 'shares', 'split', 'society', 'pro', 'release', 'isrc', 'mlc', 'soundex' ) ) );

/* a song that is not out yet, and those left out */
$two = array( array( 'Ann Lee', 50 ), array( 'Bo Diaz', 50 ) );
$f   = $g_song( 'New One', $two, array(), array( 'stage' => 'Finished' ) );
check( 'guide: a finished song gets its split sheet first; what needs a release waits', array( $g_next( $f ), $g_st( $f, 'isrc' ), $g_st( $f, 'mlc' ), $g_st( $f, 'soundex' ) ), array( 'split', 'later', 'later', 'later' ) );
$one = $g_song( 'Alone', array( array( 'Ann Lee', 100 ) ), array(), array( 'stage' => 'Finished' ) );
check( 'guide: a song with one writer has no split sheet', array( isset( $g_steps( $one )['split'] ), $g_next( $one ) ), array( false, 'pro' ) );
$ready = function ( $s ) { return Songpress_Guide::songs( array( $s->fam ) )[0]->ready; };
$idea  = $g_song( 'Idea', $two, array(), array( 'stage' => 'Idea' ) );
$down  = $g_song( 'Gone', $two, array( array( '', array( 'release_date' => '2020-01-01', 'stage' => 'Taken down' ) ) ) );
$soon  = $g_song( 'Soon', $two, array( array( '', array( 'release_date' => '2027-01-01' ) ) ) );
check( 'guide: ideas and songs taken down are left out; a planned release is in', array( $ready( $idea ), $ready( $down ), $ready( $soon ) ), array( false, false, true ) );
check( 'guide: a planned release needs its ISRC now and The MLC later', array( $g_st( $soon, 'isrc' ), $g_st( $soon, 'mlc' ) ), array( 'todo', 'later' ) );

/* the answers change the steps */
$g_reg = $g_song( 'Registered', $two, array( array( 'QZGDE2600002', $out ) ) );
$g_code( $g_reg, 'ascap' );
Songpress_Guide::save( array( 'collects' => 'yes' ) );
check( 'guide: when a company collects, The MLC is not yours and the song goes to that company', array( $g_st( $g_reg, 'mlc' ), $g_steps( $soon )['pro'][1] ), array( 'skip', 'Ask your publisher to register it' ) );
Songpress_Guide::save( array( 'collects' => 'no', 'recordings' => 'none' ) );
check( 'guide: a writer with no recordings has no SoundExchange', array( $g_st( $g_reg, 'mlc' ), $g_st( $g_reg, 'soundex' ) ), array( 'todo', 'skip' ) );
Songpress_Guide::save( array( 'recordings' => 'both', 'joined' => array( 'mlc' => 'covered' ) ) );
check( 'guide: a society that covers US streams takes The MLC away', $g_st( $g_reg, 'mlc' ), 'skip' );
Songpress_Guide::save( array( 'joined' => array() ) );
Songpress_Guide::set_society( 'Ann Lee', 'GEMA' );
check( 'guide: GEMA covers The MLC by itself', $g_st( $g_reg, 'mlc' ), 'skip' );
check( 'guide: a GEMA writer\'s song goes to GEMA, whatever its ASCAP number', $g_steps( $g_reg )['pro'], array( 'todo', 'Register it with GEMA' ) );
$und = Songpress_Registrations::undated_count();
$was = $wpdb->get_results( "SELECT * FROM wp_songpress_registrations WHERE society IN ('ascap','bmi','mlc') ORDER BY id" );
$g_do( 'sent', array( 'family_id' => $g_reg->fam, 'soc' => 'gema', 'do' => 'sent', 'work' => $g_reg->id ) );
check( 'guide: "I\'ve sent it" at a society with no column of its own', array( $g_st( $g_reg, 'pro' ), Songpress_Registrations::undated_count() === $und ), array( 'wait', true ) );
$g_do( 'sent', array( 'family_id' => $g_reg->fam, 'soc' => 'gema', 'do' => 'done' ) );
check( 'guide: then registered', $g_st( $g_reg, 'pro' ), 'done' );
$g_do( 'sent', array( 'family_id' => $g_reg->fam, 'soc' => 'gema', 'do' => 'back' ) );
check( 'guide: and taken back, with one row and the others untouched', array( $g_st( $g_reg, 'pro' ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_songpress_registrations WHERE society = 'pro_gema'" ), $wpdb->get_results( "SELECT * FROM wp_songpress_registrations WHERE society IN ('ascap','bmi','mlc') ORDER BY id" ) == $was ), array( 'todo', 1, true ) );
$g_code( $g_reg, 'iswc', 'T-123' );
check( 'guide: an ISWC says a society has it', $g_st( $g_reg, 'pro' ), 'done' );
Songpress_Guide::set_society( 'Ann Lee', 'ASCAP' );
$g_do( 'sent', array( 'family_id' => $soon->fam, 'soc' => 'ascap', 'do' => 'sent' ) );
$row = $wpdb->get_row( "SELECT * FROM wp_songpress_registrations WHERE family_id = {$soon->fam}" );
check( 'guide: at ASCAP it is the same In progress that Registrations has, from today', array( $row->society, (int) $row->in_progress, (bool) preg_match( '~^\d{4}-\d\d-\d\d$~', $row->started_on ) ), array( 'ascap', 1, true ) );
$g_do( 'sent', array( 'family_id' => $soon->fam, 'soc' => 'ascap', 'do' => 'back' ) );
check( 'guide: and it can be taken back', $g_st( $soon, 'pro' ), 'todo' );
$n0 = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_registrations' );
$g_do( 'sent', array( 'family_id' => $soon->fam, 'soc' => 'copyright2', 'do' => 'sent' ) );
$g_do( 'sent', array( 'family_id' => $soon->fam, 'soc' => 'ascap', 'do' => 'x' ) );
check( 'guide: a society or a press that is not there changes nothing', (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_registrations' ), $n0 );

/* somebody else's recording, somebody else's song */
$cov = $g_song( 'Covered', $two, array( array( '', $out + array( 'version_deal' => 'cover' ) ) ) );
check( 'guide: an outside artist\'s cover: the ISRC and SoundExchange are theirs, The MLC is yours', array( $g_st( $cov, 'isrc' ), $g_st( $cov, 'soundex' ), $g_st( $cov, 'mlc' ) ), array( 'skip', 'skip', 'todo' ) );
$old = $g_song( 'Old Standard', array( array( 'Some Body', 100 ) ), array( array( 'QZGDE2600003', $out ) ) );
$g_do( 'theirs', array( 'family_id' => $old->fam, 'on' => '1', 'work' => $old->id ) );
check( 'guide: a song somebody else wrote has only a license and the recording', array( array_keys( $g_steps( $old ) ), $g_next( $old ) ), array( array( 'license', 'release', 'isrc', 'soundex' ), 'license' ) );
$g_do( 'theirs', array( 'family_id' => $old->fam ) );
check( 'guide: and it can be undone', isset( $g_steps( $old )['writers'] ), true );

/* writers: never an AI tool, never a publisher */
Songpress_Profiles::upsert( 'publisher', 'Red Pub', array() );
$ai = $g_song( 'With Suno', array( array( 'made with Suno v4', 50 ), array( 'Red Pub', 0 ), array( 'Ann Lee', 100 ) ), array( array( '', $out ) ) );
check( 'guide: Suno and a publisher are not writers', array_column( Songpress_Guide::songs( array( $ai->fam ) )[0]->writers, 'name' ), array( 'Ann Lee' ) );
$all = Songpress_Guide::writers( Songpress_Guide::songs() );
check( 'guide: each writer once, the one with the most songs first', array( array_column( $all, 0 ), isset( $all['suno'] ) ), array( array( 'Ann Lee', 'Bo Diaz', 'Cy Fox', 'Some Body' ), false ) );
Songpress_Profiles::upsert( 'person', 'Ann Lee', array( 'aliases' => 'Annie L' ) );
$al = $g_song( 'By Annie', array( array( 'Annie L', 100 ) ), array( array( '', $out ) ) );
check( 'guide: a pen name is the same person', array( $g_steps( $al )['pro'][1], count( Songpress_Guide::writers( Songpress_Guide::songs() ) ) ), array( 'Register it with ASCAP', 4 ) );

/* the Writers list saves only what changed */
$before = (array) Songpress_Profiles::find( 'Ann Lee' );
$to = $g_do( 'writers', array( 'pg' => 1, 'w' => array( array( 'n' => 'Ann Lee', 's' => 'ASCAP', 'was' => 'ASCAP' ), array( 'n' => 'Bo Diaz', 's' => Songpress_Guide::NONE, 'was' => 'BMI' ), array( 'n' => 'Cy Fox', 's' => '+', 'o' => 'KODA', 'was' => '', 'i' => '00123456789' ), array( 'n' => 'Some Body', 's' => '+', 'o' => '', 'was' => '' ) ) ) );
check( 'guide, writers: the changed ones are saved', array( Songpress_Guide::society_of( 'Bo Diaz' ), Songpress_Profiles::find( 'Bo Diaz' )->pro, Songpress_Profiles::find( 'Cy Fox' )->pro, Songpress_Profiles::find( 'Cy Fox' )->ipi, Songpress_Guide::society_of( 'Some Body' ), false !== strpos( rawurldecode( rawurldecode( $to ) ), 'Saved 2 writers.' ) ), array( Songpress_Guide::NONE, '', 'KODA', '00123456789', '', true ) );
check( 'guide, writers: the rest are as they were', (array) Songpress_Profiles::find( 'Ann Lee' ), $before );
Songpress_Profiles::upsert( 'person', 'Bo Diaz', array( 'pro' => 'BMI' ) );
check( 'guide, writers: a society filled in later on the person wins over "none"', Songpress_Guide::society_of( 'Bo Diaz' ), 'bmi' );
$h = ( function () { $_GET = array( 'g' => 'writers' ); $o = Songpress_Guide::render(); $_GET = array(); return $o; } )();
check( 'guide, writers: a society that is not in the list is kept as its own choice', false !== strpos( $h, '<option value="KODA" selected' ), true );

$g_do( 'writers', array( 'w' => array( array( 'n' => 'Ann Lee', 'was' => 'ASCAP' ) ) ) );
check( 'guide, writers: a form that arrives without the choice wipes nothing', Songpress_Profiles::find( 'Ann Lee' )->pro, 'ASCAP' );
/* the questions */
unset( $GLOBALS['opts'][ Songpress_Guide::OPT ] );
Songpress_Guide::forget();
check( 'guide: it starts with who you are', array( Songpress_Guide::open_question(), Songpress_Guide::me() ), array( 'me', '' ) );
$g_do( 'answer', array( 'q' => 'me', 'v' => '+', 'other' => 'Suno AI' ) );
check( 'guide: an AI tool is not who you are', Songpress_Guide::open_question(), 'me' );
$to = $g_do( 'answer', array( 'q' => 'me', 'v' => 'Ann Lee' ) );
check( 'guide: an answer leads to the next question', array( Songpress_Guide::me(), false !== strpos( $to, 'q=country' ) ), array( 'Ann Lee', true ) );
$to = $g_do( 'answer', array( 'q' => 'country', 'v' => 'moon' ) );
check( 'guide: something that is not one of the choices is not kept, and the same question comes back', array( Songpress_Guide::answers()['country'], false !== strpos( $to, 'q=country' ) ), array( '', true ) );
$to = $g_do( 'answer', array( 'q' => 'country', 'v' => 'us' ) );
check( 'guide: a society that is already on the person is not asked for again', false !== strpos( $to, 'q=collects' ), true );
foreach ( array( 'collects' => 'no', 'pubname' => 'no', 'recordings' => 'both', 'covers' => 'no', 'ai' => 'yes' ) as $q => $v ) { $to = $g_do( 'answer', array( 'q' => $q, 'v' => $v ) ); }
check( 'guide: after the last one, where to join', array( Songpress_Guide::open_question(), false !== strpos( $to, 'g=join' ) ), array( '', true ) );
check( 'guide: every question has its words and its choices', array_filter( array( 'country', 'collects', 'pubname', 'recordings', 'covers', 'ai' ), function ( $q ) { return count( Songpress_Guide::choices( $q ) ) < 2; } ), array() );

/* the places */
$pl = function () { return array_map( function ( $x ) { return $x[0]; }, Songpress_Guide::places( Songpress_Guide::songs() ) ); };
check( 'guide, joining: what the catalog shows counts as joined', $pl(), array( 'ascap' => 'done', 'publisher' => 'opt', 'mlc' => 'done', 'soundex' => 'done' ) );
$wpdb->query( "DELETE FROM wp_songpress_identifiers WHERE kind = 'mlc'" );
$wpdb->query( 'DELETE FROM wp_songpress_recording_filings' );
Songpress_Guide::set_society( 'Ann Lee', Songpress_Guide::NONE );
check( 'guide, joining: in the US with no society yet, one of two', $pl(), array( 'ascap' => 'todo', 'bmi' => 'todo', 'publisher' => 'opt', 'mlc' => 'todo', 'soundex' => 'todo' ) );
$g_do( 'joined', array( 'a' => 'mlc', 'state' => 'started' ) );
$g_do( 'joined', array( 'a' => 'bmi', 'state' => 'done' ) );
check( 'guide, joining: a member of BMI now, and it stands on the person', array( $pl(), Songpress_Profiles::find( 'Ann Lee' )->pro ), array( array( 'bmi' => 'done', 'publisher' => 'opt', 'mlc' => 'started', 'soundex' => 'todo' ), 'BMI' ) );
$g_do( 'joined', array( 'a' => 'nope', 'state' => 'done' ) );
$g_do( 'joined', array( 'a' => 'mlc', 'state' => 'odd' ) );
check( 'guide, joining: a place or a state that is not there changes nothing', Songpress_Guide::answers()['joined'], array( 'mlc' => 'started', 'bmi' => 'done' ) );
Songpress_Guide::set_society( 'Ann Lee', Songpress_Guide::NONE );
Songpress_Guide::save( array( 'country' => 'de', 'joined' => array() ) );
check( 'guide, joining: in Germany GEMA; somewhere else the directory', array( array_key_first( $pl() ), ( function () use ( $pl ) { Songpress_Guide::save( array( 'country' => 'xx' ) ); return array_key_first( $pl() ); } )() ), array( 'gema', 'abroad' ) );
Songpress_Guide::save( array( 'country' => 'us' ) );

/* the cases a review found */
$rv = array( 'opts' => $GLOBALS['opts'][ Songpress_Guide::OPT ] ?? null );
Songpress_Guide::save( array( 'me' => 'Ann Lee', 'country' => 'us', 'collects' => 'no', 'recordings' => 'both', 'covers' => 'no', 'joined' => array() ) );
Songpress_Guide::set_society( 'Ann Lee', 'ASCAP' );
$r1 = $g_song( 'All Filed', array( array( 'Ann Lee', 100 ) ), array( array( 'QZ-GDE-26-00071', $out ) ) );
$g_code( $r1, 'ascap', '771' );
$g_code( $r1, 'mlc', 'MM771' );
Songpress_SoundExchange::set( 'QZGDE2600071', 'filed' );
$all = Songpress_Guide::songs();
$one = array();
$grp = array();
foreach ( Songpress_Guide::groups( $all, Songpress_Guide::around() ) as $k => $l ) { foreach ( $l as $w ) { $grp[ (int) $w->id ] = 0 === strpos( $k, 'pro_' ) ? 'pro' : $k; } }
foreach ( $all as $w ) { if ( $w->ready ) { $one[ (int) $w->id ] = Songpress_Guide::next( Songpress_Guide::steps( $w, Songpress_Guide::around( $w ) ) ); } }
ksort( $one ); ksort( $grp );
check( 'guide: the list and the song itself say the same, a SoundExchange filing included', array( $grp === $one, $grp[ $r1->id ] ), array( true, 'done' ) );

$r2 = $g_song( 'Early', array( array( 'Ann Lee', 100 ) ), array(), array( 'stage' => 'Finished' ) );
$g_code( $r2, 'ascap', '772' );
$g_says = function ( $s ) { return strip_tags( Songpress_Guide::line( Songpress_Songs::get( $s->id ) ) ); };
check( 'guide: a finished song that is registered is next to be released', array( $g_next( $r2 ), $g_says( $r2 ) ), array( 'release', 'Next: Release it All steps' ) );
$r4 = $g_song( 'On Its Way', array( array( 'Ann Lee', 100 ) ), array( array( 'QZ-GDE-26-00074', array( 'release_date' => '2099-01-01' ) ) ) );
$g_code( $r4, 'ascap', '774' );
check( 'guide: a planned release with its ISRC waits, and is not called done', array( $g_st( $r4, 'release' ), $g_next( $r4 ), $g_says( $r4 ) ), array( 'done', 'later', 'Nothing to do now. The rest waits for the release All steps' ) );
$r5 = $g_song( 'No Date', array( array( 'Ann Lee', 100 ) ), array( array( '', array() ), array( 'QZ-GDE-26-00075', array() ) ), array( 'stage' => 'Finished' ) );
$g_code( $r5, 'ascap', '775' );
check( 'guide: one with an ISRC and no date only lacks its date', $g_steps( $r5 )['release'], array( 'todo', 'Add its release date' ) );
$r3 = $g_song( 'No Society', array( array( 'Zed One', 100 ) ), array( array( 'QZ-GDE-26-00073', $out ) ) );
$g_code( $r3, 'mlc', 'MM773' );
Songpress_SoundExchange::set( 'QZGDE2600073', 'filed' );
Songpress_Guide::set_society( 'Zed One', Songpress_Guide::NONE );
check( 'guide: a song whose writer is with nobody says so', array( $g_next( $r3 ), strip_tags( Songpress_Guide::line( Songpress_Songs::get( $r3->id ) ) ) ), array( 'later', 'Nothing to do now. No writer is with a society yet All steps' ) );
$see = function ( $get ) { $_GET = $get; $o = Songpress_Guide::render(); $_GET = array(); return $o; };
check( 'guide, screen: those songs have a group of their own', array( false !== strpos( $x = $see( array( 'step' => 'later' ) ), 'Nothing to do now' ), false !== strpos( $x, 'The rest waits for the release' ) ), array( true, true ) );
$g_no2 = (int) $wpdb->get_var( "SELECT id FROM wp_songpress_songs WHERE family_id = {$r5->fam} AND version_no = 2" );
check( 'guide, screen: "Release it" opens the release kit, and the version when only its date is missing', array( false !== strpos( $see( array( 'work' => (string) $r2->id ) ), 'href="' . esc_url( Songpress_ReleaseKit::url( $r2->id ) ) . '">Open the release kit' ), false !== strpos( $see( array( 'work' => (string) $r5->id ) ), 'edit/' . $g_no2 . '">Open the version' ), substr_count( $see( array( 'step' => 'release' ) ), 'its release kit' ) ), array( true, true, 1 ) );
Songpress_Guide::set_society( 'Ann Lee', Songpress_Guide::UNKNOWN );
check( 'guide: "I don\'t know" about yourself is still a question', $g_next( $g_song( 'Unsure', array( array( 'Ann Lee', 100 ) ), array( array( '', $out ) ) ) ), 'society' );

Songpress_Guide::set_society( 'Ann Lee', 'ASCAP' );
$g_do( 'answer', array( 'q' => 'society', 'v' => '+', 'other' => '  ' ) );
check( 'guide: an empty box for another society takes nothing away', Songpress_Guide::society_of( 'Ann Lee' ), 'ascap' );

/* The MLC goes by your own society, or by all of theirs */
Songpress_Guide::set_society( 'Gus Holt', 'GEMA' );
Songpress_Guide::set_society( 'Pat Bell', 'BMI' );
$m1 = $g_song( 'With Gus', array( array( 'Gus Holt', 50 ), array( 'Ann Lee', 50 ) ), array( array( '', $out ) ) );
$m2 = $g_song( 'Gus and Pat', array( array( 'Gus Holt', 50 ), array( 'Pat Bell', 50 ) ), array( array( '', $out ) ) );
$m3 = $g_song( 'Only Gus', array( array( 'Gus Holt', 100 ) ), array( array( '', $out ) ) );
check( 'guide: The MLC is left out only when nobody on the song needs it', array( $g_st( $m1, 'mlc' ), $g_st( $m2, 'mlc' ), $g_st( $m3, 'mlc' ), $g_steps( $m3 )['mlc'][1] ), array( 'todo', 'todo', 'skip', 'The MLC: the writers\' societies cover this' ) );

/* a pen name is the same person */
Songpress_Profiles::upsert( 'person', 'Mara Quill', array( 'aliases' => 'M. Q.' ) );
Songpress_Profiles::reset_cache();
$pen = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_profiles' );
Songpress_Guide::set_society( 'M. Q.', Songpress_Guide::NONE );
$none = Songpress_Guide::society_of( 'Mara Quill' );
Songpress_Guide::save( array( 'me' => 'M. Q.' ) );
$g_do( 'joined', array( 'a' => 'bmi', 'state' => 'done', 'ipi' => '00123456789' ) );
Songpress_Profiles::reset_cache();
check( 'guide: a pen name shares the person\'s society and IPI, and makes no second person', array( $none, Songpress_Profiles::find( 'Mara Quill' )->pro, Songpress_Profiles::find( 'Mara Quill' )->ipi, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_profiles' ) ), array( Songpress_Guide::NONE, 'BMI', '00123456789', $pen ) );

/* joining another society, and Undo */
$g_do( 'joined', array( 'a' => 'ascap', 'state' => 'done' ) );
check( 'guide, joining: a society you already have is never replaced from another one\'s page', array( Songpress_Guide::society_of( 'M. Q.' ), Songpress_Guide::answers()['joined'] ), array( 'bmi', array( 'bmi' => 'done' ) ) );
check( 'guide, joining: that page says which one you have', array( false !== strpos( $x = $see( array( 'g' => 'join', 'a' => 'ascap' ) ), 'You are with BMI' ), strpos( $x, 'a member now' ) ), array( true, false ) );
$g_do( 'joined', array( 'a' => 'bmi', 'state' => '' ) );
check( 'guide, joining: Undo takes off what the press wrote', array( Songpress_Guide::society_of( 'M. Q.' ), Songpress_Guide::answers()['joined'] ), array( Songpress_Guide::NONE, array() ) );
$g_do( 'joined', array( 'a' => 'publisher', 'state' => 'done' ) );
$g_do( 'joined', array( 'a' => 'publisher', 'state' => '' ) );
check( 'guide, joining: and so for a publishing name', Songpress_Guide::answers()['pubname'], 'no' );
Songpress_Guide::save( array( 'me' => 'Ann Lee', 'joined' => array( 'ascap' => 'done' ) ) );
$g_do( 'joined', array( 'a' => 'ascap', 'state' => '' ) );
check( 'guide, joining: Undo leaves a society that was there before', Songpress_Guide::society_of( 'Ann Lee' ), 'ascap' );

/* a society with no column of its own */
Songpress_Guide::set_society( 'Kai Ross', 'KODA' );
$r4 = $g_song( 'North', array( array( 'Kai Ross', 100 ) ), array( array( '', $out ) ) );
$x  = $see( array( 'step' => 'pro_other' ) );
check( 'guide, screen: a society that is not in the list is explained as one abroad, not as a publisher\'s job', array( strpos( $x, 'Send your publisher' ), false !== strpos( $x, 'a=abroad' ), false !== strpos( $see( array( 'work' => $r4->id ) ), 'a=abroad' ) ), array( false, true, true ) );
$g_do( 'sent', array( 'family_id' => $r4->fam, 'soc' => 'other', 'do' => 'done', 'work' => $r4->id ) );
$x = $see( array( 'work' => $r4->id ) );
$y = $g_st( $r4, 'pro' );
$g_do( 'sent', array( 'family_id' => $r4->fam, 'soc' => 'other', 'do' => 'back', 'work' => $r4->id ) );
check( 'guide: "It is registered" can be taken back', array( $y, false !== strpos( $x, 'Not registered after all' ), $g_st( $r4, 'pro' ) ), array( 'done', true, 'todo' ) );
$g_do( 'sent', array( 'family_id' => 987654, 'soc' => 'other', 'do' => 'sent' ) );
check( 'guide: a song that is not there gets no mark', (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_registrations WHERE family_id = 987654' ), 0 );

/* taken down, covers and tools */
$gone = $g_song( 'Gone', array( array( 'Ann Lee', 100 ) ), array( array( '', array( 'release_date' => '2025-05-05', 'stage' => 'Retired' ) ) ), array( 'stage' => 'Finished' ) );
check( 'guide: a song whose every recording is taken down is left out', Songpress_Guide::songs( array( $gone->fam ) )[0]->ready, false );
$mix = $g_song( 'Mixed', array( array( 'Lou Pike & Suno', 100 ) ), array( array( '', $out ) ) );
$w   = Songpress_Guide::songs( array( $mix->fam ) )[0];
check( 'guide: a tool beside a writer is left off, and the writer stays', array( array_map( function ( $c ) { return $c->name; }, $w->writers ), $wpdb->get_var( "SELECT name FROM wp_songpress_credits WHERE song_id = {$mix->id}" ) ), array( array( 'Lou Pike' ), 'Lou Pike & Suno' ) );
$wpdb->query( "DELETE FROM wp_songpress_identifiers WHERE kind = 'mlc'" );
$wpdb->query( 'DELETE FROM wp_songpress_recording_filings' );
Songpress_Guide::save( $rv['opts'] );

/* copyright */
$cr = Songpress_GuideApply::copyright_html( '2026-12-28', true );
check( 'guide, copyright: free from the start, optional, and not needed to be paid', array_filter( array( 'copyrighted, free, the moment you write it down or record it', 'is optional', 'You don&#039;t need it to be paid', 'at least one writer in common', 'only what a person made', '<b>$65</b> Up to 20 songs', '<b>$85</b> Up to 10 songs' ), function ( $x ) use ( $cr ) { return false === strpos( $cr, $x ); } ), array() );
check( 'guide, copyright: its new prices from January 5, 2027', array( Songpress_GuideApply::fees( '2027-01-04' )['album'], Songpress_GuideApply::fees( '2027-01-05' ) ), array( '$65', array( 'one' => '$55', 'standard' => '$85', 'album' => '$85', 'unreleased' => '$130' ) ) );

/* the screens: each one draws, changes nothing, and shows no empty field but the ones asked for */
Songpress_Guide::set_society( 'Ann Lee', 'ASCAP' );
$dump = $g_dump();
$see  = function ( $get ) { $_GET = $get; $o = Songpress_Guide::render(); $_GET = array(); return $o; };
$next = $see( array() );
check( 'guide, screen: every ready song is listed once under its step', array( substr_count( $next, 'class="on" aria-current' ), false !== strpos( $next, 'Register with ASCAP' ), false !== strpos( $next, '1 song isn' ) || false !== strpos( $next, 'songs aren' ) ), array( 1, true, true ) );
$sum = 0; preg_match_all( '~<b>([\d,]+)</b> [^<]+</a></li>~', $next, $m ); $sum = array_sum( $m[1] );
check( 'guide, screen: the counts add up to the songs that are ready', $sum, count( array_filter( Songpress_Guide::songs(), function ( $w ) { return $w->ready; } ) ) );
$song = $see( array( 'work' => $g_reg->id ) );
check( 'guide, screen: one song has one next step, its details to copy, and copyright as optional', array( substr_count( $song, '"spg-next"' ), false !== strpos( $song, 'data-copy="Ann Lee, 50%, ASCAP"' ), false !== strpos( $song, 'Registering it is optional' ) ), array( 1, true, true ) );
check( 'guide, screen: a detail that is not there is not shown', array( strpos( $song, 'data-copy=""' ), strpos( $song, 'Other titles' ) ), array( false, false ) );
$bad = array();
foreach ( array( 'ascap', 'bmi', 'sesac', 'gmr', 'socan', 'prs', 'imro', 'apra', 'gema', 'sacem', 'abroad', 'publisher', 'mlc', 'soundex' ) as $p ) {
	$x = $see( array( 'g' => 'join', 'a' => $p ) );
	if ( false === strpos( $x, '<h3>' . esc_html( Songpress_GuideApply::get( $p )['name'] ) ) || ( 'ascap' !== $p && 'publisher' !== $p && Songpress_GuideApply::get( $p )['steps'] && false === strpos( $x, 'are yours to do' ) ) ) { $bad[] = $p; }
}
check( 'guide, screen: each walk-through says what is yours to do', $bad, array() );
foreach ( Songpress_Guide::ASK as $q ) { if ( false === strpos( $see( array( 'g' => 'ask', 'q' => $q ) ), 'songpress_guide_answer' ) ) { $bad[] = $q; } }
check( 'guide, screen: each question can be asked again', $bad, array() );
check( 'guide, screen: the answers, with a Change for each', substr_count( $see( array( 'g' => 'ask' ) ), '>Change<' ), 8 );
check( 'guide, screen: a page, song or place that is not there', array( false !== strpos( $see( array( 'work' => 999999 ) ), 'isn&#039;t here' ), false !== strpos( $see( array( 'g' => 'zzz' ) ), 'What each song needs next' ), false !== strpos( $see( array( 'g' => 'join', 'a' => 'zz' ) ), 'Where to join' ) ), array( true, true, true ) );
check( 'guide: looking changes nothing', $g_dump() === $dump, true );
check( 'guide, editor: the line under Publishing', array( strip_tags( Songpress_Guide::line( Songpress_Songs::get( $g_reg->id ) ) ), Songpress_Guide::line( Songpress_Songs::get( $idea->id ) ), Songpress_Guide::line( null ) ), array( 'Next: Register it with The MLC All steps', '', '' ) );
$xss = $g_song( '<script>x</script>', array( array( 'Eve "<i>', 100 ) ), array( array( '', $out ) ) );
check( 'guide, screen: names and titles are shown as text', array_filter( array( $see( array() ), $see( array( 'work' => $xss->id ) ), $see( array( 'g' => 'writers' ) ), $see( array( 'g' => 'ask', 'q' => 'me' ) ) ), function ( $x ) { return false !== strpos( $x, '<script>x' ) || false !== strpos( $x, '"<i>' ); } ), array() );
unset( $GLOBALS['opts'][ Songpress_Guide::OPT ] );
Songpress_Guide::forget();
Songpress_Songs::forget_credits();
