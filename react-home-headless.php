<?php
/**
 * Plugin Name: React Home Headless Vite
 * Description: Headless-style React home page plugin scaffold with REST API settings endpoint and admin fallback settings page.
 * Version: 1.0.0
 * Author: Raivis Kalnins
 * Text Domain: react-home-headless-vite
 */

if (!defined('ABSPATH')) exit;

define('RHHV_VERSION', '1.0.0');
define('RHHV_PLUGIN_FILE', __FILE__);
define('RHHV_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('RHHV_PLUGIN_URL', plugin_dir_url(__FILE__));
define('RHHV_OPTION_KEY', 'rhhv_home_settings');

require_once RHHV_PLUGIN_DIR . 'includes/api.php';
require_once RHHV_PLUGIN_DIR . 'includes/settings-page.php';

final class RHHV_Plugin {
    private static $instance = null;

    public static function instance() {
        if (self::$instance === null) self::$instance = new self();
        return self::$instance;
    }

    private function __construct() {
        add_action('plugins_loaded', [$this, 'load_textdomain']);
        add_action('init', [$this, 'register_shortcode']);
        add_action('wp_enqueue_scripts', [$this, 'register_assets']);
    }

    public function load_textdomain() {
        load_plugin_textdomain('react-home-headless-vite', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }

    public static function defaults() {
        return [
            'hero' => [
                'eyebrow' => 'Modern React + WordPress',
                'title' => 'Headless-style Home Experience',
                'text' => 'Build a modern homepage powered by WordPress settings and a React frontend.',
                'buttonText' => 'Get Started',
                'buttonUrl' => '#features',
            ],
            'features' => [
                ['title' => 'Fast', 'text' => 'Optimized frontend architecture.'],
                ['title' => 'Flexible', 'text' => 'Use WordPress settings as content source.'],
                ['title' => 'Composable', 'text' => 'React components are easy to extend.'],
            ],
            'cta' => [
                'title' => 'Ready to launch?',
                'text' => 'Use this starter as the base for your new homepage.',
                'buttonText' => 'Contact Us',
                'buttonUrl' => '#contact',
            ],
            'testimonials' => [
                ['name' => 'Alex', 'role' => 'Founder', 'quote' => 'This setup is clean and easy to extend.'],
                ['name' => 'Marta', 'role' => 'Marketing Lead', 'quote' => 'Great starting point for a modern WP + React page.'],
            ],
        ];
    }

    public static function get_settings() {
        $saved = get_option(RHHV_OPTION_KEY, []);
        return wp_parse_args(is_array($saved) ? $saved : [], self::defaults());
    }

    public function register_assets() {
        wp_register_script(
            'rhhv-app',
            RHHV_PLUGIN_URL . 'react-src/main.jsx',
            ['wp-element'],
            RHHV_VERSION,
            true
        );
    }

    public function register_shortcode() {
        add_shortcode('react_home_headless', [$this, 'render_shortcode']);
    }

    public function render_shortcode($atts = []) {
        wp_enqueue_script('rhhv-app');

        $data = self::get_settings();
        wp_localize_script('rhhv-app', 'rhhvData', [
            'restUrl' => esc_url_raw(rest_url('react-home-headless/v1/settings')),
            'nonce' => wp_create_nonce('wp_rest'),
            'settings' => $data,
        ]);

        ob_start();
        ?>
        <div id="rhhv-root" class="rhhv-root"></div>
        <?php
        return ob_get_clean();
    }
}

RHHV_Plugin::instance();
