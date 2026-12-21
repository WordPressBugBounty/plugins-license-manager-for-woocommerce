<?php

namespace LicenseManagerForWooCommerce;

use Defuse\Crypto\Crypto as DefuseCrypto;
use Defuse\Crypto\Exception\EnvironmentIsBrokenException;
use Defuse\Crypto\Exception\WrongKeyOrModifiedCiphertextException;
use Defuse\Crypto\Key as DefuseCryptoKey;
use Exception;
use function dbDelta;

defined('ABSPATH') || exit;

class Setup
{
    /**
     * @var string
     */
    const LICENSES_TABLE_NAME = 'lmfwc_licenses';

    /**
     * @var string
     */
    const GENERATORS_TABLE_NAME = 'lmfwc_generators';

     /**
     * @var string
     */
    const ACTIVATIONS_TABLE_NAME = 'lmfwc_activations';

    /**
     * @var string
     */
    const API_KEYS_TABLE_NAME = 'lmfwc_api_keys';

    /**
     * @var string
     */
    const LICENSE_META_TABLE_NAME = 'lmfwc_licenses_meta';

    /**
     * @var int
     */
    const DB_VERSION = 109;

    /**
     * Installation script.
     *
     * @throws EnvironmentIsBrokenException
     * @throws Exception
     */
    public static function install()
    {
        self::checkRequirements();
        self::createTables();
        self::backwardSupport();
        self::setDefaultFilesAndFolders();
        self::setDefaultSettings();

        // Register endpoint before flushing so My Account rules are written once on activate.
        add_rewrite_endpoint('view-license-keys', EP_ROOT | EP_PAGES);
        flush_rewrite_rules();

        if (defined('LMFWC_VERSION')) {
            update_option('lmfwc_plugin_version', LMFWC_VERSION);
        }
    }

    /**
     * Deactivation script.
     */
    public static function deactivate()
    {
        flush_rewrite_rules();
        // Nothing for now...
    }
    /**
     * Returns true when $column exists in $table.
     *
     * @param string $table
     * @param string $column
     * @return bool
     */
    private static function columnExists($table, $column) {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `{$table}` LIKE %s", $column));
    }

    public static function backwardSupport() {
        global $wpdb;
        $lmfwc_table_check = get_option('lmfwc_table_check');
        if ( !$lmfwc_table_check ) {
            $table1  = $wpdb->prefix . self::LICENSES_TABLE_NAME;
            $table2  = $wpdb->prefix . self::GENERATORS_TABLE_NAME;
            $table3  = $wpdb->prefix . self::API_KEYS_TABLE_NAME;
            // Only touch columns that really exist (fresh installs already have the new schema).
            if (self::columnExists($table1, 'activations_limit') && !self::columnExists($table1, 'times_activated_max')) {
                $wpdb->query("ALTER TABLE `{$table1}` CHANGE `activations_limit` `times_activated_max` INT(10) UNSIGNED NULL DEFAULT NULL;");
            }
            if (self::columnExists($table2, 'activations_limit') && !self::columnExists($table2, 'times_activated_max')) {
                $wpdb->query("ALTER TABLE `{$table2}` CHANGE `activations_limit` `times_activated_max` INT(10) UNSIGNED NULL DEFAULT NULL;");
            }
            if (self::columnExists($table3, 'endpoints')) {
                $wpdb->query("ALTER TABLE `{$table3}` DROP COLUMN `endpoints`;");
            }
            update_option('lmfwc_table_check', true);
        }
    }

    /**
     * Uninstall script.
     */
    public static function uninstall()
    {
        global $wpdb;

        $tables = array(
            $wpdb->prefix . self::LICENSES_TABLE_NAME,
            $wpdb->prefix . self::GENERATORS_TABLE_NAME,
            $wpdb->prefix . self::API_KEYS_TABLE_NAME,
            $wpdb->prefix . self::LICENSE_META_TABLE_NAME,
            $wpdb->prefix . self::ACTIVATIONS_TABLE_NAME
        );

        foreach ($tables as $table) {
            $wpdb->query("DROP TABLE IF EXISTS {$table}");
        }

        delete_option('lmfwc_settings_general');
        delete_option('lmfwc_settings_woocommerce');
        delete_option('lmfwc_settings_tools');
        delete_option('lmfwc_db_version');
    }

