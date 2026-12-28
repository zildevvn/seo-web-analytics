<?php
/**
 * Admin Dashboard, Settings Page, and AJAX endpoints for SEO Web Analytics.
 */

if (!defined('ABSPATH')) {
	exit;
}

class SWA_Admin
{

	/**
	 * Initialize hooks.
	 */
	public static function init(): void
	{
		add_action('admin_menu', array(__CLASS__, 'register_menus'));
		add_action('admin_init', array(__CLASS__, 'register_settings'));
		add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));

		// AJAX endpoints.
		add_action('wp_ajax_swa_test_connection', array(__CLASS__, 'ajax_test_connection'));
		add_action('wp_ajax_swa_test_gemini_connection', array(__CLASS__, 'ajax_test_gemini_connection'));
		add_action('wp_ajax_swa_sync_data', array(__CLASS__, 'ajax_sync_data'));
		add_action('wp_ajax_swa_get_dashboard_data', array(__CLASS__, 'ajax_get_dashboard_data'));
		add_action('wp_ajax_swa_get_url_trend', array(__CLASS__, 'ajax_get_url_trend'));
		add_action('wp_ajax_swa_save_action', array(__CLASS__, 'ajax_save_action'));
		add_action('wp_ajax_swa_update_action_status', array(__CLASS__, 'ajax_update_action_status'));
		add_action('wp_ajax_swa_rescan_reopen_action', array(__CLASS__, 'ajax_rescan_reopen_action'));
		add_action('wp_ajax_swa_delete_action', array(__CLASS__, 'ajax_delete_action'));
		add_action('wp_ajax_swa_auto_generate_actions', array(__CLASS__, 'ajax_auto_generate_actions'));
		add_action('wp_ajax_swa_run_content_audit', array(__CLASS__, 'ajax_run_content_audit'));
		add_action('wp_ajax_swa_run_technical_audit', array(__CLASS__, 'ajax_run_technical_audit'));
		add_action('wp_ajax_swa_save_annotation', array(__CLASS__, 'ajax_save_annotation'));
		add_action('wp_ajax_swa_delete_annotation', array(__CLASS__, 'ajax_delete_annotation'));
		add_action('wp_ajax_swa_run_geo_audit', array(__CLASS__, 'ajax_run_geo_audit'));
		add_action('wp_ajax_swa_run_geo_visibility', array(__CLASS__, 'ajax_run_geo_visibility'));
		add_action('wp_ajax_swa_verify_geo_keywords', array(__CLASS__, 'ajax_verify_geo_keywords'));
		add_action('wp_ajax_swa_generate_llms_txt', array(__CLASS__, 'ajax_generate_llms_txt'));
		add_action('wp_ajax_swa_optimize_geo_url', array(__CLASS__, 'ajax_optimize_geo_url'));
		add_action('wp_ajax_swa_run_geo_phase4_audit', array(__CLASS__, 'ajax_run_geo_phase4_audit'));
		add_action('wp_ajax_swa_import_bot_logs', array(__CLASS__, 'ajax_import_bot_logs'));
		add_action('wp_ajax_swa_run_geo_phase5', array(__CLASS__, 'ajax_run_geo_phase5'));
		add_action('wp_ajax_swa_analyze_low_ctr', array(__CLASS__, 'ajax_analyze_low_ctr'));
		add_action('wp_ajax_swa_save_roadmap_targets', array(__CLASS__, 'ajax_save_roadmap_targets'));
		add_action('wp_ajax_swa_generate_roadmap_ai', array(__CLASS__, 'ajax_generate_roadmap_ai'));
		add_action('wp_ajax_swa_analyze_top10_push', array(__CLASS__, 'ajax_analyze_top10_push'));
		add_action('wp_ajax_swa_save_link_keyword', array(__CLASS__, 'ajax_save_link_keyword'));
		add_action('wp_ajax_swa_sync_wp_focus_keywords', array(__CLASS__, 'ajax_sync_wp_focus_keywords'));
		add_action('wp_ajax_swa_scan_internal_links', array(__CLASS__, 'ajax_scan_internal_links'));
		add_action('wp_ajax_swa_generate_blog_ai', array(__CLASS__, 'ajax_generate_blog_ai'));
		add_action('wp_ajax_swa_publish_blog_post', array(__CLASS__, 'ajax_publish_blog_post'));
		add_action('admin_post_swa_download_bridge_plugin', array(__CLASS__, 'download_bridge_plugin'));
	}

	/**
	 * Register Admin Menu & Submenus.
	 */
	public static function register_menus(): void
	{
		add_menu_page(
			__('SEO Web Analytics', 'seo-web-analytics'),
			__('SEO Analytics', 'seo-web-analytics'),
			'manage_options',
			'swa-dashboard',
			array(__CLASS__, 'render_dashboard_page'),
			'dashicons-chart-area',
			30
		);

		add_submenu_page(
			'swa-dashboard',
			__('Executive & Landing Page Dashboard', 'seo-web-analytics'),
			__('Dashboard', 'seo-web-analytics'),
			'manage_options',
			'swa-dashboard',
			array(__CLASS__, 'render_dashboard_page')
		);

		add_submenu_page(
			'swa-dashboard',
			__('Cài đặt Google API', 'seo-web-analytics'),
			__('Cài đặt', 'seo-web-analytics'),
			'manage_options',
			'swa-settings',
			array(__CLASS__, 'render_settings_page')
		);
	}

	/**
	 * Register plugin settings.
	 */
	public static function register_settings(): void
	{
		if (false === get_option('swa_actions_dedup_v1_done', false)) {
			SWA_DB::deduplicate_actions(0);
			update_option('swa_actions_dedup_v1_done', '1', false);
		}
		if (false === get_option('swa_actions_purge_non_seo_v1_done', false)) {
			SWA_DB::purge_non_seo_actions(0);
			update_option('swa_actions_purge_non_seo_v1_done', '1', false);
		}
		register_setting(
			'swa_settings_group',
			'swa_service_account_json',
			array(
				'type' => 'string',
				'sanitize_callback' => array(__CLASS__, 'sanitize_json_option'),
				'default' => '',
			)
		);
		register_setting(
			'swa_settings_group',
			'swa_auto_sync_enabled',
			array(
				'type' => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default' => true,
			)
		);
		register_setting(
			'swa_settings_group',
			'swa_psi_api_key',
			array(
				'type' => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default' => '',
			)
		);
		register_setting(
			'swa_settings_group',
			'swa_gemini_api_key',
			array(
				'type' => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default' => '',
			)
		);
		register_setting(
			'swa_settings_group',
			'swa_perplexity_api_key',
			array(
				'type' => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default' => '',
			)
		);
	}

	/**
	 * Sanitize Service Account JSON input.
	 */
	public static function sanitize_json_option($value): string
	{
		$value = trim((string) $value);
		if ('' === $value) {
			return '';
		}
		$decoded = json_decode($value, true);
		if (!is_array($decoded) || empty($decoded['client_email']) || empty($decoded['private_key'])) {
			add_settings_error(
				'swa_service_account_json',
				'swa_invalid_json',
				__('JSON không hợp lệ: cần có trường client_email và private_key từ Google Service Account.', 'seo-web-analytics'),
				'error'
			);
			return (string) get_option('swa_service_account_json', '');
		}
		return $value;
	}

	/**
	 * Enqueue styles and scripts only on plugin pages.
	 */
	public static function enqueue_assets(string $hook): void
	{
		if (false === strpos($hook, 'swa-')) {
			return;
		}

		wp_enqueue_style(
			'swa-google-fonts',
			'https://fonts.googleapis.com/css2?family=Fira+Code:wght@400;500;600;700&family=Fira+Sans:wght@400;500;600;700&display=swap',
			array(),
			null
		);

		wp_enqueue_style(
			'swa-admin-css',
			SWA_PLUGIN_URL . 'assets/css/admin.css',
			array('swa-google-fonts'),
			@filemtime(SWA_PLUGIN_DIR . 'assets/css/admin.css') ?: SWA_VERSION
		);

		wp_enqueue_script(
			'swa-chartjs',
			'https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js',
			array(),
			'4.4.7',
			true
		);

		wp_enqueue_script(
			'swa-admin-js',
			SWA_PLUGIN_URL . 'assets/js/admin.js',
			array('jquery', 'swa-chartjs'),
			@filemtime(SWA_PLUGIN_DIR . 'assets/js/admin.js') ?: SWA_VERSION,
			true
		);

		wp_localize_script(
			'swa-admin-js',
			'swaAdmin',
			array(
				'ajaxUrl' => admin_url('admin-ajax.php'),
				'nonce' => wp_create_nonce('swa_admin_nonce'),
				'i18n' => array(
					'syncing' => __('Đang đồng bộ GSC & GA4...', 'seo-web-analytics'),
					'syncDone' => __('Đồng bộ hoàn tất!', 'seo-web-analytics'),
					'testing' => __('Đang kiểm tra kết nối...', 'seo-web-analytics'),
					'noData' => __('Chưa có dữ liệu. Hãy thêm Domain + URL và bấm Sync Now.', 'seo-web-analytics'),
					'errorGeneric' => __('Có lỗi xảy ra. Vui lòng thử lại.', 'seo-web-analytics'),
				),
			)
		);
	}

	/**
	 * Render Dashboard HTML.
	 */
	public static function render_dashboard_page(): void
	{
		if (!current_user_can('manage_options')) {
			return;
		}

		$sites = get_posts(
			array(
				'post_type' => SWA_CPT::POST_TYPE,
				'post_status' => 'publish',
				'posts_per_page' => -1,
				'orderby' => 'title',
				'order' => 'ASC',
			)
		);
		?>
		<div class="wrap swa-wrap">
			<div class="swa-header">
				<div class="swa-header__brand">
					<div class="swa-brand-icon" aria-hidden="true">
						<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
							stroke-linecap="round" stroke-linejoin="round">
							<path d="M3 3v18h18" />
							<path d="m19 9-5 5-4-4-3 3" />
						</svg>
					</div>
					<div>
						<h1><?php esc_html_e('SEO Web Analytics', 'seo-web-analytics'); ?></h1>
						<p class="swa-subtitle">
							<?php esc_html_e('Tổng quan Điều hành & Hiệu suất Trang đích (GSC + GA4)', 'seo-web-analytics'); ?>
						</p>
					</div>
				</div>

				<div class="swa-controls">
					<div class="swa-control-group">
						<label for="swa-site-filter"
							class="screen-reader-text"><?php esc_html_e('Domain', 'seo-web-analytics'); ?></label>
						<select id="swa-site-filter" class="swa-select">
							<?php if (empty($sites)): ?>
								<option value="0"><?php esc_html_e('Chưa có Domain', 'seo-web-analytics'); ?></option>
							<?php else: ?>
								<?php foreach ($sites as $idx => $site): ?>
									<option value="<?php echo esc_attr($site->ID); ?>" <?php selected(0, $idx); ?>>
										<?php echo esc_html($site->post_title); ?>
									</option>
								<?php endforeach; ?>
							<?php endif; ?>
						</select>
					</div>

					<div class="swa-control-group">
						<label for="swa-range-filter"
							class="screen-reader-text"><?php esc_html_e('Khoảng thời gian', 'seo-web-analytics'); ?></label>
						<select id="swa-range-filter" class="swa-select">
							<option value="1"><?php esc_html_e('Hôm nay (Today)', 'seo-web-analytics'); ?></option>
							<option value="7"><?php esc_html_e('7 ngày qua', 'seo-web-analytics'); ?></option>
							<option value="28" selected><?php esc_html_e('28 ngày qua', 'seo-web-analytics'); ?></option>
							<option value="90"><?php esc_html_e('90 ngày qua', 'seo-web-analytics'); ?></option>
						</select>
					</div>

					<button type="button" id="swa-sync-btn" class="swa-btn swa-btn--primary">
						<svg class="swa-icon-spin" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
							stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8" />
							<path d="M3 3v5h5" />
							<path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16" />
							<path d="M16 16h5v5" />
						</svg>
						<span><?php esc_html_e('Đồng bộ ngay', 'seo-web-analytics'); ?></span>
					</button>

					<button type="button" id="swa-export-exec-pdf-btn" class="swa-btn swa-btn--secondary" title="<?php esc_attr_e('Xuất báo cáo tổng hợp định dạng PDF / In gửi Sếp', 'seo-web-analytics'); ?>">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
							<polyline points="14 2 14 8 20 8" />
							<line x1="16" y1="13" x2="8" y2="13" />
							<line x1="16" y1="17" x2="8" y2="17" />
							<polyline points="10 9 9 9 8 9" />
						</svg>
						<span><?php esc_html_e('Báo cáo PDF', 'seo-web-analytics'); ?></span>
					</button>

					<button type="button" id="swa-export-exec-csv-btn" class="swa-btn swa-btn--secondary" title="<?php esc_attr_e('Tải file Excel / CSV đầy đủ dữ liệu', 'seo-web-analytics'); ?>">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
							<polyline points="7 10 12 15 17 10" />
							<line x1="12" y1="15" x2="12" y2="3" />
						</svg>
						<span><?php esc_html_e('Xuất CSV', 'seo-web-analytics'); ?></span>
					</button>
				</div>
			</div>

			<div id="swa-notice-box" class="swa-notice" style="display:none;" role="status" aria-live="polite"></div>

			<?php if (empty($sites)): ?>
				<div class="swa-empty-state">
					<h3><?php esc_html_e('Chưa có Domain nào được cấu hình', 'seo-web-analytics'); ?></h3>
					<p><?php esc_html_e('Hãy tạo một Tracked Domain, nhập GA4 Property ID, GSC Site URL và danh sách URL cần theo dõi.', 'seo-web-analytics'); ?>
					</p>
					<div class="swa-empty-actions">
						<a href="<?php echo esc_url(admin_url('post-new.php?post_type=' . SWA_CPT::POST_TYPE)); ?>"
							class="swa-btn swa-btn--primary">
							<?php esc_html_e('+ Thêm Tracked Domain', 'seo-web-analytics'); ?>
						</a>
						<a href="<?php echo esc_url(admin_url('admin.php?page=swa-settings')); ?>"
							class="swa-btn swa-btn--secondary">
							<?php esc_html_e('Cấu hình Google Service Account', 'seo-web-analytics'); ?>
						</a>
					</div>
				</div>
			<?php else: ?>

				<div class="swa-tabs" role="tablist">
					<button type="button" class="swa-tab is-active" data-tab="overview" role="tab" aria-selected="true">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
							stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<rect width="7" height="9" x="3" y="3" rx="1" />
							<rect width="7" height="5" x="14" y="3" rx="1" />
							<rect width="7" height="9" x="14" y="12" rx="1" />
							<rect width="7" height="5" x="3" y="16" rx="1" />
						</svg>
						<span><?php esc_html_e('01. Tổng quan Điều hành', 'seo-web-analytics'); ?></span>
					</button>
					<button type="button" class="swa-tab" data-tab="queries" role="tab" aria-selected="false">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
							stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<circle cx="11" cy="11" r="8" />
							<path d="m21 21-4.3-4.3" />
						</svg>
						<span><?php esc_html_e('02. Phân tích Từ khóa Tìm kiếm', 'seo-web-analytics'); ?></span>
					</button>
					<button type="button" class="swa-tab" data-tab="opportunities" role="tab" aria-selected="false">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
							stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path
								d="M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5" />
							<path d="M9 18h6" />
							<path d="M10 22h4" />
						</svg>
						<span><?php esc_html_e('03. Cơ hội Tăng trưởng SEO', 'seo-web-analytics'); ?></span>
					</button>
					<button type="button" class="swa-tab" data-tab="actions" role="tab" aria-selected="false">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
							stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="M9 11l3 3L22 4" />
							<path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11" />
						</svg>
						<span><?php esc_html_e('04. Kế hoạch Hành động SEO (P1–P4)', 'seo-web-analytics'); ?></span>
					</button>
					<button type="button" class="swa-tab" data-tab="behavior" role="tab" aria-selected="false">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
							stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="M22 12h-4l-3 9L9 3l-3 9H2" />
						</svg>
						<span><?php esc_html_e('05. Hành vi & Chuyển đổi (GA4)', 'seo-web-analytics'); ?></span>
					</button>
					<button type="button" class="swa-tab" data-tab="content" role="tab" aria-selected="false">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
							stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20" />
						</svg>
						<span><?php esc_html_e('06. Nội dung & Thẩm quyền Chủ đề', 'seo-web-analytics'); ?></span>
					</button>
					<button type="button" class="swa-tab" data-tab="technical" role="tab" aria-selected="false">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
							stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
						</svg>
						<span><?php esc_html_e('07. SEO Kỹ thuật & Nhật ký', 'seo-web-analytics'); ?></span>
					</button>
					<button type="button" class="swa-tab" data-tab="geo" role="tab" aria-selected="false">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
							stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path
								d="m12 3-1.912 5.813a2 2 0 0 1-1.275 1.275L3 12l5.813 1.912a2 2 0 0 1 1.275 1.275L12 21l1.912-5.813a2 2 0 0 1 1.275-1.275L21 12l-5.813-1.912a2 2 0 0 1-1.275-1.275L12 3Z" />
						</svg>
						<span><?php esc_html_e('08. Tìm kiếm AI & GEO', 'seo-web-analytics'); ?></span>
					</button>
					<button type="button" class="swa-tab" data-tab="roadmap" role="tab" aria-selected="false">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
							stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="M3 17l6-6 4 4 8-8" />
							<path d="M17 7h4v4" />
						</svg>
						<span><?php esc_html_e('09. Lộ trình Tăng trưởng', 'seo-web-analytics'); ?></span>
					</button>
					<button type="button" class="swa-tab" data-tab="blog" role="tab" aria-selected="false">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
							stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="M12 20h9" />
							<path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z" />
						</svg>
						<span><?php esc_html_e('10. Tạo Blog AI', 'seo-web-analytics'); ?></span>
					</button>
				</div>

				<!-- TAB 1: EXECUTIVE OVERVIEW -->
				<div id="swa-tab-overview" class="swa-tab-panel is-active" role="tabpanel">
					<div class="swa-section-head">
						<h3 class="swa-section-label">
							<?php esc_html_e('Tầng 1 — Google Search Console (Hiển thị Tìm kiếm)', 'seo-web-analytics'); ?>
						</h3>
						<span class="swa-period-badge" id="swa-period-label"></span>
					</div>
					<div class="swa-kpi-grid" id="swa-gsc-kpis"></div>

					<div class="swa-section-head">
						<h3 class="swa-section-label">
							<?php esc_html_e('Biến động Thứ hạng & Hiệu suất URL (So cùng kỳ · Bấm để lọc bảng bên dưới)', 'seo-web-analytics'); ?>
						</h3>
						<span class="swa-period-badge" id="swa-url-health-filter-badge" style="display:none;cursor:pointer;"
							title="<?php esc_attr_e('Bấm để bỏ lọc', 'seo-web-analytics'); ?>"></span>
					</div>
					<div class="swa-kpi-grid" id="swa-url-health-kpis"></div>

					<div class="swa-section-head">
						<h3 class="swa-section-label">
							<?php esc_html_e('Tầng 2 & 3 — Google Analytics 4 (Chất lượng & Chuyển đổi)', 'seo-web-analytics'); ?>
						</h3>
					</div>
					<div class="swa-kpi-grid" id="swa-ga4-kpis"></div>

					<div class="swa-section-head">
						<h3 class="swa-section-label">
							<?php esc_html_e('Sự kiện Tương tác GA4 (Đặt Tours / Cars, WhatsApp, Tawk.to, Gravity Form — SEO & Tất cả nguồn đến hôm nay)', 'seo-web-analytics'); ?>
						</h3>
					</div>
					<div class="swa-kpi-grid" id="swa-ga4-cta-kpis"></div>

					<div class="swa-overview-widgets">
						<div class="swa-card swa-chart-card">
							<div class="swa-card-header">
								<h3><?php esc_html_e('Xu hướng theo ngày (Lượt nhấp, Hiển thị & Phiên tự nhiên)', 'seo-web-analytics'); ?>
								</h3>
							</div>
							<div class="swa-chart-wrap">
								<canvas id="swa-overview-chart"></canvas>
							</div>
						</div>

						<div class="swa-card swa-dist-card">
							<div class="swa-card-header">
								<h3><?php esc_html_e('Phân bổ hiệu suất URL (A–E)', 'seo-web-analytics'); ?></h3>
							</div>
							<div id="swa-group-distribution" class="swa-dist-list"></div>
						</div>
					</div>

					<div id="swa-cta-pages-card" class="swa-card" style="display:none;margin-bottom:18px;">
						<div class="swa-card-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
							<div>
								<h3 id="swa-cta-pages-title"><?php esc_html_e('Thống kê Trang được click tương tác GA4', 'seo-web-analytics'); ?></h3>
								<p class="swa-subtitle" id="swa-cta-pages-sub"></p>
							</div>
							<div style="display:flex;gap:6px;flex-wrap:wrap;" id="swa-cta-cat-pills">
								<button type="button" class="swa-pill is-active" data-ctacat="ALL">Tất cả</button>
								<button type="button" class="swa-pill" data-ctacat="WhatsApp">WhatsApp / Chat</button>
								<button type="button" class="swa-pill" data-ctacat="Tawk.to">Tawk.to</button>
								<button type="button" class="swa-pill" data-ctacat="Form">Gravity Form</button>
								<button type="button" class="swa-pill" data-ctacat="Đặt Tours / Cars">Đặt Tours / Cars</button>
							</div>
						</div>
						<div class="swa-table-responsive" style="max-height:360px;overflow:auto;">
							<table class="swa-lp-table">
								<thead>
									<tr>
										<th><?php esc_html_e('Trang (URL)', 'seo-web-analytics'); ?></th>
										<th><?php esc_html_e('Nhóm / Sự kiện', 'seo-web-analytics'); ?></th>
										<th><?php esc_html_e('Click gần nhất', 'seo-web-analytics'); ?></th>
										<th class="is-num"><?php esc_html_e('Tổng lần click', 'seo-web-analytics'); ?></th>
										<th class="is-num"><?php esc_html_e('Organic Search (SEO)', 'seo-web-analytics'); ?></th>
										<th class="is-num"><?php esc_html_e('Chuyển đổi', 'seo-web-analytics'); ?></th>
										<th class="is-num"><?php esc_html_e('Người dùng', 'seo-web-analytics'); ?></th>
									</tr>
								</thead>
								<tbody id="swa-cta-pages-tbody"></tbody>
							</table>
						</div>
					</div>

						<!-- LANDING PAGE PERFORMANCE (MERGED INTO TAB 01) -->
						<div class="swa-card" style="margin-top:18px;" id="swa-lp-section">
							<div class="swa-card-header">
								<h3><?php esc_html_e('Landing Page Performance (Nhóm A–E)', 'seo-web-analytics'); ?></h3>
							</div>
							<div class="swa-lp-toolbar">
								<div class="swa-group-pills" id="swa-group-pills">
									<button type="button" class="swa-pill is-active" data-group="ALL">Tất cả <span
											class="count">0</span></button>
									<button type="button" class="swa-pill swa-pill--A" data-group="A">Nhóm A – Tăng trưởng <span
											class="count">0</span></button>
									<button type="button" class="swa-pill swa-pill--B" data-group="B">Nhóm B – Tiềm năng <span
											class="count">0</span></button>
									<button type="button" class="swa-pill swa-pill--C" data-group="C">Nhóm C – Suy giảm <span
											class="count">0</span></button>
									<button type="button" class="swa-pill swa-pill--D" data-group="D">Nhóm D – Kém chất lượng <span
											class="count">0</span></button>
									<button type="button" class="swa-pill swa-pill--E" data-group="E">Nhóm E – Không hiệu suất <span
											class="count">0</span></button>
								</div>
									<div class="swa-lp-search">
										<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
											stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
											<circle cx="11" cy="11" r="8" />
											<path d="m21 21-4.3-4.3" />
										</svg>
										<input type="search" id="swa-url-search"
											placeholder="<?php esc_attr_e('Tìm theo URL hoặc path...', 'seo-web-analytics'); ?>" />
									</div>
								</div>

								<div class="swa-table-responsive">
									<table class="swa-lp-table">
										<thead>
											<tr>
												<th style="width: 26%;">
													<?php esc_html_e('URL Trang đích', 'seo-web-analytics'); ?>
												</th>
												<th class="is-num"><?php esc_html_e('Lượt nhấp', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Hiển thị', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('CTR', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Vị trí', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Phiên tự nhiên', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Tỷ lệ tương tác', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Chuyển đổi', 'seo-web-analytics'); ?></th>
												<th style="width: 15%;"><?php esc_html_e('Phân nhóm', 'seo-web-analytics'); ?></th>
												<th style="width: 76px; text-align:center;">
													<?php esc_html_e('Xu hướng', 'seo-web-analytics'); ?>
												</th>
											</tr>
										</thead>
										<tbody id="swa-lp-tbody">
											<tr>
												<td colspan="10"><?php esc_html_e('Đang tải dữ liệu...', 'seo-web-analytics'); ?>
												</td>
											</tr>
										</tbody>
									</table>
								</div>
							</div>
						</div>

						<!-- TAB 3: SEARCH QUERY INTELLIGENCE -->
						<div id="swa-tab-queries" class="swa-tab-panel" role="tabpanel">
							<div class="swa-subtabs" id="swa-kw-subtabs" style="display:flex;align-items:center;gap:8px;margin-bottom:14px;flex-wrap:wrap;">
								<button type="button" class="swa-pill is-active" data-kwtab="seo"><?php esc_html_e('SEO (Tìm kiếm Google)', 'seo-web-analytics'); ?></button>
								<button type="button" class="swa-pill" data-kwtab="geo"><?php esc_html_e('GEO (AI Overview & AI Search)', 'seo-web-analytics'); ?> <span class="count" id="swa-kw-geo-total">0</span></button>
							</div>

							<div id="swa-kw-pane-seo" class="swa-kw-subpane">
							<div class="swa-card">
								<div class="swa-lp-toolbar">
									<div class="swa-group-pills" id="swa-query-bucket-pills">
										<button type="button" class="swa-pill is-active" data-bucket="ALL">Tất cả <span
												class="count">0</span></button>
										<button type="button" class="swa-pill" data-bucket="top1_3">Top 1–3 <span
												class="count">0</span></button>
										<button type="button" class="swa-pill" data-bucket="top4_10">Top 4–10 <span
												class="count">0</span></button>
										<button type="button" class="swa-pill" data-bucket="top11_20">Top 11–20 <span
												class="count">0</span></button>
										<button type="button" class="swa-pill" data-bucket="top21_50">Top 21–50 <span
												class="count">0</span></button>
										<button type="button" class="swa-pill" data-bucket="low_ctr">Hiển thị cao / CTR thấp <span
												class="count">0</span></button>
										<button type="button" class="swa-pill" data-bucket="dropped">Lượt nhấp giảm mạnh <span
												class="count">0</span></button>
										<button type="button" class="swa-pill" data-bucket="cannibal">Ăn thịt từ khóa <span
												class="count">0</span></button>
									</div>

									<div class="swa-query-filters">
										<select id="swa-intent-filter" class="swa-select"
											style="min-width:190px;height:34px!important;">
											<option value="ALL"><?php esc_html_e('Tất cả Ý định', 'seo-web-analytics'); ?></option>
											<option value="transactional">
												<?php esc_html_e('Đặt tour / Mua hàng', 'seo-web-analytics'); ?>
											</option>
											<option value="commercial">
												<?php esc_html_e('Cân nhắc / So sánh', 'seo-web-analytics'); ?>
											</option>
											<option value="informational">
												<?php esc_html_e('Tìm hiểu thông tin', 'seo-web-analytics'); ?>
											</option>
											<option value="navigational">
												<?php esc_html_e('Tìm thương hiệu', 'seo-web-analytics'); ?>
											</option>
										</select>
										<div class="swa-lp-search">
											<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
												stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
												<circle cx="11" cy="11" r="8" />
												<path d="m21 21-4.3-4.3" />
											</svg>
											<input type="search" id="swa-query-search"
												placeholder="<?php esc_attr_e('Tìm từ khóa hoặc URL...', 'seo-web-analytics'); ?>" />
										</div>
									</div>
								</div>

								<div class="swa-table-responsive">
									<table class="swa-lp-table">
										<thead>
											<tr>
												<th style="width: 24%;"><?php esc_html_e('Từ khóa tìm kiếm', 'seo-web-analytics'); ?>
												</th>
												<th><?php esc_html_e('Ý định tìm kiếm', 'seo-web-analytics'); ?></th>
												<th style="width: 24%;"><?php esc_html_e('Trang đích', 'seo-web-analytics'); ?>
												</th>
												<th class="is-num"><?php esc_html_e('Lượt nhấp', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Hiển thị', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('CTR', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Vị trí TB', 'seo-web-analytics'); ?></th>
												<th><?php esc_html_e('Trạng thái', 'seo-web-analytics'); ?></th>
											</tr>
										</thead>
										<tbody id="swa-queries-tbody">
											<tr>
												<td colspan="8">
													<?php esc_html_e('Đang tải dữ liệu từ khóa...', 'seo-web-analytics'); ?>
												</td>
											</tr>
										</tbody>
									</table>
								</div>
							</div>
							</div><!-- /#swa-kw-pane-seo -->

							<div id="swa-kw-pane-geo" class="swa-kw-subpane" style="display:none;">
								<div class="swa-card">
									<div class="swa-geo-verify-bar">
										<div class="swa-geo-verify-bar__info">
											<strong><?php esc_html_e('Xác minh GEO & AI Overview thật (Live Search Grounding)', 'seo-web-analytics'); ?></strong>
											<span><?php esc_html_e('GSC/GA4 API không cung cấp cờ AI Overview trực tiếp. Bấm kiểm tra để gọi Gemini Google Search Grounding / Perplexity xác minh từ khóa nào thực sự kích hoạt AI Overview và có trích dẫn domain của bạn.', 'seo-web-analytics'); ?></span>
										</div>
										<div class="swa-geo-verify-bar__actions">
											<select id="swa-geo-verify-limit" class="swa-select" style="min-width:190px;height:34px!important;">
												<option value="10"><?php esc_html_e('Kiểm tra Top 10 chưa xác minh', 'seo-web-analytics'); ?></option>
												<option value="20"><?php esc_html_e('Kiểm tra Top 20 chưa xác minh', 'seo-web-analytics'); ?></option>
												<option value="30"><?php esc_html_e('Kiểm tra Top 30 chưa xác minh', 'seo-web-analytics'); ?></option>
											</select>
											<button type="button" id="swa-verify-geo-kw-btn" class="swa-btn swa-btn--primary">
												<span><?php esc_html_e('Xác minh AI Overview thật', 'seo-web-analytics'); ?></span>
											</button>
										</div>
									</div>
									<div id="swa-geo-verify-progress" class="swa-geo-verify-progress" style="display:none;"></div>

									<div class="swa-lp-toolbar">
										<div class="swa-group-pills" id="swa-geo-query-pills">
											<button type="button" class="swa-pill is-active" data-geobucket="ALL"><?php esc_html_e('Tất cả GEO', 'seo-web-analytics'); ?> <span class="count">0</span></button>
											<button type="button" class="swa-pill" data-geobucket="verified_cited"><?php esc_html_e('Được trích dẫn / Mention thật', 'seo-web-analytics'); ?> <span class="count">0</span></button>
											<button type="button" class="swa-pill" data-geobucket="verified_aio"><?php esc_html_e('Có AI Overview thật', 'seo-web-analytics'); ?> <span class="count">0</span></button>
											<button type="button" class="swa-pill" data-geobucket="verified_aio_missed"><?php esc_html_e('AIO có — Chưa trích dẫn mình', 'seo-web-analytics'); ?> <span class="count">0</span></button>
											<button type="button" class="swa-pill" data-geobucket="conversational"><?php esc_html_e('Câu hỏi / Hội thoại', 'seo-web-analytics'); ?> <span class="count">0</span></button>
											<button type="button" class="swa-pill" data-geobucket="ai_opportunity"><?php esc_html_e('Cơ hội trích dẫn AI', 'seo-web-analytics'); ?> <span class="count">0</span></button>
											<button type="button" class="swa-pill" data-geobucket="ga4_engaged"><?php esc_html_e('Có tín hiệu GA4 tốt', 'seo-web-analytics'); ?> <span class="count">0</span></button>
											<button type="button" class="swa-pill" data-geobucket="unverified"><?php esc_html_e('Chưa xác minh', 'seo-web-analytics'); ?> <span class="count">0</span></button>
										</div>

										<div class="swa-query-filters">
											<select id="swa-geo-intent-filter" class="swa-select" style="min-width:190px;height:34px!important;">
												<option value="ALL"><?php esc_html_e('Tất cả Ý định', 'seo-web-analytics'); ?></option>
												<option value="transactional"><?php esc_html_e('Đặt tour / Mua hàng', 'seo-web-analytics'); ?></option>
												<option value="commercial"><?php esc_html_e('Cân nhắc / So sánh', 'seo-web-analytics'); ?></option>
												<option value="informational"><?php esc_html_e('Tìm hiểu thông tin', 'seo-web-analytics'); ?></option>
												<option value="navigational"><?php esc_html_e('Tìm thương hiệu', 'seo-web-analytics'); ?></option>
											</select>
											<div class="swa-lp-search">
												<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
													<circle cx="11" cy="11" r="8" />
													<path d="m21 21-4.3-4.3" />
												</svg>
												<input type="search" id="swa-geo-query-search" placeholder="<?php esc_attr_e('Tìm từ khóa GEO hoặc URL...', 'seo-web-analytics'); ?>" />
											</div>
										</div>
									</div>

									<div id="swa-geo-ai-ref-summary" style="margin:0 0 12px;padding:8px 12px;background:#f8fafc;border:1px solid var(--swa-color-border);border-radius:6px;font-size:12.5px;color:var(--swa-color-muted-fg);"></div>

									<div class="swa-table-responsive">
										<table class="swa-lp-table">
											<thead>
												<tr>
													<th style="width:44px;text-align:center;">#</th>
													<th style="width:28%;"><?php esc_html_e('Từ khóa chuẩn AI / GEO', 'seo-web-analytics'); ?></th>
													<th style="width:26%;"><?php esc_html_e('Trạng thái GEO / AI Overview thật', 'seo-web-analytics'); ?></th>
													<th class="is-num"><?php esc_html_e('Kỳ trước', 'seo-web-analytics'); ?></th>
													<th class="is-num"><?php esc_html_e('Hiện tại', 'seo-web-analytics'); ?></th>
													<th class="is-num" style="text-align:center;"><?php esc_html_e('Δ Thứ hạng', 'seo-web-analytics'); ?></th>
													<th class="is-num"><?php esc_html_e('Clicks (Cũ→Mới)', 'seo-web-analytics'); ?></th>
													<th class="is-num"><?php esc_html_e('Hiển thị (Cũ→Mới)', 'seo-web-analytics'); ?></th>
												</tr>
											</thead>
											<tbody id="swa-geo-queries-tbody">
												<tr>
													<td colspan="8"><?php esc_html_e('Đang phân tích dữ liệu GEO từ GSC & GA4...', 'seo-web-analytics'); ?></td>
												</tr>
											</tbody>
										</table>
									</div>
								</div>
							</div><!-- /#swa-kw-pane-geo -->
						</div>

						<!-- TAB 4: SEO OPPORTUNITIES -->
						<div id="swa-tab-opportunities" class="swa-tab-panel" role="tabpanel">
							<div class="swa-opp-grid" id="swa-opp-container">
								<p><?php esc_html_e('Đang phân tích cơ hội SEO...', 'seo-web-analytics'); ?></p>
							</div>
						</div>

						<!-- TAB 5: SEO ACTION PLAN (P1-P4) -->
						<div id="swa-tab-actions" class="swa-tab-panel" role="tabpanel">
							<!-- Post-Fix Verification Report -->
							<div id="swa-post-fix-card" class="swa-card" style="display:none;margin-bottom:16px;">
								<div class="swa-card-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
									<div>
										<h3><?php esc_html_e('Báo cáo Trạng thái các Nhiệm vụ đã xử lý (Sau Đồng bộ)', 'seo-web-analytics'); ?></h3>
										<p class="swa-subtitle" id="swa-post-fix-time"></p>
									</div>
									<div id="swa-post-fix-badges" style="display:flex;gap:8px;flex-wrap:wrap;"></div>
								</div>
								<div class="swa-table-responsive" style="max-height:360px;overflow:auto;">
									<table class="swa-lp-table">
										<thead>
											<tr>
												<th style="width:60px;"><?php esc_html_e('Ưu tiên', 'seo-web-analytics'); ?></th>
												<th><?php esc_html_e('Nhiệm vụ đã xử lý', 'seo-web-analytics'); ?></th>
												<th><?php esc_html_e('Tiêu chuẩn &amp; Biến động đo lường', 'seo-web-analytics'); ?></th>
												<th style="width:120px;"><?php esc_html_e('Ngày hoàn thành', 'seo-web-analytics'); ?></th>
												<th style="width:150px;"><?php esc_html_e('Đánh giá (Điểm)', 'seo-web-analytics'); ?></th>
												<th style="width:130px;text-align:center;"><?php esc_html_e('Thao tác', 'seo-web-analytics'); ?></th>
											</tr>
										</thead>
										<tbody id="swa-post-fix-tbody"></tbody>
									</table>
								</div>
							</div>

							<div class="swa-card">
								<div class="swa-lp-toolbar">
									<div class="swa-group-pills" id="swa-action-priority-pills">
										<button type="button" class="swa-pill is-active" data-priority="ALL">Tất cả <span
												class="count">0</span></button>
										<button type="button" class="swa-pill" data-priority="P1">P1 – Khẩn cấp <span
												class="count">0</span></button>
										<button type="button" class="swa-pill" data-priority="P2">P2 – Ưu tiên cao <span
												class="count">0</span></button>
										<button type="button" class="swa-pill" data-priority="P3">P3 – Trung bình <span
												class="count">0</span></button>
										<button type="button" class="swa-pill" data-priority="P4">P4 – Dài hạn <span
												class="count">0</span></button>
									</div>
									<div class="swa-query-filters" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
										<button type="button" id="swa-action-cro-filter" class="swa-pill" data-cro-only="0" title="Chỉ hiện các nhiệm vụ tối ưu chuyển đổi (CRO/SXO/BOFU)">
											<span><?php esc_html_e('Tăng chuyển đổi (CRO/SXO)', 'seo-web-analytics'); ?></span>
										</button>
										<button type="button" id="swa-scan-il-btn" class="swa-btn swa-btn--primary" style="height:34px;">
											<span><?php esc_html_e('Quét Internal Link toàn Site', 'seo-web-analytics'); ?></span>
										</button>
										<select id="swa-action-status-filter" class="swa-select"
											style="min-width:160px;height:34px!important;">
											<option value="ALL"><?php esc_html_e('Tất cả trạng thái', 'seo-web-analytics'); ?>
											</option>
											<option value="rework"><?php esc_html_e('Cần làm lại', 'seo-web-analytics'); ?></option>
											<option value="todo"><?php esc_html_e('Cần làm', 'seo-web-analytics'); ?></option>
											<option value="in_progress"><?php esc_html_e('Đang triển khai', 'seo-web-analytics'); ?>
											</option>
											<option value="done"><?php esc_html_e('Hoàn thành', 'seo-web-analytics'); ?></option>
											<option value="closed"><?php esc_html_e('Đã đóng (Verified)', 'seo-web-analytics'); ?></option>
										</select>
									</div>
								</div>

								<div id="swa-il-progress" style="display:none;margin-bottom:12px;padding:10px 14px;border:1px solid var(--swa-color-border);border-radius:6px;background:var(--swa-color-bg);">
									<div style="display:flex;justify-content:space-between;font-size:12px;font-weight:600;margin-bottom:5px;">
										<span id="swa-il-progress-text"><?php esc_html_e('Đang quét đồ thị Internal Link toàn website...', 'seo-web-analytics'); ?></span>
										<span id="swa-il-progress-pct" style="font-family:var(--swa-font-mono);">0%</span>
									</div>
									<div class="swa-dist-bar"><div id="swa-il-progress-fill" class="swa-dist-fill swa-dist-fill--A" style="width:0%;"></div></div>
								</div>

								<div class="swa-table-responsive">
									<table class="swa-lp-table">
										<thead>
											<tr>
												<th style="width:90px;"><?php esc_html_e('Ưu tiên', 'seo-web-analytics'); ?></th>
												<th style="width:26%;">
													<?php esc_html_e('Vấn đề & Giải pháp', 'seo-web-analytics'); ?>
												</th>
												<th style="width:20%;"><?php esc_html_e('URL / Từ khóa', 'seo-web-analytics'); ?>
												</th>
												<th><?php esc_html_e('KPI kỳ vọng', 'seo-web-analytics'); ?></th>
												<th style="min-width:230px;"><?php esc_html_e('Đo lường (Ban đầu | Mục tiêu | Thực tế)', 'seo-web-analytics'); ?></th>
												<th style="width:140px;"><?php esc_html_e('Trạng thái', 'seo-web-analytics'); ?>
												</th>
												<th style="width:90px;text-align:center;">
													<?php esc_html_e('Thao tác', 'seo-web-analytics'); ?>
												</th>
											</tr>
										</thead>
										<tbody id="swa-actions-tbody">
											<tr>
												<td colspan="7">
													<?php esc_html_e('Chưa có nhiệm vụ SEO nào.', 'seo-web-analytics'); ?>
												</td>
											</tr>
										</tbody>
									</table>
								</div>
							</div>
						</div>

						<!-- TAB 6: GA4 BEHAVIOR & CONVERSION (6 KEY QUESTIONS) -->
						<div id="swa-tab-behavior" class="swa-tab-panel" role="tabpanel">
							<div class="swa-opp-grid" id="swa-behavior-container">
								<p><?php esc_html_e('Đang phân tích hành vi & chuyển đổi GA4...', 'seo-web-analytics'); ?></p>
							</div>
						</div>

						<!-- TAB 7: CONTENT & TOPICAL AUTHORITY -->
						<div id="swa-tab-content" class="swa-tab-panel" role="tabpanel">
							<div class="swa-section-head">
								<h3 class="swa-section-label">
									<?php esc_html_e('1. Hiệu suất Nội dung (Từ GSC + GA4)', 'seo-web-analytics'); ?>
								</h3>
							</div>
							<div class="swa-opp-grid" id="swa-content-perf-grid" style="margin-bottom:18px;">
								<p><?php esc_html_e('Đang phân tích hiệu suất nội dung...', 'seo-web-analytics'); ?></p>
							</div>

							<div class="swa-section-head">
								<h3 class="swa-section-label">
									<?php esc_html_e('2. Cấu trúc Nội dung (Cụm chủ đề, Ăn thịt từ khóa & Khoảng trống)', 'seo-web-analytics'); ?>
								</h3>
							</div>
							<div class="swa-card" style="margin-bottom:18px;">
								<div class="swa-table-responsive">
									<table class="swa-lp-table">
										<thead>
											<tr>
												<th><?php esc_html_e('Cụm chủ đề', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Số URL', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Lượt nhấp', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Hiển thị', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Phiên tự nhiên', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Từ khóa Top 10', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Trùng Ý định', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Khoảng trống nội dung', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Vị trí TB', 'seo-web-analytics'); ?></th>
												<th><?php esc_html_e('Đánh giá Độ phủ', 'seo-web-analytics'); ?></th>
											</tr>
										</thead>
										<tbody id="swa-clusters-tbody">
											<tr>
												<td colspan="10">
													<?php esc_html_e('Đang phân tích cụm chủ đề...', 'seo-web-analytics'); ?>
												</td>
											</tr>
										</tbody>
									</table>
								</div>
							</div>

							<div class="swa-section-head">
								<h3 class="swa-section-label">
									<?php esc_html_e('3. Chất lượng Nội dung & Kiểm tra On-page (Title, H1-H3, Ngữ nghĩa, E-E-A-T, CTA, Liên kết nội bộ)', 'seo-web-analytics'); ?>
								</h3>
							</div>
							<div class="swa-card">
								<div class="swa-lp-toolbar">
									<div>
										<p class="swa-subtitle" id="swa-audit-time">
											<?php esc_html_e('Kiểm tra Title/Meta, H1/H2/H3, Semantic Coverage với từ khóa chính, Incoming/Outbound Internal Links, E-E-A-T & CTA.', 'seo-web-analytics'); ?>
										</p>
									</div>
									<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
										<label style="display:inline-flex;align-items:center;gap:6px;font-size:12px;color:var(--swa-color-muted);cursor:pointer;">
											<input type="checkbox" id="swa-audit-issues-only" />
											<span><?php esc_html_e('Chỉ hiện URL có lỗi', 'seo-web-analytics'); ?></span>
										</label>
										<button type="button" id="swa-run-audit-btn" class="swa-btn swa-btn--primary"
											style="height:34px;">
											<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
												stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
												<circle cx="11" cy="11" r="8" />
												<path d="m21 21-4.3-4.3" />
											</svg>
											<span><?php esc_html_e('Quét Kiểm tra On-page', 'seo-web-analytics'); ?></span>
										</button>
									</div>
								</div>
								<div id="swa-audit-summary" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;"></div>
								<div class="swa-table-responsive">
									<table class="swa-lp-table">
										<thead>
											<tr>
												<th style="width:22%;">
													<?php esc_html_e('URL & Query chính', 'seo-web-analytics'); ?>
												</th>
												<th class="is-num"><?php esc_html_e('HTTP', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Số chữ', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Title / Meta', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('H1 / H2 / H3', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('Int. Link (In/Out)', 'seo-web-analytics'); ?>
												</th>
												<th><?php esc_html_e('Semantic / CTA / Schema', 'seo-web-analytics'); ?></th>
												<th style="width:24%;">
													<?php esc_html_e('Vấn đề cần tối ưu', 'seo-web-analytics'); ?>
												</th>
											</tr>
										</thead>
										<tbody id="swa-audit-tbody">
											<tr>
												<td colspan="8">
													<?php esc_html_e('Bấm "Quét On-page Audit" để kiểm tra cấu trúc nội dung thực tế của website.', 'seo-web-analytics'); ?>
												</td>
											</tr>
										</tbody>
									</table>
								</div>
							</div>
						</div>

						<!-- TAB 8: TECHNICAL SEO & TIMELINE ANNOTATIONS -->
						<div id="swa-tab-technical" class="swa-tab-panel" role="tabpanel">
							<div class="swa-lp-toolbar" style="margin-bottom:14px;">
								<div>
									<h3 style="margin:0 0 2px;font-size:15px;color:var(--swa-color-fg);">
										<?php esc_html_e('Kiểm tra SEO Kỹ thuật & Core Web Vitals', 'seo-web-analytics'); ?>
									</h3>
									<p class="swa-subtitle" id="swa-tech-time">
										<?php esc_html_e('Kiểm tra robots.txt, Sitemap, Core Web Vitals (LCP, INP, CLS), Redirect Chains, Canonical, Meta Robots, Schema @type & GSC Index.', 'seo-web-analytics'); ?>
									</p>
								</div>
								<div style="display:flex;gap:8px;flex-wrap:wrap;">
									<button type="button" id="swa-export-tech-md-btn" class="swa-btn swa-btn--secondary" style="display:none;">
										<span><?php esc_html_e('Xuất báo cáo Markdown', 'seo-web-analytics'); ?></span>
									</button>
									<button type="button" id="swa-run-tech-btn" class="swa-btn swa-btn--primary">
										<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
											stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
											<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
										</svg>
										<span><?php esc_html_e('Quét SEO Kỹ thuật', 'seo-web-analytics'); ?></span>
									</button>
								</div>
							</div>

							<div class="swa-kpi-grid" id="swa-tech-overview" style="margin-bottom:16px;"></div>

							<!-- SEOmator Weighted Audit Report Card -->
							<div id="swa-tech-score-card" class="swa-card" style="display:none;margin-bottom:18px;">
								<div class="swa-card-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
									<div>
										<h3><?php esc_html_e('Điểm Kiểm tra SEO Toàn trang (Bộ quy tắc SEOmator)', 'seo-web-analytics'); ?></h3>
										<p class="swa-subtitle" id="swa-tech-score-sub"></p>
									</div>
									<div id="swa-tech-score-badges" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;"></div>
								</div>
								<div id="swa-tech-score-caps" style="display:none;margin-bottom:12px;padding:10px 12px;border-radius:6px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;font-size:12.5px;"></div>
								<div id="swa-tech-cat-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin-bottom:14px;"></div>
								<div id="swa-tech-rules-filter" style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px;">
									<button type="button" class="swa-btn swa-btn--secondary swa-tech-filter-btn is-active" data-status="all" style="height:28px;font-size:11.5px;"><?php esc_html_e('Tất cả', 'seo-web-analytics'); ?></button>
									<button type="button" class="swa-btn swa-btn--secondary swa-tech-filter-btn" data-status="fail" style="height:28px;font-size:11.5px;"><?php esc_html_e('Fail', 'seo-web-analytics'); ?></button>
									<button type="button" class="swa-btn swa-btn--secondary swa-tech-filter-btn" data-status="warn" style="height:28px;font-size:11.5px;"><?php esc_html_e('Warn', 'seo-web-analytics'); ?></button>
									<button type="button" class="swa-btn swa-btn--secondary swa-tech-filter-btn" data-status="not-measured" style="height:28px;font-size:11.5px;"><?php esc_html_e('Chưa đo', 'seo-web-analytics'); ?></button>
									<button type="button" class="swa-btn swa-btn--secondary swa-tech-filter-btn" data-status="pass" style="height:28px;font-size:11.5px;"><?php esc_html_e('Pass', 'seo-web-analytics'); ?></button>
								</div>
								<div class="swa-table-responsive" style="max-height:360px;overflow:auto;">
									<table class="swa-lp-table">
										<thead>
											<tr>
												<th style="width:76px;"><?php esc_html_e('Trạng thái', 'seo-web-analytics'); ?></th>
												<th style="width:16%;"><?php esc_html_e('Nhóm', 'seo-web-analytics'); ?></th>
												<th style="width:28%;"><?php esc_html_e('Rule kiểm tra', 'seo-web-analytics'); ?></th>
												<th style="width:22%;"><?php esc_html_e('URL bị ảnh hưởng', 'seo-web-analytics'); ?></th>
												<th><?php esc_html_e('Cách khắc phục', 'seo-web-analytics'); ?></th>
											</tr>
										</thead>
										<tbody id="swa-tech-rules-tbody"></tbody>
									</table>
								</div>
							</div>

							<div class="swa-card" style="margin-bottom:18px;">
								<div class="swa-card-header">
									<h3><?php esc_html_e('Kiểm tra kỹ thuật từng URL (Top 10 URL · GSC Index trên 5 URL đầu)', 'seo-web-analytics'); ?>
									</h3>
								</div>
								<div class="swa-table-responsive">
									<table class="swa-lp-table">
										<thead>
											<tr>
												<th style="width:20%;"><?php esc_html_e('URL', 'seo-web-analytics'); ?></th>
												<th><?php esc_html_e('Redirect Chain', 'seo-web-analytics'); ?></th>
												<th><?php esc_html_e('Canonical & Robots', 'seo-web-analytics'); ?></th>
												<th><?php esc_html_e('Structured Data (@type)', 'seo-web-analytics'); ?></th>
												<th><?php esc_html_e('GSC Indexing', 'seo-web-analytics'); ?></th>
												<th style="width:22%;">
													<?php esc_html_e('Cảnh báo kỹ thuật', 'seo-web-analytics'); ?>
												</th>
											</tr>
										</thead>
										<tbody id="swa-tech-tbody">
											<tr>
												<td colspan="6">
													<?php esc_html_e('Bấm "Quét Technical SEO" để bắt đầu kiểm tra.', 'seo-web-analytics'); ?>
												</td>
											</tr>
										</tbody>
									</table>
								</div>
							</div>

							<div class="swa-card">
								<div class="swa-card-header">
									<h3><?php esc_html_e('Nhật ký thay đổi kỹ thuật & Google Algorithm (Annotations)', 'seo-web-analytics'); ?>
									</h3>
									<p class="swa-subtitle">
										<?php esc_html_e('Ghi lại ngày deploy code, đổi theme, sửa nội dung lớn hoặc Google Core Update để đối chiếu với biến động traffic.', 'seo-web-analytics'); ?>
									</p>
								</div>
								<form id="swa-annotation-form" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
									<input type="date" id="swa-ann-date" required
										style="height:34px;padding:0 8px;border:1px solid var(--swa-color-border);border-radius:6px;" />
									<select id="swa-ann-type" class="swa-select" style="min-width:150px;height:34px!important;">
										<option value="Technical">Thay đổi Kỹ thuật</option>
										<option value="Content">Cập nhật Nội dung</option>
										<option value="Google Update">Google Algorithm Update</option>
									</select>
									<input type="text" id="swa-ann-title" required
										placeholder="Mô tả sự kiện (VD: Bật cache, đổi title hàng loạt, Google Core Update...)"
										style="flex:1;min-width:240px;height:34px;padding:0 10px;border:1px solid var(--swa-color-border);border-radius:6px;" />
									<button type="submit" class="swa-btn swa-btn--primary" style="height:34px;">+ Lưu mốc</button>
								</form>
								<div id="swa-annotations-list" class="swa-opp-list"></div>
							</div>
						</div>

						<!-- TAB 9: AI SEARCH & GEO INTELLIGENCE (PHASE 1) -->
						<div id="swa-tab-geo" class="swa-tab-panel" role="tabpanel">
							<div class="swa-lp-toolbar" style="margin-bottom:14px;">
								<div>
									<h3 style="margin:0 0 2px;font-size:15px;color:var(--swa-color-fg);">
										<?php esc_html_e('Phân tích Tìm kiếm AI & GEO (Giai đoạn 1)', 'seo-web-analytics'); ?>
									</h3>
									<p class="swa-subtitle" id="swa-geo-time">
										<?php esc_html_e('Đo AI Referral Traffic từ GA4 (ChatGPT, Perplexity, Claude, Gemini), AI Crawlability (robots.txt / llms.txt) & điểm GEO Content Readiness.', 'seo-web-analytics'); ?>
									</p>
								</div>
								<div style="display:flex;gap:8px;flex-wrap:wrap;">
									<button type="button" id="swa-gen-llms-btn" class="swa-btn swa-btn--secondary">
										<span><?php esc_html_e('Tạo mẫu /llms.txt', 'seo-web-analytics'); ?></span>
									</button>
									<button type="button" id="swa-run-geo-btn" class="swa-btn swa-btn--primary">
										<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
											stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
											<path
												d="m12 3-1.912 5.813a2 2 0 0 1-1.275 1.275L3 12l5.813 1.912a2 2 0 0 1 1.275 1.275L12 21l1.912-5.813a2 2 0 0 1 1.275-1.275L21 12l-5.813-1.912a2 2 0 0 1-1.275-1.275L12 3Z" />
										</svg>
										<span><?php esc_html_e('Quét GEO Audit (Toàn bộ URL)', 'seo-web-analytics'); ?></span>
									</button>
								</div>
							</div>

							<div id="swa-llms-box" class="swa-card" style="display:none;margin-bottom:14px;">
								<div class="swa-card-header" style="display:flex;justify-content:space-between;align-items:center;">
									<h3><?php esc_html_e('Nội dung mẫu /llms.txt (Copy lưu vào thư mục gốc website)', 'seo-web-analytics'); ?>
									</h3>
									<button type="button" id="swa-copy-llms-btn" class="swa-btn swa-btn--secondary"
										style="height:28px;font-size:12px;">Copy</button>
								</div>
								<textarea id="swa-llms-preview" rows="10" readonly
									style="width:100%;font-family:var(--swa-font-mono);font-size:12px;padding:10px;border:1px solid var(--swa-color-border);border-radius:6px;background:var(--swa-color-bg);"></textarea>
							</div>

							<div id="swa-geo-progress" class="swa-card" style="display:none;margin-bottom:14px;padding:12px 16px;">
								<div
									style="display:flex;justify-content:space-between;font-size:12.5px;font-weight:600;margin-bottom:6px;">
									<span
										id="swa-geo-progress-text"><?php esc_html_e('Đang chuẩn bị quét...', 'seo-web-analytics'); ?></span>
									<span id="swa-geo-progress-pct" style="font-family:var(--swa-font-mono);">0%</span>
								</div>
								<div class="swa-dist-bar">
									<div id="swa-geo-progress-fill" class="swa-dist-fill swa-dist-fill--B" style="width:0%;"></div>
								</div>
							</div>

							<div class="swa-kpi-grid" id="swa-geo-kpis" style="margin-bottom:16px;"></div>

							<div class="swa-opp-grid" style="margin-bottom:18px;">
								<div class="swa-opp-card">
									<div class="swa-opp-card__head">
										<h3><?php esc_html_e('Traffic từ công cụ AI (GA4 AI Referral)', 'seo-web-analytics'); ?>
										</h3>
										<span class="swa-period-badge" id="swa-ai-ref-badge">0 nguồn</span>
									</div>
									<p class="swa-opp-card__desc">
										<?php esc_html_e('Lượt truy cập thực tế từ ChatGPT, Perplexity, Claude, Gemini, Copilot.', 'seo-web-analytics'); ?>
									</p>
									<div id="swa-ai-ref-list" class="swa-opp-list"></div>
								</div>

								<div class="swa-opp-card">
									<div class="swa-opp-card__head">
										<h3><?php esc_html_e('AI Crawlability (robots.txt & /llms.txt)', 'seo-web-analytics'); ?>
										</h3>
										<span class="swa-period-badge" id="swa-llms-badge">—</span>
									</div>
									<p class="swa-opp-card__desc">
										<?php esc_html_e('Kiểm tra các bot AI có được phép thu thập dữ liệu để trích dẫn nguồn hay không.', 'seo-web-analytics'); ?>
									</p>
									<div id="swa-ai-bots-list" class="swa-opp-list"></div>
								</div>
							</div>

							<div class="swa-card">
								<div class="swa-card-header">
									<h3><?php esc_html_e('GEO Content Optimization Score (Toàn bộ URL đang theo dõi)', 'seo-web-analytics'); ?>
									</h3>
									<p class="swa-subtitle">
										<?php esc_html_e('Chấm điểm mức độ thân thiện cho AI trích xuất (Lists/Tables, FAQ Q&A, Heading H2/H3, Số liệu thực tế, Entity Schema) & tự động đẩy task vào Tab 05.', 'seo-web-analytics'); ?>
									</p>
								</div>
								<div class="swa-table-responsive">
									<table class="swa-lp-table">
										<thead>
											<tr>
												<th style="width:24%;"><?php esc_html_e('URL', 'seo-web-analytics'); ?></th>
												<th class="is-num"><?php esc_html_e('GEO Score', 'seo-web-analytics'); ?></th>
												<th><?php esc_html_e('List / Bảng', 'seo-web-analytics'); ?></th>
												<th><?php esc_html_e('FAQ / Hỏi-Đáp', 'seo-web-analytics'); ?></th>
												<th><?php esc_html_e('Số liệu thực', 'seo-web-analytics'); ?></th>
												<th><?php esc_html_e('Entity Schema', 'seo-web-analytics'); ?></th>
												<th style="width:24%;">
													<?php esc_html_e('Giải pháp tối ưu GEO', 'seo-web-analytics'); ?>
												</th>
												<th style="width:96px;text-align:center;">
													<?php esc_html_e('Tối ưu AI', 'seo-web-analytics'); ?>
												</th>
											</tr>
										</thead>
										<tbody id="swa-geo-tbody">
											<tr>
												<td colspan="8">
													<?php esc_html_e('Bấm "Quét GEO Audit" để chấm điểm tối ưu AI Search cho website.', 'seo-web-analytics'); ?>
												</td>
											</tr>
										</tbody>
									</table>
								</div>
							</div>

							<!-- GEO PHASE 2: PROMPT VISIBILITY, CITATIONS & BRAND AUTHORITY -->
							<div class="swa-card" style="margin-top:18px;">
								<div class="swa-card-header"
									style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
									<div>
										<h3><?php esc_html_e('GEO Giai đoạn 2 — Hiển thị AI, Trích dẫn & Uy tín Thương hiệu', 'seo-web-analytics'); ?>
										</h3>
										<p class="swa-subtitle" id="swa-geo-vis-time">
											<?php esc_html_e('Nhập bộ Prompt khách hàng hay hỏi AI (mỗi dòng 1 câu, tối đa 15 câu/lần) để kiểm tra tỷ lệ nhắc thương hiệu & nguồn trích dẫn qua Gemini Search Grounding / Perplexity.', 'seo-web-analytics'); ?>
										</p>
									</div>
									<button type="button" id="swa-run-geo-vis-btn" class="swa-btn swa-btn--primary"
										style="height:34px;">
										<span><?php esc_html_e('Kiểm tra AI Visibility', 'seo-web-analytics'); ?></span>
									</button>
								</div>

								<div style="margin-bottom:14px;">
									<textarea id="swa-geo-prompts" rows="4"
										style="width:100%;padding:8px 10px;border:1px solid var(--swa-color-border);border-radius:6px;font-family:var(--swa-font-mono);font-size:12.5px;"
										placeholder="best 4 island tour in phu quoc&#10;phu quoc private car rental with driver&#10;best tour operator in phu quoc"></textarea>
								</div>

								<div class="swa-kpi-grid" id="swa-geo-vis-kpis" style="margin-bottom:14px;"></div>

								<div class="swa-opp-grid">
									<div class="swa-opp-card" style="grid-column: 1 / -1;">
										<div class="swa-opp-card__head">
											<h3><?php esc_html_e('Kết quả theo từng Prompt (Brand Mention & Citations)', 'seo-web-analytics'); ?>
											</h3>
										</div>
										<div class="swa-table-responsive">
											<table class="swa-lp-table">
												<thead>
													<tr>
														<th style="width:22%;">
															<?php esc_html_e('Prompt mục tiêu', 'seo-web-analytics'); ?>
														</th>
														<th><?php esc_html_e('AI Engine', 'seo-web-analytics'); ?></th>
														<th><?php esc_html_e('Nhắc Brand?', 'seo-web-analytics'); ?></th>
														<th><?php esc_html_e('Trích dẫn Domain?', 'seo-web-analytics'); ?></th>
														<th style="width:24%;">
															<?php esc_html_e('Nguồn AI trích dẫn', 'seo-web-analytics'); ?>
														</th>
														<th style="width:26%;">
															<?php esc_html_e('Trích đoạn câu trả lời', 'seo-web-analytics'); ?>
														</th>
													</tr>
												</thead>
												<tbody id="swa-geo-vis-tbody">
													<tr>
														<td colspan="6">
															<?php esc_html_e('Nhập Prompt và bấm "Kiểm tra AI Visibility" để xem kết quả.', 'seo-web-analytics'); ?>
														</td>
													</tr>
												</tbody>
											</table>
										</div>
									</div>

									<div class="swa-opp-card" style="grid-column: 1 / -1;">
										<div class="swa-opp-card__head">
											<h3><?php esc_html_e('Bảng xếp hạng Nguồn được AI trích dẫn nhiều nhất (Brand vs Đối thủ)', 'seo-web-analytics'); ?>
											</h3>
										</div>
										<div id="swa-geo-domains-list" class="swa-opp-list"></div>
									</div>
								</div>
							</div>

							<?php self::render_geo_phase4_section(); ?>
							<?php self::render_geo_phase5_section(); ?>
						</div>

						<?php self::render_roadmap_tab_panel(); ?>
						<?php self::render_blog_tab_panel(); ?>

					<?php endif; ?>
				</div>

				<!-- URL Trend Modal -->
				<div id="swa-url-modal" class="swa-modal" style="display:none;" role="dialog" aria-modal="true"
					aria-labelledby="swa-modal-title">
					<div class="swa-modal__backdrop"></div>
					<div class="swa-modal__dialog">
						<div class="swa-modal__header">
							<h3 id="swa-modal-title"><?php esc_html_e('Xu hướng URL', 'seo-web-analytics'); ?></h3>
							<button type="button" class="swa-modal__close"
								aria-label="<?php esc_attr_e('Đóng', 'seo-web-analytics'); ?>">&times;</button>
						</div>
						<div class="swa-modal__body">
							<canvas id="swa-url-trend-chart"></canvas>
						</div>
					</div>
				</div>

				<!-- Conversion Breakdown Modal (Page + Event) -->
				<div id="swa-conv-modal" class="swa-modal" style="display:none;" role="dialog" aria-modal="true"
					aria-labelledby="swa-conv-modal-title">
					<div class="swa-modal__backdrop"></div>
					<div class="swa-modal__dialog" style="max-width:760px;">
						<div class="swa-modal__header">
							<h3 id="swa-conv-modal-title"><?php esc_html_e('Chi tiết Chuyển đổi & Doanh thu (Trang & Event GA4)', 'seo-web-analytics'); ?></h3>
							<button type="button" class="swa-modal__close"
								aria-label="<?php esc_attr_e('Đóng', 'seo-web-analytics'); ?>">&times;</button>
						</div>
						<div class="swa-modal__body" id="swa-conv-modal-body"></div>
					</div>
				</div>

				<!-- Action Plan Modal -->
				<div id="swa-action-modal" class="swa-modal" style="display:none;" role="dialog" aria-modal="true"
					aria-labelledby="swa-action-modal-title">
					<div class="swa-modal__backdrop"></div>
					<div class="swa-modal__dialog" style="max-width:680px;">
						<div class="swa-modal__header">
							<h3 id="swa-action-modal-title">
								<?php esc_html_e('Tạo / Sửa Nhiệm vụ SEO (Action Plan)', 'seo-web-analytics'); ?>
							</h3>
							<button type="button" class="swa-modal__close"
								aria-label="<?php esc_attr_e('Đóng', 'seo-web-analytics'); ?>">&times;</button>
						</div>
						<form id="swa-action-form" class="swa-action-form">
							<input type="hidden" id="swa-act-id" value="0" />
							<input type="hidden" id="swa-act-baseline" value="" />
							<div class="swa-form-grid">
								<div class="swa-form-field swa-form-field--full">
									<label
										for="swa-act-title"><?php esc_html_e('1. Vấn đề phát hiện *', 'seo-web-analytics'); ?></label>
									<input type="text" id="swa-act-title" required
										placeholder="VD: Trang Tour 4 Đảo giảm 20% Clicks dù Impressions giữ nguyên" />
								</div>
								<div class="swa-form-field">
									<label
										for="swa-act-priority"><?php esc_html_e('2. Mức độ ưu tiên', 'seo-web-analytics'); ?></label>
									<select id="swa-act-priority">
										<option value="P1">P1 – Khẩn cấp (Xử lý ngay)</option>
										<option value="P2" selected>P2 – Ưu tiên cao</option>
										<option value="P3">P3 – Trung bình</option>
										<option value="P4">P4 – Dài hạn</option>
									</select>
								</div>
								<div class="swa-form-field">
									<label
										for="swa-act-status"><?php esc_html_e('3. Trạng thái triển khai', 'seo-web-analytics'); ?></label>
									<select id="swa-act-status">
										<option value="rework">Cần làm lại</option>
										<option value="todo">Cần làm</option>
										<option value="in_progress">Đang triển khai</option>
										<option value="done">Hoàn thành</option>
										<option value="closed">Đã đóng (Verified)</option>
									</select>
								</div>
								<div class="swa-form-field">
									<label
										for="swa-act-url"><?php esc_html_e('4. URL mục tiêu', 'seo-web-analytics'); ?></label>
									<input type="url" id="swa-act-url" placeholder="https://..." />
								</div>
								<div class="swa-form-field">
									<label
										for="swa-act-query"><?php esc_html_e('5. Từ khóa liên quan', 'seo-web-analytics'); ?></label>
									<input type="text" id="swa-act-query" placeholder="VD: phu quoc 4 island tour" />
								</div>
								<div class="swa-form-field swa-form-field--full">
									<label
										for="swa-act-evidence"><?php esc_html_e('6. Dữ liệu chứng minh', 'seo-web-analytics'); ?></label>
									<textarea id="swa-act-evidence" rows="2"
										placeholder="VD: CTR 1.4%, Position 12.5, Impressions 1,200/28d..."></textarea>
								</div>
								<div class="swa-form-field swa-form-field--full">
									<label
										for="swa-act-cause"><?php esc_html_e('7. Nguyên nhân có khả năng xảy ra', 'seo-web-analytics'); ?></label>
									<textarea id="swa-act-cause" rows="2"
										placeholder="VD: Title chưa hấp dẫn hoặc đối thủ mới lên Top..."></textarea>
								</div>
								<div class="swa-form-field swa-form-field--full">
									<label
										for="swa-act-solution"><?php esc_html_e('8. Giải pháp cụ thể', 'seo-web-analytics'); ?></label>
									<textarea id="swa-act-solution" rows="2"
										placeholder="VD: Viết lại Title + Meta Description, bổ sung FAQ Schema..."></textarea>
								</div>
								<div class="swa-form-field swa-form-field--full">
									<label for="swa-act-kpi"><?php esc_html_e('8. KPI kỳ vọng', 'seo-web-analytics'); ?></label>
									<input type="text" id="swa-act-kpi" placeholder="VD: Tăng CTR lên >= 3.0% và lọt Top 8" />
								</div>
								<div class="swa-form-field swa-form-field--full">
									<label
										for="swa-act-measure"><?php esc_html_e('9. Cách đo lường kết quả sau khi triển khai', 'seo-web-analytics'); ?></label>
									<textarea id="swa-act-measure" rows="2"
										placeholder="VD: So sánh Clicks, CTR và Position tại cột Before → Nay sau 14 và 28 ngày..."></textarea>
								</div>
							</div>
							<div class="swa-modal__footer">
								<button type="button"
									class="swa-btn swa-btn--secondary swa-modal__close"><?php esc_html_e('Hủy', 'seo-web-analytics'); ?></button>
								<button type="submit"
									class="swa-btn swa-btn--primary"><?php esc_html_e('Lưu Nhiệm vụ', 'seo-web-analytics'); ?></button>
							</div>
						</form>
					</div>
				</div>

				<!-- GEO Phase 3: AI Content Optimizer Modal -->
				<div id="swa-geo-opt-modal" class="swa-modal" style="display:none;" role="dialog" aria-modal="true"
					aria-labelledby="swa-geo-opt-title">
					<div class="swa-modal__backdrop"></div>
					<div class="swa-modal__dialog" style="max-width:760px;max-height:88vh;overflow-y:auto;">
						<div class="swa-modal__header">
							<h3 id="swa-geo-opt-title"><?php esc_html_e('GEO Content Optimizer (AI)', 'seo-web-analytics'); ?>
							</h3>
							<button type="button" class="swa-modal__close"
								aria-label="<?php esc_attr_e('Đóng', 'seo-web-analytics'); ?>">&times;</button>
						</div>
						<div id="swa-geo-opt-body" class="swa-action-form">
							<p><?php esc_html_e('Đang phân tích nội dung & sinh đề xuất tối ưu GEO bằng Gemini...', 'seo-web-analytics'); ?>
							</p>
						</div>
						<div class="swa-modal__footer">
							<button type="button" id="swa-geo-opt-regen"
								class="swa-btn swa-btn--secondary"><?php esc_html_e('Tạo lại bằng AI', 'seo-web-analytics'); ?></button>
							<button type="button"
								class="swa-btn swa-btn--primary swa-modal__close"><?php esc_html_e('Đóng', 'seo-web-analytics'); ?></button>
						</div>
					</div>
				</div>

				<!-- Low CTR Page Scanner & Optimizer Modal -->
				<div id="swa-ctr-opt-modal" class="swa-modal" style="display:none;" role="dialog" aria-modal="true"
					aria-labelledby="swa-ctr-opt-title">
					<div class="swa-modal__backdrop"></div>
					<div class="swa-modal__dialog" style="max-width:780px;max-height:88vh;overflow-y:auto;">
						<div class="swa-modal__header">
							<h3 id="swa-ctr-opt-title">
								<?php esc_html_e('Phân tích & Giải pháp Tăng Click (Low CTR)', 'seo-web-analytics'); ?>
							</h3>
							<button type="button" class="swa-modal__close"
								aria-label="<?php esc_attr_e('Đóng', 'seo-web-analytics'); ?>">&times;</button>
						</div>
						<div id="swa-ctr-opt-body" class="swa-action-form">
							<p><?php esc_html_e('Đang quét HTML trang, đối chiếu từ khóa GSC và sinh giải pháp tăng CTR...', 'seo-web-analytics'); ?>
							</p>
						</div>
						<div class="swa-modal__footer">
							<button type="button" id="swa-ctr-opt-regen"
								class="swa-btn swa-btn--secondary"><?php esc_html_e('Quét lại & Tạo lại gợi ý', 'seo-web-analytics'); ?></button>
							<button type="button"
								class="swa-btn swa-btn--primary swa-modal__close"><?php esc_html_e('Đóng', 'seo-web-analytics'); ?></button>
						</div>
					</div>
				</div>

				<!-- Top 10 Push (Heading H2/H3, In-Depth Section & Internal Links) Modal -->
				<div id="swa-top10-opt-modal" class="swa-modal" style="display:none;" role="dialog" aria-modal="true"
					aria-labelledby="swa-top10-opt-title">
					<div class="swa-modal__backdrop"></div>
					<div class="swa-modal__dialog" style="max-width:820px;max-height:88vh;overflow-y:auto;">
						<div class="swa-modal__header">
							<h3 id="swa-top10-opt-title">
								<?php esc_html_e('Quét & Gợi ý Đẩy Top 10 (Heading, Section & Internal Link)', 'seo-web-analytics'); ?>
							</h3>
							<button type="button" class="swa-modal__close"
								aria-label="<?php esc_attr_e('Đóng', 'seo-web-analytics'); ?>">&times;</button>
						</div>
						<div id="swa-top10-opt-body" class="swa-action-form">
							<p><?php esc_html_e('Đang quét cấu trúc Heading H1–H3, đối chiếu bài liên quan cho Internal Link & tạo section chuyên sâu...', 'seo-web-analytics'); ?>
							</p>
						</div>
						<div class="swa-modal__footer">
							<button type="button" id="swa-top10-opt-regen"
								class="swa-btn swa-btn--secondary"><?php esc_html_e('Quét lại & Tạo lại gợi ý', 'seo-web-analytics'); ?></button>
							<button type="button"
								class="swa-btn swa-btn--primary swa-modal__close"><?php esc_html_e('Đóng', 'seo-web-analytics'); ?></button>
						</div>
					</div>
				</div>
				<?php
	}

	/**
	 * Render Settings Page HTML.
	 */
	public static function render_settings_page(): void
	{
		if (!current_user_can('manage_options')) {
			return;
		}

		$json_raw = (string) get_option('swa_service_account_json', '');
		$auto_sync = (bool) get_option('swa_auto_sync_enabled', true);
		$decoded = json_decode($json_raw, true);
		$email = is_array($decoded) && !empty($decoded['client_email']) ? $decoded['client_email'] : '';
		?>
				<div class="wrap swa-wrap">
					<h1><?php esc_html_e('SEO Web Analytics — Cài đặt Google API', 'seo-web-analytics'); ?></h1>
					<?php settings_errors(); ?>

					<div class="swa-card" style="max-width: 860px; margin-top: 20px;">
						<form method="post" action="options.php">
							<?php settings_fields('swa_settings_group'); ?>
							<table class="form-table">
								<tr>
									<th><label
											for="swa_service_account_json"><?php esc_html_e('Google Service Account JSON Key', 'seo-web-analytics'); ?></label>
									</th>
									<td>
										<textarea id="swa_service_account_json" name="swa_service_account_json" rows="10"
											class="large-text code"
											placeholder='{"type": "service_account", "project_id": "...", "private_key": "-----BEGIN PRIVATE KEY-----\n...", "client_email": "..."}'><?php echo esc_textarea($json_raw); ?></textarea>
										<?php if ($email): ?>
											<p class="description" style="color:#007017;">
												<strong><?php esc_html_e('Service Account Email:', 'seo-web-analytics'); ?></strong>
												<code><?php echo esc_html($email); ?></code>
												—
												<?php esc_html_e('Hãy cấp quyền Viewer cho email này trong GA4 Property và Google Search Console của bạn.', 'seo-web-analytics'); ?>
											</p>
										<?php else: ?>
											<p class="description">
												<?php esc_html_e('Dán toàn bộ nội dung file .json tải về từ Google Cloud Console (IAM & Admin → Service Accounts → Keys).', 'seo-web-analytics'); ?>
											</p>
											<!-- TAB 3: SEARCH QUERY INTELLIGENCE -->
											<div id="swa-tab-queries" class="swa-tab-panel" role="tabpanel">
												<div class="swa-card">
													<div class="swa-lp-toolbar">
														<div class="swa-group-pills" id="swa-query-bucket-pills">
															<button type="button" class="swa-pill is-active" data-bucket="ALL">Tất
																cả <span class="count">0</span></button>
															<button type="button" class="swa-pill" data-bucket="top1_3">Top 1–3
																<span class="count">0</span></button>
															<button type="button" class="swa-pill" data-bucket="top4_10">Top 4–10
																<span class="count">0</span></button>
															<button type="button" class="swa-pill" data-bucket="top11_20">Top 11–20
																<span class="count">0</span></button>
															<button type="button" class="swa-pill" data-bucket="top21_50">Top 21–50
																<span class="count">0</span></button>
															<button type="button" class="swa-pill" data-bucket="low_ctr">Impr. cao /
																CTR
																thấp <span class="count">0</span></button>
															<button type="button" class="swa-pill" data-bucket="dropped">Clicks giảm
																mạnh
																<span class="count">0</span></button>
															<button type="button" class="swa-pill"
																data-bucket="cannibal">Cannibalization
																<span class="count">0</span></button>
														</div>

														<div class="swa-query-filters">
															<select id="swa-intent-filter" class="swa-select"
																style="min-width:190px;height:34px!important;">
																<option value="ALL">
																	<?php esc_html_e('Tất cả Intent', 'seo-web-analytics'); ?>
																</option>
																<option value="transactional">
																	<?php esc_html_e('Đặt tour / Mua hàng (Transactional)', 'seo-web-analytics'); ?>
																</option>
																<option value="commercial">
																	<?php esc_html_e('Cân nhắc / So sánh (Commercial)', 'seo-web-analytics'); ?>
																</option>
																<option value="informational">
																	<?php esc_html_e('Tìm hiểu thông tin (Informational)', 'seo-web-analytics'); ?>
																</option>
																<option value="navigational">
																	<?php esc_html_e('Tìm thương hiệu (Navigational)', 'seo-web-analytics'); ?>
																</option>
															</select>
															<div class="swa-lp-search">
																<svg width="15" height="15" viewBox="0 0 24 24" fill="none"
																	stroke="currentColor" stroke-width="2" stroke-linecap="round"
																	stroke-linejoin="round" aria-hidden="true">
																	<circle cx="11" cy="11" r="8" />
																	<path d="m21 21-4.3-4.3" />
																</svg>
																<input type="search" id="swa-query-search"
																	placeholder="<?php esc_attr_e('Tìm từ khóa hoặc URL...', 'seo-web-analytics'); ?>" />
															</div>
														</div>
													</div>

													<div class="swa-table-responsive">
														<table class="swa-lp-table">
															<thead>
																<tr>
																	<th style="width: 24%;">
																		<?php esc_html_e('Search Query', 'seo-web-analytics'); ?>
																	</th>
																	<th><?php esc_html_e('Intent', 'seo-web-analytics'); ?></th>
																	<th style="width: 24%;">
																		<?php esc_html_e('Landing Page', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('Clicks', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('Impr.', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('CTR', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('Avg. Pos.', 'seo-web-analytics'); ?>
																	</th>
																	<th><?php esc_html_e('Trạng thái', 'seo-web-analytics'); ?></th>
																</tr>
															</thead>
															<tbody id="swa-queries-tbody">
																<tr>
																	<td colspan="8">
																		<?php esc_html_e('Đang tải dữ liệu từ khóa...', 'seo-web-analytics'); ?>
																	</td>
																</tr>
															</tbody>
														</table>
													</div>
												</div>
											</div>

											<!-- TAB 4: SEO OPPORTUNITIES -->
											<div id="swa-tab-opportunities" class="swa-tab-panel" role="tabpanel">
												<div class="swa-opp-grid" id="swa-opp-container">
													<p><?php esc_html_e('Đang phân tích cơ hội SEO...', 'seo-web-analytics'); ?></p>
												</div>
											</div>

											<!-- TAB 5: SEO ACTION PLAN (P1-P4) -->
											<div id="swa-tab-actions" class="swa-tab-panel" role="tabpanel">
												<div class="swa-card">
													<div class="swa-lp-toolbar">
														<div class="swa-group-pills" id="swa-action-priority-pills">
															<button type="button" class="swa-pill is-active" data-priority="ALL">Tất
																cả
																<span class="count">0</span></button>
															<button type="button" class="swa-pill" data-priority="P1">P1 – Khẩn cấp
																<span class="count">0</span></button>
															<button type="button" class="swa-pill" data-priority="P2">P2 – Ưu tiên
																cao <span class="count">0</span></button>
															<button type="button" class="swa-pill" data-priority="P3">P3 – Trung
																bình <span class="count">0</span></button>
															<button type="button" class="swa-pill" data-priority="P4">P4 – Dài hạn
																<span class="count">0</span></button>
														</div>
														<div class="swa-query-filters">
															<select id="swa-action-status-filter" class="swa-select"
																style="min-width:160px;height:34px!important;">
																<option value="ALL">
																	<?php esc_html_e('Tất cả trạng thái', 'seo-web-analytics'); ?>
																</option>
																<option value="rework">
																	<?php esc_html_e('Cần làm lại', 'seo-web-analytics'); ?>
																</option>
																<option value="todo">
																	<?php esc_html_e('Cần làm', 'seo-web-analytics'); ?>
																</option>
																<option value="in_progress">
																	<?php esc_html_e('Đang triển khai', 'seo-web-analytics'); ?>
																</option>
																<option value="done">
																	<?php esc_html_e('Hoàn thành', 'seo-web-analytics'); ?>
																</option>
																<option value="closed">
																	<?php esc_html_e('Đã đóng (Verified)', 'seo-web-analytics'); ?>
																</option>
															</select>
														</div>
													</div>

													<div class="swa-table-responsive">
														<table class="swa-lp-table">
															<thead>
																<tr>
																	<th style="width:90px;">
																		<?php esc_html_e('Ưu tiên', 'seo-web-analytics'); ?>
																	</th>
																	<th style="width:26%;">
																		<?php esc_html_e('Vấn đề & Giải pháp', 'seo-web-analytics'); ?>
																	</th>
																	<th style="width:20%;">
																		<?php esc_html_e('URL / Từ khóa', 'seo-web-analytics'); ?>
																	</th>
																	<th><?php esc_html_e('KPI kỳ vọng', 'seo-web-analytics'); ?>
																	</th>
																	<th><?php esc_html_e('Đo lường (Before → Nay)', 'seo-web-analytics'); ?>
																	</th>
																	<th style="width:140px;">
																		<?php esc_html_e('Trạng thái', 'seo-web-analytics'); ?>
																	</th>
																	<th style="width:90px;text-align:center;">
																		<?php esc_html_e('Thao tác', 'seo-web-analytics'); ?>
																	</th>
																</tr>
															</thead>
															<tbody id="swa-actions-tbody">
																<tr>
																	<td colspan="7">
																		<?php esc_html_e('Chưa có nhiệm vụ SEO nào.', 'seo-web-analytics'); ?>
																	</td>
																</tr>
															</tbody>
														</table>
													</div>
												</div>
											</div>

											<!-- TAB 6: GA4 BEHAVIOR & CONVERSION (6 KEY QUESTIONS) -->
											<div id="swa-tab-behavior" class="swa-tab-panel" role="tabpanel">
												<div class="swa-opp-grid" id="swa-behavior-container">
													<p><?php esc_html_e('Đang phân tích hành vi & chuyển đổi GA4...', 'seo-web-analytics'); ?>
													</p>
												</div>
											</div>

											<!-- TAB 7: CONTENT & TOPICAL AUTHORITY -->
											<div id="swa-tab-content" class="swa-tab-panel" role="tabpanel">
												<div class="swa-section-head">
													<h3 class="swa-section-label">
														<?php esc_html_e('1. Hiệu suất Nội dung (Từ GSC + GA4)', 'seo-web-analytics'); ?>
													</h3>
												</div>
												<div class="swa-opp-grid" id="swa-content-perf-grid" style="margin-bottom:18px;">
													<p><?php esc_html_e('Đang phân tích hiệu suất nội dung...', 'seo-web-analytics'); ?>
													</p>
												</div>

												<div class="swa-section-head">
													<h3 class="swa-section-label">
														<?php esc_html_e('2. Cấu trúc Nội dung (Cụm chủ đề, Ăn thịt từ khóa & Khoảng trống)', 'seo-web-analytics'); ?>
													</h3>
												</div>
												<div class="swa-card" style="margin-bottom:18px;">
													<div class="swa-table-responsive">
														<table class="swa-lp-table">
															<thead>
																<tr>
																	<th><?php esc_html_e('Cụm chủ đề (Cluster)', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('Số URL', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('Clicks', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('Impr.', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('Org. Sessions', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('Query Top 10', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('Trùng Intent', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('Content Gap', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('Pos. TB', 'seo-web-analytics'); ?>
																	</th>
																	<th><?php esc_html_e('Đánh giá Authority', 'seo-web-analytics'); ?>
																	</th>
																</tr>
															</thead>
															<tbody id="swa-clusters-tbody">
																<tr>
																	<td colspan="10">
																		<?php esc_html_e('Đang phân tích cụm chủ đề...', 'seo-web-analytics'); ?>
																	</td>
																</tr>
															</tbody>
														</table>
													</div>
												</div>

												<div class="swa-section-head">
													<h3 class="swa-section-label">
														<?php esc_html_e('3. Chất lượng Nội dung & Kiểm tra On-page (Title, H1-H3, Ngữ nghĩa, E-E-A-T, CTA, Liên kết nội bộ)', 'seo-web-analytics'); ?>
													</h3>
												</div>
												<div class="swa-card">
													<div class="swa-lp-toolbar">
														<div>
															<p class="swa-subtitle" id="swa-audit-time">
																<?php esc_html_e('Kiểm tra Title/Meta, H1/H2/H3, Semantic Coverage với từ khóa chính, Incoming/Outbound Internal Links, E-E-A-T & CTA.', 'seo-web-analytics'); ?>
															</p>
														</div>
														<button type="button" id="swa-run-audit-btn"
															class="swa-btn swa-btn--primary" style="height:34px;">
															<svg width="14" height="14" viewBox="0 0 24 24" fill="none"
																stroke="currentColor" stroke-width="2" stroke-linecap="round"
																stroke-linejoin="round" aria-hidden="true">
																<circle cx="11" cy="11" r="8" />
																<path d="m21 21-4.3-4.3" />
															</svg>
															<span><?php esc_html_e('Quét Kiểm tra On-page', 'seo-web-analytics'); ?></span>
														</button>
													</div>
													<div class="swa-table-responsive">
														<table class="swa-lp-table">
															<thead>
																<tr>
																	<th style="width:22%;">
																		<?php esc_html_e('URL & Query chính', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('HTTP', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('Số chữ', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('Title / Meta', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('H1 / H2 / H3', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('Int. Link (In/Out)', 'seo-web-analytics'); ?>
																	</th>
																	<th><?php esc_html_e('Semantic / CTA / Schema', 'seo-web-analytics'); ?>
																	</th>
																	<th style="width:24%;">
																		<?php esc_html_e('Vấn đề cần tối ưu', 'seo-web-analytics'); ?>
																	</th>
																</tr>
															</thead>
															<tbody id="swa-audit-tbody">
																<tr>
																	<td colspan="8">
																		<?php esc_html_e('Bấm "Quét On-page Audit" để kiểm tra cấu trúc nội dung thực tế của website.', 'seo-web-analytics'); ?>
																	</td>
																</tr>
															</tbody>
														</table>
													</div>
												</div>
											</div>

											<!-- TAB 8: TECHNICAL SEO & TIMELINE ANNOTATIONS -->
											<div id="swa-tab-technical" class="swa-tab-panel" role="tabpanel">
												<div class="swa-lp-toolbar" style="margin-bottom:14px;">
													<div>
														<h3 style="margin:0 0 2px;font-size:15px;color:var(--swa-color-fg);">
															<?php esc_html_e('Kiểm tra SEO Kỹ thuật & Core Web Vitals', 'seo-web-analytics'); ?>
														</h3>
														<p class="swa-subtitle" id="swa-tech-time">
															<?php esc_html_e('Kiểm tra robots.txt, Sitemap, Core Web Vitals (LCP, INP, CLS), Redirect Chains, Canonical, Meta Robots, Schema @type & GSC Index.', 'seo-web-analytics'); ?>
														</p>
													</div>
													<button type="button" id="swa-run-tech-btn" class="swa-btn swa-btn--primary">
														<svg width="14" height="14" viewBox="0 0 24 24" fill="none"
															stroke="currentColor" stroke-width="2" stroke-linecap="round"
															stroke-linejoin="round" aria-hidden="true">
															<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
														</svg>
														<span><?php esc_html_e('Quét SEO Kỹ thuật', 'seo-web-analytics'); ?></span>
													</button>
												</div>

												<div class="swa-kpi-grid" id="swa-tech-overview" style="margin-bottom:16px;"></div>

												<div class="swa-card" style="margin-bottom:18px;">
													<div class="swa-card-header">
														<h3><?php esc_html_e('Kiểm tra kỹ thuật từng URL (Top 10 URL · GSC Index trên 5 URL đầu)', 'seo-web-analytics'); ?>
														</h3>
													</div>
													<div class="swa-table-responsive">
														<table class="swa-lp-table">
															<thead>
																<tr>
																	<th style="width:20%;">
																		<?php esc_html_e('URL', 'seo-web-analytics'); ?>
																	</th>
																	<th><?php esc_html_e('Redirect Chain', 'seo-web-analytics'); ?>
																	</th>
																	<th><?php esc_html_e('Canonical & Robots', 'seo-web-analytics'); ?>
																	</th>
																	<th><?php esc_html_e('Structured Data (@type)', 'seo-web-analytics'); ?>
																	</th>
																	<th><?php esc_html_e('GSC Indexing', 'seo-web-analytics'); ?>
																	</th>
																	<th style="width:22%;">
																		<?php esc_html_e('Cảnh báo kỹ thuật', 'seo-web-analytics'); ?>
																	</th>
																</tr>
															</thead>
															<tbody id="swa-tech-tbody">
																<tr>
																	<td colspan="6">
																		<?php esc_html_e('Bấm "Quét Technical SEO" để bắt đầu kiểm tra.', 'seo-web-analytics'); ?>
																	</td>
																</tr>
															</tbody>
														</table>
													</div>
												</div>

												<div class="swa-card">
													<div class="swa-card-header">
														<h3><?php esc_html_e('Nhật ký thay đổi kỹ thuật & Google Algorithm (Annotations)', 'seo-web-analytics'); ?>
														</h3>
														<p class="swa-subtitle">
															<?php esc_html_e('Ghi lại ngày deploy code, đổi theme, sửa nội dung lớn hoặc Google Core Update để đối chiếu với biến động traffic.', 'seo-web-analytics'); ?>
														</p>
													</div>
													<form id="swa-annotation-form"
														style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
														<input type="date" id="swa-ann-date" required
															style="height:34px;padding:0 8px;border:1px solid var(--swa-color-border);border-radius:6px;" />
														<select id="swa-ann-type" class="swa-select"
															style="min-width:150px;height:34px!important;">
															<option value="Technical">Thay đổi Kỹ thuật</option>
															<option value="Content">Cập nhật Nội dung</option>
															<option value="Google Update">Google Algorithm Update</option>
														</select>
														<input type="text" id="swa-ann-title" required
															placeholder="Mô tả sự kiện (VD: Bật cache, đổi title hàng loạt, Google Core Update...)"
															style="flex:1;min-width:240px;height:34px;padding:0 10px;border:1px solid var(--swa-color-border);border-radius:6px;" />
														<button type="submit" class="swa-btn swa-btn--primary"
															style="height:34px;">+ Lưu
															mốc</button>
													</form>
													<div id="swa-annotations-list" class="swa-opp-list"></div>
												</div>
											</div>

											<!-- TAB 9: AI SEARCH & GEO INTELLIGENCE (PHASE 1) -->
											<div id="swa-tab-geo" class="swa-tab-panel" role="tabpanel">
												<div class="swa-lp-toolbar" style="margin-bottom:14px;">
													<div>
														<h3 style="margin:0 0 2px;font-size:15px;color:var(--swa-color-fg);">
															<?php esc_html_e('Phân tích Tìm kiếm AI & GEO (Giai đoạn 1)', 'seo-web-analytics'); ?>
														</h3>
														<p class="swa-subtitle" id="swa-geo-time">
															<?php esc_html_e('Đo AI Referral Traffic từ GA4 (ChatGPT, Perplexity, Claude, Gemini), AI Crawlability (robots.txt / llms.txt) & điểm GEO Content Readiness.', 'seo-web-analytics'); ?>
														</p>
													</div>
													<div style="display:flex;gap:8px;flex-wrap:wrap;">
														<button type="button" id="swa-gen-llms-btn"
															class="swa-btn swa-btn--secondary">
															<span><?php esc_html_e('Tạo mẫu /llms.txt', 'seo-web-analytics'); ?></span>
														</button>
														<button type="button" id="swa-run-geo-btn" class="swa-btn swa-btn--primary">
															<svg width="14" height="14" viewBox="0 0 24 24" fill="none"
																stroke="currentColor" stroke-width="2" stroke-linecap="round"
																stroke-linejoin="round" aria-hidden="true">
																<path
																	d="m12 3-1.912 5.813a2 2 0 0 1-1.275 1.275L3 12l5.813 1.912a2 2 0 0 1 1.275 1.275L12 21l1.912-5.813a2 2 0 0 1 1.275-1.275L21 12l-5.813-1.912a2 2 0 0 1-1.275-1.275L12 3Z" />
															</svg>
															<span><?php esc_html_e('Quét GEO Audit (Toàn bộ URL)', 'seo-web-analytics'); ?></span>
														</button>
													</div>
												</div>

												<div id="swa-llms-box" class="swa-card" style="display:none;margin-bottom:14px;">
													<div class="swa-card-header"
														style="display:flex;justify-content:space-between;align-items:center;">
														<h3><?php esc_html_e('Nội dung mẫu /llms.txt (Copy lưu vào thư mục gốc website)', 'seo-web-analytics'); ?>
														</h3>
														<button type="button" id="swa-copy-llms-btn"
															class="swa-btn swa-btn--secondary"
															style="height:28px;font-size:12px;">Copy</button>
													</div>
													<textarea id="swa-llms-preview" rows="10" readonly
														style="width:100%;font-family:var(--swa-font-mono);font-size:12px;padding:10px;border:1px solid var(--swa-color-border);border-radius:6px;background:var(--swa-color-bg);"></textarea>
												</div>

												<div id="swa-geo-progress" class="swa-card"
													style="display:none;margin-bottom:14px;padding:12px 16px;">
													<div
														style="display:flex;justify-content:space-between;font-size:12.5px;font-weight:600;margin-bottom:6px;">
														<span
															id="swa-geo-progress-text"><?php esc_html_e('Đang chuẩn bị quét...', 'seo-web-analytics'); ?></span>
														<span id="swa-geo-progress-pct"
															style="font-family:var(--swa-font-mono);">0%</span>
													</div>
													<div class="swa-dist-bar">
														<div id="swa-geo-progress-fill" class="swa-dist-fill swa-dist-fill--B"
															style="width:0%;"></div>
													</div>
												</div>

												<div class="swa-kpi-grid" id="swa-geo-kpis" style="margin-bottom:16px;"></div>

												<div class="swa-opp-grid" style="margin-bottom:18px;">
													<div class="swa-opp-card">
														<div class="swa-opp-card__head">
															<h3><?php esc_html_e('Traffic từ công cụ AI (GA4 AI Referral)', 'seo-web-analytics'); ?>
															</h3>
															<span class="swa-period-badge" id="swa-ai-ref-badge">0 nguồn</span>
														</div>
														<p class="swa-opp-card__desc">
															<?php esc_html_e('Lượt truy cập thực tế từ ChatGPT, Perplexity, Claude, Gemini, Copilot.', 'seo-web-analytics'); ?>
														</p>
														<div id="swa-ai-ref-list" class="swa-opp-list"></div>
													</div>

													<div class="swa-opp-card">
														<div class="swa-opp-card__head">
															<h3><?php esc_html_e('AI Crawlability (robots.txt & /llms.txt)', 'seo-web-analytics'); ?>
															</h3>
															<span class="swa-period-badge" id="swa-llms-badge">—</span>
														</div>
														<p class="swa-opp-card__desc">
															<?php esc_html_e('Kiểm tra các bot AI có được phép thu thập dữ liệu để trích dẫn nguồn hay không.', 'seo-web-analytics'); ?>
														</p>
														<div id="swa-ai-bots-list" class="swa-opp-list"></div>
													</div>
												</div>

												<div class="swa-card">
													<div class="swa-card-header">
														<h3><?php esc_html_e('Điểm Tối ưu Nội dung GEO (Toàn bộ URL đang theo dõi)', 'seo-web-analytics'); ?>
														</h3>
														<p class="swa-subtitle">
															<?php esc_html_e('Chấm điểm mức độ thân thiện cho AI trích xuất (Lists/Tables, FAQ Q&A, Heading H2/H3, Số liệu thực tế, Entity Schema) & tự động đẩy task vào Tab 05.', 'seo-web-analytics'); ?>
														</p>
													</div>
													<div class="swa-table-responsive">
														<table class="swa-lp-table">
															<thead>
																<tr>
																	<th style="width:24%;">
																		<?php esc_html_e('URL', 'seo-web-analytics'); ?>
																	</th>
																	<th class="is-num">
																		<?php esc_html_e('GEO Score', 'seo-web-analytics'); ?>
																	</th>
																	<th><?php esc_html_e('List / Bảng', 'seo-web-analytics'); ?>
																	</th>
																	<th><?php esc_html_e('FAQ / Hỏi-Đáp', 'seo-web-analytics'); ?>
																	</th>
																	<th><?php esc_html_e('Số liệu thực', 'seo-web-analytics'); ?>
																	</th>
																	<th><?php esc_html_e('Entity Schema', 'seo-web-analytics'); ?>
																	</th>
																	<th style="width:24%;">
																		<?php esc_html_e('Giải pháp tối ưu GEO', 'seo-web-analytics'); ?>
																	</th>
																	<th style="width:96px;text-align:center;">
																		<?php esc_html_e('Tối ưu AI', 'seo-web-analytics'); ?>
																	</th>
																</tr>
															</thead>
															<tbody id="swa-geo-tbody">
																<tr>
																	<td colspan="8">
																		<?php esc_html_e('Bấm "Quét GEO Audit" để chấm điểm tối ưu AI Search cho website.', 'seo-web-analytics'); ?>
																	</td>
																</tr>
															</tbody>
														</table>
													</div>
												</div>

												<!-- GEO PHASE 2: PROMPT VISIBILITY, CITATIONS & BRAND AUTHORITY -->
												<div class="swa-card" style="margin-top:18px;">
													<div class="swa-card-header"
														style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
														<div>
															<h3><?php esc_html_e('GEO Giai đoạn 2 — Hiển thị AI, Trích dẫn & Uy tín Thương hiệu', 'seo-web-analytics'); ?>
															</h3>
															<p class="swa-subtitle" id="swa-geo-vis-time">
																<?php esc_html_e('Nhập bộ Prompt khách hàng hay hỏi AI (mỗi dòng 1 câu, tối đa 15 câu/lần) để kiểm tra tỷ lệ nhắc thương hiệu & nguồn trích dẫn qua Gemini Search Grounding / Perplexity.', 'seo-web-analytics'); ?>
															</p>
														</div>
														<button type="button" id="swa-run-geo-vis-btn"
															class="swa-btn swa-btn--primary" style="height:34px;">
															<span><?php esc_html_e('Kiểm tra AI Visibility', 'seo-web-analytics'); ?></span>
														</button>
													</div>

													<div style="margin-bottom:14px;">
														<textarea id="swa-geo-prompts" rows="4"
															style="width:100%;padding:8px 10px;border:1px solid var(--swa-color-border);border-radius:6px;font-family:var(--swa-font-mono);font-size:12.5px;"
															placeholder="best 4 island tour in phu quoc&#10;phu quoc private car rental with driver&#10;best tour operator in phu quoc"></textarea>
													</div>

													<div class="swa-kpi-grid" id="swa-geo-vis-kpis" style="margin-bottom:14px;">
													</div>

													<div class="swa-opp-grid">
														<div class="swa-opp-card" style="grid-column: 1 / -1;">
															<div class="swa-opp-card__head">
																<h3><?php esc_html_e('Kết quả theo từng Prompt (Brand Mention & Citations)', 'seo-web-analytics'); ?>
																</h3>
															</div>
															<div class="swa-table-responsive">
																<table class="swa-lp-table">
																	<thead>
																		<tr>
																			<th style="width:22%;">
																				<?php esc_html_e('Prompt mục tiêu', 'seo-web-analytics'); ?>
																			</th>
																			<th><?php esc_html_e('AI Engine', 'seo-web-analytics'); ?>
																			</th>
																			<th><?php esc_html_e('Nhắc Brand?', 'seo-web-analytics'); ?>
																			</th>
																			<th><?php esc_html_e('Trích dẫn Domain?', 'seo-web-analytics'); ?>
																			</th>
																			<th style="width:24%;">
																				<?php esc_html_e('Nguồn AI trích dẫn', 'seo-web-analytics'); ?>
																			</th>
																			<th style="width:26%;">
																				<?php esc_html_e('Trích đoạn câu trả lời', 'seo-web-analytics'); ?>
																			</th>
																		</tr>
																	</thead>
																	<tbody id="swa-geo-vis-tbody">
																		<tr>
																			<td colspan="6">
																				<?php esc_html_e('Nhập Prompt và bấm "Kiểm tra AI Visibility" để xem kết quả.', 'seo-web-analytics'); ?>
																			</td>
																		</tr>
																	</tbody>
																</table>
															</div>
														</div>

														<div class="swa-opp-card" style="grid-column: 1 / -1;">
															<div class="swa-opp-card__head">
																<h3><?php esc_html_e('Bảng xếp hạng Nguồn được AI trích dẫn nhiều nhất (Brand vs Đối thủ)', 'seo-web-analytics'); ?>
																</h3>
															</div>
															<div id="swa-geo-domains-list" class="swa-opp-list"></div>
														</div>
													</div>
												</div>

												<?php self::render_geo_phase4_section(); ?>
												<?php self::render_geo_phase5_section(); ?>
											</div>

											<?php self::render_roadmap_tab_panel(); ?>
						<?php self::render_blog_tab_panel(); ?>

										<?php endif; ?>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e('Tự động đồng bộ hàng ngày', 'seo-web-analytics'); ?></th>
									<td>
										<label>
											<input type="checkbox" name="swa_auto_sync_enabled" value="1" <?php checked($auto_sync); ?> />
											<?php esc_html_e('Bật WP-Cron tự động kéo dữ liệu GSC & GA4 mỗi ngày một lần', 'seo-web-analytics'); ?>
										</label>
									</td>
								</tr>
								<tr>
									<th><label
											for="swa_psi_api_key"><?php esc_html_e('PageSpeed Insights API Key (Tuỳ chọn)', 'seo-web-analytics'); ?></label>
									</th>
									<td>
										<input type="text" id="swa_psi_api_key" name="swa_psi_api_key" class="regular-text"
											value="<?php echo esc_attr((string) get_option('swa_psi_api_key', '')); ?>"
											placeholder="AIzaSy..." />
										<p class="description">
											<?php esc_html_e('Dùng cho Tab 08 (Core Web Vitals: LCP, INP, CLS). Có thể để trống để dùng hạn mức miễn phí mặc định hoặc nhập API Key từ Google Cloud để ổn định hơn.', 'seo-web-analytics'); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th><label
											for="swa_gemini_api_key"><?php esc_html_e('Google Gemini API Key (GEO Phase 2)', 'seo-web-analytics'); ?></label>
									</th>
									<td>
										<input type="password" id="swa_gemini_api_key" name="swa_gemini_api_key"
											class="regular-text"
											value="<?php echo esc_attr((string) get_option('swa_gemini_api_key', '')); ?>"
											placeholder="AIzaSy..." />
										<p class="description">
											<?php esc_html_e('Dùng cho Tab 09 (GEO Phase 2): gọi Gemini 3.5 Flash Lite kèm Google Search Grounding để kiểm tra Brand Mention & Citations.', 'seo-web-analytics'); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th><label
											for="swa_perplexity_api_key"><?php esc_html_e('Perplexity Sonar API Key (Tuỳ chọn)', 'seo-web-analytics'); ?></label>
									</th>
									<td>
										<input type="password" id="swa_perplexity_api_key" name="swa_perplexity_api_key"
											class="regular-text"
											value="<?php echo esc_attr((string) get_option('swa_perplexity_api_key', '')); ?>"
											placeholder="pplx-..." />
										<p class="description">
											<?php esc_html_e('Dùng thay thế hoặc dự phòng nếu chưa có Gemini API Key.', 'seo-web-analytics'); ?>
										</p>
									</td>
								</tr>
							</table>

							<div style="display:flex; gap:12px; align-items:center; margin-top:12px; flex-wrap:wrap;">
								<?php submit_button(__('Lưu cấu hình', 'seo-web-analytics'), 'primary', 'submit', false); ?>
								<button type="button" id="swa-test-conn-btn" class="button button-secondary">
									<?php esc_html_e('Test Connection (Kiểm tra xác thực Google)', 'seo-web-analytics'); ?>
								</button>
								<button type="button" id="swa-test-gemini-btn" class="button button-secondary">
									<?php esc_html_e('Kiểm tra Gemini Key & Grounding', 'seo-web-analytics'); ?>
								</button>
								<span id="swa-test-conn-result"></span>
								<span id="swa-test-gemini-result"></span>
							</div>
						</form>
					</div>
				</div>
				<?php
	}

	/**
	 * AJAX: Test Google Service Account connection.
	 */
	public static function ajax_test_connection(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$token = SWA_Google_Auth::get_access_token(0);
		if (is_wp_error($token)) {
			wp_send_json_error(array('message' => $token->get_error_message()));
		}

		$creds = SWA_Google_Auth::get_credentials(0);
		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: %s: service account email */
					__('Kết nối thành công! Đã lấy OAuth2 Token cho %s.', 'seo-web-analytics'),
					$creds['client_email'] ?? ''
				),
			)
		);
	}

	/**
	 * AJAX: Probe Gemini API Key with standard generateContent vs Google Search Grounding.
	 */
	public static function ajax_test_gemini_connection(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$api_key = isset($_POST['api_key']) ? sanitize_text_field(wp_unslash($_POST['api_key'])) : '';
		if ('' === $api_key) {
			$api_key = trim((string) get_option('swa_gemini_api_key', ''));
		}
		if ('' === $api_key) {
			wp_send_json_error(array('message' => __('Vui lòng nhập Google Gemini API Key trước khi kiểm tra.', 'seo-web-analytics')));
		}

		$diag = SWA_GEO::diagnose_gemini_key($api_key);
		if (!empty($diag['ok'])) {
			wp_send_json_success(
				array(
					'message'    => $diag['summary'],
					'diagnostic' => $diag,
				)
			);
		}

		wp_send_json_error(
			array(
				'message'    => $diag['summary'],
				'diagnostic' => $diag,
			)
		);
	}

	/**
	 * AJAX: Sync data for selected site (or all sites).
	 */
	public static function ajax_sync_data(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		if (function_exists('set_time_limit')) {
			@set_time_limit(300);
		}
		if (function_exists('ini_set')) {
			@ini_set('memory_limit', '256M');
		}

		register_shutdown_function(static function () {
			$err = error_get_last();
			$fatal_types = array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR);
			if ($err && in_array((int) $err['type'], $fatal_types, true)) {
				while (ob_get_level() > 0) {
					@ob_end_clean();
				}
				if (!headers_sent()) {
					status_header(200);
					header('Content-Type: application/json; charset=utf-8');
				}
				echo wp_json_encode(
					array(
						'success' => false,
						'data'    => array(
							'message' => sprintf(
								'PHP Fatal Error: %s (%s:%d)',
								$err['message'],
								basename((string) $err['file']),
								(int) $err['line']
							),
						),
					)
				);
			}
		});

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		$raw_days = isset($_POST['days']) ? absint($_POST['days']) : 28;
		$days = 1 === $raw_days ? 14 : max(14, min(180, $raw_days * 2));

		try {
			if ($site_id > 0) {
				$res = SWA_Sync::sync_site($site_id, $days);
				if (is_wp_error($res)) {
					wp_send_json_error(array('message' => $res->get_error_message()));
				}
				wp_send_json_success($res);
			}

			$results = SWA_Sync::sync_all_sites($days);
			$warnings = array();
			$total = 0;
			foreach ($results as $sid => $r) {
				if (is_wp_error($r)) {
					$warnings[] = get_the_title($sid) . ': ' . $r->get_error_message();
				} else {
					$total += (int) ($r['synced_rows'] ?? 0);
					if (!empty($r['warnings'])) {
						$warnings = array_merge($warnings, $r['warnings']);
					}
				}
			}

			wp_send_json_success(
				array(
					'synced_rows' => $total,
					'warnings' => $warnings,
				)
			);
		} catch (\Throwable $e) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						__('Lỗi đồng bộ: %s (%s:%d)', 'seo-web-analytics'),
						$e->getMessage(),
						basename($e->getFile()),
						$e->getLine()
					),
				)
			);
		}
	}

	/**
	 * AJAX: Get Overview KPIs, Daily Trend, and Landing Page Performance (Groups A-E).
	 */
	public static function ajax_get_dashboard_data(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		$raw_days = isset($_POST['days']) ? absint($_POST['days']) : 28;
		if (1 === $raw_days) {
			$days = 1;
			$end_date = function_exists('wp_date') ? wp_date('Y-m-d') : gmdate('Y-m-d');
			$start_date = $end_date;
			$prev_end = gmdate('Y-m-d', strtotime($start_date . ' -1 day'));
			$prev_start = $prev_end;
		} else {
			$days = max(7, min(90, $raw_days));
			$end_date = gmdate('Y-m-d', strtotime('-1 day'));
			$start_date = gmdate('Y-m-d', strtotime('-' . $days . ' days'));
			$prev_end = gmdate('Y-m-d', strtotime($start_date . ' -1 day'));
			$prev_start = gmdate('Y-m-d', strtotime($prev_end . ' -' . ($days - 1) . ' days'));
		}

		$curr_kpis = SWA_DB::get_overview_kpis($site_id, $start_date, $end_date);
		$prev_kpis = SWA_DB::get_overview_kpis($site_id, $prev_start, $prev_end);

		$deltas = array(
			'clicks' => SWA_Sync::pct_change($curr_kpis['clicks'], $prev_kpis['clicks']),
			'impressions' => SWA_Sync::pct_change($curr_kpis['impressions'], $prev_kpis['impressions']),
			'ctr' => round($curr_kpis['ctr'] - $prev_kpis['ctr'], 2),
			'position' => round($prev_kpis['position'] - $curr_kpis['position'], 1), // Positive = rank improved
			'sessions' => SWA_Sync::pct_change($curr_kpis['sessions'], $prev_kpis['sessions']),
			'engaged' => SWA_Sync::pct_change($curr_kpis['engaged_sessions'], $prev_kpis['engaged_sessions']),
			'engagement_rate' => round($curr_kpis['engagement_rate'] - $prev_kpis['engagement_rate'], 2),
			'key_events' => SWA_Sync::pct_change($curr_kpis['key_events'], $prev_kpis['key_events']),
		);

		$daily_trend = SWA_DB::get_daily_trend($site_id, $start_date, $end_date, 0);
		$raw_links = SWA_DB::get_links_performance($site_id, $start_date, $end_date, $prev_start, $prev_end);

		$group_counts = array('ALL' => 0, 'A' => 0, 'B' => 0, 'C' => 0, 'D' => 0, 'E' => 0, 'S' => 0);
		$landing_pages = array();

		foreach ($raw_links as $row) {
			$cls = SWA_Sync::classify_url($row);
			$clicks = (int) $row['curr_clicks'];
			$impressions = (int) $row['curr_impressions'];
			$sessions = (int) $row['curr_sessions'];
			$engaged = (int) $row['curr_engaged_sessions'];

			$group_counts['ALL']++;
			if (isset($group_counts[$cls['code']])) {
				$group_counts[$cls['code']]++;
			}

			$prev_clicks = (int) $row['prev_clicks'];
			$prev_impressions = (int) $row['prev_impressions'];
			$prev_position = round((float) $row['prev_position'], 1);
			$curr_position = round((float) $row['curr_position'], 1);
			$prev_sessions = (int) $row['prev_sessions'];

			$landing_pages[] = array(
				'id' => (int) $row['id'],
				'site_id' => (int) $row['site_id'],
				'url' => $row['url'],
				'path' => $row['path'],
				'primary_keyword' => (string) ($row['primary_keyword'] ?? ''),
				'target_intent' => (string) ($row['target_intent'] ?? ''),
				'clicks' => $clicks,
				'clicks_delta' => SWA_Sync::pct_change($clicks, $prev_clicks),
				'clicks_diff' => $clicks - $prev_clicks,
				'impressions' => $impressions,
				'impressions_delta' => SWA_Sync::pct_change($impressions, $prev_impressions),
				'impressions_diff' => $impressions - $prev_impressions,
				'ctr' => $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0,
				'position' => $curr_position,
				'prev_position' => $prev_position,
				'position_diff' => ($curr_position > 0 && $prev_position > 0) ? round($prev_position - $curr_position, 1) : 0.0,
				'sessions' => $sessions,
				'sessions_delta' => SWA_Sync::pct_change($sessions, $prev_sessions),
				'sessions_diff' => $sessions - $prev_sessions,
				'engagement_rate' => $sessions > 0 ? round(($engaged / $sessions) * 100, 1) : 0.0,
				'avg_time' => round((float) $row['curr_avg_time'], 1),
				'key_events' => (int) $row['curr_key_events'],
				'conv_rate' => $sessions > 0 ? round(((int) $row['curr_key_events'] / $sessions) * 100, 2) : 0.0,
				'revenue' => round((float) $row['curr_revenue'], 2),
				'group_code' => $cls['code'],
				'group_label' => $cls['label'],
				'group_reason' => $cls['reason'],
			);
		}

		$raw_queries = SWA_DB::get_site_queries($site_id, $days);
		$query_pages = array();
		foreach ($raw_queries as $qr) {
			$qh = $qr['query_hash'];
			$ph = $qr['page_hash'];
			if (!isset($query_pages[$qh])) {
				$query_pages[$qh] = array();
			}
			$query_pages[$qh][$ph] = array(
				'page_url' => $qr['page_url'],
				'clicks' => (int) $qr['curr_clicks'],
				'impressions' => (int) $qr['curr_impressions'],
				'position' => round((float) $qr['curr_position'], 1),
			);
		}

		$bucket_counts = array(
			'ALL' => 0,
			'top1_3' => 0,
			'top4_10' => 0,
			'top11_20' => 0,
			'top21_50' => 0,
			'low_ctr' => 0,
			'dropped' => 0,
			'cannibal' => 0,
		);

		$queries_out = array();
		$opp_page2 = array();
		$opp_top10 = array();
		$opp_low_ctr = array();
		$opp_low_ctr_by_url = array();
		$opp_content_gap = array();
		$opp_cannibal = array();
		$seen_cannibal = array();

		$intent_weights = array(
			'transactional' => 3.0,
			'commercial' => 2.2,
			'navigational' => 1.2,
			'informational' => 1.0,
		);

		foreach ($raw_queries as $qr) {
			$qh = $qr['query_hash'];
			$is_cannibal = isset($query_pages[$qh]) && count($query_pages[$qh]) >= 2;
			$buckets = SWA_Sync::get_query_buckets($qr);
			if ($is_cannibal) {
				$buckets[] = 'cannibal';
			}

			$bucket_counts['ALL']++;
			foreach ($buckets as $b) {
				if (isset($bucket_counts[$b])) {
					$bucket_counts[$b]++;
				}
			}

			$c_clicks = (int) $qr['curr_clicks'];
			$p_clicks = (int) $qr['prev_clicks'];
			$c_impr = (int) $qr['curr_impressions'];
			$p_impr = (int) $qr['prev_impressions'];
			$c_pos = round((float) $qr['curr_position'], 1);
			$p_pos = round((float) $qr['prev_position'], 1);
			$intent = (string) $qr['intent'];
			$i_weight = $intent_weights[$intent] ?? 1.0;
			$pos_prox = $c_pos > 0 ? max(0.3, min(2.0, 22.0 / max(3.0, $c_pos))) : 0.5;
			$p_score = round(log10(max(10, $c_impr)) * $i_weight * $pos_prox * 10, 1);

			$c_ctr = round((float) $qr['curr_ctr'], 2);
			$p_ctr = isset($qr['prev_ctr'])
				? round((float) $qr['prev_ctr'], 2)
				: ($p_impr > 0 ? round(($p_clicks / $p_impr) * 100, 2) : 0.0);
			$item = array(
				'query' => $qr['query'],
				'intent' => $intent,
				'priority_score' => $p_score,
				'page_url' => $qr['page_url'],
				'page_path' => SWA_Sync::normalize_path($qr['page_url']),
				'clicks' => $c_clicks,
				'prev_clicks' => $p_clicks,
				'clicks_delta' => SWA_Sync::pct_change($c_clicks, $p_clicks),
				'clicks_diff' => $c_clicks - $p_clicks,
				'impressions' => $c_impr,
				'prev_impressions' => $p_impr,
				'impressions_delta' => SWA_Sync::pct_change($c_impr, $p_impr),
				'impressions_diff' => $c_impr - $p_impr,
				'ctr' => $c_ctr,
				'prev_ctr' => $p_ctr,
				'ctr_diff' => round($c_ctr - $p_ctr, 2),
				'position' => $c_pos,
				'prev_position' => $p_pos,
				'position_diff' => ($c_pos > 0 && $p_pos > 0) ? round($p_pos - $c_pos, 1) : 0.0,
				'buckets' => $buckets,
				'is_cannibal' => $is_cannibal,
				'competing_count' => isset($query_pages[$qh]) ? count($query_pages[$qh]) : 1,
			);
			$queries_out[] = $item;

			if (in_array('top11_20', $buckets, true) && $c_impr >= 50) {
				$opp_page2[] = $item;
			}
			if (in_array('top4_10', $buckets, true) && $c_impr >= 50) {
				$opp_top10[] = $item;
			}
			if (in_array('low_ctr', $buckets, true)) {
				$lk_key = '' !== $item['page_path'] ? $item['page_path'] : $item['page_url'];
				if (!isset($opp_low_ctr_by_url[$lk_key])) {
					$entry = $item;
					$entry['extra_queries'] = array();
					$entry['total_clicks'] = $c_clicks;
					$entry['total_impressions'] = $c_impr;
					$opp_low_ctr_by_url[$lk_key] = $entry;
				} else {
					$opp_low_ctr_by_url[$lk_key]['total_clicks'] += $c_clicks;
					$opp_low_ctr_by_url[$lk_key]['total_impressions'] += $c_impr;
					$prev_main_q = (string) $opp_low_ctr_by_url[$lk_key]['query'];
					if ($p_score > (float) $opp_low_ctr_by_url[$lk_key]['priority_score']) {
						if ('' !== $prev_main_q && $prev_main_q !== $item['query']) {
							$opp_low_ctr_by_url[$lk_key]['extra_queries'][] = $prev_main_q;
						}
						$opp_low_ctr_by_url[$lk_key]['query'] = $item['query'];
						$opp_low_ctr_by_url[$lk_key]['intent'] = $item['intent'];
						$opp_low_ctr_by_url[$lk_key]['priority_score'] = $p_score;
						$opp_low_ctr_by_url[$lk_key]['page_url'] = $item['page_url'];
					} elseif ('' !== $item['query'] && $item['query'] !== $prev_main_q) {
						$opp_low_ctr_by_url[$lk_key]['extra_queries'][] = $item['query'];
					}
				}
			}
			// Content Gap: Query with >= 50 impressions ranking deep (> 20) OR ranking on generic root '/' for non-navigational query.
			if ($c_impr >= 50 && ($c_pos > 20.0 || ('/' === $item['page_path'] && 'navigational' !== $intent && $c_pos > 10.0))) {
				$opp_content_gap[] = $item;
			}
			if ($is_cannibal && !isset($seen_cannibal[$qh]) && count($opp_cannibal) < 15) {
				$seen_cannibal[$qh] = true;
				$opp_cannibal[] = array(
					'query' => $qr['query'],
					'priority_score' => $p_score,
					'urls' => array_values($query_pages[$qh]),
				);
			}
		}

		foreach ($opp_low_ctr_by_url as $entry) {
			$t_impr = (int) $entry['total_impressions'];
			$t_clicks = (int) $entry['total_clicks'];
			$entry['impressions'] = $t_impr;
			$entry['clicks'] = $t_clicks;
			$entry['ctr'] = $t_impr > 0 ? round(($t_clicks / $t_impr) * 100, 2) : 0.0;
			$entry['extra_queries'] = array_values(array_unique(array_filter($entry['extra_queries'])));
			$opp_low_ctr[] = $entry;
		}

		$sort_by_score = static fn($a, $b) => $b['priority_score'] <=> $a['priority_score'];
		usort($opp_page2, $sort_by_score);
		usort($opp_top10, $sort_by_score);
		usort($opp_low_ctr, $sort_by_score);
		usort($opp_content_gap, $sort_by_score);
		usort($opp_cannibal, $sort_by_score);

		$opp_declining = array_values(
			array_filter($landing_pages, static fn($lp) => 'C' === $lp['group_code'])
		);
		$opp_growth = array_values(
			array_filter($landing_pages, static fn($lp) => 'A' === $lp['group_code'])
		);
		$opp_conv_gap = array_values(
			array_filter($landing_pages, static fn($lp) => 'D' === $lp['group_code'])
		);

		$lp_by_url = array();
		foreach ($landing_pages as $lp) {
			$lp_by_url[SWA_Sync::normalize_path($lp['url'])] = $lp;
		}

		$raw_actions = SWA_DB::get_actions($site_id);
		$needs_refresh = empty($raw_actions);
		if (!$needs_refresh) {
			foreach ($raw_actions as $ra) {
				if ('todo' === $ra['status'] && false !== strpos((string) $ra['solution'], 'Kiểm tra Tab 03')) {
					$needs_refresh = true;
					break;
				}
			}
		}
		if ($needs_refresh && (!empty($landing_pages) || !empty($raw_queries))) {
			SWA_Sync::auto_generate_actions($site_id, $days);
			$raw_actions = SWA_DB::get_actions($site_id);
		}
		$priority_counts = array('ALL' => 0, 'P1' => 0, 'P2' => 0, 'P3' => 0, 'P4' => 0);
		$actions_out = array();

		$queries_by_pair = array();
		foreach ($queries_out as $qo) {
			$pk = mb_strtolower(trim((string) ($qo['query'] ?? ''))) . '|' . ($qo['page_path'] ?? '/');
			if (!isset($queries_by_pair[$pk])) {
				$queries_by_pair[$pk] = $qo;
			}
		}

		foreach ($raw_actions as $act) {
			$priority_counts['ALL']++;
			if (isset($priority_counts[$act['priority']])) {
				$priority_counts[$act['priority']]++;
			}

			$baseline = json_decode((string) $act['baseline_json'], true);
			if (!is_array($baseline)) {
				$baseline = array();
			}

			$target_q = trim((string) ($act['target_query'] ?? ''));
			$is_query_task = '' !== $target_q;
			$current_snap = array('scope' => $is_query_task ? 'query' : 'url');

			if (!empty($act['target_url'])) {
				$norm_p = SWA_Sync::normalize_path($act['target_url']);
				$lp     = $lp_by_url[$norm_p] ?? null;
				if ($lp) {
					$current_snap['url_sessions']   = (int) $lp['sessions'];
					$current_snap['url_key_events'] = (int) $lp['key_events'];
					if (!$is_query_task) {
						$current_snap['url_clicks']   = (int) $lp['clicks'];
						$current_snap['url_position'] = (float) $lp['position'];
					}
				}
				if ($is_query_task) {
					$qk = mb_strtolower($target_q) . '|' . $norm_p;
					if (isset($queries_by_pair[$qk])) {
						$qrow = $queries_by_pair[$qk];
						$current_snap['query_clicks']   = (int) $qrow['clicks'];
						$current_snap['query_position'] = (float) $qrow['position'];
					}
				}
			}

			$actions_out[] = array(
				'id' => (int) $act['id'],
				'site_id' => (int) $act['site_id'],
				'priority' => $act['priority'],
				'status' => $act['status'],
				'title' => $act['title'],
				'evidence' => $act['evidence'],
				'target_url' => $act['target_url'],
				'target_query' => $act['target_query'],
				'cause' => $act['cause'],
				'solution' => $act['solution'],
				'expected_kpi' => $act['expected_kpi'],
				'measurement_method' => $act['measurement_method'] ?? '',
				'baseline' => $baseline,
				'current_snap' => $current_snap,
				'created_at' => $act['created_at'],
				'completed_at' => $act['completed_at'],
			);
		}

		// Compute GA4 Behavior & Conversion insights (6 Key Questions).
		$fast_exit = array_values(
			array_filter(
				$landing_pages,
				static function ($lp) {
					return $lp['sessions'] >= 10 && ($lp['engagement_rate'] < 45.0 || $lp['avg_time'] < 30.0);
				}
			)
		);
		usort($fast_exit, static fn($a, $b) => $b['sessions'] <=> $a['sessions']);

		$hidden_gems = array_values(
			array_filter(
				$landing_pages,
				static function ($lp) {
					return $lp['sessions'] > 0 && $lp['sessions'] < 30 && ($lp['engagement_rate'] >= 60.0 || $lp['avg_time'] >= 60.0);
				}
			)
		);
		usort($hidden_gems, static fn($a, $b) => $b['engagement_rate'] <=> $a['engagement_rate']);

		$top_converting = array_values(
			array_filter(
				$landing_pages,
				static function ($lp) {
					return $lp['key_events'] > 0 || $lp['revenue'] > 0;
				}
			)
		);
		usort(
			$top_converting,
			static function ($a, $b) {
				if ($b['key_events'] !== $a['key_events']) {
					return $b['key_events'] <=> $a['key_events'];
				}
				return $b['conv_rate'] <=> $a['conv_rate'];
			}
		);

		$behavior_sites = $site_id > 0 ? array($site_id) : get_posts(
			array(
				'post_type' => SWA_CPT::POST_TYPE,
				'post_status' => 'publish',
				'posts_per_page' => -1,
				'fields' => 'ids',
			)
		);

		$devices_agg = array();
		$events_agg = array();
		$all_events_agg = array();
		$prev_events_agg = array();
		$prev_all_events_agg = array();
		$page_events_agg = array();
		$cta_page_events_agg = array();
		foreach ($behavior_sites as $bs_id) {
			$raw_b = get_post_meta((int) $bs_id, '_swa_ga4_behavior_' . $days, true);
			$dec_b = is_string($raw_b) ? json_decode($raw_b, true) : array();
			if (!is_array($dec_b)) {
				continue;
			}
			foreach ($dec_b['devices'] ?? array() as $d) {
				$cat = strtolower((string) ($d['deviceCategory'] ?? 'unknown'));
				if (!isset($devices_agg[$cat])) {
					$devices_agg[$cat] = array(
						'device' => $cat,
						'sessions' => 0,
						'engaged_sessions' => 0,
						'weighted_time' => 0.0,
						'key_events' => 0,
						'revenue' => 0.0,
					);
				}
				$s = (int) ($d['sessions'] ?? 0);
				$devices_agg[$cat]['sessions'] += $s;
				$devices_agg[$cat]['engaged_sessions'] += (int) ($d['engaged_sessions'] ?? 0);
				$devices_agg[$cat]['weighted_time'] += $s * (float) ($d['avg_engagement_time'] ?? 0);
				$devices_agg[$cat]['key_events'] += (int) ($d['key_events'] ?? 0);
				$devices_agg[$cat]['revenue'] += (float) ($d['revenue'] ?? 0);
			}
			foreach ($dec_b['events'] ?? array() as $ev) {
				$ename = (string) ($ev['event_name'] ?? '');
				if ('' === $ename) {
					continue;
				}
				if (!isset($events_agg[$ename])) {
					$events_agg[$ename] = array(
						'event_name' => $ename,
						'event_count' => 0,
						'users' => 0,
						'key_events' => 0,
					);
				}
				$events_agg[$ename]['event_count'] += (int) ($ev['event_count'] ?? 0);
				$events_agg[$ename]['users'] += (int) ($ev['users'] ?? 0);
				$events_agg[$ename]['key_events'] += (int) ($ev['key_events'] ?? 0);
			}
			foreach ($dec_b['all_events'] ?? array() as $aev) {
				$aename = (string) ($aev['event_name'] ?? '');
				if ('' === $aename) {
					continue;
				}
				if (!isset($all_events_agg[$aename])) {
					$all_events_agg[$aename] = array(
						'event_name' => $aename,
						'event_count' => 0,
						'users' => 0,
						'key_events' => 0,
					);
				}
				$all_events_agg[$aename]['event_count'] += (int) ($aev['event_count'] ?? 0);
				$all_events_agg[$aename]['users'] += (int) ($aev['users'] ?? 0);
				$all_events_agg[$aename]['key_events'] += (int) ($aev['key_events'] ?? 0);
			}
			foreach ($dec_b['prev_events'] ?? array() as $pev) {
				$pename = (string) ($pev['event_name'] ?? '');
				if ('' === $pename) {
					continue;
				}
				if (!isset($prev_events_agg[$pename])) {
					$prev_events_agg[$pename] = array(
						'event_name' => $pename,
						'event_count' => 0,
						'users' => 0,
						'key_events' => 0,
					);
				}
				$prev_events_agg[$pename]['event_count'] += (int) ($pev['event_count'] ?? 0);
				$prev_events_agg[$pename]['users'] += (int) ($pev['users'] ?? 0);
				$prev_events_agg[$pename]['key_events'] += (int) ($pev['key_events'] ?? 0);
			}
			foreach ($dec_b['prev_all_events'] ?? array() as $paev) {
				$paename = (string) ($paev['event_name'] ?? '');
				if ('' === $paename) {
					continue;
				}
				if (!isset($prev_all_events_agg[$paename])) {
					$prev_all_events_agg[$paename] = array(
						'event_name' => $paename,
						'event_count' => 0,
						'users' => 0,
						'key_events' => 0,
					);
				}
				$prev_all_events_agg[$paename]['event_count'] += (int) ($paev['event_count'] ?? 0);
				$prev_all_events_agg[$paename]['users'] += (int) ($paev['users'] ?? 0);
				$prev_all_events_agg[$paename]['key_events'] += (int) ($paev['key_events'] ?? 0);
			}
			foreach ($dec_b['page_events'] ?? array() as $pe) {
				$pp = (string) ($pe['page_path'] ?? '/');
				$en = (string) ($pe['event_name'] ?? '');
				if ('' === $en) {
					continue;
				}
				$pk = $pp . '|' . $en;
				if (!isset($page_events_agg[$pk])) {
					$page_events_agg[$pk] = array(
						'page_path' => $pp,
						'event_name' => $en,
						'key_events' => 0,
						'event_count' => 0,
						'revenue' => 0.0,
					);
				}
				$page_events_agg[$pk]['key_events'] += (int) ($pe['key_events'] ?? 0);
				$page_events_agg[$pk]['event_count'] += (int) ($pe['event_count'] ?? 0);
				$page_events_agg[$pk]['revenue'] += (float) ($pe['revenue'] ?? 0);
			}
			foreach ($dec_b['cta_page_events'] ?? array() as $cpe) {
				$cpp = (string) ($cpe['page_path'] ?? '/');
				$cen = (string) ($cpe['event_name'] ?? '');
				if ('' === $cen) {
					continue;
				}
				$cpk = $cpp . '|' . $cen;
				if (!isset($cta_page_events_agg[$cpk])) {
					$cta_page_events_agg[$cpk] = array(
						'page_path' => $cpp,
						'event_name' => $cen,
						'event_count' => 0,
						'organic_count' => 0,
						'key_events' => 0,
						'users' => 0,
					);
				}
				$cta_page_events_agg[$cpk]['event_count'] += (int) ($cpe['event_count'] ?? 0);
				$cta_page_events_agg[$cpk]['organic_count'] += (int) ($cpe['organic_count'] ?? 0);
				$cta_page_events_agg[$cpk]['key_events'] += (int) ($cpe['key_events'] ?? 0);
				$cta_page_events_agg[$cpk]['users'] += (int) ($cpe['users'] ?? 0);
			}
		}

		$cta_page_events_out = array_values($cta_page_events_agg);
		usort($cta_page_events_out, static fn($a, $b) => $b['event_count'] <=> $a['event_count']);

		$page_events_out = array_values($page_events_agg);
		usort(
			$page_events_out,
			static function ($a, $b) {
				if ($b['key_events'] !== $a['key_events']) {
					return $b['key_events'] <=> $a['key_events'];
				}
				return $b['revenue'] <=> $a['revenue'];
			}
		);

		$devices_out = array();
		foreach ($devices_agg as $d) {
			$s = $d['sessions'];
			$devices_out[] = array(
				'device' => ucfirst($d['device']),
				'sessions' => $s,
				'engagement_rate' => $s > 0 ? round(($d['engaged_sessions'] / $s) * 100, 1) : 0.0,
				'avg_time' => $s > 0 ? round($d['weighted_time'] / $s, 1) : 0.0,
				'key_events' => $d['key_events'],
				'conv_rate' => $s > 0 ? round(($d['key_events'] / $s) * 100, 2) : 0.0,
				'revenue' => round($d['revenue'], 2),
			);
		}
		usort($devices_out, static fn($a, $b) => $b['sessions'] <=> $a['sessions']);

		$events_out = array_values($events_agg);
		usort($events_out, static fn($a, $b) => $b['event_count'] <=> $a['event_count']);

		// Build Content Performance, Topic Clusters & load cached On-page Content Audit.
		$content_performance = SWA_Content::build_content_performance($landing_pages, $queries_out);
		$content_clusters = SWA_Content::build_topic_clusters($landing_pages, $queries_out);
		$content_audit = array();
		$audit_at = '';
		foreach ($behavior_sites as $bs_id) {
			$raw_a = get_post_meta((int) $bs_id, '_swa_content_audit', true);
			$dec_a = is_string($raw_a) ? json_decode($raw_a, true) : array();
			if (is_array($dec_a) && !empty($dec_a)) {
				$content_audit = array_merge($content_audit, $dec_a);
			}
			if ('' === $audit_at) {
				$audit_at = (string) get_post_meta((int) $bs_id, '_swa_content_audit_at', true);
			}
		}

		$tech_audit = array();
		$geo_audit = array();
		$geo_prompts = array();
		$geo_visibility = array();
		$geo_phase4_audit = array();
		$geo_crawl_report = array();
		$geo_phase5 = array();
		$roadmap = array();
		if (!empty($behavior_sites)) {
			$first_sid = (int) $behavior_sites[0];
			$raw_t = get_post_meta($first_sid, '_swa_technical_audit', true);
			$dec_t = is_string($raw_t) ? json_decode($raw_t, true) : array();
			if (is_array($dec_t)) {
				$tech_audit = $dec_t;
			}
			$raw_g = get_post_meta($first_sid, '_swa_geo_audit', true);
			$dec_g = is_string($raw_g) ? json_decode($raw_g, true) : array();
			if (is_array($dec_g)) {
				$geo_audit = $dec_g;
			}
			$raw_gp = get_post_meta($first_sid, '_swa_geo_prompts', true);
			$dec_gp = is_string($raw_gp) ? json_decode($raw_gp, true) : array();
			if (is_array($dec_gp)) {
				$geo_prompts = $dec_gp;
			}
			$raw_gv = get_post_meta($first_sid, '_swa_geo_visibility', true);
			$dec_gv = is_string($raw_gv) ? json_decode($raw_gv, true) : array();
			if (is_array($dec_gv)) {
				$geo_visibility = $dec_gv;
			}
			$raw_p4 = get_post_meta($first_sid, '_swa_geo_phase4_audit', true);
			$dec_p4 = is_string($raw_p4) ? json_decode($raw_p4, true) : array();
			if (is_array($dec_p4)) {
				$geo_phase4_audit = $dec_p4;
			}
			$geo_crawl_report = SWA_GEO::get_crawl_report($first_sid, $days);
			$geo_phase5 = SWA_GEO::build_phase5_opportunities($first_sid, $days, false);
			$roadmap = SWA_Roadmap::build_roadmap($first_sid, $days, $curr_kpis, $landing_pages);
		}

		$geo_verified_keywords = array();
		foreach ($behavior_sites as $bs_id) {
			$vk = SWA_GEO::get_verified_keywords((int) $bs_id);
			if (!empty($vk)) {
				$geo_verified_keywords = array_merge($geo_verified_keywords, $vk);
			}
		}

		$ai_ref_agg = array();
		foreach ($behavior_sites as $bs_id) {
			$raw_ai = get_post_meta((int) $bs_id, '_swa_ga4_ai_referral_' . $days, true);
			$dec_ai = is_string($raw_ai) ? json_decode($raw_ai, true) : array();
			if (!is_array($dec_ai)) {
				continue;
			}
			foreach ($dec_ai as $ar) {
				$src = (string) ($ar['source'] ?? '');
				if ('' === $src) {
					continue;
				}
				if (!isset($ai_ref_agg[$src])) {
					$ai_ref_agg[$src] = array(
						'source' => $src,
						'sessions' => 0,
						'engaged' => 0,
						'key_events' => 0,
						'revenue' => 0.0,
					);
				}
				$ai_ref_agg[$src]['sessions'] += (int) ($ar['sessions'] ?? 0);
				$ai_ref_agg[$src]['engaged'] += (int) ($ar['engaged'] ?? 0);
				$ai_ref_agg[$src]['key_events'] += (int) ($ar['key_events'] ?? 0);
				$ai_ref_agg[$src]['revenue'] += (float) ($ar['revenue'] ?? 0);
			}
		}
		$ai_ref_out = array();
		foreach ($ai_ref_agg as $ar) {
			$s = $ar['sessions'];
			$ai_ref_out[] = array(
				'source' => $ar['source'],
				'sessions' => $s,
				'engagement_rate' => $s > 0 ? round(($ar['engaged'] / $s) * 100, 1) : 0.0,
				'key_events' => $ar['key_events'],
				'revenue' => round($ar['revenue'], 2),
			);
		}
		usort($ai_ref_out, static fn($a, $b) => $b['sessions'] <=> $a['sessions']);

		$annotations = get_option('swa_annotations', array());
		if (!is_array($annotations)) {
			$annotations = array();
		}

		$post_fix_report = $site_id > 0 ? SWA_Sync::evaluate_fixed_tasks_report($site_id, $days) : array();

		wp_send_json_success(
			array(
				'period' => array('start' => $start_date, 'end' => $end_date),
				'kpis' => $curr_kpis,
				'prev_kpis' => $prev_kpis,
				'deltas' => $deltas,
				'trend' => $daily_trend,
				'landing_pages' => $landing_pages,
				'group_counts' => $group_counts,
				'queries' => $queries_out,
				'bucket_counts' => $bucket_counts,
				'opportunities' => array(
					'low_ctr' => array_slice($opp_low_ctr, 0, 15),
					'page2_wins' => array_slice($opp_page2, 0, 15),
					'top10_wins' => array_slice($opp_top10, 0, 15),
					'content_gap' => array_slice($opp_content_gap, 0, 15),
					'growth' => array_slice($opp_growth, 0, 15),
					'conv_gap' => array_slice($opp_conv_gap, 0, 15),
					'cannibal' => $opp_cannibal,
					'declining' => array_slice($opp_declining, 0, 15),
				),
				'actions' => $actions_out,
				'priority_counts' => $priority_counts,
				'behavior' => array(
					'fast_exit' => array_slice($fast_exit, 0, 15),
					'hidden_gems' => array_slice($hidden_gems, 0, 15),
					'top_converting' => array_slice($top_converting, 0, 15),
					'devices' => $devices_out,
					'events' => array_slice($events_out, 0, 25),
					'all_events' => array_slice(array_values($all_events_agg), 0, 50),
					'prev_events' => array_slice(array_values($prev_events_agg), 0, 50),
					'prev_all_events' => array_slice(array_values($prev_all_events_agg), 0, 50),
				),
				'conversion_breakdown' => array_slice($page_events_out, 0, 40),
				'cta_page_events' => array_slice($cta_page_events_out, 0, 80),
				'content_performance' => $content_performance,
				'content_clusters' => $content_clusters,
				'content_audit' => $content_audit,
				'content_audit_at' => $audit_at,
				'technical_audit' => $tech_audit,
				'annotations' => array_values($annotations),
				'ai_referral' => $ai_ref_out,
				'geo_audit' => $geo_audit,
				'geo_prompts' => $geo_prompts,
				'geo_visibility' => $geo_visibility,
				'geo_phase4_audit' => $geo_phase4_audit,
				'geo_crawl_report' => $geo_crawl_report,
				'geo_phase5' => $geo_phase5,
				'geo_verified_keywords' => $geo_verified_keywords,
				'roadmap' => $roadmap,
				'post_fix_report' => $post_fix_report,
			)
		);
	}

	/**
	 * AJAX: Get daily trend for a specific tracked link_id.
	 */
	public static function ajax_get_url_trend(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$link_id = isset($_POST['link_id']) ? absint($_POST['link_id']) : 0;
		$days = isset($_POST['days']) ? max(7, min(90, absint($_POST['days']))) : 28;

		$end_date = gmdate('Y-m-d', strtotime('-1 day'));
		$start_date = gmdate('Y-m-d', strtotime('-' . $days . ' days'));

		$trend = SWA_DB::get_daily_trend(0, $start_date, $end_date, $link_id);
		wp_send_json_success(array('trend' => $trend));
	}

	/**
	 * AJAX: Save (Create/Update) an SEO Action Plan task.
	 */
	public static function ajax_save_action(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
		if ('' === $title) {
			wp_send_json_error(array('message' => __('Vui lòng nhập vấn đề phát hiện.', 'seo-web-analytics')));
		}

		$id = SWA_DB::save_action(
			array(
				'id' => isset($_POST['id']) ? absint($_POST['id']) : 0,
				'site_id' => isset($_POST['site_id']) ? absint($_POST['site_id']) : 0,
				'priority' => isset($_POST['priority']) ? sanitize_text_field(wp_unslash($_POST['priority'])) : 'P2',
				'status' => isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : 'todo',
				'title' => $title,
				'evidence' => isset($_POST['evidence']) ? sanitize_textarea_field(wp_unslash($_POST['evidence'])) : '',
				'target_url' => isset($_POST['target_url']) ? esc_url_raw(wp_unslash($_POST['target_url'])) : '',
				'target_query' => isset($_POST['target_query']) ? sanitize_text_field(wp_unslash($_POST['target_query'])) : '',
				'cause' => isset($_POST['cause']) ? sanitize_textarea_field(wp_unslash($_POST['cause'])) : '',
				'solution' => isset($_POST['solution']) ? sanitize_textarea_field(wp_unslash($_POST['solution'])) : '',
				'expected_kpi' => isset($_POST['expected_kpi']) ? sanitize_text_field(wp_unslash($_POST['expected_kpi'])) : '',
				'measurement_method' => isset($_POST['measurement_method']) ? sanitize_textarea_field(wp_unslash($_POST['measurement_method'])) : '',
				'baseline_json' => isset($_POST['baseline_json']) ? wp_unslash($_POST['baseline_json']) : '',
			)
		);

		wp_send_json_success(array('id' => $id));
	}

	/**
	 * AJAX: Update Action Plan task status.
	 */
	public static function ajax_update_action_status(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$id = isset($_POST['id']) ? absint($_POST['id']) : 0;
		$status = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : '';
		$ok = SWA_DB::update_action_status($id, $status);

		if (!$ok) {
			wp_send_json_error(array('message' => __('Không thể cập nhật trạng thái.', 'seo-web-analytics')));
		}
		wp_send_json_success();
	}

	/**
	 * AJAX: Re-scan live HTML/CRO/Keyword-Mapping diagnostics and re-open a failed post-fix task.
	 */
	public static function ajax_rescan_reopen_action(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$id = isset($_POST['id']) ? absint($_POST['id']) : 0;
		$days = isset($_POST['days']) ? max(7, min(90, absint($_POST['days']))) : 28;
		if ($id <= 0) {
			wp_send_json_error(array('message' => __('ID nhiệm vụ không hợp lệ.', 'seo-web-analytics')));
		}

		$res = SWA_Sync::rescan_and_reopen_action($id, $days);
		if (empty($res['ok'])) {
			wp_send_json_error(array('message' => $res['message'] ?? __('Không thể quét lại nhiệm vụ.', 'seo-web-analytics')));
		}

		wp_send_json_success($res);
	}

	/**
	 * AJAX: Delete Action Plan task.
	 */
	public static function ajax_delete_action(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$id = isset($_POST['id']) ? absint($_POST['id']) : 0;
		SWA_DB::delete_action($id);
		wp_send_json_success();
	}

	/**
	 * AJAX: Auto-synthesize P1-P4 Action Plan tasks from current GSC/GA4 data.
	 */
	public static function ajax_auto_generate_actions(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		$days = isset($_POST['days']) ? max(7, min(90, absint($_POST['days']))) : 28;
		$created = SWA_Sync::auto_generate_actions($site_id, $days);

		wp_send_json_success(
			array(
				'created' => $created,
				'message' => sprintf(
					/* translators: %d: number of created tasks */
					__('Đã tổng hợp tự động %d nhiệm vụ SEO mới theo khung P1–P4.', 'seo-web-analytics'),
					$created
				),
			)
		);
	}

	/**
	 * AJAX: Run On-page Content & Structure Audit for a site (or all sites).
	 */
	public static function ajax_run_content_audit(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		$sites = $site_id > 0 ? array($site_id) : get_posts(
			array(
				'post_type' => SWA_CPT::POST_TYPE,
				'post_status' => 'publish',
				'posts_per_page' => -1,
				'fields' => 'ids',
			)
		);

		$total = 0;
		foreach ($sites as $sid) {
			$res = SWA_Content::audit_site_urls((int) $sid, 25);
			$total += count($res);
		}

		wp_send_json_success(
			array(
				'audited' => $total,
				'message' => sprintf(
					/* translators: %d: number of audited URLs */
					__('Đã quét xong cấu trúc On-page cho %d URL.', 'seo-web-analytics'),
					$total
				),
			)
		);
	}

	/**
	 * AJAX: Run Technical SEO & Core Web Vitals Audit.
	 */
	public static function ajax_run_technical_audit(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		if (0 === $site_id) {
			$first = get_posts(
				array(
					'post_type' => SWA_CPT::POST_TYPE,
					'post_status' => 'publish',
					'posts_per_page' => 1,
					'fields' => 'ids',
				)
			);
			$site_id = !empty($first) ? (int) $first[0] : 0;
		}

		if (0 === $site_id) {
			wp_send_json_error(array('message' => __('Chưa có Domain nào để kiểm tra.', 'seo-web-analytics')));
		}

		$res = SWA_Technical::audit_site($site_id, 10);
		wp_send_json_success(
			array(
				'audit' => $res,
				'message' => __('Đã hoàn tất quét Technical SEO & Core Web Vitals.', 'seo-web-analytics'),
			)
		);
	}

	/**
	 * AJAX: Save a timeline annotation (Technical/Content/Google Update).
	 */
	public static function ajax_save_annotation(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$date = isset($_POST['date']) ? sanitize_text_field(wp_unslash($_POST['date'])) : '';
		$type = isset($_POST['type']) ? sanitize_text_field(wp_unslash($_POST['type'])) : 'Technical';
		$title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';

		if ('' === $date || '' === $title) {
			wp_send_json_error(array('message' => __('Vui lòng nhập ngày và mô tả sự kiện.', 'seo-web-analytics')));
		}

		$list = get_option('swa_annotations', array());
		if (!is_array($list)) {
			$list = array();
		}

		$list[] = array(
			'id' => uniqid('ann_', true),
			'date' => $date,
			'type' => $type,
			'title' => $title,
		);

		usort($list, static fn($a, $b) => strcmp($b['date'], $a['date']));
		update_option('swa_annotations', $list);
		wp_send_json_success();
	}

	/**
	 * AJAX: Delete a timeline annotation.
	 */
	public static function ajax_delete_annotation(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$id = isset($_POST['id']) ? sanitize_text_field(wp_unslash($_POST['id'])) : '';
		$list = get_option('swa_annotations', array());
		if (is_array($list)) {
			$list = array_values(array_filter($list, static fn($item) => ($item['id'] ?? '') !== $id));
			update_option('swa_annotations', $list);
		}
		wp_send_json_success();
	}

	/**
	 * AJAX: Run AI Search & GEO Readiness Audit.
	 */
	public static function ajax_run_geo_audit(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		if (0 === $site_id) {
			$first = get_posts(
				array(
					'post_type' => SWA_CPT::POST_TYPE,
					'post_status' => 'publish',
					'posts_per_page' => 1,
					'fields' => 'ids',
				)
			);
			$site_id = !empty($first) ? (int) $first[0] : 0;
		}

		if (0 === $site_id) {
			wp_send_json_error(array('message' => __('Chưa có Domain nào để kiểm tra.', 'seo-web-analytics')));
		}

		$offset = isset($_POST['offset']) ? absint($_POST['offset']) : 0;
		$batch = SWA_GEO::audit_site_batch($site_id, $offset, 10);

		wp_send_json_success(
			array(
				'processed' => $batch['processed'],
				'total' => $batch['total'],
				'done' => $batch['done'],
				'message' => sprintf(
					/* translators: %d: total audited URLs */
					__('Đã hoàn tất quét GEO Readiness cho %d URL (đã tự động đẩy đề xuất vào Tab 05).', 'seo-web-analytics'),
					$batch['processed']
				),
			)
		);
	}

	/**
	 * AJAX: Run GEO Phase 2 AI Visibility & Citation check for target prompts.
	 */
	public static function ajax_run_geo_visibility(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		if (0 === $site_id) {
			$first = get_posts(
				array(
					'post_type' => SWA_CPT::POST_TYPE,
					'post_status' => 'publish',
					'posts_per_page' => 1,
					'fields' => 'ids',
				)
			);
			$site_id = !empty($first) ? (int) $first[0] : 0;
		}

		if (0 === $site_id) {
			wp_send_json_error(array('message' => __('Chưa có Domain nào để kiểm tra.', 'seo-web-analytics')));
		}

		$raw_prompts = isset($_POST['prompts']) ? wp_unslash($_POST['prompts']) : '';
		$lines = preg_split('/\r\n|\r|\n/', (string) $raw_prompts);
		$res = SWA_GEO::run_visibility_check($site_id, is_array($lines) ? $lines : array());

		if (is_wp_error($res)) {
			wp_send_json_error(array('message' => $res->get_error_message()));
		}

		wp_send_json_success(
			array(
				'visibility' => $res,
				'message' => __('Đã hoàn tất kiểm tra AI Search Visibility & Citations (đã đẩy các Prompt chưa được trích dẫn vào Tab 05)!', 'seo-web-analytics'),
			)
		);
	}

	/**
	 * AJAX: Live-verify GSC keywords against Gemini Search Grounding / Perplexity
	 * for real AI Overview & GEO citation status.
	 */
	public static function ajax_verify_geo_keywords(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}
		if (function_exists('set_time_limit')) {
			@set_time_limit(120);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;

		$raw_items = isset($_POST['keywords']) ? wp_unslash($_POST['keywords']) : '';
		$items = is_string($raw_items) ? json_decode($raw_items, true) : (is_array($raw_items) ? $raw_items : array());
		if (!is_array($items) || empty($items)) {
			wp_send_json_error(array('message' => __('Danh sách từ khóa cần kiểm tra đang trống.', 'seo-web-analytics')));
		}

		if ($site_id > 0) {
			$res = SWA_GEO::verify_keywords_batch($site_id, $items);
			if (is_wp_error($res)) {
				wp_send_json_error(array('message' => $res->get_error_message()));
			}
			wp_send_json_success($res);
		}

		$all_sites = get_posts(
			array(
				'post_type' => SWA_CPT::POST_TYPE,
				'post_status' => 'publish',
				'posts_per_page' => -1,
				'fields' => 'ids',
			)
		);
		if (empty($all_sites)) {
			wp_send_json_error(array('message' => __('Chưa có Domain nào để kiểm tra.', 'seo-web-analytics')));
		}

		$host_to_site = array();
		foreach ($all_sites as $sid) {
			$sid = (int) $sid;
			$d_url = (string) get_post_meta($sid, '_swa_domain_url', true);
			$g_url = (string) get_post_meta($sid, '_swa_gsc_site_url', true);
			$h = strtolower(preg_replace('/^www\./i', '', (string) wp_parse_url($d_url ?: $g_url, PHP_URL_HOST)));
			if ('' === $h && 0 === strpos($g_url, 'sc-domain:')) {
				$h = strtolower(preg_replace('/^www\./i', '', substr($g_url, 10)));
			}
			if ('' !== $h) {
				$host_to_site[$h] = $sid;
			}
		}

		$default_sid = (int) $all_sites[0];
		$grouped = array();
		foreach ($items as $it) {
			$p_url = is_array($it) ? (string) ($it['page_url'] ?? '') : '';
			$p_host = '' !== $p_url ? strtolower(preg_replace('/^www\./i', '', (string) wp_parse_url($p_url, PHP_URL_HOST))) : '';
			$target_sid = $default_sid;
			if ('' !== $p_host) {
				if (isset($host_to_site[$p_host])) {
					$target_sid = $host_to_site[$p_host];
				} else {
					foreach ($host_to_site as $sh => $sid) {
						$suffix = '.' . $sh;
						if (strlen($p_host) > strlen($suffix) && substr($p_host, -strlen($suffix)) === $suffix) {
							$target_sid = $sid;
							break;
						}
					}
				}
			}
			$grouped[$target_sid][] = $it;
		}

		$merged_results = array();
		$merged_map = array();
		$quota_exceeded = false;
		$quota_error = '';
		foreach ($grouped as $target_sid => $batch_items) {
			$res = SWA_GEO::verify_keywords_batch((int) $target_sid, $batch_items);
			if (is_wp_error($res)) {
				wp_send_json_error(array('message' => $res->get_error_message()));
			}
			$merged_results = array_merge($merged_results, $res['results'] ?? array());
			$merged_map = array_merge($merged_map, $res['verified_map'] ?? array());
			if (!empty($res['quota_exceeded'])) {
				$quota_exceeded = true;
				$quota_error = (string) ($res['quota_error'] ?? '');
				break;
			}
		}

		wp_send_json_success(
			array(
				'results'        => $merged_results,
				'verified_map'   => $merged_map,
				'checked_count'  => count($merged_results),
				'quota_exceeded' => $quota_exceeded,
				'quota_error'    => $quota_error,
			)
		);
	}

	/**
	 * AJAX: Generate /llms.txt template for a site.
	 */
	public static function ajax_generate_llms_txt(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		if (0 === $site_id) {
			$first = get_posts(
				array(
					'post_type' => SWA_CPT::POST_TYPE,
					'post_status' => 'publish',
					'posts_per_page' => 1,
					'fields' => 'ids',
				)
			);
			$site_id = !empty($first) ? (int) $first[0] : 0;
		}

		if (0 === $site_id) {
			wp_send_json_error(array('message' => __('Chưa có Domain nào.', 'seo-web-analytics')));
		}

		wp_send_json_success(array('content' => SWA_GEO::generate_llms_txt($site_id)));
	}

	/**
	 * AJAX: GEO Phase 3 AI Content Optimizer for a specific URL.
	 */
	public static function ajax_optimize_geo_url(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		if (0 === $site_id) {
			$first = get_posts(
				array(
					'post_type' => SWA_CPT::POST_TYPE,
					'post_status' => 'publish',
					'posts_per_page' => 1,
					'fields' => 'ids',
				)
			);
			$site_id = !empty($first) ? (int) $first[0] : 0;
		}

		$url = isset($_POST['url']) ? esc_url_raw(wp_unslash($_POST['url'])) : '';
		$refresh = !empty($_POST['refresh']);

		if ('' === $url) {
			wp_send_json_error(array('message' => __('URL không hợp lệ.', 'seo-web-analytics')));
		}

		$res = SWA_GEO::optimize_url_content($site_id, $url, $refresh);
		if (is_wp_error($res)) {
			wp_send_json_error(array('message' => $res->get_error_message()));
		}

		wp_send_json_success(array('data' => $res));
	}

	/**
	 * Render GEO Phase 4 UI section inside Tab 08.
	 */
	private static function render_geo_phase4_section(): void
	{
		?>
				<!-- GEO PHASE 4: AI CRAWLABILITY, BOT TELEMETRY & TECHNICAL READINESS -->
				<div class="swa-card" style="margin-top:18px;" id="swa-geo-phase4-card">
					<div class="swa-card-header"
						style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
						<div>
							<h3><?php esc_html_e('GEO Phase 4 — AI Crawlability, Bot Telemetry & Technical Readiness', 'seo-web-analytics'); ?>
							</h3>
							<p class="swa-subtitle" id="swa-geo-p4-time">
								<?php esc_html_e('Phân biệt AI Search Bot (OAI-SearchBot, PerplexityBot) vs AI Training Bot (GPTBot, ClaudeBot), giả lập HTTP thực tế, kiểm tra Canonical/Schema/Entity/SSR & theo dõi lịch sử bot truy cập thật.', 'seo-web-analytics'); ?>
							</p>
						</div>
						<div style="display:flex;gap:8px;flex-wrap:wrap;">
							<button type="button" id="swa-toggle-import-log-btn" class="swa-btn swa-btn--secondary"
								style="height:34px;">
								<span><?php esc_html_e('Import Access Log', 'seo-web-analytics'); ?></span>
							</button>
							<button type="button" id="swa-run-geo-p4-btn" class="swa-btn swa-btn--primary" style="height:34px;">
								<span><?php esc_html_e('Kiểm tra Crawlability & Technical', 'seo-web-analytics'); ?></span>
							</button>
						</div>
					</div>

					<!-- Import Access Log Panel -->
					<div id="swa-import-log-panel"
						style="display:none;margin-bottom:16px;padding:12px;border:1px solid var(--swa-color-border);border-radius:6px;background:var(--swa-color-bg);">
						<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
							<strong
								style="font-size:12.5px;"><?php esc_html_e('Import Nginx / Apache Combined Access Log (dành cho site ngoài hoặc trang qua CDN/Page Cache)', 'seo-web-analytics'); ?></strong>
							<input type="file" id="swa-access-log-file" accept=".log,.txt" style="font-size:12px;" />
						</div>
						<textarea id="swa-access-log-text" rows="4"
							style="width:100%;padding:8px;font-family:var(--swa-font-mono);font-size:11.5px;border:1px solid var(--swa-color-border);border-radius:6px;"
							placeholder='66.249.66.1 - - [10/Dec/2026:14:22:01 +0700] "GET /phu-quoc-4-island-tour/ HTTP/1.1" 200 12345 "-" "Mozilla/5.0 ... OAI-SearchBot/1.0"'></textarea>
						<div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;">
							<span id="swa-import-log-status" style="font-size:12px;color:var(--swa-color-muted);"></span>
							<button type="button" id="swa-submit-import-log-btn" class="swa-btn swa-btn--primary"
								style="height:30px;font-size:12px;">
								<?php esc_html_e('Phân tích & Lưu Bot Logs', 'seo-web-analytics'); ?>
							</button>
						</div>
					</div>

					<!-- KPI Summary for Real Bot Logs -->
					<div class="swa-kpi-grid" id="swa-geo-p4-kpis" style="margin-bottom:16px;"></div>

					<!-- Part 1: Bot Matrix (robots.txt + Live UA Probe) & Suggested robots.txt -->
					<div class="swa-opp-grid" style="margin-bottom:16px;">
						<div class="swa-opp-card" style="grid-column: 1 / -1;">
							<div class="swa-opp-card__head">
								<h3><?php esc_html_e('1. Ma trận AI Bot theo mục đích (robots.txt + Giả lập HTTP User-Agent thực tế)', 'seo-web-analytics'); ?>
								</h3>
								<button type="button" id="swa-copy-robots-btn" class="swa-btn swa-btn--secondary"
									style="height:26px;font-size:11.5px;display:none;">
									<?php esc_html_e('Copy mẫu robots.txt chuẩn', 'seo-web-analytics'); ?>
								</button>
							</div>
							<div class="swa-table-responsive">
								<table class="swa-lp-table">
									<thead>
										<tr>
											<th><?php esc_html_e('Bot', 'seo-web-analytics'); ?></th>
											<th><?php esc_html_e('Nhóm mục đích', 'seo-web-analytics'); ?></th>
											<th><?php esc_html_e('Vai trò', 'seo-web-analytics'); ?></th>
											<th><?php esc_html_e('robots.txt', 'seo-web-analytics'); ?></th>
											<th class="is-num"><?php esc_html_e('HTTP Probe thực tế', 'seo-web-analytics'); ?>
											</th>
											<th><?php esc_html_e('Trạng thái truy cập', 'seo-web-analytics'); ?></th>
										</tr>
									</thead>
									<tbody id="swa-geo-p4-matrix-tbody">
										<tr>
											<td colspan="6">
												<?php esc_html_e('Bấm "Kiểm tra Crawlability & Technical" để quét ma trận bot.', 'seo-web-analytics'); ?>
											</td>
										</tr>
									</tbody>
								</table>
							</div>
						</div>
					</div>

					<!-- Part 2: Per-URL Technical Readiness -->
					<div class="swa-opp-card" style="margin-bottom:16px;">
						<div class="swa-opp-card__head">
							<h3><?php esc_html_e('2. Technical Readiness từng URL (HTTP Status, Canonical, Structured Data, Entity & Content Accessibility)', 'seo-web-analytics'); ?>
							</h3>
						</div>
						<div class="swa-table-responsive">
							<table class="swa-lp-table">
								<thead>
									<tr>
										<th style="width:22%;"><?php esc_html_e('URL', 'seo-web-analytics'); ?></th>
										<th class="is-num"><?php esc_html_e('HTTP', 'seo-web-analytics'); ?></th>
										<th><?php esc_html_e('Canonical', 'seo-web-analytics'); ?></th>
										<th><?php esc_html_e('Structured Data', 'seo-web-analytics'); ?></th>
										<th><?php esc_html_e('Entity Information', 'seo-web-analytics'); ?></th>
										<th><?php esc_html_e('Content Accessibility', 'seo-web-analytics'); ?></th>
									</tr>
								</thead>
								<tbody id="swa-geo-p4-tech-tbody">
									<tr>
										<td colspan="6">
											<?php esc_html_e('Chưa có dữ liệu kiểm tra Technical Readiness.', 'seo-web-analytics'); ?>
										</td>
									</tr>
								</tbody>
							</table>
						</div>
					</div>

					<!-- Part 3: Real Bot Crawl Logs & Uncrawled Important URLs -->
					<div class="swa-opp-grid">
						<div class="swa-opp-card">
							<div class="swa-opp-card__head">
								<h3><?php esc_html_e('3. Nhật ký Bot truy cập thực tế (URL, Thời điểm, Status, Số lần)', 'seo-web-analytics'); ?>
								</h3>
								<span class="swa-period-badge" id="swa-geo-p4-logs-badge">0 lượt</span>
							</div>
							<div style="display:flex;gap:6px;margin-bottom:10px;flex-wrap:wrap;">
								<button type="button" class="swa-btn swa-btn--secondary swa-p4-log-filter is-active"
									data-filter="all"
									style="height:26px;font-size:11.5px;"><?php esc_html_e('Tất cả', 'seo-web-analytics'); ?></button>
								<button type="button" class="swa-btn swa-btn--secondary swa-p4-log-filter"
									data-filter="ai_search"
									style="height:26px;font-size:11.5px;"><?php esc_html_e('AI Search', 'seo-web-analytics'); ?></button>
								<button type="button" class="swa-btn swa-btn--secondary swa-p4-log-filter" data-filter="errors"
									style="height:26px;font-size:11.5px;"><?php esc_html_e('Chỉ lỗi (4xx/5xx)', 'seo-web-analytics'); ?></button>
							</div>
							<div class="swa-table-responsive" style="max-height:360px;overflow:auto;">
								<table class="swa-lp-table">
									<thead>
										<tr>
											<th><?php esc_html_e('Bot', 'seo-web-analytics'); ?></th>
											<th><?php esc_html_e('URL', 'seo-web-analytics'); ?></th>
											<th class="is-num"><?php esc_html_e('HTTP', 'seo-web-analytics'); ?></th>
											<th class="is-num"><?php esc_html_e('Lần crawl', 'seo-web-analytics'); ?></th>
											<th><?php esc_html_e('Gần nhất', 'seo-web-analytics'); ?></th>
										</tr>
									</thead>
									<tbody id="swa-geo-p4-logs-tbody">
										<tr>
											<td colspan="5">
												<?php esc_html_e('Chưa ghi nhận lượt crawl thực tế nào trong 30 ngày qua.', 'seo-web-analytics'); ?>
											</td>
										</tr>
									</tbody>
								</table>
							</div>
						</div>

						<div class="swa-opp-card">
							<div class="swa-opp-card__head">
								<h3><?php esc_html_e('4. URL quan trọng chưa được AI Search Bot truy cập', 'seo-web-analytics'); ?>
								</h3>
								<span class="swa-period-badge" id="swa-geo-p4-uncrawled-badge">0 URL</span>
							</div>
							<p class="swa-opp-card__desc">
								<?php esc_html_e('Top URL có Impressions/Sessions cao nhưng chưa có lượt ghé thăm nào từ OAI-SearchBot, PerplexityBot hoặc Claude-SearchBot.', 'seo-web-analytics'); ?>
							</p>
							<div class="swa-table-responsive" style="max-height:360px;overflow:auto;">
								<table class="swa-lp-table">
									<thead>
										<tr>
											<th><?php esc_html_e('URL quan trọng', 'seo-web-analytics'); ?></th>
											<th class="is-num"><?php esc_html_e('Hiển thị', 'seo-web-analytics'); ?></th>
											<th class="is-num"><?php esc_html_e('Phiên', 'seo-web-analytics'); ?></th>
											<th><?php esc_html_e('Search Bot?', 'seo-web-analytics'); ?></th>
										</tr>
									</thead>
									<tbody id="swa-geo-p4-uncrawled-tbody">
										<tr>
											<td colspan="4">
												<?php esc_html_e('Chưa có dữ liệu đối chiếu.', 'seo-web-analytics'); ?>
											</td>
										</tr>
									</tbody>
								</table>
							</div>
						</div>
					</div>
				</div>
				<?php
	}

	/**
	 * AJAX: Run GEO Phase 4 Crawlability & Technical Readiness Audit.
	 */
	public static function ajax_run_geo_phase4_audit(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		if (0 === $site_id) {
			$first = get_posts(
				array(
					'post_type' => SWA_CPT::POST_TYPE,
					'post_status' => 'publish',
					'posts_per_page' => 1,
					'fields' => 'ids',
				)
			);
			$site_id = !empty($first) ? (int) $first[0] : 0;
		}
		if (0 === $site_id) {
			wp_send_json_error(array('message' => __('Chưa có website nào được chọn.', 'seo-web-analytics')));
		}

		$audit = SWA_GEO::run_crawlability_audit($site_id);
		if (!empty($audit['error'])) {
			wp_send_json_error(array('message' => $audit['error']));
		}
		$report = SWA_GEO::get_crawl_report($site_id, 30);

		wp_send_json_success(
			array(
				'audit' => $audit,
				'report' => $report,
			)
		);
	}

	/**
	 * AJAX: Import Nginx/Apache access logs into wp_swa_bot_logs.
	 */
	public static function ajax_import_bot_logs(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		if (0 === $site_id) {
			$first = get_posts(
				array(
					'post_type' => SWA_CPT::POST_TYPE,
					'post_status' => 'publish',
					'posts_per_page' => 1,
					'fields' => 'ids',
				)
			);
			$site_id = !empty($first) ? (int) $first[0] : 0;
		}
		$raw_log = isset($_POST['raw_log']) ? wp_unslash((string) $_POST['raw_log']) : '';
		if ('' === trim($raw_log)) {
			wp_send_json_error(array('message' => __('Vui lòng dán hoặc tải lên nội dung Access Log.', 'seo-web-analytics')));
		}

		$res = SWA_GEO::import_access_log($site_id, $raw_log);
		$report = SWA_GEO::get_crawl_report($site_id, 30);

		wp_send_json_success(
			array(
				'import' => $res,
				'report' => $report,
			)
		);
	}

	/**
	 * Render GEO Phase 5 UI section inside Tab 08.
	 */
	private static function render_geo_phase5_section(): void
	{
		?>
				<!-- GEO PHASE 5: AI SEARCH OPPORTUNITY & ACTION PLAN -->
				<div class="swa-card" style="margin-top:18px;" id="swa-geo-phase5-card">
					<div class="swa-card-header"
						style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
						<div>
							<h3><?php esc_html_e('GEO Phase 5 — AI Search Opportunity & Action Plan', 'seo-web-analytics'); ?>
							</h3>
							<p class="swa-subtitle" id="swa-geo-p5-time">
								<?php esc_html_e('Tổng hợp dữ liệu từ Phase 1–4 & GA4 AI Referral thành 7 nhóm nhiệm vụ cụ thể (có URL, Prompt, Bằng chứng, Nguyên nhân, Ưu tiên & KPI) và đồng bộ sang Tab 04.', 'seo-web-analytics'); ?>
							</p>
						</div>
						<button type="button" id="swa-run-geo-p5-btn" class="swa-btn swa-btn--primary" style="height:34px;">
							<span><?php esc_html_e('Tổng hợp & Đồng bộ Tab 04 Action Plan', 'seo-web-analytics'); ?></span>
						</button>
					</div>

					<div class="swa-group-pills" id="swa-geo-p5-pills" style="margin-bottom:14px;">
						<button type="button" class="swa-pill is-active" data-p5="ALL">Tất cả <span
								class="count">0</span></button>
						<button type="button" class="swa-pill" data-p5="brand_missing">Brand không xuất hiện <span
								class="count">0</span></button>
						<button type="button" class="swa-pill" data-p5="not_cited">Không được trích dẫn <span
								class="count">0</span></button>
						<button type="button" class="swa-pill" data-p5="competitor_ahead">Đối thủ vượt trội <span
								class="count">0</span></button>
						<button type="button" class="swa-pill" data-p5="inaccurate_ai">AI thông tin sai <span
								class="count">0</span></button>
						<button type="button" class="swa-pill" data-p5="url_not_crawled">URL chưa được crawl <span
								class="count">0</span></button>
						<button type="button" class="swa-pill" data-p5="low_info_gain">Thiếu Info Gain <span
								class="count">0</span></button>
						<button type="button" class="swa-pill" data-p5="low_ai_traffic">AI Traffic thấp <span
								class="count">0</span></button>
					</div>

					<div class="swa-table-responsive">
						<table class="swa-lp-table">
							<thead>
								<tr>
									<th style="width:64px;"><?php esc_html_e('Ưu tiên', 'seo-web-analytics'); ?></th>
									<th style="width:17%;"><?php esc_html_e('Vấn đề & Hướng xử lý', 'seo-web-analytics'); ?>
									</th>
									<th style="width:16%;"><?php esc_html_e('URL mục tiêu', 'seo-web-analytics'); ?></th>
									<th style="width:14%;"><?php esc_html_e('Prompt liên quan', 'seo-web-analytics'); ?></th>
									<th style="width:18%;"><?php esc_html_e('Bằng chứng', 'seo-web-analytics'); ?></th>
									<th style="width:20%;"><?php esc_html_e('Nguyên nhân & Giải pháp', 'seo-web-analytics'); ?>
									</th>
									<th style="width:14%;"><?php esc_html_e('KPI theo dõi', 'seo-web-analytics'); ?></th>
								</tr>
							</thead>
							<tbody id="swa-geo-p5-tbody">
								<tr>
									<td colspan="7"><?php esc_html_e('Đang tổng hợp cơ hội GEO...', 'seo-web-analytics'); ?>
									</td>
								</tr>
							</tbody>
						</table>
					</div>
				</div>
				<?php
	}

	/**
	 * AJAX: Aggregate GEO Phase 5 opportunities & sync tasks into Tab 04 Action Plan.
	 */
	public static function ajax_run_geo_phase5(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		if (0 === $site_id) {
			$first = get_posts(
				array(
					'post_type' => SWA_CPT::POST_TYPE,
					'post_status' => 'publish',
					'posts_per_page' => 1,
					'fields' => 'ids',
				)
			);
			$site_id = !empty($first) ? (int) $first[0] : 0;
		}
		if (0 === $site_id) {
			wp_send_json_error(array('message' => __('Chưa có website nào được chọn.', 'seo-web-analytics')));
		}

		$days = isset($_POST['days']) ? absint($_POST['days']) : 30;
		$res = SWA_GEO::build_phase5_opportunities($site_id, $days > 0 ? $days : 30, true);

		wp_send_json_success($res);
	}

	/**
	 * AJAX: Scan a Low-CTR page and generate concrete CTR optimization solutions.
	 */
	public static function ajax_analyze_low_ctr(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		if (0 === $site_id) {
			$first = get_posts(
				array(
					'post_type' => SWA_CPT::POST_TYPE,
					'post_status' => 'publish',
					'posts_per_page' => 1,
					'fields' => 'ids',
				)
			);
			$site_id = !empty($first) ? (int) $first[0] : 0;
		}
		$url = isset($_POST['url']) ? esc_url_raw(wp_unslash($_POST['url'])) : '';
		$refresh = !empty($_POST['refresh']);

		if ('' === $url) {
			wp_send_json_error(array('message' => __('URL không hợp lệ.', 'seo-web-analytics')));
		}

		$res = SWA_Content::analyze_low_ctr_url($site_id, $url, $refresh);
		if (is_wp_error($res)) {
			wp_send_json_error(array('message' => $res->get_error_message()));
		}

		wp_send_json_success(array('data' => $res));
	}

	/**
	 * Render Tab 09: Growth Roadmap (30-60-90 Day SEO & GEO Plan).
	 */
	private static function render_roadmap_tab_panel(): void
	{
		?>
				<div id="swa-tab-roadmap" class="swa-tab-panel" role="tabpanel">
					<div class="swa-lp-toolbar" style="margin-bottom:14px;">
						<div>
							<h3 style="margin:0 0 2px;font-size:15px;color:var(--swa-color-fg);">
								<?php esc_html_e('Lộ trình Tăng trưởng SEO & GEO (30–60–90 ngày)', 'seo-web-analytics'); ?>
							</h3>
							<p class="swa-subtitle" id="swa-roadmap-summary">
								<?php esc_html_e('Theo dõi KPI mục tiêu 30–60–90 ngày và lộ trình triển khai đồng bộ 2 chiều với Tab 04. SEO Action Plan.', 'seo-web-analytics'); ?>
							</p>
						</div>
						<div style="display:flex;gap:8px;flex-wrap:wrap;">
							<button type="button" id="swa-copy-roadmap-md-btn" class="swa-btn swa-btn--secondary">
								<span><?php esc_html_e('Copy Lộ trình (Markdown)', 'seo-web-analytics'); ?></span>
							</button>
							<button type="button" id="swa-gen-roadmap-ai-btn" class="swa-btn swa-btn--primary">
								<span><?php esc_html_e('Tạo chiến lược AI (Gemini)', 'seo-web-analytics'); ?></span>
							</button>
						</div>
					</div>

					<!-- KPI Targets Table (Baseline vs 30 / 60 / 90 days) -->
					<div class="swa-card" style="margin-bottom:16px;">
						<div class="swa-card-header"
							style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
							<div>
								<h3><?php esc_html_e('1. Mục tiêu KPI Tăng trưởng (Baseline → 30 → 60 → 90 ngày)', 'seo-web-analytics'); ?>
								</h3>
								<p class="swa-subtitle">
									<?php esc_html_e('Hệ thống tự tính Baseline hiện tại và đề xuất mục tiêu; bạn có thể chỉnh sửa trực tiếp các ô mục tiêu theo Domain.', 'seo-web-analytics'); ?>
								</p>
							</div>
							<button type="button" id="swa-save-roadmap-targets-btn" class="swa-btn swa-btn--primary"
								style="height:32px;font-size:12px;">
								<span><?php esc_html_e('Lưu mục tiêu KPI', 'seo-web-analytics'); ?></span>
							</button>
						</div>
						<div class="swa-table-responsive">
							<table class="swa-lp-table">
								<thead>
									<tr>
										<th><?php esc_html_e('Chỉ số KPI', 'seo-web-analytics'); ?></th>
										<th class="is-num"><?php esc_html_e('Baseline hiện tại', 'seo-web-analytics'); ?></th>
										<th class="is-num"><?php esc_html_e('Mục tiêu 30 ngày', 'seo-web-analytics'); ?></th>
										<th class="is-num"><?php esc_html_e('Mục tiêu 60 ngày', 'seo-web-analytics'); ?></th>
										<th class="is-num"><?php esc_html_e('Mục tiêu 90 ngày', 'seo-web-analytics'); ?></th>
									</tr>
								</thead>
								<tbody id="swa-roadmap-kpi-tbody">
									<tr>
										<td colspan="5">
											<?php esc_html_e('Đang tải dữ liệu lộ trình...', 'seo-web-analytics'); ?>
										</td>
									</tr>
								</tbody>
							</table>
						</div>
					</div>

					<!-- AI Strategic Brief -->
					<div id="swa-roadmap-ai-card" class="swa-card"
						style="display:none;margin-bottom:16px;border-left:3px solid var(--swa-color-primary);">
						<div class="swa-card-header" style="display:flex;justify-content:space-between;align-items:center;">
							<h3><?php esc_html_e('Chiến lược Tăng trưởng SEO & GEO (AI Executive Brief)', 'seo-web-analytics'); ?>
							</h3>
							<span class="swa-period-badge" id="swa-roadmap-ai-time"></span>
						</div>
						<div id="swa-roadmap-ai-body" style="font-size:12.5px;line-height:1.55;"></div>
					</div>

					<!-- 3 Stages Timeline -->
					<div id="swa-roadmap-stages"
						style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;"></div>
				</div>
				<?php
	}

	/**
	 * AJAX: Save customized 30-60-90 day KPI targets.
	 */
	public static function ajax_save_roadmap_targets(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}
		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		$targets = isset($_POST['targets']) && is_array($_POST['targets']) ? wp_unslash($_POST['targets']) : array();
		if ($site_id <= 0) {
			wp_send_json_error(array('message' => __('Chưa chọn website.', 'seo-web-analytics')));
		}
		$saved = SWA_Roadmap::save_targets($site_id, $targets);
		wp_send_json_success(array('targets' => $saved));
	}

	/**
	 * AJAX: Generate AI Strategic Brief for Growth Roadmap.
	 */
	public static function ajax_generate_roadmap_ai(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}
		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		$days = isset($_POST['days']) ? absint($_POST['days']) : 28;
		if ($site_id <= 0) {
			wp_send_json_error(array('message' => __('Chưa chọn website.', 'seo-web-analytics')));
		}
		$res = SWA_Roadmap::generate_ai_strategy($site_id, $days > 0 ? $days : 28);
		if (is_wp_error($res)) {
			wp_send_json_error(array('message' => $res->get_error_message()));
		}
		wp_send_json_success(array('ai_brief' => $res));
	}

	/**
	 * AJAX: Scan target page + related domain pages for Top 10 Push (Headings, Deep Section, 3-5 Internal Links).
	 */
	public static function ajax_analyze_top10_push(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		if (0 === $site_id) {
			$first = get_posts(
				array(
					'post_type' => SWA_CPT::POST_TYPE,
					'post_status' => 'publish',
					'posts_per_page' => 1,
					'fields' => 'ids',
				)
			);
			$site_id = !empty($first) ? (int) $first[0] : 0;
		}
		$url = isset($_POST['url']) ? esc_url_raw(wp_unslash($_POST['url'])) : '';
		$query = isset($_POST['query']) ? sanitize_text_field(wp_unslash($_POST['query'])) : '';
		$task_title = isset($_POST['task_title']) ? sanitize_text_field(wp_unslash($_POST['task_title'])) : '';
		$task_cause = isset($_POST['task_cause']) ? sanitize_textarea_field(wp_unslash($_POST['task_cause'])) : '';
		$refresh = !empty($_POST['refresh']);

		if ('' === $url) {
			wp_send_json_error(array('message' => __('URL không hợp lệ.', 'seo-web-analytics')));
		}

		$res = SWA_Content::analyze_page_push_top10($site_id, $url, $query, $refresh, $task_title, $task_cause);
		if (is_wp_error($res)) {
			wp_send_json_error(array('message' => $res->get_error_message()));
		}

		wp_send_json_success(array('data' => $res));
	}

	/**
	 * AJAX: Save user-confirmed Primary Keyword & Target Intent for a tracked URL.
	 */
	public static function ajax_save_link_keyword(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$link_id = isset($_POST['link_id']) ? absint($_POST['link_id']) : 0;
		$kw = isset($_POST['primary_keyword']) ? sanitize_text_field(wp_unslash($_POST['primary_keyword'])) : '';
		$intent = isset($_POST['target_intent']) ? sanitize_key(wp_unslash($_POST['target_intent'])) : '';

		if ($link_id <= 0) {
			wp_send_json_error(array('message' => __('Link ID không hợp lệ.', 'seo-web-analytics')));
		}

		$ok = SWA_DB::update_link_keyword_mapping($link_id, $kw, $intent);
		if (!$ok) {
			wp_send_json_error(array('message' => __('Không thể lưu Primary Keyword.', 'seo-web-analytics')));
		}

		global $wpdb;
		$sid = (int) $wpdb->get_var($wpdb->prepare('SELECT site_id FROM ' . SWA_DB::links_table() . ' WHERE id = %d', $link_id));
		if ($sid > 0) {
			SWA_Sync::auto_generate_actions($sid, 28);
		}

		wp_send_json_success(
			array(
				'link_id' => $link_id,
				'primary_keyword' => $kw,
				'target_intent' => $intent,
			)
		);
	}

	/**
	 * AJAX: Sync exact Focus Keywords from WP-Admin (Rank Math / Yoast).
	 */
	public static function ajax_sync_wp_focus_keywords(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		$res = SWA_Sync::sync_focus_keywords_from_wp($site_id);
		if (is_wp_error($res)) {
			wp_send_json_error(array('message' => $res->get_error_message()));
		}

		wp_send_json_success($res);
	}

	/**
	 * Download a ready-to-install 1-file Bridge Plugin (.zip) for external WordPress sites.
	 */
	public static function download_bridge_plugin(): void
	{
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Unauthorized', 'seo-web-analytics'), 403);
		}
		check_admin_referer('swa_download_bridge');

		if (!class_exists('ZipArchive')) {
			wp_die(esc_html__('Server không hỗ trợ ZipArchive để đóng gói plugin .zip.', 'seo-web-analytics'));
		}

		$plugin_php = "<?php\n"
			. "/**\n"
			. " * Plugin Name: SWA Focus Keyword Bridge\n"
			. " * Description: Expose Rank Math / Yoast Focus Keywords and publish SEO posts securely via REST API for SEO Web Analytics.\n"
			. " * Version: 1.2.0\n"
			. " * Author: SEO Web Analytics\n"
			. " */\n\n"
			. "if ( ! defined( 'ABSPATH' ) ) { exit; }\n\n"
			. "add_action( 'rest_api_init', function () {\n"
			. "\tregister_rest_route( 'swa-bridge/v1', '/focus-keywords', array(\n"
			. "\t\t'methods'             => 'GET',\n"
			. "\t\t'permission_callback' => function () { return current_user_can( 'edit_posts' ); },\n"
			. "\t\t'callback'            => function () {\n"
			. "\t\t\tglobal \$wpdb;\n"
			. "\t\t\t\$out = array();\n"
			. "\t\t\t\$rows = \$wpdb->get_results(\n"
			. "\t\t\t\t\"SELECT p.ID, pm.meta_value FROM {\$wpdb->postmeta} pm INNER JOIN {\$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_status = 'publish' AND pm.meta_key IN ('rank_math_focus_keyword', '_yoast_wpseo_focuskw') AND pm.meta_value != ''\",\n"
			. "\t\t\t\tARRAY_A\n"
			. "\t\t\t);\n"
			. "\t\t\tforeach ( is_array( \$rows ) ? \$rows : array() as \$r ) {\n"
			. "\t\t\t\t\$url   = get_permalink( (int) \$r['ID'] );\n"
			. "\t\t\t\tif ( \$url ) {\n"
			. "\t\t\t\t\t\$out[] = array(\n"
			. "\t\t\t\t\t\t'url'           => \$url,\n"
			. "\t\t\t\t\t\t'path'          => wp_parse_url( \$url, PHP_URL_PATH ) ?: '/',\n"
			. "\t\t\t\t\t\t'focus_keyword' => (string) \$r['meta_value'],\n"
			. "\t\t\t\t\t);\n"
			. "\t\t\t\t}\n"
			. "\t\t\t}\n"
			. "\t\t\t\$trows = \$wpdb->get_results(\n"
			. "\t\t\t\t\"SELECT tm.term_id, tm.meta_value, tt.taxonomy FROM {\$wpdb->termmeta} tm INNER JOIN {\$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id WHERE tm.meta_key IN ('rank_math_focus_keyword', '_yoast_wpseo_focuskw') AND tm.meta_value != ''\",\n"
			. "\t\t\t\tARRAY_A\n"
			. "\t\t\t);\n"
			. "\t\t\tforeach ( is_array( \$trows ) ? \$trows : array() as \$tr ) {\n"
			. "\t\t\t\t\$turl = get_term_link( (int) \$tr['term_id'], (string) \$tr['taxonomy'] );\n"
			. "\t\t\t\tif ( ! is_wp_error( \$turl ) && \$turl ) {\n"
			. "\t\t\t\t\t\$out[] = array(\n"
			. "\t\t\t\t\t\t'url'           => \$turl,\n"
			. "\t\t\t\t\t\t'path'          => wp_parse_url( \$turl, PHP_URL_PATH ) ?: '/',\n"
			. "\t\t\t\t\t\t'focus_keyword' => (string) \$tr['meta_value'],\n"
			. "\t\t\t\t\t);\n"
			. "\t\t\t\t}\n"
			. "\t\t\t}\n"
			. "\t\t\treturn rest_ensure_response( array( 'version' => '1.2.0', 'items' => \$out ) );\n"
			. "\t\t},\n"
			. "\t) );\n"
			. "\tregister_rest_route( 'swa-bridge/v1', '/publish-post', array(\n"
			. "\t\t'methods'             => 'POST',\n"
			. "\t\t'permission_callback' => function () { return current_user_can( 'publish_posts' ); },\n"
			. "\t\t'callback'            => function ( \$req ) {\n"
			. "\t\t\t\$p = \$req->get_json_params();\n"
			. "\t\t\t\$status = ( isset( \$p['status'] ) && 'publish' === \$p['status'] ) ? 'publish' : 'draft';\n"
			. "\t\t\t\$pid = wp_insert_post( array(\n"
			. "\t\t\t\t'post_type'    => 'post',\n"
			. "\t\t\t\t'post_status'  => \$status,\n"
			. "\t\t\t\t'post_title'   => sanitize_text_field( (string) ( \$p['title'] ?? '' ) ),\n"
			. "\t\t\t\t'post_name'    => sanitize_title( (string) ( \$p['slug'] ?? '' ) ),\n"
			. "\t\t\t\t'post_content' => (string) ( \$p['content'] ?? '' ),\n"
			. "\t\t\t\t'post_excerpt' => sanitize_textarea_field( (string) ( \$p['excerpt'] ?? '' ) ),\n"
			. "\t\t\t), true );\n"
			. "\t\t\tif ( is_wp_error( \$pid ) ) { return \$pid; }\n"
			. "\t\t\t\$fk = sanitize_text_field( (string) ( \$p['focus_keyword'] ?? '' ) );\n"
			. "\t\t\t\$st = sanitize_text_field( (string) ( \$p['seo_title'] ?? '' ) );\n"
			. "\t\t\t\$md = sanitize_text_field( (string) ( \$p['meta_description'] ?? '' ) );\n"
			. "\t\t\tif ( '' !== \$fk ) { update_post_meta( \$pid, 'rank_math_focus_keyword', \$fk ); update_post_meta( \$pid, '_yoast_wpseo_focuskw', \$fk ); }\n"
			. "\t\t\tif ( '' !== \$st ) { update_post_meta( \$pid, 'rank_math_title', \$st ); update_post_meta( \$pid, '_yoast_wpseo_title', \$st ); }\n"
			. "\t\t\tif ( '' !== \$md ) { update_post_meta( \$pid, 'rank_math_description', \$md ); update_post_meta( \$pid, '_yoast_wpseo_metadesc', \$md ); }\n"
			. "\t\t\treturn rest_ensure_response( array(\n"
			. "\t\t\t\t'post_id'  => (int) \$pid,\n"
			. "\t\t\t\t'view_url' => get_permalink( (int) \$pid ),\n"
			. "\t\t\t\t'edit_url' => admin_url( 'post.php?post=' . (int) \$pid . '&action=edit' ),\n"
			. "\t\t\t) );\n"
			. "\t\t},\n"
			. "\t) );\n"
			. "} );\n";

		$tmp_zip = wp_tempnam('swa-focus-bridge.zip');
		$zip = new ZipArchive();
		if (true !== $zip->open($tmp_zip, ZipArchive::OVERWRITE)) {
			wp_die(esc_html__('Không thể tạo file zip tạm.', 'seo-web-analytics'));
		}
		$zip->addFromString('swa-focus-bridge/swa-focus-bridge.php', $plugin_php);
		$zip->close();

		header('Content-Type: application/zip');
		header('Content-Disposition: attachment; filename="swa-focus-bridge.zip"');
		header('Content-Length: ' . filesize($tmp_zip));
		readfile($tmp_zip);
		@unlink($tmp_zip);
		exit;
	}

	/**
	 * AJAX: Batch-scan whole site to build Internal Link Graph & generate concrete Action Plan tasks.
	 */
	public static function ajax_scan_internal_links(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		$offset = isset($_POST['offset']) ? absint($_POST['offset']) : 0;
		if ($site_id <= 0) {
			wp_send_json_error(array('message' => __('Chưa chọn website.', 'seo-web-analytics')));
		}

		$res = SWA_Content::scan_internal_link_graph_batch($site_id, $offset, 3);
		wp_send_json_success($res);
	}

	/**
	 * Render Tab 10: AI Blog Writer & Publisher.
	 */
	private static function render_blog_tab_panel(): void
	{
		?>
		<div id="swa-tab-blog" class="swa-tab-panel" role="tabpanel">
			<div class="swa-card" style="margin-bottom:16px;">
				<div class="swa-card-header">
					<h3><?php esc_html_e('10. Tạo Blog chuẩn SEO bằng Gemini AI & Tự động đăng WordPress', 'seo-web-analytics'); ?></h3>
					<p class="swa-subtitle">
						<?php esc_html_e('Nhập Focus Keyword → Gemini AI viết bài hoàn chỉnh (SEO Title, Meta, H2/H3, FAQ + Schema, Internal Link thực tế) → Bạn duyệt & chỉnh sửa → Lưu nháp hoặc Đăng ngay lên Domain đang chọn.', 'seo-web-analytics'); ?>
					</p>
				</div>

				<div style="display:grid;grid-template-columns:2fr 1fr;gap:12px;margin-bottom:12px;">
					<div>
						<label for="swa-blog-fk" style="display:block;font-weight:600;font-size:12.5px;margin-bottom:4px;">
							<?php esc_html_e('Từ khóa chính (Focus Keyword) *', 'seo-web-analytics'); ?>
						</label>
						<input type="text" id="swa-blog-fk" style="width:100%;height:36px;padding:0 10px;border:1px solid var(--swa-color-border);border-radius:6px;"
							placeholder="<?php esc_attr_e('VD: what to eat in phu quoc, ba na hills cable car ticket...', 'seo-web-analytics'); ?>" />
					</div>
					<div>
						<label for="swa-blog-length" style="display:block;font-weight:600;font-size:12.5px;margin-bottom:4px;">
							<?php esc_html_e('Độ dài mục tiêu', 'seo-web-analytics'); ?>
						</label>
						<select id="swa-blog-length" class="swa-select" style="width:100%;height:36px!important;">
							<option value="short"><?php esc_html_e('Ngắn gọn (~800 từ)', 'seo-web-analytics'); ?></option>
							<option value="medium" selected><?php esc_html_e('Chuẩn SEO (~1,400 từ)', 'seo-web-analytics'); ?></option>
							<option value="long"><?php esc_html_e('Chuyên sâu (~2,000+ từ)', 'seo-web-analytics'); ?></option>
						</select>
					</div>
				</div>

				<div style="display:grid;grid-template-columns:1fr 1fr 2fr;gap:12px;margin-bottom:14px;">
					<div>
						<label for="swa-blog-type" style="display:block;font-weight:600;font-size:12.5px;margin-bottom:4px;">
							<?php esc_html_e('Loại bài Blog (Type - tùy chọn)', 'seo-web-analytics'); ?>
						</label>
						<select id="swa-blog-type" class="swa-select" style="width:100%;height:36px!important;">
							<option value=""><?php esc_html_e('-- Mặc định (Không chọn / Tự động) --', 'seo-web-analytics'); ?></option>
							<option value="destination_guide"><?php esc_html_e('Hướng dẫn Điểm đến (Destination Guide)', 'seo-web-analytics'); ?></option>
							<option value="ticket_price"><?php esc_html_e('Giá vé Địa điểm (Ticket Price)', 'seo-web-analytics'); ?></option>
							<option value="food_guide"><?php esc_html_e('Cẩm nang Ẩm thực (Food Guide)', 'seo-web-analytics'); ?></option>
							<option value="event_guide"><?php esc_html_e('Lễ hội & Sự kiện (Event Guide)', 'seo-web-analytics'); ?></option>
							<option value="weather_guide"><?php esc_html_e('Thời tiết & Mùa đi (Weather Guide)', 'seo-web-analytics'); ?></option>
							<option value="activities_guide"><?php esc_html_e('Hoạt động & Lịch trình (Activities Guide)', 'seo-web-analytics'); ?></option>
							<option value="cruise_port_guide"><?php esc_html_e('Cruise Port Guide & Shore Excursions', 'seo-web-analytics'); ?></option>
							<option value="transportation_guide"><?php esc_html_e('Travel Transportation Guide', 'seo-web-analytics'); ?></option>
							<option value="marine_activities_guide"><?php esc_html_e('Marine & Ocean Activities Guide', 'seo-web-analytics'); ?></option>
						</select>
					</div>
					<div>
						<label for="swa-blog-tone" style="display:block;font-weight:600;font-size:12.5px;margin-bottom:4px;">
							<?php esc_html_e('Giọng văn', 'seo-web-analytics'); ?>
						</label>
						<select id="swa-blog-tone" class="swa-select" style="width:100%;height:36px!important;">
							<option value="Chuyên gia du lịch địa phương, thực tế & đáng tin cậy"><?php esc_html_e('Chuyên gia thực tế (E-E-A-T)', 'seo-web-analytics'); ?></option>
							<option value="Thân thiện, chia sẻ trải nghiệm chi tiết"><?php esc_html_e('Thân thiện / Chia sẻ trải nghiệm', 'seo-web-analytics'); ?></option>
							<option value="Tư vấn bán tour chuyên nghiệp, thúc đẩy chuyển đổi"><?php esc_html_e('Bán hàng / Tối ưu chuyển đổi', 'seo-web-analytics'); ?></option>
						</select>
					</div>
					<div>
						<label for="swa-blog-notes" style="display:block;font-weight:600;font-size:12.5px;margin-bottom:4px;">
							<?php esc_html_e('Ghi chú thêm cho AI (tùy chọn)', 'seo-web-analytics'); ?>
						</label>
						<input type="text" id="swa-blog-notes" style="width:100%;height:36px;padding:0 10px;border:1px solid var(--swa-color-border);border-radius:6px;"
							placeholder="<?php esc_attr_e('VD: Nhấn mạnh giá vé mới nhất 2026, gợi ý đặt combo đưa đón...', 'seo-web-analytics'); ?>" />
					</div>
				</div>

				<div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
					<button type="button" id="swa-blog-gen-btn" class="swa-btn swa-btn--primary">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="m12 3-1.912 5.813a2 2 0 0 1-1.275 1.275L3 12l5.813 1.912a2 2 0 0 1 1.275 1.275L12 21l1.912-5.813a2 2 0 0 1 1.275-1.275L21 12l-5.813-1.912a2 2 0 0 1-1.275-1.275L12 3Z" />
						</svg>
						<span><?php esc_html_e('Tạo bài bằng Gemini AI', 'seo-web-analytics'); ?></span>
					</button>
					<span id="swa-blog-gen-status" class="swa-subtitle" style="margin:0;"></span>
				</div>
			</div>

			<div id="swa-blog-editor-card" class="swa-card" style="display:none;">
				<div class="swa-card-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
					<div>
						<h3><?php esc_html_e('Xem trước & Chỉnh sửa trước khi đăng WordPress', 'seo-web-analytics'); ?></h3>
						<p class="swa-subtitle" id="swa-blog-word-count"></p>
					</div>
					<div style="display:flex;gap:8px;flex-wrap:wrap;">
						<button type="button" id="swa-blog-toggle-mode" class="swa-btn swa-btn--secondary" style="height:34px;">
							<span><?php esc_html_e('Chế độ HTML', 'seo-web-analytics'); ?></span>
						</button>
						<button type="button" id="swa-blog-draft-btn" class="swa-btn swa-btn--secondary" style="height:34px;">
							<span><?php esc_html_e('Lưu nháp (Draft)', 'seo-web-analytics'); ?></span>
						</button>
						<button type="button" id="swa-blog-publish-btn" class="swa-btn swa-btn--primary" style="height:34px;">
							<span><?php esc_html_e('Đăng ngay (Publish)', 'seo-web-analytics'); ?></span>
						</button>
					</div>
				</div>

				<div id="swa-blog-publish-result" class="swa-notice swa-notice--success" style="display:none;margin-bottom:14px;"></div>

				<div id="swa-blog-brief-box" style="display:none;margin-bottom:14px;padding:12px 14px;background:#f8fafc;border:1px solid var(--swa-color-border);border-radius:8px;font-size:12.5px;line-height:1.5;"></div>

				<div style="display:grid;grid-template-columns:2fr 1fr;gap:12px;margin-bottom:12px;">
					<div>
						<label for="swa-blog-title" style="display:block;font-weight:600;font-size:12.5px;margin-bottom:4px;"><?php esc_html_e('Tiêu đề bài viết (H1)', 'seo-web-analytics'); ?></label>
						<input type="text" id="swa-blog-title" style="width:100%;height:36px;padding:0 10px;border:1px solid var(--swa-color-border);border-radius:6px;font-weight:600;" />
					</div>
					<div>
						<label for="swa-blog-slug" style="display:block;font-weight:600;font-size:12.5px;margin-bottom:4px;"><?php esc_html_e('Đường dẫn (Slug)', 'seo-web-analytics'); ?></label>
						<input type="text" id="swa-blog-slug" style="width:100%;height:36px;padding:0 10px;border:1px solid var(--swa-color-border);border-radius:6px;font-family:var(--swa-font-mono);font-size:12px;" />
					</div>
				</div>

				<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
					<div>
						<label for="swa-blog-seo-title" style="display:flex;justify-content:space-between;font-weight:600;font-size:12.5px;margin-bottom:4px;">
							<span><?php esc_html_e('SEO Title (Rank Math / Yoast)', 'seo-web-analytics'); ?></span>
							<span id="swa-blog-seo-title-len" style="font-family:var(--swa-font-mono);font-weight:500;">0/60</span>
						</label>
						<input type="text" id="swa-blog-seo-title" style="width:100%;height:36px;padding:0 10px;border:1px solid var(--swa-color-border);border-radius:6px;" />
					</div>
					<div>
						<label for="swa-blog-meta-desc" style="display:flex;justify-content:space-between;font-weight:600;font-size:12.5px;margin-bottom:4px;">
							<span><?php esc_html_e('Meta Description', 'seo-web-analytics'); ?></span>
							<span id="swa-blog-meta-desc-len" style="font-family:var(--swa-font-mono);font-weight:500;">0/160</span>
						</label>
						<input type="text" id="swa-blog-meta-desc" style="width:100%;height:36px;padding:0 10px;border:1px solid var(--swa-color-border);border-radius:6px;" />
					</div>
				</div>

				<div style="margin-bottom:12px;">
					<label for="swa-blog-excerpt" style="display:block;font-weight:600;font-size:12.5px;margin-bottom:4px;"><?php esc_html_e('Tóm tắt (Excerpt)', 'seo-web-analytics'); ?></label>
					<textarea id="swa-blog-excerpt" rows="2" style="width:100%;padding:8px 10px;border:1px solid var(--swa-color-border);border-radius:6px;"></textarea>
				</div>

				<div style="margin-bottom:12px;">
					<label style="display:block;font-weight:600;font-size:12.5px;margin-bottom:6px;"><?php esc_html_e('Nội dung bài viết', 'seo-web-analytics'); ?></label>
					<div id="swa-blog-preview" contenteditable="true"
						style="min-height:360px;max-height:580px;overflow:auto;padding:16px 20px;border:1px solid var(--swa-color-border);border-radius:8px;background:#fff;line-height:1.65;font-size:14px;"></div>
					<textarea id="swa-blog-html" rows="18"
						style="display:none;width:100%;padding:12px;border:1px solid var(--swa-color-border);border-radius:8px;font-family:var(--swa-font-mono);font-size:12px;"></textarea>
				</div>

				<div style="margin-bottom:4px;">
					<span class="swa-subtitle" style="margin:0;">
						<?php esc_html_e('Lưu ý: Mục FAQ được tạo sẵn dạng câu hỏi trong bài viết để bạn chuyển sang Rank Math FAQ Block (Rank Math tự sinh FAQPage Schema).', 'seo-web-analytics'); ?>
					</span>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX: Generate blog draft via Gemini AI from Focus Keyword.
	 */
	public static function ajax_generate_blog_ai(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		$focus_kw = isset($_POST['focus_keyword']) ? sanitize_text_field(wp_unslash($_POST['focus_keyword'])) : '';
		$options = array(
			'language' => isset($_POST['language']) ? sanitize_text_field(wp_unslash($_POST['language'])) : 'vi',
			'blog_type' => isset($_POST['blog_type']) ? sanitize_key(wp_unslash($_POST['blog_type'])) : '',
			'length' => isset($_POST['length']) ? sanitize_text_field(wp_unslash($_POST['length'])) : 'medium',
			'tone' => isset($_POST['tone']) ? sanitize_text_field(wp_unslash($_POST['tone'])) : '',
			'extra_notes' => isset($_POST['extra_notes']) ? sanitize_textarea_field(wp_unslash($_POST['extra_notes'])) : '',
		);

		$res = SWA_Blog::generate_draft($site_id, $focus_kw, $options);
		if (is_wp_error($res)) {
			wp_send_json_error(array('message' => $res->get_error_message()));
		}

		wp_send_json_success($res);
	}

	/**
	 * AJAX: Publish or save draft blog post to WordPress (local or remote).
	 */
	public static function ajax_publish_blog_post(): void
	{
		check_ajax_referer('swa_admin_nonce', 'nonce');
		if (!current_user_can('manage_options')) {
			wp_send_json_error(array('message' => __('Unauthorized', 'seo-web-analytics')), 403);
		}

		$site_id = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
		$payload = array(
			'focus_keyword' => isset($_POST['focus_keyword']) ? sanitize_text_field(wp_unslash($_POST['focus_keyword'])) : '',
			'title' => isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '',
			'slug' => isset($_POST['slug']) ? sanitize_title(wp_unslash($_POST['slug'])) : '',
			'seo_title' => isset($_POST['seo_title']) ? sanitize_text_field(wp_unslash($_POST['seo_title'])) : '',
			'meta_description' => isset($_POST['meta_description']) ? sanitize_text_field(wp_unslash($_POST['meta_description'])) : '',
			'excerpt' => isset($_POST['excerpt']) ? sanitize_textarea_field(wp_unslash($_POST['excerpt'])) : '',
			'content_html' => isset($_POST['content_html']) ? wp_unslash($_POST['content_html']) : '',
			'status' => isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : 'draft',
		);

		$res = SWA_Blog::publish_post($site_id, $payload);
		if (is_wp_error($res)) {
			wp_send_json_error(array('message' => $res->get_error_message()));
		}

		wp_send_json_success($res);
	}
}
