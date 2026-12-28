<?php
/**
 * Sync Engine (GSC + GA4) and Landing Page Classification (Groups A-E).
 */

if (!defined('ABSPATH')) {
	exit;
}

class SWA_Sync
{

	const CRON_HOOK = 'swa_daily_sync_event';

	/**
	 * Register cron hook.
	 */
	public static function init(): void
	{
		add_action(self::CRON_HOOK, array(__CLASS__, 'sync_all_sites'));
	}

	/**
	 * Schedule WP-Cron job.
	 */
	public static function schedule_cron(): void
	{
		if (!wp_next_scheduled(self::CRON_HOOK)) {
			wp_schedule_event(time() + 300, 'daily', self::CRON_HOOK);
		}
	}

	/**
	 * Unschedule WP-Cron job.
	 */
	public static function unschedule_cron(): void
	{
		$timestamp = wp_next_scheduled(self::CRON_HOOK);
		if ($timestamp) {
			wp_unschedule_event($timestamp, self::CRON_HOOK);
		}
	}

	/**
	 * Sync all published seo_site posts (default 60 days so 28d current + 28d previous are covered).
	 */
	public static function sync_all_sites(int $days = 60): array
	{
		$sites = get_posts(
			array(
				'post_type' => SWA_CPT::POST_TYPE,
				'post_status' => 'publish',
				'posts_per_page' => -1,
				'fields' => 'ids',
			)
		);

		$results = array();
		foreach ($sites as $site_id) {
			$results[$site_id] = self::sync_site((int) $site_id, $days);
		}

		return $results;
	}

	/**
	 * Sync GSC + GA4 metrics for a single site_id over the last $days days.
	 *
	 * @return array|WP_Error
	 */
	public static function sync_site(int $site_id, int $days = 60)
	{
		if (function_exists('set_time_limit')) {
			@set_time_limit(300);
		}
		$sync_started = microtime(true);

		$ga4_property = (string) get_post_meta($site_id, '_swa_ga4_property_id', true);
		$gsc_site_url = (string) get_post_meta($site_id, '_swa_gsc_site_url', true);

		if ('' === $ga4_property && '' === $gsc_site_url) {
			return new WP_Error('swa_no_config', __('Domain này chưa cấu hình GA4 Property ID hoặc GSC Site URL.', 'seo-web-analytics'));
		}

		$token = SWA_Google_Auth::get_access_token($site_id);
		if (is_wp_error($token)) {
			return $token;
		}

		$end_date = gmdate('Y-m-d', strtotime('-1 day'));
		$start_date = gmdate('Y-m-d', strtotime('-' . max(7, $days) . ' days'));

		// Auto-discover top URLs from GSC/GA4 if no URLs have been manually added yet.
		$links = SWA_DB::get_site_links($site_id);
		if (empty($links)) {
			self::auto_discover_links($site_id, $token, $gsc_site_url, $ga4_property, $start_date, $end_date);
			$links = SWA_DB::get_site_links($site_id);
		}

		// Map tracked links by normalized path => link_id.
		$path_map = array();
		foreach ($links as $link) {
			$norm_path = self::normalize_path($link->path);
			$path_map[$norm_path] = (int) $link->id;
		}

		// Collect combined daily data keyed by "{$link_id}|{$date}".
		$daily_buckets = array();
		$errors = array();

		// 1. Fetch GSC Site-wide daily (link_id = 0) & URL-level daily.
		if ('' !== $gsc_site_url) {
			$gsc_site_rows = SWA_GSC_Client::query($token, $gsc_site_url, $start_date, $end_date, array('date'), 1000);
			if (is_wp_error($gsc_site_rows)) {
				$errors[] = $gsc_site_rows->get_error_message();
			} else {
				foreach ($gsc_site_rows as $row) {
					$date = $row['keys'][0] ?? '';
					if ('' === $date) {
						continue;
					}
					$k = '0|' . $date;
					self::ensure_bucket($daily_buckets, $k, $site_id, 0, $date);
					$daily_buckets[$k]['gsc_clicks'] = (int) ($row['clicks'] ?? 0);
					$daily_buckets[$k]['gsc_impressions'] = (int) ($row['impressions'] ?? 0);
					$daily_buckets[$k]['gsc_ctr'] = round((float) ($row['ctr'] ?? 0) * 100, 4);
					$daily_buckets[$k]['gsc_position'] = round((float) ($row['position'] ?? 0), 2);
				}
			}

			if (!empty($path_map)) {
				$gsc_page_rows = SWA_GSC_Client::query($token, $gsc_site_url, $start_date, $end_date, array('page', 'date'), 25000);
				if (is_wp_error($gsc_page_rows)) {
					$errors[] = $gsc_page_rows->get_error_message();
				} else {
					foreach ($gsc_page_rows as $row) {
						$page = $row['keys'][0] ?? '';
						$date = $row['keys'][1] ?? '';
						$path = self::normalize_path($page);
						if ('' === $date || !isset($path_map[$path])) {
							continue;
						}
						$link_id = $path_map[$path];
						$k = $link_id . '|' . $date;
						self::ensure_bucket($daily_buckets, $k, $site_id, $link_id, $date);
						$daily_buckets[$k]['gsc_clicks'] += (int) ($row['clicks'] ?? 0);
						$daily_buckets[$k]['gsc_impressions'] += (int) ($row['impressions'] ?? 0);
						$daily_buckets[$k]['gsc_ctr'] = round((float) ($row['ctr'] ?? 0) * 100, 4);
						$daily_buckets[$k]['gsc_position'] = round((float) ($row['position'] ?? 0), 2);
					}
				}
			}
		}

		// 2. Fetch GA4 Site-wide Organic daily (link_id = 0) & URL-level Organic daily (including today).
		if ('' !== $ga4_property) {
			$ga4_end_date = 'today';
			$ga4_site_rows = SWA_GA4_Client::run_organic_report($token, $ga4_property, $start_date, $ga4_end_date, array('date'), 1000);
			if (is_wp_error($ga4_site_rows)) {
				$errors[] = $ga4_site_rows->get_error_message();
			} else {
				foreach ($ga4_site_rows as $row) {
					$date = $row['date'] ?? '';
					if ('' === $date) {
						continue;
					}
					$k = '0|' . $date;
					self::ensure_bucket($daily_buckets, $k, $site_id, 0, $date);
					$daily_buckets[$k]['ga4_sessions'] = $row['sessions'];
					$daily_buckets[$k]['ga4_engaged_sessions'] = $row['engaged_sessions'];
					$daily_buckets[$k]['ga4_engagement_rate'] = $row['engagement_rate'];
					$daily_buckets[$k]['ga4_avg_engagement_time'] = $row['avg_engagement_time'];
					$daily_buckets[$k]['ga4_key_events'] = $row['key_events'];
					$daily_buckets[$k]['ga4_revenue'] = $row['revenue'];
				}
			}

			if (!empty($path_map)) {
				$ga4_page_rows = SWA_GA4_Client::run_organic_report($token, $ga4_property, $start_date, $ga4_end_date, array('pagePath', 'date'), 25000);
				if (is_wp_error($ga4_page_rows)) {
					$errors[] = $ga4_page_rows->get_error_message();
				} else {
					foreach ($ga4_page_rows as $row) {
						$page_path = $row['pagePath'] ?? '';
						$date = $row['date'] ?? '';
						$path = self::normalize_path($page_path);
						if ('' === $date || !isset($path_map[$path])) {
							continue;
						}
						$link_id = $path_map[$path];
						$k = $link_id . '|' . $date;
						self::ensure_bucket($daily_buckets, $k, $site_id, $link_id, $date);
						$daily_buckets[$k]['ga4_sessions'] += $row['sessions'];
						$daily_buckets[$k]['ga4_engaged_sessions'] += $row['engaged_sessions'];
						$daily_buckets[$k]['ga4_engagement_rate'] = $row['engagement_rate'];
						$daily_buckets[$k]['ga4_avg_engagement_time'] = $row['avg_engagement_time'];
						$daily_buckets[$k]['ga4_key_events'] += $row['key_events'];
						$daily_buckets[$k]['ga4_revenue'] += $row['revenue'];
					}
				}
			}
		}

		// Persist to custom metrics table.
		foreach ($daily_buckets as $bucket) {
			SWA_DB::upsert_metric($bucket);
		}

		// 3. Sync Top 2,000 Query-Page pairs for Search Query Intelligence (using half of $days as period_days, e.g., 28d).
		$period_days = max(7, (int) floor($days / 2));
		$q_err = self::sync_site_queries($site_id, $token, $gsc_site_url, $path_map, $period_days);
		if (is_wp_error($q_err)) {
			$errors[] = $q_err->get_error_message();
		}

		// 4. Sync GA4 Device & Event Behavior breakdown for $period_days and Today (1 day).
		if ('' !== $ga4_property) {
			$b_warns = self::sync_ga4_behavior($site_id, $token, $ga4_property, $period_days);
			if (!empty($b_warns)) {
				$errors = array_merge($errors, $b_warns);
			}
			if (1 !== $period_days && (microtime(true) - $sync_started) < 45.0) {
				self::sync_ga4_behavior($site_id, $token, $ga4_property, 1);
			}
		}

		// 4b. Auto-sync Focus Keywords from WP-Admin (Rank Math / Yoast) before generating Action Plan.
		$kw_res = self::sync_focus_keywords_from_wp($site_id, false);
		if (is_wp_error($kw_res)) {
			$errors[] = 'Focus KW: ' . $kw_res->get_error_message();
		} elseif (!empty($kw_res['bridge_version']) && version_compare($kw_res['bridge_version'], '1.1.0', '<')) {
			$errors[] = "Focus KW: Đã lấy {$kw_res['total_fetched']} từ khóa (Bridge bản cũ {$kw_res['bridge_version']} — hãy tải & cài lại swa-focus-bridge.zip v1.1.0 để quét đủ 100% Post/Page/CPT/Category).";
		}

		// 5. Auto-generate/refresh P1-P4 Action Plan tasks (deduplicated).
		$action_budget = (microtime(true) - $sync_started) > 60.0 ? 0.0 : 15.0;
		self::auto_generate_actions($site_id, $period_days, $action_budget);

		// 6. Evaluate post-fix status of all completed ('done') tasks against fresh GSC/GA4 data.
		$post_fix_report = self::evaluate_fixed_tasks_report($site_id, $period_days);

		$now = current_time('mysql');
		update_post_meta($site_id, '_swa_last_synced_at', $now);

		if (!empty($links)) {
			global $wpdb;
			$wpdb->update(
				SWA_DB::links_table(),
				array('last_synced_at' => $now),
				array('site_id' => $site_id),
				array('%s'),
				array('%d')
			);
		}

		return array(
			'synced_rows'     => count($daily_buckets),
			'links_count'     => count($links),
			'last_synced'     => $now,
			'warnings'        => $errors,
			'post_fix_report' => $post_fix_report,
		);
	}

	/**
	 * Classify a landing page row into SEO Performance Groups A, B, C, D, E or Stable.
	 *
	 * @return array{code:string, label:string, reason:string}
	 */
	public static function classify_url(array $row): array
	{
		$curr_clicks = (int) $row['curr_clicks'];
		$curr_impressions = (int) $row['curr_impressions'];
		$curr_position = (float) $row['curr_position'];
		$curr_sessions = (int) $row['curr_sessions'];
		$curr_engaged = (int) $row['curr_engaged_sessions'];
		$curr_key_events = (int) $row['curr_key_events'];
		$curr_revenue = (float) $row['curr_revenue'];

		$prev_clicks = (int) $row['prev_clicks'];
		$prev_impressions = (int) $row['prev_impressions'];
		$prev_sessions = (int) $row['prev_sessions'];

		$ctr = $curr_impressions > 0 ? ($curr_clicks / $curr_impressions) * 100 : 0.0;
		$engagement_rate = $curr_sessions > 0 ? ($curr_engaged / $curr_sessions) * 100 : 0.0;

		$clicks_delta = self::pct_change($curr_clicks, $prev_clicks);
		$impr_delta = self::pct_change($curr_impressions, $prev_impressions);
		$sessions_delta = self::pct_change($curr_sessions, $prev_sessions);

		// Group E: Không có hiệu suất.
		if ($curr_impressions < 50 && $curr_clicks <= 2 && $curr_sessions <= 2) {
			return array(
				'code' => 'E',
				'label' => __('Nhóm E – Không hiệu suất', 'seo-web-analytics'),
				'reason' => __('Impressions & traffic quá thấp — cần kiểm tra index, internal link & chất lượng nội dung.', 'seo-web-analytics'),
			);
		}

		// Group C: Đang suy giảm.
		if (
			($prev_clicks >= 10 && $clicks_delta <= -15.0) ||
			($prev_sessions >= 10 && $sessions_delta <= -15.0)
		) {
			return array(
				'code' => 'C',
				'label' => __('Nhóm C – Đang suy giảm', 'seo-web-analytics'),
				'reason' => __('Clicks hoặc Organic Sessions giảm >= 15% so với kỳ trước — cần điều tra ranking/SERP.', 'seo-web-analytics'),
			);
		}

		// Group A: Đang tăng trưởng.
		if ($clicks_delta >= 10.0 && $impr_delta >= 5.0 && $sessions_delta >= 10.0) {
			return array(
				'code' => 'A',
				'label' => __('Nhóm A – Đang tăng trưởng', 'seo-web-analytics'),
				'reason' => __('Clicks, Impressions và Organic Sessions cùng tăng trưởng tích cực.', 'seo-web-analytics'),
			);
		}

		// Group B: Có tiềm năng (Impressions cao, vị trí 5-20, CTR thấp).
		if ($curr_impressions >= 100 && $curr_position >= 5.0 && $curr_position <= 20.0 && $ctr < 2.5) {
			return array(
				'code' => 'B',
				'label' => __('Nhóm B – Có tiềm năng', 'seo-web-analytics'),
				'reason' => __('Impressions cao ở vị trí 5–20 nhưng CTR thấp (< 2.5%) — cơ hội tối ưu Title/Meta.', 'seo-web-analytics'),
			);
		}

		// Group D: Traffic kém chất lượng.
		if ($curr_sessions >= 10 && $engagement_rate < 35.0 && 0 === $curr_key_events && $curr_revenue <= 0) {
			return array(
				'code' => 'D',
				'label' => __('Nhóm D – Traffic kém chất lượng', 'seo-web-analytics'),
				'reason' => __('Có traffic nhưng Engagement Rate < 35% và chưa tạo Key Events.', 'seo-web-analytics'),
			);
		}

		return array(
			'code' => 'S',
			'label' => __('Ổn định', 'seo-web-analytics'),
			'reason' => __('Hiệu suất duy trì ổn định trong kỳ.', 'seo-web-analytics'),
		);
	}

	/**
	 * Calculate percentage change between current and previous value.
	 */
	public static function pct_change(float $current, float $previous): float
	{
		if ($previous <= 0) {
			return $current > 0 ? 100.0 : 0.0;
		}
		return round((($current - $previous) / $previous) * 100, 1);
	}

	/**
	 * Normalize URL or path into a clean lowercase path without trailing slash (except root '/').
	 */
	public static function normalize_path(string $url_or_path): string
	{
		$url_or_path = trim($url_or_path);
		if ('' === $url_or_path) {
			return '/';
		}

		if (preg_match('#^https?://#i', $url_or_path)) {
			$parsed = wp_parse_url($url_or_path);
			$path = $parsed['path'] ?? '/';
		} else {
			$path = strtok($url_or_path, '?') ?: '/';
		}

		$path = '/' . ltrim(strtolower($path), '/');
		if ('/' !== $path) {
			$path = rtrim($path, '/');
		}

		return $path;
	}

	/**
	 * Return true if a URL/path is a non-SEO system/transactional/utility page
	 * (checkout, cart, my-account, login, thank-you, privacy, terms, etc.).
	 * Note: Regular content/landing pages with accidental noindex are NOT excluded
	 * so they still appear in Action Plan for the user to inspect and re-enable index.
	 */
	public static function is_non_seo_or_noindex_path(string $url_or_path, string $url = '', array $crawl_cache = array()): bool
	{
		$norm_p = self::normalize_path($url_or_path);
		return (bool) preg_match('#^/(cart|checkout|my-account|account|login|wp-login(?:\.php)?|register|lost-password|thank-you|thanks|order-received|order-pay|booking-confirmation|payment|privacy|privacy-policy|chinh-sach|terms|terms-of-service|dieu-khoan|cookie-policy|search)(/|$)#i', $norm_p);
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
		if ('' === $gsc_site_url) {
			return 0;
		}

		$curr_end = gmdate('Y-m-d', strtotime('-1 day'));
		$curr_start = gmdate('Y-m-d', strtotime('-' . $period_days . ' days'));
		$prev_end = gmdate('Y-m-d', strtotime($curr_start . ' -1 day'));
		$prev_start = gmdate('Y-m-d', strtotime($prev_end . ' -' . ($period_days - 1) . ' days'));

		$curr_rows = SWA_GSC_Client::query($token, $gsc_site_url, $curr_start, $curr_end, array('query', 'page'), 2000);
		if (is_wp_error($curr_rows)) {
			return $curr_rows;
		}

		$prev_rows = SWA_GSC_Client::query($token, $gsc_site_url, $prev_start, $prev_end, array('query', 'page'), 2000);
		$prev_map = array();
		if (!is_wp_error($prev_rows)) {
			foreach ($prev_rows as $r) {
				$q = mb_strtolower(trim((string) ($r['keys'][0] ?? '')));
				$p = self::normalize_path((string) ($r['keys'][1] ?? ''));
				if ('' === $q) {
					continue;
				}
				$k = md5($q) . '|' . md5($p);
				$prev_map[$k] = array(
					'clicks' => (int) ($r['clicks'] ?? 0),
					'impressions' => (int) ($r['impressions'] ?? 0),
					'position' => round((float) ($r['position'] ?? 0), 2),
				);
			}
		}

		$brand_keywords = self::get_brand_keywords($site_id, $gsc_site_url);
		$merged = array();

		foreach ($curr_rows as $r) {
			$query_raw = trim((string) ($r['keys'][0] ?? ''));
			$page_raw = trim((string) ($r['keys'][1] ?? ''));
			if ('' === $query_raw) {
				continue;
			}

			$norm_path = self::normalize_path($page_raw);
			$query_hash = md5(mb_strtolower($query_raw));
			$page_hash = md5($norm_path);
			$key = $query_hash . '|' . $page_hash;

			$prev = $prev_map[$key] ?? array(
				'clicks' => 0,
				'impressions' => 0,
				'position' => 0.0,
			);

			$clean_page_info = SWA_DB::normalize_url($page_raw);
			$clean_page_url  = !empty($clean_page_info['url']) ? $clean_page_info['url'] : $page_raw;

			$merged[$key] = array(
				'link_id' => $path_map[$norm_path] ?? 0,
				'query' => $query_raw,
				'query_hash' => $query_hash,
				'page_url' => $clean_page_url,
				'page_hash' => $page_hash,
				'curr_clicks' => (int) ($r['clicks'] ?? 0),
				'curr_impressions' => (int) ($r['impressions'] ?? 0),
				'curr_ctr' => round((float) ($r['ctr'] ?? 0) * 100, 4),
				'curr_position' => round((float) ($r['position'] ?? 0), 2),
				'prev_clicks' => $prev['clicks'],
				'prev_impressions' => $prev['impressions'],
				'prev_position' => $prev['position'],
				'intent' => self::classify_intent($query_raw, $brand_keywords),
			);
		}

		SWA_DB::replace_site_queries($site_id, $period_days, array_values($merged));
		return count($merged);
	}

	/**
	 * Build brand keywords list from _swa_brand_keywords meta and domain host.
	 */
	public static function get_brand_keywords(int $site_id, string $gsc_site_url = ''): array
	{
		$list = array();
		$raw = (string) get_post_meta($site_id, '_swa_brand_keywords', true);
		if ('' !== trim($raw)) {
			foreach (explode(',', $raw) as $kw) {
				$kw = mb_strtolower(trim($kw));
				if ('' !== $kw) {
					$list[] = $kw;
				}
			}
		}

		$domain_url = (string) get_post_meta($site_id, '_swa_domain_url', true);
		$source = $domain_url ?: $gsc_site_url;
		if (0 === strpos($source, 'sc-domain:')) {
			$host = substr($source, 10);
		} else {
			$host = (string) wp_parse_url($source, PHP_URL_HOST);
		}

		if ('' !== $host) {
			$host = preg_replace('/^www\./i', '', strtolower($host));
			$root = explode('.', $host)[0] ?? '';
			if (strlen($root) >= 4) {
				$list[] = $root;
			}
		}

		return array_values(array_unique($list));
	}

