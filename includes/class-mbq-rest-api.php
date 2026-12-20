<?php
if (!defined('ABSPATH')) exit;

class MBQ_REST_API {

    /** Option lưu log lỗi webhook (tối đa 20 bản ghi, autoload = false). */
    const SYNC_ERROR_LOG = 'mbq_sync_error_log';
    const SYNC_ERROR_MAX = 20;

    /** Rate limit: 60 lần/phút cho toàn bộ webhook (không theo IP). */
    const SYNC_RL_BUCKET = 'mbq_sync_price';
    const SYNC_RL_MAX    = 60;
    const SYNC_RL_WINDOW = 60;

    /** Cờ trong request: đã ghi log "limiter không khả dụng" chưa. */
    private static $rl_unavailable_logged = false;

    public static function init() {
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
    }

    public static function register_routes() {
        register_rest_route('mbq/v1', '/sync-price', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'sync_price_callback'],
            'permission_callback' => [__CLASS__, 'check_api_key'],
        ]);

        register_rest_route('mbq/v1', '/popup-config', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'popup_config_callback'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('mbq/v1', '/nonce', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_nonce_callback'],
            'permission_callback' => '__return_true',
        ]);
    }

    public static function check_api_key(WP_REST_Request $request) {
        $api_key = get_option('mbq_api_key', '');
        if (empty($api_key)) {
            return new WP_Error('mbq_unauthorized', 'API Key chua duoc cau hinh tren website.', ['status' => 401]);
        }

        $header_key = $request->get_header('x-api-key');
        if (!hash_equals((string) $api_key, (string) $header_key)) {
            return new WP_Error('mbq_unauthorized', 'API Key khong hop le.', ['status' => 401]);
        }

        return true;
    }

    /**
     * Ghi 1 lỗi đồng bộ vào option, giữ tối đa 20 bản ghi.
     *
     * Không bao giờ ghi: API key, header request, IP khách, toàn bộ payload.
     * Chỉ ghi mã lỗi, thông điệp ngắn và bot_product_id để tra cứu.
     *
     * Lỗi lặp lại (cùng code + bot_id) trong 60 giây chỉ tăng `count` thay vì
     * thêm bản ghi mới, để webhook gọi dồn dập không đẩy log 20 dòng ra
     * ngoài cửa sổ điều tra.
     *
     * @param string $code    Mã lỗi nội bộ (vd mbq_not_found).
     * @param string $message Thông điệp ngắn, không chứa dữ liệu nhạy cảm.
     * @param int    $bot_id  Bot product ID liên quan.
     */
    private static function log_sync_error($code, $message, $bot_id = 0) {
        $log = get_option(self::SYNC_ERROR_LOG, []);
        if (!is_array($log)) {
            $log = [];
        }

        $now  = time();
        $code = substr((string) $code, 0, 64);
        $bot_id = (int) $bot_id;

        $first = isset($log[0]) && is_array($log[0]) ? $log[0] : null;
        if (
            $first
            && isset($first['code'], $first['bot_id'], $first['time'])
            && $first['code'] === $code
            && (int) $first['bot_id'] === $bot_id
            && ($now - (int) $first['time']) <= 60
        ) {
            $log[0]['time']  = $now;
            $log[0]['count'] = isset($first['count']) ? ((int) $first['count'] + 1) : 2;
            update_option(self::SYNC_ERROR_LOG, array_slice($log, 0, self::SYNC_ERROR_MAX), false);
            return;
        }

        array_unshift($log, [
            'time'   => $now,
            'code'   => $code,
            'msg'    => substr((string) $message, 0, 200),
            'bot_id' => $bot_id,
            'count'  => 1,
        ]);

        // autoload = false: không nạp vào memory mỗi request.
        update_option(self::SYNC_ERROR_LOG, array_slice($log, 0, self::SYNC_ERROR_MAX), false);
    }

    /**
     * Kiểm tra rate limit cho riêng webhook, KHÔNG bỏ qua bảo vệ khi lỗi.
     *
     * Vì sao không dùng thẳng MBQ_Rate_Limit::hit(): lớp dùng chung đó fail-open
     * (bảng lỗi → chuyển transient, và lời gọi có thể ném lỗi) để không chặn
     * các endpoint khác. Với webhook đồng bộ giá, bỏ qua giới hạn nghĩa là mở
     * cửa cho burst ghi giá — không chấp nhận được.
     *
     * Bản scoped này tái sử dụng ĐÚNG bảng counter hiện có (không thêm bảng,
     * không migration), nhưng tự thực hiện upsert nguyên tử và VERIFY kết quả
     * DB. Bất kỳ bước nào không xác nhận được (bảng thiếu, query lỗi,
     * `last_error`, readback rỗng/không phải số) đều coi là KHÔNG khả dụng và
     * trả về "fail closed" — caller phải từ chối request, không được đi tiếp.
     *
     * @return array{ok:bool,reason:string} ok=true khi được phép tiếp tục.
     */
    private static function check_sync_rate_limit() {
        global $wpdb;

        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'get_var')) {
            return self::rate_limit_unavailable('Khong co DB de dem rate limit.');
        }

        // Tái dùng bảng của MBQ_Rate_Limit. Chỉ tạo nếu thiếu (cùng schema
        // hiện có — không phải migration mới).
        if (class_exists('MBQ_Rate_Limit') && method_exists('MBQ_Rate_Limit', 'maybe_install_table')) {
            $installed = MBQ_Rate_Limit::maybe_install_table();
            if (!$installed) {
                return self::rate_limit_unavailable('Khong tao duoc bang rate limit.');
            }
        }

        $table = $wpdb->prefix . 'mbq_rate_limit';

        // Xác nhận bảng thật sự tồn tại trước khi tin kết quả counter.
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        if ($exists !== $table) {
            return self::rate_limit_unavailable('Bang rate limit khong ton tai.');
        }

        // Cùng format key với MBQ_Rate_Limit::key() để hai bên dùng chung
        // bộ đếm cho cùng bucket/shard.
        $key     = 'mbq_rl_' . md5(self::SYNC_RL_BUCKET . '|webhook');
        $now     = time();
        $expires = $now + self::SYNC_RL_WINDOW;

        $query = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (rl_key, hits, expires_at)
             VALUES (%s, 1, %d)
             ON DUPLICATE KEY UPDATE
                hits       = IF(expires_at < %d, 1, hits + 1),
                expires_at = IF(expires_at < %d, %d, expires_at)",
            $key,
            $expires,
            $now,
            $now,
            $expires
        ));

        // $wpdb->query trả false khi lỗi SQL. Không được coi là "cho phép".
        if ($query === false || !empty($wpdb->last_error)) {
            return self::rate_limit_unavailable('Upsert counter that bai.');
        }

        $hits = $wpdb->get_var($wpdb->prepare(
            "SELECT hits FROM {$table} WHERE rl_key = %s",
            $key
        ));

        if (!is_numeric($hits) || (int) $hits < 1) {
            return self::rate_limit_unavailable('Readback counter khong hop le.');
        }

        if ((int) $hits > self::SYNC_RL_MAX) {
            return ['ok' => false, 'reason' => 'limited'];
        }

        return ['ok' => true, 'reason' => 'allowed'];
    }

    /**
     * Ghi nhận limiter không khả dụng, trả fail-closed.
     *
     * Log được throttle ở mức 1 lần / 5 phút để sự cố DB không biến thành
     * hàng loạt bản ghi log (bản thân log cũng ghi DB).
     *
     * @param string $message
     * @return array{ok:bool,reason:string}
     */
    private static function rate_limit_unavailable($message) {
        if (empty(self::$rl_unavailable_logged)) {
            self::$rl_unavailable_logged = true;

            $guard = 'mbq_sync_rl_unavail_notice';
            if (function_exists('get_transient') && !get_transient($guard)) {
                self::log_sync_error('mbq_rate_limit_unavailable', $message);
                if (function_exists('set_transient')) {
                    set_transient($guard, 1, 5 * MINUTE_IN_SECONDS);
                }
            }
        }

        return ['ok' => false, 'reason' => 'unavailable'];
    }

    /**
     * Webhook: bot gọi khi giá sản phẩm thay đổi.
     *
     * Xử lý TẤT CẢ product/variation cùng bot_product_id (trước đây chỉ cập
     * nhật bản ghi đầu tiên — nếu nhiều biến thể dùng chung bot ID thì các
     * biến thể còn lại giữ giá cũ vĩnh viễn). Quy tắc giá và verify readback
     * lấy từ MBQ_Price_Sync::sync_product_price() để webhook và công cụ
     * Apply luôn đồng nhất.
     *
     * Trả về thành công CHỈ khi mọi bản ghi đích đều áp giá + đọc lại khớp.
     * Nếu một phần lỗi, response là partial (success=false) kèm dữ liệu cũ
     * (product_id/updated_ids/updated_count) để bot vẫn xử lý được.
     */
    public static function sync_price_callback(WP_REST_Request $request) {
        // Rate limit TRƯỚC mọi validation/log: request rác cũng không được
        // phép đốt CPU validate hay ghi log.
        $rl = self::check_sync_rate_limit();

        if (empty($rl['ok'])) {
            if ($rl['reason'] === 'unavailable') {
                // FAIL CLOSED: không đếm được thì không cho ghi giá. Trả 503
                // (tạm thời) để bot thử lại sau khi hạ tầng hồi phục — tuyệt
                // đối không bỏ qua giới hạn.
                return new WP_Error(
                    'mbq_rate_limit_unavailable',
                    'Bo dem gioi han tam thoi khong kha dung. Thu lai sau.',
                    ['status' => 503]
                );
            }

            // Không log mỗi lần 429: bản thân log sẽ thành vector spam.
            return new WP_Error(
                'mbq_rate_limited',
                'Qua nhieu yeu cau dong bo. Thu lai sau.',
                ['status' => 429]
            );
        }

        if (!class_exists('MBQ_Price_Sync')) {
            self::log_sync_error('mbq_missing_dependency', 'MBQ_Price_Sync khong ton tai.');
            return new WP_Error('mbq_server_error', 'Thieu module dong bo gia.', ['status' => 500]);
        }

        $params = $request->get_json_params();
        if (!is_array($params)) {
            self::log_sync_error('mbq_invalid_payload', 'Body khong phai JSON object.');
            return new WP_Error('mbq_invalid_data', 'Du lieu khong hop le.', ['status' => 400]);
        }

        // Validate RAW trước khi cast: array/bool/null/âm/0/rác/tràn đều bị
        // từ chối, không để (int)/(float) âm thầm biến chúng thành số hợp lệ.
        $bot_product_id = MBQ_Price_Sync::normalize_bot_id($params['bot_product_id'] ?? null);
        $new_price      = MBQ_Price_Sync::normalize_price($params['price'] ?? null);

        if ($bot_product_id <= 0 || $new_price === null) {
            self::log_sync_error('mbq_invalid_data', 'bot_product_id hoac price khong hop le.', $bot_product_id);
            return new WP_Error('mbq_invalid_data', 'Du lieu khong hop le.', ['status' => 400]);
        }

        // Cổng revision đơn điệu theo Bot ID.
        //
        // Bot cũ chưa gửi `revision` → giữ nguyên hành vi cũ và đánh dấu
        // legacy trong response. Có revision → phải claim được mới được ghi.
        $revision_raw = array_key_exists('revision', $params) ? $params['revision'] : null;
        $legacy       = ($revision_raw === null);

        // KHOÁ THEO BOT ID — lấy TRƯỚC khi đọc bất kỳ trạng thái nào.
        //
        // Vì sao phải trước cả việc kiểm tra legacy: nếu đọc trạng thái giao
        // thức NGOÀI khoá thì có cửa sổ đua. Kịch bản hỏng:
        //
        //   request legacy đọc current = 0      ← tưởng bot chưa dùng revision
        //   (bị chậm)
        //   webhook revision 1 claim + ghi giá mới, nhả khoá
        //   request legacy tiếp tục, ghi giá cũ ← đè mất giá mới
        //
        // Bộ đếm là 1 nhưng giá là của bản legacy. Đúng lúc bot đang được nâng
        // cấp, một request legacy còn đang bay có thể ghi đè — không cần ai
        // tấn công. Vì vậy mọi đường (legacy lẫn revision) đều lấy khoá trước.
        //
        // Cũng vì lý do này Apply phải làm y hệt: xem handle_apply().
        $bot_lock = MBQ_Price_Sync::acquire_bot_lock($bot_product_id);

        if (empty($bot_lock['ok'])) {
            self::log_sync_error(
                'mbq_bot_lock_busy',
                'Khong lay duoc khoa theo Bot ID: ' . (isset($bot_lock['error']) ? $bot_lock['error'] : 'loi he thong'),
                $bot_product_id
            );
            return new WP_Error(
                'mbq_bot_lock_busy',
                'Bot ID dang duoc dong bo, thu lai sau.',
                ['status' => 503]
            );
        }

        try {
            return self::sync_price_locked($bot_product_id, (float) $new_price, $revision_raw, $legacy);
        } finally {
            MBQ_Price_Sync::release_bot_lock($bot_lock['name']);
        }
    }

    /**
     * Phần thân webhook, chạy trong khoá theo Bot ID.
     *
     * @param int         $bot_product_id
     * @param float       $new_price
     * @param mixed       $revision_raw
     * @param bool        $legacy
     * @return WP_REST_Response|WP_Error
     */
    private static function sync_price_locked($bot_product_id, $new_price, $revision_raw, $legacy) {
        if ($legacy) {
            // Chống hạ cấp giao thức: một Bot ID ĐÃ từng đồng bộ bằng revision
            // thì không được phép bỏ revision để lách cổng chống ghi đè giá cũ.
            // Nếu không chặn, ai có API key chỉ cần bỏ field revision là ghi
            // được giá cũ đè lên giá mới — cổng revision thành vô nghĩa.
            //
            // Đọc trạng thái TRONG khoá nên không còn cửa sổ đua như mô tả ở
            // sync_price_callback().
            $current_rev = MBQ_Price_Sync::get_current_revision($bot_product_id);

            if ($current_rev === null) {
                // Không đọc được bộ đếm → không thể biết có phải hạ cấp không.
                // Fail closed: thà từ chối lần ghi này còn hơn cho ghi mù.
                self::log_sync_error(
                    'mbq_revision_unavailable',
                    'Khong doc duoc revision hien tai khi xu ly request legacy.',
                    $bot_product_id
                );
                return new WP_Error(
                    'mbq_revision_unavailable',
                    'Khong kiem tra duoc revision, thu lai sau.',
                    ['status' => 503]
                );
            }

            if ((int) $current_rev > 0) {
                self::log_sync_error(
                    'mbq_revision_required',
                    'Bot ID da dong bo bang revision nhung request nay thieu revision.',
                    $bot_product_id
                );
                return new WP_Error(
                    'mbq_revision_required',
                    'Bot ID nay da dung giao thuc revision; thieu truong revision.',
                    ['status' => 400]
                );
            }

            return self::sync_price_apply($bot_product_id, $new_price, null, 0, true);
        }

        $revision = MBQ_Price_Sync::normalize_revision($revision_raw);
        if ($revision === null) {
            self::log_sync_error('mbq_invalid_data', 'revision khong hop le.', $bot_product_id);
            return new WP_Error('mbq_invalid_data', 'Du lieu khong hop le.', ['status' => 400]);
        }

        $claim = MBQ_Price_Sync::claim_revision($bot_product_id, $revision);

            // Fail closed: không xác nhận được trạng thái revision thì KHÔNG ghi giá.
            if (empty($claim['ok']) || $claim['status'] === 'error') {
                self::log_sync_error(
                    'mbq_revision_unavailable',
                    'Khong claim duoc revision: ' . ($claim['error'] !== '' ? $claim['error'] : 'loi he thong'),
                    $bot_product_id
                );
                return new WP_Error(
                    'mbq_revision_unavailable',
                    'Khong kiem tra duoc revision, thu lai sau.',
                    ['status' => 503]
                );
            }

            if ($claim['status'] === 'duplicate') {
                // Claim đã thắng trước đó KHÔNG đồng nghĩa đã ghi giá thành
                // công: lần trước có thể claim xong rồi ghi lỗi (save hỏng,
                // khoá sản phẩm bận, DB tạm lỗi). Khi đó bot retry đúng
                // revision đó, và nếu ta trả "duplicate" thì giá sẽ kẹt ở bản
                // cũ vĩnh viễn — bot tưởng xong nên không gửi lại nữa.
                //
                // Vì vậy: kiểm tra giá hiện tại có thật sự khớp giá yêu cầu
                // không. Khớp → duplicate thật, trả 200. Chưa khớp → đây là
                // lần retry của một claim chưa hoàn tất, phải ghi giá.
                $matches = self::bot_price_already_applied($bot_product_id, (float) $new_price);

                if ($matches === true) {
                    return rest_ensure_response([
                        'success'        => true,
                        'duplicate'      => true,
                        'message'        => 'Revision nay da duoc ap dung truoc do.',
                        'bot_product_id' => $bot_product_id,
                        'revision'       => (int) $revision,
                    ]);
                }

                if ($matches === null) {
                    // Không đọc được trạng thái giá → không dám khẳng định đã
                    // xong. Fail closed, để bot retry.
                    return new WP_Error(
                        'mbq_revision_unavailable',
                        'Khong kiem tra duoc trang thai gia, thu lai sau.',
                        ['status' => 503]
                    );
                }

                // Chưa khớp: tiếp tục ghi giá cho lần retry này.
                return self::sync_price_apply(
                    $bot_product_id,
                    (float) $new_price,
                    (int) $revision,
                    (int) $claim['previous'],
                    false
                );
            }

            if ($claim['status'] === 'stale') {
                return new WP_REST_Response([
                    'success'        => false,
                    'stale'          => true,
                    'message'        => 'Revision cu hon ban da ap dung, bo qua.',
                    'bot_product_id' => $bot_product_id,
                    'revision'       => (int) $revision,
                ], 409);
            }

            // Claim thắng: ghi giá trong CÙNG khoá Bot ID.
            return self::sync_price_apply(
                $bot_product_id,
                (float) $new_price,
                (int) $revision,
                (int) $claim['previous'],
                false
            );
    }

    /**
     * Kiểm tra mọi bản ghi cùng Bot ID đã thực sự bán đúng giá yêu cầu chưa.
     *
     * Dùng để phân biệt "revision đã hoàn tất thật" với "revision đã claim
     * nhưng ghi lỗi" — hai trạng thái không được trả cùng một kết quả.
     *
     * @param int   $bot_product_id
     * @param float $price
     * @return bool|null true = tất cả đã đúng; false = còn lệch; null = không đọc được
     */
    private static function bot_price_already_applied($bot_product_id, $price) {
        global $wpdb;

        $posts = get_posts([
            'post_type'    => ['product', 'product_variation'],
            'post_status'  => 'any',
            'numberposts'  => -1,
            'fields'       => 'ids',
            'meta_key'     => '_mbq_bot_product_id',
            'meta_value'   => $bot_product_id,
            'meta_compare' => '=',
        ]);

        if (empty($posts)) {
            // Không còn bản ghi nào → không thể khẳng định đã áp dụng.
            return false;
        }

        foreach ($posts as $post_id) {
            $product = wc_get_product($post_id);
            if (!$product) {
                return false;
            }

            if (method_exists($product, 'is_type') && ($product->is_type('variable') || $product->is_type('grouped'))) {
                // Bản ghi không giữ giá — bỏ qua, giống cách fan-out xử lý.
                continue;
            }

            // Đọc thẳng DB, tránh cache trong request.
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT
                    MAX(CASE WHEN meta_key='_price' THEN meta_value END)                  AS price,
                    MAX(CASE WHEN meta_key='_regular_price' THEN meta_value END)          AS regular,
                    MAX(CASE WHEN meta_key='_sale_price' THEN meta_value END)             AS sale,
                    MAX(CASE WHEN meta_key='_sale_price_dates_from' THEN meta_value END)  AS date_from,
                    MAX(CASE WHEN meta_key='_sale_price_dates_to' THEN meta_value END)    AS date_to,
                    MAX(CASE WHEN meta_key=%s THEN meta_value END)                        AS anchor
                 FROM {$wpdb->postmeta}
                 WHERE post_id = %d
                   AND meta_key IN ('_price','_regular_price','_sale_price','_sale_price_dates_from','_sale_price_dates_to',%s)",
                MBQ_Price_Sync::ANCHOR_META,
                $post_id,
                MBQ_Price_Sync::ANCHOR_META
            ), ARRAY_A);

            if ((string) $wpdb->last_error !== '') {
                return null;
            }

            if (!is_array($row)) {
                return false;
            }

            // _price phải khớp giá bot...
            if (!is_numeric($row['price']) || abs((float) $row['price'] - $price) > 0.001) {
                return false;
            }

            // ...VÀ regular/sale phải nhất quán với _price. Chỉ kiểm _price là
            // chưa đủ: save() có thể ghi _price trước rồi hỏng ở regular, để
            // lại trạng thái regular=1000000 / _price=1500000. Lần save kế tiếp
            // của WooCommerce sẽ tính lại _price từ regular → giá nhảy về cũ.
            $sale = isset($row['sale']) ? (string) $row['sale'] : '';
            $effective = ($sale !== '' && (float) $sale > 0)
                ? (float) $sale
                : (float) $row['regular'];

            if (abs($effective - $price) > 0.001) {
                return false;
            }

            // Lịch sale còn sót là quả bom hẹn giờ: cron wc_scheduled_sales()
            // sẽ ghi đè `_price` về regular khi tới ngày, phá giá vừa đồng bộ.
            // Luồng ghi chính luôn xoá lịch này (xem apply_price_rule), nên
            // nếu còn lịch nghĩa là lần ghi trước CHƯA hoàn tất.
            foreach (['date_from', 'date_to'] as $dk) {
                $v = isset($row[$dk]) ? trim((string) $row[$dk]) : '';
                if ($v !== '' && $v !== '0') {
                    return false;
                }
            }

            // Giá neo phải tồn tại và hợp lệ. Thiếu neo nghĩa là bước
            // ensure_anchor() chưa xong — lần đồng bộ sau sẽ lấy regular hiện
            // tại làm neo và mất giá gốc.
            $anchor = isset($row['anchor']) ? (string) $row['anchor'] : '';
            if ($anchor === '' || !is_numeric($anchor) || (float) $anchor <= 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Fan-out ghi giá cho mọi bản ghi cùng Bot ID.
     *
     * Tách khỏi sync_price_callback() để phần claim + ghi nằm gọn trong một
     * khối khoá duy nhất (xem acquire_bot_lock).
     *
     * @param int      $bot_product_id
     * @param float    $price
     * @param int|null $revision        null = legacy (không kiểm revision)
     * @param int      $previous        revision trước khi claim (để hoàn claim)
     * @param bool     $legacy
     * @return WP_REST_Response|WP_Error
     */
    private static function sync_price_apply($bot_product_id, $price, $revision, $previous, $legacy) {
        // Lấy TẤT CẢ bản ghi cùng bot ID (không giới hạn số lượng).
        $posts = get_posts([
            'post_type'    => ['product', 'product_variation'],
            'post_status'  => 'any',
            'numberposts'  => -1,
            'fields'       => 'ids',
            'meta_key'     => '_mbq_bot_product_id',
            'meta_value'   => $bot_product_id,
            'meta_compare' => '=',
        ]);

        if (empty($posts)) {
            // Không có bản ghi đích → claim không ghi được gì, hoàn lại để
            // không chặn nhầm revision sau.
            if (!$legacy && $revision !== null) {
                MBQ_Price_Sync::release_revision_claim($bot_product_id, $revision, $previous);
            }
            self::log_sync_error('mbq_not_found', 'Khong tim thay san pham voi bot ID nay.', $bot_product_id);
            return new WP_Error('mbq_not_found', 'Khong tim thay san pham hoac bien the tuong ung.', ['status' => 404]);
        }

        $updated = [];
        $failed  = [];
        $skipped = [];

        MBQ_Price_Sync::reset_purge_memory();

        foreach ($posts as $post_id) {
            $product = wc_get_product($post_id);
            if (!$product) {
                // Không tải được sản phẩm nhưng vẫn có post khớp bot ID:
                // mapping hỏng/không nhất quán → 422 (không phải lỗi tạm thời).
                $failed[] = [
                    'post_id'   => (int) $post_id,
                    'message'   => 'Khong tai duoc san pham.',
                    'retryable' => false,
                    'invalid'   => true,
                ];
                continue;
            }

            $result = MBQ_Price_Sync::sync_product_price($product, $price);

            if (!empty($result['ok'])) {
                if (!empty($result['changed'])) {
                    $updated[] = (int) $post_id;
                }
                continue;
            }

            if (isset($result['status']) && $result['status'] === 'skipped') {
                $skipped[] = [
                    'post_id' => (int) $post_id,
                    'message' => (string) $result['note'],
                ];
                continue;
            }

            $failed[] = [
                'post_id'   => (int) $post_id,
                'message'   => isset($result['error']) ? (string) $result['error'] : 'Dong bo that bai.',
                'retryable' => !empty($result['retryable']),
                'invalid'   => (isset($result['status']) && $result['status'] === 'invalid_anchor'),
            ];
        }

        // Bỏ qua (variable/grouped parent) KHÔNG phải lỗi, nhưng cũng không
        // phải thành công: bản ghi đó chưa hề nhận giá mới.
        if (empty($failed) && empty($skipped)) {
            if (empty($updated)) {
                // Không có gì đổi (giá đã đúng) — vẫn trả 200 để bot không retry.
                // Trạng thái giá ĐÃ khớp revision này nên KHÔNG hoàn claim.
                $body = [
                    'success'        => true,
                    'message'        => 'Gia da dung, khong can cap nhat.',
                    'product_id'     => (int) $posts[0],
                    'bot_product_id' => $bot_product_id,
                    'updated_count'  => 0,
                    'new_price'      => $price,
                ];
                if ($legacy) {
                    $body['legacy'] = true;
                } else {
                    $body['revision'] = (int) $revision;
                }
                return rest_ensure_response($body);
            }

            $body = [
                'success'        => true,
                'message'        => 'Cap nhat gia thanh cong.',
                'product_id'     => (int) $updated[0],
                'updated_ids'    => $updated,
                'updated_count'  => count($updated),
                'skipped_count'  => 0,
                'bot_product_id' => $bot_product_id,
                'new_price'      => $price,
            ];
            if ($legacy) {
                $body['legacy'] = true;
            } else {
                $body['revision'] = (int) $revision;
            }
            return rest_ensure_response($body);
        }

        // Nhánh này chỉ chạy khi có ít nhất 1 bản ghi KHÔNG nhận được giá mới
        // (lỗi hoặc bị bỏ qua), nên success luôn = false.
        //
        // HTTP status phải phản ánh đúng bản chất để bot biết có nên retry:
        //   422 — mapping/giá neo hỏng hoặc bản ghi không phải nơi giữ giá
        //         (variable/grouped). Retry vô ích: phải sửa dữ liệu/gán bot ID.
        //   503 — lỗi tạm thời (save/readback/khoá/DB) → retry có ý nghĩa.
        //
        // Không có trường hợp "200 + success:false": bất kỳ bản ghi nào chưa
        // nhận giá mới đều phải là non-2xx để không ai đọc nhầm là thành công.
        $has_retryable = false;
        $has_invalid   = false;
        foreach ($failed as $row) {
            if (!empty($row['invalid'])) {
                $has_invalid = true;
            } elseif (!empty($row['retryable'])) {
                $has_retryable = true;
            } else {
                // Lỗi không tự phân loại được → coi như tạm thời để bot retry.
                $has_retryable = true;
            }
        }

        if ($has_invalid || !empty($skipped)) {
            // Có bản ghi bị bỏ qua = mapping sai (gán bot ID cho sản phẩm
            // variable/grouped thay vì biến thể con) → 422, sửa dữ liệu mới hết.
            $status = 422;
        } elseif ($has_retryable) {
            $status = 503;
        } else {
            // Phòng hờ: không phân loại được thì coi là tạm thời, không phải 200.
            $status = 503;
        }

        if (!empty($failed)) {
            self::log_sync_error(
                'mbq_partial_failure',
                sprintf('%d/%d ban ghi dong bo that bai.', count($failed), count($posts)),
                $bot_product_id
            );
        }

        if (empty($failed) && empty($updated)) {
            $message = 'Khong co ban ghi nao nhan gia moi (tat ca bi bo qua).';
        } elseif (empty($failed)) {
            $message = sprintf(
                'Chi dong bo duoc %d/%d ban ghi (%d bo qua).',
                count($updated),
                count($posts),
                count($skipped)
            );
        } else {
            $message = sprintf(
                'Chi dong bo duoc %d/%d ban ghi (%d loi, %d bo qua).',
                count($updated),
                count($posts),
                count($failed),
                count($skipped)
            );
        }

        // Không ghi được bản ghi nào (chỉ có bản ghi bị bỏ qua): hoàn claim để
        // revision đó không chặn nhầm các lần đồng bộ sau. Có ít nhất 1 bản ghi
        // đã nhận giá (kể cả idempotent) thì giữ nguyên claim.
        if (!$legacy && $revision !== null && empty($updated) && empty($failed) && !empty($skipped)) {
            MBQ_Price_Sync::release_revision_claim($bot_product_id, $revision, $previous);
        }

        $response_body = [
            'success'        => false,
            // partial = có ít nhất 1 bản ghi đã nhận giá mới, phần còn lại thì không.
            'partial'        => !empty($updated),
            'message'        => $message,
            'product_id'     => !empty($updated) ? (int) $updated[0] : (int) $posts[0],
            'updated_ids'    => $updated,
            'updated_count'  => count($updated),
            'skipped_count'  => count($skipped),
            'failed_count'   => count($failed),
            'failed_ids'     => array_map(static function ($row) { return $row['post_id']; }, $failed),
            'errors'         => array_map(static function ($row) {
                return ['post_id' => $row['post_id'], 'message' => $row['message']];
            }, array_slice($failed, 0, 20)),
            'skipped'        => array_slice($skipped, 0, 20),
            'retryable'      => $has_retryable && !$has_invalid,
            'bot_product_id' => $bot_product_id,
            'new_price'      => $price,
        ];

        if ($legacy) {
            $response_body['legacy'] = true;
        } else {
            $response_body['revision'] = (int) $revision;
        }

        return new WP_REST_Response($response_body, $status);
    }

    public static function popup_config_callback(WP_REST_Request $request) {
        nocache_headers();

        $product_url = '';
        $bot_product_id = 0;
        $bot_category_id = 0;
        $link_mode = 'product';
        $product_id = intval($request->get_param('product_id'));
        $wc_product_id = MBQ_Telegram_Link::resolve_wc_product_id($product_id);

        if ($wc_product_id) {
            $context = MBQ_Telegram_Link::resolve_popup_telegram_context($wc_product_id);
            $product_url = $context['url'];
            $bot_product_id = intval($context['bot_product_id']);
            $bot_category_id = intval($context['bot_category_id']);
            $link_mode = $context['link_mode'] === 'category' ? 'category' : 'product';
        }

        $content = get_option('mbq_popup_content', '');
        if ($content === '') {
            $content = MBQ_Telegram_Link::default_popup_offers_html();
        } else {
            $content = MBQ_Telegram_Link::normalize_popup_offers_html($content);
        }

        $benefits = MBQ_Settings::get_popup_benefits();

        return rest_ensure_response([
            'enabled'          => get_option('mbq_popup_enabled', 'yes'),
            'position'         => get_option('mbq_popup_position', 'bottom-left'),
            'delay'            => intval(get_option('mbq_popup_delay', '5')) * 1000,
            'max_width'        => intval(get_option('mbq_popup_max_width', '360')),
            'icon'             => get_option('mbq_popup_icon', '🎁'),
            'title'            => get_option('mbq_popup_title', 'Mua hàng qua Telegram Bot'),
            'desc'             => get_option('mbq_popup_desc', 'Tự động 24/7, nhận hàng ngay sau khi thanh toán.'),
            'benefits'         => $benefits,
            'content'          => wp_kses_post($content),
            'btn_text'         => get_option('mbq_popup_btn_text', 'Mua qua Telegram'),
            'cta_url'          => get_option('mbq_popup_cta_url', ''),
            'cta_newtab'       => get_option('mbq_popup_cta_newtab', 'yes') === 'yes',
            'dismiss_duration' => get_option('mbq_popup_dismiss_duration', '1d'),
            'pages'            => get_option('mbq_popup_pages', 'all'),
            'default_url'      => MBQ_Telegram_Link::default_url(),
            'product_url'      => $product_url,
            'bot_product_id'   => $bot_product_id,
            'bot_category_id'  => $bot_category_id,
            'link_mode'        => $link_mode,
            'bot_username'     => MBQ_Telegram_Link::bot_username(),
            'wc_product_id'    => $wc_product_id,
        ]);
    }

    public static function get_nonce_callback(WP_REST_Request $request) {
        nocache_headers();
        return rest_ensure_response([
            'nonce' => wp_create_nonce('mbq_store_action')
        ]);
    }
}
