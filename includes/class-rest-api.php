<?php
class RHH_REST_API {
    
    private static $instance = null;
    private $namespace = 'rhh/v1';
    
    public static function init() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('rest_api_init', [$this, 'register_routes']);
        add_filter('rest_pre_serve_request', [$this, 'enable_cors'], 10, 4);
    }
    
    public function register_routes() {
        // Main homepage endpoint
        register_rest_route($this->namespace, '/homepage', [
            'methods' => 'GET',
            'callback' => [$this, 'get_homepage'],
            'permission_callback' => '__return_true'
        ]);
        
        // Get any page by slug
        register_rest_route($this->namespace, '/page/(?P<slug>[a-zA-Z0-9-]+)', [
            'methods' => 'GET',
            'callback' => [$this, 'get_page_by_slug'],
            'permission_callback' => '__return_true'
        ]);
        
        // Get active template
        register_rest_route($this->namespace, '/template/active', [
            'methods' => 'GET',
            'callback' => [$this, 'get_active_template'],
            'permission_callback' => '__return_true'
        ]);
        
        // Get all templates
        register_rest_route($this->namespace, '/templates', [
            'methods' => 'GET',
            'callback' => [$this, 'get_all_templates'],
            'permission_callback' => [$this, 'check_admin']
        ]);
    }
    
    public function get_homepage($request) {
        $settings = get_option('rhh_settings', []);
        $active_template_key = get_option('rhh_active_template', '');
        $templates = get_option('rhh_templates', []);
        
        // If active template exists, use it
        if ($active_template_key && isset($templates[$active_template_key])) {
            $template = $templates[$active_template_key];
            return $this->format_template_response($template);
        }
        
        // Fallback to settings
        $source_page_id = $settings['source_page_id'] ?? 0;
        if (!$source_page_id) {
            return new WP_Error('no_source', 'No homepage configured', ['status' => 404]);
        }
        
        return $this->get_page_data($source_page_id);
    }
    
    public function get_page_by_slug($request) {
        $slug = $request['slug'];
        $page = get_page_by_path($slug, OBJECT, ['page', 'post']);
        
        if (!$page) {
            return new WP_Error('not_found', 'Page not found', ['status' => 404]);
        }
        
        return $this->get_page_data($page->ID);
    }
    
    private function get_page_data($page_id) {
        $page = get_post($page_id);
        if (!$page || $page->post_status !== 'publish') {
            return new WP_Error('not_found', 'Page not found', ['status' => 404]);
        }
        
        $blocks = parse_blocks($page->post_content);
        $processed_blocks = $this->process_blocks($blocks);
        
        $response = [
            'id' => $page->ID,
            'title' => $page->post_title,
            'slug' => $page->post_name,
            'content' => [
                'raw' => $page->post_content,
                'blocks' => $processed_blocks,
                'rendered' => apply_filters('the_content', $page->post_content)
            ],
            'meta' => [
                'modified' => $page->post_modified_gmt,
                'author' => get_the_author_meta('display_name', $page->post_author)
            ],
            'acf' => function_exists('get_fields') ? get_fields($page->ID) : [],
            'seo' => $this->get_seo_data($page->ID)
        ];
        
        return $response;
    }
    
    private function process_blocks($blocks) {
        $processed = [];
        
        foreach ($blocks as $block) {
            if (empty($block['blockName'])) continue;
            
            $block_data = [
                'name' => $block['blockName'],
                'attributes' => $block['attrs'] ?? [],
                'innerHTML' => $this->clean_html($block['innerHTML'] ?? ''),
                'innerBlocks' => !empty($block['innerBlocks']) ? $this->process_blocks($block['innerBlocks']) : [],
                'rendered' => render_block($block)
            ];
            
            // Transform links
            $block_data['rendered'] = $this->transform_links($block_data['rendered']);
            
            $processed[] = $block_data;
        }
        
        return $processed;
    }
    
    private function clean_html($html) {
        return trim(preg_replace('/\s+/', ' ', $html));
    }
    
    private function transform_links($content) {
        $settings = get_option('rhh_settings', []);
        $react_url = $settings['react_app_url'] ?? 'http://localhost:3000';
        
        // Replace WordPress URLs with React app URLs
        $content = str_replace('href="' . site_url(), 'href="' . $react_url, $content);
        $content = str_replace("href='" . site_url(), "href='" . $react_url, $content);
        
        return $content;
    }
    
    private function get_seo_data($post_id) {
        $seo = [];
        
        // Yoast SEO
        if (function_exists('YoastSEO')) {
            $yoast = YoastSEO()->meta->for_post($post_id);
            $seo['title'] = $yoast->title;
            $seo['description'] = $yoast->description;
        }
        
        // RankMath
        if (empty($seo['title']) && function_exists('get_post_meta')) {
            $seo['title'] = get_post_meta($post_id, 'rank_math_title', true);
            $seo['description'] = get_post_meta($post_id, 'rank_math_description', true);
        }
        
        return $seo;
    }
    
    private function format_template_response($template) {
        $settings = get_option('rhh_settings', []);
        
        return [
            'template' => $template,
            'layout' => $template['layout'] ?? [],
            'source_page' => !empty($template['source_page_id']) ? $this->get_page_data($template['source_page_id']) : null,
            'react_app_url' => $settings['react_app_url'] ?? 'http://localhost:3000',
            'api_endpoint' => rest_url($this->namespace . '/homepage')
        ];
    }
    
    public function get_active_template() {
        $key = get_option('rhh_active_template', '');
        $templates = get_option('rhh_templates', []);
        
        if (!$key || !isset($templates[$key])) {
            return new WP_Error('no_template', 'No active template', ['status' => 404]);
        }
        
        return $this->format_template_response($templates[$key]);
    }
    
    public function get_all_templates() {
        $templates = get_option('rhh_templates', []);
        $active = get_option('rhh_active_template', '');
        
        return [
            'templates' => $templates,
            'active' => $active
        ];
    }
    
    public function check_admin() {
        return current_user_can('manage_options');
    }
    
    public function enable_cors($served, $result, $request, $server) {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type');
        return $served;
    }
}