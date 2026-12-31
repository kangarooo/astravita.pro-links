<?php
defined( 'ABSPATH' ) || exit;

/** /links/ — [astravita_links]. Explains link pages to visitors; members make and change theirs. */
final class AVL_Editor {

	public static function init(): void {
		add_shortcode( 'astravita_links', array( __CLASS__, 'show' ) );
		add_action( 'template_redirect', array( __CLASS__, 'old_address' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'no_cache_for_members' ) );
	}

	public static function url(): string {
		$id = (int) get_option( 'avl_page' );
		return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : home_url( '/' );
	}

	/** /links-2/ was the same page a second time. */
	public static function old_address(): void {
		global $wp;
		$id = (int) get_option( 'avl_page' );
		if ( 'links-2' === trim( (string) $wp->request, '/' ) && ! is_page( $id ?: -1 ) && $id && 'publish' === get_post_status( $id ) ) {
			wp_safe_redirect( self::url(), 301 );
			exit;
		}
	}

	/** The page of a logged-in member holds a personal key, so page caches must not store it. */
	public static function no_cache_for_members(): void {
		if ( is_user_logged_in() && is_page( (int) get_option( 'avl_page' ) ) ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			do_action( 'litespeed_control_set_nocache', 'astravita links' );
			nocache_headers();
		}
	}

	public static function kinds(): array {
		return array(
			'person'   => __( 'Person', 'astravita-links' ),
			'group'    => __( 'Group', 'astravita-links' ),
			'project'  => __( 'Project', 'astravita-links' ),
			'party'    => __( 'Party', 'astravita-links' ),
			'ngo'      => __( 'NGO', 'astravita-links' ),
			'business' => __( 'Business', 'astravita-links' ),
			'event'    => __( 'Event', 'astravita-links' ),
			'other'    => __( 'Other', 'astravita-links' ),
		);
	}

	private static function looks(): array {
		return array(
			'night' => __( 'Night sky', 'astravita-links' ),
			'josta' => __( 'Woven belt', 'astravita-links' ),
			'birch' => __( 'Birch', 'astravita-links' ),
			'amber' => __( 'Amber', 'astravita-links' ),
			'sea'   => __( 'Baltic Sea', 'astravita-links' ),
			'rye'   => __( 'Rye field', 'astravita-links' ),
		);
	}

	/** Changes whenever something the member can edit changes. */
	public static function version( object $p ): string {
		return substr( md5( (string) wp_json_encode( array( $p->name, $p->title, $p->about, $p->kind, $p->look, $p->shape, $p->color, $p->group_id, $p->on_profile, $p->connect, $p->moving, $p->status, $p->picture, $p->blocks ) ) ), 0, 12 );
	}

	/** One page for the editor. */
	public static function data( object $page ): array {
		$n      = AVL_Store::numbers( $page->id );
		$blocks = array();
		foreach ( $page->blocks as $b ) {
			foreach ( array( 'from', 'to' ) as $k ) {
				if ( isset( $b[ $k ] ) ) {
					$b[ $k ] = $b[ $k ] ? wp_date( 'Y-m-d\TH:i', $b[ $k ] ) : '';
				}
			}
			if ( isset( $b['url'] ) ) {
				$b['url'] = preg_replace( '/^(mailto|tel):/', '', $b['url'] );
			}
			$b['opened'] = $n[ $b['id'] ] ?? 0;
			$blocks[]    = $b;
		}
		return array(
			'id'         => $page->id,
			'name'       => $page->name,
			'title'      => $page->title,
			'about'      => $page->about,
			'kind'       => $page->kind,
			'look'       => $page->look,
			'shape'      => $page->shape,
			'color'      => $page->color,
			'group_id'   => $page->group_id,
			'on_profile' => (bool) $page->on_profile,
			'connect'    => (bool) $page->connect,
			'moving'     => (bool) $page->moving,
			'version'    => self::version( $page ),
			'days'       => AVL_Store::views_by_day( $page->id ),
			'status'     => $page->status,
			'has_pic'    => '' !== $page->picture,
			'url'        => AVL_Page::url( $page ),
			'views'      => $n[''] ?? 0,
			'opened'     => array_sum( $n ) - ( $n[''] ?? 0 ),
			'blocks'     => $blocks,
		);
	}

