jQuery(document).ready(function ($) {
    'use strict';

    // Handle clicks on Pro settings
    $(document).on('click', '.lmfwc-pro-setting', function (e) {
        e.preventDefault();
        e.stopPropagation();
        openProPopup();
    });

    // Handle keyboard activation (Enter / Space) for accessibility
    $(document).on('keydown', '.lmfwc-pro-setting', function (e) {
        var code = e.which || e.keyCode;
        if (code === 13 || code === 32) {
            e.preventDefault();
            e.stopPropagation();
            openProPopup();
        }
    });

    // Create and append the popup to the body
    function createProPopup() {
        if ($('#lmfwc-pro-popup').length > 0) {
            return;
        }

        var popupHtml = `
            <div id="lmfwc-pro-popup" class="lmfwc-pro-popup-overlay" style="display:none;">
                <div class="lmfwc-pro-modal-container lmfwc-pro-modal-v2" role="dialog" aria-modal="true">
                    <div class="lmfwc-v2-hd">
                        <button type="button" class="lmfwc-pro-modal-close lmfwc-pro-popup-close" aria-label="Close">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5"><path d="M18 6 6 18M6 6l12 12"/></svg>
                        </button>
                        <div class="lmfwc-v2-badge">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.4"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                            LICENSE MANAGER PRO
                        </div>
                        <h2>Unlock the <span>Full</span> License Manager Platform</h2>
                        <p>Turn WooCommerce into a complete licensing, activation and software distribution system.</p>
                    </div>
                    <div class="lmfwc-v2-pv">
                        <div class="lmfwc-v2-c">
                            <h4>Revenue <span class="lmfwc-v2-pro">PRO</span></h4>
                            <svg width="100%" height="34" viewBox="0 0 160 34" preserveAspectRatio="none"><defs><linearGradient id="lmfwcV2a" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#a78bfa" stop-opacity=".45"/><stop offset="1" stop-color="#a78bfa" stop-opacity="0"/></linearGradient></defs><path d="M0 26 C20 22 30 28 50 20 S80 18 100 12 S135 10 160 4 L160 34 L0 34Z" fill="url(#lmfwcV2a)"/><path d="M0 26 C20 22 30 28 50 20 S80 18 100 12 S135 10 160 4" fill="none" stroke="#7c3aed" stroke-width="2"/></svg>
                            <div class="lmfwc-v2-up">&#9650; 12.5% this month</div>
                        </div>
                        <div class="lmfwc-v2-c">
                            <h4>Activations <span class="lmfwc-v2-pro">PRO</span></h4>
                            <div class="lmfwc-v2-big">34 <span class="lmfwc-v2-up">&#9650; 18%</span></div>
                            <div class="lmfwc-v2-bars"><i style="height:35%"></i><i style="height:50%"></i><i style="height:42%"></i><i style="height:70%"></i><i style="height:60%"></i><i style="height:100%"></i></div>
                        </div>
                        <div class="lmfwc-v2-c">
                            <h4>Applications <span class="lmfwc-v2-pro">PRO</span></h4>
                            <div class="lmfwc-v2-app"><i style="background:#21759b">W</i>WordPress Plugin<em>&#10003;</em></div>
                            <div class="lmfwc-v2-app"><i style="background:#7c3aed">S</i>SaaS Application<em>&#10003;</em></div>
                            <div class="lmfwc-v2-app"><i style="background:#4f46e5">D</i>Desktop Software<em>&#10003;</em></div>
                        </div>
                    </div>
                    <div class="lmfwc-v2-bd">
                        <div class="lmfwc-v2-fs">
                            <div class="lmfwc-v2-f"><div class="lmfwc-v2-ic" style="background:#ede9fe"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#5b21f5" stroke-width="2"><path d="M21 16V8l-9-5-9 5v8l9 5z"/><path d="m3.3 7 8.7 5 8.7-5M12 22V12"/></svg></div><div><b>Applications &amp; SDK</b><small>Connect plugins, SaaS and software products</small></div></div>
                            <div class="lmfwc-v2-f"><div class="lmfwc-v2-ic" style="background:#fef3c7"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#d97706" stroke-width="2"><circle cx="7.5" cy="15.5" r="4.5"/><path d="m10.7 12.3 9.8-9.8M17 6l3 3M15 8l2 2"/></svg></div><div><b>Smart Generators</b><small>Auto-create secure license keys</small></div></div>
                            <div class="lmfwc-v2-f"><div class="lmfwc-v2-ic" style="background:#dcfce7"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg></div><div><b>Activation Control</b><small>Track devices, domains and usage</small></div></div>
                            <div class="lmfwc-v2-f"><div class="lmfwc-v2-ic" style="background:#e0f2fe"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#0284c7" stroke-width="2"><path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/></svg></div><div><b>Analytics &amp; Releases</b><small>Monitor sales, installs and versions</small></div></div>
                        </div>
                        <div class="lmfwc-v2-g">
                            <div><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#5b21f5" stroke-width="2.4"><path d="M18.2 8.5a4.5 4.5 0 1 1 0 7c-2.5-2-4-5-6.2-7a4.5 4.5 0 1 0 0 7c2.2-2 3.7-5 6.2-7z"/></svg>Lifetime Access</div>
                            <div><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#5b21f5" stroke-width="2.4"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>14-Day Money-Back Guarantee</div>
                        </div>
                        <a href="https://licensemanager.at/pricing/?utm_source=plugin&utm_medium=settings_popup&utm_campaign=upgrade" target="_blank" rel="noopener noreferrer" class="lmfwc-v2-btn">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2"><path d="M4.5 16.5c-1.5 1.3-2 5-2 5s3.7-.5 5-2c.7-.8.7-2.1-.1-2.9a2.2 2.2 0 0 0-2.9-.1z"/><path d="m12 15-3-3a22 22 0 0 1 2-3.9A12.9 12.9 0 0 1 22 2c0 2.7-.8 7.5-6 11a22 22 0 0 1-4 2z"/></svg>
                            Upgrade to Pro <span>&#8594;</span>
                        </a>
                        <button type="button" class="lmfwc-dismiss-btn lmfwc-v2-no">No thanks, maybe later</button>
                        <div class="lmfwc-v2-ft">
                            <div class="lmfwc-v2-av">
                                <div class="lmfwc-v2-st"><i style="background:#7c3aed">AK</i><i style="background:#0ea5e9">MR</i><i style="background:#f59e0b">JS</i><i style="background:#3c2d88">6K+</i></div>
                                <div><b>6K+ website owners</b><small>already use License Manager</small></div>
                            </div>
                            <div class="lmfwc-v2-rt"><div class="lmfwc-v2-stars">&#9733;&#9733;&#9733;&#9733;&#9733;</div><b>Rated 4.8/5</b></div>
                        </div>
                    </div>
                </div>
            </div>
        `;

        $('body').append(popupHtml);

        // mark the dialog for accessibility
        $('#lmfwc-pro-popup .lmfwc-pro-modal-container')
            .attr('role', 'dialog')
            .attr('aria-modal', 'true')
            .attr('tabindex', '-1');

        // Close popup handlers
        $('.lmfwc-pro-popup-close, .lmfwc-dismiss-btn').on('click.lmfwcProPopup', function (e) {
            e.preventDefault();
            closeProPopup();
        });

        $('.lmfwc-pro-popup-overlay').on('click.lmfwcProPopup', function (e) {
            if (e.target === this) {
                closeProPopup();
            }
        });

        // Key handling: ESC to close
        $(document).on('keydown.lmfwcProPopup', function (e) {
            var code = e.which || e.keyCode;
            if (code === 27) { // ESC
                if ($('#lmfwc-pro-popup').is(':visible')) {
                    closeProPopup();
                }
            }
        });
    }

    var lmfwc_last_focused = null;

    function openProPopup() {
        createProPopup();
        lmfwc_last_focused = document.activeElement;
        $('#lmfwc-pro-popup').fadeIn(200, function () {
            var $close = $('#lmfwc-pro-popup').find('.lmfwc-pro-popup-close');
            if ($close.length) {
                $close.focus();
            }
        });

        $(document).on('focusin.lmfwcProPopup', function (e) {
            var $popup = $('#lmfwc-pro-popup');
            if ($popup.length && $popup.is(':visible') && !$popup[0].contains(e.target)) {
                $popup.find('.lmfwc-pro-popup-close').focus();
            }
        });
    }

    function closeProPopup() {
        $('#lmfwc-pro-popup').fadeOut(200, function () {
            if (lmfwc_last_focused && typeof lmfwc_last_focused.focus === 'function') {
                try { lmfwc_last_focused.focus(); } catch (e) { }
            }
        });
        $(document).off('focusin.lmfwcProPopup keydown.lmfwcProPopup click.lmfwcProPopup');
        $('.lmfwc-pro-popup-close, .lmfwc-pro-popup-overlay').off('click.lmfwcProPopup');
        setTimeout(function () {
            $('#lmfwc-pro-popup').remove();
        }, 260);
    }
});
