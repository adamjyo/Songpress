<?php
/* How folders and files are named in the Songwriting Archive (class-archive-names.php). Included by tests/versions.php. */
require_once __DIR__ . '/../includes/class-archive-names.php';
( function () {
	$song = function ( $v, $title, $written = '', $fam = 2546 ) { return (object) array( 'id' => 90000 + $v, 'family_id' => $fam, 'serial' => Songpress_Serial::format( $fam, $v ), 'version_no' => $v, 'title' => $title, 'writing_date' => $written ); };
	$root = $song( 0, 'Rest Awhile', '2026-03-04' );
	check( 'archive names: a song\'s folder has its number, title and year', Songpress_ArchiveNames::song_folder( $root ), '2546 Rest Awhile [2026]' );
	check( 'archive names: with no year known, just the number and title', Songpress_ArchiveNames::song_folder( $song( 0, 'Sailing', '', 12 ) ), '0012 Sailing' );
	check( 'archive names: a version\'s folder', Songpress_ArchiveNames::base( $song( 1, 'Rest Awhile' ) ), '2546-01 Rest Awhile' );
	check( 'archive names: and its files', array_map( function ( $k ) use ( $song ) { return Songpress_ArchiveNames::file( $song( 1, 'Rest Awhile' ), $k ); }, array_keys( Songpress_ArchiveNames::FILES ) ),
		array( '2546-01 Rest Awhile.wav', '2546-01 Rest Awhile.mp3', '2546-01 Rest Awhile cover.jpg', '2546-01 Rest Awhile stems.zip', '2546-01 Rest Awhile DistroKid cover.jpg', '2546-01 Rest Awhile DistroKid.txt' ) );
	check( 'archive names: the song\'s own MP3', Songpress_ArchiveNames::file( $root, 'mp3' ), '2546 Rest Awhile.mp3' );
	check( 'archive names: characters a file name can\'t hold', array_map( array( 'Songpress_ArchiveNames', 'clean' ), array( 'Who/What: "Why?"', '..hidden.', 'Rock &amp; Roll', "Tab\there", 'Niño’s Song', str_repeat( 'a', 200 ) ) ), array( 'Who What Why', 'hidden', 'Rock & Roll', 'Tab here', 'Niño’s Song', str_repeat( 'a', 80 ) ) );
} )();
