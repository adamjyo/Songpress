<?php
// Copies of the backups on a Mac: what the Mac app is told, what is remembered, the line that says when, and the way back.
// Run by tests/versions.php, which has the stand-ins it needs.
class Songpress_Test_Stop extends Exception {}
if ( ! function_exists( 'wp_create_nonce' ) ) { function wp_create_nonce( $a ) { return 'n:' . $a; } }
if ( ! function_exists( 'wp_die' ) ) { function wp_die( $m = '', $t = '', $c = 0 ) { throw new Songpress_Test_Stop( 'died ' . $c ); } }
if ( ! function_exists( 'nocache_headers' ) ) { function nocache_headers() {} }
if ( ! function_exists( 'wp_send_json' ) ) { function wp_send_json( $x ) { throw new Songpress_Test_Stop( json_encode( $x ) ); } }
if ( ! function_exists( 'get_date_from_gmt' ) ) { function get_date_from_gmt( $s, $f = 'Y-m-d H:i:s' ) { return gmdate( $f, strtotime( $s . ' UTC' ) ); } }
$bc   = 'Songpress_BackupCopies';
$bdir = Songpress_Backup::dir();
$wipe = function () use ( $bdir ) { array_map( 'unlink', (array) glob( $bdir . '/*' ) ); unset( $GLOBALS['opts']['songpress_backup_copies'], $GLOBALS['opts']['songpress_backup_mac_try'] ); };
$name = function ( $ago, $slug = 'x' ) { return 'backup-' . gmdate( 'Ymd-His', time() - $ago ) . '-' . $slug . '.json.gz'; };
$wipe();

// who the app is
$ua = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) SongPressApp/%s Safari/605.1.15';
check( 'copies: only an app that can copy is asked to', array( $bc::app_copies( sprintf( $ua, '0.8.0' ) ), $bc::app_copies( sprintf( $ua, '0.9.0' ) ), $bc::app_copies( sprintf( $ua, '0.10.1' ) ), $bc::app_copies( 'Mozilla/5.0 Safari/605.1.15' ) ), array( false, true, true, false ) );
$_SERVER['HTTP_USER_AGENT'] = sprintf( $ua, '0.8.0' );
check( 'copies: an older app is told nothing', $bc::announce(), '' );

// the list the app asks for
$one = $bc::answer( array( 'op' => 'list' ) );
check( 'copies: with no backup yet, asking makes one', array( $one['ok'], count( $one['files'] ), $one['failed'], strpos( $one['files'][0]['name'], '-daily-for-your-mac.json.gz' ) > 0 ), array( true, 1, false, true ) );
$f1 = $one['files'][0];
check( 'copies: each comes with its size and SHA-256', array( $f1['size'], $f1['sha256'] ), array( filesize( "$bdir/{$f1['name']}" ), hash_file( 'sha256', "$bdir/{$f1['name']}" ) ) );
check( 'copies: the checksum does not cost the backup its details', array( Songpress_Backup::all()[0]['reason'], Songpress_Backup::all()[0]['db'] ), array( 'daily, for your Mac', SONGPRESS_DB_VERSION ) );
$GLOBALS['opts']['songpress_backup_mac_try'] = 0;
check( 'copies: asking again soon makes no other', count( $bc::answer( array( 'op' => 'list' ) )['files'] ), 1 );
check( 'copies: a day later there is a new one', count( $bc::answer( array( 'op' => 'list' ), time() + 80000 )['files'] ), 2 );
$wipe();
$old = $name( 90000, 'by-hand' );
file_put_contents( "$bdir/$old", gzencode( "{}\n" ) );
$GLOBALS['opts']['songpress_backup_mac_try'] = time() - 60;
check( 'copies: two windows asking at once do not each make one', count( $bc::answer( array( 'op' => 'list' ) )['files'] ), 1 );
check( 'copies: the newest and its time are read from the names', array( Songpress_Backup::newest(), Songpress_Backup::taken( 'backup-20261228-010203-x.json.gz' ) ), array( $old, gmmktime( 1, 2, 3, 12, 28, 2026 ) ) );

