<?php
defined( 'ABSPATH' ) || exit;

final class MBCP_Notifications {
	private const READ_META = '_mbcp_read_notifications';

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_type' ) );
		add_action( 'add_meta_boxes_mbcp_notification', array( __CLASS__, 'metabox' ) );
		add_action( 'save_post_mbcp_notification', array( __CLASS__, 'save_metabox' ) );
		add_action( 'wp_ajax_mbcp_mark_notifications_read', array( __CLASS__, 'ajax_mark_read' ) );
	}

	public static function register_type(): void {
		register_post_type(
			'mbcp_notification',
			array(
				'labels' => array(
					'name'          => 'Ειδοποιήσεις',
					'singular_name' => 'Ειδοποίηση',
					'add_new_item'  => 'Νέα ειδοποίηση',
					'edit_item'     => 'Επεξεργασία ειδοποίησης',
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => 'mbcp-hub',
				'supports'     => array( 'title', 'editor' ),
				'menu_icon'    => 'dashicons-bell',
				'capabilities' => array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' ), 'manage_options' ),
			)
		);
	}

	public static function metabox(): void {
		add_meta_box( 'mbcp-notification-settings', 'Ρυθμίσεις ειδοποίησης', array( __CLASS__, 'metabox_html' ), 'mbcp_notification', 'normal', 'high' );
	}

	public static function metabox_html( WP_Post $post ): void {
		wp_nonce_field( 'mbcp_save_notification', 'mbcp_notification_nonce' );
		$audience = (string) get_post_meta( $post->ID, '_mbcp_notification_audience', true ) ?: 'all';
		$type     = (string) get_post_meta( $post->ID, '_mbcp_notification_type', true ) ?: 'info';
		$users    = (string) get_post_meta( $post->ID, '_mbcp_notification_users', true );
		$package  = (string) get_post_meta( $post->ID, '_mbcp_notification_package', true );
		$link     = (string) get_post_meta( $post->ID, '_mbcp_notification_link', true );
		$label    = (string) get_post_meta( $post->ID, '_mbcp_notification_link_label', true );
		$starts   = (string) get_post_meta( $post->ID, '_mbcp_notification_starts', true );
		$expires  = (string) get_post_meta( $post->ID, '_mbcp_notification_expires', true );
		?>
		<table class="form-table" role="presentation">
			<tr><th><label for="mbcp-notification-type">Τύπος</label></th><td><select id="mbcp-notification-type" name="mbcp_notification_type"><option value="info" <?php selected( $type, 'info' ); ?>>Ενημέρωση</option><option value="success" <?php selected( $type, 'success' ); ?>>Επιτυχία</option><option value="warning" <?php selected( $type, 'warning' ); ?>>Προειδοποίηση</option><option value="important" <?php selected( $type, 'important' ); ?>>Σημαντικό</option></select></td></tr>
			<tr><th><label for="mbcp-notification-audience">Παραλήπτες</label></th><td><select id="mbcp-notification-audience" name="mbcp_notification_audience"><option value="all" <?php selected( $audience, 'all' ); ?>>Όλοι οι πελάτες</option><option value="users" <?php selected( $audience, 'users' ); ?>>Συγκεκριμένοι χρήστες</option><option value="package" <?php selected( $audience, 'package' ); ?>>Συγκεκριμένο πακέτο</option></select></td></tr>
			<tr><th><label for="mbcp-notification-users">User IDs</label></th><td><input class="regular-text" id="mbcp-notification-users" name="mbcp_notification_users" value="<?php echo esc_attr( $users ); ?>"><p class="description">Χωρισμένα με κόμμα, όταν έχουν επιλεγεί συγκεκριμένοι χρήστες.</p></td></tr>
			<tr><th><label for="mbcp-notification-package">Όνομα πακέτου</label></th><td><input class="regular-text" id="mbcp-notification-package" name="mbcp_notification_package" value="<?php echo esc_attr( $package ); ?>"><p class="description">Ακριβώς όπως εμφανίζεται στο WooCommerce.</p></td></tr>
			<tr><th><label for="mbcp-notification-link">Σύνδεσμος</label></th><td><input class="regular-text" type="url" id="mbcp-notification-link" name="mbcp_notification_link" value="<?php echo esc_attr( $link ); ?>"> <input class="regular-text" name="mbcp_notification_link_label" value="<?php echo esc_attr( $label ); ?>" placeholder="Κείμενο κουμπιού"></td></tr>
			<tr><th>Χρονικό διάστημα</th><td><label>Από <input type="datetime-local" name="mbcp_notification_starts" value="<?php echo esc_attr( $starts ); ?>"></label> &nbsp; <label>Έως <input type="datetime-local" name="mbcp_notification_expires" value="<?php echo esc_attr( $expires ); ?>"></label><p class="description">Κενό πεδίο σημαίνει χωρίς αντίστοιχο περιορισμό.</p></td></tr>
		</table>
		<?php
	}

	public static function save_metabox( int $post_id ): void {
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mbcp_notification_nonce'] ?? '' ) ), 'mbcp_save_notification' ) ) {
			return;
		}
		$audience = sanitize_key( wp_unslash( $_POST['mbcp_notification_audience'] ?? 'all' ) );
		$type     = sanitize_key( wp_unslash( $_POST['mbcp_notification_type'] ?? 'info' ) );
		update_post_meta( $post_id, '_mbcp_notification_audience', in_array( $audience, array( 'all', 'users', 'package' ), true ) ? $audience : 'all' );
		update_post_meta( $post_id, '_mbcp_notification_type', in_array( $type, array( 'info', 'success', 'warning', 'important' ), true ) ? $type : 'info' );
		update_post_meta( $post_id, '_mbcp_notification_users', implode( ',', array_filter( array_map( 'absint', explode( ',', (string) wp_unslash( $_POST['mbcp_notification_users'] ?? '' ) ) ) ) ) );
		update_post_meta( $post_id, '_mbcp_notification_package', sanitize_text_field( wp_unslash( $_POST['mbcp_notification_package'] ?? '' ) ) );
		update_post_meta( $post_id, '_mbcp_notification_link', esc_url_raw( wp_unslash( $_POST['mbcp_notification_link'] ?? '' ) ) );
		update_post_meta( $post_id, '_mbcp_notification_link_label', sanitize_text_field( wp_unslash( $_POST['mbcp_notification_link_label'] ?? '' ) ) );
		update_post_meta( $post_id, '_mbcp_notification_starts', sanitize_text_field( wp_unslash( $_POST['mbcp_notification_starts'] ?? '' ) ) );
		update_post_meta( $post_id, '_mbcp_notification_expires', sanitize_text_field( wp_unslash( $_POST['mbcp_notification_expires'] ?? '' ) ) );
	}

	public static function for_user( int $user_id, int $limit = 20 ): array {
		$posts = get_posts( array( 'post_type' => 'mbcp_notification', 'post_status' => 'publish', 'posts_per_page' => 100, 'orderby' => 'date', 'order' => 'DESC' ) );
		$now = time();
		$out = array();
		foreach ( $posts as $post ) {
			$starts  = (string) get_post_meta( $post->ID, '_mbcp_notification_starts', true );
			$expires = (string) get_post_meta( $post->ID, '_mbcp_notification_expires', true );
			$starts_at  = self::datetime_timestamp( $starts );
			$expires_at = self::datetime_timestamp( $expires );
			if ( ( $starts_at && $starts_at > $now ) || ( $expires_at && $expires_at < $now ) ) {
				continue;
			}
			$audience = (string) get_post_meta( $post->ID, '_mbcp_notification_audience', true ) ?: 'all';
			if ( 'users' === $audience ) {
				$users = array_map( 'absint', explode( ',', (string) get_post_meta( $post->ID, '_mbcp_notification_users', true ) ) );
				if ( ! in_array( $user_id, $users, true ) ) {
					continue;
				}
			} elseif ( 'package' === $audience ) {
				$package = (string) get_post_meta( $post->ID, '_mbcp_notification_package', true );
				if ( ! $package || false === stripos( (string) get_user_meta( $user_id, '_mbcp_package_name', true ), $package ) ) {
					continue;
				}
			}
			$out[] = $post;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	private static function datetime_timestamp( string $value ): int {
		if ( ! $value ) {
			return 0;
		}
		$date = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $value, wp_timezone() );
		return $date ? $date->getTimestamp() : 0;
	}

	public static function read_ids( int $user_id ): array {
		return array_values( array_unique( array_map( 'absint', (array) get_user_meta( $user_id, self::READ_META, true ) ) ) );
	}

	public static function unread_count( int $user_id, ?array $notifications = null ): int {
		$notifications = $notifications ?? self::for_user( $user_id );
		$read = self::read_ids( $user_id );
		return count( array_filter( $notifications, static fn( WP_Post $post ): bool => ! in_array( (int) $post->ID, $read, true ) ) );
	}

	public static function ajax_mark_read(): void {
		check_ajax_referer( 'mbcp_notifications', 'nonce' );
		if ( ! is_user_logged_in() || ( ! current_user_can( 'manage_options' ) && ! MBCP_Auth::is_customer_user() ) ) {
			wp_send_json_error( array( 'message' => 'Δεν υπάρχει πρόσβαση.' ), 403 );
		}
		$user_id = get_current_user_id();
		$visible = wp_list_pluck( self::for_user( $user_id, 100 ), 'ID' );
		$requested = array_map( 'absint', (array) wp_unslash( $_POST['ids'] ?? array() ) );
		$ids = $requested ? array_intersect( $visible, $requested ) : $visible;
		$read = array_slice( array_values( array_unique( array_merge( self::read_ids( $user_id ), $ids ) ) ), -500 );
		update_user_meta( $user_id, self::READ_META, $read );
		wp_send_json_success( array( 'unread' => self::unread_count( $user_id ) ) );
	}
}
