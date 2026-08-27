<?php
if (!defined('ABSPATH')) exit;

$enabled = get_option('mbq_popup_enabled', 'yes');
if ($enabled !== 'yes') {
    return;
}

$delay = intval(get_option('mbq_popup_delay', '5')) * 1000;
$icon = get_option('mbq_popup_icon', '🎁');
$title = get_option('mbq_popup_title', 'Mua hàng qua Telegram Bot');
$desc = get_option('mbq_popup_desc', 'Nhận nhiều khuyến mãi hấp dẫn khi mua hàng qua bot Telegram.');
$offers_html = MBQ_Telegram_Link::normalize_popup_offers_html(get_option('mbq_popup_content', ''));
$btn_text = get_option('mbq_popup_btn_text', 'Mở Telegram Bot');

$bot_username = MBQ_Telegram_Link::bot_username();
$default_url = MBQ_Telegram_Link::default_url();
$wc_product_id = MBQ_Telegram_Link::resolve_wc_product_id();
$popup_context = $wc_product_id
    ? MBQ_Telegram_Link::resolve_popup_telegram_context($wc_product_id)
    : array(
        'url' => $default_url,
        'link_mode' => 'product',
        'bot_product_id' => 0,
        'bot_category_id' => 0,
    );
$bot_product_id = intval($popup_context['bot_product_id']);
$bot_category_id = intval($popup_context['bot_category_id']);
$link_mode = $popup_context['link_mode'] === 'category' ? 'category' : 'product';
$product_url = $popup_context['url'] ?: $default_url;
$category_url = ($link_mode === 'category' && $bot_category_id > 0)
    ? MBQ_Telegram_Link::category_url($bot_category_id)
    : '';
$tg_url = $product_url ?: $default_url;
if (empty($tg_url)) {
    $tg_url = 'https://t.me/MuaBanQuyen_bot';
}
?>

