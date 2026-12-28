<?php
/**
 * Growth Roadmap (30-60-90 Day SEO & GEO Growth Plan).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWA_Roadmap {

	/**
	 * Build complete 30-60-90 day Growth Roadmap data for a site.
	 */
	public static function build_roadmap( int $site_id, int $days = 28, array $kpis = array(), array $landing_pages = array() ): array {
		if ( $site_id <= 0 ) {
			return array();
		}

		// 1. Current Baseline from passed KPIs/Landing Pages or DB fallback.
		if ( empty( $kpis ) ) {
			$end_date   = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
			$start_date = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );
			$kpis       = SWA_DB::get_overview_kpis( $site_id, $start_date, $end_date );
		}

		$top10 = 0;
		if ( ! empty( $landing_pages ) ) {
			foreach ( $landing_pages as $lp ) {
				$pos = (float) ( $lp['position'] ?? 0 );
				if ( $pos > 0 && $pos <= 10 ) {
					++$top10;
				}
			}
		} else {
			$end_date   = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
			$start_date = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );
			$prev_end   = gmdate( 'Y-m-d', strtotime( $start_date . ' -1 day' ) );
			$prev_start = gmdate( 'Y-m-d', strtotime( $prev_end . ' -' . ( $days - 1 ) . ' days' ) );
			$links      = SWA_DB::get_links_performance( $site_id, $start_date, $end_date, $prev_start, $prev_end );
			foreach ( $links as $lk ) {
				$pos = (float) ( $lk['curr_position'] ?? 0 );
				if ( $pos > 0 && $pos <= 10 ) {
					++$top10;
				}
			}
		}

		$geo_vis = json_decode( (string) get_post_meta( $site_id, '_swa_geo_visibility', true ), true );
		$ai_cite = is_array( $geo_vis ) && isset( $geo_vis['cited_rate'] ) ? (float) $geo_vis['cited_rate'] : 0.0;

		$baseline = array(
			'clicks'     => (int) ( $kpis['clicks'] ?? 0 ),
			'sessions'   => (int) ( $kpis['sessions'] ?? 0 ),
			'key_events' => (int) ( $kpis['key_events'] ?? 0 ),
			'top10_urls' => $top10,
			'ai_cite'    => $ai_cite,
		);

		// 2. Saved or default 30-60-90 day KPI targets.
		$saved_targets = json_decode( (string) get_post_meta( $site_id, '_swa_growth_targets', true ), true );
		$defaults      = self::default_targets( $baseline );
		$targets       = is_array( $saved_targets ) && ! empty( $saved_targets['d30'] ) ? $saved_targets : $defaults;

		// 3. Classify all Action Plan tasks into 3 Horizons (0-30, 31-60, 61-90 days).
		$actions = SWA_DB::get_actions( $site_id );
		$stages  = array(
			'd30' => array(
				'key'      => 'd30',
				'title'    => 'Giai đoạn 1 (0–30 ngày): Nền tảng kỹ thuật & Quick Wins',
				'subtitle' => 'Xử lý lỗi Crawlability/Technical, tối ưu Low CTR, đẩy từ khóa Top 11–20 và sửa các URL suy giảm mạnh (P1).',
				'tasks'    => array(),
				'total'    => 0,
				'done'     => 0,
				'in_prog'  => 0,
				'pct_done' => 0,
			),
			'd60' => array(
				'key'      => 'd60',
				'title'    => 'Giai đoạn 2 (31–60 ngày): Mở rộng Nội dung & Chuyển đổi',
				'subtitle' => 'Bổ sung Information Gain, Entity Schema, tối ưu Conversion Gap (CTA/Booking) và lấp đầy Content Gap.',
				'tasks'    => array(),
				'total'    => 0,
				'done'     => 0,
				'in_prog'  => 0,
				'pct_done' => 0,
			),
			'd90' => array(
				'key'      => 'd90',
				'title'    => 'Giai đoạn 3 (61–90 ngày): Scale Authority & AI Search Dominance',
				'subtitle' => 'Mở rộng Topic Cluster & Pillar Pages, tăng Brand Authority & Citations trên ChatGPT/Perplexity/Gemini.',
				'tasks'    => array(),
				'total'    => 0,
				'done'     => 0,
				'in_prog'  => 0,
				'pct_done' => 0,
			),
		);

		foreach ( $actions as $act ) {
			$stage_key = self::classify_action_stage( $act );
			$stages[ $stage_key ]['tasks'][] = $act;
			++$stages[ $stage_key ]['total'];
			if ( 'done' === $act['status'] || 'closed' === $act['status'] ) {
				++$stages[ $stage_key ]['done'];
			} elseif ( 'in_progress' === $act['status'] || 'rework' === $act['status'] ) {
				++$stages[ $stage_key ]['in_prog'];
			}
		}

		$overall_total = 0;
		$overall_done  = 0;
		foreach ( $stages as $k => $st ) {
			$stages[ $k ]['pct_done'] = $st['total'] > 0 ? (int) round( ( $st['done'] / $st['total'] ) * 100 ) : 0;
			$overall_total           += $st['total'];
			$overall_done            += $st['done'];
		}

		$ai_brief = json_decode( (string) get_post_meta( $site_id, '_swa_growth_ai_brief', true ), true );

		return array(
			'baseline'      => $baseline,
			'targets'       => $targets,
			'stages'        => array_values( $stages ),
			'overall_total' => $overall_total,
			'overall_done'  => $overall_done,
			'overall_pct'   => $overall_total > 0 ? (int) round( ( $overall_done / $overall_total ) * 100 ) : 0,
			'ai_brief'      => is_array( $ai_brief ) ? $ai_brief : null,
		);
	}

	/**
	 * Compute smart default 30-60-90 day KPI targets from current baseline.
	 */
	public static function default_targets( array $b ): array {
		$calc = static function ( int $val, float $pct, int $min_add ): int {
			return max( $val + $min_add, (int) round( $val * ( 1 + $pct ) ) );
		};

		return array(
			'd30' => array(
				'clicks'     => $calc( (int) $b['clicks'], 0.15, 20 ),
				'sessions'   => $calc( (int) $b['sessions'], 0.15, 20 ),
				'key_events' => $calc( (int) $b['key_events'], 0.20, 2 ),
				'top10_urls' => (int) $b['top10_urls'] + 3,
				'ai_cite'    => min( 100, round( (float) $b['ai_cite'] + 10, 1 ) ),
			),
			'd60' => array(
				'clicks'     => $calc( (int) $b['clicks'], 0.35, 50 ),
				'sessions'   => $calc( (int) $b['sessions'], 0.35, 50 ),
				'key_events' => $calc( (int) $b['key_events'], 0.45, 5 ),
				'top10_urls' => (int) $b['top10_urls'] + 7,
				'ai_cite'    => min( 100, round( (float) $b['ai_cite'] + 20, 1 ) ),
			),
			'd90' => array(
				'clicks'     => $calc( (int) $b['clicks'], 0.60, 100 ),
				'sessions'   => $calc( (int) $b['sessions'], 0.60, 100 ),
				'key_events' => $calc( (int) $b['key_events'], 0.80, 10 ),
				'top10_urls' => (int) $b['top10_urls'] + 12,
				'ai_cite'    => min( 100, round( (float) $b['ai_cite'] + 35, 1 ) ),
			),
		);
	}

	/**
	 * Map an action plan task into d30, d60, or d90 horizon.
	 */
	private static function classify_action_stage( array $act ): string {
		$prio  = strtoupper( (string) ( $act['priority'] ?? 'P2' ) );
		$title = mb_strtolower( (string) ( $act['title'] ?? '' ) );

		if ( 'P1' === $prio || false !== mb_strpos( $title, 'ctr' ) || false !== mb_strpos( $title, 'http' ) || false !== mb_strpos( $title, 'robots' ) || false !== mb_strpos( $title, 'page 2' ) || false !== mb_strpos( $title, 'noindex' ) ) {
			return 'd30';
		}
		if ( 'P2' === $prio ) {
			return 'd60';
		}
		return 'd90';
	}

	/**
	 * Save customized 30-60-90 day KPI targets for a site.
	 */
	public static function save_targets( int $site_id, array $raw ): array {
		$clean = array();
		foreach ( array( 'd30', 'd60', 'd90' ) as $stage ) {
			$src             = is_array( $raw[ $stage ] ?? null ) ? $raw[ $stage ] : array();
			$clean[ $stage ] = array(
				'clicks'     => max( 0, (int) ( $src['clicks'] ?? 0 ) ),
				'sessions'   => max( 0, (int) ( $src['sessions'] ?? 0 ) ),
				'key_events' => max( 0, (int) ( $src['key_events'] ?? 0 ) ),
				'top10_urls' => max( 0, (int) ( $src['top10_urls'] ?? 0 ) ),
				'ai_cite'    => max( 0, min( 100, round( (float) ( $src['ai_cite'] ?? 0 ), 1 ) ) ),
			);
		}
		update_post_meta( $site_id, '_swa_growth_targets', wp_slash( wp_json_encode( $clean ) ) );
		return $clean;
	}

	/**
	 * Generate AI Strategic Brief for the 30-60-90 day Growth Roadmap using Gemini.
	 */
	public static function generate_ai_strategy( int $site_id, int $days = 28 ) {
		$gemini_key = trim( (string) get_option( 'swa_gemini_api_key', '' ) );
		if ( '' === $gemini_key ) {
			return new WP_Error( 'swa_no_gemini', __( 'Chưa cấu hình Google Gemini API Key trong Settings.', 'seo-web-analytics' ) );
		}

		$roadmap  = self::build_roadmap( $site_id, $days );
		$domain   = (string) get_post_meta( $site_id, '_swa_domain_url', true );
		$b        = $roadmap['baseline'] ?? array();
		$t        = $roadmap['targets']['d90'] ?? array();
		$st_lines = array();
		foreach ( $roadmap['stages'] ?? array() as $st ) {
			$titles     = array_slice( array_map( static fn( $tk ) => $tk['title'], $st['tasks'] ), 0, 5 );
			$st_lines[] = $st['title'] . ' (' . $st['total'] . ' tasks): ' . ( ! empty( $titles ) ? implode( '; ', $titles ) : 'Chưa có task' );
		}

		$prompt = "You are a Senior SEO & GEO Growth Director.\n"
			. "Create a concise, executive 30-60-90 Day SEO & AI Search Growth Strategy in VIETNAMESE for: {$domain}\n"
			. 'Current Baseline (28d): ' . wp_json_encode( $b ) . "\n"
			. '90-Day Target: ' . wp_json_encode( $t ) . "\n"
			. "Planned Initiatives:\n" . implode( "\n", $st_lines ) . "\n\n"
			. "Return ONLY valid JSON with these exact keys (all values in Vietnamese):\n"
			. "{\n"
			. "  \"executive_summary\": \"2-3 sentences summarizing the biggest growth opportunity\",\n"
			. "  \"d30_focus\": \"Key focus & expected quick win in days 1-30\",\n"
			. "  \"d60_focus\": \"Key focus for content & conversion in days 31-60\",\n"
			. "  \"d90_focus\": \"Key focus for authority & AI search scaling in days 61-90\",\n"
			. "  \"biggest_lever\": \"The #1 highest-ROI action to prioritize first\",\n"
			. "  \"risk_to_watch\": \"Main SEO/GEO risk to monitor during execution\"\n"
			. '}';

		$endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent?key=' . rawurlencode( $gemini_key );
		$api_resp = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 30,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'contents'         => array( array( 'parts' => array( array( 'text' => $prompt ) ) ) ),
						'generationConfig' => array( 'responseMimeType' => 'application/json' ),
					)
				),
			)
		);

		if ( is_wp_error( $api_resp ) ) {
			return $api_resp;
		}
		$code = (int) wp_remote_retrieve_response_code( $api_resp );
		$body = json_decode( wp_remote_retrieve_body( $api_resp ), true );
		if ( 200 !== $code ) {
			return new WP_Error( 'swa_gemini_roadmap_err', $body['error']['message'] ?? "Gemini HTTP {$code}" );
		}

		$raw_txt = (string) ( $body['candidates'][0]['content']['parts'][0]['text'] ?? '' );
		$parsed  = json_decode( $raw_txt, true );
		if ( ! is_array( $parsed ) || empty( $parsed['executive_summary'] ) ) {
			return new WP_Error( 'swa_gemini_roadmap_parse', __( 'AI trả về định dạng chưa hợp lệ, vui lòng thử lại.', 'seo-web-analytics' ) );
		}

		$parsed['generated_at'] = current_time( 'mysql' );
		update_post_meta( $site_id, '_swa_growth_ai_brief', wp_slash( wp_json_encode( $parsed, JSON_UNESCAPED_UNICODE ) ) );

		return $parsed;
	}
}
