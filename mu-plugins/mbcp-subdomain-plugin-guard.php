<?php
/**
 * Plugin Name: MyBusiness Subdomain Plugin Guard
 * Description: Prevents FS Marquee from loading on MyBusiness company subdomains.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Detect a single-label company subdomain.
 * This file intentionally avoids depending on the MyBusiness plugin because
 * must-use plugins load before normal WordPress plugins.
 */
function mbcp_guard_is_company_subdomain() {
	$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( trim( (string) $_SERVER['HTTP_HOST'] ) ) : '';
	$host = preg_replace( '/:\d+$/', '', $host );
	$host = rtrim( $host, '.' );
	if ( '' === $host || 'mybusiness.gr' === $host || 'www.mybusiness.gr' === $host ) {
		return false;
	}

	return 1 === preg_match( '/^[a-z0-9-]+\.mybusiness\.gr$/i', $host );
}

function mbcp_guard_regular_plugins( $plugins ) {
	if ( ! mbcp_guard_is_company_subdomain() || ! is_array( $plugins ) ) {
		return $plugins;
	}

	return array_values( array_diff( $plugins, array( 'fs-marquee/fs-marquee.php' ) ) );
}
add_filter( 'option_active_plugins', 'mbcp_guard_regular_plugins', -999999 );

function mbcp_guard_network_plugins( $plugins ) {
	if ( ! mbcp_guard_is_company_subdomain() || ! is_array( $plugins ) ) {
		return $plugins;
	}

	unset( $plugins['fs-marquee/fs-marquee.php'] );
	return $plugins;
}
add_filter( 'site_option_active_sitewide_plugins', 'mbcp_guard_network_plugins', -999999 );
