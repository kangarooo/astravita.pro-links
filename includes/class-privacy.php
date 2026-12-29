<?php
defined( 'ABSPATH' ) || exit;

/** WordPress tools "Export personal data" and "Erase personal data". */
final class AVL_Privacy {

	public static function init(): void {
		add_filter( 'wp_privacy_personal_data_exporters', static fn( $l ) => $l + array( 'astravita-links' => array( 'exporter_friendly_name' => 'AstraVita Links', 'callback' => array( __CLASS__, 'export' ) ) ) );
		add_filter( 'wp_privacy_personal_data_erasers', static fn( $l ) => $l + array( 'astravita-links' => array( 'eraser_friendly_name' => 'AstraVita Links', 'callback' => array( __CLASS__, 'erase' ) ) ) );
	}

	private static function pages( string $email ): array {
		$user = get_user_by( 'email', $email );
		return $user ? AVL_Store::of_user( $user->ID ) : array();
	}

	public static function export( $email ): array {
		$out = array();
		foreach ( self::pages( (string) $email ) as $p ) {
			$data = array(
				array( 'name' => __( 'Address', 'astravita-links' ), 'value' => AVL_Page::url( $p ) ),
				array( 'name' => __( 'Name on the page', 'astravita-links' ), 'value' => esc_html( $p->title ) ),
				array( 'name' => __( 'About', 'astravita-links' ), 'value' => esc_html( $p->about ) ),
			);
			foreach ( $p->blocks as $b ) {
				$data[] = array( 'name' => esc_html( AVL_Blocks::label( $b ) ), 'value' => esc_url( $b['url'] ?? '', array( 'http', 'https', 'mailto', 'tel' ) ) );
			}
			$out[] = array( 'group_id' => 'astravita-links', 'group_label' => __( 'Link pages', 'astravita-links' ), 'item_id' => 'link-page-' . $p->id, 'data' => $data );
		}
		return array( 'data' => $out, 'done' => true );
	}

	public static function erase( $email ): array {
		$pages = self::pages( (string) $email );
		foreach ( $pages as $p ) {
			AVL_Store::delete( $p->id );
		}
		return array( 'items_removed' => (bool) $pages, 'items_retained' => false, 'messages' => array(), 'done' => true );
	}
}
