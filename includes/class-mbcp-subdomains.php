<?php
defined( 'ABSPATH' ) || exit;

final class MBCP_Subdomains {
	private static int $company_id = 0;
	private static string $requested_slug = '';
	private static string $header_content = '';
	private static string $footer_content = '';
	private static int $preview_template_id = 0;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'resolve' ), 30 );
		add_action( 'template_redirect', array( __CLASS__, 'start_preview' ), -200 );
		add_action( 'template_redirect', array( __CLASS__, 'start_document_buffer' ), -100 );
		add_action( 'pre_get_posts', array( __CLASS__, 'route_template_page' ), 1 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'disable_canonical_redirect' ) );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'wp', array( __CLASS__, 'prepare_client_header' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'render_client_footer' ), 5 );
		add_action( 'wp_body_open', array( __CLASS__, 'render_demo_banner' ), 1 );
		add_action( 'wp_body_open', array( __CLASS__, 'render_client_header' ), 5 );
		add_action( 'wp_head', array( __CLASS__, 'head_meta' ), 1 );
		add_action( 'wp_head', array( __CLASS__, 'company_font_override' ), 99999 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'public_assets' ) );
		add_filter( 'document_title_parts', array( __CLASS__, 'document_title' ) );
		add_filter( 'style_loader_src', array( __CLASS__, 'canonical_asset_url' ), 100 );
		add_filter( 'script_loader_src', array( __CLASS__, 'canonical_asset_url' ), 100 );
		add_filter( 'theme_file_uri', array( __CLASS__, 'canonical_asset_url' ), 100 );
		add_filter( 'stylesheet_directory_uri', array( __CLASS__, 'canonical_asset_url' ), 100 );
		add_filter( 'template_directory_uri', array( __CLASS__, 'canonical_asset_url' ), 100 );
		add_filter( 'content_url', array( __CLASS__, 'canonical_asset_url' ), 100 );
		add_filter( 'includes_url', array( __CLASS__, 'canonical_asset_url' ), 100 );
		add_filter( 'plugins_url', array( __CLASS__, 'canonical_asset_url' ), 100 );
		add_filter( 'wp_get_attachment_url', array( __CLASS__, 'canonical_asset_url' ), 100 );
		add_filter( 'upload_dir', array( __CLASS__, 'canonical_upload_dir' ), 100 );
		add_filter( 'wp_calculate_image_srcset', array( __CLASS__, 'canonical_srcset' ), 100 );
		add_filter( 'the_content', array( __CLASS__, 'normalize_content_assets' ), 9999 );
	}

	public static function resolve(): void {
		if ( is_admin() || wp_doing_ajax() || defined( 'WP_CLI' ) ) {
			return;
		}
		if ( isset( $_GET['mbcp_layout_preview'] ) ) {
			self::resolve_preview();
			return;
		}
		$host = strtolower( preg_replace( '/:\d+$/', '', wp_unslash( $_SERVER['HTTP_HOST'] ?? '' ) ) );
		$base = preg_quote( MBCP_Plugin::base_domain(), '/' );
		if ( ! preg_match( '/^([a-z0-9-]+)\.' . $base . '$/i', $host, $matches ) ) {
			return;
		}
		self::$requested_slug = sanitize_key( $matches[1] );
		$posts = get_posts(
			array(
				'post_type'      => 'mbcp_company',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_mbcp_subdomain',
				'meta_value'     => self::$requested_slug,
			)
		);
		self::$company_id = absint( $posts[0] ?? 0 );
		if ( self::$company_id && MBCP_Lifecycle::owner_package_expired( self::$company_id ) ) {
			MBCP_Lifecycle::expire_user_package( (int) get_post_field( 'post_author', self::$company_id ) );
			self::$company_id = 0;
		}
		if ( self::$company_id && MBCP_Demo::company_is_expired( self::$company_id ) ) {
			$owner_id = (int) get_post_field( 'post_author', self::$company_id );
			self::$company_id = 0;
			if ( $owner_id ) {
				MBCP_Demo::expire_user( $owner_id );
			}
		}
		if ( self::$company_id ) {
			$GLOBALS['mbcp_current_company_id'] = self::$company_id;
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
		}
	}

	/**
	 * Σύνδεσμος του Panel για Live preview. Το υπογεγραμμένο URL (10 λεπτά) δημιουργείται τη στιγμή
	 * του κλικ και όχι όταν φορτώνει η σελίδα, ώστε να μη λήγει όσο ο χρήστης συμπληρώνει τα βήματα.
	 */
	public static function preview_start_url( int $template_id, int $company_id = 0 ): string {
		return add_query_arg( array( 'mbcp_preview_start' => $template_id, 'mbcp_preview_company' => $company_id ), MBCP_Plugin::dashboard_url() );
	}

	public static function start_preview(): void {
		if ( ! isset( $_GET['mbcp_preview_start'] ) || isset( $_GET['mbcp_layout_preview'] ) ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( MBCP_Plugin::login_url() );
			exit;
		}
		$template_id = absint( $_GET['mbcp_preview_start'] );
		$company_id  = absint( $_GET['mbcp_preview_company'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) && ! MBCP_Auth::is_customer_user() ) {
			wp_die( 'Ο λογαριασμός σας δεν έχει πρόσβαση στην προεπισκόπηση.', '', array( 'response' => 403 ) );
		}
		if ( $company_id && ! MBCP_Content::user_can_manage( $company_id ) ) {
			wp_die( 'Δεν έχετε πρόσβαση σε αυτή την εταιρεία.', '', array( 'response' => 403 ) );
		}
		nocache_headers();
		// Το wildcard subdomain δεν ανήκει στα allowed redirect hosts, και το URL το παράγει ο ίδιος ο server.
		wp_redirect( self::preview_url( $template_id, $company_id ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/** Previews use the real theme renderer and never update the company's chosen layout. */
	public static function preview_url( int $template_id, int $company_id = 0 ): string {
		if ( ! $company_id && is_user_logged_in() ) {
			$preview_companies = get_posts( array(
				'post_type'      => 'mbcp_company',
				'post_status'    => array( 'publish', 'draft' ),
				'author'         => get_current_user_id(),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'orderby'        => 'modified',
				'order'          => 'DESC',
			) );
			$company_id = absint( $preview_companies[0] ?? 0 );
		}
		/*
		 * Render previews through the same wildcard host as the real company page.
		 * The Framework and its compiled assets are host-sensitive; rendering the
		 * company layout on the main marketing domain can otherwise bootstrap the
		 * main site's header and omit the company-page styles. No saved template is
		 * changed: the signed query only overrides it for this request.
		 */
		$preview_base = $company_id ? MBCP_Plugin::company_url( $company_id ) : '';
		if ( ! $preview_base ) {
			$scheme = is_ssl() ? 'https' : 'http';
			$preview_base = $scheme . '://preview.' . MBCP_Plugin::base_domain() . '/';
		}
		$preview_user_id = get_current_user_id();
		$preview_expires = time() + ( 10 * MINUTE_IN_SECONDS );
		return add_query_arg( array(
			'mbcp_layout_preview' => $template_id,
			'mbcp_preview_company' => $company_id,
			'mbcp_preview_user' => $preview_user_id,
			'mbcp_preview_expires' => $preview_expires,
			'mbcp_preview_token' => self::preview_signature( $template_id, $company_id, $preview_user_id, $preview_expires ),
		), $preview_base );
	}

	private static function preview_signature( int $template_id, int $company_id, int $user_id, int $expires ): string {
		$payload = implode( '|', array( $template_id, $company_id, $user_id, $expires ) );
		return hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) );
	}

	private static function resolve_preview(): void {
		$template_id = absint( $_GET['mbcp_layout_preview'] ?? 0 );
		$company_id = absint( $_GET['mbcp_preview_company'] ?? 0 );
		$preview_user_id = absint( $_GET['mbcp_preview_user'] ?? 0 );
		$preview_expires = absint( $_GET['mbcp_preview_expires'] ?? 0 );
		$preview_token = sanitize_text_field( wp_unslash( $_GET['mbcp_preview_token'] ?? '' ) );
		$preview_user = $preview_user_id ? get_userdata( $preview_user_id ) : false;
		$valid_window = $preview_expires >= time() && $preview_expires <= time() + ( 15 * MINUTE_IN_SECONDS );
		$expected_token = self::preview_signature( $template_id, $company_id, $preview_user_id, $preview_expires );
		$valid_signature = $preview_user && $valid_window && $preview_token && hash_equals( $expected_token, $preview_token );
		$valid_role = $preview_user && ( user_can( $preview_user, 'manage_options' ) || MBCP_Auth::is_customer_user( $preview_user ) );
		if ( ! $valid_signature ) {
			wp_die( 'Η προεπισκόπηση έληξε. Ανοίξτε την ξανά από το Panel.', '', array( 'response' => 403 ) );
		}
		if ( ! $valid_role ) {
			wp_die( 'Ο λογαριασμός δεν έχει πρόσβαση στην προεπισκόπηση.', '', array( 'response' => 403 ) );
		}
		if ( 'page' !== get_post_type( $template_id ) || 'publish' !== get_post_status( $template_id ) || '1' !== get_post_meta( $template_id, '_mbcp_is_template', true ) ) {
			wp_die( 'Το πρότυπο δεν είναι διαθέσιμο.', '', array( 'response' => 404 ) );
		}
		if ( $company_id && ( 'mbcp_company' !== get_post_type( $company_id ) || ! in_array( get_post_status( $company_id ), array( 'publish', 'draft' ), true ) || ( ! user_can( $preview_user, 'manage_options' ) && $preview_user_id !== (int) get_post_field( 'post_author', $company_id ) ) || MBCP_Demo::company_is_expired( $company_id ) ) ) {
			wp_die( 'Δεν έχετε πρόσβαση σε αυτή την εταιρεία.', '', array( 'response' => 403 ) );
		}
		self::$preview_template_id = $template_id;
		self::$company_id = $company_id;
		self::$requested_slug = 'layout-preview';
		$GLOBALS['mbcp_current_company_id'] = $company_id;
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		header( 'Referrer-Policy: same-origin' );
	}

	public static function render_client_footer(): void {
		if ( ( ! self::$company_id && ! self::$preview_template_id ) || ! self::$footer_content || did_action( 'mbcp_client_footer_rendered' ) ) {
			return;
		}
		do_action( 'mbcp_client_footer_rendered' );
		echo '<footer class="mbcp-client-footer">' . self::$footer_content . '</footer>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	private static function render_footer_page( int $id ): string {
		$footer = get_post( $id );
		if ( ! $footer instanceof WP_Post || 'page' !== $footer->post_type || 'publish' !== $footer->post_status ) {
			return '';
		}
		global $post;
		$original = $post ?? null;
		try {
			$post = $footer;
			setup_postdata( $post );
			return trim( (string) apply_filters( 'the_content', $footer->post_content ) );
		} finally {
			$post = $original;
			if ( $original instanceof WP_Post ) {
				setup_postdata( $original );
			} else {
				wp_reset_postdata();
			}
		}
	}

	public static function route_template_page( WP_Query $query ): void {
		if ( ! self::$requested_slug || ! $query->is_main_query() ) {
			return;
		}
		if ( ! self::$company_id && ! self::$preview_template_id ) {
			$query->set( 'post__in', array( 0 ) );
			$query->set_404();
			status_header( 404 );
			return;
		}
		$template_id = self::$preview_template_id ?: absint( get_post_meta( self::$company_id, '_mbcp_template_page_id', true ) );
		if ( ! $template_id || 'publish' !== get_post_status( $template_id ) ) {
			$query->set_404();
			status_header( 404 );
			return;
		}
		$query->set( 'page_id', $template_id );
		$query->set( 'p', 0 );
		$query->set( 'name', '' );
		$query->set( 'pagename', get_page_uri( $template_id ) );
		$query->set( 'post_type', 'page' );
		$query->is_home     = false;
		$query->is_front_page = false;
		$query->is_page     = true;
		$query->is_singular = true;
		$query->is_404      = false;
	}

	public static function disable_canonical_redirect( $redirect ) {
		return self::$requested_slug ? false : $redirect;
	}

	public static function body_class( array $classes ): array {
		if ( self::$company_id || self::$preview_template_id ) {
			$classes[] = 'mbcp-company-page';
			$classes[] = 'mbcp-company-' . self::$company_id;
			if ( MBCP_Demo::company_is_demo( self::$company_id ) ) {
				$classes[] = 'mbcp-demo-company-page';
			}
		}
		return $classes;
	}

	public static function public_assets(): void {
		if ( self::$company_id || self::$preview_template_id ) {
			$font = self::selected_company_font();
			wp_enqueue_style( 'mbcp-company-font', esc_url_raw( $font['url'] ), array(), null );
			wp_enqueue_style( 'mbcp-public', MBCP_URL . 'assets/public.css', array( 'mbcp-company-font' ), MBCP_Plugin::asset_version( 'assets/public.css' ) );
			wp_enqueue_style( 'mbcp-members', MBCP_URL . 'assets/members.css', array( 'mbcp-public' ), MBCP_Plugin::asset_version( 'assets/members.css' ) );
			wp_add_inline_style( 'mbcp-public', 'html body.mbcp-company-page{--mbcp-company-font:' . $font['family'] . ';--uk-global-font-family:' . $font['family'] . ';--uk-heading-font-family:' . $font['family'] . '}html body.mbcp-company-page,html body.mbcp-company-page *{font-family:' . $font['family'] . '!important}.mbcp-company-logo{display:block!important;width:auto!important;height:auto!important;max-width:210px!important;max-height:70px!important;object-fit:contain!important}.mbcp-filing-button{display:inline-flex;align-items:center;padding:.7em 1em;border-radius:.5em;text-decoration:none}' );
			wp_enqueue_script( 'mbcp-public', MBCP_URL . 'assets/public.js', array(), MBCP_Plugin::asset_version( 'assets/public.js' ), true );
		}
	}

	private static function selected_company_font(): array {
		$font_key = sanitize_key( (string) get_post_meta( self::$company_id, '_mbcp_font_family', true ) );
		$fonts    = MBCP_Content::font_options();
		return $fonts[ $font_key ] ?? $fonts['geologica'];
	}

	public static function company_font_override(): void {
		if ( ! self::$company_id && ! self::$preview_template_id ) {
			return;
		}
		$font = self::selected_company_font();
		echo '<style id="mbcp-company-font-override">html body.mbcp-company-page{--mbcp-company-font:' . $font['family'] . ';--uk-global-font-family:' . $font['family'] . ';--uk-heading-font-family:' . $font['family'] . '}html body.mbcp-company-page.mbcp-company-page,html body.mbcp-company-page.mbcp-company-page *{font-family:' . $font['family'] . '!important}</style>';
	}

	public static function canonical_asset_url( string $url ): string {
		if ( ( ! self::$company_id && ! self::$preview_template_id ) || '' === $url ) {
			return $url;
		}
		$origin = 'https://' . MBCP_Plugin::base_domain();
		if ( str_starts_with( $url, '/wp-content/' ) || str_starts_with( $url, '/wp-includes/' ) ) {
			return $origin . $url;
		}
		$parts = wp_parse_url( $url );
		$path  = (string) ( $parts['path'] ?? '' );
		$host  = strtolower( (string) ( $parts['host'] ?? '' ) );
		if ( $host && preg_match( '#^/wp-(content|includes)/#', $path ) && ( $host === MBCP_Plugin::base_domain() || str_ends_with( $host, '.' . MBCP_Plugin::base_domain() ) ) ) {
			$rebuilt = $origin . $path;
			$rebuilt .= isset( $parts['query'] ) ? '?' . $parts['query'] : '';
			$rebuilt .= isset( $parts['fragment'] ) ? '#' . $parts['fragment'] : '';
			return $rebuilt;
		}
		return $url;
	}

	public static function canonical_srcset( $sources ) {
		if ( ( ! self::$company_id && ! self::$preview_template_id ) || ! is_array( $sources ) ) {
			return $sources;
		}
		foreach ( $sources as &$source ) {
			if ( isset( $source['url'] ) ) {
				$source['url'] = self::canonical_asset_url( (string) $source['url'] );
			}
		}
		unset( $source );
		return $sources;
	}

	public static function canonical_upload_dir( array $uploads ): array {
		if ( ! self::$company_id && ! self::$preview_template_id ) {
			return $uploads;
		}
		foreach ( array( 'url', 'baseurl' ) as $key ) {
			if ( isset( $uploads[ $key ] ) ) {
				$uploads[ $key ] = self::canonical_asset_url( (string) $uploads[ $key ] );
			}
		}
		return $uploads;
	}

	/**
	 * YOOtheme also prints compiled asset URLs directly, outside WordPress' URL
	 * filters. Buffer the final document so those URLs, lazy-image attributes and
	 * JSON configuration receive the same canonical origin treatment.
	 */
	public static function start_document_buffer(): void {
		if ( ( ! self::$company_id && ! self::$preview_template_id ) || is_feed() || wp_doing_ajax() || headers_sent() ) {
			return;
		}
		ob_start( array( __CLASS__, 'normalize_document_assets' ) );
	}

	public static function normalize_document_assets( string $document ): string {
		return self::normalize_content_assets( $document );
	}

	public static function normalize_content_assets( string $content ): string {
		if ( ( ! self::$company_id && ! self::$preview_template_id ) || '' === $content ) {
			return $content;
		}
		$origin = 'https://' . MBCP_Plugin::base_domain();
		$host   = strtolower( preg_replace( '/:\\d+$/', '', wp_unslash( $_SERVER['HTTP_HOST'] ?? '' ) ) );
		// The YOOtheme on-demand image endpoint can return HTML or an invalid MIME
		// response behind wildcard/bootstrap routing. Use its signed request's
		// original uploads source instead; WordPress still supplies responsive sizes.
		$content = (string) preg_replace_callback(
			'#https?://[a-z0-9.-]+/index\\.php\\?yootheme=cache/[^"\'\\s<>]+#i',
			static function ( array $match ) use ( $origin ): string {
				$url   = html_entity_decode( $match[0], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$query = (string) ( wp_parse_url( $url, PHP_URL_QUERY ) ?? '' );
				parse_str( $query, $params );
				$src = rawurldecode( (string) ( $params['src'] ?? '' ) );
				if ( preg_match( '~^/?wp-content/uploads/[^?#]+\\.(?:jpe?g|png|gif|webp|avif|svg)$~i', $src ) ) {
					return $origin . '/' . ltrim( $src, '/' );
				}
				return $match[0];
			},
			$content
		);
		$content = str_replace(
			array( '="/wp-content/', "='/wp-content/", '="/wp-includes/', "='/wp-includes/", 'url(/wp-content/', "url('/wp-content/", 'url("/wp-content/', 'url(/wp-includes/', "url('/wp-includes/", 'url("/wp-includes/' ),
			array( '="' . $origin . '/wp-content/', "='" . $origin . '/wp-content/', '="' . $origin . '/wp-includes/', "='" . $origin . '/wp-includes/', 'url(' . $origin . '/wp-content/', "url('" . $origin . '/wp-content/', 'url("' . $origin . '/wp-content/', 'url(' . $origin . '/wp-includes/', "url('" . $origin . '/wp-includes/', 'url("' . $origin . '/wp-includes/' ),
			$content
		);
		// Catch unquoted URLs inside YOOtheme lazy-loading data and inline JSON/CSS.
		$content = (string) preg_replace( '#(?<![a-z0-9:\\\\])/(wp-(?:content|includes)/)#i', $origin . '/$1', $content );
		// YOOtheme may JSON-escape slashes inside its element configuration.
		$content = str_replace(
			array( '\\/wp-content\\/', '\\/wp-includes\\/' ),
			array( 'https:\\/\\/' . MBCP_Plugin::base_domain() . '\\/wp-content\\/', 'https:\\/\\/' . MBCP_Plugin::base_domain() . '\\/wp-includes\\/' ),
			$content
		);
		if ( $host ) {
			$content = str_replace(
				array(
					'https://' . $host . '/wp-content/',
					'http://' . $host . '/wp-content/',
					'//' . $host . '/wp-content/',
					'https://' . $host . '/wp-includes/',
					'http://' . $host . '/wp-includes/',
					'//' . $host . '/wp-includes/',
				),
				array(
					$origin . '/wp-content/',
					$origin . '/wp-content/',
					$origin . '/wp-content/',
					$origin . '/wp-includes/',
					$origin . '/wp-includes/',
					$origin . '/wp-includes/',
				),
				$content
			);
		}
		$base = preg_quote( MBCP_Plugin::base_domain(), '#' );
		return (string) preg_replace( '#https?://[a-z0-9-]+\.' . $base . '(/wp-(?:content|includes)/[^\s\"\'\)<>]+)#i', $origin . '$1', $content );
	}

	public static function render_client_header(): void {
		if ( ( ! self::$company_id && ! self::$preview_template_id ) || did_action( 'mbcp_client_header_rendered' ) ) {
			return;
		}
		do_action( 'mbcp_client_header_rendered' );
		$content      = self::$header_content;
		$company_url  = MBCP_Plugin::company_url( self::$company_id );
		$company_name = (string) get_post_meta( self::$company_id, '_mbcp_legal_name', true );
		$company_logo = do_shortcode( '[mb_company_logo]' );
		?>
		<header class="mbcp-client-header <?php echo $content ? 'has-yootheme-layout' : 'is-fallback'; ?>" data-mbcp-client-header>
			<?php if ( $content ) : ?>
				<div class="mbcp-client-header-layout"><?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			<?php else : ?>
				<div class="mbcp-client-header-fallback"><a class="mbcp-client-brand" href="<?php echo esc_url( $company_url ); ?>" aria-label="<?php echo esc_attr( $company_name ); ?>"><?php if ( $company_logo ) { echo $company_logo; /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ } else { echo '<span>' . esc_html( $company_name ) . '</span>'; } ?></a><?php echo do_shortcode( '[mb_company_menu]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			<?php endif; ?>
		</header>
		<?php
	}

	public static function render_demo_banner(): void {
		if ( ! self::$company_id || ! MBCP_Demo::company_is_demo( self::$company_id ) ) {
			return;
		}
		$expires = MBCP_Demo::company_expires_at( self::$company_id );
		?>
		<div class="mbcp-public-demo-banner" data-mbcp-demo-countdown data-expires="<?php echo esc_attr( $expires ); ?>" data-expired-url="<?php echo esc_url( MBCP_Plugin::login_url() ); ?>">
			<strong>Προσωρινή demo σελίδα</strong><span>Διαγράφεται αυτόματα σε <b data-mbcp-demo-time>10:00</b></span>
		</div>
		<?php
	}

	public static function prepare_client_header(): void {
		if ( ! self::$company_id && ! self::$preview_template_id ) {
			return;
		}
		$template_id = self::$preview_template_id ?: absint( get_post_meta( self::$company_id, '_mbcp_template_page_id', true ) );
		$header_id   = absint( get_post_meta( $template_id, '_mbcp_header_page_id', true ) );
		self::$header_content = $header_id ? self::render_header_page( $header_id ) : '';
		// Footer ανά template: δική του σελίδα, «Χωρίς footer», ή το κοινό εταιρικό footer των Ρυθμίσεων.
		$template_footer = (string) get_post_meta( $template_id, '_mbcp_footer_page_id', true );
		$footer_id       = 'none' === $template_footer ? 0 : ( absint( $template_footer ) ?: absint( MBCP_Plugin::setting( 'company_footer_page_id', 0 ) ) );
		self::$footer_content = $footer_id ? self::render_footer_page( $footer_id ) : '';
	}

	private static function render_header_page( int $header_id ): string {
		$header = get_post( $header_id );
		if ( ! $header || 'page' !== $header->post_type || 'publish' !== $header->post_status || '1' !== get_post_meta( $header_id, '_mbcp_is_header', true ) ) {
			return '';
		}
		global $post;
		$original = $post ?? null;
		$post = $header; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $post );
		$content = apply_filters( 'the_content', $header->post_content );
		$content = preg_replace_callback(
			'/class=(["\'])([^"\']*\buk-container\b[^"\']*)\1/i',
			static function ( array $matches ): string {
				$classes = $matches[2];
				if ( false === strpos( $classes, 'uk-container-expand' ) ) {
					$classes .= ' uk-container-expand';
				}
				return 'class=' . $matches[1] . trim( $classes ) . $matches[1];
			},
			(string) $content
		);
		$post = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		if ( $original instanceof WP_Post ) {
			setup_postdata( $original );
		} else {
			wp_reset_postdata();
		}
		return trim( (string) $content );
	}

	public static function head_meta(): void {
		if ( ! self::$company_id && ! self::$preview_template_id ) {
			return;
		}
		if ( self::$preview_template_id ) {
			echo '<meta name="robots" content="noindex,nofollow,noarchive">';
			return;
		}
		$name = (string) get_post_meta( self::$company_id, '_mbcp_legal_name', true );
		echo '<link rel="canonical" href="' . esc_url( MBCP_Plugin::company_url( self::$company_id ) ) . '">' . "\n";
		if ( MBCP_Demo::company_is_demo( self::$company_id ) ) {
			echo '<meta name="robots" content="noindex,nofollow,noarchive">' . "\n";
		}
		if ( $name ) {
			echo '<meta property="og:site_name" content="' . esc_attr( $name ) . '">' . "\n";
		}
	}

	public static function document_title( array $parts ): array {
		if ( self::$company_id ) {
			$name = (string) get_post_meta( self::$company_id, '_mbcp_legal_name', true );
			if ( $name ) {
				$parts['title'] = $name;
			}
		}
		return $parts;
	}
}
