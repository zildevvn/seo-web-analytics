<?php
/**
 * Technical SEO Analyzer:
 * - robots.txt & sitemap.xml checks
 * - Redirect chain tracer (301/302)
 * - Canonical, Meta Robots (noindex), Schema @type validation
 * - GSC URL Inspection API (Indexing & Mobile Usability)
 * - PageSpeed Insights API (Core Web Vitals: LCP, INP, CLS)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWA_Technical {

	/**
	 * Run Technical SEO audit for a site_id and cache in post meta.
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

		$robots  = '' !== $base ? self::check_robots( $base ) : array( 'status' => 0, 'issues' => array( 'Chưa có Domain URL' ) );
		$sitemap = '' !== $base ? self::check_sitemap( $base, $robots['sitemaps'] ?? array() ) : array( 'status' => 0, 'issues' => array( 'Chưa có Domain URL' ) );
		$https_redirect = '' !== $base ? self::check_https_redirect( $base ) : array( 'status' => 'not-measured' );
		$llms_txt       = '' !== $base ? self::check_llms_txt( $base ) : array( 'status' => 0, 'exists' => false );

		$token = SWA_Google_Auth::get_access_token( $site_id );
		if ( is_wp_error( $token ) ) {
			$token = '';
		}

		// Core Web Vitals on homepage (or first tracked URL).
		$links   = SWA_DB::get_site_links( $site_id );
		$cwv_url = '' !== $base ? $base . '/' : ( ! empty( $links ) ? (string) $links[0]->url : '' );
		$cwv     = '' !== $cwv_url ? self::check_cwv( $cwv_url ) : array();

		// URL-level technical checks (redirects, canonical, noindex, schema, GSC index status).
		$url_checks = array();
		$slice      = array_slice( $links, 0, $url_limit );
		foreach ( $slice as $idx => $link ) {
			$inspect = ( '' !== $token && '' !== $gsc_site_url && $idx < 5 )
				? self::inspect_gsc_url( $token, (string) $link->url, $gsc_site_url )
				: array();
			$url_checks[] = self::check_url_technical( (string) $link->url, (string) $link->path, $inspect );
		}

		$audit_report = self::build_weighted_audit_report( $robots, $sitemap, $url_checks, $cwv, $https_redirect, $llms_txt );

		$result = array(
			'audited_at'     => current_time( 'mysql' ),
			'robots'         => $robots,
			'sitemap'        => $sitemap,
			'https_redirect' => $https_redirect,
			'llms_txt'       => $llms_txt,
			'cwv'            => $cwv,
			'urls'           => $url_checks,
			'audit_report'   => $audit_report,
		);

		update_post_meta( $site_id, '_swa_technical_audit', wp_slash( wp_json_encode( $result, JSON_UNESCAPED_UNICODE ) ) );
		self::sync_technical_actions( $site_id, $result );
		return $result;
	}

	/**
	 * Auto-push critical Technical SEO issues into Tab 05 Action Plan (P1).
	 */
	private static function sync_technical_actions( int $site_id, array $result ): void {
		$existing     = SWA_DB::get_actions( $site_id );
		$existing_url = array();
		foreach ( $existing as $ex ) {
			$norm_u = '' !== $ex['target_url'] ? SWA_Sync::normalize_path( $ex['target_url'] ) : '';
			$k      = md5( strtolower( $ex['priority'] . '|' . $norm_u . '|' . $ex['title'] ) );
			$existing_url[ $k ] = $ex;
		}

		$push = static function ( array $task ) use ( $site_id, &$existing_url ): void {
			$norm_u = ! empty( $task['target_url'] ) ? SWA_Sync::normalize_path( $task['target_url'] ) : '';
			$k      = md5( strtolower( $task['priority'] . '|' . $norm_u . '|' . $task['title'] ) );
			if ( isset( $existing_url[ $k ] ) ) {
				return;
			}
			$existing_url[ $k ] = true;
			$task['site_id']    = $site_id;
			$task['status']     = 'todo';
			SWA_DB::save_action( $task );
		};

		if ( ! empty( $result['robots']['issues'] ) ) {
			$push(
				array(
					'priority'           => 'P1',
					'title'              => 'Lỗi kỹ thuật robots.txt',
					'evidence'           => implode( '; ', $result['robots']['issues'] ),
					'target_url'         => $result['robots']['url'] ?? '',
					'target_query'       => '',
					'cause'              => 'File robots.txt thiếu khai báo Sitemap hoặc đang chặn Googlebot.',
					'solution'           => 'Mở Rank Math → General Settings → Edit robots.txt, gỡ bỏ dòng Disallow: / (nếu có) và thêm dòng Sitemap: https://domain/sitemap_index.xml.',
					'expected_kpi'       => 'robots.txt trả về HTTP 200 và không chặn Googlebot.',
					'measurement_method' => 'Quét lại Tab 08 sau khi sửa để xác nhận trạng thái Hợp lệ.',
				)
			);
		}

		if ( ! empty( $result['sitemap']['issues'] ) ) {
			$push(
				array(
					'priority'           => 'P1',
					'title'              => 'Lỗi Sitemap XML / URL lỗi trong Sitemap',
					'evidence'           => implode( '; ', $result['sitemap']['issues'] ),
					'target_url'         => $result['sitemap']['url'] ?? '',
					'target_query'       => '',
					'cause'              => 'Sitemap XML không tồn tại, rỗng hoặc chứa URL trả về 4xx/5xx/redirect.',
					'solution'           => 'Kiểm tra Rank Math → Sitemap Settings, lưu lại Permalinks (Settings → Permalinks) và loại bỏ URL lỗi khỏi Sitemap.',
					'expected_kpi'       => 'Sitemap XML trả về HTTP 200 và 100% URL mẫu trả về HTTP 200.',
					'measurement_method' => 'Quét lại Tab 08 sau khi sửa để xác nhận Sitemap hợp lệ.',
				)
			);
		}

		foreach ( $result['urls'] ?? array() as $u ) {
			if ( empty( $u['issues'] ) ) {
				continue;
			}
			// Skip intentional noindex on checkout/cart pages.
			$p = SWA_Sync::normalize_path( (string) $u['path'] );
			if ( false !== strpos( $p, 'checkout' ) || false !== strpos( $p, 'cart' ) ) {
				continue;
			}

			$push(
				array(
					'priority'           => 'P1',
					'title'              => 'Lỗi Technical SEO: ' . $u['path'],
					'evidence'           => implode( '; ', $u['issues'] ) . ' | Chain: ' . ( $u['chain'] ?? '' ),
					'target_url'         => $u['url'],
					'target_query'       => '',
					'cause'              => 'Cấu hình Meta Robots (noindex), Canonical, Redirect hoặc trạng thái Index trên Google gặp sự cố.',
					'solution'           => ! empty( $u['fixes'] ) ? implode( ' ', $u['fixes'] ) : 'Kiểm tra lại cấu hình SEO On-page và gửi Request Indexing trong GSC.',
					'expected_kpi'       => 'URL sạch lỗi kỹ thuật, HTTP 200, Canonical chuẩn và được Google Index (PASS).',
					'measurement_method' => 'Bấm Quét Technical SEO trên Tab 08 sau khi sửa để xác nhận hết cảnh báo.',
				)
			);
		}
	}

	/**
	 * Check robots.txt status, disallow-all rule, AI bot directives, and sitemap directives.
	 */
	private static function check_robots( string $base ): array {
		$url  = $base . '/robots.txt';
		$resp = wp_remote_get( $url, array( 'timeout' => 8, 'sslverify' => false ) );
		if ( is_wp_error( $resp ) ) {
			return array( 'url' => $url, 'status' => 0, 'sitemaps' => array(), 'disallow_all' => false, 'ai_crawlers' => array(), 'issues' => array( $resp->get_error_message() ) );
		}

		$status       = (int) wp_remote_retrieve_response_code( $resp );
		$body         = (string) wp_remote_retrieve_body( $resp );
		$sitemaps     = array();
		$issues       = array();
		$disallow_all = false;
		$ai_bots      = array( 'GPTBot', 'OAI-SearchBot', 'ClaudeBot', 'PerplexityBot', 'Google-Extended' );
		$ai_crawlers  = array();

		if ( 200 !== $status ) {
			$issues[] = "HTTP {$status} (Không tìm thấy robots.txt)";
		} else {
			// Parse robots.txt into rule groups: consecutive User-agent lines share the directives that follow.
			$groups       = array();
			$cur_agents   = array();
			$cur_rules    = array();
			$in_rules     = false;
			$lines        = preg_split( '/\r\n|\r|\n/', $body );
			foreach ( $lines as $raw_line ) {
				$line = trim( (string) preg_replace( '/#.*$/', '', $raw_line ) );
				if ( '' === $line ) {
					continue;
				}
				if ( preg_match( '/^User-agent:\s*(.+)$/i', $line, $um ) ) {
					if ( $in_rules && ! empty( $cur_agents ) ) {
						$groups[]   = array( 'agents' => $cur_agents, 'rules' => $cur_rules );
						$cur_agents = array();
						$cur_rules  = array();
						$in_rules   = false;
					}
					$cur_agents[] = strtolower( trim( $um[1] ) );
				} elseif ( preg_match( '/^(Disallow|Allow):\s*(.*)$/i', $line, $dm ) ) {
					$in_rules    = true;
					$cur_rules[] = array( 'type' => strtolower( $dm[1] ), 'path' => trim( $dm[2] ) );
				}
			}
			if ( ! empty( $cur_agents ) ) {
				$groups[] = array( 'agents' => $cur_agents, 'rules' => $cur_rules );
			}

			foreach ( $groups as $grp ) {
				if ( in_array( '*', $grp['agents'], true ) ) {
					$has_disallow_root = false;
					$has_allow_root    = false;
					foreach ( $grp['rules'] as $rl ) {
						if ( 'disallow' === $rl['type'] && '/' === $rl['path'] ) {
							$has_disallow_root = true;
						} elseif ( 'allow' === $rl['type'] && '/' === $rl['path'] ) {
							$has_allow_root = true;
						}
					}
					if ( $has_disallow_root && ! $has_allow_root ) {
						$disallow_all = true;
						$issues[]     = 'CẢNH BÁO: robots.txt đang Disallow: / (chặn toàn bộ bot!)';
						break;
					}
				}
			}

			if ( preg_match_all( '/^Sitemap:\s*(.+)$/im', $body, $m ) ) {
				foreach ( $m[1] as $sm ) {
					$sitemaps[] = trim( $sm );
				}
			} else {
				$issues[] = 'Chưa khai báo dòng Sitemap: trong robots.txt';
			}

			// Parse per-bot blocks for AI search crawlers (from claude-seo seo-geo).
			foreach ( $ai_bots as $bot ) {
				$bot_lo  = strtolower( $bot );
				$matched = null;
				foreach ( $groups as $grp ) {
					if ( in_array( $bot_lo, $grp['agents'], true ) ) {
						$matched = $grp;
						break;
					}
				}
				if ( null !== $matched ) {
					$bot_blocked = false;
					foreach ( $matched['rules'] as $rl ) {
						if ( 'disallow' === $rl['type'] && '/' === $rl['path'] ) {
							$bot_blocked = true;
						} elseif ( 'allow' === $rl['type'] && '/' === $rl['path'] ) {
							$bot_blocked = false;
						}
					}
					$ai_crawlers[ $bot ] = $bot_blocked ? 'blocked' : 'allowed';
				} else {
					$ai_crawlers[ $bot ] = $disallow_all ? 'blocked' : 'default';
				}
			}
		}

		return array(
			'url'          => $url,
			'status'       => $status,
			'sitemaps'     => $sitemaps,
			'disallow_all' => $disallow_all,
			'ai_crawlers'  => $ai_crawlers,
			'issues'       => $issues,
		);
	}

	/**
	 * Check sitemap_index.xml or sitemap.xml and sample submitted URLs for HTTP 200 (technical-seo.md).
	 */
	private static function check_sitemap( string $base, array $from_robots = array() ): array {
		$candidates = array_merge( $from_robots, array( $base . '/sitemap_index.xml', $base . '/wp-sitemap.xml', $base . '/sitemap.xml' ) );
		$candidates = array_values( array_unique( $candidates ) );

		foreach ( $candidates as $sm_url ) {
			$resp = wp_remote_get( $sm_url, array( 'timeout' => 8, 'sslverify' => false ) );
			if ( is_wp_error( $resp ) ) {
				continue;
			}
			$status = (int) wp_remote_retrieve_response_code( $resp );
			$body   = (string) wp_remote_retrieve_body( $resp );
			if ( 200 === $status && ( false !== stripos( $body, '<urlset' ) || false !== stripos( $body, '<sitemapindex' ) ) ) {
				$locs      = array();
				if ( preg_match_all( '/<loc>\s*([^<\s]+)\s*<\/loc>/i', $body, $lm ) ) {
					$locs = $lm[1];
				}
				$loc_count = count( $locs );
				$issues    = 0 === $loc_count ? array( 'Sitemap rỗng (0 URL)' ) : array();

				// Sample up to 5 page URLs (fetching up to 2 child sitemaps if this is a sitemapindex).
				$page_urls = array();
				if ( false !== stripos( $body, '<sitemapindex' ) ) {
					foreach ( array_slice( $locs, 0, 2 ) as $child_sm ) {
						$c_resp = wp_remote_get( trim( $child_sm ), array( 'timeout' => 6, 'sslverify' => false ) );
						if ( ! is_wp_error( $c_resp ) && 200 === (int) wp_remote_retrieve_response_code( $c_resp ) ) {
							$c_body = (string) wp_remote_retrieve_body( $c_resp );
							if ( preg_match_all( '/<loc>\s*([^<\s]+)\s*<\/loc>/i', $c_body, $clm ) ) {
								foreach ( array_slice( $clm[1], 0, 3 ) as $pu ) {
									$page_urls[] = trim( $pu );
								}
							}
						}
					}
				} else {
					$page_urls = array_slice( $locs, 0, 5 );
				}

				$sampled = array();
				$bad_cnt = 0;
				foreach ( array_slice( array_unique( $page_urls ), 0, 5 ) as $su ) {
					$h_resp = wp_remote_head( $su, array( 'timeout' => 5, 'redirection' => 0, 'sslverify' => false ) );
					$h_code = is_wp_error( $h_resp ) ? 0 : (int) wp_remote_retrieve_response_code( $h_resp );
					if ( 405 === $h_code ) {
						$g_resp = wp_remote_get( $su, array( 'timeout' => 5, 'redirection' => 0, 'sslverify' => false ) );
						$h_code = is_wp_error( $g_resp ) ? 0 : (int) wp_remote_retrieve_response_code( $g_resp );
					}
					$sampled[] = array( 'url' => $su, 'status' => $h_code );
					if ( 200 !== $h_code ) {
						++$bad_cnt;
					}
				}

				if ( $bad_cnt > 0 ) {
					$issues[] = "Phát hiện {$bad_cnt}/" . count( $sampled ) . ' URL mẫu trong Sitemap không trả về HTTP 200';
				}

				return array(
					'url'          => $sm_url,
					'status'       => $status,
					'loc_count'    => $loc_count,
					'sampled_urls' => $sampled,
					'issues'       => $issues,
				);
			}
		}

		return array(
			'url'          => $candidates[0] ?? '',
			'status'       => 404,
			'loc_count'    => 0,
			'sampled_urls' => array(),
			'issues'       => array( 'Không tìm thấy Sitemap XML hợp lệ' ),
		);
	}

	/**
	 * Check HTTP -> HTTPS redirect enforcement (technical-seo.md).
	 */
	private static function check_https_redirect( string $base ): array {
		if ( 0 !== stripos( $base, 'https://' ) ) {
			return array( 'status' => 'fail', 'code' => 0, 'detail' => 'Domain không dùng HTTPS' );
		}
		$http_url = 'http://' . substr( $base, 8 ) . '/';
		$resp     = wp_remote_head( $http_url, array( 'timeout' => 6, 'redirection' => 0, 'sslverify' => false ) );
		if ( is_wp_error( $resp ) ) {
			return array( 'status' => 'not-measured', 'code' => 0, 'detail' => $resp->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		$loc  = (string) wp_remote_retrieve_header( $resp, 'location' );
		$ok   = in_array( $code, array( 301, 302, 307, 308 ), true ) && 0 === stripos( $loc, 'https://' );
		return array(
			'status' => $ok ? 'pass' : ( 200 === $code ? 'fail' : 'warn' ),
			'code'   => $code,
			'target' => $loc,
			'detail' => $ok ? "HTTP {$code} → HTTPS" : "HTTP trả về {$code}" . ( $loc ? " → {$loc}" : ' (không chuyển hướng HTTPS)' ),
		);
	}

	/**
	 * Check /llms.txt presence for AI/GEO readiness (claude-seo & seo-audit-skill).
	 */
	private static function check_llms_txt( string $base ): array {
		$url  = $base . '/llms.txt';
		$resp = wp_remote_get( $url, array( 'timeout' => 6, 'sslverify' => false ) );
		if ( is_wp_error( $resp ) ) {
			return array( 'url' => $url, 'status' => 0, 'exists' => false );
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		$body = trim( (string) wp_remote_retrieve_body( $resp ) );
		$ok   = 200 === $code && strlen( $body ) > 20 && false === stripos( $body, '<html' );
		return array(
			'url'    => $url,
			'status' => $code,
			'exists' => $ok,
			'bytes'  => strlen( $body ),
		);
	}

	/**
	 * Inspect URL Indexing & Mobile Usability via GSC URL Inspection API.
	 */
	private static function inspect_gsc_url( string $token, string $inspection_url, string $site_url ): array {
		$endpoint = 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect';
		$resp     = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 12,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'inspectionUrl' => $inspection_url,
						'siteUrl'       => $site_url,
					)
				),
			)
		);

		if ( is_wp_error( $resp ) ) {
			return array( 'error' => $resp->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $resp );
		$body = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( 200 !== $code || ! is_array( $body ) ) {
			return array( 'error' => $body['error']['message'] ?? "HTTP {$code}" );
		}

		$idx = $body['inspectionResult']['indexStatusResult'] ?? array();
		$mob = $body['inspectionResult']['mobileUsabilityResult'] ?? array();

		return array(
			'verdict'        => $idx['verdict'] ?? 'UNKNOWN',
			'coverage_state' => $idx['coverageState'] ?? '',
			'last_crawl'     => $idx['lastCrawlTime'] ?? '',
			'mobile_verdict' => $mob['verdict'] ?? 'UNKNOWN',
		);
	}

	/**
	 * Fetch Core Web Vitals (Mobile) via Google PageSpeed Insights API.
	 */
	private static function check_cwv( string $url ): array {
		$api_key  = trim( (string) get_option( 'swa_psi_api_key', '' ) );
		$endpoint = add_query_arg(
			array_filter(
				array(
					'url'      => $url,
					'strategy' => 'mobile',
					'category' => 'performance',
					'key'      => $api_key,
				)
			),
			'https://www.googleapis.com/pagespeedonline/v5/runPagespeed'
		);

		$resp = wp_remote_get( $endpoint, array( 'timeout' => 25 ) );
		if ( is_wp_error( $resp ) ) {
			return array( 'url' => $url, 'error' => $resp->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $resp );
		$body = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( 200 !== $code || empty( $body['lighthouseResult'] ) ) {
			return array( 'url' => $url, 'error' => $body['error']['message'] ?? "PSI HTTP {$code}" );
		}

		$lh     = $body['lighthouseResult'];
		$audits = $lh['audits'] ?? array();
		$score  = isset( $lh['categories']['performance']['score'] ) ? round( (float) $lh['categories']['performance']['score'] * 100 ) : 0;

		return array(
			'url'     => $url,
			'score'   => $score,
			'lcp'     => $audits['largest-contentful-paint']['displayValue'] ?? '—',
			'lcp_ms'  => isset( $audits['largest-contentful-paint']['numericValue'] ) ? (float) $audits['largest-contentful-paint']['numericValue'] : null,
			'inp'     => $audits['interaction-to-next-paint']['displayValue'] ?? ( $audits['total-blocking-time']['displayValue'] ?? '—' ),
			'inp_ms'  => isset( $audits['interaction-to-next-paint']['numericValue'] ) ? (float) $audits['interaction-to-next-paint']['numericValue'] : ( isset( $audits['total-blocking-time']['numericValue'] ) ? (float) $audits['total-blocking-time']['numericValue'] : null ),
			'cls'     => $audits['cumulative-layout-shift']['displayValue'] ?? '—',
			'cls_val' => isset( $audits['cumulative-layout-shift']['numericValue'] ) ? (float) $audits['cumulative-layout-shift']['numericValue'] : null,
			'fcp'     => $audits['first-contentful-paint']['displayValue'] ?? '—',
		);
	}

	/**
	 * Trace redirect chain and inspect Canonical, Meta Robots, and Schema @type.
	 */
	private static function check_url_technical( string $url, string $path, array $gsc_inspect = array() ): array {
		$hops        = 0;
		$chain       = array();
		$current_url = $url;
		$final_html    = '';
		$final_code    = 0;
		$final_headers = array();

		for ( $i = 0; $i < 5; $i++ ) {
			$resp = wp_remote_get(
				$current_url,
				array(
					'timeout'     => 8,
					'redirection' => 0,
					'sslverify'   => false,
					'headers'     => array(
						'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
					),
				)
			);
			if ( is_wp_error( $resp ) ) {
				$chain[] = 'ERR';
				break;
			}
			$code       = (int) wp_remote_retrieve_response_code( $resp );
			$final_code = $code;
			$chain[]    = (string) $code;
			if ( $code >= 300 && $code < 400 ) {
				$loc = wp_remote_retrieve_header( $resp, 'location' );
				if ( ! $loc ) {
					break;
				}
				$hops++;
				$scheme = (string) ( wp_parse_url( $current_url, PHP_URL_SCHEME ) ?: 'https' );
				$host_p = (string) wp_parse_url( $current_url, PHP_URL_HOST );
				if ( 0 === strpos( $loc, '//' ) ) {
					$current_url = $scheme . ':' . $loc;
				} elseif ( 0 === strpos( $loc, '/' ) ) {
					$current_url = $scheme . '://' . $host_p . $loc;
				} elseif ( ! preg_match( '/^https?:\/\//i', $loc ) ) {
					$current_url = $scheme . '://' . $host_p . '/' . ltrim( $loc, '/' );
				} else {
					$current_url = $loc;
				}
				continue;
			}
			$final_html    = (string) wp_remote_retrieve_body( $resp );
			$raw_hdrs      = wp_remote_retrieve_headers( $resp );
			$final_headers = is_object( $raw_hdrs ) && method_exists( $raw_hdrs, 'getAll' ) ? $raw_hdrs->getAll() : ( is_array( $raw_hdrs ) ? $raw_hdrs : array() );
			break;
		}

		$canonical       = '';
		$meta_robots     = '';
		$schemas         = array();
		$schema_invalid  = false;
		$issues          = array();
		$fixes           = array();
		$is_waf_blocked  = false;

		if ( '' !== $final_html ) {
			if ( in_array( $final_code, array( 403, 429, 503 ), true ) && preg_match( '/(cf-browser-verification|Just a moment\.\.\.|Attention Required!\s*\|\s*Cloudflare|Access denied|Checking your browser)/i', $final_html ) ) {
				$is_waf_blocked = true;
			}
			if ( preg_match( '/<link[^>]+rel=["\']canonical["\'][^>]+href=["\']([^"\']+)["\']/is', $final_html, $m ) || preg_match( '/<link[^>]+href=["\']([^"\']+)["\'][^>]+rel=["\']canonical["\']/is', $final_html, $m ) ) {
				$canonical = trim( $m[1] );
			}
			if ( preg_match( '/<meta[^>]+name=["\']robots["\'][^>]+content=["\']([^"\']+)["\']/is', $final_html, $m ) || preg_match( '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+name=["\']robots["\']/is', $final_html, $m ) ) {
				$meta_robots = strtolower( trim( $m[1] ) );
			}
			if ( preg_match_all( '/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $final_html, $matches ) ) {
				foreach ( $matches[1] as $json_str ) {
					$decoded = json_decode( trim( $json_str ), true );
					if ( is_array( $decoded ) ) {
						if ( isset( $decoded['@type'] ) ) {
							$schemas[] = is_array( $decoded['@type'] ) ? implode( ',', $decoded['@type'] ) : (string) $decoded['@type'];
						} elseif ( isset( $decoded['@graph'] ) && is_array( $decoded['@graph'] ) ) {
							foreach ( $decoded['@graph'] as $node ) {
								if ( ! empty( $node['@type'] ) ) {
									$schemas[] = is_array( $node['@type'] ) ? implode( ',', $node['@type'] ) : (string) $node['@type'];
								}
							}
						}
					} else {
						$schema_invalid = true;
						$issues[]       = 'Schema JSON lỗi cú pháp';
						$fixes[]        = 'Kiểm tra lại khối application/ld+json bằng Google Rich Results Test để sửa lỗi cú pháp JSON.';
					}
				}
			}
		}

		if ( 0 === $final_code || $final_code >= 400 ) {
			$issues[] = $is_waf_blocked ? "Bị chặn WAF/Challenge (HTTP {$final_code})" : "Lỗi HTTP {$final_code}";
			$fixes[]  = $is_waf_blocked
				? 'Server/Cloudflare đang bật challenge chặn crawler; kiểm tra WAF rule cho bot kiểm tra.'
				: 'Kiểm tra lại permalink, trạng thái bài viết hoặc cấu hình 301 Redirect cho URL lỗi.';
		}
		if ( $hops >= 2 ) {
			$issues[] = "Redirect Chain ({$hops} hops)";
			$fixes[]  = 'Cập nhật lại link nội bộ và rule chuyển hướng để trỏ thẳng từ URL gốc sang URL đích cuối chỉ qua 1 bước 301.';
		}
		if ( $final_code >= 200 && $final_code < 300 && ! $is_waf_blocked ) {
			if ( '' === $canonical ) {
				$issues[] = 'Thiếu Canonical';
				$fixes[]  = 'Bật thẻ Canonical tự tham chiếu (self-referencing) trong Rank Math SEO cho trang này.';
			} elseif ( SWA_Sync::normalize_path( $canonical ) !== SWA_Sync::normalize_path( $current_url ) ) {
				$issues[] = 'Canonical trỏ sang URL khác';
				$fixes[]  = 'Kiểm tra ô Canonical URL trong Rank Math SEO (tab Advanced) để đảm bảo không trỏ nhầm sang trang khác.';
			}
			if ( false !== strpos( $meta_robots, 'noindex' ) ) {
				$issues[] = 'Đang gắn NOINDEX';
				$fixes[]  = 'Mở trang trong WordPress → Rank Math SEO → Advanced → đổi Robots Meta thành Index (và kiểm tra Settings → Reading).';
			}
		}
		if ( ! empty( $gsc_inspect['verdict'] ) && 'PASS' !== $gsc_inspect['verdict'] && 'UNKNOWN' !== $gsc_inspect['verdict'] ) {
			$issues[] = 'GSC Index: ' . ( $gsc_inspect['coverage_state'] ?: $gsc_inspect['verdict'] );
			$fixes[]  = 'Sau khi đảm bảo không bị noindex/chặn robots.txt, vào Google Search Console → URL Inspection → bấm Request Indexing.';
		}

		$rule_results = self::evaluate_url_seomator_rules( $current_url, $path, $final_code, $hops, $final_headers, $final_html, $canonical, $meta_robots, $schemas, $schema_invalid, $is_waf_blocked );

		return array(
			'url'          => $url,
			'path'         => $path,
			'status'       => $final_code,
			'chain'        => implode( ' → ', $chain ),
			'canonical'    => $canonical,
			'meta_robots'  => $meta_robots ?: 'index, follow',
			'schemas'      => array_values( array_unique( $schemas ) ),
			'gsc_index'    => $gsc_inspect['coverage_state'] ?? ( $gsc_inspect['error'] ?? 'Chưa quét' ),
			'gsc_verdict'  => $gsc_inspect['verdict'] ?? '',
			'issues'       => $issues,
			'fixes'        => array_values( array_unique( $fixes ) ),
			'rule_results' => $rule_results,
		);
	}

	/**
	 * Evaluate SEOmator-inspired PHP-only rules on a single URL's headers & HTML.
	 */
	private static function evaluate_url_seomator_rules(
		string $url,
		string $path,
		int $status,
		int $hops,
		array $headers,
		string $html,
		string $canonical,
		string $meta_robots,
		array $schemas,
		bool $schema_invalid = false,
		bool $is_waf_blocked = false
	): array {
		$hdr = array();
		foreach ( $headers as $hk => $hv ) {
			$hdr[ strtolower( (string) $hk ) ] = is_array( $hv ) ? implode( ', ', $hv ) : (string) $hv;
		}
		$is_https = 0 === stripos( $url, 'https://' );
		$x_robots = strtolower( $hdr['x-robots-tag'] ?? '' );
		$rules    = array();

		$rules['crawl-http-status'] = ( $status >= 200 && $status < 300 ) ? 'pass' : 'fail';
		$rules['redirect-chain']    = $hops >= 2 ? 'fail' : 'pass';

		// Per claude-seo & seo-audit: discard HTML metrics on non-200 or WAF challenge pages -> mark not-measured.
		if ( $status < 200 || $status >= 400 || '' === $html || $is_waf_blocked ) {
			$html_rules = array(
				'core-canonical-missing', 'core-canonical-multiple', 'core-canonical-mismatch',
				'core-noindex-conflict', 'core-title-hygiene', 'core-meta-desc-hygiene',
				'core-h1-hygiene', 'core-viewport-missing', 'core-lang-missing',
				'links-unsafe-blank', 'links-broken-syntax', 'links-http-on-https', 'redirect-meta-refresh',
				'schema-org-missing', 'schema-breadcrumb-missing', 'schema-json-valid', 'social-og-missing',
				'images-alt-missing', 'images-dimensions-missing', 'images-srcset-missing', 'images-lazy-lcp', 'eeat-trust-signals',
				'security-hsts-missing', 'security-headers-missing', 'security-x-powered-by', 'security-mixed-content',
				'geo-semantic-html', 'url-hygiene', 'html-doctype-charset', 'html-lorem-ipsum', 'i18n-hreflang-valid',
			);
			foreach ( $html_rules as $hr ) {
				$rules[ $hr ] = 'not-measured';
			}
			return $rules;
		}

		// 1. Core & Crawlability.
		preg_match_all( '/<link[^>]+rel=["\']canonical["\'][^>]*>/is', $html, $cm_all );
		$canon_cnt = count( $cm_all[0] ?? array() );
		$rules['core-canonical-missing']  = ( '' === $canonical ) ? 'fail' : 'pass';
		$rules['core-canonical-multiple'] = ( $canon_cnt > 1 ) ? 'fail' : 'pass';
		$rules['core-canonical-mismatch'] = ( '' !== $canonical && SWA_Sync::normalize_path( $canonical ) !== SWA_Sync::normalize_path( $url ) ) ? 'warn' : 'pass';

		$has_noindex = false !== strpos( $meta_robots, 'noindex' ) || false !== strpos( $x_robots, 'noindex' );
		$rules['core-noindex-conflict'] = ( $has_noindex && '' !== $canonical ) ? 'warn' : 'pass';

		preg_match_all( '/<title[^>]*>(.*?)<\/title>/is', $html, $tm_all );
		$title_cnt = count( $tm_all[1] ?? array() );
		$rules['core-title-hygiene'] = ( 1 === $title_cnt && '' !== trim( wp_strip_all_tags( $tm_all[1][0] ?? '' ) ) ) ? 'pass' : 'fail';

		preg_match_all( '/<meta[^>]+name=["\']description["\'][^>]*>/is', $html, $dm_all );
		$rules['core-meta-desc-hygiene'] = ( 1 === count( $dm_all[0] ?? array() ) ) ? 'pass' : 'warn';

		preg_match_all( '/<h1\b[^>]*>(.*?)<\/h1>/is', $html, $h1_all );
		$h1_cnt = count( $h1_all[1] ?? array() );
		$rules['core-h1-hygiene'] = ( 1 === $h1_cnt && '' !== trim( wp_strip_all_tags( $h1_all[1][0] ?? '' ) ) ) ? 'pass' : ( 0 === $h1_cnt ? 'fail' : 'warn' );

		$rules['core-viewport-missing'] = preg_match( '/<meta[^>]+name=["\']viewport["\']/is', $html ) ? 'pass' : 'fail';
		$rules['core-lang-missing']     = preg_match( '/<html[^>]+lang=["\'][^"\']+["\']/is', $html ) ? 'pass' : 'warn';

		// 2. Links & Redirects.
		$unsafe_blank  = 0;
		$bad_links     = 0;
		$http_internal = 0;
		$host          = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( preg_match_all( '/<a\b([^>]*)>/is', $html, $am ) ) {
			foreach ( $am[1] as $attrs ) {
				if ( preg_match( '/target=["\']_blank["\']/is', $attrs ) ) {
					if ( ! preg_match( '/rel=["\'][^"\']*(noopener|noreferrer)[^"\']*["\']/is', $attrs ) ) {
						++$unsafe_blank;
					}
				}
				if ( preg_match( '/href=["\']([^"\']*)["\']/is', $attrs, $hm ) ) {
					$hv = trim( $hm[1] );
					if ( '' === $hv || '#' === $hv || 0 === stripos( $hv, 'javascript:' ) || false !== stripos( $hv, 'localhost' ) || false !== strpos( $hv, '127.0.0.1' ) ) {
						++$bad_links;
					} elseif ( $is_https && 0 === stripos( $hv, 'http://' ) && '' !== $host && strtolower( (string) wp_parse_url( $hv, PHP_URL_HOST ) ) === $host ) {
						++$http_internal;
					}
				}
			}
		}
		$rules['links-unsafe-blank']    = $unsafe_blank > 0 ? 'warn' : 'pass';
		$rules['links-broken-syntax']   = $bad_links > 0 ? 'warn' : 'pass';
		$rules['links-http-on-https']   = $http_internal > 0 ? 'warn' : 'pass';
		$rules['redirect-meta-refresh'] = preg_match( '/<meta[^>]+http-equiv=["\']refresh["\']/is', $html ) ? 'fail' : 'pass';

		// 3. Structured Data & Social.
		$norm_schemas = array_map( 'strtolower', $schemas );
		$has_org      = false;
		$has_bc       = false;
		foreach ( $norm_schemas as $sc ) {
			if ( false !== strpos( $sc, 'organization' ) || false !== strpos( $sc, 'localbusiness' ) || false !== strpos( $sc, 'travelagency' ) ) {
				$has_org = true;
			}
			if ( false !== strpos( $sc, 'breadcrumblist' ) ) {
				$has_bc = true;
			}
		}
		$rules['schema-org-missing']        = $has_org ? 'pass' : 'warn';
		$rules['schema-breadcrumb-missing'] = ( '/' === $path || $has_bc ) ? 'pass' : 'warn';
		$rules['schema-json-valid']         = $schema_invalid ? 'fail' : 'pass';
		$has_og                             = preg_match( '/<meta[^>]+property=["\']og:title["\']/is', $html ) && preg_match( '/<meta[^>]+property=["\']og:image["\']/is', $html );
		$rules['social-og-missing']         = $has_og ? 'pass' : 'warn';

		// 4. Images & Content / E-E-A-T.
		$img_no_alt    = 0;
		$img_no_dim    = 0;
		$img_no_srcset = 0;
		$first_img_lcp = false;
		if ( preg_match_all( '/<img\b([^>]*)>/is', $html, $im ) ) {
			foreach ( $im[1] as $idx => $iattrs ) {
				if ( preg_match( '/width=["\']?1["\']?/i', $iattrs ) && preg_match( '/height=["\']?1["\']?/i', $iattrs ) ) {
					continue;
				}
				if ( 0 === $idx && preg_match( '/loading=["\']lazy["\']/i', $iattrs ) ) {
					$first_img_lcp = true;
				}
				if ( ! preg_match( '/\balt=["\'][^"\']*["\']/is', $iattrs ) ) {
					++$img_no_alt;
				}
				if ( ! preg_match( '/\bwidth=/is', $iattrs ) || ! preg_match( '/\bheight=/is', $iattrs ) ) {
					++$img_no_dim;
				}
				if ( ! preg_match( '/\bsrcset=/is', $iattrs ) ) {
					++$img_no_srcset;
				}
			}
		}
		$rules['images-alt-missing']        = $img_no_alt > 0 ? 'fail' : 'pass';
		$rules['images-dimensions-missing'] = $img_no_dim > 2 ? 'warn' : 'pass';
		$rules['images-srcset-missing']     = $img_no_srcset > 3 ? 'warn' : 'pass';
		$rules['images-lazy-lcp']           = $first_img_lcp ? 'warn' : 'pass';
		$has_trust                          = (bool) preg_match( '/(privacy-policy|chinh-sach|about|lien-he|contact|author|updated)/i', $html );
		$rules['eeat-trust-signals']        = $has_trust ? 'pass' : 'warn';

		// 5. Security & Headers.
		$rules['security-hsts-missing']    = ( ! $is_https || ! empty( $hdr['strict-transport-security'] ) ) ? 'pass' : 'warn';
		$rules['security-headers-missing'] = ( ! empty( $hdr['x-content-type-options'] ) || ! empty( $hdr['x-frame-options'] ) ) ? 'pass' : 'warn';
		$rules['security-x-powered-by']    = empty( $hdr['x-powered-by'] ) ? 'pass' : 'warn';
		$has_mixed                         = $is_https && (bool) preg_match( '/<(img|script|iframe|link)[^>]+(src|href)=["\']http:\/\//is', $html );
		$rules['security-mixed-content']   = $has_mixed ? 'fail' : 'pass';

		// 6. AI / GEO & URL / HTML Hygiene / i18n.
		$rules['geo-semantic-html']    = preg_match( '/<(main|article)\b/is', $html ) ? 'pass' : 'warn';
		$bad_url                       = (bool) preg_match( '/[A-Z_]/', $path ) || strlen( $url ) > 115;
		$rules['url-hygiene']          = $bad_url ? 'warn' : 'pass';
		$has_doc                       = (bool) preg_match( '/<!doctype\s+html/i', $html ) && (bool) preg_match( '/<meta[^>]+charset=/i', $html );
		$rules['html-doctype-charset'] = $has_doc ? 'pass' : 'warn';
		$rules['html-lorem-ipsum']     = ( false !== stripos( $html, 'lorem ipsum' ) ) ? 'fail' : 'pass';

		if ( preg_match_all( '/<link[^>]+rel=["\']alternate["\'][^>]+hreflang=["\']([^"\']+)["\']/is', $html, $hlm ) ) {
			$langs = array_map( 'strtolower', $hlm[1] );
			$rules['i18n-hreflang-valid'] = ( in_array( 'x-default', $langs, true ) || count( $langs ) >= 2 ) ? 'pass' : 'warn';
		} else {
			$rules['i18n-hreflang-valid'] = 'not-measured';
		}

		return $rules;
	}

	/**
	 * Aggregate SEOmator-style weighted categories, overall score (0-100), grade (A-F),
	 * not-measured exclusion, and page-level score caps (from lib/seo-audit-skill/src/scoring.ts & score-caps.ts).
	 */
	private static function build_weighted_audit_report(
		array $robots,
		array $sitemap,
		array $url_checks,
		array $cwv = array(),
		array $https_redirect = array(),
		array $llms_txt = array()
	): array {
		$defs = array(
			'crawl-http-status'         => array( 'cat' => 'core', 'w' => 20, 'title' => 'HTTP Status 200 (Không lỗi 4xx/5xx/WAF)', 'fix' => 'Khắc phục URL trả về 4xx/5xx hoặc cấu hình WAF không chặn crawler.' ),
			'core-canonical-missing'    => array( 'cat' => 'core', 'w' => 10, 'title' => 'Thiếu thẻ Canonical', 'fix' => 'Bật Canonical tự tham chiếu trong Rank Math SEO.' ),
			'core-canonical-multiple'   => array( 'cat' => 'core', 'w' => 10, 'title' => 'Trùng nhiều thẻ Canonical trên 1 trang', 'fix' => 'Kiểm tra xung đột theme/plugin sinh trùng <link rel="canonical">.' ),
			'core-canonical-mismatch'   => array( 'cat' => 'core', 'w' => 6, 'title' => 'Canonical trỏ sang URL khác', 'fix' => 'Kiểm tra lại mục Advanced → Canonical URL trong Rank Math.' ),
			'core-noindex-conflict'     => array( 'cat' => 'core', 'w' => 8, 'title' => 'Xung đột Noindex + Canonical', 'fix' => 'Không đặt Canonical khi trang đang gắn noindex (trừ trang phân trang).' ),
			'core-title-hygiene'        => array( 'cat' => 'core', 'w' => 10, 'title' => 'Thiếu hoặc trùng thẻ <title>', 'fix' => 'Đảm bảo mỗi trang có duy nhất 1 thẻ <title> hợp lệ.' ),
			'core-meta-desc-hygiene'    => array( 'cat' => 'core', 'w' => 5, 'title' => 'Thiếu hoặc trùng thẻ Meta Description', 'fix' => 'Kiểm tra lại Meta Description trong Rank Math SEO.' ),
			'core-h1-hygiene'           => array( 'cat' => 'core', 'w' => 10, 'title' => 'Thiếu hoặc trùng nhiều thẻ <h1>', 'fix' => 'Đảm bảo mỗi trang có đúng 1 thẻ <h1> mô tả chủ đề chính.' ),
			'core-viewport-missing'     => array( 'cat' => 'core', 'w' => 8, 'title' => 'Thiếu thẻ <meta name="viewport">', 'fix' => 'Thêm <meta name="viewport" content="width=device-width, initial-scale=1"> vào header.php.' ),
			'core-lang-missing'         => array( 'cat' => 'core', 'w' => 3, 'title' => 'Thiếu thuộc tính lang trên thẻ <html>', 'fix' => 'Dùng language_attributes() của WordPress trên thẻ <html>.' ),
			'crawl-robots-disallow'     => array( 'cat' => 'core', 'w' => 20, 'title' => 'Lỗi robots.txt / Disallow: /', 'fix' => 'Kiểm tra Rank Math → General Settings → Edit robots.txt.' ),
			'crawl-sitemap-missing'     => array( 'cat' => 'core', 'w' => 10, 'title' => 'Lỗi Sitemap hoặc URL mẫu trong Sitemap bị lỗi', 'fix' => 'Kiểm tra Sitemap XML, lưu lại Permalinks và thêm Sitemap: vào robots.txt.' ),
			'links-unsafe-blank'        => array( 'cat' => 'links', 'w' => 3, 'title' => 'Link target="_blank" thiếu rel="noopener noreferrer"', 'fix' => 'Bổ sung rel="noopener noreferrer" cho các link mở tab mới.' ),
			'links-broken-syntax'       => array( 'cat' => 'links', 'w' => 5, 'title' => 'Link rỗng (# / javascript:) hoặc trỏ localhost', 'fix' => 'Thay link rỗng/localhost bằng URL hợp lệ hoặc <button>.' ),
			'links-http-on-https'       => array( 'cat' => 'links', 'w' => 5, 'title' => 'Internal Link dùng http:// trên trang https://', 'fix' => 'Cập nhật toàn bộ liên kết nội bộ sang https://.' ),
			'redirect-chain'            => array( 'cat' => 'links', 'w' => 10, 'title' => 'Chuỗi chuyển hướng >= 2 hops (Redirect Chain)', 'fix' => 'Trỏ thẳng từ URL nguồn sang URL đích cuối chỉ qua 1 bước 301.' ),
			'redirect-meta-refresh'     => array( 'cat' => 'links', 'w' => 8, 'title' => 'Dùng thẻ <meta http-equiv="refresh">', 'fix' => 'Thay meta refresh bằng 301 Redirect phía server.' ),
			'schema-org-missing'        => array( 'cat' => 'schema', 'w' => 6, 'title' => 'Thiếu Schema Organization / LocalBusiness / TravelAgency', 'fix' => 'Bật Local SEO / Schema trong Rank Math để khai báo Entity doanh nghiệp.' ),
			'schema-breadcrumb-missing' => array( 'cat' => 'schema', 'w' => 4, 'title' => 'Trang con thiếu BreadcrumbList Schema', 'fix' => 'Bật Breadcrumbs Schema trong Rank Math SEO.' ),
			'schema-json-valid'         => array( 'cat' => 'schema', 'w' => 10, 'title' => 'Schema JSON-LD hợp lệ cú pháp', 'fix' => 'Kiểm tra lại khối application/ld+json bằng Google Rich Results Test.' ),
			'social-og-missing'         => array( 'cat' => 'schema', 'w' => 3, 'title' => 'Thiếu thẻ Open Graph (og:title / og:image)', 'fix' => 'Cấu hình Social Meta trong Rank Math SEO.' ),
			'images-alt-missing'        => array( 'cat' => 'images', 'w' => 6, 'title' => 'Ảnh thiếu thuộc tính alt', 'fix' => 'Bổ sung văn bản thay thế (alt) mô tả ảnh chứa ngữ cảnh tự nhiên.' ),
			'images-dimensions-missing' => array( 'cat' => 'images', 'w' => 4, 'title' => 'Nhiều ảnh thiếu width / height (nguy cơ CLS)', 'fix' => 'Khai báo kích thước width/height cho thẻ <img>.' ),
			'images-srcset-missing'     => array( 'cat' => 'images', 'w' => 3, 'title' => 'Nhiều ảnh thiếu srcset responsive', 'fix' => 'Dùng wp_get_attachment_image() để tự động sinh srcset.' ),
			'images-lazy-lcp'           => array( 'cat' => 'images', 'w' => 4, 'title' => 'Ảnh đầu tiên (LCP) bị gắn loading="lazy"', 'fix' => 'Gỡ loading="lazy" và thêm fetchpriority="high" cho ảnh hero/above-the-fold.' ),
			'eeat-trust-signals'        => array( 'cat' => 'images', 'w' => 5, 'title' => 'Thiếu tín hiệu E-E-A-T (About/Contact/Privacy/Author)', 'fix' => 'Đặt liên kết Giới thiệu, Liên hệ, Chính sách bảo mật rõ ràng ở Footer.' ),
			'security-https-redirect'   => array( 'cat' => 'security', 'w' => 10, 'title' => 'Chuyển hướng HTTP → HTTPS (301/308)', 'fix' => 'Bật Always Use HTTPS trên Cloudflare hoặc Nginx/Apache.' ),
			'security-hsts-missing'     => array( 'cat' => 'security', 'w' => 4, 'title' => 'Thiếu header Strict-Transport-Security (HSTS)', 'fix' => 'Bật HSTS trên Cloudflare hoặc cấu hình Nginx/Apache.' ),
			'security-headers-missing'  => array( 'cat' => 'security', 'w' => 4, 'title' => 'Thiếu header bảo mật (X-Content-Type-Options / X-Frame-Options)', 'fix' => 'Thêm header X-Content-Type-Options: nosniff và X-Frame-Options: SAMEORIGIN.' ),
			'security-x-powered-by'     => array( 'cat' => 'security', 'w' => 2, 'title' => 'Lộ header X-Powered-By (phiên bản PHP/Server)', 'fix' => 'Tắt expose_php = Off trong php.ini hoặc gỡ header X-Powered-By.' ),
			'security-mixed-content'    => array( 'cat' => 'security', 'w' => 10, 'title' => 'Phát hiện Mixed Content (http:// trên trang https://)', 'fix' => 'Chuyển toàn bộ tài nguyên ảnh/script/css sang https://.' ),
			'geo-semantic-html'         => array( 'cat' => 'hygiene', 'w' => 4, 'title' => 'Thiếu thẻ Semantic HTML (<main> / <article>)', 'fix' => 'Bọc nội dung chính trong thẻ <main> và <article> để AI dễ trích xuất.' ),
			'crawl-llms-txt'            => array( 'cat' => 'hygiene', 'w' => 3, 'title' => 'Tệp /llms.txt cho AI Search Readiness', 'fix' => 'Tạo tệp /llms.txt ở thư mục gốc tóm tắt dịch vụ, trang chính và thông tin liên hệ.' ),
			'url-hygiene'               => array( 'cat' => 'hygiene', 'w' => 4, 'title' => 'URL chứa chữ hoa, dấu gạch dưới (_) hoặc quá dài (>115 ký tự)', 'fix' => 'Chuẩn hóa slug chữ thường, dùng dấu gạch ngang (-) và ngắn gọn.' ),
			'html-doctype-charset'      => array( 'cat' => 'hygiene', 'w' => 3, 'title' => 'Thiếu <!DOCTYPE html> hoặc <meta charset>', 'fix' => 'Kiểm tra header.php đảm bảo chuẩn HTML5.' ),
			'html-lorem-ipsum'          => array( 'cat' => 'hygiene', 'w' => 8, 'title' => 'Phát hiện chữ mẫu Lorem ipsum trên trang', 'fix' => 'Xóa bỏ nội dung mẫu trước khi xuất bản.' ),
			'i18n-hreflang-valid'       => array( 'cat' => 'hygiene', 'w' => 3, 'title' => 'Cấu hình Hreflang đa ngôn ngữ (x-default / reciprocal)', 'fix' => 'Kiểm tra cặp hreflang và thẻ x-default cho website đa ngôn ngữ.' ),
			'cwv-lcp'                   => array( 'cat' => 'performance', 'w' => 10, 'title' => 'Core Web Vitals: LCP (< 2.5s)', 'fix' => 'Tối ưu ảnh Hero (WebP, preload), giảm TTFB và CSS/JS render-blocking.' ),
			'cwv-inp'                   => array( 'cat' => 'performance', 'w' => 8, 'title' => 'Core Web Vitals: INP / TBT (< 200ms)', 'fix' => 'Giảm JS bên thứ 3, chia nhỏ long tasks và trì hoãn script không thiết yếu.' ),
			'cwv-cls'                   => array( 'cat' => 'performance', 'w' => 8, 'title' => 'Core Web Vitals: CLS (< 0.1)', 'fix' => 'Khai báo width/height cho ảnh/iframe và đặt min-height cho banner/embed.' ),
		);

		$cats = array(
			'core'        => array( 'name' => 'Core & Crawlability', 'weight' => 25, 'w_sum' => 0, 'w_total' => 0, 'pass' => 0, 'warn' => 0, 'fail' => 0, 'not-measured' => 0 ),
			'links'       => array( 'name' => 'Links & Redirects', 'weight' => 12, 'w_sum' => 0, 'w_total' => 0, 'pass' => 0, 'warn' => 0, 'fail' => 0, 'not-measured' => 0 ),
			'schema'      => array( 'name' => 'Structured Data & Social', 'weight' => 13, 'w_sum' => 0, 'w_total' => 0, 'pass' => 0, 'warn' => 0, 'fail' => 0, 'not-measured' => 0 ),
			'images'      => array( 'name' => 'Images & E-E-A-T', 'weight' => 12, 'w_sum' => 0, 'w_total' => 0, 'pass' => 0, 'warn' => 0, 'fail' => 0, 'not-measured' => 0 ),
			'security'    => array( 'name' => 'Security & Headers', 'weight' => 13, 'w_sum' => 0, 'w_total' => 0, 'pass' => 0, 'warn' => 0, 'fail' => 0, 'not-measured' => 0 ),
			'hygiene'     => array( 'name' => 'AI/GEO & HTML Hygiene', 'weight' => 15, 'w_sum' => 0, 'w_total' => 0, 'pass' => 0, 'warn' => 0, 'fail' => 0, 'not-measured' => 0 ),
			'performance' => array( 'name' => 'Performance (CWV)', 'weight' => 10, 'w_sum' => 0, 'w_total' => 0, 'pass' => 0, 'warn' => 0, 'fail' => 0, 'not-measured' => 0 ),
		);

		$agg = array();
		foreach ( $defs as $rid => $meta ) {
			$agg[ $rid ] = array(
				'id'     => $rid,
				'cat'    => $meta['cat'],
				'weight' => $meta['w'],
				'title'  => $meta['title'],
				'fix'    => $meta['fix'],
				'status' => 'not-measured',
				'urls'   => array(),
			);
		}

		// Site-level robots, sitemap, HTTPS redirect, llms.txt, and CWV.
		$agg['crawl-robots-disallow']['status'] = ! empty( $robots['issues'] ) ? ( ! empty( $robots['disallow_all'] ) ? 'fail' : 'warn' ) : 'pass';
		if ( ! empty( $robots['issues'] ) ) {
			$agg['crawl-robots-disallow']['urls'][] = $robots['url'] ?? '/robots.txt';
		}

		$agg['crawl-sitemap-missing']['status'] = ! empty( $sitemap['issues'] ) ? ( 404 === (int) ( $sitemap['status'] ?? 0 ) ? 'fail' : 'warn' ) : 'pass';
		if ( ! empty( $sitemap['issues'] ) ) {
			$agg['crawl-sitemap-missing']['urls'][] = $sitemap['url'] ?? '/sitemap_index.xml';
		}

		if ( ! empty( $https_redirect['status'] ) && 'not-measured' !== $https_redirect['status'] ) {
			$agg['security-https-redirect']['status'] = $https_redirect['status'];
			if ( 'pass' !== $https_redirect['status'] ) {
				$agg['security-https-redirect']['urls'][] = $https_redirect['detail'] ?? 'http://';
			}
		}

		if ( isset( $llms_txt['exists'] ) ) {
			$agg['crawl-llms-txt']['status'] = $llms_txt['exists'] ? 'pass' : 'warn';
			if ( ! $llms_txt['exists'] ) {
				$agg['crawl-llms-txt']['urls'][] = '/llms.txt';
			}
		}

		if ( isset( $cwv['lcp_ms'] ) && null !== $cwv['lcp_ms'] ) {
			$agg['cwv-lcp']['status'] = $cwv['lcp_ms'] <= 2500 ? 'pass' : ( $cwv['lcp_ms'] <= 4000 ? 'warn' : 'fail' );
			if ( 'pass' !== $agg['cwv-lcp']['status'] ) {
				$agg['cwv-lcp']['urls'][] = ( $cwv['lcp'] ?? '' ) . ' (' . ( $cwv['url'] ?? '' ) . ')';
			}
		}
		if ( isset( $cwv['inp_ms'] ) && null !== $cwv['inp_ms'] ) {
			$agg['cwv-inp']['status'] = $cwv['inp_ms'] <= 200 ? 'pass' : ( $cwv['inp_ms'] <= 500 ? 'warn' : 'fail' );
			if ( 'pass' !== $agg['cwv-inp']['status'] ) {
				$agg['cwv-inp']['urls'][] = ( $cwv['inp'] ?? '' ) . ' (' . ( $cwv['url'] ?? '' ) . ')';
			}
		}
		if ( isset( $cwv['cls_val'] ) && null !== $cwv['cls_val'] ) {
			$agg['cwv-cls']['status'] = $cwv['cls_val'] <= 0.1 ? 'pass' : ( $cwv['cls_val'] <= 0.25 ? 'warn' : 'fail' );
			if ( 'pass' !== $agg['cwv-cls']['status'] ) {
				$agg['cwv-cls']['urls'][] = ( $cwv['cls'] ?? '' ) . ' (' . ( $cwv['url'] ?? '' ) . ')';
			}
		}

		// URL-level rules: worst status wins across measured URLs (fail > warn > pass; not-measured stays not-measured until measured).
		$noindex_urls = 0;
		foreach ( $url_checks as $u ) {
			if ( false !== strpos( strtolower( (string) ( $u['meta_robots'] ?? '' ) ), 'noindex' ) ) {
				++$noindex_urls;
			}
			foreach ( $u['rule_results'] ?? array() as $rid => $st ) {
				if ( ! isset( $agg[ $rid ] ) || 'not-measured' === $st ) {
					continue;
				}
				if ( 'not-measured' === $agg[ $rid ]['status'] ) {
					$agg[ $rid ]['status'] = $st;
				}
				if ( 'fail' === $st ) {
					$agg[ $rid ]['status'] = 'fail';
					$agg[ $rid ]['urls'][] = (string) ( $u['path'] ?: $u['url'] );
				} elseif ( 'warn' === $st ) {
					if ( 'pass' === $agg[ $rid ]['status'] ) {
						$agg[ $rid ]['status'] = 'warn';
					}
					$agg[ $rid ]['urls'][] = (string) ( $u['path'] ?: $u['url'] );
				}
			}
		}

		$counts = array( 'pass' => 0, 'warn' => 0, 'fail' => 0, 'not-measured' => 0 );
		foreach ( $agg as $rid => &$r ) {
			$r['urls'] = array_values( array_unique( $r['urls'] ) );
			$st        = $r['status'];
			++$counts[ $st ];
			$c_key = $r['cat'];
			if ( isset( $cats[ $c_key ] ) ) {
				++$cats[ $c_key ][ $st ];
				if ( 'not-measured' !== $st ) {
					$val = ( 'pass' === $st ? 100 : ( 'warn' === $st ? 50 : 0 ) );
					$cats[ $c_key ]['w_sum']   += $val * $r['weight'];
					$cats[ $c_key ]['w_total'] += $r['weight'];
				}
			}
		}
		unset( $r );

		$total_weight = 0;
		$weighted_sum = 0.0;
		foreach ( $cats as $ck => &$cat ) {
			if ( $cat['w_total'] > 0 ) {
				$cat_score    = (int) round( $cat['w_sum'] / $cat['w_total'] );
				$cat['score'] = $cat_score;
				$weighted_sum += $cat_score * $cat['weight'];
				$total_weight += $cat['weight'];
			} else {
				$cat['score'] = null; // Unmeasured category: exclude and re-spread weight.
			}
			unset( $cat['w_sum'], $cat['w_total'] );
		}
		unset( $cat );

		$raw_score = $total_weight > 0 ? (int) round( $weighted_sum / $total_weight ) : 0;
		$overall   = $raw_score;
		$score_caps = array();

		// Page-level Score Caps (SEOmator score-caps.ts).
		if ( ! empty( $robots['disallow_all'] ) ) {
			$score_caps[] = array( 'id' => 'robots-disallowed', 'ceiling' => 20, 'reason' => 'robots.txt đang Disallow: / chặn toàn bộ bot tìm kiếm.' );
		}
		$first_url = $url_checks[0] ?? array();
		if ( ! empty( $first_url ) && ( (int) ( $first_url['status'] ?? 0 ) >= 400 || 0 === (int) ( $first_url['status'] ?? 0 ) ) ) {
			$score_caps[] = array( 'id' => 'start-page-error', 'ceiling' => 30, 'reason' => 'Trang đầu tiên trả về lỗi HTTP ' . (int) ( $first_url['status'] ?? 0 ) . '.' );
		}
		$first_noindex = ! empty( $first_url ) && false !== strpos( strtolower( (string) ( $first_url['meta_robots'] ?? '' ) ), 'noindex' );
		if ( $first_noindex || ( count( $url_checks ) > 0 && ( $noindex_urls / count( $url_checks ) ) > 0.5 ) ) {
			$score_caps[] = array( 'id' => 'noindex', 'ceiling' => 20, 'reason' => 'Trang chính hoặc >50% URL đang gắn thẻ NOINDEX.' );
		}

		foreach ( $score_caps as $cap ) {
			if ( $overall > $cap['ceiling'] ) {
				$overall = $cap['ceiling'];
			}
		}

		$grade = $overall >= 90 ? 'A' : ( $overall >= 80 ? 'B' : ( $overall >= 70 ? 'C' : ( $overall >= 50 ? 'D' : 'F' ) ) );

		$rules_list = array_values( $agg );
		usort(
			$rules_list,
			static function ( $a, $b ) {
				$ord = array( 'fail' => 0, 'warn' => 1, 'not-measured' => 2, 'pass' => 3 );
				$cmp = ( $ord[ $a['status'] ] ?? 9 ) <=> ( $ord[ $b['status'] ] ?? 9 );
				return 0 !== $cmp ? $cmp : ( ( $b['weight'] ?? 1 ) <=> ( $a['weight'] ?? 1 ) );
			}
		);

		return array(
			'score'      => $overall,
			'raw_score'  => $raw_score,
			'score_caps' => $score_caps,
			'grade'      => $grade,
			'counts'     => $counts,
			'categories' => array_values( $cats ),
			'rules'      => $rules_list,
		);
	}
}