<style id="mbq-telegram-popup-style">
.telegram-popup {
  position: fixed;
  left: -420px;
  bottom: 20px;
  width: 320px;
  background: linear-gradient(135deg, #ffffff, #f0f8ff);
  border-radius: 18px;
  box-shadow: 0 10px 30px rgba(0,0,0,0.18);
  padding: 22px;
  z-index: 9999;
  font-family: Arial, sans-serif;
  border: 1px solid #dbeafe;
  transition: left .5s ease;
}

.telegram-popup.show {
  left: 20px;
}

.telegram-btn,
.telegram-btn:link,
.telegram-btn:visited {
  display: block;
  text-align: center;
  background: #229ed9;
  color: #fff !important;
  text-decoration: none;
  padding: 14px;
  border-radius: 12px;
  font-weight: 700;
  margin-top: 16px;
  opacity: 1 !important;
  filter: none !important;
  transition: background-color .3s ease, transform .2s ease;
}

.telegram-btn:hover,
.telegram-btn:focus,
.telegram-btn:active {
  background: #168ac0 !important;
  color: #fff !important;
  opacity: 1 !important;
  filter: none !important;
  text-decoration: none !important;
  transform: translateY(-2px);
}

.telegram-btn * {
  color: inherit !important;
  opacity: 1 !important;
}

.popup-close {
  position: absolute !important;
  top: 12px !important;
  right: 12px !important;
  display: flex !important;
  align-items: center !important;
  justify-content: center !important;
  border: none !important;
  background: #ef4444 !important;
  color: white !important;
  width: 24px !important;
  height: 24px !important;
  min-width: 24px !important;
  min-height: 24px !important;
  max-width: 24px !important;
  max-height: 24px !important;
  border-radius: 50% !important;
  cursor: pointer !important;
  font-size: 14px !important;
  font-weight: bold !important;
  line-height: 1 !important;
  padding: 0 !important;
  margin: 0 !important;
  box-shadow: 0 2px 4px rgba(0,0,0,0.1) !important;
  transition: background-color 0.2s ease, transform 0.2s ease !important;
  z-index: 99 !important;
}

.popup-close:hover {
  background: #dc2626 !important;
  transform: scale(1.05) !important;
}

.popup-icon {
  font-size: 42px;
  text-align: center;
  margin-bottom: 8px;
}

.telegram-popup h3 {
  margin: 0;
  text-align: center;
  color: #0f172a;
  font-size: 20px;
}

.popup-desc {
  text-align: center;
  color: #475569;
  font-size: 14px;
  margin: 10px 0 14px;
}

.popup-offers,
.sub-offers {
  list-style: none;
  padding: 0;
  margin: 0;
}

.popup-offers > li {
  background: #eff6ff;
  margin-bottom: 8px;
  padding: 10px;
  border-radius: 10px;
  color: #1e293b;
  font-size: 14px;
}

.sub-offers {
  margin-top: 8px;
  padding-left: 16px;
}

.sub-offers li {
  margin-top: 6px;
  color: #334155;
}

@keyframes popupFadeIn {
  from {
    opacity: 0;
    transform: translateY(25px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

@media (max-width: 480px) {
  .telegram-popup {
    left: -100%;
    right: auto;
    bottom: 90px;
    width: calc(100% - 24px);
    z-index: 999999;
  }

  .telegram-popup.show {
    left: 12px;
  }
}
</style>

<div
  class="telegram-popup"
  id="telegramPopup"
  data-product-id="<?php echo esc_attr($wc_product_id); ?>"
  data-bot-product-id="<?php echo esc_attr($bot_product_id); ?>"
  data-initial-bot-product-id="<?php echo esc_attr($bot_product_id); ?>"
  data-bot-category-id="<?php echo esc_attr($bot_category_id); ?>"
  data-link-mode="<?php echo esc_attr($link_mode); ?>"
  data-product-url="<?php echo esc_attr($product_url); ?>"
  data-category-url="<?php echo esc_attr($category_url); ?>"
  data-bot-username="<?php echo esc_attr($bot_username); ?>"
  data-default-url="<?php echo esc_attr($default_url); ?>"
>
  <button type="button" class="popup-close" onclick="closeTelegramPopup()" aria-label="Đóng">×</button>

  <div class="popup-icon"><?php echo esc_html($icon); ?></div>

  <h3><?php echo esc_html($title); ?></h3>
  <p class="popup-desc"><?php echo esc_html($desc); ?></p>

  <ul class="popup-offers">
    <?php echo wp_kses_post($offers_html); ?>
  </ul>

  <a href="<?php echo esc_attr($tg_url); ?>" target="_blank" rel="noopener noreferrer" class="telegram-btn">
    <?php echo esc_html($btn_text); ?>
  </a>
</div>

<script type="text/javascript">
  (function() {
    var popup = document.getElementById("telegramPopup");
    if (!popup) return;

    var configUrl = <?php echo wp_json_encode(esc_url_raw(rest_url('mbq/v1/popup-config'))); ?>;
    var currentProductId = parseInt(popup.getAttribute('data-product-id') || '0', 10);
    var botUsername = popup.getAttribute('data-bot-username') || '';
    var defaultUrl = popup.getAttribute('data-default-url') || ('https://t.me/' + botUsername);
    var initialProductUrl = popup.getAttribute('data-product-url') || '';
    var categoryUrl = popup.getAttribute('data-category-url') || '';
    var linkMode = popup.getAttribute('data-link-mode') || 'product';
    var initialBotProductId = parseInt(popup.getAttribute('data-initial-bot-product-id') || '0', 10);
    var botCategoryId = parseInt(popup.getAttribute('data-bot-category-id') || '0', 10);
    var btnEl = popup.querySelector('.telegram-btn');
    var initialTelegramUrl = btnEl ? (btnEl.getAttribute('href') || '') : '';

    function isCategoryLinkMode() {
      return linkMode === 'category';
    }

    function applyCategoryLink() {
      if (!btnEl) return;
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
      if (!btnEl) return;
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

    function applyPopupConfig(config) {
      if (!config) return;

      if (config.enabled && config.enabled !== 'yes') {
        popup.style.display = 'none';
        return;
      }

      if (config.bot_username) {
        botUsername = config.bot_username;
        popup.setAttribute('data-bot-username', botUsername);
      }

      var iconEl = popup.querySelector('.popup-icon');
      var titleEl = popup.querySelector('h3');
      var descEl = popup.querySelector('.popup-desc');
      var contentEl = popup.querySelector('.popup-offers');

      if (iconEl && config.icon !== undefined) iconEl.textContent = config.icon;
      if (titleEl && config.title !== undefined) titleEl.textContent = config.title;
      if (descEl && config.desc !== undefined) descEl.textContent = config.desc;
      if (contentEl && config.content) contentEl.innerHTML = config.content;
      if (btnEl && config.btn_text !== undefined) btnEl.textContent = config.btn_text;

      if (config.default_url) {
        defaultUrl = config.default_url;
        popup.setAttribute('data-default-url', defaultUrl);
      }

      if (config.link_mode === 'category' || config.link_mode === 'product') {
        linkMode = config.link_mode;
        popup.setAttribute('data-link-mode', linkMode);
      }

      var configCategoryId = parseInt(config.bot_category_id, 10);
      if (configCategoryId > 0) {
        botCategoryId = configCategoryId;
        popup.setAttribute('data-bot-category-id', String(botCategoryId));
      }

      if (config.product_url) {
        initialProductUrl = config.product_url;
        popup.setAttribute('data-product-url', config.product_url);
        if (linkMode === 'category' || (config.product_url.indexOf('start=cat_') !== -1)) {
          categoryUrl = config.product_url;
          popup.setAttribute('data-category-url', categoryUrl);
          linkMode = 'category';
          popup.setAttribute('data-link-mode', 'category');
        }
      }

      if (isCategoryLinkMode()) {
        applyCategoryLink();
        return;
      }

      var configBotId = parseInt(config.bot_product_id, 10);
      if (configBotId > 0) {
        setPopupTelegramLink(configBotId, botUsername);
      } else if (initialBotProductId > 0) {
        setPopupTelegramLink(initialBotProductId, botUsername);
      } else if (initialProductUrl) {
        btnEl.setAttribute('href', initialProductUrl);
      } else if (defaultUrl) {
        btnEl.setAttribute('href', defaultUrl);
      }
    }

    function syncPopupFromPageButtons() {
      if (isCategoryLinkMode()) {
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

    var fetchUrl = configUrl;
    if (currentProductId > 0) {
      fetchUrl += (fetchUrl.indexOf('?') === -1 ? '?' : '&') + 'product_id=' + encodeURIComponent(currentProductId);
    }

    fetch(fetchUrl, { credentials: 'same-origin', cache: 'no-store' })
      .then(function(response) { return response.ok ? response.json() : null; })
      .then(function(data) {
        if (data) applyPopupConfig(data);
        syncPopupFromPageButtons();
      })
      .catch(function() {
        syncPopupFromPageButtons();
      });

    if (window.jQuery) {
      jQuery(document).on('found_variation', '.variations_form', function(event, variation) {
        if (isCategoryLinkMode()) {
          applyCategoryLink();
          return;
        }
        if (variation && variation.mbq_bot_product_id) {
          setPopupTelegramLink(variation.mbq_bot_product_id);
        } else if (initialBotProductId > 0) {
          setPopupTelegramLink(initialBotProductId);
        }
      });

      jQuery(document).on('reset_image', '.variations_form', function() {
        if (isCategoryLinkMode()) {
          applyCategoryLink();
          return;
        }
        setPopupTelegramLink(initialBotProductId);
      });
    }

    var closeBtn = popup.querySelector('.popup-close');
    if (closeBtn) {
      closeBtn.addEventListener('click', function(e) {
        e.preventDefault();
        popup.classList.remove("show");
        setTimeout(function() {
          popup.style.display = "none";
        }, 500);
      });
    }

    setTimeout(function () {
      popup.classList.add("show");
    }, <?php echo intval($delay); ?>);
  })();

  window.closeTelegramPopup = function() {
    var popup = document.getElementById("telegramPopup");
    if (popup) {
      popup.classList.remove("show");
      setTimeout(function() {
        popup.style.display = "none";
      }, 500);
    }
  };
</script>
