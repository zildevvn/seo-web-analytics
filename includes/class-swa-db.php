<?php
/**
 * Database schema and query helpers for SEO Web Analytics.
 */

if (!defined('ABSPATH')) {
	exit;
}

class SWA_DB
{

	/**
	 * Get links table name.
	 */
	public static function links_table(): string
	{
		global $wpdb;
		return $wpdb->prefix . 'swa_links';
	}

	/**
	 * Get metrics table name.
	 */
	public static function metrics_table(): string
	{
		global $wpdb;
		return $wpdb->prefix . 'swa_metrics';
	}

	/**
	 * Get queries table name.
	 */
	public static function queries_table(): string
	{
		global $wpdb;
		return $wpdb->prefix . 'swa_queries';
	}

	/**
	 * Get action plan table name.
	 */
	public static function actions_table(): string
	{
		global $wpdb;
		return $wpdb->prefix . 'swa_actions';
	}

	/**
	 * Get bot crawl logs table name.
	 */
	public static function bot_logs_table(): string
	{
		global $wpdb;
		return $wpdb->prefix . 'swa_bot_logs';
	}

	/**
	 * Create or update custom tables using dbDelta.
	 */
	public static function create_tables(): void
	{
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$links_table = self::links_table();
		$metrics_table = self::metrics_table();
		$queries_table = self::queries_table();
		$actions_table = self::actions_table();
		$bot_logs_table = self::bot_logs_table();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql_links = "CREATE TABLE {$links_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			site_id BIGINT(20) UNSIGNED NOT NULL,
			url VARCHAR(2048) NOT NULL,
			url_hash CHAR(32) NOT NULL,
			path VARCHAR(1024) NOT NULL DEFAULT '/',
			label VARCHAR(255) NOT NULL DEFAULT '',
			primary_keyword VARCHAR(255) NOT NULL DEFAULT '',
			target_intent VARCHAR(32) NOT NULL DEFAULT '',
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			last_synced_at DATETIME NULL DEFAULT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY site_url_hash (site_id, url_hash),
			KEY site_id (site_id),
			KEY path_idx (path(191))
		) {$charset_collate};";