    /**
     * Flush rewrite rules once after a plugin update.
     * Endpoint registration happens in MyAccount during init; call this after that bootstrap.
     */
    public static function maybeFlushRewriteRulesOnUpdate()
    {
        if (!defined('LMFWC_VERSION')) {
            return;
        }

        $storedVersion = get_option('lmfwc_plugin_version');

        if ($storedVersion === LMFWC_VERSION) {
            return;
        }

        update_option('lmfwc_plugin_version', LMFWC_VERSION);
        flush_rewrite_rules();
    }

    /**
     * Migration script.
     */
    public static function migrate()
    {
        $currentDatabaseVersion = get_option('lmfwc_db_version');

        if ($currentDatabaseVersion != self::DB_VERSION) {
            if ($currentDatabaseVersion < self::DB_VERSION) {
                Migration::up($currentDatabaseVersion);
            }

            if ($currentDatabaseVersion > self::DB_VERSION) {
                Migration::down($currentDatabaseVersion);
            }
        }

        self::restoreSecretsToUploadsIfNeeded();
        self::relocatePluginLogs();
        self::removePublicImportTemp();
    }

    /**
     * Remove a leftover plaintext import file from the public assets folder.
     */
    public static function removePublicImportTemp()
    {
        if (!defined('LMFWC_ASSETS_DIR')) {
            return;
        }

        $file = LMFWC_ASSETS_DIR . 'import.tmp';

        if (file_exists($file)) {
            @unlink($file);
        }
    }

