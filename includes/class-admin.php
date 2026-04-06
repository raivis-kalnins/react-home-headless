<?php
class RHH_Admin {
    
    private static $instance = null;
    private $option_name = 'rhh_settings';
    private $templates_option = 'rhh_templates';
    
    public static function init() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('admin_menu', [$this, 'add_menus']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_bar_menu', [$this, 'admin_bar_button'], 100);
        add_action('wp_ajax_rhh_save_template', [$this, 'ajax_save_template']);
        add_action('wp_ajax_rhh_load_template', [$this, 'ajax_load_template']);
        add_action('wp_ajax_rhh_preview_template', [$this, 'ajax_preview_template']);
        add_action('wp_ajax_rhh_get_page_blocks', [$this, 'ajax_get_page_blocks']);
    }
    
    public function add_menus() {
        add_menu_page(
            'Headless Builder',
            'Headless Builder',
            'manage_options',
            'rhh-builder',
            [$this, 'render_builder_page'],
            'dashicons-welcome-view-site',
            20
        );
        
        add_submenu_page(
            'rhh-builder',
            'Visual Builder',
            'Visual Builder',
            'manage_options',
            'rhh-builder',
            [$this, 'render_builder_page']
        );
        
        add_submenu_page(
            'rhh-builder',
            'Templates',
            'Templates',
            'manage_options',
            'rhh-templates',
            [$this, 'render_templates_page']
        );
        
        add_submenu_page(
            'rhh-builder',
            'Settings',
            'Settings',
            'manage_options',
            'rhh-settings',
            [$this, 'render_settings_page']
        );
    }
    
    public function admin_bar_button($wp_admin_bar) {
        if (!current_user_can('manage_options')) return;
        
        $wp_admin_bar->add_node([
            'id' => 'rhh-builder',
            'title' => '<span class="ab-icon dashicons dashicons-welcome-view-site"></span> Headless Builder',
            'href' => admin_url('admin.php?page=rhh-builder'),
            'meta' => ['title' => 'Open Visual Builder']
        ]);
        
        $wp_admin_bar->add_node([
            'id' => 'rhh-preview',
            'parent' => 'rhh-builder',
            'title' => 'Preview Homepage',
            'href' => home_url('?rhh_preview=1'),
            'meta' => ['target' => '_blank']
        ]);
    }
    
