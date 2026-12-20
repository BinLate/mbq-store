<?php
if (!defined('ABSPATH')) {
	exit;
}

/**
 * Guarded installer for verified Wordfence lock-page template content.
 * Native template logic, including the unlock form, is preserved byte for byte.
 */
final class MBQ_Wordfence_Override_Engine {
	const RECEIPT_OPTION = 'mbq_wordfence_override_receipt';
	const LOCKED_OUT_RECEIPT_OPTION = 'mbq_wordfence_locked_out_override_receipt';
	// Legacy reference only; compatibility is determined by verified template bytes.
	const SUPPORTED_VERSION = '9.1.1';
	const NATIVE_SHA256 = '271bf375d8e65e003a1514a8474c67b3b7ff40776beffd9706a2b69bed7f993c';
	const LOCKED_OUT_NATIVE_SHA256 = '02c0cc1109587429dfd6ad849bf0f2f8f52d04ecf80f5fdbe791cd35f4f2cecb';
	const OVERRIDE_MARKER_START = '<!-- MBQ Wordfence presentation: start -->';
	const OVERRIDE_MARKER_END = '<!-- MBQ Wordfence presentation: end -->';
	private static $updateLock = null;
	private static $shutdownRegistered = false;
	private static $lastLockFailure = '';

	/** Return why the most recent update lock acquisition failed. */
	public static function last_lock_failure() {
		return self::$lastLockFailure;
	}

	/** Acquire the template lock before WordPress starts replacing plugin files. */
	public static function begin_update($restoreBeforeUpdate = false) {
		self::$lastLockFailure = '';
		if (is_resource(self::$updateLock)) {
			if ($restoreBeforeUpdate && self::has_managed_receipts()) {
				if (self::prepare_update_with_lock()) {
					return true;
				}
				self::$lastLockFailure = 'restore_failed';
				self::end_update();
				return false;
			}
			return true;
		}
		$handle = self::acquire_lock();
		if (!$handle) {
			return false;
		}
		self::$updateLock = $handle;
		if (!self::$shutdownRegistered) {
			register_shutdown_function([__CLASS__, 'end_update']);
			self::$shutdownRegistered = true;
		}
		if ($restoreBeforeUpdate && self::has_managed_receipts() && !self::prepare_update_with_lock()) {
			self::$lastLockFailure = 'restore_failed';
			self::end_update();
			return false;
		}
		return true;
	}

	private static function prepare_update_with_lock() {
		$result = self::restore_unlocked();
		return !empty($result['ok']) && in_array($result['state'], ['original', 'absent'], true);
	}

	/** Release the pre-update lock after the upgrader completes or aborts. */
	public static function end_update() {
		if (!is_resource(self::$updateLock)) {
			return true;
		}
		flock(self::$updateLock, LOCK_UN);
		fclose(self::$updateLock);
		self::$updateLock = null;
		return true;
	}

	/** Read-only compatibility and current-file inspection. */
	public static function inspect() {
		return self::with_lock([__CLASS__, 'inspect_all_unlocked']);
	}