// what a Mac says it holds
$wipe();
$a = $name( 7200, 'a' ); $b = $name( 3600, 'b' );
foreach ( array( $a, $b ) as $x ) { file_put_contents( "$bdir/$x", gzencode( "{}\n" ) ); }
$t0 = time();
check( 'copies: nothing copied yet is said plainly', array( $bc::line()[0], strpos( $bc::line()[1], 'No backup has been copied off this server yet' ) ), array( 'warn', 0 ) );
$bc::answer( array( 'op' => 'have', 'id' => 'AB-1', 'mac' => 'Test Mac', 'have' => json_encode( array( $a ) ) ), $t0 );
check( 'copies: a Mac without the newest does not count as up to date', array( $bc::line( $t0 )[0], isset( $bc::held()[ $a ] ), isset( $bc::held()[ $b ] ) ), array( 'warn', true, false ) );
$said = $bc::answer( array( 'op' => 'have', 'id' => 'AB-1', 'mac' => 'Test Mac', 'have' => json_encode( array( $a, $b, 'backup-20200101-000000-gone.json.gz', '../x', 5 ) ) ), $t0 );
check( 'copies: with the newest it does, and the date and count show', array( $said['ok'], $said['kind'], $said['line'] ), array( true, 'ok', 'Last copied to Test Mac: ' . gmdate( 'Y-m-d H:i', $t0 ) . '. 3 backups are kept there.' ) );
$bc::answer( array( 'op' => 'have', 'id' => 'AB-1', 'mac' => 'Test Mac', 'have' => json_encode( array( $a ) ) ), $t0 + 500 );
check( 'copies: falling behind keeps the old date', $bc::copies()['AB-1']['at'], $t0 );
check( 'copies: after three days it says so', array( $bc::line( $t0 + 259300 )[0], strpos( $bc::line( $t0 + 259300 )[1], 'more than 3 days ago' ) > 0 ), array( 'warn', true ) );
$bc::answer( array( 'op' => 'have', 'id' => 'CD-2', 'mac' => '<b>Second</b>', 'have' => json_encode( array( $b ) ) ), $t0 + 900 );
check( 'copies: with two Macs, the latest copy is the one named', array( count( $bc::copies() ), array_keys( $bc::copies() )[0] ), array( 2, 'CD-2' ) );
check( 'copies: a request with no Mac in it changes nothing', array( $bc::answer( array( 'op' => 'have', 'id' => '../', 'have' => '[]' ) )['ok'], count( $bc::copies() ) ), array( false, 2 ) );

