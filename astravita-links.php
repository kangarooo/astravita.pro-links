<?php
/**
 * Plugin Name:       AstraVita Links
 * Plugin URI:        https://github.com/kangarooo/astravita.pro-links
 * Description:       Members make their own link pages (like Linktree) at /@name. The pages and all their links also show on the member's BuddyPress profile and in groups.
 * Version:           0.3.1
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            AstraVita
 * License:           GPL-2.0-or-later
 * Text Domain:       astravita-links
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

const AVL_VERSION = '0.3.1';
define( 'AVL_DIR', plugin_dir_path( __FILE__ ) );
define( 'AVL_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'settings', 'safety', 'blocks', 'store', 'page', 'editor', 'rest', 'buddypress', 'short', 'admin', 'privacy' ) as $avl_part ) {
	require_once AVL_DIR . "includes/class-$avl_part.php";
}

add_action(
	'init',
	static function (): void {
		load_plugin_textdomain( 'astravita-links', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	},
	1
);

AVL_Store::init();
AVL_Safety::init();
AVL_Page::init();
AVL_Editor::init();
AVL_Rest::init();
AVL_BuddyPress::init();
AVL_Short::init();
AVL_Privacy::init();
if ( is_admin() ) {
	AVL_Admin::init();
}

register_deactivation_hook(
	__FILE__,
	static function (): void {
		wp_clear_scheduled_hook( 'avl_daily' );
		flush_rewrite_rules();
		delete_option( 'avl_db' ); // Set up again on the next activation. No pages are deleted.
	}
);
