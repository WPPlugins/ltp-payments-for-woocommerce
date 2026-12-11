=== LTP Payments for WooCommerce ===
Contributors: latinpay
Tags: payments, woocommerce, latinpay, peru, banks
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 8.2
WC requires at least: 8.2
WC tested up to: 11.3
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Charge in soles and dollars with a payment code that customers pay from the app, online banking or ATM of any bank in Peru.

== Description ==

LTP Payments for WooCommerce lets your online store charge with unique payment codes that customers pay from the mobile app, online banking or ATM of any bank in Peru. It connects your store to the payment service of LatinPay S.A.C. (https://latinpay.pe), an external service described in the "External Services" section below.

To use the plugin you need a LatinPay merchant account: without it the store cannot connect or charge. The plugin interface and the checkout are in Spanish (Peru). LTP Payments is the official plugin of LatinPay S.A.C. (https://latinpay.pe), published and maintained by the LatinPay team. LatinPay is an independent service: this plugin is not affiliated with, endorsed by or sponsored by WooCommerce or Automattic.

### Main features

* **Unique payment codes**: every order generates a payment code with a configurable validity (1 to 72 hours).
* **Automatic confirmation by webhook**: the order status is updated in real time through webhooks signed with Ed25519 cryptography (signature v4). No polling and no heavy periodic calls.
* **Protection against tampering (Lockdown)**: strict protection of orders with live charges against accidental cancellations or amount changes.
* **Full HPOS compatibility**: supports High-Performance Order Storage (custom order tables) without legacy postmeta queries.
* **Checkout Blocks support**: compatible with both the classic WooCommerce checkout and the modern Checkout Blocks.
* **Issue management**: the "Requiere atención" (Requires attention) screen lets you review payments on closed orders or payments that do not match the exact amount.

### Your site requirements

* WordPress 6.6 or higher, WooCommerce 8.2 or higher and PHP 8.2 or higher.
* The store must be publicly reachable and use HTTPS: LatinPay reports payments by calling your store.
* Your store's `/wp-json/ltp-payments/v1/webhook` address must not be blocked by a firewall, a cache or a security plugin. If it is, payments are made but the order is not updated automatically.

== External Services ==

This plugin connects to the services of LatinPay S.A.C. (https://latinpay.pe) at four points. It sends no data to any other third party, loads no remote scripts or styles, and does not periodically poll anything or check the status of payments: LatinPay notifies your store by webhook. Every request your store's server makes to LatinPay carries a `User-Agent` header with the versions of the LatinPay PHP library, PHP and this plugin (for example `latinpay-php/<version> (php <version>) ltp-payments-for-woocommerce/<version>`).

= 1. Connecting the store to LatinPay (only the first time, or when reconnecting) =

* **Services**: LatinPay Merchant Portal (`https://panel.latinpay.pe`) and its API (`https://api.latinpay.pe`).
* **Purpose**: link your store to your LatinPay merchant account with the "Conectar con LatinPay" (Connect with LatinPay) button, and receive the connection credentials.
* **Data sent**: your store's address (URL), the administrator return address, the address of your store's webhook receiver (`/wp-json/ltp-payments/v1/webhook`), the platform ("woocommerce") and the WooCommerce version. The administrator's browser is redirected to the Portal to sign in and authorize; then your store's server exchanges a one-time code (PKCE protocol), sending with it a public Ed25519 key generated on your server, a timestamp and a signed proof that the store holds the matching private key (the private key never leaves your server). It receives the connection credentials, which are stored encrypted in your database. No buyer data is sent.
* **When**: only when an administrator clicks "Conectar con LatinPay" (or pastes the fallback code).

= 2. Creating the charge for an order =

* **Service**: LatinPay charges API. Its address (normally `https://core.latinpay.pe`) is set by LatinPay and returned to the store when it is connected; it is not fixed in the plugin.
* **Purpose**: issue the order's payment code so the customer can pay it from the mobile app, online banking or the ATM of their bank.
* **Data sent**: for the order, the amount, the currency, the description (with the order number), the order's internal reference and the due dates; for the payer, their name and, if provided, email address, phone number, document type (DNI, RUC or CE) and document number. The request is signed with the store's credentials and includes the store's public credential identifier.
* **When**: only when the buyer chooses LatinPay as the payment method and confirms the order.

= 3. Embedded payment page =

* **Service**: LatinPay public payment page (a `/pagar/<charge identifier>` address on the host LatinPay returns when the charge is created).
* **Purpose**: show the buyer the payment code, its instructions and the payment status, which updates by itself when the payment arrives.
* **Data sent**: the buyer's browser loads that page inside an `iframe`, so LatinPay receives the usual data of a web visit (IP address, browser). The page identifies the charge by its address; the plugin sends no additional data to it, apart from the height of the browser window, which the page uses to size itself. The same address is also offered as an "Abrir la página de pago" (Open the payment page) link that opens it in a new tab when the buyer clicks it.
* **When**: on the order thank-you page and in "My account → View order", while the charge is valid. Without JavaScript or without a `payment_url`, the plugin shows only its own text block with the code.

= 4. Fetching LatinPay's webhook signing keys (only on demand) =

* **Service**: LatinPay charges API (same address as in point 2).
* **Purpose**: LatinPay signs its notifications with an Ed25519 key that it can rotate. When a notification arrives signed with a key your store does not know yet, or the stored list of keys is more than 24 hours old, the plugin asks LatinPay for the current public signing keys, so that genuine notifications keep being accepted.
* **Data sent**: nothing besides the signed request itself (the store's public credential identifier and a signature). No order, buyer or store content is sent. The response (public keys only) is stored in your database.
* **When**: only while an incoming notification is being verified, and at most once per minute (an unknown key is not asked for again for 10 minutes). It is not a scheduled task and it does not check the status of any payment.

= Incoming notifications =

LatinPay reports the result of a payment by calling your store's webhook receiver. These calls arrive at your store (they do not leave it) and are verified with an Ed25519 cryptographic signature. The receiver (`/wp-json/ltp-payments/v1/webhook`) is a public REST route on purpose: LatinPay's server is not a WordPress user, so the route cannot depend on a login. Its authentication is the signature itself, and any call without a valid signature is rejected without touching any order. The only request your store makes in connection with a notification is the on-demand key lookup described in point 4.

= Terms and privacy =

* Terms of service: https://latinpay.pe/tyc
* Privacy policy: https://latinpay.pe/politicas

== Installation ==

1. Upload the plugin folder to the `/wp-content/plugins/` directory, or install it directly from the WordPress admin.
2. Activate the plugin from the "Plugins" screen in WordPress.
3. Go to **WooCommerce > LTP Payments** (also reachable from **WooCommerce > Settings > Payments > LTP Payments**).
4. Click **Conectar con LatinPay** (Connect with LatinPay) to link your store to your merchant account.
5. Set the validity of the codes (24 hours by default) and the waiting status you want (`On hold` or `Pending payment`).
6. Save the changes.

== Frequently Asked Questions ==

= Where can the codes be paid? =
From the mobile app, online banking or ATM of any bank in Peru. Payments with wallets such as Yape or Plin are not accepted for now.

= Does the plugin continuously poll LatinPay's servers? =
No. All payment confirmation works on an event-based architecture (webhooks). LatinPay notifies your store securely and instantly when the transfer is confirmed.

= What happens if I disconnect the store? =
"Desconectar" (Disconnect) is a local action: it disables the payment method and deletes the stored private key from your database. It does not revoke the credential at LatinPay; that is done separately from the Merchant Portal. Charges already issued keep being verified until they expire.

= What is deleted when I uninstall the plugin? =
The stored private key and any half-finished connection are always deleted. The plugin's tables, the connection record and the settings are only deleted if you ticked "Borrar también los datos del plugin (cobros, pagos y eventos)" (Also delete the plugin data: charges, payments and events) before uninstalling.

== Screenshots ==

1. LTP Payments gateway settings in the WooCommerce admin.
2. Payment method selection on the classic and block checkout, with the identity document field.
3. Payment instructions shown to the customer on the thank-you page.

== Changelog ==

= 0.1.0 =
* Initial release of the plugin.
* Support for charging with a reactive, reusable payment code.
* Webhook reception with Ed25519 v4 cryptographic signature.
* Compatibility with WooCommerce HPOS and Checkout Blocks.
* "Requiere atención" (Requires attention) admin screen for payment auditing.

== Upgrade Notice ==

= 0.1.0 =
Initial release.
