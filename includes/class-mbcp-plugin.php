<?php
defined( 'ABSPATH' ) || exit;

final class MBCP_Plugin {
	private static ?MBCP_Plugin $instance = null;

	public static function instance(): MBCP_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'load' ) );
	}

	public function load(): void {
		load_plugin_textdomain( 'mybusiness-company-pages', false, dirname( plugin_basename( MBCP_FILE ) ) . '/languages' );
		MBCP_Content::init();
		MBCP_Demo::init();
		MBCP_Auth::init();
		MBCP_Dashboard::init();
		MBCP_Subdomains::init();
		MBCP_WooCommerce::init();
		MBCP_Lifecycle::init();
		MBCP_Notifications::init();
		MBCP_Tickets::init();
		MBCP_Push::init();
		MBCP_Support_Hours::init();
		MBCP_Admin::init();
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 99 );
	}

	public static function activate(): void {
		MBCP_Content::register_types();
		self::ensure_customer_role();
		self::ensure_subdomain_plugin_guard();
		if ( ! get_option( 'mbcp_settings' ) ) {
			update_option(
				'mbcp_settings',
				array(
					'base_domain' => 'mybusiness.gr',
					'reserved'    => 'www,admin,mail,webmail,ftp,api,app,shop,staging,dev',
				)
			);
		}
		MBCP_Demo::activate();
		self::ensure_dashboard_page();
		self::ensure_login_page();
		self::ensure_support_admin_page();
		if ( ! wp_next_scheduled( 'mbcp_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'mbcp_daily_cleanup' );
		}
		update_option( 'mbcp_version', MBCP_VERSION );
		flush_rewrite_rules();
	}

	public static function maybe_upgrade(): void {
		if ( MBCP_VERSION === get_option( 'mbcp_version' ) ) {
			return;
		}
		self::ensure_customer_role();
		MBCP_Demo::activate();
		self::ensure_subdomain_plugin_guard();
		self::ensure_dashboard_page();
		self::ensure_login_page();
		self::ensure_support_admin_page();
		if ( ! wp_next_scheduled( 'mbcp_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'mbcp_daily_cleanup' );
		}
		update_option( 'mbcp_version', MBCP_VERSION );
		flush_rewrite_rules( false );
	}

	public static function ensure_dashboard_page(): int {
		$settings = (array) get_option( 'mbcp_settings', array() );
		$page_id  = absint( $settings['dashboard_page_id'] ?? 0 );
		if ( $page_id && 'page' === get_post_type( $page_id ) ) {
			return $page_id;
		}

		$existing = get_page_by_path( 'company-dashboard', OBJECT, 'page' );
		if ( ! $existing ) {
			foreach ( get_pages( array( 'post_status' => array( 'publish', 'draft' ) ) ) as $page ) {
				if ( has_shortcode( $page->post_content, 'mybusiness_dashboard' ) ) {
					$existing = $page;
					break;
				}
			}
		}
		if ( $existing ) {
			$page_id = (int) $existing->ID;
		} else {
			$page_id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => 'Company Dashboard',
					'post_name'    => 'company-dashboard',
					'post_content' => '[mybusiness_dashboard]',
				),
				true
			);
			if ( is_wp_error( $page_id ) ) {
				return 0;
			}
		}
		$settings['dashboard_page_id'] = (int) $page_id;
		update_option( 'mbcp_settings', $settings );
		return (int) $page_id;
	}

	public static function ensure_login_page(): int {
		$settings = (array) get_option( 'mbcp_settings', array() );
		$page_id  = absint( $settings['login_page_id'] ?? 0 );
		if ( $page_id && 'page' === get_post_type( $page_id ) ) {
			return $page_id;
		}

		$existing = get_page_by_path( 'customer-login', OBJECT, 'page' );
		if ( ! $existing ) {
			foreach ( get_pages( array( 'post_status' => array( 'publish', 'draft' ) ) ) as $page ) {
				if ( has_shortcode( $page->post_content, 'mybusiness_login' ) ) {
					$existing = $page;
					break;
				}
			}
		}
		if ( $existing ) {
			$page_id = (int) $existing->ID;
		} else {
			$page_id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => 'Customer Login',
					'post_name'    => 'customer-login',
					'post_content' => '[mybusiness_login]',
				),
				true
			);
			if ( is_wp_error( $page_id ) ) {
				return 0;
			}
		}
		$settings['login_page_id'] = (int) $page_id;
		update_option( 'mbcp_settings', $settings );
		return (int) $page_id;
	}

	public static function ensure_support_admin_page(): int {
		$settings = (array) get_option( 'mbcp_settings', array() );
		$page_id  = absint( $settings['support_admin_page_id'] ?? 0 );
		if ( $page_id && 'page' === get_post_type( $page_id ) ) {
			return $page_id;
		}

		$existing = get_page_by_path( 'support-control', OBJECT, 'page' );
		if ( ! $existing ) {
			foreach ( get_pages( array( 'post_status' => array( 'publish', 'draft' ) ) ) as $page ) {
				if ( has_shortcode( $page->post_content, 'mybusiness_support_admin' ) ) {
					$existing = $page;
					break;
				}
			}
		}
		if ( $existing ) {
			$page_id = (int) $existing->ID;
		} else {
			$page_id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => 'Support Control',
					'post_name'    => 'support-control',
					'post_content' => '[mybusiness_support_admin]',
				),
				true
			);
			if ( is_wp_error( $page_id ) ) {
				return 0;
			}
		}
		$settings['support_admin_page_id'] = (int) $page_id;
		update_option( 'mbcp_settings', $settings );
		return (int) $page_id;
	}

	public static function ensure_customer_role(): void {
		if ( ! get_role( 'mbcp_customer' ) ) {
			add_role( 'mbcp_customer', 'MyBusiness Πελάτης', array( 'read' => true ) );
		}
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'mbcp_daily_cleanup' );
		MBCP_Demo::deactivate();
		self::remove_subdomain_plugin_guard();
		flush_rewrite_rules();
	}

	public static function ensure_subdomain_plugin_guard(): bool {
		if ( ! defined( 'WPMU_PLUGIN_DIR' ) ) {
			return false;
		}

		$source = MBCP_DIR . 'mu-plugins/mbcp-subdomain-plugin-guard.php';
		$target = trailingslashit( WPMU_PLUGIN_DIR ) . 'mbcp-subdomain-plugin-guard.php';
		if ( ! is_readable( $source ) ) {
			return false;
		}
		if ( ! is_dir( WPMU_PLUGIN_DIR ) && ! wp_mkdir_p( WPMU_PLUGIN_DIR ) ) {
			return false;
		}

		$source_hash = hash_file( 'sha256', $source );
		$target_hash = is_readable( $target ) ? hash_file( 'sha256', $target ) : '';
		if ( $source_hash && hash_equals( $source_hash, (string) $target_hash ) ) {
			return true;
		}

		return copy( $source, $target );
	}

	public static function remove_subdomain_plugin_guard(): void {
		if ( ! defined( 'WPMU_PLUGIN_DIR' ) ) {
			return;
		}
		$source = MBCP_DIR . 'mu-plugins/mbcp-subdomain-plugin-guard.php';
		$target = trailingslashit( WPMU_PLUGIN_DIR ) . 'mbcp-subdomain-plugin-guard.php';
		$source_hash = is_readable( $source ) ? hash_file( 'sha256', $source ) : '';
		$target_hash = is_readable( $target ) ? hash_file( 'sha256', $target ) : '';
		if ( $source_hash && $target_hash && hash_equals( $source_hash, $target_hash ) ) {
			unlink( $target );
		}
	}

	/**
	 * Έκδοση αρχείου CSS/JS για το cache busting: η έκδοση του plugin μαζί με την ώρα τροποποίησης
	 * του αρχείου, ώστε κάθε νέο ZIP να φορτώνει αμέσως τα νέα αρχεία, ακόμη και με ίδια έκδοση.
	 */
	public static function asset_version( string $relative_path ): string {
		$mtime = @filemtime( MBCP_DIR . ltrim( $relative_path, '/' ) );
		return MBCP_VERSION . ( $mtime ? '.' . $mtime : '' );
	}

	public static function setting( string $key, $default = '' ) {
		$settings = (array) get_option( 'mbcp_settings', array() );
		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
	}

	public static function base_domain(): string {
		$domain = strtolower( trim( (string) self::setting( 'base_domain', 'mybusiness.gr' ) ) );
		$domain = preg_replace( '#^https?://#', '', $domain );
		return trim( explode( '/', $domain )[0], '. ' );
	}

	public static function dashboard_url(): string {
		$page_id = absint( self::setting( 'dashboard_page_id', 0 ) );
		return $page_id ? get_permalink( $page_id ) : home_url( '/dashboard/' );
	}

	public static function login_url(): string {
		$page_id = absint( self::setting( 'login_page_id', 0 ) );
		return $page_id ? get_permalink( $page_id ) : home_url( '/customer-login/' );
	}

	public static function support_admin_url(): string {
		$page_id = absint( self::setting( 'support_admin_page_id', 0 ) );
		return $page_id ? get_permalink( $page_id ) : home_url( '/support-control/' );
	}

	public static function company_url( int $company_id ): string {
		$slug = (string) get_post_meta( $company_id, '_mbcp_subdomain', true );
		if ( ! $slug ) {
			return '';
		}
		$scheme = is_ssl() ? 'https' : 'http';
		return $scheme . '://' . $slug . '.' . self::base_domain() . '/';
	}
}
