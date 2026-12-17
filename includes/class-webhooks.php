<?php
/**
 * Registers product.updated, order.created, and the uninstall action webhook.
 *
 * Connect delivers the delivery URL and secret. This class creates the webhooks
 * from those options. Disconnect deletes the ones this plugin created.
 *
 * @package ProductStudio
 */

if (!defined('ABSPATH')) {
    exit;
}

class ProductStudio_Webhooks {
    public static function register() {
        add_action('admin_post_productstudio_register_webhooks', array(__CLASS__, 'create'));
    }

    /**
     * @return string[]
     */
    public static function topics() {
        return array('product.updated', 'order.created', 'action.productstudio_uninstalled');
    }

    /**
     * @return array<string, int>
     */
    public static function register_topics() {
        $delivery = esc_url_raw((string) get_option('productstudio_webhook_url', ''));
        $secret = (string) get_option('productstudio_webhook_secret', '');
        if ($delivery === '' || $secret === '' || !class_exists('WC_Webhook')) {
            update_option('productstudio_webhooks_ready', '');
            return array();
        }
        $existing = get_option('productstudio_webhook_ids', array());
        if (!is_array($existing)) {
            $existing = array();
        }
        $ids = array();
        foreach (self::topics() as $topic) {
            $webhook = null;
            $saved_id = isset($existing[$topic]) ? (int) $existing[$topic] : 0;
            if ($saved_id && function_exists('wc_get_webhook')) {
                $webhook = wc_get_webhook($saved_id);
            }
            if (!$webhook) {
                $webhook = new WC_Webhook();
            }
            $webhook->set_name('ProductStudio ' . $topic);
            $webhook->set_status('active');
            $webhook->set_topic($topic);
            $webhook->set_delivery_url($delivery);
            $webhook->set_secret($secret);
            $ids[$topic] = (int) $webhook->save();
        }
        update_option('productstudio_webhook_ids', $ids);
        update_option('productstudio_webhooks_ready', 'yes');
        return $ids;
    }

    public static function remove_topics() {
        $existing = get_option('productstudio_webhook_ids', array());
        if (is_array($existing) && function_exists('wc_get_webhook')) {
            foreach ($existing as $id) {
                $webhook = wc_get_webhook((int) $id);
                if ($webhook && method_exists($webhook, 'delete')) {
                    $webhook->delete(true);
                }
            }
        }
        update_option('productstudio_webhook_ids', array());
        update_option('productstudio_webhooks_ready', '');
    }

    public static function create() {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You cannot manage ProductStudio webhooks.', 'productstudio'));
        }
        check_admin_referer('productstudio_register_webhooks');
        self::register_topics();
        productstudio_redirect(admin_url('admin.php?page=productstudio'));
    }
}
