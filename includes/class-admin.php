<?php
/**
 * Native settings screen. Connect opens the store's own approve page. This file does not embed the app.
 *
 * @package ProductStudio
 */

if (!defined('ABSPATH')) {
    exit;
}

class ProductStudio_Admin {
    public static function register() {
        add_filter('option_page_capability_productstudio', array(__CLASS__, 'settings_capability'));
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_init', array(__CLASS__, 'settings'));
        add_action('admin_post_productstudio_connect', array(__CLASS__, 'start_connect'));
        add_action('admin_post_productstudio_disconnect', array(__CLASS__, 'disconnect'));
        add_action('rest_api_init', array(__CLASS__, 'rest'));
    }

    public static function menu() {
        add_submenu_page(
            'woocommerce',
            'ProductStudio',
            'ProductStudio',
            'manage_woocommerce',
            'productstudio',
            array(__CLASS__, 'render')
        );
    }

    /**
     * Shop Managers can save this screen. The menu uses the same capability.
     *
     * @return string
     */
    public static function settings_capability() {
        return 'manage_woocommerce';
    }

    public static function settings() {
        register_setting(
            'productstudio',
            'productstudio_display_mode',
            array(
                'type' => 'string',
                'sanitize_callback' => array('ProductStudio_Designer', 'sanitize_display_mode'),
                'default' => 'fullscreen',
            )
        );
        register_setting(
            'productstudio',
            'productstudio_replace_native_ui',
            array(
                'type' => 'string',
                'sanitize_callback' => array('ProductStudio_Designer', 'sanitize_replace_native_ui'),
                'default' => 'yes',
            )
        );
        register_setting(
            'productstudio',
            'productstudio_show_credit',
            array(
                'type' => 'string',
                'sanitize_callback' => function ($value) {
                    return $value === 'yes' ? 'yes' : '';
                },
                'default' => '',
            )
        );
        register_setting(
            'productstudio',
            'productstudio_app_url',
            array(
                'type' => 'string',
                'sanitize_callback' => 'productstudio_sanitize_app_url',
                'default' => productstudio_default_app_url(),
            )
        );
    }

    /**
     * @return string
     */
    public static function app_url() {
        return productstudio_app_url();
    }

    /**
     * HTTPS host from the configured ProductStudio address. HTTP, including localhost, stays off the redirect list.
     *
     * @param mixed $hosts
     * @return array<int, string>
     */
    public static function allow_redirect_host($hosts) {
        if (!is_array($hosts)) {
            $hosts = array();
        }
        $parts = wp_parse_url(self::app_url());
        $scheme = is_array($parts) && isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : '';
        $host = is_array($parts) && isset($parts['host']) ? strtolower((string) $parts['host']) : '';
        if ($scheme !== 'https' || $host === '' || in_array($host, $hosts, true)) {
            return $hosts;
        }
        $hosts[] = $host;
        return $hosts;
    }

    /**
     * @return array{connected: bool, store_key: string, webhooks_ready: bool, app_url: string}
     */
    public static function connection_state() {
        return array(
            'connected' => get_option('productstudio_connected', '') === 'yes',
            'store_key' => (string) get_option('productstudio_store_key', ''),
            'webhooks_ready' => get_option('productstudio_webhooks_ready', '') === 'yes',
            'app_url' => productstudio_app_url(),
        );
    }

