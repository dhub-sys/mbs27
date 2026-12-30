<?php
defined( 'ABSPATH' ) || exit;

final class MBCP_Tickets {
	private const SUPPORT_EMAIL = 'support@mybusiness.gr';

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_type' ) );
		add_shortcode( 'mybusiness_support_admin', array( __CLASS__, 'standalone_shortcode' ) );
		add_filter( 'template_include', array( __CLASS__, 'standalone_template' ), 40 );
		add_action( 'template_redirect', array( __CLASS__, 'protect_standalone' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'standalone_assets' ) );
		add_action( 'admin_post_mbcp_admin_ticket_reply', array( __CLASS__, 'admin_reply' ) );
		add_action( 'admin_post_mbcp_admin_ticket_status', array( __CLASS__, 'admin_status' ) );
		add_action( 'admin_post_mbcp_admin_ticket_bulk_delete', array( __CLASS__, 'admin_bulk_delete' ) );
		add_action( 'wp_ajax_mbcp_ticket_thread', array( __CLASS__, 'ajax_thread' ) );
		add_action( 'wp_ajax_mbcp_ticket_live_reply', array( __CLASS__, 'ajax_reply' ) );
		add_action( 'wp_ajax_mbcp_ticket_notifications', array( __CLASS__, 'ajax_notifications' ) );
		add_action( 'wp_ajax_mbcp_ticket_delete_message', array( __CLASS__, 'ajax_delete_message' ) );
		add_action( 'wp_ajax_mbcp_ticket_panel', array( __CLASS__, 'ajax_panel' ) );
		add_action( 'wp_ajax_mbcp_ticket_set_status', array( __CLASS__, 'ajax_set_status' ) );
	}

	private static function is_standalone(): bool {
		$page_id = absint( MBCP_Plugin::setting( 'support_admin_page_id', 0 ) );
		return $page_id && is_page( $page_id );
	}

	public static function protect_standalone(): void {
		if ( ! self::is_standalone() ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Η σελίδα υποστήριξης είναι διαθέσιμη μόνο στους administrators.', 'Δεν επιτρέπεται η πρόσβαση', array( 'response' => 403 ) );
		}
		nocache_headers();
	}

	public static function standalone_template( string $template ): string {
		if ( self::is_standalone() ) {
			return MBCP_DIR . 'templates/standalone-support-admin.php';
		}
		return $template;
	}

	public static function standalone_assets(): void {
		if ( ! self::is_standalone() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_enqueue_style( 'mbcp-admin', MBCP_URL . 'assets/admin.css', array(), MBCP_Plugin::asset_version( 'assets/admin.css' ) );
		wp_enqueue_style( 'mbcp-support-admin', MBCP_URL . 'assets/support-admin.css', array( 'mbcp-admin' ), MBCP_Plugin::asset_version( 'assets/support-admin.css' ) );
		wp_enqueue_script( 'mbcp-tickets', MBCP_URL . 'assets/tickets.js', array(), MBCP_Plugin::asset_version( 'assets/tickets.js' ), true );
		wp_localize_script( 'mbcp-tickets', 'mbcpTickets', self::script_config( 'admin', 'admin_standalone' ) );
	}

	public static function notification_setting( string $key, bool $default = true ): bool {
		$settings = (array) get_option( 'mbcp_settings', array() );
		return array_key_exists( $key, $settings ) ? '1' === (string) $settings[ $key ] : $default;
	}

	public static function script_config( string $role = '', string $context = '' ): array {
		if ( ! $role ) {
			$role = current_user_can( 'manage_options' ) ? 'admin' : 'customer';
		}
		$context = $context ?: ( 'admin' === $role ? 'admin_wp' : 'customer_panel' );
		$visual  = self::notification_setting( 'support_notify_' . $context . '_visual' );
		$sound   = self::notification_setting( 'support_notify_' . $context . '_sound' );
		return array(
			'ajaxUrl'             => admin_url( 'admin-ajax.php' ),
			'nonce'               => wp_create_nonce( 'mbcp_ticket_live' ),
			'pollInterval'        => 1500,
			'notificationInterval'=> 3000,
			'role'                => $role,
			'notificationsEnabled'=> $visual || $sound,
			'visual'              => $visual,
			'sound'               => $sound,
			'hiddenInterval'      => 15000,
			'push'                => 'admin' === $role && MBCP_Push::supported() ? array(
				'publicKey' => MBCP_Push::public_key(),
				'swUrl'     => MBCP_Push::service_worker_url(),
			) : null,
		);
	}

	public static function register_type(): void {
		register_post_type(
			'mbcp_ticket',
			array(
				'labels'       => array( 'name' => 'Tickets', 'singular_name' => 'Ticket' ),
				'public'       => false,
				'show_ui'      => false,
				'supports'     => array( 'title', 'editor', 'author' ),
				'map_meta_cap' => true,
			)
		);
		self::ensure_ticket_numbers();
	}

	private static function ensure_ticket_numbers(): void {
		if ( get_option( 'mbcp_ticket_numbers_migrated' ) ) {
			return;
		}
		$ticket_ids = get_posts(
			array(
				'post_type'      => 'mbcp_ticket',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);
		$sequence = 0;
		foreach ( $ticket_ids as $ticket_id ) {
			$sequence++;
			update_post_meta( (int) $ticket_id, '_mbcp_ticket_number', $sequence );
		}
		update_option( 'mbcp_ticket_sequence', $sequence, false );
		update_option( 'mbcp_ticket_numbers_migrated', '1', false );
	}

	private static function next_ticket_number(): int {
		global $wpdb;
		if ( false === get_option( 'mbcp_ticket_sequence', false ) ) {
			add_option( 'mbcp_ticket_sequence', 0, '', false );
		}
		$option_name = 'mbcp_ticket_sequence';
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID(CAST(option_value AS UNSIGNED) + 1) WHERE option_name = %s",
				$option_name
			)
		);
		$number = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );
		wp_cache_delete( $option_name, 'options' );
		if ( $number < 1 ) {
			$number = absint( get_option( $option_name, 0 ) ) + 1;
			update_option( $option_name, $number, false );
		}
		return $number;
	}

	public static function statuses(): array {
		return array(
			'open'        => 'Ανοιχτό',
			'in_progress' => 'Σε εξέλιξη',
			'closed'      => 'Κλειστό',
		);
	}

	public static function for_user( int $user_id ): array {
		return get_posts(
			array(
				'post_type'      => 'mbcp_ticket',
				'post_status'    => 'publish',
				'author'         => $user_id,
				'posts_per_page' => 50,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);
	}

	public static function replies( int $ticket_id ): array {
		return get_comments(
			array(
				'post_id' => $ticket_id,
				'status'  => 'approve',
				'type'    => 'mbcp_ticket_reply',
				'orderby' => 'comment_date_gmt',
				'order'   => 'ASC',
			)
		);
	}

	public static function status( int $ticket_id ): string {
		$status = (string) get_post_meta( $ticket_id, '_mbcp_ticket_status', true );
		return isset( self::statuses()[ $status ] ) ? $status : 'open';
	}

	public static function ticket_number( int $ticket_id ): string {
		$number = absint( get_post_meta( $ticket_id, '_mbcp_ticket_number', true ) );
		if ( ! $number && 'mbcp_ticket' === get_post_type( $ticket_id ) ) {
			$number = self::next_ticket_number();
			update_post_meta( $ticket_id, '_mbcp_ticket_number', $number );
		}
		return '#' . str_pad( (string) $number, 6, '0', STR_PAD_LEFT );
	}

	public static function support_name( $fallback_user = null ): string {
		$name = trim( (string) MBCP_Plugin::setting( 'support_display_name', '' ) );
		if ( $name ) {
			return $name;
		}
		return $fallback_user instanceof WP_User && $fallback_user->display_name ? $fallback_user->display_name : 'MyBusiness Support';
	}

	public static function support_avatar_url( $fallback_user = null, int $size = 80 ): string {
		$avatar_id = absint( MBCP_Plugin::setting( 'support_avatar_id', 0 ) );
		$custom    = $avatar_id ? wp_get_attachment_image_url( $avatar_id, array( $size, $size ) ) : '';
		if ( $custom ) {
			return (string) $custom;
		}
		$fallback = $fallback_user instanceof WP_User ? $fallback_user->ID : self::SUPPORT_EMAIL;
		return (string) get_avatar_url( $fallback, array( 'size' => $size, 'default' => 'mystery' ) );
	}

	public static function user_can_access( int $ticket_id, int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		return 'mbcp_ticket' === get_post_type( $ticket_id ) && ( current_user_can( 'manage_options' ) || (int) get_post_field( 'post_author', $ticket_id ) === $user_id );
	}

	private static function message_state( int $ticket_id ): array {
		$raw_count    = get_post_meta( $ticket_id, '_mbcp_ticket_message_count', true );
		$stored_count = absint( $raw_count );
		$stored_role  = (string) get_post_meta( $ticket_id, '_mbcp_ticket_last_role', true );
		if ( '' !== $raw_count && in_array( $stored_role, array( 'admin', 'customer', 'none' ), true ) ) {
			return array( 'count' => $stored_count, 'role' => $stored_role );
		}
		return self::rebuild_message_state( $ticket_id );
	}

	private static function rebuild_message_state( int $ticket_id ): array {
		$replies  = self::replies( $ticket_id );
		$last     = $replies ? end( $replies ) : null;
		$has_initial = ! get_post_meta( $ticket_id, '_mbcp_initial_message_deleted', true );
		$last_role = $last ? (string) get_comment_meta( $last->comment_ID, '_mbcp_reply_role', true ) : ( $has_initial ? 'customer' : 'none' );
		if ( ! in_array( $last_role, array( 'admin', 'none' ), true ) ) {
			$last_role = 'customer';
		}
		$state = array(
			'count' => count( $replies ) + ( $has_initial ? 1 : 0 ),
			'role'  => $last_role,
		);
		update_post_meta( $ticket_id, '_mbcp_ticket_message_count', $state['count'] );
		update_post_meta( $ticket_id, '_mbcp_ticket_last_role', $state['role'] );
		return $state;
	}

	private static function seen_key( string $viewer_role ): string {
		return 'admin' === $viewer_role ? '_mbcp_ticket_seen_admin' : '_mbcp_ticket_seen_customer';
	}

	private static function unread_state( int $ticket_id, string $viewer_role ): array {
		$state = self::message_state( $ticket_id );
		$seen  = absint( get_post_meta( $ticket_id, self::seen_key( $viewer_role ), true ) );
		$state['unread'] = $viewer_role !== $state['role'] && $state['count'] > $seen;
		$state['token']  = $ticket_id . ':' . $state['count'] . ':' . $state['role'];
		return $state;
	}

	public static function is_unread( int $ticket_id, string $viewer_role ): bool {
		return (bool) self::unread_state( $ticket_id, $viewer_role )['unread'];
	}

	private static function mark_seen( int $ticket_id, string $viewer_role, int $count ): void {
		update_post_meta( $ticket_id, self::seen_key( $viewer_role ), max( 1, $count ) );
	}

	public static function unread_count( string $viewer_role = '', int $user_id = 0 ): int {
		$viewer_role = $viewer_role ?: ( current_user_can( 'manage_options' ) ? 'admin' : 'customer' );
		$args = array(
			'post_type'      => 'mbcp_ticket',
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'fields'         => 'ids',
		);
		if ( 'customer' === $viewer_role ) {
			$args['author'] = $user_id ?: get_current_user_id();
		}
		$count = 0;
		foreach ( get_posts( $args ) as $ticket_id ) {
			if ( self::unread_state( (int) $ticket_id, $viewer_role )['unread'] ) {
				$count++;
			}
		}
		return $count;
	}

	private static function notifications_payload( string $viewer_role ): array {
		$args = array(
			'post_type'      => 'mbcp_ticket',
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);
		if ( 'customer' === $viewer_role ) {
			$args['author'] = get_current_user_id();
		}
		$unread = array();
		foreach ( get_posts( $args ) as $ticket ) {
			$state = self::unread_state( (int) $ticket->ID, $viewer_role );
			if ( ! $state['unread'] ) {
				continue;
			}
			$unread[] = array( 'ticket' => $ticket, 'state' => $state );
		}
		$latest = $unread[0] ?? null;
		$url = '';
		if ( $latest ) {
			$url = 'admin' === $viewer_role
				? add_query_arg( 'ticket', $latest['ticket']->ID, MBCP_Plugin::support_admin_url() )
				: add_query_arg( array( 'mbcp_panel' => 'support', 'ticket' => $latest['ticket']->ID ), MBCP_Plugin::dashboard_url() );
		}
		$customer = '';
		$excerpt  = '';
		if ( $latest ) {
			$latest_id = (int) $latest['ticket']->ID;
			if ( 'admin' === $viewer_role ) {
				$owner    = get_user_by( 'id', (int) $latest['ticket']->post_author );
				$customer = $owner ? $owner->display_name : '';
			} else {
				$customer = self::support_name();
			}
			$replies = self::replies( $latest_id );
			$text    = $replies ? (string) end( $replies )->comment_content : (string) $latest['ticket']->post_content;
			$excerpt = wp_html_excerpt( preg_replace( '/\s+/u', ' ', $text ), 140, '…' );
		}
		return array(
			'unreadCount'    => count( $unread ),
			'latestToken'    => $latest ? $latest['state']['token'] : '',
			'latestTitle'    => $latest ? get_the_title( $latest['ticket'] ) : '',
			'latestUrl'      => $url,
			'latestNumber'   => $latest ? self::ticket_number( (int) $latest['ticket']->ID ) : '',
			'latestCustomer' => $customer,
			'latestExcerpt'  => $excerpt,
		);
	}

	/** Περιεχόμενο της ειδοποίησης push: το πιο πρόσφατο μη αναγνωσμένο ticket. */
	public static function push_summary(): array {
		$payload = self::notifications_payload( 'admin' );
		$count   = (int) $payload['unreadCount'];
		$token   = (string) $payload['latestToken'];
		$ticket_id = $token ? absint( strtok( $token, ':' ) ) : 0;
		$customer  = $ticket_id ? get_user_by( 'id', (int) get_post_field( 'post_author', $ticket_id ) ) : false;
		return array(
			'title' => $count ? ( $customer ? $customer->display_name . ' · ' : '' ) . 'Νέο μήνυμα υποστήριξης' : 'MyBusiness Support',
			'body'  => $count ? ( $ticket_id ? self::ticket_number( $ticket_id ) . ' ' : '' ) . $payload['latestTitle'] . ( $count > 1 ? sprintf( ' (+%d ακόμη)', $count - 1 ) : '' ) . ( $payload['latestExcerpt'] ? "\n" . $payload['latestExcerpt'] : '' ) : 'Δεν υπάρχουν νέα μηνύματα.',
			'url'   => $payload['latestUrl'] ?: MBCP_Plugin::support_admin_url(),
			'tag'   => 'mbcp-support-' . ( $ticket_id ?: 'all' ),
			'icon'  => self::support_avatar_url( null, 128 ),
		);
	}

	public static function create_from_manager(): void {
		$user_id    = get_current_user_id();
		$subject    = sanitize_text_field( wp_unslash( $_POST['ticket_subject'] ?? '' ) );
		$message    = sanitize_textarea_field( wp_unslash( $_POST['ticket_message'] ?? '' ) );
		$company_id = absint( $_POST['ticket_company_id'] ?? 0 );
		if ( get_transient( 'mbcp_ticket_create_' . $user_id ) ) {
			throw new RuntimeException( 'Περιμένετε ένα λεπτό πριν δημιουργήσετε νέο ticket.' );
		}
		if ( mb_strlen( $subject ) < 4 || mb_strlen( $subject ) > 160 ) {
			throw new RuntimeException( 'Ο τίτλος του ticket πρέπει να έχει 4 έως 160 χαρακτήρες.' );
		}
		if ( mb_strlen( $message ) < 10 || mb_strlen( $message ) > 10000 ) {
			throw new RuntimeException( 'Η περιγραφή του αιτήματος πρέπει να έχει 10 έως 10.000 χαρακτήρες.' );
		}
		if ( $company_id && ( ! MBCP_Content::user_can_manage( $company_id, $user_id ) || 'trash' === get_post_status( $company_id ) ) ) {
			throw new RuntimeException( 'Η επιλεγμένη εταιρεία δεν είναι διαθέσιμη.' );
		}
		$ticket_id = self::open_ticket( $user_id, $subject, $message, array( '_mbcp_ticket_company_id' => $company_id ) );
		set_transient( 'mbcp_ticket_create_' . $user_id, 1, MINUTE_IN_SECONDS );
		self::redirect_manager( 'Το ticket δημιουργήθηκε και η ομάδα υποστήριξης ενημερώθηκε.', 'success', $ticket_id );
	}

	/** Δημιουργεί ticket πελάτη και ειδοποιεί την υποστήριξη. Χρησιμοποιείται και από αυτόματα αιτήματα (π.χ. επιστροφή χρημάτων). */
	public static function open_ticket( int $user_id, string $subject, string $message, array $meta = array() ): int {
		$ticket_id = wp_insert_post(
			array(
				'post_type'    => 'mbcp_ticket',
				'post_status'  => 'publish',
				'post_title'   => $subject,
				'post_content' => $message,
				'post_author'  => $user_id,
			),
			true
		);
		if ( is_wp_error( $ticket_id ) ) {
			throw new RuntimeException( 'Το ticket δεν δημιουργήθηκε. Δοκιμάστε ξανά.' );
		}
		update_post_meta( $ticket_id, '_mbcp_ticket_status', 'open' );
		update_post_meta( $ticket_id, '_mbcp_ticket_company_id', 0 );
		update_post_meta( $ticket_id, '_mbcp_ticket_number', self::next_ticket_number() );
		update_post_meta( $ticket_id, '_mbcp_ticket_message_count', 1 );
		update_post_meta( $ticket_id, '_mbcp_ticket_last_role', 'customer' );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $ticket_id, $key, $value );
		}
		self::notify_support( (int) $ticket_id, $message, 'Νέο ticket' );
		return (int) $ticket_id;
	}

	public static function redirect_to_ticket( string $message, int $ticket_id ): void {
		self::redirect_manager( $message, 'success', $ticket_id );
	}

	public static function reply_from_manager(): void {
		$ticket_id = absint( $_POST['ticket_id'] ?? 0 );
		$message   = sanitize_textarea_field( wp_unslash( $_POST['ticket_reply'] ?? '' ) );
		if ( ! self::user_can_access( $ticket_id ) || current_user_can( 'manage_options' ) ) {
			throw new RuntimeException( 'Δεν έχετε πρόσβαση σε αυτό το ticket.' );
		}
		if ( mb_strlen( $message ) < 2 || mb_strlen( $message ) > 10000 ) {
			throw new RuntimeException( 'Η απάντηση πρέπει να έχει 2 έως 10.000 χαρακτήρες.' );
		}
		self::insert_reply( $ticket_id, get_current_user_id(), $message, 'customer' );
		update_post_meta( $ticket_id, '_mbcp_ticket_status', 'open' );
		self::touch( $ticket_id );
		self::notify_support( $ticket_id, $message, 'Νέα απάντηση πελάτη' );
		self::redirect_manager( 'Η απάντησή σας στάλθηκε στην υποστήριξη.', 'success', $ticket_id );
	}

	public static function admin_reply(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.' );
		}
		$ticket_id = absint( $_POST['ticket_id'] ?? 0 );
		check_admin_referer( 'mbcp_admin_ticket_reply_' . $ticket_id );
		$message = sanitize_textarea_field( wp_unslash( $_POST['ticket_reply'] ?? '' ) );
		if ( 'mbcp_ticket' !== get_post_type( $ticket_id ) || mb_strlen( $message ) < 2 || mb_strlen( $message ) > 10000 ) {
			self::redirect_admin( $ticket_id, 'invalid_reply' );
		}
		self::insert_reply( $ticket_id, get_current_user_id(), $message, 'admin' );
		update_post_meta( $ticket_id, '_mbcp_ticket_status', 'in_progress' );
		self::touch( $ticket_id );
		self::notify_customer( $ticket_id, $message );
		self::redirect_admin( $ticket_id, 'replied' );
	}

	public static function admin_status(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.' );
		}
		$ticket_id = absint( $_POST['ticket_id'] ?? 0 );
		check_admin_referer( 'mbcp_admin_ticket_status_' . $ticket_id );
		$status = sanitize_key( wp_unslash( $_POST['ticket_status'] ?? '' ) );
		if ( 'mbcp_ticket' !== get_post_type( $ticket_id ) || ! isset( self::statuses()[ $status ] ) ) {
			self::redirect_admin( $ticket_id, 'invalid_status' );
		}
		update_post_meta( $ticket_id, '_mbcp_ticket_status', $status );
		self::touch( $ticket_id );
		self::notify_status( $ticket_id, $status );
		self::redirect_admin( $ticket_id, 'status_updated' );
	}

	/** Οριστική διαγραφή επιλεγμένων ή όλων των tickets (μαζί με τα μηνύματά τους). */
	public static function admin_bulk_delete(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.' );
		}
		check_admin_referer( 'mbcp_admin_ticket_bulk_delete' );
		$mode       = sanitize_key( wp_unslash( $_POST['bulk'] ?? '' ) );
		$return_url = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['return_url'] ?? '' ) ), admin_url( 'admin.php?page=mbcp-tickets' ) );
		$ticket_ids = array();
		if ( 'all' === $mode ) {
			if ( 'ΔΙΑΓΡΑΦΗ' !== trim( (string) wp_unslash( $_POST['confirm_delete_all'] ?? '' ) ) ) {
				wp_safe_redirect( add_query_arg( 'mbcp_ticket_notice', 'invalid_delete', $return_url ) );
				exit;
			}
			$ticket_ids = get_posts( array( 'post_type' => 'mbcp_ticket', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) );
		} elseif ( 'selected' === $mode ) {
			$ticket_ids = array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ticket_ids'] ?? array() ) ) );
		}
		$deleted = 0;
		foreach ( $ticket_ids as $ticket_id ) {
			if ( 'mbcp_ticket' === get_post_type( (int) $ticket_id ) && wp_delete_post( (int) $ticket_id, true ) ) {
				++$deleted;
			}
		}
		if ( 'all' === $mode && ! empty( $_POST['reset_numbering'] ) ) {
			update_option( 'mbcp_ticket_sequence', 0, false );
		}
		wp_safe_redirect( add_query_arg( 'mbcp_tickets_deleted', $deleted, remove_query_arg( 'ticket', $return_url ) ) );
		exit;
	}

	/** Κάρτα με τα στοιχεία του πελάτη, ώστε η υποστήριξη να μη χρειάζεται να τα αναζητά αλλού. */
	private static function customer_context( int $ticket_id, $user ): void {
		if ( ! $user instanceof WP_User ) {
			return;
		}
		$plan      = MBCP_WooCommerce::user_plan( $user->ID );
		$snapshot  = MBCP_WooCommerce::license_snapshot( $user->ID );
		$companies = get_posts( array( 'post_type' => 'mbcp_company', 'author' => $user->ID, 'post_status' => array( 'publish', 'draft', 'trash' ), 'posts_per_page' => 20 ) );
		$order_id  = absint( get_post_meta( $ticket_id, '_mbcp_ticket_order_id', true ) );
		$order     = $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
		$rows      = array(
			'Πακέτο'          => (string) $plan['name'] . ' · ' . (string) $plan['status'],
			'Λήξη'            => ! empty( $plan['renewal'] ) ? wp_date( 'd/m/Y', (int) $plan['renewal'] ) : '—',
			'Άδειες'          => sprintf( '%d διαθέσιμες / %d συνολικά', (int) $snapshot['credits'], (int) $snapshot['capacity'] ),
			'Τηλέφωνο'        => (string) get_user_meta( $user->ID, '_mbcp_phone', true ) ?: (string) get_user_meta( $user->ID, 'billing_phone', true ) ?: '—',
			'Πελάτης από'     => wp_date( 'd/m/Y', strtotime( $user->user_registered ) ),
		);
		echo '<section class="mbcp-ticket-customer"><h2>Στοιχεία πελάτη</h2><dl>';
		foreach ( $rows as $label => $value ) {
			echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
		}
		echo '</dl>';
		if ( $companies ) {
			echo '<h3>Εταιρείες</h3><ul>';
			foreach ( $companies as $company ) {
				$url   = 'publish' === $company->post_status ? MBCP_Plugin::company_url( $company->ID ) : '';
				$state = 'publish' === $company->post_status ? 'Δημοσιευμένη' : ( 'trash' === $company->post_status ? 'Στον κάδο' : 'Πρόχειρη' );
				echo '<li>' . ( $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $company ) ) . ' ↗</a>' : esc_html( get_the_title( $company ) ) ) . ' <small>' . esc_html( $state ) . '</small></li>';
			}
			echo '</ul>';
		}
		echo '<p class="mbcp-ticket-customer-links"><a href="' . esc_url( get_edit_user_link( $user->ID ) ) . '">Προφίλ χρήστη</a>';
		if ( $order ) {
			echo ' · <a href="' . esc_url( $order->get_edit_order_url() ) . '">Παραγγελία #' . esc_html( $order->get_order_number() ) . ' (' . esc_html( wc_get_order_status_name( $order->get_status() ) ) . ')</a>';
		}
		echo '</p></section>';
	}

	/**
	 * Ενιαία ομάδα χειριστηρίων ειδοποιήσεων: push, επιλογή ήχου και δοκιμή. Ο ήχος παράγεται
	 * από το tickets.js και η επιλογή αποθηκεύεται ανά browser.
	 */
	private static function push_toggle(): void {
		$sounds  = array( 'chime' => 'Chime', 'ding' => 'Ding', 'bell' => 'Καμπάνα', 'pop' => 'Pop', 'double' => 'Διπλό beep', 'alert' => 'Επείγον', 'none' => 'Χωρίς ήχο' );
		$bell    = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>';
		$speaker = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M11 5 6 9H2v6h4l5 4V5zM15.5 8.5a5 5 0 0 1 0 7M19 5a10 10 0 0 1 0 14"/></svg>';
		$play    = '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M8 5v14l11-7z"/></svg>';
		echo '<div class="mbcp-notify-controls" role="group" aria-label="Ειδοποιήσεις υποστήριξης">';
		if ( MBCP_Push::supported() ) {
			echo '<button type="button" class="mbcp-notify-push" data-mbcp-push-toggle data-state="off">' . $bell . '<span data-mbcp-push-label>Ενεργοποίηση ειδοποιήσεων</span></button><span class="mbcp-notify-divider" aria-hidden="true"></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '<label class="mbcp-notify-sound" title="Ήχος ειδοποίησης">' . $speaker . '<span class="mbcp-sr-only">Ήχος ειδοποίησης</span><select data-mbcp-sound-select>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		foreach ( $sounds as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></label><button type="button" class="mbcp-notify-test" data-mbcp-sound-test title="Δοκιμή ήχου" aria-label="Δοκιμή ήχου">' . $play . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<span class="mbcp-notify-locked">Κάντε ένα κλικ στη σελίδα για να ενεργοποιηθεί ο ήχος</span></div>';
	}

	private static function insert_reply( int $ticket_id, int $user_id, string $message, string $role ): void {
		$user          = get_user_by( 'id', $user_id );
		$current_state = self::message_state( $ticket_id );
		$author_name   = 'admin' === $role ? self::support_name( $user ) : ( $user ? $user->display_name : 'Πελάτης' );
		$author_email  = 'admin' === $role ? self::SUPPORT_EMAIL : ( $user ? $user->user_email : '' );
		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID'      => $ticket_id,
				'comment_content'      => $message,
				'comment_type'         => 'mbcp_ticket_reply',
				'comment_approved'     => 1,
				'user_id'              => $user_id,
				'comment_author'       => $author_name,
				'comment_author_email' => $author_email,
			)
		);
		if ( ! $comment_id ) {
			throw new RuntimeException( 'Η απάντηση δεν αποθηκεύτηκε. Δοκιμάστε ξανά.' );
		}
		update_comment_meta( $comment_id, '_mbcp_reply_role', $role );
		update_post_meta( $ticket_id, '_mbcp_ticket_message_count', $current_state['count'] + 1 );
		update_post_meta( $ticket_id, '_mbcp_ticket_last_role', 'admin' === $role ? 'admin' : 'customer' );
	}

	public static function ajax_thread(): void {
		check_ajax_referer( 'mbcp_ticket_live', 'nonce' );
		$ticket_id = absint( $_POST['ticket_id'] ?? 0 );
		if ( ! is_user_logged_in() || ! self::user_can_access( $ticket_id ) ) {
			wp_send_json_error( array( 'message' => 'Δεν έχετε πρόσβαση σε αυτή τη συνομιλία.' ), 403 );
		}
		$viewer_role = current_user_can( 'manage_options' ) ? 'admin' : 'customer';
		$state       = self::unread_state( $ticket_id, $viewer_role );
		$payload     = self::thread_payload( $ticket_id );
		$payload['incomingUnread']  = $state['unread'];
		$payload['notificationToken'] = $state['token'];
		self::mark_seen( $ticket_id, $viewer_role, $state['count'] );
		wp_send_json_success( $payload );
	}

	public static function ajax_notifications(): void {
		check_ajax_referer( 'mbcp_ticket_live', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Η σύνδεσή σας έληξε.' ), 403 );
		}
		$viewer_role = current_user_can( 'manage_options' ) ? 'admin' : 'customer';
		wp_send_json_success( self::notifications_payload( $viewer_role ) );
	}

	public static function ajax_delete_message(): void {
		check_ajax_referer( 'mbcp_ticket_live', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Μόνο administrator μπορεί να διαγράψει μήνυμα.' ), 403 );
		}
		$ticket_id   = absint( $_POST['ticket_id'] ?? 0 );
		$message_id  = absint( $_POST['message_id'] ?? 0 );
		$message_type = sanitize_key( wp_unslash( $_POST['message_type'] ?? '' ) );
		if ( 'mbcp_ticket' !== get_post_type( $ticket_id ) ) {
			wp_send_json_error( array( 'message' => 'Το ticket δεν βρέθηκε.' ), 404 );
		}
		if ( 'initial' === $message_type && $message_id === $ticket_id ) {
			update_post_meta( $ticket_id, '_mbcp_initial_message_deleted', '1' );
		} elseif ( 'reply' === $message_type ) {
			$comment = get_comment( $message_id );
			if ( ! $comment || (int) $comment->comment_post_ID !== $ticket_id || 'mbcp_ticket_reply' !== $comment->comment_type ) {
				wp_send_json_error( array( 'message' => 'Το μήνυμα δεν βρέθηκε.' ), 404 );
			}
			if ( ! wp_trash_comment( $message_id ) ) {
				wp_send_json_error( array( 'message' => 'Το μήνυμα δεν μεταφέρθηκε στον κάδο.' ), 500 );
			}
		} else {
			wp_send_json_error( array( 'message' => 'Μη έγκυρος τύπος μηνύματος.' ), 422 );
		}
		$state = self::rebuild_message_state( $ticket_id );
		self::mark_seen( $ticket_id, 'admin', $state['count'] );
		self::touch( $ticket_id );
		$payload = self::thread_payload( $ticket_id );
		$payload['incomingUnread'] = false;
		$payload['notificationToken'] = $ticket_id . ':' . $state['count'] . ':' . $state['role'];
		wp_send_json_success( $payload );
	}

	public static function ajax_reply(): void {
		check_ajax_referer( 'mbcp_ticket_live', 'nonce' );
		$ticket_id = absint( $_POST['ticket_id'] ?? 0 );
		$message   = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );
		$user_id   = get_current_user_id();
		if ( ! $user_id || ! self::user_can_access( $ticket_id, $user_id ) ) {
			wp_send_json_error( array( 'message' => 'Δεν έχετε πρόσβαση σε αυτή τη συνομιλία.' ), 403 );
		}
		if ( mb_strlen( $message ) < 2 || mb_strlen( $message ) > 10000 ) {
			wp_send_json_error( array( 'message' => 'Το μήνυμα πρέπει να έχει 2 έως 10.000 χαρακτήρες.' ), 422 );
		}
		$lock_key = 'mbcp_ticket_reply_' . $ticket_id . '_' . $user_id;
		if ( get_transient( $lock_key ) ) {
			wp_send_json_error( array( 'message' => 'Το μήνυμα αποστέλλεται ήδη.' ), 429 );
		}
		set_transient( $lock_key, 1, 2 );
		try {
			$is_admin = current_user_can( 'manage_options' );
			self::insert_reply( $ticket_id, $user_id, $message, $is_admin ? 'admin' : 'customer' );
			update_post_meta( $ticket_id, '_mbcp_ticket_status', $is_admin ? 'in_progress' : 'open' );
			self::touch( $ticket_id );
			if ( $is_admin ) {
				self::notify_customer( $ticket_id, $message );
			} else {
				self::notify_support( $ticket_id, $message, 'Νέα απάντηση πελάτη' );
			}
		} catch ( RuntimeException $e ) {
			delete_transient( $lock_key );
			wp_send_json_error( array( 'message' => $e->getMessage() ), 500 );
		}
		delete_transient( $lock_key );
		$payload = self::thread_payload( $ticket_id );
		$state   = self::unread_state( $ticket_id, $is_admin ? 'admin' : 'customer' );
		self::mark_seen( $ticket_id, $is_admin ? 'admin' : 'customer', $state['count'] );
		$payload['incomingUnread'] = false;
		$payload['notificationToken'] = $state['token'];
		wp_send_json_success( $payload );
	}

	private static function thread_payload( int $ticket_id, string $viewer_role = '' ): array {
		$viewer_role = $viewer_role ?: ( current_user_can( 'manage_options' ) ? 'admin' : 'customer' );
		$ticket = get_post( $ticket_id );
		$owner  = get_user_by( 'id', (int) $ticket->post_author );
		$messages = array();
		if ( ! get_post_meta( $ticket_id, '_mbcp_initial_message_deleted', true ) ) {
			$messages[] = self::message_payload(
				'ticket-' . $ticket_id,
				'customer',
				$owner,
				(string) $ticket->post_content,
				(int) get_post_time( 'U', true, $ticket ),
				'initial',
				$ticket_id
			);
		}
		foreach ( self::replies( $ticket_id ) as $reply ) {
			$role   = 'admin' === (string) get_comment_meta( $reply->comment_ID, '_mbcp_reply_role', true ) ? 'admin' : 'customer';
			$author = $reply->user_id ? get_user_by( 'id', (int) $reply->user_id ) : get_user_by( 'email', $reply->comment_author_email );
			$messages[] = self::message_payload(
				'reply-' . $reply->comment_ID,
				$role,
				$author,
					(string) $reply->comment_content,
					(int) strtotime( $reply->comment_date_gmt . ' UTC' ),
					'reply',
					(int) $reply->comment_ID
				);
		}
		$status = self::status( $ticket_id );
		$modified = get_post_modified_time( 'U', true, $ticket );
		// «Διαβάστηκε»: το τελευταίο μήνυμα είναι του θεατή και η άλλη πλευρά έχει δει όλα τα μηνύματα.
		$state      = self::message_state( $ticket_id );
		$other_role = 'admin' === $viewer_role ? 'customer' : 'admin';
		$read       = $state['role'] === $viewer_role && absint( get_post_meta( $ticket_id, self::seen_key( $other_role ), true ) ) >= $state['count'];
		return array(
			'readByOther' => $read,
			'viewerRole' => $viewer_role,
			'ticketId'   => $ticket_id,
			'status'     => $status,
			'statusLabel'=> self::statuses()[ $status ],
			'messageCount'=> count( $messages ),
			'modified'   => $modified,
			'modifiedLabel'=> human_time_diff( $modified, current_time( 'timestamp', true ) ) . ' πριν',
			'messages'   => $messages,
		);
	}

	private static function message_payload( string $id, string $role, $user, string $message, int $timestamp, string $type, int $message_id ): array {
		$user_id = $user instanceof WP_User ? $user->ID : 0;
		$is_admin = 'admin' === $role;
		$avatar  = $is_admin ? self::support_avatar_url( $user ) : get_avatar_url( $user_id ?: self::SUPPORT_EMAIL, array( 'size' => 80, 'default' => 'mystery' ) );
		return array(
			'id'       => $id,
			'role'     => $role,
			'author'   => $is_admin ? self::support_name( $user ) : ( $user instanceof WP_User ? $user->display_name : 'Πελάτης' ),
			'roleLabel'=> $is_admin ? 'MyBusiness Support' : 'Πελάτης',
			'avatar'   => esc_url_raw( $avatar ),
			'date'     => wp_date( 'd/m/Y H:i', $timestamp ),
			'day'      => wp_date( 'Y-m-d', $timestamp ),
			'time'     => wp_date( 'H:i', $timestamp ),
			'message'  => $message,
			'canDelete'=> current_user_can( 'manage_options' ),
			'deleteType'=> $type,
			'deleteId' => $message_id,
		);
	}

	private static function touch( int $ticket_id ): void {
		wp_update_post( array( 'ID' => $ticket_id, 'post_modified' => current_time( 'mysql' ), 'post_modified_gmt' => current_time( 'mysql', true ) ) );
	}

	private static function notify_support( int $ticket_id, string $message, string $event ): void {
		$user = get_user_by( 'id', (int) get_post_field( 'post_author', $ticket_id ) );
		$admin_url = add_query_arg( array( 'page' => 'mbcp-tickets', 'ticket' => $ticket_id ), admin_url( 'admin.php' ) );
		$subject = sprintf( '[%s] %s: %s', self::ticket_number( $ticket_id ), $event, get_the_title( $ticket_id ) );
		$body = $event . "\n\nΠελάτης: " . ( $user ? $user->display_name . ' <' . $user->user_email . '>' : '—' ) . "\nTicket: " . self::ticket_number( $ticket_id ) . "\n\n" . $message . "\n\nΔιαχείριση: " . $admin_url;
		$headers = array( 'From: MyBusiness.gr <noreply@mybusiness.gr>' );
		if ( $user && is_email( $user->user_email ) ) {
			$headers[] = 'Reply-To: ' . $user->display_name . ' <' . $user->user_email . '>';
		}
		wp_mail( self::SUPPORT_EMAIL, $subject, $body, $headers );
		MBCP_Push::notify_support_team();
	}

	private static function notify_customer( int $ticket_id, string $message ): void {
		$user = get_user_by( 'id', (int) get_post_field( 'post_author', $ticket_id ) );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return;
		}
		$url = add_query_arg( array( 'mbcp_panel' => 'support', 'ticket' => $ticket_id ), MBCP_Plugin::dashboard_url() );
		$subject = sprintf( '[%s] Νέα απάντηση από το MyBusiness Support', self::ticket_number( $ticket_id ) );
		$body = "Υπάρχει νέα απάντηση στο ticket «" . get_the_title( $ticket_id ) . "».\n\n" . $message . "\n\nΔείτε ολόκληρο το νήμα και απαντήστε μέσα από το Panel Διαχείρισης:\n" . $url;
		wp_mail( $user->user_email, $subject, $body, array( 'From: MyBusiness.gr <noreply@mybusiness.gr>', 'Reply-To: MyBusiness Support <' . self::SUPPORT_EMAIL . '>' ) );
	}

	private static function notify_status( int $ticket_id, string $status ): void {
		$user = get_user_by( 'id', (int) get_post_field( 'post_author', $ticket_id ) );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return;
		}
		$url     = add_query_arg( array( 'mbcp_panel' => 'support', 'ticket' => $ticket_id ), MBCP_Plugin::dashboard_url() );
		$label   = self::statuses()[ $status ] ?? $status;
		$subject = sprintf( '[%s] Ενημέρωση κατάστασης ticket', self::ticket_number( $ticket_id ) );
		$body    = "Η κατάσταση του ticket «" . get_the_title( $ticket_id ) . "» άλλαξε σε {$label}.\n\nΔείτε το ιστορικό στο Panel Διαχείρισης:\n" . $url;
		wp_mail( $user->user_email, $subject, $body, array( 'From: MyBusiness.gr <noreply@mybusiness.gr>', 'Reply-To: MyBusiness Support <' . self::SUPPORT_EMAIL . '>' ) );
	}

	private static function redirect_manager( string $message, string $type, int $ticket_id = 0 ): void {
		$key = wp_generate_password( 20, false );
		set_transient( 'mbcp_notice_' . $key, array( 'message' => $message, 'type' => $type, 'user' => get_current_user_id() ), MINUTE_IN_SECONDS );
		$url = add_query_arg( array_filter( array( 'mbcp_notice' => $key, 'mbcp_panel' => 'support', 'ticket' => $ticket_id ) ), MBCP_Plugin::dashboard_url() );
		wp_safe_redirect( $url );
		exit;
	}

	private static function redirect_admin( int $ticket_id, string $notice ): void {
		$return_url = esc_url_raw( wp_unslash( $_POST['return_url'] ?? '' ) );
		$fallback   = add_query_arg( array( 'page' => 'mbcp-tickets', 'ticket' => $ticket_id ), admin_url( 'admin.php' ) );
		$target     = wp_validate_redirect( $return_url, $fallback );
		wp_safe_redirect( add_query_arg( 'mbcp_ticket_notice', $notice, $target ) );
		exit;
	}

	public static function admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		self::render_admin_interface( false );
	}

	public static function standalone_shortcode(): string {
		if ( ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		ob_start();
		self::render_admin_interface( true );
		return (string) ob_get_clean();
	}

	private static function render_admin_interface( bool $standalone ): void {
		$notice_key = sanitize_key( wp_unslash( $_GET['mbcp_ticket_notice'] ?? '' ) );
		$notices = array(
			'replied'        => 'Η απάντηση αποθηκεύτηκε και στάλθηκε στον πελάτη.',
			'status_updated' => 'Η κατάσταση του ticket ενημερώθηκε.',
			'invalid_reply'  => 'Η απάντηση δεν ήταν έγκυρη.',
			'invalid_status' => 'Η κατάσταση που επιλέξατε δεν είναι έγκυρη.',
			'invalid_delete' => 'Για να διαγραφούν όλα τα tickets πληκτρολογήστε ΔΙΑΓΡΑΦΗ στο πεδίο επιβεβαίωσης.',
		);
		$ticket_id = absint( $_GET['ticket'] ?? 0 );
		if ( $ticket_id && 'mbcp_ticket' !== get_post_type( $ticket_id ) ) {
			$ticket_id = 0;
		}
		$status_filter = sanitize_key( wp_unslash( $_GET['ticket_status'] ?? '' ) );
		$search        = sanitize_text_field( wp_unslash( $_GET['ticket_search'] ?? '' ) );
		$args = array( 'post_type' => 'mbcp_ticket', 'post_status' => 'publish', 'posts_per_page' => 200, 'orderby' => 'modified', 'order' => 'DESC' );
		if ( isset( self::statuses()[ $status_filter ] ) ) {
			$args['meta_key'] = '_mbcp_ticket_status';
			$args['meta_value'] = $status_filter;
		}
		$tickets = get_posts( $args );
		if ( '' !== $search ) {
			$needle  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $search ) : strtolower( $search );
			$tickets = array_values( array_filter( $tickets, static function ( WP_Post $ticket ) use ( $needle ): bool {
				$owner = get_user_by( 'id', (int) $ticket->post_author );
				$hay   = implode( ' ', array( self::ticket_number( $ticket->ID ), $ticket->post_title, $owner ? $owner->display_name . ' ' . $owner->user_email : '' ) );
				$hay   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $hay ) : strtolower( $hay );
				return false !== strpos( $hay, $needle );
			} ) );
		}
		$counts = array( '' => 0 );
		foreach ( get_posts( array( 'post_type' => 'mbcp_ticket', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $counted_id ) {
			$counted_status = self::status( (int) $counted_id );
			$counts[ $counted_status ] = ( $counts[ $counted_status ] ?? 0 ) + 1;
			++$counts[''];
		}
		$base_url = $standalone ? MBCP_Plugin::support_admin_url() : admin_url( 'admin.php?page=mbcp-tickets' );
		$list_url = add_query_arg( array_filter( array( 'ticket_status' => $status_filter, 'ticket_search' => $search ) ), $base_url );
		$deleted  = absint( $_GET['mbcp_tickets_deleted'] ?? 0 );
		?>
		<div class="wrap mbcp-ticket-admin mbcp-inbox <?php echo $ticket_id ? 'has-selected' : ''; ?>" data-mbcp-inbox data-standalone="<?php echo $standalone ? '1' : '0'; ?>" data-base-url="<?php echo esc_url( $list_url ); ?>">
		<div class="mbcp-ticket-page-title"><div><span>MYBUSINESS SUPPORT</span><h1>Αιτήματα υποστήριξης</h1><p>Όλες οι συνομιλίες με τους πελάτες σε ένα inbox.</p></div><div class="mbcp-ticket-title-actions"><?php echo MBCP_Support_Hours::badge_html( 'admin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php self::push_toggle(); ?><?php if ( ! $standalone ) : ?><a class="button button-primary" href="<?php echo esc_url( MBCP_Plugin::support_admin_url() ); ?>" target="_blank" rel="noopener">Πλήρης οθόνη ↗</a><?php endif; ?></div></div>
		<?php if ( isset( $notices[ $notice_key ] ) ) : ?><div class="notice inline mbcp-ticket-notice <?php echo esc_attr( str_starts_with( $notice_key, 'invalid' ) ? 'notice-error' : 'notice-success' ); ?>"><p><?php echo esc_html( $notices[ $notice_key ] ); ?></p></div><?php endif; ?>
		<?php if ( $deleted ) : ?><div class="notice inline mbcp-ticket-notice notice-success"><p><?php echo esc_html( sprintf( 'Διαγράφηκαν οριστικά %d tickets.', $deleted ) ); ?></p></div><?php endif; ?>
		<div class="mbcp-inbox-grid">
			<form class="mbcp-inbox-list" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mbcp-ticket-bulk><?php wp_nonce_field( 'mbcp_admin_ticket_bulk_delete' ); ?><input type="hidden" name="action" value="mbcp_admin_ticket_bulk_delete"><input type="hidden" name="return_url" value="<?php echo esc_url( $list_url ); ?>">
				<div class="mbcp-inbox-tools">
					<div class="mbcp-inbox-search"><input type="search" form="mbcp-inbox-search" name="ticket_search" value="<?php echo esc_attr( $search ); ?>" placeholder="Αναζήτηση: αριθμός, θέμα, πελάτης, email" aria-label="Αναζήτηση tickets"><button class="button" type="submit" form="mbcp-inbox-search">Αναζήτηση</button></div>
					<nav class="mbcp-ticket-filters"><a class="<?php echo '' === $status_filter ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array_filter( array( 'ticket_search' => $search ) ), $base_url ) ); ?>">Όλα <b><?php echo esc_html( $counts[''] ); ?></b></a><?php foreach ( self::statuses() as $key => $label ) : ?><a class="<?php echo $key === $status_filter ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array_filter( array( 'ticket_status' => $key, 'ticket_search' => $search ) ), $base_url ) ); ?>"><?php echo esc_html( $label ); ?> <b><?php echo esc_html( $counts[ $key ] ?? 0 ); ?></b></a><?php endforeach; ?></nav>
					<label class="mbcp-inbox-select-all"><input type="checkbox" data-mbcp-ticket-select-all> Επιλογή όλων</label>
				</div>
				<div class="mbcp-inbox-cards">
					<?php if ( ! $tickets ) : ?><div class="mbcp-inbox-empty"><?php echo '' !== $search ? 'Δεν βρέθηκαν tickets για την αναζήτηση.' : 'Δεν υπάρχουν αιτήματα υποστήριξης.'; ?></div><?php endif; ?>
					<?php foreach ( $tickets as $ticket ) { self::inbox_card( $ticket, $base_url, $ticket_id ); } ?>
				</div>
				<div class="mbcp-ticket-bulk"><button class="button" type="submit" name="bulk" value="selected" data-mbcp-ticket-delete-selected disabled>Οριστική διαγραφή επιλεγμένων</button><details><summary>Διαγραφή όλων των tickets</summary><p>Διαγράφει οριστικά <strong>όλα</strong> τα tickets και τα μηνύματά τους. Η ενέργεια δεν αναιρείται.</p><label><input type="checkbox" name="reset_numbering" value="1"> Μηδενισμός αρίθμησης (το επόμενο ticket θα είναι #000001)</label><label>Πληκτρολογήστε <code>ΔΙΑΓΡΑΦΗ</code> για επιβεβαίωση: <input type="text" name="confirm_delete_all" autocomplete="off"></label><button class="button button-link-delete" type="submit" name="bulk" value="all">Διαγραφή όλων</button></details></div>
			</form>
			<form id="mbcp-inbox-search" method="get" action="<?php echo esc_url( $base_url ); ?>" hidden><?php if ( ! $standalone ) : ?><input type="hidden" name="page" value="mbcp-tickets"><?php endif; ?><?php if ( $status_filter ) : ?><input type="hidden" name="ticket_status" value="<?php echo esc_attr( $status_filter ); ?>"><?php endif; ?></form>
			<section class="mbcp-inbox-panel" data-mbcp-inbox-panel>
				<?php if ( $ticket_id ) { self::admin_ticket_view( $ticket_id, $standalone ); } else { self::inbox_placeholder(); } ?>
			</section>
		</div>
		</div>
		<?php
	}

	private static function inbox_placeholder(): void {
		echo '<div class="mbcp-inbox-placeholder"><svg viewBox="0 0 24 24" width="40" height="40" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg><strong>Επιλέξτε μια συνομιλία</strong><span>Τα tickets που περιμένουν απάντηση εμφανίζονται με πορτοκαλί ένδειξη χρόνου.</span></div>';
	}

	/** Σύντομο απόσπασμα του τελευταίου μηνύματος ενός ticket. */
	private static function last_message_excerpt( int $ticket_id, int $length = 110 ): string {
		$replies = self::replies( $ticket_id );
		$text    = $replies ? (string) end( $replies )->comment_content : (string) get_post_field( 'post_content', $ticket_id );
		return wp_html_excerpt( (string) preg_replace( '/\s+/u', ' ', $text ), $length, '…' );
	}

	private static function short_age( int $seconds ): string {
		if ( $seconds < HOUR_IN_SECONDS ) {
			return max( 1, (int) floor( $seconds / MINUTE_IN_SECONDS ) ) . '′';
		}
		if ( $seconds < DAY_IN_SECONDS ) {
			return (int) floor( $seconds / HOUR_IN_SECONDS ) . 'ω';
		}
		return (int) floor( $seconds / DAY_IN_SECONDS ) . 'ημ';
	}

	/** Κάρτα ticket στο inbox: πελάτης, θέμα, απόσπασμα, χρόνος, κατάσταση και αναμονή. */
	private static function inbox_card( WP_Post $ticket, string $base_url, int $selected_id ): void {
		$ticket_id = (int) $ticket->ID;
		$user      = get_user_by( 'id', (int) $ticket->post_author );
		$status    = self::status( $ticket_id );
		$state     = self::unread_state( $ticket_id, 'admin' );
		$age       = max( 0, time() - (int) get_post_modified_time( 'U', true, $ticket ) );
		$waiting   = 'customer' === $state['role'] && 'closed' !== $status;
		$type      = (string) get_post_meta( $ticket_id, '_mbcp_ticket_type', true );
		$is_refund = 'refund_request' === $type;
		$classes   = array( 'mbcp-inbox-card' );
		if ( $state['unread'] ) {
			$classes[] = 'is-unread';
		}
		if ( $ticket_id === $selected_id ) {
			$classes[] = 'is-active';
		}
		?>
		<article class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-mbcp-inbox-card="<?php echo esc_attr( $ticket_id ); ?>">
			<input type="checkbox" name="ticket_ids[]" value="<?php echo esc_attr( $ticket_id ); ?>" data-mbcp-ticket-select aria-label="Επιλογή ticket">
			<a class="mbcp-inbox-link" href="<?php echo esc_url( add_query_arg( 'ticket', $ticket_id, $base_url ) ); ?>" data-mbcp-inbox-open="<?php echo esc_attr( $ticket_id ); ?>">
				<img class="mbcp-inbox-avatar" src="<?php echo esc_url( get_avatar_url( $user ? $user->ID : 0, array( 'size' => 72, 'default' => 'mystery' ) ) ); ?>" alt="">
				<span class="mbcp-inbox-body">
					<span class="mbcp-inbox-row"><strong><?php echo esc_html( $user ? $user->display_name : 'Άγνωστος πελάτης' ); ?></strong><time title="<?php echo esc_attr( get_the_modified_date( 'd/m/Y H:i', $ticket ) ); ?>"><?php echo esc_html( self::short_age( $age ) ); ?></time></span>
					<span class="mbcp-inbox-subject"><?php echo esc_html( self::ticket_number( $ticket_id ) ); ?> · <?php echo esc_html( get_the_title( $ticket ) ); ?></span>
					<span class="mbcp-inbox-excerpt"><?php echo esc_html( self::last_message_excerpt( $ticket_id ) ); ?></span>
					<span class="mbcp-inbox-meta"><em class="mbcp-ticket-status mbcp-ticket-status--<?php echo esc_attr( $status ); ?>" data-mbcp-card-status><?php echo esc_html( self::statuses()[ $status ] ); ?></em><?php if ( $waiting ) : ?><span class="mbcp-inbox-waiting <?php echo $age > 4 * HOUR_IN_SECONDS ? 'is-late' : ''; ?>">Περιμένει <?php echo esc_html( self::short_age( $age ) ); ?></span><?php endif; ?><?php if ( $is_refund ) : ?><span class="mbcp-ticket-type mbcp-ticket-type--refund">Επιστροφή χρημάτων</span><?php elseif ( 'industry_request' === $type ) : ?><span class="mbcp-ticket-type mbcp-ticket-type--industry">Νέος κλάδος</span><?php endif; ?></span>
				</span>
			</a>
		</article>
		<?php
	}

	/** Έτοιμες απαντήσεις από τις Ρυθμίσεις: μπλοκ που χωρίζονται με γραμμή «---», με πρώτη γραμμή τον τίτλο. */
	public static function canned_replies(): array {
		$raw     = str_replace( "\r", '', (string) MBCP_Plugin::setting( 'support_canned_replies', '' ) );
		$replies = array();
		foreach ( preg_split( '/^\s*---\s*$/m', $raw ) as $block ) {
			$lines = explode( "\n", trim( $block ) );
			$title = trim( (string) array_shift( $lines ) );
			$text  = trim( implode( "\n", $lines ) );
			if ( '' !== $title && '' !== $text ) {
				$replies[] = array( 'title' => $title, 'text' => $text );
			}
		}
		return $replies;
	}

	private static function canned_select( int $ticket_id, $user ): string {
		$replies = self::canned_replies();
		if ( ! $replies ) {
			return '<span class="mbcp-canned-empty">Έτοιμες απαντήσεις: ορίστε τις στο MyBusiness → Ρυθμίσεις.</span>';
		}
		$first = $user instanceof WP_User ? ( trim( (string) $user->first_name ) ?: $user->display_name ) : '';
		$map   = array( '{name}' => $first, '{ticket}' => self::ticket_number( $ticket_id ), '{support}' => self::support_name() );
		$html  = '<select data-mbcp-canned aria-label="Έτοιμη απάντηση"><option value="">Έτοιμη απάντηση…</option>';
		foreach ( $replies as $index => $reply ) {
			$html .= '<option value="' . esc_attr( $index ) . '" data-text="' . esc_attr( strtr( $reply['text'], $map ) ) . '">' . esc_html( $reply['title'] ) . '</option>';
		}
		return $html . '</select>';
	}

	public static function ajax_panel(): void {
		check_ajax_referer( 'mbcp_ticket_live', 'nonce' );
		$ticket_id = absint( $_POST['ticket_id'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) || 'mbcp_ticket' !== get_post_type( $ticket_id ) ) {
			wp_send_json_error( array( 'message' => 'Το ticket δεν βρέθηκε.' ), 404 );
		}
		ob_start();
		self::admin_ticket_view( $ticket_id, ! empty( $_POST['standalone'] ) );
		wp_send_json_success( array( 'html' => (string) ob_get_clean() ) );
	}

	public static function ajax_set_status(): void {
		check_ajax_referer( 'mbcp_ticket_live', 'nonce' );
		$ticket_id = absint( $_POST['ticket_id'] ?? 0 );
		$status    = sanitize_key( wp_unslash( $_POST['ticket_status'] ?? '' ) );
		if ( ! current_user_can( 'manage_options' ) || 'mbcp_ticket' !== get_post_type( $ticket_id ) || ! isset( self::statuses()[ $status ] ) ) {
			wp_send_json_error( array( 'message' => 'Η κατάσταση δεν ενημερώθηκε.' ), 422 );
		}
		if ( self::status( $ticket_id ) !== $status ) {
			update_post_meta( $ticket_id, '_mbcp_ticket_status', $status );
			self::touch( $ticket_id );
			self::notify_status( $ticket_id, $status );
		}
		wp_send_json_success( self::thread_payload( $ticket_id, 'admin' ) );
	}

	private static function admin_ticket_view( int $ticket_id, bool $standalone = false ): void {
		$ticket     = get_post( $ticket_id );
		$user       = get_user_by( 'id', (int) $ticket->post_author );
		$status     = self::status( $ticket_id );
		$company_id = absint( get_post_meta( $ticket_id, '_mbcp_ticket_company_id', true ) );
		$admin_user = wp_get_current_user();
		$base_url   = $standalone ? MBCP_Plugin::support_admin_url() : admin_url( 'admin.php?page=mbcp-tickets' );
		$return_url = add_query_arg( 'ticket', $ticket_id, $base_url );
		$state      = self::message_state( $ticket_id );
		?>
		<div class="mbcp-ticket-panel" data-mbcp-live-ticket data-ticket-id="<?php echo esc_attr( $ticket_id ); ?>" data-ticket-status="<?php echo esc_attr( $status ); ?>">
			<header class="mbcp-ticket-panel-head">
				<a class="mbcp-ticket-back" href="<?php echo esc_url( $base_url ); ?>" data-mbcp-inbox-back>← Inbox</a>
				<img class="mbcp-inbox-avatar" src="<?php echo esc_url( get_avatar_url( $user ? $user->ID : 0, array( 'size' => 88, 'default' => 'mystery' ) ) ); ?>" alt="">
				<div class="mbcp-ticket-panel-title"><span><?php echo esc_html( self::ticket_number( $ticket_id ) ); ?><?php echo $company_id ? ' · ' . esc_html( get_the_title( $company_id ) ) : ''; ?></span><h2><?php echo esc_html( get_the_title( $ticket ) ); ?></h2><p><?php echo esc_html( $user ? $user->display_name . ' · ' . $user->user_email : 'Άγνωστος πελάτης' ); ?> · <span data-mbcp-message-count><?php echo esc_html( $state['count'] ); ?> <?php echo 1 === (int) $state['count'] ? 'μήνυμα' : 'μηνύματα'; ?></span></p></div>
				<form class="mbcp-status-pills" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" aria-label="Κατάσταση ticket"><?php wp_nonce_field( 'mbcp_admin_ticket_status_' . $ticket_id ); ?><input type="hidden" name="action" value="mbcp_admin_ticket_status"><input type="hidden" name="ticket_id" value="<?php echo esc_attr( $ticket_id ); ?>"><input type="hidden" name="return_url" value="<?php echo esc_url( $return_url ); ?>"><?php foreach ( self::statuses() as $key => $label ) : ?><button type="submit" name="ticket_status" value="<?php echo esc_attr( $key ); ?>" class="mbcp-status-pill mbcp-status-pill--<?php echo esc_attr( $key ); ?> <?php echo $key === $status ? 'is-active' : ''; ?>" data-mbcp-status-set="<?php echo esc_attr( $key ); ?>" aria-pressed="<?php echo $key === $status ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button><?php endforeach; ?></form>
			</header>
			<details class="mbcp-ticket-customer-toggle"><summary>Στοιχεία πελάτη</summary><?php self::customer_context( $ticket_id, $user ); ?></details>
			<div class="mbcp-chat-thread" data-mbcp-ticket-thread aria-live="polite"><p class="mbcp-chat-loading">Φόρτωση συνομιλίας…</p></div>
			<form class="mbcp-chat-composer" data-mbcp-chat-form data-mbcp-role="admin" data-mbcp-author="<?php echo esc_attr( self::support_name( $admin_user ) ); ?>" data-mbcp-avatar="<?php echo esc_url( self::support_avatar_url( $admin_user, 80 ) ); ?>" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post"><?php wp_nonce_field( 'mbcp_admin_ticket_reply_' . $ticket_id ); ?><input type="hidden" name="action" value="mbcp_admin_ticket_reply"><input type="hidden" name="ticket_id" value="<?php echo esc_attr( $ticket_id ); ?>"><input type="hidden" name="return_url" value="<?php echo esc_url( $return_url ); ?>">
				<label class="mbcp-sr-only" for="mbcp-admin-ticket-reply-<?php echo esc_attr( $ticket_id ); ?>">Απάντηση</label>
				<textarea id="mbcp-admin-ticket-reply-<?php echo esc_attr( $ticket_id ); ?>" name="ticket_reply" rows="3" maxlength="10000" required placeholder="Γράψτε την απάντησή σας… (Ctrl+Enter για αποστολή)"></textarea>
				<div class="mbcp-chat-composer-bar"><?php echo self::canned_select( $ticket_id, $user ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><small>Ο πελάτης ειδοποιείται και με email.</small><button class="button button-primary" type="submit">Αποστολή</button></div>
			</form>
		</div>
		<?php
	}
}
