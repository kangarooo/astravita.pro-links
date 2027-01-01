<?php
defined( 'ABSPATH' ) || exit;

/**
 * Short profile addresses: astravita.pro/anna in place of astravita.pro/members/anna, as on other social networks.
 *
 * BuddyPress can read such addresses itself ("root profiles"), but then a member called "voice" would take the page
 * /voice/. So here a page, a post, a directory and every other address of the site come first: such a member keeps
 * /members/voice/, and nobody can register a name like that any more. Old addresses still work and lead to the short one.
 *
 * Off: add_filter( 'avl_short_names', '__return_false' ).
 */
final class AVL_Short {

	public static function init(): void {
		add_filter( 'bp_core_enable_root_profiles', array( __CLASS__, 'asked' ) );
		add_filter( 'bp_rewrites_get_url', array( __CLASS__, 'url' ), 10, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'lead' ), 1 );
		add_filter( 'illegal_user_logins', static fn( $names ) => array_merge( (array) $names, self::on() ? self::taken() : array() ) );
		add_filter( 'wpmu_validate_user_signup', array( __CLASS__, 'signup' ) );
	}

	private static function on(): bool {
		return function_exists( 'buddypress' ) && is_main_site() && get_option( 'permalink_structure' ) && (bool) apply_filters( 'avl_short_names', true );
	}

	/** Words with which other addresses of this site begin. @return string[] */
	private static function taken(): array {
		static $words = null;
		if ( null === $words ) {
			$words = array_merge( AVL_Settings::RESERVED, array( 'feed', 'page', 'embed', 'comments', 'search', 'author', 'category', 'tag', 'blog', 'sitemap', 'robots', 'favicon', 'r', 'cart', 'checkout', 'my-account', 'product' ) );
			foreach ( array_keys( (array) get_option( 'rewrite_rules' ) ) as $rule ) {
				if ( preg_match( '~^\^?([a-z0-9][a-z0-9_-]*)(?=/|\?|\$|\\\\|$)~i', (string) $rule, $m ) ) {
					$words[] = strtolower( $m[1] );
				}
			}
			$words = array_values( array_unique( $words ) );
		}
		return $words;
	}

	/** May this member name stand right after the domain? */
	public static function free( string $name ): bool {
		if ( ! preg_match( '/^[a-z0-9][a-z0-9_-]*$/', $name ) || str_starts_with( $name, 'wp-' ) || ! self::on() || in_array( $name, self::taken(), true ) ) {
			return false;
		}
		$got = wp_cache_get( $name, 'avl_short' );
		if ( false === $got ) {
			global $wpdb;
			$got = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM $wpdb->posts WHERE post_name = %s AND post_parent = 0 AND post_type IN ('page','post','buddypress') AND post_status IN ('publish','private') LIMIT 1", $name ) ) ? 'no' : 'yes'; // phpcs:ignore WordPress.DB
			wp_cache_set( $name, $got, 'avl_short', MINUTE_IN_SECONDS );
		}
		return 'yes' === $got;
	}

	/** Only for a request whose first word is a member, and nothing else. */
	public static function asked( $on ) {
		$path = (string) ( $GLOBALS['wp']->request ?? '' );
		if ( '' === $path && wp_doing_ajax() ) { // BuddyPress loads its lists in the background and puts the page they stand on here; without this a list on a profile shows everybody.
			$path = rawurldecode( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared.
			$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
			$path = str_starts_with( $path, $home ) ? substr( $path, strlen( $home ) ) : $path;
		}
		$first = strtolower( (string) strtok( ltrim( $path, '/' ), '/' ) );
		return $on || ( '' !== $first && self::free( $first ) && get_user_by( 'slug', $first ) );
	}

	public static function url( $url, $chunks ) {
		if ( 'members' !== ( $chunks['component_id'] ?? '' ) || empty( $chunks['single_item'] ) || ! self::on() ) {
			return $url;
		}
		$name = (string) $chunks['single_item'];
		$root = trailingslashit( get_home_url( bp_get_root_blog_id(), '/' ) );
		$long = $root . trailingslashit( buddypress()->members->root_slug ?? 'members' ) . $name . '/';
		$from = str_starts_with( $url, $long ) ? $long : ( str_starts_with( $url, $root . $name . '/' ) ? $root . $name . '/' : '' );
		return $from ? ( self::free( $name ) ? $root . $name . '/' : $long ) . substr( $url, strlen( $from ) ) : $url;
	}

	/** /members/anna/… leads to /anna/… */
	public static function lead(): void {
		if ( ! self::on() || ! function_exists( 'bp_is_user' ) || ! bp_is_user() || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return;
		}
		$user = get_userdata( bp_displayed_user_id() );
		$long = trailingslashit( buddypress()->members->root_slug ?? 'members' ) . ( $user ? $user->user_nicename : '' );
		// What the browser asked for. Not $wp->request: for a short address BuddyPress writes the long one there, and we would lead in circles.
		$path = rawurldecode( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared.
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path = trim( str_starts_with( $path, $home ) ? substr( $path, strlen( $home ) ) : $path, '/' );
		if ( $user && self::free( $user->user_nicename ) && ( $path === $long || str_starts_with( $path, $long . '/' ) ) ) {
			$ask = (string) ( $_SERVER['QUERY_STRING'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- wp_safe_redirect() cleans it.
			wp_safe_redirect( home_url( user_trailingslashit( $user->user_nicename . substr( $path, strlen( $long ) ) ) ) . ( '' !== $ask ? '?' . $ask : '' ), 302 );
			exit;
		}
	}

	public static function signup( $result ) {
		$name = strtolower( (string) ( $result['user_name'] ?? '' ) );
		if ( '' !== $name && self::on() && ! $result['errors']->get_error_message( 'user_name' ) && ! self::free( $name ) ) {
			$result['errors']->add( 'user_name', __( 'This name is an address of the site. Choose another one.', 'astravita-links' ) );
		}
		return $result;
	}
}
