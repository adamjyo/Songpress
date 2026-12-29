<?php
defined( 'ABSPATH' ) || exit;

/**
 * How folders and files are named in the Songwriting Archive on a Mac: the one place these rules are kept.
 *
 *   2546 Rest Awhile [2026]/                  a folder per song: its number, its title and the year it was written
 *     2546 Rest Awhile.mp3                    its own files, and ones nobody knows the version of
 *     2546-01 Rest Awhile/                    a folder per version, with that version's files
 *       2546-01 Rest Awhile.wav
 *       2546-01 Rest Awhile cover.jpg         or .png
 *       2546-01 Rest Awhile stems.zip         or a folder of stems
 *       2546-01 Rest Awhile DistroKid cover.jpg, 2546-01 Rest Awhile DistroKid.txt    from the release kit
 *
 * The app finds a song's folder by the number its name starts with (SongArchive.swift), so folders named another way are found too.
 */
class Songpress_ArchiveNames {
	/** What each kind of file is called after the version's number and title. */
	const FILES = array( 'wav' => '.wav', 'mp3' => '.mp3', 'cover' => ' cover.jpg', 'stems' => ' stems.zip', 'kit_cover' => ' DistroKid cover.jpg', 'answers' => ' DistroKid.txt' );
	/** The longest title used in a name, so that a folder and file together stay well inside what a Mac allows. */
	const LONGEST = 80;

	/** The song's folder: "2546 Rest Awhile [2026]", without the year when none is known. */
	public static function song_folder( $song ) {
		$root = self::original( $song );
		$year = Songpress_ChordTool::year_of( $root->writing_date ?? '' );
		return self::join( Songpress_Serial::format( self::number( $song ), 0 ), self::title( $root ) ) . ( '' !== $year ? " [{$year}]" : '' );
	}

	/** The start of every name of one work or version: "2546-01 Rest Awhile". It is also the name of a version's folder. */
	public static function base( $song ) {
		return self::join( Songpress_Serial::format( self::number( $song ), (int) $song->version_no ), self::title( $song ) );
	}

	/** One file's name, by its kind (see FILES). */
	public static function file( $song, $kind ) {
		return self::base( $song ) . self::FILES[ $kind ];
	}

	/** The song's number, which every version shares. */
	public static function number( $song ) {
		return (int) $song->serial;
	}

	private static function original( $song ) {
		$id = 0 === (int) $song->version_no ? 0 : Songpress_Songs::original_id( (int) $song->family_id );
		return ( $id ? Songpress_Songs::get( $id ) : null ) ?: $song;
	}

	private static function title( $song ) {
		return self::clean( Songpress_Songs::display_title( $song ) );
	}

	private static function join( $number, $title ) {
		return trim( $number . ' ' . $title );
	}

	/** Pure: a title as part of a file name. Characters that Macs, Windows or cloud drives refuse become spaces. */
	public static function clean( $title ) {
		$t = (string) preg_replace( '~[\x00-\x1F\x7F/\\\\:*?"<>|]+~u', ' ', html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' ) );
		$t = trim( (string) preg_replace( '/\s+/u', ' ', $t ) );
		return trim( mb_substr( $t, 0, self::LONGEST ), " ." );
	}
}
