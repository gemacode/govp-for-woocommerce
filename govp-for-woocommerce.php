<?php
// SPDX-License-Identifier: GPL-2.0-or-later
/**
 * Plugin Name: GOVP for WooCommerce
 * Plugin URI: https://gemacode.org/govp-exchange
 * Description: Genera y entrega GOVP verificables desde pedidos de WooCommerce sin escribir código.
 * Version: 0.1.0
 * Author: Gemacode
 * Author URI: https://gemacode.org
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: govp-for-woocommerce
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * WC requires at least: 8.2
 * WC tested up to: 10.1
 */

defined( 'ABSPATH' ) || exit;

define( 'GOVP_WC_VERSION', '0.1.0' );
define( 'GOVP_WC_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-govp-wc-client.php';

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

final class GOVP_WC_Plugin {
	private const OPTION = 'govp_wc_settings';
	private const META_CODE = '_govp_exchange_code';
	private const META_URL = '_govp_exchange_verify_url';
	private const META_ERROR = '_govp_exchange_error';
	private const META_ATTEMPTS = '_govp_exchange_attempts';

	public static function boot(): void {
		add_action( 'plugins_loaded', array( __CLASS__, 'load' ) );
	}

	public static function load(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'missing_woocommerce' ) );
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'status_changed' ), 10, 4 );
		add_action( 'govp_wc_process_order', array( __CLASS__, 'process_order' ), 10, 2 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_order_box' ) );
		add_action( 'admin_post_govp_wc_issue_order', array( __CLASS__, 'manual_issue' ) );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'email_link' ), 25, 4 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'account_link' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy' ) );
	}

	public static function missing_woocommerce(): void {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'GOVP for WooCommerce necesita WooCommerce activo.', 'govp-for-woocommerce' ) . '</p></div>';
		}
	}

	public static function admin_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'GOVP Exchange', 'govp-for-woocommerce' ),
			__( 'GOVP Exchange', 'govp-for-woocommerce' ),
			'manage_woocommerce',
			'govp-exchange',
			array( __CLASS__, 'settings_page' )
		);
	}

	public static function register_settings(): void {
		register_setting(
			'govp_wc', self::OPTION,
			array( 'type' => 'object', 'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ), 'default' => array() )
		);
	}

	public static function sanitize_settings( $raw ): array {
		$current = self::settings();
		$raw = is_array( $raw ) ? $raw : array();
		$token = isset( $raw['token'] ) ? trim( (string) $raw['token'] ) : '';
		return array(
			'endpoint' => esc_url_raw( $raw['endpoint'] ?? 'https://partners.gemacode.org/api/exchange' ),
			'token' => $token ? GOVP_WC_Client::encrypt( $token ) : ( $current['token'] ?? '' ),
			'trigger_status' => sanitize_key( $raw['trigger_status'] ?? 'completed' ),
			'validity_days' => max( 1, min( 3650, absint( $raw['validity_days'] ?? 365 ) ) ),
			'show_customer' => empty( $raw['show_customer'] ) ? 'no' : 'yes',
		);
	}

	private static function settings(): array {
		$value = get_option( self::OPTION, array() );
		return is_array( $value ) ? $value : array();
	}

	private static function configured(): bool {
		$settings = self::settings();
		return ! empty( $settings['endpoint'] ) && ! empty( $settings['token'] );
	}

	public static function settings_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) return;
		$settings = self::settings();
		?>
		<div class="wrap"><h1><?php esc_html_e( 'GOVP Exchange', 'govp-for-woocommerce' ); ?></h1>
		<p><?php esc_html_e( 'Conecta la tienda y genera un único GOVP al alcanzar el estado elegido. El token se cifra con las claves de esta instalación.', 'govp-for-woocommerce' ); ?></p>
		<form method="post" action="options.php"><?php settings_fields( 'govp_wc' ); ?>
		<table class="form-table" role="presentation">
		<tr><th><label for="govp-endpoint"><?php esc_html_e( 'URL de GOVP Exchange', 'govp-for-woocommerce' ); ?></label></th><td><input class="regular-text" id="govp-endpoint" name="<?php echo esc_attr( self::OPTION ); ?>[endpoint]" type="url" value="<?php echo esc_attr( $settings['endpoint'] ?? 'https://partners.gemacode.org/api/exchange' ); ?>" required></td></tr>
		<tr><th><label for="govp-token"><?php esc_html_e( 'Token de conexión', 'govp-for-woocommerce' ); ?></label></th><td><input class="regular-text" id="govp-token" name="<?php echo esc_attr( self::OPTION ); ?>[token]" type="password" autocomplete="new-password" placeholder="<?php echo self::configured() ? esc_attr__( 'Configurado; deja vacío para conservarlo', 'govp-for-woocommerce' ) : 'gx_…'; ?>"><p class="description"><a href="https://partners.gemacode.org/exchange/conectar" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Crear conexión en Gemacode', 'govp-for-woocommerce' ); ?></a></p></td></tr>
		<tr><th><label for="govp-trigger"><?php esc_html_e( 'Generar cuando el pedido esté', 'govp-for-woocommerce' ); ?></label></th><td><select id="govp-trigger" name="<?php echo esc_attr( self::OPTION ); ?>[trigger_status]"><?php foreach ( wc_get_order_statuses() as $key => $label ) : $status = str_replace( 'wc-', '', $key ); ?><option value="<?php echo esc_attr( $status ); ?>" <?php selected( $settings['trigger_status'] ?? 'completed', $status ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></td></tr>
		<tr><th><label for="govp-days"><?php esc_html_e( 'Vigencia en días', 'govp-for-woocommerce' ); ?></label></th><td><input id="govp-days" name="<?php echo esc_attr( self::OPTION ); ?>[validity_days]" type="number" min="1" max="3650" value="<?php echo esc_attr( $settings['validity_days'] ?? 365 ); ?>"></td></tr>
		<tr><th><?php esc_html_e( 'Mostrar al cliente', 'govp-for-woocommerce' ); ?></th><td><label><input name="<?php echo esc_attr( self::OPTION ); ?>[show_customer]" type="checkbox" value="1" <?php checked( $settings['show_customer'] ?? 'no', 'yes' ); ?>> <?php esc_html_e( 'Añadir el enlace al correo y detalle del pedido', 'govp-for-woocommerce' ); ?></label></td></tr>
		</table><?php submit_button(); ?></form></div>
		<?php
	}

	public static function status_changed( int $order_id, string $from, string $to, $order ): void {
		$settings = self::settings();
		if ( $to !== ( $settings['trigger_status'] ?? 'completed' ) || ! self::configured() ) return;
		self::queue( $order_id, $to, 0 );
	}

	private static function queue( int $order_id, string $status, int $delay ): void {
		$args = array( $order_id, $status );
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( 'govp_wc_process_order', $args, 'govp-exchange' ) ) return;
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + $delay, 'govp_wc_process_order', $args, 'govp-exchange' );
		} elseif ( ! wp_next_scheduled( 'govp_wc_process_order', $args ) ) {
			wp_schedule_single_event( time() + $delay, 'govp_wc_process_order', $args );
		}
	}

	public static function process_order( int $order_id, string $status ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( self::META_CODE ) ) return;
		$settings = self::settings();
		try {
			$client = new GOVP_WC_Client( (string) ( $settings['endpoint'] ?? '' ), GOVP_WC_Client::decrypt( (string) ( $settings['token'] ?? '' ) ) );
			$result = $client->issue( self::payload( $order, $status, absint( $settings['validity_days'] ?? 365 ) ), self::idempotency_key( $order, $status ) );
			$order->update_meta_data( self::META_CODE, sanitize_text_field( $result['govp']['code'] ?? '' ) );
			$order->update_meta_data( self::META_URL, esc_url_raw( $result['govp']['verifyUrl'] ?? '' ) );
			$order->delete_meta_data( self::META_ERROR );
			$order->delete_meta_data( self::META_ATTEMPTS );
			$order->add_order_note( __( 'GOVP generado y preparado para entregar.', 'govp-for-woocommerce' ) );
			$order->save();
		} catch ( Throwable $error ) {
			$attempts = absint( $order->get_meta( self::META_ATTEMPTS ) ) + 1;
			$order->update_meta_data( self::META_ATTEMPTS, $attempts );
			$order->update_meta_data( self::META_ERROR, sanitize_text_field( $error->getMessage() ) );
			$order->save();
			if ( $attempts < 5 ) self::queue( $order_id, $status, min( 3600, 60 * ( 2 ** ( $attempts - 1 ) ) ) );
		}
	}

	private static function payload( $order, string $status, int $days ): array {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			$items[] = array( 'product_id' => $item->get_product_id(), 'sku' => $product ? $product->get_sku() : '', 'name' => $item->get_name(), 'quantity' => $item->get_quantity() );
		}
		$evidence = wp_json_encode( array( 'order' => $order->get_order_number(), 'status' => $status, 'items' => $items ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return array(
			'issuer' => array( 'name' => get_bloginfo( 'name' ), 'email' => get_option( 'admin_email' ) ),
			'recipient' => array_filter( array( 'name' => trim( $order->get_shipping_company() ?: $order->get_formatted_billing_full_name() ), 'email' => $order->get_billing_email() ) ),
			'subject' => array( 'type' => 'order', 'id' => (string) $order->get_order_number(), 'name' => sprintf( __( 'Pedido %s', 'govp-for-woocommerce' ), $order->get_order_number() ), 'description' => sprintf( __( '%d líneas de producto preparadas por %s.', 'govp-for-woocommerce' ), count( $items ), get_bloginfo( 'name' ) ) ),
			'requirement' => __( 'Identifica el pedido y conserva una huella de las líneas de producto en el momento de la emisión.', 'govp-for-woocommerce' ),
			'evidence' => array( array( 'label' => __( 'Resumen canónico del pedido', 'govp-for-woocommerce' ), 'sha256' => hash( 'sha256', (string) $evidence ) ) ),
			'validUntil' => gmdate( 'c', time() + $days * DAY_IN_SECONDS ),
			'source' => array( 'platform' => 'woocommerce', 'externalId' => 'order-' . $order->get_id() ),
		);
	}

	private static function idempotency_key( $order, string $status ): string {
		return 'woocommerce:' . substr( hash( 'sha256', home_url() ), 0, 16 ) . ':order:' . $order->get_id() . ':' . sanitize_key( $status );
	}

	public static function add_order_box(): void {
		$screen = class_exists( \Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class )
			&& wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled()
			? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'govp-exchange', __( 'GOVP Exchange', 'govp-for-woocommerce' ), array( __CLASS__, 'order_box' ), $screen, 'side', 'high' );
	}

	public static function order_box( $post_or_order ): void {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) return;
		$url = (string) $order->get_meta( self::META_URL );
		$error = (string) $order->get_meta( self::META_ERROR );
		if ( $url ) echo '<p><strong>' . esc_html__( 'GOVP emitido', 'govp-for-woocommerce' ) . '</strong></p><p><a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url( $url ) . '">' . esc_html__( 'Comprobar GOVP', 'govp-for-woocommerce' ) . '</a></p>';
		elseif ( $error ) echo '<p style="color:#a00">' . esc_html( $error ) . '</p>';
		if ( ! $url ) {
			$link = wp_nonce_url( admin_url( 'admin-post.php?action=govp_wc_issue_order&order_id=' . $order->get_id() ), 'govp_wc_issue_' . $order->get_id() );
			echo '<p><a class="button" href="' . esc_url( $link ) . '">' . esc_html__( 'Generar ahora', 'govp-for-woocommerce' ) . '</a></p>';
		}
	}

	public static function manual_issue(): void {
		$order_id = absint( $_GET['order_id'] ?? 0 );
		if ( ! current_user_can( 'edit_shop_order', $order_id ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'govp_wc_issue_' . $order_id ) ) wp_die( esc_html__( 'Solicitud no autorizada.', 'govp-for-woocommerce' ) );
		$order = wc_get_order( $order_id );
		if ( $order ) self::process_order( $order_id, $order->get_status() );
		wp_safe_redirect( $order ? $order->get_edit_order_url() : admin_url( 'edit.php?post_type=shop_order' ) ); exit;
	}

	private static function public_link( $order ): void {
		if ( ( self::settings()['show_customer'] ?? 'no' ) !== 'yes' ) return;
		$url = (string) $order->get_meta( self::META_URL );
		if ( $url ) echo '<p><strong>' . esc_html__( 'GOVP del pedido:', 'govp-for-woocommerce' ) . '</strong> <a href="' . esc_url( $url ) . '">' . esc_html__( 'Comprobar evidencia', 'govp-for-woocommerce' ) . '</a></p>';
	}

	public static function email_link( $order, $sent_to_admin, $plain_text, $email ): void { if ( ! $sent_to_admin ) self::public_link( $order ); }
	public static function account_link( $order ): void { self::public_link( $order ); }

	public static function privacy_policy(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( 'GOVP for WooCommerce', wp_kses_post( '<p>' . __( 'Cuando el administrador conecta GOVP Exchange, el plugin envía a Gemacode el identificador y resumen minimizado del pedido, el nombre del emisor y, si se encuentra disponible, el nombre y correo del receptor. La finalidad es emitir, custodiar y entregar un GOVP. Consulta la política y retención del servicio enlazadas desde la configuración.', 'govp-for-woocommerce' ) . '</p>' ) );
		}
	}
}

GOVP_WC_Plugin::boot();