	private static function inspect_all_unlocked() {
		$templates = [];
		foreach (self::template_ids() as $id) $templates[$id] = self::inspect_unlocked($id);
		$states = array_unique(array_column($templates, 'state'));
		$base = $templates['wf503'];
		$base['templates'] = $templates;
		$base['compatible'] = count(array_filter($templates, static function ($item) { return !empty($item['compatible']); })) === 2;
		$base['managed'] = count(array_filter($templates, static function ($item) { return $item['state'] === 'applied'; })) === 2;
		$base['design_current'] = count(array_filter($templates, static function ($item) { return !empty($item['design_current']); })) === 2;
		if (count($states) === 1) {
			$base['state'] = reset($states);
			$base['ok'] = count(array_filter($templates, static function ($item) { return empty($item['ok']); })) === 0;
		} else {
			$base['state'] = 'partial';
			$base['ok'] = false;
		}
		if ($base['managed']) {
			$base['message'] = $base['design_current']
				? 'Đã xác minh cả hai trang Wordfence khớp cấu hình đã lưu.'
				: 'Cả hai trang vẫn dùng giao diện đã quản lý; cấu hình mới đã lưu chưa đồng bộ lên trang thật.';
		} elseif ($base['state'] === 'partial') {
			$base['message'] = 'Giao diện chưa áp dụng đầy đủ cho cả hai trang Wordfence. Kiểm tra trạng thái từng trang bên dưới.';
		} elseif ($base['state'] === 'original') {
			$base['message'] = 'Cả hai trang đang dùng template gốc Wordfence.';
		} elseif ($base['state'] !== 'absent') {
			$base['message'] = 'Chưa thể áp dụng giao diện cho cả hai trang. ' . $base['message'];
		}
		return $base;
	}

	/** Apply the approved static presentation to verified native template content. */
	public static function apply() {
		return self::with_lock(function () {
			if (function_exists('is_multisite') && is_multisite()) return self::result('unsupported', false, 'Tùy biến template Wordfence chỉ hỗ trợ WordPress single-site.');
			$preflight = [];
			$preflightError = null;
			foreach (self::template_ids() as $id) {
				$preflight[$id] = self::inspect_unlocked($id);
				if (empty($preflight[$id]['compatible']) || !in_array($preflight[$id]['state'], ['original', 'applied'], true)) {
					$preflightError = $preflightError ?: $preflight[$id];
					continue;
				}
				$source = self::read_file(self::paths($id)['original']);
				if ($source === false || self::compile_payload($source, self::paths($id)) === false) {
					$preflightError = $preflightError ?: self::result('source_mismatch', false, 'Template Wordfence không vượt qua kiểm tra nguồn và render; chưa có file nào bị thay đổi.');
				}
			}
			if ($preflightError) { $preflightError['templates'] = $preflight; $preflightError['ok'] = false; $preflightError['managed'] = false; $preflightError['design_current'] = false; return $preflightError; }
			$results = [];
			foreach (self::template_ids() as $id) {
				$results[$id] = self::apply_one($id);
				if (empty($results[$id]['managed'])) {
					$actual = [];
					foreach (self::template_ids() as $templateId) $actual[$templateId] = self::inspect_unlocked($templateId);
					$results[$id]['templates'] = $actual;
					$results[$id]['state'] = 'partial';
					$results[$id]['ok'] = false;
					$results[$id]['managed'] = false;
					$results[$id]['design_current'] = false;
					return $results[$id];
				}
			}
			$result = self::inspect_all_unlocked();
			if (!empty($result['managed']) && !empty($result['design_current'])) {
				$result['message'] = 'Giao diện MBQ Store đang được áp dụng cho cả hai trang khóa Wordfence.';
			} else {
				$result['state'] = 'partial';
				$result['ok'] = false;
				$result['managed'] = false;
				$result['message'] = 'Chưa xác minh được cả hai trang khớp cấu hình đã lưu. Hãy kiểm tra trạng thái từng trang.';
			}
			return $result;
		});
	}

