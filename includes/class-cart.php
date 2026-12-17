<?php
/**
 * Custom line price and design metadata.
 *
 * The Store API add-item route has no price field. Extra fields are copied into
 * cart item data. A custom price is applied only when its HMAC matches the secret
 * from connect and the signature has not expired. Classic and block carts both
 * use woocommerce_before_calculate_totals. Order item meta is written with the
 * order CRUD, which is HPOS-safe.
 *
 * @package ProductStudio
 */

if (!defined('ABSPATH')) {
    exit;
}

class ProductStudio_Cart {
    public static function register() {
        add_filter('woocommerce_store_api_add_to_cart_data', array(__CLASS__, 'cart_item_data'), 10, 2);
        add_filter('woocommerce_add_cart_item_data', array(__CLASS__, 'classic_cart_item_data'), 10, 3);
        add_filter('woocommerce_cart_item_thumbnail', array(__CLASS__, 'thumbnail'), 10, 3);
        add_filter('woocommerce_get_item_data', array(__CLASS__, 'item_data'), 10, 2);
        add_filter('rest_post_dispatch', array(__CLASS__, 'store_api_images'), 10, 3);
        add_filter('rest_request_after_callbacks', array(__CLASS__, 'store_api_images'), 10, 3);
        add_filter('woocommerce_hydration_request_after_callbacks', array(__CLASS__, 'store_api_images'), 10, 3);
        add_action('woocommerce_before_calculate_totals', array(__CLASS__, 'price'), 20);
        add_action('woocommerce_checkout_create_order_line_item', array(__CLASS__, 'order_meta'), 10, 3);
    }

    /**
     * Same bytes as the ProductStudio server's cartPriceMessage.
     *
     * @param string $store_key
     * @param string $product_id
     * @param string $design_id
     * @param string $unit_price_cents
     * @param string $expires_at
     * @return string
     */
    public static function price_message($store_key, $product_id, $design_id, $unit_price_cents, $expires_at) {
        return 'v1' . "\n" . $store_key . "\n" . $product_id . "\n" . $design_id . "\n" . $unit_price_cents . "\n" . $expires_at;
    }

    /**
     * @param array<string, mixed> $fields
     * @param int|null $now Unix seconds.
     * @return float|null Unit price in store currency, or null when the signature cannot be used.
     */
    public static function verify_signed_price($fields, $now = null) {
        $secret = (string) get_option('productstudio_webhook_secret', '');
        $signature = isset($fields['signature']) ? (string) $fields['signature'] : '';
        if ($secret === '' || $signature === '' || !preg_match('/^[0-9a-f]{64}$/', $signature)) {
            return null;
        }
        $store = isset($fields['store_key']) ? (string) $fields['store_key'] : '';
        $product = isset($fields['product_id']) ? (string) $fields['product_id'] : '';
        $design = isset($fields['design_id']) ? (string) $fields['design_id'] : '';
        $cents = isset($fields['unit_price_cents']) ? (string) $fields['unit_price_cents'] : '';
        $expires = isset($fields['expires_at']) ? (string) $fields['expires_at'] : '';
        if (!preg_match('/^[0-9]{1,12}$/', $cents) || !preg_match('/^[0-9]{1,12}$/', $expires)) {
            return null;
        }
        $expected_store = (string) get_option('productstudio_store_key', '');
        if ($expected_store === '' || $store !== $expected_store) {
            return null;
        }
        $expected_product = isset($fields['expected_product']) ? (string) $fields['expected_product'] : '';
        if ($expected_product === '' || $product === '' || $product !== $expected_product) {
            return null;
        }
        $now = $now === null ? time() : (int) $now;
        if ((int) $expires < $now) {
            return null;
        }
        $expected = hash_hmac('sha256', self::price_message($store, $product, $design, $cents, $expires), $secret);
        if (strlen($expected) !== strlen($signature) || !hash_equals($expected, $signature)) {
            return null;
        }
        return ((int) $cents) / 100;
    }

