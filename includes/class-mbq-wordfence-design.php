<?php
if (!defined('ABSPATH')) {
	exit;
}

/** Sanitized, presentation-only settings and compiler for the Wordfence block page. */
final class MBQ_Wordfence_Design {
	const OPTION = 'mbq_wordfence_design_settings';
	const MAX_IMAGE_BYTES = 262144;

	public static function defaults() {
		return [
			'logo_id' => 0,
			'favicon_id' => 0,
			'show_logo' => 1,
			'show_brand' => 1,
			'brand' => 'Mua Bản Quyền',
			'brand_url' => 'https://muabanquyen.com',
			'title' => 'Truy cập tạm thời bị hạn chế',
			'description' => 'Hệ thống phát hiện nhiều lần đăng nhập không thành công. Để bảo vệ tài khoản, quyền truy cập của bạn đã được tạm thời giới hạn.',
			'guidance' => 'Vui lòng thử lại sau ít phút. Nếu bạn cho rằng đây là nhầm lẫn, hãy liên hệ bộ phận hỗ trợ để được kiểm tra.',
			'home_label' => 'Về trang chủ',
			'home_url' => 'https://muabanquyen.com',
			'support_label' => 'Liên hệ hỗ trợ',
			'support_url' => '',
			'recovery_label' => 'Khôi phục quyền truy cập',
			'recovery_text' => 'Nhập email quản trị viên để nhận hướng dẫn khôi phục quyền truy cập.',
			'footer' => '© MuaBanQuyen.com - Bảo vệ tài khoản khách hàng.',
			'color_primary' => '#18a15f',
			'color_page' => '#f4f7f5',
			'color_panel' => '#ffffff',
			'color_heading' => '#17231c',
			'color_text' => '#34443a',
			'color_button' => '#16834e',
			'color_border' => '#dce5df',
			'hide_wf_logo' => 1,
			'hide_about' => 1,
			'hide_wf_links' => 1,
			'hide_technical' => 1,
			'hide_generated' => 1,
		];
	}

	public static function get_settings() {
		$saved = get_option(self::OPTION, []);
		return self::sanitize(wp_parse_args(is_array($saved) ? $saved : [], self::defaults()));
	}

	/** Normalize only known fields; the caller should wp_unslash at the HTTP boundary. */
	public static function sanitize($input) {
		$defaults = self::defaults();
		$input = is_array($input) ? $input : [];
		$out = [];
		$booleans = [
			'show_logo', 'show_brand', 'hide_wf_logo', 'hide_about', 'hide_wf_links',
			'hide_technical', 'hide_generated',
		];
		$ids = ['logo_id', 'favicon_id'];
		$colors = ['color_primary', 'color_page', 'color_panel', 'color_heading', 'color_text', 'color_button', 'color_border'];
		$urls = ['brand_url', 'home_url', 'support_url'];
		$multiline = ['description', 'guidance', 'recovery_text'];
		$limits = ['brand' => 100, 'title' => 140, 'description' => 500, 'guidance' => 500,
			'home_label' => 70, 'support_label' => 70, 'recovery_label' => 100, 'recovery_text' => 500, 'footer' => 180];

		foreach ($defaults as $key => $default) {
			if (in_array($key, $booleans, true)) {
				$out[$key] = in_array($input[$key] ?? null, [true, 1, '1', 'on', 'yes'], true) ? 1 : 0;
				continue;
			}
			if (in_array($key, $ids, true)) {
				$out[$key] = self::verified_image_attachment_id($input[$key] ?? 0);
				continue;
			}
			$value = isset($input[$key]) && is_string($input[$key]) ? $input[$key] : $default;
			if (in_array($key, $colors, true)) {
				$value = sanitize_hex_color($value) ?: $default;
			} elseif (in_array($key, $urls, true)) {
				$value = self::https_url($value);
			} else {
				$value = in_array($key, $multiline, true) ? sanitize_textarea_field($value) : sanitize_text_field($value);
				$max = $limits[$key] ?? 160;
				$value = function_exists('mb_substr') ? mb_substr($value, 0, $max) : substr($value, 0, $max);
			}
			$out[$key] = $value;
		}

		return $out;
	}