	private static function apply_one($template) {
			$state = self::inspect_unlocked($template);
			if (!$state['compatible']) {
				return $state;
			}

			$paths = self::paths($template);
			$native = self::read_file($paths['original']);
			$compiled = $native === false ? false : self::compile_payload($native, $paths);
			if (!$compiled) {
				return self::result('error', false, 'Không thể đọc template gốc hoặc phần giao diện MBQ Store.');
			}

			$target = self::read_file($paths['target']);
			if ($target === false) {
				return self::result('error', false, 'Không thể đọc template Wordfence hiện tại.');
			}
			$nativeHash = hash('sha256', $native);
			$currentHash = hash('sha256', $target);
			$receipt = self::get_receipt($template);
			$expectedCurrent = $compiled['html'];
			$designHash = $compiled['design_hash'];
			if ($expectedCurrent === false) {
				return self::result('error', true, 'Template không có các điểm chèn duy nhất đã được kiểm chứng.');
			}
			$expectedHash = hash('sha256', $expectedCurrent);

			if (hash_equals($expectedHash, $currentHash)) {
				$receiptData = self::make_receipt($state['version'], $nativeHash, $expectedHash, 'applied', $designHash);
				if (!self::store_receipt($receiptData, $template)) {
					return self::result('error', true, 'Giao diện đã có sẵn nhưng không lưu được biên nhận để khôi phục an toàn.');
				}
				return self::result('applied', true, 'Giao diện MBQ Store đang được áp dụng.', $expectedHash);
			}

			if (hash_equals($nativeHash, $currentHash)) {
				$receiptData = self::make_receipt($state['version'], $nativeHash, $expectedHash, 'prepared', $designHash);
				if (!self::store_receipt($receiptData, $template)) {
					return self::result('error', true, 'Không lưu được biên nhận khôi phục; template Wordfence chưa bị thay đổi.');
				}
				$write = self::atomic_replace($paths, $expectedCurrent, $nativeHash, $state['version']);
				if (!$write['ok']) {
					return self::result('error', true, $write['message']);
				}
				$receiptData['state'] = 'applied';
				self::store_receipt($receiptData, $template); // A prepared receipt also recovers a crash here.
				return self::result('applied', true, 'Đã áp dụng giao diện MBQ Store lên trang chặn Wordfence.', $expectedHash);
			}

			// Journal both verified hashes, then replace A directly with B. If
			// preparation or writing fails, A remains live and still restorable.
			if (self::receipt_matches_target($receipt, $nativeHash, $currentHash)) {
				$receiptData = self::make_receipt($state['version'], $nativeHash, $expectedHash, 'prepared', $designHash);
				$receiptData['previous_hash'] = $currentHash;
				$receiptData['previous_design_hash'] = self::effective_design_hash($receipt, $currentHash);
				if (!self::store_receipt($receiptData, $template)) {
					return self::result('error', true, 'Không lưu được biên nhận mới; giao diện đang chạy được giữ nguyên.');
				}
				$write = self::atomic_replace($paths, $expectedCurrent, $currentHash, $state['version']);
				if (!$write['ok']) {
					return self::result('error', true, $write['message']);
				}
				$receiptData['state'] = 'applied';
				self::store_receipt($receiptData, $template);
				return self::result('applied', true, 'Đã cập nhật giao diện MBQ Store.', $expectedHash);
			}

			return self::result('modified', true, 'Template Wordfence đã thay đổi ngoài bộ quản lý MBQ; không ghi đè để tránh mất thay đổi khác.', $currentHash);
	}

	/** Restore only a receipt-bound managed file to the verified native source. */
	public static function restore() { return self::with_lock([__CLASS__, 'restore_unlocked']); }

	private static function restore_unlocked() {
		$results = [];
		$failure = null;
		foreach (self::template_ids() as $id) {
			$results[$id] = self::restore_one($id);
			if (empty($results[$id]['ok'])) $failure = $failure ?: $results[$id];
		}
		$result = $failure ?: $results['wf503'];
		$result['templates'] = $results;
		if (!$failure) $result['message'] = 'Đã khôi phục cả hai template Wordfence.';
		$result['managed'] = false;
		return $result;
	}

