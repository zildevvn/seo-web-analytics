<?php
/**
 * Sync Engine (GSC + GA4) and Landing Page Classification (Groups A-E).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWA_Sync {

	const CRON_HOOK = 'swa_daily_sync_event';

	/**
	 * Register cron hook.
	 */
	public static function init(): void {
		add_action( self::CRON_HOOK, array( __CLASS__, 'sync_all_sites' ) );
	}

	/**
	 * Schedule WP-Cron job.
	 */
	public static function schedule_cron(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Unschedule WP-Cron job.
	 */
	public static function unschedule_cron(): void {
		$timestamp = wp_next_scheduled( self::CRON_HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::CRON_HOOK );
		}
	}

	/**
	 * Sync all published seo_site posts (default 60 days so 28d current + 28d previous are covered).
	 */
	public static function sync_all_sites( int $days = 60 ): array {
		$sites = get_posts(
			array(
				'post_type'      => SWA_CPT::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		$results = array();
		foreach ( $sites as $site_id ) {
			$results[ $site_id ] = self::sync_site( (int) $site_id, $days );
		}

		return $results;
	}

	/**
	 * Sync GSC + GA4 metrics for a single site_id over the last $days days.
	 *
	 * @return array|WP_Error
	 */
	public static function sync_site( int $site_id, int $days = 60 ) {
		$ga4_property = (string) get_post_meta( $site_id, '_swa_ga4_property_id', true );
		$gsc_site_url = (string) get_post_meta( $site_id, '_swa_gsc_site_url', true );

		if ( '' === $ga4_property && '' === $gsc_site_url ) {
			return new WP_Error( 'swa_no_config', __( 'Domain này chưa cấu hình GA4 Property ID hoặc GSC Site URL.', 'seo-web-analytics' ) );
		}

		$token = SWA_Google_Auth::get_access_token( $site_id );
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$end_date   = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
		$start_date = gmdate( 'Y-m-d', strtotime( '-' . max( 7, $days ) . ' days' ) );

		// Auto-discover top URLs from GSC/GA4 if no URLs have been manually added yet.
		$links = SWA_DB::get_site_links( $site_id );
		if ( empty( $links ) ) {
			self::auto_discover_links( $site_id, $token, $gsc_site_url, $ga4_property, $start_date, $end_date );
			$links = SWA_DB::get_site_links( $site_id );
		}

		// Map tracked links by normalized path => link_id.
		$path_map = array();
		foreach ( $links as $link ) {
			$norm_path              = self::normalize_path( $link->path );
			$path_map[ $norm_path ] = (int) $link->id;
		}

		// Collect combined daily data keyed by "{$link_id}|{$date}".
		$daily_buckets = array();
		$errors        = array();

		// 1. Fetch GSC Site-wide daily (link_id = 0) & URL-level daily.
		if ( '' !== $gsc_site_url ) {
			$gsc_site_rows = SWA_GSC_Client::query( $token, $gsc_site_url, $start_date, $end_date, array( 'date' ), 1000 );
			if ( is_wp_error( $gsc_site_rows ) ) {
				$errors[] = $gsc_site_rows->get_error_message();
			} else {
				foreach ( $gsc_site_rows as $row ) {
					$date = $row['keys'][0] ?? '';
					if ( '' === $date ) {
						continue;
					}
					$k = '0|' . $date;
					self::ensure_bucket( $daily_buckets, $k, $site_id, 0, $date );
					$daily_buckets[ $k ]['gsc_clicks']      = (int) ( $row['clicks'] ?? 0 );
					$daily_buckets[ $k ]['gsc_impressions'] = (int) ( $row['impressions'] ?? 0 );
					$daily_buckets[ $k ]['gsc_ctr']         = round( (float) ( $row['ctr'] ?? 0 ) * 100, 4 );
					$daily_buckets[ $k ]['gsc_position']    = round( (float) ( $row['position'] ?? 0 ), 2 );
				}
			}

			if ( ! empty( $path_map ) ) {
				$gsc_page_rows = SWA_GSC_Client::query( $token, $gsc_site_url, $start_date, $end_date, array( 'page', 'date' ), 25000 );
				if ( is_wp_error( $gsc_page_rows ) ) {
					$errors[] = $gsc_page_rows->get_error_message();
				} else {
					foreach ( $gsc_page_rows as $row ) {
						$page = $row['keys'][0] ?? '';
						$date = $row['keys'][1] ?? '';
						$path = self::normalize_path( $page );
						if ( '' === $date || ! isset( $path_map[ $path ] ) ) {
							continue;
						}
						$link_id = $path_map[ $path ];
						$k       = $link_id . '|' . $date;
						self::ensure_bucket( $daily_buckets, $k, $site_id, $link_id, $date );
						$daily_buckets[ $k ]['gsc_clicks']      += (int) ( $row['clicks'] ?? 0 );
						$daily_buckets[ $k ]['gsc_impressions'] += (int) ( $row['impressions'] ?? 0 );
						$daily_buckets[ $k ]['gsc_ctr']          = round( (float) ( $row['ctr'] ?? 0 ) * 100, 4 );
						$daily_buckets[ $k ]['gsc_position']     = round( (float) ( $row['position'] ?? 0 ), 2 );
					}
				}
			}
		}

		// 2. Fetch GA4 Site-wide Organic daily (link_id = 0) & URL-level Organic daily.
		if ( '' !== $ga4_property ) {
			$ga4_site_rows = SWA_GA4_Client::run_organic_report( $token, $ga4_property, $start_date, $end_date, array( 'date' ), 1000 );
			if ( is_wp_error( $ga4_site_rows ) ) {
				$errors[] = $ga4_site_rows->get_error_message();
			} else {
				foreach ( $ga4_site_rows as $row ) {
					$date = $row['date'] ?? '';
					if ( '' === $date ) {
						continue;
					}
					$k = '0|' . $date;
					self::ensure_bucket( $daily_buckets, $k, $site_id, 0, $date );
					$daily_buckets[ $k ]['ga4_sessions']            = $row['sessions'];
					$daily_buckets[ $k ]['ga4_engaged_sessions']    = $row['engaged_sessions'];
					$daily_buckets[ $k ]['ga4_engagement_rate']     = $row['engagement_rate'];
					$daily_buckets[ $k ]['ga4_avg_engagement_time'] = $row['avg_engagement_time'];
					$daily_buckets[ $k ]['ga4_key_events']          = $row['key_events'];
					$daily_buckets[ $k ]['ga4_revenue']             = $row['revenue'];
				}
			}

			if ( ! empty( $path_map ) ) {
				$ga4_page_rows = SWA_GA4_Client::run_organic_report( $token, $ga4_property, $start_date, $end_date, array( 'pagePath', 'date' ), 25000 );
				if ( is_wp_error( $ga4_page_rows ) ) {
					$errors[] = $ga4_page_rows->get_error_message();
				} else {
					foreach ( $ga4_page_rows as $row ) {
						$page_path = $row['pagePath'] ?? '';
						$date      = $row['date'] ?? '';
						$path      = self::normalize_path( $page_path );
						if ( '' === $date || ! isset( $path_map[ $path ] ) ) {
							continue;
						}
						$link_id = $path_map[ $path ];
						$k       = $link_id . '|' . $date;
						self::ensure_bucket( $daily_buckets, $k, $site_id, $link_id, $date );
						$daily_buckets[ $k ]['ga4_sessions']            += $row['sessions'];
						$daily_buckets[ $k ]['ga4_engaged_sessions']    += $row['engaged_sessions'];
						$daily_buckets[ $k ]['ga4_engagement_rate']      = $row['engagement_rate'];
						$daily_buckets[ $k ]['ga4_avg_engagement_time']  = $row['avg_engagement_time'];
						$daily_buckets[ $k ]['ga4_key_events']          += $row['key_events'];
						$daily_buckets[ $k ]['ga4_revenue']             += $row['revenue'];
					}
				}
			}
		}

		// Persist to custom metrics table.
		foreach ( $daily_buckets as $bucket ) {
			SWA_DB::upsert_metric( $bucket );
		}

		// 3. Sync Top 2,000 Query-Page pairs for Search Query Intelligence (using half of $days as period_days, e.g., 28d).
		$period_days = max( 7, (int) floor( $days / 2 ) );
		$q_err       = self::sync_site_queries( $site_id, $token, $gsc_site_url, $path_map, $period_days );
		if ( is_wp_error( $q_err ) ) {
			$errors[] = $q_err->get_error_message();
		}

		// 4. Sync GA4 Device & Event Behavior breakdown for $period_days.
		if ( '' !== $ga4_property ) {
			self::sync_ga4_behavior( $site_id, $token, $ga4_property, $period_days );
		}

		// 5. Auto-generate/refresh P1-P4 Action Plan tasks (deduplicated).
		self::auto_generate_actions( $site_id, $period_days );

		$now = current_time( 'mysql' );
		update_post_meta( $site_id, '_swa_last_synced_at', $now );

		if ( ! empty( $links ) ) {
			global $wpdb;
			$wpdb->update(
				SWA_DB::links_table(),
				array( 'last_synced_at' => $now ),
				array( 'site_id' => $site_id ),
				array( '%s' ),
				array( '%d' )
			);
		}

		return array(
			'synced_rows' => count( $daily_buckets ),
			'links_count' => count( $links ),
			'last_synced' => $now,
			'warnings'    => $errors,
		);
	}

	/**
	 * Classify a landing page row into SEO Performance Groups A, B, C, D, E or Stable.
	 *
	 * @return array{code:string, label:string, reason:string}
	 */
	public static function classify_url( array $row ): array {
		$curr_clicks      = (int) $row['curr_clicks'];
		$curr_impressions = (int) $row['curr_impressions'];
		$curr_position    = (float) $row['curr_position'];
		$curr_sessions    = (int) $row['curr_sessions'];
		$curr_engaged     = (int) $row['curr_engaged_sessions'];
		$curr_key_events  = (int) $row['curr_key_events'];
		$curr_revenue     = (float) $row['curr_revenue'];

		$prev_clicks      = (int) $row['prev_clicks'];
		$prev_impressions = (int) $row['prev_impressions'];
		$prev_sessions    = (int) $row['prev_sessions'];

		$ctr             = $curr_impressions > 0 ? ( $curr_clicks / $curr_impressions ) * 100 : 0.0;
		$engagement_rate = $curr_sessions > 0 ? ( $curr_engaged / $curr_sessions ) * 100 : 0.0;

		$clicks_delta   = self::pct_change( $curr_clicks, $prev_clicks );
		$impr_delta     = self::pct_change( $curr_impressions, $prev_impressions );
		$sessions_delta = self::pct_change( $curr_sessions, $prev_sessions );

		// Group E: Không có hiệu suất.
		if ( $curr_impressions < 50 && $curr_clicks <= 2 && $curr_sessions <= 2 ) {
			return array(
				'code'   => 'E',
				'label'  => __( 'Nhóm E – Không hiệu suất', 'seo-web-analytics' ),
				'reason' => __( 'Impressions & traffic quá thấp — cần kiểm tra index, internal link & chất lượng nội dung.', 'seo-web-analytics' ),
			);
		}

		// Group C: Đang suy giảm.
		if (
			( $prev_clicks >= 10 && $clicks_delta <= -15.0 ) ||
			( $prev_sessions >= 10 && $sessions_delta <= -15.0 )
		) {
			return array(
				'code'   => 'C',
				'label'  => __( 'Nhóm C – Đang suy giảm', 'seo-web-analytics' ),
				'reason' => __( 'Clicks hoặc Organic Sessions giảm >= 15% so với kỳ trước — cần điều tra ranking/SERP.', 'seo-web-analytics' ),
			);
		}

		// Group A: Đang tăng trưởng.
		if ( $clicks_delta >= 10.0 && $impr_delta >= 5.0 && $sessions_delta >= 10.0 ) {
			return array(
				'code'   => 'A',
				'label'  => __( 'Nhóm A – Đang tăng trưởng', 'seo-web-analytics' ),
				'reason' => __( 'Clicks, Impressions và Organic Sessions cùng tăng trưởng tích cực.', 'seo-web-analytics' ),
			);
		}

		// Group B: Có tiềm năng (Impressions cao, vị trí 5-20, CTR thấp).
		if ( $curr_impressions >= 100 && $curr_position >= 5.0 && $curr_position <= 20.0 && $ctr < 2.5 ) {
			return array(
				'code'   => 'B',
				'label'  => __( 'Nhóm B – Có tiềm năng', 'seo-web-analytics' ),
				'reason' => __( 'Impressions cao ở vị trí 5–20 nhưng CTR thấp (< 2.5%) — cơ hội tối ưu Title/Meta.', 'seo-web-analytics' ),
			);
		}

		// Group D: Traffic kém chất lượng.
		if ( $curr_sessions >= 10 && $engagement_rate < 35.0 && 0 === $curr_key_events && $curr_revenue <= 0 ) {
			return array(
				'code'   => 'D',
				'label'  => __( 'Nhóm D – Traffic kém chất lượng', 'seo-web-analytics' ),
				'reason' => __( 'Có traffic nhưng Engagement Rate < 35% và chưa tạo Key Events.', 'seo-web-analytics' ),
			);
		}

		return array(
			'code'   => 'S',
			'label'  => __( 'Ổn định', 'seo-web-analytics' ),
			'reason' => __( 'Hiệu suất duy trì ổn định trong kỳ.', 'seo-web-analytics' ),
		);
	}

	/**
	 * Calculate percentage change between current and previous value.
	 */
	public static function pct_change( float $current, float $previous ): float {
		if ( $previous <= 0 ) {
			return $current > 0 ? 100.0 : 0.0;
		}
		return round( ( ( $current - $previous ) / $previous ) * 100, 1 );
	}

	/**
	 * Normalize URL or path into a clean lowercase path without trailing slash (except root '/').
	 */
	public static function normalize_path( string $url_or_path ): string {
		$url_or_path = trim( $url_or_path );
		if ( '' === $url_or_path ) {
			return '/';
		}

		if ( preg_match( '#^https?://#i', $url_or_path ) ) {
			$parsed = wp_parse_url( $url_or_path );
			$path   = $parsed['path'] ?? '/';
		} else {
			$path = strtok( $url_or_path, '?' ) ?: '/';
		}

		$path = '/' . ltrim( strtolower( $path ), '/' );
		if ( '/' !== $path ) {
			$path = rtrim( $path, '/' );
		}

		return $path;
	}

	/**
	 * Sync top 2,000 GSC Query-Page pairs for Current & Previous periods.
	 *
	 * @return int|WP_Error
	 */
	public static function sync_site_queries(
		int $site_id,
		string $token,
		string $gsc_site_url,
		array $path_map,
		int $period_days = 28
	) {
		if ( '' === $gsc_site_url ) {
			return 0;
		}

		$curr_end   = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
		$curr_start = gmdate( 'Y-m-d', strtotime( '-' . $period_days . ' days' ) );
		$prev_end   = gmdate( 'Y-m-d', strtotime( $curr_start . ' -1 day' ) );
		$prev_start = gmdate( 'Y-m-d', strtotime( $prev_end . ' -' . ( $period_days - 1 ) . ' days' ) );

		$curr_rows = SWA_GSC_Client::query( $token, $gsc_site_url, $curr_start, $curr_end, array( 'query', 'page' ), 2000 );
		if ( is_wp_error( $curr_rows ) ) {
			return $curr_rows;
		}

		$prev_rows = SWA_GSC_Client::query( $token, $gsc_site_url, $prev_start, $prev_end, array( 'query', 'page' ), 2000 );
		$prev_map  = array();
		if ( ! is_wp_error( $prev_rows ) ) {
			foreach ( $prev_rows as $r ) {
				$q = mb_strtolower( trim( (string) ( $r['keys'][0] ?? '' ) ) );
				$p = self::normalize_path( (string) ( $r['keys'][1] ?? '' ) );
				if ( '' === $q ) {
					continue;
				}
				$k = md5( $q ) . '|' . md5( $p );
				$prev_map[ $k ] = array(
					'clicks'      => (int) ( $r['clicks'] ?? 0 ),
					'impressions' => (int) ( $r['impressions'] ?? 0 ),
					'position'    => round( (float) ( $r['position'] ?? 0 ), 2 ),
				);
			}
		}

		$brand_keywords = self::get_brand_keywords( $site_id, $gsc_site_url );
		$merged         = array();

		foreach ( $curr_rows as $r ) {
			$query_raw = trim( (string) ( $r['keys'][0] ?? '' ) );
			$page_raw  = trim( (string) ( $r['keys'][1] ?? '' ) );
			if ( '' === $query_raw ) {
				continue;
			}

			$norm_path  = self::normalize_path( $page_raw );
			$query_hash = md5( mb_strtolower( $query_raw ) );
			$page_hash  = md5( $norm_path );
			$key        = $query_hash . '|' . $page_hash;

			$prev = $prev_map[ $key ] ?? array(
				'clicks'      => 0,
				'impressions' => 0,
				'position'    => 0.0,
			);

			$merged[ $key ] = array(
				'link_id'          => $path_map[ $norm_path ] ?? 0,
				'query'            => $query_raw,
				'query_hash'       => $query_hash,
				'page_url'         => $page_raw,
				'page_hash'        => $page_hash,
				'curr_clicks'      => (int) ( $r['clicks'] ?? 0 ),
				'curr_impressions' => (int) ( $r['impressions'] ?? 0 ),
				'curr_ctr'         => round( (float) ( $r['ctr'] ?? 0 ) * 100, 4 ),
				'curr_position'    => round( (float) ( $r['position'] ?? 0 ), 2 ),
				'prev_clicks'      => $prev['clicks'],
				'prev_impressions' => $prev['impressions'],
				'prev_position'    => $prev['position'],
				'intent'           => self::classify_intent( $query_raw, $brand_keywords ),
			);
		}

		SWA_DB::replace_site_queries( $site_id, $period_days, array_values( $merged ) );
		return count( $merged );
	}

	/**
	 * Build brand keywords list from _swa_brand_keywords meta and domain host.
	 */
	public static function get_brand_keywords( int $site_id, string $gsc_site_url = '' ): array {
		$list = array();
		$raw  = (string) get_post_meta( $site_id, '_swa_brand_keywords', true );
		if ( '' !== trim( $raw ) ) {
			foreach ( explode( ',', $raw ) as $kw ) {
				$kw = mb_strtolower( trim( $kw ) );
				if ( '' !== $kw ) {
					$list[] = $kw;
				}
			}
		}

		$domain_url = (string) get_post_meta( $site_id, '_swa_domain_url', true );
		$source     = $domain_url ?: $gsc_site_url;
		if ( 0 === strpos( $source, 'sc-domain:' ) ) {
			$host = substr( $source, 10 );
		} else {
			$host = (string) wp_parse_url( $source, PHP_URL_HOST );
		}

		if ( '' !== $host ) {
			$host = preg_replace( '/^www\./i', '', strtolower( $host ) );
			$root = explode( '.', $host )[0] ?? '';
			if ( strlen( $root ) >= 4 ) {
				$list[] = $root;
			}
		}

		return array_values( array_unique( $list ) );
	}

	/**
	 * Classify Search Intent: navigational, transactional, commercial, informational.
	 */
	public static function classify_intent( string $query, array $brand_keywords = array() ): string {
		$q = mb_strtolower( trim( $query ) );

		foreach ( $brand_keywords as $brand ) {
			if ( '' !== $brand && false !== mb_strpos( $q, $brand ) ) {
				return 'navigational';
			}
		}

		$transactional_terms = array(
			'book', 'booking', 'buy', 'price', 'cost', 'ticket', 'tickets', 'rent', 'rental', 'hire', 'reserve', 'deal', 'discount',
			'đặt', 'mua', 'giá', 'vé', 'thuê', 'bảng giá', 'khuyến mãi',
		);
		foreach ( $transactional_terms as $term ) {
			if ( preg_match( '/\b' . preg_quote( $term, '/' ) . '\b/u', $q ) ) {
				return 'transactional';
			}
		}

		$commercial_terms = array(
			'best', 'top', 'review', 'reviews', 'compare', 'vs', 'private', 'package', 'itinerary', 'tour', 'tours', 'charter', 'guide service',
			'tốt nhất', 'so sánh', 'đánh giá', 'riêng tư', 'trọn gói',
		);
		foreach ( $commercial_terms as $term ) {
			if ( preg_match( '/\b' . preg_quote( $term, '/' ) . '\b/u', $q ) ) {
				return 'commercial';
			}
		}

		return 'informational';
	}

	/**
	 * Return matching bucket tags for a query row (6 query buckets).
	 *
	 * @return string[]
	 */
	public static function get_query_buckets( array $row ): array {
		$pos          = (float) $row['curr_position'];
		$impr         = (int) $row['curr_impressions'];
		$ctr          = (float) $row['curr_ctr'];
		$curr_clicks  = (int) $row['curr_clicks'];
		$prev_clicks  = (int) $row['prev_clicks'];
		$clicks_delta = self::pct_change( $curr_clicks, $prev_clicks );

		$buckets = array();
		if ( $pos > 0 && $pos <= 3.0 ) {
			$buckets[] = 'top1_3';
		} elseif ( $pos > 3.0 && $pos <= 10.0 ) {
			$buckets[] = 'top4_10';
		} elseif ( $pos > 10.0 && $pos <= 20.0 ) {
			$buckets[] = 'top11_20';
		} elseif ( $pos > 20.0 && $pos <= 50.0 ) {
			$buckets[] = 'top21_50';
		}

		if ( $impr >= 100 && $ctr < 2.5 ) {
			$buckets[] = 'low_ctr';
		}

		if ( $prev_clicks >= 5 && $clicks_delta <= -20.0 ) {
			$buckets[] = 'dropped';
		}

		return $buckets;
	}

	/**
	 * Calculate smart priority score based on Search Intent, Impressions, and Position proximity.
	 */
	public static function calculate_priority_score( string $intent, int $impressions, float $position ): float {
		$intent_weights = array(
			'transactional' => 3.0,
			'commercial'    => 2.2,
			'navigational'  => 1.2,
			'informational' => 1.0,
		);
		$i_weight = $intent_weights[ $intent ] ?? 1.0;
		$pos_prox = $position > 0 ? max( 0.3, min( 2.0, 22.0 / max( 3.0, $position ) ) ) : 0.5;
		return round( log10( max( 10, $impressions ) ) * $i_weight * $pos_prox * 10, 1 );
	}

	/**
	 * Auto-synthesize P1-P4 SEO Action Plan tasks from Landing Pages & Queries (deduplicated).
	 */
	public static function auto_generate_actions( int $site_id = 0, int $days = 28 ): int {
		$end_date   = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
		$start_date = gmdate( 'Y-m-d', strtotime( '-' . $days . ' days' ) );
		$prev_end   = gmdate( 'Y-m-d', strtotime( $start_date . ' -1 day' ) );
		$prev_start = gmdate( 'Y-m-d', strtotime( $prev_end . ' -' . ( $days - 1 ) . ' days' ) );

		$links   = SWA_DB::get_links_performance( $site_id, $start_date, $end_date, $prev_start, $prev_end );
		$queries = SWA_DB::get_site_queries( $site_id, $days );

		// Build lookup map of existing actions by normalized key (plus URL-only fallback for URL-level tasks).
		$existing         = SWA_DB::get_actions( $site_id );
		$existing_map     = array();
		$existing_url_map = array();
		foreach ( $existing as $ex ) {
			$norm_u = '' !== $ex['target_url'] ? self::normalize_path( $ex['target_url'] ) : '';
			$k      = md5( strtolower( $ex['priority'] . '|' . $norm_u . '|' . trim( (string) $ex['target_query'] ) ) );
			$existing_map[ $k ] = $ex;
			if ( '' !== $norm_u ) {
				$uk = md5( strtolower( $ex['priority'] . '|' . $norm_u ) );
				if ( ! isset( $existing_url_map[ $uk ] ) ) {
					$existing_url_map[ $uk ] = $ex;
				}
			}
		}

		// Index queries by normalized page path and build cannibalization map BEFORE processing links.
		$queries_by_path = array();
		$query_pages     = array();
		foreach ( $queries as &$qr_ref ) {
			$qr_ref['priority_score'] = self::calculate_priority_score(
				(string) $qr_ref['intent'],
				(int) $qr_ref['curr_impressions'],
				(float) $qr_ref['curr_position']
			);
			$q_path = self::normalize_path( (string) $qr_ref['page_url'] );
			$queries_by_path[ $q_path ][]          = $qr_ref;
			$query_pages[ $qr_ref['query_hash'] ][] = $qr_ref;
		}
		unset( $qr_ref );

		usort( $queries, static fn( $a, $b ) => $b['priority_score'] <=> $a['priority_score'] );

		$created    = 0;
		$add_action = static function ( array $task, bool $match_by_url = false ) use ( &$created, &$existing_map, &$existing_url_map, $site_id ): bool {
			$norm_u = ! empty( $task['target_url'] ) ? self::normalize_path( $task['target_url'] ) : '';
			$key    = md5( strtolower( $task['priority'] . '|' . $norm_u . '|' . trim( (string) ( $task['target_query'] ?? '' ) ) ) );
			$ukey   = '' !== $norm_u ? md5( strtolower( $task['priority'] . '|' . $norm_u ) ) : '';

			$ex = $existing_map[ $key ] ?? ( ( $match_by_url && '' !== $ukey && isset( $existing_url_map[ $ukey ] ) ) ? $existing_url_map[ $ukey ] : null );

			if ( $ex ) {
				// Refresh concrete diagnosis/solution for untouched 'todo' tasks while keeping original baseline.
				if ( 'todo' === $ex['status'] ) {
					$task['id']            = (int) $ex['id'];
					$task['site_id']       = (int) $ex['site_id'];
					$task['status']        = 'todo';
					$task['baseline_json'] = $ex['baseline_json'] ?: ( $task['baseline_json'] ?? '' );
					SWA_DB::save_action( $task );
				}
				return false;
			}

			$existing_map[ $key ] = array( 'status' => 'todo', 'id' => 0 );
			$task['site_id']      = $task['site_id'] ?? $site_id;
			$task['status']       = 'todo';
			SWA_DB::save_action( $task );
			$created++;
			return true;
		};

		$counts = array(
			'p1_declining' => 0,
			'p2_ctr'       => 0,
			'p2_conv'      => 0,
			'p2_page2'     => 0,
			'p3_cannibal'  => 0,
			'p3_top10'     => 0,
			'p3_growth'    => 0,
			'p3_gap'       => 0,
			'p4_noperf'    => 0,
		);

		foreach ( $links as $row ) {
			$cls          = SWA_Sync::classify_url( $row );
			$clicks       = (int) $row['curr_clicks'];
			$prev_clicks  = (int) $row['prev_clicks'];
			$impr         = (int) $row['curr_impressions'];
			$pos          = round( (float) $row['curr_position'], 1 );
			$sessions     = (int) $row['curr_sessions'];
			$prev_sess    = (int) $row['prev_sessions'];
			$engaged      = (int) $row['curr_engaged_sessions'];
			$key_events   = (int) $row['curr_key_events'];
			$ctr          = $impr > 0 ? round( ( $clicks / $impr ) * 100, 2 ) : 0.0;
			$eng_rate     = $sessions > 0 ? round( ( $engaged / $sessions ) * 100, 1 ) : 0.0;
			$clicks_delta = self::pct_change( $clicks, $prev_clicks );
			$sess_delta   = self::pct_change( $sessions, $prev_sess );

			$baseline = wp_json_encode(
				array(
					'clicks'   => $clicks,
					'position' => $pos,
					'sessions' => $sessions,
				)
			);

			$link_path   = self::normalize_path( (string) $row['path'] );
			$url_queries = $queries_by_path[ $link_path ] ?? array();

			// P1: Critical - Trang mất traffic nghiêm trọng (tự động chỉ đích danh từ khóa tụt).
			if ( 'C' === $cls['code'] && $counts['p1_declining'] < 5 ) {
				$dropped_q = array_filter(
					$url_queries,
					static fn( $q ) => ( (int) $q['prev_clicks'] - (int) $q['curr_clicks'] ) > 0 || ( (float) $q['curr_position'] - (float) $q['prev_position'] ) >= 1.5
				);
				usort(
					$dropped_q,
					static fn( $a, $b ) => ( (int) $b['prev_clicks'] - (int) $b['curr_clicks'] ) <=> ( (int) $a['prev_clicks'] - (int) $a['curr_clicks'] )
				);
				$top_dropped     = array_slice( $dropped_q, 0, 3 );
				$dropped_details = array();
				$dropped_names   = array();
				foreach ( $top_dropped as $dq ) {
					$diff_c            = (int) $dq['curr_clicks'] - (int) $dq['prev_clicks'];
					$p_pos             = round( (float) $dq['prev_position'], 1 );
					$c_pos             = round( (float) $dq['curr_position'], 1 );
					$dropped_names[]   = $dq['query'];
					$dropped_details[] = "'{$dq['query']}' ({$diff_c} clicks, Pos {$p_pos} → {$c_pos})";
				}

				$q_summary  = ! empty( $dropped_details ) ? ' Từ khóa giảm mạnh: ' . implode( '; ', $dropped_details ) . '.' : '';
				$kw_action  = ! empty( $dropped_names )
					? 'Mở bài viết này trong WordPress, đưa chính xác các từ khóa đang tụt (' . implode( ', ', $dropped_names ) . ') vào thẻ H2 và 100 chữ đầu tiên; cập nhật giá/lịch trình mới nhất, thêm 2–3 Internal Link từ bài liên quan và bấm Request Indexing.'
					: 'Mở bài viết này trong WordPress, kiểm tra lại thẻ Title/H1, cập nhật nội dung & hình ảnh mới nhất rồi bấm Request Indexing trong GSC.';
				$prev_impr  = (int) $row['prev_impressions'];
				$cause_auto = ( $prev_impr > 0 && $impr < $prev_impr * 0.7 )
					? 'Lượng hiển thị (Impressions) giảm sâu — dấu hiệu rớt hạng trên diện rộng hoặc thay đổi nhu cầu tìm kiếm.'
					: 'Tụt hạng ở nhóm từ khóa mang lại click chính hoặc mất CTR trên SERP.';

				if ( $add_action(
					array(
						'site_id'            => (int) $row['site_id'],
						'priority'           => 'P1',
						'title'              => 'Suy giảm traffic nghiêm trọng: ' . $row['path'],
						'evidence'           => "Clicks: {$prev_clicks} → {$clicks} ({$clicks_delta}%), Org. Sessions: {$prev_sess} → {$sessions} ({$sess_delta}%), Pos: {$pos}.{$q_summary}",
						'target_url'         => $row['url'],
						'target_query'       => implode( ', ', $dropped_names ),
						'cause'              => $cause_auto,
						'solution'           => $kw_action,
						'expected_kpi'       => 'Phục hồi tối thiểu 80% lượng Clicks & Organic Sessions kỳ trước trong 14–28 ngày.',
						'measurement_method' => 'So sánh Clicks, Position và Organic Sessions tại cột Before → Nay sau 14 và 28 ngày kể từ ngày tối ưu.',
						'baseline_json'      => $baseline,
					),
					true
				) ) {
					$counts['p1_declining']++;
				}
			}

			// P2: High - Nhóm B (Impr cao, CTR thấp) hoặc Nhóm D (Traffic kém chất lượng / không chuyển đổi).
			if ( 'B' === $cls['code'] && $counts['p2_ctr'] < 4 ) {
				$impr_q = $url_queries;
				usort( $impr_q, static fn( $a, $b ) => (int) $b['curr_impressions'] <=> (int) $a['curr_impressions'] );
				$top_impr_q = array_slice( $impr_q, 0, 2 );
				$main_kw    = $top_impr_q[0]['query'] ?? '';
				$kw_hint    = ! empty( $top_impr_q )
					? ' Từ khóa nhiều hiển thị nhất: ' . implode( ', ', array_map( static fn( $x ) => "'{$x['query']}' ({$x['curr_impressions']} impr, Pos " . round( (float) $x['curr_position'], 1 ) . ')', $top_impr_q ) ) . '.'
					: '';
				$title_suggestion = '' !== $main_kw
					? "Đặt '{$main_kw}' ở đầu thẻ SEO Title, thêm con số/lợi ích (VD: 'Giá Tốt 2026', 'Đón Tận Nơi', 'Review Thực Tế') vào Title & Meta Description, đồng thời bật FAQ Schema."
					: 'Đặt từ khóa chính ở đầu thẻ SEO Title, thêm lợi ích/USP (giá tốt, hủy miễn phí, đón tận nơi) vào Meta Description và bật FAQ Schema.';

				if ( $add_action(
					array(
						'site_id'            => (int) $row['site_id'],
						'priority'           => 'P2',
						'title'              => 'Impressions cao nhưng CTR thấp: ' . $row['path'],
						'evidence'           => "Impressions: {$impr}, CTR: {$ctr}%, Vị trí TB: {$pos}, Clicks: {$clicks}.{$kw_hint}",
						'target_url'         => $row['url'],
						'target_query'       => $main_kw,
						'cause'              => 'Title và Meta Description chưa đủ nổi bật hoặc chưa khớp đúng từ khóa người dùng đang tìm kiếm nhiều nhất.',
						'solution'           => $title_suggestion,
						'expected_kpi'       => 'Tăng CTR lên >= 3.0% và đẩy vị trí trung bình vào Top 8.',
						'measurement_method' => 'Theo dõi CTR, Clicks và Average Position của URL trong Tab 02 sau 14–28 ngày.',
						'baseline_json'      => $baseline,
					),
					true
				) ) {
					$counts['p2_ctr']++;
				}
			} elseif ( 'D' === $cls['code'] && $counts['p2_conv'] < 4 ) {
				$has_comm = false;
				foreach ( $url_queries as $uq ) {
					if ( in_array( $uq['intent'], array( 'transactional', 'commercial' ), true ) ) {
						$has_comm = true;
						break;
					}
				}
				$conv_solution = $has_comm
					? 'Trang đang đón đúng khách có nhu cầu đặt/mua nhưng thiếu điểm chốt: đưa bảng giá tóm tắt, nút Đặt Tour & nút Chat WhatsApp nổi lên ngay màn hình đầu tiên (Above the fold), rút gọn đoạn mở bài xuống dưới 3 dòng.'
					: 'Trang đang đón khách tìm hiểu thông tin (Informational) nên thoát nhanh: chèn ngay khối "Tour gợi ý liên quan" + nút tư vấn WhatsApp ở sau đoạn 1 và giữa bài để dẫn khách sang trang đặt dịch vụ.';

				if ( $add_action(
					array(
						'site_id'            => (int) $row['site_id'],
						'priority'           => 'P2',
						'title'              => 'Landing page có traffic nhưng chuyển đổi/tương tác kém: ' . $row['path'],
						'evidence'           => "Org. Sessions: {$sessions}, Engagement Rate: {$eng_rate}%, Key Events: {$key_events}.",
						'target_url'         => $row['url'],
						'target_query'       => '',
						'cause'              => $has_comm
							? 'Khách có ý định mua nhưng thiếu bảng giá/CTA rõ ràng ở đầu trang.'
							: 'Khách tìm thông tin đọc xong rồi thoát vì thiếu khối điều hướng sang tour/dịch vụ liên quan.',
						'solution'           => $conv_solution,
						'expected_kpi'       => 'Nâng Engagement Rate >= 45% và phát sinh Key Events từ trang này.',
						'measurement_method' => 'Theo dõi Engagement Rate, Avg. Time & sự kiện WhatsApp/Form trên Tab 06 sau 14–28 ngày.',
						'baseline_json'      => $baseline,
					)
				) ) {
					$counts['p2_conv']++;
				}
			}

			// P3: Traffic Growth (Nhóm A) - Mở rộng Topic Cluster.
			if ( 'A' === $cls['code'] && $counts['p3_growth'] < 3 ) {
				if ( $add_action(
					array(
						'site_id'            => (int) $row['site_id'],
						'priority'           => 'P3',
						'title'              => 'Mở rộng Topic Cluster cho trang đang tăng trưởng: ' . $row['path'],
						'evidence'           => "Clicks: {$prev_clicks} → {$clicks} (+{$clicks_delta}%), Org. Sessions: {$prev_sess} → {$sessions} (+{$sess_delta}%).",
						'target_url'         => $row['url'],
						'target_query'       => '',
						'cause'              => 'Trang đang được Google đánh giá cao và tăng trưởng đều — cơ hội nhân rộng chủ đề.',
						'solution'           => 'Viết thêm 2–3 bài viết vệ tinh xoay quanh chủ đề này và đặt Internal Link trỏ về trang đích để củng cố Topic Cluster.',
						'expected_kpi'       => 'Duy trì đà tăng trưởng >= 20% và mở rộng thêm từ khóa Top 10.',
						'measurement_method' => 'Theo dõi tổng lượng Clicks & số từ khóa mới của cụm chủ đề trong Tab 02 & Tab 03 sau 28 ngày.',
						'baseline_json'      => $baseline,
					)
				) ) {
					$counts['p3_growth']++;
				}
			}

			// P4: Low - Nhóm E (Chưa có hiệu suất / Mở rộng Topical Authority).
			if ( 'E' === $cls['code'] && $counts['p4_noperf'] < 3 ) {
				if ( $add_action(
					array(
						'site_id'            => (int) $row['site_id'],
						'priority'           => 'P4',
						'title'              => 'Mở rộng nội dung & độ phủ từ khóa cho trang hiệu suất thấp: ' . $row['path'],
						'evidence'           => "Impressions: {$impr}, Clicks: {$clicks}, Org. Sessions: {$sessions}.",
						'target_url'         => $row['url'],
						'target_query'       => '',
						'cause'              => 'Trang mới, thiếu liên kết nội bộ (Internal Link) hoặc chủ đề chưa đủ chiều sâu (Topical Authority).',
						'solution'           => 'Bổ sung bài viết vệ tinh trong Content Cluster trỏ internal link về trang này; mở rộng nội dung giải đáp câu hỏi người dùng.',
						'expected_kpi'       => 'Đạt >= 200 Impressions/tháng và bắt đầu có thứ hạng Top 20.',
						'measurement_method' => 'Kiểm tra Impressions và số lượng Query mới phát sinh trong Tab 03 sau 28–60 ngày.',
						'baseline_json'      => $baseline,
					)
				) ) {
					$counts['p4_noperf']++;
				}
			}
		}

		// Sort queries by smart priority score (already computed above).
		usort( $queries, static fn( $a, $b ) => $b['priority_score'] <=> $a['priority_score'] );

		foreach ( $queries as $qr ) {
			$buckets     = self::get_query_buckets( $qr );
			$impr        = (int) $qr['curr_impressions'];
			$clicks      = (int) $qr['curr_clicks'];
			$pos         = round( (float) $qr['curr_position'], 1 );
			$score       = $qr['priority_score'];
			$is_cannibal = isset( $query_pages[ $qr['query_hash'] ] ) && count( $query_pages[ $qr['query_hash'] ] ) >= 2;
			$baseline    = wp_json_encode(
				array(
					'clicks'   => $clicks,
					'position' => $pos,
				)
			);

			// P2: Từ khóa vị trí 11-20.
			if ( in_array( 'top11_20', $buckets, true ) && $impr >= 50 && $counts['p2_page2'] < 4 ) {
				if ( $add_action(
					array(
						'site_id'            => (int) $qr['site_id'],
						'priority'           => 'P2',
						'title'              => "Đẩy từ khóa Trang 2 lên Top 10: '{$qr['query']}'",
						'evidence'           => "Điểm ưu tiên: {$score} · Vị trí TB: {$pos}, Impressions: {$impr}, Clicks: {$clicks}.",
						'target_url'         => $qr['page_url'],
						'target_query'       => $qr['query'],
						'cause'              => 'Nội dung chưa phủ đủ ngữ cảnh (semantic) của từ khóa hoặc thiếu internal link anchor text liên quan.',
						'solution'           => 'Cập nhật thêm section chuyên sâu chứa từ khóa mục tiêu, tối ưu Heading H2/H3 và trỏ thêm 3–5 internal link từ các bài liên quan.',
						'expected_kpi'       => 'Đẩy vị trí từ khóa từ ' . $pos . ' vào Top 1–10 trong 28 ngày.',
						'measurement_method' => 'Kiểm tra Position & Clicks của từ khóa trong Tab 03 sau 14 và 28 ngày.',
						'baseline_json'      => $baseline,
					)
				) ) {
					$counts['p2_page2']++;
				}
			}

			// P3: Medium - Xung đột từ khóa (Cannibalization) — chỉ đích danh URL chính & URL phụ gây nhiễu.
			if ( $is_cannibal && $counts['p3_cannibal'] < 4 ) {
				$competing = $query_pages[ $qr['query_hash'] ];
				usort(
					$competing,
					static function ( $a, $b ) {
						if ( (int) $b['curr_clicks'] !== (int) $a['curr_clicks'] ) {
							return (int) $b['curr_clicks'] <=> (int) $a['curr_clicks'];
						}
						return (float) $a['curr_position'] <=> (float) $b['curr_position'];
					}
				);
				$winner      = $competing[0];
				$losers      = array_slice( $competing, 1 );
				$winner_path = self::normalize_path( (string) $winner['page_url'] );
				$loser_paths = array_map( static fn( $l ) => self::normalize_path( (string) $l['page_url'] ) . ' (Pos ' . round( (float) $l['curr_position'], 1 ) . ')', $losers );
				$cnt         = count( $competing );

				if ( $add_action(
					array(
						'site_id'            => (int) $qr['site_id'],
						'priority'           => 'P3',
						'title'              => "Xử lý xung đột từ khóa: '{$qr['query']}'",
						'evidence'           => "Điểm ưu tiên: {$score} · {$cnt} URL cạnh tranh. Trang mạnh nhất: {$winner_path} (Pos " . round( (float) $winner['curr_position'], 1 ) . ", {$winner['curr_clicks']} clicks) vs Trang phụ: " . implode( ', ', $loser_paths ) . '.',
						'target_url'         => $winner['page_url'],
						'target_query'       => $qr['query'],
						'cause'              => 'Nhiều trang trùng lặp Search Intent khiến Google phân tán sức mạnh xếp hạng.',
						'solution'           => "Giữ '{$winner_path}' làm trang chính. Mở các trang phụ (" . implode( ', ', $loser_paths ) . "), chèn Internal Link dùng anchor text '{$qr['query']}' trỏ về '{$winner_path}' và bỏ từ khóa này khỏi H1/Title của trang phụ.",
						'expected_kpi'       => "Tập trung toàn bộ thứ hạng về '{$winner_path}' và đẩy vào Top 3–5.",
						'measurement_method' => 'Kiểm tra cảnh báo Trùng từ khóa tại Tab 03 & Tab 04 sau 28 ngày.',
						'baseline_json'      => $baseline,
					)
				) ) {
					$counts['p3_cannibal']++;
				}
			}

			// P3: Top 4-10 đẩy lên Top 3.
			if ( in_array( 'top4_10', $buckets, true ) && $impr >= 50 && $counts['p3_top10'] < 4 ) {
				if ( $add_action(
					array(
						'site_id'            => (int) $qr['site_id'],
						'priority'           => 'P3',
						'title'              => "Mở rộng Content Cluster & đẩy Top 3: '{$qr['query']}'",
						'evidence'           => "Điểm ưu tiên: {$score} · Vị trí TB: {$pos} (Top 4–10), Impressions: {$impr}, Clicks: {$clicks}.",
						'target_url'         => $qr['page_url'],
						'target_query'       => $qr['query'],
						'cause'              => 'Đã có uy tín trên trang 1 nhưng cần củng cố Content Cluster và trải nghiệm UX để bứt phá lên Top 1–3.',
						'solution'           => 'Cập nhật nội dung mới nhất (năm/giá/lịch trình), tối ưu tốc độ/UX trên mobile và thêm liên kết từ cụm chủ đề liên quan.',
						'expected_kpi'       => 'Đẩy vị trí lên Top 1–3 và tăng tối thiểu 25% Clicks.',
						'measurement_method' => 'So sánh Position & Clicks của từ khóa trong Tab 03 và Before → Nay tại Tab 05.',
						'baseline_json'      => $baseline,
					)
				) ) {
					$counts['p3_top10']++;
				}
			}

			// P3: Content Gap (Query >= 50 impressions nhưng ranking > 20 hoặc trỏ về trang chủ /).
			$q_path = self::normalize_path( (string) $qr['page_url'] );
			if ( $impr >= 50 && ( $pos > 20.0 || ( '/' === $q_path && 'navigational' !== $qr['intent'] && $pos > 10.0 ) ) && $counts['p3_gap'] < 4 ) {
				if ( $add_action(
					array(
						'site_id'            => (int) $qr['site_id'],
						'priority'           => 'P3',
						'title'              => "Bổ sung bài viết chuyên biệt (Content Gap): '{$qr['query']}'",
						'evidence'           => "Điểm ưu tiên: {$score} · Impressions: {$impr}, Vị trí TB: {$pos} trên URL {$q_path}.",
						'target_url'         => $qr['page_url'],
						'target_query'       => $qr['query'],
						'cause'              => 'Website chưa có trang landing page đáp ứng đúng Search Intent của từ khóa này nên Google xếp hạng sâu hoặc trỏ về trang chung.',
						'solution'           => 'Xây dựng bài viết / landing page mới chuyên sâu cho từ khóa này và liên kết nội bộ từ trang chủ hoặc bài liên quan.',
						'expected_kpi'       => 'URL mới được index và lọt Top 10–15 trong 28–45 ngày.',
						'measurement_method' => 'Kiểm tra URL mới xuất hiện cho query này trong Tab 03 & Tab 04 sau 28 ngày.',
						'baseline_json'      => $baseline,
					)
				) ) {
					$counts['p3_gap']++;
				}
			}
		}

		return $created;
	}

	/**
	 * Sync GA4 Device & Event Behavior breakdown for a site and period_days.
	 */
	public static function sync_ga4_behavior( int $site_id, string $token, string $ga4_property, int $period_days = 28 ): void {
		$end_date   = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
		$start_date = gmdate( 'Y-m-d', strtotime( '-' . $period_days . ' days' ) );

		$devices     = SWA_GA4_Client::run_organic_report( $token, $ga4_property, $start_date, $end_date, array( 'deviceCategory' ), 20 );
		$events      = SWA_GA4_Client::run_organic_events_report( $token, $ga4_property, $start_date, $end_date, 100 );
		$ai_referral = SWA_GA4_Client::run_ai_referral_report( $token, $ga4_property, $start_date, $end_date );

		$payload = array(
			'devices' => is_wp_error( $devices ) ? array() : $devices,
			'events'  => is_wp_error( $events ) ? array() : $events,
		);

		update_post_meta( $site_id, '_swa_ga4_behavior_' . $period_days, wp_json_encode( $payload ) );
		update_post_meta( $site_id, '_swa_ga4_ai_referral_' . $period_days, wp_json_encode( is_wp_error( $ai_referral ) ? array() : $ai_referral ) );
	}

	/**
	 * Auto-discover top landing page URLs from GSC and GA4 when no URLs are tracked yet.
	 */
	private static function auto_discover_links(
		int $site_id,
		string $token,
		string $gsc_site_url,
		string $ga4_property,
		string $start_date,
		string $end_date,
		int $limit = 150
	): void {
		$base_domain = (string) get_post_meta( $site_id, '_swa_domain_url', true );
		if ( '' === $base_domain && 0 === strpos( $gsc_site_url, 'http' ) ) {
			$base_domain = $gsc_site_url;
		} elseif ( '' === $base_domain && 0 === strpos( $gsc_site_url, 'sc-domain:' ) ) {
			$base_domain = 'https://' . substr( $gsc_site_url, 10 );
		}

		$discovered = array();

		if ( '' !== $gsc_site_url ) {
			$gsc_pages = SWA_GSC_Client::query( $token, $gsc_site_url, $start_date, $end_date, array( 'page' ), $limit );
			if ( ! is_wp_error( $gsc_pages ) ) {
				foreach ( $gsc_pages as $row ) {
					$url = $row['keys'][0] ?? '';
					if ( '' !== $url && ! self::is_ignored_path( $url ) ) {
						$discovered[] = $url;
					}
				}
			}
		}

		if ( '' !== $ga4_property ) {
			$ga4_pages = SWA_GA4_Client::run_organic_report( $token, $ga4_property, $start_date, $end_date, array( 'pagePath' ), $limit );
			if ( ! is_wp_error( $ga4_pages ) ) {
				foreach ( $ga4_pages as $row ) {
					$path = $row['pagePath'] ?? '';
					if ( '' !== $path && ! self::is_ignored_path( $path ) ) {
						$discovered[] = $path;
					}
				}
			}
		}

		if ( ! empty( $discovered ) ) {
			SWA_DB::sync_site_links( $site_id, $discovered, $base_domain );
		}
	}

	/**
	 * Skip WordPress internal/system paths during auto-discovery.
	 */
	private static function is_ignored_path( string $url_or_path ): bool {
		$path = self::normalize_path( $url_or_path );
		foreach ( array( '/wp-admin', '/wp-login', '/wp-json', '/wp-content' ) as $prefix ) {
			if ( 0 === strpos( $path, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Ensure bucket exists in array.
	 */
	private static function ensure_bucket( array &$buckets, string $key, int $site_id, int $link_id, string $date ): void {
		if ( ! isset( $buckets[ $key ] ) ) {
			$buckets[ $key ] = array(
				'site_id'                 => $site_id,
				'link_id'                 => $link_id,
				'metric_date'             => $date,
				'gsc_clicks'              => 0,
				'gsc_impressions'         => 0,
				'gsc_ctr'                 => 0.0,
				'gsc_position'            => 0.0,
				'ga4_sessions'            => 0,
				'ga4_engaged_sessions'    => 0,
				'ga4_engagement_rate'     => 0.0,
				'ga4_avg_engagement_time' => 0.0,
				'ga4_key_events'          => 0,
				'ga4_revenue'             => 0.0,
			);
		}
	}
}
