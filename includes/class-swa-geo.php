<?php
/**
 * AI Search & GEO Intelligence Analyzer (Phase 1):
 * - AI Crawlability (GPTBot, OAI-SearchBot, ClaudeBot, PerplexityBot, Google-Extended, CCBot)
 * - /llms.txt Readiness Check
 * - GEO Content Optimization Score (0-100) per URL + Auto-push GEO Action Tasks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWA_GEO {

	/**
	 * Run GEO Audit in batches (e.g. 10 URLs per AJAX call) to scan 100% of tracked URLs without timeout.
	 */
	public static function audit_site_batch( int $site_id, int $offset = 0, int $batch_size = 10 ): array {
		$links = SWA_DB::get_site_links( $site_id );
		$total = count( $links );

		if ( 0 === $offset ) {
			$domain_url   = (string) get_post_meta( $site_id, '_swa_domain_url', true );
			$gsc_site_url = (string) get_post_meta( $site_id, '_swa_gsc_site_url', true );
			if ( '' === $domain_url && 0 === strpos( $gsc_site_url, 'http' ) ) {
				$domain_url = $gsc_site_url;
			} elseif ( '' === $domain_url && 0 === strpos( $gsc_site_url, 'sc-domain:' ) ) {
				$domain_url = 'https://' . substr( $gsc_site_url, 10 );
			}
			$base = rtrim( $domain_url, '/' );

			$result = array(
				'audited_at' => current_time( 'mysql' ),
				'avg_score'  => 0,
				'ai_bots'    => '' !== $base ? self::check_ai_bots( $base ) : array(),
				'llms_txt'   => '' !== $base ? self::check_llms_txt( $base ) : array( 'status' => 0, 'exists' => false, 'length' => 0 ),
				'urls'       => array(),
			);
		} else {
			$raw    = get_post_meta( $site_id, '_swa_geo_audit', true );
			$result = is_string( $raw ) ? json_decode( $raw, true ) : array();
			if ( ! is_array( $result ) ) {
				$result = array( 'urls' => array() );
			}
		}

		$slice = array_slice( $links, $offset, $batch_size );
		foreach ( $slice as $link ) {
			$result['urls'][] = self::audit_url_geo( (string) $link->url, (string) $link->path );
		}

		$score_sum = 0;
		foreach ( $result['urls'] as $u ) {
			$score_sum += (int) ( $u['geo_score'] ?? 0 );
		}
		$result['avg_score']  = ! empty( $result['urls'] ) ? (int) round( $score_sum / count( $result['urls'] ) ) : 0;
		$result['audited_at'] = current_time( 'mysql' );

		update_post_meta( $site_id, '_swa_geo_audit', wp_slash( wp_json_encode( $result, JSON_UNESCAPED_UNICODE ) ) );

		$processed = min( $total, $offset + count( $slice ) );
		$done      = ( $processed >= $total ) || empty( $slice );

		if ( $done ) {
			self::sync_geo_actions( $site_id, $result );
		}

		return array(
			'processed' => $processed,
			'total'     => $total,
			'done'      => $done,
			'avg_score' => $result['avg_score'],
		);
	}

	/**
	 * GEO Phase 2: Check AI Search Visibility, Citations & Brand Authority for target prompts.
	 *
	 * @return array|WP_Error
	 */
	public static function run_visibility_check( int $site_id, array $prompts ) {
		$gemini_key     = trim( (string) get_option( 'swa_gemini_api_key', '' ) );
		$perplexity_key = trim( (string) get_option( 'swa_perplexity_api_key', '' ) );

		if ( '' === $gemini_key && '' === $perplexity_key ) {
			return new WP_Error( 'swa_no_ai_key', __( 'Vui lòng nhập Gemini API Key (hoặc Perplexity API Key) trong SEO Analytics → Settings.', 'seo-web-analytics' ) );
		}

		$clean_prompts = array_values( array_filter( array_map( 'trim', $prompts ) ) );
		$clean_prompts = array_slice( $clean_prompts, 0, 15 ); // Safety cap per run.
		update_post_meta( $site_id, '_swa_geo_prompts', wp_slash( wp_json_encode( $clean_prompts, JSON_UNESCAPED_UNICODE ) ) );

		if ( empty( $clean_prompts ) ) {
			return new WP_Error( 'swa_no_prompts', __( 'Vui lòng nhập ít nhất 1 Prompt mục tiêu.', 'seo-web-analytics' ) );
		}

		$domain_url   = (string) get_post_meta( $site_id, '_swa_domain_url', true );
		$gsc_site_url = (string) get_post_meta( $site_id, '_swa_gsc_site_url', true );
		$brand_kws    = SWA_Sync::get_brand_keywords( $site_id, $gsc_site_url );
		$our_host     = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( $domain_url ?: $gsc_site_url, PHP_URL_HOST ) ) );

		$results        = array();
		$mention_count  = 0;
		$cited_count    = 0;
		$domain_tally   = array();

		$last_req_ts = 0.0;
		foreach ( $clean_prompts as $idx => $prompt ) {
			if ( $idx > 0 && '' !== $gemini_key && $last_req_ts > 0.0 ) {
				$elapsed_us = (int) round( ( microtime( true ) - $last_req_ts ) * 1000000 );
				$wait_us    = 4000000 - $elapsed_us; // Cap at <= 15 RPM (1 req / 4s) for Free Tier.
				if ( $wait_us > 0 ) {
					usleep( $wait_us );
				}
			}
			$last_req_ts = microtime( true );
			$engine_res  = '' !== $gemini_key
				? self::query_gemini_grounded( $gemini_key, $prompt )
				: self::query_perplexity( $perplexity_key, $prompt );

			if ( is_wp_error( $engine_res ) && '' !== $gemini_key && '' !== $perplexity_key ) {
				$engine_res = self::query_perplexity( $perplexity_key, $prompt );
			}

			if ( is_wp_error( $engine_res ) ) {
				$err_code  = $engine_res->get_error_code();
				$err_msg   = $engine_res->get_error_message();
				$results[] = array(
					'prompt'          => $prompt,
					'engine'          => '' !== $gemini_key ? 'Gemini' : 'Perplexity',
					'error'           => $err_msg,
					'brand_mentioned' => false,
					'domain_cited'    => false,
					'citations'       => array(),
					'excerpt'         => '',
				);
				if ( in_array( $err_code, array( 'swa_gemini_quota', 'swa_gemini_auth' ), true ) || preg_match( '/quota|rate[\s-]?limit|exceeded/i', $err_msg ) ) {
					break;
				}
				continue;
			}

			$text_lower      = mb_strtolower( $engine_res['text'] );
			$brand_mentioned = false;
			foreach ( $brand_kws as $kw ) {
				if ( '' !== $kw && false !== mb_strpos( $text_lower, $kw ) ) {
					$brand_mentioned = true;
					break;
				}
			}
			if ( ! $brand_mentioned && '' !== $our_host && false !== strpos( $text_lower, $our_host ) ) {
				$brand_mentioned = true;
			}

			$domain_cited = false;
			foreach ( $engine_res['citations'] as $cit ) {
				$c_host = strtolower( preg_replace( '/^www\./i', '', (string) ( $cit['domain'] ?? wp_parse_url( $cit['url'] ?? '', PHP_URL_HOST ) ) ) );
				if ( '' !== $c_host ) {
					$domain_tally[ $c_host ] = ( $domain_tally[ $c_host ] ?? 0 ) + 1;
					if ( self::is_host_match( $c_host, $our_host ) ) {
						$domain_cited = true;
					}
				}
			}

			if ( $brand_mentioned ) {
				$mention_count++;
			}
			if ( $domain_cited ) {
				$cited_count++;
			}

			$results[] = array(
				'prompt'          => $prompt,
				'engine'          => $engine_res['engine'],
				'brand_mentioned' => $brand_mentioned,
				'domain_cited'    => $domain_cited,
				'citations'       => array_slice( $engine_res['citations'], 0, 8 ),
				'excerpt'         => mb_substr( wp_strip_all_tags( $engine_res['text'] ), 0, 240 ),
			);
		}

		arsort( $domain_tally );
		$top_domains = array();
		foreach ( array_slice( $domain_tally, 0, 15, true ) as $dom => $cnt ) {
			$top_domains[] = array(
				'domain' => $dom,
				'count'  => $cnt,
				'is_us'  => self::is_host_match( (string) $dom, $our_host ),
			);
		}

		$total        = count( $clean_prompts );
		$mention_rate = $total > 0 ? round( ( $mention_count / $total ) * 100, 1 ) : 0.0;
		$cited_rate   = $total > 0 ? round( ( $cited_count / $total ) * 100, 1 ) : 0.0;

		$payload = array(
			'checked_at'   => current_time( 'mysql' ),
			'total'        => $total,
			'mention_rate' => $mention_rate,
			'cited_rate'   => $cited_rate,
			'top_domains'  => $top_domains,
			'results'      => $results,
		);

		update_post_meta( $site_id, '_swa_geo_visibility', wp_slash( wp_json_encode( $payload, JSON_UNESCAPED_UNICODE ) ) );
		self::sync_visibility_to_verified_keywords( $site_id, $results );
		self::sync_visibility_actions( $site_id, $payload );
		return $payload;
	}

	/**
	 * Match exact domain or subdomain (without false-positive substring matches like mydomain.com vs domain.com).
	 */
	private static function is_host_match( string $candidate_host, string $our_host ): bool {
		$candidate = strtolower( preg_replace( '/^www\./i', '', trim( $candidate_host ) ) );
		$ours      = strtolower( preg_replace( '/^www\./i', '', trim( $our_host ) ) );
		if ( '' === $candidate || '' === $ours ) {
			return false;
		}
		if ( $candidate === $ours ) {
			return true;
		}
		$suffix = '.' . $ours;
		return strlen( $candidate ) > strlen( $suffix ) && substr( $candidate, -strlen( $suffix ) ) === $suffix;
	}

	/**
	 * Get verified GEO / AI Overview keyword map for a site.
	 *
	 * @return array<string, array>
	 */
	public static function get_verified_keywords( int $site_id ): array {
		$raw = get_post_meta( $site_id, '_swa_geo_kw_verified', true );
		$dec = is_string( $raw ) ? json_decode( $raw, true ) : array();
		return is_array( $dec ) ? $dec : array();
	}

	/**
	 * Sync Tab 09 AI Visibility results into per-keyword verified cache.
	 */
	private static function sync_visibility_to_verified_keywords( int $site_id, array $results ): void {
		if ( empty( $results ) ) {
			return;
		}
		$verified_map = self::get_verified_keywords( $site_id );
		$now          = current_time( 'mysql' );
		foreach ( $results as $r ) {
			if ( ! empty( $r['error'] ) || empty( $r['prompt'] ) ) {
				continue;
			}
			$q   = trim( (string) $r['prompt'] );
			$key = mb_strtolower( $q );
			if ( '' === $key ) {
				continue;
			}
			$citations       = is_array( $r['citations'] ?? null ) ? array_slice( $r['citations'], 0, 5 ) : array();
			$domain_cited    = ! empty( $r['domain_cited'] );
			$brand_mentioned = ! empty( $r['brand_mentioned'] );
			$has_aio         = ! empty( $citations );
			$status          = $domain_cited ? 'cited' : ( $brand_mentioned ? 'mentioned' : ( $has_aio ? 'aio_other' : 'no_aio' ) );

			$verified_map[ $key ] = array(
				'query'           => $q,
				'engine'          => (string) ( $r['engine'] ?? 'Gemini' ),
				'has_ai_overview' => $has_aio,
				'domain_cited'    => $domain_cited,
				'url_cited'       => false,
				'brand_mentioned' => $brand_mentioned,
				'status'          => $status,
				'citations'       => $citations,
				'web_queries'     => array(),
				'excerpt'         => (string) ( $r['excerpt'] ?? '' ),
				'checked_at'      => $now,
			);
		}
		update_post_meta( $site_id, '_swa_geo_kw_verified', wp_slash( wp_json_encode( $verified_map, JSON_UNESCAPED_UNICODE ) ) );
	}

	/**
	 * Live-verify a batch of GSC keywords via Gemini Google Search Grounding / Perplexity Sonar
	 * to determine real AI Overview / Grounded Search triggering & domain citation.
	 *
	 * @param int   $site_id Site CPT ID.
	 * @param array $items   List of ['query' => string, 'page_url' => string] or query strings (max 10 per batch).
	 * @return array|WP_Error
	 */
	public static function verify_keywords_batch( int $site_id, array $items ) {
		$gemini_key     = trim( (string) get_option( 'swa_gemini_api_key', '' ) );
		$perplexity_key = trim( (string) get_option( 'swa_perplexity_api_key', '' ) );

		if ( '' === $gemini_key && '' === $perplexity_key ) {
			return new WP_Error(
				'swa_no_ai_key',
				__( 'Vui lòng nhập Google Gemini API Key (hoặc Perplexity API Key) trong SEO Analytics → Settings để xác minh AI Overview & GEO thật.', 'seo-web-analytics' )
			);
		}

		$normalized = array();
		$seen_keys  = array();
		foreach ( $items as $it ) {
			$q        = is_array( $it ) ? trim( (string) ( $it['query'] ?? '' ) ) : trim( (string) $it );
			$page_url = is_array( $it ) ? trim( (string) ( $it['page_url'] ?? '' ) ) : '';
			$k        = mb_strtolower( $q );
			if ( '' === $k || isset( $seen_keys[ $k ] ) ) {
				continue;
			}
			$seen_keys[ $k ] = true;
			$normalized[]    = array(
				'key'      => $k,
				'query'    => $q,
				'page_url' => $page_url,
			);
			if ( count( $normalized ) >= 10 ) {
				break;
			}
		}

		if ( empty( $normalized ) ) {
			return new WP_Error( 'swa_no_keywords', __( 'Không có từ khóa hợp lệ để kiểm tra.', 'seo-web-analytics' ) );
		}

		$domain_url   = (string) get_post_meta( $site_id, '_swa_domain_url', true );
		$gsc_site_url = (string) get_post_meta( $site_id, '_swa_gsc_site_url', true );
		$brand_kws    = SWA_Sync::get_brand_keywords( $site_id, $gsc_site_url );
		$our_host     = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( $domain_url ?: $gsc_site_url, PHP_URL_HOST ) ) );
		if ( '' === $our_host && 0 === strpos( $gsc_site_url, 'sc-domain:' ) ) {
			$our_host = strtolower( preg_replace( '/^www\./i', '', substr( $gsc_site_url, 10 ) ) );
		}

		$verified_map    = self::get_verified_keywords( $site_id );
		$batch_results   = array();
		$now             = current_time( 'mysql' );
		$quota_hit       = false;
		$quota_error_msg = '';

		$last_req_ts     = 0.0;
		foreach ( $normalized as $idx => $item ) {
			if ( $idx > 0 ) {
				if ( '' !== $gemini_key && $last_req_ts > 0.0 ) {
					$elapsed_us = (int) round( ( microtime( true ) - $last_req_ts ) * 1000000 );
					$wait_us    = 4000000 - $elapsed_us; // Cap at <= 15 RPM (1 req / 4s) for Free Tier.
					if ( $wait_us > 0 ) {
						usleep( $wait_us );
					}
				} elseif ( '' === $gemini_key ) {
					usleep( 350000 );
				}
			}
			$last_req_ts = microtime( true );
			$q           = $item['query'];
			$k          = $item['key'];
			$page_path  = '' !== $item['page_url'] ? (string) wp_parse_url( $item['page_url'], PHP_URL_PATH ) : '';
			$engine_res = '' !== $gemini_key
				? self::query_gemini_grounded( $gemini_key, $q )
				: self::query_perplexity( $perplexity_key, $q );

			if ( is_wp_error( $engine_res ) && '' !== $gemini_key && '' !== $perplexity_key ) {
				$engine_res = self::query_perplexity( $perplexity_key, $q );
			}

			if ( is_wp_error( $engine_res ) ) {
				$err_code = $engine_res->get_error_code();
				$err_msg  = $engine_res->get_error_message();
				$batch_results[] = array(
					'query'  => $q,
					'engine' => '' !== $gemini_key ? 'Gemini' : 'Perplexity',
					'error'  => $err_msg,
				);
				if ( 'swa_gemini_quota' === $err_code || preg_match( '/quota|rate[\s-]?limit|exceeded/i', $err_msg ) ) {
					$quota_hit       = true;
					$quota_error_msg = $err_msg;
					break;
				}
				if ( 'swa_gemini_auth' === $err_code ) {
					$quota_error_msg = $err_msg;
					break;
				}
				continue;
			}

			$text_lower      = mb_strtolower( $engine_res['text'] );
			$brand_mentioned = false;
			foreach ( $brand_kws as $kw ) {
				if ( '' !== $kw && false !== mb_strpos( $text_lower, $kw ) ) {
					$brand_mentioned = true;
					break;
				}
			}
			if ( ! $brand_mentioned && '' !== $our_host && false !== strpos( $text_lower, $our_host ) ) {
				$brand_mentioned = true;
			}

			$domain_cited = false;
			$url_cited    = false;
			$citations    = is_array( $engine_res['citations'] ?? null ) ? $engine_res['citations'] : array();
			foreach ( $citations as $cit ) {
				$c_host     = strtolower( preg_replace( '/^www\./i', '', (string) ( $cit['domain'] ?? wp_parse_url( $cit['url'] ?? '', PHP_URL_HOST ) ) ) );
				$c_url      = strtolower( (string) ( $cit['url'] ?? '' ) );
				$c_url_host = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( $c_url, PHP_URL_HOST ) ) );
				$c_title    = strtolower( (string) ( $cit['title'] ?? '' ) );

				$is_our_cit = self::is_host_match( $c_host, $our_host )
					|| self::is_host_match( $c_url_host, $our_host )
					|| ( '' !== $our_host && '' !== $c_title && (bool) preg_match( '/(^|[^a-z0-9-])' . preg_quote( $our_host, '/' ) . '([^a-z0-9-]|$)/i', $c_title ) );

				if ( $is_our_cit ) {
					$domain_cited = true;
					if ( '' !== $page_path && '/' !== $page_path && false !== strpos( $c_url, strtolower( $page_path ) ) ) {
						$url_cited = true;
					}
				}
			}

			$web_queries     = is_array( $engine_res['web_search_queries'] ?? null ) ? $engine_res['web_search_queries'] : array();
			$has_ai_overview = ! empty( $citations ) || ! empty( $web_queries );

			if ( $domain_cited ) {
				$status = 'cited';
			} elseif ( $brand_mentioned ) {
				$status = 'mentioned';
			} elseif ( $has_ai_overview ) {
				$status = 'aio_other';
			} else {
				$status = 'no_aio';
			}

			$entry = array(
				'query'           => $q,
				'engine'          => $engine_res['engine'],
				'has_ai_overview' => $has_ai_overview,
				'domain_cited'    => $domain_cited,
				'url_cited'       => $url_cited,
				'brand_mentioned' => $brand_mentioned,
				'status'          => $status,
				'citations'       => array_slice( $citations, 0, 5 ),
				'web_queries'     => array_slice( $web_queries, 0, 4 ),
				'excerpt'         => mb_substr( wp_strip_all_tags( $engine_res['text'] ), 0, 220 ),
				'checked_at'      => $now,
			);

			$verified_map[ $k ] = $entry;
			$batch_results[]    = $entry;
		}

		update_post_meta( $site_id, '_swa_geo_kw_verified', wp_slash( wp_json_encode( $verified_map, JSON_UNESCAPED_UNICODE ) ) );

		return array(
			'results'        => $batch_results,
			'verified_map'   => $verified_map,
			'checked_count'  => count( $batch_results ),
			'quota_exceeded' => $quota_hit,
			'quota_error'    => $quota_error_msg,
		);
	}

	/**
	 * Auto-push missed AI Prompt Citation opportunities into Tab 05 Action Plan.
	 */
	private static function sync_visibility_actions( int $site_id, array $payload ): void {
		$existing = SWA_DB::get_actions( $site_id );
		$seen     = array();
		foreach ( $existing as $ex ) {
			$seen[ md5( strtolower( $ex['priority'] . '|' . $ex['target_query'] . '|' . $ex['title'] ) ) ] = true;
		}

		$created = 0;
		foreach ( $payload['results'] ?? array() as $r ) {
			if ( ! empty( $r['error'] ) || ! empty( $r['domain_cited'] ) ) {
				continue;
			}
			if ( $created >= 5 ) {
				break;
			}
			$prompt = (string) $r['prompt'];
			$title  = "AI Search Opportunity: Chiếm trích dẫn '{$prompt}'";
			$k      = md5( strtolower( 'P2|' . $prompt . '|' . $title ) );
			if ( isset( $seen[ $k ] ) ) {
				continue;
			}
			$seen[ $k ] = true;

			$comp_domains = array();
			foreach ( array_slice( $r['citations'] ?? array(), 0, 3 ) as $cit ) {
				if ( ! empty( $cit['domain'] ) ) {
					$comp_domains[] = $cit['domain'];
				}
			}
			$comp_str = ! empty( $comp_domains ) ? implode( ', ', array_unique( $comp_domains ) ) : 'Chưa rõ nguồn';

			SWA_DB::save_action(
				array(
					'site_id'            => $site_id,
					'priority'           => 'P2',
					'status'             => 'todo',
					'title'              => $title,
					'evidence'           => 'Brand Mention: ' . ( ! empty( $r['brand_mentioned'] ) ? 'Có' : 'Không' ) . " | Domain Cited: Chưa. Đối thủ được trích dẫn: {$comp_str}.",
					'target_url'         => '',
					'target_query'       => $prompt,
					'cause'              => 'Nội dung website chưa có đoạn trả lời trực diện, bảng/list dữ liệu hoặc Entity Schema khớp với truy vấn AI này.',
					'solution'           => "Tạo hoặc cập nhật trang trả lời trực diện cho '{$prompt}' (40–60 từ ở đoạn đầu), bổ sung bảng giá/lịch trình, FAQPage Schema và thêm URL vào file /llms.txt.",
					'expected_kpi'       => 'Thương hiệu được AI nhắc tên và trích dẫn link nguồn khi kiểm tra lại.',
					'measurement_method' => "Chạy lại 'Kiểm tra AI Visibility' trên Tab 09 sau 14–28 ngày.",
				)
			);
			$created++;
		}
	}

	/**
	 * Generate a clean /llms.txt Markdown template for the site using its top tracked URLs.
	 */
	public static function generate_llms_txt( int $site_id ): string {
		$site_title = get_the_title( $site_id ) ?: 'Website';
		$domain_url = (string) get_post_meta( $site_id, '_swa_domain_url', true );
		$links      = SWA_DB::get_site_links( $site_id );

		$lines = array(
			"# {$site_title}",
			'',
			'> Official website and curated travel/service resources' . ( $domain_url ? " ({$domain_url})" : '' ) . '.',
			'',
			'## Key Pages & Services',
		);

		foreach ( array_slice( $links, 0, 25 ) as $link ) {
			$label   = '/' === $link->path ? 'Homepage' : trim( str_replace( array( '-', '/' ), array( ' ', ' / ' ), $link->path ) );
			$lines[] = "- [{$label}]({$link->url})";
		}

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Ordered Gemini text-out models available on Free Tier:
	 * prioritize 500 RPD / 15 RPM models first, then 20 RPD fallbacks.
	 *
	 * @return string[]
	 */
	public static function get_gemini_models(): array {
		return array(
			'gemini-3.1-flash-lite',  // 15 RPM, 500 RPD
			'gemini-3.5-flash-lite',  // 15 RPM, 500 RPD
			'gemini-2.5-flash-lite',  // 10 RPM, 20 RPD
			'gemini-2.5-flash',       // 10 RPM, 250 RPD / Free Tier grounding fallback
			'gemini-3.8-flash',       // 5 RPM, 20 RPD
			'gemini-3.6-flash',       // 5 RPM, 20 RPD
			'gemini-3-flash-preview', // 5 RPM, 20 RPD
			'gemini-4-hydrogen',      // 5 RPM, 20 RPD
		);
	}

	/** @var array<string,int> */
	private static array $gemini_model_cooldowns = array();

	/**
	 * Call Google Gemini API with Google Search Grounding enabled.
	 *
	 * @return array|WP_Error
	 */
	private static function query_gemini_grounded( string $api_key, string $prompt ) {
		$now     = time();
		$primary = array();
		$cooled  = array();
		foreach ( self::get_gemini_models() as $m ) {
			if ( isset( self::$gemini_model_cooldowns[ $m ] ) && self::$gemini_model_cooldowns[ $m ] > $now ) {
				$cooled[] = $m;
			} else {
				unset( self::$gemini_model_cooldowns[ $m ] );
				$primary[] = $m;
			}
		}
		$models         = array_merge( $primary, $cooled );
		$last_err       = new WP_Error( 'swa_gemini_err', 'Gemini API error' );
		$quota_err      = null;
		$model_statuses = array();

		$build_error = static function ( WP_Error $base_err ) use ( &$model_statuses ): WP_Error {
			$summary = ! empty( $model_statuses ) ? ' [' . implode( ', ', $model_statuses ) . ']' : '';
			return new WP_Error(
				$base_err->get_error_code(),
				$base_err->get_error_message() . $summary,
				array( 'model_statuses' => $model_statuses )
			);
		};

		foreach ( $models as $idx => $model ) {
			$endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . rawurlencode( $api_key );

			$resp = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 15,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode(
						array(
							'contents' => array(
								array(
									'parts' => array(
										array( 'text' => $prompt ),
									),
								),
							),
							'tools'    => array(
								array( 'google_search' => new stdClass() ),
							),
						)
					),
				)
			);

			if ( is_wp_error( $resp ) ) {
				$model_statuses[] = "{$model}: WP_Error";
				$last_err         = $resp;
				if ( $idx < count( $models ) - 1 ) {
					usleep( 500000 );
				}
				continue;
			}

			$code             = (int) wp_remote_retrieve_response_code( $resp );
			$body             = json_decode( wp_remote_retrieve_body( $resp ), true );
			if ( 200 !== $code ) {
				$model_statuses[] = "{$model}: HTTP {$code}";
				$msg              = ( is_array( $body ) && ! empty( $body['error']['message'] ) ) ? (string) $body['error']['message'] : "Gemini HTTP {$code}";
				$is_quota         = ( 429 === $code ) || (bool) preg_match( '/quota|rate[\s-]?limit|exceeded/i', $msg );
				$last_err         = new WP_Error( $is_quota ? 'swa_gemini_quota' : 'swa_gemini_err', $msg );
				if ( $is_quota ) {
					self::$gemini_model_cooldowns[ $model ] = time() + 60;
					if ( ! $quota_err ) {
						$quota_err = $last_err;
					}
				}
				if ( in_array( $code, array( 401, 403 ), true ) || preg_match( '/api[\s_-]?key|permission|unauthorized|unauthenticated/i', $msg ) ) {
					return $build_error( new WP_Error( 'swa_gemini_auth', $msg ) );
				}
				if ( in_array( $code, array( 400, 404, 429, 500, 502, 503, 504 ), true ) && $idx < count( $models ) - 1 ) {
					usleep( 500000 );
					continue;
				}
				return $build_error( $quota_err ?: $last_err );
			}
			if ( ! is_array( $body ) ) {
				$model_statuses[] = "{$model}: HTTP {$code} (invalid JSON)";
				$last_err         = new WP_Error( 'swa_gemini_err', 'Invalid JSON response from Gemini API' );
				if ( $idx < count( $models ) - 1 ) {
					usleep( 500000 );
					continue;
				}
				return $build_error( $quota_err ?: $last_err );
			}

			$cand        = $body['candidates'][0] ?? array();
			$text        = (string) ( $cand['content']['parts'][0]['text'] ?? '' );
			$chunks      = $cand['groundingMetadata']['groundingChunks'] ?? array();
			$web_queries = $cand['groundingMetadata']['webSearchQueries'] ?? array();
			$citations   = array();

			foreach ( $chunks as $ch ) {
				if ( ! empty( $ch['web']['uri'] ) ) {
					$raw_title = (string) ( $ch['web']['title'] ?? '' );
					$uri_host  = (string) wp_parse_url( (string) $ch['web']['uri'], PHP_URL_HOST );
					$domain    = ( '' !== $raw_title && false !== strpos( $raw_title, '.' ) && false === strpos( $raw_title, ' ' ) )
						? strtolower( preg_replace( '/^www\./i', '', $raw_title ) )
						: strtolower( preg_replace( '/^www\./i', '', $uri_host ) );
					$citations[] = array(
						'url'    => (string) $ch['web']['uri'],
						'title'  => $raw_title,
						'domain' => $domain,
					);
				}
			}

			return array(
				'engine'             => 'Gemini (' . $model . ')',
				'text'               => $text,
				'citations'          => $citations,
				'web_search_queries' => array_values( array_filter( array_map( 'strval', is_array( $web_queries ) ? $web_queries : array() ) ) ),
			);
		}

		return $build_error( $quota_err ?: $last_err );
	}

	/**
	 * Probe Gemini API key for both standard generateContent and Google Search Grounding.
	 *
	 * @return array{ok:bool,model:string,standard:array,grounding:array,summary:string}
	 */
	public static function diagnose_gemini_key( string $api_key, string $model = '' ): array {
		$models = self::get_gemini_models();
		$model  = '' !== $model ? $model : ( $models[0] ?? 'gemini-3.1-flash-lite' );

		$probe = static function ( bool $with_grounding ) use ( $api_key, $model ): array {
			$endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . rawurlencode( $api_key );
			$payload  = array(
				'contents'         => array(
					array(
						'parts' => array(
							array( 'text' => $with_grounding ? 'What is the current year?' : 'Reply with OK' ),
						),
					),
				),
				'generationConfig' => array(
					'maxOutputTokens' => $with_grounding ? 16 : 8,
				),
			);
			if ( $with_grounding ) {
				$payload['tools'] = array( array( 'google_search' => new stdClass() ) );
			}

			$resp = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 15,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode( $payload ),
				)
			);

			if ( is_wp_error( $resp ) ) {
				return array(
					'ok'      => false,
					'code'    => 0,
					'message' => $resp->get_error_message(),
				);
			}

			$code = (int) wp_remote_retrieve_response_code( $resp );
			$body = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
			if ( 200 === $code ) {
				return array(
					'ok'      => true,
					'code'    => 200,
					'message' => 'OK',
				);
			}

			$msg = ( is_array( $body ) && ! empty( $body['error']['message'] ) )
				? (string) $body['error']['message']
				: "HTTP {$code}";

			return array(
				'ok'      => false,
				'code'    => $code,
				'message' => $msg,
			);
		};

		$standard  = $probe( false );
		$grounding = $probe( true );
		$ok        = $standard['ok'] && $grounding['ok'];

		if ( $ok ) {
			$summary = sprintf(
				'Gemini Key hợp lệ (%s). Standard generateContent: HTTP 200 OK | Google Search Grounding: HTTP 200 OK (Sẵn sàng chạy GEO Phase 2).',
				$model
			);
		} elseif ( $standard['ok'] && ! $grounding['ok'] ) {
			$is_free_tier_grounding = ( 429 === $grounding['code'] )
				|| (bool) preg_match( '/limit:\s*0|quota|rate[\s-]?limit|exceeded/i', $grounding['message'] );
			if ( $is_free_tier_grounding ) {
				$summary = sprintf(
					'Key hợp lệ (%s - Standard: HTTP 200 OK), NHƯNG Google Search Grounding bị tắt ở Free Tier (HTTP %d, limit: 0). Vui lòng bật Billing trên Google AI Studio (5.000 lượt grounded search miễn phí/tháng) hoặc dùng Perplexity API Key.',
					$model,
					$grounding['code']
				);
			} else {
				$summary = sprintf(
					'Key hợp lệ (%s - Standard: HTTP 200 OK), nhưng Google Search Grounding lỗi (HTTP %d): %s',
					$model,
					$grounding['code'],
					$grounding['message']
				);
			}
		} else {
			$summary = sprintf(
				'Standard generateContent lỗi (%s - HTTP %d): %s | Google Search Grounding: HTTP %d',
				$model,
				$standard['code'],
				$standard['message'],
				$grounding['code']
			);
		}

		return array(
			'ok'        => $ok,
			'model'     => $model,
			'standard'  => $standard,
			'grounding' => $grounding,
			'summary'   => $summary,
		);
	}

	/**
	 * Call Perplexity Sonar API for real-time cited answers.
	 *
	 * @return array|WP_Error
	 */
	private static function query_perplexity( string $api_key, string $prompt ) {
		$resp = wp_remote_post(
			'https://api.perplexity.ai/chat/completions',
			array(
				'timeout' => 25,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'    => 'sonar',
						'messages' => array(
							array( 'role' => 'user', 'content' => $prompt ),
						),
					)
				),
			)
		);

		if ( is_wp_error( $resp ) ) {
			return $resp;
		}

		$code = (int) wp_remote_retrieve_response_code( $resp );
		$body = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( 200 !== $code ) {
			$msg = $body['error']['message'] ?? "Perplexity HTTP {$code}";
			return new WP_Error( 'swa_pplx_err', $msg );
		}

		$text      = (string) ( $body['choices'][0]['message']['content'] ?? '' );
		$citations = array();
		foreach ( $body['citations'] ?? array() as $url ) {
			$citations[] = array(
				'url'    => (string) $url,
				'title'  => (string) wp_parse_url( (string) $url, PHP_URL_HOST ),
				'domain' => (string) wp_parse_url( (string) $url, PHP_URL_HOST ),
			);
		}

		return array(
			'engine'    => 'Perplexity Sonar',
			'text'      => $text,
			'citations' => $citations,
		);
	}

	/**
	 * Run full GEO Audit for a site_id and cache in post meta.
	 */
	public static function audit_site( int $site_id, int $url_limit = 15 ): array {
		$domain_url   = (string) get_post_meta( $site_id, '_swa_domain_url', true );
		$gsc_site_url = (string) get_post_meta( $site_id, '_swa_gsc_site_url', true );

		if ( '' === $domain_url && 0 === strpos( $gsc_site_url, 'http' ) ) {
			$domain_url = $gsc_site_url;
		} elseif ( '' === $domain_url && 0 === strpos( $gsc_site_url, 'sc-domain:' ) ) {
			$domain_url = 'https://' . substr( $gsc_site_url, 10 );
		}
		$base = rtrim( $domain_url, '/' );

		$ai_bots  = '' !== $base ? self::check_ai_bots( $base ) : array();
		$llms_txt = '' !== $base ? self::check_llms_txt( $base ) : array( 'status' => 0, 'exists' => false, 'preview' => '' );

		$links     = SWA_DB::get_site_links( $site_id );
		$slice     = array_slice( $links, 0, $url_limit );
		$url_items = array();
		$score_sum = 0;

		foreach ( $slice as $link ) {
			$item        = self::audit_url_geo( (string) $link->url, (string) $link->path );
			$url_items[] = $item;
			$score_sum  += (int) $item['geo_score'];
		}

		$avg_score = ! empty( $url_items ) ? (int) round( $score_sum / count( $url_items ) ) : 0;

		$result = array(
			'audited_at' => current_time( 'mysql' ),
			'avg_score'  => $avg_score,
			'ai_bots'    => $ai_bots,
			'llms_txt'   => $llms_txt,
			'urls'       => $url_items,
		);

		update_post_meta( $site_id, '_swa_geo_audit', wp_slash( wp_json_encode( $result, JSON_UNESCAPED_UNICODE ) ) );
		self::sync_geo_actions( $site_id, $result );

		return $result;
	}

	/**
	 * Check robots.txt rules for major AI Search & LLM crawlers.
	 */
	private static function check_ai_bots( string $base ): array {
		$bots = array(
			'GPTBot'          => 'OpenAI / ChatGPT Training & Search',
			'OAI-SearchBot'   => 'ChatGPT Search (Real-time Citations)',
			'ClaudeBot'       => 'Anthropic Claude',
			'PerplexityBot'   => 'Perplexity AI Answer Engine',
			'Google-Extended' => 'Google Gemini / AI Overviews Grounding',
			'CCBot'           => 'Common Crawl (LLM Training Corpus)',
		);

		$resp = wp_remote_get( $base . '/robots.txt', array( 'timeout' => 8, 'sslverify' => false ) );
		$body = ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) )
			? (string) wp_remote_retrieve_body( $resp )
			: '';

		// Parse User-agent blocks simply.
		$blocks   = array();
		$curr_ua  = '';
		foreach ( preg_split( '/\r\n|\r|\n/', $body ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^User-agent:\s*(.+)$/i', $line, $m ) ) {
				$curr_ua = strtolower( trim( $m[1] ) );
			} elseif ( '' !== $curr_ua && preg_match( '/^(Disallow|Allow):\s*(.*)$/i', $line, $m ) ) {
				$blocks[ $curr_ua ][] = array(
					'rule' => strtolower( $m[1] ),
					'path' => trim( $m[2] ),
				);
			}
		}

		$out = array();
		foreach ( $bots as $bot_name => $desc ) {
			$ua_key  = strtolower( $bot_name );
			$rules   = $blocks[ $ua_key ] ?? ( $blocks['*'] ?? array() );
			$allowed = true;

			foreach ( $rules as $r ) {
				if ( 'disallow' === $r['rule'] && '/' === $r['path'] ) {
					$allowed = false;
				}
				if ( 'allow' === $r['rule'] && '/' === $r['path'] ) {
					$allowed = true;
				}
			}

			$out[] = array(
				'bot'     => $bot_name,
				'desc'    => $desc,
				'allowed' => $allowed,
				'source'  => isset( $blocks[ $ua_key ] ) ? 'Quy tắc riêng' : ( isset( $blocks['*'] ) ? 'Theo User-agent: *' : 'Mặc định Cho phép' ),
			);
		}

		return $out;
	}

	/**
	 * Check /llms.txt presence and content.
	 */
	private static function check_llms_txt( string $base ): array {
		$url  = $base . '/llms.txt';
		$resp = wp_remote_get( $url, array( 'timeout' => 8, 'sslverify' => false ) );
		if ( is_wp_error( $resp ) ) {
			return array( 'url' => $url, 'status' => 0, 'exists' => false, 'length' => 0 );
		}
		$status = (int) wp_remote_retrieve_response_code( $resp );
		$body   = trim( (string) wp_remote_retrieve_body( $resp ) );
		$exists = ( 200 === $status && '' !== $body && false === stripos( $body, '<html' ) );

		return array(
			'url'    => $url,
			'status' => $status,
			'exists' => $exists,
			'length' => mb_strlen( $body ),
		);
	}

	/**
	 * Score a URL's GEO (Generative Engine Optimization) readiness (0-100).
	 */
	private static function audit_url_geo( string $url, string $path ): array {
		$resp = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 4,
				'sslverify'   => false,
				'headers'     => array(
					'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
				),
			)
		);

		if ( is_wp_error( $resp ) ) {
			return array(
				'url'        => $url,
				'path'       => $path,
				'geo_score'  => 0,
				'has_lists'  => false,
				'has_table'  => false,
				'has_faq'    => false,
				'has_entity' => false,
				'has_facts'  => false,
				'issues'     => array( 'Không thể kết nối URL' ),
				'fixes'      => array(),
			);
		}

		$html = (string) wp_remote_retrieve_body( $resp );

		$list_count = preg_match_all( '/<(ul|ol)\b[^>]*>/i', $html );
		$has_lists  = $list_count >= 2;
		$has_table  = false !== stripos( $html, '<table' );
		$has_faq    = ( false !== stripos( $html, 'FAQPage' ) ) || ( preg_match( '/<h[23][^>]*>[^<]*\?[^<]*<\/h[23]>/i', $html ) );
		$h_count    = preg_match_all( '/<h[23]\b[^>]*>/i', $html );
		$has_entity = (bool) preg_match( '/(Organization|LocalBusiness|TouristAttraction|Product|Trip|Article|BlogPosting)/i', $html );

		// Strip tags to check factual signals (numbers, prices, durations, percentages).
		$plain     = wp_strip_all_tags( (string) preg_replace( '/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $html ) );
		$fact_hits = preg_match_all( '/(\$|₫|VND|USD|\d+\s*(hours?|days?|mins?|km|%))/i', $plain );
		$has_facts = $fact_hits >= 3;

		$score  = 0;
		$issues = array();
		$fixes  = array();

		if ( $has_lists || $has_table ) {
			$score += 25;
		} else {
			$issues[] = 'Thiếu List/Bảng so sánh';
			$fixes[]  = 'Bổ sung bảng so sánh giá/lịch trình (<table>) hoặc danh sách gạch đầu dòng (<ul>) để AI dễ trích xuất.';
		}

		if ( $has_faq ) {
			$score += 25;
		} else {
			$issues[] = 'Thiếu cấu trúc FAQ / Hỏi-Đáp';
			$fixes[]  = 'Thêm mục FAQ (câu hỏi có dấu ?) kèm FAQPage Schema để AI Answer Engine trích dẫn trực tiếp.';
		}

		if ( $h_count >= 3 ) {
			$score += 20;
		} else {
			$issues[] = 'Ít Heading H2/H3 (<3)';
			$fixes[]  = 'Chia bài viết thành các mục H2/H3 dạng câu trả lời trực diện (40–60 từ ngay dưới tiêu đề).';
		}

		if ( $has_facts ) {
			$score += 15;
		} else {
			$issues[] = 'Thiếu số liệu / giá / thời lượng cụ thể';
			$fixes[]  = 'Bổ sung số liệu thực tế (giá vé, thời gian di chuyển, khoảng cách, đánh giá) để tăng độ tin cậy với LLM.';
		}

		if ( $has_entity ) {
			$score += 15;
		} else {
			$issues[] = 'Thiếu Entity Schema';
			$fixes[]  = 'Gắn Schema Organization / Product / Article để AI nhận diện rõ thực thể (Entity) thương hiệu.';
		}

		return array(
			'url'        => $url,
			'path'       => $path,
			'geo_score'  => $score,
			'has_lists'  => $has_lists,
			'has_table'  => $has_table,
			'has_faq'    => $has_faq,
			'has_entity' => $has_entity,
			'has_facts'  => $has_facts,
			'issues'     => $issues,
			'fixes'      => $fixes,
		);
	}

	/**
	 * Auto-push top GEO readiness gaps into Tab 05 Action Plan.
	 */
	private static function sync_geo_actions( int $site_id, array $result ): void {
		$existing = SWA_DB::get_actions( $site_id );
		$seen     = array();
		foreach ( $existing as $ex ) {
			$seen[ md5( strtolower( $ex['priority'] . '|' . $ex['title'] ) ) ] = true;
		}

		$push = static function ( array $task ) use ( $site_id, &$seen ): void {
			$k = md5( strtolower( $task['priority'] . '|' . $task['title'] ) );
			if ( isset( $seen[ $k ] ) ) {
				return;
			}
			$seen[ $k ]      = true;
			$task['site_id'] = $site_id;
			$task['status']  = 'todo';
			SWA_DB::save_action( $task );
		};

		if ( empty( $result['llms_txt']['exists'] ) && ! empty( $result['llms_txt']['url'] ) ) {
			$push(
				array(
					'priority'           => 'P3',
					'title'              => 'Tạo file /llms.txt chuẩn AI Search',
					'evidence'           => 'Kiểm tra ' . $result['llms_txt']['url'] . ' trả về HTTP ' . ( $result['llms_txt']['status'] ?? 404 ) . '.',
					'target_url'         => $result['llms_txt']['url'],
					'target_query'       => '',
					'cause'              => 'Website chưa có file /llms.txt giúp ChatGPT, Claude, Perplexity đọc nhanh danh sách dịch vụ & trang trụ cột.',
					'solution'           => 'Tạo file llms.txt tại thư mục gốc public (chứa giới thiệu ngắn thương hiệu, danh sách URL Tour/Dịch vụ chính và thông tin liên hệ).',
					'expected_kpi'       => 'Truy cập /llms.txt trả về HTTP 200 với định dạng Markdown sạch.',
					'measurement_method' => 'Quét lại Tab 09 để xác nhận /llms.txt Đạt chuẩn và theo dõi AI Referral Sessions.',
				)
			);
		}

		$geo_count = 0;
		foreach ( $result['urls'] ?? array() as $u ) {
			if ( (int) $u['geo_score'] < 60 && $geo_count < 3 ) {
				$push(
					array(
						'priority'           => 'P2',
						'title'              => 'Tối ưu nội dung chuẩn GEO cho AI: ' . $u['path'],
						'evidence'           => 'GEO Score: ' . $u['geo_score'] . '/100. Thiếu: ' . implode( ', ', $u['issues'] ),
						'target_url'         => $u['url'],
						'target_query'       => '',
						'cause'              => 'Nội dung thiếu cấu trúc dữ liệu (bảng/danh sách/FAQ/số liệu) khiến AI khó trích xuất làm câu trả lời.',
						'solution'           => implode( ' ', $u['fixes'] ),
						'expected_kpi'       => 'Nâng GEO Score lên >= 80/100 và tăng lượt truy cập từ AI Referral.',
						'measurement_method' => 'Quét lại Tab 09 và theo dõi AI Referral Sessions (ChatGPT/Perplexity) sau 28 ngày.',
					)
				);
				$geo_count++;
			}
		}
	}

	/**
	 * GEO Phase 3: Generate AI-optimized GEO blocks (Direct Answer, Table/List HTML, FAQ + Schema, Title/H2) for a URL.
	 *
	 * @return array|WP_Error
	 */
	public static function optimize_url_content( int $site_id, string $url, bool $force_refresh = false ) {
		$gemini_key = trim( (string) get_option( 'swa_gemini_api_key', '' ) );
		if ( '' === $gemini_key ) {
			return new WP_Error( 'swa_no_gemini', __( 'Vui lòng nhập Google Gemini API Key trong SEO Analytics → Settings.', 'seo-web-analytics' ) );
		}

		$cache_key = '_swa_geo_opt_' . md5( strtolower( $url ) );
		if ( ! $force_refresh ) {
			$cached = get_post_meta( $site_id, $cache_key, true );
			$dec    = is_string( $cached ) ? json_decode( $cached, true ) : array();
			if ( is_array( $dec ) && ! empty( $dec['direct_answer'] ) && isset( $dec['suggested_meta'] ) ) {
				return $dec;
			}
		}

		$resp = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 4,
				'sslverify'   => false,
				'headers'     => array(
					'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
				),
			)
		);

		$title     = '';
		$body_text = '';
		if ( ! is_wp_error( $resp ) ) {
			$html = (string) wp_remote_retrieve_body( $resp );
			if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $m ) ) {
				$title = trim( html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) );
			}
			$clean     = preg_replace( '/<(script|style|noscript|svg|header|footer|nav)\b[^>]*>.*?<\/\1>/is', ' ', $html );
			$body_text = mb_substr( preg_replace( '/\s+/u', ' ', trim( wp_strip_all_tags( (string) $clean ) ) ), 0, 2200 );
		}

		$norm_p      = SWA_Sync::normalize_path( $url );
		$focus_kw    = '';
		foreach ( SWA_DB::get_site_links( $site_id ) as $lk ) {
			$lk_arr = is_object( $lk ) ? get_object_vars( $lk ) : (array) $lk;
			if ( SWA_Sync::normalize_path( (string) ( $lk_arr['url'] ?? '' ) ) === $norm_p && ! empty( $lk_arr['primary_keyword'] ) ) {
				$parts    = array_values( array_filter( array_map( 'trim', explode( ',', (string) $lk_arr['primary_keyword'] ) ) ) );
				$focus_kw = $parts[0] ?? '';
				break;
			}
		}
		if ( '' === $focus_kw && function_exists( 'url_to_postid' ) ) {
			$pid = url_to_postid( $url );
			if ( $pid > 0 ) {
				$rm = (string) get_post_meta( $pid, 'rank_math_focus_keyword', true );
				$yk = (string) get_post_meta( $pid, '_yoast_wpseo_focuskw', true );
				$raw_kw = '' !== trim( $rm ) ? $rm : $yk;
				if ( '' !== trim( $raw_kw ) ) {
					$parts    = array_values( array_filter( array_map( 'trim', explode( ',', $raw_kw ) ) ) );
					$focus_kw = $parts[0] ?? '';
				}
			}
		}

		$raw_queries = SWA_DB::get_site_queries( $site_id, 28 );
		$top_queries = array();
		foreach ( $raw_queries as $qr ) {
			if ( SWA_Sync::normalize_path( (string) $qr['page_url'] ) === $norm_p ) {
				$top_queries[] = $qr['query'];
				if ( count( $top_queries ) >= 5 ) {
					break;
				}
			}
		}
		if ( '' === $focus_kw && ! empty( $top_queries[0] ) ) {
			$focus_kw = trim( (string) $top_queries[0] );
		}

		$prompt = "You are an expert GEO (Generative Engine Optimization) & SEO strategist.\n"
			. "Evaluate and optimize the webpage below across 8 GEO criteria, with SPECIAL FOCUS on Information Gain (unique, first-hand, non-generic insights).\n"
			. "IMPORTANT LANGUAGE RULES:\n"
			. "- Write ALL `criteria_scores` notes (`note`) and `information_gain_ideas` in VIETNAMESE (concise, clear, actionable).\n"
			. "- Write `suggested_title`, `suggested_meta`, `suggested_h2`, `direct_answer`, `summary_table_html`, `faq_items`, and `faq_schema_json` in the SAME language as the webpage content.\n"
			. "STRICT SEO TITLE & META DESCRIPTION RULES (`seo-meta-writer`):\n"
			. "- `suggested_title` (must be suitable for both H1 and SEO Meta Title): 50-60 characters INCLUDING spaces (NEVER exceed 60 chars), written in Title Case.\n"
			. ( '' !== $focus_kw ? "- Put the exact Focus Keyword `{$focus_kw}` in the FIRST HALF of `suggested_title` (do NOT split or reorder words inside `{$focus_kw}`).\n" : '' )
			. "- Use at most ONE separator (`:` or `-`), use `and` instead of `&`, NEVER use em/en dashes (`—`, `–`), emojis, all-caps, or specific prices in `suggested_title`.\n"
			. "- `suggested_meta`: 120-150 characters (HARD MAX 155 characters), 1-2 concise sentences.\n"
			. ( '' !== $focus_kw ? "- `suggested_meta` MUST contain the EXACT contiguous Focus Keyword phrase `{$focus_kw}` (case-insensitive; do NOT split or reorder words inside `{$focus_kw}`).\n" : '' )
			. "- NEVER echo `suggested_title` at the start of `suggested_meta`, NEVER use generic CTAs (`Book now!`, `Learn more now!`), NEVER use quotes/emojis/`—`/`–`, and NEVER use banned AI phrases (`Ultimate guide`, `Everything you need to know`, `Delve into`, `In today's fast-paced world`, `Look no further`).\n"
			. "URL: {$url}\n"
			. ( '' !== $focus_kw ? "Official Focus Keyword: {$focus_kw}\n" : '' )
			. "Current Title: {$title}\n"
			. 'Top GSC Queries: ' . ( ! empty( $top_queries ) ? implode( ', ', $top_queries ) : 'N/A' ) . "\n"
			. "Page Content Excerpt:\n{$body_text}\n\n"
			. "Return ONLY a valid JSON object with these exact keys:\n"
			. "{\n"
			. "  \"criteria_scores\": {\n"
			. "    \"answer_readiness\": {\"score\": 0, \"note\": \"...\"},\n"
			. "    \"topical_coverage\": {\"score\": 0, \"note\": \"...\"},\n"
			. "    \"information_gain\": {\"score\": 0, \"note\": \"...\"},\n"
			. "    \"expertise\": {\"score\": 0, \"note\": \"...\"},\n"
			. "    \"entity_clarity\": {\"score\": 0, \"note\": \"...\"},\n"
			. "    \"factual_accuracy\": {\"score\": 0, \"note\": \"...\"},\n"
			. "    \"source_attribution\": {\"score\": 0, \"note\": \"...\"},\n"
			. "    \"content_structure\": {\"score\": 0, \"note\": \"...\"}\n"
			. "  },\n"
			. "  \"information_gain_ideas\": [\"Unique first-hand tip/data point #1 missing from generic articles\", \"Unique tip #2\", \"Unique tip #3\"],\n"
			. "  \"suggested_title\": \"50-60 char Title Case SEO Title with Focus Keyword in first half\",\n"
			. "  \"suggested_meta\": \"120-155 char Meta Description containing exact contiguous Focus Keyword\",\n"
			. "  \"suggested_h2\": \"2-3 conversational question H2 headings separated by |\",\n"
			. "  \"direct_answer\": \"A 40-60 word factual, direct-answer summary paragraph ideal for AI Overviews & ChatGPT citations\",\n"
			. "  \"summary_table_html\": \"Clean HTML <table> or <ul> summarizing key facts/prices/highlights extracted from the page\",\n"
			. "  \"faq_items\": [{\"question\": \"...\", \"answer\": \"...\"}],\n"
			. "  \"faq_schema_json\": \"Complete <script type=\\\"application/ld+json\\\">...</script> FAQPage schema\"\n"
			. '}';

		$models   = self::get_gemini_models();
		$last_err = new WP_Error( 'swa_gemini_opt_err', 'Gemini API error' );
		$parsed   = null;

		foreach ( $models as $idx => $model ) {
			$endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . rawurlencode( $gemini_key );
			$api_resp = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 30,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode(
						array(
							'contents'         => array(
								array(
									'parts' => array(
										array( 'text' => $prompt ),
									),
								),
							),
							'generationConfig' => array(
								'responseMimeType' => 'application/json',
							),
						)
					),
				)
			);

			if ( is_wp_error( $api_resp ) ) {
				$last_err = $api_resp;
				if ( $idx < count( $models ) - 1 ) {
					usleep( 500000 );
				}
				continue;
			}

			$code = (int) wp_remote_retrieve_response_code( $api_resp );
			$body = json_decode( wp_remote_retrieve_body( $api_resp ), true );
			if ( 200 !== $code ) {
				$msg      = $body['error']['message'] ?? "Gemini HTTP {$code}";
				$last_err = new WP_Error( 'swa_gemini_opt_err', $msg );
				if ( in_array( $code, array( 401, 403 ), true ) || preg_match( '/api[\s_-]?key|permission|unauthorized|unauthenticated/i', (string) $msg ) ) {
					return $last_err;
				}
				if ( in_array( $code, array( 400, 404, 429, 500, 502, 503, 504 ), true ) && $idx < count( $models ) - 1 ) {
					usleep( 500000 );
					continue;
				}
				return $last_err;
			}

			$raw_text = (string) ( $body['candidates'][0]['content']['parts'][0]['text'] ?? '' );
			$cand     = json_decode( $raw_text, true );
			if ( is_array( $cand ) && ! empty( $cand['direct_answer'] ) ) {
				$parsed = $cand;
				break;
			}
			$last_err = new WP_Error( 'swa_gemini_parse_err', __( 'AI trả về định dạng chưa hợp lệ, vui lòng thử lại.', 'seo-web-analytics' ) );
			if ( $idx < count( $models ) - 1 ) {
				usleep( 500000 );
			}
		}

		if ( ! is_array( $parsed ) || empty( $parsed['direct_answer'] ) ) {
			return $last_err;
		}

		$parsed['suggested_title'] = trim( str_replace( array( '—', '–' ), '-', (string) ( $parsed['suggested_title'] ?? '' ) ) );
		$parsed['suggested_meta']  = trim( str_replace( array( '—', '–' ), '-', (string) ( $parsed['suggested_meta'] ?? '' ) ) );
		if ( '' !== $focus_kw && '' !== $parsed['suggested_meta'] && class_exists( 'SWA_Blog' ) ) {
			$parsed['suggested_meta'] = SWA_Blog::ensure_focus_keyword_in_meta_desc( $parsed['suggested_meta'], $focus_kw );
		}
		$parsed['focus_keyword'] = $focus_kw;
		$parsed['url']           = $url;
		$parsed['generated_at']  = current_time( 'mysql' );
		update_post_meta( $site_id, $cache_key, wp_slash( wp_json_encode( $parsed, JSON_UNESCAPED_UNICODE ) ) );

		return $parsed;
	}

	/**
	 * =========================================================================
	 * GEO PHASE 4: AI CRAWLABILITY, BOT TELEMETRY & TECHNICAL READINESS
	 * =========================================================================
	 */

	/**
	 * Return tracked bots ordered from most specific to least specific UA token.
	 */
	public static function get_tracked_bots(): array {
		return array(
			'OAI-SearchBot'    => array(
				'group'       => 'ai_search',
				'group_label' => 'AI Search & Citation',
				'purpose'     => 'ChatGPT Search (Tìm kiếm & Trích dẫn thời gian thực)',
				'ua_probe'    => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; OAI-SearchBot/1.0; +https://openai.com/searchbot',
			),
			'PerplexityBot'    => array(
				'group'       => 'ai_search',
				'group_label' => 'AI Search & Citation',
				'purpose'     => 'Perplexity AI (Tìm kiếm & Trích dẫn nguồn)',
				'ua_probe'    => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot',
			),
			'Claude-SearchBot' => array(
				'group'       => 'ai_search',
				'group_label' => 'AI Search & Citation',
				'purpose'     => 'Anthropic Claude Search (Tìm kiếm thời gian thực)',
				'ua_probe'    => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; Claude-SearchBot/1.0; +https://www.anthropic.com',
			),
			'Google-Extended'  => array(
				'group'       => 'ai_training',
				'group_label' => 'AI Model Training',
				'purpose'     => 'Google Gemini Model Training & Grounding Control',
				'ua_probe'    => 'Google-Extended/1.0',
			),
			'Googlebot'        => array(
				'group'       => 'traditional_search',
				'group_label' => 'Traditional Search',
				'purpose'     => 'Google Search & AI Overviews Indexer',
				'ua_probe'    => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
			),
			'Bingbot'          => array(
				'group'       => 'traditional_search',
				'group_label' => 'Traditional Search',
				'purpose'     => 'Bing Search & Microsoft Copilot Indexer',
				'ua_probe'    => 'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)',
			),
			'GPTBot'           => array(
				'group'       => 'ai_training',
				'group_label' => 'AI Model Training',
				'purpose'     => 'OpenAI Model Training (Thu thập dữ liệu huấn luyện LLM)',
				'ua_probe'    => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.0; +https://openai.com/gptbot',
			),
			'ClaudeBot'        => array(
				'group'       => 'ai_training',
				'group_label' => 'AI Model Training',
				'purpose'     => 'Anthropic Claude Training Crawler',
				'ua_probe'    => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ClaudeBot/1.0; +https://www.anthropic.com',
			),
			'CCBot'            => array(
				'group'       => 'ai_training',
				'group_label' => 'AI Model Training',
				'purpose'     => 'Common Crawl (Kho dữ liệu huấn luyện LLM)',
				'ua_probe'    => 'CCBot/2.0 (https://commoncrawl.org/faq/)',
			),
		);
	}

	/**
	 * Match a User-Agent string against tracked bots.
	 */
	public static function match_bot_user_agent( string $ua ): ?array {
		if ( '' === $ua ) {
			return null;
		}
		foreach ( self::get_tracked_bots() as $bot_name => $meta ) {
			if ( false !== stripos( $ua, $bot_name ) ) {
				return array(
					'bot_name'  => $bot_name,
					'bot_group' => $meta['group'],
				);
			}
		}
		return null;
	}

	/**
	 * Register lightweight frontend shutdown hook to log real bot visits in WordPress.
	 */
	public static function init_bot_logger(): void {
		add_action( 'shutdown', array( __CLASS__, 'capture_bot_visit' ), 20 );
	}

	/**
	 * Capture real AI & Search bot visits on frontend requests (zero DB overhead for human traffic).
	 */
	public static function capture_bot_visit(): void {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( '' === $ua ) {
			return;
		}

		$matched = self::match_bot_user_agent( $ua );
		if ( null === $matched ) {
			return;
		}

		$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '/';
		$path    = (string) wp_parse_url( $req_uri, PHP_URL_PATH );
		if ( '' === $path ) {
			$path = '/';
		}

		// Skip internal APIs and static assets.
		if ( 0 === strpos( $path, '/wp-json/' ) || 0 === strpos( $path, '/wp-admin/' ) || false !== strpos( $path, 'wp-login.php' ) ) {
			return;
		}
		if ( preg_match( '/\.(css|js|png|jpe?g|gif|webp|svg|woff2?|ttf|ico|map)$/i', $path ) ) {
			return;
		}

		$status  = http_response_code();
		$status  = ( false === $status || $status <= 0 ) ? 200 : (int) $status;
		$host    = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$scheme  = is_ssl() ? 'https' : 'http';
		$full    = $scheme . '://' . $host . $path;
		$site_id = self::resolve_site_id_by_host( $host );

		SWA_DB::insert_bot_log(
			array(
				'site_id'     => $site_id,
				'bot_name'    => $matched['bot_name'],
				'bot_group'   => $matched['bot_group'],
				'url_path'    => $path,
				'full_url'    => $full,
				'http_status' => $status,
				'user_agent'  => $ua,
				'source'      => 'wp_hook',
				'crawled_at'  => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Resolve swa_site post ID matching a hostname (cached 1h).
	 */
	private static function resolve_site_id_by_host( string $host ): int {
		$host = strtolower( preg_replace( '/^www\./i', '', $host ) );
		if ( '' === $host ) {
			return 0;
		}

		$map = get_transient( 'swa_host_site_map' );
		if ( ! is_array( $map ) ) {
			$map   = array();
			$sites = get_posts(
				array(
					'post_type'      => 'swa_site',
					'post_status'    => 'publish',
					'posts_per_page' => 50,
					'fields'         => 'ids',
				)
			);
			foreach ( $sites as $sid ) {
				$domain = (string) get_post_meta( $sid, '_swa_domain_url', true );
				$h      = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( $domain, PHP_URL_HOST ) ) );
				if ( '' !== $h ) {
					$map[ $h ] = (int) $sid;
				}
			}
			set_transient( 'swa_host_site_map', $map, HOUR_IN_SECONDS );
		}

		return (int) ( $map[ $host ] ?? 0 );
	}

	/**
	 * Resolve site base URL from site_id meta.
	 */
	private static function resolve_site_base( int $site_id ): string {
		$domain_url   = (string) get_post_meta( $site_id, '_swa_domain_url', true );
		$gsc_site_url = (string) get_post_meta( $site_id, '_swa_gsc_site_url', true );
		if ( '' === $domain_url && 0 === strpos( $gsc_site_url, 'http' ) ) {
			$domain_url = $gsc_site_url;
		} elseif ( '' === $domain_url && 0 === strpos( $gsc_site_url, 'sc-domain:' ) ) {
			$domain_url = 'https://' . substr( $gsc_site_url, 10 );
		}
		return rtrim( $domain_url, '/' );
	}

	/**
	 * Import Nginx/Apache combined access log lines into wp_swa_bot_logs.
	 */
	public static function import_access_log( int $site_id, string $raw_log ): array {
		$base         = self::resolve_site_base( $site_id );
		$lines        = preg_split( '/\r\n|\r|\n/', $raw_log );
		$total_lines  = 0;
		$matched_bots = 0;
		$inserted     = 0;
		$bot_counts   = array();

		// Standard Nginx/Apache combined log regex.
		$pattern = '/^(\S+)\s+\S+\s+\S+\s+\[([^\]]+)\]\s+"([A-Z]+)\s+([^\s"]+)[^"]*"\s+(\d{3})\s+\S+\s+"[^"]*"\s+"([^"]*)"/';

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			++$total_lines;

			if ( ! preg_match( $pattern, $line, $m ) ) {
				continue;
			}

			$ts_raw  = $m[2];
			$req_url = $m[4];
			$status  = (int) $m[5];
			$ua      = $m[6];

			$matched = self::match_bot_user_agent( $ua );
			if ( null === $matched ) {
				continue;
			}

			$path = (string) wp_parse_url( $req_url, PHP_URL_PATH );
			if ( '' === $path ) {
				$path = '/';
			}
			if ( preg_match( '/\.(css|js|png|jpe?g|gif|webp|svg|woff2?|ttf|ico|map)$/i', $path ) ) {
				continue;
			}

			++$matched_bots;
			$dt = date_create_from_format( 'd/M/Y:H:i:s O', $ts_raw );
			if ( false === $dt ) {
				$crawled_at = current_time( 'mysql' );
			} else {
				$crawled_at = $dt->format( 'Y-m-d H:i:s' );
			}

			$full_url = '' !== $base ? ( $base . $path ) : $path;
			$ok       = SWA_DB::insert_bot_log(
				array(
					'site_id'     => $site_id,
					'bot_name'    => $matched['bot_name'],
					'bot_group'   => $matched['bot_group'],
					'url_path'    => $path,
					'full_url'    => $full_url,
					'http_status' => $status,
					'user_agent'  => $ua,
					'source'      => 'access_log',
					'crawled_at'  => $crawled_at,
				)
			);
			if ( $ok ) {
				++$inserted;
				$bn                = $matched['bot_name'];
				$bot_counts[ $bn ] = ( $bot_counts[ $bn ] ?? 0 ) + 1;
			}
		}

		return array(
			'total_lines'  => $total_lines,
			'matched_bots' => $matched_bots,
			'inserted'     => $inserted,
			'bot_counts'   => $bot_counts,
		);
	}

	/**
	 * Run GEO Phase 4 Crawlability & Technical Readiness Audit:
	 * - Bot Matrix (robots.txt rules + live User-Agent HTTP probe)
	 * - Per-URL Technical Readiness (HTTP Status, Canonical, Structured Data, Entity Info, Content Accessibility)
	 */
	public static function run_crawlability_audit( int $site_id ): array {
		$base = self::resolve_site_base( $site_id );
		if ( '' === $base ) {
			return array( 'error' => 'Chưa cấu hình Domain URL cho website này.' );
		}

		// 1. Parse robots.txt for all tracked bots.
		$robots_resp   = wp_remote_get( $base . '/robots.txt', array( 'timeout' => 8, 'sslverify' => false ) );
		$robots_status = is_wp_error( $robots_resp ) ? 0 : (int) wp_remote_retrieve_response_code( $robots_resp );
		$robots_body   = ( 200 === $robots_status ) ? (string) wp_remote_retrieve_body( $robots_resp ) : '';

		$blocks  = array();
		$curr_ua = '';
		foreach ( preg_split( '/\r\n|\r|\n/', $robots_body ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^User-agent:\s*(.+)$/i', $line, $m ) ) {
				$curr_ua = strtolower( trim( $m[1] ) );
			} elseif ( '' !== $curr_ua && preg_match( '/^(Disallow|Allow):\s*(.*)$/i', $line, $m ) ) {
				$blocks[ $curr_ua ][] = array(
					'rule' => strtolower( $m[1] ),
					'path' => trim( $m[2] ),
				);
			}
		}

		// 2. Live User-Agent HTTP Probe per bot against homepage.
		$bot_matrix = array();
		foreach ( self::get_tracked_bots() as $bot_name => $meta ) {
			$ua_key  = strtolower( $bot_name );
			$rules   = $blocks[ $ua_key ] ?? ( $blocks['*'] ?? array() );
			$allowed = true;

			foreach ( $rules as $r ) {
				if ( 'disallow' === $r['rule'] && '/' === $r['path'] ) {
					$allowed = false;
				}
				if ( 'allow' === $r['rule'] && '/' === $r['path'] ) {
					$allowed = true;
				}
			}

			$probe_resp = wp_remote_head(
				$base . '/',
				array(
					'timeout'     => 6,
					'redirection' => 2,
					'sslverify'   => false,
					'headers'     => array( 'User-Agent' => $meta['ua_probe'] ),
				)
			);
			if ( is_wp_error( $probe_resp ) ) {
				$probe_status = 0;
				$probe_note   = $probe_resp->get_error_message();
			} else {
				$probe_status = (int) wp_remote_retrieve_response_code( $probe_resp );
				if ( 405 === $probe_status ) {
					$get_resp     = wp_remote_get(
						$base . '/',
						array(
							'timeout'     => 6,
							'redirection' => 2,
							'sslverify'   => false,
							'headers'     => array( 'User-Agent' => $meta['ua_probe'] ),
						)
					);
					$probe_status = is_wp_error( $get_resp ) ? 0 : (int) wp_remote_retrieve_response_code( $get_resp );
				}
				$probe_note = ( $probe_status >= 200 && $probe_status < 300 )
					? 'Truy cập thực tế OK'
					: ( 403 === $probe_status ? 'Bị Firewall / WAF chặn (403)' : "Phản hồi HTTP {$probe_status}" );
			}

			$bot_matrix[] = array(
				'bot'          => $bot_name,
				'group'        => $meta['group'],
				'group_label'  => $meta['group_label'],
				'purpose'      => $meta['purpose'],
				'robots_allow' => $allowed,
				'robots_src'   => isset( $blocks[ $ua_key ] ) ? 'Quy tắc riêng' : ( isset( $blocks['*'] ) ? 'Theo User-agent: *' : 'Mặc định Allow' ),
				'probe_status' => $probe_status,
				'probe_note'   => $probe_note,
			);
		}

		// 3. Per-URL Technical Readiness (top 15 tracked links, ensuring homepage is included).
		$links     = SWA_DB::get_site_links( $site_id );
		$scan_urls = array();
		$has_home  = false;
		foreach ( array_slice( $links, 0, 15 ) as $lk ) {
			if ( '/' === $lk->path ) {
				$has_home = true;
			}
			$scan_urls[] = array(
				'url'  => (string) $lk->url,
				'path' => (string) $lk->path,
			);
		}
		if ( ! $has_home ) {
			array_unshift(
				$scan_urls,
				array(
					'url'  => $base . '/',
					'path' => '/',
				)
			);
			$scan_urls = array_slice( $scan_urls, 0, 15 );
		}

		$url_checks = array();
		foreach ( $scan_urls as $item ) {
			$url_checks[] = self::inspect_url_technical_readiness( $item['url'], $item['path'] );
		}

		$suggested_robots = "# AI Search & Citation Bots (Khuyến nghị CHO PHÉP để xuất hiện trên ChatGPT Search, Perplexity, Google, Bing)\n"
			. "User-agent: OAI-SearchBot\nAllow: /\n\n"
			. "User-agent: PerplexityBot\nAllow: /\n\n"
			. "User-agent: Claude-SearchBot\nAllow: /\n\n"
			. "User-agent: Googlebot\nAllow: /\n\n"
			. "User-agent: Bingbot\nAllow: /\n\n"
			. "# AI Model Training Bots (Tùy chọn: Allow để tăng nhận diện thương hiệu, hoặc Disallow: / nếu muốn chặn training)\n"
			. "User-agent: GPTBot\nAllow: /\n\n"
			. "User-agent: ClaudeBot\nAllow: /\n\n"
			. "User-agent: Google-Extended\nAllow: /\n";

		$result = array(
			'audited_at'       => current_time( 'mysql' ),
			'robots_status'    => $robots_status,
			'bot_matrix'       => $bot_matrix,
			'url_checks'       => $url_checks,
			'suggested_robots' => $suggested_robots,
		);

		update_post_meta( $site_id, '_swa_geo_phase4_audit', wp_slash( wp_json_encode( $result, JSON_UNESCAPED_UNICODE ) ) );
		self::sync_phase4_actions( $site_id, $result );

		return $result;
	}

	/**
	 * Inspect a single URL for HTTP status, Canonical, Structured Data, Entity Info, and Content Accessibility.
	 */
	private static function inspect_url_technical_readiness( string $url, string $path ): array {
		$resp = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 3,
				'sslverify'   => false,
				'headers'     => array(
					'User-Agent' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; OAI-SearchBot/1.0; +https://openai.com/searchbot',
				),
			)
		);

		if ( is_wp_error( $resp ) ) {
			return array(
				'url'            => $url,
				'path'           => $path,
				'http_status'    => 0,
				'canonical_ok'   => false,
				'canonical_val'  => '',
				'schema_types'   => array(),
				'entity_ok'      => false,
				'entity_notes'   => 'Không kết nối được URL',
				'accessible'     => false,
				'word_count'     => 0,
				'access_note'    => $resp->get_error_message(),
				'issues'         => array( 'Lỗi kết nối: ' . $resp->get_error_message() ),
			);
		}

		$status     = (int) wp_remote_retrieve_response_code( $resp );
		$x_robots   = strtolower( (string) wp_remote_retrieve_header( $resp, 'x-robots-tag' ) );
		$html       = (string) wp_remote_retrieve_body( $resp );
		$issues     = array();

		if ( $status >= 400 || 0 === $status ) {
			$issues[] = "HTTP {$status}";
		}

		// Canonical check.
		$canonical_val = '';
		$canonical_ok  = false;
		if ( preg_match( '/<link[^>]+rel=["\']canonical["\'][^>]+href=["\']([^"\']+)["\']/is', $html, $cm )
			|| preg_match( '/<link[^>]+href=["\']([^"\']+)["\'][^>]+rel=["\']canonical["\']/is', $html, $cm ) ) {
			$canonical_val = trim( $cm[1] );
			$norm_target   = untrailingslashit( strtok( $url, '?' ) );
			$norm_canon    = untrailingslashit( strtok( $canonical_val, '?' ) );
			$canonical_ok  = ( '' !== $canonical_val && 0 === strcasecmp( $norm_target, $norm_canon ) );
		}
		if ( '' === $canonical_val ) {
			$issues[] = 'Thiếu thẻ Canonical';
		} elseif ( ! $canonical_ok ) {
			$issues[] = 'Canonical trỏ sang URL khác';
		}

		// Structured Data & Entity Information check.
		$schema_types = array();
		$has_org      = false;
		$has_contact  = false;
		$has_same_as  = false;
		if ( preg_match_all( '/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $sm ) ) {
			foreach ( $sm[1] as $json_str ) {
				$decoded = json_decode( trim( $json_str ), true );
				if ( ! is_array( $decoded ) ) {
					continue;
				}
				$json_flat = wp_json_encode( $decoded );
				if ( preg_match_all( '/"@type"\s*:\s*"([^"]+)"/', (string) $json_flat, $tm ) ) {
					foreach ( $tm[1] as $tp ) {
						$schema_types[ $tp ] = true;
						if ( in_array( $tp, array( 'Organization', 'LocalBusiness', 'TravelAgency', 'Corporation', 'Person' ), true ) ) {
							$has_org = true;
						}
					}
				}
				if ( false !== stripos( (string) $json_flat, '"sameAs"' ) ) {
					$has_same_as = true;
				}
				if ( false !== stripos( (string) $json_flat, '"telephone"' ) || false !== stripos( (string) $json_flat, '"email"' ) || false !== stripos( (string) $json_flat, '"address"' ) ) {
					$has_contact = true;
				}
			}
		}

		$schema_list  = array_keys( $schema_types );
		$entity_parts = array();
		if ( ! $has_org ) {
			$entity_parts[] = 'Thiếu Organization/LocalBusiness';
		}
		if ( ! $has_contact ) {
			$entity_parts[] = 'Thiếu SĐT/Email/Địa chỉ trong Schema';
		}
		if ( ! $has_same_as ) {
			$entity_parts[] = 'Thiếu sameAs (MXH)';
		}
		$entity_ok    = $has_org && $has_contact;
		$entity_notes = empty( $entity_parts ) ? 'Nhất quán (Org + Contact + sameAs)' : implode( ', ', $entity_parts );
		if ( empty( $schema_list ) ) {
			$issues[] = 'Thiếu Structured Data (JSON-LD)';
		} elseif ( ! $entity_ok ) {
			$issues[] = 'Entity Schema chưa đủ (' . implode( ', ', $entity_parts ) . ')';
		}

		// Content Accessibility (SSR text readable without JS + no noindex).
		$meta_robots = '';
		if ( preg_match( '/<meta[^>]+name=["\']robots["\'][^>]+content=["\']([^"\']+)["\']/is', $html, $mm ) ) {
			$meta_robots = strtolower( trim( $mm[1] ) );
		}
		$is_noindex = ( false !== strpos( $meta_robots, 'noindex' ) || false !== strpos( $x_robots, 'noindex' ) );

		$clean_html = preg_replace( '/<(script|style|noscript|svg)[^>]*>.*?<\/\1>/is', ' ', $html );
		$plain_text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $clean_html ) ) );
		$word_count = '' === $plain_text ? 0 : count( preg_split( '/\s+/', $plain_text ) );

		$accessible  = ( 200 === $status && ! $is_noindex && $word_count >= 80 );
		$access_note = $is_noindex
			? 'Đang gắn NOINDEX'
			: ( $word_count < 80 ? "Nội dung SSR quá ít ({$word_count} từ — có thể cần JS)" : "Đọc tốt ({$word_count} từ SSR)" );

		if ( $is_noindex ) {
			$issues[] = 'Bị chặn bởi NOINDEX';
		} elseif ( $word_count < 80 && 200 === $status ) {
			$issues[] = "Nội dung SSR mỏng ({$word_count} từ)";
		}

		return array(
			'url'           => $url,
			'path'          => $path,
			'http_status'   => $status,
			'canonical_ok'  => $canonical_ok,
			'canonical_val' => $canonical_val,
			'schema_types'  => $schema_list,
			'entity_ok'     => $entity_ok,
			'entity_notes'  => $entity_notes,
			'accessible'    => $accessible,
			'word_count'    => $word_count,
			'access_note'   => $access_note,
			'issues'        => $issues,
		);
	}

	/**
	 * Build real bot crawl report + important uncrawled URLs.
	 */
	public static function get_crawl_report( int $site_id, int $days = 30 ): array {
		global $wpdb;
		$summary = SWA_DB::get_bot_logs_summary( $site_id, $days );

		// Build set of paths crawled by AI Search bots (normalize trailing slash).
		$ai_crawled_set = array();
		foreach ( $summary['ai_search_paths'] as $p ) {
			$norm                    = '/' . trim( (string) $p, '/' );
			$ai_crawled_set[ $norm ] = true;
		}
		$any_crawled_set = array();
		foreach ( $summary['any_bot_paths'] as $p ) {
			$norm                     = '/' . trim( (string) $p, '/' );
			$any_crawled_set[ $norm ] = true;
		}

		// Top 30 important URLs from wp_swa_links + wp_swa_metrics (last 30 days).
		$links_table   = SWA_DB::links_table();
		$metrics_table = SWA_DB::metrics_table();
		$since_date    = gmdate( 'Y-m-d', time() - ( max( 1, $days ) * DAY_IN_SECONDS ) );

		$top_links = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.id, l.url, l.path,
					COALESCE(SUM(m.gsc_clicks), 0) AS clicks,
					COALESCE(SUM(m.gsc_impressions), 0) AS impressions,
					COALESCE(SUM(m.ga4_sessions), 0) AS sessions,
					COALESCE(ROUND(AVG(NULLIF(m.gsc_position, 0)), 1), 0) AS avg_position
				FROM {$links_table} l
				LEFT JOIN {$metrics_table} m ON m.link_id = l.id AND m.metric_date >= %s
				WHERE l.site_id = %d AND l.status = 'active'
				GROUP BY l.id, l.url, l.path
				ORDER BY impressions DESC, sessions DESC, clicks DESC
				LIMIT 30",
				$since_date,
				$site_id
			),
			ARRAY_A
		);

		$uncrawled = array();
		if ( is_array( $top_links ) ) {
			foreach ( $top_links as $row ) {
				$norm = '/' . trim( (string) $row['path'], '/' );
				if ( ! isset( $ai_crawled_set[ $norm ] ) ) {
					$uncrawled[] = array(
						'url'             => (string) $row['url'],
						'path'            => (string) $row['path'],
						'clicks'          => (int) $row['clicks'],
						'impressions'     => (int) $row['impressions'],
						'sessions'        => (int) $row['sessions'],
						'avg_position'    => round( (float) ( $row['avg_position'] ?? 0 ), 1 ),
						'any_bot_crawled' => isset( $any_crawled_set[ $norm ] ),
					);
				}
			}
		}

		return array(
			'days'                     => $days,
			'by_bot'                   => $summary['by_bot'],
			'url_rows'                 => $summary['url_rows'],
			'errors'                   => $summary['errors'],
			'uncrawled_important_urls' => $uncrawled,
		);
	}

	/**
	 * Push critical Phase 4 crawlability & technical readiness issues into Tab 05 Action Plan.
	 */
	private static function sync_phase4_actions( int $site_id, array $result ): void {
		$existing = SWA_DB::get_actions( $site_id );
		$seen     = array();
		foreach ( $existing as $ex ) {
			$seen[ md5( strtolower( $ex['priority'] . '|' . $ex['title'] ) ) ] = true;
		}

		$push = static function ( array $task ) use ( $site_id, &$seen ): void {
			$k = md5( strtolower( $task['priority'] . '|' . $task['title'] ) );
			if ( isset( $seen[ $k ] ) ) {
				return;
			}
			$seen[ $k ]      = true;
			$task['site_id'] = $site_id;
			$task['status']  = 'todo';
			SWA_DB::save_action( $task );
		};

		foreach ( $result['bot_matrix'] ?? array() as $b ) {
			if ( 'ai_search' === ( $b['group'] ?? '' ) && ( empty( $b['robots_allow'] ) || ( (int) $b['probe_status'] >= 400 || 0 === (int) $b['probe_status'] ) ) ) {
				$push(
					array(
						'priority'           => 'P1',
						'title'              => 'Mở quyền truy cập cho AI Search Bot: ' . $b['bot'],
						'evidence'           => 'robots.txt: ' . ( $b['robots_allow'] ? 'Allow' : 'Disallow' ) . ' | HTTP Probe: ' . $b['probe_status'] . ' (' . $b['probe_note'] . ').',
						'target_url'         => '',
						'target_query'       => '',
						'cause'              => $b['bot'] . ' phục vụ tìm kiếm & trích dẫn thời gian thực (khác bot huấn luyện). Nếu bị chặn ở robots.txt hoặc WAF/Cloudflare (403), website sẽ mất hiển thị trên AI Search.',
						'solution'           => 'Cập nhật robots.txt thêm User-agent: ' . $b['bot'] . ' / Allow: / và whitelist User-Agent này trên Cloudflare/WAF nếu trả về 403.',
						'expected_kpi'       => $b['bot'] . ' nhận HTTP 200 và xuất hiện trong Bot Crawl Logs.',
						'measurement_method' => 'Chạy lại Phase 4 Crawlability Audit trong Tab 08.',
					)
				);
			}
		}

		foreach ( $result['url_checks'] ?? array() as $u ) {
			if ( (int) ( $u['http_status'] ?? 0 ) >= 400 || 0 === (int) ( $u['http_status'] ?? 0 ) ) {
				$push(
					array(
						'priority'           => 'P1',
						'title'              => 'Khắc phục lỗi HTTP ' . ( $u['http_status'] ?? 0 ) . ' cho AI Crawler: ' . $u['path'],
						'evidence'           => 'Giả lập OAI-SearchBot truy cập ' . $u['url'] . ' nhận HTTP ' . ( $u['http_status'] ?? 0 ) . '.',
						'target_url'         => $u['url'],
						'target_query'       => '',
						'cause'              => 'AI crawler gặp lỗi HTTP khi đọc trang quan trọng.',
						'solution'           => 'Kiểm tra redirect, permalink hoặc rule firewall chặn bot tại URL này.',
						'expected_kpi'       => 'URL trả về HTTP 200 ổn định cho AI Search bots.',
						'measurement_method' => 'Quét lại Technical Readiness trong Tab 08.',
					)
				);
			} elseif ( empty( $u['entity_ok'] ) ) {
				$push(
					array(
						'priority'           => 'P2',
						'title'              => 'Bổ sung Entity Schema nhất quán: ' . $u['path'],
						'evidence'           => $u['entity_notes'] ?? 'Thiếu thông tin Entity doanh nghiệp.',
						'target_url'         => $u['url'],
						'target_query'       => '',
						'cause'              => 'Thiếu Organization/LocalBusiness/TravelAgency kèm thông tin liên hệ & sameAs khiến AI khó xác thực thương hiệu.',
						'solution'           => 'Bổ sung JSON-LD Organization/TravelAgency đầy đủ name, url, logo, telephone, address, sameAs.',
						'expected_kpi'       => 'Entity Information đạt trạng thái Nhất quán.',
						'measurement_method' => 'Quét lại Technical Readiness trong Tab 08.',
					)
				);
			}
		}
	}

	/**
	 * =========================================================================
	 * GEO PHASE 5: AI SEARCH OPPORTUNITY & ACTION PLAN
	 * =========================================================================
	 */

	/**
	 * Aggregate GEO Phases 1-4 + GA4 AI Referral into 7 actionable GEO opportunity categories.
	 */
	public static function build_phase5_opportunities( int $site_id, int $days = 30, bool $sync_actions = false ): array {
		global $wpdb;

		$base          = self::resolve_site_base( $site_id );
		$fallback_url  = '' !== $base ? ( $base . '/' ) : '';
		$links         = SWA_DB::get_site_links( $site_id );
		$items         = array();
		$counts        = array(
			'brand_missing'    => 0,
			'not_cited'        => 0,
			'competitor_ahead' => 0,
			'inaccurate_ai'    => 0,
			'url_not_crawled'  => 0,
			'low_info_gain'    => 0,
			'low_ai_traffic'   => 0,
		);

		$add_item = static function ( array $item ) use ( &$items, &$counts ): void {
			$cat = $item['category_key'] ?? '';
			if ( isset( $counts[ $cat ] ) ) {
				++$counts[ $cat ];
			}
			$items[] = $item;
		};

		// Load Phase 1, 2, 4, and GA4 AI Referral data.
		$geo_audit = json_decode( (string) get_post_meta( $site_id, '_swa_geo_audit', true ), true );
		$geo_vis   = json_decode( (string) get_post_meta( $site_id, '_swa_geo_visibility', true ), true );
		$geo_p4    = json_decode( (string) get_post_meta( $site_id, '_swa_geo_phase4_audit', true ), true );
		$ai_ref    = json_decode( (string) get_post_meta( $site_id, '_swa_ga4_ai_referral_' . $days, true ), true );
		$crawl_rep = self::get_crawl_report( $site_id, $days );

		$own_host = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( $base, PHP_URL_HOST ) ) );

		// 1, 2, 3, 4 (from Phase 2 Visibility Prompts).
		$vis_rows = is_array( $geo_vis['results'] ?? null ) ? $geo_vis['results'] : array();
		foreach ( $vis_rows as $vr ) {
			$prompt_txt = (string) ( $vr['prompt'] ?? '' );
			if ( '' === $prompt_txt ) {
				continue;
			}
			$matched_url = self::match_prompt_to_url( $prompt_txt, $links, $fallback_url );
			$cited_doms  = is_array( $vr['cited_domains'] ?? null ) ? $vr['cited_domains'] : array();
			$cited_str   = ! empty( $cited_doms ) ? implode( ', ', array_slice( $cited_doms, 0, 4 ) ) : 'Chưa có nguồn trích dẫn';

			if ( empty( $vr['brand_mentioned'] ) ) {
				$add_item(
					array(
						'category_key'       => 'brand_missing',
						'category_label'     => 'Brand không xuất hiện',
						'direction'          => 'Xây dựng Brand Authority',
						'priority'           => 'P1',
						'title'              => '[GEO] Brand chưa xuất hiện với prompt: ' . $prompt_txt,
						'target_url'         => $matched_url,
						'target_query'       => $prompt_txt,
						'evidence'           => 'AI Engine (' . ( $vr['engine'] ?? 'Gemini' ) . ') không nhắc tới thương hiệu. Nguồn trích dẫn hiện tại: ' . $cited_str . '.',
						'cause'              => 'Độ phủ thực thể thương hiệu (Brand Entity) và tín hiệu uy tín ngoài website (PR, TripAdvisor, Google Maps, báo chí) cho chủ đề này còn yếu.',
						'solution'           => 'Xây dựng bài chuyên sâu gắn Brand Entity + bổ sung Schema Organization/sameAs và tăng đề cập thương hiệu trên các nguồn thứ ba uy tín.',
						'expected_kpi'       => 'Brand được AI nhắc tên khi kiểm tra lại prompt này (Brand Mention = Có).',
						'measurement_method' => 'Chạy lại Phase 2 AI Visibility trong Tab 08.',
					)
				);
			} elseif ( empty( $vr['domain_cited'] ) ) {
				$add_item(
					array(
						'category_key'       => 'not_cited',
						'category_label'     => 'Không được AI trích dẫn',
						'direction'          => 'Cải thiện chất lượng nguồn nội dung',
						'priority'           => 'P1',
						'title'              => '[GEO] Nhắc tên nhưng chưa trích dẫn link: ' . $prompt_txt,
						'target_url'         => $matched_url,
						'target_query'       => $prompt_txt,
						'evidence'           => 'AI có nhắc thương hiệu nhưng không gắn link domain. Nguồn được trích: ' . $cited_str . '.',
						'cause'              => 'Trang đích thiếu đoạn trả lời trực tiếp (Direct Answer), bảng giá/thông số chuẩn hoặc thiếu FAQPage Schema để AI lấy làm nguồn trích dẫn.',
						'solution'           => 'Mở Modal "Tối ưu AI" cho URL mục tiêu, chèn đoạn Direct Answer 40–60 từ, bảng tóm tắt HTML và FAQ Schema.',
						'expected_kpi'       => 'Domain xuất hiện trong danh sách Citations của AI.',
						'measurement_method' => 'Chạy lại Phase 2 AI Visibility trong Tab 08.',
					)
				);
			}

			// 3. Competitor ahead.
			$competitors = array();
			foreach ( $cited_doms as $cd ) {
				$clean_cd = strtolower( preg_replace( '/^www\./i', '', (string) $cd ) );
				if ( '' !== $clean_cd && $clean_cd !== $own_host ) {
					$competitors[] = $clean_cd;
				}
			}
			if ( ! empty( $competitors ) && empty( $vr['domain_cited'] ) ) {
				$add_item(
					array(
						'category_key'       => 'competitor_ahead',
						'category_label'     => 'Đối thủ được đề xuất nhiều hơn',
						'direction'          => 'Phân tích khoảng cách nội dung và thương hiệu',
						'priority'           => 'P2',
						'title'              => '[GEO] Đối thủ chiếm trích dẫn AI: ' . implode( ', ', array_slice( $competitors, 0, 2 ) ),
						'target_url'         => $matched_url,
						'target_query'       => $prompt_txt,
						'evidence'           => 'Đối thủ (' . implode( ', ', array_slice( $competitors, 0, 3 ) ) . ') được AI trích dẫn thay vì ' . ( $own_host ?: 'domain của bạn' ) . '.',
						'cause'              => 'Đối thủ có cấu trúc dữ liệu so sánh, độ phủ chủ đề (Topical Coverage) hoặc uy tín nguồn cao hơn cho prompt này.',
						'solution'           => 'Đối chiếu nội dung của đối thủ đang được trích dẫn, bổ sung bảng so sánh, kinh nghiệm thực tế và thông số chi tiết hơn.',
						'expected_kpi'       => 'Domain lọt Top nguồn trích dẫn cạnh tranh trực tiếp với đối thủ.',
						'measurement_method' => 'Theo dõi Bảng xếp hạng Nguồn trích dẫn ở Phase 2.',
					)
				);
			}
		}

		// 4. AI cung cấp thông tin sai / thiếu nguồn chính thức (from Phase 3 factual_accuracy & entity_clarity + Phase 4 entity_ok).
		$opt_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE %s",
				$site_id,
				$wpdb->esc_like( '_swa_geo_opt_' ) . '%'
			),
			ARRAY_A
		);
		$low_ig_urls = array();
		if ( is_array( $opt_rows ) ) {
			foreach ( $opt_rows as $orow ) {
				$opt = json_decode( (string) $orow['meta_value'], true );
				if ( ! is_array( $opt ) || empty( $opt['url'] ) ) {
					continue;
				}
				$cs       = is_array( $opt['criteria_scores'] ?? null ) ? $opt['criteria_scores'] : array();
				$fact_sc  = (int) ( $cs['factual_accuracy']['score'] ?? 100 );
				$ent_sc   = (int) ( $cs['entity_clarity']['score'] ?? 100 );
				$ig_sc    = (int) ( $cs['information_gain']['score'] ?? 100 );
				$opt_url  = (string) $opt['url'];
				$opt_path = (string) wp_parse_url( $opt_url, PHP_URL_PATH );

				if ( $fact_sc < 70 || $ent_sc < 70 ) {
					$add_item(
						array(
							'category_key'       => 'inaccurate_ai',
							'category_label'     => 'AI cung cấp thông tin sai',
							'direction'          => 'Cải thiện nguồn thông tin chính thức',
							'priority'           => 'P1',
							'title'              => '[GEO] Nguy cơ AI hiểu sai thông tin chính thức: ' . ( $opt_path ?: $opt_url ),
							'target_url'         => $opt_url,
							'target_query'       => '',
							'evidence'           => "Độ chính xác thông tin: {$fact_sc}/100 | Độ rõ ràng thực thể: {$ent_sc}/100. " . ( $cs['factual_accuracy']['note'] ?? '' ),
							'cause'              => 'Thông tin giá, lịch trình, địa chỉ hoặc thực thể thương hiệu chưa được chuẩn hóa rõ ràng trên trang chính thức & JSON-LD.',
							'solution'           => 'Cập nhật số liệu mới nhất (giá vé, giờ mở cửa, liên hệ chính thức), bổ sung Schema Organization/TravelAgency và /llms.txt làm nguồn chuẩn.',
							'expected_kpi'       => 'Factual Accuracy & Entity Clarity đạt >= 80/100.',
							'measurement_method' => 'Chạy lại "Tạo lại bằng AI" ở Phase 3 & kiểm tra Phase 4.',
						)
					);
				}

				if ( $ig_sc < 75 ) {
					$low_ig_urls[ $opt_url ] = true;
					$add_item(
						array(
							'category_key'       => 'low_info_gain',
							'category_label'     => 'Nội dung thiếu thông tin độc đáo',
							'direction'          => 'Bổ sung dữ liệu và kinh nghiệm thực tế',
							'priority'           => 'P2',
							'title'              => '[GEO] Bổ sung Information Gain (dữ liệu thực tế): ' . ( $opt_path ?: $opt_url ),
							'target_url'         => $opt_url,
							'target_query'       => '',
							'evidence'           => "Điểm Information Gain: {$ig_sc}/100. " . ( $cs['information_gain']['note'] ?? '' ),
							'cause'              => 'Nội dung còn chung chung, thiếu trải nghiệm thực tế (first-hand), số liệu khảo sát hoặc mẹo địa phương độc quyền.',
							'solution'           => 'Chèn các gợi ý Information Gain đã sinh ở Phase 3 (lưu ý thời tiết, khung giờ vắng khách, bảng giá thực tế, ảnh/review thật).',
							'expected_kpi'       => 'Điểm Information Gain đạt >= 80/100.',
							'measurement_method' => 'Chấm lại 8 tiêu chí GEO Phase 3.',
						)
					);
				}
			}
		}

		// Also catch Phase 1 URLs missing concrete facts if not already flagged in Phase 3.
		foreach ( array_slice( is_array( $geo_audit['urls'] ?? null ) ? $geo_audit['urls'] : array(), 0, 10 ) as $u ) {
			$u_url = (string) ( $u['url'] ?? '' );
			if ( '' !== $u_url && empty( $u['has_facts'] ) && ! isset( $low_ig_urls[ $u_url ] ) ) {
				$add_item(
					array(
						'category_key'       => 'low_info_gain',
						'category_label'     => 'Nội dung thiếu thông tin độc đáo',
						'direction'          => 'Bổ sung dữ liệu và kinh nghiệm thực tế',
						'priority'           => 'P2',
						'title'              => '[GEO] Thiếu số liệu & kinh nghiệm thực tế: ' . ( $u['path'] ?? $u_url ),
						'target_url'         => $u_url,
						'target_query'       => '',
						'evidence'           => 'Phase 1 GEO Audit ghi nhận trang thiếu bảng giá, thời lượng, khoảng cách hoặc số liệu thực tế.',
						'cause'              => 'AI ưu tiên trích dẫn các trang có dữ liệu định lượng và kinh nghiệm thực tế rõ ràng.',
						'solution'           => 'Bổ sung bảng giá/thời gian chi tiết và kinh nghiệm thực tế bằng công cụ "Tối ưu AI" ở Tab 08.',
						'expected_kpi'       => 'GEO Score tăng >= 75/100.',
						'measurement_method' => 'Quét lại GEO Audit Phase 1.',
					)
				);
			}
		}

		// 5. URL không được AI truy cập (from Phase 4 bot matrix, HTTP errors & uncrawled important URLs).
		foreach ( is_array( $geo_p4['bot_matrix'] ?? null ) ? $geo_p4['bot_matrix'] : array() as $b ) {
			if ( 'ai_search' === ( $b['group'] ?? '' ) && ( empty( $b['robots_allow'] ) || (int) ( $b['probe_status'] ?? 0 ) >= 400 || 0 === (int) ( $b['probe_status'] ?? 0 ) ) ) {
				$add_item(
					array(
						'category_key'       => 'url_not_crawled',
						'category_label'     => 'URL không được AI truy cập',
						'direction'          => 'Kiểm tra crawler và technical SEO',
						'priority'           => 'P1',
						'title'              => '[GEO] Bot ' . $b['bot'] . ' bị chặn truy cập website',
						'target_url'         => $fallback_url,
						'target_query'       => '',
						'evidence'           => 'robots.txt: ' . ( $b['robots_allow'] ? 'Allow' : 'Disallow' ) . ' | HTTP Probe: ' . ( $b['probe_status'] ?? 0 ) . '.',
						'cause'              => 'robots.txt hoặc WAF/Cloudflare đang chặn AI Search bot (' . $b['bot'] . ').',
						'solution'           => 'Cập nhật robots.txt cho phép ' . $b['bot'] . ' và mở whitelist trên Firewall/Cloudflare.',
						'expected_kpi'       => 'HTTP Probe = 200 và xuất hiện lượt crawl trong Bot Logs.',
						'measurement_method' => 'Kiểm tra lại Phase 4 Ma trận Bot.',
					)
				);
			}
		}
		foreach ( array_slice( is_array( $crawl_rep['uncrawled_important_urls'] ?? null ) ? $crawl_rep['uncrawled_important_urls'] : array(), 0, 5 ) as $uu ) {
			$impr_fmt   = number_format_i18n( (int) $uu['impressions'] );
			$sess_fmt   = number_format_i18n( (int) $uu['sessions'] );
			$clicks_fmt = number_format_i18n( (int) $uu['clicks'] );
			$pos_fmt    = ! empty( $uu['avg_position'] ) ? number_format( (float) $uu['avg_position'], 1 ) : '—';

			$add_item(
				array(
					'category_key'       => 'url_not_crawled',
					'category_label'     => 'Chưa ghi nhận AI Search Bot crawl',
					'direction'          => 'Kiểm tra crawler, technical SEO & khả năng phát hiện URL',
					'priority'           => 'P2',
					'title'              => '[GEO] Chưa ghi nhận hoạt động crawl từ AI Search Bot: ' . $uu['path'],
					'target_url'         => $uu['url'],
					'target_query'       => '',
					'evidence'           => "Google Search Impressions: {$impr_fmt} | GA4 Sessions: {$sess_fmt} | Google Clicks: {$clicks_fmt} | Average Position: {$pos_fmt} | OAI-SearchBot: 0 lượt | PerplexityBot: 0 lượt ({$days} ngày gần nhất).",
					'cause'              => "Chưa ghi nhận hoạt động truy cập từ OAI-SearchBot và PerplexityBot trong {$days} ngày gần nhất. Cần kiểm tra khả năng truy cập, chính sách robots.txt, cấu trúc nội dung và khả năng phát hiện URL của các hệ thống AI Search.",
					'solution'           => "1. Kiểm tra robots.txt, HTTP Status, Canonical và khả năng render nội dung HTML. 2. Kiểm tra quyền truy cập của OAI-SearchBot và PerplexityBot. 3. Kiểm tra Sitemap và triển khai llms.txt nếu phù hợp. 4. Tăng Internal Link từ Homepage và các trang Pillar liên quan. 5. Tối ưu cấu trúc nội dung để hỗ trợ AI hiểu và trích xuất thông tin. 6. Thiết lập theo dõi Bot Log và xác minh danh tính bot truy cập.",
					'expected_kpi'       => 'Technical Readiness: URL truy cập bình thường | AI Crawling: >= 1 lượt hợp lệ từ OAI-SearchBot/PerplexityBot | AI Visibility & Referral Traffic: theo dõi xuất hiện, trích dẫn & traffic AI.',
					'measurement_method' => "Before: 0 lượt crawl trong {$days} ngày. After: Đo bằng Bot Access Log sau triển khai; theo dõi định kỳ AI Referral & AI Citation. Lưu ý: Có lượt crawl không đồng nghĩa website đã được AI lập chỉ mục hoặc trích dẫn.",
				)
			);
		}

		// 6. AI referral traffic thấp (from GA4 AI Referral).
		$ai_sessions = 0;
		$ai_events   = 0;
		if ( is_array( $ai_ref ) ) {
			foreach ( $ai_ref as $ar ) {
				$ai_sessions += (int) ( $ar['sessions'] ?? 0 );
				$ai_events   += (int) ( $ar['key_events'] ?? 0 );
			}
		}
		if ( $ai_sessions < 20 || ( $ai_sessions > 0 && 0 === $ai_events ) ) {
			$add_item(
				array(
					'category_key'       => 'low_ai_traffic',
					'category_label'     => 'AI referral traffic thấp',
					'direction'          => 'Phân tích nguồn giới thiệu và khả năng chuyển đổi',
					'priority'           => 'P3',
					'title'              => 0 === $ai_events && $ai_sessions > 0
						? '[GEO] Traffic từ AI chưa tạo chuyển đổi (0 Key Events)'
						: '[GEO] Lượng truy cập từ AI Referral còn thấp (' . $ai_sessions . ' sessions)',
					'target_url'         => $fallback_url,
					'target_query'       => '',
					'evidence'           => "GA4 ({$days} ngày): {$ai_sessions} AI Referral Sessions, {$ai_events} Key Events.",
					'cause'              => $ai_sessions < 20
						? 'Website chưa xuất hiện nhiều trong câu trả lời có link của ChatGPT/Perplexity hoặc thiếu các trang so sánh/bảng giá thu hút click.'
						: 'Người dùng từ AI vào trang nhưng chưa thấy CTA đặt tour/WhatsApp/bảng giá nổi bật để chuyển đổi.',
					'solution'           => 'Tối ưu CTA đầu trang cho các landing page nhận traffic AI và đẩy mạnh trích dẫn ở các prompt có ý định đặt tour (Transactional).',
					'expected_kpi'       => 'Tăng AI Referral Sessions >= 30% và đạt tỷ lệ chuyển đổi >= 2% từ nguồn AI.',
					'measurement_method' => 'Theo dõi thẻ GA4 AI Referral trong Tab 08.',
				)
			);
		}

		// Sync all generated Phase 5 tasks into Tab 04 Action Plan if requested.
		if ( $sync_actions && ! empty( $items ) ) {
			$existing = SWA_DB::get_actions( $site_id );
			$seen     = array();
			foreach ( $existing as $ex ) {
				$seen[ md5( strtolower( $ex['priority'] . '|' . $ex['title'] ) ) ] = true;
			}
			foreach ( $items as $task ) {
				$k = md5( strtolower( $task['priority'] . '|' . $task['title'] ) );
				if ( isset( $seen[ $k ] ) ) {
					continue;
				}
				$seen[ $k ] = true;
				SWA_DB::save_action(
					array(
						'site_id'            => $site_id,
						'priority'           => $task['priority'],
						'status'             => 'todo',
						'title'              => $task['title'],
						'evidence'           => $task['evidence'],
						'target_url'         => $task['target_url'],
						'target_query'       => $task['target_query'],
						'cause'              => $task['cause'],
						'solution'           => $task['solution'],
						'expected_kpi'       => $task['expected_kpi'],
						'measurement_method' => $task['measurement_method'],
					)
				);
			}
		}

		return array(
			'generated_at' => current_time( 'mysql' ),
			'total'        => count( $items ),
			'counts'       => $counts,
			'items'        => $items,
		);
	}

	/**
	 * Match a prompt string to the most relevant tracked URL by keyword overlap.
	 */
	private static function match_prompt_to_url( string $prompt, array $links, string $fallback_url ): string {
		$tokens = preg_split( '/[\s,.;:!?\/\-_]+/u', mb_strtolower( $prompt ) );
		$tokens = array_values(
			array_filter(
				is_array( $tokens ) ? $tokens : array(),
				static fn( $t ) => mb_strlen( $t ) >= 3
			)
		);
		if ( empty( $tokens ) || empty( $links ) ) {
			return $fallback_url;
		}

		$best_url   = $fallback_url;
		$best_score = 0;
		foreach ( $links as $lk ) {
			$hay = mb_strtolower( (string) $lk->path . ' ' . (string) $lk->label );
			$sc  = 0;
			foreach ( $tokens as $tk ) {
				if ( false !== mb_strpos( $hay, $tk ) ) {
					++$sc;
				}
			}
			if ( $sc > $best_score ) {
				$best_score = $sc;
				$best_url   = (string) $lk->url;
			}
		}
		return $best_url;
	}
}