	private static function restore_one($template) {
		$state = self::inspect_unlocked($template);
		if ($state['state'] === 'absent') {
			if (!self::delete_receipt($template)) return self::result('error', false, 'Không xác nhận được việc xóa biên nhận; chưa cho phép cập nhật hoặc gỡ plugin.');
			$result = self::result('absent', false, 'Wordfence không còn được cài đặt; không có file để khôi phục.');
			$result['ok'] = true;
			return $result;
		}
		if (!$state['compatible']) {
			return self::result('unsupported', false, $state['message'], $state['hash'], $state['version']);
		}
		$paths = self::paths($template);
		$receipt = self::get_receipt($template);
		$native = self::read_file($paths['original']);
		$target = self::read_file($paths['target']);
		if ($native === false || $target === false) {
			return self::result('error', $state['compatible'], 'Không thể đọc template cần khôi phục.');
		}
		$nativeHash = hash('sha256', $native);
		$currentHash = hash('sha256', $target);

		if (hash_equals($nativeHash, $currentHash)) {
			if (!self::delete_receipt($template)) return self::result('error', true, 'Template đã ở bản gốc nhưng chưa xóa được biên nhận khôi phục.');
			return self::result('original', true, 'Template Wordfence đã ở trạng thái gốc.', $nativeHash);
		}
		if (!self::receipt_matches_target($receipt, $nativeHash, $currentHash)
			|| self::php_tokens($native) !== self::php_tokens($target)) {
			$result = self::result('modified', true, 'Template hiện tại không khớp biên nhận MBQ; không khôi phục để tránh ghi đè thay đổi ngoài ý muốn.', $currentHash);
			$result['ok'] = false;
			return $result;
		}

		$write = self::atomic_replace($paths, $native, $currentHash, $state['version']);
		if (!$write['ok']) {
			return self::result('error', true, $write['message']);
		}
		if (!self::delete_receipt($template)) return self::result('error', true, 'Đã khôi phục file gốc nhưng chưa xóa được biên nhận; cần thử lại trước khi cập nhật hoặc gỡ plugin.');
		return self::result('original', true, 'Đã khôi phục template Wordfence gốc đã xác minh.', $nativeHash);
	}

	private static function inspect_unlocked($template = 'wf503') {
		$paths = self::paths($template);
		if (!$paths) {
			return self::result('unsafe_path', false, 'Đường dẫn template Wordfence không an toàn hoặc có symlink.');
		}
		if (!is_file($paths['plugin'])) {
			return self::result('absent', false, 'Chưa phát hiện Wordfence đang được cài đặt.');
		}
		if (!is_file($paths['target'])) {
			return self::result('missing_template', false, 'Wordfence đang được cài đặt nhưng không tìm thấy template ' . basename($paths['target']) . '.');
		}
		if (!self::safe_existing_paths($paths)) {
			return self::result('unsafe_path', false, 'Đường dẫn template Wordfence không an toàn hoặc có symlink.');
		}
		$version = self::installed_wordfence_version($paths['plugin']);
		if ($version === '') {
			return self::result('error', false, 'Không đọc được phiên bản Wordfence để kiểm tra cập nhật đồng thời.');
		}
		$original = self::read_file($paths['original']);
		$target = self::read_file($paths['target']);
		$nativeHash = self::native_hash($template);
		if ($original === false || $target === false || !hash_equals($nativeHash, hash('sha256', $original))) {
			return self::result('source_mismatch', false, 'Không xác minh được template Wordfence gốc đã đóng gói.', '', $version);
		}
		$targetHash = hash('sha256', $target);
		if (hash_equals($nativeHash, $targetHash)) {
			return self::result('original', true, 'Template gốc đã được xác minh.', $targetHash, $version);
		}
		$receipt = self::get_receipt($template);
		if (self::receipt_matches_target($receipt, $nativeHash, $targetHash)
			&& self::php_tokens($original) === self::php_tokens($target)) {
			$result = self::result('applied', true, 'Đã xác minh giao diện do MBQ Store quản lý.', $targetHash, $version);
			$desired = self::compile_payload($original, $paths);
			$result['design_current'] = $desired && hash_equals(hash('sha256', $desired['html']), $targetHash);
			$result['applied_design_hash'] = self::effective_design_hash($receipt, $targetHash);
			return $result;
		}
		return self::result('modified', true, 'Template Wordfence có nội dung chưa được xác minh.', $targetHash, $version);
	}

