<?php
defined( 'ABSPATH' ) || exit;

final class MBCP_Dashboard {
	private static array $notices = array();
	private static string $upload_subdirectory = '';

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'prevent_dashboard_cache' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_actions' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'template_include', array( __CLASS__, 'standalone_template' ), 999 );
		add_filter( 'get_avatar_data', array( __CLASS__, 'custom_avatar_data' ), 10, 2 );
		add_action( 'mbcp_daily_cleanup', array( __CLASS__, 'cleanup_expired_companies' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'cleanup_company_assets' ), 10, 2 );
		add_action( 'delete_user', array( __CLASS__, 'cleanup_customer_account_assets' ), 10, 3 );
		add_action( 'wp_ajax_mbcp_industry_request', array( __CLASS__, 'ajax_industry_request' ) );
		add_action( 'wp_ajax_mbcp_reorder_filings', array( __CLASS__, 'ajax_reorder_filings' ) );
	}

	/**
	 * 4.11.7: ο πελάτης που δεν βρίσκει τον κλάδο του στο βήμα «Εμφάνιση» ανοίγει ticket με τον
	 * κλάδο που ζητά. Δεν επιτρέπεται στο demo· ίδιο αίτημα από τον ίδιο χρήστη δεν επαναλαμβάνεται.
	 */
	public static function ajax_industry_request(): void {
		check_ajax_referer( 'mbcp_industry_request', 'nonce' );
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			wp_send_json_error( array( 'message' => 'Συνδεθείτε για να υποβάλετε αίτημα.' ), 401 );
		}
		if ( MBCP_Demo::is_demo_user( $user_id ) ) {
			wp_send_json_error( array( 'message' => 'Το αίτημα νέου κλάδου είναι διαθέσιμο μόνο σε εγγεγραμμένους χρήστες.' ), 403 );
		}
		$industry = trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( wp_unslash( $_POST['industry'] ?? '' ) ) ) );
		$comment  = sanitize_textarea_field( wp_unslash( $_POST['comment'] ?? '' ) );
		if ( mb_strlen( $industry ) < 2 || mb_strlen( $industry ) > 120 ) {
			wp_send_json_error( array( 'message' => 'Γράψτε τον κλάδο που αναζητάτε (2 έως 120 χαρακτήρες).' ), 422 );
		}
		if ( mb_strlen( $comment ) > 1000 ) {
			wp_send_json_error( array( 'message' => 'Το σχόλιο δεν μπορεί να ξεπερνά τους 1.000 χαρακτήρες.' ), 422 );
		}
		if ( get_transient( 'mbcp_industry_request_' . $user_id ) ) {
			wp_send_json_error( array( 'message' => 'Μόλις στείλατε αίτημα. Δοκιμάστε ξανά σε λίγο.' ), 429 );
		}
		$key       = md5( mb_strtolower( $industry ) );
		$requested = get_user_meta( $user_id, '_mbcp_industry_requests', true );
		$requested = is_array( $requested ) ? $requested : array();
		if ( isset( $requested[ $key ] ) && get_post( (int) $requested[ $key ] ) ) {
			wp_send_json_error( array( 'message' => 'Έχετε ήδη ζητήσει αυτόν τον κλάδο. Θα σας ενημερώσουμε στο ίδιο ticket.', 'url' => self::ticket_url( (int) $requested[ $key ] ) ), 409 );
		}
		$company_id = absint( $_POST['company_id'] ?? 0 );
		$company    = $company_id ? get_post( $company_id ) : null;
		$user       = wp_get_current_user();
		$lines      = array( 'Αίτημα νέου επαγγελματικού κλάδου', '', 'Κλάδος που ζητείται: ' . $industry );
		if ( $company && 'mbcp_company' === $company->post_type && (int) $company->post_author === $user_id ) {
			$subdomain = (string) get_post_meta( $company_id, '_mbcp_subdomain', true );
			$lines[]   = 'Εταιρεία: ' . get_the_title( $company ) . ( $subdomain ? ' (' . $subdomain . ')' : '' );
		}
		$lines[] = 'Πελάτης: ' . $user->display_name . ' · ' . $user->user_email;
		$lines[] = 'Σχόλιο: ' . ( '' !== $comment ? $comment : '—' );
		try {
			$ticket_id = MBCP_Tickets::open_ticket( $user_id, 'Αίτημα νέου κλάδου: ' . $industry, implode( "\n", $lines ), array( '_mbcp_ticket_type' => 'industry_request', '_mbcp_ticket_industry' => $industry ) );
		} catch ( RuntimeException $exception ) {
			wp_send_json_error( array( 'message' => $exception->getMessage() ), 500 );
		}
		$requested[ $key ] = $ticket_id;
		update_user_meta( $user_id, '_mbcp_industry_requests', $requested );
		set_transient( 'mbcp_industry_request_' . $user_id, 1, MINUTE_IN_SECONDS );
		wp_send_json_success( array( 'message' => sprintf( 'Το αίτημα για τον κλάδο «%s» στάλθηκε στην υποστήριξη. Θα σας ενημερώσουμε στο ticket.', $industry ), 'url' => self::ticket_url( $ticket_id ) ) );
	}

	private static function ticket_url( int $ticket_id ): string {
		return add_query_arg( array( 'mbcp_panel' => 'support', 'ticket' => $ticket_id ), MBCP_Plugin::dashboard_url() );
	}

	public static function custom_avatar_data( array $args, $id_or_email ): array {
		$user = false;
		if ( $id_or_email instanceof WP_User ) {
			$user = $id_or_email;
		} elseif ( $id_or_email instanceof WP_Comment ) {
			$user = get_user_by( 'id', (int) $id_or_email->user_id );
		} elseif ( is_numeric( $id_or_email ) ) {
			$user = get_user_by( 'id', (int) $id_or_email );
		} elseif ( is_string( $id_or_email ) && is_email( $id_or_email ) ) {
			$user = get_user_by( 'email', $id_or_email );
		}
		if ( ! $user ) {
			return $args;
		}
		$avatar_id = absint( get_user_meta( $user->ID, '_mbcp_avatar_id', true ) );
		$avatar_url = $avatar_id ? wp_get_attachment_image_url( $avatar_id, 'thumbnail' ) : '';
		if ( $avatar_url ) {
			$args['url']          = $avatar_url;
			$args['found_avatar'] = true;
		}
		return $args;
	}

	public static function assets(): void {
		$dashboard_id = absint( MBCP_Plugin::setting( 'dashboard_page_id', 0 ) );
		$login_id     = absint( MBCP_Plugin::setting( 'login_page_id', 0 ) );
		$post         = get_queried_object();
		$is_portal    = is_page( array_filter( array( $dashboard_id, $login_id ) ) ) || ( $post instanceof WP_Post && ( has_shortcode( $post->post_content, 'mybusiness_dashboard' ) || has_shortcode( $post->post_content, 'mybusiness_login' ) ) );
		if ( $is_portal ) {
			wp_enqueue_style( 'mbcp-dashboard', MBCP_URL . 'assets/dashboard.css', array(), MBCP_Plugin::asset_version( 'assets/dashboard.css' ) );
			wp_enqueue_script( 'mbcp-dashboard', MBCP_URL . 'assets/dashboard.js', array(), MBCP_Plugin::asset_version( 'assets/dashboard.js' ), true );
			wp_localize_script( 'mbcp-dashboard', 'mbcpManager', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'notificationNonce' => wp_create_nonce( 'mbcp_notifications' ), 'industryNonce' => wp_create_nonce( 'mbcp_industry_request' ), 'filingsNonce' => wp_create_nonce( 'mbcp_reorder_filings' ), 'upgradeCouponNonce' => wp_create_nonce( 'mbcp_upgrade_coupon' ) ) );
			wp_enqueue_script( 'mbcp-tickets', MBCP_URL . 'assets/tickets.js', array(), MBCP_Plugin::asset_version( 'assets/tickets.js' ), true );
			wp_localize_script( 'mbcp-tickets', 'mbcpTickets', MBCP_Tickets::script_config( 'customer', 'customer_panel' ) );
		}
	}

	public static function prevent_dashboard_cache(): void {
		$dashboard_id = absint( MBCP_Plugin::setting( 'dashboard_page_id', 0 ) );
		$login_id     = absint( MBCP_Plugin::setting( 'login_page_id', 0 ) );
		$post         = get_queried_object();
		$is_portal    = is_page( array_filter( array( $dashboard_id, $login_id ) ) ) || ( $post instanceof WP_Post && ( has_shortcode( $post->post_content, 'mybusiness_dashboard' ) || has_shortcode( $post->post_content, 'mybusiness_login' ) ) );
		if ( $is_portal ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
		}
	}

	public static function standalone_template( string $template ): string {
		$dashboard_id = absint( MBCP_Plugin::setting( 'dashboard_page_id', 0 ) );
		$login_id     = absint( MBCP_Plugin::setting( 'login_page_id', 0 ) );
		$post         = get_queried_object();
		$is_login     = ( $login_id && is_page( $login_id ) ) || ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'mybusiness_login' ) );
		$is_dashboard = ( $dashboard_id && is_page( $dashboard_id ) ) || ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'mybusiness_dashboard' ) );
		if ( $is_login ) {
			return MBCP_DIR . 'templates/standalone-login.php';
		}
		if ( $is_dashboard ) {
			return MBCP_DIR . 'templates/standalone-dashboard.php';
		}
		return $template;
	}

	public static function handle_actions(): void {
		if ( 'POST' !== strtoupper( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['mbcp_action'] ) ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( MBCP_Plugin::login_url() );
			exit;
		}
		if ( ! current_user_can( 'manage_options' ) && ! MBCP_Auth::is_customer_user() ) {
			wp_die( esc_html__( 'Δεν έχετε πρόσβαση σε αυτή την ενέργεια.', 'mybusiness-company-pages' ), '', array( 'response' => 403 ) );
		}
		$action = sanitize_key( wp_unslash( $_POST['mbcp_action'] ) );
		check_admin_referer( 'mbcp_' . $action, 'mbcp_nonce' );

		try {
			if ( MBCP_Demo::is_demo_user() && in_array( $action, array( 'update_profile', 'create_ticket', 'reply_ticket', 'start_bundle_upgrade', 'start_package_purchase', 'start_package_renewal', 'submit_refund_request', 'add_filing', 'update_filing', 'delete_filing', 'update_statute' ), true ) ) {
				throw new RuntimeException( 'Αυτή η λειτουργία δεν είναι διαθέσιμη στο προσωρινό demo.' );
			}
			switch ( $action ) {
				case 'create_company':
					self::create_company();
					break;
				case 'update_company':
					self::update_company();
					break;
				case 'add_filing':
					self::add_filing();
					break;
				case 'update_filing':
					self::update_filing();
					break;
				case 'delete_filing':
					self::delete_filing();
					break;
				case 'update_statute':
					self::update_statute();
					break;
				case 'trash_company':
					self::trash_company();
					break;
				case 'restore_company':
					self::restore_company();
					break;
				case 'update_profile':
					self::update_profile();
					break;
				case 'create_ticket':
					MBCP_Tickets::create_from_manager();
					break;
				case 'reply_ticket':
					MBCP_Tickets::reply_from_manager();
					break;
				case 'start_bundle_upgrade':
					MBCP_WooCommerce::start_bundle_upgrade();
					break;
				case 'start_package_purchase':
					MBCP_WooCommerce::start_package_purchase();
					break;
				case 'start_package_renewal':
					MBCP_WooCommerce::start_package_renewal();
					break;
				case 'submit_refund_request':
					MBCP_WooCommerce::submit_refund_request();
					break;
				default:
					throw new RuntimeException( 'Μη έγκυρη ενέργεια.' );
			}
		} catch ( RuntimeException $e ) {
			$panel = in_array( $action, array( 'create_ticket', 'reply_ticket' ), true ) ? 'support' : ( in_array( $action, array( 'start_bundle_upgrade', 'start_package_purchase', 'start_package_renewal', 'submit_refund_request' ), true ) ? 'account' : '' );
			self::redirect_with_notice( $e->getMessage(), 'error', absint( $_POST['company_id'] ?? 0 ), $panel );
		}
	}

	private static function update_profile(): void {
		$user_id      = get_current_user_id();
		$first_name   = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
		$last_name    = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
		$display_name = sanitize_text_field( wp_unslash( $_POST['display_name'] ?? '' ) );
		$email        = sanitize_email( wp_unslash( $_POST['user_email'] ?? '' ) );
		if ( ! $email || ! is_email( $email ) ) {
			throw new RuntimeException( 'Συμπληρώστε μια έγκυρη διεύθυνση email.' );
		}
		$email_owner = email_exists( $email );
		if ( $email_owner && (int) $email_owner !== $user_id ) {
			throw new RuntimeException( 'Αυτό το email χρησιμοποιείται ήδη από άλλο λογαριασμό.' );
		}
		// 4.11.11: τα στοιχεία τιμολόγησης ελέγχονται πριν αποθηκευτεί οτιδήποτε, ώστε να μη μείνει μισή αποθήκευση.
		$billing = ! empty( $_POST['mbcp_billing'] ) && MBCP_WooCommerce::billing_available() ? MBCP_WooCommerce::billing_from_request( $user_id ) : array();
		if ( ! $display_name ) {
			$display_name = trim( $first_name . ' ' . $last_name );
		}
		if ( ! $display_name ) {
			$display_name = wp_get_current_user()->user_login;
		}
		$result = wp_update_user(
			array(
				'ID'           => $user_id,
				'first_name'   => $first_name,
				'last_name'    => $last_name,
				'display_name' => $display_name,
				'user_email'   => $email,
			)
		);
		if ( is_wp_error( $result ) ) {
			throw new RuntimeException( 'Το προφίλ δεν αποθηκεύτηκε: ' . $result->get_error_message() );
		}
		update_user_meta( $user_id, '_mbcp_phone', sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ) );
		update_user_meta( $user_id, '_mbcp_job_title', sanitize_text_field( wp_unslash( $_POST['job_title'] ?? '' ) ) );
		MBCP_WooCommerce::save_billing( $user_id, $billing );
		$old_avatar   = absint( get_user_meta( $user_id, '_mbcp_avatar_id', true ) );
		$remove_avatar = ! empty( $_POST['remove_profile_avatar'] );
		if ( ! empty( $_FILES['profile_avatar']['name'] ) ) {
			$avatar_id  = self::upload_profile_avatar( 'profile_avatar', $user_id );
			update_user_meta( $user_id, '_mbcp_avatar_id', $avatar_id );
			delete_user_meta( $user_id, '_mbcp_avatar_removed' );
			if ( $old_avatar && $old_avatar !== $avatar_id ) {
				wp_delete_attachment( $old_avatar, true );
			}
		} elseif ( $remove_avatar ) {
			delete_user_meta( $user_id, '_mbcp_avatar_id' );
			update_user_meta( $user_id, '_mbcp_avatar_removed', 1 );
			if ( $old_avatar ) {
				wp_delete_attachment( $old_avatar, true );
			}
		}
		self::redirect_with_notice( 'Το προφίλ σας ενημερώθηκε.', 'success' );
	}

	private static function upload_profile_avatar( string $field, int $user_id ): int {
		if ( empty( $_FILES[ $field ]['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $_FILES[ $field ]['error'] ) {
			throw new RuntimeException( 'Επιλέξτε μια έγκυρη εικόνα προφίλ.' );
		}
		if ( (int) $_FILES[ $field ]['size'] > 3 * MB_IN_BYTES ) {
			throw new RuntimeException( 'Η εικόνα προφίλ δεν μπορεί να ξεπερνά τα 3 MB.' );
		}
		$mimes   = array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' );
		$checked = wp_check_filetype_and_ext( $_FILES[ $field ]['tmp_name'], $_FILES[ $field ]['name'], $mimes );
		if ( empty( $checked['ext'] ) || ! in_array( $checked['type'] ?? '', $mimes, true ) ) {
			throw new RuntimeException( 'Η εικόνα προφίλ πρέπει να είναι JPG, PNG ή WebP.' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attachment_id = self::media_handle_scoped_upload( $field, 0, array( 'post_title' => 'Profile photo ' . $user_id ), array( 'test_form' => false, 'mimes' => $mimes ), 'users/' . $user_id . '/profile' );
		if ( is_wp_error( $attachment_id ) ) {
			throw new RuntimeException( 'Η μεταφόρτωση της εικόνας απέτυχε: ' . $attachment_id->get_error_message() );
		}
		return (int) $attachment_id;
	}

	private static function create_company(): void {
		$user_id  = get_current_user_id();
		$is_demo  = MBCP_Demo::is_demo_user( $user_id );
		$license_snapshot = MBCP_WooCommerce::license_snapshot( $user_id );
		$credits  = absint( $license_snapshot['credits'] );
		$is_admin = current_user_can( 'manage_options' );
		if ( $is_demo && get_posts( array( 'post_type' => 'mbcp_company', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'trash' ), 'author' => $user_id, 'posts_per_page' => 1, 'fields' => 'ids' ) ) ) {
			throw new RuntimeException( 'Στο demo μπορείτε να δημιουργήσετε μία προσωρινή εταιρεία.' );
		}
		if ( ! $is_admin && ! $is_demo && $credits < 1 ) {
			throw new RuntimeException( 'Δεν υπάρχει διαθέσιμη άδεια εταιρικής σελίδας. Αγοράστε πρώτα ένα πακέτο.' );
		}
		$plan = MBCP_WooCommerce::user_plan( $user_id );
		if ( ! $is_admin && ! $is_demo && 'Ενεργό' !== (string) ( $plan['status'] ?? '' ) ) {
			throw new RuntimeException( 'Το πακέτο σας δεν είναι ενεργό. Απαιτείται ενεργή ετήσια περίοδος για νέα εταιρική σελίδα.' );
		}

		$subdomain = self::sanitize_subdomain( wp_unslash( $_POST['subdomain'] ?? '' ) );
		if ( is_wp_error( $subdomain ) ) {
			throw new RuntimeException( $subdomain->get_error_message() );
		}
		if ( $is_demo ) {
			$base_slug = substr( preg_replace( '/^demo-/', '', (string) $subdomain ), 0, 42 );
			do {
				$subdomain = 'demo-' . $base_slug . '-' . strtolower( wp_generate_password( 4, false, false ) );
			} while ( self::subdomain_exists( $subdomain ) );
		}
		if ( self::subdomain_exists( $subdomain ) ) {
			throw new RuntimeException( 'Το subdomain χρησιμοποιείται ήδη.' );
		}

		// 4.10.18: the layout is chosen in the last step of the editor, not during creation.
		$template_id = absint( $_POST['template_page_id'] ?? 0 );
		if ( $template_id && ! self::is_allowed_template( $template_id ) ) {
			throw new RuntimeException( 'Επιλέξτε ένα διαθέσιμο πρότυπο.' );
		}
		if ( ! self::templates() ) {
			throw new RuntimeException( 'Δεν υπάρχουν διαθέσιμα πρότυπα εμφάνισης. Επικοινωνήστε με την υποστήριξη.' );
		}

		$title = sanitize_text_field( wp_unslash( $_POST['legal_name'] ?? $subdomain ) );
		$consumes_license = ! $is_admin && ! $is_demo;
		if ( $consumes_license && ! MBCP_WooCommerce::consume_credit( $user_id ) ) {
			throw new RuntimeException( 'Δεν υπάρχει διαθέσιμη άδεια εταιρικής σελίδας. Αγοράστε πρώτα ένα πακέτο.' );
		}
		$post_id = wp_insert_post(
			array(
				'post_type'   => 'mbcp_company',
				'post_status' => 'draft',
				'post_title'  => $title ?: $subdomain,
				'post_author' => $user_id,
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			if ( $consumes_license ) {
				MBCP_WooCommerce::release_credit( $user_id );
			}
			throw new RuntimeException( 'Η εταιρεία δεν δημιουργήθηκε. Δοκιμάστε ξανά.' );
		}
		update_post_meta( $post_id, '_mbcp_subdomain', $subdomain );
		if ( $template_id ) {
			update_post_meta( $post_id, '_mbcp_template_page_id', $template_id );
		}
		update_post_meta( $post_id, '_mbcp_legal_name', $title );
		update_post_meta( $post_id, '_mbcp_font_family', 'geologica' );
		update_post_meta( $post_id, '_mbcp_menu_items', array( 'home', 'profile', 'company_details', 'announcements', 'contact' ) );
		if ( $is_demo ) {
			$expires = MBCP_Demo::attach_company( $user_id, (int) $post_id );
			self::redirect_with_notice( 'Η προσωρινή εταιρική σελίδα δημιουργήθηκε και θα διαγραφεί αυτόματα στις ' . wp_date( 'H:i', $expires ) . '.', 'success', $post_id );
		}
		if ( $consumes_license ) {
			update_post_meta( $post_id, '_mbcp_license_consumed', 1 );
		}
		self::redirect_with_notice( 'Η εταιρική σελίδα δημιουργήθηκε. Συμπληρώστε τα υποχρεωτικά στοιχεία για να δημοσιευτεί.', 'success', $post_id );
	}

	private static function update_company(): void {
		$company_id = absint( $_POST['company_id'] ?? 0 );
		$is_demo    = MBCP_Demo::is_demo_user() && MBCP_Demo::company_is_demo( $company_id );
		if ( ! MBCP_Content::user_can_manage( $company_id ) ) {
			throw new RuntimeException( 'Δεν έχετε πρόσβαση σε αυτή την εταιρεία.' );
		}
		if ( 'trash' === get_post_status( $company_id ) ) {
			throw new RuntimeException( 'Η εταιρεία βρίσκεται στον κάδο. Επαναφέρετέ τη πριν από οποιαδήποτε αλλαγή.' );
		}
		if ( ! current_user_can( 'manage_options' ) && array_key_exists( 'subdomain', $_POST ) ) {
			$submitted_subdomain = self::sanitize_subdomain( wp_unslash( $_POST['subdomain'] ) );
			$current_subdomain   = (string) get_post_meta( $company_id, '_mbcp_subdomain', true );
			if ( is_wp_error( $submitted_subdomain ) || $submitted_subdomain !== $current_subdomain ) {
				throw new RuntimeException( 'Το subdomain κλειδώνει μετά τη δημιουργία και μπορεί να αλλάξει μόνο από administrator.' );
			}
		}

		foreach ( MBCP_Content::allowed_fields() as $field => $label ) {
			$raw_value = trim( (string) wp_unslash( $_POST[ $field ] ?? '' ) );
			$value     = $raw_value;
			if ( 'email' === $field ) {
				$value = sanitize_email( $value );
				if ( $raw_value && ( ! $value || ! is_email( $value ) ) ) {
					throw new RuntimeException( 'Συμπληρώστε μια έγκυρη διεύθυνση email.' );
				}
			} elseif ( 'vat_number' === $field ) {
				if ( $value && ! preg_match( '/^[0-9]{9}$/', $value ) ) {
					throw new RuntimeException( 'Το ΑΦΜ πρέπει να περιλαμβάνει ακριβώς 9 ψηφία, χωρίς γράμματα ή σύμβολα.' );
				}
			} elseif ( 'gemi_number' === $field ) {
				if ( $value && ! preg_match( '/^[0-9]{1,12}$/', $value ) ) {
					throw new RuntimeException( 'Ο αριθμός ΓΕΜΗ πρέπει να περιλαμβάνει μόνο ψηφία, έως 12 χαρακτήρες.' );
				}
			} elseif ( 'phone' === $field ) {
				if ( $value && ! preg_match( '/^[0-9+().\s\/-]+$/u', $value ) ) {
					throw new RuntimeException( 'Το τηλέφωνο μπορεί να περιλαμβάνει μόνο αριθμούς, κενά και τα σύμβολα + ( ) - . /' );
				}
			} elseif ( in_array( $field, array( 'address', 'company_summary', 'business_object_short', 'full_description' ), true ) ) {
				$value = sanitize_textarea_field( $value );
			} elseif ( 'founding_year' === $field ) {
				$value = preg_replace( '/\D/', '', (string) $value );
				if ( $value && ( 4 !== strlen( $value ) || (int) $value < 1800 || (int) $value > (int) wp_date( 'Y' ) ) ) {
					throw new RuntimeException( 'Συμπληρώστε ένα έγκυρο έτος ίδρυσης.' );
				}
			} elseif ( 'incorporation_date' === $field ) {
				$value = sanitize_text_field( $value );
				if ( $value ) {
					$date_parts = array_map( 'intval', explode( '-', $value ) );
					if ( 3 !== count( $date_parts ) || ! checkdate( $date_parts[1], $date_parts[2], $date_parts[0] ) ) {
						throw new RuntimeException( 'Συμπληρώστε μια έγκυρη ημερομηνία σύστασης.' );
					}
				}
			} else {
				$value = sanitize_text_field( $value );
			}
			update_post_meta( $company_id, '_mbcp_' . $field, $value );
		}

		$social_values = (array) ( $_POST['social_links'] ?? array() );
		foreach ( MBCP_Content::social_networks() as $social_key => $social_network ) {
			$raw_url = trim( (string) wp_unslash( $social_values[ $social_key ] ?? '' ) );
			if ( $raw_url && ! preg_match( '#^https?://#i', $raw_url ) ) {
				$raw_url = 'https://' . $raw_url;
			}
			$url = $raw_url ? esc_url_raw( $raw_url, array( 'http', 'https' ) ) : '';
			if ( $raw_url && ! $url ) {
				throw new RuntimeException( sprintf( 'Ο σύνδεσμος %s δεν είναι έγκυρος.', $social_network['label'] ) );
			}
			if ( $url ) {
				update_post_meta( $company_id, '_mbcp_social_' . $social_key, $url );
			} else {
				delete_post_meta( $company_id, '_mbcp_social_' . $social_key );
			}
		}

		$primary_kad_code        = trim( sanitize_text_field( wp_unslash( $_POST['primary_kad_code'] ?? '' ) ) );
		$primary_kad_description = sanitize_text_field( wp_unslash( $_POST['primary_kad_description'] ?? '' ) );
		if ( $primary_kad_code && ! preg_match( '/^[0-9]+(?:\.[0-9]+)*$/', $primary_kad_code ) ) {
			throw new RuntimeException( 'Ο κύριος ΚΑΔ μπορεί να περιλαμβάνει μόνο αριθμούς και τελείες, π.χ. 62.01.11.00.' );
		}
		if ( ( $primary_kad_code && ! $primary_kad_description ) || ( ! $primary_kad_code && $primary_kad_description ) ) {
			throw new RuntimeException( 'Ο κύριος ΚΑΔ χρειάζεται αριθμό και περιγραφή.' );
		}
		update_post_meta( $company_id, '_mbcp_primary_kad_code', $primary_kad_code );
		update_post_meta( $company_id, '_mbcp_primary_kad_description', $primary_kad_description );

		$member_names          = array_values( (array) ( $_POST['member_names'] ?? array() ) );
		$member_positions      = array_values( (array) ( $_POST['member_positions'] ?? array() ) );
		$member_participations = array_values( (array) ( $_POST['member_participations'] ?? array() ) );
		$members               = array();
		$member_count          = min( 50, max( count( $member_names ), count( $member_positions ), count( $member_participations ) ) );
		for ( $member_index = 0; $member_index < $member_count; $member_index++ ) {
			$member = array(
				'name'          => sanitize_text_field( wp_unslash( $member_names[ $member_index ] ?? '' ) ),
				'position'      => sanitize_text_field( wp_unslash( $member_positions[ $member_index ] ?? '' ) ),
				'participation' => sanitize_text_field( wp_unslash( $member_participations[ $member_index ] ?? '' ) ),
			);
			if ( array_filter( $member ) ) {
				$members[] = $member;
			}
		}
		update_post_meta( $company_id, '_mbcp_members', $members );

		$secondary_codes        = array_values( (array) ( $_POST['secondary_kad_codes'] ?? array() ) );
		$secondary_descriptions = array_values( (array) ( $_POST['secondary_kad_descriptions'] ?? array() ) );
		$secondary_kads         = array();
		$secondary_count        = min( 50, max( count( $secondary_codes ), count( $secondary_descriptions ) ) );
		for ( $kad_index = 0; $kad_index < $secondary_count; $kad_index++ ) {
			$kad = array(
				'code'        => trim( sanitize_text_field( wp_unslash( $secondary_codes[ $kad_index ] ?? '' ) ) ),
				'description' => sanitize_text_field( wp_unslash( $secondary_descriptions[ $kad_index ] ?? '' ) ),
			);
			if ( $kad['code'] && ! preg_match( '/^[0-9]+(?:\.[0-9]+)*$/', $kad['code'] ) ) {
				throw new RuntimeException( 'Οι δευτερεύοντες ΚΑΔ μπορούν να περιλαμβάνουν μόνο αριθμούς και τελείες.' );
			}
			if ( ( $kad['code'] && ! $kad['description'] ) || ( ! $kad['code'] && $kad['description'] ) ) {
				throw new RuntimeException( 'Κάθε δευτερεύων ΚΑΔ χρειάζεται αριθμό και περιγραφή.' );
			}
			if ( array_filter( $kad ) ) {
				$secondary_kads[] = $kad;
			}
		}
		update_post_meta( $company_id, '_mbcp_secondary_kads', $secondary_kads );

		$template_id = absint( $_POST['template_page_id'] ?? 0 );
		if ( self::is_allowed_template( $template_id ) ) {
			update_post_meta( $company_id, '_mbcp_template_page_id', $template_id );
		}
		$font_family = sanitize_key( wp_unslash( $_POST['font_family'] ?? 'geologica' ) );
		if ( ! isset( MBCP_Content::font_options()[ $font_family ] ) ) {
			$font_family = 'geologica';
		}
		update_post_meta( $company_id, '_mbcp_font_family', $font_family );
		$allowed_menu = array_keys( MBCP_Content::menu_items() );
		$menu_items   = array_map( 'sanitize_key', (array) ( $_POST['menu_items'] ?? array() ) );
		update_post_meta( $company_id, '_mbcp_menu_items', array_values( array_intersect( $allowed_menu, $menu_items ) ) );

		if ( ! empty( $_FILES['logo']['name'] ) ) {
			$old_logo = absint( get_post_meta( $company_id, '_mbcp_logo_id', true ) );
			$logo_id  = self::upload_image( 'logo', $company_id );
			update_post_meta( $company_id, '_mbcp_logo_id', $logo_id );
			if ( $old_logo && $old_logo !== $logo_id ) {
				wp_delete_attachment( $old_logo, true );
			}
		}

		$legal_name = (string) get_post_meta( $company_id, '_mbcp_legal_name', true );
		$kad_code   = (string) get_post_meta( $company_id, '_mbcp_primary_kad_code', true );
		$kad_name   = (string) get_post_meta( $company_id, '_mbcp_primary_kad_description', true );
		$template_is_valid = self::is_allowed_template( absint( get_post_meta( $company_id, '_mbcp_template_page_id', true ) ) );
		$missing_fields    = array();
		if ( ! $legal_name ) {
			$missing_fields[] = 'Επωνυμία';
		}
		if ( ! $kad_code ) {
			$missing_fields[] = 'Κύριος ΚΑΔ (αριθμός)';
		}
		if ( ! $kad_name ) {
			$missing_fields[] = 'Κύριος ΚΑΔ (περιγραφή)';
		}
		if ( ! $template_is_valid ) {
			$missing_fields[] = 'Πρότυπο εμφάνισης';
		}
		$complete   = ! $missing_fields;
		$is_first_publication = $complete && 'publish' !== get_post_status( $company_id );
		$policy_url = 'https://mybusiness.gr/politiki-orthis-xrisis-kai-ypefthinis-dimosiefsis';
		$policy_acceptance_text = 'Δηλώνω ότι διάβασα, κατανόησα και αποδέχομαι την Πολιτική Ορθής Χρήσης και Υπεύθυνης Δημοσίευσης και αναλαμβάνω την ευθύνη για την ακρίβεια, τη νομιμότητα και το δικαίωμα δημοσίευσης των στοιχείων της εταιρείας.';
		if ( $is_first_publication && ! $is_demo && '1' !== (string) wp_unslash( $_POST['mbcp_publication_policy_acceptance'] ?? '' ) ) {
			throw new RuntimeException( 'Για να δημοσιευτεί η εταιρεία πρέπει να διαβάσετε και να αποδεχθείτε την Πολιτική Ορθής Χρήσης και Υπεύθυνης Δημοσίευσης.' );
		}
		$updated = wp_update_post(
			array(
				'ID'          => $company_id,
				'post_title'  => $legal_name ?: get_the_title( $company_id ),
				'post_status' => $complete ? 'publish' : 'draft',
			),
			true
		);
		if ( is_wp_error( $updated ) ) {
			throw new RuntimeException( 'Η εταιρεία δεν αποθηκεύτηκε. Δοκιμάστε ξανά.' );
		}
		if ( $is_first_publication ) {
			update_post_meta( $company_id, '_mbcp_policy_accepted_at', time() );
			update_post_meta( $company_id, '_mbcp_policy_accepted_by', get_current_user_id() );
			update_post_meta( $company_id, '_mbcp_policy_accepted_url', $policy_url );
			update_post_meta( $company_id, '_mbcp_policy_acceptance_text', $policy_acceptance_text );
		}
		if ( ! $complete ) {
			self::redirect_with_notice( 'Η εταιρεία αποθηκεύτηκε ως πρόχειρη και δεν δημοσιεύτηκε. Λείπουν: ' . implode( ', ', $missing_fields ) . '.', 'error', $company_id );
		}
		self::redirect_with_notice( 'Οι αλλαγές αποθηκεύτηκαν και η σελίδα είναι δημοσιευμένη.', 'success', $company_id );
	}

	private static function add_filing(): void {
		$company_id = absint( $_POST['company_id'] ?? 0 );
		if ( ! MBCP_Content::user_can_manage( $company_id ) ) {
			throw new RuntimeException( 'Δεν έχετε πρόσβαση σε αυτή την εταιρεία.' );
		}
		$titles = array_values( (array) ( $_POST['filing_titles'] ?? array() ) );
		$types  = array_values( (array) ( $_POST['filing_types'] ?? array() ) );
		$files  = $_FILES['filing_files'] ?? array();
		$names  = isset( $files['name'] ) && is_array( $files['name'] ) ? $files['name'] : array();
		$count  = min( 20, count( $names ) );
		if ( ! $count ) {
			throw new RuntimeException( 'Προσθέστε τουλάχιστον ένα PDF.' );
		}
		$created_posts = array();
		$created_files = array();
		try {
			for ( $index = 0; $index < $count; $index++ ) {
				if ( empty( $names[ $index ] ) && empty( $titles[ $index ] ) ) {
					continue;
				}
				$title = sanitize_text_field( wp_unslash( $titles[ $index ] ?? '' ) );
				$type  = sanitize_key( wp_unslash( $types[ $index ] ?? '' ) );
				if ( ! $title || ! in_array( $type, array( 'minutes', 'balance_sheet', 'announcement', 'other' ), true ) ) {
					throw new RuntimeException( 'Κάθε PDF χρειάζεται τίτλο και κατηγορία.' );
				}
				$_FILES['mbcp_filing_file'] = array( 'name' => $files['name'][ $index ] ?? '', 'type' => $files['type'][ $index ] ?? '', 'tmp_name' => $files['tmp_name'][ $index ] ?? '', 'error' => $files['error'][ $index ] ?? UPLOAD_ERR_NO_FILE, 'size' => $files['size'][ $index ] ?? 0 );
				$file_id = self::upload_pdf( 'mbcp_filing_file', $company_id );
				$created_files[] = $file_id;
				$post_id = wp_insert_post( array( 'post_type' => 'mbcp_filing', 'post_status' => 'publish', 'post_title' => $title, 'post_author' => (int) get_post_field( 'post_author', $company_id ) ), true );
				if ( is_wp_error( $post_id ) ) {
					throw new RuntimeException( 'Μία από τις αναρτήσεις δεν αποθηκεύτηκε.' );
				}
				$created_posts[] = (int) $post_id;
				update_post_meta( $post_id, '_mbcp_company_id', $company_id );
				update_post_meta( $post_id, '_mbcp_filing_type', $type );
				update_post_meta( $post_id, '_mbcp_file_id', $file_id );
			}
		} catch ( RuntimeException $e ) {
			foreach ( $created_posts as $post_id ) {
				wp_delete_post( $post_id, true );
			}
			foreach ( $created_files as $file_id ) {
				wp_delete_attachment( $file_id, true );
			}
			throw $e;
		}
		unset( $_FILES['mbcp_filing_file'] );
		if ( ! $created_posts ) {
			throw new RuntimeException( 'Προσθέστε τουλάχιστον ένα πλήρες PDF.' );
		}
		self::redirect_with_notice( sprintf( 'Δημοσιεύτηκαν %d αρχεία.', count( $created_posts ) ), 'success', $company_id, 'filings' );
	}

	/** 4.11.8: το καταστατικό ανεβαίνει, αντικαθίσταται ή αφαιρείται από την ενότητα «Έγγραφα». */
	private static function update_statute(): void {
		$company_id = absint( $_POST['company_id'] ?? 0 );
		if ( ! MBCP_Content::user_can_manage( $company_id ) ) {
			throw new RuntimeException( 'Δεν έχετε πρόσβαση σε αυτή την εταιρεία.' );
		}
		if ( 'trash' === get_post_status( $company_id ) ) {
			throw new RuntimeException( 'Η εταιρεία βρίσκεται στον κάδο. Επαναφέρετέ την για να αλλάξετε τα έγγραφά της.' );
		}
		$old_statute = absint( get_post_meta( $company_id, '_mbcp_statute_id', true ) );
		if ( ! empty( $_POST['statute_remove'] ) ) {
			delete_post_meta( $company_id, '_mbcp_statute_id' );
			if ( $old_statute ) {
				wp_delete_attachment( $old_statute, true );
			}
			self::redirect_with_notice( 'Το καταστατικό αφαιρέθηκε.', 'success', $company_id, 'filings' );
		}
		if ( empty( $_FILES['statute']['name'] ) ) {
			throw new RuntimeException( 'Επιλέξτε το PDF του καταστατικού.' );
		}
		$attachment_id = self::upload_pdf( 'statute', $company_id );
		update_post_meta( $company_id, '_mbcp_statute_id', $attachment_id );
		if ( $old_statute && $old_statute !== $attachment_id ) {
			wp_delete_attachment( $old_statute, true );
		}
		self::redirect_with_notice( $old_statute ? 'Το καταστατικό αντικαταστάθηκε.' : 'Το καταστατικό αναρτήθηκε.', 'success', $company_id, 'filings' );
	}

	/** 4.11.8: αποθήκευση της σειράς των εγγράφων (menu_order) μετά από μετακίνηση στο Panel. */
	public static function ajax_reorder_filings(): void {
		check_ajax_referer( 'mbcp_reorder_filings', 'nonce' );
		if ( MBCP_Demo::is_demo_user() ) {
			wp_send_json_error( array( 'message' => 'Αυτή η λειτουργία δεν είναι διαθέσιμη στο προσωρινό demo.' ), 403 );
		}
		$company_id = absint( $_POST['company_id'] ?? 0 );
		if ( ! $company_id || ! MBCP_Content::user_can_manage( $company_id ) ) {
			wp_send_json_error( array( 'message' => 'Δεν έχετε πρόσβαση σε αυτή την εταιρεία.' ), 403 );
		}
		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $_POST['order'] ?? array() ) ) ) ) );
		if ( ! $ids || count( $ids ) > 500 ) {
			wp_send_json_error( array( 'message' => 'Μη έγκυρη σειρά εγγράφων.' ), 422 );
		}
		$position = 0;
		foreach ( $ids as $filing_id ) {
			if ( 'mbcp_filing' !== get_post_type( $filing_id ) || $company_id !== absint( get_post_meta( $filing_id, '_mbcp_company_id', true ) ) ) {
				continue;
			}
			++$position;
			if ( (int) get_post_field( 'menu_order', $filing_id ) !== $position ) {
				wp_update_post( array( 'ID' => $filing_id, 'menu_order' => $position ) );
			}
		}
		wp_send_json_success( array( 'message' => 'Η σειρά των εγγράφων αποθηκεύτηκε.', 'count' => $position ) );
	}

	/** Σειρά εγγράφων: πρώτα η χειροκίνητη σειρά, μετά τα νεότερα. Τα νέα έγγραφα (menu_order 0) μπαίνουν πρώτα. */
	public static function filing_order(): array {
		return array( 'menu_order' => 'ASC', 'date' => 'DESC' );
	}

	private static function delete_filing(): void {
		$company_id = absint( $_POST['company_id'] ?? 0 );
		$filing_id  = absint( $_POST['filing_id'] ?? 0 );
		if ( ! MBCP_Content::user_can_manage( $company_id ) || $company_id !== absint( get_post_meta( $filing_id, '_mbcp_company_id', true ) ) ) {
			throw new RuntimeException( 'Δεν έχετε πρόσβαση σε αυτή την ανάρτηση.' );
		}
		$file_id = absint( get_post_meta( $filing_id, '_mbcp_file_id', true ) );
		wp_delete_post( $filing_id, true );
		if ( $file_id ) {
			wp_delete_attachment( $file_id, true );
		}
		self::redirect_with_notice( 'Η ανάρτηση διαγράφηκε.', 'success', $company_id, 'filings' );
	}

	private static function update_filing(): void {
		$company_id = absint( $_POST['company_id'] ?? 0 );
		$filing_id  = absint( $_POST['filing_id'] ?? 0 );
		if ( ! MBCP_Content::user_can_manage( $company_id ) || 'mbcp_filing' !== get_post_type( $filing_id ) || $company_id !== absint( get_post_meta( $filing_id, '_mbcp_company_id', true ) ) ) {
			throw new RuntimeException( 'Δεν έχετε πρόσβαση σε αυτή την ανάρτηση.' );
		}
		$title = sanitize_text_field( wp_unslash( $_POST['filing_title'] ?? '' ) );
		$type  = sanitize_key( wp_unslash( $_POST['filing_type'] ?? '' ) );
		if ( ! $title || ! in_array( $type, array( 'minutes', 'balance_sheet', 'announcement', 'other' ), true ) ) {
			throw new RuntimeException( 'Συμπληρώστε έγκυρο τίτλο και κατηγορία.' );
		}

		$new_file_id = 0;
		$old_file_id = absint( get_post_meta( $filing_id, '_mbcp_file_id', true ) );
		if ( ! empty( $_FILES['filing_file']['name'] ) ) {
			$new_file_id = self::upload_pdf( 'filing_file', $company_id );
		}
		$updated = wp_update_post( array( 'ID' => $filing_id, 'post_title' => $title ), true );
		if ( is_wp_error( $updated ) ) {
			if ( $new_file_id ) {
				wp_delete_attachment( $new_file_id, true );
			}
			throw new RuntimeException( 'Η ανάρτηση δεν ενημερώθηκε.' );
		}
		update_post_meta( $filing_id, '_mbcp_filing_type', $type );
		if ( $new_file_id ) {
			update_post_meta( $filing_id, '_mbcp_file_id', $new_file_id );
			if ( $old_file_id && $old_file_id !== $new_file_id ) {
				wp_delete_attachment( $old_file_id, true );
			}
		}
		self::redirect_with_notice( 'Η ανάρτηση ενημερώθηκε.', 'success', $company_id, 'filings' );
	}

	private static function trash_company(): void {
		$company_id = absint( $_POST['company_id'] ?? 0 );
		if ( ! MBCP_Content::user_can_manage( $company_id ) || 'trash' === get_post_status( $company_id ) ) {
			throw new RuntimeException( 'Δεν έχετε πρόσβαση σε αυτή την εταιρεία.' );
		}
		if ( '1' !== (string) wp_unslash( $_POST['confirm_company_deletion'] ?? '' ) ) {
			throw new RuntimeException( 'Για να διαγράψετε την εταιρεία πρέπει να επιβεβαιώσετε ότι κατανοείτε πως η άδεια δεν επιστρέφεται.' );
		}
		$previous_status = (string) get_post_status( $company_id );
		update_post_meta( $company_id, '_mbcp_trashed_at', time() );
		update_post_meta( $company_id, '_mbcp_previous_status', in_array( $previous_status, array( 'publish', 'draft', 'pending', 'private' ), true ) ? $previous_status : 'draft' );
		$result = wp_update_post( array( 'ID' => $company_id, 'post_status' => 'trash' ), true );
		if ( is_wp_error( $result ) ) {
			delete_post_meta( $company_id, '_mbcp_trashed_at' );
			delete_post_meta( $company_id, '_mbcp_previous_status' );
			throw new RuntimeException( 'Η εταιρεία δεν μεταφέρθηκε στον κάδο.' );
		}
		self::redirect_with_notice( 'Η εταιρεία μεταφέρθηκε στον κάδο για 30 ημέρες. Η άδεια παραμένει χρησιμοποιημένη και το subdomain δεσμευμένο.', 'success' );
	}

	private static function restore_company(): void {
		$company_id = absint( $_POST['company_id'] ?? 0 );
		if ( ! MBCP_Content::user_can_manage( $company_id ) || 'trash' !== get_post_status( $company_id ) ) {
			throw new RuntimeException( 'Η εταιρεία δεν είναι διαθέσιμη για επαναφορά.' );
		}
		$trashed_at = absint( get_post_meta( $company_id, '_mbcp_trashed_at', true ) );
		if ( $trashed_at && time() >= $trashed_at + 30 * DAY_IN_SECONDS ) {
			self::permanently_delete_company( $company_id );
			throw new RuntimeException( 'Η περίοδος επαναφοράς των 30 ημερών έχει λήξει και η εταιρεία διαγράφηκε οριστικά.' );
		}
		$system_trash   = '' !== (string) get_post_meta( $company_id, MBCP_Lifecycle::REASON_META, true );
		$owner_id       = (int) get_post_field( 'post_author', $company_id );
		$consume_credit = $system_trash && ! user_can( $owner_id, 'manage_options' );
		if ( MBCP_Lifecycle::is_expiry_trash( $company_id ) && MBCP_Lifecycle::package_expired( $owner_id ) ) {
			throw new RuntimeException( 'Το πακέτο σας έχει λήξει. Ανανεώστε το από την ενότητα «Πακέτα και Χρέωση» και οι εταιρείες θα επανέλθουν αυτόματα.' );
		}
		// Εταιρείες που έφυγαν στον κάδο από το σύστημα (λήξη ή επιστροφή χρημάτων) χρειάζονται διαθέσιμη άδεια για να επανέλθουν.
		if ( $consume_credit && ! MBCP_WooCommerce::consume_credit( $owner_id ) ) {
			throw new RuntimeException( 'Δεν υπάρχει διαθέσιμη άδεια για την επαναφορά αυτής της εταιρείας. Αγοράστε ή αναβαθμίστε πακέτο από την ενότητα «Πακέτα και Χρέωση».' );
		}
		$previous_status = (string) get_post_meta( $company_id, '_mbcp_previous_status', true );
		$previous_status = in_array( $previous_status, array( 'publish', 'draft', 'pending', 'private' ), true ) ? $previous_status : 'draft';
		$result = wp_update_post( array( 'ID' => $company_id, 'post_status' => $previous_status ), true );
		if ( is_wp_error( $result ) ) {
			if ( $consume_credit ) {
				MBCP_WooCommerce::release_credit( $owner_id );
			}
			throw new RuntimeException( 'Η εταιρεία δεν επανήλθε. Δοκιμάστε ξανά.' );
		}
		delete_post_meta( $company_id, '_mbcp_trashed_at' );
		delete_post_meta( $company_id, '_mbcp_previous_status' );
		delete_post_meta( $company_id, MBCP_Lifecycle::REASON_META );
		self::redirect_with_notice( 'Η εταιρεία επανήλθε επιτυχώς στην προηγούμενη κατάστασή της.', 'success', $company_id );
	}

	public static function cleanup_expired_companies(): void {
		$expired_ids = get_posts(
			array(
				'post_type'      => 'mbcp_company',
				'post_status'    => 'trash',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'     => '_mbcp_trashed_at',
						'value'   => time() - 30 * DAY_IN_SECONDS,
						'compare' => '<=',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		foreach ( $expired_ids as $company_id ) {
			self::permanently_delete_company( (int) $company_id );
		}
	}

	private static function permanently_delete_company( int $company_id ): void {
		wp_delete_post( $company_id, true );
	}

	public static function cleanup_company_assets( int $company_id, WP_Post $post ): void {
		if ( 'mbcp_company' !== $post->post_type ) {
			return;
		}
		$filings = get_posts( array( 'post_type' => 'mbcp_filing', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_mbcp_company_id', 'meta_value' => $company_id ) );
		foreach ( $filings as $filing_id ) {
			$file_id = absint( get_post_meta( $filing_id, '_mbcp_file_id', true ) );
			wp_delete_post( $filing_id, true );
			if ( $file_id ) {
				wp_delete_attachment( $file_id, true );
			}
		}
		foreach ( array( '_mbcp_logo_id', '_mbcp_statute_id' ) as $attachment_meta ) {
			$attachment_id = absint( get_post_meta( $company_id, $attachment_meta, true ) );
			if ( $attachment_id ) {
				wp_delete_attachment( $attachment_id, true );
			}
		}
	}

	public static function cleanup_customer_account_assets( int $user_id, $reassign = null, $user = null ): void {
		$customer = $user instanceof WP_User ? $user : get_user_by( 'id', $user_id );
		if ( ! $customer instanceof WP_User || ( ! MBCP_Auth::is_customer_user( $customer ) && ! MBCP_Demo::is_demo_user( $user_id ) ) ) {
			return;
		}
		$company_ids = get_posts(
			array(
				'post_type'      => 'mbcp_company',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'trash' ),
				'author'         => $user_id,
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $company_ids as $company_id ) {
			wp_delete_post( (int) $company_id, true );
		}
		$avatar_id = absint( get_user_meta( $user_id, '_mbcp_avatar_id', true ) );
		if ( $avatar_id ) {
			wp_delete_attachment( $avatar_id, true );
		}
	}

	private static function upload_pdf( string $field, int $parent_id ): int {
		if ( MBCP_Demo::is_demo_user() ) {
			throw new RuntimeException( 'Οι μεταφορτώσεις αρχείων είναι απενεργοποιημένες στο demo.' );
		}
		if ( empty( $_FILES[ $field ]['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $_FILES[ $field ]['error'] ) {
			throw new RuntimeException( 'Επιλέξτε ένα έγκυρο αρχείο PDF.' );
		}
		$max_mb = MBCP_Demo::is_demo_user() ? 1 : min( 25, max( 1, absint( MBCP_Plugin::setting( 'max_upload_mb', 10 ) ) ) );
		if ( (int) $_FILES[ $field ]['size'] > $max_mb * MB_IN_BYTES ) {
			throw new RuntimeException( sprintf( 'Το PDF δεν μπορεί να ξεπερνά τα %d MB.', $max_mb ) );
		}
		$checked = wp_check_filetype_and_ext( $_FILES[ $field ]['tmp_name'], $_FILES[ $field ]['name'], array( 'pdf' => 'application/pdf' ) );
		if ( 'pdf' !== ( $checked['ext'] ?? '' ) || 'application/pdf' !== ( $checked['type'] ?? '' ) ) {
			throw new RuntimeException( 'Επιτρέπονται μόνο πραγματικά αρχεία PDF.' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$owner_id = absint( get_post_field( 'post_author', $parent_id ) ) ?: get_current_user_id();
		$attachment_id = self::media_handle_scoped_upload( $field, $parent_id, array(), array( 'test_form' => false, 'mimes' => array( 'pdf' => 'application/pdf' ) ), 'users/' . $owner_id . '/companies/' . $parent_id );
		if ( is_wp_error( $attachment_id ) ) {
			throw new RuntimeException( 'Η μεταφόρτωση απέτυχε: ' . $attachment_id->get_error_message() );
		}
		return (int) $attachment_id;
	}

	private static function upload_image( string $field, int $parent_id ): int {
		if ( MBCP_Demo::is_demo_user() ) {
			throw new RuntimeException( 'Οι μεταφορτώσεις αρχείων είναι απενεργοποιημένες στο demo.' );
		}
		if ( empty( $_FILES[ $field ]['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $_FILES[ $field ]['error'] ) {
			throw new RuntimeException( 'Επιλέξτε ένα έγκυρο αρχείο λογοτύπου.' );
		}
		$max_mb = MBCP_Demo::is_demo_user() ? 1 : 5;
		if ( (int) $_FILES[ $field ]['size'] > $max_mb * MB_IN_BYTES ) {
			throw new RuntimeException( sprintf( 'Το λογότυπο δεν μπορεί να ξεπερνά το όριο των %d MB.', $max_mb ) );
		}
		$mimes   = array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' );
		$checked = wp_check_filetype_and_ext( $_FILES[ $field ]['tmp_name'], $_FILES[ $field ]['name'], $mimes );
		if ( empty( $checked['ext'] ) || ! in_array( $checked['type'] ?? '', $mimes, true ) ) {
			throw new RuntimeException( 'Το λογότυπο πρέπει να είναι JPG, PNG ή WebP.' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$owner_id = absint( get_post_field( 'post_author', $parent_id ) ) ?: get_current_user_id();
		$attachment_id = self::media_handle_scoped_upload( $field, $parent_id, array(), array( 'test_form' => false, 'mimes' => $mimes ), 'users/' . $owner_id . '/companies/' . $parent_id );
		if ( is_wp_error( $attachment_id ) ) {
			throw new RuntimeException( 'Η μεταφόρτωση λογοτύπου απέτυχε: ' . $attachment_id->get_error_message() );
		}
		return (int) $attachment_id;
	}

	private static function media_handle_scoped_upload( string $field, int $parent_id, array $post_data, array $overrides, string $scope ) {
		self::$upload_subdirectory = 'mybusiness/' . trim( $scope, '/' );
		add_filter( 'upload_dir', array( __CLASS__, 'scoped_upload_directory' ), 20 );
		try {
			return media_handle_upload( $field, $parent_id, $post_data, $overrides );
		} finally {
			remove_filter( 'upload_dir', array( __CLASS__, 'scoped_upload_directory' ), 20 );
			self::$upload_subdirectory = '';
		}
	}

	public static function scoped_upload_directory( array $uploads ): array {
		if ( '' === self::$upload_subdirectory ) {
			return $uploads;
		}
		$subdirectory     = '/' . trim( self::$upload_subdirectory, '/' );
		$uploads['path']   = untrailingslashit( $uploads['basedir'] ) . $subdirectory;
		$uploads['url']    = untrailingslashit( $uploads['baseurl'] ) . $subdirectory;
		$uploads['subdir'] = $subdirectory;
		return $uploads;
	}

	public static function sanitize_subdomain( string $value ) {
		$value = strtolower( remove_accents( trim( $value ) ) );
		$value = preg_replace( '/[^a-z0-9-]/', '-', $value );
		$value = trim( preg_replace( '/-+/', '-', $value ), '-' );
		if ( strlen( $value ) < 3 || strlen( $value ) > 63 || ! preg_match( '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])$/', $value ) ) {
			return new WP_Error( 'invalid_subdomain', 'Το subdomain πρέπει να έχει 3–63 λατινικούς χαρακτήρες, αριθμούς ή παύλες.' );
		}
		$reserved = array_filter( array_map( 'trim', explode( ',', strtolower( (string) MBCP_Plugin::setting( 'reserved', '' ) ) ) ) );
		if ( in_array( $value, $reserved, true ) ) {
			return new WP_Error( 'reserved_subdomain', 'Αυτό το subdomain είναι δεσμευμένο.' );
		}
		return $value;
	}

	public static function subdomain_exists( string $subdomain, int $exclude_id = 0 ): bool {
		return (bool) get_posts(
			array(
				'post_type'      => 'mbcp_company',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'trash' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_mbcp_subdomain',
				'meta_value'     => $subdomain,
				'post__not_in'    => $exclude_id ? array( $exclude_id ) : array(),
			)
		);
	}

	public static function templates(): array {
		return get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				// 4.11.15: χωρίς όριο· τα πρότυπα εμφανίζονται μόνο ανά επιλεγμένο κλάδο και οι εικόνες φορτώνονται lazy.
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				'meta_key'       => '_mbcp_is_template',
				'meta_value'     => '1',
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	private static function is_allowed_template( int $page_id ): bool {
		return $page_id && 'page' === get_post_type( $page_id ) && 'publish' === get_post_status( $page_id ) && '1' === get_post_meta( $page_id, '_mbcp_is_template', true );
	}

	/**
	 * Single source of truth for the completion percentage.
	 * Must stay in sync with the checks in assets/dashboard.js (updateProgress).
	 */
	public static function completion_checks( int $company_id, bool $is_demo ): array {
		$has = static fn( string $key ): bool => '' !== trim( (string) get_post_meta( $company_id, $key, true ) );
		$checks = array(
			'legal_name'  => $has( '_mbcp_legal_name' ),
			'gemi_number' => $has( '_mbcp_gemi_number' ),
			'primary_kad' => $has( '_mbcp_primary_kad_code' ) && $has( '_mbcp_primary_kad_description' ),
			'email'       => $has( '_mbcp_email' ),
			'template'    => self::is_allowed_template( absint( get_post_meta( $company_id, '_mbcp_template_page_id', true ) ) ),
		);
		// 4.11.6: το καταστατικό είναι προαιρετικό και δεν μετρά ούτε στη δημοσίευση ούτε στο ποσοστό ολοκλήρωσης.
		if ( ! $is_demo ) {
			$checks['logo'] = (bool) absint( get_post_meta( $company_id, '_mbcp_logo_id', true ) );
		}
		return $checks;
	}

	public static function completion( int $company_id, bool $is_demo ): int {
		$checks = self::completion_checks( $company_id, $is_demo );
		return (int) round( count( array_filter( $checks ) ) / count( $checks ) * 100 );
	}

	/**
	 * Alphabetical comparison for Greek/Latin labels, ignoring case and accents.
	 */
	public static function compare_labels( string $a, string $b ): int {
		static $collator = null;
		if ( null === $collator && class_exists( 'Collator' ) ) {
			$collator = new Collator( 'el_GR' );
			$collator->setStrength( Collator::SECONDARY );
		}
		if ( $collator ) {
			return (int) $collator->compare( $a, $b );
		}
		$normalize = static function ( string $value ): string {
			$value = function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
			return strtr( $value, array( 'Α' => 'α', 'Β' => 'β', 'Γ' => 'γ', 'Δ' => 'δ', 'Ε' => 'ε', 'Ζ' => 'ζ', 'Η' => 'η', 'Θ' => 'θ', 'Ι' => 'ι', 'Κ' => 'κ', 'Λ' => 'λ', 'Μ' => 'μ', 'Ν' => 'ν', 'Ξ' => 'ξ', 'Ο' => 'ο', 'Π' => 'π', 'Ρ' => 'ρ', 'Σ' => 'σ', 'Τ' => 'τ', 'Υ' => 'υ', 'Φ' => 'φ', 'Χ' => 'χ', 'Ψ' => 'ψ', 'Ω' => 'ω', 'Ά' => 'α', 'Έ' => 'ε', 'Ή' => 'η', 'Ί' => 'ι', 'Ϊ' => 'ι', 'Ό' => 'ο', 'Ύ' => 'υ', 'Ϋ' => 'υ', 'Ώ' => 'ω', 'ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ϊ' => 'ι', 'ΐ' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ϋ' => 'υ', 'ΰ' => 'υ', 'ώ' => 'ω', 'ς' => 'σ' ) );
		};
		return strnatcmp( $normalize( $a ), $normalize( $b ) );
	}

	public static function redirect_with_notice( string $message, string $type, int $company_id = 0, string $panel = '' ): void {
		$key = wp_generate_password( 20, false );
		set_transient( 'mbcp_notice_' . $key, array( 'message' => $message, 'type' => $type, 'user' => get_current_user_id() ), MINUTE_IN_SECONDS );
		$args = array( 'mbcp_notice' => $key, 'company' => $company_id );
		if ( 'filings' === $panel ) {
			$args['mbcp_tab'] = 'filings';
		} elseif ( $panel ) {
			$args['mbcp_panel'] = $panel;
		}
		$url = add_query_arg( array_filter( $args ), MBCP_Plugin::dashboard_url() );
		wp_safe_redirect( $url );
		exit;
	}

	private static function get_notice(): array {
		$key = sanitize_key( wp_unslash( $_GET['mbcp_notice'] ?? '' ) );
		if ( ! $key ) {
			return array();
		}
		$notice = (array) get_transient( 'mbcp_notice_' . $key );
		delete_transient( 'mbcp_notice_' . $key );
		return ( (int) ( $notice['user'] ?? 0 ) === get_current_user_id() ) ? $notice : array();
	}

	public static function render(): string {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		if ( ! is_user_logged_in() ) {
			return '<div class="mbcp-login"><h2>Απαιτείται σύνδεση</h2><p>Συνδεθείτε ως πελάτης για να ανοίξετε το Panel Διαχείρισης.</p><a href="' . esc_url( MBCP_Plugin::login_url() ) . '">Μετάβαση στη σύνδεση</a></div>';
		}
		if ( ! current_user_can( 'manage_options' ) && ! MBCP_Auth::is_customer_user() ) {
			return '<div class="mbcp-login"><h2>Δεν υπάρχει πρόσβαση</h2><p>Ο λογαριασμός σας δεν είναι ενεργός πελάτης του MyBusiness.</p></div>';
		}
		$user_id = get_current_user_id();
		MBCP_Lifecycle::sync_user( $user_id );
		$is_demo = MBCP_Demo::is_demo_user( $user_id );
		$companies = get_posts( array( 'post_type' => 'mbcp_company', 'post_status' => array( 'publish', 'draft', 'trash' ), 'author' => $user_id, 'posts_per_page' => -1, 'orderby' => 'date', 'order' => 'DESC' ) );
		$tickets = $is_demo ? array() : MBCP_Tickets::for_user( $user_id );
		$demo_expires_at = $is_demo ? MBCP_Demo::expires_at( $user_id ) : 0;
		if ( current_user_can( 'manage_options' ) ) {
			$companies = get_posts( array( 'post_type' => 'mbcp_company', 'post_status' => array( 'publish', 'draft', 'trash' ), 'posts_per_page' => -1, 'orderby' => 'date', 'order' => 'DESC' ) );
		}
		$selected = absint( $_GET['company'] ?? 0 );
		if ( $selected && ! MBCP_Content::user_can_manage( $selected ) ) {
			$selected = 0;
		}
		if ( $selected && 'trash' === get_post_status( $selected ) ) {
			$selected = 0;
		}
		$notice = self::get_notice();
		ob_start();
		include MBCP_DIR . 'templates/dashboard.php';
		return (string) ob_get_clean();
	}
}