    /**
     * Whether PHP may access this path under open_basedir (no filesystem touch).
     *
     * @param string $path
     *
     * @return bool
     */
    public static function isPathAllowed($path)
    {
        $openBasedir = ini_get('open_basedir');

        if (!$openBasedir) {
            return true;
        }

        $path = self::normalizeFilesystemPath($path);

        foreach (explode(PATH_SEPARATOR, $openBasedir) as $base) {
            $base = self::normalizeFilesystemPath(rtrim($base, '/\\'));

            if ($base === '') {
                continue;
            }

            if ($path === $base || strpos($path, $base . '/') === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalize a filesystem path for open_basedir comparisons without resolving via disk.
     *
     * @param string $path
     *
     * @return string
     */
    private static function normalizeFilesystemPath($path)
    {
        $path  = str_replace('\\', '/', (string) $path);
        $parts = array();
        $absolute = (isset($path[0]) && $path[0] === '/');

        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }

            if ($part === '..') {
                array_pop($parts);
                continue;
            }

            $parts[] = $part;
        }

        $normalized = implode('/', $parts);

        if ($absolute) {
            $normalized = '/' . $normalized;
        }

        if (preg_match('#^[A-Za-z]:#', (string) $path) && !preg_match('#^[A-Za-z]:#', $normalized) && $parts) {
            $normalized = $parts[0] . (count($parts) > 1 ? '/' . implode('/', array_slice($parts, 1)) : '');
        }

        return $normalized;
    }

    /**
     * Per-install folder name under wp-content when outside the web root is blocked.
     *
     * @return string
     */
    private static function contentPrivateFolderName()
    {
        $name = get_option('lmfwc_content_private_folder', '');

        if (!is_string($name) || !preg_match('/^lmfwc-[a-f0-9]{32}$/', $name)) {
            try {
                $name = 'lmfwc-' . bin2hex(random_bytes(16));
            } catch (Exception $e) {
                $name = 'lmfwc-' . md5(uniqid((string) mt_rand(), true));
            }

            update_option('lmfwc_content_private_folder', $name, false);
        }

        return $name;
    }

    /**
     * Whether a path sits under the WordPress web tree (ABSPATH / wp-content).
     *
     * @param string $path
     *
     * @return bool
     */
    public static function isInsideWebRoot($path)
    {
        $path = self::normalizeFilesystemPath($path);
        $roots = array(
            self::normalizeFilesystemPath(untrailingslashit(ABSPATH)),
        );

        if (defined('WP_CONTENT_DIR')) {
            $roots[] = self::normalizeFilesystemPath(untrailingslashit(WP_CONTENT_DIR));
        }

        foreach ($roots as $root) {
            if ($root === '') {
                continue;
            }

            if ($path === $root || strpos($path, $root . '/') === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Directory for master secrets. Outside the web root when open_basedir allows it.
     *
     * @return string
     */
    public static function privateDirectory()
    {
        if (defined('LMFWC_SECRETS_DIR') && LMFWC_SECRETS_DIR) {
            return trailingslashit(LMFWC_SECRETS_DIR);
        }

        $stored = get_option('lmfwc_private_directory', '');

        // Ignore a previously saved path under the web root - that would reopen the Patchstack finding.
        if (is_string($stored) && $stored !== '' && self::isPathAllowed($stored) && !self::isInsideWebRoot($stored)) {
            return trailingslashit($stored);
        }

        $outside = trailingslashit(dirname(untrailingslashit(ABSPATH))) . 'lmfwc-private/';

        if (self::isPathAllowed($outside) && !self::isInsideWebRoot($outside)) {
            return $outside;
        }

        return '';
    }

    /**
     * Writable directory for logs / import temp (not for master secrets).
     *
     * @return string
     */
    public static function workingDirectory()
    {
        $private = self::privateDirectory();

        if ($private !== '') {
            return $private;
        }

        return trailingslashit(WP_CONTENT_DIR) . self::contentPrivateFolderName() . '/';
    }

    /**
     * Create deny-rule stubs in a directory.
     *
     * @param string $directory
     *
     * @return bool
     */
    private static function writeAccessGuards($directory)
    {
        $logs = $directory . 'logs/';

        if (!@is_dir($directory)) {
            wp_mkdir_p($directory);
        }

        if (!@is_dir($logs)) {
            wp_mkdir_p($logs);
        }

        if (!@is_dir($directory) || !@is_writable($directory)) {
            return false;
        }

        @chmod($directory, 0700);
        @chmod($logs, 0700);

        $guard = "<?php\n// Silence is golden.\n";
        $deny  = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n";
        $webConfig = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n  <system.webServer>\n    <authorization>\n      <deny users=\"*\" />\n    </authorization>\n  </system.webServer>\n</configuration>\n";

        foreach (array($directory, $logs) as $dir) {
            if (!@file_exists($dir . 'index.php')) {
                @file_put_contents($dir . 'index.php', $guard);
            }

            if (!@file_exists($dir . '.htaccess')) {
                @file_put_contents($dir . '.htaccess', $deny);
            }

            if (!@file_exists($dir . 'web.config')) {
                @file_put_contents($dir . 'web.config', $webConfig);
            }
        }

        return true;
    }

    /**
     * Create the private directory used for master secrets.
     *
     * @return string
     */
    public static function ensurePrivateStorage()
    {
        $directory = self::privateDirectory();

        if ($directory === '' || !self::isPathAllowed($directory) || self::isInsideWebRoot($directory)) {
            if (!(defined('LMFWC_SECRETS_DIR') && LMFWC_SECRETS_DIR) || $directory === '' || !self::isPathAllowed($directory)) {
                return '';
            }
        }

        if (!self::writeAccessGuards($directory)) {
            return '';
        }

        update_option('lmfwc_private_directory', untrailingslashit($directory), false);

        return $directory;
    }

    /**
     * Ensure a writable working directory for logs and import temp files.
     *
     * @return string
     */
    public static function ensureWorkingStorage()
    {
        $private = self::ensurePrivateStorage();

        if ($private !== '') {
            return $private;
        }

        $directory = self::workingDirectory();

        if ($directory === '' || !self::isPathAllowed($directory)) {
            return '';
        }

        if (!self::writeAccessGuards($directory)) {
            return '';
        }

        return $directory;
    }

    /**
     * @param string $option
     * @param string $filename
     *
     * @return string
     */
    private static function readSecretFallback($option, $filename)
    {
        $stored = get_option($option, '');

        if (is_string($stored) && $stored !== '') {
            return trim($stored);
        }

        $private = self::privateDirectory();

        if ($private !== '' && @is_readable($private . $filename) && @filesize($private . $filename) > 0) {
            return trim((string) file_get_contents($private . $filename));
        }

        return '';
    }

    /**
     * @return string One encrypted license_key value for a quick decrypt check.
     */
    private static function sampleEncryptedLicenseKey()
    {
        global $wpdb;

        $table = $wpdb->prefix . self::LICENSES_TABLE_NAME;

        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return '';
        }

        $cipher = $wpdb->get_var("SELECT license_key FROM `{$table}` WHERE license_key != '' ORDER BY id ASC LIMIT 1");

        return is_string($cipher) ? $cipher : '';
    }

    /**
     * @param string $defuseAscii
     * @param string $cipher
     *
     * @return bool
     */
    private static function defuseKeyDecryptsCipher($defuseAscii, $cipher)
    {
        $defuseAscii = trim((string) $defuseAscii);

        if ($defuseAscii === '' || $cipher === '') {
            return false;
        }

        try {
            $key = DefuseCryptoKey::loadFromAsciiSafeString($defuseAscii);
            DefuseCrypto::decrypt($cipher, $key);

            return true;
        } catch (WrongKeyOrModifiedCiphertextException $ex) {
            return false;
        } catch (Exception $ex) {
            return false;
        }
    }

    /**
     * WordPress.org trunk stores secrets under uploads. Copy them back when a site
     * only has the newer private-folder or database copies. When uploads already
     * holds a newer random key, replace it with the fallback copy that decrypts
     * existing licenses.
     */
    public static function restoreSecretsToUploadsIfNeeded()
    {
        $uploads = wp_upload_dir(null, false);

        if (!empty($uploads['error'])) {
            return;
        }

        $dir = trailingslashit($uploads['basedir']) . 'lmfwc-files/';

        if (!file_exists($dir)) {
            @mkdir($dir, 0775, true);
        }

        $defusePath   = $dir . 'defuse.txt';
        $secretPath   = $dir . 'secret.txt';
        $backupDefuse = self::readSecretFallback('lmfwc_defuse_key', 'defuse.txt');
        $backupSecret = self::readSecretFallback('lmfwc_secret_key', 'secret.txt');

        $uploadsDefuse = (@is_readable($defusePath) && @filesize($defusePath) > 0)
            ? trim((string) file_get_contents($defusePath))
            : '';

        $replacedDefuse = false;

        if ($backupDefuse !== '') {
            if ($uploadsDefuse === '') {
                @file_put_contents($defusePath, $backupDefuse);
                @chmod($defusePath, 0664);
                $replacedDefuse = true;
            } elseif ($uploadsDefuse !== $backupDefuse) {
                $cipher = self::sampleEncryptedLicenseKey();

                if ($cipher === '') {
                    // No ciphertext to test; keep existing uploads key.
                } else {
                    $uploadsWorks = self::defuseKeyDecryptsCipher($uploadsDefuse, $cipher);
                    $backupWorks  = self::defuseKeyDecryptsCipher($backupDefuse, $cipher);

                    if (!$uploadsWorks && $backupWorks) {
                        @file_put_contents($defusePath, $backupDefuse);
                        @chmod($defusePath, 0664);
                        $replacedDefuse = true;
                        $uploadsDefuse  = $backupDefuse;
                    }
                }
            }
        }

        $uploadsSecret = (@is_readable($secretPath) && @filesize($secretPath) > 0)
            ? trim((string) file_get_contents($secretPath))
            : '';

        if ($backupSecret !== '') {
            if ($uploadsSecret === '') {
                @file_put_contents($secretPath, $backupSecret);
                @chmod($secretPath, 0664);
            } elseif ($replacedDefuse || ($uploadsSecret !== $backupSecret && $uploadsDefuse === $backupDefuse)) {
                @file_put_contents($secretPath, $backupSecret);
                @chmod($secretPath, 0664);
            }
        }

        $fileHtaccess = $dir . '.htaccess';

        if (!file_exists($fileHtaccess)) {
            @file_put_contents($fileHtaccess, 'deny from all');
            @chmod($fileHtaccess, 0664);
        }
    }

    /**
     * @return string Uploads path for lmfwc-files (trunk layout).
     */
    public static function secretsUploadsDirectory()
    {
        $uploads = wp_upload_dir(null, false);

        if (!empty($uploads['error'])) {
            return '';
        }

        return trailingslashit($uploads['basedir']) . 'lmfwc-files/';
    }

    /**
     * Move plugin log files out of the public plugin directory.
     */
    public static function relocatePluginLogs()
    {
        if (!defined('LMFWC_ABSPATH')) {
            return;
        }

        $working = self::ensureWorkingStorage();

        if (!$working) {
            return;
        }

        $old = LMFWC_ABSPATH . 'logs/';
        $new = $working . 'logs/';

        if (!is_dir($old)) {
            return;
        }

        $logs = glob($old . '*.log');

        if (!is_array($logs)) {
            return;
        }

        foreach ($logs as $file) {
            $destination = $new . basename($file);

            if (!file_exists($destination)) {
                @copy($file, $destination);
            }

            if (file_exists($destination)) {
                @unlink($file);
            }
        }
    }

    /**
     * Checks if all required plugin components are present.
     *
     * @throws Exception
     */
    public static function checkRequirements()
    {
        if (version_compare(phpversion(), '5.3.29', '<=')) {
            throw new Exception('PHP 5.3 or lower detected. License Manager for WooCommerce requires PHP 5.6 or greater.');
        }
    }

    /**
     * Create the necessary database tables.
     * 
     * Some of the code written, maintained by Darko Gjorgjijoski
     */
    public static function createTables()
    {
        global $wpdb;

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

        $table1 = $wpdb->prefix . self::LICENSES_TABLE_NAME;
        $table2 = $wpdb->prefix . self::GENERATORS_TABLE_NAME;
        $table3 = $wpdb->prefix . self::API_KEYS_TABLE_NAME;
        $table4 = $wpdb->prefix . self::LICENSE_META_TABLE_NAME;
        $table5 = $wpdb->prefix . self::ACTIVATIONS_TABLE_NAME;

        dbDelta("
            CREATE TABLE IF NOT EXISTS $table1 (
                `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
                `order_id` BIGINT(20) UNSIGNED NULL DEFAULT NULL,
                `product_id` BIGINT(20) UNSIGNED NULL DEFAULT NULL,
                `user_id` BIGINT(20) UNSIGNED NULL DEFAULT NULL,
                `license_key` LONGTEXT NOT NULL,
                `hash` LONGTEXT NOT NULL,
                `expires_at` DATETIME NULL DEFAULT NULL,
                `valid_for` INT(32) UNSIGNED NULL DEFAULT NULL,
                `source` VARCHAR(255) NOT NULL,
                `status` TINYINT(1) UNSIGNED NOT NULL,
                `times_activated` INT(10) UNSIGNED NULL DEFAULT NULL,
                `times_activated_max` INT(10) UNSIGNED NULL DEFAULT NULL,
                `created_at` DATETIME NULL,
                `created_by` BIGINT(20) UNSIGNED NULL DEFAULT NULL,
                `updated_at` DATETIME NULL DEFAULT NULL,
                `updated_by` BIGINT(20) UNSIGNED NULL DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
        ");

        dbDelta("
            CREATE TABLE IF NOT EXISTS $table2 (
                `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(255) NOT NULL,
                `charset` VARCHAR(255) NOT NULL,
                `chunks` INT(10) UNSIGNED NOT NULL,
                `chunk_length` INT(10) UNSIGNED NOT NULL,
                `times_activated_max` INT(10) UNSIGNED NULL DEFAULT NULL,
                `separator` VARCHAR(255) NULL DEFAULT NULL,
                `prefix` VARCHAR(255) NULL DEFAULT NULL,
                `suffix` VARCHAR(255) NULL DEFAULT NULL,
                `expires_in` INT(10) UNSIGNED NULL DEFAULT NULL,
                `created_at` DATETIME NULL,
                `created_by` BIGINT(20) UNSIGNED NULL DEFAULT NULL,
                `updated_at` DATETIME NULL DEFAULT NULL,
                `updated_by` BIGINT(20) UNSIGNED NULL DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
        ");

        dbDelta("
            CREATE TABLE IF NOT EXISTS $table3 (
                `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` BIGINT(20) UNSIGNED NOT NULL,
                `description` VARCHAR(200) NULL DEFAULT NULL,
                `permissions` VARCHAR(10) NOT NULL,
                `consumer_key` CHAR(64) NOT NULL,
                `consumer_secret` CHAR(43) NOT NULL,
                `nonces` LONGTEXT NULL,
                `truncated_key` CHAR(7) NOT NULL,
                `last_access` DATETIME NULL DEFAULT NULL,
                `created_at` DATETIME NULL,
                `created_by` BIGINT(20) UNSIGNED NULL DEFAULT NULL,
                `updated_at` DATETIME NULL DEFAULT NULL,
                `updated_by` BIGINT(20) UNSIGNED NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                INDEX `consumer_key` (`consumer_key`),
                INDEX `consumer_secret` (`consumer_secret`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
        ");

        dbDelta("
            CREATE TABLE IF NOT EXISTS $table4 (
                `meta_id` BIGINT(20) UNSIGNED AUTO_INCREMENT,
                `license_id` BIGINT(20) UNSIGNED DEFAULT 0 NOT NULL,
                `meta_key` VARCHAR(255) NULL,
                `meta_value` LONGTEXT NULL,
                `created_at` DATETIME NULL,
                `created_by` BIGINT(20) UNSIGNED NULL DEFAULT NULL,
                `updated_at` DATETIME NULL DEFAULT NULL,
                `updated_by` BIGINT(20) UNSIGNED NULL DEFAULT NULL,
                PRIMARY KEY (`meta_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8
        ");

         dbDelta( "
            CREATE TABLE IF NOT EXISTS $table5 (
                `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
                `token` LONGTEXT NOT NULL COMMENT 'Public identifier',
                `license_id` BIGINT(20) UNSIGNED NOT NULL,
                `label` VARCHAR(255) NULL DEFAULT NULL,
                `source` VARCHAR(255) NOT NULL,
                `ip_address` VARCHAR(255) NULL DEFAULT NULL,
                `user_agent` TEXT NULL DEFAULT NULL,
                `meta_data` LONGTEXT NULL DEFAULT NULL,
                `created_at` DATETIME NULL DEFAULT NULL,
                `updated_at` DATETIME NULL DEFAULT NULL,
                `deactivated_at` DATETIME NULL DEFAULT NULL,
                PRIMARY KEY (`id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
            " );
    }

    /**
     * Sets up the default folder structure and creates the default files,
     * if needed.
     *
     * @throws EnvironmentIsBrokenException
     */
    public static function setDefaultFilesAndFolders()
    {
        /**
         * When the cryptographic secrets are loaded into these constants,
         * no other files are needed.
         *
         * @see https://licensemanager.at/documentation/getting-started/setup/security/
         */
        self::restoreSecretsToUploadsIfNeeded();

        if (defined('LMFWC_PLUGIN_SECRET') && defined('LMFWC_PLUGIN_DEFUSE')) {
            return;
        }

        $uploads = wp_upload_dir(null, false);
        $dirLmfwc = $uploads['basedir'] . '/lmfwc-files';
        $fileHtaccess = $dirLmfwc . '/.htaccess';
        $fileDefuse = $dirLmfwc . '/defuse.txt';
        $fileSecret = $dirLmfwc . '/secret.txt';

        $oldUmask = umask(0);

        if (!file_exists($dirLmfwc)) {
            @mkdir($dirLmfwc, 0775, true);
        } elseif (@is_dir($dirLmfwc)) {
            $permsDirLmfwc = substr(sprintf('%o', fileperms($dirLmfwc)), -4);
            if ($permsDirLmfwc !== '0775') {
                @chmod($dirLmfwc, 0775);
            }
        }

        if (!file_exists($fileHtaccess)) {
            $fileHandle = @fopen($fileHtaccess, 'w');
            if ($fileHandle) {
                fwrite($fileHandle, 'deny from all');
                fclose($fileHandle);
            }
            @chmod($fileHtaccess, 0664);
        }

        if (!file_exists($fileDefuse)) {
            $defuse = DefuseCryptoKey::createNewRandomKey();
            $fileHandle = @fopen($fileDefuse, 'w');
            if ($fileHandle) {
                fwrite($fileHandle, $defuse->saveToAsciiSafeString());
                fclose($fileHandle);
            }
            @chmod($fileDefuse, 0664);
        }

        if (!file_exists($fileSecret)) {
            $fileHandle = @fopen($fileSecret, 'w');
            if ($fileHandle) {
                fwrite($fileHandle, bin2hex(random_bytes(32)));
                fclose($fileHandle);
            }
            @chmod($fileSecret, 0664);
        }

        umask($oldUmask);
    }

    /**
     * Set the default plugin options.
     */
    public static function setDefaultSettings()
    {
        $defaultSettingsGeneral = array(
            'lmfwc_expire_format' => '{{DATE_FORMAT}} {{TIME_FORMAT}} T',
            'lmfwc_hide_license_keys' => 0,
            'lmfwc_disable_api_ssl' => 0,
            'lmfwc_enabled_api_routes' => array(
                '000' => '1',
                '001' => '1',
                '002' => '1',
                '003' => '1',
                '004' => '1',
                '005' => '1',
                '006' => '1',
                '007' => '1',
                '008' => '1',
                '009' => '1',
                '010' => '1',
                '011' => '1',
                '012' => '1',
                '013' => '1',
                '014' => '1',
                '015' => '1',
                '016' => '1',
                '017' => '1',
                '018' => '1',
                '019' => '1',
                '020' => '1',
                '021' => '1',
                '022' => '1',
                '023' => '1',

            )
        );
        $defaultSettingsWooCommerce = array(
            'lmfwc_license_key_delivery_options' => array(
                'wc-completed' => array(
                    'send' => '1'
                )
            ),
            'lmfwc_auto_delivery' => 1,
            'lmfwc_enable_my_account_endpoint' => 1
            
        );
        $defaultSettingsTools = array(
            'lmfwc_csv_export_columns' => array(
                'id'                  => '1',
                'order_id'            => '1',
                'product_id'          => '1',
                'user_id'             => '1',
                'license_key'         => '1',
                'expires_at'          => '1',
                'valid_for'           => '1',
                'status'              => '1',
                'times_activated'     => '1',
                'times_activated_max' => '1',
                'created_at'          => '1',
                'created_by'          => '1',
                'updated_at'          => '1',
                'updated_by'          => '1',
            )
        );

        // Do not overwrite settings that a customer already saved.
        self::addOptionIfMissing('lmfwc_settings_general', $defaultSettingsGeneral);
        self::addOptionIfMissing('lmfwc_settings_woocommerce', $defaultSettingsWooCommerce);
        self::addOptionIfMissing('lmfwc_settings_tools', $defaultSettingsTools);
        self::addOptionIfMissing('lmfwc_db_version', self::DB_VERSION);
    }

    /**
     * Store a default only when the option does not exist yet.
     *
     * @param string $name
     * @param mixed  $value
     */
    private static function addOptionIfMissing($name, $value)
    {
        if (get_option($name, '__lmfwc_missing__') === '__lmfwc_missing__') {
            add_option($name, $value);
        }
    }
}
