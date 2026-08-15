<?php
/** Native smoke checks executed by WP-CLI in the disposable Docker shop. */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'WooCommerce' ) ) {
	throw new RuntimeException( 'WordPress and WooCommerce must be loaded.' );
}

if ( ! class_exists( 'GOVP_WC_Plugin' ) || ! class_exists( 'GOVP_WC_Client' ) ) {
	throw new RuntimeException( 'GOVP plugin classes were not loaded.' );
}

$secret = 'gx_native_test_' . wp_generate_password( 24, false );
$cipher = GOVP_WC_Client::encrypt( $secret );
if ( ! $cipher || GOVP_WC_Client::decrypt( $cipher ) !== $secret ) {
	throw new RuntimeException( 'Connector token encryption round trip failed.' );
}

$sanitized = GOVP_WC_Plugin::sanitize_settings(
	array(
		'endpoint'       => 'https://exchange.example.test/api/exchange/',
		'token'          => $secret,
		'trigger_status' => 'completed',
		'validity_days'  => 99999,
		'show_customer'  => '1',
	)
);
if ( 3650 !== $sanitized['validity_days'] || 'yes' !== $sanitized['show_customer'] ) {
	throw new RuntimeException( 'Settings validation failed.' );
}

$order = wc_create_order();
if ( is_wp_error( $order ) || ! $order instanceof WC_Order ) {
	throw new RuntimeException( 'WooCommerce order creation failed.' );
}
$product = new WC_Product_Simple();
$product->set_name( 'GOVP native test product' );
$product->set_regular_price( '10.00' );
$product->save();
$order->add_product( $product, 2 );
$order->calculate_totals();
$order->save();
if ( 1 !== count( $order->get_items() ) ) {
	throw new RuntimeException( 'WooCommerce order item persistence failed.' );
}

if ( ! has_action( 'woocommerce_order_status_changed', array( 'GOVP_WC_Plugin', 'status_changed' ) ) ) {
	throw new RuntimeException( 'Order status hook is not registered.' );
}

$order->delete( true );
$product->delete( true );
WP_CLI::success( 'GOVP for WooCommerce native smoke checks passed.' );
