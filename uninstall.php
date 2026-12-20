<?php
/**
 * MBQ Store — uninstall cleanup.
 *
 * Removes plugin options, plugin-created pages and transients when the
 * plugin is deleted from the WordPress Plugins screen.
 * User meta written for customers (mbq_zalo_phone / mbq_telegram_username)
 * is intentionally kept so purchased-product history remains resolvable.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

// Keep the module and recovery receipt available if safe restoration fails.
if (!defined('MBQ_STORE_DIR')) define('MBQ_STORE_DIR', __DIR__ . '/');
require_once __DIR__ . '/includes/class-mbq-wordfence-override-engine.php';
if (MBQ_Wordfence_Override_Engine::has_managed_receipts()) {
	$mbq_wf_restore = MBQ_Wordfence_Override_Engine::restore();
	if (empty($mbq_wf_restore['ok']) || !in_array($mbq_wf_restore['state'] ?? '', ['original', 'absent'], true)) {
		wp_die('Không thể khôi phục file Wordfence an toàn. Chưa gỡ MBQ Store. Kiểm tra tab Wordfence hoặc khôi phục Wordfence từ gói chính thức đúng phiên bản rồi thử lại.');
	}
}

$mbq_options = [
	'mbq_wordfence_override_enabled',
	'mbq_wordfence_override_result',
	'mbq_wordfence_override_receipt',
	'mbq_wordfence_locked_out_override_receipt',
	'mbq_wordfence_design_settings',
	'mbq_api_url',
	'mbq_api_key',
	'mbq_bot_username',
	'mbq_facebook_link',
	'mbq_turnstile_site_key',
	'mbq_show_telegram_buy_btn',
	'mbq_show_facebook_buy_btn',
	'mbq_enable_order_created_email',
	'mbq_enable_order_delivered_email',
	'mbq_popup_enabled',
	'mbq_popup_position',
	'mbq_popup_delay',
	'mbq_popup_max_width',
	'mbq_popup_icon',
	'mbq_popup_title',
	'mbq_popup_desc',
	'mbq_popup_benefits',
	'mbq_popup_content',
	'mbq_popup_btn_text',
	'mbq_popup_cta_url',
	'mbq_popup_cta_newtab',
	'mbq_popup_dismiss_duration',
	'mbq_popup_pages',
	'mbq_allow_popup_register',
	'mbq_email_order_created_subject',
	'mbq_email_order_created_body',
	'mbq_email_order_delivered_subject',
	'mbq_email_order_delivered_body',
	'mbq_delivery_page_created',
	'mbq_flush_rewrite_rules',
	// Anti-abuse hardening.
	'mbq_abuse_enabled',
	'mbq_abuse_settings',
	'mbq_abuse_stats',
	'mbq_abuse_trust_cf_ip',
	'mbq_turnstile_secret_key',
];

foreach ($mbq_options as $mbq_option) {
	delete_option($mbq_option);
}

// Remove the auto-created delivery landing page (only if it still contains our shortcode).
$mbq_delivery_page = get_page_by_path('nhan-hang');
if ($mbq_delivery_page instanceof WP_Post && false !== strpos((string) $mbq_delivery_page->post_content, '[mbq_delivery]')) {
	wp_delete_post($mbq_delivery_page->ID, true);
}

global $wpdb;
if (function_exists('wp_clear_scheduled_hook')) {
	wp_clear_scheduled_hook('mbq_poll_order_delivery_email');
	wp_clear_scheduled_hook('mbq_recover_delivery_email_jobs');
}
$wpdb->query(
	"DELETE FROM {$wpdb->options}
	 WHERE option_name LIKE '\\_transient\\_mbq\\_resend\\_%'
	    OR option_name LIKE '\\_transient\\_timeout\\_mbq\\_resend\\_%'
	    OR option_name LIKE '\\_transient\\_\\_mbq\\_delivery\\_email\\_sent\\_%'
	    OR option_name LIKE '\\_transient\\_timeout\\_\\_mbq\\_delivery\\_email\\_sent\\_%'
	    OR option_name LIKE 'mbq\\_delivery\\_email\\_pending\\_%'
	    OR option_name LIKE 'mbq\\_delivery\\_email\\_lease\\_%'
	    OR option_name = 'mbq_delivery_email_recovery_cursor'
	    OR option_name LIKE '\\_mbq\\_delivery\\_email\\_sent\\_%'
	    OR option_name LIKE '\\_transient\\_mbq\\_delivery\\_email\\_ctx\\_%'
	    OR option_name LIKE '\\_transient\\_timeout\\_mbq\\_delivery\\_email\\_ctx\\_%'
	    OR option_name LIKE '\\_transient\\_mbq\\_rl\\_%'
	    OR option_name LIKE '\\_transient\\_timeout\\_mbq\\_rl\\_%'
	    OR option_name LIKE '\\_transient\\_mbq\\_dns\\_%'
	    OR option_name LIKE '\\_transient\\_timeout\\_mbq\\_dns\\_%'
	    OR option_name LIKE '\\_transient\\_mbq\\_ts\\_%'
	    OR option_name LIKE '\\_transient\\_timeout\\_mbq\\_ts\\_%'
	    OR option_name LIKE '\\_transient\\_\\_mbq\\_verify\\_cd\\_%'
	    OR option_name LIKE '\\_transient\\_timeout\\_\\_mbq\\_verify\\_cd\\_%'"
);
