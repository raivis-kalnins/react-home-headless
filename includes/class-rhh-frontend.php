<?php
if (!defined('ABSPATH')) exit;

class RHH_Frontend {
    private static $instance = null;

    public static function instance() {
        if (self::$instance === null) self::$instance = new self();
        return self::$instance;
    }

    private function __construct() {
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets'], 40);
        add_action('template_redirect', [$this, 'handle_homepage'], 0);
        add_action('wp_head', [$this, 'cleanup_head'], 0);
        add_filter('body_class', [$this, 'body_class']);
    }

    private function should_handle() {
        $settings = RHH_Core::get_settings();
        if (empty($settings['enabled']) || $settings['mode'] === 'api') return false;
        if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) return false;
        return is_front_page() || is_home();
    }

    public function body_class($classes) {
        if ($this->should_handle()) $classes[] = 'rhh-react-home-enabled';
        return $classes;
    }

    public function enqueue_assets() {
        if (!$this->should_handle()) return;
        $settings = RHH_Core::get_settings();

        if (!empty($settings['load_bootstrap'])) {
            wp_enqueue_style('rhh-bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css', [], '5.3.3');
            wp_enqueue_script('rhh-bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js', [], '5.3.3', true);
        }

        if (!empty($settings['load_plugin_css'])) {
            wp_enqueue_style('rhh-headless-home', RHH_URL . 'assets/css/headless-home.css', [], RHH_VERSION);
        }

        $this->enqueue_wpbb_form_runtime();

        if (($settings['mode'] ?? '') !== 'embedded') return;

        if (!empty($settings['load_react_cdn'])) {
            wp_enqueue_script('rhh-react', 'https://unpkg.com/react@18/umd/react.production.min.js', [], '18.2.0', true);
            wp_enqueue_script('rhh-react-dom', 'https://unpkg.com/react-dom@18/umd/react-dom.production.min.js', ['rhh-react'], '18.2.0', true);
            wp_enqueue_script('rhh-headless-home', RHH_URL . 'assets/js/headless-home.js', ['rhh-react', 'rhh-react-dom'], RHH_VERSION, true);
        } else {
            wp_enqueue_script('rhh-headless-home', RHH_URL . 'assets/js/headless-home.js', [], RHH_VERSION, true);
        }

        wp_localize_script('rhh-headless-home', 'rhhHome', [
            'rootId' => $settings['root_id'],
            'restBase' => esc_url_raw(rest_url('rhh/v1')),
            'homepage' => esc_url_raw(rest_url('rhh/v1/homepage')),
            'nonce' => wp_create_nonce('wp_rest'),
        ]);
    }

    private function enqueue_wpbb_form_runtime() {
        if (wp_script_is('wpbb-form-view', 'registered')) {
            wp_enqueue_script('wpbb-form-view');
            return;
        }
        if (defined('WPBB_PLUGIN_URL') && defined('WPBB_VERSION')) {
            wp_enqueue_script('wpbb-form-view', WPBB_PLUGIN_URL . 'assets/form.js', [], WPBB_VERSION, true);
            wp_localize_script('wpbb-form-view', 'wpbbForm', [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('wpbb_form_nonce'),
                'error' => __('Something went wrong. Please try again.', 'react-home-headless'),
                'validationText' => __('Please fill in all required fields correctly.', 'react-home-headless'),
            ]);
        }
    }

    public function cleanup_head() {
        $settings = RHH_Core::get_settings();
        if (!$this->should_handle() || empty($settings['head_cleanup'])) return;
        remove_action('wp_head', 'print_emoji_detection_script', 7);
        remove_action('wp_print_styles', 'print_emoji_styles');
        remove_action('wp_head', 'wp_generator');
        remove_action('wp_head', 'wlwmanifest_link');
        remove_action('wp_head', 'rsd_link');
        remove_action('wp_head', 'wp_shortlink_wp_head');
        remove_action('wp_head', 'wp_oembed_add_discovery_links');
    }

    public function handle_homepage() {
        if (!$this->should_handle()) return;
        $settings = RHH_Core::get_settings();
        $mode = $settings['mode'] ?? 'embedded';
        if ($mode === 'redirect') {
            wp_safe_redirect($settings['react_app_url'] ?: home_url('/'));
            exit;
        }
        if ($mode === 'proxy') {
            $this->serve_proxy($settings);
            exit;
        }
        if ($mode === 'embedded') {
            $this->serve_embedded($settings);
            exit;
        }
    }

    private function serve_embedded($settings) {
        $api = RHH_REST_API::instance();
        $response = $api->get_homepage(new WP_REST_Request('GET', '/rhh/v1/homepage'));
        $data = is_wp_error($response) ? [] : (method_exists($response, 'get_data') ? $response->get_data() : $response);
        $title = $data['seo']['title'] ?? get_bloginfo('name');
        $desc = $data['seo']['description'] ?? get_bloginfo('description');
        $root_id = $settings['root_id'] ?: 'rhh-react-root';
        status_header(200);
        ?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo esc_html($title); ?></title>
    <?php if ($desc): ?><meta name="description" content="<?php echo esc_attr($desc); ?>"><?php endif; ?>
    <?php if (!empty($data['seo']['canonical'])): ?><link rel="canonical" href="<?php echo esc_url($data['seo']['canonical']); ?>"><?php endif; ?>
    <?php wp_head(); ?>
</head>
<body <?php body_class('rhh-headless-body'); ?>>
<?php wp_body_open(); ?>
<script id="rhh-preload" type="application/json"><?php echo wp_json_encode($data); ?></script>
<div id="<?php echo esc_attr($root_id); ?>" class="rhh-react-root" data-rest="<?php echo esc_url(rest_url('rhh/v1')); ?>">
    <?php if (!empty($settings['fallback_rendered_content']) && !empty($data['content']['rendered'])): ?>
        <main class="rhh-seo-fallback"><?php echo $data['content']['rendered']; ?></main>
    <?php else: ?>
        <main class="rhh-loading"><h1><?php echo esc_html($data['title'] ?? get_bloginfo('name')); ?></h1><p><?php esc_html_e('Loading homepage...', 'react-home-headless'); ?></p></main>
    <?php endif; ?>
</div>
<noscript><main class="rhh-noscript"><?php echo !empty($data['content']['rendered']) ? $data['content']['rendered'] : esc_html(get_bloginfo('name')); ?></main></noscript>
<?php wp_footer(); ?>
</body>
</html><?php
    }

    private function serve_proxy($settings) {
        $url = $settings['react_app_url'] ?: 'http://localhost:3000';
        $response = wp_remote_get($url, ['timeout' => 30, 'sslverify' => false]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) >= 400) {
            $this->serve_embedded($settings);
            return;
        }
        $html = wp_remote_retrieve_body($response);
        $api = RHH_REST_API::instance();
        $payload = $api->get_homepage(new WP_REST_Request('GET', '/rhh/v1/homepage'));
        $data = is_wp_error($payload) ? [] : (method_exists($payload, 'get_data') ? $payload->get_data() : $payload);
        $script = '<script>window.__RHH_DATA__=' . wp_json_encode($data) . ';window.rhhHome={rootId:"' . esc_js($settings['root_id']) . '",restBase:"' . esc_url_raw(rest_url('rhh/v1')) . '"};</script>';
        if (stripos($html, '</head>') !== false) {
            $html = str_ireplace('</head>', $script . '</head>', $html);
        } else {
            $html = $script . $html;
        }
        if (!empty($data['seo']['title'])) {
            $html = preg_replace('/<title>.*?<\/title>/is', '<title>' . esc_html($data['seo']['title']) . '</title>', $html, 1);
        }
        echo $html;
    }
}
