<?php
if (!defined('ABSPATH')) exit;

add_action('rest_api_init', function () {
    register_rest_route('react-home-headless/v1', '/settings', [
        [
            'methods' => WP_REST_Server::READABLE,
            'callback' => function () {
                return rest_ensure_response(RHHV_Plugin::get_settings());
            },
            'permission_callback' => '__return_true',
        ],
        [
            'methods' => WP_REST_Server::EDITABLE,
            'callback' => function (WP_REST_Request $request) {
                if (!current_user_can('manage_options')) {
                    return new WP_Error('forbidden', __('You do not have permission.', 'react-home-headless-vite'), ['status' => 403]);
                }

                $params = $request->get_json_params();
                if (!is_array($params)) $params = [];

                update_option(RHHV_OPTION_KEY, $params);
                return rest_ensure_response([
                    'success' => true,
                    'settings' => RHHV_Plugin::get_settings(),
                ]);
            },
            'permission_callback' => function () {
                return current_user_can('manage_options');
            },
        ],
    ]);
});
