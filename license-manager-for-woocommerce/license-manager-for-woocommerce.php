<?php
/**
 * Plugin Name: License Manager for WooCommerce
 * Plugin URI: https://www.wpexperts.io/
 * Description: Easily sell and manage software license keys through your WooCommerce shop.
 * Version: 3.1.2
 * Author: LicenseManager
 * Author URI: https://www.licensemanager.at/
 * Requires at least: 4.7
 * Tested up to: 7.2
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 11.3.1
 */

namespace LicenseManagerForWooCommerce;

defined('ABSPATH') || exit;

// Prevent fatals when two plugin folders are active (different paths bypass require_once).
if (defined('LMFWC_BOOTSTRAP')) {
    return;
}

define('LMFWC_BOOTSTRAP', true);

require_once __DIR__ . '/vendor/freemius_integration.php';
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/functions/lmfwc-core-functions.php';
require_once __DIR__ . '/functions/lmfwc-license-functions.php';
require_once __DIR__ . '/functions/lmfwc-meta-functions.php';

// Define LMFWC_PLUGIN_FILE.
if (!defined('LMFWC_PLUGIN_FILE')) {
    define('LMFWC_PLUGIN_FILE', __FILE__);
    define('LMFWC_PLUGIN_DIR', __DIR__);
}

// Define LMFWC_PLUGIN_URL.
if (!defined('LMFWC_PLUGIN_URL')) {
    define('LMFWC_PLUGIN_URL', plugins_url('', __FILE__) . '/');
}

// Define LMFWC_VERSION.
if (!defined('LMFWC_VERSION')) {
    define('LMFWC_VERSION', '3.1.2');
}

// Keep the React admin UI enabled by default while allowing administrators to
// switch back to the legacy PHP screens when needed.
if (!defined('LMFWC_ENABLE_REACT_UI')) {
    define('LMFWC_ENABLE_REACT_UI', get_option('lmfwc_enable_react_ui', 'yes') === 'yes');
}

// Deferred next release — sources under project/deferred-release/ (see README there).
if (!defined('LMFWC_ENABLE_MOBILE_APP')) {
    define('LMFWC_ENABLE_MOBILE_APP', false);
}
if (!defined('LMFWC_ENABLE_LICENSE_NOTIFICATIONS')) {
    define('LMFWC_ENABLE_LICENSE_NOTIFICATIONS', false);
}

add_action( 'before_woocommerce_init', function () {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
    }
} );

/**
 * Main instance of LicenseManagerForWooCommerce.
 *
 * Returns the main instance of SN to prevent the need to use globals.
 *
 * @return Main
 */
if (!\function_exists(__NAMESPACE__ . '\\lmfwc')) {
    function lmfwc()
    {
        return Main::instance();
    }
}

// Global for backwards compatibility.
if (!isset($GLOBALS['license-manager-for-woocommerce'])) {
    $GLOBALS['license-manager-for-woocommerce'] = lmfwc();
}

// Add generic Pro conversion admin notice - show on all admin pages
add_action('admin_notices', function() {
    // Check if notice is dismissed
    $dismissed = get_user_meta(get_current_user_id(), 'lmfwc_pro_notice_dismisseds1', true);
    if ($dismissed) {
        return;
    }

    // Only show to users who can manage options
    if (!current_user_can('manage_options')) {
        return;
    }

    ?>
    <?php
    $lmfwc_bf_url = 'https://licensemanager.at/pricing/?utm_source=plugin&utm_medium=admin_notice&utm_campaign=black_friday&coupon=LMFW25';
    ?>
    <div class="lmfwc-pro-conversion-notice notice" data-dismiss-action="lmfwc_dismiss_pro_notice">
        <div class="lmfwc-bf-n">
            <button type="button" class="notice-dismiss lmfwc-bf-x" aria-label="<?php esc_attr_e('Dismiss this notice.', 'license-manager-for-woocommerce'); ?>">
                <span class="screen-reader-text"><?php esc_html_e('Dismiss this notice.', 'license-manager-for-woocommerce'); ?></span>
                <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
            <div class="lmfwc-bf-mark">
                <div class="lmfwc-bf-mark-icon" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                </div>
                <div class="lmfwc-bf-mark-text">
                    <b><?php esc_html_e('BFCM', 'license-manager-for-woocommerce'); ?></b>
                    <b><?php esc_html_e('PREP', 'license-manager-for-woocommerce'); ?></b>
                    <small><?php esc_html_e('SALE · 2026', 'license-manager-for-woocommerce'); ?></small>
                </div>
            </div>
            <div class="lmfwc-bf-vd" aria-hidden="true"></div>
            <div class="lmfwc-bf-tag" aria-hidden="true"><b>25%</b><small><?php esc_html_e('EXTRA OFF', 'license-manager-for-woocommerce'); ?></small></div>
            <div class="lmfwc-bf-tx">
                <div class="lmfwc-bf-pill"><i></i><?php esc_html_e('LICENSE MANAGER', 'license-manager-for-woocommerce'); ?> <span><?php esc_html_e('PRO', 'license-manager-for-woocommerce'); ?></span></div>
                <h3><?php echo wp_kses(__('Get an <em>extra 25% off</em> on all Pro plans', 'license-manager-for-woocommerce'), array('em' => array())); ?></h3>
                <div class="lmfwc-bf-sub"><?php esc_html_e('Valid on every plan · Limited-time Black Friday offer', 'license-manager-for-woocommerce'); ?></div>
            </div>
            <div class="lmfwc-bf-btnwrap">
                <button type="button" class="lmfwc-bf-code lmfwc-coupon-code-btn" data-coupon="LMFW25" aria-label="<?php esc_attr_e('Copy coupon code LMFW25', 'license-manager-for-woocommerce'); ?>">
                    <span class="lmfwc-bf-code-copy">
                        <small><?php esc_html_e('USE CODE', 'license-manager-for-woocommerce'); ?></small>
                        <b>LMFW25</b>
                    </span>
                    <span class="lmfwc-bf-copy">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.4" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                        <?php esc_html_e('Copy', 'license-manager-for-woocommerce'); ?>
                    </span>
                </button>
                <a class="lmfwc-bf-btn" href="<?php echo esc_url($lmfwc_bf_url); ?>" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e('Upgrade to Pro', 'license-manager-for-woocommerce'); ?>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </a>
            </div>
        </div>
    </div>
    <?php
});

add_action('admin_enqueue_scripts', function($hook) {
    $dismissed = get_user_meta(get_current_user_id(), 'lmfwc_pro_notice_dismisseds1', true);
    if ($dismissed) {
        return;
    }

    $pro_notice_js = LMFWC_PLUGIN_DIR . '/assets/js/pro-notice.js';
    $pro_notice_ver = is_readable($pro_notice_js) ? filemtime($pro_notice_js) : LMFWC_VERSION;

    wp_enqueue_style('lmfwc-pro-notice', LMFWC_PLUGIN_URL . 'assets/css/pro-notice.css', array(), LMFWC_VERSION);
    wp_enqueue_script('lmfwc-pro-notice', LMFWC_PLUGIN_URL . 'assets/js/pro-notice.js', array('jquery'), $pro_notice_ver, true);
    wp_localize_script('lmfwc-pro-notice', 'lmfwcProNotice', array(
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('lmfwc_dismiss_pro_notice')
    ));
});

add_action('wp_ajax_lmfwc_dismiss_pro_notice', function() {
    check_ajax_referer('lmfwc_dismiss_pro_notice', 'nonce');
    update_user_meta(get_current_user_id(), 'lmfwc_pro_notice_dismisseds1', true);
    wp_send_json_success();
});