	private static function compile_payload($native, $paths) {
		$css = self::read_snippet($paths['css'], 'css');
		$brand = self::read_snippet($paths['brand'], 'html');
		if ($css === false || $brand === false) return false;
		$design = class_exists('MBQ_Wordfence_Design') ? MBQ_Wordfence_Design::presentation() : null;
		if ($design !== null) {
			foreach (['head', 'brand', 'recovery', 'footer', 'css'] as $key) {
				if (!isset($design[$key]) || !is_string($design[$key]) || strpos($design[$key], '<?') !== false || strpos($design[$key], '?>') !== false) return false;
			}
			$css .= "\n" . $design['css'];
			$brand = $design['brand'];
		}
		$html = self::render_override($native, $css, $brand, $design);
		if (($paths['template'] ?? '') === 'locked_out' && is_string($html)) {
			if (substr_count($native, '<ul>') !== 1) return false;
			$html = str_replace('<ul>', '<ul class="mbq-wf-native-links">', $html);
		}
		if (!$html || self::php_tokens($native) !== self::php_tokens($html)) return false;
		return ['html' => $html, 'design_hash' => hash('sha256', $css . $brand . ($design ? $design['head'] . $design['recovery'] . $design['footer'] : ''))];
	}

	private static function php_tokens($source) {
		$result = [];
		foreach (token_get_all($source) as $token) {
			if (is_array($token) && $token[0] === T_INLINE_HTML) continue;
			$result[] = is_array($token) ? [$token[0], $token[1]] : $token;
		}
		return $result;
	}

	private static function render_override($native, $css, $brand, $design = null) {
		if (substr_count($native, '</head>') !== 1 || substr_count($native, '<div class="container">') !== 1
			|| strpos($native, self::OVERRIDE_MARKER_START) !== false || strpos($native, self::OVERRIDE_MARKER_END) !== false) {
			return false;
		}
		$head = "\t\t<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n\t\t<style id=\"mbq-wordfence-presentation\">\n" . $css . "\n\t\t</style>\n\t</head>";
		$body = "<div class=\"container\">\n\t\t" . self::OVERRIDE_MARKER_START . "\n\t\t" . $brand . "\n\t\t" . self::OVERRIDE_MARKER_END;
		$result = str_replace('</head>', $head, $native);
		$result = str_replace('<div class="container">', $body, $result);
		if ($design !== null) {
			$unlock = "<?php require(dirname(__FILE__) . '/wfUnlockMsg.php'); ?>";
			$custom = '<?php if (!empty($customText)): ?>';
			foreach (['<title>', '</title>', '<h1>', $custom, $unlock, '</table>'] as $anchor) {
				if (substr_count($native, $anchor) !== 1) return false;
			}
			// Original translation calls still execute unchanged inside inert markup.
			$result = str_replace('<title>', '<template data-mbq-native-title><title>', $result);
			$result = str_replace('</title>', '</title></template>' . $design['head'], $result);
			// Replace only native intro, never Wordfence blockCustomText.
			$result = str_replace('<h1><?php', '<div class="mbq-native-intro" hidden><h1><?php', $result);
			$result = str_replace($custom, '</div>' . $custom, $result);
			$result = str_replace($unlock, '<div class="mbq-wf-recovery">' . $design['recovery'] . $unlock . "\n</div>", $result);
			$result = str_replace('</table>', '</table>' . $design['footer'], $result);
		}
		return $result;
	}

	private static function read_snippet($path, $kind) {
		if (!self::safe_file_inside_store($path)) {
			return false;
		}
		$contents = self::read_file($path);
		if ($contents === false || strpos($contents, '<?') !== false || strpos($contents, '?>') !== false) {
			return false;
		}
		if ($kind === 'css' && (stripos($contents, '</style') !== false || stripos($contents, '<script') !== false)) {
			return false;
		}
		if ($kind === 'html' && (stripos($contents, '<script') !== false || stripos($contents, '<form') !== false
			|| stripos($contents, '<iframe') !== false || stripos($contents, 'javascript:') !== false
			|| stripos($contents, ' onload=') !== false || stripos($contents, ' onclick=') !== false)) {
			return false;
		}
		return $contents;
	}

