<?php
defined( 'ABSPATH' ) || exit;

/** Link pages and their numbers. One name belongs to one page: the database refuses a second one. */
final class AVL_Store {

	const DB    = '1';
	const KINDS = array( 'person', 'group', 'project', 'party', 'ngo', 'business', 'event', 'other' );
	const LOOKS = array( 'night', 'josta', 'birch', 'amber', 'sea', 'rye' );

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'maybe_install' ), 20 );
		add_action( 'deleted_user', array( __CLASS__, 'delete_user' ) );
		add_action( 'wpmu_delete_user', array( __CLASS__, 'delete_user' ) );
		add_action( 'avl_daily', array( __CLASS__, 'forget_old_numbers' ) );
	}

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'avl_' . $name;
	}

	public static function maybe_install(): void {
		if ( self::DB === get_option( 'avl_db' ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table( 'pages' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(30) NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			group_id bigint(20) unsigned NOT NULL DEFAULT 0,
			kind varchar(12) NOT NULL DEFAULT 'person',
			status varchar(12) NOT NULL DEFAULT 'live',
			title varchar(190) NOT NULL DEFAULT '',
			about varchar(500) NOT NULL DEFAULT '',
			picture varchar(190) NOT NULL DEFAULT '',
			look varchar(12) NOT NULL DEFAULT 'night',
			color varchar(7) NOT NULL DEFAULT '',
			shape varchar(12) NOT NULL DEFAULT 'round',
			on_profile tinyint(1) NOT NULL DEFAULT 1,
			blocks longtext NOT NULL,
			reports int(10) unsigned NOT NULL DEFAULT 0,
			report_text text NOT NULL,
			created datetime NOT NULL,
			updated datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY one_name (name),
			KEY user_id (user_id),
			KEY group_id (group_id)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::table( 'numbers' ) . " (
			page_id bigint(20) unsigned NOT NULL,
			link char(8) NOT NULL DEFAULT '',
			day date NOT NULL,
			n int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (page_id,link,day)
		) $c;" );

		if ( ! wp_next_scheduled( 'avl_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'avl_daily' );
		}
		if ( ! get_option( 'avl_page' ) ) {
			$page = get_page_by_path( 'links' );
			$id   = $page ? $page->ID : wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_name'    => 'links',
					'post_title'   => __( 'Link pages', 'astravita-links' ),
					'post_content' => '<!-- wp:shortcode -->[astravita_links]<!-- /wp:shortcode -->',
				)
			);
			update_option( 'avl_page', (int) $id );
		}
		flush_rewrite_rules( false );
		update_option( 'avl_db', self::DB );
	}

	private static function row( ?object $r ): ?object {
		if ( ! $r ) {
			return null;
		}
		foreach ( array( 'id', 'user_id', 'group_id', 'on_profile', 'reports' ) as $k ) {
			$r->$k = (int) $r->$k;
		}
		$r->blocks = json_decode( $r->blocks, true ) ?: array();
		return $r;
	}

	public static function get( int $id ): ?object {
		global $wpdb;
		return self::row( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'pages' ) . ' WHERE id = %d', $id ) ) );
	}

	public static function by_name( string $name ): ?object {
		global $wpdb;
		return self::row( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'pages' ) . ' WHERE name = %s', $name ) ) );
	}

	/** Every page of one member, for the member. */
	public static function of_user( int $user_id ): array {
		global $wpdb;
		return array_map( array( __CLASS__, 'row' ), $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'pages' ) . ' WHERE user_id = %d ORDER BY id', $user_id ) ) );
	}

	/** Pages of one member that everybody may see on the profile. */
	public static function on_profile( int $user_id ): array {
		return self::is_active_user( $user_id ) ? array_values( array_filter( self::of_user( $user_id ), static fn( $p ) => 'live' === $p->status && $p->on_profile ) ) : array();
	}

	public static function of_group( int $group_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'pages' ) . " WHERE group_id = %d AND status = 'live' ORDER BY id", $group_id ) );
		return array_values( array_filter( array_map( array( __CLASS__, 'row' ), $rows ), array( __CLASS__, 'is_public' ) ) );
	}

	/** Pages of members marked as spam disappear together with the member. */
	public static function is_public( ?object $page ): bool {
		return $page && 'live' === $page->status && self::is_active_user( $page->user_id );
	}

	private static function is_active_user( int $user_id ): bool {
		$user = get_userdata( $user_id );
		return $user && empty( $user->user_status ) && empty( $user->spam ) && empty( $user->deleted );
	}

	/** Adds or changes a page. False when the name was taken in the meantime. */
	public static function save( array $data, int $id = 0 ): int|false {
		global $wpdb;
		$data['updated'] = current_time( 'mysql', true );
		if ( isset( $data['blocks'] ) ) {
			$data['blocks'] = wp_json_encode( $data['blocks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}
		$was = $wpdb->suppress_errors();
		if ( $id ) {
			$old = self::get( $id );
			$ok  = false !== $wpdb->update( self::table( 'pages' ), $data, array( 'id' => $id ) );
		} else {
			$old = null;
			$ok  = (bool) $wpdb->insert( self::table( 'pages' ), $data + array( 'created' => $data['updated'], 'report_text' => '', 'blocks' => '[]' ) );
			$id  = (int) $wpdb->insert_id;
		}
		$wpdb->suppress_errors( $was );
		if ( ! $ok ) {
			return false;
		}
		$page = self::get( $id );
		self::forget_cached( $page );
		if ( $old && $old->name !== $page->name ) {
			self::forget_cached( $old );
		}
		do_action( 'avl_page_saved', $page );
		return $id;
	}

	private static function forget_cached( object $page ): void {
		do_action( 'litespeed_purge_url', AVL_Page::url( $page ) );
	}

	public static function delete( int $id ): void {
		global $wpdb;
		$page = self::get( $id );
		if ( ! $page ) {
			return;
		}
		self::delete_picture( $page->picture );
		$wpdb->delete( self::table( 'pages' ), array( 'id' => $id ) );
		$wpdb->delete( self::table( 'numbers' ), array( 'page_id' => $id ) );
		self::forget_cached( $page );
		do_action( 'avl_page_deleted', $page );
	}

	public static function delete_user( $user_id ): void {
		foreach ( self::of_user( (int) $user_id ) as $page ) {
			self::delete( $page->id );
		}
	}

	/* Pictures: square, re-saved by WordPress, so hidden data such as the place of the photo is dropped. */

	public static function picture_dir(): array {
		$up = wp_upload_dir( null, false );
		return array( $up['basedir'] . '/astravita-links', $up['baseurl'] . '/astravita-links' );
	}

	public static function save_picture( object $page, string $file ) {
		$type = wp_get_image_mime( $file );
		if ( ! in_array( $type, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return new WP_Error( 'avl_picture', __( 'Use a JPG, PNG or WebP picture.', 'astravita-links' ), array( 'status' => 400 ) );
		}
		$size = getimagesize( $file );
		if ( ! $size || $size[0] * $size[1] > 40000000 ) {
			return new WP_Error( 'avl_picture', __( 'This picture is too large.', 'astravita-links' ), array( 'status' => 400 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$image = wp_get_image_editor( $file, array( 'mime_type' => $type ) );
		if ( is_wp_error( $image ) ) {
			$image->add_data( array( 'status' => 500 ) );
			return $image;
		}
		$image->maybe_exif_rotate();
		$now  = $image->get_size();
		$side = min( $now['width'], $now['height'] );
		$image->crop( (int) ( ( $now['width'] - $side ) / 2 ), (int) ( ( $now['height'] - $side ) / 2 ), $side, $side, min( 480, $side ), min( 480, $side ) );
		list( $dir ) = self::picture_dir();
		wp_mkdir_p( $dir );
		$saved = $image->save( $dir . '/' . bin2hex( random_bytes( 12 ) ) . ( 'image/png' === $type ? '.png' : ( 'image/webp' === $type ? '.webp' : '.jpg' ) ), $type );
		if ( is_wp_error( $saved ) ) {
			$saved->add_data( array( 'status' => 500 ) );
			return $saved;
		}
		self::delete_picture( $page->picture );
		self::save( array( 'picture' => $saved['file'] ), $page->id );
		return true;
	}

	public static function delete_picture( string $file ): void {
		if ( '' !== $file ) {
			wp_delete_file( self::picture_dir()[0] . '/' . basename( $file ) );
		}
	}

	/* Numbers: only totals for each day. Nothing about the visitor is stored. */

	public static function count( int $page_id, string $link = '' ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . self::table( 'numbers' ) . ' (page_id,link,day,n) VALUES (%d,%s,%s,1) ON DUPLICATE KEY UPDATE n = n + 1', $page_id, $link, wp_date( 'Y-m-d' ) ) );
	}

	/** Last 30 days: '' = views, link id = opened. */
	public static function numbers( int $page_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT link, SUM(n) AS n FROM ' . self::table( 'numbers' ) . ' WHERE page_id = %d AND day > %s GROUP BY link', $page_id, wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ) ) );
		return array_map( 'intval', wp_list_pluck( $rows, 'n', 'link' ) );
	}

	public static function forget_old_numbers(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table( 'numbers' ) . ' WHERE day < %s', wp_date( 'Y-m-d', time() - 400 * DAY_IN_SECONDS ) ) );
	}

	public static function report( int $id, string $text ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table( 'pages' ) . " SET reports = reports + 1, report_text = LEFT(CONCAT(%s, '\n', report_text), 3000) WHERE id = %d", $text, $id ) );
	}

	/** Reported or switched off, for editors. */
	public static function queue(): array {
		global $wpdb;
		return array_map( array( __CLASS__, 'row' ), $wpdb->get_results( 'SELECT * FROM ' . self::table( 'pages' ) . " WHERE reports > 0 OR status = 'blocked' ORDER BY reports DESC, id DESC LIMIT 200" ) );
	}

	public static function newest( int $offset = 0 ): array {
		global $wpdb;
		return array_map( array( __CLASS__, 'row' ), $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'pages' ) . ' ORDER BY id DESC LIMIT 50 OFFSET %d', $offset ) ) );
	}
}
