<?php
defined( 'ABSPATH' ) || exit;

/** What can stand on a link page: link, icon (social network), heading, text, embed. */
final class AVL_Blocks {

	const TYPES = array( 'link', 'icon', 'head', 'text', 'embed' );

	const NETWORKS = array(
		'instagram.com' => 'Instagram', 'facebook.com' => 'Facebook', 'fb.com' => 'Facebook', 'tiktok.com' => 'TikTok', 'youtube.com' => 'YouTube', 'youtu.be' => 'YouTube', 'x.com' => 'X', 'twitter.com' => 'X',
		'threads.net' => 'Threads', 'threads.com' => 'Threads', 'linkedin.com' => 'LinkedIn', 't.me' => 'Telegram', 'wa.me' => 'WhatsApp', 'whatsapp.com' => 'WhatsApp', 'bsky.app' => 'Bluesky', 'discord.gg' => 'Discord', 'discord.com' => 'Discord',
		'github.com' => 'GitHub', 'spotify.com' => 'Spotify', 'soundcloud.com' => 'SoundCloud', 'twitch.tv' => 'Twitch', 'reddit.com' => 'Reddit', 'pinterest.com' => 'Pinterest', 'snapchat.com' => 'Snapchat', 'signal.me' => 'Signal', 'draugiem.lv' => 'Draugiem.lv', 'patreon.com' => 'Patreon', 'vimeo.com' => 'Vimeo', 'mastodon.social' => 'Mastodon',
	);

	/** Cleans everything a member sent. The error says which row is wrong. */
	public static function clean( $rows, ?array &$from = null ) {
		$from = array(); // Which row each result came from.
		$out  = array();
		$seen = array();
		foreach ( array_slice( array_values( (array) $rows ), 0, AVL_Settings::MAX_BLOCKS + 1 ) as $i => $row ) {
			$row  = is_array( $row ) ? $row : array();
			$type = in_array( $row['type'] ?? '', self::TYPES, true ) ? $row['type'] : 'link';
			$id   = (string) ( $row['id'] ?? '' );
			$b    = array(
				'id'    => preg_match( '/^[a-f0-9]{8}$/', $id ) && ! isset( $seen[ $id ] ) ? $id : bin2hex( random_bytes( 4 ) ),
				'type'  => $type,
				'label' => mb_substr( 'text' === $type ? sanitize_textarea_field( self::str( $row, 'label' ) ) : sanitize_text_field( self::str( $row, 'label' ) ), 0, 'text' === $type ? 600 : 120 ),
			);
			$seen[ $b['id'] ] = true;
			$url              = trim( self::str( $row, 'url' ) );
			if ( in_array( $type, array( 'head', 'text' ), true ) ) {
				if ( '' === $b['label'] ) {
					continue;
				}
				$out[]  = $b;
				$from[] = $i;
				continue;
			}
			if ( '' === $url && '' === $b['label'] ) {
				continue;
			}
			$url = self::url( $url );
			if ( is_wp_error( $url ) ) {
				$url->add_data( array( 'status' => 400, 'row' => $i ) );
				return $url;
			}
			if ( 'embed' === $type && ! self::player( $url ) ) {
				return new WP_Error( 'avl_embed', __( 'This cannot be played on the page. Use a link to one YouTube or Vimeo video, or to a Spotify song, album, playlist or podcast.', 'astravita-links' ), array( 'status' => 400, 'row' => $i ) );
			}
			$b['url'] = $url;
			if ( 'link' === $type ) {
				$b['note'] = mb_substr( sanitize_text_field( self::str( $row, 'note' ) ), 0, 160 );
				$b['star'] = empty( $row['star'] ) ? 0 : 1;
				$b['from'] = self::time( self::str( $row, 'from' ) );
				$b['to']   = self::time( self::str( $row, 'to' ) );
				if ( $b['from'] && $b['to'] && $b['to'] <= $b['from'] ) {
					return new WP_Error( 'avl_time', __( 'The link must end after it starts.', 'astravita-links' ), array( 'status' => 400, 'row' => $i ) );
				}
			}
			$out[]  = $b;
			$from[] = $i;
		}
		if ( count( $out ) > AVL_Settings::MAX_BLOCKS ) {
			/* translators: %d: number */
			return new WP_Error( 'avl_many', sprintf( __( 'A page can have up to %d rows.', 'astravita-links' ), AVL_Settings::MAX_BLOCKS ), array( 'status' => 400 ) );
		}
		return $out;
	}

	private static function str( array $row, string $key ): string {
		return is_scalar( $row[ $key ] ?? '' ) ? (string) ( $row[ $key ] ?? '' ) : '';
	}

	/** "2027-01-31T18:00" in the site's time zone → Unix time. 0 = not set. */
	private static function time( string $text ): int {
		$date = '' !== $text ? date_create_immutable( $text, wp_timezone() ) : false;
		return $date ? $date->getTimestamp() : 0;
	}

