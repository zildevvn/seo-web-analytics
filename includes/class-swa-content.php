<?php
/**
 * Content & Topical Authority Analyzer
 * Covers 3 Pillars: Content Performance, Content Structure (Topic Clusters & Internal Links), Content Quality (On-page Audit).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWA_Content {

	/**
	 * Pillar 1: Content Performance insights from GSC + GA4.
	 */
	public static function build_content_performance( array $landing_pages, array $queries ): array {
		$q_by_path = array();
		foreach ( $queries as $q ) {
			$p = $q['page_path'] ?? '/';
			$q_by_path[ $p ][] = $q;
		}

		$top_traffic        = array();
		$declining          = array();
		$intent_mismatch    = array();
		$refresh_candidates = array();
		$pillar_candidates  = array();

		foreach ( $landing_pages as $lp ) {
			$path       = $lp['path'] ?? '/';
			$url_qs     = $q_by_path[ $path ] ?? array();
			$kw_count   = count( $url_qs );
			$top_kw     = $url_qs[0]['query'] ?? '';
			$top_intent = $url_qs[0]['intent'] ?? 'informational';

			$enriched = array_merge(
				$lp,
				array(
					'kw_count'   => $kw_count,
					'top_kw'     => $top_kw,
					'top_intent' => $top_intent,
				)
			);

			if ( $lp['sessions'] > 0 || $lp['clicks'] > 0 ) {
				$top_traffic[] = $enriched;
			}
			if ( $lp['clicks_delta'] <= -15.0 || $lp['impressions_delta'] <= -15.0 ) {
				$declining[] = $enriched;
			}
			if ( $lp['sessions'] >= 10 && $lp['engagement_rate'] < 45.0 ) {
				$intent_mismatch[] = $enriched;
			}
			if ( $lp['impressions'] >= 100 && $lp['position'] >= 5.0 && $lp['position'] <= 20.0 ) {
				$refresh_candidates[] = $enriched;
			}
			if ( $kw_count >= 3 || $lp['impressions'] >= 300 ) {
				$pillar_candidates[] = $enriched;
			}
		}

		usort( $top_traffic, static fn( $a, $b ) => $b['sessions'] <=> $a['sessions'] ?: ( $b['clicks'] <=> $a['clicks'] ) );
		usort( $declining, static fn( $a, $b ) => $a['clicks_delta'] <=> $b['clicks_delta'] );
		usort( $intent_mismatch, static fn( $a, $b ) => $b['sessions'] <=> $a['sessions'] );
		usort( $refresh_candidates, static fn( $a, $b ) => $b['impressions'] <=> $a['impressions'] );
		usort( $pillar_candidates, static fn( $a, $b ) => $b['kw_count'] <=> $a['kw_count'] ?: ( $b['impressions'] <=> $a['impressions'] ) );

		return array(
			'top_traffic'        => array_slice( $top_traffic, 0, 10 ),
			'declining'          => array_slice( $declining, 0, 10 ),
			'intent_mismatch'    => array_slice( $intent_mismatch, 0, 10 ),
			'refresh_candidates' => array_slice( $refresh_candidates, 0, 10 ),
			'pillar_candidates'  => array_slice( $pillar_candidates, 0, 10 ),
		);
	}

	/**
	 * Pillar 2: Group landing pages & queries into Topic Clusters by URL directory/silo.
	 */
	public static function build_topic_clusters( array $landing_pages, array $queries ): array {
		$clusters  = array();
		$q_by_path = array();
		foreach ( $queries as $q ) {
			$p = $q['page_path'] ?? '/';
			$q_by_path[ $p ][] = $q;
		}

		foreach ( $landing_pages as $lp ) {
			$path    = $lp['path'] ?? '/';
			$cluster = self::extract_cluster_name( $path );

			if ( ! isset( $clusters[ $cluster ] ) ) {
				$clusters[ $cluster ] = array(
					'cluster'        => $cluster,
					'urls_count'     => 0,
					'clicks'         => 0,
					'impressions'    => 0,
					'sessions'       => 0,
					'key_events'     => 0,
					'total_kw'       => 0,
					'top10_kw'       => 0,
					'cannibal_count' => 0,
					'gap_count'      => 0,
					'pos_sum'        => 0.0,
					'pos_count'      => 0,
				);
			}

			$clusters[ $cluster ]['urls_count']++;
			$clusters[ $cluster ]['clicks']      += (int) $lp['clicks'];
			$clusters[ $cluster ]['impressions'] += (int) $lp['impressions'];
			$clusters[ $cluster ]['sessions']    += (int) $lp['sessions'];
			$clusters[ $cluster ]['key_events']  += (int) $lp['key_events'];
			if ( $lp['position'] > 0 ) {
				$clusters[ $cluster ]['pos_sum'] += (float) $lp['position'];
				$clusters[ $cluster ]['pos_count']++;
			}

			foreach ( $q_by_path[ $path ] ?? array() as $q ) {
				$clusters[ $cluster ]['total_kw']++;
				if ( $q['position'] > 0 && $q['position'] <= 10.0 ) {
					$clusters[ $cluster ]['top10_kw']++;
				}
				if ( ! empty( $q['is_cannibal'] ) ) {
					$clusters[ $cluster ]['cannibal_count']++;
				}
				if ( $q['impressions'] >= 50 && $q['position'] > 20.0 ) {
					$clusters[ $cluster ]['gap_count']++;
				}
			}
		}

		$out = array();
		foreach ( $clusters as $c ) {
			$avg_pos  = $c['pos_count'] > 0 ? round( $c['pos_sum'] / $c['pos_count'], 1 ) : 0.0;
			$strength = 'weak';
			$label    = 'Cần mở rộng';
			if ( $c['top10_kw'] >= 5 || $c['clicks'] >= 100 ) {
				$strength = 'strong';
				$label    = 'Authority mạnh';
			} elseif ( $c['top10_kw'] >= 1 || $c['impressions'] >= 300 ) {
				$strength = 'medium';
				$label    = 'Đang phát triển';
			}

			$out[] = array(
				'cluster'        => $c['cluster'],
				'urls_count'     => $c['urls_count'],
				'clicks'         => $c['clicks'],
				'impressions'    => $c['impressions'],
				'sessions'       => $c['sessions'],
				'key_events'     => $c['key_events'],
				'total_kw'       => $c['total_kw'],
				'top10_kw'       => $c['top10_kw'],
				'cannibal_count' => $c['cannibal_count'],
				'gap_count'      => $c['gap_count'],
				'avg_pos'        => $avg_pos,
				'strength'       => $strength,
				'label'          => $label,
			);
		}

		usort( $out, static fn( $a, $b ) => $b['clicks'] <=> $a['clicks'] ?: ( $b['impressions'] <=> $a['impressions'] ) );
		return $out;
	}

	/**
	 * Extract topic cluster name from URL path.
	 */
	private static function extract_cluster_name( string $path ): string {
		$path = trim( $path, '/' );
		if ( '' === $path ) {
			return '/ (Trang chủ)';
		}
		$parts = explode( '/', $path );
		if ( count( $parts ) === 1 ) {
			return '/' . $parts[0] . ' (Landing)';
		}
		return '/' . $parts[0] . '/*';
	}

	/**
	 * Pillar 3: Run deep On-page Content Quality & Internal Link Graph Audit for up to $limit URLs.
	 */
	public static function audit_site_urls( int $site_id, int $limit = 25 ): array {
		$links = SWA_DB::get_site_links( $site_id );
		if ( empty( $links ) ) {
			return array();
		}

		// Load top queries per path for Semantic Coverage check.
		$raw_queries = SWA_DB::get_site_queries( $site_id, 28 );
		$top_q_map   = array();
		foreach ( $raw_queries as $qr ) {
			$p = SWA_Sync::normalize_path( (string) $qr['page_url'] );
			if ( ! isset( $top_q_map[ $p ] ) || count( $top_q_map[ $p ] ) < 3 ) {
				$top_q_map[ $p ][] = (string) $qr['query'];
			}
		}

		$slice          = array_slice( $links, 0, $limit );
		$results        = array();
		$incoming_count = array();

		foreach ( $slice as $link ) {
			$norm_p   = SWA_Sync::normalize_path( (string) $link->path );
			$item     = self::audit_single_url( (string) $link->url, (string) $link->path, $top_q_map[ $norm_p ] ?? array() );
			$results[] = $item;

			foreach ( $item['_outbound_paths'] as $target_p ) {
				if ( $target_p !== $norm_p ) {
					$incoming_count[ $target_p ] = ( $incoming_count[ $target_p ] ?? 0 ) + 1;
				}
			}
		}

		// Attach incoming internal links count & strip temporary _outbound_paths.
		foreach ( $results as &$res ) {
			$norm_p                = SWA_Sync::normalize_path( $res['path'] );
			$res['incoming_links'] = $incoming_count[ $norm_p ] ?? 0;
			if ( $res['status'] >= 200 && $res['status'] < 300 && 0 === $res['incoming_links'] && '/' !== $norm_p ) {
				$res['issues'][] = 'Thiếu Incoming Link';
			}
			unset( $res['_outbound_paths'] );
		}
		unset( $res );

		update_post_meta( $site_id, '_swa_content_audit', wp_slash( wp_json_encode( $results, JSON_UNESCAPED_UNICODE ) ) );
		update_post_meta( $site_id, '_swa_content_audit_at', current_time( 'mysql' ) );

		return $results;
	}

	/**
	 * Fetch and inspect a single URL's Content Quality (Title/Meta, H1-H3, Semantic Coverage, E-E-A-T, CTA).
	 */
	private static function audit_single_url( string $url, string $path, array $top_queries = array() ): array {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 5,
				'sslverify'   => false,
				'headers'     => array(
					'User-Agent'      => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
					'Accept'          => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
					'Accept-Language' => 'en-US,en;q=0.9,vi;q=0.8',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'url'             => $url,
				'path'            => $path,
				'status'          => 0,
				'title'           => '',
				'title_len'       => 0,
				'meta_len'        => 0,
				'h1_count'        => 0,
				'h2_count'        => 0,
				'h3_count'        => 0,
				'word_count'      => 0,
				'internal_links'  => 0,
				'incoming_links'  => 0,
				'has_schema'      => false,
				'has_cta'         => false,
				'img_count'       => 0,
				'semantic_match'  => false,
				'top_query'       => $top_queries[0] ?? '',
				'issues'          => array( 'Không thể kết nối: ' . $response->get_error_message() ),
				'_outbound_paths' => array(),
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$html   = (string) wp_remote_retrieve_body( $response );

		$title          = '';
		$meta_desc      = '';
		$h1_text        = '';
		$h2_text        = '';
		$h1_count       = 0;
		$h2_count       = 0;
		$h3_count       = 0;
		$word_count     = 0;
		$internal_links = 0;
		$img_count      = 0;
		$outbound_paths = array();
		$has_schema     = false !== stripos( $html, 'application/ld+json' );
		$has_cta        = (bool) preg_match( '/(wa\.me|whatsapp\.com|href=["\']tel:|checkout|book-now|booking|<form)/i', $html );

		if ( '' !== $html && class_exists( 'DOMDocument' ) ) {
			libxml_use_internal_errors( true );
			$dom = new DOMDocument();
			$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
			libxml_clear_errors();

			$titles = $dom->getElementsByTagName( 'title' );
			if ( $titles->length > 0 ) {
				$title = trim( $titles->item( 0 )->textContent );
			}

			foreach ( $dom->getElementsByTagName( 'meta' ) as $meta ) {
				if ( strtolower( (string) $meta->getAttribute( 'name' ) ) === 'description' ) {
					$meta_desc = trim( (string) $meta->getAttribute( 'content' ) );
					break;
				}
			}

			$h1s      = $dom->getElementsByTagName( 'h1' );
			$h1_count = $h1s->length;
			if ( $h1_count > 0 ) {
				$h1_text = trim( $h1s->item( 0 )->textContent );
			}

			$h2s      = $dom->getElementsByTagName( 'h2' );
			$h2_count = $h2s->length;
			foreach ( $h2s as $h2_node ) {
				$h2_text .= ' ' . trim( $h2_node->textContent );
			}

			$h3_count  = $dom->getElementsByTagName( 'h3' )->length;
			$img_count = $dom->getElementsByTagName( 'img' )->length;

			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			foreach ( $dom->getElementsByTagName( 'a' ) as $a ) {
				$href = trim( (string) $a->getAttribute( 'href' ) );
				if ( '' === $href || 0 === strpos( $href, '#' ) || 0 === strpos( $href, 'mailto:' ) || 0 === strpos( $href, 'tel:' ) ) {
					continue;
				}
				if ( 0 === strpos( $href, '/' ) || ( '' !== $host && false !== stripos( $href, $host ) ) ) {
					$internal_links++;
					$outbound_paths[] = SWA_Sync::normalize_path( $href );
				}
			}

			// Strip non-content tags before counting body words.
			$xpath = new DOMXPath( $dom );
			foreach ( $xpath->query( '//script | //style | //noscript | //svg | //header | //footer | //nav' ) as $node ) {
				if ( $node->parentNode ) {
					$node->parentNode->removeChild( $node );
				}
			}
			$body_nodes = $dom->getElementsByTagName( 'body' );
			if ( $body_nodes->length > 0 ) {
				$text       = preg_replace( '/\s+/u', ' ', trim( $body_nodes->item( 0 )->textContent ) );
				$word_count = '' !== $text ? count( preg_split( '/\s+/u', $text ) ) : 0;
			}
		}

		// Regex fallbacks in case DOMDocument failed on malformed HTML5.
		if ( '' !== $html ) {
			if ( '' === $title && preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $m ) ) {
				$title = trim( html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) );
			}
			if ( '' === $meta_desc && preg_match( '/<meta[^>]+name=["\']description["\'][^>]+content=["\'](.*?)["\']/is', $html, $m ) ) {
				$meta_desc = trim( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) );
			}
			if ( 0 === $h1_count && preg_match_all( '/<h1\b[^>]*>(.*?)<\/h1>/is', $html, $m ) ) {
				$h1_count = count( $m[0] );
				$h1_text  = trim( wp_strip_all_tags( $m[1][0] ?? '' ) );
			}
			if ( 0 === $h2_count && preg_match_all( '/<h2\b[^>]*>(.*?)<\/h2>/is', $html, $m ) ) {
				$h2_count = count( $m[0] );
				$h2_text  = trim( wp_strip_all_tags( implode( ' ', $m[1] ) ) );
			}
			if ( 0 === $h3_count && preg_match_all( '/<h3\b[^>]*>/i', $html, $m ) ) {
				$h3_count = count( $m[0] );
			}
			if ( 0 === $img_count && preg_match_all( '/<img\b[^>]*>/i', $html, $m ) ) {
				$img_count = count( $m[0] );
			}
			if ( 0 === $word_count ) {
				$plain      = preg_replace( '/<(script|style|noscript|svg|header|footer|nav)\b[^>]*>.*?<\/\1>/is', ' ', $html );
				$plain      = preg_replace( '/\s+/u', ' ', trim( wp_strip_all_tags( (string) $plain ) ) );
				$word_count = '' !== $plain ? count( preg_split( '/\s+/u', $plain ) ) : 0;
			}
		}

		// Semantic Coverage check: does the top GSC query appear in Title, H1, or H2?
		$top_query      = $top_queries[0] ?? '';
		$semantic_match = true;
		if ( '' !== $top_query ) {
			$haystack = mb_strtolower( $title . ' ' . $h1_text . ' ' . $h2_text );
			$words    = array_filter( preg_split( '/\s+/u', mb_strtolower( $top_query ) ), static fn( $w ) => mb_strlen( $w ) >= 3 );
			$matched  = 0;
			foreach ( $words as $w ) {
				if ( false !== mb_strpos( $haystack, $w ) ) {
					$matched++;
				}
			}
			$semantic_match = empty( $words ) || ( $matched / count( $words ) ) >= 0.6;
		}

		$title_len = mb_strlen( $title );
		$meta_len  = mb_strlen( $meta_desc );
		$issues    = array();

		if ( $status >= 400 || 0 === $status ) {
			$issues[] = "Lỗi HTTP {$status}";
		}
		if ( 0 === $title_len ) {
			$issues[] = 'Thiếu Title';
		} elseif ( $title_len > 65 ) {
			$issues[] = 'Title dài (>65)';
		}
		if ( 0 === $meta_len ) {
			$issues[] = 'Thiếu Meta Desc';
		}
		if ( 0 === $h1_count ) {
			$issues[] = 'Thiếu H1';
		} elseif ( $h1_count > 1 ) {
			$issues[] = "Nhiều H1 ({$h1_count})";
		}
		if ( 0 === $h2_count ) {
			$issues[] = 'Thiếu H2 chia mục';
		}
		if ( $word_count > 0 && $word_count < 400 ) {
			$issues[] = 'Thin Content (<400 chữ)';
		}
		if ( '' !== $top_query && ! $semantic_match ) {
			$issues[] = 'Thiếu từ khóa chính ở Title/H1/H2';
		}
		if ( ! $has_cta ) {
			$issues[] = 'Thiếu CTA/Form';
		}
		if ( ! $has_schema ) {
			$issues[] = 'Thiếu Schema';
		}

		return array(
			'url'             => $url,
			'path'            => $path,
			'status'          => $status,
			'title'           => $title,
			'title_len'       => $title_len,
			'meta_len'        => $meta_len,
			'h1_count'        => $h1_count,
			'h2_count'        => $h2_count,
			'h3_count'        => $h3_count,
			'word_count'      => $word_count,
			'internal_links'  => $internal_links,
			'incoming_links'  => 0,
			'has_schema'      => $has_schema,
			'has_cta'         => $has_cta,
			'img_count'       => $img_count,
			'semantic_match'  => $semantic_match,
			'top_query'       => $top_query,
			'issues'          => $issues,
			'_outbound_paths' => array_values( array_unique( $outbound_paths ) ),
		);
	}

	/**
	 * Scan a High-Impression, Low-CTR URL and generate concrete CTR optimization solutions + AI rewrites.
	 */
	public static function analyze_low_ctr_url( int $site_id, string $url, bool $refresh = false ) {
		$cache_key = '_swa_ctr_opt_' . md5( $url );
		if ( ! $refresh ) {
			$cached = get_post_meta( $site_id, $cache_key, true );
			if ( is_string( $cached ) && '' !== $cached ) {
				$dec = json_decode( $cached, true );
				if ( is_array( $dec ) && ! empty( $dec['url'] ) ) {
					return $dec;
				}
			}
		}

		$resp = wp_remote_get(
			$url,
			array(
				'timeout'     => 12,
				'redirection' => 3,
				'sslverify'   => false,
				'headers'     => array(
					'User-Agent' => 'Mozilla/5.0 (compatible; SWA-CTR-Scanner/1.0)',
				),
			)
		);
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}

		$status = (int) wp_remote_retrieve_response_code( $resp );
		$html   = (string) wp_remote_retrieve_body( $resp );
		if ( $status >= 400 || '' === trim( $html ) ) {
			return new WP_Error( 'swa_ctr_fetch_err', "Không thể đọc trang (HTTP {$status})." );
		}

		$title = '';
		if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $tm ) ) {
			$title = trim( html_entity_decode( wp_strip_all_tags( $tm[1] ), ENT_QUOTES, 'UTF-8' ) );
		}
		$title_len = mb_strlen( $title );

		$meta_desc = '';
		if ( preg_match( '/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)["\']/is', $html, $mm )
			|| preg_match( '/<meta[^>]+content=["\']([^"\']*)["\'][^>]+name=["\']description["\']/is', $html, $mm ) ) {
			$meta_desc = trim( html_entity_decode( $mm[1], ENT_QUOTES, 'UTF-8' ) );
		}
		$meta_len = mb_strlen( $meta_desc );

		$h1 = '';
		if ( preg_match( '/<h1[^>]*>(.*?)<\/h1>/is', $html, $hm ) ) {
			$h1 = trim( html_entity_decode( wp_strip_all_tags( $hm[1] ), ENT_QUOTES, 'UTF-8' ) );
		}

		// Detect JSON-LD Rich Snippet Schema types.
		$schema_types = array();
		if ( preg_match_all( '/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $sm ) ) {
			foreach ( $sm[1] as $json_str ) {
				$decoded = json_decode( trim( $json_str ), true );
				if ( ! is_array( $decoded ) ) {
					continue;
				}
				$flat = (string) wp_json_encode( $decoded );
				if ( preg_match_all( '/"@type"\s*:\s*"([^"]+)"/', $flat, $types_m ) ) {
					foreach ( $types_m[1] as $tp ) {
						$schema_types[ $tp ] = true;
					}
				}
			}
		}
		$schema_list   = array_keys( $schema_types );
		$has_faq       = isset( $schema_types['FAQPage'] );
		$has_rating    = isset( $schema_types['AggregateRating'] ) || isset( $schema_types['Review'] );
		$has_offer     = isset( $schema_types['Offer'] ) || isset( $schema_types['Product'] ) || isset( $schema_types['TouristTrip'] );

		// Pull top GSC queries triggering impressions on this URL.
		$norm_path   = SWA_Sync::normalize_path( $url );
		$raw_queries = SWA_DB::get_site_queries( $site_id, 28 );
		$url_queries = array();
		foreach ( $raw_queries as $qr ) {
			if ( SWA_Sync::normalize_path( (string) $qr['page_url'] ) === $norm_path ) {
				$url_queries[] = array(
					'query'       => (string) $qr['query'],
					'clicks'      => (int) $qr['curr_clicks'],
					'impressions' => (int) $qr['curr_impressions'],
					'ctr'         => round( (float) $qr['curr_ctr'] * 100, 2 ),
					'position'    => round( (float) $qr['curr_position'], 1 ),
				);
			}
		}
		usort( $url_queries, static fn( $a, $b ) => $b['impressions'] <=> $a['impressions'] );
		$top_queries = array_slice( $url_queries, 0, 8 );

		// Rule-based CTR diagnostics.
		$issues  = array();
		$actions = array();
		if ( 0 === $title_len ) {
			$issues[]  = 'Thiếu thẻ <title>.';
			$actions[] = 'Viết ngay Title chuẩn 45–60 ký tự chứa từ khóa có Impressions cao nhất + USP nổi bật.';
		} elseif ( $title_len > 62 ) {
			$issues[]  = "Title quá dài ({$title_len} ký tự) — có thể bị Google cắt chữ (...) trên SERP.";
			$actions[] = 'Rút gọn Title xuống 50–60 ký tự, đưa từ khóa chính và giá trị nổi bật (giá, ưu đãi, số điểm đến) lên đầu.';
		} elseif ( $title_len < 30 ) {
			$issues[]  = "Title quá ngắn ({$title_len} ký tự) — chưa tận dụng hết không gian thu hút click.";
			$actions[] = 'Mở rộng Title lên 45–60 ký tự, bổ sung USP hoặc yếu tố thúc đẩy click (VD: Private Tour, Best Price, 2026).';
		}

		if ( 0 === $meta_len ) {
			$issues[]  = 'Thiếu Meta Description — Google tự trích đoạn ngẫu nhiên từ trang.';
			$actions[] = 'Viết Meta Description 130–155 ký tự tóm tắt lợi ích + Call-to-Action rõ ràng.';
		} elseif ( $meta_len > 160 || $meta_len < 80 ) {
			$issues[]  = "Meta Description chưa tối ưu độ dài ({$meta_len} ký tự, chuẩn 130–155 ký tự).";
			$actions[] = 'Chỉnh sửa Meta Description về 130–155 ký tự kèm lợi ích thực tế & CTA.';
		}

		// Check if top query tokens appear in Title.
		$top_kw = $top_queries[0]['query'] ?? '';
		if ( '' !== $top_kw ) {
			$kw_tokens = array_filter( preg_split( '/\s+/', mb_strtolower( $top_kw ) ), static fn( $t ) => mb_strlen( $t ) >= 3 );
			$title_low = mb_strtolower( $title );
			$matched   = 0;
			foreach ( $kw_tokens as $tk ) {
				if ( false !== mb_strpos( $title_low, $tk ) ) {
					++$matched;
				}
			}
			if ( count( $kw_tokens ) > 0 && $matched < ceil( count( $kw_tokens ) * 0.6 ) ) {
				$issues[]  = "Title chưa khớp sát với từ khóa nhiều Impressions nhất: \"{$top_kw}\".";
				$actions[] = "Chèn cụm từ khóa \"{$top_kw}\" vào phần đầu Title để người tìm kiếm thấy đúng nhu cầu ngay lập tức.";
			}
		}

		if ( ! $has_faq && ! $has_rating ) {
			$issues[]  = 'Thiếu Rich Snippets Schema (FAQPage / AggregateRating) để nổi bật hơn đối thủ trên Google.';
			$actions[] = 'Bổ sung FAQPage Schema (3–4 câu hỏi thực tế) hoặc AggregateRating Schema để hiển thị sao đánh giá / FAQ trên SERP.';
		}

		if ( ! preg_match( '/(\d|₫|\$|vnd|usd|free|miễn phí|giá|price|2025|2026)/iu', $title ) ) {
			$issues[]  = 'Title thiếu yếu tố định lượng thu hút click (con số, giá, năm cập nhật hoặc ưu đãi).';
			$actions[] = 'Thêm con số cụ thể (ví dụ: 4 Islands, Giá từ ..., Cập nhật 2026) vào Title để tăng tỷ lệ click.';
		}

		// Optional Gemini AI CTR Rewrites & Strategy.
		$ai_data    = null;
		$gemini_key = trim( (string) get_option( 'swa_gemini_api_key', '' ) );
		if ( '' !== $gemini_key ) {
			$clean_html = preg_replace( '/<(script|style|noscript|svg)[^>]*>.*?<\/\1>/is', ' ', $html );
			$excerpt    = mb_substr( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $clean_html ) ) ), 0, 2500 );
			$q_lines    = array();
			foreach ( array_slice( $top_queries, 0, 5 ) as $tq ) {
				$q_lines[] = "- {$tq['query']} ({$tq['impressions']} impr, {$tq['clicks']} clicks, CTR {$tq['ctr']}%, Pos {$tq['position']})";
			}

			$prompt = "You are an expert SEO & Conversion Copywriter specializing in maximizing organic SERP CTR.\n"
				. "Analyze why this webpage has HIGH Impressions but LOW CTR, and generate click-winning rewrites.\n"
				. "LANGUAGE RULES:\n"
				. "- Write `diagnosis` and `action_checklist` and `rich_snippet_idea` in VIETNAMESE.\n"
				. "- Write `title_variants` (each <= 60 chars) and `meta_variants` (each 130-155 chars) in the SAME language as the webpage.\n"
				. "URL: {$url}\n"
				. "Current Title ({$title_len} chars): {$title}\n"
				. "Current Meta ({$meta_len} chars): {$meta_desc}\n"
				. "H1: {$h1}\n"
				. 'Existing Schemas: ' . ( ! empty( $schema_list ) ? implode( ', ', $schema_list ) : 'None' ) . "\n"
				. "Top GSC Queries:\n" . ( ! empty( $q_lines ) ? implode( "\n", $q_lines ) : 'N/A' ) . "\n"
				. "Page Excerpt:\n{$excerpt}\n\n"
				. "Return ONLY valid JSON with these exact keys:\n"
				. "{\n"
				. "  \"diagnosis\": \"2-3 sentences in Vietnamese explaining why users see this page on Google but don't click\",\n"
				. "  \"title_variants\": [\n"
				. "    {\"angle\": \"Số liệu / Giá / Cập nhật\", \"title\": \"...\"},\n"
				. "    {\"angle\": \"Lợi ích / USP nổi bật\", \"title\": \"...\"},\n"
				. "    {\"angle\": \"Khớp sát Search Intent\", \"title\": \"...\"}\n"
				. "  ],\n"
				. "  \"meta_variants\": [\n"
				. "    {\"angle\": \"Tập trung USP & CTA\", \"meta\": \"...\"},\n"
				. "    {\"angle\": \"Giải đáp nhanh & Tin cậy\", \"meta\": \"...\"}\n"
				. "  ],\n"
				. "  \"rich_snippet_idea\": \"Specific Schema recommendation (FAQPage/Review/Offer) in Vietnamese\",\n"
				. "  \"action_checklist\": [\"Action 1\", \"Action 2\", \"Action 3\", \"Action 4\"]\n"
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
			if ( ! is_wp_error( $api_resp ) && 200 === (int) wp_remote_retrieve_response_code( $api_resp ) ) {
				$body    = json_decode( wp_remote_retrieve_body( $api_resp ), true );
				$raw_txt = (string) ( $body['candidates'][0]['content']['parts'][0]['text'] ?? '' );
				$parsed  = json_decode( $raw_txt, true );
				if ( is_array( $parsed ) && ! empty( $parsed['title_variants'] ) ) {
					$ai_data = $parsed;
				}
			}
		}

		$result = array(
			'url'           => $url,
			'path'          => $norm_path,
			'scanned_at'    => current_time( 'mysql' ),
			'title'         => $title,
			'title_len'     => $title_len,
			'meta_desc'     => $meta_desc,
			'meta_len'      => $meta_len,
			'h1'            => $h1,
			'schema_types'  => $schema_list,
			'has_faq'       => $has_faq,
			'has_rating'    => $has_rating,
			'has_offer'     => $has_offer,
			'top_queries'   => $top_queries,
			'issues'        => $issues,
			'actions'       => $actions,
			'ai'            => $ai_data,
		);

		update_post_meta( $site_id, $cache_key, wp_slash( wp_json_encode( $result, JSON_UNESCAPED_UNICODE ) ) );

		return $result;
	}
}
