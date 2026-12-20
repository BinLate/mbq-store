<?php
if (!defined('ABSPATH')) exit;

/**
 * Lỗi đọc DB nội bộ — KHÔNG mang message gốc của DB ra ngoài.
 *
 * Chỉ dùng để phân biệt "đọc lỗi" với "không có dữ liệu"; mọi message đã
 * được làm sạch trước khi tới người dùng/bot.
 */
class MBQ_Price_Sync_Read_Error extends RuntimeException {}

/**
 * Tools page: đồng bộ giá sản phẩm/biến thể WooCommerce từ Bot API.
 *
 * - Preview (mở trang): CHỈ ĐỌC — 1 lần gọi API cho mỗi bot ID, không save gì.
 * - Apply (form POST tới admin-post.php): gọi lại API, áp giá cho TẤT CẢ bản ghi
 *   mang cùng bot ID, ghi log vào option 'mbq_price_sync_log'.
 */
class MBQ_Price_Sync {

    const PAGE_SLUG   = 'mbq-price-sync';
    const LOG_OPTION  = 'mbq_price_sync_log';
    const NONCE_ACTION = 'mbq_price_sync';
    const NONCE_FIELD  = 'mbq_price_sync_nonce';

    /**
     * Meta lưu "giá neo" (giá gốc dùng để gạch ngang + tính % tiết kiệm).
     *
     * Vì sao cần: WooCommerce bắt buộc sale_price < regular_price. Khi bot
     * tăng giá bán vượt giá neo, muốn giá bán khớp bot thì phải ghi đè
     * regular_price — và giá neo gốc sẽ mất vĩnh viễn. Meta này giữ lại giá
     * neo để khi bot hạ giá trở lại, gạch ngang hiện đúng con số cũ.
     *
     * Tương thích dữ liệu cũ: bản ghi chưa có meta thì lần đồng bộ đầu tiên
     * lấy regular_price hiện tại làm neo (không đổi gì trên site), nên 50 bản
     * ghi production hiện tại giữ nguyên giá trị hiển thị.
     */
    const ANCHOR_META = '_mbq_price_anchor';

    /**
     * Giá bán tối đa được chấp nhận (VND). Chặn dữ liệu rác tràn số và
     * giới hạn thiệt hại nếu bot/API trả về giá vô lý.
     */
    const MAX_PRICE = 1000000000;

    /** Số chữ số tối đa của Bot ID (vừa 64-bit int, không tràn). */
    const MAX_BOT_ID_DIGITS = 18;

    /** Numeric bound only; sender authentication is handled by the REST API. */
    const MAX_REVISION = 1000000000000000; // 10^15

