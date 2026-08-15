<?php
// SPDX-License-Identifier: GPL-2.0-or-later
defined( 'ABSPATH' ) || exit;

final class GOVP_WC_Client {
	private string $endpoint;
	private string $token;

	public function __construct( string $endpoint, string $token ) {
		$this->endpoint = untrailingslashit( $endpoint );
		$this->token = $token;
		if ( ! wp_http_validate_url( $this->endpoint ) || ! str_starts_with( $this->endpoint, 'https://' ) || ! $this->token ) {
			throw new RuntimeException( __( 'La conexión con GOVP Exchange no está configurada.', 'govp-for-woocommerce' ) );
		}
	}

	public function issue( array $payload, string $idempotency_key ): array {
		$response = wp_remote_post( $this->endpoint . '/connectors/issue', array(
			'timeout' => 20,
			'redirection' => 0,
			'headers' => array( 'Authorization' => 'Bearer ' . $this->token, 'Idempotency-Key' => $idempotency_key, 'Content-Type' => 'application/json', 'User-Agent' => 'GOVP-for-WooCommerce/' . GOVP_WC_VERSION ),
			'body' => wp_json_encode( $payload ),
		) );
		if ( is_wp_error( $response ) ) throw new RuntimeException( $response->get_error_message() );
		$status = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status >= 300 || ! is_array( $body ) || empty( $body['govp']['code'] ) ) {
			throw new RuntimeException( sanitize_text_field( is_array( $body ) ? ( $body['error'] ?? __( 'GOVP Exchange rechazó la emisión.', 'govp-for-woocommerce' ) ) : __( 'Respuesta no válida de GOVP Exchange.', 'govp-for-woocommerce' ) ) );
		}
		return $body;
	}

	public static function encrypt( string $plain ): string {
		if ( ! $plain ) return '';
		$key = hash( 'sha256', wp_salt( 'auth' ), true );
		$iv = random_bytes( 12 ); $tag = '';
		$cipher = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
		if ( false === $cipher ) return '';
		return base64_encode( $iv . $tag . $cipher );
	}

	public static function decrypt( string $encrypted ): string {
		$raw = base64_decode( $encrypted, true );
		if ( false === $raw || strlen( $raw ) < 29 ) return '';
		$key = hash( 'sha256', wp_salt( 'auth' ), true );
		$value = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return false === $value ? '' : $value;
	}
}
