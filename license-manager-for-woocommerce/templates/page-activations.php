<?php
$enable_react_ui = defined('LMFWC_ENABLE_REACT_UI') ? LMFWC_ENABLE_REACT_UI : get_option('lmfwc_enable_react_ui', true);
?>
<?php if ($enable_react_ui): ?>
<link href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<div id="lmfwc-admin-root"></div>
<?php
wp_enqueue_script(
    'lmfwc-admin-app',
    plugins_url('build/admin.js', __DIR__),
    ['wp-element', 'wp-i18n'],
    filemtime(plugin_dir_path(__DIR__) . 'build/admin.js'),
    true
);

wp_localize_script('lmfwc-admin-app', 'lmfwcAdmin', [
    'restUrl' => rest_url('lmfwc/v2/'),
    'nonce' => wp_create_nonce('wp_rest'),
    'page' => 'activations',
    'adminUrl' => admin_url('edit.php?post_type=product&page=lmfwc_activations'),
    'ajaxUrl' => admin_url('admin-ajax.php'),
    'logoUrl' => LMFWC_PLUGIN_URL . 'assets/img/logo.png',
    'logoIconUrl' => LMFWC_PLUGIN_URL . 'assets/img/logo-icon.png',
    'activationNonces' => [
        'activate' => wp_create_nonce('activate'),
        'deactivate' => wp_create_nonce('deactivate'),
        'delete' => wp_create_nonce('delete'),
    ],
    'isPro' => false
]);

wp_localize_script('lmfwc-admin-app', 'lmfwcSettings', array(
    'hideLicenseKeys' => \LicenseManagerForWooCommerce\Settings::get('lmfwc_hide_license_keys') ? '1' : '0',
));
?>
<?php else: ?>
<div class="wrap lmfwc">
    <?php include_once 'activations/page-list.php'; ?>
</div>
<?php lmfwc_render_ui_switch_button(); ?>
<?php endif; ?>