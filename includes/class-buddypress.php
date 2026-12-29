<?php
defined( 'ABSPATH' ) || exit;

/** Everything for BuddyPress. Without BuddyPress nothing here runs and the link pages still work. */
final class AVL_BuddyPress {

	public static function init(): void {
		add_action( 'bp_setup_nav', array( __CLASS__, 'tab' ), 100 );
		add_action( 'bp_before_member_header_meta', array( __CLASS__, 'header' ) );
		add_action( 'bp_init', array( __CLASS__, 'group_tab' ) );
		add_action( 'bp_register_activity_actions', array( __CLASS__, 'register_action' ) );
		add_action( 'avl_page_saved', array( __CLASS__, 'tidy_feed' ) );
		add_action( 'avl_page_deleted', array( __CLASS__, 'remove_from_feed' ) );
		add_action( 'groups_delete_group', array( __CLASS__, 'group_deleted' ) );
		add_action( 'bp_enqueue_community_scripts', array( __CLASS__, 'style' ) );
	}

	public static function on(): bool {
		return function_exists( 'buddypress' ) && function_exists( 'bp_is_active' );
	}

	public static function has_feed(): bool {
		return self::on() && bp_is_active( 'activity' );
	}

	public static function style(): void {
		wp_enqueue_style( 'avl', AVL_URL . 'assets/editor.css', array(), AVL_VERSION );
	}

	/* The member's profile */

	public static function tab(): void {
		$user = bp_displayed_user_id();
		if ( ! $user ) {
			return;
		}
		$pages = AVL_Store::on_profile( $user );
		$own   = bp_is_my_profile() && AVL_Settings::may_create( $user );
		if ( ! $pages && ! $own ) {
			return;
		}
		$n = array_sum( array_map( static fn( $p ) => count( self::links( $p ) ), $pages ) );
		bp_core_new_nav_item(
			array(
				'name'                => __( 'Links', 'astravita-links' ) . ( $n ? ' <span class="count">' . $n . '</span>' : '' ),
				'slug'                => 'links',
				'position'            => 25,
				'screen_function'     => array( __CLASS__, 'screen' ),
				'default_subnav_slug' => 'links',
				'item_css_id'         => 'avl-links',
			)
		);
	}

	public static function screen(): void {
		add_action( 'bp_template_content', array( __CLASS__, 'profile' ) );
		bp_core_load_template( 'members/single/plugins' );
	}

	public static function profile(): void {
		echo '<div class="avl avl-profile">';
		if ( bp_is_my_profile() ) {
			echo '<p class="avl-do"><a class="avl-btn avl-btn--main" href="' . esc_url( AVL_Editor::url() ) . '">' . esc_html__( 'Make or change link pages', 'astravita-links' ) . '</a></p>';
		}
		self::cards( AVL_Store::on_profile( bp_displayed_user_id() ) );
		echo '</div>';
	}

	private static function links( object $page ): array {
		return array_filter( AVL_Blocks::visible( $page->blocks ), static fn( $b ) => isset( $b['url'] ) );
	}

	/** Every page with all its links. */
	public static function cards( array $pages ): void {
		foreach ( $pages as $page ) {
			$url = esc_url( AVL_Page::url( $page ) );
			echo '<section class="avl-card"><header>' . AVL_Page::avatar( $page, 'avl-small' ) // phpcs:ignore -- escaped inside.
				. '<div><h3><a href="' . $url . '">' . esc_html( $page->title ?: '@' . $page->name ) . '</a></h3><p>@' . esc_html( $page->name ) . ' · ' . esc_html( AVL_Editor::kinds()[ $page->kind ] ?? '' ) . '</p></div></header>'; // phpcs:ignore
			$links = self::links( $page );
			if ( $links ) {
				echo '<ul>';
				foreach ( $links as $b ) {
					$web = str_starts_with( $b['url'], 'http' );
					echo '<li' . ( empty( $b['star'] ) ? '' : ' class="is-star"' ) . '><a href="' . esc_url( $b['url'], array( 'http', 'https', 'mailto', 'tel' ) ) . '"' . ( $web ? ' target="_blank" rel="nofollow ugc noopener"' : '' ) . '><span>' . esc_html( AVL_Blocks::label( $b ) ) . '</span><small>' . esc_html( AVL_Blocks::shown_address( $b['url'] ) ) . '</small></a></li>';
				}
				echo '</ul>';
			}
			echo '</section>';
		}
	}