// a copy put back
$wipe();
$real = Songpress_Backup::snapshot( 'before a test' );
$mac  = $GLOBALS['sp_tmp'] . '/on-the-mac.json.gz';
copy( "$bdir/$real", $mac );
$back_name = $name( 40 * 86400, 'from-the-mac' );
check( 'copies: a copy goes back in the list', array( $bc::add( $mac, $back_name )[0], array_column( Songpress_Backup::all(), 'file' ), Songpress_Backup::all()[1]['counts']['songs'], Songpress_Backup::all()[1]['reason'] ), array( true, array( $real, $back_name ), Songpress_Backup::all()[0]['counts']['songs'], 'before a test' ) );
check( 'copies: a file the Mac numbered is still known', array( $bc::add( $mac, str_replace( '.json.gz', ' (1).json.gz', $back_name ) ), $bc::add( $mac, str_replace( '.json.gz', ' 2.json.gz', $back_name ) )[0], count( Songpress_Backup::all() ) ), array( array( true, 'That backup is already in the list.' ), true, 2 ) );
for ( $i = 1; $i <= 14; $i++ ) { file_put_contents( "$bdir/" . $name( $i * 60, 'later' ), gzencode( "{}\n" ) ); }
Songpress_Backup::snapshot( 'one more' );
check( 'copies: it stays for a week though it is old', is_file( "$bdir/$back_name" ), true );
$m = json_decode( file_get_contents( "$bdir/$back_name.meta" ), true ); $m['added'] = time() - 8 * 86400; file_put_contents( "$bdir/$back_name.meta", json_encode( $m ) );
sleep( 1 ); Songpress_Backup::snapshot( 'and another' );
check( 'copies: and is tidied away like the rest after that', is_file( "$bdir/$back_name" ), false );
$songs_were = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_songs' );
$bc::add( $mac, $back_name );
$wpdb->query( 'DELETE FROM wp_songpress_songs' );
$rs = Songpress_Backup::restore( $back_name );
check( 'copies: and restores like any other', array( $rs[0], (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_songpress_songs' ) === $songs_were ), array( true, true ) );

// what is refused
$bytes = file_get_contents( $mac );
$try   = function ( $data, $nm = null ) use ( $bc, $name ) { $p = $GLOBALS['sp_tmp'] . '/try.gz'; file_put_contents( $p, $data ); return $bc::add( $p, $nm ?? $name( 50 * 86400, 'try' ) )[0]; };
$text  = gzdecode( $bytes );
$bent  = $bytes; $bent[ (int) ( strlen( $bytes ) / 2 ) ] = chr( ord( $bent[ (int) ( strlen( $bytes ) / 2 ) ] ) ^ 0x55 );
$evil  = preg_replace( '/"cols":\["id"/', '"cols":["id) SELECT 1 -- "', $text, 1 );
check( 'copies: a file cut short, damaged, renamed or made to do something else is refused', array(
	$try( $bytes ), $try( substr( $bytes, 0, -9 ), $name( 1, 'cut' ) ), $try( substr( $bytes, 0, 200 ), $name( 2, 'cut' ) ), $try( $bent, $name( 3, 'bent' ) ), $try( 'hello', $name( 4, 'text' ) ), $try( gzencode( "{\"fmt\":2}\n" ), $name( 5, 'empty' ) ), $try( gzencode( $evil ), $name( 6, 'evil' ) ), $try( $bytes, 'songs.json.gz' ), $try( $bytes, '../../backup-20260101-000000.php' ), $text !== $evil,
), array( true, false, false, false, false, false, false, false, false, true ) );
check( 'copies: the same name with other contents is refused', $bc::add( $mac, basename( Songpress_Backup::newest() ) )[0], false );
check( 'copies: nothing half written is left behind', glob( "$bdir/*.part" ), array() );

// permission: the same as the Download button
$ask = function ( $fn, $post ) { $_POST = $post; $_REQUEST = $post; try { ob_start(); $fn(); $r = 'ran'; } catch ( Exception $e ) { $r = $e->getMessage(); } ob_end_clean(); $_POST = array(); $_REQUEST = array(); return $r; };
$good = array( 'op' => 'list', '_wpnonce' => 'n:songpress_backup_mac' );
$GLOBALS['sp_contributor'] = true;
$GLOBALS['sp_bad_nonce'] = true;
$none = array( $ask( array( $bc, 'handle_mac' ), $good ), $ask( array( $bc, 'handle_add' ), array() ) );
unset( $GLOBALS['sp_bad_nonce'] );
check( 'copies: without this page\'s own key, no list and no upload', $none, array( 'nonce', 'nonce' ) );
check( 'copies: someone who may not download a backup gets no list and no upload either', array( $ask( array( $bc, 'handle_mac' ), $good ), $ask( array( $bc, 'handle_add' ), array( '_wpnonce' => 'n:songpress_backup_add' ) ) ), array( 'died 403', 'died 403' ) );
$_SERVER['HTTP_USER_AGENT'] = sprintf( $ua, '0.9.0' );
check( 'copies: the page tells the app nothing for them', $bc::announce(), '' );
unset( $GLOBALS['sp_contributor'] );
check( 'copies: a Manager gets it', json_decode( $ask( array( $bc, 'handle_mac' ), $good ), true )['ok'] ?? null, true );
check( 'copies: and the page tells the app where to ask', array( strpos( $bc::announce(), 'SongPressNative.call("backups",{"op":"site"' ) > 0, strpos( $bc::announce(), Songpress_Backup::newest() ) > 0 ), array( true, true ) );
unset( $_SERVER['HTTP_USER_AGENT'] );

// the site and the app speak of the same things
$sw = file_get_contents( __DIR__ . '/../apps/native/Sources/macOS/Backups.swift' );
check( 'copies: this app is one that copies, and asks by the names the site answers to', array( version_compare( trim( file_get_contents( __DIR__ . '/../apps/native/VERSION' ) ), $bc::APP, '>=' ), strpos( $sw, '"songpress_backup_mac"' ) > 0, strpos( $sw, '"songpress_backup_download"' ) > 0, strpos( $sw, '"op": "have", "id": Self.thisMac, "mac": mac, "have": json' ) > 0 ), array( true, true, true, true ) );
$wipe();
