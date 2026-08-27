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

$mbq_options = [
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
	'mbq_popup_delay',
	'mbq_popup_icon',
	'mbq_popup_title',
	'mbq_popup_desc',
	'mbq_popup_content',
	'mbq_popup_btn_text',
	'mbq_allow_popup_register',
	'mbq_email_order_created_subject',
	'mbq_email_order_created_body',
	'mbq_email_order_delivered_subject',
	'mbq_email_order_delivered_body',
	'mbq_delivery_page_created',
	'mbq_flush_rewrite_rules',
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
$wpdb->query(
	"DELETE FROM {$wpdb->options}
	 WHERE option_name LIKE '\\_transient\\_mbq\\_resend\\_%'
	    OR option_name LIKE '\\_transient\\_timeout\\_mbq\\_resend\\_%'
	    OR option_name LIKE '\\_transient\\_\\_mbq\\_delivery\\_email\\_sent\\_%'
	    OR option_name LIKE '\\_transient\\_timeout\\_\\_mbq\\_delivery\\_email\\_sent\\_%'
	    OR option_name LIKE '\\_transient\\_mbq\\_rl\\_%'
	    OR option_name LIKE '\\_transient\\_timeout\\_mbq\\_rl\\_%'"
);