    public function enqueue_assets($hook) {
        if (!in_array($hook, ['toplevel_page_rhh-builder', 'headless_page_rhh-templates', 'headless_page_rhh-settings'])) {
            return;
        }
        
        wp_enqueue_style('wp-jquery-ui-dialog');
        wp_enqueue_style('wp-codemirror');
        wp_enqueue_script('wp-theme-plugin-editor');
        
        wp_enqueue_style('rhh-builder-css', RHH_PLUGIN_URL . 'assets/builder.css', [], RHH_VERSION);
        wp_enqueue_script('rhh-builder-js', RHH_PLUGIN_URL . 'assets/builder.js', ['jquery', 'jquery-ui-sortable', 'jquery-ui-dialog', 'jquery-ui-draggable'], RHH_VERSION, true);
        
        wp_localize_script('rhh-builder-js', 'rhhData', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'restUrl' => rest_url('rhh/v1/'),
            'nonce' => wp_create_nonce('rhh_nonce'),
            'siteUrl' => site_url(),
            'settings' => get_option($this->option_name, []),
            'templates' => get_option($this->templates_option, [])
        ]);
    }
    
    public function render_builder_page() {
        $settings = get_option($this->option_name, []);
        $pages = get_pages(['post_status' => 'publish']);
        ?>
        <div class="wrap rhh-wrap">
            <h1>🎨 Headless Visual Builder</h1>
            
            <div class="rhh-builder">
                <!-- Sidebar: Components -->
                <div class="rhh-sidebar">
                    <div class="rhh-section">
                        <h3>Content Source</h3>
                        <select id="rhh-source" class="widefat">
                            <option value="">-- Select WordPress Page --</option>
                            <?php foreach ($pages as $page): ?>
                                <option value="<?php echo $page->ID; ?>" <?php selected($settings['source_page_id'] ?? '', $page->ID); ?>>
                                    <?php echo esc_html($page->post_title); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button class="button button-primary" id="rhh-load-page">Load Page Content</button>
                    </div>
                    
                    <div class="rhh-section">
                        <h3>Components</h3>
                        <div class="rhh-components">
                            <div class="rhh-component-item" data-type="header">
                                <span class="dashicons dashicons-welcome-write-blog"></span> Header
                            </div>
                            <div class="rhh-component-item" data-type="hero">
                                <span class="dashicons dashicons-format-image"></span> Hero Section
                            </div>
                            <div class="rhh-component-item" data-type="content">
                                <span class="dashicons dashicons-media-document"></span> Content
                            </div>
                            <div class="rhh-component-item" data-type="grid">
                                <span class="dashicons dashicons-grid-view"></span> Post Grid
                            </div>
                            <div class="rhh-component-item" data-type="sidebar">
                                <span class="dashicons dashicons-align-none"></span> Sidebar
                            </div>
                            <div class="rhh-component-item" data-type="footer">
                                <span class="dashicons dashicons-arrow-down-alt"></span> Footer
                            </div>
                            <div class="rhh-component-item" data-type="html">
                                <span class="dashicons dashicons-editor-code"></span> Custom HTML
                            </div>
                            <div class="rhh-component-item" data-type="react">
                                <span class="dashicons dashicons-media-code"></span> React Component
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Canvas -->
                <div class="rhh-canvas">
                    <div class="rhh-canvas-header">
                        <h2>Layout Canvas</h2>
                        <div class="rhh-actions">
                            <button class="button" id="rhh-clear">Clear</button>
                            <button class="button button-primary" id="rhh-save">Save Template</button>
                            <button class="button button-secondary" id="rhh-preview">Preview</button>
                            <button class="button button-success" id="rhh-publish">Publish to Homepage</button>
                        </div>
                    </div>
                    <div id="rhh-canvas-area" class="rhh-canvas-area">
                        <div class="rhh-placeholder">Drag components here or select a page</div>
                    </div>
                </div>
                
                <!-- Properties -->
                <div class="rhh-properties">
                    <h3>Properties</h3>
                    <div id="rhh-properties-content">
                        <p class="rhh-no-selection">Select a component</p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Modals -->
        <div id="rhh-modal-save" title="Save Template" style="display:none;">
            <p>
                <label>Template Name:</label>
                <input type="text" id="rhh-template-name" class="widefat">
            </p>
        </div>
        
        <div id="rhh-modal-preview" title="Preview" style="display:none;">
            <iframe id="rhh-preview-frame" style="width:100%;height:500px;border:0;"></iframe>
        </div>
        <?php
    }
    
    public function render_templates_page() {
        $templates = get_option($this->templates_option, []);
        ?>
        <div class="wrap">
            <h1>Saved Templates</h1>
            <?php if (empty($templates)): ?>
                <p>No templates. <a href="<?php echo admin_url('admin.php?page=rhh-builder'); ?>">Create one</a>.</p>
            <?php else: ?>
                <table class="wp-list-table widefat striped">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($templates as $key => $template): ?>
                            <tr>
                                <td><strong><?php echo esc_html($template['name']); ?></strong></td>
                                <td><?php echo esc_html($template['created']); ?></td>
                                <td>
                                    <a href="<?php echo admin_url('admin.php?page=rhh-builder&template=' . $key); ?>" class="button">Edit</a>
                                    <button class="button rhh-delete-template" data-key="<?php echo esc_attr($key); ?>">Delete</button>
                                    <button class="button button-primary rhh-activate-template" data-key="<?php echo esc_attr($key); ?>">Activate</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }
    
    public function render_settings_page() {
        $settings = get_option($this->option_name, []);
        $pages = get_pages(['post_status' => 'publish']);
        
        if (isset($_POST['rhh_save_settings'])) {
            check_admin_referer('rhh_settings');
            $settings = [
                'react_app_url' => esc_url_raw($_POST['react_app_url']),
                'mode' => sanitize_text_field($_POST['mode']),
                'source_page_id' => intval($_POST['source_page_id'])
            ];
            update_option($this->option_name, $settings);
            echo '<div class="notice notice-success"><p>Settings saved!</p></div>';
        }
        ?>
        <div class="wrap">
            <h1>Headless Homepage Settings</h1>
            <form method="post">
                <?php wp_nonce_field('rhh_settings'); ?>
                <table class="form-table">
                    <tr>
                        <th>React App URL</th>
                        <td>
                            <input type="url" name="react_app_url" value="<?php echo esc_attr($settings['react_app_url'] ?? 'http://localhost:3000'); ?>" class="regular-text">
                        </td>
                    </tr>
                    <tr>
                        <th>Mode</th>
                        <td>
                            <select name="mode">
                                <option value="proxy" <?php selected($settings['mode'] ?? 'proxy', 'proxy'); ?>>Proxy (SEO-friendly)</option>
                                <option value="redirect" <?php selected($settings['mode'] ?? '', 'redirect'); ?>>Redirect</option>
                                <option value="api" <?php selected($settings['mode'] ?? '', 'api'); ?>>API Only</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>Default Source Page</th>
                        <td>
                            <select name="source_page_id">
                                <option value="">-- Select --</option>
                                <?php foreach ($pages as $page): ?>
                                    <option value="<?php echo $page->ID; ?>" <?php selected($settings['source_page_id'] ?? '', $page->ID); ?>>
                                        <?php echo esc_html($page->post_title); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                </table>
                <p>
                    <strong>API Endpoint:</strong> <code><?php echo rest_url('rhh/v1/homepage'); ?></code>
                </p>
                <?php submit_button('Save Settings', 'primary', 'rhh_save_settings'); ?>
            </form>
        </div>
        <?php
    }
    
    public function ajax_save_template() {
        check_ajax_referer('rhh_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('Permission denied');
        
        $name = sanitize_text_field($_POST['name'] ?? 'Untitled');
        $layout = json_decode(stripslashes($_POST['layout'] ?? '[]'), true);
        $source_page_id = intval($_POST['source_page_id'] ?? 0);
        
        if (empty($layout)) wp_send_json_error('Empty layout');
        
        $templates = get_option($this->templates_option, []);
        $key = 'template_' . time();
        
        $templates[$key] = [
            'name' => $name,
            'layout' => $layout,
            'source_page_id' => $source_page_id,
            'created' => current_time('mysql'),
            'active' => false
        ];
        
        update_option($this->templates_option, $templates);
        
        if (!empty($_POST['set_active'])) {
            update_option('rhh_active_template', $key);
            // Also update main settings
            $settings = get_option($this->option_name, []);
            $settings['source_page_id'] = $source_page_id;
            update_option($this->option_name, $settings);
        }
        
        wp_send_json_success(['key' => $key, 'message' => 'Saved']);
    }
    
    public function ajax_load_template() {
        check_ajax_referer('rhh_nonce', 'nonce');
        $key = sanitize_text_field($_POST['key'] ?? '');
        $templates = get_option($this->templates_option, []);
        
        if (!isset($templates[$key])) wp_send_json_error('Not found');
        wp_send_json_success($templates[$key]);
    }
    
    public function ajax_preview_template() {
        check_ajax_referer('rhh_nonce', 'nonce');
        $layout = json_decode(stripslashes($_POST['layout'] ?? '[]'), true);
        $source_page_id = intval($_POST['source_page_id'] ?? 0);
        
        $html = $this->generate_preview($layout, $source_page_id);
        wp_send_json_success(['html' => $html]);
    }
    
    public function ajax_get_page_blocks() {
        check_ajax_referer('rhh_nonce', 'nonce');
        $page_id = intval($_POST['page_id'] ?? 0);
        $page = get_post($page_id);
        
        if (!$page) wp_send_json_error('Page not found');
        
        $blocks = parse_blocks($page->post_content);
        $parsed = [];
        
        foreach ($blocks as $block) {
            if (empty($block['blockName'])) continue;
            $parsed[] = [
                'name' => $block['blockName'],
                'attrs' => $block['attrs'] ?? [],
                'innerHTML' => $block['innerHTML'] ?? ''
            ];
        }
        
        wp_send_json_success([
            'id' => $page->ID,
            'title' => $page->post_title,
            'blocks' => $parsed
        ]);
    }
    
    private function generate_preview($layout, $source_page_id) {
        ob_start();
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Preview - Headless Builder</title>
            <style>
                body { font-family: system-ui, sans-serif; line-height: 1.6; max-width: 1200px; margin: 0 auto; padding: 20px; }
                .rhh-preview-section { margin: 20px 0; padding: 20px; border: 2px solid #2271b1; border-radius: 4px; position: relative; }
                .rhh-preview-label { position: absolute; top: -10px; left: 10px; background: #2271b1; color: white; padding: 2px 10px; font-size: 12px; border-radius: 3px; }
            </style>
        </head>
        <body>
            <h1>🔍 Headless Page Preview</h1>
            <?php foreach ($layout as $component): 
                $type = $component['type'] ?? 'unknown';
                $props = $component['props'] ?? [];
            ?>
            <div class="rhh-preview-section">
                <span class="rhh-preview-label"><?php echo esc_html($type); ?></span>
                <?php $this->render_component_preview($type, $props, $source_page_id); ?>
            </div>
            <?php endforeach; ?>
        </body>
        </html>
        <?php
        return ob_get_clean();
    }
    
    private function render_component_preview($type, $props, $source_page_id) {
        switch($type) {
            case 'header':
                echo '<header style="background: ' . esc_attr($props['bg_color'] ?? '#f8f9fa') . '; padding: 20px; text-align: center;">';
                echo '<h2>' . esc_html($props['title'] ?? get_bloginfo('name')) . '</h2>';
                if (!empty($props['show_nav'])) echo '<nav>Home | About | Contact</nav>';
                echo '</header>';
                break;
                
            case 'hero':
                echo '<section style="background: linear-gradient(135deg, ' . esc_attr($props['gradient_start'] ?? '#667eea') . ', ' . esc_attr($props['gradient_end'] ?? '#764ba2') . '); color: white; padding: 60px 20px; text-align: center;">';
                echo '<h1>' . esc_html($props['headline'] ?? 'Welcome') . '</h1>';
                echo '<p>' . esc_html($props['subheadline'] ?? 'Subtitle') . '</p>';
                if (!empty($props['cta_text'])) {
                    echo '<button style="background: ' . esc_attr($props['cta_color'] ?? '#ff6b6b') . '; color: white; padding: 12px 24px; border: none; border-radius: 4px;">' . esc_html($props['cta_text']) . '</button>';
                }
                echo '</section>';
                break;
                
            case 'content':
                if ($source_page_id && $page = get_post($source_page_id)) {
                    echo '<article>';
                    if (!empty($props['show_title'])) echo '<h2>' . esc_html($page->post_title) . '</h2>';
                    echo apply_filters('the_content', $page->post_content);
                    echo '</article>';
                } else {
                    echo '<p><em>Content will appear here</em></p>';
                }
                break;
                
            case 'grid':
                $cols = intval($props['columns'] ?? 3);
                echo '<div style="display: grid; grid-template-columns: repeat(' . $cols . ', 1fr); gap: 20px;">';
                for ($i = 1; $i <= $cols; $i++) {
                    echo '<div style="background: #f8f9fa; padding: 20px; border-radius: 4px;">';
                    echo '<div style="height: 100px; background: #ddd; margin-bottom: 10px;"></div>';
                    echo '<h4>Post ' . $i . '</h4>';
                    echo '</div>';
                }
                echo '</div>';
                break;
                
            case 'html':
                echo '<div>' . ($props['html'] ?? '<p>Custom HTML</p>') . '</div>';
                break;
                
            case 'react':
                echo '<div style="background: #e8f4f8; padding: 20px; border-left: 4px solid #2271b1;">';
                echo '<strong>&lt;' . esc_html($props['component_name'] ?? 'Component') . ' /&gt;</strong>';
                echo '<br><small>React Component (renders in actual app)</small>';
                echo '</div>';
                break;
                
            default:
                echo '<p>Component: ' . esc_html($type) . '</p>';
        }
    }
}