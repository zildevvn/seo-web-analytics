<?php
/**
 * Plugin Name: SEO Web Analytics
 * Plugin URI:  https://github.com/vuongdev/seo-web-analytics
 * Description: Quản lý nhiều website & danh sách URL mục tiêu, kết nối Google Search Console và Google Analytics 4 qua Service Account để phân tích hiệu suất SEO theo mô hình Executive Overview & Landing Page Performance (Nhóm A-E).
 * Version:     1.0.0
 * Author:      Vuong Dev
 * License:     GPL-2.0+
 * Text Domain: seo-web-analytics
 * Requires PHP: 8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SWA_VERSION', '1.5.1' );
define( 'SWA_PLUGIN_FILE', __FILE__ );
define( 'SWA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SWA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once SWA_PLUGIN_DIR . 'includes/class-swa-db.php';
require_once SWA_PLUGIN_DIR . 'includes/class-swa-cpt.php';
require_once SWA_PLUGIN_DIR . 'includes/class-swa-google-auth.php';
require_once SWA_PLUGIN_DIR . 'includes/class-swa-gsc-client.php';
require_once SWA_PLUGIN_DIR . 'includes/class-swa-ga4-client.php';
require_once SWA_PLUGIN_DIR . 'includes/class-swa-sync.php';
require_once SWA_PLUGIN_DIR . 'includes/class-swa-content.php';
require_once SWA_PLUGIN_DIR . 'includes/class-swa-technical.php';
require_once SWA_PLUGIN_DIR . 'includes/class-swa-geo.php';
require_once SWA_PLUGIN_DIR . 'includes/class-swa-roadmap.php';
require_once SWA_PLUGIN_DIR . 'includes/class-swa-blog.php';
require_once SWA_PLUGIN_DIR . 'includes/class-swa-admin.php';

/**
 * Plugin activation hook.
 */
function swa_activate_plugin() {
	SWA_DB::create_tables();
	SWA_CPT::register_post_type();
	SWA_Sync::schedule_cron();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'swa_activate_plugin' );

/**
 * Plugin deactivation hook.
 */
function swa_deactivate_plugin() {
	SWA_Sync::unschedule_cron();
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'swa_deactivate_plugin' );

/**
 * Bootstrap plugin modules.
 */
function swa_init_plugin() {
	if ( version_compare( (string) get_option( 'swa_db_version', '0' ), SWA_VERSION, '<' ) ) {
		SWA_DB::create_tables();
	}
	SWA_CPT::init();
	SWA_Sync::init();
	SWA_GEO::init_bot_logger();
	if ( is_admin() ) {
		SWA_Admin::init();
	}
}
add_action( 'plugins_loaded', 'swa_init_plugin' );
