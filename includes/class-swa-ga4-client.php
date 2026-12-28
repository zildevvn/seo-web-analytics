<?php
/**
 * Google Analytics 4 Data API (v1beta) Client.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWA_GA4_Client {

	const API_BASE = 'https://analyticsdata.googleapis.com/v1beta/properties/';

	/**
	 * Run a GA4 report filtered by Organic Search traffic.
	 *
	 * @param string   $access_token OAuth2 Bearer token.
	 * @param string   $property_id  Numeric GA4 Property ID.
	 * @param string   $start_date   YYYY-MM-DD.
	 * @param string   $end_date     YYYY-MM-DD.
	 * @param string[] $dimensions   e.g. ['date'] or ['pagePath', 'date'].
	 * @param int      $limit        Max rows.
	 * @return array|WP_Error Normalized rows.
	 */
	public static function run_organic_report(
		string $access_token,
		string $property_id,
		string $start_date,
		string $end_date,
		array $dimensions = array( 'pagePath', 'date' ),
		int $limit = 10000
	) {
		$endpoint = self::API_BASE . rawurlencode( $property_id ) . ':runReport';

		$dim_objects = array();
		foreach ( $dimensions as $dim ) {
			$dim_objects[] = array( 'name' => $dim );
		}

		$payload = array(
			'dateRanges'      => array(
				array(
					'startDate' => $start_date,
					'endDate'   => $end_date,
				),
			),
			'dimensions'      => $dim_objects,
			'metrics'         => array(
				array( 'name' => 'sessions' ),
				array( 'name' => 'engagedSessions' ),
				array( 'name' => 'engagementRate' ),
				array( 'name' => 'userEngagementDuration' ),
				array( 'name' => 'keyEvents' ),
				array( 'name' => 'totalRevenue' ),
			),
			'dimensionFilter' => array(
				'filter' => array(
					'fieldName'    => 'sessionDefaultChannelGroup',
					'stringFilter' => array(
						'matchType' => 'EXACT',
						'value'     => 'Organic Search',
					),
				),
			),
			'limit'           => (string) $limit,
		);

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 15,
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
			$msg = $body['error']['message'] ?? __( 'Lỗi khi gọi Google Analytics 4 Data API.', 'seo-web-analytics' );
			return new WP_Error( 'swa_ga4_error', 'GA4 API (' . $code . '): ' . $msg );
		}

		$rows = array();
		if ( ! empty( $body['rows'] ) && is_array( $body['rows'] ) ) {
			foreach ( $body['rows'] as $row ) {
				$dim_vals = array();
				foreach ( $dimensions as $idx => $dim_name ) {
					$val = $row['dimensionValues'][ $idx ]['value'] ?? '';
					if ( 'date' === $dim_name && preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $val, $m ) ) {
						$val = $m[1] . '-' . $m[2] . '-' . $m[3];
					}
					$dim_vals[ $dim_name ] = $val;
				}

				$m_vals   = $row['metricValues'] ?? array();
				$sessions = (int) ( $m_vals[0]['value'] ?? 0 );
				$engaged  = (int) ( $m_vals[1]['value'] ?? 0 );
				$eng_rate = (float) ( $m_vals[2]['value'] ?? 0 ); // 0..1 from GA4
				$eng_dur  = (float) ( $m_vals[3]['value'] ?? 0 );
				$key_ev   = (int) ( $m_vals[4]['value'] ?? 0 );
				$revenue  = (float) ( $m_vals[5]['value'] ?? 0 );

				$rows[] = array_merge(
					$dim_vals,
					array(
						'sessions'               => $sessions,
						'engaged_sessions'       => $engaged,
						'engagement_rate'        => round( $eng_rate * 100, 2 ),
						'avg_engagement_time'    => $sessions > 0 ? round( $eng_dur / $sessions, 2 ) : 0.0,
						'key_events'             => $key_ev,
						'revenue'                => round( $revenue, 2 ),
					)
				);
			}
		}

		return $rows;
	}

	/**
	 * Run a GA4 Events report filtered by Organic Search traffic.
	 *
	 * @return array|WP_Error
	 */
	public static function run_organic_events_report(
		string $access_token,
		string $property_id,
		string $start_date,
		string $end_date,
		int $limit = 100,
		bool $organic_only = true
	) {
		$endpoint = self::API_BASE . rawurlencode( $property_id ) . ':runReport';

		$payload = array(
			'dateRanges' => array(
				array(
					'startDate' => $start_date,
					'endDate'   => $end_date,
				),
			),
			'dimensions' => array(
				array( 'name' => 'eventName' ),
			),
			'metrics'    => array(
				array( 'name' => 'eventCount' ),
				array( 'name' => 'totalUsers' ),
				array( 'name' => 'keyEvents' ),
			),
			'orderBys'   => array(
				array(
					'metric' => array( 'metricName' => 'eventCount' ),
					'desc'   => true,
				),
			),
			'limit'      => (string) $limit,
		);

		if ( $organic_only ) {
			$payload['dimensionFilter'] = array(
				'filter' => array(
					'fieldName'    => 'sessionDefaultChannelGroup',
					'stringFilter' => array(
						'matchType' => 'EXACT',
						'value'     => 'Organic Search',
					),
				),
			);
		}

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 15,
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
			$msg = $body['error']['message'] ?? __( 'Lỗi khi gọi Google Analytics 4 Events API.', 'seo-web-analytics' );
			return new WP_Error( 'swa_ga4_error', 'GA4 Events API (' . $code . '): ' . $msg );
		}

		$rows = array();
		if ( ! empty( $body['rows'] ) && is_array( $body['rows'] ) ) {
			foreach ( $body['rows'] as $row ) {
				$m_vals = $row['metricValues'] ?? array();
				$rows[] = array(
					'event_name'  => (string) ( $row['dimensionValues'][0]['value'] ?? '' ),
					'event_count' => (int) ( $m_vals[0]['value'] ?? 0 ),
					'users'       => (int) ( $m_vals[1]['value'] ?? 0 ),
					'key_events'  => (int) ( $m_vals[2]['value'] ?? 0 ),
				);
			}
		}

		return $rows;
	}

	/**
	 * Run a GA4 report for AI Search Referral Traffic (ChatGPT, Perplexity, Claude, Gemini, Copilot).
	 *
	 * @return array|WP_Error
	 */
	public static function run_ai_referral_report(
		string $access_token,
		string $property_id,
		string $start_date,
		string $end_date
	) {
		$endpoint = self::API_BASE . rawurlencode( $property_id ) . ':runReport';

		$payload = array(
			'dateRanges'      => array(
				array(
					'startDate' => $start_date,
					'endDate'   => $end_date,
				),
			),
			'dimensions'      => array(
				array( 'name' => 'sessionSource' ),
			),
			'metrics'         => array(
				array( 'name' => 'sessions' ),
				array( 'name' => 'engagedSessions' ),
				array( 'name' => 'engagementRate' ),
				array( 'name' => 'keyEvents' ),
				array( 'name' => 'totalRevenue' ),
			),
			'dimensionFilter' => array(
				'filter' => array(
					'fieldName'    => 'sessionSource',
					'stringFilter' => array(
						'matchType'     => 'PARTIAL_REGEXP',
						'value'         => '(chatgpt|openai|perplexity|claude|anthropic|gemini|copilot|you\\.com|phind|poe\\.com)',
						'caseSensitive' => false,
					),
				),
			),
			'limit'           => '50',
		);

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 15,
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
			$msg = $body['error']['message'] ?? __( 'Lỗi khi gọi GA4 AI Referral API.', 'seo-web-analytics' );
			return new WP_Error( 'swa_ga4_error', 'GA4 AI API (' . $code . '): ' . $msg );
		}

		$rows = array();
		if ( ! empty( $body['rows'] ) && is_array( $body['rows'] ) ) {
			foreach ( $body['rows'] as $row ) {
				$m_vals = $row['metricValues'] ?? array();
				$rows[] = array(
					'source'          => (string) ( $row['dimensionValues'][0]['value'] ?? '' ),
					'sessions'        => (int) ( $m_vals[0]['value'] ?? 0 ),
					'engaged'         => (int) ( $m_vals[1]['value'] ?? 0 ),
					'engagement_rate' => round( (float) ( $m_vals[2]['value'] ?? 0 ) * 100, 1 ),
					'key_events'      => (int) ( $m_vals[3]['value'] ?? 0 ),
					'revenue'         => round( (float) ( $m_vals[4]['value'] ?? 0 ), 2 ),
				);
			}
		}

		return $rows;
	}

	/**
	 * Run a GA4 Organic Search report breaking down Key Events & Revenue by landingPage + eventName.
	 *
	 * @return array|WP_Error
	 */
	public static function run_page_key_events_report(
		string $access_token,
		string $property_id,
		string $start_date,
		string $end_date,
		int $limit = 100
	) {
		$endpoint = self::API_BASE . rawurlencode( $property_id ) . ':runReport';

		$payload = array(
			'dateRanges'      => array(
				array(
					'startDate' => $start_date,
					'endDate'   => $end_date,
				),
			),
			'dimensions'      => array(
				array( 'name' => 'landingPage' ),
				array( 'name' => 'eventName' ),
			),
			'metrics'         => array(
				array( 'name' => 'keyEvents' ),
				array( 'name' => 'eventCount' ),
				array( 'name' => 'totalRevenue' ),
			),
			'dimensionFilter' => array(
				'filter' => array(
					'fieldName'    => 'sessionDefaultChannelGroup',
					'stringFilter' => array(
						'matchType' => 'EXACT',
						'value'     => 'Organic Search',
					),
				),
			),
			'limit'           => (string) max( $limit, 100 ),
		);

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 15,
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
			$msg = $body['error']['message'] ?? __( 'Lỗi khi gọi GA4 Page Key Events API.', 'seo-web-analytics' );
			return new WP_Error( 'swa_ga4_error', 'GA4 Page Key Events API (' . $code . '): ' . $msg );
		}

		$rows = array();
		if ( ! empty( $body['rows'] ) && is_array( $body['rows'] ) ) {
			foreach ( $body['rows'] as $row ) {
				$d_vals     = $row['dimensionValues'] ?? array();
				$m_vals     = $row['metricValues'] ?? array();
				$key_events = (int) ( $m_vals[0]['value'] ?? 0 );
				$event_cnt  = (int) ( $m_vals[1]['value'] ?? 0 );
				$revenue    = round( (float) ( $m_vals[2]['value'] ?? 0 ), 2 );
				if ( $key_events <= 0 && $revenue <= 0.0 ) {
					continue;
				}
				$raw_page = (string) ( $d_vals[0]['value'] ?? '/' );
				$ev_name  = (string) ( $d_vals[1]['value'] ?? '' );
				if ( '' === $ev_name ) {
					continue;
				}
				$rows[] = array(
					'page_path'   => SWA_Sync::normalize_path( $raw_page ),
					'event_name'  => $ev_name,
					'key_events'  => $key_events,
					'event_count' => $event_cnt,
					'revenue'     => $revenue,
				);
			}
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				if ( $b['key_events'] !== $a['key_events'] ) {
					return $b['key_events'] <=> $a['key_events'];
				}
				return $b['revenue'] <=> $a['revenue'];
			}
		);

		return array_slice( $rows, 0, $limit );
	}

	/**
	 * Run GA4 Realtime Report (last 30 minutes) by eventName so just-fired GTM/GA4 events appear immediately.
	 *
	 * @return array|WP_Error
	 */
	public static function run_realtime_events_report(
		string $access_token,
		string $property_id,
		int $limit = 100
	) {
		$endpoint = self::API_BASE . rawurlencode( $property_id ) . ':runRealtimeReport';

		$payload = array(
			'dimensions' => array(
				array( 'name' => 'eventName' ),
			),
			'metrics'    => array(
				array( 'name' => 'eventCount' ),
			),
			'orderBys'   => array(
				array(
					'metric' => array( 'metricName' => 'eventCount' ),
					'desc'   => true,
				),
			),
			'limit'      => (string) $limit,
		);

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 15,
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
			$msg = $body['error']['message'] ?? __( 'Lỗi khi gọi GA4 Realtime API.', 'seo-web-analytics' );
			return new WP_Error( 'swa_ga4_realtime_error', 'GA4 Realtime API (' . $code . '): ' . $msg );
		}

		$rows = array();
		if ( ! empty( $body['rows'] ) && is_array( $body['rows'] ) ) {
			foreach ( $body['rows'] as $row ) {
				$ename = (string) ( $row['dimensionValues'][0]['value'] ?? '' );
				if ( '' === $ename ) {
					continue;
				}
				$rows[] = array(
					'event_name'  => $ename,
					'event_count' => (int) ( $row['metricValues'][0]['value'] ?? 0 ),
					'users'       => 0,
					'key_events'  => 0,
				);
			}
		}

		return $rows;
	}

	/**
	 * Run a GA4 report breaking down CTA/WhatsApp/Call/Form events by pagePath + eventName + channel.
	 *
	 * @return array|WP_Error
	 */
	public static function run_page_cta_events_report(
		string $access_token,
		string $property_id,
		string $start_date,
		string $end_date,
		int $limit = 150
	) {
		$endpoint = self::API_BASE . rawurlencode( $property_id ) . ':runReport';

		$payload = array(
			'dateRanges'      => array(
				array(
					'startDate' => $start_date,
					'endDate'   => $end_date,
				),
			),
			'dimensions'      => array(
				array( 'name' => 'pagePath' ),
				array( 'name' => 'eventName' ),
				array( 'name' => 'sessionDefaultChannelGroup' ),
				array( 'name' => 'dateHourMinute' ),
			),
			'metrics'         => array(
				array( 'name' => 'eventCount' ),
				array( 'name' => 'keyEvents' ),
				array( 'name' => 'totalUsers' ),
			),
			'dimensionFilter' => array(
				'filter' => array(
					'fieldName'    => 'eventName',
					'stringFilter' => array(
						'matchType'     => 'PARTIAL_REGEXP',
						'value'         => '(whatsapp|wa[._-]?me|tawk|gravity|booking_tour_car|phone|call|tel|cta|form_submit|lead|book|checkout|purchase|contact)',
						'caseSensitive' => false,
					),
				),
			),
			'orderBys'        => array(
				array(
					'metric' => array( 'metricName' => 'eventCount' ),
					'desc'   => true,
				),
			),
			'limit'           => (string) max( $limit, 500 ),
		);

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 15,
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
			$msg = $body['error']['message'] ?? __( 'Lỗi khi gọi GA4 Page CTA Events API.', 'seo-web-analytics' );
			return new WP_Error( 'swa_ga4_error', 'GA4 Page CTA API (' . $code . '): ' . $msg );
		}

		$agg = array();
		if ( ! empty( $body['rows'] ) && is_array( $body['rows'] ) ) {
			foreach ( $body['rows'] as $row ) {
				$d_vals  = $row['dimensionValues'] ?? array();
				$m_vals  = $row['metricValues'] ?? array();
				$raw_p   = (string) ( $d_vals[0]['value'] ?? '/' );
				$ev_name = (string) ( $d_vals[1]['value'] ?? '' );
				$channel = (string) ( $d_vals[2]['value'] ?? '' );
				$raw_dt  = (string) ( $d_vals[3]['value'] ?? '' );
				if ( '' === $ev_name ) {
					continue;
				}
				$fmt_dt = '';
				if ( preg_match( '/^(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})$/', $raw_dt, $dtm ) ) {
					$fmt_dt = $dtm[3] . '/' . $dtm[2] . '/' . $dtm[1] . ' ' . $dtm[4] . ':' . $dtm[5];
				}
				$norm_p = SWA_Sync::normalize_path( $raw_p );
				$key    = $norm_p . '|' . $ev_name;
				if ( ! isset( $agg[ $key ] ) ) {
					$agg[ $key ] = array(
						'page_path'       => $norm_p,
						'event_name'      => $ev_name,
						'event_count'     => 0,
						'organic_count'   => 0,
						'key_events'      => 0,
						'users'           => 0,
						'last_clicked_at' => '',
						'click_times'     => array(),
						'_raw_times'      => array(),
					);
				}
				$cnt = (int) ( $m_vals[0]['value'] ?? 0 );
				$ke  = (int) ( $m_vals[1]['value'] ?? 0 );
				$usr = (int) ( $m_vals[2]['value'] ?? 0 );
				$agg[ $key ]['event_count'] += $cnt;
				$agg[ $key ]['key_events']  += $ke;
				$agg[ $key ]['users']       += $usr;
				if ( 0 === strcasecmp( $channel, 'Organic Search' ) ) {
					$agg[ $key ]['organic_count'] += $cnt;
				}
				if ( '' !== $fmt_dt ) {
					$agg[ $key ]['_raw_times'][ $raw_dt ] = $fmt_dt;
				}
			}
		}

		foreach ( $agg as &$item ) {
			if ( ! empty( $item['_raw_times'] ) ) {
				krsort( $item['_raw_times'], SORT_STRING );
				$top_times               = array_slice( array_values( $item['_raw_times'] ), 0, 5 );
				$item['last_clicked_at'] = $top_times[0];
				$item['click_times']     = $top_times;
			}
			unset( $item['_raw_times'] );
		}
		unset( $item );

		$rows = array_values( $agg );
		usort( $rows, static fn( $a, $b ) => $b['event_count'] <=> $a['event_count'] );
		return array_slice( $rows, 0, $limit );
	}
}
