<?php defined('ABSPATH') || exit; ?>

<?php
$enable_react_ui = defined('LMFWC_ENABLE_REACT_UI')
    ? LMFWC_ENABLE_REACT_UI
    : get_option('lmfwc_enable_react_ui', true);
?>

<?php if ($enable_react_ui): ?>
    <link href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <div id="lmfwc-admin-root"></div>
    <?php
    wp_enqueue_script(
        'lmfwc-admin-app',
        plugins_url('build/admin.js', __DIR__),
        array('wp-element', 'wp-i18n'),
        filemtime(plugin_dir_path(__DIR__) . 'build/admin.js'),
        true
    );

    wp_localize_script('lmfwc-admin-app', 'lmfwcAdmin', array(
        'restUrl' => rest_url('lmfwc/v2/'),
        'nonce' => wp_create_nonce('wp_rest'),
        'page' => 'mobile-app',
        'adminUrl' => admin_url('edit.php?post_type=product&page=lmfwc_mobile_app'),
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'searchNonce' => wp_create_nonce('lmfwc_dropdown_search'),
        'logoUrl' => LMFWC_PLUGIN_URL . 'assets/img/logo.png',
        'logoIconUrl' => LMFWC_PLUGIN_URL . 'assets/img/logo-icon.png',
        'isPro' => false,
    ));
    ?>
<?php else: ?>
    <div class="wrap lmfwc">
        <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
        <p><?php esc_html_e('The Mobile App is available in the modern admin UI.', 'license-manager-for-woocommerce'); ?></p>
        <?php lmfwc_render_ui_switch_button(); ?>
    </div>
<?php endif; ?>