	/** Short addresses under the member's name. */
	public static function header(): void {
		$pages = AVL_Store::on_profile( bp_displayed_user_id() );
		if ( $pages ) {
			echo '<p class="avl avl-under">';
			foreach ( $pages as $page ) {
				echo '<a href="' . esc_url( AVL_Page::url( $page ) ) . '">' . esc_html( preg_replace( '#^https?://#', '', home_url( '/@' . $page->name ) ) ) . '</a> ';
			}
			echo '</p>';
		}
	}

	/** Where the button "Profile on…" or "Join the group" leads: array( address, text ), or null. */
	public static function button( object $page ): ?array {
		if ( ! self::on() || empty( $page->connect ) ) {
			return null;
		}
		if ( $page->group_id && self::runs_group( $page->user_id, $page->group_id ) ) {
			$group = groups_get_group( $page->group_id );
			/* translators: %s: name of the website */
			return 'hidden' === $group->status ? null : array( bp_get_group_url( $group ), sprintf( __( 'Our group on %s', 'astravita-links' ), get_bloginfo( 'name' ) ) );
		}
		/* translators: %s: name of the website */
		return $page->on_profile ? array( bp_members_get_user_url( $page->user_id ), sprintf( __( 'Profile on %s', 'astravita-links' ), get_bloginfo( 'name' ) ) ) : null;
	}

	/* Groups */

	public static function runs_group( int $user_id, int $group_id ): bool {
		return self::on() && bp_is_active( 'groups' ) && ( groups_is_user_admin( $user_id, $group_id ) || user_can( $user_id, 'bp_moderate' ) );
	}

	/** Groups the member runs: id => name. */
	public static function groups_run_by( int $user_id ): array {
		if ( ! self::on() || ! bp_is_active( 'groups' ) ) {
			return array();
		}
		$out = array();
		foreach ( BP_Groups_Member::get_is_admin_of( $user_id )['groups'] ?? array() as $g ) {
			$out[] = array( 'id' => (int) $g->id, 'name' => wp_strip_all_tags( html_entity_decode( $g->name, ENT_QUOTES, 'UTF-8' ) ) );
		}
		return $out;
	}

	public static function group_tab(): void {
		if ( bp_is_active( 'groups' ) && class_exists( 'BP_Group_Extension' ) ) {
			require_once AVL_DIR . 'includes/class-group-tab.php';
			bp_register_group_extension( 'AVL_Group_Tab' );
		}
	}

	public static function group_deleted( $group_id ): void {
		global $wpdb;
		$wpdb->update( AVL_Store::table( 'pages' ), array( 'group_id' => 0 ), array( 'group_id' => (int) $group_id ) );
	}

	/* The feed */

	private static function feed_id( int $page_id ): int {
		return self::has_feed() ? (int) bp_activity_get_activity_id( array( 'component' => 'activity', 'type' => 'avl_page', 'secondary_item_id' => $page_id ) ) : 0;
	}

	public static function post_to_feed( object $page ): void {
		if ( ! self::has_feed() || ! AVL_Store::is_public( $page ) || ! $page->on_profile ) {
			return;
		}
		bp_activity_add(
			array(
				'id'                => self::feed_id( $page->id ) ?: false,
				'user_id'           => $page->user_id,
				'component'         => 'activity',
				'type'              => 'avl_page',
				'action'            => self::action_text( $page ),
				'content'           => esc_html( $page->about ),
				'primary_link'      => AVL_Page::url( $page ),
				'item_id'           => $page->id,
				'secondary_item_id' => $page->id,
			)
		);
	}

	private static function action_text( object $page ): string {
		/* translators: 1: member, 2: link page */
		return sprintf( __( '%1$s shared the link page %2$s', 'astravita-links' ), bp_core_get_userlink( $page->user_id ), '<a href="' . esc_url( AVL_Page::url( $page ) ) . '">' . esc_html( $page->title ?: '@' . $page->name ) . '</a>' );
	}

	public static function register_action(): void {
		bp_activity_set_action( 'activity', 'avl_page', __( 'Shared a link page', 'astravita-links' ), array( __CLASS__, 'format_action' ), __( 'Link pages', 'astravita-links' ), array( 'activity', 'member' ) );
	}

	/** Written again for each reader, so it has the page's present name and the reader's language. */
	public static function format_action( $action, $activity ) {
		$page = AVL_Store::get( (int) $activity->secondary_item_id );
		return $page ? self::action_text( $page ) : $action;
	}

	/** A hidden page also leaves the feed. */
	public static function tidy_feed( object $page ): void {
		if ( ! AVL_Store::is_public( $page ) || ! $page->on_profile ) {
			self::remove_from_feed( $page );
		}
	}

	public static function remove_from_feed( object $page ): void {
		$id = self::feed_id( $page->id );
		if ( $id ) {
			bp_activity_delete( array( 'id' => $id ) );
		}
	}
}
