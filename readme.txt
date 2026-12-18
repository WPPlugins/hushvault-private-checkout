=== HushVault Private Checkout for WooCommerce ===
Contributors: hushpay
Tags: woocommerce, checkout, privacy, passkeys, shipping
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.6.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Zero Personal Data 1-Tap Private Checkout, Blind Shipping Labels, 24/7 AI Order Helper, and Embedded Admin Dashboard for WooCommerce.

== Description ==

HushPay lets shoppers check out on your WooCommerce store in 3 seconds using Face ID, Mac Touch ID, Windows Hello PIN, or a 6-digit email code — without ever saving their home street address or personal email in your WordPress database.

* **Zero Stored Personal Customer Information:** Receive orders with SKUs, totals, coarse 5-digit postal code (for tax & shipping rates), an anonymous shopper ID, and a private relay email (`@relay.hushpay.dev`).
* **Blind Shipping Labels & Pickup Lockers:** Connect Shippo, EasyPost, or direct carriers (USPS, UPS, FedEx, DHL, Royal Mail) at commercial rates with zero markup.
* **24/7 Private Order Helper:** Answers tracking questions automatically and routes every Refund or Return request to you for 1-click human approval.
* **Embedded Right Inside WP-Admin:** Manage orders, blind labels, refunds, and settings from `WP-Admin -> WooCommerce -> HushPay`.

== Installation ==

1. Upload `hushpay-woocommerce.zip` via `Plugins -> Add New -> Upload Plugin` and click **Activate**.
2. Go to `WooCommerce -> HushPay` in WP-Admin.
3. Click **Connect & Auto-Provision Store** (or paste an existing **HushPay Store ID**, **API Key**, and **Webhook Secret**) and click **Save HushPay Settings**.
4. Your 1-Tap Private Checkout button appears automatically beside your standard WooCommerce checkout.

== External Services ==

This plugin connects to the **HushPay** cloud service (`https://hushpay.dev`) to provide 1-Tap biometric passkey checkout, zero personal data order authorization, and optional store auto-provisioning:

* **Checkout SDK (`https://hushpay.dev/v1/hushpay.js`):** Loaded on storefront product, cart, and checkout pages to render the HushPay 1-Tap Private Checkout button and trust badge. Sends only your public `store_id` and non-personal cart metadata (SKUs, quantities, totals, currency).
* **Store Provisioning API (`https://hushpay.dev/api/v1/merchants/provision`):** Called only when a store administrator clicks **Connect & Auto-Provision Store** in `WP-Admin -> WooCommerce -> HushPay`. Sends your store name, site URL, and admin email to generate your unique `store_id`, `api_key`, and HMAC `webhook_secret`.
* **Blind Shipping Label API (`https://hushpay.dev/api/v1/shipping/blind-label`):** Called only when a store administrator submits the **Generate Blind Shipping Label** form in `WP-Admin -> WooCommerce -> HushPay`. Processes the carrier label request in RAM via the merchant's own EasyPost API key and returns a tracking number and PDF label URL with zero persisted personal data.
* **Privacy Policy:** https://hushpay.dev/privacy.html
* **Terms of Service:** https://hushpay.dev/terms.html

== Frequently Asked Questions ==

= Does HushPay hold my store's sales money? =
No. 100% of sales go straight to your existing Stripe, PayPal, or WooPayments account on your normal payout schedule.

= Do I need a crypto wallet? =
Never. HushPay bills in 130+ local currencies via Stripe Billing.

== Changelog ==

= 1.6.2 =
* Renamed plugin to HushVault Private Checkout for WooCommerce (`hushvault-private-checkout`) for a distinctive WordPress.org directory slug.

= 1.6.1 =
* Added `Requires Plugins: woocommerce` plugin dependency header.
* Added native WP-Admin **Generate Blind Shipping Label** form calling `https://hushpay.dev/api/v1/shipping/blind-label` with nonce & capability checks.
* Documented Blind Shipping Label API under External Services.

= 1.6.0 =
* Added native WP-Admin Usage & Statistics dashboard and Protected Orders tab stored 100% on the merchant's own WordPress database (zero merchant orders stored on HushPay servers).
* Added 1-click store auto-provisioning with automatic `wp_mail()` credential backup.
* Added External Services documentation for WordPress.org compliance.

= 1.5.0 =
* Initial release with 1-Tap Private Checkout SDK (`https://hushpay.dev/v1/hushpay.js`), WP-Admin Settings page, embedded dashboard, and fail-closed HMAC-SHA256 order webhook receiver with idempotency.
