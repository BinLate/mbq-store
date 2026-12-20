<?php
if (!defined('ABSPATH')) exit;

$enabled = get_option('mbq_popup_enabled', 'yes');
if ($enabled !== 'yes') {
    return;
}

$position         = get_option('mbq_popup_position', 'bottom-left');
$delay_sec        = max(0, intval(get_option('mbq_popup_delay', '5')));
$delay_ms         = $delay_sec * 1000;
$max_width        = max(280, min(520, intval(get_option('mbq_popup_max_width', '360'))));
$icon             = get_option('mbq_popup_icon', '🎁');
$title            = get_option('mbq_popup_title', 'Mua hàng qua Telegram Bot');
$desc             = get_option('mbq_popup_desc', 'Tự động 24/7, nhận hàng ngay sau khi thanh toán.');
$btn_text         = get_option('mbq_popup_btn_text', 'Mua qua Telegram');
$custom_cta_url   = trim((string) get_option('mbq_popup_cta_url', ''));
$cta_newtab       = get_option('mbq_popup_cta_newtab', 'yes') === 'yes';
$dismiss_duration = get_option('mbq_popup_dismiss_duration', '1d');

// Structured benefits with legacy fallback
$benefits = MBQ_Settings::get_popup_benefits();
$legacy_offers_html = '';
if (empty($benefits)) {
    $raw_content = get_option('mbq_popup_content', '');
    if (!empty($raw_content)) {
        $legacy_offers_html = MBQ_Telegram_Link::normalize_popup_offers_html($raw_content);
    }
}

// Telegram link resolution
$bot_username = MBQ_Telegram_Link::bot_username();
$default_url  = MBQ_Telegram_Link::default_url();
$wc_product_id = MBQ_Telegram_Link::resolve_wc_product_id();
$popup_context = $wc_product_id
    ? MBQ_Telegram_Link::resolve_popup_telegram_context($wc_product_id)
    : [
        'url'             => $default_url,
        'link_mode'       => 'product',
        'bot_product_id'  => 0,
        'bot_category_id' => 0,
    ];
$bot_product_id  = intval($popup_context['bot_product_id']);
$bot_category_id = intval($popup_context['bot_category_id']);
$link_mode       = $popup_context['link_mode'] === 'category' ? 'category' : 'product';
$product_url     = $popup_context['url'] ?: $default_url;
$category_url    = ($link_mode === 'category' && $bot_category_id > 0)
    ? MBQ_Telegram_Link::category_url($bot_category_id)
    : '';

$final_cta_url = !empty($custom_cta_url) ? $custom_cta_url : ($product_url ?: $default_url);
if (empty($final_cta_url)) {
    $final_cta_url = 'https://t.me/' . rawurlencode($bot_username ?: 'MuaBanQuyen_bot');
}

$target_attr = $cta_newtab ? ' target="_blank" rel="noopener noreferrer"' : '';
?>

<style id="mbq-promo-popup-style">
.mbq-promo-popup {
  --mbq-pp-max-width: <?php echo esc_attr($max_width); ?>px;
  position: fixed;
  z-index: 99999;
  width: calc(100% - 32px);
  max-width: var(--mbq-pp-max-width);
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 16px;
  box-shadow: 0 16px 36px -4px rgba(15, 23, 42, 0.14), 0 8px 16px -6px rgba(15, 23, 42, 0.08);
  padding: 18px 18px 16px;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
  color: #1e293b;
  box-sizing: border-box;
  opacity: 0;
  pointer-events: none;
  visibility: hidden;
  transform: translateY(16px) scale(0.97);
  transition: opacity 0.3s cubic-bezier(0.16, 1, 0.3, 1),
              transform 0.3s cubic-bezier(0.16, 1, 0.3, 1),
              visibility 0.3s cubic-bezier(0.16, 1, 0.3, 1);
}

.mbq-promo-popup * {
  box-sizing: border-box;
}

/* Position: Bottom-Left (Default) */
.mbq-promo-popup.pos-bottom-left {
  left: 20px;
  bottom: 20px;
}

/* Position: Bottom-Right */
.mbq-promo-popup.pos-bottom-right {
  right: 20px;
  bottom: 20px;
}

/* Active Show State */
.mbq-promo-popup.is-visible {
  opacity: 1;
  pointer-events: auto;
  visibility: visible;
  transform: translateY(0) scale(1);
}

