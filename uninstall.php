<?php
/**
 * Deletes ProductStudio options when the plugin is deleted.
 *
 * @package ProductStudio
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$productstudio_url = get_option('productstudio_webhook_url', '');
$productstudio_secret = get_option('productstudio_webhook_secret', '');
if ($productstudio_url && $productstudio_secret && function_exists('wp_remote_post')) {
    $productstudio_body = '{}';
    wp_remote_post(
        $productstudio_url,
        array(
            'timeout' => 5,
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-WC-Webhook-Signature' => base64_encode(hash_hmac('sha256', $productstudio_body, $productstudio_secret, true)),
                'X-WC-Webhook-Topic' => 'action.productstudio_uninstalled',
                'X-WC-Webhook-Source' => function_exists('home_url') ? home_url('/') : '',
                'X-WC-Webhook-Delivery-ID' => 'uninstall-' . gmdate('YmdHis'),
            ),
            'body' => $productstudio_body,
        )
    );
}

foreach (
    array(
        'productstudio_app_url',
        'productstudio_store_key',
        'productstudio_webhook_secret',
        'productstudio_webhook_url',
        'productstudio_webhook_ids',
        'productstudio_show_credit',
        'productstudio_replace_native_ui',
        'productstudio_display_mode',
        'productstudio_connected',
        'productstudio_webhooks_ready',
        'productstudio_handoff',
    ) as $productstudio_option
) {
    delete_option($productstudio_option);
}