	private static function template_ids() { return ['wf503', 'locked_out']; }

	private static function native_hash($template) { return $template === 'locked_out' ? self::LOCKED_OUT_NATIVE_SHA256 : self::NATIVE_SHA256; }

	private static function receipt_option($template) { return $template === 'locked_out' ? self::LOCKED_OUT_RECEIPT_OPTION : self::RECEIPT_OPTION; }

	public static function has_managed_receipts() {
		foreach (self::template_ids() as $id) if (self::get_receipt($id)) return true;
		return false;
	}

	private static function paths($template = 'wf503') {
		if (!defined('WP_PLUGIN_DIR') || !defined('MBQ_STORE_DIR') || !defined('WP_CONTENT_DIR')) {
			return false;
		}
		$plugin = rtrim(WP_PLUGIN_DIR, '/\\') . '/wordfence/wordfence.php';
		return [
			'plugin' => $plugin,
			'template' => $template,
			'target' => rtrim(WP_PLUGIN_DIR, '/\\') . '/wordfence/lib/' . ($template === 'locked_out' ? 'wfLockedOut.php' : 'wf503.php'),
			'original' => rtrim(MBQ_STORE_DIR, '/\\') . '/templates/wordfence-original/' . ($template === 'locked_out' ? 'wfLockedOut.php' : 'wf503.php'),
			'brand' => rtrim(MBQ_STORE_DIR, '/\\') . '/templates/wordfence-block.html',
			'css' => rtrim(MBQ_STORE_DIR, '/\\') . '/assets/css/mbq-wordfence.css',
			'lock' => rtrim(WP_CONTENT_DIR, '/\\') . '/.mbq-wordfence-override.lock',
			'root' => rtrim(WP_PLUGIN_DIR, '/\\'),
		];
	}

	private static function safe_target_paths($paths) {
		if (!self::safe_existing_paths($paths)) {
			return false;
		}
		return is_writable($paths['target']) && is_writable(dirname($paths['target']));
	}

	private static function safe_existing_paths($paths) {
		$root = realpath($paths['root']);
		if ($root === false || !is_dir($root) || is_link($paths['root'])) {
			return false;
		}
		$pluginDir = dirname($paths['plugin']);
		$libDir = dirname($paths['target']);
		foreach ([$pluginDir, $libDir] as $directory) {
			if (is_link($directory) || realpath($directory) === false) {
				return false;
			}
		}
		$pluginReal = realpath($paths['plugin']);
		$targetReal = realpath($paths['target']);
		if (!$pluginReal || !$targetReal || is_link($paths['plugin']) || is_link($paths['target'])) {
			return false;
		}
		$prefix = rtrim($root, '/\\') . DIRECTORY_SEPARATOR;
		return self::path_starts_with($pluginReal, $prefix) && self::path_starts_with($targetReal, $prefix)
			&& is_file($pluginReal) && is_file($targetReal);
	}

	private static function safe_file_inside_store($path) {
		$root = realpath(MBQ_STORE_DIR);
		$real = realpath($path);
		return $root && $real && !is_link($path) && is_file($real)
			&& self::path_starts_with($real, rtrim($root, '/\\') . DIRECTORY_SEPARATOR);
	}

	private static function path_starts_with($path, $prefix) {
		if (DIRECTORY_SEPARATOR === '\\') {
			return strncasecmp($path, $prefix, strlen($prefix)) === 0;
		}
		return strncmp($path, $prefix, strlen($prefix)) === 0;
	}

