<?php
defined( 'ABSPATH' ) || exit;

/**
 * Κύκλος ζωής του ετήσιου πακέτου.
 *
 * Όταν περάσει το `_mbcp_renewal_date` χωρίς πληρωμή, όλες οι εταιρείες του πελάτη
 * μεταφέρονται στον κάδο και διαγράφονται οριστικά μετά από 30 ημέρες από το
 * υπάρχον `MBCP_Dashboard::cleanup_expired_companies()`. Ο λογαριασμός μένει ενεργός
 * για σύνδεση και ανανέωση. Με την ανανέωση μέσα στις 30 ημέρες οι εταιρείες
 * επανέρχονται αυτόματα, μέχρι το πλήθος των αδειών του νέου πακέτου.
 */
final class MBCP_Lifecycle {
	public const GRACE_DAYS     = 30;
	public const REASON_META    = '_mbcp_trashed_reason';
	public const REASON_EXPIRED = 'package_expired';
	public const REASON_REFUND  = 'order_refunded';
	public const EXPIRED_META   = '_mbcp_package_expired_at';

	public static function init(): void {
		// Πριν από το cleanup_expired_companies (προτεραιότητα 10) του ίδιου cron.
		add_action( 'mbcp_daily_cleanup', array( __CLASS__, 'expire_due_packages' ), 5 );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'handle_refund' ), 20 );
	}

	/** Λογαριασμοί admin και demo δεν υπόκεινται στη λήξη πακέτου. */
	private static function is_managed_customer( int $user_id ): bool {
		return $user_id > 0 && ! user_can( $user_id, 'manage_options' ) && ! MBCP_Demo::is_demo_user( $user_id );
	}

	public static function package_expired( int $user_id ): bool {
		if ( ! self::is_managed_customer( $user_id ) ) {
			return false;
		}
		$renewal = absint( get_user_meta( $user_id, '_mbcp_renewal_date', true ) );
		return $renewal > 0 && $renewal <= time();
	}

	public static function owner_package_expired( int $company_id ): bool {
		return self::package_expired( (int) get_post_field( 'post_author', $company_id ) );
	}

	public static function is_expiry_trash( int $company_id ): bool {
		return 'trash' === get_post_status( $company_id ) && self::REASON_EXPIRED === (string) get_post_meta( $company_id, self::REASON_META, true );
	}

	/** Ημερομηνία οριστικής διαγραφής για εταιρεία στον κάδο (0 αν δεν είναι στον κάδο). */
	public static function deletion_date( int $company_id ): int {
		$trashed_at = absint( get_post_meta( $company_id, '_mbcp_trashed_at', true ) );
		return $trashed_at ? $trashed_at + self::GRACE_DAYS * DAY_IN_SECONDS : 0;
	}

	/** Καθημερινό cron: εντοπίζει πακέτα που έληξαν και δεν έχουν ακόμη επεξεργαστεί. */
	public static function expire_due_packages(): void {
		$user_ids = get_users(
			array(
				'fields'     => 'ID',
				'number'     => 200,
				'meta_query' => array(
					'relation' => 'AND',
					array(
						'key'     => '_mbcp_renewal_date',
						'value'   => array( 1, time() ),
						'compare' => 'BETWEEN',
						'type'    => 'NUMERIC',
					),
					array(
						'key'     => self::EXPIRED_META,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		foreach ( $user_ids as $user_id ) {
			self::expire_user_package( (int) $user_id );
		}
	}

	/**
	 * Φέρνει τον λογαριασμό σε συμφωνία με την ημερομηνία ανανέωσης. Καλείται στο Panel,
	 * στα δημόσια subdomains και μετά από χειροκίνητη αλλαγή της λήξης από administrator,
	 * ώστε η λήξη να ισχύει αμέσως και όχι μόνο στο επόμενο cron.
	 */
	public static function sync_user( int $user_id ): void {
		if ( ! self::is_managed_customer( $user_id ) ) {
			return;
		}
		if ( self::package_expired( $user_id ) ) {
			self::expire_user_package( $user_id );
		} elseif ( metadata_exists( 'user', $user_id, self::EXPIRED_META ) ) {
			$capacity = absint( MBCP_WooCommerce::license_snapshot( $user_id )['capacity'] ?? 0 );
			self::restore_after_renewal( $user_id, $capacity );
		}
	}

	public static function expire_user_package( int $user_id ): void {
		if ( ! self::package_expired( $user_id ) ) {
			return;
		}
		$now          = time();
		$first_expiry = ! metadata_exists( 'user', $user_id, self::EXPIRED_META );
		$company_ids  = get_posts(
			array(
				'post_type'      => 'mbcp_company',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'author'         => $user_id,
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		self::trash_companies( $company_ids, self::REASON_EXPIRED );
		if ( $first_expiry ) {
			update_user_meta( $user_id, self::EXPIRED_META, $now );
			self::send_expiry_email( $user_id, count( $company_ids ), $now + self::GRACE_DAYS * DAY_IN_SECONDS );
		}
	}

	/** Μεταφέρει εταιρείες στον κάδο με αιτιολογία συστήματος. Η προθεσμία των 30 ημερών μετρά από τώρα. */
	private static function trash_companies( array $company_ids, string $reason ): int {
		$now     = time();
		$trashed = 0;
		foreach ( $company_ids as $company_id ) {
			$company_id = (int) $company_id;
			update_post_meta( $company_id, '_mbcp_trashed_at', $now );
			update_post_meta( $company_id, '_mbcp_previous_status', (string) get_post_status( $company_id ) );
			update_post_meta( $company_id, self::REASON_META, $reason );
			$result = wp_update_post( array( 'ID' => $company_id, 'post_status' => 'trash' ), true );
			if ( is_wp_error( $result ) ) {
				delete_post_meta( $company_id, '_mbcp_trashed_at' );
				delete_post_meta( $company_id, '_mbcp_previous_status' );
				delete_post_meta( $company_id, self::REASON_META );
				continue;
			}
			++$trashed;
		}
		return $trashed;
	}

	/** Ενεργές εταιρείες του πελάτη, οι πιο πρόσφατες πρώτες. */
	private static function active_company_ids( int $user_id ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'mbcp_company',
					'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
					'author'         => $user_id,
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			)
		);
	}

	/**
	 * Πλήρης επιστροφή χρημάτων παραγγελίας MyBusiness.
	 *
	 * Αγορά ή ανανέωση πακέτου: οι εταιρείες πηγαίνουν στον κάδο (30 ημέρες), οι άδειες
	 * μηδενίζονται και το πακέτο σημειώνεται ως ληγμένο, ώστε ο πελάτης να μπορεί να
	 * αγοράσει ξανά. Αναβάθμιση: το πακέτο επιστρέφει στο προηγούμενο μέγεθος και όσες
	 * εταιρείες περισσεύουν πηγαίνουν στον κάδο. Η οριστική διαγραφή του λογαριασμού
	 * μένει απόφαση του administrator και καθαρίζει ό,τι απομένει.
	 */
	public static function handle_refund( int $order_id ): void {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
		if ( ! $order || ! $order->get_meta( '_mbcp_slots_granted', true ) || $order->get_meta( '_mbcp_refund_processed', true ) ) {
			return;
		}
		$user_id = (int) $order->get_user_id();
		if ( ! self::is_managed_customer( $user_id ) ) {
			return;
		}
		$from           = absint( $order->get_meta( '_mbcp_upgrade_from', true ) );
		$renewal_before = absint( $order->get_meta( '_mbcp_renewal_before', true ) );
		if ( 'yes' === (string) $order->get_meta( '_mbcp_bundle_upgrade', true ) && $from > 0 ) {
			$note = self::revert_upgrade( $user_id, $order, $from );
		} elseif ( 'yes' === (string) $order->get_meta( '_mbcp_package_renewal', true ) && $renewal_before ) {
			// Πρόωρη ανανέωση: επιστρέφει μόνο η προηγούμενη ημερομηνία λήξης· η τρέχουσα πληρωμένη περίοδος μένει.
			update_user_meta( $user_id, '_mbcp_renewal_date', $renewal_before );
			$note = sprintf( 'επιστροφή χρημάτων πρόωρης ανανέωσης· η λήξη επανήλθε στις %s.', wp_date( 'd/m/Y', $renewal_before ) );
		} else {
			$note = self::revoke_package( $user_id );
		}
		$order->update_meta_data( '_mbcp_refund_processed', time() );
		$order->add_order_note( 'MyBusiness: ' . $note );
		$order->save();
	}

	private static function revoke_package( int $user_id ): string {
		$trashed = self::trash_companies( self::active_company_ids( $user_id ), self::REASON_REFUND );
		update_user_meta( $user_id, '_mbcp_company_credits', 0 );
		update_user_meta( $user_id, '_mbcp_company_activations', 0 );
		foreach ( array( '_mbcp_package_capacity', '_mbcp_bundle_size', '_mbcp_bundle_annual_value', '_mbcp_package_name', '_mbcp_pending_upgrade_order' ) as $key ) {
			delete_user_meta( $user_id, $key );
		}
		// Ληγμένο πακέτο χωρίς email λήξης: ο πελάτης βλέπει ότι δεν έχει ενεργό πακέτο και μπορεί να αγοράσει ξανά.
		update_user_meta( $user_id, '_mbcp_renewal_date', time() );
		update_user_meta( $user_id, self::EXPIRED_META, time() );
		return sprintf( 'επιστροφή χρημάτων· οι άδειες μηδενίστηκαν και %d εταιρείες μεταφέρθηκαν στον κάδο για %d ημέρες. Η διαγραφή του λογαριασμού γίνεται από τους Χρήστες.', $trashed, self::GRACE_DAYS );
	}

	private static function revert_upgrade( int $user_id, $order, int $from ): string {
		$active = self::active_company_ids( $user_id );
		$excess = array_slice( $active, 0, max( 0, count( $active ) - $from ) );
		$trashed = self::trash_companies( $excess, self::REASON_REFUND );
		$remaining = count( $active ) - $trashed;
		update_user_meta( $user_id, '_mbcp_company_credits', max( 0, $from - $remaining ) );
		update_user_meta( $user_id, '_mbcp_company_activations', $remaining );
		update_user_meta( $user_id, '_mbcp_package_capacity', $from );
		if ( $from >= 5 ) {
			update_user_meta( $user_id, '_mbcp_bundle_size', $from );
			update_user_meta( $user_id, '_mbcp_bundle_annual_value', MBCP_WooCommerce::annual_price( $from ) );
		} else {
			delete_user_meta( $user_id, '_mbcp_bundle_size' );
			delete_user_meta( $user_id, '_mbcp_bundle_annual_value' );
		}
		$renewal_before = absint( $order->get_meta( '_mbcp_upgrade_renewal_before', true ) );
		if ( 'restart' === (string) $order->get_meta( '_mbcp_upgrade_mode', true ) && $renewal_before ) {
			update_user_meta( $user_id, '_mbcp_renewal_date', $renewal_before );
		}
		MBCP_WooCommerce::license_snapshot( $user_id );
		return sprintf( 'επιστροφή χρημάτων αναβάθμισης· το πακέτο επανήλθε σε %d άδειες και %d εταιρείες μεταφέρθηκαν στον κάδο.', $from, $trashed );
	}

	/**
	 * Επαναφέρει τις εταιρείες που έφυγαν στον κάδο λόγω λήξης, μέχρι $limit εταιρείες,
	 * ξεκινώντας από τις πιο πρόσφατες. Όσες περισσεύουν μένουν στον κάδο και μπορούν να
	 * επανέλθουν χειροκίνητα με διαθέσιμη άδεια. Επιστρέφει το πλήθος που επανήλθε.
	 */
	public static function restore_after_renewal( int $user_id, int $limit ): int {
		delete_user_meta( $user_id, self::EXPIRED_META );
		if ( $limit < 1 ) {
			return 0;
		}
		$company_ids = get_posts(
			array(
				'post_type'      => 'mbcp_company',
				'post_status'    => 'trash',
				'author'         => $user_id,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'date',
				'order'          => 'DESC',
				'meta_key'       => self::REASON_META,
				'meta_value'     => self::REASON_EXPIRED,
			)
		);
		$restored = 0;
		foreach ( $company_ids as $company_id ) {
			if ( $restored >= $limit ) {
				break;
			}
			$company_id = (int) $company_id;
			$deletion   = self::deletion_date( $company_id );
			if ( $deletion && $deletion <= time() ) {
				continue;
			}
			$previous_status = (string) get_post_meta( $company_id, '_mbcp_previous_status', true );
			$previous_status = in_array( $previous_status, array( 'publish', 'draft', 'pending', 'private' ), true ) ? $previous_status : 'draft';
			$result          = wp_update_post( array( 'ID' => $company_id, 'post_status' => $previous_status ), true );
			if ( is_wp_error( $result ) ) {
				continue;
			}
			delete_post_meta( $company_id, '_mbcp_trashed_at' );
			delete_post_meta( $company_id, '_mbcp_previous_status' );
			delete_post_meta( $company_id, self::REASON_META );
			++$restored;
		}
		return $restored;
	}

	private static function send_expiry_email( int $user_id, int $company_count, int $deletion_at ): void {
		$user = get_user_by( 'id', $user_id );
		if ( ! $user instanceof WP_User || ! is_email( $user->user_email ) ) {
			return;
		}
		$deletion_date = wp_date( 'd/m/Y', $deletion_at );
		$dashboard_url = MBCP_Plugin::dashboard_url();
		$pages_line    = $company_count
			? sprintf( 'Οι %d εταιρικές σελίδες του πακέτου σας δεν είναι πλέον δημόσια διαθέσιμες και μεταφέρθηκαν στον κάδο.', $company_count )
			: 'Δεν υπάρχουν εταιρικές σελίδες που επηρεάζονται.';
		$message = '<!doctype html><html lang="el"><head><meta charset="UTF-8"></head><body style="margin:0;padding:0;background:#e8eef8;color:#18233a;font-family:Arial,sans-serif;">'
			. '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%;background:#e8eef8;"><tr><td align="center" style="padding:32px 14px;">'
			. '<table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:600px;border:1px solid #d8e1ef;border-radius:16px;background:#ffffff;">'
			. '<tr><td style="padding:24px 32px;background:#3a83f7;color:#ffffff;font-size:22px;font-weight:700;">mybusiness<span style="color:#dceaff;">.gr</span></td></tr>'
			. '<tr><td style="padding:32px;font-size:15px;line-height:1.7;">'
			. '<p style="margin:0 0 14px;">Αγαπητέ πελάτη,</p>'
			. '<p style="margin:0 0 14px;">Το ετήσιο πακέτο MyBusiness του λογαριασμού σας έληξε χωρίς ανανέωση.</p>'
			. '<p style="margin:0 0 14px;">' . esc_html( $pages_line ) . '</p>'
			. '<p style="margin:0 0 14px;">Αν ανανεώσετε το πακέτο έως τις <strong>' . esc_html( $deletion_date ) . '</strong>, οι σελίδες επανέρχονται αυτόματα. Μετά από αυτή την ημερομηνία διαγράφονται οριστικά μαζί με τα αρχεία τους.</p>'
			. '<p style="margin:0 0 24px;">Μπορείτε να συνδεθείτε κανονικά και να ανανεώσετε από την ενότητα «Πακέτα και Χρέωση» του Panel.</p>'
			. '<p style="margin:0 0 24px;"><a href="' . esc_url( $dashboard_url ) . '" style="display:inline-block;padding:12px 20px;border-radius:8px;background:#3a83f7;color:#ffffff;font-weight:700;text-decoration:none;">Μετάβαση στο Panel</a></p>'
			. '<p style="margin:0;">Με εκτίμηση,<br><strong>Η ομάδα MyBusiness.gr</strong></p>'
			. '</td></tr></table></td></tr></table></body></html>';
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			'From: MyBusiness.gr <noreply@mybusiness.gr>',
		);
		wp_mail( $user->user_email, 'Το πακέτο MyBusiness έληξε', $message, $headers );
	}
}