    /**
     * Cache trong 1 request: id sản phẩm đã purge, tránh purge lặp khi
     * nhiều biến thể cùng cha hoặc cùng bot ID.
     *
     * @var array<int,bool>
     */
    private static $purged_ids = [];

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'register_page']);
        add_action('admin_post_mbq_price_sync', [__CLASS__, 'handle_apply']);
    }

    public static function register_page() {
        if (!class_exists('WooCommerce')) {
            return;
        }

        add_submenu_page(
            'tools.php',
            'Đồng bộ giá Bot',
            'Đồng bộ giá Bot',
            'manage_woocommerce',
            self::PAGE_SLUG,
            [__CLASS__, 'render_page']
        );
    }

    /* ---------------------------------------------------------------------
     * Lấy dữ liệu bản ghi
     * ------------------------------------------------------------------- */

    /**
     * Truy vấn TẤT CẢ product + product_variation có meta _mbq_bot_product_id khác rỗng.
     *
     * 'any' = mọi post_status TRỪ trash / auto-draft / delete (đồng nhất với webhook
     * sync_price_callback). Biến thể WooCommerce bị "disable" có post_status private
     * và vẫn cần đồng bộ giá, nên KHÔNG giới hạn chỉ 'publish'.
     */
    private static function query_bot_post_ids() {
        return get_posts([
            'post_type'    => ['product', 'product_variation'],
            'post_status'  => 'any',
            'numberposts'  => -1,
            'fields'       => 'ids',
            'meta_key'     => '_mbq_bot_product_id',
            'meta_value'   => '',
            'meta_compare' => '!=',
        ]);
    }

    /**
     * Gom bản ghi theo bot ID. Mỗi bot ID = 1 lần gọi API khi preview/apply.
     */
    private static function collect_records() {
        $groups  = [];
        $invalid = [];
        $post_ids = self::query_bot_post_ids();

        foreach ($post_ids as $post_id) {
            $bot_id_raw = trim((string) get_post_meta($post_id, '_mbq_bot_product_id', true));

            $base = [
                'post_id' => (int) $post_id,
                'bot_id'  => $bot_id_raw,
                'name'    => '',
                'type'    => 'product',
                'note'    => '',
            ];

            $product = wc_get_product($post_id);

            if (!$product) {
                $base['type'] = (get_post_type($post_id) === 'product_variation') ? 'variation' : 'product';
                $base['note'] = 'Không thể tải sản phẩm từ database.';
                $invalid[] = $base;
                continue;
            }

            $base['name']    = self::build_record_name($product);
            $base['type']    = $product->is_type('variation') ? 'variation' : 'product';
            $base['product'] = $product;

            $bot_id = self::normalize_bot_id($bot_id_raw);
            if ($bot_id <= 0) {
                $base['note'] = 'Giá trị meta bot ID không hợp lệ (phải là số nguyên dương chuẩn tắc).';
                $invalid[] = $base;
                continue;
            }

            $base['bot_id'] = (string) $bot_id;
            $groups[(string) $bot_id][] = $base;
        }

        return [
            'groups'        => $groups,
            'invalid'       => $invalid,
            'total_records' => count($post_ids),
        ];
    }

    /**
     * Tên hiển thị: variation thì "Tên cha — Nhãn biến thể".
     */
    private static function build_record_name($product) {
        if ($product->is_type('variation')) {
            $parent_id = $product->get_parent_id();
            $parent    = $parent_id ? wc_get_product($parent_id) : false;
            $parent_title = ($parent instanceof WC_Product) ? $parent->get_name() : sprintf('#%d', $parent_id);

            $label = '';
            if (function_exists('wc_get_formatted_variation')) {
                $label = wc_get_formatted_variation($product, true);
            }
            if ($label === '') {
                $label = $product->get_name();
            }

            return $parent_title . ' — ' . $label;
        }

        return $product->get_name();
    }

    /* ---------------------------------------------------------------------
     * API
     * ------------------------------------------------------------------- */

    /* ---------------------------------------------------------------------
     * Validate dữ liệu thô (dùng chung webhook + Apply)
     * ------------------------------------------------------------------- */

    /**
     * Số chữ số thập phân mà WooCommerce đang cấu hình cho giá.
     */
    private static function price_decimals() {
        return function_exists('wc_get_price_decimals') ? max(0, (int) wc_get_price_decimals()) : 2;
    }

    /**
     * Chuẩn hóa 1 giá về chuỗi số mà WooCommerce lưu.
     *
     * @param float|int|string $value Giá đã validate.
     * @return string
     */
    private static function format_price($value) {
        return function_exists('wc_format_decimal') ? (string) wc_format_decimal($value) : (string) $value;
    }

    /**
     * Validate giá thô từ bot/webhook.
     *
     * Chấp nhận: int dương, float hữu hạn dương, hoặc chuỗi thập phân thuần
     * (`123`, `123.45`). Từ chối: array, bool, null, object, số âm, 0,
     * NaN/INF, ký hiệu lạ (dấu +, e, dấu phẩy), vượt MAX_PRICE, và phần lẻ
     * vượt quá số chữ số thập phân WooCommerce cấu hình (phần `0` cuối
     * không tính — `1000.00` vẫn hợp lệ khi cấu hình 0 chữ số thập phân).
     *
     * @param mixed $raw Giá trị thô.
     * @return string|null Chuỗi giá chuẩn hóa, hoặc null khi không hợp lệ.
     */
    public static function normalize_price($raw) {
        if (is_int($raw)) {
            if ($raw <= 0 || $raw > self::MAX_PRICE) {
                return null;
            }
            return self::format_price($raw);
        }

        if (is_float($raw)) {
            if (!is_finite($raw) || $raw <= 0 || $raw > self::MAX_PRICE) {
                return null;
            }
            $decimals = self::price_decimals();
            $rounded  = round($raw, $decimals);
            if (abs($raw - $rounded) > 0.000001) {
                return null;
            }
            // Làm tròn về 0 (vd 0.4 ở cấu hình 0 chữ số thập phân) không phải
            // giá bán hợp lệ — từ chối ngay tại bước chuẩn hóa.
            if ($rounded <= 0) {
                return null;
            }
            return self::format_price($rounded);
        }

        if (!is_string($raw)) {
            return null;
        }

        $raw = trim($raw);
        if ($raw === '' || !preg_match('/^[0-9]+(?:\.[0-9]+)?$/', $raw)) {
            return null;
        }

        $parts = explode('.', $raw, 2);
        $fraction = isset($parts[1]) ? rtrim($parts[1], '0') : '';
        if (strlen($fraction) > self::price_decimals()) {
            return null;
        }

        $value = (float) $raw;
        if (!is_finite($value) || $value <= 0 || $value > self::MAX_PRICE) {
            return null;
        }

        // Cùng lý do như nhánh float: giá dương nhưng làm tròn về 0.
        if (round($value, self::price_decimals()) <= 0) {
            return null;
        }

        return self::format_price($value);
    }

    /**
     * Validate Bot ID thô thành số nguyên dương chuẩn tắc.
     *
     * Từ chối array/bool/null/float/junk, số 0/âm, chuỗi có số 0 đứng đầu
     * ("0123" không phải dạng chuẩn tắc) và chuỗi dài hơn MAX_BOT_ID_DIGITS.
     *
     * @param mixed $raw Giá trị thô.
     * @return int Bot ID hợp lệ, hoặc 0 khi không hợp lệ.
     */
    public static function normalize_bot_id($raw) {
        if (is_int($raw)) {
            return ($raw > 0) ? $raw : 0;
        }

        if (!is_string($raw)) {
            return 0;
        }

        $raw = trim($raw);
        if (!preg_match('/^[1-9][0-9]{0,' . (self::MAX_BOT_ID_DIGITS - 1) . '}$/', $raw)) {
            return 0;
        }

        $id = (int) $raw;
        return ($id > 0 && (string) $id === $raw) ? $id : 0;
    }

    /**
     * Validate "revision" (bộ đếm đơn điệu theo Bot ID) do bot gửi lên.
     *
     * Chỉ chấp nhận int >= 1 hoặc chuỗi chữ số thuần. Từ chối: array, bool,
     * null, float, dấu (+/-), thập phân, ký tự lạ, số 0, số 0 đứng đầu và
     * chuỗi vượt PHP_INT_MAX. Chuỗi vượt giới hạn bị (int) cắt thành
     * PHP_INT_MAX nên so sánh chuỗi với dạng chuẩn tắc sẽ loại nó ra.
     *
     * @param mixed $raw Giá trị thô.
     * @return int|null Revision hợp lệ, hoặc null khi không hợp lệ.
     */
    public static function normalize_revision($raw) {
        if (is_int($raw)) {
            return ($raw >= 1 && $raw <= self::MAX_REVISION) ? $raw : null;
        }

        if (!is_string($raw)) {
            return null;
        }

        $raw = trim($raw);
        if ($raw === '' || !preg_match('/^[0-9]+$/', $raw)) {
            return null;
        }

        // 20+ chữ số chắc chắn vượt 64-bit; chặn sớm cho rõ ràng.
        if (strlen($raw) > 19) {
            return null;
        }

        $value = (int) $raw;
        // So sánh chuỗi bắt luôn số 0 đứng đầu ("007") và tràn số.
        if ($value < 1 || $value > self::MAX_REVISION || (string) $value !== $raw) {
            return null;
        }

        return $value;
    }

    /* ---------------------------------------------------------------------
     * Cổng revision đơn điệu theo Bot ID
     *
     * Vì sao cần: webhook đến muộn (retry, mạng chậm, bot gửi lại bản cũ)
     * không được ghi đè giá mới hơn. Mỗi Bot ID giữ một bộ đếm revision chỉ
     * tăng; chỉ request có revision LỚN HƠN bộ đếm hiện tại mới được ghi giá.
     * ------------------------------------------------------------------- */

    const REVISION_TABLE_VERSION_OPTION = 'mbq_price_revision_db_version';
    const REVISION_TABLE_VERSION        = '1.0.0';

    /**
     * Tên bảng revision đầy đủ (có prefix).
     */
    private static function revision_table() {
        global $wpdb;
        $prefix = (isset($wpdb) && is_object($wpdb) && isset($wpdb->prefix))
            ? (string) $wpdb->prefix
            : 'wp_';
        return $prefix . 'mbq_price_revision';
    }

    /**
     * Tạo/nâng cấp bảng revision. An toàn khi gọi mỗi request: option phiên
     * bản chặn sớm khi schema đã đúng (cùng pattern MBQ_Rate_Limit).
     *
     * @return bool
     */
    public static function maybe_install_table() {
        if (get_option(self::REVISION_TABLE_VERSION_OPTION) === self::REVISION_TABLE_VERSION) {
            return true;
        }

        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'get_charset_collate')) {
            return false;
        }

        $table   = self::revision_table();
        $charset = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta(
            "CREATE TABLE {$table} (
                bot_id varchar(32) NOT NULL,
                revision bigint unsigned NOT NULL DEFAULT 0,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (bot_id)
            ) {$charset};"
        );

        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
            update_option(self::REVISION_TABLE_VERSION_OPTION, self::REVISION_TABLE_VERSION, false);
            return true;
        }

        return false;
    }

    /**
     * Đọc revision hiện tại của 1 Bot ID.
     *
     * @param int $bot_id
     * @return int|null Revision hiện tại (0 khi chưa có hàng), null khi lỗi DB.
     */
    public static function get_current_revision($bot_id) {
        global $wpdb;

        $bot_id = (int) $bot_id;
        if ($bot_id <= 0) {
            return null;
        }

        if (
            !isset($wpdb) || !is_object($wpdb)
            || !method_exists($wpdb, 'prepare') || !method_exists($wpdb, 'get_var')
        ) {
            return null;
        }

        $table = self::revision_table();
        $raw   = $wpdb->get_var($wpdb->prepare(
            "SELECT revision FROM {$table} WHERE bot_id = %s",
            (string) $bot_id
        ));

        // Fail closed: lỗi đọc không được coi là "chưa có revision".
        if ((string) $wpdb->last_error !== '') {
            return null;
        }

        if ($raw === null || $raw === false) {
            return 0;
        }

        return is_numeric($raw) ? (int) $raw : null;
    }

    /**
     * Claim (giành quyền ghi) revision cho 1 Bot ID — nguyên tử, không khoá bảng.
     *
     * Dùng HAI câu SQL thay vì một câu ON DUPLICATE KEY UPDATE + rows_affected:
     * rows_affected của ON DUPLICATE phụ thuộc cờ CLIENT_FOUND_ROWS của kết nối,
     * nên cùng một câu lệnh có thể báo 0 dù đã ghi. Ở đây:
     *   A. INSERT IGNORE: 1 = hàng mới (thắng), 0 = hàng đã tồn tại.
     *   B. UPDATE ... WHERE revision < mới: chỉ khớp khi thực sự đổi giá trị,
     *      nên rows_affected không phụ thuộc CLIENT_FOUND_ROWS.
     *
     * @param int $bot_id
     * @param int $revision Revision mới (đã validate >= 1).
     * @return array{ok:bool,status:string,previous:int,claimed:int,error:string}
     */
    public static function claim_revision($bot_id, $revision) {
        global $wpdb;

        $bot_id   = (int) $bot_id;
        $revision = (int) $revision;
        $error    = [
            'ok'       => false,
            'status'   => 'error',
            'previous' => 0,
            'claimed'  => 0,
            'error'    => '',
        ];

        if ($bot_id <= 0 || $revision < 1) {
            $error['error'] = 'Bot ID hoặc revision không hợp lệ.';
            return $error;
        }

        if (
            !isset($wpdb) || !is_object($wpdb)
            || !method_exists($wpdb, 'prepare')
            || !method_exists($wpdb, 'query')
            || !method_exists($wpdb, 'get_var')
        ) {
            $error['error'] = 'Không có database để kiểm tra revision.';
            return $error;
        }

        // Tự chữa lành bảng ngay trên đường webhook. Nếu chỉ dựa vào admin_init
        // thì một webhook đến trước lần đăng nhập admin đầu tiên sẽ 503 mãi —
        // hỏng toàn bộ đồng bộ có revision mà không ai biết vì sao.
        // Hàm này short-circuit bằng version option nên không tốn query khi
        // bảng đã có.
        if (method_exists(__CLASS__, 'maybe_install_table')) {
            self::maybe_install_table();
        }

        $table = self::revision_table();
        $key   = (string) $bot_id;

        // Đọc previous NGAY TRƯỚC khi ghi: sau khi thắng, giá trị cũ đã bị ghi
        // đè. Đọc này không khoá — chỉ dùng cho rollback CAS nên đua vô hại.
        $previous_raw = $wpdb->get_var($wpdb->prepare(
            "SELECT revision FROM {$table} WHERE bot_id = %s",
            $key
        ));

        if ((string) $wpdb->last_error !== '') {
            $error['error'] = 'Không đọc được revision hiện tại.';
            return $error;
        }

        $previous = ($previous_raw === null || $previous_raw === false) ? 0 : (int) $previous_raw;
        $error['previous'] = $previous;

        // Insert a new revision, or advance an existing one below.
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$table} (bot_id, revision, updated_at) VALUES (%s, %d, NOW())",
            $key,
            $revision
        ));

        if ($inserted === false || (string) $wpdb->last_error !== '') {
            $error['error'] = 'Không ghi được revision.';
            return $error;
        }

        if ((int) $inserted === 1) {
            return [
                'ok'       => true,
                'status'   => 'won',
                'previous' => $previous,
                'claimed'  => $revision,
                'error'    => '',
            ];
        }

        if ((int) $inserted !== 0) {
            $error['error'] = 'Phản hồi database không xác định khi ghi revision.';
            return $error;
        }

        // Bước B: chỉ nâng khi revision mới lớn hơn.
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET revision = %d, updated_at = NOW() WHERE bot_id = %s AND revision < %d",
            $revision,
            $key,
            $revision
        ));

        if ($updated === false || (string) $wpdb->last_error !== '') {
            $error['error'] = 'Không cập nhật được revision.';
            return $error;
        }

        if ((int) $updated === 1) {
            return [
                'ok'       => true,
                'status'   => 'won',
                'previous' => $previous,
                'claimed'  => $revision,
                'error'    => '',
            ];
        }

        // Thua: đọc lại để phân biệt "đã áp dụng rồi" với "cũ hơn bản đã áp dụng".
        $current_raw = $wpdb->get_var($wpdb->prepare(
            "SELECT revision FROM {$table} WHERE bot_id = %s",
            $key
        ));

        if (
            (string) $wpdb->last_error !== ''
            || $current_raw === null
            || $current_raw === false
            || !is_numeric($current_raw)
        ) {
            $error['error'] = 'Không đọc lại được revision sau khi ghi.';
            return $error;
        }

        $current = (int) $current_raw;

        if ($current === $revision) {
            return [
                'ok'       => true,
                'status'   => 'duplicate',
                'previous' => $previous,
                'claimed'  => $current,
                'error'    => '',
            ];
        }

        if ($current > $revision) {
            return [
                'ok'       => true,
                'status'   => 'stale',
                'previous' => $previous,
                'claimed'  => $current,
                'error'    => '',
            ];
        }

        $error['error'] = 'Revision hiện tại không nhất quán.';
        return $error;
    }

    /**
     * Hoàn revision về giá trị trước đó khi claim đã thắng nhưng KHÔNG ghi
     * được bản ghi giá nào.
     *
     * Compare-and-swap: chỉ hoàn khi revision hiện tại vẫn đúng bằng giá trị
     * mình đã claim. Nếu request khác đã claim cao hơn, câu lệnh no-op —
     * đúng ý muốn, không được kéo lùi bộ đếm của người khác.
     *
     * @param int $bot_id
     * @param int $claimed  Revision mình đã claim.
     * @param int $previous Revision trước khi claim.
     * @return bool
     */
    public static function release_revision_claim($bot_id, $claimed, $previous) {
        global $wpdb;

        $bot_id   = (int) $bot_id;
        $claimed  = (int) $claimed;
        $previous = (int) $previous;

        if ($bot_id <= 0 || $claimed < 1) {
            return false;
        }

        if (
            !isset($wpdb) || !is_object($wpdb)
            || !method_exists($wpdb, 'prepare') || !method_exists($wpdb, 'query')
        ) {
            return false;
        }

        $table = self::revision_table();
        $result = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET revision = %d, updated_at = NOW() WHERE bot_id = %s AND revision = %d",
            $previous,
            (string) $bot_id,
            $claimed
        ));

        return ($result !== false && (string) $wpdb->last_error === '');
    }

    /**
     * Lấy giá bot cho 1 bot ID.
     *
     * Dùng CHUNG normalize_price() với webhook: giá 0/âm/NaN/array/rác/vượt
     * MAX_PRICE hoặc lẻ quá số chữ số thập phân đều bị từ chối.
     * Mọi response lỗi => ['ok' => false].
     */
    private static function fetch_bot_price($bot_id, $client = null) {
        if (null === $client) {
            $client = new MBQ_API_Client();
        }

        $response = $client->get_product($bot_id);

        if (!is_array($response)) {
            return ['ok' => false, 'error' => 'Phản hồi API không hợp lệ.'];
        }

        if (!empty($response['error'])) {
            $detail = isset($response['detail']) ? (string) $response['detail'] : 'Lỗi API không xác định.';
            return ['ok' => false, 'error' => $detail];
        }

        $raw = array_key_exists('price', $response) ? $response['price'] : null;
        $normalized = self::normalize_price($raw);

        if ($normalized === null) {
            return ['ok' => false, 'error' => 'Giá trả về không hợp lệ (phải là số dương, tối đa ' . self::MAX_PRICE . ').'];
        }

        // Missing/null revision is legacy; malformed revision must fail.
        $revision = array_key_exists('revision', $response)
            ? self::normalize_revision($response['revision'])
            : null;
        if (isset($response['revision']) && $revision === null) {
            return ['ok' => false, 'error' => 'Revision trả về không hợp lệ.'];
        }

        return [
            'ok'           => true,
            'price'        => (float) $normalized,
            'price_string' => $normalized,
            'revision'     => $revision,
        ];
    }

    /**
     * So sánh 2 giá sau chuẩn hóa số.
     */
    private static function prices_equal($a, $b) {
        return abs((float) $a - (float) $b) < 0.0001;
    }

    /* ---------------------------------------------------------------------
     * Apply giá (CHỈ gọi từ handle_apply — không dùng cho preview)
     * ------------------------------------------------------------------- */

    /**
     * Đọc giá neo của sản phẩm.
     *
     * Thứ tự: meta `_mbq_price_anchor` → regular_price hiện tại.
     * Bản ghi cũ chưa có meta sẽ nhận regular_price làm neo ở lần đầu, nên
     * hành vi hiển thị không đổi so với trước khi có meta này.
     *
     * Meta đã tồn tại nhưng không phải số dương: KHÔNG ghi đè (giá neo gốc
     * không thể phục hồi), chỉ dùng regular_price làm mốc so sánh tạm.
     *
     * @param WC_Product $product Sản phẩm hoặc biến thể.
     * @return array{value:float,has:bool,valid:bool}
     */
    private static function read_anchor($product) {
        $raw = $product->get_meta(self::ANCHOR_META, true);
        $has = ($raw !== '' && $raw !== null && $raw !== false);

        if ($has) {
            $value = is_numeric($raw) ? (float) $raw : 0.0;
            if (is_finite($value) && $value > 0) {
                return ['value' => $value, 'has' => true, 'valid' => true, 'raw' => (string) $raw];
            }
            return [
                'value' => (float) $product->get_regular_price(),
                'has'   => true,
                'valid' => false,
                'raw'   => (string) $raw,
            ];
        }

        return [
            'value' => (float) $product->get_regular_price(),
            'has'   => false,
            'valid' => true,
            'raw'   => '',
        ];
    }

    /**
     * Tính giá đích theo quy tắc chung (không ghi DB).
     *
     * @param WC_Product $product   Sản phẩm hoặc biến thể.
     * @param float      $bot_price Giá bot đã validate > 0.
     * @param array|null $anchor    Kết quả self::resolve_anchor(); null = đọc từ object.
     * @return array
     */
    private static function compute_price_target($product, $bot_price, $anchor = null) {
        if (!is_array($anchor)) {
            $anchor = self::read_anchor($product);
        }

        $anchor_value = $anchor['value'];

        // Không xác định được neo dương: dùng giá bot làm mốc so sánh tạm,
        // nhưng KHÔNG đổi trạng thái "đã có meta" (meta cũ bất biến).
        if (!is_finite($anchor_value) || $anchor_value <= 0) {
            $anchor_value = $bot_price;
        }

        $formatted_anchor = self::format_price($anchor_value);
        $formatted_bot    = self::format_price($bot_price);

        if ($bot_price < $anchor_value) {
            // Bán dưới giá neo → hiện gạch ngang neo, bán giá bot.
            $target_regular = $formatted_anchor;
            $target_sale    = $formatted_bot;
        } else {
            // Bot >= neo: WooCommerce không cho sale >= regular. Ghi regular =
            // bot và xoá sale để giá bán đúng bằng bot; neo cũ vẫn trong meta.
            $target_regular = $formatted_bot;
            $target_sale    = '';
        }

        return [
            'regular'      => $target_regular,
            'sale'         => $target_sale,
            'anchor'       => $formatted_anchor,
            'anchor_value' => $anchor_value,
            'anchor_has'   => !empty($anchor['has']),
            'anchor_valid' => !isset($anchor['valid']) || $anchor['valid'],
        ];
    }

    /**
     * Xác định giá neo từ DB (nguồn sự thật), không từ cache object.
     *
     * Dùng ngay sau khi đã có khoá và reload, để mọi bước sau (tính giá đích,
     * ghi neo, verify) cùng nhìn một giá trị.
     *
     * @param WC_Product $product Đã reload.
     * @return array{value:float,has:bool,valid:bool,raw:string}
     * @throws MBQ_Price_Sync_Read_Error Khi không đọc được meta từ DB.
     */
    private static function resolve_anchor($product) {
        $id  = (int) $product->get_id();
        $raw = self::read_meta_fresh($id, self::ANCHOR_META, $product);

        if ($raw === '') {
            return [
                'value' => (float) $product->get_regular_price(),
                'has'   => false,
                'valid' => true,
                'raw'   => '',
            ];
        }

        $value = is_numeric($raw) ? (float) $raw : 0.0;
        if (is_finite($value) && $value > 0) {
            return ['value' => $value, 'has' => true, 'valid' => true, 'raw' => $raw];
        }

        return [
            'value' => (float) $product->get_regular_price(),
            'has'   => true,
            'valid' => false,
            'raw'   => $raw,
        ];
    }

    /**
     * Đọc meta trực tiếp từ DB, bỏ qua cache của WordPress.
     *
     * get_post_meta() có thể trả bản cache cũ (object cache / meta cache)
     * trong cùng request — không đủ tin cậy để verify sau save, đặc biệt khi
     * một tiến trình khác vừa ghi. Đọc thẳng $wpdb là nguồn sự thật.
     *
     * QUAN TRỌNG — lỗi đọc KHÁC với "không có meta":
     * wpdb::get_var() trả `null` cho cả hai trường hợp (không có dòng, và
     * query thất bại). Nếu ta quy `null` thành '' thì một lần DB lỗi tạm thời
     * sẽ bị hiểu là "chưa có giá neo" → ghi đè giá neo gốc khi DB hồi phục.
     * Vì vậy mọi lỗi đọc đều ném self::Read_Error và caller phải fail-closed.
     *
     * Fallback (get_post_meta / object) CHỈ dùng khi thực sự không có $wpdb
     * (môi trường unit test) — không bao giờ dùng khi $wpdb có mặt mà lỗi.
     *
     * @param int             $post_id
     * @param string          $key
     * @param WC_Product|null $fallback_product
     * @return string Giá trị đã lưu; '' chỉ khi DB xác nhận KHÔNG có meta.
     * @throws Read_Error Khi không đọc được DB (lỗi truy vấn).
     */
    private static function read_meta_fresh($post_id, $key, $fallback_product = null) {
        global $wpdb;

        if (isset($wpdb) && is_object($wpdb) && method_exists($wpdb, 'get_var') && !empty($wpdb->postmeta)) {
            // wpdb::query() trả false mà KHÔNG đặt last_error khi kết nối
            // chưa sẵn sàng (ready=false) — cũng là lỗi, không phải "không có".
            if (property_exists($wpdb, 'ready') && !$wpdb->ready) {
                throw new MBQ_Price_Sync_Read_Error('db_not_ready');
            }

            // Xóa last_error trước khi đọc: nếu không, một lỗi từ query trước
            // trong cùng request sẽ bị hiểu nhầm là lỗi của lần đọc này.
            if (property_exists($wpdb, 'last_error')) {
                $wpdb->last_error = '';
            }

            $value = $wpdb->get_var($wpdb->prepare(
                "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id ASC LIMIT 1",
                (int) $post_id,
                (string) $key
            ));

            // Lỗi truy vấn: last_error được wpdb đặt trong query(); get_var()
            // trả null nhưng đó là LỖI, không phải "không có meta".
            if (property_exists($wpdb, 'last_error') && (string) $wpdb->last_error !== '') {
                throw new MBQ_Price_Sync_Read_Error('db_read_failed');
            }

            return ($value === null) ? '' : (string) $value;
        }

        if (function_exists('get_post_meta')) {
            $value = get_post_meta((int) $post_id, (string) $key, true);
            return is_scalar($value) ? (string) $value : '';
        }

        if ($fallback_product instanceof WC_Product && method_exists($fallback_product, 'get_meta')) {
            $value = $fallback_product->get_meta((string) $key, true);
            return is_scalar($value) ? (string) $value : '';
        }

        return '';
    }

    /**
     * Đọc trạng thái đã lưu thật (DB, không cache) để verify sau save.
     *
     * @param int             $post_id
     * @param WC_Product|null $product
     * @return array
     * @throws MBQ_Price_Sync_Read_Error Khi không đọc được DB.
     */
    private static function read_persisted_price_state($post_id, $product = null) {
        $post_id = (int) $post_id;

        return [
            'regular'   => self::read_meta_fresh($post_id, '_regular_price', $product),
            'sale'      => self::read_meta_fresh($post_id, '_sale_price', $product),
            'price'     => self::read_meta_fresh($post_id, '_price', $product),
            'date_from' => self::read_meta_fresh($post_id, '_sale_price_dates_from', $product),
            'date_to'   => self::read_meta_fresh($post_id, '_sale_price_dates_to', $product),
            'anchor'    => self::read_meta_fresh($post_id, self::ANCHOR_META, $product),
        ];
    }

    /**
     * Trạng thái meta ngày sale coi như "không có lịch sale".
     * WooCommerce cũ có thể để lại '0' cho ngày không đặt.
     */
    private static function date_is_absent($value) {
        $value = (string) $value;
        return ($value === '' || $value === '0');
    }

    /**
     * So khớp giá đã lưu với giá đích (so sánh số, không so chuỗi).
     */
    private static function persisted_price_matches($stored, $expected) {
        if ($expected === '') {
            return ($stored === '');
        }
        if ($stored === '') {
            return false;
        }
        return abs((float) $stored - (float) $expected) < 0.0001;
    }

    /**
     * Cập nhật bảng tra cứu giá sau khi ghi `_price` trực tiếp.
     *
     * WooCommerce core làm việc này trong wc_apply_sale_state_for_product();
     * nếu bỏ qua, lọc/sắp xếp theo giá ở shop có thể trả dữ liệu cũ.
     */
    private static function refresh_lookup_table($post_id) {
        if (!class_exists('WC_Data_Store')) {
            return;
        }

        $data_store = WC_Data_Store::load('product');
        if (is_object($data_store) && method_exists($data_store, 'has_callable') && $data_store->has_callable('refresh_product_lookup_table')) {
            $data_store->refresh_product_lookup_table((int) $post_id);
        }
    }

    /**
     * Xoá mọi cache đọc sản phẩm để lần wc_get_product() kế tiếp đọc DB thật.
     *
     * Cần cho đường Apply/webhook: hai request đồng thời có thể đang giữ 2
     * object sản phẩm khác nhau; nếu chỉ dùng object cũ, request sau ghi đè
     * bằng dữ liệu đã lỗi thời.
     */
    public static function invalidate_product_read_caches($post_id) {
        $post_id = (int) $post_id;

        if (function_exists('clean_post_cache')) {
            clean_post_cache($post_id);
        }

        if (function_exists('wp_cache_delete')) {
            wp_cache_delete($post_id, 'post_meta');
        }

        // Product instance cache (WooCommerce 10.5+, feature flag).
        if (function_exists('wc_get_container') && class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
            try {
                if (\Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled('product_instance_caching')) {
                    $cache = wc_get_container()->get(\Automattic\WooCommerce\Internal\Caches\ProductCache::class);
                    if (is_object($cache) && method_exists($cache, 'remove')) {
                        $cache->remove($post_id);
                    }
                }
            } catch (\Throwable $e) {
                // Không có container/cache: bỏ qua, DB readback vẫn là nguồn sự thật.
            }
        }
    }

    /**
     * Tải lại sản phẩm từ DB sau khi đã vô hiệu cache.
     *
     * @param WC_Product $product Object hiện có (dùng làm fallback).
     * @return WC_Product|false
     */
    private static function reload_product($product) {
        if (!$product instanceof WC_Product) {
            return false;
        }

        $id = (int) $product->get_id();
        if ($id <= 0) {
            return $product;
        }

        self::invalidate_product_read_caches($id);

        if (!function_exists('wc_get_product')) {
            return $product;
        }

        $fresh = wc_get_product($id);
        return ($fresh instanceof WC_Product) ? $fresh : false;
    }

    /**
     * Khoá đồng bộ theo từng sản phẩm, xuyên tiến trình.
     *
     * Dùng MySQL GET_LOCK (không cần bảng mới). GET_LOCK là phạm vi SERVER,
     * không phải phạm vi database — hai site/staging dùng chung MySQL sẽ tranh
     * nhau nếu tên khoá chỉ dựa vào post ID. Vì vậy tên khoá gồm hash của
     * (DB name + table prefix), giới hạn 64 ký tự của MySQL.
     *
     * @param int $post_id
     * @return array{ok:bool,name:string,error?:string}
     */
    public static function acquire_product_lock($post_id) {
        global $wpdb;

        $scope = 'default';
        if (isset($wpdb) && is_object($wpdb)) {
            $db_name = isset($wpdb->dbname) ? (string) $wpdb->dbname : '';
            $prefix  = isset($wpdb->prefix) ? (string) $wpdb->prefix : '';
            $scope   = substr(md5($db_name . '|' . $prefix), 0, 12);
        }

        $name = 'mbq_price_' . $scope . '_' . (int) $post_id;

        // Không có DB: KHÔNG được coi là "đã khoá thành công". Chỉ đường
        // low-level apply_price_rule() mới được chạy không DB (để unit test
        // mock hoạt động); entrypoint thật sync_product_price() phải fail.
        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'get_var')) {
            return [
                'ok'        => false,
                'name'      => $name,
                'retryable' => true,
                'no_db'     => true,
                'error'     => 'Không có database để khoá đồng bộ; thử lại sau.',
            ];
        }

        $timeout = 5;
        $result  = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, $timeout));

        if ((string) $result === '1') {
            return ['ok' => true, 'name' => $name];
        }

        // '0' = hết thời gian chờ (đang bận). NULL/false = lỗi hạ tầng.
        if ((string) $result === '0') {
            return [
                'ok'        => false,
                'name'      => $name,
                'retryable' => true,
                'error'     => 'Sản phẩm đang được đồng bộ bởi tiến trình khác, thử lại sau.',
            ];
        }

        return [
            'ok'        => false,
            'name'      => $name,
            'retryable' => true,
            'error'     => 'Không lấy được khoá đồng bộ (lỗi hệ thống), thử lại sau.',
        ];
    }

    /**
     * Nhả khoá. Luôn gọi trong finally để không rò khoá khi có exception.
     *
     * @param string $name
     */
    public static function release_product_lock($name) {
        global $wpdb;

        if ($name === '' || !isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'get_var')) {
            return;
        }

        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
    }

    /**
     * Khoá theo BOT ID, bao trọn "claim revision + ghi giá".
     *
     * VÌ SAO CẦN, ngoài khoá theo sản phẩm:
     * `claim_revision()` và `sync_product_price()` là hai bước riêng. Khoá theo
     * sản phẩm chỉ bảo đảm hai lần GHI không chạy cùng lúc — nó không bảo đảm
     * thứ tự REVISION. Kịch bản hỏng thật:
     *
     *   A claim revision 10 → bị chậm trước khi lấy khoá sản phẩm
     *   B claim revision 11 → lấy khoá, ghi giá 11, nhả khoá
     *   A lấy khoá, ghi giá 10          ← giá cuối cùng là của revision 10!
     *
     * Bộ đếm trong bảng vẫn là 11, nhưng giá trên site là của 10. Đúng cái lỗi
     * mà cổng revision sinh ra để chặn.
     *
     * Giữ khoá theo Bot ID trong suốt claim + fan-out khiến thứ tự claim trùng
     * thứ tự ghi: request nào claim sau thì ghi sau. Khoá sản phẩm vẫn giữ
     * nguyên làm lớp bảo vệ thứ hai (Apply, và các đường ghi khác).
     *
     * @param int $bot_id
     * @return array{ok:bool,name:string,error?:string,retryable?:bool}
     */
    public static function acquire_bot_lock($bot_id) {
        global $wpdb;

        // GET_LOCK có phạm vi SERVER MySQL, không phải phạm vi database. Nếu
        // tên khoá chỉ gồm Bot ID thì staging và production dùng chung MySQL
        // sẽ chặn nhau dù khác database. Thêm hash (dbname|prefix) giống khoá
        // sản phẩm để tách phạm vi.
        $scope = 'default';
        if (isset($wpdb) && is_object($wpdb)) {
            $db_name = isset($wpdb->dbname) ? (string) $wpdb->dbname : '';
            $prefix  = isset($wpdb->prefix) ? (string) $wpdb->prefix : '';
            $scope   = substr(md5($db_name . '|' . $prefix), 0, 12);
        }

        $name = 'mbq_bot_' . $scope . '_' . (int) $bot_id;

        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'get_var')) {
            return [
                'ok'        => false,
                'name'      => $name,
                'retryable' => true,
                'error'     => 'Không có database để khoá đồng bộ theo Bot ID.',
            ];
        }

        $result = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, 10));

        if ((string) $result === '1') {
            return ['ok' => true, 'name' => $name];
        }

        if ((string) $result === '0') {
            return [
                'ok'        => false,
                'name'      => $name,
                'retryable' => true,
                'error'     => 'Bot ID đang được đồng bộ bởi tiến trình khác, thử lại sau.',
            ];
        }

        return [
            'ok'        => false,
            'name'      => $name,
            'retryable' => true,
            'error'     => 'Không lấy được khoá theo Bot ID (lỗi hệ thống), thử lại sau.',
        ];
    }

    /**
     * Nhả khoá theo Bot ID.
     *
     * @param string $name
     */
    public static function release_bot_lock($name) {
        global $wpdb;

        if ($name === '' || !isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'get_var')) {
            return;
        }

        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
    }

    /**
     * Bảo đảm `_mbq_price_anchor` tồn tại và đã ghi thật TRƯỚC khi đổi
     * regular_price.
     *
     * Vì sao phải trước: nếu ghi regular trước rồi mới ghi neo mà bước neo
     * thất bại, giá neo gốc mất vĩnh viễn — không thể phục hồi.
     *
     * @param WC_Product $product Đã reload sau khoá.
     * @param array      $target  Kết quả compute_price_target().
     * @param array|null $anchor  Kết quả resolve_anchor() (đọc từ DB).
     * @return array{ok:bool,product?:WC_Product,changed?:bool,error?:string,status?:string,retryable?:bool}
     */
    private static function ensure_anchor($product, $target, $anchor = null) {
        $id = (int) $product->get_id();

        if (!is_array($anchor)) {
            try {
                $anchor = self::resolve_anchor($product);
            } catch (MBQ_Price_Sync_Read_Error $e) {
                return [
                    'ok'        => false,
                    'status'    => 'read_error',
                    'retryable' => true,
                    'error'     => 'Không đọc được giá neo từ database; đã dừng để tránh mất giá gốc.',
                ];
            }
        }

        $stored_raw = isset($anchor['raw']) ? (string) $anchor['raw'] : '';
        $stored_has = !empty($anchor['has']);

        if ($stored_has) {
            if (empty($anchor['valid'])) {
                // Meta rác: KHÔNG ghi đè (giữ nguyên văn), báo lỗi hành động được.
                // Không retryable: bot gọi lại cũng không thể sửa meta này.
                return [
                    'ok'        => false,
                    'status'    => 'invalid_anchor',
                    'retryable' => false,
                    'error'     => sprintf(
                        'Giá neo %s của sản phẩm #%d không hợp lệ (%s). Cần sửa hoặc xoá meta này trước khi đồng bộ để không mất giá gốc.',
                        self::ANCHOR_META,
                        $id,
                        substr($stored_raw, 0, 40)
                    ),
                ];
            }

            return ['ok' => true, 'product' => $product, 'changed' => false];
        }

        // Chưa có neo: ghi neo trước, verify, rồi mới cho phép đổi giá.
        $product->update_meta_data(self::ANCHOR_META, $target['anchor']);

        try {
            $product->save();
        } catch (\Throwable $e) {
            return [
                'ok'              => false,
                'status'          => 'error',
                'retryable'       => true,
                'write_attempted' => true,
                'error'           => 'Không ghi được giá neo (lỗi hệ thống); đã dừng để tránh mất giá gốc.',
            ];
        }

        try {
            $verified = self::read_meta_fresh($id, self::ANCHOR_META, $product);
        } catch (MBQ_Price_Sync_Read_Error $e) {
            // Không xác nhận được neo đã ghi → coi như thất bại, không đi tiếp.
            // save() đã chạy nên phải coi là có ghi một phần.
            return [
                'ok'              => false,
                'status'          => 'read_error',
                'retryable'       => true,
                'write_attempted' => true,
                'error'           => 'Không đọc lại được giá neo từ database; đã dừng để tránh mất giá gốc.',
            ];
        }

        if (!self::persisted_price_matches($verified, $target['anchor'])) {
            return [
                'ok'              => false,
                'status'          => 'error',
                'retryable'       => true,
                'write_attempted' => true,
                'error'           => sprintf(
                    'Giá neo chưa ghi được vào DB cho sản phẩm #%d; đã dừng để tránh mất giá gốc.',
                    $id
                ),
            ];
        }

        return ['ok' => true, 'product' => $product, 'changed' => true];
    }

    /**
     * Quy tắc giá DUY NHẤT, dùng chung cho webhook sync-price và công cụ Apply.
     *
     * Nghiệp vụ:
     * - Bot là nguồn giá bán thực tế → giá hiển thị/thanh toán luôn = giá bot.
     * - Giá neo (regular_price) là mốc so sánh để hiện gạch ngang và % tiết
     *   kiệm, phải bảo toàn qua các lần đồng bộ. Một khi `_mbq_price_anchor`
     *   đã tồn tại và hợp lệ, KHÔNG BAO GIỜ ghi đè.
     *
     * Ba trường hợp:
     * 1. bot < neo  → regular = neo, sale = bot
     * 2. bot = neo  → regular = neo, sale = ''
     * 3. bot > neo  → regular = bot, sale = ''
     *
     * Ngày sale (date_on_sale_from/to) LUÔN bị xoá khi đồng bộ, kể cả khi giá
     * không đổi: bot là nguồn giá, một lịch sale cũ có thể ghi đè `_price`
     * (Action Scheduler / cron wc_scheduled_sales) sau lần đồng bộ này.
     *
     * Hàm này chỉ ghi qua WC CRUD + save(), không tự verify readback —
     * webhook/Apply phải dùng self::sync_product_price() để có verify.
     *
     * @param WC_Product $product   Sản phẩm hoặc biến thể.
     * @param float      $bot_price Giá bán thật từ bot, đã validate > 0.
     * @return array{changed:bool,ok:bool,old?:float,new?:float,anchor?:float,error?:string}
     */
    public static function apply_price_rule($product, $bot_price) {
        if (!$product instanceof WC_Product) {
            return ['changed' => false, 'ok' => false, 'error' => 'Không phải sản phẩm WooCommerce.'];
        }

        $bot_price = (float) $bot_price;
        if (!is_finite($bot_price) || $bot_price <= 0 || $bot_price > self::MAX_PRICE) {
            return ['changed' => false, 'ok' => false, 'error' => 'Giá bot không hợp lệ.'];
        }

        $old_price = (float) $product->get_price();

        // Neo đọc từ DB (nguồn sự thật) — cùng giá trị dùng để tính giá đích,
        // ghi neo và verify, nên không thể lệch giữa các bước.
        // Lỗi đọc DB phải fail-closed TRƯỚC mọi thao tác ghi: nếu coi lỗi đọc
        // là "chưa có neo", lần đồng bộ sẽ ghi đè giá neo gốc khi DB hồi phục.
        try {
            $anchor = self::resolve_anchor($product);
        } catch (MBQ_Price_Sync_Read_Error $e) {
            return [
                'changed'   => false,
                'ok'        => false,
                'status'    => 'read_error',
                'retryable' => true,
                'error'     => 'Không đọc được giá neo từ database; đã dừng để tránh mất giá gốc.',
            ];
        }

        $target = self::compute_price_target($product, $bot_price, $anchor);

        // BƯỚC 1: bảo đảm neo tồn tại và đã ghi thật TRƯỚC khi đổi regular.
        // Nếu bước này không xác nhận được, dừng — không được đánh đổi giá gốc.
        $anchor_check = self::ensure_anchor($product, $target, $anchor);
        if (empty($anchor_check['ok'])) {
            return [
                'changed'   => false,
                'ok'        => false,
                'status'    => isset($anchor_check['status']) ? $anchor_check['status'] : 'error',
                'retryable' => !empty($anchor_check['retryable']),
                // Neo có thể đã ghi một phần trước khi lỗi → caller phải purge.
                'write_attempted' => !empty($anchor_check['write_attempted']),
                'error'     => isset($anchor_check['error']) ? $anchor_check['error'] : 'Không bảo đảm được giá neo.',
            ];
        }
        $anchor_written = !empty($anchor_check['changed']);

        $current_regular = (string) $product->get_regular_price();
        $current_sale    = (string) $product->get_sale_price();

        $price_ok   = self::prices_equal($old_price, $bot_price);
        $regular_ok = self::prices_equal($current_regular, $target['regular']);
        $sale_ok    = self::prices_equal((float) $current_sale, (float) $target['sale'])
            && (($current_sale === '') === ($target['sale'] === ''));

        // Ngày sale còn tồn tại → phải xoá để lịch sale cũ không ghi đè.
        $dates_present = false;
        if (method_exists($product, 'get_date_on_sale_from')) {
            $dates_present = (bool) $product->get_date_on_sale_from('edit')
                || (bool) $product->get_date_on_sale_to('edit');
        }

        if ($price_ok && $regular_ok && $sale_ok && !$dates_present) {
            return [
                'changed' => $anchor_written,
                'ok'      => true,
                'old'     => $old_price,
                'new'     => $bot_price,
                'anchor'  => (float) $target['anchor_value'],
                'target'  => $target,
            ];
        }

        $product->set_regular_price($target['regular']);
        $product->set_sale_price($target['sale']);

        if (method_exists($product, 'set_date_on_sale_from')) {
            $product->set_date_on_sale_from(null);
            $product->set_date_on_sale_to(null);
        }

        // Giữ giá đang bán đúng bằng bot trong bộ nhớ; _price thật do WC
        // tính lại khi regular/sale/date thay đổi (handle_updated_props).
        if (method_exists($product, 'set_price')) {
            $product->set_price(self::format_price($bot_price));
        }

        try {
            $product->save();
        } catch (\Throwable $e) {
            // save() có thể đã ghi MỘT PHẦN trước khi ném lỗi (WP update_post_meta
            // chạy nhiều câu lệnh: regular, sale, dates, neo...). Vì vậy đây
            // KHÔNG phải "không thay đổi gì": báo write_attempted để caller
            // purge cache, nếu không storefront giữ giá cũ vĩnh viễn.
            // Không đưa message gốc ra ngoài: có thể chứa SQL/đường dẫn/secret.
            return [
                'changed'         => false,
                'ok'              => false,
                'status'          => 'error',
                'retryable'       => true,
                'write_attempted' => true,
                'error'           => 'Lưu sản phẩm thất bại (lỗi hệ thống).',
            ];
        }

        return [
            'changed' => true,
            'ok'      => true,
            'old'     => $old_price,
            'new'     => $bot_price,
            'anchor'  => (float) $target['anchor_value'],
            'target'  => $target,
        ];
    }

    /**
     * Áp giá + verify readback. Đây là entrypoint DUY NHẤT cho webhook/Apply.
     *
     * Không bao giờ báo thành công khi:
     * - sản phẩm không tải được / kiểu giá do biến thể khác quyết định;
     * - save() ném exception;
     * - readback (regular/sale/date/_price/anchor) không khớp giá trị đích.
     *
     * Toàn bộ phần ghi chạy dưới khoá theo sản phẩm (GET_LOCK), và sản phẩm
     * được vô hiệu cache + tải lại SAU khi có khoá — nếu không, hai request
     * đồng thời sẽ ghi đè nhau bằng object đã lỗi thời.
     *
     * @param WC_Product $product
     * @param float      $bot_price
     * @return array{ok:bool,changed:bool,status:string,old?:float,new?:float,error?:string,note?:string,retryable?:bool}
     */
    public static function sync_product_price($product, $bot_price) {
        if (!$product instanceof WC_Product) {
            return [
                'ok'        => false,
                'changed'   => false,
                'status'    => 'error',
                'retryable' => false,
                'error'     => 'Không tải được sản phẩm.',
            ];
        }

        // Giá của variable/grouped do biến thể con quyết định; ghi regular/sale
        // lên cha không đổi _price. Báo skip rõ ràng thay vì "thành công" giả.
        if (method_exists($product, 'is_type') && ($product->is_type('variable') || $product->is_type('grouped'))) {
            return [
                'ok'        => false,
                'changed'   => false,
                'status'    => 'skipped',
                'retryable' => false,
                'note'      => 'Giá sản phẩm variable/grouped do biến thể con quyết định; hãy gán bot ID cho biến thể.',
            ];
        }

        $post_id = (int) $product->get_id();
        if ($post_id <= 0) {
            return [
                'ok'        => false,
                'changed'   => false,
                'status'    => 'error',
                'retryable' => false,
                'error'     => 'Sản phẩm không có ID hợp lệ.',
            ];
        }

        $lock = self::acquire_product_lock($post_id);
        if (empty($lock['ok'])) {
            return [
                'ok'        => false,
                'changed'   => false,
                'status'    => 'locked',
                'retryable' => true,
                'error'     => $lock['error'],
            ];
        }

        try {
            // SAU khoá: vô hiệu cache và tải lại object từ DB. Object truyền
            // vào có thể đã cũ do request khác vừa ghi.
            $fresh = self::reload_product($product);
            if (!$fresh instanceof WC_Product) {
                return [
                    'ok'        => false,
                    'changed'   => false,
                    'status'    => 'error',
                    'retryable' => true,
                    'error'     => 'Không tải lại được sản phẩm từ database.',
                ];
            }

            return self::apply_and_verify($fresh, (float) $bot_price);
        } finally {
            self::release_product_lock($lock['name']);
        }
    }

    /**
     * Phần ghi + verify, chỉ chạy khi đã có khoá sản phẩm.
     *
     * @param WC_Product $product   Object vừa reload sau khoá.
     * @param float      $bot_price
     * @return array
     */
    private static function apply_and_verify($product, $bot_price) {
        $id = (int) $product->get_id();

        $result = self::apply_price_rule($product, $bot_price);

        // Purge khi ĐÃ CỐ GHI, không chỉ khi `changed`:
        // save() có thể ghi một phần rồi ném lỗi (regular/sale/dates/neo là
        // nhiều câu lệnh riêng). Nếu chỉ purge theo `changed`, cache sẽ giữ
        // giá cũ vĩnh viễn dù DB đã đổi — đúng lỗi Reviewer nêu.
        // Dedup theo ID trong self::purge_product_cache() nên không purge lặp.
        $write_attempted = !empty($result['changed']) || !empty($result['write_attempted']);
        if ($write_attempted) {
            self::purge_product_cache($product);
        }

        if (empty($result['ok'])) {
            return [
                'ok'        => false,
                'changed'   => !empty($result['changed']),
                'status'    => isset($result['status']) ? $result['status'] : 'error',
                'retryable' => !empty($result['retryable']),
                'error'     => isset($result['error']) ? $result['error'] : 'Áp giá thất bại.',
            ];
        }

        $target = isset($result['target']) ? $result['target'] : self::compute_price_target($product, $bot_price);
        $expected_price = self::format_price($bot_price);

        // Đọc thẳng DB: get_post_meta() có thể trả cache cũ trong request.
        // Lỗi đọc KHÔNG được coi là "dữ liệu trống" — nếu vậy sẽ báo lệch giá
        // hoặc (tệ hơn) cho qua với trạng thái sai. Fail-closed, retryable.
        try {
            $state = self::read_persisted_price_state($id, $product);
        } catch (MBQ_Price_Sync_Read_Error $e) {
            return [
                'ok'        => false,
                'changed'   => !empty($result['changed']),
                'status'    => 'read_error',
                'retryable' => true,
                'error'     => 'Không đọc lại được giá từ database để xác nhận; coi như chưa hoàn tất.',
            ];
        }

        $regular_ok = self::persisted_price_matches($state['regular'], $target['regular']);
        $sale_ok    = self::persisted_price_matches($state['sale'], $target['sale']);
        $price_ok   = self::persisted_price_matches($state['price'], $expected_price);
        $dates_ok   = (self::date_is_absent($state['date_from']) && self::date_is_absent($state['date_to']));
        // Neo phải có thật trong DB và khớp giá trị dùng để tính toán.
        $anchor_ok  = self::persisted_price_matches($state['anchor'], $target['anchor']);

        // _price không được WC ghi lại khi chỉ prop `price` đổi. Sửa đúng
        // cách WooCommerce core xử lý trong wc_apply_sale_state_for_product():
        // set_price() + ghi meta _price trực tiếp, rồi verify lại.
        $price_repaired = false;
        if (!$price_ok && $regular_ok && $sale_ok && $dates_ok) {
            $product->set_price($expected_price);
            update_post_meta($id, '_price', $expected_price);
            self::refresh_lookup_table($id);
            try {
                $state    = self::read_persisted_price_state($id, $product);
                $price_ok = self::persisted_price_matches($state['price'], $expected_price);
                $price_repaired = $price_ok;
            } catch (MBQ_Price_Sync_Read_Error $e) {
                return [
                    'ok'        => false,
                    'changed'   => !empty($result['changed']),
                    'status'    => 'read_error',
                    'retryable' => true,
                    'error'     => 'Không xác nhận được _price sau khi sửa; coi như chưa hoàn tất.',
                ];
            }
            if ($price_repaired) {
                self::purge_product_cache($product);
            }
        }

        if (!$regular_ok || !$sale_ok || !$price_ok || !$dates_ok || !$anchor_ok) {
            return [
                'ok'        => false,
                'changed'   => !empty($result['changed']) || $price_repaired,
                'status'    => 'error',
                'retryable' => true,
                'old'       => isset($result['old']) ? $result['old'] : null,
                'new'       => $bot_price,
                'error'     => sprintf(
                    'Đọc lại dữ liệu không khớp (regular %s/%s, sale %s/%s, _price %s/%s, anchor %s/%s, dates %s).',
                    $state['regular'],
                    $target['regular'],
                    $state['sale'] === '' ? '(rỗng)' : $state['sale'],
                    $target['sale'] === '' ? '(rỗng)' : $target['sale'],
                    $state['price'] === '' ? '(rỗng)' : $state['price'],
                    $expected_price,
                    $state['anchor'] === '' ? '(rỗng)' : $state['anchor'],
                    $target['anchor'],
                    $dates_ok ? 'đã xoá' : 'còn tồn tại'
                ),
            ];
        }

        $did_change = !empty($result['changed']) || $price_repaired;

        return [
            'ok'        => true,
            'changed'   => $did_change,
            'status'    => $did_change ? 'updated' : 'unchanged',
            'retryable' => false,
            'old'       => isset($result['old']) ? $result['old'] : null,
            'new'       => $bot_price,
        ];
    }

    /**
     * Xoá cache cho đúng sản phẩm liên quan (không xoá toàn site).
     *
     * Gồm: transient WooCommerce của chính nó + sản phẩm cha, và cache WP
     * Rocket của trang sản phẩm cha. Chỉ chạy khi giá thực sự đổi.
     *
     * Mỗi ID chỉ purge 1 lần trong 1 request: nhiều biến thể cùng cha (hoặc
     * cùng bot ID) không lặp lại lệnh xoá cache đắt tiền.
     *
     * @param WC_Product $product Sản phẩm hoặc biến thể vừa đổi giá.
     */
    public static function purge_product_cache($product) {
        if (!$product instanceof WC_Product) {
            return;
        }

        $ids = [(int) $product->get_id()];

        if ($product->is_type('variation')) {
            $parent_id = (int) $product->get_parent_id();
            if ($parent_id) {
                $ids[] = $parent_id;
            }
        }

        foreach (array_unique($ids) as $id) {
            if ($id <= 0 || isset(self::$purged_ids[$id])) {
                continue;
            }
            self::$purged_ids[$id] = true;

            wc_delete_product_transients($id);

            if (function_exists('rocket_clean_post')) {
                rocket_clean_post($id);
            }
        }
    }

    /**
     * Reset bộ nhớ dedup purge (chủ yếu cho test / request dài).
     */
    public static function reset_purge_memory() {
        self::$purged_ids = [];
    }


    /* ---------------------------------------------------------------------
     * Handler Apply (admin_post_mbq_price_sync)
     * ------------------------------------------------------------------- */

    public static function handle_apply() {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('Bạn không có quyền thực hiện thao tác này.', 403);
        }

        check_admin_referer(self::NONCE_ACTION, self::NONCE_FIELD);

        if (!class_exists('WooCommerce')) {
            wp_die('WooCommerce chưa được kích hoạt.');
        }

        // 43 bot ID x timeout 15s worst case => cho phép chạy dài.
        if (function_exists('set_time_limit')) {
            @set_time_limit(600);
        }

        self::reset_purge_memory();

        $data   = self::collect_records();
        $client = new MBQ_API_Client();
        $changes = [];
        $errors  = [];
        $changed_count = 0;
        $failed_count  = 0;
        $apply_no_revision = [];

        foreach ($data['invalid'] as $rec) {
            $failed_count++;
            $errors[] = [
                'bot_id'  => $rec['bot_id'],
                'post_id' => $rec['post_id'],
                'message' => $rec['note'],
            ];
        }

        foreach ($data['groups'] as $bot_id => $recs) {
            $price_result = self::fetch_bot_price($bot_id, $client);

            if (!$price_result['ok']) {
                $failed_count += count($recs);
                $errors[] = [
                    'bot_id'  => $bot_id,
                    'post_id' => 0,
                    'message' => sprintf(
                        'Lỗi API, bỏ qua toàn bộ %d bản ghi: %s',
                        count($recs),
                        $price_result['error']
                    ),
                ];
                continue;
            }

            // Cổng revision: bot API có revision thì dùng; KHÔNG có thì Apply
            // TUYỆT ĐỐI không được tự chế revision.
            //
            // Vì sao: nếu Apply tự claim previous+1, bộ đếm thành > 0. Từ đó
            // webhook legacy của bot production (chưa nâng cấp, không gửi
            // revision) sẽ bị từ chối 400 — đồng bộ giá đứt hoàn toàn chỉ vì
            // admin bấm Apply một lần. Đó là hồi quy do chính cổng revision
            // gây ra, không phải hành vi mong muốn.
            //
            // Đúng đắn: Apply không revision = một lần ghi legacy, giống hệt
            // webhook legacy. Không claim, không đụng bộ đếm. Nếu Bot ID đã
            // thật sự chuyển sang giao thức revision (bộ đếm > 0) thì Apply
            // không thể biết revision đúng → từ chối nhóm đó, để webhook lo.
            $revision    = isset($price_result['revision']) ? $price_result['revision'] : null;
            $no_revision = ($revision === null);

            // Khoá theo Bot ID lấy TRƯỚC khi đọc trạng thái giao thức.
            //
            // Cùng lý do như webhook: nếu đọc current NGOÀI khoá rồi mới lấy
            // khoá, có cửa sổ để webhook claim revision 1 chen vào giữa; Apply
            // tiếp tục ghi giá legacy đè lên giá mới. Đọc bên trong khoá thì
            // quyết định và thao tác ghi là một khối nguyên tử với webhook.
            $bot_lock = self::acquire_bot_lock($bot_id);

            if (empty($bot_lock['ok'])) {
                $failed_count += count($recs);
                $errors[] = [
                    'bot_id'  => $bot_id,
                    'post_id' => 0,
                    'message' => sprintf(
                        'Không lấy được khoá theo Bot ID, bỏ qua toàn bộ %d bản ghi: %s',
                        count($recs),
                        isset($bot_lock['error']) ? $bot_lock['error'] : 'lỗi hệ thống'
                    ),
                ];
                continue;
            }

            try {
                if ($no_revision) {
                    $current = self::get_current_revision($bot_id);

                    if ($current === null) {
                        $failed_count += count($recs);
                        $errors[] = [
                            'bot_id'  => $bot_id,
                            'post_id' => 0,
                            'message' => sprintf(
                                'Không đọc được revision hiện tại, bỏ qua toàn bộ %d bản ghi để tránh ghi đè giá mới.',
                                count($recs)
                            ),
                        ];
                        continue;
                    }

                    if ((int) $current > 0) {
                        // Bot ID đã dùng giao thức revision: Apply không có
                        // revision thì không được đoán.
                        $failed_count += count($recs);
                        $errors[] = [
                            'bot_id'  => $bot_id,
                            'post_id' => 0,
                            'message' => sprintf(
                                'Bot ID đã dùng giao thức revision (hiện tại %d) nhưng API không trả revision; bỏ qua %d bản ghi để không ghi đè giá mới. Cập nhật bot để gửi revision, hoặc dùng webhook.',
                                (int) $current,
                                count($recs)
                            ),
                        ];
                        continue;
                    }

                    // Bộ đếm = 0: bot chưa chuyển giao thức. Ghi legacy bình thường.
                    $apply_no_revision[] = (string) $bot_id;
                }

                // Chỉ claim khi THẬT SỰ có revision từ bot. Đường legacy
                // (bot chưa nâng cấp) đi thẳng vào ghi giá, không đụng bộ đếm
                // — nếu không sẽ tự nâng cấp giao thức hộ bot.
                $claim = null;

                if (!$no_revision) {
                    $claim = self::claim_revision($bot_id, $revision);

                    if (empty($claim['ok']) || $claim['status'] === 'error') {
                        $failed_count += count($recs);
                        $errors[] = [
                            'bot_id'  => $bot_id,
                            'post_id' => 0,
                            'message' => sprintf(
                                'Không claim được revision, bỏ qua toàn bộ %d bản ghi: %s',
                                count($recs),
                                $claim['error'] !== '' ? $claim['error'] : 'lỗi hệ thống'
                            ),
                        ];
                        continue;
                    }

                    if ($claim['status'] === 'stale') {
                        $failed_count += count($recs);
                        $errors[] = [
                            'bot_id'  => $bot_id,
                            'post_id' => 0,
                            'message' => sprintf(
                                'Revision %d không được áp dụng (%s; hiện tại %d), bỏ qua toàn bộ %d bản ghi.',
                                (int) $revision,
                                'cũ hơn bản đã áp dụng',
                                (int) $claim['claimed'],
                                count($recs)
                            ),
                        ];
                        continue;
                    }
                }

                // Duplicate vẫn được chạy lại để sửa bản ghi còn thiếu sau
                // lần ghi một phần. Giá đã đúng được bỏ qua, không save thừa.
                foreach ($recs as $rec) {
                    $product = $rec['product'];
                    if (!$product instanceof WC_Product) {
                        $failed_count++;
                        $errors[] = [
                            'bot_id'  => $bot_id,
                            'post_id' => $rec['post_id'],
                            'message' => 'Không thể tải sản phẩm từ database.',
                        ];
                        continue;
                    }

                    $result = self::sync_product_price($product, $price_result['price']);

                    if (empty($result['ok'])) {
                        $failed_count++;
                        $errors[] = [
                            'bot_id'  => $bot_id,
                            'post_id' => $rec['post_id'],
                            'message' => isset($result['error']) ? $result['error'] : (isset($result['note']) ? $result['note'] : 'Đồng bộ thất bại.'),
                        ];
                        continue;
                    }

                    if (!empty($result['changed'])) {
                        $changed_count++;
                        $changes[] = [
                            'bot_id'  => $bot_id,
                            'post_id' => $rec['post_id'],
                            'name'    => $rec['name'],
                            'old'     => $result['old'],
                            'new'     => $result['new'],
                        ];
                    }
                }

                // Giữ revision kể cả khi sync báo lỗi: DB có thể đã ghi một
                // phần. Retry cùng revision sẽ sửa tiếp; giá cũ vẫn bị chặn.
            } finally {
                self::release_bot_lock($bot_lock['name']);
            }

            continue;
        }

        update_option(self::LOG_OPTION, [
            'time'          => time(),
            'total_ids'     => count($data['groups']),
            'total_records' => $data['total_records'],
            'changed'       => $changed_count,
            'failed'        => $failed_count,
            'changes'       => array_slice($changes, 0, 200),
            'errors'        => array_slice($errors, 0, 200),
            'apply_no_revision' => array_slice($apply_no_revision, 0, 200),
        ], false);

        wp_safe_redirect(add_query_arg(
            ['page' => self::PAGE_SLUG, 'mbq_sync' => 'done'],
            admin_url('tools.php')
        ));
        exit;
    }

    /* ---------------------------------------------------------------------
     * Render trang Tools (preview — CHỈ ĐỌC)
     * ------------------------------------------------------------------- */

    public static function render_page() {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('Bạn không có quyền truy cập trang này.');
        }

        // Preview cũng gọi API (1 lần / bot ID) nên có thể chậm.
        if (function_exists('set_time_limit')) {
            @set_time_limit(600);
        }

        $data   = self::collect_records();
        $prices = [];
        foreach (array_keys($data['groups']) as $bot_id) {
            $prices[$bot_id] = self::fetch_bot_price($bot_id);
        }

        $groups_sorted = $data['groups'];
        uasort($groups_sorted, function ($a, $b) use ($prices) {
            return self::group_rank($a, $prices) <=> self::group_rank($b, $prices);
        });

        $log = get_option(self::LOG_OPTION, []);
        ?>
        <div class="wrap">
            <h1>Đồng bộ giá Bot</h1>

            <?php if (isset($_GET['mbq_sync']) && sanitize_text_field(wp_unslash($_GET['mbq_sync'])) === 'done') : ?>
                <div class="notice notice-success is-dismissible">
                    <p>Đồng bộ hoàn tất. Xem chi tiết kết quả ở mục "Lần chạy gần nhất" cuối trang.</p>
                </div>
            <?php endif; ?>

            <p>
                Quét toàn bộ sản phẩm và biến thể có gán <code>_mbq_bot_product_id</code>, so sánh giá hiện tại
                với giá trên Bot API. Khi mở trang này hệ thống <strong>chỉ đọc</strong> (mỗi Bot ID một lần gọi API —
                lần đầu có thể chậm vì mỗi lần gọi tối đa 15 giây). Nhấn nút bên dưới để áp dụng giá.
            </p>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="mbq_price_sync" />
                <?php wp_nonce_field(self::NONCE_ACTION, self::NONCE_FIELD); ?>
                <?php submit_button('Chạy đồng bộ ngay', 'primary', 'mbq_price_sync_submit', false); ?>
            </form>

            <h2>Xem trước (chưa lưu gì)</h2>
            <p>Tổng cộng: <strong><?php echo count($data['groups']); ?></strong> Bot ID,
               <strong><?php echo (int) $data['total_records']; ?></strong> bản ghi WP.</p>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th>Bot ID</th>
                        <th>Bản ghi WP</th>
                        <th>Giá WP hiện tại</th>
                        <th>Giá Bot</th>
                        <th>Trạng thái</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($data['invalid']) && empty($groups_sorted)) : ?>
                    <tr><td colspan="5">Không tìm thấy bản ghi nào có meta bot ID.</td></tr>
                <?php endif; ?>

                <?php foreach ($data['invalid'] as $rec) : ?>
                    <tr>
                        <td><?php echo $rec['bot_id'] !== '' ? esc_html($rec['bot_id']) : '(rỗng)'; ?></td>
                        <td>
                            <?php echo $rec['name'] !== '' ? esc_html($rec['name']) : sprintf('#%d', $rec['post_id']); ?><br />
                            <small><?php echo esc_html($rec['type']); ?> #<?php echo (int) $rec['post_id']; ?> &middot; Trạng thái: <?php echo esc_html(get_post_status($rec['post_id'])); ?></small>
                        </td>
                        <td>&mdash;</td>
                        <td>&mdash;</td>
                        <td><strong>LỖI DỮ LIỆU:</strong> <?php echo esc_html($rec['note']); ?></td>
                    </tr>
                <?php endforeach; ?>

                <?php foreach ($groups_sorted as $bot_id => $recs) : ?>
                    <?php
                    $price_result = $prices[$bot_id];
                    $is_dup = count($recs) > 1;
                    ?>
                    <?php foreach ($recs as $index => $rec) :
                        $product = $rec['product'];
                        $wp_price = ($product instanceof WC_Product) ? (float) $product->get_price() : 0.0;
                        $is_price_owner = !($product instanceof WC_Product)
                            || (!$product->is_type('variable') && !$product->is_type('grouped'));

                        if (!$price_result['ok']) {
                            $status = 'LỖI API';
                        } elseif (!$is_price_owner) {
                            $status = 'BỎ QUA';
                        } elseif (self::prices_equal($wp_price, $price_result['price'])) {
                            $status = 'KHỚP';
                        } else {
                            $status = 'LỆCH';
                        }
                        ?>
                        <tr>
                            <td>
                                <?php echo esc_html($bot_id); ?>
                                <?php if ($is_dup && 0 === $index) : ?>
                                    <br /><em>Cảnh báo: Bot ID dùng chung cho <?php echo count($recs); ?> bản ghi. Khi chạy đồng bộ, tất cả bản ghi sẽ nhận cùng giá.</em>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo esc_html($rec['name']); ?><br />
                                <small><?php echo esc_html($rec['type']); ?> #<?php echo (int) $rec['post_id']; ?> &middot; Trạng thái: <?php echo esc_html(get_post_status($rec['post_id'])); ?></small>
                            </td>
                            <td><?php echo wp_kses_post(wc_price($wp_price)); ?></td>
                            <td>
                                <?php if ($price_result['ok']) : ?>
                                    <?php echo wp_kses_post(wc_price($price_result['price'])); ?>
                                <?php else : ?>
                                    &mdash;
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($status === 'KHỚP') : ?>
                                    <strong style="color:#007200;">KHỚP</strong>
                                <?php elseif ($status === 'LỆCH') : ?>
                                    <strong style="color:#b32d2e;">LỆCH</strong>
                                <?php elseif ($status === 'BỎ QUA') : ?>
                                    <strong style="color:#996800;">BỎ QUA:</strong>
                                    Giá do biến thể con quyết định — hãy gán bot ID cho biến thể.
                                <?php else : ?>
                                    <strong style="color:#b32d2e;">LỖI API:</strong>
                                    <?php echo esc_html($price_result['error']); ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                </tbody>
            </table>

            <h2>Lần chạy gần nhất</h2>
            <?php if (empty($log) || !is_array($log)) : ?>
                <p>Chưa có lần chạy nào được ghi nhận.</p>
            <?php else : ?>
                <p>
                    Thời gian: <strong><?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), (int) $log['time'])); ?></strong>
                    &mdash; Tổng Bot ID: <strong><?php echo (int) $log['total_ids']; ?></strong>
                    &mdash; Tổng bản ghi: <strong><?php echo (int) $log['total_records']; ?></strong>
                    &mdash; Số bản ghi đổi giá: <strong><?php echo (int) $log['changed']; ?></strong>
                    <?php if (isset($log['failed'])) : ?>
                        &mdash; Số bản ghi lỗi: <strong><?php echo (int) $log['failed']; ?></strong>
                    <?php endif; ?>
                </p>

                <?php if (!empty($log['changes'])) : ?>
                    <h3>Các thay đổi</h3>
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th>Bot ID</th>
                                <th>Bản ghi WP</th>
                                <th>Giá cũ</th>
                                <th>Giá mới</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($log['changes'] as $change) : ?>
                            <tr>
                                <td><?php echo esc_html($change['bot_id']); ?></td>
                                <td>
                                    <?php echo esc_html($change['name']); ?>
                                    <small>(<?php echo esc_html__('ID', 'mbq-store'); ?> <?php echo (int) $change['post_id']; ?>)</small>
                                </td>
                                <td><?php echo wp_kses_post(wc_price($change['old'])); ?></td>
                                <td><?php echo wp_kses_post(wc_price($change['new'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

                <?php if (!empty($log['errors'])) : ?>
                    <h3>Lỗi</h3>
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th>Bot ID</th>
                                <th>Bản ghi WP</th>
                                <th>Thông báo</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($log['errors'] as $err) : ?>
                            <tr>
                                <td><?php echo esc_html($err['bot_id']); ?></td>
                                <td><?php echo !empty($err['post_id']) ? (int) $err['post_id'] : '&mdash;'; ?></td>
                                <td><?php echo esc_html($err['message']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

                <?php if (empty($log['changes']) && empty($log['errors'])) : ?>
                    <p>Không có thay đổi và không có lỗi.</p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Thứ tự nhóm: LỆCH (0) -> LỖI API/BỎ QUA (1) -> KHỚP (2).
     */
    private static function group_rank($recs, $prices) {
        $bot_id      = $recs[0]['bot_id'];
        $price_result = isset($prices[$bot_id]) ? $prices[$bot_id] : ['ok' => false];

        $rank = 2;
        foreach ($recs as $rec) {
            if (empty($price_result['ok'])) {
                return 1;
            }
            $product = $rec['product'];
            if (!$product instanceof WC_Product) {
                return 1;
            }
            if ($product->is_type('variable') || $product->is_type('grouped')) {
                return 1;
            }
            $wp_price  = (float) $product->get_price();
            if (!self::prices_equal($wp_price, $price_result['price'])) {
                return 0;
            }
        }
        return $rank;
    }
}
