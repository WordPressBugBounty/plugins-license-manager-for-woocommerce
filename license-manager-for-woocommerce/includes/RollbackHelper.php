<?php

namespace LicenseManagerForWooCommerce;

defined('ABSPATH') || exit;

/**
 * Rollback helper.
 *
 * Encryption secrets live in wp-content/uploads/lmfwc-files/ (or wp-config constants).
 * This helper downloads a wp-config.php snippet with LMFWC_PLUGIN_DEFUSE and
 * LMFWC_PLUGIN_SECRET so licenses stay readable on any host or after a move.
 */
class RollbackHelper
{
    const ACTION = 'lmfwc_rollback_snippet';

    public function __construct()
    {
        add_action('admin_post_' . self::ACTION, array($this, 'download'));
        add_filter('plugin_action_links_' . LMFWC_PLUGIN_BASENAME, array($this, 'actionLink'), 20);
    }

    /**
     * Adds "Rollback snippet" to the plugin row on the Plugins screen.
     *
     * @param array $links
     * @return array
     */
    public function actionLink($links)
    {
        if (!current_user_can('manage_options')) {
            return $links;
        }

        $url = wp_nonce_url(admin_url('admin-post.php?action=' . self::ACTION), self::ACTION);
        $links['lmfwc_rollback'] = sprintf(
            '<a href="%s" title="%s">%s</a>',
            esc_url($url),
            esc_attr__('Download a wp-config.php snippet that keeps licenses readable if you downgrade to 3.0.20 or older.', 'license-manager-for-woocommerce'),
            esc_html__('Rollback snippet', 'license-manager-for-woocommerce')
        );

        return $links;
    }

    /**
     * Returns the secret currently used by Crypto (same lookup order).
     *
     * @param string $constant
     * @param string $option
     * @param string $file
     * @return string
     */
    private static function secret($constant, $option, $file)
    {
        if (defined($constant)) {
            return (string) constant($constant);
        }

        $value = get_option($option, '');
        if (is_string($value) && $value !== '') {
            return $value;
        }

        $directory = Setup::secretsUploadsDirectory();
        if ($directory !== '' && @is_readable($directory . $file)) {
            return (string) file_get_contents($directory . $file);
        }

        return '';
    }

    /**
     * Streams the snippet as a download. Admin only, nonce protected, never cached.
     */
    public function download()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to do this.', 'license-manager-for-woocommerce'), 403);
        }
        check_admin_referer(self::ACTION);

        $defuse = trim(self::secret('LMFWC_PLUGIN_DEFUSE', 'lmfwc_defuse_key', 'defuse.txt'));
        $secret = trim(self::secret('LMFWC_PLUGIN_SECRET', 'lmfwc_secret_key', 'secret.txt'));

        if ($defuse === '' || $secret === '') {
            wp_die(esc_html__('Encryption secrets could not be found.', 'license-manager-for-woocommerce'), 500);
        }

        $body  = "<?php\n";
        $body .= "// License Manager for WooCommerce - encryption secrets.\n";
        $body .= "// Paste these two lines into wp-config.php ABOVE \"That's all, stop editing!\".\n";
        $body .= "// They keep every version (also 3.0.20 and older) able to read your licenses.\n";
        $body .= "// Keep this file private and delete it after use.\n";
        $body .= "define('LMFWC_PLUGIN_DEFUSE', " . var_export($defuse, true) . ");\n";
        $body .= "define('LMFWC_PLUGIN_SECRET', " . var_export($secret, true) . ");\n";

        nocache_headers();
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="lmfwc-wp-config-snippet.php.txt"');
        header('Content-Length: ' . strlen($body));
        echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text download
        exit;
    }
}