	private static function installed_wordfence_version($pluginFile) {
		if (!function_exists('get_file_data')) {
			$pluginApi = ABSPATH . 'wp-admin/includes/plugin.php';
			if (!is_file($pluginApi)) {
				return '';
			}
			require_once $pluginApi;
		}
		$data = get_file_data($pluginFile, ['Version' => 'Version'], 'plugin');
		return isset($data['Version']) ? trim((string) $data['Version']) : '';
	}

	private static function atomic_replace($paths, $contents, $expectedCurrentHash, $expectedVersion) {
		$target = $paths['target'];
		if (!$paths || !self::safe_target_paths($paths)) {
			return ['ok' => false, 'message' => 'Đường dẫn template không còn an toàn hoặc không có quyền ghi.'];
		}
		$before = self::read_file($target);
		$versionNow = self::installed_wordfence_version(dirname(dirname($target)) . '/wordfence.php');
		if ($before === false || !hash_equals($expectedCurrentHash, hash('sha256', $before))
			|| $versionNow !== $expectedVersion || is_link($target)) {
			return ['ok' => false, 'message' => 'Template hoặc phiên bản Wordfence đã đổi trong lúc thao tác; không ghi file.'];
		}
		$mode = @fileperms($target);
		$mode = $mode === false ? 0644 : ($mode & 0777);
		$temp = dirname($target) . DIRECTORY_SEPARATOR . '.mbq-wf503-' . bin2hex(random_bytes(8)) . '.tmp';
		$handle = @fopen($temp, 'x+b');
		if (!$handle) {
			return ['ok' => false, 'message' => 'Không thể tạo file tạm an toàn trong thư mục Wordfence.'];
		}
		$written = 0;
		$length = strlen($contents);
		while ($written < $length) {
			$count = fwrite($handle, substr($contents, $written));
			if ($count === false || $count === 0) {
				fclose($handle);
				@unlink($temp);
				return ['ok' => false, 'message' => 'Ghi file tạm không đầy đủ; template Wordfence chưa bị thay đổi.'];
			}
			$written += $count;
		}
		fflush($handle);
		if (function_exists('fsync')) {
			@fsync($handle);
		}
		fclose($handle);
		@chmod($temp, $mode);
		$tempContents = self::read_file($temp);
		if ($tempContents === false || !hash_equals(hash('sha256', $contents), hash('sha256', $tempContents))) {
			@unlink($temp);
			return ['ok' => false, 'message' => 'Không qua kiểm tra hash file tạm; template gốc vẫn nguyên.'];
		}
		$beforeRename = self::read_file($target);
		$versionBeforeRename = self::installed_wordfence_version(dirname(dirname($target)) . '/wordfence.php');
		if (!self::safe_target_paths($paths) || $beforeRename === false || !hash_equals($expectedCurrentHash, hash('sha256', $beforeRename))
			|| $versionBeforeRename !== $expectedVersion || is_link($target)) {
			@unlink($temp);
			return ['ok' => false, 'message' => 'Template hoặc phiên bản Wordfence đã đổi trước khi thay file; không ghi file.'];
		}
		if (!@rename($temp, $target)) {
			@unlink($temp);
			return ['ok' => false, 'message' => 'Hệ thống không hỗ trợ thay file nguyên tử; template Wordfence chưa được thay.'];
		}
		$after = self::read_file($target);
		if ($after === false || !hash_equals(hash('sha256', $contents), hash('sha256', $after))) {
			return ['ok' => false, 'message' => 'Hash sau khi thay file không khớp; cần kiểm tra thủ công trước khi tiếp tục.'];
		}
		if (function_exists('opcache_invalidate')) {
			@opcache_invalidate($target, true);
		}
		return ['ok' => true, 'message' => ''];
	}

