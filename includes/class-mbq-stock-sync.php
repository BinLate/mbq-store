<?php
if (!defined('ABSPATH')) exit;

/** Bot-authoritative availability; no prices, quantities or checkout writes. */
class MBQ_Stock_Sync {
    const HOOK = 'mbq_stock_sync';
    const SCHEDULE = 'mbq_stock_minute';
    const SUMMARY = 'mbq_stock_sync_summary';
    const BATCH_SIZE = 200;
    const DISPLAY_BATCH_VERSION = 1;

    public static function init() {
        add_filter('cron_schedules', [__CLASS__, 'schedules']);
        add_action('init', [__CLASS__, 'ensure_scheduled']);
        add_action(self::HOOK, [__CLASS__, 'run']);
    }

    public static function schedules($schedules) {
        $schedules[self::SCHEDULE] = ['interval' => 60, 'display' => 'MBQ stock availability'];
        return $schedules;
    }

    public static function ensure_scheduled() {
        if (self::sync_enabled() && get_option('mbq_api_key', '') !== '' && get_option('mbq_api_url', '') !== ''
            && !wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + 10, self::SCHEDULE, self::HOOK);
        }
    }

    public static function deactivate() {
        wp_clear_scheduled_hook(self::HOOK);
    }

    /** Validate EVERY requested ID before any writes. Errors never mean OOS. */
    public static function validate_snapshot($response, $ids) {
        if (!is_array($response) || !empty($response['error'])
            || ($response['complete'] ?? null) !== true
            || !isset($response['products']) || !is_array($response['products'])
            || count($response['products']) !== count($ids)) {
            return null;
        }
        $expected = array_fill_keys($ids, true);
        $states = [];
        foreach ($response['products'] as $row) {
            if (!is_array($row) || !isset($row['product_id'], $row['stock_status'])
                || !is_int($row['product_id']) || !isset($expected[$row['product_id']])
                || isset($states[$row['product_id']])
                || !in_array($row['stock_status'], ['instock', 'outofstock', 'unknown'], true)) {
                return null;
            }
            $states[$row['product_id']] = $row['stock_status'];
        }
        return $states;
    }

    /** A scoped MySQL lock covers fetch + validate + apply, with no stale overlap. */
    private static function acquire_job_lock() {
        global $wpdb;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_var')) return '';
        $name = 'mbq_stock_' . substr(md5(($wpdb->dbname ?? '') . '|' . $wpdb->prefix), 0, 16);
        return (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, 0)) === '1'
            ? $name : '';
    }

    private static function record($summary, $started) {
        $summary['time'] = time();
        $summary['duration_ms'] = (int) round((microtime(true) - $started) * 1000);
        update_option(self::SUMMARY, $summary, false);
        return $summary;
    }

    /** Only a scheduled job calls the bot, never a storefront page request. */
    public static function run() {
        $started = microtime(true);
        $summary = ['status' => 'ok', 'updated' => 0, 'unchanged' => 0,
                    'unknown' => 0, 'conflicts' => [], 'failed' => 0, 'requests' => 0];
        if (!self::sync_enabled()) {
            return self::record(array_merge($summary, ['status' => 'disabled']), $started);
        }
        if (!class_exists('WooCommerce') || !class_exists('MBQ_Price_Sync')
            || get_option('mbq_api_key', '') === '' || get_option('mbq_api_url', '') === '') {
            return self::record(array_merge($summary, ['status' => 'not_configured']), $started);
        }
        $job_lock = self::acquire_job_lock();
        if ($job_lock === '') return ['status' => 'busy'];
        try {
            $groups = [];
            $posts = get_posts([
                'post_type' => ['product', 'product_variation'], 'post_status' => 'any',
                'numberposts' => -1, 'fields' => 'ids',
                'meta_key' => '_mbq_bot_product_id', 'meta_value' => '', 'meta_compare' => '!=',
            ]);
            foreach ($posts as $post_id) {
                $bot_id = MBQ_Price_Sync::normalize_bot_id(get_post_meta($post_id, '_mbq_bot_product_id', true));
                if ($bot_id > 0) $groups[$bot_id][] = (int) $post_id;
            }
            // The existing buybox lets a variation inherit its parent's bot ID.
            // Keep that binding while letting an explicit child ID win.
            $inherited = [];
            foreach ($posts as $post_id) {
                $bot_id = MBQ_Price_Sync::normalize_bot_id(get_post_meta($post_id, '_mbq_bot_product_id', true));
                if ($bot_id <= 0) continue;
                MBQ_Price_Sync::invalidate_product_read_caches($post_id);
                $parent = wc_get_product($post_id);
                if (!$parent || !$parent->is_type('variable')) continue;
                foreach ($parent->get_children() as $child_id) {
                    if (get_post_meta($child_id, '_mbq_bot_product_id', true)) continue;
                    $groups[$bot_id][] = (int) $child_id;
                    $inherited[(int) $child_id] = (int) $post_id;
                }
            }
            foreach ($groups as &$post_ids) $post_ids = array_values(array_unique($post_ids));
            unset($post_ids);
            if (!$groups) return self::record($summary, $started);
            $states = [];
            try {
                $generations = apply_filters('mbq_stock_display_batch_generations', [], array_keys($groups));
                $generations = is_array($generations) ? $generations : [];
            } catch (Throwable $ignored) {
                $generations = [];
            }
            $verified_batches = [];
            $client = new MBQ_API_Client();
            // Fetch all batches first: a failed/partial last batch cannot cause
            // earlier batches to change availability using an incomplete run.
            foreach (array_chunk(array_keys($groups), self::BATCH_SIZE) as $ids) {
                $summary['requests']++;
                $response = $client->get_stock_snapshot($ids);
                $batch = self::validate_snapshot($response, $ids);
                if ($batch === null) {
                    return self::record(array_merge($summary, ['status' => 'invalid_snapshot']), $started);
                }
                $states += $batch;
                $verified_batches[] = ['ids' => $ids, 'response' => $response];
            }
            // Display cache is optional and must never block availability writes.
            try {
                do_action('mbq_stock_display_batch_verified', $verified_batches, $generations);
            } catch (Throwable $ignored) {
            }
            MBQ_Price_Sync::reset_purge_memory();
            $parents = [];
            foreach ($groups as $bot_id => $post_ids) {
                foreach ($post_ids as $post_id) {
                    if ($states[$bot_id] === 'unknown') { $summary['unknown']++; continue; }
                    $lock = MBQ_Price_Sync::acquire_product_lock($post_id);
                    if (empty($lock['ok'])) { $summary['failed']++; continue; }
                    $write_started = false;
                    $product = null;
                    try {
                        MBQ_Price_Sync::invalidate_product_read_caches($post_id);
                        $product = wc_get_product($post_id);
                        // Mapping may have changed while the HTTP call was in flight.
                        $mapping = get_post_meta($post_id, '_mbq_bot_product_id', true);
                        $effective_id = MBQ_Price_Sync::normalize_bot_id($mapping);
                        if ($product && !$mapping && isset($inherited[$post_id])
                            && $product->is_type('variation')
                            && (int) $product->get_parent_id() === $inherited[$post_id]) {
                            MBQ_Price_Sync::invalidate_product_read_caches($inherited[$post_id]);
                            $effective_id = MBQ_Price_Sync::normalize_bot_id(
                                get_post_meta($inherited[$post_id], '_mbq_bot_product_id', true));
                        }
                        if (!$product || $effective_id !== $bot_id) {
                            $summary['failed']++; continue;
                        }
                        if ($product->is_type('variable')) continue; // children determine parent status
                        if (!$product->is_type('simple') && !$product->is_type('variation')) {
                            self::conflict($summary, $post_id); continue;
                        }
                        // Quantity-managed/inherited stock and backorders require
                        // explicit configuration. Never silently erase that policy.
                        if ($product->get_manage_stock() || $product->get_backorders() !== 'no') {
                            self::conflict($summary, $post_id); continue;
                        }
                        if ($product->is_type('variation') && $product->get_parent_id()) {
                            $parents[(int) $product->get_parent_id()] = true;
                        }
                        if ($product->get_stock_status('edit') === $states[$bot_id]) {
                            $summary['unchanged']++; continue;
                        }
                        $product->set_stock_status($states[$bot_id]);
                        $write_started = true;
                        if (!$product->save()) throw new RuntimeException('stock_save_failed');
                        // Purge even on failed readback: a write may already be durable.
                        MBQ_Price_Sync::purge_product_cache($product);
                        MBQ_Price_Sync::invalidate_product_read_caches($post_id);
                        $fresh = wc_get_product($post_id);
                        if (!$fresh || $fresh->get_stock_status('edit') !== $states[$bot_id]) {
                            throw new RuntimeException('stock_readback_failed');
                        }
                        $summary['updated']++;
                    } catch (Throwable $e) {
                        $summary['failed']++; // Never persist exception bodies or credentials.
                        if ($write_started && $product) {
                            try { MBQ_Price_Sync::purge_product_cache($product); } catch (Throwable $ignored) {}
                        }
                    } finally {
                        MBQ_Price_Sync::release_product_lock($lock['name']);
                    }
                }
            }
            foreach (array_keys($parents) as $parent_id) {
                $lock = MBQ_Price_Sync::acquire_product_lock($parent_id);
                if (empty($lock['ok'])) { $summary['failed']++; continue; }
                try {
                    MBQ_Price_Sync::invalidate_product_read_caches($parent_id);
                    $parent = wc_get_product($parent_id);
                    if (!$parent || !$parent->is_type('variable')) { $summary['failed']++; continue; }
                    if ($parent->get_manage_stock() || $parent->get_backorders() !== 'no') {
                        self::conflict($summary, $parent_id); continue;
                    }
                    $before = $parent->get_stock_status('edit');
                    WC_Product_Variable::sync_stock_status($parent, false);
                    $expected = $parent->get_stock_status('edit');
                    if ($expected !== $before) {
                        try {
                            if (!$parent->save()) throw new RuntimeException('parent_save_failed');
                        } finally {
                            MBQ_Price_Sync::purge_product_cache($parent);
                        }
                        MBQ_Price_Sync::invalidate_product_read_caches($parent_id);
                        $fresh = wc_get_product($parent_id);
                        if (!$fresh || $fresh->get_stock_status('edit') !== $expected) {
                            throw new RuntimeException('parent_readback_failed');
                        }
                    }
                } catch (Throwable $e) {
                    $summary['failed']++;
                } finally {
                    MBQ_Price_Sync::release_product_lock($lock['name']);
                }
            }
            if ($summary['failed'] || $summary['conflicts'] || $summary['unknown']) $summary['status'] = 'partial';
            return self::record($summary, $started);
        } catch (Throwable $e) {
            return self::record(array_merge($summary, ['status' => 'failed']), $started);
        } finally {
            MBQ_Price_Sync::release_product_lock($job_lock);
        }
    }

    private static function conflict(&$summary, $post_id) {
        if (count($summary['conflicts']) < 20) $summary['conflicts'][] = $post_id;
        $summary['failed']++;
    }


    private static function sync_enabled() {
        $default = !(function_exists('wp_get_environment_type') && wp_get_environment_type() === 'local');
        return (bool) apply_filters('mbq_stock_sync_enabled', $default);
    }
}
