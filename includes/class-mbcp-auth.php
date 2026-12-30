<?php
defined( 'ABSPATH' ) || exit;

final class MBCP_Auth {
	private const OTP_TTL = 300;
	private const MAX_OTP_ATTEMPTS = 5;
	private static bool $portal_authentication = false;
	private static int $active_login_page_id = 0;

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'route_portal_pages' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_auth' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'block_customer_admin' ), 1 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'hide_customer_admin_bar' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'security_assets' ) );
		add_filter( 'authenticate', array( __CLASS__, 'enforce_portal_login' ), 100, 3 );
	}

	public static function security_assets(): void {
		$post = get_queried_object();
		if ( '1' === (string) MBCP_Plugin::setting( 'turnstile_enabled', '0' ) && ( is_page( absint( MBCP_Plugin::setting( 'login_page_id', 0 ) ) ) || ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'mybusiness_login' ) ) ) ) {
			wp_enqueue_script( 'mbcp-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, true );
		}
	}

	/** All portal entry points validate on the server, before sending mail or creating a session. */
	private static function check_security( string $action ): void {
		$honeypot = $_POST['mbcp_website'] ?? '';
		if ( ! is_string( $honeypot ) || '' !== trim( wp_unslash( $honeypot ) ) ) {
			self::auth_redirect( 'security' );
		}
		if ( '1' !== (string) MBCP_Plugin::setting( 'turnstile_enabled', '0' ) ) {
			return;
		}
		$site = (string) MBCP_Plugin::setting( 'turnstile_site_key', '' );
		$secret = (string) MBCP_Plugin::setting( 'turnstile_secret_key', '' );
		$token = $_POST['cf-turnstile-response'] ?? '';
		if ( ! $site || ! $secret || ! is_string( $token ) || '' === $token || strlen( $token ) > 2048 ) {
			self::auth_redirect( 'security' );
		}
		$verify_body = array( 'secret' => $secret, 'response' => wp_unslash( $token ) );
		$remote_ip   = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
		if ( '' !== $remote_ip && false !== filter_var( $remote_ip, FILTER_VALIDATE_IP ) ) {
			$verify_body['remoteip'] = $remote_ip;
		}
		$response = wp_remote_post( 'https://challenges.cloudflare.com/turnstile/v0/siteverify', array(
			'timeout' => 10,
			'body' => $verify_body,
		) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			self::auth_redirect( 'security' );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		$expected_host = strtolower( (string) wp_parse_url( self::active_login_url(), PHP_URL_HOST ) );
		if ( ! is_array( $data ) || true !== ( $data['success'] ?? false ) || $action !== ( $data['action'] ?? '' ) || $expected_host !== strtolower( (string) ( $data['hostname'] ?? '' ) ) ) {
			self::auth_redirect( 'security' );
		}
	}

	private static function security_fields( string $action ): void {
		$id = 'mbcp-website-' . $action;
		echo '<div class="mbcp-auth-honeypot" aria-hidden="true"><label for="' . esc_attr( $id ) . '">Website</label><input type="text" id="' . esc_attr( $id ) . '" name="mbcp_website" value="" tabindex="-1" autocomplete="off"></div>';
	}

	private static function turnstile_field( string $action ): void {
		if ( '1' === (string) MBCP_Plugin::setting( 'turnstile_enabled', '0' ) ) {
			echo '<div class="mbcp-turnstile-field"><div class="cf-turnstile" data-sitekey="' . esc_attr( MBCP_Plugin::setting( 'turnstile_site_key', '' ) ) . '" data-action="' . esc_attr( $action ) . '" data-size="normal" data-theme="auto"></div></div>';
		}
	}

	public static function block_customer_admin(): void {
		if ( self::is_customer_user() && ! current_user_can( 'manage_options' ) && ! wp_doing_ajax() ) {
			wp_safe_redirect( MBCP_Plugin::dashboard_url() );
			exit;
		}
	}

	public static function hide_customer_admin_bar( bool $show ): bool {
		return self::is_customer_user() && ! current_user_can( 'manage_options' ) ? false : $show;
	}

	public static function login_redirect( string $redirect_to, string $requested, $user ): string {
		return $user instanceof WP_User && self::is_customer_user( $user ) && ! user_can( $user, 'manage_options' ) ? MBCP_Plugin::dashboard_url() : $redirect_to;
	}

	public static function enforce_portal_login( $user, $username, $password ) {
		if ( self::$portal_authentication || is_wp_error( $user ) || ! $user instanceof WP_User ) {
			return $user;
		}
		if ( self::is_customer_user( $user ) && ! user_can( $user, 'manage_options' ) ) {
			return new WP_Error( 'mbcp_portal_required', sprintf( 'Οι πελάτες συνδέονται από το ασφαλές MyBusiness Login: <a href="%s">Μετάβαση στη σύνδεση</a>.', esc_url( MBCP_Plugin::login_url() ) ) );
		}
		return $user;
	}

	public static function is_customer_user( $user = null ): bool {
		if ( null === $user ) {
			$user = wp_get_current_user();
		} elseif ( is_numeric( $user ) ) {
			$user = get_user_by( 'id', absint( $user ) );
		}
		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return false;
		}
		if ( array_intersect( array( 'mbcp_customer', 'customer' ), (array) $user->roles ) ) {
			return true;
		}
		return '' !== (string) get_user_meta( $user->ID, '_mbcp_package_name', true ) || metadata_exists( 'user', $user->ID, '_mbcp_company_credits' );
	}

	public static function route_portal_pages(): void {
		$login_id     = absint( MBCP_Plugin::setting( 'login_page_id', 0 ) );
		$dashboard_id = absint( MBCP_Plugin::setting( 'dashboard_page_id', 0 ) );
		$post          = get_queried_object();
		$is_login_page = ( $login_id && is_page( $login_id ) ) || ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'mybusiness_login' ) );
		if ( $is_login_page && is_user_logged_in() ) {
			$destination = current_user_can( 'manage_options' ) ? admin_url() : ( self::is_customer_user() ? MBCP_Plugin::dashboard_url() : home_url( '/' ) );
			wp_safe_redirect( $destination );
			exit;
		}
		if ( $dashboard_id && is_page( $dashboard_id ) ) {
			if ( ! is_user_logged_in() ) {
				wp_safe_redirect( MBCP_Plugin::login_url() );
				exit;
			}
			if ( ! current_user_can( 'manage_options' ) && ! self::is_customer_user() ) {
				wp_die( esc_html__( 'Ο λογαριασμός σας δεν έχει πρόσβαση στο Panel Διαχείρισης.', 'mybusiness-company-pages' ), '', array( 'response' => 403 ) );
			}
		}
	}

	public static function handle_auth(): void {
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['mbcp_action'] ?? '' ) );
		self::$active_login_page_id = absint( $_POST['mbcp_login_page_id'] ?? 0 );
		if ( 'request_otp' === $action ) {
			self::request_otp();
		}
		if ( 'start_demo' === $action ) {
			self::start_demo();
		}
		if ( 'verify_otp' === $action ) {
			self::verify_otp();
		}
		if ( 'request_password_reset' === $action ) {
			self::request_password_reset();
		}
	}

	private static function request_password_reset(): void {
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mbcp_nonce'] ?? '' ) ), 'mbcp_request_password_reset' ) ) {
			self::auth_redirect( 'session' );
		}
		self::check_security( 'request_password_reset' );
		$rate_key = self::rate_key( 'recovery' );
		$attempts = absint( get_transient( $rate_key ) );
		if ( $attempts >= 3 ) {
			wp_safe_redirect( add_query_arg( array( 'mbcp_recover' => '1', 'mbcp_recovery' => 'rate' ), self::active_login_url() ) );
			exit;
		}
		set_transient( $rate_key, $attempts + 1, 30 * MINUTE_IN_SECONDS );
		$identity = sanitize_text_field( wp_unslash( $_POST['identity'] ?? '' ) );
		$user = is_email( $identity ) ? get_user_by( 'email', $identity ) : get_user_by( 'login', $identity );
		if ( $user instanceof WP_User && self::is_customer_user( $user ) ) {
			retrieve_password( $user->user_login );
		}
		wp_safe_redirect( add_query_arg( array( 'mbcp_recover' => '1', 'mbcp_recovery' => 'sent' ), self::active_login_url() ) );
		exit;
	}

	private static function request_otp(): void {
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mbcp_nonce'] ?? '' ) ), 'mbcp_request_otp' ) ) {
			self::auth_redirect( 'session' );
		}
		self::check_security( 'request_otp' );
		$rate_key = self::rate_key( 'login' );
		$attempts = absint( get_transient( $rate_key ) );
		if ( $attempts >= 5 ) {
			self::auth_redirect( 'rate' );
		}
		$login    = sanitize_text_field( wp_unslash( $_POST['login'] ?? '' ) );
		$password = (string) wp_unslash( $_POST['password'] ?? '' );
		self::$portal_authentication = true;
		$user = wp_authenticate( $login, $password );
		self::$portal_authentication = false;
		if ( is_wp_error( $user ) ) {
			set_transient( $rate_key, $attempts + 1, 15 * MINUTE_IN_SECONDS );
			self::auth_redirect( 'credentials' );
		}
		if ( ! self::is_customer_user( $user ) ) {
			self::auth_redirect( 'access' );
		}
		$user_rate_key = 'mbcp_otp_send_' . (int) $user->ID;
		$sent_count    = absint( get_transient( $user_rate_key ) );
		if ( $sent_count >= 3 ) {
			self::auth_redirect( 'rate' );
		}
		$code  = (string) random_int( 100000, 999999 );
		$token = wp_generate_password( 40, false, false );
		$key   = 'mbcp_otp_' . hash( 'sha256', $token );
		set_transient( $key, array( 'user_id' => (int) $user->ID, 'hash' => wp_hash_password( $code ), 'attempts' => 0, 'expires' => time() + self::OTP_TTL, 'login_page_id' => self::$active_login_page_id ), self::OTP_TTL );
		set_transient( $user_rate_key, $sent_count + 1, 10 * MINUTE_IN_SECONDS );
		$subject = 'Κωδικός OTP για σύνδεση στο Control Panel';
		$message = self::otp_email_html( $code );
		$plain_message = self::otp_email_plain( $code );
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			'From: MyBusiness.gr <noreply@mybusiness.gr>',
			'Reply-To: MyBusiness.gr <noreply@mybusiness.gr>',
		);
		$set_alt_body = static function ( $phpmailer ) use ( $plain_message ): void {
			$phpmailer->AltBody = $plain_message;
		};
		add_action( 'phpmailer_init', $set_alt_body );
		$mail_sent = wp_mail( $user->user_email, $subject, $message, $headers );
		remove_action( 'phpmailer_init', $set_alt_body );
		if ( ! $mail_sent ) {
			delete_transient( $key );
			self::auth_redirect( 'mail' );
		}
		wp_safe_redirect( add_query_arg( 'mbcp_otp', rawurlencode( $token ), self::active_login_url() ) );
		exit;
	}

	private static function start_demo(): void {
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mbcp_nonce'] ?? '' ) ), 'mbcp_start_demo' ) ) {
			self::auth_redirect( 'session' );
		}
		self::check_security( 'start_demo' );
		self::create_demo_session();
	}

	private static function create_demo_session(): void {
		$result = MBCP_Demo::create_session();
		if ( is_wp_error( $result ) ) {
			self::auth_redirect( sanitize_key( $result->get_error_code() ) );
		}
		if ( ! $result instanceof WP_User ) {
			self::auth_redirect( 'demo_create' );
		}
		MBCP_Demo::authenticate( $result );
	}

	private static function otp_email_html( string $code ): string {
		$safe_code = esc_html( $code );
		return '<!doctype html><html lang="el"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:0;background:#e8eef8;color:#18233a;font-family:Arial,sans-serif;">'
			. '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%;background:#e8eef8;"><tr><td align="center" style="padding:32px 14px;">'
			. '<table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:600px;overflow:hidden;border:1px solid #d8e1ef;border-radius:16px;background:#ffffff;box-shadow:0 14px 38px rgba(31,74,140,.12);">'
			. '<tr><td style="padding:24px 32px;background:#3a83f7;color:#ffffff;font-size:22px;font-weight:700;letter-spacing:-.02em;">mybusiness<span style="color:#dceaff;">.gr</span></td></tr>'
			. '<tr><td style="padding:34px 32px 32px;">'
			. '<p style="margin:0 0 18px;font-size:16px;line-height:1.65;">Αγαπητέ πελάτη,</p>'
			. '<p style="margin:0 0 14px;font-size:15px;line-height:1.7;">Λάβαμε ένα αίτημα σύνδεσης στο MyBusiness Control Panel.</p>'
			. '<p style="margin:0 0 14px;font-size:15px;line-height:1.7;">Για να ολοκληρώσετε με ασφάλεια τη σύνδεσή σας, χρησιμοποιήστε τον παρακάτω κωδικό επαλήθευσης μίας χρήσης (OTP).</p>'
			. '<p style="margin:0 0 24px;font-size:15px;line-height:1.7;">Ο κωδικός ισχύει για 5 λεπτά από την αποστολή του.</p>'
			. '<p style="margin:0 0 9px;color:#5d6a80;font-size:12px;font-weight:700;">Κωδικός επαλήθευσης:</p>'
			. '<div style="margin:0 0 28px;padding:18px;border:1px solid #bad1fa;border-radius:10px;background:#f2f7ff;color:#176be9;font-size:32px;font-weight:800;letter-spacing:.24em;text-align:center;">' . $safe_code . '</div>'
			. '<div style="height:1px;margin:0 0 24px;background:#e2e8f1;"></div>'
			. '<p style="margin:0 0 9px;color:#5d6a80;font-size:12px;font-weight:700;">Για την ασφάλειά σας</p>'
			. '<p style="margin:0 0 14px;font-size:13px;line-height:1.7;"><strong>Μην κοινοποιήσετε αυτόν τον κωδικό σε κανέναν.</strong> Η ομάδα του MyBusiness.gr δεν θα σας ζητήσει ποτέ τον κωδικό πρόσβασής σας, το OTP, τα στοιχεία της κάρτας σας ή πληροφορίες του τραπεζικού σας λογαριασμού.</p>'
			. '<p style="margin:0 0 24px;font-size:13px;line-height:1.7;">Αν δεν πραγματοποιήσατε εσείς αυτό το αίτημα, μην χρησιμοποιήσετε τον κωδικό και επικοινωνήστε άμεσα μαζί μας στο <a href="mailto:mail@dazzlink.gr" style="color:#176be9;font-weight:700;text-decoration:none;">mail@dazzlink.gr</a>.</p>'
			. '<p style="margin:0;font-size:14px;line-height:1.7;">Με εκτίμηση,<br><strong>Η ομάδα MyBusiness.gr</strong></p>'
			. '</td></tr></table></td></tr></table></body></html>';
	}

	private static function otp_email_plain( string $code ): string {
		return "Αγαπητέ πελάτη,\n\nΛάβαμε ένα αίτημα σύνδεσης στο MyBusiness Control Panel.\nΓια να ολοκληρώσετε με ασφάλεια τη σύνδεσή σας, χρησιμοποιήστε τον παρακάτω κωδικό επαλήθευσης μίας χρήσης (OTP).\nΟ κωδικός ισχύει για 5 λεπτά από την αποστολή του.\n\nΚωδικός επαλήθευσης:\n{$code}\n\n---\n\nΓια την ασφάλειά σας\nΜην κοινοποιήσετε αυτόν τον κωδικό σε κανέναν. Η ομάδα του MyBusiness.gr δεν θα σας ζητήσει ποτέ τον κωδικό πρόσβασής σας, το OTP, τα στοιχεία της κάρτας σας ή πληροφορίες του τραπεζικού σας λογαριασμού.\n\nΑν δεν πραγματοποιήσατε εσείς αυτό το αίτημα, μην χρησιμοποιήσετε τον κωδικό και επικοινωνήστε άμεσα μαζί μας στο mail@dazzlink.gr.\n\nΜε εκτίμηση,\nΗ ομάδα MyBusiness.gr";
	}

	private static function verify_otp(): void {
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mbcp_nonce'] ?? '' ) ), 'mbcp_verify_otp' ) ) {
			self::auth_redirect( 'session' );
		}
		self::check_security( 'verify_otp' );
		$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_POST['otp_token'] ?? '' ) );
		$code  = preg_replace( '/\D/', '', (string) wp_unslash( $_POST['otp_code'] ?? '' ) );
		$key   = 'mbcp_otp_' . hash( 'sha256', $token );
		$data  = get_transient( $key );
		if ( ! $token || ! is_array( $data ) || time() > absint( $data['expires'] ?? 0 ) ) {
			delete_transient( $key );
			self::auth_redirect( 'expired' );
		}
		self::$active_login_page_id = absint( $data['login_page_id'] ?? self::$active_login_page_id );
		$data['attempts'] = absint( $data['attempts'] ?? 0 ) + 1;
		if ( 6 !== strlen( $code ) || ! wp_check_password( $code, (string) $data['hash'] ) ) {
			if ( $data['attempts'] >= self::MAX_OTP_ATTEMPTS ) {
				delete_transient( $key );
				self::auth_redirect( 'expired' );
			}
			set_transient( $key, $data, max( 1, absint( $data['expires'] ) - time() ) );
			wp_safe_redirect( add_query_arg( array( 'mbcp_otp' => rawurlencode( $token ), 'mbcp_login_error' => 'otp' ), self::active_login_url() ) );
			exit;
		}
		$user = get_user_by( 'id', absint( $data['user_id'] ) );
		delete_transient( $key );
		if ( ! $user ) {
			self::auth_redirect( 'expired' );
		}
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true, is_ssl() );
		do_action( 'wp_login', $user->user_login, $user );
		wp_safe_redirect( MBCP_Plugin::dashboard_url() );
		exit;
	}

	private static function rate_key( string $scope ): string {
		$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? 'unknown' ) );
		return 'mbcp_rate_' . $scope . '_' . hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) );
	}

	private static function auth_redirect( string $error ): void {
		$args = array( 'mbcp_login_error' => sanitize_key( $error ) );
		if ( 'verify_otp' === ( $_POST['mbcp_action'] ?? '' ) && is_string( $_POST['otp_token'] ?? null ) ) {
			$args['mbcp_otp'] = preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_POST['otp_token'] ) );
		}
		if ( 'request_password_reset' === ( $_POST['mbcp_action'] ?? '' ) ) {
			$args['mbcp_recover'] = '1';
		}
		if ( 'start_demo' === ( $_POST['mbcp_action'] ?? '' ) ) {
			$args['mbcp_demo'] = '1';
		}
		wp_safe_redirect( add_query_arg( $args, self::active_login_url() ) );
		exit;
	}

	private static function active_login_url(): string {
		$page_id = self::$active_login_page_id;
		$page    = $page_id ? get_post( $page_id ) : null;
		if ( $page instanceof WP_Post && 'page' === $page->post_type && 'publish' === $page->post_status && has_shortcode( $page->post_content, 'mybusiness_login' ) ) {
			return get_permalink( $page );
		}
		return MBCP_Plugin::login_url();
	}

	public static function login_screen(): string {
		$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['mbcp_otp'] ?? '' ) );
		$error = sanitize_key( wp_unslash( $_GET['mbcp_login_error'] ?? '' ) );
		$recovery = sanitize_key( wp_unslash( $_GET['mbcp_recovery'] ?? '' ) );
		$recover = ! $token && ( ! empty( $_GET['mbcp_recover'] ) || $recovery );
		$login_page_id = get_queried_object_id();
		self::$active_login_page_id = $login_page_id;
		$current_login_url = self::active_login_url();
		$demo_login = MBCP_Demo::enabled() && '1' === sanitize_text_field( wp_unslash( $_GET['mbcp_demo'] ?? '' ) );
		// Ο χρόνος λήξης διαβάζεται από τον server, ώστε το timer να μένει σωστό και μετά από ανανέωση της σελίδας.
		$otp_data    = $token ? get_transient( 'mbcp_otp_' . hash( 'sha256', $token ) ) : false;
		$otp_expires = is_array( $otp_data ) ? absint( $otp_data['expires'] ?? 0 ) : 0;
		$messages = array( 'security' => 'Η επαλήθευση ασφαλείας δεν ολοκληρώθηκε. Ανανεώστε τη σελίδα και δοκιμάστε ξανά.', 'credentials' => 'Τα στοιχεία σύνδεσης δεν είναι σωστά.', 'access' => 'Ο λογαριασμός δεν είναι ενεργός πελάτης του MyBusiness.', 'rate' => 'Έγιναν πολλές προσπάθειες. Δοκιμάστε ξανά αργότερα.', 'mail' => 'Δεν ήταν δυνατή η αποστολή email. Επικοινωνήστε με την υποστήριξη.', 'expired' => 'Ο κωδικός έληξε. Ξεκινήστε ξανά.', 'otp' => 'Ο κωδικός δεν είναι σωστός.', 'session' => 'Η συνεδρία έληξε. Δοκιμάστε ξανά.', 'demo_disabled' => 'Το demo περιβάλλον δεν είναι ενεργό.', 'demo_rate' => 'Έχετε δημιουργήσει πολλές demo συνεδρίες. Δοκιμάστε ξανά αργότερα.', 'demo_limit' => 'Όλες οι διαθέσιμες demo θέσεις χρησιμοποιούνται. Δοκιμάστε ξανά σε λίγα λεπτά.', 'demo_templates' => 'Δεν υπάρχει διαθέσιμο πρότυπο για το demo.', 'demo_create' => 'Δεν ήταν δυνατή η δημιουργία της demo συνεδρίας.', 'demo_expired' => 'Η demo συνεδρία ολοκληρώθηκε και τα προσωρινά δεδομένα διαγράφηκαν.' );
		ob_start(); ?>
		<div id="mbcp-standalone-login"><div class="mbcp-auth-shell">
			<section class="mbcp-auth-brand" aria-label="Panel Διαχείρισης">
				<a class="mbcp-auth-wordmark" href="<?php echo esc_url( home_url( '/' ) ); ?>">mybusiness<span>.gr</span></a>
				<div class="mbcp-auth-brand-copy">
					<span>Panel Διαχείρισης</span>
					<h1>Η εταιρική σας παρουσία,<br>πάντα ενημερωμένη.</h1>
					<p>Το MyBusiness προσφέρει έναν εύκολο και γρήγορο τρόπο δημιουργίας και αυτόματης ενημέρωσης της εταιρικής σας ιστοσελίδας, βοηθώντας τις νέες επιχειρήσεις να καλύπτουν τις ανάγκες εταιρικής παρουσίας και δημοσιότητας που προβλέπονται για τη νομική τους μορφή.</p>
				</div>
				<small><i></i> <?php echo $demo_login ? 'Προσωρινή demo συνεδρία' : 'Ασφαλής σύνδεση δύο βημάτων'; ?></small>
			</section>
			<section class="mbcp-auth-panel">
				<div class="mbcp-auth-card">
					<header class="mbcp-auth-card-head"><span class="mbcp-auth-kicker"><?php echo $token ? 'ΒΗΜΑ 2 ΑΠΟ 2' : ( $recover ? 'ΑΝΑΚΤΗΣΗ ΠΡΟΣΒΑΣΗΣ' : ( $demo_login ? 'LIVE DEMO' : 'ΣΥΝΔΕΣΗ ΠΕΛΑΤΩΝ' ) ); ?></span><h2><?php echo $token ? 'Ελέγξτε το email σας' : ( $recover ? 'Ξεχάσατε τα στοιχεία σας;' : ( $demo_login ? 'Δοκιμάστε το MyBusiness' : 'Καλώς ήρθατε' ) ); ?></h2><p><?php echo $token ? 'Πληκτρολογήστε τον εξαψήφιο κωδικό που σας στείλαμε.' : ( $recover ? 'Εισάγετε το username ή το email του λογαριασμού σας.' : ( $demo_login ? 'Ξεκινήστε με ένα κλικ, χωρίς λογαριασμό ή OTP.' : 'Συνδεθείτε για να συνεχίσετε στο Panel Διαχείρισης.' ) ); ?></p></header>
					<?php if ( $error && isset( $messages[ $error ] ) ) : ?><div class="mbcp-auth-error" role="alert"><span>!</span><p><?php echo esc_html( $messages[ $error ] ); ?></p></div><?php endif; ?>
					<?php if ( 'sent' === $recovery ) : ?><div class="mbcp-auth-success" role="status"><span>✓</span><p>Αν τα στοιχεία αντιστοιχούν σε λογαριασμό πελάτη, στείλαμε email που αναφέρει το username και περιέχει σύνδεσμο ορισμού νέου κωδικού.</p></div><?php elseif ( 'rate' === $recovery ) : ?><div class="mbcp-auth-error" role="alert"><span>!</span><p>Έγιναν πολλές προσπάθειες ανάκτησης. Δοκιμάστε ξανά αργότερα.</p></div><?php endif; ?>
					<?php if ( $token ) : ?>
						<form method="post" class="mbcp-auth-form uk-form-stacked" data-mbcp-auth-form>
							<?php wp_nonce_field( 'mbcp_verify_otp', 'mbcp_nonce' ); self::security_fields( 'verify_otp' ); ?>
							<input type="hidden" name="mbcp_action" value="verify_otp"><input type="hidden" name="otp_token" value="<?php echo esc_attr( $token ); ?>"><input type="hidden" name="mbcp_login_page_id" value="<?php echo esc_attr( $login_page_id ); ?>">
							<div class="mbcp-auth-field mbcp-auth-field--otp">
								<label class="uk-form-label" for="mbcp-otp-code">Κωδικός επαλήθευσης</label>
								<div class="mbcp-otp-control" data-mbcp-otp-control>
									<input id="mbcp-otp-code" class="mbcp-otp-input" name="otp_code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required autofocus aria-describedby="mbcp-otp-help">
									<div class="mbcp-otp-boxes" aria-hidden="true">
										<?php for ( $otp_box = 0; $otp_box < 6; $otp_box++ ) : ?><span data-mbcp-otp-box></span><?php endfor; ?>
									</div>
								</div>
								<small id="mbcp-otp-help">Ο κωδικός ισχύει για 5 λεπτά.</small>
								<div class="mbcp-otp-timer" data-mbcp-otp-timer data-expires="<?php echo esc_attr( $otp_expires ); ?>" data-now="<?php echo esc_attr( time() ); ?>" data-ttl="<?php echo esc_attr( self::OTP_TTL ); ?>">
									<div class="mbcp-otp-timer-head"><span data-mbcp-otp-timer-label>Ο κωδικός λήγει σε</span><strong data-mbcp-otp-time role="timer" aria-live="off"><?php echo esc_html( gmdate( 'i:s', max( 0, $otp_expires - time() ) ) ); ?></strong></div>
									<div class="mbcp-otp-timer-track" aria-hidden="true"><i data-mbcp-otp-bar style="width:<?php echo esc_attr( $otp_expires ? min( 100, max( 0, round( ( $otp_expires - time() ) / self::OTP_TTL * 100, 2 ) ) ) : 0 ); ?>%"></i></div>
									<p class="mbcp-otp-expired" data-mbcp-otp-expired hidden role="alert">Ο κωδικός έληξε. <a href="<?php echo esc_url( $current_login_url ); ?>">Ζητήστε νέο κωδικό</a>.</p>
								</div>
							</div>
							<?php self::turnstile_field( 'verify_otp' ); ?>
							<button class="mbcp-auth-submit uk-button uk-button-primary" type="submit"><span>Επαλήθευση & είσοδος</span><i aria-hidden="true">→</i></button>
						</form>
						<a class="mbcp-auth-back" href="<?php echo esc_url( $current_login_url ); ?>">← Επιστροφή στη σύνδεση</a>
					<?php elseif ( $recover ) : ?>
						<form method="post" class="mbcp-auth-form uk-form-stacked" data-mbcp-auth-form>
							<?php wp_nonce_field( 'mbcp_request_password_reset', 'mbcp_nonce' ); self::security_fields( 'request_password_reset' ); ?>
							<input type="hidden" name="mbcp_action" value="request_password_reset"><input type="hidden" name="mbcp_login_page_id" value="<?php echo esc_attr( $login_page_id ); ?>">
							<div class="mbcp-auth-field"><label class="uk-form-label" for="mbcp-recovery-identity">Username ή email</label><input class="uk-input" id="mbcp-recovery-identity" name="identity" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" required placeholder="username ή name@company.gr"></div>
							<?php self::turnstile_field( 'request_password_reset' ); ?>
							<button class="mbcp-auth-submit uk-button uk-button-primary" type="submit"><span>Αποστολή email ανάκτησης</span><i aria-hidden="true">→</i></button>
						</form>
						<a class="mbcp-auth-back" href="<?php echo esc_url( $current_login_url ); ?>">← Επιστροφή στη σύνδεση</a>
					<?php elseif ( $demo_login ) : ?>
						<form method="post" class="mbcp-auth-form" data-mbcp-auth-form>
							<?php wp_nonce_field( 'mbcp_start_demo', 'mbcp_nonce' ); self::security_fields( 'start_demo' ); ?>
							<input type="hidden" name="mbcp_action" value="start_demo"><input type="hidden" name="mbcp_login_page_id" value="<?php echo esc_attr( $login_page_id ); ?>">
							<p>Η ιδιωτική συνεδρία διαρκεί <?php echo esc_html( MBCP_Demo::duration_minutes() ); ?> λεπτά. Τα προσωρινά δεδομένα διαγράφονται αυτόματα.</p>
							<?php self::turnstile_field( 'start_demo' ); ?>
							<button class="mbcp-auth-submit uk-button uk-button-primary" type="submit"><span>Έναρξη demo</span><i aria-hidden="true">→</i></button>
						</form>
						<a class="mbcp-auth-back" href="<?php echo esc_url( $current_login_url ); ?>">← Σύνδεση πελάτη</a>
					<?php else : ?>
						<form method="post" class="mbcp-auth-form uk-form-stacked" data-mbcp-auth-form>
							<?php wp_nonce_field( 'mbcp_request_otp', 'mbcp_nonce' ); self::security_fields( 'request_otp' ); ?>
							<input type="hidden" name="mbcp_action" value="request_otp"><input type="hidden" name="mbcp_login_page_id" value="<?php echo esc_attr( $login_page_id ); ?>">
							<div class="mbcp-auth-field"><label class="uk-form-label" for="mbcp-login-name">Username ή email</label><input class="uk-input" id="mbcp-login-name" name="login" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" required placeholder="name@company.gr" ></div>
							<div class="mbcp-auth-field"><label class="uk-form-label" for="mbcp-login-password">Κωδικός πρόσβασης</label><div class="mbcp-password-control"><input class="uk-input" id="mbcp-login-password" type="password" name="password" autocomplete="current-password" required placeholder="Εισάγετε τον κωδικό σας" ><button type="button" data-mbcp-password-toggle aria-controls="mbcp-login-password" aria-label="Εμφάνιση κωδικού"><span>Προβολή</span></button></div></div>
							<?php self::turnstile_field( 'request_otp' ); ?>
							<button class="mbcp-auth-submit uk-button uk-button-primary" type="submit"><span>Συνέχεια</span><i aria-hidden="true">→</i></button>
						</form>
						<a class="mbcp-auth-recovery-link" href="<?php echo esc_url( add_query_arg( 'mbcp_recover', '1', $current_login_url ) ); ?>">Ξέχασα το username ή τον κωδικό μου</a>
						<p class="mbcp-auth-security"><span>✓</span> Στο επόμενο βήμα θα λάβετε εξαψήφιο κωδικό στο email σας.</p>
						<p class="mbcp-auth-requirement">Για τη σύνδεση απαιτούνται ενεργό πακέτο MyBusiness και λογαριασμός πελάτη.</p>
					<?php endif; ?>
				</div>
			</section>
		</div></div>
		<?php return (string) ob_get_clean();
	}
}
