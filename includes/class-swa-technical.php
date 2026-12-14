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

		$audit_report = self::build_weighted_audit_report( $robots, $sitemap, $url_checks );

		$result = array(
			'audited_at'   => current_time( 'mysql' ),
			'robots'       => $robots,
			'sitemap'      => $sitemap,
			'cwv'          => $cwv,
			'urls'         => $url_checks,
			'audit_report' => $audit_report,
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
				$current_url = 0 === strpos( $loc, '/' ) ? rtrim( (string) wp_parse_url( $current_url, PHP_URL_SCHEME ) . '://' . wp_parse_url( $current_url, PHP_URL_HOST ), '/' ) . $loc : $loc;
				continue;
			}
			$final_html    = (string) wp_remote_retrieve_body( $resp );
			$raw_hdrs      = wp_remote_retrieve_headers( $resp );
			$final_headers = is_object( $raw_hdrs ) && method_exists( $raw_hdrs, 'getAll' ) ? $raw_hdrs->getAll() : ( is_array( $raw_hdrs ) ? $raw_hdrs : array() );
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

		$rule_results = self::evaluate_url_seomator_rules( $current_url, $path, $final_code, $hops, $final_headers, $final_html, $canonical, $meta_robots, $schemas );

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
		array $schemas
	): array {
		$hdr = array();
		foreach ( $headers as $hk => $hv ) {
			$hdr[ strtolower( (string) $hk ) ] = is_array( $hv ) ? implode( ', ', $hv ) : (string) $hv;
		}
		$is_https = 0 === stripos( $url, 'https://' );
		$x_robots = strtolower( $hdr['x-robots-tag'] ?? '' );
		$rules    = array();

		// 1. Core & Crawlability.
		preg_match_all( '/<link[^>]+rel=["\']canonical["\'][^>]*>/is', $html, $cm_all );
		$canon_cnt = count( $cm_all[0] ?? array() );
		if ( '' === $canonical ) {
			$rules['core-canonical-missing'] = 'fail';
		} elseif ( $canon_cnt > 1 ) {
			$rules['core-canonical-multiple'] = 'fail';
		} elseif ( SWA_Sync::normalize_path( $canonical ) !== SWA_Sync::normalize_path( $url ) ) {
			$rules['core-canonical-mismatch'] = 'warn';
		} else {
			$rules['core-canonical-missing']  = 'pass';
			$rules['core-canonical-multiple'] = 'pass';
			$rules['core-canonical-mismatch'] = 'pass';
		}

		$has_noindex = false !== strpos( $meta_robots, 'noindex' ) || false !== strpos( $x_robots, 'noindex' );
		$rules['core-noindex-conflict'] = ( $has_noindex && '' !== $canonical ) ? 'warn' : 'pass';

		preg_match_all( '/<title[^>]*>(.*?)<\/title>/is', $html, $tm_all );
		$title_cnt = count( $tm_all[1] ?? array() );
		$rules['core-title-hygiene'] = ( 1 === $title_cnt && '' !== trim( wp_strip_all_tags( $tm_all[1][0] ?? '' ) ) ) ? 'pass' : 'fail';

		preg_match_all( '/<meta[^>]+name=["\']description["\'][^>]*>/is', $html, $dm_all );
		$rules['core-meta-desc-hygiene'] = ( 1 === count( $dm_all[0] ?? array() ) ) ? 'pass' : 'warn';

		$rules['core-viewport-missing'] = preg_match( '/<meta[^>]+name=["\']viewport["\']/is', $html ) ? 'pass' : 'fail';
		$rules['core-lang-missing']     = preg_match( '/<html[^>]+lang=["\'][^"\']+["\']/is', $html ) ? 'pass' : 'warn';

		// 2. Links & Redirects.
		$unsafe_blank = 0;
		$bad_links    = 0;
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
					}
				}
			}
		}
		$rules['links-unsafe-blank']    = $unsafe_blank > 0 ? 'warn' : 'pass';
		$rules['links-broken-syntax']   = $bad_links > 0 ? 'warn' : 'pass';
		$rules['redirect-chain']        = $hops >= 2 ? 'fail' : 'pass';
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
		$has_og                             = preg_match( '/<meta[^>]+property=["\']og:title["\']/is', $html ) && preg_match( '/<meta[^>]+property=["\']og:image["\']/is', $html );
		$rules['social-og-missing']         = $has_og ? 'pass' : 'warn';

		// 4. Images & Content / E-E-A-T.
		$img_no_alt    = 0;
		$img_no_dim    = 0;
		$img_no_srcset = 0;
		if ( preg_match_all( '/<img\b([^>]*)>/is', $html, $im ) ) {
			foreach ( $im[1] as $iattrs ) {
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
		$has_trust                          = (bool) preg_match( '/(privacy-policy|chinh-sach|about|lien-he|contact|author|updated)/i', $html );
		$rules['eeat-trust-signals']        = $has_trust ? 'pass' : 'warn';

		// 5. Security & Headers.
		$rules['security-hsts-missing']    = ( ! $is_https || ! empty( $hdr['strict-transport-security'] ) ) ? 'pass' : 'warn';
		$rules['security-headers-missing'] = ( ! empty( $hdr['x-content-type-options'] ) || ! empty( $hdr['x-frame-options'] ) ) ? 'pass' : 'warn';
		$rules['security-x-powered-by']    = empty( $hdr['x-powered-by'] ) ? 'pass' : 'warn';
		$has_mixed                         = $is_https && (bool) preg_match( '/<(img|script|iframe|link)[^>]+(src|href)=["\']http:\/\//is', $html );
		$rules['security-mixed-content']   = $has_mixed ? 'fail' : 'pass';

		// 6. AI / GEO & URL / HTML Hygiene.
		$rules['geo-semantic-html']    = preg_match( '/<(main|article)\b/is', $html ) ? 'pass' : 'warn';
		$bad_url                       = (bool) preg_match( '/[A-Z_]/', $path ) || strlen( $url ) > 115;
		$rules['url-hygiene']          = $bad_url ? 'warn' : 'pass';
		$has_doc                       = (bool) preg_match( '/<!doctype\s+html/i', $html ) && (bool) preg_match( '/<meta[^>]+charset=/i', $html );
		$rules['html-doctype-charset'] = $has_doc ? 'pass' : 'warn';
		$rules['html-lorem-ipsum']     = ( false !== stripos( $html, 'lorem ipsum' ) ) ? 'fail' : 'pass';

		return $rules;
	}

	/**
	 * Aggregate SEOmator-style weighted categories, overall score (0-100), grade (A-F), and rule findings.
	 */
	private static function build_weighted_audit_report( array $robots, array $sitemap, array $url_checks ): array {
		$defs = array(
			'core-canonical-missing'    => array( 'cat' => 'core', 'title' => 'Thiếu thẻ Canonical', 'fix' => 'Bật Canonical tự tham chiếu trong Rank Math SEO.' ),
			'core-canonical-multiple'   => array( 'cat' => 'core', 'title' => 'Trùng nhiều thẻ Canonical trên 1 trang', 'fix' => 'Kiểm tra xung đột theme/plugin sinh trùng <link rel="canonical">.' ),
			'core-canonical-mismatch'   => array( 'cat' => 'core', 'title' => 'Canonical trỏ sang URL khác', 'fix' => 'Kiểm tra lại mục Advanced → Canonical URL trong Rank Math.' ),
			'core-noindex-conflict'     => array( 'cat' => 'core', 'title' => 'Xung đột Noindex + Canonical', 'fix' => 'Không đặt Canonical khi trang đang gắn noindex (trừ trang phân trang).' ),
			'core-title-hygiene'        => array( 'cat' => 'core', 'title' => 'Thiếu hoặc trùng thẻ <title>', 'fix' => 'Đảm bảo mỗi trang có duy nhất 1 thẻ <title> hợp lệ.' ),
			'core-meta-desc-hygiene'    => array( 'cat' => 'core', 'title' => 'Thiếu hoặc trùng thẻ Meta Description', 'fix' => 'Kiểm tra lại Meta Description trong Rank Math SEO.' ),
			'core-viewport-missing'     => array( 'cat' => 'core', 'title' => 'Thiếu thẻ <meta name="viewport">', 'fix' => 'Thêm <meta name="viewport" content="width=device-width, initial-scale=1"> vào header.php.' ),
			'core-lang-missing'         => array( 'cat' => 'core', 'title' => 'Thiếu thuộc tính lang trên thẻ <html>', 'fix' => 'Dùng language_attributes() của WordPress trên thẻ <html>.' ),
			'crawl-robots-disallow'     => array( 'cat' => 'core', 'title' => 'Lỗi robots.txt / Disallow: /', 'fix' => 'Kiểm tra Rank Math → General Settings → Edit robots.txt.' ),
			'crawl-sitemap-missing'     => array( 'cat' => 'core', 'title' => 'Lỗi Sitemap hoặc thiếu khai báo trong robots.txt', 'fix' => 'Thêm Sitemap: https://domain/sitemap_index.xml vào robots.txt.' ),
			'links-unsafe-blank'        => array( 'cat' => 'links', 'title' => 'Link target="_blank" thiếu rel="noopener noreferrer"', 'fix' => 'Bổ sung rel="noopener noreferrer" cho các link mở tab mới.' ),
			'links-broken-syntax'       => array( 'cat' => 'links', 'title' => 'Link rỗng (# / javascript:) hoặc trỏ localhost', 'fix' => 'Thay link rỗng/localhost bằng URL hợp lệ hoặc <button>.' ),
			'redirect-chain'            => array( 'cat' => 'links', 'title' => 'Chuỗi chuyển hướng >= 2 hops (Redirect Chain)', 'fix' => 'Trỏ thẳng từ URL nguồn sang URL đích cuối chỉ qua 1 bước 301.' ),
			'redirect-meta-refresh'     => array( 'cat' => 'links', 'title' => 'Dùng thẻ <meta http-equiv="refresh">', 'fix' => 'Thay meta refresh bằng 301 Redirect phía server.' ),
			'schema-org-missing'        => array( 'cat' => 'schema', 'title' => 'Thiếu Schema Organization / LocalBusiness / TravelAgency', 'fix' => 'Bật Local SEO / Schema trong Rank Math để khai báo Entity doanh nghiệp.' ),
			'schema-breadcrumb-missing' => array( 'cat' => 'schema', 'title' => 'Trang con thiếu BreadcrumbList Schema', 'fix' => 'Bật Breadcrumbs Schema trong Rank Math SEO.' ),
			'social-og-missing'         => array( 'cat' => 'schema', 'title' => 'Thiếu thẻ Open Graph (og:title / og:image)', 'fix' => 'Cấu hình Social Meta trong Rank Math SEO.' ),
			'images-alt-missing'        => array( 'cat' => 'images', 'title' => 'Ảnh thiếu thuộc tính alt', 'fix' => 'Bổ sung văn bản thay thế (alt) mô tả ảnh chứa ngữ cảnh tự nhiên.' ),
			'images-dimensions-missing' => array( 'cat' => 'images', 'title' => 'Nhiều ảnh thiếu width / height (nguy cơ CLS)', 'fix' => 'Khai báo kích thước width/height cho thẻ <img>.' ),
			'images-srcset-missing'     => array( 'cat' => 'images', 'title' => 'Nhiều ảnh thiếu srcset responsive', 'fix' => 'Dùng wp_get_attachment_image() để tự động sinh srcset.' ),
			'eeat-trust-signals'        => array( 'cat' => 'images', 'title' => 'Thiếu tín hiệu E-E-A-T (About/Contact/Privacy/Author)', 'fix' => 'Đặt liên kết Giới thiệu, Liên hệ, Chính sách bảo mật rõ ràng ở Footer.' ),
			'security-hsts-missing'     => array( 'cat' => 'security', 'title' => 'Thiếu header Strict-Transport-Security (HSTS)', 'fix' => 'Bật HSTS trên Cloudflare hoặc cấu hình Nginx/Apache.' ),
			'security-headers-missing'  => array( 'cat' => 'security', 'title' => 'Thiếu header bảo mật (X-Content-Type-Options / X-Frame-Options)', 'fix' => 'Thêm header X-Content-Type-Options: nosniff và X-Frame-Options: SAMEORIGIN.' ),
			'security-x-powered-by'     => array( 'cat' => 'security', 'title' => 'Lộ header X-Powered-By (phiên bản PHP/Server)', 'fix' => 'Tắt expose_php = Off trong php.ini hoặc gỡ header X-Powered-By.' ),
			'security-mixed-content'    => array( 'cat' => 'security', 'title' => 'Phát hiện Mixed Content (http:// trên trang https://)', 'fix' => 'Chuyển toàn bộ tài nguyên ảnh/script/css sang https://.' ),
			'geo-semantic-html'         => array( 'cat' => 'hygiene', 'title' => 'Thiếu thẻ Semantic HTML (<main> / <article>)', 'fix' => 'Bọc nội dung chính trong thẻ <main> và <article> để AI dễ trích xuất.' ),
			'url-hygiene'               => array( 'cat' => 'hygiene', 'title' => 'URL chứa chữ hoa, dấu gạch dưới (_) hoặc quá dài (>115 ký tự)', 'fix' => 'Chuẩn hóa slug chữ thường, dùng dấu gạch ngang (-) và ngắn gọn.' ),
			'html-doctype-charset'      => array( 'cat' => 'hygiene', 'title' => 'Thiếu <!DOCTYPE html> hoặc <meta charset>', 'fix' => 'Kiểm tra header.php đảm bảo chuẩn HTML5.' ),
			'html-lorem-ipsum'          => array( 'cat' => 'hygiene', 'title' => 'Phát hiện chữ mẫu Lorem ipsum trên trang', 'fix' => 'Xóa bỏ nội dung mẫu trước khi xuất bản.' ),
		);

		$cats = array(
			'core'     => array( 'name' => 'Core & Crawlability', 'weight' => 25, 'scores' => array(), 'pass' => 0, 'warn' => 0, 'fail' => 0 ),
			'links'    => array( 'name' => 'Links & Redirects', 'weight' => 15, 'scores' => array(), 'pass' => 0, 'warn' => 0, 'fail' => 0 ),
			'schema'   => array( 'name' => 'Structured Data & Social', 'weight' => 15, 'scores' => array(), 'pass' => 0, 'warn' => 0, 'fail' => 0 ),
			'images'   => array( 'name' => 'Images & E-E-A-T', 'weight' => 15, 'scores' => array(), 'pass' => 0, 'warn' => 0, 'fail' => 0 ),
			'security' => array( 'name' => 'Security & Headers', 'weight' => 15, 'scores' => array(), 'pass' => 0, 'warn' => 0, 'fail' => 0 ),
			'hygiene'  => array( 'name' => 'AI/GEO & HTML Hygiene', 'weight' => 15, 'scores' => array(), 'pass' => 0, 'warn' => 0, 'fail' => 0 ),
		);

		$agg = array();
		foreach ( $defs as $rid => $meta ) {
			$agg[ $rid ] = array(
				'id'     => $rid,
				'cat'    => $meta['cat'],
				'title'  => $meta['title'],
				'fix'    => $meta['fix'],
				'status' => 'pass',
				'urls'   => array(),
			);
		}

		// Site-level robots & sitemap rules.
		if ( ! empty( $robots['issues'] ) ) {
			$agg['crawl-robots-disallow']['status'] = 'fail';
			$agg['crawl-robots-disallow']['urls'][] = $robots['url'] ?? '/robots.txt';
		}
		if ( ! empty( $sitemap['issues'] ) ) {
			$agg['crawl-sitemap-missing']['status'] = 'warn';
			$agg['crawl-sitemap-missing']['urls'][] = $sitemap['url'] ?? '/sitemap_index.xml';
		}

		foreach ( $url_checks as $u ) {
			foreach ( $u['rule_results'] ?? array() as $rid => $st ) {
				if ( ! isset( $agg[ $rid ] ) ) {
					continue;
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

		$counts = array( 'pass' => 0, 'warn' => 0, 'fail' => 0 );
		foreach ( $agg as $rid => &$r ) {
			$r['urls'] = array_values( array_unique( $r['urls'] ) );
			$st        = $r['status'];
			++$counts[ $st ];
			$c_key = $r['cat'];
			if ( isset( $cats[ $c_key ] ) ) {
				++$cats[ $c_key ][ $st ];
				$cats[ $c_key ]['scores'][] = ( 'pass' === $st ? 100 : ( 'warn' === $st ? 50 : 0 ) );
			}
		}
		unset( $r );

		$total_weight = 0;
		$weighted_sum = 0.0;
		foreach ( $cats as $ck => &$cat ) {
			$cat_score    = ! empty( $cat['scores'] ) ? round( array_sum( $cat['scores'] ) / count( $cat['scores'] ) ) : 100;
			$cat['score'] = (int) $cat_score;
			unset( $cat['scores'] );
			$weighted_sum += $cat_score * $cat['weight'];
			$total_weight += $cat['weight'];
		}
		unset( $cat );

		$overall = $total_weight > 0 ? (int) round( $weighted_sum / $total_weight ) : 0;
		$grade   = $overall >= 90 ? 'A' : ( $overall >= 80 ? 'B' : ( $overall >= 70 ? 'C' : ( $overall >= 50 ? 'D' : 'F' ) ) );

		$rules_list = array_values( $agg );
		usort(
			$rules_list,
			static function ( $a, $b ) {
				$ord = array( 'fail' => 0, 'warn' => 1, 'pass' => 2 );
				return ( $ord[ $a['status'] ] ?? 9 ) <=> ( $ord[ $b['status'] ] ?? 9 );
			}
		);

		return array(
			'score'      => $overall,
			'grade'      => $grade,
			'counts'     => $counts,
			'categories' => array_values( $cats ),
			'rules'      => $rules_list,
		);
	}
}
