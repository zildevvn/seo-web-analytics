<?php
/**
 * Custom Post Type `seo_site` for managing tracked domains and bulk URLs.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWA_CPT {

	const POST_TYPE = 'seo_site';

	/**
	 * Hook into WordPress.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save_meta' ), 10, 2 );
		add_action( 'before_delete_post', array( __CLASS__, 'cleanup_site_data' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
	}

	/**
	 * Register the seo_site CPT under the SEO Analytics menu.
	 */
	public static function register_post_type(): void {
		$labels = array(
			'name'               => __( 'Tracked Domains', 'seo-web-analytics' ),
			'singular_name'      => __( 'Tracked Domain', 'seo-web-analytics' ),
			'add_new'            => __( 'Add New Domain', 'seo-web-analytics' ),
			'add_new_item'       => __( 'Add New Tracked Domain', 'seo-web-analytics' ),
			'edit_item'          => __( 'Edit Tracked Domain', 'seo-web-analytics' ),
			'new_item'           => __( 'New Tracked Domain', 'seo-web-analytics' ),
			'view_item'          => __( 'View Domain', 'seo-web-analytics' ),
			'search_items'       => __( 'Search Domains', 'seo-web-analytics' ),
			'not_found'          => __( 'No domains found.', 'seo-web-analytics' ),
			'not_found_in_trash' => __( 'No domains found in Trash.', 'seo-web-analytics' ),
			'menu_name'          => __( 'Tracked Domains', 'seo-web-analytics' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => $labels,
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => 'swa-dashboard',
				'capability_type'     => 'post',
				'hierarchical'        => false,
				'supports'            => array( 'title' ),
				'has_archive'         => false,
				'rewrite'             => false,
				'exclude_from_search' => true,
			)
		);
	}

	/**
	 * Add meta boxes to seo_site edit screen.
	 */
	public static function add_meta_boxes(): void {
		add_meta_box(
			'swa_site_config',
			__( 'Cấu hình kết nối GA4 & Search Console', 'seo-web-analytics' ),
			array( __CLASS__, 'render_config_metabox' ),
			self::POST_TYPE,
			'normal',
			'high'
		);

		add_meta_box(
			'swa_site_urls',
			__( 'Danh sách URL cần theo dõi (Bulk Input)', 'seo-web-analytics' ),
			array( __CLASS__, 'render_urls_metabox' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render GA4 / GSC configuration meta box.
	 */
	public static function render_config_metabox( WP_Post $post ): void {
		wp_nonce_field( 'swa_save_site_meta', 'swa_site_nonce' );

		$domain_url     = get_post_meta( $post->ID, '_swa_domain_url', true );
		$ga4_property   = get_post_meta( $post->ID, '_swa_ga4_property_id', true );
		$gsc_site_url   = get_post_meta( $post->ID, '_swa_gsc_site_url', true );
		$brand_keywords = get_post_meta( $post->ID, '_swa_brand_keywords', true );
		$custom_json    = get_post_meta( $post->ID, '_swa_service_account_json', true );
		$last_synced    = get_post_meta( $post->ID, '_swa_last_synced_at', true );
		?>
		<table class="form-table">
			<tr>
				<th><label for="swa_domain_url"><?php esc_html_e( 'Domain URL gốc', 'seo-web-analytics' ); ?></label></th>
				<td>
					<input type="url" id="swa_domain_url" name="swa_domain_url" class="regular-text"
						value="<?php echo esc_attr( $domain_url ); ?>"
						placeholder="https://phuquocislandtour.com" />
					<p class="description"><?php esc_html_e( 'Dùng làm domain mặc định nếu bạn nhập đường dẫn tương đối (ví dụ: /tours/4-island-tour).', 'seo-web-analytics' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="swa_ga4_property_id"><?php esc_html_e( 'GA4 Property ID', 'seo-web-analytics' ); ?></label></th>
				<td>
					<input type="text" id="swa_ga4_property_id" name="swa_ga4_property_id" class="regular-text"
						value="<?php echo esc_attr( $ga4_property ); ?>"
						placeholder="123456789" />
					<p class="description"><?php esc_html_e( 'Chỉ nhập dãy số Property ID trong Google Analytics 4 (Admin → Property Settings).', 'seo-web-analytics' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="swa_gsc_site_url"><?php esc_html_e( 'GSC Site URL', 'seo-web-analytics' ); ?></label></th>
				<td>
					<input type="text" id="swa_gsc_site_url" name="swa_gsc_site_url" class="regular-text"
						value="<?php echo esc_attr( $gsc_site_url ); ?>"
						placeholder="https://phuquocislandtour.com/ hoặc sc-domain:phuquocislandtour.com" />
					<p class="description"><?php esc_html_e( 'Nhập chính xác Site URL đã xác minh trong Google Search Console (URL-prefix hoặc sc-domain:...).', 'seo-web-analytics' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="swa_brand_keywords"><?php esc_html_e( 'Từ khóa Brand (Navigational)', 'seo-web-analytics' ); ?></label></th>
				<td>
					<input type="text" id="swa_brand_keywords" name="swa_brand_keywords" class="regular-text"
						value="<?php echo esc_attr( $brand_keywords ); ?>"
						placeholder="phu quoc island tour, vm travel" />
					<p class="description"><?php esc_html_e( 'Các từ khóa thương hiệu cách nhau bởi dấu phẩy để phân loại Search Intent Navigational (hệ thống cũng tự nhận diện từ tên Domain).', 'seo-web-analytics' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="swa_service_account_json"><?php esc_html_e( 'Service Account JSON (Tuỳ chọn riêng)', 'seo-web-analytics' ); ?></label></th>
				<td>
					<textarea id="swa_service_account_json" name="swa_service_account_json" rows="4" class="large-text code"
						placeholder="<?php esc_attr_e( 'Để trống nếu dùng chung Service Account JSON ở trang Settings...', 'seo-web-analytics' ); ?>"><?php echo esc_textarea( $custom_json ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Chỉ điền nếu domain này sử dụng một Google Service Account khác với key mặc định.', 'seo-web-analytics' ); ?></p>
				</td>
			</tr>
			<?php if ( $last_synced ) : ?>
			<tr>
				<th><?php esc_html_e( 'Lần đồng bộ gần nhất', 'seo-web-analytics' ); ?></th>
				<td><code><?php echo esc_html( $last_synced ); ?></code></td>
			</tr>
			<?php endif; ?>
		</table>
		<?php
	}

	/**
	 * Render Bulk URLs textarea meta box.
	 */
	public static function render_urls_metabox( WP_Post $post ): void {
		$links = SWA_DB::get_site_links( $post->ID );
		$lines = array();
		foreach ( $links as $link ) {
			$lines[] = $link->url;
		}
		$bulk_text = implode( "\n", $lines );
		?>
		<p>
			<label for="swa_bulk_urls"><strong><?php esc_html_e( 'Nhập nhiều URL (mỗi dòng 1 link):', 'seo-web-analytics' ); ?></strong></label>
		</p>
		<textarea id="swa_bulk_urls" name="swa_bulk_urls" rows="12" class="large-text code"
			placeholder="https://phuquocislandtour.com/&#10;https://phuquocislandtour.com/tours/4-island-tour/&#10;/car-rental/"><?php echo esc_textarea( $bulk_text ); ?></textarea>
		<p class="description">
			<?php
			printf(
				/* translators: %d: number of active tracked URLs */
				esc_html__( 'Hiện đang theo dõi %d URL hợp lệ. Hệ thống tự động chuẩn hoá URL, loại bỏ trùng lặp và đồng bộ vào bảng dữ liệu riêng khi bạn nhấn Lưu / Cập nhật.', 'seo-web-analytics' ),
				count( $links )
			);
			?>
		</p>
		<?php
	}

	/**
	 * Save CPT meta and sync bulk URLs to custom table.
	 */
	public static function save_meta( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['swa_site_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['swa_site_nonce'] ) ), 'swa_save_site_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$domain_url     = isset( $_POST['swa_domain_url'] ) ? esc_url_raw( wp_unslash( $_POST['swa_domain_url'] ) ) : '';
		$ga4_property   = isset( $_POST['swa_ga4_property_id'] ) ? preg_replace( '/[^0-9]/', '', sanitize_text_field( wp_unslash( $_POST['swa_ga4_property_id'] ) ) ) : '';
		$gsc_site_url   = isset( $_POST['swa_gsc_site_url'] ) ? sanitize_text_field( wp_unslash( $_POST['swa_gsc_site_url'] ) ) : '';
		$brand_keywords = isset( $_POST['swa_brand_keywords'] ) ? sanitize_text_field( wp_unslash( $_POST['swa_brand_keywords'] ) ) : '';
		$custom_json    = isset( $_POST['swa_service_account_json'] ) ? trim( wp_unslash( $_POST['swa_service_account_json'] ) ) : '';

		update_post_meta( $post_id, '_swa_domain_url', $domain_url );
		update_post_meta( $post_id, '_swa_ga4_property_id', $ga4_property );
		update_post_meta( $post_id, '_swa_gsc_site_url', $gsc_site_url );
		update_post_meta( $post_id, '_swa_brand_keywords', $brand_keywords );
		update_post_meta( $post_id, '_swa_service_account_json', $custom_json );

		if ( isset( $_POST['swa_bulk_urls'] ) ) {
			$raw_text = wp_unslash( $_POST['swa_bulk_urls'] );
			$lines    = preg_split( '/\r\n|\r|\n/', $raw_text );
			SWA_DB::sync_site_links( $post_id, is_array( $lines ) ? $lines : array(), $domain_url );
		}
	}

	/**
	 * Delete custom table rows when a site post is permanently deleted.
	 */
	public static function cleanup_site_data( int $post_id ): void {
		if ( get_post_type( $post_id ) !== self::POST_TYPE ) {
			return;
		}
		global $wpdb;
		$wpdb->delete( SWA_DB::links_table(), array( 'site_id' => $post_id ), array( '%d' ) );
		$wpdb->delete( SWA_DB::metrics_table(), array( 'site_id' => $post_id ), array( '%d' ) );
		$wpdb->delete( SWA_DB::queries_table(), array( 'site_id' => $post_id ), array( '%d' ) );
	}

	/**
	 * Customize admin columns for seo_site list table.
	 */
	public static function columns( array $columns ): array {
		return array(
			'cb'          => $columns['cb'],
			'title'       => __( 'Website / Project', 'seo-web-analytics' ),
			'ga4_id'      => __( 'GA4 Property ID', 'seo-web-analytics' ),
			'gsc_url'     => __( 'GSC Site URL', 'seo-web-analytics' ),
			'links_count' => __( 'Tracked URLs', 'seo-web-analytics' ),
			'last_sync'   => __( 'Last Synced', 'seo-web-analytics' ),
			'date'        => $columns['date'],
		);
	}

	/**
	 * Render custom column content.
	 */
	public static function column_content( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'ga4_id':
				$val = get_post_meta( $post_id, '_swa_ga4_property_id', true );
				echo $val ? '<code>' . esc_html( $val ) . '</code>' : '—';
				break;
			case 'gsc_url':
				$val = get_post_meta( $post_id, '_swa_gsc_site_url', true );
				echo $val ? '<code>' . esc_html( $val ) . '</code>' : '—';
				break;
			case 'links_count':
				$links = SWA_DB::get_site_links( $post_id );
				echo '<strong>' . count( $links ) . '</strong> URLs';
				break;
			case 'last_sync':
				$val = get_post_meta( $post_id, '_swa_last_synced_at', true );
				echo $val ? esc_html( $val ) : esc_html__( 'Chưa sync', 'seo-web-analytics' );
				break;
		}
	}
}
