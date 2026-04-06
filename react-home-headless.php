<?php
/**
 * Plugin Name: React Home Headless - Enhanced
 * Description: Replace WordPress homepage with React headless frontend consuming Gutenberg REST API
 * Version: 2.0.0
 * Author: Enhanced Version
 */

if (!defined('ABSPATH')) exit;

class Headless_Homepage_Controller {
    
    private $option_name = 'headless_homepage_settings';
    private $default_react_app_url = 'http://localhost:3000';
    
    public function __construct() {
        add_action('init', [$this, 'init']);
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('rest_api_init', [$this, 'register_rest_routes']);
        add_action('template_redirect', [$this, 'handle_homepage_redirect']);
        add_filter('rest_pre_serve_request', [$this, 'enable_cors'], 10, 4);
        
        // Expose Gutenberg blocks via REST API
        add_action('rest_api_init', [$this, 'expose_gutenberg_blocks']);
    }
    
    /**
     * Initialize plugin
     */
    public function init() {
        // Register custom endpoint for headless homepage data
        register_post_type('headless_page', [
            'public' => false,
            'show_ui' => false,
            'supports' => ['title', 'editor', 'custom-fields'],
            'show_in_rest' => true
        ]);
    }
    
    /**
     * Register REST API routes for headless homepage
     */
    public function register_rest_routes() {
        register_rest_route('headless-home/v1', '/homepage', [
            'methods' => 'GET',
            'callback' => [$this, 'get_homepage_data'],
            'permission_callback' => '__return_true'
        ]);
        
        register_rest_route('headless-home/v1', '/page-by-slug/(?P<slug>[a-zA-Z0-9-]+)', [
            'methods' => 'GET',
            'callback' => [$this, 'get_page_by_slug'],
            'permission_callback' => '__return_true'
        ]);
    }
    
    /**
     * Get homepage data - combines Gutenberg blocks + custom fields
     */
    public function get_homepage_data($request) {
        $settings = get_option($this->option_name, []);
        $source_page_id = $settings['source_page_id'] ?? 0;
        $react_app_url = $settings['react_app_url'] ?? $this->default_react_app_url;
        
        if (!$source_page_id) {
            return new WP_Error('no_source', 'No source page configured', ['status' => 404]);
        }
        
        $page = get_post($source_page_id);
        
        if (!$page || $page->post_status !== 'publish') {
            return new WP_Error('page_not_found', 'Source page not found', ['status' => 404]);
        }
        
        // Parse Gutenberg blocks
        $blocks = parse_blocks($page->post_content);
        $processed_blocks = $this->process_blocks_for_react($blocks);
        
        // Get ACF fields if available
        $acf_data = function_exists('get_fields') ? get_fields($source_page_id) : [];
        
        // Get Yoast/RankMath SEO data
        $seo_data = $this->get_seo_data($source_page_id);
        
        return [
            'id' => $page->ID,
            'title' => $page->post_title,
            'slug' => $page->post_name,
            'content' => [
                'raw' => $page->post_content,
                'blocks' => $processed_blocks,
                'rendered' => apply_filters('the_content', $page->post_content)
            ],
            'acf' => $acf_data,
            'seo' => $seo_data,
            'meta' => [
                'last_modified' => $page->post_modified_gmt,
                'author' => get_the_author_meta('display_name', $page->post_author)
            ],
            'react_app_url' => $react_app_url,
            'api_endpoint' => rest_url('headless-home/v1/homepage')
        ];
    }
    
    /**
     * Get any page by slug for dynamic routing
     */
    public function get_page_by_slug($request) {
        $slug = $request['slug'];
        
        $page = get_page_by_path($slug, OBJECT, ['page', 'post']);
        
        if (!$page) {
            return new WP_Error('not_found', 'Page not found', ['status' => 404]);
        }
        
        $blocks = parse_blocks($page->post_content);
        
        return [
            'id' => $page->ID,
            'title' => $page->post_title,
            'slug' => $page->post_name,
            'content' => [
                'blocks' => $this->process_blocks_for_react($blocks)
            ],
            'acf' => function_exists('get_fields') ? get_fields($page->ID) : [],
            'template' => get_page_template_slug($page->ID) ?: 'default'
        ];
    }
    
    /**
     * Process Gutenberg blocks for React consumption
     */
    private function process_blocks_for_react($blocks) {
        $processed = [];
        
        foreach ($blocks as $block) {
            if (empty($block['blockName'])) continue;
            
            $block_data = [
                'name' => $block['blockName'],
                'attributes' => $block['attrs'] ?? [],
                'innerHTML' => $this->clean_inner_html($block['innerHTML'] ?? ''),
                'innerBlocks' => !empty($block['innerBlocks']) ? 
                    $this->process_blocks_for_react($block['innerBlocks']) : []
            ];
            
            // Add rendered HTML for specific block types
            $block_data['rendered'] = render_block($block);
            
            // Transform internal links to React router format
            $block_data['rendered'] = $this->transform_links_for_headless($block_data['rendered']);
            
            $processed[] = $block_data;
        }
        
        return $processed;
    }
    
