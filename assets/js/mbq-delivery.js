jQuery(document).ready(function($) {
    function showToast() {
        var $toast = $('#mbq_toast');
        $toast.addClass('show');
        setTimeout(function() {
            $toast.removeClass('show');
        }, 3000);
    }

    function fallbackCopyTextToClipboard(text) {
        var textArea = document.createElement("textarea");
        textArea.value = text;
        textArea.style.top = "0";
        textArea.style.left = "0";
        textArea.style.position = "fixed";
        document.body.appendChild(textArea);
        textArea.focus();
        textArea.select();
        try {
            document.execCommand('copy');
            showToast();
        } catch (err) {
            console.error('Fallback: Oops, unable to copy', err);
            alert('Không thể copy tự động, vui lòng copy thủ công.');
        }
        document.body.removeChild(textArea);
    }

    function copyTextToClipboard(text) {
        if (!navigator.clipboard) {
            fallbackCopyTextToClipboard(text);
            return;
        }
        navigator.clipboard.writeText(text).then(function() {
            showToast();
        }, function(err) {
            console.error('Async: Could not copy text: ', err);
            fallbackCopyTextToClipboard(text);
        });
    }

    // Toggle Mask
    $('.mbq-toggle-btn').on('click', function() {
        var $btn = $(this);
        var $body = $btn.closest('.mbq-key-item-card').find('.mbq-key-item-body');
        
        if ($body.hasClass('mbq-masked')) {
            $body.removeClass('mbq-masked').addClass('mbq-revealed');
            $btn.find('.mbq-icon-eye').hide();
            $btn.find('.mbq-icon-eye-off').show();
            $btn.attr('title', 'Ẩn bảo mật');
        } else {
            $body.removeClass('mbq-revealed').addClass('mbq-masked');
            $btn.find('.mbq-icon-eye-off').hide();
            $btn.find('.mbq-icon-eye').show();
            $btn.attr('title', 'Hiện dữ liệu');
        }
    });

    // Copy Single
    $('.mbq-copy-btn').on('click', function() {
        var data = $(this).closest('.mbq-key-item-card').find('.mbq-key-data').val();
        copyTextToClipboard(data);
    });

    // Copy All
    $('#mbq_copy_all_btn').on('click', function() {
        var allData = [];
        $('.mbq-key-data').each(function() {
            allData.push($(this).val());
        });
        copyTextToClipboard(allData.join('\n\n'));
    });

    // Download TXT
    $('#mbq_download_txt_btn').on('click', function() {
        var allData = [];
        $('.mbq-key-data').each(function() {
            allData.push($(this).val());
        });
        
        var textToSave = allData.join('\n\n========================\n\n');
        var blob = new Blob([textToSave], { type: 'text/plain' });
        var url = window.URL.createObjectURL(blob);
        
        var a = document.createElement('a');
        a.style.display = 'none';
        a.href = url;
        
        // Extract order ID from page if possible
        var orderId = 'don-hang';
        var $orderMeta = $('.mbq-meta-label:contains("Mã đơn hàng")').next('.mbq-meta-value');
        if ($orderMeta.length) {
            orderId = $orderMeta.text().trim();
        }
        a.download = 'Don-hang-' + orderId + '.txt';
        
        document.body.appendChild(a);
        a.click();
        
        window.URL.revokeObjectURL(url);
        document.body.removeChild(a);
    });
});