/* Close button */
.mbq-promo-popup__close {
  position: absolute;
  top: 10px;
  right: 10px;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: #f1f5f9;
  border: none;
  color: #64748b;
  font-size: 18px;
  font-weight: bold;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  padding: 0;
  line-height: 0;
  transition: background-color 0.2s ease, color 0.2s ease, transform 0.15s ease;
  z-index: 2;
}

.mbq-promo-popup__close svg {
  display: block;
  width: 14px;
  height: 14px;
}

.mbq-promo-popup__close:hover,
.mbq-promo-popup__close:focus {
  background: #fee2e2;
  color: #dc2626;
  outline: none;
  transform: scale(1.08);
}

/* Header & Icon */
.mbq-promo-popup__icon {
  font-size: 32px;
  line-height: 1.2;
  text-align: center;
  margin-bottom: 6px;
  user-select: none;
}

.mbq-promo-popup__title {
  margin: 0 0 4px;
  font-size: 16px;
  font-weight: 700;
  text-align: center;
  color: #0f172a;
  line-height: 1.35;
}

.mbq-promo-popup__desc {
  margin: 0 0 12px;
  font-size: 13px;
  color: #64748b;
  text-align: center;
  line-height: 1.4;
}

/* Benefits List */
.mbq-promo-popup__benefits {
  list-style: none;
  padding: 0;
  margin: 0 0 14px;
  display: flex;
  flex-direction: column;
  gap: 6px;
  max-height: 160px;
  overflow-y: auto;
}

.mbq-promo-popup__benefits li {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
  color: #334155;
  background: #f8fafc;
  border: 1px solid #f1f5f9;
  border-radius: 8px;
  padding: 6px 10px;
  margin: 0;
  line-height: 1.35;
}

.mbq-promo-popup__benefits li .benefit-ico {
  flex-shrink: 0;
  font-size: 13px;
}

.mbq-promo-popup__benefits li .benefit-txt {
  flex: 1;
  min-width: 0;
}

/* CTA Button */
.mbq-promo-popup__cta {
  display: flex !important;
  align-items: center;
  justify-content: center;
  gap: 6px;
  width: 100% !important;
  text-align: center;
  /* Darkened from #229ed9: white on it was 3.02:1 (WCAG fail); 5.49:1 now. */
  background: #0b6fa4 !important;
  color: #ffffff !important;
  font-weight: 700 !important;
  font-size: 14px !important;
  padding: 10px 16px !important;
  border-radius: 10px !important;
  text-decoration: none !important;
  box-shadow: 0 4px 12px rgba(11, 111, 164, 0.3) !important;
  transition: background-color 0.2s ease, transform 0.15s ease, box-shadow 0.2s ease !important;
  opacity: 1 !important;
  filter: none !important;
}

.mbq-promo-popup__cta:hover,
.mbq-promo-popup__cta:focus {
  background: #095c8a !important;
  color: #ffffff !important;
  transform: translateY(-1px);
  box-shadow: 0 6px 16px rgba(11, 111, 164, 0.4) !important;
  text-decoration: none !important;
}

/* Mobile Responsiveness (Bottom Sheet Card) */
@media (max-width: 480px) {
  .mbq-promo-popup {
    left: 12px !important;
    right: 12px !important;
    bottom: 12px !important;
    width: auto !important;
    max-width: calc(100% - 24px) !important;
    margin: 0 auto !important;
    padding: 16px 16px max(16px, env(safe-area-inset-bottom)) !important;
    border-radius: 16px !important;
    box-shadow: 0 -4px 24px rgba(0, 0, 0, 0.15) !important;
  }
  
  .mbq-promo-popup.pos-bottom-right {
    bottom: 80px !important; /* Offset above floating contact buttons */
  }

  .mbq-promo-popup__close {
    top: 8px;
    right: 8px;
    width: 32px;
    height: 32px;
    font-size: 20px;
  }

  .mbq-promo-popup__cta {
    min-height: 44px;
  }
}
</style>

<div
  class="mbq-promo-popup pos-<?php echo esc_attr($position); ?>"
  id="mbqPromoPopup"
  data-dismiss-duration="<?php echo esc_attr($dismiss_duration); ?>"
  data-product-id="<?php echo esc_attr($wc_product_id); ?>"
  data-bot-product-id="<?php echo esc_attr($bot_product_id); ?>"
  data-initial-bot-product-id="<?php echo esc_attr($bot_product_id); ?>"
  data-bot-category-id="<?php echo esc_attr($bot_category_id); ?>"
  data-link-mode="<?php echo esc_attr($link_mode); ?>"
  data-product-url="<?php echo esc_attr($product_url); ?>"
  data-category-url="<?php echo esc_attr($category_url); ?>"
  data-bot-username="<?php echo esc_attr($bot_username); ?>"
  data-default-url="<?php echo esc_attr($default_url); ?>"
  data-custom-cta-url="<?php echo esc_attr($custom_cta_url); ?>"
  role="dialog"
  aria-modal="false"
  aria-labelledby="mbqPopupTitle"
