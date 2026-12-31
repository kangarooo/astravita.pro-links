<?php
defined( 'ABSPATH' ) || exit;

/** The public page at /@name. It is its own small document: no theme, no cookies, nothing loaded from other websites until a visitor starts a player. */
final class AVL_Page {

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'rule' ) );
		add_filter( 'query_vars', static fn( $v ) => array_merge( $v, array( 'avl_name', 'avl_card' ) ) );
		add_action( 'template_redirect', array( __CLASS__, 'show' ), 0 );
	}

	public static function rule(): void {
		add_rewrite_rule( '^@([^/]+)/contact\.vcf$', 'index.php?avl_name=$matches[1]&avl_card=1', 'top' );
		add_rewrite_rule( '^@([^/]+)/?$', 'index.php?avl_name=$matches[1]', 'top' );
	}

	public static function url( object $page ): string {
		return get_option( 'permalink_structure' ) ? home_url( '/@' . $page->name . '/' ) : add_query_arg( 'avl_name', $page->name, home_url( '/' ) );
	}

	public static function show(): void {
		$asked = get_query_var( 'avl_name' );
		if ( ! is_string( $asked ) || '' === $asked ) {
			return;
		}
		$name = AVL_Settings::clean_name( rawurldecode( $asked ) );
		$page = AVL_Store::by_name( $name );
		if ( ! $page ) {
			$held = AVL_Store::held( $name );
			$now  = $held && $held->page_id ? AVL_Store::get( $held->page_id ) : null;
			if ( AVL_Store::is_public( $now ) ) {
				nocache_headers();
				wp_safe_redirect( self::url( $now ), 302 );
				exit;
			}
		}
		if ( ! AVL_Store::is_public( $page ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			remove_action( 'template_redirect', 'redirect_canonical' );
			return;
		}
		if ( rawurldecode( $asked ) !== $name ) {
			wp_safe_redirect( self::url( $page ), 301 );
			exit;
		}
		if ( get_query_var( 'avl_card' ) ) {
			self::send_card( $page );
		}
		$wait = AVL_Blocks::next_change( $page->blocks );
		if ( $wait ) {
			do_action( 'litespeed_control_set_ttl', min( $wait, DAY_IN_SECONDS ) );
		}
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		header( 'X-Content-Type-Options: nosniff' );
		echo self::html( $page ); // phpcs:ignore -- escaped inside.
		exit;
	}

	private static function contacts( object $page ): array {
		return array_values( array_filter( AVL_Blocks::visible( $page->blocks ), static fn( $b ) => preg_match( '/^(mailto|tel):/', $b['url'] ?? '' ) ) );
	}

	/** Contact card for the visitor's phone book: only what the page already shows. */
	private static function send_card( object $page ): void {
		$safe  = static fn( string $s ) => str_replace( array( '\\', ';', ',', "\r", "\n" ), array( '\\\\', '\\;', '\\,', '', '\\n' ), $s );
		$name  = $safe( $page->title ?: '@' . $page->name );
		$lines = array( 'BEGIN:VCARD', 'VERSION:3.0', 'FN:' . $name, 'person' === $page->kind ? "N:;$name;;;" : "N:;;;;\r\nORG:$name" );
		foreach ( self::contacts( $page ) as $b ) {
			$lines[] = str_starts_with( $b['url'], 'tel:' ) ? 'TEL:' . substr( $b['url'], 4 ) : 'EMAIL:' . $safe( substr( $b['url'], 7 ) );
		}
		if ( '' !== $page->about ) {
			$lines[] = 'NOTE:' . $safe( $page->about );
		}
		array_push( $lines, 'URL:' . self::url( $page ), 'END:VCARD' );
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/vcard; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $page->name . '.vcf"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo implode( "\r\n", $lines ) . "\r\n"; // phpcs:ignore -- plain text, escaped for vCard.
		exit;
	}

	/** Picture of the page: uploaded, else the group's or the member's own upload. '' = show the first letter. */
	public static function picture( object $page ): string {
		if ( '' !== $page->picture ) {
			return AVL_Store::picture_dir()[1] . '/' . $page->picture;
		}
		if ( ! function_exists( 'bp_core_fetch_avatar' ) ) {
			return '';
		}
		$args = array( 'type' => 'full', 'html' => false, 'no_grav' => true );
		$url  = '';
		if ( $page->group_id && bp_is_active( 'groups' ) ) {
			$url = (string) bp_core_fetch_avatar( $args + array( 'object' => 'group', 'item_id' => $page->group_id ) );
		} elseif ( 'person' === $page->kind ) {
			$url = (string) bp_core_fetch_avatar( $args + array( 'object' => 'user', 'item_id' => $page->user_id ) );
		}
		return str_contains( $url, '-avatars/' ) || str_contains( $url, '/avatars/' ) ? $url : ''; // Not the grey default picture.
	}

	public static function avatar( object $page, string $class = 'avl-face' ): string {
		$src = self::picture( $page );
		return $src
			? '<img class="' . esc_attr( $class ) . '" src="' . esc_url( $src ) . '" alt="" width="104" height="104">'
			: '<span class="' . esc_attr( $class ) . '" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $page->title ?: $page->name, 0, 1 ) ) ) . '</span>';
	}

	/** Black or white, whichever reads better on this colour. */
	public static function on_color( string $hex ): string {
		$l = 0.0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $w ) {
			$c  = hexdec( substr( $hex, 1 + 2 * $i, 2 ) ) / 255;
			$l += $w * ( $c <= 0.04045 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4 );
		}
		return $l > 0.179 ? '#000000' : '#ffffff';
	}

	private static function link( array $b ): string {
		$web = str_starts_with( $b['url'], 'http' );
		return 'href="' . esc_url( $b['url'], array( 'http', 'https', 'mailto', 'tel' ) ) . '" data-link="' . esc_attr( $b['id'] ) . '"' . ( $web ? ' target="_blank" rel="nofollow ugc noopener"' : '' );
	}

	private static function block( array $b ): string {
		$label = esc_html( AVL_Blocks::label( $b ) );
		switch ( $b['type'] ) {
			case 'head':
				return "<h2>$label</h2>";
			case 'text':
				return '<p class="avl-words">' . nl2br( $label ) . '</p>';
			case 'embed':
				$net = esc_html( AVL_Blocks::network( $b['url'] ) );
				return '<div class="avl-play' . ( 'Spotify' === $net ? ' avl-play--low' : '' ) . '"><button type="button" data-play="' . esc_url( (string) AVL_Blocks::player( $b['url'] ) ) . '" data-link="' . esc_attr( $b['id'] ) . '"><i aria-hidden="true"></i><span>' . $label . '</span><small>'
					/* translators: %s: YouTube, Vimeo or Spotify */
					. esc_html( sprintf( __( 'Plays from %s, which may set cookies', 'astravita-links' ), $net ) ) . '</small></button></div>';
		}
		return '<a class="avl-row' . ( empty( $b['star'] ) ? '' : ' avl-row--star' ) . '" ' . self::link( $b ) . "><span>$label</span>"
			. ( empty( $b['note'] ) ? '' : '<em>' . esc_html( $b['note'] ) . '</em>' )
			. '<small>' . esc_html( AVL_Blocks::shown_address( $b['url'] ) ) . '</small></a>';
	}

	/** The whole document. The editor shows the same one as a preview. */
	public static function html( object $page, bool $preview = false ): string {
		$title  = $page->title ?: '@' . $page->name;
		$blocks = AVL_Blocks::visible( $page->blocks );
		$icons  = array_filter( $blocks, static fn( $b ) => 'icon' === $b['type'] );
		$rows   = array_filter( $blocks, static fn( $b ) => 'icon' !== $b['type'] );
		$url    = self::url( $page );
		$face   = self::picture( $page );
		$button = AVL_BuddyPress::button( $page );
		$about  = '' !== $page->about ? $page->about : sprintf( /* translators: %s: page title */ __( 'Links of %s', 'astravita-links' ), $title );
		$style  = '' !== $page->color ? '--accent:' . $page->color . ';--on-accent:' . self::on_color( $page->color ) : '';
		$data   = array(
			'@context'   => 'https://schema.org',
			'@type'      => 'ProfilePage',
			'url'        => $url,
			'mainEntity' => array_filter(
				array(
					'@type'       => 'person' === $page->kind ? 'Person' : ( in_array( $page->kind, array( 'party', 'ngo', 'business', 'group' ), true ) ? 'Organization' : 'Thing' ),
					'name'        => $title,
					'description' => $page->about,
					'image'       => $face,
					'sameAs'      => array_values( array_filter( wp_list_pluck( $icons, 'url' ), static fn( $u ) => str_starts_with( $u, 'http' ) ) ),
				)
			),
		);
		ob_start();
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo esc_html( $title . ' · ' . get_bloginfo( 'name' ) ); ?></title>
<meta name="description" content="<?php echo esc_attr( $about ); ?>">
<link rel="canonical" href="<?php echo esc_url( $url ); ?>">
<meta property="og:type" content="profile">
<meta property="og:title" content="<?php echo esc_attr( $title ); ?>">
<meta property="og:description" content="<?php echo esc_attr( $about ); ?>">
<meta property="og:url" content="<?php echo esc_url( $url ); ?>">
		<?php if ( $face ) : ?>
<meta property="og:image" content="<?php echo esc_url( $face ); ?>">
		<?php endif; ?>
<link rel="stylesheet" href="<?php echo esc_url( AVL_URL . 'assets/page.css?ver=' . AVL_VERSION ); ?>">
		<?php if ( ! $preview ) : ?>
<script type="application/ld+json"><?php echo wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ); // phpcs:ignore ?></script>
<script defer src="<?php echo esc_url( AVL_URL . 'assets/page.js?ver=' . AVL_VERSION ); ?>"></script>
			<?php if ( $page->moving ) : ?>
