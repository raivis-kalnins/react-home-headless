<?php
if (!defined('ABSPATH')) exit;

class RHH_REST_API {
    private static $instance = null;
    private $namespace = 'rhh/v1';

    public static function instance() {
        if (self::$instance === null) self::$instance = new self();
        return self::$instance;
    }

    private function __construct() {
        add_action('rest_api_init', [$this, 'register_routes']);
        add_filter('rest_pre_serve_request', [$this, 'maybe_enable_cors'], 10, 4);
    }

    public function register_routes() {
        register_rest_route($this->namespace, '/homepage', ['methods' => 'GET', 'callback' => [$this, 'get_homepage'], 'permission_callback' => '__return_true']);
        register_rest_route($this->namespace, '/page/(?P<slug>[a-zA-Z0-9-_\/]+)', ['methods' => 'GET', 'callback' => [$this, 'get_page_by_slug'], 'permission_callback' => '__return_true']);
        register_rest_route($this->namespace, '/navigation', ['methods' => 'GET', 'callback' => [$this, 'get_navigation'], 'permission_callback' => '__return_true']);
        register_rest_route($this->namespace, '/form', ['methods' => 'GET', 'callback' => [$this, 'get_form'], 'permission_callback' => '__return_true']);
        register_rest_route($this->namespace, '/builder', ['methods' => 'GET', 'callback' => [$this, 'get_builder_status'], 'permission_callback' => '__return_true']);
        register_rest_route($this->namespace, '/settings', ['methods' => 'GET', 'callback' => [$this, 'get_public_settings'], 'permission_callback' => '__return_true']);

        // Backward-compatible endpoints from the earlier react-home/headless-home versions.
        register_rest_route('headless-home/v1', '/homepage', ['methods' => 'GET', 'callback' => [$this, 'get_homepage'], 'permission_callback' => '__return_true']);
        register_rest_route('headless-home/v1', '/page-by-slug/(?P<slug>[a-zA-Z0-9-_\/]+)', ['methods' => 'GET', 'callback' => [$this, 'get_page_by_slug'], 'permission_callback' => '__return_true']);
    }

    public function get_homepage($request = null) {
        $settings = RHH_Core::get_settings();
        $post_id = RHH_Core::get_source_page_id($settings);
        $post = $post_id ? get_post($post_id) : null;
        if (!$post || $post->post_status !== 'publish') {
            return new WP_Error('rhh_no_source_page', __('No published source page was found for the headless homepage.', 'react-home-headless'), ['status' => 404]);
        }

        $cache_seconds = max(0, intval($settings['cache_seconds'] ?? 0));
        $cache_key = 'rhh_homepage_' . $post_id . '_' . md5($post->post_modified_gmt . serialize($settings));
        if ($cache_seconds > 0) {
            $cached = get_transient($cache_key);
            if (is_array($cached)) return rest_ensure_response($cached);
        }

        $payload = $this->format_post($post, true);
        $payload['navigation'] = $this->navigation_payload($settings['menu_location'] ?? 'primary');
        $payload['builder'] = $this->builder_payload();
        $payload['settings'] = $this->public_settings_payload();
        $payload['endpoints'] = [
            'homepage' => rest_url($this->namespace . '/homepage'),
            'navigation' => rest_url($this->namespace . '/navigation'),
            'form' => rest_url($this->namespace . '/form'),
            'builder' => rest_url($this->namespace . '/builder'),
        ];

        if ($cache_seconds > 0) set_transient($cache_key, $payload, $cache_seconds);
        return rest_ensure_response($payload);
    }

    public function get_page_by_slug($request) {
        $slug = sanitize_title((string) $request['slug']);
        $post = get_page_by_path($slug, OBJECT, ['page', 'post']);
        if (!$post || $post->post_status !== 'publish') {
            return new WP_Error('rhh_page_not_found', __('Page not found.', 'react-home-headless'), ['status' => 404]);
        }
        return rest_ensure_response($this->format_post($post, true));
    }

    public function get_navigation($request = null) {
        $settings = RHH_Core::get_settings();
        return rest_ensure_response($this->navigation_payload($settings['menu_location'] ?? 'primary'));
    }

    public function get_form($request = null) {
        $settings = RHH_Core::get_settings();
        $post_id = RHH_Core::get_source_page_id($settings);
        $post = $post_id ? get_post($post_id) : null;
        $html = $post ? $this->extract_form_html($post->post_content) : '';
        return rest_ensure_response(['html' => $html, 'has_form' => $html !== '']);
    }

    public function get_builder_status($request = null) {
        return rest_ensure_response($this->builder_payload());
    }

    public function get_public_settings($request = null) {
        return rest_ensure_response($this->public_settings_payload());
    }