    /**
     * Clean inner HTML content
     */
    private function clean_inner_html($html) {
        return trim(preg_replace('/\s+/', ' ', $html));
    }
    
    /**
     * Transform WordPress links to headless frontend format
     */
    private function transform_links_for_headless($content) {
        $settings = get_option($this->option_name, []);
        $frontend_url = $settings['react_app_url'] ?? $this->default_react_app_url;
        $site_url = site_url();
        
        // Replace internal URLs with frontend URLs
        $content = str_replace('href="' . $site_url, 'href="' . $frontend_url, $content);
        $content = str_replace("href='" . $site_url, "href='" . $frontend_url, $content);
        
        return $content;
    }
    
    /**
     * Get SEO data from Yoast or RankMath
     */
    private function get_seo_data($post_id) {
        $seo = [];
        
        // Yoast SEO
        if (function_exists('YoastSEO')) {
            $yoast = YoastSEO()->meta->for_post($post_id);
            $seo['title'] = $yoast->title;
            $seo['description'] = $yoast->description;
            $seo['canonical'] = $yoast->canonical;
        }
        
        // RankMath
        if (empty($seo) && function_exists('get_post_meta')) {
            $seo['title'] = get_post_meta($post_id, 'rank_math_title', true);
            $seo['description'] = get_post_meta($post_id, 'rank_math_description', true);
        }
        
        return $seo;
    }
    
    /**
     * Handle homepage redirect to React app or serve as API
     */
    public function handle_homepage_redirect() {
        // Only handle front page
        if (!is_front_page() && !is_home()) return;
        
        $settings = get_option($this->option_name, []);
        $mode = $settings['mode'] ?? 'proxy'; // 'proxy', 'redirect', 'ssr'
        
        // API request - serve JSON
        if ($this->is_rest_request() || isset($_GET['headless_api'])) {
            return; // Let REST API handle it
        }
        
        switch ($mode) {
            case 'redirect':
                // Full redirect to React app
                $react_url = $settings['react_app_url'] ?? $this->default_react_app_url;
                wp_redirect($react_url);
                exit;
                
            case 'proxy':
                // Serve React app through WordPress (SEO-friendly)
                $this->serve_react_app();
                exit;
                
            case 'ssr':
                // Server-side render with React (advanced)
                $this->serve_ssr_content();
                exit;
        }
    }
    
    /**
     * Serve React app embedded in WordPress (for SEO)
     */
    private function serve_react_app() {
        $settings = get_option($this->option_name, []);
        $react_url = $settings['react_app_url'] ?? $this->default_react_app_url;
        
        // Fetch React app HTML
        $response = wp_remote_get($react_url, [
            'timeout' => 30,
            'sslverify' => false
        ]);
        
        if (is_wp_error($response)) {
            // Fallback to loading message
            $this->render_fallback();
            return;
        }
        
        $html = wp_remote_retrieve_body($response);
        
        // Inject WordPress data as JSON for hydration
        $homepage_data = $this->get_homepage_data(new WP_REST_Request());
        $json_data = wp_json_encode($homepage_data);
        
        // Inject data before closing </head>
        $script = "<script>window.__WP_HEADLESS_DATA__ = {$json_data};</script>";
        $html = str_replace('</head>', $script . '</head>', $html);
        
        // Update meta tags for SEO
        $html = $this->inject_seo_meta($html, $homepage_data);
        
        echo $html;
    }
    
    /**
     * Inject SEO meta tags
     */
    private function inject_seo_meta($html, $data) {
        $title = $data['seo']['title'] ?? $data['title'] . ' | ' . get_bloginfo('name');
        $description = $data['seo']['description'] ?? '';
        
        $meta = "<title>{$title}</title>\n";
        $meta .= "<meta name='description' content='{$description}'>\n";
        $meta .= "<link rel='canonical' href='{$data['react_app_url']}'>\n";
        
        // Replace or inject in head
        if (strpos($html, '<title>') !== false) {
            $html = preg_replace('/<title>.*?<\/title>/', $meta, $html);
        } else {
            $html = str_replace('<head>', "<head>\n{$meta}", $html);
        }
        
        return $html;
    }
    
