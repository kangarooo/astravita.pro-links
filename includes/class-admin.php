<?php
defined( 'ABSPATH' ) || exit;

/** wp-admin → AstraVita: link pages, reports and settings. */
final class AVL_Admin {

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 10 ); // After AstraVita Vote (9), so the shared menu exists once.
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_avl_act', array( __CLASS__, 'act' ) );
	}

	public static function menu(): void {
		if ( empty( $GLOBALS['admin_page_hooks']['astravita'] ) ) {
			add_menu_page( 'AstraVita', 'AstraVita', 'edit_others_posts', 'astravita', '__return_null', 'dashicons-star-filled', 26 );
		}
		$n = AVL_Store::count_reported();
		add_submenu_page( 'astravita', __( 'Link pages', 'astravita-links' ), __( 'Link pages', 'astravita-links' ) . ( $n ? " <span class='awaiting-mod'>$n</span>" : '' ), 'edit_others_posts', 'avl-pages', array( __CLASS__, 'pages' ) );
		add_submenu_page( 'astravita', __( 'Link page settings', 'astravita-links' ), __( 'Link page settings', 'astravita-links' ), 'manage_options', 'avl-settings', array( __CLASS__, 'settings' ) );
		remove_submenu_page( 'astravita', 'astravita' );
	}

	public static function register(): void {
		register_setting( 'avl', 'avl_settings', array( 'type' => 'array', 'sanitize_callback' => array( 'AVL_Settings', 'clean' ) ) );
	}

	public static function pages(): void {
		$at = max( 0, (int) ( $_GET['from'] ?? 0 ) ); // phpcs:ignore -- read only.
		echo '<div class="wrap"><h1>' . esc_html__( 'Link pages', 'astravita-links' ) . '</h1><h2>' . esc_html__( 'Reported or switched off', 'astravita-links' ) . '</h2>';
		self::table( AVL_Store::queue() );
		echo '<h2>' . esc_html__( 'Newest', 'astravita-links' ) . '</h2>';
		$rows = AVL_Store::newest( $at );
		self::table( $rows );
		if ( 50 === count( $rows ) ) {
			echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=avl-pages&from=' . ( $at + 50 ) ) ) . '">' . esc_html__( 'Older', 'astravita-links' ) . '</a></p>';
		}
		echo '</div>';
	}

	private static function table( array $rows ): void {
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'Nothing here.', 'astravita-links' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'astravita-links' ) . '</th><th>' . esc_html__( 'Member', 'astravita-links' ) . '</th><th>' . esc_html__( 'Links', 'astravita-links' ) . '</th><th>' . esc_html__( 'Reports', 'astravita-links' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $p ) {
			$hosts   = array_unique( array_map( static fn( $b ) => AVL_Blocks::shown_address( $b['url'] ), array_filter( $p->blocks, static fn( $b ) => isset( $b['url'] ) ) ) );
			$member  = get_userdata( $p->user_id );
			$buttons = 'blocked' === $p->status ? self::button( $p->id, 'live', __( 'Switch on', 'astravita-links' ) ) : self::button( $p->id, 'block', __( 'Switch off', 'astravita-links' ) );
			if ( $p->reports && 'blocked' !== $p->status ) {
				$buttons = self::button( $p->id, 'keep', __( 'Page is fine', 'astravita-links' ), 'button-primary' ) . ' ' . $buttons;
			}
			printf(
				'<tr><td><strong>%s</strong><br><a href="%s">@%s</a><br>%s</td><td>%s</td><td>%s</td><td>%s%s</td><td>%s</td></tr>',
				esc_html( $p->title ),
				esc_url( 'live' === $p->status ? AVL_Page::url( $p ) : add_query_arg( 'page_name', $p->name, AVL_Editor::url() ) ),
				esc_html( $p->name ),
				esc_html( array( 'live' => '', 'draft' => __( 'Hidden', 'astravita-links' ), 'blocked' => __( 'Switched off by a moderator', 'astravita-links' ) )[ $p->status ] ?? '' ),
				esc_html( $member ? $member->display_name : '' ),
				esc_html( implode( ', ', array_slice( $hosts, 0, 12 ) ) ),
				(int) $p->reports,
				$p->reports ? '<br>' . nl2br( esc_html( $p->report_text ) ) : '',
				$buttons // phpcs:ignore -- escaped inside.
			);
		}
		echo '</tbody></table>';
	}

	private static function button( int $id, string $do, string $label, string $class = '' ): string {
		return '<form method="post" style="display:inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'avl_act', '_wpnonce', true, false )
			. '<input type="hidden" name="action" value="avl_act"><input type="hidden" name="id" value="' . $id . '"><button class="button ' . esc_attr( $class ) . '" name="do" value="' . esc_attr( $do ) . '">' . esc_html( $label ) . '</button></form>';
	}

	public static function act(): void {
		check_admin_referer( 'avl_act' );
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		$page = AVL_Store::get( absint( wp_unslash( $_POST['id'] ?? 0 ) ) );
		$do   = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		if ( $page && 'block' === $do ) {
			AVL_Store::save( array( 'status' => 'blocked', 'reports' => 0 ), $page->id );
		} elseif ( $page && 'live' === $do ) {
			AVL_Store::save( array( 'status' => 'live', 'reports' => 0, 'report_text' => '' ), $page->id );
		} elseif ( $page && 'keep' === $do ) {
			AVL_Store::save( array( 'reports' => 0, 'report_text' => '' ), $page->id );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=avl-pages' ) );
		exit;
	}

	public static function settings(): void {
		$get = array( 'AVL_Settings', 'get' );
		?>
		<div class="wrap"><h1><?php esc_html_e( 'Link page settings', 'astravita-links' ); ?></h1>
		<form method="post" action="options.php"><?php settings_fields( 'avl' ); ?>
		<table class="form-table">
			<tr><th><?php esc_html_e( 'Who can make link pages', 'astravita-links' ); ?></th><td><select name="avl_settings[who_creates]">
				<?php foreach ( array( 'editors' => __( 'Only editors', 'astravita-links' ), 'members' => __( 'All members', 'astravita-links' ), 'verified' => __( 'Smart-ID verified members', 'astravita-links' ) ) as $k => $l ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $get( 'who_creates' ), $k ); ?>><?php echo esc_html( $l ); ?></option>
				<?php endforeach; ?></select></td></tr>
			<tr><th><?php esc_html_e( 'Pages for one member', 'astravita-links' ); ?></th><td><input type="number" min="1" max="100" name="avl_settings[max_pages]" value="<?php echo (int) $get( 'max_pages' ); ?>"></td></tr>
			<tr><th><?php esc_html_e( 'Reserved names', 'astravita-links' ); ?></th><td><textarea class="large-text" rows="6" name="avl_settings[reserved]"><?php echo esc_textarea( $get( 'reserved' ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One on each line. Latvian cities, authorities, banks, big networks and AstraVita names are already reserved. Editors can still use a reserved name.', 'astravita-links' ); ?></p></td></tr>
			<tr><th><?php esc_html_e( 'Websites that cannot be linked', 'astravita-links' ); ?></th><td><textarea class="large-text" rows="6" name="avl_settings[blocked]"><?php echo esc_textarea( $get( 'blocked' ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One on each line, for example example.com. This also covers its subdomains. Links saved earlier stay until the page is saved again.', 'astravita-links' ); ?></p></td></tr>
			<tr><th><?php esc_html_e( 'Safety', 'astravita-links' ); ?></th><td>
				<label><input type="checkbox" name="avl_settings[check_sites]" value="1" <?php checked( $get( 'check_sites' ) ); ?>> <?php esc_html_e( 'Refuse websites known for viruses and scams', 'astravita-links' ); ?></label>
				<p class="description"><?php esc_html_e( 'Asks Cloudflare\'s free protective DNS when a page is saved, and checks saved links again every few days. Only the name of the website is sent.', 'astravita-links' ); ?></p>
				<label><input type="checkbox" name="avl_settings[shorteners]" value="1" <?php checked( $get( 'shorteners' ) ); ?>> <?php esc_html_e( 'Allow short links such as bit.ly', 'astravita-links' ); ?></label>
				<p class="description"><?php esc_html_e( 'They hide where a link leads, so they are refused unless you allow them.', 'astravita-links' ); ?></p></td></tr>
		</table><?php submit_button(); ?></form></div>
		<?php
	}
}
