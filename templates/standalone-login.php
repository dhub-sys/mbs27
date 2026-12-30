<?php
defined( 'ABSPATH' ) || exit;
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex,nofollow,noarchive">
	<meta name="referrer" content="same-origin">
	<?php wp_head(); ?>
	<style id="mbcp-login-font">@import url('https://fonts.googleapis.com/css2?family=Geom&family=Geologica:wght@300..900&display=swap');html body.mbcp-login-body,html body.mbcp-login-body #mbcp-standalone-login,html body.mbcp-login-body #mbcp-standalone-login *{font-family:'Geom','Geologica',Arial,sans-serif!important}</style>
</head>
<body <?php body_class( 'mbcp-standalone-body mbcp-login-body' ); ?>>
<?php wp_body_open(); ?>
<main id="mbcp-login-page">
	<?php echo do_shortcode( '[mybusiness_login]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</main>
<?php wp_footer(); ?>
</body>
</html>
