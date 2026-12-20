<?php
if (!defined('ABSPATH')) exit;

/** Customer-facing, cache-only display of verified Telegram stock snapshots. */
class MBQ_Stock_Display {
    const REST_NAMESPACE = 'mbq/v1';
    const SWEEP_HOOK = 'mbq_stock_display_sweep';
    const CONTINUE_HOOK = 'mbq_stock_display_continue';
    const REFRESH_HOOK = 'mbq_stock_display_refresh';
    const ACTION_GROUP = 'mbq-stock-display';
    const SWEEP_SECONDS = 60;
    const CACHE_SECONDS = 60;
    const BATCH_SIZE = 20;
    const DISPLAY_BATCH_VERSION = 1;

    public static function init() {
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
        add_action('woocommerce_before_single_variation', [__CLASS__, 'render_variable_slot'], 5);
        add_action('woocommerce_before_add_to_cart_form', [__CLASS__, 'render_simple_slot'], 5);
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_assets'], 30);
        add_action(self::SWEEP_HOOK, [__CLASS__, 'schedule_linked_products']);
        add_action(self::CONTINUE_HOOK, [__CLASS__, 'schedule_linked_products'], 10, 1);
        add_action(self::REFRESH_HOOK, [__CLASS__, 'refresh_bot_product'], 10, 1);
        add_filter('mbq_stock_display_batch_generations', [__CLASS__, 'capture_batch_generations'], 10, 2);
        add_action('mbq_stock_display_batch_verified', [__CLASS__, 'consume_verified_batches'], 10, 2);
        add_filter('cron_schedules', [__CLASS__, 'add_cron_schedule']);
        add_action('init', [__CLASS__, 'schedule_sweep'], 20);
    }

    /** Schedule after Action Scheduler has initialized its functions. */
    public static function schedule_sweep() {
        if (self::shared_sync_enabled()) {
            self::clear_legacy_sweep_schedules();
            return;
        }
        if (!self::background_enabled()) {
            return;
        }

        if (function_exists('as_schedule_recurring_action')) {
            if (!function_exists('as_has_scheduled_action') || !as_has_scheduled_action(self::SWEEP_HOOK, [], self::ACTION_GROUP)) {
                as_schedule_recurring_action(time() + self::SWEEP_SECONDS, self::SWEEP_SECONDS, self::SWEEP_HOOK, [], self::ACTION_GROUP, true);
            }
        } elseif (!wp_next_scheduled(self::SWEEP_HOOK)) {
            wp_schedule_event(time() + self::SWEEP_SECONDS, 'mbq_stock_minute', self::SWEEP_HOOK);
        }
    }

    /** Remove this feature's recurring and queued refresh work on deactivation. */
    public static function deactivate() {
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions(self::SWEEP_HOOK, null, self::ACTION_GROUP);
            as_unschedule_all_actions(self::CONTINUE_HOOK, null, self::ACTION_GROUP);
            as_unschedule_all_actions(self::REFRESH_HOOK, null, self::ACTION_GROUP);
        }