	/** Web address, email or phone number. Refuses everything that could hide where it leads. */
	public static function url( string $url ) {
		$bad = new WP_Error( 'avl_url', __( 'This link does not work. Use a web address, an email address or a phone number.', 'astravita-links' ), array( 'status' => 400 ) );
		if ( '' === $url || strlen( $url ) > 2000 || preg_match( '/[\x00-\x20\x7f\\\\]/', trim( preg_replace( '/^(tel:)?\+?[\d ()-]+$/', 'x', $url ) ) ) ) {
			return $bad;
		}
		$mail = preg_replace( '/^mailto:/i', '', $url );
		if ( is_email( $mail ) && ! str_contains( $mail, '/' ) ) {
			return 'mailto:' . $mail;
		}
		if ( preg_match( '/^(?:tel:)?(\+?[\d ()-]{6,20})$/i', $url, $m ) ) {
			return 'tel:' . preg_replace( '/[^\d+]/', '', $m[1] );
		}
		if ( ! preg_match( '#^[a-z][a-z0-9+.-]*:#i', $url ) || preg_match( '#^[a-z0-9.-]+\.[a-z]{2,}:\d#i', $url ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}
		$p    = wp_parse_url( $url );
		$host = strtolower( rtrim( $p['host'] ?? '', '.' ) );
		if ( ! $p || ! in_array( strtolower( $p['scheme'] ?? '' ), array( 'http', 'https' ), true ) || isset( $p['user'] ) || isset( $p['pass'] ) ) {
			return $bad;
		}
		// Only real public names: no IP addresses in any spelling, no local names.
		if ( ! str_contains( $host, '.' ) || ! preg_match( '/\.(?:xn--[a-z0-9-]+|\p{L}{2,})$/u', $host ) || preg_match( '/\.(local|localhost|internal|test|onion)$/', $host ) ) {
			return $bad;
		}
		foreach ( AVL_Settings::lines( (string) AVL_Settings::get( 'blocked' ) ) as $blocked ) {
			if ( $host === $blocked || str_ends_with( $host, '.' . $blocked ) ) {
				return new WP_Error( 'avl_blocked', __( 'Links to this website are not allowed here.', 'astravita-links' ), array( 'status' => 400 ) );
			}
		}
		if ( AVL_Safety::is_shortener( preg_replace( '/^www\./', '', $host ) ) ) {
			return new WP_Error( 'avl_short', __( 'Short links hide where they lead. Paste the full address instead.', 'astravita-links' ), array( 'status' => 400 ) );
		}
		$ok = apply_filters( 'avl_check_url', true, $url, $host );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$clean = esc_url_raw( $url, array( 'http', 'https' ) );
		return '' !== $clean ? $clean : $bad;
	}

	public static function host( string $url ): string {
		return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
	}

	/** "Instagram", "Email", or the website's name. */
	public static function network( string $url ): string {
		if ( str_starts_with( $url, 'mailto:' ) ) {
			return __( 'Email', 'astravita-links' );
		}
		if ( str_starts_with( $url, 'tel:' ) ) {
			return __( 'Phone', 'astravita-links' );
		}
		$host = self::host( $url );
		foreach ( self::NETWORKS as $domain => $name ) {
			if ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) {
				return $name;
			}
		}
		return $host;
	}

	public static function label( array $b ): string {
		return '' !== $b['label'] ? $b['label'] : self::network( $b['url'] ?? '' );
	}

	/** Where the link really leads, shown under its text. */
	public static function shown_address( string $url ): string {
		if ( preg_match( '/^(?:mailto|tel):(.+)$/', $url, $m ) ) {
			return $m[1];
		}
		$host = self::host( $url );
		// Letters of another alphabet can imitate a known name, so they are shown in their xn-- form.
		if ( preg_match( '/[^\p{Latin}\p{N}.-]/u', $host ) && function_exists( 'idn_to_ascii' ) ) {
			return idn_to_ascii( $host ) ?: $host;
		}
		return $host;
	}

	/** Address of the player, or null. */
	public static function player( string $url ): ?string {
		$host = self::host( $url );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
		$id = null;
		if ( 'youtu.be' === $host ) {
			$id = trim( $path, '/' );
		} elseif ( in_array( $host, array( 'youtube.com', 'm.youtube.com', 'music.youtube.com' ), true ) ) {
			$id = preg_match( '#^/(?:shorts|live|embed)/([^/]+)#', $path, $m ) ? $m[1] : ( $q['v'] ?? '' );
		}
		if ( is_string( $id ) ) {
			return preg_match( '/^[\w-]{11}$/', $id ) ? "https://www.youtube-nocookie.com/embed/$id" : null;
		}
		if ( 'vimeo.com' === $host && preg_match( '#^/(\d+)#', $path, $m ) ) {
			return "https://player.vimeo.com/video/$m[1]?dnt=1";
		}
		if ( 'open.spotify.com' === $host && preg_match( '#^/(?:intl-[a-z]+/)?(track|album|playlist|episode|show|artist)/([A-Za-z0-9]+)#', $path, $m ) ) {
			return "https://open.spotify.com/embed/$m[1]/$m[2]";
		}
		return null;
	}

	/** Rows a visitor sees now. */
	public static function visible( array $blocks ): array {
		$now = time();
		return array_values( array_filter( $blocks, static fn( $b ) => empty( $b['bad'] ) && ( empty( $b['from'] ) || $b['from'] <= $now ) && ( empty( $b['to'] ) || $b['to'] > $now ) ) );
	}

	/** Seconds until a planned link appears or ends, so a page cache does not keep the old page. 0 = nothing planned. */
	public static function next_change( array $blocks ): int {
		$times = array();
		foreach ( $blocks as $b ) {
			array_push( $times, (int) ( $b['from'] ?? 0 ), (int) ( $b['to'] ?? 0 ) );
		}
		$times = array_filter( $times, static fn( $t ) => $t > time() );
		return $times ? max( 1, min( $times ) - time() ) : 0;
	}
}
