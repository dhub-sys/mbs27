<?php
defined( 'ABSPATH' ) || exit;

final class MBCP_WooCommerce {
	private const YEAR_SECONDS = 31536000;
	/** 4.11.28: κουπόνια WooCommerce που ο admin έχει ενεργοποιήσει για αναβαθμίσεις από το Panel. */
	public const UPGRADE_COUPON_META = '_mbcp_upgrade_coupon';

	public static function init(): void {
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'grant_order_slots' ) );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'grant_order_slots' ) );
		foreach ( array( 'cancelled', 'failed', 'refunded' ) as $status ) {
			add_action( 'woocommerce_order_status_' . $status, array( __CLASS__, 'clear_pending_upgrade' ) );
		}
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'product_field' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_product_field' ) );
		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'bundle_picker' ) );
		add_shortcode( 'mbcp_agency_pro_picker', array( __CLASS__, 'bundle_picker_shortcode' ) );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate_bundle_selection' ), 10, 5 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'store_bundle_cart_data' ), 10, 3 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'set_bundle_cart_price' ) );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'display_bundle_cart_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'store_bundle_order_data' ), 10, 4 );
		add_filter( 'woocommerce_is_sold_individually', array( __CLASS__, 'bundle_sold_individually' ), 10, 2 );
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'bundle_price_html' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'woocommerce_account_dashboard', array( __CLASS__, 'account_link' ) );
		add_action( 'wp_ajax_mbcp_renewal_state', array( __CLASS__, 'ajax_renewal_state' ) );
		add_action( 'woocommerce_coupon_options', array( __CLASS__, 'coupon_upgrade_field' ), 10, 2 );
		add_action( 'woocommerce_coupon_options_save', array( __CLASS__, 'save_coupon_upgrade_field' ), 10, 2 );
		add_action( 'wp_ajax_mbcp_preview_upgrade_coupon', array( __CLASS__, 'ajax_preview_upgrade_coupon' ) );
		// 4.11.29: checkout και πληρωμή παραγγελίας με την αισθητική του Panel.
		add_filter( 'body_class', array( __CLASS__, 'checkout_body_class' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'checkout_assets' ), 20 );
		add_action( 'before_woocommerce_pay', array( __CLASS__, 'order_pay_intro' ) );
	}

	private static function is_checkout_screen(): bool {
		return function_exists( 'is_checkout' ) && is_checkout();
	}

	private static function is_order_pay_screen(): bool {
		return self::is_checkout_screen() && function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' );
	}

	public static function checkout_body_class( array $classes ): array {
		if ( self::is_checkout_screen() ) {
			$classes[] = 'mbcp-checkout';
			if ( self::is_order_pay_screen() ) {
				$classes[] = 'mbcp-order-pay';
			} elseif ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) ) {
				$classes[] = 'mbcp-order-received';
			}
		}
		return $classes;
	}

	public static function checkout_assets(): void {
		if ( self::is_checkout_screen() ) {
			wp_enqueue_style( 'mbcp-checkout', MBCP_URL . 'assets/checkout.css', array(), MBCP_Plugin::asset_version( 'assets/checkout.css' ) );
		}
	}

	/** Κεφαλίδα πάνω από τη φόρμα πληρωμής για παραγγελίες που δημιουργήθηκαν από το Panel. */
	public static function order_pay_intro(): void {
		$order_id = absint( get_query_var( 'order-pay' ) );
		$order    = $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
		if ( ! $order || ( 'yes' !== $order->get_meta( '_mbcp_bundle_upgrade', true ) && 'yes' !== $order->get_meta( '_mbcp_panel_purchase', true ) ) ) {
			return;
		}
		$is_upgrade = 'yes' === $order->get_meta( '_mbcp_bundle_upgrade', true );
		$back       = add_query_arg( 'mbcp_panel', 'account', MBCP_Plugin::dashboard_url() );
		?>
		<div class="mbcp-pay-intro">
			<a class="mbcp-pay-back" href="<?php echo esc_url( $back ); ?>"><span aria-hidden="true">←</span> Επιστροφή στο Panel</a>
			<div class="mbcp-pay-head">
				<div>
					<span class="mbcp-pay-eyebrow"><?php echo $is_upgrade ? 'Αγορά και αναβάθμιση' : 'Αγορά πακέτου'; ?></span>
					<h2><?php echo $is_upgrade ? 'Ολοκλήρωση αναβάθμισης' : 'Ολοκλήρωση αγοράς'; ?></h2>
					<p>Ελέγξτε την παραγγελία, επιλέξτε τρόπο πληρωμής και ολοκληρώστε. Οι άδειες ενεργοποιούνται αυτόματα μόλις επιβεβαιωθεί η πληρωμή.</p>
				</div>
				<span class="mbcp-pay-order">Παραγγελία <b>#<?php echo esc_html( $order->get_order_number() ); ?></b></span>
			</div>
			<ol class="mbcp-pay-steps" aria-label="Βήματα">
				<li class="is-done"><i>✓</i><span>Επιλογή πακέτου</span></li>
				<li class="is-current" aria-current="step"><i>2</i><span>Πληρωμή</span></li>
				<li><i>3</i><span>Ενεργοποίηση αδειών</span></li>
			</ol>
		</div>
		<?php
	}

	/** Επιλογή στην καρτέλα «Γενικά» του κουπονιού: ενεργοποίηση για αναβάθμιση πακέτου από το Panel. */
	public static function coupon_upgrade_field( $coupon_id = 0, $coupon = null ): void {
		if ( ! function_exists( 'woocommerce_wp_checkbox' ) ) {
			return;
		}
		woocommerce_wp_checkbox(
			array(
				'id'          => self::UPGRADE_COUPON_META,
				'label'       => 'Αναβάθμιση MyBusiness',
				'description' => 'Ο πελάτης μπορεί να το χρησιμοποιήσει στην αναβάθμιση πακέτου μέσα από το Panel Διαχείρισης. Ισχύουν όλοι οι περιορισμοί του κουπονιού (λήξη, όρια χρήσης, email, προϊόντα).',
				'value'       => 'yes' === get_post_meta( absint( $coupon_id ), self::UPGRADE_COUPON_META, true ) ? 'yes' : 'no',
			)
		);
	}

	public static function save_coupon_upgrade_field( $post_id, $coupon = null ): void {
		update_post_meta( absint( $post_id ), self::UPGRADE_COUPON_META, isset( $_POST[ self::UPGRADE_COUPON_META ] ) ? 'yes' : 'no' ); // phpcs:ignore WordPress.Security.NonceVerification -- ελέγχεται από το WooCommerce.
	}

	/** Υπάρχει τουλάχιστον ένα δημοσιευμένο κουπόνι ενεργοποιημένο για αναβαθμίσεις; */
	public static function has_upgrade_coupons(): bool {
		return (bool) get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::UPGRADE_COUPON_META, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
	}

	private static function upgrade_coupon( string $code ): WC_Coupon {
		$code   = function_exists( 'wc_format_coupon_code' ) ? wc_format_coupon_code( $code ) : strtolower( trim( $code ) );
		$coupon = '' !== $code ? new WC_Coupon( $code ) : null;
		if ( ! $coupon || ! $coupon->get_id() || 'yes' !== (string) get_post_meta( $coupon->get_id(), self::UPGRADE_COUPON_META, true ) ) {
			throw new RuntimeException( 'Το κουπόνι δεν υπάρχει ή δεν ισχύει για αναβάθμιση πακέτου.' );
		}
		return $coupon;
	}

	private static function coupon_error( WP_Error $error ): string {
		return wp_strip_all_tags( html_entity_decode( $error->get_error_message(), ENT_QUOTES, 'UTF-8' ) ) ?: 'Το κουπόνι δεν μπορεί να εφαρμοστεί σε αυτή την αναβάθμιση.';
	}

	/**
	 * Χτίζει (χωρίς αποθήκευση) την παραγγελία αναβάθμισης. Χρησιμοποιείται από την προεπισκόπηση κουπονιού
	 * και από τη δημιουργία της πραγματικής παραγγελίας, ώστε τα ποσά να είναι πάντα ίδια.
	 */
	private static function build_upgrade_order( int $user_id, array $context, int $target, string $mode ): array {
		if ( ! in_array( $mode, array( 'prorated', 'restart' ), true ) || ! in_array( $target, $context['allowed'], true ) ) {
			throw new RuntimeException( 'Η επιλογή αναβάθμισης δεν είναι έγκυρη.' );
		}
		$target_price = (float) ( $context['prices'][ $target ] ?? 0 );
		$charge       = self::calculate_upgrade( $context['current'], $target, $context['renewal'], $mode, (float) $context['current_price'], $target_price );
		if ( $charge <= 0 ) {
			throw new RuntimeException( 'Δεν προέκυψε χρέωση αναβάθμισης.' );
		}
		$product_id = $target < 5 ? absint( $context['single_product_id'] ) : absint( $context['bundle_product_id'] );
		$product    = wc_get_product( $product_id );
		if ( ! $product ) {
			throw new RuntimeException( 'Το συνδεδεμένο προϊόν δεν βρέθηκε.' );
		}
		$order = new WC_Order();
		$order->set_customer_id( $user_id );
		$order->set_created_via( 'mbcp_manager_upgrade' );
		$order->set_currency( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'EUR' );
		$item = new WC_Order_Item_Product();
		$item->set_product( $product );
		$target_plan = self::package_name( $target, $product );
		$item->set_name( sprintf( '%s — αναβάθμιση από %d σε %d άδειες', $target_plan, $context['current'], $target ) );
		$item->set_quantity( 1 );
		$item->set_subtotal( $charge );
		$item->set_total( $charge );
		$item->add_meta_data( 'Τρόπος αναβάθμισης', 'restart' === $mode ? 'Νέα ετήσια περίοδος' : 'Έως την υπάρχουσα ανανέωση', true );
		$item->add_meta_data( 'Νέο πλάνο', $target_plan, true );
		$order->add_item( $item );
		$order->set_address( self::customer_address( $user_id ), 'billing' );
		self::apply_billing_extras( $order, $user_id );
		return array( 'order' => $order, 'charge' => $charge, 'product_id' => $product_id, 'target_price' => $target_price );
	}

	/** AJAX: ελέγχει το κουπόνι για τη συγκεκριμένη επιλογή και επιστρέφει την έκπτωση, χωρίς να δημιουργήσει παραγγελία. */
	public static function ajax_preview_upgrade_coupon(): void {
		check_ajax_referer( 'mbcp_upgrade_coupon', 'nonce' );
		try {
			if ( ! function_exists( 'wc_get_product' ) || ( class_exists( 'MBCP_Demo' ) && MBCP_Demo::is_demo_user() ) ) {
				throw new RuntimeException( 'Τα κουπόνια δεν είναι διαθέσιμα σε αυτό το περιβάλλον.' );
			}
			$user_id = get_current_user_id();
			$context = self::upgrade_context( $user_id );
			if ( ! $context['available'] ) {
				throw new RuntimeException( 'Δεν υπάρχει διαθέσιμη αναβάθμιση.' );
			}
			$coupon = self::upgrade_coupon( sanitize_text_field( wp_unslash( $_POST['code'] ?? '' ) ) );
			$built  = self::build_upgrade_order( $user_id, $context, absint( $_POST['target'] ?? 0 ), sanitize_key( wp_unslash( $_POST['mode'] ?? 'prorated' ) ) );
			$discounts = new WC_Discounts( $built['order'] );
			$result    = $discounts->apply_coupon( $coupon );
			if ( is_wp_error( $result ) ) {
				throw new RuntimeException( self::coupon_error( $result ) );
			}
			$discount = round( min( $built['charge'], (float) array_sum( $discounts->get_discounts_by_coupon() ) ), wc_get_price_decimals() );
			wp_send_json_success(
				array(
					'code'     => $coupon->get_code(),
					'charge'   => $built['charge'],
					'discount' => $discount,
					'total'    => max( 0, $built['charge'] - $discount ),
					'label'    => 'percent' === $coupon->get_discount_type() ? wc_format_decimal( $coupon->get_amount(), '' ) . '%' : '',
				)
			);
		} catch ( RuntimeException $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}
	}

	public static function allowed_bundle_sizes(): array {
		return array_merge( array( 5, 10, 15, 20 ), range( 21, 50 ) );
	}

	public static function annual_price( int $licenses ): float {
		$prices = array( 5 => 250.0, 10 => 450.0, 15 => 600.0, 20 => 700.0 );
		if ( isset( $prices[ $licenses ] ) ) {
			return $prices[ $licenses ];
		}
		return $licenses > 20 && $licenses <= 50 ? 700.0 + ( $licenses - 20 ) * 30.0 : 0.0;
	}

	private static function product_role( int $product_id ): string {
		return sanitize_key( (string) get_post_meta( $product_id, '_mbcp_package_role', true ) );
	}

	private static function is_named_agency_pro( int $product_id ): bool {
		$title = sanitize_title( (string) get_the_title( $product_id ) );
		$slug = sanitize_title( (string) get_post_field( 'post_name', $product_id ) );
		return false !== strpos( $title, 'agency-pro' ) || false !== strpos( $slug, 'agency-pro' );
	}

	private static function is_scalable_product( int $product_id ): bool {
		return 'agency_pro' === self::product_role( $product_id ) || 'yes' === get_post_meta( $product_id, '_mbcp_scalable_bundle', true ) || self::is_named_agency_pro( $product_id );
	}

	private static function normalize_bundle_size( int $licenses ): int {
		return in_array( $licenses, self::allowed_bundle_sizes(), true ) ? $licenses : 0;
	}

	private static function managed_product_slots( int $product_id ): int {
		return self::is_scalable_product( $product_id ) ? 0 : absint( get_post_meta( $product_id, '_mbcp_company_slots', true ) );
	}

	private static function find_product_id( string $kind ): int {
		$role = 'bundle' === $kind ? 'agency_pro' : 'business_launch';
		$ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'orderby' => 'menu_order title', 'order' => 'ASC', 'meta_query' => array( array( 'key' => '_mbcp_package_role', 'value' => $role ) ) ) );
		if ( $ids ) {
			return absint( $ids[0] );
		}
		if ( 'bundle' === $kind ) {
			$candidates = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 20, 'fields' => 'ids', 's' => 'Agency Pro', 'orderby' => 'menu_order title', 'order' => 'ASC' ) );
			foreach ( $candidates as $candidate_id ) {
				if ( self::is_named_agency_pro( (int) $candidate_id ) ) {
					return absint( $candidate_id );
				}
			}
		}
		$legacy_query = 'bundle' === $kind
			? array( array( 'key' => '_mbcp_scalable_bundle', 'value' => 'yes' ) )
			: array( array( 'key' => '_mbcp_company_slots', 'value' => 1, 'type' => 'NUMERIC' ) );
		$ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'orderby' => 'menu_order title', 'order' => 'ASC', 'meta_query' => $legacy_query ) );
		return $ids ? absint( $ids[0] ) : 0;
	}

	private static function product_price( int $product_id ): float {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : false;
		return $product ? (float) wc_get_price_excluding_tax( $product ) : 0.0;
	}

	private static function package_name( int $capacity, $product = false ): string {
		if ( $capacity >= 5 ) {
			return 'Agency Pro';
		}
		return $product instanceof WC_Product ? $product->get_name() : 'Business Launch';
	}

	/**
	 * Returns an exact package size only when a paid MyBusiness order recorded it.
	 * This deliberately ignores legacy profile fields, which may contain stale
	 * Agency Pro values after an older migration or a manual edit.
	 */
	private static function paid_order_capacity( int $user_id ): int {
		static $cache = array();
		if ( isset( $cache[ $user_id ] ) ) {
			return $cache[ $user_id ];
		}
		$cache[ $user_id ] = 0;
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}
		$orders = wc_get_orders(
			array(
				'customer_id' => $user_id,
				'status'      => function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array( 'processing', 'completed' ),
				'limit'       => 50,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);
		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			if ( 'yes' === (string) $order->get_meta( '_mbcp_bundle_upgrade', true ) ) {
				$target = absint( $order->get_meta( '_mbcp_upgrade_to', true ) );
				if ( $target >= 1 && $target <= 50 ) {
					return $cache[ $user_id ] = $target;
				}
			}
			$has_managed_item = false;
			foreach ( $order->get_items() as $item ) {
				$bundle_size = self::normalize_bundle_size( absint( $item->get_meta( '_mbcp_bundle_slots', true ) ) );
				if ( $bundle_size ) {
					return $cache[ $user_id ] = $bundle_size;
				}
				if ( self::managed_product_slots( $item->get_variation_id() ?: $item->get_product_id() ) || self::managed_product_slots( $item->get_product_id() ) ) {
					$has_managed_item = true;
				}
			}
			if ( $has_managed_item ) {
				// Νεότερη αγορά σταθερού πακέτου: το ledger των αδειών είναι η πηγή αλήθειας.
				return 0;
			}
		}
		return 0;
	}

	private static function package_capacity( int $user_id ): int {
		$order_capacity = self::paid_order_capacity( $user_id );
		if ( $order_capacity > 0 ) {
			$credits = min( $order_capacity, absint( get_user_meta( $user_id, '_mbcp_company_credits', true ) ) );
			$expected_activations = max( 0, $order_capacity - $credits );
			if ( absint( get_user_meta( $user_id, '_mbcp_company_credits', true ) ) !== $credits ) {
				update_user_meta( $user_id, '_mbcp_company_credits', $credits );
			}
			if ( absint( get_user_meta( $user_id, '_mbcp_company_activations', true ) ) !== $expected_activations ) {
				update_user_meta( $user_id, '_mbcp_company_activations', $expected_activations );
			}
			return $order_capacity;
		}
		$ledger_capacity = absint( get_user_meta( $user_id, '_mbcp_company_credits', true ) ) + absint( get_user_meta( $user_id, '_mbcp_company_activations', true ) );
		if ( $ledger_capacity > 0 ) {
			return min( 50, $ledger_capacity );
		}
		$stored = absint( get_user_meta( $user_id, '_mbcp_package_capacity', true ) );
		if ( $stored ) {
			return min( 50, $stored );
		}
		$bundle = self::normalize_bundle_size( absint( get_user_meta( $user_id, '_mbcp_bundle_size', true ) ) );
		if ( $bundle ) {
			return $bundle;
		}
		return 0;
	}

	public static function license_snapshot( int $user_id ): array {
		if ( MBCP_Demo::is_demo_user( $user_id ) ) {
			$companies = get_posts( array( 'post_type' => 'mbcp_company', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'trash' ), 'author' => $user_id, 'posts_per_page' => 1, 'fields' => 'ids' ) );
			$expires   = MBCP_Demo::expires_at( $user_id );
			return array(
				'credits'     => $companies ? 0 : 1,
				'activations' => $companies ? 1 : 0,
				'capacity'    => 1,
				'name'        => 'Demo · 1 προσωρινή άδεια',
				'renewal'     => $expires,
				'active'      => $expires > time(),
			);
		}
		$capacity    = self::package_capacity( $user_id );
		$credits     = absint( get_user_meta( $user_id, '_mbcp_company_credits', true ) );
		$activations = absint( get_user_meta( $user_id, '_mbcp_company_activations', true ) );
		$name        = self::reconcile_package_identity( $user_id, $capacity );
		$renewal     = absint( get_user_meta( $user_id, '_mbcp_renewal_date', true ) );
		return array(
			'credits'     => $credits,
			'activations' => $activations,
			'capacity'    => $capacity,
			'name'        => $name ?: 'Χωρίς ενεργό πακέτο',
			'renewal'     => $renewal,
			'active'      => $capacity > 0 && ( ! $renewal || $renewal >= time() ),
		);
	}

	private static function reconcile_package_identity( int $user_id, int $capacity ): string {
		if ( $capacity < 1 ) {
			return '';
		}
		$name = ( $capacity >= 5 ? 'Agency Pro' : 'Business Launch' ) . ' · ' . $capacity . ( 1 === $capacity ? ' άδεια' : ' άδειες' );
		if ( absint( get_user_meta( $user_id, '_mbcp_package_capacity', true ) ) !== $capacity ) {
			update_user_meta( $user_id, '_mbcp_package_capacity', $capacity );
		}
		if ( (string) get_user_meta( $user_id, '_mbcp_package_name', true ) !== $name ) {
			update_user_meta( $user_id, '_mbcp_package_name', $name );
		}
		if ( $capacity >= 5 ) {
			if ( absint( get_user_meta( $user_id, '_mbcp_bundle_size', true ) ) !== $capacity ) {
				update_user_meta( $user_id, '_mbcp_bundle_size', $capacity );
			}
		} else {
			delete_user_meta( $user_id, '_mbcp_bundle_size' );
			delete_user_meta( $user_id, '_mbcp_bundle_annual_value' );
		}
		return $name;
	}

	private static function package_price( int $licenses, float $single_price ): float {
		return $licenses > 0 && $licenses < 5 ? $licenses * $single_price : self::annual_price( $licenses );
	}

	private static function active_package( int $user_id ): bool {
		$renewal = absint( get_user_meta( $user_id, '_mbcp_renewal_date', true ) );
		return self::package_capacity( $user_id ) > 0 && ( ! $renewal || $renewal > time() );
	}

	public static function assets(): void {
		$product_id = get_queried_object_id();
		if ( ! function_exists( 'is_product' ) || ! is_product() || ! self::is_scalable_product( $product_id ) ) {
			return;
		}
		self::enqueue_bundle_assets();
	}

	private static function enqueue_bundle_assets(): void {
		wp_enqueue_style( 'mbcp-commerce', MBCP_URL . 'assets/commerce.css', array(), MBCP_Plugin::asset_version( 'assets/commerce.css' ) );
		wp_enqueue_script( 'mbcp-commerce', MBCP_URL . 'assets/commerce.js', array(), MBCP_Plugin::asset_version( 'assets/commerce.js' ), true );
		$prices = array();
		foreach ( self::allowed_bundle_sizes() as $size ) {
			$prices[ $size ] = self::annual_price( $size );
		}
		wp_localize_script( 'mbcp-commerce', 'mbcpBundle', array( 'prices' => $prices, 'currency' => get_woocommerce_currency() ) );
	}

	public static function bundle_picker(): void {
		global $product;
		if ( ! $product instanceof WC_Product || ! $product->is_type( 'simple' ) || ! self::is_scalable_product( $product->get_id() ) ) {
			return;
		}
		echo self::bundle_picker_markup( $product->get_id(), 'automatic' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	public static function bundle_picker_shortcode( array $atts = array() ): string {
		$atts = shortcode_atts( array( 'product_id' => 0 ), $atts, 'mbcp_agency_pro_picker' );
		$product_id = absint( $atts['product_id'] );
		if ( ! $product_id ) {
			global $product;
			$product_id = $product instanceof WC_Product ? $product->get_id() : get_queried_object_id();
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : false;
		if ( ! $product instanceof WC_Product || ! $product->is_type( 'simple' ) || ! self::is_scalable_product( $product_id ) ) {
			return '';
		}
		self::enqueue_bundle_assets();
		return self::bundle_picker_markup( $product_id, 'shortcode' );
	}

	private static function bundle_picker_markup( int $product_id, string $source ): string {
		if ( ! $product_id ) {
			return '';
		}
		ob_start();
		?>
		<section class="mbcp-bundle-picker" data-mbcp-bundle-picker data-mbcp-picker-source="<?php echo esc_attr( $source ); ?>" data-product-id="<?php echo esc_attr( $product_id ); ?>">
			<header><span>Επιλέξτε μέγεθος Agency Pro</span><strong><b data-mbcp-bundle-count>5</b> άδειες</strong></header>
			<div class="mbcp-bundle-range"><button type="button" data-mbcp-bundle-minus aria-label="Λιγότερες άδειες">−</button><input type="range" min="5" max="50" step="1" value="5" name="mbcp_bundle_slots" aria-label="Αριθμός αδειών"><button type="button" data-mbcp-bundle-plus aria-label="Περισσότερες άδειες">＋</button></div>
			<div class="mbcp-bundle-scale" aria-hidden="true"><span>5</span><span>15</span><span>25</span><span>35</span><span>50</span></div>
			<footer><div><small>Ετήσιο σύνολο</small><strong data-mbcp-bundle-total><?php echo wp_kses_post( wc_price( 250 ) ); ?></strong></div><div><small>Ανά άδεια</small><strong data-mbcp-bundle-unit><?php echo wp_kses_post( wc_price( 50 ) ); ?></strong></div></footer>
			<p>5 άδειες €250, 10 άδειες €450, 15 άδειες €600, 20 άδειες €700 και από 21 έως 50 προστίθενται €30 ανά άδεια. <strong>Οι τιμές δεν περιλαμβάνουν ΦΠΑ.</strong></p>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	public static function validate_bundle_selection( bool $passed, int $product_id, int $quantity, int $variation_id = 0, array $variations = array() ): bool {
		$is_bundle = self::is_scalable_product( $product_id );
		$is_managed = $is_bundle || self::managed_product_slots( $product_id ) > 0;
		if ( ! $is_managed ) {
			return $passed;
		}
		$slots = $is_bundle ? self::normalize_bundle_size( absint( $_POST['mbcp_bundle_slots'] ?? 0 ) ) : self::managed_product_slots( $product_id );
		if ( $is_bundle && ! $slots ) {
			wc_add_notice( 'Επιλέξτε έγκυρο αριθμό αδειών.', 'error' );
			return false;
		}
		if ( is_user_logged_in() && self::active_package( get_current_user_id() ) ) {
			wc_add_notice( 'Έχετε ήδη ενεργό πακέτο. Η προσθήκη αδειών ή η αναβάθμιση γίνεται από το Panel Διαχείρισης, στην ενότητα Πακέτα και Χρέωση.', 'error' );
			return false;
		}
		return $passed;
	}

	public static function store_bundle_cart_data( array $data, int $product_id, int $variation_id ): array {
		if ( self::is_scalable_product( $product_id ) ) {
			$slots = self::normalize_bundle_size( absint( $_POST['mbcp_bundle_slots'] ?? 0 ) );
			if ( $slots ) {
				$data['mbcp_bundle_slots'] = $slots;
				$data['mbcp_bundle_key'] = wp_generate_uuid4();
			}
		}
		return $data;
	}

	public static function set_bundle_cart_price( WC_Cart $cart ): void {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		foreach ( $cart->get_cart() as $item ) {
			if ( 'yes' === ( $item['mbcp_renewal'] ?? '' ) && isset( $item['data'] ) ) {
				// Η τιμή ανανέωσης υπολογίζεται πάντα στον server από το τρέχον πακέτο.
				$item['data']->set_price( (float) self::renewal_context( get_current_user_id() )['price'] );
				continue;
			}
			$slots = self::normalize_bundle_size( absint( $item['mbcp_bundle_slots'] ?? 0 ) );
			if ( $slots && isset( $item['data'] ) ) {
				$item['data']->set_price( self::annual_price( $slots ) );
			}
		}
	}

	public static function display_bundle_cart_data( array $data, array $cart_item ): array {
		if ( 'yes' === ( $cart_item['mbcp_renewal'] ?? '' ) ) {
			$renewal_slots = absint( $cart_item['mbcp_renewal_slots'] ?? 0 );
			$data[] = array( 'key' => 'Ανανέωση πακέτου', 'value' => sprintf( '%d %s για ένα ακόμη έτος', $renewal_slots, 1 === $renewal_slots ? 'άδεια' : 'άδειες' ) );
			return $data;
		}
		$slots = absint( $cart_item['mbcp_bundle_slots'] ?? 0 );
		if ( $slots ) {
			$data[] = array( 'key' => 'Ετήσιες άδειες', 'value' => sprintf( '%d εταιρικές σελίδες', $slots ) );
		}
		return $data;
	}

	public static function store_bundle_order_data( WC_Order_Item_Product $item, string $cart_item_key, array $values, WC_Order $order ): void {
		if ( 'yes' === ( $values['mbcp_renewal'] ?? '' ) ) {
			$renewal_slots = absint( $values['mbcp_renewal_slots'] ?? 0 );
			$item->add_meta_data( $renewal_slots >= 5 ? '_mbcp_bundle_slots' : '_mbcp_renewal_slots', $renewal_slots, true );
			$item->add_meta_data( 'Ανανέωση πακέτου', sprintf( '%d %s', $renewal_slots, 1 === $renewal_slots ? 'άδεια' : 'άδειες' ), true );
			$order->update_meta_data( '_mbcp_package_renewal', 'yes' );
			return;
		}
		$slots = absint( $values['mbcp_bundle_slots'] ?? 0 );
		if ( $slots ) {
			$item->add_meta_data( '_mbcp_bundle_slots', $slots, true );
			$item->add_meta_data( 'Ετήσιες άδειες', sprintf( '%d εταιρικές σελίδες', $slots ), true );
		}
	}

	public static function bundle_sold_individually( bool $sold, WC_Product $product ): bool {
		return self::is_scalable_product( $product->get_id() ) || self::managed_product_slots( $product->get_id() ) > 0 ? true : $sold;
	}

	public static function bundle_price_html( string $price, WC_Product $product ): string {
		return self::is_scalable_product( $product->get_id() ) ? '<span class="mbcp-price-from">Από ' . wc_price( 250 ) . ' / έτος</span>' : $price;
	}

	public static function product_field(): void {
		if ( ! function_exists( 'woocommerce_wp_text_input' ) ) {
			return;
		}
		if ( function_exists( 'woocommerce_wp_select' ) ) {
			woocommerce_wp_select( array( 'id' => '_mbcp_package_role', 'label' => 'Ρόλος πακέτου MyBusiness', 'description' => 'Ορίζει ρητά πώς χρησιμοποιείται το προϊόν στο Panel Διαχείρισης.', 'desc_tip' => true, 'options' => array( '' => '— Χωρίς ειδικό ρόλο —', 'business_launch' => 'Business Launch · 1–4 άδειες', 'agency_pro' => 'Agency Pro · scalable 5–50 άδειες' ) ) );
		}
		woocommerce_wp_checkbox( array( 'id' => '_mbcp_scalable_bundle', 'label' => 'Agency Pro · scalable 5–50 αδειών', 'description' => 'Εμφανίζει slider 5–50 αδειών και ενεργοποιεί τις αναβαθμίσεις μέσα από το Panel Διαχείρισης.' ) );
		woocommerce_wp_text_input( array( 'id' => '_mbcp_company_slots', 'label' => 'Ετήσιες άδειες εταιρικών σελίδων', 'description' => 'Για σταθερά πακέτα. Στο scalable bundle προκύπτει από το slider.', 'desc_tip' => true, 'type' => 'number', 'custom_attributes' => array( 'min' => '0', 'step' => '1' ) ) );
		woocommerce_wp_text_input( array( 'id' => '_mbcp_access_days', 'label' => 'Διάρκεια πρόσβασης (ημέρες)', 'description' => 'Στο scalable bundle ορίζεται αυτόματα σε 365.', 'desc_tip' => true, 'type' => 'number', 'custom_attributes' => array( 'min' => '0', 'step' => '1' ) ) );
	}

	public static function save_product_field( int $product_id ): void {
		if ( ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}
		$scalable = ! empty( $_POST['_mbcp_scalable_bundle'] ) ? 'yes' : 'no';
		$role = sanitize_key( wp_unslash( $_POST['_mbcp_package_role'] ?? '' ) );
		if ( ! in_array( $role, array( '', 'business_launch', 'agency_pro' ), true ) ) {
			$role = '';
		}
		if ( 'agency_pro' === $role ) {
			$scalable = 'yes';
		} elseif ( 'business_launch' === $role ) {
			$scalable = 'no';
		}
		update_post_meta( $product_id, '_mbcp_package_role', $role );
		update_post_meta( $product_id, '_mbcp_scalable_bundle', $scalable );
		$slots = 'business_launch' === $role ? 1 : absint( $_POST['_mbcp_company_slots'] ?? 0 );
		update_post_meta( $product_id, '_mbcp_company_slots', 'yes' === $scalable ? 0 : $slots );
		update_post_meta( $product_id, '_mbcp_access_days', 'yes' === $scalable || $role ? 365 : absint( $_POST['_mbcp_access_days'] ?? 0 ) );
	}

	public static function grant_order_slots( int $order_id ): void {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->get_user_id() || $order->get_meta( '_mbcp_slots_granted', true ) ) {
			return;
		}
		if ( 'yes' === $order->get_meta( '_mbcp_bundle_upgrade', true ) ) {
			self::apply_paid_upgrade( $order );
			return;
		}
		$total = 0;
		$days = 0;
		$names = array();
		$bundle_size = 0;
		$bundle_product = 0;
		foreach ( $order->get_items() as $item ) {
			$product_id = $item->get_variation_id() ?: $item->get_product_id();
			$slots = absint( $item->get_meta( '_mbcp_bundle_slots', true ) );
			$renewal_slots = absint( $item->get_meta( '_mbcp_renewal_slots', true ) );
			if ( $renewal_slots ) {
				// Ανανέωση Business Launch 1–4 αδειών: μία γραμμή καλαθιού με το σύνολο των αδειών.
				$slots = $renewal_slots;
			} elseif ( $slots ) {
				$bundle_size = $slots;
				$bundle_product = $item->get_product_id();
			} else {
				$slots = absint( get_post_meta( $product_id, '_mbcp_company_slots', true ) );
				if ( ! $slots && $item->get_variation_id() ) {
					$slots = absint( get_post_meta( $item->get_product_id(), '_mbcp_company_slots', true ) );
				}
			}
			$total += $slots * max( 1, (int) $item->get_quantity() );
			if ( $slots ) {
				$names[] = $item->get_name();
				$days = max( $days, absint( get_post_meta( $product_id, '_mbcp_access_days', true ) ) );
			}
		}
		if ( $total < 1 ) {
			return;
		}
		if ( 'yes' === (string) $order->get_meta( '_mbcp_package_renewal', true ) ) {
			$days = max( $days, 365 );
		}
		$user_id = (int) $order->get_user_id();
		$user = get_user_by( 'id', $user_id );
		if ( $user ) {
			$user->add_role( 'mbcp_customer' );
		}
		$current_renewal = absint( get_user_meta( $user_id, '_mbcp_renewal_date', true ) );
		$is_renewal = function_exists( 'wcs_order_contains_renewal' ) && wcs_order_contains_renewal( $order );
		$new_period = $is_renewal || ( $current_renewal && $current_renewal < time() );
		if ( 'yes' === (string) $order->get_meta( '_mbcp_package_renewal', true ) && ! $new_period ) {
			self::apply_early_renewal( $order, $user_id, $total, $days, $current_renewal );
			return;
		}
		$current = absint( get_user_meta( $user_id, '_mbcp_company_credits', true ) );
		update_user_meta( $user_id, '_mbcp_company_credits', $new_period ? $total : $current + $total );
		if ( $new_period ) {
			update_user_meta( $user_id, '_mbcp_company_activations', 0 );
		}
		update_user_meta( $user_id, '_mbcp_license_period_started', time() );
		update_user_meta( $user_id, '_mbcp_package_started', time() );
		update_user_meta( $user_id, '_mbcp_package_name', implode( ', ', array_unique( $names ) ) );
		if ( $days ) {
			update_user_meta( $user_id, '_mbcp_renewal_date', max( time(), $current_renewal ) + $days * DAY_IN_SECONDS );
		}
		if ( $bundle_size ) {
			update_user_meta( $user_id, '_mbcp_bundle_size', $bundle_size );
			update_user_meta( $user_id, '_mbcp_bundle_annual_value', self::annual_price( $bundle_size ) );
			update_user_meta( $user_id, '_mbcp_bundle_product_id', $bundle_product );
			update_user_meta( $user_id, '_mbcp_package_name', self::package_name( $bundle_size ) . ' · ' . $bundle_size . ' άδειες' );
			update_user_meta( $user_id, '_mbcp_package_capacity', $bundle_size );
		} else {
			$capacity = self::package_capacity( $user_id );
			update_user_meta( $user_id, '_mbcp_package_capacity', $new_period ? $total : max( $total, $capacity ) );
			foreach ( $order->get_items() as $item ) {
				$product_id = $item->get_variation_id() ?: $item->get_product_id();
				if ( 1 === self::managed_product_slots( $product_id ) ) {
					update_user_meta( $user_id, '_mbcp_single_product_id', $item->get_product_id() );
					update_user_meta( $user_id, '_mbcp_single_annual_value', self::product_price( $item->get_product_id() ) );
				}
			}
		}
		$restored = 0;
		if ( $new_period ) {
			// Στη νέα ετήσια περίοδο κάθε εταιρεία που παραμένει online καταναλώνει άδεια της περιόδου.
			// Όσες είχαν φύγει στον κάδο λόγω λήξης επανέρχονται μέχρι να γεμίσουν οι άδειες.
			$active   = self::active_company_count( $user_id );
			$restored = MBCP_Lifecycle::restore_after_renewal( $user_id, max( 0, $total - $active ) );
			$active  += $restored;
			update_user_meta( $user_id, '_mbcp_company_credits', max( 0, $total - $active ) );
			update_user_meta( $user_id, '_mbcp_company_activations', $active );
		}
		$order->update_meta_data( '_mbcp_slots_granted', $total );
		delete_user_meta( $user_id, '_mbcp_pending_purchase_order' );
		$order->add_order_note( sprintf( 'MyBusiness: διατέθηκαν %d άδειες για την ετήσια περίοδο%s.', $total, $new_period ? ' (νέα περίοδος)' : '' ) );
		if ( $restored ) {
			$order->add_order_note( sprintf( 'MyBusiness: επανήλθαν αυτόματα %d εταιρείες από τον κάδο λήξης πακέτου.', $restored ) );
		}
		$order->save();
	}

	/**
	 * Ατομική κατανάλωση μίας άδειας: ένα UPDATE υπό όρο, ώστε ταυτόχρονα αιτήματα να
	 * μην μπορούν να καταναλώσουν την ίδια άδεια δύο φορές.
	 */
	public static function consume_credit( int $user_id ): bool {
		global $wpdb;
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->usermeta} SET meta_value = CAST(meta_value AS UNSIGNED) - 1 WHERE user_id = %d AND meta_key = %s AND CAST(meta_value AS UNSIGNED) > 0 LIMIT 1",
				$user_id,
				'_mbcp_company_credits'
			)
		);
		wp_cache_delete( $user_id, 'user_meta' );
		if ( 1 !== (int) $updated ) {
			return false;
		}
		update_user_meta( $user_id, '_mbcp_company_activations', absint( get_user_meta( $user_id, '_mbcp_company_activations', true ) ) + 1 );
		return true;
	}

	/** Επιστρέφει μια άδεια που καταναλώθηκε σε ενέργεια που τελικά απέτυχε. */
	public static function release_credit( int $user_id ): void {
		update_user_meta( $user_id, '_mbcp_company_credits', absint( get_user_meta( $user_id, '_mbcp_company_credits', true ) ) + 1 );
		update_user_meta( $user_id, '_mbcp_company_activations', max( 0, absint( get_user_meta( $user_id, '_mbcp_company_activations', true ) ) - 1 ) );
	}

	public static function active_company_count( int $user_id ): int {
		return count( get_posts( array( 'post_type' => 'mbcp_company', 'author' => $user_id, 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'posts_per_page' => -1, 'fields' => 'ids' ) ) );
	}

	public static function has_active_scalable_bundle( int $user_id ): bool {
		$size = self::package_capacity( $user_id );
		$renewal = absint( get_user_meta( $user_id, '_mbcp_renewal_date', true ) );
		return $size >= 5 && ( ! $renewal || $renewal > time() );
	}

	public static function upgrade_context( int $user_id ): array {
		$current = self::package_capacity( $user_id );
		$renewal = absint( get_user_meta( $user_id, '_mbcp_renewal_date', true ) );
		if ( ! function_exists( 'wc_get_product' ) ) {
			return array(
				'available'          => false,
				'woocommerce_ready' => false,
				'current'            => $current,
				'renewal'            => $renewal,
				'product_id'         => 0,
				'bundle_product_id'  => 0,
				'bundle_name'        => 'Agency Pro',
				'agency_ready'       => false,
				'single_product_id'  => 0,
				'single_name'        => 'Business Launch',
				'single_price'       => 0.0,
				'allowed'            => array(),
				'prices'             => array(),
				'next'               => max( 1, $current ),
				'current_price'      => 0.0,
				'pending_order'      => 0,
			);
		}
		$stored_bundle_id = absint( get_user_meta( $user_id, '_mbcp_bundle_product_id', true ) );
		$stored_single_id = absint( get_user_meta( $user_id, '_mbcp_single_product_id', true ) );
		$bundle_product_id = $stored_bundle_id && self::is_scalable_product( $stored_bundle_id ) ? $stored_bundle_id : self::find_product_id( 'bundle' );
		$single_product_id = $stored_single_id && 1 === self::managed_product_slots( $stored_single_id ) ? $stored_single_id : self::find_product_id( 'single' );
		$bundle_product = $bundle_product_id ? wc_get_product( $bundle_product_id ) : false;
		$single_product = $single_product_id ? wc_get_product( $single_product_id ) : false;
		$single_price = (float) get_user_meta( $user_id, '_mbcp_single_annual_value', true ) ?: self::product_price( $single_product_id );
		$allowed = self::allowed_bundle_sizes();
		if ( $current > 0 && $current < 4 ) {
			$allowed = array_merge( range( $current + 1, 4 ), $allowed );
		}
		$allowed = array_values( array_unique( array_filter( $allowed, static function ( int $size ) use ( $current, $single_product_id, $bundle_product_id ): bool {
			return $size > $current && $size <= 50 && ( $size < 5 ? (bool) $single_product_id : (bool) $bundle_product_id );
		} ) ) );
		sort( $allowed, SORT_NUMERIC );
		$prices = array();
		foreach ( $allowed as $size ) {
			$prices[ $size ] = self::package_price( $size, $single_price );
		}
		$current_price = (float) get_user_meta( $user_id, '_mbcp_bundle_annual_value', true );
		if ( $current < 5 || ! $current_price ) {
			$current_price = self::package_price( $current, $single_price );
		}
		$products_ready = $current_price > 0 && ! empty( $allowed );
		return array(
			'available' => $current > 0 && $current < 50 && $renewal > time() && $products_ready && ! empty( $allowed ),
			'woocommerce_ready' => true,
			'current' => $current,
			'renewal' => $renewal,
			'product_id' => $bundle_product_id,
			'bundle_product_id' => $bundle_product_id,
			'bundle_name' => 'Agency Pro',
			'agency_ready' => (bool) $bundle_product_id,
			'single_product_id' => $single_product_id,
			'single_name' => self::package_name( 1, $single_product ),
			'single_price' => $single_price,
			'allowed' => $allowed,
			'prices' => $prices,
			'next' => $allowed ? $allowed[0] : 50,
			'current_price' => $current_price,
			'pending_order' => absint( get_user_meta( $user_id, '_mbcp_pending_upgrade_order', true ) ),
		);
	}

	public static function calculate_upgrade( int $current, int $target, int $renewal, string $mode, float $current_price = 0.0, float $target_price = 0.0 ): float {
		$current_price = $current_price ?: self::annual_price( $current );
		$target_price = $target_price ?: self::annual_price( $target );
		if ( ! $current_price || ! $target_price || $target <= $current || $renewal <= time() ) {
			return 0.0;
		}
		$ratio = min( 1, max( 0, ( $renewal - time() ) / self::YEAR_SECONDS ) );
		$charge = 'restart' === $mode ? $target_price - $current_price * $ratio : ( $target_price - $current_price ) * $ratio;
		return round( max( 0, $charge ), function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2 );
	}

	public static function start_bundle_upgrade(): void {
		if ( ! function_exists( 'wc_create_order' ) ) {
			throw new RuntimeException( 'Το WooCommerce δεν είναι διαθέσιμο.' );
		}
		$user_id = get_current_user_id();
		$context = self::upgrade_context( $user_id );
		if ( ! $context['available'] ) {
			throw new RuntimeException( 'Δεν υπάρχει ενεργό πακέτο διαθέσιμο για προσθήκη αδειών ή αναβάθμιση.' );
		}
		$target = absint( $_POST['bundle_target'] ?? 0 );
		$mode = sanitize_key( wp_unslash( $_POST['upgrade_mode'] ?? 'prorated' ) );
		$coupon_code = sanitize_text_field( wp_unslash( $_POST['coupon_code'] ?? '' ) );
		$coupon = '' !== trim( $coupon_code ) ? self::upgrade_coupon( $coupon_code ) : null;
		$built = self::build_upgrade_order( $user_id, $context, $target, $mode );
		$pending_id = absint( $context['pending_order'] );
		if ( $pending_id ) {
			$pending = wc_get_order( $pending_id );
			if ( $pending && $pending->needs_payment() ) {
				$same_choice = $target === absint( $pending->get_meta( '_mbcp_upgrade_to', true ) ) && $mode === (string) $pending->get_meta( '_mbcp_upgrade_mode', true ) && ( $coupon ? $coupon->get_code() : '' ) === (string) $pending->get_meta( '_mbcp_upgrade_coupon_code', true );
				if ( $same_choice ) {
					wp_safe_redirect( $pending->get_checkout_payment_url() );
					exit;
				}
				$pending->update_status( 'cancelled', 'Αντικαταστάθηκε από νέα επιλογή αναβάθμισης στο Panel Διαχείρισης.' );
			}
			delete_user_meta( $user_id, '_mbcp_pending_upgrade_order' );
		}
		/** @var WC_Order $order */
		$order = $built['order'];
		$order->update_meta_data( '_mbcp_bundle_upgrade', 'yes' );
		$order->update_meta_data( '_mbcp_upgrade_from', $context['current'] );
		$order->update_meta_data( '_mbcp_upgrade_to', $target );
		$order->update_meta_data( '_mbcp_upgrade_mode', $mode );
		$order->update_meta_data( '_mbcp_upgrade_renewal_before', $context['renewal'] );
		$order->update_meta_data( '_mbcp_upgrade_product_id', $built['product_id'] );
		$order->update_meta_data( '_mbcp_upgrade_target_annual_value', $built['target_price'] );
		$order->update_meta_data( '_mbcp_upgrade_charge', $built['charge'] );
		$order->update_meta_data( '_mbcp_upgrade_plan', $target >= 5 ? 'agency_pro' : 'business_launch' );
		$order->calculate_totals( true );
		$order->save();
		if ( ! $order->get_id() ) {
			throw new RuntimeException( 'Δεν ήταν δυνατή η δημιουργία της παραγγελίας.' );
		}
		if ( $coupon ) {
			$applied = $order->apply_coupon( $coupon );
			if ( is_wp_error( $applied ) ) {
				$order->delete( true );
				throw new RuntimeException( self::coupon_error( $applied ) );
			}
			$order->update_meta_data( '_mbcp_upgrade_coupon_code', $coupon->get_code() );
			$order->update_meta_data( '_mbcp_upgrade_discount', (float) $order->get_discount_total() );
			$order->add_order_note( sprintf( 'MyBusiness: εφαρμόστηκε το κουπόνι «%s» στην αναβάθμιση από το Panel.', $coupon->get_code() ) );
			$order->save();
		}
		update_user_meta( $user_id, '_mbcp_pending_upgrade_order', $order->get_id() );
		if ( (float) $order->get_total() <= 0 ) {
			// Κουπόνι 100%: δεν υπάρχει τίποτα να πληρωθεί, η αναβάθμιση ολοκληρώνεται αμέσως.
			$order->set_payment_method_title( 'Κουπόνι έκπτωσης' );
			$order->payment_complete();
			MBCP_Dashboard::redirect_with_notice( sprintf( 'Η αναβάθμιση σε %d άδειες ολοκληρώθηκε με το κουπόνι «%s», χωρίς χρέωση.', $target, $coupon ? $coupon->get_code() : '' ), 'success', 0, 'account' );
		}
		wp_safe_redirect( $order->get_checkout_payment_url() );
		exit;
	}

	/**
	 * 4.11.11: πεδία τιμολόγησης όπως τα ορίζει το WooCommerce (συμπεριλαμβάνονται πεδία που προσθέτουν
	 * plugins τιμολόγησης μέσω του φίλτρου woocommerce_billing_fields, π.χ. ΑΦΜ ή ΔΟΥ).
	 */
	public static function billing_available(): bool {
		return function_exists( 'WC' ) && WC() && isset( WC()->countries ) && class_exists( 'WC_Customer' );
	}

	public static function billing_country( int $user_id, string $requested = '' ): string {
		$allowed = array_keys( WC()->countries->get_allowed_countries() );
		foreach ( array( $requested, (string) get_user_meta( $user_id, 'billing_country', true ), (string) WC()->countries->get_base_country() ) as $country ) {
			$country = strtoupper( sanitize_text_field( $country ) );
			if ( $country && ( ! $allowed || in_array( $country, $allowed, true ) ) ) {
				return $country;
			}
		}
		return $allowed[0] ?? 'GR';
	}

	public static function billing_fields( string $country ): array {
		$fields = WC()->countries->get_address_fields( $country, 'billing_' );
		$fields = array_filter( is_array( $fields ) ? $fields : array(), static fn( $field ): bool => is_array( $field ) && 'hidden' !== ( $field['type'] ?? 'text' ) );
		uasort( $fields, static fn( array $a, array $b ): int => (int) ( $a['priority'] ?? 100 ) <=> (int) ( $b['priority'] ?? 100 ) );
		return $fields;
	}

	public static function billing_value( int $user_id, string $key ): string {
		$value = (string) get_user_meta( $user_id, $key, true );
		if ( '' !== $value ) {
			return $value;
		}
		$user = get_user_by( 'id', $user_id );
		$fallbacks = array( 'billing_first_name' => $user ? $user->first_name : '', 'billing_last_name' => $user ? $user->last_name : '', 'billing_email' => $user ? $user->user_email : '', 'billing_phone' => (string) get_user_meta( $user_id, '_mbcp_phone', true ) );
		return (string) ( $fallbacks[ $key ] ?? '' );
	}

	/** Διαβάζει και ελέγχει τα πεδία τιμολόγησης από τη φόρμα προφίλ. Πετά RuntimeException πριν αποθηκευτεί οτιδήποτε. */
	public static function billing_from_request( int $user_id ): array {
		$country = self::billing_country( $user_id, (string) wp_unslash( $_POST['billing_country'] ?? '' ) );
		$fields  = self::billing_fields( $country );
		$values  = array();
		$errors  = array();
		foreach ( $fields as $key => $field ) {
			$type  = (string) ( $field['type'] ?? 'text' );
			$label = wp_strip_all_tags( (string) ( $field['label'] ?? $key ) );
			$raw   = wp_unslash( $_POST[ $key ] ?? '' );
			$value = 'textarea' === $type ? sanitize_textarea_field( (string) $raw ) : trim( sanitize_text_field( (string) $raw ) );
			if ( 'checkbox' === $type ) {
				$value = $value ? '1' : '';
			}
			if ( 'billing_country' === $key ) {
				$value = $country;
			}
			if ( 'state' === $type ) {
				$states = WC()->countries->get_states( $country );
				if ( is_array( $states ) && ! $states ) {
					$value = '';
				} elseif ( is_array( $states ) && '' !== $value && ! isset( $states[ $value ] ) ) {
					$match = array_search( $value, $states, true );
					$value = false !== $match ? (string) $match : '';
					if ( '' === $value ) {
						$errors[] = sprintf( 'Επιλέξτε έγκυρη τιμή στο πεδίο «%s».', $label );
					}
				}
				if ( is_array( $states ) && ! $states ) {
					$field['required'] = false;
				}
			}
			if ( in_array( $type, array( 'select', 'radio' ), true ) && '' !== $value && ! array_key_exists( $value, (array) ( $field['options'] ?? array() ) ) ) {
				$errors[] = sprintf( 'Επιλέξτε έγκυρη τιμή στο πεδίο «%s».', $label );
			}
			if ( ! empty( $field['required'] ) && '' === $value ) {
				$errors[] = sprintf( 'Συμπληρώστε το πεδίο «%s».', $label );
			}
			if ( '' !== $value ) {
				$validate = (array) ( $field['validate'] ?? array() );
				if ( ( 'email' === $type || in_array( 'email', $validate, true ) ) && ! is_email( $value ) ) {
					$errors[] = sprintf( 'Το πεδίο «%s» δεν περιέχει έγκυρο email.', $label );
				}
				if ( ( 'tel' === $type || in_array( 'phone', $validate, true ) ) && class_exists( 'WC_Validation' ) && ! WC_Validation::is_phone( $value ) ) {
					$errors[] = sprintf( 'Το πεδίο «%s» δεν περιέχει έγκυρο τηλέφωνο.', $label );
				}
				if ( in_array( 'postcode', $validate, true ) && class_exists( 'WC_Validation' ) ) {
					$value = function_exists( 'wc_format_postcode' ) ? wc_format_postcode( $value, $country ) : $value;
					if ( ! WC_Validation::is_postcode( $value, $country ) ) {
						$errors[] = sprintf( 'Ο ταχυδρομικός κώδικας στο πεδίο «%s» δεν είναι έγκυρος.', $label );
					}
				}
			}
			if ( mb_strlen( $value ) > 500 ) {
				$errors[] = sprintf( 'Το πεδίο «%s» είναι πολύ μεγάλο.', $label );
			}
			$values[ $key ] = $value;
		}
		if ( $errors ) {
			throw new RuntimeException( 'Τα στοιχεία τιμολόγησης δεν αποθηκεύτηκαν. ' . implode( ' ', array_unique( $errors ) ) );
		}
		return $values;
	}

	public static function save_billing( int $user_id, array $values ): void {
		if ( ! $values ) {
			return;
		}
		$customer = new WC_Customer( $user_id );
		foreach ( $values as $key => $value ) {
			$setter = 'set_' . $key;
			if ( method_exists( $customer, $setter ) ) {
				$customer->{$setter}( $value );
			} else {
				$customer->update_meta_data( $key, $value );
			}
		}
		$customer->save();
	}

	/** Φόρμα τιμολόγησης για το προφίλ του Panel. */
	public static function billing_form_html( int $user_id ): string {
		if ( ! self::billing_available() ) {
			return '';
		}
		$country = self::billing_country( $user_id );
		$states  = array();
		foreach ( array_keys( WC()->countries->get_allowed_countries() ) as $allowed_country ) {
			$country_states = WC()->countries->get_states( $allowed_country );
			$states[ $allowed_country ] = is_array( $country_states ) ? $country_states : null;
		}
		ob_start();
		?>
		<section class="mbcp-billing-fields" data-mbcp-billing data-states="<?php echo esc_attr( (string) wp_json_encode( $states ) ); ?>">
			<header><h2>Στοιχεία τιμολόγησης</h2><p>Δείτε και επεξεργαστείτε τα στοιχεία τιμολόγησής σας για παραγγελίες και ανανεώσεις.</p></header>
			<div class="mbcp-billing-grid">
				<?php foreach ( self::billing_fields( $country ) as $key => $field ) :
					$type     = (string) ( $field['type'] ?? 'text' );
					$label    = wp_strip_all_tags( (string) ( $field['label'] ?? '' ) );
					$required = ! empty( $field['required'] );
					$value    = 'billing_country' === $key ? $country : self::billing_value( $user_id, $key );
					$classes  = (array) ( $field['class'] ?? array() );
					$wide     = in_array( 'form-row-wide', $classes, true ) || in_array( $type, array( 'textarea', 'checkbox' ), true ) || ! array_intersect( array( 'form-row-first', 'form-row-last' ), $classes );
					$id       = 'mbcp-' . str_replace( '_', '-', $key );
					$attrs    = ' id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '"' . ( $required ? ' required' : '' ) . ( ! empty( $field['autocomplete'] ) ? ' autocomplete="' . esc_attr( (string) $field['autocomplete'] ) . '"' : '' ) . ( ! empty( $field['placeholder'] ) ? ' placeholder="' . esc_attr( wp_strip_all_tags( (string) $field['placeholder'] ) ) . '"' : '' );
					$state_list = 'state' === $type ? WC()->countries->get_states( $country ) : null;
					if ( 'state' === $type && is_array( $state_list ) && ! $state_list ) {
						$type = 'state-none';
					}
					?>
					<div class="mbcp-field <?php echo $wide ? 'mbcp-span-2' : ''; ?>" data-mbcp-billing-field="<?php echo esc_attr( $key ); ?>" <?php echo 'state-none' === $type ? 'hidden' : ''; ?>>
						<?php if ( 'checkbox' === $type ) : ?>
							<label class="mbcp-billing-check"><input type="checkbox" value="1"<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?> <?php checked( $value, '1' ); ?>><span><?php echo esc_html( $label ); ?><?php echo $required ? ' *' : ''; ?></span></label>
						<?php else : ?>
							<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?><?php echo $required ? ' *' : ''; ?></label>
							<?php if ( 'country' === $type ) : ?>
								<select<?php echo $attrs; // phpcs:ignore ?> data-mbcp-billing-country><?php foreach ( WC()->countries->get_allowed_countries() as $code => $name ) : ?><option value="<?php echo esc_attr( $code ); ?>" <?php selected( $value, $code ); ?>><?php echo esc_html( wp_strip_all_tags( (string) $name ) ); ?></option><?php endforeach; ?></select>
							<?php elseif ( 'state' === $type || 'state-none' === $type ) : ?>
								<?php if ( is_array( $state_list ) && $state_list ) : ?>
									<select<?php echo $attrs; // phpcs:ignore ?> data-mbcp-billing-state><option value="">Επιλέξτε…</option><?php foreach ( $state_list as $code => $name ) : ?><option value="<?php echo esc_attr( $code ); ?>" <?php selected( $value, (string) $code ); ?>><?php echo esc_html( wp_strip_all_tags( (string) $name ) ); ?></option><?php endforeach; ?></select>
								<?php else : ?>
									<input type="text" value="<?php echo esc_attr( $value ); ?>"<?php echo 'state-none' === $type ? ' id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '"' : $attrs; // phpcs:ignore ?> data-mbcp-billing-state>
								<?php endif; ?>
							<?php elseif ( in_array( $type, array( 'select', 'radio' ), true ) ) : ?>
								<select<?php echo $attrs; // phpcs:ignore ?>><?php foreach ( (array) ( $field['options'] ?? array() ) as $code => $name ) : ?><option value="<?php echo esc_attr( (string) $code ); ?>" <?php selected( $value, (string) $code ); ?>><?php echo esc_html( wp_strip_all_tags( (string) $name ) ); ?></option><?php endforeach; ?></select>
							<?php elseif ( 'textarea' === $type ) : ?>
								<textarea rows="3"<?php echo $attrs; // phpcs:ignore ?>><?php echo esc_textarea( $value ); ?></textarea>
							<?php else : ?>
								<input type="<?php echo esc_attr( in_array( $type, array( 'email', 'tel', 'number' ), true ) ? $type : 'text' ); ?>" value="<?php echo esc_attr( $value ); ?>"<?php echo $attrs; // phpcs:ignore ?>>
							<?php endif; ?>
						<?php endif; ?>
						<?php if ( ! empty( $field['description'] ) ) : ?><small><?php echo esc_html( wp_strip_all_tags( (string) $field['description'] ) ); ?></small><?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/** Αντιγράφει στην παραγγελία τα πρόσθετα πεδία τιμολόγησης (π.χ. ΑΦΜ), όπως κάνει το checkout του WooCommerce. */
	private static function apply_billing_extras( $order, int $user_id ): void {
		if ( ! self::billing_available() ) {
			return;
		}
		foreach ( array_keys( self::billing_fields( self::billing_country( $user_id ) ) ) as $key ) {
			if ( method_exists( $order, 'set_' . $key ) ) {
				continue;
			}
			$value = (string) get_user_meta( $user_id, $key, true );
			if ( '' !== $value ) {
				$order->update_meta_data( '_' . $key, $value );
			}
		}
	}

	private static function customer_address( int $user_id ): array {
		$user = get_user_by( 'id', $user_id );
		return array( 'first_name' => (string) get_user_meta( $user_id, 'billing_first_name', true ) ?: (string) $user->first_name, 'last_name' => (string) get_user_meta( $user_id, 'billing_last_name', true ) ?: (string) $user->last_name, 'company' => (string) get_user_meta( $user_id, 'billing_company', true ), 'email' => (string) get_user_meta( $user_id, 'billing_email', true ) ?: (string) $user->user_email, 'phone' => (string) get_user_meta( $user_id, 'billing_phone', true ), 'address_1' => (string) get_user_meta( $user_id, 'billing_address_1', true ), 'address_2' => (string) get_user_meta( $user_id, 'billing_address_2', true ), 'city' => (string) get_user_meta( $user_id, 'billing_city', true ), 'state' => (string) get_user_meta( $user_id, 'billing_state', true ), 'postcode' => (string) get_user_meta( $user_id, 'billing_postcode', true ), 'country' => (string) get_user_meta( $user_id, 'billing_country', true ) );
	}

	public static function purchase_context( int $user_id ): array {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return array( 'available' => false, 'single_id' => 0, 'single_name' => 'Business Launch', 'single_price' => 0.0, 'bundle_id' => 0, 'bundle_name' => 'Agency Pro', 'bundle_prices' => array() );
		}
		$single_id = self::find_product_id( 'single' );
		$bundle_id = self::find_product_id( 'bundle' );
		$single = $single_id ? wc_get_product( $single_id ) : false;
		$bundle = $bundle_id ? wc_get_product( $bundle_id ) : false;
		return array(
			'available' => function_exists( 'wc_create_order' ) && ! self::active_package( $user_id ) && ( $single || $bundle ),
			'single_id' => $single_id,
			'single_name' => $single ? $single->get_name() : 'Business Launch',
			'single_price' => $single ? self::product_price( $single_id ) : 0.0,
			'bundle_id' => $bundle_id,
			'bundle_name' => 'Agency Pro',
			'bundle_prices' => array_combine( self::allowed_bundle_sizes(), array_map( array( __CLASS__, 'annual_price' ), self::allowed_bundle_sizes() ) ),
		);
	}

	public static function checkout_session_context(): array {
		$checkout_url = function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '';
		$checkout_host = strtolower( (string) wp_parse_url( $checkout_url, PHP_URL_HOST ) );
		$site_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		return array(
			'ready' => is_user_logged_in() && $checkout_url && $checkout_host === $site_host,
			'checkout_url' => $checkout_url,
			'same_host' => $checkout_host && $checkout_host === $site_host,
		);
	}

	public static function start_package_purchase(): void {
		if ( ! function_exists( 'wc_create_order' ) || ! is_user_logged_in() ) {
			throw new RuntimeException( 'Το WooCommerce δεν είναι διαθέσιμο ή η συνεδρία σας έχει λήξει.' );
		}
		$user_id = get_current_user_id();
		if ( self::active_package( $user_id ) ) {
			throw new RuntimeException( 'Υπάρχει ήδη ενεργό πακέτο. Χρησιμοποιήστε την επιλογή αναβάθμισης.' );
		}
		$context = self::purchase_context( $user_id );
		$kind = sanitize_key( wp_unslash( $_POST['package_kind'] ?? 'single' ) );
		$slots = 'bundle' === $kind ? self::normalize_bundle_size( absint( $_POST['package_slots'] ?? 5 ) ) : 1;
		$product_id = 'bundle' === $kind ? absint( $context['bundle_id'] ) : absint( $context['single_id'] );
		$product = $product_id ? wc_get_product( $product_id ) : false;
		$price = 'bundle' === $kind ? self::annual_price( $slots ) : self::product_price( $product_id );
		if ( ! $product || ! $slots || $price <= 0 ) {
			throw new RuntimeException( 'Το επιλεγμένο πακέτο δεν είναι διαθέσιμο για αγορά.' );
		}
		$pending_id = absint( get_user_meta( $user_id, '_mbcp_pending_purchase_order', true ) );
		if ( $pending_id ) {
			$pending = wc_get_order( $pending_id );
			if ( $pending && $pending->needs_payment() ) {
				$pending->update_status( 'cancelled', 'Αντικαταστάθηκε από νέα επιλογή αγοράς στο Panel Διαχείρισης.' );
			}
		}
		$order = wc_create_order( array( 'customer_id' => $user_id, 'created_via' => 'mbcp_panel_purchase' ) );
		if ( is_wp_error( $order ) ) {
			throw new RuntimeException( 'Δεν ήταν δυνατή η δημιουργία της παραγγελίας.' );
		}
		$item = new WC_Order_Item_Product();
		$item->set_product( $product );
		$item->set_name( 'bundle' === $kind ? sprintf( '%s · %d άδειες', $product->get_name(), $slots ) : $product->get_name() );
		$item->set_quantity( 1 );
		$item->set_subtotal( $price );
		$item->set_total( $price );
		if ( 'bundle' === $kind ) {
			$item->add_meta_data( '_mbcp_bundle_slots', $slots, true );
			$item->add_meta_data( 'Ετήσιες άδειες', sprintf( '%d εταιρικές σελίδες', $slots ), true );
		}
		$order->add_item( $item );
		$order->set_address( self::customer_address( $user_id ), 'billing' );
		self::apply_billing_extras( $order, $user_id );
		$order->update_meta_data( '_mbcp_panel_purchase', 'yes' );
		$order->calculate_totals( true );
		$order->save();
		update_user_meta( $user_id, '_mbcp_pending_purchase_order', $order->get_id() );
		wp_safe_redirect( $order->get_checkout_payment_url() );
		exit;
	}

	private static function apply_paid_upgrade( WC_Order $order ): void {
		$user_id = (int) $order->get_user_id();
		$current = absint( $order->get_meta( '_mbcp_upgrade_from', true ) );
		$target = absint( $order->get_meta( '_mbcp_upgrade_to', true ) );
		$mode = (string) $order->get_meta( '_mbcp_upgrade_mode', true );
		$renewal = absint( $order->get_meta( '_mbcp_upgrade_renewal_before', true ) );
		$product_id = absint( $order->get_meta( '_mbcp_upgrade_product_id', true ) );
		if ( ! $user_id || $target < 2 || $target > 50 || $target <= $current ) {
			return;
		}
		if ( 'restart' === $mode ) {
			$active = count( get_posts( array( 'post_type' => 'mbcp_company', 'author' => $user_id, 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => -1, 'fields' => 'ids' ) ) );
			update_user_meta( $user_id, '_mbcp_company_credits', max( 0, $target - $active ) );
			update_user_meta( $user_id, '_mbcp_company_activations', $active );
			update_user_meta( $user_id, '_mbcp_license_period_started', time() );
			update_user_meta( $user_id, '_mbcp_package_started', time() );
			update_user_meta( $user_id, '_mbcp_renewal_date', time() + self::YEAR_SECONDS );
		} else {
			$credits = absint( get_user_meta( $user_id, '_mbcp_company_credits', true ) );
			update_user_meta( $user_id, '_mbcp_company_credits', $credits + ( $target - $current ) );
			update_user_meta( $user_id, '_mbcp_renewal_date', $renewal );
		}
		$product = wc_get_product( $product_id );
		$target_annual_value = (float) $order->get_meta( '_mbcp_upgrade_target_annual_value', true );
		update_user_meta( $user_id, '_mbcp_package_capacity', $target );
		update_user_meta( $user_id, '_mbcp_bundle_annual_value', $target_annual_value ?: self::annual_price( $target ) );
		if ( $target >= 5 ) {
			update_user_meta( $user_id, '_mbcp_bundle_size', $target );
			update_user_meta( $user_id, '_mbcp_bundle_product_id', absint( $order->get_meta( '_mbcp_upgrade_product_id', true ) ) );
		} else {
			delete_user_meta( $user_id, '_mbcp_bundle_size' );
		}
		update_user_meta( $user_id, '_mbcp_package_name', self::package_name( $target, $product ) . ' · ' . $target . ' άδειες' );
		delete_user_meta( $user_id, '_mbcp_pending_upgrade_order' );
		$order->update_meta_data( '_mbcp_slots_granted', $target - $current );
		$order->add_order_note( sprintf( 'MyBusiness: αναβάθμιση από %d σε %d άδειες (%s).', $current, $target, 'restart' === $mode ? 'νέα ετήσια περίοδος' : 'αναλογική χρέωση' ) );
		$order->save();
	}

	public static function clear_pending_upgrade( int $order_id ): void {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
		if ( $order && 'yes' === $order->get_meta( '_mbcp_bundle_upgrade', true ) ) {
			delete_user_meta( (int) $order->get_user_id(), '_mbcp_pending_upgrade_order' );
		}
		if ( $order && 'yes' === $order->get_meta( '_mbcp_panel_purchase', true ) ) {
			delete_user_meta( (int) $order->get_user_id(), '_mbcp_pending_purchase_order' );
		}

	}

	/**
	 * Ανανέωση πριν από τη λήξη: η νέα ετήσια περίοδος ξεκινά από την τρέχουσα ημερομηνία
	 * ανανέωσης. Άδειες, ενεργοποιήσεις και εταιρείες μένουν ως έχουν.
	 */
	private static function apply_early_renewal( WC_Order $order, int $user_id, int $total, int $days, int $current_renewal ): void {
		$days = $days ?: 365;
		$new_renewal = max( time(), $current_renewal ) + $days * DAY_IN_SECONDS;
		$order->update_meta_data( '_mbcp_renewal_before', $current_renewal );
		update_user_meta( $user_id, '_mbcp_renewal_date', $new_renewal );
		$order->update_meta_data( '_mbcp_slots_granted', $total );
		$order->add_order_note( sprintf( 'MyBusiness: πρόωρη ανανέωση %d αδειών· νέα λήξη %s.', $total, wp_date( 'd/m/Y', $new_renewal ) ) );
		$order->save();
	}

	/** Ανανέωση του τρέχοντος πακέτου με το ίδιο πλήθος αδειών. */
	public static function renewal_context( int $user_id ): array {
		$empty = array( 'available' => false, 'capacity' => 0, 'price' => 0.0, 'product_id' => 0, 'kind' => '', 'renewal' => 0, 'new_renewal' => 0, 'in_cart' => false );
		if ( ! function_exists( 'wc_get_product' ) || MBCP_Demo::is_demo_user( $user_id ) || user_can( $user_id, 'manage_options' ) ) {
			return $empty;
		}
		$capacity = absint( self::license_snapshot( $user_id )['capacity'] ?? 0 );
		if ( $capacity < 1 ) {
			return $empty;
		}
		$renewal = absint( get_user_meta( $user_id, '_mbcp_renewal_date', true ) );
		if ( $capacity >= 5 ) {
			$stored     = absint( get_user_meta( $user_id, '_mbcp_bundle_product_id', true ) );
			$product_id = $stored && self::is_scalable_product( $stored ) ? $stored : self::find_product_id( 'bundle' );
			$price      = self::annual_price( min( 50, $capacity ) );
			$kind       = 'bundle';
		} else {
			$stored     = absint( get_user_meta( $user_id, '_mbcp_single_product_id', true ) );
			$product_id = $stored && 1 === self::managed_product_slots( $stored ) ? $stored : self::find_product_id( 'single' );
			$single     = (float) get_user_meta( $user_id, '_mbcp_single_annual_value', true ) ?: self::product_price( $product_id );
			$price      = self::package_price( $capacity, $single );
			$kind       = 'single';
		}
		return array(
			'available'     => $product_id && $price > 0,
			'capacity'      => $capacity,
			'price'         => $price,
			'product_id'    => $product_id,
			'kind'          => $kind,
			'renewal'       => $renewal,
			'new_renewal'   => max( time(), $renewal ) + YEAR_IN_SECONDS,
			'in_cart'       => self::renewal_in_cart(),
		);
	}

	/** Το Panel ελέγχει το καλάθι όταν ο χρήστης επιστρέφει στην καρτέλα, ώστε το κουμπί να μένει σωστό. */
	public static function ajax_renewal_state(): void {
		check_ajax_referer( 'mbcp_notifications', 'nonce' );
		wp_send_json_success( array( 'inCart' => self::renewal_in_cart() ) );
	}

	/** Το καλάθι της τρέχουσας συνεδρίας περιέχει ήδη ανανέωση πακέτου; */
	public static function renewal_in_cart(): bool {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( 'yes' === ( $item['mbcp_renewal'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Προσθέτει την ανανέωση στο καλάθι του WooCommerce και οδηγεί στη σελίδα καλαθιού,
	 * όπως μια κανονική αγορά. Η τιμή και οι άδειες επανυπολογίζονται στον server.
	 */
	public static function start_package_renewal(): void {
		if ( ! function_exists( 'WC' ) || ! function_exists( 'wc_get_cart_url' ) ) {
			throw new RuntimeException( 'Το WooCommerce δεν είναι διαθέσιμο.' );
		}
		$user_id = get_current_user_id();
		$context = self::renewal_context( $user_id );
		if ( ! $context['available'] ) {
			throw new RuntimeException( 'Η ανανέωση του πακέτου δεν είναι διαθέσιμη. Επικοινωνήστε με την υποστήριξη.' );
		}
		if ( function_exists( 'wc_load_cart' ) && ! WC()->cart ) {
			wc_load_cart();
		}
		$cart = WC()->cart;
		if ( ! $cart ) {
			throw new RuntimeException( 'Το καλάθι δεν είναι διαθέσιμο. Δοκιμάστε ξανά.' );
		}
		foreach ( $cart->get_cart() as $cart_key => $item ) {
			if ( 'yes' === ( $item['mbcp_renewal'] ?? '' ) ) {
				$cart->remove_cart_item( $cart_key );
			}
		}
		try {
			$added = $cart->add_to_cart( (int) $context['product_id'], 1, 0, array(), array( 'mbcp_renewal' => 'yes', 'mbcp_renewal_slots' => (int) $context['capacity'] ) );
		} catch ( Exception $e ) {
			$added = false;
		}
		if ( ! $added ) {
			throw new RuntimeException( 'Η ανανέωση δεν προστέθηκε στο καλάθι. Δοκιμάστε ξανά ή επικοινωνήστε με την υποστήριξη.' );
		}
		if ( function_exists( 'wc_clear_notices' ) ) {
			wc_clear_notices();
		}
		wp_safe_redirect( wc_get_cart_url() );
		exit;
	}

	/** Πιθανές αιτίες αιτήματος επιστροφής χρημάτων. */
	public static function refund_reasons(): array {
		return array(
			'not_needed' => 'Η υπηρεσία δεν καλύπτει τις ανάγκες μου',
			'wrong_plan' => 'Αγόρασα λάθος πακέτο ή κατά λάθος',
			'technical'  => 'Αντιμετώπισα τεχνικά προβλήματα',
			'other'      => 'Άλλος λόγος',
		);
	}

	public static function refund_window_days(): int {
		return min( 365, absint( MBCP_Plugin::setting( 'refund_window_days', 14 ) ) );
	}

	/** Η πιο πρόσφατη πληρωμένη παραγγελία MyBusiness, αν είναι ακόμη μέσα στο παράθυρο επιστροφής. */
	public static function refund_context( int $user_id ): array {
		$context = array( 'available' => false, 'requested' => false, 'window' => self::refund_window_days(), 'order' => null, 'deadline' => 0 );
		if ( ! $context['window'] || ! function_exists( 'wc_get_orders' ) || MBCP_Demo::is_demo_user( $user_id ) || user_can( $user_id, 'manage_options' ) ) {
			return $context;
		}
		$orders = wc_get_orders(
			array(
				'customer_id' => $user_id,
				'status'      => function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array( 'processing', 'completed' ),
				'limit'       => 20,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);
		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order || ! $order->get_meta( '_mbcp_slots_granted', true ) ) {
				continue;
			}
			$paid     = $order->get_date_paid() ?: $order->get_date_created();
			$deadline = $paid ? $paid->getTimestamp() + $context['window'] * DAY_IN_SECONDS : 0;
			$context['order']     = $order;
			$context['deadline']  = $deadline;
			$context['requested'] = (bool) $order->get_meta( '_mbcp_refund_requested_at', true );
			$context['available'] = $deadline >= time() && ! $context['requested'];
			break;
		}
		return $context;
	}

	/** Τα στοιχεία χρήστη και παραγγελίας που μπαίνουν αυτόματα στο αίτημα. */
	public static function refund_details( int $user_id, WC_Order $order ): array {
		$user  = get_user_by( 'id', $user_id );
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = $item->get_name() . ( $item->get_quantity() > 1 ? ' × ' . $item->get_quantity() : '' );
		}
		$paid  = $order->get_date_paid() ?: $order->get_date_created();
		$name  = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) ?: ( $user ? $user->display_name : '' );
		$total = html_entity_decode( wp_strip_all_tags( wc_price( (float) $order->get_total(), array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' );
		$plan  = self::license_snapshot( $user_id );
		return array(
			'Ονοματεπώνυμο'      => $name,
			'Email'              => $user ? $user->user_email : $order->get_billing_email(),
			'Τηλέφωνο'           => $order->get_billing_phone() ?: (string) get_user_meta( $user_id, '_mbcp_phone', true ),
			'Username'           => $user ? $user->user_login : '',
			'ID χρήστη'          => (string) $user_id,
			'Παραγγελία'         => '#' . $order->get_order_number(),
			'Ημερομηνία πληρωμής' => $paid ? wp_date( 'd/m/Y H:i', $paid->getTimestamp() ) : '—',
			'Προϊόντα'           => implode( ', ', $items ),
			'Σύνολο'             => $total,
			'Τρόπος πληρωμής'    => $order->get_payment_method_title() ?: '—',
			'Πακέτο'             => (string) ( $plan['name'] ?? '' ),
			'Εταιρικές σελίδες'  => (string) self::active_company_count( $user_id ),
		);
	}

	public static function submit_refund_request(): void {
		$user_id = get_current_user_id();
		$context = self::refund_context( $user_id );
		$order   = $context['order'];
		if ( ! $order || absint( $_POST['refund_order_id'] ?? 0 ) !== (int) $order->get_id() ) {
			throw new RuntimeException( 'Η παραγγελία δεν είναι διαθέσιμη για αίτημα επιστροφής.' );
		}
		if ( $context['requested'] ) {
			throw new RuntimeException( 'Έχετε ήδη υποβάλει αίτημα επιστροφής για αυτή την παραγγελία.' );
		}
		if ( ! $context['available'] ) {
			throw new RuntimeException( sprintf( 'Το αίτημα επιστροφής υποβάλλεται έως %d ημέρες από την αγορά.', $context['window'] ) );
		}
		$reasons = self::refund_reasons();
		$reason  = sanitize_key( wp_unslash( $_POST['refund_reason'] ?? '' ) );
		$comment = sanitize_textarea_field( wp_unslash( $_POST['refund_comment'] ?? '' ) );
		if ( ! isset( $reasons[ $reason ] ) ) {
			throw new RuntimeException( 'Επιλέξτε τον λόγο για τον οποίο ζητάτε επιστροφή χρημάτων.' );
		}
		if ( 'other' === $reason && mb_strlen( $comment ) < 10 ) {
			throw new RuntimeException( 'Για «Άλλος λόγος» περιγράψτε σύντομα την αιτία (τουλάχιστον 10 χαρακτήρες).' );
		}
		if ( mb_strlen( $comment ) > 2000 ) {
			throw new RuntimeException( 'Η αιτιολόγηση δεν μπορεί να ξεπερνά τους 2.000 χαρακτήρες.' );
		}
		$lines = array( 'Αίτημα επιστροφής χρημάτων', '', 'Στοιχεία πελάτη και παραγγελίας' );
		foreach ( self::refund_details( $user_id, $order ) as $label => $value ) {
			$lines[] = $label . ': ' . ( '' !== $value ? $value : '—' );
		}
		$lines[] = '';
		$lines[] = 'Λόγος: ' . $reasons[ $reason ];
		$lines[] = 'Αιτιολόγηση: ' . ( '' !== $comment ? $comment : '—' );
		$subject = sprintf( 'Αίτημα επιστροφής χρημάτων · Παραγγελία #%s', $order->get_order_number() );
		$ticket_id = MBCP_Tickets::open_ticket( $user_id, $subject, implode( "\n", $lines ), array( '_mbcp_ticket_type' => 'refund_request', '_mbcp_ticket_order_id' => $order->get_id() ) );
		$order->update_meta_data( '_mbcp_refund_requested_at', time() );
		$order->update_meta_data( '_mbcp_refund_request_reason', $reason );
		$order->update_meta_data( '_mbcp_refund_request_ticket', $ticket_id );
		$order->add_order_note( sprintf( 'MyBusiness: ο πελάτης υπέβαλε αίτημα επιστροφής χρημάτων (%s). Ticket #%06d.', $reasons[ $reason ], absint( get_post_meta( $ticket_id, '_mbcp_ticket_number', true ) ) ) );
		$order->save();
		MBCP_Tickets::redirect_to_ticket( 'Το αίτημα επιστροφής χρημάτων καταχωρίστηκε. Η ομάδα μας θα σας απαντήσει στο ίδιο ticket.', $ticket_id );
	}

	public static function account_link(): void {
		echo '<p><a class="button" href="' . esc_url( MBCP_Plugin::dashboard_url() ) . '">Διαχείριση εταιρικών σελίδων</a></p>';
	}

	public static function user_plan( int $user_id ): array {
		if ( MBCP_Demo::is_demo_user( $user_id ) ) {
			$expires = MBCP_Demo::expires_at( $user_id );
			return array( 'name' => 'Demo · προσωρινή πρόσβαση', 'status' => $expires > time() ? 'Ενεργό' : 'Έληξε', 'started' => absint( get_user_meta( $user_id, '_mbcp_demo_created_at', true ) ), 'renewal' => $expires, 'bundle_size' => 1 );
		}
		$capacity = self::package_capacity( $user_id );
		$canonical_name = self::reconcile_package_identity( $user_id, $capacity );
		if ( function_exists( 'wcs_get_users_subscriptions' ) ) {
			foreach ( wcs_get_users_subscriptions( $user_id ) as $subscription ) {
				if ( $subscription->has_status( array( 'active', 'pending-cancel' ) ) ) {
					$names = array();
					foreach ( $subscription->get_items() as $item ) {
						$names[] = $item->get_name();
					}
					$subscription_name = $canonical_name ?: ( implode( ', ', $names ) ?: 'Συνδρομή MyBusiness' );
					return array( 'name' => $subscription_name, 'status' => 'Ενεργό', 'started' => $subscription->get_time( 'start' ), 'renewal' => $subscription->get_time( 'next_payment' ), 'bundle_size' => $capacity );
				}
			}
		}
		$renewal = absint( get_user_meta( $user_id, '_mbcp_renewal_date', true ) );
		$name = $canonical_name ?: (string) get_user_meta( $user_id, '_mbcp_package_name', true );
		return array( 'name' => $name ?: 'Χωρίς ενεργό πακέτο', 'status' => ! $name ? 'Δεν υπάρχει' : ( ! $renewal || $renewal >= time() ? 'Ενεργό' : 'Έληξε' ), 'started' => absint( get_user_meta( $user_id, '_mbcp_package_started', true ) ), 'renewal' => $renewal, 'bundle_size' => $capacity );
	}
}