	/**
	 * Classify Search Intent: navigational, transactional, commercial, informational.
	 */
	public static function classify_intent(string $query, array $brand_keywords = array()): string
	{
		$q = mb_strtolower(trim($query));

		foreach ($brand_keywords as $brand) {
			if ('' !== $brand && false !== mb_strpos($q, $brand)) {
				return 'navigational';
			}
		}

		$transactional_terms = array(
			'book',
			'book now',
			'booking',
			'buy',
			'price',
			'pricing',
			'cost',
			'ticket',
			'tickets',
			'rent',
			'rental',
			'hire',
			'charter',
			'reserve',
			'deal',
			'discount',
			'quote',
			'contact',
			'whatsapp',
			'zalo',
			'voucher',
			'combo',
			'đặt',
			'đặt tour',
			'đặt vé',
			'đặt chỗ',
			'mua',
			'giá',
			'vé',
			'thuê',
			'bảng giá',
			'báo giá',
			'tư vấn',
			'liên hệ',
			'khuyến mãi',
		);
		foreach ($transactional_terms as $term) {
			if (preg_match('/\b' . preg_quote($term, '/') . '\b/u', $q)) {
				return 'transactional';
			}
		}

		$commercial_terms = array(
			'best',
			'top',
			'review',
			'reviews',
			'compare',
			'vs',
			'private',
			'package',
			'packages',
			'itinerary',
			'schedule',
			'tour',
			'tours',
			'charter',
			'guide service',
			'tốt nhất',
			'so sánh',
			'đánh giá',
			'riêng tư',
			'trọn gói',
			'lịch trình',
			'tour riêng',
			'xe đưa đón',
		);
		foreach ($commercial_terms as $term) {
			if (preg_match('/\b' . preg_quote($term, '/') . '\b/u', $q)) {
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
	public static function get_query_buckets(array $row): array
	{
		$pos = (float) $row['curr_position'];
		$impr = (int) $row['curr_impressions'];
		$ctr = (float) $row['curr_ctr'];
		$curr_clicks = (int) $row['curr_clicks'];
		$prev_clicks = (int) $row['prev_clicks'];
		$clicks_delta = self::pct_change($curr_clicks, $prev_clicks);

		$buckets = array();
		if ($pos > 0 && $pos <= 3.0) {
			$buckets[] = 'top1_3';
		} elseif ($pos > 3.0 && $pos <= 10.0) {
			$buckets[] = 'top4_10';
		} elseif ($pos > 10.0 && $pos <= 20.0) {
			$buckets[] = 'top11_20';
		} elseif ($pos > 20.0 && $pos <= 50.0) {
			$buckets[] = 'top21_50';
		}

		if ($impr >= 100 && $ctr < 2.5) {
			$buckets[] = 'low_ctr';
		}

		if ($prev_clicks >= 5 && $clicks_delta <= -20.0) {
			$buckets[] = 'dropped';
		}

		return $buckets;
	}

	/**
	 * Check whether a URL path or label represents a BOFU / money page.
	 */
	public static function is_bofu_url(string $path, string $label = ''): bool
	{
		$norm_path = self::normalize_path($path);
		if (preg_match('#^/(blog|news|tin-tuc|cam-nang|guides?|articles?)/#i', $norm_path)) {
			return false;
		}
		$hay = mb_strtolower($norm_path . ' ' . $label);
		return (bool) preg_match(
			'/(tour|tours|package|packages|price|pricing|booking|book|rental|rent|charter|service|services|transfer|ticket|tickets|combo|voucher|dat-tour|bang-gia|thue-xe|dich-vu|ve-)/i',
			$hay
		);
	}

	/**
	 * Calculate conversion potential score for a landing page so BOFU/money pages rank first in Tab 04.
	 */
	public static function calculate_conversion_potential(array $row, array $url_queries = array()): float
	{
		$sessions   = (int) ($row['curr_sessions'] ?? 0);
		$clicks     = (int) ($row['curr_clicks'] ?? 0);
		$key_events = (int) ($row['curr_key_events'] ?? 0);
		$path       = self::normalize_path((string) ($row['path'] ?? $row['url'] ?? '/'));
		$label      = (string) ($row['label'] ?? '');

		$comm_score = 0.0;
		foreach ($url_queries as $uq) {
			$intent = (string) ($uq['intent'] ?? 'informational');
			if ('transactional' === $intent) {
				$comm_score += 3.0;
			} elseif ('commercial' === $intent) {
				$comm_score += 2.2;
			}
		}

		$bofu_mult = self::is_bofu_url($path, $label) ? 1.5 : 1.0;
		$zero_conv_boost = ($sessions >= 15 && 0 === $key_events && ($comm_score > 0 || $bofu_mult > 1.0)) ? 25.0 : 0.0;

		return round(($sessions * 1.2 + $clicks + $comm_score * 5.0 + $key_events * 8.0) * $bofu_mult + $zero_conv_boost, 2);
	}

	/**
	 * Calculate smart priority score based on Search Intent, Impressions, and Position proximity.
	 */
	public static function calculate_priority_score(string $intent, int $impressions, float $position): float
	{
		$intent_weights = array(
			'transactional' => 3.0,
			'commercial' => 2.2,
			'navigational' => 1.2,
			'informational' => 1.0,
		);
		$i_weight = $intent_weights[$intent] ?? 1.0;
		$pos_prox = $position > 0 ? max(0.3, min(2.0, 22.0 / max(3.0, $position))) : 0.5;
		return round(log10(max(10, $impressions)) * $i_weight * $pos_prox * 10, 1);
	}

	/**
	 * Auto-synthesize P1-P4 SEO Action Plan tasks from Landing Pages & Queries (deduplicated).
	 */
	public static function auto_generate_actions(int $site_id = 0, int $days = 28, float $crawl_budget_seconds = 15.0): int
	{
		$end_date = gmdate('Y-m-d', strtotime('-1 day'));
		$start_date = gmdate('Y-m-d', strtotime('-' . $days . ' days'));
		$prev_end = gmdate('Y-m-d', strtotime($start_date . ' -1 day'));
		$prev_start = gmdate('Y-m-d', strtotime($prev_end . ' -' . ($days - 1) . ' days'));

		$links = SWA_DB::get_links_performance($site_id, $start_date, $end_date, $prev_start, $prev_end);
		$queries = SWA_DB::get_site_queries($site_id, $days);

		// Build lookup map of existing actions by canonical dedup key, normalized query key, and URL-only fallback.
		$existing = SWA_DB::get_actions($site_id);
		$existing_map = array();
		$existing_url_map = array();
		$existing_dedup_map = array();
		foreach ($existing as $ex) {
			$dk = SWA_DB::get_action_dedup_key($ex);
			if (!isset($existing_dedup_map[$dk])) {
				$existing_dedup_map[$dk] = $ex;
			}
			$norm_u = '' !== $ex['target_url'] ? self::normalize_path($ex['target_url']) : '';
			$k = md5(strtolower($ex['priority'] . '|' . $norm_u . '|' . trim((string) $ex['target_query'])));
			$existing_map[$k] = $ex;
			if ('' !== $norm_u) {
				$is_cro_ex = false !== mb_strpos((string) ($ex['title'] ?? ''), '[CRO/SXO]');
				$uk = md5(strtolower(($is_cro_ex ? 'cro|' : '') . $ex['priority'] . '|' . $norm_u));
				if (!isset($existing_url_map[$uk])) {
					$existing_url_map[$uk] = $ex;
				}
			}
		}

		// Index links by normalized path for Keyword Mapping check.
		$links_by_path = array();
		foreach ( $links as $lk_row ) {
			$lp_path                   = self::normalize_path( (string) ( $lk_row['url'] ?? $lk_row['path'] ?? '/' ) );
			$links_by_path[ $lp_path ] = $lk_row;
		}

		// Index queries by normalized page path and build cannibalization map BEFORE processing links.
		$queries_by_path = array();
		$query_pages = array();
		foreach ($queries as &$qr_ref) {
			$qr_ref['priority_score'] = self::calculate_priority_score(
				(string) $qr_ref['intent'],
				(int) $qr_ref['curr_impressions'],
				(float) $qr_ref['curr_position']
			);
			$q_path = self::normalize_path((string) $qr_ref['page_url']);
			$queries_by_path[$q_path][] = $qr_ref;
			$query_pages[$qr_ref['query_hash']][] = $qr_ref;
		}
		unset($qr_ref);

		usort($queries, static fn($a, $b) => $b['priority_score'] <=> $a['priority_score']);

		// Prioritize BOFU / high-conversion-potential landing pages before allocating P1-P4 quotas.
		usort(
			$links,
			static function ($a, $b) use ($queries_by_path) {
				$pa = self::normalize_path((string) ($a['path'] ?? $a['url'] ?? '/'));
				$pb = self::normalize_path((string) ($b['path'] ?? $b['url'] ?? '/'));
				$sa = self::calculate_conversion_potential($a, $queries_by_path[$pa] ?? array());
				$sb = self::calculate_conversion_potential($b, $queries_by_path[$pb] ?? array());
				if ($sb !== $sa) {
					return $sb <=> $sa;
				}
				return ((int) ($b['curr_sessions'] ?? 0)) <=> ((int) ($a['curr_sessions'] ?? 0));
			}
		);

		if (function_exists('set_time_limit')) {
			@set_time_limit(300);
		}
		$created = 0;
		$crawl_cache = array();
		$gemini_calls = $crawl_budget_seconds <= 0.0 ? 99 : 0;
		$action_budget_start = microtime(true);
		$touched_ids = array();
		$add_action = static function (array $task, bool $match_by_url = false) use (&$created, &$existing_map, &$existing_url_map, &$existing_dedup_map, &$touched_ids, $site_id, $links_by_path, $queries_by_path, $query_pages, &$crawl_cache, &$gemini_calls, $action_budget_start, $crawl_budget_seconds): bool {
			$task['site_id'] = $task['site_id'] ?? $site_id;
			$norm_u = !empty($task['target_url']) ? self::normalize_path($task['target_url']) : '';
			$key = md5(strtolower($task['priority'] . '|' . $norm_u . '|' . trim((string) ($task['target_query'] ?? ''))));
			$is_cro_tk = false !== mb_strpos((string) ($task['title'] ?? ''), '[CRO/SXO]');
			$ukey = '' !== $norm_u ? md5(strtolower(($is_cro_tk ? 'cro|' : '') . $task['priority'] . '|' . $norm_u)) : '';
			$dkey = SWA_DB::get_action_dedup_key($task);

			$ex = $existing_dedup_map[$dkey]
				?? $existing_map[$key]
				?? (($match_by_url && '' !== $ukey && isset($existing_url_map[$ukey])) ? $existing_url_map[$ukey] : null);

			if ($ex) {
				// Refresh concrete diagnosis/solution for untouched 'todo' tasks, stale 'in_progress' tasks not yet crawl-verified, or Keyword Mapping mismatches.
				$force_kw_fix   = !empty($task['_force_kw_fix']);
				$ex_cause_str   = (string) ($ex['cause'] ?? '');
				$ex_sol_str     = (string) ($ex['solution'] ?? '');
				$out_of_sync    = (false !== mb_strpos($ex_cause_str, '[Đã xác minh]') && '' === trim($ex_sol_str))
					|| (false !== mb_strpos($ex_cause_str, 'FAQPage Schema') && false === mb_strpos($ex_sol_str, 'FAQPage'));
				$missing_rc_fix = ('in_progress' === $ex['status']) && ((0 !== strpos($ex_cause_str, 'Finding:')) || $out_of_sync);
				unset($task['_force_kw_fix']);
				if (('todo' === $ex['status'] || (($force_kw_fix || $missing_rc_fix) && !in_array($ex['status'], array('done', 'closed'), true))) && !empty($ex['id'])) {
					if (!empty($task['target_url'])) {
						$budget_exceeded = ($crawl_budget_seconds <= 0.0) || ((microtime(true) - $action_budget_start) >= $crawl_budget_seconds);
						if ($budget_exceeded) {
							$gemini_calls = 99;
						}
						if (!$budget_exceeded || isset($crawl_cache[self::normalize_path($task['target_url'])])) {
							$rc_res = self::verify_root_cause_with_crawl($site_id, $task, $links_by_path, $queries_by_path, $query_pages, $crawl_cache, $gemini_calls, $budget_exceeded);
							$task['cause'] = $rc_res['cause'];
							$task['solution'] = '' !== $rc_res['solution'] ? $rc_res['solution'] : (string) ($task['solution'] ?? '');
						}
					}
					$task['id'] = (int) $ex['id'];
					$task['site_id'] = (int) ($ex['site_id'] ?? $site_id);
					$task['status'] = $ex['status'];
					$task['baseline_json'] = !empty($ex['baseline_json']) ? $ex['baseline_json'] : ($task['baseline_json'] ?? '');
					SWA_DB::save_action($task);
					$touched_ids[(int) $ex['id']] = true;
				}
				return false;
			}
			unset($task['_force_kw_fix']);

			if (!empty($task['target_url'])) {
				$budget_exceeded = ($crawl_budget_seconds <= 0.0) || ((microtime(true) - $action_budget_start) >= $crawl_budget_seconds);
				if ($budget_exceeded) {
					$gemini_calls = 99;
				}
				$rc_res = self::verify_root_cause_with_crawl($site_id, $task, $links_by_path, $queries_by_path, $query_pages, $crawl_cache, $gemini_calls, $budget_exceeded);
				$task['cause'] = $rc_res['cause'];
				$task['solution'] = '' !== $rc_res['solution'] ? $rc_res['solution'] : (string) ($task['solution'] ?? '');
			}

			$stub = array('status' => 'done', 'id' => 0, 'site_id' => $task['site_id'], 'baseline_json' => '');
			$existing_map[$key] = $stub;
			$existing_dedup_map[$dkey] = $stub;
			if ($match_by_url && '' !== $ukey) {
				$existing_url_map[$ukey] = $stub;
			}
			$task['status'] = 'todo';
			SWA_DB::save_action($task);
			$created++;
			return true;
		};

		$counts = array(
			'p1_declining' => 0,
			'p1_bofu_conv' => 0,
			'p2_ctr' => 0,
			'p2_conv' => 0,
			'p2_page2' => 0,
			'p3_cannibal' => 0,
			'p3_top10' => 0,
			'p3_growth' => 0,
			'p3_gap' => 0,
			'p4_noperf' => 0,
			'p2_outdated' => 0,
			'p3_missing_faq' => 0,
		);

		foreach ($links as $row) {
			$cls = SWA_Sync::classify_url($row);
			$clicks = (int) $row['curr_clicks'];
			$prev_clicks = (int) $row['prev_clicks'];
			$impr = (int) $row['curr_impressions'];
			$pos = round((float) $row['curr_position'], 1);
			$sessions = (int) $row['curr_sessions'];
			$prev_sess = (int) $row['prev_sessions'];
			$engaged = (int) $row['curr_engaged_sessions'];
			$key_events = (int) $row['curr_key_events'];
			$ctr = $impr > 0 ? round(($clicks / $impr) * 100, 2) : 0.0;
			$eng_rate = $sessions > 0 ? round(($engaged / $sessions) * 100, 1) : 0.0;
			$clicks_delta = self::pct_change($clicks, $prev_clicks);
			$sess_delta = self::pct_change($sessions, $prev_sess);

			$baseline = wp_json_encode(
				array(
					'scope'          => 'url',
					'url_clicks'     => $clicks,
					'url_position'   => $pos,
					'url_sessions'   => $sessions,
					'url_key_events' => $key_events,
				)
			);

			$link_path = self::normalize_path((string) $row['path']);
			if (self::is_non_seo_or_noindex_path($link_path, (string) ($row['url'] ?? ''), $crawl_cache)) {
				continue;
			}
			$url_queries = $queries_by_path[$link_path] ?? array();

			// P1: Critical - Trang mất traffic nghiêm trọng (tự động chỉ đích danh từ khóa tụt).
			if ('C' === $cls['code'] && $counts['p1_declining'] < 5) {
				$dropped_q = array_filter(
					$url_queries,
					static fn($q) => ((int) $q['prev_clicks'] - (int) $q['curr_clicks']) > 0 || ((float) $q['curr_position'] - (float) $q['prev_position']) >= 1.5
				);
				usort(
					$dropped_q,
					static fn($a, $b) => ((int) $b['prev_clicks'] - (int) $b['curr_clicks']) <=> ((int) $a['prev_clicks'] - (int) $a['curr_clicks'])
				);
				$top_dropped = array_slice($dropped_q, 0, 3);
				$dropped_details = array();
				$dropped_names = array();
				foreach ($top_dropped as $dq) {
					$diff_c = (int) $dq['curr_clicks'] - (int) $dq['prev_clicks'];
					$p_pos = round((float) $dq['prev_position'], 1);
					$c_pos = round((float) $dq['curr_position'], 1);
					$dropped_names[] = $dq['query'];
					$dropped_details[] = "'{$dq['query']}' ({$diff_c} clicks, Pos {$p_pos} → {$c_pos})";
				}

				$q_summary = !empty($dropped_details) ? ' Từ khóa giảm mạnh: ' . implode('; ', $dropped_details) . '.' : '';
				$kw_action = !empty($dropped_names)
					? 'Mở bài viết này trong WordPress, đưa chính xác các từ khóa đang tụt (' . implode(', ', $dropped_names) . ') vào thẻ H2 và 100 chữ đầu tiên; cập nhật giá/lịch trình mới nhất, thêm 2–3 Internal Link từ bài liên quan và bấm Request Indexing.'
					: 'Mở bài viết này trong WordPress, kiểm tra lại thẻ Title/H1, cập nhật nội dung & hình ảnh mới nhất rồi bấm Request Indexing trong GSC.';
				$prev_impr = (int) $row['prev_impressions'];
				$cause_auto = ($prev_impr > 0 && $impr < $prev_impr * 0.7)
					? 'Lượng hiển thị (Impressions) giảm sâu — dấu hiệu rớt hạng trên diện rộng hoặc thay đổi nhu cầu tìm kiếm.'
					: 'Tụt hạng ở nhóm từ khóa mang lại click chính hoặc mất CTR trên SERP.';

				if (
					$add_action(
						array(
							'site_id' => (int) $row['site_id'],
							'priority' => 'P1',
							'title' => 'Suy giảm traffic nghiêm trọng: ' . $row['path'],
							'evidence' => "Clicks: {$prev_clicks} → {$clicks} ({$clicks_delta}%), Org. Sessions: {$prev_sess} → {$sessions} ({$sess_delta}%), Pos: {$pos}.{$q_summary}",
							'target_url' => $row['url'],
							'target_query' => implode(', ', $dropped_names),
							'cause' => $cause_auto,
							'solution' => $kw_action,
							'expected_kpi' => 'Phục hồi tối thiểu 80% lượng Clicks & Organic Sessions kỳ trước trong 14–28 ngày.',
							'measurement_method' => 'So sánh Clicks, Position và Organic Sessions tại cột Before → Nay sau 14 và 28 ngày kể từ ngày tối ưu.',
							'baseline_json' => $baseline,
						),
						true
					)
				) {
					$counts['p1_declining']++;
				}
			}

			// P2: High - Nhóm B (Impr cao, CTR thấp) hoặc Nhóm D (Traffic kém chất lượng / không chuyển đổi).
			if ('B' === $cls['code'] && $counts['p2_ctr'] < 4) {
				$impr_q = $url_queries;
				usort($impr_q, static fn($a, $b) => (int) $b['curr_impressions'] <=> (int) $a['curr_impressions']);
				$top_impr_q = array_slice($impr_q, 0, 2);
				$main_kw = $top_impr_q[0]['query'] ?? '';
				$kw_hint = !empty($top_impr_q)
					? ' Từ khóa nhiều hiển thị nhất: ' . implode(', ', array_map(static fn($x) => "'{$x['query']}' ({$x['curr_impressions']} impr, Pos " . round((float) $x['curr_position'], 1) . ')', $top_impr_q)) . '.'
					: '';
				$title_suggestion = '' !== $main_kw
					? "Đặt '{$main_kw}' ở đầu thẻ SEO Title, thêm con số/lợi ích (VD: 'Giá Tốt 2026', 'Đón Tận Nơi', 'Review Thực Tế') vào Title & Meta Description, đồng thời bật FAQ Schema."
					: 'Đặt từ khóa chính ở đầu thẻ SEO Title, thêm lợi ích/USP (giá tốt, hủy miễn phí, đón tận nơi) vào Meta Description và bật FAQ Schema.';

				if (
					$add_action(
						array(
							'site_id' => (int) $row['site_id'],
							'priority' => 'P2',
							'title' => 'Impressions cao nhưng CTR thấp: ' . $row['path'],
							'evidence' => "Impressions: {$impr}, CTR: {$ctr}%, Vị trí TB: {$pos}, Clicks: {$clicks}.{$kw_hint}",
							'target_url' => $row['url'],
							'target_query' => $main_kw,
							'cause' => 'Title và Meta Description chưa đủ nổi bật hoặc chưa khớp đúng từ khóa người dùng đang tìm kiếm nhiều nhất.',
							'solution' => $title_suggestion,
							'expected_kpi' => 'Tăng CTR lên >= 3.0% và đẩy vị trí trung bình vào Top 8.',
							'measurement_method' => 'Theo dõi CTR, Clicks và Average Position của URL trong Tab 02 sau 14–28 ngày.',
							'baseline_json' => $baseline,
						),
						true
					)
				) {
					$counts['p2_ctr']++;
				}
			}

			// Conversion-First SXO/CRO Audit (runs independently of Group B CTR check so BOFU pages with low CTR + 0 conversions are still caught).
			$has_comm     = false;
			$comm_terms_q = array();
			foreach ($url_queries as $uq) {
				if (in_array($uq['intent'], array('transactional', 'commercial'), true)) {
					$has_comm       = true;
					$comm_terms_q[] = $uq['query'];
				}
			}
			$is_bofu_page = self::is_bofu_url($link_path, (string) ($row['label'] ?? ''));
			$is_utility   = (bool) preg_match('#^/(contact|lien-he|about|gioi-thieu|privacy|chinh-sach|terms|dieu-khoan|cart|checkout|my-account)/?$#i', $link_path);

			$is_p1_bofu_zero = !$is_utility && $counts['p1_bofu_conv'] < 3 && $sessions >= 30 && 0 === $key_events && ($has_comm || $is_bofu_page);
			$is_p2_conv_gap  = !$is_p1_bofu_zero && !$is_utility && $counts['p2_conv'] < 4 && ('D' === $cls['code'] || ($sessions >= 15 && 0 === $key_events && ($has_comm || $is_bofu_page)));

			if ($is_p1_bofu_zero || $is_p2_conv_gap) {
					$budget_ok = ($crawl_budget_seconds > 0.0) && ((microtime(true) - $action_budget_start) < $crawl_budget_seconds);
					if (!isset($crawl_cache[$link_path]) && !empty($row['url']) && $budget_ok) {
						$crawl_cache[$link_path] = self::crawl_url_diagnostics((string) $row['url'], (string) ($row['primary_keyword'] ?? ''));
					}
					$cro_crawl = $crawl_cache[$link_path] ?? array();
					$cro_gaps  = array();
					$cro_fixes = array();

					if (empty($cro_crawl['has_above_fold_cta'])) {
						$cro_gaps[]  = 'Thiếu CTA/Đặt dịch vụ ở màn hình đầu tiên (Above-the-fold)';
						$cro_fixes[] = 'Đưa nút CTA chính (Đặt Tour / Nhận Báo Giá) + tóm tắt giá/ưu đãi lên ngay màn hình đầu tiên, rút gọn mở bài <= 3 dòng';
					}
					if (empty($cro_crawl['has_whatsapp_or_chat']) && empty($cro_crawl['has_booking_form'])) {
						$cro_gaps[]  = 'Không thấy Form đặt dịch vụ hoặc nút Chat nhanh (WhatsApp/Zalo/Tel)';
						$cro_fixes[] = 'Chèn nút Chat WhatsApp/Zalo nổi (sticky trên mobile) và Form hỏi tour/báo giá 3 trường ngay sau phần tổng quan';
					}
					if (($has_comm || $is_bofu_page) && empty($cro_crawl['has_pricing_info'])) {
						$cro_gaps[]  = 'Thiếu bảng giá/khoảng giá minh bạch cho khách sẵn sàng mua';
						$cro_fixes[] = 'Bổ sung khối Bảng giá rõ ràng (giá từ..., bao gồm/không bao gồm, chính sách hủy miễn phí)';
					}
					if (empty($cro_crawl['has_trust_signals'])) {
						$cro_gaps[]  = 'Thiếu tín hiệu tin cậy (Review/Rating/Cam kết hoàn tiền)';
						$cro_fixes[] = 'Thêm thanh Trust Bar (TripAdvisor/Google Review, số khách đã phục vụ, cam kết hỗ trợ 24/7)';
					}

					$gap_note = !empty($cro_gaps)
						? ' Điểm nghẽn CRO/SXO: ' . implode('; ', $cro_gaps) . '.'
						: '';
					$comm_note = !empty($comm_terms_q)
						? ' Query chuyển đổi cao: ' . implode(', ', array_slice($comm_terms_q, 0, 3)) . '.'
						: '';

					if (!empty($cro_fixes)) {
						$conv_solution = implode('. ', $cro_fixes) . '.';
					} elseif ($has_comm || $is_bofu_page) {
						$conv_solution = 'Trang đã có CTA/giá/trust cơ bản ở Hero nhưng vẫn 0 chuyển đổi: kiểm tra lại gắn sự kiện chuyển đổi GA4 (Key Events) cho form/nút đặt, giảm ma sát đặt tour (hiển thị widget đặt tour/giữ chỗ hoặc chat nổi thay vì chỉ cuộn xuống form cuối trang), và kiểm tra hiển thị Above-the-fold trên mobile.';
					} else {
						$conv_solution = 'Trang đang đón khách tìm hiểu thông tin (Informational) nên thoát nhanh: chèn ngay khối "Tour gợi ý liên quan" + nút tư vấn WhatsApp ở sau đoạn 1 và giữa bài để dẫn khách sang trang đặt dịch vụ.';
					}

					$conv_prio  = $is_p1_bofu_zero ? 'P1' : 'P2';
					$conv_title = $is_p1_bofu_zero
						? '[CRO/SXO] Trang BOFU nhiều traffic nhưng 0 chuyển đổi: ' . $row['path']
						: '[CRO/SXO] Tối ưu chuyển đổi & SXO cho trang: ' . $row['path'];
					$conv_cause = !empty($cro_gaps)
						? implode('; ', $cro_gaps) . '.'
						: (($has_comm || $is_bofu_page)
							? 'Hero đã có CTA/giá cơ bản nhưng chưa ghi nhận Key Event (0 chuyển đổi) — cần kiểm tra tracking GA4, ma sát form đặt tour và trải nghiệm mobile Above-the-fold.'
							: 'Khách tìm thông tin đọc xong rồi thoát vì thiếu khối điều hướng sang tour/dịch vụ liên quan.');

					if (
						$add_action(
							array(
								'site_id' => (int) $row['site_id'],
								'priority' => $conv_prio,
								'title' => $conv_title,
								'evidence' => "Org. Sessions: {$sessions}, Engagement Rate: {$eng_rate}%, Key Events: {$key_events}.{$comm_note}{$gap_note}",
								'target_url' => $row['url'],
								'target_query' => implode(', ', array_slice($comm_terms_q, 0, 2)),
								'cause' => $conv_cause,
								'solution' => $conv_solution,
								'expected_kpi' => $is_p1_bofu_zero
									? 'Phát sinh Key Events (WhatsApp/Form/Booking) >= 2% số phiên và nâng Engagement Rate >= 50%.'
									: 'Nâng Engagement Rate >= 45% và phát sinh Key Events từ trang này.',
								'measurement_method' => 'Theo dõi Key Events, Engagement Rate & sự kiện WhatsApp/Form trên Tab 04 & Tab 06 sau 14–28 ngày.',
								'baseline_json' => $baseline,
							),
							true
						)
					) {
						if ($is_p1_bofu_zero) {
							$counts['p1_bofu_conv']++;
						} else {
							$counts['p2_conv']++;
						}
					}
				}

			// P3: Traffic Growth (Nhóm A) - Mở rộng Topic Cluster.
			if ('A' === $cls['code'] && $counts['p3_growth'] < 3) {
				if (
					$add_action(
						array(
							'site_id' => (int) $row['site_id'],
							'priority' => 'P3',
							'title' => 'Mở rộng Topic Cluster cho trang đang tăng trưởng: ' . $row['path'],
							'evidence' => "Clicks: {$prev_clicks} → {$clicks} (+{$clicks_delta}%), Org. Sessions: {$prev_sess} → {$sessions} (+{$sess_delta}%).",
							'target_url' => $row['url'],
							'target_query' => '',
							'cause' => 'Trang đang được Google đánh giá cao và tăng trưởng đều — cơ hội nhân rộng chủ đề.',
							'solution' => 'Viết thêm 2–3 bài viết vệ tinh xoay quanh chủ đề này và đặt Internal Link trỏ về trang đích để củng cố Topic Cluster.',
							'expected_kpi' => 'Duy trì đà tăng trưởng >= 20% và mở rộng thêm từ khóa Top 10.',
							'measurement_method' => 'Theo dõi tổng lượng Clicks & số từ khóa mới của cụm chủ đề trong Tab 02 & Tab 03 sau 28 ngày.',
							'baseline_json' => $baseline,
						)
					)
				) {
					$counts['p3_growth']++;
				}
			}

			// P4: Low - Nhóm E (Chưa có hiệu suất / Mở rộng Topical Authority).
			if ('E' === $cls['code'] && $counts['p4_noperf'] < 3) {
				if (
					$add_action(
						array(
							'site_id' => (int) $row['site_id'],
							'priority' => 'P4',
							'title' => 'Mở rộng nội dung & độ phủ từ khóa cho trang hiệu suất thấp: ' . $row['path'],
							'evidence' => "Impressions: {$impr}, Clicks: {$clicks}, Org. Sessions: {$sessions}.",
							'target_url' => $row['url'],
							'target_query' => '',
							'cause' => 'Trang mới, thiếu liên kết nội bộ (Internal Link) hoặc chủ đề chưa đủ chiều sâu (Topical Authority).',
							'solution' => 'Bổ sung bài viết vệ tinh trong Content Cluster trỏ internal link về trang này; mở rộng nội dung giải đáp câu hỏi người dùng.',
							'expected_kpi' => 'Đạt >= 200 Impressions/tháng và bắt đầu có thứ hạng Top 20.',
							'measurement_method' => 'Kiểm tra Impressions và số lượng Query mới phát sinh trong Tab 03 sau 28–60 ngày.',
							'baseline_json' => $baseline,
						)
					)
				) {
					$counts['p4_noperf']++;
				}
			}
		}

		// P2 (Outdated Year) & P3 (Missing FAQ / FAQPage Schema) on top-impression landing pages.
		$links_by_impr = $links;
		usort($links_by_impr, static fn($a, $b) => ((int) ($b['curr_impressions'] ?? 0)) <=> ((int) ($a['curr_impressions'] ?? 0)));
		$curr_year       = (int) gmdate('Y');
		$freshness_budget = 12;
		foreach ($links_by_impr as $row) {
			if ($counts['p2_outdated'] >= 4 && $counts['p3_missing_faq'] >= 4) {
				break;
			}
			$impr = (int) ($row['curr_impressions'] ?? 0);
			if ($impr < 100) {
				break;
			}
			$row_url  = (string) ($row['url'] ?? '');
			$row_path = self::normalize_path((string) ($row['path'] ?? $row_url));
			if ('' === $row_url || preg_match('#^/(contact|lien-he|about|gioi-thieu|privacy|chinh-sach|terms|dieu-khoan|cart|checkout|my-account)/?$#i', $row_path)) {
				continue;
			}
			if (!isset($crawl_cache[$row_path])) {
				$budget_ok = ($crawl_budget_seconds > 0.0) && ((microtime(true) - $action_budget_start) < $crawl_budget_seconds);
				if ($freshness_budget <= 0 || !$budget_ok) {
					continue;
				}
				--$freshness_budget;
				$crawl_cache[$row_path] = self::crawl_url_diagnostics($row_url, (string) ($row['primary_keyword'] ?? ''));
			}
			$crawl_res = $crawl_cache[$row_path];
			if (($crawl_res['http_status'] ?? 0) >= 400 || 0 === ($crawl_res['http_status'] ?? 0)) {
				continue;
			}

			$clicks     = (int) ($row['curr_clicks'] ?? 0);
			$pos        = round((float) ($row['curr_position'] ?? 0), 1);
			$sessions   = (int) ($row['curr_sessions'] ?? 0);
			$key_events = (int) ($row['curr_key_events'] ?? 0);
			$ctr        = $impr > 0 ? round(($clicks / $impr) * 100, 2) : 0.0;
			$baseline   = wp_json_encode(
				array(
					'scope'          => 'url',
					'url_clicks'     => $clicks,
					'url_position'   => $pos,
					'url_sessions'   => $sessions,
					'url_key_events' => $key_events,
				)
			);

			if (!empty($crawl_res['is_outdated_year']) && $counts['p2_outdated'] < 4) {
				$old_yrs_str = implode(', ', (array) ($crawl_res['outdated_years'] ?? array()));
				if (
					$add_action(
						array(
							'site_id'            => (int) $row['site_id'],
							'priority'           => 'P2',
							'title'              => "Cập nhật nội dung năm cũ ({$old_yrs_str} → {$curr_year}): " . $row['path'],
							'evidence'           => "Impressions: {$impr}, Clicks: {$clicks}, CTR: {$ctr}%, Pos: {$pos}. Title/Meta/Heading đang chứa năm {$old_yrs_str} và chưa có năm {$curr_year}.",
							'target_url'         => $row_url,
							'target_query'       => '',
							'cause'              => "Nội dung/Title vẫn hiển thị năm cũ ({$old_yrs_str}) trong khi hiện tại là {$curr_year}, làm giảm độ tin cậy và tỷ lệ click trên SERP.",
							'solution'           => "Cập nhật năm {$curr_year} trong SEO Title, Meta Description, Heading H1/H2 và rà soát lại giá vé/lịch trình thực tế năm {$curr_year}.",
							'expected_kpi'       => "Làm mới tín hiệu Freshness năm {$curr_year}, cải thiện CTR và giữ vững thứ hạng.",
							'measurement_method' => 'Kiểm tra lại CTR, Clicks & Position của URL trong Tab 01/02 sau 14–28 ngày.',
							'baseline_json'      => $baseline,
						),
						true
					)
				) {
					$counts['p2_outdated']++;
				}
			}

			if (!empty($crawl_res['missing_faq']) && $counts['p3_missing_faq'] < 4) {
				$faq_status = (!$crawl_res['has_faq_section'] && !$crawl_res['has_faq_schema'])
					? 'Thiếu cả mục FAQ hiển thị (H2/H3) lẫn FAQPage Schema'
					: (!$crawl_res['has_faq_schema'] ? 'Có mục Hỏi-Đáp nhưng thiếu FAQPage Schema JSON-LD' : 'Có Schema nhưng thiếu mục FAQ hiển thị trên trang');
				if (
					$add_action(
						array(
							'site_id'            => (int) $row['site_id'],
							'priority'           => 'P3',
							'title'              => 'Bổ sung mục FAQ & FAQPage Schema: ' . $row['path'],
							'evidence'           => "Impressions: {$impr}, Clicks: {$clicks}, Pos: {$pos}. {$faq_status}.",
							'target_url'         => $row_url,
							'target_query'       => '',
							'cause'              => "{$faq_status}, làm giảm cơ hội hiển thị Rich Snippets và trích dẫn trên AI Search.",
							'solution'           => 'Thêm 3–5 câu hỏi thường gặp (H2/H3 có dấu ?) sát nhu cầu người dùng và bật FAQPage Schema (Rank Math / JSON-LD).',
							'expected_kpi'       => 'Bổ sung đủ FAQ hiển thị + FAQPage Schema hợp lệ, hỗ trợ tăng CTR và AI Visibility.',
							'measurement_method' => 'Kiểm tra lại Rich Results / CTR & Clicks của URL sau 14–28 ngày.',
							'baseline_json'      => $baseline,
						),
						true
					)
				) {
					$counts['p3_missing_faq']++;
				}
			}
		}

		// Sort queries by smart priority score (already computed above).
		usort($queries, static fn($a, $b) => $b['priority_score'] <=> $a['priority_score']);

		foreach ($queries as $qr) {
			$q_norm_p    = self::normalize_path((string) $qr['page_url']);
			if (self::is_non_seo_or_noindex_path($q_norm_p, (string) ($qr['page_url'] ?? ''), $crawl_cache)) {
				continue;
			}
			$buckets = self::get_query_buckets($qr);
			$impr = (int) $qr['curr_impressions'];
			$clicks = (int) $qr['curr_clicks'];
			$pos = round((float) $qr['curr_position'], 1);
			$score = $qr['priority_score'];
			$is_cannibal = isset($query_pages[$qr['query_hash']]) && count($query_pages[$qr['query_hash']]) >= 2;
			$q_link_row  = $links_by_path[$q_norm_p] ?? array();
			$baseline    = wp_json_encode(
				array(
					'scope'          => 'query',
					'query_position' => $pos,
					'query_clicks'   => $clicks,
					'url_sessions'   => (int) ($q_link_row['curr_sessions'] ?? 0),
					'url_key_events' => (int) ($q_link_row['curr_key_events'] ?? 0),
				)
			);

			// P2: Từ khóa vị trí 11-20 (chỉ đề xuất tối ưu khi đã xác định đúng Focus Keyword, Search Intent & URL).
			if ( in_array( 'top11_20', $buckets, true ) && $impr >= 50 && $counts['p2_page2'] < 4 ) {
				$km = self::evaluate_keyword_mapping(
					(string) $qr['query'],
					(string) $qr['page_url'],
					$links_by_path,
					$query_pages[ $qr['query_hash'] ] ?? array()
				);

				if ( $km['aligned'] && 'wp_admin' === $km['kw_source'] ) {
					$task_payload = array(
						'site_id'            => (int) $qr['site_id'],
						'priority'           => 'P2',
						'title'              => "Đẩy từ khóa Trang 2 lên Top 10: '{$qr['query']}'",
						'evidence'           => "Điểm ưu tiên: {$score} · Vị trí TB: {$pos}, Impressions: {$impr}, Clicks: {$clicks}. Focus KW (WP-Admin): {$km['primary_keyword']} | Intent: {$km['query_intent']}.",
						'target_url'         => $qr['page_url'],
						'target_query'       => $qr['query'],
						'cause'              => 'Đã xác minh đúng Focus Keyword & Search Intent, nhưng nội dung cần bổ sung ngữ cảnh (semantic) hoặc internal link để vào Top 10.',
						'solution'           => 'Cập nhật thêm section chuyên sâu chứa từ khóa mục tiêu, tối ưu Heading H2/H3 và trỏ thêm 3–5 internal link từ các bài liên quan.',
						'expected_kpi'       => 'Đẩy vị trí từ khóa từ ' . $pos . ' vào Top 1–10 trong 28 ngày.',
						'measurement_method' => 'Kiểm tra Position & Clicks của từ khóa trong Tab 02 sau 14 và 28 ngày.',
						'baseline_json'      => $baseline,
					);
				} elseif ( ! $km['aligned'] ) {
					$pillar_hint  = '' !== $km['recommended_url'] ? $km['recommended_url'] : 'trang trụ cột đúng chủ đề';
					$task_payload = array(
						'site_id'            => (int) $qr['site_id'],
						'priority'           => 'P2',
						'title'              => "[Keyword Mapping] Lệch Focus Keyword / Intent: '{$qr['query']}' trên {$km['page_path']}",
						'evidence'           => "Vị trí TB: {$pos}, Impressions: {$impr}, Clicks: {$clicks}. Từ khóa chính của trang: '{$km['primary_keyword']}' | {$km['reason']}.",
						'target_url'         => $qr['page_url'],
						'target_query'       => $qr['query'],
						'cause'              => "GSC Query '{$qr['query']}' chỉ là hành vi tìm kiếm thực tế, không phải từ khóa mục tiêu của {$km['page_path']} ({$km['reason']}).",
						'solution'           => "KHÔNG tối ưu '{$qr['query']}' làm từ khóa chính của trang này. Giữ đúng chủ đề '{$km['primary_keyword']}' và đặt Internal Link với anchor '{$qr['query']}' trỏ về {$pillar_hint}.",
						'expected_kpi'       => "Google xếp hạng đúng trang trụ cột ({$pillar_hint}) cho query '{$qr['query']}'.",
						'measurement_method' => 'Kiểm tra URL xếp hạng cho query trong Tab 02 sau 14–28 ngày.',
						'baseline_json'      => $baseline,
						'_force_kw_fix'      => true,
					);
				} else {
					$task_payload = array(
						'site_id'            => (int) $qr['site_id'],
						'priority'           => 'P2',
						'title'              => "[Xác minh Keyword Mapping] Kiểm tra từ khóa mục tiêu cho {$km['page_path']}",
						'evidence'           => "GSC ghi nhận query '{$qr['query']}' (Pos {$pos}, {$impr} impr) nhưng URL chưa đồng bộ Focus Keyword từ WP-Admin.",
						'target_url'         => $qr['page_url'],
						'target_query'       => $qr['query'],
						'cause'              => 'GSC Query chỉ phản ánh tìm kiếm thực tế, chưa thể kết luận là từ khóa mục tiêu chính trước khi đối chiếu Focus Keyword trong WP-Admin.',
						'solution'           => 'Kiểm tra cấu hình WP-Admin Username / Application Password của Domain (SEO Analytics → Websites) rồi bấm Sync Now để tự động lấy Focus Keyword từ Rank Math / Yoast trước khi sửa nội dung.',
						'expected_kpi'       => 'Xác định chính xác Focus Keyword & Search Intent cho URL.',
						'measurement_method' => 'Sau khi có Focus Keyword, bấm Sync Now để hệ thống sinh đề xuất tối ưu chính xác.',
						'baseline_json'      => $baseline,
						'_force_kw_fix'      => true,
					);
				}

				if ( $add_action( $task_payload ) ) {
					$counts['p2_page2']++;
				}
			}

			// P3: Medium - Xung đột từ khóa (Cannibalization) — chỉ đích danh URL chính & URL phụ gây nhiễu.
			if ($is_cannibal && $counts['p3_cannibal'] < 4) {
				$competing = $query_pages[$qr['query_hash']];
				usort(
					$competing,
					static function ($a, $b) {
						if ((int) $b['curr_clicks'] !== (int) $a['curr_clicks']) {
							return (int) $b['curr_clicks'] <=> (int) $a['curr_clicks'];
						}
						return (float) $a['curr_position'] <=> (float) $b['curr_position'];
					}
				);
				$winner = $competing[0];
				$losers = array_slice($competing, 1);
				$winner_path = self::normalize_path((string) $winner['page_url']);
				$loser_paths = array_map(static fn($l) => self::normalize_path((string) $l['page_url']) . ' (Pos ' . round((float) $l['curr_position'], 1) . ')', $losers);
				$cnt = count($competing);

				if (
					$add_action(
						array(
							'site_id' => (int) $qr['site_id'],
							'priority' => 'P3',
							'title' => "Xử lý xung đột từ khóa: '{$qr['query']}'",
							'evidence' => "Điểm ưu tiên: {$score} · {$cnt} URL cạnh tranh. Trang mạnh nhất: {$winner_path} (Pos " . round((float) $winner['curr_position'], 1) . ", {$winner['curr_clicks']} clicks) vs Trang phụ: " . implode(', ', $loser_paths) . '.',
							'target_url' => $winner['page_url'],
							'target_query' => $qr['query'],
							'cause' => 'Nhiều trang trùng lặp Search Intent khiến Google phân tán sức mạnh xếp hạng.',
							'solution' => "Giữ '{$winner_path}' làm trang chính. Mở các trang phụ (" . implode(', ', $loser_paths) . "), chèn Internal Link dùng anchor text '{$qr['query']}' trỏ về '{$winner_path}' và bỏ từ khóa này khỏi H1/Title của trang phụ.",
							'expected_kpi' => "Tập trung toàn bộ thứ hạng về '{$winner_path}' và đẩy vào Top 3–5.",
							'measurement_method' => 'Kiểm tra cảnh báo Trùng từ khóa tại Tab 03 & Tab 04 sau 28 ngày.',
							'baseline_json' => $baseline,
						)
					)
				) {
					$counts['p3_cannibal']++;
				}
			}

			// P3: Top 4-10 đẩy lên Top 3 (chỉ đề xuất khi đã xác minh đúng Focus Keyword & Intent).
			if (in_array('top4_10', $buckets, true) && $impr >= 50 && $counts['p3_top10'] < 4) {
				$km_top10 = self::evaluate_keyword_mapping(
					(string) $qr['query'],
					(string) $qr['page_url'],
					$links_by_path,
					$query_pages[$qr['query_hash']] ?? array()
				);
				if ($km_top10['aligned'] && 'wp_admin' === $km_top10['kw_source']) {
					if (
						$add_action(
							array(
								'site_id' => (int) $qr['site_id'],
								'priority' => 'P3',
								'title' => "Mở rộng Content Cluster & đẩy Top 3: '{$qr['query']}'",
								'evidence' => "Điểm ưu tiên: {$score} · Vị trí TB: {$pos} (Top 4–10), Impressions: {$impr}, Clicks: {$clicks}. Khớp Focus KW: {$km_top10['primary_keyword']}.",
								'target_url' => $qr['page_url'],
								'target_query' => $qr['query'],
								'cause' => 'Đã khớp Focus Keyword & Search Intent trên trang 1, cần củng cố Content Cluster và trải nghiệm UX để bứt phá lên Top 1–3.',
								'solution' => 'Cập nhật nội dung mới nhất (năm/giá/lịch trình), tối ưu tốc độ/UX trên mobile và thêm liên kết từ cụm chủ đề liên quan.',
								'expected_kpi' => 'Đẩy vị trí lên Top 1–3 và tăng tối thiểu 25% Clicks.',
								'measurement_method' => 'So sánh Position & Clicks của từ khóa trong Tab 02 & Tab 04.',
								'baseline_json' => $baseline,
							)
						)
					) {
						$counts['p3_top10']++;
					}
				}
			}

			// P3: Content Gap (Query >= 50 impressions nhưng ranking > 20 hoặc trỏ về trang chủ /, và chưa có URL nào sở hữu Focus Keyword này).
			$q_path = self::normalize_path((string) $qr['page_url']);
			if ($impr >= 50 && ($pos > 20.0 || ('/' === $q_path && 'navigational' !== $qr['intent'] && $pos > 10.0)) && $counts['p3_gap'] < 4) {
				$km_gap = self::evaluate_keyword_mapping((string) $qr['query'], (string) $qr['page_url'], $links_by_path);
				$already_has_owner = '' !== $km_gap['recommended_url'] && !empty($links_by_path[self::normalize_path($km_gap['recommended_url'])]['primary_keyword']);
				if (!$already_has_owner) {
					if (
						$add_action(
							array(
								'site_id' => (int) $qr['site_id'],
								'priority' => 'P3',
								'title' => "Bổ sung bài viết chuyên biệt (Content Gap): '{$qr['query']}'",
								'evidence' => "Điểm ưu tiên: {$score} · Impressions: {$impr}, Vị trí TB: {$pos} trên URL {$q_path}.",
								'target_url' => $qr['page_url'],
								'target_query' => $qr['query'],
								'cause' => 'Website chưa có trang landing page sở hữu Focus Keyword & đáp ứng đúng Search Intent của từ khóa này nên Google xếp hạng sâu hoặc trỏ về trang chung.',
								'solution' => 'Xây dựng bài viết / landing page mới chuyên sâu cho từ khóa này và liên kết nội bộ từ trang chủ hoặc bài liên quan.',
								'expected_kpi' => 'URL mới được index và lọt Top 10–15 trong 28–45 ngày.',
								'measurement_method' => 'Kiểm tra URL mới xuất hiện cho query này trong Tab 02 & Tab 03 sau 28 ngày.',
								'baseline_json' => $baseline,
							)
						)
					) {
						$counts['p3_gap']++;
					}
				}
			}
		}

		// Backfill Root-Cause-to-Solution alignment for any existing todo/in_progress tasks not touched in the main quota loops.
		$backfill_count = 0;
		foreach ($existing as $ex_row) {
			if ($backfill_count >= 15) {
				break;
			}
			$ex_id = (int) ($ex_row['id'] ?? 0);
			$ex_st = (string) ($ex_row['status'] ?? '');
			$ex_url = trim((string) ($ex_row['target_url'] ?? ''));
			$ex_title = (string) ($ex_row['title'] ?? '');
			if ($ex_id <= 0 || in_array($ex_st, array('done', 'closed'), true) || '' === $ex_url || isset($touched_ids[$ex_id])) {
				continue;
			}
			if (false !== mb_strpos($ex_title, '[Internal Link]')) {
				continue;
			}
			$ex_cause_str = (string) ($ex_row['cause'] ?? '');
			$ex_sol_str   = (string) ($ex_row['solution'] ?? '');
			$out_of_sync  = (false !== mb_strpos($ex_cause_str, '[Đã xác minh]') && '' === trim($ex_sol_str))
				|| (false !== mb_strpos($ex_cause_str, 'FAQPage Schema') && false === mb_strpos($ex_sol_str, 'FAQPage'));
			$needs_sync   = ('todo' === $ex_st)
				|| (0 !== strpos($ex_cause_str, 'Finding:'))
				|| (false !== mb_strpos($ex_cause_str, 'bấm Sync Now'))
				|| $out_of_sync;
			if (!$needs_sync) {
				continue;
			}

			if ($crawl_budget_seconds <= 0.0 || (microtime(true) - $action_budget_start) >= $crawl_budget_seconds) {
				break;
			}
			$rc_res = self::verify_root_cause_with_crawl($site_id, $ex_row, $links_by_path, $queries_by_path, $query_pages, $crawl_cache, $gemini_calls);
			$ex_row['cause'] = $rc_res['cause'];
			$ex_row['solution'] = '' !== $rc_res['solution'] ? $rc_res['solution'] : (string) ($ex_row['solution'] ?? '');
			SWA_DB::save_action($ex_row);
			$touched_ids[$ex_id] = true;
			++$backfill_count;
		}

		// Refresh concrete Internal Linking tasks if whole-site link graph has been scanned.
		if ( $site_id > 0 && '' !== (string) get_post_meta( $site_id, '_swa_internal_link_graph', true ) ) {
			$il_res   = SWA_Content::build_internal_link_plan( $site_id, true );
			$created += (int) ( $il_res['created'] ?? 0 );
		}

		// Final sweep to ensure zero duplicate or non-SEO/noindex rows remain for this site.
		SWA_DB::purge_non_seo_actions($site_id);
		SWA_DB::deduplicate_actions($site_id);

		return $created;
	}

	/**
	 * Sync GA4 Device & Event Behavior breakdown for a site and period_days.
	 */
	public static function sync_ga4_behavior(int $site_id, string $token, string $ga4_property, int $period_days = 28): array
	{
		$end_date = 'today';
		$start_date = 1 === $period_days ? 'today' : gmdate('Y-m-d', strtotime('-' . $period_days . ' days'));
		$prev_end_date = 1 === $period_days ? 'yesterday' : gmdate('Y-m-d', strtotime('-' . ($period_days + 1) . ' days'));
		$prev_start_date = 1 === $period_days ? 'yesterday' : gmdate('Y-m-d', strtotime('-' . ($period_days * 2) . ' days'));
		$warns = array();

		$devices = SWA_GA4_Client::run_organic_report($token, $ga4_property, $start_date, $end_date, array('deviceCategory'), 20);
		if (is_wp_error($devices)) {
			$warns[] = 'GA4 Devices: ' . $devices->get_error_message();
		}
		$events = SWA_GA4_Client::run_organic_events_report($token, $ga4_property, $start_date, $end_date, 100, true);
		if (is_wp_error($events)) {
			$warns[] = 'GA4 SEO Events: ' . $events->get_error_message();
		}
		$all_events = SWA_GA4_Client::run_organic_events_report($token, $ga4_property, $start_date, $end_date, 100, false);
		if (is_wp_error($all_events)) {
			$warns[] = 'GA4 All Events: ' . $all_events->get_error_message();
		}
		$prev_events = SWA_GA4_Client::run_organic_events_report($token, $ga4_property, $prev_start_date, $prev_end_date, 100, true);
		$prev_all_events = SWA_GA4_Client::run_organic_events_report($token, $ga4_property, $prev_start_date, $prev_end_date, 100, false);
		$rt_events = SWA_GA4_Client::run_realtime_events_report($token, $ga4_property, 100);
		$page_events = SWA_GA4_Client::run_page_key_events_report($token, $ga4_property, $start_date, $end_date, 100);
		$cta_page_events = SWA_GA4_Client::run_page_cta_events_report($token, $ga4_property, $start_date, $end_date, 150);
		$ai_referral = SWA_GA4_Client::run_ai_referral_report($token, $ga4_property, $start_date, $end_date);

		// Merge GA4 Realtime events into all_events so just-fired GTM events appear immediately before GA4 intraday processing finishes.
		$merged_all = array();
		foreach ((is_wp_error($all_events) ? array() : $all_events) as $ev) {
			$en = (string) ($ev['event_name'] ?? '');
			if ('' !== $en) {
				$merged_all[$en] = $ev;
			}
		}
		if (!is_wp_error($rt_events) && is_array($rt_events)) {
			foreach ($rt_events as $rev) {
				$ren = (string) ($rev['event_name'] ?? '');
				if ('' === $ren) {
					continue;
				}
				if (!isset($merged_all[$ren])) {
					$merged_all[$ren] = $rev;
				} elseif ((int) ($rev['event_count'] ?? 0) > (int) ($merged_all[$ren]['event_count'] ?? 0)) {
					$merged_all[$ren]['event_count'] = (int) $rev['event_count'];
				}
			}
		}

		$payload = array(
			'devices' => is_wp_error($devices) ? array() : $devices,
			'events' => is_wp_error($events) ? array() : $events,
			'all_events' => array_values($merged_all),
			'prev_events' => is_wp_error($prev_events) ? array() : $prev_events,
			'prev_all_events' => is_wp_error($prev_all_events) ? array() : $prev_all_events,
			'page_events' => is_wp_error($page_events) ? array() : $page_events,
			'cta_page_events' => is_wp_error($cta_page_events) ? array() : $cta_page_events,
		);

		update_post_meta($site_id, '_swa_ga4_behavior_' . $period_days, wp_json_encode($payload));
		update_post_meta($site_id, '_swa_ga4_ai_referral_' . $period_days, wp_json_encode(is_wp_error($ai_referral) ? array() : $ai_referral));
		return $warns;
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
		$base_domain = (string) get_post_meta($site_id, '_swa_domain_url', true);
		if ('' === $base_domain && 0 === strpos($gsc_site_url, 'http')) {
			$base_domain = $gsc_site_url;
		} elseif ('' === $base_domain && 0 === strpos($gsc_site_url, 'sc-domain:')) {
			$base_domain = 'https://' . substr($gsc_site_url, 10);
		}

		$discovered = array();

		if ('' !== $gsc_site_url) {
			$gsc_pages = SWA_GSC_Client::query($token, $gsc_site_url, $start_date, $end_date, array('page'), $limit);
			if (!is_wp_error($gsc_pages)) {
				foreach ($gsc_pages as $row) {
					$url = $row['keys'][0] ?? '';
					if ('' !== $url && !self::is_ignored_path($url)) {
						$discovered[] = $url;
					}
				}
			}
		}

		if ('' !== $ga4_property) {
			$ga4_pages = SWA_GA4_Client::run_organic_report($token, $ga4_property, $start_date, $end_date, array('pagePath'), $limit);
			if (!is_wp_error($ga4_pages)) {
				foreach ($ga4_pages as $row) {
					$path = $row['pagePath'] ?? '';
					if ('' !== $path && !self::is_ignored_path($path)) {
						$discovered[] = $path;
					}
				}
			}
		}

		if (!empty($discovered)) {
			SWA_DB::sync_site_links($site_id, $discovered, $base_domain);
		}
	}

	/**
	 * Skip WordPress internal/system paths during auto-discovery.
	 */
	private static function is_ignored_path(string $url_or_path): bool
	{
		$path = self::normalize_path($url_or_path);
		foreach (array('/wp-admin', '/wp-login', '/wp-json', '/wp-content') as $prefix) {
			if (0 === strpos($path, $prefix)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Ensure bucket exists in array.
	 */
	private static function ensure_bucket(array &$buckets, string $key, int $site_id, int $link_id, string $date): void
	{
		if (!isset($buckets[$key])) {
			$buckets[$key] = array(
				'site_id' => $site_id,
				'link_id' => $link_id,
				'metric_date' => $date,
				'gsc_clicks' => 0,
				'gsc_impressions' => 0,
				'gsc_ctr' => 0.0,
				'gsc_position' => 0.0,
				'ga4_sessions' => 0,
				'ga4_engaged_sessions' => 0,
				'ga4_engagement_rate' => 0.0,
				'ga4_avg_engagement_time' => 0.0,
				'ga4_key_events' => 0,
				'ga4_revenue' => 0.0,
			);
		}
	}

	/**
	 * Validate Keyword Mapping against the exact Focus Keyword synced from WP-Admin (Rank Math / Yoast).
	 */
	public static function evaluate_keyword_mapping(
		string $query,
		string $page_url,
		array $links_by_path,
		array $query_pages_for_hash = array()
	): array {
		$page_path = self::normalize_path( $page_url );
		$link_row  = $links_by_path[ $page_path ] ?? array();
		$manual_kw = trim( (string) ( $link_row['primary_keyword'] ?? '' ) );
		$manual_in = trim( (string) ( $link_row['target_intent'] ?? '' ) );

		$page_intent  = '' !== $manual_in ? $manual_in : self::infer_page_intent( $page_path, (string) ( $link_row['label'] ?? '' ) );
		$query_intent = self::classify_intent( $query );
		$slug_words   = trim( str_replace( array( '/', '-', '_' ), ' ', $page_path ) );
		$effective_kw = '' !== $manual_kw ? $manual_kw : ( '' !== $slug_words ? $slug_words : (string) ( $link_row['label'] ?? 'homepage' ) );
		$kw_source    = '' !== $manual_kw ? 'wp_admin' : 'slug_guardrail';

		$tokenize = static function ( string $str ): array {
			$stop = array( 'in', 'at', 'of', 'the', 'for', 'and', 'or', 'to', 'a', 'an', 'with', 'from', 'by', 'on', 'va', 'o', 'tai', 'cho', 'cua', 'la', 'khi' );
			$raw  = preg_split( '/[\s,.;:!?\/\-_]+/u', mb_strtolower( $str ) );
			$out  = array();
			foreach ( is_array( $raw ) ? $raw : array() as $t ) {
				if ( mb_strlen( $t ) >= 2 && ! in_array( $t, $stop, true ) ) {
					$out[] = $t;
				}
			}
			return array_values( array_unique( $out ) );
		};

		$q_compact  = preg_replace( '/\s+/u', '', mb_strtolower( $query ) );
		$pk_compact = preg_replace( '/\s+/u', '', mb_strtolower( $effective_kw ) );
		$q_tokens   = $tokenize( $query );
		$pk_tokens  = $tokenize( $effective_kw );

		$matched_pk       = 0;
		$missing_specific = array();
		$stem_token       = static function ( string $t ): string {
			if ( mb_strlen( $t ) >= 4 && preg_match( '/s$/u', $t ) && ! preg_match( '/ss$/u', $t ) ) {
				return mb_substr( $t, 0, -1 );
			}
			return $t;
		};
		$q_stems          = array_map( $stem_token, $q_tokens );
		$pk_stems         = array_map( $stem_token, $pk_tokens );

		foreach ( $pk_tokens as $pt ) {
			$pt_stem = $stem_token( $pt );
			if ( in_array( $pt, $q_tokens, true ) || in_array( $pt_stem, $q_stems, true ) || false !== mb_strpos( (string) $q_compact, $pt ) ) {
				++$matched_pk;
			} else {
				$missing_specific[] = $pt;
			}
		}

		$extra_q_tokens = array();
		foreach ( $q_tokens as $qt ) {
			$qt_stem = $stem_token( $qt );
			if ( ! in_array( $qt, $pk_tokens, true ) && ! in_array( $qt_stem, $pk_stems, true ) && false === mb_strpos( (string) $pk_compact, $qt ) ) {
				$extra_q_tokens[] = $qt;
			}
		}

		$recommended_url = '';
		$best_score      = -1;
		foreach ( $links_by_path as $cand_path => $cand_row ) {
			if ( $cand_path === $page_path ) {
				continue;
			}
			$cand_url = (string) ( $cand_row['url'] ?? '' );
			if ( '' === $cand_url ) {
				continue;
			}
			$cand_kw = trim( (string) ( $cand_row['primary_keyword'] ?? '' ) );
			$cand_kw      = '' !== $cand_kw ? $cand_kw : trim( str_replace( array( '/', '-', '_' ), ' ', $cand_path ) );
			$cand_tk      = $tokenize( $cand_kw );
			$cand_stems   = array_map( $stem_token, $cand_tk );
			$cand_compact = (string) preg_replace( '/\s+/u', '', mb_strtolower( $cand_kw ) );
			$is_exact_c   = '' !== $cand_kw && mb_strtolower( $cand_kw ) === mb_strtolower( trim( $query ) );

			$q_matched_c = 0;
			foreach ( $q_tokens as $qt ) {
				$qt_stem = $stem_token( $qt );
				if ( in_array( $qt, $cand_tk, true ) || in_array( $qt_stem, $cand_stems, true ) || ( '' !== $cand_compact && false !== mb_strpos( $cand_compact, $qt ) ) ) {
					++$q_matched_c;
				}
			}
			$c_matched_q = 0;
			foreach ( $cand_tk as $ct ) {
				$ct_stem = $stem_token( $ct );
				if ( in_array( $ct, $q_tokens, true ) || in_array( $ct_stem, $q_stems, true ) || ( '' !== $q_compact && false !== mb_strpos( (string) $q_compact, $ct ) ) ) {
					++$c_matched_q;
				}
			}

			$q_cov = ! empty( $q_tokens ) ? ( $q_matched_c / count( $q_tokens ) ) : 0.0;
			$c_cov = ! empty( $cand_tk ) ? ( $c_matched_q / count( $cand_tk ) ) : 0.0;
			if ( ! $is_exact_c && ( $q_cov < 0.6 || $c_cov < 0.6 || $q_matched_c < min( 2, count( $q_tokens ) ) ) ) {
				continue;
			}

			$sc = ( $q_matched_c * 2 ) - max( 0, count( $cand_tk ) - $c_matched_q );
			if ( $is_exact_c ) {
				$sc += 10;
			}
			if ( '/' === $cand_path ) {
				++$sc;
			}
			if ( $sc > $best_score ) {
				$best_score      = $sc;
				$recommended_url = $cand_url;
			}
		}

		$aligned = true;
		$reasons = array();

		if ( 'wp_admin' === $kw_source && ! empty( $pk_tokens ) ) {
			$overlap_ratio = $matched_pk / count( $pk_tokens );
			if ( $overlap_ratio < 0.6 && false === mb_strpos( (string) $q_compact, (string) $pk_compact ) ) {
				$aligned   = false;
				$reasons[] = "Không khớp Focus Keyword từ WP-Admin ('{$manual_kw}')";
			} elseif ( ! empty( $missing_specific ) && ! empty( $extra_q_tokens ) && ( count( $pk_tokens ) <= 3 || $overlap_ratio < 0.75 ) && false === mb_strpos( (string) $q_compact, (string) $pk_compact ) ) {
				$aligned   = false;
				$reasons[] = "Query lệch chủ đề/dịch vụ trọng tâm so với Focus Keyword WP-Admin ('{$manual_kw}': thiếu '" . implode( ', ', array_slice( $missing_specific, 0, 2 ) ) . "', lệch sang '" . implode( ', ', array_slice( $extra_q_tokens, 0, 2 ) ) . "')";
			}
		} elseif ( 'slug_guardrail' === $kw_source && '/' !== $page_path && count( $pk_tokens ) >= 2 ) {
			$overlap_ratio = $matched_pk / count( $pk_tokens );
			if ( ! empty( $missing_specific ) && ! empty( $extra_q_tokens ) && ( count( $pk_tokens ) <= 3 || $overlap_ratio < 0.75 ) && false === mb_strpos( (string) $q_compact, (string) $pk_compact ) ) {
				$aligned   = false;
				$reasons[] = "Query lệch chủ đề/dịch vụ so với URL slug ('{$effective_kw}': thiếu '" . implode( ', ', array_slice( $missing_specific, 0, 2 ) ) . "', lệch sang '" . implode( ', ', array_slice( $extra_q_tokens, 0, 2 ) ) . "')";
			}
		}

		$specific_modifiers = array( 'wow', 'pass', 'combo', 'buffet', 'vip', 'private', 'sunset', 'night', 'review', 'guide', 'tips', 'map', 'schedule', 'hours', 'faq' );
		$sub_mods_missing   = array_intersect( $missing_specific, $specific_modifiers );
		if ( '/' !== $page_path && ( ! empty( $sub_mods_missing ) || ( count( $missing_specific ) >= 2 && count( $q_tokens ) < count( $pk_tokens ) ) ) ) {
			$aligned   = false;
			$reasons[] = 'Query rộng hơn chủ đề chuyên biệt của trang phụ (thiếu: ' . implode( ', ', array_slice( $missing_specific, 0, 3 ) ) . ')';
		}

		$is_explicit_info = (bool) preg_match( '/\b(how|what|why|when|where|guide|tips|review|reviews|blog|worth|cach|kinh nghiem|huong dan|la gi|co nen)\b/iu', $query );
		if ( 'informational' === $page_intent && 'transactional' === $query_intent ) {
			$aligned   = false;
			$reasons[] = 'Lệch Search Intent (Query muốn đặt/mua nhưng trang thiên về thông tin)';
		} elseif ( 'transactional' === $page_intent && 'informational' === $query_intent && $is_explicit_info && '/' !== $page_path ) {
			$aligned   = false;
			$reasons[] = 'Lệch Search Intent (Query tìm hiểu thông tin/hướng dẫn nhưng trang bán hàng/vé)';
		}

		return array(
			'aligned'         => $aligned,
			'kw_source'       => $kw_source,
			'primary_keyword' => $effective_kw,
			'page_path'       => $page_path,
			'page_intent'     => $page_intent,
			'query_intent'    => $query_intent,
			'reason'          => ! empty( $reasons ) ? implode( '; ', $reasons ) : 'Khớp Focus Keyword & Search Intent',
			'recommended_url' => $recommended_url,
		);
	}

	/**
	 * Sync exact Rank Math / Yoast Focus Keywords from local DB or remote WP-Admin REST Bridge.
	 */
	public static function sync_focus_keywords_from_wp( int $site_id, bool $run_actions = true ) {
		if ( $site_id <= 0 ) {
			return new WP_Error( 'swa_invalid_site', __( 'Chưa chọn Domain.', 'seo-web-analytics' ) );
		}

		$domain_url = rtrim( (string) get_post_meta( $site_id, '_swa_domain_url', true ), '/' );
		if ( '' === $domain_url ) {
			return new WP_Error( 'swa_no_domain', __( 'Domain chưa cấu hình Domain URL gốc.', 'seo-web-analytics' ) );
		}

		$target_host    = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( $domain_url, PHP_URL_HOST ) ) );
		$local_host     = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$kw_by_path     = array();
		$bridge_version = '';

		if ( '' !== $target_host && $target_host === $local_host ) {
			global $wpdb;
			$rows = $wpdb->get_results(
				"SELECT p.ID, pm.meta_value
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE p.post_status = 'publish'
				AND pm.meta_key IN ('rank_math_focus_keyword', '_yoast_wpseo_focuskw')
				AND pm.meta_value != ''",
				ARRAY_A
			);
			foreach ( is_array( $rows ) ? $rows : array() as $r ) {
				$kw = trim( explode( ',', (string) $r['meta_value'] )[0] ?? '' );
				if ( '' !== $kw ) {
					$p_url = (string) get_permalink( (int) $r['ID'] );
					if ( '' !== $p_url ) {
						$kw_by_path[ self::normalize_path( $p_url ) ] = $kw;
					}
				}
			}

			$trows = $wpdb->get_results(
				"SELECT tm.term_id, tm.meta_value, tt.taxonomy
				FROM {$wpdb->termmeta} tm
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
				WHERE tm.meta_key IN ('rank_math_focus_keyword', '_yoast_wpseo_focuskw')
				AND tm.meta_value != ''",
				ARRAY_A
			);
			foreach ( is_array( $trows ) ? $trows : array() as $tr ) {
				$tkw = trim( explode( ',', (string) $tr['meta_value'] )[0] ?? '' );
				if ( '' !== $tkw ) {
					$t_url = get_term_link( (int) $tr['term_id'], (string) $tr['taxonomy'] );
					if ( ! is_wp_error( $t_url ) && '' !== $t_url ) {
						$kw_by_path[ self::normalize_path( (string) $t_url ) ] = $tkw;
					}
				}
			}
		} else {
			$wp_user = trim( (string) get_post_meta( $site_id, '_swa_wp_user', true ) );
			$wp_pass = trim( (string) get_post_meta( $site_id, '_swa_wp_app_pass', true ) );
			if ( '' === $wp_user || '' === $wp_pass ) {
				return new WP_Error( 'swa_no_wp_auth', __( 'Chưa nhập WP-Admin Username & Application Password trong cấu hình Domain (SEO Analytics → Websites).', 'seo-web-analytics' ) );
			}

			$endpoint = $domain_url . '/wp-json/swa-bridge/v1/focus-keywords';
			$resp     = wp_remote_get(
				$endpoint,
				array(
					'timeout'   => 10,
					'sslverify' => false,
					'headers'   => array(
						'Authorization' => 'Basic ' . base64_encode( $wp_user . ':' . $wp_pass ),
					),
				)
			);

			if ( is_wp_error( $resp ) ) {
				return $resp;
			}
			$code = (int) wp_remote_retrieve_response_code( $resp );
			if ( 404 === $code ) {
				return new WP_Error( 'swa_no_bridge', __( 'Website đích chưa cài đoạn code Mini-Bridge (/wp-json/swa-bridge/v1/focus-keywords). Mở cấu hình Domain để copy đoạn code dán vào website đích.', 'seo-web-analytics' ) );
			}
			if ( 401 === $code || 403 === $code ) {
				return new WP_Error( 'swa_wp_auth_err', "Đăng nhập WP-Admin thất bại (HTTP {$code}). Kiểm tra lại Username & Application Password." );
			}
			if ( 200 !== $code ) {
				return new WP_Error( 'swa_wp_rest_err', "Lỗi kết nối WP REST API (HTTP {$code})." );
			}

			$body           = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
			$bridge_version = (string) ( $body['version'] ?? '1.0.0' );
			foreach ( is_array( $body['items'] ?? null ) ? $body['items'] : array() as $item ) {
				$kw     = trim( explode( ',', (string) ( $item['focus_keyword'] ?? '' ) )[0] ?? '' );
				$i_path = self::normalize_path( (string) ( $item['path'] ?? $item['url'] ?? '/' ) );
				if ( '' !== $kw ) {
					$kw_by_path[ $i_path ] = $kw;
				}
			}
		}

		$links   = SWA_DB::get_site_links( $site_id );
		$updated = 0;
		foreach ( $links as $lk ) {
			$lk_path = self::normalize_path( (string) $lk->url );
			if ( isset( $kw_by_path[ $lk_path ] ) ) {
				if ( SWA_DB::update_link_keyword_mapping( (int) $lk->id, $kw_by_path[ $lk_path ], '' ) ) {
					++$updated;
				}
			}
		}

		if ( $run_actions && $updated > 0 ) {
			self::auto_generate_actions( $site_id, 28 );
		}

		return array(
			'total_fetched'  => count( $kw_by_path ),
			'updated'        => $updated,
			'bridge_version' => $bridge_version,
		);
	}

	/**
	 * Infer page search intent from URL path and label.
	 */
	private static function infer_page_intent( string $path, string $label = '' ): string {
		$hay = mb_strtolower( $path . ' ' . $label );
		if ( '/' === $path ) {
			return 'transactional';
		}
		if ( preg_match( '/(guide|how-to|tips|blog|what-to|when-to|review|kinh-nghiem|huong-dan|cam-nang)/i', $hay ) ) {
			return 'informational';
		}
		if ( preg_match( '/(best|top|compare|vs|so-sanh)/i', $hay ) ) {
			return 'commercial';
		}
		return 'transactional';
	}

	/**
	 * Map a 0-100 post-fix score (or null when unmeasured) to a single Verdict Grade (A/B/C/D/F/—),
	 * matching lib/seo-audit-skill/src/verdict.ts.
	 */
	public static function score_to_grade( ?int $score ): string {
		if ( null === $score ) {
			return '—';
		}
		if ( $score >= 90 ) {
			return 'A';
		}
		if ( $score >= 80 ) {
			return 'B';
		}
		if ( $score >= 70 ) {
			return 'C';
		}
		if ( $score >= 50 ) {
			return 'D';
		}
		return 'F';
	}

	/**
	 * Evaluate a single completed ('done') task against fresh GSC/GA4 metrics using objective
	 * 100-point criteria (inspired by lib/seo-audit-skill verdict.ts & lib/claude-seo seo-drift / seo-google).
	 */
	public static function evaluate_single_fixed_task( array $tk, ?array $lp, ?array $qrow, int $now_ts = 0 ): array {
		$now_ts = $now_ts > 0 ? $now_ts : ( function_exists( 'current_time' ) ? (int) current_time( 'timestamp' ) : time() );
		$base   = json_decode( (string) ( $tk['baseline_json'] ?? '' ), true );
		if ( ! is_array( $base ) ) {
			$base = array();
		}

		$target_url   = (string) ( $tk['target_url'] ?? '' );
		$target_query = trim( (string) ( $tk['target_query'] ?? '' ) );
		$title_str    = (string) ( $tk['title'] ?? '' );
		$is_q_task    = '' !== $target_query && 'url' !== ( $base['scope'] ?? '' ) && false === mb_strpos( $title_str, '[Internal Link]' ) && false === mb_strpos( $title_str, '[CRO/SXO]' );
		$is_cro_task  = false !== mb_strpos( $title_str, '[CRO/SXO]' ) || false !== mb_strpos( $title_str, 'chuyển đổi' );

		$completed_ts = ! empty( $tk['completed_at'] ) ? strtotime( (string) $tk['completed_at'] ) : false;
		if ( false === $completed_ts || $completed_ts <= 0 ) {
			$completed_ts = ! empty( $tk['updated_at'] ) ? strtotime( (string) $tk['updated_at'] ) : false;
		}
		if ( false === $completed_ts || $completed_ts <= 0 ) {
			$completed_ts = $now_ts;
		}
		$days_since       = max( 0, (int) floor( ( $now_ts - $completed_ts ) / DAY_IN_SECONDS ) );
		$obs_min_days     = 7;
		$eval_window_days = 14;
		$is_observing     = ( $days_since < $obs_min_days );
		$days_remaining   = $is_observing
			? ( $obs_min_days - $days_since )
			: ( $days_since < $eval_window_days ? ( $eval_window_days - $days_since ) : 0 );

		$verdict           = 'monitoring';
		$score             = null;
		$summary_str       = 'Đang theo dõi dữ liệu sau fix';
		$criteria_label    = 'Đạt ≥ 70đ (A/B/C) & có ≥ 1 KPI tăng trưởng, không suy giảm nghiêm trọng';
		$criteria_checks   = array();
		$severe_regression = false;
		$primary_improved  = false;

		if ( $is_q_task ) {
			$criteria_label = 'Query Scope (≥70đ): Pos -1.0 bậc (40đ) + Clicks +10% (35đ) + GA4 ổn định (25đ)';
			$b_pos          = (float) ( $base['query_position'] ?? $base['position'] ?? 0 );
			$b_clk          = (int) ( $base['query_clicks'] ?? $base['clicks'] ?? 0 );
			$b_ses          = (int) ( $base['url_sessions'] ?? $base['sessions'] ?? 0 );
			$b_conv         = (int) ( $base['url_key_events'] ?? 0 );

			$a_pos  = $qrow ? round( (float) $qrow['curr_position'], 1 ) : null;
			$a_clk  = $qrow ? (int) $qrow['curr_clicks'] : null;
			$a_ses  = $lp ? (int) $lp['curr_sessions'] : null;
			$a_conv = $lp ? (int) ( $lp['curr_key_events'] ?? 0 ) : null;

			$pos_txt     = ( null !== $a_pos && $a_pos > 0 ) ? "{$b_pos} → {$a_pos}" : "{$b_pos} → Chưa có";
			$clk_txt     = ( null !== $a_clk ) ? "{$b_clk} → {$a_clk}" : "{$b_clk} → Chưa có";
			$summary_str = "Query Pos: {$pos_txt} | Query Clicks: {$clk_txt}";

			if ( $qrow || $lp ) {
				// 1. Query Position (40 pts).
				$pos_pts    = 0;
				$pos_passed = false;
				if ( null !== $a_pos && $a_pos > 0 && ( ( $b_pos > 0 && $a_pos <= $b_pos - 1.0 ) || $a_pos <= 3.0 || ( 0.0 === $b_pos && $a_pos <= 10.0 ) ) ) {
					$pos_pts    = 40;
					$pos_passed = true;
				} elseif ( null !== $a_pos && $a_pos > 0 && ( 0.0 === $b_pos || $a_pos <= $b_pos + 1.5 ) ) {
					$pos_pts = 20;
				}
				$criteria_checks[] = array(
					'label'  => 'Vị trí Từ khóa (40đ)',
					'passed' => $pos_passed ? true : ( $pos_pts > 0 ? null : false ),
					'detail' => $pos_txt . ' (Chuẩn: ≤ -1.0 bậc hoặc Top 3)',
				);

				// 2. Query Clicks (35 pts).
				$clk_pts    = 0;
				$clk_passed = false;
				$clk_target = $b_clk < 10 ? $b_clk + 1 : (int) ceil( $b_clk * 1.1 );
				if ( null !== $a_clk && $a_clk >= $clk_target && $a_clk > $b_clk ) {
					$clk_pts    = 35;
					$clk_passed = true;
				} elseif ( null !== $a_clk && ( $a_clk >= $b_clk || ( $b_clk >= 5 && $a_clk >= (int) floor( $b_clk * 0.85 ) ) ) ) {
					$clk_pts = 18;
				}
				$criteria_checks[] = array(
					'label'  => 'Clicks Từ khóa (35đ)',
					'passed' => $clk_passed ? true : ( $clk_pts > 0 ? null : false ),
					'detail' => $clk_txt . ' (Chuẩn: ≥ ' . $clk_target . ')',
				);

				// 3. URL GA4 Support (25 pts).
				$ga_pts    = 15;
				$ga_passed = null;
				$ga_detail = 'Chưa có dữ liệu GA4 URL';
				if ( $lp ) {
					if ( $a_ses >= $b_ses && $a_conv >= $b_conv ) {
						$ga_pts    = 25;
						$ga_passed = true;
					} elseif ( $a_ses >= (int) floor( $b_ses * 0.8 ) && $a_conv >= $b_conv ) {
						$ga_pts    = 15;
						$ga_passed = null;
					} else {
						$ga_pts    = 0;
						$ga_passed = false;
					}
					$ga_detail = "Sessions {$b_ses} → {$a_ses}, Conv {$b_conv} → {$a_conv}";
				}
				$criteria_checks[] = array(
					'label'  => 'GA4 URL Hỗ trợ (25đ)',
					'passed' => $ga_passed,
					'detail' => $ga_detail,
				);

				$score             = $pos_pts + $clk_pts + $ga_pts;
				$severe_regression = ( $b_pos > 0 && ( null === $a_pos || $a_pos > $b_pos + 1.5 ) )
					|| ( $b_clk >= 5 && null !== $a_clk && $a_clk < (int) floor( $b_clk * 0.8 ) );
				$primary_improved  = $pos_passed || $clk_passed || ( $lp && ( $a_ses > $b_ses || $a_conv > $b_conv ) );
			} else {
				$criteria_checks[] = array(
					'label'  => 'Dữ liệu GSC/GA4',
					'passed' => false,
					'detail' => 'Chưa ghi nhận dữ liệu cho cặp Query|URL sau fix',
				);
			}
		} elseif ( $lp ) {
			$b_clk  = (int) ( $base['url_clicks'] ?? $base['clicks'] ?? 0 );
			$b_ses  = (int) ( $base['url_sessions'] ?? $base['sessions'] ?? 0 );
			$b_pos  = (float) ( $base['url_position'] ?? $base['position'] ?? 0 );
			$b_conv = (int) ( $base['url_key_events'] ?? 0 );

			$a_clk  = (int) $lp['curr_clicks'];
			$a_ses  = (int) $lp['curr_sessions'];
			$a_pos  = round( (float) $lp['curr_position'], 1 );
			$a_conv = (int) ( $lp['curr_key_events'] ?? 0 );

			$conv_part   = ( $is_cro_task || $b_conv > 0 || $a_conv > 0 ) ? " | Conv: {$b_conv} → {$a_conv}" : '';
			$summary_str = "URL Clicks: {$b_clk} → {$a_clk} | Org. Sessions: {$b_ses} → {$a_ses}{$conv_part}";

			if ( $is_cro_task ) {
				$criteria_label = 'CRO/SXO Scope (≥70đ): Conv tăng (45đ) + Sessions +10% (30đ) + Clicks/Pos (25đ)';

				// 1. Key Events / Conversions (45 pts).
				$conv_pts    = 0;
				$conv_passed = false;
				if ( $a_conv > $b_conv ) {
					$conv_pts    = 45;
					$conv_passed = true;
				} elseif ( $a_conv === $b_conv && ( $b_conv > 0 || $days_since < 14 ) ) {
					$conv_pts = $b_conv > 0 ? 22 : 15;
				}
				$criteria_checks[] = array(
					'label'  => 'Chuyển đổi / Key Events (45đ)',
					'passed' => $conv_passed ? true : ( $conv_pts > 0 ? null : false ),
					'detail' => "{$b_conv} → {$a_conv} (Chuẩn: > {$b_conv})",
				);

				// 2. Organic Sessions (30 pts).
				$ses_pts    = 0;
				$ses_passed = false;
				$ses_target = $b_ses < 10 ? $b_ses + 1 : (int) ceil( $b_ses * 1.1 );
				if ( $a_ses >= $ses_target && $a_ses > $b_ses ) {
					$ses_pts    = 30;
					$ses_passed = true;
				} elseif ( $a_ses >= (int) floor( $b_ses * 0.85 ) ) {
					$ses_pts = 15;
				}
				$criteria_checks[] = array(
					'label'  => 'Organic Sessions (30đ)',
					'passed' => $ses_passed ? true : ( $ses_pts > 0 ? null : false ),
					'detail' => "{$b_ses} → {$a_ses} (Chuẩn: ≥ {$ses_target})",
				);

				// 3. Clicks / Avg Pos (25 pts).
				$cp_pts    = 0;
				$cp_passed = false;
				if ( $a_clk > $b_clk || ( $b_pos > 0 && $a_pos > 0 && $a_pos <= $b_pos - 1.0 ) ) {
					$cp_pts    = 25;
					$cp_passed = true;
				} elseif ( $a_clk >= (int) floor( $b_clk * 0.85 ) && ( 0.0 === $b_pos || ( $a_pos > 0 && $a_pos <= $b_pos + 1.5 ) ) ) {
					$cp_pts = 13;
				}
				$criteria_checks[] = array(
					'label'  => 'Clicks & Vị trí URL (25đ)',
					'passed' => $cp_passed ? true : ( $cp_pts > 0 ? null : false ),
					'detail' => "Clicks {$b_clk} → {$a_clk}, Pos {$b_pos} → {$a_pos}",
				);

				$score             = $conv_pts + $ses_pts + $cp_pts;
				$severe_regression = ( $a_conv < $b_conv )
					|| ( $b_ses >= 10 && $a_ses < (int) floor( $b_ses * 0.8 ) );
				$primary_improved  = $conv_passed || $ses_passed || $cp_passed;
			} else {
				$criteria_label = 'URL Scope (≥70đ): Clicks +10% (35đ) + Pos -1.0 bậc (35đ) + Sessions/Conv (30đ)';

				// 1. URL Clicks (35 pts).
				$clk_pts    = 0;
				$clk_passed = false;
				$clk_target = $b_clk < 10 ? $b_clk + 1 : (int) ceil( $b_clk * 1.1 );
				if ( $a_clk >= $clk_target && $a_clk > $b_clk ) {
					$clk_pts    = 35;
					$clk_passed = true;
				} elseif ( $a_clk >= (int) floor( $b_clk * 0.85 ) ) {
					$clk_pts = 18;
				}
				$criteria_checks[] = array(
					'label'  => 'URL Clicks (35đ)',
					'passed' => $clk_passed ? true : ( $clk_pts > 0 ? null : false ),
					'detail' => "{$b_clk} → {$a_clk} (Chuẩn: ≥ {$clk_target})",
				);

				// 2. URL Avg Position (35 pts).
				$pos_pts    = 0;
				$pos_passed = false;
				if ( $a_pos > 0 && ( ( $b_pos > 0 && $a_pos <= $b_pos - 1.0 ) || $a_pos <= 5.0 ) ) {
					$pos_pts    = 35;
					$pos_passed = true;
				} elseif ( $a_pos > 0 && ( 0.0 === $b_pos || $a_pos <= $b_pos + 1.5 ) ) {
					$pos_pts = 18;
				}
				$criteria_checks[] = array(
					'label'  => 'Vị trí TB URL (35đ)',
					'passed' => $pos_passed ? true : ( $pos_pts > 0 ? null : false ),
					'detail' => "{$b_pos} → {$a_pos} (Chuẩn: ≤ -1.0 bậc hoặc Top 5)",
				);

				// 3. Organic Sessions & Conversions (30 pts).
				$sc_pts    = 0;
				$sc_passed = false;
				if ( $a_ses > $b_ses || $a_conv > $b_conv ) {
					$sc_pts    = 30;
					$sc_passed = true;
				} elseif ( $a_ses >= (int) floor( $b_ses * 0.85 ) && $a_conv >= $b_conv ) {
					$sc_pts = 15;
				}
				$criteria_checks[] = array(
					'label'  => 'Sessions & Conv (30đ)',
					'passed' => $sc_passed ? true : ( $sc_pts > 0 ? null : false ),
					'detail' => "Sessions {$b_ses} → {$a_ses}, Conv {$b_conv} → {$a_conv}",
				);

				$score             = $clk_pts + $pos_pts + $sc_pts;
				$severe_regression = ( $b_pos > 0 && $a_pos > $b_pos + 1.5 )
					|| ( $b_clk >= 10 && $a_clk < (int) floor( $b_clk * 0.8 ) )
					|| ( $b_ses >= 10 && $a_ses < (int) floor( $b_ses * 0.8 ) );
				$primary_improved  = $clk_passed || $pos_passed || $sc_passed;
			}
		} else {
			$criteria_checks[] = array(
				'label'  => 'Dữ liệu GSC/GA4',
				'passed' => false,
				'detail' => 'Chưa tìm thấy dữ liệu đo lường cho URL mục tiêu',
			);
		}

		if ( $is_observing ) {
			// Task was just completed (< 7 days): respect minimum observation window before pass/fail scoring.
			$score             = null;
			$verdict           = 'monitoring';
			$severe_regression = false;
			$primary_improved  = false;
			foreach ( $criteria_checks as &$chk ) {
				$chk['passed'] = null;
			}
			unset( $chk );
		} elseif ( null !== $score ) {
			if ( $severe_regression ) {
				$verdict = 'declined';
			} elseif ( $score >= 70 && $primary_improved ) {
				$verdict = 'improved';
			} elseif ( $days_since >= $eval_window_days ) {
				$verdict = 'declined';
			} else {
				$verdict = 'monitoring';
			}
		} elseif ( $days_since >= $eval_window_days ) {
			$verdict = 'declined';
		}

		$grade        = self::score_to_grade( $score );
		$needs_rework = ! $is_observing && ( 'declined' === $verdict );
		$can_close    = ! $is_observing && ( 'improved' === $verdict );

		return array(
			'id'               => (int) ( $tk['id'] ?? 0 ),
			'priority'         => (string) ( $tk['priority'] ?? 'P2' ),
			'title'            => $title_str,
			'target_url'       => $target_url,
			'target_query'     => $target_query,
			'completed_at'     => ! empty( $tk['completed_at'] ) ? $tk['completed_at'] : ( $tk['updated_at'] ?? '' ),
			'days_since'       => $days_since,
			'is_observing'     => $is_observing,
			'observation_days' => $obs_min_days,
			'days_remaining'   => $days_remaining,
			'verdict'          => $verdict,
			'score'            => $score,
			'grade'            => $grade,
			'criteria_label'   => $criteria_label,
			'criteria_checks'  => $criteria_checks,
			'needs_rework'     => $needs_rework,
			'can_close'        => $can_close,
			'summary'          => $summary_str,
		);
	}

	/**
	 * Evaluate all completed ('done') Action Plan tasks against fresh GSC/GA4 metrics
	 * (keeping strict Query vs URL scope separation) and persist report snapshot.
	 */
	public static function evaluate_fixed_tasks_report( int $site_id, int $days = 28 ): array {
		if ( $site_id <= 0 ) {
			return array();
		}

		$all_actions = SWA_DB::get_actions( $site_id );
		$done_tasks  = array_values( array_filter( $all_actions, static fn( $a ) => 'done' === ( $a['status'] ?? '' ) ) );

		$end_date   = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
		$start_date = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );
		$prev_end   = gmdate( 'Y-m-d', strtotime( $start_date . ' -1 day' ) );
		$prev_start = gmdate( 'Y-m-d', strtotime( $prev_end . ' -' . ( $days - 1 ) . ' days' ) );

		$links      = SWA_DB::get_links_performance( $site_id, $start_date, $end_date, $prev_start, $prev_end );
		$lp_by_path = array();
		foreach ( $links as $lk ) {
			$lp_by_path[ self::normalize_path( (string) ( $lk['url'] ?? $lk['path'] ?? '/' ) ) ] = $lk;
		}

		$raw_queries = SWA_DB::get_site_queries( $site_id, $days );
		$q_by_pair   = array();
		foreach ( $raw_queries as $qr ) {
			$qp = self::normalize_path( (string) ( $qr['page_url'] ?? '/' ) );
			$qk = mb_strtolower( trim( (string) ( $qr['query'] ?? '' ) ) ) . '|' . $qp;
			if ( ! isset( $q_by_pair[ $qk ] ) ) {
				$q_by_pair[ $qk ] = $qr;
			}
		}

		$items      = array();
		$improved   = 0;
		$observing  = 0;
		$monitoring = 0;
		$declined   = 0;

		foreach ( $done_tasks as $tk ) {
			$target_url   = (string) ( $tk['target_url'] ?? '' );
			$target_query = trim( (string) ( $tk['target_query'] ?? '' ) );
			$norm_p       = '' !== $target_url ? self::normalize_path( $target_url ) : '';
			$lp           = '' !== $norm_p ? ( $lp_by_path[ $norm_p ] ?? null ) : null;
			$qk           = mb_strtolower( $target_query ) . '|' . $norm_p;
			$qrow         = ( '' !== $target_query && '' !== $norm_p ) ? ( $q_by_pair[ $qk ] ?? null ) : null;

			$item = self::evaluate_single_fixed_task( $tk, $lp, $qrow );

			if ( ! empty( $item['is_observing'] ) ) {
				++$observing;
			} elseif ( 'improved' === $item['verdict'] ) {
				++$improved;
			} elseif ( 'declined' === $item['verdict'] ) {
				++$declined;
			} else {
				++$monitoring;
			}

			$items[] = $item;
		}

		$report = array(
			'evaluated_at' => current_time( 'mysql' ),
			'total'        => count( $items ),
			'improved'     => $improved,
			'observing'    => $observing,
			'monitoring'   => $monitoring,
			'declined'     => $declined,
			'items'        => $items,
		);

		update_post_meta( $site_id, '_swa_post_fix_report', wp_slash( wp_json_encode( $report, JSON_UNESCAPED_UNICODE ) ) );

		return $report;
	}

	/**
	 * Re-scan live HTML/CRO/Keyword-Mapping diagnostics for a completed task that failed
	 * post-fix measurement criteria, update its cause & solution, and reopen it to 'rework'.
	 */
	public static function rescan_and_reopen_action( int $action_id, int $days = 28 ): array {
		$task = SWA_DB::get_action( $action_id );
		if ( ! $task ) {
			return array(
				'ok'      => false,
				'message' => __( 'Không tìm thấy nhiệm vụ cần quét lại.', 'seo-web-analytics' ),
			);
		}

		$site_id    = (int) ( $task['site_id'] ?? 0 );
		$end_date   = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
		$start_date = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );
		$prev_end   = gmdate( 'Y-m-d', strtotime( $start_date . ' -1 day' ) );
		$prev_start = gmdate( 'Y-m-d', strtotime( $prev_end . ' -' . ( $days - 1 ) . ' days' ) );

		$links         = SWA_DB::get_links_performance( $site_id, $start_date, $end_date, $prev_start, $prev_end );
		$links_by_path = array();
		foreach ( $links as $lk ) {
			$links_by_path[ self::normalize_path( (string) ( $lk['url'] ?? $lk['path'] ?? '/' ) ) ] = $lk;
		}

		$raw_queries     = SWA_DB::get_site_queries( $site_id, $days );
		$queries_by_path = array();
		$query_pages     = array();
		foreach ( $raw_queries as $qr ) {
			$qp = self::normalize_path( (string) ( $qr['page_url'] ?? '/' ) );
			$queries_by_path[ $qp ][] = $qr;
			$qk = mb_strtolower( trim( (string) ( $qr['query'] ?? '' ) ) );
			if ( '' !== $qk ) {
				$query_pages[ $qk ][] = $qr;
			}
		}

		$url      = trim( (string) ( $task['target_url'] ?? '' ) );
		$target_q = trim( (string) ( $task['target_query'] ?? '' ) );
		$norm_p   = '' !== $url ? self::normalize_path( $url ) : '';
		$lp       = '' !== $norm_p ? ( $links_by_path[ $norm_p ] ?? array() ) : array();
		$focus_kw = trim( (string) ( $lp['primary_keyword'] ?? '' ) );
		$key_ev   = (int) ( $lp['curr_key_events'] ?? 0 );

		$new_cause    = (string) ( $task['cause'] ?? '' );
		$new_solution = (string) ( $task['solution'] ?? '' );

		if ( '' !== $url ) {
			// Bust cached root-cause transient so live HTML/CRO/Keyword-Mapping scan runs fresh.
			$cache_key = 'swa_rc5_' . md5( $url . '|' . $target_q . '|' . ( $task['title'] ?? '' ) . '|' . $focus_kw . '|' . $key_ev );
			delete_transient( $cache_key );

			$crawl_cache  = array();
			$gemini_calls = 0;
			$rc           = self::verify_root_cause_with_crawl(
				$site_id,
				$task,
				$links_by_path,
				$queries_by_path,
				$query_pages,
				$crawl_cache,
				$gemini_calls
			);

			$new_cause    = '' !== trim( (string) ( $rc['cause'] ?? '' ) ) ? trim( (string) ( $rc['cause'] ?? '' ) ) : $new_cause;
			$new_solution = '' !== trim( (string) ( $rc['solution'] ?? '' ) ) ? trim( (string) ( $rc['solution'] ?? '' ) ) : $new_solution;
		} elseif ( false === mb_strpos( $new_cause, '[Mở lại sau kiểm tra đo lường chưa đạt]' ) ) {
			$new_cause = trim( "[Mở lại sau kiểm tra đo lường chưa đạt]\n" . $new_cause );
		}

		$ok = SWA_DB::reopen_action( $action_id, $new_cause, $new_solution, 'rework' );
		if ( ! $ok ) {
			return array(
				'ok'      => false,
				'message' => __( 'Không thể mở lại nhiệm vụ trong cơ sở dữ liệu.', 'seo-web-analytics' ),
			);
		}

		$report = $site_id > 0 ? self::evaluate_fixed_tasks_report( $site_id, $days ) : array();

		return array(
			'ok'              => true,
			'action_id'       => $action_id,
			'status'          => 'rework',
			'cause'           => $new_cause,
			'solution'        => $new_solution,
			'post_fix_report' => $report,
		);
	}

	/**
	 * Verify Root Cause & synthesize aligned Solution for an Action Plan task by crawling live HTML & Technical state,
	 * checking Focus Keyword, Search Intent, Keyword Mapping, On-Page, FAQ/Schema, SXO/CRO, and optionally calling Gemini.
	 * Never presents unverified SEO hypotheses as verified root causes.
	 *
	 * @return array{cause:string, solution:string}
	 */
	private static function verify_root_cause_with_crawl(
		int $site_id,
		array $task,
		array $links_by_path,
		array $queries_by_path,
		array $query_pages,
		array &$crawl_cache,
		int &$gemini_calls,
		bool $skip_crawl = false
	): array {
		$url        = (string) ( $task['target_url'] ?? '' );
		$norm_p     = self::normalize_path( $url );
		$lp         = $links_by_path[ $norm_p ] ?? array();
		$focus_kw   = trim( (string) ( $lp['primary_keyword'] ?? '' ) );
		$target_q   = trim( (string) ( $task['target_query'] ?? '' ) );
		$first_q    = trim( explode( ',', $target_q )[0] ?? '' );
		$is_utility = (bool) preg_match( '#^/(contact|lien-he|about|gioi-thieu|privacy|chinh-sach|terms|dieu-khoan|cart|checkout|my-account)/?$#i', $norm_p );

		// 1. Check transient cache before performing any live HTML crawl or Gemini call.
		$impr      = (int) ( $lp['curr_impressions'] ?? 0 );
		$clicks    = (int) ( $lp['curr_clicks'] ?? 0 );
		$ctr       = $impr > 0 ? round( ( $clicks / $impr ) * 100, 2 ) : 0.0;
		$pos       = round( (float) ( $lp['curr_position'] ?? 0 ), 1 );
		$sessions  = (int) ( $lp['curr_sessions'] ?? 0 );
		$key_ev    = (int) ( $lp['curr_key_events'] ?? 0 );
		$cache_key = 'swa_rc5_' . md5( $url . '|' . $target_q . '|' . ( $task['title'] ?? '' ) . '|' . $focus_kw . '|' . $key_ev );
		$cached_rc = get_transient( $cache_key );
		if ( is_array( $cached_rc ) && isset( $cached_rc['cause'], $cached_rc['solution'] ) ) {
			return $cached_rc;
		}

		// 2. Live HTML & Technical Crawl (cached per URL in this run).
		if ( ! isset( $crawl_cache[ $norm_p ] ) ) {
			if ( $skip_crawl ) {
				$crawl = array(
					'crawl_skipped'         => true,
					'http_status'           => 0,
					'noindex'               => false,
					'meta_robots'           => '',
					'x_robots'              => '',
					'canonical_ok'          => false,
					'canonical_target'      => '',
					'html_over_2mb'         => false,
					'title_len'             => 0,
					'meta_len'              => 0,
					'meta_echoes_title'     => false,
					'h1_count'              => 0,
					'h2_count'              => 0,
					'word_count'            => 0,
					'is_thin_content'       => false,
					'imgs_missing_alt'      => 0,
					'kw_in_title'           => false,
					'kw_in_h1'              => false,
					'outdated_years'        => array(),
					'is_outdated_year'      => false,
					'has_faq_schema'        => false,
					'has_faq_section'       => false,
					'missing_faq'           => false,
					'cta_count'             => 0,
					'has_above_fold_cta'    => false,
					'has_whatsapp_or_chat'  => false,
					'has_booking_form'      => false,
					'has_pricing_info'      => false,
					'has_trust_signals'     => false,
					'has_commercial_schema' => false,
				);
			} else {
				$crawl_cache[ $norm_p ] = self::crawl_url_diagnostics( $url, $focus_kw );
				$crawl                  = $crawl_cache[ $norm_p ];
			}
		} else {
			$crawl = $crawl_cache[ $norm_p ];
		}

		// 3. Gather Keyword Mapping evidence.
		$km = '' !== $first_q ? self::evaluate_keyword_mapping( $first_q, $url, $links_by_path ) : null;

		// 3. Call Gemini AI (capped at 2 live calls per Sync Now with 6s timeout to prevent gateway/PHP timeouts).
		$gemini_key = trim( (string) get_option( 'swa_gemini_api_key', '' ) );
		if ( '' !== $gemini_key && $gemini_calls < 2 ) {
			++$gemini_calls;
			$prompt = "You are a strict, evidence-based Technical, Content & SXO/Conversion SEO Auditor.\n"
				. "TASK: Analyze the issue below and return a 4-part diagnosis + concrete aligned fix steps in VIETNAMESE.\n"
				. "CRITICAL RULES:\n"
				. "- NEVER present an unverified SEO hypothesis as a verified root cause.\n"
				. "- Only label `root_cause` with `[Đã xác minh]` if the provided GSC, GA4, WordPress Focus Keyword, or HTML/SXO Crawl data DIRECTLY proves it (e.g., HTTP 404/5xx, noindex, canonical_ok=false, html_over_2mb=true, title_len=0 or <30 or >62, meta_len=0 or >155, meta_echoes_title=true, h1_count=0 or >1, kw_in_title=false, kw_in_h1=false, is_outdated_year=true, missing_faq=true, is_thin_content=true, imgs_missing_alt>=2, Keyword Mapping mismatch, or verified SXO/CRO gaps: has_above_fold_cta=false, has_booking_form=false & has_whatsapp_or_chat=false, has_pricing_info=false, has_trust_signals=false, has_commercial_schema=false on BOFU).\n"
				. "- If the crawled technical, on-page & CRO signals look normal or data is insufficient (e.g., SERP competitor strength or backlinks not crawled), you MUST label `root_cause` as `Chưa xác định nguyên nhân (Giả thuyết: ...)` and state what to check next.\n"
				. "- Every `[Đã xác minh]` point in `root_cause` MUST have a matching, concrete fix step in `solution_steps`. STRICTLY DO NOT add generic unrelated advice (like FAQ, WhatsApp, Trust bar, or Alt text) unless it directly fixes the Issue Title and `[Đã xác minh]` `root_cause`.\n\n"
				. 'Issue Title: ' . ( $task['title'] ?? '' ) . "\n"
				. "URL: {$url}\n"
				. 'Focus Keyword (WP-Admin): ' . ( '' !== $focus_kw ? $focus_kw : 'Chưa có trong WP-Admin' ) . "\n"
				. 'Target Query (GSC): ' . ( '' !== $target_q ? $target_q : 'N/A' ) . "\n"
				. 'Keyword Mapping Check: ' . ( $km ? ( $km['aligned'] ? 'Khớp (' . $km['reason'] . ')' : 'LỆCH (' . $km['reason'] . ( '' !== $km['recommended_url'] ? ' -> Gợi ý URL: ' . $km['recommended_url'] : '' ) . ')' ) : 'N/A' ) . "\n"
				. "GSC URL Metrics (28d): Impressions={$impr}, Clicks={$clicks}, CTR={$ctr}%, AvgPos={$pos}\n"
				. "GA4 URL Metrics (28d): OrgSessions={$sessions}, KeyEvents={$key_ev}\n"
				. 'Live HTML & Technical Crawl: ' . wp_json_encode( $crawl, JSON_UNESCAPED_UNICODE ) . "\n\n"
				. "Return ONLY valid JSON with these 5 exact keys (in Vietnamese, concise & actionable):\n"
				. "{\n"
				. "  \"finding\": \"Phát hiện vấn đề gì? (1-2 câu)\",\n"
				. "  \"evidence\": \"Số liệu cụ thể từ GSC/GA4/WP-Admin/HTML Crawl chứng minh\",\n"
				. "  \"root_cause\": \"[Đã xác minh] ... OR Chưa xác định nguyên nhân (Giả thuyết: ...)\",\n"
				. "  \"next_step\": \"Bước kiểm tra hoặc đo lường tiếp theo\",\n"
				. "  \"solution_steps\": [\"Bước 1 cụ thể xử lý nguyên nhân gốc...\", \"Bước 2...\"]\n"
				. '}';

			$endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-lite:generateContent?key=' . rawurlencode( $gemini_key );
			$api_resp = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 6,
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
				if ( is_array( $parsed ) && ! empty( $parsed['finding'] ) && ! empty( $parsed['root_cause'] ) ) {
					$formatted = "Finding: {$parsed['finding']}\n"
						. "Evidence: {$parsed['evidence']}\n"
						. "Root Cause: {$parsed['root_cause']}\n"
						. "Next Step: " . ( $parsed['next_step'] ?? 'Theo dõi lại sau 14 ngày.' );
					$sol_steps = '';
					if ( ! empty( $parsed['solution_steps'] ) && is_array( $parsed['solution_steps'] ) ) {
						$clean_steps = array_values( array_filter( array_map( static fn( $s ) => trim( (string) $s ), $parsed['solution_steps'] ) ) );
						if ( ! empty( $clean_steps ) ) {
							$sol_steps = implode( '; ', $clean_steps ) . '.';
						}
					} elseif ( ! empty( $parsed['solution'] ) && is_string( $parsed['solution'] ) ) {
						$sol_steps = trim( $parsed['solution'] );
					}
					$result = array(
						'cause'    => $formatted,
						'solution' => $sol_steps,
					);
					set_transient( $cache_key, $result, 6 * HOUR_IN_SECONDS );
					return $result;
				}
			}
		}

		// 4. Deterministic 4-part fallback using verified crawl + GSC/GA4/WP-Admin evidence.
		// Keep verified_causes and verified_fixes in strict 1-to-1 lockstep and scoped to the task type.
		$task_title_str = (string) ( $task['title'] ?? '' );
		$is_cro_task    = ( false !== mb_strpos( $task_title_str, '[CRO/SXO]' ) )
			|| ( false !== mb_strpos( $task_title_str, 'chuyển đổi' ) );
		$is_ctr_task    = ( false !== mb_strpos( $task_title_str, 'CTR thấp' ) )
			|| ( false !== mb_strpos( $task_title_str, 'Impressions cao' ) );
		$is_cro_context = $is_cro_task || ( ! $is_ctr_task && $sessions >= 15 && 0 === $key_ev );

		$verified_causes = array();
		$verified_fixes  = array();
		$add_verified    = static function ( string $cause_item, string $fix_item ) use ( &$verified_causes, &$verified_fixes ): void {
			$verified_causes[] = $cause_item;
			$verified_fixes[]  = $fix_item;
		};

		if ( empty( $crawl['crawl_skipped'] ) && ( $crawl['http_status'] >= 400 || 0 === $crawl['http_status'] ) ) {
			$http_st = (int) $crawl['http_status'];
			$fix_msg = ( 404 === $http_st || 410 === $http_st )
				? "Khôi phục URL bị lỗi HTTP {$http_st} hoặc thiết lập Redirect 301 sang trang cùng chủ đề gần nhất (Rank Math Redirections)"
				: ( $http_st >= 500
					? "Kiểm tra server/PHP error log & cache để khắc phục lỗi HTTP {$http_st}, sau đó Request Indexing trong GSC"
					: 'Kiểm tra kết nối SSL/Firewall/Timeout trên URL (crawl trả về HTTP 0)' );
			$add_verified( "HTTP Status lỗi ({$http_st})", $fix_msg );
		}
		if ( ! empty( $crawl['noindex'] ) ) {
			$src_parts = array();
			if ( ! empty( $crawl['meta_robots'] ) && false !== strpos( $crawl['meta_robots'], 'noindex' ) ) {
				$src_parts[] = 'meta robots="' . $crawl['meta_robots'] . '"';
			}
			if ( ! empty( $crawl['x_robots'] ) && false !== strpos( $crawl['x_robots'], 'noindex' ) ) {
				$src_parts[] = 'X-Robots-Tag="' . $crawl['x_robots'] . '"';
			}
			$add_verified(
				'Trang đang bị chặn index (' . ( ! empty( $src_parts ) ? implode( ', ', $src_parts ) : 'noindex' ) . ')',
				'Gỡ bỏ thẻ NOINDEX (kiểm tra Rank Math / Yoast SEO -> Advanced hoặc X-Robots-Tag) để Googlebot index lại'
			);
		}
		if ( $crawl['http_status'] > 0 && $crawl['http_status'] < 400 && false === $crawl['canonical_ok'] ) {
			$canon_tgt = trim( (string) ( $crawl['canonical_target'] ?? '' ) );
			$add_verified(
				'' !== $canon_tgt ? "Thẻ Canonical bị lệch sang {$canon_tgt}" : 'Thiếu thẻ Canonical',
				'' !== $canon_tgt
					? "Sửa thẻ Canonical đang trỏ lệch sang '{$canon_tgt}' về đúng URL gốc chuẩn (self-referencing canonical)"
					: 'Bổ sung thẻ Canonical tự trỏ về URL gốc chuẩn (self-referencing canonical) trong Rank Math / Yoast'
			);
		}
		if ( ! empty( $crawl['html_over_2mb'] ) ) {
			$add_verified(
				'Dung lượng HTML vượt ngưỡng fetch 2MB của Googlebot',
				'Giảm dung lượng HTML xuống dưới 2MB (loại bỏ inline base64/CSS/JS dư thừa) để Googlebot đọc trọn vẹn nội dung & Schema'
			);
		}
		if ( ! $is_cro_task && $km && ! $km['aligned'] ) {
			$km_fix = '' !== (string) ( $km['recommended_url'] ?? '' )
				? "Không nhồi query '{$first_q}' vào trang này; đặt Internal Link anchor '{$first_q}' trỏ về {$km['recommended_url']}"
				: "Cập nhật Focus Keyword WP-Admin khớp với intent '{$first_q}' hoặc tách bài chuyên biệt";
			$add_verified( $km['reason'], $km_fix );
		}
		if ( $crawl['http_status'] > 0 && $crawl['http_status'] < 400 ) {
			if ( ! $is_cro_task ) {
				if ( 0 === $crawl['title_len'] || $crawl['title_len'] < 30 || $crawl['title_len'] > 62 ) {
					$kw_hint = '' !== $focus_kw ? "đặt '{$focus_kw}' ở nửa đầu, " : '';
					$add_verified(
						"Title chưa tối ưu ({$crawl['title_len']} ký tự, chuẩn 50–60)",
						"Viết lại SEO Title chuẩn 50–60 ký tự (<= 580px), {$kw_hint}kèm con số/lợi ích nổi bật để tăng CTR"
					);
				}
				if ( 0 === $crawl['meta_len'] ) {
					$add_verified(
						'Thiếu Meta Description',
						'Viết Meta Description 120–155 ký tự tóm tắt giá trị chính, USP & lời kêu gọi hành động (CTA)'
					);
				} elseif ( $crawl['meta_len'] > 155 ) {
					$add_verified(
						"Meta Description quá dài ({$crawl['meta_len']} ký tự > 155)",
						"Rút gọn Meta Description từ {$crawl['meta_len']} ký tự xuống 120–155 ký tự để tránh bị cắt trên SERP"
					);
				} elseif ( ! empty( $crawl['meta_echoes_title'] ) ) {
					$add_verified(
						'Meta Description lặp lại nguyên văn SEO Title (Templated Metadata)',
						'Viết lại Meta Description khác với SEO Title (120–155 ký tự), bổ sung USP, giá/ưu đãi và CTA'
					);
				}
				if ( ! empty( $crawl['is_outdated_year'] ) ) {
					$old_yrs = implode( ', ', (array) ( $crawl['outdated_years'] ?? array() ) );
					$add_verified(
						"Title/Meta/Heading còn chứa năm cũ ({$old_yrs}) trong khi năm hiện tại là " . gmdate( 'Y' ),
						'Cập nhật năm hiện tại (' . gmdate( 'Y' ) . ') vào SEO Title, Meta Description và các thẻ Heading'
					);
				}
			}

			if ( ! $is_cro_task && ! $is_ctr_task ) {
				if ( 0 === (int) ( $crawl['h1_count'] ?? 0 ) ) {
					$add_verified( 'Thiếu thẻ H1 chính trên trang', 'Bổ sung đúng 1 thẻ H1 chính chứa từ khóa mục tiêu ở đầu trang' );
				} elseif ( (int) ( $crawl['h1_count'] ?? 0 ) > 1 ) {
					$add_verified(
						"Có nhiều thẻ H1 ({$crawl['h1_count']} thẻ, chuẩn là 1 thẻ H1)",
						"Giữ lại đúng 1 thẻ H1 chính và chuyển các thẻ H1 còn lại thành H2"
					);
				}
				if ( '' !== $focus_kw ) {
					if ( false === $crawl['kw_in_title'] && false === $crawl['kw_in_h1'] ) {
						$add_verified(
							"Focus Keyword '{$focus_kw}' chưa xuất hiện trong cả Title và H1",
							"Đưa Focus Keyword '{$focus_kw}' vào tự nhiên ở SEO Title và thẻ H1"
						);
					} elseif ( false === $crawl['kw_in_title'] ) {
						$add_verified(
							"Focus Keyword '{$focus_kw}' chưa xuất hiện trong SEO Title",
							"Đưa Focus Keyword '{$focus_kw}' vào nửa đầu SEO Title"
						);
					} elseif ( false === $crawl['kw_in_h1'] ) {
						$add_verified(
							"Focus Keyword '{$focus_kw}' chưa xuất hiện trong thẻ H1",
							"Chèn Focus Keyword '{$focus_kw}' vào thẻ H1 chính của trang"
						);
					}
				}
				if ( 0 === (int) ( $crawl['h2_count'] ?? 0 ) && (int) ( $crawl['word_count'] ?? 0 ) >= 300 ) {
					$add_verified(
						'Thiếu thẻ Heading H2 chia cấu trúc nội dung',
						'Chia bài viết thành các mục rõ ràng bằng thẻ H2 chứa từ khóa phụ/ngữ nghĩa'
					);
				}
				if ( ! $is_utility && ! empty( $crawl['is_thin_content'] ) ) {
					$add_verified(
						"Nội dung mỏng ({$crawl['word_count']} từ < 300 từ)",
						'Mở rộng nội dung chuyên sâu đạt tối thiểu 600–1,000 từ, giải đáp trọn vẹn ý định tìm kiếm'
					);
				}
				if ( (int) ( $crawl['imgs_missing_alt'] ?? 0 ) >= 2 ) {
					$add_verified(
						"Có {$crawl['imgs_missing_alt']} hình ảnh trong bài thiếu thuộc tính Alt",
						"Bổ sung thuộc tính Alt mô tả ngắn gọn cho {$crawl['imgs_missing_alt']} hình ảnh còn thiếu"
					);
				}
			}

			if ( ! empty( $crawl['missing_faq'] ) ) {
				if ( empty( $crawl['has_faq_section'] ) && empty( $crawl['has_faq_schema'] ) ) {
					$add_verified(
						'Trang chưa có mục FAQ (H2/H3) và chưa có FAQPage Schema',
						'Bổ sung mục FAQ (3–5 câu hỏi thường gặp dạng H2/H3) và gắn FAQPage Schema JSON-LD (Rank Math/Yoast FAQ Block)'
					);
				} elseif ( empty( $crawl['has_faq_schema'] ) ) {
					$add_verified(
						'Thiếu FAQPage Schema JSON-LD',
						'Gắn FAQPage Schema JSON-LD cho các câu hỏi FAQ trên trang (Rank Math/Yoast FAQ Block hoặc JSON-LD)'
					);
				} else {
					$add_verified(
						'Thiếu mục FAQ hiển thị (H2/H3) trên trang',
						'Hiển thị mục FAQ (H2/H3) trực tiếp trên trang để khớp với FAQPage Schema'
					);
				}
			}
		}

		if ( ! $is_utility && $is_cro_context && $crawl['http_status'] > 0 && $crawl['http_status'] < 400 ) {
			$is_bofu = self::is_bofu_url( $norm_p ) || '' !== $target_q;
			if ( empty( $crawl['has_above_fold_cta'] ) ) {
				$add_verified(
					'Thiếu nút CTA / Đặt dịch vụ ở màn hình đầu tiên (Above-the-fold)',
					'Đưa nút CTA chính (Đặt Tour / Nhận Báo Giá) + tóm tắt giá/ưu đãi lên ngay màn hình đầu tiên (Above-the-fold), rút gọn mở bài <= 3 dòng'
				);
			}
			if ( empty( $crawl['has_whatsapp_or_chat'] ) && empty( $crawl['has_booking_form'] ) ) {
				$add_verified(
					'Không phát hiện Form đặt dịch vụ hoặc nút Chat nhanh (WhatsApp/Zalo/Tel)',
					'Bổ sung Form đặt dịch vụ ngắn gọn và nút Chat nhanh nổi (WhatsApp/Zalo/Gọi ngay)'
				);
			}
			if ( empty( $crawl['has_pricing_info'] ) && $is_bofu ) {
				$add_verified(
					'Thiếu thông tin giá/khoảng giá minh bạch trên trang',
					'Hiển thị bảng giá hoặc khoảng giá khởi điểm minh bạch ngay gần nút CTA đầu trang'
				);
			}
			if ( empty( $crawl['has_trust_signals'] ) ) {
				$add_verified(
					'Thiếu tín hiệu tin cậy (Review/Rating/Cam kết hoàn tiền)',
					'Thêm thanh tín hiệu tin cậy (Review 4.9★, chứng nhận, chính sách hủy miễn phí) ngay cạnh CTA'
				);
			}
			if ( empty( $crawl['has_commercial_schema'] ) && self::is_bofu_url( $norm_p ) ) {
				$add_verified(
					'Thiếu Commercial Schema (Product/TouristTrip/Service/AggregateRating)',
					'Bổ sung Schema JSON-LD thương mại (TouristTrip / Product / Service + AggregateRating)'
				);
			}
		}

		$finding = (string) ( $task['title'] ?? 'Vấn đề hiệu suất SEO' );
		$faq_ev  = empty( $crawl['missing_faq'] ) ? 'FAQ OK' : 'Thiếu FAQ/Schema';
		$cro_ev  = ' | CRO: CTA=' . ( ! empty( $crawl['has_above_fold_cta'] ) ? 'Above-fold OK' : 'Thiếu Above-fold' )
			. ', Chat/Form=' . ( ( ! empty( $crawl['has_whatsapp_or_chat'] ) || ! empty( $crawl['has_booking_form'] ) ) ? 'Có' : 'Thiếu' )
			. ', Giá=' . ( ! empty( $crawl['has_pricing_info'] ) ? 'Có' : 'Thiếu' )
			. ', Trust=' . ( ! empty( $crawl['has_trust_signals'] ) ? 'Có' : 'Thiếu' );
		$yr_ev   = ! empty( $crawl['is_outdated_year'] ) ? ', Năm cũ: ' . implode( ',', (array) ( $crawl['outdated_years'] ?? array() ) ) : '';
		$ev_str  = "GSC: {$impr} impr, {$clicks} clicks (CTR {$ctr}%, Pos {$pos}) | GA4: {$sessions} sess, {$key_ev} conv | Crawl: HTTP {$crawl['http_status']}, Title {$crawl['title_len']} ký tự, Meta {$crawl['meta_len']} ký tự, H1={$crawl['h1_count']}, {$crawl['word_count']} từ, {$faq_ev}{$yr_ev}{$cro_ev}.";
		if ( ! empty( $verified_causes ) ) {
			$rc_str   = '[Đã xác minh] ' . implode( '; ', $verified_causes ) . '.';
			$sol_str  = implode( '; ', $verified_fixes ) . '.';
			$next_str = 'Khắc phục đầy đủ các điểm đã xác minh ở cột Giải pháp rồi bấm Đồng bộ ngay để kiểm chứng lại.';
		} else {
			$hyp      = (string) ( $task['cause'] ?? 'Có thể do cạnh tranh SERP hoặc thiếu backlink/internal link.' );
			$rc_str   = "Chưa xác định nguyên nhân (Giả thuyết: {$hyp})";
			$sol_str  = '';
			$next_str = 'Kiểm tra trực tiếp SERP Top 3 đối thủ, lịch sử chỉnh sửa bài viết và GSC URL Inspection.';
		}

		$formatted = "Finding: {$finding}\nEvidence: {$ev_str}\nRoot Cause: {$rc_str}\nNext Step: {$next_str}";
		$result    = array(
			'cause'    => $formatted,
			'solution' => $sol_str,
		);
		if ( empty( $crawl['crawl_skipped'] ) ) {
			set_transient( $cache_key, $result, 2 * HOUR_IN_SECONDS );
		}
		return $result;
	}

	/**
	 * Append concrete, actionable fixes to task solution for every verified HTML/technical/on-page/Keyword-Mapping/CRO issue.
	 */
	private static function append_verified_crawl_fixes_to_solution(
		string $base_solution,
		array $crawl,
		array $task,
		array $links_by_path,
		?array $km = null
	): string {
		$norm_p     = self::normalize_path( (string) ( $task['target_url'] ?? '' ) );
		$lp         = $links_by_path[ $norm_p ] ?? array();
		$focus_kw   = trim( (string) ( $lp['primary_keyword'] ?? '' ) );
		$target_q   = trim( (string) ( $task['target_query'] ?? '' ) );
		$first_q    = trim( explode( ',', $target_q )[0] ?? '' );
		$sessions   = (int) ( $lp['curr_sessions'] ?? 0 );
		$key_ev     = (int) ( $lp['curr_key_events'] ?? 0 );
		$is_utility = (bool) preg_match( '#^/(contact|lien-he|about|gioi-thieu|privacy|chinh-sach|terms|dieu-khoan|cart|checkout|my-account)/?$#i', $norm_p );
		$sol_low    = mb_strtolower( $base_solution );
		$cause_l    = mb_strtolower( (string) ( $task['cause'] ?? '' ) );
		$fixes      = array();

		$has_fix_kw = static function ( string $needle ) use ( $sol_low, &$fixes ): bool {
			$haystack = $sol_low . ' ' . mb_strtolower( implode( ' ', $fixes ) );
			return false !== mb_strpos( $haystack, $needle );
		};
		$has_fix_regex = static function ( string $pattern ) use ( $sol_low, &$fixes ): bool {
			$haystack = $sol_low . ' ' . mb_strtolower( implode( ' ', $fixes ) );
			return (bool) preg_match( $pattern, $haystack );
		};

		if ( ! empty( $crawl ) ) {
			$http_status = (int) ( $crawl['http_status'] ?? 0 );
			if ( $http_status >= 400 || 0 === $http_status ) {
				if ( 404 === $http_status || 410 === $http_status ) {
					$fixes[] = "Khôi phục URL bị lỗi HTTP {$http_status} hoặc thiết lập Redirect 301 sang trang cùng chủ đề gần nhất (Rank Math Redirections)";
				} elseif ( $http_status >= 500 ) {
					$fixes[] = "Kiểm tra server/PHP error log & cache để khắc phục lỗi HTTP {$http_status}, sau đó Request Indexing trong GSC";
				} else {
					$fixes[] = 'Kiểm tra kết nối SSL/Firewall/Timeout trên URL (crawl trả về HTTP 0)';
				}
			}

			if ( ! empty( $crawl['noindex'] ) && ! $has_fix_kw( 'noindex' ) ) {
				$fixes[] = 'Gỡ bỏ thẻ NOINDEX (kiểm tra Rank Math / Yoast SEO → Advanced hoặc X-Robots-Tag) để Googlebot index lại';
			}

			if ( $http_status > 0 && $http_status < 400 ) {
				if ( isset( $crawl['canonical_ok'] ) && false === $crawl['canonical_ok'] && ! $has_fix_kw( 'canonical' ) ) {
					$canon_tgt = trim( (string) ( $crawl['canonical_target'] ?? '' ) );
					$fixes[]   = '' !== $canon_tgt
						? "Sửa thẻ Canonical đang trỏ lệch sang '{$canon_tgt}' về đúng URL gốc chuẩn (self-referencing canonical)"
						: 'Bổ sung thẻ Canonical tự trỏ về URL gốc chuẩn (self-referencing canonical) trong Rank Math / Yoast';
				}
				if ( ! empty( $crawl['html_over_2mb'] ) && ! $has_fix_kw( '2mb' ) ) {
					$fixes[] = 'Giảm dung lượng HTML xuống dưới 2MB (loại bỏ inline base64/CSS/JS dư thừa) để Googlebot đọc trọn vẹn nội dung & Schema';
				}

				$t_len = (int) ( $crawl['title_len'] ?? 0 );
				if ( ( 0 === $t_len || $t_len < 30 || $t_len > 62 ) && ! $has_fix_regex( '/(?:50[\x{2013}\-]60\s*k[yý]\s*t[uự]|viết lại seo title|tối ưu seo title)/iu' ) ) {
					$kw_hint = '' !== $focus_kw ? "đặt '{$focus_kw}' ở nửa đầu, " : '';
					$fixes[] = "Viết lại SEO Title chuẩn 50–60 ký tự (<= 580px), {$kw_hint}dùng Title Case với 1 dấu ':' hoặc '-' (không dùng '—'/'–')";
				}

				$m_len = (int) ( $crawl['meta_len'] ?? 0 );
				if ( 0 === $m_len && ! $has_fix_regex( '/(?:viết meta description|bổ sung meta description|120[\x{2013}\-]15[05])/iu' ) ) {
					$fixes[] = 'Viết Meta Description 120–150 ký tự (tối đa 155 ký tự), chứa Focus Keyword 1 lần ở nửa đầu và nêu rõ giá trị bài giải đáp';
				} elseif ( $m_len > 155 && ! $has_fix_regex( '/(?:rút gọn meta description|120[\x{2013}\-]155)/iu' ) ) {
					$fixes[] = "Rút gọn Meta Description từ {$m_len} xuống 120–155 ký tự (<= 900px) để không bị cắt trên SERP";
				} elseif ( ! empty( $crawl['meta_echoes_title'] ) && ! $has_fix_kw( 'lặp lại' ) && ! $has_fix_kw( 'templated' ) && ! $has_fix_kw( 'khác với seo title' ) ) {
					$fixes[] = 'Viết lại Meta Description khác với SEO Title (tránh lặp nguyên văn Title ở đầu mô tả), tóm tắt 2–3 giá trị thực tế trong bài';
				}

				$h1_cnt = (int) ( $crawl['h1_count'] ?? 0 );
				if ( 0 === $h1_cnt && ! $has_fix_regex( '/(?:1\s*thẻ\s*h1|bổ sung.*h1)/iu' ) ) {
					$fixes[] = 'Bổ sung duy nhất 1 thẻ H1 chứa Focus Keyword ở đầu nội dung trang';
				} elseif ( $h1_cnt > 1 && ! $has_fix_regex( '/(?:1\s*thẻ\s*h1|h1\s*phụ|nhiều\s*h1)/iu' ) ) {
					$fixes[] = "Giữ duy nhất 1 thẻ H1 chính trên trang, chuyển {$h1_cnt} thẻ H1 phụ thành H2 để chuẩn cấu trúc heading";
				}

				if ( '' !== $focus_kw ) {
					$in_t        = ! empty( $crawl['kw_in_title'] );
					$in_h        = ! empty( $crawl['kw_in_h1'] );
					$has_t_kwfix = $has_fix_regex( '/(?:seo title|50[\x{2013}\-]60\s*k[yý]\s*t[uự])/iu' ) && $has_fix_kw( mb_strtolower( $focus_kw ) );
					$has_h_kwfix = $has_fix_regex( '/(?:thẻ h1|1 thẻ h1)/iu' ) && $has_fix_kw( mb_strtolower( $focus_kw ) );
					if ( ! $in_t && ! $in_h && ! $has_t_kwfix && ! $has_h_kwfix ) {
						$fixes[] = "Đưa chính xác Focus Keyword '{$focus_kw}' vào nửa đầu SEO Title và thẻ H1 (giữ H1 khác nguyên văn Title)";
					} else {
						if ( ! $in_t && ! $has_t_kwfix ) {
							$fixes[] = "Đưa chính xác Focus Keyword '{$focus_kw}' vào nửa đầu SEO Title (50–60 ký tự)";
						}
						if ( ! $in_h && ! $has_h_kwfix ) {
							$fixes[] = "Đưa chính xác Focus Keyword '{$focus_kw}' vào thẻ H1 chính của trang";
						}
					}
				}

				if ( 0 === (int) ( $crawl['h2_count'] ?? 0 ) && (int) ( $crawl['word_count'] ?? 0 ) >= 300 && ! $has_fix_regex( '/(?:mục\s*h2|thẻ\s*h2|h2\/h3)/iu' ) ) {
					$fixes[] = 'Chia nội dung thành các mục H2/H3 rõ ràng chứa biến thể từ khóa để tăng khả năng đọc và trích dẫn AI';
				}

				if ( ! $is_utility && ! empty( $crawl['is_thin_content'] ) && ! $has_fix_kw( 'mở rộng nội dung' ) && ! $has_fix_kw( 'thin content' ) ) {
					$fixes[] = 'Mở rộng nội dung chuyên sâu (tối thiểu 800+ từ cho trang dịch vụ/tour hoặc 1,300+ từ cho bài blog), bổ sung thông tin thực tế & bảng so sánh';
				}

				if ( ! empty( $crawl['is_outdated_year'] ) && false === mb_strpos( $sol_low, gmdate( 'Y' ) ) ) {
					$fixes[] = 'Cập nhật năm ' . gmdate( 'Y' ) . ' vào Title, Meta Description, Heading H1/H2, rà soát giá/lịch trình thực tế và cập nhật ngày Last Updated';
				}

				if ( ! empty( $crawl['missing_faq'] ) && ! $has_fix_kw( 'faq' ) ) {
					if ( empty( $crawl['has_faq_schema'] ) && empty( $crawl['has_faq_section'] ) ) {
						$fixes[] = 'Chèn block FAQ by Rank Math (3–5 câu hỏi, Title Wrapper thẻ p) vào cuối bài để tự sinh FAQPage Schema';
					} elseif ( empty( $crawl['has_faq_schema'] ) ) {
						$fixes[] = 'Chuyển mục Hỏi-Đáp sang block FAQ by Rank Math (Title Wrapper thẻ p) để tự sinh FAQPage Schema JSON-LD';
					} else {
						$fixes[] = 'Bổ sung mục H2/H3 Frequently Asked Questions hiển thị trên trang khớp với FAQPage Schema';
					}
				}

				if ( (int) ( $crawl['imgs_missing_alt'] ?? 0 ) >= 2 && ! $has_fix_regex( '/\balt\b/iu' ) ) {
					$fixes[] = "Bổ sung thuộc tính Alt mô tả đúng nội dung ảnh cho {$crawl['imgs_missing_alt']} hình ảnh đang thiếu Alt";
				}

				$is_cro_context = ( false !== mb_strpos( (string) ( $task['title'] ?? '' ), '[CRO/SXO]' ) )
					|| ( false !== mb_strpos( (string) ( $task['title'] ?? '' ), 'chuyển đổi' ) )
					|| ( $sessions >= 15 && 0 === $key_ev );
				if ( ! $is_utility && $is_cro_context ) {
					$is_bofu = self::is_bofu_url( $norm_p ) || '' !== $target_q;
					if ( empty( $crawl['has_above_fold_cta'] ) && ! $has_fix_kw( 'above-the-fold' ) && ! $has_fix_kw( 'màn hình đầu' ) ) {
						$fixes[] = 'Đưa nút CTA chính (Đặt Tour / Nhận Báo Giá) + tóm tắt giá lên ngay màn hình đầu tiên (Above-the-fold), rút gọn mở bài <= 3 dòng';
					}
					if ( empty( $crawl['has_whatsapp_or_chat'] ) && empty( $crawl['has_booking_form'] ) && ! $has_fix_kw( 'whatsapp' ) && ! $has_fix_regex( '/\bform\b/iu' ) ) {
						$fixes[] = 'Chèn nút Chat WhatsApp/Zalo nổi (sticky trên mobile) và Form hỏi tour/báo giá 3 trường ngay sau phần tổng quan';
					}
					if ( $is_bofu && empty( $crawl['has_pricing_info'] ) && ! $has_fix_kw( 'bảng giá' ) && ! $has_fix_kw( 'khoảng giá' ) ) {
						$fixes[] = 'Bổ sung khối Bảng giá minh bạch (giá từ..., bao gồm/không bao gồm, chính sách trẻ em & hủy miễn phí)';
					}
					if ( empty( $crawl['has_trust_signals'] ) && ! $has_fix_kw( 'trust' ) && ! $has_fix_kw( 'review' ) ) {
						$fixes[] = 'Thêm thanh Trust Bar (TripAdvisor/Google Review, số khách đã phục vụ, cam kết hỗ trợ 24/7)';
					}
					if ( self::is_bofu_url( $norm_p ) && empty( $crawl['has_commercial_schema'] ) && ! $has_fix_kw( 'commercial schema' ) && ! $has_fix_kw( 'touristtrip' ) ) {
						$fixes[] = 'Bổ sung Schema JSON-LD thương mại (Product / TouristTrip / Service + Offer / AggregateRating)';
					}
				}
			}
		}

		// Keyword Mapping mismatch fix.
		if ( $km && ! $km['aligned'] && ! $has_fix_kw( 'không tối ưu' ) && ! $has_fix_kw( 'không ép' ) ) {
			$rec = '' !== ( $km['recommended_url'] ?? '' ) ? $km['recommended_url'] : 'trang trụ cột đúng chủ đề';
			$fixes[] = "KHÔNG ép '{$first_q}' làm từ khóa chính của trang này; giữ đúng Focus Keyword '{$km['primary_keyword']}' và đặt Internal Link với anchor '{$first_q}' trỏ về {$rec}";
		}

		// Cross-check Root Cause text in case Gemini flagged a verified issue not covered by crawl flags above.
		if ( false !== mb_strpos( $cause_l, 'faqpage' ) && ! $has_fix_kw( 'faq' ) ) {
			$fixes[] = 'Chèn block FAQ by Rank Math (Title Wrapper thẻ p) để tự sinh FAQPage Schema JSON-LD';
		}
		if ( false !== mb_strpos( $cause_l, 'noindex' ) && ! $has_fix_kw( 'noindex' ) ) {
			$fixes[] = 'Gỡ bỏ thẻ NOINDEX (kiểm tra Rank Math / Yoast SEO hoặc X-Robots-Tag) để Googlebot index lại';
		}
		if ( false !== mb_strpos( $cause_l, 'canonical' ) && ! $has_fix_kw( 'canonical' ) ) {
			$fixes[] = 'Kiểm tra và sửa thẻ Canonical trỏ đúng về URL gốc chuẩn (self-referencing canonical)';
		}
		if ( ( false !== mb_strpos( $cause_l, 'không khớp focus keyword' ) || false !== mb_strpos( $cause_l, 'lệch search intent' ) ) && ! $has_fix_kw( 'focus keyword' ) && ! $has_fix_kw( 'không ép' ) ) {
			$fixes[] = 'Đối chiếu lại Focus Keyword trong WP-Admin và điều hướng Internal Link về đúng trang trụ cột khớp Search Intent';
		}
		if ( ( false !== mb_strpos( $cause_l, 'above-the-fold' ) || false !== mb_strpos( $cause_l, 'màn hình đầu' ) ) && ! $has_fix_kw( 'above-the-fold' ) && ! $has_fix_kw( 'màn hình đầu' ) ) {
			$fixes[] = 'Đưa nút CTA chính (Đặt Tour / Nhận Báo Giá) lên ngay màn hình đầu tiên (Above-the-fold)';
		}
		if ( ( false !== mb_strpos( $cause_l, 'whatsapp' ) || false !== mb_strpos( $cause_l, 'form đặt' ) ) && ! $has_fix_kw( 'whatsapp' ) && ! $has_fix_regex( '/\bform\b/iu' ) ) {
			$fixes[] = 'Chèn nút Chat WhatsApp/Zalo nổi và Form đặt dịch vụ/báo giá 3 trường ngay sau phần tổng quan';
		}
		if ( ( false !== mb_strpos( $cause_l, 'thiếu thông tin giá' ) || false !== mb_strpos( $cause_l, 'bảng giá' ) ) && ! $has_fix_kw( 'bảng giá' ) ) {
			$fixes[] = 'Bổ sung khối Bảng giá minh bạch (giá từ..., bao gồm/không bao gồm, chính sách hủy miễn phí)';
		}
		if ( ( false !== mb_strpos( $cause_l, 'tín hiệu tin cậy' ) || false !== mb_strpos( $cause_l, 'trust' ) ) && ! $has_fix_kw( 'trust' ) && ! $has_fix_kw( 'review' ) ) {
			$fixes[] = 'Thêm thanh Trust Bar (TripAdvisor/Google Review, cam kết hỗ trợ 24/7)';
		}
		if ( ( false !== mb_strpos( $cause_l, 'internal link' ) || false !== mb_strpos( $cause_l, 'liên kết nội bộ' ) ) && ! $has_fix_kw( 'internal link' ) && ! $has_fix_kw( 'liên kết' ) ) {
			$fixes[] = 'Chèn 2–3 Internal Link từ các bài viết cùng chủ đề trỏ về URL này với Anchor Text tự nhiên';
		}

		if ( empty( $fixes ) ) {
			return $base_solution;
		}

		$extra = 'Bổ sung theo lỗi đã xác minh: ' . implode( '; ', $fixes ) . '.';
		return '' !== trim( $base_solution ) ? rtrim( $base_solution, " \t\n\r\0\x0B." ) . '. ' . $extra : $extra;
	}

	/**
	 * Lightweight live HTML + Technical + On-Page + SXO/CRO crawl for root cause verification.
	 */
	private static function crawl_url_diagnostics( string $url, string $focus_kw = '' ): array {
		$resp = wp_remote_get(
			$url,
			array(
				'timeout'     => 4,
				'redirection' => 2,
				'sslverify'   => false,
				'headers'     => array( 'User-Agent' => 'Mozilla/5.0 (compatible; SWA-RootCause/1.0)' ),
			)
		);

		if ( is_wp_error( $resp ) ) {
			return array(
				'http_status'           => 0,
				'noindex'               => false,
				'meta_robots'           => '',
				'x_robots'              => '',
				'canonical_ok'          => false,
				'canonical_target'      => '',
				'html_over_2mb'         => false,
				'title_len'             => 0,
				'meta_len'              => 0,
				'meta_echoes_title'     => false,
				'h1_count'              => 0,
				'h2_count'              => 0,
				'word_count'            => 0,
				'is_thin_content'       => false,
				'imgs_missing_alt'      => 0,
				'kw_in_title'           => false,
				'kw_in_h1'              => false,
				'outdated_years'        => array(),
				'is_outdated_year'      => false,
				'has_faq_schema'        => false,
				'has_faq_section'       => false,
				'missing_faq'           => false,
				'cta_count'             => 0,
				'has_above_fold_cta'    => false,
				'has_whatsapp_or_chat'  => false,
				'has_booking_form'      => false,
				'has_pricing_info'      => false,
				'has_trust_signals'     => false,
				'has_commercial_schema' => false,
			);
		}

		$status       = (int) wp_remote_retrieve_response_code( $resp );
		$x_robots_raw = wp_remote_retrieve_header( $resp, 'x-robots-tag' );
		$x_robots     = strtolower( trim( is_array( $x_robots_raw ) ? implode( ', ', $x_robots_raw ) : (string) $x_robots_raw ) );
		$html         = (string) wp_remote_retrieve_body( $resp );
		$html_over_2mb = strlen( $html ) > 2097152;

		$head_html = $html;
		if ( preg_match( '/<head\b[^>]*>(.*?)<\/head>/is', $html, $hm ) ) {
			$head_html = $hm[1];
		}
		$head_html = (string) preg_replace( '/<!--.*?-->/s', '', $head_html );

		$title = '';
		if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $head_html, $tm ) ) {
			$title = trim( html_entity_decode( wp_strip_all_tags( $tm[1] ), ENT_QUOTES, 'UTF-8' ) );
		}
		$meta_desc = '';
		if ( preg_match( '/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)["\']/is', $head_html, $mm )
			|| preg_match( '/<meta[^>]+content=["\']([^"\']*)["\'][^>]+name=["\']description["\']/is', $head_html, $mm ) ) {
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

		$meta_robots = '';
		if ( preg_match( '/<meta[^>]+name=["\']robots["\'][^>]+content=["\']([^"\']*)["\']/is', $head_html, $rm )
			|| preg_match( '/<meta[^>]+content=["\']([^"\']*)["\'][^>]+name=["\']robots["\']/is', $head_html, $rm ) ) {
			$meta_robots = strtolower( trim( $rm[1] ) );
		}

		// Ignore X-Robots-Tag directives scoped strictly to non-Google bots (e.g. "bingbot: noindex").
		$x_noindex = false;
		if ( '' !== $x_robots && false !== strpos( $x_robots, 'noindex' ) ) {
			foreach ( explode( ',', $x_robots ) as $x_part ) {
				$x_part = trim( $x_part );
				if ( false === strpos( $x_part, 'noindex' ) ) {
					continue;
				}
				if ( false === strpos( $x_part, ':' ) || 0 === strpos( $x_part, 'googlebot:' ) || 0 === strpos( $x_part, 'all:' ) ) {
					$x_noindex = true;
					break;
				}
			}
		}
		$noindex = ( ( '' !== $meta_robots && false !== strpos( $meta_robots, 'noindex' ) ) || $x_noindex );

		$canonical_ok     = false;
		$canonical_target = '';
		if ( preg_match( '/<link[^>]+rel=["\']canonical["\'][^>]+href=["\']([^"\']+)["\']/is', $html, $cm )
			|| preg_match( '/<link[^>]+href=["\']([^"\']+)["\'][^>]+rel=["\']canonical["\']/is', $html, $cm ) ) {
			$canonical_target = trim( html_entity_decode( $cm[1], ENT_QUOTES, 'UTF-8' ) );
			$canon_cmp        = $canonical_target;
			if ( 0 === strpos( $canon_cmp, '/' ) && 0 !== strpos( $canon_cmp, '//' ) ) {
				$pu = wp_parse_url( $url );
				if ( ! empty( $pu['scheme'] ) && ! empty( $pu['host'] ) ) {
					$canon_cmp = $pu['scheme'] . '://' . $pu['host'] . ( ! empty( $pu['port'] ) ? ':' . $pu['port'] : '' ) . $canon_cmp;
				}
			}
			$url_no_frag   = preg_replace( '/#.*$/', '', $url );
			$canon_no_frag = preg_replace( '/#.*$/', '', $canon_cmp );
			$canonical_ok  = 0 === strcasecmp( untrailingslashit( strtok( (string) $url_no_frag, '?' ) ), untrailingslashit( strtok( (string) $canon_no_frag, '?' ) ) );
		}

		// Strip scripts/styles/comments for H1 (preserve <header class="entry-header"> used by WP themes).
		$h1_scope_html = (string) preg_replace( '/<(script|style|noscript|svg)[^>]*>.*?<\/\1>|<!--.*?-->/is', ' ', $html );
		preg_match_all( '/<h1[^>]*>(.*?)<\/h1>/is', $h1_scope_html, $h1m );
		$h1_txt = ! empty( $h1m[1] ) ? trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( implode( ' ', $h1m[1] ) ), ENT_QUOTES, 'UTF-8' ) ) ) : '';

		// Strip header, footer, nav, aside, scripts/styles & HTML comments to inspect main content for H2s, word count, stale years, FAQs & images.
		$main_html = preg_replace( '/<(header|footer|nav|aside|script|style|noscript|svg)[^>]*>.*?<\/\1>|<!--.*?-->/is', ' ', $html );
		$main_html = is_string( $main_html ) ? $main_html : $html;
		preg_match_all( '/<h2[^>]*>(.*?)<\/h2>/is', $main_html, $h2m );
		preg_match_all( '/<h[23][^>]*>(.*?)<\/h[23]>/is', $main_html, $h23m );
		$h23_txt = ! empty( $h23m[1] ) ? html_entity_decode( wp_strip_all_tags( implode( ' ', $h23m[1] ) ), ENT_QUOTES, 'UTF-8' ) : '';

		$imgs_missing_alt = 0;
		if ( preg_match_all( '/<img\b[^>]*>/i', $main_html, $img_matches ) ) {
			foreach ( $img_matches[0] as $img_tag ) {
				if ( preg_match( '/(?:aria-hidden=["\']true["\']|role=["\'](?:presentation|none)["\'])/i', $img_tag ) ) {
					continue;
				}
				if ( ! preg_match( '/\balt=["\']([^"\']+)["\']/i', $img_tag, $alt_m ) || '' === trim( $alt_m[1] ) ) {
					++$imgs_missing_alt;
				}
			}
		}

		$curr_year         = (int) gmdate( 'Y' );
		$stale_years_list  = array( $curr_year - 3, $curr_year - 2, $curr_year - 1 );
		$head_and_headings = $title . ' ' . $meta_desc . ' ' . $h1_txt . ' ' . $h23_txt;
		$has_curr_year     = (bool) preg_match( '/\b' . $curr_year . '\b/', $head_and_headings );
		$outdated_years    = array();
		if ( preg_match_all( '/\b(' . implode( '|', $stale_years_list ) . ')\b/', $head_and_headings, $ym ) ) {
			$outdated_years = array_values( array_unique( $ym[1] ) );
		}
		$is_outdated_year = ( ! empty( $outdated_years ) && ! $has_curr_year );

		$has_faq_schema  = ( false !== stripos( $html, 'FAQPage' ) );
		$has_faq_section = (bool) preg_match( '/<h[23][^>]*>[^<]*(?:\?|faq|câu hỏi thường gặp|hỏi\s*[&và\-]*\s*đáp)[^<]*<\/h[23]>/iu', $main_html )
			|| (bool) preg_match( '/class=["\'][^"\']*(?:faq|accordion|rank-math-faq|yoast-faq)[^"\']*["\']/i', $main_html );
		$missing_faq     = ( ! $has_faq_schema || ! $has_faq_section );

		$plain_text      = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $main_html ) ) );
		if ( '' === $plain_text ) {
			$clean_html = preg_replace( '/<(script|style|noscript|svg)[^>]*>.*?<\/\1>/is', ' ', $html );
			$plain_text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $clean_html ) ) );
		}
		$word_count      = '' === $plain_text ? 0 : count( preg_split( '/\s+/', $plain_text ) );
		$is_thin_content = ( $status >= 200 && $status < 400 && $word_count > 0 && $word_count < 300 );

		$kw_low      = mb_strtolower( trim( explode( ',', $focus_kw )[0] ?? '' ) );
		$kw_in_title = '' !== $kw_low && false !== mb_strpos( mb_strtolower( $title ), $kw_low );
		$kw_in_h1    = '' !== $kw_low && false !== mb_strpos( mb_strtolower( $h1_txt ), $kw_low );

		// SXO & Conversion readiness signals (from claude-seo seo-sxo & seo-flow Win-stage).
		$cro = self::extract_cro_signals( $html, $main_html );

		return array(
			'http_status'           => $status,
			'noindex'               => $noindex,
			'meta_robots'           => $meta_robots,
			'x_robots'              => $x_robots,
			'canonical_ok'          => $canonical_ok,
			'canonical_target'      => $canonical_target,
			'html_over_2mb'         => $html_over_2mb,
			'title_len'             => mb_strlen( $title ),
			'meta_len'              => mb_strlen( $meta_desc ),
			'meta_echoes_title'     => $meta_echoes_title,
			'h1_count'              => count( $h1m[1] ?? array() ),
			'h2_count'              => count( $h2m[1] ?? array() ),
			'word_count'            => $word_count,
			'is_thin_content'       => $is_thin_content,
			'imgs_missing_alt'      => $imgs_missing_alt,
			'kw_in_title'           => $kw_in_title,
			'kw_in_h1'              => $kw_in_h1,
			'outdated_years'        => $outdated_years,
			'is_outdated_year'      => $is_outdated_year,
			'has_faq_schema'        => $has_faq_schema,
			'has_faq_section'       => $has_faq_section,
			'missing_faq'           => $missing_faq,
			'cta_count'             => $cro['cta_count'],
			'has_above_fold_cta'    => $cro['has_above_fold_cta'],
			'has_whatsapp_or_chat'  => $cro['has_whatsapp_or_chat'],
			'has_booking_form'      => $cro['has_booking_form'],
			'has_pricing_info'      => $cro['has_pricing_info'],
			'has_trust_signals'     => $cro['has_trust_signals'],
			'has_commercial_schema' => $cro['has_commercial_schema'],
		);
	}

	/**
	 * Build a clean body/main HTML string preserving Hero sections (even if wrapped in <header> with <h1>)
	 * while removing <head>, <nav>, <footer>, <aside>, <script>, <style>, <noscript>, <svg>, and comments.
	 */
	public static function extract_body_without_chrome( string $html ): string {
		$body = $html;
		if ( preg_match( '/<body\b[^>]*>(.*?)<\/body>/is', $html, $bm ) ) {
			$body = $bm[1];
		} else {
			$stripped_head = preg_replace( '/<head\b[^>]*>.*?<\/head>/is', ' ', $body );
			if ( is_string( $stripped_head ) ) {
				$body = $stripped_head;
			}
		}
		$stripped_chrome = preg_replace( '/<(footer|nav|aside|script|style|noscript|svg)[^>]*>.*?<\/\1>|<!--.*?-->/is', ' ', $body );
		if ( is_string( $stripped_chrome ) ) {
			$body = $stripped_chrome;
		}
		$stripped_hdr = preg_replace_callback(
			'/<header\b([^>]*)>.*?<\/header>/is',
			static function ( $m ) {
				$chunk = $m[0];
				$attrs = $m[1] ?? '';
				if ( false !== stripos( $chunk, '<h1' ) || preg_match( '/\b(hero|entry-header|page-header|tour-header)\b/i', $attrs ) ) {
					return $chunk;
				}
				return ' ';
			},
			$body
		);
		if ( is_string( $stripped_hdr ) ) {
			$body = $stripped_hdr;
		}
		return $body;
	}

	/**
	 * Extract the lean above-the-fold HTML slice (anchored around <h1> when present, with noisy attributes stripped).
	 */
	private static function get_above_fold_html( string $body_html ): string {
		$lean_res = preg_replace( '/\s+(?:srcset|sizes|style|data-[a-z0-9_-]+)=("[^"]*"|\'[^\']*\')/is', '', $body_html );
		$lean     = is_string( $lean_res ) ? $lean_res : $body_html;
		$start    = 0;
		$h1_pos   = mb_stripos( $lean, '<h1', 0, 'UTF-8' );
		if ( false !== $h1_pos ) {
			$start = max( 0, $h1_pos - 2500 );
		}
		return mb_substr( $lean, $start, 14000, 'UTF-8' );
	}

	/**
	 * Extract SXO & Conversion readiness signals from raw HTML and stripped main HTML.
	 */
	public static function extract_cro_signals( string $html, string $main_html = '' ): array {
		$hero_scope = self::extract_body_without_chrome( $html );
		if ( '' === $main_html ) {
			$main_html = $hero_scope;
		}

		$cta_pattern = '/(<(?:a|button)\b[^>]*>(?:(?!<\/(?:a|button)>).){0,450}(?:book(?:\s+this\s+tour|\s+now)?|reserve|enquire|inquire|quote|whatsapp|zalo|contact|buy|order|check\s+availability|get\s+quote|đặt(?:\s+tour|\s+ngay)?|liên\s+hệ|tư\s+vấn|báo\s+giá|nhận\s+ưu\s+đãi)(?:(?!<\/(?:a|button)>).){0,150}<\/(?:a|button)>|<a\b[^>]*href=["\'](?:[^"\']*#[^"\']*(?:book|form|order|reserve|enquire|contact)[^"\']*|(?:https?:\/\/(?:wa\.me|api\.whatsapp\.com|zalo\.me|m\.me)|tel:)[^"\']*)["\'][^>]*>.*?<\/a>|<input\b[^>]*type=["\']submit["\'][^>]*value=["\'][^"\']*(?:book|reserve|send|submit|enquire|đặt|gửi|tư\s+vấn)[^"\']*["\'][^>]*>)/is';
		$cta_count   = preg_match_all( $cta_pattern, $hero_scope );
		$above_fold  = self::get_above_fold_html( $hero_scope );
		$has_above_fold_cta = (bool) preg_match( $cta_pattern, $above_fold )
			|| (bool) preg_match( '/<form\b(?![^>]*(?:role=["\']search["\']|class=["\'][^"\']*search[^"\']*["\']))[^>]*>/i', $above_fold );

		$has_whatsapp_or_chat = (bool) preg_match( '/(wa\.me|whatsapp|zalo\.me|m\.me|tawk\.to|crisp\.chat|livechat|href=["\']tel:)/i', $html );

		$has_booking_form = false;
		if ( preg_match_all( '/<form\b[^>]*>.*?<\/form>/is', $hero_scope, $form_matches ) ) {
			foreach ( $form_matches[0] as $form_html ) {
				if ( preg_match( '/(?:role=["\']search["\']|class=["\'][^"\']*search[^"\']*["\']|name=["\']s["\'])/i', $form_html ) ) {
					continue;
				}
				if ( preg_match( '/(?:email|phone|tel|name|date|booking|tour|guest|pax|wpcf7|wpforms|fluentform|elementor-form|gravity|gform_wrapper)/i', $form_html ) ) {
					$has_booking_form = true;
					break;
				}
			}
		}
		if ( ! $has_booking_form ) {
			$has_booking_form = (bool) preg_match( '/(?:class|id)=["\'][^"\']*(?:wpcf7|wpforms|fluentform|elementor-form|booking-form|form-booking|tour-booking|gform_wrapper)[^"\']*["\']/i', $hero_scope );
		}

		$has_pricing_info      = (bool) preg_match( '/(?:(?:\$|€|£|US\$)\s*\d|\d[\d.,]*\s*(?:\$|€|£)|(?:\d[\d.,]*)\s*(?:USD|VND|₫|đ)\b|(?:USD|VND)\s*\d|(?:price|giá|bảng giá|từ|from)\s*[:\-]?\s*(?:\$|€|£)?\d|\/\s*(?:pax|person|người|khách))/iu', $hero_scope );
		$has_trust_signals     = (bool) preg_match( '/(tripadvisor|trustpilot|google\s*review|free\s*cancellation|money[\-\s]*back|certified|licensed|hủy\s*miễn\s*phí|cam\s*kết|đánh\s*giá\s*khách|khách\s*hàng\s*nói|AggregateRating|\b\d(?:\.\d)?\s*\/\s*5\b|\(\s*\d[\d,.]*\s*(?:reviews?|đánh\s*giá)\s*\)|\b\d[\d,.]*\+?\s*(?:reviews?|đánh\s*giá)\b)/iu', $html );
		$has_commercial_schema = (bool) preg_match( '/"@type"\s*:\s*"(?:Product|Service|TouristTrip|Offer|LocalBusiness|AggregateRating)"/i', $html );

		return array(
			'cta_count'             => (int) $cta_count,
			'has_above_fold_cta'    => $has_above_fold_cta,
			'has_whatsapp_or_chat'  => $has_whatsapp_or_chat,
			'has_booking_form'      => $has_booking_form,
			'has_pricing_info'      => $has_pricing_info,
			'has_trust_signals'     => $has_trust_signals,
			'has_commercial_schema' => $has_commercial_schema,
		);
	}

	/**
	 * Extract concrete above-the-fold Hero elements (CTAs, prices, trust/review snippets, clean hero text)
	 * so AI prompts and UI never hallucinate that existing hero elements are missing.
	 */
	public static function extract_hero_snapshot( string $html ): array {
		$hero_scope = self::extract_body_without_chrome( $html );
		$above_fold = self::get_above_fold_html( $hero_scope );

		$above_fold_ctas = array();
		if ( preg_match_all( '/<(a|button)\b([^>]*)>(.*?)<\/\1>/is', $above_fold, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$attrs = $m[2] ?? '';
				$text  = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $m[3] ?? '' ), ENT_QUOTES, 'UTF-8' ) ) );
				$href  = '';
				if ( preg_match( '/href=["\']([^"\']+)["\']/i', $attrs, $hm ) ) {
					$href = $hm[1];
				}
				$is_cta = ( '' !== $text && preg_match( '/\b(book|reserve|enquire|inquire|quote|whatsapp|zalo|contact|buy|order|check\s+availability|đặt|liên\s+hệ|tư\s+vấn|báo\s+giá)\b/iu', $text ) )
					|| ( '' !== $href && preg_match( '/(?:#[^"\']*(?:book|form|order|reserve|enquire|contact)|wa\.me|whatsapp|zalo\.me|tel:)/i', $href ) );
				if ( $is_cta && '' !== $text ) {
					$label = '' !== $href ? "{$text} ({$href})" : $text;
					if ( ! in_array( $label, $above_fold_ctas, true ) ) {
						$above_fold_ctas[] = $label;
					}
					if ( count( $above_fold_ctas ) >= 5 ) {
						break;
					}
				}
			}
		}

		$spaced_above_fold = str_replace( '><', '> <', $above_fold );
		$hero_plain        = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $spaced_above_fold ), ENT_QUOTES, 'UTF-8' ) ) );

		$price_snippets = array();
		if ( preg_match_all( '/(?:(?:from|từ|price|giá)\s*[:\-]?\s*)?(?:\$|€|£|US\$)\s*\d[\d.,]*|(?:USD|VND)\s*\d[\d.,]*|\d[\d.,]*\s*(?:USD|VND|₫)/iu', $hero_plain, $pm ) ) {
			foreach ( $pm[0] as $p_str ) {
				$p_str = trim( $p_str );
				if ( ! in_array( $p_str, $price_snippets, true ) ) {
					$price_snippets[] = $p_str;
				}
				if ( count( $price_snippets ) >= 3 ) {
					break;
				}
			}
		}

		$trust_snippets = array();
		if ( preg_match_all( '/\b\d(?:\.\d)?\s*\/\s*5(?:\s*[-–—]?\s*\(\s*\d[\d,.]*\s*(?:reviews?|đánh\s*giá)\s*\))?|\b\d[\d,.]*\+?\s*(?:reviews?|đánh\s*giá)\b|free\s+cancellation|hủy\s+miễn\s+phí/iu', $hero_plain, $tm ) ) {
			foreach ( $tm[0] as $t_str ) {
				$t_str = trim( $t_str );
				if ( ! in_array( $t_str, $trust_snippets, true ) ) {
					$trust_snippets[] = $t_str;
				}
				if ( count( $trust_snippets ) >= 3 ) {
					break;
				}
			}
		}

		return array(
			'above_fold_ctas' => $above_fold_ctas,
			'price_snippets'  => $price_snippets,
			'trust_snippets'  => $trust_snippets,
			'above_fold_text' => mb_substr( $hero_plain, 0, 1200 ),
		);
	}
}