>
  <button type="button" class="mbq-promo-popup__close" id="mbqPopupCloseBtn" aria-label="Đóng"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><line x1="6" y1="6" x2="18" y2="18"></line><line x1="18" y1="6" x2="6" y2="18"></line></svg></button>

  <div class="mbq-promo-popup__icon"><?php echo esc_html($icon); ?></div>

  <h3 class="mbq-promo-popup__title" id="mbqPopupTitle"><?php echo esc_html($title); ?></h3>
  <?php if (!empty($desc)): ?>
    <p class="mbq-promo-popup__desc"><?php echo esc_html($desc); ?></p>
  <?php endif; ?>

  <ul class="mbq-promo-popup__benefits">
    <?php if (!empty($benefits)): ?>
      <?php foreach ($benefits as $b): ?>
        <li>
          <span class="benefit-ico"><?php echo esc_html($b['icon'] ?? '✓'); ?></span>
          <span class="benefit-txt"><?php echo esc_html($b['text'] ?? ''); ?></span>
        </li>
      <?php endforeach; ?>
    <?php elseif (!empty($legacy_offers_html)): ?>
      <?php echo wp_kses_post($legacy_offers_html); ?>
    <?php endif; ?>
  </ul>

  <a href="<?php echo esc_url($final_cta_url); ?>"<?php echo $target_attr; ?> class="mbq-promo-popup__cta">
    <?php echo esc_html($btn_text); ?>
  </a>
</div>