	/** Stable fingerprint used by the apply receipt to distinguish saved from applied settings. */
	public static function fingerprint($settings = null) {
		$settings = self::sanitize(is_array($settings) ? $settings : self::get_settings());
		ksort($settings);
		return hash('sha256', wp_json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	}

	/**
	 * Compile presentation fragments. Preview links are inert controls and never contain the unlock form.
	 * Returns false if an explicitly selected image cannot be embedded safely.
	 */
	public static function presentation($settings = null, $preview = false) {
		$s = self::sanitize(is_array($settings) ? $settings : self::get_settings());
		$logo = '';
		if ($s['show_logo'] && $s['logo_id']) {
			$logo = self::attachment_data_uri($s['logo_id']);
			if ($logo === false) return false;
		}
		$favicon = '';
		if ($s['favicon_id']) {
			$favicon = self::attachment_data_uri($s['favicon_id']);
			if ($favicon === false) return false;
		} else {
			$site_icon_id = (int) get_option('site_icon', 0);
			if ($site_icon_id) {
				$favicon = self::attachment_data_uri($site_icon_id);
				if ($favicon === false) $favicon = '';
			}
		}

		$brand = '<header class="mbq-wf-brand">';
		if ($logo !== '') $brand .= '<img class="mbq-wf-brand__logo" src="' . esc_attr($logo) . '" alt="">';
		if ($s['show_brand']) {
			$brand .= $preview
				? '<span class="mbq-wf-brand__name">' . esc_html($s['brand']) . '</span>'
				: ($s['brand_url'] !== '' ? '<a class="mbq-wf-brand__name" href="' . esc_url($s['brand_url']) . '">' . esc_html($s['brand']) . '</a>' : '<span class="mbq-wf-brand__name">' . esc_html($s['brand']) . '</span>');
		}
		$brand .= '</header><section class="mbq-wf-message" aria-labelledby="mbq-wf-title">';
		$brand .= '<h1 class="mbq-wf-message__title" id="mbq-wf-title">' . esc_html($s['title']) . '</h1>';
		$brand .= '<p class="mbq-wf-message__description">' . esc_html($s['description']) . '</p>';
		$brand .= '<p class="mbq-wf-message__guidance">' . esc_html($s['guidance']) . '</p>';
		$brand .= '<nav class="mbq-wf-actions" aria-label="' . esc_attr__('Liên kết hỗ trợ', 'mbq-store') . '">';
		$brand .= self::action_control($s['home_label'], $s['home_url'], 'mbq-wf-actions__home', $preview);
		if ($s['support_url'] !== '') $brand .= self::action_control($s['support_label'], $s['support_url'], 'mbq-wf-actions__support', $preview);
		$brand .= '</nav></section>';

		$recovery = '<h2 class="mbq-wf-recovery__title" id="mbq-wf-recovery-title">' . esc_html($s['recovery_label']) . '</h2>';
		$recovery .= '<p class="mbq-wf-recovery__text">' . esc_html($s['recovery_text']) . '</p>';
		$recovery .= '<label class="mbq-wf-recovery__label" for="unlock-email">Email quản trị viên</label>';

		$css = self::css($s);
		$head = '<title>' . esc_html($s['title']) . '</title>';
		if ($favicon !== '') $head .= '<link rel="icon" href="' . esc_attr($favicon) . '">';

		return [
			'fingerprint' => self::fingerprint($s),
			'head' => $head,
			'brand' => $brand,
			'recovery' => $recovery,
			'footer' => '<footer class="mbq-wf-footer">' . esc_html($s['footer']) . '</footer>',
			'css' => $css,
		];
	}

	/** Render the settings fields inside the existing MBQ Store Wordfence panel. */
	public static function render_fields($settings = null) {
		$s = self::sanitize(is_array($settings) ? $settings : self::get_settings());
		?>
		<div class="mbq-wf-design-fields">
			<details class="mbq-wf-design-group" open>
				<summary><span>Thương hiệu</span><small>Logo, tên và favicon</small></summary>
				<div class="mbq-wf-design-group__content">
					<div class="mbq-wf-design-fields-grid">
						<?php self::media_field('logo_id', 'Logo tùy chỉnh', $s); self::toggle_field('show_logo', 'Hiển thị logo', $s); self::toggle_field('show_brand', 'Hiển thị tên thương hiệu', $s); self::text_field('brand', 'Tên thương hiệu', $s); self::url_field('brand_url', 'URL thương hiệu', $s); self::media_field('favicon_id', 'Favicon (để trống để dùng favicon WordPress)', $s); ?>
					</div>
					<p class="description">Logo và favicon phải là ảnh PNG, JPEG, GIF, WebP hoặc AVIF trong Media Library, cùng website và tối đa 256 KB.</p>
				</div>
			</details>
			<details class="mbq-wf-design-group">
				<summary><span>Nội dung</span><small>Thông báo và liên kết hỗ trợ</small></summary>
				<div class="mbq-wf-design-group__content">
					<?php self::text_field('title', 'Tiêu đề trang', $s); self::textarea_field('description', 'Mô tả', $s); self::textarea_field('guidance', 'Hướng dẫn khôi phục truy cập', $s); ?>
					<div class="mbq-wf-design-fields-grid">
						<?php self::text_field('home_label', 'Nhãn nút về trang chủ', $s); self::url_field('home_url', 'URL trang chủ', $s); self::text_field('support_label', 'Nhãn nút hỗ trợ', $s); self::url_field('support_url', 'URL hỗ trợ (để trống để ẩn nút)', $s); ?>
					</div>
					<div class="mbq-wf-design-fields-grid">
						<?php self::text_field('recovery_label', 'Tiêu đề khu vực email mở khóa', $s); self::textarea_field('recovery_text', 'Văn bản hướng dẫn email mở khóa', $s); ?>
					</div>
					<?php self::text_field('footer', 'Chân trang', $s); ?>
				</div>
			</details>
			<details class="mbq-wf-design-group">
				<summary><span>Màu sắc</span><small>7 màu cho giao diện trang khóa</small></summary>
				<div class="mbq-wf-design-group__content"><div class="mbq-wf-design-colors">
				<?php foreach ([
					'color_primary' => 'Màu chủ đạo', 'color_page' => 'Màu nền trang', 'color_panel' => 'Màu khung thông báo',
					'color_heading' => 'Màu tiêu đề', 'color_text' => 'Màu chữ', 'color_button' => 'Màu nút bấm', 'color_border' => 'Màu viền',
				] as $key => $label) self::color_field($key, $label, $s); ?>
				</div><p class="description">Màu chữ trên nút được tự chọn đen hoặc trắng theo độ tương phản với màu nút.</p></div>
			</details>
			<details class="mbq-wf-design-group">
				<summary><span>Hiển thị Wordfence</span><small>Thành phần Wordfence hiển thị cho khách</small></summary>
				<div class="mbq-wf-design-group__content"><div class="mbq-wf-design-toggles">
					<?php self::toggle_field('hide_wf_logo', 'Ẩn logo Wordfence', $s); self::toggle_field('hide_about', 'Ẩn phần giới thiệu Wordfence', $s); self::toggle_field('hide_wf_links', 'Ẩn liên kết tài liệu Wordfence', $s); self::toggle_field('hide_technical', 'Ẩn thông tin kỹ thuật trên giao diện', $s); self::toggle_field('hide_generated', 'Ẩn thông tin thời gian tạo trang', $s); ?>
				</div><p class="description">Các tùy chọn chỉ ẩn nội dung trên trang; dữ liệu gốc và log Wordfence vẫn được giữ nguyên.</p></div>
			</details>
		</div>
		<?php
	}

	/** Safe preview document; caller should place it in an empty-sandbox iframe. */
	public static function preview_document($settings = null) {
		$s = self::sanitize(is_array($settings) ? $settings : self::get_settings());
		$fragments = self::presentation($s, true);
		if ($fragments === false) return false;
		$baseCssPath = dirname(__DIR__) . '/assets/css/mbq-wordfence.css';
		$baseCss = is_file($baseCssPath) ? file_get_contents($baseCssPath) : false;
		if ($baseCss === false || stripos($baseCss, '</style') !== false || stripos($baseCss, '<script') !== false) return false;
		$css = $baseCss . "\n" . $fragments['css'];
		$technical = '<h2 class="h3">Thông tin kỹ thuật minh họa</h2><table class="block-data"><tr><th class="reason">Lý do</th><td class="reason">Dữ liệu xem trước</td></tr><tr><th class="time">Thời gian</th><td class="time">Không phải dữ liệu khóa thật</td></tr></table>';
		$mock = '<div class="about"><div class="badge" aria-label="Logo Wordfence minh họa">Wordfence</div><div class="about-text"><h3 class="h4">About Wordfence</h3><p>Phần giới thiệu Wordfence minh họa trong preview.</p></div></div><p class="documentation small">Liên kết tài liệu Wordfence minh họa</p><p class="generated small"><em>Thông tin thời gian tạo trang minh họa</em></p>';
		return '<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="Content-Security-Policy" content="default-src &#039;none&#039;; img-src data:; style-src &#039;unsafe-inline&#039;; form-action &#039;none&#039;; base-uri &#039;none&#039;; connect-src &#039;none&#039;; script-src &#039;none&#039;">' . $fragments['head'] . '<style>' . $css . '</style></head><body><main class="container">' . $fragments['brand'] . '<section class="mbq-wf-recovery" aria-labelledby="mbq-wf-recovery-title">' . $fragments['recovery'] . '<div id="unlock-form" role="group" aria-label="Biểu mẫu minh họa"><input id="unlock-email" type="email" disabled placeholder="Preview không gửi email"> <button id="unlock-submit" type="button" disabled>Gửi yêu cầu</button></div></section>' . $technical . $fragments['footer'] . $mock . '</main></body></html>';
	}

	private static function action_control($label, $url, $class, $preview) {
		if ($url === '' || $label === '') return '';
		if ($preview) return '<span class="mbq-wf-action ' . esc_attr($class) . '" aria-disabled="true">' . esc_html($label) . '</span>';
		return '<a class="mbq-wf-action ' . esc_attr($class) . '" href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
	}

	private static function css($s) {
		$buttonText = self::contrast_text($s['color_button']);
		$tokens = ':root{--mbq-primary:' . $s['color_primary'] . ';--mbq-page:' . $s['color_page'] . ';--mbq-panel:' . $s['color_panel'] . ';--mbq-heading:' . $s['color_heading'] . ';--mbq-text:' . $s['color_text'] . ';--mbq-button:' . $s['color_button'] . ';--mbq-button-text:' . $buttonText . ';--mbq-border:' . $s['color_border'] . '}';
		$css = 'html{background:var(--mbq-page);color:var(--mbq-text);font:16px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}body{margin:0;padding:40px 20px}*,*::before,*::after{box-sizing:border-box}.container{max-width:760px;margin:0 auto;padding:32px;background:var(--mbq-panel);border:1px solid var(--mbq-border);border-radius:12px}.mbq-wf-brand{display:flex;align-items:center;gap:12px;margin:0 0 24px}.mbq-wf-brand__logo{display:block;width:auto;max-width:180px;max-height:64px;object-fit:contain}.mbq-wf-brand__name{color:var(--mbq-primary);font-size:20px;font-weight:700;text-decoration:none;overflow-wrap:anywhere}.mbq-wf-message__title{margin:0 0 16px;color:var(--mbq-heading);font-size:30px;line-height:1.25;overflow-wrap:anywhere}.mbq-wf-message p,.mbq-wf-recovery p{margin:0 0 14px;color:var(--mbq-text);font-size:16px}.mbq-wf-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:22px}.mbq-wf-action{display:inline-flex;min-height:44px;align-items:center;justify-content:center;padding:10px 16px;border:1px solid var(--mbq-button);border-radius:6px;background:var(--mbq-button);color:var(--mbq-button-text);font-weight:600;text-align:center;text-decoration:none;overflow-wrap:anywhere}.mbq-wf-action:hover{filter:brightness(.92);color:var(--mbq-button-text)}.mbq-wf-action:focus-visible,a:focus-visible,#unlock-email:focus-visible,#unlock-submit:focus-visible{outline:3px solid var(--mbq-primary);outline-offset:3px}.mbq-wf-recovery{margin-top:26px;padding-top:20px;border-top:1px solid var(--mbq-border)}.mbq-wf-recovery__title{margin:0 0 8px;color:var(--mbq-heading);font-size:18px}.mbq-wf-footer{margin-top:24px;color:var(--mbq-text);font-size:13px;text-align:center}.mbq-wf-message{padding-bottom:22px;border-bottom:1px solid var(--mbq-border)}hr{border:0;border-top:1px solid var(--mbq-border);margin:20px 0}#unlock-form{display:flex;align-items:center;flex-wrap:wrap;gap:12px;font-size:0}#unlock-email{min-width:0;width:100%;max-width:100%;flex:1 1 240px;min-height:44px;border:1px solid var(--mbq-border);border-radius:6px;padding:10px 12px;box-shadow:none;font:inherit;font-size:16px;color:var(--mbq-text)}#unlock-submit{min-height:44px;white-space:normal;text-transform:none;font:600 15px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:var(--mbq-button-text);background:var(--mbq-button);border:1px solid var(--mbq-button);border-radius:6px;padding:10px 16px}#unlock-submit:disabled{opacity:.65;cursor:not-allowed}.block-data{width:100%;border-top:1px solid var(--mbq-border);table-layout:fixed}.block-data th,.block-data td{padding:12px;font-size:14px;vertical-align:top;overflow-wrap:anywhere}.block-data th{width:30%;font-weight:600}.block-data tr:nth-child(odd) th,.block-data tr:nth-child(odd) td{background:var(--mbq-page)}.block-data th.reason,.block-data td.reason{color:var(--mbq-primary)}';
		if ($s['hide_wf_logo']) $css .= '.about .badge{display:none!important}'; else $css .= '.about .badge{display:block!important}';
		$css .= '.mbq-native-intro{display:none!important}.container>hr{display:none}.mbq-wf-message{border-bottom:0;padding-bottom:0}.mbq-wf-brand:empty{display:none}';
		$css .= '.mbq-wf-message__title{font-weight:700}.mbq-wf-recovery__title{font-weight:600}.container>h2.h3{font-size:18px;font-weight:600;margin:24px 0 12px}.block-data td{font-weight:400}.about{gap:16px;align-items:flex-start;margin-top:24px}.about .badge{flex:0 0 76px}.about svg{width:64px;height:64px}.about .about-text{flex:1;min-width:0;padding:16px;background:var(--mbq-page);color:var(--mbq-text)}.about-text h3{margin:0 0 8px;font-size:16px;font-weight:600}.about-text p{margin:0;font-size:14px;line-height:1.6;font-weight:400}.documentation,.generated{font-size:13px;line-height:1.6;color:var(--mbq-text);font-weight:400;overflow-wrap:anywhere}';
		$css .= '.mbq-wf-actions__support{background:transparent;color:var(--mbq-text);border-color:var(--mbq-primary)}.mbq-wf-actions__support:hover{background:var(--mbq-page);color:var(--mbq-text);filter:none}';
		if ($s['hide_about']) $css .= '.about .about-text{display:none!important}'; else $css .= '.about .about-text{display:block!important}';
		if ($s['hide_about'] && $s['hide_wf_logo']) $css .= '.about{display:none!important}'; else $css .= '.about{display:flex!important}';
		if ($s['hide_wf_links']) $css .= '.documentation{display:none!important}'; else $css .= '.documentation{display:block!important}';
		if ($s['hide_technical']) $css .= '.block-data,.container>h2.h3{display:none!important}'; else $css .= '.block-data,.container>h2.h3{display:table!important}.container>h2.h3{display:block!important}';
		if ($s['hide_generated']) $css .= '.generated{display:none!important}'; else $css .= '.generated{display:block!important}';
		$css .= '@media(max-width:600px){body{padding:16px 12px}.container{padding:24px 18px}.mbq-wf-message__title{font-size:25px}.mbq-wf-actions{display:grid;grid-template-columns:1fr}.mbq-wf-action{width:100%}#unlock-submit{width:100%}.block-data th,.block-data td{padding:10px 8px}}';
		return $tokens . $css;
	}

	private static function contrast_text($hex) {
		if (preg_match('/^#([a-f0-9])([a-f0-9])([a-f0-9])$/i', $hex, $match)) {
			$hex = '#' . $match[1] . $match[1] . $match[2] . $match[2] . $match[3] . $match[3];
		}
		$rgb = sscanf($hex, '#%02x%02x%02x');
		if (!is_array($rgb) || count($rgb) !== 3) return '#000000';
		$linear = array_map(static function ($part) {
			$value = $part / 255;
			return $value <= 0.04045 ? $value / 12.92 : pow(($value + 0.055) / 1.055, 2.4);
		}, $rgb);
		$luminance = 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
		return $luminance > 0.179 ? '#000000' : '#ffffff';
	}

	private static function https_url($value) {
		$value = esc_url_raw(substr($value, 0, 2048), ['https']);
		$parts = $value !== '' ? wp_parse_url($value) : false;
		if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) return '';
		return $value;
	}

