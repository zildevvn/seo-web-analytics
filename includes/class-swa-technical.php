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
	public static function audit_site( int $site_id, int $url_limit = 10 ): array {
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

		$result = array(
			'audited_at' => current_time( 'mysql' ),
			'robots'     => $robots,
			'sitemap'    => $sitemap,
			'cwv'        => $cwv,
			'urls'       => $url_checks,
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
	 * Check robots.txt status, disallow-all rule, and sitemap directives.
	 */
	private static function check_robots( string $base ): array {
		$url  = $base . '/robots.txt';
		$resp = wp_remote_get( $url, array( 'timeout' => 8, 'sslverify' => false ) );
		if ( is_wp_error( $resp ) ) {
			return array( 'url' => $url, 'status' => 0, 'sitemaps' => array(), 'issues' => array( $resp->get_error_message() ) );
		}

		$status   = (int) wp_remote_retrieve_response_code( $resp );
		$body     = (string) wp_remote_retrieve_body( $resp );
		$sitemaps = array();
		$issues   = array();

		if ( 200 !== $status ) {
			$issues[] = "HTTP {$status} (Không tìm thấy robots.txt)";
		} else {
			if ( preg_match( '/User-agent:\s*\*.*?Disallow:\s*\/\s*$/ims', $body ) ) {
				$issues[] = 'CẢNH BÁO: robots.txt đang Disallow: / (chặn toàn bộ bot!)';
			}
			if ( preg_match_all( '/^Sitemap:\s*(.+)$/im', $body, $m ) ) {
				foreach ( $m[1] as $sm ) {
					$sitemaps[] = trim( $sm );
				}
			} else {
				$issues[] = 'Chưa khai báo dòng Sitemap: trong robots.txt';
			}
		}

		return array(
			'url'      => $url,
			'status'   => $status,
			'sitemaps' => $sitemaps,
			'issues'   => $issues,
		);
	}

	/**
	 * Check sitemap_index.xml or sitemap.xml.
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
				$loc_count = preg_match_all( '/<loc>/i', $body );
				return array(
					'url'       => $sm_url,
					'status'    => $status,
					'loc_count' => (int) $loc_count,
					'issues'    => 0 === (int) $loc_count ? array( 'Sitemap rỗng (0 URL)' ) : array(),
				);
			}
		}

		return array(
			'url'       => $candidates[0] ?? '',
			'status'    => 404,
			'loc_count' => 0,
			'issues'    => array( 'Không tìm thấy Sitemap XML hợp lệ' ),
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
			'url'   => $url,
			'score' => $score,
			'lcp'   => $audits['largest-contentful-paint']['displayValue'] ?? '—',
			'inp'   => $audits['interaction-to-next-paint']['displayValue'] ?? ( $audits['total-blocking-time']['displayValue'] ?? '—' ),
			'cls'   => $audits['cumulative-layout-shift']['displayValue'] ?? '—',
		);
	}

	/**
	 * Trace redirect chain and inspect Canonical, Meta Robots, and Schema @type.
	 */
	private static function check_url_technical( string $url, string $path, array $gsc_inspect = array() ): array {
		$hops        = 0;
		$chain       = array();
		$current_url = $url;
		$final_html  = '';
		$final_code  = 0;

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
				$current_url = 0 === strpos( $loc, '/' ) ? rtrim( (string) wp_parse_url( $current_url, PHP_URL_SCHEME ) . '://' . wp_parse_url( $current_url, PHP_URL_HOST ), '/' ) . $loc : $loc;
				continue;
			}
			$final_html = (string) wp_remote_retrieve_body( $resp );
			break;
		}

		$canonical   = '';
		$meta_robots = '';
		$schemas     = array();
		$issues      = array();
		$fixes       = array();

		if ( '' !== $final_html ) {
			if ( preg_match( '/<link[^>]+rel=["\']canonical["\'][^>]+href=["\']([^"\']+)["\']/is', $final_html, $m ) ) {
				$canonical = trim( $m[1] );
			}
			if ( preg_match( '/<meta[^>]+name=["\']robots["\'][^>]+content=["\']([^"\']+)["\']/is', $final_html, $m ) ) {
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
						$issues[] = 'Schema JSON lỗi cú pháp';
						$fixes[]  = 'Kiểm tra lại khối application/ld+json bằng Google Rich Results Test để sửa lỗi cú pháp JSON.';
					}
				}
			}
		}

		if ( $hops >= 2 ) {
			$issues[] = "Redirect Chain ({$hops} hops)";
			$fixes[]  = 'Cập nhật lại link nội bộ và rule chuyển hướng để trỏ thẳng từ URL gốc sang URL đích cuối chỉ qua 1 bước 301.';
		}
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
		if ( ! empty( $gsc_inspect['verdict'] ) && 'PASS' !== $gsc_inspect['verdict'] && 'UNKNOWN' !== $gsc_inspect['verdict'] ) {
			$issues[] = 'GSC Index: ' . ( $gsc_inspect['coverage_state'] ?: $gsc_inspect['verdict'] );
			$fixes[]  = 'Sau khi đảm bảo không bị noindex/chặn robots.txt, vào Google Search Console → URL Inspection → bấm Request Indexing.';
		}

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
		);
	}
}