	private static function with_lock($callback) {
		if (is_resource(self::$updateLock)) {
			return self::result('busy', false, 'WordPress đang cập nhật plugin; hãy thử lại sau khi hoàn tất.');
		}
		$handle = self::acquire_lock();
		if (!$handle) {
			return self::result('busy', false, 'Không thể lấy khóa độc quyền; một thao tác khác có thể đang chạy.');
		}
		try {
			return call_user_func($callback);
		} catch (Throwable $error) {
			return self::result('error', false, 'Thao tác dừng do lỗi an toàn; template Wordfence cần được kiểm tra.');
		} finally {
			flock($handle, LOCK_UN);
			fclose($handle);
		}
	}

	private static function acquire_lock() {
		$paths = self::paths();
		if (!$paths || is_link($paths['lock']) || (file_exists($paths['lock']) && !is_file($paths['lock']))) {
			self::$lastLockFailure = 'unavailable';
			return false;
		}
		$handle = @fopen($paths['lock'], 'c');
		if (!$handle) {
			self::$lastLockFailure = 'unavailable';
			return false;
		}
		$wouldBlock = 0;
		if (!flock($handle, LOCK_EX | LOCK_NB, $wouldBlock)) {
			fclose($handle);
			self::$lastLockFailure = $wouldBlock ? 'contended' : 'unavailable';
			return false;
		}
		return $handle;
	}

	private static function get_receipt($template = 'wf503') {
		$receipt = get_option(self::receipt_option($template), []);
		return is_array($receipt) ? $receipt : [];
	}

	private static function make_receipt($version, $nativeHash, $patchedHash, $state, $designHash = '') {
		return [
			'schema' => 1,
			'version' => $version,
			'native_hash' => $nativeHash,
			'patched_hash' => $patchedHash,
			'state' => $state,
			'design_hash' => $designHash,
		];
	}

	private static function receipt_matches_target($receipt, $nativeHash, $targetHash) {
		return isset($receipt['schema'], $receipt['version'], $receipt['native_hash'], $receipt['patched_hash'])
			&& (int) $receipt['schema'] === 1
			&& is_string($receipt['version']) && $receipt['version'] !== ''
			&& is_string($receipt['native_hash']) && hash_equals($nativeHash, $receipt['native_hash'])
			&& is_string($receipt['patched_hash']) && preg_match('/^[a-f0-9]{64}$/', $receipt['patched_hash'])
			&& (hash_equals($receipt['patched_hash'], $targetHash)
				|| (($receipt['state'] ?? '') === 'prepared' && isset($receipt['previous_hash'])
					&& is_string($receipt['previous_hash']) && preg_match('/^[a-f0-9]{64}$/', $receipt['previous_hash'])
					&& hash_equals($receipt['previous_hash'], $targetHash)));
	}

	private static function effective_design_hash($receipt, $targetHash) {
		$value = (($receipt['patched_hash'] ?? '') === $targetHash)
			? ($receipt['design_hash'] ?? '') : ($receipt['previous_design_hash'] ?? '');
		return is_string($value) ? $value : '';
	}

	private static function store_receipt($receipt, $template = 'wf503') {
		$option = self::receipt_option($template);
		update_option($option, $receipt, false);
		$saved = get_option($option, []);
		return is_array($saved) && $saved === $receipt;
	}

	private static function delete_receipt($template = 'wf503') {
		$option = self::receipt_option($template);
		delete_option($option);
		$absent = new stdClass();
		return get_option($option, $absent) === $absent;
	}

	private static function read_file($path) {
		if (!is_string($path) || !is_file($path) || is_link($path) || !is_readable($path)) {
			return false;
		}
		$data = @file_get_contents($path);
		return $data === false ? false : $data;
	}

	private static function result($state, $compatible, $message, $hash = '', $version = '') {
		$okStates = ['original', 'applied', 'modified', 'unsupported_version', 'absent'];
		return [
			'state' => $state,
			'ok' => in_array($state, $okStates, true),
			'managed' => $state === 'applied',
			'compatible' => (bool) $compatible,
			'version' => (string) $version,
			'hash' => (string) $hash,
			'message' => (string) $message,
		];
	}
}
