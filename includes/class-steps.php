<?php
/**
 * Previous / Next buttons for the works editor.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Songpress_Steps {

	/**
	 * The works list sort in use: the one in the address when the person just chose a heading, otherwise the one they used last
	 * (kept with their account, so the list, Back to Works and Previous / Next all agree). Returns array( order, dir ).
	 */
	public static function sort() {
		$ok    = array( 'serial', 'title', 'genre', 'writer', 'artist', 'label', 'status' );
		$order = isset( $_GET['sp_sort'] ) ? sanitize_key( wp_unslash( $_GET['sp_sort'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$dir   = ( isset( $_GET['sp_dir'] ) && 'desc' === $_GET['sp_dir'] ) ? 'desc' : 'asc'; // phpcs:ignore WordPress.Security.NonceVerification
		$uid   = get_current_user_id();
		if ( in_array( $order, $ok, true ) ) {
			if ( $uid && get_user_meta( $uid, 'songpress_works_sort', true ) !== $order . '|' . $dir ) {
				update_user_meta( $uid, 'songpress_works_sort', $order . '|' . $dir );
			}
			return array( $order, $dir );
		}
		if ( isset( $_GET['sp_sort'] ) && '' === $_GET['sp_sort'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			if ( $uid ) {
				delete_user_meta( $uid, 'songpress_works_sort' );
			}
			return array( '', 'asc' );
		}
		$mem = $uid ? explode( '|', (string) get_user_meta( $uid, 'songpress_works_sort', true ) ) : array();
		if ( 2 === count( $mem ) && in_array( $mem[0], $ok, true ) ) {
			return array( $mem[0], 'desc' === $mem[1] ? 'desc' : 'asc' );
		}
		return array( '', 'asc' );
	}

	/**
	 * Which works list this address shows, for keeping your place in it: search, filters, page size,
	 * page and sort. The sort is the one in use, so an address with the remembered sort written out (Previous / Next and
	 * the next work after a delete add it) names the same list as one without it.
	 */
	public static function list_key() {
		$g = function ( $k ) {
			return isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- only names the list.
		};
		$status = sanitize_key( $g( 'sp_status' ) );
		$status = isset( Songpress_Songs::statuses()[ $status ] ) ? $status : '';
		$len    = absint( $g( 'sp_n' ) );
		$len    = ( $len >= 100 && $len <= 1000 && 0 === $len % 100 ) ? $len : 100;
		$pg     = max( 1, absint( $g( 'sp_pg' ) ) );
		list( $order, $dir ) = self::sort();
		return implode( '|', array( $g( 'sp_q' ), $status, implode( '~', array_map( function ( $k, $v ) {
			return $k . '=' . $v;
		}, array_keys( Songpress_Filters::params() ), Songpress_Filters::params() ) ), $len, $pg, $order, '' === $order ? '' : $dir ) );
	}

	/** The works list the person came from (its search, status filter and sort ride along in the address): array( ids in order, address parameters to keep, search text, position of $id or false ). */
	private static function scope( $id ) {
		static $memo = array(); // the editor asks up to three times per page (Previous / Next, after-delete): read the list once
		$key = (int) $id . '|' . md5( wp_json_encode( array( $_GET, self::sort() ) ) ); // phpcs:ignore WordPress.Security.NonceVerification -- only a cache key.
		if ( ! isset( $memo[ $key ] ) ) {
			$memo[ $key ] = self::scope_fresh( $id );
		}
		return $memo[ $key ];
	}

	private static function scope_fresh( $id ) {
		$g = function ( $k ) {
			return isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		};
		$q      = $g( 'sp_q' );
		$status = sanitize_key( $g( 'sp_status' ) );
		$status = isset( Songpress_Songs::statuses()[ $status ] ) ? $status : '';
		list( $order, $dir ) = self::sort();
		$res    = Songpress_Songs::query( array( 'search' => $q, 'status' => $status, 'order' => $order, 'dir' => $dir, 'ids_only' => 1, 'user_id' => Songpress_Caps::can( 'view_all' ) ? 0 : get_current_user_id() ) + Songpress_Filters::args() );
		$ids    = $res['ids'];
		$at     = array_search( (int) $id, $ids, true );
		$keep = array_filter( array( 'sp_q' => $q, 'sp_status' => $status, 'sp_sort' => $order, 'sp_dir' => 'desc' === $dir ? 'desc' : '', 'sp_n' => $g( 'sp_n' ), 'sp_tab' => sanitize_key( $g( 'sp_tab' ) ) ) + Songpress_Filters::params(), function ( $v ) {
			return '' !== $v;
		} );
		return array( $ids, $keep, $q, $at );
	}

	/**
	 * Where to go once this work has been deleted: the next work in the same list, in the editor, or the one before it when this was the last.
	 * Versions that go with it are skipped. An empty string means nothing is left, so go back to the list.
	 */
	public static function after_delete( $id, $list_url ) {
		if ( ! $id ) {
			return '';
		}
		list( $ids, $keep, , $at ) = self::scope( $id );
		if ( false === $at ) {
			return '';
		}
		$gone = array_map( 'intval', Songpress_Songs::delete_ids( $id ) );
		$to   = 0;
		for ( $i = $at + 1; $i < count( $ids ) && ! $to; $i++ ) {
			if ( ! in_array( (int) $ids[ $i ], $gone, true ) ) {
				$to = (int) $ids[ $i ];
			}
		}
		for ( $i = $at - 1; $i >= 0 && ! $to; $i-- ) {
			if ( ! in_array( (int) $ids[ $i ], $gone, true ) ) {
				$to = (int) $ids[ $i ];
			}
		}
		return $to ? add_query_arg( array_merge( array( 'sp_song' => $to ), $keep ), $list_url ) : '';
	}

	/**
	 * Previous / Next along the works list the person came from: the same search, status filter and sort the list had
	 * (they ride along in the address). Opened with no list behind it, it walks every work in the default order.
	 */
	public static function nav( $id, $list_url ) {
		if ( ! $id ) {
			return '';
		}
		list( $ids, $keep, $q, $at ) = self::scope( $id );
		if ( false === $at ) {
			return ''; // this song is not in that list (a new search, or it was edited out of the filter)
		}
		$link = function ( $to, $cls, $icon, $word ) use ( $keep, $list_url ) {
			if ( ! $to ) {
				return '<span class="spe-ib off ' . $cls . '" title="' . esc_attr( $word ) . '">' . $icon . '</span>';
			}
			$t = Songpress_Songs::get( $to );
			return '<a class="spe-ib spe-step ' . $cls . '" href="' . esc_url( add_query_arg( array_merge( array( 'sp_song' => $to ), $keep ), $list_url ) ) . '" title="' . esc_attr( $word . ( $t ? ': ' . $t->serial . ' ' . $t->title : '' ) ) . '" aria-label="' . esc_attr( $word ) . '">' . $icon . '</a>';
		};
		$n = count( $ids );
		return '<nav class="spe-stepnav" aria-label="' . esc_attr__( 'Move through the works list', 'songpress' ) . '">'
			. $link( $ids[ $at - 1 ] ?? 0, 'prev', '<svg class="spe-ico" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>', __( 'Previous', 'songpress' ) )
			. '<span class="spe-steppos">' . esc_html( sprintf( /* translators: 1: position, 2: how many works in the list */ __( '%1$d of %2$d', 'songpress' ), $at + 1, $n ) ) . ( '' !== $q ? ' <em>' . esc_html( sprintf( /* translators: %s: search words */ __( 'for "%s"', 'songpress' ), $q ) ) . '</em>' : '' ) . '</span>'
			. $link( $ids[ $at + 1 ] ?? 0, 'next', '<svg class="spe-ico" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>', __( 'Next', 'songpress' ) )
			. '</nav>' . self::guard_js();
	}

	/** Inline script for Previous / Next: asks before leaving only while the work has changes the autosave has not saved (assets/step-guard.js). */
	public static function guard_js() {
		$f = SONGPRESS_DIR . 'assets/step-guard.js';
		return is_readable( $f ) ? '<script data-ask="' . esc_attr__( 'You have changes that are not saved. Leave without saving?', 'songpress' ) . '">' . file_get_contents( $f ) . '</script>' : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}