	private static function verified_image_attachment_id($value) {
		if ((!is_int($value) && !(is_string($value) && ctype_digit($value))) || (int) $value <= 0) return 0;
		$id = (int) $value;
		if (get_post_type($id) !== 'attachment' || !wp_attachment_is_image($id)) return 0;
		return self::attachment_data_uri($id) === false ? 0 : $id;
	}

	private static function attachment_data_uri($id) {
		$id = (int) $id;
		if (!$id || get_post_type($id) !== 'attachment') return false;
		$file = get_attached_file($id, true);
		$uploads = wp_upload_dir(null, false);
		$base = isset($uploads['basedir']) ? realpath($uploads['basedir']) : false;
		$real = is_string($file) ? realpath($file) : false;
		if (!$base || !$real || is_link($uploads['basedir']) || is_link($file) || !is_file($real) || !is_readable($real)) return false;
		$url = wp_get_attachment_url($id);
		$imageUrl = $url ? wp_parse_url($url) : false;
		$siteUrl = wp_parse_url(home_url('/'));
		if (!$imageUrl || !$siteUrl || ($imageUrl['scheme'] ?? '') !== ($siteUrl['scheme'] ?? '')
			|| strtolower($imageUrl['host'] ?? '') !== strtolower($siteUrl['host'] ?? '')
			|| ($imageUrl['port'] ?? null) !== ($siteUrl['port'] ?? null)
			|| isset($imageUrl['user']) || isset($imageUrl['pass'])) return false;
		$basePrefix = rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
		if (DIRECTORY_SEPARATOR === '\\') {
			if (stripos($real, $basePrefix) !== 0) return false;
		} elseif (strpos($real, $basePrefix) !== 0) {
			return false;
		}
		$relative = substr($file, strlen(rtrim($uploads['basedir'], '/\\')) + 1);
		$walk = rtrim($uploads['basedir'], '/\\');
		foreach (preg_split('~[\\\\/]~', $relative) as $segment) {
			if ($segment === '' || $segment === '.' || $segment === '..') return false;
			$walk .= DIRECTORY_SEPARATOR . $segment;
			if (is_link($walk)) return false;
		}
		$size = filesize($real);
		if ($size === false || $size < 1 || $size > self::MAX_IMAGE_BYTES) return false;
		$image = @getimagesize($real);
		$mime = is_array($image) ? ($image['mime'] ?? '') : '';
		$allowed = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif'];
		if (!$image || !in_array($mime, $allowed, true) || get_post_mime_type($id) !== $mime) return false;
		$data = @file_get_contents($real, false, null, 0, self::MAX_IMAGE_BYTES + 1);
		return $data === false || strlen($data) > self::MAX_IMAGE_BYTES ? false : 'data:' . $mime . ';base64,' . base64_encode($data);
	}

