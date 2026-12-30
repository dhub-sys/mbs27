<?php
/**
 * Plugin Name: MyBusiness Company Pages
 * Description: WooCommerce-powered company pages on wildcard subdomains, with a secure frontend dashboard and GEMI document publishing.
 * Version: 4.11.31
 * Author: MyBusiness.gr
 * Text Domain: mybusiness-company-pages
 * Requires at least: 6.4
 * Requires PHP: 8.0
 */

defined( 'ABSPATH' ) || exit;

define( 'MBCP_VERSION', '4.11.31' );
define( 'MBCP_FILE', __FILE__ );
define( 'MBCP_DIR', plugin_dir_path( __FILE__ ) );
define( 'MBCP_URL', plugin_dir_url( __FILE__ ) );

require_once MBCP_DIR . 'includes/class-mbcp-plugin.php';
require_once MBCP_DIR . 'includes/class-mbcp-content.php';
require_once MBCP_DIR . 'includes/class-mbcp-demo.php';
require_once MBCP_DIR . 'includes/class-mbcp-auth.php';
require_once MBCP_DIR . 'includes/class-mbcp-dashboard.php';
require_once MBCP_DIR . 'includes/class-mbcp-subdomains.php';
require_once MBCP_DIR . 'includes/class-mbcp-woocommerce.php';
require_once MBCP_DIR . 'includes/class-mbcp-lifecycle.php';
require_once MBCP_DIR . 'includes/class-mbcp-notifications.php';
require_once MBCP_DIR . 'includes/class-mbcp-tickets.php';
require_once MBCP_DIR . 'includes/class-mbcp-push.php';
require_once MBCP_DIR . 'includes/class-mbcp-support-hours.php';
require_once MBCP_DIR . 'includes/class-mbcp-changelog.php';
require_once MBCP_DIR . 'includes/class-mbcp-admin.php';

register_activation_hook( __FILE__, array( 'MBCP_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MBCP_Plugin', 'deactivate' ) );

MBCP_Plugin::instance();
