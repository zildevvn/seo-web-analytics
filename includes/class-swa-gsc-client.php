<?php
/**
 * Google Search Console Search Analytics API Client.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWA_GSC_Client {

	const API_BASE = 'https://www.googleapis.com/webmasters/v3/sites/';

	/**
	 * Query GSC searchAnalytics for a given siteUrl and date range.
	 *
	 * @param string   $access_token OAuth2 Bearer token.
	 * @param string   $gsc_site_url Verified GSC property (e.g. https://example.com/ or sc-domain:example.com).
	 * @param string   $start_date   YYYY-MM-DD.
	 * @param string   $end_date     YYYY-MM-DD.
	 * @param string[] $dimensions   e.g. ['date'] or ['page', 'date'].
	 * @param int      $row_limit    Max rows per request (up to 25000).
	 * @return array|WP_Error
	 */
	public static function query(
		string $access_token,
		string $gsc_site_url,
		string $start_date,
		string $end_date,
		array $dimensions = array( 'page', 'date' ),
		int $row_limit = 5000
	) {
		$endpoint = self::API_BASE . rawurlencode( $gsc_site_url ) . '/searchAnalytics/query';

		$payload = array(
			'startDate'  => $start_date,
			'endDate'    => $end_date,
			'dimensions' => $dimensions,
			'rowLimit'   => $row_limit,
			'dataState'  => 'all',
		);

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 30,
				'headers' => array(
					'Authorization' => 'Bearer ' . $access_token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code ) {
			$msg = $body['error']['message'] ?? __( 'Lỗi khi gọi Google Search Console API.', 'seo-web-analytics' );
			return new WP_Error( 'swa_gsc_error', 'GSC API (' . $code . '): ' . $msg );
		}

		return $body['rows'] ?? array();
	}
}
