<?php
/**
 * Storefront designer. A local script mounts the ProductStudio page on a mapped product.
 *
 * @package ProductStudio
 */

if (!defined('ABSPATH')) {
    exit;
}

class ProductStudio_Designer {
    public static function register() {
        add_action('wp_enqueue_scripts', array(__CLASS__, 'scripts'));
        add_action('woocommerce_before_add_to_cart_form', array(__CLASS__, 'mount'));
        add_filter('render_block', array(__CLASS__, 'render_block'), 10, 2);
        add_action('woocommerce_after_single_product', array(__CLASS__, 'credit'));
        add_filter('body_class', array(__CLASS__, 'body_class'));
    }

    /**
     * Full screen unless the merchant saved inline. A missing option stays full screen.
     *
     * @return string
     */
    public static function display_mode() {
        $value = get_option('productstudio_display_mode', 'fullscreen');
        return $value === 'inline' ? 'inline' : 'fullscreen';
    }

    /**
     * @param mixed $value
     * @return string
     */
    public static function sanitize_display_mode($value) {
        return $value === 'inline' ? 'inline' : 'fullscreen';
    }

    /**
     * @return string
     */
    public static function cart_url() {
        if (function_exists('wc_get_cart_url')) {
            return (string) wc_get_cart_url();
        }
        return function_exists('home_url') ? (string) home_url('/cart/') : '/cart';
    }

    /**
     * Designer route. Matches app/s/[shop]/[handle].
     *
     * @param string $app_url
     * @param string $store_key
     * @param string $handle
     * @return string
     */
    public static function embed_url($app_url, $store_key, $handle) {
        $base = rtrim((string) $app_url, '/');
        $store = rawurlencode(trim((string) $store_key));
        $slug = rawurlencode(trim((string) $handle));
        if ($base === '' || $store === '' || $slug === '') {
            return '';
        }
        return $base . '/s/' . $store . '/' . $slug;
    }

    /**
     * Mapping saved on the WooCommerce product during catalog sync.
     *
     * @param int $product_id
     * @return array<string, mixed>|null
     */
    public static function product_view($product_id) {
        $product_id = (int) $product_id;
        if ($product_id < 1 || get_option('productstudio_connected', '') !== 'yes') {
            return null;
        }
        $handle = (string) get_post_meta($product_id, '_productstudio_handle', true);
        $mapped = (string) get_post_meta($product_id, '_productstudio_store_key', true);
        $store = (string) get_option('productstudio_store_key', '');
        if ($handle === '' || $store === '' || $mapped !== $store) {
            return null;
        }
        $app = productstudio_app_url();
        $embed = self::embed_url($app, $store, $handle);
        if ($embed === '') {
            return null;
        }
        $params = array();
        if (get_option('productstudio_show_credit', '') === 'yes') {
            $params['credit'] = 'yes';
        }
        if (self::display_mode() === 'fullscreen') {
            $params['display'] = 'fullscreen';
        }
        if ($params) {
            $embed .= '?' . http_build_query($params);
        }
        return array(
            'appUrl' => $app,
            'storeKey' => $store,
            'handle' => $handle,
            'productId' => $product_id,
            'embedUrl' => $embed,
            'showCredit' => get_option('productstudio_show_credit', '') === 'yes' ? 'yes' : '',
            'storeApiNonce' => wp_create_nonce('wc_store_api'),
            'storeApiRoot' => rest_url('wc/store/v1/'),
        );
    }

    /**
     * Cache key for designer.js. A new zip changes the file time, so browsers drop the old script.
     *
     * @return string
     */
    public static function asset_version($file) {
        $path = PRODUCTSTUDIO_DIR . ltrim((string) $file, '/');
        $mtime = filemtime($path);
        if ($mtime === false) {
            return PRODUCTSTUDIO_VERSION;
        }
        return (string) $mtime;
    }

    public static function script_version() {
        return self::asset_version('assets/designer.js');
    }

    /**
     * On unless a merchant saved the setting off. A missing option stays on.
     *
     * @return bool
     */
    public static function replace_native_ui_enabled() {
        $value = get_option('productstudio_replace_native_ui', 'yes');
        return $value === 'yes' || $value === true || $value === 1 || $value === '1';
    }

    /**
     * @param mixed $value
     * @return string
     */
    public static function sanitize_replace_native_ui($value) {
        if ($value === 'yes' || $value === true || $value === 1 || $value === '1' || $value === 'true') {
            return 'yes';
        }
        return '';
    }