    /**
     * Fallback render if React app unavailable
     */
    private function render_fallback() {
        $settings = get_option($this->option_name, []);
        $source_page_id = $settings['source_page_id'] ?? 0;
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <title><?php bloginfo('name'); ?></title>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <style>
                body { font-family: system-ui, sans-serif; max-width: 800px; margin: 50px auto; padding: 20px; }
                .loading { text-align: center; color: #666; }
            </style>
        </head>
        <body>
            <div class="loading">
                <h1><?php bloginfo('name'); ?></h1>
                <p>Loading React application...</p>
                <?php if ($source_page_id): ?>
                    <div id="fallback-content">
                        <?php echo apply_filters('the_content', get_post_field('post_content', $source_page_id)); ?>
                    </div>
                <?php endif; ?>
            </div>
            <script>
                // Retry loading React app
                setTimeout(() => {
                    window.location.reload();
                }, 5000);
            </script>
        </body>
        </html>
        <?php
    }
    
    /**
     * Enable CORS for headless requests
     */
    public function enable_cors($served, $result, $request, $server) {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type');
        return $served;
    }
    
    /**
     * Expose Gutenberg blocks in REST API for all post types
     */
    public function expose_gutenberg_blocks() {
        $post_types = get_post_types_by_support('editor');
        
        foreach ($post_types as $post_type) {
            register_rest_field($post_type, 'gutenberg_blocks', [
                'get_callback' => function($post) {
                    return parse_blocks($post['content']['raw'] ?? '');
                }
            ]);
            
            register_rest_field($post_type, 'parsed_content', [
                'get_callback' => function($post) {
                    return $this->process_blocks_for_react(
                        parse_blocks($post['content']['raw'] ?? '')
                    );
                }
            ]);
        }
    }
    
    /**
     * Check if current request is REST API
     */
    private function is_rest_request() {
        return defined('REST_REQUEST') && REST_REQUEST;
    }
    
    /**
     * Admin menu
     */
    public function add_admin_menu() {
        add_options_page(
            'Headless Homepage',
            'Headless Homepage',
            'manage_options',
            'headless-homepage',
            [$this, 'render_admin_page']
        );
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        register_setting('headless_homepage_group', $this->option_name);
    }
    
    /**
     * Admin page renderer
     */
    public function render_admin_page() {
        $settings = get_option($this->option_name, []);
        $pages = get_pages(['post_status' => 'publish']);
        ?>
        <div class="wrap">
            <h1>Headless Homepage Settings</h1>
            <form method="post" action="options.php">
                <?php settings_fields('headless_homepage_group'); ?>
                
                <table class="form-table">
                    <tr>
                        <th>Source Page (Gutenberg Content)</th>
                        <td>
                            <select name="<?php echo $this->option_name; ?>[source_page_id]">
                                <option value="">-- Select Page --</option>
                                <?php foreach ($pages as $page): ?>
                                    <option value="<?php echo $page->ID; ?>" 
                                        <?php selected($settings['source_page_id'] ?? '', $page->ID); ?>>
                                        <?php echo esc_html($page->post_title); ?> (ID: <?php echo $page->ID; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">
                                Select any page with Gutenberg blocks. This content will be served via REST API to your React app.
                            </p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th>React App URL</th>
                        <td>
                            <input type="url" 
                                   name="<?php echo $this->option_name; ?>[react_app_url]" 
                                   value="<?php echo esc_attr($settings['react_app_url'] ?? $this->default_react_app_url); ?>" 
                                   class="regular-text">
                            <p class="description">
                                URL where your React app is running (e.g., http://localhost:3000 or https://your-react-app.vercel.app)
                            </p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th>Mode</th>
                        <td>
                            <select name="<?php echo $this->option_name; ?>[mode]">
                                <option value="proxy" <?php selected($settings['mode'] ?? 'proxy', 'proxy'); ?>>
                                    Proxy (SEO-friendly, serves React through WordPress)
                                </option>
                                <option value="redirect" <?php selected($settings['mode'] ?? '', 'redirect'); ?>>
                                    Redirect (simple redirect to React app)
                                </option>
                                <option value="api-only" <?php selected($settings['mode'] ?? '', 'api-only'); ?>>
                                    API Only (just provide REST endpoint, no frontend handling)
                                </option>
                            </select>
                        </td>
                    </tr>
                    
                    <tr>
                        <th>API Endpoint</th>
                        <td>
                            <code><?php echo rest_url('headless-home/v1/homepage'); ?></code>
                            <p class="description">
                                Use this endpoint in your React app to fetch homepage data.
                            </p>
                        </td>
                    </tr>
                </table>
                
                <?php submit_button('Save Settings'); ?>
            </form>
            
            <hr>
            <h2>Quick Test</h2>
            <p><a href="<?php echo rest_url('headless-home/v1/homepage'); ?>" target="_blank" class="button">
                View API Response
            </a></p>
        </div>
        <?php
    }
}

// Initialize
new Headless_Homepage_Controller();