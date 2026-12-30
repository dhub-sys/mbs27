<?php
defined( 'ABSPATH' ) || exit;
show_admin_bar( false );
$admin_user = wp_get_current_user();
$unread     = MBCP_Tickets::notification_setting( 'support_notify_admin_standalone_visual' ) ? MBCP_Tickets::unread_count( 'admin' ) : 0;
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex,nofollow,noarchive">
	<meta name="referrer" content="same-origin">
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'mbcp-support-admin-body' ); ?>>
<?php wp_body_open(); ?>
<div class="mbcp-support-admin-shell">
	<header class="mbcp-support-admin-bar">
		<a class="mbcp-support-admin-brand" href="<?php echo esc_url( MBCP_Plugin::support_admin_url() ); ?>"><img src="https://mybusiness.gr/wp-content/uploads/2026/09/logo.svg" alt="MyBusiness.gr"><span><strong>Support Control</strong><small>Administrator workspace</small></span></a>
		<nav><a href="<?php echo esc_url( MBCP_Plugin::support_admin_url() ); ?>">Αιτήματα <em data-mbcp-ticket-unread <?php echo $unread ? '' : 'hidden'; ?>><?php echo esc_html( $unread ); ?></em></a><a href="<?php echo esc_url( admin_url( 'admin.php?page=mbcp-hub' ) ); ?>">WordPress Control Panel</a><span><img src="<?php echo esc_url( MBCP_Tickets::support_avatar_url( $admin_user, 76 ) ); ?>" alt=""><b><?php echo esc_html( MBCP_Tickets::support_name( $admin_user ) ); ?></b></span></nav>
	</header>
	<main class="mbcp-support-admin-main"><?php echo do_shortcode( '[mybusiness_support_admin]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></main>
</div>
<?php wp_footer(); ?>
</body>
</html>