    public function format_post($post, $include_rendered = true) {
        $blocks = parse_blocks($post->post_content ?: '');
        $rendered = $include_rendered ? apply_filters('the_content', $post->post_content) : '';
        return [
            'id' => $post->ID,
            'type' => $post->post_type,
            'title' => get_the_title($post),
            'slug' => $post->post_name,
            'url' => get_permalink($post),
            'excerpt' => get_the_excerpt($post),
            'featured_image' => has_post_thumbnail($post) ? get_the_post_thumbnail_url($post, 'full') : '',
            'content' => [
                'raw' => $post->post_content,
                'rendered' => $this->transform_internal_urls($rendered),
                'blocks' => $this->process_blocks($blocks),
            ],
            'acf' => function_exists('get_fields') ? (get_fields($post->ID) ?: new stdClass()) : new stdClass(),
            'seo' => $this->seo_payload($post->ID),
            'meta' => [
                'modified_gmt' => $post->post_modified_gmt,
                'author' => get_the_author_meta('display_name', $post->post_author),
                'template' => get_page_template_slug($post->ID) ?: 'default',
            ],
            'forms' => ['html' => $this->extract_form_html($post->post_content)],
        ];
    }

    private function process_blocks($blocks) {
        $processed = [];
        foreach ($blocks as $index => $block) {
            if (empty($block['blockName'])) continue;
            $name = (string) $block['blockName'];
            $rendered = render_block($block);
            $processed[] = [
                'id' => 'block-' . $index . '-' . substr(md5($name . wp_json_encode($block['attrs'] ?? [])), 0, 8),
                'name' => $name,
                'namespace' => strpos($name, '/') !== false ? strtok($name, '/') : 'core',
                'component' => $this->component_hint($name),
                'attributes' => $block['attrs'] ?? new stdClass(),
                'innerHTML' => trim($block['innerHTML'] ?? ''),
                'rendered' => $this->transform_internal_urls($rendered),
                'innerBlocks' => !empty($block['innerBlocks']) ? $this->process_blocks($block['innerBlocks']) : [],
                'is_wpbb' => strpos($name, 'wpbb/') === 0 || strpos($name, 'acf/wpbb-') === 0,
                'has_form' => $name === 'wpbb/dynamic-form' || stripos($rendered, '<form') !== false,
            ];
        }
        return $processed;
    }

    private function component_hint($name) {
        $map = [
            'core/cover' => 'Hero',
            'core/group' => 'Section',
            'core/columns' => 'Columns',
            'core/image' => 'ImageBlock',
            'core/gallery' => 'Gallery',
            'core/buttons' => 'Buttons',
            'wpbb/row' => 'WPBBRow',
            'wpbb/column' => 'WPBBColumn',
            'wpbb/hero' => 'WPBBHero',
            'wpbb/dynamic-form' => 'WPBBDynamicForm',
            'wpbb/gallery' => 'WPBBGallery',
            'wpbb/accordion' => 'WPBBAccordion',
            'wpbb/tabs' => 'WPBBTabs',
            'wpbb/boot-card' => 'WPBBootCard',
        ];
        return $map[$name] ?? (strpos($name, 'wpbb/') === 0 ? 'WPBBBlock' : 'RenderedBlock');
    }

    public function extract_form_html($content) {
        if (!$content) return '';
        $forms = [];
        $walk = function ($items) use (&$walk, &$forms) {
            foreach ($items as $block) {
                $name = $block['blockName'] ?? '';
                $rendered = '';
                if ($name === 'wpbb/dynamic-form' || stripos($name, 'form') !== false) {
                    $rendered = render_block($block);
                    if ($rendered) $forms[] = $rendered;
                }
                if (!empty($block['innerBlocks'])) $walk($block['innerBlocks']);
            }
        };
        $walk(parse_blocks($content));
        if ($forms) return implode("\n", $forms);
        $rendered = do_blocks($content);
        if (preg_match_all('/<form\b.*?<\/form>/is', $rendered, $matches)) {
            return implode("\n", $matches[0]);
        }
        return '';
    }

    private function navigation_payload($location = 'primary') {
        $items = [];
        $locations = get_nav_menu_locations();
        $menu_id = $locations[$location] ?? 0;
        if (!$menu_id && !empty($locations)) $menu_id = reset($locations);
        if ($menu_id) {
            foreach (wp_get_nav_menu_items($menu_id) ?: [] as $item) {
                $items[] = [
                    'id' => (int) $item->ID,
                    'title' => html_entity_decode($item->title, ENT_QUOTES, get_bloginfo('charset')),
                    'url' => $this->transform_url($item->url),
                    'parent' => (int) $item->menu_item_parent,
                    'order' => (int) $item->menu_order,
                    'classes' => array_values(array_filter((array) $item->classes)),
                ];
            }
        }
        if (!$items) {
            $front = (int) get_option('page_on_front');
            $items[] = ['id' => 0, 'title' => __('Home', 'react-home-headless'), 'url' => home_url('/'), 'parent' => 0, 'order' => 0, 'classes' => []];
            foreach (get_pages(['post_status' => 'publish', 'sort_column' => 'menu_order', 'number' => 8]) as $page) {
                if ((int) $page->ID === $front) continue;
                $items[] = ['id' => (int) $page->ID, 'title' => get_the_title($page), 'url' => $this->transform_url(get_permalink($page)), 'parent' => 0, 'order' => (int) $page->menu_order, 'classes' => []];
            }
        }
        return ['location' => $location, 'items' => $items];
    }

