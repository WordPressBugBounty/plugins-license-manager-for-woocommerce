jQuery(document).ready(function ($) {
    'use strict';

    // WordPress moves admin notices after the first heading, which on the
    // legacy screens sits inside the white card. Keep this banner above that card.
    // On Settings the first .lmfwc-card is the narrow Pro sidebar, so the banner
    // must stay full width above the form instead.
    var placeProNoticeOutsideCard = function () {
        var $notice = $('.lmfwc-pro-conversion-notice');
        if (!$notice.length) {
            return;
        }

        var $settings = $('.wrap.lmfwc.custom-settings-page').first();
        if ($settings.length) {
            var $anchor = $settings.children('ul.subsubsub, .lmfwc-settings-grid').first();
            if ($anchor.length) {
                $anchor.before($notice);
            } else {
                $settings.prepend($notice);
            }
            return;
        }

        var $wrap = $('.wrap.lmfwc').first();
        var $card = $wrap.children('.lmfwc-card').first();

        if (!$wrap.length || !$card.length) {
            return;
        }

        if ($notice.parent()[0] !== $wrap[0] || $notice.nextAll('.lmfwc-card').length === 0) {
            $card.before($notice);
        }
    };

    placeProNoticeOutsideCard();
    setTimeout(placeProNoticeOutsideCard, 0);
    setTimeout(placeProNoticeOutsideCard, 50);

    // Dismiss notice
    $(document).on('click', '.lmfwc-pro-conversion-notice .notice-dismiss', function (e) {
        e.preventDefault();
        
        var $notice = $(this).closest('.lmfwc-pro-conversion-notice');
        var action = $notice.data('dismiss-action');

        $.ajax({
            url: lmfwcProNotice.ajax_url,
            type: 'POST',
            data: {
                action: action,
                nonce: lmfwcProNotice.nonce
            },
            success: function (response) {
                if (response.success) {
                    $notice.fadeOut(300, function () {
                        $(this).remove();
                    });
                }
            }
        });
    });

    // Copy coupon code functionality
    $(document).on('click', '.lmfwc-coupon-code-btn', function (e) {
        e.preventDefault();
        
        var $btn = $(this);
        var couponCode = $btn.data('coupon') || 'LMFW25';
        
        // Create temporary textarea to copy text
        var $temp = $('<textarea>');
        $('body').append($temp);
        $temp.val(couponCode).select();
        document.execCommand('copy');
        $temp.remove();
        
        // Visual feedback
        var $label = $btn.find('.lmfwc-bf-copy');
        var original = $label.length ? $label.text() : '';
        $btn.addClass('copied');
        if ($label.length) {
            $label.contents().filter(function () {
                return this.nodeType === 3;
            }).last().replaceWith(' Copied');
        }
        setTimeout(function() {
            $btn.removeClass('copied');
            if ($label.length && original) {
                $label.contents().filter(function () {
                    return this.nodeType === 3;
                }).last().replaceWith(original);
            }
        }, 2000);
    });
});

