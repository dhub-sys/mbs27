<?php
defined( 'ABSPATH' ) || exit;
$templates    = MBCP_Dashboard::templates();
$changelog_releases = MBCP_Changelog::releases();
$changelog_groups   = array();
foreach ( $changelog_releases as $release_version => $release_notes ) {
	$release_major = explode( '.', $release_version )[0] ?? 'Άλλες';
	$changelog_groups[ $release_major ][ $release_version ] = $release_notes;
}
$template_industries = array();
foreach ( $templates as $available_template ) {
	$industry = trim( (string) get_post_meta( $available_template->ID, '_mbcp_template_industry', true ) ) ?: 'Γενικό';
	$template_industries[ 'industry-' . substr( md5( $industry ), 0, 12 ) ] = $industry;
}
uasort( $template_industries, array( 'MBCP_Dashboard', 'compare_labels' ) );
// 4.10.18: templates grouped by industry (alphabetical), then by title (alphabetical).
$template_industry_order = array_flip( array_keys( $template_industries ) );
usort(
	$templates,
	static function ( WP_Post $a, WP_Post $b ) use ( $template_industry_order ): int {
		$industry_a = 'industry-' . substr( md5( trim( (string) get_post_meta( $a->ID, '_mbcp_template_industry', true ) ) ?: 'Γενικό' ), 0, 12 );
		$industry_b = 'industry-' . substr( md5( trim( (string) get_post_meta( $b->ID, '_mbcp_template_industry', true ) ) ?: 'Γενικό' ), 0, 12 );
		return ( $template_industry_order[ $industry_a ] <=> $template_industry_order[ $industry_b ] ) ?: MBCP_Dashboard::compare_labels( get_the_title( $a ), get_the_title( $b ) );
	}
);
$render_template_picker = static function ( int $selected_template_id = 0, int $preview_company_id = 0 ) use ( $templates, $template_industries ): void {
	$template_industry_key = static fn( WP_Post $template ): string => 'industry-' . substr( md5( trim( (string) get_post_meta( $template->ID, '_mbcp_template_industry', true ) ) ?: 'Γενικό' ), 0, 12 );
	$available_ids         = array_map( 'intval', wp_list_pluck( $templates, 'ID' ) );
	// 4.11.6: χωρίς αποθηκευμένο layout δεν προεπιλέγεται κλάδος ούτε πρότυπο· εμφανίζονται όλα τα πρότυπα.
	if ( ! in_array( $selected_template_id, $available_ids, true ) ) {
		$selected_template_id = 0;
	}
	$active_industry = '';
	foreach ( $templates as $template ) {
		if ( (int) $template->ID === $selected_template_id ) {
			$active_industry = $template_industry_key( $template );
			break;
		}
	}
	$industry_counts = array();
	foreach ( $templates as $template ) {
		$industry_counts[ $template_industry_key( $template ) ] = ( $industry_counts[ $template_industry_key( $template ) ] ?? 0 ) + 1;
	}
	$count_label = static fn( int $count ): string => $count . ( 1 === $count ? ' πρότυπο' : ' πρότυπα' );
	?>
	<div class="mbcp-template-picker" data-mbcp-template-picker>
		<?php /* 4.11.5: οι κλάδοι σε dropdown με αναζήτηση αντί για σειρά κουμπιών, ώστε να χωρούν πολλές κατηγορίες. */ ?>
		<div class="mbcp-industry-select" data-mbcp-industry-select>
			<span class="mbcp-industry-label">Κλάδος</span>
			<button type="button" class="mbcp-industry-trigger" data-mbcp-industry-trigger aria-haspopup="listbox" aria-expanded="false"><span class="mbcp-industry-current <?php echo $active_industry ? '' : 'is-placeholder'; ?>"><strong data-mbcp-industry-current><?php echo esc_html( $active_industry ? ( $template_industries[ $active_industry ] ?? '' ) : 'Επιλέξτε επαγγελματικό κλάδο' ); ?></strong><small data-mbcp-industry-count><?php echo esc_html( $active_industry ? $count_label( (int) ( $industry_counts[ $active_industry ] ?? 0 ) ) : $count_label( count( $templates ) ) . ' συνολικά' ); ?></small></span><svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><path d="m5 7.5 5 5 5-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
			<div class="mbcp-industry-menu" data-mbcp-industry-menu hidden>
				<?php /* 4.11.20: η αναζήτηση ψάχνει σε κλάδους και σε ονόματα προτύπων (π.χ. «Παιδίατρος» μέσα στα «Ιατρικά»). */ ?>
				<?php if ( count( $template_industries ) > 6 || count( $templates ) > 6 ) : ?><input type="search" class="mbcp-industry-search" data-mbcp-industry-search placeholder="Αναζήτηση κλάδου ή προτύπου…" aria-label="Αναζήτηση κλάδου ή προτύπου" autocomplete="off"><?php endif; ?>
				<?php
				$industry_template_titles = array();
				foreach ( $templates as $template ) {
					$industry_template_titles[ $template_industry_key( $template ) ][] = trim( get_the_title( $template ) . ' ' . (string) get_post_meta( $template->ID, '_mbcp_template_keywords', true ) );
				}
				?>
				<span class="mbcp-industry-group-label" data-mbcp-industry-group hidden>Κλάδοι</span>
				<div class="mbcp-industry-options" role="listbox" aria-label="Κλάδοι προτύπων">
					<?php foreach ( $template_industries as $industry_key => $industry_label ) : $is_active_industry = $industry_key === $active_industry; ?>
						<button type="button" role="option" class="<?php echo $is_active_industry ? 'is-active' : ''; ?>" data-mbcp-template-filter="<?php echo esc_attr( $industry_key ); ?>" data-label="<?php echo esc_attr( $industry_label ); ?>" data-templates="<?php echo esc_attr( implode( ' | ', $industry_template_titles[ $industry_key ] ?? array() ) ); ?>" data-count="<?php echo esc_attr( $count_label( (int) ( $industry_counts[ $industry_key ] ?? 0 ) ) ); ?>" aria-selected="<?php echo $is_active_industry ? 'true' : 'false'; ?>" aria-pressed="<?php echo $is_active_industry ? 'true' : 'false'; ?>"><span><?php echo esc_html( $industry_label ); ?></span><b><?php echo esc_html( (int) ( $industry_counts[ $industry_key ] ?? 0 ) ); ?></b></button>
					<?php endforeach; ?>
				</div>
				<div class="mbcp-industry-template-results" data-mbcp-template-results hidden>
					<span class="mbcp-industry-group-label">Πρότυπα</span>
					<?php foreach ( $templates as $template ) : $result_industry_key = $template_industry_key( $template ); ?>
						<button type="button" data-mbcp-template-result="<?php echo esc_attr( $template->ID ); ?>" data-industry="<?php echo esc_attr( $result_industry_key ); ?>" data-label="<?php echo esc_attr( get_the_title( $template ) ); ?>" data-keywords="<?php echo esc_attr( (string) get_post_meta( $template->ID, '_mbcp_template_keywords', true ) ); ?>" data-industry-label="<?php echo esc_attr( $template_industries[ $result_industry_key ] ?? '' ); ?>" hidden><span><?php echo esc_html( get_the_title( $template ) ); ?></span><small><?php echo esc_html( $template_industries[ $result_industry_key ] ?? '' ); ?></small></button>
					<?php endforeach; ?>
				</div>
				<p class="mbcp-industry-none" data-mbcp-industry-none hidden>Δεν βρέθηκε κλάδος ή πρότυπο.</p>
				<?php /* 4.11.7: αίτημα νέου κλάδου με ticket· ορατό και στο demo, αλλά χωρίς δυνατότητα αποστολής. */ $industry_request_locked = MBCP_Demo::is_demo_user(); ?>
				<div class="mbcp-industry-request <?php echo $industry_request_locked ? 'is-locked' : ''; ?>" data-mbcp-industry-request data-company="<?php echo esc_attr( $preview_company_id ); ?>" data-locked="<?php echo $industry_request_locked ? '1' : '0'; ?>">
					<button type="button" class="mbcp-industry-request-open" data-mbcp-industry-request-open aria-expanded="false"><i aria-hidden="true">+</i><span><strong>Δεν βρίσκετε τον κλάδο σας;</strong><small>Ζητήστε να προστεθεί και θα σας ενημερώσουμε</small></span></button>
					<div class="mbcp-industry-request-form" data-mbcp-industry-request-form hidden>
						<label><span>Ποιον κλάδο αναζητάτε;</span><input type="text" maxlength="120" autocomplete="off" placeholder="π.χ. Κτηνιατρεία" data-mbcp-industry-request-input <?php disabled( $industry_request_locked ); ?>></label>
						<?php if ( $industry_request_locked ) : ?>
							<p class="mbcp-industry-request-lock"><svg viewBox="0 0 20 20" width="15" height="15" aria-hidden="true"><path d="M6 9V6.5a4 4 0 0 1 8 0V9M5 9h10v8H5z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>Διαθέσιμο μόνο σε εγγεγραμμένους χρήστες. Στο demo δεν δημιουργούνται tickets.</p>
						<?php endif; ?>
						<button type="button" class="mbcp-industry-request-send" data-mbcp-industry-request-send <?php disabled( $industry_request_locked ); ?>>Αποστολή αιτήματος</button>
						<p class="mbcp-industry-request-status" data-mbcp-industry-request-status role="status" hidden></p>
					</div>
				</div>
			</div>
		</div>
		<?php /* 4.11.14: χωρίς επιλεγμένο κλάδο δεν εμφανίζεται κανένα πρότυπο· μόνο το dropdown. */ ?>
		<p class="mbcp-template-hint" data-mbcp-template-hint <?php echo $active_industry ? 'hidden' : ''; ?>>Επιλέξτε τον επαγγελματικό σας κλάδο για να δείτε τα διαθέσιμα πρότυπα.</p>
		<div class="mbcp-template-grid">
			<?php foreach ( $templates as $index => $template ) :
				$preview      = get_the_post_thumbnail_url( $template, 'medium_large' );
				$industry     = trim( (string) get_post_meta( $template->ID, '_mbcp_template_industry', true ) ) ?: 'Γενικό';
				$industry_key = 'industry-' . substr( md5( $industry ), 0, 12 );
				$is_selected  = $selected_template_id === (int) $template->ID;
				?>
				<label class="mbcp-template-tile" data-mbcp-template-industry="<?php echo esc_attr( $industry_key ); ?>" <?php echo $active_industry && $industry_key === $active_industry ? '' : 'hidden'; ?>>
					<input required type="radio" name="template_page_id" value="<?php echo esc_attr( $template->ID ); ?>" <?php checked( $is_selected ); ?>>
					<span>
						<span class="mbcp-template-media">
							<?php if ( $preview ) : ?>
								<img src="<?php echo esc_url( $preview ); ?>" alt="" loading="lazy">
							<?php else : ?>
								<b class="mbcp-template-placeholder">◫</b>
							<?php endif; ?>
						</span>
						<?php /* 4.11.13: «Προεπισκόπηση» δεξιά, στο ύψος του τίτλου. */ ?>
						<span class="mbcp-template-meta">
							<strong><?php echo esc_html( get_the_title( $template ) ); ?></strong>
							<a class="mbcp-layout-preview-link" href="<?php echo esc_url( MBCP_Subdomains::preview_start_url( (int) $template->ID, $preview_company_id ) ); ?>" target="_blank" rel="noopener noreferrer">Προεπισκόπηση ↗</a>
							<small><?php echo esc_html( $industry ); ?></small>
						</span>
						<i>✓</i>
					</span>
				</label>
			<?php endforeach; ?>
		</div>
		<p class="mbcp-template-filter-empty" hidden>Δεν υπάρχουν πρότυπα σε αυτόν τον κλάδο.</p>
	</div>
	<?php
};
$license_snapshot = MBCP_WooCommerce::license_snapshot( $user_id );
$credits      = absint( $license_snapshot['credits'] );
$current_user = wp_get_current_user();
$plan         = MBCP_WooCommerce::user_plan( $user_id );
$upgrade      = MBCP_WooCommerce::upgrade_context( $user_id );
$purchase     = MBCP_WooCommerce::purchase_context( $user_id );
$checkout_session = MBCP_WooCommerce::checkout_session_context();
$renewal_offer    = MBCP_WooCommerce::renewal_context( $user_id );
$refund           = MBCP_WooCommerce::refund_context( $user_id );
$first_letter = static function ( string $value ): string {
	return function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( trim( $value ), 0, 1 ) ) : strtoupper( substr( trim( $value ), 0, 1 ) );
};
$initial_parts = array_values( array_filter( array( $current_user->first_name, $current_user->last_name ) ) );
if ( ! $initial_parts ) {
	$initial_parts = preg_split( '/\s+/u', trim( $current_user->display_name ?: $current_user->user_login ) ) ?: array();
}
$initial_parts = count( $initial_parts ) > 1 ? array( $initial_parts[0], $initial_parts[ count( $initial_parts ) - 1 ] ) : $initial_parts;
$initials = implode( '', array_map( $first_letter, array_slice( $initial_parts, 0, 2 ) ) ) ?: 'MB';
$profile_avatar_id = absint( get_user_meta( $user_id, '_mbcp_avatar_id', true ) );
$profile_avatar_removed = (bool) get_user_meta( $user_id, '_mbcp_avatar_removed', true );
$external_avatar_data = $profile_avatar_removed ? array() : get_avatar_data( $user_id, array( 'size' => 192, 'default' => 'blank' ) );
$external_avatar_url = ! empty( $external_avatar_data['found_avatar'] ) ? (string) ( $external_avatar_data['url'] ?? '' ) : '';
$profile_has_photo = ( $profile_avatar_id && wp_get_attachment_image_url( $profile_avatar_id, 'thumbnail' ) ) || $external_avatar_url;
$profile_avatar = static function ( int $size, string $class = '' ) use ( $profile_avatar_id, $external_avatar_url, $initials, $current_user ): string {
	$classes = trim( 'mbcp-user-avatar ' . $class );
	if ( $profile_avatar_id && wp_get_attachment_image_url( $profile_avatar_id, 'thumbnail' ) ) {
		return (string) wp_get_attachment_image( $profile_avatar_id, array( $size, $size ), false, array( 'class' => $classes, 'alt' => $current_user->display_name, 'style' => '--mbcp-avatar-size:' . $size . 'px' ) );
	}
	if ( $external_avatar_url ) {
		return '<img class="' . esc_attr( $classes ) . '" src="' . esc_url( $external_avatar_url ) . '" alt="' . esc_attr( $current_user->display_name ) . '" style="--mbcp-avatar-size:' . esc_attr( $size ) . 'px">';
	}
	return '<span class="' . esc_attr( $classes . ' mbcp-user-avatar--initials' ) . '" style="--mbcp-avatar-size:' . esc_attr( $size ) . 'px" role="img" aria-label="' . esc_attr( $current_user->display_name ) . '">' . esc_html( $initials ) . '</span>';
};
$profile_phone = (string) get_user_meta( $user_id, '_mbcp_phone', true );
$profile_job   = (string) get_user_meta( $user_id, '_mbcp_job_title', true );
$notifications = $is_demo ? array() : MBCP_Notifications::for_user( $user_id );
$notification_read_ids = $is_demo ? array() : MBCP_Notifications::read_ids( $user_id );
$notification_unread = $is_demo ? 0 : MBCP_Notifications::unread_count( $user_id, $notifications );
$ticket_unread = ! $is_demo && MBCP_Tickets::notification_setting( 'support_notify_customer_panel_visual' ) ? MBCP_Tickets::unread_count( 'customer', $user_id ) : 0;
$icon = static function ( string $name, string $class = '' ): string {
	return '<svg class="mbcp-icon ' . esc_attr( $class ) . '" aria-hidden="true"><use href="#mbcp-icon-' . esc_attr( $name ) . '"></use></svg>';
};
$company_ids = array_map( 'intval', wp_list_pluck( $companies, 'ID' ) );
$document_companies = array_values( array_filter( $companies, static function ( WP_Post $company ): bool { return 'trash' !== $company->post_status; } ) );
$recent_filings = $company_ids ? get_posts( array( 'post_type' => 'mbcp_filing', 'post_status' => 'publish', 'posts_per_page' => 5, 'meta_query' => array( array( 'key' => '_mbcp_company_id', 'value' => $company_ids, 'compare' => 'IN', 'type' => 'NUMERIC' ) ), 'orderby' => 'date', 'order' => 'DESC' ) ) : array();
$company_completion = static fn( int $company_id ): int => MBCP_Dashboard::completion( $company_id, $is_demo );
$can_create_company = ! $is_demo || ! $companies;
$package_expired    = MBCP_Lifecycle::package_expired( $user_id );
?>
<div class="mbcp-app <?php echo $is_demo ? 'is-demo' : ''; ?>" data-mbcp-demo="<?php echo $is_demo ? '1' : '0'; ?>">
	<svg class="mbcp-icon-sprite" aria-hidden="true" focusable="false">
		<symbol id="mbcp-icon-home" viewBox="0 0 24 24"><path d="M3 10.8 12 3l9 7.8v9.7a.5.5 0 0 1-.5.5h-5v-7h-7v7h-5a.5.5 0 0 1-.5-.5z"/></symbol>
		<symbol id="mbcp-icon-companies" viewBox="0 0 24 24"><rect x="3" y="5" width="13" height="16" rx="2"/><path d="M8 5V3h11a2 2 0 0 1 2 2v14h-5M7 10h5M7 14h5M7 18h3"/></symbol>
		<symbol id="mbcp-icon-plus" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></symbol>
		<symbol id="mbcp-icon-file" viewBox="0 0 24 24"><path d="M6 3h8l4 4v14H6zM14 3v5h5M9 13h6M9 17h6"/></symbol>
		<symbol id="mbcp-icon-upload" viewBox="0 0 24 24"><path d="M12 16V4M7 9l5-5 5 5M5 14v6h14v-6"/></symbol>
		<symbol id="mbcp-icon-documentation" viewBox="0 0 24 24"><path d="M6 3h8l4 4v14H6zM14 3v5h5M9 12h6M9 16h6"/></symbol>
		<symbol id="mbcp-icon-layout" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M9 9v11"/></symbol>
		<symbol id="mbcp-icon-card" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/></symbol>
		<symbol id="mbcp-icon-help" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M9.8 9a2.4 2.4 0 1 1 3.3 2.2c-.8.4-1.1.9-1.1 1.8M12 17h.01"/></symbol>
		<symbol id="mbcp-icon-logout" viewBox="0 0 24 24"><path d="M10 5H5v14h5M14 8l4 4-4 4M8 12h10"/></symbol>
		<symbol id="mbcp-icon-menu" viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></symbol>
		<symbol id="mbcp-icon-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m16 16 5 5"/></symbol>
		<symbol id="mbcp-icon-bell" viewBox="0 0 24 24"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></symbol>
		<symbol id="mbcp-icon-user" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></symbol>
		<symbol id="mbcp-icon-chevron" viewBox="0 0 24 24"><path d="m8 10 4 4 4-4"/></symbol>
		<symbol id="mbcp-icon-package" viewBox="0 0 24 24"><path d="m4 7 8-4 8 4-8 4zM4 7v10l8 4 8-4V7M12 11v10"/></symbol>
		<symbol id="mbcp-icon-calendar" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/></symbol>
		<symbol id="mbcp-icon-key" viewBox="0 0 24 24"><circle cx="8" cy="15" r="4"/><path d="m11 12 8-8M15 8l3 3M18 5l2 2"/></symbol>
		<symbol id="mbcp-icon-building" viewBox="0 0 24 24"><path d="M4 21V5h11v16M15 10h5v11M8 9h3M8 13h3M8 17h3M18 14v3"/></symbol>
		<symbol id="mbcp-icon-edit" viewBox="0 0 24 24"><path d="m4 20 4.5-1 10-10a2.1 2.1 0 0 0-3-3l-10 10zM14 7l3 3"/></symbol>
		<symbol id="mbcp-icon-external" viewBox="0 0 24 24"><path d="M14 4h6v6M20 4 10 14M19 13v7H4V5h7"/></symbol>
		<symbol id="mbcp-icon-close" viewBox="0 0 24 24"><path d="m6 6 12 12M18 6 6 18"/></symbol>
		<symbol id="mbcp-icon-camera" viewBox="0 0 24 24"><path d="M4 8h4l2-3h4l2 3h4v12H4z"/><circle cx="12" cy="14" r="4"/></symbol>
		<symbol id="mbcp-icon-trash" viewBox="0 0 24 24"><path d="M4 7h16M9 7V4h6v3M7 7l1 14h8l1-14M10 11v6M14 11v6"/></symbol>
		<symbol id="mbcp-icon-support" viewBox="0 0 24 24"><path d="M4 13v-2a8 8 0 0 1 16 0v2M4 13a2 2 0 0 0 2 2h1v-5H6a2 2 0 0 0-2 2v1ZM20 13a2 2 0 0 1-2 2h-1v-5h1a2 2 0 0 1 2 2v1ZM17 18c-1 2-3 3-6 3M11 21h3"/></symbol>
		<symbol id="mbcp-icon-send" viewBox="0 0 24 24"><path d="m3 11 18-8-8 18-2-8zM11 13l10-10"/></symbol>
		<symbol id="mbcp-icon-shield" viewBox="0 0 24 24"><path d="M12 3 20 6v5c0 5.2-3.3 8.6-8 10-4.7-1.4-8-4.8-8-10V6z"/><path d="m8.8 12 2.1 2.1 4.5-4.6"/></symbol>
		<symbol id="mbcp-icon-image" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m4 17 5-5 3.2 3.2 2.3-2.3L20 18"/></symbol>
		<symbol id="mbcp-icon-restore" viewBox="0 0 24 24"><path d="M4 8v5h5M5.6 12a7 7 0 1 0 2-5L4 10"/><path d="M12 8v4l3 2"/></symbol>
		<symbol id="mbcp-icon-history" viewBox="0 0 24 24"><path d="M4 4v6h6M5.5 9.5A8 8 0 1 1 4 14"/><path d="M12 7v5l3 2"/></symbol>
	</svg>
	<?php if ( $is_demo ) : ?><div class="mbcp-demo-banner" data-mbcp-demo-countdown data-expires="<?php echo esc_attr( $demo_expires_at ); ?>" data-expired-url="<?php echo esc_url( add_query_arg( 'mbcp_login_error', 'demo_expired', MBCP_Plugin::login_url() ) ); ?>"><span>Προσωρινό demo</span><p>Η συνεδρία και η εταιρική σελίδα θα διαγραφούν αυτόματα.</p><strong data-mbcp-demo-time>10:00</strong></div><?php endif; ?>
	<div class="mbcp-shell">
		<aside class="mbcp-manager-sidebar" data-mbcp-sidebar>
			<div class="mbcp-manager-brand"><a href="<?php echo esc_url( MBCP_Plugin::dashboard_url() ); ?>"><span class="mbcp-manager-brand-name">mybusiness<span>.gr</span></span><small>v<?php echo esc_html( MBCP_VERSION ); ?></small></a><button class="mbcp-sidebar-collapse" type="button" data-mbcp-sidebar-collapse aria-label="Σύμπτυξη menu" aria-pressed="false" title="Σύμπτυξη menu"><?php echo $icon( 'chevron' ); ?></button><button class="mbcp-sidebar-close" type="button" data-mbcp-sidebar-close aria-label="Κλείσιμο menu"><?php echo $icon( 'close' ); ?></button></div>
			<div class="mbcp-manager-user"><?php echo $profile_avatar( 50, 'mbcp-user-avatar--sidebar' ); ?><div><strong><?php echo esc_html( $current_user->display_name ); ?></strong><small><?php echo esc_html( $current_user->user_email ); ?></small></div></div>
			<nav class="mbcp-manager-nav" aria-label="Κύρια πλοήγηση">
				<?php
				$requested_tab  = sanitize_key( wp_unslash( $_GET['mbcp_tab'] ?? '' ) );
				$requested_step = absint( $_GET['mbcp_step'] ?? 0 );
				$active_nav     = ! $selected ? 'home' : ( 'filings' === $requested_tab ? 'documents' : ( 4 === $requested_step ? 'templates' : 'companies' ) );
				$nav_class      = static fn( string $key ): string => $key === $active_nav ? ' class="is-active"' : '';
				?>
				<a<?php echo $nav_class( 'home' ); ?> data-mbcp-nav="home" href="<?php echo esc_url( MBCP_Plugin::dashboard_url() ); ?>"><?php echo $icon( 'home' ); ?><span>Αρχική</span></a>
				<button<?php echo $nav_class( 'companies' ); ?> type="button" data-mbcp-nav="companies" data-mbcp-toggle="companies"><?php echo $icon( 'companies' ); ?><span>Οι εταιρείες μου</span><em><?php echo esc_html( count( $companies ) ); ?></em></button>
				<?php if ( $can_create_company ) : ?><button type="button" data-mbcp-nav="new-company" data-mbcp-toggle="new-company"><?php echo $icon( 'plus' ); ?><span>Νέα εταιρεία</span></button><?php endif; ?>
				<?php if ( $document_companies ) : $first_company_url = add_query_arg( array( 'company' => $document_companies[0]->ID, 'mbcp_tab' => 'filings' ), MBCP_Plugin::dashboard_url() ); $template_company_url = add_query_arg( array( 'company' => $document_companies[0]->ID, 'mbcp_step' => 4 ), MBCP_Plugin::dashboard_url() ); ?>
				<a<?php echo $nav_class( 'documents' ); ?> data-mbcp-nav="documents" href="<?php echo esc_url( $first_company_url ); ?>"><?php echo $icon( 'file' ); ?><span>Έγγραφα</span></a>
				<a<?php echo $nav_class( 'templates' ); ?> data-mbcp-nav="templates" href="<?php echo esc_url( $template_company_url ); ?>"><?php echo $icon( 'layout' ); ?><span>Πρότυπα εμφάνισης</span></a>
				<?php else : ?><button type="button" data-mbcp-nav="documents" data-mbcp-toggle="new-company"><?php echo $icon( 'file' ); ?><span>Έγγραφα</span></button><button type="button" data-mbcp-nav="templates" data-mbcp-toggle="new-company"><?php echo $icon( 'layout' ); ?><span>Πρότυπα εμφάνισης</span></button><?php endif; ?>
				<?php if ( ! $is_demo ) : ?><button type="button" data-mbcp-nav="account" data-mbcp-toggle="account"><?php echo $icon( 'card' ); ?><span>Πακέτα και Χρέωση</span></button>
				<button type="button" data-mbcp-nav="support" data-mbcp-toggle="support"><?php echo $icon( 'support' ); ?><span>Υποστήριξη<?php if ( MBCP_Support_Hours::enabled() ) : $support_online = MBCP_Support_Hours::state()['online']; ?><b class="mbcp-nav-presence <?php echo $support_online ? 'is-online' : 'is-offline'; ?>" data-mbcp-presence-dot title="<?php echo $support_online ? 'Η υποστήριξη είναι online' : 'Εκτός ωραρίου'; ?>" role="img" aria-label="<?php echo $support_online ? 'Online' : 'Εκτός ωραρίου'; ?>"></b><?php endif; ?></span><em data-mbcp-ticket-unread <?php echo $ticket_unread ? '' : 'hidden'; ?>><?php echo esc_html( $ticket_unread ); ?></em></button><?php endif; ?>
				<button type="button" data-mbcp-nav="documentation" data-mbcp-toggle="documentation"><?php echo $icon( 'documentation' ); ?><span>Οδηγίες</span></button>
				<button type="button" data-mbcp-nav="changelog" data-mbcp-toggle="changelog"><?php echo $icon( 'history' ); ?><span>Changelog</span><em>v<?php echo esc_html( MBCP_VERSION ); ?></em></button>
			</nav>
			<a class="mbcp-manager-logout" href="<?php echo esc_url( wp_logout_url( MBCP_Plugin::login_url() ) ); ?>"><?php echo $icon( 'logout' ); ?><span>Αποσύνδεση</span></a>
		</aside>
		<div class="mbcp-manager-main">
			<header class="mbcp-manager-topbar">
				<button class="mbcp-mobile-menu" type="button" data-mbcp-sidebar-toggle aria-label="Άνοιγμα menu"><?php echo $icon( 'menu' ); ?></button>
				<div class="mbcp-manager-title"><h1><?php echo $selected ? esc_html( get_the_title( $selected ) ) : 'Καλώς ήρθατε στο Panel Διαχείρισης'; ?></h1><p><?php echo $selected ? 'Ενημερώστε τη δημόσια εταιρική σελίδα.' : 'Διαχειριστείτε τις εταιρικές σας σελίδες από ένα σημείο.'; ?></p></div>
				<label class="mbcp-global-search"><?php echo $icon( 'search' ); ?><input type="search" placeholder="Αναζήτηση…" aria-label="Αναζήτηση εταιρείας"></label>
				<div class="mbcp-notification-menu" data-mbcp-notification-menu>
					<button class="mbcp-notifications" type="button" data-mbcp-notification-toggle aria-label="Ειδοποιήσεις" aria-haspopup="true" aria-expanded="false"><?php echo $icon( 'bell' ); ?><i data-mbcp-notification-count class="<?php echo $notification_unread ? '' : 'is-hidden'; ?>"><?php echo esc_html( min( 99, $notification_unread ) ); ?></i></button>
					<div class="mbcp-notification-dropdown" data-mbcp-notification-dropdown><header><div><strong>Ειδοποιήσεις</strong><small><?php echo $notification_unread ? esc_html( $notification_unread . ' μη αναγνωσμένες' ) : 'Δεν υπάρχουν νέες ειδοποιήσεις'; ?></small></div><?php if ( $notification_unread ) : ?><button type="button" data-mbcp-notifications-read-all>Όλες αναγνωσμένες</button><?php endif; ?></header><div class="mbcp-notification-list">
					<?php if ( ! $notifications ) : ?><p class="mbcp-notification-empty">Δεν υπάρχουν ειδοποιήσεις.</p><?php endif; ?>
					<?php foreach ( $notifications as $notification ) : $notification_type = (string) get_post_meta( $notification->ID, '_mbcp_notification_type', true ) ?: 'info'; $notification_link = (string) get_post_meta( $notification->ID, '_mbcp_notification_link', true ); $notification_label = (string) get_post_meta( $notification->ID, '_mbcp_notification_link_label', true ) ?: 'Περισσότερα'; $is_read = in_array( (int) $notification->ID, $notification_read_ids, true ); ?><article class="mbcp-notification-item mbcp-notification-item--<?php echo esc_attr( $notification_type ); ?> <?php echo $is_read ? 'is-read' : ''; ?>" data-mbcp-notification-id="<?php echo esc_attr( $notification->ID ); ?>"><i></i><div><strong><?php echo esc_html( get_the_title( $notification ) ); ?></strong><div class="mbcp-notification-copy"><?php echo wp_kses_post( wpautop( $notification->post_content ) ); ?></div><footer><time><?php echo esc_html( human_time_diff( get_post_time( 'U', true, $notification ), current_time( 'timestamp', true ) ) ); ?></time><?php if ( $notification_link ) : ?><a href="<?php echo esc_url( $notification_link ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $notification_label ); ?> →</a><?php endif; ?></footer></div></article><?php endforeach; ?>
					</div></div>
				</div>
				<div class="mbcp-profile-menu" data-mbcp-profile-menu>
					<button class="mbcp-profile-trigger" type="button" data-mbcp-profile-toggle aria-haspopup="true" aria-expanded="false"><?php echo $profile_avatar( 44, 'mbcp-user-avatar--trigger' ); ?><span class="mbcp-profile-copy"><strong><?php echo esc_html( $current_user->display_name ); ?></strong><small><?php echo esc_html( $current_user->user_email ); ?></small></span><?php echo $icon( 'chevron' ); ?></button>
					<div class="mbcp-profile-dropdown" data-mbcp-profile-dropdown>
						<div class="mbcp-profile-summary"><?php echo $profile_avatar( 54, 'mbcp-user-avatar--summary' ); ?><div><strong><?php echo esc_html( $current_user->display_name ); ?></strong><small><?php echo esc_html( $current_user->user_email ); ?></small><?php if ( $profile_job ) : ?><em><?php echo esc_html( $profile_job ); ?></em><?php endif; ?></div></div>
						<?php if ( ! $is_demo ) : ?><button type="button" data-mbcp-toggle="profile"><?php echo $icon( 'edit' ); ?><span>Επεξεργασία προφίλ</span></button><?php endif; ?>
						<a href="<?php echo esc_url( wp_logout_url( MBCP_Plugin::login_url() ) ); ?>"><?php echo $icon( 'logout' ); ?><span>Αποσύνδεση</span></a>
					</div>
				</div>
			</header>
			<main class="mbcp-workspace">
			<?php if ( $notice ) : ?><div class="mbcp-toast mbcp-toast--<?php echo esc_attr( $notice['type'] ?? 'success' ); ?>" role="status"><span><?php echo 'error' === ( $notice['type'] ?? '' ) ? '!' : '✓'; ?></span><p><?php echo esc_html( $notice['message'] ?? '' ); ?></p></div><?php endif; ?>
			<section class="mbcp-saas-home <?php echo $selected ? 'is-hidden' : ''; ?>" data-mbcp-panel="companies">
				<div class="mbcp-kpi-grid"><article><i><?php echo $icon( 'package' ); ?></i><div><span>Ενεργό πακέτο</span><strong><?php echo esc_html( $plan['name'] ); ?></strong></div></article><article><i><?php echo $icon( 'calendar' ); ?></i><div><span>Επόμενη ανανέωση</span><strong><?php echo $plan['renewal'] ? esc_html( wp_date( 'd F Y', $plan['renewal'] ) ) : 'Χωρίς λήξη'; ?></strong></div></article><article><i><?php echo $icon( 'key' ); ?></i><div><span>Διαθέσιμες ετήσιες άδειες</span><strong><?php echo current_user_can( 'manage_options' ) ? '∞' : esc_html( $credits ); ?></strong></div></article></div>
				<div class="mbcp-license-policy"><strong><?php echo $is_demo ? 'Προσωρινό περιβάλλον επίδειξης.' : 'Οι άδειες ισχύουν ανά ετήσια περίοδο πακέτου.'; ?></strong><span><?php echo $is_demo ? 'Μπορείτε να δημιουργήσετε μία δοκιμαστική εταιρεία. Όλα τα δεδομένα και τα αρχεία της διαγράφονται αυτόματα με τη λήξη του χρονομέτρου.' : 'Κάθε δημιουργία εταιρικής σελίδας καταναλώνει μία άδεια. Η μεταφορά στον κάδο ή η διαγραφή δεν επιστρέφει την άδεια για δημιουργία άλλου site.'; ?></span></div><?php if ( $package_expired ) : ?><div class="mbcp-expired-banner" role="alert"><strong>Το πακέτο σας έληξε<?php echo $plan['renewal'] ? ' στις ' . esc_html( wp_date( 'd/m/Y', $plan['renewal'] ) ) : ''; ?>.</strong><span>Οι εταιρικές σελίδες δεν είναι δημόσια διαθέσιμες και βρίσκονται στον κάδο για <?php echo esc_html( MBCP_Lifecycle::GRACE_DAYS ); ?> ημέρες. Ανανεώστε το πακέτο και θα επανέλθουν αυτόματα· μετά την προθεσμία διαγράφονται οριστικά.</span><button class="mbcp-blue-button" type="button" data-mbcp-toggle="account">Ανανέωση πακέτου</button></div><?php endif; ?><div class="mbcp-dashboard-grid"><section class="mbcp-companies-panel" id="mbcp-companies"><header><h2>Οι εταιρείες μου</h2><?php if ( $can_create_company ) : ?><button class="mbcp-blue-button" type="button" data-mbcp-toggle="new-company">＋ Νέα εταιρεία</button><?php endif; ?></header><div class="mbcp-manager-company-list">
				<?php if ( ! $companies ) : ?><div class="mbcp-manager-empty"><i><?php echo $icon( 'plus' ); ?></i><h3>Δημιουργήστε την πρώτη εταιρεία</h3><p>Ορίστε επωνυμία και subdomain για να ξεκινήσετε.</p><?php if ( $can_create_company ) : ?><button class="mbcp-blue-button" type="button" data-mbcp-toggle="new-company">Νέα εταιρεία</button><?php endif; ?></div><?php endif; ?>
				<?php foreach ( $companies as $company ) : $is_trashed = 'trash' === $company->post_status; $is_published = 'publish' === $company->post_status; $company_url = add_query_arg( 'company', $company->ID, MBCP_Plugin::dashboard_url() ); $company_logo = absint( get_post_meta( $company->ID, '_mbcp_logo_id', true ) ); $company_progress = $company_completion( $company->ID ); $public_url = $is_published ? MBCP_Plugin::company_url( $company->ID ) : ''; $trashed_at = absint( get_post_meta( $company->ID, '_mbcp_trashed_at', true ) ); $days_left = $trashed_at ? max( 0, (int) ceil( ( $trashed_at + 30 * DAY_IN_SECONDS - time() ) / DAY_IN_SECONDS ) ) : 30; $expiry_locked = $is_trashed && $package_expired && MBCP_Lifecycle::is_expiry_trash( $company->ID ); ?><article class="mbcp-manager-company <?php echo $is_trashed ? 'is-trashed' : ''; ?>"><div class="mbcp-manager-company-icon"><?php echo $company_logo ? wp_get_attachment_image( $company_logo, 'thumbnail' ) : $icon( 'building' ); ?></div><div class="mbcp-manager-company-copy"><h3><?php echo esc_html( get_the_title( $company ) ); ?></h3><span class="mbcp-state mbcp-state--<?php echo esc_attr( $company->post_status ); ?>"><i></i><?php echo $is_trashed ? 'Στον κάδο' : ( $is_published ? 'Δημοσιευμένη' : 'Πρόχειρη' ); ?></span><span class="mbcp-company-domain"><?php echo esc_html( get_post_meta( $company->ID, '_mbcp_subdomain', true ) ); ?>.<?php echo esc_html( MBCP_Plugin::base_domain() ); ?></span><?php if ( $is_trashed ) : ?><small class="mbcp-delete-countdown">Οριστική διαγραφή σε <?php echo esc_html( $days_left ); ?> ημέρες. Το subdomain παραμένει δεσμευμένο.<?php echo $expiry_locked ? ' Επανέρχεται αυτόματα με την ανανέωση του πακέτου.' : ''; ?></small><?php elseif ( ! $is_published ) : ?><small class="mbcp-delete-countdown">Η δημόσια προβολή θα ενεργοποιηθεί μόλις συμπληρωθούν τα υποχρεωτικά στοιχεία και δημοσιευτεί η εταιρεία.</small><?php endif; ?></div><div class="mbcp-manager-company-progress"><span>Ολοκλήρωση προφίλ</span><strong><?php echo esc_html( $company_progress ); ?>%</strong><div><i style="width:<?php echo esc_attr( $company_progress ); ?>%"></i></div></div><div class="mbcp-manager-company-actions"><?php if ( $expiry_locked ) : ?><button class="mbcp-restore-company" type="button" data-mbcp-toggle="account">↺ Ανανέωση για επαναφορά</button><?php elseif ( $is_trashed ) : ?><form method="post"><?php wp_nonce_field( 'mbcp_restore_company', 'mbcp_nonce' ); ?><input type="hidden" name="mbcp_action" value="restore_company"><input type="hidden" name="company_id" value="<?php echo esc_attr( $company->ID ); ?>"><button class="mbcp-restore-company" type="submit">↺ Επαναφορά εταιρείας</button></form><?php else : ?><a href="<?php echo esc_url( $company_url ); ?>"><?php echo $icon( 'edit' ); ?> <?php echo $is_published ? 'Επεξεργασία' : 'Συνέχεια επεξεργασίας'; ?></a><?php if ( $public_url ) : ?><a class="is-primary" href="<?php echo esc_url( $public_url ); ?>" target="_blank" rel="noopener"><?php echo $icon( 'external' ); ?> Προβολή σελίδας</a><?php endif; ?><button class="mbcp-trash-company" type="button" data-mbcp-delete-company data-company-id="<?php echo esc_attr( $company->ID ); ?>" data-company-name="<?php echo esc_attr( get_the_title( $company ) ); ?>"><?php echo $icon( 'trash' ); ?> Διαγραφή</button><?php endif; ?></div></article><?php endforeach; ?>
				</div></section><aside class="mbcp-dashboard-side"><section class="mbcp-activity-panel"><h2>Πρόσφατη δραστηριότητα</h2><?php if ( ! $recent_filings ) : ?><p class="mbcp-no-activity">Δεν υπάρχει ακόμη δραστηριότητα.</p><?php endif; ?><?php foreach ( $recent_filings as $filing ) : $activity_company_id = absint( get_post_meta( $filing->ID, '_mbcp_company_id', true ) ); ?><article><i>PDF</i><div><span>Μεταφορτώθηκε νέο PDF</span><a href="<?php echo esc_url( add_query_arg( array( 'company' => $activity_company_id, 'mbcp_tab' => 'filings' ), MBCP_Plugin::dashboard_url() ) ); ?>"><?php echo esc_html( get_the_title( $filing ) ); ?></a></div><time><?php echo esc_html( human_time_diff( get_post_time( 'U', true, $filing ), current_time( 'timestamp', true ) ) ); ?></time></article><?php endforeach; ?><button type="button" data-mbcp-toggle="documentation">Προβολή οδηγιών</button></section><section class="mbcp-help-card"><i><?php echo $icon( 'help' ); ?></i><div><h3>Χρειάζεστε βοήθεια;</h3><p>Δείτε αναλυτικούς οδηγούς και απαντήσεις.</p><button type="button" data-mbcp-toggle="documentation">Μετάβαση στις οδηγίες →</button></div></section></aside></div>
			</section>
			<div class="mbcp-delete-confirmation" data-mbcp-delete-confirmation hidden role="alertdialog" aria-modal="true" aria-labelledby="mbcp-delete-title" aria-describedby="mbcp-delete-description">
				<form method="post">
					<?php wp_nonce_field( 'mbcp_trash_company', 'mbcp_nonce' ); ?>
					<input type="hidden" name="mbcp_action" value="trash_company">
					<input type="hidden" name="company_id" value="" data-mbcp-delete-company-id>
					<div class="mbcp-delete-confirmation-icon">!</div>
					<div class="mbcp-delete-confirmation-copy">
						<strong id="mbcp-delete-title">Επιβεβαίωση διαγραφής εταιρείας</strong>
						<p id="mbcp-delete-description"><?php echo $is_demo ? 'Πρόκειται να διαγράψετε οριστικά τη δοκιμαστική εταιρεία ' : 'Πρόκειται να διαγράψετε την '; ?><b data-mbcp-delete-company-name></b><?php echo $is_demo ? ' από την προσωρινή συνεδρία. Είστε σίγουρος ότι θέλετε να προχωρήσετε;' : ' από τις δημοσιευμένες εταιρείες. Είστε σίγουρος ότι θέλετε να προχωρήσετε; Η διαγραφή μιας εταιρείας δεν επιστρέφει ως διαθέσιμη την άδεια που καταναλώθηκε.'; ?></p>
						<label><input type="checkbox" name="confirm_company_deletion" value="1" data-mbcp-delete-checkbox> <span>Ναι, επιθυμώ τη διαγραφή της <b data-mbcp-delete-company-name></b> από τις δημοσιευμένες εταιρείες.</span></label>
					</div>
					<div class="mbcp-delete-confirmation-actions"><button type="button" data-mbcp-delete-cancel>Ακύρωση</button><button class="mbcp-delete-confirmation-submit" type="submit" disabled data-mbcp-delete-submit>Διαγραφή εταιρείας</button></div>
				</form>
			</div>
			<section class="mbcp-account-panel is-hidden" data-mbcp-panel="account">
				<header><span>Λογαριασμός</span><h1>Πακέτα και Χρέωση</h1><p>Η τρέχουσα κατάσταση της υπηρεσίας σας και οι διαθέσιμες επιλογές αναβάθμισης.</p></header>
				<div class="mbcp-account-cards">
					<article><span>Πακέτο</span><strong><?php echo esc_html( $plan['name'] ); ?></strong><small><?php echo esc_html( $plan['status'] ); ?></small></article>
					<article><span>Συνολικές άδειες πακέτου</span><strong><?php echo ! empty( $plan['bundle_size'] ) ? esc_html( $plan['bundle_size'] ) : '—'; ?></strong><small>Ανά ετήσια περίοδο</small></article>
					<article class="mbcp-renewal-card"><span>Επόμενη ανανέωση</span><strong><?php echo $plan['renewal'] ? esc_html( wp_date( 'd/m/Y', $plan['renewal'] ) ) : 'Χωρίς λήξη'; ?></strong>
						<?php if ( $renewal_offer['available'] ) : ?><form method="post" target="_blank"><?php wp_nonce_field( 'mbcp_start_package_renewal', 'mbcp_nonce' ); ?><input type="hidden" name="mbcp_action" value="start_package_renewal"><button class="mbcp-blue-button" type="submit" data-mbcp-renewal-button><?php echo $renewal_offer['in_cart'] ? 'Ολοκλήρωση πληρωμής ανανέωσης' : 'Ανανέωση πακέτου'; ?> ↗</button><small><?php echo esc_html( $renewal_offer['capacity'] ); ?> <?php echo 1 === (int) $renewal_offer['capacity'] ? 'άδεια' : 'άδειες'; ?> · <?php echo wp_kses_post( wc_price( $renewal_offer['price'] ) ); ?> + ΦΠΑ · νέα λήξη <?php echo esc_html( wp_date( 'd/m/Y', $renewal_offer['new_renewal'] ) ); ?></small></form><?php endif; ?>
					</article>
					<article><span>Διαθέσιμες άδειες</span><strong><?php echo current_user_can( 'manage_options' ) ? '∞' : esc_html( $credits ); ?></strong><small>Για νέες εταιρικές σελίδες</small></article>
				</div>
				<div class="mbcp-license-policy"><strong>Πολιτική αδειών</strong><span>Η διαγραφή μιας εταιρείας δεν επιστρέφει την άδεια. Εξαίρεση ή διόρθωση λανθασμένης ενεργοποίησης μπορεί να γίνει μόνο από administrator.</span></div>
				<div class="mbcp-checkout-session <?php echo $checkout_session['ready'] ? 'is-ready' : 'has-warning'; ?>"><strong><?php echo $checkout_session['ready'] ? 'Ο λογαριασμός σας είναι συνδεδεμένος με το checkout.' : 'Χρειάζεται έλεγχος σύνδεσης με το checkout.'; ?></strong><span><?php echo $checkout_session['ready'] ? 'Θα συνεχίσετε στην πληρωμή με τον ίδιο λογαριασμό, χωρίς δεύτερη σύνδεση.' : ( $checkout_session['same_host'] ? 'Ανανεώστε τη σελίδα και συνδεθείτε ξανά πριν δημιουργήσετε παραγγελία.' : 'Το checkout χρησιμοποιεί διαφορετικό domain και δεν μπορεί να μοιραστεί αυτόματα το ίδιο login cookie.' ); ?></span></div>
				<?php if ( $upgrade['available'] ) : ?>
				<form method="post" class="mbcp-upgrade-card" data-mbcp-upgrade data-current="<?php echo esc_attr( $upgrade['current'] ); ?>" data-current-price="<?php echo esc_attr( $upgrade['current_price'] ); ?>" data-renewal="<?php echo esc_attr( $upgrade['renewal'] ); ?>" data-allowed="<?php echo esc_attr( wp_json_encode( $upgrade['allowed'] ) ); ?>" data-prices="<?php echo esc_attr( wp_json_encode( $upgrade['prices'] ) ); ?>" data-single-name="<?php echo esc_attr( $upgrade['single_name'] ); ?>" data-agency-name="<?php echo esc_attr( $upgrade['bundle_name'] ); ?>">
					<?php wp_nonce_field( 'mbcp_start_bundle_upgrade', 'mbcp_nonce' ); ?><input type="hidden" name="mbcp_action" value="start_bundle_upgrade">
					<div class="mbcp-upgrade-head"><div><span>Αγορά και αναβάθμιση</span><h2>Προσθέστε περισσότερες άδειες</h2><p><?php echo $upgrade['current'] < 4 ? 'Αυξήστε το Business Launch έως 4 άδειες ή μεταβείτε στο ' . esc_html( $upgrade['bundle_name'] ) . ' από 5 άδειες.' : ( 4 === (int) $upgrade['current'] ? 'Έχετε φτάσει το όριο του Business Launch. Το επόμενο βήμα είναι αναβάθμιση σε ' . esc_html( $upgrade['bundle_name'] ) . ' με νέο σύνολο από 5 άδειες.' : 'Επιλέξτε το νέο συνολικό μέγεθος του Agency Pro. Η χρέωση βασίζεται στη διαφορά της συνολικής ετήσιας αξίας.' ); ?></p></div><div><small>Τρέχον πακέτο</small><strong><?php echo esc_html( $upgrade['current'] ); ?> <?php echo 1 === (int) $upgrade['current'] ? 'άδεια' : 'άδειες'; ?></strong></div></div>
					<div class="mbcp-upgrade-slider"><button type="button" data-mbcp-upgrade-minus aria-label="Λιγότερες άδειες">−</button><label><span>Νέο σύνολο: <strong data-mbcp-upgrade-count><?php echo esc_html( $upgrade['next'] ); ?></strong> άδειες</span><input type="range" name="bundle_target" min="<?php echo esc_attr( $upgrade['next'] ); ?>" max="50" value="<?php echo esc_attr( $upgrade['next'] ); ?>" step="1"></label><button type="button" data-mbcp-upgrade-plus aria-label="Περισσότερες άδειες">＋</button></div>
					<div class="mbcp-tier-transition" data-mbcp-tier-transition><span data-mbcp-tier="business_launch"><small>Πλάνο</small><strong>Business Launch</strong><em>έως 4 άδειες</em></span><i>→</i><span data-mbcp-tier="agency_pro"><small>Πλάνο</small><strong>Agency Pro</strong><em>5–50 άδειες</em></span><p data-mbcp-tier-copy></p></div>
					<?php if ( ! $upgrade['agency_ready'] ) : ?><div class="mbcp-alert">Το προϊόν Agency Pro δεν έχει συνδεθεί ακόμη. Ανοίξτε το προϊόν στο WooCommerce και επιλέξτε «Ρόλος πακέτου MyBusiness → Agency Pro · scalable 5–50 άδειες».</div><?php endif; ?>
					<div class="mbcp-upgrade-options">
						<label><input type="radio" name="upgrade_mode" value="prorated" checked><span><i></i><b>Διατήρηση ημερομηνίας ανανέωσης</b><small>Χρεώνεστε αναλογικά μόνο τη διαφορά για το υπόλοιπο της περιόδου.</small><strong data-mbcp-upgrade-prorated>—</strong><em>Νέα ανανέωση <span data-mbcp-renewal-value>—</span> στις <?php echo esc_html( wp_date( 'd/m/Y', $upgrade['renewal'] ) ); ?></em></span></label>
						<label><input type="radio" name="upgrade_mode" value="restart"><span><i></i><b>Αναβάθμιση και έναρξη νέας ετήσιας περιόδου</b><small>Ξεκινά νέο 12μηνο σήμερα, αφαιρώντας την αναλογική αξία του υπάρχοντος πακέτου.</small><strong data-mbcp-upgrade-restart>—</strong><em>Νέα ανανέωση <span data-mbcp-renewal-value>—</span> στις <?php echo esc_html( wp_date( 'd/m/Y', time() + YEAR_IN_SECONDS ) ); ?></em></span></label>
					</div>
					<?php if ( MBCP_WooCommerce::has_upgrade_coupons() ) : ?>
					<div class="mbcp-upgrade-coupon" data-mbcp-coupon>
						<button type="button" class="mbcp-coupon-toggle" data-mbcp-coupon-toggle aria-expanded="false" aria-controls="mbcp-coupon-row">Έχετε κουπόνι έκπτωσης;</button>
						<div class="mbcp-coupon-row" id="mbcp-coupon-row" data-mbcp-coupon-row hidden>
							<label class="screen-reader-text" for="mbcp-coupon-code">Κωδικός κουπονιού</label>
							<input type="text" id="mbcp-coupon-code" name="coupon_code" autocomplete="off" spellcheck="false" placeholder="Κωδικός κουπονιού" data-mbcp-coupon-input>
							<button type="button" class="mbcp-coupon-apply" data-mbcp-coupon-apply>Εφαρμογή</button>
						</div>
						<p class="mbcp-coupon-message" data-mbcp-coupon-message aria-live="polite"></p>
					</div>
					<?php endif; ?>
					<div class="mbcp-upgrade-summary"><div><small>Νέο πακέτο</small><strong data-mbcp-upgrade-package>—</strong><small data-mbcp-upgrade-annual>—</small></div><div><small>Χρέωση σήμερα</small><strong data-mbcp-upgrade-selected>—</strong><small class="mbcp-upgrade-discount" data-mbcp-upgrade-discount hidden></small></div><button class="mbcp-primary" type="submit">Προσθήκη και μετάβαση στο checkout →</button></div>
					<p class="mbcp-upgrade-note"><strong>Οι τιμές δεν περιλαμβάνουν ΦΠΑ.</strong> Η τελική χρέωση επανυπολογίζεται στον server και ο ΦΠΑ προστίθεται στο checkout σύμφωνα με τις φορολογικές ρυθμίσεις.</p>
				</form>
				<?php elseif ( ! $upgrade['woocommerce_ready'] ) : ?>
				<div class="mbcp-upgrade-maximum"><strong>Οι επιλογές αγοράς είναι προσωρινά μη διαθέσιμες.</strong><span>Το WooCommerce δεν φορτώθηκε σε αυτό το αίτημα. Το υπόλοιπο Panel Διαχείρισης παραμένει διαθέσιμο.</span></div>
				<?php elseif ( $upgrade['current'] >= 4 && $upgrade['current'] < 50 && ! $upgrade['agency_ready'] ) : ?>
				<div class="mbcp-upgrade-maximum"><strong>Απαιτείται σύνδεση του προϊόντος Agency Pro.</strong><span>Στο WooCommerce ανοίξτε το Agency Pro και επιλέξτε «Ρόλος πακέτου MyBusiness → Agency Pro · scalable 5–50 άδειες». Μετά την αποθήκευση, ο slider θα συνεχίσει από τις 4 στις 5 άδειες.</span></div>
				<?php elseif ( $purchase['available'] ) : ?>
				<form method="post" class="mbcp-purchase-card" data-mbcp-purchase data-bundle-prices="<?php echo esc_attr( wp_json_encode( $purchase['bundle_prices'] ) ); ?>">
					<?php wp_nonce_field( 'mbcp_start_package_purchase', 'mbcp_nonce' ); ?><input type="hidden" name="mbcp_action" value="start_package_purchase">
					<div class="mbcp-upgrade-head"><div><span>Νέο πακέτο</span><h2>Επιλέξτε τον τρόπο που θέλετε να ξεκινήσετε</h2><p>Η παραγγελία δημιουργείται στον λογαριασμό σας και συνεχίζετε απευθείας στο checkout.</p></div></div>
					<div class="mbcp-package-options">
						<?php if ( $purchase['single_id'] ) : ?><label><input type="radio" name="package_kind" value="single" checked><span><i></i><b><?php echo esc_html( $purchase['single_name'] ); ?></b><small>Μία ετήσια άδεια εταιρικής σελίδας.</small><strong><?php echo wp_kses_post( wc_price( $purchase['single_price'] ) ); ?></strong></span></label><?php endif; ?>
						<?php if ( $purchase['bundle_id'] ) : ?><label><input type="radio" name="package_kind" value="bundle" <?php checked( ! $purchase['single_id'] ); ?>><span><i></i><b><?php echo esc_html( $purchase['bundle_name'] ); ?></b><small>Agency Pro από 5 έως 50 άδειες.</small><strong data-mbcp-purchase-total><?php echo wp_kses_post( wc_price( 250 ) ); ?></strong></span></label><?php endif; ?>
					</div>
					<?php if ( $purchase['bundle_id'] ) : ?><div class="mbcp-purchase-slider" data-mbcp-purchase-slider><label><span>Άδειες <?php echo esc_html( $purchase['bundle_name'] ); ?>: <strong data-mbcp-purchase-count>5</strong></span><input type="range" name="package_slots" min="5" max="50" value="5" step="1"></label></div><?php endif; ?>
					<div class="mbcp-upgrade-summary"><div><small>Επιλεγμένο πακέτο</small><strong data-mbcp-purchase-name><?php echo esc_html( $purchase['single_id'] ? $purchase['single_name'] : $purchase['bundle_name'] ); ?></strong></div><button class="mbcp-primary" type="submit">Δημιουργία παραγγελίας και checkout →</button></div>
					<p class="mbcp-upgrade-note"><strong>Οι τιμές δεν περιλαμβάνουν ΦΠΑ.</strong> Ο φόρος υπολογίζεται στο checkout.</p>
				</form>
				<?php elseif ( 50 === (int) $upgrade['current'] ) : ?><div class="mbcp-upgrade-maximum"><strong>Έχετε το μέγιστο Agency Pro των 50 αδειών.</strong><span>Για μεγαλύτερο αριθμό αδειών, επικοινωνήστε με την υποστήριξη.</span></div><?php endif; ?>
				<?php if ( $refund['order'] && ( $refund['available'] || $refund['requested'] ) ) : $refund_order = $refund['order']; ?>
				<section class="mbcp-refund-card" data-mbcp-refund>
					<div class="mbcp-upgrade-head"><div><span>Επιστροφή χρημάτων</span><h2>Αίτημα επιστροφής χρημάτων</h2><p><?php echo $refund['requested'] ? 'Το αίτημά σας για την παραγγελία #' . esc_html( $refund_order->get_order_number() ) . ' έχει καταχωριστεί και εξετάζεται. Θα λάβετε απάντηση στην ενότητα Υποστήριξη.' : 'Μπορείτε να ζητήσετε επιστροφή χρημάτων έως ' . esc_html( wp_date( 'd/m/Y', $refund['deadline'] ) ) . ' (' . esc_html( $refund['window'] ) . ' ημέρες από την πληρωμή). Με την επιστροφή οι άδειες ακυρώνονται και οι εταιρικές σελίδες αποσύρονται.'; ?></p></div></div>
					<?php if ( $refund['available'] ) : ?>
					<button class="mbcp-refund-open" type="button" data-mbcp-refund-open aria-expanded="false">Υποβολή αιτήματος επιστροφής</button>
					<form method="post" class="mbcp-refund-form" data-mbcp-refund-form hidden>
						<?php wp_nonce_field( 'mbcp_submit_refund_request', 'mbcp_nonce' ); ?><input type="hidden" name="mbcp_action" value="submit_refund_request"><input type="hidden" name="refund_order_id" value="<?php echo esc_attr( $refund_order->get_id() ); ?>">
						<div class="mbcp-refund-summary"><strong>Τα στοιχεία που θα σταλούν μαζί με το αίτημα</strong><dl><?php foreach ( MBCP_WooCommerce::refund_details( $user_id, $refund_order ) as $refund_label => $refund_value ) : ?><dt><?php echo esc_html( $refund_label ); ?></dt><dd><?php echo esc_html( '' !== $refund_value ? $refund_value : '—' ); ?></dd><?php endforeach; ?></dl></div>
						<fieldset class="mbcp-refund-reasons"><legend>Γιατί ζητάτε επιστροφή χρημάτων; *</legend><?php foreach ( MBCP_WooCommerce::refund_reasons() as $reason_key => $reason_label ) : ?><label><input type="radio" name="refund_reason" value="<?php echo esc_attr( $reason_key ); ?>" required data-mbcp-refund-reason><span><?php echo esc_html( $reason_label ); ?></span></label><?php endforeach; ?></fieldset>
						<div class="mbcp-field"><label for="mbcp-refund-comment">Αιτιολόγηση <small data-mbcp-refund-optional>(προαιρετικό)</small></label><textarea id="mbcp-refund-comment" name="refund_comment" rows="4" maxlength="2000" placeholder="Περιγράψτε, αν θέλετε, τι σας οδήγησε στο αίτημα" data-mbcp-refund-comment></textarea></div>
						<div class="mbcp-refund-actions"><button type="button" data-mbcp-refund-cancel>Ακύρωση</button><button class="mbcp-primary" type="submit">Αποστολή αιτήματος</button></div>
					</form>
					<?php endif; ?>
				</section>
				<?php endif; ?>
			</section>

			<section class="mbcp-support-panel is-hidden" data-mbcp-panel="support">
				<header class="mbcp-support-head"><div><span>Κέντρο υποστήριξης</span><h1>Συνομιλίες υποστήριξης</h1><p>Στείλτε ένα νέο αίτημα και παρακολουθήστε ολόκληρη τη συζήτηση με την ομάδα μας.</p></div><?php echo MBCP_Support_Hours::badge_html( 'customer' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><i><?php echo $icon( 'support' ); ?></i></header>
				<div class="mbcp-support-layout">
					<form method="post" class="mbcp-ticket-create">
						<?php wp_nonce_field( 'mbcp_create_ticket', 'mbcp_nonce' ); ?><input type="hidden" name="mbcp_action" value="create_ticket">
						<div><span>Νέο αίτημα</span><h2>Πώς μπορούμε να βοηθήσουμε;</h2><p>Περιγράψτε όσο πιο αναλυτικά γίνεται το θέμα που αντιμετωπίζετε.</p></div>
						<div class="mbcp-field"><label for="mbcp-ticket-subject">Θέμα</label><input id="mbcp-ticket-subject" name="ticket_subject" minlength="4" maxlength="160" required placeholder="Σύντομος τίτλος αιτήματος"></div>
						<div class="mbcp-field"><label for="mbcp-ticket-company">Σχετική εταιρεία <small>(προαιρετικό)</small></label><select id="mbcp-ticket-company" name="ticket_company_id"><option value="0">Γενικό αίτημα</option><?php foreach ( $companies as $ticket_company ) : if ( 'trash' === $ticket_company->post_status ) { continue; } ?><option value="<?php echo esc_attr( $ticket_company->ID ); ?>"><?php echo esc_html( get_the_title( $ticket_company ) ); ?></option><?php endforeach; ?></select></div>
						<div class="mbcp-field"><label for="mbcp-ticket-message">Περιγραφή</label><textarea id="mbcp-ticket-message" name="ticket_message" minlength="10" maxlength="10000" rows="7" required placeholder="Γράψτε εδώ τις λεπτομέρειες…"></textarea></div>
						<button class="mbcp-primary" type="submit">Αποστολή αιτήματος <?php echo $icon( 'send' ); ?></button><small class="mbcp-ticket-email-note">Θα λάβετε ειδοποίηση μέσω email μόλις απαντήσει η ομάδα υποστήριξης.</small>
					</form>
					<section class="mbcp-ticket-archive"><header><div><span>Ιστορικό</span><h2>Τα αιτήματά μου</h2></div><b><?php echo esc_html( count( $tickets ) ); ?></b></header>
						<?php if ( ! $tickets ) : ?><div class="mbcp-ticket-empty"><?php echo $icon( 'support' ); ?><strong>Δεν υπάρχουν tickets</strong><p>Μόλις δημιουργήσετε ένα αίτημα, θα εμφανιστεί εδώ μαζί με τις απαντήσεις.</p></div><?php endif; ?>
						<div class="mbcp-ticket-list">
						<?php foreach ( $tickets as $ticket ) :
							$ticket_status     = MBCP_Tickets::status( $ticket->ID );
							$ticket_company_id = absint( get_post_meta( $ticket->ID, '_mbcp_ticket_company_id', true ) );
						$ticket_replies    = MBCP_Tickets::replies( $ticket->ID );
						$ticket_open       = absint( $_GET['ticket'] ?? 0 ) === $ticket->ID;
						$ticket_initial_deleted = (bool) get_post_meta( $ticket->ID, '_mbcp_initial_message_deleted', true );
						$message_count     = count( $ticket_replies ) + ( $ticket_initial_deleted ? 0 : 1 );
						?>
							<details class="mbcp-ticket-item" data-mbcp-ticket data-mbcp-live-ticket data-ticket-id="<?php echo esc_attr( $ticket->ID ); ?>" data-ticket-status="<?php echo esc_attr( $ticket_status ); ?>" <?php echo $ticket_open ? 'open' : ''; ?>>
								<summary><div><span><?php echo esc_html( MBCP_Tickets::ticket_number( $ticket->ID ) ); ?><?php if ( MBCP_Tickets::is_unread( (int) $ticket->ID, 'customer' ) ) : ?><i class="mbcp-ticket-unread-dot" data-mbcp-ticket-unread-dot title="Νέα απάντηση">Νέα απάντηση</i><?php endif; ?></span><strong><?php echo esc_html( get_the_title( $ticket ) ); ?></strong><small data-mbcp-ticket-meta data-company="<?php echo $ticket_company_id ? esc_attr( get_the_title( $ticket_company_id ) ) : ''; ?>"><?php echo $ticket_company_id ? esc_html( get_the_title( $ticket_company_id ) ) . ' · ' : ''; ?><?php echo esc_html( $message_count ); ?> <?php echo 1 === $message_count ? 'μήνυμα' : 'μηνύματα'; ?> · ενημερώθηκε <?php echo esc_html( human_time_diff( get_post_modified_time( 'U', true, $ticket ), current_time( 'timestamp', true ) ) ); ?> πριν</small></div><em data-mbcp-ticket-status class="mbcp-ticket-status mbcp-ticket-status--<?php echo esc_attr( $ticket_status ); ?>"><?php echo esc_html( MBCP_Tickets::statuses()[ $ticket_status ] ); ?></em><i><?php echo $icon( 'chevron' ); ?></i></summary>
								<div class="mbcp-ticket-conversation">
									<div class="mbcp-ticket-thread-body" data-mbcp-ticket-thread aria-live="polite">
									<?php if ( ! $ticket_initial_deleted ) : ?><article class="mbcp-ticket-message is-customer"><span class="mbcp-message-avatar"><?php echo get_avatar( $current_user->ID, 64, '', '', array( 'class' => 'mbcp-ticket-avatar-image' ) ); ?></span><div class="mbcp-message-content"><header><div><strong><?php echo esc_html( $current_user->display_name ); ?></strong><span>Πελάτης</span></div><time><?php echo esc_html( get_the_date( 'd/m/Y H:i', $ticket ) ); ?></time></header><p><?php echo nl2br( esc_html( $ticket->post_content ) ); ?></p></div></article><?php endif; ?>
									<?php foreach ( $ticket_replies as $ticket_reply ) : $reply_role = (string) get_comment_meta( $ticket_reply->comment_ID, '_mbcp_reply_role', true ); $reply_user = $ticket_reply->user_id ? get_user_by( 'id', (int) $ticket_reply->user_id ) : null; ?><article class="mbcp-ticket-message is-<?php echo esc_attr( $reply_role ); ?>"><span class="mbcp-message-avatar"><img src="<?php echo esc_url( 'admin' === $reply_role ? MBCP_Tickets::support_avatar_url( $reply_user, 64 ) : get_avatar_url( $ticket_reply->user_id ?: $ticket_reply->comment_author_email, array( 'size' => 64 ) ) ); ?>" alt=""></span><div class="mbcp-message-content"><header><div><strong><?php echo esc_html( 'admin' === $reply_role ? MBCP_Tickets::support_name( $reply_user ) : $current_user->display_name ); ?></strong><span><?php echo 'admin' === $reply_role ? 'MyBusiness Support' : 'Πελάτης'; ?></span></div><time><?php echo esc_html( get_comment_date( 'd/m/Y H:i', $ticket_reply ) ); ?></time></header><p><?php echo nl2br( esc_html( $ticket_reply->comment_content ) ); ?></p></div></article><?php endforeach; ?>
									</div>
									<p class="mbcp-ticket-reopen-note" <?php echo 'closed' === $ticket_status ? '' : 'hidden'; ?>><strong>Η συνομιλία είναι κλειστή.</strong> Στείλτε νέο μήνυμα για να ανοίξει ξανά αυτόματα.</p><form method="post" class="mbcp-ticket-reply" data-mbcp-chat-form data-mbcp-role="customer" data-mbcp-author="<?php echo esc_attr( $current_user->display_name ); ?>" data-mbcp-avatar="<?php echo esc_url( get_avatar_url( $current_user->ID, array( 'size' => 80, 'default' => 'mystery' ) ) ); ?>"><?php wp_nonce_field( 'mbcp_reply_ticket', 'mbcp_nonce' ); ?><input type="hidden" name="mbcp_action" value="reply_ticket"><input type="hidden" name="ticket_id" value="<?php echo esc_attr( $ticket->ID ); ?>"><label for="mbcp-ticket-reply-<?php echo esc_attr( $ticket->ID ); ?>"><?php echo 'closed' === $ticket_status ? 'Νέο μήνυμα προς την υποστήριξη' : 'Απάντηση προς την υποστήριξη'; ?></label><textarea id="mbcp-ticket-reply-<?php echo esc_attr( $ticket->ID ); ?>" name="ticket_reply" rows="4" maxlength="10000" required placeholder="Γράψτε το μήνυμά σας…"></textarea><div class="mbcp-ticket-reply-actions"><small>Ctrl + Enter για αποστολή</small><button class="mbcp-primary" type="submit"><?php echo 'closed' === $ticket_status ? 'Αποστολή και άνοιγμα ξανά' : 'Αποστολή'; ?> <?php echo $icon( 'send' ); ?></button></div></form>
								</div>
							</details>
						<?php endforeach; ?>
						</div>
					</section>
				</div>
			</section>

			<section class="mbcp-profile-panel is-hidden" data-mbcp-panel="profile">
				<header><span>Ο λογαριασμός μου</span><h1>Επεξεργασία προφίλ</h1><p>Τα στοιχεία αυτά αφορούν τον προσωπικό σας λογαριασμό στο Panel Διαχείρισης.</p></header>
				<form method="post" enctype="multipart/form-data" class="mbcp-profile-form">
					<?php wp_nonce_field( 'mbcp_update_profile', 'mbcp_nonce' ); ?><input type="hidden" name="mbcp_action" value="update_profile">
					<div class="mbcp-profile-photo"><div><?php echo $profile_avatar( 112, 'mbcp-user-avatar--profile' ); ?><span><?php echo $icon( 'camera' ); ?></span></div><div class="mbcp-profile-photo-controls"><label><strong>Εικόνα προφίλ</strong><small>JPG, PNG ή WebP έως 3 MB</small><input type="file" name="profile_avatar" accept="image/jpeg,image/png,image/webp"><b data-mbcp-file-label><?php echo $profile_has_photo ? 'Αλλαγή φωτογραφίας' : 'Επιλογή φωτογραφίας'; ?></b></label><?php if ( $profile_has_photo ) : ?><label class="mbcp-avatar-remove"><input type="checkbox" name="remove_profile_avatar" value="1"><span><?php echo $icon( 'trash' ); ?> Αφαίρεση φωτογραφίας</span></label><?php endif; ?></div></div>
					<input type="hidden" name="display_name" value="<?php echo esc_attr( $current_user->display_name ); ?>"><div class="mbcp-profile-fields"><div class="mbcp-field"><label for="mbcp-first-name">Όνομα</label><input id="mbcp-first-name" name="first_name" value="<?php echo esc_attr( $current_user->first_name ); ?>" autocomplete="given-name"></div><div class="mbcp-field"><label for="mbcp-last-name">Επώνυμο</label><input id="mbcp-last-name" name="last_name" value="<?php echo esc_attr( $current_user->last_name ); ?>" autocomplete="family-name"></div><div class="mbcp-field"><label for="mbcp-username">Username</label><input id="mbcp-username" value="<?php echo esc_attr( $current_user->user_login ); ?>" autocomplete="username" readonly><small>Χρησιμοποιείται για τη σύνδεση και δεν αλλάζει από εδώ.</small></div><div class="mbcp-field"><label for="mbcp-profile-email">Email σύνδεσης</label><input id="mbcp-profile-email" required type="email" name="user_email" value="<?php echo esc_attr( $current_user->user_email ); ?>" autocomplete="email"><small>Η νέα διεύθυνση θα χρησιμοποιείται και στην επόμενη σύνδεση.</small></div><div class="mbcp-field"><label for="mbcp-profile-phone">Τηλέφωνο</label><input id="mbcp-profile-phone" type="tel" name="phone" value="<?php echo esc_attr( $profile_phone ); ?>" autocomplete="tel"></div><div class="mbcp-field"><label for="mbcp-profile-job">Ιδιότητα</label><input id="mbcp-profile-job" name="job_title" value="<?php echo esc_attr( $profile_job ); ?>" placeholder="π.χ. Διαχειριστής εταιρείας"></div></div>
					<?php if ( ! $is_demo && MBCP_WooCommerce::billing_available() ) : ?><input type="hidden" name="mbcp_billing" value="1"><?php echo MBCP_WooCommerce::billing_form_html( $user_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?><?php endif; ?>
					<div class="mbcp-profile-actions"><button class="mbcp-primary" type="submit">Αποθήκευση προφίλ <?php echo $icon( 'external' ); ?></button></div>
				</form>
			</section>

			<section id="new-company" class="mbcp-create-view is-hidden" data-mbcp-panel="new-company">
				<div class="mbcp-welcome"><span class="mbcp-kicker">Νέα εταιρική παρουσία</span><h1>Δημιουργήστε τη σελίδα<br>της εταιρείας σας.</h1><p>Επωνυμία και διεύθυνση σελίδας για να ξεκινήσετε. Τα στοιχεία, τα έγγραφα και το layout τα ορίζετε στα επόμενα βήματα.</p></div>
				<?php if ( ! $templates ) : ?><div class="mbcp-alert">Δεν υπάρχουν διαθέσιμα πρότυπα εμφάνισης. Ο διαχειριστής πρέπει πρώτα να ενεργοποιήσει τουλάχιστον ένα.</div>
				<?php elseif ( ! current_user_can( 'manage_options' ) && 'Ενεργό' !== (string) ( $plan['status'] ?? '' ) ) : ?><div class="mbcp-alert">Το πακέτο σας δεν είναι ενεργό. Απαιτείται νέα αγορά ή ετήσια ανανέωση πριν δημιουργήσετε εταιρική σελίδα.</div>
				<?php elseif ( ! current_user_can( 'manage_options' ) && $credits < 1 ) : ?><div class="mbcp-alert">Δεν υπάρχει διαθέσιμη ετήσια άδεια. Κάθε εταιρεία που δημιουργείται υπολογίζεται ως μία ενεργοποίηση για όλη τη διάρκεια του πακέτου, ακόμη κι αν μεταφερθεί αργότερα στον κάδο.</div>
				<?php else : ?>
				<form method="post" class="mbcp-create-card">
					<?php wp_nonce_field( 'mbcp_create_company', 'mbcp_nonce' ); ?><input type="hidden" name="mbcp_action" value="create_company">
					<?php if ( $is_demo ) : ?><div class="mbcp-demo-autofill-intro"><div><strong>Θέλετε να ξεκινήσετε αμέσως;</strong><span>Συμπληρώστε αυτόματα τα αρχικά στοιχεία μιας φανταστικής εταιρείας.</span></div><button type="button" data-mbcp-demo-fill-create>Χρήση δοκιμαστικής εταιρείας</button></div><?php endif; ?>
					<div class="mbcp-field"><label for="mbcp-new-name">Επωνυμία εταιρείας</label><div class="mbcp-control"><span>◆</span><input id="mbcp-new-name" required name="legal_name" autocomplete="organization" placeholder="π.χ. Fantastic Μονοπρόσωπη ΙΚΕ"></div></div>
					<div class="mbcp-field"><label for="mbcp-new-domain">Διεύθυνση εταιρικής σελίδας</label><div class="mbcp-control mbcp-control--domain"><span>⌁</span><input id="mbcp-new-domain" required minlength="3" maxlength="63" pattern="[a-zA-Z0-9-]+" name="subdomain" placeholder="fantastic"><em>.<?php echo esc_html( MBCP_Plugin::base_domain() ); ?></em></div><small><?php echo $is_demo ? 'Θα προστεθούν αυτόματα το πρόθεμα demo- και ένας τυχαίος κωδικός.' : 'Λατινικοί χαρακτήρες, αριθμοί και παύλες.'; ?></small></div>
					<div class="mbcp-license-confirmation"><?php echo $is_demo ? 'Η δοκιμαστική εταιρεία δεν καταναλώνει κανονική άδεια και διαγράφεται αυτόματα όταν λήξει η demo συνεδρία.' : 'Με τη δημιουργία θα χρησιμοποιηθεί μία ετήσια άδεια. Η άδεια δεν επιστρέφεται αν η εταιρεία διαγραφεί.'; ?></div><button class="mbcp-primary mbcp-primary--wide" type="submit">Δημιουργία και συνέχεια <span>→</span></button>
				</form><?php endif; ?>
			</section>

			<section id="documentation" class="mbcp-documentation is-hidden" data-mbcp-panel="documentation">
				<header class="mbcp-doc-hero"><div><span class="mbcp-kicker">Κέντρο βοήθειας</span><h1>Οδηγίες χρήσης</h1><p>Όλα όσα χρειάζεστε για να δημιουργήσετε, να ενημερώσετε και να δημοσιεύσετε σωστά την εταιρική σας σελίδα.</p></div><button class="mbcp-primary" type="button" data-mbcp-toggle="new-company">＋ Νέα εταιρεία</button></header>
				<div class="mbcp-doc-steps"><article><i>1</i><div><strong>Δημιουργήστε εταιρεία</strong><p>Συμπληρώστε επωνυμία και επιλέξτε διαθέσιμο subdomain. Το layout επιλέγεται στο τελευταίο βήμα.</p></div></article><article><i>2</i><div><strong>Προσθέστε τα στοιχεία</strong><p>Καταχωρίστε ΓΕΜΗ, κύριο και δευτερεύοντες ΚΑΔ, έδρα και στοιχεία επικοινωνίας.</p></div></article><article><i>3</i><div><strong>Ανεβάστε έγγραφα</strong><p>Προσθέστε λογότυπο, καταστατικό, ισολογισμούς και ανακοινώσεις PDF.</p></div></article><article><i>4</i><div><strong>Δημοσιεύστε</strong><p>Μόλις ολοκληρωθούν τα υποχρεωτικά πεδία, η σελίδα ενεργοποιείται στο subdomain.</p></div></article></div>
				<div class="mbcp-doc-grid">
					<article><span class="mbcp-doc-icon">✦</span><h2>Επεξεργασία εταιρείας</h2><ol><li>Ανοίξτε την αρχική οθόνη του workspace.</li><li>Επιλέξτε <strong>Επεξεργασία εταιρείας</strong>.</li><li>Μετακινηθείτε στα τέσσερα βήματα της φόρμας.</li><li>Πατήστε <strong>Αποθήκευση & δημοσίευση</strong>.</li></ol><p class="mbcp-doc-note">Ο δείκτης προόδου ενημερώνεται ζωντανά καθώς συμπληρώνετε τα βασικά πεδία.</p></article>
					<article><span class="mbcp-doc-icon">PDF</span><h2>Πρακτικά ΔΣ, ισολογισμοί & ανακοινώσεις</h2><ol><li>Ανοίξτε την εταιρεία και την ενότητα <strong>Έγγραφα</strong>, την τελευταία στη μπάρα βημάτων.</li><li>Ανεβάστε, αν θέλετε, το καταστατικό (προαιρετικό).</li><li>Για νέα αρχεία επιλέξτε κατηγορία, γράψτε τον δημόσιο τίτλο και επιλέξτε το PDF.</li><li>Ορίστε τη σειρά εμφάνισης σύροντας τα αρχεία από τη λαβή ή με τα βέλη· αποθηκεύεται αυτόματα.</li></ol><p class="mbcp-doc-note">Τα αρχεία μπορούν να εμφανίζονται στη δημόσια σελίδα ως κουμπιά, panels ή accordion. Κάθε νέο PDF δημιουργεί αυτόματα ένα νέο στοιχείο.</p></article>
					<article class="mbcp-doc-wide"><span class="mbcp-doc-icon">≡</span><h2>Menu εταιρικής σελίδας</h2><p>Στο βήμα «Εμφάνιση» ενεργοποιείτε μόνο τις ενότητες που υποστηρίζει το επιλεγμένο πρότυπο εμφάνισης.</p><div class="mbcp-doc-menu"><span>Αρχική <code>mb-home</code></span><span>Προφίλ <code>mb-profile</code></span><span>Στοιχεία Εταιρείας <code>mb-company-details</code></span><span>Ανακοινώσεις <code>mb-announcements</code></span><span>Επικοινωνία <code>mb-contact</code></span></div></article>
					<article><span class="mbcp-doc-icon"><?php echo $icon( 'image' ); ?></span><h2>Πρότυπο και λογότυπο</h2><p>Τα πρότυπα εμφάνισης δημιουργούνται από τον διαχειριστή. Εσείς επιλέγετε ένα από τα διαθέσιμα σχέδια και μπορείτε να το αλλάξετε αργότερα, χωρίς να καταχωρίσετε ξανά τα στοιχεία της εταιρείας.</p><p>Το λογότυπο δέχεται JPG, PNG ή WebP έως 5 MB.</p></article>
					<article><span class="mbcp-doc-icon"><?php echo $icon( 'restore' ); ?></span><h2>Διαγραφή & επαναφορά</h2><p>Η διαγραφή μεταφέρει την εταιρεία στον κάδο για 30 ημέρες. Μέχρι τότε μπορείτε να την επαναφέρετε και το subdomain παραμένει δεσμευμένο.</p><p class="mbcp-doc-note">Μετά τις 30 ημέρες γίνεται οριστική διαγραφή. Η άδεια που καταναλώθηκε δεν επιστρέφεται· διορθώσεις λανθασμένης ενεργοποίησης γίνονται μόνο από τον διαχειριστή.</p></article>
					<article><span class="mbcp-doc-icon"><?php echo $icon( 'shield' ); ?></span><h2>Σύνδεση & ασφάλεια</h2><p>Η σύνδεση πραγματοποιείται από την ειδική σελίδα εισόδου πελατών. Αφού καταχωρίσετε το όνομα χρήστη ή το email και τον κωδικό πρόσβασής σας, θα λάβετε έναν εξαψήφιο κωδικό επαλήθευσης στο email σας και θα μεταφερθείτε απευθείας στο Panel Διαχείρισης.</p><p class="mbcp-doc-note">Για την ασφάλεια του λογαριασμού σας, ο κωδικός επαλήθευσης ισχύει για 10 λεπτά και μπορεί να χρησιμοποιηθεί μόνο μία φορά.</p></article>
					<article><span class="mbcp-doc-icon"><?php echo $icon( 'support' ); ?></span><h2>Υποστήριξη & tickets</h2><p>Από το menu «Υποστήριξη» δημιουργείτε νέο ticket, το συνδέετε προαιρετικά με μια εταιρεία και βλέπετε όλες τις απαντήσεις στο ίδιο νήμα.</p><p class="mbcp-doc-note">Όταν η ομάδα υποστήριξης απαντήσει, θα λάβετε email και η απάντηση θα παραμείνει διαθέσιμη στο ιστορικό του Panel Διαχείρισης.</p></article>
				</div>
			</section>

			<section id="changelog" class="mbcp-changelog is-hidden" data-mbcp-panel="changelog">
				<header class="mbcp-changelog-hero"><div><span class="mbcp-kicker">Ιστορικό εκδόσεων</span><h1>Τι νέο υπάρχει στο MyBusiness</h1><p>Πλήρης καταγραφή των λειτουργικών αλλαγών και βελτιώσεων του Panel Διαχείρισης.</p></div><strong>Τρέχουσα έκδοση <b>v<?php echo esc_html( MBCP_VERSION ); ?></b></strong></header>
				<div class="mbcp-changelog-groups">
					<?php foreach ( $changelog_groups as $major_version => $major_releases ) : ?>
					<details class="mbcp-changelog-group" <?php echo '4' === (string) $major_version ? 'open' : ''; ?>><summary><span>Έκδοση <?php echo esc_html( $major_version ); ?>.x</span><b><?php echo esc_html( count( $major_releases ) ); ?> releases</b></summary><div class="mbcp-changelog-list">
						<?php foreach ( $major_releases as $release_version => $release_notes ) : ?><article class="<?php echo MBCP_VERSION === $release_version ? 'is-current' : ''; ?>"><div><strong>v<?php echo esc_html( $release_version ); ?></strong><?php if ( MBCP_VERSION === $release_version ) : ?><em>Τρέχουσα</em><?php endif; ?></div><p><?php echo esc_html( $release_notes ); ?></p></article><?php endforeach; ?>
					</div></details>
					<?php endforeach; ?>
				</div>
			</section>

			<?php if ( $selected ) :
				$company       = get_post( $selected );
				$template_id   = absint( get_post_meta( $selected, '_mbcp_template_page_id', true ) );
				$statute_id    = absint( get_post_meta( $selected, '_mbcp_statute_id', true ) );
				$logo_id       = absint( get_post_meta( $selected, '_mbcp_logo_id', true ) );
				$selected_menu = get_post_meta( $selected, '_mbcp_menu_items', true );
				$selected_menu = MBCP_Content::normalize_menu( $selected_menu );
				$font_options   = MBCP_Content::font_options();
				$font_family    = sanitize_key( (string) get_post_meta( $selected, '_mbcp_font_family', true ) );
				$font_family    = isset( $font_options[ $font_family ] ) ? $font_family : 'geologica';
				$members       = get_post_meta( $selected, '_mbcp_members', true );
				$members       = is_array( $members ) && $members ? $members : array( array( 'name' => '', 'position' => '', 'participation' => '' ) );
				$secondary_kads = get_post_meta( $selected, '_mbcp_secondary_kads', true );
				$secondary_kads = is_array( $secondary_kads ) && $secondary_kads ? $secondary_kads : array( array( 'code' => '', 'description' => '' ) );
				$legal_forms = MBCP_Content::legal_form_options();
				$tax_offices = MBCP_Content::tax_office_options();
				$current_legal_form = (string) get_post_meta( $selected, '_mbcp_legal_form', true );
				$current_tax_office = (string) get_post_meta( $selected, '_mbcp_tax_office', true );
				$requires_policy_acceptance = ! $is_demo && 'publish' !== get_post_status( $selected );
				$completion = MBCP_Dashboard::completion( $selected, $is_demo );
					$field = static function ( string $key, string $label, string $placeholder = '', string $type = 'text', bool $textarea = false ) use ( $selected ): void {
						$value = (string) get_post_meta( $selected, '_mbcp_' . $key, true );
						$numeric_attributes = array(
							'gemi_number' => ' inputmode="numeric" pattern="[0-9]{1,12}" maxlength="12" data-mbcp-digits="12"',
							'vat_number'  => ' inputmode="numeric" pattern="[0-9]{9}" maxlength="9" data-mbcp-digits="9"',
							'phone'       => ' inputmode="tel" data-mbcp-phone',
						);
						$extra_attributes = $numeric_attributes[ $key ] ?? ''; ?>
						<div class="mbcp-field"><label for="mbcp-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label><?php if ( $textarea ) : ?><textarea id="mbcp-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" rows="4" placeholder="<?php echo esc_attr( $placeholder ); ?>"><?php echo esc_textarea( $value ); ?></textarea><?php else : ?><input id="mbcp-<?php echo esc_attr( $key ); ?>" type="<?php echo esc_attr( $type ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>"<?php echo $extra_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed, internal attribute map. ?>><?php endif; ?></div><?php
					if ( 'company_summary' === $key ) : $full_description = (string) get_post_meta( $selected, '_mbcp_full_description', true ); ?><div class="mbcp-field mbcp-span-2"><label for="mbcp-full-description">Πλήρης Περιγραφή</label><textarea id="mbcp-full-description" name="full_description" rows="9" placeholder="Αναλυτική παρουσίαση της εταιρείας, της ιστορίας, των υπηρεσιών και των στόχων της."><?php echo esc_textarea( $full_description ); ?></textarea></div><?php endif;
				}; ?>
				<section class="mbcp-company-view">
					<header class="mbcp-company-head"><div><div class="mbcp-breadcrumb">‹ <a href="<?php echo esc_url( MBCP_Plugin::dashboard_url() ); ?>">Εταιρικό Workspace</a></div><h1><?php echo esc_html( get_the_title( $company ) ); ?></h1><?php if ( 'publish' === $company->post_status ) : ?><a href="<?php echo esc_url( MBCP_Plugin::company_url( $selected ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( get_post_meta( $selected, '_mbcp_subdomain', true ) ); ?>.<?php echo esc_html( MBCP_Plugin::base_domain() ); ?> ↗</a><?php else : ?><span>Η δημόσια διεύθυνση ενεργοποιείται μετά τη δημοσίευση.</span><?php endif; ?></div><div class="mbcp-head-actions"><span class="mbcp-state mbcp-state--<?php echo esc_attr( $company->post_status ); ?>"><i></i><?php echo 'publish' === $company->post_status ? 'Δημοσιευμένη' : 'Πρόχειρη'; ?></span><button class="mbcp-primary" type="submit" form="mbcp-company-form" data-mbcp-head-save>Αποθήκευση αλλαγών</button></div></header>
										<div data-mbcp-font-picker-source class="mbcp-field mbcp-font-picker" hidden><label for="mbcp-font-family">Γραμματοσειρά εταιρικής σελίδας</label><select id="mbcp-font-family" name="font_family" form="mbcp-company-form"><?php foreach ( $font_options as $font_key => $font ) : ?><option value="<?php echo esc_attr( $font_key ); ?>" <?php selected( $font_family, $font_key ); ?>><?php echo esc_html( $font['label'] ); ?></option><?php endforeach; ?></select><small>Η επιλογή εφαρμόζεται μόνο στη δημόσια σελίδα της συγκεκριμένης εταιρείας.</small></div>
					<div class="mbcp-editor-shell" data-mbcp-editor-shell>
					<div class="mbcp-steps-bar" data-mbcp-summary><nav class="mbcp-steps" aria-label="Βήματα συμπλήρωσης"><button class="is-active" type="button" data-mbcp-step="1"><i>1</i><span><strong>Ταυτότητα</strong><small>Επωνυμία & μητρώο</small></span></button><button type="button" data-mbcp-step="2"><i>2</i><span><strong>Δραστηριότητα</strong><small>ΚΑΔ & παρουσίαση</small></span></button><button type="button" data-mbcp-step="3"><i>3</i><span><strong>Επικοινωνία</strong><small>Έδρα & στοιχεία</small></span></button><button type="button" data-mbcp-step="4"><i>4</i><span><strong>Εμφάνιση</strong><small>Λογότυπο, template & menu</small></span></button><?php /* 4.11.8: τα έγγραφα ως πέμπτη ενότητα, αντί για την παλιά γραμμή καρτελών. */ ?><button type="button" class="mbcp-step-documents" data-mbcp-tab="filings"><i><?php echo $icon( 'file' ); ?></i><span><strong>Έγγραφα</strong><small>Καταστατικό & PDF</small></span></button></nav><button class="mbcp-summary-toggle" type="button" data-mbcp-summary-toggle aria-expanded="false" aria-controls="mbcp-company-summary-pop" aria-label="Σύνοψη εταιρείας: <?php echo esc_attr( $completion ); ?>% ολοκληρωμένο" title="Σύνοψη εταιρείας"><span class="mbcp-mini-ring" data-mbcp-mini-ring style="--progress:<?php echo esc_attr( $completion ); ?>"><svg class="mbcp-ring-svg" viewBox="0 0 36 36" aria-hidden="true" focusable="false"><circle class="mbcp-ring-track" cx="18" cy="18" r="15"/><circle class="mbcp-ring-value" cx="18" cy="18" r="15" pathLength="100"/></svg></span><b data-mbcp-mini-value><?php echo esc_html( $completion ); ?>%</b><?php echo $icon( 'chevron' ); ?></button><div class="mbcp-summary-pop" id="mbcp-company-summary-pop" data-mbcp-summary-pop role="dialog" aria-label="Σύνοψη εταιρείας" hidden><header><strong>Σύνοψη εταιρείας</strong><button type="button" data-mbcp-summary-close aria-label="Κλείσιμο σύνοψης"><?php echo $icon( 'close' ); ?></button></header><div class="mbcp-overview" id="mbcp-company-summary"><article class="mbcp-summary-card"><span>Πακέτο υπηρεσιών</span><strong><?php echo esc_html( $plan['name'] ); ?></strong><small><?php echo esc_html( $plan['status'] ); ?> πακέτο</small></article><article class="mbcp-summary-card"><span>Ανανέωση συνδρομής</span><strong><?php echo $plan['renewal'] ? esc_html( wp_date( 'd M Y', $plan['renewal'] ) ) : 'Χωρίς λήξη'; ?></strong><small><?php echo $plan['renewal'] ? 'Επόμενη ανανέωση' : 'Δεν απαιτείται ανανέωση'; ?></small></article><div class="mbcp-progress-card"><div class="mbcp-progress-ring" data-mbcp-progress-ring style="--progress:<?php echo esc_attr( $completion ); ?>"><svg class="mbcp-ring-svg" viewBox="0 0 36 36" aria-hidden="true" focusable="false"><circle class="mbcp-ring-track" cx="18" cy="18" r="15"/><circle class="mbcp-ring-value" cx="18" cy="18" r="15" pathLength="100"/></svg><span><?php echo esc_html( $completion ); ?>%</span></div><div><strong><?php echo esc_html( $completion ); ?>% ολοκληρωμένο</strong><small data-mbcp-progress-copy><?php echo 100 === $completion ? 'Όλα τα βασικά στοιχεία έχουν συμπληρωθεί.' : 'Η πρόοδος ενημερώνεται ζωντανά καθώς συμπληρώνετε τα πεδία.'; ?></small><div class="mbcp-progress-line"><i style="width:<?php echo esc_attr( $completion ); ?>%"></i></div></div></div></div></div></div>
					<div data-mbcp-tabpanel="details"><form id="mbcp-company-form" method="post" enctype="multipart/form-data" class="mbcp-editor" data-mbcp-wizard>
						<?php wp_nonce_field( 'mbcp_update_company', 'mbcp_nonce' ); ?><input type="hidden" name="mbcp_action" value="update_company"><input type="hidden" name="company_id" value="<?php echo esc_attr( $selected ); ?>">
						<?php if ( $is_demo ) : ?><div class="mbcp-demo-autofill"><div><strong>Γρήγορη συμπλήρωση demo</strong><span>Γεμίζει τα εταιρικά πεδία με ενδεικτικά στοιχεία, τα οποία μπορείτε να επεξεργαστείτε.</span></div><button type="button" data-mbcp-demo-autofill>Συμπλήρωση δοκιμαστικών στοιχείων</button></div><?php endif; ?>
						<div class="mbcp-step-panel" data-mbcp-step-panel="1">
							<div class="mbcp-section-intro"><span>01</span><div><h2>Ταυτότητα εταιρείας</h2><p>Τα βασικά νομικά και φορολογικά στοιχεία που θα εμφανίζονται δημόσια.</p></div></div>
							<div class="mbcp-form-grid">
								<?php $field( 'legal_name', 'Επωνυμία *', 'Πλήρης νομική επωνυμία' ); $field( 'distinctive', 'Διακριτικός τίτλος', 'Εμπορική ονομασία' ); ?>
								<div class="mbcp-field mbcp-choice-field" data-mbcp-combobox><label for="mbcp-legal-form-choice">Νομική μορφή</label><input id="mbcp-legal-form-choice" type="search" name="legal_form" list="mbcp-legal-forms" value="<?php echo esc_attr( $current_legal_form ); ?>" placeholder="Επιλέξτε ή πληκτρολογήστε…" autocomplete="off" data-mbcp-combobox-input><datalist id="mbcp-legal-forms"><?php foreach ( $legal_forms as $legal_form ) : ?><option value="<?php echo esc_attr( $legal_form ); ?>"></option><?php endforeach; ?><option value="Άλλο"></option></datalist><small>Αρχίστε να πληκτρολογείτε για φιλτράρισμα. Για νέα μορφή επιλέξτε «Άλλο» και γράψτε την στο ίδιο πεδίο.</small></div>
								<?php $field( 'gemi_number', 'Αριθμός ΓΕΜΗ', '000000000000' ); $field( 'vat_number', 'ΑΦΜ', '000000000' ); ?>
								<div class="mbcp-field mbcp-choice-field" data-mbcp-combobox><label for="mbcp-tax-office-choice">ΔΟΥ</label><input id="mbcp-tax-office-choice" type="search" name="tax_office" list="mbcp-tax-offices" value="<?php echo esc_attr( $current_tax_office ); ?>" placeholder="Επιλέξτε ή πληκτρολογήστε…" autocomplete="off" data-mbcp-combobox-input><datalist id="mbcp-tax-offices"><?php foreach ( $tax_offices as $tax_office ) : ?><option value="<?php echo esc_attr( $tax_office ); ?>"></option><?php endforeach; ?><option value="Άλλο"></option></datalist><small>Η λίστα φιλτράρεται καθώς πληκτρολογείτε. Για διαφορετική ΔΟΥ επιλέξτε «Άλλο» και γράψτε την στο ίδιο πεδίο.</small></div>
								<?php $field( 'founding_year', 'Έτος Ίδρυσης', 'π.χ. 2020', 'number' ); $field( 'incorporation_date', 'Ημερομηνία Σύστασης', '', 'date' ); $field( 'company_capital', 'Εταιρικό Κεφάλαιο', 'π.χ. 10.000,00 €' ); ?>
							</div>
							<div class="mbcp-step-actions"><span></span><button type="button" class="mbcp-next" data-mbcp-next>Επόμενο: Δραστηριότητα →</button></div>
						</div>
						<div class="mbcp-step-panel is-hidden" data-mbcp-step-panel="2">
							<div class="mbcp-section-intro"><span>02</span><div><h2>Δραστηριότητα & μέλη</h2><p>Καταχωρίστε τον κύριο και τους δευτερεύοντες ΚΑΔ με ξεχωριστό αριθμό και περιγραφή.</p></div></div>
							<div class="mbcp-form-grid"><div class="mbcp-span-2"><?php $field( 'business_object_short', 'Αντικείμενο Επιχείρησης (Σύντομο)', 'Περιγράψτε συνοπτικά το βασικό αντικείμενο της επιχείρησης', 'text', true ); ?></div></div>
							<section class="mbcp-kads-editor"><header><div><strong>Κύριος ΚΑΔ</strong><small>Ο βασικός κωδικός δραστηριότητας της εταιρείας.</small></div></header><div class="mbcp-kad-row mbcp-kad-row--primary"><div class="mbcp-field"><label>ΚΑΔ (Αριθμός) *</label><input required type="text" inputmode="decimal" autocomplete="off" name="primary_kad_code" value="<?php echo esc_attr( get_post_meta( $selected, '_mbcp_primary_kad_code', true ) ); ?>" placeholder="π.χ. 62.01.11.00" pattern="[0-9]+(?:\.[0-9]+)*" data-mbcp-kad-code></div><div class="mbcp-field"><label>Περιγραφή *</label><input required name="primary_kad_description" value="<?php echo esc_attr( get_post_meta( $selected, '_mbcp_primary_kad_description', true ) ); ?>" placeholder="Περιγραφή κύριας δραστηριότητας"></div></div></section>
							<section class="mbcp-kads-editor" data-mbcp-kads><header><div><strong>Δευτερεύοντες ΚΑΔ</strong><small>Προσθέστε όσους επιπλέον κωδικούς δραστηριότητας χρειάζονται.</small></div><button type="button" data-mbcp-add-kad>＋ Προσθήκη ΚΑΔ</button></header><div class="mbcp-kad-rows" data-mbcp-kad-rows><?php foreach ( $secondary_kads as $kad ) : ?><div class="mbcp-kad-row"><div class="mbcp-field"><label>ΚΑΔ (Αριθμός)</label><input name="secondary_kad_codes[]" value="<?php echo esc_attr( $kad['code'] ?? '' ); ?>" placeholder="π.χ. 62.02.30.00" inputmode="decimal" pattern="[0-9]+(?:\.[0-9]+)*" data-mbcp-kad-code></div><div class="mbcp-field"><label>Περιγραφή</label><input name="secondary_kad_descriptions[]" value="<?php echo esc_attr( $kad['description'] ?? '' ); ?>" placeholder="Περιγραφή δραστηριότητας"></div><button type="button" class="mbcp-remove-kad" data-mbcp-remove-kad aria-label="Αφαίρεση ΚΑΔ">×</button></div><?php endforeach; ?></div><template id="mbcp-kad-row-template"><div class="mbcp-kad-row"><div class="mbcp-field"><label>ΚΑΔ (Αριθμός)</label><input name="secondary_kad_codes[]" placeholder="π.χ. 62.02.30.00" inputmode="decimal" pattern="[0-9]+(?:\.[0-9]+)*" data-mbcp-kad-code></div><div class="mbcp-field"><label>Περιγραφή</label><input name="secondary_kad_descriptions[]" placeholder="Περιγραφή δραστηριότητας"></div><button type="button" class="mbcp-remove-kad" data-mbcp-remove-kad aria-label="Αφαίρεση ΚΑΔ">×</button></div></template></section>
							<div class="mbcp-form-grid"><div class="mbcp-span-2"><?php $field( 'company_summary', 'Σύντομη Περιγραφή', 'Μια σύντομη περιγραφή της εταιρείας και του αντικειμένου της', 'text', true ); ?></div></div>
							<section class="mbcp-members-editor" data-mbcp-members><header><div><strong>Μέλη εταιρείας</strong><small>Προσθέστε ονοματεπώνυμο, θέση και ποσοστό συμμετοχής.</small></div><button type="button" data-mbcp-add-member>＋ Προσθήκη μέλους</button></header><div class="mbcp-member-rows" data-mbcp-member-rows><?php foreach ( $members as $member ) : ?><div class="mbcp-member-row"><div class="mbcp-field"><label>Ονοματεπώνυμο</label><input name="member_names[]" value="<?php echo esc_attr( $member['name'] ?? '' ); ?>" placeholder="π.χ. Μαρία Παπαδοπούλου"></div><div class="mbcp-field"><label>Θέση</label><input name="member_positions[]" value="<?php echo esc_attr( $member['position'] ?? '' ); ?>" placeholder="π.χ. Διαχειρίστρια"></div><div class="mbcp-field"><label>Συμμετοχή</label><input name="member_participations[]" value="<?php echo esc_attr( $member['participation'] ?? '' ); ?>" placeholder="π.χ. 50%"></div><button type="button" class="mbcp-remove-member" data-mbcp-remove-member aria-label="Αφαίρεση μέλους">×</button></div><?php endforeach; ?></div><template id="mbcp-member-row-template"><div class="mbcp-member-row"><div class="mbcp-field"><label>Ονοματεπώνυμο</label><input name="member_names[]" placeholder="π.χ. Μαρία Παπαδοπούλου"></div><div class="mbcp-field"><label>Θέση</label><input name="member_positions[]" placeholder="π.χ. Διαχειρίστρια"></div><div class="mbcp-field"><label>Συμμετοχή</label><input name="member_participations[]" placeholder="π.χ. 50%"></div><button type="button" class="mbcp-remove-member" data-mbcp-remove-member aria-label="Αφαίρεση μέλους">×</button></div></template></section>
							<div class="mbcp-step-actions"><button type="button" data-mbcp-prev>← Πίσω</button><button type="button" class="mbcp-next" data-mbcp-next>Επόμενο: Επικοινωνία →</button></div>
						</div>
						<div class="mbcp-step-panel is-hidden" data-mbcp-step-panel="3"><div class="mbcp-section-intro"><span>03</span><div><h2>Έδρα & επικοινωνία</h2><p>Τα στοιχεία με τα οποία οι επισκέπτες μπορούν να βρουν και να επικοινωνήσουν με την εταιρεία.</p></div></div><div class="mbcp-form-grid"><div class="mbcp-span-2"><?php $field( 'address', 'Έδρα / Διεύθυνση', 'Οδός, αριθμός, ΤΚ, πόλη', 'text', true ); ?></div><?php $field( 'phone', 'Τηλέφωνο', '+30 210 0000000', 'tel' ); $field( 'email', 'Email', 'info@company.gr', 'email' ); ?></div><section class="mbcp-social-editor"><header><div><strong>Social media &amp; εξωτερικοί σύνδεσμοι</strong><small>Στη δημόσια σελίδα εμφανίζονται μόνο τα δίκτυα που έχουν συμπληρωμένο σύνδεσμο.</small></div></header><div class="mbcp-social-fields"><?php foreach ( MBCP_Content::social_networks() as $social_key => $social_network ) : ?><div class="mbcp-field"><label for="mbcp-social-<?php echo esc_attr( $social_key ); ?>"><?php echo esc_html( $social_network['label'] ); ?></label><input id="mbcp-social-<?php echo esc_attr( $social_key ); ?>" type="url" inputmode="url" name="social_links[<?php echo esc_attr( $social_key ); ?>]" value="<?php echo esc_attr( get_post_meta( $selected, '_mbcp_social_' . $social_key, true ) ); ?>" placeholder="<?php echo esc_attr( $social_network['placeholder'] ); ?>"></div><?php endforeach; ?></div><p class="mbcp-social-shortcode-note">Για εμφάνιση στο YOOtheme layout χρησιμοποιήστε το shortcode <code>[mb_company_socials]</code>.</p></section><div class="mbcp-step-actions"><button type="button" data-mbcp-prev>← Πίσω</button><button type="button" class="mbcp-next" data-mbcp-next>Επόμενο: Εμφάνιση →</button></div></div>
						<div class="mbcp-step-panel is-hidden" data-mbcp-step-panel="4"><div class="mbcp-section-intro"><span>04</span><div><h2>Εμφάνιση</h2><p>Ανεβάστε το λογότυπο, επιλέξτε το πρότυπο εμφάνισης και ρυθμίστε το menu.</p></div></div><?php /* 4.11.8: πρώτα το λογότυπο, μετά το πρότυπο· το καταστατικό μεταφέρθηκε στα Έγγραφα. */ ?><div class="mbcp-upload mbcp-logo-upload"><span class="mbcp-upload-icon"><?php echo $is_demo ? '<img src="' . esc_url( MBCP_URL . 'assets/demo/demo-company-logo.svg' ) . '" alt="Aetherion Digital">' : ( $logo_id ? wp_get_attachment_image( $logo_id, 'medium', false, array( 'alt' => '' ) ) : '◎' ); ?></span><div><strong>Λογότυπο εταιρείας</strong><small><?php echo $is_demo ? 'Προεπιλεγμένο demo logo · η μεταφόρτωση είναι απενεργοποιημένη' : 'JPG, PNG ή WebP έως 5 MB'; ?></small><?php if ( $logo_id && ! $is_demo ) : ?><a href="<?php echo esc_url( wp_get_attachment_url( $logo_id ) ); ?>" target="_blank" rel="noopener">Προβολή λογοτύπου ↗</a><?php endif; ?></div><label><input type="file" name="logo" accept="image/jpeg,image/png,image/webp" data-existing="<?php echo ( $is_demo || $logo_id ) ? '1' : '0'; ?>" <?php disabled( $is_demo ); ?>><span><?php echo $is_demo ? 'Προεπιλεγμένο' : ( $logo_id ? 'Αντικατάσταση' : 'Επιλογή εικόνας' ); ?></span></label></div><div class="mbcp-field"><label>Πρότυπο εμφάνισης</label><?php $render_template_picker( $template_id, $selected ); ?></div><fieldset class="mbcp-menu-select"><legend>Menu πλοήγησης</legend><p>Επιλέξτε τις ενότητες που θα εμφανίζονται στο smooth-scroll menu.</p><div><?php foreach ( MBCP_Content::menu_items() as $key => $item ) : ?><label><input type="checkbox" name="menu_items[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $selected_menu, true ) ); ?>><span><i>✓</i><?php echo esc_html( $item['label'] ); ?></span></label><?php endforeach; ?></div></fieldset><div class="mbcp-step-actions"><button type="button" data-mbcp-prev>← Πίσω</button><button class="mbcp-primary" type="submit">Αποθήκευση & δημοσίευση <span>✓</span></button></div></div>
						<?php if ( $requires_policy_acceptance ) : ?><div class="mbcp-policy-consent" data-mbcp-policy-consent><label><input type="checkbox" name="mbcp_publication_policy_acceptance" value="1" required><span>Δηλώνω ότι διάβασα, κατανόησα και αποδέχομαι την <a href="https://mybusiness.gr/politiki-orthis-xrisis-kai-ypefthinis-dimosiefsis" target="_blank" rel="noopener noreferrer">Πολιτική Ορθής Χρήσης και Υπεύθυνης Δημοσίευσης</a> και αναλαμβάνω την ευθύνη για την ακρίβεια, τη νομιμότητα και το δικαίωμα δημοσίευσης των στοιχείων της εταιρείας.</span></label></div><?php endif; ?>
					</form></div>

					<section class="mbcp-filings-company-switcher is-hidden" data-mbcp-tabpanel="filings">
						<div><strong>Έγγραφα εταιρείας</strong><p>Επιλέξτε την εταιρεία της οποίας τα έγγραφα θέλετε να προβάλετε και να διαχειριστείτε.</p></div>
						<label><span>Επιλεγμένη εταιρεία</span><select data-mbcp-filings-company-select><?php foreach ( $document_companies as $documents_company ) : $documents_url = add_query_arg( array( 'company' => $documents_company->ID, 'mbcp_tab' => 'filings' ), MBCP_Plugin::dashboard_url() ); ?><option value="<?php echo esc_url( $documents_url ); ?>" <?php selected( (int) $documents_company->ID, (int) $selected ); ?>><?php echo esc_html( get_the_title( $documents_company ) ); ?></option><?php endforeach; ?></select></label>
					</section>

					<?php if ( ! $is_demo ) : ?><section class="mbcp-statute-card is-hidden" data-mbcp-tabpanel="filings"><?php /* 4.11.8: το καταστατικό διαχειρίζεται από τα Έγγραφα. */ ?>
						<span class="mbcp-pdf">PDF</span>
						<div class="mbcp-statute-copy"><strong>Καταστατικό εταιρείας <em class="mbcp-optional">(προαιρετικό)</em></strong><small><?php echo $statute_id ? 'Έχει αναρτηθεί · εμφανίζεται στη σελίδα όπου υπάρχει το shortcode του καταστατικού.' : 'Δεν έχει αναρτηθεί. Αρχείο PDF έως ' . esc_html( MBCP_Plugin::setting( 'max_upload_mb', 10 ) ) . ' MB.'; ?></small><?php if ( $statute_id ) : ?><a href="<?php echo esc_url( wp_get_attachment_url( $statute_id ) ); ?>" target="_blank" rel="noopener">Προβολή καταστατικού ↗</a><?php endif; ?></div>
						<form method="post" enctype="multipart/form-data" class="mbcp-statute-actions"><?php wp_nonce_field( 'mbcp_update_statute', 'mbcp_nonce' ); ?><input type="hidden" name="mbcp_action" value="update_statute"><input type="hidden" name="company_id" value="<?php echo esc_attr( $selected ); ?>">
							<label class="mbcp-statute-file"><input type="file" name="statute" accept="application/pdf" data-mbcp-statute-file><span><?php echo $statute_id ? 'Επιλογή νέου PDF' : 'Επιλογή PDF'; ?></span></label>
							<button class="mbcp-primary" type="submit" data-mbcp-statute-submit disabled><?php echo $statute_id ? 'Αντικατάσταση' : 'Ανάρτηση'; ?></button>
							<?php if ( $statute_id ) : ?><button class="mbcp-statute-remove" type="submit" name="statute_remove" value="1" formnovalidate onclick="return confirm('Να αφαιρεθεί το καταστατικό;')"><?php echo $icon( 'trash' ); ?> Αφαίρεση</button><?php endif; ?>
						</form>
					</section><?php endif; ?>

					<div class="is-hidden" data-mbcp-tabpanel="filings"><div class="mbcp-filings-layout"><form method="post" enctype="multipart/form-data" class="mbcp-filing-card mbcp-filing-repeater"><?php wp_nonce_field( 'mbcp_add_filing', 'mbcp_nonce' ); ?><input type="hidden" name="mbcp_action" value="add_filing"><input type="hidden" name="company_id" value="<?php echo esc_attr( $selected ); ?>"><div class="mbcp-section-intro"><span>＋</span><div><h2>Νέα αρχεία PDF</h2><p>Προσθέστε Πρακτικά ΔΣ, ισολογισμούς και ανακοινώσεις. Κάθε αρχείο έχει δικό του δημόσιο τίτλο.</p></div></div><div data-mbcp-filing-rows><div class="mbcp-filing-row"><div class="mbcp-field"><label>Κατηγορία</label><select required name="filing_types[]"><option value="minutes">Πρακτικό ΔΣ</option><option value="balance_sheet">Ισολογισμός</option><option value="announcement">Ανακοίνωση</option><option value="other">Λοιπή ανάρτηση</option></select></div><div class="mbcp-field"><label>Δημόσιος τίτλος</label><input required name="filing_titles[]" placeholder="π.χ. Πρακτικό ΔΣ 01/2026"></div><div class="mbcp-field"><label>Αρχείο PDF</label><input required type="file" name="filing_files[]" accept="application/pdf"></div><button type="button" class="mbcp-remove-row" data-mbcp-remove-row aria-label="Αφαίρεση">×</button></div></div><template id="mbcp-filing-row-template"><div class="mbcp-filing-row"><div class="mbcp-field"><label>Κατηγορία</label><select required name="filing_types[]"><option value="minutes">Πρακτικό ΔΣ</option><option value="balance_sheet">Ισολογισμός</option><option value="announcement">Ανακοίνωση</option><option value="other">Λοιπή ανάρτηση</option></select></div><div class="mbcp-field"><label>Δημόσιος τίτλος</label><input required name="filing_titles[]" placeholder="π.χ. Ισολογισμός 2025"></div><div class="mbcp-field"><label>Αρχείο PDF</label><input required type="file" name="filing_files[]" accept="application/pdf"></div><button type="button" class="mbcp-remove-row" data-mbcp-remove-row aria-label="Αφαίρεση">×</button></div></template><div class="mbcp-filing-actions"><button type="button" class="mbcp-add-row" data-mbcp-add-row>＋ Προσθήκη άλλου PDF</button><button class="mbcp-primary" type="submit">Δημοσίευση αρχείων →</button></div></form><div class="mbcp-filing-list"><div class="mbcp-list-head"><div><h2>Δημοσιευμένα αρχεία</h2><p><?php echo $is_demo ? 'Προβάλετε τα αρχεία της επιλεγμένης εταιρείας.' : 'Μετακινήστε τα αρχεία από τη λαβή ή με τα βέλη για να ορίσετε τη σειρά εμφάνισης (αποθηκεύεται αυτόματα). Από εδώ τα προβάλλετε, τα επεξεργάζεστε και τα διαγράφετε.'; ?></p></div><span class="mbcp-filing-order-status" data-mbcp-filing-order-status role="status" hidden></span></div><?php $filings = get_posts( array( 'post_type' => 'mbcp_filing', 'post_status' => 'publish', 'posts_per_page' => -1, 'meta_key' => '_mbcp_company_id', 'meta_value' => $selected, 'orderby' => MBCP_Dashboard::filing_order() ) ); if ( ! $filings ) : ?><div class="mbcp-empty-state"><span>▤</span><strong>Κανένα αρχείο ακόμη</strong><p>Τα Πρακτικά ΔΣ, οι ισολογισμοί και οι ανακοινώσεις θα εμφανίζονται εδώ.</p></div><?php endif; ?><div class="mbcp-filing-sortable" data-mbcp-filing-sortable data-company="<?php echo esc_attr( $selected ); ?>"><?php foreach ( $filings as $filing ) : $file_id = absint( get_post_meta( $filing->ID, '_mbcp_file_id', true ) ); $filing_type = (string) get_post_meta( $filing->ID, '_mbcp_filing_type', true ); $filing_labels = array( 'minutes' => 'Πρακτικό ΔΣ', 'balance_sheet' => 'Ισολογισμός', 'announcement' => 'Ανακοίνωση', 'other' => 'Λοιπή ανάρτηση' ); ?><article data-mbcp-filing-item="<?php echo esc_attr( $filing->ID ); ?>"><button type="button" class="mbcp-filing-handle" data-mbcp-filing-handle aria-label="Μετακίνηση εγγράφου" title="Σύρετε για αλλαγή σειράς"><svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><path d="M7 5h.01M13 5h.01M7 10h.01M13 10h.01M7 15h.01M13 15h.01" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/></svg></button><span class="mbcp-pdf">PDF</span><div><strong><?php echo esc_html( get_the_title( $filing ) ); ?></strong><small><?php echo esc_html( $filing_labels[ $filing_type ] ?? 'Έγγραφο' ); ?> · <?php echo esc_html( get_the_date( 'd/m/Y', $filing ) ); ?></small></div><div class="mbcp-row-actions"><span class="mbcp-filing-move"><button type="button" data-mbcp-filing-move="up" aria-label="Μετακίνηση πάνω" title="Πάνω">↑</button><button type="button" data-mbcp-filing-move="down" aria-label="Μετακίνηση κάτω" title="Κάτω">↓</button></span><?php if ( $file_id ) : ?><a href="<?php echo esc_url( wp_get_attachment_url( $file_id ) ); ?>" target="_blank" rel="noopener">Προβολή</a><?php endif; ?><?php if ( ! $is_demo ) : ?><button type="button" class="mbcp-filing-edit-toggle" data-mbcp-filing-edit-toggle aria-expanded="false"><svg viewBox="0 0 20 20" width="13" height="13" aria-hidden="true"><path d="M4 14.5V16h1.5l8.6-8.6-1.5-1.5zM12.6 5.9l1.5 1.5 1.4-1.4a1 1 0 0 0 0-1.4l-.1-.1a1 1 0 0 0-1.4 0z" fill="currentColor"/></svg> Επεξεργασία</button><?php endif; ?><form method="post" onsubmit="return confirm('Να διαγραφεί οριστικά η ανάρτηση;')"><?php wp_nonce_field( 'mbcp_delete_filing', 'mbcp_nonce' ); ?><input type="hidden" name="mbcp_action" value="delete_filing"><input type="hidden" name="company_id" value="<?php echo esc_attr( $selected ); ?>"><input type="hidden" name="filing_id" value="<?php echo esc_attr( $filing->ID ); ?>"><button type="submit" aria-label="Διαγραφή"><?php echo $icon( 'trash' ); ?> Διαγραφή</button></form></div><?php if ( ! $is_demo ) : ?><?php /* 4.11.9: η επεξεργασία ανοίγει μέσα στη γραμμή του αρχείου, αντί για χωριστή ενότητα. */ ?><form method="post" enctype="multipart/form-data" class="mbcp-filing-inline-edit" data-mbcp-filing-edit hidden><?php wp_nonce_field( 'mbcp_update_filing', 'mbcp_nonce' ); ?><input type="hidden" name="mbcp_action" value="update_filing"><input type="hidden" name="company_id" value="<?php echo esc_attr( $selected ); ?>"><input type="hidden" name="filing_id" value="<?php echo esc_attr( $filing->ID ); ?>"><div class="mbcp-field"><label>Κατηγορία</label><select required name="filing_type"><?php foreach ( $filing_labels as $filing_label_key => $filing_label ) : ?><option value="<?php echo esc_attr( $filing_label_key ); ?>" <?php selected( $filing_type, $filing_label_key ); ?>><?php echo esc_html( $filing_label ); ?></option><?php endforeach; ?></select></div><div class="mbcp-field"><label>Δημόσιος τίτλος</label><input required name="filing_title" maxlength="200" value="<?php echo esc_attr( get_the_title( $filing ) ); ?>"></div><div class="mbcp-field"><label>Νέο PDF <small>(προαιρετικό)</small></label><input type="file" name="filing_file" accept="application/pdf"></div><div class="mbcp-filing-inline-actions"><button type="button" class="mbcp-filing-edit-cancel" data-mbcp-filing-edit-cancel>Άκυρο</button><button class="mbcp-primary" type="submit">Αποθήκευση</button></div></form><?php endif; ?></article><?php endforeach; ?></div></div></div></div>
					</div>
				</section>
			<?php endif; ?>
		</main>
	</div>
</div>
</div>
