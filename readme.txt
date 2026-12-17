=== ProductStudio ===
Contributors: productstudio
Tags: woocommerce, designer, products
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Shoppers design a custom t-shirt or product on your WooCommerce product page. You get print-ready files on every order.

== Description ==

Put a live designer on your WooCommerce product pages. Shoppers add text, pick fonts and colors, upload photos, and fill shapes with a photo, inside print areas you set in real inches. Choose which text shoppers can edit. Sell custom or ready-made apparel, stickers, coasters, tumblers, glassware, signs, and DTF or UV DTF gang sheets. Set per-size or pack quantities, bulk pricing, and design fees. You get a proof and print-ready files on every order.

= Features =

* Live designer: text, fonts, colors, photo uploads, and photo masks
* Print areas in real inches for front, back, sleeves, wraps, and flat items
* DTF and UV DTF gang sheet builder with auto-pack and length-based pricing
* Previews for laser engraving, sublimation, UV, screen print, and embroidery
* Print-ready files, proofs, and per-size quantities with every order

= Plans =

The plugin is free. The ProductStudio service it connects to is a monthly subscription, billed in USD every 30 days. A new store gets one 20-day free trial; a card is required at sign-up, and a store that already used its trial starts on a paid plan.

* Starter, $39/month: up to 20 customizable products; unlimited orders with $0 per-order fees; color, UV, sublimation, DTF and more; locked ready-made mode and print files.
* Starter without ProductStudio branding, $44/month: everything in Starter, with no ProductStudio branding.
* Studio, $60/month: unlimited customizable products; laser, wood-burning and screen printing; DTF and UV DTF gang sheet builder; design fees, bulk pricing and print files.
* Studio without ProductStudio branding, $65/month: everything in Studio, with no ProductStudio branding.

= How the plugin works =

ProductStudio is Software as a Service hosted at https://productstudio-app.vercel.app. This plugin is the store side of that service. It does not contain the designer. After a store manager connects the store, a mapped product page loads the designer from ProductStudio and sends the finished design to the WooCommerce cart.

The service is a real design and production tool. It is not a license check. Terms of Use: https://productstudio-app.vercel.app/terms
Privacy policy: https://productstudio-app.vercel.app/privacy

What this plugin sends to ProductStudio (https://productstudio-app.vercel.app):

* Your site address, when you click Connect, so ProductStudio can open WooCommerce's own REST key screen (`/wc-auth/v1/authorize`).
* The REST consumer key and consumer secret WooCommerce creates for ProductStudio. ProductStudio stores them to sync products and read orders. They travel over HTTPS to the connect callback.
* A webhook secret and the webhook address `https://productstudio-app.vercel.app/api/woocommerce/webhooks`. The plugin registers product updates, new orders, and uninstall with that secret. Webhook bodies are the product or order WooCommerce already stores, plus an empty body for uninstall.
* The design a shopper creates (artwork, text, and a proof image) and a signed unit price for that design. The price is an HMAC the plugin checks before it changes the cart line. An unsigned or expired price is ignored.

What the plugin does on your site:

* Sends you to WooCommerce's own REST key screen. Keys come back to ProductStudio over HTTPS. Webhooks are registered during that connect. You do not type the service address; it defaults to https://productstudio-app.vercel.app and can be changed for a local or staging copy.
* Shows the designer on a mapped product page from `https://productstudio-app.vercel.app/s/<store>/<handle>`. The WordPress admin is a native settings screen with connection status and Connect / Disconnect. It does not embed ProductStudio.
* Puts the signed price and the design id on the cart line for classic and block cart and checkout, then copies them onto the order. Order item meta uses WooCommerce CRUD, including High-Performance Order Storage.
* Leaves “Powered by ProductStudio” off unless you opt in under WooCommerce, ProductStudio.

= Support =

Email productstudio952@gmail.com.

== External services ==

This plugin is the store side of ProductStudio, a service hosted at https://productstudio-app.vercel.app. It sends data to that service only when a store manager or shopper uses a ProductStudio feature. It does not phone home on ordinary page views of unmapped products.

* Connect. When a store manager clicks Connect, the plugin sends the site address to `https://productstudio-app.vercel.app/api/woocommerce/auth` so ProductStudio can open WooCommerce’s own REST key screen. WooCommerce then sends the consumer key and consumer secret to ProductStudio over HTTPS. ProductStudio stores them to sync products and read orders.
* Product sync. After connect, ProductStudio reads and writes mapped product data (name, price, images, and the ProductStudio handle) through the WooCommerce REST API using those keys.
* Storefront customizer. A mapped product page loads the designer from `https://productstudio-app.vercel.app/s/<store>/<handle>`. The shopper’s artwork, text, and a proof image are sent to ProductStudio so it can price and preview the design. The plugin checks a signed unit price before it changes the cart line.
* Order webhooks. The plugin registers `product.updated` and `order.created` webhooks that POST to `https://productstudio-app.vercel.app/api/woocommerce/webhooks`. The body is the product or order WooCommerce already stores, signed with the webhook secret.
* Uninstall notification. Deleting the plugin sends one signed POST to that same webhook address with an empty body and the topic `action.productstudio_uninstalled`, so ProductStudio can disconnect the store. The request is skipped when no webhook secret is saved.

Terms of Use: https://productstudio-app.vercel.app/terms
Privacy policy: https://productstudio-app.vercel.app/privacy

The service is a real design and production tool. It is not a license check. “Powered by ProductStudio” stays off unless a store manager opts in under WooCommerce, ProductStudio.

== Installation ==

1. Install and activate WooCommerce.
2. Upload this plugin and activate it.
3. Open WooCommerce, ProductStudio, and choose Connect.
4. In ProductStudio, pick a product, set its print areas, and save. The designer then shows on that product page.

== Frequently Asked Questions ==

= Do I need a ProductStudio account? =

Yes. The designer runs on the ProductStudio service. Connecting the store links it to your ProductStudio account. A new store gets one 20-day free trial.

= Does it add per-order fees? =

No. Every plan has $0 per-order fees.

= Where do I get help? =

Email productstudio952@gmail.com.

== Screenshots ==

1. Live product-page designer on a custom t-shirt.
2. Full-wrap tumbler art with the print layout in inches.
3. Slate coaster text with a laser engraving preview.
4. DTF gang sheet builder with auto-pack on the product page.
5. Merchant sets the print area in real inches.

== Changelog ==

= 0.2.0 =
* Uses wp_parse_url() and lets WordPress.org load translations for the productstudio text domain.
* Connect uses a one-time handoff, registers webhooks automatically, and no longer sends the WordPress user id.
* The product page loads the ProductStudio designer route for mapped products.
* Custom cart prices require a valid HMAC signature and expiry.
* The service address defaults to https://productstudio-app.vercel.app.

= 0.1.0 =
* Connect, storefront designer, custom line price, and webhooks.
