<?php

namespace LicenseManagerForWooCommerce;

defined('ABSPATH') || exit;

class Import
{
    /**
     * Temporary import file name
     */
    const TEMP_IMPORT_FILE = 'import.tmp';

    /**
     * Import constructor.
     */
    public function __construct()
    {
        add_filter('lmfwc_import_license_keys_file',      array($this, 'importLicenseKeysFile'),      10);
        add_filter('lmfwc_import_license_keys_clipboard', array($this, 'importLicenseKeysClipboard'), 10, 1);
    }

    /**
     * Extracts the license keys from the uploaded CSV/TXT file.
     *
     * @return array|false|null
     *
     * @throws \Exception
     */
    public function importLicenseKeysFile()
    {
        $duplicateLicenseKeys = array();
        $licenseKeys          = null;
        $uploadName = isset($_FILES['file']['name']) ? $_FILES['file']['name'] : '';
        $ext                  = pathinfo($uploadName, PATHINFO_EXTENSION);
        $mimes                = array('application/vnd.ms-excel', 'text/plain', 'text/csv', 'text/tsv');
        $fileName = isset($_FILES['file']['tmp_name']) ? $_FILES['file']['tmp_name'] : '';
        $fileType = isset($_FILES['file']['type']) ? $_FILES['file']['type'] : '';

        // Validate the file extension
        if (!in_array($ext, array('txt', 'csv')) || !in_array($fileType, $mimes)) {
            AdminNotice::error(__('Invalid file type, only TXT and CSV allowed.', 'license-manager-for-woocommerce'));

            wp_redirect(
                sprintf(
                    'admin.php?page=%s&action=import',
                    AdminMenus::LICENSES_PAGE
                )
            );

            exit();
        }

        // Read PHP's upload directly so import works when private storage is unavailable.
        if (!$fileName || !is_uploaded_file($fileName)) {
            return null;
        }

        // Handle TXT file uploads
        if ($ext == 'txt') {
            $licenseKeys = file($fileName, FILE_IGNORE_NEW_LINES);

            // Check for invalid file contents.
            if (!is_array($licenseKeys)) {
                AdminNotice::error(__('Invalid file content.', 'license-manager-for-woocommerce'));

                wp_redirect(
                    sprintf(
                        'admin.php?page=%s&action=import',
                        AdminMenus::LICENSES_PAGE
                    )
                );
                exit();
            }
        }

        // Handle CSV file uploads
        elseif ($ext == 'csv') {
            $licenseKeys = array();

            if (($handle = fopen($fileName, 'r')) !== FALSE) {
                while (($data = fgetcsv($handle, 1000, ',')) !== FALSE) {
                    if ($data && is_array($data) && count($data) > 0) {
                        $licenseKeys[] = $data[0];
                    }
                }

                fclose($handle);
            }
        }

        // Check for duplicates
        foreach ($licenseKeys as $i => $licenseKey) {
            if (apply_filters('lmfwc_duplicate', $licenseKey)) {
                unset($licenseKeys[$i]);
                $duplicateLicenseKeys[] = $licenseKey;
                continue;
            }
        }

        if (count($duplicateLicenseKeys) > 0) {
            AdminNotice::warning(
                sprintf(
                    // Translators: Warning message displayed when license keys are skipped because they already exist.
                    __('%d license key(s) skipped because they already exist.', 'license-manager-for-woocommerce'),
                    count($duplicateLicenseKeys)
                )
            );            

            if (count($licenseKeys) === 0) {
                wp_redirect(
                    sprintf(
                        'admin.php?page=%s&action=import',
                        AdminMenus::LICENSES_PAGE
                    )
                );
                exit();
            }
        }
        return $licenseKeys;
    }

    /**
     * Extracts license keys from a string.
     *
     * @param string $clipboard
     * @param string $delimiter
     *
     * @return array
     */
    public function importLicenseKeysClipboard($clipboard)
    {
        return explode("\n", $clipboard);
    }
}