    public static function render() {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        $state = self::connection_state();
        $credit = get_option('productstudio_show_credit', '') === 'yes';
        $replace = ProductStudio_Designer::replace_native_ui_enabled();
        $mode = ProductStudio_Designer::display_mode();
        $locked = defined('PRODUCTSTUDIO_APP_URL') && is_string(PRODUCTSTUDIO_APP_URL) && PRODUCTSTUDIO_APP_URL !== '';
        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('ProductStudio', 'productstudio') . '</h1>';
        echo '<p>' . esc_html__('Connect this store, then the designer appears on mapped product pages. The editor stays on ProductStudio. This screen does not load it.', 'productstudio') . '</p>';
        if ($state['connected']) {
            echo '<p><strong>' . esc_html__('Connected', 'productstudio') . '</strong>';
            if ($state['store_key'] !== '') {
                echo ' ' . esc_html__('to', 'productstudio') . ' ' . esc_html($state['store_key']);
            }
            echo '.</p>';
            if ($state['webhooks_ready']) {
                echo '<p>' . esc_html__('Webhooks are registered.', 'productstudio') . '</p>';
            } else {
                echo '<p>' . esc_html__('Webhooks are not registered yet.', 'productstudio') . '</p>';
            }
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('productstudio_disconnect');
            echo '<input type="hidden" name="action" value="productstudio_disconnect" />';
            echo '<button type="submit" class="button">' . esc_html__('Disconnect ProductStudio', 'productstudio') . '</button>';
            echo '</form>';
        } else {
            echo '<p><strong>' . esc_html__('Not connected.', 'productstudio') . '</strong> ' . esc_html__('Connecting registers webhooks automatically.', 'productstudio') . '</p>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('productstudio_connect');
            echo '<input type="hidden" name="action" value="productstudio_connect" />';
            echo '<button type="submit" class="button button-primary">' . esc_html__('Connect ProductStudio', 'productstudio') . '</button>';
            echo '</form>';
        }
        echo '<form method="post" action="options.php">';
        settings_fields('productstudio');
        echo '<table class="form-table"><tbody><tr><th scope="row"><label for="productstudio_app_url">' . esc_html__('ProductStudio address', 'productstudio') . '</label></th><td>';
        echo '<input name="productstudio_app_url" id="productstudio_app_url" type="url" class="regular-text" value="' . esc_attr($state['app_url']) . '" ' . ($locked ? 'readonly="readonly"' : '') . ' />';
        echo '<p class="description">' . esc_html__('Leave the ProductStudio service unless you are testing a local or staging copy. The PRODUCTSTUDIO_APP_URL constant overrides this field.', 'productstudio') . '</p>';
        echo '</td></tr></tbody></table>';
        echo '<p><label for="productstudio_display_mode">' . esc_html__('Customizer display', 'productstudio') . '</label><br />';
        echo '<select name="productstudio_display_mode" id="productstudio_display_mode">';
        echo '<option value="fullscreen"' . ($mode === 'fullscreen' ? ' selected="selected"' : '') . '>' . esc_html__('Full screen', 'productstudio') . '</option>';
        echo '<option value="inline"' . ($mode === 'inline' ? ' selected="selected"' : '') . '>' . esc_html__('Inline on the product page', 'productstudio') . '</option>';
        echo '</select></p>';
        echo '<input type="hidden" name="productstudio_replace_native_ui" value="" />';
        echo '<p><label><input type="checkbox" name="productstudio_replace_native_ui" value="yes" ' . checked($replace, true, false) . ' /> ' . esc_html__('Replace the native product gallery, title, price, and add to cart with the ProductStudio customizer', 'productstudio') . '</label></p>';
        echo '<label><input type="checkbox" name="productstudio_show_credit" value="yes" ' . checked($credit, true, false) . ' /> ' . esc_html__('Show “Powered by ProductStudio” on the product page', 'productstudio') . '</label>';
        submit_button();
        echo '</form></div>';
    }

