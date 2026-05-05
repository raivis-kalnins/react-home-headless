<?php
if (!defined('ABSPATH')) exit;

class RHH_Admin {
    private static $instance = null;

    public static function instance() {
        if (self::$instance === null) self::$instance = new self();
        return self::$instance;
    }

    private function __construct() {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_init', [$this, 'settings']);
        add_action('admin_bar_menu', [$this, 'admin_bar'], 100);
    }

    public function menu() {
        add_options_page(__('React Headless Home', 'react-home-headless'), __('React Headless', 'react-home-headless'), 'manage_options', 'rhh-settings', [$this, 'render']);
    }

    public function settings() {
        register_setting('rhh_settings_group', RHH_Core::OPTION, ['type' => 'array', 'sanitize_callback' => ['RHH_Core', 'sanitize_settings'], 'default' => RHH_Core::defaults()]);
    }

    public function admin_bar($bar) {
        $settings = RHH_Core::get_settings();
        if (empty($settings['show_admin_bar_link']) || !current_user_can('manage_options')) return;
        $bar->add_node(['id' => 'rhh-settings', 'title' => __('React Headless', 'react-home-headless'), 'href' => admin_url('options-general.php?page=rhh-settings')]);
        $bar->add_node(['id' => 'rhh-api', 'parent' => 'rhh-settings', 'title' => __('Open homepage API', 'react-home-headless'), 'href' => rest_url('rhh/v1/homepage')]);
    }