	public static function show(): string {
		$me = get_current_user_id();
		wp_enqueue_style( 'avl', AVL_URL . 'assets/editor.css', array(), AVL_VERSION );
		if ( ! $me ) {
			return self::explain();
		}
		$pages = AVL_Store::of_user( $me );
		$asked = isset( $_GET['page_name'] ) ? AVL_Store::by_name( AVL_Settings::clean_name( sanitize_text_field( wp_unslash( $_GET['page_name'] ) ) ) ) : null; // phpcs:ignore -- read only.
		if ( $asked && $asked->user_id !== $me && AVL_Settings::is_editor( $me ) ) {
			$pages = array( $asked ); // An editor helps a member.
		}
		if ( ! $pages && ! AVL_Settings::may_create( $me ) ) {
			return '<div class="avl"><p>' . esc_html__( 'Your account cannot make link pages yet.', 'astravita-links' ) . '</p></div>';
		}
		wp_enqueue_script( 'avl-qr', AVL_URL . 'assets/qrcode.js', array(), AVL_VERSION, true );
		wp_enqueue_script( 'avl', AVL_URL . 'assets/editor.js', array( 'avl-qr' ), AVL_VERSION, true );
		$user = wp_get_current_user();
		$cfg  = array(
			'rest'      => esc_url_raw( rest_url( 'astravita/v1/link-pages' ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'base'      => preg_replace( '#^https?://#', '', home_url( '/@' ) ),
			'pages'     => array_map( array( __CLASS__, 'data' ), $pages ),
			'open'      => $asked && in_array( $asked->id, wp_list_pluck( $pages, 'id' ), true ) ? $asked->id : 0,
			'may'       => AVL_Settings::may_create( $me ),
			'max'       => AVL_Settings::is_editor( $me ) ? 1000 : (int) AVL_Settings::get( 'max_pages' ),
			'suggest'   => AVL_Settings::clean_name( $user->user_nicename ),
			'title'     => $user->display_name,
			'kinds'     => self::kinds(),
			'looks'     => self::looks(),
			'groups'    => AVL_BuddyPress::groups_run_by( $me ),
			'bp'        => AVL_BuddyPress::on(),
			'feed'      => AVL_BuddyPress::has_feed(),
			'maxBlocks' => AVL_Settings::MAX_BLOCKS,
			't'         => self::texts(),
		);
		wp_add_inline_script( 'avl', 'window.avlCfg=' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
		return '<div class="avl alignwide" id="avl"><noscript>' . esc_html__( 'Switch on JavaScript to make a link page.', 'astravita-links' ) . '</noscript></div>';
	}

	private static function explain(): string {
		$steps = array(
			__( 'Choose a name. Your page gets a short address that is easy to say and print.', 'astravita-links' ),
			__( 'Add your links, videos, music and contacts, and choose how the page looks.', 'astravita-links' ),
			__( 'Put the address or the QR code on your social networks, posters and business cards.', 'astravita-links' ),
		);
		$out = '<div class="avl avl-explain"><p class="avl-lead">' . esc_html__( 'One short address with everything you want to show: for a person, a group, a project, a party, an NGO or a business.', 'astravita-links' ) . '</p>'
			. '<p class="avl-sample">' . esc_html( preg_replace( '#^https?://#', '', home_url( '/@' ) ) ) . '<b>' . esc_html__( 'yourname', 'astravita-links' ) . '</b></p><ol>';
		foreach ( $steps as $s ) {
			$out .= '<li>' . esc_html( $s ) . '</li>';
		}
		$out .= '</ol><p>' . esc_html__( 'It is free. The page has no tracking cookies, always shows where a link leads, and you can download your links at any time.', 'astravita-links' ) . '</p><p class="avl-do"><a class="avl-btn avl-btn--main" href="' . esc_url( wp_login_url( self::url() ) ) . '">' . esc_html__( 'Log in and make a page', 'astravita-links' ) . '</a>';
		if ( get_option( 'users_can_register' ) || is_multisite() ) {
			$out .= ' <a class="avl-btn" href="' . esc_url( wp_registration_url() ) . '">' . esc_html__( 'Join', 'astravita-links' ) . '</a>';
		}
		return $out . '</p></div>';
	}

	private static function texts(): array {
		return array(
			'new'        => __( 'New page', 'astravita-links' ),
			'first'      => __( 'Make your first link page', 'astravita-links' ),
			'yours'      => __( 'Your link pages', 'astravita-links' ),
			'change'     => __( 'Edit', 'astravita-links' ),
			'open'       => __( 'Open page', 'astravita-links' ),
			'copy'       => __( 'Copy address', 'astravita-links' ),
			'copied'     => __( 'Copied', 'astravita-links' ),
			'qr'         => __( 'QR code', 'astravita-links' ),
			'qrSave'     => __( 'Save QR code (SVG)', 'astravita-links' ),
			'back'       => __( 'All pages', 'astravita-links' ),
			/* translators: 1: views, 2: opened links */
			'numbers'    => __( 'Last 30 days: %1$s views, %2$s links opened', 'astravita-links' ),
			/* translators: %s: number */
			'opened'     => __( 'Opened %s times in 30 days', 'astravita-links' ),
			'draft'      => __( 'Hidden', 'astravita-links' ),
			'blocked'    => __( 'Switched off by a moderator', 'astravita-links' ),
			'name'       => __( 'Address', 'astravita-links' ),
			'free'       => __( 'This name is free.', 'astravita-links' ),
			'title'      => __( 'Name on the page', 'astravita-links' ),
			'about'      => __( 'About, in one or two sentences', 'astravita-links' ),
			'kind'       => __( 'This page is for', 'astravita-links' ),
			'picture'    => __( 'Picture', 'astravita-links' ),
			'pictureOwn' => __( 'Without a picture here, the picture of your profile or group is used.', 'astravita-links' ),
			'pictureDel' => __( 'Remove picture', 'astravita-links' ),
			'links'      => __( 'Links', 'astravita-links' ),
			'link'       => __( 'Link', 'astravita-links' ),
			'icon'       => __( 'Social network', 'astravita-links' ),
			'head'       => __( 'Heading', 'astravita-links' ),
			'text'       => __( 'Text', 'astravita-links' ),
			'embed'      => __( 'Video or music', 'astravita-links' ),
			'add'        => __( 'Add:', 'astravita-links' ),
			'paste'      => __( 'Paste many links', 'astravita-links' ),
			'pasteHelp'  => __( 'One link on each line. You can write a name before it: My shop https://example.com', 'astravita-links' ),
			'pasteAdd'   => __( 'Add these links', 'astravita-links' ),
			'label'      => __( 'Text on the link', 'astravita-links' ),
			'url'        => __( 'Web address, email or phone', 'astravita-links' ),
			'urlEmbed'   => __( 'YouTube, Vimeo or Spotify link', 'astravita-links' ),
			'more'       => __( 'More', 'astravita-links' ),
			'note'       => __( 'Small text under it', 'astravita-links' ),
			'star'       => __( 'Make this link stand out', 'astravita-links' ),
			'from'       => __( 'Show from', 'astravita-links' ),
			'to'         => __( 'Show until', 'astravita-links' ),
			'up'         => __( 'Move up', 'astravita-links' ),
			'down'       => __( 'Move down', 'astravita-links' ),
			'drag'       => __( 'Drag to move', 'astravita-links' ),
			'remove'     => __( 'Remove', 'astravita-links' ),
			'looks'      => __( 'Look', 'astravita-links' ),
			'shape'      => __( 'Shape of the links', 'astravita-links' ),
			'round'      => __( 'Round', 'astravita-links' ),
			'soft'       => __( 'Soft', 'astravita-links' ),
			'square'     => __( 'Square', 'astravita-links' ),
			'color'      => __( 'Own colour for the links that stand out', 'astravita-links' ),
			'where'      => __( 'Where it shows', 'astravita-links' ),
			'live'       => __( 'Everyone can open the page', 'astravita-links' ),
			'onProfile'  => __( 'Show the page and its links on my AstraVita profile', 'astravita-links' ),
			'group'      => __( 'Show in the group', 'astravita-links' ),
			'noGroup'    => __( 'No group', 'astravita-links' ),
			'share'      => __( 'Tell about it in the feed now', 'astravita-links' ),
			'save'       => __( 'Save', 'astravita-links' ),
			'saving'     => __( 'Saving…', 'astravita-links' ),
			'saved'      => __( 'Saved. Your page is ready:', 'astravita-links' ),
			'savedDraft' => __( 'Saved. The page is hidden, only you see it here.', 'astravita-links' ),
			'delete'     => __( 'Delete page', 'astravita-links' ),
			'sure'       => __( 'Delete this page and its numbers? This cannot be undone. The address stops working and is kept for you for 90 days.', 'astravita-links' ),
			'leave'      => __( 'Leave without saving?', 'astravita-links' ),
			'download'   => __( 'Download my links', 'astravita-links' ),
			'restore'    => __( 'Fill in from a downloaded file', 'astravita-links' ),
			'restoreBad' => __( 'This is not a file downloaded from here.', 'astravita-links' ),
			'connect'    => __( 'Add a button to my AstraVita profile or group', 'astravita-links' ),
			'moving'     => __( 'Moving background', 'astravita-links' ),
			'oldName'    => __( 'The old address will lead here too.', 'astravita-links' ),
			'bad'        => __( 'This website is now known for viruses or scams, so the link is hidden.', 'astravita-links' ),
			'close'      => __( 'Close', 'astravita-links' ),
			/* translators: %s: highest number of views in one day */
			'chart'      => __( 'Views on each day, up to %s', 'astravita-links' ),
			'preview'    => __( 'Preview', 'astravita-links' ),
			'error'      => __( 'Something went wrong. Check your connection and try again.', 'astravita-links' ),
		);
	}
}