<script type="text/javascript">
(function() {
  var popup = document.getElementById("mbqPromoPopup");
  if (!popup) return;

  var STORAGE_KEY = "mbq_promo_popup_dismissed_until";
  var SESSION_KEY = "mbq_promo_popup_session_dismissed";
  var dismissDuration = popup.getAttribute("data-dismiss-duration") || "1d";

  /* Check if popup is currently dismissed */
  function isDismissed() {
    try {
      if (dismissDuration === "session") {
        if (sessionStorage.getItem(SESSION_KEY) === "1") {
          return true;
        }
      }
      var dismissedUntil = localStorage.getItem(STORAGE_KEY);
      if (dismissedUntil) {
        var expiry = parseInt(dismissedUntil, 10);
        if (!isNaN(expiry) && Date.now() < expiry) {
          return true;
        } else if (!isNaN(expiry)) {
          localStorage.removeItem(STORAGE_KEY);
        }
      }
    } catch (e) {}
    return false;
  }

  function setDismissed() {
    try {
      if (dismissDuration === "session") {
        sessionStorage.setItem(SESSION_KEY, "1");
        return;
      }
      var durationMs = 24 * 3600 * 1000; /* default 1 day */
      switch (dismissDuration) {
        case "30m": durationMs = 30 * 60 * 1000; break;
        case "6h":  durationMs = 6 * 3600 * 1000; break;
        case "1d":  durationMs = 24 * 3600 * 1000; break;
        case "3d":  durationMs = 3 * 24 * 3600 * 1000; break;
        case "7d":  durationMs = 7 * 24 * 3600 * 1000; break;
      }
      localStorage.setItem(STORAGE_KEY, String(Date.now() + durationMs));
    } catch (e) {}
  }

  if (isDismissed()) {
    return;
  }

  var configUrl = <?php echo wp_json_encode(esc_url_raw(rest_url('mbq/v1/popup-config'))); ?>;
  var currentProductId = parseInt(popup.getAttribute('data-product-id') || '0', 10);
  var botUsername = popup.getAttribute('data-bot-username') || '';
  var defaultUrl = popup.getAttribute('data-default-url') || ('https://t.me/' + botUsername);
  var initialProductUrl = popup.getAttribute('data-product-url') || '';
  var categoryUrl = popup.getAttribute('data-category-url') || '';
  var linkMode = popup.getAttribute('data-link-mode') || 'product';
  var initialBotProductId = parseInt(popup.getAttribute('data-initial-bot-product-id') || '0', 10);
  var botCategoryId = parseInt(popup.getAttribute('data-bot-category-id') || '0', 10);
  var customCtaUrl = popup.getAttribute('data-custom-cta-url') || '';
  var btnEl = popup.querySelector('.mbq-promo-popup__cta');
  var initialTelegramUrl = btnEl ? (btnEl.getAttribute('href') || '') : '';

  function isCategoryLinkMode() {
    return linkMode === 'category';
  }

  function applyCategoryLink() {
    if (!btnEl || customCtaUrl) return;
    var url = categoryUrl || initialProductUrl || initialTelegramUrl || defaultUrl;
    if (!url) return;
    btnEl.setAttribute('href', url);
    if (botCategoryId > 0) {
      popup.setAttribute('data-bot-category-id', String(botCategoryId));
    }
    popup.setAttribute('data-link-mode', 'category');
  }

  function buildProductTelegramUrl(botId, username) {
    botId = parseInt(botId, 10);
    username = username || botUsername;
    if (!botId || !username) return '';
    return 'https://t.me/' + username + '?start=product_' + botId + '_vi';
  }

  function resolvePopupTelegramUrl(botId, username) {
    if (customCtaUrl) return customCtaUrl;
    if (isCategoryLinkMode()) {
      return categoryUrl || initialProductUrl || initialTelegramUrl || defaultUrl;
    }
    botId = parseInt(botId, 10);
    if (botId > 0) {
      var built = buildProductTelegramUrl(botId, username);
      if (built) return built;
    }
    if (initialProductUrl && (botId <= 0 || botId === initialBotProductId)) {
      return initialProductUrl;
    }
    if (initialTelegramUrl && initialTelegramUrl.indexOf('start=product_') !== -1 && botId <= 0) {
      return initialTelegramUrl;
    }
    return defaultUrl || initialTelegramUrl || ('https://t.me/' + (username || botUsername));
  }

  function setPopupTelegramLink(botId, username) {
    if (!btnEl || customCtaUrl) return;
    if (isCategoryLinkMode()) {
      applyCategoryLink();
      return;
    }

    var nextUrl = resolvePopupTelegramUrl(botId, username);
    if (!nextUrl) return;

    btnEl.setAttribute('href', nextUrl);
    botId = parseInt(botId, 10);
    if (botId > 0) {
      popup.setAttribute('data-bot-product-id', String(botId));
    }
  }

  window.mbqSetPopupTelegramLink = setPopupTelegramLink;

  function syncPopupFromPageButtons() {
    if (customCtaUrl || isCategoryLinkMode()) {
      applyCategoryLink();
      return;
    }

    var buyBtn = document.querySelector('.mbq-buy-now-btn[data-bot-product-id]:not([data-bot-product-id=""])');
    if (buyBtn) {
      var botId = parseInt(buyBtn.getAttribute('data-bot-product-id') || '0', 10);
      if (botId > 0) {
        setPopupTelegramLink(botId);
        return;
      }
    }

    var tgBtn = document.querySelector('.mbq-buy-telegram-btn');
    if (tgBtn) {
      var href = tgBtn.getAttribute('href') || '';
      if (href.indexOf('start=product_') !== -1) {
        btnEl.setAttribute('href', href);
        var match = href.match(/start=product_(\d+)_/);
        if (match && match[1]) {
          popup.setAttribute('data-bot-product-id', match[1]);
        }
        return;
      }
    }

    if (initialBotProductId > 0) {
      setPopupTelegramLink(initialBotProductId);
    }
  }

  if (window.jQuery) {
    jQuery(document).on('found_variation', '.variations_form', function(event, variation) {
      if (customCtaUrl || isCategoryLinkMode()) return;
      if (variation && variation.mbq_bot_product_id) {
        setPopupTelegramLink(variation.mbq_bot_product_id);
      } else if (initialBotProductId > 0) {
        setPopupTelegramLink(initialBotProductId);
      }
    });

    jQuery(document).on('reset_image', '.variations_form', function() {
      if (customCtaUrl || isCategoryLinkMode()) return;
      setPopupTelegramLink(initialBotProductId);
    });
  }

  /* Close handler */
  var closeBtn = document.getElementById("mbqPopupCloseBtn");
  function closePopup(e) {
    if (e) e.preventDefault();
    popup.classList.remove("is-visible");
    setDismissed();
    setTimeout(function() {
      popup.style.display = "none";
    }, 350);
  }

  if (closeBtn) {
    closeBtn.addEventListener('click', closePopup);
  }
  window.closeTelegramPopup = closePopup;

  /* Show timer */
  setTimeout(function() {
    if (!isDismissed()) {
      popup.classList.add("is-visible");
      syncPopupFromPageButtons();
    }
  }, <?php echo intval($delay_ms); ?>);
})();
</script>