        $crons = _get_cron_array();
        foreach ((array) $crons as $timestamp => $hooks) {
            foreach ([self::SWEEP_HOOK, self::CONTINUE_HOOK, self::REFRESH_HOOK] as $hook) {
                if (empty($hooks[$hook])) {
                    continue;
                }
                foreach ($hooks[$hook] as $event) {
                    wp_unschedule_event((int) $timestamp, $hook, $event['args'] ?? []);
                }
            }
        }
    }

    /** Remove only redundant discovery sweeps; per-Bot refresh hooks are retained. */
    private static function clear_legacy_sweep_schedules() {
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions(self::SWEEP_HOOK, null, self::ACTION_GROUP);
            as_unschedule_all_actions(self::CONTINUE_HOOK, null, self::ACTION_GROUP);
        }
        $crons = _get_cron_array();
        foreach ((array) $crons as $timestamp => $hooks) {
            foreach ([self::SWEEP_HOOK, self::CONTINUE_HOOK] as $hook) {
                foreach (($hooks[$hook] ?? []) as $event) {
                    wp_unschedule_event((int) $timestamp, $hook, $event['args'] ?? []);
                }
            }
        }
    }

    private static function shared_sync_enabled() {
        if (!class_exists('MBQ_Stock_Sync') || !defined('MBQ_Stock_Sync::DISPLAY_BATCH_VERSION')
            || MBQ_Stock_Sync::DISPLAY_BATCH_VERSION < self::DISPLAY_BATCH_VERSION
            || !has_action(MBQ_Stock_Sync::HOOK, ['MBQ_Stock_Sync', 'run'])
            || !wp_next_scheduled(MBQ_Stock_Sync::HOOK)) {
            return false;
        }
        $default = !(function_exists('wp_get_environment_type') && wp_get_environment_type() === 'local');
        return (bool) apply_filters('mbq_stock_sync_enabled', $default)
            && (bool) apply_filters('mbq_stock_display_use_shared_sync', $default);
    }

    /** Snapshot every Bot ID's generation before stock sync begins any HTTP batch. */
    public static function capture_batch_generations($generations, $bot_ids) {
        if (!self::shared_sync_enabled()) {
            return $generations;
        }
        global $wpdb;
        $generations = is_array($generations) ? $generations : [];
        $bot_ids = array_values(array_unique(array_filter(array_map('absint', (array) $bot_ids))));
        if (!$bot_ids) {
            return $generations;
        }
        $keys = array_map([__CLASS__, 'generation_key'], $bot_ids);
        $placeholders = implode(',', array_fill(0, count($keys), '%s'));
        $rows = $wpdb->get_results(
            $wpdb->prepare("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN ({$placeholders})", ...$keys),
            ARRAY_A
        );
        $values = [];
        foreach ((array) $rows as $row) {
            $values[(string) $row['option_name']] = (string) $row['option_value'];
        }
        foreach ($bot_ids as $bot_id) {
            $generations[$bot_id] = $values[self::generation_key($bot_id)] ?? '';
        }
        return $generations;
    }

    /** Best-effort cache writes after the stock-status worker validated every API batch. */
    public static function consume_verified_batches($batches, $generations) {
        if (!self::shared_sync_enabled() || !class_exists('MBQ_Stock_Sync')
            || !is_array($batches) || !is_array($generations)) {
            return;
        }
        $validated_batches = [];
        foreach ($batches as $batch) {
            if (!is_array($batch) || !is_array($batch['ids'] ?? null) || !$batch['ids']
                || !is_array($batch['response'] ?? null)
                || MBQ_Stock_Sync::validate_snapshot($batch['response'], $batch['ids']) === null) {
                return;
            }
            $validated_batches[] = $batch;
        }
        $client = new MBQ_API_Client();
        foreach ($validated_batches as $batch) {
            $rows = [];
            foreach ($batch['response']['products'] as $row) {
                if (is_array($row) && isset($row['product_id']) && is_int($row['product_id'])) {
                    $rows[$row['product_id']] = $row;
                }
            }
            foreach ($batch['ids'] as $raw_id) {
                $bot_id = absint($raw_id);
                if (!$bot_id || !array_key_exists($bot_id, $generations) || !isset($rows[$bot_id])) {
                    continue;
                }
                $one_row = [
                    'complete' => true,
                    'products' => [$rows[$bot_id]],
                ];
                foreach (['_mbq_received_at', '_mbq_response_age', '_mbq_server_time'] as $metadata_key) {
                    if (array_key_exists($metadata_key, $batch['response'])) {
                        $one_row[$metadata_key] = $batch['response'][$metadata_key];
                    }
                }
                try {
                    $snapshot = $client->parse_product_stock_snapshot($one_row, $bot_id);
                    self::persist_verified_snapshot($bot_id, (string) $generations[$bot_id], $snapshot);
                } catch (Throwable $error) {
                    // Display cache failures never block the availability sync.
                    continue;
                }
            }
        }
    }

    private static function persist_verified_snapshot($bot_id, $generation, $snapshot) {
        if (!self::is_writable_snapshot($snapshot, time())
            || !self::bot_id_is_published_and_linked($bot_id)) {
            return;
        }
        global $wpdb;
        $lock_name = self::bot_lock_name($bot_id);
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock_name)) !== '1') {
            return;
        }
        try {
            if (self::current_generation($bot_id) !== $generation) {
                return;
            }
            $existing = self::read_snapshot($bot_id);
            if ($existing && self::snapshot_status($existing) !== 'unknown'
                && $existing['checked_at'] > $snapshot['checked_at']) {
                return;
            }
            self::delete_backoff_if_current($bot_id, $generation, $lock_name);
            $now = time();
            self::write_snapshot_if_current(
                $bot_id,
                $generation,
                $lock_name,
                $snapshot['quantity'],
                $snapshot['checked_at'],
                min($snapshot['expires_at'], $now + self::CACHE_SECONDS),
                self::sanitize_snapshot_status($snapshot['stock_status'] ?? 'unknown')
            );
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
        }
    }

    public static function add_cron_schedule($schedules) {
        $schedules['mbq_stock_minute'] = [
            'interval' => self::SWEEP_SECONDS,
            'display' => __('Every minute (MBQ stock refresh)', 'mbq-store'),
        ];
        return $schedules;
    }

    public static function register_routes() {
        register_rest_route(self::REST_NAMESPACE, '/stock-display', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'rest_stock_snapshot'],
            'permission_callback' => '__return_true',
            'args' => [
                'product_id' => ['required' => true, 'sanitize_callback' => 'absint'],
                'variation_id' => ['required' => false, 'sanitize_callback' => 'absint'],
            ],
        ]);
    }

    /** Read a mapped snapshot; LocalWP may warm it through the bounded status reader. */
    public static function rest_stock_snapshot(WP_REST_Request $request) {
        $product_id = absint($request->get_param('product_id'));
        $variation_id = absint($request->get_param('variation_id'));
        $target_id = $variation_id ?: $product_id;

        if (!$product_id || get_post_type($product_id) !== 'product' || get_post_status($product_id) !== 'publish') {
            return new WP_Error('mbq_stock_product_missing', 'Product not found.', ['status' => 404]);
        }
        if ($variation_id) {
            if (
                get_post_type($variation_id) !== 'product_variation'
                || get_post_status($variation_id) !== 'publish'
                || (int) wp_get_post_parent_id($variation_id) !== $product_id
            ) {
                return new WP_Error('mbq_stock_variation_invalid', 'Variation not found.', ['status' => 404]);
            }
        }

        $bot_id = self::mapped_bot_id($target_id);
        $raw_snapshot = $bot_id ? get_option(self::option_key($bot_id), null) : null;
        $snapshot = $bot_id ? self::read_snapshot($bot_id) : null;
        // LocalWP commonly disables cron. Warm the same cache through the
        // existing read-only status API, under the same per-bot lock/backoff.
        // A 4s upstream bound and global budget prevent public cache misses
        // from creating an unbounded source workload. No jobs are enqueued.
        if (!$snapshot && $bot_id && function_exists('wp_get_environment_type') && wp_get_environment_type() === 'local'
            && apply_filters('mbq_stock_local_readthrough', true)) {
            self::refresh_bot_product($bot_id, true);
            $snapshot = self::read_snapshot($bot_id);
        }
        if (!$snapshot) {
            $payload = ['quantity' => null, 'stock_status' => 'unknown', 'checked_at' => null, 'expires_at' => time() + 20];
            if ($bot_id && self::shared_sync_enabled() && !self::backoff_active($bot_id)
                && ($raw_snapshot === null || self::raw_snapshot_expired_and_authoritative($raw_snapshot))) {
                $payload['retry_after'] = 5;
            }
        } else {
            $payload = [
                'quantity' => $snapshot['quantity'],
                'stock_status' => self::snapshot_status($snapshot),
                'checked_at' => $snapshot['checked_at'],
                'expires_at' => $snapshot['expires_at'],
            ];
        }

        // Use the same PHP clock as cached expiry; CDN Date and customer
        // device clocks can both differ from the origin's clock.
        $payload['server_time'] = time();
        $response = new WP_REST_Response($payload, 200);
        $response->header('Cache-Control', 'no-store, private, max-age=0');
        $response->header('X-Content-Type-Options', 'nosniff');
        return $response;
    }

    public static function render_variable_slot() {
        global $product;
        if (!$product instanceof WC_Product || !$product->is_type('variable')) {
            return;
        }
        // Do not emit a slot if no child variation has a Bot Product ID.
        foreach ($product->get_children() as $variation_id) {
            if (self::mapped_bot_id($variation_id)) {
                self::render_slot($product->get_id(), true);
                return;
            }
        }
    }

    public static function render_simple_slot() {
        global $product;
        if (!$product instanceof WC_Product || $product->is_type('variable')) {
            return;
        }
        if (self::mapped_bot_id($product->get_id())) {
            self::render_slot($product->get_id(), false);
        }
    }

    private static function render_slot($product_id, $variable) {
        printf(
            '<p class="mbq-stock-display" data-product-id="%1$d" data-variable="%2$s" role="status" aria-live="polite" aria-atomic="true" hidden></p>',
            absint($product_id),
            $variable ? 'true' : 'false'
        );
    }

    public static function enqueue_assets() {
        if (!function_exists('is_product') || !is_product()) {
            return;
        }
        wp_enqueue_style(
            'mbq-stock-display',
            MBQ_STORE_URL . 'assets/css/mbq-stock-display.css',
            [],
            mbq_store_asset_version('assets/css/mbq-stock-display.css')
        );
        wp_enqueue_script(
            'mbq-stock-display',
            MBQ_STORE_URL . 'assets/js/mbq-stock-display.js',
            ['jquery', 'wc-add-to-cart-variation'],
            mbq_store_asset_version('assets/js/mbq-stock-display.js'),
            true
        );
        wp_localize_script('mbq-stock-display', 'mbqStockDisplay', [
            'endpoint' => esc_url_raw(rest_url(self::REST_NAMESPACE . '/stock-display')),
            'lowThreshold' => max(1, absint(get_option('mbq_stock_low_threshold', 5))),
            'outOfStockText' => class_exists('MBQ_WC_Hooks')
                ? wp_strip_all_tags(MBQ_WC_Hooks::stock_out_of_stock_text())
                : sanitize_text_field(get_option('mbq_stock_out_of_stock_text', 'Sản phẩm tạm hết hàng.')),
            'updatingText' => __('Đang cập nhật tồn kho', 'mbq-store'),
            'unknownText' => __('Chưa có số lượng tồn kho', 'mbq-store'),
            'readyText' => __('Sẵn sàng giao ngay', 'mbq-store'),
        ]);
    }

    /** Schedule unique, per-bot refreshes from published product/variation links. */
    public static function schedule_linked_products($requested_cursor = null) {
        if (self::shared_sync_enabled()) {
            self::clear_legacy_sweep_schedules();
            return;
        }
        global $wpdb;
        $cursor = $requested_cursor === null
            ? absint(get_option('mbq_stock_display_sweep_cursor', 0))
            : absint($requested_cursor);
        $rows = $wpdb->get_results(
            $wpdb->prepare("SELECT DISTINCT pm.meta_value AS bot_id
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = '_mbq_bot_product_id'
               AND pm.meta_value REGEXP '^[1-9][0-9]*$'
               AND CAST(pm.meta_value AS UNSIGNED) > %d
               AND p.post_status = 'publish'
               AND (p.post_type = 'product' OR (
                    p.post_type = 'product_variation'
                    AND EXISTS (SELECT 1 FROM {$wpdb->posts} parent
                                WHERE parent.ID = p.post_parent
                                  AND parent.post_type = 'product'
                                  AND parent.post_status = 'publish')
               ))
             ORDER BY CAST(pm.meta_value AS UNSIGNED) ASC
             LIMIT %d",
                $cursor,
                self::BATCH_SIZE + 1
            ),
            ARRAY_A
        );
        $rows = (array) $rows;
        $has_more = count($rows) > self::BATCH_SIZE;
        if ($has_more) {
            $rows = array_slice($rows, 0, self::BATCH_SIZE);
        }
        $last_bot_id = 0;
        foreach ($rows as $row) {
            $bot_id = absint($row['bot_id'] ?? 0);
            if ($bot_id) {
                $last_bot_id = max($last_bot_id, $bot_id);
                self::queue_refresh($bot_id);
            }
        }
        update_option('mbq_stock_display_sweep_cursor', $has_more ? $last_bot_id : 0, false);
        if ($has_more && $last_bot_id) {
            $args = [$last_bot_id];
            if (function_exists('as_schedule_single_action')) {
                as_schedule_single_action(time() + 1, self::CONTINUE_HOOK, $args, self::ACTION_GROUP, true);
            } elseif (!wp_next_scheduled(self::CONTINUE_HOOK, $args)) {
                wp_schedule_single_event(time() + 1, self::CONTINUE_HOOK, $args);
            }
        }
    }

    private static function queue_refresh($bot_id) {
        $bot_id = absint($bot_id);
        if (!$bot_id || !self::background_enabled()) {
            return false;
        }
        if (!self::bot_id_is_published_and_linked($bot_id) || self::snapshot_is_fresh($bot_id) || self::backoff_active($bot_id)) {
            return false;
        }
        if (function_exists('as_enqueue_async_action')) {
            return as_enqueue_async_action(self::REFRESH_HOOK, [$bot_id], self::ACTION_GROUP, true);
        }
        $args = [$bot_id];
        if (!wp_next_scheduled(self::REFRESH_HOOK, $args)) {
            return wp_schedule_single_event(time() + 1, self::REFRESH_HOOK, $args);
        }
        return false;
    }

    /** Refresh one linked bot product from the authenticated server-side API. */
    public static function refresh_bot_product($bot_id, $local_read_through = false) {
        $bot_id = absint($bot_id);
        $local_read_through = $local_read_through === true && function_exists('wp_get_environment_type') && wp_get_environment_type() === 'local';
        if (!$bot_id || (!self::background_enabled() && !$local_read_through) || !self::bot_id_is_published_and_linked($bot_id)
            || self::snapshot_is_fresh($bot_id) || self::backoff_active($bot_id)) {
            return;
        }

        global $wpdb;
        $lock_name = self::bot_lock_name($bot_id);
        $locked = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock_name));
        if ((string) $locked !== '1') {
            return;
        }

        $generation = self::current_generation($bot_id);
        try {
            if ($local_read_through && (!class_exists('MBQ_Rate_Limit') || !MBQ_Rate_Limit::hit('stock_display_readthrough', 30, 60, 'global'))) {
                return;
            }
            $snapshot = (new MBQ_API_Client())->get_product_stock_snapshot($bot_id);
            $now = time();
            $stock_status = self::sanitize_snapshot_status($snapshot['stock_status'] ?? 'unknown');
            $valid = self::is_writable_snapshot($snapshot, $now);

            if (!$valid) {
                self::record_refresh_failure($bot_id, $generation, $lock_name);
                self::write_snapshot_if_current($bot_id, $generation, $lock_name, null, $now, $now + self::CACHE_SECONDS, 'unknown');
                return;
            }

            self::delete_backoff_if_current($bot_id, $generation, $lock_name);
            $expires = min($snapshot['expires_at'], $now + self::CACHE_SECONDS);
            self::write_snapshot_if_current($bot_id, $generation, $lock_name, $snapshot['quantity'], $snapshot['checked_at'], $expires, $stock_status);
        } catch (Throwable $error) {
            self::record_refresh_failure($bot_id, $generation, $lock_name);
            self::write_snapshot_if_current($bot_id, $generation, $lock_name, null, time(), time() + self::CACHE_SECONDS, 'unknown');
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
        }
    }

    private static function bot_lock_name($bot_id) {
        global $wpdb;
        return 'mbq_stock_display_' . substr(hash('sha256', DB_NAME . '|' . $wpdb->prefix . '|' . absint($bot_id)), 0, 40);
    }

    private static function is_writable_snapshot($snapshot, $now) {
        if (!is_array($snapshot)) {
            return false;
        }
        $status = self::sanitize_snapshot_status($snapshot['stock_status'] ?? 'unknown');
        $quantity_valid = is_int($snapshot['quantity'] ?? null) && $snapshot['quantity'] >= 0;
        $authoritative_out_of_stock = array_key_exists('quantity', $snapshot)
            && $snapshot['quantity'] === null
            && $status === 'outofstock';
        return ($quantity_valid || $authoritative_out_of_stock)
            && is_int($snapshot['checked_at'] ?? null)
            && is_int($snapshot['expires_at'] ?? null)
            && $snapshot['checked_at'] > 0
            && $snapshot['checked_at'] <= $now + 5
            && $snapshot['expires_at'] > $now
            && $snapshot['expires_at'] > $snapshot['checked_at']
            && ($snapshot['expires_at'] - $snapshot['checked_at']) <= 300;
    }

    private static function write_snapshot_if_current($bot_id, $generation, $lock_name, $quantity, $checked_at, $expires_at, $stock_status = 'unknown') {
        global $wpdb;
        if (!self::owns_lock($lock_name) || self::current_generation($bot_id) !== (string) $generation) {
            return;
        }
        $key = self::option_key($bot_id);
        $value = [
            'bot_id' => (int) $bot_id,
            'generation' => (string) $generation,
            'quantity' => is_int($quantity) && $quantity >= 0 ? $quantity : null,
            'stock_status' => self::sanitize_snapshot_status($stock_status),
            'checked_at' => (int) $checked_at,
            'expires_at' => (int) $expires_at,
        ];
        // Guard the write in the same SQL statement as the connection-scoped
        // lock check. If wpdb reconnects and retries this query, the new
        // connection cannot persist a result after losing the advisory lock.
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->options} (option_name, option_value, autoload)
             SELECT %s, %s, 'off' FROM (SELECT 1) AS seed
             LEFT JOIN {$wpdb->options} AS generations ON generations.option_name = %s
             WHERE IS_USED_LOCK(%s) = CONNECTION_ID()
               AND COALESCE(generations.option_value, '') = %s
             ON DUPLICATE KEY UPDATE option_value = VALUES(option_value), autoload = 'off'",
            $key,
            maybe_serialize($value),
            self::generation_key($bot_id),
            $lock_name,
            (string) $generation
        ));
        wp_cache_delete($key, 'options');
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete('notoptions', 'options');
        // Close the race where invalidation happens between the first check
        // and this write. A newer generation always wins over an old reply.
        if (!self::owns_lock($lock_name)) {
            return;
        }
        if (self::current_generation($bot_id) !== (string) $generation) {
            delete_option($key);
            delete_transient('mbq_stock_' . absint($bot_id));
        }
    }

    /** Confirm this worker still owns its connection-scoped MySQL advisory lock. */
    private static function owns_lock($lock_name) {
        global $wpdb;
        return (string) $wpdb->get_var($wpdb->prepare(
            'SELECT IF(IS_USED_LOCK(%s) = CONNECTION_ID(), 1, 0)',
            $lock_name
        )) === '1';
    }

    /** Clear display and checkout caches after bot stock has changed. */
    public static function invalidate($bot_id) {
        $bot_id = absint($bot_id);
        if (!$bot_id) {
            return;
        }
        update_option(self::generation_key($bot_id), wp_generate_uuid4(), false);
        delete_option(self::option_key($bot_id));
        delete_option(self::backoff_key($bot_id));
        delete_transient('mbq_stock_' . $bot_id);
        self::queue_refresh($bot_id);
    }

    private static function generation_key($bot_id) {
        return 'mbq_display_stock_gen_' . absint($bot_id);
    }

    /** Read directly from the options table so long-running workers bypass stale object-cache values. */
    private static function current_generation($bot_id) {
        global $wpdb;
        $value = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
            self::generation_key($bot_id)
        ));
        return is_string($value) ? $value : '';
    }

    private static function background_enabled() {
        $enabled = !(function_exists('wp_get_environment_type') && wp_get_environment_type() === 'local');
        return (bool) apply_filters('mbq_stock_background_enabled', $enabled);
    }

    private static function read_snapshot($bot_id) {
        $value = get_option(self::option_key($bot_id), null);
        $now = time();
        if (
            !is_array($value)
            || (int) ($value['bot_id'] ?? 0) !== (int) $bot_id
            || !array_key_exists('generation', $value)
            || (string) $value['generation'] !== self::current_generation($bot_id)
            || (!is_null($value['quantity'] ?? null) && (!is_int($value['quantity']) || $value['quantity'] < 0))
            || (array_key_exists('stock_status', $value) && self::sanitize_snapshot_status($value['stock_status']) !== $value['stock_status'])
            || !is_int($value['checked_at'] ?? null)
            || !is_int($value['expires_at'] ?? null)
            || $value['checked_at'] > $now + 5
            || $value['expires_at'] <= $now
            || $value['expires_at'] <= $value['checked_at']
        ) {
            return null;
        }
        return $value;
    }

    private static function sanitize_snapshot_status($status) {
        return in_array($status, ['instock', 'outofstock', 'unknown'], true) ? $status : 'unknown';
    }

    /** Old quantity snapshots remain readable with a status inferred from their verified count. */
    private static function snapshot_status($snapshot) {
        if (!array_key_exists('stock_status', $snapshot)) {
            if (is_int($snapshot['quantity'] ?? null) && $snapshot['quantity'] >= 0) {
                return $snapshot['quantity'] === 0 ? 'outofstock' : 'instock';
            }
            return 'unknown';
        }
        return self::sanitize_snapshot_status($snapshot['stock_status'] ?? 'unknown');
    }

    private static function raw_snapshot_expired_and_authoritative($snapshot) {
        if (!is_array($snapshot) || !is_int($snapshot['expires_at'] ?? null) || $snapshot['expires_at'] > time()) {
            return false;
        }
        $status = self::snapshot_status($snapshot);
        $has_verified_quantity = is_int($snapshot['quantity'] ?? null) && $snapshot['quantity'] >= 0;
        $has_verified_out_status = array_key_exists('quantity', $snapshot)
            && $snapshot['quantity'] === null
            && $status === 'outofstock';
        return ($has_verified_quantity || $has_verified_out_status) && $status !== 'unknown';
    }

    private static function option_key($bot_id) {
        return 'mbq_display_stock_' . absint($bot_id);
    }

    private static function backoff_key($bot_id) {
        return 'mbq_display_stock_retry_' . absint($bot_id);
    }

    private static function snapshot_is_fresh($bot_id) {
        $snapshot = self::read_snapshot($bot_id);
        return $snapshot && $snapshot['expires_at'] > time() + 15;
    }

    private static function backoff_active($bot_id) {
        $retry = get_option(self::backoff_key($bot_id), []);
        return is_array($retry)
            && (string) ($retry['generation'] ?? '') === self::current_generation($bot_id)
            && absint($retry['retry_after'] ?? 0) > time();
    }

    private static function record_refresh_failure($bot_id, $generation, $lock_name) {
        $key = self::backoff_key($bot_id);
        $previous = get_option($key, []);
        $attempts = is_array($previous) && (string) ($previous['generation'] ?? '') === (string) $generation
            ? absint($previous['attempts'] ?? 0)
            : 0;
        $attempts++;
        $delay = min(300, 60 * (2 ** min(3, $attempts - 1)));
        $value = ['generation' => (string) $generation, 'attempts' => $attempts, 'retry_after' => time() + $delay];
        self::write_backoff_if_current($bot_id, $generation, $lock_name, $value);
    }

    private static function write_backoff_if_current($bot_id, $generation, $lock_name, $value) {
        global $wpdb;
        if (!self::owns_lock($lock_name) || self::current_generation($bot_id) !== (string) $generation) {
            return;
        }
        $key = self::backoff_key($bot_id);
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->options} (option_name, option_value, autoload)
             SELECT %s, %s, 'off' FROM (SELECT 1) AS seed
             LEFT JOIN {$wpdb->options} AS generations ON generations.option_name = %s
             WHERE IS_USED_LOCK(%s) = CONNECTION_ID()
               AND COALESCE(generations.option_value, '') = %s
             ON DUPLICATE KEY UPDATE option_value = VALUES(option_value), autoload = 'off'",
            $key,
            maybe_serialize($value),
            self::generation_key($bot_id),
            $lock_name,
            (string) $generation
        ));
        self::clear_option_cache($key);
    }

    private static function delete_backoff_if_current($bot_id, $generation, $lock_name) {
        global $wpdb;
        if (!self::owns_lock($lock_name) || self::current_generation($bot_id) !== (string) $generation) {
            return;
        }
        $key = self::backoff_key($bot_id);
        $wpdb->query($wpdb->prepare(
            "DELETE retries FROM {$wpdb->options} AS retries
             LEFT JOIN {$wpdb->options} AS generations ON generations.option_name = %s
             WHERE retries.option_name = %s
               AND IS_USED_LOCK(%s) = CONNECTION_ID()
               AND COALESCE(generations.option_value, '') = %s",
            self::generation_key($bot_id),
            $key,
            $lock_name,
            (string) $generation
        ));
        self::clear_option_cache($key);
    }

    private static function clear_option_cache($key) {
        wp_cache_delete($key, 'options');
        wp_cache_delete('notoptions', 'options');
    }

    private static function mapped_bot_id($post_id) {
        $raw = get_post_meta(absint($post_id), '_mbq_bot_product_id', true);
        if (!is_scalar($raw) || !preg_match('/^[1-9][0-9]*$/', (string) $raw)) {
            return 0;
        }
        return absint($raw);
    }

    private static function bot_id_is_published_and_linked($bot_id) {
        global $wpdb;
        $found = $wpdb->get_var($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
             WHERE pm.meta_key = '_mbq_bot_product_id'
               AND pm.meta_value = %s
               AND p.post_status = 'publish'
               AND (p.post_type = 'product' OR (p.post_type = 'product_variation'
                    AND EXISTS (SELECT 1 FROM {$wpdb->posts} parent
                                WHERE parent.ID = p.post_parent
                                  AND parent.post_type = 'product'
                                  AND parent.post_status = 'publish')))
             LIMIT 1",
            (string) absint($bot_id)
        ));
        return !empty($found);
    }
}
