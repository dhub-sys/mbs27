<?php
defined( 'ABSPATH' ) || exit;
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex,nofollow,noarchive">
	<meta name="referrer" content="no-referrer">
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'mbcp-standalone-body' ); ?>>
<?php wp_body_open(); ?>
<main id="mbcp-standalone-dashboard">
	<?php echo do_shortcode( '[mybusiness_dashboard]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</main>
<?php wp_footer(); ?>
</body>
</html>
