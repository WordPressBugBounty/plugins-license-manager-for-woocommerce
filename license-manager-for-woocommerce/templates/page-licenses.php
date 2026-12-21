<?php defined('ABSPATH') || exit; ?>

<?php $enable_react_ui = defined('LMFWC_ENABLE_REACT_UI') ? LMFWC_ENABLE_REACT_UI : get_option('lmfwc_enable_react_ui', true); ?>
<?php if ($enable_react_ui): ?>
    <link href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <div id="lmfwc-admin-root"></div>
<?php
// Enqueue admin bundle
wp_enqueue_script(
    'lmfwc-admin-app',
    plugins_url('build/admin.js', __DIR__),
    ['wp-element', 'wp-i18n'],
    filemtime(plugin_dir_path(__DIR__) . 'build/admin.js'),
    true
);

global $wpdb;
$licenses_table = $wpdb->prefix . 'lmfwc_licenses';
$where_clause = '';
if (isset($_GET['status']) && $_GET['status'] !== 'all') {
    $status_filter = intval($_GET['status']);
    if ($status_filter > 0) {
        $where_clause = $wpdb->prepare("WHERE status = %d", $status_filter);
    }
}

$licenses_data = $wpdb->get_results("SELECT * FROM $licenses_table $where_clause ORDER BY id DESC LIMIT 100", ARRAY_A);

foreach ($licenses_data as &$license) {
    $license['hash_key'] = $license['hash'];
    $license['license_key'] = apply_filters('lmfwc_decrypt', $license['license_key']);
    
    $product_id = $license['product_id'];
    $license['product_name'] = '-';
    if ($product_id) {
        $product = wc_get_product($product_id);
        if ($product) {
            $license['product_name'] = $product->get_name();
        }
    }
    
    $user_id = $license['user_id'];
    $license['user_name'] = 'Guest';
    $license['user_login'] = '-';
    $license['user_email'] = '-';
    if ($user_id) {
        $user = get_userdata($user_id);
        if ($user) {
            $license['user_name'] = $user->display_name;
            $license['user_login'] = $user->user_login;
            $license['user_email'] = $user->user_email;
        }
    }
}
unset($license);

$status_counts = $wpdb->get_results("SELECT status, COUNT(*) as count FROM $licenses_table GROUP BY status", OBJECT_K);
$total_licenses = array_sum(array_column($status_counts, 'count'));

wp_localize_script('lmfwc-admin-app', 'lmfwcAdmin', [
    'restUrl' => rest_url('lmfwc/v2/'),
    'nonce' => wp_create_nonce('wp_rest'),
    'actionsNonce' => [
        'delete' => wp_create_nonce('delete'),
        'activate' => wp_create_nonce('activate'),
        'deactivate' => wp_create_nonce('deactivate'),
    ],
    'page' => 'licenses',
    'adminUrl' => admin_url('edit.php?post_type=product&page=lmfwc_licenses'),
    'importUrl' => admin_url('edit.php?post_type=product&page=lmfwc_licenses&action=import&_wpnonce=' . wp_create_nonce('import')),
    'ajaxUrl' => admin_url('admin-ajax.php'),
    'searchNonce' => wp_create_nonce('lmfwc_dropdown_search'),
    'currentStatus' => isset($_GET['status']) ? $_GET['status'] : 'all',
    'licenses' => $licenses_data,
    'counts' => [
        'all' => $total_licenses,
        'sold' => isset($status_counts[1]) ? $status_counts[1]->count : 0, 
        'delivered' => isset($status_counts[2]) ? $status_counts[2]->count : 0,
        'active' => isset($status_counts[3]) ? $status_counts[3]->count : 0,
        'inactive' => isset($status_counts[4]) ? $status_counts[4]->count : 0,
    ],
    'logoUrl' => LMFWC_PLUGIN_URL . 'assets/img/logo.png',
    'logoIconUrl' => LMFWC_PLUGIN_URL . 'assets/img/logo-icon.png',
    'isPro' => false
]);

wp_localize_script('lmfwc-admin-app', 'lmfwcSettings', array(
    'hideLicenseKeys' => \LicenseManagerForWooCommerce\Settings::get('lmfwc_hide_license_keys') ? '1' : '0',
));
?>
<?php else: ?>
    <div class="wrap lmfwc">
        <?php
        if ('list' === $action || 'activate' === $action || 'deactivate' === $action || 'delete' === $action) {
            include_once 'licenses/page-list.php';
        } elseif ('add' === $action) {
            include_once 'licenses/page-add.php';
        } elseif ('import' === $action) {
            include_once 'licenses/page-import.php';
        } elseif ('edit' === $action) {
            include_once 'licenses/page-edit.php';
        }
        ?>
    </div>
    <?php lmfwc_render_ui_switch_button(); ?>
<?php endif; ?>