<?php
class RHH_Frontend {
    
    private static $instance = null;
    
    public static function init() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('template_redirect', [$this, 'handle_homepage']);
        add_action('wp_head', [$this, 'inject_preview_marker']);
    }
    
    public function handle_homepage() {
        // Only handle front page
        if (!is_front_page() && !is_home()) return;
        
        // Check for preview mode
        if (isset($_GET['rhh_preview'])) {
            $this->serve_preview();
            exit;
        }
        
        $settings = get_option('rhh_settings', []);
        $mode = $settings['mode'] ?? 'proxy';
        
        // API request - let REST API handle it
        if (defined('REST_REQUEST') && REST_REQUEST) return;
        
        switch ($mode) {
            case 'redirect':
                $this->do_redirect();
                break;
            case 'proxy':
                $this->serve_proxy();
                break;
            case 'api':
                // Do nothing, let WordPress render normally (API only mode)
                break;
        }
    }
    
    private function do_redirect() {
        $settings = get_option('rhh_settings', []);
        $url = $settings['react_app_url'] ?? 'http://localhost:3000';
        wp_redirect($url);
        exit;
    }
    
    private function serve_proxy() {
        $settings = get_option('rhh_settings', []);
        $react_url = $settings['react_app_url'] ?? 'http://localhost:3000';
        
        // Try to fetch React app
        $response = wp_remote_get($react_url, [
            'timeout' => 30,
            'sslverify' => false
        ]);
        
        if (is_wp_error($response)) {
            $this->serve_fallback();
            return;
        }
        
        $html = wp_remote_retrieve_body($response);
        $code = wp_remote_retrieve_response_code($response);
        
        if ($code !== 200 || empty($html)) {
            $this->serve_fallback();
            return;
        }
        
        // Get homepage data
        $api = new RHH_REST_API();
        $data = $api->get_homepage(new WP_REST_Request());
        
        if (!is_wp_error($data)) {
            // Inject data for React hydration
            $json = wp_json_encode($data);
            $script = "<script>window.__RHH_DATA__ = {$json};</script>";
            $html = str_replace('</head>', $script . '</head>', $html);
            
            // Inject SEO meta
            $html = $this->inject_seo($html, $data);
        }
        
        echo $html;
        exit;
    }
    
    private function serve_fallback() {
        $settings = get_option('rhh_settings', []);
        $source_id = $settings['source_page_id'] ?? 0;
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="utf-8">
            <title><?php bloginfo('name'); ?></title>
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <style>
                body { font-family: system-ui, sans-serif; max-width: 800px; margin: 50px auto; padding: 20px; text-align: center; }
                .loading { color: #666; }
                .fallback-content { text-align: left; margin-top: 40px; padding: 20px; background: #f8f9fa; border-radius: 8px; }
            </style>
        </head>
        <body>
            <div class="loading">
                <h1><?php bloginfo('name'); ?></h1>
                <p>Loading React application...</p>
                <small>If this persists, check your React app URL in settings</small>
            </div>
            <?php if ($source_id && $page = get_post($source_id)): ?>
            <div class="fallback-content">
                <h2><?php echo esc_html($page->post_title); ?></h2>
                <?php echo apply_filters('the_content', $page->post_content); ?>
            </div>
            <?php endif; ?>
            <script>
                setTimeout(() => window.location.reload(), 5000);
            </script>
        </body>
        </html>
        <?php
        exit;
    }
    
    private function serve_preview() {
        // Simple preview that loads the template
        $active = get_option('rhh_active_template', '');
        $templates = get_option('rhh_templates', []);
        
        if (!$active || !isset($templates[$active])) {
            wp_die('No active template. Please create one in the builder.');
        }
        
        $template = $templates[$active];
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="utf-8">
            <title>Preview: <?php echo esc_html($template['name']); ?></title>
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <style>
                body { font-family: system-ui, sans-serif; line-height: 1.6; max-width: 1200px; margin: 0 auto; padding: 20px; }
                .preview-banner { background: #2271b1; color: white; padding: 10px 20px; margin: -20px -20px 20px; }
                .component { margin: 20px 0; padding: 20px; border: 1px solid #ddd; border-radius: 4px; }
            </style>
        </head>
        <body>
            <div class="preview-banner">
                🔍 Preview Mode: <?php echo esc_html($template['name']); ?>
                <a href="<?php echo admin_url('admin.php?page=rhh-builder'); ?>" style="color: white; float: right;">Edit in Builder</a>
            </div>
            <h1><?php echo esc_html($template['name']); ?></h1>
            <p>Template layout with <?php echo count($template['layout'] ?? []); ?> components</p>
            <hr>
            <?php
            // Render components
            foreach ($template['layout'] ?? [] as $component) {
                echo '<div class="component">';
                echo '<strong>' . esc_html($component['type'] ?? 'unknown') . '</strong>';
                echo '<pre style="background: #f4f4f4; padding: 10px; overflow: auto;">';
                print_r($component['props'] ?? []);
                echo '</pre>';
                echo '</div>';
            }
            ?>
        </body>
        </html>
        <?php
        exit;
    }
    
    private function inject_seo($html, $data) {
        $title = $data['seo']['title'] ?? $data['title'] . ' | ' . get_bloginfo('name');
        $description = $data['seo']['description'] ?? '';
        
        $meta = "<title>" . esc_html($title) . "</title>\n";
        $meta .= "<meta name='description' content='" . esc_attr($description) . "'>\n";
        
        // Replace or inject
        if (strpos($html, '<title>') !== false) {
            $html = preg_replace('/<title>.*?<\/title>/i', $meta, $html);
        } else {
            $html = str_replace('<head>', "<head>\n" . $meta, $html);
        }
        
        return $html;
    }
    
    public function inject_preview_marker() {
        if (!is_admin_bar_showing()) return;
        if (!current_user_can('manage_options')) return;
        
        // Add visual indicator when viewing headless page
        if (is_front_page()) {
            echo '<style>
                #wp-admin-bar-rhh-builder { background: #2271b1 !important; }
                #wp-admin-bar-rhh-builder .ab-item { color: #fff !important; }
            </style>';
        }
    }
}