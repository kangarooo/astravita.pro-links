<?php
defined( 'ABSPATH' ) || exit;

/** "Links" in a BuddyPress group: link pages connected to the group. Private groups keep their own rules. */
final class AVL_Group_Tab extends BP_Group_Extension {

	public function __construct() {
		parent::init(
			array(
				'slug'              => 'links',
				'name'              => __( 'Links', 'astravita-links' ),
				'nav_item_position' => 45,
				'show_tab_callback' => array( __CLASS__, 'who_sees' ), // Asked later, when BuddyPress knows the group.
				'screens'           => array( 'create' => array( 'enabled' => false ), 'edit' => array( 'enabled' => false ), 'admin' => array( 'enabled' => false ) ),
			)
		);
	}

	public static function who_sees( $group_id ): string {
		if ( ! $group_id || ! AVL_Store::of_group( (int) $group_id ) ) {
			return 'noone';
		}
		return 'public' === bp_get_group_status( groups_get_group( (int) $group_id ) ) ? 'anyone' : 'member';
	}

	public function display( $group_id = null ) {
		echo '<div class="avl avl-profile">';
		AVL_BuddyPress::cards( AVL_Store::of_group( (int) ( $group_id ?: bp_get_current_group_id() ) ) );
		echo '</div>';
	}
}