    /**
     * @return string[]
     */
    public static function field_names() {
        return array(
            'productstudio_unit_price_cents',
            'productstudio_design_id',
            'productstudio_proof_url',
            'productstudio_price_signature',
            'productstudio_price_expires',
            'productstudio_store_key',
            'productstudio_product_id',
        );
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, string>
     */
    public static function sanitize_fields($raw) {
        $clean = array();
        $cents = isset($raw['productstudio_unit_price_cents']) ? (string) $raw['productstudio_unit_price_cents'] : '';
        if (preg_match('/^[0-9]{1,12}$/', $cents)) {
            $clean['productstudio_unit_price_cents'] = $cents;
        }
        $design = isset($raw['productstudio_design_id']) ? sanitize_text_field((string) $raw['productstudio_design_id']) : '';
        if ($design !== '') {
            $clean['productstudio_design_id'] = $design;
        }
        $proof = isset($raw['productstudio_proof_url']) ? esc_url_raw((string) $raw['productstudio_proof_url']) : '';
        if ($proof !== '') {
            $clean['productstudio_proof_url'] = $proof;
        }
        $signature = isset($raw['productstudio_price_signature']) ? strtolower((string) $raw['productstudio_price_signature']) : '';
        if (preg_match('/^[0-9a-f]{64}$/', $signature)) {
            $clean['productstudio_price_signature'] = $signature;
        }
        $expires = isset($raw['productstudio_price_expires']) ? (string) $raw['productstudio_price_expires'] : '';
        if (preg_match('/^[0-9]{1,12}$/', $expires)) {
            $clean['productstudio_price_expires'] = $expires;
        }
        $store = isset($raw['productstudio_store_key']) ? sanitize_text_field((string) $raw['productstudio_store_key']) : '';
        if ($store !== '') {
            $clean['productstudio_store_key'] = $store;
        }
        $product = isset($raw['productstudio_product_id']) ? (string) $raw['productstudio_product_id'] : '';
        if (preg_match('/^[0-9]{1,12}$/', $product)) {
            $clean['productstudio_product_id'] = $product;
        }
        return $clean;
    }

    /**
     * @param object $request
     * @return array<string, string>
     */
    public static function fields_from_request($request) {
        if (!is_object($request)) {
            return array();
        }
        $json = method_exists($request, 'get_json_params') ? $request->get_json_params() : array();
        if (!is_array($json)) {
            $json = array();
        }
        $raw = array();
        foreach (self::field_names() as $name) {
            $value = method_exists($request, 'get_param') ? $request->get_param($name) : null;
            if (($value === null || $value === '') && array_key_exists($name, $json)) {
                $value = $json[$name];
            }
            if ($value !== null && $value !== '') {
                $raw[$name] = $value;
            }
        }
        return self::sanitize_fields($raw);
    }

    /**
     * @param array<string, mixed> $values
     * @param string $product_id
     * @param int|null $now
     * @return float|null
     */
    public static function accepted_unit_price($values, $product_id, $now = null) {
        return self::verify_signed_price(
            array(
                'store_key' => isset($values['productstudio_store_key']) ? (string) $values['productstudio_store_key'] : '',
                'product_id' => isset($values['productstudio_product_id']) ? (string) $values['productstudio_product_id'] : '',
                'design_id' => isset($values['productstudio_design_id']) ? (string) $values['productstudio_design_id'] : '',
                'unit_price_cents' => isset($values['productstudio_unit_price_cents']) ? (string) $values['productstudio_unit_price_cents'] : '',
                'expires_at' => isset($values['productstudio_price_expires']) ? (string) $values['productstudio_price_expires'] : '',
                'signature' => isset($values['productstudio_price_signature']) ? (string) $values['productstudio_price_signature'] : '',
                'expected_product' => (string) $product_id,
            ),
            $now
        );
    }

    public static function cart_item_data($data, $request) {
        $fields = self::fields_from_request($request);
        if (!isset($data['cart_item_data']) || !is_array($data['cart_item_data'])) {
            $data['cart_item_data'] = array();
        }
        foreach ($fields as $key => $value) {
            $data['cart_item_data'][$key] = $value;
        }
        if (empty($fields['productstudio_price_signature'])) {
            unset($data['cart_item_data']['productstudio_unit_price'], $data['cart_item_data']['productstudio_unit_price_cents']);
        }
        $details = self::read_details(self::request_value($request, 'productstudio_details'));
        if ($details) {
            $data['cart_item_data']['productstudio_details'] = $details;
        }
        return $data;
    }

    /**
     * Classic product form posts. Block cart adds use the Store API filter above.
     *
     * @param array<string, mixed> $cart_item_data
     * @param int $product_id
     * @param int $variation_id
     * @return array<string, mixed>
     */
    public static function classic_cart_item_data($cart_item_data, $product_id, $variation_id) {
        unset($variation_id);
        if (function_exists('wp_verify_nonce')) {
            $nonce = isset($_POST['woocommerce-add-to-cart-nonce']) ? sanitize_text_field(wp_unslash($_POST['woocommerce-add-to-cart-nonce'])) : '';
            if (!wp_verify_nonce($nonce, 'woocommerce-add-to-cart')) {
                return $cart_item_data;
            }
        }
        if (empty($_POST['productstudio_price_signature'])) {
            return $cart_item_data;
        }
        $raw = array();
        foreach (self::field_names() as $name) {
            if (isset($_POST[$name])) {
                $raw[$name] = wp_unslash($_POST[$name]); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_fields() validates each field below.
            }
        }
        $fields = self::sanitize_fields($raw);
        if (empty($fields['productstudio_product_id'])) {
            $fields['productstudio_product_id'] = (string) (int) $product_id;
        }
        if (empty($fields['productstudio_price_signature'])) {
            unset($fields['productstudio_unit_price_cents']);
        }
        $details = self::read_details(isset($_POST['productstudio_details']) ? wp_unslash($_POST['productstudio_details']) : null); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read_details() decodes JSON and sanitizes every key and value.
        if ($details) {
            $fields['productstudio_details'] = $details;
        }
        return array_merge($cart_item_data, $fields);
    }

    /**
     * Cart and checkout lines under the variation. Size stays on the variation attribute.
     *
     * @param array<int, array<string, mixed>> $item_data
     * @param mixed $cart_item
     * @return array<int, array<string, mixed>>
     */
    public static function item_data($item_data, $cart_item) {
        if (!is_array($item_data)) {
            $item_data = array();
        }
        if (!is_array($cart_item)) {
            return $item_data;
        }
        $seen = array();
        foreach ($item_data as $row) {
            if (is_array($row) && isset($row['key'])) {
                $seen[strtolower((string) $row['key'])] = true;
            }
        }
        $details = isset($cart_item['productstudio_details']) ? self::read_details($cart_item['productstudio_details']) : array();
        foreach ($details as $row) {
            $label = strtolower($row['key']);
            if (isset($seen[$label]) || self::is_size_label($row['key'])) {
                continue;
            }
            $item_data[] = array('key' => $row['key'], 'value' => $row['value']);
            $seen[$label] = true;
        }
        $design = isset($cart_item['productstudio_design_id']) ? self::detail_text($cart_item['productstudio_design_id'], 80) : '';
        if ($design !== '' && empty($seen['design id'])) {
            $item_data[] = array('key' => 'Design ID', 'value' => $design);
        }
        return $item_data;
    }

    /**
     * @param mixed $value
     * @return array<int, array{key: string, value: string}>
     */
    public static function read_details($value) {
        if (is_string($value)) {
            $trimmed = function_exists('wp_unslash') ? wp_unslash($value) : stripslashes($value);
            $decoded = json_decode($trimmed, true);
            if (!is_array($decoded)) {
                $decoded = json_decode(stripslashes($trimmed), true);
            }
            $value = is_array($decoded) ? $decoded : array();
        }
        if (!is_array($value)) {
            return array();
        }
        $clean = array();
        foreach ($value as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = isset($row['key']) ? self::detail_text($row['key'], 40) : '';
            $text = isset($row['value']) ? self::detail_text($row['value'], 180) : '';
            if ($key === '' || $text === '' || $key[0] === '_' || self::is_size_label($key)) {
                continue;
            }
            if (strtolower($key) === 'original' || (strtolower($key) === 'design' && strtolower($text) === 'original')) {
                continue;
            }
            $clean[] = array('key' => $key, 'value' => $text);
            if (count($clean) >= 12) {
                break;
            }
        }
        return $clean;
    }

    /**
     * Classic cart and checkout thumbnail. An insecure proof URL leaves the catalog image in place.
     *
     * @param string $thumbnail
     * @param mixed $cart_item
     * @param string $cart_item_key
     * @return string
     */
    public static function thumbnail($thumbnail, $cart_item, $cart_item_key) {
        unset($cart_item_key);
        $proof = self::cart_item_proof($cart_item);
        if ($proof === '') {
            return $thumbnail;
        }
        $name = self::cart_item_name($cart_item);
        return '<img src="' . esc_url($proof) . '" alt="' . esc_attr($name) . '" class="attachment-woocommerce_thumbnail size-woocommerce_thumbnail" />';
    }

    /**
     * Block Cart and Checkout read images from the Store API. Replace only a validated https proof.
     *
     * @param mixed $response
     * @param mixed $server
     * @param mixed $request
     * @return mixed
     */
    public static function store_api_images($response, $server, $request) {
        unset($server);
        if (is_object($response) && class_exists('WP_Error') && $response instanceof WP_Error) {
            return $response;
        }
        if (!self::is_cart_image_route(self::request_route($request))) {
            return $response;
        }
        $proofs = self::cart_proofs();
        if (is_array($response)) {
            $next = self::replace_proof_images($response, $proofs);
            return $next === null ? $response : $next;
        }
        if (!is_object($response) || !method_exists($response, 'get_data') || !method_exists($response, 'set_data')) {
            return $response;
        }
        $next = self::replace_proof_images($response->get_data(), $proofs);
        if ($next !== null) {
            $response->set_data($next);
        }
        return $response;
    }

    /**
     * @param mixed $data
     * @param array<string, string> $proofs
     * @return array<mixed>|null
     */
    public static function replace_proof_images($data, $proofs) {
        if ($proofs === array() || !is_array($data)) {
            return null;
        }
        $changed = false;
        if (isset($data['responses']) && is_array($data['responses'])) {
            foreach ($data['responses'] as $index => $response) {
                if (!is_array($response) || !isset($response['body']) || !is_array($response['body'])) {
                    continue;
                }
                $body = self::replace_proof_images($response['body'], $proofs);
                if ($body === null) {
                    continue;
                }
                $data['responses'][$index]['body'] = $body;
                $changed = true;
            }
            return $changed ? $data : null;
        }
        if (self::is_item_list($data)) {
            $items = array();
            foreach ($data as $item) {
                $items[] = self::image_for_item($item, $proofs, $changed);
            }
            return $changed ? $items : null;
        }
        if (is_array($data) && isset($data['items']) && is_array($data['items'])) {
            $items = array();
            foreach ($data['items'] as $item) {
                $items[] = self::image_for_item($item, $proofs, $changed);
            }
            if (!$changed) {
                return null;
            }
            $data['items'] = $items;
            return $data;
        }
        return null;
    }

    /**
     * @param mixed $item
     * @param array<string, string> $proofs
     * @param bool $changed
     * @return mixed
     */
    private static function image_for_item($item, $proofs, &$changed) {
        if (!is_array($item)) {
            return $item;
        }
        $key = isset($item['key']) ? (string) $item['key'] : '';
        $proof = $key !== '' && isset($proofs[$key]) ? $proofs[$key] : '';
        if ($proof === '') {
            return $item;
        }
        $current = isset($item['images'][0]) && is_array($item['images'][0]) ? $item['images'][0] : array();
        $name = isset($current['name']) && $current['name'] !== '' ? (string) $current['name'] : (isset($item['name']) ? (string) $item['name'] : '');
        $alt = isset($current['alt']) && $current['alt'] !== '' ? (string) $current['alt'] : (isset($item['name']) ? (string) $item['name'] : '');
        $item['images'] = array(
            array(
                'id' => self::proof_image_id($proof, isset($current['id']) ? $current['id'] : 0),
                'src' => $proof,
                'thumbnail' => $proof,
                'srcset' => '',
                'sizes' => '',
                'name' => $name,
                'alt' => $alt,
            ),
        );
        $changed = true;
        return $item;
    }

    /**
     * @return array<string, string>
     */
    private static function cart_proofs() {
        if (!function_exists('WC')) {
            return array();
        }
        $wc = WC();
        if (!is_object($wc) || !isset($wc->cart) || !is_object($wc->cart) || !method_exists($wc->cart, 'get_cart')) {
            return array();
        }
        $proofs = array();
        foreach ($wc->cart->get_cart() as $key => $item) {
            $proof = self::cart_item_proof($item);
            if ($proof !== '') {
                $proofs[(string) $key] = $proof;
            }
        }
        return $proofs;
    }

    /**
     * @param mixed $cart_item
     * @return string
     */
    private static function cart_item_proof($cart_item) {
        if (!is_array($cart_item)) {
            return '';
        }
        foreach (array('productstudio_proof_url', '_productstudio_proof_url') as $key) {
            if (empty($cart_item[$key])) {
                continue;
            }
            $proof = self::https_proof_url($cart_item[$key]);
            if ($proof !== '') {
                return $proof;
            }
        }
        return '';
    }

    /**
     * @param mixed $value
     * @return string
     */
    /**
     * Block Cart skips the image when id is 0 and shows the WooCommerce placeholder.
     *
     * @param string $proof
     * @param mixed $currentId
     * @return int
     */
    public static function proof_image_id($proof, $currentId = 0) {
        $id = (int) $currentId;
        if ($id > 0) {
            return $id;
        }
        $hash = crc32((string) $proof);
        if ($hash < 0) {
            $hash = -$hash;
        }
        return max(1, $hash & 0x7fffffff);
    }

    public static function https_proof_url($value) {
        $url = is_string($value) ? trim($value) : '';
        if ($url === '' || preg_match('/[\s<>"\']/', $url)) {
            return '';
        }
        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }
        if (strtolower((string) $parts['scheme']) !== 'https') {
            return '';
        }
        return $url;
    }

