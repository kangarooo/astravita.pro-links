<?php
defined( 'ABSPATH' ) || exit;

/** REST: /wp-json/astravita/v1/link-pages… */
final class AVL_Rest {

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		$ns     = 'astravita/v1';
		$member = static fn() => is_user_logged_in() ? true : new WP_Error( 'avl_login', __( 'Log in first.', 'astravita-links' ), array( 'status' => 401 ) );
		$own    = static function ( WP_REST_Request $r ) use ( $member ) {
			$ok = $member();
			if ( true !== $ok ) {
				return $ok;
			}
			$page = AVL_Store::get( (int) $r['id'] );
			return $page && self::may_edit( $page ) ? true : new WP_Error( 'avl_own', __( 'This is not your page.', 'astravita-links' ), array( 'status' => 403 ) );
		};
		$id = '/link-pages/(?P<id>\d+)';
		register_rest_route( $ns, '/link-pages', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'create' ), 'permission_callback' => $member ) );
		register_rest_route( $ns, '/link-pages/name', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'name' ), 'permission_callback' => $member ) );
		register_rest_route( $ns, '/link-pages/preview', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'preview' ), 'permission_callback' => $member ) );
		register_rest_route(
			$ns,
			$id,
			array(
				array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'change' ), 'permission_callback' => $own ),
				array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'delete' ), 'permission_callback' => $own ),
			)
		);
		register_rest_route(
			$ns,
			$id . '/picture',
			array(
				array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'picture' ), 'permission_callback' => $own ),
				array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'no_picture' ), 'permission_callback' => $own ),
			)
		);
		register_rest_route( $ns, $id . '/hit', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'hit' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( $ns, $id . '/report', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'report' ), 'permission_callback' => '__return_true' ) );
	}

	/** The owner while allowed to write, and editors. */
	public static function may_edit( object $page ): bool {
		$me = get_current_user_id();
		return AVL_Settings::is_editor( $me ) || ( $page->user_id === $me && AVL_Settings::may_write( $me ) );
	}

	private static function error( string $code, string $text, int $status = 400, array $more = array() ): WP_Error {
		return new WP_Error( $code, $text, array( 'status' => $status ) + $more );
	}

	/** Everything the member typed, cleaned. */
	private static function clean( WP_REST_Request $r, int $owner, ?object $old ) {
		$name    = AVL_Settings::clean_name( self::text( $r, 'name' ) );
		$problem = AVL_Settings::name_problem( $name, get_current_user_id(), $old->id ?? 0 );
		if ( '' !== $problem ) {
			return self::error( 'avl_name', $problem, 400, array( 'field' => 'name' ) );
		}
		$blocks = AVL_Blocks::clean( $r['blocks'], $from );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		$bad = AVL_Safety::first_bad( $blocks );
		if ( null !== $bad ) {
			return self::error( 'avl_danger', __( 'This website is known for viruses or scams, so it cannot be linked. If the website is yours, check it for a hack.', 'astravita-links' ), 400, array( 'row' => $from[ $bad ] ) );
		}
		$group = absint( $r['group_id'] );
		if ( $group && ( ! $old || $old->group_id !== $group ) && ! AVL_BuddyPress::runs_group( $owner, $group ) ) {
			return self::error( 'avl_group', __( 'Only an administrator of the group can connect a page to it.', 'astravita-links' ), 403 );
		}
		$pick  = static fn( $value, array $from, string $else ) => in_array( $value, $from, true ) ? $value : $else;
		$color = strtolower( self::text( $r, 'color' ) );
		return array(
			'name'       => $name,
			'title'      => mb_substr( sanitize_text_field( self::text( $r, 'title' ) ), 0, 80 ),
			'about'      => mb_substr( sanitize_textarea_field( self::text( $r, 'about' ) ), 0, 300 ),
			'kind'       => $pick( $r['kind'], AVL_Store::KINDS, 'person' ),
			'look'       => $pick( $r['look'], AVL_Store::LOOKS, 'night' ),
			'shape'      => $pick( $r['shape'], array( 'round', 'soft', 'square' ), 'round' ),
			'color'      => preg_match( '/^#[0-9a-f]{6}$/', $color ) ? $color : '',
			'group_id'   => $group,
			'on_profile' => empty( $r['on_profile'] ) ? 0 : 1,
			'connect'    => empty( $r['connect'] ) ? 0 : 1,
			'moving'     => empty( $r['moving'] ) ? 0 : 1,
			// A page switched off by a moderator stays off.
			'status'     => $old && 'blocked' === $old->status ? 'blocked' : $pick( $r['status'], array( 'live', 'draft' ), 'live' ),
			'blocks'     => $blocks,
		);
	}

	private static function text( WP_REST_Request $r, string $key ): string {
		return is_scalar( $r[ $key ] ) ? (string) $r[ $key ] : '';
	}

	public static function create( WP_REST_Request $r ) {
		$me = get_current_user_id();
		if ( ! AVL_Settings::may_create( $me ) ) {
			return self::error( 'avl_may', __( 'Your account cannot make link pages yet.', 'astravita-links' ), 403 );
		}
		if ( ! AVL_Settings::is_editor( $me ) && count( AVL_Store::of_user( $me ) ) >= AVL_Settings::get( 'max_pages' ) ) {
			/* translators: %d: number */
			return self::error( 'avl_max', sprintf( __( 'You can have up to %d pages.', 'astravita-links' ), AVL_Settings::get( 'max_pages' ) ), 403 );
		}
		$data = self::clean( $r, $me, null );
		return is_wp_error( $data ) ? $data : self::saved( AVL_Store::save( $data + array( 'user_id' => $me ) ), $r );
	}

	public static function change( WP_REST_Request $r ) {
		$old = AVL_Store::get( (int) $r['id'] );
		if ( '' !== self::text( $r, 'version' ) && self::text( $r, 'version' ) !== AVL_Editor::version( $old ) ) {
			return self::error( 'avl_newer', __( 'This page was changed in another window. Reload to see the newest version. Your changes here are not saved.', 'astravita-links' ), 409 );
		}
		$data = self::clean( $r, $old->user_id, $old );
		return is_wp_error( $data ) ? $data : self::saved( AVL_Store::save( $data, $old->id ), $r );
	}

	private static function saved( int|false $id, WP_REST_Request $r ) {
		if ( ! $id ) {
			return self::error( 'avl_name', __( 'This name is already taken.', 'astravita-links' ), 409, array( 'field' => 'name' ) );
		}
		$page = AVL_Store::get( $id );
		if ( ! empty( $r['share'] ) ) {
			AVL_BuddyPress::post_to_feed( $page );
		}
		return AVL_Editor::data( $page );
	}

	public static function delete( WP_REST_Request $r ) {
		AVL_Store::delete( (int) $r['id'] );
		return array( 'deleted' => true );
	}

	public static function name( WP_REST_Request $r ) {
		$name    = AVL_Settings::clean_name( self::text( $r, 'name' ) );
		$problem = AVL_Settings::name_problem( $name, get_current_user_id(), absint( $r['page'] ) );
		return array( 'name' => $name, 'problem' => $problem );
	}

	/** The page as it would look. Rows that are not finished yet are left out. */
	public static function preview( WP_REST_Request $r ) {
		$rows = array();
		foreach ( array_slice( (array) $r['blocks'], 0, AVL_Settings::MAX_BLOCKS ) as $row ) {
			$one = AVL_Blocks::clean( array( $row ) );
			if ( ! is_wp_error( $one ) ) {
				array_push( $rows, ...$one );
			}
		}
		$old   = AVL_Store::get( absint( $r['page'] ) );
		$mine  = $old && self::may_edit( $old );
		$color = strtolower( self::text( $r, 'color' ) );
		$group = absint( $r['group_id'] );
		$owner = $mine ? $old->user_id : get_current_user_id();
		return array(
			'html' => AVL_Page::html(
				(object) array(
					'id'       => 0,
					'user_id'  => $owner,
					'group_id' => $group && AVL_BuddyPress::runs_group( $owner, $group ) ? $group : 0,
					'name'     => AVL_Settings::clean_name( self::text( $r, 'name' ) ) ?: 'name',
					'title'    => mb_substr( sanitize_text_field( self::text( $r, 'title' ) ), 0, 80 ),
					'about'    => mb_substr( sanitize_textarea_field( self::text( $r, 'about' ) ), 0, 300 ),
					'kind'     => in_array( $r['kind'], AVL_Store::KINDS, true ) ? $r['kind'] : 'person',
					'look'     => in_array( $r['look'], AVL_Store::LOOKS, true ) ? $r['look'] : 'night',
					'shape'    => in_array( $r['shape'], array( 'round', 'soft', 'square' ), true ) ? $r['shape'] : 'round',
					'color'    => preg_match( '/^#[0-9a-f]{6}$/', $color ) ? $color : '',
					'picture'  => $mine ? $old->picture : '',
					'blocks'   => $rows,
					'moving'   => 0,
					'connect'  => empty( $r['connect'] ) ? 0 : 1,
					'on_profile' => empty( $r['on_profile'] ) ? 0 : 1,
				),
				true
			),
		);
	}

	public static function picture( WP_REST_Request $r ) {
		$file = $r->get_file_params()['picture'] ?? null;
		if ( ! $file || ! is_string( $file['tmp_name'] ) || ! empty( $file['error'] ) || ! is_uploaded_file( $file['tmp_name'] ) || $file['size'] > 8 * MB_IN_BYTES ) {
			return self::error( 'avl_picture', __( 'The picture did not arrive. It can be up to 8 MB.', 'astravita-links' ) );
		}
		$ok = AVL_Store::save_picture( AVL_Store::get( (int) $r['id'] ), $file['tmp_name'] );
		return is_wp_error( $ok ) ? $ok : AVL_Editor::data( AVL_Store::get( (int) $r['id'] ) );
	}

	public static function no_picture( WP_REST_Request $r ) {
		$page = AVL_Store::get( (int) $r['id'] );
		AVL_Store::delete_picture( $page->picture );
		AVL_Store::save( array( 'picture' => '' ), $page->id );
		return AVL_Editor::data( AVL_Store::get( $page->id ) );
	}

	/** Counts a view or an opened link. */
	public static function hit( WP_REST_Request $r ) {
		$page  = AVL_Store::get( (int) $r['id'] );
		$link  = self::text( $r, 'link' );
		$agent = (string) $r->get_header( 'user_agent' );
		if ( AVL_Store::is_public( $page ) && '' !== $agent && ! preg_match( '/bot|crawl|spider|slurp|preview|headless|lighthouse|curl|wget|python/i', $agent )
			&& ( '' === $link || in_array( $link, wp_list_pluck( $page->blocks, 'id' ), true ) ) ) {
			AVL_Store::count( $page->id, $link );
		}
		return new WP_REST_Response( null, 204 );
	}

	public static function report( WP_REST_Request $r ) {
		$page = AVL_Store::get( (int) $r['id'] );
		$text = mb_substr( sanitize_textarea_field( self::text( $r, 'text' ) ), 0, 500 );
		if ( ! AVL_Store::is_public( $page ) || '' === $text ) {
			return self::error( 'avl_report', __( 'Write what is wrong.', 'astravita-links' ) );
		}
		// Five reports an hour from one address. The address itself is not stored.
		$key  = 'avl_r_' . substr( wp_hash( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ), 0, 20 ); // phpcs:ignore
		$sent = (int) get_transient( $key );
		if ( $sent >= 5 ) {
			return self::error( 'avl_slow', __( 'Too many reports. Try again later.', 'astravita-links' ), 429 );
		}
		set_transient( $key, $sent + 1, HOUR_IN_SECONDS );
		self::add_report( $page, $text );
		return array( 'ok' => true );
	}

	/** Writes the report down. The first one for a page is also emailed. */
	public static function add_report( object $page, string $text ): void {
		AVL_Store::report( $page->id, $text );
		if ( 0 === $page->reports ) {
			/* translators: 1: address of the page, 2: text of the report, 3: address where it is checked */
			wp_mail( get_option( 'admin_email' ), __( 'A link page was reported', 'astravita-links' ), sprintf( __( "Page: %1\$s\nReason: %2\$s\nCheck it: %3\$s", 'astravita-links' ), AVL_Page::url( $page ), $text, admin_url( 'admin.php?page=avl-pages' ) ) );
		}
	}
}
