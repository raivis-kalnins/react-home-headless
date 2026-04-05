<?php
if (!defined('ABSPATH')) exit;

add_action('admin_menu', function () {
    add_menu_page(
        __('React Home Headless', 'react-home-headless-vite'),
        __('React Home Headless', 'react-home-headless-vite'),
        'manage_options',
        'rhhv-settings',
        'rhhv_render_settings_page',
        'dashicons-layout',
        58
    );
});

add_action('admin_init', function () {
    register_setting('rhhv_settings_group', RHHV_OPTION_KEY, [
        'type' => 'array',
        'sanitize_callback' => 'rhhv_sanitize_settings',
        'default' => RHHV_Plugin::defaults(),
    ]);
});

function rhhv_sanitize_settings($input) {
    $defaults = RHHV_Plugin::defaults();
    $out = $defaults;

    if (!is_array($input)) return $out;

    foreach (['eyebrow','title','text','buttonText','buttonUrl'] as $field) {
        $out['hero'][$field] = sanitize_text_field($input['hero'][$field] ?? $defaults['hero'][$field]);
    }

    foreach (['title','text','buttonText','buttonUrl'] as $field) {
        $out['cta'][$field] = sanitize_text_field($input['cta'][$field] ?? $defaults['cta'][$field]);
    }

    if (!empty($input['features']) && is_array($input['features'])) {
        $out['features'] = [];
        foreach ($input['features'] as $feature) {
            $out['features'][] = [
                'title' => sanitize_text_field($feature['title'] ?? ''),
                'text' => sanitize_text_field($feature['text'] ?? ''),
            ];
        }
    }

    if (!empty($input['testimonials']) && is_array($input['testimonials'])) {
        $out['testimonials'] = [];
        foreach ($input['testimonials'] as $item) {
            $out['testimonials'][] = [
                'name' => sanitize_text_field($item['name'] ?? ''),
                'role' => sanitize_text_field($item['role'] ?? ''),
                'quote' => sanitize_text_field($item['quote'] ?? ''),
            ];
        }
    }

    return $out;
}

function rhhv_render_settings_page() {
    $settings = RHHV_Plugin::get_settings();
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('React Home Headless Settings', 'react-home-headless-vite'); ?></h1>
        <p><?php esc_html_e('Fallback WordPress admin settings for the React homepage.', 'react-home-headless-vite'); ?></p>
        <p><code>[react_home_headless]</code></p>
        <form method="post" action="options.php">
            <?php settings_fields('rhhv_settings_group'); ?>

            <h2><?php esc_html_e('Hero', 'react-home-headless-vite'); ?></h2>
            <?php foreach (['eyebrow'=>'Eyebrow','title'=>'Title','text'=>'Text','buttonText'=>'Button Text','buttonUrl'=>'Button URL'] as $key => $label): ?>
                <p>
                    <label>
                        <strong><?php echo esc_html($label); ?></strong><br>
                        <input type="text" class="regular-text" name="<?php echo esc_attr(RHHV_OPTION_KEY); ?>[hero][<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($settings['hero'][$key] ?? ''); ?>">
                    </label>
                </p>
            <?php endforeach; ?>

            <h2><?php esc_html_e('Features', 'react-home-headless-vite'); ?></h2>
            <?php foreach (($settings['features'] ?? []) as $i => $feature): ?>
                <div style="padding:12px;border:1px solid #ddd;margin-bottom:12px;">
                    <p><input type="text" class="regular-text" name="<?php echo esc_attr(RHHV_OPTION_KEY); ?>[features][<?php echo esc_attr($i); ?>][title]" value="<?php echo esc_attr($feature['title'] ?? ''); ?>" placeholder="Title"></p>
                    <p><input type="text" class="regular-text" name="<?php echo esc_attr(RHHV_OPTION_KEY); ?>[features][<?php echo esc_attr($i); ?>][text]" value="<?php echo esc_attr($feature['text'] ?? ''); ?>" placeholder="Text"></p>
                </div>
            <?php endforeach; ?>

            <h2><?php esc_html_e('CTA', 'react-home-headless-vite'); ?></h2>
            <?php foreach (['title'=>'Title','text'=>'Text','buttonText'=>'Button Text','buttonUrl'=>'Button URL'] as $key => $label): ?>
                <p>
                    <label>
                        <strong><?php echo esc_html($label); ?></strong><br>
                        <input type="text" class="regular-text" name="<?php echo esc_attr(RHHV_OPTION_KEY); ?>[cta][<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($settings['cta'][$key] ?? ''); ?>">
                    </label>
                </p>
            <?php endforeach; ?>

            <h2><?php esc_html_e('Testimonials', 'react-home-headless-vite'); ?></h2>
            <?php foreach (($settings['testimonials'] ?? []) as $i => $item): ?>
                <div style="padding:12px;border:1px solid #ddd;margin-bottom:12px;">
                    <p><input type="text" class="regular-text" name="<?php echo esc_attr(RHHV_OPTION_KEY); ?>[testimonials][<?php echo esc_attr($i); ?>][name]" value="<?php echo esc_attr($item['name'] ?? ''); ?>" placeholder="Name"></p>
                    <p><input type="text" class="regular-text" name="<?php echo esc_attr(RHHV_OPTION_KEY); ?>[testimonials][<?php echo esc_attr($i); ?>][role]" value="<?php echo esc_attr($item['role'] ?? ''); ?>" placeholder="Role"></p>
                    <p><input type="text" class="regular-text" name="<?php echo esc_attr(RHHV_OPTION_KEY); ?>[testimonials][<?php echo esc_attr($i); ?>][quote]" value="<?php echo esc_attr($item['quote'] ?? ''); ?>" placeholder="Quote"></p>
                </div>
            <?php endforeach; ?>

            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}
