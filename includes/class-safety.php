<?php
defined( 'ABSPATH' ) || exit;

/**
 * Is a website known for viruses or scams? Asks Cloudflare's free protective DNS (1.1.1.1 for Families),
 * which answers 0.0.0.0 for dangerous names. Only the website's name is sent, never anything about a member or visitor.
 * When Cloudflare does not answer, links are let through: a broken connection must not stop people from saving.
 */
final class AVL_Safety {

	const DNS = 'https://security.cloudflare-dns.com/dns-query';

	/** These hide where a link leads, and the page promises to show it. */
	const SHORTENERS = array( 'bit.ly', 'bitly.com', 'tinyurl.com', 't.co', 'goo.gl', 'is.gd', 'v.gd', 'cutt.ly', 'rb.gy', 'shorturl.at', 'ow.ly', 'buff.ly', 'tiny.cc', 's.id', 't.ly', 'rebrand.ly', 'bl.ink', 'shorte.st', 'adf.ly' );

	public static function init(): void {
		add_action( 'avl_daily', array( __CLASS__, 'check_saved' ) );
	}

	public static function is_shortener( string $host ): bool {
		return ! AVL_Settings::get( 'shorteners' ) && in_array( $host, self::SHORTENERS, true );
	}

	/** The dangerous ones among these website names. Asks about all of them at the same time. */
	public static function bad_hosts( array $hosts ): array {
		if ( ! AVL_Settings::get( 'check_sites' ) ) {
			return array();
		}
		$bad = array();
		$ask = array();
		foreach ( array_unique( array_filter( $hosts ) ) as $host ) {
			$known = get_transient( 'avl_s_' . md5( $host ) );
			if ( 'bad' === $known ) {
				$bad[] = $host;
			} elseif ( ! $known ) {
				$name         = function_exists( 'idn_to_ascii' ) ? ( idn_to_ascii( $host ) ?: $host ) : $host;
				$ask[ $host ] = array( 'url' => add_query_arg( array( 'name' => rawurlencode( $name ), 'type' => 'A' ), self::DNS ), 'headers' => array( 'Accept' => 'application/dns-json' ) );
			}
		}
		if ( $ask ) {
			$options = apply_filters( 'avl_safety_request_options', array( 'timeout' => 4, 'connect_timeout' => 3, 'verify' => ABSPATH . WPINC . '/certificates/ca-bundle.crt' ) );
			try {
				$answers = \WpOrg\Requests\Requests::request_multiple( $ask, $options );
			} catch ( \Throwable $e ) {
				$answers = array();
			}
			foreach ( $answers as $host => $answer ) {
				$data = $answer instanceof \WpOrg\Requests\Response && 200 === $answer->status_code ? json_decode( $answer->body, true ) : null;
				if ( ! is_array( $data ) || ! isset( $data['Status'] ) ) {
					continue; // No answer: ask again next time.
				}
				$is_bad = in_array( '0.0.0.0', array_column( (array) ( $data['Answer'] ?? array() ), 'data' ), true );
				set_transient( 'avl_s_' . md5( $host ), $is_bad ? 'bad' : 'ok', 12 * HOUR_IN_SECONDS );
				if ( $is_bad ) {
					$bad[] = (string) $host;
				}
			}
		}
		return $bad;
	}

	private static function hosts( array $blocks ): array {
		return array_map( static fn( $b ) => isset( $b['url'] ) && str_starts_with( $b['url'], 'http' ) ? AVL_Blocks::host( $b['url'] ) : '', $blocks );
	}

	/** Position of the first dangerous row, or null. */
	public static function first_bad( array $blocks ): ?int {
		$hosts = self::hosts( $blocks );
		$found = array_intersect( $hosts, self::bad_hosts( $hosts ) );
		return $found ? (int) array_key_first( $found ) : null;
	}

	/** Every day: a website can turn bad after it was linked. Such a link is hidden and the moderators are told. */
	public static function check_saved(): void {
		$after = (int) get_option( 'avl_checked', 0 );
		$pages = AVL_Store::live_after( $after, 200 );
		update_option( 'avl_checked', count( $pages ) < 200 ? 0 : end( $pages )->id, false );
		$bad = self::bad_hosts( array_merge( array(), ...array_map( static fn( $p ) => self::hosts( $p->blocks ), $pages ) ) );
		foreach ( $bad ? $pages : array() as $page ) {
			$blocks = $page->blocks;
			$found  = array();
			foreach ( self::hosts( $blocks ) as $i => $host ) {
				if ( in_array( $host, $bad, true ) && empty( $blocks[ $i ]['bad'] ) ) {
					$blocks[ $i ]['bad'] = 1;
					$found[]             = $host;
				}
			}
			if ( $found ) {
				AVL_Store::save( array( 'blocks' => $blocks ), $page->id );
				/* translators: %s: names of websites */
				AVL_Rest::add_report( $page, sprintf( __( 'Automatic check: dangerous website %s. The link is hidden.', 'astravita-links' ), implode( ', ', array_unique( $found ) ) ) );
			}
		}
	}
}