<script defer src="<?php echo esc_url( AVL_URL . 'assets/moving.js?ver=' . AVL_VERSION ); ?>"></script>
			<?php endif; ?>
		<?php endif; ?>
</head>
<body class="look-<?php echo esc_attr( $page->look ); ?> shape-<?php echo esc_attr( $page->shape ); ?>" style="<?php echo esc_attr( $style ); ?>" data-api="<?php echo esc_url( rest_url( 'astravita/v1/link-pages/' . $page->id ) ); ?>" data-copied="<?php esc_attr_e( 'Link copied', 'astravita-links' ); ?>" data-failed="<?php esc_attr_e( 'Not sent. Try again later.', 'astravita-links' ); ?>">
<div class="avl-band" aria-hidden="true"></div>
<main>
	<header>
		<?php echo self::avatar( $page ); // phpcs:ignore -- escaped inside. ?>
		<h1><?php echo esc_html( $title ); ?></h1>
		<?php if ( $page->title ) : ?><p class="avl-at">@<?php echo esc_html( $page->name ); ?></p><?php endif; ?>
		<?php if ( '' !== $page->about ) : ?><p class="avl-about"><?php echo nl2br( esc_html( $page->about ) ); ?></p><?php endif; ?>
		<?php if ( $icons ) : ?>
		<ul class="avl-icons">
			<?php foreach ( $icons as $b ) : ?>
			<li><a <?php echo self::link( $b ); // phpcs:ignore -- escaped inside. ?>><?php echo esc_html( AVL_Blocks::label( $b ) ); ?></a></li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
		<?php if ( self::contacts( $page ) ) : ?>
		<p class="avl-save"><a href="<?php echo esc_url( user_trailingslashit( $url ) . ( str_contains( $url, '?' ) ? '&avl_card=1' : 'contact.vcf' ) ); ?>" rel="nofollow"><?php esc_html_e( 'Save contact to phone', 'astravita-links' ); ?></a></p>
		<?php endif; ?>
	</header>
	<div class="avl-rows"><?php echo implode( "\n", array_map( array( __CLASS__, 'block' ), $rows ) ); // phpcs:ignore -- escaped inside. ?>
		<?php if ( $button ) : ?>
		<a class="avl-row" href="<?php echo esc_url( $button[0] ); ?>"><span><?php echo esc_html( $button[1] ); ?></span><small><?php echo esc_html( AVL_Blocks::host( $button[0] ) ); ?></small></a>
		<?php endif; ?>
	</div>
</main>
<footer>
	<button type="button" data-share><?php esc_html_e( 'Share', 'astravita-links' ); ?></button>
	<details>
		<summary><?php esc_html_e( 'Report', 'astravita-links' ); ?></summary>
		<form data-report>
			<label><?php esc_html_e( 'What is wrong with this page?', 'astravita-links' ); ?><textarea name="text" rows="3" maxlength="500" required></textarea></label>
			<button><?php esc_html_e( 'Send', 'astravita-links' ); ?></button>
		</form>
		<p role="status" hidden><?php esc_html_e( 'Thank you. A moderator will check it.', 'astravita-links' ); ?></p>
	</details>
	<a href="<?php echo esc_url( AVL_Editor::url() ); ?>"><?php /* translators: %s: name of the website */ echo esc_html( sprintf( __( 'Make your own page on %s', 'astravita-links' ), get_bloginfo( 'name' ) ) ); ?></a>
</footer>
		<?php
		if ( ! $preview ) {
			do_action( 'avl_page_end', $page ); // This page has no wp_footer. AstraVita Referral uses it.
		}
		?>
</body>
</html>
		<?php
		return trim( (string) ob_get_clean() );
	}
}