    public function render() {
        if (!current_user_can('manage_options')) return;
        $settings = RHH_Core::get_settings();
        $pages = get_pages(['post_status' => 'publish', 'sort_column' => 'post_title']);
        $menus = get_registered_nav_menus();
        ?>
        <div class="wrap rhh-wrap">
            <h1><?php esc_html_e('React Headless Homepage', 'react-home-headless'); ?></h1>
            <p><?php esc_html_e('Use any normal WordPress block theme as the content editor, expose Gutenberg/WP BBuilder blocks through REST, and render a custom React homepage.', 'react-home-headless'); ?></p>

            <div style="display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:24px;align-items:start">
                <form method="post" action="options.php" style="background:#fff;border:1px solid #dcdcde;padding:20px;">
                    <?php settings_fields('rhh_settings_group'); ?>
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><?php esc_html_e('Enable headless homepage', 'react-home-headless'); ?></th>
                            <td><label><input type="checkbox" name="<?php echo esc_attr(RHH_Core::OPTION); ?>[enabled]" value="1" <?php checked($settings['enabled'], '1'); ?>> <?php esc_html_e('Handle the site homepage', 'react-home-headless'); ?></label></td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Source page', 'react-home-headless'); ?></th>
                            <td>
                                <select name="<?php echo esc_attr(RHH_Core::OPTION); ?>[source_page_id]">
                                    <option value="front" <?php selected($settings['source_page_id'], 'front'); ?>><?php esc_html_e('WordPress static front page', 'react-home-headless'); ?></option>
                                    <?php foreach ($pages as $page): ?>
                                        <option value="<?php echo esc_attr($page->ID); ?>" <?php selected((string) $settings['source_page_id'], (string) $page->ID); ?>><?php echo esc_html($page->post_title); ?> (#<?php echo (int) $page->ID; ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description"><?php esc_html_e('Build this page with core blocks, WP BBuilder blocks, ACF blocks or normal block-theme patterns.', 'react-home-headless'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Render mode', 'react-home-headless'); ?></th>
                            <td>
                                <select name="<?php echo esc_attr(RHH_Core::OPTION); ?>[mode]">
                                    <option value="embedded" <?php selected($settings['mode'], 'embedded'); ?>><?php esc_html_e('Embedded React app inside WordPress', 'react-home-headless'); ?></option>
                                    <option value="proxy" <?php selected($settings['mode'], 'proxy'); ?>><?php esc_html_e('Proxy external React app through WordPress', 'react-home-headless'); ?></option>
                                    <option value="redirect" <?php selected($settings['mode'], 'redirect'); ?>><?php esc_html_e('Redirect homepage to external React app', 'react-home-headless'); ?></option>
                                    <option value="api" <?php selected($settings['mode'], 'api'); ?>><?php esc_html_e('API only; do not replace homepage', 'react-home-headless'); ?></option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('External React app URL', 'react-home-headless'); ?></th>
                            <td><input type="url" class="regular-text" name="<?php echo esc_attr(RHH_Core::OPTION); ?>[react_app_url]" value="<?php echo esc_attr($settings['react_app_url']); ?>"><p class="description"><?php esc_html_e('Used for proxy/redirect mode and for rewriting internal links in API HTML.', 'react-home-headless'); ?></p></td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('React root ID', 'react-home-headless'); ?></th>
                            <td><input type="text" class="regular-text" name="<?php echo esc_attr(RHH_Core::OPTION); ?>[root_id]" value="<?php echo esc_attr($settings['root_id']); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Menu location', 'react-home-headless'); ?></th>
                            <td>
                                <select name="<?php echo esc_attr(RHH_Core::OPTION); ?>[menu_location]">
                                    <?php foreach ($menus as $location => $label): ?>
                                        <option value="<?php echo esc_attr($location); ?>" <?php selected($settings['menu_location'], $location); ?>><?php echo esc_html($label . ' (' . $location . ')'); ?></option>
                                    <?php endforeach; ?>
                                    <?php if (!$menus): ?><option value="primary">primary</option><?php endif; ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Performance / compatibility', 'react-home-headless'); ?></th>
                            <td>
                                <label><input type="checkbox" name="<?php echo esc_attr(RHH_Core::OPTION); ?>[load_react_cdn]" value="1" <?php checked($settings['load_react_cdn'], '1'); ?>> <?php esc_html_e('Load React 18 UMD from CDN in embedded mode', 'react-home-headless'); ?></label><br>
                                <label><input type="checkbox" name="<?php echo esc_attr(RHH_Core::OPTION); ?>[load_bootstrap]" value="1" <?php checked($settings['load_bootstrap'], '1'); ?>> <?php esc_html_e('Load Bootstrap CSS/JS from CDN', 'react-home-headless'); ?></label><br>
                                <label><input type="checkbox" name="<?php echo esc_attr(RHH_Core::OPTION); ?>[load_plugin_css]" value="1" <?php checked($settings['load_plugin_css'], '1'); ?>> <?php esc_html_e('Load plugin starter CSS', 'react-home-headless'); ?></label><br>
                                <label><input type="checkbox" name="<?php echo esc_attr(RHH_Core::OPTION); ?>[cors_enabled]" value="1" <?php checked($settings['cors_enabled'], '1'); ?>> <?php esc_html_e('Enable public CORS headers for RHH REST endpoints', 'react-home-headless'); ?></label><br>
                                <label><input type="checkbox" name="<?php echo esc_attr(RHH_Core::OPTION); ?>[fallback_rendered_content]" value="1" <?php checked($settings['fallback_rendered_content'], '1'); ?>> <?php esc_html_e('Print SEO fallback rendered content before React hydrates', 'react-home-headless'); ?></label><br>
                                <label><input type="checkbox" name="<?php echo esc_attr(RHH_Core::OPTION); ?>[head_cleanup]" value="1" <?php checked($settings['head_cleanup'], '1'); ?>> <?php esc_html_e('Clean common WordPress header noise on embedded homepage', 'react-home-headless'); ?></label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('REST cache seconds', 'react-home-headless'); ?></th>
                            <td><input type="number" min="0" name="<?php echo esc_attr(RHH_Core::OPTION); ?>[cache_seconds]" value="<?php echo esc_attr($settings['cache_seconds']); ?>"><p class="description"><?php esc_html_e('0 disables plugin-level REST caching.', 'react-home-headless'); ?></p></td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Admin bar link', 'react-home-headless'); ?></th>
                            <td><label><input type="checkbox" name="<?php echo esc_attr(RHH_Core::OPTION); ?>[show_admin_bar_link]" value="1" <?php checked($settings['show_admin_bar_link'], '1'); ?>> <?php esc_html_e('Show React Headless shortcut in admin bar', 'react-home-headless'); ?></label></td>
                        </tr>
                    </table>
                    <?php submit_button(__('Save settings', 'react-home-headless')); ?>
                </form>

                <aside style="background:#fff;border:1px solid #dcdcde;padding:20px;">
                    <h2><?php esc_html_e('Endpoints', 'react-home-headless'); ?></h2>
                    <p><a class="button button-primary" target="_blank" href="<?php echo esc_url(rest_url('rhh/v1/homepage')); ?>"><?php esc_html_e('Open homepage JSON', 'react-home-headless'); ?></a></p>
                    <p><code><?php echo esc_html(rest_url('rhh/v1/homepage')); ?></code></p>
                    <p><code><?php echo esc_html(rest_url('rhh/v1/navigation')); ?></code></p>
                    <p><code><?php echo esc_html(rest_url('rhh/v1/form')); ?></code></p>
                    <hr>
                    <h2><?php esc_html_e('Detected', 'react-home-headless'); ?></h2>
                    <ul>
                        <li>WP BBuilder: <strong><?php echo RHH_Core::is_wpbb_active() ? esc_html__('active', 'react-home-headless') : esc_html__('not detected', 'react-home-headless'); ?></strong></li>
                        <li>WP BBTheme: <strong><?php echo RHH_Core::is_bbtheme_active() ? esc_html__('active/detected', 'react-home-headless') : esc_html__('not detected', 'react-home-headless'); ?></strong></li>
                        <li>Theme: <strong><?php echo esc_html(wp_get_theme()->get('Name')); ?></strong></li>
                    </ul>
                    <p><?php esc_html_e('The React app receives rendered block HTML, block attributes, ACF fields, SEO payload, menu items and WP BBuilder status.', 'react-home-headless'); ?></p>
                </aside>
            </div>
        </div>
        <?php
    }
}
