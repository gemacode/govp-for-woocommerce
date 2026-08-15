=== GOVP for WooCommerce ===
Contributors: gemacode
Tags: woocommerce, traceability, evidence, govp
Requires at least: 6.5
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Genera y entrega GOVP verificables desde pedidos de WooCommerce.

== Description ==

GOVP for WooCommerce conecta la tienda con el servicio GOVP Exchange by Gemacode.
Al alcanzar el estado configurado crea una huella del pedido, solicita una emisión
firmada y guarda su enlace público. La verificación del receptor no requiere cuenta.

This plugin relies on GOVP Exchange, an external service operated by Gemacode.
It sends the order reference, a minimized line-item digest, issuer name and optional
recipient contact only after an administrator explicitly configures a connection.

Service: https://gemacode.org/govp-exchange
Terms: https://partners.gemacode.org/legal/terminos
Privacy: https://partners.gemacode.org/legal/privacidad

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate this plugin.
3. Open WooCommerce > GOVP Exchange.
4. Create a WooCommerce connection in GOVP Exchange and paste its token.
5. Select the order status that triggers generation.

== Frequently Asked Questions ==

= Does the customer need an account? =

No. Verification and download use the public GOVP link.

= Is it compatible with HPOS? =

Yes. The extension uses WooCommerce order CRUD APIs and declares HPOS compatibility.

== Changelog ==

= 0.1.0 =
* First pilot-ready release with HPOS, idempotent emission and retry queue.

