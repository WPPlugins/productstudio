<?php
/**
 * Plugin Name: ProductStudio
 * Description: Connect a WooCommerce store to ProductStudio. The designer runs on the product page. The WordPress admin is not an embedded copy of the app.
 * Version: 0.2.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Plugin URI: https://productstudio-app.vercel.app
 * Author: ProductStudio
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: productstudio
 * Requires Plugins: woocommerce
 *
 * @package ProductStudio
 */

if (!defined('ABSPATH')) {
    exit;
}

define('PRODUCTSTUDIO_FILE', __FILE__);
define('PRODUCTSTUDIO_DIR', plugin_dir_path(__FILE__));
define('PRODUCTSTUDIO_VERSION', '0.2.0');

/**
 * Production service. A site can override this with the PRODUCTSTUDIO_APP_URL constant
 * or the productstudio_app_url setting for local and staging tests.
 */
function productstudio_default_app_url() {
    return 'https://productstudio-app.vercel.app';
}

/**
 * App origin. The constant wins, then the saved setting, then the production service.
 *
 * @return string
 */
function productstudio_app_url() {
    if (defined('PRODUCTSTUDIO_APP_URL') && is_string(PRODUCTSTUDIO_APP_URL) && PRODUCTSTUDIO_APP_URL !== '') {
        return productstudio_sanitize_app_url(PRODUCTSTUDIO_APP_URL);
    }
    $saved = get_option('productstudio_app_url', '');
    if (is_string($saved) && $saved !== '') {
        return productstudio_sanitize_app_url($saved);
    }
    return productstudio_default_app_url();
}

/**
 * Keep an https origin, or http only for localhost. Anything else falls back to the service.
 *
 * @param mixed $value Raw setting or constant.
 * @return string
 */
function productstudio_sanitize_app_url($value) {
    $raw = is_string($value) ? trim($value) : '';
    $parts = wp_parse_url($raw);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return productstudio_default_app_url();
    }
    $scheme = strtolower((string) $parts['scheme']);
    $host = strtolower((string) $parts['host']);
    $local = $host === 'localhost' || $host === '127.0.0.1';
    if ($scheme !== 'https' && !($scheme === 'http' && $local)) {
        return productstudio_default_app_url();
    }
    $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
    return $scheme . '://' . $host . $port;
}

/**
 * @param string $url Destination.
 */
if (!function_exists('productstudio_redirect')) {
    function productstudio_redirect($url) {
        add_filter('allowed_redirect_hosts', 'productstudio_allow_redirect_host');
        wp_safe_redirect($url);
        remove_filter('allowed_redirect_hosts', 'productstudio_allow_redirect_host');
        if (defined('PRODUCTSTUDIO_TEST')) {
            throw new RuntimeException('redirect');
        }
        exit;
    }
}

/**
 * WordPress drops wp_safe_redirect() unless the host is allowed. Only the configured HTTPS app host is added, and only for this redirect.
 *
 * @param mixed $hosts
 * @return array<int, string>
 */
function productstudio_allow_redirect_host($hosts) {
    if (!class_exists('ProductStudio_Admin')) {
        return is_array($hosts) ? $hosts : array();
    }
    return ProductStudio_Admin::allow_redirect_host($hosts);
}

add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

register_activation_hook(__FILE__, 'productstudio_activate');
register_uninstall_hook(__FILE__, 'productstudio_uninstall');

/**
 * Credit is off until a merchant opts in. The service address is filled in so nobody has to type it.
 */
function productstudio_activate() {
    if (get_option('productstudio_show_credit', null) === null) {
        add_option('productstudio_show_credit', '');
    }
    if (get_option('productstudio_app_url', null) === null) {
        add_option('productstudio_app_url', productstudio_default_app_url());
    }
}

/**
 * Tell ProductStudio this install is gone. The request uses the same HMAC as a WooCommerce webhook.
 */
function productstudio_notify_uninstall() {
    $url = get_option('productstudio_webhook_url', '');
    $secret = get_option('productstudio_webhook_secret', '');
    if (!$url || !$secret) {
        return;
    }
    $body = '{}';
    wp_remote_post(
        $url,
        array(
            'timeout' => 5,
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-WC-Webhook-Signature' => base64_encode(hash_hmac('sha256', $body, $secret, true)),
                'X-WC-Webhook-Topic' => 'action.productstudio_uninstalled',
                'X-WC-Webhook-Source' => home_url('/'),
                'X-WC-Webhook-Delivery-ID' => 'uninstall-' . gmdate('YmdHis'),
            ),
            'body' => $body,
        )
    );
}

/**
 * Uninstall hook. Disconnect uses the same notice before it clears the saved secret.
 */
function productstudio_uninstall() {
    productstudio_notify_uninstall();
}

require_once PRODUCTSTUDIO_DIR . 'includes/class-admin.php';
require_once PRODUCTSTUDIO_DIR . 'includes/class-designer.php';
require_once PRODUCTSTUDIO_DIR . 'includes/class-cart.php';
require_once PRODUCTSTUDIO_DIR . 'includes/class-webhooks.php';

add_action('plugins_loaded', function () {
    ProductStudio_Admin::register();
    ProductStudio_Designer::register();
    ProductStudio_Cart::register();
    ProductStudio_Webhooks::register();
});
