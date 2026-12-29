<?php
defined( 'ABSPATH' ) || exit;

/** Site-wide settings, which names are free, and who may do what. */
final class AVL_Settings {

	const DEFAULTS = array(
		'who_creates' => 'members', // editors | members | verified.
		'max_pages'   => 5,
		'reserved'    => '',
		'blocked'     => '',
		'check_sites' => 1,
		'shorteners'  => 0,
	);

	const MAX_BLOCKS = 100;

	/** Names nobody can take by themselves. An editor can still give them out. */
	const RESERVED = array(
		'admin', 'administrator', 'api', 'app', 'root', 'www', 'mail', 'help', 'support', 'info', 'contact', 'login', 'signup', 'register', 'security', 'moderator', 'official', 'staff', 'team', 'news', 'shop', 'links', 'votes', 'vote', 'groups', 'members', 'activity', 'events', 'projects', 'people', 'awards', 'scam', 'maps', 'date', 'dating', 'kids',
		'astravita', 'astra-vita', 'astraphone', 'lifegame', 'life-game', 'projectsphere', 'gobzemoteka',
		'latvija', 'latvia', 'riga', 'daugavpils', 'liepaja', 'jelgava', 'jurmala', 'ventspils', 'rezekne', 'valmiera', 'jekabpils', 'ogre', 'cesis', 'sigulda', 'kuldiga', 'tukums', 'salaspils',
		'saeima', 'policija', 'valsts-policija', 'vid', 'pmlp', 'csdd', 'vsaa', 'latvija-lv', 'zemessardze', 'nbs', 'vugd', 'knab', 'police', 'government', 'nato', 'eu',
		'swedbank', 'seb', 'citadele', 'luminor', 'revolut', 'paypal', 'smart-id', 'smartid', 'omniva', 'dpd', 'latvijas-pasts',
		'google', 'facebook', 'instagram', 'whatsapp', 'telegram', 'tiktok', 'youtube', 'microsoft', 'apple', 'amazon', 'linktree', 'netflix', 'openai', 'anthropic', 'claude',
	);

	public static function get( string $key ) {
		return wp_parse_args( (array) get_option( 'avl_settings', array() ), self::DEFAULTS )[ $key ] ?? null;
	}

	public static function clean( $in ): array {
		$in = (array) $in;
		return array(
			'who_creates' => in_array( $in['who_creates'] ?? '', array( 'editors', 'members', 'verified' ), true ) ? $in['who_creates'] : 'members',
			'max_pages'   => max( 1, min( 100, (int) ( $in['max_pages'] ?? 5 ) ) ),
			'reserved'    => implode( "\n", self::lines( (string) ( $in['reserved'] ?? '' ) ) ),
			'blocked'     => implode( "\n", self::lines( (string) ( $in['blocked'] ?? '' ) ) ),
			'check_sites' => empty( $in['check_sites'] ) ? 0 : 1,
			'shorteners'  => empty( $in['shorteners'] ) ? 0 : 1,
		);
	}

	public static function lines( string $text ): array {
		return array_values( array_unique( array_filter( array_map( static fn( $l ) => strtolower( trim( sanitize_text_field( $l ) ) ), preg_split( '/[\r\n,]+/', $text ) ) ) ) );
	}

	/** Smart-ID verified, when AstraVita ID is installed. Without it nobody counts as verified. */
	public static function is_verified( int $user_id ): bool {
		return $user_id > 0 && function_exists( 'avid_is_verified_adult' ) && avid_is_verified_adult( $user_id );
	}

	/** Same rule as in AstraVita Vote: kids accounts, and members limited by AstraVita ID, only read. */
	public static function may_write( int $user_id ): bool {
		if ( $user_id < 1 ) {
			return false;
		}
		if ( class_exists( 'AVID_Kids' ) && AVID_Kids::is_kid( $user_id ) ) {
			return false;
		}
		if ( class_exists( 'AVID_Content_Gate' ) && AVID_Settings::get( 'verified_only_content' ) && AVID_Content_Gate::limited( $user_id ) ) {
			return false;
		}
		return (bool) apply_filters( 'avl_may_write', true, $user_id );
	}

	public static function is_editor( int $user_id ): bool {
		return $user_id > 0 && user_can( $user_id, 'edit_others_posts' );
	}

	public static function may_create( int $user_id ): bool {
		if ( self::is_editor( $user_id ) ) {
			return true;
		}
		$who = self::get( 'who_creates' );
		return self::may_write( $user_id ) && ( 'members' === $who || ( 'verified' === $who && self::is_verified( $user_id ) ) );
	}

	/** "Jānis Bērziņš" → "janis-berzins". Only letters that also work in name.astravita.pro. */
	public static function clean_name( string $name ): string {
		$name = strtolower( remove_accents( ltrim( trim( $name ), '@' ) ) );
		return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', $name ), '-' );
	}

	/** Why this name cannot be used, or '' when it is free for this member. */
	public static function name_problem( string $name, int $user_id, int $page_id = 0 ): string {
		if ( ! preg_match( '/^[a-z0-9](?:[a-z0-9-]{1,28})[a-z0-9]$/', $name ) ) {
			return __( 'Use 3 to 30 letters, numbers or dashes.', 'astravita-links' );
		}
		$page = AVL_Store::by_name( $name );
		if ( $page && $page->id !== $page_id ) {
			return __( 'This name is already taken.', 'astravita-links' );
		}
		if ( $page || self::is_editor( $user_id ) ) {
			return '';
		}
		// An old name still leads to its page, and the name of a deleted page is kept for its owner for some time.
		$held = AVL_Store::held( $name );
		if ( $held ) {
			return $held->user_id === $user_id ? '' : __( 'This name is already taken.', 'astravita-links' );
		}
		if ( in_array( $name, apply_filters( 'avl_reserved_names', array_merge( self::RESERVED, self::lines( (string) self::get( 'reserved' ) ) ) ), true ) ) {
			return __( 'This name is reserved. If it is yours, write to us.', 'astravita-links' );
		}
		// A member's username is kept for that member.
		foreach ( array( get_user_by( 'slug', $name ), get_user_by( 'login', $name ) ) as $user ) {
			if ( $user && $user->ID !== $user_id ) {
				return __( 'This is the username of another member.', 'astravita-links' );
			}
		}
		// name.astravita.pro is kept for the owner of that site.
		$site = self::site_called( $name );
		if ( $site ) {
			switch_to_blog( $site );
			$own = user_can( $user_id, 'manage_options' );
			restore_current_blog();
			if ( ! $own ) {
				return __( 'This is the name of another member\'s site.', 'astravita-links' );
			}
		}
		return '';
	}

	private static function site_called( string $name ): int {
		if ( ! is_multisite() ) {
			return 0;
		}
		$net = get_network();
		return is_subdomain_install()
			? (int) get_blog_id_from_url( $name . '.' . preg_replace( '/^www\./', '', $net->domain ), $net->path )
			: (int) get_blog_id_from_url( $net->domain, $net->path . $name . '/' );
	}
}
