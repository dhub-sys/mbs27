<?php
defined( 'ABSPATH' ) || exit;

final class MBCP_Demo {
	private const USER_META_FLAG       = '_mbcp_demo_session';
	private const USER_META_CREATED    = '_mbcp_demo_created_at';
	private const USER_META_EXPIRES    = '_mbcp_demo_expires_at';
	private const COMPANY_META_FLAG    = '_mbcp_is_demo';
	private const COMPANY_META_EXPIRES = '_mbcp_demo_expires_at';
	private const CLEANUP_HOOK         = 'mbcp_demo_cleanup';
	private const EXPIRE_HOOK          = 'mbcp_demo_expire_user';

	public static function init(): void {
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		add_action( self::CLEANUP_HOOK, array( __CLASS__, 'cleanup_expired' ) );
		add_action( self::EXPIRE_HOOK, array( __CLASS__, 'expire_user' ) );
		add_action( 'template_redirect', array( __CLASS__, 'enforce_current_session' ), -20 );
		add_action( 'wp_logout', array( __CLASS__, 'logout_demo_user' ) );
	}

	public static function activate(): void {
		self::ensure_defaults();
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'mbcp_every_minute', self::CLEANUP_HOOK );
		}
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CLEANUP_HOOK );
		wp_clear_scheduled_hook( self::EXPIRE_HOOK );
	}

	public static function cron_schedules( array $schedules ): array {
		$schedules['mbcp_every_minute'] = array(
			'interval' => MINUTE_IN_SECONDS,
			'display'  => 'Κάθε λεπτό (MyBusiness Demo)',
		);
		return $schedules;
	}

	public static function ensure_defaults(): void {
		$settings = (array) get_option( 'mbcp_settings', array() );
		$defaults = array(
			'demo_enabled'        => '0',
			'demo_username'       => 'demo',
			'demo_password'       => 'demo',
			'demo_duration'       => 10,
			'demo_max_concurrent' => 20,
			'demo_rate_limit'     => 5,
		);
		$updated = false;
		foreach ( $defaults as $key => $value ) {
			if ( ! array_key_exists( $key, $settings ) ) {
				$settings[ $key ] = $value;
				$updated = true;
			}
		}
		if ( $updated ) {
			update_option( 'mbcp_settings', $settings );
		}
	}

	public static function enabled(): bool {
		return '1' === (string) MBCP_Plugin::setting( 'demo_enabled', '0' );
	}

	public static function username(): string {
		$username = sanitize_user( (string) MBCP_Plugin::setting( 'demo_username', 'demo' ), true );
		return $username ?: 'demo';
	}

	public static function password(): string {
		$password = (string) MBCP_Plugin::setting( 'demo_password', 'demo' );
		return '' !== $password ? $password : 'demo';
	}

	public static function duration_minutes(): int {
		return min( 60, max( 5, absint( MBCP_Plugin::setting( 'demo_duration', 10 ) ) ) );
	}

	public static function credentials_match( string $login, string $password ): bool {
		return self::enabled() && hash_equals( strtolower( self::username() ), strtolower( trim( $login ) ) ) && hash_equals( self::password(), $password );
	}

	public static function login_url(): string {
		return add_query_arg( 'mbcp_demo', '1', MBCP_Plugin::login_url() );
	}

	public static function create_session() {
		if ( ! self::enabled() ) {
			return new WP_Error( 'demo_disabled', 'Το demo περιβάλλον δεν είναι ενεργό.' );
		}
		self::cleanup_expired();
		if ( ! MBCP_Dashboard::templates() ) {
			return new WP_Error( 'demo_templates', 'Δεν υπάρχει διαθέσιμο πρότυπο για το demo.' );
		}

		$rate_key  = self::rate_key();
		$attempts  = absint( get_transient( $rate_key ) );
		$rate_limit = min( 20, max( 1, absint( MBCP_Plugin::setting( 'demo_rate_limit', 5 ) ) ) );
		if ( $attempts >= $rate_limit ) {
			return new WP_Error( 'demo_rate', 'Έχετε δημιουργήσει πολλές demo συνεδρίες. Δοκιμάστε ξανά αργότερα.' );
		}

		$active_limit = min( 100, max( 1, absint( MBCP_Plugin::setting( 'demo_max_concurrent', 20 ) ) ) );
		if ( count( self::active_sessions() ) >= $active_limit ) {
			return new WP_Error( 'demo_limit', 'Όλες οι διαθέσιμες demo θέσεις χρησιμοποιούνται. Δοκιμάστε ξανά σε λίγα λεπτά.' );
		}

		$token    = strtolower( wp_generate_password( 10, false, false ) );
		$username = 'mbdemo_' . $token;
		$email    = 'demo+' . $token . '@mybusiness.gr';
		$user_id  = wp_insert_user(
			array(
				'user_login'   => $username,
				'user_pass'    => wp_generate_password( 32, true, true ),
				'user_email'   => $email,
				'display_name' => 'Demo επισκέπτης',
				'first_name'   => 'Demo',
				'last_name'    => 'επισκέπτης',
				'role'         => 'mbcp_customer',
			)
		);
		if ( is_wp_error( $user_id ) ) {
			return new WP_Error( 'demo_create', 'Δεν ήταν δυνατή η δημιουργία της demo συνεδρίας.' );
		}

		$expires = time() + self::duration_minutes() * MINUTE_IN_SECONDS;
		update_user_meta( $user_id, self::USER_META_FLAG, '1' );
		update_user_meta( $user_id, self::USER_META_CREATED, time() );
		update_user_meta( $user_id, self::USER_META_EXPIRES, $expires );
		self::schedule_expiration( (int) $user_id, $expires );
		set_transient( $rate_key, $attempts + 1, HOUR_IN_SECONDS );

		return get_user_by( 'id', (int) $user_id );
	}

	public static function authenticate( WP_User $user ): void {
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, false, is_ssl() );
		do_action( 'wp_login', $user->user_login, $user );
		wp_safe_redirect( MBCP_Plugin::dashboard_url() );
		exit;
	}

	public static function is_demo_user( int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		return $user_id > 0 && '1' === (string) get_user_meta( $user_id, self::USER_META_FLAG, true );
	}

	public static function expires_at( int $user_id = 0 ): int {
		$user_id = $user_id ?: get_current_user_id();
		return $user_id > 0 ? absint( get_user_meta( $user_id, self::USER_META_EXPIRES, true ) ) : 0;
	}

	public static function remaining_seconds( int $user_id = 0 ): int {
		return max( 0, self::expires_at( $user_id ) - time() );
	}

	public static function company_is_demo( int $company_id ): bool {
		return $company_id > 0 && '1' === (string) get_post_meta( $company_id, self::COMPANY_META_FLAG, true );
	}

	public static function company_expires_at( int $company_id ): int {
		return self::company_is_demo( $company_id ) ? absint( get_post_meta( $company_id, self::COMPANY_META_EXPIRES, true ) ) : 0;
	}

	public static function company_is_expired( int $company_id ): bool {
		$expires = self::company_expires_at( $company_id );
		return $expires > 0 && $expires <= time();
	}

	public static function attach_company( int $user_id, int $company_id ): int {
		$expires = time() + self::duration_minutes() * MINUTE_IN_SECONDS;
		update_user_meta( $user_id, self::USER_META_EXPIRES, $expires );
		update_post_meta( $company_id, self::COMPANY_META_FLAG, '1' );
		update_post_meta( $company_id, self::COMPANY_META_EXPIRES, $expires );
		self::seed_company_documents( $user_id, $company_id );
		self::schedule_expiration( $user_id, $expires );
		return $expires;
	}

	private static function seed_company_documents( int $user_id, int $company_id ): void {
		if ( get_post_meta( $company_id, '_mbcp_demo_documents_seeded', true ) ) {
			return;
		}
		$documents = array(
			array( 'source' => MBCP_DIR . 'assets/demo/demo-board-minutes.pdf', 'filename' => 'demo-board-minutes.pdf', 'title' => 'Ενδεικτικό Πρακτικό Διοικητικού Οργάνου', 'type' => 'minutes' ),
			array( 'source' => MBCP_DIR . 'assets/demo/demo-balance-sheet.pdf', 'filename' => 'demo-balance-sheet.pdf', 'title' => 'Ενδεικτικός Ισολογισμός 2025', 'type' => 'balance_sheet' ),
		);
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return;
		}
		$relative_directory = 'mybusiness/users/' . $user_id . '/companies/' . $company_id;
		$directory = trailingslashit( $uploads['basedir'] ) . $relative_directory;
		if ( ! wp_mkdir_p( $directory ) ) {
			return;
		}
		$created = array();
		foreach ( $documents as $document ) {
			if ( ! is_readable( $document['source'] ) ) {
				continue;
			}
			$target = trailingslashit( $directory ) . $document['filename'];
			if ( ! copy( $document['source'], $target ) ) {
				continue;
			}
			$attachment_id = wp_insert_attachment(
				array(
					'post_mime_type' => 'application/pdf',
					'post_title'     => $document['title'],
					'post_status'    => 'inherit',
					'post_author'    => $user_id,
				),
				$target,
				$company_id,
				true
			);
			if ( is_wp_error( $attachment_id ) ) {
				wp_delete_file( $target );
				continue;
			}
			update_attached_file( $attachment_id, $target );
			$filing_id = wp_insert_post(
				array(
					'post_type'   => 'mbcp_filing',
					'post_status' => 'publish',
					'post_title'  => $document['title'],
					'post_author' => $user_id,
				),
				true
			);
			if ( is_wp_error( $filing_id ) ) {
				wp_delete_attachment( $attachment_id, true );
				continue;
			}
			update_post_meta( $filing_id, '_mbcp_company_id', $company_id );
			update_post_meta( $filing_id, '_mbcp_filing_type', $document['type'] );
			update_post_meta( $filing_id, '_mbcp_file_id', $attachment_id );
			$created[] = (int) $filing_id;
		}
		if ( $created ) {
			update_post_meta( $company_id, '_mbcp_demo_documents_seeded', '1' );
		}
	}

	public static function active_sessions(): array {
		$sessions = array();
		$user_ids = get_users(
			array(
				'meta_key'   => self::USER_META_FLAG,
				'meta_value' => '1',
				'fields'     => 'ID',
				'number'     => 200,
			)
		);
		foreach ( $user_ids as $user_id ) {
			$expires = self::expires_at( (int) $user_id );
			if ( $expires > time() ) {
				$sessions[] = array(
					'user_id'    => (int) $user_id,
					'created_at' => absint( get_user_meta( $user_id, self::USER_META_CREATED, true ) ),
					'expires_at' => $expires,
					'companies'  => self::company_ids( (int) $user_id ),
				);
			}
		}
		return $sessions;
	}

	public static function cleanup_expired(): void {
		$user_ids = get_users(
			array(
				'meta_key'   => self::USER_META_FLAG,
				'meta_value' => '1',
				'fields'     => 'ID',
				'number'     => 200,
			)
		);
		foreach ( $user_ids as $user_id ) {
			$expires = self::expires_at( (int) $user_id );
			if ( ! $expires || $expires <= time() ) {
				self::expire_user( (int) $user_id );
			}
		}
	}

	public static function expire_user( int $user_id ): void {
		if ( ! self::is_demo_user( $user_id ) ) {
			return;
		}
		foreach ( self::company_ids( $user_id ) as $company_id ) {
			wp_delete_post( $company_id, true );
		}
		wp_clear_scheduled_hook( self::EXPIRE_HOOK, array( $user_id ) );
		if ( get_current_user_id() === $user_id ) {
			wp_clear_auth_cookie();
			wp_set_current_user( 0 );
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $user_id );
	}

	public static function enforce_current_session(): void {
		$user_id = get_current_user_id();
		if ( ! $user_id || ! self::is_demo_user( $user_id ) ) {
			return;
		}
		if ( self::expires_at( $user_id ) > time() ) {
			return;
		}
		self::expire_user( $user_id );
		wp_safe_redirect( add_query_arg( 'mbcp_login_error', 'demo_expired', MBCP_Plugin::login_url() ) );
		exit;
	}

	public static function logout_demo_user( int $user_id = 0 ): void {
		if ( $user_id && self::is_demo_user( $user_id ) ) {
			self::expire_user( $user_id );
		}
	}

	private static function company_ids( int $user_id ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'mbcp_company',
					'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'trash' ),
					'author'         => $user_id,
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			)
		);
	}

	private static function schedule_expiration( int $user_id, int $expires ): void {
		wp_clear_scheduled_hook( self::EXPIRE_HOOK, array( $user_id ) );
		wp_schedule_single_event( $expires, self::EXPIRE_HOOK, array( $user_id ) );
	}

	private static function rate_key(): string {
		$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? 'unknown' ) );
		return 'mbcp_demo_rate_' . hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) );
	}
}
