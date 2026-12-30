<?php
defined( 'ABSPATH' ) || exit;

final class MBCP_Admin {
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'map_meta_cap', array( __CLASS__, 'protect_footer' ), 10, 4 );
		add_action( 'admin_init', array( __CLASS__, 'settings' ) );
		add_action( 'add_meta_boxes_page', array( __CLASS__, 'template_metabox' ) );
		add_action( 'save_post_page', array( __CLASS__, 'save_template_metabox' ) );
		add_action( 'add_meta_boxes_mbcp_company', array( __CLASS__, 'company_metabox' ) );
		add_action( 'save_post_mbcp_company', array( __CLASS__, 'save_company_metabox' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'user_credits_field' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'user_credits_field' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_user_credits' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_user_credits' ) );
		add_action( 'admin_post_mbcp_toggle_template', array( __CLASS__, 'toggle_template' ) );
		add_action( 'admin_post_mbcp_toggle_header', array( __CLASS__, 'toggle_header' ) );
		add_action( 'admin_post_mbcp_assign_header', array( __CLASS__, 'assign_header' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'company_row_actions' ), 10, 2 );
		add_action( 'admin_post_mbcp_cancel_company_activation', array( __CLASS__, 'cancel_company_activation' ) );
		add_action( 'admin_post_mbcp_terminate_demo', array( __CLASS__, 'terminate_demo' ) );
		add_action( 'admin_notices', array( __CLASS__, 'license_return_notice' ) );
	}

	public static function menu(): void {
		$show_badge   = MBCP_Tickets::notification_setting( 'support_notify_admin_wp_visual' );
		$unread       = $show_badge ? MBCP_Tickets::unread_count( 'admin' ) : 0;
		$unread_badge = $unread ? ' <span class="awaiting-mod mbcp-ticket-menu-count" data-mbcp-ticket-unread>' . number_format_i18n( $unread ) . '</span>' : ' <span class="awaiting-mod mbcp-ticket-menu-count" data-mbcp-ticket-unread hidden>0</span>';
		add_menu_page( 'MyBusiness', 'MyBusiness' . $unread_badge, 'manage_options', 'mbcp-hub', array( __CLASS__, 'overview_page' ), 'dashicons-building', 56 );
		add_submenu_page( 'mbcp-hub', 'Αρχική MyBusiness', 'Αρχική', 'manage_options', 'mbcp-hub', array( __CLASS__, 'overview_page' ), 0 );
		add_submenu_page( 'mbcp-hub', 'Πελάτες MyBusiness', 'Πελάτες', 'manage_options', 'mbcp-customers', array( __CLASS__, 'customers_page' ), 20 );
		add_submenu_page( 'mbcp-hub', 'Πρότυπα εταιρικών σελίδων', 'Πρότυπα', 'manage_options', 'mbcp-templates', array( __CLASS__, 'templates_page' ), 30 );
		add_submenu_page( 'mbcp-hub', 'Header layouts εταιρικών σελίδων', 'Headers', 'manage_options', 'mbcp-headers', array( __CLASS__, 'headers_page' ), 32 );
		add_submenu_page( 'mbcp-hub', 'Αιτήματα υποστήριξης', 'Υποστήριξη' . $unread_badge, 'manage_options', 'mbcp-tickets', array( 'MBCP_Tickets', 'admin_page' ), 35 );
		add_submenu_page( 'mbcp-hub', 'Demo περιβάλλον', 'Demo', 'manage_options', 'mbcp-demo', array( __CLASS__, 'demo_page' ), 37 );
		add_submenu_page( 'mbcp-hub', 'Ρυθμίσεις MyBusiness', 'Ρυθμίσεις', 'manage_options', 'mbcp-settings', array( __CLASS__, 'settings_page' ), 40 );
		add_submenu_page( null, 'Ακύρωση ενεργοποίησης', 'Ακύρωση ενεργοποίησης', 'manage_options', 'mbcp-cancel-activation', array( __CLASS__, 'cancel_activation_page' ) );
		global $submenu;
		if ( isset( $submenu['mbcp-hub'][0][0] ) ) {
			$submenu['mbcp-hub'][0][0] = 'Αρχική';
		}
	}

	private static function customer_orders( int $user_id ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		return wc_get_orders(
			array(
				'customer_id' => $user_id,
				'status'      => function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array( 'processing', 'completed' ),
				'limit'       => 100,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);
	}

	private static function order_license_details( $order ): array {
		$plan = 'MyBusiness';
		$licenses = absint( $order->get_meta( '_mbcp_slots_granted', true ) );
		if ( 'yes' === (string) $order->get_meta( '_mbcp_bundle_upgrade', true ) ) {
			$from = absint( $order->get_meta( '_mbcp_upgrade_from', true ) );
			$to = absint( $order->get_meta( '_mbcp_upgrade_to', true ) );
			$plan = $to >= 5 ? 'Agency Pro' : 'Business Launch';
			$licenses = $from && $to ? $from . ' → ' . $to : $to;
			return array( $plan, $licenses );
		}
		foreach ( $order->get_items() as $item ) {
			$bundle = absint( $item->get_meta( '_mbcp_bundle_slots', true ) );
			if ( $bundle ) {
				return array( 'Agency Pro', $bundle );
			}
			if ( 'MyBusiness' === $plan ) {
				$plan = $item->get_name();
			}
		}
		if ( $licenses > 0 && $licenses < 5 ) {
			$plan = 'Business Launch';
		}
		return array( $plan, $licenses ?: '—' );
	}

	public static function customers_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$requested_status = sanitize_key( wp_unslash( $_GET['status'] ?? 'active' ) );
		$status = in_array( $requested_status, array( 'active', 'inactive' ), true ) ? $requested_status : 'active';
		$groups = array( 'active' => array(), 'inactive' => array() );
		foreach ( get_users( array( 'orderby' => 'display_name', 'order' => 'ASC' ) ) as $user ) {
			if ( user_can( $user, 'manage_options' ) || ! MBCP_Auth::is_customer_user( $user ) || MBCP_Demo::is_demo_user( $user->ID ) ) {
				continue;
			}
			$snapshot = MBCP_WooCommerce::license_snapshot( $user->ID );
			$groups[ $snapshot['active'] ? 'active' : 'inactive' ][] = array( 'user' => $user, 'snapshot' => $snapshot );
		}
		?>
		<div class="wrap mbcp-customers-admin">
			<div class="mbcp-customers-head"><div><span>CUSTOMER MANAGEMENT</span><h1>Πελάτες MyBusiness</h1><p>Πακέτα, άδειες και ιστορικό πληρωμένων παραγγελιών σε μία οθόνη.</p></div></div>
			<nav class="nav-tab-wrapper">
				<a class="nav-tab <?php echo 'active' === $status ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=mbcp-customers&status=active' ) ); ?>">Ενεργοί πελάτες <span><?php echo esc_html( count( $groups['active'] ) ); ?></span></a>
				<a class="nav-tab <?php echo 'inactive' === $status ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=mbcp-customers&status=inactive' ) ); ?>">Ανενεργοί πελάτες <span><?php echo esc_html( count( $groups['inactive'] ) ); ?></span></a>
			</nav>
			<div class="mbcp-customer-list">
			<?php if ( empty( $groups[ $status ] ) ) : ?><div class="mbcp-customer-empty">Δεν υπάρχουν πελάτες σε αυτή την κατηγορία.</div><?php endif; ?>
			<?php foreach ( $groups[ $status ] as $record ) :
				$user = $record['user'];
				$snapshot = $record['snapshot'];
				$orders = self::customer_orders( $user->ID );
				$latest = $orders ? reset( $orders ) : false;
				$first = $orders ? end( $orders ) : false;
				?>
				<article class="mbcp-customer-card">
					<header><div class="mbcp-customer-identity"><?php echo get_avatar( $user->ID, 52 ); ?><div><h2><?php echo esc_html( $user->display_name ?: $user->user_login ); ?></h2><a href="mailto:<?php echo esc_attr( $user->user_email ); ?>"><?php echo esc_html( $user->user_email ); ?></a><small>Username: <?php echo esc_html( $user->user_login ); ?> · User #<?php echo esc_html( $user->ID ); ?></small></div></div><span class="mbcp-customer-state is-<?php echo $snapshot['active'] ? 'active' : 'inactive'; ?>"><?php echo $snapshot['active'] ? 'Ενεργός' : 'Ανενεργός'; ?></span></header>
					<div class="mbcp-customer-facts"><div><small>Πλάνο</small><strong><?php echo esc_html( $snapshot['name'] ); ?></strong></div><div><small>Άδειες</small><strong><?php echo esc_html( $snapshot['capacity'] ); ?> συνολικά</strong><span><?php echo esc_html( $snapshot['credits'] ); ?> διαθέσιμες · <?php echo esc_html( $snapshot['activations'] ); ?> χρησιμοποιημένες</span></div><div><small>Αρχική αγορά</small><strong><?php echo $first && $first->get_date_created() ? esc_html( $first->get_date_created()->date_i18n( 'd/m/Y' ) ) : '—'; ?></strong></div><div><small>Τελευταία αγορά</small><strong><?php echo $latest && $latest->get_date_created() ? esc_html( $latest->get_date_created()->date_i18n( 'd/m/Y' ) ) : '—'; ?></strong></div><div><small>Ανανέωση</small><strong><?php echo $snapshot['renewal'] ? esc_html( wp_date( 'd/m/Y', $snapshot['renewal'] ) ) : '—'; ?></strong></div></div>
					<footer><a class="button" href="<?php echo esc_url( get_edit_user_link( $user->ID ) ); ?>">Επεξεργασία πελάτη</a><details><summary>Παραγγελίες (<?php echo esc_html( count( $orders ) ); ?>)</summary><div class="mbcp-customer-orders"><table><thead><tr><th>Παραγγελία</th><th>Ημερομηνία</th><th>Πλάνο</th><th>Άδειες</th><th>Σύνολο</th><th></th></tr></thead><tbody><?php if ( ! $orders ) : ?><tr><td colspan="6">Δεν βρέθηκαν πληρωμένες παραγγελίες.</td></tr><?php endif; ?><?php foreach ( $orders as $order ) : list( $order_plan, $order_licenses ) = self::order_license_details( $order ); ?><tr><td>#<?php echo esc_html( $order->get_order_number() ); ?></td><td><?php echo $order->get_date_created() ? esc_html( $order->get_date_created()->date_i18n( 'd/m/Y H:i' ) ) : '—'; ?></td><td><?php echo esc_html( $order_plan ); ?></td><td><?php echo esc_html( $order_licenses ); ?></td><td><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></td><td><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">Άνοιγμα</a></td></tr><?php endforeach; ?></tbody></table></div></details></footer>
				</article>
			<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	public static function assets( string $hook ): void {
		if ( current_user_can( 'manage_options' ) ) {
			wp_enqueue_style( 'mbcp-admin', MBCP_URL . 'assets/admin.css', array(), MBCP_Plugin::asset_version( 'assets/admin.css' ) );
			wp_enqueue_script( 'mbcp-tickets', MBCP_URL . 'assets/tickets.js', array(), MBCP_Plugin::asset_version( 'assets/tickets.js' ), true );
			wp_localize_script( 'mbcp-tickets', 'mbcpTickets', MBCP_Tickets::script_config( 'admin', 'admin_wp' ) );
		}
		if ( false !== strpos( $hook, 'mbcp-' ) ) {
			wp_enqueue_style( 'mbcp-admin-templates', MBCP_URL . 'assets/admin-templates.css', array( 'mbcp-admin' ), MBCP_Plugin::asset_version( 'assets/admin-templates.css' ) );
		}
		if ( false !== strpos( $hook, 'mbcp-settings' ) ) {
			wp_enqueue_media();
			wp_enqueue_script( 'mbcp-admin-settings', MBCP_URL . 'assets/admin-settings.js', array(), MBCP_Plugin::asset_version( 'assets/admin-settings.js' ), true );
		}
	}

	public static function overview_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
			$dashboard_id = MBCP_Plugin::ensure_dashboard_page();
			$login_id     = MBCP_Plugin::ensure_login_page();
			$support_id   = MBCP_Plugin::ensure_support_admin_page();
		$companies    = wp_count_posts( 'mbcp_company' );
		$filings      = wp_count_posts( 'mbcp_filing' );
		$templates    = MBCP_Dashboard::templates();
		?>
		<div class="wrap mbcp-admin-home">
				<div class="mbcp-admin-hero"><div><span>MYBUSINESS COMPANY HUB · v<?php echo esc_html( MBCP_VERSION ); ?></span><h1>Όλα έτοιμα για τις<br>εταιρικές σας σελίδες.</h1><p>Διαχειριστείτε τις εταιρείες, τα YOOtheme πρότυπα και το περιβάλλον που βλέπουν οι πελάτες σας.</p><div class="mbcp-admin-actions"><?php if ( $login_id ) : ?><a class="button button-primary" href="<?php echo esc_url( get_permalink( $login_id ) ); ?>" target="_blank" rel="noopener">Άνοιγμα Customer Login ↗</a><?php endif; ?><?php if ( $dashboard_id ) : ?><a class="button" href="<?php echo esc_url( get_permalink( $dashboard_id ) ); ?>" target="_blank" rel="noopener">Άνοιγμα Panel Διαχείρισης ↗</a><?php endif; ?><?php if ( $support_id ) : ?><a class="button" href="<?php echo esc_url( get_permalink( $support_id ) ); ?>" target="_blank" rel="noopener">Support Control ↗</a><?php endif; ?></div></div><div class="mbcp-admin-mark">M</div></div>
			<div class="mbcp-admin-stats"><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=mbcp_company' ) ); ?>"><span>Εταιρείες</span><strong><?php echo esc_html( (int) $companies->publish + (int) $companies->draft ); ?></strong><small>Προβολή και ανάθεση →</small></a><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=mbcp_filing' ) ); ?>"><span>Αναρτήσεις ΓΕΜΗ</span><strong><?php echo esc_html( (int) $filings->publish ); ?></strong><small>Διαχείριση εγγράφων →</small></a><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>"><span>YOOtheme templates</span><strong><?php echo esc_html( count( $templates ) ); ?></strong><small>Διαχείριση προτύπων →</small></a></div>
			<div class="mbcp-admin-grid"><section><h2>Γρήγορη εκκίνηση</h2><ol><li class="is-done"><i>✓</i><div><strong>Το plugin είναι ενεργό</strong><small>Έκδοση <?php echo esc_html( MBCP_VERSION ); ?></small></div></li><li class="<?php echo $login_id ? 'is-done' : ''; ?>"><i><?php echo $login_id ? '✓' : '2'; ?></i><div><strong>Customer Login</strong><small><?php echo $login_id ? 'Η ξεχωριστή σελίδα σύνδεσης είναι ενεργή.' : 'Απαιτείται σελίδα login.'; ?></small></div></li><li class="<?php echo $dashboard_id ? 'is-done' : ''; ?>"><i><?php echo $dashboard_id ? '✓' : '3'; ?></i><div><strong>Standalone Panel Διαχείρισης</strong><small><?php echo $dashboard_id ? 'Οι πελάτες μεταφέρονται απευθείας στο Panel Διαχείρισης.' : 'Απαιτείται σελίδα Panel Διαχείρισης.'; ?></small></div></li><li class="<?php echo $templates ? 'is-done' : ''; ?>"><i><?php echo $templates ? '✓' : '4'; ?></i><div><strong>YOOtheme πρότυπα</strong><small><?php echo $templates ? count( $templates ) . ' διαθέσιμα πρότυπα.' : 'Ενεργοποιήστε τουλάχιστον ένα πρότυπο.'; ?></small></div></li></ol></section><section><h2>Ρυθμίσεις συστήματος</h2><p>Ορίστε το βασικό domain, τις σελίδες login/Panel Διαχείρισης, τα δεσμευμένα subdomains και το όριο PDF.</p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=mbcp-settings' ) ); ?>">Άνοιγμα ρυθμίσεων</a><hr><h3>Frontend shortcodes</h3><code>[mybusiness_login]</code> <code>[mybusiness_dashboard]</code></section></div>
		</div>
		<?php
	}

	public static function templates_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$dashboard_id = absint( MBCP_Plugin::setting( 'dashboard_page_id', 0 ) );
		$login_id     = absint( MBCP_Plugin::setting( 'login_page_id', 0 ) );
		$support_id   = absint( MBCP_Plugin::setting( 'support_admin_page_id', 0 ) );
		$pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => -1, 'post__not_in' => array_filter( array( $dashboard_id, $login_id, $support_id ) ), 'orderby' => 'title', 'order' => 'ASC' ) );
		?>
		<div class="wrap mbcp-template-admin"><div class="mbcp-template-admin-head"><div><span>YOOTHEME TEMPLATE LIBRARY</span><h1>Πρότυπα εταιρικών σελίδων</h1><p>Ενεργοποιήστε τις YOOtheme one-page σελίδες που θα μπορεί να επιλέγει ο πελάτης. Στην επεξεργασία κάθε Page ορίστε κλάδο, featured image και προαιρετικό MP4 preview από το metabox «MyBusiness πρότυπο».</p></div><a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=page' ) ); ?>">＋ Νέο YOOtheme template</a></div>
		<?php if ( isset( $_GET['updated'] ) ) : ?><div class="notice notice-success is-dismissible"><p>Το πρότυπο ενημερώθηκε.</p></div><?php endif; ?>
		<div class="mbcp-template-admin-grid">
		<?php foreach ( $pages as $page ) : if ( '1' === get_post_meta( $page->ID, '_mbcp_is_header', true ) ) { continue; } $active = '1' === get_post_meta( $page->ID, '_mbcp_is_template', true ); $preview = get_the_post_thumbnail_url( $page, 'medium_large' ); $assigned_header = absint( get_post_meta( $page->ID, '_mbcp_header_page_id', true ) ); ?>
			<article class="<?php echo $active ? 'is-active' : ''; ?>"><div class="mbcp-template-preview"><?php if ( $preview ) : ?><img src="<?php echo esc_url( $preview ); ?>" alt=""><?php else : ?><span>Y</span><?php endif; ?><em><?php echo $active ? 'Ενεργό' : 'Ανενεργό'; ?></em></div><div class="mbcp-template-info"><h2><?php echo esc_html( get_the_title( $page ) ); ?></h2><p><?php echo esc_html( get_permalink( $page ) ); ?></p><div><a href="<?php echo esc_url( get_edit_post_link( $page->ID ) ); ?>">Επεξεργασία</a><a href="<?php echo esc_url( $active ? MBCP_Subdomains::preview_url( (int) $page->ID ) : get_permalink( $page ) ); ?>" target="_blank" rel="noopener">Προεπισκόπηση ↗</a></div><?php if ( $active ) : ?><form class="mbcp-header-assignment" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post"><?php wp_nonce_field( 'mbcp_assign_header_' . $page->ID ); ?><input type="hidden" name="action" value="mbcp_assign_header"><input type="hidden" name="page_id" value="<?php echo esc_attr( $page->ID ); ?>"><label>Header layout<select name="header_page_id"><option value="0">Αυτόματο fallback header</option><?php foreach ( self::header_pages() as $header_page ) : ?><option value="<?php echo esc_attr( $header_page->ID ); ?>" <?php selected( $assigned_header, $header_page->ID ); ?>><?php echo esc_html( get_the_title( $header_page ) ); ?></option><?php endforeach; ?></select></label><label>Footer layout<?php echo self::footer_select( 'footer_page_id', 'mbcp-footer-' . $page->ID, (string) get_post_meta( $page->ID, '_mbcp_footer_page_id', true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label><button class="button" type="submit">Αποθήκευση header & footer</button></form><?php endif; ?><form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post"><?php wp_nonce_field( 'mbcp_toggle_template_' . $page->ID ); ?><input type="hidden" name="action" value="mbcp_toggle_template"><input type="hidden" name="page_id" value="<?php echo esc_attr( $page->ID ); ?>"><input type="hidden" name="enabled" value="<?php echo $active ? '0' : '1'; ?>"><button class="button <?php echo $active ? '' : 'button-primary'; ?>" type="submit"><?php echo $active ? 'Απενεργοποίηση' : 'Χρήση ως template'; ?></button></form></div></article>
		<?php endforeach; ?>
		</div><div class="mbcp-template-shortcodes"><h2>Δυναμικά στοιχεία template</h2><p>Προσθέστε τα σε Shortcode/Text elements του YOOtheme Builder:</p><code>[mb_company_logo]</code><code>[mb_company_field field="legal_name"]</code><code>[mb_company_field field="business_object_short"]</code><code>[mb_company_primary_kad layout="detailed-list"]</code><code>[mb_company_kads type="secondary" layout="list"]</code><code>[mb_company_secondary_kads layout="detailed-list"]</code><code>[mb_company_secondary_kads layout="table"]</code><code>[mb_company_field field="full_description"]</code><code>[mb_company_socials]</code><code>[mb_company_document type="statute"]</code><code>[mb_company_filings]</code><code>[mb_company_menu]</code></div></div>
		<?php
	}

	/** Σελίδες που μπορούν να χρησιμοποιηθούν ως footer ενός template (όχι templates, headers ή σελίδες του Panel). */
	public static function footer_pages(): array {
		$excluded = array_filter( array( absint( MBCP_Plugin::setting( 'dashboard_page_id', 0 ) ), absint( MBCP_Plugin::setting( 'login_page_id', 0 ) ), absint( MBCP_Plugin::setting( 'support_admin_page_id', 0 ) ) ) );
		$pages    = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => -1, 'post__not_in' => $excluded, 'orderby' => 'title', 'order' => 'ASC' ) );
		return array_values( array_filter( $pages, static fn( WP_Post $page ): bool => '1' !== get_post_meta( $page->ID, '_mbcp_is_template', true ) && '1' !== get_post_meta( $page->ID, '_mbcp_is_header', true ) ) );
	}

	/** Τιμή footer template: 'none', ID δημοσιευμένης σελίδας, ή '' για το κοινό footer των Ρυθμίσεων. */
	public static function sanitize_template_footer( $raw ): string {
		$raw = sanitize_key( (string) $raw );
		if ( 'none' === $raw ) {
			return 'none';
		}
		$page_id = absint( $raw );
		return $page_id && 'page' === get_post_type( $page_id ) && 'publish' === get_post_status( $page_id ) ? (string) $page_id : '';
	}

	private static function footer_select( string $name, string $id, string $current ): string {
		$html = '<select class="widefat" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"><option value="">Κοινό εταιρικό footer (Ρυθμίσεις)</option><option value="none" ' . selected( $current, 'none', false ) . '>Χωρίς footer</option>';
		foreach ( self::footer_pages() as $footer_page ) {
			$html .= '<option value="' . esc_attr( $footer_page->ID ) . '" ' . selected( $current, (string) $footer_page->ID, false ) . '>' . esc_html( get_the_title( $footer_page ) ) . '</option>';
		}
		return $html . '</select>';
	}

	public static function header_pages(): array {
		return get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => -1, 'meta_key' => '_mbcp_is_header', 'meta_value' => '1', 'orderby' => 'title', 'order' => 'ASC' ) );
	}

	public static function headers_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$dashboard_id = absint( MBCP_Plugin::setting( 'dashboard_page_id', 0 ) );
		$login_id = absint( MBCP_Plugin::setting( 'login_page_id', 0 ) );
		$support_id = absint( MBCP_Plugin::setting( 'support_admin_page_id', 0 ) );
		$pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => -1, 'post__not_in' => array_filter( array( $dashboard_id, $login_id, $support_id ) ), 'orderby' => 'title', 'order' => 'ASC' ) );
		?>
		<div class="wrap mbcp-template-admin"><div class="mbcp-template-admin-head"><div><span>CLIENT HEADER LIBRARY</span><h1>Header layouts</h1><p>Επιλέξτε τις YOOtheme Pages που περιέχουν μόνο το layout του client header. Το plugin τις αποδίδει μέσα σε πραγματικό sticky header στα εταιρικά subdomains.</p></div><a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=page' ) ); ?>">＋ Νέο Header Page</a></div>
		<?php if ( isset( $_GET['updated'] ) ) : ?><div class="notice notice-success is-dismissible"><p>Το header layout ενημερώθηκε.</p></div><?php endif; ?>
		<div class="mbcp-header-guide"><strong>Το Header Page πρέπει να περιέχει μόνο μία YOOtheme Section.</strong><span>Χρησιμοποιήστε <code>[mb_company_logo]</code> για το λογότυπο και <code>[mb_company_menu]</code> για το responsive menu. Δεν χρειάζεται sticky ρύθμιση στο Builder· την εφαρμόζει το plugin.</span></div>
		<div class="mbcp-template-admin-grid"><?php foreach ( $pages as $page ) : $active = '1' === get_post_meta( $page->ID, '_mbcp_is_header', true ); $preview = get_the_post_thumbnail_url( $page, 'medium_large' ); ?><article class="<?php echo $active ? 'is-active' : ''; ?>"><div class="mbcp-template-preview"><?php if ( $preview ) : ?><img src="<?php echo esc_url( $preview ); ?>" alt=""><?php else : ?><span>H</span><?php endif; ?><em><?php echo $active ? 'Header' : 'Σελίδα'; ?></em></div><div class="mbcp-template-info"><h2><?php echo esc_html( get_the_title( $page ) ); ?></h2><p><?php echo $active ? 'Διαθέσιμο για σύνδεση με templates' : 'Δεν χρησιμοποιείται ως header'; ?></p><div><a href="<?php echo esc_url( get_edit_post_link( $page->ID ) ); ?>">Επεξεργασία</a><a href="<?php echo esc_url( get_permalink( $page ) ); ?>" target="_blank" rel="noopener">Προεπισκόπηση ↗</a></div><form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post"><?php wp_nonce_field( 'mbcp_toggle_header_' . $page->ID ); ?><input type="hidden" name="action" value="mbcp_toggle_header"><input type="hidden" name="page_id" value="<?php echo esc_attr( $page->ID ); ?>"><input type="hidden" name="enabled" value="<?php echo $active ? '0' : '1'; ?>"><button class="button <?php echo $active ? '' : 'button-primary'; ?>" type="submit"><?php echo $active ? 'Αφαίρεση από Headers' : 'Χρήση ως Header'; ?></button></form></div></article><?php endforeach; ?></div></div>
		<?php
	}

	public static function toggle_template(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.' );
		}
		$page_id = absint( $_POST['page_id'] ?? 0 );
		check_admin_referer( 'mbcp_toggle_template_' . $page_id );
		if ( $page_id && 'page' === get_post_type( $page_id ) ) {
			$enabled = empty( $_POST['enabled'] ) ? '0' : '1';
			update_post_meta( $page_id, '_mbcp_is_template', $enabled );
			if ( '1' === $enabled ) {
				update_post_meta( $page_id, '_mbcp_is_header', '0' );
			}
		}
		wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'admin.php?page=mbcp-templates' ) ) );
		exit;
	}

	public static function toggle_header(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.' );
		}
		$page_id = absint( $_POST['page_id'] ?? 0 );
		check_admin_referer( 'mbcp_toggle_header_' . $page_id );
		if ( $page_id && 'page' === get_post_type( $page_id ) ) {
			$enabled = empty( $_POST['enabled'] ) ? '0' : '1';
			update_post_meta( $page_id, '_mbcp_is_header', $enabled );
			if ( '1' === $enabled ) {
				update_post_meta( $page_id, '_mbcp_is_template', '0' );
			}
		}
		wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'admin.php?page=mbcp-headers' ) ) );
		exit;
	}

	public static function assign_header(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.' );
		}
		$page_id = absint( $_POST['page_id'] ?? 0 );
		check_admin_referer( 'mbcp_assign_header_' . $page_id );
		$header_id = absint( $_POST['header_page_id'] ?? 0 );
		if ( 'page' === get_post_type( $page_id ) && '1' === get_post_meta( $page_id, '_mbcp_is_template', true ) ) {
			if ( ! $header_id || ( 'page' === get_post_type( $header_id ) && '1' === get_post_meta( $header_id, '_mbcp_is_header', true ) ) ) {
				update_post_meta( $page_id, '_mbcp_header_page_id', $header_id );
			}
			if ( isset( $_POST['footer_page_id'] ) ) {
				update_post_meta( $page_id, '_mbcp_footer_page_id', self::sanitize_template_footer( wp_unslash( $_POST['footer_page_id'] ) ) );
			}
		}
		wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'admin.php?page=mbcp-templates' ) ) );
		exit;
	}

	public static function settings(): void {
		register_setting( 'mbcp_settings_group', 'mbcp_settings', array( 'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ) ) );
	}

	public static function sanitize_settings( array $input ): array {
		$domain = strtolower( trim( sanitize_text_field( $input['base_domain'] ?? 'mybusiness.gr' ) ) );
		$domain = preg_replace( '#^https?://#', '', $domain );
		$domain = trim( explode( '/', $domain )[0], '. ' );
		return array_merge( MBCP_Support_Hours::sanitize( $input ), array(
			'base_domain'      => $domain,
			'turnstile_enabled' => empty( $input['turnstile_enabled'] ) ? '0' : '1',
			'turnstile_site_key' => sanitize_text_field( $input['turnstile_site_key'] ?? '' ),
			'turnstile_secret_key' => sanitize_text_field( $input['turnstile_secret_key'] ?? '' ),
			'company_footer_page_id' => self::sanitize_footer_page( absint( $input['company_footer_page_id'] ?? 0 ) ),
			'dashboard_page_id'=> absint( $input['dashboard_page_id'] ?? 0 ),
			'login_page_id'    => absint( $input['login_page_id'] ?? 0 ),
			'support_admin_page_id' => absint( $input['support_admin_page_id'] ?? MBCP_Plugin::setting( 'support_admin_page_id', 0 ) ),
			'support_display_name' => sanitize_text_field( $input['support_display_name'] ?? '' ),
			'support_avatar_id'    => absint( $input['support_avatar_id'] ?? 0 ),
			'support_canned_replies' => sanitize_textarea_field( $input['support_canned_replies'] ?? '' ),
			'reserved'         => sanitize_text_field( $input['reserved'] ?? '' ),
			'max_upload_mb'    => min( 25, max( 1, absint( $input['max_upload_mb'] ?? 10 ) ) ),
			'refund_window_days' => min( 365, absint( $input['refund_window_days'] ?? 14 ) ),
			'demo_enabled'        => empty( $input['demo_enabled'] ) ? '0' : '1',
			'demo_username'       => sanitize_user( MBCP_Plugin::setting( 'demo_username', 'demo' ), true ) ?: 'demo',
			'demo_password'       => sanitize_text_field( MBCP_Plugin::setting( 'demo_password', 'demo' ) ) ?: 'demo',
			'demo_duration'       => min( 60, max( 5, absint( $input['demo_duration'] ?? 10 ) ) ),
			'demo_max_concurrent' => min( 100, max( 1, absint( $input['demo_max_concurrent'] ?? 20 ) ) ),
			'demo_rate_limit'     => min( 20, max( 1, absint( $input['demo_rate_limit'] ?? 5 ) ) ),
			'support_notify_admin_wp_visual'         => empty( $input['support_notify_admin_wp_visual'] ) ? '0' : '1',
			'support_notify_admin_wp_sound'          => empty( $input['support_notify_admin_wp_sound'] ) ? '0' : '1',
			'support_notify_admin_standalone_visual' => empty( $input['support_notify_admin_standalone_visual'] ) ? '0' : '1',
			'support_notify_admin_standalone_sound'  => empty( $input['support_notify_admin_standalone_sound'] ) ? '0' : '1',
			'support_notify_customer_panel_visual'   => empty( $input['support_notify_customer_panel_visual'] ) ? '0' : '1',
			'support_notify_customer_panel_sound'    => empty( $input['support_notify_customer_panel_sound'] ) ? '0' : '1',
		) );
	}

	public static function protect_footer( array $caps, string $cap, int $user_id, array $args ): array {
		$footer_id = absint( MBCP_Plugin::setting( 'company_footer_page_id', 0 ) );
		if ( $footer_id && in_array( $cap, array( 'edit_post', 'delete_post' ), true ) && $footer_id === absint( $args[0] ?? 0 ) ) {
			$caps[] = 'manage_options';
		}
		return $caps;
	}

	private static function sanitize_footer_page( int $id ): int {
		return $id && 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	public static function settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = (array) get_option( 'mbcp_settings', array() );
		?>
		<div class="wrap">
			<h1>MyBusiness Company Pages</h1>
			<p>Συνδέει πακέτα WooCommerce με one-page εταιρικές σελίδες YOOtheme σε wildcard subdomains.</p>
			<form method="post" action="options.php">
				<?php settings_fields( 'mbcp_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr><th>Cloudflare Turnstile</th><td><label><input type="checkbox" name="mbcp_settings[turnstile_enabled]" value="1" <?php checked( $settings['turnstile_enabled'] ?? '0', '1' ); ?>> Ενεργοποίηση σε login, OTP, ανάκτηση και demo</label><p><label>Site key<br><input class="regular-text" name="mbcp_settings[turnstile_site_key]" value="<?php echo esc_attr( $settings['turnstile_site_key'] ?? '' ); ?>" autocomplete="off"></label></p><p><label>Secret key<br><input type="password" class="regular-text" name="mbcp_settings[turnstile_secret_key]" value="<?php echo esc_attr( $settings['turnstile_secret_key'] ?? '' ); ?>" autocomplete="new-password"></label></p><p class="description">Ορίστε το hostname της σελίδας login στο Cloudflare και συμπληρώστε και τα δύο keys πριν την ενεργοποίηση. Αν ο έλεγχος αποτύχει, η είσοδος απορρίπτεται. Το honeypot είναι πάντα ενεργό.</p></td></tr>
					<tr><th>Κοινό εταιρικό footer</th><td><?php wp_dropdown_pages( array( 'name' => 'mbcp_settings[company_footer_page_id]', 'selected' => absint( $settings['company_footer_page_id'] ?? 0 ), 'show_option_none' => '— Χωρίς κοινό footer —', 'post_status' => 'publish' ) ); ?><p class="description">Δημοσιευμένη Page με YOOtheme footer layout. Εμφανίζεται σε όλα τα εταιρικά subdomains και τα previews. Επιλογή και επεξεργασία αποκλειστικά από administrator.</p></td></tr>
					<tr><th><label for="mbcp-domain">Κεντρικό domain</label></th><td><input class="regular-text" id="mbcp-domain" name="mbcp_settings[base_domain]" value="<?php echo esc_attr( $settings['base_domain'] ?? 'mybusiness.gr' ); ?>"><p class="description">Χωρίς https://, π.χ. mybusiness.gr</p></td></tr>
					<tr><th><label for="mbcp-dashboard">Σελίδα dashboard</label></th><td><?php wp_dropdown_pages( array( 'name' => 'mbcp_settings[dashboard_page_id]', 'id' => 'mbcp-dashboard', 'selected' => absint( $settings['dashboard_page_id'] ?? 0 ), 'show_option_none' => '— Επιλογή —' ) ); ?><p class="description">Η σελίδα πρέπει να περιέχει το shortcode <code>[mybusiness_dashboard]</code>.</p></td></tr>
					<tr><th><label for="mbcp-login">Σελίδα σύνδεσης πελατών</label></th><td><?php wp_dropdown_pages( array( 'name' => 'mbcp_settings[login_page_id]', 'id' => 'mbcp-login', 'selected' => absint( $settings['login_page_id'] ?? 0 ), 'show_option_none' => '— Επιλογή —' ) ); ?><p class="description">Standalone login με shortcode <code>[mybusiness_login]</code>. Μετά το OTP ο πελάτης μεταφέρεται απευθείας στο Panel Διαχείρισης.</p></td></tr>
					<tr><th><label for="mbcp-support-admin">Standalone υποστήριξη administrator</label></th><td><?php wp_dropdown_pages( array( 'name' => 'mbcp_settings[support_admin_page_id]', 'id' => 'mbcp-support-admin', 'selected' => absint( $settings['support_admin_page_id'] ?? 0 ), 'show_option_none' => '— Επιλογή —' ) ); ?><p class="description">Η προστατευμένη σελίδα πρέπει να περιέχει το shortcode <code>[mybusiness_support_admin]</code>.</p></td></tr>
					<tr><th>Ταυτότητα MyBusiness Support</th><td><div class="mbcp-support-identity-setting"><img data-mbcp-support-avatar-preview src="<?php echo esc_url( MBCP_Tickets::support_avatar_url( wp_get_current_user(), 96 ) ); ?>" alt=""><div><label for="mbcp-support-name"><strong>Εμφανιζόμενο όνομα</strong></label><input class="regular-text" id="mbcp-support-name" name="mbcp_settings[support_display_name]" value="<?php echo esc_attr( $settings['support_display_name'] ?? '' ); ?>" placeholder="MyBusiness Support"><input type="hidden" name="mbcp_settings[support_avatar_id]" value="<?php echo esc_attr( absint( $settings['support_avatar_id'] ?? 0 ) ); ?>" data-mbcp-support-avatar-id><p><button type="button" class="button" data-mbcp-support-avatar-select>Επιλογή φωτογραφίας</button> <button type="button" class="button" data-mbcp-support-avatar-remove>Αφαίρεση</button></p><p class="description">Το όνομα και η εικόνα εμφανίζονται σε όλες τις απαντήσεις της ομάδας υποστήριξης, ανεξάρτητα από τον administrator που απαντά.</p></div></div></td></tr>
					<?php echo MBCP_Support_Hours::settings_row(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<tr><th><label for="mbcp-canned-replies">Έτοιμες απαντήσεις υποστήριξης</label></th><td><textarea class="large-text code" rows="10" id="mbcp-canned-replies" name="mbcp_settings[support_canned_replies]"><?php echo esc_textarea( $settings['support_canned_replies'] ?? '' ); ?></textarea><p class="description">Κάθε απάντηση: η πρώτη γραμμή είναι ο τίτλος και οι επόμενες το κείμενο. Χωρίστε τις απαντήσεις με μια γραμμή που περιέχει μόνο <code>---</code>. Μεταβλητές: <code>{name}</code> όνομα πελάτη, <code>{ticket}</code> αριθμός ticket, <code>{support}</code> όνομα υποστήριξης.</p><details><summary>Παράδειγμα</summary><pre><?php echo esc_html( "Καλωσόρισμα\nΓεια σας {name},\n\nευχαριστούμε που επικοινωνήσατε με το MyBusiness Support. Εξετάζουμε το αίτημά σας και θα επανέλθουμε σύντομα.\n---\nΕπίλυση\nΓεια σας {name},\n\nτο θέμα επιλύθηκε. Αν χρειαστείτε κάτι ακόμη, απαντήστε σε αυτό το μήνυμα.\n\n{support}" ); ?></pre></details></td></tr>
					<tr><th><label for="mbcp-reserved">Δεσμευμένα subdomains</label></th><td><input class="large-text" id="mbcp-reserved" name="mbcp_settings[reserved]" value="<?php echo esc_attr( $settings['reserved'] ?? '' ); ?>"><p class="description">Χωρισμένα με κόμμα.</p></td></tr>
					<tr><th><label for="mbcp-upload">Μέγιστο PDF (MB)</label></th><td><input type="number" min="1" max="25" id="mbcp-upload" name="mbcp_settings[max_upload_mb]" value="<?php echo esc_attr( $settings['max_upload_mb'] ?? 10 ); ?>"></td></tr>
					<tr><th><label for="mbcp-refund-window">Αίτημα επιστροφής χρημάτων (ημέρες)</label></th><td><input type="number" min="0" max="365" id="mbcp-refund-window" name="mbcp_settings[refund_window_days]" value="<?php echo esc_attr( $settings['refund_window_days'] ?? 14 ); ?>"><p class="description">Για πόσες ημέρες από την πληρωμή ο πελάτης μπορεί να υποβάλει αίτημα επιστροφής από το Panel. Με 0 το αίτημα απενεργοποιείται.</p></td></tr>
					<tr><th>Προσωρινό demo</th><td><fieldset class="mbcp-demo-settings"><label><input type="checkbox" name="mbcp_settings[demo_enabled]" value="1" <?php checked( '1', (string) ( $settings['demo_enabled'] ?? '0' ) ); ?>> Ενεργοποίηση απομονωμένων demo συνεδριών</label><div class="mbcp-demo-setting-grid"><label>Διάρκεια σε λεπτά<input type="number" min="5" max="60" name="mbcp_settings[demo_duration]" value="<?php echo esc_attr( $settings['demo_duration'] ?? 10 ); ?>"></label><label>Μέγιστες ταυτόχρονες συνεδρίες<input type="number" min="1" max="100" name="mbcp_settings[demo_max_concurrent]" value="<?php echo esc_attr( $settings['demo_max_concurrent'] ?? 20 ); ?>"></label><label>Συνεδρίες ανά IP / ώρα<input type="number" min="1" max="20" name="mbcp_settings[demo_rate_limit]" value="<?php echo esc_attr( $settings['demo_rate_limit'] ?? 5 ); ?>"></label></div><p class="description">Κάθε είσοδος δημιουργεί διαφορετικό προσωρινό χρήστη και μία demo άδεια. Το site και ο χρήστης διαγράφονται αυτόματα. Για συνεπή εκκαθάριση χωρίς επισκέψεις στη σελίδα, ρυθμίστε πραγματικό server cron να καλεί το <code>wp-cron.php</code> ανά λεπτό.</p></fieldset></td></tr>
					<tr><th>Ειδοποιήσεις υποστήριξης</th><td><fieldset><legend class="screen-reader-text">Σημεία και τρόπος ειδοποίησης</legend>
						<table class="mbcp-notification-settings"><thead><tr><th>Περιβάλλον</th><th>Οπτική ειδοποίηση</th><th>Ήχος</th></tr></thead><tbody>
						<tr><td>WordPress control panel / MyBusiness</td><td><label><input type="checkbox" name="mbcp_settings[support_notify_admin_wp_visual]" value="1" <?php checked( MBCP_Tickets::notification_setting( 'support_notify_admin_wp_visual' ) ); ?>> Toast και μετρητής</label></td><td><label><input type="checkbox" name="mbcp_settings[support_notify_admin_wp_sound]" value="1" <?php checked( MBCP_Tickets::notification_setting( 'support_notify_admin_wp_sound' ) ); ?>> Ενεργός</label></td></tr>
						<tr><td>Standalone administrator</td><td><label><input type="checkbox" name="mbcp_settings[support_notify_admin_standalone_visual]" value="1" <?php checked( MBCP_Tickets::notification_setting( 'support_notify_admin_standalone_visual' ) ); ?>> Toast και μετρητής</label></td><td><label><input type="checkbox" name="mbcp_settings[support_notify_admin_standalone_sound]" value="1" <?php checked( MBCP_Tickets::notification_setting( 'support_notify_admin_standalone_sound' ) ); ?>> Ενεργός</label></td></tr>
						<tr><td>Panel πελάτη</td><td><label><input type="checkbox" name="mbcp_settings[support_notify_customer_panel_visual]" value="1" <?php checked( MBCP_Tickets::notification_setting( 'support_notify_customer_panel_visual' ) ); ?>> Toast και μετρητής</label></td><td><label><input type="checkbox" name="mbcp_settings[support_notify_customer_panel_sound]" value="1" <?php checked( MBCP_Tickets::notification_setting( 'support_notify_customer_panel_sound' ) ); ?>> Ενεργός</label></td></tr>
						</tbody></table><p class="description">Αν αποεπιλεγούν και οι δύο τρόποι σε μία γραμμή, οι ειδοποιήσεις απενεργοποιούνται σε αυτό το περιβάλλον. Ο ήχος ενεργοποιείται μετά την πρώτη αλληλεπίδραση με τη σελίδα.</p>
					</fieldset></td></tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<hr>
			<h2>YOOtheme one-page πρότυπα</h2>
			<ol><li>Δημιουργήστε μια κανονική Σελίδα με το YOOtheme Builder.</li><li>Στο πλαίσιο «MyBusiness πρότυπο» της σελίδας ενεργοποιήστε τη διάθεσή της στους πελάτες.</li><li>Τοποθετήστε τα παρακάτω shortcodes μέσα σε Text/HTML στοιχεία του Builder.</li></ol>
			<table class="widefat striped" style="max-width:900px"><thead><tr><th>Shortcode</th><th>Περιεχόμενο</th></tr></thead><tbody>
			<?php foreach ( MBCP_Content::allowed_fields() as $key => $label ) : ?><tr><td><code>[mb_company_field field="<?php echo esc_attr( $key ); ?>"]</code></td><td><?php echo esc_html( $label ); ?></td></tr><?php endforeach; ?>
			<tr><td><code>[mb_company_document type="statute"]</code></td><td>Σύνδεσμος καταστατικού</td></tr>
			<tr><td><code>[mb_company_logo]</code></td><td>Λογότυπο εταιρείας</td></tr>
			<tr><td><code>[mb_company_socials]</code></td><td>UIkit icons για τα συμπληρωμένα social media links</td></tr>
			<tr><td><code>[mbcp_agency_pro_picker]</code></td><td>Επιλογέας αδειών Agency Pro για custom WooCommerce/YOOtheme product layout</td></tr>
			<tr><td><code>[mb_company_primary_kad layout="detailed-list"]</code></td><td>Ενιαίος κύριος ΚΑΔ: κωδικός και περιγραφή</td></tr>
			<tr><td><code>[mb_company_kads type="secondary" layout="list"]</code></td><td>Όλοι οι δευτερεύοντες ΚΑΔ σε επαναλαμβανόμενη λίστα</td></tr>
			<tr><td><code>[mb_company_secondary_kads layout="detailed-list"]</code></td><td>Όλοι οι δευτερεύοντες ΚΑΔ σε αναλυτικές επαναλαμβανόμενες εγγραφές</td></tr>
			<tr><td><code>[mb_company_secondary_kads layout="table"]</code></td><td>Όλοι οι δευτερεύοντες ΚΑΔ σε πίνακα</td></tr>
			<tr><td><code>[mb_company_secondary_kads layout="cards" columns="2"]</code></td><td>Όλοι οι δευτερεύοντες ΚΑΔ σε κάρτες</td></tr>
			<tr><td><code>[mb_company_members layout="cards" columns="3"]</code></td><td>Μέλη εταιρείας ως δυναμικά panels</td></tr>
			<tr><td><code>[mb_company_members_list]</code></td><td>Μέλη εταιρείας με το markup του YOOtheme Description List (σε Text element)</td></tr>
			<tr><td><code>[mb_company_filings type="announcements"]</code></td><td>Πρακτικά ΔΣ, Ισολογισμοί και Ανακοινώσεις μαζί</td></tr>
			<tr><td><code>[mb_company_filings type="minutes" layout="buttons"]</code></td><td>Πρακτικά ΔΣ ως δυναμικά κουμπιά</td></tr>
			<tr><td><code>[mb_company_filings type="minutes" layout="panels" columns="3"]</code></td><td>Πρακτικά ΔΣ ως δυναμικά panels</td></tr>
			<tr><td><code>[mb_company_filings type="minutes" layout="accordion"]</code></td><td>Πρακτικά ΔΣ σε accordion</td></tr>
			<tr><td><code>[mb_company_filings type="balance_sheet" layout="buttons"]</code></td><td>Ισολογισμοί ως δυναμικά κουμπιά</td></tr>
			<tr><td><code>[mb_company_filings type="balance_sheet" layout="panels" columns="3"]</code></td><td>Ισολογισμοί ως δυναμικά panels</td></tr>
			<tr><td><code>[mb_company_filings type="balance_sheet" layout="accordion"]</code></td><td>Ισολογισμοί σε accordion</td></tr>
			<tr><td><code>[mb_company_menu]</code></td><td>Επιλεγμένο menu με smooth scroll</td></tr>
			</tbody></table>
			<p>Στα YOOtheme sections ορίστε τα CSS IDs: <code>mb-home</code>, <code>mb-profile</code>, <code>mb-company-details</code>, <code>mb-announcements</code>, <code>mb-contact</code>. Στην ενότητα <code>mb-announcements</code> χρησιμοποιήστε <code>[mb_company_filings type="announcements"]</code> για κοινή εμφάνιση Πρακτικών ΔΣ, Ισολογισμών και Ανακοινώσεων.</p>
			<h2>Απαίτηση server</h2><p>Χρειάζεται wildcard DNS εγγραφή <code>*.<?php echo esc_html( MBCP_Plugin::base_domain() ); ?></code> προς τον web server και wildcard SSL certificate. Ο virtual host πρέπει να οδηγεί όλα τα subdomains στην ίδια εγκατάσταση WordPress.</p>
		</div>
		<?php
	}

	public static function demo_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		MBCP_Demo::cleanup_expired();
		$sessions = MBCP_Demo::active_sessions();
		?>
		<div class="wrap mbcp-demo-admin"><h1>Demo περιβάλλον</h1><p>Κάθε επισκέπτης χρησιμοποιεί απομονωμένο προσωρινό λογαριασμό. Οι demo εταιρείες δεν καταναλώνουν άδειες και δεν δημιουργούν WooCommerce παραγγελίες.</p>
			<div class="notice <?php echo MBCP_Demo::enabled() ? 'notice-success' : 'notice-warning'; ?> inline"><p><strong><?php echo MBCP_Demo::enabled() ? 'Το demo είναι ενεργό.' : 'Το demo είναι απενεργοποιημένο.'; ?></strong> Ρυθμίσεις: <a href="<?php echo esc_url( admin_url( 'admin.php?page=mbcp-settings' ) ); ?>">MyBusiness → Ρυθμίσεις</a>.</p></div>
			<p class="mbcp-demo-entry-link"><strong>Link εισόδου με προσυμπληρωμένα στοιχεία:</strong> <code><?php echo esc_html( MBCP_Demo::login_url() ); ?></code> <a class="button" href="<?php echo esc_url( MBCP_Demo::login_url() ); ?>" target="_blank" rel="noopener">Άνοιγμα demo ↗</a></p>
			<h2>Ενεργές συνεδρίες (<?php echo esc_html( count( $sessions ) ); ?>)</h2>
			<table class="widefat striped"><thead><tr><th>Demo user</th><th>Έναρξη</th><th>Λήξη</th><th>Προσωρινή εταιρεία</th><th></th></tr></thead><tbody>
			<?php if ( ! $sessions ) : ?><tr><td colspan="5">Δεν υπάρχουν ενεργές demo συνεδρίες.</td></tr><?php endif; ?>
			<?php foreach ( $sessions as $session ) : $demo_user = get_user_by( 'id', $session['user_id'] ); ?><tr><td><?php echo esc_html( $demo_user ? $demo_user->user_login : '#' . $session['user_id'] ); ?></td><td><?php echo esc_html( wp_date( 'd/m/Y H:i:s', $session['created_at'] ) ); ?></td><td><strong><?php echo esc_html( wp_date( 'd/m/Y H:i:s', $session['expires_at'] ) ); ?></strong></td><td><?php if ( $session['companies'] ) : foreach ( $session['companies'] as $demo_company_id ) : ?><a href="<?php echo esc_url( MBCP_Plugin::company_url( $demo_company_id ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( get_the_title( $demo_company_id ) ); ?> ↗</a><?php endforeach; else : ?>Δεν δημιουργήθηκε ακόμη<?php endif; ?></td><td><form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post"><?php wp_nonce_field( 'mbcp_terminate_demo_' . $session['user_id'] ); ?><input type="hidden" name="action" value="mbcp_terminate_demo"><input type="hidden" name="user_id" value="<?php echo esc_attr( $session['user_id'] ); ?>"><button class="button" type="submit">Τερματισμός</button></form></td></tr><?php endforeach; ?>
			</tbody></table>
		</div>
		<?php
	}

	public static function terminate_demo(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Δεν έχετε πρόσβαση σε αυτή την ενέργεια.', 'mybusiness-company-pages' ), '', array( 'response' => 403 ) );
		}
		$user_id = absint( $_POST['user_id'] ?? 0 );
		check_admin_referer( 'mbcp_terminate_demo_' . $user_id );
		MBCP_Demo::expire_user( $user_id );
		wp_safe_redirect( admin_url( 'admin.php?page=mbcp-demo' ) );
		exit;
	}

	public static function template_metabox(): void {
		add_meta_box( 'mbcp-template', 'MyBusiness πρότυπο', array( __CLASS__, 'template_metabox_html' ), 'page', 'side', 'high' );
	}

	public static function template_metabox_html( WP_Post $post ): void {
		wp_nonce_field( 'mbcp_save_template', 'mbcp_template_nonce' );
		$checked = '1' === get_post_meta( $post->ID, '_mbcp_is_template', true );
		$is_header = '1' === get_post_meta( $post->ID, '_mbcp_is_header', true );
		$assigned = absint( get_post_meta( $post->ID, '_mbcp_header_page_id', true ) );
		$industry = (string) get_post_meta( $post->ID, '_mbcp_template_industry', true );
		echo '<p><label><input type="checkbox" name="mbcp_is_template" value="1" ' . checked( $checked, true, false ) . '> Διαθέσιμο ως one-page template</label></p>';
		echo '<p><label><input type="checkbox" name="mbcp_is_header" value="1" ' . checked( $is_header, true, false ) . '> Χρήση ως Header Layout</label></p>';
		echo '<p><label for="mbcp-header-page"><strong>Header του template</strong></label><br><select class="widefat" id="mbcp-header-page" name="mbcp_header_page_id"><option value="0">Αυτόματο fallback header</option>';
		foreach ( self::header_pages() as $header_page ) {
			echo '<option value="' . esc_attr( $header_page->ID ) . '" ' . selected( $assigned, $header_page->ID, false ) . '>' . esc_html( get_the_title( $header_page ) ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="mbcp-footer-page"><strong>Footer του template</strong></label><br>' . self::footer_select( 'mbcp_footer_page_id', 'mbcp-footer-page', (string) get_post_meta( $post->ID, '_mbcp_footer_page_id', true ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p class="description">Header και footer χρησιμοποιούνται όταν η σελίδα είναι ενεργό MyBusiness template. Το footer του mybusiness.gr δεν εμφανίζεται ποτέ στα εταιρικά subdomains.</p>';
		echo '<hr><p><label for="mbcp-template-industry"><strong>Κλάδος / Industry</strong></label><br><input class="widefat" id="mbcp-template-industry" name="mbcp_template_industry" value="' . esc_attr( $industry ) . '" list="mbcp-template-industry-suggestions" placeholder="π.χ. Λογιστικά Γραφεία"></p>';
		echo '<datalist id="mbcp-template-industry-suggestions"><option value="Γενικό"><option value="Λογιστικά Γραφεία"><option value="Κατασκευαστικές Εταιρείες"><option value="Καταστήματα Εστίασης"><option value="Pet Shop"><option value="Ανθοπωλεία"></datalist>';
		echo '<p class="description">Τα φίλτρα πελατών δημιουργούνται αυτόματα από τις τιμές που καταχωρίζετε εδώ.</p>';
		// 4.11.21: λέξεις-κλειδιά για την αναζήτηση προτύπων στο Panel (π.χ. «barber shop» για το «Κουρείο»).
		$keywords = (string) get_post_meta( $post->ID, '_mbcp_template_keywords', true );
		echo '<p><label for="mbcp-template-keywords"><strong>Λέξεις-κλειδιά αναζήτησης</strong></label><br><textarea class="widefat" id="mbcp-template-keywords" name="mbcp_template_keywords" rows="3" placeholder="π.χ. barber shop, κομμωτήριο ανδρών, ξύρισμα">' . esc_textarea( $keywords ) . '</textarea></p>';
		echo '<p class="description">Χωρίστε τις λέξεις με κόμμα. Οι πελάτες βρίσκουν το πρότυπο αναζητώντας οποιαδήποτε από αυτές, εκτός από τον τίτλο και τον κλάδο, χωρίς διάκριση τόνων και κεφαλαίων.</p>';
		echo '<p class="description">Η featured image χρησιμοποιείται ως στατική μικρογραφία στην επιλογή προτύπου. Το κουμπί «Προεπισκόπηση» ανοίγει το πραγματικό layout σε νέα καρτέλα.</p>';
	}

	/** Καθαρίζει τις λέξεις-κλειδιά: χωρισμένες με κόμμα, χωρίς κενά/διπλότυπα, έως 1.000 χαρακτήρες. */
	public static function sanitize_template_keywords( string $raw ): string {
		$parts = preg_split( '/[,;\n\r]+/u', sanitize_textarea_field( $raw ) ) ?: array();
		$clean = array();
		foreach ( $parts as $part ) {
			$part = trim( preg_replace( '/\s+/u', ' ', $part ) );
			if ( '' !== $part && ! in_array( mb_strtolower( $part ), array_map( 'mb_strtolower', $clean ), true ) ) {
				$clean[] = $part;
			}
		}
		return mb_substr( implode( ', ', $clean ), 0, 1000 );
	}

	public static function save_template_metabox( int $post_id ): void {
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mbcp_template_nonce'] ?? '' ) ), 'mbcp_save_template' ) ) {
			return;
		}
		$is_header = empty( $_POST['mbcp_is_header'] ) ? '0' : '1';
		update_post_meta( $post_id, '_mbcp_is_header', $is_header );
		update_post_meta( $post_id, '_mbcp_is_template', '1' === $is_header || empty( $_POST['mbcp_is_template'] ) ? '0' : '1' );
		$header_id = absint( $_POST['mbcp_header_page_id'] ?? 0 );
		if ( ! $header_id || ( 'page' === get_post_type( $header_id ) && '1' === get_post_meta( $header_id, '_mbcp_is_header', true ) ) ) {
			update_post_meta( $post_id, '_mbcp_header_page_id', $header_id );
		}
		if ( isset( $_POST['mbcp_footer_page_id'] ) && (int) $post_id !== absint( $_POST['mbcp_footer_page_id'] ) ) {
			update_post_meta( $post_id, '_mbcp_footer_page_id', self::sanitize_template_footer( wp_unslash( $_POST['mbcp_footer_page_id'] ) ) );
		}
		$industry = sanitize_text_field( wp_unslash( $_POST['mbcp_template_industry'] ?? '' ) );
		if ( $industry ) {
			update_post_meta( $post_id, '_mbcp_template_industry', $industry );
		} else {
			delete_post_meta( $post_id, '_mbcp_template_industry' );
		}
		$keywords = self::sanitize_template_keywords( (string) wp_unslash( $_POST['mbcp_template_keywords'] ?? '' ) );
		if ( '' !== $keywords ) {
			update_post_meta( $post_id, '_mbcp_template_keywords', $keywords );
		} else {
			delete_post_meta( $post_id, '_mbcp_template_keywords' );
		}
	}

	public static function company_metabox(): void {
		add_meta_box( 'mbcp-assignment', 'Ανάθεση & subdomain', array( __CLASS__, 'company_metabox_html' ), 'mbcp_company', 'side', 'high' );
	}

	public static function company_metabox_html( WP_Post $post ): void {
		wp_nonce_field( 'mbcp_save_company_admin', 'mbcp_company_admin_nonce' );
		$owner = (int) $post->post_author;
		$slug  = (string) get_post_meta( $post->ID, '_mbcp_subdomain', true );
		echo '<p><label>Subdomain<br><input class="widefat" name="mbcp_admin_subdomain" value="' . esc_attr( $slug ) . '"></label></p>';
		echo '<p><label>Ιδιοκτήτης (User ID)<br><input class="widefat" type="number" min="1" name="mbcp_admin_owner" value="' . esc_attr( $owner ) . '"></label></p>';
		if ( $slug && 'publish' === $post->post_status ) {
			echo '<p><a href="' . esc_url( MBCP_Plugin::company_url( $post->ID ) ) . '" target="_blank" rel="noopener">Άνοιγμα εταιρικής σελίδας</a></p>';
		} elseif ( $slug ) {
			echo '<p class="description">Η δημόσια διεύθυνση ενεργοποιείται όταν η εταιρεία δημοσιευτεί.</p>';
		}
	}

	public static function save_company_metabox( int $post_id ): void {
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mbcp_company_admin_nonce'] ?? '' ) ), 'mbcp_save_company_admin' ) ) {
			return;
		}
		$owner = absint( $_POST['mbcp_admin_owner'] ?? 0 );
		if ( $owner && get_user_by( 'id', $owner ) ) {
			get_user_by( 'id', $owner )->add_role( 'mbcp_customer' );
			remove_action( 'save_post_mbcp_company', array( __CLASS__, 'save_company_metabox' ) );
			wp_update_post( array( 'ID' => $post_id, 'post_author' => $owner ) );
			add_action( 'save_post_mbcp_company', array( __CLASS__, 'save_company_metabox' ) );
		}
		$slug = MBCP_Dashboard::sanitize_subdomain( wp_unslash( $_POST['mbcp_admin_subdomain'] ?? '' ) );
		if ( ! is_wp_error( $slug ) && ! MBCP_Dashboard::subdomain_exists( $slug, $post_id ) ) {
			update_post_meta( $post_id, '_mbcp_subdomain', $slug );
		}
	}

	public static function user_credits_field( WP_User $user ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$snapshot = MBCP_WooCommerce::license_snapshot( $user->ID );
		$bundle_size = absint( get_user_meta( $user->ID, '_mbcp_bundle_size', true ) );
		$product_id = absint( get_user_meta( $user->ID, '_mbcp_bundle_product_id', true ) );
		$renewal = absint( get_user_meta( $user->ID, '_mbcp_renewal_date', true ) );
		echo '<h2>MyBusiness</h2><div class="notice notice-info inline"><p><strong>Αναγνωρισμένο πλάνο:</strong> ' . esc_html( $snapshot['name'] ) . ' &nbsp;·&nbsp; <strong>Συνολικές άδειες:</strong> ' . esc_html( $snapshot['capacity'] ) . ' &nbsp;·&nbsp; <strong>Κατάσταση:</strong> ' . esc_html( $snapshot['active'] ? 'Ενεργό' : 'Ανενεργό' ) . '</p></div><table class="form-table">';
		echo '<tr><th><label for="mbcp-credits">Διαθέσιμες ετήσιες άδειες</label></th><td><input type="number" min="0" id="mbcp-credits" name="mbcp_company_credits" value="' . esc_attr( get_user_meta( $user->ID, '_mbcp_company_credits', true ) ) . '"><p class="description">Η διαγραφή εταιρείας δεν επιστρέφει άδεια.</p></td></tr>';
		echo '<tr><th><label for="mbcp-activations">Χρησιμοποιημένες ενεργοποιήσεις</label></th><td><input type="number" min="0" id="mbcp-activations" name="mbcp_company_activations" value="' . esc_attr( $snapshot['activations'] ) . '"><p class="description">Αυξάνεται όταν δημοσιεύεται εταιρεία. Μειώνεται μόνο όταν ο administrator ακυρώσει λανθασμένη ενεργοποίηση και επιστρέψει την άδεια.</p></td></tr>';
		echo '<tr><th><label for="mbcp-bundle-size">Συνολικό μέγεθος Agency Pro</label></th><td><input type="number" min="0" max="50" id="mbcp-bundle-size" name="mbcp_bundle_size" value="' . esc_attr( $bundle_size ) . '"><p class="description">Επιτρεπτές τιμές: 5, 10, 15, 20 και κάθε αριθμός από 21 έως 50. Για Business Launch το πεδίο μένει 0. Το πληρωμένο ιστορικό παραγγελιών υπερισχύει παλιών χειροκίνητων τιμών.</p></td></tr>';
		echo '<tr><th><label for="mbcp-bundle-product">WooCommerce Product ID</label></th><td><input type="number" min="0" id="mbcp-bundle-product" name="mbcp_bundle_product_id" value="' . esc_attr( $product_id ) . '"><p class="description">Το ID του προϊόντος Agency Pro με ενεργοποιημένο το scalable 5–50. Απαιτείται για upgrades στο Panel Διαχείρισης.</p></td></tr>';
		echo '<tr><th><label for="mbcp-renewal-date">Ημερομηνία ανανέωσης</label></th><td><input type="date" id="mbcp-renewal-date" name="mbcp_renewal_date" value="' . esc_attr( $renewal ? wp_date( 'Y-m-d', $renewal ) : '' ) . '"><p class="description">Χρησιμοποιείται για τον αναλογικό υπολογισμό. Οι νέες αγορές τη συμπληρώνουν αυτόματα.</p></td></tr>';
		echo '</table>';
		$log = get_user_meta( $user->ID, '_mbcp_license_adjustment_log', true );
		$log = is_array( $log ) ? array_slice( array_reverse( $log ), 0, 20 ) : array();
		if ( $log ) {
			echo '<h3>Ιστορικό επιστροφών αδειών</h3><table class="widefat striped"><thead><tr><th>Ημερομηνία</th><th>Εταιρεία</th><th>Subdomain</th><th>Admin</th><th>Αιτιολογία</th><th>Μεταβολή</th></tr></thead><tbody>';
			foreach ( $log as $entry ) {
				$admin = get_user_by( 'id', absint( $entry['admin_id'] ?? 0 ) );
				echo '<tr><td>' . esc_html( wp_date( 'd/m/Y H:i', absint( $entry['created_at'] ?? 0 ) ) ) . '</td><td>' . esc_html( (string) ( $entry['company_title'] ?? '' ) ) . '</td><td>' . esc_html( (string) ( $entry['subdomain'] ?? '' ) ) . '</td><td>' . esc_html( $admin ? $admin->display_name : '#' . absint( $entry['admin_id'] ?? 0 ) ) . '</td><td>' . esc_html( (string) ( $entry['reason'] ?? '' ) ) . '</td><td>Άδειες ' . esc_html( absint( $entry['credits_before'] ?? 0 ) . ' → ' . absint( $entry['credits_after'] ?? 0 ) ) . '<br>Ενεργοποιήσεις ' . esc_html( absint( $entry['activations_before'] ?? 0 ) . ' → ' . absint( $entry['activations_after'] ?? 0 ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	public static function company_row_actions( array $actions, WP_Post $post ): array {
		if ( 'mbcp_company' !== $post->post_type || 'trash' !== $post->post_status || ! current_user_can( 'manage_options' ) ) {
			return $actions;
		}
		$url = wp_nonce_url(
			add_query_arg( array( 'page' => 'mbcp-cancel-activation', 'company_id' => $post->ID ), admin_url( 'admin.php' ) ),
			'mbcp_cancel_activation_view_' . $post->ID
		);
		$actions['mbcp_cancel_activation'] = '<a href="' . esc_url( $url ) . '" style="color:#b32d2e">Ακύρωση ενεργοποίησης &amp; επιστροφή άδειας</a>';
		return $actions;
	}

	public static function cancel_activation_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Δεν έχετε πρόσβαση σε αυτή την ενέργεια.', 'mybusiness-company-pages' ), '', array( 'response' => 403 ) );
		}
		$company_id = absint( $_GET['company_id'] ?? 0 );
		check_admin_referer( 'mbcp_cancel_activation_view_' . $company_id );
		$company = get_post( $company_id );
		if ( ! $company || 'mbcp_company' !== $company->post_type || 'trash' !== $company->post_status ) {
			wp_die( esc_html__( 'Η εταιρεία δεν βρίσκεται πλέον στον κάδο.', 'mybusiness-company-pages' ) );
		}
		$owner = get_user_by( 'id', (int) $company->post_author );
		$subdomain = (string) get_post_meta( $company_id, '_mbcp_subdomain', true );
		$credits = $owner ? absint( get_user_meta( $owner->ID, '_mbcp_company_credits', true ) ) : 0;
		$activations = $owner ? absint( get_user_meta( $owner->ID, '_mbcp_company_activations', true ) ) : 0;
		?>
		<div class="wrap"><h1>Ακύρωση ενεργοποίησης &amp; επιστροφή άδειας</h1>
			<div class="notice notice-warning inline"><p><strong>Η ενέργεια δεν αναιρείται.</strong> Χρησιμοποιείται μόνο για επιβεβαιωμένη λανθασμένη ενεργοποίηση και όχι επειδή μια επιχείρηση έκλεισε ή ο πελάτης άλλαξε γνώμη.</p></div>
			<table class="widefat striped" style="max-width:760px;margin:20px 0"><tbody>
				<tr><th style="width:220px">Εταιρεία</th><td><?php echo esc_html( get_the_title( $company ) ); ?></td></tr>
				<tr><th>Subdomain</th><td><?php echo esc_html( $subdomain ? $subdomain . '.' . MBCP_Plugin::base_domain() : '—' ); ?></td></tr>
				<tr><th>Ιδιοκτήτης</th><td><?php echo esc_html( $owner ? $owner->display_name . ' (#' . $owner->ID . ')' : 'Δεν βρέθηκε' ); ?></td></tr>
				<tr><th>Διαθέσιμες άδειες</th><td><?php echo esc_html( $credits . ' → ' . ( $credits + 1 ) ); ?></td></tr>
				<tr><th>Χρησιμοποιημένες ενεργοποιήσεις</th><td><?php echo esc_html( $activations . ' → ' . max( 0, $activations - 1 ) ); ?></td></tr>
			</tbody></table>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" style="max-width:760px">
				<?php wp_nonce_field( 'mbcp_cancel_company_activation_' . $company_id ); ?>
				<input type="hidden" name="action" value="mbcp_cancel_company_activation">
				<input type="hidden" name="company_id" value="<?php echo esc_attr( $company_id ); ?>">
				<p><label for="mbcp-cancel-reason"><strong>Αιτιολογία</strong></label><br><textarea class="large-text" id="mbcp-cancel-reason" name="reason" rows="4" maxlength="500" required placeholder="Περιγράψτε το επιβεβαιωμένο λάθος αρχικής καταχώρισης."></textarea></p>
				<p><label><input type="checkbox" name="confirmed" value="1" required> Επιβεβαιώνω ότι πρόκειται για λανθασμένη ενεργοποίηση και ότι η εταιρεία θα διαγραφεί οριστικά.</label></p>
				<?php submit_button( 'Οριστική ακύρωση και επιστροφή 1 άδειας', 'delete' ); ?>
			</form>
		</div>
		<?php
	}

	public static function cancel_company_activation(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Δεν έχετε πρόσβαση σε αυτή την ενέργεια.', 'mybusiness-company-pages' ), '', array( 'response' => 403 ) );
		}
		$company_id = absint( $_POST['company_id'] ?? 0 );
		check_admin_referer( 'mbcp_cancel_company_activation_' . $company_id );
		$reason = sanitize_textarea_field( wp_unslash( $_POST['reason'] ?? '' ) );
		if ( empty( $_POST['confirmed'] ) || '' === $reason ) {
			wp_die( esc_html__( 'Απαιτείται επιβεβαίωση και αιτιολογία.', 'mybusiness-company-pages' ) );
		}
		$company = get_post( $company_id );
		if ( ! $company || 'mbcp_company' !== $company->post_type || 'trash' !== $company->post_status ) {
			wp_die( esc_html__( 'Η εταιρεία δεν βρίσκεται πλέον στον κάδο ή η άδεια έχει ήδη επιστραφεί.', 'mybusiness-company-pages' ) );
		}
		$owner_id = (int) $company->post_author;
		$owner = get_user_by( 'id', $owner_id );
		if ( ! $owner ) {
			wp_die( esc_html__( 'Δεν βρέθηκε ο ιδιοκτήτης της εταιρείας.', 'mybusiness-company-pages' ) );
		}
		if ( user_can( $owner, 'manage_options' ) && '1' !== (string) get_post_meta( $company_id, '_mbcp_license_consumed', true ) ) {
			wp_die( esc_html__( 'Η εταιρεία δημιουργήθηκε από administrator χωρίς να καταναλώσει άδεια.', 'mybusiness-company-pages' ) );
		}
		$reason = function_exists( 'mb_substr' ) ? mb_substr( $reason, 0, 500 ) : substr( $reason, 0, 500 );
		$renewal = absint( get_user_meta( $owner_id, '_mbcp_renewal_date', true ) );
		if ( $renewal && $renewal <= time() ) {
			wp_die( esc_html__( 'Η περίοδος του πακέτου έχει λήξει και η άδεια δεν μπορεί να επιστραφεί.', 'mybusiness-company-pages' ) );
		}
		$activations_before = absint( get_user_meta( $owner_id, '_mbcp_company_activations', true ) );
		if ( $activations_before < 1 ) {
			wp_die( esc_html__( 'Δεν υπάρχει καταγεγραμμένη ενεργοποίηση προς ακύρωση.', 'mybusiness-company-pages' ) );
		}
		$lock = absint( get_post_meta( $company_id, '_mbcp_license_return_lock', true ) );
		if ( $lock && $lock > time() - 300 ) {
			wp_die( esc_html__( 'Η επιστροφή αυτής της άδειας βρίσκεται ήδη σε εξέλιξη.', 'mybusiness-company-pages' ) );
		}
		delete_post_meta( $company_id, '_mbcp_license_return_lock' );
		if ( ! add_post_meta( $company_id, '_mbcp_license_return_lock', time(), true ) ) {
			wp_die( esc_html__( 'Δεν ήταν δυνατό να κλειδωθεί η ενέργεια. Δοκιμάστε ξανά.', 'mybusiness-company-pages' ) );
		}

		$company_title = get_the_title( $company );
		$subdomain = (string) get_post_meta( $company_id, '_mbcp_subdomain', true );
		$deleted = wp_delete_post( $company_id, true );
		if ( ! $deleted ) {
			delete_post_meta( $company_id, '_mbcp_license_return_lock' );
			wp_die( esc_html__( 'Η εταιρεία δεν διαγράφηκε και η άδεια δεν επιστράφηκε.', 'mybusiness-company-pages' ) );
		}

		$credits_before = absint( get_user_meta( $owner_id, '_mbcp_company_credits', true ) );
		$credits_after = $credits_before + 1;
		$activations_after = max( 0, $activations_before - 1 );
		update_user_meta( $owner_id, '_mbcp_company_credits', $credits_after );
		update_user_meta( $owner_id, '_mbcp_company_activations', $activations_after );

		$log = get_user_meta( $owner_id, '_mbcp_license_adjustment_log', true );
		$log = is_array( $log ) ? $log : array();
		$log[] = array(
			'action'             => 'cancel_company_activation',
			'company_id'         => $company_id,
			'company_title'      => $company_title,
			'subdomain'          => $subdomain,
			'owner_id'           => $owner_id,
			'admin_id'           => get_current_user_id(),
			'reason'             => $reason,
			'created_at'         => time(),
			'credits_before'     => $credits_before,
			'credits_after'      => $credits_after,
			'activations_before' => $activations_before,
			'activations_after'  => $activations_after,
		);
		update_user_meta( $owner_id, '_mbcp_license_adjustment_log', array_slice( $log, -100 ) );

		wp_safe_redirect( add_query_arg( array( 'post_type' => 'mbcp_company', 'post_status' => 'trash', 'mbcp_license_returned' => 1 ), admin_url( 'edit.php' ) ) );
		exit;
	}

	public static function license_return_notice(): void {
		if ( ! current_user_can( 'manage_options' ) || empty( $_GET['mbcp_license_returned'] ) ) {
			return;
		}
		echo '<div class="notice notice-success is-dismissible"><p>Η λανθασμένη ενεργοποίηση ακυρώθηκε, η εταιρεία διαγράφηκε οριστικά και επιστράφηκε μία άδεια στον χρήστη.</p></div>';
	}

	public static function save_user_credits( int $user_id ): void {
		if ( current_user_can( 'manage_options' ) ) {
			$credits = absint( $_POST['mbcp_company_credits'] ?? 0 );
			update_user_meta( $user_id, '_mbcp_company_credits', $credits );
			$activations = absint( $_POST['mbcp_company_activations'] ?? get_user_meta( $user_id, '_mbcp_company_activations', true ) );
			update_user_meta( $user_id, '_mbcp_company_activations', $activations );
			$bundle_size = absint( $_POST['mbcp_bundle_size'] ?? 0 );
			if ( ! in_array( $bundle_size, array_merge( array( 0, 5, 10, 15, 20 ), range( 21, 50 ) ), true ) ) {
				$bundle_size = 0;
			}
			if ( $bundle_size ) {
				update_user_meta( $user_id, '_mbcp_bundle_size', $bundle_size );
				update_user_meta( $user_id, '_mbcp_bundle_annual_value', MBCP_WooCommerce::annual_price( $bundle_size ) );
			} else {
				delete_user_meta( $user_id, '_mbcp_bundle_size' );
				delete_user_meta( $user_id, '_mbcp_bundle_annual_value' );
			}
			if ( $bundle_size ) {
				update_user_meta( $user_id, '_mbcp_package_capacity', $bundle_size );
			} else {
				delete_user_meta( $user_id, '_mbcp_package_capacity' );
			}
			update_user_meta( $user_id, '_mbcp_bundle_product_id', absint( $_POST['mbcp_bundle_product_id'] ?? 0 ) );
			$renewal_date = sanitize_text_field( wp_unslash( $_POST['mbcp_renewal_date'] ?? '' ) );
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $renewal_date ) ) {
				$date = date_create_immutable( $renewal_date . ' 23:59:59', wp_timezone() );
				if ( $date ) {
					update_user_meta( $user_id, '_mbcp_renewal_date', $date->getTimestamp() );
				}
			} elseif ( '' === $renewal_date ) {
				delete_user_meta( $user_id, '_mbcp_renewal_date' );
			}
			if ( $credits > 0 ) {
				$user = get_user_by( 'id', $user_id );
				if ( $user ) {
					$user->add_role( 'mbcp_customer' );
				}
			}
			MBCP_WooCommerce::license_snapshot( $user_id );
			MBCP_Lifecycle::sync_user( $user_id );
		}
	}
}
