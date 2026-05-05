<?php
if (!defined('ABSPATH')) exit;

class RHH_Core {
    private static $instance = null;
    const OPTION = 'rhh_settings';

    public static function instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function defaults() {
        return [
            'enabled' => '1',
            'source_page_id' => 'front',
            'mode' => 'embedded',
            'react_app_url' => 'http://localhost:3000',
            'root_id' => 'rhh-react-root',
            'menu_location' => 'primary',
            'cors_enabled' => '1',
            'cache_seconds' => '0',
            'load_bootstrap' => '0',
            'load_react_cdn' => '1',
            'load_plugin_css' => '1',
            'head_cleanup' => '0',
            'show_admin_bar_link' => '1',
            'fallback_rendered_content' => '1',
        ];
    }

    public static function get_settings() {
        return wp_parse_args(get_option(self::OPTION, []), self::defaults());
    }

    public static function sanitize_settings($input) {
        $input = is_array($input) ? $input : [];
        $defaults = self::defaults();
        $clean = [];
        $clean['enabled'] = !empty($input['enabled']) ? '1' : '0';
        $clean['source_page_id'] = isset($input['source_page_id']) && $input['source_page_id'] !== 'front' ? (string) absint($input['source_page_id']) : 'front';
        $clean['mode'] = in_array($input['mode'] ?? '', ['embedded', 'proxy', 'redirect', 'api'], true) ? $input['mode'] : $defaults['mode'];
        $clean['react_app_url'] = esc_url_raw($input['react_app_url'] ?? $defaults['react_app_url']);
        $clean['root_id'] = sanitize_key($input['root_id'] ?? $defaults['root_id']) ?: $defaults['root_id'];
        $clean['menu_location'] = sanitize_key($input['menu_location'] ?? $defaults['menu_location']);
        foreach (['cors_enabled','load_bootstrap','load_react_cdn','load_plugin_css','head_cleanup','show_admin_bar_link','fallback_rendered_content'] as $key) {
            $clean[$key] = !empty($input[$key]) ? '1' : '0';
        }
        $clean['cache_seconds'] = (string) max(0, intval($input['cache_seconds'] ?? 0));
        return $clean;
    }

    public static function activate() {
        if (!get_option(self::OPTION)) {
            add_option(self::OPTION, self::defaults());
        }
    }

    public static function get_source_page_id($settings = null) {
        $settings = $settings ?: self::get_settings();
        if (($settings['source_page_id'] ?? 'front') === 'front') {
            $front = (int) get_option('page_on_front');
            if ($front) return $front;
        }
        return absint($settings['source_page_id'] ?? 0);
    }

    public static function is_wpbb_active() {
        return defined('WPBB_VERSION') || function_exists('wpbb_get_option') || class_exists('WP_BBuilder');
    }

    public static function is_bbtheme_active() {
        $theme = wp_get_theme();
        $names = [strtolower($theme->get('Name')), strtolower($theme->get_stylesheet()), strtolower($theme->get_template())];
        foreach ($names as $name) {
            if (strpos($name, 'bbtheme') !== false || strpos($name, 'wp-theme') !== false) return true;
        }
        return function_exists('wp_theme_acf_get');
    }

    public static function asset_url($path) {
        return RHH_URL . ltrim($path, '/');
    }
}