	private static function name($key) { return 'mbq_wf_design[' . $key . ']'; }

	private static function text_field($key, $label, $s) {
		$limits = ['brand' => 100, 'title' => 140, 'home_label' => 70, 'support_label' => 70, 'recovery_label' => 100, 'footer' => 180];
		printf('<label class="mbq-wf-design-field"><span>%s</span><input type="text" name="%s" value="%s" maxlength="%d" data-wf-design-field="%s"></label>', esc_html($label), esc_attr(self::name($key)), esc_attr($s[$key]), $limits[$key] ?? 160, esc_attr($key));
	}

	private static function textarea_field($key, $label, $s) {
		printf('<label class="mbq-wf-design-field"><span>%s</span><textarea name="%s" rows="3" maxlength="500" data-wf-design-field="%s">%s</textarea></label>', esc_html($label), esc_attr(self::name($key)), esc_attr($key), esc_textarea($s[$key]));
	}

	private static function url_field($key, $label, $s) {
		printf('<label class="mbq-wf-design-field"><span>%s</span><input type="url" name="%s" value="%s" maxlength="2048" data-wf-design-field="%s"></label>', esc_html($label), esc_attr(self::name($key)), esc_attr($s[$key]), esc_attr($key));
	}

	private static function toggle_field($key, $label, $s) {
		printf('<label class="mbq-wf-design-toggle"><input type="checkbox" name="%s" value="1" %s data-wf-design-field="%s"><span>%s</span></label>', esc_attr(self::name($key)), checked(!empty($s[$key]), true, false), esc_attr($key), esc_html($label));
	}