    /**
     * @param mixed $cart_item
     * @return string
     */
    private static function cart_item_name($cart_item) {
        if (is_array($cart_item) && isset($cart_item['data']) && is_object($cart_item['data']) && method_exists($cart_item['data'], 'get_name')) {
            return (string) $cart_item['data']->get_name();
        }
        if (is_array($cart_item) && isset($cart_item['name'])) {
            return (string) $cart_item['name'];
        }
        return '';
    }

    /**
     * @param mixed $request
     * @return string
     */
    private static function request_route($request) {
        if (!is_object($request) || !method_exists($request, 'get_route')) {
            return '';
        }
        return (string) $request->get_route();
    }

    /**
     * @param string $route
     * @return bool
     */
    public static function is_cart_image_route($route) {
        $path = (string) $route;
        $query = strpos($path, '?');
        if ($query !== false) {
            $path = substr($path, 0, $query);
        }
        $path = preg_replace('#^/wp-json#', '', $path);
        $path = '/' . trim((string) $path, '/');
        if ($path === '/wc/store/v1/batch' || $path === '/wc/store/v1/checkout') {
            return true;
        }
        return strpos($path, '/wc/store/v1/cart') === 0;
    }

    /**
     * @param object $request
     * @param string $name
     * @return mixed
     */
    private static function request_value($request, $name) {
        if (!is_object($request)) {
            return null;
        }
        $json = method_exists($request, 'get_json_params') ? $request->get_json_params() : array();
        $from_json = is_array($json) && array_key_exists($name, $json) ? $json[$name] : null;
        if (is_array($from_json)) {
            return $from_json;
        }
        $value = method_exists($request, 'get_param') ? $request->get_param($name) : null;
        if ($value !== null && $value !== '') {
            return $value;
        }
        return $from_json;
    }

