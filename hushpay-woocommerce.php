<?php
/**
 * Plugin Name: HushVault Private Checkout for WooCommerce
 * Plugin URI: https://hushpay.dev/install.html
 * Description: Zero Personal Data 1-Tap Private Checkout, Blind Shipping Labels, 24/7 AI Order Helper, and Native Self-Hosted Merchant Statistics & Orders Dashboard inside WP-Admin (powered by HushPay).
 * Version: 1.6.2
 * Author: HushPay
 * Author URI: https://hushpay.dev
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: hushvault-private-checkout
 * Requires at least: 6.2
 * Requires PHP: 8.0
 * WC requires at least: 8.0
 * Requires Plugins: woocommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

define('HUSHPAY_VERSION', '1.6.2');
define('HUSHPAY_SDK_URL', 'https://hushpay.dev/v1/hushpay.js');
define('HUSHPAY_API_BASE', 'https://hushpay.dev');

// Register plugin settings (all stored locally in merchant's own wp_options)
add_action('admin_init', function () {
    register_setting('hushpay_settings_group', 'hushpay_store_id', array(
        'type' => 'string',
        'sanitize_callback' => 'sanitize_text_field',
        'default' => '',
    ));
    register_setting('hushpay_settings_group', 'hushpay_api_key', array(
        'type' => 'string',
        'sanitize_callback' => 'sanitize_text_field',
        'default' => '',
    ));
    register_setting('hushpay_settings_group', 'hushpay_webhook_secret', array(
        'type' => 'string',
        'sanitize_callback' => 'sanitize_text_field',
        'default' => '',
    ));
    register_setting('hushpay_settings_group', 'hushpay_easypost_key', array(
        'type' => 'string',
        'sanitize_callback' => 'sanitize_text_field',
        'default' => '',
    ));
    register_setting('hushpay_settings_group', 'hushpay_enabled', array(
        'type' => 'boolean',
        'sanitize_callback' => 'rest_sanitize_boolean',
        'default' => true,
    ));
});

// 1. Inject https://hushpay.dev/v1/hushpay.js on WooCommerce storefront pages
add_action('wp_enqueue_scripts', function () {
    if (!function_exists('is_woocommerce')) {
        return;
    }
    $store_id = get_option('hushpay_store_id', '');
    $enabled = (bool) get_option('hushpay_enabled', true);
    if (!$enabled || empty($store_id)) {
        return;
    }
    wp_enqueue_script('hushpay-sdk', HUSHPAY_SDK_URL, array(), HUSHPAY_VERSION, true);
});

add_filter('script_loader_tag', function ($tag, $handle) {
    if ($handle !== 'hushpay-sdk') {
        return $tag;
    }
    $store_id = get_option('hushpay_store_id', '');
    return str_replace(
        '<script ',
        '<script data-store-id="' . esc_attr($store_id) . '" data-platform="WooCommerce" async ',
        $tag
    );
}, 10, 2);

// 2. Mount 1-Tap Private Checkout button inside WooCommerce Cart
add_action('woocommerce_proceed_to_checkout', function () {
    $store_id = get_option('hushpay_store_id', '');
    $enabled = (bool) get_option('hushpay_enabled', true);
    if (!$enabled || empty($store_id)) {
        return;
    }
    $total = function_exists('WC') && WC()->cart ? WC()->cart->get_total('edit') : '0.00';
    $currency = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD';
    echo '<div style="margin:12px 0;" data-hushpay-badge></div>';
    echo '<div style="margin:12px 0;" data-hushpay-checkout data-cart-total="' . esc_attr($total) . '" data-currency="' . esc_attr($currency) . '" data-item-name="WooCommerce Cart"></div>';
}, 15);

// 3. WP-Admin -> WooCommerce -> HushPay (100% Native Self-Hosted Dashboard on Merchant's Own Server)
add_action('admin_menu', function () {
    add_submenu_page(
        'woocommerce',
        'HushPay',
        'HushPay',
        'manage_woocommerce',
        'hushpay',
        'hushpay_render_admin_page'
    );
});

function hushpay_get_local_stats() {
    $hp_orders = function_exists('wc_get_orders') ? wc_get_orders(array(
        'meta_key' => '_hushpay_order_id',
        'limit' => 200,
        'orderby' => 'date',
        'order' => 'DESC',
    )) : array();

    $all_recent = function_exists('wc_get_orders') ? wc_get_orders(array(
        'limit' => 200,
        'return' => 'ids',
    )) : array();

    $total_hp = count($hp_orders);
    $total_store = max($total_hp, count($all_recent));
    $adoption_pct = $total_store > 0 ? round(($total_hp / $total_store) * 100, 1) : 0;

    $gmv = 0.0;
    $passkey_count = 0;
    $labels_printed = 0;
    foreach ($hp_orders as $ord) {
        $gmv += floatval($ord->get_total());
        if ($ord->get_meta('_hushpay_auth_method') === 'passkey') {
            $passkey_count++;
        }
        if (!empty($ord->get_meta('_hushpay_tracking_code'))) {
            $labels_printed++;
        }
    }
    $passkey_pct = $total_hp > 0 ? round(($passkey_count / $total_hp) * 100) : 0;
    $aov = $total_hp > 0 ? ($gmv / $total_hp) : 0.0;

    return array(
        'orders' => $hp_orders,
        'total_hp' => $total_hp,
        'adoption_pct' => $adoption_pct,
        'gmv' => $gmv,
        'aov' => $aov,
        'passkey_pct' => $passkey_pct,
        'passkey_count' => $passkey_count,
        'labels_printed' => $labels_printed,
    );
}

function hushpay_render_admin_page() {
    if (!current_user_can('manage_woocommerce')) {
        return;
    }

    // 1-Click Automatic Provisioning on First Install (saves credentials locally + emails store owner)
    $provision_notice = '';
    if (isset($_POST['hushpay_auto_provision']) && check_admin_referer('hushpay_provision_nonce')) {
        $admin_email = get_option('admin_email', '');
        $site_name = get_bloginfo('name') ?: 'WooCommerce Store';
        $site_host = wp_parse_url(home_url(), PHP_URL_HOST) ?: 'store.example.com';
        $wh_url = rest_url('hushpay/v1/order');
        $resp = wp_remote_post(HUSHPAY_API_BASE . '/api/v1/merchants/provision', array(
            'timeout' => 15,
            'headers' => array('Content-Type' => 'application/json'),
            'body' => wp_json_encode(array(
                'name' => $site_name,
                'domain' => $site_host,
                'email' => $admin_email,
                'platform' => 'WooCommerce',
                'webhook_url' => $wh_url,
            )),
        ));
        if (!is_wp_error($resp) && wp_remote_retrieve_response_code($resp) === 200) {
            $body = json_decode(wp_remote_retrieve_body($resp), true);
            if (!empty($body['ok']) && !empty($body['store_id'])) {
                update_option('hushpay_store_id', sanitize_text_field($body['store_id']));
                update_option('hushpay_api_key', sanitize_text_field($body['api_key'] ?? ''));
                update_option('hushpay_webhook_secret', sanitize_text_field($body['webhook_secret'] ?? ''));
                // Email backup copy + setup instructions directly to store admin via WordPress wp_mail()
                if (!empty($admin_email)) {
                    $mail_body = "Welcome to HushPay for WooCommerce!\n\n"
                        . "Your store credentials have been automatically saved in WP-Admin -> WooCommerce -> HushPay:\n\n"
                        . "Store ID: " . $body['store_id'] . "\n"
                        . "Store API Key: " . ($body['api_key'] ?? '') . "\n"
                        . "Webhook Secret (HMAC-SHA256): " . ($body['webhook_secret'] ?? '') . "\n"
                        . "Order Webhook URL: " . $wh_url . "\n\n"
                        . "Full step-by-step documentation: https://hushpay.dev/docs.html#m-setup\n";
                    wp_mail($admin_email, 'Your HushPay for WooCommerce Credentials & Setup Guide', $mail_body);
                }
                $provision_notice = '✓ HushPay activated! Your Store ID, API Key, and Webhook Secret were generated, saved locally in WordPress, and emailed to ' . esc_html($admin_email) . '.';
            }
        } else {
            $provision_notice = 'Could not reach HushPay provisioning API — please retry or enter credentials manually below.';
        }
    }

    $store_id = get_option('hushpay_store_id', '');
    $api_key = get_option('hushpay_api_key', '');
    $secret = get_option('hushpay_webhook_secret', '');
    $ep_key = get_option('hushpay_easypost_key', '');
    $enabled = (bool) get_option('hushpay_enabled', true);
    $webhook_url = rest_url('hushpay/v1/order');
    $tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'stats';
    $stats = hushpay_get_local_stats();
    $currency = function_exists('get_woocommerce_currency_symbol') ? get_woocommerce_currency_symbol() : '$';
    ?>
    <div class="wrap">
      <h1>HushPay — Native Merchant Dashboard (Hosted on Your Store)</h1>
      <p>All your order records, customer adoption statistics, and settings stay <strong>100% on your own WordPress hosting</strong> — zero customer names, street addresses, or personal emails are ever stored.</p>

      <?php if (!empty($provision_notice)) : ?>
        <div class="notice notice-success is-dismissible"><p><?php echo esc_html($provision_notice); ?></p></div>
      <?php endif; ?>

      <?php if (empty($store_id)) : ?>
        <div style="background:#ecfdf5;border:1px solid #a7f3d0;border-radius:10px;padding:18px;max-width:760px;margin:14px 0 20px;">
          <h2 style="margin-top:0;color:#065f46;">First-Time Setup: Generate Your Store Credentials in 1 Click</h2>
          <p style="margin-bottom:12px;">Click below to automatically generate your unique <strong>Store ID</strong>, <strong>Store API Key</strong>, and <strong>HMAC Webhook Secret</strong>, connect <code><?php echo esc_html($webhook_url); ?></code>, and email a backup copy with setup instructions to <strong><?php echo esc_html(get_option('admin_email')); ?></strong>.</p>
          <form method="post">
            <?php wp_nonce_field('hushpay_provision_nonce'); ?>
            <input type="hidden" name="hushpay_auto_provision" value="1" />
            <button type="submit" class="button button-primary button-hero">Activate HushPay &amp; Email Credentials</button>
          </form>
        </div>
      <?php endif; ?>

      <h2 class="nav-tab-wrapper" style="margin-bottom:20px;">
        <a href="<?php echo esc_url(admin_url('admin.php?page=hushpay&tab=stats')); ?>" class="nav-tab <?php echo $tab === 'stats' ? 'nav-tab-active' : ''; ?>">Usage &amp; Statistics</a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=hushpay&tab=orders')); ?>" class="nav-tab <?php echo $tab === 'orders' ? 'nav-tab-active' : ''; ?>">Protected Orders (<?php echo intval($stats['total_hp']); ?>)</a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=hushpay&tab=settings')); ?>" class="nav-tab <?php echo $tab === 'settings' ? 'nav-tab-active' : ''; ?>">Settings &amp; Carrier Key</a>
      </h2>

      <?php if ($tab === 'stats') : ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;max-width:1040px;margin-bottom:22px;">
          <div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px;">
            <div style="font-size:12px;color:#646970;">HushPay Protected Orders</div>
            <div style="font-size:28px;font-weight:700;margin:4px 0;"><?php echo intval($stats['total_hp']); ?></div>
            <div style="font-size:12px;color:#059669;"><?php echo esc_html($stats['adoption_pct']); ?>% of store orders</div>
          </div>
          <div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px;">
            <div style="font-size:12px;color:#646970;">Protected Sales Volume (GMV)</div>
            <div style="font-size:28px;font-weight:700;color:#059669;margin:4px 0;"><?php echo esc_html($currency . number_format($stats['gmv'], 2)); ?></div>
            <div style="font-size:12px;color:#646970;">Avg order: <?php echo esc_html($currency . number_format($stats['aov'], 2)); ?></div>
          </div>
          <div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px;">
            <div style="font-size:12px;color:#646970;">1-Tap Passkey Adoption</div>
            <div style="font-size:28px;font-weight:700;margin:4px 0;"><?php echo intval($stats['passkey_pct']); ?>%</div>
            <div style="font-size:12px;color:#646970;"><?php echo intval($stats['passkey_count']); ?> passkey checkouts</div>
          </div>
          <div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px;">
            <div style="font-size:12px;color:#646970;">Blind Labels Printed</div>
            <div style="font-size:28px;font-weight:700;margin:4px 0;"><?php echo intval($stats['labels_printed']); ?></div>
            <div style="font-size:12px;color:#059669;">0 bytes personal customer information stored</div>
          </div>
        </div>
        <div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:18px;max-width:1040px;">
          <h3 style="margin-top:0;">Local Privacy &amp; Usage Summary</h3>
          <p>These statistics are calculated directly inside your own WooCommerce database. You own 100% of your order history, and your database holds zero customer names, street addresses, or personal emails.</p>
        </div>

      <?php elseif ($tab === 'orders') : ?>
        <div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:18px;max-width:1100px;">
          <h2 style="margin-top:0;">HushPay Protected Orders (Stored in Your WooCommerce DB)</h2>
          <table class="widefat striped">
            <thead>
              <tr>
                <th>WC Order</th>
                <th>HushPay ID</th>
                <th>Shopper &amp; Relay Email</th>
                <th>ZIP / Auth</th>
                <th>Total</th>
                <th>Hedera Seq</th>
                <th>Tracking / Status</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($stats['orders'])) : ?>
                <tr><td colspan="7" style="text-align:center;padding:18px;color:#646970;">No HushPay orders yet. Once customers use 1-Tap Private Checkout, orders appear right here in WooCommerce.</td></tr>
              <?php else : ?>
                <?php foreach ($stats['orders'] as $ord) : ?>
                  <tr>
                    <td><a href="<?php echo esc_url($ord->get_edit_order_url()); ?>"><strong>#<?php echo intval($ord->get_id()); ?></strong></a></td>
                    <td><code><?php echo esc_html($ord->get_meta('_hushpay_order_id')); ?></code></td>
                    <td>
                      <strong><?php echo esc_html($ord->get_billing_first_name()); ?></strong><br/>
                      <code><?php echo esc_html($ord->get_billing_email()); ?></code>
                    </td>
                    <td><?php echo esc_html($ord->get_shipping_postcode()); ?> · <?php echo esc_html($ord->get_meta('_hushpay_auth_method') ?: 'passkey'); ?></td>
                    <td><?php echo esc_html($currency . number_format(floatval($ord->get_total()), 2)); ?></td>
                    <td>#<?php echo intval($ord->get_meta('_hushpay_hcs_seq')); ?></td>
                    <td>
                      <?php $trk = $ord->get_meta('_hushpay_tracking_code'); ?>
                      <?php if (!empty($trk)) : ?>
                        <code><?php echo esc_html($trk); ?></code>
                      <?php else : ?>
                        <span><?php echo esc_html(wc_get_order_status_name($ord->get_status())); ?></span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

      <?php else : ?>
        <form method="post" action="options.php" style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:20px;max-width:760px;">
          <?php settings_fields('hushpay_settings_group'); ?>
          <table class="form-table">
            <tr>
              <th scope="row"><label for="hushpay_enabled">Enable Private Checkout</label></th>
              <td><input type="checkbox" id="hushpay_enabled" name="hushpay_enabled" value="1" <?php checked($enabled, true); ?> /> Show 1-Tap Private Checkout beside standard WooCommerce checkout</td>
            </tr>
            <tr>
              <th scope="row"><label for="hushpay_store_id">HushPay Store ID</label></th>
              <td><input type="text" id="hushpay_store_id" name="hushpay_store_id" value="<?php echo esc_attr($store_id); ?>" class="regular-text" placeholder="st_pg_..." /></td>
            </tr>
            <tr>
              <th scope="row"><label for="hushpay_api_key">HushPay Store API Key</label></th>
              <td><input type="password" id="hushpay_api_key" name="hushpay_api_key" value="<?php echo esc_attr($api_key); ?>" class="regular-text" placeholder="hp_sk_..." /></td>
            </tr>
            <tr>
              <th scope="row"><label for="hushpay_webhook_secret">Webhook Secret (HMAC-SHA256)</label></th>
              <td><input type="password" id="hushpay_webhook_secret" name="hushpay_webhook_secret" value="<?php echo esc_attr($secret); ?>" class="regular-text" placeholder="whsec_..." /></td>
            </tr>
            <tr>
              <th scope="row"><label for="hushpay_easypost_key">Your EasyPost API Key (BYO Postage)</label></th>
              <td><input type="password" id="hushpay_easypost_key" name="hushpay_easypost_key" value="<?php echo esc_attr($ep_key); ?>" class="regular-text" placeholder="EZAK... or EZTK..." /><p class="description">Stored locally on your WordPress server. Used only when printing blind carrier labels.</p></td>
            </tr>
            <tr>
              <th scope="row">Your Order Webhook URL</th>
              <td><code><?php echo esc_html($webhook_url); ?></code><p class="description">HushPay posts signed zero personal data orders straight into your own WooCommerce database here.</p></td>
            </tr>
          </table>
          <?php submit_button('Save HushPay Settings'); ?>
        </form>

        <?php
        $label_notice = '';
        $label_error = '';
        if (isset($_POST['hushpay_create_label_submit'])) {
            check_admin_referer('hushpay_generate_blind_label');
            if (current_user_can('manage_woocommerce')) {
                $from_street = sanitize_text_field(wp_unslash($_POST['hushpay_from_street'] ?? ''));
                $from_zip    = sanitize_text_field(wp_unslash($_POST['hushpay_from_zip'] ?? ''));
                $to_street   = sanitize_text_field(wp_unslash($_POST['hushpay_to_street'] ?? ''));
                $to_zip      = sanitize_text_field(wp_unslash($_POST['hushpay_to_zip'] ?? ''));
                $weight_oz   = floatval($_POST['hushpay_weight_oz'] ?? 16);
                $req_body = array(
                    'store_id'    => $store_id,
                    'from_street' => $from_street,
                    'from_zip'    => $from_zip,
                    'to_street'   => $to_street,
                    'to_zip'      => $to_zip,
                    'weight_oz'   => $weight_oz > 0 ? $weight_oz : 16,
                );
                if (!empty($ep_key)) {
                    $req_body['merchant_easypost_key'] = $ep_key;
                }
                $resp = wp_remote_post(HUSHPAY_API_BASE . '/api/v1/shipping/blind-label', array(
                    'timeout' => 20,
                    'headers' => array('Content-Type' => 'application/json'),
                    'body'    => wp_json_encode($req_body),
                ));
                if (is_wp_error($resp)) {
                    $label_error = $resp->get_error_message();
                } else {
                    $data = json_decode(wp_remote_retrieve_body($resp), true);
                    if (is_array($data) && !empty($data['ok']) && !empty($data['label_url'])) {
                        $label_notice = sprintf(
                            'Blind label created (%s · Tracking: %s) — <a href="%s" target="_blank" rel="noopener noreferrer">Download Label PDF</a>',
                            esc_html($data['carrier'] ?? 'Carrier'),
                            esc_html($data['tracking_code'] ?? ''),
                            esc_url($data['label_url'])
                        );
                    } else {
                        $label_error = is_array($data) && !empty($data['error']) ? $data['error'] : 'Unable to generate blind shipping label.';
                    }
                }
            }
        }
        ?>
        <div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:20px;max-width:760px;margin-top:20px;">
          <h2 style="margin-top:0;">Generate Blind Shipping Label (RAM-Only via HushPay &amp; EasyPost)</h2>
          <p class="description">Calls <code>https://hushpay.dev/api/v1/shipping/blind-label</code> using your saved EasyPost key (or Test Mode when blank). Addresses are processed in RAM only and never saved to WordPress or HushPay.</p>
          <?php if (!empty($label_notice)) : ?>
            <div class="notice notice-success inline"><p><?php echo wp_kses_post($label_notice); ?></p></div>
          <?php endif; ?>
          <?php if (!empty($label_error)) : ?>
            <div class="notice notice-error inline"><p><?php echo esc_html($label_error); ?></p></div>
          <?php endif; ?>
          <form method="post" action="">
            <?php wp_nonce_field('hushpay_generate_blind_label'); ?>
            <table class="form-table">
              <tr>
                <th scope="row"><label for="hushpay_from_street">Warehouse Street</label></th>
                <td><input type="text" id="hushpay_from_street" name="hushpay_from_street" class="regular-text" placeholder="417 Montgomery Street" required /></td>
              </tr>
              <tr>
                <th scope="row"><label for="hushpay_from_zip">Warehouse Postal / ZIP</label></th>
                <td><input type="text" id="hushpay_from_zip" name="hushpay_from_zip" class="regular-text" placeholder="94104" required /></td>
              </tr>
              <tr>
                <th scope="row"><label for="hushpay_to_street">Destination Street (Ephemeral)</label></th>
                <td><input type="text" id="hushpay_to_street" name="hushpay_to_street" class="regular-text" placeholder="179 N Harbor Dr" required /></td>
              </tr>
              <tr>
                <th scope="row"><label for="hushpay_to_zip">Destination Postal / ZIP</label></th>
                <td><input type="text" id="hushpay_to_zip" name="hushpay_to_zip" class="regular-text" placeholder="90277" required /></td>
              </tr>
              <tr>
                <th scope="row"><label for="hushpay_weight_oz">Parcel Weight (oz)</label></th>
                <td><input type="number" step="0.1" min="1" id="hushpay_weight_oz" name="hushpay_weight_oz" value="16" class="small-text" required /></td>
              </tr>
            </table>
            <p><button type="submit" name="hushpay_create_label_submit" value="1" class="button button-primary">Generate Blind Shipping Label</button></p>
          </form>
        </div>
      <?php endif; ?>
    </div>
    <?php
}

// 4. Fail-Closed Signed HMAC-SHA256 Zero Personal Data Order Webhook Receiver (/wp-json/hushpay/v1/order)
add_action('rest_api_init', function () {
    register_rest_route('hushpay/v1', '/order', array(
        'methods' => 'POST',
        'permission_callback' => '__return_true',
        'callback' => function ($request) {
            $secret = get_option('hushpay_webhook_secret', '');
            if (empty($secret)) {
                return new WP_REST_Response(array('error' => 'HushPay webhook secret is not configured'), 503);
            }
            $raw = $request->get_body();
            $sig = $request->get_header('x-hushpay-signature');
            $expected = hash_hmac('sha256', $raw, $secret);
            if (!$sig || !hash_equals($expected, $sig)) {
                return new WP_REST_Response(array('error' => 'Invalid HMAC-SHA256 signature'), 401);
            }
            $payload = json_decode($raw, true);
            $event = is_array($payload) ? ($payload['event'] ?? '') : '';
            if (!in_array($event, array('order.authorized', 'order.refund_requested'), true)) {
                return new WP_REST_Response(array('error' => 'Unsupported event'), 400);
            }
            $hp_order_id = sanitize_text_field($payload['order_id'] ?? '');
            if (empty($hp_order_id)) {
                return new WP_REST_Response(array('error' => 'Missing order_id'), 400);
            }
            // Handle AI-escalated refund request directly on the merchant's own WooCommerce order
            if ($event === 'order.refund_requested') {
                if (function_exists('wc_get_orders')) {
                    $matches = wc_get_orders(array(
                        'meta_key' => '_hushpay_order_id',
                        'meta_value' => $hp_order_id,
                        'limit' => 1,
                    ));
                    if (!empty($matches)) {
                        $ord = $matches[0];
                        $rid = sanitize_text_field($payload['refund_id'] ?? '');
                        $reason = sanitize_text_field($payload['reason'] ?? 'Customer requested refund via HushPay AI Helper');
                        $ord->update_meta_data('_hushpay_refund_status', 'PENDING');
                        $ord->add_order_note('HushPay Refund Request (' . $rid . '): ' . $reason . ' — Review & refund natively in WooCommerce.');
                        $ord->save();
                    }
                }
                return new WP_REST_Response(array('ok' => true, 'hosted_on' => 'merchant_woocommerce', 'pii_stored' => 0), 200);
            }
            // Idempotency check
            if (function_exists('wc_get_orders')) {
                $existing = wc_get_orders(array(
                    'meta_key' => '_hushpay_order_id',
                    'meta_value' => $hp_order_id,
                    'limit' => 1,
                ));
                if (!empty($existing)) {
                    return new WP_REST_Response(array('ok' => true, 'duplicate' => true, 'pii_stored' => 0), 200);
                }
            }
            if (function_exists('wc_create_order')) {
                $order = wc_create_order();
                $order->set_billing_first_name(sanitize_text_field($payload['shopper_code'] ?? 'Shopper'));
                $order->set_billing_email(sanitize_email($payload['relay_email'] ?? ''));
                $order->set_shipping_postcode(sanitize_text_field($payload['coarse_zip'] ?? ''));
                $order->set_total(floatval($payload['total_amount'] ?? 0));
                $order->update_meta_data('_hushpay_order_id', $hp_order_id);
                $order->update_meta_data('_hushpay_auth_method', sanitize_text_field($payload['auth_method'] ?? 'passkey'));
                $order->update_meta_data('_hushpay_hcs_seq', intval($payload['hcs_seq'] ?? 0));
                $order->update_meta_data('_hushpay_envelope', sanitize_text_field($payload['encrypted_shipping_envelope'] ?? ''));
                $order->save();
            }
            return new WP_REST_Response(array('ok' => true, 'pii_stored' => 0), 200);
        },
    ));
});