    private function builder_payload() {
        $wpbb_blocks = [];
        if (function_exists('wpbb_get_blocks_list')) {
            foreach ((array) wpbb_get_blocks_list() as $slug) $wpbb_blocks[] = 'wpbb/' . $slug;
        }
        if (!$wpbb_blocks) {
            $wpbb_blocks = ['wpbb/row','wpbb/column','wpbb/hero','wpbb/dynamic-form','wpbb/gallery','wpbb/accordion','wpbb/tabs','wpbb/boot-card'];
        }
        return [
            'wpbb_active' => RHH_Core::is_wpbb_active(),
            'wpbb_version' => defined('WPBB_VERSION') ? WPBB_VERSION : '',
            'bbtheme_active' => RHH_Core::is_bbtheme_active(),
            'blocks' => $wpbb_blocks,
            'form_runtime_handle' => wp_script_is('wpbb-form-view', 'registered') ? 'wpbb-form-view' : '',
        ];
    }

    private function public_settings_payload() {
        $settings = RHH_Core::get_settings();
        return [
            'site' => ['name' => get_bloginfo('name'), 'description' => get_bloginfo('description'), 'url' => home_url('/')],
            'root_id' => $settings['root_id'],
            'mode' => $settings['mode'],
            'react_app_url' => $settings['react_app_url'],
            'plugin_version' => RHH_VERSION,
            'assets' => ['css' => RHH_Core::asset_url('assets/css/headless-home.css'), 'js' => RHH_Core::asset_url('assets/js/headless-home.js')],
        ];
    }

    private function seo_payload($post_id) {
        $title = $post_id ? get_the_title($post_id) : get_bloginfo('name');
        $description = get_bloginfo('description');
        $canonical = $post_id ? get_permalink($post_id) : home_url('/');
        if ($post_id && defined('WPSEO_VERSION')) {
            $yoast_title = get_post_meta($post_id, '_yoast_wpseo_title', true);
            $yoast_desc = get_post_meta($post_id, '_yoast_wpseo_metadesc', true);
            if ($yoast_title && function_exists('wpseo_replace_vars')) $title = wpseo_replace_vars($yoast_title, get_post($post_id));
            if ($yoast_desc && function_exists('wpseo_replace_vars')) $description = wpseo_replace_vars($yoast_desc, get_post($post_id));
        }
        $rank_title = get_post_meta($post_id, 'rank_math_title', true);
        $rank_desc = get_post_meta($post_id, 'rank_math_description', true);
        if ($rank_title) $title = $rank_title;
        if ($rank_desc) $description = $rank_desc;
        return [
            'title' => wp_strip_all_tags($title),
            'description' => wp_strip_all_tags($description),
            'canonical' => esc_url_raw($canonical),
            'og_image' => $post_id && has_post_thumbnail($post_id) ? get_the_post_thumbnail_url($post_id, 'full') : '',
            'plugins' => ['yoast' => defined('WPSEO_VERSION'), 'rank_math' => defined('RANK_MATH_VERSION'), 'aioseo' => defined('AIOSEO_VERSION'), 'seopress' => defined('SEOPRESS_VERSION')],
        ];
    }

    private function transform_internal_urls($html) {
        if (!$html) return $html;
        $settings = RHH_Core::get_settings();
        if (empty($settings['react_app_url'])) return $html;
        $site = untrailingslashit(home_url());
        $front = untrailingslashit($settings['react_app_url']);
        $html = str_replace('href="' . esc_url($site), 'href="' . esc_url($front), $html);
        $html = str_replace("href='" . esc_url($site), "href='" . esc_url($front), $html);
        return $html;
    }

    private function transform_url($url) {
        $settings = RHH_Core::get_settings();
        if (empty($settings['react_app_url'])) return $url;
        return str_replace(untrailingslashit(home_url()), untrailingslashit($settings['react_app_url']), $url);
    }

    public function maybe_enable_cors($served, $result, $request, $server) {
        $settings = RHH_Core::get_settings();
        if (!empty($settings['cors_enabled']) && strpos($request->get_route(), '/rhh/v1/') !== false) {
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
            header('Access-Control-Allow-Headers: Authorization, Content-Type, X-WP-Nonce');
        }
        return $served;
    }
}