	private static function color_field($key, $label, $s) {
		$id = 'mbq-wf-design-' . str_replace('_', '-', $key);
		printf('<div class="mbq-wf-design-field"><label for="%s">%s</label><input id="%s" type="text" class="mbq-wf-design-color" name="%s" value="%s" data-wf-design-field="%s" data-wf-design-color-label="%s"></div>', esc_attr($id), esc_html($label), esc_attr($id), esc_attr(self::name($key)), esc_attr($s[$key]), esc_attr($key), esc_attr($label));
	}

	private static function media_field($key, $label, $s) {
		$id = (int) $s[$key];
		$url = $id ? wp_get_attachment_image_url($id, 'thumbnail') : '';
		$image = $url ? '<img src="' . esc_url($url) . '" alt="">' : '';
		printf('<div class="mbq-wf-design-field"><span>%s</span><div class="mbq-wf-design-media"><input type="hidden" name="%s" value="%d" data-wf-design-field="%s"><span data-wf-design-media-slot="%s">%s</span><button type="button" class="button" aria-label="%s" data-wf-design-media="%s">Chọn ảnh</button><button type="button" class="button-link" aria-label="%s" data-wf-design-media-clear="%s">Xóa</button></div></div>', esc_html($label), esc_attr(self::name($key)), $id, esc_attr($key), esc_attr($key), $image, esc_attr('Chọn ảnh cho ' . $label), esc_attr($key), esc_attr('Xóa ảnh ' . $label), esc_attr($key));
	}
}