    /**
     * @param mixed $value
     * @param int $limit
     * @return string
     */
    private static function detail_text($value, $limit) {
        $text = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $value)));
        if (strlen($text) <= $limit) {
            return $text;
        }
        return substr($text, 0, $limit);
    }

    /**
     * @param string $key
     * @return bool
     */
    private static function is_size_label($key) {
        return strtolower(trim($key)) === 'size';
    }

    /**
     * @param mixed $data
     * @return bool
     */
    private static function is_item_list($data) {
        if (!is_array($data) || $data === array() || isset($data['items']) || isset($data['key'])) {
            return false;
        }
        $index = 0;
        foreach ($data as $key => $value) {
            if ($key !== $index || !is_array($value)) {
                return false;
            }
            $index++;
        }
        return true;
    }

    public static function price($cart) {
        if (is_admin() && !defined('DOING_AJAX')) {
            return;
        }
        if (!is_object($cart) || !method_exists($cart, 'get_cart')) {
            return;
        }
        foreach ($cart->get_cart() as $item) {
            if (!is_array($item) || empty($item['data']) || !is_object($item['data']) || !method_exists($item['data'], 'set_price')) {
                continue;
            }
            $product_id = isset($item['product_id']) ? (string) $item['product_id'] : '';
            $amount = self::accepted_unit_price($item, $product_id);
            if ($amount === null) {
                continue;
            }
            $item['data']->set_price($amount);
        }
    }

    public static function order_meta($item, $cart_item_key, $values) {
        unset($cart_item_key);
        if (!is_array($values) || !is_object($item) || !method_exists($item, 'add_meta_data')) {
            return;
        }
        if (!empty($values['productstudio_design_id'])) {
            $item->add_meta_data('_productstudio_design_id', $values['productstudio_design_id'], true);
        }
        if (!empty($values['productstudio_proof_url'])) {
            $item->add_meta_data('_productstudio_proof_url', $values['productstudio_proof_url'], true);
        }
        $product_id = isset($values['product_id']) ? (string) $values['product_id'] : '';
        $amount = self::accepted_unit_price($values, $product_id);
        if ($amount === null) {
            return;
        }
        $item->add_meta_data('_productstudio_unit_price', wc_format_decimal(number_format($amount, 2, '.', '')), true);
    }
}