    public static function start_connect() {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You cannot connect ProductStudio.', 'productstudio'));
        }
        check_admin_referer('productstudio_connect');
        $token = self::mint_handoff();
        $target = productstudio_app_url() . '/api/woocommerce/auth?shop=' . rawurlencode(home_url('/')) . '&handoff=' . rawurlencode($token);
        productstudio_redirect($target);
    }

    public static function disconnect() {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You cannot disconnect ProductStudio.', 'productstudio'));
        }
        check_admin_referer('productstudio_disconnect');
        productstudio_notify_uninstall();
        self::clear_connection();
        productstudio_redirect(admin_url('admin.php?page=productstudio'));
    }

    /**
     * @return string
     */
    public static function mint_handoff() {
        $token = bin2hex(random_bytes(24));
        update_option(
            'productstudio_handoff',
            array(
                'token' => $token,
                'expires' => time() + (10 * 60),
            )
        );
        return $token;
    }

    /**
     * @param array<string, mixed> $params
     * @return array{ok?: bool, error?: string}
     */
    public static function apply_handoff($params) {
        $token = isset($params['handoff']) ? (string) $params['handoff'] : '';
        $stored = get_option('productstudio_handoff', array());
        if (!is_array($stored) || empty($stored['token']) || !is_string($stored['token'])) {
            return array('error' => 'Unknown connect attempt.');
        }
        $expires = isset($stored['expires']) ? (int) $stored['expires'] : 0;
        if ($expires < time()) {
            return array('error' => 'Expired connect attempt.');
        }
        if (strlen($token) !== strlen($stored['token']) || !hash_equals($stored['token'], $token)) {
            return array('error' => 'Unknown connect attempt.');
        }
        $webhook_url = isset($params['webhookUrl']) ? (string) $params['webhookUrl'] : '';
        $webhook_secret = isset($params['webhookSecret']) ? (string) $params['webhookSecret'] : '';
        $store_key = isset($params['storeKey']) ? sanitize_text_field((string) $params['storeKey']) : '';
        $parts = wp_parse_url($webhook_url);
        $scheme = is_array($parts) && isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : '';
        if ($scheme !== 'https' || $store_key === '' || !preg_match('/^[A-Za-z0-9._-]{8,128}$/', $webhook_secret)) {
            return array('error' => 'Missing webhook.');
        }
        update_option('productstudio_webhook_url', esc_url_raw($webhook_url));
        update_option('productstudio_webhook_secret', $webhook_secret);
        update_option('productstudio_store_key', $store_key);
        update_option('productstudio_connected', 'yes');
        delete_option('productstudio_handoff');
        ProductStudio_Webhooks::register_topics();
        return array('ok' => true);
    }

    public static function clear_connection() {
        ProductStudio_Webhooks::remove_topics();
        update_option('productstudio_connected', '');
        update_option('productstudio_webhook_secret', '');
        update_option('productstudio_webhook_url', '');
        update_option('productstudio_webhooks_ready', '');
        update_option('productstudio_store_key', '');
        delete_option('productstudio_handoff');
    }

    public static function rest() {
        register_rest_route(
            'productstudio/v1',
            '/connect',
            array(
                'methods' => 'POST',
                'callback' => array(__CLASS__, 'rest_connect'),
                'permission_callback' => array(__CLASS__, 'rest_permission'),
            )
        );
    }

    /**
     * @param object $request REST request.
     */
    public static function rest_permission($request) {
        $token = is_object($request) && method_exists($request, 'get_param') ? (string) $request->get_param('handoff') : '';
        $stored = get_option('productstudio_handoff', array());
        if (!is_array($stored) || empty($stored['token']) || !is_string($stored['token'])) {
            return false;
        }
        if ($token === '' || strlen($token) !== strlen($stored['token'])) {
            return false;
        }
        return hash_equals($stored['token'], $token);
    }

    /**
     * @param object $request REST request.
     * @return array{ok?: bool, error?: string}|WP_Error
     */
    public static function rest_connect($request) {
        $result = self::apply_handoff(
            array(
                'handoff' => (string) $request->get_param('handoff'),
                'webhookUrl' => (string) $request->get_param('webhookUrl'),
                'webhookSecret' => (string) $request->get_param('webhookSecret'),
                'storeKey' => (string) $request->get_param('storeKey'),
            )
        );
        if (!empty($result['error']) && class_exists('WP_Error')) {
            return new WP_Error('productstudio_connect', $result['error'], array('status' => 400));
        }
        return $result;
    }
}