    /**
     * Hide the theme product gallery and form only on a mapped single product.
     *
     * @param int $product_id
     * @return bool
     */
    public static function replaces_native_ui($product_id = 0) {
        if (!self::replace_native_ui_enabled()) {
            return false;
        }
        if (!function_exists('is_product') || !is_product()) {
            return false;
        }
        $id = (int) $product_id;
        if ($id < 1 && function_exists('get_queried_object_id')) {
            $id = (int) get_queried_object_id();
        }
        if ($id < 1) {
            $id = (int) get_the_ID();
        }
        return self::product_view($id) !== null;
    }

    /**
     * @param array<int, string> $classes
     * @return array<int, string>
     */
    public static function body_class($classes) {
        if (!is_array($classes)) {
            $classes = array();
        }
        if (self::replaces_native_ui()) {
            $classes[] = 'productstudio-replace-product-ui';
        }
        if (self::display_mode() === 'fullscreen' && function_exists('is_product') && is_product() && self::product_view((int) get_queried_object_id())) {
            $classes[] = 'productstudio-fullscreen';
        }
        return $classes;
    }

    public static function scripts() {
        if (!function_exists('is_product') || !is_product()) {
            return;
        }
        $view = self::product_view((int) get_the_ID());
        if (!$view) {
            return;
        }
        wp_enqueue_script(
            'productstudio-designer',
            plugins_url('assets/designer.js', PRODUCTSTUDIO_FILE),
            array(),
            self::script_version(),
            true
        );
        wp_localize_script('productstudio-designer', 'productstudioDesigner', $view);
        if (!self::replaces_native_ui((int) get_the_ID())) {
            return;
        }
        wp_enqueue_style(
            'productstudio-product-page',
            plugins_url('assets/product-page.css', PRODUCTSTUDIO_FILE),
            array(),
            self::asset_version('assets/product-page.css')
        );
    }

    public static function mount() {
        if (!self::product_view((int) get_the_ID())) {
            return;
        }
        echo self::mount_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mount_html() escapes every attribute and string it builds.
    }

    /**
     * Classic templates hit the add-to-cart hook. Block templates hit render_block.
     * The marker keeps a product page from printing the mount twice.
     *
     * @param string $content
     * @param array<string, mixed> $block
     * @return string
     */
    public static function render_block($content, $block) {
        $name = is_array($block) && isset($block['blockName']) ? (string) $block['blockName'] : '';
        if ($name !== 'woocommerce/add-to-cart-form' && $name !== 'woocommerce/add-to-cart-with-options' && $name !== 'woocommerce/product-button') {
            return $content;
        }
        if (!is_string($content) || strpos($content, 'data-productstudio-designer') !== false) {
            return $content;
        }
        // Related-product loops also render woocommerce/product-button. Mount only
        // on the single product page, and only for the product this page queries.
        if (!self::is_queried_product()) {
            return $content;
        }
        return self::mount_html() . $content;
    }

    /**
     * True when the current post is the product the single product page queried.
     *
     * @return bool
     */
    private static function is_queried_product() {
        if (!function_exists('is_product') || !is_product()) {
            return false;
        }
        if (!function_exists('get_the_ID') || !function_exists('get_queried_object_id')) {
            return false;
        }
        $queried = (int) get_queried_object_id();
        return $queried > 0 && (int) get_the_ID() === $queried;
    }

    /**
     * @return string
     */
    public static function mount_html() {
        if (!empty($GLOBALS['productstudio_mount_rendered'])) {
            return '';
        }
        if (!self::product_view((int) get_the_ID())) {
            return '';
        }
        $GLOBALS['productstudio_mount_rendered'] = true;
        $mode = self::display_mode();
        $title = function_exists('get_the_title') ? wp_strip_all_tags((string) get_the_title()) : '';
        $html = '<div class="productstudio-designer" data-productstudio-designer="1" data-display-mode="' . esc_attr($mode) . '" data-product-title="' . esc_attr($title) . '" data-cart-url="' . esc_url(self::cart_url()) . '"></div>';
        if ($mode === 'fullscreen') {
            $html .= '<p class="productstudio-reopen"><button type="button" data-productstudio-open="1">' . esc_html__('Open customizer', 'productstudio') . '</button></p>';
        }
        return $html;
    }

    /**
     * Public credit stays hidden unless the merchant checked the setting.
     */
    public static function credit() {
        if (get_option('productstudio_show_credit', '') !== 'yes') {
            return;
        }
        echo '<p class="productstudio-credit">' . esc_html__('Powered by ProductStudio', 'productstudio') . '</p>';
    }
}
