<?php
defined( 'ABSPATH' ) || exit;

/**
 * Web Push για την ομάδα υποστήριξης.
 *
 * Όταν ένας πελάτης γράφει σε ticket, κάθε administrator που έχει ενεργοποιήσει τις
 * ειδοποιήσεις συστήματος λαμβάνει push ακόμη και όταν η καρτέλα του Panel είναι
 * κλειστή (αρκεί να τρέχει ο browser). Το push στέλνεται χωρίς payload: ο service worker
 * ζητά το τελευταίο μη αναγνωσμένο μήνυμα από τον server με τα cookies του administrator,
 * οπότε δεν χρειάζεται κρυπτογράφηση περιεχομένου ούτε εξωτερική βιβλιοθήκη. Η
 * ταυτοποίηση προς την υπηρεσία push γίνεται με VAPID (ES256).
 */
final class MBCP_Push {
	private const KEYS_OPTION = 'mbcp_push_vapid';
	private const SUBS_META   = '_mbcp_push_subscriptions';
	private const MAX_SUBS    = 10;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'serve_service_worker' ), 1 );
		add_action( 'wp_ajax_mbcp_push_subscribe', array( __CLASS__, 'ajax_subscribe' ) );
		add_action( 'wp_ajax_mbcp_push_unsubscribe', array( __CLASS__, 'ajax_unsubscribe' ) );
		add_action( 'wp_ajax_mbcp_push_latest', array( __CLASS__, 'ajax_latest' ) );
	}

	public static function supported(): bool {
		return function_exists( 'openssl_pkey_new' ) && function_exists( 'openssl_sign' ) && defined( 'OPENSSL_KEYTYPE_EC' );
	}

	public static function service_worker_url(): string {
		return add_query_arg( 'mbcp_push_sw', '1', home_url( '/' ) );
	}

	/** Δημόσιο κλειδί VAPID σε base64url (σημείο P-256 χωρίς συμπίεση, 65 bytes). */
	public static function public_key(): string {
		return (string) ( self::keys()['public'] ?? '' );
	}

	private static function keys(): array {
		$keys = get_option( self::KEYS_OPTION );
		if ( is_array( $keys ) && ! empty( $keys['private'] ) && ! empty( $keys['public'] ) ) {
			return $keys;
		}
		if ( ! self::supported() ) {
			return array();
		}
		$resource = openssl_pkey_new( array( 'curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC ) );
		if ( ! $resource || ! openssl_pkey_export( $resource, $private_pem ) ) {
			return array();
		}
		$details = openssl_pkey_get_details( $resource );
		if ( empty( $details['ec']['x'] ) || empty( $details['ec']['y'] ) ) {
			return array();
		}
		$keys = array(
			'private' => $private_pem,
			'public'  => self::base64url( "\x04" . str_pad( $details['ec']['x'], 32, "\0", STR_PAD_LEFT ) . str_pad( $details['ec']['y'], 32, "\0", STR_PAD_LEFT ) ),
		);
		update_option( self::KEYS_OPTION, $keys, false );
		return $keys;
	}

	public static function base64url( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	/** Μετατροπή υπογραφής ECDSA από DER (OpenSSL) σε R||S 64 bytes, όπως απαιτεί το JWT ES256. */
	public static function der_to_raw_signature( string $der ): string {
		$offset = 2;
		if ( ord( $der[1] ) & 0x80 ) {
			$offset += ord( $der[1] ) & 0x7f;
		}
		$parts = array();
		for ( $i = 0; $i < 2; $i++ ) {
			$length  = ord( $der[ $offset + 1 ] );
			$integer = substr( $der, $offset + 2, $length );
			$parts[] = str_pad( ltrim( $integer, "\0" ), 32, "\0", STR_PAD_LEFT );
			$offset += 2 + $length;
		}
		return $parts[0] . $parts[1];
	}

	public static function vapid_jwt( string $endpoint, string $private_pem, int $now = 0 ): string {
		$now   = $now ?: time();
		$parts = wp_parse_url( $endpoint );
		$aud   = ( $parts['scheme'] ?? 'https' ) . '://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		$input = self::base64url( (string) wp_json_encode( array( 'typ' => 'JWT', 'alg' => 'ES256' ) ) ) . '.' . self::base64url( (string) wp_json_encode( array( 'aud' => $aud, 'exp' => $now + 12 * HOUR_IN_SECONDS, 'sub' => 'mailto:support@mybusiness.gr' ), JSON_UNESCAPED_SLASHES ) );
		if ( ! openssl_sign( $input, $der, $private_pem, OPENSSL_ALGO_SHA256 ) ) {
			return '';
		}
		return $input . '.' . self::base64url( self::der_to_raw_signature( $der ) );
	}

	public static function serve_service_worker(): void {
		if ( ! isset( $_GET['mbcp_push_sw'] ) ) {
			return;
		}
		nocache_headers();
		header( 'Content-Type: application/javascript; charset=utf-8' );
		header( 'Service-Worker-Allowed: /' );
		$ajax     = wp_json_encode( admin_url( 'admin-ajax.php' ) );
		$fallback = wp_json_encode( MBCP_Plugin::support_admin_url() );
		echo <<<JS
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
self.addEventListener('push', (event) => {
	event.waitUntil((async () => {
		let data = {};
		try {
			const response = await fetch({$ajax}, { method: 'POST', credentials: 'include', body: new URLSearchParams({ action: 'mbcp_push_latest' }) });
			const result = await response.json();
			if (result && result.success) data = result.data || {};
		} catch (error) {}
		await self.registration.showNotification(data.title || 'Νέο μήνυμα υποστήριξης', {
			body: data.body || 'Υπάρχει νέα ενημέρωση σε ticket.',
			tag: data.tag || 'mbcp-support',
			renotify: true,
			requireInteraction: true,
			icon: data.icon || undefined,
			data: { url: data.url || {$fallback} }
		});
	})());
});
self.addEventListener('notificationclick', (event) => {
	event.notification.close();
	const url = (event.notification.data && event.notification.data.url) || {$fallback};
	event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
		for (const client of windows) {
			if (client.url === url && 'focus' in client) return client.focus();
		}
		return self.clients.openWindow(url);
	}));
});
JS;
		exit;
	}

	public static function ajax_subscribe(): void {
		check_ajax_referer( 'mbcp_ticket_live', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Οι ειδοποιήσεις push είναι διαθέσιμες μόνο για την ομάδα υποστήριξης.' ), 403 );
		}
		$endpoint = esc_url_raw( wp_unslash( $_POST['endpoint'] ?? '' ), array( 'https' ) );
		if ( ! $endpoint || 'https' !== wp_parse_url( $endpoint, PHP_URL_SCHEME ) ) {
			wp_send_json_error( array( 'message' => 'Μη έγκυρη συνδρομή ειδοποιήσεων.' ), 422 );
		}
		$user_id = get_current_user_id();
		$subs    = self::subscriptions( $user_id );
		$subs[ md5( $endpoint ) ] = array( 'endpoint' => $endpoint, 'created' => time() );
		if ( count( $subs ) > self::MAX_SUBS ) {
			$subs = array_slice( $subs, -self::MAX_SUBS, null, true );
		}
		update_user_meta( $user_id, self::SUBS_META, $subs );
		wp_send_json_success( array( 'subscribed' => true ) );
	}

	public static function ajax_unsubscribe(): void {
		check_ajax_referer( 'mbcp_ticket_live', 'nonce' );
		$endpoint = esc_url_raw( wp_unslash( $_POST['endpoint'] ?? '' ), array( 'https' ) );
		$user_id  = get_current_user_id();
		$subs     = self::subscriptions( $user_id );
		unset( $subs[ md5( $endpoint ) ] );
		update_user_meta( $user_id, self::SUBS_META, $subs );
		wp_send_json_success( array( 'subscribed' => false ) );
	}

	/** Καλείται από τον service worker με τα cookies του administrator. Μόνο ανάγνωση. */
	public static function ajax_latest(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		wp_send_json_success( MBCP_Tickets::push_summary() );
	}

	private static function subscriptions( int $user_id ): array {
		$subs = get_user_meta( $user_id, self::SUBS_META, true );
		return is_array( $subs ) ? $subs : array();
	}

	/** Push σε όλους τους administrators που έχουν ενεργοποιήσει ειδοποιήσεις. */
	public static function notify_support_team(): void {
		$keys = self::keys();
		if ( empty( $keys['private'] ) ) {
			return;
		}
		$user_ids = get_users( array( 'fields' => 'ID', 'meta_key' => self::SUBS_META, 'meta_compare' => 'EXISTS', 'number' => 50 ) );
		foreach ( $user_ids as $user_id ) {
			$user_id = (int) $user_id;
			if ( ! user_can( $user_id, 'manage_options' ) ) {
				continue;
			}
			$subs    = self::subscriptions( $user_id );
			$changed = false;
			foreach ( $subs as $key => $sub ) {
				$status = self::send( (string) ( $sub['endpoint'] ?? '' ), $keys );
				if ( in_array( $status, array( 404, 410 ), true ) ) {
					unset( $subs[ $key ] );
					$changed = true;
				}
			}
			if ( $changed ) {
				update_user_meta( $user_id, self::SUBS_META, $subs );
			}
		}
	}

	private static function send( string $endpoint, array $keys ): int {
		$jwt = $endpoint ? self::vapid_jwt( $endpoint, (string) $keys['private'] ) : '';
		if ( ! $jwt ) {
			return 0;
		}
		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 4,
				'headers' => array(
					'TTL'           => '300',
					'Urgency'       => 'high',
					'Content-Length'=> '0',
					'Authorization' => 'vapid t=' . $jwt . ', k=' . $keys['public'],
				),
				'body'    => '',
			)
		);
		return is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	}
}