		$sql_metrics = "CREATE TABLE {$metrics_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			site_id BIGINT(20) UNSIGNED NOT NULL,
			link_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			metric_date DATE NOT NULL,
			gsc_clicks INT(11) NOT NULL DEFAULT 0,
			gsc_impressions INT(11) NOT NULL DEFAULT 0,
			gsc_ctr DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
			gsc_position DECIMAL(8,2) NOT NULL DEFAULT 0.00,
			ga4_sessions INT(11) NOT NULL DEFAULT 0,
			ga4_engaged_sessions INT(11) NOT NULL DEFAULT 0,
			ga4_engagement_rate DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
			ga4_avg_engagement_time DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			ga4_key_events INT(11) NOT NULL DEFAULT 0,
			ga4_revenue DECIMAL(14,2) NOT NULL DEFAULT 0.00,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY site_link_date (site_id, link_id, metric_date),
			KEY site_date (site_id, metric_date),
			KEY link_date (link_id, metric_date)
		) {$charset_collate};";

		$sql_queries = "CREATE TABLE {$queries_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			site_id BIGINT(20) UNSIGNED NOT NULL,
			link_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			period_days SMALLINT(5) UNSIGNED NOT NULL DEFAULT 28,
			query VARCHAR(512) NOT NULL,
			query_hash CHAR(32) NOT NULL,
			page_url VARCHAR(2048) NOT NULL DEFAULT '',
			page_hash CHAR(32) NOT NULL,
			curr_clicks INT(11) NOT NULL DEFAULT 0,
			curr_impressions INT(11) NOT NULL DEFAULT 0,
			curr_ctr DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
			curr_position DECIMAL(8,2) NOT NULL DEFAULT 0.00,
			prev_clicks INT(11) NOT NULL DEFAULT 0,
			prev_impressions INT(11) NOT NULL DEFAULT 0,
			prev_position DECIMAL(8,2) NOT NULL DEFAULT 0.00,
			intent VARCHAR(30) NOT NULL DEFAULT 'informational',
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY site_period_qp (site_id, period_days, query_hash, page_hash),
			KEY site_period (site_id, period_days),
			KEY link_period (link_id, period_days),
			KEY query_hash_idx (query_hash)
		) {$charset_collate};";

		$sql_actions = "CREATE TABLE {$actions_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			site_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			priority VARCHAR(5) NOT NULL DEFAULT 'P2',
			status VARCHAR(20) NOT NULL DEFAULT 'todo',
			title VARCHAR(512) NOT NULL,
			evidence TEXT NULL,
			target_url VARCHAR(2048) NOT NULL DEFAULT '',
			target_query VARCHAR(512) NOT NULL DEFAULT '',
			cause TEXT NULL,
			solution TEXT NULL,
			expected_kpi VARCHAR(255) NOT NULL DEFAULT '',
			measurement_method TEXT NULL,
			baseline_json TEXT NULL,
			completed_at DATETIME NULL DEFAULT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY site_status (site_id, status),
			KEY priority_idx (priority)
		) {$charset_collate};";

		$sql_bot_logs = "CREATE TABLE {$bot_logs_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			site_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			bot_name VARCHAR(64) NOT NULL,
			bot_group VARCHAR(32) NOT NULL DEFAULT 'ai_search',
			url_path VARCHAR(1024) NOT NULL DEFAULT '/',
			full_url VARCHAR(2048) NOT NULL DEFAULT '',
			http_status SMALLINT(5) UNSIGNED NOT NULL DEFAULT 200,
			user_agent VARCHAR(512) NOT NULL DEFAULT '',
			source VARCHAR(24) NOT NULL DEFAULT 'wp_hook',
			crawled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY site_bot_date (site_id, bot_name, crawled_at),
			KEY site_path (site_id, url_path(191)),
			KEY crawled_at (crawled_at)
		) {$charset_collate};";

		dbDelta($sql_links);
		dbDelta($sql_metrics);
		dbDelta($sql_queries);
		dbDelta($sql_actions);
		dbDelta($sql_bot_logs);

		update_option('swa_db_version', SWA_VERSION);
	}

	/**
	 * Normalize a URL into a consistent path and hash.
	 */
	public static function normalize_url(string $raw_url, string $base_domain = ''): array
	{
		$raw_url = trim($raw_url);
		if ('' === $raw_url) {
			return array();
		}

		// Allow entering relative path if base_domain is provided.
		if (0 === strpos($raw_url, '/') && '' !== $base_domain) {
			$raw_url = rtrim($base_domain, '/') . $raw_url;
		} elseif (!preg_match('#^https?://#i', $raw_url)) {
			$raw_url = 'https://' . ltrim($raw_url, '/');
		}

		$parsed = wp_parse_url($raw_url);
		if (empty($parsed['host'])) {
			return array();
		}

		$scheme = strtolower($parsed['scheme'] ?? 'https');
		$host = strtolower($parsed['host']);
		$path = $parsed['path'] ?? '/';
		$path = '/' . ltrim($path, '/');
		if ('/' !== $path) {
			$path = rtrim($path, '/');
		}
		$query = '';
		if (!empty($parsed['query'])) {
			$clean_q = self::strip_tracking_query_params((string) $parsed['query']);
			$query = '' !== $clean_q ? '?' . $clean_q : '';
		}

		$clean_url = $scheme . '://' . $host . $path . $query;
		$full_path = $path . $query;

		return array(
			'url' => $clean_url,
			'url_hash' => md5(strtolower($clean_url)),
			'path' => $full_path,
		);
	}

	/**
	 * Strip known search/ads/social tracking query parameters while preserving functional params.
	 */
	public static function strip_tracking_query_params(string $query_string): string
	{
		if ('' === $query_string) {
			return '';
		}

		parse_str($query_string, $params);
		if (!is_array($params) || empty($params)) {
			return '';
		}

		$tracking_keys = array(
			'ved', 'ictx', 'usg', 'ei', 'sa', 'opi', 'sca_esv', 'source', 'cd', 'cad', 'uact',
			'srsltid', 'gclid', 'gbraid', 'wbraid', 'dclid', 'fbclid', 'msclkid', 'yclid',
			'ttclid', 'li_fat_id', 'mc_cid', 'mc_eid', '_ga', '_gl', 'ref', 'referrer',
		);

		foreach (array_keys($params) as $k) {
			$kl = strtolower((string) $k);
			if (0 === strpos($kl, 'utm_') || in_array($kl, $tracking_keys, true)) {
				unset($params[$k]);
			}
		}

		return empty($params) ? '' : http_build_query($params);
	}

	/**
	 * Sync bulk URLs for a site_id from textarea input.
	 *
	 * @return array{added:int, removed:int, total:int}
	 */
	public static function sync_site_links(int $site_id, array $raw_urls, string $base_domain = ''): array
	{
		global $wpdb;
		$table = self::links_table();

		$normalized_map = array();
		foreach ($raw_urls as $line) {
			$norm = self::normalize_url((string) $line, $base_domain);
			if (!empty($norm)) {
				$normalized_map[$norm['url_hash']] = $norm;
			}
		}

		$existing = $wpdb->get_results(
			$wpdb->prepare("SELECT id, url_hash FROM {$table} WHERE site_id = %d", $site_id),
			OBJECT_K
		);

		$existing_hashes = array();
		if ($existing) {
			foreach ($existing as $row) {
				$existing_hashes[$row->url_hash] = (int) $row->id;
			}
		}

		$added = 0;
		$removed = 0;

		foreach ($normalized_map as $hash => $item) {
			if (isset($existing_hashes[$hash])) {
				$wpdb->update(
					$table,
					array(
						'url' => $item['url'],
						'path' => $item['path'],
						'status' => 'active',
					),
					array('id' => $existing_hashes[$hash]),
					array('%s', '%s', '%s'),
					array('%d')
				);
			} else {
				$inserted = $wpdb->insert(
					$table,
					array(
						'site_id' => $site_id,
						'url' => $item['url'],
						'url_hash' => $item['url_hash'],
						'path' => $item['path'],
						'status' => 'active',
					),
					array('%d', '%s', '%s', '%s', '%s')
				);
				if ($inserted) {
					$added++;
				}
			}
		}

		// Delete URLs removed from the list (along with their link-level metrics).
		$metrics_table = self::metrics_table();
		foreach ($existing_hashes as $hash => $link_id) {
			if (!isset($normalized_map[$hash])) {
				$wpdb->delete($table, array('id' => $link_id), array('%d'));
				$wpdb->delete($metrics_table, array('link_id' => $link_id), array('%d'));
				$removed++;
			}
		}

		return array(
			'added' => $added,
			'removed' => $removed,
			'total' => count($normalized_map),
		);
	}

	/**
	 * Get all active links for a site (or all sites if $site_id === 0).
	 */
	public static function get_site_links(int $site_id = 0): array
	{
		global $wpdb;
		$table = self::links_table();

		if ($site_id > 0) {
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE site_id = %d AND status = 'active' ORDER BY id ASC",
					$site_id
				)
			);
		}

		return $wpdb->get_results("SELECT * FROM {$table} WHERE status = 'active' ORDER BY site_id ASC, id ASC");
	}

	/**
	 * Upsert a daily metric row.
	 * Note: link_id = 0 represents site-wide aggregate metrics.
	 */
	public static function upsert_metric(array $data): void
	{
		global $wpdb;
		$table = self::metrics_table();

		$sql = $wpdb->prepare(
			"INSERT INTO {$table} (
				site_id, link_id, metric_date,
				gsc_clicks, gsc_impressions, gsc_ctr, gsc_position,
				ga4_sessions, ga4_engaged_sessions, ga4_engagement_rate,
				ga4_avg_engagement_time, ga4_key_events, ga4_revenue, updated_at
			) VALUES (
				%d, %d, %s,
				%d, %d, %f, %f,
				%d, %d, %f,
				%f, %d, %f, %s
			)
			ON DUPLICATE KEY UPDATE
				gsc_clicks = VALUES(gsc_clicks),
				gsc_impressions = VALUES(gsc_impressions),
				gsc_ctr = VALUES(gsc_ctr),
				gsc_position = VALUES(gsc_position),
				ga4_sessions = VALUES(ga4_sessions),
				ga4_engaged_sessions = VALUES(ga4_engaged_sessions),
				ga4_engagement_rate = VALUES(ga4_engagement_rate),
				ga4_avg_engagement_time = VALUES(ga4_avg_engagement_time),
				ga4_key_events = VALUES(ga4_key_events),
				ga4_revenue = VALUES(ga4_revenue),
				updated_at = VALUES(updated_at)",
			(int) $data['site_id'],
			(int) $data['link_id'],
			$data['metric_date'],
			(int) ($data['gsc_clicks'] ?? 0),
			(int) ($data['gsc_impressions'] ?? 0),
			(float) ($data['gsc_ctr'] ?? 0),
			(float) ($data['gsc_position'] ?? 0),
			(int) ($data['ga4_sessions'] ?? 0),
			(int) ($data['ga4_engaged_sessions'] ?? 0),
			(float) ($data['ga4_engagement_rate'] ?? 0),
			(float) ($data['ga4_avg_engagement_time'] ?? 0),
			(int) ($data['ga4_key_events'] ?? 0),
			(float) ($data['ga4_revenue'] ?? 0),
			current_time('mysql')
		);

		$wpdb->query($sql);
	}

	/**
	 * Query aggregated site-wide KPIs for a date range.
	 * Uses link_id = 0 if available; falls back to summing tracked links.
	 */
	public static function get_overview_kpis(int $site_id, string $start_date, string $end_date): array
	{
		global $wpdb;
		$table = self::metrics_table();

		$where_site = $site_id > 0 ? $wpdb->prepare('AND site_id = %d', $site_id) : '';

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COALESCE(SUM(gsc_clicks), 0) AS clicks,
					COALESCE(SUM(gsc_impressions), 0) AS impressions,
					COALESCE(AVG(NULLIF(gsc_position, 0)), 0) AS avg_position,
					COALESCE(SUM(ga4_sessions), 0) AS sessions,
					COALESCE(SUM(ga4_engaged_sessions), 0) AS engaged_sessions,
					COALESCE(AVG(NULLIF(ga4_avg_engagement_time, 0)), 0) AS avg_engagement_time,
					COALESCE(SUM(ga4_key_events), 0) AS key_events,
					COALESCE(SUM(ga4_revenue), 0) AS revenue
				FROM {$table}
				WHERE link_id = 0 {$where_site} AND metric_date BETWEEN %s AND %s",
				$start_date,
				$end_date
			),
			ARRAY_A
		);

		$clicks = (int) ($row['clicks'] ?? 0);
		$impressions = (int) ($row['impressions'] ?? 0);
		$sessions = (int) ($row['sessions'] ?? 0);
		$engaged = (int) ($row['engaged_sessions'] ?? 0);

		return array(
			'clicks' => $clicks,
			'impressions' => $impressions,
			'ctr' => $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0,
			'position' => round((float) ($row['avg_position'] ?? 0), 1),
			'sessions' => $sessions,
			'engaged_sessions' => $engaged,
			'engagement_rate' => $sessions > 0 ? round(($engaged / $sessions) * 100, 2) : 0.0,
			'avg_engagement_time' => round((float) ($row['avg_engagement_time'] ?? 0), 1),
			'key_events' => (int) ($row['key_events'] ?? 0),
			'revenue' => round((float) ($row['revenue'] ?? 0), 2),
		);
	}

	/**
	 * Query daily trend series for Executive Overview or a specific link.
	 */
	public static function get_daily_trend(int $site_id, string $start_date, string $end_date, int $link_id = 0): array
	{
		global $wpdb;
		$table = self::metrics_table();

		$where_site = $site_id > 0 ? $wpdb->prepare('AND site_id = %d', $site_id) : '';

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					metric_date,
					COALESCE(SUM(gsc_clicks), 0) AS clicks,
					COALESCE(SUM(gsc_impressions), 0) AS impressions,
					COALESCE(AVG(NULLIF(gsc_position, 0)), 0) AS position,
					COALESCE(SUM(ga4_sessions), 0) AS sessions,
					COALESCE(SUM(ga4_engaged_sessions), 0) AS engaged_sessions,
					COALESCE(SUM(ga4_key_events), 0) AS key_events,
					COALESCE(SUM(ga4_revenue), 0) AS revenue
				FROM {$table}
				WHERE link_id = %d {$where_site} AND metric_date BETWEEN %s AND %s
				GROUP BY metric_date
				ORDER BY metric_date ASC",
				$link_id,
				$start_date,
				$end_date
			),
			ARRAY_A
		);
	}

	/**
	 * Query aggregated metrics per tracked link for current & previous periods.
	 */
	public static function get_links_performance(
		int $site_id,
		string $start_date,
		string $end_date,
		string $prev_start,
		string $prev_end
	): array {
		global $wpdb;
		$links_table = self::links_table();
		$metrics_table = self::metrics_table();

		$where_site = $site_id > 0 ? $wpdb->prepare('WHERE l.site_id = %d AND l.status = %s', $site_id, 'active') : $wpdb->prepare('WHERE l.status = %s', 'active');

		$sql = $wpdb->prepare(
			"SELECT
				l.id,
				l.site_id,
				l.url,
				l.path,
				l.label,
				l.primary_keyword,
				l.target_intent,
				l.last_synced_at,
				COALESCE(SUM(CASE WHEN m.metric_date BETWEEN %s AND %s THEN m.gsc_clicks ELSE 0 END), 0) AS curr_clicks,
				COALESCE(SUM(CASE WHEN m.metric_date BETWEEN %s AND %s THEN m.gsc_impressions ELSE 0 END), 0) AS curr_impressions,
				COALESCE(AVG(CASE WHEN m.metric_date BETWEEN %s AND %s AND m.gsc_position > 0 THEN m.gsc_position ELSE NULL END), 0) AS curr_position,
				COALESCE(SUM(CASE WHEN m.metric_date BETWEEN %s AND %s THEN m.ga4_sessions ELSE 0 END), 0) AS curr_sessions,
				COALESCE(SUM(CASE WHEN m.metric_date BETWEEN %s AND %s THEN m.ga4_engaged_sessions ELSE 0 END), 0) AS curr_engaged_sessions,
				COALESCE(AVG(CASE WHEN m.metric_date BETWEEN %s AND %s AND m.ga4_avg_engagement_time > 0 THEN m.ga4_avg_engagement_time ELSE NULL END), 0) AS curr_avg_time,
				COALESCE(SUM(CASE WHEN m.metric_date BETWEEN %s AND %s THEN m.ga4_key_events ELSE 0 END), 0) AS curr_key_events,
				COALESCE(SUM(CASE WHEN m.metric_date BETWEEN %s AND %s THEN m.ga4_revenue ELSE 0 END), 0) AS curr_revenue,

				COALESCE(SUM(CASE WHEN m.metric_date BETWEEN %s AND %s THEN m.gsc_clicks ELSE 0 END), 0) AS prev_clicks,
				COALESCE(SUM(CASE WHEN m.metric_date BETWEEN %s AND %s THEN m.gsc_impressions ELSE 0 END), 0) AS prev_impressions,
				COALESCE(AVG(CASE WHEN m.metric_date BETWEEN %s AND %s AND m.gsc_position > 0 THEN m.gsc_position ELSE NULL END), 0) AS prev_position,
				COALESCE(SUM(CASE WHEN m.metric_date BETWEEN %s AND %s THEN m.ga4_sessions ELSE 0 END), 0) AS prev_sessions
			FROM {$links_table} l
			LEFT JOIN {$metrics_table} m ON m.link_id = l.id AND m.metric_date BETWEEN %s AND %s
			{$where_site}
			GROUP BY l.id
			ORDER BY curr_clicks DESC, curr_sessions DESC, l.id ASC",
			$start_date,
			$end_date,
			$start_date,
			$end_date,
			$start_date,
			$end_date,
			$start_date,
			$end_date,
			$start_date,
			$end_date,
			$start_date,
			$end_date,
			$start_date,
			$end_date,
			$start_date,
			$end_date,
			$prev_start,
			$prev_end,
			$prev_start,
			$prev_end,
			$prev_start,
			$prev_end,
			$prev_start,
			$prev_end,
			$prev_start,
			$end_date
		);

		return $wpdb->get_results($sql, ARRAY_A);
	}

	/**
	 * Replace cached queries for a given site_id & period_days.
	 */
	public static function replace_site_queries(int $site_id, int $period_days, array $rows): void
	{
		global $wpdb;
		$table = self::queries_table();

		$wpdb->delete(
			$table,
			array(
				'site_id' => $site_id,
				'period_days' => $period_days,
			),
			array('%d', '%d')
		);

		$now = current_time('mysql');
		foreach ($rows as $row) {
			$wpdb->insert(
				$table,
				array(
					'site_id' => $site_id,
					'link_id' => (int) ($row['link_id'] ?? 0),
					'period_days' => $period_days,
					'query' => (string) $row['query'],
					'query_hash' => (string) $row['query_hash'],
					'page_url' => (string) $row['page_url'],
					'page_hash' => (string) $row['page_hash'],
					'curr_clicks' => (int) ($row['curr_clicks'] ?? 0),
					'curr_impressions' => (int) ($row['curr_impressions'] ?? 0),
					'curr_ctr' => (float) ($row['curr_ctr'] ?? 0),
					'curr_position' => (float) ($row['curr_position'] ?? 0),
					'prev_clicks' => (int) ($row['prev_clicks'] ?? 0),
					'prev_impressions' => (int) ($row['prev_impressions'] ?? 0),
					'prev_position' => (float) ($row['prev_position'] ?? 0),
					'intent' => (string) ($row['intent'] ?? 'informational'),
					'updated_at' => $now,
				),
				array('%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%f', '%f', '%d', '%d', '%f', '%s', '%s')
			);
		}
	}

	/**
	 * Get cached queries for a site (or all sites) and period_days.
	 */
	public static function get_site_queries(int $site_id, int $period_days): array
	{
		global $wpdb;
		$table = self::queries_table();

		if ($site_id > 0) {
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE site_id = %d AND period_days = %d ORDER BY curr_clicks DESC, curr_impressions DESC",
					$site_id,
					$period_days
				),
				ARRAY_A
			);
		}

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE period_days = %d ORDER BY curr_clicks DESC, curr_impressions DESC",
				$period_days
			),
			ARRAY_A
		);
	}

	/**
	 * Get SEO Action Plan tasks.
	 */
	public static function get_actions(int $site_id = 0): array
	{
		global $wpdb;
		$table = self::actions_table();

		if ($site_id > 0) {
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE site_id = %d OR site_id = 0 ORDER BY FIELD(status, 'rework', 'in_progress', 'todo', 'done', 'closed'), FIELD(priority, 'P1', 'P2', 'P3', 'P4'), id DESC",
					$site_id
				),
				ARRAY_A
			);
		}

		return $wpdb->get_results(
			"SELECT * FROM {$table} ORDER BY FIELD(status, 'rework', 'in_progress', 'todo', 'done', 'closed'), FIELD(priority, 'P1', 'P2', 'P3', 'P4'), id DESC",
			ARRAY_A
		);
	}

	/**
	 * Build a canonical deduplication key for an SEO Action Plan task so duplicate
	 * tasks are prevented even if volatile query lists, priorities, or trailing slashes change.
	 */
	public static function get_action_dedup_key(array $task): string
	{
		$site_id = absint($task['site_id'] ?? 0);
		$title   = trim((string) ($task['title'] ?? ''));
		$t_low   = mb_strtolower(preg_replace('/\s+/u', ' ', $title));
		$url     = trim((string) ($task['target_url'] ?? ''));
		$norm_p  = '';
		if ('' !== $url) {
			$path   = (string) wp_parse_url($url, PHP_URL_PATH);
			$norm_p = '/' . trim($path, '/');
			$norm_p = '/' === $norm_p ? '/' : strtolower($norm_p);
		}
		$query = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) ($task['target_query'] ?? ''))));

		if (0 === mb_strpos($t_low, '[internal link]')) {
			return md5($site_id . '|internal_link|' . $t_low);
		}
		if (0 === mb_strpos($t_low, '[cro/sxo]')) {
			return md5($site_id . '|cro|' . ('' !== $norm_p ? $norm_p : $t_low));
		}
		if (0 === mb_strpos($t_low, 'suy giảm traffic nghiêm trọng')) {
			return md5($site_id . '|declining|' . ('' !== $norm_p ? $norm_p : $t_low));
		}
		if (false !== mb_strpos($t_low, 'keyword mapping') || false !== mb_strpos($t_low, 'focus keyword')) {
			return md5($site_id . '|kw_mapping|' . ('' !== $norm_p ? $norm_p : $t_low));
		}
		if (0 === mb_strpos($t_low, '[technical]') || 0 === mb_strpos($t_low, '[geo]')) {
			return md5($site_id . '|prefixed|' . $t_low . '|' . $norm_p);
		}
		if ('' !== $norm_p && '' !== $query) {
			$head = trim((string) strtok($t_low, ':'));
			return md5($site_id . '|q_url|' . $head . '|' . $norm_p . '|' . $query);
		}
		return md5($site_id . '|title|' . $t_low . '|' . $norm_p);
	}

	/**
	 * Remove duplicate SEO Action Plan tasks from the database, keeping the highest-progress row
	 * (closed > done > in_progress > newest todo) per canonical dedup key.
	 */
	public static function deduplicate_actions(int $site_id = 0): int
	{
		global $wpdb;
		$table = self::actions_table();
		$rows  = $site_id > 0
			? $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE site_id = %d ORDER BY id DESC", $site_id), ARRAY_A)
			: $wpdb->get_results("SELECT * FROM {$table} ORDER BY id DESC", ARRAY_A);

		if (empty($rows) || !is_array($rows)) {
			return 0;
		}

		$rank_map = array('closed' => 5, 'done' => 4, 'rework' => 3, 'in_progress' => 2, 'todo' => 1);
		$grouped  = array();
		foreach ($rows as $row) {
			$k = self::get_action_dedup_key($row);
			$grouped[$k][] = $row;
		}

		$delete_ids = array();
		foreach ($grouped as $items) {
			if (count($items) < 2) {
				continue;
			}
			usort(
				$items,
				static function ($a, $b) use ($rank_map) {
					$ra = $rank_map[$a['status'] ?? 'todo'] ?? 0;
					$rb = $rank_map[$b['status'] ?? 'todo'] ?? 0;
					if ($rb !== $ra) {
						return $rb <=> $ra;
					}
					return (int) ($b['id'] ?? 0) <=> (int) ($a['id'] ?? 0);
				}
			);
			foreach (array_slice($items, 1) as $dup) {
				$did = absint($dup['id'] ?? 0);
				if ($did > 0) {
					$delete_ids[] = $did;
				}
			}
		}

		if (empty($delete_ids)) {
			return 0;
		}

		$placeholders = implode(',', array_fill(0, count($delete_ids), '%d'));
		$deleted      = $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE id IN ({$placeholders})", ...$delete_ids));
		return is_numeric($deleted) ? (int) $deleted : count($delete_ids);
	}

	/**
	 * Remove existing SEO Action Plan tasks targeting non-SEO system/utility or noindex URLs.
	 */
	public static function purge_non_seo_actions(int $site_id = 0): int
	{
		global $wpdb;
		$table = self::actions_table();
		$rows  = $site_id > 0
			? $wpdb->get_results($wpdb->prepare("SELECT id, target_url FROM {$table} WHERE site_id = %d", $site_id), ARRAY_A)
			: $wpdb->get_results("SELECT id, target_url FROM {$table}", ARRAY_A);

		if (empty($rows) || !is_array($rows)) {
			return 0;
		}

		$delete_ids = array();
		foreach ($rows as $row) {
			$url = trim((string) ($row['target_url'] ?? ''));
			if ('' === $url) {
				continue;
			}
			$is_excluded = class_exists('SWA_Sync')
				? SWA_Sync::is_non_seo_or_noindex_path($url, $url)
				: (bool) preg_match('#/(cart|checkout|my-account|account|login|wp-login(?:\.php)?|register|lost-password|thank-you|thanks|order-received|order-pay|booking-confirmation|payment|privacy-policy|cookie-policy)(/|$)#i', (string) wp_parse_url($url, PHP_URL_PATH));
			if ($is_excluded) {
				$did = absint($row['id'] ?? 0);
				if ($did > 0) {
					$delete_ids[] = $did;
				}
			}
		}

		if (empty($delete_ids)) {
			return 0;
		}

		$placeholders = implode(',', array_fill(0, count($delete_ids), '%d'));
		$deleted      = $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE id IN ({$placeholders})", ...$delete_ids));
		return is_numeric($deleted) ? (int) $deleted : count($delete_ids);
	}

	/**
	 * Insert or update an SEO Action Plan task (with canonical deduplication guard).
	 */
	public static function save_action(array $data): int
	{
		global $wpdb;
		$table = self::actions_table();
		$now = current_time('mysql');
		$id = absint($data['id'] ?? 0);

		$fields = array(
			'site_id' => absint($data['site_id'] ?? 0),
			'priority' => in_array($data['priority'] ?? '', array('P1', 'P2', 'P3', 'P4'), true) ? $data['priority'] : 'P2',
			'status' => in_array($data['status'] ?? '', array('todo', 'in_progress', 'rework', 'done', 'closed'), true) ? $data['status'] : 'todo',
			'title' => sanitize_text_field($data['title'] ?? ''),
			'evidence' => sanitize_textarea_field($data['evidence'] ?? ''),
			'target_url' => esc_url_raw($data['target_url'] ?? ''),
			'target_query' => sanitize_text_field($data['target_query'] ?? ''),
			'cause' => sanitize_textarea_field($data['cause'] ?? ''),
			'solution' => sanitize_textarea_field($data['solution'] ?? ''),
			'expected_kpi' => sanitize_text_field($data['expected_kpi'] ?? ''),
			'measurement_method' => sanitize_textarea_field($data['measurement_method'] ?? ''),
			'baseline_json' => is_string($data['baseline_json'] ?? '') ? $data['baseline_json'] : '',
			'updated_at' => $now,
		);

		// DB-level dedup guard: when inserting a new task (id = 0), reuse/protect any existing matching task.
		if (0 === $id) {
			$dedup_key = self::get_action_dedup_key($fields);
			$site_rows = $wpdb->get_results(
				$wpdb->prepare("SELECT * FROM {$table} WHERE site_id = %d ORDER BY id DESC", $fields['site_id']),
				ARRAY_A
			);
			foreach ((is_array($site_rows) ? $site_rows : array()) as $sr) {
				if (self::get_action_dedup_key($sr) === $dedup_key) {
					$sr_status = (string) ($sr['status'] ?? 'todo');
					$sr_id     = absint($sr['id'] ?? 0);
					if (in_array($sr_status, array('done', 'closed'), true)) {
						return $sr_id;
					}
					$id = $sr_id;
					$fields['status'] = $sr_status;
					if (empty($fields['baseline_json']) && !empty($sr['baseline_json'])) {
						$fields['baseline_json'] = (string) $sr['baseline_json'];
					}
					break;
				}
			}
		}

		if ('done' === $fields['status']) {
			$fields['completed_at'] = $now;
		} elseif ('closed' === $fields['status']) {
			$existing = $id > 0 ? self::get_action($id) : null;
			$fields['completed_at'] = !empty($existing['completed_at']) ? $existing['completed_at'] : $now;
		}

		if ($id > 0) {
			$wpdb->update($table, $fields, array('id' => $id));
			return $id;
		}

		$fields['created_at'] = $now;
		$wpdb->insert($table, $fields);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Get a single SEO Action Plan task by ID.
	 */
	public static function get_action(int $id): ?array
	{
		global $wpdb;
		if ($id <= 0) {
			return null;
		}
		$table = self::actions_table();
		$row = $wpdb->get_row(
			$wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id),
			ARRAY_A
		);
		return is_array($row) ? $row : null;
	}

	/**
	 * Update task status quickly.
	 */
	public static function update_action_status(int $id, string $status): bool
	{
		global $wpdb;
		if (!in_array($status, array('todo', 'in_progress', 'rework', 'done', 'closed'), true)) {
			return false;
		}
		$now = current_time('mysql');
		$completed_at = null;
		if ('done' === $status) {
			$completed_at = $now;
		} elseif ('closed' === $status) {
			$existing = self::get_action($id);
			$completed_at = !empty($existing['completed_at']) ? $existing['completed_at'] : $now;
		}
		$fields = array(
			'status' => $status,
			'updated_at' => $now,
			'completed_at' => $completed_at,
		);
		return false !== $wpdb->update(self::actions_table(), $fields, array('id' => $id));
	}

	/**
	 * Re-open a task with refreshed diagnosis (cause & solution) after failed post-fix check.
	 */
	public static function reopen_action(int $id, string $cause, string $solution, string $status = 'rework'): bool
	{
		global $wpdb;
		if ($id <= 0 || !in_array($status, array('todo', 'in_progress', 'rework'), true)) {
			return false;
		}
		$fields = array(
			'status' => $status,
			'cause' => sanitize_textarea_field($cause),
			'solution' => sanitize_textarea_field($solution),
			'completed_at' => null,
			'updated_at' => current_time('mysql'),
		);
		return false !== $wpdb->update(self::actions_table(), $fields, array('id' => $id));
	}

	/**
	 * Delete an action task.
	 */
	public static function delete_action(int $id): bool
	{
		global $wpdb;
		return false !== $wpdb->delete(self::actions_table(), array('id' => $id), array('%d'));
	}

	/**
	 * Insert a bot crawl log row.
	 */
	public static function insert_bot_log(array $data): bool
	{
		global $wpdb;
		$table = self::bot_logs_table();

		$res = $wpdb->insert(
			$table,
			array(
				'site_id' => (int) ($data['site_id'] ?? 0),
				'bot_name' => substr(sanitize_text_field((string) ($data['bot_name'] ?? '')), 0, 64),
				'bot_group' => substr(sanitize_text_field((string) ($data['bot_group'] ?? 'ai_search')), 0, 32),
				'url_path' => substr((string) ($data['url_path'] ?? '/'), 0, 1024),
				'full_url' => substr(esc_url_raw((string) ($data['full_url'] ?? '')), 0, 2048),
				'http_status' => max(0, min(599, (int) ($data['http_status'] ?? 200))),
				'user_agent' => substr(sanitize_text_field((string) ($data['user_agent'] ?? '')), 0, 512),
				'source' => substr(sanitize_text_field((string) ($data['source'] ?? 'wp_hook')), 0, 24),
				'crawled_at' => !empty($data['crawled_at']) ? (string) $data['crawled_at'] : current_time('mysql'),
			),
			array('%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s')
		);

		return false !== $res;
	}

	/**
	 * Get aggregated bot crawl logs summary for a site within $days.
	 */
	public static function get_bot_logs_summary(int $site_id, int $days = 30): array
	{
		global $wpdb;
		$table = self::bot_logs_table();
		$since = gmdate('Y-m-d H:i:s', time() - (max(1, $days) * DAY_IN_SECONDS));
		$site_where = $wpdb->prepare('(site_id = %d OR site_id = 0)', $site_id);

		// Per-bot summary.
		$by_bot = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT bot_name, bot_group,
					COUNT(*) AS total_crawls,
					COUNT(DISTINCT url_path) AS unique_urls,
					MAX(crawled_at) AS last_crawled_at,
					SUM(CASE WHEN http_status >= 400 OR http_status = 0 THEN 1 ELSE 0 END) AS error_count
				FROM {$table}
				WHERE {$site_where} AND crawled_at >= %s
				GROUP BY bot_name, bot_group
				ORDER BY total_crawls DESC",
				$since
			),
			ARRAY_A
		);

		// Per-bot + URL aggregated rows (top 150 most recently crawled).
		$url_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT bot_name, bot_group, url_path,
					MAX(full_url) AS full_url,
					COUNT(*) AS crawl_count,
					MAX(crawled_at) AS last_crawled_at,
					SUBSTRING_INDEX(GROUP_CONCAT(http_status ORDER BY crawled_at DESC, id DESC), ',', 1) AS latest_status,
					MAX(source) AS source
				FROM {$table}
				WHERE {$site_where} AND crawled_at >= %s
				GROUP BY bot_name, bot_group, url_path
				ORDER BY last_crawled_at DESC
				LIMIT 150",
				$since
			),
			ARRAY_A
		);

		// Error rows (403, 404, 5xx).
		$errors = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT bot_name, bot_group, url_path, full_url, http_status, crawled_at, source
				FROM {$table}
				WHERE {$site_where} AND crawled_at >= %s AND (http_status >= 400 OR http_status = 0)
				ORDER BY crawled_at DESC
				LIMIT 50",
				$since
			),
			ARRAY_A
		);

		// Distinct paths crawled by AI Search bots (OAI-SearchBot, PerplexityBot, Claude-SearchBot).
		$ai_search_paths = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT url_path
				FROM {$table}
				WHERE {$site_where} AND crawled_at >= %s AND bot_group = 'ai_search'",
				$since
			)
		);

		// Distinct paths crawled by any tracked bot.
		$any_bot_paths = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT url_path
				FROM {$table}
				WHERE {$site_where} AND crawled_at >= %s",
				$since
			)
		);

		return array(
			'by_bot' => is_array($by_bot) ? $by_bot : array(),
			'url_rows' => is_array($url_rows) ? $url_rows : array(),
			'errors' => is_array($errors) ? $errors : array(),
			'ai_search_paths' => is_array($ai_search_paths) ? $ai_search_paths : array(),
			'any_bot_paths' => is_array($any_bot_paths) ? $any_bot_paths : array(),
		);
	}

	/**
	 * Prune bot logs older than $retention_days to keep table lean.
	 */
	public static function prune_old_bot_logs(int $retention_days = 90): void
	{
		global $wpdb;
		$table = self::bot_logs_table();
		$cutoff = gmdate('Y-m-d H:i:s', time() - (max(7, $retention_days) * DAY_IN_SECONDS));
		$wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE crawled_at < %s", $cutoff));
	}

	/**
	 * Update confirmed Primary Keyword & Target Search Intent for a tracked URL.
	 */
	public static function update_link_keyword_mapping(int $link_id, string $primary_keyword, string $target_intent = ''): bool
	{
		global $wpdb;
		if ($link_id <= 0) {
			return false;
		}
		return false !== $wpdb->update(
			self::links_table(),
			array(
				'primary_keyword' => sanitize_text_field($primary_keyword),
				'target_intent' => sanitize_key($target_intent),
			),
			array('id' => $link_id),
			array('%s', '%s'),
			array('%d')
		);
	}
}
