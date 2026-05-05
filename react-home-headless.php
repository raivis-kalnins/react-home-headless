<?php
/**
 * Plugin Name: React Home Headless
 * Description: Runs a React-powered headless homepage from any normal WordPress block theme. Includes WP BBuilder / WP BBTheme friendly REST data, rendered block HTML, SEO, navigation, forms and optional proxy mode.
 * Version: 3.0.0
 * Author: TFA / Raivis Kalnins
 * Text Domain: react-home-headless
 */

if (!defined('ABSPATH')) {
    exit;
}

define('RHH_VERSION', '3.0.0');
define('RHH_FILE', __FILE__);
define('RHH_DIR', plugin_dir_path(__FILE__));
define('RHH_URL', plugin_dir_url(__FILE__));

require_once RHH_DIR . 'includes/class-rhh-core.php';
require_once RHH_DIR . 'includes/class-rhh-rest-api.php';
require_once RHH_DIR . 'includes/class-rhh-admin.php';
require_once RHH_DIR . 'includes/class-rhh-frontend.php';

register_activation_hook(__FILE__, ['RHH_Core', 'activate']);

add_action('plugins_loaded', function () {
    RHH_Core::instance();
    RHH_REST_API::instance();
    RHH_Admin::instance();
    RHH_Frontend::instance();
});
