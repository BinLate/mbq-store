<?php if (!defined('ABSPATH')) exit; ?>
<div class="mbq-delivery-container">
    <?php if (!$delivery || isset($delivery['error'])): ?>
        <div class="mbq-error">
            <h3>Lỗi truy cập</h3>
            <p>Link nhận hàng không hợp lệ, đã hết hạn, hoặc đơn hàng chưa được thanh toán thành công.</p>
        </div>
    <?php else: ?>
        <div class="mbq-success-box">
            <h2>🎉 Thanh toán thành công!</h2>
            <p>Sản phẩm: <strong><?php echo esc_html($delivery['product_name']); ?></strong></p>
            <p>Mã đơn hàng: <strong><?php echo esc_html($delivery['order_id']); ?></strong></p>
            <p>Thời gian giao: <strong><?php echo esc_html(date('d/m/Y H:i:s', strtotime($delivery['delivered_at']))); ?></strong></p>
        </div>
        
        <div class="mbq-keys-container">
            <h3>Thông tin tài khoản / Key của bạn:</h3>
            <?php foreach ($delivery['keys'] as $index => $key): ?>
                <div class="mbq-key-item">
                    <input type="text" value="<?php echo esc_attr($key); ?>" readonly id="mbq_key_<?php echo $index; ?>" class="mbq-key-input">
                    <button class="mbq-btn-copy" onclick="mbqCopyKey('mbq_key_<?php echo $index; ?>')">Copy</button>
                </div>
            <?php endforeach; ?>
        </div>
        
        <div class="mbq-delivery-expired" style="margin-top:20px; text-align:center; padding: 15px; background: #fff3cd; border-radius: 4px;">
            <p><strong>Lưu ý:</strong> Link nhận hàng sẽ hết hạn trong vòng 24 giờ. Vui lòng lưu lại thông tin này.</p>
            <p>Nếu link đã hết hạn, bạn có thể <a href="#" id="mbq-resend-link">nhấn vào đây để gửi lại link qua email</a>.</p>
            <div id="mbq-resend-msg" style="display:none; margin-top:10px; font-weight:bold;"></div>
        </div>

        <script>
        function mbqCopyKey(id) {
            var copyText = document.getElementById(id);
            copyText.select();
            copyText.setSelectionRange(0, 99999);
            document.execCommand("copy");
            alert("Đã copy: " + copyText.value);
        }

        jQuery(document).ready(function($) {
            $('#mbq-resend-link').on('click', function(e) {
                e.preventDefault();
                var email = prompt("Vui lòng nhập Email bạn đã dùng để đặt hàng:");
                if (email) {
                    $('#mbq-resend-msg').text('Đang gửi...').css('color', 'blue').show();
                    
                    var getFreshNonce = function(callback) {
                        if (typeof mbq_ajax !== 'undefined' && mbq_ajax.rest_url) {
                            $.ajax({
                                url: mbq_ajax.rest_url,
                                type: 'GET',
                                dataType: 'json',
                                success: function(response) {
                                    if (response && response.nonce) {
                                        mbq_ajax.nonce = response.nonce;
                                    }
                                    callback(mbq_ajax.nonce);
                                },
                                error: function() {
                                    callback(mbq_ajax.nonce);
                                }
                            });
                        } else {
                            callback(typeof mbq_ajax !== 'undefined' ? mbq_ajax.nonce : '');
                        }
                    };

                    getFreshNonce(function(nonce) {
                        $.post(mbq_ajax.ajax_url, {
                            action: 'mbq_resend_delivery',
                            nonce: nonce,
                            email: email
                        }, function(response) {
                            if (response.success) {
                                $('#mbq-resend-msg').text(response.data.message || 'Đã gửi lại link thành công! Vui lòng kiểm tra hộp thư.').css('color', 'green');
                            } else {
                                $('#mbq-resend-msg').text(response.data.message).css('color', 'red');
                            }
                        });
                    });
                }
            });
        });
        </script>
    <?php endif; ?>
</div>