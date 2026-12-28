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

		// Attach incoming internal links count, detect duplicate Titles / Meta Descriptions, & strip temporary fields.
		$title_counts = array();
		$meta_counts  = array();
		foreach ( $results as $r ) {
			if ( $r['status'] >= 200 && $r['status'] < 300 ) {
				$t_key = mb_strtolower( trim( (string) ( $r['title'] ?? '' ) ) );
				$m_key = mb_strtolower( trim( (string) ( $r['_meta_desc'] ?? '' ) ) );
				if ( '' !== $t_key ) {
					$title_counts[ $t_key ] = ( $title_counts[ $t_key ] ?? 0 ) + 1;
				}
				if ( '' !== $m_key ) {
					$meta_counts[ $m_key ] = ( $meta_counts[ $m_key ] ?? 0 ) + 1;
				}
			}
		}

		foreach ( $results as &$res ) {
			$norm_p                = SWA_Sync::normalize_path( $res['path'] );
			$res['incoming_links'] = $incoming_count[ $norm_p ] ?? 0;
			if ( $res['status'] >= 200 && $res['status'] < 300 ) {
				if ( 0 === $res['incoming_links'] && '/' !== $norm_p ) {
					$res['issues'][] = 'Thiếu Incoming Link';
				}
				$t_key = mb_strtolower( trim( (string) ( $res['title'] ?? '' ) ) );
				$m_key = mb_strtolower( trim( (string) ( $res['_meta_desc'] ?? '' ) ) );
				if ( '' !== $t_key && ( $title_counts[ $t_key ] ?? 0 ) > 1 ) {
					$res['duplicate_title'] = true;
					$res['issues'][]        = 'Trùng Title với URL khác';
				}
				if ( '' !== $m_key && ( $meta_counts[ $m_key ] ?? 0 ) > 1 ) {
					$res['duplicate_meta'] = true;
					$res['issues'][]       = 'Trùng Meta Desc với URL khác';
				}
			}
			unset( $res['_outbound_paths'], $res['_meta_desc'] );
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
				'url'              => $url,
				'path'             => $path,
				'status'           => 0,
				'title'            => '',
				'title_len'        => 0,
				'meta_len'         => 0,
				'h1_count'         => 0,
				'h2_count'         => 0,
				'h3_count'         => 0,
				'word_count'       => 0,
				'internal_links'   => 0,
				'incoming_links'   => 0,
				'has_schema'       => false,
				'has_cta'          => false,
				'img_count'        => 0,
				'imgs_missing_alt' => 0,
				'semantic_match'   => false,
				'kw_in_intro'      => false,
				'has_eeat'         => false,
				'ai_tells_count'   => 0,
				'duplicate_title'  => false,
				'duplicate_meta'   => false,
				'top_query'        => $top_queries[0] ?? '',
				'issues'           => array( 'Không thể kết nối: ' . $response->get_error_message() ),
				'_outbound_paths'  => array(),
				'_meta_desc'       => '',
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$html   = (string) wp_remote_retrieve_body( $response );

		// Guard: non-200 or WAF challenge pages must not produce false-positive on-page defects (claude-seo).
		$is_waf_blocked = in_array( $status, array( 403, 429, 503 ), true ) && preg_match( '/(cf-browser-verification|Just a moment\.\.\.|Attention Required!\s*\|\s*Cloudflare|Access denied|Checking your browser)/i', $html );
		if ( 0 === $status || $status >= 400 || $is_waf_blocked ) {
			return array(
				'url'              => $url,
				'path'             => $path,
				'status'           => $status,
				'title'            => '',
				'title_len'        => 0,
				'meta_len'         => 0,
				'h1_count'         => 0,
				'h2_count'         => 0,
				'h3_count'         => 0,
				'word_count'       => 0,
				'internal_links'   => 0,
				'incoming_links'   => 0,
				'has_schema'       => false,
				'has_cta'          => false,
				'img_count'        => 0,
				'imgs_missing_alt' => 0,
				'semantic_match'   => false,
				'kw_in_intro'      => false,
				'has_eeat'         => false,
				'ai_tells_count'   => 0,
				'duplicate_title'  => false,
				'duplicate_meta'   => false,
				'top_query'        => $top_queries[0] ?? '',
				'issues'           => array( $is_waf_blocked ? "Bị chặn WAF/Challenge (HTTP {$status})" : "Lỗi HTTP {$status}" ),
				'_outbound_paths'  => array(),
				'_meta_desc'       => '',
			);
		}

		$title            = '';
		$meta_desc        = '';
		$h1_text          = '';
		$h2_text          = '';
		$h1_count         = 0;
		$h2_count         = 0;
		$h3_count         = 0;
		$word_count       = 0;
		$intro_text       = '';
		$internal_links   = 0;
		$img_count        = 0;
		$imgs_missing_alt = 0;
		$outbound_paths   = array();
		$has_schema       = false !== stripos( $html, 'application/ld+json' );
		$has_cta          = (bool) preg_match( '/(wa\.me|whatsapp\.com|href=["\']tel:|checkout|book-now|booking|<form)/i', $html );
		$has_eeat         = (bool) preg_match( '/(author|byline|datePublished|dateModified|privacy-policy|chinh-sach|about|lien-he|contact)/i', $html );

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

			$h3_count = $dom->getElementsByTagName( 'h3' )->length;
			$imgs     = $dom->getElementsByTagName( 'img' );
			foreach ( $imgs as $img_node ) {
				$w = (string) $img_node->getAttribute( 'width' );
				$h = (string) $img_node->getAttribute( 'height' );
				if ( '1' === $w && '1' === $h ) {
					continue;
				}
				++$img_count;
				if ( ! $img_node->hasAttribute( 'alt' ) ) {
					++$imgs_missing_alt;
				}
			}

			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			foreach ( $dom->getElementsByTagName( 'a' ) as $a ) {
				$href = trim( (string) $a->getAttribute( 'href' ) );
				if ( '' === $href || 0 === strpos( $href, '#' ) || 0 === strpos( $href, 'mailto:' ) || 0 === strpos( $href, 'tel:' ) || 0 === stripos( $href, 'javascript:' ) ) {
					continue;
				}
				$href_host = strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) );
				$is_rel    = 0 === strpos( $href, '/' ) && 0 !== strpos( $href, '//' );
				if ( $is_rel || ( '' !== $host && $href_host === $host ) ) {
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
				$words_arr  = '' !== $text ? preg_split( '/\s+/u', $text ) : array();
				$word_count = count( $words_arr );
				$intro_text = implode( ' ', array_slice( $words_arr, 0, 100 ) );
			}
		}

		// Regex fallbacks in case DOMDocument failed on malformed HTML5.
		if ( '' !== $html ) {
			if ( '' === $title && preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $m ) ) {
				$title = trim( html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) );
			}
			if ( '' === $meta_desc && ( preg_match( '/<meta[^>]+name=["\']description["\'][^>]+content=["\'](.*?)["\']/is', $html, $m ) || preg_match( '/<meta[^>]+content=["\'](.*?)["\'][^>]+name=["\']description["\']/is', $html, $m ) ) ) {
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

		// Semantic Coverage check: does the top GSC query appear in Title, H1, or H2, and first 100 words?
		$top_query      = $top_queries[0] ?? '';
		$semantic_match = true;
		$kw_in_intro    = true;
		if ( '' !== $top_query ) {
			$haystack = mb_strtolower( $title . ' ' . $h1_text . ' ' . $h2_text );
			$words    = array_filter( preg_split( '/\s+/u', mb_strtolower( $top_query ) ), static fn( $w ) => mb_strlen( $w ) >= 3 );
			$matched  = 0;
			$intro_lo = mb_strtolower( $intro_text );
			$intro_m  = 0;
			foreach ( $words as $w ) {
				if ( false !== mb_strpos( $haystack, $w ) ) {
					$matched++;
				}
				if ( '' !== $intro_lo && false !== mb_strpos( $intro_lo, $w ) ) {
					$intro_m++;
				}
			}
			$semantic_match = empty( $words ) || ( $matched / count( $words ) ) >= 0.6;
			$kw_in_intro    = '' === $intro_lo || empty( $words ) || ( $intro_m / count( $words ) ) >= 0.6;
		}

		// AI writing pattern tells (ai-writing-detection.md).
		$ai_tells_count = 0;
		$content_html   = preg_replace( '/<(header|footer|nav)\b[^>]*>.*?<\/\1>/is', ' ', $html );
		$plain_body     = html_entity_decode( wp_strip_all_tags( (string) $content_html ), ENT_QUOTES, 'UTF-8' );
		if ( preg_match_all( '/\b(delve|tapestry|testament|rich cultural heritage|enduring legacy|nestled|vibrant|pivotal|underscore)\b/i', $plain_body, $aim ) ) {
			$ai_tells_count += count( $aim[0] );
		}
		if ( substr_count( $plain_body, '—' ) >= 4 ) {
			$ai_tells_count += 2;
		}

		$title_len = mb_strlen( $title );
		$meta_len  = mb_strlen( $meta_desc );
		$issues    = array();

		if ( $status >= 400 || 0 === $status ) {
			$issues[] = "Lỗi HTTP {$status}";
		}
		if ( 0 === $title_len ) {
			$issues[] = 'Thiếu Title';
		} elseif ( $title_len < 30 ) {
			$issues[] = 'Title quá ngắn (<30)';
		} elseif ( $title_len > 65 ) {
			$issues[] = 'Title dài (>65)';
		}
		if ( 0 === $meta_len ) {
			$issues[] = 'Thiếu Meta Desc';
		} elseif ( $meta_len < 70 ) {
			$issues[] = 'Meta Desc ngắn (<70)';
		} elseif ( $meta_len > 160 ) {
			$issues[] = 'Meta Desc dài (>160)';
		}
		if ( '' !== $title && '' !== $meta_desc && mb_strtolower( $title ) === mb_strtolower( $meta_desc ) ) {
			$issues[] = 'Meta Desc trùng lặp Title';
		}
		if ( 0 === $h1_count ) {
			$issues[] = 'Thiếu H1';
		} elseif ( $h1_count > 1 ) {
			$issues[] = "Nhiều H1 ({$h1_count})";
		}
		if ( 0 === $h2_count ) {
			$issues[] = $h3_count > 0 ? 'Nhảy cấp Heading (H1→H3 thiếu H2)' : 'Thiếu H2 chia mục';
		}
		if ( $word_count > 0 && $word_count < 400 ) {
			$issues[] = 'Thin Content (<400 chữ)';
		}
		if ( '' !== $top_query && ! $semantic_match ) {
			$issues[] = 'Thiếu từ khóa chính ở Title/H1/H2';
		} elseif ( '' !== $top_query && ! $kw_in_intro ) {
			$issues[] = 'Từ khóa chính chưa xuất hiện trong 100 chữ đầu';
		}
		if ( $imgs_missing_alt > 0 ) {
			$issues[] = "Ảnh thiếu alt ({$imgs_missing_alt})";
		}
		if ( ! $has_cta ) {
			$issues[] = 'Thiếu CTA/Form';
		}
		if ( ! $has_schema ) {
			$issues[] = 'Thiếu Schema';
		}
		if ( ! $has_eeat ) {
			$issues[] = 'Thiếu tín hiệu E-E-A-T';
		}
		if ( false !== stripos( $plain_body, 'lorem ipsum' ) ) {
			$issues[] = 'Có chữ mẫu Lorem ipsum';
		} elseif ( $ai_tells_count >= 3 ) {
			$issues[] = "Dấu hiệu văn phong AI ({$ai_tells_count} từ sáo rỗng)";
		}

		return array(
			'url'              => $url,
			'path'             => $path,
			'status'           => $status,
			'title'            => $title,
			'title_len'        => $title_len,
			'meta_len'         => $meta_len,
			'h1_count'         => $h1_count,
			'h2_count'         => $h2_count,
			'h3_count'         => $h3_count,
			'word_count'       => $word_count,
			'internal_links'   => $internal_links,
			'incoming_links'   => 0,
			'has_schema'       => $has_schema,
			'has_cta'          => $has_cta,
			'img_count'        => $img_count,
			'imgs_missing_alt' => $imgs_missing_alt,
			'semantic_match'   => $semantic_match,
			'kw_in_intro'      => $kw_in_intro,
			'has_eeat'         => $has_eeat,
			'ai_tells_count'   => $ai_tells_count,
			'duplicate_title'  => false,
			'duplicate_meta'   => false,
			'top_query'        => $top_query,
			'issues'           => $issues,
			'_outbound_paths'  => array_values( array_unique( $outbound_paths ) ),
			'_meta_desc'       => $meta_desc,
		);
	}

	/**
	 * Scan a High-Impression, Low-CTR URL and generate concrete CTR optimization solutions + AI rewrites.
	 */
	public static function analyze_low_ctr_url( int $site_id, string $url, bool $refresh = false ) {
		$cache_key  = '_swa_ctr_opt_' . md5( $url );
		$gemini_key = trim( (string) get_option( 'swa_gemini_api_key', '' ) );
		if ( ! $refresh ) {
			$cached = get_post_meta( $site_id, $cache_key, true );
			if ( is_string( $cached ) && '' !== $cached ) {
				$dec = json_decode( $cached, true );
				if ( is_array( $dec ) && ! empty( $dec['url'] ) && ( '' === $gemini_key || ( ! empty( $dec['ai'] ) && isset( $dec['ai']['h2_suggestions'] ) ) ) ) {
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
		$meta_desc = '';
		if ( preg_match( '/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)["\']/is', $html, $mm )
			|| preg_match( '/<meta[^>]+content=["\']([^"\']*)["\'][^>]+name=["\']description["\']/is', $html, $mm ) ) {
			$meta_desc = trim( html_entity_decode( $mm[1], ENT_QUOTES, 'UTF-8' ) );
		}
		$meta_echoes_title = false;
		if ( '' !== $title && '' !== $meta_desc ) {
			$t_cmp = mb_strtolower( trim( preg_replace( '/\s+/', ' ', $title ) ) );
			$m_cmp = mb_strtolower( trim( preg_replace( '/\s+/', ' ', $meta_desc ) ) );
			if ( mb_strlen( $t_cmp ) >= 15 && ( $m_cmp === $t_cmp || 0 === mb_strpos( $m_cmp, $t_cmp ) ) ) {
				$meta_echoes_title = true;
			}
		}
		$title_len = mb_strlen( $title );
		$meta_len  = mb_strlen( $meta_desc );

		$main_html_for_faq = preg_replace( '/<(header|footer|nav|aside|script|style|noscript|svg)[^>]*>.*?<\/\1>|<!--.*?-->/is', ' ', $html );
		$main_html_for_faq = is_string( $main_html_for_faq ) ? $main_html_for_faq : $html;
		$has_faq_schema    = ( false !== stripos( $html, 'FAQPage' ) );
		$has_faq_section   = (bool) preg_match( '/<h[23][^>]*>[^<]*(?:\?|faq|câu hỏi thường gặp|hỏi\s*[&và\-]*\s*đáp)[^<]*<\/h[23]>/iu', $main_html_for_faq )
			|| (bool) preg_match( '/class=["\'][^"\']*(?:faq|accordion|rank-math-faq|yoast-faq)[^"\']*["\']/i', $main_html_for_faq );
		$missing_faq       = ( ! $has_faq_schema || ! $has_faq_section );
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

		$h2_list = array();
		if ( preg_match_all( '/<h2[^>]*>(.*?)<\/h2>/is', $main_html_for_faq, $h2m ) ) {
			foreach ( $h2m[1] as $raw_h2 ) {
				$clean_h2 = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $raw_h2 ), ENT_QUOTES, 'UTF-8' ) ) );
				if ( '' !== $clean_h2 && mb_strlen( $clean_h2 ) >= 3 ) {
					$h2_list[] = $clean_h2;
				}
			}
		}
		$h2_list = array_slice( array_values( array_unique( $h2_list ) ), 0, 15 );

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
		$ai_data  = null;
		$ai_error = '';
		if ( '' !== $gemini_key ) {
			$focus_kw   = $top_kw;
			foreach ( SWA_DB::get_site_links( $site_id ) as $lk ) {
				$lk_arr = is_object( $lk ) ? get_object_vars( $lk ) : (array) $lk;
				if ( SWA_Sync::normalize_path( (string) ( $lk_arr['url'] ?? '' ) ) === $norm_path && ! empty( $lk_arr['primary_keyword'] ) ) {
					$focus_kw = trim( (string) $lk_arr['primary_keyword'] );
					break;
				}
			}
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
				. "- Write `title_variants` (each <= 60 chars) and `meta_variants` (each 120-155 chars) in the SAME language as the webpage.\n"
				. ( '' !== $focus_kw ? "- Each `meta_variants[].meta` MUST contain the EXACT contiguous Focus Keyword phrase `{$focus_kw}` (case-insensitive; do NOT split or reorder words inside `{$focus_kw}`).\n" : '' )
				. "- ANTI-AI RULES (WP:AISIGNS): Avoid AI buzzwords (`delve`, `vibrant`, `unveil`, `embark`, `crucial`, `tapestry`), inflated claims (`testament`, `ultimate`, `must-visit`), negative parallelisms (`not just X, it's Y`), and `—`/`–`.\n"
				. "URL: {$url}\n"
				. ( '' !== $focus_kw ? "Target Focus Keyword: {$focus_kw}\n" : '' )
				. "Current Title ({$title_len} chars): {$title}\n"
				. "Current Meta ({$meta_len} chars): {$meta_desc}\n"
				. "H1: {$h1}\n"
				. "Current H2 Headings on Page:\n" . ( ! empty( $h2_list ) ? '- ' . implode( "\n- ", $h2_list ) : 'None' ) . "\n"
				. 'Existing Schemas: ' . ( ! empty( $schema_list ) ? implode( ', ', $schema_list ) : 'None' ) . "\n"
				. "Top GSC Queries:\n" . ( ! empty( $q_lines ) ? implode( "\n", $q_lines ) : 'N/A' ) . "\n"
				. "Page Excerpt:\n{$excerpt}\n\n"
				. "H2 OPTIMIZATION RULES:\n"
				. "- Compare Current H2 Headings against Top GSC Queries.\n"
				. "- Generate 2-4 concrete `h2_suggestions` (in the SAME language as the webpage for `proposed_h2` and `intro_paragraph`; `reason` in Vietnamese):\n"
				. "  * Use `type: \"rewrite\"` when an existing H2 should be rewritten to naturally target high-impression GSC keywords (`current_h2` = exact current H2, `intro_paragraph` = \"\").\n"
				. "  * Use `type: \"add\"` when the page lacks an H2 covering an important GSC query (`current_h2` = \"\", `intro_paragraph` = a concise 1-2 sentence, 35-55 word copy-ready opening paragraph in the webpage language to paste directly under that H2).\n"
				. "- In `action_checklist`, list concrete CRO/technical actions (above-the-fold pricing/summary table, CTA placement, schema, mobile UX/speed). Do NOT put generic H2 advice like 'Tối ưu hóa thẻ H2...' in `action_checklist` because `h2_suggestions` already handles it.\n\n"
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
				. "  \"h2_suggestions\": [\n"
				. "    {\"type\": \"rewrite\", \"current_h2\": \"...\", \"proposed_h2\": \"...\", \"intro_paragraph\": \"\", \"reason\": \"...\"},\n"
				. "    {\"type\": \"add\", \"current_h2\": \"\", \"proposed_h2\": \"...\", \"intro_paragraph\": \"...\", \"reason\": \"...\"}\n"
				. "  ],\n"
				. "  \"rich_snippet_idea\": \"Specific Schema recommendation (FAQPage/Review/Offer) in Vietnamese\",\n"
				. "  \"action_checklist\": [\"Action 1\", \"Action 2\", \"Action 3\"]\n"
				. '}';

			if ( class_exists( 'SWA_Blog' ) ) {
				$api_res = SWA_Blog::call_gemini_json( $prompt, $gemini_key, false, 0.5 );
				if ( is_wp_error( $api_res ) ) {
					$ai_error = $api_res->get_error_message();
				} else {
					$parsed = $api_res['data'] ?? array();
					if ( is_array( $parsed ) && ! empty( $parsed['title_variants'] ) ) {
						if ( '' !== $focus_kw && ! empty( $parsed['meta_variants'] ) && is_array( $parsed['meta_variants'] ) ) {
							foreach ( $parsed['meta_variants'] as &$mv ) {
								if ( is_array( $mv ) && isset( $mv['meta'] ) ) {
									$mv['meta'] = SWA_Blog::ensure_focus_keyword_in_meta_desc( (string) $mv['meta'], $focus_kw );
								}
							}
							unset( $mv );
						}
						if ( ! isset( $parsed['h2_suggestions'] ) || ! is_array( $parsed['h2_suggestions'] ) ) {
							$parsed['h2_suggestions'] = array();
						}
						$ai_data = $parsed;
					} else {
						$ai_error = 'Gemini không trả về được các phương án Title/Meta hợp lệ.';
					}
				}
			} else {
				$ai_error = 'Không tìm thấy module SWA_Blog để gọi Gemini API.';
			}
		}

		$result = array(
			'url'            => $url,
			'path'           => $norm_path,
			'scanned_at'     => current_time( 'mysql' ),
			'title'          => $title,
			'title_len'      => $title_len,
			'meta_desc'      => $meta_desc,
			'meta_len'       => $meta_len,
			'h1'             => $h1,
			'schema_types'   => $schema_list,
			'has_faq'        => $has_faq,
			'has_rating'     => $has_rating,
			'has_offer'      => $has_offer,
			'top_queries'    => $top_queries,
			'issues'         => $issues,
			'actions'        => $actions,
			'ai'             => $ai_data,
			'ai_error'       => $ai_error,
			'has_gemini_key' => ( '' !== $gemini_key ),
		);

		update_post_meta( $site_id, $cache_key, wp_slash( wp_json_encode( $result, JSON_UNESCAPED_UNICODE ) ) );

		return $result;
	}

	/**
	 * Scan target URL + related pages on the same domain to provide:
	 * - Current H1/H2/H3 outline & keyword coverage
	 * - Concrete H2/H3 optimization + copy-ready in-depth section (Gemini AI)
	 * - 3-5 specific internal link opportunities from related pages that do not yet link to target URL.
	 */
	public static function analyze_page_push_top10( int $site_id, string $url, string $query = '', bool $refresh = false, string $task_title = '', string $task_cause = '' ) {
		$cache_key = '_swa_top10_opt_v6_' . md5( $url . '|' . mb_strtolower( trim( $query ) ) . '|' . $task_title . '|' . $task_cause );
		if ( ! $refresh ) {
			$cached = get_post_meta( $site_id, $cache_key, true );
			if ( is_string( $cached ) && '' !== $cached ) {
				$dec = json_decode( $cached, true );
				if ( is_array( $dec ) && ! empty( $dec['url'] ) && isset( $dec['cro_audit'], $dec['issue_type'], $dec['deterministic_plan'], $dec['hero_snapshot'] ) && array_key_exists( 'keyword_mapping', $dec ) && array_key_exists( 'focus_keyword', $dec ) ) {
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
				'headers'     => array( 'User-Agent' => 'Mozilla/5.0 (compatible; SWA-Top10-Scanner/1.0)' ),
			)
		);
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$status = (int) wp_remote_retrieve_response_code( $resp );
		$html   = (string) wp_remote_retrieve_body( $resp );
		if ( $status >= 400 || '' === trim( $html ) ) {
			return new WP_Error( 'swa_top10_fetch_err', "Không thể đọc trang mục tiêu (HTTP {$status})." );
		}

		$title = '';
		if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $tm ) ) {
			$title = trim( html_entity_decode( wp_strip_all_tags( $tm[1] ), ENT_QUOTES, 'UTF-8' ) );
		}
		$meta_desc = '';
		if ( preg_match( '/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)["\']/is', $html, $mm )
			|| preg_match( '/<meta[^>]+content=["\']([^"\']*)["\'][^>]+name=["\']description["\']/is', $html, $mm ) ) {
			$meta_desc = trim( html_entity_decode( $mm[1], ENT_QUOTES, 'UTF-8' ) );
		}
		$meta_echoes_title = false;
		if ( '' !== $title && '' !== $meta_desc ) {
			$t_cmp = mb_strtolower( trim( preg_replace( '/\s+/', ' ', $title ) ) );
			$m_cmp = mb_strtolower( trim( preg_replace( '/\s+/', ' ', $meta_desc ) ) );
			if ( mb_strlen( $t_cmp ) >= 15 && ( $m_cmp === $t_cmp || 0 === mb_strpos( $m_cmp, $t_cmp ) ) ) {
				$meta_echoes_title = true;
			}
		}
		$title_len = mb_strlen( $title );
		$meta_len  = mb_strlen( $meta_desc );

		$main_html_for_faq = preg_replace( '/<(header|footer|nav|aside|script|style|noscript|svg)[^>]*>.*?<\/\1>|<!--.*?-->/is', ' ', $html );
		$main_html_for_faq = is_string( $main_html_for_faq ) ? $main_html_for_faq : $html;
		$has_faq_schema    = ( false !== stripos( $html, 'FAQPage' ) );
		$has_faq_section   = (bool) preg_match( '/<h[23][^>]*>[^<]*(?:\?|faq|câu hỏi thường gặp|hỏi\s*[&và\-]*\s*đáp)[^<]*<\/h[23]>/iu', $main_html_for_faq )
			|| (bool) preg_match( '/class=["\'][^"\']*(?:faq|accordion|rank-math-faq|yoast-faq)[^"\']*["\']/i', $main_html_for_faq );
		$missing_faq       = ( ! $has_faq_schema || ! $has_faq_section );

		$extract_headings = static function ( string $tag ) use ( $html ): array {
			$out = array();
			if ( preg_match_all( '/<' . $tag . '[^>]*>(.*?)<\/' . $tag . '>/is', $html, $m ) ) {
				foreach ( $m[1] as $raw ) {
					$txt = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $raw ), ENT_QUOTES, 'UTF-8' ) ) );
					if ( '' !== $txt ) {
						$out[] = $txt;
					}
				}
			}
			return $out;
		};

		$h1_list    = $extract_headings( 'h1' );
		$h2_list    = $extract_headings( 'h2' );
		$h3_list    = $extract_headings( 'h3' );
		$clean_html = preg_replace( '/<(script|style|noscript|svg)[^>]*>.*?<\/\1>/is', ' ', $html );
		$plain_text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $clean_html ) ) );
		$word_count = '' === $plain_text ? 0 : count( preg_split( '/\s+/', $plain_text ) );

		// Related GSC queries on this URL for semantic coverage.
		$norm_path   = SWA_Sync::normalize_path( $url );
		$raw_queries = SWA_DB::get_site_queries( $site_id, 28 );
		$url_queries = array();
		foreach ( $raw_queries as $qr ) {
			if ( SWA_Sync::normalize_path( (string) $qr['page_url'] ) === $norm_path ) {
				$url_queries[] = array(
					'query'       => (string) $qr['query'],
					'impressions' => (int) $qr['curr_impressions'],
					'position'    => round( (float) $qr['curr_position'], 1 ),
				);
			}
		}
		usort( $url_queries, static fn( $a, $b ) => $b['impressions'] <=> $a['impressions'] );
		$top_queries = array_slice( $url_queries, 0, 8 );
		if ( '' === trim( $query ) && ! empty( $top_queries ) ) {
			$query = $top_queries[0]['query'];
		}
		$gsc_query = trim( $query );

		// Resolve WP-Admin Focus Keyword & Keyword Mapping Gate (never treat raw GSC query as primary keyword by default).
		$links_by_path = array();
		foreach ( SWA_DB::get_site_links( $site_id ) as $lk ) {
			$lk_arr = is_object( $lk ) ? get_object_vars( $lk ) : (array) $lk;
			$l_path = SWA_Sync::normalize_path( (string) ( $lk_arr['url'] ?? '' ) );
			if ( '' !== $l_path ) {
				$links_by_path[ $l_path ] = $lk_arr;
			}
		}
		$wp_focus_kw = trim( (string) ( $links_by_path[ $norm_path ]['primary_keyword'] ?? '' ) );
		if ( '' === $wp_focus_kw && function_exists( 'url_to_postid' ) && function_exists( 'get_post_meta' ) ) {
			$local_pid = (int) url_to_postid( $url );
			if ( $local_pid > 0 ) {
				$rm_kw = trim( (string) get_post_meta( $local_pid, 'rank_math_focus_keyword', true ) );
				$yo_kw = '' !== $rm_kw ? $rm_kw : trim( (string) get_post_meta( $local_pid, '_yoast_wpseo_focuskw', true ) );
				if ( '' !== $yo_kw ) {
					$wp_focus_kw = $yo_kw;
					if ( ! isset( $links_by_path[ $norm_path ] ) ) {
						$links_by_path[ $norm_path ] = array( 'url' => $url );
					}
					$links_by_path[ $norm_path ]['primary_keyword'] = $wp_focus_kw;
				}
			}
		}
		$keyword_mapping = ( '' !== $gsc_query && class_exists( 'SWA_Sync' ) )
			? SWA_Sync::evaluate_keyword_mapping( $gsc_query, $url, $links_by_path )
			: null;
		$is_kw_mismatch  = ( is_array( $keyword_mapping ) && empty( $keyword_mapping['aligned'] ) );

		// On-page keyword checks ALWAYS evaluate against WP-Admin Focus Keyword (or URL slug topic on mismatch, never raw mismatched GSC query).
		if ( '' !== $wp_focus_kw ) {
			$effective_target_kw = $wp_focus_kw;
		} elseif ( $is_kw_mismatch && ! empty( $keyword_mapping['primary_keyword'] ) ) {
			$effective_target_kw = (string) $keyword_mapping['primary_keyword'];
		} else {
			$effective_target_kw = $gsc_query;
		}
		$kw_parts            = array_values( array_filter( array_map( 'trim', explode( ',', $effective_target_kw ) ) ) );
		$primary_kw          = $kw_parts[0] ?? $effective_target_kw;
		$kw_low              = mb_strtolower( $primary_kw );
		$title_low   = mb_strtolower( $title );
		$h1_low      = mb_strtolower( implode( ' ', $h1_list ) );
		$h2_low      = mb_strtolower( implode( ' ', $h2_list ) );
		$body_low    = mb_strtolower( $plain_text );

		$kw_in_title = false;
		$kw_in_h1    = false;
		$kw_in_h2    = false;
		$kw_count    = 0;
		foreach ( $kw_parts as $kp ) {
			$kl = mb_strtolower( $kp );
			if ( '' === $kl ) {
				continue;
			}
			if ( false !== mb_strpos( $title_low, $kl ) ) { $kw_in_title = true; }
			if ( false !== mb_strpos( $h1_low, $kl ) ) { $kw_in_h1 = true; }
			if ( false !== mb_strpos( $h2_low, $kl ) ) { $kw_in_h2 = true; }
			$kw_count += mb_substr_count( $body_low, $kl );
		}

		// SXO & Conversion readiness check on the target page.
		$cro_audit = class_exists( 'SWA_Sync' )
			? SWA_Sync::extract_cro_signals( $html )
			: array(
				'has_above_fold_cta'   => false,
				'has_whatsapp_or_chat' => false,
				'has_booking_form'     => false,
				'has_pricing_info'     => false,
				'has_trust_signals'    => false,
			);
		$hero_snapshot = class_exists( 'SWA_Sync' )
			? SWA_Sync::extract_hero_snapshot( $html )
			: array(
				'above_fold_ctas' => array(),
				'price_snippets'  => array(),
				'trust_snippets'  => array(),
				'above_fold_text' => '',
			);

		// Classify issue context from task_title & task_cause so scan output & suggestions match the root cause.
		$title_low_ctx = mb_strtolower( $task_title );
		$cause_low_ctx = mb_strtolower( $task_cause );
		$issue_type    = 'content';
		if ( false !== mb_strpos( $title_low_ctx, '[cro/sxo]' ) || false !== mb_strpos( $title_low_ctx, 'chuyển đổi' ) ) {
			$issue_type = 'cro';
		} elseif ( false !== mb_strpos( $title_low_ctx, 'ctr thấp' ) || false !== mb_strpos( $title_low_ctx, 'impressions cao' ) ) {
			$issue_type = 'ctr';
		} elseif (
			$is_kw_mismatch
			|| false !== mb_strpos( $title_low_ctx, 'xung đột từ khóa' )
			|| false !== mb_strpos( $title_low_ctx, '[keyword mapping]' )
			|| false !== mb_strpos( $title_low_ctx, 'lệch focus keyword' )
			|| false !== mb_strpos( $cause_low_ctx, 'lệch' )
			|| false !== mb_strpos( $cause_low_ctx, 'không khớp focus keyword' )
		) {
			$issue_type = 'cannibalization';
		} elseif ( false !== mb_strpos( $cause_low_ctx, 'http status' ) || false !== mb_strpos( $cause_low_ctx, 'chặn index' ) || false !== mb_strpos( $cause_low_ctx, 'canonical' ) || false !== mb_strpos( $cause_low_ctx, '2mb' ) ) {
			$issue_type = 'technical';
		}
		$show_internal_links = in_array( $issue_type, array( 'content', 'cannibalization' ), true );

		// Scan related pages on same domain only when internal linking is relevant to the issue type.
		// On Keyword Mapping mismatch with a known recommended target URL, find sources to link TO that recommended URL.
		$il_target_url  = ( $is_kw_mismatch && ! empty( $keyword_mapping['recommended_url'] ) ) ? (string) $keyword_mapping['recommended_url'] : $url;
		$il_target_path = SWA_Sync::normalize_path( $il_target_url );
		$il_target_kw   = ( $is_kw_mismatch && ! empty( $keyword_mapping['recommended_url'] ) ) ? $gsc_query : ( '' !== $primary_kw ? $primary_kw : $gsc_query );
		$internal_links = $show_internal_links
			? self::find_internal_link_candidates( $site_id, $il_target_url, $il_target_path, $il_target_kw )
			: array();

		// Deterministic Root-Cause Action Plan (works even without Gemini API Key).
		$det_actions     = array();
		$det_diagnosis   = '';
		$cta_snippet     = '';
		$faq_snippet     = '';

		if ( 'cro' === $issue_type ) {
			$gaps_lbl = array();
			if ( empty( $cro_audit['has_above_fold_cta'] ) ) {
				$gaps_lbl[]    = 'thiếu nút CTA Above-the-fold';
				$det_actions[] = 'Đưa nút CTA chính ("Đặt Tour / Nhận Báo Giá") + tóm tắt giá/ưu đãi lên ngay màn hình đầu tiên (Above-the-fold), rút gọn đoạn mở bài <= 3 dòng.';
				$cta_snippet   = "<div class=\"swa-hero-cta\" style=\"padding:16px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;margin:14px 0;\">\n"
					. "  <p style=\"margin:0 0 10px;font-weight:600;\">Giá từ <strong>... / khách</strong> · Khởi hành hàng ngày · Hủy miễn phí trước 24h</p>\n"
					. "  <div style=\"display:flex;gap:10px;flex-wrap:wrap;\">\n"
					. "    <a href=\"#booking-form\" class=\"button primary\" style=\"padding:10px 18px;background:#0f766e;color:#fff;border-radius:6px;text-decoration:none;font-weight:700;\">Đặt Tour Ngay</a>\n"
					. "    <a href=\"https://wa.me/YOUR_NUMBER\" target=\"_blank\" rel=\"noopener\" style=\"padding:10px 18px;border:1px solid #0f766e;color:#0f766e;border-radius:6px;text-decoration:none;font-weight:600;\">Chat WhatsApp / Tư vấn</a>\n"
					. "  </div>\n"
					. "</div>";
			}
			if ( empty( $cro_audit['has_booking_form'] ) ) {
				$gaps_lbl[]    = 'chưa có Form đặt dịch vụ trực tiếp';
				$det_actions[] = 'Bổ sung Form đặt tour / nhận báo giá ngắn (Họ tên, SĐT/WhatsApp, Ngày đi, Số khách) ở vị trí dễ thấy hoặc gắn neo #booking-form cho nút CTA đầu trang.';
			}
			if ( empty( $cro_audit['has_whatsapp_or_chat'] ) ) {
				$gaps_lbl[]    = 'thiếu nút Chat nhanh (WhatsApp/Zalo)';
				$det_actions[] = 'Gắn nút Chat nhanh (WhatsApp / Zalo / Gọi ngay) nổi ở góc màn hình và ngay cạnh CTA đầu trang.';
			}
			if ( empty( $cro_audit['has_pricing_info'] ) ) {
				$gaps_lbl[]    = 'thiếu thông tin giá minh bạch';
				$det_actions[] = 'Hiển thị rõ khoảng giá hoặc bảng giá khởi điểm ngay trên màn hình đầu tiên để khách ra quyết định nhanh.';
			}
			if ( empty( $cro_audit['has_trust_signals'] ) ) {
				$gaps_lbl[]    = 'thiếu tín hiệu tin cậy';
				$det_actions[] = 'Thêm thanh Trust Bar (điểm đánh giá 4.9/5, số lượng khách đã phục vụ, chính sách hủy miễn phí) ngay dưới nút CTA.';
			}
			if ( $missing_faq ) {
				$gaps_lbl[]    = empty( $has_faq_schema ) ? 'thiếu FAQPage Schema JSON-LD' : 'thiếu mục FAQ hiển thị';
				$det_actions[] = empty( $has_faq_schema )
					? 'Gắn FAQPage Schema JSON-LD (qua Rank Math/Yoast FAQ Block hoặc dán đoạn JSON-LD mẫu bên dưới) để giải đáp thắc mắc trước khi đặt tour.'
					: 'Hiển thị mục Câu hỏi thường gặp (H2/H3) trực tiếp trên trang để khớp với FAQPage Schema.';
			}
			if ( empty( $cro_audit['has_commercial_schema'] ) ) {
				$det_actions[] = 'Bổ sung Schema JSON-LD thương mại (TouristTrip / Product / Service + AggregateRating) để tăng độ tin cậy trên SERP.';
			}
			$hero_found = array();
			if ( ! empty( $hero_snapshot['above_fold_ctas'] ) ) {
				$hero_found[] = 'CTA: ' . implode( ', ', array_slice( $hero_snapshot['above_fold_ctas'], 0, 2 ) );
			}
			if ( ! empty( $hero_snapshot['price_snippets'] ) ) {
				$hero_found[] = 'Giá: ' . implode( ', ', array_slice( $hero_snapshot['price_snippets'], 0, 2 ) );
			}
			if ( ! empty( $hero_snapshot['trust_snippets'] ) ) {
				$hero_found[] = 'Trust: ' . implode( ', ', array_slice( $hero_snapshot['trust_snippets'], 0, 2 ) );
			}
			$hero_ack = ! empty( $hero_found ) ? 'Hero đã có sẵn (' . implode( ' · ', $hero_found ) . '). ' : '';
			$det_diagnosis = ! empty( $gaps_lbl )
				? $hero_ack . 'Trang đang đón đúng traffic có nhu cầu nhưng còn thiếu: ' . implode( ', ', $gaps_lbl ) . '.'
				: $hero_ack . 'Các tín hiệu CRO cơ bản đã có mặt; hãy kiểm tra lại tracking Key Event GA4, ma sát đặt tour (widget đặt trực tiếp vs cuộn neo #form-booking-tour), hiển thị Above-the-fold trên mobile và tốc độ phản hồi Form/Chat.';
		} elseif ( 'ctr' === $issue_type ) {
			$ctr_gaps = array();
			if ( 0 === $title_len || $title_len < 30 || $title_len > 62 ) {
				$ctr_gaps[]    = "SEO Title ({$title_len} ký tự, chuẩn 50–60)";
				$det_actions[] = "Viết lại SEO Title chuẩn 50–60 ký tự, đặt '{$primary_kw}' ở nửa đầu kèm lợi ích/năm " . gmdate( 'Y' ) . '/giá ưu đãi để tăng tỷ lệ click.';
			}
			if ( 0 === $meta_len || $meta_len > 155 || $meta_echoes_title ) {
				$ctr_gaps[]    = $meta_echoes_title ? 'Meta Description lặp lại SEO Title' : "Meta Description ({$meta_len} ký tự, chuẩn 120–155)";
				$det_actions[] = 'Viết Meta Description 120–155 ký tự nêu rõ USP, giá khởi điểm/ưu đãi và CTA thu hút click trên SERP.';
			}
			if ( $missing_faq ) {
				$ctr_gaps[]    = 'thiếu FAQ/FAQPage Schema';
				$det_actions[] = 'Bổ sung FAQPage Schema JSON-LD để tăng cơ hội hiển thị Rich Snippet mở rộng diện tích trên Google.';
			}
			if ( empty( $cro_audit['has_commercial_schema'] ) ) {
				$det_actions[] = 'Bổ sung AggregateRating / Offer Schema để hiển thị sao đánh giá & giá trên kết quả tìm kiếm.';
			}
			$det_diagnosis = ! empty( $ctr_gaps )
				? 'CTR thấp do đoạn hiển thị SERP (Snippet) chưa tối ưu: ' . implode( ', ', $ctr_gaps ) . '.'
				: 'Title & Meta hiện tại đã đúng độ dài chuẩn; hãy thử nghiệm viết lại tiêu đề theo hướng nêu lợi ích cụ thể/con số để nổi bật hơn Top 3 đối thủ.';
		} elseif ( 'technical' === $issue_type ) {
			$det_diagnosis = 'Trang đang gặp rào cản kỹ thuật (Index / Canonical / HTTP Status / HTML size) cần xử lý trước khi tối ưu nội dung.';
			$det_actions[] = 'Kiểm tra và khắc phục đúng lỗi kỹ thuật nêu trong Nguyên nhân gốc (HTTP Status, thẻ noindex, Canonical tự trỏ hoặc dung lượng HTML < 2MB).';
			$det_actions[] = 'Sau khi sửa, dùng Google Search Console -> URL Inspection -> Test Live URL & Request Indexing.';
		} elseif ( 'cannibalization' === $issue_type ) {
			if ( $is_kw_mismatch ) {
				$rec_url       = trim( (string) ( $keyword_mapping['recommended_url'] ?? '' ) );
				$kw_origin_lbl = '' !== $wp_focus_kw ? 'Focus Keyword chính thức của trang' : 'chủ đề chính theo URL slug của trang';
				$det_diagnosis = "Query GSC '{$gsc_query}' KHÔNG khớp với {$kw_origin_lbl} là '{$primary_kw}' ({$keyword_mapping['reason']}). Không nên sửa SEO Title hay H1 sang '{$gsc_query}' vì sẽ làm lệch chủ đề chính của trang.";
				if ( $kw_in_title && $kw_in_h1 ) {
					$det_actions[] = "Giữ vững SEO Title và H1 hiện tại đang tối ưu đúng cho '{$primary_kw}' — KHÔNG thay thế bằng '{$gsc_query}'.";
				} else {
					if ( ! $kw_in_title ) {
						$det_actions[] = "'{$primary_kw}' chưa có trong SEO Title hiện tại (\"{$title}\", {$title_len} ký tự) — nếu chỉnh Title, hãy tối ưu cho '{$primary_kw}' (50–60 ký tự), tuyệt đối KHÔNG dùng '{$gsc_query}'.";
					}
					if ( ! $kw_in_h1 ) {
						$h1_cur        = ! empty( $h1_list[0] ) ? $h1_list[0] : 'Trống';
						$det_actions[] = "'{$primary_kw}' chưa có trong H1 hiện tại (\"{$h1_cur}\") — nếu chỉnh H1, hãy chứa tự nhiên '{$primary_kw}', KHÔNG dùng '{$gsc_query}'.";
					}
				}
				if ( '' !== $rec_url ) {
					$det_actions[] = "Đặt Internal Link từ trang này (hoặc các bài liên quan bên dưới) với anchor text '{$gsc_query}' trỏ về trang đích phù hợp hơn: {$rec_url}.";
				} else {
					$det_actions[] = "Website hiện chưa có trang chuyên biệt cho '{$gsc_query}'. Nếu dịch vụ/nhu cầu '{$gsc_query}' mang lại giá trị kinh doanh, hãy tạo 1 landing page hoặc bài viết riêng cho '{$gsc_query}' rồi đặt Internal Link từ trang '{$primary_kw}' trỏ sang (không nhồi '{$gsc_query}' vào Title/H1 trang này).";
				}
				if ( $word_count < 600 ) {
					$det_actions[] = "Nội dung trang hiện có {$word_count} từ — tiếp tục mở rộng chiều sâu xoay quanh chủ đề chính '{$primary_kw}' đạt >= 800–1,200 từ.";
				}
			} else {
				$det_diagnosis = 'Từ khóa mục tiêu đang có dấu hiệu trùng lặp / cạnh tranh nội bộ (Keyword Cannibalization) với trang khác trên website.';
				$det_actions[] = "Xác định 1 URL trụ cột duy nhất cho '{$primary_kw}'; các trang phụ đặt Internal Link anchor chính xác trỏ về URL trụ cột.";
				$det_actions[] = 'Nếu trang hiện tại không phải trang đích chính, điều chỉnh lại Title/H1 theo góc độ hẹp hơn hoặc gộp bài + Redirect 301.';
			}
		} else {
			$content_gaps = array();
			if ( ! $kw_in_title && '' !== $primary_kw ) {
				$content_gaps[] = 'Focus Keyword chưa có trong SEO Title';
				$det_actions[]  = "SEO Title hiện tại (\"{$title}\", {$title_len} ký tự) chưa chứa '{$primary_kw}' — đưa '{$primary_kw}' vào nửa đầu SEO Title tự nhiên (50–60 ký tự).";
			}
			if ( ! $kw_in_h1 && '' !== $primary_kw ) {
				$h1_cur         = ! empty( $h1_list[0] ) ? $h1_list[0] : 'Trống';
				$content_gaps[] = 'Focus Keyword chưa có trong H1';
				$det_actions[]  = "Thẻ H1 hiện tại (\"{$h1_cur}\") chưa chứa '{$primary_kw}' — cập nhật H1 chứa tự nhiên '{$primary_kw}'.";
			}
			if ( $word_count < 600 ) {
				$content_gaps[] = "nội dung còn ngắn ({$word_count} từ)";
				$det_actions[]  = 'Mở rộng nội dung chuyên sâu theo các query liên quan từ GSC (bảng giá, lịch trình, lưu ý thực tế) đạt >= 800–1,200 từ.';
			}
			if ( $missing_faq ) {
				$content_gaps[] = 'thiếu FAQ/FAQPage Schema';
				$det_actions[]  = 'Bổ sung mục FAQ (3–5 câu hỏi thực tế) + FAQPage Schema JSON-LD cuối bài.';
			}
			if ( ! empty( $internal_links ) ) {
				$det_actions[] = 'Đặt Internal Link từ 3–5 bài viết liên quan bên dưới trỏ về trang này với anchor text đa dạng.';
			}
			$det_diagnosis = ! empty( $content_gaps )
				? "Trang ('{$primary_kw}') cần củng cố tín hiệu On-page & chiều sâu nội dung: " . implode( ', ', $content_gaps ) . '.'
				: "Cấu trúc từ khóa cơ bản cho '{$primary_kw}' đã ổn; tập trung bổ sung chiều sâu nội dung theo các query ngữ nghĩa và Internal Link từ các bài vệ tinh.";
		}

		// Generate ready-to-paste FAQPage JSON-LD snippet when FAQ Schema is missing on CRO/CTR/Content tasks.
		if ( ! $has_faq_schema && in_array( $issue_type, array( 'cro', 'ctr', 'content' ), true ) ) {
			$faq_qs = array();
			foreach ( array_merge( $h3_list, $h2_list ) as $hd ) {
				$hd_trim = trim( $hd );
				if ( false === strpos( $hd_trim, '?' ) || mb_strlen( $hd_trim ) < 15 ) {
					continue;
				}
				if ( preg_match( '/^(?:what are you looking for|ready to|need help|have questions)\??$/i', $hd_trim ) ) {
					continue;
				}
				if ( count( $faq_qs ) < 4 ) {
					$faq_qs[] = $hd_trim;
				}
			}
			if ( empty( $faq_qs ) ) {
				$topic_lbl = '' !== $primary_kw ? $primary_kw : ( '' !== $title ? $title : 'this tour' );
				$faq_qs    = array(
					"How much does {$topic_lbl} cost and what is included?",
					"How can I book {$topic_lbl} and what is the cancellation policy?",
					"What is the best time and pickup arrangement for {$topic_lbl}?",
				);
			}
			$faq_entities = array();
			foreach ( $faq_qs as $fq ) {
				$faq_entities[] = array(
					'@type'          => 'Question',
					'name'           => $fq,
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => 'Cập nhật câu trả lời ngắn gọn, rõ ràng (1–3 câu) khớp với nội dung hiển thị trên trang.',
					),
				);
			}
			$faq_json_obj = array(
				'@context'   => 'https://schema.org',
				'@type'      => 'FAQPage',
				'mainEntity' => $faq_entities,
			);
			$faq_snippet  = "<script type=\"application/ld+json\">\n" . wp_json_encode( $faq_json_obj, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) . "\n</script>";
		}

		$deterministic_plan = array(
			'diagnosis'          => $det_diagnosis,
			'actions'            => $det_actions,
			'cta_html_snippet'   => $cta_snippet,
			'faq_schema_snippet' => $faq_snippet,
		);

		// Gemini AI: Heading H2/H3 improvements + copy-ready in-depth SEO section.
		$ai_data    = null;
		$gemini_key = trim( (string) get_option( 'swa_gemini_api_key', '' ) );
		if ( '' !== $gemini_key ) {
			$sem_list  = array_map( static fn( $q ) => $q['query'], array_slice( $top_queries, 0, 6 ) );
			$body_only = class_exists( 'SWA_Sync' ) ? SWA_Sync::extract_body_without_chrome( $html ) : (string) $clean_html;
			$body_txt  = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $body_only ) ) );
			$excerpt   = mb_substr( '' !== $body_txt ? $body_txt : $plain_text, 0, 2600 );

			$hero_ctas_str   = ! empty( $hero_snapshot['above_fold_ctas'] ) ? implode( ' | ', $hero_snapshot['above_fold_ctas'] ) : 'None detected';
			$hero_prices_str = ! empty( $hero_snapshot['price_snippets'] ) ? implode( ' | ', $hero_snapshot['price_snippets'] ) : 'None detected';
			$hero_trust_str  = ! empty( $hero_snapshot['trust_snippets'] ) ? implode( ' | ', $hero_snapshot['trust_snippets'] ) : 'None detected';
			$hero_text_str   = ! empty( $hero_snapshot['above_fold_text'] ) ? $hero_snapshot['above_fold_text'] : 'N/A';

			$task_ctx_block = '';
			if ( '' !== trim( $task_title ) || '' !== trim( $task_cause ) ) {
				$task_ctx_block = "ACTIVE ISSUE TASK CONTEXT (CRITICAL - TAILOR ALL SUGGESTIONS TO THIS ROOT CAUSE):\n"
					. '- Issue Title: ' . ( '' !== trim( $task_title ) ? $task_title : 'N/A' ) . "\n"
					. '- Issue Root Cause / Diagnosis: ' . ( '' !== trim( $task_cause ) ? $task_cause : 'N/A' ) . "\n\n";
			}

			$prompt = "You are a Senior On-page, Technical & SXO/CRO SEO Strategist.\n"
				. "TASK: Analyze the target URL and provide concrete, root-cause-aligned recommendations.\n"
				. $task_ctx_block
				. "STRICT ALIGNMENT & LIVE-TRUTH GROUNDING RULES:\n"
				. "- LIVE PAGE TRUTH OVERRIDES STALE TASK CONTEXT: Always verify against `CRO/SXO Signals` and `HERO & ABOVE-THE-FOLD SNAPSHOT` below before diagnosing. NEVER claim an element is missing or tell the user to add an element that is ALREADY PRESENT in the Live Scan!\n"
				. "- Specifically: if `has_above_fold_cta=true` or `Above-the-fold CTAs` already lists a CTA (e.g., 'Book This Tour'), NEVER recommend adding a Book Now CTA to the hero. If `has_pricing_info=true` or `Pricing in Hero` already shows a price (e.g., 'From $54'), NEVER recommend adding that price to the hero. If `has_trust_signals=true` or `Trust/Review in Hero` already shows ratings/reviews, NEVER claim reviews are missing.\n"
				. "- If the issue is CRO / 0-conversion AND the Hero ALREADY has CTA + price + reviews (`has_above_fold_cta=true`, `has_pricing_info=true`), explicitly acknowledge what is already present in the Hero and diagnose the ACTUAL remaining conversion blockers from the live scan (e.g., `has_whatsapp_or_chat=false`, anchor CTA `#form-booking-tour` jumping far down instead of an inline/sticky booking widget, `has_commercial_schema=false`, missing free-cancellation/refund guarantee badge, mobile fold cutoff, or form friction/tracking).\n"
				. "- Every recommendation MUST directly address the Active Issue Task Context & Root Cause above (if provided), corrected by the Live Scan truth. Do NOT force generic 'Push Top 10' heading/section rewrites if the root cause is CTR/Title-Meta, Technical (404/noindex/canonical), CRO/0-conversion, or Keyword Mapping mismatch.\n"
				. "- If the issue is CTR / Title / Meta, focus `tailored_actions` on rewriting SEO Title (50-60 chars) & Meta Description (120-155 chars) and leave `deep_section_html` empty.\n"
				. "- If Keyword Mapping is MISALIGNED (`{$gsc_query}` != WP-Admin Focus Keyword `{$primary_kw}`), NEVER suggest putting `{$gsc_query}` into SEO Title or H1! Keep Title/H1 focused on `{$primary_kw}`, leave `heading_diagnosis`, `heading_replacements`, `insert_location`, `deep_section_title`, and `deep_section_html` EMPTY (`\"\"` / `[]`), and explain how to route/link `{$gsc_query}` to the proper page (or create a dedicated landing page).\n"
				. "- If the issue is Content / Page 2 / Traffic Drop / Missing Section, provide concrete `heading_replacements` and `deep_section_html`.\n"
				. "- COPY-READY DELIVERABLES: When current SEO Title, Meta Description, or H1 needs improvement for the official Focus Keyword `{$primary_kw}` (or for CTR), output ready-to-paste `proposed_title` (50-60 chars, Focus Keyword in first half), `proposed_meta` (120-155 chars, Focus Keyword exact phrase), and `proposed_h1` in the SAME language as the webpage; leave them as empty strings if already well-optimized.\n"
				. "LANGUAGE RULES:\n"
				. "- Write `issue_focus_diagnosis`, `tailored_actions`, `heading_diagnosis`, `insert_location`, `heading_replacements[].action`, `heading_replacements[].reason`, `cro_tips`, and `internal_link_tips` in VIETNAMESE.\n"
				. "- Write `proposed_title`, `proposed_meta`, `proposed_h1`, `heading_replacements[].new_heading`, `deep_section_title`, and `deep_section_html` in the SAME language as the webpage content.\n"
				. "- ANTI-AI RULES (WP:AISIGNS): In `deep_section_html`, `proposed_title`, `proposed_meta`, and headings, write naturally like a human editor; FORBID inflated symbolism (`testament`, `pivotal`, `rich cultural heritage`), AI buzzwords (`delve`, `intricate`, `tapestry`, `foster`, `vibrant`, `bustling`, `nestled`), trailing `-ing` tack-ons (`...thereby highlighting...`), negative parallelisms (`It's not just X; it's Y`), mechanical Rule-of-Three triplets, and `—`/`–`.\n"
				. "Target URL: {$url}\n"
				. "WP-Admin Official Focus Keyword: " . ( '' !== $wp_focus_kw ? $wp_focus_kw : "Not set (fallback: {$primary_kw})" ) . "\n"
				. "GSC Query Under Review: {$gsc_query}\n"
				. "Keyword Mapping Status: " . ( $is_kw_mismatch ? "MISALIGNED ({$keyword_mapping['reason']}; Recommended target URL: " . ( $keyword_mapping['recommended_url'] ?: 'dedicated page' ) . ')' : 'ALIGNED' ) . "\n"
				. "Current Title ({$title_len} chars): {$title}\n"
				. "Current Meta ({$meta_len} chars): {$meta_desc}\n"
				. 'Current H1: ' . ( ! empty( $h1_list ) ? implode( ' | ', $h1_list ) : 'None' ) . "\n"
				. 'Current H2: ' . ( ! empty( $h2_list ) ? implode( ' | ', array_slice( $h2_list, 0, 12 ) ) : 'None' ) . "\n"
				. 'Current H3: ' . ( ! empty( $h3_list ) ? implode( ' | ', array_slice( $h3_list, 0, 12 ) ) : 'None' ) . "\n"
				. 'Related GSC Semantic Queries: ' . ( ! empty( $sem_list ) ? implode( ', ', $sem_list ) : 'N/A' ) . "\n"
				. 'CRO/SXO Signals: ' . wp_json_encode( $cro_audit ) . "\n"
				. "HERO & ABOVE-THE-FOLD SNAPSHOT (VERIFIED LIVE HTML):\n"
				. "- Above-the-fold CTAs found: {$hero_ctas_str}\n"
				. "- Pricing in Hero: {$hero_prices_str}\n"
				. "- Trust/Review in Hero: {$hero_trust_str}\n"
				. "- Above-the-fold Hero Text: {$hero_text_str}\n"
				. "Main Page Excerpt:\n{$excerpt}\n\n"
				. "Return ONLY valid JSON with these exact keys:\n"
				. "{\n"
				. "  \"issue_focus_diagnosis\": \"2 sentences in Vietnamese directly linking the page scan findings to the Issue Root Cause\",\n"
				. "  \"tailored_actions\": [\"Concrete step 1 fixing the root cause...\", \"Concrete step 2...\"],\n"
				. "  \"proposed_title\": \"Copy-ready SEO Title 50-60 chars using official Focus Keyword (or empty string if current Title is already good)\",\n"
				. "  \"proposed_meta\": \"Copy-ready Meta Description 120-155 chars using official Focus Keyword (or empty string if current Meta is already good)\",\n"
				. "  \"proposed_h1\": \"Copy-ready H1 using official Focus Keyword (or empty string if current H1 is already good)\",\n"
				. "  \"heading_diagnosis\": \"2 sentences in Vietnamese explaining the heading issue (or empty string if headings are already fine for this issue)\",\n"
				. "  \"heading_replacements\": [\n"
				. "    {\"action\": \"Sửa / Nâng cấp\", \"current_heading\": \"Exact existing H2/H3 from Current H2/H3 above\", \"new_heading\": \"H2: ...\", \"reason\": \"Lý do ngắn gọn\"}\n"
				. "  ],\n"
				. "  \"insert_location\": \"Exact instruction in Vietnamese telling which existing H2/H3 to paste the new section right after (or empty string if not needed)\",\n"
				. "  \"deep_section_title\": \"Compelling H2 title containing target keyword naturally (or empty string if not needed)\",\n"
				. "  \"deep_section_html\": \"Complete ready-to-paste HTML section (<h2>, <p>, <h3>, <ul><li>) ~200 words ONLY when content/heading expansion is needed for the root cause, else empty string\",\n"
				. "  \"internal_link_tips\": [\"Tip 1 in Vietnamese\", \"Tip 2 in Vietnamese\"],\n"
				. "  \"cro_tips\": [\"1-2 concrete conversion/SXO fixes in Vietnamese when relevant to the root cause or false CRO signals\"]\n"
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
				$raw_txt = trim( (string) ( $body['candidates'][0]['content']['parts'][0]['text'] ?? '' ) );
				$raw_txt = (string) preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $raw_txt );
				$parsed  = json_decode( $raw_txt, true );
				if ( is_array( $parsed ) && ( ! empty( $parsed['issue_focus_diagnosis'] ) || ! empty( $parsed['tailored_actions'] ) || ! empty( $parsed['deep_section_html'] ) ) ) {
					$ai_data = $parsed;
				}
			}
		}

		$result = array(
			'url'                   => $url,
			'path'                  => $norm_path,
			'query'                 => $gsc_query,
			'gsc_query'             => $gsc_query,
			'focus_keyword'         => $wp_focus_kw,
			'primary_keyword'       => $primary_kw,
			'keyword_mapping'       => $keyword_mapping,
			'task_title'            => $task_title,
			'task_cause'            => $task_cause,
			'issue_type'            => $issue_type,
			'show_internal_links'   => $show_internal_links,
			'scanned_at'            => current_time( 'mysql' ),
			'title'                 => $title,
			'title_len'             => $title_len,
			'meta_desc'             => $meta_desc,
			'meta_len'              => $meta_len,
			'meta_echoes_title'     => $meta_echoes_title,
			'has_faq_schema'        => $has_faq_schema,
			'has_faq_section'       => $has_faq_section,
			'has_commercial_schema' => ! empty( $cro_audit['has_commercial_schema'] ),
			'h1'                    => $h1_list,
			'h2'                    => $h2_list,
			'h3'                    => $h3_list,
			'word_count'            => $word_count,
			'kw_in_title'           => $kw_in_title,
			'kw_in_h1'              => $kw_in_h1,
			'kw_in_h2'              => $kw_in_h2,
			'kw_count'              => $kw_count,
			'top_queries'           => $top_queries,
			'internal_links'        => $internal_links,
			'cro_audit'             => $cro_audit,
			'hero_snapshot'         => $hero_snapshot,
			'deterministic_plan'    => $deterministic_plan,
			'ai'                    => $ai_data,
		);

		update_post_meta( $site_id, $cache_key, wp_slash( wp_json_encode( $result, JSON_UNESCAPED_UNICODE ) ) );

		return $result;
	}

	/**
	 * Find 3-5 genuinely relevant pages on the same domain and check if they already link to target_url.
	 * Uses corpus DF dampening, hub-and-spoke role fit, and strict semantic relevance (no automatic Homepage bias).
	 */
	private static function find_internal_link_candidates( int $site_id, string $target_url, string $target_path, string $query ): array {
		$links = SWA_DB::get_site_links( $site_id );
		if ( empty( $links ) ) {
			return array();
		}

		$raw_graph   = get_post_meta( $site_id, '_swa_internal_link_graph', true );
		$graph       = is_string( $raw_graph ) ? json_decode( $raw_graph, true ) : array();
		$graph_pages = is_array( $graph['pages'] ?? null ) ? $graph['pages'] : array();

		$corpus_pages = array();
		$target_title = '';
		$target_h2    = array();
		$target_intent = '';

		foreach ( $links as $lk ) {
			$lk_path = SWA_Sync::normalize_path( (string) $lk->url );
			$g_page  = $graph_pages[ $lk_path ] ?? array();
			$p_title = (string) ( $g_page['title'] ?? $lk->label ?? '' );
			$p_h2    = is_array( $g_page['h2'] ?? null ) ? $g_page['h2'] : array();

			$corpus_pages[ $lk_path ] = array(
				'url'            => (string) $lk->url,
				'path'           => $lk_path,
				'title'          => $p_title,
				'h2'             => $p_h2,
				'paragraphs'     => is_array( $g_page['paragraphs'] ?? null ) ? $g_page['paragraphs'] : array(),
				'outbound_paths' => is_array( $g_page['outbound_paths'] ?? null ) ? $g_page['outbound_paths'] : array(),
				'target_intent'  => (string) ( $lk->target_intent ?? '' ),
			);

			if ( $lk_path === $target_path ) {
				$target_title  = $p_title;
				$target_h2     = $p_h2;
				$target_intent = (string) ( $lk->target_intent ?? '' );
			}
		}

		$corpus_df  = self::compute_corpus_token_df( $corpus_pages );
		$target_obj = array(
			'url'           => $target_url,
			'path'          => $target_path,
			'title'         => $target_title,
			'h2'            => $target_h2,
			'focus_kw'      => $query,
			'target_intent' => $target_intent,
			'role'          => self::classify_link_page_role( $target_path, $target_title, $target_h2, $target_intent ),
		);

		$scored = array();
		foreach ( $corpus_pages as $lk_path => $src_obj ) {
			if ( $lk_path === $target_path ) {
				continue;
			}
			$src_obj['role'] = self::classify_link_page_role(
				$lk_path,
				(string) ( $src_obj['title'] ?? '' ),
				$src_obj['h2'] ?? array(),
				(string) ( $src_obj['target_intent'] ?? '' )
			);
			$eval = self::score_internal_link_candidate( $src_obj, $target_obj, $corpus_df, array(), true );
			if ( ! $eval['eligible'] ) {
				continue;
			}
			$scored[] = array(
				'url'   => $src_obj['url'],
				'path'  => $lk_path,
				'score' => $eval['score'],
			);
		}

		if ( empty( $scored ) ) {
			return array();
		}

		usort( $scored, static fn( $a, $b ) => $b['score'] <=> $a['score'] );
		$candidates = array_slice( $scored, 0, 8 );

		$clean_target = untrailingslashit( strtok( $target_url, '?' ) );
		$kw_parts     = array_values( array_filter( array_map( 'trim', explode( ',', $query ) ) ) );
		$anchor_main  = ! empty( $kw_parts ) ? $kw_parts[0] : trim( str_replace( array( '-', '/' ), ' ', $target_path ) );
		$anchors      = self::build_anchor_variants( $query, $target_path, $target_title, $target_obj['role'] );

		$not_linked = array();
		$already    = array();
		foreach ( $candidates as $idx => $cand ) {
			$resp       = wp_remote_get( $cand['url'], array( 'timeout' => 5, 'sslverify' => false ) );
			$linked     = false;
			$cand_title = '';
			$placement  = 'Chèn vào phần Nội dung chính (Content Section) hoặc mục Related Destinations / Recommended Posts — không đặt ở Header/Menu/Footer.';
			if ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
				$c_html = (string) wp_remote_retrieve_body( $resp );
				if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $c_html, $tm ) ) {
					$cand_title = trim( html_entity_decode( wp_strip_all_tags( $tm[1] ), ENT_QUOTES, 'UTF-8' ) );
				}
				if ( preg_match_all( '/<a[^>]+href=["\']([^"\']+)["\']/is', $c_html, $am ) ) {
					foreach ( $am[1] as $href ) {
						$h_norm = untrailingslashit( strtok( (string) $href, '?#' ) );
						if ( 0 === strcasecmp( $h_norm, $clean_target ) || ( '/' !== $target_path && untrailingslashit( $target_path ) === untrailingslashit( (string) wp_parse_url( $h_norm, PHP_URL_PATH ) ) ) ) {
							$linked = true;
							break;
						}
					}
				}
				if ( ! $linked ) {
					$parsed_struct = self::extract_content_structure_for_linking( $c_html );
					$placement     = self::pick_best_internal_link_placement(
						$parsed_struct['paragraphs'],
						$parsed_struct['h2'],
						$anchor_main,
						$target_path
					);
				}
			}

			$row = array(
				'source_url'     => $cand['url'],
				'source_path'    => $cand['path'],
				'source_title'   => $cand_title ?: $cand['path'],
				'already_linked' => $linked,
				'placement'      => $linked ? 'Đã có link sẵn trên trang' : $placement,
				'anchor_suggest' => $anchors[ $idx % count( $anchors ) ] ?? $anchor_main,
			);
			if ( $linked ) {
				$already[] = $row;
			} else {
				$not_linked[] = $row;
			}
		}

		return array_slice( array_merge( $not_linked, $already ), 0, 5 );
	}

	/**
	 * Batch-scan all tracked URLs of a site to build a real Internal Link Graph
	 * (outbound links, incoming link counts, H2 headings, and content paragraphs).
	 */
	public static function scan_internal_link_graph_batch( int $site_id, int $offset = 0, int $batch_size = 3 ): array {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 60 );
		}
		$links = SWA_DB::get_site_links( $site_id );
		$total = count( $links );

		if ( 0 === $offset ) {
			$graph = array(
				'scanned_at' => current_time( 'mysql' ),
				'pages'      => array(),
			);
		} else {
			$raw   = get_post_meta( $site_id, '_swa_internal_link_graph', true );
			$graph = is_string( $raw ) ? json_decode( $raw, true ) : array();
			if ( ! is_array( $graph ) || ! isset( $graph['pages'] ) ) {
				$graph = array(
					'scanned_at' => current_time( 'mysql' ),
					'pages'      => array(),
				);
			}
		}

		$slice = array_slice( $links, $offset, $batch_size );
		foreach ( $slice as $lk ) {
			$url  = (string) $lk->url;
			$path = SWA_Sync::normalize_path( $url );
			$host = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( $url, PHP_URL_HOST ) ) );

			$resp = wp_remote_get(
				$url,
				array(
					'timeout'     => 5,
					'redirection' => 2,
					'sslverify'   => false,
					'headers'     => array( 'User-Agent' => 'Mozilla/5.0 (compatible; SWA-LinkGraph/1.0)' ),
				)
			);

			$title      = '';
			$h2_list    = array();
			$paragraphs = array();
			$outbound   = array();

			if ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
				$html = (string) wp_remote_retrieve_body( $resp );
				if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $tm ) ) {
					$title = trim( html_entity_decode( wp_strip_all_tags( $tm[1] ), ENT_QUOTES, 'UTF-8' ) );
				}
				$parsed_struct = self::extract_content_structure_for_linking( $html );
				$h2_list       = $parsed_struct['h2'];
				$paragraphs    = $parsed_struct['paragraphs'];
				if ( preg_match_all( '/<a[^>]+href=["\']([^"\']+)["\']/is', $html, $am ) ) {
					foreach ( $am[1] as $href ) {
						$href = trim( (string) $href );
						if ( '' === $href || 0 === strpos( $href, '#' ) || 0 === strpos( $href, 'mailto:' ) || 0 === strpos( $href, 'tel:' ) || 0 === strpos( $href, 'javascript:' ) ) {
							continue;
						}
						if ( preg_match( '#^https?://#i', $href ) ) {
							$h_host = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( $href, PHP_URL_HOST ) ) );
							if ( $h_host !== $host ) {
								continue;
							}
						}
						$out_p              = SWA_Sync::normalize_path( $href );
						$outbound[ $out_p ] = true;
					}
				}
			}

			unset( $outbound[ $path ] );
			$graph['pages'][ $path ] = array(
				'url'            => $url,
				'path'           => $path,
				'title'          => $title ?: $path,
				'h2'             => $h2_list,
				'paragraphs'     => $paragraphs,
				'outbound_paths' => array_keys( $outbound ),
				'incoming_count' => 0,
			);
		}

		$done = ( $offset + count( $slice ) ) >= $total;
		if ( $done ) {
			// Compute incoming link counts across the full graph.
			foreach ( $graph['pages'] as $p_key => $p_val ) {
				$graph['pages'][ $p_key ]['incoming_count'] = 0;
			}
			foreach ( $graph['pages'] as $src_path => $p_val ) {
				foreach ( $p_val['outbound_paths'] ?? array() as $dst_path ) {
					if ( isset( $graph['pages'][ $dst_path ] ) ) {
						++$graph['pages'][ $dst_path ]['incoming_count'];
					}
				}
			}
			$graph['scanned_at'] = current_time( 'mysql' );
		}

		update_post_meta( $site_id, '_swa_internal_link_graph', wp_slash( wp_json_encode( $graph, JSON_UNESCAPED_UNICODE ) ) );

		$plan = array();
		if ( $done ) {
			$plan = self::build_internal_link_plan( $site_id, true );
		}

		return array(
			'processed' => min( $total, $offset + count( $slice ) ),
			'total'     => $total,
			'done'      => $done,
			'plan'      => $plan,
		);
	}

	/**
	 * Build concrete Internal Linking Action Plan tasks from the cached site link graph + Focus Keywords.
	 */
	public static function build_internal_link_plan( int $site_id, bool $sync_actions = true ): array {
		$raw_graph = get_post_meta( $site_id, '_swa_internal_link_graph', true );
		$graph     = is_string( $raw_graph ) ? json_decode( $raw_graph, true ) : array();
		$pages     = is_array( $graph['pages'] ?? null ) ? $graph['pages'] : array();
		if ( empty( $pages ) ) {
			return array( 'tasks' => array(), 'created' => 0 );
		}

		// Pull performance & WP-Admin Focus Keywords for all tracked links.
		$end_date   = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
		$start_date = gmdate( 'Y-m-d', strtotime( '-28 days' ) );
		$prev_end   = gmdate( 'Y-m-d', strtotime( $start_date . ' -1 day' ) );
		$prev_start = gmdate( 'Y-m-d', strtotime( $prev_end . ' -27 days' ) );
		$perf_rows  = SWA_DB::get_links_performance( $site_id, $start_date, $end_date, $prev_start, $prev_end );

		$perf_by_path = array();
		foreach ( $perf_rows as $pr ) {
			$pp                  = SWA_Sync::normalize_path( (string) ( $pr['url'] ?? $pr['path'] ?? '/' ) );
			$perf_by_path[ $pp ] = $pr;
		}

		$pairs = self::plan_internal_link_pairs( $pages, $perf_by_path );
		$tasks = array();

		foreach ( $pairs as $pair ) {
			$tgt = $pair['target'];
			$src = $pair['source'];

			$placement = self::pick_best_internal_link_placement(
				$src['paragraphs'] ?? array(),
				$src['h2'] ?? array(),
				$tgt['focus_kw'],
				$tgt['path']
			);

			$prio    = ( 0 === $tgt['incoming'] && $tgt['impr'] >= 100 ) ? 'P1' : 'P2';
			$kw_note = $tgt['kw_real'] ? "Focus KW (WP-Admin): '{$tgt['focus_kw']}'" : "Chủ đề URL: '{$tgt['focus_kw']}'";
			$fit_lbl = $pair['fit_label'] ?? 'Liên quan ngữ nghĩa & Topic Cluster';

			$tasks[] = array(
				'site_id'            => $site_id,
				'priority'           => $prio,
				'title'              => "[Internal Link] Trỏ từ {$src['path']} → {$tgt['path']}",
				'evidence'           => "Trang đích {$tgt['path']} ({$tgt['role']}) mới có {$tgt['incoming']} internal link trỏ về ({$tgt['impr']} impr, Pos {$tgt['pos']}, {$kw_note}). Trang nguồn {$src['path']} ({$src['role']}, {$src['impr']} impr) đạt {$fit_lbl} và chưa trỏ về trang đích.",
				'target_url'         => $tgt['url'],
				'target_query'       => $tgt['focus_kw'],
				'cause'              => "Trang nguồn {$src['path']} cùng cụm chủ đề ({$fit_lbl}) nhưng chưa truyền ngữ cảnh và sức mạnh liên kết sang {$tgt['path']}.",
				'solution'           => "1. Mở trang nguồn để sửa: {$src['url']}\n2. Vị trí chèn: {$placement}\n3. Gắn Anchor Text: '{$pair['anchor']}' → trỏ về {$tgt['url']}",
				'expected_kpi'       => "Tăng Internal Link trỏ về {$tgt['path']} (từ {$tgt['incoming']} lên >= " . ( $tgt['incoming'] + 2 ) . ") và cải thiện thứ hạng '{$tgt['focus_kw']}'.",
				'measurement_method' => 'Quét lại Internal Link toàn Site để xác nhận link đã được gắn & theo dõi thứ hạng sau 14–28 ngày.',
			);
		}

		$created = 0;
		if ( $sync_actions ) {
			$existing = SWA_DB::get_actions( $site_id );
			$seen     = array();
			foreach ( $existing as $ex ) {
				$seen[ md5( strtolower( $ex['priority'] . '|' . $ex['title'] ) ) ] = $ex;
			}
			$new_keys = array();
			foreach ( $tasks as $tk ) {
				$k              = md5( strtolower( $tk['priority'] . '|' . $tk['title'] ) );
				$new_keys[ $k ] = true;
				if ( isset( $seen[ $k ] ) ) {
					$ex_row = $seen[ $k ];
					if ( 'todo' === ( $ex_row['status'] ?? '' ) ) {
						$tk['id']     = (int) $ex_row['id'];
						$tk['status'] = 'todo';
						SWA_DB::save_action( $tk );
					}
					continue;
				}
				$seen[ $k ]   = $tk;
				$tk['status'] = 'todo';
				SWA_DB::save_action( $tk );
				++$created;
			}

			// Remove stale 'todo' [Internal Link] tasks that no longer pass semantic/cluster/link-budget rules.
			foreach ( $existing as $ex ) {
				$ex_title = (string) ( $ex['title'] ?? '' );
				$ex_key   = md5( strtolower( ( $ex['priority'] ?? '' ) . '|' . $ex_title ) );
				if ( 'todo' === ( $ex['status'] ?? '' ) && 0 === strpos( $ex_title, '[Internal Link]' ) && ! isset( $new_keys[ $ex_key ] ) ) {
					SWA_DB::delete_action( (int) $ex['id'] );
				}
			}
		}

		return array(
			'tasks'   => $tasks,
			'created' => $created,
		);
	}

	/**
	 * Plan balanced, semantically relevant, hub-and-spoke internal link pairs across a site graph.
	 *
	 * @param array $pages        Map of path => page graph data.
	 * @param array $perf_by_path Map of path => performance/keyword row.
	 * @return array List of planned pairs: ['target' => ..., 'source' => ..., 'anchor' => ..., 'eval' => ..., 'fit_label' => ...].
	 */
	public static function plan_internal_link_pairs( array $pages, array $perf_by_path = array() ): array {
		if ( empty( $pages ) ) {
			return array();
		}

		$enriched  = array();
		$normalize = static function ( string $url_or_path ): string {
			if ( class_exists( 'SWA_Sync' ) ) {
				return SWA_Sync::normalize_path( $url_or_path );
			}
			$p = (string) wp_parse_url( $url_or_path, PHP_URL_PATH );
			$p = '/' . ltrim( $p, '/' );
			return '/' === $p ? '/' : untrailingslashit( $p ) . '/';
		};

		foreach ( $pages as $raw_path => $page ) {
			$path   = $normalize( (string) ( $page['path'] ?? $raw_path ) );
			$url    = (string) ( $page['url'] ?? $path );
			if ( class_exists( 'SWA_Sync' ) && SWA_Sync::is_non_seo_or_noindex_path( $path, $url ) ) {
				continue;
			}
			$pr     = $perf_by_path[ $path ] ?? array();
			$title  = (string) ( $page['title'] ?? $pr['label'] ?? $path );
			$h2     = is_array( $page['h2'] ?? null ) ? $page['h2'] : array();
			$intent = (string) ( $pr['target_intent'] ?? $page['target_intent'] ?? '' );

			$enriched[ $path ] = array(
				'path'           => $path,
				'url'            => (string) ( $page['url'] ?? $path ),
				'title'          => $title,
				'h2'             => $h2,
				'paragraphs'     => is_array( $page['paragraphs'] ?? null ) ? $page['paragraphs'] : array(),
				'outbound_paths' => is_array( $page['outbound_paths'] ?? null ) ? $page['outbound_paths'] : array(),
				'incoming_count' => (int) ( $page['incoming_count'] ?? 0 ),
				'impr'           => (int) ( $pr['curr_impressions'] ?? $page['impr'] ?? 0 ),
				'clicks'         => (int) ( $pr['curr_clicks'] ?? $page['clicks'] ?? 0 ),
				'pos'            => round( (float) ( $pr['curr_position'] ?? $page['pos'] ?? 0 ), 1 ),
				'primary_kw_raw' => (string) ( $pr['primary_keyword'] ?? $page['primary_keyword'] ?? '' ),
				'target_intent'  => $intent,
				'role'           => self::classify_link_page_role( $path, $title, $h2, $intent ),
			);
		}

		$corpus_df = self::compute_corpus_token_df( $enriched );

		// 1. Identify Target URLs that genuinely need internal links.
		$targets = array();
		foreach ( $enriched as $t_path => $t_page ) {
			if ( '/' === $t_path ) {
				continue;
			}
			$focus_kw = trim( explode( ',', $t_page['primary_kw_raw'] )[0] ?? '' );
			if ( $t_page['incoming_count'] < 3 && ( $t_page['impr'] >= 30 || '' !== $focus_kw ) ) {
				$role_boost = in_array( $t_page['role'], array( 'money', 'pillar' ), true ) ? 20 : 0;
				$need_score = ( 0 === $t_page['incoming_count'] ? 100 : ( 3 - $t_page['incoming_count'] ) * 25 )
					+ min( 80, (int) round( $t_page['impr'] / 20 ) )
					+ ( ( $t_page['pos'] >= 5 && $t_page['pos'] <= 25 ) ? 30 : 0 )
					+ $role_boost;

				$t_page['focus_kw']   = '' !== $focus_kw ? $focus_kw : trim( str_replace( array( '/', '-', '_' ), ' ', $t_path ) );
				$t_page['kw_real']    = '' !== $focus_kw;
				$t_page['incoming']   = $t_page['incoming_count'];
				$t_page['need_score'] = $need_score;
				$targets[]            = $t_page;
			}
		}

		usort( $targets, static fn( $a, $b ) => $b['need_score'] <=> $a['need_score'] );
		$targets = array_slice( $targets, 0, 5 );

		$pairs        = array();
		$source_usage = array();

		foreach ( $targets as $tgt ) {
			$candidates = array();
			foreach ( $enriched as $s_path => $src ) {
				$eval = self::score_internal_link_candidate( $src, $tgt, $corpus_df, $source_usage, false );
				if ( ! $eval['eligible'] ) {
					continue;
				}
				$candidates[] = array(
					'source' => $src,
					'eval'   => $eval,
				);
			}

			usort(
				$candidates,
				static function ( $a, $b ) {
					$cmp = $b['eval']['score'] <=> $a['eval']['score'];
					if ( 0 !== $cmp ) {
						return $cmp;
					}
					return $b['eval']['semantic_score'] <=> $a['eval']['semantic_score'];
				}
			);

			$picked  = array_slice( $candidates, 0, 2 );
			$anchors = self::build_anchor_variants(
				$tgt['primary_kw_raw'] ?: $tgt['focus_kw'],
				$tgt['path'],
				$tgt['title'],
				$tgt['role']
			);

			foreach ( $picked as $idx => $item ) {
				$src_path                  = $item['source']['path'];
				$source_usage[ $src_path ] = ( $source_usage[ $src_path ] ?? 0 ) + 1;

				$fit_label = sprintf(
					'%s → %s (semantic %d, %d từ khóa chung)',
					$item['source']['role'],
					$tgt['role'],
					$item['eval']['semantic_score'],
					$item['eval']['specific_hits']
				);

				$pairs[] = array(
					'target'    => $tgt,
					'source'    => $item['source'],
					'anchor'    => $anchors[ $idx % count( $anchors ) ] ?? $tgt['focus_kw'],
					'eval'      => $item['eval'],
					'fit_label' => $fit_label,
				);
			}
		}

		return $pairs;
	}

	/**
	 * Classify a page's architectural role for hub-and-spoke internal linking:
	 * 'home', 'money', 'pillar', or 'spoke'.
	 */
	public static function classify_link_page_role( string $path, string $title = '', array $h2_list = array(), string $target_intent = '' ): string {
		$norm = '/' === $path || '' === $path ? '/' : '/' . trim( $path, '/' ) . '/';
		if ( '/' === $norm ) {
			return 'home';
		}

		$hay_path  = mb_strtolower( $norm );
		$hay_full  = mb_strtolower( $norm . ' ' . $title );
		$intent    = mb_strtolower( trim( $target_intent ) );

		// Explicit informational / blog / listicle patterns are always 'spoke' unless explicitly transactional.
		$is_blog_pattern = (bool) preg_match(
			'#(^/(blog|news|tin-tuc|cam-nang|guides?|articles?|posts?)/|(?:^|[-_/])(top-\d+|things-to-|things-know|what-to-|how-to-|when-to-|why-|best-time|weather|tips|itinerary)(?:$|[-_/]))#i',
			$hay_path
		);
		if ( $is_blog_pattern && 'transactional' !== $intent ) {
			return 'spoke';
		}

		// Commercial / BOFU money pages.
		$is_bofu = class_exists( 'SWA_Sync' )
			? SWA_Sync::is_bofu_url( $norm, $title )
			: (bool) preg_match( '/(tour|tours|package|packages|price|pricing|booking|book|rental|rent|charter|service|services|transfer|ticket|tickets|combo|voucher|dat-tour|bang-gia|thue-xe|dich-vu|ve-)/i', $hay_full );

		if ( $is_bofu || in_array( $intent, array( 'transactional', 'commercial' ), true ) ) {
			// Broad category hubs (e.g. /tours/, /hoi-an-tours/ with >= 4 H2s or category slug) act as 'pillar'.
			$segments = array_values( array_filter( explode( '/', trim( $norm, '/' ) ) ) );
			if ( count( $segments ) === 1 && ( preg_match( '/^\/(tours|services|packages|destinations|category|danh-muc)\/$/i', $norm ) || ( count( $h2_list ) >= 4 && preg_match( '/-(tours|packages|destinations|services)\/$/i', $norm ) ) ) ) {
				return 'pillar';
			}
			return 'money';
		}

		// Broad informational hub / pillar guide (single shallow segment + rich section structure).
		$segments = array_values( array_filter( explode( '/', trim( $norm, '/' ) ) ) );
		if ( count( $segments ) === 1 && ( count( $h2_list ) >= 4 || preg_match( '/(complete-guide|travel-guide|ultimate-guide|destinations?|cam-nang)/i', $hay_path ) ) ) {
			return 'pillar';
		}

		return 'spoke';
	}

	/**
	 * Compute document frequency (DF) of tokens across all site pages to dampen site-wide generic terms.
	 */
	public static function compute_corpus_token_df( array $pages ): array {
		$df    = array();
		$total = count( $pages );

		foreach ( $pages as $page ) {
			$path  = (string) ( is_array( $page ) ? ( $page['path'] ?? '' ) : ( $page->path ?? '' ) );
			$title = (string) ( is_array( $page ) ? ( $page['title'] ?? $page['label'] ?? '' ) : ( $page->label ?? '' ) );
			$h2    = is_array( $page ) && is_array( $page['h2'] ?? null ) ? implode( ' ', $page['h2'] ) : '';

			$tokens = self::build_semantic_tokens( $title . ' ' . $h2, $path );
			foreach ( $tokens as $tk ) {
				$df[ $tk ] = ( $df[ $tk ] ?? 0 ) + 1;
			}
		}

		return array(
			'total' => $total,
			'df'    => $df,
		);
	}

	/**
	 * Extract specific topical tokens and multi-word phrases, filtering generic stopwords and site-wide high-DF tokens.
	 */
	public static function extract_topical_profile( string $query, string $path, string $title = '', array $corpus_df = array() ): array {
		$generic_stop = array(
			'tour', 'tours', 'travel', 'guide', 'guides', 'tips', 'thing', 'things', 'know',
			'visit', 'trip', 'trips', 'blog', 'news', 'page', 'info', 'review', 'reviews',
			'best', 'top', 'good', 'great', 'must', 'see', 'experience', 'experiences',
			'vietnam', 'du', 'lich', 'kinh', 'nghiem', 'huong', 'dan', 'chia', 'se',
			'moi', 'nhat', 'hay', 'dep', 'gia', 'dat', 'book', 'booking', 'package', 'packages',
			'day', 'days', 'half', 'full', 'private', 'group', 'from', 'with',
			'about', 'when', 'where', 'why', 'which', 'who', 'will', 'can', 'should', 'need',
			'want', 'make', 'get', 'time', 'year', '2024', '2025', '2026', '2027',
			'complete', 'ultimate', 'itinerary', 'price', 'prices', 'cost', 'ticket', 'tickets',
			'service', 'services', 'combo', 'voucher', 'recommend', 'recommended', 'popular',
			'famous', 'beautiful', 'amazing', 'local', 'places', 'place', 'spot', 'spots',
			'activity', 'activities', 'attraction', 'attractions', 'destination', 'destinations',
			'explore', 'discover', 'tai', 'khi', 'bao', 'nhieu', 'choi', 'uong', 'nghi',
			'khach', 'san', 'diem', 'den', 'tham', 'quan', 'tron', 'goi', 'chat', 'luong',
			'dich', 'vu', 'bang',
		);

		$token_input = '' !== trim( $query ) ? $query : $title;
		$all_tokens  = self::build_semantic_tokens( $token_input, $path );
		$total       = (int) ( $corpus_df['total'] ?? 0 );
		$df_map      = is_array( $corpus_df['df'] ?? null ) ? $corpus_df['df'] : array();
		$df_thresh   = $total >= 5 ? max( 3, (int) ceil( $total * 0.35 ) ) : PHP_INT_MAX;

		$specific = array();
		foreach ( $all_tokens as $tk ) {
			if ( in_array( $tk, $generic_stop, true ) ) {
				continue;
			}
			if ( ( $df_map[ $tk ] ?? 0 ) >= $df_thresh ) {
				continue;
			}
			$specific[] = $tk;
		}

		// Build meaningful 2-word phrases from query (or slug if query is empty) using specific tokens.
		$phrases   = array();
		$kw_source = '' !== trim( $query )
			? explode( ',', $query )[0]
			: trim( str_replace( array( '/', '-', '_' ), ' ', $path ) );
		$kw_words  = preg_split( '/[\s,\.\;\:\!\?\-\/_]+/u', mb_strtolower( trim( (string) $kw_source ) ) );
		$kw_words  = is_array( $kw_words ) ? array_values( array_filter( $kw_words, static fn( $w ) => mb_strlen( $w ) >= 2 ) ) : array();

		$specific_set = array_flip( $specific );
		for ( $i = 0; $i < count( $kw_words ) - 1; $i++ ) {
			$w1 = $kw_words[ $i ];
			$w2 = $kw_words[ $i + 1 ];
			if ( isset( $specific_set[ $w1 ] ) && isset( $specific_set[ $w2 ] ) ) {
				$phrases[] = $w1 . ' ' . $w2;
			}
		}

		return array(
			'all_tokens'      => $all_tokens,
			'specific_tokens' => array_values( array_unique( $specific ) ),
			'phrases'         => array_values( array_unique( $phrases ) ),
		);
	}

	/**
	 * Score a candidate (source, target) internal link pair using semantic relevance,
	 * hub-and-spoke role fit, bounded authority tie-breaker, and link-budget caps.
	 */
	public static function score_internal_link_candidate(
		array $source,
		array $target,
		array $corpus_df = array(),
		array $source_usage = array(),
		bool $allow_already_linked = false
	): array {
		$s_path     = (string) ( $source['path'] ?? '' );
		$t_path     = (string) ( $target['path'] ?? '' );
		$s_role     = (string) ( $source['role'] ?? self::classify_link_page_role( $s_path, (string) ( $source['title'] ?? '' ), $source['h2'] ?? array(), (string) ( $source['target_intent'] ?? '' ) ) );
		$t_role     = (string) ( $target['role'] ?? self::classify_link_page_role( $t_path, (string) ( $target['title'] ?? '' ), $target['h2'] ?? array(), (string) ( $target['target_intent'] ?? '' ) ) );
		$s_outbound = is_array( $source['outbound_paths'] ?? null ) ? $source['outbound_paths'] : array();

		$reject = static fn( string $reason ): array => array(
			'eligible'        => false,
			'score'           => 0,
			'semantic_score'  => 0,
			'specific_hits'   => 0,
			'phrase_hits'     => 0,
			'hub_spoke_bonus' => 0,
			'authority_bonus' => 0,
			'budget_penalty'  => 0,
			'reason'          => $reason,
		);

		if ( '' === $s_path || '' === $t_path || $s_path === $t_path ) {
			return $reject( 'self_or_empty' );
		}
		if ( ! $allow_already_linked && in_array( $t_path, $s_outbound, true ) ) {
			return $reject( 'already_linked' );
		}

		// Link budget caps per source page across a plan.
		$used_count = (int) ( $source_usage[ $s_path ] ?? 0 );
		if ( 'home' === $s_role ) {
			if ( ! in_array( $t_role, array( 'pillar', 'money' ), true ) ) {
				return $reject( 'home_to_spoke_disallowed' );
			}
			if ( $used_count >= 1 ) {
				return $reject( 'home_budget_exhausted' );
			}
		} elseif ( $used_count >= 2 ) {
			return $reject( 'source_budget_exhausted' );
		}

		$target_kw = (string) ( $target['focus_kw'] ?? $target['primary_kw_raw'] ?? '' );
		$profile   = self::extract_topical_profile( $target_kw, $t_path, (string) ( $target['title'] ?? '' ), $corpus_df );

		$s_path_title = mb_strtolower( str_replace( array( '/', '-', '_' ), ' ', $s_path ) . ' ' . (string) ( $source['title'] ?? '' ) );
		$s_h2_str     = mb_strtolower( implode( ' ', is_array( $source['h2'] ?? null ) ? $source['h2'] : array() ) );
		$s_para_parts = array();
		foreach ( is_array( $source['paragraphs'] ?? null ) ? $source['paragraphs'] : array() as $p ) {
			$s_para_parts[] = is_array( $p ) ? (string) ( $p['text'] ?? '' ) : (string) $p;
		}
		$s_para_str = mb_strtolower( implode( ' ', $s_para_parts ) );

		$semantic_score = 0;
		$specific_hits  = 0;
		$phrase_hits    = 0;

		$has_phrase = static function ( string $haystack, string $phrase ): bool {
			if ( '' === $haystack || '' === $phrase ) {
				return false;
			}
			$parts   = preg_split( '/\s+/u', trim( $phrase ) );
			$pattern = implode( '\s+', array_map( static fn( $p ) => preg_quote( $p, '/' ), $parts ?: array( $phrase ) ) );
			return 1 === preg_match( '/(?<![\p{L}\p{N}])' . $pattern . 's?(?![\p{L}\p{N}])/u', $haystack );
		};

		$has_token = static function ( string $haystack, string $token ): bool {
			if ( '' === $haystack || '' === $token ) {
				return false;
			}
			return 1 === preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $token, '/' ) . 's?(?![\p{L}\p{N}])/u', $haystack );
		};

		foreach ( $profile['phrases'] as $ph ) {
			if ( $has_phrase( $s_path_title, $ph ) || $has_phrase( $s_h2_str, $ph ) ) {
				$semantic_score += 24;
				++$phrase_hits;
			} elseif ( '' !== $s_para_str && $has_phrase( $s_para_str, $ph ) ) {
				$semantic_score += 10;
				++$phrase_hits;
			}
		}

		foreach ( $profile['specific_tokens'] as $tk ) {
			if ( $has_token( $s_path_title, $tk ) ) {
				$semantic_score += 12;
				++$specific_hits;
			} elseif ( $has_token( $s_h2_str, $tk ) ) {
				$semantic_score += 8;
				++$specific_hits;
			} elseif ( '' !== $s_para_str && $has_token( $s_para_str, $tk ) ) {
				$semantic_score += 4;
				++$specific_hits;
			}
		}

		// Mandatory semantic relevance gate.
		if ( ( 0 === $specific_hits && 0 === $phrase_hits ) || $semantic_score < 12 ) {
			return $reject( 'insufficient_topical_relevance' );
		}
		if ( count( $profile['specific_tokens'] ) >= 3 && $specific_hits < 2 && 0 === $phrase_hits ) {
			return $reject( 'insufficient_cluster_overlap' );
		}
		if ( in_array( $s_role, array( 'spoke', 'money' ), true ) && $s_role === $t_role && $specific_hits < 2 && 0 === $phrase_hits ) {
			return $reject( 'spoke_cluster_mismatch' );
		}

		// Hub-and-Spoke architectural fit.
		$hub_spoke_bonus = 0;
		if ( 'spoke' === $s_role && in_array( $t_role, array( 'money', 'pillar' ), true ) ) {
			$hub_spoke_bonus = 12;
		} elseif ( 'pillar' === $s_role && in_array( $t_role, array( 'spoke', 'money' ), true ) ) {
			$hub_spoke_bonus = 10;
		} elseif ( 'spoke' === $s_role && 'spoke' === $t_role ) {
			$hub_spoke_bonus = 6;
		} elseif ( 'money' === $s_role && 'money' === $t_role ) {
			$hub_spoke_bonus = 4;
		} elseif ( 'money' === $s_role && 'spoke' === $t_role ) {
			$hub_spoke_bonus = -8;
		}

		// Bounded authority tie-breaker (max +15, never overrides topical relevance).
		$s_impr          = (int) ( $source['impr'] ?? 0 );
		$s_click         = (int) ( $source['clicks'] ?? 0 );
		$authority_bonus = min( 10, (int) round( $s_impr / 200 ) ) + min( 5, (int) round( $s_click / 10 ) );

		// Outbound link bloat & per-plan diversity penalty.
		$budget_penalty = 0;
		$out_count      = count( $s_outbound );
		if ( $out_count >= 25 ) {
			$budget_penalty += 15;
		} elseif ( $out_count >= 15 ) {
			$budget_penalty += 8;
		}
		if ( $used_count > 0 ) {
			$budget_penalty += $used_count * ( 'spoke' === $s_role ? 18 : 12 );
		}

		$total_score = $semantic_score + $hub_spoke_bonus + $authority_bonus - $budget_penalty;
		if ( $total_score < 12 ) {
			return $reject( 'score_below_threshold' );
		}

		return array(
			'eligible'        => true,
			'score'           => $total_score,
			'semantic_score'  => $semantic_score,
			'specific_hits'   => $specific_hits,
			'phrase_hits'     => $phrase_hits,
			'hub_spoke_bonus' => $hub_spoke_bonus,
			'authority_bonus' => $authority_bonus,
			'budget_penalty'  => $budget_penalty,
			'reason'          => 'matched',
		);
	}

	/**
	 * Build natural, language- and intent-aligned anchor text variants (avoiding generic or mixed-language anchors).
	 */
	private static function build_anchor_variants( string $query, string $target_path, string $target_title, string $target_role ): array {
		$kw_parts = array_values( array_filter( array_map( 'trim', explode( ',', $query ) ) ) );
		$main     = ! empty( $kw_parts ) ? $kw_parts[0] : trim( str_replace( array( '-', '/', '_' ), ' ', $target_path ) );
		$is_vi    = (bool) preg_match( '/[àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđ]/iu', $main . ' ' . $target_title );

		$variants = array( $main );
		if ( ! empty( $kw_parts[1] ) ) {
			$variants[] = $kw_parts[1];
		}
		if ( ! empty( $kw_parts[2] ) ) {
			$variants[] = $kw_parts[2];
		}

		if ( 'money' === $target_role ) {
			$variants[] = $is_vi ? 'đặt ' . $main : $main . ' details';
		} else {
			$variants[] = $is_vi ? 'kinh nghiệm ' . $main : $main . ' guide';
		}

		return array_values( array_unique( array_filter( $variants ) ) );
	}

	/**
	 * Build normalized semantic tokens from a target keyword/query and URL path.
	 */
	private static function build_semantic_tokens( string $query, string $path ): array {
		$stopwords = array(
			'the', 'and', 'for', 'from', 'with', 'into', 'that', 'this', 'your', 'our',
			'are', 'was', 'can', 'how', 'what', 'best', 'top', 'all', 'you', 'cua',
			'cho', 'voi', 'cac', 'nhung', 'trong', 'den', 'tai', 'qua', 'tu', 'va',
		);
		$raw    = mb_strtolower( trim( $query . ' ' . str_replace( array( '-', '/', '_' ), ' ', $path ) ) );
		$parts  = preg_split( '/[\s,\.\;\:\!\?\-\/_]+/u', $raw );
		$tokens = array();
		if ( is_array( $parts ) ) {
			foreach ( $parts as $t ) {
				$t = trim( $t );
				if ( mb_strlen( $t ) >= 3 && ! in_array( $t, $stopwords, true ) ) {
					$tokens[] = $t;
				}
			}
		}
		return array_values( array_unique( $tokens ) );
	}

	/**
	 * Extract clean H2 headings and content paragraphs using DOMDocument/XPath,
	 * excluding Header, Nav, Footer, Sidebar, Menu, Breadcrumb, Popup/Modal chrome,
	 * and tagging Content Section vs Related Destinations / Recommended Posts.
	 */
	private static function extract_content_structure_for_linking( string $html ): array {
		$h2_list    = array();
		$paragraphs = array();

		if ( '' === trim( $html ) ) {
			return array( 'h2' => $h2_list, 'paragraphs' => $paragraphs );
		}

		if ( ! class_exists( 'DOMDocument' ) || ! class_exists( 'DOMXPath' ) ) {
			$cleaned = preg_replace( '#<(header|nav|footer|aside|script|style|noscript|svg|form)\b[^>]*>.*?</\1>#is', ' ', $html );
			if ( preg_match_all( '/<h2[^>]*>(.*?)<\/h2>/is', (string) $cleaned, $hm ) ) {
				foreach ( array_slice( $hm[1], 0, 15 ) as $raw_h2 ) {
					$h2_txt = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $raw_h2 ), ENT_QUOTES, 'UTF-8' ) ) );
					if ( '' !== $h2_txt ) {
						$h2_list[] = $h2_txt;
					}
				}
			}
			if ( preg_match_all( '/<p[^>]*>(.*?)<\/p>/is', (string) $cleaned, $pm ) ) {
				foreach ( $pm[1] as $raw_p ) {
					$p_txt = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $raw_p ), ENT_QUOTES, 'UTF-8' ) ) );
					if ( mb_strlen( $p_txt ) >= 45 && count( preg_split( '/\s+/u', $p_txt ) ) >= 8 ) {
						$paragraphs[] = array(
							'text'    => mb_substr( $p_txt, 0, 260 ),
							'heading' => '',
							'zone'    => 'content',
						);
						if ( count( $paragraphs ) >= 25 ) {
							break;
						}
					}
				}
			}
			return array( 'h2' => $h2_list, 'paragraphs' => $paragraphs );
		}

		$prev_errors = libxml_use_internal_errors( true );
		$dom         = new DOMDocument();
		$encoded     = '<?xml encoding="utf-8" ?>' . $html;
		$dom->loadHTML( $encoded, LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev_errors );

		$xpath = new DOMXPath( $dom );

		// 1. Strip non-content / boilerplate tags & ARIA landmarks.
		$strip_nodes = $xpath->query(
			'//*[self::script or self::style or self::noscript or self::svg or self::header or self::nav or self::footer or self::aside or self::form]'
			. ' | //*[@role="banner" or @role="navigation" or @role="contentinfo" or @role="complementary" or @role="search" or @role="menu" or @role="menubar"]'
		);
		$to_remove = array();
		if ( $strip_nodes ) {
			foreach ( $strip_nodes as $node ) {
				$to_remove[] = $node;
			}
		}

		// 2. Strip elements whose class or id indicates header/nav/menu/footer/sidebar/popup/breadcrumb.
		$chrome_pattern = '/(?:^|[\s_-])(header|site-header|masthead|topbar|top-bar|navbar|nav-bar|nav-menu|main-menu|primary-menu|mobile-menu|mega-menu|megamenu|sub-menu|submenu|dropdown-menu|footer|site-footer|colophon|copyright|sidebar|widget-area|breadcrumb|breadcrumbs|cookie|offcanvas|popup|modal|skip-link)(?:$|[\s_-])/i';
		$attr_nodes     = $xpath->query( '//*[@class or @id]' );
		if ( $attr_nodes ) {
			foreach ( $attr_nodes as $node ) {
				if ( ! ( $node instanceof DOMElement ) ) {
					continue;
				}
				$tag = strtolower( $node->tagName );
				if ( 'body' === $tag || 'html' === $tag || 'main' === $tag ) {
					continue;
				}
				$cls = (string) $node->getAttribute( 'class' );
				$nid = (string) $node->getAttribute( 'id' );
				if ( preg_match( $chrome_pattern, $cls ) || preg_match( $chrome_pattern, $nid ) ) {
					$to_remove[] = $node;
				}
			}
		}

		foreach ( $to_remove as $rm ) {
			if ( $rm->parentNode ) {
				$rm->parentNode->removeChild( $rm );
			}
		}

		// 3. Pick main content container if available, otherwise cleaned body.
		$root       = null;
		$main_nodes = $xpath->query( '//main | //*[@id="main" or @id="primary" or @id="content"]' );
		if ( $main_nodes && $main_nodes->length > 0 ) {
			foreach ( $main_nodes as $candidate ) {
				if ( mb_strlen( trim( (string) $candidate->textContent ) ) >= 120 ) {
					$root = $candidate;
					break;
				}
			}
		}
		if ( ! $root ) {
			$body_nodes = $xpath->query( '//body' );
			$root       = ( $body_nodes && $body_nodes->length > 0 ) ? $body_nodes->item( 0 ) : $dom->documentElement;
		}
		if ( ! $root ) {
			return array( 'h2' => $h2_list, 'paragraphs' => $paragraphs );
		}

		// 4. Walk H2, H3, and P in document order.
		$related_pattern = '/(related|recommended|destination|explore|similar|also[\s_-]*like|popular|gợi[\s_-]*ý|liên[\s_-]*quan|điểm[\s_-]*đến)/i';
		$current_h2      = '';
		$current_heading = '';
		$seen_p          = array();

		$nodes = $xpath->query( './/h2 | .//h3 | .//p', $root );
		if ( $nodes ) {
			foreach ( $nodes as $node ) {
				if ( ! ( $node instanceof DOMElement ) ) {
					continue;
				}
				$tag = strtolower( $node->tagName );
				$txt = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( (string) $node->textContent, ENT_QUOTES, 'UTF-8' ) ) );
				if ( '' === $txt ) {
					continue;
				}

				if ( 'h2' === $tag ) {
					$current_h2      = $txt;
					$current_heading = $txt;
					if ( count( $h2_list ) < 15 && ! in_array( $txt, $h2_list, true ) ) {
						$h2_list[] = $txt;
					}
					continue;
				}
				if ( 'h3' === $tag ) {
					$current_heading = $txt;
					continue;
				}

				// Paragraph quality & link-density filters.
				if ( mb_strlen( $txt ) < 45 ) {
					continue;
				}
				$words = preg_split( '/\s+/u', $txt );
				if ( ! is_array( $words ) || count( $words ) < 8 ) {
					continue;
				}
				if ( substr_count( $txt, '|' ) >= 2 || substr_count( $txt, '•' ) >= 3 ) {
					continue;
				}

				$link_len = 0;
				$a_nodes  = $xpath->query( './/a', $node );
				if ( $a_nodes ) {
					foreach ( $a_nodes as $a_node ) {
						$link_len += mb_strlen( trim( (string) $a_node->textContent ) );
					}
				}
				if ( $link_len > 0 && ( $link_len / max( 1, mb_strlen( $txt ) ) ) > 0.70 ) {
					continue;
				}

				$norm_key = md5( mb_strtolower( $txt ) );
				if ( isset( $seen_p[ $norm_key ] ) ) {
					continue;
				}
				$seen_p[ $norm_key ] = true;

				// Classify section zone: 'related' vs 'content'.
				$zone        = 'content';
				$ctx_hay     = $current_h2 . ' ' . $current_heading;
				$ancestor    = $node->parentNode;
				$depth       = 0;
				while ( $ancestor instanceof DOMElement && $depth < 4 ) {
					$ctx_hay .= ' ' . $ancestor->getAttribute( 'class' ) . ' ' . $ancestor->getAttribute( 'id' );
					$ancestor = $ancestor->parentNode;
					++$depth;
				}
				if ( preg_match( $related_pattern, $ctx_hay ) ) {
					$zone = 'related';
				}

				$paragraphs[] = array(
					'text'    => mb_substr( $txt, 0, 260 ),
					'heading' => $current_heading ?: $current_h2,
					'zone'    => $zone,
				);
				if ( count( $paragraphs ) >= 25 ) {
					break;
				}
			}
		}

		return array(
			'h2'         => $h2_list,
			'paragraphs' => $paragraphs,
		);
	}

	/**
	 * Score extracted content paragraphs by semantic relevance to target query/path
	 * and return a concrete, non-header/menu placement recommendation.
	 */
	private static function pick_best_internal_link_placement( array $paragraphs, array $h2_list, string $target_query, string $target_path ): string {
		$tokens = self::build_semantic_tokens( $target_query, $target_path );
		$phrase = mb_strtolower( trim( preg_replace( '/\s+/u', ' ', str_replace( array( '-', '/' ), ' ', $target_query ) ) ) );

		$best_score = 0;
		$best_item  = null;

		foreach ( $paragraphs as $p_item ) {
			if ( is_string( $p_item ) ) {
				$p_txt     = $p_item;
				$p_heading = '';
				$p_zone    = 'content';
			} elseif ( is_array( $p_item ) ) {
				$p_txt     = (string) ( $p_item['text'] ?? '' );
				$p_heading = (string) ( $p_item['heading'] ?? '' );
				$p_zone    = (string) ( $p_item['zone'] ?? 'content' );
			} else {
				continue;
			}

			if ( mb_strlen( $p_txt ) < 45 ) {
				continue;
			}
			$p_low = mb_strtolower( $p_txt );

			$token_hits = 0;
			foreach ( $tokens as $tk ) {
				if ( false !== mb_strpos( $p_low, $tk ) ) {
					++$token_hits;
				}
			}
			$phrase_hit = ( '' !== $phrase && mb_strlen( $phrase ) >= 4 && false !== mb_strpos( $p_low, $phrase ) );

			// Never recommend a paragraph that has zero semantic overlap with target.
			if ( 0 === $token_hits && ! $phrase_hit ) {
				continue;
			}

			$score  = $phrase_hit ? 25 : 0;
			$score += $token_hits * 8;
			if ( $token_hits >= 2 ) {
				$score += 10;
			}
			$score += ( 'related' === $p_zone ) ? 12 : 8;
			if ( mb_strlen( $p_txt ) >= 90 ) {
				$score += 4;
			}

			if ( $score > $best_score ) {
				$best_score = $score;
				$best_item  = array(
					'text'    => $p_txt,
					'heading' => $p_heading,
					'zone'    => $p_zone,
				);
			}
		}

		if ( $best_item && $best_score >= 16 ) {
			$zone_label = ( 'related' === $best_item['zone'] ) ? 'Related Destinations / Recommended Posts' : 'Content Section';
			$snippet    = mb_substr( $best_item['text'], 0, 140 );
			if ( '' !== $best_item['heading'] ) {
				return 'Trong mục "' . $best_item['heading'] . '" (' . $zone_label . '), gắn link vào đoạn: "' . $snippet . '..."';
			}
			return 'Gắn link ngay trong đoạn (' . $zone_label . '): "' . $snippet . '..."';
		}

		// Fallback to a relevant content H2 (never Header/Footer/Navigation/Menu).
		$priority_h2 = '';
		$related_rx  = '/(related|recommended|destination|explore|popular|tour|guide|gợi\s*ý|liên\s*quan|điểm\s*đến)/iu';
		foreach ( $h2_list as $h2 ) {
			$h2_low = mb_strtolower( $h2 );
			foreach ( $tokens as $tk ) {
				if ( false !== mb_strpos( $h2_low, $tk ) ) {
					$priority_h2 = $h2;
					break 2;
				}
			}
			if ( '' === $priority_h2 && preg_match( $related_rx, $h2 ) ) {
				$priority_h2 = $h2;
			}
		}
		if ( '' === $priority_h2 && ! empty( $h2_list ) ) {
			$priority_h2 = (string) $h2_list[0];
		}

		if ( '' !== $priority_h2 ) {
			return 'Chèn 1 câu dẫn tự nhiên ở cuối mục H2 "' . $priority_h2 . '" (thuộc Content Section / Related Destinations — không đặt ở Header/Menu/Footer).';
		}
		return 'Chèn 1 câu dẫn tự nhiên trong phần Nội dung chính (Content Section) hoặc mục Related Destinations / Recommended Posts — không đặt ở Header/Menu/Footer.';
	}
}
