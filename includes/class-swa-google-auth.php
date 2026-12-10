<?php
/**
 * Pure PHP Google Service Account OAuth2 JWT Authentication.
 * Zero external Composer dependencies required.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWA_Google_Auth {

	const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
	const SCOPES         = 'https://www.googleapis.com/auth/webmasters.readonly https://www.googleapis.com/auth/analytics.readonly';

	/**
	 * Retrieve Service Account credentials array for a given site_id (or global default).
	 *
	 * @return array|WP_Error
	 */
	public static function get_credentials( int $site_id = 0 ) {
		$raw_json = '';
		if ( $site_id > 0 ) {
			$raw_json = (string) get_post_meta( $site_id, '_swa_service_account_json', true );
		}
		if ( '' === trim( $raw_json ) ) {
			$raw_json = (string) get_option( 'swa_service_account_json', '' );
		}

		if ( '' === trim( $raw_json ) ) {
			return new WP_Error( 'swa_missing_json', __( 'Chưa cấu hình Google Service Account JSON Key.', 'seo-web-analytics' ) );
		}

		$data = json_decode( $raw_json, true );
		if ( ! is_array( $data ) || empty( $data['client_email'] ) || empty( $data['private_key'] ) ) {
			return new WP_Error( 'swa_invalid_json', __( 'Service Account JSON không hợp lệ (thiếu client_email hoặc private_key).', 'seo-web-analytics' ) );
		}

		return $data;
	}

	/**
	 * Get an OAuth2 Access Token (cached in WordPress transient for 50 minutes).
	 *
	 * @return string|WP_Error
	 */
	public static function get_access_token( int $site_id = 0 ) {
		$creds = self::get_credentials( $site_id );
		if ( is_wp_error( $creds ) ) {
			return $creds;
		}

		$cache_key = 'swa_gtoken_' . md5( $creds['client_email'] );
		$cached    = get_transient( $cache_key );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$jwt = self::create_jwt( $creds['client_email'], $creds['private_key'] );
		if ( is_wp_error( $jwt ) ) {
			return $jwt;
		}

		$response = wp_remote_post(
			self::TOKEN_ENDPOINT,
			array(
				'timeout' => 20,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $jwt,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code || empty( $body['access_token'] ) ) {
			$msg = $body['error_description'] ?? $body['error'] ?? __( 'Không thể lấy Access Token từ Google.', 'seo-web-analytics' );
			return new WP_Error( 'swa_token_error', $msg );
		}

		$ttl = isset( $body['expires_in'] ) ? max( 300, (int) $body['expires_in'] - 300 ) : 3000;
		set_transient( $cache_key, $body['access_token'], $ttl );

		return $body['access_token'];
	}

	/**
	 * Create a signed RS256 JWT assertion.
	 *
	 * @return string|WP_Error
	 */
	private static function create_jwt( string $client_email, string $private_key ) {
		if ( ! function_exists( 'openssl_sign' ) ) {
			return new WP_Error( 'swa_no_openssl', __( 'PHP OpenSSL extension chưa được bật trên server.', 'seo-web-analytics' ) );
		}

		$now    = time();
		$header = self::base64url_encode( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
		$claims = self::base64url_encode(
			wp_json_encode(
				array(
					'iss'   => $client_email,
					'scope' => self::SCOPES,
					'aud'   => self::TOKEN_ENDPOINT,
					'iat'   => $now,
					'exp'   => $now + 3600,
				)
			)
		);

		$signing_input = $header . '.' . $claims;
		$signature     = '';

		$key = openssl_pkey_get_private( $private_key );
		if ( ! $key ) {
			return new WP_Error( 'swa_invalid_key', __( 'Không thể đọc Private Key từ Service Account JSON.', 'seo-web-analytics' ) );
		}

		$signed = openssl_sign( $signing_input, $signature, $key, OPENSSL_ALGO_SHA256 );
		if ( ! $signed ) {
			return new WP_Error( 'swa_sign_failed', __( 'Ký JWT thất bại.', 'seo-web-analytics' ) );
		}

		return $signing_input . '.' . self::base64url_encode( $signature );
	}

	/**
	 * Base64 URL-safe encode.
	 */
	private static function base64url_encode( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}
}
